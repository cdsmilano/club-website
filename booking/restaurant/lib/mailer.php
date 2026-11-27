<?php
declare(strict_types=1);

if (!defined('JM_APP')) { http_response_code(404); exit; }

/*
 * Email di prenotazione inviate con il PHP del sito (funzione mail() → server di posta di Plesk).
 *  - conferma al cliente (IT/EN)       quando il pagamento risulta completato
 *  - avviso al ristorante              per ogni nuova prenotazione confermata
 *  - rimborso al cliente (IT/EN)       quando l'anticipo viene rimborsato
 * Ogni email parte una sola volta per prenotazione (colonne mail_*_at nel database).
 * Un errore di invio non blocca mai prenotazione, webhook o rimborso: viene solo scritto nel log.
 */

function smtp_enabled(): bool { return trim((string) cfg('smtp_host')) !== ''; }

function mail_enabled(): bool
{
    return (bool) cfg('mail_enabled') && (smtp_enabled() || function_exists('mail')) && filter_var((string) cfg('mail_from'), FILTER_VALIDATE_EMAIL);
}

/** "a@x.it, b@x.it" → ['a@x.it', 'b@x.it'] (solo indirizzi validi, senza doppioni) */
function parse_addresses($v): array
{
    $list = is_array($v) ? $v : preg_split('/[,;\s]+/', (string) $v);
    $out = [];
    foreach ($list as $a) {
        $a = strtolower(trim(str_replace(["\r", "\n"], '', (string) $a)));
        if ($a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL) && !in_array($a, $out, true)) $out[] = $a;
    }
    return $out;
}

/** Ultimo errore d'invio (mostrato dal pulsante "Email di prova") */
function mail_last_error(?string $set = null): string
{
    static $err = '';
    if ($set !== null) $err = $set;
    return $err;
}

/** Segna l'email come inviata in modo atomico: true solo la prima volta */
function claim_mail(string $id, string $column): bool
{
    if (!in_array($column, ['mail_confirm_at', 'mail_notify_at', 'mail_refund_at'], true)) return false;
    return q("UPDATE bookings SET $column = ? WHERE id = ? AND $column IS NULL", [now_iso(), $id])->rowCount() === 1;
}
function unclaim_mail(string $id, string $column): void
{
    if (in_array($column, ['mail_confirm_at', 'mail_notify_at', 'mail_refund_at'], true)) q("UPDATE bookings SET $column = NULL WHERE id = ?", [$id]);
}

/** Prenotazione confermata: email al cliente + avviso al ristorante */
function notify_confirmed(?array $b): void
{
    if (!$b || $b['status'] !== 'confirmed' || !mail_enabled()) return;
    try {
        if (claim_mail($b['id'], 'mail_confirm_at')) {
            [$subject, $html, $text, $attachments] = mail_customer_confirmed($b);
            if (!send_mail($b['email'], $subject, $html, $text, null, $attachments)) unclaim_mail($b['id'], 'mail_confirm_at');
        }
        $notify = parse_addresses(cfg('mail_notify'));
        if ($notify && claim_mail($b['id'], 'mail_notify_at')) {
            [$subject, $html, $text] = mail_restaurant_new($b);
            if (!send_mail($notify, $subject, $html, $text, $b['email'])) unclaim_mail($b['id'], 'mail_notify_at');
        }
    } catch (Throwable $e) {
        error_log('[justme] email conferma ' . $b['id'] . ': ' . $e->getMessage());
    }
}

/** Anticipo rimborsato: email al cliente */
function notify_refunded(?array $b): void
{
    if (!$b || $b['status'] !== 'refunded' || !mail_enabled()) return;
    try {
        if (claim_mail($b['id'], 'mail_refund_at')) {
            [$subject, $html, $text] = mail_customer_refunded($b);
            if (!send_mail($b['email'], $subject, $html, $text)) unclaim_mail($b['id'], 'mail_refund_at');
            // avviso al locale (mail_notify_refund; se non indicato vale mail_notify, '' = nessuno)
            $notify = parse_addresses(cfg('mail_notify_refund') ?? cfg('mail_notify'));
            if ($notify) {
                [$subject, $html, $text] = mail_restaurant_refunded($b);
                if (!send_mail($notify, $subject, $html, $text, $b['email'])) error_log('[justme] avviso rimborso ' . $b['id'] . ' non inviato');
            }
        }
    } catch (Throwable $e) {
        error_log('[justme] email rimborso ' . $b['id'] . ': ' . $e->getMessage());
    }
}

