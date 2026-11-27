<?php
/**
 * Link di pagamento: https://justmemilano.com/booking/payments/<importo>
 *                    https://justmemilano.com/booking/payments/<nickname>/<importo>
 * L'importo è in euro interi (config: payments_min_eur, predefinito 15; payments_max_eur, predefinito 0 = senza limite); il nickname identifica chi ha emesso il link.
 * Il cliente compila nome, cognome, email, telefono e data dell'evento, paga con Stripe e riceve un'email di riepilogo.
 * Usa lo stesso account Stripe (e la stessa modalità Connect) delle prenotazioni del ristorante.
 */
declare(strict_types=1);

if (!defined('JM_APP')) { http_response_code(404); exit; }

function payments_db(): PDO
{
    static $ready = false;
    $pdo = db();
    if ($ready) return $pdo;
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payments (
          id TEXT PRIMARY KEY, issuer TEXT, amount_cents INTEGER NOT NULL, fee_cents INTEGER NOT NULL DEFAULT 0,
          first_name TEXT NOT NULL, last_name TEXT NOT NULL, email TEXT NOT NULL, phone TEXT NOT NULL, country TEXT,
          event_date TEXT NOT NULL, lang TEXT, status TEXT NOT NULL,
          stripe_session_id TEXT, stripe_payment_intent TEXT, refund_id TEXT,
          created_at TEXT NOT NULL, paid_at TEXT, refunded_at TEXT,
          mail_confirm_at TEXT, mail_notify_at TEXT, mail_refund_at TEXT
        );
        CREATE UNIQUE INDEX IF NOT EXISTS payments_session ON payments(stripe_session_id);
        CREATE INDEX IF NOT EXISTS payments_pi ON payments(stripe_payment_intent);
        CREATE INDEX IF NOT EXISTS payments_status ON payments(status, paid_at);
    ");
    // commissione a carico del locale (payments_fee_absorbed): trattenuta dall'incasso, il cliente non la paga
    $cols = array_column($pdo->query('PRAGMA table_info(payments)')->fetchAll(), 'name');
    if (!in_array('absorbed_fee_cents', $cols, true)) $pdo->exec('ALTER TABLE payments ADD COLUMN absorbed_fee_cents INTEGER NOT NULL DEFAULT 0');
    $ready = true;
    return $pdo;
}

function pq(string $sql, array $args = []): PDOStatement
{
    $st = payments_db()->prepare($sql);
    $st->execute($args);
    return $st;
}

/** Limite tecnico di Stripe per un singolo pagamento in euro (999.999,99 €) */
const PAYMENTS_STRIPE_MAX_EUR = 999999;
function payments_min_eur(): int { return max(1, (int) (cfg('payments_min_eur') ?: 15)); }
/** payments_max_eur = 0 → nessun limite nostro: vale solo quello di Stripe */
function payments_max_eur(): int
{
    $max = (int) cfg('payments_max_eur');
    return $max > 0 ? min(PAYMENTS_STRIPE_MAX_EUR, max(payments_min_eur(), $max)) : PAYMENTS_STRIPE_MAX_EUR;
}
/** Indirizzo pubblico della cartella dei link di pagamento (accanto a /booking/restaurant) */
function payments_url(): string { return dirname(public_url()) . '/payments'; }
/** Indirizzo pubblico mostrato a clienti e operatori: nei locali senza ristorante tutto sta sotto /booking/payments */
function front_url(): string { return restaurant_enabled() ? public_url() : payments_url(); }

/**
 * Commissione per CDS su un link di pagamento: quota fissa (payments_fee_eur) più percentuale sull'importo
 * (payments_fee_percent). Solo con Connect attivo; non rimborsabile. Mai oltre metà dell'importo.
 */
function payment_fee_cents(int $amountCents = 0): int
{
    if (!connect_enabled()) return 0;
    $fee = (int) round(((float) cfg('payments_fee_eur')) * 100) + (int) round($amountCents * ((float) cfg('payments_fee_percent')) / 100);
    if ($amountCents > 0) $fee = min($fee, intdiv($amountCents, 2));
    return max(0, $fee);
}

