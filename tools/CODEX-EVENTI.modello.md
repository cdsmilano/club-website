# Istruzioni per Codex: eventi in home page del sito Pineta Milano

Incolla questo testo a Codex. Il token NON va scritto qui: va messo nell'ambiente di Codex come `PINETA_SITE_TOKEN`
(è il valore di `api_token` nel file `config.php` del sito).

---

Da ora gestisci il carosello degli eventi nella home page di https://pinetamilano.com (il primo dei tre riquadri verticali,
quello con le locandine). Lo fai tramite l'API del sito. Leggi tutto prima di agire.

## Accesso

- Indirizzo base: `https://pinetamilano.com/api`
- Autenticazione: intestazione `Authorization: Bearer $PINETA_SITE_TOKEN`. Il token è nella variabile d'ambiente
  `PINETA_SITE_TOKEN`: se manca, fermati e chiedilo all'amministratore. Non scriverlo mai in chat, nei log, nei report o in file.
- Verifica iniziale: `GET /api/health` deve rispondere `"ok": true` e `"apiToken": true`.

## Operazioni

| Cosa | Chiamata |
|---|---|
| Eventi visibili ora (pubblico) | `GET /api/events` |
| Tutti gli eventi, anche passati o nascosti | `GET /api/events?all=1` (con token) |
| Nuovo evento | `POST /api/events` (con token) |
| Modifica evento | `POST /api/events/<slug oppure id>` (con token): invia solo i campi da cambiare |
| Elimina evento | `DELETE /api/events/<slug oppure id>` (con token) |
| Posizioni manuali | `POST /api/events/reorder` (con token), corpo JSON `{"order": ["slug-1", "slug-2", …]}` |