/** Avviso al locale: prenotazione annullata e anticipo rimborsato */
function mail_restaurant_refunded(array $b): array
{
    $ts = strtotime($b['date'] . ' 12:00:00');
    $days = ['dom', 'lun', 'mar', 'mer', 'gio', 'ven', 'sab'];
    $short = $days[(int) date('w', $ts)] . ' ' . date('d/m', $ts);
    $time = (string) ($b['arrival_time'] ?? '');
    $name = trim($b['first_name'] . ' ' . $b['last_name']);
    $guests = (int) $b['guests'];
    $subject = "Prenotazione annullata: $short ore $time – $name, $guests pax";
    $admin = public_url() . '/admin.php';
    $inner = '<p style="margin:0 0 6px;color:#9f8a6b;font-size:12px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;">Prenotazione annullata e rimborsata</p>'
        . '<p style="margin:0;font-size:20px;font-weight:600;">' . h($name) . ' · ' . $guests . ' pax</p>'
        . mail_rows([
            ['Data', h(ucfirst(format_long_date($b['date'], 'it')))],
            ['Orario', h($time)],
            ['Ospiti', (string) $guests],
            ['Telefono', '<a href="tel:' . h($b['phone']) . '" style="color:#ffffff;">' . h($b['phone']) . '</a>'],
            ['Email', '<a href="mailto:' . h($b['email']) . '" style="color:#ffffff;">' . h($b['email']) . '</a>'],
            ['Anticipo rimborsato', '<span style="color:#9f8a6b;">' . h(eur_fmt($b['amount_cents'] / 100, 'it')) . '</span>'],
            ['Codice', h($b['id'])],
        ])
        . '<a href="' . h($admin) . '" style="color:#9f8a6b;font-size:13px;">Apri il pannello prenotazioni →</a>';
    $text = "Prenotazione annullata e rimborsata\n\n$name – $guests pax\n" . ucfirst(format_long_date($b['date'], 'it')) . " ore $time\n"
        . "Tel: {$b['phone']}\nEmail: {$b['email']}\nAnticipo rimborsato: " . eur_fmt($b['amount_cents'] / 100, 'it') . "\nCodice: {$b['id']}\n\nPannello: $admin\n";
    return [$subject, mail_layout($inner, 'it'), $text];
}

// =============================================================================
// Invio
// =============================================================================

function mime_header(string $s): string
{
    $s = str_replace(["\r", "\n"], '', $s);
    return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
}

/**
 * $to: un indirizzo o una lista. Ogni email va anche in copia (Cc) agli indirizzi di mail_cc,
 * esclusi quelli già tra i destinatari.
 */
function send_mail($to, string $subject, string $html, string $text, ?string $replyTo = null, array $attachments = []): bool
{
    mail_last_error('');
    $toList = parse_addresses($to);
    if (!$toList) { mail_last_error('Destinatario non valido'); return false; }
    $cc = array_values(array_diff(parse_addresses(cfg('mail_cc')), $toList));
    $to = implode(', ', $toList);
    $from = (string) cfg('mail_from');
    $fromName = (string) cfg('mail_from_name');
    $replyTo = $replyTo ?: ((string) cfg('mail_reply_to') ?: $from);
    $replyTo = str_replace(["\r", "\n"], '', $replyTo);
    if (smtp_enabled()) return send_mail_smtp($toList, $cc, $subject, $html, $text, $from, $fromName, $replyTo, $attachments);
    $domain = substr(strrchr($from, '@') ?: '@localhost', 1);
    $boundary = 'jm_' . bin2hex(random_bytes(12));

    $headers = [
        'From: ' . mime_header($fromName) . ' <' . $from . '>',
        'Reply-To: ' . $replyTo,
        ...($cc ? ['Cc: ' . implode(', ', $cc)] : []),
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'X-Auto-Response-Suppress: OOF, AutoReply',
    ];
    $alt = "--$boundary\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text)) . "\r\n"
        . "--$boundary\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html)) . "\r\n"
        . "--$boundary--\r\n";
    if (!$attachments) {
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
        $body = $alt;
    } else {
        $mixed = 'jmx_' . bin2hex(random_bytes(12));
        $headers[] = 'Content-Type: multipart/mixed; boundary="' . $mixed . '"';
        $body = "--$mixed\r\nContent-Type: multipart/alternative; boundary=\"$boundary\"\r\n\r\n$alt\r\n";
        foreach ($attachments as [$name, $content, $type]) {
            $body .= "--$mixed\r\nContent-Type: $type; name=\"$name\"\r\nContent-Transfer-Encoding: base64\r\n"
                . "Content-Disposition: attachment; filename=\"$name\"\r\n\r\n" . chunk_split(base64_encode($content)) . "\r\n";
        }
        $body .= "--$mixed--\r\n";
    }

    // -f imposta il mittente "di busta": serve per SPF e per ricevere eventuali rimbalzi
    $ok = @mail($to, mime_header($subject), $body, implode("\r\n", $headers), '-f' . $from);
    if (!$ok) { mail_last_error('mail() non riuscita: il server non ha accettato l\'email'); error_log("[justme] mail() non riuscita verso $to"); }
    return $ok;
}

