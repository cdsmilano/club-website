<?php
/**
 * Marchio: nome, elenco dei locali (menu "<Marchio> World", piè di pagina) e caratteri.
 * Questo file va nel repository del marchio come public/venues/brand.php.
 * I file dei caratteri (.woff2) stanno in public/brand/fonts/, le regole di stile del marchio in public/brand/brand.css.
 */
return [
    'name' => 'Marchio',
    'venues' => [
        ['id' => 'citta', 'label' => 'Città', 'url' => 'https://tuodominio.it'],
    ],
    // un elemento per carattere: 'latin' è il file principale, 'latin_ext' quello con le lettere accentate meno comuni (facoltativo)
    'fonts' => [
        // ['family' => 'Montserrat', 'weight' => '100 900', 'latin' => 'montserrat-latin-wght-normal.woff2', 'latin_ext' => 'montserrat-latin-ext-wght-normal.woff2'],
    ],
];
