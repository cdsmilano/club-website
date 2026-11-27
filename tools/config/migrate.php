<?php
/**
 * Unisce il config.php del sito e quello del sistema di prenotazione in un unico config.php a sezioni.
 * Uso: php migrate.php <config-sito.php> <config-prenotazioni.php|-> <uscita.php> <dominio> [aggiunte.php]
 * Non stampa mai i valori: solo i nomi delle voci e l'esito dei controlli.
 */
[$_, $siteFile, $bookFile, $outFile, $domain] = $argv + [null, null, null, null, 'sito'];

$load = static function (?string $f): ?array {
    if (!$f || $f === '-' || !is_file($f) || filesize($f) < 10) return null;
    $a = require $f;
    return is_array($a) ? $a : null;
};
$site = $load($siteFile) ?? [];
$book = $load($bookFile);

$SMTP = ['smtp_host' => '', 'smtp_port' => 587, 'smtp_secure' => 'tls', 'smtp_user' => '', 'smtp_pass' => ''];

// già nel formato unico: si riparte dalle sue sezioni (lo strumento si può rieseguire senza danni)
if (isset($site['sito']) && is_array($site['sito'])) {
    $flatSite = [];
    foreach (['sito', 'posta', 'contatti', 'mailchimp', 'google', 'altro'] as $s) if (isset($site[$s]) && is_array($site[$s])) $flatSite = array_merge($flatSite, $site[$s]);
    if ($book === null && isset($site['prenotazioni'])) {
        $book = array_intersect_key((array) ($site['posta'] ?? []), $SMTP);
        foreach (['prenotazioni', 'stripe', 'regole', 'email_prenotazioni', 'pagamenti', 'notifiche', 'altro_prenotazioni'] as $s) if (isset($site[$s]) && is_array($site[$s])) $book = array_merge($book, $site[$s]);
    }
    $site = $flatSite;
}

// prenotazioni nuove senza un proprio server di posta: usano quello del sito (sezione "posta")
if ($book !== null && !array_intersect_key($book, $SMTP)) $book += array_intersect_key($site, $SMTP);

// voci non riservate da aggiungere alle prenotazioni se mancano (tools/config/add-<locale>.php), mai sovrascritte
$addFile = $argv[5] ?? null; $added = [];
if ($book !== null && $addFile && is_file($addFile)) {
    foreach ((array) require $addFile as $k => $v) {
        if ($k === '+payments_notify') {
            // aggiunge destinatari agli avvisi dei link di pagamento senza togliere quelli attuali
            // (se payments_notify è vuoto oggi valgono quelli di mail_notify: si parte da lì)
            $split = static fn ($x) => array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $x))));
            $cur = $split(($book['payments_notify'] ?? '') ?: ($book['mail_notify'] ?? ''));
            $low = array_map('strtolower', $cur); $new = [];
            foreach ((array) $v as $a) if (!in_array(strtolower($a), $low, true)) { $cur[] = $a; $new[] = $a; }
            if ($new) { $book['payments_notify'] = implode(', ', $cur); $added[] = 'payments_notify (+' . implode(', ', $new) . '; destinatari totali: ' . count($cur) . ')'; }
            continue;
        }
        if (!array_key_exists($k, $book)) { $book[$k] = $v; $added[] = $k; }
    }
}