/**
 * Invio tramite server SMTP autenticato (es. Gmail / Google Workspace: smtp.gmail.com, porta 587,
 * utente = casella del mittente, password = "password per le app" di Google).
 */
function send_mail_smtp(array $toList, array $cc, string $subject, string $html, string $text, string $from, string $fromName, string $replyTo, array $attachments = []): bool
{
    require_once dirname(__DIR__) . '/vendor/phpmailer/Exception.php';
    require_once dirname(__DIR__) . '/vendor/phpmailer/PHPMailer.php';
    require_once dirname(__DIR__) . '/vendor/phpmailer/SMTP.php';

    $m = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $m->isSMTP();
        $m->Host = trim((string) cfg('smtp_host'));
        $m->Port = (int) cfg('smtp_port');
        $secure = strtolower((string) cfg('smtp_secure'));
        $m->SMTPSecure = $secure === 'ssl' ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : ($secure === 'tls' ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS : '');
        $m->SMTPAutoTLS = $secure !== 'none';
        $user = trim((string) cfg('smtp_user'));
        $m->SMTPAuth = $user !== '';
        $pass = (string) cfg('smtp_pass');
        // Google mostra la password per le app in gruppi da 4 ("abcd efgh ..."): gli spazi non fanno parte della password
        if (stripos($m->Host, 'gmail.com') !== false || stripos($m->Host, 'google.com') !== false) $pass = preg_replace('/\s+/', '', $pass);
        if ($m->SMTPAuth) { $m->Username = $user; $m->Password = trim($pass); }
        // conserva solo le risposte del server (mai i comandi inviati, che contengono le credenziali)
        $serverLines = [];
        $m->SMTPDebug = PHPMailer\PHPMailer\SMTP::DEBUG_SERVER;
        $m->Debugoutput = static function ($str) use (&$serverLines) {
            if (str_starts_with((string) $str, 'SERVER -> CLIENT:')) $serverLines[] = trim(substr((string) $str, 17));
        };
        $m->Timeout = 20;
        $m->CharSet = PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
        $m->Encoding = PHPMailer\PHPMailer\PHPMailer::ENCODING_BASE64;
        $m->setFrom($from, $fromName, false);
        $m->addReplyTo($replyTo);
        foreach ($toList as $a) $m->addAddress($a);
        foreach ($cc as $a) $m->addCC($a);
        $m->Subject = $subject;
        $m->isHTML(true);
        $m->Body = $html;
        $m->AltBody = $text;
        $m->addCustomHeader('X-Auto-Response-Suppress', 'OOF, AutoReply');
        foreach ($attachments as [$name, $content, $type]) $m->addStringAttachment($content, $name, PHPMailer\PHPMailer\PHPMailer::ENCODING_BASE64, $type);
        $m->send();
        return true;
    } catch (Throwable $e) {
        $msg = $m->ErrorInfo ?: $e->getMessage();
        // risposta di errore del server (es. "535-5.7.8 Username and Password not accepted"),
        // altrimenti le ultime risposte ricevute, per capire a che punto si è fermato
        $lines = array_values(array_filter(array_map(static fn ($l) => preg_replace('/\s+/', ' ', (string) $l), $serverLines ?? [])));
        $errLines = array_values(array_filter($lines, static fn ($l) => preg_match('/^[45]\d\d/', $l)));
        $detail = $errLines ? end($errLines) : implode(' | ', array_slice($lines, -3));
        $smtpErr = $m->getSMTPInstance()->getError();
        $msg = preg_replace('/\s*SMTP server error: QUIT command failed.*$/s', '', $msg);
        $msg .= ' — Server ' . $m->Host . ':' . $m->Port . ', utente ' . ($m->Username ?: '(vuoto)') . ', password di ' . strlen($m->Password) . ' caratteri';
        $msg .= ' — Risposta: ' . ($detail !== '' ? mb_substr($detail, 0, 260) : '(nessuna risposta dal server)');
        if (!empty($smtpErr['detail']) && stripos($detail, (string) $smtpErr['detail']) === false) $msg .= ' — ' . mb_substr((string) $smtpErr['detail'], 0, 160);
        mail_last_error('SMTP: ' . $msg);
        error_log('[justme] SMTP non riuscito verso ' . implode(', ', $toList) . ": $msg");
        return false;
    }
}

// =============================================================================
// Contenuti
// =============================================================================

