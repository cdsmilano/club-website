<?php
/** Pagina dell'evento speciale: immagine larga, locandina, descrizione, programma, menu, prenotazione diretta. */
$sp = $page['special']; $st = $sp['text']; $v = venue(); $book = base_path() . $sp['book'];
// misure delle immagini: [larghezze dei file, larghezza, altezza]; di default locandina quadrata e menu 4:5
[$fw, $fx, $fy] = $sp['flyer_size'] ?? [[600, 1200], 1200, 1200];
[$mw, $mx, $my] = $sp['menu_size'] ?? [[540, 1080], 1080, 1350];
?>
<article class="sp">
  <header class="sp__hero">
    <?= img($sp['image'], [960, 1600, 2560], '100vw', '', 2560, 843, ['loading' => 'eager', 'fetchpriority' => 'high']) ?>
  </header>
  <div class="sp__main pattern">
    <div class="sp__flyer">
      <?= img($sp['flyer'], $fw, '(min-width: 861px) 440px, 92vw', $st['flyer_alt'], $fx, $fy, ['loading' => 'eager']) ?>
    </div>
    <div class="sp__body">
      <p class="eyebrow"><time datetime="<?= e($sp['date']) ?>"><?= e($st['kicker']) ?></time></p>
      <h1><?= e($st['name']) ?></h1>
      <?= paragraphs($st['intro']) ?>
      <h2 class="sp__sub"><?= e($st['program_title']) ?></h2>
      <ol class="sp__program">
<?php foreach ($st['program'] as [$time, $what]): ?>        <li><time><?= e($time) ?></time><span><?= e($what) ?></span></li>
<?php endforeach; ?>
      </ol>
<?php if (!empty($st['note'])): ?>      <p class="sp__note"><?= e($st['note']) ?></p>
<?php endif; ?>
      <div class="actions">
        <a class="btn" href="<?= e($book) ?>" data-track="book_special" data-loc="page"><?= e($st['book']) ?></a>
        <a class="btn btn--ghost" href="tel:<?= e($v['phone']) ?>" data-track="phone" data-loc="special"><?= e($v['phone_display']) ?></a>
      </div>
      <p class="event__where"><?= address_link($v['name'] . ' – ' . $v['address']['street'] . ', ' . $v['address']['city'], 'special') ?></p>
    </div>
  </div>
  <section class="sp__menu">
    <div class="sp__menu-text">
      <p class="eyebrow"><?= e($st['menu_from']) ?></p>
      <h2><?= e($st['menu_title']) ?></h2>
<?php foreach ($st['menu'] as [$course, $dishes]): ?>
      <h3><?= e($course) ?></h3>
      <ul>
<?php foreach ($dishes as $d): ?>        <li<?= in_array($d, ['or', 'oppure'], true) ? ' class="or"' : '' ?>><?= e($d) ?></li>
<?php endforeach; ?>
      </ul>
<?php endforeach; ?>
      <div class="actions">
        <a class="btn" href="<?= e($book) ?>" data-track="book_special" data-loc="menu"><?= e($st['book']) ?></a>
      </div>
      <p class="sp__info"><?= e($st['info']) ?>: <a href="tel:<?= e($v['phone']) ?>"><?= e($v['phone_display']) ?></a> · <a href="mailto:<?= e($v['email']) ?>"><?= e($v['email']) ?></a></p>
    </div>
    <div class="sp__menu-img">
      <?= img($sp['menu_image'], $mw, '(min-width: 861px) 480px, 92vw', $st['menu_alt'], $mx, $my) ?>
    </div>
  </section>
</article>
