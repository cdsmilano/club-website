<?php
/**
 * club-website – motore del sito, condiviso da tutti i marchi e i locali.
 * Niente database e niente framework: configurazione e testi sono file PHP, gli eventi un file JSON.
 *
 *   config.php            impostazioni dell'installazione (quale locale, token API, SMTP) – NON nel repository
 *   venues/<id>/venue.php scheda del locale: colori, sezioni attive, recapiti, tracciamenti
 *   venues/<id>/content.<lingua>.php   testi del locale
 *   app/lang/<lingua>.php testi dell'interfaccia, uguali per tutti i locali
 */
declare(strict_types=1);

if (!defined('JM_SITE')) { http_response_code(404); exit; }

const JM_LANGS = ['en', 'it'];          // la prima è la lingua predefinita (indirizzi senza prefisso)
const JM_ROOT = __DIR__ . '/..';

/** Pagine del sito: indirizzo per lingua e funzione del locale che le attiva */
const JM_ROUTES = [
    'home'               => ['en' => '',                   'it' => 'it'],
    'restaurant'         => ['en' => 'restaurant',         'it' => 'it/ristorante',        'feature' => 'restaurant'],
    'aperitif'           => ['en' => 'aperitif',           'it' => 'it/aperitivo',         'feature' => 'aperitif'],
    'corporate'          => ['en' => 'corporate',          'it' => 'it/eventi-aziendali',  'feature' => 'corporate'],
    'booking'            => ['en' => 'booking',            'it' => 'it/prenota'],
    'booking-club'       => ['en' => 'booking/club',       'it' => 'it/prenota/club',      'feature' => 'club'],
    'booking-restaurant' => ['en' => 'booking/restaurant', 'it' => 'it/prenota/ristorante', 'feature' => 'restaurant'],
    // pagine informative (modello "info", testi in venues/<id>/content.<lingua>.php → pages)
    'tables'             => ['en' => 'vip-tables',         'it' => 'it/tavoli-vip',      'feature' => 'club', 'template' => 'info'],
    'private-parties'    => ['en' => 'private-parties',    'it' => 'it/feste-private',   'template' => 'info'],
    'directions'         => ['en' => 'getting-here',       'it' => 'it/come-arrivare',   'template' => 'info'],
    'privacy'            => ['en' => 'privacy',            'it' => 'it/privacy'],
    'event'              => ['en' => 'events/{slug}',      'it' => 'it/eventi/{slug}'],
    'special'            => ['en' => 'special/{slug}',     'it' => 'it/speciale/{slug}'],   // evento speciale in evidenza (venues/<id>/special.php)
];

// ---------------------------------------------------------------- configurazione
function cfg(?string $key = null, $default = null)
{
    static $c = null;
    if ($c === null) {
        $file = JM_ROOT . '/config.php';
        $c = is_file($file) ? (array) require $file : [];
        // file unico diviso in sezioni (sito, posta, contatti, mailchimp, google, … e quelle delle prenotazioni):
        // il sito usa le proprie; il vecchio formato "piatto" continua a funzionare
        if (isset($c['sito']) && is_array($c['sito'])) {
            // un solo interruttore per sito e widget: prenotazioni.online_booking (false = il ristorante si prenota solo per telefono)
            $online = $c['prenotazioni']['online_booking'] ?? null;
            $flat = $online === null ? [] : ['restaurant_online_booking' => (bool) $online];
            foreach (['sito', 'posta', 'contatti', 'mailchimp', 'google', 'altro'] as $sec) if (isset($c[$sec]) && is_array($c[$sec])) $flat = array_merge($flat, $c[$sec]);
            $c = $flat;
        }
        $c += [
            'venue' => null,           // id del locale; se vuoto si ricava dal dominio
            'noindex' => false,        // true per le anteprime: niente indicizzazione
            'api_token' => '',         // token per l'API eventi (Codex)
            'data_dir' => null,        // cartella scrivibile; predefinita: public/data (protetta da .htaccess)
            'contact_to' => null,      // destinatario del modulo contatti; predefinito: email del locale
            'mail_from' => null, 'mail_from_name' => null,
            'smtp_host' => '', 'smtp_port' => 587, 'smtp_secure' => 'tls', 'smtp_user' => '', 'smtp_pass' => '',
            'mailchimp_api_key' => '', 'mailchimp_list_id' => '', 'mailchimp_double_optin' => false, 'mail_dump_dir' => null,   // iscritti alla mailing list (app/contact.php)
        ];
    }
    // installato in una sottocartella (anteprima, es. /preview/): mai indicizzabile, anche senza config.php
    if ($key === 'noindex' && !$c['noindex'] && base_path() !== '') return true;
    return $key === null ? $c : ($c[$key] ?? $default);
}

function brand(): array
{
    static $b = null;
    return $b ??= (array) require JM_ROOT . '/venues/brand.php';
}

