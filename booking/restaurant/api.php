<?php
/**
 * API prenotazioni Justme.
 * Pubbliche:  config, availability, create_booking, abandon, session_status
 * Admin (header Authorization: Bearer <admin_token> oppure X-Admin-Token):
 *             admin_calendar, admin_day, admin_set_day, admin_bookings, admin_booking, admin_refund
 */
declare(strict_types=1);
defined('JM_APP') || define('JM_APP', true);
require_once __DIR__ . '/lib/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string) ($_GET['action'] ?? '');

try {
    if (str_starts_with($action, 'admin_')) require_admin();
    // locale senza ristorante: restano solo i link di pagamento, Stripe e i controlli
    if (!restaurant_enabled() && !in_array($action, ['create_payment', 'payment_status', 'admin_payments', 'admin_payment_refund', 'admin_connect_status', 'admin_connect_url', 'admin_test_email', 'health'], true)) {
        json_out(['error' => 'Non disponibile in questo locale'], 404);
        exit;
    }
    if (events_enabled()) events_flush_later(); // ritenta le notifiche in sospeso a fine richiesta

    switch ($action) {
        // ------------------------------------------------------------- pubbliche
        case 'config':
            json_out([
                'venueName' => cfg('venue_name'),
                'onlineBooking' => online_booking(),
                'venuePhone' => (string) cfg('venue_phone'),
                'depositEur' => deposit_cents() / 100,
                'depositEurMax' => deposit_max_cents() / 100,
                'maxGuestsPerBooking' => (int) cfg('max_guests_per_booking'),
                'checkoutMode' => cfg('checkout_mode') === 'hosted' ? 'hosted' : 'embedded',
                'stripePublishableKey' => stripe_publishable(),
                'stripeAccount' => connect_enabled() ? (string) cfg('connect_account') : null,
                'transactionFee' => connect_enabled() && fee_cents(10000) > 0
                    ? ['fixedEur' => (float) cfg('transaction_fee_eur'), 'percent' => (float) cfg('transaction_fee_percent'), 'label' => fee_label()]
                    : null,
                'today' => rome_today(),
                'arrivalSlots' => arrival_slots(),
                'privacyUrl' => (string) cfg('privacy_url'),
                'consentLabel' => ['it' => consent_label('it'), 'en' => consent_label('en')],
                'policy' => ['it' => policy_points('it'), 'en' => policy_points('en')],
                'phoneCountries' => array_values(array_filter(array_map('strtolower', (array) cfg('phone_countries')), static fn ($c) => preg_match('/^[a-z]{2}$/', $c))),
                'firstBookableDate' => booking_first_date(),
                'lastBookableDate' => booking_last_date(),
            ]);
            break;

        case 'availability':
            $from = is_valid_date($_GET['from'] ?? null) ? $_GET['from'] : rome_today();
            $to = is_valid_date($_GET['to'] ?? null) ? $_GET['to'] : add_days($from, 41);
            $days = [];
            foreach (date_range($from, $to, 62) as $date) {
                $st = get_day_status($date);
                $blocked = booking_window_check($date);
                $noSlots = !$blocked && !arrival_slots_for($date); // tutti gli orari sold out
                $bookable = !$blocked && $st['open'] && $st['remaining'] > 0 && !$noSlots;
                $days[] = [
                    'date' => $date,
                    'bookable' => $bookable,
                    'remaining' => $bookable ? $st['remaining'] : 0,
                    'depositEur' => deposit_cents($date) / 100,
                    'soldOutSlots' => $bookable ? $st['closedSlots'] : [],
                    'reason' => $blocked ? 'out_of_window' : (!$st['open'] ? 'closed' : ($st['remaining'] <= 0 || $noSlots ? 'full' : null)),
                ];
            }
            json_out(['days' => $days]);
            break;

        case 'create_booking':
            require_method('POST');
            if (!online_booking()) throw new JmError(403, 'Le prenotazioni online sono sospese: chiama il ' . cfg('venue_phone') . ' · Online booking is paused: please call us');
            create_booking();
            break;

        case 'abandon':
            require_method('POST');
            $in = body_json();
            $b = get_booking((string) ($in['id'] ?? ''));
            if ($b && $b['status'] === 'pending' && hash_equals((string) $b['stripe_session_id'], (string) ($in['sessionId'] ?? '')) && stripe_enabled()) {
                try {
                    sync_from_session(stripe_request('POST', 'checkout/sessions/' . rawurlencode($b['stripe_session_id']) . '/expire'));
                } catch (Throwable $e) {
                    try { sync_from_session(stripe_request('GET', 'checkout/sessions/' . rawurlencode($b['stripe_session_id']))); } catch (Throwable $e2) {}
                }
            }
            json_out(['ok' => true]);
            break;

        case 'session_status':
            $sid = (string) ($_GET['session_id'] ?? '');
            if (!preg_match('/^cs_[A-Za-z0-9_]+$/', $sid)) throw new JmError(400, 'Sessione non valida');
            $local = get_booking_by_session($sid);
            if (!$local) throw new JmError(404, 'Prenotazione non trovata');
            if (!stripe_enabled()) throw new JmError(503, 'Pagamenti non configurati');
            $session = stripe_request('GET', 'checkout/sessions/' . rawurlencode($sid));
            $b = sync_from_session($session) ?? $local;
            json_out([
                'status' => $b['status'],
                'sessionStatus' => $session['status'] ?? null,
                'booking' => ['date' => $b['date'], 'arrivalTime' => $b['arrival_time'] ?? null, 'firstName' => $b['first_name'], 'guests' => (int) $b['guests'], 'amountEur' => $b['amount_cents'] / 100, 'feeEur' => ((int) ($b['fee_cents'] ?? 0)) / 100, 'id' => $b['id'], 'email' => $b['email']],
            ]);
            break;

        // ------------------------------------------------------------- link di pagamento
        case 'create_payment':
            require_method('POST');
            create_payment();
            break;

        case 'payment_status':
            $sid = (string) ($_GET['session_id'] ?? '');
            if (!preg_match('/^cs_[A-Za-z0-9_]+$/', $sid)) throw new JmError(400, 'Sessione non valida');
            $local = get_payment_by_session($sid);
            if (!$local) throw new JmError(404, 'Pagamento non trovato');
            if (!stripe_enabled()) throw new JmError(503, 'Pagamenti non configurati');
            $session = stripe_request('GET', 'checkout/sessions/' . rawurlencode($sid));
            $p = sync_payment_from_session($session) ?? $local;
            json_out([
                'status' => $p['status'], 'sessionStatus' => $session['status'] ?? null,
                'payment' => ['id' => $p['id'], 'firstName' => $p['first_name'], 'email' => $p['email'], 'eventDate' => $p['event_date'],
                    'amountEur' => $p['amount_cents'] / 100, 'feeEur' => $p['fee_cents'] / 100],
            ]);
            break;

        case 'admin_payments':
            $list = array_map('public_payment', list_payments([
                'status' => $_GET['status'] ?? 'all', 'q' => $_GET['q'] ?? null, 'issuer' => $_GET['issuer'] ?? null,
                'from' => $_GET['from'] ?? null, 'to' => $_GET['to'] ?? null, 'limit' => $_GET['limit'] ?? 500,
            ]));
            $paid = array_filter($list, static fn ($p) => $p['status'] === 'paid');
            $refunded = array_filter($list, static fn ($p) => $p['status'] === 'refunded');
            json_out([
                'count' => count($list), 'payments' => $list, 'baseUrl' => payments_url(),
                'minEur' => payments_min_eur(), 'maxEur' => payments_max_eur(),
                'paidCount' => count($paid), 'paidEur' => array_sum(array_column($paid, 'amountEur')),
                'refundedCount' => count($refunded), 'refundedEur' => array_sum(array_column($refunded, 'amountEur')),
            ]);
            break;

        case 'admin_payment_refund':
            require_method('POST');
            $in = body_json();
            refund_payment((string) ($in['id'] ?? ''));
            break;

        // ------------------------------------------------------------- admin
        case 'admin_calendar':
            $from = is_valid_date($_GET['from'] ?? null) ? $_GET['from'] : rome_today();
            $to = is_valid_date($_GET['to'] ?? null) ? $_GET['to'] : add_days($from, 30);
            json_out(['days' => array_map('get_day_status', date_range($from, $to, 370))]);
            break;

        case 'admin_day':
            $date = $_GET['date'] ?? null;
            if (!is_valid_date($date)) throw new JmError(400, 'Data non valida');
            json_out(get_day_status($date) + ['arrivalSlots' => arrival_slots(), 'slotGuests' => (object) slot_guests($date), 'depositEur' => deposit_cents($date) / 100]);
            break;

        case 'admin_set_day':
            require_method('POST');
            $in = body_json();
            $date = $in['date'] ?? null;
            if (!is_valid_date($date)) throw new JmError(400, 'Data non valida');
            $open = $in['open'] ?? null;
            $capacity = $in['capacity'] ?? null;
            if ($open !== null && !is_bool($open)) throw new JmError(400, '"open" deve essere true/false');
            if ($capacity !== null && (!is_int($capacity) || $capacity < 0 || $capacity > 2000)) throw new JmError(400, '"capacity" deve essere un intero tra 0 e 2000');
            $closedSlots = $in['closedSlots'] ?? null;
            if ($closedSlots !== null) {
                if (!is_array($closedSlots)) throw new JmError(400, '"closedSlots" deve essere una lista di orari, es. ["20:00","20:15"]');
                $bad = array_diff(array_map('strval', $closedSlots), arrival_slots());
                if ($bad) throw new JmError(400, 'Orari non validi: ' . implode(', ', $bad) . '. Orari possibili: ' . implode(', ', arrival_slots()));
            }
            // anticipo speciale a persona per questa data: numero in euro; null o 0 = torna alla tariffa normale
            $deposit = false;
            if (array_key_exists('depositEur', $in)) {
                $v = $in['depositEur'];
                if ($v !== null && (!is_numeric($v) || $v < 0 || $v > 5000)) throw new JmError(400, '"depositEur" deve essere un importo tra 0 e 5000 (0 o null = tariffa normale)');
                $deposit = $v === null ? null : (int) round(((float) $v) * 100);
            }
            if ($open === null && $capacity === null && $closedSlots === null && $deposit === false) throw new JmError(400, 'Specifica "open", "capacity", "closedSlots" o "depositEur"');
            $st = set_day_settings($date, $open, $capacity, $closedSlots, $deposit);
            $st += ['arrivalSlots' => arrival_slots(), 'slotGuests' => (object) slot_guests($date), 'depositEur' => deposit_cents($date) / 100];
            $booked = $st['confirmedPax'] + $st['pendingPax'];
            if ($st['capacity'] < $booked) $st['warning'] = "Capacità inferiore ai posti già prenotati ($booked)";
            json_out($st);
            break;

        case 'admin_random_sold_out':
            require_method('POST');
            json_out(random_sold_out());
            break;

        case 'admin_connect_status':
            json_out([
                'clientIdSet' => cfg_set('connect_client_id') && cfg_set('connect_secret_key'),
                'connected' => connect_enabled(),
                'account' => (string) cfg('connect_account') ?: null,
                'fee' => connect_enabled() ? ['fixedEur' => (float) cfg('transaction_fee_eur'), 'percent' => (float) cfg('transaction_fee_percent'), 'label' => fee_label()] : null,
            ]);
            break;

        case 'admin_connect_url':
            json_out(['url' => connect_oauth_url()]);
            break;

        case 'admin_summary':
            $from = (string) ($_GET['from'] ?? rome_today());
            $to = (string) ($_GET['to'] ?? $from);
            if (!is_valid_date($from) || !is_valid_date($to) || $to < $from) throw new JmError(400, 'Intervallo non valido');
            json_out(booking_summary($from, $to));
            break;

        case 'admin_bookings':
            foreach (['date', 'from', 'to'] as $k) {
                if (!empty($_GET[$k]) && !is_valid_date($_GET[$k])) throw new JmError(400, 'Data non valida');
            }
            $list = array_map('public_booking', list_bookings([
                'date' => $_GET['date'] ?? null, 'from' => $_GET['from'] ?? null, 'to' => $_GET['to'] ?? null,
                'status' => $_GET['status'] ?? 'confirmed', 'q' => $_GET['q'] ?? null, 'limit' => $_GET['limit'] ?? 500,
            ]));
            json_out(['count' => count($list), 'totalGuests' => array_sum(array_column($list, 'guests')), 'bookings' => $list]);
            break;

        case 'admin_booking':
            $b = get_booking((string) ($_GET['id'] ?? ''));
            if (!$b) throw new JmError(404, 'Prenotazione non trovata');
            json_out(public_booking($b));
            break;

        case 'admin_refund':
            require_method('POST');
            $in = body_json();
            refund_booking((string) ($in['id'] ?? ''));
            break;

        case 'admin_customers':
            $consentOnly = ($_GET['consent'] ?? '') === '1';
            $list = list_customers([
                'segment' => $_GET['segment'] ?? 'all', 'consent_only' => $consentOnly,
                'q' => $_GET['q'] ?? null, 'limit' => $_GET['limit'] ?? 500, 'order' => $_GET['order'] ?? null,
            ]);
            json_out([
                'count' => count($list),
                'segments' => segment_counts($consentOnly),
                'customers' => array_map('public_customer', $list),
                'privacyConfigured' => (string) cfg('privacy_url') !== '',
            ]);
            break;

        case 'admin_customers_export':
            $consentOnly = ($_GET['consent'] ?? '1') !== '0';
            $excel = ($_GET['format'] ?? '') === 'excel';
            $segment = (string) ($_GET['segment'] ?? 'all');
            $list = list_customers(['segment' => $segment, 'consent_only' => $consentOnly, 'q' => $_GET['q'] ?? null, 'limit' => 20000, 'order' => 'name']);
            $sep = $excel ? ';' : ',';
            $out = fopen('php://temp', 'w+');
            if ($excel) fwrite($out, "\xEF\xBB\xBF");   // BOM: Excel riconosce gli accenti
            fputcsv($out, ['Email Address', 'First Name', 'Last Name', 'Phone Number', 'Language', 'Country', 'Visits', 'First Visit', 'Last Visit',
                           'Total Guests', 'Deposits Paid EUR', 'Marketing Consent', 'Consent Date', 'Tags', 'Unsubscribe URL'], $sep, '"', '');
            foreach ($list as $c) {
                $p = public_customer($c);
                fputcsv($out, [
                    $p['email'], $p['firstName'], $p['lastName'], $p['phone'], $p['lang'], $p['country'], $p['visits'], $p['firstVisit'], $p['lastVisit'],
                    $p['totalGuests'], number_format($p['totalPaidEur'], 2, $excel ? ',' : '.', ''), $p['marketingConsent'] ? 'yes' : 'no',
                    $p['consentAt'], implode(', ', customer_tags($c)), unsubscribe_url($c),
                ], $sep, '"', '');
            }
            rewind($out);
            $name = 'justme-clienti-' . preg_replace('/[^a-z]/', '', $segment) . ($consentOnly ? '-consenso' : '') . '-' . rome_today() . '.csv';
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $name . '"');
            header('Cache-Control: no-store');
            echo stream_get_contents($out);
            break;

        case 'admin_campaigns':
            foreach (['from', 'to'] as $k) {
                if (!empty($_GET[$k]) && !is_valid_date($_GET[$k])) throw new JmError(400, 'Data non valida');
            }
            json_out(['campaigns' => campaign_stats($_GET['from'] ?? null, $_GET['to'] ?? null)]);
            break;

        case 'admin_customer_consent':
            require_method('POST');
            $in = body_json();
            $email = strtolower(trim((string) ($in['email'] ?? '')));
            $c = q('SELECT * FROM customers WHERE email = ?', [$email])->fetch();
            if (!$c) throw new JmError(404, 'Cliente non trovato');
            if (($in['consent'] ?? null) !== false) throw new JmError(400, 'Dal pannello il consenso si può solo revocare');
            q('UPDATE customers SET marketing_consent = 0, unsubscribed_at = ?, updated_at = ? WHERE email = ?', [now_iso(), now_iso(), $email]);
            json_out(public_customer(q('SELECT * FROM customers WHERE email = ?', [$email])->fetch()));
            break;

        case 'admin_update_booking':
            // correzione dei recapiti (es. email scritta male dal cliente); con resend=true rimanda la conferma
            require_method('POST');
            $in = body_json();
            $b = get_booking((string) ($in['id'] ?? ''));
            if (!$b) throw new JmError(404, 'Prenotazione non trovata');
            $old = (string) $b['email'];
            $email = strtolower(trim((string) ($in['email'] ?? $old)));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new JmError(400, 'Indirizzo email non valido');
            if ($email !== $old) {
                q('UPDATE bookings SET email = ? WHERE id = ?', [$email, $b['id']]);
                $b = get_booking($b['id']);
                sync_customer($b);
                // il profilo con l'email sbagliata resta senza prenotazioni: si elimina
                if (!q("SELECT 1 FROM bookings WHERE email = ? AND status IN ('confirmed','refunded')", [$old])->fetchColumn()) {
                    q('DELETE FROM customers WHERE email = ?', [$old]);
                }
                if ($b['status'] === 'confirmed') emit_event('booking.updated', $b, ['email' => ['from' => $old, 'to' => $email]]);
            }
            $sent = null;
            if (!empty($in['resend'])) {
                if ($b['status'] !== 'confirmed') throw new JmError(409, 'Si può reinviare la conferma solo di una prenotazione confermata');
                if (!mail_enabled()) throw new JmError(503, 'Invio email disattivato o non configurato');
                [$subject, $html, $text, $attachments] = mail_customer_confirmed($b);
                if (!send_mail($b['email'], $subject, $html, $text, null, $attachments)) throw new JmError(502, 'Email aggiornata, ma invio non riuscito. ' . mail_last_error());
                q('UPDATE bookings SET mail_confirm_at = ? WHERE id = ?', [now_iso(), $b['id']]);
                $b = get_booking($b['id']);
                $sent = $b['email'];
            }
            json_out(['booking' => public_booking($b), 'resentTo' => $sent]);
            break;

        case 'admin_set_arrival':
            require_method('POST');
            $in = body_json();
            $v = $in['arrived'] ?? null;
            if (is_bool($v)) $v = $v ? 'yes' : 'no';
            $b = set_arrival((string) ($in['id'] ?? ''), $v === null || $v === '' ? null : (string) $v);
            json_out(['booking' => public_booking($b), 'day' => get_day_status($b['date'])]);
            break;

        case 'admin_test_event':
            // invio immediato di una notifica di prova al relay, per verificare il collegamento
            require_method('POST');
            if (!events_enabled()) throw new JmError(503, 'Imposta events_url in config.php');
            $b = q("SELECT * FROM bookings WHERE status = 'confirmed' ORDER BY confirmed_at DESC LIMIT 1")->fetch() ?: [
                'id' => 'bk_PROVA', 'date' => add_days(rome_today(), 1), 'arrival_time' => '21:00', 'first_name' => 'Mario', 'last_name' => 'Rossi',
                'email' => 'mario.rossi@example.com', 'phone' => '+393331234567', 'guests' => 2, 'amount_cents' => 3000, 'fee_cents' => 100,
                'status' => 'confirmed', 'lang' => 'it', 'created_at' => now_iso(), 'confirmed_at' => now_iso(), 'source' => null, 'country' => 'it',
            ];
            $payload = ['id' => 'evt_test_' . bin2hex(random_bytes(4)), 'type' => 'booking.test', 'occurredAt' => now_iso(), 'venue' => (string) cfg('venue_name'),
                'booking' => public_booking($b), 'changes' => (object) [], 'day' => event_day($b['date']), 'message' => event_message('booking.test', $b), 'test' => true];
            [$ok, $info] = event_post(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'booking.test');
            if (!$ok) throw new JmError(502, 'Il relay non ha risposto correttamente: ' . $info);
            json_out(['ok' => true, 'info' => $info, 'queue' => events_status()]);
            break;

        case 'admin_test_email':
            require_method('POST');
            $in = body_json();
            $to = trim((string) ($in['to'] ?? ''));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new JmError(400, 'Indirizzo email non valido');
            if (!mail_enabled()) throw new JmError(503, 'Invio email disattivato o non configurato (mail_enabled / mail_from)');
            $lang = lang_of($in['lang'] ?? 'it');
            if (!restaurant_enabled()) {   // locale senza ristorante: l'email di prova è il riepilogo di un pagamento
                [$subject, $html, $text] = mail_payment_customer([
                    'id' => 'pay_PROVA', 'amount_cents' => 20000, 'fee_cents' => payment_fee_cents(), 'event_date' => add_days(rome_today(), 3),
                    'first_name' => $lang === 'en' ? 'John' : 'Mario', 'last_name' => $lang === 'en' ? 'Smith' : 'Rossi',
                    'email' => $to, 'phone' => '+393331234567', 'lang' => $lang, 'status' => 'paid', 'issuer' => '',
                ]);
                if (!send_mail($to, '[PROVA] ' . $subject, $html, $text)) throw new JmError(502, 'Invio non riuscito: controlla smtp_host, smtp_user e smtp_pass');
                json_out(['ok' => true, 'to' => $to]);
                break;
            }
            $sample = [
                'id' => 'bk_PROVA', 'date' => add_days(rome_today(), 3), 'arrival_time' => '21:00',
                'first_name' => $lang === 'en' ? 'John' : 'Mario', 'last_name' => $lang === 'en' ? 'Smith' : 'Rossi',
                'email' => $to, 'phone' => '+393331234567', 'guests' => 4, 'amount_cents' => 4 * deposit_cents(add_days(rome_today(), 3)),
                'lang' => $lang, 'status' => 'confirmed',
            ];
            $kind = (string) ($in['kind'] ?? 'confirmed');
            $parts = $kind === 'restaurant' ? mail_restaurant_new($sample) : ($kind === 'refunded' ? mail_customer_refunded($sample) : mail_customer_confirmed($sample));
            [$subject, $html, $text] = $parts;
            if (!send_mail($to, '[PROVA] ' . $subject, $html, $text, null, $parts[3] ?? [])) throw new JmError(502, 'Invio non riuscito. ' . mail_last_error());
            json_out(['sent' => true, 'to' => $to, 'from' => cfg('mail_from'), 'via' => smtp_enabled() ? 'smtp ' . cfg('smtp_host') : 'mail() del server']);
            break;

        case 'health':
            $dd = data_dir();
            json_out([
                'ok' => true,
                'version' => is_file(__DIR__ . '/BUILD') ? trim((string) file_get_contents(__DIR__ . '/BUILD')) : 'dev',
                'php' => PHP_VERSION,
                'stripe' => stripe_enabled(),
                'webhook' => (string) cfg('stripe_webhook_secret') !== '' && !str_contains((string) cfg('stripe_webhook_secret'), '...'),
                'adminToken' => strlen((string) cfg('admin_token')) >= 16,
                'mail' => mail_enabled(),
                'mailVia' => smtp_enabled() ? 'smtp' : 'mail()',
                'privacyUrl' => (string) cfg('privacy_url') !== '',
                'connect' => connect_enabled(),
                'events' => events_enabled(),
                'transactionFee' => fee_cents(10000) > 0,
                'dataOutsideWebroot' => $dd['outside_webroot'],
            ]);
            break;

        default:
            throw new JmError(404, 'Azione sconosciuta');
    }
} catch (JmError $e) {
    json_out(['error' => $e->getMessage()], $e->status);
} catch (Throwable $e) {
    error_log('[justme] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    json_out(['error' => 'Errore interno'], 500);
}

// =============================================================================

function require_method(string $m): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $m) throw new JmError(405, 'Metodo non consentito');
}