// ---------------------------------------------------------------- schema: sezione => [titolo, [voce => [predefinito, commento]]]
$S = [
    'sito' => ['SITO', [
        'venue' => [null, "quale locale serve questo dominio: milano (altri locali Pineta in arrivo) (vuoto = ricavato dal dominio)"],
        'noindex' => [false, "true = sito nascosto ai motori di ricerca (anteprime); false = sito pubblico"],
        'api_token' => ['', "token dell'API eventi usata da Codex e della pagina /api/google (almeno 24 caratteri casuali)"],
        'data_dir' => [null, "cartella scrivibile per eventi e messaggi (vuoto = ./data, protetta)"],
    ]],
    'posta' => ['POSTA – server di invio, usato dal sito e dalle prenotazioni', [
        'smtp_host' => ['smtp.gmail.com', "con Google Workspace: smtp.gmail.com"],
        'smtp_port' => [587, null],
        'smtp_secure' => ['tls', null],
        'smtp_user' => ['', "casella che invia"],
        'smtp_pass' => ['', "\"password per le app\" di Google per quella casella (non la password normale)"],
    ]],
    'contatti' => ['CONTATTI – modulo contatti e mailing list del sito', [
        'contact_to' => [null, "chi riceve le richieste del modulo contatti (vuoto = email del locale)"],
        'mail_from' => [null, "mittente delle email del sito (vuoto = smtp_user)"],
        'mail_from_name' => [null, "nome del mittente (vuoto = nome del locale)"],
    ]],
    'mailchimp' => ['MAILCHIMP – iscritti alla mailing list', [
        'mailchimp_api_key' => ['', "Mailchimp → Account → Extras → API keys (finisce con -usXX)"],
        'mailchimp_list_id' => ['', "Audience → Settings → Audience name and defaults → Audience ID"],
        'mailchimp_double_optin' => [false, "true = Mailchimp chiede prima conferma via email"],
    ]],
    'google' => ['GOOGLE – scheda del locale (Business Profile): gli eventi del sito diventano post sulla scheda', [
        'google_client_id' => ['', "client OAuth \"Applicazione web\" di Google Cloud; URI di reindirizzamento: https://$domain/api/google/callback"],
        'google_client_secret' => ['', null],
        'google_lang' => ['en', "lingua dei post: en | it"],
        'google_location' => ['', "facoltativo: accounts/123/locations/456 se la scheda non viene trovata da sola"],
    ]],
    'altro' => ['ALTRO – voci presenti nel vecchio config del sito ma non usate dal sito (conservate, si possono togliere)', []],

    'prenotazioni' => ['PRENOTAZIONI – pannello, dati del locale e aspetto (/booking/restaurant e /booking/payments)', [
        'admin_token' => ['', "codice di accesso al pannello e all'MCP di Codex (almeno 16 caratteri)"],
        'online_booking' => [true, "prenotazioni online del ristorante: true = attive; false = sospese, sito e widget mostrano solo il telefono (pannello, prenotazioni esistenti e link di pagamento restano attivi)"],
        'restaurant_enabled' => [true, "false = locale senza ristorante: restano solo i link di pagamento"],
        'venue_name' => ['', "nome del locale in pagine ed email"],
        'venue_address' => ['', null],
        'venue_phone' => ['', null],
        'venue_email' => ['', null],
        'venue_website' => ['', null],
        'privacy_url' => ['', "pagina dell'informativa privacy (link nel modulo)"],
        'frame_ancestors' => ["'self'", "pagine autorizzate a mostrare il widget"],
        'theme' => ['dark', "aspetto di pagine ed email: dark (nero e oro) | light (bianco)"],
        'logo' => ['logo.png', "logo in pagine ed email (file in /booking/restaurant/)"],
        'logo_panel' => ['', "logo del pannello, che ha fondo scuro (vuoto = logo)"],
        'share_image' => ['share.png', "anteprima dei link di pagamento (file in /booking/payments/)"],
        'public_url' => ['', "di solito vuoto: rilevato in automatico"],
        'data_dir' => ['', "dove salvare il database (vuoto = cartella predefinita)"],
    ]],
    'stripe' => ['STRIPE – incassi', [
        'stripe_secret_key' => ['', "dashboard.stripe.com → Sviluppatori → Chiavi API"],
        'stripe_publishable_key' => ['', null],
        'stripe_webhook_secret' => ['', "webhook: https://$domain/booking/restaurant/webhook.php"],
        'checkout_mode' => ['embedded', "embedded = pagamento dentro il widget | hosted = pagina Stripe"],
        'connect_secret_key' => ['', "Stripe Connect (piattaforma CDS): chiavi della piattaforma"],
        'connect_publishable_key' => ['', null],
        'connect_client_id' => ['', null],
        'connect_account' => ['', "acct_… del locale, mostrato dopo \"Collega Stripe\" nel pannello"],
        'connect_webhook_secret' => ['', null],
        'transaction_fee_eur' => [1, "quota fissa a prenotazione (va a CDS)"],
        'transaction_fee_percent' => [0, "percentuale sull'anticipo (si somma alla quota fissa)"],
        'transaction_fee_label' => ['Transaction fee', null],
    ]],
    'regole' => ['REGOLE DI PRENOTAZIONE DEL RISTORANTE', [
        'deposit_eur_by_weekday' => [null, "anticipo a persona per giorno della settimana (euro)"],
        'deposit_eur_by_date' => [[], "giornate speciali: anticipo a persona per data, es. ['2027-08-14' => 200] (il pannello, giorno per giorno, prevale)"],
        'default_open' => [false, "un giorno mai toccato dal pannello è aperto?"],
        'default_capacity' => [40, "posti per sera"],
        'max_guests_per_booking' => [20, null],
        'booking_days_ahead' => [90, "quanti giorni in avanti si può prenotare"],
        'season_from' => ['', "locale stagionale: primo giorno prenotabile (AAAA-MM-GG); vuoto = sempre aperto"],
        'season_to' => ['', "locale stagionale: ultimo giorno prenotabile"],
        'same_day_cutoff' => ['18:00', "dopo quest'ora non si prenota per la sera stessa"],
        'cancel_hours' => [6, "cancellazione con rimborso fino a N ore prima"],
        'modify_minutes' => [10, "modifiche fino a N minuti prima"],
        'arrival_first' => ['20:00', "primo orario di arrivo proposto"],
        'arrival_last' => ['22:30', "ultimo orario di arrivo proposto"],
        'arrival_step' => [15, "intervallo in minuti"],
        'arrival_extra' => [null, "orari aggiuntivi dopo l'ultimo"],
        'calendar_duration_min' => [120, "durata dell'evento di calendario nelle email"],
        'phone_countries' => [null, "paesi in cima alla lista dei prefissi"],
        'segment_regular_visits' => [2, "clienti abituali: almeno N prenotazioni"],
        'segment_lapsed_days' => [90, "da riconquistare: nessuna prenotazione da N giorni"],
        'segment_group_size' => [6, "gruppi: almeno N ospiti"],
    ]],
    'email_prenotazioni' => ['EMAIL DELLE PRENOTAZIONI – mittente e destinatari degli avvisi (il server di invio è nella sezione "posta")', [
        'mail_enabled' => [true, null],
        'mail_from' => ['', "mittente (con Gmail deve coincidere con smtp_user)"],
        'mail_from_name' => ['', null],
        'mail_reply_to' => ['', "a chi rispondono i clienti (vuoto = mail_from)"],
        'mail_notify' => ['', "avvisi di nuova prenotazione: più indirizzi separati da virgola"],
        'mail_notify_refund' => [null, "avvisi di annullamento e rimborso (se manca: gli stessi di mail_notify)"],
        'mail_cc' => ['', "copia di OGNI email inviata; vuoto = nessuna"],
        'smtp_host' => ['', "solo se le prenotazioni usano un server di invio diverso da quello della sezione \"posta\""],
        'smtp_port' => [587, null],
        'smtp_secure' => ['tls', null],
        'smtp_user' => ['', null],
        'smtp_pass' => ['', null],
    ]],
    'pagamenti' => ["LINK DI PAGAMENTO – https://$domain/booking/payments/<importo>", [
        'payments_min_eur' => [15, "importo minimo"],
        'payments_max_eur' => [0, "importo massimo (0 = senza limite)"],
        'payments_fee_eur' => [1, "quota fissa per CDS su ogni pagamento (0 = nessuna; richiede Stripe Connect)"],
        'payments_fee_percent' => [0, "percentuale sull'importo per CDS, si somma alla quota fissa (0 = nessuna)"],
        'payments_fee_absorbed' => [false, "true = commissione a carico del locale (trattenuta dall'incasso): il cliente paga solo l'importo; false = aggiunta al conto del cliente"],
        'payments_notify' => ['', "chi riceve gli avvisi dei link di pagamento (vuoto = mail_notify)"],
    ]],
    'notifiche' => ['NOTIFICHE VERSO CODEX (relay WhatsApp)', [
        'events_url' => ['', null],
        'events_secret' => ['', null],
        'events_bearer' => ['', null],
    ]],
    'altro_prenotazioni' => ['ALTRO – voci delle prenotazioni non standard', []],
];
$siteSecs = ['sito', 'posta', 'contatti', 'mailchimp', 'google', 'altro'];
$bookSecs = ['prenotazioni', 'stripe', 'regole', 'email_prenotazioni', 'pagamenti', 'notifiche', 'altro_prenotazioni'];

