<?php
declare(strict_types=1);

if (!defined('JM_APP')) { http_response_code(404); exit; }

/**
 * Cartella dati: preferisce una cartella FUORI dalla root pubblica del sito.
 * Su Plesk: /var/www/vhosts/<dominio>/prenotazioni-data (accanto a httpdocs).
 * Il nome resta "prenotazioni-data" per compatibilità con l'installazione esistente.
 */
function data_dir(): array
{
    static $res = null;
    if ($res !== null) return $res;
    $appDir = dirname(__DIR__);                 // .../httpdocs/booking/restaurant (posizione indifferente)
    $webroot = web_root($appDir);               // .../httpdocs
    $vhost = dirname($webroot);                 // .../<dominio>
    $candidates = [];
    if ((string) cfg('data_dir') !== '') $candidates[] = (string) cfg('data_dir');
    $candidates[] = $vhost . '/private/prenotazioni-data';
    $candidates[] = $vhost . '/prenotazioni-data';
    $candidates[] = $appDir . '/data';          // ultima scelta: dentro il sito (protetta)
    // 1) se esiste già un database (installazione precedente) si usa quello
    $existing = array_values(array_filter($candidates, static fn ($d) => @is_writable($d) && (glob($d . '/justme-*.sqlite') ?: [])));
    // 2) altrimenti si crea la cartella nella prima posizione possibile
    foreach (array_merge($existing, $candidates) as $dir) {
        if (@is_dir($dir) || @mkdir($dir, 0750, true)) {
            if (@is_writable($dir)) {
                $real = realpath($dir) ?: $dir;
                $outside = !str_starts_with($real . '/', rtrim($webroot, '/') . '/');
                if (!$outside) protect_dir($dir);
                return $res = ['dir' => $dir, 'outside_webroot' => $outside];
            }
        }
    }
    throw new JmError(500, 'Impossibile creare la cartella dati: imposta data_dir in config.php');
}

/** Cartella pubblica del sito (es. /var/www/vhosts/<dominio>/httpdocs) */
function web_root(string $appDir): string
{
    $app = realpath($appDir) ?: $appDir;
    $doc = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
    if ($doc && str_starts_with($app . '/', rtrim($doc, '/') . '/')) return rtrim($doc, '/');
    for ($d = $app; $d !== dirname($d); $d = dirname($d)) {
        if (basename($d) === 'httpdocs') return $d;   // Plesk
    }
    return dirname($app);
}

function protect_dir(string $dir): void
{
    if (!is_file("$dir/.htaccess")) @file_put_contents("$dir/.htaccess", "Require all denied\nDeny from all\n");
    if (!is_file("$dir/index.html")) @file_put_contents("$dir/index.html", '');
}