/** La commissione è a carico del locale (trattenuta dall'incasso) invece che aggiunta al conto del cliente? */
function payment_fee_absorbed(): bool { return (bool) cfg('payments_fee_absorbed'); }

/** Quota che il cliente paga in più rispetto all'importo: 0 quando la commissione è a carico del locale */
function payment_customer_fee_cents(int $amountCents): int { return payment_fee_absorbed() ? 0 : payment_fee_cents($amountCents); }

function get_payment(string $id): ?array { return pq('SELECT * FROM payments WHERE id = ?', [$id])->fetch() ?: null; }
function get_payment_by_session(string $sid): ?array { return pq('SELECT * FROM payments WHERE stripe_session_id = ?', [$sid])->fetch() ?: null; }
function find_payment_by_pi(string $pi): ?array { return pq('SELECT * FROM payments WHERE stripe_payment_intent = ?', [$pi])->fetch() ?: null; }

function public_payment(?array $p): ?array
{
    if (!$p) return null;
    return [
        'id' => $p['id'], 'status' => $p['status'], 'issuer' => $p['issuer'],
        'amountEur' => $p['amount_cents'] / 100, 'feeEur' => $p['fee_cents'] / 100,
        'firstName' => $p['first_name'], 'lastName' => $p['last_name'], 'email' => $p['email'], 'phone' => $p['phone'], 'country' => $p['country'],
        'eventDate' => $p['event_date'], 'lang' => $p['lang'],
        'createdAt' => $p['created_at'], 'paidAt' => $p['paid_at'], 'refundedAt' => $p['refunded_at'],
        'stripePaymentIntent' => $p['stripe_payment_intent'],
    ];
}

function payment_t(string $key, string $lang, array $vars = []): string
{
    static $s = [
        'it' => [
            'amount' => 'Importo non valido: minimo {min} €', 'issuer' => 'Link non valido', 'event_date' => 'Indica la data dell\'evento',
            'product' => 'Pagamento evento – {venue}', 'product_desc' => 'Evento del {date} – {name}',
        ],
        'en' => [
            'amount' => 'Invalid amount: minimum €{min}', 'issuer' => 'Invalid link', 'event_date' => 'Please enter the event date',
            'product' => 'Event payment – {venue}', 'product_desc' => 'Event on {date} – {name}',
        ],
    ];
    $txt = $s[$lang][$key] ?? $s['it'][$key] ?? $key;
    foreach ($vars as $k => $v) $txt = str_replace('{' . $k . '}', (string) $v, $txt);
    return $txt;
}