// ---------------------------------------------------------------- distribuzione delle voci nelle sezioni
$out = [];
$place = static function (array $src, array $secs, string $fallback) use ($S, &$out): void {
    foreach ($src as $k => $v) {
        $done = false;
        foreach ($secs as $sec) if (array_key_exists($k, $S[$sec][1])) { $out[$sec][$k] = $v; $done = true; break; }
        if (!$done) $out[$fallback][$k] = $v;
    }
};
$place($site, $siteSecs, 'altro');

$smtpShared = null;
if ($book !== null) {
    $effSite = array_intersect_key($site, $SMTP) + $SMTP;
    $effBook = array_intersect_key($book, $SMTP) + $SMTP;
    $smtpShared = true;
    foreach ($SMTP as $k => $_d) if ((string) $effSite[$k] !== (string) $effBook[$k]) $smtpShared = false;
    $b = $book;
    foreach ($SMTP as $k => $_d) unset($b[$k]);
    if (!$smtpShared) $b += $effBook;                       // server diverso: resta scritto per intero tra le email delle prenotazioni
    $place($b, $bookSecs, 'altro_prenotazioni');
    $out['prenotazioni'] ??= [];                            // la sezione deve esistere: è da lei che il sistema riconosce il file unico
}
$out['sito'] ??= [];

