<?php
defined('JM_APP') || define('JM_APP', true);
require_once __DIR__ . '/lib/bootstrap.php';
// locale senza ristorante (restaurant_enabled = false): il pannello mostra solo la scheda Pagamenti
try { $payOnly = !restaurant_enabled(); $venueName = (string) cfg('venue_name'); $panelLogo = asset_name('logo_panel', asset_name('logo', 'logo.png')); }
catch (Throwable $e) { $payOnly = false; $venueName = 'Justme'; $panelLogo = 'logo.png'; }
$hv = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
// Locale senza ristorante: il pannello sta in /booking/payments/admin/ (servito da payments/index.php, che definisce JM_ADMIN_BASE).
// Chi apre il vecchio indirizzo /booking/restaurant/admin.php viene portato lì.
$adminBase = defined('JM_ADMIN_BASE') ? (string) JM_ADMIN_BASE : '';
if ($payOnly && $adminBase === '') {
    header('Location: ' . dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/booking/restaurant/admin.php')) . '/payments/admin/', true, 302);
    exit;
}
header('Content-Security-Policy: frame-ancestors \'none\'');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-cache');
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<?php if ($adminBase !== ''): ?><base href="<?= $hv($adminBase) ?>">
<?php endif; ?><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $payOnly ? 'Pagamenti' : 'Prenotazioni' ?> · Pannello</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
  /* Palette di justmemilano.com */
  :root {
    --bg: #000000; --surface: #141618; --surface-2: #1b1d1f; --header: #101213;
    --text: #ffffff; --muted: rgba(255,255,255,.55); --faint: rgba(255,255,255,.3);
    --line: rgba(255,255,255,.12); --field-line: rgba(255,255,255,.25);
    --accent: #9f8a6b; --accent-hover: #b88d62; --accent-soft: rgba(159,138,107,.22);
    --open: #8fc9a3; --open-bg: rgba(143,201,163,.12);
    --closed: rgba(255,255,255,.45); --closed-bg: rgba(255,255,255,.06);
    --full: #e0b26a; --full-bg: rgba(224,178,106,.14);
    --danger: #e8837c; --danger-bg: rgba(232,131,124,.12);
    --radius: 2px;
  }
  * { box-sizing: border-box; }
  body { margin: 0; background: var(--bg); color: var(--text); font: 400 14px/1.45 'Montserrat', system-ui, sans-serif; -webkit-font-smoothing: antialiased; }
  button, input, select { font: inherit; color: inherit; }
  .hidden { display: none !important; }

  /* login */
  #login { min-height: 100vh; display: grid; place-items: center; padding: 16px; }
  #login form { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius); padding: 32px 28px; width: 100%; max-width: 380px; }
  #login .brand { display: block; width: 150px; height: auto; margin: 0 0 24px; }
  #login h1 { margin: 0 0 4px; font-size: 14px; font-weight: 600; letter-spacing: .1em; text-transform: uppercase; }
  #login p { margin: 0 0 20px; color: var(--muted); font-weight: 300; }

  header { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 24px; background: var(--header); border-bottom: 1px solid var(--line); position: sticky; top: 0; z-index: 2; }
  header h1 { margin: 0; display: flex; align-items: center; gap: 16px; font-size: 12px; font-weight: 500; letter-spacing: .14em; text-transform: uppercase; color: var(--muted); }
  header h1 img { height: 34px; width: auto; display: block; padding-right: 16px; border-right: 1px solid var(--line); }
  @media (max-width: 520px) { header h1 img { height: 26px; } }
  main { display: grid; grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr); gap: 20px; padding: 24px; max-width: 1280px; margin: 0 auto; }
  @media (max-width: 900px) { main { grid-template-columns: 1fr; padding: 12px; } header { padding: 12px 16px; } }
  .panel { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius); padding: 20px; }

  .btn { height: 38px; padding: 0 16px; border-radius: var(--radius); border: 1px solid var(--field-line); background: transparent; cursor: pointer; font-weight: 500; font-size: 12px; letter-spacing: .08em; text-transform: uppercase; white-space: nowrap; transition: border-color .15s, background .15s; }
  .btn:hover { border-color: var(--accent); }
  .btn.primary { background: var(--accent); border-color: var(--accent); color: #fff; }
  .btn.primary:hover { background: var(--accent-hover); border-color: var(--accent-hover); }
  .btn.open { background: var(--accent); border-color: var(--accent); color: #fff; }
  .btn.open:hover { background: var(--accent-hover); }
  .btn.close { color: var(--danger); border-color: var(--danger); }
  .btn.close:hover { background: var(--danger-bg); }
  .btn.danger { color: var(--danger); border-color: rgba(232,131,124,.45); height: 30px; padding: 0 10px; font-size: 11px; }
  .btn.danger:hover { background: var(--danger-bg); border-color: var(--danger); }
  .btn:disabled { opacity: .5; cursor: default; }
  input, select { height: 38px; padding: 0 10px; border: 1px solid var(--field-line); border-radius: var(--radius); background: transparent; outline: none; }
  select option { color: #141618; }
  input:focus, select:focus { border-color: var(--accent); }
  .full { width: 100%; }

  /* calendario */
  .cal-head { display: flex; align-items: center; gap: 8px; margin-bottom: 16px; }
  .cal-head h2 { margin: 0; font-size: 15px; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; flex: 1; }
  .icon-btn { width: 38px; padding: 0; font-size: 16px; }
  .grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
  .dow { font-size: 10px; font-weight: 500; color: var(--muted); text-transform: uppercase; letter-spacing: .14em; text-align: center; padding-bottom: 2px; }
  .cell { border: 1px solid var(--line); border-radius: var(--radius); padding: 6px 7px; min-height: 68px; background: var(--surface-2); cursor: pointer; text-align: left; display: flex; flex-direction: column; gap: 4px; transition: border-color .15s; }
  .cell:hover { border-color: var(--faint); }
  .cell.sel { border-color: var(--accent); box-shadow: inset 0 0 0 1px var(--accent); }
  .cell.past { opacity: .4; }
  .cell .n { font-weight: 600; font-size: 13px; }
  .cell.today .n { color: var(--accent); }
  .pill { font-size: 9px; font-weight: 600; text-transform: uppercase; letter-spacing: .08em; border-radius: var(--radius); padding: 1px 5px; align-self: flex-start; }
  .pill.open { color: var(--open); background: var(--open-bg); }
  .pill.closed { color: var(--closed); background: var(--closed-bg); }
  .pill.full { color: var(--full); background: var(--full-bg); }
  .pax { font-size: 11px; color: var(--muted); font-variant-numeric: tabular-nums; margin-top: auto; }
  .bar { height: 2px; background: var(--line); overflow: hidden; }
  .bar i { display: block; height: 100%; background: var(--accent); }
  @media (max-width: 520px) { .cell { min-height: 54px; padding: 4px; } .pill { font-size: 7px; padding: 0 3px; } .pax { font-size: 10px; } }

  /* giorno */
  .day-title { font-size: 18px; font-weight: 600; letter-spacing: .04em; margin: 0 0 4px; text-transform: capitalize; }
  .day-sub { color: var(--muted); font-weight: 300; font-size: 13px; margin: 0 0 18px; }
  .controls { display: flex; gap: 14px; flex-wrap: wrap; align-items: flex-end; padding-bottom: 18px; border-bottom: 1px solid var(--line); }
  .controls label { font-size: 10px; font-weight: 500; color: var(--muted); display: block; margin-bottom: 6px; letter-spacing: .12em; text-transform: uppercase; }
  .cap { display: flex; gap: 6px; }
  .cap input { width: 90px; }
  .slots-box { padding: 16px 0 2px; }
  .slots-head { display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; }
  .slots-head label { font-size: 10px; font-weight: 500; color: var(--muted); letter-spacing: .12em; text-transform: uppercase; margin: 0; }
  .slots-head .hint { font-size: 12px; font-weight: 300; color: var(--muted); flex: 1; }
  .linkbtn { background: none; border: 0; padding: 0; color: var(--accent); font: inherit; font-size: 12px; cursor: pointer; text-decoration: underline; text-underline-offset: 3px; }
  .aslots { display: grid; grid-template-columns: repeat(auto-fill, minmax(78px, 1fr)); gap: 6px; }
  .aslot { height: 48px; border: 1px solid var(--field-line); background: transparent; border-radius: var(--radius); cursor: pointer; font-variant-numeric: tabular-nums; line-height: 1.15; transition: border-color .15s, background .15s; }
  .aslot:hover { border-color: var(--accent); }
  .aslot b { display: block; font-size: 14px; font-weight: 600; }
  .aslot small { font-size: 9px; font-weight: 500; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); }
  .aslot.off { background: var(--full-bg); border-color: var(--full); }
  .aslot.off b { color: var(--full); text-decoration: line-through; }
  .aslot.off small { color: var(--full); }
  .aslot:disabled { opacity: .5; cursor: wait; }
    .cell .dep { display: block; margin-top: 2px; font-size: 10px; font-weight: 700; letter-spacing: .04em; color: #c9a86a; }
  .cell .so { font-size: 9px; color: var(--full); letter-spacing: .04em; white-space: nowrap; }
  .stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin: 18px 0; }
  .hd-left { display: flex; align-items: center; gap: 8px; min-width: 0; }
  .hd-actions { display: flex; gap: 8px; }
  .bk .meta, .bk .who { overflow-wrap: anywhere; }


  .stat { background: var(--surface-2); border: 1px solid var(--line); border-radius: var(--radius); padding: 12px; }
  .stat b { display: block; font-size: 24px; font-weight: 600; font-variant-numeric: tabular-nums; }
  .stat:first-child b { color: var(--accent); }
  .stat b small { font-size: 14px; font-weight: 500; color: var(--muted); }
  .arrival { display: flex; gap: 4px; }
  .arrival button { height: 28px; padding: 0 9px; border: 1px solid var(--field-line); border-radius: var(--radius); background: transparent; color: var(--muted); font: 600 10px/1 inherit; letter-spacing: .06em; text-transform: uppercase; cursor: pointer; white-space: nowrap; }
  .arrival button:hover { border-color: var(--accent); color: var(--ink); }
  .arrival button.on.yes { background: var(--open-bg); border-color: var(--open); color: var(--open); }
  .arrival button.on.no { background: var(--danger-bg); border-color: var(--danger); color: var(--danger); }
  .bk.arr-yes { box-shadow: inset 3px 0 0 var(--open); padding-left: 10px; }
  .bk.arr-no { box-shadow: inset 3px 0 0 var(--danger); padding-left: 10px; }
  .bk.arr-no .name { opacity: .6; }
  .stat span { font-size: 9px; font-weight: 500; color: var(--muted); text-transform: uppercase; letter-spacing: .1em; }
  @media (max-width: 520px) { .stats { grid-template-columns: repeat(2, 1fr); } }
  .warn { background: var(--full-bg); color: var(--full); border-radius: var(--radius); padding: 8px 12px; margin-bottom: 12px; font-size: 13px; }
  .list-head { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; }
  .list-head h3 { margin: 0; font-size: 12px; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; flex: 1; }
  .bk { display: grid; grid-template-columns: 1fr auto; gap: 4px 12px; padding: 14px 0; border-top: 1px solid var(--line); }
  .bk .name { font-weight: 600; }
  .bk .time { display: inline-block; min-width: 50px; margin-right: 10px; padding: 1px 6px; border: 1px solid var(--accent); border-radius: var(--radius); color: var(--accent); font-size: 13px; text-align: center; font-variant-numeric: tabular-nums; }
  .bk .meta { color: var(--muted); font-size: 12px; font-weight: 300; }
  .bk .meta a { color: inherit; }
  .bk .meta a:hover { color: var(--accent); }
  .bk .mailok { color: var(--accent); }
  .bk .right { text-align: right; display: flex; flex-direction: column; align-items: flex-end; gap: 6px; }
  .tag { font-size: 10px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; border-radius: var(--radius); padding: 2px 6px; }
  .tag.confirmed { color: var(--open); background: var(--open-bg); }
  .tag.refunded { color: var(--danger); background: var(--danger-bg); }
  .tag.pending { color: var(--full); background: var(--full-bg); }
  .tag.expired { color: var(--closed); background: var(--closed-bg); }
  .empty { color: var(--muted); font-weight: 300; padding: 28px 0; text-align: center; border-top: 1px solid var(--line); }
  /* schede Prenotazioni / Clienti */
  .tabs { display: flex; gap: 4px; margin-left: 8px; }
  .tab { height: 38px; padding: 0 16px; border: 1px solid transparent; background: none; color: var(--muted); cursor: pointer; font-size: 12px; font-weight: 600; letter-spacing: .1em; text-transform: uppercase; border-radius: var(--radius); }
  .tab:hover { color: var(--text); }
  .tab.on { color: var(--accent); border-color: var(--accent); }
  #customersView { grid-template-columns: minmax(0, 2.2fr) minmax(0, 1fr); }
  @media (max-width: 1000px) { #customersView { grid-template-columns: 1fr; } }
  .chips { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 14px; }
  .chip { height: 34px; padding: 0 12px; border: 1px solid var(--field-line); background: transparent; border-radius: var(--radius); cursor: pointer; font-size: 12px; font-weight: 500; }
  .chip b { color: var(--accent); margin-left: 6px; font-variant-numeric: tabular-nums; }
  .chip.on { border-color: var(--accent); background: var(--accent-soft); }
  .tools { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 14px; }
  .tools input[type=search] { flex: 1; min-width: 180px; }
  .check { display: flex; gap: 8px; align-items: center; font-size: 12px; color: var(--muted); cursor: pointer; }
  .check input { width: 16px; height: 16px; accent-color: #9f8a6b; }
  .linkmaker { padding: 12px; border: 1px solid var(--line); }
  .linkmaker input[type=number] { width: 120px; } .linkmaker input[type=text] { width: 190px; } .linkmaker .lkurl { flex: 1; min-width: 220px; color: var(--accent); }
  #paymentsView select { height: 38px; }
  @media (max-width: 640px) { .linkmaker input { width: 100% !important; flex: 1 1 100%; } }
  .notice { background: var(--full-bg); color: var(--full); border-radius: var(--radius); padding: 10px 14px; margin-bottom: 14px; font-size: 13px; line-height: 1.5; }
  .ctable { width: 100%; border-collapse: collapse; font-size: 13px; }
  .ctable th { text-align: left; font-size: 10px; font-weight: 600; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); padding: 8px 8px; border-bottom: 1px solid var(--line); white-space: nowrap; }
  .ctable td { padding: 10px 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
  .ctable td.num { text-align: right; font-variant-numeric: tabular-nums; }
  .ctable .sub { color: var(--muted); font-size: 12px; font-weight: 300; }
  .ctable a { color: inherit; }
  .yes { color: var(--open); font-weight: 600; font-size: 11px; letter-spacing: .06em; text-transform: uppercase; }
  .no { color: var(--muted); font-size: 11px; }
  .linkbtn { background: none; border: 0; padding: 0; color: var(--danger); font-size: 11px; cursor: pointer; text-decoration: underline; }
  .linkbtn.act { color: var(--accent); font-size: 12px; }
  .scroll { overflow-x: auto; }
  .seg-help { font-size: 12px; color: var(--muted); line-height: 1.7; margin: 0; padding-left: 18px; }
  .toast { position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%); background: var(--accent); color: #fff; padding: 10px 18px; border-radius: var(--radius); font-weight: 500; z-index: 10; max-width: calc(100% - 32px); }
  .toast.err { background: #b3261e; }
  /* smartphone */
  @media (max-width: 700px) {
    header { position: static; flex-wrap: wrap; padding: 10px 12px; gap: 10px; }
    header h1 img { height: 24px; padding-right: 10px; }
    .hd-left { width: 100%; justify-content: space-between; }
    .tabs { margin-left: 0; }
    .tab { height: 34px; padding: 0 10px; font-size: 11px; }
    .hd-actions { width: 100%; overflow-x: auto; scrollbar-width: none; }
    .hd-actions .btn { height: 32px; padding: 0 10px; font-size: 10.5px; flex: 0 0 auto; }
    main, #customersView { grid-template-columns: minmax(0, 1fr); padding: 10px; gap: 12px; }
    .panel { padding: 14px 12px; }
    .cal-head { flex-wrap: wrap; row-gap: 10px; }
    .cal-head h2 { order: 2; text-align: center; font-size: 13px; }
    #prev { order: 1; } #next { order: 3; }
    #randomSO { order: 4; flex: 1; } #todayBtn { order: 5; }
    .grid { gap: 4px; }
    .dow { font-size: 9px; letter-spacing: .04em; }
    .cell .so { white-space: normal; font-size: 8px; line-height: 1.15; display: block; }
    .so-l { display: none; }
    .aslots { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .aslot { height: 44px; }
    .aslot b { font-size: 13px; }
    .slots-head .hint { flex-basis: 100%; order: 3; font-size: 11.5px; }
    .day-title { font-size: 18px; }
    .controls > * { flex: 1 1 140px; }
    .ctable td.empty { text-align: left; }
    .bk { grid-template-columns: minmax(0, 1fr); }
    .bk .right { flex-direction: row; flex-wrap: wrap; align-items: center; justify-content: flex-start; gap: 6px 8px; }
    .arrival button { height: 32px; padding: 0 12px; }
    .bk .right .btn.danger { height: 32px; }
    .stat { padding: 12px 14px; }
  }
</style>
</head>
<body>

<section id="login">
  <form id="loginForm">
    <img class="brand" src="<?= $hv($panelLogo) ?>" alt="<?= $hv($venueName) ?>">
    <h1><?= $payOnly ? 'Pannello pagamenti' : 'Pannello prenotazioni' ?></h1>
    <p>Inserisci il codice di accesso.</p>
    <input id="token" type="password" class="full" placeholder="Codice admin" autocomplete="current-password" required>
    <p id="loginErr" style="color:var(--danger);margin:8px 0 0;min-height:1em"></p>
    <button class="btn primary full" style="margin-top:8px">Entra</button>
  </form>
</section>

<section id="app" class="hidden">
  <header>
    <div class="hd-left">
      <h1><img src="<?= $hv($panelLogo) ?>" alt="<?= $hv($venueName) ?>"></h1>
      <nav class="tabs"><?php if (!$payOnly): ?><button class="tab on" data-view="bookingsView">Prenotazioni</button><button class="tab" data-view="customersView">Clienti</button><?php endif; ?><button class="tab<?= $payOnly ? ' on' : '' ?>" data-view="paymentsView">Pagamenti</button></nav>
    </div>
    <div class="hd-actions">
      <button class="btn hidden" id="connectBtn" title="Collega l'account Stripe di Justme alla piattaforma CDS (transaction fee)">Collega Stripe</button>
      <button class="btn<?= $payOnly ? ' hidden' : '' ?>" id="testEvent" title="Invia una notifica di prova al relay WhatsApp (events_url)">Notifica di prova</button>
      <button class="btn" id="testMail" title="Invia un'email di esempio per verificare che arrivino">Email di prova</button>
      <button class="btn" id="refresh">Aggiorna</button>
      <button class="btn" id="logout">Esci</button>
    </div>
  </header>
  <main id="bookingsView">
    <div class="panel">
      <div class="cal-head">
        <button class="btn icon-btn" id="prev" aria-label="Mese precedente">‹</button>
        <h2 id="monthLabel"></h2>
        <button class="btn" id="randomSO" title="Segna 2-3 orari sold out a caso in ogni serata aperta che non ne ha già">Sold out casuali</button>
        <button class="btn" id="todayBtn">Oggi</button>
        <button class="btn icon-btn" id="next" aria-label="Mese successivo">›</button>
      </div>
      <div class="grid" id="grid"></div>
    </div>

    <div class="panel" id="dayPanel">
      <p class="day-title" id="dayTitle"></p>
      <p class="day-sub" id="daySub"></p>
      <div class="controls">
        <div><label>Prenotazioni online</label><button class="btn" id="toggle"></button></div>
        <div>
          <label for="capacity">Posti (pax) disponibili</label>
          <div class="cap"><input id="capacity" type="number" min="0" max="2000" inputmode="numeric"><button class="btn primary" id="saveCap">Salva</button></div>
        </div>
        <div>
          <label for="deposit">Anticipo a persona (€) – giornata speciale</label>
          <div class="cap"><input id="deposit" type="number" min="0" max="5000" step="1" inputmode="numeric" placeholder="tariffa normale"><button class="btn primary" id="saveDep">Salva</button></div>
        </div>
      </div>
      <div class="slots-box">
        <div class="slots-head">
          <label>Orari di arrivo</label>
          <span class="hint">Tocca un orario per segnarlo sold out o riaprirlo. Sotto: pax già prenotati.</span>
          <button class="linkbtn act hidden" id="slotsReopen" type="button">Riapri tutti</button>
        </div>
        <div class="aslots" id="aslots"></div>
      </div>
      <div class="stats">
        <div class="stat"><b id="sArr">0</b><span>Presentati (pax)</span></div>
        <div class="stat"><b id="sRef">0</b><span>Rimborsate</span></div>
        <div class="stat"><b id="sRem">0</b><span>Liberi</span></div>
        <div class="stat"><b id="sCount">0</b><span>Prenotazioni</span></div>
      </div>
      <div id="warn" class="warn hidden"></div>
      <div class="list-head">
        <h3>Prenotazioni</h3>
        <select id="statusFilter">
          <option value="confirmed">Attive</option>
          <option value="refunded">Rimborsate</option>
          <option value="pending">In pagamento</option>
          <option value="all">Tutte</option>
        </select>
      </div>
      <div id="list"></div>
    </div>
  </main>

  <main id="customersView" class="hidden">
    <div class="panel">
      <div class="chips" id="chips"></div>
      <div class="tools">
        <input type="search" id="cq" placeholder="Cerca nome, email o telefono">
        <label class="check"><input type="checkbox" id="consentOnly" checked> Solo con consenso marketing</label>
        <button class="btn primary" id="exportMc" title="CSV da importare in Mailchimp (Audience → Import contacts)">Esporta per Mailchimp</button>
        <button class="btn" id="exportXl">Esporta Excel</button>
      </div>
      <div id="privacyNotice" class="notice hidden">Manca il link all'informativa privacy: il sito non ha ancora una pagina dedicata. Pubblicala e imposta <b>privacy_url</b> in config.php prima di usare i contatti per campagne.</div>
      <div class="scroll"><table class="ctable"><thead><tr>
        <th>Cliente</th><th>Contatti</th><th>Paese</th><th style="text-align:right">Visite</th><th style="text-align:right">Coperti</th><th>Ultima visita</th><th>Consenso</th>
      </tr></thead><tbody id="customers"></tbody></table></div>
      <p class="day-sub" id="cfoot" style="margin:14px 0 0"></p>
    </div>
    <div style="display:flex;flex-direction:column;gap:20px">
      <div class="panel">
        <div class="list-head"><h3>Campagne</h3></div>
        <p class="day-sub" style="margin:0 0 10px">Prenotazioni arrivate da link con <b>?utm_campaign=nome</b> (o <b>?src=nome</b>) sulla pagina di prenotazione.</p>
        <div class="scroll"><table class="ctable"><thead><tr><th>Provenienza</th><th style="text-align:right">Pren.</th><th style="text-align:right">Coperti</th><th style="text-align:right">Anticipi</th></tr></thead><tbody id="campaigns"></tbody></table></div>
      </div>
      <div class="panel">
        <div class="list-head"><h3>Come sono calcolati i segmenti</h3></div>
        <ul class="seg-help">
          <li><b>Abituali</b>: almeno 2 prenotazioni pagate</li>
          <li><b>Da riconquistare</b>: nessuna prenotazione da 90 giorni</li>
          <li><b>Turisti e stranieri</b>: prefisso estero o lingua inglese</li>
          <li><b>Gruppi</b>: almeno una prenotazione da 6 o più ospiti</li>
          <li><b>Weekend</b>: prenotano soprattutto venerdì e sabato</li>
          <li><b>Infrasettimanali</b>: prenotano soprattutto da martedì a giovedì</li>
        </ul>
      </div>
    </div>
  </main>

  <main id="paymentsView" class="hidden" style="display:none">
    <div class="panel">
      <div class="stats">
        <div class="stat"><b id="pPaidEur">0</b><span>Incassato</span></div>
        <div class="stat"><b id="pPaidN">0</b><span>Pagamenti</span></div>
        <div class="stat"><b id="pRefEur">0</b><span>Rimborsato</span></div>
        <div class="stat"><b id="pRefN">0</b><span>Rimborsi</span></div>
      </div>
      <div class="tools linkmaker">
        <input type="number" id="lkAmount" min="15" max="999999" step="1" inputmode="numeric" placeholder="Importo €">
        <input type="text" id="lkIssuer" maxlength="30" placeholder="Nickname (facoltativo)">
        <button class="btn primary" id="lkMake">Crea link</button>
        <input type="text" id="lkUrl" readonly placeholder="Il link di pagamento comparirà qui" class="lkurl">
        <button class="btn" id="lkCopy" disabled>Copia</button>
      </div>
      <div class="tools">
        <input type="search" id="pq" placeholder="Cerca nome, email, telefono o nickname">
        <select id="pStatus"><option value="all">Pagati e rimborsati</option><option value="paid">Solo pagati</option><option value="refunded">Solo rimborsati</option></select>
      </div>
      <div class="scroll"><table class="ctable"><thead><tr>
        <th>Pagato il</th><th>Cliente</th><th>Contatti</th><th>Data evento</th><th>Emesso da</th><th style="text-align:right">Importo</th><th>Stato</th><th></th>
      </tr></thead><tbody id="payments"></tbody></table></div>
      <p class="day-sub" id="pfoot" style="margin:14px 0 0"></p>
    </div>
  </main>
</section>

<script>
  const PAY_ONLY = <?= $payOnly ? 'true' : 'false' ?>;
(() => {
  const $ = (id) => document.getElementById(id);
  const MONTHS = ['gennaio','febbraio','marzo','aprile','maggio','giugno','luglio','agosto','settembre','ottobre','novembre','dicembre'];
  const pad = (n) => String(n).padStart(2, '0');
  const iso = (y, m, d) => `${y}-${pad(m + 1)}-${pad(d)}`;
  const eur = (n) => new Intl.NumberFormat('it-IT', { style: 'currency', currency: 'EUR' }).format(n);
  const longDate = (d) => new Intl.DateTimeFormat('it-IT', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(d + 'T12:00:00Z'));
  const dt = (s) => s ? new Intl.DateTimeFormat('it-IT', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Rome' }).format(new Date(s)) : '';
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const STATUS = { confirmed: 'Confermata', refunded: 'Rimborsata', pending: 'In pagamento', expired: 'Scaduta' };

  let token = '';
  try { token = localStorage.getItem('jm_admin_token') || ''; } catch {}
  const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Rome' }).format(new Date());
  let view = { y: +today.slice(0, 4), m: +today.slice(5, 7) - 1 };
  let selected = today;
  let days = {};

  function toast(msg, err) {
    const t = document.createElement('div');
    t.className = 'toast' + (err ? ' err' : '');
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), err ? 9000 : 4000);
  }

  async function api(action, query = '', body) {
    const r = await fetch(`api.php?action=admin_${action}${query}`, {
      method: body ? 'POST' : 'GET',
      headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + token, 'X-Admin-Token': token },
      body: body ? JSON.stringify(body) : undefined,
    });
    const data = await r.json().catch(() => ({}));
    if (r.status === 401) { logout(); throw new Error('Sessione scaduta'); }
    if (!r.ok) throw new Error(data.error || 'Errore');
    return data;
  }

  function logout() {
    token = '';
    try { localStorage.removeItem('jm_admin_token'); } catch {}
    $('app').classList.add('hidden');
    $('login').classList.remove('hidden');
  }

  $('loginForm').onsubmit = async (e) => {
    e.preventDefault();
    token = $('token').value.trim();
    try {
      await (PAY_ONLY ? api('payments', '&status=') : api('day', `&date=${today}`));
      try { localStorage.setItem('jm_admin_token', token); } catch {}
      start();
    } catch (err) { $('loginErr').textContent = 'Codice non valido'; }
  };
  $('logout').onclick = logout;

  function start() {
    $('login').classList.add('hidden');
    $('app').classList.remove('hidden');
    if (PAY_ONLY) document.querySelector('.tab[data-view="paymentsView"]').onclick(); else loadMonth().then(() => loadDay(selected));
    api('connect_status').then((c) => $('connectBtn').classList.toggle('hidden', !c.clientIdSet || c.connected)).catch(() => {});
  }
  $('testEvent').onclick = async () => {
    const btn = $('testEvent'); btn.disabled = true;
    try { const r = await api('test_event', '', {}); toast(`Notifica inviata al relay (${r.info})`); }
    catch (e) { toast(e.message, true); }
    finally { btn.disabled = false; }
  };
  $('connectBtn').onclick = async () => {
    try { location.href = (await api('connect_url')).url; } catch (e) { toast(e.message, true); }
  };

  async function loadMonth() {
    const { y, m } = view;
    $('monthLabel').textContent = `${MONTHS[m]} ${y}`;
    const n = new Date(Date.UTC(y, m + 1, 0)).getUTCDate();
    const { days: list } = await api('calendar', `&from=${iso(y, m, 1)}&to=${iso(y, m, n)}`);
    list.forEach((d) => (days[d.date] = d));
    const grid = $('grid');
    grid.innerHTML = ['lun','mar','mer','gio','ven','sab','dom'].map((d) => `<div class="dow">${d}</div>`).join('');
    const offset = (new Date(Date.UTC(y, m, 1)).getUTCDay() + 6) % 7;
    grid.insertAdjacentHTML('beforeend', '<span></span>'.repeat(offset));
    for (const d of list) {
      const used = d.confirmedPax + d.pendingPax;
      const full = d.open && d.remaining <= 0;
      const pct = d.capacity ? Math.min(100, (used / d.capacity) * 100) : 0;
      const b = document.createElement('button');
      b.className = 'cell' + (d.date === selected ? ' sel' : '') + (d.date === today ? ' today' : '') + (d.date < today ? ' past' : '');
      b.dataset.date = d.date;
      b.innerHTML = `<span class="n">${+d.date.slice(8)}</span>
        <span class="pill ${full ? 'full' : d.open ? 'open' : 'closed'}">${full ? 'Completo' : d.open ? 'Aperto' : 'Chiuso'}</span>${d.depositSpecial ? `<span class="dep" title="Giornata speciale: anticipo ${eur(d.depositEur)} a persona">€${Math.round(d.depositEur)}</span>` : ''}
        <span class="pax">${d.confirmedPax}/${d.capacity}</span><span class="bar"><i style="width:${pct}%"></i></span>${d.open && d.closedSlots?.length ? `<span class="so">${d.closedSlots.length}<span class="so-l"> orari</span> sold out</span>` : ''}`;
      b.onclick = () => loadDay(d.date);
      grid.appendChild(b);
    }
  }

  async function loadDay(date) {
    selected = date;
    document.querySelectorAll('.cell').forEach((c) => c.classList.toggle('sel', c.dataset.date === date));
    const d = await api('day', `&date=${date}`);
    days[date] = d;
    renderDay(d);
    await loadList();
  }

  function renderDay(d, warning) {
    $('dayTitle').textContent = longDate(d.date);
    $('daySub').textContent = (d.custom ? 'Impostazioni personalizzate' : 'Impostazioni predefinite (non ancora modificato)') + (d.depositEur ? ` · anticipo ${eur(d.depositEur)} a persona${d.depositSpecial ? ' (giornata speciale' + (d.depositSpecialEur == null ? ', dal config' : '') + ')' : ''}` : '');
    $('deposit').value = d.depositSpecialEur ?? '';
    const t = $('toggle');
    t.textContent = d.open ? 'Chiudi prenotazioni' : 'Apri prenotazioni';
    t.className = 'btn ' + (d.open ? 'close' : 'open');
    $('capacity').value = d.capacity;
    $('sArr').innerHTML = `${d.arrivedPax ?? 0}<small>/${d.confirmedPax}</small>`;
    $('sArr').title = `${d.arrivedBookings ?? 0} tavoli presentati, ${d.noShowBookings ?? 0} non presentati (${d.noShowPax ?? 0} pax), su ${d.confirmedPax} pax confermati`;
    $('sRef').innerHTML = `${d.refundedBookings ?? 0}${d.refundedPax ? `<small> · ${d.refundedPax} pax</small>` : ''}`;
    $('sRem').textContent = d.remaining;
    $('sCount').textContent = d.confirmedBookings;
    $('warn').classList.toggle('hidden', !warning);
    $('warn').textContent = warning || '';
    renderSlots(d);
  }

  function renderSlots(d) {
    const closed = new Set(d.closedSlots || []);
    const box = $('aslots');
    box.innerHTML = '';
    for (const s of d.arrivalSlots || []) {
      const off = closed.has(s);
      const pax = (d.slotGuests || {})[s] || 0;
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'aslot' + (off ? ' off' : '');
      b.title = off ? 'Sold out: tocca per riaprire' : 'Tocca per segnare sold out';
      b.innerHTML = `<b>${s}</b><small>${off ? 'Sold out' : pax ? pax + ' pax' : '—'}</small>`;
      b.onclick = () => {
        const next = new Set(closed);
        off ? next.delete(s) : next.add(s);
        box.querySelectorAll('.aslot').forEach((x) => (x.disabled = true));
        updateDay({ closedSlots: [...next] }, off ? `Orario ${s} riaperto` : `Orario ${s} sold out`);
      };
      box.appendChild(b);
    }
    $('slotsReopen').classList.toggle('hidden', closed.size === 0);
  }
  $('randomSO').onclick = async () => {
    if (!confirm('Segnare 2-3 orari sold out a caso in tutte le serate aperte, da oggi all\'ultima data prenotabile?\n\nLe serate che hanno già orari sold out e gli orari con prenotazioni non vengono toccati. Puoi riaprirli quando vuoi dal giorno ("Riapri tutti").')) return;
    try {
      const r = await api('random_sold_out', '', {});
      toast(r.days ? `${r.slots} orari sold out in ${r.days} serate` : 'Nessuna serata da modificare');
      await loadMonth();
      if (selected) loadDay(selected);
    } catch (e) { toast(e.message, true); }
  };
  $('slotsReopen').onclick = () => updateDay({ closedSlots: [] }, 'Tutti gli orari riaperti');

  async function updateDay(body, msg) {
    try {
      const d = await api('set_day', '', { date: selected, ...body });
      days[selected] = d;
      renderDay(d, d.warning);
      toast(msg || (body.open === undefined ? 'Posti aggiornati' : d.open ? 'Prenotazioni aperte' : 'Prenotazioni chiuse'));
      loadMonth();
    } catch (e) { toast(e.message, true); if (days[selected]) renderSlots(days[selected]); }
  }
  $('toggle').onclick = () => updateDay({ open: !days[selected]?.open });
  $('saveCap').onclick = () => {
    const v = Number($('capacity').value);
    if (!Number.isInteger(v) || v < 0) return toast('Numero di posti non valido', true);
    updateDay({ capacity: v });
  };
  $('capacity').onkeydown = (e) => { if (e.key === 'Enter') $('saveCap').click(); };
  // anticipo speciale della giornata: vuoto o 0 = torna alla tariffa normale
  $('saveDep').onclick = () => {
    const raw = $('deposit').value.trim(), v = Number(raw);
    if (raw !== '' && (!Number.isFinite(v) || v < 0 || v > 5000)) return toast('Importo non valido', true);
    updateDay({ depositEur: raw === '' || v === 0 ? null : v }, raw === '' || v === 0 ? 'Anticipo: tariffa normale' : `Anticipo della giornata: ${eur(v)} a persona`);
  };
  $('deposit').onkeydown = (e) => { if (e.key === 'Enter') $('saveDep').click(); };

  async function loadList() {
    const status = $('statusFilter').value;
    const { bookings } = await api('bookings', `&date=${selected}&status=${status}`);
    const el = $('list');
    if (!bookings.length) { el.innerHTML = '<div class="empty">Nessuna prenotazione</div>'; return; }
    el.innerHTML = bookings.map((b) => `
      <div class="bk${b.status === 'confirmed' && b.arrived ? ' arr-' + b.arrived : ''}">
        <div>
          <div class="name">${b.arrivalTime ? `<span class="time">${esc(b.arrivalTime)}</span>` : ''}${esc(b.firstName)} ${esc(b.lastName)} · ${b.guests} pax</div>
          <div class="meta"><a href="mailto:${esc(b.email)}">${esc(b.email)}</a>${b.phone ? ` · <a href="tel:${esc(b.phone)}">${esc(b.phone)}</a>` : ''}</div>
          <div class="meta">${b.mailConfirmAt ? '<span class="mailok" title="Email di conferma inviata al cliente">✉ email inviata</span> · ' : ''}${b.status === 'confirmed' || b.status === 'refunded' ? 'Pagato' : 'Non pagato'} ${eur(b.amountEur)}${b.feeEur ? ` + fee ${eur(b.feeEur)}` : ''} · ${dt(b.confirmedAt || b.createdAt)} · <span title="ID">${esc(b.id)}</span></div>
          ${b.status === 'confirmed' ? `<div class="meta"><button class="linkbtn act" data-edit-email="${esc(b.id)}" data-email="${esc(b.email)}" type="button">Correggi email</button> · <button class="linkbtn act" data-resend="${esc(b.id)}" data-email="${esc(b.email)}" type="button">Reinvia conferma</button></div>` : ''}
        </div>
        <div class="right">
          <span class="tag ${b.status}">${STATUS[b.status] || b.status}</span>
          ${b.status === 'confirmed' ? `<div class="arrival" role="group" aria-label="Presenza">
            <button type="button" class="yes${b.arrived === 'yes' ? ' on' : ''}" data-arrival="${esc(b.id)}" data-v="yes" title="${b.arrived === 'yes' ? 'Presentato: tocca per annullare' : 'Segna come presentato'}">✓ Arrivato</button>
            <button type="button" class="no${b.arrived === 'no' ? ' on' : ''}" data-arrival="${esc(b.id)}" data-v="no" title="${b.arrived === 'no' ? 'Non presentato: tocca per annullare' : 'Segna come non presentato'}">✗ No show</button>
          </div>` : ''}
          ${b.status === 'confirmed' ? `<button class="btn danger" data-refund="${esc(b.id)}" data-name="${esc(b.firstName + ' ' + b.lastName)}" data-amount="${b.amountEur}" data-fee="${b.feeEur || 0}" data-free="${b.freeCancel ? 1 : 0}">Rimborsa</button>` : ''}
          ${b.status === 'refunded' ? `<span class="meta">${dt(b.refundedAt)}</span>` : ''}
        </div>
      </div>`).join('');
    el.querySelectorAll('[data-refund]').forEach((btn) => (btn.onclick = () => refund(btn)));
    el.querySelectorAll('[data-edit-email]').forEach((btn) => (btn.onclick = () => editEmail(btn)));
    el.querySelectorAll('[data-resend]').forEach((btn) => (btn.onclick = () => resend(btn)));
    el.querySelectorAll('[data-arrival]').forEach((btn) => (btn.onclick = () => setArrival(btn)));
  }

  async function setArrival(btn) {
    const value = btn.classList.contains('on') ? null : btn.dataset.v; // ritocco = annulla
    btn.parentElement.querySelectorAll('button').forEach((x) => (x.disabled = true));
    try {
      const r = await api('set_arrival', '', { id: btn.dataset.arrival, arrived: value });
      days[selected] = { ...days[selected], ...r.day };
      renderDay(days[selected]);
      toast(value === 'yes' ? 'Segnato come arrivato' : value === 'no' ? 'Segnato come non presentato' : 'Presenza annullata');
      loadList();
    } catch (e) { toast(e.message, true); loadList(); }
  }
  $('statusFilter').onchange = loadList;

  async function editEmail(btn) {
    const next = prompt('Email corretta del cliente:', btn.dataset.email);
    if (next === null || next.trim() === '' || next.trim().toLowerCase() === btn.dataset.email) return;
    const resend = confirm(`Salvo ${next.trim()} come email della prenotazione.\n\nVuoi anche reinviare subito la conferma a questo indirizzo?`);
    try {
      const r = await api('update_booking', '', { id: btn.dataset.editEmail, email: next.trim(), resend });
      toast(r.resentTo ? `Email corretta e conferma inviata a ${r.resentTo}` : 'Email corretta');
      loadDay(selected);
    } catch (e) { toast(e.message, true); loadDay(selected); }
  }

  async function resend(btn) {
    if (!confirm(`Reinviare l'email di conferma a ${btn.dataset.email}?`)) return;
    try {
      const r = await api('update_booking', '', { id: btn.dataset.resend, resend: true });
      toast(`Conferma inviata a ${r.resentTo}`);
      loadDay(selected);
    } catch (e) { toast(e.message, true); }
  }

  async function refund(btn) {
    const { refund: id, name, amount, fee, free } = btn.dataset;
    const policyLine = free === '1' ? '' : `\n\n⚠ Fuori policy: il termine per la cancellazione gratuita è scaduto e l'anticipo non sarebbe rimborsabile. Rimborsi comunque?`;
    const feeLine = +fee ? `\nLa transaction fee di ${eur(+fee)} non viene rimborsata.` : '';
    if (!confirm(`Rimborsare l'anticipo di ${eur(+amount)} a ${name}?${feeLine}${policyLine}\n\nI posti tornano disponibili. L'operazione non si può annullare.`)) return;
    btn.disabled = true; btn.textContent = 'Rimborso…';
    try {
      await api('refund', '', { id });
      toast(`Rimborso di ${eur(+amount)} effettuato`);
      await loadDay(selected);
      loadMonth();
    } catch (e) { toast(e.message, true); btn.disabled = false; btn.textContent = 'Rimborsa'; }
  }

  const shift = (k) => { view.m += k; if (view.m < 0) { view.m = 11; view.y--; } if (view.m > 11) { view.m = 0; view.y++; } loadMonth(); };
  $('prev').onclick = () => shift(-1);
  $('next').onclick = () => shift(1);
  $('todayBtn').onclick = () => { view = { y: +today.slice(0, 4), m: +today.slice(5, 7) - 1 }; loadMonth().then(() => loadDay(today)); };
  $('testMail').onclick = async () => {
    let last = '';
    try { last = localStorage.getItem('jm_test_mail') || ''; } catch {}
    const to = (prompt("Indirizzo a cui inviare l'email di prova (conferma prenotazione):", last) || '').trim();
    if (!to) return;
    try { localStorage.setItem('jm_test_mail', to); } catch {}
    const btn = $('testMail'); btn.disabled = true;
    try {
      const r = await api('test_email', '', { to, kind: 'confirmed', lang: 'it' });
      toast(`Email di prova inviata a ${r.to} (via ${r.via}): controlla anche lo spam`);
    } catch (e) { toast(e.message, true); }
    btn.disabled = false;
  };
  $('refresh').onclick = () => (currentView === 'customersView' ? loadCustomers() : currentView === 'paymentsView' ? loadPayments() : loadMonth().then(() => loadDay(selected)));

  // ---------------------------------------------------------------- Clienti
  let currentView = PAY_ONLY ? 'paymentsView' : 'bookingsView';
  let segment = 'all';
  const FLAG = (cc) => cc && /^[A-Z]{2}$/.test(cc) ? String.fromCodePoint(...[...cc].map((c) => 127397 + c.charCodeAt(0))) + ' ' + cc : '—';
  const dshort = (d) => d ? new Intl.DateTimeFormat('it-IT', { day: '2-digit', month: '2-digit', year: '2-digit', timeZone: 'UTC' }).format(new Date(d + 'T12:00:00Z')) : '—';

  document.querySelectorAll('.tab').forEach((t) => (t.onclick = () => {
    currentView = t.dataset.view;
    document.querySelectorAll('.tab').forEach((x) => x.classList.toggle('on', x === t));
    $('bookingsView').classList.toggle('hidden', currentView !== 'bookingsView');
    $('customersView').classList.toggle('hidden', currentView !== 'customersView');
    $('customersView').style.display = currentView === 'customersView' ? 'grid' : '';
    $('paymentsView').classList.toggle('hidden', currentView !== 'paymentsView');
    $('paymentsView').style.display = currentView === 'paymentsView' ? 'block' : 'none';
    if (currentView === 'customersView') { loadCustomers(); loadCampaigns(); }
    if (currentView === 'paymentsView') loadPayments();
  }));

  // ---------------------------------------------------------------- link di pagamento
  let payBase = '';
  async function loadPayments() {
    try {
      const d = await api('payments', `&status=${$('pStatus').value}&q=${encodeURIComponent($('pq').value.trim())}`);
      payBase = d.baseUrl; $('lkAmount').min = d.minEur; $('lkAmount').max = d.maxEur;
      $('pPaidEur').textContent = eur(d.paidEur); $('pPaidN').textContent = d.paidCount;
      $('pRefEur').textContent = eur(d.refundedEur); $('pRefN').textContent = d.refundedCount;
      $('payments').innerHTML = d.payments.length ? d.payments.map((p) => `<tr>
        <td>${esc(dt(p.paidAt))}</td>
        <td><b>${esc(p.firstName)} ${esc(p.lastName)}</b><div class="sub">${esc(p.id)}</div></td>
        <td><a href="mailto:${esc(p.email)}">${esc(p.email)}</a><div class="sub"><a href="tel:${esc(p.phone)}">${esc(p.phone)}</a></div></td>
        <td>${esc(dshort(p.eventDate))}</td>
        <td>${esc(p.issuer || '—')}</td>
        <td class="num"><b>${eur(p.amountEur)}</b>${p.feeEur ? `<div class="sub">+ ${eur(p.feeEur)} fee</div>` : ''}</td>
        <td>${p.status === 'refunded' ? `Rimborsato<div class="sub">${esc(dt(p.refundedAt))}</div>` : 'Pagato'}</td>
        <td>${p.status === 'paid' ? `<button class="btn" data-refund-pay="${esc(p.id)}" data-label="${esc(p.firstName + ' ' + p.lastName + ' – ' + eur(p.amountEur))}">Rimborsa</button>` : ''}</td>
      </tr>`).join('') : '<tr><td colspan="8" class="empty">Nessun pagamento</td></tr>';
      $('pfoot').textContent = d.count ? `${d.count} pagamenti in elenco` : '';
    } catch (e) { toast(e.message, true); }
  }
  let pqTimer;
  $('pq').oninput = () => { clearTimeout(pqTimer); pqTimer = setTimeout(loadPayments, 300); };
  $('pStatus').onchange = loadPayments;
  $('payments').onclick = async (ev) => {
    const b = ev.target.closest('[data-refund-pay]');
    if (!b) return;
    if (!confirm(`Rimborsare il pagamento?\n\n${b.dataset.label}\n\nL'importo torna al cliente e l'operazione non si può annullare.`)) return;
    b.disabled = true;
    try { await api('payment_refund', '', { id: b.dataset.refundPay }); toast('Pagamento rimborsato'); }
    catch (e) { toast(e.message, true); }
    loadPayments();
  };
  $('lkMake').onclick = () => {
    const n = Number($('lkAmount').value), nick = $('lkIssuer').value.trim();
    const min = Number($('lkAmount').min), max = Number($('lkAmount').max);
    if (!Number.isInteger(n) || n < min || n > max) return toast(`Importo in euro interi, minimo ${min}`, true);
    if (nick && !/^[A-Za-z0-9_-]{1,30}$/.test(nick)) return toast('Nickname: solo lettere, numeri, trattino e underscore', true);
    $('lkUrl').value = `${payBase}/${nick ? nick.toLowerCase() + '/' : ''}${n}`;
    $('lkCopy').disabled = false; $('lkUrl').select();
  };
  $('lkCopy').onclick = async () => {
    try { await navigator.clipboard.writeText($('lkUrl').value); toast('Link copiato'); } catch { $('lkUrl').select(); document.execCommand('copy'); toast('Link copiato'); }
  };

  function customerQuery() {
    return `&segment=${segment}&consent=${$('consentOnly').checked ? 1 : 0}&q=${encodeURIComponent($('cq').value.trim())}`;
  }

  async function loadCustomers() {
    try {
      const r = await api('customers', customerQuery());
      $('privacyNotice').classList.toggle('hidden', r.privacyConfigured);
      $('chips').innerHTML = Object.entries(r.segments).filter(([k]) => k !== 'consent').map(([k, v]) =>
        `<button class="chip${k === segment ? ' on' : ''}" data-seg="${k}">${esc(v.label)}<b>${v.count}</b></button>`).join('');
      $('chips').querySelectorAll('.chip').forEach((c) => (c.onclick = () => { segment = c.dataset.seg; loadCustomers(); }));
      $('customers').innerHTML = r.customers.length ? r.customers.map((c) => `
        <tr>
          <td><b>${esc(c.firstName)} ${esc(c.lastName)}</b><div class="sub">${esc(c.language || (c.lang === 'en' ? 'Inglese' : 'Italiano'))}${c.maxGuests >= 6 ? ' · gruppo fino a ' + c.maxGuests : ''}</div></td>
          <td><a href="mailto:${esc(c.email)}">${esc(c.email)}</a><div class="sub"><a href="tel:${esc(c.phone)}">${esc(c.phone || '')}</a></div></td>
          <td>${FLAG(c.country)}</td>
          <td class="num">${c.visits}</td>
          <td class="num">${c.totalGuests}</td>
          <td>${dshort(c.lastVisit)}<div class="sub">dal ${dshort(c.firstVisit)}</div></td>
          <td>${c.marketingConsent ? `<span class="yes">✓ Sì</span><div class="sub">${dt(c.consentAt)} · <button class="linkbtn" data-revoke="${esc(c.email)}">revoca</button></div>`
                                  : `<span class="no">${c.unsubscribedAt ? 'Revocato ' + dt(c.unsubscribedAt) : 'No'}</span>`}</td>
        </tr>`).join('') : '<tr><td colspan="7" class="empty">Nessun cliente in questo segmento</td></tr>';
      $('customers').querySelectorAll('[data-revoke]').forEach((b) => (b.onclick = () => revokeConsent(b.dataset.revoke)));
      $('cfoot').textContent = `${r.count} clienti mostrati${$('consentOnly').checked ? ' (solo con consenso marketing)' : ''}`;
    } catch (e) { toast(e.message, true); }
  }

  async function loadCampaigns() {
    try {
      const { campaigns } = await api('campaigns');
      $('campaigns').innerHTML = campaigns.length ? campaigns.map((c) => `
        <tr><td>${c.source ? '<b>' + esc(c.source) + '</b>' : '<span class="sub">Diretto / nessuna campagna</span>'}</td>
        <td class="num">${c.bookings}</td><td class="num">${c.guests}</td><td class="num">${eur(c.depositsEur)}</td></tr>`).join('')
        : '<tr><td colspan="4" class="empty">Nessuna prenotazione ancora</td></tr>';
    } catch (e) { toast(e.message, true); }
  }

  async function revokeConsent(email) {
    if (!confirm(`Revocare il consenso marketing di ${email}?\nNon verrà più incluso nelle esportazioni per le campagne.`)) return;
    try { await api('customer_consent', '', { email, consent: false }); toast('Consenso revocato'); loadCustomers(); }
    catch (e) { toast(e.message, true); }
  }

  async function exportCsv(format) {
    try {
      const r = await fetch(`api.php?action=admin_customers_export&format=${format}${customerQuery()}`, { headers: { Authorization: 'Bearer ' + token, 'X-Admin-Token': token } });
      if (!r.ok) throw new Error((await r.json().catch(() => ({}))).error || 'Esportazione non riuscita');
      const blob = await r.blob();
      const name = (r.headers.get('Content-Disposition') || '').match(/filename="([^"]+)"/)?.[1] || 'clienti.csv';
      const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: name });
      document.body.appendChild(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 2000);
      toast('File scaricato: ' + name);
    } catch (e) { toast(e.message, true); }
  }
  $('exportMc').onclick = () => exportCsv('mailchimp');
  $('exportXl').onclick = () => exportCsv('excel');
  $('consentOnly').onchange = loadCustomers;
  let cqTimer; $('cq').oninput = () => { clearTimeout(cqTimer); cqTimer = setTimeout(loadCustomers, 300); };
  setInterval(() => { if (token && !document.hidden) loadMonth().then(() => loadDay(selected)).catch(() => {}); }, 60_000);

  if (token) (PAY_ONLY ? api('payments', '&status=') : api('day', `&date=${today}`)).then(start).catch(logout);
})();
</script>
</body>
</html>
