<?php
/** Home: slider, tre riquadri formato story, blocchi a tutta larghezza, contatti, mappa. */
$v = venue();
$slides = array_values(array_filter($v['hero'], static fn ($s) => feature($s['feature'] ?? $s['key']) && route_enabled($s['route'])));
$events = events_upcoming();
?>
<section class="hero" aria-roledescription="carousel" aria-label="<?= e(t('hero.label')) ?>" data-autoplay="6500">
<?php foreach ($slides as $i => $s): ?>
  <div class="hero__slide<?= $i === 0 ? ' is-active' : '' ?>" role="group" aria-roledescription="slide" aria-label="<?= ($i + 1) . ' / ' . count($slides) ?>"<?= $i === 0 ? '' : ' aria-hidden="true"' ?>>
    <?= img($s['image'], [768, 1280, 1920], '100vw', '', 1920, 1080, ($i === 0 ? ['loading' => 'eager', 'fetchpriority' => 'high', 'decoding' => 'sync'] : ['defer' => true]) + (isset($s['focus']) ? ['style' => 'object-position:' . $s['focus']] : [])) ?>
    <div class="hero__content">
      <p class="hero__title"><?= e(t('hero.' . $s['key'])) ?></p>
      <a class="btn" href="<?= e(url($s['route'])) ?>" data-track="hero_<?= e($s['key']) ?>" data-loc="hero"<?= $i === 0 ? '' : ' tabindex="-1"' ?>><?= e(t('hero.cta')) ?></a>
    </div>
  </div>
<?php endforeach; if (count($slides) > 1): ?>
  <button class="hero__nav hero__nav--prev" type="button" aria-label="<?= e(t('hero.prev')) ?>"><?= icon('prev') ?></button>
  <button class="hero__nav hero__nav--next" type="button" aria-label="<?= e(t('hero.next')) ?>"><?= icon('next') ?></button>
  <div class="hero__dots">
<?php foreach ($slides as $i => $s): ?>    <button type="button" aria-label="<?= e(t('hero.goto', ['n' => $i + 1])) ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>></button>
<?php endforeach; ?>
  </div>
<?php endif; ?>
</section>

<?php if ($sp = special()): $st = $sp['text']; ?>
<section class="special" aria-label="<?= e($st['name']) ?>">
  <a class="special__art" href="<?= e(special_url()) ?>" data-track="special_event" data-loc="banner" aria-label="<?= e($st['name']) ?>">
<?php if (!empty($sp['image_mobile'])): /* su telefono la fascia è più alta e stretta: immagine dedicata, senza i testi laterali */ ?>
    <picture>
      <source media="(max-width: 860px)" sizes="100vw" srcset="<?= e(media($sp['image_mobile'] . '-720.webp')) ?> 720w, <?= e(media($sp['image_mobile'] . '-1080.webp')) ?> 1080w">
      <?= img($sp['image'], [960, 1600, 2560], '100vw', $st['name'], 2560, 843) ?>
    </picture>
<?php else: ?>
    <?= img($sp['image'], [960, 1600, 2560], '100vw', $st['name'], 2560, 843) ?>
<?php endif; ?>
  </a>
  <div class="special__bar">
    <div class="special__text">
      <p class="eyebrow"><?= e($st['kicker']) ?></p>
      <h2><?= e($st['name']) ?></h2>
      <p><?= e($st['tagline']) ?></p>
    </div>
    <div class="actions">
      <a class="btn" href="<?= e(base_path() . $sp['book']) ?>" data-track="book_special" data-loc="banner"><?= e($st['book']) ?></a>
      <a class="btn btn--ghost" href="<?= e(special_url()) ?>" data-track="special_event" data-loc="banner_more"><?= e($st['more']) ?></a>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="trio" aria-label="<?= e($v['name']) ?>">
<?php foreach ($v['tiles'] as $tile): ?>
<?php if ($tile === 'events'): ?>
  <div class="tile tile--events" aria-roledescription="carousel" aria-label="<?= e(t('events.label')) ?>">
<?php
  // flyer fisso: quello del locale è sempre l'ultima locandina; quello con il logo compare solo se non ci sono serate
  $fixed = fixed_flyer();
  $showFixed = $fixed && ($fixed['always'] || !$events);
  $slides = count($events) + ($showFixed ? 1 : 0);
?>
<?php if ($slides): ?>
    <div class="tile__track" tabindex="0">
<?php foreach ($events as $i => $ev): $ext = preg_match('#^https?://#', event_href($ev)); ?>
      <a class="tile__flyer" href="<?= e(event_href($ev)) ?>"<?= $ext ? ' target="_blank" rel="noopener"' : '' ?> data-track="event_flyer" data-loc="<?= e($ev['slug']) ?>">
        <img src="<?= e(event_image_url($ev['image'])) ?>" alt="<?= e($ev['title'] . ($ev['date'] ? ' – ' . format_date($ev['date']) : '')) ?>" width="1080" height="1920" loading="<?= $i === 0 ? 'eager' : 'lazy' ?>" decoding="async">
      </a>