/** API pubblica: crea il pagamento in attesa e la sessione di Stripe Checkout */
function create_payment(): void
{
    $in = body_json();
    $lang = lang_of($in['lang'] ?? 'it');
    if (!stripe_enabled()) throw new JmError(503, t('not_configured', $lang));
    rate_limit($lang);

    $eur = $in['amount'] ?? null;
    if (!is_int($eur) || $eur < payments_min_eur() || $eur > payments_max_eur()) {
        throw new JmError(400, payment_t('amount', $lang, ['min' => payments_min_eur(), 'max' => number_format(payments_max_eur(), 0, ',', '.')]));
    }
    $issuer = (string) ($in['issuer'] ?? '');
    if ($issuer !== '' && !preg_match('/^[A-Za-z0-9_-]{1,30}$/', $issuer)) throw new JmError(400, payment_t('issuer', $lang));
    $issuer = $issuer !== '' ? strtolower($issuer) : null;

    $firstName = clean($in['firstName'] ?? '', 60);
    $lastName = clean($in['lastName'] ?? '', 60);
    $email = mb_strtolower(clean($in['email'] ?? '', 120));
    $phone = preg_replace('/[\s().-]/', '', clean($in['phone'] ?? '', 30)) ?? '';
    $country = strtolower((string) ($in['country'] ?? ''));
    $country = preg_match('/^[a-z]{2}$/', $country) ? $country : null;
    $date = $in['eventDate'] ?? null;

    if ($firstName === '' || $lastName === '') throw new JmError(400, t('name', $lang));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new JmError(400, t('email', $lang));
    if ($phone === '') throw new JmError(400, t('phone_missing', $lang));
    if (!preg_match('/^\+[1-9]\d{6,14}$/', $phone)) throw new JmError(400, t('phone', $lang));
    if (!is_valid_date($date) || $date < rome_today() || $date > add_days(rome_today(), 800)) throw new JmError(400, payment_t('event_date', $lang));

    $id = 'pay_' . rtrim(strtr(base64_encode(random_bytes(9)), '+/', '-_'), '=');
    $amount = $eur * 100;
    // fee = quota aggiunta al conto del cliente; absorbed = quota trattenuta dall'incasso del locale. Una delle due è sempre 0.
    $commission = payment_fee_cents($amount);
    $fee = payment_fee_absorbed() ? 0 : $commission;
    $absorbed = $commission - $fee;
    pq('INSERT INTO payments (id, issuer, amount_cents, fee_cents, absorbed_fee_cents, first_name, last_name, email, phone, country, event_date, lang, status, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [$id, $issuer, $amount, $fee, $absorbed, $firstName, $lastName, $email, $phone, $country, $date, $lang, 'pending', now_iso()]);

    $venue = (string) cfg('venue_name');
    $meta = ['payment_id' => $id, 'event_date' => $date, 'issuer' => (string) $issuer];
    $params = [
        'mode' => 'payment',
        'locale' => $lang,
        'customer_email' => $email,
        'submit_type' => 'pay',
        'line_items' => [[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'eur',
                'unit_amount' => $amount,
                'product_data' => [
                    'name' => payment_t('product', $lang, ['venue' => $venue]),
                    'description' => payment_t('product_desc', $lang, ['date' => format_long_date($date, $lang), 'name' => "$firstName $lastName"]),
                ],
            ],
        ]],
        'expires_at' => time() + 30 * 60 + 15,
        'metadata' => $meta,
        'payment_intent_data' => [
            'description' => "$venue – pagamento evento $date – $firstName $lastName" . ($issuer ? " [$issuer]" : ''),
            'metadata' => $meta + ['phone' => $phone],
        ],
        'ui_mode' => 'embedded_page',
        'redirect_on_completion' => 'if_required',
        'return_url' => payments_url() . '/?lang=' . $lang . '&session_id={CHECKOUT_SESSION_ID}',
    ];
    if ($fee > 0) {
        $params['line_items'][] = [
            'quantity' => 1,
            'price_data' => ['currency' => 'eur', 'unit_amount' => $fee, 'product_data' => ['name' => fee_label(), 'description' => t('fee_desc', $lang)]],
        ];
        $params['payment_intent_data']['application_fee_amount'] = $fee;
        $params['payment_intent_data']['metadata']['transaction_fee_cents'] = (string) $fee;
    } elseif ($absorbed > 0) {
        // a carico del locale: il cliente paga solo l'importo, Stripe gira la commissione a CDS trattenendola dall'incasso
        $params['payment_intent_data']['application_fee_amount'] = $absorbed;
        $params['payment_intent_data']['metadata']['transaction_fee_cents'] = (string) $absorbed;
        $params['payment_intent_data']['metadata']['transaction_fee_absorbed'] = '1';
    }

    try {
        $session = stripe_request('POST', 'checkout/sessions', $params, "paylink-$id");
        pq('UPDATE payments SET stripe_session_id = ? WHERE id = ?', [(string) $session['id'], $id]);
    } catch (Throwable $e) {
        pq("DELETE FROM payments WHERE id = ? AND status = 'pending'", [$id]);
        error_log('[justme] Stripe paylink: ' . $e->getMessage());
        throw new JmError(502, t('pay_error', $lang));
    }

    json_out([
        'paymentId' => $id, 'sessionId' => $session['id'], 'clientSecret' => $session['client_secret'] ?? null,
        'amountEur' => $amount / 100, 'feeEur' => $fee / 100, 'totalEur' => ($amount + $fee) / 100,
    ], 201);
}

