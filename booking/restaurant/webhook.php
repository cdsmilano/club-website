<?php
/**
 * Webhook Stripe → https://justmemilano.com/booking/restaurant/webhook.php
 * (locale senza ristorante: stesso file all'indirizzo /booking/payments/webhook, vedi payments/index.php)
 * Eventi: checkout.session.completed, checkout.session.expired,
 *         checkout.session.async_payment_succeeded, checkout.session.async_payment_failed, charge.refunded
 */
declare(strict_types=1);
defined('JM_APP') || define('JM_APP', true);
require_once __DIR__ . '/lib/bootstrap.php';

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new JmError(405, 'Solo POST');
    // due endpoint possibili: quello dell'account Justme (stripe_webhook_secret) e quello Connect della piattaforma CDS
    $secrets = array_values(array_filter(['stripe_webhook_secret', 'connect_webhook_secret'], 'cfg_set'));
    if (!$secrets) throw new JmError(503, 'Webhook non configurato');

    $payload = file_get_contents('php://input') ?: '';
    $event = null;
    foreach ($secrets as $i => $key) {
        try {
            $event = stripe_verify_webhook($payload, (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''), (string) cfg($key));
            break;
        } catch (JmError $e) {
            if ($i === count($secrets) - 1) throw $e;
        }
    }
    // eventi Connect di altri account collegati alla piattaforma: non ci riguardano
    if (!empty($event['account']) && $event['account'] !== (string) cfg('connect_account')) {
        json_out(['received' => true, 'ignored' => 'other account']);
        exit;
    }
    $obj = $event['data']['object'] ?? [];

    switch ($event['type'] ?? '') {
        case 'checkout.session.completed':
        case 'checkout.session.async_payment_succeeded':
        case 'checkout.session.expired':
            if (is_payment_session($obj)) sync_payment_from_session($obj); // link di pagamento (/booking/payments/)
            else sync_from_session($obj);
            break;
        case 'checkout.session.async_payment_failed':
            if (is_payment_session($obj)) break;
            if ($id = session_booking_id($obj)) mark_expired($id);
            break;
        case 'charge.refunded':
            // rimborso dell'anticipo (anche dalla dashboard Stripe) → libera i posti.
            // La transaction fee non si rimborsa, quindi basta che il rimborsato copra l'anticipo.
            $pi = $obj['payment_intent'] ?? null;
            if (is_array($pi)) $pi = $pi['id'] ?? null;
            $b = $pi ? find_by_payment_intent((string) $pi) : null;
            $pay = $pi ? find_payment_by_pi((string) $pi) : null;   // rimborso di un link di pagamento
            if ($pay && (!empty($obj['refunded']) || (int) ($obj['amount_refunded'] ?? 0) >= (int) $pay['amount_cents'])) {
                notify_payment_refunded(payment_mark_refunded($pay['id'], $obj['refunds']['data'][0]['id'] ?? null));
            }
            if ($b && (!empty($obj['refunded']) || (int) ($obj['amount_refunded'] ?? 0) >= (int) $b['amount_cents'])) {
                $done = mark_refunded($b['id'], $obj['refunds']['data'][0]['id'] ?? null);
                sync_customer($done);
                notify_refunded($done);
                emit_event('booking.cancelled', $done, [], 'cancelled:' . $done['id']);
            }
            break;
    }
    json_out(['received' => true]);
} catch (JmError $e) {
    json_out(['error' => $e->getMessage()], $e->status);
} catch (Throwable $e) {
    error_log('[justme] webhook: ' . $e->getMessage());
    json_out(['error' => 'Errore interno'], 500);
}
