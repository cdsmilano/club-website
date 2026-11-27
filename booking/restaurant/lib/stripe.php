<?php
declare(strict_types=1);

if (!defined('JM_APP')) { http_response_code(404); exit; }

const STRIPE_API_VERSION = '2026-10-28.endive';

final class StripeError extends Exception
{
    public ?string $stripeCode;
    public function __construct(string $message, int $httpStatus, ?string $stripeCode)
    {
        parent::__construct($message, $httpStatus);
        $this->stripeCode = $stripeCode;
    }
}

function cfg_set(string $key): bool { $v = (string) cfg($key); return $v !== '' && !str_contains($v, '...'); }

/**
 * Modalità Connect: i pagamenti si creano con le chiavi della piattaforma CDS "per conto" dell'account Stripe di Justme
 * (header Stripe-Account). L'incasso va a Justme, la transaction fee (application fee) va a CDS.
 * Si attiva solo quando chiavi della piattaforma e account Justme sono entrambi configurati.
 */
function connect_enabled(): bool
{
    return cfg_set('connect_secret_key') && cfg_set('connect_publishable_key') && preg_match('/^acct_[A-Za-z0-9]+$/', (string) cfg('connect_account')) === 1;
}
function stripe_secret(): string { return (string) cfg(connect_enabled() ? 'connect_secret_key' : 'stripe_secret_key'); }
function stripe_publishable(): string { return (string) cfg(connect_enabled() ? 'connect_publishable_key' : 'stripe_publishable_key'); }
function stripe_enabled(): bool { return connect_enabled() || cfg_set('stripe_secret_key'); }

/** Transaction fee in centesimi per un anticipo; 0 se Connect non è attivo (così la fee non finisce mai sul conto Justme) */
function fee_cents(int $depositCents): int
{
    if (!connect_enabled()) return 0;
    return max(0, (int) round(((float) cfg('transaction_fee_eur')) * 100 + $depositCents * ((float) cfg('transaction_fee_percent')) / 100));
}
function fee_label(): string { return (string) cfg('transaction_fee_label') ?: 'Transaction fee'; }

/** Chiamata all'API Stripe con cURL (nessuna libreria necessaria) */
function stripe_request(string $method, string $path, array $params = [], ?string $idempotencyKey = null): array
{
    if (!function_exists('curl_init')) throw new JmError(500, 'Estensione PHP curl mancante');
    $base = getenv('JM_STRIPE_API_BASE') ?: 'https://api.stripe.com/v1/'; // override solo per test locali
    $url = rtrim($base, '/') . '/' . ltrim($path, '/');
    $body = $params ? http_build_query($params, '', '&') : '';
    if ($method === 'GET' && $body !== '') { $url .= '?' . $body; $body = ''; }

    $headers = [
        'Authorization: Bearer ' . stripe_secret(),
        'Stripe-Version: ' . STRIPE_API_VERSION,
        'Content-Type: application/x-www-form-urlencoded',
    ];
    if ($idempotencyKey) $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
    if (connect_enabled()) $headers[] = 'Stripe-Account: ' . cfg('connect_account');

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 40,
    ]);
    if ($method !== 'GET') curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $resp = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($resp === false) throw new StripeError('Connessione a Stripe non riuscita: ' . $err, 0, null);
    $data = json_decode((string) $resp, true);
    if (!is_array($data)) throw new StripeError('Risposta Stripe non valida', $status, null);
    if ($status >= 400) {
        $e = $data['error'] ?? [];
        throw new StripeError((string) ($e['message'] ?? 'Errore Stripe'), $status, $e['code'] ?? null);
    }
    return $data;
}

/** Verifica la firma del webhook (header Stripe-Signature) e restituisce l'evento */
function stripe_verify_webhook(string $payload, string $sigHeader, string $secret, int $tolerance = 300): array
{
    $ts = null;
    $sigs = [];
    foreach (explode(',', $sigHeader) as $part) {
        [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($k === 't') $ts = (int) $v;
        if ($k === 'v1') $sigs[] = $v;
    }
    if (!$ts || !$sigs) throw new JmError(400, 'Firma mancante');
    if (abs(time() - $ts) > $tolerance) throw new JmError(400, 'Firma scaduta');
    $expected = hash_hmac('sha256', $ts . '.' . $payload, $secret);
    foreach ($sigs as $s) {
        if (hash_equals($expected, $s)) {
            $event = json_decode($payload, true);
            if (!is_array($event)) throw new JmError(400, 'Payload non valido');
            return $event;
        }
    }
    throw new JmError(400, 'Firma non valida');
}

function session_booking_id(array $session): ?string
{
    $id = $session['metadata']['booking_id'] ?? null;
    if ($id) return (string) $id;
    $b = isset($session['id']) ? get_booking_by_session((string) $session['id']) : null;
    return $b['id'] ?? null;
}

/** Allinea la prenotazione allo stato della Checkout Session (usato da webhook e pagina di ritorno) */
function sync_from_session(array $session): ?array
{
    $id = session_booking_id($session);
    if (!$id) return null;
    if (($session['status'] ?? '') === 'complete' && ($session['payment_status'] ?? '') === 'paid') {
        $pi = $session['payment_intent'] ?? null;
        if (is_array($pi)) $pi = $pi['id'] ?? null;
        $b = mark_confirmed($id, $pi ? (string) $pi : null);
        sync_customer($b);      // profilo cliente e consenso marketing
        notify_confirmed($b);   // email al cliente e al ristorante (una sola volta)
        if ($b && $b['status'] === 'confirmed') emit_event('booking.created', $b, [], 'created:' . $b['id']); // impulso al relay (una sola volta)
        return $b;
    }
    if (($session['status'] ?? '') === 'expired') mark_expired($id);
    return get_booking($id);
}

// ---------- collegamento dell'account Stripe di Justme alla piattaforma CDS (OAuth, una volta sola) ----------
function connect_redirect_uri(): string { return restaurant_enabled() ? public_url() . '/connect.php' : payments_url() . '/connect'; }

function connect_state(?int $ts = null): string
{
    $ts ??= time();
    return $ts . '.' . substr(hash_hmac('sha256', 'connect|' . $ts, (string) cfg('admin_token')), 0, 32);
}

function connect_state_valid(string $state): bool
{
    [$ts] = explode('.', $state, 2) + [''];
    return ctype_digit($ts) && time() - (int) $ts < 1800 && hash_equals(connect_state((int) $ts), $state);
}

function connect_oauth_url(): string
{
    if (!cfg_set('connect_client_id') || !cfg_set('connect_secret_key')) throw new JmError(503, 'Imposta connect_client_id e connect_secret_key in config.php');
    return 'https://connect.stripe.com/oauth/authorize?' . http_build_query([
        'response_type' => 'code', 'client_id' => cfg('connect_client_id'), 'scope' => 'read_write',
        'redirect_uri' => connect_redirect_uri(), 'state' => connect_state(),
    ]);
}

/** Scambia il codice OAuth e restituisce l'id dell'account collegato (acct_...) */
function connect_exchange_code(string $code): string
{
    $ch = curl_init('https://connect.stripe.com/oauth/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . cfg('connect_secret_key')],
        CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'authorization_code', 'code' => $code]),
    ]);
    $data = json_decode((string) curl_exec($ch), true);
    curl_close($ch);
    if (!is_array($data) || empty($data['stripe_user_id'])) throw new JmError(502, (string) ($data['error_description'] ?? 'Collegamento non riuscito'));
    return (string) $data['stripe_user_id'];
}