/** true se la Checkout Session appartiene a un link di pagamento (e non a una prenotazione del ristorante) */
function is_payment_session(array $session): bool
{
    if (!empty($session['metadata']['payment_id'])) return true;
    return isset($session['id']) && get_payment_by_session((string) $session['id']) !== null;
}

/** Allinea il pagamento allo stato della Checkout Session (webhook e pagina di ritorno) */
function sync_payment_from_session(array $session): ?array
{
    $id = (string) ($session['metadata']['payment_id'] ?? '');
    $p = $id !== '' ? get_payment($id) : (isset($session['id']) ? get_payment_by_session((string) $session['id']) : null);
    if (!$p) return null;
    if (($session['status'] ?? '') === 'complete' && ($session['payment_status'] ?? '') === 'paid') {
        $pi = $session['payment_intent'] ?? null;
        if (is_array($pi)) $pi = $pi['id'] ?? null;
        pq("UPDATE payments SET status = 'paid', paid_at = ?, stripe_payment_intent = COALESCE(?, stripe_payment_intent) WHERE id = ? AND status = 'pending'", [now_iso(), $pi ? (string) $pi : null, $p['id']]);
        $p = get_payment($p['id']);
        notify_payment_paid($p);
        return $p;
    }
    if (($session['status'] ?? '') === 'expired') pq("UPDATE payments SET status = 'expired' WHERE id = ? AND status = 'pending'", [$p['id']]);
    return get_payment($p['id']);
}

function payment_mark_refunded(string $id, ?string $refundId): ?array
{
    pq("UPDATE payments SET status = 'refunded', refunded_at = ?, refund_id = COALESCE(?, refund_id) WHERE id = ? AND status = 'paid'", [now_iso(), $refundId, $id]);
    return get_payment($id);
}

/** API admin: rimborsa l'importo pagato (la commissione, aggiunta al conto o a carico del locale, non viene restituita) */
function refund_payment(string $id): void
{
    if (!stripe_enabled()) throw new JmError(503, 'Pagamenti non configurati');
    $p = get_payment($id);
    if (!$p) throw new JmError(404, 'Pagamento non trovato');
    if ($p['status'] === 'refunded') throw new JmError(409, 'Pagamento già rimborsato');
    if ($p['status'] !== 'paid' || !$p['stripe_payment_intent']) throw new JmError(409, 'Solo i pagamenti incassati possono essere rimborsati');
    $refund = null;
    try {
        $refund = stripe_request('POST', 'refunds', [
            'payment_intent' => $p['stripe_payment_intent'],
            'amount' => (int) $p['amount_cents'],
            'reason' => 'requested_by_customer',
            'metadata' => ['payment_id' => $p['id']],
        ], 'refund-' . $p['id']);
    } catch (StripeError $e) {
        if ($e->stripeCode !== 'charge_already_refunded') throw new JmError(502, 'Rimborso non riuscito: ' . $e->getMessage());
    }
    $done = payment_mark_refunded($p['id'], $refund ? (string) $refund['id'] : null);
    notify_payment_refunded($done);
    json_out(['payment' => public_payment($done), 'refund' => $refund ? ['id' => $refund['id'], 'status' => $refund['status'] ?? null, 'amountEur' => ($refund['amount'] ?? 0) / 100] : null]);
}

