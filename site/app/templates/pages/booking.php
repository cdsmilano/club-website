<?php
/** Prenota: tre pannelli (aperitivo, ristorante, club) con le immagini dello slider della home. */
$panels = (array) venue('booking_hub', []);   // locale senza ristorante: pannelli scelti nella scheda (key, image, route, track)
if (!$panels) {
if (feature('aperitif') && feature('club')) $panels[] = ['key' => 'aperitif', 'image' => 'hero-aperitif', 'route' => 'booking-club', 'track' => 'book_aperitif', 'focus' => '88% 50%'];
if (feature('restaurant')) $panels[] = ['key' => 'restaurant', 'image' => 'hero-restaurant', 'route' => 'booking-restaurant', 'track' => 'book_restaurant'];
if (feature('club')) $panels[] = ['key' => 'club', 'image' => 'hero-club', 'route' => 'booking-club', 'track' => 'book_club'];
}
$panels = array_values(array_filter($panels, static fn ($p) => route_enabled($p['route'])));
?>
<section class="hub">
  <header class="hub__head">
    <h1><?= e(t('booking.hub_title')) ?></h1>
    <p><?= e(t('booking.hub_intro')) ?></p>
  </header>
  <div class="hub__panels hub__panels--<?= count($panels) ?>">
<?php foreach ($panels as $i => $p): ?>
    <a class="hub__panel" href="<?= e(url($p['route'])) ?>" style="--i:<?= $i ?>" data-track="<?= e($p['track']) ?>" data-loc="booking_hub">
      <?= img($p['image'], [768, 1280, 1920], '(min-width: 861px) 50vw, 100vw', '', 1920, 1080, ['loading' => 'eager'] + (isset($p['focus']) ? ['style' => 'object-position:' . $p['focus']] : [])) ?>
      <span class="hub__body">
        <span class="hub__num">0<?= $i + 1 ?></span>
        <span class="hub__title"><?= e(t('hero.' . $p['key'])) ?></span>
        <span class="hub__text"><?= e(t('booking.hub_' . $p['key'])) ?></span>
        <span class="btn hub__btn"><?= e(t('btn.booking_' . $p['key'])) ?><?= icon('next') ?></span>
      </span>
    </a>
<?php endforeach; ?>
  </div>
</section>
