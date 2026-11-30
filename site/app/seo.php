<?php
/**
 * SEO: meta della pagina, alternative per lingua (hreflang), dati strutturati, sitemap e robots.
 */
declare(strict_types=1);

if (!defined('JM_SITE')) { http_response_code(404); exit; }

/** Indirizzi della stessa pagina nelle varie lingue: ['en' => 'https://…', 'it' => 'https://…'] */
function page_alternates(string $route, array $params = []): array
{
    $out = [];
    foreach (JM_LANGS as $l) $out[$l] = url($route, $params, $l, true);
    return $out;
}

/** Titolo entro la lunghezza mostrata da Google (~60 caratteri): se è troppo lungo si toglie il " | nome del locale" finale */
function seo_fit_title(string $t): string
{
    $suffix = ' | ' . venue('name');
    if (mb_strlen($t) > 62 && str_ends_with($t, $suffix) && mb_strlen($t) - mb_strlen($suffix) >= 25) $t = mb_substr($t, 0, mb_strlen($t) - mb_strlen($suffix));
    return $t;
}

/** Descrizione entro ~160 caratteri: si chiude all'ultima frase intera che ci sta, altrimenti all'ultima parola */
function seo_fit_description(string $d, int $max = 160): string
{
    if (mb_strlen($d) <= $max) return $d;
    $cut = mb_substr($d, 0, $max);
    $dot = max((int) mb_strrpos($cut, '. '), (int) mb_strrpos($cut, ': '));
    if (mb_substr($cut, -1) === '.') return $cut;
    if ($dot >= 120 && mb_substr($cut, $dot, 1) === '.') return mb_substr($cut, 0, $dot + 1);
    $sp = (int) mb_strrpos(mb_substr($cut, 0, $max - 1), ' ');
    return rtrim(mb_substr($cut, 0, $sp ?: $max - 1), " ,;:–-") . '…';
}

/** Tag <head> per titolo, descrizione, canonical, hreflang, Open Graph */
function seo_head(array $page): string
{
    $title = seo_fit_title((string) $page['title']); $desc = seo_fit_description((string) ($page['description'] ?? ''));
    $alts = $page['alternates'] ?? []; $canonical = $alts[lang()] ?? site_url() . '/';
    $image = $page['image'] ?? (site_url() . '/venues/' . venue('id') . '/media/og.jpg');
    $h = '<title>' . e($title) . "</title>\n";
    if ($desc !== '') $h .= '<meta name="description" content="' . e($desc) . "\">\n";
    if (cfg('noindex') || !empty($page['noindex'])) $h .= "<meta name=\"robots\" content=\"noindex, nofollow\">\n";
    $h .= '<link rel="canonical" href="' . e($canonical) . "\">\n";
    if (count($alts) > 1) {
        foreach ($alts as $l => $u) $h .= '<link rel="alternate" hreflang="' . $l . '" href="' . e($u) . "\">\n";
        $h .= '<link rel="alternate" hreflang="x-default" href="' . e($alts[JM_LANGS[0]]) . "\">\n";
    }
    $og = ['og:type' => $page['og_type'] ?? 'website', 'og:site_name' => venue('name'), 'og:title' => $title, 'og:description' => $desc, 'og:url' => $canonical,
           'og:image' => $image, 'og:locale' => lang() === 'it' ? 'it_IT' : 'en_US'];
    foreach ($og as $k => $v) if ($v !== '') $h .= '<meta property="' . $k . '" content="' . e($v) . "\">\n";
    $h .= "<meta name=\"twitter:card\" content=\"summary_large_image\">\n";
    return $h;
}

