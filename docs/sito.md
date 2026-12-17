> Documentazione del motore del sito (cartella `site/`). I percorsi `public/…` indicati qui corrispondono a `site/…` in questo
> repository e, per i file dei locali, a `public/…` nel repository del marchio. Gli strumenti sono in `tools/` (nel marchio: `core/tools/`).

# Il sito

Sito dei locali **Pineta** (per ora Pineta Milano; stesso motore dei siti Justme, da cui eredita funzioni e miglioramenti): un solo progetto, stessa immagine coordinata e stesse funzioni; ogni locale ha la propria scheda (colori di fondo, sezioni attive, testi, media) e il proprio dominio.

- PHP 8, **senza database e senza framework**: pagine generate dal server, testi in file PHP, eventi in un file JSON.
- Italiano + inglese, indirizzi puliti, dati strutturati, sitemap: pensato per la SEO.
- Leggero: un CSS (~20 KB), un JS (~12 KB), caratteri e mappa in locale, immagini WebP, video caricati solo quando servono.
- Tracciamento tramite **Google Tag Manager** con consenso (Consent Mode v2).
- **API eventi** per far aggiornare le locandine a Codex.

## Messa in linea (interruttore `tools/LIVE`)

Finché su pinetamilano.com c'è il vecchio sito WordPress, il workflow di pubblicazione controlla soltanto il codice e **non carica
nulla**. Il caricamento parte solo quando nel repository esiste il file `tools/LIVE` (e i secrets `MILANO_FTP_SERVER`, `MILANO_FTP_USERNAME`,
`MILANO_FTP_PASSWORD`). Prima di crearlo: copia di riserva del vecchio sito, `config.php` sul server (modello `public/config.sample.php`),
reindirizzamenti dei vecchi indirizzi nella scheda del locale.

## Struttura

```
public/                      ← da caricare nella cartella del sito
  index.php                  punto d'ingresso unico (.htaccess)
  config.sample.php          → config.php (non nel repository): file unico del dominio a sezioni – sito, posta, contatti,
                               Mailchimp, Google e, di seguito, prenotazioni, Stripe, regole, email, link di pagamento
  app/                       motore: pagine, lingue, SEO, eventi, contatti, API   (non raggiungibile dal web)
    templates/pages/         home, restaurant, aperitif, corporate, booking-*, event, privacy, 404
    templates/parts/         header, footer, block, contact, map, consent
    lang/                    testi dell'interfaccia e informativa privacy (it, en)
  assets/                    css, js, font Montserrat, Leaflet
  venues/brand.php           elenco dei locali (menu "Pineta World")
  venues/milano/             venue.php (scheda), content.it/en.php (testi), media/, seed/
  venues/_template/          come aggiungere un locale
  data/                      eventi e messaggi (scrivibile, protetta, mai sovrascritta dal deploy)
  media/events/              locandine caricate dall'API (mai sovrascritte dal deploy)
tools/build_media.py         ottimizza immagini e video di un locale
```

## Pagine e indirizzi

| Pagina | Inglese (predefinito) | Italiano |
|---|---|---|
| Home | `/` | `/it/` |
| Ristorante | `/restaurant/` | `/it/ristorante/` |
| Aperitivo | `/aperitif/` | `/it/aperitivo/` |
| Eventi aziendali | `/corporate/` | `/it/eventi-aziendali/` |
| Prenota club (Xceed) | `/booking/club/` | `/it/prenota/club/` |
| Prenota ristorante (widget justme-book-restaurant) | `/booking/restaurant/` | `/it/prenota/ristorante/` |
| Evento | `/events/<slug>/` | `/it/eventi/<slug>/` |
| Privacy e cookie | `/privacy/` | `/it/privacy/` |

Gli indirizzi inglesi sono quelli del sito WordPress attuale, così Google non perde nulla. I vecchi indirizzi che cambiano si mettono in `venue.php → redirects` (redirect 301).

## Installazione su un dominio

