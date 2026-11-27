<?php
/** Intestazione: logo, menu (con tendine Prenota e "World" del marchio), social, cambio lingua. */
$is = static fn (string $r) => $route === $r ? ' aria-current="page"' : '';
$others = array_filter(brand()['venues'], static fn ($b) => $b['id'] !== venue('id'));
?>
<header class="site-header" id="top">
  <a class="logo" href="<?= e(url('home')) ?>" aria-label="<?= e(venue('name')) ?> – Home">
    <img src="<?= e(media('logo-gold.webp')) ?>" alt="<?= e(venue('name')) ?>" width="640" height="192">
  </a>
  <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav" aria-label="<?= e(t('nav.open')) ?>" data-open="<?= e(t('nav.open')) ?>" data-close="<?= e(t('nav.close')) ?>"><span></span><span></span><span></span></button>
  <nav class="site-nav" id="site-nav" aria-label="<?= e(t('nav.main')) ?>">
    <ul class="menu">
      <li><a href="<?= e(url('home')) ?>"<?= $is('home') ?>><?= e(t('nav.home')) ?></a></li>
<?php if (feature('restaurant') || feature('club')): ?>
      <li class="has-sub">
        <button type="button" aria-expanded="false"><?= e(t('nav.booking')) ?><?= icon('chev') ?></button>
        <ul class="sub">
<?php if (feature('restaurant')): ?>          <li><a href="<?= e(url('booking-restaurant')) ?>"<?= $is('booking-restaurant') ?> data-track="book_restaurant" data-loc="nav"><?= e(t('nav.book_restaurant')) ?></a></li>
<?php endif; if (feature('club')): ?>          <li><a href="<?= e(url('booking-club')) ?>"<?= $is('booking-club') ?> data-track="book_club" data-loc="nav"><?= e(t('nav.book_club')) ?></a></li>
<?php endif; if (!feature('restaurant') && route_enabled('tables')): ?>          <li><a href="<?= e(url('tables')) ?>"<?= $is('tables') ?>><?= e(t('meta.tables.name')) ?></a></li>
<?php endif; ?>
        </ul>
      </li>
<?php endif; if (feature('aperitif')): ?>
      <li><a href="<?= e(url('aperitif')) ?>"<?= $is('aperitif') ?>><?= e(t('nav.aperitif')) ?></a></li>
<?php endif; if (feature('restaurant')): ?>
      <li><a href="<?= e(url('restaurant')) ?>"<?= $is('restaurant') ?>><?= e(t('nav.restaurant')) ?></a></li>
<?php endif; if (feature('corporate')): ?>
      <li><a href="<?= e(url('corporate')) ?>"<?= $is('corporate') ?>><?= e(t('nav.corporate')) ?></a></li>
<?php endif; if ($others): ?>
      <li class="has-sub">
        <button type="button" aria-expanded="false"><?= e(str_replace('{brand}', (string) (brand()['name'] ?? ''), t('nav.world'))) ?><?= icon('chev') ?></button>
        <ul class="sub">
<?php foreach ($others as $o): ?>          <li><a href="<?= e($o['url']) ?>" rel="noopener"><?= e($o['label']) ?></a></li>
<?php endforeach; ?>
        </ul>
      </li>
<?php endif; ?>
    </ul>
    <ul class="social">
<?php foreach ((array) venue('social', []) as $net => $href): ?>      <li><a href="<?= e($href) ?>" target="_blank" rel="noopener" aria-label="<?= e(ucfirst($net === 'x' ? 'X (Twitter)' : $net)) ?>" data-track="social" data-loc="<?= e($net) ?>"><?= icon($net) ?></a></li>
<?php endforeach; ?>
    </ul>
    <a class="lang" href="<?= e($otherUrl) ?>" hreflang="<?= lang() === 'en' ? 'it' : 'en' ?>" lang="<?= lang() === 'en' ? 'it' : 'en' ?>" aria-label="<?= e(t('lang_switch.label')) ?>"><?= e(t('lang_switch.code')) ?></a>
  </nav>
</header>
