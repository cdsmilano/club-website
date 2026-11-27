<?php
/**
 * Server MCP remoto (Streamable HTTP, senza stato) per Codex e altri assistenti.
 *
 *   URL:   https://justmemilano.com/booking/restaurant/mcp.php
 *   Auth:  Authorization: Bearer <admin_token>   (oppure X-Admin-Token)
 *
 * Nessuna installazione: in Codex basta
 *   [mcp_servers.justme]
 *   url = "https://justmemilano.com/booking/restaurant/mcp.php"
 *   bearer_token_env_var = "JUSTME_ADMIN_TOKEN"
 *
 * Gli strumenti usano le stesse azioni admin di api.php (stessa logica e stessi controlli del pannello).
 */
declare(strict_types=1);
define('JM_APP', true);
require_once __DIR__ . '/lib/bootstrap.php';

const MCP_VERSION = '2.0.0';
const MCP_PROTOCOLS = ['2025-06-18', '2025-03-26', '2024-11-05'];

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

function mcp_send(array $msg, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function mcp_error($id, int $code, string $message, int $status = 200): never
{
    mcp_send(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]], $status);
}

if (!restaurant_enabled()) mcp_error(null, -32601, 'MCP non disponibile: in questo locale è attivo solo il modulo dei link di pagamento', 404);

// ---------------------------------------------------------------- autenticazione
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') { http_response_code(204); exit; }

$token = (string) cfg('admin_token');
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
$given = trim((string) preg_replace('/^Bearer\s+/i', '', $auth));
if ($given === '') $given = (string) ($_SERVER['HTTP_X_ADMIN_TOKEN'] ?? '');
if (strlen($token) < 16 || !hash_equals($token, $given)) {
    usleep(300000);
    header('WWW-Authenticate: Bearer realm="justme"');
    mcp_error(null, -32001, 'Non autorizzato: serve Authorization: Bearer <admin_token>', 401);
}

if ($method === 'GET') {
    // nessuno stream SSE: il server risponde solo alle richieste POST
    header('Allow: POST');
    http_response_code(405);
    exit;
}
if ($method === 'DELETE') { http_response_code(204); exit; } // nessuna sessione da chiudere
if ($method !== 'POST') { header('Allow: POST'); http_response_code(405); exit; }

$msg = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($msg)) mcp_error(null, -32700, 'JSON non valido', 400);
if (array_is_list($msg)) mcp_error(null, -32600, 'Le richieste in blocco (batch) non sono supportate: invia un messaggio alla volta', 400);

$id = $msg['id'] ?? null;
$rpc = (string) ($msg['method'] ?? '');

// notifiche e risposte del client: nessuna risposta dovuta
if (!array_key_exists('id', $msg) || $rpc === '') { http_response_code(202); exit; }