function db_file(): string
{
    $dir = data_dir()['dir'];
    $existing = glob($dir . '/justme-*.sqlite') ?: [];
    if ($existing) return $existing[0];
    // nome casuale: non indovinabile nemmeno se la cartella fosse raggiungibile dal web
    return $dir . '/justme-' . bin2hex(random_bytes(12)) . '.sqlite';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!extension_loaded('pdo_sqlite')) throw new JmError(500, 'Estensione PHP pdo_sqlite mancante');
    $pdo = new PDO('sqlite:' . db_file(), null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 10,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 10000');
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS days (
          date TEXT PRIMARY KEY, open INTEGER NOT NULL, capacity INTEGER NOT NULL, updated_at TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS bookings (
          id TEXT PRIMARY KEY, date TEXT NOT NULL, first_name TEXT NOT NULL, last_name TEXT NOT NULL,
          email TEXT NOT NULL, phone TEXT, guests INTEGER NOT NULL, amount_cents INTEGER NOT NULL,
          status TEXT NOT NULL, lang TEXT, stripe_session_id TEXT, stripe_payment_intent TEXT, refund_id TEXT,
          created_at TEXT NOT NULL, hold_until TEXT NOT NULL, confirmed_at TEXT, refunded_at TEXT
        );
        CREATE INDEX IF NOT EXISTS bookings_date ON bookings(date, status);
        CREATE UNIQUE INDEX IF NOT EXISTS bookings_session ON bookings(stripe_session_id);
        CREATE INDEX IF NOT EXISTS bookings_pi ON bookings(stripe_payment_intent);
        CREATE TABLE IF NOT EXISTS rate_hits (ip TEXT NOT NULL, ts INTEGER NOT NULL);
        CREATE INDEX IF NOT EXISTS rate_hits_ip ON rate_hits(ip, ts);
    ");
    // migrazioni per database creati con versioni precedenti
    $cols = array_column($pdo->query('PRAGMA table_info(bookings)')->fetchAll(), 'name');
    if (!in_array('arrival_time', $cols, true)) $pdo->exec('ALTER TABLE bookings ADD COLUMN arrival_time TEXT');
    foreach (['mail_confirm_at', 'mail_notify_at', 'mail_refund_at'] as $c) {
        if (!in_array($c, $cols, true)) $pdo->exec("ALTER TABLE bookings ADD COLUMN $c TEXT");
    }
    // orari di arrivo segnati sold out dal pannello (es. "20:00,20:15")
    $dayCols = array_column($pdo->query('PRAGMA table_info(days)')->fetchAll(), 'name');
    if (!in_array('closed_slots', $dayCols, true)) $pdo->exec("ALTER TABLE days ADD COLUMN closed_slots TEXT NOT NULL DEFAULT ''");
    // giornata speciale: anticipo a persona impostato dal pannello per quella data (centesimi; NULL = tariffa normale)
    if (!in_array('deposit_cents', $dayCols, true)) $pdo->exec('ALTER TABLE days ADD COLUMN deposit_cents INTEGER');
    // marketing: paese (dal prefisso), provenienza (campagna), consenso dato in fase di prenotazione
    foreach (['country' => 'TEXT', 'source' => 'TEXT', 'marketing_consent' => 'INTEGER NOT NULL DEFAULT 0', 'consent_text' => 'TEXT', 'fee_cents' => 'INTEGER NOT NULL DEFAULT 0', 'policy_text' => 'TEXT', 'arrived' => 'TEXT', 'arrived_at' => 'TEXT'] as $c => $type) {
        if (!in_array($c, $cols, true)) $pdo->exec("ALTER TABLE bookings ADD COLUMN $c $type");
    }
    $pdo->exec("
        CREATE INDEX IF NOT EXISTS bookings_email ON bookings(email);
        CREATE INDEX IF NOT EXISTS bookings_source ON bookings(source);
        CREATE TABLE IF NOT EXISTS customers (
          email TEXT PRIMARY KEY,
          first_name TEXT, last_name TEXT, phone TEXT, lang TEXT, country TEXT,
          visits INTEGER NOT NULL DEFAULT 0,            -- prenotazioni confermate
          total_guests INTEGER NOT NULL DEFAULT 0,
          max_guests INTEGER NOT NULL DEFAULT 0,
          total_paid_cents INTEGER NOT NULL DEFAULT 0,  -- anticipi pagati (rimborsi esclusi)
          visits_weekend INTEGER NOT NULL DEFAULT 0,    -- venerdì e sabato
          visits_midweek INTEGER NOT NULL DEFAULT 0,    -- da martedì a giovedì
          first_visit TEXT, last_visit TEXT,
          marketing_consent INTEGER NOT NULL DEFAULT 0,
          consent_at TEXT, consent_text TEXT, consent_source TEXT,
          unsubscribed_at TEXT,
          token TEXT NOT NULL,                          -- per il link personale di disiscrizione
          created_at TEXT NOT NULL, updated_at TEXT NOT NULL
        );
        CREATE UNIQUE INDEX IF NOT EXISTS customers_token ON customers(token);
        CREATE INDEX IF NOT EXISTS customers_last_visit ON customers(last_visit);
    ");
    // prima esecuzione: crea i profili clienti dalle prenotazioni già presenti
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 2) {
        foreach ($pdo->query("SELECT DISTINCT email FROM bookings WHERE status IN ('confirmed','refunded')")->fetchAll(PDO::FETCH_COLUMN) as $email) {
            refresh_customer((string) $email);
        }
        $pdo->exec('PRAGMA user_version = 2');
    }
    return $pdo;
}

function q(string $sql, array $args = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st;
}

// ---------- giorni ----------
function get_day_settings(string $date): array
{
    $row = q('SELECT * FROM days WHERE date = ?', [$date])->fetch();
    $own = $row && $row['deposit_cents'] !== null && (int) $row['deposit_cents'] > 0 ? (int) $row['deposit_cents'] : null;
    $eff = deposit_cents($date);
    // depositEur = anticipo a persona in vigore; depositSpecial = diverso dalla tariffa del giorno della settimana;
    // depositSpecialEur = valore impostato dal pannello per questa data (null = nessuno: vale il config)
    $dep = ['depositEur' => $eff / 100, 'depositSpecial' => $eff !== deposit_weekday_cents($date), 'depositSpecialEur' => $own === null ? null : $own / 100];
    if ($row) return ['date' => $date, 'open' => (bool) $row['open'], 'capacity' => (int) $row['capacity'], 'closedSlots' => parse_slots((string) ($row['closed_slots'] ?? '')), 'custom' => true] + $dep;
    return ['date' => $date, 'open' => (bool) cfg('default_open'), 'capacity' => (int) cfg('default_capacity'), 'closedSlots' => [], 'custom' => false] + $dep;
}

/** Anticipo speciale impostato dal pannello per una data, in centesimi (null = nessuno) */
function day_deposit_cents(string $date): ?int
{
    $v = q('SELECT deposit_cents FROM days WHERE date = ?', [$date])->fetchColumn();
    return $v !== false && $v !== null && (int) $v > 0 ? (int) $v : null;
}

/** Anticipo speciale più alto impostato dal pannello da una data in poi, in centesimi (0 = nessuno) */
function days_deposit_max_cents(string $from): int
{
    return (int) q('SELECT COALESCE(MAX(deposit_cents), 0) FROM days WHERE date >= ?', [$from])->fetchColumn();
}

/** "20:00,20:15" -> ['20:00','20:15'] (solo orari validi, ordinati, senza doppioni) */
function parse_slots(string $s): array
{
    $out = array_values(array_unique(array_filter(array_map('trim', explode(',', $s)), static fn ($x) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $x))));
    sort($out);
    return $out;
}

