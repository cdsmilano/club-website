<?php
/**
 * Scheda Google (Google Business Profile): ogni evento del carosello diventa un post "Evento" sulla scheda del locale,
 * con locandina, breve descrizione, data e orari e pulsante "Prenota". Il post viene creato quando l'evento viene
 * pubblicato dall'API del sito, aggiornato quando l'evento cambia, tolto quando l'evento viene nascosto o eliminato.
 *
 * Cosa serve (una volta sola):
 *   1. un progetto Google Cloud con le API di Business Profile approvate da Google (richiesta di accesso);
 *   2. in config.php: google_client_id e google_client_secret (client OAuth di tipo "Applicazione web",
 *      URI di reindirizzamento: https://<sito>/api/google/callback);
 *   3. aprire https://<sito>/api/google e premere "Collega": l'autorizzazione e la scelta della scheda sono automatiche.
 * Il collegamento (refresh token, account, scheda) è salvato nella cartella dati, mai nel repository.
 *
 * Finché non è collegata, questa parte non fa nulla e gli eventi funzionano come sempre.
 */
declare(strict_types=1);

if (!defined('JM_SITE')) { http_response_code(404); exit; }

const GOOGLE_SCOPE = 'https://www.googleapis.com/auth/business.manage';

function google_base(string $which): string
{
    $d = [
        'oauth' => 'https://oauth2.googleapis.com', 'auth' => 'https://accounts.google.com/o/oauth2/v2/auth',
        'posts' => 'https://mybusiness.googleapis.com/v4',
        'accounts' => 'https://mybusinessaccountmanagement.googleapis.com/v1',
        'info' => 'https://mybusinessbusinessinformation.googleapis.com/v1',
    ];
    $test = getenv('JM_GOOGLE_API_BASE');   // solo per i test locali
    return $test ? rtrim($test, '/') . '/' . $which : $d[$which];
}

function google_file(): string { return data_dir() . '/google-' . venue('id') . '.json'; }
function google_state(): array
{
    $f = google_file();
    $s = is_file($f) ? json_decode((string) file_get_contents($f), true) : [];
    return is_array($s) ? $s : [];
}
function google_save(array $s): void { file_put_contents(google_file(), json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX); @chmod(google_file(), 0600); }

function google_configured(): bool { return (string) cfg('google_client_id') !== '' && (string) cfg('google_client_secret') !== ''; }
/** Collegata: c'è l'autorizzazione e si sa su quale scheda pubblicare */
function google_enabled(): bool
{
    $s = google_state();
    if ((int) ($s['blocked_until'] ?? 0) > time()) return false;   // Google non ha ancora concesso l'API al progetto: pausa, poi si riprova da soli
    return google_configured() && !empty($s['refresh_token']) && !empty($s['location']);
}
/** In attesa dell'approvazione di Google: l'API dei post risponde "Method not found" finché il progetto non è abilitato */
function google_waiting(): bool { return (int) (google_state()['blocked_until'] ?? 0) > time(); }
// sempre l'indirizzo ufficiale del locale (senza www): deve coincidere con quello registrato in Google Cloud, da qualunque host si apra la pagina
function google_redirect_uri(): string { return rtrim((string) venue('url'), '/') . base_path() . '/api/google/callback'; }

function google_http(string $method, string $url, ?array $body = null, ?string $bearer = null, bool $form = false): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($bearer) $headers[] = 'Authorization: Bearer ' . $bearer;
    $opts = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 6];
    if ($body !== null) {
        if ($form) { $opts[CURLOPT_POSTFIELDS] = http_build_query($body); $headers[] = 'Content-Type: application/x-www-form-urlencoded'; }
        else { $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $headers[] = 'Content-Type: application/json'; }
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $json = is_string($raw) ? json_decode($raw, true) : null;
    if ($raw === false) throw new RuntimeException('Google non raggiungibile: ' . $err);
    if ($code >= 400) throw new RuntimeException('Google ' . $code . ': ' . (string) ($json['error']['message'] ?? $json['error_description'] ?? (is_string($json['error'] ?? null) ? $json['error'] : mb_substr((string) $raw, 0, 200))), $code);
    return is_array($json) ? $json : [];
}