function list_payments(array $f): array
{
    $where = [];
    $args = [];
    $status = (string) ($f['status'] ?? 'paid');
    if ($status === 'all') $where[] = "status IN ('paid','refunded')";
    elseif (in_array($status, ['paid', 'refunded', 'pending', 'expired'], true)) { $where[] = 'status = ?'; $args[] = $status; }
    else $where[] = "status = 'paid'";
    foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
        if (!empty($f[$k]) && is_valid_date($f[$k])) { $where[] = "event_date $op ?"; $args[] = $f[$k]; }
    }
    if (!empty($f['issuer'])) { $where[] = 'issuer = ?'; $args[] = strtolower((string) $f['issuer']); }
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR phone LIKE ? OR issuer LIKE ?)';
        array_push($args, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
    }
    $limit = max(1, min(1000, (int) ($f['limit'] ?? 500)));
    return pq('SELECT * FROM payments WHERE ' . implode(' AND ', $where) . " ORDER BY COALESCE(paid_at, created_at) DESC LIMIT $limit", $args)->fetchAll();
}

// ---------------------------------------------------------------- email
function claim_payment_mail(string $id, string $column): bool
{
    return pq("UPDATE payments SET $column = ? WHERE id = ? AND $column IS NULL", [now_iso(), $id])->rowCount() === 1;
}

function payment_mail_t(string $lang): array
{
    return $lang === 'en' ? [
        'subject' => 'Payment received – {venue}', 'title' => 'Thank you, {name}!', 'intro' => 'We have received your payment. Here is your summary.',
        'amount' => 'Amount paid', 'fee' => 'Transaction fee', 'total' => 'Total charged', 'event' => 'Event date', 'name' => 'Name', 'phone' => 'Phone', 'ref' => 'Reference',
        'help' => 'For any information reply to this email or call us at {phone}.',
        'r_subject' => 'Payment refunded – {venue}', 'r_title' => 'Refund issued', 'r_intro' => 'We have refunded your payment of {amount}. Depending on your bank, it may take 5–10 working days to appear on your statement.',
    ] : [
        'subject' => 'Pagamento ricevuto – {venue}', 'title' => 'Grazie, {name}!', 'intro' => 'Abbiamo ricevuto il tuo pagamento. Ecco il riepilogo.',
        'amount' => 'Importo pagato', 'fee' => 'Transaction fee', 'total' => 'Totale addebitato', 'event' => 'Data evento', 'name' => 'Nome', 'phone' => 'Telefono', 'ref' => 'Riferimento',
        'help' => 'Per qualsiasi informazione rispondi a questa email o chiamaci al {phone}.',
        'r_subject' => 'Pagamento rimborsato – {venue}', 'r_title' => 'Rimborso effettuato', 'r_intro' => 'Abbiamo rimborsato il tuo pagamento di {amount}. A seconda della banca, possono servire 5–10 giorni lavorativi perché compaia sull\'estratto conto.',
    ];
}

function payment_rows(array $p, string $lang, array $T): array
{
    $rows = [[$T['amount'], h(eur_fmt($p['amount_cents'] / 100, $lang))]];
    if ((int) $p['fee_cents'] > 0) {
        $rows[] = [$T['fee'], h(eur_fmt($p['fee_cents'] / 100, $lang))];
        $rows[] = [$T['total'], h(eur_fmt(($p['amount_cents'] + $p['fee_cents']) / 100, $lang))];
    }
    $rows[] = [$T['event'], h(format_long_date($p['event_date'], $lang))];
    $rows[] = [$T['name'], h($p['first_name'] . ' ' . $p['last_name'])];
    $rows[] = [$T['phone'], h(fmt_phone($p['phone']))];
    $rows[] = [$T['ref'], h($p['id'])];
    return $rows;
}