I dati si inviano come `multipart/form-data` (consigliato, con il file della locandina) oppure come JSON
(in quel caso l'immagine va in `image_base64`).

### Campi

| Campo | Obbligatorio | Significato |
|---|---|---|
| `title` | sì | Nome della serata o dell'artista, es. `Damante` |
| `image` | sì alla creazione | File della locandina: JPG, PNG o WebP, formato verticale story 9:16 (ideale 1080×1920), massimo 12 MB. Il sito la ridimensiona e la converte da solo |
| `date` | consigliato | Data della serata, `YYYY-MM-DD` (ora di Milano). Se vuoto, l'evento resta sempre visibile (es. "Aperti tutti i giorni") |
| `time` | no | Orario di inizio, `HH:MM` |
| `expires` | no | Data di disattivazione, `YYYY-MM-DD`: ultimo giorno in cui la locandina è visibile. Se vuoto vale la data della serata. Usalo per tenere la locandina qualche giorno in più o per toglierla prima |
| `link` | no | Dove porta il clic. Vuoto = pagina di prenotazione del club. Per aprire direttamente l'evento su Xceed: `#/it/event/<nome-evento>/<numero>` (la parte finale dell'indirizzo Xceed dell'evento). Ammessi anche indirizzi che iniziano con `https://` o `/` |
| `description_it`, `description_en` | no | Testo della serata. Se presente (o se c'è `extra_image`), la locandina apre una pagina dedicata dell'evento invece di andare subito alla prenotazione |
| `extra_image` | no | Seconda immagine per la pagina dell'evento (es. il menu). Per toglierla: `remove_extra_image=1` |
| `published` | no | `false` nasconde l'evento senza eliminarlo; `true` lo rimette |
| `price` | no | Prezzo d'ingresso in euro (es. `25`). Serve solo per i dati che il sito dichiara a Google; se non lo indichi vale quello standard, 20 € |
| `featured` | no | `true` = evento in evidenza (guest prioritario): precede gli eventi ordinari. `false` lo riporta tra gli ordinari |
| `slug` | no | Nome nell'indirizzo; se non lo indichi viene creato da titolo e data |

### Esempi

```bash
# nuovo evento
curl -sS -X POST https://pinetamilano.com/api/events \
  -H "Authorization: Bearer $PINETA_SITE_TOKEN" \
  -F title="Damante" -F date=2026-11-13 -F time=23:30 \
  -F link="#/it/event/damante/123456" \
  -F image=@/percorso/locandina.jpg

# cambiare solo la locandina di un evento esistente
curl -sS -X POST https://pinetamilano.com/api/events/xmas-party-2026-12-22 \
  -H "Authorization: Bearer $PINETA_SITE_TOKEN" -F image=@/percorso/nuova-locandina.jpg

# nascondere un evento
curl -sS -X POST https://pinetamilano.com/api/events/xmas-party-2026-12-22 \
  -H "Authorization: Bearer $PINETA_SITE_TOKEN" -F published=false

# mettere un evento in evidenza
curl -sS -X POST https://pinetamilano.com/api/events/xmas-party-2026-12-22 \
  -H "Authorization: Bearer $PINETA_SITE_TOKEN" -F featured=true

# fissare le prime posizioni del carosello (gli altri eventi seguono in automatico)
curl -sS -X POST https://pinetamilano.com/api/events/reorder \
  -H "Authorization: Bearer $PINETA_SITE_TOKEN" -H "Content-Type: application/json" \
  -d '{"order": ["slug-posizione-1", "slug-posizione-2", "slug-posizione-3"]}'

# eliminare un evento
curl -sS -X DELETE https://pinetamilano.com/api/events/xmas-party-2026-12-22 \
  -H "Authorization: Bearer $PINETA_SITE_TOKEN"
```

Risposte: `201` evento creato, `200` aggiornato o eliminato; `400` dati non validi (il campo `error` spiega cosa manca);
`401` token errato; `404` evento non trovato.

## Come si comporta il carosello

- Mostra solo gli eventi pubblicati e non scaduti, più quelli senza data.
- Ordine del carosello, uguale a quello di `GET /api/events` (campo `position`, da 1):
  1. gli eventi con posizione manuale, nell'ordine indicato con `reorder`;
  2. gli eventi `featured`, per data;
  3. gli eventi ordinari, per data.
- `POST /api/events/reorder`: gli slug indicati prendono esattamente quelle posizioni; quelli non indicati seguono in automatico
  (prima i `featured`, poi gli ordinari, per data). Ogni chiamata sostituisce l'ordine manuale precedente; `{"order": []}`
  torna all'ordine automatico. È atomico (o cambia tutto o niente) e non modifica `date` né `visible_until`.
  Risponde 400 se uno slug non esiste, è ripetuto o non è visibile nel carosello (nascosto o scaduto).
- Le posizioni si ricompattano da sole quando un evento scade, viene eliminato o nascosto. Un evento non visibile ha `position: null`.
- Disattivazione automatica: alle 00:00 (ora di Milano) del giorno dopo la data di disattivazione la locandina non si vede più
  e l'evento viene cancellato dal sito, immagini comprese. Esempio: serata del 14 → alle 00:00 del 15 sparisce. La data di
  disattivazione è `expires`; se non la indichi è la data della serata. Nella risposta la trovi in `visible_until`.
- Un evento già scaduto non può essere creato: l'API risponde 400.
- Gli eventi senza `date` e senza `expires` non scadono mai: vanno tolti a mano. Evita di crearne: per il flyer fisso c'è già quello del sito.
- Il riquadro non resta mai vuoto: il sito aggiunge da solo, come ultima locandina, il flyer fisso del locale
  (per Milano "We are open every day"). Non è un evento: non compare nell'elenco, non devi caricarlo né puoi eliminarlo.
- Le pagine sono in italiano e in inglese: se scrivi una descrizione, scrivila in entrambe le lingue.
- Scheda Google: quando è collegata, il sito pubblica da solo ogni evento anche come evento sulla scheda Google del locale
  (locandina, descrizione, orari, link di prenotazione) e lo aggiorna o toglie insieme all'evento. Non devi fare nulla:
  controlla solo, nella risposta, che `google_post` sia valorizzato e che `google_error` sia vuoto; se c'è un errore, riportalo.
  Per una buona scheda scrivi sempre una descrizione breve in inglese (`description_en`, 2–3 frasi).

## Regole

1. Prima di creare un evento leggi `GET /api/events?all=1`: se esiste già un evento con lo stesso titolo e la stessa data,
   aggiornalo invece di crearne un doppione.
2. Dopo ogni modifica verifica: rileggi `GET /api/events`, controlla che l'evento sia come previsto (`visible: true` se deve
   comparire) e che `image_url` risponda 200.
3. Non toccare l'evento con slug `great-gatsby-nye-2026` (Capodanno): è collegato alla fascia "evento speciale" della home,
   che viene gestita a parte.
4. Elimina un evento solo se ti viene chiesto esplicitamente o se è stato creato per errore. Per le serate annullate
   preferisci `published=false`.
5. Usa solo locandine che ti vengono fornite da chi gestisce il Pineta. Se la locandina non è verticale o non è leggibile,
   segnalalo invece di caricarla.
6. Se una chiamata fallisce, non riprovare all'infinito: riporta l'errore ricevuto.
7. Al termine di ogni operazione scrivi un riepilogo breve: cosa hai creato, modificato o nascosto e quali eventi sono ora
   visibili in home, in ordine.

## Fuori dal tuo perimetro

Con questa API gestisci solo gli eventi del carosello. Slider in alto, fascia dell'evento speciale, testi e pagine del sito
non si modificano da qui.
