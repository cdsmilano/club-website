<?php
/**
 * API del sito (JSON), usata da Codex per aggiornare le locandine degli eventi.
 *
 *   GET    /api/health                    stato dell'installazione
 *   GET    /api/events                    eventi visibili (pubblico); con token e ?all=1 tutti gli eventi
 *   POST   /api/events                    crea un evento                     [token]
 *   POST   /api/events/<id o slug>        aggiorna un evento                 [token]
 *   DELETE /api/events/<id o slug>        elimina un evento                  [token]  (oppure POST con _method=DELETE)
 *   POST   /api/events/reorder            posizioni manuali {"order": [slug, …]}  [token]
 *   GET    /api/google                    pagina per collegare la scheda Google (Business Profile)
 *   GET    /api/google/status             stato del collegamento              [token]
 *   POST   /api/google/sync               ripubblica tutti gli eventi su Google  [token]
 *
 * Autenticazione: "Authorization: Bearer <api_token>" (o "X-Api-Token"), token impostato in config.php.
 * Dati: multipart/form-data (campo file "image", facoltativo "extra_image") oppure JSON
 * (con "image_base64" / "extra_image_base64").
 * Campi: title, date (YYYY-MM-DD, vuoto = sempre visibile), time (HH:MM), expires (YYYY-MM-DD, data di disattivazione:
 *        ultimo giorno visibile; vuoto = la data della serata; dal giorno dopo l'evento viene cancellato), slug, link,
 *        description_en, description_it, published (true/false), featured (true/false: in evidenza, prima degli ordinari).
 * Ordine del carosello (uguale in GET /api/events, campo position): posizioni manuali, poi eventi featured, poi gli altri; per data.
 */
declare(strict_types=1);

if (!defined('JM_SITE')) { http_response_code(404); exit; }

function api_authorized(): bool
{
    $token = (string) cfg('api_token');
    if (strlen($token) < 24) return false;
    $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    $given = trim((string) preg_replace('/^Bearer\s+/i', '', $auth)) ?: (string) ($_SERVER['HTTP_X_API_TOKEN'] ?? '');
    return $given !== '' && hash_equals($token, $given);
}

function api_require_token(): void
{
    if (strlen((string) cfg('api_token')) < 24) json_out(['error' => 'API non attiva: imposta api_token (almeno 24 caratteri) in config.php'], 503);
    if (!api_authorized()) {
        usleep(300000);
        // dice solo SE il token è arrivato: distingue un token sbagliato da un'intestazione che il server non inoltra
        $got = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? $_SERVER['HTTP_X_API_TOKEN'] ?? '')) !== '';
        json_out(['error' => 'Non autorizzato', 'reason' => strlen((string) cfg('api_token')) < 24 ? 'api_token non impostato sul sito' : ($got ? 'token ricevuto ma diverso da api_token' : 'nessun token ricevuto dal sito')], 401);
    }
}

/** Dati della richiesta: JSON oppure campi del form */
function api_input(): array
{
    if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false) {
        $in = json_decode((string) file_get_contents('php://input'), true);
        return is_array($in) ? $in : [];
    }
    return $_POST;
}

/** Bytes dell'immagine da file caricato o da base64; null se non inviata */
function api_image(array $in, string $field): ?string
{
    if (!empty($_FILES[$field]['tmp_name']) && is_uploaded_file($_FILES[$field]['tmp_name'])) {
        if (($_FILES[$field]['error'] ?? 0) !== UPLOAD_ERR_OK) throw new RuntimeException('Caricamento non riuscito');
        return (string) file_get_contents($_FILES[$field]['tmp_name']);
    }
    $b64 = (string) ($in[$field . '_base64'] ?? '');
    if ($b64 !== '') {
        $bytes = base64_decode((string) preg_replace('#^data:image/\w+;base64,#', '', $b64), true);
        if ($bytes === false) throw new RuntimeException("$field" . '_base64 non valido');
        return $bytes;
    }
    return null;
}

function api_mailchimp(): bool { require_once __DIR__ . '/contact.php'; return mailchimp_configured(); }

