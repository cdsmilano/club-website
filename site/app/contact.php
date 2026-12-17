<?php
/**
 * Modulo contatti: POST /contact (JSON) → email al locale (HTML con logo e colori del sito) + copia nel registro dei messaggi.
 * Mailing list: POST /newsletter (JSON) e consenso marketing del modulo contatti → registro degli iscritti + Mailchimp (se configurato).
 * Antispam senza captcha: campo trappola, firma a tempo (il modulo deve restare aperto almeno 3 secondi),
 * richiesta dalla stessa origine, sfida monouso con un piccolo calcolo fatto dal browser (GET /form-challenge),
 * dominio dell'email esistente, limiti di invii per indirizzo IP e complessivi. I rifiuti finiscono in data/guard.log (senza email).
 */
declare(strict_types=1);

if (!defined('JM_SITE')) { http_response_code(404); exit; }

/** Gettone firmato da mettere nel modulo: "<unix>.<firma>" */
function contact_token(): string
{
    $ts = (string) time();
    return $ts . '.' . substr(hash_hmac('sha256', 'contact|' . $ts, site_secret()), 0, 24);
}

function contact_token_age(string $token): ?int
{
    [$ts, $sig] = explode('.', $token, 2) + ['', ''];
    if (!ctype_digit($ts) || !hash_equals(substr(hash_hmac('sha256', 'contact|' . $ts, site_secret()), 0, 24), $sig)) return null;
    return time() - (int) $ts;
}

function contact_mail_configured(): bool { return (string) cfg('smtp_host') !== '' && (string) cfg('smtp_user') !== '' && (string) cfg('smtp_pass') !== ''; }

function contact_send(string $to, string $subject, string $text, string $replyTo, string $replyName, string $html = ''): bool
{
    $from = (string) (cfg('mail_from') ?: cfg('smtp_user') ?: venue('email'));
    $fromName = (string) (cfg('mail_from_name') ?: venue('name'));
    // solo in sviluppo: con 'mail_dump_dir' nel config le email vengono scritte su file invece di essere spedite
    if (is_string(cfg('mail_dump_dir')) && is_dir((string) cfg('mail_dump_dir'))) {
        return file_put_contents(rtrim((string) cfg('mail_dump_dir'), '/') . '/' . date('His') . '-' . preg_replace('/[^a-z0-9]+/i', '-', $to . '-' . $subject) . '.html', $html !== '' ? $html : '<pre>' . htmlspecialchars($text) . '</pre>') !== false;
    }
    if (!contact_mail_configured()) {
        // senza SMTP si prova con mail() del server (spesso bloccata dagli hosting): l'esito viene comunque registrato
        $headers = 'From: ' . mb_encode_mimeheader($fromName) . " <$from>\r\nReply-To: $replyTo\r\nContent-Type: text/plain; charset=UTF-8";
        return @mail($to, mb_encode_mimeheader($subject), $text, $headers);
    }
    require_once __DIR__ . '/vendor/phpmailer/Exception.php';
    require_once __DIR__ . '/vendor/phpmailer/PHPMailer.php';
    require_once __DIR__ . '/vendor/phpmailer/SMTP.php';
    $m = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $m->isSMTP();
        $m->Host = trim((string) cfg('smtp_host'));
        $m->Port = (int) cfg('smtp_port');
        $secure = strtolower((string) cfg('smtp_secure'));
        $m->SMTPSecure = $secure === 'ssl' ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : ($secure === 'tls' ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS : '');
        $m->SMTPAuth = true;
        $m->Username = trim((string) cfg('smtp_user'));
        $m->Password = str_replace(' ', '', (string) cfg('smtp_pass'));   // le password per le app di Google hanno spazi
        $m->CharSet = 'UTF-8';
        $m->Timeout = 15;
        $m->setFrom($from, $fromName);
        foreach (array_filter(array_map('trim', explode(',', $to))) as $addr) $m->addAddress($addr);
        $m->addReplyTo($replyTo, $replyName);
        $m->Subject = $subject;
        if ($html !== '') { $m->isHTML(true); $m->Body = $html; $m->AltBody = $text; }
        else $m->Body = $text;
        return $m->send();
    } catch (Throwable $e) {
        error_log('[site] invio contatto: ' . $e->getMessage());
        return false;
    }
}

