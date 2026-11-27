<?php
/** Prenotazione del ristorante: widget del modulo booking/restaurant in un iframe ad altezza automatica. */
$v = venue();
// 'restaurant_external': widget di un servizio esterno (indirizzo completo), usato al posto del modulo interno finché è indicato nella scheda
$external = (string) ($v['booking']['restaurant_external'] ?? '');
$src = $external !== '' ? $external : $v['booking']['restaurant_widget'] . '?lang=' . lang() . '&nologo=1';
?>
<section class="booking">
  <header class="booking__head">
    <h1><?= e(t('booking.restaurant_title')) ?></h1>
    <p><?= e(t('booking.restaurant_intro')) ?></p>
  </header>
<?php if (!restaurant_online()): /* prenotazioni online sospese: solo il telefono */ ?>
  <div class="booking__phone">
    <p class="booking__phone-label"><?= e(t('booking.phone_label')) ?></p>
    <a class="booking__phone-number" href="tel:<?= e($v['phone']) ?>" data-track="phone" data-loc="booking_restaurant"><?= e($v['phone_display']) ?></a>
    <div class="actions">
      <a class="btn" href="tel:<?= e($v['phone']) ?>" data-track="phone" data-loc="booking_restaurant_btn"><?= e(t('booking.phone_call')) ?></a>
<?php if (!empty($v['whatsapp'])): ?>      <a class="btn btn--ghost" href="https://wa.me/<?= e(ltrim($v['whatsapp'], '+')) ?>" target="_blank" rel="noopener" data-track="whatsapp" data-loc="booking_restaurant">WhatsApp</a>
<?php endif; ?>
<?php if (!empty($v['menu_pdf'])): ?>      <a class="btn btn--ghost" href="<?= e(media($v['menu_pdf'])) ?>" target="_blank" rel="noopener" data-track="menu" data-loc="booking_restaurant"><?= e(t('pages.restaurant.menu')) ?></a>
<?php endif; ?>
    </div>
<?php if (trim((string) t('booking.phone_note')) !== ''): ?>    <p class="booking__phone-note"><?= e(t('booking.phone_note')) ?></p>
<?php endif; ?>
  </div>
</section>
<?php part('contact', ['topic' => 'booking', 'title' => t('booking.request_title'), 'intro' => t('booking.request_intro'), 'info' => false]); ?>
<?php return; endif; ?>
  <div class="booking__frame">
<?php if ($external !== ''): ?>
    <iframe class="booking__external" src="<?= e($src) ?>" title="<?= e(t('booking.frame_title')) ?>" loading="eager"></iframe>
<?php else: ?>
    <iframe id="booking-frame" src="<?= e($src) ?>" title="<?= e(t('booking.frame_title')) ?>" loading="eager" allow="payment" scrolling="no"></iframe>
<?php endif; ?>
    <noscript><p><?= e(t('booking.noscript')) ?></p></noscript>
  </div>
  <p class="booking__help"><a href="tel:<?= e($v['phone']) ?>" data-track="phone" data-loc="booking_restaurant"><?= e(t('booking.help')) ?></a></p>
</section>