/** Scheda del locale servito da questa installazione */
function venue(?string $key = null, $default = null)
{
    static $v = null;
    if ($v === null) {
        $id = (string) cfg('venue');
        if ($id === '') {
            $host = strtolower(preg_replace('/^www\./', '', explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]));
            foreach (brand()['venues'] as $b) if (parse_url($b['url'], PHP_URL_HOST) === $host) $id = $b['id'];
        }
        if (!preg_match('/^[a-z0-9]+$/', $id) || !is_file(JM_ROOT . "/venues/$id/venue.php")) {
            http_response_code(500);
            exit('Locale non configurato: imposta "venue" in config.php');
        }
        $v = (array) require JM_ROOT . "/venues/$id/venue.php";
        $v['id'] = $id;
    }
    if ($key === null) return $v;
    $cur = $v;
    foreach (explode('.', $key) as $k) {
        if (!is_array($cur) || !array_key_exists($k, $cur)) return $default;
        $cur = $cur[$k];
    }
    return $cur;
}

function feature(string $name): bool { return (bool) venue("features.$name", false); }

/** Il ristorante si prenota online dal sito? false = solo per telefono (config: prenotazioni.online_booking) */
function restaurant_online(): bool { return cfg('restaurant_online_booking') !== false; }

function data_dir(): string
{
    $d = (string) (cfg('data_dir') ?: JM_ROOT . '/data');
    if (!is_dir($d)) @mkdir($d, 0775, true);
    if (!is_file("$d/.htaccess")) @file_put_contents("$d/.htaccess", "Require all denied\n");   // mai raggiungibile dal web
    return rtrim($d, '/');
}

/** Chiave segreta dell'installazione (firma dei moduli), creata al primo uso */
function site_secret(): string
{
    $f = data_dir() . '/secret.key';
    if (!is_file($f)) @file_put_contents($f, bin2hex(random_bytes(32)), LOCK_EX);
    return (string) @file_get_contents($f) ?: hash('sha256', __FILE__ . php_uname());
}

// ---------------------------------------------------------------- lingua e testi
function lang(?string $set = null): string
{
    static $l = JM_LANGS[0];
    if ($set !== null && in_array($set, JM_LANGS, true)) $l = $set;
    return $l;
}

/** Testo per chiave "a.b.c": prima i testi del locale, poi quelli dell'interfaccia. {segnaposto} sostituiti. */
function t(string $key, array $vars = [], ?string $lang = null)
{
    static $cache = [];
    $lang ??= lang();
    if (!isset($cache[$lang])) {
        $ui = (array) require __DIR__ . "/lang/$lang.php";
        $file = JM_ROOT . '/venues/' . venue('id') . "/content.$lang.php";
        $cache[$lang] = array_replace_recursive($ui, is_file($file) ? (array) require $file : []);
        // prenotazione del ristorante solo per telefono: i testi della sezione "by_phone" sostituiscono quelli normali
        if (!restaurant_online() && isset($cache[$lang]['by_phone']) && is_array($cache[$lang]['by_phone'])) {
            $cache[$lang] = array_replace_recursive($cache[$lang], $cache[$lang]['by_phone']);
        }
    }
    $cur = $cache[$lang];
    foreach (explode('.', $key) as $k) {
        if (!is_array($cur) || !array_key_exists($k, $cur)) return $key;
        $cur = $cur[$k];
    }
    if (is_string($cur) || is_array($cur)) {
        $vars += ['venue' => venue('name'), 'city' => venue('city'), 'phone' => venue('phone_display'), 'email' => venue('email')];
        $fill = static function (string $s) use ($vars): string {
            if (!str_contains($s, '{')) return $s;
            foreach ($vars as $k => $v) $s = str_replace('{' . $k . '}', (string) $v, $s);
            return $s;
        };
        // i segnaposto valgono anche dentro gli elenchi di testi (paragrafi, domande frequenti)
        if (is_string($cur)) $cur = $fill($cur);
        else array_walk_recursive($cur, static function (&$x) use ($fill) { if (is_string($x)) $x = $fill($x); });
    }
    return $cur;
}

function e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// ---------------------------------------------------------------- indirizzi
/** Percorso della cartella in cui è installato il sito ('' alla radice, '/preview' in anteprima) */
function base_path(): string
{
    static $b = null;
    return $b ??= rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
}

/** Indirizzo pubblico dell'installazione, senza barra finale */
function site_url(): string
{
    static $u = null;
    if ($u === null) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? parse_url((string) venue('url'), PHP_URL_HOST));
        $u = ($https ? 'https' : 'http') . '://' . $host . base_path();
    }
    return $u;
}

/** Indirizzo di una pagina: url('restaurant'), url('event', ['slug' => 'x']), url('home', [], 'it') */
function url(string $route, array $params = [], ?string $lang = null, bool $absolute = false): string
{
    $lang ??= lang();
    $path = JM_ROUTES[$route][$lang] ?? '';
    // un parametro può cambiare con la lingua: ['slug' => ['en' => 'new-years-eve', 'it' => 'capodanno']]
    foreach ($params as $k => $v) $path = str_replace('{' . $k . '}', rawurlencode((string) (is_array($v) ? ($v[$lang] ?? reset($v)) : $v)), $path);
    return ($absolute ? site_url() : base_path()) . '/' . ($path === '' ? '' : $path . '/');
}