1. Carica il contenuto di `public/` nella cartella del sito (o in una sottocartella di prova: il sito funziona anche in `/preview/`).
2. Copia `config.sample.php` in `config.php` e imposta: `venue`, `api_token` (se serve l'API eventi), dati SMTP per il modulo contatti, `noindex => true` sulle anteprime.
3. Controlla `https://<sito>/api/health`: deve rispondere `"ok":true` con `dataWritable` e `mediaWritable` a `true`.

### Deploy automatico
A ogni push su `main` GitHub Actions carica `public/` via FTPS (`.github/workflows/deploy.yml`). Servono i secrets `MILANO_FTP_SERVER`, `MILANO_FTP_USERNAME`, `FTP_PASSWORD` e, se diverse dai valori predefiniti, le variabili `FTP_SERVER_DIR` (predefinita `./httpdocs/`), `SITE_URL`, `FTP_VERIFY_CERT`.
Il deploy non tocca `config.php`, `data/` e `media/events/`.

### Messa online al posto di WordPress (Milano)
1. Backup completo di WordPress (file + database) e di `wp-content/uploads`.
2. Nella radice del sito restano: `booking/restaurant/` (sistema di prenotazione) e i file di questo progetto. Vanno tolti i file di WordPress e la vecchia cartella `booking/club/` (la pagina ora è generata dal sito).
3. Imposta `FTP_SERVER_DIR = ./httpdocs/`, `SITE_URL = https://pinetamilano.com`, e in `config.php` `noindex => false`.
4. Verifica: home, pagine interne, `/booking/restaurant/`, `/booking/club/`, `/sitemap.xml`, `/robots.txt`; poi invia la sitemap in Google Search Console.

## Eventi: API per Codex

Le istruzioni pronte da dare a Codex sono in [`tools/CODEX-EVENTI.md`](tools/CODEX-EVENTI.md).

Le locandine (formato story 9:16) compaiono nel primo riquadro della home; gli eventi passati spariscono da soli.
Autenticazione: `Authorization: Bearer <api_token>` (in `config.php`).

```bash
# elenco (pubblico: solo eventi visibili; con token e ?all=1 tutti)
curl https://pinetamilano.com/api/events

# nuovo evento con locandina
curl -X POST https://pinetamilano.com/api/events -H "Authorization: Bearer $TOKEN" \
  -F title="Damante" -F date=2026-11-13 -F time=23:30 -F image=@locandina.jpg

# aggiornamento (id o slug): descrizione → l'evento ottiene una pagina propria
curl -X POST https://pinetamilano.com/api/events/xmas-party-2026-12-22 -H "Authorization: Bearer $TOKEN" \
  -F description_it="…" -F description_en="…" -F link="#/it/event/…"

# eliminazione
curl -X DELETE https://pinetamilano.com/api/events/xmas-party-2026-12-22 -H "Authorization: Bearer $TOKEN"
```

Campi: `title`, `date` (YYYY-MM-DD; vuoto = sempre visibile, es. "Open every day"), `time`, `expires` (data di disattivazione: ultimo giorno visibile, se vuoto vale `date`; alle 00:00 del giorno dopo l'evento viene cancellato con le sue immagini), `slug`, `link` (vuoto = pagina prenotazioni club; `#/…` = evento nel widget Xceed; `https://…`), `description_it`, `description_en`, `published`, file `image` e `extra_image` (es. menu). In JSON: `image_base64`. Le immagini vengono verificate, ridotte a 1080×1920 e convertite in WebP.

Ordine del carosello (lo stesso di `GET /api/events`, campo `position`): prima le posizioni manuali, poi gli eventi `featured`, poi gli altri, sempre per data.
`featured` si imposta con `POST /api/events/<slug>`; le posizioni manuali con `POST /api/events/reorder` e corpo `{"order": ["slug-1", "slug-2"]}` (gli slug non indicati seguono in automatico; `{"order": []}` torna all'ordine automatico).

## Eventi sulla scheda Google (Business Profile)

Ogni evento del carosello viene pubblicato anche come post "Evento" sulla scheda Google del locale: locandina, breve
descrizione, data e orari, pulsante "Prenota" verso la prenotazione. Il post nasce quando l'evento viene pubblicato dall'API,
si aggiorna quando l'evento cambia e viene tolto quando l'evento è nascosto o eliminato (quelli scaduti li toglie Google).
Codice in `public/app/google.php`. Finché non è collegata, non fa nulla.

Attivazione, una volta sola:

1. **Google Cloud**: crea un progetto, poi chiedi a Google l'accesso alle API di Business Profile con il modulo
   https://support.google.com/business/contact/api_default (serve il numero del progetto; l'approvazione è manuale e
   richiede da qualche giorno a qualche settimana; fino ad allora le chiamate vengono rifiutate).
2. Ad accesso approvato, abilita nel progetto: *Google My Business API*, *My Business Account Management API*,
   *My Business Business Information API*.
3. Crea le credenziali **ID client OAuth → Applicazione web** con URI di reindirizzamento
   `https://pinetamilano.com/api/google/callback` (schermata di consenso: tipo "Interno" se l'account è Workspace,
   altrimenti aggiungi il tuo account tra gli utenti di test).
4. In `config.php` scrivi `google_client_id` e `google_client_secret`.
5. Apri `https://pinetamilano.com/api/google`, inserisci il token del sito e premi **Collega**: autorizzi con l'account che
   gestisce la scheda; il sito trova la scheda da solo e pubblica subito gli eventi già in programma.

Controlli: `GET /api/health` → `"google": true`; `GET /api/google/status` (con token); `POST /api/google/sync` (con token)
ripubblica tutti gli eventi. Ogni evento restituito dall'API ha `google_post` (nome del post) e `google_error` (ultimo errore).
Lingua dei post: `google_lang` (predefinita `en`).

## Tracciamento (Google Tag Manager)

Il contenitore (`gtm_id` in `venue.php`) viene caricato **solo dopo il consenso** dal banner; lo stato del consenso è comunicato con Consent Mode v2. Eventi inviati al `dataLayer`:

| Evento | Quando | Parametri |
|---|---|---|
| `generate_lead` | modulo contatti inviato | `form_id`, `lead_type` (general, corporate, restaurant, aperitif) |
| `restaurant_begin_checkout` | prenotazione ristorante: si apre il pagamento | `ecommerce.value`, `items`, `booking_date`, `booking_time`, `booking_guests` |
| `restaurant_purchase` | prenotazione ristorante pagata | come sopra + `ecommerce.transaction_id` (codice prenotazione) |
| `cta_click` | clic su prenotazioni, menu, telefono, email, indicazioni, social, locandine | `cta`, `cta_location`, `link_url` |
| `consent_update` | scelta sui cookie | `consent_analytics`, `consent_marketing` |

Gli eventi `purchase` e `begin_checkout` senza prefisso sono quelli del widget Xceed (già configurati nel contenitore): per questo il ristorante usa nomi propri. In GTM i tag GA4 del sito si importano da il file di esportazione del contenitore (lo stesso impianto dei siti Justme, da preparare quando si imposta GTM per Pineta) (Amministrazione → Importa contenitore → Unisci).
Le prenotazioni del club avvengono nel widget Xceed: dal sito si misurano i clic verso la prenotazione, le vendite vanno lette in Xceed.

## Privacy

`/privacy/` contiene una **bozza** di informativa privacy e cookie con i dati societari del locale (`app/lang/privacy.*.php`): va fatta verificare dal consulente privacy prima della messa online. Una volta online, il suo indirizzo va messo in `privacy_url` nel `config.php` del sistema di prenotazione.

## Aggiungere un locale
Vedi `public/venues/_template/LEGGIMI.md`.

## Modulo contatti e mailing list

- **Modulo contatti** (`parts/contact.php`, `POST /contact`): tutti i campi obbligatori, telefono con prefisso internazionale obbligatorio
  (libreria `assets/vendor/intl-tel-input`, la stessa della prenotazione ristorante); il paese è ricavato dal prefisso.
  Al locale arriva un'email HTML con logo e colori del sito; al cliente una copia di conferma nella sua lingua.
- **Antispam dei due moduli** (senza captcha visibile): campo trappola, modulo aperto da almeno 3 secondi, richiesta dalla stessa origine,
  sfida monouso `GET /form-challenge` risolta dal browser al primo tocco del modulo (valida 30 minuti, un solo invio), dominio dell'email
  esistente, limiti per indirizzo IP e complessivi. I rifiuti sono contati in `data/guard.log` (data, modulo, motivo; mai l'email).
- **Consenso marketing** (facoltativo) e **modulo newsletter** nel piè di pagina (`POST /newsletter`, solo email): l'iscritto viene salvato in
  `data/subscribers-<locale>.jsonl` (con data, testo del consenso e provenienza) e, se in `config.php` ci sono `mailchimp_api_key` e
  `mailchimp_list_id`, aggiunto al pubblico Mailchimp con le etichette del locale e della provenienza. Chi si iscrive riceve un'email di benvenuto.
- Controlli: `GET /api/health` → `"mailchimp": true`; `GET /api/subscribers` (con token) elenca gli iscritti, `?format=csv` li scarica nel formato
  di importazione di Mailchimp.

## Configurazione: un solo file per dominio

Ogni dominio ha **un solo `config.php`**, nella cartella principale del sito, diviso in sezioni numerate: `sito`, `posta`
(server di invio, condiviso), `contatti`, `mailchimp`, `google` e poi quelle del sistema di prenotazione (`prenotazioni`,
`stripe`, `regole`, `email_prenotazioni`, `pagamenti`, `notifiche`). Il sistema di prenotazione (repository
`justme-book-restaurant`) legge lo stesso file. Il modello è `public/config.sample.php`.

`tools/config/migrate.php` unisce i due vecchi file in quello unico e controlla che ogni valore resti identico; sul server
lo esegue il flusso "Config: file unico" (`tools/config/STEP`: `<locale> check|apply|cleanup`), che non stampa mai i
contenuti e salva le copie di riserva in `data/config-backup/`.

## Ristorante solo per telefono (interruttore)

Nel `config.php` del dominio, sezione `prenotazioni`: `'online_booking' => false` sospende le prenotazioni online del
ristorante. Il sito mostra il numero di telefono al posto del modulo (pagina "Prenota il ristorante", testi della sezione
`by_phone` in `app/lang/*.php` e nelle schede dei locali), il widget aperto direttamente mostra lo stesso invito e il server
rifiuta nuove prenotazioni. Pannello, prenotazioni già fatte (modifica, annullamento, rimborso), link di pagamento e Codex
restano attivi. Con `true` (o togliendo la riga) torna tutto com'era.
