<?php
/**
 * Informativa privacy e cookie (italiano). BOZZA da far verificare al consulente privacy del titolare prima della pubblicazione.
 * Segnaposto: {venue} {company} {vat} {address} {email} {phone} {site}
 */
return [
    'title' => 'Informativa su privacy e cookie',
    'updated' => 'Ultimo aggiornamento: novembre 2026',
    'sections' => [
        ['h' => 'Titolare del trattamento', 'p' => [
            'Il titolare del trattamento dei dati raccolti tramite il sito {site} è {company}, P.IVA {vat}, con sede in {address} (di seguito "{venue}").',
            'Per qualsiasi richiesta relativa ai tuoi dati personali puoi scrivere a {email} o telefonare al {phone}.',
        ]],
        ['h' => 'Quali dati trattiamo e perché', 'ul' => [
            'Modulo contatti: nome, indirizzo email, numero di telefono (dal prefisso ricaviamo il paese) e contenuto del messaggio, per rispondere alla tua richiesta (base giuridica: misure precontrattuali e legittimo interesse a rispondere a chi ci scrive).',
            'Prenotazione del ristorante: nome, cognome, email, telefono, data, orario e numero di ospiti, per gestire la prenotazione e l\'anticipo (base giuridica: esecuzione del contratto). Il pagamento è gestito da Stripe: non riceviamo né conserviamo i dati della carta.',
            'Comunicazioni promozionali: solo se hai dato un consenso esplicito e facoltativo (in fase di prenotazione, nel modulo contatti o iscrivendoti alla mailing list dal sito), usiamo la tua email per inviarti inviti a eventi, offerte e novità. Puoi revocare il consenso in ogni momento dal link presente in ogni email.',
            'Prenotazione di serate, tavoli e aperitivo del club: avviene tramite il servizio Xceed, che tratta i tuoi dati secondo la propria informativa.',
            'Dati di navigazione: indirizzo IP e informazioni tecniche del dispositivo, trattati dal server per il funzionamento e la sicurezza del sito.',
            'Statistiche e marketing: solo con il tuo consenso, dati sull\'uso del sito e sulle prenotazioni raccolti tramite Google Tag Manager e gli strumenti collegati (ad esempio Google Analytics e piattaforme pubblicitarie).',
        ]],
        ['h' => 'A chi comunichiamo i dati', 'p' => [
            'I dati sono trattati da personale autorizzato e da fornitori che operano come responsabili del trattamento: il fornitore di hosting del sito, il servizio di posta elettronica, la società che cura lo sviluppo e la manutenzione del sito e del sistema di prenotazione, Stripe per i pagamenti, Mailchimp (Intuit Inc.) per l\'invio delle comunicazioni a chi si è iscritto alla mailing list e, con il tuo consenso, Google per le statistiche e le campagne.',
            'Alcuni fornitori possono trattare dati fuori dallo Spazio Economico Europeo: in questi casi il trasferimento avviene sulla base di decisioni di adeguatezza o di clausole contrattuali standard approvate dalla Commissione europea.',
            'Non vendiamo i tuoi dati e non li comunichiamo a terzi per loro finalità autonome di marketing.',
        ]],
        ['h' => 'Per quanto tempo conserviamo i dati', 'ul' => [
            'Richieste dal modulo contatti: fino a 24 mesi dall\'ultima comunicazione.',
            'Prenotazioni e pagamenti: per il tempo previsto dagli obblighi fiscali e contabili (di norma 10 anni).',
            'Dati usati per comunicazioni promozionali: fino alla revoca del consenso.',
            'Statistiche: secondo i tempi di conservazione impostati negli strumenti di analisi, in ogni caso non oltre 14 mesi.',
        ]],
        ['h' => 'I tuoi diritti', 'p' => [
            'Puoi chiedere in ogni momento l\'accesso ai tuoi dati, la rettifica, la cancellazione, la limitazione del trattamento, la portabilità, e puoi opporti al trattamento o revocare i consensi dati, scrivendo a {email}.',
            'Se ritieni che il trattamento non sia conforme alla normativa puoi presentare reclamo al Garante per la protezione dei dati personali (www.garanteprivacy.it).',
        ]],
        ['h' => 'Cookie e strumenti simili', 'p' => [
            'Il sito usa solo gli strumenti tecnici necessari al funzionamento (ad esempio per ricordare la tua scelta sui cookie). I cookie di statistica e di marketing vengono attivati soltanto se dai il consenso dal banner. Se rifiuti non viene installato alcun cookie di tracciamento: gli strumenti Google inviano soltanto segnali anonimi e aggregati, privi di identificativi e non riconducibili a te, usati per stimare in forma statistica visite e conversioni (Consent Mode); gli strumenti delle altre piattaforme pubblicitarie non vengono attivati.',
            'I moduli di prenotazione (Stripe per il ristorante, Xceed per il club) possono usare cookie tecnici propri, necessari a completare la prenotazione e a prevenire le frodi. La mappa usa OpenStreetMap e non installa cookie.',
            'Puoi cambiare o revocare la tua scelta in qualsiasi momento dal pulsante "Preferenze cookie" in fondo a ogni pagina.',
        ]],
        ['h' => 'Modifiche a questa informativa', 'p' => [
            'Questa informativa può essere aggiornata: la versione in vigore è sempre pubblicata in questa pagina, con la data dell\'ultimo aggiornamento.',
        ]],
    ],
];