/** Pax già prenotati (confermati + in pagamento) per ogni orario di arrivo del giorno */
function slot_guests(string $date): array
{
    $out = [];
    foreach (q("SELECT arrival_time, SUM(guests) AS pax FROM bookings
                WHERE date = ? AND arrival_time IS NOT NULL AND (status = 'confirmed' OR (status = 'pending' AND hold_until > ?))
                GROUP BY arrival_time", [$date, now_iso()]) as $r) $out[$r['arrival_time']] = (int) $r['pax'];
    return $out;
}

function get_day_status(string $date): array
{
    $s = get_day_settings($date);
    $p = q("SELECT
              COALESCE(SUM(CASE WHEN status = 'confirmed' THEN guests END), 0) AS confirmed_pax,
              COALESCE(SUM(CASE WHEN status = 'pending' AND hold_until > ? THEN guests END), 0) AS pending_pax,
              COALESCE(SUM(CASE WHEN status = 'confirmed' THEN 1 END), 0) AS confirmed_count,
              COALESCE(SUM(CASE WHEN status = 'confirmed' AND arrived = 'yes' THEN guests END), 0) AS arrived_pax,
              COALESCE(SUM(CASE WHEN status = 'confirmed' AND arrived = 'yes' THEN 1 END), 0) AS arrived_count,
              COALESCE(SUM(CASE WHEN status = 'confirmed' AND arrived = 'no' THEN guests END), 0) AS noshow_pax,
              COALESCE(SUM(CASE WHEN status = 'confirmed' AND arrived = 'no' THEN 1 END), 0) AS noshow_count,
              COALESCE(SUM(CASE WHEN status = 'refunded' THEN guests END), 0) AS refunded_pax,
              COALESCE(SUM(CASE WHEN status = 'refunded' THEN 1 END), 0) AS refunded_count
            FROM bookings WHERE date = ?", [now_iso(), $date])->fetch();
    return $s + [
        'confirmedPax' => (int) $p['confirmed_pax'],
        'pendingPax' => (int) $p['pending_pax'],
        'confirmedBookings' => (int) $p['confirmed_count'],
        'arrivedPax' => (int) $p['arrived_pax'], 'arrivedBookings' => (int) $p['arrived_count'],
        'noShowPax' => (int) $p['noshow_pax'], 'noShowBookings' => (int) $p['noshow_count'],
        'refundedPax' => (int) $p['refunded_pax'], 'refundedBookings' => (int) $p['refunded_count'],
        'remaining' => max(0, $s['capacity'] - (int) $p['confirmed_pax'] - (int) $p['pending_pax']),
    ];
}

/** $depositCents: false = non toccare; null o 0 = torna alla tariffa normale; intero = anticipo speciale a persona (centesimi) */
function set_day_settings(string $date, ?bool $open, ?int $capacity, ?array $closedSlots = null, $depositCents = false): array
{
    $cur = get_day_settings($date);
    $dep = $depositCents === false ? ($cur['depositSpecialEur'] === null ? null : (int) round($cur['depositSpecialEur'] * 100)) : ((int) $depositCents > 0 ? (int) $depositCents : null);
    q('INSERT INTO days (date, open, capacity, closed_slots, deposit_cents, updated_at) VALUES (?, ?, ?, ?, ?, ?)
       ON CONFLICT(date) DO UPDATE SET open = excluded.open, capacity = excluded.capacity, closed_slots = excluded.closed_slots, deposit_cents = excluded.deposit_cents, updated_at = excluded.updated_at', [
        $date,
        ($open ?? $cur['open']) ? 1 : 0,
        $capacity ?? $cur['capacity'],
        implode(',', parse_slots(implode(',', $closedSlots ?? $cur['closedSlots']))),
        $dep,
        now_iso(),
    ]);
    return get_day_status($date);
}

/**
 * Segna come sold out 2-3 orari a caso in ogni serata aperta (da oggi all'ultima data prenotabile),
 * preferendo le ore di punta. Salta le serate che hanno già orari sold out e gli orari con prenotazioni.
 */
function random_sold_out(): array
{
    $days = 0; $slots = 0;
    $all = arrival_slots();
    foreach (date_range(booking_first_date(), booking_last_date(), 400) as $date) {
        $s = get_day_settings($date);
        if (!$s['open'] || $s['closedSlots']) continue;
        $booked = slot_guests($date);
        $cand = array_values(array_filter($all, static fn ($t) => !isset($booked[$t])));
        $want = min(random_int(2, 3), intdiv(count($all), 2), count($cand));
        $pick = [];
        while (count($pick) < $want) {
            $pool = [];
            foreach ($cand as $t) if (!in_array($t, $pick, true)) $pool = array_merge($pool, array_fill(0, $t >= '20:30' && $t <= '21:30' ? 3 : 1, $t));
            $pick[] = $pool[random_int(0, count($pool) - 1)];
        }
        if (!$pick) continue;
        set_day_settings($date, null, null, $pick);
        $days++; $slots += count($pick);
    }
    return ['days' => $days, 'slots' => $slots];
}

/** null se prenotabile, altrimenti la chiave del motivo */
function booking_window_check(string $date): ?string
{
    $today = rome_today();
    if ($date < $today) return 'past';
    if ($date < booking_first_date()) return 'not_open';
    if ($date > booking_last_date()) return 'too_far';
    if ($date === $today && (rome_hhmm() >= (string) cfg('same_day_cutoff') || !arrival_slots_for($date))) return 'today_closed';
    return null;
}

// ---------- prenotazioni ----------
/** Blocca i posti in modo atomico (niente overbooking con richieste simultanee) */
function reserve_seats(array $b, string $lang): void
{
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $st = get_day_status($b['date']);
        if (!$st['open']) throw new JmError(409, t('closed', $lang));
        if ($st['remaining'] < $b['guests']) {
            throw new JmError(409, $st['remaining'] > 0 ? t('only_left', $lang, ['n' => $st['remaining']]) : t('sold_out', $lang));
        }
        q("INSERT INTO bookings (id, date, arrival_time, first_name, last_name, email, phone, guests, amount_cents, fee_cents, status, lang, created_at, hold_until, country, source, marketing_consent, consent_text, policy_text)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?, ?, ?, ?)", [
            $b['id'], $b['date'], $b['arrival_time'], $b['first_name'], $b['last_name'], $b['email'], $b['phone'],
            $b['guests'], $b['amount_cents'], $b['fee_cents'] ?? 0, $lang, now_iso(), iso_in(31 * 60),
            $b['country'] ?? null, $b['source'] ?? null, !empty($b['marketing_consent']) ? 1 : 0, $b['consent_text'] ?? null, $b['policy_text'] ?? null,
        ]);
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}

function get_booking(string $id): ?array { return q('SELECT * FROM bookings WHERE id = ?', [$id])->fetch() ?: null; }
function get_booking_by_session(string $sid): ?array { return q('SELECT * FROM bookings WHERE stripe_session_id = ?', [$sid])->fetch() ?: null; }
function find_by_payment_intent(string $pi): ?array { return q('SELECT * FROM bookings WHERE stripe_payment_intent = ?', [$pi])->fetch() ?: null; }

function attach_session(string $id, string $sid): void { q('UPDATE bookings SET stripe_session_id = ? WHERE id = ?', [$sid, $id]); }
function delete_pending(string $id): void { q("DELETE FROM bookings WHERE id = ? AND status = 'pending'", [$id]); }

function mark_confirmed(string $id, ?string $pi): ?array
{
    q("UPDATE bookings SET status = 'confirmed', stripe_payment_intent = COALESCE(?, stripe_payment_intent),
       confirmed_at = COALESCE(confirmed_at, ?) WHERE id = ? AND status IN ('pending','expired')", [$pi, now_iso(), $id]);
    return get_booking($id);
}
function mark_expired(string $id): void { q("UPDATE bookings SET status = 'expired' WHERE id = ? AND status = 'pending'", [$id]); }
function mark_refunded(string $id, ?string $refundId): ?array
{
    q("UPDATE bookings SET status = 'refunded', refund_id = COALESCE(?, refund_id), refunded_at = COALESCE(refunded_at, ?)
       WHERE id = ? AND status = 'confirmed'", [$refundId, now_iso(), $id]);
    return get_booking($id);
}

function list_bookings(array $f): array
{
    $where = [];
    $args = [];
    foreach (['date' => 'date = ?', 'from' => 'date >= ?', 'to' => 'date <= ?'] as $k => $sql) {
        if (!empty($f[$k])) { $where[] = $sql; $args[] = $f[$k]; }
    }
    $status = $f['status'] ?? 'confirmed';
    if ($status !== 'all') {
        $list = array_values(array_filter(array_map('trim', explode(',', (string) $status))));
        $where[] = 'status IN (' . implode(',', array_fill(0, count($list), '?')) . ')';
        array_push($args, ...$list);
    }
    if (!empty($f['q'])) {
        $where[] = "(first_name || ' ' || last_name || ' ' || email || ' ' || COALESCE(phone,'') || ' ' || id) LIKE ?";
        $args[] = '%' . $f['q'] . '%';
    }
    $limit = min(max((int) ($f['limit'] ?? 500), 1), 2000);
    $sql = 'SELECT * FROM bookings' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY date ASC, COALESCE(arrival_time, '99:99') ASC, created_at ASC LIMIT $limit";
    return q($sql, $args)->fetchAll();
}

function public_booking(?array $b): ?array
{
    if (!$b) return null;
    return [
        'id' => $b['id'], 'date' => $b['date'], 'arrivalTime' => $b['arrival_time'] ?? null, 'firstName' => $b['first_name'], 'lastName' => $b['last_name'],
        'email' => $b['email'], 'phone' => $b['phone'], 'guests' => (int) $b['guests'],
        'amountEur' => $b['amount_cents'] / 100, 'feeEur' => ((int) ($b['fee_cents'] ?? 0)) / 100, 'status' => $b['status'], 'lang' => $b['lang'],
        'freeCancel' => within_free_cancel((string) $b['date'], $b['arrival_time'] ?? null),
        'arrived' => $b['arrived'] ?? null, 'arrivedAt' => $b['arrived_at'] ?? null, // 'yes' presentato, 'no' non presentato, null da segnare
        'createdAt' => $b['created_at'], 'confirmedAt' => $b['confirmed_at'], 'refundedAt' => $b['refunded_at'],
        'stripePaymentIntent' => $b['stripe_payment_intent'], 'stripeSessionId' => $b['stripe_session_id'], 'refundId' => $b['refund_id'],
        'mailConfirmAt' => $b['mail_confirm_at'] ?? null, 'mailRefundAt' => $b['mail_refund_at'] ?? null,
        'country' => $b['country'] ?? null, 'source' => $b['source'] ?? null, 'marketingConsent' => !empty($b['marketing_consent']),
    ];
}

// =============================================================================
// Clienti e marketing
// =============================================================================

/**
 * Ricalcola il profilo del cliente dalle sue prenotazioni confermate.
 * Si chiama a ogni conferma e a ogni rimborso. Il consenso marketing non viene toccato qui.
 */
function refresh_customer(string $email): void
{
    $email = strtolower(trim($email));
    if ($email === '') return;
    // le mancate presentazioni (arrived = 'no') non contano come visite
    $rows = q("SELECT * FROM bookings WHERE email = ? AND status = 'confirmed' AND COALESCE(arrived, '') <> 'no' ORDER BY date ASC", [$email])->fetchAll();
    $all = q("SELECT * FROM bookings WHERE email = ? AND status IN ('confirmed','refunded') ORDER BY created_at DESC LIMIT 1", [$email])->fetch();
    $exists = q('SELECT 1 FROM customers WHERE email = ?', [$email])->fetchColumn();
    if (!$all && !$exists) return;

    $visits = count($rows); $guests = 0; $max = 0; $paid = 0; $wkend = 0; $mid = 0;
    foreach ($rows as $r) {
        $guests += (int) $r['guests']; $max = max($max, (int) $r['guests']); $paid += (int) $r['amount_cents'];
        $dow = (int) date('N', strtotime($r['date'] . ' 12:00:00'));   // 1 = lunedì … 7 = domenica
        if ($dow === 5 || $dow === 6) $wkend++;
        elseif ($dow >= 2 && $dow <= 4) $mid++;
    }
    $latest = $all ?: [];
    $now = now_iso();
    q("INSERT INTO customers (email, first_name, last_name, phone, lang, country, visits, total_guests, max_guests, total_paid_cents,
                              visits_weekend, visits_midweek, first_visit, last_visit, token, created_at, updated_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
       ON CONFLICT(email) DO UPDATE SET
         first_name = COALESCE(excluded.first_name, first_name), last_name = COALESCE(excluded.last_name, last_name),
         phone = COALESCE(excluded.phone, phone), lang = COALESCE(excluded.lang, lang), country = COALESCE(excluded.country, country),
         visits = excluded.visits, total_guests = excluded.total_guests, max_guests = excluded.max_guests,
         total_paid_cents = excluded.total_paid_cents, visits_weekend = excluded.visits_weekend, visits_midweek = excluded.visits_midweek,
         first_visit = excluded.first_visit, last_visit = excluded.last_visit, updated_at = excluded.updated_at", [
        $email, $latest['first_name'] ?? null, $latest['last_name'] ?? null, $latest['phone'] ?? null, $latest['lang'] ?? null, $latest['country'] ?? null,
        $visits, $guests, $max, $paid, $wkend, $mid,
        $rows ? $rows[0]['date'] : null, $rows ? $rows[$visits - 1]['date'] : null,
        bin2hex(random_bytes(16)), $now, $now,
    ]);
}

/** Registra il consenso marketing dato nel modulo (solo per prenotazioni pagate) */
function record_consent(array $b): void
{
    if (empty($b['marketing_consent']) || $b['status'] !== 'confirmed') return;
    q("UPDATE customers SET marketing_consent = 1, consent_at = ?, consent_text = ?, consent_source = ?, unsubscribed_at = NULL, updated_at = ?
       WHERE email = ? AND (marketing_consent = 0 OR consent_at IS NULL)", [
        $b['confirmed_at'] ?: now_iso(), $b['consent_text'], 'prenotazione ' . $b['id'], now_iso(), strtolower($b['email']),
    ]);
}

/** Aggiorna il profilo cliente dopo un cambio di stato della prenotazione */
function sync_customer(?array $b): void
{
    if (!$b) return;
    try {
        refresh_customer((string) $b['email']);
        record_consent($b);
    } catch (Throwable $e) {
        error_log('[justme] profilo cliente ' . $b['id'] . ': ' . $e->getMessage());
    }
}

/** Segmenti: chiave => [etichetta, condizione SQL] */
function customer_segments(): array
{
    $regular = max(2, (int) cfg('segment_regular_visits'));
    $lapsed = add_days(rome_today(), -max(1, (int) cfg('segment_lapsed_days')));
    $group = max(2, (int) cfg('segment_group_size'));
    return [
        'all' => ['Tutti', '1 = 1'],
        'consent' => ['Con consenso marketing', 'marketing_consent = 1 AND unsubscribed_at IS NULL'],
        'regular' => ['Clienti abituali', "visits >= $regular"],
        'lapsed' => ['Da riconquistare', "visits >= 1 AND last_visit < '$lapsed'"],
        'foreign' => ['Turisti e stranieri', "((country IS NOT NULL AND country <> 'it') OR lang = 'en')"],
        'groups' => ['Gruppi', "max_guests >= $group"],
        'weekend' => ['Weekend', 'visits_weekend > 0 AND visits_weekend >= visits_midweek'],
        'midweek' => ['Infrasettimanali', 'visits_midweek > visits_weekend'],
    ];
}

function list_customers(array $f): array
{
    $seg = customer_segments();
    $key = isset($seg[$f['segment'] ?? '']) ? $f['segment'] : 'all';
    $where = [$seg[$key][1]];
    $args = [];
    if (!empty($f['consent_only'])) $where[] = $seg['consent'][1];
    if (!empty($f['q'])) {
        $where[] = "(COALESCE(first_name,'') || ' ' || COALESCE(last_name,'') || ' ' || email || ' ' || COALESCE(phone,'')) LIKE ?";
        $args[] = '%' . $f['q'] . '%';
    }
    $limit = min(max((int) ($f['limit'] ?? 500), 1), 20000);
    $order = ($f['order'] ?? '') === 'name' ? 'last_name, first_name' : 'last_visit DESC, visits DESC';
    return q('SELECT * FROM customers WHERE ' . implode(' AND ', $where) . " ORDER BY $order LIMIT $limit", $args)->fetchAll();
}

/** Numero di clienti per segmento (rispetta il filtro "solo con consenso") */
function segment_counts(bool $consentOnly = false): array
{
    $out = [];
    $extra = $consentOnly ? ' AND (' . customer_segments()['consent'][1] . ')' : '';
    foreach (customer_segments() as $k => [$label, $cond]) {
        $out[$k] = ['label' => $label, 'count' => (int) q("SELECT COUNT(*) FROM customers WHERE ($cond)$extra")->fetchColumn()];
    }
    return $out;
}

/** Tag dei segmenti a cui appartiene un cliente (per l'esportazione) */
function customer_tags(array $c): array
{
    $tags = [];
    foreach (customer_segments() as $k => [$label, $cond]) {
        if (in_array($k, ['all', 'consent'], true)) continue;
        if (q("SELECT 1 FROM customers WHERE email = ? AND ($cond)", [$c['email']])->fetchColumn()) $tags[] = $label;
    }
    return $tags;
}

function public_customer(array $c): array
{
    return [
        'email' => $c['email'], 'firstName' => $c['first_name'], 'lastName' => $c['last_name'], 'phone' => $c['phone'],
        'lang' => $c['lang'], 'language' => language_name($c['country'], $c['lang']), 'country' => $c['country'] ? strtoupper($c['country']) : null,
        'visits' => (int) $c['visits'], 'totalGuests' => (int) $c['total_guests'], 'maxGuests' => (int) $c['max_guests'],
        'totalPaidEur' => $c['total_paid_cents'] / 100, 'weekendVisits' => (int) $c['visits_weekend'], 'midweekVisits' => (int) $c['visits_midweek'],
        'firstVisit' => $c['first_visit'], 'lastVisit' => $c['last_visit'],
        'marketingConsent' => (bool) $c['marketing_consent'] && !$c['unsubscribed_at'],
        'consentAt' => $c['consent_at'], 'consentSource' => $c['consent_source'], 'unsubscribedAt' => $c['unsubscribed_at'],
    ];
}

/** Prenotazioni confermate per provenienza (campagna) */
function campaign_stats(?string $from = null, ?string $to = null): array
{
    $where = ["status = 'confirmed'"]; $args = [];
    if ($from) { $where[] = 'substr(confirmed_at, 1, 10) >= ?'; $args[] = $from; }
    if ($to) { $where[] = 'substr(confirmed_at, 1, 10) <= ?'; $args[] = $to; }
    return array_map(static fn ($r) => [
        'source' => $r['src'], 'bookings' => (int) $r['n'], 'guests' => (int) $r['g'], 'depositsEur' => $r['c'] / 100,
        'firstBooking' => $r['first_at'], 'lastBooking' => $r['last_at'],
    ], q("SELECT COALESCE(source, '') AS src, COUNT(*) AS n, SUM(guests) AS g, SUM(amount_cents) AS c,
                 MIN(confirmed_at) AS first_at, MAX(confirmed_at) AS last_at
          FROM bookings WHERE " . implode(' AND ', $where) . ' GROUP BY src ORDER BY n DESC', $args)->fetchAll());
}

/** Segna se il cliente si è presentato: 'yes', 'no' oppure null (da segnare). Solo prenotazioni confermate. */
function set_arrival(string $id, ?string $value): array
{
    $b = get_booking($id);
    if (!$b) throw new JmError(404, 'Prenotazione non trovata');
    if ($b['status'] !== 'confirmed') throw new JmError(409, 'Si può segnare la presenza solo di una prenotazione confermata');
    if ($value !== null && !in_array($value, ['yes', 'no'], true)) throw new JmError(400, 'Valore non valido: usa yes, no oppure null');
    q('UPDATE bookings SET arrived = ?, arrived_at = ? WHERE id = ?', [$value, $value === null ? null : now_iso(), $id]);
    $b = get_booking($id);
    refresh_customer((string) $b['email']); // le mancate presentazioni non contano come visite
    return $b;
}

/** Inizio del giorno (fuso Europe/Rome) in ISO UTC, per confrontarlo con created_at/confirmed_at/refunded_at */
function rome_day_start_utc(string $date): string
{
    return (new DateTimeImmutable($date . ' 00:00:00', new DateTimeZone('Europe/Rome')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
}

/**
 * Riepilogo per i report.
 *  - service: serate dal $from al $to (data della cena): prenotazioni confermate, coperti, anticipi, fee, rimborsi, e il dettaglio per serata;
 *  - received: movimenti avvenuti nel periodo (fuso Europe/Rome): nuove prenotazioni pagate e rimborsi fatti, per qualsiasi serata.
 */
function booking_summary(string $from, string $to): array
{
    $agg = static fn (string $where, array $args) => q("SELECT COUNT(*) AS n, COALESCE(SUM(guests), 0) AS g, COALESCE(SUM(amount_cents), 0) AS c, COALESCE(SUM(fee_cents), 0) AS f
                                                         FROM bookings WHERE $where", $args)->fetch();
    $fmt = static fn (array $r) => ['bookings' => (int) $r['n'], 'guests' => (int) $r['g'], 'depositsEur' => $r['c'] / 100, 'feesEur' => $r['f'] / 100];

    $conf = $agg("status = 'confirmed' AND date BETWEEN ? AND ?", [$from, $to]);
    $ref = $agg("status = 'refunded' AND date BETWEEN ? AND ?", [$from, $to]);
    $arr = $agg("status = 'confirmed' AND arrived = 'yes' AND date BETWEEN ? AND ?", [$from, $to]);
    $nos = $agg("status = 'confirmed' AND arrived = 'no' AND date BETWEEN ? AND ?", [$from, $to]);
    $days = [];
    foreach (date_range($from, $to, 62) as $d) {
        $st = get_day_status($d);
        $days[] = [
            'date' => $d, 'open' => $st['open'], 'capacity' => $st['capacity'], 'confirmedPax' => $st['confirmedPax'],
            'remaining' => $st['remaining'], 'closedSlots' => $st['closedSlots'] ?? [],
            'arrivedPax' => $st['arrivedPax'], 'noShowPax' => $st['noShowPax'],
            'bookings' => (int) q("SELECT COUNT(*) FROM bookings WHERE date = ? AND status = 'confirmed'", [$d])->fetchColumn(),
        ];
    }

    $a = rome_day_start_utc($from);
    $b = rome_day_start_utc(add_days($to, 1));
    $new = $agg("status IN ('confirmed', 'refunded') AND confirmed_at >= ? AND confirmed_at < ?", [$a, $b]);
    $refunds = $agg("status = 'refunded' AND refunded_at >= ? AND refunded_at < ?", [$a, $b]);

    return [
        'from' => $from, 'to' => $to, 'timezone' => 'Europe/Rome',
        'service' => ['confirmed' => $fmt($conf), 'refunded' => $fmt($ref), 'arrived' => $fmt($arr), 'noShow' => $fmt($nos), 'days' => $days, 'daysTruncated' => count(date_range($from, $to, 400)) > 62],
        'received' => ['newPaidBookings' => $fmt($new), 'refundsMade' => $fmt($refunds)],
    ];
}

function unsubscribe_url(array $c): string
{
    return public_url() . '/unsubscribe.php?t=' . rawurlencode((string) $c['token']);
}

/** max 12 tentativi di prenotazione per IP ogni 10 minuti */
function rate_limit(string $lang): void
{
    $now = time();
    if (random_int(1, 50) === 1) q('DELETE FROM rate_hits WHERE ts < ?', [$now - 3600]);
    $n = (int) q('SELECT COUNT(*) FROM rate_hits WHERE ip = ? AND ts > ?', [client_ip(), $now - 600])->fetchColumn();
    if ($n >= 12) throw new JmError(429, t('too_many', $lang));
    q('INSERT INTO rate_hits (ip, ts) VALUES (?, ?)', [client_ip(), $now]);
}