/** Token di accesso valido (rinnovato con il refresh token e tenuto in cache fino alla scadenza) */
function google_token(): string
{
    $s = google_state();
    if (!empty($s['access_token']) && (int) ($s['access_exp'] ?? 0) > time() + 60) return (string) $s['access_token'];
    $r = google_http('POST', google_base('oauth') . '/token', [
        'client_id' => cfg('google_client_id'), 'client_secret' => cfg('google_client_secret'),
        'refresh_token' => $s['refresh_token'] ?? '', 'grant_type' => 'refresh_token',
    ], null, true);
    $s['access_token'] = (string) $r['access_token'];
    $s['access_exp'] = time() + (int) ($r['expires_in'] ?? 3000);
    google_save($s);
    return $s['access_token'];
}

// ------------------------------------------------------------------ collegamento (OAuth)
function google_sign_state(): string
{
    $ts = (string) time();
    return $ts . '.' . substr(hash_hmac('sha256', 'google|' . $ts, site_secret()), 0, 32);
}
function google_check_state(string $state): bool
{
    [$ts, $sig] = explode('.', $state . '.', 3);
    return ctype_digit($ts) && time() - (int) $ts < 900 && hash_equals(substr(hash_hmac('sha256', 'google|' . $ts, site_secret()), 0, 32), $sig);
}
function google_auth_url(): string
{
    return google_base('auth') . '?' . http_build_query([
        'client_id' => cfg('google_client_id'), 'redirect_uri' => google_redirect_uri(), 'response_type' => 'code',
        'scope' => GOOGLE_SCOPE, 'access_type' => 'offline', 'prompt' => 'consent', 'state' => google_sign_state(),
    ]);
}

/** Dopo il consenso: scambia il codice, salva il refresh token e trova la scheda del locale */
function google_finish(string $code): array
{
    $r = google_http('POST', google_base('oauth') . '/token', [
        'client_id' => cfg('google_client_id'), 'client_secret' => cfg('google_client_secret'), 'code' => $code,
        'grant_type' => 'authorization_code', 'redirect_uri' => google_redirect_uri(),
    ], null, true);
    if (empty($r['refresh_token'])) throw new RuntimeException('Google non ha restituito il refresh token: togli l\'accesso dell\'app dal tuo account Google e ricollega');
    $s = ['refresh_token' => (string) $r['refresh_token'], 'access_token' => (string) ($r['access_token'] ?? ''), 'access_exp' => time() + (int) ($r['expires_in'] ?? 3000), 'connected_at' => gmdate('c')];
    google_save($s);
    return google_pick_location();
}

/** Trova account e scheda: quella indicata in config (google_location) oppure quella il cui nome contiene il nome del locale */
function google_pick_location(): array
{
    $s = google_state();
    $fixed = (string) cfg('google_location');   // "accounts/123/locations/456"
    if (preg_match('#^accounts/\d+/locations/\d+$#', $fixed)) {
        $s['location'] = $fixed; $s['location_title'] = $fixed;
        google_save($s);
        return $s;
    }
    $token = google_token();
    $found = [];
    try {
        foreach ((array) (google_http('GET', google_base('accounts') . '/accounts', null, $token)['accounts'] ?? []) as $acc) {
            $locs = google_http('GET', google_base('info') . '/' . $acc['name'] . '/locations?readMask=name,title&pageSize=100', null, $token)['locations'] ?? [];
            foreach ((array) $locs as $loc) $found[] = ['location' => $acc['name'] . '/' . $loc['name'], 'title' => (string) ($loc['title'] ?? '')];
        }
    } catch (RuntimeException $x) {
        // API di gestione non ancora concesse al progetto (quota 0): si prova con la vecchia API v4, la stessa dei post
        try {
            foreach ((array) (google_http('GET', google_base('posts') . '/accounts', null, $token)['accounts'] ?? []) as $acc) {
                $locs = google_http('GET', google_base('posts') . '/' . $acc['name'] . '/locations?pageSize=100', null, $token)['locations'] ?? [];
                foreach ((array) $locs as $loc) $found[] = ['location' => (string) $loc['name'], 'title' => (string) ($loc['locationName'] ?? $loc['title'] ?? '')];
            }
        } catch (RuntimeException $y) {
            throw new RuntimeException($x->getMessage() . ' — tentativo con l\'API v4: ' . $y->getMessage(), $x->getCode());
        }
    }
    if (!$found) throw new RuntimeException('Nessuna scheda trovata con questo account Google');
    $want = mb_strtolower((string) venue('name'));
    $match = array_values(array_filter($found, static fn ($l) => str_contains(mb_strtolower($l['title']), $want)));
    $pick = $match[0] ?? (count($found) === 1 ? $found[0] : null);
    $s = google_state();
    $s['locations'] = $found;
    if ($pick) { $s['location'] = $pick['location']; $s['location_title'] = $pick['title']; }
    google_save($s);
    if (!$pick) throw new RuntimeException('Più schede trovate e nessuna con il nome "' . venue('name') . '": indica google_location in config.php (' . implode(' | ', array_map(static fn ($l) => $l['title'] . ' = ' . $l['location'], $found)) . ')');
    return $s;
}