function mail_t(string $lang): array
{
    return $lang === 'en' ? [
        'confirmed_subject' => 'Your table at Justme is confirmed – {date}, {time}',
        'badge' => 'Booking confirmed',
        'title' => 'We look forward to welcoming you, {name}!',
        'intro' => 'Thank you for choosing Justme Restaurant. Your table is reserved and our team is looking forward to welcoming you for a special evening in Milan.',
        'booking' => 'Your booking', 'details' => 'Your details',
        'date' => 'Date', 'time' => 'Arrival time', 'guests' => 'Guests', 'deposit' => 'Deposit paid', 'code' => 'Booking code',
        'name' => 'Name', 'phone' => 'Phone', 'email' => 'Email',
        'deposit_note' => 'The deposit will be deducted from your bill.',
        'fee_note' => 'The {label} is a non-refundable booking fee.',
        'refund_fee_note' => 'The {label} of {fee} is non-refundable.',
        'calendar' => 'Add to your calendar', 'google' => 'Google Calendar', 'outlook' => 'Outlook',
        'ics_note' => 'Using iPhone, Apple Calendar or Outlook on desktop? Open the attached file {file}. We’ll remind you 2 hours before.',
        'change_title' => 'Cancellations and changes',
        'change_text' => 'Call us and we’ll take care of it:',
        'where' => 'Where to find us', 'map' => 'Open in Google Maps',
        'bye' => 'See you soon,', 'team' => 'The Justme Restaurant team',
        'event' => 'Dinner at Justme – table for {n}', 'event_desc' => 'Booking {code} · {name} · {pax}. To change or cancel call {phone}.',
        'refund_subject' => 'Deposit refunded – {venue}',
        'hello' => 'Dear {name},',
        'refund_intro' => 'we have refunded the deposit of {amount} for your booking on {date}.',
        'refund_note' => 'Depending on your bank, the amount will be back on your card within 5–10 business days. For anything else call us at {phone}.',
        'person' => 'guest', 'people' => 'guests',
    ] : [
        'confirmed_subject' => 'Il tuo tavolo da Justme è confermato – {date}, ore {time}',
        'badge' => 'Prenotazione confermata',
        'title' => 'Ti aspettiamo, {name}!',
        'intro' => 'Grazie per aver scelto il ristorante Justme. Il tuo tavolo è riservato e il nostro staff non vede l’ora di accoglierti per una serata speciale a Milano.',
        'booking' => 'La tua prenotazione', 'details' => 'I tuoi dati',
        'date' => 'Data', 'time' => 'Orario di arrivo', 'guests' => 'Ospiti', 'deposit' => 'Anticipo pagato', 'code' => 'Codice prenotazione',
        'name' => 'Nome', 'phone' => 'Telefono', 'email' => 'Email',
        'deposit_note' => "L'anticipo verrà scalato dal conto.",
        'fee_note' => 'La {label} è una commissione di prenotazione non rimborsabile.',
        'refund_fee_note' => 'La {label} di {fee} non è rimborsabile.',
        'calendar' => 'Aggiungi al calendario', 'google' => 'Google Calendar', 'outlook' => 'Outlook',
        'ics_note' => 'Usi iPhone, Calendario di Apple o Outlook sul computer? Apri il file allegato {file}. Ti ricorderemo la cena 2 ore prima.',
        'change_title' => 'Cancellazioni e modifiche',
        'change_text' => 'Chiamaci e ce ne occupiamo noi:',
        'where' => 'Dove siamo', 'map' => 'Apri in Google Maps',
        'bye' => 'A presto,', 'team' => 'lo staff del ristorante Justme',
        'event' => 'Cena da Justme – tavolo per {n}', 'event_desc' => 'Prenotazione {code} · {name} · {pax}. Per modifiche o cancellazioni chiama {phone}.',
        'refund_subject' => 'Anticipo rimborsato – {venue}',
        'hello' => 'Ciao {name},',
        'refund_intro' => "abbiamo rimborsato l'anticipo di {amount} per la tua prenotazione di {date}.",
        'refund_note' => 'A seconda della banca, la somma tornerà sulla tua carta entro 5–10 giorni lavorativi. Per qualsiasi domanda chiamaci al {phone}.',
        'person' => 'persona', 'people' => 'persone',
    ];
}

/** +393331234567 → +39 333 123 4567 (formattazione leggibile per i numeri italiani) */
function fmt_phone(?string $p): string
{
    $p = (string) $p;
    if (preg_match('/^\+39(3\d{2})(\d{3})(\d{3,4})$/', $p, $m)) return "+39 $m[1] $m[2] $m[3]";
    if (preg_match('/^\+39(0\d)(\d{3})(\d+)$/', $p, $m)) return "+39 $m[1] $m[2] $m[3]";
    return $p;
}
function tel_href(string $p): string { return 'tel:' . preg_replace('/[^\d+]/', '', $p); }

