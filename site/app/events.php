<?php
/**
 * Eventi (locandine formato story) del locale.
 *   dati:      <data_dir>/events-<locale>.json
 *   locandine: media/events/<locale>/…   (pubbliche; caricate dall'API, mai sovrascritte dal deploy)
 * Al primo avvio gli eventi iniziali arrivano da venues/<locale>/seed/events.json.
 */
declare(strict_types=1);

if (!defined('JM_SITE')) { http_response_code(404); exit; }

function events_file(): string { return data_dir() . '/events-' . venue('id') . '.json'; }
function events_media_dir(): string
{
    $d = JM_ROOT . '/media/events/' . venue('id');
    if (!is_dir($d)) @mkdir($d, 0775, true);
    return $d;
}
function event_image_url(string $file, bool $absolute = false): string
{
    return ($absolute ? site_url() : base_path()) . '/media/events/' . venue('id') . '/' . rawurlencode($file);
}

function events_all(): array
{
    if (isset($GLOBALS['JM_EVENTS'])) return $GLOBALS['JM_EVENTS'];
    $f = events_file();
    if (!is_file($f)) events_seed();
    $list = is_file($f) ? json_decode((string) file_get_contents($f), true) : [];
    $GLOBALS['JM_EVENTS'] = is_array($list) ? $list : [];
    events_purge();
    return $GLOBALS['JM_EVENTS'];
}