/** Dati strutturati del locale (schema.org) + pagina + eventi in programma */
function seo_jsonld(array $page): string
{
    $v = venue(); $site = site_url(); $mediaBase = $site . '/venues/' . $v['id'] . '/media/';
    $types = [];
    if (feature('restaurant')) $types[] = 'Restaurant';
    if (feature('club')) $types[] = 'NightClub';
    if (!$types) $types[] = 'LocalBusiness';
    $biz = [
        '@type' => count($types) === 1 ? $types[0] : $types,
        '@id' => $site . '/#venue',
        'name' => $v['name'],
        'url' => $site . '/',
        'description' => (string) t('meta.home.description'),
        'image' => [$mediaBase . 'og.jpg'],
        'logo' => $mediaBase . 'logo-gold.png',
        'telephone' => $v['phone'],
        'email' => $v['email'],
        'priceRange' => $v['price_range'] ?? '€€€',
        'address' => ['@type' => 'PostalAddress', 'streetAddress' => $v['address']['street'], 'postalCode' => $v['address']['zip'],
                      'addressLocality' => $v['address']['city'], 'addressRegion' => $v['address']['region'], 'addressCountry' => $v['address']['country']],
        'geo' => ['@type' => 'GeoCoordinates', 'latitude' => $v['geo'][0], 'longitude' => $v['geo'][1]],
        'sameAs' => array_values($v['social'] ?? []),
    ];
    if (!empty($v['maps_url'])) $biz['hasMap'] = $v['maps_url'];
    if (!empty($v['hours']['opens']) && !empty($v['hours']['closes'])) {
        $biz['openingHoursSpecification'] = [['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => (array) ($v['hours']['days'] ?? ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']),
                                              'opens' => $v['hours']['opens'], 'closes' => $v['hours']['closes']]
            // locale stagionale: gli orari valgono solo nel periodo di apertura
            + (!empty($v['season']['from']) && !empty($v['season']['to']) ? ['validFrom' => $v['season']['from'], 'validThrough' => $v['season']['to']] : [])];
    }
    // aperture straordinarie: con 'event_days' => true negli orari, ogni evento in un giorno fuori dai giorni fissi
    // viene dichiarato come apertura di quella data, con gli stessi orari
    if (!empty($v['hours']['event_days']) && !empty($v['hours']['opens']) && !empty($v['hours']['closes']) && feature('club')) {
        require_once __DIR__ . '/events.php';
        $fixed = (array) ($v['hours']['days'] ?? []);
        $extra = [];
        foreach (events_upcoming() as $ev) {
            $d = (string) ($ev['date'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || isset($extra[$d]) || in_array(date('l', strtotime($d)), $fixed, true)) continue;
            $extra[$d] = ['@type' => 'OpeningHoursSpecification', 'validFrom' => $d, 'validThrough' => $d, 'opens' => $v['hours']['opens'], 'closes' => $v['hours']['closes']];
            if (count($extra) >= 20) break;
        }
        if ($extra) $biz['specialOpeningHoursSpecification'] = array_values($extra);
    }
    if (feature('restaurant')) {
        $biz['servesCuisine'] = $v['cuisine'] ?? ['Italian'];
        $biz['acceptsReservations'] = restaurant_online() ? url('booking-restaurant', [], lang(), true) : 'True';   // solo per telefono: si prenota, ma non online
        if (!empty($v['menu_pdf'])) $biz['hasMenu'] = $mediaBase . $v['menu_pdf'];
    }
    if (!empty($v['company'])) $biz['parentOrganization'] = ['@type' => 'Organization', 'name' => $v['company'], 'vatID' => $v['vat'] ?? null];

    $graph = [$biz, ['@type' => 'WebSite', '@id' => $site . '/#website', 'url' => $site . '/', 'name' => $v['name'], 'inLanguage' => JM_LANGS, 'publisher' => ['@id' => $site . '/#venue']]];

    if (!empty($page['breadcrumb'])) {
        $items = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => url('home', [], lang(), true)]];
        foreach ($page['breadcrumb'] as $i => [$name, $u]) $items[] = ['@type' => 'ListItem', 'position' => $i + 2, 'name' => $name, 'item' => $u];
        $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }
    $events = !empty($page['event']) ? [$page['event']] : (($page['route'] ?? '') === 'home' ? events_upcoming() : []);
    $tz = new DateTimeZone('Europe/Rome');
    // date complete di inizio e fine: la serata finisce all'orario di chiusura, quindi di solito il giorno dopo
    $when = static function (string $date, string $start) use ($tz): array {
        $closes = (string) (venue('hours')['closes'] ?? '05:00');
        $endDay = $closes <= $start ? (new DateTimeImmutable($date, $tz))->modify('+1 day')->format('Y-m-d') : $date;
        $iso = static fn (string $d, string $t) => $d . 'T' . $t . ':00' . (new DateTimeImmutable($d . ' ' . $t, $tz))->format('P');
        return [$iso($date, $start), $iso($endDay, $closes)];
    };
    $vname = (string) venue('name');
    foreach ($events as $ev) {
        if ($ev['date'] === null) continue;
        $start = (string) ($ev['time'] ?: '23:30');
        [$from, $to] = $when($ev['date'], $start);
        $book = google_event_link($ev);
        $desc = $ev['description'][lang()] ?: ($ev['description']['en'] ?: (lang() === 'it'
            ? $ev['title'] . ' al ' . $vname . ' – ' . format_date($ev['date'], 'it') . ', dalle ' . $start . '. Biglietti e tavoli online.'
            : $ev['title'] . ' at ' . $vname . ' – ' . format_date($ev['date'], 'en') . ', from ' . $start . '. Tickets and tables online.'));
        $graph[] = array_filter([
            '@type' => 'Event', 'name' => $ev['title'], 'startDate' => $from, 'endDate' => $to,
            'eventStatus' => 'https://schema.org/EventScheduled', 'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'location' => ['@id' => $site . '/#venue'], 'organizer' => ['@id' => $site . '/#venue'],
            'image' => $ev['image'] !== '' ? [event_image_url($ev['image'], true)] : null,
            'description' => $desc,
            'performer' => ['@type' => 'PerformingGroup', 'name' => $ev['title']],
            'offers' => ['@type' => 'Offer', 'url' => $book, 'availability' => 'https://schema.org/InStock', 'price' => number_format((float) ($ev['price'] ?? (($ev['slug'] === (special()['event_slug'] ?? null) ? (special()['price'] ?? null) : null) ?? venue('event_price_eur', 20))), 2, '.', ''), 'priceCurrency' => 'EUR', 'validFrom' => (string) ($ev['created_at'] ?? gmdate('c'))],
            'url' => (event_has_page($ev) && ($ev['slug'] !== (special()['event_slug'] ?? null))) ? url('event', ['slug' => $ev['slug']], lang(), true) : $book,
        ]);
    }
    if (!empty($page['info']['faq'])) {   // domande frequenti delle pagine informative
        $v2 = venue();
        $fill = static fn (string $s): string => strtr($s, ['{phone}' => $v2['phone_display'], '{venue}' => $v2['name'], '{address}' => $v2['address']['street'] . ', ' . $v2['address']['zip'] . ' ' . $v2['address']['city']]);
        $graph[] = ['@type' => 'FAQPage', 'mainEntity' => array_map(static fn ($qa) => ['@type' => 'Question', 'name' => $fill($qa[0]), 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $fill($qa[1])]], $page['info']['faq'])];
    }
    if (!empty($page['special'])) {
        $sp = $page['special'];
        [$from, $to] = $when($sp['date'], $sp['time']);
        $graph[] = ['@type' => 'Event', 'name' => $sp['text']['name'], 'description' => $sp['text']['description'],
            'startDate' => $from, 'endDate' => $to,
            'performer' => ['@type' => 'PerformingGroup', 'name' => $sp['text']['name']],
            'offers' => ['@type' => 'Offer', 'url' => preg_replace('#^(https?://[^/]+).*$#', '$1', site_url()) . base_path() . $sp['book'], 'availability' => 'https://schema.org/InStock', 'price' => number_format((float) ($sp['price'] ?? venue('event_price_eur', 20)), 2, '.', ''), 'priceCurrency' => 'EUR', 'validFrom' => '2026-11-01T00:00:00+01:00'],
            'eventStatus' => 'https://schema.org/EventScheduled', 'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'location' => ['@id' => $site . '/#venue'], 'organizer' => ['@id' => $site . '/#venue'],
            'image' => [$mediaBase . $sp['og'], $mediaBase . $sp['flyer'] . '-' . max($sp['flyer_size'][0] ?? [1200]) . '.webp'], 'url' => special_url(null, true)];
    }
    return '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
}