// ---------------------------------------------------------------- scrittura
$val = static function ($v) use (&$val): string {
    if (is_array($v)) {
        $list = array_is_list($v); $p = [];
        foreach ($v as $k => $x) $p[] = ($list ? '' : var_export($k, true) . ' => ') . $val($x);
        return '[' . implode(', ', $p) . ']';
    }
    return $v === null ? 'null' : var_export($v, true);
};
$php = "<?php\n/**\n * Configurazione unica di $domain: sito, prenotazioni del ristorante e link di pagamento.\n"
     . " * Un solo file, nella cartella principale del sito, diviso in sezioni. Non è nel repository e non viene mai\n"
     . " * sovrascritto dalle pubblicazioni. Le righe che iniziano con // sono voci disponibili ma non impostate\n"
     . " * (vale il valore indicato): per usarle togli // e compila.\n */\nreturn [\n";
$n = 0;
foreach (array_merge($siteSecs, $bookSecs) as $sec) {
    $vals = $out[$sec] ?? null;
    $isBook = in_array($sec, $bookSecs, true);
    if ($isBook && $book === null) continue;
    if ($vals === null && in_array($sec, ['altro', 'altro_prenotazioni'], true)) continue;
    $vals ??= [];
    $n++;
    $php .= "\n    // " . str_repeat('=', 100) . "\n    // $n. " . $S[$sec][0] . "\n    // " . str_repeat('=', 100) . "\n    '$sec' => [\n";
    $lines = [];
    foreach ($S[$sec][1] as $k => [$def, $note]) {
        if (array_key_exists($k, $vals)) $lines[] = ["        '$k' => " . $val($vals[$k]) . ',', $note];
        elseif ($sec === 'email_prenotazioni' && isset($SMTP[$k])) continue;      // server condiviso: niente righe doppie
        elseif ($def !== null || in_array($k, ['venue', 'data_dir', 'contact_to', 'mail_from', 'mail_from_name', 'mail_notify_refund'], true)) $lines[] = ["        // '$k' => " . $val($def) . ',', $note];
    }
    foreach ($vals as $k => $v) if (!array_key_exists($k, $S[$sec][1])) $lines[] = ["        '$k' => " . $val($v) . ',', null];
    foreach ($lines as [$code, $note]) $php .= $code . ($note ? '   // ' . $note : '') . "\n";
    $php .= "    ],\n";
}
$php .= "];\n";
file_put_contents($outFile, $php);

// ---------------------------------------------------------------- controllo: il nuovo file restituisce esattamente gli stessi valori
$new = require $outFile;
$flatSite = [];
foreach ($siteSecs as $s) if (isset($new[$s])) $flatSite = array_merge($flatSite, $new[$s]);
$ok = true;
foreach ($site as $k => $v) if (!array_key_exists($k, $flatSite) || $flatSite[$k] !== $v) { $ok = false; echo "DIVERSO (sito): $k\n"; }
if (count($flatSite) !== count($site)) { $ok = false; echo "numero di voci del sito diverso\n"; }
if ($book !== null) {
    $flatBook = array_intersect_key((array) ($new['posta'] ?? []), $SMTP);
    foreach ($bookSecs as $s) if (isset($new[$s])) $flatBook = array_merge($flatBook, $new[$s]);
    foreach ($book as $k => $v) if (!array_key_exists($k, $flatBook) || ($flatBook[$k] !== $v && !(isset($SMTP[$k]) && (string) $flatBook[$k] === (string) $v))) { $ok = false; echo "DIVERSO (prenotazioni): $k\n"; }
    foreach ($SMTP as $k => $d) if ((string) ($flatBook[$k] ?? $d) !== (string) ($book[$k] ?? $d)) { $ok = false; echo "DIVERSO (posta prenotazioni): $k\n"; }
    foreach ($flatBook as $k => $v) if (!array_key_exists($k, $book) && !isset($SMTP[$k])) { $ok = false; echo "IN PIU' (prenotazioni): $k\n"; }
}
echo "dominio: $domain\n";
echo "voci del sito: " . count($site) . " | voci delle prenotazioni: " . ($book === null ? 'nessun file' : count($book)) . "\n";
echo "server di posta condiviso tra sito e prenotazioni: " . ($smtpShared === null ? 'n/a' : ($smtpShared ? 'si' : 'no (resta separato)')) . "\n";
if ($added) echo "voci aggiunte alle prenotazioni perché mancanti: " . implode(', ', $added) . "\n";
foreach ($new as $sec => $vals) echo "  [$sec] " . implode(', ', array_keys($vals)) . "\n";
echo $ok ? "CONTROLLO OK: tutti i valori coincidono\n" : "CONTROLLO FALLITO\n";
exit($ok ? 0 : 1);
