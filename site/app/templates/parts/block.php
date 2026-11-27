<?php
/**
 * Blocco della home: fascia di testo su pattern + fascia a tutta larghezza con immagine o video, titolo e pulsante.
 * $b: voce di venue('blocks') – key, image|video, route, cta, more (pagina di approfondimento facoltativa)
 */
$k = $b['key'];
?>
<section class="block" id="<?= e($k) ?>" aria-labelledby="block-<?= e($k) ?>">
  <div class="block__text pattern">
    <h2 class="section-title" id="block-<?= e($k) ?>"><?= e(t("blocks.$k.title")) ?></h2>
    <?= paragraphs(t("blocks.$k.text")) ?>
<?php if (!empty($b['more']) && route_enabled($b['more'])): ?>
    <p><a class="arrow-link" href="<?= e(url($b['more'])) ?>"><?= e(t('nav.' . $b['more'])) ?> <?= icon('arrow') ?></a></p>
<?php endif; ?>
  </div>
  <div class="block__media">
<?php if (!empty($b['video'])): ?>
    <video class="lazy-video" muted loop playsinline preload="none" poster="<?= e(media($b['video'] . '-poster.webp')) ?>" data-src="<?= e(media($b['video'] . '.mp4')) ?>" aria-label="<?= e(t("blocks.$k.alt")) ?>"></video>
<?php else: ?>
    <?= img($b['image'], [768, 1280, 1920], '100vw', (string) t("blocks.$k.alt"), 1920, 1080) ?>
<?php endif; ?>
    <div class="block__overlay">
      <p class="block__headline"><?= e(t("blocks.$k.headline")) ?></p>
<?php if (route_enabled($b['route'])): ?>
      <a class="btn btn--ghost" href="<?= e(url($b['route'])) ?>" data-track="<?= e(str_replace('booking_', 'book_', $b['cta'])) ?>" data-loc="block"><?= e(t('btn.' . $b['cta'])) ?> <?= icon('arrow') ?></a>
<?php endif; ?>
    </div>
  </div>
</section>