<?php endforeach; if ($showFixed): ?>
      <a class="tile__flyer" href="<?= e(url(route_enabled($fixed['route']) ? $fixed['route'] : 'home')) ?>" data-track="event_flyer" data-loc="fixed">
        <?= img($fixed['image'], [540, 1080], '(min-width: 861px) 33vw, 100vw', $fixed['alt'], 1080, 1920, ['loading' => $events ? 'lazy' : 'eager']) ?>
      </a>
<?php endif; ?>
    </div>
<?php if ($slides > 1): ?>
    <button class="tile__nav tile__nav--prev" type="button" aria-label="<?= e(t('events.prev')) ?>"><?= icon('prev') ?></button>
    <button class="tile__nav tile__nav--next" type="button" aria-label="<?= e(t('events.next')) ?>"><?= icon('next') ?></button>
<?php endif; else: ?>
    <p class="tile__empty"><?= e(t('events.empty')) ?></p>
<?php endif; if (feature('club')): ?>
    <a class="btn tile__cta" href="<?= e(url('booking-club')) ?>" data-track="book_club" data-loc="events"><?= e(t('btn.booking_events')) ?></a>
<?php endif; ?>
  </div>
<?php elseif ($tile === 'about'): ?>
  <div class="tile tile--about pattern">
    <h1><img src="<?= e(media('logo-gold.webp')) ?>" alt="<?= e(t('about.alt')) ?>" width="640" height="192"></h1>
    <div class="tile__text"><?= paragraphs(t('about.text')) ?></div>
  </div>
<?php elseif ($tile === 'restaurant' && feature('restaurant')): ?>
  <div class="tile tile--photo">
    <?= img('story-restaurant', [480, 900], '(min-width: 861px) 33vw, 100vw', (string) t('tiles.restaurant.alt'), 900, 1600) ?>
    <h2 class="tile__title"><?= e(t('tiles.restaurant.title')) ?></h2>
    <div class="tile__actions">
<?php if (!empty($v['menu_pdf'])): ?>      <a class="btn btn--soft" href="<?= e(media($v['menu_pdf'])) ?>" target="_blank" rel="noopener" data-track="menu" data-loc="tile"><?= e(t('btn.menu')) ?></a>
<?php endif; ?>
      <a class="btn" href="<?= e(url('booking-restaurant')) ?>" data-track="book_restaurant" data-loc="tile"><?= e(t('btn.booking')) ?></a>
    </div>
  </div>
<?php elseif (is_array($tile) && ($tile['type'] ?? '') === 'photo'): /* riquadro con foto verticale: ['type' => 'photo', 'image' => nome, 'route' => pagina del pulsante, 'cta' => chiave btn.*] */ ?>
  <div class="tile tile--photo">
    <?= img($tile['image'], [480, 900], '(min-width: 861px) 33vw, 100vw', (string) t('tiles.photo.alt'), 900, 1600) ?>
<?php if (t('tiles.photo.title')): ?>    <h2 class="tile__title"><?= e(t('tiles.photo.title')) ?></h2>
<?php endif; if (!empty($tile['route']) && route_enabled($tile['route'])): ?>
    <div class="tile__actions">
      <a class="btn" href="<?= e(url($tile['route'])) ?>" data-track="<?= e($tile['track'] ?? 'tile_photo') ?>" data-loc="tile"><?= e(t('btn.' . ($tile['cta'] ?? 'booking'))) ?></a>
    </div>
<?php endif; ?>
  </div>
<?php elseif (is_array($tile) && ($tile['type'] ?? '') === 'video'): /* riquadro con video verticale: ['type' => 'video', 'video' => nome file, 'route' => pagina del pulsante, 'cta' => chiave btn.*] */ ?>
  <div class="tile tile--video">
    <video class="lazy-video" muted loop playsinline preload="none" poster="<?= e(media($tile['video'] . '-poster.webp')) ?>" data-src="<?= e(media($tile['video'] . '.mp4')) ?>" aria-label="<?= e(t('tiles.video.alt')) ?>"></video>
<?php if (t('tiles.video.title')): ?>    <h2 class="tile__title"><?= e(t('tiles.video.title')) ?></h2>
<?php endif; if (!empty($tile['route']) && route_enabled($tile['route'])): ?>
    <div class="tile__actions">
      <a class="btn" href="<?= e(url($tile['route'])) ?>" data-track="<?= e($tile['track'] ?? 'tile_video') ?>" data-loc="tile"><?= e(t('btn.' . ($tile['cta'] ?? 'booking'))) ?></a>
    </div>
<?php endif; ?>
  </div>
<?php endif; endforeach; ?>
</section>

<?php foreach ($v['blocks'] as $b) if (feature($b['key'])) part('block', ['b' => $b]); ?>

<?php part('contact', ['topic' => 'general']); part('map'); ?>
