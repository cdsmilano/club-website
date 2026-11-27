<?php
declare(strict_types=1);

if (!defined('JM_APP')) { http_response_code(404); exit; }

date_default_timezone_set('Europe/Rome');
ini_set('display_errors', '0');

final class JmError extends Exception
{
    public int $status;
    public function __construct(int $status, string $message)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

/**
 * Legge le impostazioni. Dal file unico del dominio (config.php nella cartella principale del sito, diviso in sezioni)
 * se contiene la sezione "prenotazioni"; altrimenti dal vecchio config.php di questa cartella.
 * Nel file unico il server di posta sta nella sezione "posta", condivisa con il sito: vale anche qui, salvo che la
 * sezione "email_prenotazioni" indichi un proprio smtp_*.
 */
function cfg_load(): array
{
    $root = getenv('JM_ROOT_CONFIG') ?: dirname(__DIR__, 3) . '/config.php';
    if (is_file($root)) {
        $all = require $root;
        if (is_array($all) && isset($all['prenotazioni']) && is_array($all['prenotazioni'])) {
            $user = array_intersect_key((array) ($all['posta'] ?? []), array_flip(['smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass']));
            foreach (['prenotazioni', 'stripe', 'regole', 'email_prenotazioni', 'pagamenti', 'notifiche', 'altro_prenotazioni'] as $sec) {
                if (isset($all[$sec]) && is_array($all[$sec])) $user = array_merge($user, $all[$sec]);
            }
            return $user;
        }
    }
    $file = dirname(__DIR__) . '/config.php';
    if (!is_file($file)) {
        throw new JmError(503, 'Configurazione mancante: compila la sezione "prenotazioni" nel config.php della cartella principale del sito');
    }
    $user = require $file;
    return is_array($user) ? $user : [];
}

function cfg(string $key)
{
    static $cfg = null;
    if ($cfg === null) {
        $user = cfg_load();
        $cfg = array_merge([
            'admin_token' => '',
            'stripe_secret_key' => '',
            'stripe_publishable_key' => '',
            'stripe_webhook_secret' => '',
            'checkout_mode' => 'embedded',
            // Stripe Connect (piattaforma CDS): commissione per prenotazione che va sull'account CDS
            'connect_secret_key' => '', 'connect_publishable_key' => '', 'connect_client_id' => '',
            'connect_account' => '', 'connect_webhook_secret' => '',
            'transaction_fee_eur' => 1, 'transaction_fee_percent' => 0, 'transaction_fee_label' => 'Transaction fee',
            'deposit_eur_by_weekday' => ['lun' => 15, 'mar' => 15, 'mer' => 15, 'gio' => 15, 'ven' => 20, 'sab' => 20, 'dom' => 15],
            'deposit_eur_by_date' => [],   // giornate speciali: anticipo a persona per data, es. ['2027-08-14' => 200]
            'default_open' => false,
            'default_capacity' => 40,
            'max_guests_per_booking' => 20,
            'booking_days_ahead' => 90,
            'season_from' => '', 'season_to' => '',   // locale stagionale: periodo prenotabile (AAAA-MM-GG); vuoti = sempre aperto
            'same_day_cutoff' => '18:00',
            'arrival_first' => '20:00',
            'arrival_last' => '22:30',
            'arrival_step' => 15,
            'cancel_hours' => 6,     // cancellazione con rimborso dell'anticipo fino a N ore prima dell'arrivo
            'modify_minutes' => 10,  // modifiche (solo aggiunta di ospiti) fino a N minuti prima
            'arrival_extra' => ['23:00'],
            'events_url' => '', 'events_secret' => '', 'events_bearer' => '', // notifiche verso relay/Codex (lib/events.php) // orari in più dopo l'ultimo della serie (sempre presenti)
            'phone_countries' => ['it', 'gb', 'us', 'fr', 'de'],
            // link di pagamento (/booking/payments/): importi ammessi, eventuale fee per CDS, destinatari dell'avviso
            'payments_min_eur' => 15, 'payments_max_eur' => 0, 'payments_fee_eur' => 1, 'payments_fee_percent' => 0, 'payments_fee_absorbed' => false, 'payments_notify' => '', 'mail_notify_refund' => null,
            'mail_enabled' => true,
            'mail_from' => 'info@justmemilano.com',
            'mail_from_name' => 'Justme Milano',
            'mail_reply_to' => '',
            'mail_cc' => '',
            'mail_notify' => 'info@justmemilano.com',
            'smtp_host' => '',
            'smtp_port' => 587,
            'smtp_secure' => 'tls',
            'smtp_user' => '',
            'smtp_pass' => '',
            'venue_address' => 'Via Luigi Camoens, 20121 Milano',
            'venue_phone' => '+39 02 311 817',
            'venue_email' => 'info@justmemilano.com',
            'venue_website' => 'https://justmemilano.com',
            'calendar_duration_min' => 120,
            'privacy_url' => '',
            'segment_regular_visits' => 2,
            'segment_lapsed_days' => 90,
            'segment_group_size' => 6,
            'frame_ancestors' => "'self'",
            'venue_name' => 'Justme Milano',
            // locale senza ristorante: resta attivo solo il modulo dei link di pagamento (pannello con la sola scheda Pagamenti)
            'restaurant_enabled' => true,
            'online_booking' => true,   // false = prenotazioni online sospese: sito e widget mostrano solo il telefono; pannello, prenotazioni esistenti e link di pagamento restano attivi
            // aspetto di pagina di pagamento ed email: 'dark' (nero e oro) oppure 'light' (bianco e nero)
            'theme' => 'dark',
            'logo' => 'logo.png',          // logo su pagina di pagamento ed email (file in questa cartella)
            'logo_panel' => '',            // logo del pannello, che ha sempre fondo scuro (se vuoto: logo)
            'share_image' => 'share.png',  // anteprima quadrata dei link di pagamento (file in /booking/payments/)
            'public_url' => '',
            'data_dir' => '',
        ], is_array($user) ? $user : []);
        // valori di test da variabili d'ambiente (solo sviluppo locale)
        foreach (['JM_ADMIN_TOKEN' => 'admin_token', 'JM_DATA_DIR' => 'data_dir', 'JM_SAME_DAY_CUTOFF' => 'same_day_cutoff'] as $env => $k) {
            if (getenv($env) !== false) $cfg[$k] = getenv($env);
        }
    }
    return $cfg[$key] ?? null;
}

/** Testo esatto della casella del consenso marketing (viene salvato con il consenso) */
function consent_label(string $lang): string
{
    $venue = (string) cfg('venue_name');
    return $lang === 'en'
        ? "I would like to receive invitations to events, offers and news from $venue by email."
        : "Desidero ricevere via email inviti a eventi, offerte e novità da $venue.";
}

/** Punti della policy di prenotazione (mostrati nel form, salvati con la prenotazione, ripetuti nell'email) */
function policy_points(string $lang): array
{
    $h = (int) cfg('cancel_hours');
    $m = (int) cfg('modify_minutes');
    $phone = (string) cfg('venue_phone');
    $fee = function_exists('fee_cents') && fee_cents(10000) > 0 ? fee_label() : null;
    if ($lang === 'en') return array_values(array_filter([
        "Free cancellation up to $h hours before your arrival time: your deposit will be refunded.",
        "After that, or if you don't show up, the deposit is non-refundable.",
        "You can change your booking up to $m minutes before your arrival time, only to add guests: the number of guests cannot be reduced.",
        $fee ? "The $fee is non-refundable." : null,
        "To cancel or change your booking call $phone.",
    ]));
    return array_values(array_filter([
        "Cancellazione gratuita fino a $h ore prima dell'orario di arrivo: l'anticipo ti viene rimborsato.",
        "Dopo, o in caso di mancata presentazione, l'anticipo non è rimborsabile.",
        "Puoi modificare la prenotazione fino a $m minuti prima dell'orario di arrivo, solo per aggiungere ospiti: non è possibile ridurne il numero.",
        $fee ? "La $fee non è rimborsabile." : null,
        "Per cancellare o modificare chiama il $phone.",
    ]));
}

/** La prenotazione è ancora cancellabile con rimborso secondo la policy? */
function within_free_cancel(string $date, ?string $time): bool
{
    try {
        $arrival = new DateTimeImmutable($date . ' ' . ($time ?: (string) cfg('arrival_first')), new DateTimeZone('Europe/Rome'));
    } catch (Throwable $e) {
        return false;
    }
    return time() <= $arrival->getTimestamp() - (int) cfg('cancel_hours') * 3600;
}

/** Anticipo a persona per i giorni della settimana, in centesimi (chiavi lun…dom) */
function deposit_table(): array
{
    $def = ['lun' => 15, 'mar' => 15, 'mer' => 15, 'gio' => 15, 'ven' => 20, 'sab' => 20, 'dom' => 15];
    $cfg = cfg('deposit_eur_by_weekday');
    $out = [];
    foreach ($def as $k => $v) $out[$k] = (int) round(((float) (is_array($cfg) && isset($cfg[$k]) ? $cfg[$k] : $v)) * 100);
    return $out;
}

/** Anticipo a persona in centesimi per una data; senza data il minimo (per il testo "da … a persona") */
function deposit_cents(?string $date = null): int
{
    $t = deposit_table();
    if ($date === null || !is_valid_date($date)) return min($t);
    // giornata speciale: prima il valore impostato dal pannello per quella data, poi quello del config (deposit_eur_by_date)
    $day = function_exists('day_deposit_cents') ? day_deposit_cents($date) : null;
    if ($day !== null) return $day;
    $sp = cfg('deposit_eur_by_date');
    if (is_array($sp) && isset($sp[$date]) && is_numeric($sp[$date]) && $sp[$date] > 0) return (int) round(((float) $sp[$date]) * 100);
    return $t[['dom', 'lun', 'mar', 'mer', 'gio', 'ven', 'sab'][(int) date('w', strtotime($date . ' 12:00:00'))]];
}

/** Anticipo a persona del solo giorno della settimana (senza giornate speciali), in centesimi */
function deposit_weekday_cents(string $date): int
{
    return deposit_table()[['dom', 'lun', 'mar', 'mer', 'gio', 'ven', 'sab'][(int) date('w', strtotime($date . ' 12:00:00'))]];
}

/** Anticipo più alto tra tariffe settimanali e giornate speciali da oggi in poi (per il testo "da … a persona") */
function deposit_max_cents(): int
{
    $max = max(deposit_table());
    $today = rome_today();
    $sp = cfg('deposit_eur_by_date');
    if (is_array($sp)) foreach ($sp as $d => $v) if (is_string($d) && $d >= $today && is_numeric($v)) $max = max($max, (int) round(((float) $v) * 100));
    if (function_exists('days_deposit_max_cents')) $max = max($max, days_deposit_max_cents($today));
    return $max;
}

/** Orari di arrivo prenotabili, es. ['20:00','20:15',...] (oltre la mezzanotte non supportato) */
function arrival_slots(): array
{
    $toMin = static function (string $hhmm): int { [$h, $m] = array_map('intval', explode(':', $hhmm) + [0, 0]); return $h * 60 + $m; };
    $first = $toMin((string) cfg('arrival_first'));
    $last = $toMin((string) cfg('arrival_last'));
    $step = max(5, (int) cfg('arrival_step'));
    $out = [];
    for ($t = $first; $t <= $last && $t < 24 * 60; $t += $step) $out[] = sprintf('%02d:%02d', intdiv($t, 60), $t % 60);
    foreach ((array) cfg('arrival_extra') as $x) if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $x)) $out[] = (string) $x;
    $out = array_values(array_unique($out));
    sort($out);
    return $out;
}

