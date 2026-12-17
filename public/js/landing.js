/* Scalp Care Combo landing page: checkout, incomplete-order capture, Meta Pixel + CAPI dedup, Clarity.
 * Prices on the page are display only; the server recalculates everything.
 * Invalid fields are outlined in red with a short message under them. */
(function () {
  'use strict';
  var cfgEl = document.getElementById('hh-config');
  if (!cfgEl) return;
  var C = JSON.parse(cfgEl.textContent), P = C.product, T = C.tracking;
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var DRAFT_KEY = 'hh_checkout_draft';
  var BN = '০১২৩৪৫৬৭৮৯';

  /* ---------- helpers ---------- */
  function bn(s) { return String(s).replace(/\d/g, function (d) { return BN[d]; }); }
  function uuid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      var r = crypto.getRandomValues(new Uint8Array(1))[0] % 16;
      return (c === 'x' ? r : (r & 3) | 8).toString(16);
    });
  }
  function save(k, v) { try { v === null ? localStorage.removeItem(k) : localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
  function load(k) { try { return JSON.parse(localStorage.getItem(k) || 'null'); } catch (e) { return null; } }
  function getCookie(n) { var m = document.cookie.match('(?:^|; )' + n + '=([^;]*)'); return m ? decodeURIComponent(m[1]) : null; }
  function post(url, data, keepalive) {
    return fetch(url, {
      method: 'POST', credentials: 'same-origin', keepalive: !!keepalive,
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(data)
    });
  }
  function normPhone(v) {
    var d = String(v || '').replace(/[০-৯]/g, function (c) { return BN.indexOf(c); }).replace(/\D/g, '');
    if (d.indexOf('0088') === 0) d = d.slice(4);
    else if (d.indexOf('8800') === 0 && d.length === 14) d = d.slice(3); // "+880 01712..."
    else if (d.indexOf('88') === 0 && d.length === 13) d = d.slice(2);
    if (d.length === 10 && d[0] === '1') d = '0' + d;
    return /^01[3-9]\d{8}$/.test(d) ? d : null;
  }
  function clarityEvent(name) { if (window.clarity) try { window.clarity('event', name); } catch (e) {} }

  /* ---------- offer countdown (per visitor, restarts when it ends) ---------- */
  (function countdown() {
    var box = document.getElementById('countdown'); if (!box) return;
    var end = +(load('hh_offer_end') || 0);
    if (!end || end < Date.now()) { end = Date.now() + 43140 * 1000; save('hh_offer_end', end); }
    var h = box.querySelector('[data-cd="h"]'), m = box.querySelector('[data-cd="m"]'), s = box.querySelector('[data-cd="s"]');
    function pad(n) { return bn(n < 10 ? '0' + n : n); }
    function tick() {
      var left = Math.max(0, Math.floor((end - Date.now()) / 1000));
      if (!left) { end = Date.now() + 43140 * 1000; save('hh_offer_end', end); left = 43140; }
      h.textContent = pad(Math.floor(left / 3600)); m.textContent = pad(Math.floor(left % 3600 / 60)); s.textContent = pad(left % 60);
    }
    tick(); setInterval(tick, 1000);
  })();

  /* YouTube / video player, visitor identity and behaviour tracking live in tracker.js */

  /* ---------- lightbox: review screenshots and certificates ---------- */
  (function lightbox() {
    var box = document.getElementById('lightbox'), img = document.getElementById('lightboxImg'), count = document.getElementById('lightboxCount');
    if (!box) return;
    var list = [], idx = 0, lastFocus = null, startX = null;
    function show(i) {
      idx = (i + list.length) % list.length;
      img.src = list[idx].getAttribute('data-lb');
      img.alt = (list[idx].querySelector('img') || {}).alt || '';
      count.textContent = list.length > 1 ? bn(idx + 1) + ' / ' + bn(list.length) : '';
    }
    function open(btn) {
      var group = btn.closest('[data-lb-group]');
      list = group ? Array.prototype.slice.call(group.querySelectorAll('[data-lb]')) : [btn];
      lastFocus = btn; show(list.indexOf(btn));
      box.hidden = false; document.body.classList.add('lb-open');
      box.querySelector('[data-lb-close]').focus();
      clarityEvent('lightbox_open');
    }
    function close() { box.hidden = true; img.src = ''; document.body.classList.remove('lb-open'); if (lastFocus) lastFocus.focus(); }
    document.addEventListener('click', function (e) {
      var t = e.target.closest('[data-lb]'); if (t) { open(t); return; }
      if (box.hidden) return;
      var step = e.target.closest('[data-lb-step]');
      if (step) { show(idx + +step.getAttribute('data-lb-step')); return; }
      if (e.target.closest('[data-lb-close]') || e.target === box) close();
    });
    document.addEventListener('keydown', function (e) {
      if (box.hidden) return;
      if (e.key === 'Escape') close();
      else if (e.key === 'ArrowRight') show(idx + 1);
      else if (e.key === 'ArrowLeft') show(idx - 1);
    });
    box.addEventListener('touchstart', function (e) { startX = e.touches[0].clientX; }, { passive: true });
    box.addEventListener('touchend', function (e) {
      if (startX === null) return;
      var dx = e.changedTouches[0].clientX - startX; startX = null;
      if (Math.abs(dx) > 45) show(idx + (dx < 0 ? 1 : -1));
    }, { passive: true });
  })();

  /* ---------- consent (default mode "off": no banner, tracking on) ---------- */
  function consentAllowed() {
    var c = getCookie('hh_consent');
    if (T.consentMode === 'off') return true;
    if (T.consentMode === 'opt_in') return c === 'granted';
    return c !== 'denied';
  }

  /* ---------- Meta Pixel + server copy (same event_name + event_id) ---------- */
  var pixelReady = !T.pixelId, readyQueue = [], fired = {}, trackersLoaded = false;
  function whenPixelReady(cb) { pixelReady ? cb() : readyQueue.push(cb); }
  function flushReady() { if (pixelReady) return; pixelReady = true; while (readyQueue.length) readyQueue.shift()(); }

  function loadTrackers() {
    if (trackersLoaded || !consentAllowed()) return;
    trackersLoaded = true;
    if (T.pixelId) {
      /* Official Meta Pixel base code */
      !function (f, b, e, v, n, t, s) {
        if (f.fbq) return; n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
        if (!f._fbq) f._fbq = n; n.push = n; n.loaded = !0; n.version = '2.0'; n.queue = []; t = b.createElement(e); t.async = !0;
        t.src = v; t.onload = function () { setTimeout(flushReady, 60); }; t.onerror = flushReady;
        s = b.getElementsByTagName(e)[0]; s.parentNode.insertBefore(t, s);
      }(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
      // Advanced matching: country, plus the visitor ID and (once known in this browser) name/phone.
      // The pixel hashes these values (SHA-256) before sending them.
      // No automatic events: they would send the page title and button texts, which mention health topics.
      fbq.disablePushState = true; // no extra automatic PageView when the URL changes (#order)
      fbq('set', 'autoConfig', false, T.pixelId);
      fbq('init', T.pixelId, matching());
      setTimeout(flushReady, 2500); // pixel blocked → still deliver the server copies
    }
    if (T.clarityId) {
      /* Official Microsoft Clarity tag (form inputs are masked: data-clarity-mask) */
      (function (c, l, a, r, i, t, y) {
        c[a] = c[a] || function () { (c[a].q = c[a].q || []).push(arguments); };
        t = l.createElement(r); t.async = 1; t.src = 'https://www.clarity.ms/tag/' + i;
        y = l.getElementsByTagName(r)[0]; y.parentNode.insertBefore(t, y);
      })(window, document, 'clarity', 'script', T.clarityId);
      if (T.consentMode !== 'off') window.clarity('consent');
    }
    track('PageView');
  }

  function matching() {
    var am = {}, k, base = T.advancedMatching || {};
    for (k in base) am[k] = base[k];
    var H = window.HHT;
    if (H) {
      am.external_id = H.visitorId();
      var id = H.identity(), ph = id && normPhone(id.phone);
      if (ph) am.ph = '88' + ph;
      if (id && id.name) {
        var parts = id.name.trim().toLowerCase().split(/\s+/);
        am.fn = parts[0]; if (parts.length > 1) am.ln = parts[parts.length - 1];
      }
    }
    return am;
  }

  function customData() {
    var cd = {
      content_ids: [P.contentId], content_type: 'product',
      contents: [{ id: P.contentId, quantity: 1, item_price: P.price }],
      num_items: 1, value: P.price, currency: P.currency
    };
    if (T.metaName) cd.content_name = T.metaName;
    if (T.metaCategory) cd.content_category = T.metaCategory;
    return cd;
  }

  var CUSTOM = { ReturningVisitor: 1, SectionView: 1, VideoProgress: 1, CTAClick: 1 };
  function track(name, params) {
    if (!consentAllowed() || !T.events || !T.events[name]) return false;
    // Sections about symptoms / the condition are never reported to Meta (see SafeData.php).
    var safe = T.metaSections || [];
    if (name === 'SectionView' && safe.indexOf((params || {}).section) < 0) return false;
    if (name === 'CTAClick' && safe.indexOf((params || {}).button) < 0) params = {};
    var eventId = name.toLowerCase() + '.' + uuid();
    if (window.fbq && T.pixelId) {
      if (CUSTOM[name]) {
        var cd = customData(), p = { content_ids: cd.content_ids }, k;
        if (cd.content_name) p.content_name = cd.content_name;
        if (cd.content_category) p.content_category = cd.content_category;
        for (k in (params || {})) p[k] = params[k];
        fbq('trackCustom', name, p, { eventID: eventId });
      } else fbq('track', name, name === 'PageView' ? {} : customData(), { eventID: eventId });
    }
    if (T.endpoint) {
      // Sent once the pixel has loaded so the server copy carries the _fbp cookie.
      whenPixelReady(function () {
        try {
          var body = { event_name: name, event_id: eventId, source_url: location.href, product_id: P.id, package_id: P.packageId, quantity: 1 };
          if (params) body.params = params;
          post(T.endpoint, body, true).catch(function () {});
        } catch (e) {}
      });
    }
    clarityEvent(name);
    return true;
  }
  // tracker.js sends its Meta custom events (ReturningVisitor, SectionView, VideoProgress, CTAClick) through here.
  window.HHMeta = function (name, params) { return track(name, params); };
  function fireOnce(name) { if (!fired[name] && track(name)) fired[name] = true; }

  /* ViewContent: once, after the product section has been visible ~1s */
  var details = document.getElementById('product-details');
  if (details && 'IntersectionObserver' in window) {
    var vcTimer = null;
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) {
          vcTimer = vcTimer || setTimeout(function () { fireOnce('ViewContent'); if (fired.ViewContent) io.disconnect(); }, 1000);
        } else if (vcTimer) { clearTimeout(vcTimer); vcTimer = null; }
      });
    }, { threshold: 0.2 });
    io.observe(details);
  }

  /* AddToCart: the visitor clicks an "order" button (adds the offer to the order) */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-order-cta]');
    if (b) { fireOnce('AddToCart'); clarityEvent('cta_' + b.getAttribute('data-order-cta')); return; }
    var c = e.target.closest('[data-clarity-event]');
    if (c) clarityEvent(c.getAttribute('data-clarity-event'));
  });

  /* ---------- checkout form ---------- */
  // Back/forward cache would show a stale form after ordering: reload to get the current state.
  window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });

  var form = document.getElementById('checkoutForm');
  if (!form) {
    if (document.getElementById('alreadyOrdered')) save(DRAFT_KEY, null); // ordered in the last 24 h
    if (consentAllowed()) loadTrackers();
    return;
  }
  var f = { name: form.elements.name, phone: form.elements.phone, address: form.elements.address };
  var btn = document.getElementById('submitBtn'), btnLabel = btn.textContent;
  var idemKey = uuid(), busy = false, ordered = false, sendingKey = null;

  // InitiateCheckout: the visitor starts on the form themselves (not our auto-focus from the sticky button).
  var autoFocus = false;
  // AddToCart always goes before InitiateCheckout (some visitors scroll straight to the form).
  var touched = false; // the visitor used the form in this page view
  function sessId() { return window.HHT ? window.HHT.session() : ''; }
  function startCheckout() { touched = true; fireOnce('AddToCart'); fireOnce('InitiateCheckout'); }
  form.addEventListener('focusin', function () { if (!autoFocus) startCheckout(); });
  form.addEventListener('input', startCheckout);
  // Bangla or English digits, spaces, dashes, +880: shown back as 01XXXXXXXXX once valid.
  f.phone.addEventListener('blur', function () { var p = normPhone(f.phone.value); if (p) { f.phone.value = p; mark('phone', false); } });

  /* Sticky order bar (phone): hidden while the form is on screen; tapping it opens the form at the first empty field. */
  var sticky = document.getElementById('stickyOrder'), orderSec = document.getElementById('order');
  if (sticky && orderSec && 'IntersectionObserver' in window) {
    new IntersectionObserver(function (en) { sticky.classList.toggle('hide', en[0].isIntersecting); }, { threshold: 0.15 }).observe(orderSec);
  }
  document.addEventListener('click', function (e) {
    var go = e.target.closest('[data-goto-form]'); if (!go) return;
    e.preventDefault();
    var target = !f.name.value.trim() ? f.name : !f.address.value.trim() ? f.address : !normPhone(f.phone.value) ? f.phone : btn;
    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    setTimeout(function () {
      autoFocus = true;
      try { target.focus({ preventScroll: true }); } catch (x) { target.focus(); }
      autoFocus = false;
    }, 450);
  });

  /* Draft = this form only, in this browser. An unfinished one is sent as a failed order. */
  function complete(d) { return d && d.name && d.name.length >= 2 && normPhone(d.phone) && d.address && d.address.length >= 3; }
  function saveDraft() {
    var name = f.name.value.trim(), phone = f.phone.value.trim(), address = f.address.value.trim();
    if (!name && !phone && !address) return null;
    var d = load(DRAFT_KEY) || {};
    // A different phone number is a different lead: start a new draft so it is reported too.
    // A returning visitor who uses the form again in a later session and leaves is reported again
    // (the server keeps one failed order per phone per 24 h).
    if (!d.key || (d.reported && (normPhone(d.phone) !== normPhone(phone) || (touched && d.sess !== sessId())))) d = { key: uuid(), reported: false };
    if (touched || !d.sess) d.sess = sessId();
    d.name = name; d.phone = phone; d.address = address; d.t = Date.now();
    save(DRAFT_KEY, d);
    return d;
  }
  function reportDraft(d, keepalive) {
    if (!T.incompleteEndpoint || !complete(d) || d.reported || sendingKey === d.key) return;
    sendingKey = d.key;
    try {
      post(T.incompleteEndpoint, {
        draft_key: d.key, name: d.name, phone: normPhone(d.phone), address: d.address,
        product_id: P.id, package_id: P.packageId, quantity: 1
      }, keepalive).then(function (r) {
        sendingKey = null;
        if (r.ok || r.status === 422) { var cur = load(DRAFT_KEY); if (cur && cur.key === d.key) { cur.reported = true; save(DRAFT_KEY, cur); } }
      }).catch(function () { sendingKey = null; });
    } catch (e) { sendingKey = null; }
  }

  var draftTimer;
  form.addEventListener('input', function (e) {
    var fld = e.target.closest('.fld'); if (fld) fld.classList.remove('err');
    clearTimeout(draftTimer); draftTimer = setTimeout(saveDraft, 300);
  });

  // Leaving the page (closing the tab, switching app) with a filled but unsent form → failed order now.
  function onLeave() { if (ordered || busy) return; var d = saveDraft(); if (d) reportDraft(d, true); }
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') onLeave(); });
  window.addEventListener('pagehide', onLeave);

  // Page load: refill the form from our draft (or the saved identity of a known visitor) and,
  // for a visitor we already know, send a failed order right away, once per visit (session).
  // The server keeps at most one per phone per 24 h and none if the phone ordered in the last 24 h.
  (function restore() {
    var d = load(DRAFT_KEY), id = window.HHT && window.HHT.identity();
    if (d && (!d.t || Date.now() - d.t > 30 * 86400000)) { save(DRAFT_KEY, null); d = null; }
    var src = d || id; if (!src) return;
    if (src.name && !f.name.value) f.name.value = src.name;
    if (src.phone && !f.phone.value) f.phone.value = src.phone;
    if (src.address && !f.address.value) f.address.value = src.address;
    if (d && d.reported && d.sess === sessId()) return; // already sent in this visit
    var nd = {
      key: d && !d.reported ? d.key : uuid(), reported: false, sess: sessId(), t: Date.now(),
      name: f.name.value.trim(), phone: f.phone.value.trim(), address: f.address.value.trim()
    };
    save(DRAFT_KEY, nd);
    reportDraft(nd, false);
  })();
  var MSG = {
    name: 'অনুগ্রহ করে আপনার নাম লিখুন।',
    address: 'অনুগ্রহ করে আপনার ঠিকানা লিখুন (এলাকা, থানা, জেলা)।',
    phone: 'সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন (যেমন 01712345678)।'
  };
  function mark(k, bad, msg) {
    var box = form.querySelector('[data-f="' + k + '"]'); if (!box) return;
    box.classList.toggle('err', bad);
    var m = box.querySelector('.msg'); if (m) m.textContent = bad ? (msg || MSG[k] || '') : '';
    var input = box.querySelector('input'); if (input) input.setAttribute('aria-invalid', bad ? 'true' : 'false');
  }
  function validate() {
    var name = f.name.value.trim(), phone = normPhone(f.phone.value), address = f.address.value.trim(), first = null;
    mark('name', name.length < 2); if (name.length < 2) first = first || f.name;
    mark('address', address.length < 5); if (address.length < 5) first = first || f.address;
    mark('phone', !phone); if (!phone) first = first || f.phone;
    if (first) first.focus();
    return !first;
  }
  function setBusy(on) { busy = on; btn.disabled = on; btn.textContent = on ? '...' : btnLabel; }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (busy) return;
    var draft = saveDraft() || {};
    if (!validate()) { clarityEvent('checkout_invalid'); return; }
    setBusy(true);
    post(C.checkoutUrl, {
      name: f.name.value.trim(), phone: normPhone(f.phone.value), address: f.address.value.trim(),
      product_id: P.id, package_id: P.packageId, quantity: 1, idempotency_key: idemKey, draft_key: draft.key || null
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { return { r: r, j: j }; });
    }).then(function (res) {
      if (res.r.ok && res.j.redirect) {
        ordered = true; save(DRAFT_KEY, null); clarityEvent('order_placed');
        window.location.assign(res.j.redirect);
        return;
      }
      setBusy(false);
      if (res.r.status === 422 && res.j.errors) Object.keys(res.j.errors).forEach(function (k) { mark(k, true, res.j.errors[k][0]); });
      else if (res.r.status === 409) { save(DRAFT_KEY, null); location.reload(); } // already ordered in the last 24 h
      else if (res.r.status === 419) location.reload(); // session expired: the draft refills the form
      clarityEvent('checkout_error_' + res.r.status);
    }).catch(function () {
      // Network error: retrying reuses the same idempotency key, so no duplicate order.
      setBusy(false);
    });
  });

  if (consentAllowed()) loadTrackers();
})();
