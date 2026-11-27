<?php
/**
 * Revoca del consenso marketing: unsubscribe.php?t=<token personale>
 * GET mostra la conferma, POST disiscrive (così i link aperti in automatico dai filtri antispam non disiscrivono).
 */
declare(strict_types=1);
define('JM_APP', true);
require __DIR__ . '/lib/bootstrap.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$token = (string) ($_GET['t'] ?? $_POST['t'] ?? '');
$c = null;
try {
    if (preg_match('/^[a-f0-9]{32}$/', $token)) $c = q('SELECT * FROM customers WHERE token = ?', [$token])->fetch() ?: null;
} catch (Throwable $e) {
    error_log('[justme] unsubscribe: ' . $e->getMessage());
}
$lang = lang_of($c['lang'] ?? ($_GET['lang'] ?? 'it'));
$done = false;
if ($c && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    q('UPDATE customers SET marketing_consent = 0, unsubscribed_at = COALESCE(unsubscribed_at, ?), updated_at = ? WHERE token = ?', [now_iso(), now_iso(), $token]);
    $done = true;
} elseif ($c && $c['unsubscribed_at']) {
    $done = true;
}

$T = $lang === 'en' ? [
    'title' => 'Email preferences', 'ask' => 'Do you want to stop receiving invitations, offers and news from %s?',
    'note' => 'You will still receive the emails about your bookings.', 'button' => 'Unsubscribe',
    'done' => 'You have been unsubscribed', 'done_text' => 'You will no longer receive promotional emails from %s. Booking emails will still arrive.',
    'invalid' => 'Link not valid', 'invalid_text' => 'This link is not valid or has expired. Write to %s to update your preferences.',
] : [
    'title' => 'Preferenze email', 'ask' => 'Vuoi smettere di ricevere inviti, offerte e novità da %s?',
    'note' => 'Continuerai a ricevere le email relative alle tue prenotazioni.', 'button' => 'Disiscrivimi',
    'done' => 'Disiscrizione completata', 'done_text' => 'Non riceverai più email promozionali da %s. Le email sulle prenotazioni continueranno ad arrivare.',
    'invalid' => 'Link non valido', 'invalid_text' => 'Il link non è valido o è scaduto. Scrivi a %s per aggiornare le tue preferenze.',
];
$venue = htmlspecialchars((string) cfg('venue_name'), ENT_QUOTES, 'UTF-8');
$mail = htmlspecialchars((string) cfg('venue_email'), ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $T['title'] ?> · <?= $venue ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;600&display=swap" rel="stylesheet">
<style>
  body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; background: #000; color: #fff; font: 400 15px/1.6 Montserrat, system-ui, sans-serif; }
  .card { max-width: 460px; width: 100%; background: #141618; border: 1px solid rgba(255,255,255,.14); padding: 36px 32px; text-align: center; }
  img { width: 140px; height: auto; margin: 0 auto 24px; display: block; }
  h1 { font-size: 18px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; margin: 0 0 12px; }
  p { color: rgba(255,255,255,.7); font-weight: 300; margin: 0 0 12px; }
  button { margin-top: 12px; height: 48px; padding: 0 28px; border: 1px solid #9f8a6b; background: #9f8a6b; color: #fff; font: 500 13px Montserrat, sans-serif; letter-spacing: .1em; text-transform: uppercase; cursor: pointer; border-radius: 2px; }
  button:hover { background: #b88d62; border-color: #b88d62; }
  a { color: #9f8a6b; }
</style>
</head>
<body>
<div class="card">
  <img src="logo.png" alt="<?= $venue ?>">
<?php if (!$c): ?>
  <h1><?= $T['invalid'] ?></h1>
  <p><?= sprintf($T['invalid_text'], '<a href="mailto:' . $mail . '">' . $mail . '</a>') ?></p>
<?php elseif ($done): ?>
  <h1><?= $T['done'] ?></h1>
  <p><?= sprintf($T['done_text'], $venue) ?></p>
<?php else: ?>
  <h1><?= $T['title'] ?></h1>
  <p><?= sprintf($T['ask'], $venue) ?></p>
  <p style="font-size:13px"><?= $T['note'] ?></p>
  <form method="post"><input type="hidden" name="t" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>"><button type="submit"><?= $T['button'] ?></button></form>
<?php endif; ?>
</div>
</body>
</html>
