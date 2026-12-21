/* ATCOM Booking Engine · provider portal (/portal). Plain JS; server text always goes in with textContent. */
(function () {
  'use strict';

  var C = window.ATC || {};
  var app = document.getElementById('atc-app');
  var side = document.getElementById('atc-side');
  var me = null;

  /* ---------- helpers (same as the control panel) ---------- */

  function h(tag, attrs) {
    var el = document.createElement(tag);
    attrs = attrs || {};
    Object.keys(attrs).forEach(function (k) {
      var v = attrs[k];
      if (v === null || v === undefined || v === false) return;
      if (k === 'class') el.className = v;
      else if (k === 'text') el.textContent = v;
      else if (k.indexOf('on') === 0 && typeof v === 'function') el.addEventListener(k.slice(2), v);
      else if (k === 'value') el.value = v;
      else if (k === 'checked' || k === 'selected' || k === 'disabled') el[k] = !!v;
      else el.setAttribute(k, v === true ? '' : v);
    });
    for (var i = 2; i < arguments.length; i++) add(el, arguments[i]);
    return el;
  }
  function add(el, child) {
    if (child === null || child === undefined || child === false) return;
    if (Array.isArray(child)) { child.forEach(function (c) { add(el, c); }); return; }
    el.appendChild(typeof child === 'string' || typeof child === 'number' ? document.createTextNode(String(child)) : child);
  }
  function clear(el) { while (el.firstChild) el.removeChild(el.firstChild); }

  function api(method, path, body, isForm) {
    var opts = { method: method === 'GET' ? 'GET' : 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce } };
    if (method !== 'GET' && method !== 'POST') opts.headers['X-HTTP-Method-Override'] = method;
    if (isForm) opts.body = body;
    else if (body !== undefined) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    // A request that hangs (weak mobile signal) must never leave a button stuck: give up after 30 s.
    var ctl = typeof AbortController === 'function' ? new AbortController() : null;
    if (ctl) opts.signal = ctl.signal;
    var timer = ctl ? setTimeout(function () { ctl.abort(); }, 30000) : null;
    return fetch(C.rest + path, opts).then(function (res) {
      if (timer) clearTimeout(timer);
      return res.json().catch(function () { return {}; }).then(function (data) {
        // Page left open for hours (phones keep tabs alive): the security token expired. Reload once to get a fresh one.
        if (res.status === 403 && data && data.code === 'rest_cookie_invalid_nonce') {
          var k = 'atc_nonce_reload';
          var last = 0; try { last = +sessionStorage.getItem(k) || 0; } catch (e) {}
          if (Date.now() - last > 60000) { try { sessionStorage.setItem(k, String(Date.now())); } catch (e) {} location.reload(); }
          throw new Error('Your session expired. The page is reloading: try again in a moment.');
        }
        if (!res.ok) throw new Error((data && data.message) || ('Error ' + res.status));
        return data;
      });
    }, function (err) {
      if (timer) clearTimeout(timer);
      throw new Error(err && err.name === 'AbortError' ? 'No answer from our server after 30 seconds. Check your internet and try again.' : 'Connection problem. Check your internet and try again.');
    });
  }
  // File upload with progress and a time limit, so a slow or blocked upload never looks frozen.
  function upload(path, fd, onPct) {
    return new Promise(function (resolve, reject) {
      var x = new XMLHttpRequest();
      x.open('POST', C.rest + path);
      x.withCredentials = true;
      x.setRequestHeader('X-WP-Nonce', C.nonce);
      x.timeout = 180000;
      if (x.upload && onPct) x.upload.onprogress = function (e) { if (e.lengthComputable) onPct(Math.min(99, Math.round(100 * e.loaded / e.total))); };
      x.onload = function () {
        var data = {}; try { data = JSON.parse(x.responseText); } catch (e) {}
        if (x.status >= 200 && x.status < 300) return resolve(data);
        reject(new Error((data && data.message) || (x.status === 413 ? 'The file is too big for our server. Files up to 10 MB, please.' : 'Upload failed (error ' + x.status + '). Try again, or email the file to ' + (C.support || 'us') + '.')));
      };
      x.onerror = function () { reject(new Error('The connection dropped during the upload. Check your internet and try again.')); };
      x.ontimeout = function () { reject(new Error('The upload took too long. Try a smaller file (a photo of the page works), or email it to ' + (C.support || 'us') + '.')); };
      x.send(fd);
    });
  }
  var toastTimer;
  function toast(msg, bad) {
    var t = document.getElementById('atc-toast');
    t.textContent = msg; t.className = 'show' + (bad ? ' bad' : '');
    clearTimeout(toastTimer); toastTimer = setTimeout(function () { t.className = ''; }, 3500);
  }
  function fail(e) { toast(e.message || String(e), true); }
  function field(label, input, help) {
    // The language picker holds buttons: a <label> around it would "click" the first chip's remove button.
    var tag = input && input.classList && input.classList.contains('lp') ? 'div' : 'label';
    return h(tag, { class: 'field' }, h('span', { text: label }), input, help ? h('small', { text: help }) : null);
  }
  /* Languages: a searchable pick list with removable chips. The element's .value is "English, Spanish". */
  var LANGS = ['English', 'Spanish', 'French', 'German', 'Italian', 'Portuguese', 'Dutch', 'Russian', 'Ukrainian', 'Polish', 'Czech', 'Slovak',
    'Hungarian', 'Romanian', 'Bulgarian', 'Serbian', 'Croatian', 'Slovenian', 'Albanian', 'Greek', 'Turkish', 'Arabic', 'Hebrew', 'Persian',
    'Urdu', 'Hindi', 'Bengali', 'Punjabi', 'Gujarati', 'Tamil', 'Telugu', 'Malayalam', 'Nepali', 'Sinhala', 'Swahili', 'Amharic', 'Somali',
    'Yoruba', 'Hausa', 'Zulu', 'Afrikaans', 'Chinese (Mandarin)', 'Cantonese', 'Japanese', 'Korean', 'Thai', 'Vietnamese', 'Khmer', 'Lao',
    'Burmese', 'Indonesian', 'Malay', 'Tagalog', 'Swedish', 'Norwegian', 'Danish', 'Finnish', 'Icelandic', 'Estonian', 'Latvian',
    'Lithuanian', 'Georgian', 'Armenian', 'Azerbaijani', 'Kazakh', 'Uzbek', 'Mongolian', 'Catalan', 'Basque', 'Galician', 'Maltese',
    'Irish', 'Welsh', 'Haitian Creole', 'Papiamento', 'Quechua', 'Maya', 'Sign language'];
  function langPicker(value) {
    var picked = String(value || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    var lc = function (s) { return s.toLowerCase(); };
    var chips = h('span', { class: 'lp-chips' });
    var input = h('input', { type: 'text', class: 'lp-in', placeholder: 'Search a language…', autocomplete: 'off', 'aria-label': 'Add a language' });
    var list = h('div', { class: 'lp-list', role: 'listbox' });
    var wrap = h('div', { class: 'lp' }, chips, input, list);
    list.hidden = true;
    function draw() {
      clear(chips);
      picked.forEach(function (l, i) {
        add(chips, h('span', { class: 'lp-chip' }, l, h('button', { type: 'button', 'aria-label': 'Remove ' + l, text: '×', onclick: function () { picked.splice(i, 1); draw(); } })));
      });
      input.placeholder = picked.length ? 'Add another…' : 'Search a language…';
    }
    function pick(l) {
      l = String(l).trim().replace(/,/g, '');
      if (l && picked.map(lc).indexOf(lc(l)) < 0 && picked.concat(l).join(', ').length <= 100) picked.push(l);
      input.value = ''; list.hidden = true; draw(); input.focus();
    }
    function show() {
      var q = lc(input.value.trim());
      var m = LANGS.filter(function (l) { return picked.map(lc).indexOf(lc(l)) < 0 && (!q || lc(l).indexOf(q) === 0 || lc(l).indexOf(' ' + q) > 0 || (q.length > 2 && lc(l).indexOf(q) >= 0)); }).slice(0, 8);
      clear(list);
      m.forEach(function (l) { add(list, h('button', { type: 'button', class: 'lp-opt', role: 'option', text: l, onmousedown: function (e) { e.preventDefault(); pick(l); } })); });
      if (!m.length && q) add(list, h('button', { type: 'button', class: 'lp-opt', text: 'Add “' + input.value.trim() + '”', onmousedown: function (e) { e.preventDefault(); pick(input.value); } }));
      list.hidden = !list.firstChild;
    }
    input.addEventListener('input', show);
    input.addEventListener('focus', show);
    input.addEventListener('blur', function () { list.hidden = true; });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ',') {
        e.preventDefault();
        var first = list.querySelector('.lp-opt');
        if (!list.hidden && first && input.value.trim()) first.dispatchEvent(new MouseEvent('mousedown'));
        else if (input.value.trim()) pick(input.value);
      } else if (e.key === 'Backspace' && !input.value && picked.length) { picked.pop(); draw(); }
      else if (e.key === 'Escape') list.hidden = true;
    });
    wrap.addEventListener('mousedown', function (e) { if (e.target === wrap || e.target === chips) { e.preventDefault(); input.focus(); } });
    Object.defineProperty(wrap, 'value', { get: function () { return picked.join(', '); } });
    draw();
    return wrap;
  }

  // After a save the page is redrawn in place: keep the provider where they were (no jump to the top).
  function saved(data, msg) {
    var y = window.scrollY;
    app.style.minHeight = app.offsetHeight + 'px';
    me = data; nav(); toast(msg || 'Saved.'); route();
    window.scrollTo(0, y);
    setTimeout(function () { app.style.minHeight = ''; }, 600);
  }

  /* ---------- routing ---------- */

  // The setup steps, in the order a new provider does them.
  var SETUP = [
    ['company', 'Company details'],
    ['vehicles', 'Vehicles'],
    ['coverage', 'Zones you serve'],
    ['prices', 'Prices'],
    ['payout', 'Payout details'],
    ['agreement', 'Agreement'],
    ['directory', 'Directory profile'],
    ['documents', 'Documents']
  ];
  var MORE = [
    ['airports', 'Your airports'],
    ['availability', 'Days off & blocked times'],
    ['surcharges', 'Night & holiday prices'],
    ['pricelist', 'Upload price list'],
    ['extras', 'Extras'],
    ['meeting', 'Meeting travelers'],
    ['drivers', 'Drivers'],
    ['tickets', 'Tickets'],
    ['api', 'API access'],
    ['account', 'Account']
  ];
  function stepIndex(key) { for (var i = 0; i < SETUP.length; i++) if (SETUP[i][0] === key) return i; return -1; }
  function nextTodo() {
    for (var i = 0; i < SETUP.length; i++) if (me.steps[SETUP[i][0]].state === 'todo') return SETUP[i][0];
    return null;
  }

  // What to do on each step, told before the provider does it.
  var GUIDE = {
    company: { why: 'Who you are: your company name, a WhatsApp number and the languages your drivers speak.',
      todo: ['Check your company name, your name and your email.', 'Add a mobile number with WhatsApp.', 'Pick the languages your drivers speak (optional, but travelers like to know).', 'Press Save.'] },
    vehicles: { why: 'The vehicle categories you sell at your airport, and the cars you drive them with.',
      todo: ['Tick each category you sell. Each card shows example models: your car must be similar and carry as many people.', 'Check the passengers, bags and free waiting time, then press Save.', 'Optional: further down, add your cars with photos for your directory profile.'] },
    coverage: { why: 'The areas where you pick up and drop off travelers. Each zone gets its own price.',
      todo: ['Type the name of an area (a town, a hotel zone) and press “Find on the map”. We draw it for you.', 'If the edge is not right, drag the white points. Then press “Save zone”. Do this for each area.', 'Not found? Press Circle or Square, move it over the area and set its size. You can switch shape at any time.'] },
    prices: { why: 'One price per zone and vehicle. Travelers can only book where there is a price.',
      todo: ['Click a box in the grid. Each row is a zone, each column a vehicle category.', 'Type the price the traveler pays, one way. We show what you get after our commission.', 'Press “Save price”, then the next box. Round trip prices are optional.'] },
    documents: { why: 'Your transport permit and your liability insurance. You can go live without them, but we ask for them to keep you live.',
      todo: ['Upload each document as a PDF or a photo, with its expiry date.', 'We check them within two working days.', 'Until we have them, we email you a reminder after 3, 7 and 14 days, then every two weeks. We also remind you 30 days before a document expires.'] },
    payout: { why: 'Where we send your money for each ride.',
      todo: ['Pick bank transfer, Wise or PayPal, the country of your account and your currency.', 'Type the account holder and the account details (CLABE, IBAN, or account number and SWIFT), then press Save.'] },
    agreement: { why: 'The rules between you and us: commission, payments, cancellations. You accepted it when you signed up.',
      todo: ['Nothing to do if it is green: you accepted it when you signed up.', 'When we publish a new version, read it here and accept it.'] },
    directory: { why: 'Your free company page in our directory, where travelers find transport companies by city.',
      todo: ['Add your logo and a short description of your company.', 'Add your website: it shows on your page once your site links to us. We check this automatically.', 'Press Save.'] }
  };

  function path() {
    var base = new URL(C.base).pathname;
    var p = location.pathname.indexOf(base) === 0 ? location.pathname.slice(base.length) : '';
    return p.replace(/^\/+|\/+$/g, '');
  }
  function go(p) { history.pushState({}, '', C.base + p + (p ? '/' : '')); route(); window.scrollTo(0, 0); }
  window.addEventListener('popstate', route);
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-go]');
    if (a) { e.preventDefault(); go(a.getAttribute('data-go')); }
  });

  function navLink(key, label, extra) {
    var cur = path();
    return h('a', { href: C.base + key + (key ? '/' : ''), 'data-go': key, 'data-nav': key || 'home', class: cur === key || (key && cur.indexOf(key + '/') === 0) ? 'on' : '' }, extra && extra.num ? h('span', { class: 'num', text: extra.num }) : null,
      h('span', { class: 'grow', text: label }),
      key === 'bookings' && me.to_confirm ? h('i', { class: 'count', text: String(me.to_confirm), 'aria-label': me.to_confirm + ' to confirm' }) : null,
      extra && extra.st ? h('i', { class: 'dot ' + extra.st.state, title: extra.st.label, 'aria-label': extra.st.label }) : null);
  }
  function nav() {
    clear(side);
    var live = me.provider.status === 'live';
    add(side, navLink('', live ? 'Overview' : 'Start here'));
    add(side, navLink('bookings', 'Bookings'));
    add(side, navLink('operations', 'Operations'));
    add(side, h('div', { class: 'side-h', 'data-nav': 'steps' }, h('span', { text: 'Set up, step by step' }),
      SETUP.map(function (v, i) { return navLink(v[0], v[1], { num: String(i + 1), st: me.steps[v[0]] }); })));
    add(side, h('div', { class: 'side-h' }, h('span', { text: 'More' })));
    MORE.forEach(function (v) {
      add(side, navLink(v[0], v[1] + (v[0] === 'airports' && me.airports.length > 1 ? ' (' + me.airports.length + ')' : '')));
    });
    add(side, h('button', { class: 'side-help', type: 'button', 'data-nav': 'help', onclick: function () { welcomeTour(); } }, h('span', { class: 'q', text: '?' }), 'Show me around'));
    // Also in the menu: on phones the header link is easy to miss.
    if (C.logout) add(side, h('a', { class: 'side-signout', href: C.logout, text: 'Sign out' }));
  }

  function route() {
    if (!me) return;
    nav();
    var p = path();
    clear(app);
    if (p.indexOf('bookings/') === 0) return viewTrip(p.split('/')[1]);
    if (p.indexOf('tickets/') === 0) return viewTicket(parseInt(p.split('/')[1], 10));
    var views = { '': viewSetup, company: viewCompany, vehicles: viewVehicles, coverage: viewCoverage, prices: viewPrices, meeting: viewMeeting, bookings: viewTrips, operations: viewOps,
       documents: viewDocuments, payout: viewPayout, agreement: viewAgreement, account: viewAccount, tickets: viewTickets, extras: viewExtras, directory: viewDirectory, pricelist: viewPriceList, airports: viewAirports, availability: viewAvailability, surcharges: viewSurcharges, api: viewApi, drivers: viewDrivers };
    var key = views[p] ? p : '';
    views[key]();
    if (stepIndex(key) >= 0) {
      var top = app.firstChild && app.firstChild.classList && app.firstChild.classList.contains('atc-head') ? app.firstChild.nextSibling : app.firstChild;
      app.insertBefore(stepBar(key), top);
    }
    if (stepIndex(key) >= 0) add(app, stepFooter(key));
    autoTour(key);
  }

  /* ---------- Step guide: where you are, what to do here, what comes next ---------- */

  function stepBar(key) {
    var i = stepIndex(key), st = me.steps[key], g = GUIDE[key];
    return h('section', { class: 'card pad stepbar', 'data-tour': 'stepbar' },
      h('div', { class: 'sb-top' },
        h('span', { class: 'sb-kicker', text: 'STEP ' + (i + 1) + ' OF ' + SETUP.length }),
        h('span', { class: 'chip ' + (st.state === 'done' ? 'green' : st.state === 'waiting' ? 'orange' : 'grey'), text: st.label }),
        h('span', { class: 'sb-dots', 'aria-hidden': 'true' }, SETUP.map(function (s, j) {
          return h('a', { href: C.base + s[0] + '/', 'data-go': s[0], tabindex: '-1', class: 'sb-dot ' + me.steps[s[0]].state + (j === i ? ' cur' : ''), title: (j + 1) + '. ' + s[1] });
        }))),
      h('p', { class: 'sb-why', text: g.why }),
      h('p', { class: 'label', text: 'What to do here' }),
      h('ol', { class: 'sb-todo' }, g.todo.map(function (t) { return h('li', { text: t }); })),
      h('div', { class: 'atc-actions' },
        h('button', { class: 'btn', type: 'button', onclick: function () { pageTour(key, true); } }, h('span', { class: 'q', text: '?' }), ' Show me how'),
        key === 'directory' && me.directory_url ? h('a', { class: 'btn dark', href: me.directory_url, target: '_blank', rel: 'noopener', text: 'See your live profile ↗' }) : null,
        nextBtn(key, false)));
  }
  function nextBtn(key, big) {
    var i = stepIndex(key), next = SETUP[i + 1];
    var done = me.steps[key].state !== 'todo';
    if (!next) return h('a', { class: 'btn' + (done ? ' dark' : ''), href: C.base, 'data-go': '', 'data-tour': big ? 'next' : null, text: 'Back to the start page →' });
    return h('a', { class: 'btn' + (done || big ? ' dark' : ''), href: C.base + next[0] + '/', 'data-go': next[0], 'data-tour': big ? 'next' : null,
      text: (done || big ? 'Next step: ' : 'Skip to step ' + (i + 2) + ': ') + next[1] + ' →' });
  }
  function stepFooter(key) {
    var i = stepIndex(key), prev = SETUP[i - 1];
    return h('div', { class: 'stepfoot' },
      prev ? h('a', { class: 'link', href: C.base + prev[0] + '/', 'data-go': prev[0], text: '← Step ' + i + ': ' + prev[1] }) : h('a', { class: 'link', href: C.base, 'data-go': '', text: '← Start page' }),
      h('span', { class: 'grow' }),
      h('span', { class: 'small atc-muted', text: me.steps[key].state === 'todo' ? 'When this step is done:' : 'This step is done.' }),
      nextBtn(key, true));
  }

  /* ---------- Guided tour: pop-ups that explain each part before the provider uses it ---------- */

  var tourEl = null, tourOff = null;
  function endTour() {
    if (tourEl) { tourEl.remove(); tourEl = null; }
    if (tourOff) { tourOff(); tourOff = null; }
  }
  function findEl(sel) {
    if (typeof sel === 'function') return sel();
    var list = (Array.isArray(sel) ? sel : [sel]).map(function (q) { return typeof q === 'string' ? document.querySelector(q) : q; })
      .filter(function (e) { return e && e.getClientRects().length; });
    return list.length ? list : null;
  }
  function runTour(steps, onEnd) {
    endTour();
    steps = steps.filter(function (s) { return !s.el || findEl(s.el); });
    if (!steps.length) { if (onEnd) onEnd(false); return; }
    var i = 0;
    var block = h('div', { class: 'tour-block' });
    var hole = h('div', { class: 'tour-hole' });
    var pop = h('div', { class: 'tour-pop', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'tour-t' });
    var wrap = h('div', { class: 'tour' }, block, hole, pop);
    document.body.appendChild(wrap);
    tourEl = wrap;
    function show() {
      var s = steps[i];
      var last = i === steps.length - 1;
      clear(pop);
      add(pop, [
        h('div', { class: 'tour-n' }, h('span', { text: s.kicker || (steps.length > 1 ? (i + 1) + ' of ' + steps.length : '') }),
          h('span', { class: 'tour-bar' }, steps.map(function (x, j) { return h('i', { class: j <= i ? 'on' : '' }); }))),
        h('h3', { id: 'tour-t', text: s.title }),
        h('p', { text: s.text }),
        s.list ? h('ol', { class: 'tour-list' }, s.list.map(function (t) { return h('li', { text: t }); })) : null,
        h('div', { class: 'tour-acts' },
          last ? null : h('button', { class: 'link', type: 'button', text: 'Skip', onclick: function () { finish(false); } }),
          h('span', { class: 'grow' }),
          i ? h('button', { class: 'btn', type: 'button', text: 'Back', onclick: function () { i--; show(); } }) : null,
          h('button', { class: 'btn dark', type: 'button', 'data-next': '1', text: last ? (s.done || 'Got it') : 'Next →', onclick: next }))
      ]);
      var t = s.el ? findEl(s.el) : null;
      if (t) {
        var r = box(t);
        if (r.top < 70 || r.bottom > window.innerHeight - 40) t[0].scrollIntoView({ block: r.height > window.innerHeight * 0.6 ? 'start' : 'center' });
      }
      place();
      var b = pop.querySelector('[data-next]'); if (b) b.focus({ preventScroll: true });
    }
    function box(list) {
      var r = { left: Infinity, top: Infinity, right: -Infinity, bottom: -Infinity };
      list.forEach(function (e) { var b = e.getBoundingClientRect(); r.left = Math.min(r.left, b.left); r.top = Math.min(r.top, b.top); r.right = Math.max(r.right, b.right); r.bottom = Math.max(r.bottom, b.bottom); });
      r.width = r.right - r.left; r.height = r.bottom - r.top;
      return r;
    }
    function place() {
      if (!tourEl) return;
      var s = steps[i], t = s.el ? findEl(s.el) : null;
      var vw = document.documentElement.clientWidth, vh = window.innerHeight, gap = 14, pad = 6;
      if (!t) {
        wrap.className = 'tour center';
        pop.style.left = Math.max(8, (vw - pop.offsetWidth) / 2) + 'px';
        pop.style.top = Math.max(8, (vh - pop.offsetHeight) / 2) + 'px';
        return;
      }
      wrap.className = 'tour';
      var r = box(t);
      var hr = { left: Math.max(4, r.left - pad), top: Math.max(4, r.top - pad), right: Math.min(vw - 4, r.right + pad), bottom: Math.min(vh - 4, r.bottom + pad) };
      hole.style.left = hr.left + 'px'; hole.style.top = hr.top + 'px';
      hole.style.width = Math.max(0, hr.right - hr.left) + 'px'; hole.style.height = Math.max(0, hr.bottom - hr.top) + 'px';
      var pw = pop.offsetWidth, ph = pop.offsetHeight, left, top;
      if (s.right && hr.right + gap + pw <= vw - 8) { left = hr.right + gap; top = Math.max(8, Math.min(vh - ph - 8, r.top - 10)); }
      else if (hr.bottom + gap + ph <= vh - 8) { top = hr.bottom + gap; left = r.left; }
      else if (hr.top - gap - ph >= 8) { top = hr.top - gap - ph; left = r.left; }
      else if (hr.right + gap + pw <= vw - 8) { left = hr.right + gap; top = Math.max(8, Math.min(vh - ph - 8, r.top)); }
      else if (hr.left - gap - pw >= 8) { left = hr.left - gap - pw; top = Math.max(8, Math.min(vh - ph - 8, r.top)); }
      else { top = vh - ph - 12; left = (vw - pw) / 2; }
      pop.style.left = Math.max(8, Math.min(vw - pw - 8, left)) + 'px';
      pop.style.top = Math.max(8, top) + 'px';
    }
    function next() { if (i < steps.length - 1) { i++; show(); } else finish(true); }
    function finish(done) { endTour(); if (onEnd) onEnd(done); }
    function onKey(e) {
      if (e.key === 'Escape') finish(false);
      else if (e.key === 'ArrowRight' && e.target.tagName !== 'INPUT') next();
      else if (e.key === 'ArrowLeft' && i && e.target.tagName !== 'INPUT') { i--; show(); }
    }
    var onMove = function () { window.requestAnimationFrame(place); };
    window.addEventListener('resize', onMove);
    window.addEventListener('scroll', onMove, true);
    document.addEventListener('keydown', onKey);
    tourOff = function () { window.removeEventListener('resize', onMove); window.removeEventListener('scroll', onMove, true); document.removeEventListener('keydown', onKey); };
    show();
  }
  function seen(key) {
    if (!me.tour || Array.isArray(me.tour)) me.tour = {};
    me.tour[key] = 1;
    api('POST', '/tour', { key: key }).catch(function () {});
  }
  // Waits for a page part to appear (maps and price grids load after the page).
  function whenReady(sel, cb, ms) {
    var t0 = Date.now();
    (function poll() {
      if (findEl(sel)) return cb();
      if (Date.now() - t0 > (ms || 5000)) return cb();
      setTimeout(poll, 150);
    })();
  }

  function welcomeTour() {
    var p = me.provider, first = nextTodo();
    var steps = [
      { title: 'Welcome, ' + p.name + '!', text: 'We will take you through your setup, one step at a time. Here is the plan before you start. It takes about 20 minutes, and you can stop and come back whenever you like.' },
      { right: true, el: '[data-nav=steps]', title: 'Your 8 steps, in order', text: 'Do them from top to bottom. The dot next to each step turns green when it is done, orange while we review it.' },
      { right: true, el: '[data-nav=company]', title: 'Step 1 · Company details', text: GUIDE.company.why },
      { right: true, el: '[data-nav=vehicles]', title: 'Step 2 · Vehicles', text: GUIDE.vehicles.why },
      { right: true, el: '[data-nav=coverage]', title: 'Step 3 · Zones you serve', text: 'The areas you drive to, drawn on a map. You do not have to draw: type the name of a place and we draw it for you.' },
      { right: true, el: '[data-nav=prices]', title: 'Step 4 · Prices', text: GUIDE.prices.why },
      { right: true, el: '[data-nav=pricelist]', title: 'Shortcut for steps 2 to 4', text: 'Already have a price list in Excel, CSV or Google Sheets? Upload it here: we match your vehicles, draw your zones and fill in your prices. You check everything before it is saved.' },
      { right: true, el: ['[data-nav=payout]', '[data-nav=agreement]'], title: 'Steps 5 and 6 · Payout and agreement', text: 'You go live as soon as steps 1 to 4 are done. Then tell us where to pay you (we hold your payments until you do). The agreement you already accepted when you signed up.' },
      { right: true, el: '[data-nav=directory]', title: 'Step 7 · Directory profile', text: GUIDE.directory.why },
      { right: true, el: '[data-nav=documents]', title: 'Step 8 · Documents', text: 'Last, your permit and insurance. You can sell without them at first, but we ask for them to keep you live.' },
      { right: true, el: '[data-nav=airports]', title: 'More than one airport?', text: 'Add every airport you pick up from here. Each airport has its own vehicles, zones and prices.' },
      { right: true, el: '[data-nav=help]', title: 'Lost? Click here', text: 'This tour comes back whenever you click “Show me around”. Each step also has a “Show me how” button that explains that page.' },
      { title: first ? 'Ready? Start with step ' + (stepIndex(first) + 1) : 'You have done every step', text: first ? 'Next: ' + SETUP[stepIndex(first)][1] + '. ' + GUIDE[first].why : 'You are set up. You can still change anything here.', done: first ? 'Start step ' + (stepIndex(first) + 1) + ' →' : 'Done' }
    ];
    runTour(steps, function (done) {
      seen('welcome');
      if (done && first) go(first);
    });
  }

  function pageTour(key, force) {
    var make = TOURS[key];
    if (!make) return;
    var steps = make();
    if (!steps.length) return;
    whenReady(steps[0].el || 'body', function () {
      if (path() !== (key || '') && !(key === '' && path() === '')) return; // the provider moved on
      runTour(steps, function () { seen(key || 'home'); });
    }, force ? 1500 : 6000);
  }

  function autoTour(key) {
    if (tourEl || !me) return;
    var t = me.tour || {};
    if (!t.welcome) { setTimeout(function () { if (!tourEl && path() === key) welcomeTour(); }, 400); return; }
    if (TOURS[key] && !t[key || 'home']) setTimeout(function () { if (!tourEl && path() === key) pageTour(key, false); }, 500);
  }

  var TOURS = {
    company: function () { return [
      { el: '#atc-app form', title: 'Your company details', text: 'Travelers see your company name on their booking. We use your phone and email to reach you about rides.' },
      { el: '#atc-app form button[type=submit]', title: 'Save', text: 'Press Save when it is right. You can change it later.' },
      { el: '[data-tour=next]', title: 'Then the next step', text: 'This button takes you to step 2: your vehicles.' }
    ]; },
    vehicles: function () { return [
      { el: '[data-tour=airportbar]', title: 'The airport you are setting up', text: 'Vehicles, zones and prices are per airport. If you serve more airports, add them here later.' },
      { el: '#atc-app .vt-grid', title: 'Tick what you sell', text: 'Each card is one of our vehicle categories. Tick the ones you sell. Your car can be another model, but it must be similar and carry as many people.' },
      { el: '#atc-app .svc.vt', title: 'Check the numbers, then Save', text: 'When you tick a category it opens: check the passengers, bags and minutes of free waiting at the airport, then press Save.' },
      { el: '[data-tour=cars]', title: 'Your cars and photos (optional)', text: 'Add the cars you really drive, with photos. The photos show on your directory profile. You can skip this and go live without it.' },
      { el: '[data-tour=next]', title: 'Next: your zones', text: 'When your categories and cars are in, go to step 3.' }
    ]; },
    coverage: function () { return [
      { el: '[data-tour=find]', title: 'Start here: find an area by name', text: 'Type a town or area you drive to, like “Playa del Carmen” or “Hotel Zone”, and press “Find on the map”. We draw it for you.' },
      { el: '#atc-app .atc-map', title: 'The map', text: 'The area appears in orange. Drag the white points to move its edge, then press “Save zone”. Your saved zones are green.' },
      { el: '[data-tour=drawhand]', title: 'Or draw it yourself', text: 'Not found? Put a circle or a square on the map, move it over the area and set its size. You can switch shape at any time.' },
      { el: '[data-tour=ourzones]', title: 'Zones we already drew', text: 'Outlined in black on the map. Tick the ones you serve, then press “Save the zones I ticked”.' },
      { el: '[data-tour=nearby]', title: 'Zones near your airport', text: 'We drew these for a nearby airport. Press “Use this zone” to add one to your zones here, without drawing.' },
      { el: '[data-tour=next]', title: 'Next: your prices', text: 'Once you have your zones, go to step 4 and give each one a price.' }
    ]; },
    prices: function () { return [
      { el: '#atc-app .pe-grid', title: 'Your price grid', text: 'Each row is one of your zones, each column a vehicle category you sell. Empty boxes say “Add price”: travelers cannot book there yet.' },
      { el: '#atc-app .pe-edit', title: 'Type the price here', text: 'Click a box, then type the price the traveler pays, one way, in US dollars, per vehicle. We show what you get after our commission. Press “Save price”.' },
      { el: '#atc-app .pe-pills', title: 'Round trip (optional)', text: 'Switch to Round trip to add a round trip price. Without one, a round trip costs two one-way prices.' },
      { el: '[data-tour=missing]', title: 'What is still missing', text: 'This list shows the boxes still empty. The step turns green when every zone has a price for every vehicle.' },
      { el: '[data-tour=next]', title: 'Next: payout details', text: 'Then tell us where to pay you in step 5.' }
    ]; },
    pricelist: function () { return [
      { el: '#atc-app .pe-up', title: 'Upload your file', text: 'Pick your Excel or CSV file, or paste from Google Sheets. One row per place and a column per vehicle works best.' },
      { title: 'Then check what we found', text: 'We show how we read your vehicles, places and prices. Confirm each vehicle match and each place before saving. New places become zones you can reshape on the Zones page.' }
    ]; },
    documents: function () { return [
      { el: '#atc-app section.card', title: 'One box per document', text: 'Pick the file (PDF or photo), set the expiry date and press Upload. Do the same for each document.' },
      { el: '[data-tour=next]', title: 'That was the last step', text: 'We check your documents within two working days and remind you before they expire.' }
    ]; },
    payout: function () { return [
      { el: '#atc-app form', title: 'Where we pay you', text: 'Choose bank transfer, Wise or PayPal, the country of your account and your currency, type the details, and press Save. Only the last digits show afterwards.' },
      { el: '[data-tour=next]', title: 'Next: the agreement', text: 'You accepted it when you signed up: just have a look.' }
    ]; },
    agreement: function () { return [
      { el: '#atc-app .agreement', title: 'Your agreement', text: 'The key points first, then the full text. You accepted it when you signed up; we only ask again when we publish a new version.' }
    ]; },
    directory: function () { return [
      { el: '#atc-app .stack', title: 'Your free directory page', text: 'Add your logo, a short description and your website. Travelers find your page when they look for transport in your city.' },
      { el: '#atc-app .dir-bl', title: 'Your website link', text: 'Your website shows on your page when your site links to us. Copy the code into your site, then press “Check now”.' }
    ]; },
    airports: function () { return [
      { el: '[data-tour=aplist]', title: 'Your airports', text: 'Every airport you serve, with how far its setup is: vehicles, zones and prices. Open one to work on it.' },
      { el: '[data-tour=apadd]', title: 'Add an airport', text: 'Type the city or the airport code and pick it from the list. Then set up its vehicles, zones and prices, like for your first airport.' }
    ]; }
  };

  function head(title, sub) {
    return h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: title }), sub ? h('p', { class: 'atc-muted', text: sub }) : null));
  }

  /* ---------- Bookings ---------- */

  function money(c) { return 'USD ' + (c / 100).toFixed(c % 100 ? 2 : 0); }
  function kv(label, value) {
    return h('div', null, h('div', { class: 'small atc-muted strong', text: label }), h('div', { class: 'strong kv-v' }, value === null || value === undefined || value === '' ? '–' : value));
  }
  var tripFilter = 'upcoming';

  function viewTrips() {
    add(app, head('Bookings', 'Every ride you operate. Confirm each new booking within 2 hours. Times are the airport’s local time.'));
    var pills = h('div', { class: 'pe-pills', role: 'group', 'aria-label': 'Show' });
    var csv = h('button', { type: 'button', class: 'btn', text: 'Download CSV' });
    var body = h('div', null, h('p', { class: 'atc-muted', text: 'Loading…' }));
    add(app, [h('div', { class: 'atc-actions', style: 'justify-content:space-between' }, pills, csv), h('section', { class: 'card' }, body)]);
    function load() {
      api('GET', '/bookings?filter=' + tripFilter).then(function (d) {
        tripFilter = d.filter;
        clear(pills);
        d.filters.forEach(function (f) {
          add(pills, h('button', { type: 'button', class: 'pe-pill' + (f.key === d.filter ? ' on' : ''), 'aria-pressed': f.key === d.filter ? 'true' : 'false', onclick: function () { tripFilter = f.key; load(); } },
            f.label + ' ', h('span', { class: 'small', text: '(' + f.count + ')' })));
        });
        clear(body);
        if (!d.rows.length) { add(body, h('p', { class: 'atc-muted pad-x', style: 'padding:18px', text: 'No bookings in this view.' })); return; }
        add(body, h('div', { class: 'scroll' }, h('table', null,
          h('thead', null, h('tr', null, ['Pickup', 'Reservation', 'Flight', 'Route', 'Vehicle', 'Passengers', 'Status', ''].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
          h('tbody', null, d.rows.map(function (r) {
            var ack = r.needs_ack ? h('button', { type: 'button', class: 'btn dark', text: 'Confirm', onclick: function (e) {
              e.target.disabled = true;
              api('POST', '/bookings/' + r.number + '/ack').then(function () { toast('Confirmed. The traveler is counting on you.'); refreshMe(); load(); }).catch(function (x) { e.target.disabled = false; fail(x); });
            } }) : null;
            return h('tr', null,
              h('td', null, h('div', { class: 'strong', text: r.time }), h('div', { class: 'small atc-muted', text: r.day })),
              h('td', null, h('a', { class: 'strong', href: C.base + 'bookings/' + r.number + '/', 'data-go': 'bookings/' + r.number, text: r.number }), h('div', { class: 'small atc-muted', text: r.direction }),
                r.needs_ack ? h('button', { type: 'button', class: 'btn dark only-phone', text: 'Confirm', onclick: function (e) { ack.click(); e.target.disabled = true; setTimeout(function () { e.target.disabled = false; }, 4000); } }) : null),
              h('td', { text: r.flight || '–' }),
              h('td', null, h('div', { text: r.from }), h('div', { class: 'small atc-muted', text: '→ ' + r.to })),
              h('td', { text: r.vehicle }),
              h('td', { text: r.pax + (r.bags ? ' · ' + r.bags + ' bags' : '') }),
              h('td', null, h('span', { class: 'chip ' + r.tone, text: r.status })),
              h('td', null, h('div', { class: 'atc-actions', style: 'flex-wrap:nowrap' }, ack, h('a', { class: 'btn', href: C.base + 'bookings/' + r.number + '/', 'data-go': 'bookings/' + r.number, text: 'Open' }))));
          })))));
      }).catch(fail);
    }
    csv.addEventListener('click', function () {
      csv.disabled = true;
      api('GET', '/bookings?all=1&filter=' + tripFilter).then(function (d) {
        var cols = [['date', 'Date'], ['time', 'Time'], ['number', 'Reservation'], ['direction', 'Direction'], ['flight', 'Flight'], ['from', 'From'], ['to', 'To'], ['vehicle', 'Vehicle'], ['pax', 'Passengers'], ['bags', 'Suitcases'], ['traveler', 'Traveler'], ['status', 'Status'], ['amount', 'You get paid (USD)']];
        var q = function (v) { v = String(v === null || v === undefined ? '' : v); return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
        var lines = [cols.map(function (c) { return c[1]; }).join(',')].concat(d.rows.map(function (r) {
          return cols.map(function (c) { return q(c[0] === 'amount' ? (r.amount / 100).toFixed(2) : r[c[0]]); }).join(',');
        }));
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['﻿' + lines.join('\n')], { type: 'text/csv' }));
        a.download = 'bookings-' + tripFilter + '.csv'; document.body.appendChild(a); a.click(); a.remove();
      }).catch(fail).then(function () { csv.disabled = false; });
    });
    load();
  }

  /* ---------- Operations: one day of rides, give each a driver and a unit ---------- */

  var opsDate = '';
  function viewOps() {
    add(app, head('Operations', 'Every ride of the day, in the airport’s local time. Pick the driver and the unit for each ride: it saves right away and the traveler sees who is coming. Drivers and units you add are kept for next time.'));
    var dateIn = h('input', { type: 'date', 'aria-label': 'Day', style: 'width:auto' });
    var find = h('input', { type: 'search', placeholder: 'Find a traveler, hotel or reference', 'aria-label': 'Find', style: 'max-width:260px' });
    var onlyFree = h('label', { class: 'small' }, h('input', { type: 'checkbox' }), ' Only rides without a driver');
    var sum = h('div', { class: 'atc-actions', style: 'gap:8px;align-items:center' });
    var addBox = h('div');
    var body = h('section', { class: 'card' }, h('p', { class: 'atc-muted', style: 'padding:18px', text: 'Loading…' }));
    var d = null;
    function btn(t, fn) { return h('button', { type: 'button', class: 'btn', text: t, onclick: fn }); }
    add(app, [h('div', { class: 'atc-actions', style: 'flex-wrap:wrap;gap:8px' },
      btn('◀', function () { if (d) { opsDate = d.prev; load(); } }), btn('Today', function () { opsDate = ''; load(); }),
      btn('Tomorrow', function () { opsDate = 'tomorrow'; load(); }), dateIn, btn('▶', function () { if (d) { opsDate = d.next; load(); } }), find, onlyFree), sum, addBox, body]);
    dateIn.onchange = function () { if (dateIn.value) { opsDate = dateIn.value; load(); } };
    var ft; find.oninput = function () { clearTimeout(ft); ft = setTimeout(draw, 200); };
    onlyFree.querySelector('input').onchange = draw;
    var STATUS = { 'new': ['red', 'To confirm'], seen: ['red', 'To confirm'], accepted: ['green', 'Confirmed'], completed: ['grey', 'Done'], cancelled: ['grey', 'Cancelled'] };

    function load() {
      api('GET', '/operations?date=' + encodeURIComponent(opsDate)).then(function (x) { d = x; opsDate = d.date; dateIn.value = d.date; draw(); }).catch(fail);
    }
    function save(r, driver, unit, row) {
      return api('POST', '/legs/' + r.leg_id + '/assign', { driver_id: driver || '', vehicle_id: unit || '' }).then(function () {
        r.driver_id = +driver || 0; r.vehicle_id = +unit || 0; if (r.status === 'new' || r.status === 'seen') r.status = 'accepted';
        if (row) row.classList.add('ops-saved');
        toast('Saved for ' + r.time + ' · ' + r.traveler + '.'); refreshMe(); drawSum();
      }).catch(fail);
    }
    // The pickers: saved drivers / units, plus "Add a new one…" which opens a small form and keeps it.
    function driverSel(r, row) {
      var s = h('select', { 'aria-label': 'Driver for ' + r.traveler, class: r.driver_id ? '' : 'ops-empty' },
        h('option', { value: '', text: 'Choose a driver' }),
        d.drivers.map(function (x) { return h('option', { value: x.id, selected: x.id === r.driver_id, text: x.name }); }),
        h('option', { value: 'new', text: '+ Add a new driver…' }));
      s.onchange = function () {
        if (s.value === 'new') { s.value = r.driver_id || ''; newDriver(r); return; }
        s.className = s.value ? '' : 'ops-empty'; save(r, s.value, r.vehicle_id, row);
      };
      return s;
    }
    function unitSel(r, row) {
      var s = h('select', { 'aria-label': 'Unit for ' + r.traveler, class: r.vehicle_id ? '' : 'ops-empty' },
        h('option', { value: '', text: 'Choose a unit' }),
        d.vehicles.map(function (x) { return h('option', { value: x.id, selected: x.id === r.vehicle_id, text: x.label + (x.type ? ' (' + x.type + ')' : '') }); }),
        h('option', { value: 'new', text: '+ Add a new unit…' }));
      s.onchange = function () {
        if (s.value === 'new') { s.value = r.vehicle_id || ''; newUnit(r); return; }
        s.className = s.value ? '' : 'ops-empty'; save(r, r.driver_id, s.value, row);
      };
      return s;
    }
    function form(title, fields, okText, ok) {
      clear(addBox);
      var err = h('p', { class: 'small', style: 'color:#b91c1c;margin:0' });
      var go = h('button', { type: 'button', class: 'btn dark', text: okText });
      go.onclick = function () { go.disabled = true; err.textContent = ''; ok().catch(function (e) { err.textContent = e.message || String(e); go.disabled = false; }); };
      add(addBox, h('section', { class: 'card pad', style: 'gap:10px;border:2px solid #f59e0b' }, h('strong', { text: title }), h('div', { class: 'grid2' }, fields), err,
        h('div', { class: 'atc-actions' }, go, h('button', { type: 'button', class: 'link', text: 'Cancel', onclick: function () { clear(addBox); } }))));
      var first = addBox.querySelector('input'); if (first) first.focus();
      addBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    function newDriver(r) {
      var n = h('input', { type: 'text', placeholder: 'Driver’s name' }), p = h('input', { type: 'tel', placeholder: 'Mobile (optional)' });
      form('New driver for ' + r.time + ' · ' + r.traveler, [field('Name', n), field('Mobile', p)], 'Save driver and assign', function () {
        return api('POST', '/drivers', { name: n.value, phone: p.value }).then(function (res) {
          d.drivers = res.drivers.map(function (x) { return { id: x.id, name: x.name, phone: x.phone }; });
          clear(addBox); return save(r, res.id, r.vehicle_id).then(draw);
        });
      });
    }
    function newUnit(r) {
      var n = h('input', { type: 'text', placeholder: 'e.g. CT 501 or Toyota Hiace' }), p = h('input', { type: 'text', placeholder: 'Plate (optional)' });
      var t = h('select', null, d.vehicle_types.map(function (x) { return h('option', { value: x.id, selected: x.name === r.vehicle, text: x.name }); }));
      form('New unit for ' + r.time + ' · ' + r.traveler, [field('Unit number or model', n), field('Plate', p), field('Category', t)], 'Save unit and assign', function () {
        return api('POST', '/units', { name: n.value, plate: p.value, vehicle_type_id: t.value }).then(function (res) {
          d.vehicles = res.vehicles; clear(addBox); return save(r, r.driver_id, res.id).then(draw);
        });
      });
    }
    function drawSum() {
      var rows = d.rows.filter(function (r) { return r.status !== 'cancelled'; });
      var free = rows.filter(function (r) { return !r.driver_id; }).length;
      var noUnit = rows.filter(function (r) { return !r.vehicle_id; }).length;
      var toConfirm = rows.filter(function (r) { return r.status === 'new' || r.status === 'seen'; }).length;
      clear(sum);
      add(sum, [h('strong', { text: d.label + (d.date === d.today ? ' (today)' : '') }),
        h('span', { class: 'chip blue', text: rows.length + ' ride' + (rows.length === 1 ? '' : 's') }),
        h('span', { class: 'chip blue', text: d.totals.pax + ' pax' }),
        toConfirm ? h('span', { class: 'chip red', text: toConfirm + ' to confirm' }) : null,
        free ? h('span', { class: 'chip orange', text: free + ' without driver' }) : h('span', { class: 'chip green', text: 'Every ride has a driver' }),
        noUnit ? h('span', { class: 'chip orange', text: noUnit + ' without unit' }) : null,
        h('span', { class: 'small atc-muted', text: 'You get ' + money(d.totals.net) })]);
    }
    function draw() {
      if (!d) return;
      drawSum();
      var q = find.value.trim().toLowerCase(), only = onlyFree.querySelector('input').checked;
      var rows = d.rows.filter(function (r) {
        if (only && (r.driver_id || r.status === 'cancelled')) return false;
        return !q || [r.number, r.traveler, r.from, r.to, r.flight, r.phone].join(' ').toLowerCase().indexOf(q) >= 0;
      });
      clear(body);
      if (!rows.length) { add(body, h('p', { class: 'atc-muted', style: 'padding:18px', text: d.rows.length ? 'No ride matches.' : 'No rides on this day.' })); return; }
      add(body, h('div', { class: 'scroll' }, h('table', { class: 'ops-p' },
        h('thead', null, h('tr', null, ['Time', 'Ride', 'From', 'Traveler', 'Pax', 'To', 'Notes', 'Driver', 'Unit', 'Status', 'Reservation'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
        h('tbody', null, rows.map(function (r) {
          var s = STATUS[r.status] || ['grey', r.status];
          var flight = r.flight ? h('div', { class: 'ops-p-fl', text: '✈ ' + r.flight + (r.flight_at ? (r.kind === 'Departure' ? ' · departs ' : ' · lands ') + r.flight_at : '') }) : null;
          var notes = [r.notes, r.extras.length ? 'Extras: ' + r.extras.join(', ') : ''].filter(Boolean).join(' · ');
          var clip = function (t) { var c = h('div', { class: 'ops-p-clip', title: t, text: t }); c.onclick = function () { c.classList.toggle('open'); }; return c; };
          var tr = h('tr', { class: 'st-' + r.status });
          add(tr, [
            h('td', null, h('strong', { class: 'ops-p-time', text: r.time })),
            h('td', null, h('strong', { text: r.kind }), h('div', { class: 'small atc-muted', text: r.trip + (r.vehicle ? ' · ' + r.vehicle : '') })),
            h('td', { class: 'ops-p-place' }, r.kind !== 'Departure' ? flight : null, clip(r.from)),
            h('td', null, h('strong', { text: r.traveler }), r.phone ? h('div', { class: 'small' }, h('a', { href: 'tel:' + r.phone.replace(/[^+\d]/g, ''), text: r.phone })) : null),
            h('td', { text: r.pax + (r.children ? ' (' + r.children + ' ch)' : '') + (r.bags ? ' · ' + r.bags + ' bags' : '') }),
            h('td', { class: 'ops-p-place' }, r.kind === 'Departure' ? flight : null, clip(r.to)),
            h('td', { class: 'ops-p-notes small' }, notes ? clip(notes) : h('span', { class: 'atc-muted', text: '–' }),
              r.flags.length ? h('div', { class: 'ops-p-flags' }, r.flags.map(function (f) { return h('span', { class: 'chip ' + f.tone, text: f.text }); })) : null),
            h('td', null, r.status === 'cancelled' || r.status === 'completed' ? h('span', { text: r.driver || '–' }) : driverSel(r, tr)),
            h('td', null, r.status === 'cancelled' || r.status === 'completed' ? h('span', { text: r.unit || '–' }) : unitSel(r, tr)),
            h('td', null, h('span', { class: 'chip ' + s[0], text: s[1] })),
            h('td', null, h('a', { class: 'strong', href: C.base + 'bookings/' + r.number + '/', target: '_blank', rel: 'noopener', text: r.number }))]);
          return tr;
        })))));
    }
    load();
  }

  function refreshMe() { api('GET', '/me').then(function (d) { me = d; nav(); }).catch(function () {}); }

  function viewTrip(number) {
    add(app, h('p', { class: 'atc-muted', text: 'Loading…' }));
    api('GET', '/bookings/' + encodeURIComponent(number)).then(function draw(b) {
      clear(app);
      var t = b.traveler;
      var digits = (t.phone || '').replace(/\D/g, '');
      add(app, [
        h('a', { class: 'back', href: C.base + 'bookings/', 'data-go': 'bookings', text: '← Bookings' }),
        h('div', { class: 'atc-head' }, h('div', null,
          h('div', { class: 'atc-actions' }, h('h1', { text: b.number }), b.rides.length === 1 ? h('span', { class: 'chip ' + b.rides[0].tone, text: b.rides[0].status }) : null),
          h('p', { class: 'atc-muted', text: 'Received ' + b.received }))),
      ]);
      var cols = h('div', { class: 'pe-split' });
      var left = h('div', { class: 'pe-left' }), right = h('div', { class: 'bk-side' });
      add(cols, [left, right]); add(app, cols);

      b.rides.forEach(function (r) {
        var leg = r.leg;
        function act(path, body, msg) { return api('POST', '/legs/' + leg + '/' + path, body || {}).then(function (nb) { if (msg) toast(msg); refreshMe(); if (nb && nb.rides) draw(nb); else viewTrip(number); }); }
        var card = h('section', { class: 'card pad' });
        add(card, [
          h('div', { class: 'atc-actions', style: 'justify-content:space-between' },
            h('h2', { text: r.direction + ' · ' + r.when }),
            h('span', { class: 'chip ' + r.tone, text: r.status })),
          h('p', { class: 'atc-muted', style: 'margin:0', text: r.vehicle + ', private · You get paid ' + money(r.amount) })
        ]);
        // 1. Confirm.
        if (r.leg_status === 'new' && b.status === 'confirmed') {
          add(card, h('div', { class: 'card warn pad', style: 'gap:8px' },
            h('strong', { text: 'New booking: please confirm you got it' }),
            h('span', { class: 'small atc-muted', text: 'Received ' + b.received + '. We remind you after 2 hours and alert our team.' }),
            h('div', null, h('button', { type: 'button', class: 'btn dark', text: 'Confirm booking', onclick: function (e) { e.target.disabled = true; act('ack', {}, 'Confirmed.').catch(function (x) { e.target.disabled = false; fail(x); }); } }))));
        } else if (r.acknowledged) {
          add(card, h('p', { class: 'small atc-muted', style: 'margin:0', text: 'Confirmed ' + r.acknowledged + '.' }));
        }
        // 2. Service code.
        if (r.leg_status === 'completed') {
          add(card, h('div', { class: 'card ok pad', style: 'gap:4px' }, h('strong', { text: r.completed_how === 'code' ? 'Trip completed with the service code' : r.completed_how === 'legacy' ? 'Trip completed (booked and paid on the old site)' : r.completed_how === 'auto' ? 'Trip completed (no code, 24 h after pickup)' : 'Trip marked completed without code' }),
            h('span', { class: 'small atc-muted', text: 'Recorded ' + r.completed + '. ' + money(r.amount) + ' goes into your next payout.' })));
        } else if (r.leg_status === 'no_show') {
          add(card, h('div', { class: 'card warn pad' }, h('strong', { text: 'No-show reported ' + r.completed }), h('span', { class: 'small atc-muted', text: 'Our team checks it before the payout.' })));
        } else if (r.can_code) {
          var codeIn = h('input', { type: 'text', inputmode: 'text', autocomplete: 'off', maxlength: 8, placeholder: 'Code', 'aria-label': 'Service code', style: 'max-width:140px;text-transform:uppercase;font-size:18px;font-weight:800;letter-spacing:.1em' });
          var codeErr = h('p', { class: 'small err', role: 'alert', hidden: true });
          var codeBtn = h('button', { type: 'submit', class: 'btn dark', text: 'Check code' });
          add(card, h('form', { class: 'card pad', style: 'gap:10px', onsubmit: function (e) {
            e.preventDefault(); codeErr.hidden = true; codeBtn.disabled = true;
            act('code', { code: codeIn.value }, 'Trip completed.').catch(function (x) { codeErr.textContent = x.message; codeErr.hidden = false; codeBtn.disabled = false; codeIn.select(); });
          } },
            h('strong', { text: 'Service code' }),
            h('span', { class: 'small atc-muted', text: 'At pickup, ask the traveler for the code on their voucher and type it here. It completes the trip and is your proof that the service was given. ' + b.tries + ' tries left.' }),
            h('div', { class: 'atc-actions' }, codeIn, codeBtn), codeErr,
            r.can_noshow ? h('div', { class: 'atc-actions' },
              h('button', { type: 'button', class: 'btn', text: 'Mark completed without code', onclick: function (e) { e.target.disabled = true; act('complete', {}, 'Marked completed.').catch(function (x) { e.target.disabled = false; fail(x); }); } })) : null,
            h('span', { class: 'small atc-muted', text: 'No code? The trip completes on its own 24 hours after pickup unless you report a no-show.' })));
        } else if (r.leg_status === 'new' || r.leg_status === 'accepted') {
          add(card, h('p', { class: 'small atc-muted', style: 'margin:0', text: 'The service code box opens 12 hours before pickup.' }));
        }
        // 3. No-show and hand back.
        if (r.can_noshow) {
          var note = h('textarea', { rows: 3, placeholder: 'How long the driver waited, where, and whether you reached the traveler' });
          var nsBox = h('div', { class: 'card pad', hidden: true, style: 'gap:8px' }, h('strong', { text: 'Report a no-show' }), note,
            h('div', null, h('button', { type: 'button', class: 'btn danger', text: 'Report no-show', onclick: function (e) { e.target.disabled = true; act('noshow', { note: note.value }, 'No-show reported. Our team will check it.').catch(function (x) { e.target.disabled = false; fail(x); }); } })));
          add(card, [h('div', null, h('button', { type: 'button', class: 'link danger', text: 'Traveler didn’t show up', onclick: function () { nsBox.hidden = !nsBox.hidden; } })), nsBox]);
        }
        if (r.can_release) {
          var why = h('textarea', { rows: 2, placeholder: 'Why (optional): no vehicle free, date clash…' });
          var relBox = h('div', { class: 'card pad', hidden: true, style: 'gap:8px' }, h('strong', { text: 'Hand back this ride?' }), h('span', { class: 'small atc-muted', text: 'Our team gives it to another provider. You won’t be paid for it. Too many hand-backs lower your place in results.' }), why,
            h('div', null, h('button', { type: 'button', class: 'btn danger', text: 'Hand back', onclick: function (e) { e.target.disabled = true; api('POST', '/legs/' + leg + '/release', { reason: why.value }).then(function () { toast('Handed back. Our team will reassign it.'); refreshMe(); go('bookings'); }).catch(function (x) { e.target.disabled = false; fail(x); }); } })));
          add(card, [h('div', null, h('button', { type: 'button', class: 'link', text: 'Hand back this ride', onclick: function () { relBox.hidden = !relBox.hidden; } })), relBox]);
        } else if (r.leg_status === 'accepted' || r.leg_status === 'new') {
          add(card, h('p', { class: 'small atc-muted', text: 'Problem with this ride? Write to us at hello@airporttransportation.com or WhatsApp +1 786 943 8732.' }));
        }
        if (r.can_decline) {
          var whyD = h('textarea', { rows: 2, placeholder: 'Why (optional): no driver free, too short notice…' });
          var decBox = h('div', { class: 'card pad', hidden: true, style: 'gap:8px' }, h('strong', { text: 'Can’t do this last-minute ride?' }),
            h('span', { class: 'small atc-muted', text: 'You haven’t confirmed it and pickup is less than 2 hours away, so there is no penalty. Our team is alerted at once and gives it to another provider. You won’t be paid for it.' }), whyD,
            h('div', null, h('button', { type: 'button', class: 'btn danger', text: 'Can’t do it', onclick: function (e) { e.target.disabled = true; api('POST', '/legs/' + leg + '/decline', { reason: whyD.value }).then(function () { toast('Done. Our team is reassigning it now.'); refreshMe(); go('bookings'); }).catch(function (x) { e.target.disabled = false; fail(x); }); } })));
          add(card, [h('div', null, h('button', { type: 'button', class: 'btn danger', text: 'Can’t do it', onclick: function () { decBox.hidden = !decBox.hidden; } })), decBox]);
        }
        // Trip facts.
        add(card, h('div', { class: 'kv' },
          kv('Flight', [r.flight, r.flight_time ? (r.direction === 'Arrival' ? 'lands ' : 'departs ') + r.flight_time : null].filter(Boolean).join(' · ')),
          kv('Pickup', r.from), kv('Drop-off', r.to),
          kv('Passengers', t.adults + (t.adults === 1 ? ' adult' : ' adults') + (t.children ? ', ' + t.children + (t.children === 1 ? ' child' : ' children') : '')),
          kv('Luggage', r.bags + ' suitcases, ' + r.carry_ons + ' carry-ons'),
          b.hotel_name ? kv('Hotel booking under', b.hotel_name) : null));
        // Driver and vehicle.
        if (r.leg_status === 'new' || r.leg_status === 'accepted') {
          var dSel = h('select', { 'aria-label': 'Driver' }, h('option', { value: '', text: 'Choose a driver' }), b.drivers.map(function (d) { return h('option', { value: d.id, selected: d.id === r.driver_id, text: d.name + (d.languages ? ' · ' + d.languages : '') }); }));
          var vSel = h('select', { 'aria-label': 'Vehicle' }, h('option', { value: '', text: 'Choose a vehicle' }), b.vehicles.map(function (v) { return h('option', { value: v.id, selected: v.id === r.vehicle_id, text: v.make_model + (v.year ? ' ' + v.year : '') + (v.plate ? ' · ' + v.plate : '') }); }));
          var dn = h('input', { type: 'text', placeholder: 'Name' }), dp = h('input', { type: 'tel', placeholder: 'Mobile' }), dl = h('input', { type: 'text', placeholder: 'Languages, e.g. Spanish, English' });
          var addBox = h('div', { class: 'grid2', hidden: true }, dn, dp, dl, h('button', { type: 'button', class: 'btn', text: 'Add driver', onclick: function () {
            api('POST', '/drivers', { name: dn.value, phone: dp.value, languages: dl.value }).then(function (res) {
              clear(dSel); add(dSel, [h('option', { value: '', text: 'Choose a driver' })].concat(res.drivers.map(function (d) { return h('option', { value: d.id, selected: d.id === res.id, text: d.name + (d.languages ? ' · ' + d.languages : '') }); })));
              addBox.hidden = true; toast('Driver added.');
            }).catch(fail);
          } }));
          add(card, h('div', { class: 'card pad', style: 'gap:10px' }, h('strong', { text: 'Driver and vehicle' }),
            h('div', { class: 'grid2' }, field('Driver', dSel), field('Vehicle', vSel)),
            h('div', { class: 'atc-actions' },
              h('button', { type: 'button', class: 'btn dark', text: 'Save', onclick: function (e) { e.target.disabled = true; act('assign', { driver_id: dSel.value, vehicle_id: vSel.value }, 'Saved.').catch(function (x) { e.target.disabled = false; fail(x); }); } }),
              h('button', { type: 'button', class: 'link', text: '+ Add a driver', onclick: function () { addBox.hidden = !addBox.hidden; } })),
            addBox));
        }
        add(left, card);
      });
      add(left, reportBox(number));

      add(right, h('section', { class: 'card pad' },
        h('h2', { text: 'Traveler' }),
        h('div', { class: 'kv', style: 'grid-template-columns:1fr' }, kv('Name', t.name), kv('Mobile', t.phone + (t.whatsapp ? ' · WhatsApp' : ''))),
        digits ? h('div', { class: 'atc-actions' },
          h('a', { class: 'btn', href: 'tel:+' + digits, text: 'Call' }),
          t.whatsapp ? h('a', { class: 'btn', href: 'https://wa.me/' + digits, target: '_blank', rel: 'noopener', text: 'WhatsApp' }) : null) : null));
      if (b.extras && b.extras.length) add(right, h('section', { class: 'card pad warn' }, h('h2', { text: 'Extras to bring' }), h('ul', { style: 'margin:0;padding-left:18px' }, b.extras.map(function (x) { return h('li', null, h('strong', { text: x.label }), h('span', { class: 'small atc-muted', text: ' · you get ' + money(x.provider) })); }))));
      if (b.notes) add(right, h('section', { class: 'card pad' }, h('h2', { text: 'Note from the traveler' }), h('p', { class: 'prewrap', style: 'margin:0', text: b.notes })));
    }).catch(function (e) { clear(app); add(app, [h('a', { class: 'back', href: C.base + 'bookings/', 'data-go': 'bookings', text: '← Bookings' }), h('p', { class: 'chip red', text: e.message })]); });
  }

  /* ---------- Meeting travelers ---------- */

  function viewMeeting(airportId) {
    clear(app);
    add(app, head('Meeting travelers', 'How your travelers find your driver at the airport. It shows on their confirmation. If you leave it, they see our general steps for the airport.'));
    var body = h('div', { style: 'display:flex;flex-direction:column;gap:18px' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    add(app, body);
    api('GET', '/meeting' + (airportId ? '?airport_id=' + airportId : '')).then(function (d) {
      clear(body);
      if (!d.airports.length) { add(body, h('p', { class: 'atc-muted', text: 'Add a vehicle at an airport first.' })); return; }
      if (d.airports.length > 1) {
        add(body, field('Airport', h('select', { onchange: function () { viewMeeting(parseInt(this.value, 10)); } },
          d.airports.map(function (a) { return h('option', { value: a.id, selected: a.id === d.airport_id, text: a.label }); }))));
      }
      var own = d.mine.length > 0;
      add(body, h('section', { class: 'card pad' },
        h('h2', { text: own ? 'Your steps' : 'Write your own steps' }),
        h('p', { class: 'small atc-muted', text: own ? 'Your travelers at this airport see these steps.' : 'Your travelers see our steps below for now. Start from them and change what is different for you: where your driver waits, what the sign looks like, which exit to use.' }),
        window.ATCMeeting.editor({
          sets: d.mine, startFrom: d.ours, saveLabel: 'Save my steps',
          removeLabel: 'Use the airport’s steps instead',
          onRemove: own ? function () { api('POST', '/meeting', { airport_id: d.airport_id, sets: [] }).then(function () { toast('Your travelers now see the airport’s steps.'); viewMeeting(d.airport_id); }).catch(fail); } : null,
          onSave: function (sets) { return api('POST', '/meeting', { airport_id: d.airport_id, sets: sets }).then(function (r) { toast('Saved. Your travelers see these steps.'); return r; }).catch(function (e) { fail(e); throw e; }); }
        })));
      if (own) add(body, h('section', { class: 'card pad' }, h('h2', { text: 'The airport’s steps (ours)' }), window.ATCMeeting.preview(d.ours)));
    }).catch(fail);
  }

  /* ---------- Setup (home) ---------- */


  /* ---------- Booking alerts: browser push on this device ---------- */

  function alertsCard(who) {
    var card = h('section', { class: 'card pad alerts-card' });
    var ua = navigator.userAgent || '';
    var ios = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    var supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    function b64(s) { s = s.replace(/-/g, '+').replace(/_/g, '/'); var r = atob(s + '==='.slice((s.length + 3) % 4)); var o = new Uint8Array(r.length); for (var i = 0; i < r.length; i++) o[i] = r.charCodeAt(i); return o; }
    function device() { return (ios ? 'iPhone/iPad' : /Android/.test(ua) ? 'Android' : /Mac/.test(ua) ? 'Mac' : /Windows/.test(ua) ? 'Windows' : 'Browser') + (standalone ? ' app' : ''); }
    function reg() { return navigator.serviceWorker.register('/atc-sw.js', { scope: '/' }); }
    var intro = who === 'team'
      ? 'Get new bookings, last-minute bookings and provider problems on this phone or computer, instantly.'
      : 'Get every new booking, reminder and change on this phone or computer, instantly, even when the portal is closed.';
    var result = h('div', { class: 'small', role: 'status' });
    function testResult(r) {
      var devs = r.devices || [];
      var okd = devs.filter(function (d) { return d.ok; }).map(function (d) { return d.device || 'device'; });
      var lines = [];
      lines.push(okd.length ? 'Alert sent to ' + okd.join(', ') + '. It should appear in a few seconds.' : 'No device took the alert. Press “Turn off on this device”, then turn alerts on again.');
      if (r.email) lines.push('Test email sent to ' + r.email + '. Check spam if you don’t see it.');
      if (okd.length) lines.push('Nothing on screen? Check that your computer or phone lets the browser show notifications (Windows: Settings → System → Notifications → your browser on; Mac: System Settings → Notifications), that Do Not Disturb / Focus is off, and that the browser is open.');
      clear(result); add(result, lines.map(function (t) { return h('p', { text: t }); }));
      toast(lines[0], !okd.length);
    }
    function draw(state) {
      clear(card);
      add(card, h('div', { class: 'row-flat' }, h('h2', { text: '🔔 Booking alerts on this device' }),
        state === 'on' ? h('span', { class: 'chip green', text: 'On' }) : state === 'blocked' ? h('span', { class: 'chip red', text: 'Blocked' }) : h('span', { class: 'chip grey', text: 'Off' })));
      add(card, h('p', { class: 'small atc-muted', text: intro + ' Email keeps coming too.' }));
      if (state === 'ios-install') {
        add(card, h('ol', { class: 'small' },
          h('li', null, 'In Safari, tap the Share button (the square with an arrow).'),
          h('li', null, 'Tap “Add to Home Screen”, then “Add”.'),
          h('li', null, 'Open Airport Transportation from the new icon on your home screen and come back here to turn alerts on.')));
        return;
      }
      if (state === 'unsupported') { add(card, h('p', { class: 'small', text: 'This browser can’t show alerts. Use Chrome, Edge, Firefox or Safari, or the home-screen app on iPhone.' })); return; }
      if (state === 'blocked') { add(card, h('p', { class: 'small', text: 'Notifications are blocked for this site. Allow them in your browser’s site settings (the lock or tune icon next to the address), then reload this page.' })); return; }
      if (state === 'on') {
        add(card, h('div', { class: 'atc-actions' },
          h('button', { type: 'button', class: 'btn', text: 'Send a test alert', onclick: function (e) { e.target.disabled = true; api('POST', '/push/test').then(function (r) { testResult(r); }).catch(fail).then(function () { e.target.disabled = false; }); } }),
          h('button', { type: 'button', class: 'link', text: 'Turn off on this device', onclick: function () {
            reg().then(function (r) { return r.pushManager.getSubscription(); }).then(function (s) {
              if (!s) return; var ep = s.endpoint; return s.unsubscribe().then(function () { return api('POST', '/push/unsubscribe', { endpoint: ep }); });
            }).then(function () { toast('Alerts are off on this device.'); draw('off'); }).catch(fail);
          } })));
        clear(result); add(card, result);
        return;
      }
      add(card, h('div', { class: 'atc-actions' }, h('button', { type: 'button', class: 'btn dark', text: 'Turn on booking alerts', onclick: function (e) {
        var btn = e.target; btn.disabled = true;
        Notification.requestPermission().then(function (perm) {
          if (perm !== 'granted') { draw(perm === 'denied' ? 'blocked' : 'off'); throw null; }
          return Promise.all([reg(), api('GET', '/push')]);
        }).then(function (x) {
          var r = x[0], key = x[1].key;
          return navigator.serviceWorker.ready.then(function () { return r.pushManager.getSubscription(); }).then(function (s) {
            return s || r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64(key) });
          });
        }).then(function (s) {
          var j = s.toJSON();
          return api('POST', '/push/subscribe', { endpoint: j.endpoint, keys: j.keys, device: device() });
        }).then(function () { return api('POST', '/push/test'); }).then(function () {
          toast('Alerts are on. We sent you a test.'); draw('on');
        }).catch(function (x) { btn.disabled = false; if (x) fail(x); });
      } })));
    }
    if (ios && !standalone) draw('ios-install');
    else if (!supported) draw('unsupported');
    else if (Notification.permission === 'denied') draw('blocked');
    else {
      draw('off');
      navigator.serviceWorker.getRegistration('/').then(function (r) { return r && r.pushManager.getSubscription(); })
        .then(function (s) {
          if (s && Notification.permission === 'granted') {
            draw('on');
            // Keep the server copy in step with this browser (it may have been dropped or belong to another login).
            var j = s.toJSON(); api('POST', '/push/subscribe', { endpoint: j.endpoint, keys: j.keys, device: device() }).catch(function () {});
          }
        }).catch(function () {});
    }
    return card;
  }

  function viewSetup() {
    var p = me.provider, s = me.steps;
    var keys = SETUP.map(function (x) { return x[0]; }).concat(['approval']);
    var done = keys.filter(function (k) { return s[k].state === 'done'; }).length;
    var first = nextTodo();
    var live = p.status === 'live';
    add(app, head(first && !done ? 'Welcome, ' + p.name : p.name, live ? 'You are live: travelers can book you.' : 'You go live as soon as steps 1 to 4 are green. ' + done + ' of ' + keys.length + ' done.'));
    if (live) add(app, alertsCard('provider'));
    if (first) {
      var i = stepIndex(first);
      add(app, h('section', { class: 'card pad nextcard', 'data-tour': 'nextcard' },
        h('div', { class: 'sb-kicker', text: done ? 'YOUR NEXT STEP · ' + (i + 1) + ' OF ' + SETUP.length : 'START HERE · STEP 1 OF ' + SETUP.length }),
        h('h2', { text: SETUP[i][1] }),
        h('p', { text: GUIDE[first].why }),
        h('div', { class: 'atc-actions' },
          h('a', { class: 'btn dark', href: C.base + first + '/', 'data-go': first, text: (done ? 'Continue with step ' : 'Start step ') + (i + 1) + ' →' }),
          h('button', { class: 'btn', type: 'button', onclick: welcomeTour }, h('span', { class: 'q', text: '?' }), ' Show me around'))));
    } else {
      add(app, h('section', { class: 'card pad nextcard done' }, h('h2', { text: live ? 'All set' : 'Almost there' }),
        h('p', { text: live ? 'Keep your prices and documents up to date. New bookings show under Bookings.' : 'Accept the latest Provider Agreement to go live.' })));
    }
    add(app, h('ol', { class: 'steps', 'aria-label': 'Setup steps', 'data-tour': 'steps' }, keys.map(function (k, j) {
      var st = s[k];
      var link = k === 'approval' ? null : k;
      var inner = [h('span', { class: 'st', text: (j + 1) + ' · ' + st.label.toUpperCase() }), h('span', { class: 'nm', text: st.name })];
      return h('li', { class: 'step ' + st.state + (k === first ? ' cur' : '') }, link ? h('a', { href: C.base + link + '/', 'data-go': link }, inner) : h('div', null, inner));
    })));
    if (s.vehicles.state !== 'done' || s.prices.state !== 'done') {
      add(app, h('section', { class: 'card pad', 'data-tour': 'pricelist', style: 'border-color:var(--orange)' },
        h('h2', { text: 'Shortcut: have a price list?' }),
        h('p', { class: 'atc-muted', text: 'Upload your price list (Excel, CSV or Google Sheets) and we do steps 2 to 4 for you: we match your vehicles to our categories, draw a zone for each place near ' + (me.airport ? me.airport.city : 'your airport') + ', and fill in your prices. You check everything before it is saved.' }),
        h('div', { class: 'atc-actions' }, h('a', { class: 'btn', href: C.base + 'pricelist/', 'data-go': 'pricelist', text: 'Upload my price list' }), h('span', { class: 'small atc-muted', text: 'No list? Go step by step.' }))));
    }
    if (me.airports.length > 1) {
      add(app, h('section', { class: 'card pad' }, h('div', { class: 'row-flat' }, h('h2', { text: 'Your airports' }), h('a', { class: 'link', href: C.base + 'airports/', 'data-go': 'airports', text: 'Manage →' })),
        airportTable(true)));
    }
    if (me.directory_url) {
      add(app, h('section', { class: 'card pad row-flat' }, h('div', null, h('h2', { text: 'Your directory profile' }), h('p', { class: 'small atc-muted', style: 'margin:4px 0 0', text: 'Your public company page, where travelers find you by city.' })),
        h('div', { class: 'atc-actions' }, h('a', { class: 'btn', href: C.base + 'directory/', 'data-go': 'directory', text: 'Edit' }), h('a', { class: 'btn dark', href: me.directory_url, target: '_blank', rel: 'noopener', text: 'See it live ↗' }))));
    }
    add(app, h('p', { class: 'small atc-muted', text: 'Questions? Write to ' + C.support + '.' }));
  }

  /* ---------- Airports ---------- */

  function airportLabel(a) { return a ? (a.iata ? a.city + ' (' + a.iata + ')' : a.name) : 'your airport'; }

  // The airport the provider is working on, with a switch when it serves several.
  function airportBar() {
    var list = me.airports;
    var cur = me.airport;
    var ctl;
    if (list.length > 1) {
      ctl = h('select', { 'aria-label': 'Airport you are working on', onchange: function () {
        api('POST', '/airport', { airport_id: +ctl.value }).then(function (d) { saved(d, 'Now working on ' + airportLabel(d.airport) + '.'); }).catch(fail);
      } }, list.map(function (a) { return h('option', { value: a.id, selected: cur && a.id == cur.id, text: a.label + (a.home ? ' · main airport' : '') }); }));
    } else {
      ctl = h('strong', { text: airportLabel(cur) });
    }
    return h('div', { class: 'ap-bar', 'data-tour': 'airportbar' },
      h('span', { class: 'ap-k', text: 'Airport' }), ctl,
      h('span', { class: 'small atc-muted grow', text: list.length > 1 ? 'Vehicles, zones and prices are set per airport.' : '' }),
      h('a', { class: 'link', href: C.base + 'airports/', 'data-go': 'airports', text: '+ Add another airport' }));
  }

  function openAirport(a, where) {
    var to = where;
    if (!to) to = !a.vehicles ? 'vehicles' : (!a.zones ? 'coverage' : 'prices');
    if (me.airport && me.airport.id == a.id) { go(to); return; }
    api('POST', '/airport', { airport_id: a.id }).then(function (d) { me = d; go(to); }).catch(fail);
  }

  function airportTable(compact) {
    var chip = function (ok, text) { return h('span', { class: 'chip ' + (ok ? 'green' : 'grey'), text: (ok ? '✓ ' : '') + text }); };
    return h('div', { class: 'ap-list' }, me.airports.map(function (a) {
      var pr = a.prices;
      return h('div', { class: 'ap-row' + (me.airport && me.airport.id == a.id ? ' cur' : '') },
        h('div', { class: 'ap-name' }, h('strong', { text: a.name }), h('span', { class: 'small atc-muted', text: (a.iata || '') + (a.home ? ' · main airport' : '') })),
        h('div', { class: 'ap-chips' },
          h('button', { class: 'chipbtn', type: 'button', onclick: function () { openAirport(a, 'vehicles'); } }, chip(a.vehicles > 0, a.vehicles ? a.vehicles + ' vehicle categor' + (a.vehicles === 1 ? 'y' : 'ies') : 'Vehicles to do')),
          h('button', { class: 'chipbtn', type: 'button', onclick: function () { openAirport(a, 'coverage'); } }, chip(a.zones > 0, a.zones ? a.zones + ' zone' + (a.zones === 1 ? '' : 's') : 'Zones to do')),
          h('button', { class: 'chipbtn', type: 'button', onclick: function () { openAirport(a, 'prices'); } }, chip(pr.total > 0 && !pr.missing, pr.total ? 'Prices ' + (pr.total - pr.missing) + ' / ' + pr.total : 'Prices to do'))),
        compact ? null : h('div', { class: 'atc-actions' },
          h('button', { class: 'btn dark', type: 'button', text: 'Open', onclick: function () { openAirport(a); } }),
          a.home ? null : h('button', { class: 'link danger', type: 'button', text: 'Stop serving', onclick: function () {
            if (!window.confirm('Stop serving ' + a.name + '? Travelers will no longer find you there. Your zones and prices are kept.')) return;
            api('DELETE', '/airports/' + a.id).then(function (d) { saved(d, 'You no longer serve ' + a.name + '.'); }).catch(fail);
          } })));
    }));
  }

  /* ---------- Days off & blocked times: no new bookings with pickup inside these periods ---------- */

  function viewAvailability() {
    var box = h('div', { class: 'list' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    var tzNote = h('small', { class: 'atc-muted' });
    var cats = [];
    me.services.forEach(function (sv) {
      if (sv.status !== 'paused' && !cats.some(function (c) { return c[0] === +sv.vehicle_type_id; })) cats.push([+sv.vehicle_type_id, sv.vehicle_type]);
    });
    var today = new Date().toISOString().slice(0, 10);
    var f = {
      sd: h('input', { type: 'date', min: today, value: today }), st: h('input', { type: 'time', value: '00:00' }),
      ed: h('input', { type: 'date', min: today, value: today }), et: h('input', { type: 'time', value: '23:59' }),
      cat: h('select', null, h('option', { value: 0, text: 'All my vehicle categories' }), cats.map(function (c) { return h('option', { value: c[0], text: c[1] + ' only' }); })),
      note: h('input', { type: 'text', maxlength: 190, placeholder: 'Optional, only you see it: wedding, cars booked elsewhere…' })
    };
    f.sd.addEventListener('change', function () { if (f.ed.value < f.sd.value) f.ed.value = f.sd.value; f.ed.min = f.sd.value; });
    function draw(d) {
      tzNote.textContent = 'Times are in your main airport’s time (' + d.timezone.replace(/_/g, ' ') + ').';
      clear(box);
      if (!d.blocks.length) { add(box, h('p', { class: 'atc-muted', text: 'Nothing blocked. Travelers can book you at any time that meets your minimum notice.' })); return; }
      d.blocks.forEach(function (b) {
        add(box, h('div', { class: 'row' },
          h('div', null, h('strong', { text: b.from + ' → ' + b.to }), ' ', b.now ? h('span', { class: 'chip orange', text: 'Blocked now' }) : null,
            h('div', { class: 'small atc-muted', text: b.category + (b.note ? ' · ' + b.note : '') })),
          h('button', { type: 'button', class: 'link danger', text: 'Remove', onclick: function (e) { e.target.disabled = true; api('DELETE', '/blocks/' + b.id).then(function (r) { draw(r); toast('Removed. You can be booked again for that time.'); }).catch(function (x) { e.target.disabled = false; fail(x); }); } })));
      });
    }
    var btn = h('button', { class: 'btn dark', type: 'submit', text: 'Block this time' });
    add(app, [
      head('Days off & blocked times', 'Block the dates and hours when you can’t take new rides: days off, or cars already committed elsewhere.'),
      h('form', { class: 'card pad', onsubmit: function (e) {
        e.preventDefault(); btn.disabled = true;
        api('POST', '/blocks', { start_date: f.sd.value, start_time: f.st.value, end_date: f.ed.value, end_time: f.et.value, vehicle_type_id: f.cat.value, note: f.note.value })
          .then(function (r) { draw(r); toast('Blocked. Travelers can’t book you for pickups in that time.'); f.note.value = ''; }).catch(fail).then(function () { btn.disabled = false; });
      } },
        h('h2', { text: 'Block a period' }),
        h('div', { class: 'grid2' },
          field('From (date)', f.sd), field('From (time)', f.st),
          field('To (date)', f.ed), field('To (time)', f.et),
          field('Which vehicles', f.cat), field('Note', f.note)),
        tzNote,
        h('p', { class: 'small atc-muted', text: 'Bookings you already have are not affected. To stop selling a category for a long time, untick it in Vehicles instead.' }),
        h('div', { class: 'atc-actions' }, btn)),
      h('section', { class: 'card pad' }, h('h2', { text: 'Coming up' }), box)
    ]);
    api('GET', '/blocks').then(draw).catch(fail);
  }

  /* ---------- Night & holiday prices: rules on top of the price list ---------- */

  /* API access: keys for the company's own systems (booking software, dispatch, website). */
  /* ---------- Drivers: details and the driver app ---------- */

  function viewDrivers() {
    var list = h('div', { class: 'list' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    function draw(drivers) {
      clear(list);
      if (!drivers.length) { add(list, h('p', { class: 'atc-muted', text: 'No drivers yet. Add your first one below.' })); return; }
      drivers.forEach(function (d) {
        var n = h('input', { type: 'text', value: d.name, 'aria-label': 'Name' });
        var p = h('input', { type: 'tel', value: d.phone || '', placeholder: 'Mobile', 'aria-label': 'Mobile' });
        var e = h('input', { type: 'email', value: d.email || '', placeholder: 'Email (for the app)', 'aria-label': 'Email' });
        var l = h('input', { type: 'text', value: d.languages || '', placeholder: 'Languages', 'aria-label': 'Languages' });
        var state = d.app ? h('span', { class: 'chip green', text: 'Uses the app' })
          : d.invited ? h('span', { class: 'chip orange', text: 'Invited ' + d.invited.slice(0, 10) })
          : h('span', { class: 'chip grey', text: 'Not in the app' });
        var invite = h('button', { type: 'button', class: 'btn' + (d.app ? '' : ' dark'), text: d.app || d.invited ? 'Send a new sign-in link' : 'Invite to the app', onclick: function () {
          if (!e.value) { toast('Add the driver’s email first: the sign-in link goes there.', true); e.focus(); return; }
          invite.disabled = true;
          api('POST', '/drivers/' + d.id + '/invite', { email: e.value }).then(function (r) { toast('Sign-in link sent to ' + r.email + '.'); draw(r.drivers); })
            .catch(function (x) { invite.disabled = false; fail(x); });
        } });
        add(list, h('div', { class: 'card pad', style: 'gap:10px;margin-bottom:12px' },
          h('div', { class: 'row-flat' }, h('strong', { text: d.name }), state),
          h('div', { class: 'grid2' }, field('Name', n), field('Mobile', p), field('Email', e), field('Languages', l)),
          h('div', { class: 'atc-actions' },
            h('button', { type: 'button', class: 'btn', text: 'Save', onclick: function (ev) {
              ev.target.disabled = true;
              api('PUT', '/drivers/' + d.id, { name: n.value, phone: p.value, email: e.value, languages: l.value }).then(function (r) { toast('Driver saved.'); draw(r.drivers); })
                .catch(function (x) { ev.target.disabled = false; fail(x); });
            } }),
            invite,
            h('button', { type: 'button', class: 'link danger', text: 'Remove', onclick: function (ev) {
              if (!confirm('Remove ' + d.name + '? If they use the app, they are signed out.')) return;
              ev.target.disabled = true;
              api('PUT', '/drivers/' + d.id, { remove: 1 }).then(function (r) { toast('Removed.'); draw(r.drivers); }).catch(fail);
            } }))));
      });
    }
    function load() { api('GET', '/drivers').then(function (r) { draw(r.drivers); }).catch(fail); }
    var an = h('input', { type: 'text', placeholder: 'Driver’s name' }), ap = h('input', { type: 'tel', placeholder: 'Mobile (optional)' });
    var ae = h('input', { type: 'email', placeholder: 'Email (for the app)' }), al = h('input', { type: 'text', placeholder: 'e.g. Spanish, English' });
    var addBtn = h('button', { class: 'btn dark', type: 'submit', text: 'Add driver' });
    add(app, [
      head('Drivers', 'Your drivers, for assigning rides. Invite a driver to the Airport Transportation app: they get an email with a sign-in link and see only the rides you give them (time, flight, pickup, drop-off, the traveler’s name and phone), with no prices. In the app they mark “On my way” and “I’m here” and finish the ride with the traveler’s code.'),
      list,
      h('form', { class: 'card pad', style: 'gap:10px', onsubmit: function (ev) {
        ev.preventDefault(); addBtn.disabled = true;
        api('POST', '/drivers', { name: an.value, phone: ap.value, email: ae.value, languages: al.value }).then(function (r) {
          an.value = ap.value = ae.value = al.value = ''; toast('Driver added.'); draw(r.drivers);
        }).catch(fail).then(function () { addBtn.disabled = false; });
      } }, h('h2', { text: 'Add a driver' }), h('div', { class: 'grid2' }, field('Name', an), field('Mobile', ap), field('Email', ae), field('Languages', al)), h('div', { class: 'atc-actions' }, addBtn))
    ]);
    load();
  }

  function viewApi() {
    var list = h('div', { class: 'list' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    var shown = h('div');
    var base = '';
    function draw(r) {
      base = r.base || base;
      clear(list);
      if (!r.keys.length) { add(list, h('p', { class: 'atc-muted', text: 'No keys yet.' })); return; }
      r.keys.forEach(function (k) {
        var wh = h('input', { type: 'url', value: k.webhook || '', placeholder: 'https://your-system.com/webhooks/airport-transportation', style: 'min-width:0;flex:1' });
        var whOut = h('div', { class: 'small' });
        var whBtn = h('button', { type: 'button', class: 'btn', text: 'Save webhook', onclick: function () {
          whBtn.disabled = true;
          api('POST', '/api-keys/' + k.id + '/webhook', { url: wh.value }).then(function (x) {
            clear(whOut);
            if (x.secret) add(whOut, h('p', { class: 'small', text: 'Saved. We POST new, changed, cancelled, moved and completed bookings here. Check each call with header X-ATC-Signature = sha256 HMAC of the body with this secret: ' + x.secret }));
            else add(whOut, h('p', { class: 'small', text: 'Webhook removed.' }));
            toast('Saved.');
          }).catch(fail).then(function () { whBtn.disabled = false; });
        } });
        add(list, h('div', { class: 'row-flat', style: 'padding:10px 0;border-bottom:1px solid var(--line,#E3DFD8);flex-wrap:wrap;gap:8px' },
          h('div', { style: 'flex:1 1 100%' }, h('strong', { text: k.name }), h('div', { class: 'small atc-muted', text: k.hint + ' · made ' + (k.created || '').slice(0, 10) + (k.last_used ? ' · last used ' + k.last_used.slice(0, 16) : ' · never used') })),
          h('div', { style: 'display:flex;gap:8px;flex:1 1 100%;flex-wrap:wrap' }, wh, whBtn), whOut,
          h('button', { type: 'button', class: 'link danger', text: 'Revoke', onclick: function (e) {
            if (!confirm('Revoke "' + k.name + '"? Anything using it stops working at once.')) return;
            e.target.disabled = true;
            api('DELETE', '/api-keys/' + k.id).then(function () { toast('Revoked.'); load(); }).catch(function (x) { e.target.disabled = false; fail(x); });
          } })));
      });
    }
    function load() { api('GET', '/api-keys').then(draw).catch(fail); }
    var name = h('input', { type: 'text', maxlength: 100, placeholder: 'What it is for: dispatch software, our website…' });
    var btn = h('button', { class: 'btn dark', type: 'submit', text: 'Make a key' });
    add(app, [
      head('API access', 'Connect your own software to your bookings: read new bookings, confirm them, assign drivers and vehicles, close rides. Each key works for your company only. Keep it secret, like a password.'),
      h('form', { class: 'card pad', onsubmit: function (e) {
        e.preventDefault(); btn.disabled = true;
        api('POST', '/api-keys', { name: name.value }).then(function (r) {
          clear(shown);
          var inp = h('input', { type: 'text', readonly: true, value: r.key, style: 'font-family:monospace;font-size:13px;width:100%', onfocus: function () { inp.select(); } });
          add(shown, h('div', { class: 'card pad warn', style: 'margin-top:12px' },
            h('strong', { text: 'Your new key. Copy it now: we only show it once.' }), inp,
            h('p', { class: 'small', text: 'Send it in every call as: Authorization: Bearer <key>. Address: ' + (base || '/wp-json/atc/api/v1/') + 'bookings' })));
          name.value = ''; load();
        }).catch(fail).then(function () { btn.disabled = false; });
      } }, h('h2', { text: 'New key' }), field('Name', name), h('div', { class: 'atc-actions' }, btn), shown),
      h('section', { class: 'card pad' }, h('h2', { text: 'Your keys' }), list)
    ]);
    load();
  }

  function viewSurcharges() {
    var box = h('div', { class: 'list' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    var tzNote = h('small', { class: 'atc-muted' });
    var cats = [];
    me.services.forEach(function (sv) {
      if (sv.status !== 'paused' && !cats.some(function (c) { return c[0] === +sv.vehicle_type_id; })) cats.push([+sv.vehicle_type_id, sv.vehicle_type]);
    });
    var today = new Date().toISOString().slice(0, 10);
    var f = {
      kind: h('select', null, h('option', { value: 'night', text: 'Night: every day between two times' }), h('option', { value: 'dates', text: 'Dates: holidays or high season' })),
      label: h('input', { type: 'text', maxlength: 80, placeholder: 'Shown to travelers: Night surcharge, Christmas, High season…' }),
      tf: h('input', { type: 'time', value: '22:00' }), tt: h('input', { type: 'time', value: '06:00' }),
      df: h('input', { type: 'date', min: today, value: today }), dt: h('input', { type: 'date', min: today, value: today }),
      pct: h('input', { type: 'number', min: 0, max: 100, step: 1, value: 20 }),
      fixed: h('input', { type: 'number', min: 0, step: '0.01', value: 0 }),
      cat: h('select', null, h('option', { value: 0, text: 'All my vehicle categories' }), cats.map(function (c) { return h('option', { value: c[0], text: c[1] + ' only' }); }))
    };
    var nightRow = h('div', { class: 'grid2' }, field('From (time)', f.tf), field('To (time)', f.tt));
    var dateRow = h('div', { class: 'grid2' }, field('From (date)', f.df), field('To (date)', f.dt));
    function kind() { nightRow.style.display = f.kind.value === 'night' ? '' : 'none'; dateRow.style.display = f.kind.value === 'dates' ? '' : 'none'; }
    f.kind.addEventListener('change', kind);
    f.df.addEventListener('change', function () { if (f.dt.value < f.df.value) f.dt.value = f.df.value; f.dt.min = f.df.value; });
    function draw(d) {
      tzNote.textContent = 'Times and dates are your main airport’s local time (' + d.timezone.replace(/_/g, ' ') + ').';
      clear(box);
      if (!d.rules.length) { add(box, h('p', { class: 'atc-muted', text: 'No rules yet. Travelers pay your price list at any time and date.' })); return; }
      d.rules.forEach(function (r) {
        add(box, h('div', { class: 'row' },
          h('div', null, h('strong', { text: r.label + ' · ' + r.amount }),
            h('div', { class: 'small atc-muted', text: r.when + ' · ' + r.category })),
          h('button', { type: 'button', class: 'link danger', text: 'Remove', onclick: function (e) { e.target.disabled = true; api('DELETE', '/surcharges/' + r.id).then(function (x) { draw(x); toast('Removed.'); }).catch(function (x) { e.target.disabled = false; fail(x); }); } })));
      });
    }
    var btn = h('button', { class: 'btn dark', type: 'submit', text: 'Add this rule' });
    add(app, [
      head('Night & holiday prices', 'Charge more for night pickups, holidays or high season. The rule is added on top of your prices; travelers see the final price before they book.'),
      h('form', { class: 'card pad', onsubmit: function (e) {
        e.preventDefault(); btn.disabled = true;
        api('POST', '/surcharges', { kind: f.kind.value, label: f.label.value, time_from: f.tf.value, time_to: f.tt.value, date_from: f.df.value, date_to: f.dt.value, percent: f.pct.value, fixed: f.fixed.value, vehicle_type_id: f.cat.value })
          .then(function (r) { draw(r); toast('Saved. Searches for those times now show the higher price.'); f.label.value = ''; }).catch(fail).then(function () { btn.disabled = false; });
      } },
        h('h2', { text: 'Add a rule' }),
        h('div', { class: 'grid2' }, field('Type', f.kind), field('Name', f.label)),
        nightRow, dateRow,
        h('div', { class: 'grid2' }, field('Extra, in %', f.pct), field('Or a fixed extra, in USD', f.fixed)),
        h('div', { class: 'grid2' }, field('Which vehicles', f.cat)),
        tzNote,
        h('p', { class: 'small atc-muted', text: 'A night rule counts on the pickup time; on a round trip it is added to one way only. Bookings you already have are not affected.' }),
        h('div', { class: 'atc-actions' }, btn)),
      h('section', { class: 'card pad' }, h('h2', { text: 'Your rules' }), box)
    ]);
    kind();
    api('GET', '/surcharges').then(draw).catch(fail);
  }

  function viewAirports() {
    add(app, head('Your airports', 'Every airport you pick travelers up from. Each one has its own vehicles, zones and prices.'));
    add(app, h('section', { class: 'card pad', 'data-tour': 'aplist' }, airportTable(false)));

    var root = C.rest.replace(/\/portal\/?$/, '');
    var q = h('input', { type: 'search', placeholder: 'City, airport name or code, e.g. Tulum or TQO', autocomplete: 'off', 'aria-label': 'Search for an airport' });
    var out = h('div', { class: 'ap-results', role: 'list' });
    var timer = null, seq = 0;
    function search(more) {
      var term = q.value.trim(), my = ++seq;
      if (term.length < 2) { clear(out); return; }
      fetch(root + '/airports/search?q=' + encodeURIComponent(term) + (more ? '&more=1' : ''), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
        if (my !== seq) return;
        clear(out);
        var mine = me.airports.map(function (a) { return a.id; });
        (d.results || []).forEach(function (r) {
          var have = r.id && mine.indexOf(r.id) >= 0;
          add(out, h('button', { class: 'ap-res', type: 'button', role: 'listitem', disabled: have, onclick: function (e) {
            var b = e.currentTarget; b.disabled = true;
            api('POST', '/airports', r.id ? { airport_id: r.id } : { place_id: r.place_id }).then(function (d2) {
              me = d2; nav(); toast(r.label + ' added. Now pick the vehicles you sell there.'); go('vehicles');
            }).catch(function (e2) { b.disabled = false; fail(e2); });
          } }, h('strong', { text: r.label }), h('span', { class: 'small atc-muted', text: (r.sub || '') + (have ? ' · already yours' : '') })));
        });
        if (!more) add(out, h('button', { class: 'link', type: 'button', text: (d.results || []).length ? 'Not in the list? Look further' : 'No match yet. Look further', onclick: function () { search(true); } }));
        else if (!(d.results || []).length) add(out, h('p', { class: 'small atc-muted', text: 'Still nothing. Write to ' + C.support + ' with the airport name and we add it.' }));
      }).catch(function () {});
    }
    q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { search(false); }, 300); });
    add(app, h('section', { class: 'card pad', 'data-tour': 'apadd' },
      h('h2', { text: 'Add an airport' }),
      h('p', { class: 'small atc-muted', text: 'After adding it you go through the same three steps as for your first airport: vehicles, zones, prices.' }),
      q, out));
  }

  /* ---------- Company ---------- */

  function viewCompany() {
    var p = me.provider;
    var f = {
      name: h('input', { type: 'text', value: p.name || '' }),
      legal_name: h('input', { type: 'text', value: p.legal_name || '' }),
      contact_name: h('input', { type: 'text', value: p.contact_name || '' }),
      email: h('input', { type: 'email', value: p.email || '' }),
      booking_email: h('input', { type: 'email', value: p.booking_email || '', placeholder: 'Same as the company email' }),
      phone: h('input', { type: 'tel', value: p.phone || '' }),
      languages: langPicker(p.languages),
      website: h('input', { type: 'url', value: p.website || '', placeholder: 'https://' }),
      about: h('textarea', { rows: 4, maxlength: 2000, value: p.about || '' }),
      notice: h('select', null, [[0, 'No minimum'], [60, '1 hour'], [120, '2 hours'], [180, '3 hours'], [360, '6 hours'], [720, '12 hours'], [1440, '24 hours'], [2880, '48 hours']].map(function (o) {
        return h('option', { value: o[0], selected: String(p.min_notice_minutes === null ? 1440 : p.min_notice_minutes) === String(o[0]), text: o[1] });
      }))
    };
    var btn = h('button', { class: 'btn dark', type: 'submit', text: 'Save' });
    add(app, [
      head('Company details', 'What travelers and our team see about you.'),
      h('form', { class: 'card pad', onsubmit: function (e) {
        e.preventDefault(); btn.disabled = true;
        api('PUT', '/company', { name: f.name.value, legal_name: f.legal_name.value, contact_name: f.contact_name.value, email: f.email.value, booking_email: f.booking_email.value,
          phone: f.phone.value, languages: f.languages.value, website: f.website.value, about: f.about.value, min_notice_minutes: f.notice.value })
          .then(function (d) { saved(d); }).catch(fail).then(function () { btn.disabled = false; });
      } },
        h('div', { class: 'grid2' },
          field('Name travelers see', f.name), field('Legal name (for invoices)', f.legal_name),
          field('Contact person', f.contact_name), field('Company email', f.email, 'Documents, payouts and news from us go here.'),
          field('Email for bookings (optional)', f.booking_email, 'New bookings, changes, cancellations and reminders go here. Empty = the company email.'),
          field('Mobile with WhatsApp', f.phone, 'Our team uses it on arrival days.'), field('Languages your drivers speak', f.languages),
          field('Website', f.website), field('Minimum notice before pickup', f.notice, 'The shorter your notice, the more bookings you get.')),
        field('About your company: areas you cover, years in business, what makes you different', f.about, 'This text appears on your public directory profile. Don\'t include phone numbers, emails or websites, travelers book through us.'),
        h('div', { class: 'atc-actions' }, btn)),
      p2pCard()
    ]);
  }

  // Hotel to hotel: rides between two places in the provider's zones, priced from its own airport prices.
  function p2pCard() {
    var cb = h('input', { type: 'checkbox', checked: !!me.p2p });
    cb.addEventListener('change', function () {
      cb.disabled = true;
      api('POST', '/p2p', { on: cb.checked ? 1 : 0 }).then(function (r) { cb.disabled = false; me.p2p = r.on; toast(r.on ? 'Hotel-to-hotel rides on.' : 'Hotel-to-hotel rides off.'); }).catch(function (x) { cb.disabled = false; cb.checked = !cb.checked; fail(x); });
    });
    return h('section', { class: 'card pad', style: 'gap:6px;margin-top:14px' },
      h('h2', { text: 'Hotel-to-hotel rides' }),
      h('label', { class: 'strong' }, cb, ' Travelers can book me between two hotels'),
      h('p', { class: 'small atc-muted', text: 'Rides between two places you already price from your airport (no airport in the trip). The price is your price to the farther place, plus a little per extra km. You get the same share as on your airport rides.' }));
  }

  /* ---------- Directory profile ---------- */

  function viewDirectory() {
    var box = h('div', { class: 'stack' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    add(app, [head('Directory profile', 'Your company page in the Airport Transportation directory, where travelers find transport companies by city.'), box]);
    api('GET', '/directory').then(function (d) { dirEditor(box, d, {
      save: function (b) { return api('PUT', '/directory', b); },
      logo: function (fd) { return api('POST', '/directory/logo', fd, true); },
      check: function () { return api('POST', '/directory/check'); },
      visibility: function (hide) { return api('POST', '/directory/visibility', { hidden: hide ? 1 : 0 }); },
      after: function () { api('GET', '/me').then(function (m) {
        me = m; nav();
        var old = app.querySelector('.stepbar');
        if (old && path() === 'directory') old.parentNode.replaceChild(stepBar('directory'), old);
      }).catch(function () {}); },
      staff: false
    }); }).catch(fail);
  }

  function dirEditor(box, d, o) {
    clear(box);
    var sug = d.suggest || {};
    var listVal = function (a) { return (a || []).join(', '); };
    var f = {
      title: h('input', { type: 'text', maxlength: 120, value: d.title || '' }),
      summary: h('textarea', { rows: 3, maxlength: 300, value: d.summary || '' }),
      about: h('textarea', { rows: 6, maxlength: 3000, value: d.about || sug.about || '' }),
      services: h('input', { type: 'text', value: listVal(d.services && d.services.length ? d.services : sug.services) }),
      destinations: h('input', { type: 'text', value: listVal(d.destinations && d.destinations.length ? d.destinations : sug.destinations) }),
      phone: h('input', { type: 'tel', value: d.phone || sug.phone || '' }),
      whatsapp: h('input', { type: 'tel', value: d.whatsapp || sug.phone || '' }),
      address: h('input', { type: 'text', maxlength: 190, value: d.address || '' }),
      website: h('input', { type: 'url', placeholder: 'https://', value: d.website || sug.website || '' }),
      blpage: h('input', { type: 'url', placeholder: 'https://', value: (d.backlink && d.backlink.page) || '' })
    };
    var count = h('small', { text: (f.summary.value.length) + ' / 300' });
    f.summary.addEventListener('input', function () { count.textContent = f.summary.value.length + ' / 300'; });
    function useBtn(input, list, label) {
      return list && list.length ? h('button', { class: 'link', type: 'button', text: label, onclick: function () { input.value = list.join(', '); } }) : null;
    }
    var state = d.url
      ? h('div', { class: 'row-flat' }, h('p', { style: 'margin:0' }, h('span', { class: 'chip green', text: 'Public' }), ' ', h('span', { class: 'small atc-muted', text: 'Travelers can find this page now.' })),
          h('a', { class: 'btn dark', href: d.url, target: '_blank', rel: 'noopener', text: 'See your live profile ↗' }))
      : h('p', null, h('span', { class: 'chip orange', text: 'Not public yet' }), ' ', h('span', { class: 'small atc-muted', text: d.provider_live ? 'Save to publish it.' : 'It goes public as soon as your company is live (steps 1 to 4 done).' }));
    if (o.visibility && d.linked) {
      var visBtn = h('button', { class: d.hidden ? 'btn dark' : 'btn', type: 'button', text: d.hidden ? 'Put the profile back online' : 'Take the profile offline', onclick: function () {
        visBtn.disabled = true;
        o.visibility(!d.hidden).then(function (nd) { toast(nd.hidden ? 'The profile is offline.' : (nd.url ? 'The profile is back online.' : 'Done. It goes public when the company is live.')); dirEditor(box, nd, o); }).catch(function (e) { visBtn.disabled = false; fail(e); });
      } });
      state = h('div', { class: 'stack', style: 'gap:8px' },
        d.hidden ? h('p', { style: 'margin:0' }, h('span', { class: 'chip grey', text: 'Offline' }), ' ', h('span', { class: 'small atc-muted', text: 'Travelers can’t see this page. Rides can still be booked as usual.' })) : state,
        h('div', null, visBtn));
    }

    var logoImg = h('span', { class: 'dir-logo' }, d.logo ? null : h('span', { class: 'small atc-muted', text: 'No logo' }));
    if (d.logo) logoImg.style.backgroundImage = 'url("' + String(d.logo).replace(/["\\\n]/g, '') + '")';
    var file = h('input', { type: 'file', accept: 'image/png,image/jpeg,image/webp' });
    var upBtn = h('button', { class: 'btn', type: 'button', text: d.logo ? 'Replace logo' : 'Upload logo', onclick: function () {
      if (!file.files.length) { file.click(); return; }
      var fd = new FormData(); fd.append('file', file.files[0]);
      upBtn.disabled = true; upBtn.textContent = 'Uploading…';
      o.logo(fd).then(function (nd) { toast('Logo saved.'); o.after ? o.after(nd) : null; dirEditor(box, nd, o); }).catch(function (e) { upBtn.disabled = false; upBtn.textContent = 'Upload logo'; fail(e); });
    } });
    file.addEventListener('change', function () { if (file.files.length) upBtn.click(); });

    var btn = h('button', { class: 'btn dark', type: 'submit', text: 'Save profile' });
    var bl = d.backlink || { required: false, mode: 'auto', status: 'unchecked' };
    var siteMode = o.staff ? h('select', null, [['auto', 'Automatic (follow the link check)'], ['always', 'Always show their website'], ['never', 'Never show their website']].map(function (x) { return h('option', { value: x[0], selected: bl.mode === x[0], text: x[1] }); })) : null;
    var day = function (t) { return t ? t.slice(0, 16).replace('T', ' ') + ' UTC' : ''; };
    var blText = !d.website ? 'No website yet.' : {
      found: 'Link to us found' + (bl.nofollow ? ' (marked nofollow)' : '') + ' · checked ' + day(bl.checked),
      missing: 'No link to us found on ' + (bl.page || d.website) + ' · checked ' + day(bl.checked),
      error: 'We could not open ' + (bl.page || d.website) + (bl.error ? ': ' + bl.error : '') + ' · tried ' + day(bl.checked),
      unchecked: 'Not checked yet.'
    }[bl.status] || '';
    var copyBtn = h('button', { class: 'btn', type: 'button', text: 'Copy', onclick: function () {
      (navigator.clipboard ? navigator.clipboard.writeText(bl.snippet) : Promise.reject()).then(function () { toast('Copied.'); }).catch(function () { snip.select(); });
    } });
    var snip = h('input', { type: 'text', readonly: true, value: bl.snippet || '', style: 'font-family:monospace;font-size:13px', onfocus: function () { snip.select(); } });
    var checkBtn = d.website && o.check ? h('button', { class: 'btn', type: 'button', text: 'Check now', onclick: function () {
      checkBtn.disabled = true; checkBtn.textContent = 'Checking…';
      o.check().then(function (nd) { toast(nd.backlink && nd.backlink.status === 'found' ? 'Link to us found.' : 'Checked.'); dirEditor(box, nd, o); }).catch(function (e) { checkBtn.disabled = false; checkBtn.textContent = 'Check now'; fail(e); });
    } }) : null;
    var blBox = h('div', { class: 'dir-bl' },
      h('div', { class: 'row-flat' }, h('strong', { text: 'Your website on the profile' }),
        h('span', { class: 'chip ' + (d.show_website ? 'green' : 'grey'), text: d.show_website ? 'Shown' : 'Not shown' })),
      bl.required || o.staff ? h('p', { class: 'small', style: 'margin:0', text: blText }) : null,
      bl.required && !o.staff ? h('p', { class: 'small atc-muted', style: 'margin:0', text: 'Your website shows on your profile while your site links to Airport Transportation. We check it every day. Add this link to your home page or to the page you name below:' }) : null,
      bl.required ? h('div', { class: 'dir-snip' }, snip, copyBtn) : null,
      bl.required || o.staff ? field('Page on your site with the link to us (optional)', f.blpage, 'Leave it empty if the link is on your home page.') : null,
      o.staff ? field('Their website on the profile', siteMode, bl.required ? 'Automatic: shown while the link to us is there.' : 'The link check is off in Settings, so Automatic shows every website.') : null,
      checkBtn ? h('div', { class: 'atc-actions' }, checkBtn, h('small', { class: 'atc-muted', text: 'Checks the website and page as saved.' })) : null);
    add(box, [
      h('section', { class: 'card pad' }, state,
        h('div', { class: 'row-flat', style: 'gap:16px;justify-content:flex-start' }, logoImg,
          h('div', { class: 'stack', style: 'gap:6px' }, h('strong', { text: 'Logo' }), h('small', { class: 'atc-muted', text: 'PNG, JPG or WebP, up to 2 MB. A square logo on a white or clear background looks best.' }), h('div', { class: 'atc-actions' }, file, upBtn)))),
      h('form', { class: 'card pad', onsubmit: function (e) {
        e.preventDefault(); btn.disabled = true;
        var body = { title: f.title.value, summary: f.summary.value, about: f.about.value, services: f.services.value, destinations: f.destinations.value,
          phone: f.phone.value, whatsapp: f.whatsapp.value, address: f.address.value, website: f.website.value, backlink_page: f.blpage.value };
        if (siteMode) body.site_mode = siteMode.value;
        o.save(body).then(function (nd) { toast(nd.url ? 'Saved. Your profile is updated.' : 'Saved.'); o.after ? o.after(nd) : null; dirEditor(box, nd, o); }).catch(function (e2) { btn.disabled = false; fail(e2); });
      } },
        h('h2', { text: 'What travelers read' }),
        field('Company name', f.title),
        h('label', { class: 'field' }, h('span', { text: 'Short description (shows under your name)' }), f.summary, count),
        field('About your company', f.about, 'The areas you cover, years in business, languages your drivers speak. This text appears on your public directory profile. Don\'t include phone numbers, emails or websites, travelers book through us.'),
        h('label', { class: 'field' }, h('span', { text: 'Services (separate with commas)' }), f.services, h('small', null, 'For example: Private SUV, Minivan, Sprinter. ', useBtn(f.services, sug.services, 'Use my vehicle categories'))),
        h('label', { class: 'field' }, h('span', { text: 'Destinations you serve (separate with commas)' }), f.destinations, h('small', null, useBtn(f.destinations, sug.destinations, 'Use my zones'))),
        h('h2', { text: 'Contact' }),
        h('p', { class: 'small atc-muted', text: 'Travelers see your phone and WhatsApp only when they tap "See phone" or "See WhatsApp".' }),
        h('div', { class: 'grid2' }, field('Phone', f.phone), field('WhatsApp', f.whatsapp), field('Address', f.address),
          field('Website', f.website)),
        blBox,
        d.location ? h('p', { class: 'small atc-muted', text: 'Listed in ' + d.location + (d.airport ? ' · main airport ' + d.airport : '') + '.' }) : null,
        h('div', { class: 'atc-actions' }, btn))
    ]);
  }

  /* ---------- Vehicles ---------- */

  function viewVehicles() {
    var airport = me.airport;
    add(app, head('Vehicles', 'Tick the categories you sell at ' + airportLabel(airport) + ', then add each vehicle.'));
    add(app, airportBar());

    var grid = h('div', { class: 'vt-grid' });
    var other = h('div', { class: 'vt-grid hidden' });
    var otherCount = 0, otherOn = false;
    var otherBtn = h('button', { class: 'btn', type: 'button' });
    var cats = h('section', { class: 'card pad' }, h('h2', { text: 'Categories you sell' }),
      h('p', { class: 'small atc-muted', text: 'Tick each category you sell.' }),
      h('div', { class: 'card warn pad', style: 'margin:8px 0 14px;border:1px solid #FAD7A8;background:#FFF8EE;border-radius:12px' },
        h('strong', { text: 'You set how many passengers and bags each category carries.' }),
        h('p', { class: 'small', style: 'margin:4px 0 0', text: 'The numbers shown are only our usual starting point. Tick a category, then change Max passengers and Max bags to fit your own vehicles. Example: a Toyota Hiace with 11 seats goes in Minivan with Max passengers 11. Travelers only see your vehicle for groups that fit.' })),
      grid, otherBtn, other);
    me.vehicle_types.forEach(function (t) {
      var s = me.services.find(function (x) { return x.vehicle_type_id == t.id && x.airport_id == airport.id; });
      var on = !!s && s.status !== 'paused';
      var pax = h('input', { type: 'number', min: 1, max: 60, value: s ? s.max_passengers : t.max_passengers });
      var bags = h('input', { type: 'number', min: 0, max: 60, value: s ? s.max_bags : t.max_bags });
      var carry = h('input', { type: 'number', min: 0, max: 60, placeholder: 'One per passenger', value: s && s.max_carry_ons !== null && s.max_carry_ons !== undefined ? s.max_carry_ons : '' });
      var wait = h('input', { type: 'number', min: 0, max: 1440, title: '1440 = no waiting-time limit', value: s ? s.free_wait_minutes : 60 });
      var box = h('input', { type: 'checkbox', checked: on });
      // Warn when a registered car of this category seats fewer passengers than the category sells.
      var capWarn = h('p', { class: 'cap-warn', hidden: true });
      function checkCap() {
        var max = parseInt(pax.value, 10) || 0;
        var small = (me.vehicles || []).filter(function (v) { return v.vehicle_type_id == t.id && v.status !== 'archived' && +v.seats > 0 && +v.seats < max; });
        capWarn.hidden = !small.length;
        if (small.length) {
          capWarn.textContent = '⚠ ' + small.map(function (v) { return v.make_model + (v.plate ? ' (' + v.plate + ')' : '') + ' seats ' + v.seats; }).join(', ') +
            ', but this category takes groups of up to ' + max + '. A group that size would not fit in that car: lower Max passengers to ' +
            Math.min.apply(null, small.map(function (v) { return +v.seats; })) + ', or never send that car for larger groups.';
        }
      }
      pax.addEventListener('input', checkCap);
      checkCap();
      var body = h('div', { class: 'svc-body' + (on ? '' : ' hidden') },
        h('div', { class: 'grid4' }, field('Max passengers (your vehicles)', pax), field('Max suitcases (checked bags)', bags), field('Max carry-ons (small bags)', carry), field('Free waiting at the airport (min)', wait)),
        h('p', { class: 'small atc-muted', style: 'margin:0', text: 'Carry-ons: leave empty for one per passenger. Travelers see these numbers before they book, and every booking tells you how many suitcases and carry-ons they bring.' }),
        capWarn,
        h('div', { class: 'atc-actions' }, h('button', { class: 'btn dark', type: 'button', onclick: function () { save(true); }, text: 'Save ' + t.name })));
      function save(offered) {
        api('POST', '/services', { airport_id: airport.id, vehicle_type_id: t.id, offered: offered, max_passengers: pax.value, max_bags: bags.value, max_carry_ons: carry.value,
          free_wait_minutes: wait.value, min_notice_minutes: me.provider.min_notice_minutes === null ? 1440 : me.provider.min_notice_minutes })
          .then(function (d) { saved(d, offered ? t.name + ' saved.' : t.name + ' removed.'); }).catch(fail);
      }
      box.addEventListener('change', function () {
        if (box.checked) { body.classList.remove('hidden'); save(true); return; }
        if (!s) { body.classList.add('hidden'); return; }
        if (!window.confirm('Stop selling ' + t.name + ' at ' + airportLabel(airport) + '? Travelers will no longer see it. Your prices and zones are kept, so you can tick it again any time.')) { box.checked = true; return; }
        save(false);
      });
      var limo = t.category && t.category !== 'standard';
      if (limo) { otherCount++; if (on) otherOn = true; }
      add(limo ? other : grid, h('div', { class: 'svc vt' + (on ? ' on' : '') },
        t.image ? h('img', { class: 'vt-img', src: t.image, alt: '', width: 320, height: 200, loading: 'lazy' }) : h('div', { class: 'vt-img vt-noimg', text: 'Photo coming soon' }),
        h('label', { class: 'svc-head' }, box, h('strong', { text: t.name }), h('span', { class: 'atc-muted small', text: s ? 'Yours: up to ' + s.max_passengers + ' passengers · ' + s.max_bags + ' suitcases · ' + (s.max_carry_ons !== null && s.max_carry_ons !== undefined ? s.max_carry_ons : s.max_passengers) + ' carry-ons (change below)' : 'Usually up to ' + t.max_passengers + ' passengers · ' + t.max_bags + ' bags: you can change it' }),
          t.examples ? h('span', { class: 'small vt-ex', text: 'e.g. ' + t.examples }) : null,
          s && !on ? h('span', { class: 'chip orange', text: 'Not selling · your prices are kept' }) : null),
        body));
    });
    function paintOther() {
      var open = !other.classList.contains('hidden');
      otherBtn.textContent = open ? 'Hide other categories' : 'Other categories: limousines (' + otherCount + ')';
      otherBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    if (!otherCount) otherBtn.classList.add('hidden');
    if (otherOn) other.classList.remove('hidden');
    otherBtn.addEventListener('click', function () { other.classList.toggle('hidden'); paintOther(); });
    paintOther();

    // The real cars (optional): pick one when assigning a booking; their photos make the directory gallery.
    var list = h('div', { class: 'car-list' });
    me.vehicles.forEach(function (v) {
      var file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', class: 'hidden' });
      file.addEventListener('change', function () {
        if (!file.files.length) return;
        var fd = new FormData(); fd.append('file', file.files[0]);
        addBtn.disabled = true; addBtn.textContent = 'Uploading…';
        api('POST', '/vehicles/' + v.id + '/photos', fd, true).then(function (d) { saved(d, 'Photo added.'); }).catch(function (e) { addBtn.disabled = false; addBtn.textContent = '+ Add a photo'; fail(e); });
      });
      var addBtn = h('button', { class: 'car-add', type: 'button', text: '+ Add a photo', onclick: function () { file.click(); } });
      add(list, h('div', { class: 'car' },
        h('div', { class: 'car-head' },
          h('div', null, h('strong', { text: v.make_model + (v.year ? ' ' + v.year : '') }),
            h('div', { class: 'small atc-muted', text: [v.vehicle_type, v.plate ? 'plate ' + v.plate : '', v.seats ? v.seats + ' seats' : '', v.insurance_until ? 'insured until ' + v.insurance_until : ''].filter(Boolean).join(' · ') })),
          h('button', { class: 'link danger', type: 'button', text: 'Remove', onclick: function () {
            if (!confirm('Remove ' + v.make_model + '? Its photos are removed from your profile too.')) return;
            api('DELETE', '/vehicles/' + v.id).then(function (d) { saved(d, 'Removed.'); }).catch(fail);
          } })),
        h('div', { class: 'car-photos' },
          v.photos.map(function (ph) {
            return h('div', { class: 'car-ph' }, h('img', { src: ph.thumb || ph.url, alt: v.make_model, loading: 'lazy' }),
              h('button', { type: 'button', 'aria-label': 'Remove this photo', text: '×', onclick: function () {
                if (!confirm('Remove this photo?')) return;
                api('DELETE', '/vehicles/' + v.id + '/photos/' + ph.id).then(function (d) { saved(d, 'Photo removed.'); }).catch(fail);
              } }));
          }),
          v.photos.length < 3 ? [addBtn, file] : null)));
    });
    if (!me.vehicles.length) add(list, h('p', { class: 'atc-muted', text: 'No cars yet. That is fine: you can go live without them.' }));
    var f = {
      model: h('input', { type: 'text', placeholder: 'Toyota Hiace', required: true }), year: h('input', { type: 'number', min: 1990, max: 2100, placeholder: '2024' }),
      type: h('select', null, me.vehicle_types.map(function (t) { return h('option', { value: t.id, text: t.name }); })),
      plate: h('input', { type: 'text' }), seats: h('input', { type: 'number', min: 1, max: 60 }), ins: h('input', { type: 'date' })
    };
    var form = h('form', { class: 'grid6', onsubmit: function (e) {
      e.preventDefault();
      api('POST', '/vehicles', { make_model: f.model.value, year: f.year.value, vehicle_type_id: f.type.value, plate: f.plate.value, seats: f.seats.value || null, insurance_until: f.ins.value })
        .then(function (d) { saved(d, 'Car added. Now add a photo of it.'); }).catch(fail);
    } },
      field('Make and model', f.model), field('Year', f.year), field('Category', f.type), field('Plate', f.plate), field('Seats', f.seats), field('Insurance until', f.ins),
      h('div', { class: 'atc-actions' }, h('button', { class: 'btn dark', type: 'submit', text: 'Add car' })));

    // Fleet inventory (optional, our team only): how many vehicles they own per category, all airports together.
    var fl = me.fleet || { counts: {} }, flIn = {};
    var flGrid = h('div', { class: 'grid4 fleet-grid' }, me.vehicle_types.map(function (t) {
      flIn[t.id] = h('input', { type: 'number', min: 0, max: 9999, inputmode: 'numeric', placeholder: '0', value: (fl.counts && fl.counts[t.id]) || '' });
      return field(t.name, flIn[t.id]);
    }));
    var flDrivers = h('input', { type: 'number', min: 0, max: 9999, inputmode: 'numeric', value: fl.drivers === null || fl.drivers === undefined ? '' : fl.drivers });
    var flBtn = h('button', { class: 'btn dark', type: 'button', text: 'Save my fleet', onclick: function () {
      var counts = {}; Object.keys(flIn).forEach(function (k) { if (flIn[k].value) counts[k] = flIn[k].value; });
      flBtn.disabled = true;
      api('PUT', '/fleet', { counts: counts, drivers: flDrivers.value }).then(function (d) { saved(d, 'Fleet saved. Thank you!'); }).catch(function (e) { flBtn.disabled = false; fail(e); });
    } });
    var fleetCard = h('section', { class: 'card pad', 'data-tour': 'fleet' },
      h('div', { class: 'row-flat' }, h('h2', { text: 'Your whole fleet' }), h('span', { class: 'chip grey', text: 'Optional' })),
      h('p', { class: 'small atc-muted', text: 'How many vehicles your company has in each category, all airports together. Only our team sees this: it helps us plan large groups and events with you. It is not shown on your profile, and you can skip it and come back later.' }),
      flGrid, h('div', { class: 'grid4' }, field('Drivers', flDrivers)),
      h('div', { class: 'atc-actions' }, flBtn, fl.updated_at ? h('span', { class: 'small atc-muted', text: 'Last saved ' + fl.updated_at.slice(0, 10) }) : null));

    add(app, [cats, fleetCard, h('section', { class: 'card pad', 'data-tour': 'cars' },
      h('div', { class: 'row-flat' }, h('h2', { text: 'Your cars and their photos' }), h('span', { class: 'chip grey', text: 'Optional' })),
      h('p', { class: 'small atc-muted', text: 'Add the cars you really drive, with up to 3 photos each. The photos show on your directory profile, and you can pick the car when you assign a booking so the traveler knows what to look for. You can go live without this.' }),
      list,
      h('p', { class: 'label', text: 'Add a car' }), form)]);
  }

  /* ---------- Coverage ---------- */

  var map = null, polys = {}, mapsPromise = null;
  function loadMaps() {
    if (mapsPromise) return mapsPromise;
    mapsPromise = new Promise(function (resolve, reject) {
      if (!C.mapsKey) { reject(new Error('nokey')); return; }
      window.atcMapsReady = resolve;
      var s = document.createElement('script');
      s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(C.mapsKey) + '&v=weekly&loading=async&callback=atcMapsReady';
      s.async = true; s.onerror = function () { reject(new Error('Google Maps did not load.')); };
      document.head.appendChild(s);
    });
    return mapsPromise;
  }

  function viewCoverage() {
    var airport = me.airport;
    var offered = me.services.filter(function (s) { return s.status !== 'paused' && s.airport_id == airport.id; });
    var ours = me.zones.filter(function (z) { return !z.own; });
    var mine = me.zones.filter(function (z) { return z.own; });
    add(app, head('Zones you serve', 'The areas where you pick up and drop off travelers around ' + airportLabel(airport) + '. Each zone gets its own price on the next step.'));
    add(app, airportBar());
    if (!offered.length) {
      add(app, h('section', { class: 'card pad' }, h('p', { text: 'First tick the vehicle categories you sell.' }),
        h('div', { class: 'atc-actions' }, h('a', { class: 'btn dark', href: C.base + 'vehicles/', 'data-go': 'vehicles', text: 'Go to Vehicles' }))));
      return;
    }
    var chosen = {};
    offered.forEach(function (s) { s.zone_ids.forEach(function (z) { chosen[z] = true; }); });

    var map = null, polys = {}, labels = [], nearby = [], nearPolys = [], showAllNear = false;
    var mode = null; // null | {draw: pts, line, dots} | {edit: id}
    var mapBox = h('div', { class: 'atc-map' });
    var tools = h('div', { class: 'zd-tools' });
    var side = h('section', { class: 'card pad atc-col' });

    add(app, h('div', { class: 'atc-split' },
      h('section', { class: 'card atc-mapcard' }, tools, mapBox),
      side));

    /* ----- side panel ----- */
    function drawSide() {
      clear(side);
      add(side, h('h2', { text: 'Your zones' }));
      // Finding an area by name works at any time (it replaces a drawing in progress), except while reshaping.
      var busy = !map || !!(mode && mode.edit);
      var q = h('input', { type: 'search', placeholder: 'Type an area, e.g. Tulum, Playa del Carmen', disabled: busy, value: (mode && mode.suggest && mode.name) || '' });
      var findBtn = h('button', { class: 'btn dark', type: 'submit', text: 'Find on the map', disabled: busy });
      add(side, h('p', { class: 'small atc-muted', style: 'margin:4px 0 0', text: 'The easy way: type the name of an area and we draw it on the map for you. You can adjust the edge before saving.' }));
      add(side, h('form', { class: 'zd-find', 'data-tour': 'find', onsubmit: function (e) {
        e.preventDefault();
        if (!q.value.trim()) { q.focus(); return; }
        if (mode) stopMode();
        findBtn.disabled = true; findBtn.textContent = 'Looking…';
        api('GET', '/zones/suggest?q=' + encodeURIComponent(q.value.trim())).then(function (r) {
          if (!r.candidates.length) { findBtn.disabled = false; findBtn.textContent = 'Find'; toast('We did not find that area near ' + airport.city + '. Draw it by hand.', true); return; }
          startSuggest(r.candidates, r.query);
        }).catch(function (e2) { findBtn.disabled = false; findBtn.textContent = 'Find'; fail(e2); });
      } }, q, findBtn));
      var drawBtns = h('div', { class: 'zd-draw', 'data-tour': 'drawhand' }, h('span', { class: 'small atc-muted', text: 'Or draw it yourself:' }),
        h('button', { class: 'btn sm', type: 'button', text: '◯ Circle', disabled: !map || !!(mode && mode.edit), onclick: function () { beginNew('circle'); } }),
        h('button', { class: 'btn sm', type: 'button', text: '▢ Square', disabled: !map || !!(mode && mode.edit), onclick: function () { beginNew('square'); } }));
      if (!small) add(drawBtns, h('button', { class: 'btn sm', type: 'button', text: 'Points by hand', disabled: !map || !!(mode && mode.edit), onclick: function () { beginNew('points'); } }));
      add(side, drawBtns);
      if (!mine.length) add(side, h('p', { class: 'atc-muted', text: ours.length ? 'None yet. Find an area by name, draw a circle or square, or tick ours below.' : 'None yet. Find an area by name, or draw a circle or square on the map.' }));
      mine.forEach(function (z) {
        add(side, h('div', { class: 'zd-row' + (mode && mode.edit === z.id ? ' on' : '') },
          h('span', { class: 'zd-swatch' }), h('strong', { text: z.name }),
          h('span', { class: 'zd-acts' },
            h('button', { class: 'link', type: 'button', text: 'Rename', disabled: !!mode, onclick: function () { rename(z); } }),
            h('button', { class: 'link', type: 'button', text: 'Reshape', disabled: !!mode || !map, onclick: function () { startEdit(z); } }),
            h('button', { class: 'link', type: 'button', text: 'Delete', disabled: !!mode, onclick: function () { removeZone(z); } }))));
      });
      if (ours.length) {
        var list = h('div', { class: 'ticks col' });
        ours.forEach(function (z) {
          var cb = h('input', { type: 'checkbox', checked: !!chosen[z.id] });
          cb.addEventListener('change', function () { chosen[z.id] = cb.checked; paint(); });
          z._cb = cb;
          add(list, h('label', { class: 'tick' }, cb, z.name));
        });
        var saveBtn = h('button', { class: 'btn', type: 'button', text: 'Save the zones I ticked', onclick: function () {
          saveBtn.disabled = true;
          var ids = Object.keys(chosen).filter(function (k) { return chosen[k]; }).map(Number);
          mine.forEach(function (z) { if (ids.indexOf(z.id) < 0) ids.push(z.id); });
          api('PUT', '/coverage', { airport_id: airport.id, zone_ids: ids }).then(function (d) { saved(d, 'Zones saved.'); }).catch(fail).then(function () { saveBtn.disabled = false; });
        } });
        add(side, h('div', { 'data-tour': 'ourzones' }, h('h2', { text: 'Our zones', style: 'margin-top:18px' }),
          h('p', { class: 'small atc-muted', text: 'Already drawn by us. Tick the ones you serve too. Where one of your zones covers an address, travelers get your price for your zone.' }),
          h('div', { class: 'atc-actions' },
            h('button', { class: 'link', type: 'button', text: 'All', onclick: function () { ours.forEach(function (z) { chosen[z.id] = true; z._cb.checked = true; }); paint(); } }),
            h('button', { class: 'link', type: 'button', text: 'None', onclick: function () { ours.forEach(function (z) { chosen[z.id] = false; z._cb.checked = false; }); paint(); } })),
          list, h('div', { class: 'atc-actions' }, saveBtn)));
      }
      var near = nearby.filter(function (z) { return !z.used; });
      if (near.length) {
        var nl = h('div', { class: 'zd-near' });
        add(side, h('div', { 'data-tour': 'nearby' }, h('h2', { text: 'Zones near your airport', style: 'margin-top:18px' }),
          h('p', { class: 'small atc-muted', text: 'We drew these for other airports close by (grey on the map). Add one to your zones here in one click.' }), nl));
        near.slice(0, showAllNear ? 60 : 8).forEach(function (z) {
          add(nl, h('div', { class: 'zd-row' }, h('span', { class: 'zd-swatch near' }),
            h('span', { class: 'grow' }, h('strong', { text: z.name }), h('span', { class: 'small atc-muted', text: ' · ' + z.km + ' km, from ' + z.from })),
            h('button', { class: 'link', type: 'button', text: 'Use this zone', disabled: !!mode, onclick: function () { copyZone(z); } })));
        });
        if (near.length > 8 && !showAllNear) add(nl, h('button', { class: 'link', type: 'button', text: 'Show all ' + near.length, onclick: function () { showAllNear = true; drawSide(); } }));
      }
      if (mine.length || Object.keys(chosen).some(function (k) { return chosen[k]; })) {
        add(side, h('div', { class: 'atc-actions', style: 'margin-top:18px' }, h('a', { class: 'btn dark', href: C.base + 'prices/', 'data-go': 'prices', text: 'Next: set your prices →' })));
      }
    }
    function copyZone(z) {
      api('POST', '/zones/copy', { zone_id: z.id }).then(function (d) { saved(d, z.name + ' added to your zones. Now give it a price.'); }).catch(fail);
    }

    /* ----- the zone editor: one shape at a time, switch between found area, circle, square and points ----- */
    var small = window.matchMedia && window.matchMedia('(max-width: 760px), (pointer: coarse)').matches;
    var STYLE = { strokeColor: '#E07A1F', strokeWeight: 3, fillColor: '#FBA53E', fillOpacity: 0.35, zIndex: 8 };
    var R = 6371008.8, rad = Math.PI / 180;
    function dist(a, b) { // metres between two LatLng
      var dLat = (b.lat() - a.lat()) * rad, dLng = (b.lng() - a.lng()) * rad;
      var x = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a.lat() * rad) * Math.cos(b.lat() * rad) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
      return 2 * R * Math.asin(Math.min(1, Math.sqrt(x)));
    }
    function offset(c, m, deg) { // the point m metres from c, heading deg
      var d = m / R, br = deg * rad, la = c.lat() * rad, lo = c.lng() * rad;
      var la2 = Math.asin(Math.sin(la) * Math.cos(d) + Math.cos(la) * Math.sin(d) * Math.cos(br));
      var lo2 = lo + Math.atan2(Math.sin(br) * Math.sin(d) * Math.cos(la), Math.cos(d) - Math.sin(la) * Math.sin(la2));
      return new google.maps.LatLng(la2 / rad, lo2 / rad);
    }
    // Fewer points: Douglas-Peucker, tolerance raised until the outline has at most max points.
    function simplify(pts, max) {
      if (pts.length <= max) return pts;
      function dp(list, tol) {
        if (list.length < 3) return list;
        var a = list[0], b = list[list.length - 1], far = 0, at = 0;
        list.forEach(function (p, i) {
          if (!i || i === list.length - 1) return;
          var dx = b.lng() - a.lng(), dy = b.lat() - a.lat(), len = dx * dx + dy * dy;
          var t = len ? ((p.lng() - a.lng()) * dx + (p.lat() - a.lat()) * dy) / len : 0;
          t = Math.max(0, Math.min(1, t));
          var ex = p.lng() - (a.lng() + t * dx), ey = p.lat() - (a.lat() + t * dy), dd = Math.sqrt(ex * ex + ey * ey);
          if (dd > far) { far = dd; at = i; }
        });
        if (far <= tol) return [a, b];
        var l = dp(list.slice(0, at + 1), tol), r = dp(list.slice(at), tol);
        return l.slice(0, -1).concat(r);
      }
      var bb = new google.maps.LatLngBounds(); pts.forEach(function (p) { bb.extend(p); });
      var span = Math.max(bb.toSpan().lat(), bb.toSpan().lng()), tol = span / 400, out = pts;
      // Split the ring at its farthest point so the closing edge is kept.
      var far = 0, at = 0; pts.forEach(function (p, i) { var d = Math.abs(p.lat() - pts[0].lat()) + Math.abs(p.lng() - pts[0].lng()); if (d > far) { far = d; at = i; } });
      for (var k = 0; k < 40 && out.length > max; k++) {
        var x = dp(pts.slice(0, at + 1), tol), y = dp(pts.slice(at).concat([pts[0]]), tol);
        out = x.slice(0, -1).concat(y.slice(0, -1));
        tol *= 1.6;
      }
      return out.length >= 3 ? out : pts;
    }
    function path(obj) { return obj.getPath().getArray().slice(); }
    // Where the shape is now, as bounds (to put the next shape in the same place).
    function curBounds() {
      if (!mode) return null;
      if (mode.shape === 'circle' && mode.obj) return mode.obj.getBounds();
      if (mode.shape === 'square' && mode.obj) return mode.obj.getBounds();
      var pts = mode.shape === 'points' ? (mode.obj ? path(mode.obj) : mode.draw || []) : (mode.obj ? path(mode.obj) : []);
      if (!pts.length) return null;
      var b = new google.maps.LatLngBounds(); pts.forEach(function (p) { b.extend(p); }); return b;
    }
    function startBounds() {
      // Default: a 3 km shape in the middle of what the traveler sees.
      var c = map.getCenter();
      var b = new google.maps.LatLngBounds(); b.extend(offset(c, 4243, 225)); b.extend(offset(c, 4243, 45)); return b;
    }
    function clearShape() {
      if (mode.obj) { mode.obj.setMap(null); mode.obj = null; }
      if (mode.line) { mode.line.setMap(null); mode.line = null; }
      (mode.dots || []).forEach(function (d) { d.setMap(null); }); mode.dots = []; mode.draw = null;
      (mode.listen || []).forEach(function (l) { google.maps.event.removeListener(l); }); mode.listen = [];
      map.setOptions({ draggableCursor: null });
    }
    // Change the shape kind, keeping the place.
    function setShape(kind, opts) {
      opts = opts || {};
      var b = opts.bounds || curBounds() || startBounds();
      var prevPath = mode.obj || mode.draw ? toPath() : [];
      if (mode.edit && polys[mode.edit]) polys[mode.edit].setOptions({ visible: false });
      clearShape();
      mode.shape = kind;
      if (kind === 'circle') {
        var c = b.getCenter(), ne = b.getNorthEast();
        var r = Math.max(300, Math.min(dist(c, new google.maps.LatLng(c.lat(), ne.lng())), dist(c, new google.maps.LatLng(ne.lat(), c.lng()))));
        mode.obj = new google.maps.Circle(Object.assign({ map: map, center: c, radius: r, editable: !small, draggable: true }, STYLE));
        mode.listen = [mode.obj.addListener('radius_changed', syncSize), mode.obj.addListener('center_changed', syncSize)];
      } else if (kind === 'square') {
        mode.obj = new google.maps.Rectangle(Object.assign({ map: map, bounds: b, editable: true, draggable: true }, STYLE));
        mode.listen = [mode.obj.addListener('bounds_changed', syncSize)];
      } else if (kind === 'found') {
        var c2 = mode.suggest[mode.idx];
        var pts = simplify(c2.polygon.map(function (p) { return new google.maps.LatLng(p[0], p[1]); }), small ? 8 : 12);
        mode.obj = new google.maps.Polygon(Object.assign({ map: map, paths: pts, editable: true }, STYLE));
        b = new google.maps.LatLngBounds(); pts.forEach(function (p) { b.extend(p); });
      } else if (kind === 'points') {
        if (opts.path) {
          mode.obj = new google.maps.Polygon(Object.assign({ map: map, paths: opts.path, editable: true }, STYLE));
        } else if (opts.fresh) {
          mode.draw = []; mode.dots = [];
          mode.line = new google.maps.Polyline({ map: map, strokeColor: '#E07A1F', strokeWeight: 3, clickable: false });
          map.setOptions({ draggableCursor: 'crosshair' });
        } else {
          // From another shape: its outline, as points to drag.
          var from = prevPath.length >= 3 ? simplify(prevPath, small ? 8 : 12) : [b.getNorthEast(), new google.maps.LatLng(b.getNorthEast().lat(), b.getSouthWest().lng()), b.getSouthWest(), new google.maps.LatLng(b.getSouthWest().lat(), b.getNorthEast().lng())];
          mode.obj = new google.maps.Polygon(Object.assign({ map: map, paths: from, editable: true }, STYLE));
        }
      }
      if (opts.fit !== false && (kind !== 'points' || !opts.fresh)) map.fitBounds(b, small ? 30 : 60);
      drawTools(); drawSide();
    }
    // The shape as the outline we save.
    function toPath(keepObj) {
      var o = mode.obj, out = [];
      if (mode.shape === 'circle' && o) {
        var n = 24; for (var i = 0; i < n; i++) out.push(offset(o.getCenter(), o.getRadius(), i * 360 / n));
      } else if (mode.shape === 'square' && o) {
        var b = o.getBounds(), ne = b.getNorthEast(), sw = b.getSouthWest();
        out = [ne, new google.maps.LatLng(ne.lat(), sw.lng()), sw, new google.maps.LatLng(sw.lat(), ne.lng())];
      } else if (o) {
        out = path(o);
      } else if (mode.draw) {
        out = mode.draw.slice();
      }
      return out;
    }
    function sizeKm() {
      var o = mode.obj;
      if (!o) return 0;
      if (mode.shape === 'circle') return o.getRadius() / 1000;
      var b = o.getBounds(), c = b.getCenter();
      return Math.max(dist(c, new google.maps.LatLng(c.lat(), b.getNorthEast().lng())), dist(c, new google.maps.LatLng(b.getNorthEast().lat(), c.lng()))) / 1000;
    }
    function setSize(km) {
      var o = mode.obj, m = km * 1000;
      if (mode.shape === 'circle') { o.setRadius(m); return; }
      var b = o.getBounds(), c = b.getCenter(), ne = b.getNorthEast();
      var w = dist(c, new google.maps.LatLng(c.lat(), ne.lng())), hgt = dist(c, new google.maps.LatLng(ne.lat(), c.lng()));
      var f = m / Math.max(w, hgt, 1);
      var nb = new google.maps.LatLngBounds();
      nb.extend(new google.maps.LatLng(offset(c, hgt * f, 180).lat(), offset(c, w * f, 270).lng()));
      nb.extend(new google.maps.LatLng(offset(c, hgt * f, 0).lat(), offset(c, w * f, 90).lng()));
      mode.syncing = true; o.setBounds(nb); mode.syncing = false;
    }
    function syncSize() {
      if (!mode || mode.syncing || !mode.slider) return;
      var km = sizeKm();
      mode.slider.value = Math.min(+mode.slider.max, km).toFixed(1);
      mode.sizeOut.textContent = km < 10 ? km.toFixed(1) + ' km' : Math.round(km) + ' km';
    }

    function drawTools() {
      clear(tools);
      if (!mode) { tools.className = 'zd-tools hidden'; return; }
      tools.className = 'zd-tools';
      var kinds = [];
      if (mode.suggest) kinds.push(['found', 'Found area']);
      kinds.push(['circle', 'Circle'], ['square', 'Square']);
      if (!small || mode.shape === 'points' || mode.edit) kinds.push(['points', small ? 'Points' : 'Points (by hand)']);
      var tabs = h('div', { class: 'zd-tabs', role: 'tablist', 'aria-label': 'Shape' });
      kinds.forEach(function (k) {
        add(tabs, h('button', { type: 'button', role: 'tab', class: 'zd-tab' + (mode.shape === k[0] ? ' on' : ''), 'aria-selected': mode.shape === k[0] ? 'true' : 'false', text: k[1], onclick: function () {
          if (mode.shape === k[0]) return;
          if (k[0] === 'points' && mode.shape !== 'points' && !mode.obj && !mode.edit) { setShape('points', { fresh: true }); return; }
          setShape(k[0]);
        } }));
      });
      var tip = {
        found: 'This is the area we found. Drag the white points to adjust the edge.',
        circle: small ? 'Drag the circle to move it. Use Size to make it bigger or smaller.' : 'Drag the circle to move it. Drag its edge, or use Size, to make it bigger or smaller.',
        square: 'Drag the square to move it. Drag a corner, or use Size, to change it.',
        points: mode.draw ? (mode.draw.length < 3 ? 'Tap the map around the area (' + mode.draw.length + ' of at least 3 points).' : mode.draw.length + ' points. Keep tapping to follow the edge, then save.') : 'Drag the white points to move the edge. Drag a small middle point to add a corner.',
      }[mode.shape];
      add(tools, [tabs, h('span', { class: 'small', text: tip })]);
      if (mode.shape === 'found' && mode.suggest.length > 1) {
        var c = mode.suggest[mode.idx];
        add(tools, h('div', { class: 'zd-bar' },
          h('button', { class: 'btn sm', type: 'button', text: '‹', 'aria-label': 'Previous match', onclick: function () { mode.idx = (mode.idx - 1 + mode.suggest.length) % mode.suggest.length; setShape('found', { bounds: null }); } }),
          h('span', { class: 'small grow', text: (mode.idx + 1) + ' of ' + mode.suggest.length + ': ' + c.label.split(',').slice(0, 2).join(',') + ' · about ' + c.km2 + ' km²' }),
          h('button', { class: 'btn sm', type: 'button', text: '›', 'aria-label': 'Next match', onclick: function () { mode.idx = (mode.idx + 1) % mode.suggest.length; setShape('found', { bounds: null }); } })));
      }
      if (mode.shape === 'circle' || mode.shape === 'square') {
        mode.slider = h('input', { type: 'range', min: '0.5', max: '40', step: '0.5', 'aria-label': 'Size' });
        mode.sizeOut = h('output', { class: 'zd-size-out' });
        mode.slider.addEventListener('input', function () { setSize(+mode.slider.value); mode.sizeOut.textContent = (+mode.slider.value).toFixed(1) + ' km'; });
        add(tools, h('label', { class: 'zd-size' }, h('span', { class: 'small', text: mode.shape === 'circle' ? 'Size (radius)' : 'Size (half width)' }), mode.slider, mode.sizeOut));
        syncSize();
      }
      var n = toPath().length;
      var bar = h('div', { class: 'zd-bar' });
      var name = null;
      if (!mode.edit) {
        name = h('input', { type: 'text', maxlength: 100, placeholder: 'Zone name, e.g. Hotel Zone', value: mode.name || '' });
        name.addEventListener('input', function () { mode.name = name.value; saveBtn.disabled = n < 3 || !name.value.trim(); });
        add(bar, name);
      }
      if (mode.draw) add(bar, h('button', { class: 'btn', type: 'button', text: 'Undo point', disabled: !mode.draw.length, onclick: undoPoint }));
      add(bar, h('button', { class: 'btn', type: 'button', text: 'Cancel', onclick: function () { stopMode(); if (mode === null) paintAll(); } }));
      var saveBtn = h('button', { class: 'btn dark', type: 'button', text: mode.edit ? 'Save shape' : 'Save zone', disabled: n < 3 || (!mode.edit && !(mode.name || '').trim()), onclick: function () {
        var pts = toPath().map(function (p) { return [p.lat(), p.lng()]; });
        if (pts.length < 3) return;
        saveBtn.disabled = true;
        var req = mode.edit ? api('PUT', '/zones/' + mode.edit, { polygon: pts }) : api('POST', '/zones', { airport_id: airport.id, name: name.value, polygon: pts });
        var nm = name ? name.value : '';
        req.then(function (d) { stopMode(); saved(d, mode === null && nm ? nm + ' saved. Now give it a price.' : 'Shape saved.'); }).catch(function (e) { saveBtn.disabled = false; fail(e); });
      } });
      add(bar, saveBtn);
      add(tools, bar);
      if (mode.draw && mode.draw.length >= 3 && name && !name.value) setTimeout(function () { name.focus(); }, 0);
    }

    function beginNew(kind) {
      if (mode) stopMode();
      mode = { name: '', listen: [], dots: [] };
      Object.keys(polys).forEach(function (id) { polys[id].setOptions({ clickable: false }); });
      if (kind === 'points') setShape('points', { fresh: true }); else setShape(kind, { bounds: startBounds(), fit: false });
      if (small) mapBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    function startDraw() { beginNew('points'); }
    function addPoint(p) {
      if (!mode || !mode.draw) return;
      mode.draw.push(p);
      mode.line.setPath(mode.draw.concat(mode.draw.length > 2 ? [mode.draw[0]] : []));
      mode.dots.push(new google.maps.Marker({ map: map, position: p, clickable: false,
        icon: { path: google.maps.SymbolPath.CIRCLE, scale: 4, fillColor: '#E07A1F', fillOpacity: 1, strokeColor: '#FFFFFF', strokeWeight: 1 } }));
      drawTools();
    }
    function undoPoint() {
      if (!mode || !mode.draw || !mode.draw.length) return;
      mode.draw.pop();
      var d = mode.dots.pop(); if (d) d.setMap(null);
      mode.line.setPath(mode.draw.concat(mode.draw.length > 2 ? [mode.draw[0]] : []));
      drawTools();
    }
    function startSuggest(list, query) {
      if (mode) stopMode();
      mode = { suggest: list, idx: 0, name: query.replace(/,.*$/, ''), listen: [], dots: [] };
      Object.keys(polys).forEach(function (id) { polys[id].setOptions({ clickable: false }); });
      setShape('found', { bounds: null });
      if (small) mapBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    function startEdit(z) {
      if (mode) stopMode();
      mode = { edit: z.id, listen: [], dots: [] };
      Object.keys(polys).forEach(function (id) { polys[id].setOptions({ clickable: false }); });
      setShape('points', { path: z.polygon.map(function (p) { return new google.maps.LatLng(p[0], p[1]); }) });
      if (small) mapBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    function stopMode() {
      if (mode) {
        clearShape();
        if (mode.edit && polys[mode.edit]) polys[mode.edit].setOptions({ visible: true, editable: false });
      }
      mode = null;
      if (map) { map.setOptions({ draggableCursor: null }); Object.keys(polys).forEach(function (id) { polys[id].setOptions({ clickable: true }); }); }
      drawTools(); drawSide();
    }
    function rename(z) {
      var n = window.prompt('New name for ' + z.name, z.name);
      if (!n || n.trim() === z.name) return;
      api('PUT', '/zones/' + z.id, { name: n }).then(function (d) { saved(d, 'Renamed.'); }).catch(fail);
    }
    function removeZone(z) {
      if (!window.confirm('Delete ' + z.name + '? Travelers will no longer find you there.')) return;
      api('DELETE', '/zones/' + z.id).then(function (d) { saved(d, z.name + ' deleted.'); }).catch(fail);
    }

    function paint() {
      ours.forEach(function (z) {
        if (!polys[z.id]) return;
        var on = !!chosen[z.id];
        polys[z.id].setOptions({ fillColor: on ? '#FBA53E' : '#FFFFFF', fillOpacity: on ? 0.45 : 0.2, strokeWeight: on ? 2 : 1, strokeColor: '#15171C' });
      });
    }
    function paintAll() {
      Object.keys(polys).forEach(function (id) { polys[id].setMap(null); });
      labels.forEach(function (l) { l.setMap(null); });
      polys = {}; labels = [];
      var b = new google.maps.LatLngBounds();
      me.zones.forEach(function (z) {
        var path = z.polygon.map(function (p) { return { lat: p[0], lng: p[1] }; });
        path.forEach(function (p) { b.extend(p); });
        var poly = new google.maps.Polygon(z.own
          ? { map: map, paths: path, strokeColor: '#1F6B35', strokeWeight: 2, fillColor: '#2E9E55', fillOpacity: 0.35, zIndex: 3 }
          : { map: map, paths: path, strokeColor: '#15171C', strokeOpacity: 0.9, zIndex: 1 });
        if (!z.own) poly.addListener('click', function () { if (mode) return; chosen[z.id] = !chosen[z.id]; if (z._cb) z._cb.checked = chosen[z.id]; paint(); });
        poly.addListener('click', function (e) { if (mode && mode.draw) addPoint(e.latLng); });
        polys[z.id] = poly;
        if (z.own) {
          var c = path.reduce(function (a, p) { return { lat: a.lat + p.lat / path.length, lng: a.lng + p.lng / path.length }; }, { lat: 0, lng: 0 });
          labels.push(new google.maps.Marker({ map: map, position: c, clickable: false, icon: { path: google.maps.SymbolPath.CIRCLE, scale: 0 }, label: { text: z.name, color: '#15171C', fontSize: '12px', fontWeight: '700' } }));
        }
      });
      if (!b.isEmpty()) map.fitBounds(b, 30);
      paint();
    }

    drawSide(); drawTools();
    loadMaps().then(function () {
      map = new google.maps.Map(mapBox, { center: { lat: parseFloat(airport.lat), lng: parseFloat(airport.lng) }, zoom: 10, mapTypeControl: false, streetViewControl: false, clickableIcons: false, gestureHandling: 'greedy' });
      map.addListener('click', function (e) { if (mode && mode.draw) addPoint(e.latLng); });
      paintAll(); drawSide();
      api('GET', '/zones/nearby').then(function (r) {
        var mineNames = me.zones.map(function (z) { return z.name.toLowerCase(); });
        nearby = (r.zones || []).map(function (z) { z.used = mineNames.indexOf(z.name.toLowerCase()) >= 0; return z; });
        nearby.forEach(function (z) {
          if (z.used) return;
          var poly = new google.maps.Polygon({ map: map, paths: z.polygon.map(function (p) { return { lat: p[0], lng: p[1] }; }), strokeColor: '#6B7280', strokeOpacity: 0.8, strokeWeight: 1, fillColor: '#9CA3AF', fillOpacity: 0.08, zIndex: 0 });
          poly.addListener('click', function (e) {
            if (mode && mode.draw) { addPoint(e.latLng); return; }
            if (mode) return;
            if (window.confirm('Add ' + z.name + ' (drawn for ' + z.from + ') to your zones?')) copyZone(z);
          });
          nearPolys.push(poly);
        });
        drawSide();
      }).catch(function () {});
    }).catch(function (e) {
      clear(mapBox);
      add(mapBox, h('div', { class: 'atc-nomap' }, h('p', { text: e.message === 'nokey' ? 'The map is not available right now. Please try again later.' : e.message })));
    });
  }

  /* ---------- Prices ---------- */

  function viewPriceList() {
    add(app, head('Upload your price list', 'The fastest way to set up: your vehicles, zones and prices from one file. Afterwards, check your vehicles (add each car), the shapes of your zones on the map, and any missing price.'));
    add(app, airportBar());
    var box = h('div', { class: 'pe-root' });
    add(app, box);
    window.ATCPrices.mount(box, {
      api: api, base: '/prices', who: 'provider', h1: false, upload: true, toast: toast, fail: fail, airportId: me.airport && me.airport.id, vehiclesUrl: C.base + 'vehicles/', vehiclesGo: 'vehicles',
      onSaved: function () { api('GET', '/me').then(function (d) { me = d; nav(); }); }
    });
  }

  function viewPrices() {
    var ps = me.steps.prices;
    add(app, airportBar());
    if (ps && ps.missing) {
      add(app, h('section', { class: 'card pad warn', 'data-tour': 'missing' }, h('h2', { text: ps.missing + ' one-way price' + (ps.missing === 1 ? '' : 's') + ' still missing' }),
        h('p', { class: 'small', text: 'Every zone you serve needs a price for every vehicle category you sell. Travelers can only book where there is a price.' }),
        h('ul', { class: 'small', style: 'margin:0;padding-left:18px' }, ps.missing_list.map(function (m) { return h('li', { text: m.zone + ' · ' + m.vehicle }); })),
        ps.missing > ps.missing_list.length ? h('p', { class: 'small atc-muted', text: 'and ' + (ps.missing - ps.missing_list.length) + ' more.' }) : null));
    }
    var box = h('div', { class: 'pe-root' });
    add(app, box);
    window.ATCPrices.mount(box, {
      api: api, base: '/prices', who: 'provider', h1: true, toast: toast, fail: fail, airportId: me.airport && me.airport.id, vehiclesUrl: C.base + 'vehicles/', vehiclesGo: 'vehicles',
      onSaved: function () { api('GET', '/me').then(function (d) { me = d; nav(); }); }
    });
  }

  /* ---------- Documents ---------- */

  function viewDocuments() {
    add(app, head('Documents', 'Upload a PDF or a photo. We check each one within two working days and remind you 30 days before it expires.'));
    me.doc_types.forEach(function (t) {
      var docs = me.documents.filter(function (d) { return d.type === t.type; });
      var latest = docs[0];
      var file = h('input', { type: 'file', accept: 'application/pdf,image/jpeg,image/png,image/webp,image/heic,.heic' });
      var exp = h('input', { type: 'date' });
      var btn = h('button', { class: 'btn dark', type: 'submit', text: latest ? 'Upload a new one' : 'Upload' });
      var form = h('form', { class: 'grid3 align-end', onsubmit: function (e) {
        e.preventDefault();
        if (!file.files.length) { file.focus(); return; }
        var f = file.files[0];
        if (f.size > 10 * 1024 * 1024) { fail(new Error('This file is ' + (f.size / 1048576).toFixed(1) + ' MB. Files up to 10 MB, please: take a photo of the page, or email it to ' + (C.support || 'us') + '.')); return; }
        var fd = new FormData();
        fd.append('type', t.type); fd.append('expires_on', exp.value); fd.append('file', f);
        btn.disabled = true; btn.textContent = 'Uploading…';
        upload('/documents', fd, function (pct) { btn.textContent = 'Uploading… ' + pct + '%'; })
          .then(function (d) { saved(d, 'Uploaded. We will review it.'); }).catch(fail)
          .then(function () { btn.disabled = false; btn.textContent = 'Upload'; });
      } }, field('File (PDF or photo, up to 10 MB)', file), field('Expires on (if it has a date)', exp), h('div', { class: 'atc-actions' }, btn));
      var chip = latest ? h('span', { class: 'chip ' + ({ approved: 'green', rejected: 'red', pending: 'orange' }[latest.status] || 'grey'), text: { approved: 'Approved', rejected: 'Not accepted', pending: 'Under review' }[latest.status] || latest.status }) : h('span', { class: 'chip grey', text: t.required ? 'Required' : 'Optional' });
      add(app, h('section', { class: 'card pad' },
        h('div', { class: 'row-head' }, h('div', null, h('h2', { text: t.name }), h('p', { class: 'atc-muted', text: t.hint })), chip),
        latest ? h('p', { class: 'small' }, h('a', { href: latest.url, target: '_blank', rel: 'noopener', text: latest.original_name }),
          ' · sent ' + latest.created_at.slice(0, 10) + (latest.expires_on ? ' · expires ' + latest.expires_on : '') + (latest.status === 'rejected' && latest.note ? ' · ' + latest.note : '')) : null,
        form));
    });
  }

  /* ---------- Payout ---------- */

  var ISO = 'AD AE AF AG AI AL AM AO AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BW BY BZ CA CD CF CG CH CI CK CL CM CN CO CR CU CV CW CY CZ DE DJ DK DM DO DZ EC EE EG ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GT GU GW GY HK HN HR HT HU ID IE IL IM IN IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NG NI NL NO NP NR NZ OM PA PE PF PG PH PK PL PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SI SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TG TH TJ TL TM TN TO TR TT TV TW TZ UA UG US UY UZ VA VC VE VG VI VN VU WS XK YE ZA ZM ZW'.split(' ');
  var CURRENCIES = ['USD', 'MXN', 'EUR', 'GBP', 'CAD', 'AUD', 'CHF', 'DOP', 'CRC', 'COP', 'PEN', 'CLP', 'ARS', 'BRL', 'THB', 'IDR', 'INR', 'AED', 'SGD', 'JPY', 'CNY', 'HKD', 'ZAR', 'TRY', 'EGP', 'MAD', 'NZD', 'SEK', 'NOK', 'DKK', 'PLN', 'CZK', 'HUF'];
  var EURO = 'AT BE CY DE EE ES FI FR GR HR IE IT LT LU LV MT NL PT SI SK'.split(' ');
  function countryName(cc) {
    try { return new Intl.DisplayNames(['en'], { type: 'region' }).of(cc) || cc; } catch (e) { return cc; }
  }
  function localCurrency(cc) {
    var map = { MX: 'MXN', US: 'USD', GB: 'GBP', CA: 'CAD', AU: 'AUD', CH: 'CHF', DO: 'DOP', CR: 'CRC', CO: 'COP', PE: 'PEN', CL: 'CLP', AR: 'ARS', BR: 'BRL', TH: 'THB', ID: 'IDR', IN: 'INR', AE: 'AED', SG: 'SGD', JP: 'JPY', CN: 'CNY', HK: 'HKD', ZA: 'ZAR', TR: 'TRY', EG: 'EGP', MA: 'MAD', NZ: 'NZD', SE: 'SEK', NO: 'NOK', DK: 'DKK', PL: 'PLN', CZ: 'CZK', HU: 'HUF' };
    return EURO.indexOf(cc) >= 0 ? 'EUR' : (map[cc] || 'USD');
  }

  function viewPayout() {
    var p = me.payout;
    var ibanList = String(p.iban_countries || '').split(' ');
    var startCc = p.country || (me.provider.country || '').toUpperCase() || 'MX';
    var method = h('select', null,
      h('option', { value: 'bank', selected: p.method !== 'wise' && p.method !== 'paypal', text: 'Bank transfer' }),
      h('option', { value: 'wise', selected: p.method === 'wise', text: 'Wise' }),
      h('option', { value: 'paypal', selected: p.method === 'paypal', text: 'PayPal' }));
    var country = h('select', null, ISO.map(function (cc) { return { cc: cc, n: countryName(cc) }; }).sort(function (a, b) { return a.n.localeCompare(b.n); })
      .map(function (c) { return h('option', { value: c.cc, selected: c.cc === startCc, text: c.n }); }));
    var curStart = p.set ? p.currency : localCurrency(startCc);
    var currency = h('select', null, (CURRENCIES.indexOf(curStart) < 0 ? [curStart].concat(CURRENCIES) : CURRENCIES).map(function (c) { return h('option', { value: c, selected: c === curStart, text: c }); }));
    var holder = h('input', { type: 'text', value: p.holder || '', autocomplete: 'off' });
    var bank = h('input', { type: 'text', value: p.bank || '' });
    var account = h('input', { type: 'text', autocomplete: 'off', placeholder: p.set && p.last4 ? 'ending ' + p.last4 + ' (type again to change)' : '' });
    var swift = h('input', { type: 'text', value: p.swift || '', autocomplete: 'off', maxlength: 11, placeholder: '8 or 11 characters' });
    var routing = h('input', { type: 'text', inputmode: 'numeric', value: p.routing || '', autocomplete: 'off', maxlength: 9, placeholder: '9 digits' });
    var email = h('input', { type: 'email', value: p.email || '' });
    var accLabel = h('span'), emailLabel = h('span');
    var accField = h('label', { class: 'field' }, accLabel, account);
    var swiftLabel = h('span'), swiftHelp = h('small');
    var swiftField = h('label', { class: 'field' }, swiftLabel, swift, swiftHelp);
    var routingField = field('Routing number (ABA)', routing);
    var bankRow = h('div', null, h('div', { class: 'grid2' }, field('Bank name', bank), accField), h('div', { class: 'grid2' }, swiftField, routingField));
    var emailRow = h('div', null, h('div', { class: 'grid2' }, h('label', { class: 'field' }, emailLabel, email)));
    var note = h('p', { class: 'small atc-muted' });
    function scheme() {
      var cc = country.value;
      return cc === 'MX' ? 'clabe' : (cc === 'US' ? 'aba' : (ibanList.indexOf(cc) >= 0 ? 'iban' : 'swift'));
    }
    function sync() {
      var m = method.value, sc = scheme();
      bankRow.classList.toggle('hidden', m !== 'bank');
      emailRow.classList.toggle('hidden', m === 'bank');
      emailLabel.textContent = m === 'paypal' ? 'Email of your PayPal account' : 'Email of your Wise account';
      accLabel.textContent = { clabe: 'CLABE (18 digits)', aba: 'Account number', iban: 'IBAN', swift: 'Account number' }[sc];
      account.placeholder = p.set && p.last4 ? 'ending ' + p.last4 + ' (type again to change)' : { clabe: '18 digits', aba: '', iban: 'e.g. ' + country.value + '00 0000 0000 0000 0000', swift: '' }[sc];
      bank.placeholder = sc === 'clabe' ? 'BBVA, Santander…' : 'Your bank';
      swiftField.classList.toggle('hidden', sc === 'aba');
      swiftLabel.textContent = sc === 'clabe' ? 'SWIFT / BIC code (optional)' : 'SWIFT / BIC code';
      swiftHelp.textContent = sc === 'clabe' ? 'Needed only for international wires, for example BBVAMXMM for BBVA México. Your bank shows it in its app or on its website.' : 'The bank’s international code, 8 or 11 characters. Your bank shows it in its app or on its website.';
      routingField.classList.toggle('hidden', sc !== 'aba');
      note.textContent = m === 'paypal' ? 'PayPal charges a fee on each payment it receives and converts currencies at its own rate. Bank transfer or Wise is usually cheaper.'
        : (m === 'wise' ? 'Wise is the cheapest way for us to pay you abroad. Your Wise account receives the money in the currency you pick.'
        : 'Stored encrypted. After saving, we only ever show the last 4 digits.');
    }
    method.addEventListener('change', sync);
    country.addEventListener('change', function () { if (!p.set) currency.value = CURRENCIES.indexOf(localCurrency(country.value)) >= 0 ? localCurrency(country.value) : 'USD'; sync(); });
    sync();
    var btn = h('button', { class: 'btn dark', type: 'submit', text: 'Save payout details' });
    var savedText = p.set ? (p.method === 'wise' ? 'Wise · ' + p.email : (p.method === 'paypal' ? 'PayPal · ' + p.email : (p.bank ? p.bank + ' · ' : '') + 'ending ' + p.last4)) + ' · ' + p.currency : '';
    // Stripe Connect: shown only once our team opened it.
    var stripeBox = h('div');
    api('GET', '/connect').then(function (st) {
      if (!st.on) return;
      var go = h('button', { type: 'button', class: 'btn dark', text: st.state === 'none' ? 'Get paid by Stripe' : 'Continue with Stripe', onclick: function () {
        go.disabled = true;
        api('POST', '/connect').then(function (r) { window.location.href = r.url; }).catch(function (x) { go.disabled = false; fail(x); });
      } });
      var msg = st.state === 'ready' ? 'Your Stripe account is ready: we send your payouts there, in US dollars; Stripe converts to your currency.' : st.state === 'pending' ? 'Stripe still needs some details from you before it can pay you.' : 'Faster payouts: Stripe sends the money to your bank, and you can follow each transfer. It takes about 5 minutes (identity and bank account).';
      add(stripeBox, h('section', { class: 'card pad' }, h('h2', { text: 'Get paid by Stripe' }), h('p', { class: 'atc-muted', text: msg }), st.state === 'ready' ? h('span', { class: 'chip green', text: 'Ready' }) : h('div', { class: 'atc-actions' }, go)));
    }).catch(function () {});
    var fees = h('section', { class: 'card pad' }, h('h2', { text: 'Transfer fees' }),
      h('p', { text: 'We send the amount you get paid for each trip as it is (for example USD 75 on a USD 100 trip), with no deduction on our side. We don’t cover any fee: whatever PayPal, Wise, your bank, intermediary banks (SWIFT) or a currency conversion charge is yours and comes out of what reaches you.' }),
      h('p', { class: 'small atc-muted', text: 'So include these fees in the prices you set in Prices. Wise and local bank transfers usually cost less than PayPal or an international SWIFT wire.' }));
    add(app, [head('Payout details', 'We pay you on the 10th of each month for the trips completed the month before, by bank transfer, Wise or PayPal.'), stripeBox, fees,
      p.set ? h('p', { class: 'chip green', text: 'Saved: ' + savedText }) : null,
      h('form', { class: 'card pad', autocomplete: 'off', onsubmit: function (e) {
        e.preventDefault();
        if (method.value === 'bank' && !account.value && p.set) { toast('Type the full account number again to change your details.', true); return; }
        btn.disabled = true;
        api('PUT', '/payout', { method: method.value, country: country.value, currency: currency.value, holder: holder.value, bank: bank.value, account: account.value, swift: swift.value, routing: routing.value, email: email.value })
          .then(function (d) { saved(d, 'Payout details saved.'); }).catch(fail).then(function () { btn.disabled = false; });
      } },
        h('div', { class: 'grid2' }, field('How we pay you', method), field('Country of your account', country)),
        h('div', { class: 'grid2' }, field('Account holder (as the bank or PayPal has it)', holder), field('Currency you want to receive', currency)),
        bankRow, emailRow, note,
        h('div', { class: 'atc-actions' }, btn))]);
  }

  /* ---------- Agreement ---------- */

  function viewAgreement() {
    var p = me.provider, ag = me.agreement;
    var current = !!p.agreement_accepted_at && p.agreement_version === ag.version;
    var box = h('input', { type: 'checkbox' });
    var btn = h('button', { class: 'btn dark', type: 'button', disabled: true, text: 'Accept version ' + ag.version });
    box.addEventListener('change', function () { btn.disabled = !box.checked; });
    btn.addEventListener('click', function () {
      api('POST', '/agreement').then(function (d) { saved(d, 'Agreement accepted. We emailed you a copy.'); }).catch(fail);
    });
    add(app, head('Provider agreement', 'Version ' + ag.version + ' · last updated ' + ag.updated));
    add(app, h('section', { class: 'card pad' + (current ? '' : ' warn') },
      current
        ? h('p', { class: 'chip green', text: 'Accepted on ' + p.agreement_accepted_at.slice(0, 16).replace('T', ' ') + ' UTC, version ' + p.agreement_version })
        : h('div', { class: 'stack' },
            h('h2', { text: p.agreement_accepted_at ? 'A new version to accept' : 'Accept the agreement' }),
            p.agreement_accepted_at ? h('p', { class: 'small', text: 'You accepted version ' + p.agreement_version + '. Read the key points below and accept the new version.' }) : null,
            h('div', { class: 'atc-actions' }, h('label', { class: 'tick' }, box, 'I have read and accept the Provider Agreement on behalf of ' + p.name + '.'), btn)),
      h('p', { class: 'small atc-muted', text: 'The same agreement is public at ' }, h('a', { href: ag.url, target: '_blank', rel: 'noopener', text: 'Provider Agreement' }), current ? '. We emailed you a copy when you accepted it.' : '.')));
    add(app, h('section', { class: 'card pad agreement' },
      h('h2', { text: 'The key points' }),
      h('ul', null, ag.key.map(function (t) { return h('li', { text: t }); })),
      h('p', { class: 'small atc-muted', text: 'These points summarize the agreement below. The full text is what applies.' })));
    add(app, h('section', { class: 'card pad agreement' },
      h('h2', { text: 'The full agreement' }),
      ag.sections.map(function (sec) { return [h('h3', { text: sec[0] }), sec[1].map(function (t) { return h('p', { text: t }); })]; })));
  }

  /* ---------- Account ---------- */

  function viewAccount() {
    var a = me.account;
    var newEmail = h('input', { type: 'email', autocomplete: 'email' });
    var pwE = h('input', { type: 'password', autocomplete: 'current-password' });
    var eBtn = h('button', { class: 'btn dark', type: 'submit', text: 'Send confirmation link' });
    var cur = h('input', { type: 'password', autocomplete: 'current-password' });
    var nw = h('input', { type: 'password', minlength: 10, autocomplete: 'new-password' });
    var pBtn = h('button', { class: 'btn dark', type: 'submit', text: 'Change password' });
    add(app, [
      head('Account', 'How you sign in to the portal.'),
      alertsCard('provider'),
      h('form', { class: 'card pad', onsubmit: function (e) {
        e.preventDefault(); eBtn.disabled = true;
        api('POST', '/account/email', { email: newEmail.value, current: pwE.value })
          .then(function (d) { saved(d, 'Check ' + d.account.pending_email + ' and click the link to confirm.'); }).catch(fail).then(function () { eBtn.disabled = false; });
      } },
        h('h2', { text: 'Sign-in email' }),
        h('p', null, 'You sign in with ', h('strong', { text: a.email }), '.'),
        a.pending_email ? h('p', { class: 'chip orange', text: 'Waiting for you to confirm ' + a.pending_email + ' (link sent, valid 24 hours)' }) : null,
        h('div', { class: 'grid2' }, field('New sign-in email', newEmail), field('Your current password', pwE)),
        h('p', { class: 'small atc-muted', text: 'We send a link to the new address. Your email only changes when you click it. The email for bookings is under Company.' }),
        h('div', { class: 'atc-actions' }, eBtn)),
      h('form', { class: 'card pad', onsubmit: function (e) {
        e.preventDefault(); pBtn.disabled = true;
        api('POST', '/account/password', { current: cur.value, new: nw.value })
          .then(function () { cur.value = ''; nw.value = ''; toast('Password changed.'); }).catch(fail).then(function () { pBtn.disabled = false; });
      } },
        h('h2', { text: 'Password' }),
        h('div', { class: 'grid2' }, field('Current password', cur), field('New password (at least 10 characters)', nw)),
        h('div', { class: 'atc-actions' }, pBtn)),
      closeCard()
    ]);
  }

  /* Close the account: at once with no rides booked, otherwise after the last booked ride. */
  function closeCard() {
    var st = me.closure || {};
    var c = st.closure;
    function day(utc) { return utc ? new Date(utc.replace(' ', 'T') + 'Z').toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : ''; }
    function done(d, msg) { me.closure = d; toast(msg); clear(app); viewAccount(); }
    if (c && c.state === 'closed') {
      return h('section', { class: 'card pad' }, h('h2', { text: 'Account closed' }),
        h('p', { text: 'Your account was closed on ' + day(c.closed_at) + '. Travelers can no longer book you and your directory profile is offline.' }),
        h('p', { class: 'small atc-muted', text: 'Money we owe you is paid on the usual payout date. To come back, write to us.' }));
    }
    if (c && c.state === 'closing') {
      var keep = h('button', { class: 'btn dark', type: 'button', text: 'Keep my account open', onclick: function () {
        keep.disabled = true;
        api('DELETE', '/account/close').then(function (d) { done(d, 'Your account stays open and travelers can book you again.'); }).catch(function (x) { keep.disabled = false; fail(x); });
      } });
      return h('section', { class: 'card pad' }, h('h2', { text: 'Your account is closing' }),
        h('p', { class: 'chip orange', text: 'Travelers can no longer book you' }),
        h('p', { text: st.upcoming ? 'You still have ' + st.upcoming + ' booked ride' + (st.upcoming === 1 ? '' : 's') + ', the last one on ' + day(st.last) + '. Please do them as booked, or hand back any you can’t do. Your account then closes by itself.' : 'Your account closes within the hour.' }),
        h('div', { class: 'atc-actions' }, keep));
    }
    var reasons = st.reasons || {};
    var why = h('select', { required: true }, [h('option', { value: '', text: 'Choose a reason' })].concat(Object.keys(reasons).map(function (k) { return h('option', { value: k, text: reasons[k] }); })));
    var note = h('textarea', { rows: 3, maxlength: 2000, placeholder: 'Anything we could have done better? (optional)' });
    var sure = h('input', { type: 'checkbox' });
    var btn = h('button', { class: 'btn danger', type: 'submit', text: st.upcoming ? 'Stop new bookings and close' : 'Close my account' });
    var box = h('form', { class: 'stack', hidden: true, onsubmit: function (e) {
      e.preventDefault();
      if (!why.value) { toast('Please choose a reason.', true); return; }
      if (!sure.checked) { toast('Please tick the box to confirm.', true); return; }
      btn.disabled = true;
      api('POST', '/account/close', { reason: why.value, note: note.value }).then(function (d) {
        done(d, d.closure && d.closure.state === 'closed' ? 'Your account is closed.' : 'Your listing is off. Your account closes after your last ride.');
      }).catch(function (x) { btn.disabled = false; fail(x); });
    } },
      h('p', { text: st.upcoming
        ? 'You have ' + st.upcoming + ' booked ride' + (st.upcoming === 1 ? '' : 's') + ' (the last on ' + day(st.last) + '). If you close now, travelers stop booking you at once, you do the rides already booked (or hand back any you can’t do), and your account closes by itself after the last one.'
        : 'You have no booked rides, so your account closes at once: travelers can no longer book you and your directory profile goes offline.' }),
      h('p', { class: 'small atc-muted', text: 'Money we owe you is paid on the usual payout date, and you can still sign in to see your statements.' }),
      field('Why are you leaving?', why), field('Tell us more', note),
      h('label', { class: 'check' }, sure, h('span', { text: ' I want to close the account of ' + ((me.provider && me.provider.name) || 'my company') + '.' })),
      h('div', { class: 'atc-actions' }, btn));
    var open = h('button', { class: 'btn', type: 'button', text: 'Close my account…', onclick: function () { box.hidden = false; open.hidden = true; } });
    return h('section', { class: 'card pad' }, h('h2', { text: 'Close your account' }),
      h('p', { class: 'small atc-muted', text: 'Stop working with Airport Transportation and take your listing offline.' }),
      h('div', null, open), box);
  }

  /* ---------- Extras ---------- */

  function extrasEditor(get, save, intro) {
    var box = h('div', { class: 'stack' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    var units = { per_booking: 'per booking', per_ride: 'per ride', per_item: 'each' };
    function draw(d) {
      clear(box);
      var pct = d.commission_bp / 100;
      // One click: offer the three car seats at the suggested prices (they can change each price after).
      var seats = d.items.filter(function (x) { return x.group === 'safety'; });
      var seatsOff = seats.filter(function (x) { return !x.on; });
      if (seats.length && seatsOff.length) {
        var go = h('button', { class: 'btn dark', type: 'button', text: 'Offer car seats (' + seatsOff.map(function (x) { return x.name.replace(/ car seat| seat/i, ''); }).join(', ') + ')', onclick: function () {
          go.disabled = true;
          seatsOff.reduce(function (p, x) { return p.then(function () { return save(x.id, { on: 1, retail: x.retail !== null && x.retail > 0 ? x.retail / 100 : x.suggested / 100, max_qty: x.max_qty }); }); }, Promise.resolve())
            .then(function () { toast('Car seats are on. Change any price below.'); return get(); }).then(draw).catch(function (e) { go.disabled = false; fail(e); });
        } });
        add(box, h('section', { class: 'card pad warn' }, h('strong', { text: 'Families ask for car seats more than anything else.' }),
          h('p', { class: 'small', style: 'margin:4px 0 10px', text: 'Without them, travelers with a baby can only send a request, and we have to check with you by email. Switch them on at the suggested prices in one click; you can change the prices after.' }), go));
      }
      add(box, h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
        h('thead', null, h('tr', null, ['Extra', 'Offer it', 'Suggested retail price (USD)', 'Amount you will get paid', 'Max per booking', ''].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
        h('tbody', null, d.items.map(function (x) {
          var on = h('input', { type: 'checkbox', checked: x.on });
          var ret = h('input', { type: 'number', min: 1, step: '1', value: x.retail !== null ? x.retail / 100 : '', placeholder: (x.suggested / 100) + ' suggested', style: 'max-width:130px' });
          var get = h('input', { type: 'number', min: 1, step: '0.01', value: x.provider !== null ? (x.provider / 100).toFixed(2) : '', style: 'max-width:130px' });
          ret.addEventListener('input', function () { get.value = ret.value ? (ret.value * (1 - pct / 100)).toFixed(2) : ''; });
          get.addEventListener('input', function () { ret.value = get.value ? Math.round(get.value / (1 - pct / 100)) : ''; });
          var max = h('select', null, Array.from({ length: x.max_qty }, function (_, i) { return h('option', { value: i + 1, selected: x.my_max === i + 1, text: String(i + 1) }); }));
          var btn = h('button', { class: 'btn', type: 'button', text: 'Save', onclick: function () {
            btn.disabled = true;
            save(x.id, { on: on.checked ? 1 : 0, retail: ret.value, max_qty: max.value }).then(function (nd) { toast(on.checked ? x.name + ' is on.' : x.name + ' is off.'); draw(nd); }).catch(function (e) { btn.disabled = false; fail(e); });
          } });
          return h('tr', null, h('td', null, h('strong', { text: x.name }), h('div', { class: 'small atc-muted', text: units[x.unit] + (x.description ? ' · ' + x.description : '') })), h('td', null, on), h('td', null, ret), h('td', null, get), h('td', null, x.max_qty > 1 ? max : '1'), h('td', null, btn));
        }))))), h('p', { class: 'small atc-muted', text: 'Our commission on extras is ' + pct + '%, as on transfers. Per ride: a child seat on a round trip counts twice. Travelers add extras on the details step; you see them on the booking and in your payout with the ride.' }));
    }
    get().then(draw).catch(fail);
    add(app, [head('Extras', intro), box]);
  }
  function viewExtras() {
    extrasEditor(function () { return api('GET', '/extras'); }, function (id, body) { return api('POST', '/extras/' + id, body); }, 'Child seats, a supermarket stop, drinks: switch on what you can bring and set your price. Most travelers add something.');
  }

  /* ---------- Tickets ---------- */

  var tTypes = { traveler_no_show: 'Traveler didn’t show up', schedule: 'Flight or schedule problem', overcharge: 'Payment or price problem', lost_item: 'Lost item', complaint: 'Complaint about the traveler', provider: 'Question for our team', other: 'Something else' };
  function newTicket(booking, onDone) {
    var type = h('select', null, Object.keys(tTypes).map(function (k) { return h('option', { value: k, selected: k === (booking ? 'other' : 'provider'), text: tTypes[k] }); }));
    var subj = booking ? null : h('input', { type: 'text', maxlength: 200, placeholder: 'Short title' });
    var body = h('textarea', { rows: 4, placeholder: 'Tell us what happened' });
    var btn = h('button', { class: 'btn dark', type: 'submit', text: 'Send to our team' });
    return h('form', { class: 'card pad', style: 'gap:10px', onsubmit: function (e) {
      e.preventDefault(); btn.disabled = true;
      api('POST', '/tickets', { booking: booking || '', type: type.value, subject: subj ? subj.value : '', body: body.value })
        .then(function (t) { toast('Sent. We answer within 48 hours, the same day if the trip is soon.'); onDone(t); }).catch(function (x) { btn.disabled = false; fail(x); });
    } }, h('strong', { text: booking ? 'Report a problem with this booking' : 'Write to our team' }), field('About', type), subj ? field('Title', subj) : null, field('Message', body), h('div', null, btn));
  }
  function reportBox(number) {
    var box = h('div', { hidden: true });
    return h('section', { class: 'card pad' }, h('div', { class: 'atc-actions', style: 'justify-content:space-between' }, h('h2', { text: 'A problem with this booking?' }),
      h('button', { class: 'link', type: 'button', text: 'Report it to our team', onclick: function () { box.hidden = !box.hidden; if (!box.firstChild) add(box, newTicket(number, function (t) { go('tickets/' + t.id); })); } })), box);
  }
  function viewTickets() {
    var form = h('div', { hidden: true });
    var list = h('section', { class: 'card pad' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    add(app, [head('Tickets', 'Problems and questions between you and our team. To report a problem with a booking, open the booking.'),
      h('div', null, h('button', { class: 'btn dark', type: 'button', text: 'Write to our team', onclick: function () { form.hidden = !form.hidden; if (!form.firstChild) add(form, newTicket('', function (t) { go('tickets/' + t.id); })); } })),
      form, list]);
    api('GET', '/tickets').then(function (rows) {
      clear(list);
      if (!rows.length) { add(list, h('p', { class: 'atc-muted', text: 'No tickets.' })); return; }
      add(list, h('div', { class: 'rows' }, rows.map(function (t) {
        return h('a', { class: 'row', href: C.base + 'tickets/' + t.id + '/', 'data-go': 'tickets/' + t.id },
          h('span', null, h('strong', { text: t.ref + ' · ' + t.subject }), h('div', { class: 'small atc-muted', text: (t.booking ? 'Booking ' + t.booking + ' · ' : '') + 'updated ' + t.updated })),
          h('span', { class: 'chip ' + (t.open ? (t.status_name === 'Waiting for your reply' ? 'orange' : 'blue') : 'grey'), text: t.status_name }));
      })));
    }).catch(fail);
  }
  function viewTicket(id) {
    add(app, h('p', { class: 'atc-muted', text: 'Loading…' }));
    api('GET', '/tickets/' + id).then(function draw(t) {
      clear(app);
      var text = h('textarea', { rows: 4 });
      var send = h('button', { class: 'btn dark', type: 'button', text: 'Send', onclick: function () {
        send.disabled = true; api('POST', '/tickets/' + id, { body: text.value }).then(function (n) { toast('Sent.'); draw(n); }).catch(function (x) { send.disabled = false; fail(x); });
      } });
      add(app, [h('a', { class: 'back', href: C.base + 'tickets/', 'data-go': 'tickets', text: '← Tickets' }),
        head(t.ref + ' · ' + t.subject, (t.booking ? 'Booking ' + t.booking + ' · ' : '') + t.type_name + ' · ' + t.status_name),
        h('section', { class: 'card pad' }, h('ol', { class: 'thread' }, t.messages.map(function (m) {
          return h('li', { class: 'msg ' + m.author }, h('div', { class: 'small atc-muted strong', text: m.name + ' · ' + m.when + ' UTC' }), h('div', { class: 'body', text: m.body }));
        })), t.open ? [field('Your reply', text), h('div', null, send)] : h('p', { class: 'atc-muted', text: 'This ticket is closed. Write a new one if you need us.' }))]);
    }).catch(fail);
  }

  /* ---------- start ---------- */

  api('GET', '/me').then(function (d) { me = d; route(); }).catch(function (e) {
    clear(app); add(app, h('p', { class: 'chip red', text: 'Could not load the portal: ' + e.message }));
  });
})();