/** Orari ancora prenotabili per una data: esclude quelli sold out dal pannello e, per oggi, quelli già passati */
function arrival_slots_for(string $date): array
{
    $closed = get_day_settings($date)['closedSlots'];
    $now = $date === rome_today() ? rome_hhmm() : '';
    return array_values(array_filter(arrival_slots(), static fn ($s) => $s > $now && !in_array($s, $closed, true)));
}

function restaurant_enabled(): bool { return (bool) cfg('restaurant_enabled'); }

/** Prenotazioni online del ristorante aperte al pubblico (false = solo per telefono) */
function online_booking(): bool { return (bool) cfg('online_booking'); }

/**
 * Prima e ultima data prenotabile. Di norma da oggi a oggi + booking_days_ahead; per un locale stagionale
 * (season_from / season_to nel config) vale l'intera stagione, anche se è lontana: da oggi o dall'apertura fino alla chiusura.
 */
function booking_first_date(): string
{
    $from = (string) cfg('season_from');
    return is_valid_date($from) && $from > rome_today() ? $from : rome_today();
}
function booking_last_date(): string
{
    $to = (string) cfg('season_to');
    return is_valid_date($to) ? $to : add_days(rome_today(), (int) cfg('booking_days_ahead'));
}

/**
 * Lingua del cliente (nome in italiano, per lo staff) ricavata dal paese del prefisso telefonico: è la lingua principale
 * di quel paese. Senza paese, o per i paesi non in elenco, vale la lingua in cui è stata fatta la prenotazione.
 */