// ---------------------------------------------------------------- strumenti
function mcp_tools(): array
{
    $date = ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$', 'description' => 'Data YYYY-MM-DD (fuso Europe/Rome)'];
    $d = static fn (string $desc) => ['description' => $desc] + $date;
    $id = ['type' => 'string', 'description' => 'ID prenotazione, es. bk_abc123'];
    $obj = static fn (array $props, array $required = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $required, 'additionalProperties' => false];
    $ro = ['readOnlyHint' => true, 'openWorldHint' => false];

    return [
        ['name' => 'get_summary', 'title' => 'Riepilogo per report',
         'description' => "Totali di un periodo (fuso Europe/Rome). service = serate con data della cena nel periodo: prenotazioni confermate, coperti, anticipi (depositsEur, vanno a Justme), fee (feesEur, vanno a CDS), rimborsate, presentati (arrived) e non presentati (noShow) e dettaglio per serata (capacità, pax confermati, posti liberi, orari sold out). received = movimenti avvenuti nel periodo: nuove prenotazioni pagate e rimborsi fatti, per qualsiasi serata. Strumento principale per i report.",
         'inputSchema' => $obj(['from' => $d('Default: oggi'), 'to' => $d('Default: uguale a from')]), 'annotations' => $ro],
        ['name' => 'get_day', 'title' => 'Stato di una serata',
         'description' => 'Una serata: aperta/chiusa, capacità, pax confermati e in pagamento, posti liberi, orari di arrivo possibili (arrivalSlots), orari sold out (closedSlots), pax prenotati per orario (slotGuests), anticipo a persona (depositEur).',
         'inputSchema' => $obj(['date' => $date], ['date']), 'annotations' => $ro],
        ['name' => 'get_calendar', 'title' => 'Calendario disponibilità',
         'description' => 'Stato di ogni giorno in un intervallo: aperto/chiuso, capacità (pax), pax confermati, pax in pagamento, posti liberi, orari sold out. Massimo ~370 giorni.',
         'inputSchema' => $obj(['from' => $d('Default: oggi'), 'to' => $d('Default: from + 30 giorni')]), 'annotations' => $ro],
        ['name' => 'list_bookings', 'title' => 'Lista prenotazioni',
         'description' => "Prenotazioni ordinate per data e orario di arrivo (arrivalTime). Default: solo confermate (pagate). Ogni prenotazione ha anticipo (amountEur, a Justme), fee (feeEur, a CDS) freeCancel (true = ancora entro le 6 ore per la cancellazione gratuita) e arrived ('yes' presentato, 'no' non presentato, null da segnare). Filtra per data, intervallo, stato o testo (nome, cognome, email, telefono, id).",
         'inputSchema' => $obj([
             'date' => $date, 'from' => $date, 'to' => $date,
             'status' => ['type' => 'string', 'enum' => ['confirmed', 'refunded', 'pending', 'expired', 'all'], 'description' => 'Default: confirmed'],
             'query' => ['type' => 'string', 'maxLength' => 100, 'description' => 'Ricerca libera'],
         ]), 'annotations' => $ro],
        ['name' => 'get_booking', 'title' => 'Dettaglio prenotazione',
         'description' => 'Dettaglio di una prenotazione dato il suo id (bk_...).',
         'inputSchema' => $obj(['id' => $id], ['id']), 'annotations' => $ro],
        ['name' => 'list_customers', 'title' => 'Clienti e segmenti',
         'description' => "Clienti (un profilo per email, dalle prenotazioni pagate) con visite, coperti, ultima visita, paese, lingua e consenso marketing. Segmenti: all, regular (abituali), lapsed (da riconquistare), foreign (turisti/stranieri), groups (gruppi), weekend, midweek (infrasettimanali). Per comunicazioni promozionali usare SOLO consent_only: true. Restituisce anche il conteggio per segmento.",
         'inputSchema' => $obj([
             'segment' => ['type' => 'string', 'enum' => ['all', 'regular', 'lapsed', 'foreign', 'groups', 'weekend', 'midweek'], 'description' => 'Default: all'],
             'consent_only' => ['type' => 'boolean', 'description' => 'Solo clienti con consenso marketing. Default: false'],
             'query' => ['type' => 'string', 'maxLength' => 100, 'description' => 'Ricerca per nome, email o telefono'],
             'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 2000, 'description' => 'Default: 200'],
         ]), 'annotations' => $ro],
        ['name' => 'campaign_stats', 'title' => 'Risultati delle campagne',
         'description' => 'Prenotazioni confermate per provenienza (utm_campaign o src nel link alla pagina di prenotazione): prenotazioni, coperti, anticipi. Provenienza vuota = dirette.',
         'inputSchema' => $obj(['from' => $d('Data di conferma da (inclusa)'), 'to' => $d('Data di conferma a (inclusa)')]), 'annotations' => $ro],
        ['name' => 'set_day', 'title' => 'Configura serata',
         'description' => "Apre/chiude le prenotazioni online di una serata, imposta i pax disponibili, gli orari sold out e/o l'anticipo a persona di una giornata speciale (deposit_eur). closed_slots SOSTITUISCE l'elenco: per aggiungere o togliere un orario leggi prima get_day e passa l'elenco completo; [] li riapre tutti. Una chiamata per data. Solo su richiesta esplicita.",
         'inputSchema' => $obj([
             'date' => $date,
             'open' => ['type' => 'boolean', 'description' => 'true = prenotazioni aperte, false = chiuse'],
             'capacity' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 2000, 'description' => 'Pax totali disponibili'],
             'deposit_eur' => ['type' => 'number', 'minimum' => 0, 'maximum' => 5000, 'description' => 'Giornata speciale: anticipo a persona in euro per questa data (es. 200). 0 = torna alla tariffa normale'],
             'closed_slots' => ['type' => 'array', 'items' => ['type' => 'string', 'pattern' => '^\\d{2}:\\d{2}$'], 'description' => 'Orari sold out, es. ["21:00","21:15"], tra gli arrivalSlots di get_day'],
         ], ['date']), 'annotations' => ['readOnlyHint' => false, 'idempotentHint' => true, 'destructiveHint' => false, 'openWorldHint' => false]],
        ['name' => 'set_arrival', 'title' => 'Segna presenza',
         'description' => "Segna se il cliente di una prenotazione confermata si è presentato: 'yes' (arrivato), 'no' (non presentato / no show) oppure 'reset' (da segnare). I non presentati non contano come visite nel profilo cliente. Solo su richiesta esplicita.",
         'inputSchema' => $obj(['id' => $id, 'arrived' => ['type' => 'string', 'enum' => ['yes', 'no', 'reset']]], ['id', 'arrived']),
         'annotations' => ['readOnlyHint' => false, 'idempotentHint' => true, 'destructiveHint' => false, 'openWorldHint' => false]],
        ['name' => 'random_sold_out', 'title' => 'Sold out casuali',
         'description' => "Come il pulsante 'Sold out casuali' del pannello: segna 2-3 orari sold out a caso (preferendo 20:30-21:30) in ogni serata aperta, da oggi all'ultima data prenotabile, che non ha già orari sold out. Non tocca orari con prenotazioni. Solo su richiesta esplicita.",
         'inputSchema' => $obj([]), 'annotations' => ['readOnlyHint' => false, 'idempotentHint' => false, 'destructiveHint' => false, 'openWorldHint' => false]],
        ['name' => 'refund_booking', 'title' => 'Rimborsa prenotazione',
         'description' => "Rimborsa l'anticipo su Stripe e libera i posti; la transaction fee (feeEur) NON viene rimborsata. Se freeCancel è false la prenotazione è fuori policy: segnalalo. IRREVERSIBILE: prima mostra nome, serata, orario, ospiti, anticipo e fee e attendi una conferma esplicita.",
         'inputSchema' => $obj(['id' => $id], ['id']), 'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => true]],
    ];
}

