> Documentazione del modulo prenotazioni e link di pagamento (cartella `booking/`), nata con il primo sito che lo ha usato:
> dove cita un locale specifico vale come esempio. La pubblicazione ora avviene dal repository del marchio.

# justme-book-restaurant

Sistema di prenotazione del ristorante **Justme Milano**: widget con calendario, orario di arrivo e anticipo Stripe, più pannello di controllo, API PHP e server MCP per Codex.
Gira dentro il sito WordPress, **senza Node e senza sottodominio**. Richiede PHP 8.0+ con le estensioni `pdo_sqlite` e `curl` (di norma presenti su Plesk).

```
httpdocs/                      → corrisponde a httpdocs/ del sito
  booking/
    .htaccess                  lascia a WordPress /booking/ e le sue sottopagine
    restaurant/                → https://justmemilano.com/booking/restaurant/…
      .htaccess                lascia a WordPress la pagina /booking/restaurant/
      widget.php               il widget (va nell'iframe)
      admin.php                pannello di controllo
      api.php                  API per widget, pannello e MCP
      webhook.php              webhook Stripe
      config.sample.php        da copiare in config.php
      lib/  vendor/  logo.png  demo.html
mcp/                           → sul tuo PC, per Codex
```

### Come convivono con WordPress

L'indirizzo `justmemilano.com/booking/restaurant/` resta la **pagina WordPress "Book Restaurant"**, mentre i file del sistema stanno nella cartella fisica con lo stesso nome.
Sono i due `.htaccess` a passare a WordPress l'indirizzo della cartella e qualsiasi percorso che non sia un file reale. Senza di loro, una cartella `booking/` fa rispondere `403 Forbidden` alla pagina /booking/.

| indirizzo | risponde |
|---|---|
| `/booking/`, `/booking/aperitif/`, `/booking/restaurant/` | WordPress |
| `/booking/restaurant/widget.php` | il widget |
| `/booking/restaurant/admin.php` | il pannello |
| `/booking/restaurant/lib/…`, `config.sample.php` | bloccati (403) |

## 1. Installazione

1. Carica il contenuto di `httpdocs/` di questo progetto dentro `httpdocs/` del sito: `booking/.htaccess` e la cartella `booking/restaurant/`.
2. In `booking/restaurant/` duplica `config.sample.php` come **`config.php`** e compilalo. Servono `admin_token` (almeno 16 caratteri), le chiavi Stripe e il webhook secret.
3. Verifica che:
   - `https://justmemilano.com/booking/` e `https://justmemilano.com/booking/restaurant/` mostrino le pagine WordPress;
   - `https://justmemilano.com/booking/restaurant/api.php?action=health` risponda `"ok":true`, con `stripe`, `webhook`, `adminToken` e `dataOutsideWebroot` a `true`.
4. Apri `https://justmemilano.com/booking/restaurant/admin.php` e apri le date.

Il database viene creato fuori dal sito, in `/var/www/vhosts/justmemilano.com/prenotazioni-data/`. Se c'è già un database di un'installazione precedente, viene ritrovato e usato.

## 2. Stripe

1. **Chiavi** (dashboard → Sviluppatori → Chiavi API): `sk_live_…` e `pk_live_…`. Per una prova usa prima `sk_test_` / `pk_test_` con la carta `4242 4242 4242 4242`.
2. **Webhook** (Workbench → Webhooks):
   - URL: `https://justmemilano.com/booking/restaurant/webhook.php`
   - eventi: `checkout.session.completed`, `checkout.session.expired`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `charge.refunded`
   - copia il signing secret (`whsec_…`) in `config.php`.
3. Carte, Apple Pay e Google Pay si completano dentro il widget. I metodi con redirect (PayPal, Klarna…) dentro un iframe possono dare problemi: disattivali per Checkout oppure metti `'checkout_mode' => 'hosted'`.

## 3. Il widget nella pagina WordPress

Nella pagina **Book Restaurant** aggiungi un elemento **Raw HTML** con:

```html
<iframe id="justme-booking" src="/booking/restaurant/widget.php?lang=en&transparent&nologo" title="Book a table"
        style="width:100%;border:0;min-height:600px;display:block;background:transparent" allow="payment *"></iframe>
<script>
  window.addEventListener('message', function (e) {
    if (e.origin === location.origin && e.data && e.data.type === 'justme-booking:height')
      document.getElementById('justme-booking').style.height = e.data.height + 'px';
  });
</script>
```

| opzione URL | effetto |
|---|---|
| `lang=en` | widget, errori e pagina Stripe in inglese (default italiano) |
| `transparent` | pannello semitrasparente sopra lo sfondo della pagina |
| `nologo` | nasconde il logo (la pagina lo ha già nell'header) |
| `theme=light` | versione chiara |

Puoi vedere un'anteprima in `https://justmemilano.com/booking/restaurant/demo.html`.

### Orari di arrivo e telefono

- **Orari di arrivo.** Il cliente sceglie a pulsanti un orario dalle 20:00 alle 22:30, ogni 15 minuti. Si cambiano in `config.php` con `arrival_first`, `arrival_last` e `arrival_step`. Per la data di oggi gli orari già passati non compaiono. La capienza resta per giorno.
- **Telefono.** Ha il selettore del paese con bandierina e prefisso. Il paese parte vuoto e il cliente deve sceglierlo; in cima alla lista ci sono Italia, Regno Unito, Stati Uniti, Francia e Germania (si cambiano in `config.php` con `phone_countries`). Il numero viene controllato per il paese scelto e salvato in formato internazionale (`+393331234567`). La libreria [intl-tel-input](https://github.com/jackocnr/intl-tel-input) (licenza MIT) è inclusa in `vendor/`.
- **Campi obbligatori.** Sono obbligatori tutti: orario, ospiti, nome, cognome, email e telefono. Il campo mancante viene evidenziato in rosso con il messaggio, e il controllo è ripetuto anche dal server.

### Email

| quando | a chi | lingua |
|---|---|---|
| pagamento completato | **cliente**: conferma con prenotazione, dati del cliente (nome, telefono, email), pulsanti **Google Calendar / Outlook** e file **.ics** allegato (Apple Calendar, Outlook, promemoria 2 ore prima), numero da chiamare per modifiche, indirizzo e Google Maps | quella del widget |
| pagamento completato | **ristorante** (`mail_notify`): avviso nuova prenotazione; rispondendo si scrive al cliente | italiano |
| anticipo rimborsato (dal pannello o dalla dashboard Stripe) | **cliente** | quella del widget |

Ogni email parte **una sola volta** per prenotazione. Un errore d'invio non blocca mai la prenotazione né il rimborso.
Nel pannello le prenotazioni con la conferma inviata mostrano "✉ email inviata". Il pulsante **Email di prova** manda una conferma d'esempio all'indirizzo che scegli e, se l'invio fallisce, mostra il motivo.

#### Invio tramite Gmail (consigliato)

Il server del sito è su Amazon AWS, che blocca l'invio diretto di posta, e la posta di justmemilano.com è su Google Workspace. Per questo le email vanno spedite **tramite Gmail** (SMTP). La libreria PHPMailer (licenza LGPL) è inclusa in `vendor/phpmailer/`.

1. Con l'account che spedisce (`emanuele@justmemilano.com`) attiva la **verifica in due passaggi** (myaccount.google.com → Sicurezza).
2. Sempre lì apri **Password per le app**, creane una (es. "Prenotazioni sito") e copia i 16 caratteri.
3. In `config.php` aggiungi:
   ```php
   'mail_from'   => 'emanuele@justmemilano.com',   // mittente (= smtp_user)
   'mail_notify' => 'emanuele@justmemilano.com',   // avvisi nuove prenotazioni (più indirizzi: separati da virgola)
   // 'mail_notify_refund' => '...',               // avvisi prenotazioni annullate/rimborsate (se manca: mail_notify)
   // 'payments_notify' => '...',                  // avvisi link di pagamento, incasso e rimborso (se vuoto: mail_notify)
   'mail_cc'     => 'info@justmemilano.com',       // copia di ogni email inviata
   'smtp_host'   => 'smtp.gmail.com',
   'smtp_port'   => 587,
   'smtp_secure' => 'tls',
   'smtp_user'   => 'emanuele@justmemilano.com',
   'smtp_pass'   => 'xxxx xxxx xxxx xxxx',         // la password per le app
   ```
4. Nel pannello premi **Email di prova**. Le email inviate compaiono in "Inviati" della casella del mittente, e `info@` ne riceve una copia.

Se nella console di amministrazione Google le "password per le app" sono disattivate, l'amministratore deve abilitarle, oppure configurare il servizio **SMTP relay** di Google Workspace.
Lasciando `smtp_host` vuoto si usa `mail()` del server, che su AWS di solito non consegna.

Altri parametri in `config.php`: `mail_from_name`, `mail_reply_to` (a chi rispondono i clienti, default il mittente) e i dati del locale `venue_*` (vedi `config.sample.php`). `mail_cc` mette in copia visibile (Cc) l'indirizzo indicato su tutte le email: conferme, rimborsi e avvisi.

**Anticipo.** Si imposta per giorno della settimana in `config.php` con `deposit_eur_by_weekday` (default: 15 € da domenica a giovedì, 20 € venerdì e sabato). Il vecchio parametro `deposit_eur` non è più usato.

## Transaction fee per CDS (Stripe Connect)

A ogni prenotazione il cliente paga anticipo + **transaction fee** in un solo pagamento. Stripe divide l'importo da solo: l'anticipo va sull'account Stripe di Justme, la fee sull'account Stripe di CDS. In caso di rimborso si restituisce solo l'anticipo: la fee resta a CDS.
La fee è indicata nel form prima del pagamento ("non rimborsabile"), nella pagina di pagamento Stripe, nell'email di conferma e in quella di rimborso.

Finché `connect_account` è vuoto il sistema funziona come prima (chiavi Justme, nessuna fee): la fee non può mai finire per errore sul conto Justme.

**Attivazione (una volta sola)**
1. **Stripe di CDS** → *Connect*: attiva la piattaforma. In *Connect → Impostazioni → OAuth* abilita OAuth per gli account Standard, aggiungi l'URI di reindirizzamento `https://justmemilano.com/booking/restaurant/connect.php` e copia il *client ID* (`ca_...`).
2. **Stripe di CDS** → *Sviluppatori → Chiavi API*: copia chiave segreta e pubblicabile.
3. **Stripe di CDS** → *Sviluppatori → Webhook* → aggiungi endpoint `https://justmemilano.com/booking/restaurant/webhook.php`, scegliendo **eventi degli account collegati**, con gli stessi eventi dell'altro webhook (`checkout.session.completed`, `checkout.session.expired`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `charge.refunded`). Copia la chiave di firma.
4. In `config.php` compila `connect_secret_key`, `connect_publishable_key`, `connect_client_id`, `connect_webhook_secret`. L’importo predefinito è **1 € a prenotazione** (`transaction_fee_eur`); in alternativa o in aggiunta c’è `transaction_fee_percent` (percentuale sull’anticipo).
5. Nel pannello compare il pulsante **Collega Stripe**: accedi con l'account Stripe **di Justme** e autorizza. La pagina finale mostra la riga `'connect_account' => 'acct_...'` da aggiungere in `config.php`. Da quel momento la fee è attiva.

Le chiavi Stripe di Justme e il vecchio webhook restano in `config.php`: servono come riserva e per gli eventi delle prenotazioni precedenti. Le commissioni di Stripe sul pagamento restano a carico dell'account Justme.

## Policy di prenotazione

Nel form, prima del pagamento, c'è il riquadro **Policy di prenotazione** con la casella obbligatoria "Ho letto e accetto". Il testo accettato viene salvato con la prenotazione e ripetuto nell'email di conferma.
- Cancellazione gratuita fino a **6 ore** prima dell'arrivo (`cancel_hours`), con rimborso dell'anticipo; dopo, o in caso di mancata presentazione, l'anticipo non è rimborsabile.
- Modifiche fino a **10 minuti** prima (`modify_minutes`), solo per aggiungere ospiti.
- La transaction fee non è rimborsabile.
- Cancellazioni e modifiche si fanno per telefono. Nel pannello, se rimborsi una prenotazione oltre il termine, compare un avviso "Fuori policy".

## Notifiche in tempo reale (relay WhatsApp / Codex)

Quando una prenotazione viene **pagata**, **modificata** (es. email corretta dal pannello) o **cancellata** (rimborsata, dal pannello, da Codex o dalla dashboard Stripe), il sistema invia una `POST` JSON a `events_url`:

```json
{ "id": "evt_…", "type": "booking.created | booking.updated | booking.cancelled | booking.test",
  "occurredAt": "2026-11-12T09:23:25Z", "venue": "Justme Milano",
  "booking": { "id": "bk_…", "date": "2026-11-20", "arrivalTime": "21:00", "firstName": "…", "guests": 4, "amountEur": 80, "feeEur": 1, … },
  "changes": { "email": { "from": "…", "to": "…" } },
  "day": { "date": "2026-11-20", "capacity": 80, "confirmedPax": 8, "remaining": 72 },
  "message": "🆕 *Nuova prenotazione*\nVenerdì 20 novembre 2026, ore 21:00\n…" }
```

- `message` è già pronto per WhatsApp: il relay può inoltrarlo così com'è.
- Firma: header `X-Justme-Signature: t=<unix>,v1=<hmac_sha256(events_secret, "<t>.<corpo>")>` (stesso schema di Stripe); con `events_bearer` arriva anche `Authorization: Bearer …`. Header `X-Justme-Event` con il tipo.
- Il relay deve rispondere 2xx. Altrimenti si riprova dopo 1, 5, 15, 60 minuti, 3 e 12 ore. Ogni evento parte una sola volta (stesso `id`).
- Nel pannello, **Notifica di prova** invia subito un evento `booking.test` e mostra l'esito.

Configurazione in `config.php`: `events_url`, `events_secret`, `events_bearer` (facoltativo). Dettagli per Codex in [mcp/CODEX.md](mcp/CODEX.md).

## 4. Pannello – /booking/restaurant/admin.php

Per ogni giorno puoi:
- aprire o chiudere le prenotazioni;
- impostare i posti (pax) disponibili;
- vedere i pax confermati, quelli in pagamento e quelli liberi;
- vedere la lista delle prenotazioni ordinate per orario, con telefono ed email, e fare il **rimborso**.
- segnare per ogni prenotazione **✓ Arrivato** o **✗ No show** (ritoccando si annulla): i riquadri mostrano i pax presentati sul totale e le prenotazioni rimborsate; i no show non contano come visite nella scheda Clienti;
- con **Sold out casuali** (sopra il calendario) segnare 2-3 orari a caso, preferendo le ore di punta, in tutte le serate aperte che non ne hanno già; gli orari con prenotazioni non vengono toccati;
- gli orari di arrivo vanno dalle 20:00 alle 22:30 ogni 15 minuti, più le **23:00** (`arrival_extra` in `config.php`);
- segnare come **sold out** singoli orari di arrivo (es. le 21:00): nel form restano visibili, barrati e non selezionabili. Sotto ogni orario vedi i pax già prenotati; *Riapri tutti* li rende di nuovo prenotabili. Se tutti gli orari di un giorno sono sold out, il giorno risulta completo nel calendario.

Il rimborso restituisce l'intero anticipo su Stripe e libera i posti. Anche un rimborso fatto dalla dashboard Stripe libera i posti, grazie al webhook.

## 5. MCP per Codex

Nella cartella `mcp/`, sul tuo PC, esegui `npm install` (serve Node 20+). Poi aggiungi in `~/.codex/config.toml`:

```toml
[mcp_servers.justme-book-restaurant]
command = "node"
args = ["/percorso/mcp/mcp.js"]
env = { JUSTME_API_URL = "https://justmemilano.com/booking/restaurant", JUSTME_ADMIN_TOKEN = "il-tuo-admin-token" }
```

Gli strumenti disponibili sono `get_calendar`, `get_day`, `set_day`, `list_bookings`, `get_booking`, `refund_booking`, `list_customers`, `campaign_stats`, `get_summary` (totali per i report) e `random_sold_out`. Il server MCP è anche online, senza installazione: `https://justmemilano.com/booking/restaurant/mcp.php` (Streamable HTTP, `Authorization: Bearer <admin_token>`). Configurazione di Codex e prompt pronto per report WhatsApp: [mcp/CODEX.md](mcp/CODEX.md); prompt di autoconfigurazione da incollare in Codex: [mcp/CODEX-SETUP.md](mcp/CODEX-SETUP.md).
Esempi di richieste: *"apri tutti i venerdì e sabati di dicembre con 60 posti"*, *"chi arriva sabato alle 21?"*, *"rimborsa Rossi del 14"*, *"quanti clienti abituali hanno dato il consenso?"*, *"quante prenotazioni ha portato la campagna newsletter-dicembre?"*.

## 6. Marketing – scheda Clienti

Ogni prenotazione pagata crea o aggiorna un **profilo cliente** (tabella `customers`, una riga per email): visite, coperti, anticipi pagati, prima e ultima visita, giorni preferiti, Paese del prefisso, lingua. I rimborsi ricalcolano i numeri. Le prenotazioni già presenti vengono importate automaticamente al primo avvio.

**Consenso (GDPR).** Nel form c'è una casella *facoltativa* per ricevere inviti, offerte e novità. Viene salvato il testo esatto accettato, la data e la prenotazione di provenienza. Solo chi ha il consenso può ricevere email promozionali; le email della prenotazione arrivano comunque.

> **Da fare:** il sito non ha ancora una pagina di informativa privacy. Pubblicala e imposta in `config.php`
> `'privacy_url' => 'https://justmemilano.com/privacy-policy/',` — il link compare sotto il form e il pannello smette di mostrare l'avviso.

**Segmenti** (scheda *Clienti* del pannello): Tutti, Clienti abituali, Da riconquistare, Turisti e stranieri, Gruppi, Weekend, Infrasettimanali. Le soglie si cambiano in `config.php`: `segment_regular_visits` (default 2), `segment_lapsed_days` (90), `segment_group_size` (6).

**Esportazione.** *Esporta per Mailchimp* (CSV con virgole, colonne Email, Nome, Cognome, Telefono, Lingua, Paese, Tags, Unsubscribe URL) ed *Esporta Excel* (punto e virgola, si apre direttamente). Con *Solo con consenso marketing* esporti solo chi può ricevere campagne.

**Campagne.** Nelle email, nei post o nelle storie usa il link della pagina di prenotazione con `?utm_campaign=nome`, per esempio
`https://justmemilano.com/booking/restaurant/?utm_campaign=natale-2026`. Il riquadro *Campagne* mostra per ogni nome quante prenotazioni, coperti e anticipi ha portato.

**Disiscrizione.** Ogni cliente ha un link personale `unsubscribe.php?t=…` (colonna *Unsubscribe URL* dell'esportazione): mettilo in fondo alle email promozionali. Dal pannello puoi anche revocare il consenso a mano; darlo al posto del cliente invece non è possibile.

## Passaggio da /prenotazioni/ a /booking/restaurant/

Le due cartelle usano lo stesso database, quindi durante il passaggio funzionano entrambe e nessuna prenotazione si perde.

1. Carica `booking/.htaccess` e `booking/restaurant/` (punto 1 dell'installazione). Copia `config.php` da `httpdocs/prenotazioni/` a `httpdocs/booking/restaurant/`.
2. Verifica il punto 3 dell'installazione e controlla che nel nuovo pannello compaiano le prenotazioni già fatte.
3. **Stripe**: cambia l'URL del webhook in `https://justmemilano.com/booking/restaurant/webhook.php`. Il signing secret resta lo stesso.
4. **WordPress**: nella pagina metti l'iframe con `src="/booking/restaurant/widget.php?lang=en&transparent&nologo"`.
5. **Codex**: `JUSTME_API_URL = "https://justmemilano.com/booking/restaurant"`.
6. Dopo almeno un'ora (i pagamenti già avviati scadono in 30 minuti) elimina `httpdocs/prenotazioni/`.

## Deploy automatico (GitHub Actions)

A ogni push su `main` che modifica `httpdocs/`, il workflow `.github/workflows/deploy.yml`:
1. controlla la sintassi di tutti i file PHP e si ferma se trova errori, senza toccare il sito;
2. carica via FTP **solo i file cambiati** in `httpdocs/booking/` del server. Non tocca mai `config.php` né i dati;
3. verifica che `api.php?action=health` risponda `"ok":true`.

**Da configurare una sola volta** (GitHub → repository → Settings → Secrets and variables → Actions → New repository secret):

| segreto | valore |
|---|---|
| `FTP_SERVER` | host FTP, es. `justmemilano.com` |
| `FTP_USERNAME` | utente FTP di Plesk (Siti web e domini → Accesso FTP) |
| `FTP_PASSWORD` | password di quell'utente |

Conviene creare in Plesk un **utente FTP dedicato** con cartella home `httpdocs/booking`. In quel caso imposta la variabile `FTP_SERVER_DIR` = `./` (scheda Variables): se la password finisse nelle mani sbagliate, quell'utente vede solo quella cartella.

L'esito di ogni deploy è nella scheda **Actions** del repository. Per ripetere un deploy a mano usa **Run workflow**.
Il caricamento usa **lftp** con connessione cifrata (FTPS), compatibile con il server FTP di Plesk. Se il deploy si ferma con un errore di certificato, l'host FTP non corrisponde al certificato del server. In quel caso usa come `FTP_SERVER` l'hostname del server Plesk oppure, in alternativa, crea la variabile `FTP_VERIFY_CERT` = `no`.

## Aggiornare una versione già installata

Ricarica tutti i file di `booking/restaurant/` **tranne `config.php`**. Il database si aggiorna da solo e le prenotazioni restano.

## Note di funzionamento

- Mentre il cliente paga, i posti restano bloccati per 30 minuti; se torna indietro o la sessione scade, si liberano.
- Il controllo dei posti è atomico: non c'è overbooking nemmeno con richieste simultanee.
- Dopo l'orario `same_day_cutoff` (default 18:00) non si prenota più per la sera stessa.
- Per il backup basta copiare il file `justme-*.sqlite` dalla cartella `prenotazioni-data`.
- Se `/booking/` o `/booking/restaurant/` mostrano 403 invece della pagina WordPress, controlla che i due `.htaccess` siano stati caricati. Sono file nascosti: in Plesk attiva "mostra file nascosti".

## Link di pagamento (`/booking/payments/`)

Per incassare importi liberi (eventi, tavoli, caparre) si invia al cliente un link:

- `https://justmemilano.com/booking/payments/200` → pagamento di 200 €
- `https://justmemilano.com/booking/payments/account01/200` → come sopra, con il nickname di chi ha emesso il link (`account01`)

L'importo è in euro interi, da `payments_min_eur` (15) in su; `payments_max_eur` è 0, cioè senza limite (Stripe accetta fino a 999.999 € per pagamento). Il cliente compila nome, cognome, email, telefono con prefisso e data dell'evento (tutti obbligatori), paga con Stripe e riceve un'email di riepilogo; il locale riceve un avviso (`payments_notify`, altrimenti `mail_notify`).

Nel pannello, scheda **Pagamenti**: elenco dei pagamenti incassati e rimborsati, ricerca, totali, pulsante **Rimborsa** e un generatore di link (importo + nickname).

I pagamenti usano lo stesso account Stripe delle prenotazioni e lo stesso webhook. A ogni pagamento si aggiunge la transaction fee per CDS (`payments_fee_eur`, 1 €): la paga il cliente, richiede Stripe Connect e non viene restituita con il rimborso.

File: `httpdocs/booking/payments/index.php` (pagina), `restaurant/lib/payments.php` (logica), azioni API `create_payment`, `payment_status`, `admin_payments`, `admin_payment_refund`.


## Locale senza ristorante: solo link di pagamento (Justme Garda Lake)

Lo stesso sistema può servire un locale che non ha il ristorante: con `'restaurant_enabled' => false` restano attivi solo i link di pagamento.

- Pannello `https://justmegardalake.com/booking/payments/admin/` (il vecchio indirizzo `booking/restaurant/admin.php` porta lì): una sola scheda, **Pagamenti** (elenco, creazione dei link, rimborsi, email di prova).
- Link: `https://justmegardalake.com/booking/payments/<importo>` oppure `.../<nickname>/<importo>`.
- Widget del ristorante, azioni di prenotazione dell'API e MCP rispondono "non disponibile".
- Aspetto: `'theme' => 'light'` (bianco e nero) per pagina di pagamento ed email; `logo`, `logo_panel`, `share_image` scelgono le immagini del locale.
- Webhook Stripe: `https://justmegardalake.com/booking/payments/webhook`.
- Configurazione: copia `config.gardalake.sample.php` come `config.php` sul server di quel dominio e compila codice del pannello, chiavi Stripe, webhook e posta.
- Pubblicazione: il lavoro `gardalake` del flusso di deploy carica gli stessi file su justmegardalake.com (secrets `GARDA_FTP_SERVER`, `GARDA_FTP_USERNAME`, `GARDA_FTP_PASSWORD` di questo repository).

## Configurazione: un solo file per dominio

Le impostazioni stanno nel `config.php` della **cartella principale del sito** (lo stesso del sito, repository
`justme-website`), diviso in sezioni: `prenotazioni`, `stripe`, `regole`, `email_prenotazioni`, `pagamenti`, `notifiche`.
Il server di posta è nella sezione `posta`, condivisa con il sito (un `smtp_*` dentro `email_prenotazioni` la sostituisce).
Un `config.php` in `booking/restaurant/` viene letto solo se nel file unico manca la sezione `prenotazioni`.

## Giornate speciali: anticipo diverso per data

L'anticipo a persona segue il giorno della settimana (`deposit_eur_by_weekday`), ma per singole date può cambiare:
- dal **pannello**: nella scheda della giornata, campo "Anticipo a persona – giornata speciale" (vuoto = tariffa normale);
- da **Codex**: `set_day` con `deposit_eur` (0 = tariffa normale);
- dal **config**, sezione `regole`: `'deposit_eur_by_date' => ['2027-08-14' => 200, '2027-08-15' => 200]`.
Se una data è impostata sia nel pannello sia nel config vale il pannello. Il cliente vede l'importo del giorno scelto; le
prenotazioni già pagate non cambiano.

## Prenotazioni online sospese (solo telefono)

`'online_booking' => false` (sezione `prenotazioni` del config unico) sospende le prenotazioni online: il widget mostra
l'invito a chiamare e `create_booking` risponde 403. Pannello, prenotazioni esistenti, link di pagamento e MCP restano attivi.

## Link di pagamento: commissione fissa o percentuale, aggiunta al cliente o a carico del locale

Sezione `pagamenti` del config unico (serve Stripe Connect attivo):
- `payments_fee_eur`: quota fissa per CDS su ogni pagamento (0 = nessuna);
- `payments_fee_percent`: percentuale sull'importo, che si somma alla quota fissa (0 = nessuna);
- `payments_fee_absorbed`: `false` = la commissione è aggiunta al conto del cliente (riga "Transaction fee");
  `true` = il cliente paga solo l'importo e Stripe gira la commissione a CDS trattenendola dall'incasso del locale.
La commissione non supera mai metà dell'importo e non viene restituita in caso di rimborso. Nel database: `fee_cents` è la
quota pagata in più dal cliente, `absorbed_fee_cents` quella trattenuta al locale (una delle due è sempre 0). La commissione a carico del
locale non compare in nessuna pagina, email, pannello o risposta dell'API: resta solo nel database e su Stripe.