/** Colori dell'email: quelli del tema del locale (scuro o chiaro) */
function contact_mail_theme(): array
{
    $th = (array) venue('theme', []);
    $light = ($th['mode'] ?? '') === 'light';
    return [
        'page' => $light ? '#f1f1f1' : '#0b0b0c', 'card' => $light ? '#ffffff' : '#141618', 'head' => '#000000',
        'ink' => $light ? '#111111' : '#f4f1ea', 'muted' => $light ? '#6b6b6b' : '#a39f97', 'line' => $light ? '#e4e4e4' : '#2a2c2e',
        'accent' => (string) ($th['accent'] ?? '#9f8a6b'), 'on_accent' => $light ? '#ffffff' : '#000000',
        'logo' => rtrim((string) venue('url'), '/') . '/venues/' . venue('id') . '/media/' . ($light ? 'logo-white.png' : 'logo-gold.png'),
    ];
}

/** Email HTML a tabelle (compatibile con i programmi di posta): $rows = [[etichetta, valore HTML]], $message = testo libero */
function contact_mail_html(string $heading, string $intro, array $rows, string $message, string $button = '', string $buttonUrl = '', string $footer = '', string $lead = '', string $messageLabel = 'Messaggio', string $langCode = 'it'): string
{
    $c = contact_mail_theme();
    $h = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $font = "font-family:'Helvetica Neue',Helvetica,Arial,sans-serif";
    $tr = '';
    foreach ($rows as [$label, $value]) {
        if ($value === '') continue;
        $tr .= '<tr><td style="padding:11px 0;border-bottom:1px solid ' . $c['line'] . ';' . $font . ';font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:' . $c['muted'] . ';width:130px;vertical-align:top">' . $h($label) . '</td>'
            . '<td style="padding:11px 0;border-bottom:1px solid ' . $c['line'] . ';' . $font . ';font-size:15px;line-height:1.45;color:' . $c['ink'] . ';vertical-align:top">' . $value . '</td></tr>';
    }
    $msg = $message === '' ? '' : '<tr><td style="padding:26px 32px 0"><div style="' . $font . ';font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:' . $c['muted'] . ';margin-bottom:10px">' . $h($messageLabel) . '</div>'
        . '<div style="' . $font . ';font-size:16px;line-height:1.6;color:' . $c['ink'] . ';border-left:3px solid ' . $c['accent'] . ';padding:2px 0 2px 16px">' . nl2br($h($message)) . '</div></td></tr>';
    $btn = $button === '' ? '' : '<tr><td style="padding:30px 32px 0" align="center"><a href="' . $h($buttonUrl) . '" style="display:inline-block;background:' . $c['accent'] . ';color:' . $c['on_accent'] . ';' . $font . ';font-size:13px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;text-decoration:none;padding:14px 30px;border-radius:2px">' . $h($button) . '</a></td></tr>';
    return '<!doctype html><html lang="' . $h($langCode) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark"><title>' . $h($heading) . '</title></head>'
        . '<body style="margin:0;padding:0;background:' . $c['page'] . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $c['page'] . '"><tr><td align="center" style="padding:28px 12px">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:' . $c['card'] . ';border:1px solid ' . $c['line'] . '">'
        . '<tr><td align="center" style="background:' . $c['head'] . ';padding:30px 24px"><img src="' . $h($c['logo']) . '" width="190" alt="' . $h((string) venue('name')) . '" style="display:block;width:190px;max-width:60%;height:auto;border:0"></td></tr>'
        . '<tr><td style="padding:30px 32px 0"><div style="' . $font . ';font-size:11px;letter-spacing:2px;text-transform:uppercase;color:' . $c['accent'] . ';margin-bottom:8px">' . $h($intro) . '</div>'
        . '<div style="' . $font . ';font-size:24px;line-height:1.25;font-weight:bold;color:' . $c['ink'] . '">' . $h($heading) . '</div></td></tr>'
        . ($lead === '' ? '' : '<tr><td style="padding:16px 32px 0;' . $font . ';font-size:16px;line-height:1.6;color:' . $c['ink'] . '">' . $h($lead) . '</td></tr>')
        . ($tr === '' ? '' : '<tr><td style="padding:18px 32px 0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $tr . '</table></td></tr>')
        . $msg . $btn
        . '<tr><td style="padding:30px 32px 30px;' . $font . ';font-size:12px;line-height:1.5;color:' . $c['muted'] . '">' . $h($footer) . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/** Nome del paese (in italiano, per chi legge l'email) dal codice a due lettere; se l'estensione intl manca resta il codice */
function contact_country_name(string $iso2): string
{
    $iso2 = strtoupper($iso2);
    if ($iso2 === '') return '';
    $name = class_exists('Locale') ? (string) Locale::getDisplayRegion('-' . $iso2, 'it') : '';
    return $name !== '' && $name !== $iso2 ? $name : $iso2;
}

/**
 * Lingua del cliente (in italiano, per chi legge l'email) ricavata dal paese del prefisso telefonico: è la lingua
 * principale di quel paese. Per i paesi non in elenco vale la lingua in cui è stato visto il sito.
 */
function contact_language_name(string $iso2): string
{
    static $byLang = [
        'Italiano' => 'IT SM VA', 'Inglese' => 'GB IE US CA AU NZ ZA MT SG IN NG KE GH JM',
        'Francese' => 'FR MC BE LU SN CI MA TN DZ', 'Tedesco' => 'DE AT CH LI', 'Spagnolo' => 'ES MX AR CO CL PE VE EC UY PY BO CR PA DO GT CU',
        'Portoghese' => 'PT BR AO MZ', 'Olandese' => 'NL', 'Russo' => 'RU BY KZ', 'Ucraino' => 'UA', 'Polacco' => 'PL', 'Rumeno' => 'RO MD',
        'Albanese' => 'AL XK', 'Greco' => 'GR CY', 'Turco' => 'TR', 'Arabo' => 'AE SA QA KW BH OM EG JO LB IQ LY', 'Ebraico' => 'IL',
        'Cinese' => 'CN HK TW MO', 'Giapponese' => 'JP', 'Coreano' => 'KR', 'Svedese' => 'SE', 'Norvegese' => 'NO', 'Danese' => 'DK',
        'Finlandese' => 'FI', 'Ceco' => 'CZ', 'Slovacco' => 'SK', 'Ungherese' => 'HU', 'Croato' => 'HR', 'Serbo' => 'RS ME', 'Sloveno' => 'SI',
        'Bulgaro' => 'BG', 'Bosniaco' => 'BA', 'Macedone' => 'MK', 'Lituano' => 'LT', 'Lettone' => 'LV', 'Estone' => 'EE', 'Islandese' => 'IS',
        'Georgiano' => 'GE', 'Armeno' => 'AM', 'Azero' => 'AZ', 'Persiano' => 'IR', 'Thailandese' => 'TH', 'Vietnamita' => 'VN',
        'Indonesiano' => 'ID', 'Malese' => 'MY', 'Filippino' => 'PH', 'Urdu' => 'PK', 'Bengalese' => 'BD',
    ];
    $iso2 = strtoupper($iso2);
    foreach ($byLang as $name => $countries) if (in_array($iso2, explode(' ', $countries), true)) return $name;
    return lang() === 'it' ? 'Italiano' : 'Inglese';
}

/** Nome leggibile della pagina da cui è partito il modulo (per l'email al locale): "/" → "Home page", "/it/ristorante/" → "Ristorante" */
function contact_page_name(string $path): string
{
    $names = [
        'home' => 'Home page', 'restaurant' => 'Ristorante', 'aperitif' => 'Aperitivo', 'corporate' => 'Eventi aziendali e privati',
        'booking' => 'Prenotazioni', 'booking-club' => 'Prenotazione club', 'booking-restaurant' => 'Prenotazione ristorante',
        'tables' => 'Tavoli VIP', 'private-parties' => 'Feste private', 'directions' => 'Come arrivare', 'privacy' => 'Privacy',
    ];
    $path = (string) parse_url($path, PHP_URL_PATH);
    $base = base_path();
    if ($base !== '' && str_starts_with($path, $base)) $path = substr($path, strlen($base));
    $path = trim(rawurldecode($path), '/');
    foreach (JM_ROUTES as $route => $def) {
        foreach (['en', 'it'] as $l) {
            if (isset($names[$route]) && $path === $def[$l]) return $names[$route];
            // pagine con un nome nell'indirizzo: evento del calendario ed evento speciale
            $prefix = strstr($def[$l], '{slug}', true);
            if ($prefix !== false && $prefix !== '' && str_starts_with($path, $prefix) && strlen($path) > strlen($prefix)) {
                $slug = substr($path, strlen($prefix));
                if ($route === 'special' && ($sp = special())) return 'Evento speciale: ' . $sp['text']['name'];
                if ($route === 'event' && function_exists('events_all')) foreach (events_all() as $ev) if (($ev['slug'] ?? '') === $slug) return 'Evento: ' . $ev['title'];
                return ($route === 'special' ? 'Evento speciale: ' : 'Evento: ') . ucfirst(str_replace('-', ' ', $slug));
            }
        }
    }
    return $path === '' ? 'Home page' : '/' . $path;
}

/** Sostituisce {venue}, {site}, {name} nei testi delle email */
function contact_fill(string $text, string $name = ''): string
{
    return strtr($text, ['{venue}' => (string) venue('name'), '{site}' => preg_replace('#^https?://#', '', (string) venue('url')), '{name}' => $name]);
}

/** Indirizzo assoluto di una pagina del sito nella lingua corrente, per i pulsanti delle email */
function contact_page_url(string $route): string
{
    return preg_replace('#^(https?://[^/]+).*$#', '$1', rtrim((string) venue('url'), '/')) . url($route);
}

/** Email di conferma al cliente (nella sua lingua): copia del messaggio inviato dal modulo contatti */
function contact_confirm_customer(string $email, string $name, string $phone, string $topic, string $message, bool $marketing): bool
{
    $h = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $first = explode(' ', $name)[0];
    $topicName = (string) (t('mail.topics')[$topic] ?? t('mail.topics')['general']);
    $venueMail = (string) (venue("contact_routes.$topic") ?: cfg('contact_to') ?: venue('email'));   // le risposte del cliente vanno a chi gestisce quell'argomento
    $venueMail = trim(explode(',', $venueMail)[0]);
    $subject = contact_fill(t('mail.contact_subject'));
    $lead = t('mail.contact_text');
    $footer = contact_fill(t('mail.contact_footer'));
    $text = contact_fill(t('mail.contact_heading'), $first) . "\n\n$lead\n\n" . t('mail.your_message') . ":\n$message\n\n" . venue('name') . ' – ' . venue('phone_display') . "\n\n$footer";
    $html = contact_mail_html(contact_fill(t('mail.contact_heading'), $first), t('mail.contact_intro'), array_filter([
        [t('mail.row_topic'), $h($topicName)],
        [t('mail.row_phone'), $h($phone)],
        $marketing ? [t('mail.row_list'), $h(t('mail.row_list_yes'))] : null,
    ]), $message, t('mail.button_book'), contact_page_url('booking'), $footer, $lead, t('mail.your_message'), lang());
    return contact_send($email, $subject, $text, $venueMail, (string) venue('name'), $html);
}

/** Email di benvenuto a chi si iscrive alla mailing list dal modulo dedicato */
function newsletter_confirm_customer(string $email): bool
{
    $venueMail = trim(explode(',', (string) (cfg('contact_to') ?: venue('email')))[0]);
    $lead = t('mail.news_text');
    $footer = contact_fill(t('mail.news_footer'));
    $text = t('mail.news_heading') . "\n\n$lead\n\n" . contact_page_url('home') . "\n\n$footer";
    $html = contact_mail_html(t('mail.news_heading'), t('mail.news_intro'), [], '', t('mail.button_site'), contact_page_url('home'), $footer, $lead, '', lang());
    return contact_send($email, contact_fill(t('mail.news_subject')), $text, $venueMail, (string) venue('name'), $html);
}

// ------------------------------------------------------------------ mailing list
function subscribers_file(): string { return data_dir() . '/subscribers-' . venue('id') . '.jsonl'; }
function mailchimp_configured(): bool { return (bool) preg_match('/^[a-f0-9]{20,}-[a-z]{2,3}\d{1,3}$/i', trim((string) cfg('mailchimp_api_key'))) && trim((string) cfg('mailchimp_list_id')) !== ''; }

/** Aggiunge (o aggiorna) il contatto nel pubblico Mailchimp. Restituisce '' se va bene, altrimenti l'errore. */
function mailchimp_subscribe(array $sub): string
{
    if (!mailchimp_configured() || !function_exists('curl_init')) return 'non configurato';
    $key = trim((string) cfg('mailchimp_api_key'));
    $dc = substr($key, strrpos($key, '-') + 1);
    $url = 'https://' . $dc . '.api.mailchimp.com/3.0/lists/' . rawurlencode(trim((string) cfg('mailchimp_list_id'))) . '/members/' . md5(strtolower($sub['email']));
    $call = static function (string $method, string $u, ?array $b = null) use ($key): array {
        $ch = curl_init($u);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_USERPWD => 'site:' . $key,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json']] + ($b === null ? [] : [CURLOPT_POSTFIELDS => json_encode($b, JSON_UNESCAPED_UNICODE)]));
        $out = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
        return [$code, is_string($out) ? (array) json_decode($out, true) : [], $err];
    };

    // Campi del pubblico: ogni pubblico ha i suoi (qui il telefono può chiamarsi PHONE o MMERGE4, ecc.), quindi si legge
    // l'elenco da Mailchimp (tenuto in memoria un'ora) e si compilano solo quelli che esistono davvero.
    $listUrl = 'https://' . $dc . '.api.mailchimp.com/3.0/lists/' . rawurlencode(trim((string) cfg('mailchimp_list_id')));
    $cache = dirname(subscribers_file()) . '/mailchimp-fields-' . preg_replace('/[^a-z0-9]/i', '', (string) cfg('mailchimp_list_id')) . '.json';
    $fields = is_file($cache) && filemtime($cache) > time() - 3600 ? json_decode((string) file_get_contents($cache), true) : null;
    if (!is_array($fields)) {
        [$c, $r] = $call('GET', $listUrl . '/merge-fields?count=100&fields=merge_fields.tag,merge_fields.name,merge_fields.type,merge_fields.options');
        $fields = $c === 200 ? (array) ($r['merge_fields'] ?? []) : [];
        if ($c === 200) { @file_put_contents($cache, json_encode($fields), LOCK_EX); @chmod($cache, 0600); }
    }
    $name = trim((string) ($sub['name'] ?? ''));
    [$first, $last] = array_pad(explode(' ', $name, 2), 2, '');
    $phone = (string) ($sub['phone'] ?? '');
    $merge = [];
    foreach ($fields as $f) {
        $tag = strtoupper((string) ($f['tag'] ?? '')); $label = strtolower(trim((string) ($f['name'] ?? ''))); $type = (string) ($f['type'] ?? '');
        if ($tag === '') continue;
        if ($tag === 'FNAME') $merge[$tag] = $first;
        elseif ($tag === 'LNAME') $merge[$tag] = $last;
        elseif ($type === 'text' && in_array($label, ['full name', 'fullname', 'nome completo', 'nome e cognome'], true)) $merge[$tag] = $name;
        // telefono: solo se il campo accetta numeri internazionali (con il formato USA "(###) ### - ####" Mailchimp rifiuterebbe +39…)
        elseif ($type === 'phone' && strtoupper((string) ($f['options']['phone_format'] ?? '')) !== 'US') $merge[$tag] = $phone;
        elseif ($type === 'text' && in_array($label, ['source', 'fonte', 'provenienza', 'origine'], true)) $merge[$tag] = venue('name') . ' – sito: ' . ($sub['source'] ?? 'newsletter');
    }
    $merge = array_filter($merge, static fn ($v) => $v !== '');
    $body = ['email_address' => $sub['email'], 'status_if_new' => cfg('mailchimp_double_optin') ? 'pending' : 'subscribed', 'language' => $sub['lang'] ?? 'en'];
    [$code, $res, $err] = $call('PUT', $url, $body + ($merge ? ['merge_fields' => $merge] : []));
    // un campo rifiutato non deve far perdere l'iscrizione: si riprova con la sola email
    if ($code === 400 && $merge) { @unlink($cache); [$code, $res, $err] = $call('PUT', $url, $body); }
    if ($code < 200 || $code >= 300) return 'Mailchimp ' . $code . ': ' . mb_substr((string) ($res['detail'] ?? $res['title'] ?? $err ?: 'errore'), 0, 200);
    // etichette: locale e provenienza, per segmentare le campagne
    $tags = array_map(static fn ($t) => ['name' => $t, 'status' => 'active'], array_filter([(string) venue('name'), 'Sito: ' . ($sub['source'] ?? 'newsletter'), (string) ($sub['country'] ?? '')]));
    $call('POST', $url . '/tags', ['tags' => array_values($tags)]);
    return '';
}

/** Registra un'iscrizione con consenso marketing: registro del sito (sempre) + Mailchimp (se configurato) */
function subscriber_add(string $email, string $name, string $phone, string $country, string $source, string $consentText): array
{
    $sub = ['at' => gmdate('c'), 'venue' => venue('id'), 'email' => $email, 'name' => $name, 'phone' => $phone, 'country' => strtoupper($country), 'lang' => lang(),
        'source' => $source, 'consent_text' => $consentText, 'ip' => client_ip()];
    $sub['mailchimp'] = mailchimp_configured() ? (mailchimp_subscribe($sub) ?: 'ok') : 'non configurato';
    $saved = @file_put_contents(subscribers_file(), json_encode($sub, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX) !== false;
    @chmod(subscribers_file(), 0600);
    if ($sub['mailchimp'] !== 'ok' && $sub['mailchimp'] !== 'non configurato') error_log('[site] ' . $sub['mailchimp']);
    return $sub + ['saved' => $saved];
}

/** Elenco degli iscritti senza doppioni (vale l'ultima iscrizione di ogni email) */
function subscribers_all(): array
{
    $out = [];
    foreach (@file(subscribers_file(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $r = json_decode($line, true);
        if (is_array($r) && !empty($r['email'])) { unset($r['ip']); $out[strtolower($r['email'])] = $r; }
    }
    return array_values($out);
}

/** Controlli antispam comuni ai due moduli. Restituisce false se la richiesta va ignorata in silenzio (bot). */
function contact_guard(array $in, string $bucket = 'contact'): bool
{
    $age = contact_token_age((string) ($in['token'] ?? ''));
    if (trim((string) ($in['website'] ?? '')) !== '') { guard_log($bucket, 'trappola'); return false; }
    if ($age !== null && $age < 3) { guard_log($bucket, 'troppo veloce'); return false; }
    if ($age === null || $age > 6 * 3600) { guard_log($bucket, 'gettone'); json_out(['error' => t('contact.err_expired')], 400); }
    if (!form_same_origin()) { guard_log($bucket, 'origine'); json_out(['error' => t('contact.err_generic')], 400); }
    $why = form_proof_check($in);
    if ($why !== '') { guard_log($bucket, 'sfida: ' . $why); json_out(['error' => t('contact.err_expired'), 'renew' => true], 400); }
    return true;
}

// ------------------------------------------------------------------ antispam: sfida monouso, origine, dominio email, registro
const FORM_POW_BITS = 12;        // zeri iniziali richiesti all'impronta: qualche migliaio di tentativi, una frazione di secondo nel browser
const FORM_CHALLENGE_TTL = 1800; // secondi di validità di una sfida

/** Registro dei rifiuti (mai l'email): serve a capire quanti bot arrivano e dove si fermano */
function guard_log(string $bucket, string $reason): void
{
    $f = data_dir() . '/guard.log';
    if (@filesize($f) > 1048576) @rename($f, $f . '.1');
    @file_put_contents($f, gmdate('c') . "\t" . $bucket . "\t" . $reason . "\t" . substr(hash('sha256', client_ip() . site_secret()), 0, 10) . "\n", FILE_APPEND | LOCK_EX);
    @chmod($f, 0600);
}

/** La richiesta deve partire da una pagina del sito stesso (i browser lo dichiarano; un programma che scrive da fuori no) */
function form_same_origin(): bool
{
    $host = preg_replace('/:\d+$/', '', strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')));
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin !== '' && strtolower((string) parse_url($origin, PHP_URL_HOST)) !== $host) return false;
    $site = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
    return $site === '' || $site === 'same-origin';
}

/** GET /form-challenge → sfida firmata e monouso che il browser deve risolvere prima di inviare un modulo */
function form_challenge_handle(): never
{
    if (!rate_ok('challenge', client_ip(), 60, 3600)) json_out(['error' => t('newsletter.err_rate')], 429);
    $ts = (string) time(); $id = bin2hex(random_bytes(8));
    json_out(['challenge' => $ts . '.' . $id . '.' . substr(hash_hmac('sha256', "challenge|$ts|$id", site_secret()), 0, 24), 'bits' => FORM_POW_BITS]);
}

/** [id, età in secondi] di una sfida autentica, altrimenti null */
function form_challenge_parse(string $c): ?array
{
    [$ts, $id, $sig] = explode('.', $c, 3) + ['', '', ''];
    if (!ctype_digit($ts) || !preg_match('/^[a-f0-9]{16}$/', $id) || !hash_equals(substr(hash_hmac('sha256', "challenge|$ts|$id", site_secret()), 0, 24), $sig)) return null;
    return [$id, time() - (int) $ts];
}

/** Controlla sfida e soluzione senza consumarla. '' se va bene, altrimenti il motivo (per il registro). */
function form_proof_check(array $in): string
{
    $c = (string) ($in['challenge'] ?? ''); $nonce = (string) ($in['nonce'] ?? '');
    if ($c === '') return 'assente';
    $p = form_challenge_parse($c);
    if ($p === null) return 'firma';
    if ($p[1] < 0 || $p[1] > FORM_CHALLENGE_TTL) return 'scaduta';
    if (!preg_match('/^\d{1,9}$/', $nonce)) return 'soluzione mancante';
    $bin = hash('sha256', $c . ':' . $nonce, true); $bits = 0;
    foreach (str_split($bin) as $ch) { $b = ord($ch); if ($b === 0) { $bits += 8; continue; } while (($b & 0x80) === 0) { $bits++; $b <<= 1; } break; }
    return $bits >= FORM_POW_BITS ? '' : 'soluzione errata';
}

/** Consuma la sfida: true la prima volta, false se era già stata usata (ogni sfida vale per un solo invio) */
function form_proof_consume(array $in): bool
{
    $p = form_challenge_parse((string) ($in['challenge'] ?? ''));
    if ($p === null) return false;
    $fh = @fopen(data_dir() . '/challenges-used.json', 'c+');
    if (!$fh) return true;
    flock($fh, LOCK_EX);
    $all = json_decode((string) stream_get_contents($fh), true) ?: [];
    $now = time();
    $all = array_filter($all, static fn ($t) => $t > $now - FORM_CHALLENGE_TTL - 60);
    $fresh = !isset($all[$p[0]]);
    $all[$p[0]] = $now;
    ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($all)); flock($fh, LOCK_UN); fclose($fh);
    return $fresh;
}

/** Il dominio dell'email deve poter ricevere posta. Se il DNS non risponde affatto non si blocca nessuno. */
function email_domain_ok(string $email): bool
{
    $domain = substr((string) strrchr($email, '@'), 1);
    if ($domain === '' || !function_exists('checkdnsrr')) return true;
    if (@checkdnsrr($domain . '.', 'MX') || @checkdnsrr($domain . '.', 'A') || @checkdnsrr($domain . '.', 'AAAA')) return true;
    return !@checkdnsrr('gmail.com.', 'MX');   // DNS fuori uso: meglio accettare
}

function newsletter_handle(): never
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') json_out(['error' => 'Method not allowed'], 405);
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) $in = $_POST;
    lang(in_array($in['lang'] ?? '', JM_LANGS, true) ? $in['lang'] : JM_LANGS[0]);
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    if (!contact_guard($in, 'newsletter')) json_out(['ok' => true, 'message' => t('newsletter.ok')]);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160 || preg_match('/[\r\n]/', $email)) json_out(['error' => t('contact.err_email'), 'field' => 'email'], 400);
    if (!email_domain_ok($email)) { guard_log('newsletter', 'dominio email'); json_out(['error' => t('contact.err_email'), 'field' => 'email'], 400); }
    // limiti: per indirizzo IP (ora e giorno) e complessivo del sito, contro le iscrizioni a raffica da molti indirizzi
    if (!rate_ok('newsletter', client_ip(), 5, 3600) || !rate_ok('newsletterday', client_ip(), 15, 86400) || !rate_ok('newsletterall', 'all', 40, 3600)) {
        guard_log('newsletter', 'limite'); json_out(['error' => t('newsletter.err_rate')], 429);
    }
    if (!form_proof_consume($in)) { guard_log('newsletter', 'sfida: già usata'); json_out(['error' => t('contact.err_expired'), 'renew' => true], 400); }
    $sub = subscriber_add($email, '', '', '', 'newsletter', t('newsletter.consent_plain'));
    if (!$sub['saved'] && $sub['mailchimp'] !== 'ok') json_out(['error' => t('contact.err_generic')], 502);
    newsletter_confirm_customer($email);   // benvenuto al cliente; se non parte l'iscrizione resta valida
    json_out(['ok' => true, 'message' => t('newsletter.ok')]);
}

function contact_handle(): never
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') json_out(['error' => 'Method not allowed'], 405);
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) $in = $_POST;
    lang(in_array($in['lang'] ?? '', JM_LANGS, true) ? $in['lang'] : JM_LANGS[0]);

    $name = trim(preg_replace('/\s+/', ' ', (string) ($in['name'] ?? '')));
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    $phone = preg_replace('/[\s().-]/', '', trim((string) ($in['phone'] ?? '')));
    $country = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($in['country'] ?? '')));
    $message = trim((string) ($in['message'] ?? ''));
    $topic = preg_replace('/[^a-z-]/', '', (string) ($in['topic'] ?? 'general')) ?: 'general';
    $marketing = ($in['marketing'] ?? false) === true || ($in['marketing'] ?? '') === 'on';

    // bot: campo trappola compilato oppure modulo inviato troppo in fretta → si risponde "ok" senza inviare nulla
    if (!contact_guard($in)) json_out(['ok' => true]);

    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) json_out(['error' => t('contact.err_name'), 'field' => 'name'], 400);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160) json_out(['error' => t('contact.err_email'), 'field' => 'email'], 400);
    // telefono obbligatorio, sempre con prefisso internazionale: +<prefisso><numero>
    if (!preg_match('/^\+[1-9]\d{6,14}$/', $phone) || strlen($country) !== 2) json_out(['error' => t('contact.err_phone'), 'field' => 'phone'], 400);
    if (mb_strlen($message) < 5 || mb_strlen($message) > 5000) json_out(['error' => t('contact.err_message'), 'field' => 'message'], 400);
    if (($in['privacy'] ?? false) !== true && ($in['privacy'] ?? '') !== 'on') json_out(['error' => t('contact.err_privacy'), 'field' => 'privacy'], 400);
    if (preg_match('/[\r\n]/', $name . $email)) json_out(['error' => t('contact.err_generic')], 400);
    if (!email_domain_ok($email)) { guard_log('contact', 'dominio email'); json_out(['error' => t('contact.err_email'), 'field' => 'email'], 400); }
    if (!rate_ok('contact', client_ip(), 5, 3600)) { guard_log('contact', 'limite'); json_out(['error' => t('contact.err_rate')], 429); }
    if (!form_proof_consume($in)) { guard_log('contact', 'sfida: già usata'); json_out(['error' => t('contact.err_expired'), 'renew' => true], 400); }

    // alcuni argomenti hanno un destinatario proprio, definito nella scheda del locale (contact_routes); gli altri vanno a contact_to
    $to = (string) (venue("contact_routes.$topic") ?: cfg('contact_to') ?: venue('email'));
    $topics = ['booking' => 'Prenotazione ristorante', 'general' => 'Informazioni', 'corporate' => 'Eventi aziendali', 'restaurant' => 'Ristorante', 'aperitif' => 'Aperitivo', 'private' => 'Feste private', 'tables' => 'Tavoli club'];
    $topicName = $topics[$topic] ?? 'Informazioni';
    $countryName = contact_country_name($country);
    $page = contact_page_name(mb_substr((string) ($in['page'] ?? ''), 0, 200));
    $subject = '[' . venue('name') . '] ' . $topicName . ' – ' . $name;
    $text = "Nuovo messaggio dal sito " . venue('name') . "\n\n"
        . "Nome:       $name\nEmail:      $email\nTelefono:   $phone\nPaese:      $countryName\nArgomento:  $topicName\nLingua:     " . contact_language_name($country) . "\nPagina:     $page\nMarketing:  " . ($marketing ? 'sì, iscritto alla mailing list' : 'no') . "\n\n"
        . "Messaggio:\n$message\n\n— Rispondi a questa email per scrivere direttamente a $name.";
    // Il pulsante "Rispondi" apre un'email nuova: ci si riporta sotto il messaggio del cliente, citato, così chi risponde
    // lo ha davanti e il cliente ritrova la sua richiesta. (I programmi di posta limitano la lunghezza: oltre si tronca.)
    $now = new DateTime('now', new DateTimeZone('Europe/Rome'));
    $short = mb_strlen($message) > 1200 ? rtrim(mb_substr($message, 0, 1200)) . ' […]' : $message;
    $quote = "\r\n\r\n\r\n— Il " . $now->format('d/m/Y') . " alle " . $now->format('H:i') . ", $name ha scritto:\r\n> " . str_replace(["\r\n", "\r", "\n"], "\r\n> ", $short) . "\r\n";
    $h = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $link = 'color:' . contact_mail_theme()['accent'] . ';text-decoration:none';
    $html = contact_mail_html($name, 'Nuova richiesta · ' . $topicName, [
        ['Nome', $h($name)],
        ['Email', '<a href="mailto:' . $h($email) . '" style="' . $link . '">' . $h($email) . '</a>'],
        ['Telefono', '<a href="tel:' . $h($phone) . '" style="' . $link . '">' . $h($phone) . '</a>'],
        ['Paese', $h($countryName)],
        ['Argomento', $h($topicName)],
        ['Lingua', $h(contact_language_name($country))],
        ['Pagina', $h($page)],
        ['Marketing', $marketing ? 'Sì – iscritto alla mailing list' : 'No'],
    ], $message, 'Rispondi a ' . explode(' ', $name)[0], 'mailto:' . $email . '?subject=' . rawurlencode('Re: ' . $topicName . ' – ' . venue('name')) . '&body=' . rawurlencode($quote),
        'Messaggio inviato dal modulo contatti di ' . preg_replace('#^https?://#', '', (string) venue('url')) . '. Puoi anche rispondere direttamente a questa email: la risposta arriva a ' . $name . '.');
    $sent = contact_send($to, $subject, $text, $email, $name, $html);

    $sub = $marketing ? subscriber_add($email, $name, $phone, $country, 'contatti-' . $topic, t('contact.marketing')) : null;

    // registro dei messaggi (protetto, fuori dal sito pubblico): copia di sicurezza se l'email non arriva
    @file_put_contents(data_dir() . '/contacts-' . gmdate('Y-m') . '.jsonl',
        json_encode(['at' => gmdate('c'), 'venue' => venue('id'), 'name' => $name, 'email' => $email, 'phone' => $phone, 'country' => $country, 'topic' => $topic, 'lang' => lang(),
            'message' => $message, 'marketing' => $marketing, 'sent' => $sent], JSON_UNESCAPED_UNICODE) . "\n",
        FILE_APPEND | LOCK_EX);

    if (!$sent) json_out(['error' => t('contact.err_send')], 502);
    contact_confirm_customer($email, $name, $phone, $topic, $message, $marketing);   // copia di cortesia al cliente, nella sua lingua
    json_out(['ok' => true, 'message' => t('contact.ok'), 'topic' => $topic]);
}
