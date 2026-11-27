<?php /** Mappa ingrandibile (Leaflet + OpenStreetMap, senza cookie): caricata solo quando entra nello schermo. */ $v = venue(); ?>
<section class="map" aria-label="<?= e(t('map.title')) ?>">
  <div class="map__canvas" id="map" data-lat="<?= e((string) $v['geo'][0]) ?>" data-lng="<?= e((string) $v['geo'][1]) ?>" data-label="<?= e($v['name'] . ' – ' . $v['address']['street']) ?>"></div>
  <a class="btn map__link" href="<?= e($v['maps_url']) ?>" target="_blank" rel="noopener" data-track="directions" data-loc="map"><?= e(t('btn.directions')) ?></a>
</section>
