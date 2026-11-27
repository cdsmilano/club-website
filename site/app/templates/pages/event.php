<?php
/** Pagina di un evento: locandina, data, descrizione, pulsante di prenotazione, eventuale menu. */
$ev = $page['event']; $v = venue();
$desc = $ev['description'][lang()] ?: $ev['description']['en'];
$book = event_booking_href($ev);
?>
<article class="event pattern">
  <div class="event__flyer">
    <img src="<?= e(event_image_url($ev['image'])) ?>" alt="<?= e($ev['title']) ?>" width="1080" height="1920" fetchpriority="high">
  </div>
  <div class="event__body">
<?php if ($ev['date']): ?>    <p class="eyebrow"><time datetime="<?= e($ev['date']) ?>"><?= e(format_date($ev['date'])) ?></time><?= $ev['time'] ? ' · ' . e($ev['time']) : '' ?></p>
<?php endif; ?>
    <h1><?= e($ev['title']) ?></h1>
    <?= paragraphs(preg_split('/\n\s*\n/', $desc) ?: []) ?>
    <p class="event__where"><?= address_link($v['name'] . ' – ' . $v['address']['street'] . ', ' . $v['address']['city'], 'event') ?></p>
    <div class="actions">
      <a class="btn" href="<?= e($book) ?>"<?= preg_match('#^https?://#', $book) ? ' target="_blank" rel="noopener"' : '' ?> data-track="book_event" data-loc="<?= e($ev['slug']) ?>"><?= e(t('event.book')) ?></a>
      <a class="btn btn--ghost" href="tel:<?= e($v['phone']) ?>" data-track="phone" data-loc="event"><?= e($v['phone_display']) ?></a>
    </div>
  </div>
<?php if ($ev['extra_image'] !== ''): ?>
  <div class="event__extra">
    <img src="<?= e(event_image_url($ev['extra_image'])) ?>" alt="<?= e(t('events.menu_alt') . ' – ' . $ev['title']) ?>" loading="lazy">
  </div>
<?php endif; ?>
</article>