function require_admin(): void
{
    $token = (string) cfg('admin_token');
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $given = preg_replace('/^Bearer\s+/i', '', (string) $auth);
    if ($given === '') $given = (string) ($_SERVER['HTTP_X_ADMIN_TOKEN'] ?? ''); // alcuni hosting rimuovono Authorization
    if (strlen($token) < 16 || !hash_equals($token, $given)) {
        usleep(300000);
        throw new JmError(401, 'Non autorizzato');
    }
}

function create_booking(): void
{
    $in = body_json();
    $lang = lang_of($in['lang'] ?? 'it');
    if (!stripe_enabled()) throw new JmError(503, t('not_configured', $lang));
    rate_limit($lang);

    $date = $in['date'] ?? null;
    $firstName = clean($in['firstName'] ?? '', 60);
    $lastName = clean($in['lastName'] ?? '', 60);
    $email = mb_strtolower(clean($in['email'] ?? '', 120));
    $phone = preg_replace('/[\s().-]/', '', clean($in['phone'] ?? '', 30)) ?? '';
    $arrival = (string) ($in['arrivalTime'] ?? '');
    $country = strtolower((string) ($in['country'] ?? ''));
    $country = preg_match('/^[a-z]{2}$/', $country) ? $country : null;
    $source = strtolower(preg_replace('/[^A-Za-z0-9_.\-]/', '', (string) ($in['source'] ?? '')) ?? '');
    $source = $source !== '' ? substr($source, 0, 60) : null;
    $consent = ($in['marketingConsent'] ?? false) === true;
    if (($in['acceptPolicy'] ?? false) !== true) throw new JmError(400, t('policy_missing', $lang));
    $guests = $in['guests'] ?? null;
    $max = (int) cfg('max_guests_per_booking');

    if (!is_valid_date($date)) throw new JmError(400, t('bad_date', $lang));
    if ($why = booking_window_check($date)) throw new JmError(400, t($why, $lang));
    if ($firstName === '' || $lastName === '') throw new JmError(400, t('name', $lang));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new JmError(400, t('email', $lang));
    if (!is_int($guests) || $guests < 1 || $guests > $max) throw new JmError(400, t('guests', $lang, ['max' => $max]));
    if (!in_array($arrival, arrival_slots_for($date), true)) {
        $soldOut = in_array($arrival, get_day_settings($date)['closedSlots'], true);
        throw new JmError($soldOut ? 409 : 400, $soldOut ? t('slot_sold_out', $lang, ['time' => $arrival]) : t('time', $lang));
    }
    // formato internazionale E.164 (es. +393331234567), inviato dal selettore con prefisso
    if ($phone === '') throw new JmError(400, t('phone_missing', $lang));
    if (!preg_match('/^\+[1-9]\d{6,14}$/', $phone)) throw new JmError(400, t('phone', $lang));

    $id = 'bk_' . rtrim(strtr(base64_encode(random_bytes(9)), '+/', '-_'), '=');
    $unit = deposit_cents($date);
    $amount = $guests * $unit;           // anticipo: va a Justme, rimborsabile
    $fee = fee_cents($amount);           // transaction fee: va a CDS, non rimborsabile
    reserve_seats([
        'country' => $country, 'source' => $source, 'marketing_consent' => $consent, 'consent_text' => $consent ? consent_label($lang) : null,
        'policy_text' => implode("\n", policy_points($lang)),
        'id' => $id, 'date' => $date, 'arrival_time' => $arrival, 'first_name' => $firstName, 'last_name' => $lastName,
        'email' => $email, 'phone' => $phone, 'guests' => $guests, 'amount_cents' => $amount, 'fee_cents' => $fee,
    ], $lang);

    // parametri di aspetto del widget da conservare al ritorno da Stripe
    $keep = ['lang' => $lang];
    $view = is_array($in['view'] ?? null) ? $in['view'] : [];
    if (($view['theme'] ?? '') === 'light') $keep['theme'] = 'light';
    foreach (['transparent', 'nologo'] as $flag) if (!empty($view[$flag])) $keep[$flag] = '1';
    $qs = http_build_query($keep);
    $base = public_url() . '/widget.php';

    $venue = (string) cfg('venue_name');
    $params = [
        'mode' => 'payment',
        'locale' => $lang,
        'customer_email' => $email,
        'submit_type' => 'book',
        'line_items' => [[
            'quantity' => $guests,
            'price_data' => [
                'currency' => 'eur',
                'unit_amount' => $unit,
                'product_data' => [
                    'name' => t('product', $lang, ['venue' => $venue]),
                    'description' => t('product_desc', $lang, ['date' => format_long_date($date, $lang), 'time' => $arrival, 'name' => "$firstName $lastName"]),
                ],
            ],
        ]],
        'expires_at' => time() + 30 * 60 + 15,
        // la riga della fee viene aggiunta sotto, se prevista
        'metadata' => ['booking_id' => $id, 'date' => $date, 'arrival_time' => $arrival, 'guests' => (string) $guests],
        'payment_intent_data' => [
            'description' => "$venue – $date $arrival – $firstName $lastName ($guests pax)",
            'metadata' => ['booking_id' => $id, 'date' => $date, 'arrival_time' => $arrival, 'guests' => (string) $guests, 'phone' => $phone],
        ],
    ];
    if ($fee > 0) {
        $params['line_items'][] = [
            'quantity' => 1,
            'price_data' => ['currency' => 'eur', 'unit_amount' => $fee, 'product_data' => ['name' => fee_label(), 'description' => t('fee_desc', $lang)]],
        ];
        $params['payment_intent_data']['application_fee_amount'] = $fee; // trattenuta da Stripe e versata sull'account CDS
        $params['payment_intent_data']['metadata']['transaction_fee_cents'] = (string) $fee;
    }
    if (cfg('checkout_mode') === 'hosted') {
        $params['success_url'] = "$base?$qs&standalone=1&session_id={CHECKOUT_SESSION_ID}";
        $params['cancel_url'] = "$base?$qs&cancelled=1";
    } else {
        $params['ui_mode'] = 'embedded_page';
        $params['redirect_on_completion'] = 'if_required';
        $params['return_url'] = "$base?$qs&session_id={CHECKOUT_SESSION_ID}";
    }

    try {
        $session = stripe_request('POST', 'checkout/sessions', $params, "checkout-$id");
    } catch (Throwable $e) {
        delete_pending($id); // libera subito i posti
        error_log('[justme] Stripe checkout: ' . $e->getMessage());
        throw new JmError(502, t('pay_error', $lang));
    }
    try {
        attach_session($id, (string) $session['id']);
    } catch (Throwable $e) {
        delete_pending($id);
        throw $e;
    }

    json_out([
        'bookingId' => $id,
        'sessionId' => $session['id'],
        'amountEur' => $amount / 100,
        'feeEur' => $fee / 100,
        'totalEur' => ($amount + $fee) / 100,
        'clientSecret' => $session['client_secret'] ?? null,
        'url' => $session['url'] ?? null,
    ], 201);
}

