<?php /** Piè di pagina: recapiti, prenotazioni, social, mailing list, locali del marchio, dati societari. */
require_once dirname(__DIR__, 2) . '/contact.php';
$v = venue();
$nlConsent = str_replace('{link}', '<a href="' . e(url('privacy')) . '" target="_blank" rel="noopener">' . e(t('contact.privacy_link')) . '</a>', e(t('newsletter.consent')));
?>
<footer class="site-footer">
  <div class="site-footer__in">
    <div class="site-footer__info">
      <h2><?= e(t('footer.info')) ?></h2>
      <address>
        <p><?= address_link(address_line(), 'footer') ?></p>
        <p><?= e(t('footer.email')) ?>: <a href="mailto:<?= e($v['email']) ?>" data-track="email" data-loc="footer"><?= e($v['email']) ?></a></p>
        <p><?= e(t('footer.phone')) ?> <a href="tel:<?= e($v['phone']) ?>" data-track="phone" data-loc="footer"><?= e($v['phone_display']) ?></a></p>
<?php if (!empty($v['whatsapp'])): ?>        <p>WhatsApp <a href="https://wa.me/<?= e(ltrim($v['whatsapp'], '+')) ?>" target="_blank" rel="noopener" data-track="whatsapp" data-loc="footer"><?= e(($v['whatsapp'] === ($v['phone'] ?? '') && !empty($v['phone_display'])) ? $v['phone_display'] : preg_replace('/^(\+39)(\d{3})(\d{3})(\d+)$/', '$1 $2 $3 $4', $v['whatsapp'])) ?></a></p>
<?php endif; ?>
      </address>
      <ul class="site-footer__book">
<?php if (feature('restaurant')): ?>        <li><a class="arrow-link" href="<?= e(url('booking-restaurant')) ?>" data-track="book_restaurant" data-loc="footer"><?= e(t('nav.book_restaurant')) ?> <?= icon('arrow') ?></a></li>
<?php endif; if (feature('club')): ?>        <li><a class="arrow-link" href="<?= e(url('booking-club')) ?>" data-track="book_club" data-loc="footer"><?= e(t('nav.book_club')) ?> <?= icon('arrow') ?></a></li>
<?php endif; ?>
      </ul>
      <ul class="social" aria-label="<?= e(t('footer.social')) ?>">
<?php foreach ((array) ($v['social'] ?? []) as $net => $href): ?>        <li><a href="<?= e($href) ?>" target="_blank" rel="noopener" aria-label="<?= e(ucfirst($net === 'x' ? 'X (Twitter)' : $net)) ?>" data-track="social" data-loc="<?= e($net) ?>"><?= icon($net) ?></a></li>
<?php endforeach; ?>
      </ul>
    </div>
    <div class="site-footer__news">
      <h2><?= e(t('newsletter.title')) ?></h2>
      <p><?= e(t('newsletter.text')) ?></p>
      <form class="news" id="newsletter-form" action="<?= e(base_path()) ?>/newsletter" method="post" novalidate data-sending="<?= e(t('contact.sending')) ?>" data-error="<?= e(t('contact.err_generic')) ?>" data-err-email="<?= e(t('contact.err_email')) ?>">
        <div class="news__row">
          <label class="sr-only" for="nl-email"><?= e(t('newsletter.email')) ?></label>
          <input id="nl-email" name="email" type="email" autocomplete="email" required maxlength="160" placeholder="<?= e(t('newsletter.email')) ?>">
          <button class="btn" type="submit"><?= e(t('newsletter.send')) ?></button>
        </div>
        <div class="field--hp" aria-hidden="true"><label for="nl-website">Website</label><input id="nl-website" name="website" type="text" tabindex="-1" autocomplete="off"></div>
        <input type="hidden" name="token" value="<?= e(contact_token()) ?>">
        <p class="news__consent"><?= $nlConsent ?></p>
        <p class="form__msg" id="newsletter-msg" role="status" aria-live="polite"></p>
      </form>
    </div>
    <div class="site-footer__brand">
      <img src="<?= e(media('logo-white.webp')) ?>" alt="<?= e($v['name']) ?>" width="640" height="193" loading="lazy">
      <ul>
<?php foreach (brand()['venues'] as $b): ?>        <li><a href="<?= e($b['id'] === $v['id'] ? url('home') : $b['url']) ?>"<?= $b['id'] === $v['id'] ? '' : ' rel="noopener"' ?>><?= e($b['label']) ?></a></li>
<?php endforeach; ?>
<?php foreach (['tables', 'private-parties', 'directions'] as $r): if (route_enabled($r)): ?>        <li><a href="<?= e(url($r)) ?>"><?= e(t("meta.$r.name")) ?></a></li>
<?php endif; endforeach; ?>
        <li><a href="<?= e(url('privacy')) ?>"><?= e(t('footer.privacy')) ?></a></li>
        <li><button type="button" class="linklike" data-consent-open><?= e(t('footer.cookies')) ?></button></li>
      </ul>
    </div>
  </div>
  <p class="site-footer__legal"><?= e($v['name']) ?> – <?= e($v['company']) ?> P.IVA <?= e($v['vat']) ?></p>
</footer>