// ------------------------------------------------------------------ eventi → post
/** Google non accetta WebP come foto dei post: copia JPG della locandina, creata una volta sola accanto all'originale */
function google_event_jpg(array $e): ?string
{
    $src = events_media_dir() . '/' . basename((string) $e['image']);
    if (!is_file($src)) return null;
    $jpg = preg_replace('/\.\w+$/', '', $src) . '.jpg';
    if (!is_file($jpg) || filemtime($jpg) < filemtime($src)) {
        if (preg_match('/\.jpe?g$/i', $src)) return event_image_url(basename($src), true);
        $im = @imagecreatefromstring((string) file_get_contents($src));
        if (!$im) return null;
        imagepalettetotruecolor($im);
        $ok = imagejpeg($im, $jpg, 86);
        imagedestroy($im);
        if (!$ok) return null;
    }
    return event_image_url(basename($jpg), true);
}

/** Indirizzo assoluto a cui porta il pulsante "Prenota" del post */
function google_event_link(array $e): string
{
    $sp = special();
    if ($sp && ($sp['event_slug'] ?? null) === $e['slug']) return special_url('en', true);
    $href = event_booking_href($e);
    if (preg_match('#^https?://#i', $href)) return $href;
    return preg_replace('#^(https?://[^/]+).*$#', '$1', site_url()) . $href;
}

function google_event_body(array $e): ?array
{
    if (empty($e['date'])) return null;   // un post "Evento" richiede una data
    $lang = in_array(cfg('google_lang'), JM_LANGS, true) ? (string) cfg('google_lang') : 'en';
    $v = venue();
    $start = (string) ($e['time'] ?: ($v['hours']['club_opens'] ?? '23:30'));
    $end = (string) ($v['hours']['closes'] ?? '05:00');
    $endDate = $end <= $start ? (new DateTimeImmutable($e['date']))->modify('+1 day')->format('Y-m-d') : $e['date'];
    $d = static fn (string $ymd) => ['year' => (int) substr($ymd, 0, 4), 'month' => (int) substr($ymd, 5, 2), 'day' => (int) substr($ymd, 8, 2)];
    $t = static fn (string $hm) => ['hours' => (int) substr($hm, 0, 2), 'minutes' => (int) substr($hm, 3, 2)];
    $desc = trim((string) ($e['description'][$lang] ?? '')) ?: trim((string) ($e['description']['en'] ?? ''));
    if ($desc === '') {
        $desc = $lang === 'it'
            ? $e['title'] . ' al ' . $v['name'] . ' – ' . format_date($e['date'], 'it') . ', dalle ' . $start . '. ' . ($v['google_event_text']['it'] ?? 'Biglietti e tavoli online: prenota la tua serata ai piedi della Torre Branca.')
            : $e['title'] . ' at ' . $v['name'] . ' – ' . format_date($e['date'], 'en') . ', from ' . $start . '. ' . ($v['google_event_text']['en'] ?? 'Tickets and tables online: book your night at the foot of Torre Branca.');
    }
    $img = google_event_jpg($e);
    $body = [
        'languageCode' => $lang, 'topicType' => 'EVENT', 'summary' => mb_substr($desc, 0, 1500),
        'event' => ['title' => mb_substr((string) $e['title'], 0, 58), 'schedule' => ['startDate' => $d($e['date']), 'startTime' => $t($start), 'endDate' => $d($endDate), 'endTime' => $t($end)]],
        'callToAction' => ['actionType' => 'BOOK', 'url' => google_event_link($e)],
    ];
    if ($img) $body['media'] = [['mediaFormat' => 'PHOTO', 'sourceUrl' => $img]];
    return $body;
}

