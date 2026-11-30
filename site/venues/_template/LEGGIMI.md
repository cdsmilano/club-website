# Aggiungere un locale

1. Copia `venues/milano/` in `venues/<id>/` (un nome breve senza spazi): l'`id` è quello di `venues/brand.php`.
2. **`venue.php`** – scheda del locale:
   - nome, città, indirizzo, coordinate, telefono, email, social, società e P.IVA;
   - `theme`: i colori di fondo del locale (`bg`, `surface`, `surface2`). Oro (`accent`), caratteri e componenti restano quelli del marchio;
   - `features`: metti `false` alle sezioni che il locale non ha (es. `'restaurant' => false`): spariscono menu, pagine, riquadri e dati per Google;
   - `hero`, `tiles`, `blocks`: slide, riquadri e blocchi della home, nell'ordine voluto;
   - `gtm_id`: il contenitore Google Tag Manager del locale;
   - `booking`: indirizzo del widget ristorante (se c'è) e script Xceed.
3. **`content.en.php` / `content.it.php`** – testi e titoli SEO del locale.
4. **Media** – metti gli originali in una cartella e genera le versioni ottimizzate con
   `python3 tools/build_media.py <cartella originali> <id>` (aggiungi al file il blocco del nuovo locale, sul modello di Milano).
   Servono gli stessi nomi usati da Milano: `logo-gold`, `logo-white`, `pattern`, `hero-*`, `og.jpg`, favicon…
5. **`seed/events.json`** – eventi iniziali (facoltativo).
6. Sul dominio del locale: carica `public/`, crea `config.php` da `config.sample.php` con `'venue' => '<id>'`.

## Flyer fisso del riquadro eventi

Ogni locale può avere un proprio flyer fisso (per Milano "We are open every day"): è sempre l'ultima locandina del carosello,
così il riquadro non resta mai vuoto. Si imposta in `venue.php` con la voce `fixed_flyer` e due immagini verticali 9:16 in
`media/` (`<nome>-540.webp` e `<nome>-1080.webp`). Se il locale non lo ha, il sito mostra il flyer con il logo
(`media/flyer-default-540.webp` e `-1080.webp`), ma solo quando non c'è nessuna serata in programma.

## Orari e giorni di apertura (`hours` nella scheda)

```php
'hours' => ['opens' => '19:30', 'closes' => '05:00', 'days' => ['Friday', 'Saturday'], 'event_days' => true],
```

`days` sono i giorni sempre aperti. Con `event_days => true` ogni evento in calendario in un altro giorno viene dichiarato a
Google come apertura straordinaria di quella data, con gli stessi orari: basta inserire l'evento, i giorni non si toccano.
