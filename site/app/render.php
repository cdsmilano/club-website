<?php
/** Composizione delle pagine: layout comune + modello della pagina + parti riutilizzabili. */
declare(strict_types=1);

if (!defined('JM_SITE')) { http_response_code(404); exit; }

function render(string $template, array $page): never
{
    header('Content-Type: text/html; charset=utf-8');
    if (!headers_sent() && http_response_code() === 200) header('Cache-Control: public, max-age=120');
    $page['template'] = $template;
    require __DIR__ . '/templates/layout.php';
    exit;
}

function render_404(): never
{
    http_response_code(404);
    render('404', ['route' => '404', 'title' => t('notfound.title') . ' | ' . venue('name'), 'description' => '', 'noindex' => true,
                   'alternates' => [lang() => url('home', [], lang(), true)]]);
}

/** Include una parte (app/templates/parts/<nome>.php) con variabili locali */
function part(string $name, array $vars = []): void
{
    extract($vars, EXTR_SKIP);
    require __DIR__ . "/templates/parts/$name.php";
}

/** Paragrafi da un testo o da una lista di testi */
function paragraphs($text, string $class = ''): string
{
    $out = '';
    foreach ((array) $text as $p) if (trim((string) $p) !== '') $out .= '<p' . ($class ? ' class="' . $class . '"' : '') . '>' . nl2br(e(trim((string) $p))) . '</p>';
    return $out;
}

/** Indirizzo del locale su una riga */
function address_line(): string
{
    $a = venue('address');
    return $a['street'] . ', ' . $a['zip'] . ' ' . $a['city'];
}

/** Indirizzo cliccabile: apre il locale su Google Maps */
function address_link(string $text, string $loc): string
{
    $href = venue('maps_url') ?: 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(venue('name') . ', ' . address_line());
    return '<a class="addr" href="' . e($href) . '" target="_blank" rel="noopener" data-track="directions" data-loc="' . e($loc) . '">' . e($text) . '</a>';
}

/** Rende cliccabile l'indirizzo dentro un testo già convertito in HTML */
function link_address(string $html, string $loc): string
{
    return str_replace(e(address_line()), address_link(address_line(), $loc), $html);
}

/** Icone in linea (SVG): nessuna libreria esterna */
function icon(string $name): string
{
    $p = [
        'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="17.3" cy="6.7" r="1.2"/>',
        'tiktok' => '<path d="M14 3v10.5a3.5 3.5 0 1 1-3.500-3.500M14 3c.4 2.700 2 4.400 4.600 4.700" fill="none" stroke="currentColor" stroke-width="1.900" stroke-linecap="round" stroke-linejoin="round"/>',
        'facebook' => '<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/>',
        'x' => '<path d="M4.500 4l15 16M19.500 4l-15 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
        'arrow' => '<path d="M13.500 5l7 7-7 7M20 12H3.500" fill="none" stroke="currentColor" stroke-width="1.600" stroke-linecap="round" stroke-linejoin="round"/>',
        'prev' => '<path d="M14.500 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
        'next' => '<path d="M9.500 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
        'chev' => '<path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
    ][$name] ?? '';
    return '<svg class="icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false" fill="currentColor">' . $p . '</svg>';
}
