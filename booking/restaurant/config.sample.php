<?php
/*
 * NOTA: la configurazione ora sta in un solo file per dominio: il config.php nella cartella principale del sito,
 * diviso in sezioni (modello: public/config.sample.php nel repository justme-website). Le voci qui sotto vanno nelle
 * sezioni prenotazioni, stripe, regole, email_prenotazioni, pagamenti e notifiche di quel file.
 * Un config.php in questa cartella viene letto solo se il file unico non ha la sezione "prenotazioni".
 */
/*
 * Configurazione prenotazioni Justme.
 * Copia questo file come config.php (nella stessa cartella) e compila i valori.
 * È un file PHP: dal browser non si può leggere il contenuto.
 */
return [
    // Codice di accesso al pannello admin e all'MCP (almeno 16 caratteri, mettine uno lungo e casuale)
    'admin_token' => '',

    // Stripe → dashboard.stripe.com → Sviluppatori → Chiavi API
    'stripe_secret_key'      => 'sk_live_...',
    'stripe_publishable_key' => 'pk_live_...',
    // Webhook: https://justmemilano.com/booking/restaurant/webhook.php  (vedi README)
    'stripe_webhook_secret'  => 'whsec_...',

    // Stripe Connect – transaction fee per CDS (vedi README, "Transaction fee").
    // Finché connect_account è vuoto si usano le chiavi Justme qui sopra e la fee non viene applicata.
    'connect_secret_key'      => '',   // sk_live_... della piattaforma CDS
    'connect_publishable_key' => '',   // pk_live_... della piattaforma CDS
    'connect_client_id'       => '',   // ca_... (Stripe CDS → Connect → Impostazioni → OAuth)
    'connect_account'         => '',   // acct_... di Justme, mostrato dopo "Collega Stripe" nel pannello
    'connect_webhook_secret'  => '',   // whsec_... dell'endpoint Connect (eventi degli account collegati)
    'transaction_fee_eur'     => 1,    // quota fissa a prenotazione (va a CDS)
    'transaction_fee_percent' => 0,    // percentuale sull'anticipo, es. 3 (si somma alla quota fissa)
    'transaction_fee_label'   => 'Transaction fee',

    // Notifiche in uscita (nuova / modificata / cancellata) verso il relay WhatsApp di Codex – vedi README, "Notifiche"
    'events_url'    => '',   // es. https://relay.example.com/justme  (POST JSON)
    'events_secret' => '',   // chiave per la firma X-Justme-Signature (consigliata)
    'events_bearer' => '',   // facoltativo: inviato come Authorization: Bearer ...

    // 'embedded' = pagamento dentro il widget | 'hosted' = pagina Stripe a tutta finestra
    'checkout_mode' => 'embedded',

    // Regole prenotazione
    // anticipo a persona per giorno della settimana (euro)
    'deposit_eur_by_weekday' => ['lun' => 15, 'mar' => 15, 'mer' => 15, 'gio' => 15, 'ven' => 20, 'sab' => 20, 'dom' => 15],
    // giornate speciali: anticipo a persona per data (si può impostare anche dal pannello, giorno per giorno: il pannello prevale)
    'deposit_eur_by_date' => [],   // es. ['2026-12-31' => 100]
    'default_open'           => false,   // un giorno mai toccato dal pannello è aperto?
    'default_capacity'       => 40,
    'max_guests_per_booking' => 20,
    'booking_days_ahead'     => 90,
    'same_day_cutoff'        => '18:00', // dopo quest'ora non si prenota per la sera stessa

    // Orari di arrivo proposti al cliente
    'arrival_first' => '20:00',
    'arrival_last'  => '22:30',
    'arrival_step'  => 15,      // minuti
    'arrival_extra' => ['23:00'],    // orari aggiuntivi dopo l'ultimo (es. il tardo turno delle 23)

    // Paesi in cima alla lista dei prefissi telefonici (codici ISO a 2 lettere, nell'ordine)
    'phone_countries' => ['it', 'gb', 'us', 'fr', 'de'],

    // Email (inviate con il server di posta del sito)
    'mail_enabled'   => true,
    'mail_from'      => 'emanuele@justmemilano.com',  // mittente: casella del dominio (con Gmail = smtp_user)
    'mail_from_name' => 'Justme Milano',
    // Destinatari degli avvisi al locale: più indirizzi separati da virgola, '' = nessun avviso
    'mail_notify'    => 'emanuele@justmemilano.com',  // nuove prenotazioni
    // 'mail_notify_refund' => 'info@justmemilano.com',   // prenotazioni annullate e rimborsate (se manca: gli stessi di mail_notify)
    'mail_cc'        => 'info@justmemilano.com',      // copia di OGNI email inviata (conferme, rimborsi, avvisi); '' = nessuna
    // 'mail_reply_to' => '',                       // a chi rispondono i clienti (default: mail_from)

    // Invio tramite Gmail / Google Workspace (consigliato: il server è su AWS, che blocca l'invio diretto).
    // smtp_pass = "password per le app" generata da Google per la casella smtp_user (non la password normale).
    // Lasciando smtp_host vuoto si usa mail() del server.
    'smtp_host'   => 'smtp.gmail.com',
    'smtp_port'   => 587,
    'smtp_secure' => 'tls',
    'smtp_user'   => 'emanuele@justmemilano.com',  // deve coincidere con mail_from
    'smtp_pass'   => '',

    // Pagina dell'informativa privacy del sito (link nel modulo, accanto al consenso marketing)
    'privacy_url' => '',   // es. 'https://justmemilano.com/privacy-policy/'

    // Segmenti clienti (pannello → Clienti)
    'segment_regular_visits' => 2,    // "clienti abituali": almeno N prenotazioni
    'segment_lapsed_days'    => 90,   // "da riconquistare": nessuna prenotazione da N giorni
    'segment_group_size'     => 6,    // "gruppi": almeno N ospiti in una prenotazione

    // Dati del locale mostrati nelle email
    'venue_address' => 'Via Luigi Camoens, 20121 Milano',
    'venue_phone'   => '+39 02 311 817',
    'venue_email'   => 'info@justmemilano.com',
    'venue_website' => 'https://justmemilano.com',

    // Pagine autorizzate a mostrare il widget in iframe
    'frame_ancestors' => "'self' https://justmemilano.com https://www.justmemilano.com",

    'venue_name' => 'Justme Milano',

    // Opzionali (di solito lasciare vuoti):
    // 'public_url' => 'https://justmemilano.com/booking/restaurant',  // rilevato in automatico
    // 'data_dir'   => '/var/www/vhosts/justmemilano.com/booking/restaurant-data', // dove salvare il database

    // --- Link di pagamento: https://justmemilano.com/booking/payments/<importo> oppure .../<nickname>/<importo> ---
    'payments_min_eur' => 15,       // importo minimo accettato
    'payments_max_eur' => 0,        // importo massimo accettato (0 = senza limite; Stripe arriva a 999.999 €)
    'payments_fee_eur' => 1,        // transaction fee per CDS su ogni pagamento, pagata dal cliente e non rimborsabile (0 = nessuna; richiede Stripe Connect)
    'payments_fee_percent'  => 0,       // percentuale sull'importo per CDS (si somma alla quota fissa); 0 = nessuna
    'payments_fee_absorbed' => false,   // true = commissione a carico del locale (trattenuta dall'incasso): il cliente paga solo l'importo
    'payments_notify'  => '',       // chi riceve gli avvisi dei link di pagamento, incasso e rimborso (più indirizzi separati da virgola; se vuoto: mail_notify)
];
