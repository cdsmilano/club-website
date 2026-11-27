<?php
declare(strict_types=1);
define('JM_APP', true);
require __DIR__ . '/lib/bootstrap.php';
try { $ancestors = (string) cfg('frame_ancestors'); $off = !restaurant_enabled(); } catch (Throwable $e) { $ancestors = "'self'"; $off = false; }
if ($off) { http_response_code(404); exit('Not found'); }
header('Content-Security-Policy: frame-ancestors ' . preg_replace('/[^\w\s\'\-:.\/*]/', '', $ancestors));
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-cache');
$lang = lang_of($_GET['lang'] ?? 'it');
?><!doctype html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $lang === 'en' ? 'Book a table' : 'Prenota un tavolo' ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="vendor/intl-tel-input/css/intlTelInput.min.css">
<style>
  /* ====== Palette di justmemilano.com ======
     nero #000 · pannelli #141618 · oro #9F8A6B / #B88D62 · testo bianco · Montserrat */
  :root {
    --bg: #000000;
    --surface: #141618;
    --text: #ffffff;
    --muted: rgba(255, 255, 255, .6);
    --faint: rgba(255, 255, 255, .22);
    --line: rgba(255, 255, 255, .14);
    --field-line: rgba(255, 255, 255, .28);
    --field-bg: transparent;
    --accent: #9f8a6b;
    --accent-hover: #b88d62;
    --accent-soft: rgba(159, 138, 107, .3);
    --accent-ink: #ffffff;
    --danger: #e8837c;
    --ok: #9f8a6b;
    --radius: 2px;
    --menu-bg: #141618;
    --font: 'Montserrat', system-ui, -apple-system, sans-serif;
  }
  /* ?theme=light per sezioni chiare */
  :root[data-theme="light"] {
    --bg: #ffffff; --surface: #ffffff; --text: #141618;
    --muted: #6b6760; --faint: #c4c0b9; --line: #e4e0d9; --field-line: #cfcac2;
    --accent-soft: rgba(159, 138, 107, .18); --danger: #b3261e; --menu-bg: #ffffff;
  }
  /* ?transparent: lascia vedere lo sfondo della pagina (es. texture di /booking/restaurant/) */
  :root[data-transparent] { --bg: transparent; --surface: rgba(16, 18, 19, .82); --field-bg: rgba(0, 0, 0, .35); }
  :root[data-transparent][data-theme="light"] { --surface: rgba(255, 255, 255, .9); --field-bg: #fff; }

  * { box-sizing: border-box; }
  html, body { margin: 0; background: var(--bg); color: var(--text); font-family: var(--font); font-weight: 400; font-size: 15px; -webkit-font-smoothing: antialiased; }
  .wrap { max-width: 560px; margin: 0 auto; padding: 24px 16px 28px; }
  .logo { display: block; width: 140px; height: auto; margin: 4px auto 22px; }
  h1 { font-weight: 600; font-size: 26px; letter-spacing: .06em; text-transform: uppercase; margin: 0 0 8px; text-align: center; }
  .sub { text-align: center; color: var(--muted); font-size: 13px; font-weight: 300; letter-spacing: .03em; margin: 0 0 22px; }
  .card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius); padding: 20px; -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px); }

  .cal-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
  .cal-title { font-size: 15px; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; }
  .nav { background: none; border: 1px solid var(--field-line); color: var(--text); width: 36px; height: 36px; border-radius: var(--radius); cursor: pointer; font-size: 16px; display: grid; place-items: center; transition: border-color .15s, color .15s; }
  .nav:hover:not(:disabled) { border-color: var(--accent); color: var(--accent); }
  .nav:disabled { opacity: .25; cursor: default; }
  .grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; }
  .dow { text-align: center; font-size: 10px; font-weight: 500; text-transform: uppercase; letter-spacing: .14em; color: var(--muted); padding: 4px 0 8px; }
  .day { aspect-ratio: 1; border: 1px solid transparent; background: none; color: var(--text); border-radius: var(--radius); font: 500 14px var(--font); cursor: pointer; position: relative; transition: background .15s, border-color .15s; }
  .day:hover:not(:disabled) { border-color: var(--accent); background: var(--accent-soft); }
  .day:disabled { color: var(--faint); cursor: default; }
  .day.today::after { content: ''; position: absolute; bottom: 5px; left: 50%; width: 4px; height: 4px; margin-left: -2px; border-radius: 50%; background: var(--accent); }
  .day.sel { background: var(--accent); border-color: var(--accent); color: var(--accent-ink); }
  .day.sel::after { background: var(--accent-ink); }
  .legend { display: flex; gap: 18px; justify-content: center; font-size: 11px; font-weight: 300; letter-spacing: .04em; color: var(--muted); margin-top: 12px; }
  .legend i { display: inline-block; width: 8px; height: 8px; margin-right: 6px; border: 1px solid var(--accent); }
  .legend i.off { border-color: var(--faint); }
  .cal-loading { opacity: .5; pointer-events: none; }

  form { margin-top: 20px; padding-top: 20px; border-top: 1px solid var(--line); display: none; }
  form.show { display: block; animation: fade .25s ease; }
  @keyframes fade { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }
  .chosen { font-size: 14px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; text-align: center; color: var(--accent); margin: 0 0 18px; }
  .row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
  label { display: block; font-size: 11px; font-weight: 500; color: var(--muted); margin: 0 0 6px; letter-spacing: .1em; text-transform: uppercase; }
  .field { margin-bottom: 14px; }
  input, select { width: 100%; height: 46px; padding: 0 12px; font: 400 15px var(--font); color: var(--text); background-color: var(--field-bg); border: 1px solid var(--field-line); border-radius: var(--radius); outline: none; transition: border-color .15s; }
  select { appearance: none; background-image: linear-gradient(45deg, transparent 50%, var(--accent) 50%), linear-gradient(135deg, var(--accent) 50%, transparent 50%); background-position: calc(100% - 18px) 20px, calc(100% - 13px) 20px; background-size: 5px 5px; background-repeat: no-repeat; }
  select option { color: #141618; }
  input:focus, select:focus { border-color: var(--accent); }
  /* orari di arrivo */
  .slots { display: grid; grid-template-columns: repeat(auto-fill, minmax(70px, 1fr)); gap: 6px; }
  .slot { height: 40px; border: 1px solid var(--field-line); background: var(--field-bg); color: var(--text); border-radius: var(--radius); font: 500 14px var(--font); cursor: pointer; font-variant-numeric: tabular-nums; transition: background .15s, border-color .15s; }
  .slot:hover { border-color: var(--accent); }
  .slot.sel { background: var(--accent); border-color: var(--accent); color: var(--accent-ink); }
  .slot:disabled { cursor: not-allowed; opacity: .45; border-style: dashed; line-height: 1.05; }
  .slot:disabled:hover { border-color: var(--field-line); }
  .slot:disabled .t { text-decoration: line-through; }
  .slot small { display: block; font-size: 9px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; }

  /* telefono con prefisso internazionale (intl-tel-input) */
  .iti { width: 100%; display: block; }
  .iti__flag { background-image: url("vendor/intl-tel-input/img/flags.png"); }
  @media (min-resolution: 2x) { .iti__flag { background-image: url("vendor/intl-tel-input/img/flags@2x.png"); } }
  .iti--separate-dial-code .iti__selected-flag,
  .iti--separate-dial-code.iti--allow-dropdown .iti__flag-container:hover .iti__selected-flag { background-color: var(--accent-soft); }
  .iti__selected-flag { border-radius: var(--radius) 0 0 var(--radius); outline: none; }
  .iti__selected-dial-code { color: var(--text); font-size: 15px; }
  .iti__arrow { border-top-color: var(--accent); }
  .iti__arrow--up { border-bottom-color: var(--accent); border-top-color: transparent; }
  .iti__dropdown-content { background-color: var(--menu-bg); color: var(--text); border: 1px solid var(--line); border-radius: var(--radius); max-height: 260px; box-shadow: 0 10px 30px rgba(0,0,0,.45); width: 300px; max-width: calc(100vw - 48px); scrollbar-color: var(--accent) var(--menu-bg); }
  .iti__country-list { background: transparent; color: var(--text); font-size: 14px; white-space: normal; }
  .iti--fullscreen-popup .iti__dropdown-content { width: auto; max-width: none; }
  .iti__country { padding: 8px 10px; }
  .iti__country.iti__highlight { background-color: var(--accent-soft); }
  .iti__dial-code { color: var(--muted); }
  .iti__divider { border-bottom-color: var(--line); }
  .iti__flag-box + .iti__country-name { margin-left: 2px; }
  /* nessun paese scelto: riquadro tratteggiato al posto della bandiera */
  .iti__selected-flag .iti__flag:is([class="iti__flag"], [class="iti__flag iti__"]) { display: none; }
  .iti__selected-flag .iti__flag:is([class="iti__flag"], [class="iti__flag iti__"]) + .iti__selected-dial-code::before {
    content: var(--iti-empty-label, "Prefisso"); color: var(--accent); font-size: 11px; font-weight: 600; letter-spacing: .1em; text-transform: uppercase;
  }
  .iti--separate-dial-code .iti__selected-flag:has(.iti__flag[class="iti__flag iti__"]) { background-color: var(--accent-soft); box-shadow: inset 0 0 0 1px var(--accent); }

  /* campi compilati in automatico dal browser: niente sfondo azzurro */
  input:-webkit-autofill, input:-webkit-autofill:hover, input:-webkit-autofill:focus {
    -webkit-text-fill-color: var(--text); caret-color: var(--text);
    -webkit-box-shadow: 0 0 0 1000px var(--surface) inset; transition: background-color 9999s ease-out 0s;
  }

  /* campi non compilati / non validi */
  .invalid input, input.invalid, .invalid select, .slots.invalid .slot { border-color: var(--danger); }
  .invalid label { color: var(--danger); }

  /* consenso marketing (facoltativo) */
  .consent { display: flex; gap: 12px; align-items: flex-start; margin: 4px 0 16px; cursor: pointer; text-transform: none; letter-spacing: 0; font-size: 13px; font-weight: 400; color: var(--muted); line-height: 1.5; }
  .consent input { appearance: none; -webkit-appearance: none; flex: none; width: 20px; height: 20px; padding: 0; margin: 1px 0 0; border: 1px solid var(--field-line); border-radius: var(--radius); background: var(--field-bg); cursor: pointer; display: grid; place-items: center; }
  .consent input:checked { background: var(--accent); border-color: var(--accent); }
  .consent input:checked::after { content: ''; width: 5px; height: 10px; border: solid var(--accent-ink); border-width: 0 2px 2px 0; transform: translateY(-1px) rotate(45deg); }
  .consent input:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
  .consent em { font-style: normal; color: var(--faint); }
  .consent.field { display: flex; margin-bottom: 10px; color: var(--ink); }
  .consent.field.invalid input { border-color: #e5484d; box-shadow: 0 0 0 1px #e5484d; }
  .policy { border: 1px solid var(--field-line); border-radius: var(--radius); padding: 14px 16px 6px; margin: 4px 0 12px; }
  .policy-title { margin: 0 0 8px; font-size: 10px; font-weight: 500; letter-spacing: .12em; text-transform: uppercase; color: var(--accent); }
  .policy ul { margin: 0; padding: 0 0 0 16px; color: var(--muted); font-size: 12.5px; font-weight: 300; line-height: 1.55; }
  .policy li { margin: 0 0 6px; }
  .privacy { font-size: 11px; font-weight: 300; color: var(--muted); margin: 6px 0 0; line-height: 1.5; text-align: center; }
  .privacy a { color: var(--accent); }

  .total { display: flex; justify-content: space-between; align-items: center; padding: 16px 0; border-top: 1px solid var(--line); margin-top: 6px; }
  .total span { font-size: 12px; font-weight: 500; letter-spacing: .1em; text-transform: uppercase; }
  .total small { color: var(--muted); font-size: 12px; font-weight: 300; display: block; margin-top: 3px; }
  .total strong { font-size: 26px; font-weight: 600; color: var(--accent); }
  .feenote { margin: -8px 0 14px; color: var(--muted); font-size: 12px; font-weight: 300; }
  .btn { display: grid; place-items: center; width: 100%; height: 50px; border: 1px solid var(--accent); border-radius: var(--radius); background: var(--accent); color: var(--accent-ink); font: 500 14px var(--font); letter-spacing: .1em; text-transform: uppercase; cursor: pointer; text-decoration: none; transition: background .15s, border-color .15s; }
  .btn:hover:not(:disabled) { background: var(--accent-hover); border-color: var(--accent-hover); }
  .btn:disabled { opacity: .6; cursor: wait; }
  .btn.ghost { background: var(--accent-soft); border-color: var(--accent-soft); color: var(--text); }
  .btn.ghost:hover { border-color: var(--accent); background: var(--accent-soft); }
  .mailhint { margin: 6px 0 0; font-size: 12.5px; color: var(--accent); }
  .mailhint button { background: none; border: 0; padding: 0; font: inherit; color: inherit; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; font-weight: 600; }
  .err { color: var(--danger); font-size: 13px; margin: 12px 0 0; min-height: 1em; text-align: center; }
  .note { font-size: 11px; font-weight: 300; color: var(--muted); margin: 10px 0 0; line-height: 1.5; text-align: center; letter-spacing: .03em; }

  #pay { display: none; padding: 16px; }
  #pay .back { background: none; border: 0; color: var(--muted); cursor: pointer; font: 500 11px var(--font); letter-spacing: .1em; text-transform: uppercase; padding: 0 0 14px; }
  #pay .back:hover { color: var(--accent); }
  #checkout { min-height: 360px; border-radius: var(--radius); overflow: hidden; }
  .result { text-align: center; padding: 22px 8px; }
  .result .icon { width: 56px; height: 56px; border: 1px solid; border-radius: 50%; display: grid; place-items: center; margin: 0 auto 16px; font-size: 24px; }
  .result.ok .icon { color: var(--ok); border-color: var(--ok); }
  .result.ko .icon { color: var(--danger); border-color: var(--danger); }
  .result h2 { font-size: 20px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; margin: 0 0 12px; }
  .result p { color: var(--muted); font-weight: 300; line-height: 1.7; margin: 0 0 6px; }
  .result p b { color: var(--text); font-weight: 500; }
  .result .btn { margin-top: 20px; }
  .hidden { display: none !important; }
  @media (max-width: 400px) { .logo { width: 110px; margin-bottom: 16px; } .row { grid-template-columns: 1fr; } .wrap { padding-top: 14px; } .card { padding: 16px; } h1 { font-size: 22px; } }
</style>
</head>
<body>
<div class="wrap">
  <img class="logo" id="logo" src="logo.png" alt="Justme Milano">
  <h1 data-t="title"></h1>
  <p class="sub" id="sub"></p>

  <div class="card" id="booking">
    <div class="cal-head">
      <button class="nav" id="prev" data-t-label="prevMonth">‹</button>
      <div class="cal-title" id="monthLabel"></div>
      <button class="nav" id="next" data-t-label="nextMonth">›</button>
    </div>
    <div class="grid" id="grid"></div>
    <div class="legend"><span><i></i><span data-t="available"></span></span><span><i class="off"></i><span data-t="unavailable"></span></span></div>

    <form id="form" novalidate>
      <p class="chosen" id="chosen"></p>
      <div class="field" id="slotsField"><label data-t="arrival"></label><div class="slots" id="slots" role="radiogroup"></div></div>
      <div class="field"><label for="guests" data-t="guests"></label><select id="guests"></select></div>
      <div class="row">
        <div class="field"><label for="firstName" data-t="firstName"></label><input id="firstName" autocomplete="given-name" required aria-required="true" maxlength="60"></div>
        <div class="field"><label for="lastName" data-t="lastName"></label><input id="lastName" autocomplete="family-name" required aria-required="true" maxlength="60"></div>
      </div>
      <div class="row">
        <div class="field"><label for="email">Email</label><input id="email" type="email" autocomplete="email" required aria-required="true" maxlength="120"><p class="mailhint" id="mailHint" hidden></p></div>
        <div class="field"><label for="phone" data-t="phone"></label><input id="phone" type="tel" autocomplete="tel" required aria-required="true" maxlength="20"></div>
      </div>
      <div class="policy" id="policyBox">
        <p class="policy-title" data-t="policyTitle"></p>
        <ul id="policyList"></ul>
      </div>
      <label class="consent field" id="policyField"><input type="checkbox" id="policy" required aria-required="true"><span data-t="policyAccept"></span></label>
      <label class="consent"><input type="checkbox" id="marketing"><span><span id="consentText"></span> <em data-t="optional"></em></span></label>
      <div class="total">
        <div><span data-t="toPay"></span><small id="calc"></small></div>
        <strong id="totalAmt"></strong>
      </div>
      <p class="feenote" id="feeNote" hidden></p>
      <button class="btn" id="submit" type="submit" data-t="submit"></button>
      <p class="err" id="err" role="alert"></p>
      <p class="note" data-t="secure"></p>
      <p class="privacy" id="privacy"></p>
    </form>
  </div>

  <div class="card" id="pay">
    <button class="back" id="back" data-t="back"></button>
    <div id="checkout"></div>
  </div>

  <div class="card hidden" id="result"></div>
</div>

<script src="vendor/intl-tel-input/js/intlTelInput.min.js"></script>
<script>
(() => {
  const qs = new URLSearchParams(location.search);
  const LANG = qs.get('lang') === 'en' ? 'en' : 'it';
  const view = { theme: qs.get('theme') === 'light' ? 'light' : '', transparent: qs.has('transparent'), nologo: qs.has('nologo') };
  if (view.theme) document.documentElement.dataset.theme = view.theme;
  if (view.transparent) document.documentElement.dataset.transparent = '';
  if (view.nologo) document.getElementById('logo').remove();

  const T = {
    it: {
      title: 'Prenota un tavolo', sub: (d) => `Anticipo di ${d} a persona, scalato dal conto`, subFrom: (d) => `Anticipo da ${d} a persona, scalato dal conto`,
      prevMonth: 'Mese precedente', nextMonth: 'Mese successivo', available: 'Disponibile', unavailable: 'Chiuso / completo',
      firstName: 'Nome', lastName: 'Cognome', phone: 'Telefono', guests: 'Numero di ospiti', arrival: 'Orario di arrivo',
      errTime: "Scegli un orario di arrivo", errPhone: 'Numero di telefono non valido per il paese selezionato',
      errPhoneEmpty: 'Inserisci il numero di telefono', errCountry: 'Seleziona il paese del prefisso telefonico', phonePh: '← Scegli', prefixLabel: 'Prefisso',
      person: 'persona', people: 'persone', toPay: 'Anticipo da pagare', toPayTotal: 'Totale da pagare', feeNote: (l) => `La ${l} è una commissione di prenotazione e non è rimborsabile; l'anticipo verrà scalato dal conto.`, submit: "Prenota e paga l'anticipo", wait: 'Attendere…',
      secure: 'Tutti i campi sono obbligatori. Pagamento sicuro con Stripe, riceverai la ricevuta via email.', back: '← Modifica prenotazione',
      didYouMean: 'Intendevi', policyTitle: 'Policy di prenotazione', policyAccept: 'Ho letto e accetto la policy di prenotazione', errPolicy: 'Per prenotare accetta la policy di prenotazione',
      optional: '(facoltativo)', privacy: (venue) => `I dati sono trattati da ${venue} per gestire la prenotazione.`, privacyLink: 'Informativa privacy',
      seatsLeft: (n) => `${n} posti disponibili`, full: 'Completo', na: 'Non disponibile', soldOut: 'Sold out',
      errName: 'Inserisci nome e cognome', errEmail: 'Inserisci un indirizzo email valido', errNet: 'Errore di rete, riprova',
      errStripe: 'Impossibile caricare il modulo di pagamento',
      checking: 'Verifica in corso…', checkingTxt: 'Stiamo confermando il pagamento.',
      thanks: (n) => `Grazie ${n}!`,
      confirmed: (d, g, a, e) => `La tua prenotazione per <b>${d}</b> per <b>${g}</b> è confermata.<br>Anticipo pagato: <b>${a}</b>. Ricevuta inviata a ${e}.`,
      at: 'alle',
      refunded: 'Prenotazione rimborsata', refundedTxt: 'Questa prenotazione risulta già rimborsata.',
      notDone: 'Pagamento non completato', expiredTxt: 'La sessione di pagamento è scaduta. Puoi riprovare.', failedTxt: 'Il pagamento non è andato a buon fine. Puoi riprovare.',
      processing: 'Pagamento in elaborazione', processingTxt: 'Riceverai una email appena il pagamento sarà confermato.',
      byPhone: 'Prenota per telefono', byPhoneTxt: 'Per prenotare un tavolo al ristorante chiamaci: ti aspettiamo.', call: (n) => `Chiama ${n}`,
      oops: 'Qualcosa è andato storto', again: 'Nuova prenotazione', almost: 'Quasi fatto', almostTxt: 'Completa il pagamento nella pagina sicura di Stripe.', goPay: 'Vai al pagamento',
      months: ['gennaio','febbraio','marzo','aprile','maggio','giugno','luglio','agosto','settembre','ottobre','novembre','dicembre'],
      dow: ['lun','mar','mer','gio','ven','sab','dom'], locale: 'it-IT',
    },
    en: {
      title: 'Book a table', sub: (d) => `${d} deposit per person, deducted from your bill`, subFrom: (d) => `Deposit from ${d} per person, deducted from your bill`,
      prevMonth: 'Previous month', nextMonth: 'Next month', available: 'Available', unavailable: 'Closed / full',
      firstName: 'First name', lastName: 'Last name', phone: 'Phone', guests: 'Number of guests', arrival: 'Arrival time',
      errTime: 'Please choose an arrival time', errPhone: 'Invalid phone number for the selected country',
      errPhoneEmpty: 'Please enter your phone number', errCountry: 'Please select your country calling code', phonePh: '← Choose', prefixLabel: 'Prefix',
      person: 'guest', people: 'guests', toPay: 'Deposit to pay', toPayTotal: 'Total to pay', feeNote: (l) => `The ${l} is a booking fee and is non-refundable; the deposit will be deducted from your bill.`, submit: 'Book and pay deposit', wait: 'Please wait…',
      secure: 'All fields are required. Secure payment by Stripe, you will receive a receipt by email.', back: '← Edit booking',
      didYouMean: 'Did you mean', policyTitle: 'Booking policy', policyAccept: 'I have read and accept the booking policy', errPolicy: 'Please accept the booking policy to continue',
      optional: '(optional)', privacy: (venue) => `Your data is processed by ${venue} to manage your booking.`, privacyLink: 'Privacy policy',
      seatsLeft: (n) => `${n} seats available`, full: 'Fully booked', na: 'Not available', soldOut: 'Sold out',
      errName: 'Please enter your first and last name', errEmail: 'Please enter a valid email address', errNet: 'Network error, please try again',
      errStripe: 'Could not load the payment form',
      checking: 'Checking…', checkingTxt: 'We are confirming your payment.',
      thanks: (n) => `Thank you ${n}!`,
      confirmed: (d, g, a, e) => `Your booking for <b>${d}</b> for <b>${g}</b> is confirmed.<br>Deposit paid: <b>${a}</b>. Receipt sent to ${e}.`,
      at: 'at',
      refunded: 'Booking refunded', refundedTxt: 'This booking has already been refunded.',
      notDone: 'Payment not completed', expiredTxt: 'The payment session has expired. Please try again.', failedTxt: 'The payment did not go through. Please try again.',
      processing: 'Payment processing', processingTxt: 'You will receive an email as soon as the payment is confirmed.',
      byPhone: 'Book by phone', byPhoneTxt: 'To book a table at the restaurant, please call us: we look forward to welcoming you.', call: (n) => `Call ${n}`,
      oops: 'Something went wrong', again: 'New booking', almost: 'Almost done', almostTxt: 'Complete the payment on the secure Stripe page.', goPay: 'Go to payment',
      months: ['January','February','March','April','May','June','July','August','September','October','November','December'],
      dow: ['mon','tue','wed','thu','fri','sat','sun'], locale: 'en-GB',
    },
  }[LANG];

  document.querySelectorAll('[data-t]').forEach((el) => (el.textContent = T[el.dataset.t]));
  document.querySelectorAll('[data-t-label]').forEach((el) => el.setAttribute('aria-label', T[el.dataset.tLabel]));

  const $ = (id) => document.getElementById(id);
  const eur = (n) => new Intl.NumberFormat(T.locale, { style: 'currency', currency: 'EUR', maximumFractionDigits: n % 1 ? 2 : 0 }).format(n);
  const longDate = (d) => new Intl.DateTimeFormat(T.locale, { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' }).format(new Date(d + 'T12:00:00Z'));
  const ppl = (n) => `${n} ${n > 1 ? T.people : T.person}`;
  const pad = (n) => String(n).padStart(2, '0');
  const iso = (y, m, d) => `${y}-${pad(m + 1)}-${pad(d)}`;
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // altezza automatica dell'iframe
  const postHeight = () => parent !== window && parent.postMessage({ type: 'justme-booking:height', height: document.documentElement.scrollHeight }, '*');
  new ResizeObserver(postHeight).observe(document.body);

  // Porta in vista il prossimo punto da compilare. Dentro l'iframe la pagina che scorre è quella che ospita il widget:
  // le si comunica la posizione dell'elemento (dopo aver aggiornato l'altezza); aperto da solo, scorre il widget.
  // Si scorre solo se l'elemento non è già ben visibile, così su schermi grandi non ci sono salti inutili.
  function reveal(el, force = false) {
    if (!el) return;
    setTimeout(() => {
      const top = el.getBoundingClientRect().top;
      if (parent !== window) { postHeight(); parent.postMessage({ type: 'justme-booking:scroll', top: Math.max(0, Math.round(top)), height: Math.round(el.getBoundingClientRect().height), force }, '*'); }
      else {
        const r = el.getBoundingClientRect();
        if (force || r.top < 0 || r.bottom > innerHeight) window.scrollTo({ top: Math.max(0, scrollY + r.top - 12), behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
      }
    }, 60);
  }

  let cfg, cal, selected = null, slot = null, avail = {}, current = null, embedded = null, iti = null;

  // Avvisa la pagina che ospita il widget (per Google Tag Manager): 'begin_checkout' quando si apre il pagamento,
  // 'purchase' quando la prenotazione è pagata. Nessun dato personale: solo data, orario, ospiti e importi.
  function notifyParent(name, b) {
    if (parent === window) return;
    if (name === 'purchase') {
      try { if (sessionStorage.getItem('jm_tracked_' + b.id)) return; sessionStorage.setItem('jm_tracked_' + b.id, '1'); } catch {}
    }
    parent.postMessage({ type: 'justme-booking:event', name, booking: b }, location.origin);
  }

  // ---- telefono con bandierina e prefisso internazionale ----
  function initPhone() {
    if (!window.intlTelInput) return;
    let localizedCountries;
    try {
      const names = new Intl.DisplayNames([T.locale], { type: 'region' });
      localizedCountries = {};
      for (const c of window.intlTelInputGlobals.getCountryData()) {
        try { localizedCountries[c.iso2] = names.of(c.iso2.toUpperCase()); } catch {}
      }
    } catch {}
    iti = window.intlTelInput($('phone'), {
      initialCountry: '',                       // nessun paese preselezionato: lo sceglie il cliente
      preferredCountries: cfg.phoneCountries || ['it', 'gb', 'us', 'fr', 'de'],
      separateDialCode: true,
      autoPlaceholder: 'polite',
      localizedCountries,
      utilsScript: 'vendor/intl-tel-input/js/utils.js',
    });
    // la libreria preseleziona comunque il primo paese: lo azzeriamo, il cliente deve sceglierlo
    document.documentElement.style.setProperty('--iti-empty-label', JSON.stringify(T.prefixLabel));
    iti.defaultCountry = '';
    iti.setCountry('');
    $('phone').addEventListener('open:countrydropdown', () => setTimeout(postHeight, 0));
    const ph = () => { if (!iti.getSelectedCountryData().iso2) $('phone').placeholder = T.phonePh; };
    let autoOpened = false;
    $('phone').addEventListener('focus', () => {
      if (autoOpened || iti.getSelectedCountryData().iso2) return;
      autoOpened = true;   // una sola volta: se il cliente chiude la lista non gliela riapriamo
      setTimeout(() => document.querySelector('.iti__selected-flag')?.click(), 0);
    });
    ph();
    iti.promise?.then(ph);   // dopo il caricamento di utils.js la libreria riscrive il placeholder
    $('phone').addEventListener('countrychange', () => { ph(); clearInvalid($('phone')); });
  }

  /** Campagna di provenienza: ?utm_campaign= o ?src= sull'indirizzo della pagina (anche quella che contiene l'iframe) */
  function campaignSource() {
    const pick = (search) => {
      const p = new URLSearchParams(search || '');
      return p.get('utm_campaign') || p.get('src') || p.get('utm_source') || '';
    };
    let src = pick(location.search);
    if (!src) { try { src = pick(new URL(document.referrer).search); } catch {} }
    if (!src) { try { src = pick(window.parent.location.search); } catch {} }
    return src.toLowerCase().replace(/[^a-z0-9_.-]/g, '').slice(0, 60);
  }

  /** { value: '+39...' } oppure { error: chiave del messaggio } */
  function readPhone() {
    const raw = $('phone').value.trim();
    if (!iti) return raw ? { value: raw.replace(/[\s().-]/g, '') } : { error: 'errPhoneEmpty' };
    const country = iti.getSelectedCountryData();
    if (!country.iso2) return { error: raw.startsWith('+') ? 'errPhone' : 'errCountry' };
    if (!raw) return { error: 'errPhoneEmpty' };
    if (window.intlTelInputUtils) return iti.isValidNumber() ? { value: iti.getNumber() } : { error: 'errPhone' };
    const digits = raw.replace(/\D/g, '');
    return digits.length >= 6 ? { value: '+' + country.dialCode + digits } : { error: 'errPhone' };
  }

  // evidenzia il campo da correggere
  const fieldOf = (el) => el.closest('.field') || el;
  // Domini email scritti male più comuni (gamil.com, hotmial.it, …): propone la correzione con un tocco
  const MAIL_DOMAINS = ['gmail.com', 'hotmail.com', 'hotmail.it', 'outlook.com', 'outlook.it', 'yahoo.com', 'yahoo.it', 'icloud.com', 'libero.it', 'live.com', 'live.it', 'virgilio.it', 'tiscali.it', 'alice.it', 'fastwebnet.it', 'me.com', 'msn.com', 'aol.com', 'proton.me', 'protonmail.com'];
  function editDistance(a, b) {
    const d = Array.from({ length: a.length + 1 }, (_, i) => [i, ...Array(b.length).fill(0)]);
    for (let j = 1; j <= b.length; j++) d[0][j] = j;
    for (let i = 1; i <= a.length; i++) for (let j = 1; j <= b.length; j++) {
      d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
      if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) d[i][j] = Math.min(d[i][j], d[i - 2][j - 2] + 1);
    }
    return d[a.length][b.length];
  }
  function mailSuggestion(v) {
    const m = /^([^@\s]+)@([^@\s]+\.[a-z]{2,})$/i.exec(v.trim());
    if (!m) return null;
    const dom = m[2].toLowerCase();
    if (MAIL_DOMAINS.includes(dom)) return null;
    let best = null, bestD = 3;
    for (const d of MAIL_DOMAINS) { const x = editDistance(dom, d); if (x < bestD) { bestD = x; best = d; } }
    return best && bestD <= 2 ? `${m[1]}@${best}` : null;
  }
  function checkMail() {
    const s = mailSuggestion($('email').value);
    const h = $('mailHint');
    h.hidden = !s;
    if (!s) return;
    h.replaceChildren(`${T.didYouMean} `, Object.assign(document.createElement('button'), {
      type: 'button', textContent: s,
      onclick: () => { $('email').value = s; h.hidden = true; clearInvalid($('email')); },
    }), '?');
  }

  function markInvalid(el, msg) {
    fieldOf(el).classList.add('invalid');
    if (el.id === 'slots') el.classList.add('invalid');
    $('err').textContent = msg;
    reveal(fieldOf(el), true);               // l'errore va mostrato dove si trova il campo da correggere
    (el.id === 'slots' ? el.querySelector('.slot:not(:disabled)') : el)?.focus({ preventScroll: false });
    return false;
  }
  function clearInvalid(el) {
    fieldOf(el).classList.remove('invalid');
    if (el.id === 'slots') el.classList.remove('invalid');
    if (!document.querySelector('.invalid')) $('err').textContent = '';
  }
  ['firstName', 'lastName', 'email', 'phone'].forEach((id) => $(id).addEventListener('input', () => clearInvalid($(id))));

  async function api(action, { query = '', method = 'GET', body } = {}) {
    let r;
    try {
      r = await fetch(`api.php?action=${action}${query}`, { method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined });
    } catch { throw new Error(T.errNet); }
    const data = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(data.error || T.errNet);
    return data;
  }

  function widgetUrl() {
    const p = new URLSearchParams();
    if (LANG === 'en') p.set('lang', 'en');
    if (view.theme) p.set('theme', view.theme);
    if (view.transparent) p.set('transparent', '');
    if (view.nologo) p.set('nologo', '');
    const s = p.toString().replace(/=(&|$)/g, '$1');
    return 'widget.php' + (s ? '?' + s : '');
  }

  async function init() {
    cfg = await api('config');
    $('consentText').textContent = (cfg.consentLabel || {})[LANG] || '';
    const pol = (cfg.policy || {})[LANG] || [];
    $('policyBox').hidden = !pol.length;
    $('policyList').replaceChildren(...pol.map((txt) => Object.assign(document.createElement('li'), { textContent: txt })));
    $('policy').addEventListener('change', () => clearInvalid($('policy')));
    $('email').addEventListener('blur', checkMail);
    $('email').addEventListener('input', () => { if (!$('mailHint').hidden) checkMail(); });
    $('privacy').innerHTML = esc(T.privacy(cfg.venueName)) + (cfg.privacyUrl ? ` <a href="${esc(cfg.privacyUrl)}" target="_blank" rel="noopener">${T.privacyLink}</a>` : '');
    $('sub').textContent = (cfg.depositEurMax > cfg.depositEur ? T.subFrom : T.sub)(eur(cfg.depositEur));
    initPhone();
    if (qs.get('session_id')) return showReturn(qs.get('session_id'));
    // prenotazioni online sospese (online_booking = false nel config): resta solo il telefono
    if (cfg.onlineBooking === false) {
      $('booking').style.display = 'none';
      $('sub').textContent = '';
      $('result').classList.remove('hidden');
      const tel = String(cfg.venuePhone || '');
      showResult('ok', T.byPhone, T.byPhoneTxt, tel ? `<a class="btn" href="tel:${esc(tel.replace(/[^+\d]/g, ''))}">${esc(T.call(tel))}</a>` : '');
      $('result').querySelector('.icon').textContent = '☎';
      return;
    }
    // il calendario parte dal mese della prima data prenotabile (per un locale stagionale: l'apertura)
    const [y, m] = (cfg.firstBookableDate || cfg.today).split('-').map(Number);
    cal = { y, m: m - 1 };
    renderMonth();
  }

  async function renderMonth() {
    const { y, m } = cal;
    $('monthLabel').textContent = `${T.months[m]} ${y}`;
    const first = new Date(Date.UTC(y, m, 1));
    const days = new Date(Date.UTC(y, m + 1, 0)).getUTCDate();
    const from = iso(y, m, 1), to = iso(y, m, days);
    $('prev').disabled = from.slice(0, 7) <= (cfg.firstBookableDate || cfg.today).slice(0, 7);
    $('next').disabled = from.slice(0, 7) >= cfg.lastBookableDate.slice(0, 7);

    const grid = $('grid');
    grid.classList.add('cal-loading');
    try {
      const { days: list } = await api('availability', { query: `&from=${from}&to=${to}` });
      avail = Object.fromEntries(list.map((d) => [d.date, d]));
    } catch { avail = {}; }
    grid.classList.remove('cal-loading');

    grid.innerHTML = T.dow.map((d) => `<div class="dow">${d}</div>`).join('');
    const offset = (first.getUTCDay() + 6) % 7;
    for (let i = 0; i < offset; i++) grid.insertAdjacentHTML('beforeend', '<span></span>');
    for (let d = 1; d <= days; d++) {
      const date = iso(y, m, d);
      const a = avail[date];
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'day' + (date === cfg.today ? ' today' : '') + (date === selected ? ' sel' : '');
      b.textContent = d;
      b.dataset.date = date;
      b.disabled = !a?.bookable;
      b.title = a?.bookable ? T.seatsLeft(a.remaining) : a?.reason === 'full' ? T.full : T.na;
      b.onclick = () => selectDay(date);
      grid.appendChild(b);
    }
    if (selected && selected.slice(0, 7) === from.slice(0, 7) && !avail[selected]?.bookable) { selected = null; $('form').classList.remove('show'); }
  }

  function selectDay(date) {
    selected = date;
    document.querySelectorAll('.day').forEach((el) => el.classList.toggle('sel', el.dataset.date === date));
    $('chosen').textContent = longDate(date);
    const max = Math.min(cfg.maxGuestsPerBooking, avail[date].remaining);
    const prev = Number($('guests').value) || 2;
    $('guests').innerHTML = Array.from({ length: max }, (_, i) => `<option value="${i + 1}">${ppl(i + 1)}</option>`).join('');
    $('guests').value = String(Math.min(prev, max));
    renderSlots(date);
    $('sub').textContent = T.sub(eur(dayDeposit()));
    updateTotal();
    $('err').textContent = '';
    $('form').classList.add('show');
    // dal calendario si passa alla scelta dell'orario: la si porta in vista (niente focus su un campo di testo,
    // che sul telefono aprirebbe la tastiera coprendo gli orari)
    reveal($('chosen'), true);
  }

  function renderSlots(date) {
    const nowHHMM = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Rome', hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date());
    const list = (cfg.arrivalSlots || []).filter((s) => date !== cfg.today || s > nowHHMM);
    const soldOut = avail[date]?.soldOutSlots || [];
    if (!list.includes(slot) || soldOut.includes(slot)) slot = null;
    const box = $('slots');
    box.innerHTML = '';
    for (const s of list) {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'slot' + (s === slot ? ' sel' : '');
      b.dataset.time = s;
      b.setAttribute('role', 'radio');
      if (soldOut.includes(s)) {
        b.disabled = true;
        b.innerHTML = `<span class="t">${s}</span><small>${T.soldOut}</small>`;
        b.setAttribute('aria-label', `${s} – ${T.soldOut}`);
        box.appendChild(b);
        continue;
      }
      b.textContent = s;
      b.setAttribute('aria-checked', String(s === slot));
      b.onclick = () => {
        slot = s;
        box.querySelectorAll('.slot').forEach((el) => { const on = el.dataset.time === s; el.classList.toggle('sel', on); el.setAttribute('aria-checked', String(on)); });
        clearInvalid(box);
        reveal(fieldOf($('guests')));        // scelto l'orario: avanti con ospiti e dati
      };
      box.appendChild(b);
    }
  }

  function dayDeposit() { return (selected && avail[selected]?.depositEur) || cfg.depositEur; }

  /** Transaction fee in euro (stessa formula del server: fissa + percentuale dell'anticipo, arrotondata al centesimo) */
  function feeFor(depositEur) {
    const f = cfg.transactionFee;
    if (!f) return 0;
    return Math.max(0, Math.round((f.fixedEur || 0) * 100 + depositEur * 100 * (f.percent || 0) / 100)) / 100;
  }

  function updateTotal() {
    const n = Number($('guests').value) || 1;
    const deposit = dayDeposit() * n;
    const fee = feeFor(deposit);
    $('calc').textContent = `${eur(dayDeposit())} × ${ppl(n)}` + (fee ? ` + ${cfg.transactionFee.label} ${eur(fee)}` : '');
    $('totalAmt').textContent = eur(deposit + fee);
    document.querySelector('.total [data-t]').textContent = fee ? T.toPayTotal : T.toPay;
    $('feeNote').hidden = !fee;
    if (fee) $('feeNote').textContent = T.feeNote(cfg.transactionFee.label);
  }

  $('guests').onchange = () => { updateTotal(); reveal(fieldOf($('firstName'))); };
  $('prev').onclick = () => { cal.m--; if (cal.m < 0) { cal.m = 11; cal.y--; } renderMonth(); };
  $('next').onclick = () => { cal.m++; if (cal.m > 11) { cal.m = 0; cal.y++; } renderMonth(); };

  $('form').onsubmit = async (ev) => {
    ev.preventDefault();
    const body = {
      date: selected, lang: LANG, view,
      firstName: $('firstName').value.trim(),
      lastName: $('lastName').value.trim(),
      email: $('email').value.trim(),
      phone: '',
      arrivalTime: slot,
      guests: Number($('guests').value),
    };
    document.querySelectorAll('.invalid').forEach((el) => el.classList.remove('invalid'));
    if (!slot) return markInvalid($('slots'), T.errTime);
    if (!body.firstName) return markInvalid($('firstName'), T.errName);
    if (!body.lastName) return markInvalid($('lastName'), T.errName);
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(body.email)) return markInvalid($('email'), T.errEmail);
    const phone = readPhone();
    if (phone.error) return markInvalid($('phone'), T[phone.error]);
    body.phone = phone.value;
    body.country = iti ? (iti.getSelectedCountryData().iso2 || '') : '';
    if (!$('policy').checked) return markInvalid($('policy'), T.errPolicy);
    body.acceptPolicy = true;
    body.marketingConsent = $('marketing').checked;
    body.source = campaignSource();

    $('submit').disabled = true;
    $('submit').textContent = T.wait;
    $('err').textContent = '';
    try {
      current = await api('create_booking', { method: 'POST', body });
      notifyParent('begin_checkout', { id: current.bookingId, date: body.date, time: body.arrivalTime, guests: body.guests,
        deposit: current.amountEur, fee: current.feeEur || 0, total: current.totalEur ?? current.amountEur });
      if (cfg.checkoutMode === 'hosted' && current.url) return goHosted(current.url);
      await mountEmbedded(current.clientSecret);
    } catch (e) {
      $('err').textContent = e.message;
      renderMonth();
    } finally {
      $('submit').disabled = false;
      $('submit').textContent = T.submit;
    }
  };

  function loadStripeJs() {
    if (window.Stripe) return Promise.resolve();
    return new Promise((res, rej) => {
      const s = document.createElement('script');
      s.src = 'https://js.stripe.com/endive/stripe.js';
      s.onload = res; s.onerror = () => rej(new Error(T.errStripe));
      document.head.appendChild(s);
    });
  }

  async function mountEmbedded(clientSecret) {
    await loadStripeJs();
    const stripe = Stripe(cfg.stripePublishableKey, cfg.stripeAccount ? { stripeAccount: cfg.stripeAccount } : undefined);
    const sessionId = current.sessionId;
    embedded = await stripe.createEmbeddedCheckoutPage({
      fetchClientSecret: async () => clientSecret,
      // pagamento completato senza redirect (carte, Apple/Google Pay): mostra subito la conferma
      onComplete: () => { if (embedded) { embedded.destroy(); embedded = null; } $('pay').style.display = 'none'; showReturn(sessionId); },
    });
    $('booking').style.display = 'none';
    $('pay').style.display = 'block';
    embedded.mount('#checkout');
    reveal($('pay'), true);
  }

  function goHosted(url) {
    try { window.top.location.href = url; }
    catch {
      $('booking').style.display = 'none';
      $('result').classList.remove('hidden');
      showResult('ok', T.almost, T.almostTxt, `<a class="btn" href="${esc(url)}" target="_top">${T.goPay}</a>`);
    }
  }

  $('back').onclick = () => {
    if (embedded) { embedded.destroy(); embedded = null; }
    $('pay').style.display = 'none';
    $('booking').style.display = 'block';
    reveal($('booking'), true);
    if (current) api('abandon', { method: 'POST', body: { id: current.bookingId, sessionId: current.sessionId } }).catch(() => {}).finally(renderMonth);
    current = null;
  };

  function showResult(kind, title, text, extra = '') {
    $('result').className = `card result ${kind}`;
    $('result').innerHTML = `<div class="icon">${kind === 'ok' ? '✓' : '!'}</div><h2>${title}</h2><p>${text}</p>${extra}`;
    reveal($('result'), true);
  }

  async function showReturn(sessionId) {
    $('booking').style.display = 'none';
    $('result').classList.remove('hidden');
    showResult('ok', T.checking, T.checkingTxt);
    const again = `<a class="btn ghost" href="${widgetUrl()}">${T.again}</a>`;
    try {
      for (let i = 0; i < 6; i++) {
        const r = await api('session_status', { query: `&session_id=${encodeURIComponent(sessionId)}` });
        const b = r.booking;
        if (r.status === 'confirmed') {
          notifyParent('purchase', { id: b.id, date: b.date, time: b.arrivalTime, guests: b.guests,
            deposit: b.amountEur, fee: b.feeEur || 0, total: Math.round((b.amountEur + (b.feeEur || 0)) * 100) / 100 });
          const when = longDate(b.date) + (b.arrivalTime ? ` ${T.at} ${b.arrivalTime}` : '');
          return showResult('ok', T.thanks(esc(b.firstName)), T.confirmed(when, ppl(b.guests), eur(b.amountEur), esc(b.email)), again);
        }
        if (r.status === 'refunded') return showResult('ko', T.refunded, T.refundedTxt, again);
        if (r.sessionStatus === 'expired' || r.status === 'expired') return showResult('ko', T.notDone, T.expiredTxt, again);
        if (r.sessionStatus === 'open' && i >= 2) return showResult('ko', T.notDone, T.failedTxt, again);
        await new Promise((ok) => setTimeout(ok, 1500));
      }
      showResult('ok', T.processing, T.processingTxt, again);
    } catch (e) {
      showResult('ko', T.oops, esc(e.message), again);
    }
  }

  init().catch((e) => { $('booking').innerHTML = `<p class="err">${esc(e.message)}</p>`; });
})();
</script>
</body>
</html>
