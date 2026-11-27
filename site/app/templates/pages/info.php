<?php
/**
 * Pagina informativa generica (tavoli, feste private, come arrivare…).
 * Testi in venues/<id>/content.<lingua>.php → pages.<percorso>:
 *   title, hero (immagine), hero_alt, cta [testo, percorso|#ancora], lead [paragrafi],
 *   sections [[titolo, [paragrafi], [elenco]?], …], faq [[domanda, risposta], …], contact_title, contact_topic
 */
$in = $page['info']; $v = venue();
$fill = static fn (string $s): string => strtr($s, ['{phone}' => $v['phone_display'], '{venue}' => $v['name'], '{address}' => $v['address']['street'] . ', ' . $v['address']['zip'] . ' ' . $v['address']['city']]);
$cta = $in['cta'] ?? null;
$href = static fn (string $to): string => $to[0] === '#' ? $to : url($to);
?>
<section class="page-hero">
  <?= img($in['hero'], [768, 1280, 1920], '100vw', (string) ($in['hero_alt'] ?? ''), 1920, 1080, ['loading' => 'eager', 'fetchpriority' => 'high']) ?>
  <div class="page-hero__content">
    <h1><?= e($in['title']) ?></h1>
<?php if ($cta): ?>
    <div class="actions"><a class="btn" href="<?= e($href($cta[1])) ?>" data-track="<?= e($cta[2] ?? 'cta') ?>" data-loc="<?= e($page['route']) ?>"><?= e($cta[0]) ?></a></div>
<?php endif; ?>
  </div>
</section>
<section class="prose pattern">
  <?= link_address(paragraphs(array_map($fill, (array) $in['lead']), 'lead'), $page['route']) ?>
</section>
<section class="info">
<?php foreach ((array) ($in['sections'] ?? []) as $sec): ?>
  <div class="info__sec">
    <h2><?= e($sec[0]) ?></h2>
    <div>
      <?= link_address(paragraphs(array_map($fill, (array) ($sec[1] ?? []))), $page['route']) ?>
<?php if (!empty($sec[2])): ?>
      <ul class="ticks">
<?php foreach ($sec[2] as $li): ?>        <li><?= link_address(e($fill($li)), $page['route']) ?></li>
<?php endforeach; ?>
      </ul>
<?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
<?php if ($cta): ?>
  <div class="actions info__cta"><a class="btn" href="<?= e($href($cta[1])) ?>" data-track="<?= e($cta[2] ?? 'cta') ?>" data-loc="<?= e($page['route']) ?>_bottom"><?= e($cta[0]) ?></a></div>
<?php endif; ?>
</section>
<?php if (!empty($in['faq'])): ?>
<section class="faq pattern" aria-labelledby="faq-title">
  <h2 class="section-title" id="faq-title"><?= e(t('info.faq')) ?></h2>
  <div class="faq__list">
<?php foreach ($in['faq'] as [$q, $a]): ?>
    <details><summary><?= e($fill($q)) ?></summary><p><?= link_address(e($fill($a)), $page['route']) ?></p></details>
<?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<?php part('contact', ['topic' => $in['contact_topic'] ?? 'general'] + (isset($in['contact_title']) ? ['title' => $in['contact_title']] : [])); part('map'); ?>