function events_write(array $list): void
{
    $tmp = events_file() . '.tmp';
    file_put_contents($tmp, json_encode(array_values($list), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    rename($tmp, events_file());
    $GLOBALS['JM_EVENTS'] = array_values($list);
}

/** Ultimo giorno in cui l'evento è visibile: la data di disattivazione se indicata, altrimenti la data della serata; null = nessuna scadenza */
function event_last_day(array $e): ?string { return ($e['expires'] ?? null) ?: ($e['date'] ?? null); }

/**
 * Elimina gli eventi scaduti (dati e locandine): dalle 00:00 (ora di Milano) del giorno dopo l'ultimo giorno di visibilità.
 * Es. serata del 14 → alle 00:00 del 15 non si vede più e viene cancellata.
 */
function events_purge(): void
{
    $today = rome_today();
    $keep = []; $gone = [];
    $replaced = (array) (venue('fixed_flyer')['replaces'] ?? []);   // vecchi eventi fissi ora sostituiti dal flyer fisso del locale
    foreach ($GLOBALS['JM_EVENTS'] as $e) {
        $last = event_last_day($e);
        if (($last !== null && $last < $today) || in_array($e['slug'] ?? '', $replaced, true)) $gone[] = $e; else $keep[] = $e;
    }
    if (!$gone) return;
    foreach ($gone as $e) {
        foreach (['image', 'extra_image'] as $k) if (!empty($e[$k])) @unlink(events_media_dir() . '/' . basename((string) $e[$k]));
        if (!empty($e['image'])) @unlink(preg_replace('/\.\w+$/', '', events_media_dir() . '/' . basename((string) $e['image'])) . '.jpg');   // copia JPG usata per Google (i post scaduti li toglie Google da solo)
    }
    events_write($keep);
}

/** Flyer fisso del locale (venue.php → fixed_flyer), oppure quello con il logo; null se il locale non ha né l'uno né l'altro */
function fixed_flyer(): ?array
{
    $f = venue('fixed_flyer');
    $dir = JM_ROOT . '/venues/' . venue('id') . '/media/';
    if (is_array($f) && is_file($dir . $f['image'] . '-1080.webp')) {
        return ['image' => $f['image'], 'alt' => (string) ($f['alt'][lang()] ?? $f['alt']['en'] ?? venue('name')), 'route' => (string) ($f['route'] ?? 'booking-club'), 'always' => true];
    }
    if (is_file($dir . 'flyer-default-1080.webp')) return ['image' => 'flyer-default', 'alt' => (string) venue('name'), 'route' => 'booking-club', 'always' => false];
    return null;
}

function events_seed(): void
{
    $seedDir = JM_ROOT . '/venues/' . venue('id') . '/seed';
    $seed = is_file("$seedDir/events.json") ? json_decode((string) file_get_contents("$seedDir/events.json"), true) : [];
    $out = [];
    foreach ((array) $seed as $ev) {
        foreach (['image', 'extra_image'] as $k) {
            if (!empty($ev[$k]) && is_file("$seedDir/{$ev[$k]}")) @copy("$seedDir/{$ev[$k]}", events_media_dir() . '/' . $ev[$k]);
        }
        $out[] = event_normalize($ev);
    }
    @file_put_contents(events_file(), json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
}

function slugify(string $s): string
{
    $s = strtolower(trim((string) (function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) : $s)));
    return trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}

function event_normalize(array $ev): array
{
    $title = trim((string) ($ev['title'] ?? ''));
    $date = (string) ($ev['date'] ?? '');
    $desc = $ev['description'] ?? [];
    if (is_string($desc)) $desc = ['en' => $desc, 'it' => $desc];
    return [
        'id' => (string) ($ev['id'] ?? 'ev_' . bin2hex(random_bytes(5))),
        'slug' => slugify((string) ($ev['slug'] ?? '') ?: $title . ($date ? '-' . $date : '')) ?: 'event-' . bin2hex(random_bytes(3)),
        'title' => $title,
        'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null,       // null = sempre visibile (es. "Open every day")
        'time' => preg_match('/^\d{2}:\d{2}$/', (string) ($ev['time'] ?? '')) ? $ev['time'] : null,
        'expires' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($ev['expires'] ?? '')) ? $ev['expires'] : null,   // data di disattivazione (ultimo giorno visibile); null = la data della serata
        'image' => (string) ($ev['image'] ?? ''),
        'extra_image' => (string) ($ev['extra_image'] ?? ''),                          // es. menu della serata
        'link' => (string) ($ev['link'] ?? ''),                                        // vuoto = pagina di prenotazione del club
        'description' => ['en' => trim((string) ($desc['en'] ?? '')), 'it' => trim((string) ($desc['it'] ?? ''))],
        'published' => !isset($ev['published']) || (bool) $ev['published'],
        'price' => isset($ev['price']) && is_numeric($ev['price']) && (float) $ev['price'] >= 0 ? (float) $ev['price'] : null,   // prezzo d'ingresso in euro; null = quello standard del locale
        'featured' => !empty($ev['featured']),                                         // in evidenza: precede gli eventi ordinari
        'order' => isset($ev['order']) && (int) $ev['order'] > 0 ? (int) $ev['order'] : null,   // posizione manuale (POST /api/events/reorder); null = automatica
        'updated_at' => (string) ($ev['updated_at'] ?? gmdate('c')),
        // post "Evento" sulla scheda Google (app/google.php): nome del post, impronta dei dati inviati, ultimo errore
        'google_post' => ($ev['google_post'] ?? null) ?: null, 'google_hash' => ($ev['google_hash'] ?? null) ?: null, 'google_error' => ($ev['google_error'] ?? null) ?: null,
    ];
}

/** Chiave di ordinamento del carosello: 1) posizioni manuali, 2) eventi in evidenza, 3) eventi ordinari; dentro ogni gruppo per data (senza data in fondo) */
function event_sort_key(array $e): array
{
    $manual = ($e['order'] ?? null) !== null;
    return [$manual ? 0 : 1, $manual ? (int) $e['order'] : 0, !empty($e['featured']) ? 0 : 1, $e['date'] === null, (string) $e['date'], (string) ($e['time'] ?? ''), $e['slug']];
}

/** Eventi da mostrare, nell'ordine del carosello: pubblicati e non scaduti */
function events_upcoming(): array
{
    $today = rome_today();
    $list = array_filter(events_all(), static fn ($e) => $e['published'] && $e['image'] !== '' && (event_last_day($e) === null || event_last_day($e) >= $today));
    usort($list, static fn ($a, $b) => event_sort_key($a) <=> event_sort_key($b));
    return array_values($list);
}

function event_find(string $idOrSlug): ?array
{
    foreach (events_all() as $e) if ($e['id'] === $idOrSlug || $e['slug'] === $idOrSlug) return $e;
    return null;
}

/** Ha una pagina propria solo se ha una descrizione o un'immagine aggiuntiva */
function event_has_page(array $e): bool
{
    return $e['description'][lang()] !== '' || $e['description']['en'] !== '' || $e['extra_image'] !== '';
}

/** Dove porta la locandina: pagina dell'evento se esiste, altrimenti il link di prenotazione */
function event_href(array $e): string
{
    return event_has_page($e) ? url('event', ['slug' => $e['slug']]) : event_booking_href($e);
}

function event_booking_href(array $e): string
{
    $link = $e['link'];
    if ($link === '') return url('booking-club');
    if (preg_match('#^https?://#i', $link)) return $link;
    // "#/it/event/…" = ancora del widget Xceed nella pagina di prenotazione del club
    return $link[0] === '#' ? url('booking-club') . $link : base_path() . '/' . ltrim($link, '/');
}

/**
 * Salva una locandina caricata: controlla che sia un'immagine vera, la ridimensiona (max 1080×1920)
 * e la converte in WebP. Restituisce il nome del file.
 */
function event_store_image(string $bytes, string $slug): string
{
    if (strlen($bytes) > 12 * 1024 * 1024) throw new RuntimeException('Immagine troppo grande (max 12 MB)');
    $info = @getimagesizefromstring($bytes);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) throw new RuntimeException('Formato non valido: servono JPG, PNG o WebP');
    $name = ($slug ?: 'event') . '-' . bin2hex(random_bytes(4));
    $dir = events_media_dir();
    if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
        $im = @imagecreatefromstring($bytes);
        if ($im) {
            [$w, $h] = [imagesx($im), imagesy($im)];
            $scale = min(1, 1080 / $w, 1920 / $h);
            if ($scale < 1) { $im2 = imagescale($im, (int) round($w * $scale), (int) round($h * $scale), IMG_BICUBIC); if ($im2) { imagedestroy($im); $im = $im2; } }
            imagepalettetotruecolor($im);
            if (imagewebp($im, "$dir/$name.webp", 82)) { imagedestroy($im); return "$name.webp"; }
            imagedestroy($im);
        }
    }
    file_put_contents("$dir/$name." . $types[$info[2]], $bytes, LOCK_EX);
    return "$name." . $types[$info[2]];
}

