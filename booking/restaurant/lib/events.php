<?php
/**
 * Notifiche in uscita ("impulsi") verso un servizio esterno, per esempio il relay WhatsApp di Codex.
 *
 * A ogni prenotazione nuova (pagata), modificata o cancellata (rimborsata) si invia una POST JSON a
 * cfg('events_url'), firmata con cfg('events_secret') come i webhook di Stripe:
 *   X-Justme-Signature: t=<unix>,v1=<hex hmac_sha256(secret, "<t>.<body>")>
 * Il corpo contiene l'evento, la prenotazione e un testo già pronto per WhatsApp (campo "message").
 *
 * Gli invii passano da una coda (tabella events_outbox): se il servizio non risponde 2xx si riprova
 * più tardi (1, 5, 15, 60 min, 3 h, 12 h), alla prima richiesta utile al sito.
 */
declare(strict_types=1);

if (!defined('JM_APP')) { http_response_code(404); exit; }

const EVENT_RETRY_MIN = [1, 5, 15, 60, 180, 720];

function events_enabled(): bool
{
    return preg_match('#^https?://#i', (string) cfg('events_url')) === 1;
}

function events_table(): void
{
    static $done = false;
    if ($done) return;
    db()->exec("CREATE TABLE IF NOT EXISTS events_outbox (
        id TEXT PRIMARY KEY, dedupe TEXT UNIQUE, type TEXT NOT NULL, payload TEXT NOT NULL,
        created_at TEXT NOT NULL, attempts INTEGER NOT NULL DEFAULT 0, next_at INTEGER NOT NULL DEFAULT 0,
        sent_at TEXT, last_error TEXT)");
    db()->exec('CREATE INDEX IF NOT EXISTS events_due ON events_outbox(sent_at, next_at)');
    $done = true;
}

/**
 * Accoda un evento e lo invia appena la risposta al client è partita.
 * $dedupe evita doppioni (es. "created:bk_x"): lo stesso evento non viene accodato due volte.
 */
function emit_event(string $type, array $b, array $changes = [], ?string $dedupe = null): void
{
    if (!events_enabled()) return;
    try {
        events_table();
        $id = 'evt_' . bin2hex(random_bytes(8));
        $payload = [
            'id' => $id,
            'type' => $type,
            'occurredAt' => now_iso(),
            'venue' => (string) cfg('venue_name'),
            'booking' => public_booking($b),
            'changes' => (object) $changes,
            'day' => event_day($b['date']),
            'message' => event_message($type, $b, $changes),
        ];
        q('INSERT OR IGNORE INTO events_outbox (id, dedupe, type, payload, created_at) VALUES (?, ?, ?, ?, ?)', [
            $id, $dedupe, $type, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), now_iso(),
        ]);
        events_flush_later();
    } catch (Throwable $e) {
        error_log('[justme] evento ' . $type . ': ' . $e->getMessage());
    }
}

function event_day(string $date): array
{
    $st = get_day_status($date);
    return ['date' => $date, 'capacity' => $st['capacity'], 'confirmedPax' => $st['confirmedPax'], 'remaining' => $st['remaining']];
}

/** Testo pronto per WhatsApp (*grassetto*), in italiano */
function event_message(string $type, array $b, array $changes = []): string
{
    $date = ucfirst(format_long_date($b['date'], 'it'));
    $when = $date . ($b['arrival_time'] ? ', ore ' . $b['arrival_time'] : '');
    $who = trim($b['first_name'] . ' ' . $b['last_name']) . ' · ' . $b['guests'] . ($b['guests'] == 1 ? ' persona' : ' persone');
    $deposit = eur_fmt($b['amount_cents'] / 100, 'it');
    $fee = (int) ($b['fee_cents'] ?? 0) > 0 ? ' + fee ' . eur_fmt($b['fee_cents'] / 100, 'it') : '';
    $day = event_day($b['date']);
    $occ = "Serata: {$day['confirmedPax']}/{$day['capacity']} coperti";

    switch ($type) {
        case 'booking.created':
            $lines = ['🆕 *Nuova prenotazione*', $when, $who, '📞 ' . fmt_phone($b['phone']), '✉️ ' . $b['email'], "Anticipo $deposit$fee", $occ];
            if (!empty($b['source'])) $lines[] = 'Campagna: ' . $b['source'];
            break;
        case 'booking.cancelled':
            $lines = ['❌ *Prenotazione cancellata*', $when, $who, '📞 ' . fmt_phone($b['phone']), "Anticipo rimborsato: $deposit", "Posti liberati: {$b['guests']} · $occ"];
            break;
        case 'booking.updated':
            $lines = ['✏️ *Prenotazione modificata*', $when, $who];
            $labels = ['email' => 'Email', 'phone' => 'Telefono', 'guests' => 'Ospiti', 'arrivalTime' => 'Orario', 'date' => 'Data'];
            foreach ($changes as $k => $c) $lines[] = ($labels[$k] ?? $k) . ': ' . ($c['from'] ?? '—') . ' → ' . ($c['to'] ?? '—');
            $lines[] = $occ;
            break;
        default:
            $lines = ['🔔 *Notifica di prova*', 'Il collegamento tra il sistema di prenotazione Justme e il relay funziona.', $when, $who];
    }
    $lines[] = 'Rif. ' . $b['id'];
    return implode("\n", $lines);
}

