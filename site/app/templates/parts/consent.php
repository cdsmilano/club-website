<?php /** Banner del consenso ai cookie (Consent Mode di Google): mostrato dal JS solo se manca una scelta. */ ?>
<div class="consent" id="consent" role="dialog" aria-modal="false" aria-labelledby="consent-title" hidden>
  <div class="consent__in">
    <div class="consent__text">
      <h2 id="consent-title"><?= e(t('consent.title')) ?></h2>
      <p><?= e(t('consent.text')) ?> <a href="<?= e(url('privacy')) ?>"><?= e(t('consent.more')) ?></a></p>
      <div class="consent__prefs" id="consent-prefs" hidden>
        <label><input type="checkbox" checked disabled> <span><b><?= e(t('consent.necessary')) ?></b> <?= e(t('consent.necessary_text')) ?></span></label>
        <label><input type="checkbox" id="consent-analytics"> <span><b><?= e(t('consent.analytics')) ?></b> <?= e(t('consent.analytics_text')) ?></span></label>
        <label><input type="checkbox" id="consent-marketing"> <span><b><?= e(t('consent.marketing')) ?></b> <?= e(t('consent.marketing_text')) ?></span></label>
      </div>
    </div>
    <div class="consent__actions">
      <button type="button" class="btn btn--ghost" data-consent="prefs"><?= e(t('consent.prefs')) ?></button>
      <button type="button" class="btn btn--ghost" data-consent="save" hidden><?= e(t('consent.save')) ?></button>
      <button type="button" class="btn btn--ghost" data-consent="reject"><?= e(t('consent.reject')) ?></button>
      <button type="button" class="btn" data-consent="accept"><?= e(t('consent.accept')) ?></button>
    </div>
  </div>
</div>