function refund_booking(string $id): void
{
    if (!stripe_enabled()) throw new JmError(503, 'Pagamenti non configurati');
    $b = get_booking($id);
    if (!$b) throw new JmError(404, 'Prenotazione non trovata');
    if ($b['status'] === 'refunded') throw new JmError(409, 'Prenotazione già rimborsata');
    if ($b['status'] !== 'confirmed' || !$b['stripe_payment_intent']) throw new JmError(409, 'Solo le prenotazioni pagate possono essere rimborsate');
    try {
        // si rimborsa solo l'anticipo: la transaction fee resta a CDS (refund_application_fee non impostato = false)
        $refund = stripe_request('POST', 'refunds', [
            'payment_intent' => $b['stripe_payment_intent'],
            'amount' => (int) $b['amount_cents'],
            'reason' => 'requested_by_customer',
            'metadata' => ['booking_id' => $b['id']],
        ], 'refund-' . $b['id']);
    } catch (StripeError $e) {
        if ($e->stripeCode === 'charge_already_refunded') {
            $done = mark_refunded($b['id'], null);
            sync_customer($done);
            notify_refunded($done);
            emit_event('booking.cancelled', $done, [], 'cancelled:' . $done['id']);
            json_out(['booking' => public_booking($done), 'refund' => null]);
            return;
        }
        throw new JmError(502, 'Rimborso non riuscito: ' . $e->getMessage());
    }
    $done = mark_refunded($b['id'], (string) $refund['id']);
    sync_customer($done);
    notify_refunded($done);
    emit_event('booking.cancelled', $done, [], 'cancelled:' . $done['id']);
    json_out([
        'booking' => public_booking($done),
        'refund' => ['id' => $refund['id'], 'status' => $refund['status'] ?? null, 'amountEur' => ($refund['amount'] ?? 0) / 100],
    ]);
}
