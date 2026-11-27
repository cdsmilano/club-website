<?php /** Pagina Ristorante */ $v = venue(); ?>
<section class="page-hero">
  <?= img('restaurant-room', [768, 1280, 1920], '100vw', (string) t('pages.restaurant.room_alt'), 1920, 1280, ['loading' => 'eager', 'fetchpriority' => 'high']) ?>
  <div class="page-hero__content">
    <h1><?= e(t('pages.restaurant.title')) ?></h1>
    <div class="actions">
<?php if (!empty($v['menu_pdf'])): ?>      <a class="btn btn--ghost" href="<?= e(media($v['menu_pdf'])) ?>" target="_blank" rel="noopener" data-track="menu" data-loc="page"><?= e(t('pages.restaurant.menu')) ?></a>
<?php endif; ?>
      <a class="btn" href="<?= e(url('booking-restaurant')) ?>" data-track="book_restaurant" data-loc="page"><?= e(t('pages.restaurant.book')) ?></a>
    </div>
  </div>
</section>
<section class="split pattern">
  <div class="split__text">
    <?= paragraphs(t('pages.restaurant.text'), 'lead') ?>
    <h2 class="eyebrow"><?= e(t('pages.restaurant.info_title')) ?></h2>
    <?= paragraphs(t('pages.restaurant.info')) ?>
    <div class="actions">
      <a class="btn" href="<?= e(url('booking-restaurant')) ?>" data-track="book_restaurant" data-loc="restaurant_text"><?= e(t('pages.restaurant.book_online')) ?></a>
    </div>
  </div>
  <div class="split__media">
    <?= img('dish', [480, 1080], '(min-width: 861px) 45vw, 100vw', (string) t('pages.restaurant.hero_alt'), 1080, 1080) ?>
  </div>
</section>
<?php part('contact', ['topic' => 'restaurant']); part('map'); ?>