function api_handle(string $path): never
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $in = api_input();
    if ($method === 'POST' && strtoupper((string) ($in['_method'] ?? '')) === 'DELETE') $method = 'DELETE';

    if ($path === 'health') {
        json_out([
            'ok' => true, 'venue' => venue('id'), 'version' => trim((string) @file_get_contents(JM_ROOT . '/BUILD')) ?: 'dev',
            'php' => PHP_VERSION, 'languages' => JM_LANGS, 'events' => count(events_upcoming()),
            'apiToken' => strlen((string) cfg('api_token')) >= 24, 'mail' => (string) cfg('smtp_host') !== '' && (string) cfg('smtp_user') !== '' && (string) cfg('smtp_pass') !== '',
            'gtm' => (string) venue('gtm_id') !== '', 'google' => google_enabled(), 'mailchimp' => api_mailchimp(), 'noindex' => (bool) cfg('noindex'), 'imageResize' => function_exists('imagewebp'),
            'dataWritable' => is_writable(data_dir()), 'mediaWritable' => is_writable(events_media_dir()),
        ]);
    }

    if ($path === 'events' && $method === 'GET') {
        $list = events_upcoming();   // stesso ordine del carosello
        if (!empty($_GET['all']) && api_authorized()) {
            $seen = array_column($list, 'id');
            foreach (events_all() as $e) if (!in_array($e['id'], $seen, true)) $list[] = $e;   // in coda quelli non visibili
        }
        json_out(['events' => array_map('event_public', $list)]);
    }

    // iscritti alla mailing list (consenso marketing dal modulo contatti o dal modulo newsletter): JSON, oppure ?format=csv per Mailchimp
    if ($path === 'subscribers' && $method === 'GET') {
        api_require_token();
        require_once __DIR__ . '/contact.php';
        $subs = subscribers_all();
        if (($_GET['format'] ?? '') !== 'csv') json_out(['count' => count($subs), 'mailchimp' => mailchimp_configured(), 'subscribers' => $subs]);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="iscritti-' . venue('id') . '-' . gmdate('Ymd') . '.csv"');
        $o = fopen('php://output', 'w');
        fputcsv($o, ['Email Address', 'First Name', 'Last Name', 'Phone', 'Country', 'Language', 'Source', 'Consent Date', 'Consent Text', 'Mailchimp']);
        foreach ($subs as $r) {
            [$fn, $ln] = array_pad(explode(' ', (string) ($r['name'] ?? ''), 2), 2, '');
            fputcsv($o, [$r['email'], $fn, $ln, $r['phone'] ?? '', $r['country'] ?? '', $r['lang'] ?? '', $r['source'] ?? '', $r['at'] ?? '', $r['consent_text'] ?? '', $r['mailchimp'] ?? '']);
        }
        exit;
    }

    // scheda Google: collegamento e sincronizzazione degli eventi (app/google.php)
    if ($path === 'google' || str_starts_with($path, 'google/')) google_handle((string) substr($path, 7), $method, $in);

    // posizioni manuali del carosello: {"order": ["slug-1", "slug-2", …]}
    if ($path === 'events/reorder') {
        api_require_token();
        if ($method !== 'POST') json_out(['error' => 'Metodo non consentito'], 405);
        $order = $in['order'] ?? null;
        if (is_string($order)) $order = json_decode($order, true) ?? array_filter(array_map('trim', explode(',', $order)));
        if (!is_array($order)) json_out(['error' => 'Serve "order": elenco di slug nell\'ordine voluto (anche vuoto, per tornare all\'ordine automatico)'], 400);
        $order = array_values(array_map('strval', $order));
        if (count($order) !== count(array_unique($order))) json_out(['error' => 'Slug ripetuti in "order"'], 400);
        $list = events_all();
        $visible = array_column(events_upcoming(), 'slug');
        $unknown = array_values(array_diff($order, array_column($list, 'slug')));
        if ($unknown) json_out(['error' => 'Eventi non trovati: ' . implode(', ', $unknown), 'unknown' => $unknown], 400);
        $hidden = array_values(array_diff($order, $visible));
        if ($hidden) json_out(['error' => 'Eventi non visibili nel carosello (nascosti o scaduti): ' . implode(', ', $hidden), 'not_visible' => $hidden], 400);
        // un'unica scrittura: o cambia tutto l'ordine o non cambia nulla; date e scadenze non vengono toccate
        $at = array_flip($order);
        foreach ($list as &$e) $e['order'] = isset($at[$e['slug']]) ? $at[$e['slug']] + 1 : null;
        unset($e);
        events_write($list);
        json_out(['order' => array_column(events_upcoming(), 'slug'), 'events' => array_map('event_public', events_upcoming())]);
    }

    if (!preg_match('#^events(?:/([A-Za-z0-9_-]+))?$#', $path, $m)) json_out(['error' => 'Risorsa sconosciuta'], 404);
    api_require_token();
    $key = $m[1] ?? null;
    $list = events_all();
    $idx = null;
    if ($key !== null) {
        foreach ($list as $i => $e) if ($e['id'] === $key || $e['slug'] === $key) $idx = $i;
        if ($idx === null) json_out(['error' => 'Evento non trovato'], 404);
    }

    try {
        if ($method === 'DELETE') {
            if ($idx === null) json_out(['error' => 'Indica l\'evento da eliminare'], 400);
            $gone = $list[$idx];
            foreach (['image', 'extra_image'] as $k) if ($gone[$k] !== '') @unlink(events_media_dir() . '/' . basename($gone[$k]));
            google_forget_event($gone);   // toglie anche il post dalla scheda Google
            unset($list[$idx]);
            events_write($list);
            json_out(['deleted' => $gone['id']]);
        }
        if ($method !== 'POST') json_out(['error' => 'Metodo non consentito'], 405);

        $cur = $idx !== null ? $list[$idx] : [];
        $ev = $cur;
        foreach (['title', 'date', 'time', 'expires', 'slug', 'link'] as $f) if (array_key_exists($f, $in)) $ev[$f] = trim((string) $in[$f]);
        foreach (['published', 'featured'] as $f) if (array_key_exists($f, $in)) $ev[$f] = filter_var($in[$f], FILTER_VALIDATE_BOOLEAN);
        if (array_key_exists('price', $in)) $ev['price'] = trim((string) $in['price']) === '' ? null : str_replace(',', '.', (string) $in['price']);
        $desc = $cur['description'] ?? ['en' => '', 'it' => ''];
        foreach (['en', 'it'] as $l) if (array_key_exists("description_$l", $in)) $desc[$l] = trim((string) $in["description_$l"]);
        $ev['description'] = $desc;
        if (($ev['title'] ?? '') === '') json_out(['error' => 'Serve il titolo (title)'], 400);
        if (($ev['date'] ?? '') !== '' && $ev['date'] !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $ev['date'])) json_out(['error' => 'date deve essere YYYY-MM-DD (o vuoto)'], 400);
        if (($ev['expires'] ?? '') !== '' && $ev['expires'] !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $ev['expires'])) json_out(['error' => 'expires deve essere YYYY-MM-DD (o vuoto)'], 400);
        $last = (string) (($ev['expires'] ?? '') ?: ($ev['date'] ?? ''));
        if ($last !== '' && $last < rome_today()) json_out(['error' => "Evento già scaduto ($last): verrebbe cancellato subito. Controlla date/expires"], 400);
        if (isset($ev['link']) && $ev['link'] !== '' && !preg_match('#^(https://|/|\#)#', $ev['link'])) json_out(['error' => 'link deve iniziare con https://, / oppure #'], 400);
        $ev['updated_at'] = gmdate('c');
        $ev = event_normalize($ev);
        if ($ev['slug'] === 'reorder') $ev['slug'] .= '-' . substr($ev['id'], -4);   // nome riservato all'API
        // slug unico
        foreach ($list as $i => $other) if ($i !== $idx && $other['slug'] === $ev['slug']) $ev['slug'] .= '-' . substr($ev['id'], -4);

        foreach (['image', 'extra_image'] as $field) {
            $bytes = api_image($in, $field);
            if ($bytes !== null) {
                $new = event_store_image($bytes, $ev['slug'] . ($field === 'extra_image' ? '-extra' : ''));
                if (!empty($cur[$field])) @unlink(events_media_dir() . '/' . basename($cur[$field]));
                $ev[$field] = $new;
            }
        }
        if (!empty($in['remove_extra_image']) && $ev['extra_image'] !== '') { @unlink(events_media_dir() . '/' . basename($ev['extra_image'])); $ev['extra_image'] = ''; }
        if ($ev['image'] === '') json_out(['error' => 'Serve la locandina (file "image" o "image_base64")'], 400);

        $ev = google_sync_event($ev);   // crea o aggiorna il post "Evento" sulla scheda Google (non fa nulla se non è collegata)
        if ($idx === null) $list[] = $ev; else $list[$idx] = $ev;
        events_write($list);
        json_out(['event' => event_public($ev)], $idx === null ? 201 : 200);
    } catch (RuntimeException $e) {
        json_out(['error' => $e->getMessage()], 400);
    }
}
