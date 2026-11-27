<?php /** Prenotazione del club (e dell'aperitivo): widget ufficiale Xceed. */ $v = venue(); ?>
<section class="booking">
  <header class="booking__head">
    <h1><?= e(t('booking.club_title')) ?></h1>
    <p><?= e(t('booking.club_intro')) ?></p>
  </header>
  <div class="booking__xceed">
    <div id="xceed-widget"></div>
    <noscript><p><?= e(t('booking.noscript')) ?></p></noscript>
  </div>
  <p class="booking__help"><a href="tel:<?= e($v['phone']) ?>" data-track="phone" data-loc="booking_club"><?= e(t('booking.help')) ?></a></p>
</section>
<script src="<?= e($v['booking']['xceed_loader']) ?>" defer></script>
<?php $more = (array) t('pages.booking-club.more'); if ($more && $more !== ['pages.booking-club.more']): ?>
<section class="prose pattern booking__more">
  <h2 class="section-title"><?= e(t('pages.booking-club.more_title')) ?></h2>
  <?= paragraphs($more) ?>
  <p class="booking__links">
    <a class="arrow-link" href="<?= e(url('tables')) ?>"><?= e(t('meta.tables.name')) ?> <?= icon('arrow') ?></a>
    <a class="arrow-link" href="<?= e(url('directions')) ?>"><?= e(t('meta.directions.name')) ?> <?= icon('arrow') ?></a>
  </p>
</section>
<?php endif; ?>