/**
 * Allinea il post Google all'evento e restituisce l'evento con i campi google_post / google_hash / google_error aggiornati.
 * Non blocca mai il salvataggio dell'evento: gli errori vengono annotati e riportati nella risposta dell'API.
 */
function google_sync_event(array $e): array
{
    if (!google_enabled()) { if (google_waiting()) $e['google_error'] = null; return $e; }
    $visible = !empty($e['published']) && $e['image'] !== '' && (event_last_day($e) === null || event_last_day($e) >= rome_today());
    try {
        $body = $visible ? google_event_body($e) : null;
        if (!$body) {   // nascosto, scaduto o senza data: il post, se c'era, va tolto
            if (!empty($e['google_post'])) { google_delete_post((string) $e['google_post']); $e['google_post'] = null; $e['google_hash'] = null; }
            $e['google_error'] = null;
            return $e;
        }
        $hash = md5(json_encode($body));
        if (!empty($e['google_post']) && ($e['google_hash'] ?? '') === $hash) return $e;   // niente da cambiare
        $token = google_token();
        if (!empty($e['google_post'])) {
            try {
                google_http('PATCH', google_base('posts') . '/' . $e['google_post'] . '?updateMask=summary,event,callToAction,media', $body, $token);
            } catch (RuntimeException $x) {
                if ($x->getCode() !== 404) throw $x;
                $e['google_post'] = null;   // il post è stato tolto a mano dalla scheda: lo ricreiamo
            }
        }
        if (empty($e['google_post'])) {
            $r = google_http('POST', google_base('posts') . '/' . google_state()['location'] . '/localPosts', $body, $token);
            $e['google_post'] = (string) ($r['name'] ?? '');
        }
        $e['google_hash'] = $hash; $e['google_error'] = null;
    } catch (Throwable $x) {
        $e['google_error'] = mb_substr($x->getMessage(), 0, 300);
        if (str_contains($x->getMessage(), 'Method not found')) {   // progetto non ancora abilitato da Google: pausa di 6 ore, senza segnare errori sugli eventi
            $st = google_state(); $st['blocked_until'] = time() + 6 * 3600; google_save($st);
            $e['google_error'] = null;
        }
        error_log('[site] post Google per ' . ($e['slug'] ?? '?') . ': ' . $x->getMessage());
    }
    return $e;
}

function google_delete_post(string $name): void
{
    try { google_http('DELETE', google_base('posts') . '/' . $name, null, google_token()); }
    catch (RuntimeException $x) { if ($x->getCode() !== 404) throw $x; }
}

/** Evento eliminato: toglie il post e la copia JPG della locandina */
function google_forget_event(array $e): void
{
    @unlink(preg_replace('/\.\w+$/', '', events_media_dir() . '/' . basename((string) $e['image'])) . '.jpg');
    if (!google_enabled() || empty($e['google_post'])) return;
    try { google_delete_post((string) $e['google_post']); } catch (Throwable $x) { error_log('[site] rimozione post Google: ' . $x->getMessage()); }
}

/** Allinea tutti gli eventi (usato da POST /api/google/sync e dopo il collegamento) */
function google_sync_all(): array
{
    $list = events_all();
    $out = [];
    foreach ($list as $i => $e) {
        $list[$i] = google_sync_event($e);
        $out[] = ['slug' => $e['slug'], 'google_post' => $list[$i]['google_post'] ?? null, 'error' => $list[$i]['google_error'] ?? null];
    }
    events_write($list);
    return $out;
}

