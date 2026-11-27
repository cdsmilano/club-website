<?php
/** Struttura comune a tutte le pagine. $page: route, title, description, alternates, template… */
$v = venue(); $th = $v['theme']; $route = $page['route']; $lang = lang();
$other = $lang === 'en' ? 'it' : 'en';
$otherUrl = $route === '404' ? url('home', [], $other) : url($route, $page['params'] ?? [], $other);
$jm = ['gtm' => (string) ($v['gtm_id'] ?? ''), 'oai' => (string) ($v['openai_pixel_id'] ?? ''), 'lang' => $lang, 'base' => base_path(), 'venue' => $v['id'], 'route' => $route,
       'geo' => $v['geo'], 'name' => $v['name'], 'leaflet' => [asset('assets/vendor/leaflet/leaflet.js'), asset('assets/vendor/leaflet/leaflet.css')]];
?><!doctype html>
<html lang="<?= $lang ?>"<?= ($th['mode'] ?? 'dark') === 'light' ? ' class="theme-light' . (!empty($th['brand_on_photos']) ? ' theme-brand' : '') . '"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?= seo_head($page) ?>
<meta name="theme-color" content="<?= e($th['bg']) ?>">
<link rel="icon" type="image/png" sizes="32x32" href="<?= e(media('favicon-32.png')) ?>">
<link rel="icon" type="image/png" sizes="192x192" href="<?= e(media('icon-192.png')) ?>">
<link rel="apple-touch-icon" href="<?= e(media('apple-touch-icon.png')) ?>">
<?php
// Caratteri e stile del marchio: elenco in venues/brand.php ('fonts'), file in brand/fonts/, regole in brand/brand.css
$fonts = (array) (brand()['fonts'] ?? []);
$ranges = [
    'latin' => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD',
    'latin_ext' => 'U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF',
];
foreach ($fonts as $f): if (!empty($f['latin']) && ($f['preload'] ?? true)): ?>
<link rel="preload" href="<?= e(asset('brand/fonts/' . $f['latin'])) ?>" as="font" type="font/woff2" crossorigin>
<?php endif; endforeach; ?>
<style>
<?php foreach ($fonts as $f): foreach ($ranges as $set => $range): if (empty($f[$set])) continue; ?>
@font-face{font-family:'<?= e($f['family']) ?>';font-style:<?= e($f['style'] ?? 'normal') ?>;font-weight:<?= e($f['weight'] ?? '400') ?>;font-display:swap;src:url(<?= e(asset('brand/fonts/' . $f[$set])) ?>) format('woff2');unicode-range:<?= $range ?>}
<?php endforeach; endforeach; ?>
:root{--bg:<?= e($th['bg']) ?>;--surface:<?= e($th['surface']) ?>;--surface-2:<?= e($th['surface2']) ?>;--accent:<?= e($th['accent']) ?>;--accent-2:<?= e($th['accent2']) ?>;--brand:<?= e($th['accent']) ?>;--pattern:url(<?= e(media('pattern-tile.webp')) ?>)}
</style>
<link rel="stylesheet" href="<?= e(asset('assets/css/site.css')) ?>">
<?php if (is_file(JM_ROOT . '/brand/brand.css')): ?><link rel="stylesheet" href="<?= e(asset('brand/brand.css')) ?>">
<?php endif; ?>
<script>window.dataLayer=window.dataLayer||[];window.JM=<?= json_encode($jm, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;</script>
<?= seo_jsonld($page) ?>

</head>
<body class="page-<?= e($page['template']) ?>">
<a class="skip" href="#main"><?= e(t('skip')) ?></a>
<?php part('header', ['route' => $route, 'otherUrl' => $otherUrl]); ?>
<main id="main">
<?php require __DIR__ . '/pages/' . $page['template'] . '.php'; ?>
</main>
<?php part('footer'); part('consent'); ?>
<script src="<?= e(asset('assets/js/site.js')) ?>" defer></script>
</body>
</html>
