# club-website

Motore comune dei siti dei locali (discoteche, ristoranti, club) e del modulo di prenotazione e link di pagamento.
Non contiene nomi, testi, immagini o colori di nessun locale: quelli stanno nel repository di ogni **marchio**
(es. `pineta-website`, `justme-website`), che include una copia di questo motore nella cartella `core/`.

```
site/        motore del sito: pagine, lingue IT/EN, eventi, moduli di contatto, consensi, SEO, API
booking/     modulo prenotazioni del ristorante e link di pagamento (Stripe, Stripe Connect, pannello, email)
codex-mcp/   connettore MCP per Codex (prenotazioni)
tools/       assemble.sh (compone il sito da pubblicare), sync.sh (porta il motore in un marchio),
             build_media.py, build_pattern.py, config/migrate.php (config.php unico sul server), golive/
workflows/   workflow GitHub Actions uguali per tutti i marchi: deploy, config, golive
docs/        documentazione: sito.md (motore del sito), prenotazioni.md (modulo prenotazioni e pagamenti)
VERSION      versione del motore
```

## Come è fatto il repository di un marchio

```
venues.json            elenco dei locali: id, dominio, prefisso dei secrets FTP, live, booking
public/                solo i file del marchio, sovrapposti al motore al momento della pubblicazione
  venues/brand.php       nome del marchio, locali, caratteri
  venues/<id>/           scheda, testi, immagini, eventi iniziali; webroot/ = file da mettere nella radice di quel dominio
  brand/brand.css        regole di stile del marchio (caricate dopo lo stile comune)
  brand/fonts/           file dei caratteri
  booking/…              loghi e immagine di condivisione del modulo prenotazioni
config/                voci non riservate del config.php sul server (add-<id>.php, booking-<id>.php) e STEP
core/                  copia del motore: NON si modifica lì
tools/                 materiali del marchio (logo originale, passi di messa in linea, stato del setup)
.github/workflows/     copiati da workflows/ di questo repository
```

`config.php` (token, posta, Stripe) esiste solo sui server: non è in nessun repository.

## Aggiornare il motore in un marchio

1. Si corregge o si aggiunge qui, si aggiorna `VERSION`, commit.
2. `sh tools/sync.sh ../<repository-del-marchio>` copia `site/`, `booking/`, `tools/` in `core/`, i workflow in
   `.github/workflows/` e scrive `core/VERSION` e `core/MANIFEST`.
3. Commit e push nel repository del marchio: la pubblicazione parte da sola per i locali con `"live": true`.

Così ogni marchio resta su una versione precisa: una novità si prova su un marchio e poi si porta agli altri.
Il workflow di pubblicazione rifiuta un `core/` modificato a mano (controllo su `MANIFEST`).

## Nomi interni rimasti dal primo sito

Per non rompere dati e collegamenti esistenti restano alcuni nomi storici, invisibili al pubblico: prefisso `JM_` nel codice,
`jm_consent` nel browser, messaggi `justme-booking:*` tra widget e pagina, file `justme-*.sqlite` del database delle
prenotazioni, intestazioni `X-Justme-*` delle notifiche verso Codex. I testi delle email del ristorante citano ancora
"Justme": vanno resi configurabili prima di usare il ristorante in un altro marchio (i link di pagamento sono già neutri).
