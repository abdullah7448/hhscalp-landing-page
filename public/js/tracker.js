/* tracker.js — visitor identity, behaviour and video-watch tracking for the landing page.
 *
 * - Persistent identity: visitor ID + name/phone/address (typed, autofilled or ordered) are kept in
 *   this site's localStorage and a 10-year first-party cookie, and re-attached on every later visit.
 * - Behaviour: visits (UTM / referrer are read server-side), button clicks, scroll depth,
 *   section views + time per section, last section before leaving, form start.
 * - Custom video player: YouTube (IFrame API) and self-hosted <video>, with watch time,
 *   25/50/75/95% milestones, play / pause / seek.
 * Events are batched to POST /t/b. Meta custom events go through landing.js (window.HHMeta),
 * so browser Pixel and Conversions API share one event_id.
 * Nothing is shown to the visitor.
 *
 * Markup hooks: [data-section="key"] on sections, [data-order-cta] on order buttons,
 * .yt[data-yt="YOUTUBE_ID"] or .vplayer[data-src="video.mp4"] for videos, #checkoutForm for the form.
 * Loaded before landing.js (both deferred).
 */
(function () {
  'use strict';
  var cfgEl = document.getElementById('hh-config');
  var CFG = cfgEl ? JSON.parse(cfgEl.textContent) : {};
  var T = CFG.tracking || {};
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var ID_KEY = 'hh_identity', VID_KEY = 'hh_vid', SESS_KEY = 'hh_session', FIRST_KEY = 'hh_first_seen';
  var UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
  var BN = '০১২৩৪৫৬৭৮৯';

  function uuid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      var r = crypto.getRandomValues(new Uint8Array(1))[0] % 16;
      return (c === 'x' ? r : (r & 3) | 8).toString(16);
    });
  }
  function save(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
  function load(k) { try { return JSON.parse(localStorage.getItem(k) || 'null'); } catch (e) { return null; } }
  function getCookie(n) { var m = document.cookie.match('(?:^|; )' + n + '=([^;]*)'); return m ? decodeURIComponent(m[1]) : null; }
  function setCookie(n, v, days) {
    document.cookie = n + '=' + encodeURIComponent(v) + '; Max-Age=' + days * 86400 + '; Path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
  }
  function normPhone(v) {
    var d = String(v || '').replace(/[০-৯]/g, function (c) { return BN.indexOf(c); }).replace(/\D/g, '');
    if (d.indexOf('0088') === 0) d = d.slice(4);
    else if (d.indexOf('8800') === 0 && d.length === 14) d = d.slice(3);
    else if (d.indexOf('88') === 0 && d.length === 13) d = d.slice(2);
    if (d.length === 10 && d[0] === '1') d = '0' + d;
    return /^01[3-9]\d{8}$/.test(d) ? d : null;
  }
  function consentAllowed() {
    var c = getCookie('hh_consent');
    if (!T.consentMode || T.consentMode === 'off') return true;
    if (T.consentMode === 'opt_in') return c === 'granted';
    return c !== 'denied';
  }

  /* ---------- visitor ID: cookie (server) ⇄ localStorage, whichever survived ---------- */
  var vid = getCookie('hh_vid'), storedVid = load(VID_KEY);
  if (storedVid && UUID_RE.test(storedVid) && storedVid !== vid) {
    vid = storedVid; // cookie was cleared but localStorage remembers this browser
  }
  if (!vid || !UUID_RE.test(vid)) vid = uuid();
  save(VID_KEY, vid);
  setCookie('hh_vid', vid, 3650); // 10 years

  /* ---------- session: new after 30 minutes of inactivity ---------- */
  var now = Date.now(), sess = load(SESS_KEY), newSession = !sess || !sess.id || now - (sess.last || 0) > 30 * 60 * 1000;
  if (newSession) sess = { id: uuid(), start: now, n: ((sess && sess.n) || 0) + 1 };
  sess.last = now; save(SESS_KEY, sess);
  var firstSeen = load(FIRST_KEY);
  if (!firstSeen) { firstSeen = now; save(FIRST_KEY, now); }
  var returning = firstSeen < sess.start || sess.n > 1;

  /* ---------- identity (name / phone / address) ---------- */
  function readIdentity() {
    var id = load(ID_KEY);
    if (!id) {
      try { id = JSON.parse(getCookie('hh_id') || 'null'); } catch (e) { id = null; }
      if (id) id = { name: id.n || '', phone: id.p || '', address: id.a || '' };
    }
    return id && (id.name || id.phone || id.address) ? id : null;
  }
  var identity = readIdentity(), identityDirty = false;
  function storeIdentity(id) {
    identity = id; save(ID_KEY, id);
    // compact copy in a first-party cookie (10 years) in case localStorage is cleared
    setCookie('hh_id', JSON.stringify({ n: (id.name || '').slice(0, 60), p: id.phone || '', a: (id.address || '').slice(0, 150) }), 3650);
  }
  if (identity) storeIdentity(identity); // refresh expiry

  /* ---------- event queue → POST /t/b ---------- */
  var queue = [], enabled = !!T.behaviorEndpoint;
  // pv = this page view; active = seconds the page has been open and visible (time on site)
  var summary = { max_scroll: 0, last_section: null, pv: uuid(), active: 0 };
  setInterval(function () { if (document.visibilityState === 'visible') summary.active++; }, 1000);
  function ev(type, name, data) {
    if (!enabled || !consentAllowed()) return;
    queue.push({ type: type, name: name == null ? null : String(name).slice(0, 150), data: data || null, t: Date.now() });
    if (queue.length >= 40) flush(false);
  }
  var sentActive = 0;
  function flush(beacon) {
    if (!enabled || !consentAllowed() || (!queue.length && !identityDirty && (summary.active === sentActive || (!beacon && summary.active - sentActive < 30)))) return;
    sentActive = summary.active;
    var body = { _token: csrf, visitor_id: vid, session_id: sess.id, events: queue.splice(0, 60), summary: summary };
    if (identityDirty && identity) { body.identity = { name: identity.name, phone: identity.phone, address: identity.address }; identityDirty = false; }
    sess.last = Date.now(); save(SESS_KEY, sess);
    var json = JSON.stringify(body);
    if (beacon && navigator.sendBeacon) {
      try { if (navigator.sendBeacon(T.behaviorEndpoint, new Blob([json], { type: 'application/json' }))) return; } catch (e) {}
    }
    try {
      fetch(T.behaviorEndpoint, {
        method: 'POST', credentials: 'same-origin', keepalive: true, body: json,
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }
      }).catch(function () {});
    } catch (e) {}
  }
  function meta(name, params) { if (window.HHMeta) try { window.HHMeta(name, params || {}); } catch (e) {} }
  var metaOnce = {};
  function metaFirst(key, name, params) { if (!metaOnce[key]) { metaOnce[key] = true; meta(name, params); } }

  /* ---------- custom video player (YouTube IFrame API + self-hosted) ---------- */
  var players = [];
  function watch(id, api, title) {
    // api: { time(), duration(), playing(), pause() }
    var st = { id: id, watched: 0, unreported: 0, last: 0, started: false, milestones: {}, api: api, timer: null };
    players.push(st);
    function take() { var w = st.unreported; st.unreported = 0; return w; }
    // every video event says which video, where in it, how far (%) and the seconds watched since the last event
    function info(extra, at) {
      var t = at == null ? (api.time() || 0) : at, dur = api.duration() || 0, o = { video: id, position: Math.round(t) };
      if (title) o.title = title;
      if (dur > 0) { o.duration = Math.round(dur); o.percent = Math.min(100, Math.round(t / dur * 100)); }
      for (var k in (extra || {})) o[k] = extra[k];
      return o;
    }
    function tick() {
      if (!api.playing()) return;
      st.watched++; st.unreported++;
      var t = api.time() || 0, dur = api.duration() || 0;
      if (st.last && Math.abs(t - (st.last + 1)) > 2.5) ev('video', 'seek', info({ from: Math.round(st.last) }, t));
      st.last = t;
      if (dur > 0) {
        var pct = t / dur * 100;
        [25, 50, 75, 95].forEach(function (m) {
          if (pct >= m && !st.milestones[m]) {
            st.milestones[m] = true;
            ev('video', 'milestone', info({ percent: m, watched: take() }, t));
            meta('VideoProgress', { video_id: id, percent: m });
          }
        });
      }
      if (st.unreported >= 15) ev('video', 'progress', info({ watched: take() }, t));
    }
    return {
      onPlay: function () {
        players.forEach(function (o) { if (o !== st && o.api.playing()) try { o.api.pause(); } catch (e) {} });
        ev('video', st.started ? 'resume' : 'play', info());
        st.started = true; st.last = api.time() || 0;
        if (!st.timer) st.timer = setInterval(tick, 1000);
      },
      onPause: function () { ev('video', 'pause', info({ watched: take() })); },
      onEnd: function () {
        if (!st.milestones[100]) { st.milestones[100] = true; meta('VideoProgress', { video_id: id, percent: 100 }); }
        ev('video', 'ended', info({ percent: 100, watched: take() }, api.duration() || 0));
      },
      flush: function () { if (st.unreported) ev('video', 'progress', info({ watched: take() })); }
    };
  }

  // YouTube: the iframe is created inside the click itself, so one tap starts the video
  // (browsers only allow autoplay with sound during the tap). The IFrame API then attaches
  // to that same iframe for watch-time tracking; it is warmed up in the background beforehand.
  var ytReady = null;
  function loadYouTubeApi() {
    if (ytReady) return ytReady;
    ytReady = new Promise(function (resolve, reject) {
      if (window.YT && window.YT.Player) return resolve(window.YT);
      var prev = window.onYouTubeIframeAPIReady;
      window.onYouTubeIframeAPIReady = function () { if (prev) prev(); resolve(window.YT); };
      var s = document.createElement('script'); s.src = 'https://www.youtube.com/iframe_api'; s.async = true;
      s.onerror = function () { ytReady = null; reject(new Error('blocked')); };
      document.head.appendChild(s);
    });
    return ytReady;
  }
  function warmYouTube() { loadYouTubeApi().catch(function () {}); }
  function startYouTube(btn) {
    var id = btn.getAttribute('data-yt'), title = btn.getAttribute('data-title') || '';
    // a <div> instead of the <button>, so the player inside stays fully clickable in every browser
    var box = document.createElement('div');
    box.className = btn.className + ' playing'; box.setAttribute('data-yt', id); if (title) box.setAttribute('data-title', title);
    var f = document.createElement('iframe');
    f.id = 'yt-' + id + '-' + Date.now();
    f.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(id) +
      '?autoplay=1&rel=0&playsinline=1&modestbranding=1&enablejsapi=1&origin=' + encodeURIComponent(location.origin);
    f.allow = 'accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; fullscreen';
    f.allowFullscreen = true; f.title = 'YouTube video';
    box.appendChild(f);
    btn.parentNode.replaceChild(box, btn);
    ev('video', 'open', title ? { video: id, title: title } : { video: id });

    loadYouTubeApi().then(function (YT) {
      var w = null, api, player = new YT.Player(f.id, {
        events: {
          onReady: function () { if (w && api.playing()) w.onPlay(); },
          onStateChange: function (e) {
            if (!w) return;
            if (e.data === YT.PlayerState.PLAYING) w.onPlay();
            else if (e.data === YT.PlayerState.PAUSED) w.onPause();
            else if (e.data === YT.PlayerState.ENDED) w.onEnd();
          }
        }
      });
      w = watch(id, api = {
        time: function () { try { return player.getCurrentTime() || 0; } catch (e) { return 0; } },
        duration: function () { try { return player.getDuration() || 0; } catch (e) { return 0; } },
        playing: function () { try { return player.getPlayerState() === YT.PlayerState.PLAYING; } catch (e) { return false; } },
        pause: function () { try { player.pauseVideo(); } catch (e) {} }
      }, title);
      box._hhw = w;
    }).catch(function () { /* API blocked: the video still plays, only watch time is not tracked */ });
  }
  // Warm up: when a video is near the screen, or the finger/mouse lands on one.
  (function () {
    var vids = document.querySelectorAll('.yt[data-yt]');
    if (!vids.length) return;
    document.addEventListener('pointerdown', function (e) { if (e.target.closest('.yt[data-yt]')) warmYouTube(); }, { passive: true });
    function later() { (window.requestIdleCallback || function (cb) { setTimeout(cb, 1500); })(warmYouTube, { timeout: 4000 }); }
    if (document.readyState === 'complete') later(); else window.addEventListener('load', later);
  })();
  function startSelfHosted(box) {
    var src = box.getAttribute('data-src'), id = box.getAttribute('data-video-id') || src.split('/').pop().replace(/\.[a-z0-9]+$/i, '').slice(0, 40);
    var v = document.createElement('video');
    v.src = src; v.controls = true; v.autoplay = true; v.playsInline = true; v.preload = 'metadata';
    box.classList.add('playing'); box.appendChild(v);
    var w = watch(id, {
      time: function () { return v.currentTime; }, duration: function () { return isFinite(v.duration) ? v.duration : 0; },
      playing: function () { return !v.paused && !v.ended; }, pause: function () { v.pause(); }
    }, box.getAttribute('data-title') || '');
    v.addEventListener('play', w.onPlay); v.addEventListener('pause', function () { if (!v.ended) w.onPause(); }); v.addEventListener('ended', w.onEnd);
    box._hhw = w;
    v.play && v.play().catch(function () {});
  }
  document.addEventListener('click', function (e) {
    var y = e.target.closest('.yt[data-yt]');
    if (y && !y.classList.contains('playing')) { e.preventDefault(); startYouTube(y); return; }
    var s = e.target.closest('.vplayer[data-src]');
    if (s && !s.classList.contains('playing')) { e.preventDefault(); startSelfHosted(s); }
  });

  /* public API (landing.js uses session() and identity()) */
  window.HHT = {
    visitorId: function () { return vid; },
    session: function () { return sess.id; },
    returning: function () { return returning; },
    identity: function () { return identity; },
    event: ev, flush: flush
  };

  /* ---------- everything else starts once the page (and landing.js) is ready ---------- */
  function init() {
    if (window.clarity) try { window.clarity('identify', vid, sess.id); window.clarity('set', 'visitor', returning ? 'returning' : 'new'); } catch (e) {}

    if (newSession) {
      ev('visit', null, { page: location.pathname, title: document.title.slice(0, 80), returning: returning, visit: sess.n });
      if (identity) identityDirty = true; // attach the known customer to this visit right away
      if (returning) metaFirst('ret', 'ReturningVisitor', { visits: sess.n });
    }

    /* identity from the order form: typed or autofilled */
    var form = document.getElementById('checkoutForm');
    if (form) {
      var fName = form.elements.name, fPhone = form.elements.phone, fAddr = form.elements.address;
      if (identity) { // returning customer: their details are already filled in
        if (fName && !fName.value && identity.name) fName.value = identity.name;
        if (fPhone && !fPhone.value && identity.phone) fPhone.value = identity.phone;
        if (fAddr && !fAddr.value && identity.address) fAddr.value = identity.address;
      }
      var started = false, idTimer = null;
      function capture() {
        var id = {
          name: (fName && fName.value.trim()) || '',
          phone: (fPhone && (normPhone(fPhone.value) || fPhone.value.trim())) || '',
          address: (fAddr && fAddr.value.trim()) || ''
        };
        if (!id.name && !id.phone && !id.address) return;
        var prev = identity || {};
        storeIdentity(id);
        if (id.name !== prev.name || id.phone !== prev.phone || id.address !== prev.address) {
          clearTimeout(idTimer);
          idTimer = setTimeout(function () {
            if (identity && (identity.name.length >= 2 || normPhone(identity.phone))) {
              identityDirty = true;
              ev('identify', null, { has_phone: !!normPhone(identity.phone) });
              flush(false);
            }
          }, 1200);
        }
      }
      form.addEventListener('input', function () {
        if (!started) { started = true; ev('form', 'start', null); }
        capture();
      });
      form.addEventListener('change', capture); // browser autofill
      form.addEventListener('submit', capture, true);
    }

    /* clicks on buttons and links */
    document.addEventListener('click', function (e) {
      var el = e.target.closest('a, button, [role="button"], summary');
      if (!el || el.closest('#lightbox')) return;
      var cta = el.getAttribute('data-order-cta');
      var label = el.getAttribute('data-track-label') || el.getAttribute('aria-label') || (el.textContent || '').replace(/\s+/g, ' ').trim();
      var href = el.getAttribute('href') || '';
      var sec = el.closest('[data-section]');
      ev('click', (label || el.id || el.tagName).slice(0, 80), {
        id: el.id || null, cta: cta || null, section: sec ? sec.getAttribute('data-section') : null,
        opens_form: !!(cta || el.hasAttribute('data-goto-form') || href === '#order'),
        href: href && href.charAt(0) !== '#' ? href.slice(0, 120) : null
      });
      if (cta) metaFirst('cta.' + cta, 'CTAClick', { button: cta });
    }, true);

    /* scroll depth */
    var marks = [25, 50, 75, 90, 100], hit = {}, ticking = false;
    function onScroll() {
      ticking = false;
      var doc = document.documentElement, h = Math.max(doc.scrollHeight, document.body.scrollHeight);
      var pct = h > 0 ? Math.min(100, Math.round((window.scrollY + window.innerHeight) / h * 100)) : 0;
      if (pct > summary.max_scroll) summary.max_scroll = pct;
      marks.forEach(function (m) { if (pct >= m && !hit[m]) { hit[m] = true; ev('scroll', m, { percent: m }); } });
    }
    window.addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(onScroll); } }, { passive: true });
    onScroll();

    /* sections: the most visible one is "current"; time is counted while the tab is visible */
    var secs = document.querySelectorAll('[data-section]'), ratios = {}, seen = {}, times = {}, reported = {}, current = null;
    if ('IntersectionObserver' in window && secs.length) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) { ratios[en.target.getAttribute('data-section')] = en.isIntersecting ? en.intersectionRect.height : 0; });
        var best = null, bestH = 0;
        Object.keys(ratios).forEach(function (k) { if (ratios[k] > bestH) { bestH = ratios[k]; best = k; } });
        if (best && best !== current) {
          current = best; summary.last_section = best;
          if (!seen[best]) { seen[best] = true; ev('section', best, null); meta('SectionView', { section: best }); }
        }
      }, { threshold: [0, 0.1, 0.25, 0.5, 0.75, 1] });
      secs.forEach(function (s) { io.observe(s); });
    }
    setInterval(function () { if (current && document.visibilityState === 'visible') times[current] = (times[current] || 0) + 1; }, 1000);

    /* leaving (tab hidden / closed): section times, video progress, summary */
    var openedAt = Date.now();
    function leaving() {
      var delta = {}, any = false;
      Object.keys(times).forEach(function (k) { var d = times[k] - (reported[k] || 0); if (d > 0) { delta[k] = d; reported[k] = times[k]; any = true; } });
      if (any) ev('section_time', null, delta);
      document.querySelectorAll('.yt, .vplayer').forEach(function (b) { if (b._hhw) b._hhw.flush(); });
      ev('leave', null, { max_scroll: summary.max_scroll, last_section: summary.last_section, duration: Math.round((Date.now() - openedAt) / 1000), active: summary.active });
      flush(true);
    }
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') leaving(); });
    window.addEventListener('pagehide', leaving);
    setInterval(function () { flush(false); }, 10000);
    setTimeout(function () { flush(false); }, 1500);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else setTimeout(init, 0);
})();