/** Esegue un'azione admin di api.php nello stesso processo e ne restituisce [status, dati] */
function mcp_api(string $action, array $get = [], ?array $body = null): array
{
    $_GET = array_filter($get, static fn ($v) => $v !== null && $v !== '') + ['action' => 'admin_' . $action];
    $_SERVER['REQUEST_METHOD'] = $body === null ? 'GET' : 'POST';
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . cfg('admin_token');
    $GLOBALS['JM_BODY'] = $body ?? [];
    http_response_code(200);
    ob_start();
    include __DIR__ . '/api.php';
    $out = (string) ob_get_clean();
    $status = (int) http_response_code();
    header_remove('Content-Type');
    return [$status, json_decode($out, true)];
}

function mcp_call(string $name, array $a): array
{
    $s = static fn ($k) => isset($a[$k]) && is_scalar($a[$k]) ? (string) $a[$k] : null;
    switch ($name) {
        case 'get_summary':    return mcp_api('summary', ['from' => $s('from'), 'to' => $s('to')]);
        case 'get_day':        return mcp_api('day', ['date' => $s('date')]);
        case 'get_calendar':   return mcp_api('calendar', ['from' => $s('from'), 'to' => $s('to')]);
        case 'list_bookings':  return mcp_api('bookings', ['date' => $s('date'), 'from' => $s('from'), 'to' => $s('to'), 'status' => $s('status'), 'q' => $s('query')]);
        case 'get_booking':    return mcp_api('booking', ['id' => $s('id')]);
        case 'list_customers': return mcp_api('customers', ['segment' => $s('segment'), 'consent' => !empty($a['consent_only']) ? '1' : '0', 'q' => $s('query'), 'limit' => (string) ($a['limit'] ?? 200)]);
        case 'campaign_stats': return mcp_api('campaigns', ['from' => $s('from'), 'to' => $s('to')]);
        case 'set_day':
            $body = ['date' => $s('date')];
            foreach (['open' => 'open', 'capacity' => 'capacity', 'closed_slots' => 'closedSlots', 'deposit_eur' => 'depositEur'] as $k => $to) if (array_key_exists($k, $a)) $body[$to] = $a[$k];
            if (count($body) === 1) return [400, ['error' => 'Specifica almeno "open", "capacity", "closed_slots" o "deposit_eur"']];
            return mcp_api('set_day', [], $body);
        case 'random_sold_out': return mcp_api('random_sold_out', [], []);
        case 'set_arrival':
            $v = $s('arrived');
            if (!in_array($v, ['yes', 'no', 'reset'], true)) return [400, ['error' => 'arrived deve essere yes, no oppure reset']];
            return mcp_api('set_arrival', [], ['id' => $s('id'), 'arrived' => $v === 'reset' ? null : $v]);
        case 'refund_booking':  return mcp_api('refund', [], ['id' => $s('id')]);
    }
    return [404, ['error' => "Strumento sconosciuto: $name"]];
}

