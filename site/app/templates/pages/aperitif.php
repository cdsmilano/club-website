<?php /** Pagina Aperitivo: la prenotazione passa da Xceed (insieme alle serate del club). */ $alts = (array) t('pages.aperitif.cocktails_alt'); ?>
<?php $hasVideo = media_exists('aperitif.mp4'); $heroImg = (string) venue('aperitif_image', 'hero-aperitif'); ?>
<section class="page-hero<?= $hasVideo ? ' page-hero--video' : '' ?>">
<?php if ($hasVideo): ?>
  <video class="lazy-video" muted loop playsinline preload="none" poster="<?= e(media('aperitif-poster.webp')) ?>" data-src="<?= e(media('aperitif.mp4')) ?>" aria-label="<?= e(t('pages.aperitif.hero_alt')) ?>"></video>
<?php else: ?>
  <?= img($heroImg, [768, 1280, 1920], '100vw', (string) t('pages.aperitif.hero_alt'), 1920, 1080, ['loading' => 'eager', 'fetchpriority' => 'high']) ?>
<?php endif; ?>
  <div class="page-hero__content">
    <h1><?= e(t('pages.aperitif.title')) ?></h1>
<?php if (feature('club')): ?>
    <div class="actions"><a class="btn" href="<?= e(url('booking-club')) ?>" data-track="book_aperitif" data-loc="page"><?= e(t('btn.booking_aperitif')) ?></a></div>
<?php endif; ?>
  </div>
</section>
<section class="prose pattern">
  <?= paragraphs(t('pages.aperitif.text'), 'lead') ?>
<?php if (feature('club')): ?>  <p class="note"><?= e(t('pages.aperitif.book_note')) ?></p>
<?php endif; ?>
</section>
<?php if (media_exists('cocktail-1-480.webp')): ?>
<section class="gallery" aria-labelledby="cocktails-title">
  <h2 class="section-title" id="cocktails-title"><?= e(t('pages.aperitif.cocktails_title')) ?></h2>
  <div class="gallery__grid">
    <?= img('cocktail-1', [480, 1080], '(min-width: 861px) 33vw, 100vw', (string) ($alts[0] ?? ''), 1080, 1080) ?>
    <?= img('cocktail-2', [480, 1080], '(min-width: 861px) 33vw, 100vw', (string) ($alts[1] ?? ''), 1080, 1080) ?>
    <?= img('cocktail-3', [480], '(min-width: 861px) 33vw, 100vw', (string) ($alts[2] ?? ''), 480, 600) ?>
  </div>
</section>
<?php endif; ?>
<?php part('contact', ['topic' => 'aperitif', 'title' => t('pages.aperitif.contact_title')]); part('map'); ?>
