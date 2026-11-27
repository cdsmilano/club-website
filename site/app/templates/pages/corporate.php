<?php /** Pagina Eventi aziendali. Immagini: venue('corporate_images') → hero, side, place (predefinite: quelle di Milano). */
$ci = (array) venue('corporate_images', []) + ['hero' => 'corporate', 'side' => 'restaurant-room', 'side_alt' => 'blocks.restaurant.alt', 'place' => 'torre-branca'];
$hasPlace = t('pages.corporate.tower_title') !== 'pages.corporate.tower_title'; ?>
<section class="page-hero">
  <?= img($ci['hero'], [768, 1280, 1920], '100vw', (string) t('pages.corporate.hero_alt'), 1920, 1080, ['loading' => 'eager', 'fetchpriority' => 'high']) ?>
  <div class="page-hero__content">
    <h1><?= e(t('pages.corporate.title')) ?></h1>
    <div class="actions"><a class="btn" href="#contact" data-track="book_corporate" data-loc="page"><?= e(t('btn.booking_corporate')) ?></a></div>
  </div>
</section>
<section class="prose pattern">
  <?= paragraphs(t('pages.corporate.text'), 'lead') ?>
</section>
<section class="split">
  <div class="split__text">
    <h2 class="section-title section-title--left"><?= e(t('pages.corporate.services_title')) ?></h2>
    <p><?= e(t('pages.corporate.services_intro')) ?></p>
    <ul class="ticks">
<?php foreach ((array) t('pages.corporate.services') as $s): ?>      <li><?= e($s) ?></li>
<?php endforeach; ?>
    </ul>
  </div>
  <div class="split__media">
    <?= img($ci['side'], [768, 1280], '(min-width: 861px) 45vw, 100vw', (string) t($ci['side_alt']), 1920, 1280) ?>
  </div>
</section>
<?php if ($hasPlace): ?>
<section class="split split--reverse pattern">
  <div class="split__text">
    <h2 class="section-title section-title--left"><?= e(t('pages.corporate.tower_title')) ?></h2>
    <?= paragraphs(t('pages.corporate.tower')) ?>
  </div>
  <div class="split__media">
    <?= img($ci['place'], [640, 1300], '(min-width: 861px) 45vw, 100vw', (string) t('pages.corporate.tower_alt'), 1300, 1300) ?>
  </div>
</section>
<?php endif; ?>
<?php part('contact', ['topic' => 'corporate', 'title' => t('pages.corporate.contact_title')]); part('map'); ?>
