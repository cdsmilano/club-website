<?php
/**
 * club-website – punto d'ingresso unico: tutte le richieste passano da qui (vedi .htaccess).
 */
declare(strict_types=1);
define('JM_SITE', true);
require __DIR__ . '/app/bootstrap.php';

$uri = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$base = base_path();
if ($base !== '' && str_starts_with($uri, $base)) $uri = substr($uri, strlen($base));
$path = trim(rawurldecode($uri), '/');
$hasSlash = $uri === '' || str_ends_with($uri, '/');

// un solo indirizzo per i motori di ricerca: www.<dominio> rimanda al dominio ufficiale del locale (e viceversa)
$reqHost = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]);
$mainHost = strtolower((string) parse_url((string) venue('url'), PHP_URL_HOST));
if ($mainHost !== '' && $reqHost !== $mainHost && preg_replace('/^www\./', '', $reqHost) === preg_replace('/^www\./', '', $mainHost)
    && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    header('Location: https://' . $mainHost . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');
header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
if (cfg('noindex')) header('X-Robots-Tag: noindex, nofollow');

if ($path === 'robots.txt') seo_robots();
if ($path === 'sitemap.xml') seo_sitemap();
if ($path === 'api' || str_starts_with($path, 'api/')) { require __DIR__ . '/app/api.php'; api_handle(substr($path, 4) ?: 'health'); }
if ($path === 'contact') { require __DIR__ . '/app/contact.php'; contact_handle(); }
if ($path === 'form-challenge') { require __DIR__ . '/app/contact.php'; form_challenge_handle(); }
if ($path === 'newsletter') { require __DIR__ . '/app/contact.php'; newsletter_handle(); }
if ($path === 'index.php') { header('Location: ' . url('home'), true, 301); exit; }

// vecchi indirizzi del sito WordPress → nuove pagine
foreach ((array) venue('redirects', []) as $from => $to) {
    if ($path !== trim($from, '/')) continue;
    // destinazione che inizia con "/": indirizzo usato così com'è (es. link brevi verso un evento del widget Xceed)
    header('Location: ' . base_path() . ($to === '' ? '/' : ($to[0] === '/' ? $to : '/' . trim($to, '/') . '/')), true, 301); exit;
}

// vecchi link di pagamento di WordPress (es. /asp-products/500) → nuovi link (/booking/payments/500), solo fino alla data indicata
$legacy = (array) venue('legacy_payment_links', []);
if ($legacy && preg_match('#^' . preg_quote((string) $legacy['prefix'], '#') . '/(\d{2,6})(?:-\d+)?$#', $path, $m) && rome_today() <= (string) $legacy['until']) {
    header('Location: ' . base_path() . '/' . trim((string) $legacy['to'], '/') . '/' . (int) $m[1], true, 302);
    header('Cache-Control: no-store');
    exit;
}

// evento speciale: vecchi indirizzi e scheda dell'evento nel carosello portano alla pagina dedicata
if (($sp = special()) && (in_array($path, (array) ($sp['legacy'] ?? []), true) || preg_match('#^(?:it/eventi|events)/' . preg_quote((string) ($sp['event_slug'] ?? '-'), '#') . '$#', $path))) {
    lang(str_starts_with($path, 'it/') || str_starts_with($path, 'capodanno') ? 'it' : 'en');
    header('Location: ' . special_url(), true, 302); exit;
}

// ricerca della pagina
$match = null;
foreach (JM_LANGS as $l) {
    foreach (JM_ROUTES as $route => $def) {
        $re = '#^' . str_replace('\{slug\}', '([a-z0-9-]+)', preg_quote($def[$l], '#')) . '$#';
        if ($route === 'special' && (!special() || !preg_match($re, $path, $mm) || $mm[1] !== special()['slug'][$l])) continue;   // solo lo slug dell'evento attivo, nella sua lingua
        if (preg_match($re, $path, $m) && route_enabled($route)) { $match = [$route, $l, isset($m[1]) ? ['slug' => $m[1]] : []]; break 2; }
    }
}
lang($match[1] ?? (($path === 'it' || str_starts_with($path, 'it/')) ? 'it' : 'en'));

require __DIR__ . '/app/render.php';

if (!$match) render_404();
[$route, , $params] = $match;

// indirizzo canonico con la barra finale
if (!$hasSlash) {
    $q = (string) ($_SERVER['QUERY_STRING'] ?? '');
    header('Location: ' . url($route, $params) . ($q !== '' ? '?' . $q : ''), true, 301);
    exit;
}

$page = ['route' => $route, 'params' => $params, 'alternates' => page_alternates($route, $params)];
if ($route === 'event') {
    $ev = event_find($params['slug']);
    if (!$ev || !$ev['published'] || !event_has_page($ev)) render_404();
    $desc = $ev['description'][lang()] ?: $ev['description']['en'];
    $page += [
        'event' => $ev,
        'title' => $ev['title'] . ($ev['date'] ? ' – ' . format_date($ev['date']) : '') . ' | ' . venue('name'),
        'description' => mb_substr(trim((string) preg_replace('/\s+/', ' ', $desc)), 0, 155),
        'image' => $ev['image'] !== '' ? event_image_url($ev['image'], true) : null,
        'og_type' => 'article',
        'breadcrumb' => [[$ev['title'], url('event', $params, lang(), true)]],
    ];
} elseif ($route === 'special') {
    $sp = special(); $params = ['slug' => $sp['slug']];
    $page = ['route' => $route, 'params' => $params, 'alternates' => page_alternates($route, $params), 'special' => $sp,
        'title' => $sp['text']['title'], 'description' => $sp['text']['description'], 'og_type' => 'article',
        'image' => site_url() . '/venues/' . venue('id') . '/media/' . $sp['og'],
        'breadcrumb' => [[$sp['text']['name'], special_url(null, true)]]];
} else {
    $page += ['title' => (string) t("meta.$route.title"), 'description' => (string) t("meta.$route.description")];
    if ($route !== 'home') $page['breadcrumb'] = [[(string) t("meta.$route.name"), url($route, [], lang(), true)]];
}
if ((JM_ROUTES[$route]['template'] ?? '') === 'info') $page['info'] = (array) t("pages.$route");
render(JM_ROUTES[$route]['template'] ?? $route, $page);
