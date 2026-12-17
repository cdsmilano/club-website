/* club-website – comportamento del sito (nessuna libreria).
   Tracciamento: tutto passa da window.dataLayer; Google Tag Manager parte quando il visitatore ha scelto, con i consensi negati di default (Consent Mode):
   senza consenso i tag Google inviano solo segnali anonimi senza cookie, Meta e TikTok non partono. */
(() => {
  'use strict';
  const JM = window.JM || {};
  const dl = (window.dataLayer = window.dataLayer || []);
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const track = (event, params = {}) => dl.push({ event, venue: JM.venue, page_language: JM.lang, ...params });

  /* ---------- consenso cookie + Google Tag Manager (Consent Mode v2) ---------- */
  const CONSENT_KEY = 'jm_consent';
  const SIX_MONTHS = 182 * 864e5;
  function gtag() { dl.push(arguments); }
  const readConsent = () => {
    try {
      const c = JSON.parse(localStorage.getItem(CONSENT_KEY));
      if (c && typeof c.t === 'number' && Date.now() - c.t < SIX_MONTHS) return c;
    } catch { /* archivio non disponibile */ }
    return null;
  };
  const saveConsent = (c) => { try { localStorage.setItem(CONSENT_KEY, JSON.stringify(c)); } catch { /* vale solo per questa visita */ } };
  let gtmLoaded = false;
  function loadGtm() {
    if (gtmLoaded || !JM.gtm) return;
    gtmLoaded = true;
    dl.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
    const s = document.createElement('script');
    s.async = true;
    s.src = 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(JM.gtm);
    document.head.appendChild(s);
  }
  // pixel pubblicitario OpenAI: solo con il consenso marketing (stesso snippet del vecchio sito)
  let oaiLoaded = false;
  function loadOpenAiPixel() {
    if (oaiLoaded || !JM.oai) return;
    oaiLoaded = true;
    (function (w, d, s, u) { if (w.oaiq) return; var q = function () { q.q.push(arguments); }; q.q = []; w.oaiq = q; var j = d.createElement(s); j.async = 1; j.src = u; d.head.appendChild(j); })(window, document, 'script', 'https://bzrcdn.openai.com/sdk/oaiq.min.js');
    window.oaiq('init', { pixelId: JM.oai });
  }
  function applyConsent(c) {
    const g = (on) => (on ? 'granted' : 'denied');
    gtag('consent', 'update', { analytics_storage: g(c.a), ad_storage: g(c.m), ad_user_data: g(c.m), ad_personalization: g(c.m) });
    track('consent_update', { consent_analytics: !!c.a, consent_marketing: !!c.m });
    // GTM parte appena c'è una scelta, anche se è un rifiuto: con i consensi negati non scrive cookie
    loadGtm();
    if (c.m) loadOpenAiPixel();
  }
  gtag('consent', 'default', { analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', functionality_storage: 'granted', security_storage: 'granted' });
  const banner = $('#consent');
  const stored = readConsent();
  if (stored) applyConsent(stored);
  if (banner) {
    const prefs = $('#consent-prefs'), an = $('#consent-analytics'), mk = $('#consent-marketing');
    const show = (withPrefs) => {
      const c = readConsent();
      an.checked = !!(c && c.a); mk.checked = !!(c && c.m);
      prefs.hidden = !withPrefs;
      $('[data-consent="prefs"]', banner).hidden = withPrefs;
      $('[data-consent="save"]', banner).hidden = !withPrefs;
      banner.hidden = false;
    };
    const decide = (a, m) => { const c = { a: a ? 1 : 0, m: m ? 1 : 0, t: Date.now() }; saveConsent(c); applyConsent(c); banner.hidden = true; };
    banner.addEventListener('click', (e) => {
      const b = e.target.closest('[data-consent]');
      if (!b) return;
      const k = b.dataset.consent;
      if (k === 'accept') decide(1, 1);
      else if (k === 'reject') decide(0, 0);
      else if (k === 'save') decide(an.checked, mk.checked);
      else if (k === 'prefs') show(true);
    });
    $$('[data-consent-open]').forEach((b) => b.addEventListener('click', () => show(true)));
    if (!stored) show(false);
  }

  /* ---------- clic da misurare: prenotazioni, menu, telefono, social… ---------- */
  document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-track]');
    if (el) track('cta_click', { cta: el.dataset.track, cta_location: el.dataset.loc || '', link_url: el.href || '' });
  });

  /* ---------- menu ---------- */
  const toggle = $('.nav-toggle');
  if (toggle) {
    const setOpen = (open) => {
      document.documentElement.classList.toggle('nav-open', open);
      toggle.setAttribute('aria-expanded', String(open));
      toggle.setAttribute('aria-label', open ? toggle.dataset.close : toggle.dataset.open);
    };
    const backdrop = document.createElement('div'); backdrop.className = 'nav-backdrop';
    $('.site-nav').before(backdrop); backdrop.addEventListener('click', () => setOpen(false));
    toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { setOpen(false); closeSubs(); } });
    $$('.site-nav a').forEach((a) => a.addEventListener('click', () => setOpen(false)));
  }
  const subButtons = $$('.has-sub > button');
  function closeSubs(except) { subButtons.forEach((b) => { if (b !== except) b.setAttribute('aria-expanded', 'false'); }); }
  subButtons.forEach((b) => b.addEventListener('click', (e) => {
    e.stopPropagation();
    const open = b.getAttribute('aria-expanded') !== 'true';
    closeSubs(b);
    b.setAttribute('aria-expanded', String(open));
  }));
  document.addEventListener('click', (e) => { if (!e.target.closest('.has-sub')) closeSubs(); });

  /* ---------- slider in alto ---------- */
  const hero = $('.hero');
  if (hero) {
    const slides = $$('.hero__slide', hero), dots = $$('.hero__dots button', hero);
    let cur = 0, timer = null;
    const hydrate = (s) => { const im = $('img[data-srcset]', s); if (im) { im.srcset = im.dataset.srcset; im.src = im.dataset.src; im.removeAttribute('data-srcset'); } };
    const setState = (i, on) => {
      slides[i].classList.toggle('is-active', on);
      if (on) slides[i].removeAttribute('aria-hidden'); else slides[i].setAttribute('aria-hidden', 'true');
      const a = $('a', slides[i]); if (a) a.tabIndex = on ? 0 : -1;
      if (dots[i]) { if (on) dots[i].setAttribute('aria-current', 'true'); else dots[i].removeAttribute('aria-current'); }
    };
    const go = (n) => {
      const next = (n + slides.length) % slides.length;
      if (next === cur) return;
      hydrate(slides[next]);
      setState(cur, false); setState(next, true);
      cur = next;
    };
    const stop = () => { clearInterval(timer); timer = null; };
    const start = () => { stop(); if (!reduced && slides.length > 1) timer = setInterval(() => go(cur + 1), Number(hero.dataset.autoplay) || 6500); };
    $('.hero__nav--prev', hero)?.addEventListener('click', () => { go(cur - 1); start(); });
    $('.hero__nav--next', hero)?.addEventListener('click', () => { go(cur + 1); start(); });
    dots.forEach((d, i) => d.addEventListener('click', () => { go(i); start(); }));
    hero.addEventListener('mouseenter', stop); hero.addEventListener('mouseleave', start);
    hero.addEventListener('focusin', stop); hero.addEventListener('focusout', start);
    hero.addEventListener('keydown', (e) => { if (e.key === 'ArrowLeft') go(cur - 1); if (e.key === 'ArrowRight') go(cur + 1); });
    let x0 = null;
    hero.addEventListener('pointerdown', (e) => { x0 = e.clientX; });
    hero.addEventListener('pointerup', (e) => { if (x0 !== null && Math.abs(e.clientX - x0) > 45) { go(cur + (e.clientX < x0 ? 1 : -1)); start(); } x0 = null; });
    document.addEventListener('visibilitychange', () => (document.hidden ? stop() : start()));
    addEventListener('load', () => setTimeout(() => slides.forEach(hydrate), 1200)); // le altre immagini dopo il caricamento
    start();
  }

  /* ---------- locandine degli eventi ---------- */
  $$('.tile--events').forEach((tile) => {
    const trackEl = $('.tile__track', tile);
    if (!trackEl) return;
    const count = trackEl.children.length;
    const index = () => Math.round(trackEl.scrollLeft / trackEl.clientWidth);
    const go = (i) => trackEl.scrollTo({ left: ((i + count) % count) * trackEl.clientWidth, behavior: reduced ? 'auto' : 'smooth' });
    $('.tile__nav--prev', tile)?.addEventListener('click', () => { go(index() - 1); restart(); });
    $('.tile__nav--next', tile)?.addEventListener('click', () => { go(index() + 1); restart(); });
    trackEl.addEventListener('keydown', (e) => { if (e.key === 'ArrowLeft') go(index() - 1); if (e.key === 'ArrowRight') go(index() + 1); });
    let timer = null;
    const stop = () => clearInterval(timer);
    const restart = () => { stop(); if (!reduced && count > 1) timer = setInterval(() => go(index() + 1), 5000); };
    ['mouseenter', 'focusin', 'touchstart'].forEach((ev) => tile.addEventListener(ev, stop, { passive: true }));
    ['mouseleave', 'focusout'].forEach((ev) => tile.addEventListener(ev, restart));
    restart();
  });

  /* ---------- video: si caricano e partono solo quando sono visibili ---------- */
  const videos = $$('video.lazy-video');
  if (videos.length && 'IntersectionObserver' in window) {
    const io = new IntersectionObserver((entries) => entries.forEach((en) => {
      const v = en.target;
      if (en.isIntersecting) {
        if (!v.src && !reduced) v.src = v.dataset.src;
        if (!reduced) v.play().catch(() => {});
      } else if (!v.paused) v.pause();
    }), { rootMargin: '200px 0px', threshold: 0.1 });
    videos.forEach((v) => io.observe(v));
  }

  /* ---------- mappa (Leaflet + OpenStreetMap), caricata quando si avvicina allo schermo ---------- */
  const mapEl = $('#map');
  if (mapEl && 'IntersectionObserver' in window) {
    const init = () => {
      const [js, css] = JM.leaflet || [];
      if (!js) return;
      const l = document.createElement('link'); l.rel = 'stylesheet'; l.href = css; document.head.appendChild(l);
      const s = document.createElement('script'); s.src = js;
      s.onload = () => {
        const L = window.L, pos = [Number(mapEl.dataset.lat), Number(mapEl.dataset.lng)];
        const map = L.map(mapEl, { scrollWheelZoom: false, zoomControl: true }).setView(pos, 16);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>' }).addTo(map);
        L.marker(pos, { icon: L.divIcon({ className: '', html: '<div class="map-pin"></div>', iconSize: [22, 22], iconAnchor: [11, 22], popupAnchor: [0, -24] }), title: mapEl.dataset.label })
          .addTo(map).bindPopup(mapEl.dataset.label);
        // la rotellina ingrandisce la mappa solo dopo un clic, così non blocca lo scorrimento della pagina
        map.on('click focus', () => map.scrollWheelZoom.enable());
        map.on('mouseout blur', () => map.scrollWheelZoom.disable());
      };
      document.head.appendChild(s);
    };
    const io = new IntersectionObserver((en) => { if (en.some((x) => x.isIntersecting)) { io.disconnect(); init(); } }, { rootMargin: '500px 0px' });
    io.observe(mapEl);
  }

  /* ---------- antispam dei moduli: sfida monouso risolta dal browser ----------
     Al primo tocco del modulo si chiede una sfida al sito e si cerca il numero che la risolve (una frazione di secondo);
     all'invio si allegano sfida e soluzione. Un programma che scrive al sito senza eseguire la pagina non le ha. */
  const formProof = (form) => {
    let job = null;
    const solve = async () => {
      const res = await fetch(new URL('form-challenge', form.action), { headers: { Accept: 'application/json' }, cache: 'no-store' });
      const d = await res.json();
      if (!res.ok || !d.challenge) throw new Error('challenge');
      const enc = new TextEncoder();
      for (let n = 0; n < 5e6; n++) {
        const h = new Uint8Array(await crypto.subtle.digest('SHA-256', enc.encode(d.challenge + ':' + n)));
        let bits = 0;
        for (const b of h) { if (b === 0) { bits += 8; continue; } bits += Math.clz32(b) - 24; break; }
        if (bits >= d.bits) return { challenge: d.challenge, nonce: String(n) };
      }
      throw new Error('challenge');
    };
    const get = () => (job ||= solve().catch(() => { job = null; return null; }));
    ['focusin', 'pointerdown'].forEach((ev) => form.addEventListener(ev, get, { once: true }));
    return { get, reset: () => { job = null; } };
  };
  /* invio di un modulo con la prova allegata; se il sito chiede una sfida nuova si riprova una volta */
  const postForm = async (form, proof, fields) => {
    for (let attempt = 0; ; attempt++) {
      const p = await proof.get();
      const res = await fetch(form.action, {
        method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ ...fields, ...(p || {}) }),
      });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.ok) { proof.reset(); return { res, data }; }
      if (data.renew) { proof.reset(); if (attempt === 0) continue; }
      return { res, data };
    }
  };

  /* ---------- modulo contatti ---------- */
  const form = $('#contact-form');
  if (form) {
    const msg = $('#contact-msg'), btn = $('button[type="submit"]', form), phone = form.elements.phone;
    const say = (text, kind) => { msg.textContent = text || ''; msg.className = 'form__msg' + (kind ? ' is-' + kind : ''); };
    const mark = (name, bad) => { const el = form.elements[name]; if (el) (el.closest('.field') || el.closest('.check'))?.classList.toggle('invalid', bad); };
    form.addEventListener('input', (e) => { if (e.target.name) mark(e.target.name, false); });

    // telefono con bandierina e prefisso internazionale obbligatorio (stessa libreria della prenotazione ristorante),
    // caricata solo quando il modulo si avvicina allo schermo
    let iti = null, itiLoading = null;
    const loadIti = () => itiLoading || (itiLoading = new Promise((resolve) => {
      const css = document.createElement('link'); css.rel = 'stylesheet'; css.href = form.dataset.itiCss; document.head.appendChild(css);
      const js = document.createElement('script'); js.src = form.dataset.itiJs; js.onload = resolve; js.onerror = resolve; document.head.appendChild(js);
    }).then(() => {
      if (!window.intlTelInput) return;
      let localizedCountries;
      try {
        const names = new Intl.DisplayNames([JM.lang], { type: 'region' });
        localizedCountries = {};
        for (const c of window.intlTelInputGlobals.getCountryData()) { try { localizedCountries[c.iso2] = names.of(c.iso2.toUpperCase()); } catch { /* codice non riconosciuto */ } }
      } catch { /* nomi dei paesi in inglese */ }
      iti = window.intlTelInput(phone, {
        initialCountry: '', preferredCountries: ['it', 'gb', 'us', 'fr', 'de', 'ch'], separateDialCode: true, autoPlaceholder: 'polite',
        localizedCountries, utilsScript: form.dataset.itiUtils,
      });
      // nessun paese preselezionato: il prefisso lo sceglie chi scrive
      document.documentElement.style.setProperty('--iti-empty-label', JSON.stringify(form.dataset.prefix));
      iti.defaultCountry = ''; iti.setCountry('');
      const ph = () => { if (!iti.getSelectedCountryData().iso2) phone.placeholder = form.dataset.phonePh; };
      let autoOpened = false;
      phone.addEventListener('focus', () => {
        if (autoOpened || iti.getSelectedCountryData().iso2) return;
        autoOpened = true;   // una sola volta: se la lista viene chiusa non la riapriamo
        setTimeout(() => $('.iti__selected-flag', form)?.click(), 0);
      });
      ph(); iti.promise?.then(ph);
      phone.addEventListener('countrychange', () => { ph(); mark('phone', false); });
    }));
    if ('IntersectionObserver' in window) {
      const io = new IntersectionObserver((en) => { if (en.some((x) => x.isIntersecting)) { io.disconnect(); loadIti(); } }, { rootMargin: '600px' });
      io.observe(form);
    } else loadIti();
    form.addEventListener('focusin', loadIti, { once: true });

    // numero completo "+<prefisso><numero>" e paese; null se il prefisso manca o il numero non è valido
    const readPhone = () => {
      if (!iti) return null;
      const c = iti.getSelectedCountryData();
      if (!c || !c.iso2) return null;
      const digits = phone.value.replace(/\D/g, '');
      if (window.intlTelInputUtils) return iti.isValidNumber() ? { phone: iti.getNumber(), country: c.iso2 } : null;
      return digits.length >= 6 && digits.length <= 14 ? { phone: '+' + c.dialCode + digits.replace(/^0+(?=\d{6,})/, c.iso2 === 'it' ? '$&' : ''), country: c.iso2 } : null;
    };

    const proof = formProof(form);
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = form.elements;
      ['name', 'email', 'phone', 'message', 'privacy'].forEach((n) => mark(n, false));
      await loadIti();
      const tel = readPhone();
      const bad = ['name', 'email'].find((n) => !f[n].value.trim() || !f[n].checkValidity()) || (!tel ? 'phone' : null)
        || (!f.message.value.trim() || !f.message.checkValidity() ? 'message' : null) || (!f.privacy.checked ? 'privacy' : null);
      if (bad) {
        mark(bad, true); f[bad].focus();
        if (bad === 'phone') say(form.dataset.errPhone, 'error'); else { say(''); f[bad].reportValidity?.(); }
        return;
      }
      const label = btn.textContent;
      btn.disabled = true; btn.textContent = form.dataset.sending; say('');
      try {
        const { res, data } = await postForm(form, proof, { name: f.name.value, email: f.email.value, phone: tel.phone, country: tel.country, message: f.message.value, privacy: true,
          marketing: f.marketing.checked, website: f.website.value, token: f.token.value, topic: form.dataset.topic, lang: JM.lang, page: location.pathname });
        if (!res.ok || !data.ok) { if (data.field) mark(data.field, true); say(data.error || form.dataset.error, 'error'); return; }
        const subscribed = f.marketing.checked;
        form.reset();
        if (iti) { iti.setCountry(''); phone.placeholder = form.dataset.phonePh; }
        say(data.message, 'ok');
        track('generate_lead', { form_id: 'contact', lead_type: form.dataset.topic });
        if (subscribed) track('newsletter_signup', { form_id: 'contact' });
      } catch { say(form.dataset.error, 'error'); }
      finally { btn.disabled = false; btn.textContent = label; }
    });
  }

  /* ---------- iscrizione alla mailing list (piè di pagina) ---------- */
  const news = $('#newsletter-form');
  if (news) {
    const nmsg = $('#newsletter-msg'), nbtn = $('button[type="submit"]', news);
    const nsay = (text, kind) => { nmsg.textContent = text || ''; nmsg.className = 'form__msg' + (kind ? ' is-' + kind : ''); };
    const nproof = formProof(news);
    news.addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = news.elements;
      if (!f.email.value.trim() || !f.email.checkValidity()) { nsay(news.dataset.errEmail, 'error'); f.email.focus(); return; }
      const label = nbtn.textContent;
      nbtn.disabled = true; nbtn.textContent = news.dataset.sending; nsay('');
      try {
        const { res, data } = await postForm(news, nproof, { email: f.email.value, website: f.website.value, token: f.token.value, lang: JM.lang, page: location.pathname });
        if (!res.ok || !data.ok) { nsay(data.error || news.dataset.error, 'error'); return; }
        news.reset();
        nsay(data.message, 'ok');
        track('newsletter_signup', { form_id: 'newsletter' });
      } catch { nsay(news.dataset.error, 'error'); }
      finally { nbtn.disabled = false; nbtn.textContent = label; }
    });
  }

  /* ---------- prenotazione ristorante: altezza dell'iframe e conversioni verso GTM ---------- */
  const frame = $('#booking-frame');
  if (frame) {
    addEventListener('message', (e) => {
      if (e.origin !== location.origin || e.source !== frame.contentWindow || !e.data) return;
      const d = e.data;
      if (d.type === 'justme-booking:height' && d.height > 200) frame.style.height = Math.ceil(d.height) + 'px';
      // il widget chiede di portare in vista il prossimo punto da compilare (orari dopo il giorno, dati dopo l'orario,
      // pagamento, esito, campo con errore): a scorrere è questa pagina, perché l'iframe è alto quanto il suo contenuto
      if (d.type === 'justme-booking:scroll' && typeof d.top === 'number') {
        const head = document.querySelector('.site-header');
        const off = (head ? head.offsetHeight : 0) + 12;
        const y = frame.getBoundingClientRect().top + d.top;
        const visible = y >= off && y + Math.min(d.height || 0, innerHeight * 0.6) <= innerHeight;
        if (d.force || !visible) {
          scrollTo({ top: Math.max(0, scrollY + y - off), behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        }
      }
      if (d.type === 'justme-booking:event' && d.name && d.booking) {
        const b = d.booking;
        // nomi propri del ristorante: nel contenitore GTM "purchase" e "begin_checkout" sono già usati dal widget Xceed
        dl.push({ ecommerce: null });
        track('restaurant_' + d.name, {
          booking_date: b.date, booking_time: b.time, booking_guests: b.guests,
          ecommerce: {
            currency: 'EUR', value: b.total, ...(d.name === 'purchase' ? { transaction_id: b.id } : {}),
            items: [{ item_id: 'restaurant_deposit', item_name: 'Restaurant booking deposit', item_category: 'restaurant', price: b.guests ? Math.round((b.deposit / b.guests) * 100) / 100 : b.deposit, quantity: b.guests || 1 }]
              .concat(b.fee ? [{ item_id: 'transaction_fee', item_name: 'Transaction fee', item_category: 'fee', price: b.fee, quantity: 1 }] : []),
          },
        });
      }
    });
  }
})();
