<?php
/** Informativa privacy e cookie: testo in app/lang/privacy.<lingua>.php, con i dati societari del locale. */
$v = venue();
$doc = (array) require dirname(__DIR__, 2) . '/lang/privacy.' . lang() . '.php';
$vars = ['{venue}' => $v['name'], '{company}' => $v['company'], '{vat}' => $v['vat'], '{email}' => $v['email'], '{phone}' => $v['phone_display'],
         '{address}' => $v['address']['street'] . ', ' . $v['address']['zip'] . ' ' . $v['address']['city'], '{site}' => parse_url(site_url(), PHP_URL_HOST)];
$fill = static fn (string $s) => strtr($s, $vars);
?>
<article class="prose legal">
  <h1><?= e($fill($doc['title'])) ?></h1>
  <p class="note"><?= e($fill($doc['updated'])) ?></p>
<?php foreach ($doc['sections'] as $sec): ?>
  <h2><?= e($fill($sec['h'])) ?></h2>
<?php foreach ((array) ($sec['p'] ?? []) as $p): ?>  <p><?= e($fill($p)) ?></p>
<?php endforeach; if (!empty($sec['ul'])): ?>  <ul>
<?php foreach ($sec['ul'] as $li): ?>    <li><?= e($fill($li)) ?></li>
<?php endforeach; ?>  </ul>
<?php endif; endforeach; ?>
  <p><button type="button" class="btn btn--ghost" data-consent-open><?= e(t('footer.cookies')) ?></button></p>
</article>
