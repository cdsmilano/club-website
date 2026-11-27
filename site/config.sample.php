<?php
/**
 * Configurazione unica di tuodominio.it: sito, prenotazioni del ristorante e link di pagamento.
 * Un solo file, nella cartella principale del sito, diviso in sezioni. Non è nel repository e non viene mai
 * sovrascritto dalle pubblicazioni. Le righe che iniziano con // sono voci disponibili ma non impostate
 * (vale il valore indicato): per usarle togli // e compila.
 */
return [

    // ====================================================================================================
    // 1. SITO
    // ====================================================================================================
    'sito' => [
        'venue' => 'milano',   // quale locale serve questo dominio: uno degli id di venues/brand.php (vuoto = ricavato dal dominio)
        'noindex' => false,   // true = sito nascosto ai motori di ricerca (anteprime); false = sito pubblico
        'api_token' => '',   // token dell'API eventi usata da Codex e della pagina /api/google (almeno 24 caratteri casuali)
        'data_dir' => null,   // cartella scrivibile per eventi e messaggi (vuoto = ./data, protetta)
    ],

    // ====================================================================================================
    // 2. POSTA – server di invio, usato dal sito e dalle prenotazioni
    // ====================================================================================================
    'posta' => [
        'smtp_host' => 'smtp.gmail.com',   // con Google Workspace: smtp.gmail.com
        'smtp_port' => 587,
        'smtp_secure' => 'tls',
        'smtp_user' => '',   // casella che invia
        'smtp_pass' => '',   // "password per le app" di Google per quella casella (non la password normale)
    ],

    // ====================================================================================================
    // 3. CONTATTI – modulo contatti e mailing list del sito
    // ====================================================================================================
    'contatti' => [
        'contact_to' => null,   // chi riceve le richieste del modulo contatti (vuoto = email del locale)
        'mail_from' => null,   // mittente delle email del sito (vuoto = smtp_user)
        'mail_from_name' => null,   // nome del mittente (vuoto = nome del locale)
    ],

    // ====================================================================================================
    // 4. MAILCHIMP – iscritti alla mailing list
    // ====================================================================================================
    'mailchimp' => [
        'mailchimp_api_key' => '',   // Mailchimp → Account → Extras → API keys (finisce con -usXX)
        'mailchimp_list_id' => '',   // Audience → Settings → Audience name and defaults → Audience ID
        'mailchimp_double_optin' => false,   // true = Mailchimp chiede prima conferma via email
    ],

    // ====================================================================================================
    // 5. GOOGLE – scheda del locale (Business Profile): gli eventi del sito diventano post sulla scheda
    // ====================================================================================================
    'google' => [
        'google_client_id' => '',   // client OAuth "Applicazione web" di Google Cloud; URI di reindirizzamento: https://tuodominio.it/api/google/callback
        'google_client_secret' => '',
        'google_lang' => 'en',   // lingua dei post: en | it
        'google_location' => '',   // facoltativo: accounts/123/locations/456 se la scheda non viene trovata da sola
    ],

    // ====================================================================================================
    // 6. PRENOTAZIONI – pannello, dati del locale e aspetto (/booking/restaurant e /booking/payments)
    // ====================================================================================================
    'prenotazioni' => [
        'admin_token' => '',   // codice di accesso al pannello e all'MCP di Codex (almeno 16 caratteri)
        // 'online_booking' => true,   // prenotazioni online del ristorante: true = attive; false = sospese, sito e widget mostrano solo il telefono (pannello, prenotazioni esistenti e link di pagamento restano attivi)
        // 'restaurant_enabled' => true,   // false = locale senza ristorante: restano solo i link di pagamento
        'venue_name' => 'Nome del Locale',   // nome del locale in pagine ed email
        'venue_address' => 'Via Luigi Camoens, 20121 Milano',
        'venue_phone' => '+39 02 311 817',
        'venue_email' => 'info@tuodominio.it',
        'venue_website' => 'https://tuodominio.it',
        'privacy_url' => '',   // pagina dell'informativa privacy (link nel modulo)
        'frame_ancestors' => '\'self\' https://tuodominio.it https://www.tuodominio.it',   // pagine autorizzate a mostrare il widget
        // 'theme' => 'dark',   // aspetto di pagine ed email: dark (nero e oro) | light (bianco)
        // 'logo' => 'logo.png',   // logo in pagine ed email (file in /booking/restaurant/)
        // 'logo_panel' => '',   // logo del pannello, che ha fondo scuro (vuoto = logo)
        // 'share_image' => 'share.png',   // anteprima dei link di pagamento (file in /booking/payments/)
        // 'public_url' => '',   // di solito vuoto: rilevato in automatico
        // 'data_dir' => '',   // dove salvare il database (vuoto = cartella predefinita)
    ],

    // ====================================================================================================
    // 7. STRIPE – incassi
    // ====================================================================================================
    'stripe' => [
        'stripe_secret_key' => 'sk_live_...',   // dashboard.stripe.com → Sviluppatori → Chiavi API
        'stripe_publishable_key' => 'pk_live_...',
        'stripe_webhook_secret' => 'whsec_...',   // webhook: https://tuodominio.it/booking/restaurant/webhook.php
        'checkout_mode' => 'embedded',   // embedded = pagamento dentro il widget | hosted = pagina Stripe
        'connect_secret_key' => '',   // Stripe Connect (piattaforma CDS): chiavi della piattaforma
        'connect_publishable_key' => '',
        'connect_client_id' => '',
        'connect_account' => '',   // acct_… del locale, mostrato dopo "Collega Stripe" nel pannello
        'connect_webhook_secret' => '',
        'transaction_fee_eur' => 1,   // quota fissa a prenotazione (va a CDS)
        'transaction_fee_percent' => 0,   // percentuale sull'anticipo (si somma alla quota fissa)
        'transaction_fee_label' => 'Transaction fee',
    ],

    // ====================================================================================================
    // 8. REGOLE DI PRENOTAZIONE DEL RISTORANTE
    // ====================================================================================================
    'regole' => [
        'deposit_eur_by_weekday' => ['lun' => 15, 'mar' => 15, 'mer' => 15, 'gio' => 15, 'ven' => 20, 'sab' => 20, 'dom' => 15],   // anticipo a persona per giorno della settimana (euro)
        // 'deposit_eur_by_date' => [],   // giornate speciali: anticipo a persona per data, es. ['2027-08-14' => 200] (il pannello, giorno per giorno, prevale)
        'default_open' => false,   // un giorno mai toccato dal pannello è aperto?
        'default_capacity' => 40,   // posti per sera
        'max_guests_per_booking' => 20,
        'booking_days_ahead' => 90,   // quanti giorni in avanti si può prenotare
        // 'season_from' => '',   // locale stagionale: primo giorno prenotabile (AAAA-MM-GG); vuoto = sempre aperto
        // 'season_to' => '',   // locale stagionale: ultimo giorno prenotabile
        'same_day_cutoff' => '18:00',   // dopo quest'ora non si prenota per la sera stessa
        // 'cancel_hours' => 6,   // cancellazione con rimborso fino a N ore prima
        // 'modify_minutes' => 10,   // modifiche fino a N minuti prima
        'arrival_first' => '20:00',   // primo orario di arrivo proposto
        'arrival_last' => '22:30',   // ultimo orario di arrivo proposto
        'arrival_step' => 15,   // intervallo in minuti
        'arrival_extra' => ['23:00'],   // orari aggiuntivi dopo l'ultimo
        // 'calendar_duration_min' => 120,   // durata dell'evento di calendario nelle email
        'phone_countries' => ['it', 'gb', 'us', 'fr', 'de'],   // paesi in cima alla lista dei prefissi
        'segment_regular_visits' => 2,   // clienti abituali: almeno N prenotazioni
        'segment_lapsed_days' => 90,   // da riconquistare: nessuna prenotazione da N giorni
        'segment_group_size' => 6,   // gruppi: almeno N ospiti
    ],

    // ====================================================================================================
    // 9. EMAIL DELLE PRENOTAZIONI – mittente e destinatari degli avvisi (il server di invio è nella sezione "posta")
    // ====================================================================================================
    'email_prenotazioni' => [
        'mail_enabled' => true,
        'mail_from' => 'info@tuodominio.it',   // mittente (con Gmail deve coincidere con smtp_user)
        'mail_from_name' => 'Nome del Locale',
        // 'mail_reply_to' => '',   // a chi rispondono i clienti (vuoto = mail_from)
        'mail_notify' => 'info@tuodominio.it',   // avvisi di nuova prenotazione: più indirizzi separati da virgola
        // 'mail_notify_refund' => null,   // avvisi di annullamento e rimborso (se manca: gli stessi di mail_notify)
        'mail_cc' => 'info@tuodominio.it',   // copia di OGNI email inviata; vuoto = nessuna
        'smtp_host' => 'smtp.gmail.com',   // solo se le prenotazioni usano un server di invio diverso da quello della sezione "posta"
        'smtp_port' => 587,
        'smtp_secure' => 'tls',
        'smtp_user' => 'info@tuodominio.it',
        'smtp_pass' => '',
    ],

    // ====================================================================================================
    // 10. LINK DI PAGAMENTO – https://tuodominio.it/booking/payments/<importo>
    // ====================================================================================================
    'pagamenti' => [
        'payments_min_eur' => 15,   // importo minimo
        'payments_max_eur' => 0,   // importo massimo (0 = senza limite)
        'payments_fee_eur' => 1,   // quota fissa per CDS su ogni pagamento (0 = nessuna; richiede Stripe Connect)
        // 'payments_fee_percent' => 0,   // percentuale sull'importo per CDS, si somma alla quota fissa (0 = nessuna)
        // 'payments_fee_absorbed' => false,   // true = commissione a carico del locale (trattenuta dall'incasso): il cliente paga solo l'importo; false = aggiunta al conto del cliente
        'payments_notify' => '',   // chi riceve gli avvisi dei link di pagamento (vuoto = mail_notify)
    ],

    // ====================================================================================================
    // 11. NOTIFICHE VERSO CODEX (relay WhatsApp)
    // ====================================================================================================
    'notifiche' => [
        'events_url' => '',
        'events_secret' => '',
        'events_bearer' => '',
    ],
];