function mail_payment_customer(array $p, bool $refund = false): array
{
    $lang = lang_of($p['lang']);
    $T = payment_mail_t($lang);
    $vars = ['venue' => (string) cfg('venue_name'), 'name' => $p['first_name'], 'phone' => (string) cfg('venue_phone'), 'amount' => eur_fmt($p['amount_cents'] / 100, $lang)];
    $title = fill($T[$refund ? 'r_title' : 'title'], $vars);
    $intro = fill($T[$refund ? 'r_intro' : 'intro'], $vars);
    $rows = payment_rows($p, $lang, $T);
    $html = mail_layout(
        '<h1 style="margin:0 0 10px;font-size:22px;font-weight:600;color:#ffffff;">' . h($title) . '</h1>'
        . '<p style="margin:0;color:#d6d2cc;">' . h($intro) . '</p>' . mail_rows($rows)
        . '<p style="margin:0;color:#9a958d;font-size:13px;">' . h(fill($T['help'], $vars)) . '</p>', $lang);
    $text = "$title\n\n$intro\n\n";
    foreach ($rows as [$l, $v]) $text .= $l . ': ' . html_entity_decode(strip_tags($v), ENT_QUOTES, 'UTF-8') . "\n";
    $text .= "\n" . fill($T['help'], $vars) . "\n";
    return [fill($T[$refund ? 'r_subject' : 'subject'], $vars), $html, $text];
}

function mail_payment_staff(array $p, bool $refund = false): array
{
    $T = payment_mail_t('it');
    $rows = payment_rows($p, 'it', $T);
    $rows[] = ['Email', h($p['email'])];
    $rows[] = ['Link emesso da', h($p['issuer'] ?: '—')];
    $title = ($refund ? 'Pagamento rimborsato: ' : 'Nuovo pagamento: ') . eur_fmt($p['amount_cents'] / 100, 'it') . ' – ' . $p['first_name'] . ' ' . $p['last_name'];
    $html = mail_layout('<h1 style="margin:0 0 10px;font-size:20px;font-weight:600;color:#ffffff;">' . h($title) . '</h1>' . mail_rows($rows), 'it');
    $text = "$title\n\n";
    foreach ($rows as [$l, $v]) $text .= $l . ': ' . html_entity_decode(strip_tags($v), ENT_QUOTES, 'UTF-8') . "\n";
    return [$title, $html, $text];
}

/** Pagamento incassato: riepilogo al cliente e avviso al locale (una sola volta ciascuno) */
function notify_payment_paid(?array $p): void
{
    if (!$p || $p['status'] !== 'paid' || !mail_enabled()) return;
    try {
        if (claim_payment_mail($p['id'], 'mail_confirm_at')) {
            [$subject, $html, $text] = mail_payment_customer($p);
            if (!send_mail($p['email'], $subject, $html, $text)) pq('UPDATE payments SET mail_confirm_at = NULL WHERE id = ?', [$p['id']]);
        }
        $notify = parse_addresses(cfg('payments_notify') ?: cfg('mail_notify'));
        if ($notify && claim_payment_mail($p['id'], 'mail_notify_at')) {
            [$subject, $html, $text] = mail_payment_staff($p);
            if (!send_mail($notify, $subject, $html, $text, $p['email'])) pq('UPDATE payments SET mail_notify_at = NULL WHERE id = ?', [$p['id']]);
        }
    } catch (Throwable $e) {
        error_log('[justme] email pagamento ' . $p['id'] . ': ' . $e->getMessage());
    }
}

function notify_payment_refunded(?array $p): void
{
    if (!$p || $p['status'] !== 'refunded' || !mail_enabled()) return;
    try {
        if (claim_payment_mail($p['id'], 'mail_refund_at')) {
            [$subject, $html, $text] = mail_payment_customer($p, true);
            if (!send_mail($p['email'], $subject, $html, $text)) pq('UPDATE payments SET mail_refund_at = NULL WHERE id = ?', [$p['id']]);
            // avviso al locale: stessi destinatari degli avvisi di pagamento
            $notify = parse_addresses(cfg('payments_notify') ?: cfg('mail_notify'));
            if ($notify) {
                [$subject, $html, $text] = mail_payment_staff($p, true);
                if (!send_mail($notify, $subject, $html, $text, $p['email'])) error_log('[justme] avviso rimborso pagamento ' . $p['id'] . ' non inviato');
            }
        }
    } catch (Throwable $e) {
        error_log('[justme] email rimborso pagamento ' . $p['id'] . ': ' . $e->getMessage());
    }
}