function seo_sitemap(): never
{
    header('Content-Type: application/xml; charset=utf-8');
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
    $add = static function (string $route, array $params = []) use (&$x): void {
        $alts = page_alternates($route, $params);
        foreach ($alts as $u) {
            $x .= '  <url><loc>' . e($u) . '</loc>';
            foreach ($alts as $l => $a) $x .= '<xhtml:link rel="alternate" hreflang="' . $l . '" href="' . e($a) . '"/>';
            $x .= "</url>\n";
        }
    };
    foreach (JM_ROUTES as $route => $_) if (!in_array($route, ['event', 'special'], true) && route_enabled($route)) $add($route);
    if (special()) $add('special', ['slug' => special()['slug']]);
    $spSlug = special()['event_slug'] ?? null;   // la scheda dell'evento speciale rimanda alla sua pagina dedicata: non va in sitemap
    foreach (events_upcoming() as $ev) if (event_has_page($ev) && $ev['slug'] !== $spSlug) $add('event', ['slug' => $ev['slug']]);
    echo $x . '</urlset>';
    exit;
}

function seo_robots(): never
{
    header('Content-Type: text/plain; charset=utf-8');
    echo cfg('noindex')
        ? "User-agent: *\nDisallow: /\n"
        : "User-agent: *\nAllow: /\nDisallow: " . base_path() . "/api/\n\nSitemap: " . site_url() . "/sitemap.xml\n";
    exit;
}