/** Inizio e fine dell'evento in UTC (durata predefinita 2 ore) */
function event_times(array $b): array
{
    $start = new DateTimeImmutable($b['date'] . ' ' . ($b['arrival_time'] ?: '20:00'), new DateTimeZone('Europe/Rome'));
    $end = $start->modify('+' . max(30, (int) cfg('calendar_duration_min')) . ' minutes');
    $utc = new DateTimeZone('UTC');
    return [$start->setTimezone($utc), $end->setTimezone($utc)];
}

function event_texts(array $b, string $lang): array
{
    $L = mail_t($lang);
    $guests = (int) $b['guests'];
    $title = fill($L['event'], ['n' => $guests]);
    $desc = fill($L['event_desc'], [
        'code' => $b['id'], 'name' => trim($b['first_name'] . ' ' . $b['last_name']),
        'pax' => $guests . ' ' . ($guests > 1 ? $L['people'] : $L['person']), 'phone' => (string) cfg('venue_phone'),
    ]);
    $where = cfg('venue_name') . ', ' . cfg('venue_address');
    return [$title, $desc, $where];
}

function calendar_links(array $b, string $lang): array
{
    [$start, $end] = event_times($b);
    [$title, $desc, $where] = event_texts($b, $lang);
    $google = 'https://calendar.google.com/calendar/render?' . http_build_query([
        'action' => 'TEMPLATE', 'text' => $title,
        'dates' => $start->format('Ymd\THis\Z') . '/' . $end->format('Ymd\THis\Z'),
        'details' => $desc, 'location' => $where, 'ctz' => 'Europe/Rome',
    ], '', '&', PHP_QUERY_RFC3986);
    $outlook = 'https://outlook.live.com/calendar/0/action/compose?' . http_build_query([
        'path' => '/calendar/action/compose', 'rru' => 'addevent', 'subject' => $title,
        'startdt' => $start->format('Y-m-d\TH:i:s\Z'), 'enddt' => $end->format('Y-m-d\TH:i:s\Z'),
        'body' => $desc, 'location' => $where,
    ], '', '&', PHP_QUERY_RFC3986);
    return [$google, $outlook];
}

/** File .ics (Apple Calendar, Outlook, ecc.) con promemoria 2 ore prima */
function build_ics(array $b, string $lang): string
{
    [$start, $end] = event_times($b);
    [$title, $desc, $where] = event_texts($b, $lang);
    $esc = static fn (string $v) => str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $v);
    $fold = static function (string $line): string {      // righe max 75 byte (RFC 5545)
        $out = ''; $cur = '';
        foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            if (strlen($cur . $ch) > 74) { $out .= $cur . "\r\n "; $cur = ''; }
            $cur .= $ch;
        }
        return $out . $cur;
    };
    $domain = substr(strrchr((string) cfg('mail_from'), '@') ?: '@justmemilano.com', 1);
    $lines = [
        'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Justme Milano//Prenotazioni//' . strtoupper($lang), 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        'UID:' . $b['id'] . '@' . $domain,
        'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART:' . $start->format('Ymd\THis\Z'),
        'DTEND:' . $end->format('Ymd\THis\Z'),
        'SUMMARY:' . $esc($title),
        'LOCATION:' . $esc($where),
        'DESCRIPTION:' . $esc($desc),
        'URL:' . (string) cfg('venue_website'),
        'STATUS:CONFIRMED', 'TRANSP:OPAQUE',
        'BEGIN:VALARM', 'TRIGGER:-PT2H', 'ACTION:DISPLAY', 'DESCRIPTION:' . $esc($title), 'END:VALARM',
        'END:VEVENT', 'END:VCALENDAR',
    ];
    return implode("\r\n", array_map($fold, $lines)) . "\r\n";
}