function language_name(?string $country, ?string $lang = null): string
{
    static $byLang = [
        'Italiano' => 'IT SM VA', 'Inglese' => 'GB IE US CA AU NZ ZA MT SG IN NG KE GH JM',
        'Francese' => 'FR MC BE LU SN CI MA TN DZ', 'Tedesco' => 'DE AT CH LI', 'Spagnolo' => 'ES MX AR CO CL PE VE EC UY PY BO CR PA DO GT CU',
        'Portoghese' => 'PT BR AO MZ', 'Olandese' => 'NL', 'Russo' => 'RU BY KZ', 'Ucraino' => 'UA', 'Polacco' => 'PL', 'Rumeno' => 'RO MD',
        'Albanese' => 'AL XK', 'Greco' => 'GR CY', 'Turco' => 'TR', 'Arabo' => 'AE SA QA KW BH OM EG JO LB IQ LY', 'Ebraico' => 'IL',
        'Cinese' => 'CN HK TW MO', 'Giapponese' => 'JP', 'Coreano' => 'KR', 'Svedese' => 'SE', 'Norvegese' => 'NO', 'Danese' => 'DK',
        'Finlandese' => 'FI', 'Ceco' => 'CZ', 'Slovacco' => 'SK', 'Ungherese' => 'HU', 'Croato' => 'HR', 'Serbo' => 'RS ME', 'Sloveno' => 'SI',
        'Bulgaro' => 'BG', 'Bosniaco' => 'BA', 'Macedone' => 'MK', 'Lituano' => 'LT', 'Lettone' => 'LV', 'Estone' => 'EE', 'Islandese' => 'IS',
        'Georgiano' => 'GE', 'Armeno' => 'AM', 'Azero' => 'AZ', 'Persiano' => 'IR', 'Thailandese' => 'TH', 'Vietnamita' => 'VN',
        'Indonesiano' => 'ID', 'Malese' => 'MY', 'Filippino' => 'PH', 'Urdu' => 'PK', 'Bengalese' => 'BD',
    ];
    $iso2 = strtoupper((string) $country);
    if ($iso2 !== '') foreach ($byLang as $name => $countries) if (in_array($iso2, explode(' ', $countries), true)) return $name;
    return $lang === 'en' ? 'Inglese' : 'Italiano';
}
function theme_light(): bool { return cfg('theme') === 'light'; }
/** Nome di un file immagine preso dalla configurazione: solo lettere, cifre, punto, trattino */
function asset_name(string $key, string $default): string
{
    $v = (string) cfg($key);
    return preg_match('/^[A-Za-z0-9._-]+\.(png|webp|jpg|svg)$/', $v) ? $v : $default;
}