// ------------------------------------------------------------------ pagine /api/google…
function google_page(string $title, string $html): never
{
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . e($title) . '</title>'
        . '<style>body{margin:0;background:#0c0d0e;color:#fff;font:16px/1.6 system-ui,sans-serif}main{max-width:620px;margin:8vh auto;padding:28px;background:#141618;border:1px solid #2a2c2e}h1{margin:0 0 14px;font-size:22px}p{color:#cfcac2}code{color:#c9b089;word-break:break-all}input{width:100%;height:46px;padding:0 12px;margin:6px 0 14px;background:transparent;border:1px solid #555;color:#fff;font:inherit;box-sizing:border-box}button{height:48px;padding:0 26px;background:#9f8a6b;border:0;color:#fff;font:600 13px system-ui;letter-spacing:.14em;text-transform:uppercase;cursor:pointer}.ok{color:#8fd19e}.ko{color:#e8837c}li{margin-bottom:6px;color:#cfcac2}</style>'
        . '<main>' . $html . '</main></html>';
    exit;
}

function google_handle(string $sub, string $method, array $in): never
{
    $s = google_state();
    if ($sub === '' && $method === 'GET') {
        $h = '<h1>Scheda Google – ' . e(venue('name')) . '</h1>';
        if (!google_configured()) {
            $h .= '<p class="ko">Non configurata.</p><p>In <code>config.php</code> mancano <code>google_client_id</code> e <code>google_client_secret</code>. Nel client OAuth di Google Cloud l\'URI di reindirizzamento deve essere:</p><p><code>' . e(google_redirect_uri()) . '</code></p>';
        } else {
            if (google_waiting()) $h .= '<p class="ko">In attesa dell\'approvazione di Google: la pubblicazione è in pausa e viene ritentata da sola.</p>';
            $h .= google_enabled()
                ? '<p class="ok">Collegata alla scheda: <strong>' . e((string) ($s['location_title'] ?? $s['location'])) . '</strong></p><p>Gli eventi pubblicati sul sito vengono pubblicati anche come eventi sulla scheda Google.</p>'
                : '<p class="ko">Non ancora collegata.</p>';
            $h .= '<form method="post" action="' . e(base_path()) . '/api/google/connect"><label>Token del sito (<code>api_token</code>)<input type="password" name="token" autocomplete="off" required></label><button>' . (google_enabled() ? 'Ricollega' : 'Collega') . '</button></form>';
            if (!empty($s['refresh_token'])) {
                $h .= '<hr style="border:0;border-top:1px solid #2a2c2e;margin:26px 0"><h1 style="font-size:18px">Indica la scheda a mano</h1><p>L\'autorizzazione Google è salvata. Se la scheda non viene trovata da sola, scrivi qui il suo identificativo: il numero della scheda oppure il percorso completo <code>accounts/…/locations/…</code>.</p>'
                    . '<form method="post" action="' . e(base_path()) . '/api/google/location"><label>Token del sito<input type="password" name="token" autocomplete="off" required></label><label>Scheda<input name="location" value="' . e((string) ($s['location'] ?? '')) . '" placeholder="10394356832496164108" required></label><button>Salva e pubblica gli eventi</button></form>';
            }
        }
        google_page('Scheda Google', $h);
    }
    if ($sub === 'connect' && $method === 'POST') {
        $token = (string) cfg('api_token');
        if (strlen($token) < 24 || !(api_authorized() || hash_equals($token, (string) ($in['token'] ?? '')))) { usleep(300000); google_page('Scheda Google', '<h1>Token non valido</h1><p><a style="color:#c9b089" href="' . e(base_path()) . '/api/google">Riprova</a></p>'); }
        if (!google_configured()) google_page('Scheda Google', '<h1>Non configurata</h1><p>Imposta prima <code>google_client_id</code> e <code>google_client_secret</code> in config.php.</p>');
        header('Location: ' . google_auth_url(), true, 302);
        exit;
    }
    if ($sub === 'location' && $method === 'POST') {   // scheda indicata a mano, poi pubblicazione di prova di tutti gli eventi
        $token = (string) cfg('api_token');
        if (strlen($token) < 24 || !(api_authorized() || hash_equals($token, (string) ($in['token'] ?? '')))) { usleep(300000); google_page('Scheda Google', '<h1>Token non valido</h1><p><a style="color:#c9b089" href="' . e(base_path()) . '/api/google">Riprova</a></p>'); }
        $loc = trim((string) ($in['location'] ?? ''));
        if (preg_match('/^\d{6,25}$/', $loc)) $loc = 'accounts/-/locations/' . $loc;                       // solo il numero della scheda
        elseif (preg_match('#^locations/(\d{6,25})$#', $loc, $mm)) $loc = 'accounts/-/locations/' . $mm[1];
        if (!preg_match('#^accounts/(?:\d+|-)/locations/\d+$#', $loc)) google_page('Scheda Google', '<h1 class="ko">Identificativo non valido</h1><p>Serve il numero della scheda oppure <code>accounts/…/locations/…</code>.</p>');
        if (empty($s['refresh_token'])) google_page('Scheda Google', '<h1 class="ko">Prima collega l\'account</h1>');
        $s['location'] = $loc; $s['location_title'] = $loc; unset($s['blocked_until']);
        google_save($s);
        $res = google_sync_all();
        $ok = array_filter($res, static fn ($r) => $r['google_post']);
        $errs = array_filter($res, static fn ($r) => $r['error']);
        if (google_waiting()) google_page('Scheda Google', '<h1 class="ko">In attesa di Google</h1><p>Google risponde "Method not found": il progetto non è ancora abilitato all\'API dei post. La pubblicazione è in pausa e verrà ritentata da sola ogni 6 ore; gli eventi sul sito non sono toccati.</p>');
        $h = '<h1 class="' . ($errs ? 'ko' : 'ok') . '">Scheda impostata: ' . e($loc) . '</h1><p>Eventi pubblicati su Google: ' . count($ok) . ' su ' . count($res) . '.</p>';
        if ($errs) $h .= '<ul>' . implode('', array_map(static fn ($r) => '<li>' . e($r['slug'] . ': ' . $r['error']) . '</li>', $errs)) . '</ul>';
        google_page('Scheda Google', $h);
    }
    if ($sub === 'callback' && $method === 'GET') {
        try {
            if (!empty($_GET['error'])) throw new RuntimeException('Autorizzazione negata: ' . (string) $_GET['error']);
            if (!google_check_state((string) ($_GET['state'] ?? ''))) throw new RuntimeException('Richiesta scaduta o non valida: riparti da /api/google');
            $st = google_finish((string) ($_GET['code'] ?? ''));
            $res = google_sync_all();
            $ok = count(array_filter($res, static fn ($r) => $r['google_post']));
            $errs = array_filter($res, static fn ($r) => $r['error']);
            $h = '<h1 class="ok">Scheda collegata</h1><p>Scheda: <strong>' . e((string) $st['location_title']) . '</strong></p><p>Eventi pubblicati su Google: ' . $ok . '.</p>';
            if ($errs) $h .= '<p class="ko">Alcuni eventi non sono stati pubblicati:</p><ul>' . implode('', array_map(static fn ($r) => '<li>' . e($r['slug'] . ': ' . $r['error']) . '</li>', $errs)) . '</ul>';
            google_page('Scheda Google', $h);
        } catch (Throwable $x) {
            $saved = !empty(google_state()['refresh_token']);
            google_page('Scheda Google', '<h1 class="ko">Collegamento non riuscito</h1><p>' . e($x->getMessage()) . '</p>' . ($saved ? '<p>L\'autorizzazione è stata salvata: la scheda si può indicare a mano da <a style="color:#c9b089" href="' . e(base_path()) . '/api/google">questa pagina</a>.</p>' : ''));
        }
    }
    // da qui in poi serve il token
    api_require_token();
    if ($sub === 'status' && $method === 'GET') {
        json_out(['configured' => google_configured(), 'connected' => google_enabled(), 'location' => $s['location'] ?? null, 'location_title' => $s['location_title'] ?? null,
            'connected_at' => $s['connected_at'] ?? null, 'redirect_uri' => google_redirect_uri()]);
    }
    if ($sub === 'sync' && $method === 'POST') {
        if (!google_enabled()) json_out(['error' => 'Scheda Google non collegata: apri /api/google'], 409);
        json_out(['events' => google_sync_all()]);
    }
    if ($sub === 'disconnect' && $method === 'POST') { @unlink(google_file()); json_out(['disconnected' => true]); }
    json_out(['error' => 'Risorsa sconosciuta'], 404);
}