function fill(string $s, array $vars): string
{
    foreach ($vars as $k => $v) $s = str_replace('{' . $k . '}', (string) $v, $s);
    return $s;
}
function h(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function eur_fmt(float $n, string $lang): string
{
    $v = number_format($n, fmod($n, 1.0) ? 2 : 0, $lang === 'en' ? '.' : ',', $lang === 'en' ? ',' : '.');
    return $lang === 'en' ? "€$v" : "$v €";
}

/** Impaginazione comune: fondo nero, pannello #141618, oro #9F8A6B, logo */
function mail_layout(string $innerHtml, string $lang): string
{
    $logo = h(public_url() . '/' . asset_name('logo', 'logo.png'));
    $venue = h((string) cfg('venue_name'));
    $addr = h((string) cfg('venue_address'));
    $phone = h((string) cfg('venue_phone'));
    $tel = h(tel_href((string) cfg('venue_phone')));
    $email = h((string) cfg('venue_email'));
    $site = h((string) cfg('venue_website'));
    $html = <<<HTML
<!doctype html>
<html lang="$lang"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="dark light"><title>$venue</title></head>
<body style="margin:0;padding:0;background:#000000;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#000000" style="background:#000000;">
<tr><td align="center" style="padding:32px 12px;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">
    <tr><td align="center" style="padding:0 0 28px;"><img src="$logo" width="160" alt="$venue" style="display:block;width:160px;max-width:60%;height:auto;border:0;"></td></tr>
    <tr><td bgcolor="#141618" style="background:#141618;border:1px solid #2a2c2e;padding:32px 28px;font-family:Montserrat,Helvetica,Arial,sans-serif;color:#ffffff;font-size:15px;line-height:1.6;">
      $innerHtml
    </td></tr>
    <tr><td align="center" style="padding:24px 12px 0;font-family:Montserrat,Helvetica,Arial,sans-serif;color:#8a8580;font-size:12px;line-height:1.7;">
      <strong style="color:#9f8a6b;letter-spacing:.12em;">$venue</strong><br>
      $addr<br>
      <a href="$tel" style="color:#8a8580;text-decoration:none;">$phone</a> &nbsp;·&nbsp; <a href="mailto:$email" style="color:#8a8580;text-decoration:none;">$email</a><br>
      <a href="$site" style="color:#9f8a6b;text-decoration:none;">$site</a>
    </td></tr>
  </table>
</td></tr>
</table>
</body></html>
HTML;
    // tema chiaro: stessi blocchi, colori scambiati (fondo grigio chiaro, pannello bianco, testo e accento neri)
    return theme_light() ? strtr($html, [
        'content="dark light"' => 'content="light"',
        '#000000' => '#f2f2f2', '#141618' => '#ffffff', '#2a2c2e' => '#e2e2e2', '#ffffff' => '#111111',
        '#9f8a6b' => '#111111', '#d6d2cc' => '#333333', '#9a958d' => '#6b6b6b', '#8a8580' => '#6b6b6b',
    ]) : $html;
}

function mail_rows(array $rows): string
{
    $out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0;border-top:1px solid #2a2c2e;">';
    foreach ($rows as [$label, $value]) {
        $out .= '<tr><td style="padding:11px 0;border-bottom:1px solid #2a2c2e;color:#9a958d;font-size:12px;letter-spacing:.08em;text-transform:uppercase;">' . h($label)
            . '</td><td align="right" style="padding:11px 0;border-bottom:1px solid #2a2c2e;color:#ffffff;font-weight:600;">' . $value . '</td></tr>';
    }
    return $out . '</table>';
}

function mail_section(string $title): string
{
    return '<p style="margin:28px 0 0;color:#9f8a6b;font-size:11px;font-weight:600;letter-spacing:.16em;text-transform:uppercase;">' . h($title) . '</p>';
}

function mail_button(string $href, string $label, bool $primary = true): string
{
    $bg = $primary ? '#9f8a6b' : '#141618';
    $style = 'display:inline-block;padding:12px 18px;color:#ffffff;text-decoration:none;font-size:12px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;';
    return '<td bgcolor="' . $bg . '" style="background:' . $bg . ';border:1px solid #9f8a6b;border-radius:2px;"><a href="' . h($href) . '" style="' . $style . '">' . h($label) . '</a></td>';
}

function mail_customer_confirmed(array $b): array
{
    $lang = lang_of($b['lang'] ?? 'it');
    $L = mail_t($lang);
    $venue = (string) cfg('venue_name');
    $date = format_long_date($b['date'], $lang);
    $time = (string) ($b['arrival_time'] ?? '');
    $guests = (int) $b['guests'];
    $ppl = $guests . ' ' . ($guests > 1 ? $L['people'] : $L['person']);
    $amount = eur_fmt($b['amount_cents'] / 100, $lang);
    // policy accettata al momento della prenotazione (senza la riga del telefono, che segue sotto)
    $policy = array_values(array_filter(
        $b['policy_text'] ? explode("\n", (string) $b['policy_text']) : policy_points($lang),
        static fn ($x) => !str_contains($x, (string) cfg('venue_phone'))
    ));
    $feeCents = (int) ($b['fee_cents'] ?? 0);
    $fee = $feeCents > 0 ? eur_fmt($feeCents / 100, $lang) : null;
    $depositNote = $L['deposit_note'] . ($fee ? ' ' . fill($L['fee_note'], ['label' => fee_label()]) : '');
    $fullName = trim($b['first_name'] . ' ' . $b['last_name']);
    $phone = fmt_phone($b['phone'] ?? '');
    $venuePhone = (string) cfg('venue_phone');
    $maps = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($venue . ' ' . cfg('venue_address'));
    [$gcal, $outlook] = calendar_links($b, $lang);
    $icsName = 'Justme-' . $b['date'] . '.ics';

    $subject = fill($L['confirmed_subject'], ['date' => $date, 'time' => $time]);
    $muted = 'color:#cfcac2;';
    $inner =
        // intestazione
        '<p style="margin:0 0 10px;color:#9f8a6b;font-size:12px;font-weight:600;letter-spacing:.16em;text-transform:uppercase;">✓ ' . h($L['badge']) . '</p>'
        . '<p style="margin:0 0 12px;font-size:24px;line-height:1.3;font-weight:600;">' . h(fill($L['title'], ['name' => $b['first_name']])) . '</p>'
        . '<p style="margin:0;' . $muted . '">' . h($L['intro']) . '</p>'
        // prenotazione
        . mail_section($L['booking'])
        . mail_rows(array_merge([
            [$L['date'], h(ucfirst($date))],
            [$L['time'], '<span style="font-size:18px;">' . h($time) . '</span>'],
            [$L['guests'], h($ppl)],
            [$L['deposit'], '<span style="color:#9f8a6b;">' . h($amount) . '</span>'],
        ], $fee ? [[fee_label(), h($fee)]] : [], [
            [$L['code'], '<span style="font-weight:400;color:#cfcac2;font-family:Menlo,Consolas,monospace;font-size:13px;">' . h($b['id']) . '</span>'],
        ]))
        . '<p style="margin:-8px 0 0;color:#9a958d;font-size:13px;">' . h($depositNote) . '</p>'
        // dati cliente
        . mail_section($L['details'])
        . mail_rows([
            [$L['name'], h($fullName)],
            [$L['phone'], h($phone)],
            [$L['email'], '<span style="font-weight:400;">' . h($b['email']) . '</span>'],
        ])
        // calendario
        . mail_section($L['calendar'])
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:14px 0 10px;"><tr>'
        . mail_button($gcal, $L['google']) . '<td width="10"></td>' . mail_button($outlook, $L['outlook'], false)
        . '</tr></table>'
        . '<p style="margin:0;color:#9a958d;font-size:13px;">' . h(fill($L['ics_note'], ['file' => $icsName])) . '</p>'
        // modifiche
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:28px 0 0;"><tr><td style="border:1px solid #9f8a6b;border-radius:2px;padding:20px 22px;background:#1b1d1f;">'
        . '<p style="margin:0 0 6px;font-size:16px;font-weight:600;">' . h($L['change_title']) . '</p>'
        . '<ul style="margin:0 0 12px;padding:0 0 0 18px;' . $muted . 'font-size:14px;line-height:1.55;">' . implode('', array_map(static fn ($x) => '<li style="margin:0 0 6px;">' . h($x) . '</li>', $policy)) . '</ul>'
        . '<p style="margin:0 0 12px;' . $muted . 'font-size:14px;">' . h($L['change_text']) . '</p>'
        . '<a href="' . h(tel_href($venuePhone)) . '" style="color:#9f8a6b;font-size:22px;font-weight:600;text-decoration:none;letter-spacing:.02em;">📞 ' . h($venuePhone) . '</a>'
        . '</td></tr></table>'
        // dove siamo
        . mail_section($L['where'])
        . '<p style="margin:10px 0 14px;' . $muted . '">' . h($venue) . '<br>' . h((string) cfg('venue_address')) . '</p>'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>' . mail_button($maps, $L['map'], false) . '</tr></table>'
        // saluti
        . '<p style="margin:30px 0 0;' . $muted . '">' . h($L['bye']) . '<br><span style="color:#ffffff;font-weight:600;">' . h($L['team']) . '</span></p>';

    $text = fill($L['title'], ['name' => $b['first_name']]) . "\n\n" . $L['intro'] . "\n\n"
        . strtoupper($L['booking']) . "\n{$L['date']}: " . ucfirst($date) . "\n{$L['time']}: $time\n{$L['guests']}: $ppl\n{$L['deposit']}: $amount\n" . ($fee ? fee_label() . ": $fee\n" : '') . "{$L['code']}: {$b['id']}\n$depositNote\n\n"
        . strtoupper($L['details']) . "\n{$L['name']}: $fullName\n{$L['phone']}: $phone\n{$L['email']}: {$b['email']}\n\n"
        . strtoupper($L['calendar']) . "\n{$L['google']}: $gcal\n{$L['outlook']}: $outlook\n" . fill($L['ics_note'], ['file' => $icsName]) . "\n\n"
        . strtoupper($L['change_title']) . "\n- " . implode("\n- ", $policy) . "\n{$L['change_text']}\n$venuePhone\n\n"
        . strtoupper($L['where']) . "\n$venue, " . cfg('venue_address') . "\n$maps\n\n"
        . $L['bye'] . "\n" . $L['team'] . "\n";

    $ics = build_ics($b, $lang);
    return [$subject, mail_layout($inner, $lang), $text, [[$icsName, $ics, 'text/calendar; charset=UTF-8; method=PUBLISH']]];
}

function mail_customer_refunded(array $b): array
{
    $lang = lang_of($b['lang'] ?? 'it');
    $L = mail_t($lang);
    $venue = (string) cfg('venue_name');
    $date = format_long_date($b['date'], $lang) . (!empty($b['arrival_time']) ? ($lang === 'en' ? ' at ' : ' ore ') . $b['arrival_time'] : '');
    $amount = eur_fmt($b['amount_cents'] / 100, $lang);
    $refundFee = (int) ($b['fee_cents'] ?? 0) > 0 ? fill($L['refund_fee_note'], ['label' => fee_label(), 'fee' => eur_fmt($b['fee_cents'] / 100, $lang)]) : '';

    $subject = fill($L['refund_subject'], ['venue' => $venue]);
    $inner = '<p style="margin:0 0 6px;color:#9f8a6b;font-size:12px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;">' . h($lang === 'en' ? 'Refund issued' : 'Rimborso effettuato') . '</p>'
        . '<p style="margin:0 0 4px;font-size:20px;font-weight:600;">' . h(fill($L['hello'], ['name' => $b['first_name']])) . '</p>'
        . '<p style="margin:0 0 14px;color:#cfcac2;">' . h(fill($L['refund_intro'], ['amount' => $amount, 'date' => $date])) . '</p>'
        . ($refundFee ? '<p style="margin:0 0 14px;color:#9a958d;font-size:13px;">' . h($refundFee) . '</p>' : '')
        . '<p style="margin:0 0 14px;color:#cfcac2;font-size:14px;">' . h(fill($L['refund_note'], ['phone' => (string) cfg('venue_phone')])) . '</p>'
        . '<p style="margin:0;color:#9a958d;font-size:12px;">' . h($L['code']) . ': ' . h($b['id']) . '</p>';
    $text = fill($L['hello'], ['name' => $b['first_name']]) . "\n" . fill($L['refund_intro'], ['amount' => $amount, 'date' => $date]) . "\n"
        . ($refundFee ? "$refundFee\n" : '') . fill($L['refund_note'], ['phone' => (string) cfg('venue_phone')]) . "\n{$L['code']}: {$b['id']}\n\n$venue\n" . cfg('venue_phone') . ' · ' . cfg('venue_email') . "\n";
    return [$subject, mail_layout($inner, $lang), $text];
}

/** Avviso al ristorante (sempre in italiano). Rispondendo si scrive direttamente al cliente. */
function mail_restaurant_new(array $b): array
{
    $ts = strtotime($b['date'] . ' 12:00:00');
    $days = ['dom', 'lun', 'mar', 'mer', 'gio', 'ven', 'sab'];
    $short = $days[(int) date('w', $ts)] . ' ' . date('d/m', $ts);
    $time = (string) ($b['arrival_time'] ?? '');
    $name = trim($b['first_name'] . ' ' . $b['last_name']);
    $guests = (int) $b['guests'];
    $subject = "Nuova prenotazione: $short ore $time – $name, $guests pax";
    $admin = public_url() . '/admin.php';
    $inner = '<p style="margin:0 0 6px;color:#9f8a6b;font-size:12px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;">Nuova prenotazione</p>'
        . '<p style="margin:0;font-size:20px;font-weight:600;">' . h($name) . ' · ' . $guests . ' pax</p>'
        . mail_rows([
            ['Data', h(ucfirst(format_long_date($b['date'], 'it')))],
            ['Orario', h($time)],
            ['Ospiti', (string) $guests],
            ['Telefono', '<a href="tel:' . h($b['phone']) . '" style="color:#ffffff;">' . h($b['phone']) . '</a>'],
            ['Email', '<a href="mailto:' . h($b['email']) . '" style="color:#ffffff;">' . h($b['email']) . '</a>'],
            ['Anticipo', '<span style="color:#9f8a6b;">' . h(eur_fmt($b['amount_cents'] / 100, 'it')) . '</span>'],
            ['Lingua', h(language_name($b['country'] ?? null, $b['lang'] ?? null))],
            ['Codice', h($b['id'])],
        ])
        . '<a href="' . h($admin) . '" style="color:#9f8a6b;font-size:13px;">Apri il pannello prenotazioni →</a>';
    $text = "Nuova prenotazione\n\n$name – $guests pax\n" . ucfirst(format_long_date($b['date'], 'it')) . " ore $time\n"
        . "Tel: {$b['phone']}\nEmail: {$b['email']}\nAnticipo: " . eur_fmt($b['amount_cents'] / 100, 'it') . "\nCodice: {$b['id']}\n\nPannello: $admin\n";
    return [$subject, mail_layout($inner, 'it'), $text];
}
