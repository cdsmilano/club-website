<?php
/**
 * Sezione contatti: indirizzo, telefono e modulo. $topic: general | corporate | restaurant | aperitif | booking. $title e $intro facoltativi.
 */
require_once dirname(__DIR__, 2) . '/contact.php';
$v = venue(); $topic ??= 'general'; $title ??= t('contact.title'); $intro ??= t('contact.intro'); $info ??= true;   // $info = false: solo il modulo, senza indirizzo e telefono
$itiBase = 'assets/vendor/intl-tel-input/';
$privacy = str_replace('{link}', '<a href="' . e(url('privacy')) . '" target="_blank" rel="noopener">' . e(t('contact.privacy_link')) . '</a>', e(t('contact.privacy')));
?>
<section class="contact pattern" id="contact" aria-labelledby="contact-title">
  <div class="contact__in">
<?php if ($info): ?>
    <div class="contact__info">
      <h2 class="eyebrow"><?= e(t('contact.address')) ?></h2>
      <p><?= address_link(address_line(), 'contact') ?></p>
      <p><a href="tel:<?= e($v['phone']) ?>" data-track="phone" data-loc="contact"><?= e($v['phone_display']) ?></a></p>
<?php if (!empty($v['whatsapp'])): ?>      <p>WhatsApp <a href="https://wa.me/<?= e(ltrim($v['whatsapp'], '+')) ?>" target="_blank" rel="noopener" data-track="whatsapp" data-loc="contact"><?= e(($v['whatsapp'] === ($v['phone'] ?? '') && !empty($v['phone_display'])) ? $v['phone_display'] : preg_replace('/^(\+39)(\d{3})(\d{3})(\d+)$/', '$1 $2 $3 $4', $v['whatsapp'])) ?></a></p>
<?php endif; ?>
    </div>
<?php endif; ?>
    <h2 class="section-title" id="contact-title"><?= e($title) ?></h2>
    <p class="contact__intro"><?= e($intro) ?></p>
    <form class="form" id="contact-form" action="<?= e(base_path()) ?>/contact" method="post" novalidate data-topic="<?= e($topic) ?>"
      data-iti-css="<?= e(asset($itiBase . 'css/intlTelInput.min.css')) ?>" data-iti-js="<?= e(asset($itiBase . 'js/intlTelInput.min.js')) ?>" data-iti-utils="<?= e(asset($itiBase . 'js/utils.js')) ?>"
      data-prefix="<?= e(t('contact.prefix')) ?>" data-phone-ph="<?= e(t('contact.phone_ph')) ?>" data-err-phone="<?= e(t('contact.err_phone')) ?>" data-sending="<?= e(t('contact.sending')) ?>" data-error="<?= e(t('contact.err_generic')) ?>">
      <div class="form__row">
        <div class="field"><label for="cf-name"><?= e(t('contact.name')) ?></label><input id="cf-name" name="name" type="text" autocomplete="name" required maxlength="120"></div>
        <div class="field"><label for="cf-email"><?= e(t('contact.email')) ?></label><input id="cf-email" name="email" type="email" autocomplete="email" required maxlength="160"></div>
      </div>
      <div class="field field--phone"><label for="cf-phone"><?= e(t('contact.phone')) ?></label><input id="cf-phone" name="phone" type="tel" autocomplete="tel-national" inputmode="tel" required maxlength="24"></div>
      <div class="field"><label for="cf-message"><?= e(t('contact.message')) ?></label><textarea id="cf-message" name="message" rows="6" required maxlength="5000"></textarea></div>
      <div class="field field--hp" aria-hidden="true"><label for="cf-website">Website</label><input id="cf-website" name="website" type="text" tabindex="-1" autocomplete="off"></div>
      <input type="hidden" name="token" value="<?= e(contact_token()) ?>">
      <p class="form__note"><?= e(t('contact.required')) ?></p>
      <label class="check"><input type="checkbox" name="privacy" required> <span><?= $privacy ?></span></label>
      <label class="check"><input type="checkbox" name="marketing"> <span><?= e(t('contact.marketing')) ?> <em><?= e(t('contact.optional')) ?></em></span></label>
      <p class="form__msg" id="contact-msg" role="status" aria-live="polite"></p>
      <button class="btn" type="submit"><?= e(t('contact.send')) ?></button>
    </form>
  </div>
</section>
