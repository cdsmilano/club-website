#!/usr/bin/env node
/**
 * Server MCP (stdio) per gestire le prenotazioni Justme da Codex / Claude / qualsiasi client MCP.
 * Gira sul PC o sul server dove gira Codex e chiama l'API del sito.
 *
 * Variabili d'ambiente:
 *   JUSTME_API_URL      https://justmemilano.com/booking/restaurant
 *   JUSTME_ADMIN_TOKEN  lo stesso admin_token di config.php
 */
import { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import { StdioServerTransport } from '@modelcontextprotocol/sdk/server/stdio.js';
import { z } from 'zod';

const API = (process.env.JUSTME_API_URL || 'https://justmemilano.com/booking/restaurant').replace(/\/$/, '');
const TOKEN = process.env.JUSTME_ADMIN_TOKEN || '';

async function call(action, query = {}, body) {
  const qs = new URLSearchParams({ action: `admin_${action}` });
  for (const [k, v] of Object.entries(query)) if (v !== undefined && v !== null && v !== '') qs.set(k, String(v));
  const r = await fetch(`${API}/api.php?${qs}`, {
    method: body ? 'POST' : 'GET',
    headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${TOKEN}`, 'X-Admin-Token': TOKEN },
    body: body ? JSON.stringify(body) : undefined,
  });
  const data = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(data.error || `HTTP ${r.status}`);
  return data;
}

const ok = (data) => ({ content: [{ type: 'text', text: JSON.stringify(data, null, 2) }] });
const fail = (e) => ({ isError: true, content: [{ type: 'text', text: `Errore: ${e.message}` }] });
const run = (fn) => async (args) => { try { return ok(await fn(args)); } catch (e) { return fail(e); } };

const date = z.string().regex(/^\d{4}-\d{2}-\d{2}$/).describe('Data in formato YYYY-MM-DD (fuso Europe/Rome)');

const server = new McpServer({ name: 'justme-book-restaurant', version: '1.2.0' });

server.registerTool('get_calendar', {
  title: 'Calendario disponibilità',
  description: 'Stato di ogni giorno in un intervallo: aperto/chiuso, capacità (pax), pax confermati, pax in pagamento, posti liberi. Massimo ~370 giorni.',
  inputSchema: { from: date.optional().describe('Default: oggi'), to: date.optional().describe('Default: from + 30 giorni') },
  annotations: { readOnlyHint: true },
}, run(({ from, to }) => call('calendar', { from, to })));

server.registerTool('get_day', {
  title: 'Stato di un giorno',
  description: 'Stato di un singolo giorno: aperto, capacità, occupazione, posti liberi, orari di arrivo possibili (arrivalSlots), orari sold out (closedSlots) e pax prenotati per orario (slotGuests).',
  inputSchema: { date },
  annotations: { readOnlyHint: true },
}, run(({ date }) => call('day', { date })));

server.registerTool('set_day', {
  title: 'Configura giorno',
  description: 'Apre/chiude le prenotazioni online di un giorno, imposta il numero di pax disponibili e/o segna singoli orari di arrivo come sold out. closed_slots SOSTITUISCE la lista degli orari sold out del giorno: per aggiungerne uno, leggi prima closedSlots con get_day e passa la lista completa; [] li riapre tutti. Per più giorni chiamalo una volta per data.',
  inputSchema: {
    date,
    open: z.boolean().optional().describe('true = prenotazioni aperte, false = chiuse'),
    capacity: z.number().int().min(0).max(2000).optional().describe('Pax totali disponibili quel giorno'),
    closed_slots: z.array(z.string().regex(/^\d{2}:\d{2}$/)).optional().describe('Orari di arrivo sold out, es. ["21:00","21:15"]. Devono essere tra gli arrivalSlots restituiti da get_day.'),
  },
  annotations: { idempotentHint: true },
}, run(({ date, open, capacity, closed_slots }) => {
  if (open === undefined && capacity === undefined && closed_slots === undefined) throw new Error('Specifica almeno "open", "capacity" o "closed_slots"');
  return call('set_day', {}, { date, open, capacity, closedSlots: closed_slots });
}));

server.registerTool('list_bookings', {
  title: 'Lista prenotazioni',
  description: 'Elenca le prenotazioni (con orario di arrivo arrivalTime, ordinate per data e orario). Di default solo quelle attive (confermate/pagate). Filtra per data, intervallo, stato o testo (nome, cognome, email, telefono, id).',
  inputSchema: {
    date: date.optional(),
    from: date.optional(),
    to: date.optional(),
    status: z.enum(['confirmed', 'refunded', 'pending', 'expired', 'all']).optional().describe('Default: confirmed'),
    query: z.string().max(100).optional().describe('Ricerca libera'),
  },
  annotations: { readOnlyHint: true },
}, run(({ date, from, to, status, query }) => call('bookings', { date, from, to, status, q: query })));

server.registerTool('get_booking', {
  title: 'Dettaglio prenotazione',
  description: 'Dettaglio di una prenotazione dato il suo id (bk_...).',
  inputSchema: { id: z.string().describe('ID prenotazione, es. bk_abc123') },
  annotations: { readOnlyHint: true },
}, run(({ id }) => call('booking', { id })));

server.registerTool('refund_booking', {
  title: 'Rimborsa prenotazione',
  description: "Rimborsa l'anticipo pagato su Stripe e libera i posti. La transaction fee (feeEur) NON viene rimborsata: resta a CDS. Se freeCancel è false la prenotazione è fuori policy (meno di 6 ore all'arrivo): segnalalo. IRREVERSIBILE: prima di chiamarlo mostra all'utente nome, data, orario, pax, anticipo e fee e chiedi conferma esplicita.",
  inputSchema: { id: z.string().describe('ID prenotazione, es. bk_abc123') },
  annotations: { destructiveHint: true, idempotentHint: true },
}, run(({ id }) => call('refund', {}, { id })));

server.registerTool('list_customers', {
  title: 'Clienti e segmenti',
  description: "Clienti (un profilo per email, costruito dalle prenotazioni pagate) con visite, coperti, ultima visita, paese, lingua e consenso marketing. Segmenti: all, regular (abituali), lapsed (da riconquistare), foreign (turisti/stranieri), groups (gruppi), weekend, midweek (infrasettimanali). Per campagne promozionali usare SOLO clienti con consenso (consent_only: true). Restituisce anche il conteggio per ogni segmento.",
  inputSchema: {
    segment: z.enum(['all', 'regular', 'lapsed', 'foreign', 'groups', 'weekend', 'midweek']).optional().describe('Default: all'),
    consent_only: z.boolean().optional().describe('Solo clienti con consenso marketing attivo. Default: false'),
    query: z.string().max(100).optional().describe('Ricerca per nome, email o telefono'),
    limit: z.number().int().min(1).max(2000).optional().describe('Default: 200'),
  },
  annotations: { readOnlyHint: true },
}, run(({ segment, consent_only, query, limit }) => call('customers', { segment, consent: consent_only ? 1 : 0, q: query, limit: limit ?? 200 })));

server.registerTool('campaign_stats', {
  title: 'Risultati delle campagne',
  description: 'Prenotazioni confermate raggruppate per provenienza (parametro utm_campaign o src nel link alla pagina di prenotazione): numero di prenotazioni, coperti e anticipi incassati. Provenienza vuota = prenotazioni dirette.',
  inputSchema: { from: date.optional().describe('Data di conferma da (inclusa)'), to: date.optional().describe('Data di conferma a (inclusa)') },
  annotations: { readOnlyHint: true },
}, run(({ from, to }) => call('campaigns', { from, to })));

server.registerTool('get_summary', {
  title: 'Riepilogo per report',
  description: 'Totali di un periodo (fuso Europe/Rome). service = serate con data della cena nel periodo: prenotazioni confermate, coperti, anticipi (depositsEur, vanno a Justme), fee (feesEur, vanno a CDS), rimborsate, e dettaglio per serata (capacità, pax confermati, posti liberi, orari sold out). received = movimenti avvenuti nel periodo: nuove prenotazioni pagate e rimborsi fatti, per qualsiasi serata. Ideale per report giornalieri/settimanali.',
  inputSchema: { from: date.optional().describe('Default: oggi'), to: date.optional().describe('Default: uguale a from') },
  annotations: { readOnlyHint: true },
}, run(({ from, to }) => call('summary', { from, to })));

server.registerTool('random_sold_out', {
  title: 'Sold out casuali',
  description: "Come il pulsante 'Sold out casuali' del pannello: segna 2-3 orari sold out a caso (preferendo 20:30-21:30) in ogni serata aperta da oggi all'ultima data prenotabile che non ha già orari sold out. Non tocca gli orari con prenotazioni. Restituisce serate e orari modificati. Usalo solo su richiesta esplicita.",
  inputSchema: {},
  annotations: { idempotentHint: false },
}, run(() => call('random_sold_out', {}, {})));

if (!TOKEN) console.error('[justme-mcp] JUSTME_ADMIN_TOKEN non impostato: le chiamate falliranno con 401');
await server.connect(new StdioServerTransport());