// ---------------------------------------------------------------- JSON-RPC
switch ($rpc) {
    case 'initialize':
        $asked = (string) ($msg['params']['protocolVersion'] ?? '');
        mcp_send(['jsonrpc' => '2.0', 'id' => $id, 'result' => [
            'protocolVersion' => in_array($asked, MCP_PROTOCOLS, true) ? $asked : MCP_PROTOCOLS[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => 'justme-book-restaurant', 'title' => 'Prenotazioni Justme Milano', 'version' => MCP_VERSION],
            'instructions' => "Sistema di prenotazione del ristorante Justme Milano (fuso Europe/Rome). Anticipo a persona 15 € dom-gio, 20 € ven-sab (va a Justme); transaction fee 1 € a prenotazione (va a CDS, mai rimborsabile). Cancellazione gratuita fino a 6 ore prima dell'arrivo; modifiche fino a 10 minuti prima, solo per aggiungere ospiti. Per i report usa get_summary. Le scritture (set_day, random_sold_out, refund_booking) solo su richiesta esplicita; refund_booking solo dopo conferma.",
        ]]);

    case 'ping':
        mcp_send(['jsonrpc' => '2.0', 'id' => $id, 'result' => (object) []]);

    case 'tools/list':
        mcp_send(['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => mcp_tools()]]);

    case 'tools/call':
        $name = (string) ($msg['params']['name'] ?? '');
        $args = $msg['params']['arguments'] ?? [];
        if (!is_array($args)) $args = [];
        if (!in_array($name, array_column(mcp_tools(), 'name'), true)) mcp_error($id, -32602, "Strumento sconosciuto: $name");
        try {
            [$status, $data] = mcp_call($name, $args);
        } catch (Throwable $e) {
            error_log('[justme] mcp ' . $name . ': ' . $e->getMessage());
            [$status, $data] = [500, ['error' => 'Errore interno']];
        }
        $isError = $status >= 400 || !is_array($data);
        $text = $isError
            ? 'Errore: ' . (is_array($data) ? (string) ($data['error'] ?? "HTTP $status") : "HTTP $status")
            : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $result = ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
        mcp_send(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);

    case 'resources/list':
        mcp_send(['jsonrpc' => '2.0', 'id' => $id, 'result' => ['resources' => []]]);
    case 'prompts/list':
        mcp_send(['jsonrpc' => '2.0', 'id' => $id, 'result' => ['prompts' => []]]);
}
mcp_error($id, -32601, "Metodo non supportato: $rpc");