/** Posizione nel carosello (da 1) degli eventi visibili: [slug => posizione]. Si ricompatta da sola quando un evento scade, viene nascosto o eliminato. */
function event_positions(): array
{
    $pos = [];
    foreach (events_upcoming() as $i => $e) $pos[$e['slug']] = $i + 1;
    return $pos;
}

function event_public(array $e): array
{
    unset($e['order'], $e['google_hash']);
    if (($e['google_error'] ?? null) && (google_waiting() || str_contains((string) $e['google_error'], 'Method not found'))) $e['google_error'] = null;   // in attesa dell'approvazione di Google: non è un errore dell'evento
    return $e + [
        'featured' => false,
        'position' => event_positions()[$e['slug']] ?? null,   // null = non visibile nel carosello
        'image_url' => $e['image'] !== '' ? event_image_url($e['image'], true) : null,
        'extra_image_url' => $e['extra_image'] !== '' ? event_image_url($e['extra_image'], true) : null,
        'page_url' => event_has_page($e) ? url('event', ['slug' => $e['slug']], 'en', true) : null,
        'visible' => $e['published'] && $e['image'] !== '' && (event_last_day($e) === null || event_last_day($e) >= rome_today()),
        'visible_until' => event_last_day($e),   // ultimo giorno in home; il giorno dopo l'evento viene cancellato
    ];
}