/** Dopo la risposta al client (PHP-FPM) invia gli eventi in coda e quelli da ritentare */
function events_flush_later(): void
{
    static $registered = false;
    if ($registered) return;
    $registered = true;
    register_shutdown_function(static function (): void {
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        events_flush(10);
    });
}

/** Invia fino a $limit eventi scaduti; restituisce l'esito dell'ultimo invio */
function events_flush(int $limit = 10): ?array
{
    if (!events_enabled()) return null;
    events_table();
    $last = null;
    $rows = q('SELECT * FROM events_outbox WHERE sent_at IS NULL AND attempts <= ? AND next_at <= ? ORDER BY created_at LIMIT ' . max(1, $limit),
        [count(EVENT_RETRY_MIN), time()])->fetchAll();
    foreach ($rows as $r) {
        // "prenota" la riga per evitare doppi invii da richieste parallele
        $lock = q('UPDATE events_outbox SET next_at = ? WHERE id = ? AND next_at = ? AND sent_at IS NULL', [time() + 120, $r['id'], $r['next_at']]);
        if ($lock->rowCount() !== 1) continue;
        [$ok, $info] = event_post((string) $r['payload'], (string) $r['type']);
        $attempts = (int) $r['attempts'] + 1;
        if ($ok) {
            q('UPDATE events_outbox SET sent_at = ?, attempts = ?, last_error = NULL WHERE id = ?', [now_iso(), $attempts, $r['id']]);
        } else {
            $delay = EVENT_RETRY_MIN[min($attempts - 1, count(EVENT_RETRY_MIN) - 1)] * 60;
            q('UPDATE events_outbox SET attempts = ?, next_at = ?, last_error = ? WHERE id = ?', [$attempts, time() + $delay, mb_substr($info, 0, 300), $r['id']]);
            error_log('[justme] evento ' . $r['type'] . ' non consegnato (tentativo ' . $attempts . '): ' . $info);
        }
        $last = ['ok' => $ok, 'info' => $info];
    }
    return $last;
}

/** POST firmata verso events_url; [ok, descrizione] */
function event_post(string $body, string $type): array
{
    $t = (string) time();
    $headers = [
        'Content-Type: application/json',
        'User-Agent: Justme-Booking/1.0',
        'X-Justme-Event: ' . $type,
    ];
    $secret = (string) cfg('events_secret');
    if ($secret !== '') $headers[] = 'X-Justme-Signature: t=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, $secret);
    $bearer = (string) cfg('events_bearer');
    if ($bearer !== '') $headers[] = 'Authorization: Bearer ' . $bearer;

    $ch = curl_init((string) cfg('events_url'));
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($resp === false) return [false, 'connessione non riuscita: ' . $err];
    if ($code < 200 || $code >= 300) return [false, "HTTP $code " . mb_substr(trim((string) $resp), 0, 200)];
    return [true, "HTTP $code"];
}

/** Stato della coda, per il pannello e la verifica */
function events_status(): array
{
    if (!events_enabled()) return ['enabled' => false];
    events_table();
    $r = q("SELECT SUM(sent_at IS NOT NULL) AS sent, SUM(sent_at IS NULL AND attempts <= ?) AS pending,
                   SUM(sent_at IS NULL AND attempts > ?) AS failed FROM events_outbox", [count(EVENT_RETRY_MIN), count(EVENT_RETRY_MIN)])->fetch();
    $lastErr = q('SELECT type, last_error, created_at FROM events_outbox WHERE sent_at IS NULL AND last_error IS NOT NULL ORDER BY created_at DESC LIMIT 1')->fetch() ?: null;
    return ['enabled' => true, 'sent' => (int) $r['sent'], 'pending' => (int) $r['pending'], 'failed' => (int) $r['failed'], 'lastError' => $lastErr];
}
