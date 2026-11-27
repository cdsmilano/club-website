<?php
/**
 * Pagina dei link di pagamento.
 *   /booking/payments/200            → pagamento di 200 €
 *   /booking/payments/account01/200  → come sopra, emesso da "account01"
 *   /booking/payments/?session_id=…  → ritorno da Stripe (esito)
 *   /booking/payments/admin/         → pannello dei pagamenti (locale senza ristorante)
 *   /booking/payments/webhook        → webhook Stripe (locale senza ristorante)
 *   /booking/payments/connect        → ritorno dal collegamento Stripe Connect (locale senza ristorante)
 *   /booking/payments/api.php        → API del pannello e della pagina (locale senza ristorante)
 */
declare(strict_types=1);
define('JM_APP', true);
require dirname(__DIR__) . '/restaurant/lib/bootstrap.php';
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
header("Content-Security-Policy: frame-ancestors 'self'");

$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/booking/payments/index.php')), '/');   // /booking/payments
$app = dirname($base) . '/restaurant';                                                                              // /booking/restaurant
$path = trim(substr((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen($base)), '/');
$path = $path === 'index.php' ? '' : $path;
$seg = $path === '' ? [] : explode('/', $path);

// Locale senza ristorante: pannello e webhook stanno sotto /booking/payments/, senza la cartella "restaurant" nell'indirizzo
try { $payOnly = !restaurant_enabled(); } catch (Throwable $e) { $payOnly = false; }
if ($payOnly && $seg === ['admin']) {
    if (!str_ends_with((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/')) { header('Location: ' . $base . '/admin/', true, 301); exit; }
    header_remove('Content-Security-Policy');
    define('JM_ADMIN_BASE', $base . '/');   // api e logo si chiamano da /booking/payments/ (vedi .htaccess e le regole qui sotto)
    require dirname(__DIR__) . '/restaurant/admin.php';
    exit;
}
if ($payOnly && ($seg === ['api.php'] || $seg === ['connect'])) {
    header_remove('Content-Security-Policy'); header_remove('Cache-Control'); header_remove('X-Robots-Tag'); header_remove('Referrer-Policy');
    $_SERVER['SCRIPT_NAME'] = $app . ($seg === ['connect'] ? '/connect.php' : '/api.php');   // public_url() resta quello della cartella dell'applicazione
    chdir(dirname(__DIR__) . '/restaurant');
    require dirname(__DIR__) . '/restaurant/' . ($seg === ['connect'] ? 'connect.php' : 'api.php');
    exit;
}
// immagini (logo) e librerie: di norma le serve il server (vedi .htaccess); senza regole di riscrittura passano da qui
if ($payOnly && preg_match('#^(?:vendor/[A-Za-z0-9._/-]+|[A-Za-z0-9._-]+)\.(png|webp|jpg|svg|css|js)$#', $path, $m) && !str_contains($path, '..')
    && is_file($f = dirname(__DIR__) . '/restaurant/' . $path) && ($m[1] !== 'js' && $m[1] !== 'css' || str_starts_with($path, 'vendor/'))) {
    header_remove('Content-Security-Policy'); header_remove('Cache-Control'); header_remove('X-Robots-Tag');
    header('Content-Type: ' . ['png' => 'image/png', 'webp' => 'image/webp', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'css' => 'text/css; charset=utf-8', 'js' => 'application/javascript; charset=utf-8'][$m[1]]);
    header('Cache-Control: public, max-age=86400'); readfile($f); exit;
}
if ($payOnly && $seg === ['webhook']) {
    header_remove('Content-Security-Policy');
    $_SERVER['SCRIPT_NAME'] = $app . '/webhook.php';   // gli indirizzi nelle email (logo) partono dalla cartella dell'applicazione
    require dirname(__DIR__) . '/restaurant/webhook.php';
    exit;
}

$pub = $payOnly ? $base : $app;   // da dove la pagina chiama api, librerie e logo
$lang = isset($_GET['lang']) ? lang_of($_GET['lang']) : (preg_match('/^\s*it\b/i', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'it')) ? 'it' : 'en');
$amount = null; $issuer = ''; $valid = false; $configured = false;
try {
    $min = payments_min_eur(); $max = payments_max_eur(); $configured = stripe_enabled();
    $venue = (string) cfg('venue_name'); $privacy = (string) cfg('privacy_url');
    $countries = array_values(array_filter(array_map('strtolower', (array) cfg('phone_countries')), static fn ($c) => preg_match('/^[a-z]{2}$/', $c)));
    $pk = stripe_publishable(); $acct = connect_enabled() ? (string) cfg('connect_account') : null; $fee = 0;   // calcolata più sotto, quando l'importo del link è noto
    $light = theme_light(); $logoFile = asset_name('logo', 'logo.png'); $shareFile = asset_name('share_image', 'share.png');
} catch (Throwable $e) { $light = false; $logoFile = 'logo.png'; $shareFile = 'share.png'; $min = 15; $max = 999999; $venue = 'Justme Milano'; $privacy = ''; $countries = ['it']; $pk = ''; $acct = null; $fee = 0; }

$last = (string) end($seg);
if (count($seg) >= 1 && count($seg) <= 2 && preg_match('/^[1-9]\d{0,5}$/', $last) && (int) $last >= $min && (int) $last <= $max
    && (count($seg) === 1 || preg_match('/^[A-Za-z0-9_-]{1,30}$/', $seg[0]))) {
    $amount = (int) $last; $issuer = count($seg) === 2 ? strtolower($seg[0]) : ''; $valid = true;
}
// quota che il cliente paga in più: fissa + percentuale sull'importo, oppure 0 se la commissione è a carico del locale
if ($valid) { try { $fee = payment_customer_fee_cents($amount * 100) / 100; } catch (Throwable $e) { $fee = 0; } }
$returning = !$seg && preg_match('/^cs_[A-Za-z0-9_]+$/', (string) ($_GET['session_id'] ?? ''));
if (!$valid && !$returning) http_response_code(404);

$T = $lang === 'en' ? [
    'title' => 'Payment', 'h1' => 'Secure payment', 'sub' => 'Fill in your details and complete the payment. You will receive a summary by email.',
    'amount' => 'Amount', 'fee' => 'Transaction fee', 'total' => 'Total',
    'firstName' => 'First name', 'lastName' => 'Last name', 'email' => 'Email', 'phone' => 'Phone', 'eventDate' => 'Event date',
    'submit' => 'Go to payment', 'wait' => 'Please wait…', 'back' => '← Edit details', 'secure' => 'Payments are processed securely by Stripe.',
    'privacy' => 'Your data is used only to manage this payment.', 'privacyLink' => 'Privacy policy',
    'errReq' => 'This field is required', 'errEmail' => 'Enter a valid email address', 'errDate' => 'Choose the event date (today or later)',
    'errPhone' => 'Invalid phone number for the selected country', 'errPhoneEmpty' => 'Please enter your phone number', 'errCountry' => 'Please select your country calling code',
    'phonePh' => '← Choose', 'prefixLabel' => 'Prefix', 'errStripe' => 'Could not load the payment form. Please try again.', 'errGeneric' => 'Something went wrong. Please try again.',
    'okTitle' => 'Thank you, {name}!', 'okText' => 'We have received your payment of {amount} for the event on {date}. We have sent a summary to {email}.',
    'pendTitle' => 'Payment in progress', 'pendText' => 'We are waiting for confirmation of the payment. You will receive an email as soon as it is completed.',
    'failTitle' => 'Payment not completed', 'failText' => 'The payment was not completed and nothing has been charged. You can try again from the link you received.',
    'badTitle' => 'Invalid link', 'badText' => 'This payment link is not valid. Please check the address or contact us.',
    'offTitle' => 'Payments unavailable', 'offText' => 'Online payments are temporarily unavailable. Please contact us.',
    'locale' => 'en', 'ref' => 'Reference',
] : [
    'title' => 'Pagamento', 'h1' => 'Pagamento sicuro', 'sub' => 'Inserisci i tuoi dati e completa il pagamento. Riceverai un riepilogo via email.',
    'amount' => 'Importo', 'fee' => 'Transaction fee', 'total' => 'Totale',
    'firstName' => 'Nome', 'lastName' => 'Cognome', 'email' => 'Email', 'phone' => 'Telefono', 'eventDate' => 'Data evento',
    'submit' => 'Vai al pagamento', 'wait' => 'Attendi…', 'back' => '← Modifica i dati', 'secure' => 'I pagamenti sono gestiti in sicurezza da Stripe.',
    'privacy' => 'I tuoi dati sono usati solo per gestire questo pagamento.', 'privacyLink' => 'Informativa privacy',
    'errReq' => 'Campo obbligatorio', 'errEmail' => 'Inserisci un indirizzo email valido', 'errDate' => 'Scegli la data dell\'evento (da oggi in poi)',
    'errPhone' => 'Numero di telefono non valido per il paese selezionato', 'errPhoneEmpty' => 'Inserisci il numero di telefono', 'errCountry' => 'Seleziona il paese del prefisso telefonico',
    'phonePh' => '← Scegli', 'prefixLabel' => 'Prefisso', 'errStripe' => 'Impossibile caricare il modulo di pagamento. Riprova.', 'errGeneric' => 'Qualcosa è andato storto. Riprova.',
    'okTitle' => 'Grazie, {name}!', 'okText' => 'Abbiamo ricevuto il tuo pagamento di {amount} per l\'evento del {date}. Ti abbiamo inviato un riepilogo a {email}.',
    'pendTitle' => 'Pagamento in corso', 'pendText' => 'Stiamo aspettando la conferma del pagamento. Riceverai un\'email appena sarà completato.',
    'failTitle' => 'Pagamento non completato', 'failText' => 'Il pagamento non è stato completato e non è stato addebitato nulla. Puoi riprovare dal link che hai ricevuto.',
    'badTitle' => 'Link non valido', 'badText' => 'Questo link di pagamento non è valido. Controlla l\'indirizzo oppure contattaci.',
    'offTitle' => 'Pagamenti non disponibili', 'offText' => 'I pagamenti online sono momentaneamente non disponibili. Contattaci.',
    'locale' => 'it', 'ref' => 'Riferimento',
];
$e = static fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$money = static fn (float $n) => eur_fmt($n, $lang);
$js = ['api' => $pub . '/api.php', 'vendor' => $pub . '/vendor/intl-tel-input', 'lang' => $lang, 'amount' => $amount, 'issuer' => $issuer, 'pk' => $pk, 'acct' => $acct,
    'countries' => $countries, 'today' => rome_today(), 'sessionId' => $returning ? (string) $_GET['session_id'] : null, 'T' => $T];
?><!doctype html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $e($T['title'] . ($valid ? ' ' . $money($amount) : '') . ' · ' . $venue) ?></title>
<?php $share = payments_url() . '/' . $shareFile . '?v=2'; $ogTitle = $T['title'] . ($valid ? ' ' . $money($amount) : '') . ' · ' . $venue; ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= $e($venue) ?>">
<meta property="og:title" content="<?= $e($ogTitle) ?>">
<meta property="og:description" content="<?= $e($T['sub']) ?>">
<meta property="og:image" content="<?= $e($share) ?>">
<meta property="og:image:width" content="600">
<meta property="og:image:height" content="600">
<meta name="twitter:card" content="summary">
<link rel="icon" type="image/png" href="<?= $e($base) ?>/<?= $e($shareFile) ?>?v=2">
<link rel="apple-touch-icon" href="<?= $e($base) ?>/<?= $e($shareFile) ?>?v=2">
<link rel="stylesheet" href="<?= $e($pub) ?>/vendor/intl-tel-input/css/intlTelInput.min.css">
<style>
  @font-face { font-family: Jost; font-weight: 100 900; font-display: swap; src: url(/assets/fonts/jost-latin-wght-normal.woff2) format('woff2'); }
  @font-face { font-family: Anton; font-weight: 400; font-display: swap; src: url(/assets/fonts/anton-latin-400-normal.woff2) format('woff2'); }
  :root { --bg: #000; --surface: #141618; --text: #fff; --muted: rgba(255,255,255,.62); --line: rgba(255,255,255,.14); --field-line: rgba(255,255,255,.28);
    --accent: #9f8a6b; --accent-hover: #b88d62; --accent-soft: rgba(159,138,107,.3); --danger: #e8837c; --radius: 2px;
    --font: Jost, Montserrat, 'Helvetica Neue', Arial, sans-serif; --display: Anton, 'Arial Narrow', Impact, sans-serif; }
<?php if ($light): ?>
  :root { --bg: #fff; --surface: #fff; --text: #111; --muted: rgba(0,0,0,.62); --line: rgba(0,0,0,.14); --field-line: rgba(0,0,0,.3);
    --accent: #111; --accent-hover: #333; --accent-soft: rgba(0,0,0,.07); --danger: #c62828; }
<?php endif; ?>
  * { box-sizing: border-box; }
  html { -webkit-text-size-adjust: 100%; }
  body { margin: 0; min-height: 100vh; background: var(--bg) radial-gradient(900px 500px at 50% -10%, <?= $light ? 'rgba(0,0,0,.05)' : 'rgba(159,138,107,.22)' ?>, transparent 70%) no-repeat; color: var(--text); font: 350 16px/1.6 var(--font); letter-spacing: .01em; }
  .wrap { max-width: 560px; margin: 0 auto; padding: 34px 18px 60px; }
  .logo { display: block; width: 170px; margin: 0 auto 30px; }
  .logo img { display: block; width: 100%; height: auto; }
  .card { background: var(--surface); border: 1px solid var(--line); padding: 30px 26px; }
  h1 { margin: 0; font: 400 34px/1.1 var(--display); letter-spacing: .02em; text-align: center; }
  .sub { margin: 10px auto 0; max-width: 34em; text-align: center; color: var(--muted); font-size: 15px; }
  .amount { margin: 26px 0 6px; padding: 20px 0; border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); text-align: center; }
  .amount small { display: block; color: var(--accent); font-size: 11px; font-weight: 600; letter-spacing: .18em; text-transform: uppercase; }
  .amount b { display: block; font: 400 60px/1.1 var(--display); letter-spacing: .01em; font-variant-numeric: tabular-nums; }
  .amount span { display: block; margin-top: 4px; color: var(--muted); font-size: 13px; }
  form { margin-top: 22px; display: grid; grid-template-columns: 1fr 1fr; gap: 16px 14px; }
  .field { min-width: 0; } .field.full { grid-column: 1 / -1; }
  label { display: block; margin-bottom: 6px; color: var(--muted); font-size: 11px; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; }
  input { width: 100%; height: 48px; padding: 0 12px; background: transparent; border: 1px solid var(--field-line); border-radius: var(--radius); color: var(--text); font: 400 16px var(--font); color-scheme: <?= $light ? 'light' : 'dark' ?>; transition: border-color .2s; }
  input:focus { outline: none; border-color: var(--accent); }
  input.invalid { border-color: var(--danger); }
  .err { display: none; margin-top: 5px; color: var(--danger); font-size: 12.5px; } .err.on { display: block; }
  .btn { grid-column: 1 / -1; height: 54px; margin-top: 6px; background: var(--accent); border: 0; border-radius: var(--radius); color: #fff; cursor: pointer; font: 600 13px var(--font); letter-spacing: .16em; text-transform: uppercase; transition: background .2s; }
  .btn:hover { background: var(--accent-hover); } .btn:disabled { opacity: .6; cursor: default; }
  .note { grid-column: 1 / -1; margin: 0; text-align: center; color: var(--muted); font-size: 12.5px; }
  .note a { color: var(--accent); }
  .formerr { grid-column: 1 / -1; display: none; padding: 10px 14px; border: 1px solid var(--danger); color: var(--danger); font-size: 14px; } .formerr.on { display: block; }
  #pay { display: none; } #back { margin: 0 0 14px; padding: 0; background: none; border: 0; color: var(--muted); cursor: pointer; font: 500 13px var(--font); }
  #checkout { background: #fff; border-radius: var(--radius); overflow: hidden; min-height: 300px; }
  .result { text-align: center; padding: 14px 0 6px; }
  .result .icon { width: 64px; height: 64px; margin: 0 auto 18px; display: grid; place-items: center; border: 1px solid var(--accent); border-radius: 50%; color: var(--accent); font-size: 28px; }
  .result.bad .icon { border-color: var(--danger); color: var(--danger); }
  .result h1 { font-size: 34px; } .result p { margin: 12px auto 0; max-width: 30em; color: var(--muted); }
  .result .ref { margin-top: 18px; font-size: 12px; letter-spacing: .08em; color: var(--muted); }
  .foot { margin-top: 26px; text-align: center; color: var(--muted); font-size: 12.5px; line-height: 1.8; } .foot a { color: inherit; text-decoration: none; }
  .hidden { display: none !important; }
  /* telefono con prefisso (come nel widget del ristorante) */
  .iti { width: 100%; display: block; }
  .iti--separate-dial-code .iti__selected-flag { background-color: var(--accent-soft); }
  .iti__selected-dial-code { color: var(--text); font-size: 15px; }
  .iti__country-list { background: var(--surface); border: 1px solid var(--line); color: var(--text); font-size: 14px; white-space: normal; max-width: min(360px, 86vw); }
  .iti__country.iti__highlight { background-color: var(--accent-soft); } .iti__dial-code { color: var(--muted); }
  .iti__selected-flag .iti__flag:is([class="iti__flag"], [class="iti__flag iti__"]) { display: none; }
  .iti__selected-flag .iti__flag:is([class="iti__flag"], [class="iti__flag iti__"]) + .iti__selected-dial-code::before { content: var(--iti-empty-label, 'Prefisso'); color: var(--text); font-size: 13px; }
  @media (max-width: 520px) { form { grid-template-columns: 1fr; } .card { padding: 26px 18px; } .amount b { font-size: 52px; } }
</style>
</head>
<body>
<div class="wrap">
  <a class="logo" href="/"><img src="<?= $e($pub) ?>/<?= $e($logoFile) ?>" alt="<?= $e($venue) ?>"></a>
  <div class="card">
<?php if ($returning): ?>
    <div class="result" id="result"><div class="icon">…</div><h1><?= $e($T['pendTitle']) ?></h1><p><?= $e($T['wait']) ?></p></div>
<?php elseif (!$valid): ?>
    <div class="result bad"><div class="icon">!</div><h1><?= $e($T['badTitle']) ?></h1><p><?= $e($T['badText']) ?></p></div>
<?php elseif (!$configured): ?>
    <div class="result bad"><div class="icon">!</div><h1><?= $e($T['offTitle']) ?></h1><p><?= $e($T['offText']) ?></p></div>
<?php else: ?>
    <div id="formView">
      <h1><?= $e($T['h1']) ?></h1>
      <p class="sub"><?= $e($T['sub']) ?></p>
      <div class="amount"><small><?= $e($fee > 0 ? $T['total'] : $T['amount']) ?></small><b><?= $e($money($amount + $fee)) ?></b>
<?php if ($fee > 0): ?>        <span><?= $e($T['amount'] . ' ' . $money($amount) . ' + ' . $T['fee'] . ' ' . $money($fee)) ?></span>
<?php endif; ?>      </div>
      <form id="form" novalidate>
        <div class="field"><label for="firstName"><?= $e($T['firstName']) ?></label><input id="firstName" autocomplete="given-name" maxlength="60" required><div class="err"></div></div>
        <div class="field"><label for="lastName"><?= $e($T['lastName']) ?></label><input id="lastName" autocomplete="family-name" maxlength="60" required><div class="err"></div></div>
        <div class="field full"><label for="email"><?= $e($T['email']) ?></label><input id="email" type="email" autocomplete="email" maxlength="120" inputmode="email" required><div class="err"></div></div>
        <div class="field"><label for="phone"><?= $e($T['phone']) ?></label><input id="phone" type="tel" autocomplete="tel" maxlength="20" required><div class="err"></div></div>
        <div class="field"><label for="eventDate"><?= $e($T['eventDate']) ?></label><input id="eventDate" type="date" min="<?= $e(rome_today()) ?>" max="<?= $e(add_days(rome_today(), 800)) ?>" required><div class="err"></div></div>
        <div class="formerr" id="formerr" role="alert"></div>
        <button class="btn" id="submit" type="submit"><?= $e($T['submit']) ?></button>
        <p class="note"><?= $e($T['secure']) ?> <?= $e($T['privacy']) ?><?php if ($privacy !== ''): ?> <a href="<?= $e($privacy) ?>" target="_blank" rel="noopener"><?= $e($T['privacyLink']) ?></a><?php endif; ?></p>
      </form>
    </div>
    <div id="pay"><button type="button" id="back"><?= $e($T['back']) ?></button><div id="checkout"></div></div>
    <div class="result hidden" id="result"></div>
<?php endif; ?>
  </div>
  <p class="foot"><strong><?= $e($venue) ?></strong><br><?= $e((string) cfg('venue_address')) ?><br><a href="tel:<?= $e(preg_replace('/[^\d+]/', '', (string) cfg('venue_phone'))) ?>"><?= $e((string) cfg('venue_phone')) ?></a> · <a href="mailto:<?= $e((string) cfg('venue_email')) ?>"><?= $e((string) cfg('venue_email')) ?></a></p>
</div>
<script src="<?= $e($pub) ?>/vendor/intl-tel-input/js/intlTelInput.min.js"></script>
<script>
(() => {
  const C = <?= json_encode($js, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const T = C.T, $ = (id) => document.getElementById(id);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const money = (n) => new Intl.NumberFormat(C.lang === 'en' ? 'en-IE' : 'it-IT', { style: 'currency', currency: 'EUR', minimumFractionDigits: Number.isInteger(n) ? 0 : 2, useGrouping: 'always' }).format(n);
  const longDate = (d) => new Intl.DateTimeFormat(C.lang === 'en' ? 'en-GB' : 'it-IT', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(d + 'T12:00:00Z'));
  const fill = (s, v) => s.replace(/\{(\w+)\}/g, (_, k) => esc(v[k] ?? ''));

  function showResult(kind, title, text, ref) {
    const r = $('result');
    r.className = 'result' + (kind === 'bad' ? ' bad' : '');
    r.innerHTML = `<div class="icon">${kind === 'ok' ? '✓' : kind === 'bad' ? '!' : '…'}</div><h1>${title}</h1><p>${text}</p>${ref ? `<div class="ref">${esc(T.ref)}: ${esc(ref)}</div>` : ''}`;
    window.scrollTo(0, 0);
  }

  /** Esito del pagamento: chiede lo stato al server (che invia anche l'email di riepilogo) */
  async function showReturn(sessionId, tries = 0) {
    $('formView')?.classList.add('hidden');
    try {
      const r = await fetch(`${C.api}?action=payment_status&session_id=${encodeURIComponent(sessionId)}`);
      const d = await r.json();
      if (!r.ok) throw new Error(d.error || '');
      const p = d.payment;
      if (d.status === 'paid' || d.status === 'refunded') {
        return showResult('ok', fill(T.okTitle, { name: p.firstName }), fill(T.okText, { amount: money(p.amountEur + p.feeEur), date: longDate(p.eventDate), email: p.email }), p.id);
      }
      if (d.sessionStatus === 'open' || d.status === 'expired') return showResult('bad', esc(T.failTitle), esc(T.failText));
      if (tries < 8) { showResult('wait', esc(T.pendTitle), esc(T.pendText)); return setTimeout(() => showReturn(sessionId, tries + 1), 2500); }
      showResult('wait', esc(T.pendTitle), esc(T.pendText));
    } catch (e) {
      if (tries < 3) return setTimeout(() => showReturn(sessionId, tries + 1), 2000);
      showResult('bad', esc(T.failTitle), esc(e.message || T.errGeneric));
    }
  }
  if (C.sessionId) { showReturn(C.sessionId); return; }
  if (!$('form')) return;

  // ---- telefono con bandierina e prefisso internazionale ----
  let iti = null;
  if (window.intlTelInput) {
    let localizedCountries;
    try {
      const names = new Intl.DisplayNames([T.locale], { type: 'region' });
      localizedCountries = {};
      for (const c of window.intlTelInputGlobals.getCountryData()) { try { localizedCountries[c.iso2] = names.of(c.iso2.toUpperCase()); } catch {} }
    } catch {}
    iti = window.intlTelInput($('phone'), { initialCountry: '', preferredCountries: C.countries.length ? C.countries : ['it', 'gb', 'us', 'fr', 'de'], separateDialCode: true, autoPlaceholder: 'polite', localizedCountries, utilsScript: C.vendor + '/js/utils.js' });
    document.documentElement.style.setProperty('--iti-empty-label', JSON.stringify(T.prefixLabel));
    iti.defaultCountry = ''; iti.setCountry('');
    const ph = () => { if (!iti.getSelectedCountryData().iso2) $('phone').placeholder = T.phonePh; };
    let autoOpened = false;
    $('phone').addEventListener('focus', () => {
      if (autoOpened || iti.getSelectedCountryData().iso2) return;
      autoOpened = true; setTimeout(() => document.querySelector('.iti__selected-flag')?.click(), 0);
    });
    ph(); iti.promise?.then(ph);
    $('phone').addEventListener('countrychange', () => { ph(); clearInvalid($('phone')); });
  }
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

  const errBox = (el) => el.closest('.field').querySelector('.err');
  function markInvalid(el, msg) { el.classList.add('invalid'); const b = errBox(el); b.textContent = msg; b.classList.add('on'); return false; }
  function clearInvalid(el) { el.classList.remove('invalid'); errBox(el).classList.remove('on'); }
  ['firstName', 'lastName', 'email', 'phone', 'eventDate'].forEach((id) => $(id).addEventListener('input', () => clearInvalid($(id))));
  function formError(msg) { const f = $('formerr'); f.textContent = msg || ''; f.classList.toggle('on', !!msg); }

  let embedded = null;
  function loadStripeJs() {
    if (window.Stripe) return Promise.resolve();
    return new Promise((res, rej) => { const s = document.createElement('script'); s.src = 'https://js.stripe.com/endive/stripe.js'; s.onload = res; s.onerror = () => rej(new Error(T.errStripe)); document.head.appendChild(s); });
  }

  $('form').addEventListener('submit', async (ev) => {
    ev.preventDefault(); formError('');
    let ok = true, first = null;
    const bad = (el, msg) => { ok = false; first ??= el; markInvalid(el, msg); };
    for (const id of ['firstName', 'lastName']) if (!$(id).value.trim()) bad($(id), T.errReq);
    const email = $('email').value.trim();
    if (!email) bad($('email'), T.errReq); else if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) bad($('email'), T.errEmail);
    const phone = readPhone();
    if (phone.error) bad($('phone'), T[phone.error]);
    const date = $('eventDate').value;
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || date < C.today) bad($('eventDate'), T.errDate);
    if (!ok) { first.focus(); return; }

    const btn = $('submit'); btn.disabled = true; btn.textContent = T.wait;
    try {
      const r = await fetch(`${C.api}?action=create_payment`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({
        lang: C.lang, amount: C.amount, issuer: C.issuer, firstName: $('firstName').value.trim(), lastName: $('lastName').value.trim(), email,
        phone: phone.value, country: iti ? (iti.getSelectedCountryData().iso2 || '') : '', eventDate: date }) });
      const d = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(d.error || T.errGeneric);
      await loadStripeJs();
      const stripe = Stripe(C.pk, C.acct ? { stripeAccount: C.acct } : undefined);
      embedded = await stripe.createEmbeddedCheckoutPage({
        fetchClientSecret: async () => d.clientSecret,
        onComplete: () => { if (embedded) { embedded.destroy(); embedded = null; } $('pay').style.display = 'none'; $('result').classList.remove('hidden'); showReturn(d.sessionId); },
      });
      $('formView').classList.add('hidden'); $('pay').style.display = 'block';
      embedded.mount('#checkout'); window.scrollTo(0, 0);
    } catch (e) { formError(e.message || T.errGeneric); }
    finally { btn.disabled = false; btn.textContent = T.submit; }
  });
  $('back').onclick = () => { if (embedded) { embedded.destroy(); embedded = null; } $('pay').style.display = 'none'; $('formView').classList.remove('hidden'); };
})();
</script>
</body>
</html>
