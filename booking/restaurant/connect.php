<?php
/**
 * Ritorno dal collegamento Stripe Connect (OAuth): Stripe rimanda qui dopo che il titolare dell'account
 * Stripe del locale ha autorizzato la piattaforma CDS. Mostra l'id dell'account da copiare in config.php.
 * Il link di partenza si genera dal pannello admin (pulsante "Collega Stripe"), quindi serve il codice admin.
 */
declare(strict_types=1);
defined('JM_APP') || define('JM_APP', true);
require_once __DIR__ . '/lib/bootstrap.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$title = 'Collegamento non riuscito';
$body = '';
try {
    if (!empty($_GET['error'])) throw new JmError(400, 'Autorizzazione annullata su Stripe (' . clean($_GET['error_description'] ?? $_GET['error'], 200) . ').');
    $state = (string) ($_GET['state'] ?? '');
    $code = (string) ($_GET['code'] ?? '');
    if (!connect_state_valid($state)) throw new JmError(400, 'Link scaduto o non valido: riparti dal pannello con "Collega Stripe".');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $code)) throw new JmError(400, 'Codice di autorizzazione mancante.');
    $acct = connect_exchange_code($code);
    $title = 'Account Stripe collegato';
    $body = '<p>L\'account Stripe del locale è collegato alla piattaforma CDS. Ultimo passaggio: aggiungi questa riga in <code>config.php</code>:</p>'
        . '<pre>\'connect_account\' => \'' . htmlspecialchars($acct, ENT_QUOTES, 'UTF-8') . '\',</pre>'
        . '<p>Da quel momento i pagamenti passano dalla piattaforma CDS e la transaction fee arriva sul conto CDS.</p>';
} catch (JmError $e) {
    $body = '<p>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
} catch (Throwable $e) {
    error_log('[justme] connect: ' . $e->getMessage());
    $body = '<p>Errore interno, riprova.</p>';
}
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<?php $lg = 'logo.png'; $vn = ''; $back = 'admin.php'; try { if (!restaurant_enabled()) { $back = payments_url() . '/admin/'; } $lg = (restaurant_enabled() ? '' : payments_url() . '/') . (string) (cfg('logo_panel') ?: cfg('logo') ?: 'logo.png'); $vn = (string) cfg('venue_name'); } catch (Throwable $e) {} ?>
<title><?= $title ?><?= $vn !== '' ? ' · ' . htmlspecialchars($vn, ENT_QUOTES, 'UTF-8') : '' ?></title>
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;600&display=swap" rel="stylesheet">
<style>
  body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; background: #000; color: #fff; font: 400 15px/1.6 Montserrat, system-ui, sans-serif; }
  .card { max-width: 560px; width: 100%; background: #141618; border: 1px solid rgba(255,255,255,.14); padding: 36px 32px; }
  img { width: 140px; display: block; margin: 0 auto 24px; }
  h1 { font-size: 18px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; margin: 0 0 12px; text-align: center; }
  p { color: rgba(255,255,255,.75); font-weight: 300; }
  pre { background: #000; border: 1px solid #9f8a6b; color: #e8d9bf; padding: 14px; overflow-x: auto; font-size: 14px; user-select: all; }
  code { color: #e8d9bf; }
  a { color: #9f8a6b; }
</style>
</head>
<body>
<div class="card">
  <img src="<?= htmlspecialchars($lg, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($vn, ENT_QUOTES, 'UTF-8') ?>">
  <h1><?= $title ?></h1>
  <?= $body ?>
  <p><a href="<?= htmlspecialchars($back, ENT_QUOTES, 'UTF-8') ?>">Torna al pannello</a></p>
</div>
</body>
</html>