/**
 * Evento speciale in evidenza (venues/<id>/special.php): null se non c'è, è spento o è passata la data 'until'.
 * Restituisce la configurazione con i testi della lingua corrente in 'text'.
 */
function special(): ?array
{
    static $s = false;
    if ($s === false) {
        $file = JM_ROOT . '/venues/' . venue('id') . '/special.php';
        $s = is_file($file) ? (array) require $file : null;
        if ($s && (empty($s['enabled']) || (!empty($s['until']) && rome_today() > (string) $s['until']))) $s = null;
    }
    if (!$s) return null;
    return $s + ['text' => $s[lang()] ?? $s['en']];
}
function special_url(?string $lang = null, bool $absolute = false): string { return url('special', ['slug' => special()['slug']], $lang, $absolute); }

function route_enabled(string $route): bool
{
    if ($route === 'special') return special() !== null;
    $f = JM_ROUTES[$route]['feature'] ?? null;
    return isset(JM_ROUTES[$route]) && ($f === null || feature($f));
}

/** File statico con versione (cache lunga, si aggiorna da solo quando il file cambia) */
function asset(string $path): string
{
    $file = JM_ROOT . '/' . ltrim($path, '/');
    return base_path() . '/' . ltrim($path, '/') . (is_file($file) ? '?v=' . substr(dechex(filemtime($file)), -6) : '');
}

function media(string $file): string { return asset('venues/' . venue('id') . '/media/' . $file); }

/** Il locale ha questo file tra i propri media? (per le parti facoltative: video, gallerie) */
function media_exists(string $file): bool { return is_file(JM_ROOT . '/venues/' . venue('id') . '/media/' . $file); }

/**
 * <img> responsive da immagini WebP generate da tools/build_media.py: nome-768.webp, nome-1280.webp…
 * $w/$h: dimensioni intrinseche (evitano salti di layout).
 */
function img(string $name, array $widths, string $sizes, string $alt, int $w, int $h, array $attrs = []): string
{
    $set = [];
    foreach ($widths as $x) $set[] = media("$name-$x.webp") . " {$x}w";
    $defer = !empty($attrs['defer']); unset($attrs['defer']);   // defer: l'immagine si carica più tardi via JS (slide non visibili)
    $attrs += ['loading' => 'lazy', 'decoding' => 'async'];
    $extra = '';
    foreach ($attrs as $k => $v) if ($v !== null && $v !== false) $extra .= ' ' . $k . '="' . e((string) $v) . '"';
    $mid = $widths[min(1, count($widths) - 1)];
    $src = e(media("$name-$mid.webp")); $srcset = e(implode(', ', $set));
    $source = $defer
        ? 'src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" data-src="' . $src . '" data-srcset="' . $srcset . '"'
        : 'src="' . $src . '" srcset="' . $srcset . '"';
    return '<img ' . $source . ' sizes="' . e($sizes) . '" alt="' . e($alt) . '" width="' . $w . '" height="' . $h . '"' . $extra . '>';
}

// ---------------------------------------------------------------- utilità
function rome_today(): string { return (new DateTimeImmutable('now', new DateTimeZone('Europe/Rome')))->format('Y-m-d'); }

function format_date(string $ymd, ?string $lang = null): string
{
    $lang ??= lang();
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new DateTimeZone('Europe/Rome'));
    if (!$d) return $ymd;
    $days = ['en' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'], 'it' => ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato']];
    $months = ['en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
               'it' => ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre']];
    $wd = $days[$lang][(int) $d->format('w')]; $m = $months[$lang][(int) $d->format('n') - 1];
    return $lang === 'it' ? ucfirst($wd) . ' ' . $d->format('j') . ' ' . $m . ' ' . $d->format('Y') : $wd . ', ' . $m . ' ' . $d->format('j') . ', ' . $d->format('Y');
}

function json_out($data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function client_ip(): string { return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'); }

/** Limite di frequenza su file: true se l'azione è consentita ($max volte ogni $seconds per chiave) */
function rate_ok(string $bucket, string $key, int $max, int $seconds): bool
{
    $f = data_dir() . '/rate-' . preg_replace('/[^a-z0-9]/', '', $bucket) . '.json';
    $fh = @fopen($f, 'c+');
    if (!$fh) return true;
    flock($fh, LOCK_EX);
    $all = json_decode((string) stream_get_contents($fh), true) ?: [];
    $now = time(); $k = substr(hash('sha256', $key . site_secret()), 0, 16);
    foreach ($all as $kk => $times) { $all[$kk] = array_values(array_filter($times, static fn ($x) => $x > $now - $seconds)); if (!$all[$kk]) unset($all[$kk]); }
    $ok = count($all[$k] ?? []) < $max;
    if ($ok) $all[$k][] = $now;
    ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($all)); flock($fh, LOCK_UN); fclose($fh);
    return $ok;
}

require __DIR__ . '/events.php';
require __DIR__ . '/google.php';
require __DIR__ . '/seo.php';