function public_url(): string
{
    $u = (string) cfg('public_url');
    if ($u !== '') return rtrim($u, '/');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

// ---------- date (Europe/Rome) ----------
function rome_today(): string { return date('Y-m-d'); }
function rome_hhmm(): string { return date('H:i'); }
function now_iso(): string { return gmdate('Y-m-d\TH:i:s\Z'); }
function iso_in(int $seconds): string { return gmdate('Y-m-d\TH:i:s\Z', time() + $seconds); }

function is_valid_date($s): bool
{
    if (!is_string($s) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) return false;
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}
function add_days(string $date, int $n): string
{
    return (new DateTimeImmutable($date . ' 12:00:00', new DateTimeZone('UTC')))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
}
function date_range(string $from, string $to, int $max = 400): array
{
    $out = [];
    for ($d = $from; $d <= $to && count($out) < $max; $d = add_days($d, 1)) $out[] = $d;
    return $out;
}

// ---------- HTTP ----------
function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function body_json(): array
{
    if (array_key_exists('JM_BODY', $GLOBALS)) return (array) $GLOBALS['JM_BODY']; // chiamate interne (mcp.php)
    $raw = file_get_contents('php://input') ?: '';
    if ($raw === '') return [];
    $d = json_decode($raw, true);
    if (!is_array($d)) throw new JmError(400, 'JSON non valido');
    return $d;
}

function client_ip(): string { return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'); }

/** Pulisce testo inserito dall'utente */
function clean($v, int $max): string
{
    if (!is_string($v)) return '';
    $v = trim(preg_replace('/\s+/u', ' ', $v) ?? '');
    return mb_substr($v, 0, $max);
}

// ---------- testi pubblici IT / EN ----------
function lang_of($v): string { return $v === 'en' ? 'en' : 'it'; }

function t(string $key, string $lang, array $vars = []): string
{
    static $s = [
        'it' => [
            'bad_date' => 'Data non valida',
            'past' => 'Data passata',
            'too_far' => 'Data troppo lontana',
            'not_open' => 'Il ristorante non è ancora aperto in questa data',
            'today_closed' => 'Prenotazioni per oggi chiuse',
            'name' => 'Inserisci nome e cognome',
            'email' => 'Email non valida',
            'guests' => 'Numero ospiti non valido (1–{max})',
            'time' => "Scegli un orario di arrivo",
            'slot_sold_out' => "L'orario delle {time} è sold out, scegline un altro",
            'fee_desc' => 'Commissione di prenotazione, non rimborsabile',
            'policy_missing' => 'Per prenotare devi accettare la policy di prenotazione',
            'phone' => 'Numero di telefono non valido',
            'phone_missing' => 'Inserisci il numero di telefono',
            'closed' => 'Prenotazioni chiuse per questa data',
            'only_left' => 'Sono rimasti solo {n} posti per questa data',
            'sold_out' => 'Posti esauriti per questa data',
            'too_many' => 'Troppe richieste, riprova tra qualche minuto',
            'pay_error' => 'Impossibile avviare il pagamento, riprova',
            'not_configured' => 'Pagamenti non configurati',
            'product' => 'Anticipo prenotazione {venue}',
            'product_desc' => '{date} ore {time} · {name} · anticipo per persona',
        ],
        'en' => [
            'bad_date' => 'Invalid date',
            'past' => 'This date has passed',
            'too_far' => 'This date is too far ahead',
            'not_open' => 'The restaurant is not open yet on this date',
            'today_closed' => 'Bookings for today are closed',
            'name' => 'Please enter your first and last name',
            'email' => 'Invalid email address',
            'guests' => 'Invalid number of guests (1–{max})',
            'time' => 'Please choose an arrival time',
            'slot_sold_out' => 'The {time} slot is sold out, please choose another time',
            'fee_desc' => 'Booking fee, non-refundable',
            'policy_missing' => 'Please accept the booking policy to continue',
            'phone' => 'Invalid phone number',
            'phone_missing' => 'Please enter your phone number',
            'closed' => 'Bookings are closed for this date',
            'only_left' => 'Only {n} seats left for this date',
            'sold_out' => 'This date is fully booked',
            'too_many' => 'Too many requests, please try again in a few minutes',
            'pay_error' => 'Could not start the payment, please try again',
            'not_configured' => 'Payments are not configured',
            'product' => '{venue} booking deposit',
            'product_desc' => '{date} at {time} · {name} · deposit per person',
        ],
    ];
    $txt = $s[$lang][$key] ?? $s['it'][$key] ?? $key;
    foreach ($vars as $k => $v) $txt = str_replace('{' . $k . '}', (string) $v, $txt);
    return $txt;
}

function format_long_date(string $date, string $lang): string
{
    $ts = strtotime($date . ' 12:00:00');
    if ($lang === 'en') return date('l j F Y', $ts);
    $days = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'];
    $months = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
    return $days[(int) date('w', $ts)] . ' ' . date('j', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
}

require __DIR__ . '/db.php';
require __DIR__ . '/stripe.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/events.php';
require __DIR__ . '/payments.php';
