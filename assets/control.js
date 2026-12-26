/* ATCOM Booking Engine · control panel (/control). Plain JS, no build step.
 * Every text from the server goes in with textContent, never innerHTML. */
(function () {
  'use strict';

  var C = window.ATC || {};
  var app = document.getElementById('atc-app');
  var state = { boot: null, airportId: null, zones: [], zoneId: null, map: null, mapReady: null };

  /* ---------- helpers ---------- */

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
    return fetch(C.rest + path, opts).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) {
        if (!res.ok) throw new Error((data && data.message) || ('Error ' + res.status));
        return data;
      });
    });
  }

  var toastTimer;
  function toast(msg, bad) {
    var t = document.getElementById('atc-toast');
    t.textContent = msg;
    t.className = 'show' + (bad ? ' bad' : '');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.className = ''; }, 3500);
  }
  function fail(e) { toast(e.message || String(e), true); }

  function money(bp) { return (bp / 100).toFixed(bp % 100 ? 2 : 0) + '%'; }
  function zoneName(id) {
    var z = state.zones.find(function (x) { return x.id === id; });
    return z ? z.name : 'No zone';
  }

  /* ---------- routing ---------- */

  function path() {
    var base = new URL(C.base).pathname;
    var p = location.pathname.indexOf(base) === 0 ? location.pathname.slice(base.length) : '';
    return p.replace(/^\/+|\/+$/g, '');
  }
  function go(p) { history.pushState({}, '', C.base + p + (p ? '/' : '')); route(); }
  window.addEventListener('popstate', route);

  // World clocks under the header: spread around the globe, updated every 15 seconds.
  (function clocks() {
    var box = document.getElementById('atc-clocks');
    if (!box || !window.Intl) return;
    var cities = [['Los Angeles', 'America/Los_Angeles'], ['Cancún', 'America/Cancun'], ['Paris', 'Europe/Paris'], ['Dubai', 'Asia/Dubai'], ['Hong Kong', 'Asia/Hong_Kong'], ['Sydney', 'Australia/Sydney']];
    var mine = Intl.DateTimeFormat().resolvedOptions().timeZone;
    var cells = cities.map(function (c) {
      var t = h('strong', { class: 'ck-t' }), d = h('span', { class: 'ck-d' });
      add(box, h('div', { class: 'ck' + (c[1] === mine ? ' me' : '') }, h('span', { class: 'ck-c', text: c[0] }), t, d));
      return { tz: c[1], t: t, d: d };
    });
    function tick() {
      var now = new Date();
      var here = now.toLocaleDateString('en-CA', { timeZone: mine });
      cells.forEach(function (c) {
        c.t.textContent = now.toLocaleTimeString('en-GB', { timeZone: c.tz, hour: '2-digit', minute: '2-digit' });
        var day = now.toLocaleDateString('en-CA', { timeZone: c.tz });
        c.d.textContent = now.toLocaleDateString('en-GB', { timeZone: c.tz, weekday: 'short' }) + (day < here ? ' · yesterday' : day > here ? ' · tomorrow' : '');
      });
    }
    tick();
    setInterval(tick, 15000);
  })();
  var topSearch = document.querySelector('.atc-search');
  if (topSearch) topSearch.addEventListener('submit', function (e) {
    e.preventDefault();
    var q = topSearch.querySelector('input').value.trim();
    history.pushState({}, '', C.base + 'providers/' + (q ? '?q=' + encodeURIComponent(q) : ''));
    route();
  });
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-go]');
    // Ctrl/Cmd/Shift-click or middle-click: let the browser open a new tab or window.
    if (a && !(e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1)) { e.preventDefault(); go(a.getAttribute('data-go')); }
  });
  document.querySelectorAll('a[data-view]').forEach(function (a) {
    a.addEventListener('click', function (e) { e.preventDefault(); go(a.getAttribute('data-view')); });
  });


  /* One-line explanation under every tab bar for the tab that is open (Noel, 3 Dec 2026). Key: "Page title|Tab", or "Tab" alone. */
  var PILL_HELP = {
    'Bookings|All': 'Every booking, paid or not, newest first.',
    'Coming up': 'Paid bookings with a ride still to come.',
    'No provider': 'Paid bookings whose ride has no real provider yet (still on the Local partner placeholder). Give the ride to a company.',
    'Paid': 'Bookings the traveler has paid.',
    'Not paid': 'Bookings started but not paid yet (held). Reminders and follow-ups go from here; twins show when they booked again.',
    'Cancelled': 'Bookings cancelled by the traveler or by us.',
    'Providers|All': 'Every transport company on the platform, whatever its status.',
    'Live': 'Approved and selling: travelers can book them today.',
    'Pending': 'Signed up or imported but not approved yet (documents, prices or agreement missing).',
    'Not invited yet': 'Companies we added that never got a portal invitation.',
    'Invited, no password yet': 'Got the portal invitation but never set a password or signed in.',
    'Using the portal': 'Signed in to the portal at least once.',
    'Links to us': 'Their website links to AirportTransportation.com (checked automatically).',
    'Website, no link to us': 'They have a website but no link to us yet: ask for one.',
    'Live providers (email A)': 'Old-site providers now live on the new platform, for the email to live providers.',
    'Applied, never answered (email C)': 'Applied on the old site and never answered our emails.',
    'Former providers without prices (email B)': 'Old-site providers with no prices on the new platform yet.',
    'Affiliates|All': 'Every affiliate, whatever its status.',
    'To review': 'Applied to the affiliate program and waiting for our approval.',
    'Approved': 'Active affiliates: their links earn commission.',
    'Paused': 'Paused: their links still work, but they earn nothing new.',
    'Declined': 'Not accepted, or asked to leave the program.',
    'Quote requests|Open': 'Travelers asked for a price we couldn’t show online: get a price from a local company and send it.',
    'Booked': 'The traveler booked from our price.',
    'Closed': 'Closed without a booking.',
    'Quote requests|All': 'Every price request.',
    'Tickets|Open': 'Problems still open with a traveler or a provider.',
    'Urgent or overdue': 'Open tickets that are urgent or past their answer time. Do these first.',
    'Waiting on us': 'The last message is from the traveler or provider: it’s our turn to answer.',
    'Money on hold': 'Tickets holding a payout or a refund until they’re solved.',
    'Resolved': 'Solved and closed.',
    'Tickets|All': 'Every ticket.',
    'Still on a placeholder': 'Pages still using a generic image: give them their own photo.',
    'Have their own photo': 'Pages with their own image.',
    'Page images|All': 'Every page with its image.',
    'Local companies|All': 'Every local company we found, at every airport.',
    'Invited': 'Got our invitation to join (or claim their profile).',
    'Not invited': 'Found but not contacted yet.',
    'No email': 'No email address found: contact them by phone, WhatsApp or their website form.',
    'Answered or joined': 'Sent us a price, is signing up, or already joined.',
    'With prices': 'We have their prices (sent by email or found on their site).',
    'Platforms (price reference)': 'Booking platforms we watch only to compare prices, not to invite.',
    'By country': 'Where the people searching are, by country (from their connection), and which countries book.',
    'By page': 'Where on our site the search started or the visit began: blog, home, booking page, route page…',
    'By source': 'Where the visitor came from: Google, a link, an affiliate, direct.',
    'By device': 'Phone, tablet or computer.',
    'Card failures': 'Payments that failed and why (bank declined, authentication…). Follow up with these travelers.',
    'By airport': 'Searches per airport and how many found something to book.',
    'By zone': 'Searches per destination zone at each airport.',
    'Nothing to sell': 'Searches that found no vehicle: missing prices, zones or providers.',
    'Top destinations': 'The hotels and places people search for most.',
    'Not served': 'Places people searched that no zone covers yet.',
    'Top bookings': 'Which airports, providers and affiliates bring the most bookings.',
    'Traveler count': 'How many travelers per search: couples, families, groups.'
  };
  var pillHelpQueued = false;
  function pillHelp() {
    pillHelpQueued = false;
    var h1 = document.querySelector('.atc-head h1');
    var page = h1 ? h1.textContent.trim() : '';
    document.querySelectorAll('.pe-pills, .pe-bar').forEach(function (bar) {
      if (bar.querySelector('.cov-help')) return; // Coverage writes its own
      var next = bar.nextElementSibling;
      var help = next && next.classList && next.classList.contains('pill-help') ? next : null;
      var on = bar.querySelector(':scope > .pe-pill.on'); // only the bar that holds the tabs itself
      var label = on ? on.textContent.replace(/[\s·(]*\d[\d,]*\)?\s*$/, '').trim() : '';
      var txt = label ? (PILL_HELP[page + '|' + label] || PILL_HELP[label] || '') : '';
      if (!txt) { if (help) help.remove(); return; }
      if (!help) {
        help = document.createElement('p');
        help.className = 'small atc-muted pill-help';
        help.style.margin = '6px 2px 10px';
        bar.parentNode.insertBefore(help, bar.nextSibling);
      }
      if (help.textContent !== txt) help.textContent = txt;
    });
  }
  new MutationObserver(function () { if (!pillHelpQueued) { pillHelpQueued = true; requestAnimationFrame(pillHelp); } }).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });

  function route() {
    var parts = path().split('/');
    if (parts[0] === 'searches') parts[0] = 'insights'; // the menu calls this page "Searches"
    document.querySelectorAll('a[data-view]').forEach(function (a) {
      a.classList.toggle('on', a.getAttribute('data-view') === (parts[0] === 'import' ? 'providers' : parts[0]));
    });
    if (parts[0] === 'providers' && parts[1] === 'onboarding') return viewOnboarding();
    if (parts[0] === 'providers' && parts[1] && parts[2] === 'extras') return viewProviderExtras(parseInt(parts[1], 10));
    if (parts[0] === 'providers' && parts[1] && parts[2] === 'directory') return viewProviderDirectory(parseInt(parts[1], 10));
    if (parts[0] === 'providers' && parts[1]) return viewProvider(parseInt(parts[1], 10));
    if (parts[0] === 'content' && parts[1]) return viewContentAirport(parseInt(parts[1], 10));
    if (parts[0] === 'content') return viewContent();
    if (parts[0] === 'coverage') return viewCoverage();
    if (parts[0] === 'companies') return viewCompanies();
    if (parts[0] === 'directory') return viewDirectory();
    if (parts[0] === 'extras') return viewExtrasCatalog();
    if (parts[0] === 'providers') return viewProviders();
    if (parts[0] === 'import') return viewImport();
    if (parts[0] === 'zones') return viewZones();
    if (parts[0] === 'meeting') return viewMeeting();
    if (parts[0] === 'payouts') return viewPayouts();
    if (parts[0] === 'coupons') return viewCoupons();
    if (parts[0] === 'events' && parts[1]) return viewEvent(parseInt(parts[1], 10));
    if (parts[0] === 'events') return viewEvents();
    if (parts[0] === 'today') return viewToday();
    if (parts[0] === 'operations') return viewOperations();
    if (parts[0] === 'p2p') return viewP2P();
    if (parts[0] === 'insights') return viewInsights();
    if (parts[0] === 'report') return viewReport();
    if (parts[0] === 'accounting') return viewAccounting();
    if (parts[0] === 'tickets' && parts[1]) return viewTicket(parseInt(parts[1], 10));
    if (parts[0] === 'tickets') return viewTickets();
    if (parts[0] === 'quotes') return viewQuotes();
    if (parts[0] === 'images') return viewImages();
    if (parts[0] === 'api') return viewApiKeys();
    if (parts[0] === 'brand') return viewBrand();
    if (parts[0] === 'affiliates' && parts[1]) return viewAffiliate(parseInt(parts[1], 10));
    if (parts[0] === 'affiliates') return viewAffiliates();
    if (parts[0] === 'airports') return viewAirports();
    if (parts[0] === 'bookings' && parts[1]) return viewBooking(parts[1]);
    if (parts[0] === 'bookings') return viewBookings();
    return viewDashboard();
  }

  /* ---------- Brand kit ---------- */

  function viewBrand() {
    clear(app);
    var box = h('div', null, h('p', { class: 'atc-muted', text: 'Loading…' }));
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Brand kit' }),
        h('p', { class: 'atc-muted', text: 'Logos, the brand manual and the business details to copy into listings, press releases and partner forms. Team only. The details and profile links here also feed the company data Google reads on the homepage.' }))),
      box
    ]);
    function copyBtn(text) {
      return h('button', { type: 'button', class: 'link', text: 'Copy', onclick: function () {
        (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () { toast('Copied.'); }).catch(function () { toast('Select the text and copy it by hand.', true); });
      } });
    }
    function kb(n) { return n ? (n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.round(n / 1024) + ' KB') : ''; }
    function render(r) {
      clear(box);
      var d = r.details;
      // Files: built-in logos first, then what the team uploaded.
      function tile(f, removable) {
        var img = f.preview ? h('img', { src: f.preview, alt: '', loading: 'lazy', style: 'max-width:100%;max-height:110px;object-fit:contain' })
          : h('div', { class: 'atc-muted', style: 'font-size:28px;font-weight:800', text: (f.type || '').indexOf('pdf') > -1 ? 'PDF' : 'FILE' });
        var info = [f.width && f.height ? f.width + '×' + f.height : '', kb(f.size)].filter(Boolean).join(' · ');
        return h('div', { class: 'card pad', style: 'gap:8px' },
          h('div', { style: 'display:flex;align-items:center;justify-content:center;min-height:120px;border-radius:10px;padding:8px;background:' + (f.dark ? '#15171C' : '#F4F2EE') }, img),
          h('strong', { text: f.label || f.name || '' }),
          info ? h('small', { class: 'atc-muted', text: info }) : null,
          h('div', { class: 'atc-actions' },
            h('a', { class: 'link', href: f.url, target: '_blank', rel: 'noopener', download: '', text: 'Download' }),
            copyBtn(f.url),
            removable ? h('button', { type: 'button', class: 'link danger', text: 'Remove from kit', onclick: function (e) {
              if (!confirm('Take "' + (f.label || f.name) + '" out of the brand kit? The file stays in the media library.')) return;
              e.target.disabled = true;
              api('DELETE', '/brand/files/' + f.id).then(function (x) { toast('Removed.'); render(x); }).catch(fail);
            } }) : null));
      }
      var grid = h('div', { class: 'grid3' }, r.builtin.map(function (f) { return tile(f, false); }), r.files.map(function (f) { return tile(f, true); }));
      var fileIn = h('input', { type: 'file', accept: '.png,.jpg,.jpeg,.webp,.pdf' });
      var label = h('input', { type: 'text', maxlength: 190, placeholder: 'e.g. Stacked logo with .com, PNG, light background' });
      var upBtn = h('button', { class: 'btn dark', type: 'submit', text: 'Add to the kit' });
      var up = h('form', { class: 'card pad', onsubmit: function (e) {
        e.preventDefault();
        if (!fileIn.files.length) { toast('Choose a file first.', true); return; }
        var fd = new FormData(); fd.append('file', fileIn.files[0]); fd.append('label', label.value);
        upBtn.disabled = true; upBtn.textContent = 'Uploading…';
        api('POST', '/brand/files', fd, true).then(function (x) { toast('Added.'); render(x); }).catch(function (er) { upBtn.disabled = false; upBtn.textContent = 'Add to the kit'; fail(er); });
      } }, h('h2', { text: 'Add a logo or a manual' }),
        h('p', { class: 'atc-muted', text: 'PNG, JPG, WebP or PDF, up to 20 MB. Files go to the media library, so each one has a direct link anyone on the team (or Claude) can open.' }),
        h('div', { class: 'grid3' }, field('File', fileIn), field('What it is', label)), h('div', { class: 'atc-actions' }, upBtn));

      // Business details: each with a copy button; editable below.
      var facts = [
        ['Name', d.name], ['Online name', d.alt_name], ['Website', d.website], ['Email', d.email], ['Phone (WhatsApp)', d.phone],
        ['Address', d.street + ', ' + d.city + ', ' + d.region + ' ' + d.postal + ', United States'], ['Founded', d.founded], ['Team size', d.team_size],
        ['Tagline', d.tagline], ['Short description', d.short], ['Three reasons', d.reasons], ['Long description', d.long]
      ];
      var factRows = h('div', { class: 'scroll' }, h('table', null, h('tbody', null, facts.map(function (f) {
        return h('tr', null, h('th', { text: f[0], style: 'width:160px;vertical-align:top' }), h('td', { style: 'white-space:pre-line' }, f[1] || '—'), h('td', { style: 'width:60px;vertical-align:top' }, f[1] ? copyBtn(f[1]) : null));
      }))));
      var profRows = h('ul', { style: 'margin:0;padding-left:18px' }, r.profiles.map(function (u) { return h('li', null, h('a', { href: u, target: '_blank', rel: 'noopener', text: u })); }));

      var inputs = {};
      function inp(k, multi, rows) {
        inputs[k] = multi ? h('textarea', { rows: rows || 4 }) : h('input', { type: 'text' });
        inputs[k].value = d[k] || '';
        return inputs[k];
      }
      var saveBtn = h('button', { class: 'btn dark', type: 'submit', text: 'Save details' });
      var edit = h('form', { class: 'card pad', onsubmit: function (e) {
        e.preventDefault(); saveBtn.disabled = true;
        var body = {}; Object.keys(inputs).forEach(function (k) { body[k] = inputs[k].value; });
        api('POST', '/brand', body).then(function (x) { toast('Saved.'); render(x); }).catch(function (er) { saveBtn.disabled = false; fail(er); });
      } },
        h('h2', { text: 'Edit the details' }),
        h('div', { class: 'grid3' }, field('Name', inp('name')), field('Online name', inp('alt_name')), field('Website', inp('website')),
          field('Email', inp('email')), field('Phone', inp('phone')), field('Founded (year)', inp('founded')),
          field('Street', inp('street')), field('City', inp('city')), field('State', inp('region')),
          field('ZIP code', inp('postal')), field('Country code', inp('country')), field('Team size', inp('team_size'))),
        field('Tagline', inp('tagline')),
        field('Short description', inp('short', true, 3)),
        field('Long description', inp('long', true, 10)),
        field('Three reasons', inp('reasons', true, 3), 'One per line.'),
        field('Company profiles (structured data)', inp('same_as', true, 8), 'One link per line. These go into the homepage company data for Google (sameAs). Visitors do not see them.'),
        field('Google Business Profile (Miami) link', inp('maps_url'), 'The Google Maps link of the Miami listing. Added to the profiles above.'),
        field('Colors', inp('colors', true, 3)), field('Fonts', inp('fonts', true, 2)), field('Logo rules', inp('logo_rules', true, 5)),
        h('div', { class: 'atc-actions' }, saveBtn));

      var colorChips = h('div', { class: 'atc-actions' }, (d.colors.match(/#[0-9A-Fa-f]{6}/g) || []).map(function (c) {
        return h('span', { style: 'display:inline-flex;align-items:center;gap:8px' }, h('span', { style: 'width:28px;height:28px;border-radius:8px;border:1px solid #0002;background:' + c }), h('code', { text: c }), copyBtn(c));
      }));

      // Local offices (Google Business Profiles): shown on their airport booking page and the contact page.
      var locs = (r.locations || []).map(function (l) { return Object.assign({}, l); });
      var locBox = h('div', { class: 'stack' });
      var LF = [['city', 'City'], ['iata', 'Airport'], ['name', 'Name as on Google'], ['street', 'Street'], ['locality', 'Town'], ['region', 'State'], ['postal', 'Postal code'], ['country', 'Country code'], ['phone', 'Phone as on Google'], ['maps', 'Google Maps link'], ['page', 'Booking page']];
      function drawLocs() {
        clear(locBox);
        locs.forEach(function (l, i) {
          var row = h('div', { class: 'card pad', style: 'gap:8px' });
          var on = h('input', { type: 'checkbox' }); on.checked = !!l.on; on.onchange = function () { l.on = on.checked; };
          var typ = h('select', null, ['LocalBusiness', 'TravelAgency'].map(function (t) { var o = h('option', { value: t, text: t }); if (l.type === t) o.selected = true; return o; })); typ.onchange = function () { l.type = typ.value; };
          var h24 = h('input', { type: 'checkbox' }); h24.checked = l.hours === '24h'; h24.onchange = function () { l.hours = h24.checked ? '24h' : ''; };
          add(row, [h('div', { class: 'grid3' }, LF.map(function (f) { var x = h('input', { type: 'text' }); x.value = l[f[0]] || ''; x.oninput = function () { l[f[0]] = x.value; }; return field(f[1], x); }), field('Google category', typ)),
            h('div', { class: 'atc-actions' }, h('label', null, on, ' Shown on the site'), h('label', null, h24, ' Open 24 hours'),
              h('button', { type: 'button', class: 'link danger', text: 'Remove', onclick: function () { if (confirm('Remove the ' + (l.city || 'new') + ' office?')) { locs.splice(i, 1); drawLocs(); } } }))]);
          add(locBox, row);
        });
      }
      drawLocs();
      var locSave = h('button', { class: 'btn dark', type: 'button', text: 'Save offices', onclick: function () {
        locSave.disabled = true;
        api('POST', '/brand', { locations: locs }).then(function (x) { toast('Saved.'); render(x); }).catch(function (er) { locSave.disabled = false; fail(er); });
      } });
      var locCard = h('section', { class: 'card pad' }, h('h2', { text: 'Local offices (Google Business Profiles)' }),
        h('p', { class: 'atc-muted', text: 'Each office shows as "Our office in {city}" on its airport booking page (with the data Google reads), and in a list on the contact page under the Miami main office. Name, address and phone must be exactly as on the Google profile. Without a Google Maps link, the map button searches the name and address.' }),
        locBox, h('div', { class: 'atc-actions' }, h('button', { type: 'button', class: 'btn', text: 'Add an office', onclick: function () { locs.push({ on: true, type: 'LocalBusiness', name: 'Airport Transportation' }); drawLocs(); } }), locSave));

      add(box, [
        h('section', { class: 'card pad' }, h('h2', { text: 'Logos and files' }), grid),
        up,
        h('section', { class: 'card pad' }, h('h2', { text: 'Colors and fonts' }), colorChips, h('p', { style: 'white-space:pre-line;margin:0', text: d.colors }), h('p', { style: 'margin:0', text: d.fonts }), h('h3', { text: 'Logo rules' }), h('p', { style: 'white-space:pre-line;margin:0', text: d.logo_rules })),
        h('section', { class: 'card pad' }, h('h2', { text: 'Business details' }), factRows),
        h('section', { class: 'card pad' }, h('h2', { text: 'Company profiles (' + r.profiles.length + ')' }), d.maps_url ? null : h('p', { class: 'atc-muted', text: 'Missing: the Google Maps link of the Miami listing. Add it below.' }), profRows),
        locCard,
        edit
      ]);
    }
    api('GET', '/brand').then(render).catch(fail);
  }

  /* ---------- Events (weddings, groups): page, code, bookings, arrivals ---------- */

  function eventForm(ev, done) {
    ev = ev || {};
    var f = {};
    function inp(k, type, ph) { f[k] = h('input', { type: type || 'text', placeholder: ph || '' }); f[k].value = ev[k] || ''; return f[k]; }
    var kind = h('select', null, ['weddings', 'corporate', 'conferences', 'bachelor-bachelorette', 'birthdays', 'family-reunions', 'sports-teams', 'other'].map(function (k) { var o = h('option', { value: k, text: k.replace(/-/g, ' ') }); if (ev.kind === k) o.selected = true; return o; }));
    var noindex = h('input', { type: 'checkbox' }); noindex.checked = ev.id ? !!ev.noindex : true;
    var redirect = h('input', { type: 'checkbox' }); redirect.checked = ev.id ? !!ev.redirect : true;
    var archived = h('input', { type: 'checkbox' }); archived.checked = ev.status === 'archived';
    var notes = h('textarea', { rows: 3 }); notes.value = ev.notes || '';
    var btn = h('button', { class: 'btn dark', type: 'submit', text: ev.id ? 'Save event' : 'Create event' });
    return h('form', { class: 'card pad', style: 'gap:10px', onsubmit: function (e) {
      e.preventDefault(); btn.disabled = true;
      var body = { name: f.name.value, kind: kind.value, page: f.page.value, code: f.code.value, airport: f.airport.value, dest: f.dest.value, date_from: f.date_from.value, date_to: f.date_to.value, redirect_to: f.redirect_to.value, contact: f.contact.value, email: f.email.value, guests: f.guests.value, notes: notes.value, noindex: noindex.checked, redirect: redirect.checked, status: archived.checked ? 'archived' : 'active' };
      api('POST', '/events' + (ev.id ? '/' + ev.id : ''), body).then(function (r) { toast('Saved.'); done(r); }).catch(function (er) { btn.disabled = false; fail(er); });
    } },
      h('h2', { text: ev.id ? 'Edit the event' : 'New event' }),
      h('div', { class: 'grid3' }, field('Name', inp('name', 'text', 'Alaina & Isaac wedding')), field('Kind of event', kind), field('Guests', inp('guests', 'number')),
        field('Event page', inp('page', 'text', '/events/alaina-isaac-wedding/'), 'A page you made under /events/.'), field('Discount code', inp('code', 'text', 'ALAINAISAAC'), 'Made in Discount codes (limit it to the airport and travel dates there).'), field('Airport (IATA)', inp('airport', 'text', 'CUN')),
        field('Venue or hotel', inp('dest', 'text', 'Hotel name or address')), field('First day (arrivals)', inp('date_from', 'date')), field('Last day (returns)', inp('date_to', 'date')),
        field('Organizer', inp('contact')), field('Organizer email', inp('email', 'email')), field('After the event, send visitors to', inp('redirect_to', 'text', '/events/'))),
      field('Notes (for us)', notes),
      h('div', { class: 'atc-actions' }, h('label', null, noindex, ' Hide from Google'), h('label', null, redirect, ' 301 to the page above after the last day'), ev.id ? h('label', null, archived, ' Archived') : null),
      h('p', { class: 'small atc-muted', text: 'The event page gets a booking box already filled in (airport, venue, dates). Every booking made after visiting the page, or with the code, is counted here.' }),
      h('div', { class: 'atc-actions' }, btn));
  }

  function viewEvents() {
    clear(app);
    var list = h('div', { class: 'stack' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    var formBox = h('div');
    add(app, [h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Events' }), h('p', { class: 'atc-muted', text: 'Weddings, company trips and other groups: each event has its page under /events/ and its discount code. Bookings, revenue and the arrivals list per event. Event requests from the /events/ form arrive in Quotes.' })),
      h('button', { class: 'btn dark', type: 'button', text: 'New event', onclick: function () { clear(formBox); add(formBox, eventForm(null, function (r) { go('events/' + r.id); })); } })), formBox, list]);
    api('GET', '/events').then(function (d) {
      clear(list);
      if (!d.events.length) { add(list, h('p', { class: 'atc-muted', text: 'No events yet.' })); return; }
      add(list, h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
        h('thead', null, h('tr', null, ['Event', 'Dates', 'Code', 'Bookings', 'Revenue', 'Page'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
        h('tbody', null, d.events.map(function (e) {
          return h('tr', null,
            h('td', null, h('a', { href: C.base + 'events/' + e.id + '/', 'data-go': 'events/' + e.id, text: e.name }), h('div', { class: 'small atc-muted', text: [e.kind, e.airport, e.guests ? e.guests + ' guests' : '', e.status === 'archived' ? 'archived' : (e.over ? 'over' : '')].filter(Boolean).join(' · ') })),
            h('td', { class: 'small', text: (e.date_from || '–') + ' → ' + (e.date_to || '–') }),
            h('td', null, e.code ? h('code', { text: e.code }) : '–'),
            h('td', { text: String(e.bookings) + (e.unpaid ? ' (+' + e.unpaid + ' unpaid)' : '') }),
            h('td', { text: cash(e.revenue) }),
            h('td', { class: 'small' }, e.url ? h('a', { href: e.url, target: '_blank', rel: 'noopener', text: 'Open ↗' }) : '–', e.noindex ? h('div', { class: 'atc-muted', text: 'hidden from Google' }) : null));
        }))))));
    }).catch(fail);
  }

  function viewEvent(id) {
    clear(app);
    var box = h('div', { class: 'stack' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    add(app, [h('a', { class: 'back', href: C.base + 'events/', 'data-go': 'events', text: '← Events' }), box]);
    function draw(e) {
      clear(box);
      var arr = e.arrivals || [];
      var csv = function () {
        var rows = [['Date and time', 'Direction', 'Name', 'Phone', 'Passengers', 'Bags', 'Flight', 'From', 'To', 'Provider', 'Booking']].concat(arr.map(function (a) { return [a.pickup_at, a.direction, a.name, a.phone, a.pax, a.bags, a.flight, a.from, a.to, a.provider, a.number]; }));
        var text = rows.map(function (r) { return r.map(function (x) { return '"' + String(x == null ? '' : x).replace(/"/g, '""') + '"'; }).join(','); }).join('\n');
        var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([text], { type: 'text/csv' })); a.download = 'arrivals-' + (e.code || e.id) + '.csv'; a.click();
      };
      add(box, [
        h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: e.name }), h('p', { class: 'atc-muted', text: [e.kind, e.airport, e.dest, (e.date_from || '?') + ' → ' + (e.date_to || '?'), e.guests ? e.guests + ' guests' : ''].filter(Boolean).join(' · ') }))),
        h('div', { class: 'grid3' },
          h('div', { class: 'card pad' }, h('small', { class: 'atc-muted', text: 'Paid bookings' }), h('strong', { style: 'font-size:26px', text: String(e.bookings) }), e.unpaid ? h('small', { class: 'atc-muted', text: e.unpaid + ' started, not paid' }) : null),
          h('div', { class: 'card pad' }, h('small', { class: 'atc-muted', text: 'Revenue' }), h('strong', { style: 'font-size:26px', text: cash(e.revenue) }), e.discounts ? h('small', { class: 'atc-muted', text: 'after ' + cash(e.discounts) + ' of event discounts' }) : null),
          h('div', { class: 'card pad' }, h('small', { class: 'atc-muted', text: 'Link to share' }), e.share ? h('a', { href: e.share, target: '_blank', rel: 'noopener', text: e.share }) : h('span', { class: 'atc-muted', text: 'Add a page and a code.' }))),
        h('section', { class: 'card pad' }, h('div', { class: 'atc-actions', style: 'justify-content:space-between' }, h('h2', { text: 'Arrivals and returns (' + arr.length + ')' }), arr.length ? h('button', { class: 'btn', type: 'button', text: 'Download CSV (for the provider)', onclick: csv }) : null),
          arr.length ? h('div', { class: 'scroll' }, h('table', null, h('thead', null, h('tr', null, ['When', 'Ride', 'Name', 'Pax', 'Flight', 'To', 'Provider', 'Booking'].map(function (t) { return h('th', { text: t }); }))),
            h('tbody', null, arr.map(function (a) {
              return h('tr', null, h('td', { class: 'small', text: a.pickup_at || '–' }), h('td', { text: a.direction === 'arrival' ? 'Arrival' : 'Return' }), h('td', null, a.name, h('div', { class: 'small atc-muted', text: a.phone })), h('td', { text: a.pax + (a.bags ? ' · ' + a.bags + ' bags' : '') }), h('td', { text: a.flight || '–' }), h('td', { class: 'small', text: a.direction === 'arrival' ? a.to : a.from }), h('td', { class: 'small', text: a.provider || '–' }),
                h('td', null, h('a', { href: C.base + 'bookings/' + a.number + '/', 'data-go': 'bookings/' + a.number, text: a.number })));
            })))) : h('p', { class: 'atc-muted', text: 'No paid bookings yet.' })),
        (e.rows || []).length ? h('section', { class: 'card pad' }, h('h2', { text: 'All bookings' }), h('ul', { style: 'margin:0;padding-left:18px' }, e.rows.map(function (b) { return h('li', null, h('a', { href: C.base + 'bookings/' + b.number + '/', 'data-go': 'bookings/' + b.number, text: b.number }), ' · ' + b.status + ' · ' + (b.first_name + ' ' + b.last_name).trim() + ' · ' + cash(+b.total_cents)); }))) : null,
        eventForm(e, function () { api('GET', '/events/' + id).then(draw).catch(fail); })
      ]);
    }
    api('GET', '/events/' + id).then(draw).catch(fail);
  }

  /* ---------- API keys ---------- */

  function viewApiKeys() {
    clear(app);
    var list = h('div', null, h('p', { class: 'atc-muted', text: 'Loading…' }));
    var shown = h('div');
    function load() {
      api('GET', '/api-keys').then(function (r) {
        clear(list);
        if (!r.keys.length) { add(list, h('p', { class: 'atc-muted', text: 'No keys yet.' })); return; }
        add(list, h('div', { class: 'scroll' }, h('table', null,
          h('thead', null, h('tr', null, ['Name', 'Kind', 'Company', 'Key', 'Made', 'Last used', 'Webhook', ''].map(function (t) { return h('th', { text: t }); }))),
          h('tbody', null, r.keys.map(function (k) {
            return h('tr', null, h('td', { text: k.name }), h('td', { text: k.kind }), h('td', { text: k.company || '—' }), h('td', { text: k.hint }),
              h('td', { text: (k.created || '').slice(0, 10) }), h('td', { text: k.last_used ? k.last_used.slice(0, 16) : 'never' }), h('td', { text: k.webhook ? 'yes' : '' }),
              h('td', null, h('button', { type: 'button', class: 'link danger', text: 'Revoke', onclick: function (e) {
                if (!confirm('Revoke "' + k.name + '"? Anything using it stops working at once.')) return;
                e.target.disabled = true;
                api('DELETE', '/api-keys/' + k.id).then(function () { toast('Revoked.'); load(); }).catch(fail);
              } })));
          })))));
      }).catch(fail);
    }
    var name = h('input', { type: 'text', maxlength: 100, placeholder: 'e.g. cancunairporttransportations.com site' });
    var kind = h('select', null, h('option', { value: 'channel', text: 'Channel: our own site or a partner selling our rides' }), h('option', { value: 'provider', text: 'Provider: a provider’s own system' }), h('option', { value: 'operator', text: 'Operator: a company on the software subscription' }));
    var pid = h('input', { type: 'number', min: 0, placeholder: 'Provider id (for provider / operator keys)' });
    var btn = h('button', { class: 'btn dark', type: 'submit', text: 'Make a key' });
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'API keys' }), h('p', { class: 'atc-muted', text: 'Keys for /wp-json/atc/api/v1/. Providers make their own in their portal (API access). App sign-ins make app keys by themselves and are not listed here.' }))),
      h('form', { class: 'card pad', onsubmit: function (e) {
        e.preventDefault(); btn.disabled = true;
        api('POST', '/api-keys', { name: name.value, kind: kind.value, party_id: pid.value }).then(function (r) {
          clear(shown);
          var inp = h('input', { type: 'text', readonly: true, value: r.key, style: 'font-family:monospace;font-size:13px;width:100%', onfocus: function () { inp.select(); } });
          add(shown, h('div', { class: 'card pad warn' }, h('strong', { text: 'Copy the key now: it is shown only once.' }), inp));
          name.value = ''; load();
        }).catch(fail).then(function () { btn.disabled = false; });
      } }, h('h2', { text: 'New key' }), h('div', { class: 'grid3' }, field('Name', name), field('Kind', kind), field('Provider id', pid, 'Empty for channel keys.')), h('div', { class: 'atc-actions' }, btn), shown),
      h('section', { class: 'card pad' }, h('h2', { text: 'Keys in use' }), list)
    ]);
    load();
  }

  /* ---------- Extras ---------- */

  var xUnits = { per_booking: 'per booking', per_ride: 'per ride', per_item: 'each' };

  function viewExtrasCatalog() {
    clear(app);
    var list = h('div');
    var formBox = h('div');
    function form(x, groups, done) {
      x = x || {};
      var name = h('input', { type: 'text', value: x.name || '', maxlength: 190 });
      var desc = h('input', { type: 'text', value: x.description || '', maxlength: 255 });
      var grp = h('select', null, Object.keys(groups).map(function (k) { return h('option', { value: k, selected: x.group === k, text: groups[k] }); }));
      var unit = h('select', null, Object.keys(xUnits).map(function (k) { return h('option', { value: k, selected: x.unit === k, text: xUnits[k] }); }));
      var max = h('input', { type: 'number', min: 1, max: 10, value: x.max_qty || 1, style: 'max-width:100px' });
      var sug = h('input', { type: 'number', min: 0, step: '1', value: x.suggested ? x.suggested / 100 : '', style: 'max-width:120px' });
      var sort = h('input', { type: 'number', value: x.sort || 999, style: 'max-width:100px' });
      var st = h('select', null, h('option', { value: 'active', selected: x.status !== 'off', text: 'On' }), h('option', { value: 'off', selected: x.status === 'off', text: 'Off (hidden everywhere)' }));
      var btn = h('button', { class: 'btn dark', type: 'submit', text: x.id ? 'Save' : 'Add to the catalog' });
      return h('form', { class: 'card pad', style: 'gap:10px', onsubmit: function (e) {
        e.preventDefault(); btn.disabled = true;
        api('POST', '/extras' + (x.id ? '/' + x.id : ''), { name: name.value, description: desc.value, group: grp.value, unit: unit.value, max_qty: max.value, suggested: sug.value, sort: sort.value, status: st.value }).then(function () { toast('Saved.'); done(); }).catch(function (er) { btn.disabled = false; fail(er); });
      } }, h('strong', { text: x.id ? 'Edit ' + x.name : 'New extra' }),
        h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Name (travelers see it)' }), name), h('label', { class: 'field' }, h('span', { text: 'Group' }), grp)),
        h('label', { class: 'field' }, h('span', { text: 'Short description' }), desc),
        h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Charged' }), unit), h('label', { class: 'field' }, h('span', { text: 'Most per booking' }), max)),
        h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Suggested price for providers (USD)' }), sug), h('label', { class: 'field' }, h('span', { text: 'Order' }), sort)),
        h('label', { class: 'field' }, h('span', { text: 'Status' }), st), h('div', null, btn));
    }
    function load() {
      api('GET', '/extras').then(function (r) {
        clear(list);
        add(list, h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
          h('thead', null, h('tr', null, ['Extra', 'Group', 'Charged', 'Max', 'Suggested', 'Status', ''].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
          h('tbody', null, r.catalog.map(function (x) {
            return h('tr', null, h('td', null, h('strong', { text: x.name }), h('div', { class: 'small atc-muted', text: x.description })), h('td', { text: r.groups[x.group] || x.group }), h('td', { text: xUnits[x.unit] }), h('td', { text: String(x.max_qty) }), h('td', { text: x.suggested ? cash(x.suggested) : '–' }),
              h('td', null, h('span', { class: 'chip ' + (x.status === 'active' ? 'green' : 'grey'), text: x.status === 'active' ? 'On' : 'Off' })),
              h('td', null, h('button', { class: 'link', type: 'button', text: 'Edit', onclick: function () { clear(formBox); add(formBox, form(x, r.groups, function () { clear(formBox); load(); })); window.scrollTo(0, 0); } })));
          }))))));
        newBtn.onclick = function () { clear(formBox); add(formBox, form(null, r.groups, function () { clear(formBox); load(); })); };
      }).catch(fail);
    }
    var newBtn = h('button', { class: 'btn dark', type: 'button', text: 'New extra' });
    add(app, [h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Extras catalog' }), h('p', { class: 'atc-muted', text: 'The extras travelers can add. Each provider switches on the ones it offers and sets its own price (in its portal, or here under the provider: Edit their extras).' })), newBtn), formBox, list]);
    load();
  }

  function viewProviderExtras(id) {
    clear(app);
    var box = h('div', { class: 'stack' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    add(app, [h('a', { class: 'back', href: C.base + 'providers/' + id + '/', 'data-go': 'providers/' + id, text: '← Provider' }), h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Their extras' }), h('p', { class: 'atc-muted', text: 'What this provider offers and at what price, as in their portal.' }))), box]);
    function draw(d) {
      clear(box);
      var pct = d.commission_bp / 100;
      add(box, h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
        h('thead', null, h('tr', null, ['Extra', 'Offered', 'Traveler pays (USD)', 'Provider gets', 'Max', ''].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
        h('tbody', null, d.items.map(function (x) {
          var on = h('input', { type: 'checkbox', checked: x.on });
          var ret = h('input', { type: 'number', min: 1, step: '1', value: x.retail !== null ? x.retail / 100 : '', placeholder: (x.suggested / 100) + ' suggested', style: 'max-width:130px' });
          var get = h('span', { text: x.provider !== null ? cash(x.provider) : '–' });
          ret.addEventListener('input', function () { get.textContent = ret.value ? 'USD ' + (ret.value * (1 - pct / 100)).toFixed(2) : '–'; });
          var max = h('input', { type: 'number', min: 1, max: x.max_qty, value: x.my_max, style: 'max-width:80px' });
          var btn = h('button', { class: 'btn', type: 'button', text: 'Save', onclick: function () { btn.disabled = true; api('POST', '/providers/' + id + '/extras/' + x.id, { on: on.checked ? 1 : 0, retail: ret.value, max_qty: max.value }).then(function (nd) { toast('Saved.'); draw(nd); }).catch(function (e) { btn.disabled = false; fail(e); }); } });
          return h('tr', null, h('td', null, h('strong', { text: x.name }), h('div', { class: 'small atc-muted', text: xUnits[x.unit] })), h('td', null, on), h('td', null, ret), h('td', null, get), h('td', null, max), h('td', null, btn));
        }))))));
    }
    api('GET', '/providers/' + id + '/extras').then(draw).catch(fail);
  }

  /* ---------- Searches (insights) ---------- */

  function rangeBar(st, onChange, periods) {
    var bar = h('div', { class: 'pe-pills', role: 'group', 'aria-label': 'Period' });
    function draw() {
      clear(bar);
      periods.forEach(function (o) {
        add(bar, h('button', { type: 'button', class: 'pe-pill' + (String(st.days) === String(o[0]) ? ' on' : ''), text: o[1], onclick: function () { st.days = o[0]; draw(); onChange(); } }));
      });
    }
    draw();
    return bar;
  }

  /* ---------- Needs you today ---------- */

  function viewToday() {
    clear(app);
    var body = h('div', { class: 'stack' });
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Needs you today' }), h('p', { class: 'atc-muted', text: 'Only what our team has to look at: rides at risk, providers we may not reach, documents, tickets, payouts and travelers who didn’t finish paying.' })),
        h('button', { class: 'btn', type: 'button', text: 'Refresh', onclick: function () { load(); } })),
      body
    ]);
    function plink(id, name) { return id ? h('a', { href: C.base + 'providers/' + id + '/', 'data-go': 'providers/' + id, text: name || ('#' + id) }) : h('span', { class: 'chip red', text: 'No provider' }); }
    function table(head, rows, empty) {
      return h('div', { class: 'scroll' }, h('table', null, h('thead', null, h('tr', null, head.map(function (t) { return h('th', { scope: 'col', text: t }); }))),
        h('tbody', null, rows.length ? rows : [h('tr', null, h('td', { colspan: head.length, class: 'atc-muted', text: empty }))])));
    }
    function card(title, tone, n, note, content) {
      return h('section', { class: 'card' }, h('div', { class: 'card-h' }, h('h2', null, title, ' ', h('span', { class: 'chip ' + (n ? tone : 'green'), text: n ? String(n) : 'All clear' }))),
        note ? h('p', { class: 'small atc-muted', style: 'padding:0 16px', text: note }) : null, content);
    }
    function reachCell(r) {
      var note = h('textarea', { rows: 2, placeholder: 'How you confirmed it: who, how, when', style: 'width:100%;min-width:180px;display:none', 'aria-label': 'Note' });
      var save = h('button', { type: 'button', class: 'btn dark', text: 'Save', style: 'display:none', onclick: function () {
        if (!note.value.trim()) { note.focus(); return; }
        save.disabled = true;
        api('POST', '/bookings/' + r.number + '/reach', { leg: r.leg, note: note.value }).then(function () { toast('Confirmed. Note saved on ' + r.number + '.'); var tr = save.closest('tr'); if (tr) tr.remove(); }).catch(function (e) { save.disabled = false; fail(e); });
      } });
      var open = h('button', { type: 'button', class: 'btn', text: 'Confirmed with them', onclick: function () { open.style.display = 'none'; note.style.display = ''; save.style.display = ''; note.focus(); } });
      return h('td', null, h('div', { style: 'display:grid;gap:6px' }, open, note, save));
    }
    function rideRows(list, withConfirm) {
      return list.map(function (r) {
        return h('tr', null, h('td', null, bookingLink(r.number), r.legacy ? h('div', { class: 'small atc-muted', text: 'old site' }) : null),
          h('td', null, h('strong', { text: r.when }), h('div', { class: 'small atc-muted', text: r.in_hours <= 0 ? 'now' : 'in ' + (r.in_hours < 48 ? r.in_hours + ' h' : Math.round(r.in_hours / 24) + ' days') })),
          h('td', null, r.airport + ' → ' + (r.place || ''), h('div', { class: 'small atc-muted', text: r.traveler + ' · ' + r.pax + ' pax' + (r.vehicle ? ' · ' + r.vehicle : '') })),
          h('td', null, plink(r.party_id, r.provider)),
          h('td', null, h('span', { class: 'chip orange', text: r.why })),
          withConfirm ? reachCell(r) : null);
      });
    }
    var bid = h('input', { type: 'number', min: 1, placeholder: 'Provider number', style: 'max-width:160px' });
    var quietBox = h('div');
    function loadQuiet() {
      api('GET', '/quiet').then(function (q) {
        clear(quietBox);
        var withRides = q.rows.filter(function (x) { return x.rides; }).length;
        var prev = h('div');
        add(quietBox, card('Quiet providers', 'orange', q.rows.length, 'Live, with prices, but they haven’t opened their portal in 21 days (or never set a password). Our own companies are left out. ' + (q.auto ? 'Automatic reminders are on: Mondays, at most once every 14 days, only to providers who are our only partner at an airport.' : 'Automatic reminders are off (Settings → Quiet providers): send them one by one here.') + (withRides ? ' ' + withRides + ' of them have upcoming rides.' : ''),
          h('div', null, prev, table(['Provider', 'City, country', 'Airports', 'Only provider at', 'Last in portal', 'Upcoming rides', 'Reminded', ''], q.rows.map(function (x) {
            var send = h('button', { class: 'link', type: 'button', text: 'Send reminder', onclick: function () {
              send.disabled = true;
              api('POST', '/quiet/' + x.party_id + '/send').then(function (res) { toast(res.sent ? 'Sent to ' + res.to + '.' : 'Not sent.', !res.sent); loadQuiet(); }).catch(function (e) { send.disabled = false; fail(e); });
            } });
            return h('tr', null, h('td', null, plink(x.party_id, x.name), h('div', { class: 'small atc-muted', text: x.email })),
              h('td', { class: 'small', text: [x.city, x.country].filter(Boolean).join(', ') || '–' }),
              h('td', { class: 'small', text: x.airports }),
              h('td', null, x.sole ? h('span', { class: 'chip red', text: x.sole.replace(/,/g, ', ') }) : h('span', { class: 'small atc-muted', text: '–' })),
              h('td', null, x.last_seen ? x.last_seen + ' (' + x.days + ' days)' : h('span', { class: 'chip ' + (x.signed_up ? 'orange' : 'red'), text: x.signed_up ? 'Never opened' : 'No password yet' })),
              h('td', { class: x.rides ? 'strong' : '', text: String(x.rides) }),
              h('td', { class: 'small', text: x.reminded || '–' }),
              h('td', null, h('button', { class: 'link', type: 'button', text: 'Preview', onclick: function () {
                api('GET', '/quiet/' + x.party_id + '/preview').then(function (m) {
                  clear(prev); add(prev, h('div', { class: 'pad' }, h('div', { class: 'small atc-muted', text: 'To ' + m.to }), h('strong', { text: m.subject }), h('pre', { style: 'white-space:pre-wrap;font:inherit;font-size:13px;background:#F7F5F1;padding:12px;border-radius:8px', text: m.text }), h('button', { class: 'link', type: 'button', text: 'Close', onclick: function () { clear(prev); } })));
                }).catch(fail);
              } }), ' · ', send));
          }), 'Every live provider opened their portal in the last 21 days.'))));
      }).catch(function () { clear(quietBox); });
    }
    function load() {
      clear(body); add(body, h('p', { class: 'atc-muted', text: 'Loading…' }));
      loadQuiet();
      api('GET', '/today').then(function (r) {
        clear(body);
        var d = r.documents;
        add(body, [
          h('p', { class: 'atc-muted', text: r.now }),
          card('Booked at an estimated price: find a provider', 'red', (r.estimates || []).length, 'The card is on hold, not charged. Give the ride to a provider in the booking: that charges it. If nobody takes it, the hold is released by itself at the time shown and the traveler is told.',
            table(['Booking', 'Pickup', 'Trip', 'Price', 'Price request', 'Hold released'], (r.estimates || []).map(function (x) {
              return h('tr', null, h('td', null, bookingLink(x.number)), h('td', { text: x.when }), h('td', null, x.route, h('div', { class: 'small atc-muted', text: x.vehicle })),
                h('td', null, cash(x.total), h('div', { class: 'small atc-muted', text: 'provider up to ' + cash(x.provider_max) })),
                h('td', null, x.quote ? h('a', { href: C.base + 'quotes/', 'data-go': 'quotes', text: x.quote }) : '–', h('div', { class: 'small atc-muted', text: x.asked + ' asked · ' + x.offers + ' price' + (x.offers === 1 ? '' : 's') + ' in' })),
                h('td', null, h('strong', { text: x.release }), x.hours_left !== null ? h('div', { class: 'small atc-muted', text: 'in ' + x.hours_left + ' h' }) : null));
            }), 'No booking is waiting for a provider.')),
          card('Rides in the next 48 hours at risk', 'red', r.unconfirmed.length, 'No provider yet, or the provider hasn’t confirmed. Call or reassign from the booking.',
            table(['Booking', 'Pickup', 'Trip', 'Provider', 'Why'], rideRows(r.unconfirmed), 'Every ride in the next 48 hours has a provider who confirmed it.')),
          card('Paid rides with a provider we may not reach', 'orange', r.reach.length, 'Rides in the next 14 days whose provider never signed in, has no payout details, has a bouncing email or no phone.',
            table(['Booking', 'Pickup', 'Trip', 'Provider', 'Why', ''], rideRows(r.reach, true), 'Every provider with a ride soon can be reached.')),
          quietBox,
          card('Tickets waiting for us', 'orange', r.tickets.length, null,
            table(['Ticket', 'Opened', 'Status'], r.tickets.map(function (t) {
              return h('tr', null, h('td', null, h('a', { class: 'strong', href: C.base + 'tickets/' + t.id + '/', 'data-go': 'tickets/' + t.id, text: t.subject })),
                h('td', { text: t.opened }), h('td', null, t.urgent ? h('span', { class: 'chip red', text: 'Urgent' }) : null, ' ', t.overdue ? h('span', { class: 'chip red', text: 'Reply overdue' }) : h('span', { class: 'chip orange', text: t.status === 'open' ? 'Open' : 'Waiting for us' })));
            }), 'No ticket is waiting for us.')),
          r.payout ? card('Payout run: ' + r.payout.label, 'blue', r.payout.providers, 'Due on ' + r.payout.pay_date + '.',
            h('div', { class: 'pad' }, h('p', null, h('strong', { text: cash(r.payout.amount) }), ' to ' + r.payout.providers + ' provider' + (r.payout.providers > 1 ? 's' : '') + (r.payout.no_details ? ' · ' + r.payout.no_details + ' without payout details' : '') + '. ', h('a', { href: C.base + 'payouts/', 'data-go': 'payouts', text: 'Open Payouts' })))) : null,
          card('Documents', 'orange', d.pending + d.expiring.length, null, h('div', null,
            h('p', { class: 'pad', style: 'margin:0' }, d.pending ? [h('strong', { text: d.pending + ' to review' }), ' · ', h('a', { href: C.base + 'providers/onboarding/', 'data-go': 'providers/onboarding', text: 'Open' })] : 'Nothing to review.'),
            d.expiring.length ? table(['Provider', 'Document', 'Expires'], d.expiring.map(function (x) { return h('tr', null, h('td', null, plink(x.party_id, x.name)), h('td', { text: x.type }), h('td', { class: 'strong', text: x.expires_on })); }), '') : null,
            d.missing.length ? h('details', { class: 'pad' }, h('summary', { text: d.missing_total + ' live providers without all required documents approved' }),
              table(['Provider', 'Missing', 'Rides soon'], d.missing.map(function (x) { return h('tr', null, h('td', null, plink(x.party_id, x.name)), h('td', { text: x.missing.join(', ') }), h('td', { class: x.rides ? 'strong' : '', text: String(x.rides) })); }), '')) : null)),
          card('Started a booking, didn’t pay (48 h)', 'blue', r.unpaid.length, 'They got the automatic reminder. A personal message or WhatsApp often saves the sale.',
            table(['Booking', 'Traveler', 'Trip', 'Price', 'Started'], r.unpaid.map(function (x) {
              return h('tr', null, h('td', null, bookingLink(x.number)), h('td', null, x.traveler, h('div', { class: 'small atc-muted', text: x.email + (x.phone ? ' · ' + x.phone : '') })),
                h('td', null, x.route, h('div', { class: 'small atc-muted', text: x.when })), h('td', { text: cash(x.total) }),
                h('td', null, x.started, x.twin && x.twin.number ? h('div', null, h('span', { class: 'chip ' + (x.twin.kind === 'paid' ? 'green' : 'grey'), text: (x.twin.kind === 'paid' ? 'Booked as ' : 'Tried again: ') + x.twin.number })) : (x.reminded ? h('div', { class: 'small atc-muted', text: 'Reminder sent' }) : null)));
            }), 'Nobody left a booking unpaid in the last 48 hours.')),
          r.signups.length ? card('New provider sign-ups (14 days)', 'blue', r.signups.length, null,
            table(['Provider', 'Country', 'Signed up'], r.signups.map(function (x) { return h('tr', null, h('td', null, plink(+x.id, x.name)), h('td', { text: x.country || '' }), h('td', { text: (x.created_at || '').slice(0, 10) })); }), '')) : null,
          card('Emails that bounce', 'orange', r.bounced.length, 'Mark a provider whose email comes back undelivered: their rides show above until the address changes.',
            h('div', null, table(['Provider', 'Since', ''], r.bounced.map(function (x) {
              return h('tr', null, h('td', null, plink(x.party_id, x.name)), h('td', { text: x.since }), h('td', null, h('button', { class: 'link', type: 'button', text: 'Clear', onclick: function () { api('POST', '/providers/' + x.party_id + '/bounced', { on: 0 }).then(load).catch(fail); } })));
            }), 'None marked.'),
              h('div', { class: 'pad atc-actions' }, bid, h('button', { class: 'btn', type: 'button', text: 'Mark email as bouncing', onclick: function () {
                if (!bid.value) return; api('POST', '/providers/' + bid.value + '/bounced', { on: 1 }).then(function () { bid.value = ''; toast('Marked.'); load(); }).catch(fail);
              } }))))
        ]);
      }).catch(fail);
    }
    load();
  }

  /* ---------- Operations (the day's rides, like CAT's operation sheet) ---------- */

  var opsStatus = {
    new: ['red', 'Not confirmed'], seen: ['orange', 'Seen, not confirmed'], accepted: ['green', 'Confirmed'],
    completed: ['grey', 'Done'], no_show: ['orange', 'No-show'], cancelled: ['grey', 'Cancelled'], held: ['grey', 'Not paid']
  };

  function viewOperations() {
    clear(app);
    var q = new URLSearchParams(location.search);
    var st = { date: q.get('date') || '', airport: q.get('airport') || '', provider: q.get('provider') || '', cancelled: q.get('cancelled') === '1', find: '', group: true, data: null, flag: '' };
    var title = h('h1', { text: 'Operations' });
    var sub = h('p', { class: 'atc-muted', text: 'Every ride of the day, in each airport’s local time. Same columns as the CAT operation sheet.' });
    var dateIn = h('input', { type: 'date', 'aria-label': 'Day', style: 'width:auto' });
    var airSel = h('select', { 'aria-label': 'Airport' });
    var provSel = h('select', { 'aria-label': 'Provider' });
    var find = h('input', { type: 'search', placeholder: 'Find a traveler, reference or hotel', 'aria-label': 'Find' });
    var canc = h('label', { class: 'small' }, h('input', { type: 'checkbox', checked: st.cancelled, onchange: function (e) { st.cancelled = e.target.checked; load(); } }), ' Show cancelled');
    var grp = h('label', { class: 'small' }, h('input', { type: 'checkbox', checked: st.group, onchange: function (e) { st.group = e.target.checked; draw(); } }), ' Group by airport');
    var sum = h('div', { class: 'ops-sum' });
    var box = h('div', { class: 'stack' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    function dayBtn(label, fn) { return h('button', { class: 'btn', type: 'button', text: label, onclick: fn }); }
    var bar = h('div', { class: 'pe-bar ops-bar' },
      h('div', { class: 'atc-actions' },
        dayBtn('◀', function () { if (st.data) { st.date = st.data.prev; load(); } }),
        dayBtn('Today', function () { st.date = ''; load(); }),
        dayBtn('Tomorrow', function () { st.date = 'tomorrow'; load(); }),
        dateIn,
        dayBtn('▶', function () { if (st.data) { st.date = st.data.next; load(); } })),
      h('div', { class: 'atc-actions' }, airSel, provSel, find, canc, grp,
        h('button', { class: 'btn', type: 'button', text: 'Download CSV', onclick: csv }),
        h('button', { class: 'btn', type: 'button', text: 'Print', onclick: function () { window.print(); } })));
    add(app, [h('div', { class: 'atc-head' }, h('div', null, title, sub)), bar, sum, box]);
    dateIn.onchange = function () { if (dateIn.value) { st.date = dateIn.value; load(); } };
    airSel.onchange = function () { st.airport = airSel.value; load(); };
    provSel.onchange = function () { st.provider = provSel.value; load(); };
    var ft; find.oninput = function () { clearTimeout(ft); ft = setTimeout(function () { st.find = find.value.trim().toLowerCase(); draw(); }, 200); };

    function keepUrl() {
      var u = new URLSearchParams();
      if (st.data) u.set('date', st.data.date);
      if (st.airport) u.set('airport', st.airport);
      if (st.provider) u.set('provider', st.provider);
      if (st.cancelled) u.set('cancelled', '1');
      history.replaceState({}, '', C.base + 'operations/?' + u.toString());
    }
    function load() {
      clear(box); add(box, h('p', { class: 'atc-muted', text: 'Loading…' }));
      var u = new URLSearchParams({ date: st.date, airport: st.airport, provider: st.provider, cancelled: st.cancelled ? '1' : '' });
      api('GET', '/operations?' + u.toString()).then(function (d) {
        st.data = d; st.date = d.date; dateIn.value = d.date;
        title.textContent = 'Operations · ' + d.label + (d.date === d.today ? ' (today)' : '');
        clear(airSel); add(airSel, h('option', { value: '', text: 'All airports' }));
        Object.keys(d.airports).forEach(function (k) { add(airSel, h('option', { value: k, selected: k === st.airport, text: k + ' (' + d.airports[k] + ')' })); });
        if (st.airport && !d.airports[st.airport]) add(airSel, h('option', { value: st.airport, selected: true, text: st.airport + ' (0)' }));
        clear(provSel); add(provSel, h('option', { value: '', text: 'All providers' }));
        d.parties.forEach(function (p) { add(provSel, h('option', { value: String(p.id), selected: String(p.id) === st.provider, text: p.name })); });
        keepUrl(); draw();
      }).catch(fail);
    }
    function visible() {
      if (!st.data) return [];
      return st.data.rows.filter(function (r) {
        if (st.flag && !r.flags.some(function (f) { return f.key === st.flag; })) return false;
        if (!st.find) return true;
        return [r.number, r.traveler, r.from, r.to, r.provider, r.flight, r.phone].join(' ').toLowerCase().indexOf(st.find) >= 0;
      });
    }
    function chip(c, t) { return h('span', { class: 'chip ' + c, text: t }); }
    function row(r, i) {
      var s = opsStatus[r.status] || ['grey', r.status];
      // The flight sits with the airport end of the ride: under From on arrivals, under To on departures.
      var flight = r.flight ? h('div', { class: 'ops-flight', text: '✈ ' + r.flight + (r.flight_at ? ' · ' + (r.kind === 'Departure' ? 'departs ' : 'lands ') + r.flight_at : '') }) : null;
      var notes = r.notes + (r.extras.length ? (r.notes ? ' · ' : '') + 'Extras: ' + r.extras.join(', ') : '');
      var tr = h('tr', { class: 'ops-' + r.status + (r.party_id ? '' : ' ops-nobody') },
        h('td', { class: 'small atc-muted', text: String(i + 1) }),
        h('td', null, h('strong', { class: 'ops-time', text: r.time }), h('div', { class: 'small atc-muted', text: r.airport })),
        h('td', null, h('strong', { text: r.kind }), h('div', { class: 'small atc-muted', text: r.trip + (r.vehicle ? ' · ' + r.vehicle : '') })),
        h('td', { class: 'ops-place' }, r.kind !== 'Departure' ? flight : null, clip(r.from)),
        h('td', { class: 'ops-who' }, h('strong', { class: 'ops-name', text: r.traveler }), h('div', { class: 'small' }, r.phone ? h('a', { href: 'tel:' + r.phone.replace(/[^+\d]/g, ''), text: r.phone }) : null)),
        h('td', { class: 'strong', text: String(r.pax) + (r.children ? ' (' + r.children + ' ch)' : '') }),
        h('td', { class: 'ops-place' }, r.kind === 'Departure' ? flight : null, clip(r.to)),
        h('td', null, r.party_id ? h('a', { href: C.base + 'providers/' + r.party_id + '/', 'data-go': 'providers/' + r.party_id, text: r.provider }) : chip('red', 'No provider'),
          r.pphone ? h('div', { class: 'small atc-muted', text: r.pphone }) : null),
        h('td', { class: 'small' }, r.driver || h('span', { class: 'atc-muted', text: '–' }), r.unit ? h('div', { class: 'atc-muted', text: r.unit }) : null),
        h('td', null, chip(s[0], s[1]), r.flags.length ? h('div', { class: 'ops-flags' }, r.flags.map(function (f) { return h('span', { class: 'chip ' + f.tone, title: f.text, text: flagShort[f.key] || f.text }); })) : null),
        h('td', { class: 'small ops-notes' }, notes ? clip(notes) : h('span', { class: 'atc-muted', text: '–' })),
        h('td', { class: 'small' }, r.legacy ? 'Old site' : (r.paid ? 'Paid' : 'Not paid'), r.affiliate ? h('div', { class: 'atc-muted', text: 'Affiliate' }) : null),
        h('td', { class: 'small', text: r.zone }),
        h('td', null, bookingLink(r.number)),
        h('td', { class: 'num', text: cash(r.net) }),
        h('td', { class: 'num strong', text: cash(r.retail) }));
      // Click "more" text to open it in the row; click anywhere else on the row for the side panel with everything.
      tr.addEventListener('click', function (e) {
        if (e.target.closest('a,button,input,select')) return;
        var cell = e.target.closest('td');
        if (cell && cell.querySelector('.ops-clip.is-long')) { tr.classList.toggle('ops-open'); return; }
        openDrawer(r, tr);
      });
      return tr;
    }
    var flagShort = { duplicate: 'Duplicate?', no_flight: 'No flight', not_paid: 'Not paid', last_minute: 'Last minute', child_seat: 'Child seat' };
    var flagLong = { duplicate: 'Possible duplicates', no_flight: 'No flight number', not_paid: 'Not paid', last_minute: 'Booked < 24 h before', child_seat: 'Children / child seats' };
    // Side panel: every detail of one ride without leaving the list.
    var drawer = null;
    function closeDrawer() { if (drawer) { drawer.remove(); drawer = null; } document.querySelectorAll('.ops-table tr.ops-picked').forEach(function (x) { x.classList.remove('ops-picked'); }); }
    function openDrawer(r, tr) {
      closeDrawer();
      tr.classList.add('ops-picked');
      var s = opsStatus[r.status] || ['grey', r.status];
      function line(k, v) { return v ? h('div', { class: 'ops-dl' }, h('div', { class: 'small atc-muted', text: k }), typeof v === 'string' ? h('div', { text: v }) : v) : null; }
      function tel(n) { return n ? h('a', { href: 'tel:' + n.replace(/[^+\d]/g, ''), text: n }) : null; }
      drawer = h('aside', { class: 'ops-drawer', role: 'dialog', 'aria-label': 'Ride ' + r.number },
        h('div', { class: 'ops-drawer-h' },
          h('div', null, h('div', { class: 'small atc-muted', text: r.airport + ' · ' + r.kind + ' · ' + r.trip }), h('h2', { text: r.time + ' · ' + r.traveler })),
          h('button', { class: 'btn', type: 'button', 'aria-label': 'Close', text: '✕', onclick: closeDrawer })),
        h('div', { class: 'ops-drawer-b' },
          h('div', { class: 'atc-actions' }, chip(s[0], s[1]), r.flags.map(function (f) { return chip(f.tone, f.text); })),
          line('Flight', r.flight ? r.flight + (r.flight_at ? (r.kind === 'Departure' ? ' · departs ' : ' · lands ') + r.flight_at : '') : ''),
          line('From', r.from), line('To', r.to), line('Zone', r.zone),
          line('Traveler', h('div', null, h('strong', { text: r.traveler }), r.phone ? h('div', null, tel(r.phone)) : null, r.email ? h('div', { class: 'small', text: r.email }) : null)),
          line('Passengers and bags', r.pax + ' pax' + (r.children ? ' (' + r.children + ' children)' : '') + ' · ' + r.bags + ' bag' + (r.bags === 1 ? '' : 's') + (r.vehicle ? ' · ' + r.vehicle : '')),
          line('Notes', r.notes ? h('div', { class: 'ops-pre', text: r.notes }) : ''),
          line('Extras', r.extras.join(', ')),
          line('Provider', r.party_id ? h('div', null, h('a', { href: C.base + 'providers/' + r.party_id + '/', target: '_blank', rel: 'noopener', text: r.provider }), r.pphone ? h('div', null, tel(r.pphone)) : null) : chip('red', 'No provider')),
          line('Driver · unit', [r.driver, r.unit].filter(Boolean).join(' · ')),
          line('Payment', (r.legacy ? 'Old site' : (r.paid ? 'Paid' : 'Not paid')) + (r.affiliate ? ' · affiliate booking' : '') + ' · total ' + cash(r.retail) + ' · provider gets ' + cash(r.net)),
          line('Booked', r.booked),
          h('a', { class: 'btn dark', href: C.base + 'bookings/' + r.number + '/', target: '_blank', rel: 'noopener', text: 'Open booking ' + r.number + ' ↗' })));
      app.appendChild(drawer);
    }
    document.addEventListener('keydown', function esc(e) { if (e.key === 'Escape') closeDrawer(); if (!document.body.contains(box)) { document.removeEventListener('keydown', esc); closeDrawer(); } });
    // Same height for every row: long text shows its first lines and a "more" hint.
    function clip(text) { return h('div', { class: 'ops-clip', title: text || '', text: text || '' }); }
    function markLong(root) {
      root.querySelectorAll('.ops-clip').forEach(function (c) {
        if (c.scrollHeight > c.clientHeight + 2) { c.classList.add('is-long'); c.closest('tr').classList.add('ops-has-long'); }
      });
    }
    var head = ['#', 'Time', 'Type', 'From', 'Traveler', 'Pax', 'To', 'Provider', 'Driver · unit', 'Status', 'Notes', 'Payment', 'Zone', 'Reference', 'Provider gets', 'Total'];
    function table(rows, from) {
      return h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', { class: 'ops-table' },
        h('thead', null, h('tr', null, head.map(function (t) { return h('th', { scope: 'col', text: t }); }))),
        h('tbody', null, rows.length ? rows.map(function (r, i) { return row(r, from + i); }) : h('tr', null, h('td', { colspan: head.length, class: 'atc-muted', text: 'No rides on this day.' }))))));
    }
    function draw() {
      var d = st.data; if (!d) return;
      var rows = visible();
      var t = d.totals;
      clear(sum);
      add(sum, [chip('blue', t.rides + ' ride' + (t.rides === 1 ? '' : 's')), chip('blue', t.pax + ' pax'),
        t.no_provider ? chip('red', t.no_provider + ' without provider') : null,
        t.new ? chip('red', t.new + ' not confirmed') : null, t.seen ? chip('orange', t.seen + ' seen, not confirmed') : null,
        chip('green', t.accepted + ' confirmed'), t.completed ? chip('grey', t.completed + ' done') : null,
        h('span', { class: 'small atc-muted', text: 'Total ' + cash(t.retail) + ' · providers ' + cash(t.net) + ' · margin ' + cash(t.retail - t.net) })]);
      // Attention: one button per flag, click to show only those rides.
      var fl = t.flags || {};
      var keys = ['duplicate', 'no_flight', 'not_paid', 'last_minute', 'child_seat'].filter(function (k) { return fl[k]; });
      if (keys.length || st.flag) {
        add(sum, h('div', { class: 'ops-attn' }, h('strong', { class: 'small', text: 'Needs attention:' }),
          keys.map(function (k) { return h('button', { type: 'button', class: 'btn small' + (st.flag === k ? ' dark' : ''), text: flagLong[k] + ' · ' + fl[k], onclick: function () { st.flag = st.flag === k ? '' : k; draw(); } }); }),
          st.flag ? h('button', { type: 'button', class: 'btn small', text: 'Show all rides', onclick: function () { st.flag = ''; draw(); } }) : null));
      }
      clear(box);
      requestAnimationFrame(function () { markLong(box); });
      if (!st.group || st.airport) { add(box, table(rows, 0)); return; }
      var by = {}; var order = [];
      rows.forEach(function (r) { if (!by[r.airport]) { by[r.airport] = []; order.push(r.airport); } by[r.airport].push(r); });
      order.sort();
      if (!order.length) add(box, table([], 0));
      var n = 0;
      order.forEach(function (k) {
        by[k].sort(function (a, b) { return a.time < b.time ? -1 : a.time > b.time ? 1 : 0; });
        add(box, [h('h2', { class: 'ops-air', text: (k || 'No airport') + ' · ' + by[k].length + ' ride' + (by[k].length === 1 ? '' : 's') }), table(by[k], n)]);
        n += by[k].length;
      });
    }
    function csv() {
      var rows = visible();
      if (!rows.length) { toast('No rides to download.'); return; }
      var cols = [['#', function (r, i) { return i + 1; }], ['Date', function () { return st.data.date; }], ['Time', 'time'], ['Airport', 'airport'], ['Type', 'kind'], ['Trip', 'trip'], ['Vehicle', 'vehicle'],
        ['From', 'from'], ['Traveler', 'traveler'], ['Phone', 'phone'], ['Email', 'email'], ['Pax', 'pax'], ['Bags', 'bags'], ['To', 'to'], ['Flight', 'flight'], ['Flight time', 'flight_at'],
        ['Provider', 'provider'], ['Driver', 'driver'], ['Unit', 'unit'], ['Status', function (r) { return (opsStatus[r.status] || [0, r.status])[1]; }], ['Notes', 'notes'],
        ['Extras', function (r) { return r.extras.join(', '); }], ['Payment', function (r) { return r.legacy ? 'Old site' : (r.paid ? 'Paid' : 'Not paid'); }], ['Zone', 'zone'], ['Reference', 'number'], ['Attention', function (r) { return r.flags.map(function (f) { return f.text; }).join('; '); }],
        ['Provider gets (USD)', function (r) { return (r.net / 100).toFixed(2); }], ['Total (USD)', function (r) { return (r.retail / 100).toFixed(2); }]];
      function cell(v) { v = v === null || v === undefined ? '' : String(v); return /[",\n;]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }
      var lines = [cols.map(function (c) { return cell(c[0]); }).join(',')];
      rows.forEach(function (r, i) { lines.push(cols.map(function (c) { return cell(typeof c[1] === 'function' ? c[1](r, i) : r[c[1]]); }).join(',')); });
      var blob = new Blob(['﻿' + lines.join('\n')], { type: 'text/csv;charset=utf-8' });
      var a = h('a', { href: URL.createObjectURL(blob), download: 'operations-' + st.data.date + (st.airport ? '-' + st.airport : '') + '.csv' });
      document.body.appendChild(a); a.click(); a.remove();
    }
    load();
  }

  /* ---------- Point to point (hotel to hotel): price check and provider switches ---------- */

  function viewP2P() {
    clear(app);
    var q = new URLSearchParams(location.search);
    var code = h('input', { type: 'text', value: q.get('airport') || 'CUN', maxlength: 4, style: 'max-width:90px;text-transform:uppercase', 'aria-label': 'Airport code' });
    var zA = h('select', { 'aria-label': 'From zone' });
    var zB = h('select', { 'aria-label': 'To zone' });
    var cA = h('input', { type: 'text', placeholder: 'or lat, lng', style: 'max-width:180px', 'aria-label': 'From coordinates' });
    var cB = h('input', { type: 'text', placeholder: 'or lat, lng', style: 'max-width:180px', 'aria-label': 'To coordinates' });
    var pax = h('input', { type: 'number', min: 1, max: 60, value: 2, style: 'max-width:80px', 'aria-label': 'Passengers' });
    var out = h('div', { class: 'stack' });
    var provs = h('div');
    var setup = null;
    var perKm = h('input', { type: 'number', min: 0, max: 20, step: '0.05', style: 'width:90px' }), freeKm = h('input', { type: 'number', min: 0, max: 200, step: 1, style: 'width:90px' });
    var rulesCard = h('section', { class: 'card pad', style: 'gap:10px' },
      h('h2', { text: 'Formula (all airports)' }),
      h('div', { class: 'atc-actions', style: 'flex-wrap:wrap;gap:8px' }, h('span', { class: 'strong', text: 'USD per extra km' }), perKm, h('span', { class: 'strong', text: 'Free km' }), freeKm,
        h('button', { class: 'btn dark', type: 'button', text: 'Save', onclick: function (e) {
          e.target.disabled = true;
          api('POST', '/p2p/rules', { per_km: perKm.value, free_km: freeKm.value }).then(function () { toast('Saved. New hotel-to-hotel searches use it.'); }).catch(fail).then(function () { e.target.disabled = false; });
        } })),
      h('p', { class: 'small atc-muted', text: 'For a cheaper or bigger vehicle the per-km amount is scaled by its price. Travelers see hotel-to-hotel prices in the search box (“Hotel to hotel”) only from providers switched on below.' }));
    var allBox = h('input', { type: 'checkbox' });
    var allNote = h('span', { class: 'small atc-muted', text: 'Loading…' });
    var allCard = h('section', { class: 'card pad', style: 'gap:6px' },
      h('label', { class: 'strong' }, allBox, ' On for all live providers'),
      h('p', { class: 'small atc-muted', text: 'Off: only the providers switched on below (and in their portal) get hotel-to-hotel rides. On: every live provider does, except those who switched it off themselves.' }), allNote);
    api('GET', '/p2p/all').then(function (r) { allBox.checked = !!r.all; allNote.textContent = r.all ? 'On for everyone (' + r.off + ' switched off).' : 'Only switched-on providers (' + r.on + ').'; }).catch(fail);
    allBox.addEventListener('change', function () {
      allBox.disabled = true;
      api('POST', '/p2p/all', { on: allBox.checked ? 1 : 0 }).then(function (r) { allBox.disabled = false; allNote.textContent = r.all ? 'On for everyone (' + r.off + ' switched off).' : 'Only switched-on providers (' + r.on + ').'; toast('Saved.'); }).catch(function (x) { allBox.disabled = false; allBox.checked = !allBox.checked; fail(x); });
    });
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Point to point' }),
        h('p', { class: 'atc-muted', text: 'Rides between two places served from the same airport (travelers: “Private transfer”, form: “Transfers between hotels”). Price = the farther place’s airport price + USD 1.20 per extra km of the loop airport → A → B → airport (first 10 km free), scaled by vehicle. Same zone = that zone’s price. Travelers search it with “Hotel to hotel” in the search box and book it online like any transfer (one ride A → B, paid by card).' }))),
      allCard,
      rulesCard,
      h('section', { class: 'card pad', style: 'gap:10px' },
        h('div', { class: 'atc-actions', style: 'flex-wrap:wrap;gap:8px' }, h('span', { class: 'strong', text: 'Airport' }), code, h('button', { class: 'btn', type: 'button', text: 'Load zones', onclick: loadSetup })),
        h('div', { class: 'atc-actions', style: 'flex-wrap:wrap;gap:8px' }, h('span', { class: 'strong', text: 'From' }), zA, cA),
        h('div', { class: 'atc-actions', style: 'flex-wrap:wrap;gap:8px' }, h('span', { class: 'strong', text: 'To' }), zB, cB),
        h('div', { class: 'atc-actions', style: 'flex-wrap:wrap;gap:8px' }, h('span', { class: 'strong', text: 'Passengers' }), pax,
          h('button', { class: 'btn dark', type: 'button', text: 'Price it', onclick: price }),
          h('button', { class: 'btn', type: 'button', text: 'Swap', onclick: function () { var t = zA.value; zA.value = zB.value; zB.value = t; t = cA.value; cA.value = cB.value; cB.value = t; } }))),
      out, provs
    ]);
    function ll(sel, txt) {
      var m = txt.value.match(/(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)/);
      if (m) return [m[1], m[2]];
      var z = setup && setup.zones.find(function (x) { return String(x.id) === sel.value; });
      return z ? [z.lat, z.lng] : null;
    }
    function loadSetup() {
      api('GET', '/p2p/setup?airport=' + encodeURIComponent(code.value.trim())).then(function (d) {
        setup = d;
        if (d.rules) { perKm.value = (d.rules.per_km_cents / 100).toFixed(2); freeKm.value = d.rules.free_km; }
        [zA, zB].forEach(function (sel, i) { clear(sel); d.zones.forEach(function (z, j) { add(sel, h('option', { value: String(z.id), selected: j === Math.min(i, d.zones.length - 1), text: z.name })); }); });
        history.replaceState({}, '', C.base + 'p2p/?airport=' + encodeURIComponent(d.airport.iata || code.value));
        clear(provs);
        add(provs, h('section', { class: 'card' }, h('div', { class: 'card-h' }, h('h2', { text: 'Providers at ' + (d.airport.iata || d.airport.name) })),
          h('p', { class: 'small atc-muted', style: 'padding:0 16px', text: 'Switched on = travelers can book them hotel to hotel, priced from their own airport prices. “Follows the setting” = they never chose; the setting above decides.' }),
          h('div', { class: 'scroll' }, h('table', null, h('thead', null, h('tr', null, ['Provider', 'Point to point'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
            h('tbody', null, d.providers.length ? d.providers.map(function (p) {
              var cb = h('input', { type: 'checkbox', checked: p.on, onchange: function () {
                cb.disabled = true;
                api('POST', '/providers/' + p.id + '/p2p', { on: cb.checked ? 1 : 0 }).then(function () { cb.disabled = false; toast(cb.checked ? p.name + ': on.' : p.name + ': off.'); }).catch(function (e) { cb.disabled = false; cb.checked = !cb.checked; fail(e); });
              } });
              return h('tr', null, h('td', null, h('a', { href: C.base + 'providers/' + p.id + '/', 'data-go': 'providers/' + p.id, text: p.name })), h('td', null, h('label', null, cb, ' On'), p.choice === null ? h('span', { class: 'small atc-muted', text: ' · follows the setting' }) : null));
            }) : h('tr', null, h('td', { colspan: 2, class: 'atc-muted', text: 'No live provider here.' })))))));
      }).catch(fail);
    }
    function price() {
      var a = ll(zA, cA), b = ll(zB, cB);
      if (!a || !b) { toast('Pick both places.', true); return; }
      var u = new URLSearchParams({ airport: code.value.trim(), alat: a[0], alng: a[1], blat: b[0], blng: b[1], pax: pax.value });
      clear(out); add(out, h('p', { class: 'atc-muted', text: 'Pricing…' }));
      api('GET', '/p2p/quote?' + u.toString()).then(function (r) {
        clear(out);
        var why = { outside: 'One of the places is outside every zone of this airport: that would be a quote request.', no_provider: 'No provider prices both places.', no_airport: 'Airport not found.' };
        var k = r.km || {};
        add(out, h('section', { class: 'card' },
          h('div', { class: 'card-h' }, h('h2', { text: (r.a_zones || [])[0] + ' → ' + (r.b_zones || [])[0] })),
          k.loop !== undefined ? h('p', { class: 'small atc-muted', style: 'padding:0 16px', text: 'Road km (straight line × 1.3): airport → A ' + k.airport_a + ' · A → B ' + k.a_b + ' · B → airport ' + k.airport_b + ' · loop ' + k.loop + ' · extra over a normal airport ride ' + k.extra + ' · charged ' + k.charged + ' km' }) : null,
          r.reason ? h('p', { class: 'pad', text: why[r.reason] || r.reason }) : null,
          r.offers.length ? h('div', { class: 'scroll' }, h('table', null,
            h('thead', null, h('tr', null, ['Provider', 'Vehicle', 'Zones they price', 'Farther zone price', 'Extra km', 'Traveler pays', 'Provider gets', ''].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
            h('tbody', null, r.offers.map(function (o) {
              return h('tr', { style: o.fits ? '' : 'opacity:.5' }, h('td', null, o.provider, o.switched_on ? null : h('div', { class: 'small atc-muted', text: 'not switched on' })),
                h('td', null, o.vehicle, h('div', { class: 'small atc-muted', text: 'up to ' + o.max_passengers + (o.fits ? '' : ' · too small') })),
                h('td', { class: 'small', text: o.same_zone ? 'Same zone: ' + o.zone_a : o.zone_a + ' → ' + o.zone_b }),
                h('td', { class: 'small', text: cash(o.far_retail) + ' (' + o.far_zone + ')' }),
                h('td', { class: 'small', text: o.same_zone ? '–' : '+ ' + cash(o.extra_cents) + (o.scale !== 1 ? ' (× ' + o.scale + ')' : '') }),
                h('td', { class: 'strong', text: cash(o.retail) }),
                h('td', { text: cash(o.provider_cents) }), h('td'));
            })))) : null));
      }).catch(fail);
    }
    loadSetup();
  }

  /* Searches per day: a line chart with numbers on the side and the day's figures on hover.
     Every day of the period is drawn, days without searches at 0. */
  function dayChart(r) {
    var by = {};
    (r.per_day || []).forEach(function (d) { by[d.day] = d; });
    var paidBy = r.paid_per_day || {};
    var days = [];
    var d0 = new Date(r.from + 'T00:00:00Z'), d1 = new Date(r.to + 'T00:00:00Z');
    if (isNaN(d0) || isNaN(d1)) return h('p', { class: 'small atc-muted', text: 'No dates.' });
    for (var t = d0.getTime(); t <= d1.getTime() && days.length < 400; t += 86400000) {
      var key = new Date(t).toISOString().slice(0, 10), x = by[key] || {};
      days.push({ day: key, searches: x.searches || 0, visitors: x.visitors || 0, paid: paidBy[key] || 0 });
    }
    var NS = 'http://www.w3.org/2000/svg';
    var sv = function (tag, at) { var el = document.createElementNS(NS, tag); Object.keys(at || {}).forEach(function (k) { el.setAttribute(k, at[k]); }); return el; };
    var W = 640, H = 220, L = 40, R = 12, T = 12, B = 28, iw = W - L - R, ih = H - T - B;
    var top = Math.max.apply(null, days.map(function (d) { return d.searches; }).concat([1]));
    var raw = top / 4, mag = Math.pow(10, Math.floor(Math.log10(raw)));
    var step = Math.max(1, mag * ([1, 2, 2.5, 5, 10].filter(function (m) { return m * mag >= raw; })[0] || 10));
    var ymax = step * 4; // four tidy grid lines
    var n = days.length, xs = function (i) { return L + (n > 1 ? i * iw / (n - 1) : iw / 2); }, ys = function (v) { return T + ih - v * ih / ymax; };
    var svg = sv('svg', { viewBox: '0 0 ' + W + ' ' + H, class: 'daychart', role: 'img', 'aria-label': 'Searches per day' });
    for (var g = 0; g <= 4; g++) {
      var v = Math.round(ymax * g / 4), y = ys(v);
      svg.appendChild(sv('line', { x1: L, x2: W - R, y1: y, y2: y, class: 'grid' }));
      var lab = sv('text', { x: L - 6, y: y + 4, 'text-anchor': 'end', class: 'axis' }); lab.textContent = v.toLocaleString('en-US'); svg.appendChild(lab);
    }
    var every = Math.max(1, Math.ceil(n / 7));
    days.forEach(function (d, i) {
      if (i % every && i !== n - 1) return;
      var lab = sv('text', { x: xs(i), y: H - 8, 'text-anchor': i === 0 ? 'start' : i === n - 1 ? 'end' : 'middle', class: 'axis' });
      lab.textContent = new Date(d.day + 'T00:00:00Z').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' });
      svg.appendChild(lab);
    });
    var series = [['searches', 'Searches', 's1'], ['visitors', 'Visitors', 's2'], ['paid', 'Paid bookings', 's3']];
    series.forEach(function (s) {
      var pts = days.map(function (d, i) { return xs(i).toFixed(1) + ',' + ys(d[s[0]]).toFixed(1); }).join(' ');
      svg.appendChild(sv('polyline', { points: pts, class: 'ln ' + s[2] }));
      if (n <= 45) days.forEach(function (d, i) { if (s[0] !== 'paid' || d.paid) svg.appendChild(sv('circle', { cx: xs(i), cy: ys(d[s[0]]), r: s[0] === 'paid' ? 3.5 : 2.5, class: 'pt ' + s[2] })); });
    });
    var guide = sv('line', { y1: T, y2: T + ih, class: 'guide', style: 'display:none' });
    svg.appendChild(guide);
    var tip = h('div', { class: 'daytip', style: 'display:none' });
    var wrap = h('div', { class: 'daychart-wrap' }, svg, tip);
    var show = function (ev) {
      var box = svg.getBoundingClientRect();
      var px = (ev.clientX - box.left) * W / box.width;
      var i = n > 1 ? Math.round((px - L) * (n - 1) / iw) : 0;
      i = Math.max(0, Math.min(n - 1, i));
      var d = days[i], gx = xs(i);
      guide.setAttribute('x1', gx); guide.setAttribute('x2', gx); guide.style.display = '';
      clear(tip);
      add(tip, [h('strong', { text: new Date(d.day + 'T00:00:00Z').toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }) })]
        .concat(series.map(function (s) { return h('div', null, h('i', { class: 'dot ' + s[2] }), h('span', { text: s[1] + ': ' }), h('b', { text: d[s[0]].toLocaleString('en-US') })); })));
      tip.style.display = '';
      var left = gx * box.width / W, tw = tip.offsetWidth || 160;
      tip.style.left = Math.max(0, Math.min(box.width - tw, left + 12 > box.width - tw ? left - tw - 12 : left + 12)) + 'px';
    };
    svg.addEventListener('mousemove', show);
    svg.addEventListener('touchstart', function (e) { if (e.touches[0]) show(e.touches[0]); }, { passive: true });
    svg.addEventListener('mouseleave', function () { tip.style.display = 'none'; guide.style.display = 'none'; });
    var total = function (k) { return days.reduce(function (a, d) { return a + d[k]; }, 0); };
    var legend = h('div', { class: 'daylegend small' }, series.map(function (s) { return h('span', null, h('i', { class: 'dot ' + s[2] }), s[1] + ' · ' + total(s[0]).toLocaleString('en-US')); }));
    return h('div', null, legend, wrap, h('p', { class: 'small atc-muted', style: 'margin:6px 0 0', text: 'Days in UTC. Hover (or tap) the chart for each day’s numbers.' }));
  }

  function viewInsights() {
    clear(app);
    var st = { days: 30, who: 'people', tab: 'airports', all: {} };
    try { st.tab = localStorage.getItem('atc_insights_tab') || 'airports'; } catch (e) {}
    var body = h('div', { class: 'stack' });
    var whoPills = h('div', { class: 'pe-pills', role: 'group', 'aria-label': 'Who' });
    function drawWho() { clear(whoPills); [['people', 'People'], ['all', 'Everything (with robots)']].forEach(function (o) { add(whoPills, h('button', { type: 'button', class: 'pe-pill' + (st.who === o[0] ? ' on' : ''), text: o[1], onclick: function () { st.who = o[0]; drawWho(); load(); } })); }); }
    drawWho();
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Where travelers are searching' }), h('p', { class: 'atc-muted', text: 'People searching on our sites (our team doesn’t count). Airports with searches and no provider are your recruitment list.' }))),
      h('div', { class: 'pe-bar' }, rangeBar(st, load, [[1, 'Today'], [7, '7 days'], [30, '30 days'], [90, '90 days'], [365, '12 months']]), whoPills),
      body
    ]);
    var LIMIT = 10;
    // A table that shows the first 10 rows and a "Show all" button for the rest.
    function table(key, head, rows, empty) {
      var showAll = !!st.all[key];
      var shown = showAll ? rows : rows.slice(0, LIMIT);
      var wrap = h('div', null, h('div', { class: 'scroll' }, h('table', null, h('thead', null, h('tr', null, head.map(function (t) { return h('th', { scope: 'col', text: t }); }))),
        h('tbody', null, shown.length ? shown : [h('tr', null, h('td', { colspan: head.length, class: 'atc-muted', text: empty }))]))));
      if (rows.length > LIMIT) {
        add(wrap, h('div', { class: 'pad' }, h('button', { class: 'link', type: 'button', text: showAll ? 'Show the top ' + LIMIT : 'Show all ' + rows.length, onclick: function () { st.all[key] = !showAll; draw(); } })));
      }
      return wrap;
    }
    var last = null;
    function draw() {
      if (!last) return;
      var r = last;
      clear(body);
      var f = r.funnel, tv = r.travelers, sp = r.steps;
      var pct = function (a, b) { return b ? Math.round(100 * a / b) + '%' : '–'; };
      var tabs = [
        ['countries', 'By country', (r.countries || []).length],
        ['pages', 'By page', r.pages ? r.pages.start_type.length : 0],
        ['sources', 'By source', r.pages ? r.pages.source.length : 0],
        ['devices', 'By device', (r.devices || []).length],
        ['payfails', 'Card failures', (r.pay_fails || []).length],
        ['airports', 'By airport', r.airports.length],
        ['zones', 'By zone', r.zones.length],
        ['fails', 'Nothing to sell', r.fails.length],
        ['destinations', 'Top destinations', r.destinations.length],
        ['unserved', 'Not served', r.unserved.length],
        ['top', 'Top bookings', r.top_airports.length + r.top_providers.length + r.top_affiliates.length],
        ['count', 'Traveler count', 0]
      ];
      if (!tabs.some(function (t) { return t[0] === st.tab; })) st.tab = 'airports';
      var bar = h('div', { class: 'pe-pills', role: 'tablist', 'aria-label': 'Section', style: 'flex-wrap:wrap;border-radius:16px' }, tabs.map(function (t) {
        return h('button', { type: 'button', role: 'tab', 'aria-selected': st.tab === t[0] ? 'true' : 'false', class: 'pe-pill' + (st.tab === t[0] ? ' on' : ''), text: t[1] + (t[2] ? ' · ' + t[2] : ''), onclick: function () { st.tab = t[0]; try { localStorage.setItem('atc_insights_tab', t[0]); } catch (e) {} draw(); } });
      }));
      var section;
      var cname = function (c) { if (!c) return 'Unknown'; try { return new Intl.DisplayNames(['en'], { type: 'region' }).of(c) || c; } catch (e) { return c; } };
      var stepCells = function (x) {
        return [h('td', { text: x.selected + (x.selected ? ' · ' + pct(x.selected, x.searches) : '') }), h('td', { text: String(x.started) }), h('td', { text: String(x.payment) }), h('td', { text: String(x.tried) }), h('td', { class: x.paid ? 'strong' : '', text: String(x.paid) })];
      };
      var since = r.tracking_since ? h('p', { class: 'small atc-muted pad', style: 'margin:0', text: 'Country, device and the payment steps are tracked from ' + r.tracking_since + '. Country is where the traveler\'s connection is, not their nationality. Searches before that show as Unknown.' }) : null;
      var stepHead = ['Searches', 'Chose a vehicle', 'Contact details', 'Payment page', 'Pressed Pay', 'Paid'];
      var stepRow = function (label, x, sub) { return h('tr', null, h('td', null, h('strong', { text: label }), sub ? h('div', { class: 'small atc-muted', text: sub }) : null), h('td', { class: 'strong', text: String(x.searches) }), stepCells(x)); };
      var trailNote = h('p', { class: 'small atc-muted pad', style: 'margin:0', text: 'Tracked from ' + (r.trail_since || 'today') + '. "Searched from" is the page where they used the search box; "Visit began on" is the first page of their visit. Older searches show as Not tracked.' });
      var kindName = function (k) { return k ? k.charAt(0).toUpperCase() + k.slice(1) : 'Not tracked'; };
      if (st.tab === 'pages' && r.pages) {
        st.pageView = st.pageView || 'start_type';
        var views = [['start_type', 'Searched from (kind)'], ['start_page', 'Searched from (page)'], ['entry_type', 'Visit began on (kind)'], ['entry_page', 'Visit began on (page)']];
        var vbar = h('div', { class: 'pe-pills pad', role: 'group', style: 'flex-wrap:wrap' }, views.map(function (v) { return h('button', { type: 'button', class: 'pe-pill' + (st.pageView === v[0] ? ' on' : ''), text: v[1], onclick: function () { st.pageView = v[0]; draw(); } }); }));
        var isPage = /_page$/.test(st.pageView);
        section = h('section', { class: 'card' }, trailNote, vbar, table('pages_' + st.pageView, [isPage ? 'Page' : 'Kind of page'].concat(stepHead), r.pages[st.pageView].map(function (x) {
          if (isPage && x.key) return h('tr', null, h('td', null, h('a', { href: x.key, target: '_blank', rel: 'noopener', text: x.key })), h('td', { class: 'strong', text: String(x.searches) }), stepCells(x));
          return stepRow(isPage ? 'Not tracked' : kindName(x.key), x);
        }), 'No searches in this period.'));
      } else if (st.tab === 'sources' && r.pages) {
        section = h('section', { class: 'card' }, h('p', { class: 'small atc-muted pad', style: 'margin:0', text: 'The outside site that sent the visit (Google, ChatGPT, a partner…), or the utm_source of the link. Direct means typed in, a bookmark, or an app that hides where it came from.' }), table('sources', ['Source'].concat(stepHead), r.pages.source.map(function (x) { return stepRow(x.key || 'Not tracked', x); }), 'No searches in this period.'));
      } else if (st.tab === 'countries') {
        section = h('section', { class: 'card' }, since, table('countries', ['Country', 'Searches', 'Visitors', 'Chose a vehicle', 'Contact details', 'Payment page', 'Pressed Pay', 'Paid', 'Sales'], (r.countries || []).map(function (c) {
          return h('tr', null, h('td', null, h('strong', { text: cname(c.code) }), ' ', h('span', { class: 'small atc-muted', text: c.code })), h('td', { class: 'strong', text: String(c.searches) }), h('td', { text: String(c.visitors) }),
            stepCells(c), h('td', { text: c.bookings ? cash(c.sales) + ' · ' + c.bookings : '–' }));
        }), 'No searches in this period.'));
      } else if (st.tab === 'devices') {
        section = h('section', { class: 'card' }, since, table('devices', ['Device', 'Searches', 'Chose a vehicle', 'Contact details', 'Payment page', 'Pressed Pay', 'Paid'], (r.devices || []).map(function (d) {
          return h('tr', null, h('td', { class: 'strong', text: d.device.charAt(0).toUpperCase() + d.device.slice(1) }), h('td', { class: 'strong', text: String(d.searches) }), stepCells(d));
        }), 'No searches in this period.'));
      } else if (st.tab === 'payfails') {
        section = h('section', { class: 'card' }, h('p', { class: 'small atc-muted pad', style: 'margin:0', text: 'Card payments that failed on the payment page, with the reason Stripe gave the traveler. Status Held means they never paid.' }), table('payfails', ['Booking', 'Status', 'Country', 'Failed tries', 'Last reason', 'When (UTC)'], (r.pay_fails || []).map(function (x) {
          return h('tr', null, h('td', null, bookingLink(x.number)), h('td', { text: x.status }), h('td', { text: x.country ? cname(x.country) : '–' }), h('td', { text: String(x.tries) }),
            h('td', null, x.msg, x.code ? h('div', { class: 'small atc-muted', text: x.code }) : null), h('td', { class: 'small', text: x.at }));
        }), 'No failed card payments in this period.'));
      } else if (st.tab === 'airports') {
        section = h('section', { class: 'card' }, table('airports', ['Airport', 'Searches', 'Nothing to sell', 'Chose a vehicle', 'Details', 'Paid', 'Ready providers'], r.airports.map(function (a) {
          return h('tr', null, h('td', null, h('strong', { text: a.name }), ' ', h('span', { class: 'small atc-muted', text: a.iata })), h('td', { class: 'strong', text: String(a.searches) }), h('td', { text: a.none + (a.none ? ' · ' + pct(a.none, a.searches) : '') }),
            h('td', { text: String(a.selected) }), h('td', { text: String(a.started) }), h('td', { class: a.paid ? 'strong' : '', text: String(a.paid) }),
            h('td', null, a.ready ? String(a.ready) : h('span', { class: 'chip orange', text: 'None yet' })));
        }), 'No searches yet in this period.'));
      } else if (st.tab === 'zones') {
        section = h('section', { class: 'card' }, table('zones', ['Zone', 'Searches', 'Nothing to sell', 'Chose a vehicle', 'Details', 'Paid'], r.zones.map(function (z) {
          return h('tr', null, h('td', null, h('strong', { text: z.name }), ' ', h('span', { class: 'small atc-muted', text: z.iata })), h('td', { class: 'strong', text: String(z.searches) }), h('td', { text: z.none + (z.none ? ' · ' + pct(z.none, z.searches) : '') }),
            h('td', { text: z.selected + (z.selected ? ' · ' + pct(z.selected, z.searches) : '') }), h('td', { text: String(z.started) }), h('td', { class: z.paid ? 'strong' : '', text: String(z.paid) }));
        }), 'No searches inside a zone in this period.'));
      } else if (st.tab === 'fails') {
        section = h('section', { class: 'card' }, h('p', { class: 'small atc-muted pad', style: 'margin:0', text: 'The same search run again now (2 adults, in two weeks).' }), table('fails', ['Airport', 'Destination', 'Why', 'Searches', 'Today'], r.fails.map(function (x) {
          return h('tr', null, h('td', { class: 'strong', text: x.airport }), h('td', null, x.dest || '–', h('div', { class: 'small atc-muted', text: 'last ' + x.last })), h('td', { text: x.reason }), h('td', { class: 'strong', text: String(x.searches) }),
            h('td', null, h('span', { class: 'chip ' + (x.sells ? 'green' : 'orange'), text: x.now })));
        }), 'Every search found something to sell.'));
      } else if (st.tab === 'destinations') {
        section = h('section', { class: 'card' }, table('destinations', ['Destination', 'Searches'], r.destinations.map(function (d) { return h('tr', null, h('td', null, d.dest, d.iata ? h('span', { class: 'small atc-muted', text: ' · ' + d.iata }) : null, d.none ? h('div', { class: 'small atc-muted', text: d.none + ' with nothing to sell' }) : null), h('td', { class: 'strong', text: String(d.searches) })); }), 'No destinations searched in this period.'));
      } else if (st.tab === 'unserved') {
        section = h('section', { class: 'card' }, table('unserved', ['Typed', 'Searches'], r.unserved.map(function (u) { return h('tr', null, h('td', { text: u.airport }), h('td', { class: 'strong', text: String(u.searches) })); }), 'Every airport searched is one we serve.'));
      } else if (st.tab === 'top') {
        section = h('div', { class: 'grid3' },
          h('section', { class: 'card pad' }, h('h2', { text: 'Top airports (bookings)' }), r.top_airports.length ? h('table', { class: 'bare' }, h('tbody', null, r.top_airports.map(function (a) { return h('tr', null, h('th', { scope: 'row', text: a.name + ' (' + a.iata + ')' }), h('td', { text: String(a.bookings) })); }))) : h('p', { class: 'atc-muted small', text: 'None in this period.' })),
          h('section', { class: 'card pad' }, h('h2', { text: 'Top providers' }), r.top_providers.length ? h('table', { class: 'bare' }, h('tbody', null, r.top_providers.map(function (a) { return h('tr', null, h('th', { scope: 'row', text: a.name }), h('td', { text: a.transfers + ' transfers' })); }))) : h('p', { class: 'atc-muted small', text: 'None in this period.' })),
          h('section', { class: 'card pad' }, h('h2', { text: 'Top affiliates' }), r.top_affiliates.length ? h('table', { class: 'bare' }, h('tbody', null, r.top_affiliates.map(function (a) { return h('tr', null, h('th', { scope: 'row', text: a.name }), h('td', { text: a.bookings + ' · ' + cash(a.sales) })); }))) : h('p', { class: 'atc-muted small', text: 'No affiliate bookings in this period.' })));
      } else {
        var base = h('input', { type: 'number', min: 0, value: tv.base, style: 'max-width:160px' });
        section = h('section', { class: 'card pad' },
          h('p', { class: 'small atc-muted', text: 'The figure on the homepage and checkout: this base, or the real number of people who searched in the last 30 days once that is higher. The pop-up uses a quarter of it for 7 days and a 30th for 24 hours.' }),
          h('div', { class: 'stats' }, h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Searchers, 30 days' }), h('span', { class: 'big', text: String(tv.searchers) })), h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Public figure' }), h('span', { class: 'big', text: tv.public.toLocaleString('en-US') }))),
          h('label', { class: 'field' }, h('span', { text: 'Base' }), base),
          h('div', null, h('button', { class: 'btn dark', type: 'button', text: 'Save base', onclick: function (e) { e.target.disabled = true; api('POST', '/insights/base', { base: base.value }).then(function () { toast('Saved.'); load(); }).catch(function (x) { e.target.disabled = false; fail(x); }); } })));
      }
      add(body, [
        h('div', { class: 'stats' },
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Searches' }), h('span', { class: 'big', text: String(r.searches) }), h('span', { class: 'small atc-muted', text: r.from + ' to ' + r.to })),
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Unique visitors' }), h('span', { class: 'big', text: String(r.visitors) })),
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Searches with nothing to sell' }), h('span', { class: 'big', text: String(r.none) }), h('span', { class: 'small atc-muted', text: r.searches ? Math.round(100 * r.none / r.searches) + '%' : '' })),
          h('div', { class: 'stat' + (r.no_provider_airports ? ' warn' : '') }, h('span', { class: 'small atc-muted strong', text: 'Airports searched with no provider' }), h('span', { class: 'big', text: String(r.no_provider_airports) })),
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Paid bookings (new site)' }), h('span', { class: 'big', text: String(f.paid) }), h('span', { class: 'small atc-muted', text: cash(f.sales) + (r.searches ? ' · ' + (100 * f.paid / r.searches).toFixed(1) + '% of searches' : '') + (r.legacy_paid ? ' · plus ' + r.legacy_paid + ' from the old site (on the Dashboard)' : '') }))),
        h('div', { class: 'atc-two' },
          h('section', { class: 'card pad' }, h('h2', { text: 'Searches per day' }), dayChart(r)),
          h('section', { class: 'card pad' }, h('h2', { text: 'Where they drop off' }), h('div', { class: 'funnel' },
            [['Searches', sp.searches], ['Found something to book', Math.max(0, sp.searches - r.none)], ['Chose a vehicle', sp.selected], ['Contact details', sp.started], ['Payment page', sp.payment], ['Pressed Pay', sp.tried], ['Paid', sp.paid]].map(function (x, i, all) {
              return h('div', null, h('strong', { text: String(x[1]) }), h('span', { class: 'small atc-muted', text: x[0] + (i && all[i - 1][1] ? ' · ' + Math.round(100 * x[1] / all[i - 1][1]) + '%' : '') }));
            })), h('p', { class: 'small atc-muted', style: 'margin:10px 0 0', text: 'Each % is of the step before. These steps follow searches we could track (people from ' + (r.people_since || 'the start') + '), so "Paid" here (' + sp.paid + ') is lower than the Paid bookings tile (' + f.paid + '), which also counts bookings made from a quote, by our team or by a visitor we could not follow.' }))),
        bar,
        section,
        h('p', { class: 'small atc-muted', text: r.who === 'people'
          ? 'People only. ' + r.robots + ' searches in this period were never seen by a person (robots, or before ' + (r.people_since || 'today') + ', when we started telling them apart). The drop-off steps count from the day we started tracking them.'
          : 'Everything logged, robots included (' + r.robots + ' never seen by a person).' })
      ]);
    }
    function load() {
      clear(body); add(body, h('p', { class: 'atc-muted', text: 'Loading…' }));
      api('GET', '/insights?days=' + st.days + '&who=' + st.who).then(function (r) { last = r; st.all = {}; draw(); }).catch(fail);
    }
    load();
  }

  /* ---------- Money report ---------- */

  function viewReport() {
    clear(app);
    var st = { period: 'day', date: new Date().toISOString().slice(0, 10), basis: 'trip' };
    var body = h('div', { class: 'stack' });
    var date = h('input', { type: 'date', value: st.date, style: 'max-width:180px' });
    var basis = h('select', { style: 'max-width:200px' }, h('option', { value: 'trip', text: 'By trip date' }), h('option', { value: 'booked', text: 'By booking date' }));
    var pills = h('div', { class: 'pe-pills', role: 'group' });
    function drawPills() { clear(pills); [['day', 'Day'], ['week', 'Week'], ['month', 'Month']].forEach(function (o) { add(pills, h('button', { type: 'button', class: 'pe-pill' + (st.period === o[0] ? ' on' : ''), text: o[1], onclick: function () { st.period = o[0]; drawPills(); load(); } })); }); }
    function qs() { return '?period=' + st.period + '&date=' + date.value + '&basis=' + basis.value; }
    date.addEventListener('change', load); basis.addEventListener('change', load);
    var dl = h('button', { class: 'btn', type: 'button', text: 'Download for Excel', onclick: function () {
      api('GET', '/report/csv' + qs()).then(function (r) {
        var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([r.csv], { type: 'text/csv' })); a.download = 'money-report-' + st.period + '-' + date.value + '.csv'; document.body.appendChild(a); a.click(); a.remove();
      }).catch(fail);
    } });
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Money report' }), h('p', { class: 'atc-muted', text: 'Every paid booking with all its fees: what the traveler paid, Stripe’s fee, the affiliate’s commission, refunds, what the provider gets and what we keep. In USD. Bookings from the old site are left out (settled there).' })), dl),
      h('div', { class: 'pe-bar' }, pills, date, basis),
      body
    ]);
    drawPills();
    var cols = [['Reservation', null], ['Status', null], ['Provider', null], ['Channel', null], ['Price', 'price'], ['Discount', 'discount'], ['Extras', 'extras'], ['Charged', 'charged'], ['Stripe fee', 'fee'], ['Affiliate', 'affiliate'], ['Refunded', 'refunded'], ['Provider gets', 'provider_cost'], ['We keep', 'margin']];
    function m(c) { return c === null || c === undefined ? '–' : (c < 0 ? '− ' : '') + cash(Math.abs(c)); }
    function tbl(rows, tot, title) {
      return h('section', { class: 'card' }, h('div', { class: 'card-h' }, h('h2', { text: title + ' · ' + tot.count })),
        h('div', { class: 'scroll' }, h('table', { class: 'report' },
          h('thead', null, h('tr', null, cols.map(function (c) { return h('th', { scope: 'col', class: c[1] ? 'num' : '', text: c[0] }); }))),
          h('tbody', null, rows.length ? rows.map(function (x) {
            return h('tr', null,
              h('td', { class: 'rep-ref' }, bookingLink(x.number), h('div', { class: 'small atc-muted', text: x.date + ' ' + x.time + ' · ' + x.traveler }), h('div', { class: 'small atc-muted', text: x.route + ' · ' + x.vehicle + ' · ' + x.trip })),
              h('td', { text: x.status }), h('td', { text: x.provider }), h('td', null, x.channel, h('div', { class: 'small atc-muted', text: x.method + (x.coupon ? ' · ' + x.coupon : '') })),
              cols.slice(4).map(function (c) { return h('td', { class: 'num' + (c[1] === 'margin' ? ' strong' : '') + (c[1] === 'margin' && x.margin < 0 ? ' neg' : ''), text: m(x[c[1]]) }); }));
          }) : h('tr', null, h('td', { colspan: cols.length, class: 'atc-muted', text: 'None.' }))),
          rows.length ? h('tfoot', null, h('tr', null, h('th', { colspan: 4, text: 'Total' }), cols.slice(4).map(function (c) { return h('th', { class: 'num', text: m(tot[c[1]]) }); }))) : null)));
    }
    function load() {
      clear(body); add(body, h('p', { class: 'atc-muted', text: 'Loading…' }));
      api('GET', '/report' + qs()).then(function (r) {
        clear(body);
        var a = r.all;
        add(body, [
          h('p', { class: 'atc-muted', text: (r.from === r.to ? r.from : r.from + ' to ' + r.to) + ' · ' + (r.basis === 'booked' ? 'by booking date' : 'by trip date') }),
          h('div', { class: 'stats' },
            h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Charged' }), h('span', { class: 'big', text: cash(a.charged) }), h('span', { class: 'small atc-muted', text: a.count + ' bookings' })),
            h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Providers get' }), h('span', { class: 'big', text: cash(a.provider_cost) })),
            h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Stripe fees' }), h('span', { class: 'big', text: cash(a.fee) }), r.fee_missing ? h('span', { class: 'small atc-muted', text: r.fee_missing + ' without the fee saved (paid before 0.13)' }) : null),
            h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Affiliates and refunds' }), h('span', { class: 'big', text: cash(a.affiliate + a.refunded) })),
            h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'We keep' }), h('span', { class: 'big' + (a.margin < 0 ? ' neg' : ''), text: m(a.margin) }), h('span', { class: 'small atc-muted', text: a.charged ? Math.round(100 * a.margin / a.charged) + '% of charged' : '' }))),
          r.period !== 'day' && r.by_day.length > 1 ? h('section', { class: 'card' }, h('div', { class: 'card-h' }, h('h2', { text: 'Per day' })), h('div', { class: 'scroll' }, h('table', { class: 'report' },
            h('thead', null, h('tr', null, ['Day', 'Bookings', 'Charged', 'Stripe fee', 'Affiliate', 'Refunded', 'Provider gets', 'We keep'].map(function (t, i) { return h('th', { class: i ? 'num' : '', text: t }); }))),
            h('tbody', null, r.by_day.map(function (d) { return h('tr', null, h('td', { text: d.day }), h('td', { class: 'num', text: String(d.count) }), ['charged', 'fee', 'affiliate', 'refunded', 'provider_cost', 'margin'].map(function (k) { return h('td', { class: 'num', text: m(d[k]) }); })); }))))) : null,
          tbl(r.rows, r.totals, 'Bookings'),
          tbl(r.other, r.other_totals, 'Cancelled, refunded and no-show')
        ]);
      }).catch(fail);
    }
    load();
  }

  /* ---------- Accounting ---------- */

  function viewAccounting() {
    clear(app);
    var st = { period: 'month', date: new Date().toISOString().slice(0, 10), basis: 'trip' };
    var body = h('div', { class: 'stack' });
    var date = h('input', { type: 'date', value: st.date, style: 'max-width:180px' });
    var basis = h('select', { style: 'max-width:200px' }, h('option', { value: 'trip', text: 'By trip date' }), h('option', { value: 'booked', text: 'By booking date' }));
    var pills = h('div', { class: 'pe-pills', role: 'group' });
    function drawPills() { clear(pills); [['day', 'Day'], ['week', 'Week'], ['month', 'Month'], ['year', 'Year']].forEach(function (o) { add(pills, h('button', { type: 'button', class: 'pe-pill' + (st.period === o[0] ? ' on' : ''), text: o[1], onclick: function () { st.period = o[0]; drawPills(); load(); } })); }); }
    function qs() { return '?period=' + st.period + '&date=' + date.value + '&basis=' + basis.value; }
    date.addEventListener('change', load); basis.addEventListener('change', load);
    function m(c) { return (c < 0 ? '− ' : '') + cash(Math.abs(c || 0)); }
    var dl = h('button', { class: 'btn', type: 'button', text: 'Download for Excel (12 months)', onclick: function () {
      api('GET', '/accounting/csv' + qs()).then(function (r) {
        var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([r.csv], { type: 'text/csv' })); a.download = 'profit-and-loss-' + date.value.slice(0, 7) + '.csv'; document.body.appendChild(a); a.click(); a.remove();
      }).catch(fail);
    } });
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Accounting' }), h('p', { class: 'atc-muted', text: 'Profit and loss in USD for the new site (old-site bookings were settled there). Bookings, refunds, provider costs, affiliate commissions and Stripe fees come from the money report; our own costs are the expenses below. Gross and net revenue are both shown: Doola decides which one we report.' })), dl),
      h('div', { class: 'pe-bar' }, pills, date, basis),
      body
    ]);
    drawPills();
    function stmt(p) {
      var row = function (label, v, cls, indent) { return h('tr', { class: cls || '' }, h('th', { scope: 'row', style: indent ? 'padding-left:28px;font-weight:400' : '', text: label }), h('td', { class: 'num' + (v < 0 ? ' neg' : ''), text: m(v) })); };
      var rows = [
        row('Travelers paid (' + p.bookings + ' bookings)', p.paid),
        row('Refunds', -p.refunds, '', true),
        row('Gross revenue: net paid by travelers', p.net_paid, 'strong'),
        row('Paid to providers', -p.providers, '', true),
        row('Net revenue: our commission', p.commission, 'strong'),
        row('Affiliate commissions', -p.affiliates, '', true),
        row('Stripe fees' + (p.stripe_missing ? ' (' + p.stripe_missing + ' without the fee saved)' : ''), -p.stripe, '', true),
        row('Gross profit', p.gross_profit, 'strong')
      ];
      p.opex_by.forEach(function (o) { if (o.amount) rows.push(row(o.name, -o.amount, '', true)); });
      rows.push(row('Operating expenses', -p.opex, 'strong'));
      rows.push(row('Net income', p.net_income, 'strong'));
      return h('section', { class: 'card' }, h('div', { class: 'card-h' }, h('h2', { text: 'Profit and loss · ' + (p.from === p.to ? p.from : p.from + ' to ' + p.to) })),
        h('div', { class: 'scroll' }, h('table', { class: 'report' }, h('tbody', null, rows))));
    }
    function months(list) {
      var lines = [['Bookings', 'bookings', true], ['Gross revenue', 'net_paid'], ['Paid to providers', 'providers'], ['Our commission', 'commission'], ['Affiliates', 'affiliates'], ['Stripe fees', 'stripe'], ['Gross profit', 'gross_profit'], ['Expenses', 'opex'], ['Net income', 'net_income']];
      return h('section', { class: 'card' }, h('div', { class: 'card-h' }, h('h2', { text: 'Last 12 months' })), h('div', { class: 'scroll' }, h('table', { class: 'report' },
        h('thead', null, h('tr', null, h('th', { text: '' }), list.map(function (x) { return h('th', { class: 'num', text: x.month }); }))),
        h('tbody', null, lines.map(function (l) {
          return h('tr', { class: /profit|income|commission/.test(l[1]) ? 'strong' : '' }, h('th', { scope: 'row', text: l[0] }), list.map(function (x) { return h('td', { class: 'num' + (x[l[1]] < 0 ? ' neg' : ''), text: l[2] ? String(x[l[1]]) : m(x[l[1]]) }); }));
        })))));
    }
    function expenses(r) {
      var cat = h('select', null, Object.keys(r.categories).map(function (k) { return h('option', { value: k, text: r.categories[k] }); }));
      var d = h('input', { type: 'date', value: new Date().toISOString().slice(0, 10) });
      var vendor = h('input', { type: 'text', maxlength: 120, placeholder: 'Anthropic (Claude), Rocket.net, Google…' });
      var amount = h('input', { type: 'number', min: 0, step: '0.01', placeholder: 'USD', style: 'max-width:140px' });
      var rep = h('select', null, h('option', { value: 'none', text: 'Once' }), h('option', { value: 'monthly', text: 'Every month' }), h('option', { value: 'yearly', text: 'Every year' }));
      var note = h('input', { type: 'text', maxlength: 255, placeholder: 'Note (optional)' });
      var btn = h('button', { class: 'btn dark', type: 'submit', text: 'Add expense' });
      var form = h('form', { class: 'pad stack', style: 'gap:8px', onsubmit: function (e) {
        e.preventDefault(); btn.disabled = true;
        api('POST', '/expenses', { date: d.value, vendor: vendor.value, category: cat.value, amount: amount.value, repeats: rep.value, note: note.value }).then(function () { toast('Added.'); load(); }).catch(function (x) { btn.disabled = false; fail(x); });
      } }, h('div', { class: 'grid3' }, h('label', { class: 'field' }, h('span', { text: 'Date (first payment)' }), d), h('label', { class: 'field' }, h('span', { text: 'Paid to' }), vendor), h('label', { class: 'field' }, h('span', { text: 'Amount (USD)' }), amount)),
        h('div', { class: 'grid3' }, h('label', { class: 'field' }, h('span', { text: 'Category' }), cat), h('label', { class: 'field' }, h('span', { text: 'Repeats' }), rep), h('label', { class: 'field' }, h('span', { text: 'Note' }), note)), h('div', null, btn));
      return h('section', { class: 'card' }, h('div', { class: 'card-h' }, h('h2', { text: 'Our expenses' })),
        h('p', { class: 'small atc-muted', style: 'padding:0 16px', text: 'Subscriptions (Claude, ChatGPT, Rocket.net, Google Workspace, Crisp…) once, as “Every month”. Mercury will fill this in automatically once it is connected.' }),
        form,
        h('div', { class: 'scroll' }, h('table', null, h('thead', null, h('tr', null, ['Date', 'Paid to', 'Category', 'Amount', 'Repeats', ''].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
          h('tbody', null, r.list.length ? r.list.map(function (e) {
            return h('tr', null, h('td', { text: e.date }), h('td', null, e.vendor, e.note ? h('div', { class: 'small atc-muted', text: e.note }) : null), h('td', { text: e.category_name }), h('td', { class: 'num', text: cash(e.amount) }),
              h('td', { text: e.repeats === 'none' ? 'Once' : (e.repeats === 'monthly' ? 'Every month' : 'Every year') + (e.ends ? ' until ' + e.ends : '') }),
              h('td', null, h('button', { class: 'link', type: 'button', text: 'Delete', onclick: function () { api('DELETE', '/expenses/' + e.id).then(load).catch(fail); } })));
          }) : h('tr', null, h('td', { colspan: 6, class: 'atc-muted', text: 'No expenses yet.' }))))));
    }
    function load() {
      clear(body); add(body, h('p', { class: 'atc-muted', text: 'Loading…' }));
      api('GET', '/accounting' + qs()).then(function (r) {
        clear(body);
        var p = r.pnl;
        add(body, [
          h('div', { class: 'stats' },
            h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Gross revenue' }), h('span', { class: 'big', text: m(p.net_paid) }), h('span', { class: 'small atc-muted', text: p.bookings + ' bookings' })),
            h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Our commission' }), h('span', { class: 'big', text: m(p.commission) })),
            h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Gross profit' }), h('span', { class: 'big', text: m(p.gross_profit) })),
            h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Expenses' }), h('span', { class: 'big', text: m(p.opex) })),
            h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Net income' }), h('span', { class: 'big' + (p.net_income < 0 ? ' neg' : ''), text: m(p.net_income) }))),
          stmt(p), months(r.months), expenses(r)
        ]);
      }).catch(fail);
    }
    load();
  }

  /* ---------- Discount codes ---------- */

  function viewCoupons() {
    clear(app);
    var tbody = h('tbody');
    var affs = [];
    function couponForm(c, done) {
      c = c || {};
      var code = h('input', { type: 'text', value: c.code || '', maxlength: 30, style: 'text-transform:uppercase', placeholder: 'SUMMER10' });
      var kind = h('select', null, h('option', { value: 'percent', selected: c.amount === null || c.amount === undefined, text: 'Percent off' }), h('option', { value: 'amount', selected: c.amount !== null && c.amount !== undefined, text: 'Amount off (USD)' }));
      var val = h('input', { type: 'number', min: 1, step: '0.01', value: c.percent !== null && c.percent !== undefined ? c.percent : (c.amount ? (c.amount / 100).toFixed(2) : ''), style: 'max-width:140px' });
      var owner = h('select', null, h('option', { value: 'platform', selected: c.owner !== 'affiliate', text: 'Ours (out of our share)' }), h('option', { value: 'affiliate', selected: c.owner === 'affiliate', text: 'An affiliate’s (out of its commission)' }));
      var aff = h('select', null, h('option', { value: '', text: 'Choose the affiliate' }), affs.map(function (a) { return h('option', { value: a.id, selected: a.id === c.party_id, text: a.name + ' · ' + a.code + ' · ' + pctBp(a.rate) }); }));
      var affRow = h('label', { class: 'field' }, h('span', { text: 'Affiliate' }), aff);
      var min = h('input', { type: 'number', min: 0, step: '1', value: c.min ? c.min / 100 : '', placeholder: 'none', style: 'max-width:140px' });
      var from = h('input', { type: 'date', value: c.from || '' }), to = h('input', { type: 'date', value: c.to || '' });
      var tfrom = h('input', { type: 'date', value: c.travel_from || '' }), tto = h('input', { type: 'date', value: c.travel_to || '' });
      var airports = h('input', { type: 'text', value: c.airports || '', placeholder: 'any airport (or e.g. CUN, TQO)', style: 'text-transform:uppercase' });
      var max = h('input', { type: 'number', min: 1, step: '1', value: c.max_uses || '', placeholder: 'no limit', style: 'max-width:140px' });
      var note = h('input', { type: 'text', value: c.note || '', maxlength: 190, placeholder: 'Where it is used (for us)' });
      var status = h('select', null, h('option', { value: 'active', selected: c.status !== 'off', text: 'On' }), h('option', { value: 'off', selected: c.status === 'off', text: 'Off' }));
      function sync() { affRow.hidden = owner.value !== 'affiliate'; if (owner.value === 'affiliate') kind.value = 'percent'; kind.disabled = owner.value === 'affiliate'; }
      owner.addEventListener('change', sync); sync();
      var btn = h('button', { class: 'btn dark', type: 'submit', text: c.id ? 'Save' : 'Create code' });
      return h('form', { class: 'card pad', style: 'gap:10px', onsubmit: function (e) {
        e.preventDefault(); btn.disabled = true;
        var body = { code: code.value, owner: owner.value, party_id: aff.value, min: min.value, from: from.value, to: to.value, travel_from: tfrom.value, travel_to: tto.value, airports: airports.value, max_uses: max.value, note: note.value, status: status.value };
        if (kind.value === 'percent') body.percent = val.value; else body.amount = val.value;
        api('POST', '/coupons' + (c.id ? '/' + c.id : ''), body).then(function () { toast(c.id ? 'Saved.' : 'Code created.'); done(); }).catch(function (x) { btn.disabled = false; fail(x); });
      } },
        h('strong', { text: c.id ? 'Edit ' + c.code : 'New discount code' }),
        h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Code' }), code), h('label', { class: 'field' }, h('span', { text: 'Who pays the discount' }), owner)),
        affRow,
        h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Discount' }), h('div', { class: 'atc-actions' }, kind, val)), h('label', { class: 'field' }, h('span', { text: 'Minimum booking (USD)' }), min)),
        h('strong', { class: 'small', text: 'Booking window: when the code can be used' }),
        h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Book from' }), from), h('label', { class: 'field' }, h('span', { text: 'Book until' }), to)),
        h('strong', { class: 'small', text: 'Travel window: dates of the rides (every ride of the booking)' }),
        h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Travel from' }), tfrom), h('label', { class: 'field' }, h('span', { text: 'Travel until' }), tto)),
        h('label', { class: 'field' }, h('span', { text: 'Airports (empty = all)' }), airports),
        h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Uses allowed' }), max), h('label', { class: 'field' }, h('span', { text: 'Status' }), status)),
        h('label', { class: 'field' }, h('span', { text: 'Note' }), note),
        h('p', { class: 'small atc-muted', text: 'Ours: up to 20% or a fixed amount; the provider is paid the same and an affiliate still earns its rate on what the traveler paid. An affiliate’s: up to its own rate, taken from its commission, and the booking counts as theirs.' }),
        h('div', null, btn));
    }
    var formBox = h('div');
    function load() {
      api('GET', '/coupons').then(function (rows) {
        clear(tbody);
        if (!rows.length) add(tbody, h('tr', null, h('td', { colspan: 6, class: 'atc-muted', text: 'No codes yet.' })));
        rows.forEach(function (c) {
          add(tbody, h('tr', null,
            h('td', null, h('code', { class: 'strong', text: c.code }), c.note ? h('div', { class: 'small atc-muted', text: c.note }) : null),
            h('td', { text: c.percent !== null ? c.percent + '%' : cash(c.amount) }),
            h('td', null, c.owner === 'affiliate' ? h('a', { href: C.base + 'affiliates/' + c.party_id + '/', 'data-go': 'affiliates/' + c.party_id, text: c.party }) : 'Ours'),
            h('td', { class: 'small', text: [c.min ? 'from ' + cash(c.min) : null, (c.from || c.to) ? 'book ' + (c.from || 'now') + ' → ' + (c.to || 'any time') : null, (c.travel_from || c.travel_to) ? 'travel ' + (c.travel_from || 'now') + ' → ' + (c.travel_to || 'any date') : null, c.airports ? c.airports : null].filter(Boolean).join(' · ') || '–' }),
            h('td', { text: c.uses + (c.max_uses ? ' of ' + c.max_uses : '') }),
            h('td', null, h('span', { class: 'chip ' + (c.state === 'Active' ? 'green' : 'grey'), text: c.state }), ' ', h('button', { class: 'link', type: 'button', text: 'Edit', onclick: function () { clear(formBox); add(formBox, couponForm(c, function () { clear(formBox); load(); })); window.scrollTo(0, 0); } }))));
        });
      }).catch(fail);
    }
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Discount codes' }), h('p', { class: 'atc-muted', text: 'Codes travelers type on the payment step. Each use is counted when the booking is paid.' })),
        h('button', { class: 'btn dark', type: 'button', text: 'New code', onclick: function () { clear(formBox); add(formBox, couponForm(null, function () { clear(formBox); load(); })); } })),
      formBox,
      h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
        h('thead', null, h('tr', null, ['Code', 'Discount', 'Paid by', 'Conditions', 'Uses', 'Status'].map(function (t) { return h('th', { scope: 'col', text: t }); }))), tbody)))
    ]);
    api('GET', '/affiliates?status=live').then(function (r) { affs = r; }).catch(function () {});
    load();
  }

  /* ---------- Tickets ---------- */

  var tkTone = { open: 'orange', waiting_us: 'orange', waiting_traveler: 'blue', waiting_provider: 'blue', resolved: 'green', closed: 'grey' };
  function tkLink(t) { return h('a', { class: 'strong', href: C.base + 'tickets/' + t.id + '/', 'data-go': 'tickets/' + t.id, text: t.ref }); }
  function tkChips(t) {
    return [h('span', { class: 'chip ' + (tkTone[t.status] || 'grey'), text: t.status_name }), t.urgent && t.open ? h('span', { class: 'chip red', text: 'Urgent' }) : null, t.overdue ? h('span', { class: 'chip red', text: 'Reply overdue' }) : null, t.held ? h('span', { class: 'chip orange', text: 'Money on hold' }) : null];
  }

  function newTicketForm(booking, onDone) {
    var types = { no_show: 'Driver didn’t show up or was late', wrong_vehicle: 'Wrong vehicle or service', overcharge: 'Asked to pay more', refund: 'Refund request', schedule: 'Flight or schedule problem', lost_item: 'Lost item', complaint: 'Complaint', traveler_no_show: 'Traveler didn’t show up', provider: 'Provider question', affiliate: 'Affiliate question', other: 'Something else' };
    var ref = h('input', { type: 'text', value: booking || '', placeholder: 'AT…', style: 'text-transform:uppercase' });
    var type = h('select', null, Object.keys(types).map(function (k) { return h('option', { value: k, text: types[k] }); }));
    var subject = h('input', { type: 'text', maxlength: 200, placeholder: 'Short title (optional)' });
    var body = h('textarea', { rows: 3, placeholder: 'What happened (our team only; reply to the traveler or provider from the ticket)' });
    var money = h('input', { type: 'number', min: 0, step: '0.01', placeholder: '0.00', style: 'max-width:140px' });
    var hold = h('input', { type: 'checkbox' });
    var btn = h('button', { class: 'btn dark', type: 'submit', text: 'Open ticket' });
    return h('form', { class: 'card pad', style: 'gap:10px', onsubmit: function (e) {
      e.preventDefault(); btn.disabled = true;
      api('POST', '/tickets', { booking: ref.value.trim(), type: type.value, subject: subject.value, body: body.value, money: money.value, hold: hold.checked ? 1 : 0 })
        .then(function (t) { toast('Ticket ' + t.ref + ' opened.'); onDone(t); }).catch(function (x) { btn.disabled = false; fail(x); });
    } },
      h('strong', { text: 'New ticket' }),
      h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Booking (optional)' }), ref), h('label', { class: 'field' }, h('span', { text: 'Type' }), type)),
      h('label', { class: 'field' }, h('span', { text: 'Title' }), subject),
      h('label', { class: 'field' }, h('span', { text: 'Note' }), body),
      h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Money at stake (USD)' }), money), h('label', { class: 'atc-inline', style: 'align-self:end' }, hold, ' Hold the provider’s and affiliate’s money for this booking')),
      h('div', null, btn));
  }

  function ticketsCard(b, number) {
    var list = b.tickets || [];
    var form = h('div', { hidden: true });
    return h('section', { class: 'card pad' + (list.some(function (t) { return t.open; }) ? ' warn' : '') },
      h('div', { class: 'row-flat' }, h('h2', { text: 'Tickets' }), h('button', { class: 'link', type: 'button', text: 'Open a ticket', onclick: function () {
        form.hidden = !form.hidden; if (!form.firstChild) add(form, newTicketForm(number, function (t) { go('tickets/' + t.id); }));
      } })),
      list.length ? h('div', { class: 'rows' }, list.map(function (t) {
        return h('a', { class: 'row', href: C.base + 'tickets/' + t.id + '/', 'data-go': 'tickets/' + t.id }, h('span', null, h('strong', { text: t.ref + ' · ' }), t.subject), h('span', { class: 'atc-actions' }, tkChips(t)));
      })) : h('p', { class: 'atc-muted small', text: 'No tickets on this booking.' }),
      form);
  }

  // Quote requests: travelers asking for a price where nothing can be booked online.
  /* ---------- Page images ---------- */

  function viewImages() {
    clear(app);
    var show = 'missing', airport = '', busy = false, stop = false;
    var info = h('div', { class: 'small atc-muted' });
    var pills = h('div', { class: 'pe-pills', role: 'group', 'aria-label': 'Show' });
    var sel = h('select', { 'aria-label': 'Airport', onchange: function () { airport = sel.value; load(); } });
    var batchN = h('select', { 'aria-label': 'How many' }, [1, 3, 5, 10, 25].map(function (n) { return h('option', { value: n, text: n + (n === 1 ? ' page' : ' pages') }); }));
    var batchBtn = h('button', { type: 'button', class: 'btn dark', text: 'Make the next images' });
    var stopBtn = h('button', { type: 'button', class: 'link', text: 'Stop after this one', style: 'display:none', onclick: function () { stop = true; stopBtn.textContent = 'Stopping…'; } });
    var list = h('div', { style: 'display:grid;gap:10px' });
    var rows = [];
    function drawPills() {
      clear(pills);
      [['missing', 'Still on a placeholder'], ['done', 'Have their own photo'], ['all', 'All']].forEach(function (o) {
        add(pills, h('button', { type: 'button', class: 'pe-pill' + (show === o[0] ? ' on' : ''), 'aria-pressed': show === o[0] ? 'true' : 'false', text: o[1], onclick: function () { show = o[0]; load(); } }));
      });
    }
    function make(p, row, prompt) {
      var btn = row.querySelector('button.mk'), img = row.querySelector('img'), st = row.querySelector('.st');
      btn.disabled = true; st.textContent = 'Making the image (about a minute)…'; st.className = 'st small';
      return api('POST', '/images/' + p.id, prompt ? { prompt: prompt } : {}).then(function (r) {
        img.src = r.url; img.style.display = '';
        p.own = true; st.textContent = 'Done: ' + r.file + ' is now the page photo.'; st.className = 'st small green';
        btn.disabled = false; btn.textContent = 'Make another';
      }).catch(function (e) { btn.disabled = false; st.textContent = e.message; st.className = 'st small red'; throw e; });
    }
    function altLine(p) {
      var txt = h('span', { text: p.alt || 'No ALT text yet' });
      var inp = h('input', { type: 'text', value: p.alt || '', style: 'width:100%;display:none', 'aria-label': 'ALT text' });
      var save = h('button', { type: 'button', class: 'btn', text: 'Save ALT', style: 'display:none', onclick: function () {
        save.disabled = true;
        api('POST', '/images/' + p.id + '/alt', { alt: inp.value }).then(function (r) { p.alt = r.alt; txt.textContent = r.alt; inp.style.display = 'none'; save.style.display = 'none'; save.disabled = false; toast('ALT saved.'); }).catch(function (e) { save.disabled = false; fail(e); });
      } });
      return h('div', { class: 'small', style: 'display:grid;gap:6px' },
        h('div', null, h('strong', { text: 'ALT: ' }), txt, ' ', h('button', { type: 'button', class: 'link', text: 'Edit', onclick: function () { var on = inp.style.display === 'none'; inp.style.display = on ? '' : 'none'; save.style.display = on ? '' : 'none'; if (on) inp.focus(); } })),
        inp, save);
    }
    function card(p) {
      var prompt = h('textarea', { rows: 4, style: 'width:100%;display:none', 'aria-label': 'Prompt' });
      var row = h('div', { class: 'card pad', style: 'display:grid;grid-template-columns:160px 1fr;gap:14px;align-items:start' },
        h('a', { href: p.full || p.thumb || '#', target: '_blank', rel: 'noopener', title: 'Open the full image' }, h('img', { src: p.thumb || '', alt: '', style: 'width:160px;aspect-ratio:3/2;object-fit:cover;border-radius:8px;background:#eee' + (p.thumb ? '' : ';display:none') })),
        h('div', { style: 'display:grid;gap:6px' },
          h('div', null, h('a', { href: p.link, target: '_blank', rel: 'noopener', class: 'strong', text: p.title }), p.status === 'draft' ? h('span', { class: 'chip grey', style: 'margin-left:8px', text: 'Draft' }) : null,
            h('span', { class: 'chip ' + (p.own ? 'green' : 'orange'), style: 'margin-left:8px', text: p.own ? 'Own photo' : 'Placeholder' })),
          h('div', { class: 'small atc-muted', text: p.slug + '.webp' + (p.made ? ' · made ' + p.made + ' UTC' : '') }),
          p.own ? altLine(p) : null,
          h('div', { class: 'st small' }),
          prompt,
          h('div', { class: 'atc-actions' },
            h('button', { type: 'button', class: 'btn mk', text: p.own ? 'Make another' : 'Make image', onclick: function () { make(p, row, prompt.style.display === 'none' ? '' : prompt.value).catch(function () {}); } }),
            h('button', { type: 'button', class: 'link', text: 'See or change the prompt', onclick: function () {
              if (prompt.style.display !== 'none') { prompt.style.display = 'none'; return; }
              api('GET', '/images/' + p.id + '/prompt').then(function (r) { if (!prompt.value) prompt.value = r.prompt; prompt.style.display = ''; }).catch(fail);
            } }))));
      rows.push({ p: p, row: row });
      return row;
    }
    batchBtn.onclick = function () {
      if (busy) return;
      var todo = rows.filter(function (x) { return !x.p.own; }).slice(0, parseInt(batchN.value, 10));
      if (!todo.length) { toast('Nothing left on a placeholder here.'); return; }
      busy = true; stop = false; batchBtn.disabled = true; stopBtn.style.display = ''; stopBtn.textContent = 'Stop after this one';
      var i = 0, ok = 0;
      (function next() {
        if (stop || i >= todo.length) {
          busy = false; batchBtn.disabled = false; stopBtn.style.display = 'none';
          toast(ok + ' image' + (ok === 1 ? '' : 's') + ' made.');
          return;
        }
        var x = todo[i++];
        x.row.scrollIntoView({ block: 'center', behavior: 'smooth' });
        make(x.p, x.row).then(function () { ok++; setTimeout(next, 3000); }).catch(function () { setTimeout(next, 3000); });
      })();
    };
    function load() {
      drawPills();
      api('GET', '/images?show=' + show + (airport ? '&airport=' + encodeURIComponent(airport) : '')).then(function (r) {
        clear(list); rows = [];
        if (sel.options.length <= 1) {
          clear(sel);
          add(sel, h('option', { value: '', text: 'All airports' }));
          r.airports.forEach(function (a) { add(sel, h('option', { value: a, text: a, selected: a === airport })); });
        }
        clear(info);
        add(info, r.key_set ? r.missing + ' of ' + r.total + ' destination pages are still on a placeholder photo.' : h('span', { class: 'red', text: 'The OpenAI key is not set yet. Add this line to wp-config.php: define( \'ATC_OPENAI_KEY\', \'sk-…\' );' }));
        batchBtn.disabled = !r.key_set;
        if (!r.pages.length) add(list, h('p', { class: 'atc-muted', text: 'No pages here.' }));
        r.pages.forEach(function (p) { add(list, card(p)); });
      }).catch(fail);
    }
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Page images' }), h('p', { class: 'atc-muted', text: 'Make the main photo of each destination page with OpenAI. The image is saved as the page’s name (for example managua-airport-to-granada.webp), gets the destination as its alt text and becomes the page photo straight away. Each image takes about a minute and costs a few cents on your OpenAI account.' }))),
      info,
      h('div', { class: 'atc-actions', style: 'margin:10px 0' }, sel, batchN, batchBtn, stopBtn),
      pills, list]);
    load();
  }

  function viewQuotes() {
    clear(app);
    var st = 'open';
    var list = h('div', { style: 'display:grid;gap:14px' });
    var pills = h('div', { class: 'pe-pills', role: 'group', 'aria-label': 'Show' });
    var label = { 'new': ['New, nobody asked', 'red'], asked: ['Asked providers', 'orange'], priced: ['Price in: send it', 'red'], quoted: ['Price sent', 'green'], won: ['Booked', 'green'], closed: ['Closed', 'grey'] };
    function drawPills() {
      clear(pills);
      [['open', 'Open'], ['won', 'Booked'], ['closed', 'Closed'], ['all', 'All']].forEach(function (o) {
        add(pills, h('button', { type: 'button', class: 'pe-pill' + (st === o[0] ? ' on' : ''), 'aria-pressed': st === o[0] ? 'true' : 'false', text: o[1], onclick: function () { st = o[0]; load(); } }));
      });
    }
    function card(q) {
      var offers = h('div', { style: 'display:grid;gap:8px' });
      if (!q.offers.length) add(offers, h('p', { class: 'small atc-muted', text: q.asked.length ? 'No price yet.' : 'Nobody to ask at this airport: find companies and email them, or add them to the directory.' }));
      q.offers.forEach(function (o) {
        var price = h('input', { type: 'number', min: 1, step: '0.01', value: o.retail, style: 'max-width:120px', 'aria-label': 'Price for the traveler' });
        var sent = q.sent && q.sent.email === o.email;
        var who = h('div', null, h('div', { class: 'strong', text: (o.company || o.email) + ' · ' + o.vehicle }), h('div', { class: 'small atc-muted', text: 'They get USD ' + Number(o.amount).toFixed(2) + ' · ' + o.email + (o.notes ? ' · ' + o.notes : '') }));
        if (q.booking) {
          // Already booked at an estimated price: the ride is given from the booking, which charges the card.
          var over = q.pay_up_to && Math.round(o.amount * 100) > q.pay_up_to;
          add(offers, h('div', { class: 'card pad', style: 'display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between' }, who,
            h('div', { class: 'atc-actions' }, over ? h('span', { class: 'chip red', text: 'Over the ' + cash(q.pay_up_to) + ' we can pay' }) : h('span', { class: 'chip green', text: 'Within ' + cash(q.pay_up_to) }),
              h('a', { class: 'btn dark', href: C.base + 'bookings/' + q.booking + '/', target: '_blank', rel: 'noopener', text: 'Give the ride in the booking' }))));
          return;
        }
        add(offers, h('div', { class: 'card pad', style: 'display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between' },
          who,
          h('div', { class: 'atc-actions' }, h('span', { class: 'small', text: 'Traveler pays USD' }), price,
            h('button', { type: 'button', class: sent ? 'btn' : 'btn dark', text: sent ? 'Sent ✓ (send again)' : 'Send to traveler', onclick: function (e) {
              e.target.disabled = true;
              api('POST', '/quotes/' + q.id + '/send', { email: o.email, price: price.value }).then(function () { toast('Price sent to the traveler.'); load(); }).catch(function (x) { e.target.disabled = false; fail(x); });
            } }),
            q.status !== 'won' ? h('button', { type: 'button', class: 'btn', text: 'Book this quote', title: 'Make the booking at this price and email the traveler the payment link', onclick: function (e) {
              if (!confirm('Make the booking at USD ' + Number(price.value).toFixed(2) + ' and email ' + q.traveler + ' the payment link?')) return;
              e.target.disabled = true;
              api('POST', '/quotes/' + q.id + '/book', { offer: o.email, price: price.value, send: 1 }).then(function (r) { toast('Booking ' + r.booking + ' made' + (r.emailed ? ', payment link sent.' : '.')); load(); }).catch(function (x) { e.target.disabled = false; fail(x); });
            } }) : null)));
      });
      // A price that came by email or WhatsApp: book it by hand.
      if (!q.booking && q.status !== 'won' && q.status !== 'closed') {
        var bp = h('input', { type: 'number', min: 1, step: '0.01', placeholder: 'Traveler pays', style: 'max-width:130px', 'aria-label': 'Traveler pays, USD' });
        var ba = h('input', { type: 'number', min: 1, step: '0.01', placeholder: 'Company gets', style: 'max-width:130px', 'aria-label': 'Company gets, USD' });
        var bc = h('input', { type: 'text', placeholder: 'Company', style: 'max-width:180px', 'aria-label': 'Company' });
        var bv = h('input', { type: 'text', placeholder: 'Vehicle (e.g. Minivan)', style: 'max-width:170px', 'aria-label': 'Vehicle' });
        add(offers, h('details', { class: 'card pad' }, h('summary', { class: 'strong', text: 'Book this quote by hand (price came by email or WhatsApp)' }),
          h('div', { class: 'atc-actions', style: 'flex-wrap:wrap;gap:8px;margin-top:8px' }, bp, ba, bc, bv,
            h('button', { type: 'button', class: 'btn dark', text: 'Book and send the payment link', onclick: function (e) {
              if (!(+bp.value > 0) || !(+ba.value > 0) || +ba.value > +bp.value) { toast('Give what the traveler pays and what the company gets (lower).', true); return; }
              if (!confirm('Make the booking at USD ' + Number(bp.value).toFixed(2) + ' and email ' + q.traveler + ' the payment link?')) return;
              e.target.disabled = true;
              api('POST', '/quotes/' + q.id + '/book', { price: bp.value, amount: ba.value, company: bc.value, vehicle: bv.value, send: 1 }).then(function (r) { toast('Booking ' + r.booking + ' made' + (r.emailed ? ', payment link sent.' : '.')); load(); }).catch(function (x) { e.target.disabled = false; fail(x); });
            } })),
          h('p', { class: 'small atc-muted', text: 'The booking keeps this price; after payment, give the ride to the company in the booking (or pay them by hand if they are not on the platform).' })));
      }
      function setStatus(s) { api('POST', '/quotes/' + q.id + '/status', { status: s }).then(function () { load(); }).catch(fail); }
      return h('div', { class: 'card pad', style: 'gap:10px' },
        h('div', { class: 'atc-actions', style: 'justify-content:space-between' },
          h('div', null, h('strong', { text: q.number + ' · ' + q.airport }), q.new_airport ? h('span', { class: 'chip orange', style: 'margin-left:8px', text: 'New airport' }) : null,
            q.booking ? h('span', { class: 'chip blue', style: 'margin-left:8px', text: 'Booked at an estimated price · card on hold' }) : null,
            h('div', { class: 'small atc-muted' }, q.created + ' · ' + q.traveler + (q.came_from && q.came_from !== 'direct' ? ' · from ' + q.came_from : ''), q.booking ? [' · ', bookingLink(q.booking), q.pay_up_to ? ' · we can pay up to ' + cash(q.pay_up_to) : ''] : null)),
          h('span', { class: 'chip ' + (label[q.status] || ['', 'grey'])[1], text: (label[q.status] || [q.status])[0] })),
        h('div', { class: 'small', text: q.trip.slice(1).join(' · ') }),
        h('div', { class: 'small atc-muted', text: q.asked.length ? 'Asked: ' + q.asked.join(', ') : 'Nobody was asked automatically.' }),
        offers,
        h('div', { class: 'atc-actions' },
          q.status !== 'won' && q.status !== 'closed' ? h('button', { type: 'button', class: 'btn', text: 'Ask new companies', title: 'Email the trip to providers and directory companies added since, never twice to the same one', onclick: function (e) { e.target.disabled = true; api('POST', '/quotes/' + q.id + '/ask', {}).then(function (r) { toast(r.asked_now.length ? 'Asked: ' + r.asked_now.join(', ') : 'No new company with an email for this airport yet.'); load(); }).catch(function (x) { e.target.disabled = false; fail(x); }); } }) : null,
          q.status !== 'won' ? h('button', { type: 'button', class: 'btn', text: 'Mark as booked', onclick: function () { setStatus('won'); } }) : null,
          q.status !== 'closed' ? h('button', { type: 'button', class: 'link', text: 'Close', onclick: function () { setStatus('closed'); } }) : null));
    }
    function load() {
      drawPills();
      api('GET', '/quotes?status=' + st).then(function (r) {
        clear(list);
        if (!r.quotes.length) add(list, h('p', { class: 'atc-muted', text: 'No quote requests here.' }));
        r.quotes.forEach(function (q) { add(list, card(q)); });
      }).catch(fail);
    }
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Quote requests' }), h('p', { class: 'atc-muted', text: 'Travelers who asked for a price where nothing could be booked online: an airport we don’t have yet, an address no provider covers, or a group too big for one vehicle. Providers at that airport and directory companies in that city get the trip by email and send their price here. The traveler’s price adds our 25%, rounded up.' }))),
      pills, list]);
    load();
  }

  function viewTickets() {
    clear(app);
    var params = new URLSearchParams(location.search);
    var st = { status: params.get('status') || 'open', q: '', mine: false };
    var tbody = h('tbody');
    var pills = h('div', { class: 'pe-pills', role: 'group', 'aria-label': 'Show' });
    var q = h('input', { type: 'search', placeholder: 'Booking, title or provider', 'aria-label': 'Find a ticket' });
    var mine = h('input', { type: 'checkbox' });
    var form = h('div', { hidden: true });
    var counts = {};
    function drawPills() {
      clear(pills);
      [['open', 'Open'], ['urgent', 'Urgent or overdue'], ['waiting_us', 'Waiting on us'], ['holds', 'Money on hold'], ['resolved', 'Resolved'], ['all', 'All']].forEach(function (o) {
        var n = { open: counts.open, urgent: counts.urgent, waiting_us: counts.us, holds: counts.holds }[o[0]];
        add(pills, h('button', { type: 'button', class: 'pe-pill' + (st.status === o[0] ? ' on' : ''), 'aria-pressed': st.status === o[0] ? 'true' : 'false', text: o[1] + (n ? ' · ' + n : ''), onclick: function () { st.status = o[0]; load(); } }));
      });
    }
    function load() {
      api('GET', '/tickets?status=' + st.status + '&q=' + encodeURIComponent(q.value) + (mine.checked ? '&mine=1' : '')).then(function (r) {
        counts = r.counts; drawPills(); clear(tbody);
        if (!r.tickets.length) add(tbody, h('tr', null, h('td', { colspan: 6, class: 'atc-muted', text: st.status === 'open' ? 'No open tickets.' : 'Nothing here.' })));
        r.tickets.forEach(function (t) {
          add(tbody, h('tr', null,
            h('td', null, tkLink(t), h('div', { class: 'small atc-muted', text: 'by ' + t.opened_by + ' · ' + t.created })),
            h('td', null, h('div', { class: 'strong', text: t.subject }), h('div', { class: 'small atc-muted', text: t.type_name })),
            h('td', null, t.booking ? bookingLink(t.booking) : '–', t.provider ? h('div', { class: 'small atc-muted', text: t.provider }) : null),
            h('td', { class: 'nowrap', text: t.money ? cash(t.money) : '–' }),
            h('td', null, h('div', { text: t.updated }), h('div', { class: 'small atc-muted', text: 'last: ' + t.last_by + (t.assigned ? ' · ' + t.assigned : '') })),
            h('td', null, h('div', { class: 'atc-actions' }, tkChips(t)))));
        });
      }).catch(fail);
    }
    var tm; q.addEventListener('input', function () { clearTimeout(tm); tm = setTimeout(load, 300); });
    mine.addEventListener('change', load);
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Tickets' }), h('p', { class: 'atc-muted', text: 'Problems on bookings from travelers, providers, card disputes and low ratings. First reply within 48 hours; urgent ones (trip in the next 48 hours, disputes) the same day.' })),
        h('button', { class: 'btn dark', type: 'button', text: 'New ticket', onclick: function () { form.hidden = !form.hidden; if (!form.firstChild) add(form, newTicketForm('', function (t) { go('tickets/' + t.id); })); } })),
      form,
      h('div', { class: 'pe-bar' }, pills, h('label', { class: 'atc-inline small' }, mine, ' Mine'), q),
      h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
        h('thead', null, h('tr', null, ['Ticket', 'About', 'Booking', 'At stake', 'Last reply', 'Status'].map(function (t) { return h('th', { scope: 'col', text: t }); }))), tbody)))
    ]);
    drawPills(); load();
  }

  function viewTicket(id) {
    clear(app);
    add(app, h('p', { class: 'atc-muted', text: 'Loading…' }));
    api('GET', '/tickets/' + id).then(function draw(t) {
      clear(app);
      var bi = t.booking_info;
      function upd(body, msg) { return api('POST', '/tickets/' + id, body).then(function (n) { toast(msg || 'Saved.'); draw(n); }).catch(fail); }
      // Thread
      var thread = h('ol', { class: 'thread' }, t.messages.map(function (m) {
        return h('li', { class: 'msg ' + m.author + (m.audience === 'internal' ? ' internal' : '') },
          h('div', { class: 'small atc-muted strong' }, m.name + ' · ' + m.role + ' · ' + m.when + ' UTC', h('span', { class: 'chip ' + (m.audience === 'internal' ? 'grey' : 'blue'), text: m.audience === 'internal' ? 'internal' : 'seen by ' + m.audience })),
          h('div', { class: 'body', text: m.body }));
      }));
      var to = h('select', null, h('option', { value: 'internal', text: 'Internal note (our team only)' }), bi ? h('option', { value: 'traveler', text: 'Reply to the traveler (email)' }) : null, t.party_id ? h('option', { value: 'provider', text: 'Reply to the provider (email + portal)' }) : null);
      var text = h('textarea', { rows: 4 });
      var send = h('button', { class: 'btn dark', type: 'button', text: 'Send', onclick: function () {
        send.disabled = true;
        api('POST', '/tickets/' + id + '/reply', { audience: to.value, body: text.value }).then(function (n) { toast(to.value === 'internal' ? 'Note added.' : 'Sent.'); draw(n); }).catch(function (x) { send.disabled = false; fail(x); });
      } });
      // Side: status, assign, hold
      var status = h('select', null, Object.keys({ open: 1, waiting_traveler: 1, waiting_provider: 1, waiting_us: 1, resolved: 1, closed: 1 }).map(function (k) {
        return h('option', { value: k, selected: t.status === k, text: { open: 'Open', waiting_traveler: 'Waiting on the traveler', waiting_provider: 'Waiting on the provider', waiting_us: 'Waiting on us', resolved: 'Resolved', closed: 'Closed' }[k] });
      }));
      status.addEventListener('change', function () { upd({ status: status.value }, 'Status changed.'); });
      var who = h('select', null, h('option', { value: '0', text: 'Nobody' }), (t.staff || []).map(function (s) { return h('option', { value: s.id, selected: s.id === t.assigned_id, text: s.name }); }));
      who.addEventListener('change', function () { upd({ assigned_to: who.value }, 'Assigned.'); });
      // Resolve
      var res = h('div', { class: 'card pad', hidden: true, style: 'gap:10px' });
      if (t.open || t.held) {
        var outcome = h('select', null, [['no_fault', 'Provider not at fault: pay as usual'], ['provider_fault', 'Provider at fault: don’t pay them (affiliate commission reversed too)'], ['partial', 'Partly: the provider gets…'], ['no_money', 'No money changes']].map(function (o) { return h('option', { value: o[0], text: o[1] }); }));
        var pAmt = h('input', { type: 'number', min: 0, step: '0.01', value: bi ? (bi.provider_cents / 100).toFixed(2) : '', style: 'max-width:140px' });
        var pRow = h('label', { class: 'field', hidden: true }, h('span', { text: 'Provider gets in total (USD)' }), pAmt);
        outcome.addEventListener('change', function () { pRow.hidden = outcome.value !== 'partial'; });
        var refund = h('input', { type: 'number', min: 0, step: '0.01', placeholder: '0.00', style: 'max-width:140px' });
        var note = h('textarea', { rows: 2, placeholder: 'What we decided (sent to the people you tick below)' });
        var tt = h('input', { type: 'checkbox', checked: !!bi }), tp = h('input', { type: 'checkbox', checked: !!t.party_id });
        var go2 = h('button', { class: 'btn dark', type: 'button', text: 'Resolve', onclick: function () {
          go2.disabled = true;
          api('POST', '/tickets/' + id + '/resolve', { outcome: outcome.value, provider: pAmt.value, refund: refund.value, note: note.value, tell_traveler: tt.checked ? 1 : 0, tell_provider: tp.checked ? 1 : 0 })
            .then(function (n) { toast('Resolved.'); draw(n); }).catch(function (x) { go2.disabled = false; fail(x); });
        } });
        add(res, [h('strong', { text: 'Resolve' }), h('label', { class: 'field' }, h('span', { text: 'Outcome' }), outcome), pRow,
          bi && !bi.legacy ? h('label', { class: 'field' }, h('span', { text: 'Refund to the traveler’s card (USD, optional; up to ' + cash(bi.total - bi.refunded) + ')' }), refund) : null,
          h('label', { class: 'field' }, h('span', { text: 'Decision' }), note),
          bi ? h('label', { class: 'atc-inline' }, tt, ' Tell the traveler') : null, t.party_id ? h('label', { class: 'atc-inline' }, tp, ' Tell the provider') : null,
          h('div', null, go2)]);
      }
      add(app, [
        h('a', { class: 'back', href: C.base + 'tickets/', 'data-go': 'tickets', text: '← Tickets' }),
        h('section', { class: 'card pad' },
          h('div', { class: 'atc-actions' }, h('h1', { text: t.ref }), tkChips(t)),
          h('p', { class: 'strong', text: t.subject }),
          h('p', { class: 'atc-muted', text: t.type_name + ' · opened by ' + t.opened_by + ' · ' + t.created + ' UTC' + (t.due && t.open ? ' · reply due ' + t.due + ' UTC' : '') + (t.outcome ? ' · outcome: ' + t.outcome.replace('_', ' ') : '') }),
          t.dispute ? h('p', null, h('a', { href: 'https://dashboard.stripe.com/disputes/' + t.dispute, target: '_blank', rel: 'noopener', text: 'Answer the dispute in Stripe ↗' })) : null,
          h('div', { class: 'atc-actions' }, (t.open || t.held) ? h('button', { class: 'btn dark', type: 'button', text: 'Resolve…', onclick: function () { res.hidden = !res.hidden; } }) : null)),
        res,
        h('div', { class: 'pe-split' },
          h('div', { class: 'pe-left' },
            h('section', { class: 'card pad' }, h('h2', { text: 'Conversation' }), t.messages.length ? thread : h('p', { class: 'atc-muted', text: 'No messages yet.' }),
              h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Who reads it' }), to)), h('label', { class: 'field' }, h('span', { text: 'Message' }), text), h('div', null, send))),
          h('div', { class: 'bk-side' },
            h('section', { class: 'card pad' }, h('h2', { text: 'Ticket' }), h('label', { class: 'field' }, h('span', { text: 'Status' }), status), h('label', { class: 'field' }, h('span', { text: 'Assigned to' }), who),
              h('div', { class: 'atc-actions' },
                h('button', { class: 'link', type: 'button', text: t.urgent ? 'Not urgent' : 'Mark urgent', onclick: function () { upd({ urgent: t.urgent ? 0 : 1 }); } }),
                bi ? h('button', { class: 'link', type: 'button', text: t.held ? 'Release the money' : 'Hold the money', onclick: function () { upd({ hold: t.held ? 0 : 1 }, t.held ? 'Released: it goes into the next payout.' : 'On hold: kept out of payouts until resolved.'); } }) : null)),
            bi ? h('section', { class: 'card pad' }, h('h2', { text: 'Booking' }),
              h('div', { class: 'kv' }, kv('Reference', bookingLink(bi.number)), kv('Status', bi.status), kv('Traveler', bi.traveler), kv('Email', bi.email), kv('Phone', bi.phone), kv('Paid', cash(bi.total) + (bi.refunded ? ' · refunded ' + cash(bi.refunded) : '')))) : null,
            t.lines && t.lines.length ? h('section', { class: 'card pad money' }, h('h2', { text: 'Money on this booking' }), h('table', { class: 'bare' }, h('tbody', null, t.lines.map(function (l) {
              return h('tr', null, h('th', { scope: 'row' }, h('div', { text: l.role + (l.name ? ' · ' + l.name : '') }), h('div', { class: 'small atc-muted', text: l.status.replace('_', ' ') + (l.in_payout ? ' · in a payout' : '') })), h('td', { text: (l.amount < 0 ? '− ' : '') + cash(Math.abs(l.amount)) }));
            })))) : null))
      ]);
    }).catch(fail);
  }

  /* ---------- Affiliates ---------- */

  function pctBp(bp) { return (bp / 100).toString().replace(/\.0+$/, '') + '%'; }
  var affTone = { live: 'green', pending: 'orange', paused: 'orange', declined: 'grey' };
  var affLabel = { live: 'Approved', pending: 'To review', paused: 'Paused', declined: 'Declined' };

  function viewAffiliates() {
    clear(app);
    var params = new URLSearchParams(location.search);
    var st = params.get('status') || '';
    var tbody = h('tbody');
    var pills = h('div', { class: 'pe-pills', role: 'group', 'aria-label': 'Show' });
    var q = h('input', { type: 'search', placeholder: 'Find by name, email or code', 'aria-label': 'Find an affiliate' });
    var all = [];
    function drawPills() {
      clear(pills);
      [['', 'All'], ['pending', 'To review'], ['live', 'Approved'], ['paused', 'Paused'], ['declined', 'Declined']].forEach(function (o) {
        add(pills, h('button', { type: 'button', class: 'pe-pill' + (st === o[0] ? ' on' : ''), 'aria-pressed': st === o[0] ? 'true' : 'false', text: o[1], onclick: function () { st = o[0]; drawPills(); draw(); } }));
      });
    }
    function draw() {
      clear(tbody);
      var t = q.value.trim().toLowerCase();
      var rows = all.filter(function (a) { return (!st || a.status === st) && (!t || (a.name + ' ' + a.email + ' ' + a.code + ' ' + a.contact).toLowerCase().indexOf(t) > -1); });
      if (!rows.length) add(tbody, h('tr', null, h('td', { colspan: 7, class: 'atc-muted', text: 'No affiliates match.' })));
      rows.forEach(function (a) {
        add(tbody, h('tr', null,
          h('td', null, h('a', { class: 'strong', href: C.base + 'affiliates/' + a.id + '/', 'data-go': 'affiliates/' + a.id, text: a.name }), h('div', { class: 'small atc-muted', text: [a.contact, a.email].filter(Boolean).join(' · ') })),
          h('td', null, h('code', { text: a.code }), a.invited ? h('div', { class: 'small atc-muted', text: 'invited by an affiliate' }) : null),
          h('td', { text: pctBp(a.rate) + (a.custom ? ' (own rate)' : '') }),
          h('td', { text: String(a.clicks) }),
          h('td', { text: String(a.bookings) }),
          h('td', { class: 'strong nowrap', text: cash(a.earned) }),
          h('td', null, h('span', { class: 'chip ' + (affTone[a.status] || 'grey'), text: affLabel[a.status] || a.status }), h('div', { class: 'small atc-muted', text: 'since ' + a.since }))));
      });
    }
    q.addEventListener('input', draw);
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Affiliates' }), h('p', { class: 'atc-muted', text: 'Sites, agencies and creators who send us travelers. They earn their rate on completed bookings within 30 days of a click, and the affiliate who invited them earns the referral rate. Approving sends them the invitation to their panel.' }))),
      h('div', { class: 'pe-bar' }, pills, q),
      h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
        h('thead', null, h('tr', null, ['Affiliate', 'Code', 'Rate', 'Clicks', 'Bookings', 'Commission', 'Status'].map(function (t) { return h('th', { scope: 'col', text: t }); }))), tbody)))
    ]);
    drawPills();
    add(tbody, h('tr', null, h('td', { colspan: 7, class: 'atc-muted', text: 'Loading…' })));
    api('GET', '/affiliates').then(function (r) { all = r; draw(); }).catch(fail);
  }

  function viewAffiliate(id) {
    clear(app);
    add(app, h('p', { class: 'atc-muted', text: 'Loading…' }));
    api('GET', '/affiliates/' + id).then(function draw(a) {
      clear(app);
      if (a.warning) toast(a.warning, true);
      function save(body, msg) { return api('POST', '/affiliates/' + id, body).then(function (n) { toast(msg || 'Saved.'); draw(n); }).catch(fail); }
      var actions = h('div', { class: 'atc-actions' });
      if (a.status === 'pending') add(actions, [
        h('button', { class: 'btn dark', type: 'button', text: 'Approve and send the invitation', onclick: function (e) { e.target.disabled = true; save({ status: 'live' }, 'Approved. The invitation is on its way.'); } }),
        h('button', { class: 'btn', type: 'button', text: 'Decline', onclick: function () { save({ status: 'declined' }, 'Declined.'); } })]);
      if (a.status === 'live') add(actions, h('button', { class: 'btn', type: 'button', text: 'Pause', onclick: function () { save({ status: 'paused' }, 'Paused: their links still work, but bookings no longer earn commission.'); } }));
      if (a.status === 'paused' || a.status === 'declined') add(actions, h('button', { class: 'btn dark', type: 'button', text: a.status === 'paused' ? 'Turn back on' : 'Approve after all', onclick: function () { save({ status: 'live' }, 'Approved.'); } }));
      if (a.status === 'live' && a.portal.state !== 'active') add(actions, h('button', { class: 'link', type: 'button', text: a.portal.state === 'invited' ? 'Resend the invitation' : 'Send the invitation', onclick: function (e) {
        e.target.disabled = true; api('POST', '/affiliates/' + id + '/invite').then(function (r) { toast('Sent to ' + r.sent_to + (r.test ? ' (test mode)' : '') + '.'); }).catch(fail);
      } }));
      add(actions, h('a', { class: 'btn', href: '/portal/?view_affiliate=' + id, target: '_blank', rel: 'noopener', text: 'See their panel ↗' }));
      var rate = h('input', { type: 'number', min: 0, max: 30, step: '0.5', value: a.custom ? a.rate / 100 : '', placeholder: (a.default / 100) + ' (default)', style: 'max-width:140px' });
      var st = a.stats;
      add(app, [
        h('a', { class: 'back', href: C.base + 'affiliates/', 'data-go': 'affiliates', text: '← Affiliates' }),
        h('section', { class: 'card pad' },
          h('div', { class: 'atc-actions' }, h('h1', { text: a.name }), h('span', { class: 'chip ' + (affTone[a.status] || 'grey'), text: affLabel[a.status] || a.status }), h('code', { text: a.code })),
          h('p', { class: 'atc-muted', text: [a.contact, a.email, a.phone, 'since ' + a.since].filter(Boolean).join(' · ') }),
          a.website ? h('p', null, h('a', { href: a.website, target: '_blank', rel: 'noopener', text: a.website + ' ↗' })) : null,
          a.about ? h('p', { class: 'note', text: a.about }) : null,
          a.parent ? h('p', { class: 'small' }, 'Invited by ', h('a', { href: C.base + 'affiliates/' + a.parent.id + '/', 'data-go': 'affiliates/' + a.parent.id, text: a.parent.name })) : null,
          actions),
        h('div', { class: 'stats' },
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Clicks this month' }), h('span', { class: 'big', text: String(st.clicks) })),
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Bookings this month' }), h('span', { class: 'big', text: String(st.bookings) })),
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Commission waiting' }), h('span', { class: 'big', text: cash(st.pending) })),
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Earned, to pay' }), h('span', { class: 'big', text: cash(st.earned) })),
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Paid' }), h('span', { class: 'big', text: cash(st.paid) }))),
        h('div', { class: 'pe-split' },
          h('div', { class: 'pe-left' },
            h('section', { class: 'card pad' }, h('h2', { text: 'Bookings' }),
              a.bookings.length ? h('div', { class: 'scroll' }, h('table', null,
                h('thead', null, h('tr', null, ['Reference', 'Trip', 'Status', 'Total', 'Commission'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
                h('tbody', null, a.bookings.map(function (b) {
                  return h('tr', null, h('td', null, bookingLink(b.number), h('div', { class: 'small atc-muted', text: 'booked ' + b.booked + (b.for_client ? ' · by them for a client' : '') + (b.referral ? ' · referral' : '') })),
                    h('td', null, h('div', { text: b.where }), h('div', { class: 'small atc-muted', text: b.trip })), h('td', { text: b.status }), h('td', { class: 'nowrap', text: cash(b.total) }), h('td', { class: 'strong nowrap' }, cash(b.commission), h('div', { class: 'small atc-muted', text: b.cstatus })));
                })))) : h('p', { class: 'atc-muted', text: 'No bookings yet.' })),
            a.referred.length ? h('section', { class: 'card pad' }, h('h2', { text: 'Affiliates they invited' }), h('div', { class: 'rows' }, a.referred.map(function (r) {
              return h('a', { class: 'row', href: C.base + 'affiliates/' + r.id + '/', 'data-go': 'affiliates/' + r.id }, h('span', { text: r.name }), h('span', { class: 'chip ' + (affTone[r.status] || 'grey'), text: affLabel[r.status] || r.status }));
            }))) : null),
          h('div', { class: 'bk-side' },
            h('section', { class: 'card pad' }, h('h2', { text: 'Commission rate' }),
              h('label', { class: 'field' }, h('span', { text: 'Rate (%), empty = default ' + pctBp(a.default) }), rate),
              h('div', { class: 'atc-actions' }, h('button', { class: 'btn dark', type: 'button', text: 'Save rate', onclick: function () { save({ rate: rate.value }, 'Rate saved. It applies to new bookings.'); } }))),
            h('section', { class: 'card pad' }, h('h2', { text: 'Link and panel' }),
              a.link ? h('p', { class: 'small' }, h('code', { text: a.link })) : null,
              h('p', { class: 'small atc-muted', text: { active: 'Using the panel', invited: 'Invited ' + (a.portal.invited_at || '').slice(0, 10) + ', no password yet', not_invited: 'Not invited yet' }[a.portal.state] })),
            h('section', { class: 'card pad' }, h('h2', { text: 'Payout details' }),
              h('p', { class: 'small', text: a.payout.set ? ({ paypal: 'PayPal', wise: 'Wise', bank: 'Bank' }[a.payout.method] || a.payout.method) + ' · ' + (a.payout.email || ((a.payout.bank ? a.payout.bank + ' · ' : '') + 'ending ' + a.payout.last4)) : 'Not added yet.' }))))
      ]);
    }).catch(fail);
  }

  /* ---------- Bookings ---------- */

  // Bookings always open in a new tab, so the list you came from stays where it was.
  function bookingLink(n) { return h('a', { class: 'strong ref', href: C.base + 'bookings/' + n + '/', target: '_blank', rel: 'noopener', title: 'Opens in a new tab', text: n }); }

  function viewBookings() {
    clear(app);
    var params = new URLSearchParams(location.search);
    var st = { status: params.get('status') || '', q: params.get('q') || '', page: 1 };
    var tbody = h('tbody');
    var info = h('span', { class: 'small atc-muted' });
    var pager = h('div', { class: 'atc-actions' });
    var search = h('input', { type: 'search', placeholder: 'Find a reference', 'aria-label': 'Find a booking by reference', value: st.q });
    var pills = h('div', { class: 'pe-pills', role: 'group', 'aria-label': 'Show' });
    var opts = [['', 'All'], ['upcoming', 'Coming up'], ['no_provider', 'No provider'], ['paid', 'Paid'], ['unpaid', 'Not paid'], ['cancelled', 'Cancelled']];
    function drawPills() {
      clear(pills);
      opts.forEach(function (o) {
        add(pills, h('button', { type: 'button', class: 'pe-pill' + (st.status === o[0] ? ' on' : ''), 'aria-pressed': st.status === o[0] ? 'true' : 'false', text: o[1], onclick: function () { st.status = o[0]; st.page = 1; drawPills(); load(); } }));
      });
    }
    add(app, [
      h('div', { class: 'atc-head' },
        h('div', null, h('h1', { text: 'Bookings' }), h('p', { class: 'atc-muted', text: 'Every booking, newest first. Pick-up times in the airport\'s local time.' })),
        h('a', { class: 'btn dark', href: C.home, target: '_blank', rel: 'noopener', title: 'Book on the site while signed in: at payment you can pay with the client\'s card or email them the payment link.', text: 'New booking for a client ↗' })),
      h('div', { class: 'pe-bar' }, pills, search),
      h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
        h('thead', null, h('tr', null, ['Reference', 'Pick-up', 'Route', 'Vehicle', 'Pax', 'Provider', 'Total', 'Status'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
        tbody))),
      h('div', { class: 'pe-bar' }, info, pager)
    ]);
    drawPills();
    var timer;
    search.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { st.q = search.value; st.page = 1; load(); }, 300); });
    function load() {
      var qs = '?status=' + encodeURIComponent(st.status) + '&q=' + encodeURIComponent(st.q) + '&page=' + st.page;
      api('GET', '/bookings' + qs).then(function (r) {
        clear(tbody); clear(pager);
        if (!r.bookings.length) add(tbody, h('tr', null, h('td', { colspan: 8, class: 'atc-muted', text: 'No bookings match.' })));
        r.bookings.forEach(function (b) {
          add(tbody, h('tr', null,
            h('td', null, bookingLink(b.number), h('div', { class: 'small atc-muted', text: 'booked ' + b.booked + (b.legacy ? ' · old site' : '') })),
            h('td', { class: 'strong', text: b.travel || '–' }),
            h('td', null, h('div', { text: b.route || '–' }), h('div', { class: 'small atc-muted', text: b.trip === 'round_trip' ? 'Round trip' : 'One way' })),
            h('td', { text: b.vehicle || '–' }),
            h('td', { text: String(b.pax) }),
            h('td', null, b.provider ? document.createTextNode(b.provider) : (b.status === 'Paid' ? h('span', { class: 'chip red', text: 'Nobody yet' }) : '–')),
            h('td', { class: 'strong nowrap', text: cash(b.total) }),
            h('td', null, h('span', { class: 'chip ' + b.tone, text: b.status }))));
        });
        info.textContent = r.total + ' booking' + (r.total === 1 ? '' : 's') + (r.pages > 1 ? ' · page ' + r.page + ' of ' + r.pages : '');
        if (r.page > 1) add(pager, h('button', { class: 'btn', type: 'button', text: '← Newer', onclick: function () { st.page--; load(); } }));
        if (r.page < r.pages) add(pager, h('button', { class: 'btn', type: 'button', text: 'Older →', onclick: function () { st.page++; load(); } }));
      }).catch(fail);
    }
    load();
  }

  function kv(label, value) {
    return h('div', null, h('div', { class: 'small atc-muted strong', text: label }), h('div', { class: 'strong kv-v' }, value === null || value === undefined || value === '' ? '–' : value));
  }

  /* Team actions on a booking: resend, refund or cancel, service code. */
  function bookingActions(b, number, draw) {
    var a = b.actions || {};
    var box = h('div', { class: 'bk-actions' });
    var panel = h('div', { class: 'card pad', hidden: true, style: 'gap:10px;margin-top:10px' });
    var resend = a.can_resend ? h('button', { type: 'button', class: 'btn', text: 'Resend confirmation', onclick: function () {
      resend.disabled = true;
      api('POST', '/bookings/' + number + '/resend').then(function (nb) { toast('Confirmation sent again to ' + nb.traveler.email + '.'); }).catch(fail).then(function () { resend.disabled = false; });
    } }) : null;
    var refundBtn = a.refund_left > 0 || a.can_cancel ? h('button', { type: 'button', class: 'btn', text: 'Refund or cancel', onclick: function () { panel.hidden = !panel.hidden; } }) : null;
    if (refundBtn) {
      var amt = h('input', { type: 'number', min: 0, step: '0.01', max: (a.refund_left / 100).toFixed(2), value: (a.refund_left / 100).toFixed(2), style: 'max-width:160px' });
      var cancel = h('input', { type: 'checkbox', checked: true });
      var reason = h('input', { type: 'text', placeholder: 'Reason (the traveler does not see it)' });
      var go = h('button', { type: 'button', class: 'btn danger', text: 'Refund' });
      function label() { var v = +amt.value || 0; go.textContent = (cancel.checked ? 'Cancel booking' + (v ? ' and refund ' : '') : 'Refund ') + (v ? cash(Math.round(v * 100)) : ''); }
      amt.addEventListener('input', label); cancel.addEventListener('change', label); label();
      go.addEventListener('click', function () {
        go.disabled = true;
        api('POST', '/bookings/' + number + '/refund', { amount: amt.value, cancel: cancel.checked ? 1 : 0, reason: reason.value }).then(function (nb) { toast(cancel.checked ? 'Booking cancelled. Traveler and provider emailed.' : 'Refund sent. The traveler got an email.'); draw(nb); }).catch(function (e) { go.disabled = false; fail(e); });
      });
      add(panel, [
        h('strong', { text: 'Refund or cancel' }),
        h('span', { class: 'small atc-muted', text: a.refund_left > 0 ? 'Up to ' + cash(a.refund_left) + ' can go back to the traveler’s card (Stripe).' : 'Nothing left to refund through Stripe.' }),
        h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Refund (USD)' }), amt), h('label', { class: 'field' }, h('span', { text: 'Reason' }), reason)),
        a.can_cancel ? h('label', { class: 'atc-inline' }, cancel, ' Also cancel the booking (rides and provider pay are cancelled; traveler and provider are emailed)') : null,
        h('div', null, go)
      ]);
      if (!a.can_cancel) { cancel.checked = false; label(); }
    }
    var code = a.service_code ? h('span', { class: 'small atc-muted', text: 'Service code ' + a.service_code + (a.code_tries ? ' · ' + a.code_tries + ' wrong tries' : '') }) : null;
    var unlock = a.code_locked ? h('button', { type: 'button', class: 'btn', text: 'Unlock service code', onclick: function () {
      unlock.disabled = true; api('POST', '/bookings/' + number + '/unlock').then(function (nb) { toast('Unlocked: the provider can try the code again.'); draw(nb); }).catch(fail);
    } }) : null;
    // Estimated price, card on hold: release it when no provider can do the ride.
    var release = b.payment && b.payment.state === 'authorized' ? h('button', { type: 'button', class: 'btn danger', text: 'No provider: release the hold', onclick: function () {
      if (!window.confirm('Cancel this booking and release the hold on the card? The traveler is told we could not confirm a driver and pays nothing.')) return;
      release.disabled = true;
      api('POST', '/bookings/' + number + '/release', { reason: 'No provider found' }).then(function (nb) { toast('Hold released and booking cancelled. The traveler was told.'); draw(nb); }).catch(function (x) { release.disabled = false; fail(x); });
    } }) : null;
    // Cash on arrival: the card is only a guarantee. Release it (paid in cash) or charge it (no-show).
    var cashBtns = b.payment && b.payment.state === 'cash_hold' ? [
      h('button', { type: 'button', class: 'btn', text: 'Cash paid: release the card', onclick: function (e) {
        if (!window.confirm('Release the card hold? Do this when the driver collected the cash.')) return;
        e.target.disabled = true; api('POST', '/bookings/' + number + '/cash-release').then(function () { toast('Card released.'); location.reload(); }).catch(function (x) { e.target.disabled = false; fail(x); });
      } }),
      h('button', { type: 'button', class: 'btn danger', text: 'No-show: charge the card', onclick: function (e) {
        var amt = window.prompt('Charge how much (USD)? Leave empty for the full price.', '');
        if (amt === null) return;
        e.target.disabled = true; api('POST', '/bookings/' + number + '/cash-charge', { amount: amt }).then(function (r) { toast('Charged ' + cash(r.charged) + '.'); location.reload(); }).catch(function (x) { e.target.disabled = false; fail(x); });
      } })
    ] : null;
    add(box, [h('div', { class: 'atc-actions' }, resend, refundBtn, release, cashBtns, unlock, code), panel]);
    return box;
  }

  function reassignBox(l, number, draw, bk) {
    var wrap = h('div');
    var others = ((bk && bk.legs) || []).filter(function (x) { return x.id !== l.id && x.can_reassign; });
    var both = h('input', { type: 'checkbox', checked: true });
    var open = h('button', { type: 'button', class: l.status === 'released' ? 'btn dark' : 'link', text: l.status === 'released' ? 'Give this ride to another provider' : 'Change provider', onclick: function () { form.hidden = !form.hidden; } });
    var sel = h('select', null, h('option', { value: '', text: l.candidates.length ? 'Choose a provider' : 'No provider covers this zone' }), l.candidates.map(function (c, i) {
      return h('option', { value: c.service_id, 'data-i': i, text: c.label + (c.suggested === null ? ' · no price for this zone' : ' · gets ' + cash(c.suggested)) + (c.retail !== null && c.retail > l.retail ? ' · sells ' + cash(c.retail) : '') + (c.current ? ' (now)' : '') });
    }));
    var amt = h('input', { type: 'number', min: 0, step: '0.01', placeholder: '0.00', style: 'max-width:140px' });
    var tell = h('input', { type: 'checkbox', checked: true });
    // Price difference: the traveler pays it, or we absorb it.
    var diffBox = h('div', { class: 'card warn pad', hidden: true, style: 'gap:8px' });
    var askPay = h('input', { type: 'radio', name: 'diff' + l.id, value: 'ask', checked: true });
    var absorb = h('input', { type: 'radio', name: 'diff' + l.id, value: 'absorb' });
    var chargeAmt = h('input', { type: 'number', min: 1, step: '0.01', style: 'max-width:140px' });
    var chargeWhy = h('input', { type: 'text', maxlength: 160 });
    var share = h('span', { class: 'small strong' });
    function picked() { var o = sel.options[sel.selectedIndex]; return o && o.getAttribute('data-i') !== null ? l.candidates[+o.getAttribute('data-i')] : null; }
    function update() {
      var c = picked();
      // Old-site bookings can't take a card payment here, so any difference is ours.
      var diff = c && c.retail !== null && !l.legacy ? c.retail - l.retail : 0;
      diffBox.hidden = !(diff > 0);
      if (diff > 0) {
        clear(diffBox);
        add(diffBox, [
          h('strong', { text: 'This service sells for ' + cash(c.retail) + '. The traveler paid ' + cash(l.retail) + ' for this ride: ' + cash(diff) + ' more.' }),
          h('label', { class: 'atc-inline' }, askPay, ' Ask the traveler to pay the difference (email with a card payment link)'),
          h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Amount to ask (USD)' }), chargeAmt), h('label', { class: 'field' }, h('span', { text: 'What for (the traveler sees it)' }), chargeWhy)),
          h('label', { class: 'atc-inline' }, absorb, ' We absorb it (the traveler pays nothing more)'),
          h('span', { class: 'small atc-muted', text: 'The ride changes now either way. If the traveler doesn’t pay, you can cancel the request or change the ride back.' })
        ]);
        if (!chargeAmt.dataset.touched) chargeAmt.value = (diff / 100).toFixed(2);
        if (!chargeWhy.dataset.touched) chargeWhy.value = 'Upgrade to ' + c.label.split(' · ').slice(1).join(' · ').replace(/\s*\(up to \d+\)/, '');
      }
      var got = Math.round((+amt.value || 0) * 100);
      var extra = diff > 0 && askPay.checked ? Math.round((+chargeAmt.value || 0) * 100) : 0;
      var ours = l.retail + extra - got;
      share.textContent = c ? 'Our share on this ride after the change: ' + (ours < 0 ? '− ' : '') + cash(Math.abs(ours)) + (extra ? ' (once the traveler pays)' : '') : '';
      share.className = 'small strong' + (ours < 0 ? ' neg' : '');
    }
    chargeAmt.addEventListener('input', function () { chargeAmt.dataset.touched = 1; update(); });
    chargeWhy.addEventListener('input', function () { chargeWhy.dataset.touched = 1; });
    askPay.addEventListener('change', update); absorb.addEventListener('change', update); amt.addEventListener('input', update);
    sel.addEventListener('change', function () { var c = picked(); if (c && c.suggested !== null) amt.value = (c.suggested / 100).toFixed(2); delete chargeAmt.dataset.touched; delete chargeWhy.dataset.touched; update(); });
    var save = h('button', { type: 'button', class: 'btn dark', text: 'Give the ride', onclick: function () {
      if (!sel.value) { toast('Choose a provider first.', true); return; }
      var body = { leg: l.id, service_id: sel.value, amount: amt.value, tell: tell.checked ? 1 : 0 };
      if (others.length && both.checked) body.legs = [l.id].concat(others.map(function (x) { return x.id; }));
      if (!diffBox.hidden && askPay.checked) { body.charge = chargeAmt.value; body.charge_reason = chargeWhy.value; }
      save.disabled = true;
      api('POST', '/bookings/' + number + '/reassign', body).then(function (nb) {
        if (nb.warning) toast(nb.warning, true); else toast(body.charge ? 'Done. The new provider got the booking, and the traveler got the payment request.' : 'Done. The new provider got the booking by email.');
        draw(nb);
      }).catch(function (e) { save.disabled = false; fail(e); });
    } });
    var form = h('div', { class: 'card pad', hidden: true, style: 'gap:10px' },
      h('strong', { text: 'Give this ride to' }),
      h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Provider and vehicle' }), sel), h('label', { class: 'field' }, h('span', { text: 'They get (USD)' }), amt)),
      diffBox,
      share,
      others.length ? h('label', { class: 'atc-inline' }, both, ' Also give the other ride' + (others.length > 1 ? 's' : '') + ' of this booking (same provider and amount per ride, one email each)') : null,
      h('label', { class: 'atc-inline' }, tell, ' Tell the traveler (email with the new provider)'),
      h('span', { class: 'small atc-muted', text: 'The current provider is told the ride is no longer theirs.' }),
      h('div', null, save));
    if (l.status === 'released') add(wrap, h('p', { class: 'chip red', text: 'Handed back by the provider: needs a new one' }));
    add(wrap, [h('div', null, open), form]);
    return wrap;
  }

  function chargesBox(b, number, draw) {
    var a = b.actions || {};
    var list = b.charges || [];
    if (!a.can_charge && !list.length) return null;
    var panel = h('div', { class: 'card pad', hidden: true, style: 'gap:10px' });
    var amt = h('input', { type: 'number', min: 1, step: '0.01', placeholder: '0.00', style: 'max-width:160px' });
    var why = h('input', { type: 'text', maxlength: 160, placeholder: 'e.g. Extra stop at the supermarket' });
    var go = h('button', { type: 'button', class: 'btn dark', text: 'Send the payment request', onclick: function () {
      go.disabled = true;
      api('POST', '/bookings/' + number + '/charge', { amount: amt.value, reason: why.value }).then(function (nb) { toast('Sent. The traveler got an email with a payment link.'); draw(nb); }).catch(function (e) { go.disabled = false; fail(e); });
    } });
    add(panel, [h('strong', { text: 'Ask the traveler to pay more' }),
      h('div', { class: 'grid2' }, h('label', { class: 'field' }, h('span', { text: 'Amount (USD)' }), amt), h('label', { class: 'field' }, h('span', { text: 'What for (the traveler sees it)' }), why)),
      h('span', { class: 'small atc-muted', text: 'They pay by card on Stripe. When paid, it adds to the booking total and to our share. Set the provider’s pay with Change provider.' }),
      h('div', null, go)]);
    var tone = { open: 'orange', paid: 'green', cancelled: 'grey' };
    var label = { open: 'Waiting for payment', paid: 'Paid', cancelled: 'Cancelled' };
    return h('section', { class: 'card pad' },
      h('h2', { text: 'Extra payments' }),
      list.length ? h('div', { class: 'rows' }, list.map(function (c) {
        var stop = c.status === 'open' ? h('button', { type: 'button', class: 'link', text: 'Cancel request', onclick: function () {
          stop.disabled = true;
          api('POST', '/bookings/' + number + '/charge-cancel', { id: c.id }).then(function (nb) { toast('Request cancelled.'); draw(nb); }).catch(function (e) { stop.disabled = false; fail(e); });
        } }) : null;
        return h('div', null, h('span', null, h('div', { text: c.reason }), h('div', { class: 'small atc-muted', text: 'Asked ' + c.created + (c.paid_at ? ' · paid ' + c.paid_at : '') })),
          h('span', { class: 'atc-actions' }, h('strong', { text: cash(c.amount) }), h('span', { class: 'chip ' + tone[c.status], text: label[c.status] }), stop));
      })) : h('p', { class: 'small atc-muted', text: 'Nothing asked so far.' }),
      a.can_charge ? h('div', null, h('button', { type: 'button', class: 'link', text: 'Ask the traveler to pay more', onclick: function () { panel.hidden = !panel.hidden; } })) : null,
      panel);
  }

  function noShowBox(l, number, draw) {
    var note = h('input', { type: 'text', placeholder: 'Why (optional, for our records)' });
    function decide(pay) {
      return function (e) {
        e.target.disabled = true;
        api('POST', '/bookings/' + number + '/noshow', { leg: l.id, pay: pay ? 1 : 0, note: note.value }).then(function (nb) { toast(pay ? 'Accepted: the provider is paid.' : 'Rejected: the provider is not paid for this ride.'); draw(nb); }).catch(function (x) { e.target.disabled = false; fail(x); });
      };
    }
    return h('div', { class: 'card warn pad', style: 'gap:8px' },
      h('strong', { text: 'No-show reported by the provider' }),
      h('span', { class: 'small atc-muted', text: 'Read their note in “What happened”. Accepting pays them; rejecting does not. To refund the traveler, use Refund or cancel.' }),
      note,
      h('div', { class: 'atc-actions' }, h('button', { type: 'button', class: 'btn dark', text: 'Accept: pay the provider', onclick: decide(true) }), h('button', { type: 'button', class: 'btn', text: 'Reject: don’t pay', onclick: decide(false) })));
  }

  function viewBooking(number) {
    clear(app);
    add(app, h('p', { class: 'atc-muted', text: 'Loading…' }));
    api('GET', '/bookings/' + encodeURIComponent(number)).then(function draw(b) {
      clear(app);
      var leg0 = b.legs[0] || {};
      var noteBox = h('textarea', { rows: 2, placeholder: 'Add a note' });
      var noteBtn = h('button', { class: 'btn', type: 'button', text: 'Add note', onclick: function () {
        noteBtn.disabled = true;
        api('POST', '/bookings/' + encodeURIComponent(number) + '/notes', { text: noteBox.value }).then(function (nb) { toast('Note added.'); draw(nb); }).catch(fail).then(function () { noteBtn.disabled = false; });
      } });
      add(app, [
        h('a', { class: 'back', href: C.base + 'bookings/', 'data-go': 'bookings', text: '← Bookings' }),
        h('section', { class: 'card pad bk-head' },
          h('div', null,
            h('div', { class: 'atc-actions' }, h('h1', { text: b.number }), h('span', { class: 'chip ' + b.tone, text: b.status }), b.legacy ? h('span', { class: 'chip grey', text: 'From the old site' }) : null),
            h('p', { class: 'atc-muted', text: [b.traveler.name || null, 'booked ' + b.booked, b.source.site || null, (b.lang || '').toUpperCase()].filter(Boolean).join(' · ') })),
          b.legacy ? h('p', { class: 'small atc-muted', text: 'Booked and paid on the old site: refunds and trip changes are done there. You can still give a ride that is ahead to another provider (below); we then pay that provider here.' }) : bookingActions(b, number, draw)),
        h('div', { class: 'pe-split' },
          h('div', { class: 'pe-left' },
            b.legs.map(function (l, i) {
              return h('section', { class: 'card pad' },
                h('h2', { text: (b.legs.length > 1 ? (i === 0 ? 'Going' : 'Coming back') : 'Trip') + ' · ' + (l.direction === 'arrival' ? 'from the airport' : 'to the airport') }),
                h('div', { class: 'kv' },
                  kv('Pick-up', l.pickup ? l.pickup + ' (' + l.timezone + ')' : null),
                  kv('Airport', l.airport),
                  kv(l.direction === 'arrival' ? 'Drop-off' : 'Pick-up place', (l.direction === 'arrival' ? l.to : l.from) + (l.zone ? ' · zone ' + l.zone : '')),
                  kv('Vehicle and party', [l.vehicle, (b.pax.adults + b.pax.children) + ' passengers', l.bags ? l.bags + ' bags' : null].filter(Boolean).join(' · ')),
                  kv('Provider', l.party_id ? h('a', { href: C.base + 'providers/' + l.party_id + '/', 'data-go': 'providers/' + l.party_id, text: l.provider }) : h('span', { class: 'chip red', text: 'Nobody yet' })),
                  kv('Flight', l.flight || null)),
                l.notes ? h('p', { class: 'note', text: 'Note from the traveler: ' + l.notes }) : null,
                l.can_ack ? h('div', { class: 'row-flat', style: 'gap:10px;flex-wrap:wrap;align-items:center' },
                  h('span', { class: 'chip orange', text: 'Not confirmed by the provider' }),
                  h('button', { class: 'btn', type: 'button', text: 'Mark as confirmed', title: 'The provider confirmed by phone, WhatsApp or email', onclick: function (e) {
                    var how = window.prompt('How did the provider confirm? (for example WhatsApp)', 'WhatsApp');
                    if (how === null) return;
                    e.target.disabled = true;
                    api('POST', '/bookings/' + number + '/ack', { leg: l.id, how: how }).then(function () { toast('Marked as confirmed.'); viewBooking(number); }).catch(function (x) { e.target.disabled = false; fail(x); });
                  } })) : (l.acknowledged ? h('p', { class: 'small atc-muted', text: 'Confirmed by the provider ' + l.acknowledged }) : null),
                l.noshow_open ? noShowBox(l, number, draw) : null,
                l.can_reassign ? reassignBox(l, number, draw, b) : null);
            }),
            b.extras && b.extras.length ? h('section', { class: 'card pad' }, h('h2', { text: 'Extras' }), h('table', { class: 'bare' }, h('tbody', null, b.extras.map(function (x) { return h('tr', null, h('th', { scope: 'row' }, h('div', { text: x.label }), h('div', { class: 'small atc-muted', text: 'provider gets ' + cash(x.provider) })), h('td', { text: cash(x.retail) })); })))) : null,
            ticketsCard(b, number),
            h('section', { class: 'card pad' },
              h('h2', { text: 'Traveler' }),
              b.legacy && !b.traveler.name ? h('p', { class: 'atc-muted', text: 'Name, email and phone were not copied from the old site; they are on the old site\'s booking.' }) :
                h('div', { class: 'kv' }, kv('Name', b.traveler.name), kv('Email', b.traveler.email), kv('Mobile and WhatsApp', b.traveler.phone), kv('Account', b.traveler.account))),
            h('section', { class: 'card pad' },
              h('h2', { text: 'What happened' }),
              h('ol', { class: 'timeline' }, b.events.map(function (e) {
                return h('li', null, h('span', { class: 'atc-muted small strong', text: e.when }), h('span', null, h('strong', { text: e.note ? 'Note: ' : '' }), e.what, h('span', { class: 'atc-muted', text: ' · ' + e.who })));
              })),
              h('label', { class: 'field' }, h('span', { text: 'Internal note (our team only)' }), noteBox),
              h('div', { class: 'atc-actions' }, noteBtn))),
          h('div', { class: 'bk-side' },
            h('section', { class: 'card pad money' },
              h('h2', { text: 'The money, both ways' }),
              h('table', { class: 'bare' }, h('tbody', null, b.money.map(function (m, i) {
                return h('tr', { class: i === b.money.length - 1 && b.money.length > 2 ? 'total' : '' },
                  h('th', { scope: 'row' }, h('div', { text: m.party }), m.status ? h('div', { class: 'small atc-muted', text: m.status }) : null),
                  h('td', { text: (m.amount < 0 ? '− ' : '') + cash(Math.abs(m.amount)) }));
              })))),
            chargesBox(b, number, draw),
            h('section', { class: 'card pad' },
              h('h2', { text: 'Payment' }),
              h('div', { class: 'rows' },
                h('div', null, h('span', { text: 'State' }), h('strong', { text: b.payment.state === 'authorized' ? 'Card on hold, not charged' : (b.payment.state === 'released' ? 'Hold released, not charged' : b.payment.state) })),
                b.payment.hold ? h('div', null, h('span', { text: 'Hold released by itself' }), h('strong', { text: b.payment.hold })) : null,
                b.payment.estimate ? h('p', { class: 'small atc-muted', style: 'margin:0', text: 'Booked at an estimated price (one local company\'s price + 50%). Give the ride to a provider below: that charges the card. Cancel releases the hold.' + (b.payment.quote ? ' Price request ' + b.payment.quote + ' went to the companies at this airport.' : '') }) : null,
                b.payment.estimate && (b.payment.estimate_for || []).length ? h('p', { class: 'small', style: 'margin:4px 0 0' }, [h('strong', { text: 'Sold at the price of: ' }), document.createTextNode(b.payment.estimate_for.map(function (e) { return (e.company || 'unknown company') + ' (' + cash(e.market) + (e.email ? ', ' + e.email : (e.phone ? ', ' + e.phone : '')) + ')' + (b.payment.estimate_for.length > 1 ? ' · ' + e.direction : ''); }).join('; '))]) : null,
                h('div', null, h('span', { text: 'Method' }), h('strong', { text: b.payment.method ? b.payment.method.charAt(0).toUpperCase() + b.payment.method.slice(1) : '–' })),
                b.payment.stripe ? h('div', null, h('span', { text: 'Stripe payment' }), h('a', { href: 'https://dashboard.stripe.com/payments/' + b.payment.stripe, target: '_blank', rel: 'noopener', text: 'Open in Stripe ↗' })) : null,
                h('div', null, h('span', { text: 'Refunded' }), h('strong', { text: b.payment.refunded ? cash(b.payment.refunded) : 'nothing' })))),
            h('section', { class: 'card pad' },
              h('h2', { text: 'Where it came from' }),
              h('div', { class: 'rows' },
                h('div', null, h('span', { text: 'Site' }), h('strong', { text: b.source.site || '–' })),
                h('div', null, h('span', { text: 'Channel' }), h('strong', { text: b.channel })),
                b.source.ads && b.source.ads.channel ? h('div', null, h('span', { text: 'Came from' }), h('strong', { text: b.source.ads.channel
                  + (b.source.ads.utm_campaign ? ' · campaign ' + b.source.ads.utm_campaign : '')
                  + (b.source.ads.gclid || b.source.ads.gbraid || b.source.ads.wbraid ? ' · Google click id kept' : '')
                  + (b.source.ads.landing ? ' · landed on ' + b.source.ads.landing : '')
                  + (b.source.ads.at ? ' (' + b.source.ads.at + ')' : '') })) : null,
                b.source.ga ? h('div', null, h('span', { text: 'Analytics' }), h('strong', { text: b.source.ga })) : null,
                b.source.country ? h('div', null, h('span', { text: 'Booked from' }), h('strong', { text: (function (c) { try { return new Intl.DisplayNames(['en'], { type: 'region' }).of(c) || c; } catch (e) { return c; } })(b.source.country) + (b.source.device ? ' · ' + b.source.device : '') })) : null,
                b.source.twin && b.source.twin.number ? h('div', null, h('span', { text: b.source.twin.kind === 'paid' ? 'Booked as' : 'Tried again' }), bookingLink(b.source.twin.number)) : null,
                b.source.reminded ? h('div', null, h('span', { text: 'Reminder' }), h('strong', { text: /^skipped/.test(b.source.reminded) ? 'Not sent (' + b.source.reminded.replace(/^skipped: /, '') + ')' : 'Sent ' + b.source.reminded + ' UTC' })) : null,
                b.source.trail && b.source.trail.start_page ? h('div', null, h('span', { text: 'Searched from' }), h('strong', { text: b.source.trail.start_type + ' · ' + b.source.trail.start_page })) : null,
                b.source.trail && b.source.trail.entry_page ? h('div', null, h('span', { text: 'Visit began on' }), h('strong', { text: b.source.trail.entry_type + ' · ' + b.source.trail.entry_page + (b.source.trail.source ? ' · from ' + b.source.trail.source : '') })) : null,
                (b.source.pay_errors || []).length ? h('div', null, h('span', { text: 'Card failed' }), h('strong', { text: b.source.pay_errors.map(function (e) { return e.msg + (e.code ? ' (' + e.code + ')' : ''); }).join(' · ') })) : null,
                h('div', null, h('span', { text: 'Affiliate' }), b.source.affiliate_id ? h('a', { href: C.base + 'affiliates/' + b.source.affiliate_id + '/', 'data-go': 'affiliates/' + b.source.affiliate_id, text: b.source.affiliate }) : h('strong', { text: 'none' })),
                b.source.referrer ? h('div', null, h('span', { text: 'Invited by' }), h('strong', { text: b.source.referrer })) : null,
                b.source.booked_by ? h('div', null, h('span', { text: 'Booked by' }), h('strong', { text: b.source.booked_by })) : null,
                b.source.link_sent ? h('div', null, h('span', { text: 'Payment link sent' }), h('strong', { text: b.source.link_sent.slice(0, 16) })) : null,
                h('div', null, h('span', { text: 'Coupon' }), h('strong', { text: b.source.coupon || 'none' })),
                b.source.area ? h('div', null, h('span', { text: 'Their area name' }), h('strong', { text: b.source.area })) : null))))
      ]);
    }).catch(fail);
  }

  /* ---------- Dashboard ---------- */

  function cash(c) { return 'USD ' + (c / 100).toLocaleString('en-US', { minimumFractionDigits: c % 100 ? 2 : 0, maximumFractionDigits: 2 }); }
  // A dashboard number; with a path it opens that list (e.g. 'bookings/?status=paid').
  function stat(label, value, sub, path) {
    var kids = [h('span', { class: 'small atc-muted strong', text: label }), h('strong', { class: 'big', text: String(value) }), sub ? h('span', { class: 'small atc-muted', text: sub }) : null];
    if (!path) return h('div', { class: 'stat' }, kids);
    return h('a', { class: 'stat link', href: C.base + path, onclick: function (e) { if (e.metaKey || e.ctrlKey) return; e.preventDefault(); history.pushState({}, '', C.base + path); route(); window.scrollTo(0, 0); } }, kids);
  }
  function tripsTable(rows, empty) {
    if (!rows.length) return h('p', { class: 'atc-muted pad-x', text: empty });
    return h('div', { class: 'scroll' }, h('table', null,
      h('thead', null, h('tr', null, ['Pick-up (local time)', 'Booking', 'Airport', 'Trip', 'Vehicle', 'Pax', 'Provider'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
      h('tbody', null, rows.map(function (r) {
        return h('tr', null,
          h('td', { class: 'strong', text: r.when || '–' }),
          h('td', null, bookingLink(r.number)),
          h('td', { text: r.airport || '–' }),
          h('td', null, h('div', { text: (r.direction === 'arrival' ? 'Airport → ' : '→ Airport · ') + (r.zone || '') }), h('div', { class: 'small atc-muted', text: r.place || '' })),
          h('td', { text: r.vehicle || '–' }),
          h('td', { text: String(r.pax) }),
          h('td', null, r.party_id ? h('a', { href: C.base + 'providers/' + r.party_id + '/', 'data-go': 'providers/' + r.party_id, text: r.provider }) : h('span', { class: 'chip red', text: 'Nobody yet' })));
      }))));
  }
  function bookingChip(r) {
    if (r.status === 'cancelled') return h('span', { class: 'chip grey', text: r.payment === 'refunded' ? 'Cancelled, refunded' : 'Cancelled' });
    if (r.status === 'held') return h('span', { class: 'chip orange', text: 'Not paid' });
    return h('span', { class: 'chip green', text: 'Paid' });
  }

  function demandCard(dm) {
    if (!dm || (!dm.airport.length && !dm.address.length && !dm.unpriced.length)) {
      return h('section', { class: 'card pad' }, h('h2', { text: 'What travelers asked for and we don’t sell yet' }), h('p', { class: 'atc-muted', text: 'Nothing yet. Airports we don’t have, addresses outside our zones and areas nobody has priced show here as travelers search for them.' }));
    }
    function list(title, rows, hint, airportCol) {
      if (!rows.length) return null;
      return h('div', null, h('p', { class: 'label', text: title }), h('p', { class: 'small atc-muted', text: hint }),
        h('div', { class: 'scroll' }, h('table', { class: 'narrow' }, h('tbody', null, rows.map(function (r) {
          var x = h('button', { class: 'link', type: 'button', text: 'Dismiss', onclick: function () {
            api('POST', '/demand/' + r.id).then(function () { x.closest('tr').remove(); }).catch(fail);
          } });
          return h('tr', null,
            h('td', null, h('div', { class: 'strong', text: r.term }), r.map ? h('a', { class: 'small', href: 'https://www.google.com/maps?q=' + encodeURIComponent(r.map), target: '_blank', rel: 'noopener', text: 'See on the map ↗' }) : null),
            airportCol ? h('td', { text: r.airport || '' }) : null,
            h('td', { class: 'nowrap', text: r.hits + (r.hits === 1 ? ' search' : ' searches') }),
            h('td', { class: 'small atc-muted nowrap', text: 'last ' + r.last }),
            h('td', null, x));
        })))));
    }
    return h('section', { class: 'card pad' },
      h('h2', { text: 'What travelers asked for and we don’t sell yet' }),
      list('Airports we don’t have', dm.airport, 'What they typed in the airport box and we could not find. Add the airport and its providers.', false),
      list('Addresses outside our zones', dm.address, 'Bookable once a zone covers them: draw or widen a zone.', true),
      list('Zones nobody has priced', dm.unpriced, 'The zone exists but no live provider has a price there.', true));
  }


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
          h('button', { type: 'button', class: 'btn', text: 'Send a test alert', onclick: function (e) { e.target.disabled = true; api('POST', '/push/test').then(function (r) { toast(r.sent ? 'Sent. It should appear in a few seconds.' : 'No device found. Turn alerts off and on again.', !r.sent); }).catch(fail).then(function () { e.target.disabled = false; }); } }),
          h('button', { type: 'button', class: 'link', text: 'Turn off on this device', onclick: function () {
            reg().then(function (r) { return r.pushManager.getSubscription(); }).then(function (s) {
              if (!s) return; var ep = s.endpoint; return s.unsubscribe().then(function () { return api('POST', '/push/unsubscribe', { endpoint: ep }); });
            }).then(function () { toast('Alerts are off on this device.'); draw('off'); }).catch(fail);
          } })));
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
        .then(function (s) { if (s && Notification.permission === 'granted') draw('on'); }).catch(function () {});
    }
    return card;
  }

  function viewDashboard() {
    clear(app);
    add(app, h('p', { class: 'atc-muted', text: 'Loading…' }));
    api('GET', '/dashboard').then(function (d) {
      clear(app);
      var m = d.month, all = d.all, pr = d.providers, td = d.todo;
      window.setTimeout(function () { var hd = app.querySelector('.atc-head'); var c = alertsCard('team'); if (hd && hd.nextSibling) app.insertBefore(c, hd.nextSibling); else add(app, c); }, 0);
      add(app, [
        h('div', { class: 'atc-head' },
          h('div', null, h('h1', { text: 'Dashboard' }), h('p', { class: 'atc-muted', text: 'Every site, every airport. ' + (d.legacy ? d.legacy + ' bookings came over from the old site (no traveler names or contacts; those stay there).' : '') })),
          h('div', { class: 'atc-actions' }, h('button', { class: 'btn', type: 'button', text: 'Blog images to replace (Excel)', onclick: function (e) {
            var b = e.target; b.disabled = true; b.textContent = 'Preparing…';
            api('GET', '/media/blog-images').then(function (r) {
              var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\ufeff' + r.csv], { type: 'text/csv' })); a.download = 'blog-images-to-replace-' + new Date().toISOString().slice(0, 10) + '.csv'; document.body.appendChild(a); a.click(); a.remove();
            }).catch(fail).then(function () { b.disabled = false; b.textContent = 'Blog images to replace (Excel)'; });
          } }), h('span', { class: 'small atc-muted', text: 'Updated ' + d.now }))),

        h('section', { class: 'stats' },
          stat('Paid bookings, last 30 days', m.paid, all.paid + ' all time', 'bookings/?status=paid'),
          stat('Sales, last 30 days', cash(m.sales), cash(all.sales) + ' all time'),
          stat('Ours, last 30 days', cash(m.ours), 'Providers get ' + cash(m.providers)),
          stat('Not paid, last 30 days', m.unpaid, 'Started and never paid', 'bookings/?status=unpaid'),
          stat('Cancelled, last 30 days', m.cancelled, all.cancelled + ' all time', 'bookings/?status=cancelled')),

        d.no_provider.length ? h('section', { class: 'card warn' },
          h('div', { class: 'card-head' }, h('h2', { text: 'Paid trips nobody is driving yet' }), h('span', { class: 'chip red', text: String(d.no_provider.length) })),
          tripsTable(d.no_provider, '')) : null,

        h('section', { class: 'card' },
          h('div', { class: 'card-head' }, h('h2', { text: 'Coming up' }), h('span', { class: 'small atc-muted', text: 'Paid trips, next first' })),
          tripsTable(d.upcoming, 'No paid trips coming up.')),

        h('div', { class: 'atc-two' },
          h('section', { class: 'card' },
            h('div', { class: 'card-head' }, h('h2', { text: 'Latest bookings' })),
            h('div', { class: 'scroll' }, h('table', { class: 'narrow' },
              h('thead', null, h('tr', null, ['Booking', 'Airport', 'Total', 'Status'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
              h('tbody', null, d.recent.length ? d.recent.map(function (r) {
                return h('tr', null,
                  h('td', null, bookingLink(r.number), h('div', { class: 'small atc-muted', text: r.booked + (r.legacy ? ' · old site' : '') })),
                  h('td', { text: r.airport || '–' }),
                  h('td', { text: cash(+r.total_cents) + (r.trip_type === 'round_trip' ? ' RT' : '') }),
                  h('td', null, bookingChip(r)));
              }) : h('tr', null, h('td', { colspan: 4, class: 'atc-muted', text: 'No bookings yet.' })))))),
          h('section', { class: 'card' },
            h('div', { class: 'card-head' }, h('h2', { text: 'Top airports' }), h('span', { class: 'small atc-muted', text: 'Paid sales, all time' })),
            h('div', { class: 'scroll' }, h('table', { class: 'narrow' },
              h('thead', null, h('tr', null, ['Airport', 'Bookings', 'Sales'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
              h('tbody', null, d.by_airport.length ? d.by_airport.map(function (r) {
                return h('tr', null, h('td', null, h('div', { class: 'strong', text: r.airport || '–' }), h('div', { class: 'small atc-muted', text: r.name || '' })), h('td', { text: String(r.bookings) }), h('td', { text: cash(r.sales) }));
              }) : h('tr', null, h('td', { colspan: 3, class: 'atc-muted', text: 'No sales yet.' }))))))),

        td.proposed.length ? h('section', { class: 'card warn' },
          h('div', { class: 'card-head' }, h('h2', { text: 'Zones proposed by providers' }), h('span', { class: 'small atc-muted', text: 'From their price lists: places outside our zones. Their prices wait until you approve.' })),
          h('div', { class: 'scroll' }, h('table', { class: 'narrow' },
            h('thead', null, h('tr', null, ['Zone', 'Airport', 'Provider', 'Prices', ''].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
            h('tbody', null, td.proposed.map(function (z) {
              var ok = h('button', { class: 'btn dark', type: 'button', text: 'Approve' });
              var no = h('button', { class: 'link danger', type: 'button', text: 'Reject' });
              function decide(approve) {
                if (!approve && !confirm('Reject "' + z.name + '"? Its ' + z.prices + ' prices are deleted.')) return;
                ok.disabled = no.disabled = true;
                api('POST', '/zones/' + z.id + '/decide', { approve: approve }).then(function () {
                  toast(approve ? z.name + ' approved. Give it a shape in Zones and hotels.' : z.name + ' rejected.');
                  viewDashboard();
                }).catch(fail);
              }
              ok.addEventListener('click', function () { decide(true); });
              no.addEventListener('click', function () { decide(false); });
              return h('tr', null,
                h('td', null, h('div', { class: 'strong', text: z.name }), z.at ? h('a', { class: 'small', href: 'https://www.google.com/maps?q=' + encodeURIComponent(z.at), target: '_blank', rel: 'noopener', text: 'See on the map ↗' }) : null),
                h('td', { text: z.iata || z.airport }),
                h('td', null, z.party_id ? h('a', { href: C.base + 'providers/' + z.party_id + '/', 'data-go': 'providers/' + z.party_id, text: z.provider }) : '–'),
                h('td', { text: String(z.prices) }),
                h('td', null, h('div', { class: 'atc-actions' }, ok, no)));
            }))))) : null,

        h('section', { class: 'stats' },
          stat('Providers live', pr.live, pr.pending + ' pending · ' + pr.suspended + ' suspended'),
          stat('Using the portal', pr.portal.active, pr.portal.invited + ' invited, no password yet'),
          stat('Not invited yet', pr.portal.not_invited, 'Send from the Providers list'),
          stat('Documents to review', td.documents, '')),

        h('div', { class: 'atc-two' },
          h('section', { class: 'card pad' },
            h('h2', { text: 'To do' }),
            h('div', { class: 'list' },
              td.new_signups.length ? td.new_signups.map(function (p) {
                return h('a', { class: 'row', href: C.base + 'providers/' + p.id + '/', 'data-go': 'providers/' + p.id }, h('span', null, h('strong', { text: p.name }), h('span', { class: 'small atc-muted', text: ' · new sign-up, ' + String(p.created_at).slice(0, 10) })), h('span', { class: 'chip orange', text: 'Review' }));
              }) : h('p', { class: 'atc-muted', text: 'No new provider sign-ups waiting.' }),
              pr.portal.not_invited ? h('a', { class: 'row', href: C.base + 'providers/', 'data-go': 'providers' }, h('span', { text: pr.portal.not_invited + ' providers from the old site have not been invited to the new portal' }), h('span', { class: 'chip orange', text: 'Invite' })) : null)),
          h('section', { class: 'card pad' },
            h('h2', { text: 'Zones without a shape' }),
            h('p', { class: 'small atc-muted', text: 'Travelers can only book addresses inside a zone shape. Draw or suggest a shape for these.' }),
            td.no_shape.length ? h('div', { class: 'ticks' }, td.no_shape.map(function (r) {
              return h('a', { class: 'chip grey', href: C.base + 'zones/', 'data-go': 'zones', text: r.airport + ': ' + r.n });
            })) : h('p', { class: 'atc-muted', text: 'Every zone has a shape.' }))),

        demandCard(td.demand),

        td.held_prices.length ? h('section', { class: 'card pad' },
          h('details', null,
            h('summary', { class: 'strong', text: td.held_prices.length + ' prices left out of the import (another currency or a typo): the provider re-enters them' }),
            h('ul', null, td.held_prices.map(function (t) { return h('li', { class: 'small', text: t }); })))) : null,

        h('p', { class: 'small atc-muted', text: 'Coming with checkout: payouts owed, refunds and disputes, affiliate sales.' })
      ]);
    }).catch(fail);
  }

  /* ---------- Google Maps ---------- */

  function loadMaps() {
    if (state.mapReady) return state.mapReady;
    state.mapReady = new Promise(function (resolve, reject) {
      if (!C.mapsKey) { reject(new Error('nokey')); return; }
      window.atcMapsReady = function () { resolve(); };
      var s = document.createElement('script');
      s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(C.mapsKey) + '&v=weekly&libraries=places&loading=async&callback=atcMapsReady';
      s.async = true;
      s.onerror = function () { reject(new Error('Google Maps did not load.')); };
      document.head.appendChild(s);
    });
    return state.mapReady;
  }

  /* ---------- Payouts ---------- */

  var payoutPeriod = '';
  function viewPayouts() {
    clear(app);
    add(app, h('p', { class: 'atc-muted', text: 'Loading…' }));
    api('GET', '/payouts' + (payoutPeriod ? '?period=' + payoutPeriod : '')).then(function draw(d) {
      clear(app);
      payoutPeriod = d.period;
      var sel = h('select', { 'aria-label': 'Month', onchange: function () { payoutPeriod = this.value; viewPayouts(); } }, d.periods.map(function (p) { return h('option', { value: p.value, selected: p.value === d.period, text: p.label }); }));
      var approve = h('button', { type: 'button', class: 'btn dark', text: 'Approve run', disabled: !d.can_approve, onclick: function () {
        approve.disabled = true;
        api('POST', '/payouts', { period: d.period }).then(function (nd) { toast('Approved. Download the payment list and pay.'); draw(nd); }).catch(function (e) { approve.disabled = false; fail(e); });
      } });
      function downloadList(method) {
        api('GET', '/payouts/list?period=' + d.period + (method ? '&method=' + method : '')).then(function (rows) {
          if (!rows.length) { toast('Nothing approved and unpaid for this month.', true); return; }
          var cols = ['payout', 'provider', 'method', 'holder', 'bank', 'account', 'swift', 'routing', 'country', 'email', 'amount', 'currency', 'pay_in', 'concept'];
          var q = function (v) { v = String(v === null || v === undefined ? '' : v); return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
          var text = [cols.join(',')].concat(rows.map(function (r) { return cols.map(function (c) { return q(r[c]); }).join(','); })).join('\n');
          var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + text], { type: 'text/csv' })); a.download = 'payouts-' + d.period + (method ? '-' + method : '') + '.csv'; document.body.appendChild(a); a.click(); a.remove();
        }).catch(fail);
      }
      var csv = h('button', { type: 'button', class: 'btn', text: 'Download payment list (CSV)', onclick: function () { downloadList(''); } });
      var t = d.totals;
      add(app, [
        h('div', { class: 'atc-head' },
          h('div', null, h('h1', { text: 'Payout run · ' + d.pay_date }), h('p', { class: 'atc-muted', text: 'Rides completed up to ' + d.label + '. Balances under ' + cash(d.minimum) + ' roll over to the next month.' })),
          h('div', { class: 'atc-actions' }, h('label', { class: 'atc-inline' }, 'Month', sel), csv, approve)),
        h('ol', { class: 'steps-mini' }, h('li', null, h('strong', { text: '1 · Review and approve' })), h('li', null, h('strong', { text: '2 · Pay each group: PayPal and Wise as one batch, banks one by one' })), h('li', null, h('strong', { text: '3 · Mark paid: the provider gets a statement' }))),
        h('div', { class: 'stats' },
          h('div', { class: 'stat' }, h('span', { text: 'To pay' }), h('strong', { text: cash(t.pay) })),
          h('div', { class: 'stat' }, h('span', { text: 'Paid' }), h('strong', { text: cash(t.paid) })),
          h('div', { class: 'stat' }, h('span', { text: 'Held (no-shows to decide)' }), h('strong', { text: cash(t.held) })),
          h('div', { class: 'stat' }, h('span', { text: 'Rolled over' }), h('strong', { text: cash(t.rolled) }))),
        d.rows.length ? (d.groups || [{ key: 'all', label: 'All', count: d.rows.length }]).map(function (g) {
          var rows = d.rows.filter(function (r) { return g.key === 'all' || r.method_key === g.key; });
          var bref = h('input', { type: 'text', placeholder: g.key === 'paypal' ? 'PayPal batch ID' : (g.key === 'wise' ? 'Wise batch reference' : 'Reference'), style: 'max-width:180px' });
          var batch = g.unpaid > 1 && g.key !== 'none' && g.key !== 'stripe' ? h('div', { class: 'atc-actions', style: 'flex-wrap:nowrap' }, bref, h('button', { type: 'button', class: 'btn', text: 'Mark all ' + g.unpaid + ' paid', onclick: function (e) {
            if (!bref.value.trim()) { toast('Type the reference of the batch first.', true); return; }
            if (!window.confirm('Mark the ' + g.unpaid + ' approved ' + g.label + ' payouts of this month as paid with reference ' + bref.value.trim() + '? Each provider gets its statement by email.')) return;
            e.target.disabled = true;
            api('POST', '/payouts/paid-batch', { period: d.period, method: g.key, reference: bref.value.trim() }).then(function (nd) { toast(nd.marked + ' marked paid. Statements emailed.'); draw(nd); }).catch(function (x) { e.target.disabled = false; fail(x); });
          } })) : null;
          var gcsv = g.unpaid && g.key !== 'none' ? h('button', { type: 'button', class: 'link', text: 'Payment list (CSV)', onclick: function () { downloadList(g.key); } }) : null;
          return h('section', { class: 'card' },
            h('div', { class: 'row-flat pad' }, h('h2', { text: g.label + ' · ' + g.count }), h('span', { class: 'strong', text: g.to_pay ? 'To pay ' + cash(g.to_pay) : '' }), gcsv, batch),
            h('div', { class: 'scroll' }, h('table', null,
              h('thead', null, h('tr', null, ['Provider', 'Country', 'Method', 'Rides', 'Held', 'To pay', 'Status', ''].map(function (x) { return h('th', { scope: 'col', text: x }); }))),
              h('tbody', null, rows.map(function (r) {
            var ref = h('input', { type: 'text', placeholder: 'Bank reference', style: 'max-width:150px' });
            var viaStripe = r.payout_id && r.status !== 'Paid' && r.stripe === 'ready' ? h('button', { type: 'button', class: 'btn dark', text: 'Send with Stripe', onclick: function (e) {
              if (!window.confirm('Send ' + cash(r.to_pay) + ' to ' + r.name + ' with Stripe now? It leaves our Stripe balance at once.')) return;
              e.target.disabled = true;
              api('POST', '/payouts/' + r.payout_id + '/stripe').then(function (nd) { toast('Sent with Stripe and marked paid. Statement emailed.'); draw(nd); }).catch(function (x) { e.target.disabled = false; fail(x); });
            } }) : null;
            var paid = r.payout_id && r.status !== 'Paid' ? h('div', { class: 'atc-actions', style: 'flex-wrap:nowrap' }, viaStripe, ref, h('button', { type: 'button', class: 'btn', text: 'Mark paid', onclick: function (e) {
              e.target.disabled = true;
              api('POST', '/payouts/' + r.payout_id + '/paid', { reference: ref.value }).then(function (nd) { toast('Marked paid. Statement emailed.'); draw(nd); }).catch(function (x) { e.target.disabled = false; fail(x); });
            } })) : (r.reference ? h('span', { class: 'small atc-muted', text: r.paid_at + ' · ' + r.reference }) : null);
            var lines = r.payout_id ? h('button', { type: 'button', class: 'link', text: 'Rides', onclick: function () {
              api('GET', '/payouts/' + r.payout_id + '/lines').then(function (ls) {
                var tr = h('tr', null, h('td', { colspan: 8 }, h('table', { class: 'bare' }, h('tbody', null, ls.map(function (x) { return h('tr', null, h('th', { scope: 'row', text: x.date + ' · ' + x.number + ' · ' + x.direction + (x.how ? ' · ' + x.how : '') }), h('td', { text: cash(x.amount) })); })))));
                row.parentNode.insertBefore(tr, row.nextSibling); lines.remove();
              }).catch(fail);
            } }) : null;
            var row = h('tr', null,
              h('td', null, h('a', { class: 'strong', href: C.base + (r.type === 'affiliate' ? 'affiliates/' : 'providers/') + r.party_id + '/', 'data-go': (r.type === 'affiliate' ? 'affiliates/' : 'providers/') + r.party_id, text: r.name }), r.type === 'affiliate' ? h('span', { class: 'chip grey', text: 'Affiliate' }) : null, lines ? h('div', null, lines) : null),
              h('td', { text: r.country || '–' }), h('td', { text: r.method || '–' }), h('td', { text: String(r.trips) }),
              h('td', { text: r.held ? cash(r.held) : '–' }), h('td', { class: 'strong', text: cash(r.to_pay) }),
              h('td', null, h('span', { class: 'chip ' + r.tone, text: r.status })), h('td', null, paid));
            return row;
              })))));
        }) : h('section', { class: 'card' }, h('p', { class: 'atc-muted', style: 'padding:18px', text: 'No completed rides to pay for this month yet.' })),
        h('p', { class: 'small atc-muted', text: 'Stripe Connect can only pay accounts in the US, UK, EEA, Canada and Switzerland, so Mexican providers are paid from the payment list. Only admins can download it: it has full account numbers.' })
      ]);
    }).catch(fail);
  }

  /* ---------- Airports ---------- */

  function viewAirports() {
    clear(app);
    var search = h('input', { type: 'search', placeholder: 'Find by code, name, city or country', 'aria-label': 'Find an airport', style: 'max-width:320px' });
    var body = h('section', { class: 'card' }, h('p', { class: 'atc-muted', style: 'padding:18px', text: 'Loading…' }));
    add(app, [h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Airports' }), h('p', { class: 'atc-muted', text: 'Airports added from Google come without a code. Fix the code, city or time zone here: pickup times and emails use the time zone.' })), search), body]);
    var tzs = [], timer;
    function load() {
      api('GET', '/airports?q=' + encodeURIComponent(search.value.trim())).then(function (d) {
        tzs = d.timezones; clear(body);
        if (!d.airports.length) { add(body, h('p', { class: 'atc-muted', style: 'padding:18px', text: 'No airport matches.' })); return; }
        var open = d.airports.filter(function (a) { return a.status !== 'closed'; });
        var closed = d.airports.filter(function (a) { return a.status === 'closed'; });
        var head = function () { return h('thead', null, h('tr', null, ['Code', 'Airport', 'City', 'Country', 'Time zone', 'Zones', 'Providers', ''].map(function (x) { return h('th', { scope: 'col', text: x }); }))); };
        add(body, open.length ? h('div', { class: 'scroll' }, h('table', null, head(), h('tbody', null, open.map(row)))) : h('p', { class: 'atc-muted', style: 'padding:18px', text: 'No open airport matches.' }));
        if (closed.length) add(body, [
          h('div', { style: 'padding:18px 18px 0' }, h('h2', { text: 'No longer used (' + closed.length + ')' }),
            h('p', { class: 'small atc-muted', text: 'Closed to passenger flights or replaced by another airport. They stay out of Content, Coverage, the airport search and sign-up. Edit one to reopen it.' })),
          h('div', { class: 'scroll' }, h('table', null, head(), h('tbody', null, closed.map(row))))]);
      }).catch(fail);
    }
    function row(a) {
      var tr = h('tr', null,
        h('td', null, a.iata ? h('strong', { text: a.iata }) : (a.status === 'closed' ? h('span', { class: 'chip', text: '–' }) : h('span', { class: 'chip red', text: 'No code' }))),
        h('td', { text: a.name }), h('td', { text: a.city }), h('td', { text: a.country }), h('td', { text: a.timezone }),
        h('td', { text: String(a.zones) }), h('td', { text: String(a.providers) }),
        h('td', null, h('button', { type: 'button', class: 'btn', text: 'Edit', onclick: function () { tr.replaceWith(editor(a, tr)); } })));
      return tr;
    }
    function editor(a, old) {
      var f = {
        iata: h('input', { type: 'text', value: a.iata || '', maxlength: 3, style: 'max-width:80px;text-transform:uppercase' }),
        name: h('input', { type: 'text', value: a.name }), city: h('input', { type: 'text', value: a.city }),
        country: h('input', { type: 'text', value: a.country, maxlength: 2, style: 'max-width:60px;text-transform:uppercase' }),
        timezone: h('select', null, tzs.map(function (z) { return h('option', { value: z, selected: z === a.timezone, text: z }); })),
        lat: h('input', { type: 'number', step: 'any', value: a.lat === null ? '' : a.lat }), lng: h('input', { type: 'number', step: 'any', value: a.lng === null ? '' : a.lng }),
        status: h('select', null, h('option', { value: 'active', selected: a.status !== 'hidden' && a.status !== 'closed', text: 'Active' }), h('option', { value: 'hidden', selected: a.status === 'hidden', text: 'Hidden from travelers' }), h('option', { value: 'closed', selected: a.status === 'closed', text: 'No longer used (closed)' }))
      };
      var tr = h('tr', null, h('td', { colspan: 8 }, h('div', { class: 'card pad', style: 'gap:10px' },
        h('div', { class: 'grid3' }, field('IATA code', f.iata), field('Name', f.name), field('City', f.city), field('Country (2 letters)', f.country), field('Time zone', f.timezone), field('Shown to travelers', f.status), field('Latitude', f.lat), field('Longitude', f.lng)),
        h('div', { class: 'atc-actions' },
          h('button', { type: 'button', class: 'btn dark', text: 'Save', onclick: function (e) {
            e.target.disabled = true;
            var body = {}; Object.keys(f).forEach(function (k) { body[k] = f[k].value; });
            api('POST', '/airports/' + a.id, body).then(function (na) { toast('Airport saved.'); if ((na.status || a.status) !== a.status || body.status !== a.status) load(); else tr.replaceWith(row(na.id ? na : a)); }).catch(function (x) { e.target.disabled = false; fail(x); });
          } }),
          h('button', { type: 'button', class: 'btn', text: 'Cancel', onclick: function () { tr.replaceWith(old); } })))));
      return tr;
    }
    search.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 250); });
    load();
  }

  /* ---------- Meeting your driver ---------- */

  function viewMeeting() {
    clear(app);
    var boot = state.boot;
    if (!boot) { add(app, h('p', { class: 'atc-muted', text: 'Loading…' })); return; }
    if (!state.airportId && boot.airports.length) state.airportId = boot.airports[0].id;
    var sel = h('select', { 'aria-label': 'Airport', onchange: function () { state.airportId = parseInt(this.value, 10); viewMeeting(); } },
      boot.airports.map(function (a) { return h('option', { value: a.id, selected: a.id == state.airportId, text: a.iata ? a.city + ' (' + a.iata + ')' : a.name }); }));
    var body = h('div', { class: 'atc-main', style: 'gap:18px' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    add(app, [
      h('div', { class: 'atc-head' },
        h('div', null, h('h1', { text: 'Meeting your driver' }), h('p', { class: 'atc-muted', text: 'What travelers see on their confirmation: how to find their driver at this airport. A provider can write their own for their bookings; otherwise travelers see ours.' })),
        h('div', { class: 'atc-actions' }, h('label', { class: 'atc-inline' }, 'Airport', sel))),
      body
    ]);
    api('GET', '/meeting?airport_id=' + state.airportId).then(function (d) {
      clear(body);
      add(body, h('section', { class: 'card pad' },
        h('h2', { text: 'Our steps for this airport' }),
        h('p', { class: 'small atc-muted', text: d.ours.length ? 'Shown to every traveler whose provider has not written their own.' : 'Nothing written yet: travelers see the general steps below until you save.' }),
        window.ATCMeeting.editor({
          sets: d.ours, startFrom: d.fallback, saveLabel: 'Save for this airport',
          onSave: function (sets) { return api('POST', '/meeting', { airport_id: state.airportId, sets: sets }).then(function (r) { toast('Saved. Travelers see these steps from now on.'); return r; }).catch(function (e) { fail(e); throw e; }); }
        })));
      // Every live provider here, plus any (paused…) that has its own steps already.
      var aid = state.airportId;
      var list = (d.at_airport || []).map(function (p) { return { party_id: p.party_id, name: p.name, sets: [] }; });
      d.providers.forEach(function (p) {
        var hit = list.filter(function (x) { return x.party_id === p.party_id; })[0];
        if (hit) hit.sets = p.sets; else list.push(p);
      });
      add(body, h('section', { class: 'card pad' },
        h('h2', { text: 'Steps by provider' }),
        h('p', { class: 'small atc-muted', text: 'A provider’s own steps replace ours for its travelers only. The provider sees and can change them in its portal.' }),
        list.length ? list.map(function (p) { return providerSteps(aid, p, d.ours.length ? d.ours : d.fallback); })
          : h('p', { class: 'small atc-muted', text: 'No live providers at this airport.' })));
    }).catch(fail);
  }

  /** One provider's own steps at an airport: what travelers see, Edit, and back to ours. */
  function providerSteps(aid, p, ours) {
    var box = h('div', { style: 'display:flex;flex-direction:column;gap:10px;padding:14px 0;border-top:1px solid #ECE8E1' });
    function send(sets) { return api('POST', '/meeting', { airport_id: aid, party_id: p.party_id, sets: sets }); }
    function show() {
      clear(box);
      add(box, h('div', { style: 'display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between' },
        h('h3', { style: 'margin:0', text: p.name }),
        h('button', { type: 'button', class: 'btn', 'aria-label': (p.sets.length ? 'Edit steps for ' : 'Write steps for ') + p.name, text: p.sets.length ? 'Edit' : 'Write its own steps', onclick: edit })));
      add(box, p.sets.length ? window.ATCMeeting.preview(p.sets) : h('p', { class: 'small atc-muted', style: 'margin:0', text: 'Its travelers see our steps for this airport.' }));
    }
    function edit() {
      clear(box);
      add(box, h('div', { style: 'display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between' },
        h('h3', { style: 'margin:0', text: p.name }), h('button', { type: 'button', class: 'btn', text: 'Cancel', onclick: show })));
      add(box, window.ATCMeeting.editor({
        sets: p.sets, startFrom: ours, saveLabel: 'Save for ' + p.name,
        removeLabel: 'Use our steps',
        onRemove: p.sets.length ? function () { send([]).then(function () { p.sets = []; toast(p.name + ': travelers see our steps again.'); show(); }).catch(fail); } : null,
        onSave: function (sets) { return send(sets).then(function (r) { p.sets = r; toast('Saved for ' + p.name + '.'); show(); }).catch(function (e) { fail(e); throw e; }); }
      }));
    }
    show();
    return box;
  }

  /* ---------- Zones and hotels ---------- */

  var Z = { polys: {}, markers: [], drawing: null, editing: null, suggest: null };

  function viewZones() {
    clear(app);
    var boot = state.boot;
    var airportSel = h('select', { 'aria-label': 'Airport', onchange: function () { state.airportId = parseInt(this.value, 10); state.zoneId = null; Z.fitted = false; viewZones(); } },
      boot.airports.map(function (a) { return h('option', { value: a.id, selected: a.id == state.airportId, text: a.iata ? a.city + ' (' + a.iata + ')' : a.name + ' (no code yet)' }); }));

    var drawBtn = h('button', { class: 'btn', type: 'button', onclick: addZone, text: 'Add a zone' });
    var head = h('div', { class: 'atc-head' },
      h('div', null, h('h1', { text: 'Zones and hotels' }), h('p', { class: 'atc-muted', text: 'Every price is per zone, so every hotel and address must sit in exactly one zone.' })),
      h('div', { class: 'atc-actions' }, h('label', { class: 'atc-inline' }, 'Airport', airportSel), drawBtn));

    var mapBox = h('div', { id: 'atc-map', class: 'atc-map' });
    var mapBar = h('div', { id: 'atc-mapbar', class: 'atc-mapbar' });
    var mapNote = h('p', { class: 'atc-note', text: 'Pick a zone from the list, then draw or adjust its shape. Click a shape to select its zone. Hotels show as dots.' });
    var left = h('section', { class: 'card atc-mapcard', 'aria-label': 'Map' }, mapBar, mapBox, mapNote);

    var pills = h('div', { id: 'atc-pills', class: 'card atc-pills' });
    var zoneCard = h('section', { id: 'atc-zonecard', class: 'card' });
    var addCard = h('section', { id: 'atc-addcard', class: 'card pad' });
    var unmatched = h('section', { id: 'atc-unmatched', class: 'card pad warn' });
    var right = h('div', { class: 'atc-col' }, pills, addCard, zoneCard, unmatched);

    add(app, [head, h('div', { class: 'atc-split' }, left, right)]);

    Z.polys = {}; Z.markers = []; Z.drawing = null; Z.editing = null; Z.suggest = null; state.map = null;

    loadMaps().then(function () {
      state.map = new google.maps.Map(mapBox, {
        center: airportCenter(), zoom: 10, mapTypeControl: false, streetViewControl: false, clickableIcons: false, gestureHandling: 'greedy'
      });
      state.map.addListener('click', onMapClick);
      refreshZones();
    }).catch(function (e) {
      clear(mapBox);
      add(mapBox, h('div', { class: 'atc-nomap' },
        h('strong', { text: e.message === 'nokey' ? 'The map needs the Website key.' : e.message }),
        h('p', { text: e.message === 'nokey' ? 'Add ATC_MAPS_BROWSER_KEY to wp-config.php. Lists below still work.' : 'Check the Website key restrictions in Google Cloud.' })));
      refreshZones();
    });

    renderAddHotel();
  }

  function airportCenter() {
    var a = state.boot.airports.find(function (x) { return x.id == state.airportId; }) || {};
    return { lat: parseFloat(a.lat) || 21.0365, lng: parseFloat(a.lng) || -86.8771 };
  }

  function refreshZones() {
    return api('GET', '/zones?airport_id=' + state.airportId).then(function (zones) {
      state.zones = zones;
      if (state.zoneId && !zones.some(function (z) { return z.id === state.zoneId; })) state.zoneId = null;
      if (!state.zoneId && zones.length) state.zoneId = zones[0].id;
      drawZonesOnMap();
      renderPills();
      renderZoneCard();
      renderUnmatched();
    }).catch(fail);
  }

  function drawZonesOnMap() {
    if (!state.map) return;
    Object.keys(Z.polys).forEach(function (k) { Z.polys[k].setMap(null); });
    Z.polys = {};
    state.zones.forEach(function (z) {
      var on = z.id === state.zoneId;
      var poly = new google.maps.Polygon({
        map: state.map,
        paths: z.polygon.map(function (p) { return { lat: p[0], lng: p[1] }; }),
        strokeColor: '#15171C', strokeWeight: on ? 2.5 : 1.2, strokeOpacity: 0.9,
        fillColor: on ? '#FBA53E' : '#FFFFFF', fillOpacity: on ? 0.45 : 0.25,
        zIndex: on ? 2 : 1
      });
      poly.addListener('click', function (e) {
        if (Z.drawing) { onMapClick(e); return; }
        selectZone(z.id);
      });
      Z.polys[z.id] = poly;
    });
    if (state.zones.length && !Z.fitted) {
      var b = new google.maps.LatLngBounds();
      state.zones.forEach(function (z) { z.polygon.forEach(function (p) { b.extend({ lat: p[0], lng: p[1] }); }); });
      b.extend(airportCenter());
      state.map.fitBounds(b, 30);
      Z.fitted = true;
    }
    renderMapBar();
  }

  function selectZone(id) {
    stopEditing(false);
    cancelDraw();
    cancelSuggest();
    state.zoneId = id;
    drawZonesOnMap();
    renderPills();
    renderZoneCard();
    fitZone(id);
  }

  function zoneById(id) { return state.zones.find(function (x) { return x.id === id; }); }

  function fitZone(id) {
    if (!state.map) return;
    var z = zoneById(id);
    if (z && z.polygon.length) {
      var b = new google.maps.LatLngBounds();
      z.polygon.forEach(function (p) { b.extend({ lat: p[0], lng: p[1] }); });
      state.map.fitBounds(b, 60);
    }
  }

  function addZone() {
    var name = prompt('Name of the new zone, e.g. Isla Blanca');
    if (!name || !name.trim()) return;
    api('POST', '/zones', { airport_id: state.airportId, name: name.trim() }).then(function (r) {
      state.zoneId = r.id;
      return refreshZones();
    }).then(function () { if (state.map) suggestShape(); }).catch(fail);
  }

  /* ready-made shapes: OpenStreetMap boundaries and Google's map box for the zone's name */
  function suggestShape(query) {
    var id = state.zoneId, z = zoneById(id);
    if (!state.map || !z) return;
    stopEditing(false); cancelDraw(); cancelSuggest();
    Z.suggest = { zoneId: id, list: [], idx: 0, poly: null, loading: true, query: query || z.name, errors: [] };
    renderMapBar();
    api('GET', '/zones/' + id + '/suggest' + (query ? '?q=' + encodeURIComponent(query) : '')).then(function (r) {
      if (!Z.suggest || Z.suggest.zoneId !== id) return;
      Z.suggest.loading = false;
      Z.suggest.list = r.candidates || [];
      Z.suggest.errors = r.errors || [];
      if (!Z.suggest.list.length) { renderMapBar(); return; }
      showSuggestion(0);
    }).catch(function (e) { cancelSuggest(); fail(e); });
  }
  function showSuggestion(i) {
    var sg = Z.suggest;
    if (!sg || !sg.list.length) return;
    sg.idx = (i + sg.list.length) % sg.list.length;
    if (sg.poly) sg.poly.setMap(null);
    var c = sg.list[sg.idx];
    var path = c.polygon.map(function (p) { return { lat: p[0], lng: p[1] }; });
    if (Z.polys[sg.zoneId]) Z.polys[sg.zoneId].setOptions({ fillOpacity: 0.08, strokeOpacity: 0.35 });
    sg.poly = new google.maps.Polygon({ map: state.map, paths: path, editable: true, strokeColor: '#E07A1F', strokeWeight: 3, fillColor: '#FBA53E', fillOpacity: 0.35, zIndex: 5 });
    var b = new google.maps.LatLngBounds();
    path.forEach(function (p) { b.extend(p); });
    state.map.fitBounds(b, 60);
    renderMapBar();
  }
  function useSuggestion() {
    var sg = Z.suggest;
    if (!sg || !sg.poly) return;
    var pts = sg.poly.getPath().getArray().map(function (p) { return [p.lat(), p.lng()]; });
    var id = sg.zoneId;
    api('PUT', '/zones/' + id, { polygon: pts }).then(function (r) {
      cancelSuggest();
      state.zoneId = id;
      toast('Shape saved.' + (r.places_moved ? ' ' + r.places_moved + ' hotels matched to zones again.' : ''));
      refreshZones();
    }).catch(fail);
  }
  function cancelSuggest() {
    if (!Z.suggest) return;
    if (Z.suggest.poly) Z.suggest.poly.setMap(null);
    Z.suggest = null;
    drawZonesOnMap();
  }

  function renderPills() {
    var el = document.getElementById('atc-pills');
    if (!el) return;
    clear(el);
    if (!state.zones.length) {
      add(el, h('p', { class: 'atc-muted', text: 'No zones yet. Use “Add a zone”.' }));
      return;
    }
    state.zones.forEach(function (z) {
      var shaped = z.polygon.length > 0;
      add(el, h('button', { type: 'button', class: 'pill' + (z.id === state.zoneId ? ' on' : '') + (shaped ? '' : ' noshape'), 'aria-pressed': z.id === state.zoneId ? 'true' : 'false', title: shaped ? '' : 'No shape yet', onclick: function () { selectZone(z.id); } },
        z.name + ' ', h('small', { text: shaped ? String(z.places) : 'no shape' })));
    });
  }

  /* drawing the selected zone's shape (new or replacing the old one) */
  function startDraw() {
    if (!state.map || !state.zoneId) return;
    stopEditing(false);
    cancelDraw();
    cancelSuggest();
    if (Z.polys[state.zoneId]) Z.polys[state.zoneId].setOptions({ fillOpacity: 0.08, strokeOpacity: 0.35 });
    Z.drawing = { zoneId: state.zoneId, points: [], line: new google.maps.Polyline({ map: state.map, strokeColor: '#E07A1F', strokeWeight: 3 }), dots: [] };
    state.map.setOptions({ draggableCursor: 'crosshair' });
    renderMapBar();
  }
  function onMapClick(e) {
    if (!Z.drawing) return;
    var p = e.latLng;
    Z.drawing.points.push(p);
    Z.drawing.line.setPath(Z.drawing.points.concat(Z.drawing.points.length > 2 ? [Z.drawing.points[0]] : []));
    Z.drawing.dots.push(new google.maps.Marker({ map: state.map, position: p, clickable: false,
      icon: { path: google.maps.SymbolPath.CIRCLE, scale: 4, fillColor: '#E07A1F', fillOpacity: 1, strokeColor: '#FFFFFF', strokeWeight: 1 } }));
    renderMapBar();
  }
  function cancelDraw() {
    if (!Z.drawing) return;
    Z.drawing.line.setMap(null);
    Z.drawing.dots.forEach(function (d) { d.setMap(null); });
    Z.drawing = null;
    state.map.setOptions({ draggableCursor: null });
    drawZonesOnMap();
  }
  function undoPoint() {
    if (!Z.drawing || !Z.drawing.points.length) return;
    Z.drawing.points.pop();
    var d = Z.drawing.dots.pop(); if (d) d.setMap(null);
    Z.drawing.line.setPath(Z.drawing.points.concat(Z.drawing.points.length > 2 ? [Z.drawing.points[0]] : []));
    renderMapBar();
  }
  function saveDraw() {
    var id = Z.drawing.zoneId;
    var pts = Z.drawing.points.map(function (p) { return [p.lat(), p.lng()]; });
    api('PUT', '/zones/' + id, { polygon: pts }).then(function (r) {
      cancelDraw();
      state.zoneId = id;
      toast('Shape saved.' + (r.places_moved ? ' ' + r.places_moved + ' hotels matched to zones again.' : ''));
      refreshZones();
    }).catch(fail);
  }

  /* reshaping the selected zone */
  function startEditing() {
    cancelSuggest();
    var poly = Z.polys[state.zoneId];
    if (!poly) return;
    Z.editing = state.zoneId;
    poly.setEditable(true);
    renderMapBar();
  }
  function stopEditing(save) {
    if (!Z.editing) return;
    var id = Z.editing, poly = Z.polys[id];
    Z.editing = null;
    if (!poly) return;
    poly.setEditable(false);
    if (save) {
      var pts = poly.getPath().getArray().map(function (p) { return [p.lat(), p.lng()]; });
      api('PUT', '/zones/' + id, { polygon: pts }).then(function (r) {
        toast('Shape saved.' + (r.places_moved ? ' ' + r.places_moved + ' hotels changed zone.' : ''));
        refreshZones();
      }).catch(fail);
    } else {
      drawZonesOnMap();
    }
    renderMapBar();
  }

  function renderMapBar() {
    var bar = document.getElementById('atc-mapbar');
    if (!bar) return;
    clear(bar);
    var sel = zoneById(state.zoneId);
    var needsShape = sel && !sel.polygon.length && state.map;
    bar.style.display = (Z.drawing || Z.editing || Z.suggest || needsShape) ? '' : 'none';
    if (Z.suggest) {
      var sg = Z.suggest, sz = zoneById(sg.zoneId);
      var again = h('input', { type: 'text', value: sg.query, 'aria-label': 'Search another name' });
      var retry = h('button', { class: 'btn', type: 'button', onclick: function () { if (again.value.trim()) suggestShape(again.value.trim()); }, text: 'Search' });
      if (sg.loading) { add(bar, h('span', { text: 'Looking for a ready-made shape for “' + sg.query + '”…' })); return; }
      if (!sg.list.length) {
        add(bar, [
          h('span', { text: 'No ready-made shape for “' + sg.query + '”' + (sg.errors.length ? ' (' + sg.errors.join('; ') + ')' : '') + '. Try another name, or draw it.' }),
          again, retry,
          h('button', { class: 'btn dark', type: 'button', onclick: startDraw, text: 'Draw it myself' }),
          h('button', { class: 'btn', type: 'button', onclick: cancelSuggest, text: 'Cancel' })
        ]);
        return;
      }
      var c = sg.list[sg.idx];
      add(bar, [
        h('div', { class: 'sug' },
          h('strong', { text: (sz ? sz.name + ' · ' : '') + 'Option ' + (sg.idx + 1) + ' of ' + sg.list.length + ': ' + c.kind + ', about ' + c.km2 + ' km²' }),
          h('small', { text: c.label + (c.source === 'osm' ? ' · © OpenStreetMap contributors' : ' · Google') }),
          h('small', { text: 'Drag the white points to adjust it before saving.' })),
        h('button', { class: 'btn dark', type: 'button', onclick: useSuggestion, text: 'Use this shape' }),
        sg.list.length > 1 ? h('button', { class: 'btn', type: 'button', onclick: function () { showSuggestion(sg.idx + 1); }, text: 'Next option' }) : null,
        again, retry,
        h('button', { class: 'btn', type: 'button', onclick: startDraw, text: 'Draw it myself' }),
        h('button', { class: 'btn', type: 'button', onclick: cancelSuggest, text: 'Cancel' })
      ]);
      return;
    }
    if (Z.drawing) {
      var n = Z.drawing.points.length;
      var dz = zoneById(Z.drawing.zoneId);
      add(bar, [
        h('span', { text: (dz ? dz.name + ': ' : '') + (n < 3 ? 'click around its edge on the map (' + n + ' points so far, at least 3).' : n + ' points. Keep clicking or save.') }),
        n >= 3 ? h('button', { class: 'btn dark', type: 'button', onclick: saveDraw, text: 'Save shape' }) : null,
        n ? h('button', { class: 'btn', type: 'button', onclick: undoPoint, text: 'Undo point' }) : null,
        h('button', { class: 'btn', type: 'button', onclick: cancelDraw, text: 'Cancel' })
      ]);
      return;
    }
    if (Z.editing) {
      add(bar, [
        h('span', { text: 'Drag the white points to reshape. Drag a midpoint to add a corner.' }),
        h('button', { class: 'btn dark', type: 'button', onclick: function () { stopEditing(true); }, text: 'Save shape' }),
        h('button', { class: 'btn', type: 'button', onclick: function () { stopEditing(false); }, text: 'Cancel' })
      ]);
      return;
    }
    if (needsShape) {
      add(bar, [
        h('span', { text: sel.name + ' has no shape yet.' }),
        h('button', { class: 'btn dark', type: 'button', onclick: function () { suggestShape(); }, text: 'Suggest a shape' }),
        h('button', { class: 'btn', type: 'button', onclick: startDraw, text: 'Draw it myself' })
      ]);
    }
  }

  function renderZoneCard() {
    var card = document.getElementById('atc-zonecard');
    if (!card) return;
    clear(card);
    var z = state.zones.find(function (x) { return x.id === state.zoneId; });
    if (!z) { add(card, h('p', { class: 'pad atc-muted', text: 'Select or draw a zone to see its hotels.' })); return; }

    var search = h('input', { type: 'search', placeholder: 'Find a hotel', 'aria-label': 'Find a hotel' });
    var tbody = h('tbody');
    var head = h('div', { class: 'card-head' },
      h('div', null, h('h2', { text: z.name + ' · ' + z.places + (z.places === 1 ? ' hotel' : ' hotels') }),
        z.provider_name ? h('div', { class: 'small atc-muted', text: 'The provider calls it: ' + z.provider_name + ' (travelers see ' + z.name + ')' }) : null),
      h('div', { class: 'atc-actions' }, search,
        z.polygon.length
          ? h('button', { class: 'btn', type: 'button', disabled: !state.map, onclick: startEditing, text: 'Adjust shape' })
          : h('button', { class: 'btn dark', type: 'button', disabled: !state.map, onclick: function () { suggestShape(); }, text: 'Suggest a shape' }),
        z.polygon.length
          ? h('button', { class: 'btn', type: 'button', disabled: !state.map, onclick: function () { suggestShape(); }, text: 'Suggest a shape' })
          : h('button', { class: 'btn', type: 'button', disabled: !state.map, onclick: startDraw, text: 'Draw it myself' }),
        z.polygon.length ? h('button', { class: 'btn', type: 'button', disabled: !state.map, onclick: function () {
          if (confirm('Draw ' + z.name + ' again from scratch? The current shape stays until you save the new one.')) startDraw();
        }, text: 'Redraw' }) : null,
        z.polygon.length ? h('button', { class: 'btn dark', type: 'button', onclick: function () { findAllHotels(z); }, text: 'Find all hotels inside' }) : null,
        h('button', { class: 'btn', type: 'button', onclick: function () { renameZone(z); }, text: 'Rename' }),
        h('button', { class: 'btn danger', type: 'button', onclick: function () { archiveZone(z); }, text: 'Archive' })));
    add(card, [head, h('p', { id: 'atc-progress', class: 'atc-progress', 'aria-live': 'polite' }), h('div', { class: 'scroll' }, h('table', null,
      h('thead', null, h('tr', null, ['Hotel', 'Address', 'Matched', 'Zone', ''].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
      tbody))]);

    function load() {
      api('GET', '/places?airport_id=' + state.airportId + '&zone_id=' + z.id + (search.value ? '&search=' + encodeURIComponent(search.value) : '')).then(function (rows) {
        clear(tbody);
        if (!rows.length) add(tbody, h('tr', null, h('td', { colspan: 5, class: 'atc-muted', text: search.value ? 'No hotel matches.' : 'No hotels in this zone yet.' })));
        rows.forEach(function (p) { add(tbody, placeRow(p)); });
        showMarkers(rows);
      }).catch(fail);
    }
    var t; search.addEventListener('input', function () { clearTimeout(t); t = setTimeout(load, 300); });
    load();
  }

  function placeRow(p) {
    var sel = h('select', { 'aria-label': 'Zone for ' + p.name, onchange: function () {
      api('PUT', '/places/' + p.id, { zone_id: this.value === 'auto' ? 'auto' : parseInt(this.value, 10) })
        .then(function () { toast('Moved.'); refreshZones(); }).catch(fail);
    } },
      h('option', { value: 'auto', text: 'Automatic (by address)' }),
      state.zones.map(function (z) { return h('option', { value: z.id, selected: p.matched_by === 'manual' && z.id === p.zone_id, text: z.name }); }));
    if (p.matched_by !== 'manual') sel.value = 'auto';
    return h('tr', null,
      h('td', { class: 'strong', text: p.name }),
      h('td', { class: 'atc-muted', text: p.address || '' }),
      h('td', null, h('span', { class: 'chip ' + (p.matched_by === 'manual' ? 'blue' : 'green'), text: p.matched_by === 'manual' ? 'By hand' : 'By address' })),
      h('td', null, sel),
      h('td', null, h('button', { class: 'link danger', type: 'button', onclick: function () {
        if (!confirm('Remove “' + p.name + '” from the list? Bookings already made keep their address.')) return;
        api('DELETE', '/places/' + p.id).then(function () { toast('Removed.'); refreshZones(); }).catch(fail);
      }, text: 'Remove' })));
  }

  function showMarkers(rows) {
    if (!state.map) return;
    Z.markers.forEach(function (m) { m.setMap(null); });
    Z.markers = rows.filter(function (p) { return p.lat !== null; }).map(function (p) {
      return new google.maps.Marker({ map: state.map, position: { lat: p.lat, lng: p.lng }, title: p.name,
        icon: { path: google.maps.SymbolPath.CIRCLE, scale: 5, fillColor: '#15171C', fillOpacity: 1, strokeColor: '#FFFFFF', strokeWeight: 1.5 } });
    });
  }

  function findAllHotels(z) {
    if (Z.finding) { toast('Already searching. Wait for it to finish.', true); return; }
    api('GET', '/zones/' + z.id + '/tiles').then(function (r) {
      var n = r.count;
      if (!n) { toast('Nothing to search in this shape.', true); return; }
      if (!confirm('Search Google for every hotel inside ' + z.name + '? It checks ' + n + (n === 1 ? ' part' : ' parts') + ' of the zone, one after another (about ' + Math.max(1, Math.round(n * 3 / 60)) + ' min). Hotels already listed are skipped.')) return;
      Z.finding = true;
      var total = { added: 0, existing: 0, other_zone: 0 }, errors = 0, i = 0;
      function bar() { return document.getElementById('atc-progress') || {}; }
      function step() {
        bar().textContent = 'Searching ' + z.name + ': part ' + (i + 1) + ' of ' + n + ' · ' + total.added + ' new hotels so far';
        api('POST', '/zones/' + z.id + '/import-tile', { index: i }).then(function (res) {
          total.added += res.added; total.existing += res.existing; total.other_zone += res.other_zone;
        }).catch(function (e) {
          errors++;
          if (errors >= 3) throw e;
        }).then(function () {
          i++;
          if (i < n) return step();
          finish();
        }).catch(function (e) { Z.finding = false; bar().textContent = ''; fail(e); refreshZones(); });
      }
      function finish() {
        Z.finding = false;
        bar().textContent = '';
        toast(total.added + ' hotels added to ' + z.name + ', ' + total.existing + ' were already listed' + (total.other_zone ? ', ' + total.other_zone + ' belong to an overlapping zone' : '') + (errors ? ' (' + errors + ' parts failed)' : '') + '.');
        refreshZones();
      }
      step();
    }).catch(fail);
  }

  function renameZone(z) {
    var name = prompt('New name for “' + z.name + '”', z.name);
    if (!name || name.trim() === z.name) return;
    api('PUT', '/zones/' + z.id, { name: name.trim() }).then(function () { toast('Renamed.'); refreshZones(); }).catch(fail);
  }
  function archiveZone(z) {
    if (!confirm('Archive “' + z.name + '”? Its hotels will be matched to other zones or listed as needing a zone. Providers stop serving it.')) return;
    api('DELETE', '/zones/' + z.id).then(function () { toast('Zone archived.'); state.zoneId = null; Z.fitted = false; refreshZones(); }).catch(fail);
  }

  function renderUnmatched() {
    var el = document.getElementById('atc-unmatched');
    if (!el) return;
    api('GET', '/places?unmatched=1&airport_id=' + state.airportId).then(function (rows) {
      clear(el);
      if (!rows.length) { el.className = 'card pad ok'; add(el, h('p', { class: 'strong', text: 'All hotels are in a zone.' })); return; }
      el.className = 'card pad warn';
      add(el, h('h2', { text: rows.length + (rows.length === 1 ? ' hotel needs a zone' : ' hotels need a zone') }));
      add(el, h('p', { class: 'atc-muted', text: 'They sit outside every zone. Reshape a zone to cover them, or pick one by hand.' }));
      var list = h('div', { class: 'list' });
      rows.forEach(function (p) {
        var sel = h('select', { 'aria-label': 'Zone for ' + p.name },
          h('option', { value: '', text: 'Pick a zone…' }),
          state.zones.map(function (z) { return h('option', { value: z.id, text: z.name }); }));
        add(list, h('div', { class: 'row' },
          h('div', null, h('div', { class: 'strong', text: p.name }), h('div', { class: 'atc-muted', text: p.address || '' })),
          h('div', { class: 'atc-actions' }, sel, h('button', { class: 'btn dark', type: 'button', onclick: function () {
            if (!sel.value) { sel.focus(); return; }
            api('PUT', '/places/' + p.id, { zone_id: parseInt(sel.value, 10) }).then(function () { toast('Placed.'); refreshZones(); }).catch(fail);
          }, text: 'Save' }))));
      });
      add(el, list);
    }).catch(fail);
  }

  function renderAddHotel() {
    var el = document.getElementById('atc-addcard');
    clear(el);
    var slot = h('div', { class: 'atc-ac' });
    var lines = h('textarea', { rows: 4, placeholder: 'One hotel per line, e.g.\nHotel Riu Cancun\nHyatt Ziva Cancun', 'aria-label': 'Hotel names' });
    var results = h('div', { class: 'list' });
    var importBtn = h('button', { class: 'btn dark', type: 'button', text: 'Find and add' });
    importBtn.addEventListener('click', function () {
      var names = lines.value.split('\n').map(function (s) { return s.trim(); }).filter(Boolean);
      if (!names.length) { lines.focus(); return; }
      if (names.length > 25) { toast('Up to 25 at a time.', true); return; }
      importBtn.disabled = true; importBtn.textContent = 'Searching ' + names.length + '…';
      api('POST', '/places/import', { airport_id: state.airportId, lines: names }).then(function (rows) {
        clear(results);
        var ok = 0;
        rows.forEach(function (r) {
          if (r.ok) ok++;
          add(results, h('div', { class: 'row' + (r.ok ? '' : ' bad') },
            h('div', null, h('div', { class: 'strong', text: r.ok ? r.name : r.query }), h('div', { class: 'atc-muted', text: r.ok ? r.address : ('Not added: ' + r.error) })),
            r.ok ? h('span', { class: 'chip ' + (r.zone_id ? 'green' : 'orange'), text: r.existing ? 'Already listed' : (r.zone_id ? zoneName(r.zone_id) : 'Needs a zone') }) : null));
        });
        toast(ok + ' of ' + rows.length + ' found.');
        lines.value = '';
        refreshZones();
      }).catch(fail).then(function () { importBtn.disabled = false; importBtn.textContent = 'Find and add'; });
    });

    var checkOut = h('div', { class: 'list' });
    add(el, [
      h('h2', { text: 'Hotels and addresses' }),
      h('p', { class: 'atc-muted', text: 'Travelers can book any hotel or address inside a zone: they pick it live from Google and get that zone’s price. This list is optional. It pins hotels near a border to the right zone (by hand) and fills the suggestions travelers see first. Use “Find all hotels inside” on a zone to fill it in one go.' }),
      h('div', { class: 'atc-two' },
        h('div', null, h('p', { class: 'label', text: 'Check any hotel or address' }), slot,
          h('p', { class: 'atc-muted small', text: 'Shows the zone and price area a traveler would get. Nothing is saved unless you add it.' }), checkOut),
        h('div', null, h('p', { class: 'label', text: 'Or add a list of hotels by name (up to 25)' }), lines, importBtn)),
      results
    ]);

    loadMaps().then(function () {
      return google.maps.importLibrary('places');
    }).then(function (lib) {
      var c = airportCenter();
      var ac = new lib.PlaceAutocompleteElement({
        locationBias: { radius: 50000, center: c },
        includedRegionCodes: ['mx']
      });
      ac.setAttribute('placeholder', 'Type a hotel or address');
      slot.appendChild(ac);
      var handler = function (ev) {
        var pred = ev.placePrediction;
        var placePromise = Promise.resolve(pred ? pred.toPlace() : ev.place);
        placePromise.then(function (place) {
          return place.fetchFields({ fields: ['id', 'displayName', 'formattedAddress', 'location'] }).then(function () { return place; });
        }).then(function (place) {
          var pl = { airport_id: state.airportId, name: place.displayName, address: place.formattedAddress,
            lat: place.location.lat(), lng: place.location.lng(), google_place_id: place.id };
          return api('GET', '/zone-at?airport_id=' + state.airportId + '&lat=' + pl.lat + '&lng=' + pl.lng + '&place_id=' + encodeURIComponent(pl.google_place_id))
            .then(function (r) { showCheck(pl, r); });
        }).catch(fail);
      };
      function showCheck(pl, r) {
        clear(checkOut);
        if (state.map) {
          if (Z.check) Z.check.setMap(null);
          Z.check = new google.maps.Marker({ map: state.map, position: { lat: pl.lat, lng: pl.lng }, title: pl.name });
          state.map.panTo({ lat: pl.lat, lng: pl.lng });
        }
        var addBtn = r.listed ? h('span', { class: 'chip grey', text: 'Already in the list' }) : h('button', { class: 'btn', type: 'button', onclick: function () {
          api('POST', '/places', pl).then(function (x) {
            toast(x.zone_id ? 'Added to ' + zoneName(x.zone_id) + '.' : 'Added. It sits outside every zone.');
            if (x.zone_id) state.zoneId = x.zone_id;
            clear(checkOut);
            refreshZones();
          }).catch(fail);
        }, text: 'Add to the list' });
        add(checkOut, h('div', { class: 'row' + (r.zone_id ? '' : ' bad') },
          h('div', null, h('div', { class: 'strong', text: pl.name }), h('div', { class: 'atc-muted', text: pl.address || '' }),
            h('div', { class: 'small', text: r.zone_id ? 'Bookable at ' + r.zone + ' prices (' + r.how + ').' : 'Outside every zone: travelers would get a quote request, not a price.' })),
          h('div', { class: 'atc-actions' }, h('span', { class: 'chip ' + (r.zone_id ? 'green' : 'orange'), text: r.zone_id ? r.zone : 'No zone' }), addBtn)));
      }
      ac.addEventListener('gmp-select', handler);
      ac.addEventListener('gmp-placeselect', handler);
    }).catch(function () {
      add(slot, h('p', { class: 'atc-muted', text: 'Google search needs the Website key. The list import below uses the Server key.' }));
    });
  }

  /* ---------- Providers ---------- */

  function portalCell(p, onDone) {
    var st = p.portal || { state: 'not_invited' };
    var label = { active: 'Active' + (st.active_since ? ' since ' + st.active_since : ''), invited: 'Invited ' + (st.invited_at || '').slice(0, 10) + (st.invite_count > 1 ? ' (×' + st.invite_count + ')' : ''), not_invited: 'Not invited' }[st.state];
    var chip = h('span', { class: 'chip ' + ({ active: 'green', invited: 'orange', not_invited: 'grey' }[st.state]), text: label });
    if (st.state === 'active') return h('div', { class: 'atc-actions' }, chip);
    var btn = h('button', { class: 'link', type: 'button', text: st.state === 'invited' ? 'Resend invitation' : 'Send sign-up invitation' });
    btn.addEventListener('click', function () {
      if (!p.email) { toast('Add an email for ' + p.name + ' first.', true); return; }
      btn.disabled = true;
      api('POST', '/providers/' + p.id + '/invite').then(function (r) {
        toast(r.test ? 'Test mode: invitation sent to ' + r.sent_to + ' (would go to ' + p.email + ').' : 'Invitation sent to ' + r.sent_to + '.');
        onDone();
      }).catch(fail).then(function () { btn.disabled = false; });
    });
    return h('div', { class: 'atc-actions' }, chip, btn);
  }

  // Does the provider's website link back to us (checked daily by the directory)?
  function linkChip(p) {
    var m = { found: ['green', 'Links to us'], missing: ['grey', 'No link yet'], error: ['orange', "Site didn't answer"], unchecked: ['grey', 'Not checked yet'], no_site: ['grey', 'No website'], none: ['grey', 'No profile'] }[p.link] || ['grey', p.link];
    var chip = h('span', { class: 'chip ' + m[0], text: m[1] });
    return p.link === 'found' && p.link_page ? h('a', { href: p.link_page, target: '_blank', rel: 'noopener', title: 'Where we found the link' }, chip) : chip;
  }

  // Content: every airport page seen from what we can sell there.
  var CT_STATES = { sellable: ['Bookable', 'green'], not_sellable: ['Providers, not bookable', 'orange'], no_provider: ['No provider', 'grey'], no_page: ['Providers, no page', 'red'] };
  function wpEdit(id) { return C.base.replace(/control\/?$/, '') + 'wp-admin/post.php?post=' + id + '&action=edit'; }
  function viewContent() {
    clear(app);
    add(app, h('p', { class: 'atc-muted', text: 'Loading…' }));
    api('GET', '/content').then(function (rows) {
      clear(app);
      var params = new URLSearchParams(location.search);
      var search = h('input', { type: 'search', placeholder: 'Find an airport, city or country', 'aria-label': 'Find an airport', value: params.get('q') || '' });
      var filter = h('select', { 'aria-label': 'Show' }, [['all', 'All airports'], ['sellable', 'Bookable'], ['not_sellable', 'Providers, not bookable'], ['no_provider', 'No provider'], ['no_page', 'Providers, no page'], ['no_routes', 'Bookable, no destination pages'], ['no_hotels', 'Bookable, no hotels'], ['no_zones', 'No destinations yet'], ['estimated', 'Estimated prices only'], ['no_estimate', 'Destinations, nothing priced']].map(function (o) { return h('option', { value: o[0], text: o[1] }); }));
      filter.value = params.get('f') || 'all';
      var countries = rows.map(function (r) { return r.country; }).filter(function (c, i, a) { return c && a.indexOf(c) === i; }).sort();
      var ctry = h('select', { 'aria-label': 'Country' }, [h('option', { value: '', text: 'Every country' })].concat(countries.map(function (c) { return h('option', { value: c, text: c }); })));
      var count = h('span', { class: 'atc-muted' });
      var tbody = h('tbody');
      var n = function (k) { return rows.filter(function (r) { return r.state === k; }).length; };
      var sum = function (k) { return rows.reduce(function (t, r) { return t + (k === 'routes' ? (r.page ? r.page.routes : 0) : r[k]); }, 0); };
      function tileLink(label, value, sub, f) {
        return h('a', { class: 'stat link', href: '#', onclick: function (e) { e.preventDefault(); filter.value = f; render(); } }, h('span', { class: 'small atc-muted strong', text: label }), h('strong', { class: 'big', text: String(value) }), h('span', { class: 'small atc-muted', text: sub }));
      }
      add(app, [
        h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Content' }), h('p', { class: 'atc-muted', text: 'Every airport page, next to what we can sell there: providers, destinations with live prices, destination pages and hotels. Open an airport to go destination by destination.' }))),
        h('div', { class: 'stats' },
          tileLink('Bookable airports', n('sellable'), 'a live provider with prices', 'sellable'),
          tileLink('Providers, not bookable', n('not_sellable'), 'providers still setting up', 'not_sellable'),
          tileLink('Pages with no provider', n('no_provider'), 'nothing to sell yet', 'no_provider'),
          tileLink('Providers, no page', n('no_page'), 'we sell there, no airport page', 'no_page'),
          tileLink('Destination pages', sum('routes'), sum('priced') + ' destinations have live prices', 'no_routes'),
          tileLink('No destinations yet', rows.filter(function (r) { return r.page && !r.zones; }).length, 'airport pages with no zones drawn', 'no_zones'),
          tileLink('Estimated prices only', rows.filter(function (r) { return r.estimated && !r.sellable; }).length, 'market + 50%, no provider yet', 'estimated')),
        h('div', { class: 'atc-actions' }, search, filter, ctry, count),
        h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
          h('thead', null, h('tr', null, ['Airport page', 'Country', 'Status', 'Providers', 'Destinations priced', 'Price table on the page', 'Destination pages', 'Hotels'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
          tbody)))
      ]);
      function render() {
        clear(tbody);
        var q = search.value.trim().toLowerCase(), f = filter.value, c = ctry.value;
        var list = rows.filter(function (r) {
          if (c && r.country !== c) return false;
          if (q && [r.iata, r.airport, r.city, r.country, r.page ? r.page.title : ''].join(' ').toLowerCase().indexOf(q) === -1) return false;
          if (f === 'no_routes') return r.state === 'sellable' && (!r.page || !r.page.routes);
          if (f === 'no_hotels') return r.state === 'sellable' && !r.hotels;
          if (f === 'no_zones') return r.page && !r.zones;
          if (f === 'estimated') return r.estimated && !r.sellable;
          if (f === 'no_estimate') return r.zones && !r.priced && !r.estimated;
          return f === 'all' || r.state === f;
        });
        var order = { sellable: 0, not_sellable: 1, no_page: 2, no_provider: 3 };
        list.sort(function (a, b) { return order[a.state] - order[b.state] || b.sellable - a.sellable || b.priced - a.priced || String(a.iata).localeCompare(String(b.iata)); });
        count.textContent = list.length + ' of ' + rows.length;
        try { history.replaceState({}, '', C.base + 'content/?' + new URLSearchParams({ q: search.value, f: f }).toString()); } catch (e) {}
        if (!list.length) add(tbody, h('tr', null, h('td', { colspan: 8, class: 'atc-muted', text: 'Nothing matches.' })));
        list.slice(0, 500).forEach(function (r) {
          var st = CT_STATES[r.state];
          var open = r.airport_id ? function () { go('content/' + r.airport_id); } : null;
          add(tbody, h('tr', { class: open ? 'click' : '', onclick: open },
            h('td', null, h('strong', { text: (r.iata || '—') + ' ' }), r.page ? h('span', { text: r.page.title }) : h('span', { class: 'atc-muted', text: r.airport || 'Airport without a code' }),
              r.page && r.page.status !== 'publish' ? h('span', { class: 'chip grey', text: r.page.status }) : null),
            h('td', { text: r.country || '' }),
            h('td', null, h('span', { class: 'chip ' + st[1], text: st[0] })),
            h('td', { text: r.providers ? r.sellable + ' of ' + r.providers + ' bookable' : '—' }),
            h('td', null, r.zones ? r.priced + ' of ' + r.zones + (r.from_cents ? ' · from ' + cash(r.from_cents) : '') : (r.priced ? String(r.priced) : h('span', { class: 'chip grey', text: 'No destinations yet' })),
              r.estimated ? h('div', { class: 'small atc-muted', text: r.estimated + ' with estimated prices' }) : null),
            h('td', { text: r.page ? (r.page.table ? r.page.table + ' rows (old site)' : 'None') : '—' }),
            h('td', { text: r.page ? String(r.page.routes) : '—' }),
            h('td', { text: String(r.hotels) })));
        });
      }
      search.addEventListener('input', render); filter.addEventListener('change', render); ctry.addEventListener('change', render);
      render();
    }).catch(fail);
  }

  function viewContentAirport(id) {
    clear(app);
    add(app, h('p', { class: 'atc-muted', text: 'Loading…' }));
    api('GET', '/content/' + id).then(function (d) {
      clear(app);
      var a = d.airport, pg = d.page;
      var bookable = d.providers.filter(function (p) { return p.status === 'live' && p.live_services; });
      var priced = d.zones.filter(function (z) { return z.from_cents !== null; });
      var withPage = d.zones.filter(function (z) { return z.page; });
      var hotels = d.zones.reduce(function (t, z) { return t + z.hotels; }, 0);
      add(app, [
        h('a', { class: 'back', href: C.base + 'content/', 'data-go': 'content', text: '← Content' }),
        h('div', { class: 'atc-head' },
          h('div', null, h('h1', { text: (a.iata ? a.iata + ' · ' : '') + a.name }), h('p', { class: 'atc-muted', text: [a.city, a.country].filter(Boolean).join(', ') })),
          h('div', { class: 'atc-actions' },
            pg ? h('a', { class: 'btn', href: pg.url, target: '_blank', rel: 'noopener', text: 'View the page ↗' }) : h('span', { class: 'chip red', text: 'No airport page' }),
            pg ? h('a', { class: 'btn', href: wpEdit(pg.id), target: '_blank', rel: 'noopener', text: 'Edit in WordPress ↗' }) : null,
            h('a', { class: 'btn dark', href: C.base + 'zones/', onclick: function (e) { e.preventDefault(); state.airportId = a.id; go('zones'); }, text: 'Zones and hotels' }))),
        h('div', { class: 'stats' },
          stat('Providers', bookable.length + ' of ' + d.providers.length, 'bookable now'),
          stat('Destinations priced', priced.length + ' of ' + d.zones.length, 'zones with a live price'),
          stat('Destination pages', withPage.length + d.orphans.length, withPage.length + ' match a zone'),
          stat('Price table on the page', pg ? (pg.table ? pg.table + ' rows' : 'None') : '—', pg && pg.table ? 'imported from the old site' : ''),
          stat('Hotels', hotels, hotels ? 'matched to zones' : 'none yet')),
        h('section', { class: 'card' },
          h('div', { class: 'pad' }, h('h2', { text: 'Destinations' }), h('p', { class: 'small atc-muted', text: 'Each zone drawn at this airport is a destination. Green providers can be booked now; grey ones have prices but are not live yet.' })),
          h('div', { class: 'scroll' }, h('table', null,
            h('thead', null, h('tr', null, ['Destination (zone)', 'Priced by', 'From (one way)', 'Destination page', 'Hotels'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
            h('tbody', null, d.zones.length ? d.zones.map(function (z) {
              return h('tr', null,
                h('td', null, h('strong', { text: z.name }), z.owner ? h('div', { class: 'small atc-muted', text: 'drawn by ' + z.owner }) : null),
                h('td', null, z.priced_by.length ? h('div', { class: 'ticks' }, z.priced_by.map(function (p) { return h('a', { class: 'chip ' + (p.sellable ? 'green' : 'grey'), href: C.base + 'providers/' + p.id + '/', 'data-go': 'providers/' + p.id, text: p.name }); })) : h('span', { class: 'atc-muted', text: 'Nobody' })),
                h('td', { text: z.from_cents !== null ? cash(z.from_cents) : '—' }),
                h('td', null, z.page ? h('a', { href: z.page.url, target: '_blank', rel: 'noopener', text: z.page.title + ' ↗' }) : h('span', { class: 'atc-muted', text: z.from_cents !== null ? 'None yet' : '—' })),
                h('td', { text: String(z.hotels) }));
            }) : h('tr', null, h('td', { colspan: 5, class: 'atc-muted', text: 'No zones drawn at this airport yet.' })))))),
        companiesCard(a.id),
        estimatesCard(a.id),
        d.orphans.length ? h('section', { class: 'card pad' }, h('h2', { text: 'Destination pages with no matching zone' }),
          h('p', { class: 'small atc-muted', text: 'These pages show the old site\'s prices only. Draw or rename a zone with the same name to connect them.' }),
          h('ul', null, d.orphans.map(function (o) { return h('li', null, h('a', { href: o.url, target: '_blank', rel: 'noopener', text: o.title + ' ↗' })); }))) : null,
        h('section', { class: 'card' },
          h('div', { class: 'pad' }, h('h2', { text: 'Providers at this airport' })),
          h('div', { class: 'scroll' }, h('table', null,
            h('thead', null, h('tr', null, ['Provider', 'Status', 'Vehicle categories', 'Destinations priced'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
            h('tbody', null, d.providers.length ? d.providers.map(function (p) {
              return h('tr', { class: 'click', onclick: function () { go('providers/' + p.id); } },
                h('td', null, h('strong', { text: p.name })), h('td', null, statusChip(p.status)),
                h('td', { text: p.live_services + ' live of ' + p.services }), h('td', { text: String(p.zones) }));
            }) : h('tr', null, h('td', { colspan: 4, class: 'atc-muted', text: 'No provider sells at this airport yet.' }))))))
      ]);
    }).catch(fail);
  }

  // The transfer companies we found at an airport: contacts, the prices on their websites, and where we are with them.
  function companiesCard(airportId) {
    var card = h('section', { class: 'card' }, h('p', { class: 'pad atc-muted', text: 'Loading local companies…' }));
    var STATES = { joined: ['Joined, sells here', 'green'], signing_up: ['Has an account, not set up', 'blue'], quoted: ['Sent us a price', 'green'], asked: ['Asked for a quote', 'orange'], invited: ['Invited to claim', 'grey'], found: ['Found, not contacted', 'grey'] };
    function draw(d) {
      clear(card);
      var vname = {}; d.vehicles.forEach(function (v) { vname[v.id] = v.name; });
      var zname = {}; d.zones.forEach(function (z) { zname[z.id] = z.name; });
      var pick = h('select', { 'aria-label': 'Company' }, d.companies.map(function (c) { return h('option', { value: c.id, text: c.name }); }));
      var zone = h('select', { 'aria-label': 'Destination' }, d.zones.map(function (z) { return h('option', { value: z.id, text: z.name }); }));
      var veh = h('select', { 'aria-label': 'Vehicle' }, d.vehicles.map(function (v) { return h('option', { value: v.id, text: v.name }); }));
      var one = h('input', { type: 'number', min: 0, step: '1', placeholder: 'One way', style: 'max-width:110px' });
      var rt = h('input', { type: 'number', min: 0, step: '1', placeholder: 'Round trip', style: 'max-width:110px' });
      var url = h('input', { type: 'url', placeholder: 'Page with their prices', style: 'min-width:220px' });
      var save = h('button', { class: 'btn', type: 'button', text: 'Save price', onclick: function () {
        save.disabled = true;
        api('POST', '/companies/' + pick.value + '/prices', { airport_id: airportId, url: url.value, rows: [{ zone_id: zone.value, vehicle: veh.value, one_way: one.value, round_trip: rt.value }] })
          .then(function (nd) { toast(one.value ? 'Price saved.' : 'Price removed.'); draw(nd); }).catch(fail).then(function () { save.disabled = false; });
      } });
      var linkId = h('input', { type: 'number', min: 1, placeholder: 'Profile number', style: 'max-width:150px' });
      var link = h('button', { class: 'link', type: 'button', text: 'Add a directory profile to this airport', onclick: function () {
        if (!linkId.value) return;
        api('POST', '/companies/link', { post_id: linkId.value, airport_id: airportId }).then(function (nd) { linkId.value = ''; toast('Added.'); draw(nd); }).catch(fail);
      } });
      var apply = d.suggested.length ? h('button', { class: 'btn dark', type: 'button', text: 'Set our estimated prices from these (' + d.suggested.length + ')', onclick: function () {
        if (!window.confirm('Replace the estimated prices of these ' + d.suggested.length + ' destination and vehicle pairs? Each uses one company\'s price (1 company: its price; 2: the cheaper; 3+: the middle one). Travelers see it + 50%.')) return;
        apply.disabled = true;
        api('POST', '/companies/apply', { airport_id: airportId }).then(function (nd) { toast(nd.applied + ' estimated prices updated.'); viewContentAirport(airportId); }).catch(function (e) { apply.disabled = false; fail(e); });
      } }) : null;
      add(card, [
        h('div', { class: 'pad' }, h('h2', { text: 'Local companies (' + d.companies.length + ')' }),
          h('p', { class: 'small atc-muted', text: 'Transfer companies we found here, from the directory. Save the prices on their own websites: each estimated price is one company\'s price + 50% (1 company: its price; 2: the cheaper; 3+: the middle one), and a booking at that price is tied to that company. They get the price requests first when a traveler books here at an estimated price.' })),
        h('div', { class: 'scroll' }, h('table', null,
          h('thead', null, h('tr', null, ['Company', 'Contact', 'Where we are', 'Quotes', 'Prices on their site'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
          h('tbody', null, d.companies.length ? d.companies.map(function (c) {
            var st = STATES[c.state] || [c.state, 'grey'];
            return h('tr', null,
              h('td', null, h('a', { class: 'strong', href: c.url, target: '_blank', rel: 'noopener', text: c.name + ' ↗' }), h('div', { class: 'small atc-muted', text: '#' + c.id + (c.services.length ? ' · ' + c.services.join(', ') : '') })),
              h('td', { class: 'small' }, c.contact.email || '–', c.contact.phone ? h('div', { text: c.contact.phone }) : null, c.contact.whatsapp && c.contact.whatsapp !== c.contact.phone ? h('div', { text: 'WhatsApp ' + c.contact.whatsapp }) : null,
                c.contact.website ? h('div', null, h('a', { href: c.contact.website, target: '_blank', rel: 'noopener', text: c.contact.website.replace(/^https?:\/\//, '').replace(/\/$/, '') })) : null),
              h('td', null, h('span', { class: 'chip ' + st[1], text: st[0] }), c.contact.party ? h('div', null, h('a', { class: 'small', href: C.base + 'providers/' + c.contact.party.id + '/', 'data-go': 'providers/' + c.contact.party.id, text: 'Provider #' + c.contact.party.id })) : (c.invited ? h('div', { class: 'small atc-muted', text: 'invited ' + c.invited }) : null)),
              h('td', { class: 'small' }, c.asked.length ? 'Asked ' + c.asked.length + '×' : '–', c.offers.map(function (o) { return h('div', { text: o.number + ': USD ' + Number(o.amount).toFixed(0) + ' ' + o.vehicle }); })),
              h('td', { class: 'small' }, c.prices.rows.length ? c.prices.rows.map(function (r) { return h('div', { text: (zname[r.zone_id] || '#' + r.zone_id) + ' · ' + (vname[r.vehicle] || '') + ': ' + cash(r.one_way) + (r.round_trip ? ' / RT ' + cash(r.round_trip) : '') }); }) : h('span', { class: 'atc-muted', text: 'Not checked yet' }),
                c.prices.checked ? h('div', { class: 'atc-muted' }, 'checked ' + c.prices.checked, c.prices.url ? [' · ', h('a', { href: c.prices.url, target: '_blank', rel: 'noopener', text: 'source' })] : null) : null));
          }) : h('tr', null, h('td', { colspan: 5, class: 'atc-muted', text: 'No company found here yet. Create directory profiles for the local companies, then add them here.' }))))),
        d.companies.length && d.zones.length ? h('div', { class: 'pad atc-actions', style: 'flex-wrap:wrap;gap:8px;align-items:center' }, pick, zone, veh, one, rt, url, save) : null,
        h('div', { class: 'pad atc-actions', style: 'flex-wrap:wrap;gap:8px;align-items:center' }, linkId, link, apply)
      ]);
    }
    api('GET', '/companies?airport_id=' + airportId).then(draw).catch(function () { clear(card); add(card, h('p', { class: 'pad atc-muted', text: 'Could not load the local companies.' })); });
    return card;
  }

  // Market prices we found online for each destination and vehicle: travelers see them + 25% where no provider sells.
  function estimatesCard(airportId) {
    var card = h('section', { class: 'card' }, h('p', { class: 'pad atc-muted', text: 'Loading estimated prices…' }));
    function draw(d) {
      clear(card);
      var by = {};
      d.prices.forEach(function (p) { by[p.zone_id + ':' + p.vehicle] = p; });
      var zone = h('select', { 'aria-label': 'Destination' }, d.zones.map(function (z) { return h('option', { value: z.id, text: z.name + (z.real ? ' (a provider sells here)' : '') }); }));
      var veh = h('select', { 'aria-label': 'Vehicle' }, d.vehicles.map(function (v) { return h('option', { value: v.id, text: v.name + ' (up to ' + v.max_passengers + ')' }); }));
      var market = h('input', { type: 'number', min: 0, step: '1', placeholder: 'One way', style: 'max-width:120px', 'aria-label': 'Market price one way (USD)' });
      var rt = h('input', { type: 'number', min: 0, step: '1', placeholder: 'Round trip', style: 'max-width:120px', 'aria-label': 'Market price round trip (USD), optional' });
      var source = h('input', { type: 'text', maxlength: 255, placeholder: 'Where we found it (site, company)', style: 'min-width:240px' });
      var shown = h('span', { class: 'small strong' });
      function fill() {
        var p = by[zone.value + ':' + veh.value];
        market.value = p ? (p.market / 100) : ''; rt.value = p && p.round_trip !== null ? (p.round_trip / 100) : ''; source.value = p ? p.source : '';
        preview();
      }
      function preview() {
        var m = +market.value || 0;
        if (!m) { shown.textContent = ''; return; }
        var price = Math.ceil(m * d.markup);
        var r = +rt.value || 2 * m;
        shown.textContent = 'Travelers see ' + cash(price * 100) + ' one way, ' + cash(Math.ceil(r * d.markup) * 100) + ' round trip · a provider gets up to ' + cash(Math.round(price * d.share * 100));
      }
      zone.addEventListener('change', fill); veh.addEventListener('change', fill); market.addEventListener('input', preview); rt.addEventListener('input', preview);
      var save = h('button', { class: 'btn dark', type: 'button', text: 'Save', onclick: function () {
        save.disabled = true;
        api('POST', '/estimates', { zone_id: zone.value, vehicle: veh.value, market: market.value, round_trip: rt.value, source: source.value })
          .then(function (nd) { toast(market.value ? 'Saved. It shows on searches where no provider sells.' : 'Removed.'); var z = zone.value, v = veh.value; draw(nd); }).catch(fail).then(function () { save.disabled = false; });
      } });
      var vname = {}; d.vehicles.forEach(function (v) { vname[v.id] = v.name; });
      var zname = {}; d.zones.forEach(function (z) { zname[z.id] = z; });
      add(card, [
        h('div', { class: 'pad' }, h('h2', { text: 'Estimated prices (no provider yet)' }),
          h('p', { class: 'small atc-muted', text: 'Type the market price we found online. Travelers see it + ' + Math.round((d.markup - 1) * 100) + '%, rounded up, only where no real provider has a price. Bookings at these prices put a hold on the card (not charged), need ' + d.notice_h + ' hours notice, and go to the companies at this airport as a price request. Leave the price empty and save to remove one.' })),
        d.zones.length ? h('div', { class: 'pad atc-actions', style: 'flex-wrap:wrap;gap:8px;align-items:center' }, zone, veh, market, rt, source, save, shown) : h('p', { class: 'pad atc-muted', text: 'Draw this airport\'s destinations (zones) first.' }),
        d.prices.length ? h('div', { class: 'scroll' }, h('table', null,
          h('thead', null, h('tr', null, ['Destination', 'Vehicle', 'Market (one way)', 'Travelers see', 'Round trip', 'Source', 'Updated'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
          h('tbody', null, d.prices.sort(function (x, y) { return (zname[x.zone_id] ? zname[x.zone_id].name : '').localeCompare(zname[y.zone_id] ? zname[y.zone_id].name : '') || x.vehicle - y.vehicle; }).map(function (p) {
            var z = zname[p.zone_id];
            return h('tr', { class: 'click', onclick: function () { zone.value = p.zone_id; veh.value = p.vehicle; fill(); market.focus(); } },
              h('td', null, h('strong', { text: z ? z.name : '#' + p.zone_id }), z && z.real ? h('div', { class: 'small atc-muted', text: 'hidden: a provider sells here' }) : null),
              h('td', { text: vname[p.vehicle] || '' }), h('td', { text: cash(p.market) }), h('td', { class: 'strong', text: cash(p.price) }),
              h('td', { text: cash(p.price_rt) }), h('td', { class: 'small', text: p.source || '–' }), h('td', { class: 'small atc-muted', text: p.updated }));
          })))) : h('p', { class: 'pad small atc-muted', text: 'No estimated prices at this airport yet.' })
      ]);
      fill();
    }
    api('GET', '/estimates?airport_id=' + airportId).then(draw).catch(function (e) { clear(card); add(card, h('p', { class: 'pad atc-muted', text: 'Could not load estimated prices.' })); });
    return card;
  }

  // Email the directory companies nobody has claimed yet (contacts we found for them), 20 at a time.
  function claimCard(where) {
    clear(where);
    var card = h('section', { class: 'card pad' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    add(where, card);
    function draw(d) {
      clear(card);
      var sendBtn = h('button', { class: 'btn dark', type: 'button', disabled: !d.waiting, text: d.waiting ? 'Send to the ' + d.waiting + ' not invited yet' : 'Everyone is invited' });
      var testBtn = h('button', { class: 'btn', type: 'button', text: 'Send me a test' });
      var note = h('p', { class: 'small atc-muted' });
      testBtn.addEventListener('click', function () {
        testBtn.disabled = true;
        api('POST', '/directory/claim-invites', { test: 1 }).then(function (r) { toast('Test sent to ' + r.test + '.'); }).catch(fail).then(function () { testBtn.disabled = false; });
      });
      sendBtn.addEventListener('click', function () {
        if (!confirm('Email ' + d.waiting + ' companies to claim their directory profile?')) return;
        sendBtn.disabled = testBtn.disabled = true;
        var total = 0;
        (function batch() {
          api('POST', '/directory/claim-invites', {}).then(function (r) {
            total += r.sent;
            note.textContent = total + ' sent' + (r.left ? ', ' + r.left + ' to go…' : '.');
            if (r.failed) { toast(r.failed + ' could not be sent. Check the mail settings.', true); }
            if (r.left && !r.failed && r.sent) return batch();
            toast(total + ' invitations sent.');
            api('GET', '/directory/claim-invites').then(draw);
          }).catch(fail);
        })();
      });
      add(card, [
        h('div', { class: 'row-flat' }, h('h2', { text: 'Claim invitations' }), h('button', { class: 'link', type: 'button', text: 'Close', onclick: function () { clear(where); } })),
        h('p', { class: 'atc-muted', text: d.rows.length + ' directory companies nobody has claimed yet have an email we found. The email invites them to claim their profile, free, and to sign up as a provider. ' + (d.rows.length - d.waiting) + ' already got it.' }),
        h('div', { class: 'atc-actions' }, testBtn, sendBtn), note,
        h('details', null, h('summary', { text: 'See the list' }),
          h('div', { class: 'scroll' }, h('table', null, h('tbody', null, d.rows.map(function (r) {
            return h('tr', null, h('td', null, h('a', { href: r.url, target: '_blank', rel: 'noopener', text: r.title + ' ↗' })), h('td', { text: r.email }), h('td', null, r.invited ? h('span', { class: 'chip green', text: 'Sent ' + r.invited.slice(0, 10) }) : h('span', { class: 'chip grey', text: 'Not yet' })));
          })))))
      ]);
    }
    api('GET', '/directory/claim-invites').then(draw).catch(fail);
  }

  function viewProviders() {
    clear(app);
    var tbody = h('tbody');
    var banner = h('div');
    var search = h('input', { type: 'search', placeholder: 'Find a provider', 'aria-label': 'Find a provider' });
    search.value = new URLSearchParams(location.search).get('q') || '';
    var filter = h('select', { 'aria-label': 'Filter' },
      [['all', 'All'], ['live', 'Live'], ['pending', 'Pending'], ['not_invited', 'Not invited yet'], ['invited', 'Invited, no password yet'], ['active', 'Using the portal'], ['links', 'Links to us'], ['nolink', 'Website, no link to us']].map(function (o) { return h('option', { value: o[0], text: o[1] }); }));
    var bulk = h('button', { class: 'btn', type: 'button', text: 'Invite everyone not invited yet' });
    var groupSel = h('select', { 'aria-label': 'Who to invite' },
      [['live', 'Live providers (email A)'], ['applied', 'Applied, never answered (email C)'], ['former', 'Former providers without prices (email B)']].map(function (o) { return h('option', { value: o[0], text: o[1] }); }));
    function waiting(p) { return p.portal.state === 'not_invited' && p.email && p.status !== 'archived' && p.status !== 'suspended' && p.group === groupSel.value; }
    var count = h('span', { class: 'atc-muted' });
    var all = [];
    add(app, [
      h('div', { class: 'atc-head' },
        h('div', null, h('h1', { text: 'Providers' }), h('p', { class: 'atc-muted', text: 'Transport companies we sell. Providers brought over from the old site get a sign-up invitation to choose their password.' })),
        h('div', { class: 'atc-actions' },
          h('a', { class: 'btn', href: C.base + 'providers/onboarding/', 'data-go': 'providers/onboarding', text: 'Onboarding' }),
          h('button', { class: 'btn', type: 'button', text: 'Claim invitations', onclick: function () { claimCard(banner); } }),
          h('button', { class: 'btn', type: 'button', text: 'Fleet inventory (Excel)', onclick: function (e) {
            var b = e.target; b.disabled = true;
            api('GET', '/fleet/csv').then(function (r) {
              var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\ufeff' + r.csv], { type: 'text/csv' })); a.download = 'provider-fleet-' + new Date().toISOString().slice(0, 10) + '.csv'; document.body.appendChild(a); a.click(); a.remove();
            }).catch(fail).then(function () { b.disabled = false; });
          } }),
          h('button', { class: 'btn dark', type: 'button', onclick: newProvider, text: 'Add a provider' }))),
      banner,
      h('div', { class: 'atc-actions' }, search, filter, count, groupSel, bulk),
      h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
        h('thead', null, h('tr', null, ['Provider', 'Contact', 'City, country', 'Link to us', 'Status', 'Portal'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
        tbody)))
    ]);
    function render() {
      clear(tbody);
      var q = search.value.trim().toLowerCase(), f = filter.value;
      var rows = all.filter(function (p) {
        if (q && (p.name + ' ' + (p.email || '') + ' ' + (p.city || '') + ' ' + (p.country || '')).toLowerCase().indexOf(q) === -1) return false;
        if (f === 'live' || f === 'pending') return p.status === f;
        if (f === 'not_invited' || f === 'invited' || f === 'active') return p.portal.state === f;
        if (f === 'links') return p.link === 'found';
        if (f === 'nolink') return p.link === 'missing' || p.link === 'unchecked' || p.link === 'error';
        return true;
      });
      count.textContent = rows.length + ' of ' + all.length;
      if (!rows.length) add(tbody, h('tr', null, h('td', { colspan: 6, class: 'atc-muted', text: all.length ? 'No provider matches.' : 'No providers yet.' })));
      rows.slice(0, 300).forEach(function (p) {
        add(tbody, h('tr', null,
          h('td', null, h('a', { class: 'strong', href: C.base + 'providers/' + p.id + '/', 'data-go': 'providers/' + p.id, text: p.name })),
          h('td', { class: 'atc-muted', text: [p.email, p.phone].filter(Boolean).join(' · ') }),
          h('td', null, h('div', { text: [p.city, p.country].filter(Boolean).join(', ') }), p.iata ? h('div', { class: 'small atc-muted', text: p.iata }) : null),
          h('td', null, linkChip(p)),
          h('td', null, h('div', { style: 'display:flex;align-items:center;gap:6px;flex-wrap:wrap' }, statusChip(p.status), flagChip(p))),
          h('td', null, portalCell(p, load))));
      });
      var notInvited = all.filter(waiting).length;
      bulk.textContent = 'Invite (' + notInvited + ' not invited yet)';
      bulk.disabled = !notInvited;
    }
    function load() {
      api('GET', '/providers').then(function (r) {
        all = r.providers;
        clear(banner);
        if (r.invite_test_to) add(banner, h('p', { class: 'chip orange', text: 'Test mode: invitations go to ' + r.invite_test_to + ', not to the providers. Change it in Booking Engine → Settings on the live site.' }));
        render();
      }).catch(fail);
    }
    search.addEventListener('input', render);
    filter.addEventListener('change', render);
    groupSel.addEventListener('change', render);
    bulk.addEventListener('click', function () {
      var n = all.filter(waiting).length;
      if (!confirm('Send the invitation to ' + n + ' providers (' + groupSel.options[groupSel.selectedIndex].text + ')? They go out 40 at a time; click again for the rest.')) return;
      bulk.disabled = true; bulk.textContent = 'Sending…';
      api('POST', '/providers/invite-all', { group: groupSel.value }).then(function (r) {
        toast(r.sent + ' invitations sent' + (r.test_to ? ' to ' + r.test_to + ' (test mode)' : '') + (r.remaining ? '. ' + r.remaining + ' left: click again.' : '.') + (r.failed.length ? ' ' + r.failed.length + ' failed.' : ''), !!r.failed.length);
        load();
      }).catch(fail).then(function () { bulk.disabled = false; });
    });
    load();
  }

  function viewImport() {
    clear(app);
    var file = h('input', { type: 'file', accept: 'application/json,.json' });
    var out = h('div', { class: 'list' });
    function run(dry) {
      if (!file.files.length) { file.focus(); toast('Choose the import file first.', true); return; }
      var fd = new FormData(); fd.append('file', file.files[0]); fd.append('dry_run', dry ? '1' : '0');
      clear(out); add(out, h('p', { class: 'atc-muted', text: dry ? 'Checking…' : 'Importing… this can take a minute.' }));
      api('POST', '/import', fd, true).then(function (r) {
        clear(out);
        if (!r.ok) { add(out, h('p', { class: 'chip red', text: r.error })); return; }
        add(out, h('section', { class: 'card pad' + (dry ? '' : ' ok') },
          h('h2', { text: dry ? 'Check only: nothing was saved' : 'Import done' }),
          h('div', { class: 'ticks' },
            h('span', { class: 'chip grey', text: 'Airports: ' + r.airports_new + ' new, ' + r.airports_existing + ' already here' }),
            h('span', { class: 'chip grey', text: 'Providers: ' + r.providers_new + ' new, ' + r.providers_existing + ' already here' }),
            h('span', { class: 'chip grey', text: 'Zones: ' + r.zones_new + ' new, ' + r.zones_shape_added + ' got a shape, ' + r.zones_existing + ' already shaped' }),
            h('span', { class: 'chip grey', text: 'Vehicle categories: ' + r.services }),
            h('span', { class: 'chip grey', text: 'Prices: ' + r.prices }),
            h('span', { class: 'chip grey', text: 'Bookings: ' + r.bookings_new + ' new, ' + r.bookings_existing + ' already here' }),
            r.travelers_updated !== undefined ? h('span', { class: 'chip grey', text: 'Travelers: ' + r.travelers_updated + ' bookings got name and contact, ' + r.legs_updated + ' rides got flight, notes and bags' }) : null,
            r.provider_applications_new !== undefined ? h('span', { class: 'chip grey', text: 'Provider sign-ups: ' + r.provider_applications_new + ' new (pending), ' + r.provider_applications_existing + ' already here' }) : null,
            r.affiliates_new !== undefined ? h('span', { class: 'chip grey', text: 'Affiliates: ' + r.affiliates_new + ' new, ' + r.affiliates_existing + ' already here' }) : null,
            r.bookings_completed ? h('span', { class: 'chip green', text: r.bookings_completed + ' past bookings marked completed' }) : null,
            r.prices_held ? h('span', { class: 'chip orange', text: r.prices_held + ' prices left out (wrong currency or typo)' }) : null),
          r.issues.length ? h('details', null, h('summary', { class: 'strong', text: r.issues.length + ' things to look at' }), h('ul', null, r.issues.map(function (i) { return h('li', { class: 'small', text: i }); }))) : null,
          dry ? h('div', { class: 'atc-actions' }, h('button', { class: 'btn dark', type: 'button', onclick: function () { run(false); }, text: 'Looks right: import now' })) : h('div', { class: 'atc-actions' }, h('a', { class: 'btn', href: C.base + 'providers/', 'data-go': 'providers', text: 'See the providers' }))));
      }).catch(fail);
    }
    add(app, [
      h('a', { class: 'back', href: C.base + 'providers/', 'data-go': 'providers', text: '← Providers' }),
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Import from the old site' }), h('p', { class: 'atc-muted', text: 'Providers, the airports they serve, their coverage areas (as zones), their prices and the old bookings. A second file adds traveler names and contacts, provider and affiliate sign-ups, and completes past bookings. Travelers keep paying the same; providers get 75% under the new 25% commission. Safe to run again: nothing is doubled, and shapes you drew here are never replaced.' }))),
      h('section', { class: 'card pad' },
        h('label', { class: 'field' }, h('span', { text: 'Import file (atcom-migration.json or atcom-migration-2.json)' }), file),
        h('div', { class: 'atc-actions' },
          h('button', { class: 'btn dark', type: 'button', onclick: function () { run(true); }, text: 'Check first' }),
          h('button', { class: 'btn', type: 'button', onclick: function () { if (confirm('Import now without checking first?')) run(false); }, text: 'Import' })),
        h('p', { class: 'small atc-muted', text: 'Nobody is emailed by the import. Invitations are sent from the Providers list when you decide.' })),
      out
    ]);
  }

  // Red flag / warning from a team note (🚩 / ⚠️; a later ✅ note clears it). Hover or tap shows the note.
  function flagChip(p) {
    if (!p.flag) return null;
    var red = p.flag.level === 'red';
    var tip = p.flag.text + (p.flag.more && p.flag.more.length ? '\n\n' + p.flag.more.join('\n\n') : '') + '\n\n(' + p.flag.when + ')';
    return h('a', { class: 'chip ' + (red ? 'red' : 'orange'), href: C.base + 'providers/' + p.id + '/', 'data-go': 'providers/' + p.id, title: tip, 'aria-label': (red ? 'Red flag: ' : 'Warning: ') + p.flag.text, style: 'cursor:help;text-decoration:none', text: red ? '🚩 Red flag' : '⚠️ Check' });
  }

  function statusChip(s) {
    var c = { live: 'green', pending: 'orange', paused: 'orange', suspended: 'red', archived: 'grey', draft: 'grey' }[s] || 'grey';
    return h('span', { class: 'chip ' + c, text: s.charAt(0).toUpperCase() + s.slice(1) });
  }

  function newProvider() {
    var name = prompt('Provider name (as travelers will see it)');
    if (!name || !name.trim()) return;
    api('POST', '/providers', { name: name.trim(), country: 'MX', payout_currency: 'MXN' }).then(function (p) {
      toast('Provider added.');
      go('providers/' + p.id);
    }).catch(fail);
  }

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


  /* ---------- Directory profile ---------- */

  function directoryCard(id) {
    var card = h('section', { class: 'card pad' }, h('h2', { text: 'Directory profile' }), h('p', { class: 'atc-muted', text: 'Loading…' }));
    function draw(d) {
      clear(card);
      add(card, h('div', { class: 'row-flat' }, h('h2', { text: 'Directory profile' }),
        d.linked ? h('div', { class: 'atc-actions' },
          d.url ? h('a', { class: 'btn', href: d.url, target: '_blank', rel: 'noopener', text: 'View profile ↗' }) : null,
          h('a', { class: 'btn dark', href: C.base + 'providers/' + id + '/directory/', 'data-go': 'providers/' + id + '/directory', text: 'Edit profile' })) : null));
      function claimBox() {
        if (!d.claim) return;
        var cc = d.claim.contact || {};
        add(card, h('div', { class: 'dir-hit', style: 'border-color:#F0A030' }, h('span', null, h('strong', { text: 'Claim to check: ' }), 'they say this directory profile is theirs: ', h('a', { href: d.claim.url, target: '_blank', rel: 'noopener', text: d.claim.title + ' ↗' }),
          h('div', { class: 'small atc-muted', text: 'Email we have for that company: ' + (cc.email || 'none') + (cc.phone ? ' · phone ' + cc.phone : '') + (d.claim.invited && d.claim.invited.indexOf('skipped') !== 0 ? ' · invited ' + d.claim.invited : '') + '. Their sign-up email did not match, so check before approving (call them, or ask them to write from the company email).' + (d.linked ? ' Approving keeps that directory profile: their description, logo and contacts move onto it where it has none, and the profile made from their sign-up goes to the trash (its address redirects).' : '') })),
          h('span', { style: 'display:flex;gap:8px;flex-wrap:wrap' },
            h('button', { class: 'btn dark', type: 'button', text: 'Approve claim', onclick: function () {
              if (!confirm('Give ' + d.claim.title + ' to this provider? They can then edit it.')) return;
              api('POST', '/providers/' + id + '/directory/claim', { post_id: d.claim.id }).then(function (nd) { toast('Claim approved.'); draw(nd); }).catch(fail);
            } }),
            h('button', { class: 'btn', type: 'button', text: 'Reject', onclick: function () {
              if (!confirm('Reject this claim? ' + d.claim.title + ' stays in the directory, unowned.')) return;
              api('POST', '/providers/' + id + '/directory/claim', { post_id: d.claim.id, action: 'reject' }).then(function (nd) { toast('Claim rejected.'); draw(nd); }).catch(fail);
            } }))));
      }
      if (d.linked) {
        claimBox();
        var logo = h('span', { class: 'dir-logo', style: 'width:64px;height:64px;flex-basis:64px;border-radius:14px' });
        if (d.logo) logo.style.backgroundImage = 'url("' + String(d.logo).replace(/["\\\n]/g, '') + '")';
        add(card, h('div', { class: 'row-flat', style: 'justify-content:flex-start;gap:14px' }, logo,
          h('div', null, h('strong', { text: d.title }), ' ', h('span', { class: 'chip ' + (d.status === 'publish' ? 'green' : 'orange'), text: d.status === 'publish' ? 'Public' : (d.provider_live ? 'Draft, goes public when saved' : 'Draft, goes public on approval') }),
            h('div', { class: 'small atc-muted', text: [d.location, d.summary ? 'description ✓' : 'no description', d.logo ? 'logo ✓' : 'no logo', d.website ? (d.show_website ? 'website shown' : 'website not shown') + ({ found: ', link to us found', missing: ', no link to us', error: ', their site did not answer' }[(d.backlink || {}).status] || ', not checked yet') + ((d.backlink || {}).mode === 'always' ? ' (always on)' : (d.backlink || {}).mode === 'never' ? ' (always off)' : '') : 'no website', d.src === 'engine' ? 'made from their sign-up' : 'profile from the directory'].filter(Boolean).join(' · ') }))),
          h('p', { class: 'small' }, h('button', { class: 'link', type: 'button', text: 'Unlink this profile', onclick: function () {
            if (!confirm('Unlink “' + d.title + '” from this provider? The profile stays in the directory as it is.')) return;
            api('POST', '/providers/' + id + '/directory/link', { post_id: 0 }).then(function (nd) { toast('Unlinked.'); draw(nd); }).catch(fail);
          } })));
        return;
      }
      add(card, h('p', { class: 'atc-muted', text: 'Not linked to a directory profile yet. Link the profile that is theirs, or make a new one from their details.' }));
      claimBox();
      if (d.match) add(card, h('div', { class: 'dir-hit' }, h('span', null, 'Looks like theirs: ', h('a', { href: d.match.url, target: '_blank', rel: 'noopener', text: d.match.title + ' ↗' })),
        h('button', { class: 'btn dark', type: 'button', text: 'Link it', onclick: function () { linkTo(d.match.id); } })));
      var q = h('input', { type: 'search', placeholder: 'Search the directory by company name' });
      var hits = h('div', { class: 'dir-hits' });
      var timer;
      q.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
          if (q.value.trim().length < 2) { clear(hits); return; }
          api('GET', '/directory/search?q=' + encodeURIComponent(q.value.trim())).then(function (list) {
            clear(hits);
            if (!list.length) add(hits, h('p', { class: 'small atc-muted', text: 'No profile with that name.' }));
            list.forEach(function (x) {
              add(hits, h('div', { class: 'dir-hit' }, h('span', null, h('a', { href: x.url, target: '_blank', rel: 'noopener', text: x.title }), h('span', { class: 'small atc-muted', text: ' ' + [x.location, x.status === 'publish' ? '' : 'draft'].filter(Boolean).join(' · ') })),
                x.owner_id ? h('span', { class: 'small atc-muted', text: 'Linked to ' + x.owner }) : h('button', { class: 'btn', type: 'button', text: 'Link', onclick: function () { linkTo(x.id); } })));
            });
          }).catch(fail);
        }, 250);
      });
      add(card, [h('div', { class: 'grid2', style: 'margin-top:10px;align-items:end' }, field('Find their profile', q),
        h('div', { class: 'atc-actions' }, h('button', { class: 'btn', type: 'button', text: 'Make a new profile', onclick: function () {
          api('POST', '/providers/' + id + '/directory', {}).then(function (nd) { toast(nd.url ? 'Profile made and public.' : 'Profile made, as a draft until they are live.'); draw(nd); }).catch(fail);
        } }))), hits]);
    }
    function linkTo(pid) { api('POST', '/providers/' + id + '/directory/link', { post_id: pid }).then(function (nd) { toast('Linked.'); draw(nd); }).catch(fail); }
    api('GET', '/providers/' + id + '/directory').then(draw).catch(function (e) { clear(card); add(card, [h('h2', { text: 'Directory profile' }), h('p', { class: 'chip red', text: e.message })]); });
    return card;
  }

  function viewProviderDirectory(id) {
    clear(app);
    var box = h('div', { class: 'stack' }, h('p', { class: 'atc-muted', text: 'Loading…' }));
    add(app, [h('a', { class: 'back', href: C.base + 'providers/' + id + '/', 'data-go': 'providers/' + id, text: '← Provider' }),
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Their directory profile' }), h('p', { class: 'atc-muted', text: 'The same page they edit in their portal. Their website shows while their site links back to us (checked daily); you can force it on or off here.' }))), box]);
    api('GET', '/providers/' + id + '/directory').then(function (d) {
      dirEditor(box, d, {
        save: function (b) { return api('POST', '/providers/' + id + '/directory', b); },
        logo: function (fd) { return api('POST', '/providers/' + id + '/directory/logo', fd, true); },
        check: function () { return api('POST', '/providers/' + id + '/directory/check'); },
        visibility: function (hide) { return api('POST', '/providers/' + id + '/directory/visibility', { hidden: hide ? 1 : 0 }); },
        staff: true
      });
    }).catch(fail);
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
      ? h('p', null, h('span', { class: 'chip green', text: 'Public' }), ' ', h('a', { href: d.url, target: '_blank', rel: 'noopener', text: 'See your profile ↗' }))
      : h('p', null, h('span', { class: 'chip orange', text: 'Not public yet' }), ' ', h('span', { class: 'small atc-muted', text: d.provider_live ? 'Save to publish it.' : 'It goes public when we approve your company.' }));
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
        field('About your company', f.about, 'Your fleet, the areas you cover, years in business, languages your drivers speak.'),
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

  /* Account closure: shown when it is under way or done; otherwise a small "Close for them" form. */
  function closureCard(id, st) {
    if (!st) return null;
    var c = st.closure;
    function day(utc) { return utc ? new Date(utc.replace(' ', 'T') + 'Z').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : ''; }
    var reasons = st.reasons || {};
    if (c) {
      var undo = h('button', { class: 'btn', type: 'button', text: c.state === 'closed' ? 'Reopen the account' : 'Cancel the closure', onclick: function () {
        undo.disabled = true;
        api('DELETE', '/providers/' + id + '/closure').then(function () { toast(c.state === 'closed' ? 'Reopened.' : 'Closure cancelled.'); viewProvider(id); }).catch(function (x) { undo.disabled = false; fail(x); });
      } });
      var eraseBtn = h('button', { class: 'btn danger', type: 'button', text: 'Delete their data permanently…', onclick: function () {
        if (!window.confirm('Delete this provider\'s data for good? Prices, zones, vehicles, drivers, documents, photos, payout details, directory profile and logins. We keep only their name, email, agreement acceptance and our log for 5 years. This cannot be undone.')) return;
        eraseBtn.disabled = true;
        api('POST', '/providers/' + id + '/erase').then(function () { toast('Their data is deleted.'); viewProvider(id); }).catch(function (x) { eraseBtn.disabled = false; fail(x); });
      } });
      return h('section', { class: 'card pad' },
        h('h2', { text: c.state === 'closed' ? 'Account closed' : 'Closing after the last ride' }),
        h('p', null, h('span', { class: 'chip ' + (c.state === 'closed' ? 'red' : 'orange'), text: c.state === 'closed' ? 'Closed ' + day(c.closed_at) : 'Listing off · ' + st.upcoming + ' ride' + (st.upcoming === 1 ? '' : 's') + ' left, last ' + day(st.last) })),
        h('p', null, 'Asked ' + day(c.asked_at) + (c.by === 'team' ? ' by our team' : ' in the portal') + '. Reason: ', h('strong', { text: reasons[c.reason] || c.reason })),
        c.note ? h('p', { class: 'prewrap', text: '“' + c.note + '”' }) : null,
        c.erased_at ? h('p', { class: 'small atc-muted', text: 'Their data was deleted on ' + day(c.erased_at) + ' at their request. We keep their name, email, agreement acceptance and our log until ' + c.keep_until + '.' }) : null,
        h('div', { class: 'atc-actions' }, c.erased_at ? null : undo, c.state === 'closed' && !c.erased_at ? eraseBtn : null));
    }
    var why = h('select', null, [h('option', { value: '', text: 'Reason they gave' })].concat(Object.keys(reasons).map(function (k) { return h('option', { value: k, text: reasons[k] }); })));
    var note = h('input', { type: 'text', maxlength: 500, placeholder: 'Their words (optional)' });
    var btn = h('button', { class: 'btn danger', type: 'submit', text: st.upcoming ? 'Stop bookings, close after last ride' : 'Close now' });
    var box = h('form', { hidden: true, onsubmit: function (e) {
      e.preventDefault();
      if (!why.value) { toast('Choose the reason.', true); return; }
      btn.disabled = true;
      api('POST', '/providers/' + id + '/closure', { reason: why.value, note: note.value }).then(function () { toast('Done. They get an email.'); viewProvider(id); }).catch(function (x) { btn.disabled = false; fail(x); });
    } }, h('div', { class: 'grid2' }, field('Reason', why), field('Note', note)),
      h('p', { class: 'small atc-muted', text: st.upcoming ? st.upcoming + ' ride(s) still booked: the listing goes off now and the account closes by itself after the last one.' : 'No rides booked: closes at once and unpublishes their directory profile.' }),
      h('div', { class: 'atc-actions' }, btn));
    var open = h('button', { class: 'btn', type: 'button', text: 'Close their account…', onclick: function () { box.hidden = false; open.hidden = true; } });
    return h('section', { class: 'card pad' }, h('div', { class: 'row-flat' }, h('h2', { text: 'Close the account' }), open), box);
  }

  /* ---------- Coverage: where people want rides and whether we can sell them ---------- */

  // Control → Local companies: every company we found for an airport (coverage batches), and where we are with each.
  function viewCompanies() {
    clear(app);
    var st = { f: 'all', q: '', a: '' };
    var data = null;
    var list = h('div', null, h('p', { class: 'atc-muted', text: 'Loading…' }));
    var pills = h('div', { class: 'pe-bar cov-pills' });
    var q = h('input', { type: 'search', placeholder: 'Company, email or city', class: 'cov-q', oninput: function () { st.q = q.value.trim().toLowerCase(); draw(); } });
    var air = h('select', { 'aria-label': 'Airport', onchange: function () { st.a = air.value; draw(); } });
    var stateTxt = { found: ['Found', 'grey'], invited: ['Invited', 'blue'], asked: ['Asked for a price', 'orange'], quoted: ['Sent a price', 'orange'], signing_up: ['Signing up', 'green'], joined: ['Joined', 'green'] };
    var filters = [
      ['all', 'All', function () { return true; }],
      ['invited', 'Invited', function (r) { return r.state === 'invited'; }],
      ['found', 'Not invited', function (r) { return r.state === 'found'; }],
      ['no_email', 'No email', function (r) { return !r.email; }],
      ['answered', 'Answered or joined', function (r) { return ['quoted', 'signing_up', 'joined'].indexOf(r.state) >= 0; }],
      ['priced', 'With prices', function (r) { return r.prices > 0; }],
      ['platforms', 'Platforms (price reference)', null]
    ];
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Local companies' }), h('p', { class: 'atc-muted', text: 'The transfer companies we found for each airport: their contacts, the prices on their websites, and where we are with them (invited to claim their profile, asked for a price, signed up). Booking platforms are kept apart: their prices only feed our estimates, they are never listed or invited.' }))),
      h('div', { class: 'cov-tools' }, q, air, pills), list
    ]);
    function draw() {
      if (!data) return;
      clear(pills);
      filters.forEach(function (x) {
        var cnt = x[0] === 'platforms' ? data.platforms.length : data.rows.filter(x[2]).length;
        add(pills, h('button', { type: 'button', class: 'pe-pill' + (st.f === x[0] ? ' on' : ''), 'aria-pressed': st.f === x[0] ? 'true' : 'false', text: x[1] + ' · ' + cnt, onclick: function () { st.f = x[0]; draw(); } }));
      });
      clear(list);
      if (st.f === 'platforms') {
        add(list, h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
          h('thead', null, h('tr', null, ['Platform', 'Airports', 'Price rows'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
          h('tbody', null, data.platforms.map(function (p) { return h('tr', null, h('td', { text: p.name.replace(' (platform)', '') }), h('td', { text: p.airports.join(', ') }), h('td', { text: String(p.prices) })); }))))));
        return;
      }
      var f = filters.filter(function (x) { return x[0] === st.f; })[0][2];
      var rows = data.rows.filter(f).filter(function (r) {
        if (st.a && !r.airports.some(function (a) { return String(a.id) === st.a; })) return false;
        return !st.q || (r.name + ' ' + r.email + ' ' + r.location).toLowerCase().indexOf(st.q) >= 0;
      });
      if (!rows.length) { add(list, h('p', { class: 'atc-muted', text: 'No company here.' })); return; }
      add(list, h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
        h('thead', null, h('tr', null, ['Company', 'Airport', 'Contact', 'Prices', 'Where we are'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
        h('tbody', null, rows.map(function (r) {
          var s = stateTxt[r.state] || [r.state, 'grey'];
          return h('tr', null,
            h('td', null, h('a', { href: r.url, target: '_blank', rel: 'noopener', text: r.name }), h('div', { class: 'small atc-muted', text: r.location + (r.added ? ' · added ' + r.added : '') })),
            h('td', null, r.airports.map(function (a) { return h('div', null, h('a', { href: C.base + 'content/' + a.id + '/', 'data-go': 'content/' + a.id, text: a.label })); })),
            h('td', { class: 'small' }, r.email ? h('div', null, h('a', { href: 'mailto:' + r.email, text: r.email })) : h('div', { class: 'atc-muted', text: 'No email' }), r.phone ? h('div', { text: r.phone }) : null, r.website ? h('div', null, h('a', { href: r.website, target: '_blank', rel: 'noopener', text: 'Website ↗' })) : null),
            h('td', { text: r.prices ? String(r.prices) : '–' }),
            h('td', null, h('span', { class: 'chip ' + s[1], text: s[0] }), r.invited ? h('div', { class: 'small atc-muted', text: 'Invited ' + r.invited }) : null));
        }))))));
    }
    api('GET', '/companies/all').then(function (d) {
      data = d;
      var seen = {};
      add(air, h('option', { value: '', text: 'All airports' }));
      d.rows.forEach(function (r) { r.airports.forEach(function (a) { seen[a.id] = a.label; }); });
      Object.keys(seen).sort(function (x, y) { return seen[x].localeCompare(seen[y]); }).forEach(function (k) { add(air, h('option', { value: k, text: seen[k] })); });
      draw();
    }).catch(function (e) { clear(list); add(list, h('p', { class: 'atc-muted', text: 'Could not load the companies.' })); fail(e); });
  }

  /* ---------- Directory: every listed company and where we are with it (Noel, 3 Dec 2026) ---------- */

  function viewDirectory() {
    clear(app);
    var st = { f: 'all', q: '', a: '', c: '' };
    try { st.f = localStorage.getItem('atc_dir_f') || 'all'; } catch (e) {}
    var data = null;
    var list = h('div', null, h('p', { class: 'atc-muted', text: 'Loading…' }));
    var tiles = h('div', { class: 'ob-tiles dir-tiles' });
    var pills = h('div', { class: 'pe-bar cov-pills' });
    var q = h('input', { type: 'search', placeholder: 'Company, email, city or airport', class: 'cov-q', oninput: function () { st.q = q.value.trim().toLowerCase(); draw(); } });
    var air = h('select', { 'aria-label': 'Airport', onchange: function () { st.a = air.value; draw(); } });
    var ctry = h('select', { 'aria-label': 'Country', onchange: function () { st.c = ctry.value; draw(); } });
    var stage = {
      listed: ['Listed only', 'grey', 'In our directory, never contacted.'],
      invited: ['Invited', 'blue', 'We emailed them to claim their profile; not signed up yet.'],
      signed_up: ['Signed up', 'orange', 'Has a provider account but is not live yet (documents, prices or agreement missing).'],
      live: ['Live, no prices', 'orange', 'Live provider without a single live price: travelers can’t book them yet.'],
      selling: ['Selling', 'green', 'Live with prices: travelers can book them. No bookings yet.'],
      working: ['Working with us', 'green', 'Has had confirmed or completed bookings.'],
      paused: ['Paused', 'red', 'Provider paused or suspended.']
    };
    var bl = { own: ['Our company', 'blue'], found: ['Links to us', 'green'], missing: ['No link', 'red'], error: ['Site error', 'orange'], unchecked: ['Not checked', 'grey'], no_site: ['No website', 'grey'], no_profile: ['No profile', 'grey'] };
    var filters = [
      ['all', 'All', function () { return true; }],
      ['not_signed', 'Not signed up', function (r) { return !r.party; }],
      ['listed', 'Listed only', function (r) { return r.stage === 'listed'; }],
      ['invited', 'Invited', function (r) { return r.stage === 'invited'; }],
      ['signed', 'Signed up', function (r) { return !!r.party; }],
      ['signed_up', 'Signed up, not live', function (r) { return r.stage === 'signed_up'; }],
      ['live', 'Live, no prices', function (r) { return r.stage === 'live'; }],
      ['selling', 'Selling', function (r) { return r.stage === 'selling' || r.stage === 'working'; }],
      ['working', 'With bookings', function (r) { return r.stage === 'working'; }],
      ['bl_found', 'Backlink', function (r) { return r.backlink === 'found'; }],
      ['bl_missing', 'Signed up, no backlink', function (r) { return r.party && r.backlink !== 'found' && !r.own; }],
      ['own', 'Ours', function (r) { return !!r.own; }],
      ['claim', 'Claim waiting', function (r) { return r.claim > 0; }],
      ['offline', 'Profile offline', function (r) { return r.id && !r.online; }]
    ];
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Directory' }), h('p', { class: 'atc-muted', text: 'Every company listed in our directory and where we are with it: listed only, invited, signed up, live, selling, and the ones that already had bookings. Also shows whether their website links back to us. Booking platforms (price reference only) are not listed here.' }))),
      tiles, h('div', { class: 'cov-tools' }, q, air, ctry, pills), list
    ]);
    function tile(n, label, f) {
      return h('button', { type: 'button', class: 'ob-tile' + (st.f === f ? ' on' : ''), onclick: function () { setF(f); } }, h('strong', { text: String(n) }), h('span', { text: label }));
    }
    function setF(f) { st.f = f; try { localStorage.setItem('atc_dir_f', f); } catch (e) {} draw(); }
    function shown() {
      var f = (filters.filter(function (x) { return x[0] === st.f; })[0] || filters[0])[2];
      return data.rows.filter(f).filter(function (r) {
        if (st.a && !r.airports.some(function (a) { return String(a.id) === st.a; })) return false;
        if (st.c && r.country !== st.c) return false;
        if (!st.q) return true;
        return (r.name + ' ' + r.email + ' ' + r.location + ' ' + r.airports.map(function (a) { return a.label; }).join(' ')).toLowerCase().indexOf(st.q) >= 0;
      });
    }
    function draw() {
      if (!data) return;
      var R = data.rows;
      function cnt(fn) { return R.filter(fn).length; }
      clear(tiles);
      add(tiles, [
        tile(R.length, 'in the directory', 'all'),
        tile(cnt(function (r) { return !r.party; }), 'not signed up', 'not_signed'),
        tile(cnt(function (r) { return r.stage === 'invited'; }), 'invited', 'invited'),
        tile(cnt(function (r) { return !!r.party; }), 'signed up', 'signed'),
        tile(cnt(function (r) { return r.stage === 'selling' || r.stage === 'working'; }), 'selling', 'selling'),
        tile(cnt(function (r) { return r.stage === 'working'; }), 'with bookings', 'working'),
        tile(cnt(function (r) { return r.backlink === 'found'; }), 'link to us', 'bl_found')
      ]);
      clear(pills);
      filters.forEach(function (x) {
        add(pills, h('button', { type: 'button', class: 'pe-pill' + (st.f === x[0] ? ' on' : ''), 'aria-pressed': st.f === x[0] ? 'true' : 'false', text: x[1] + ' · ' + cnt(x[2]), onclick: function () { setF(x[0]); } }));
      });
      var rows = shown();
      clear(list);
      if (!rows.length) { add(list, h('p', { class: 'atc-muted', text: 'No company here.' })); return; }
      var csv = h('button', { class: 'btn', type: 'button', text: 'Download CSV (' + rows.length + ')', onclick: function () {
        var lines = [['Company', 'Stage', 'Airports', 'Country', 'Email', 'Invited', 'Signed up', 'Provider status', 'Live prices', 'Bookings', 'Completed', 'Last booking', 'Backlink', 'Profile']];
        rows.forEach(function (r) { lines.push([r.name, (stage[r.stage] || [r.stage])[0], r.airports.map(function (a) { return a.label; }).join(' / '), r.country, r.email, r.invited, r.joined, r.p_status, r.prices, r.bookings, r.completed, r.last, (bl[r.backlink] || [r.backlink])[0], r.url]); });
        var blob = new Blob([lines.map(function (l) { return l.map(function (v) { return '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"'; }).join(','); }).join('\n')], { type: 'text/csv' });
        var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'directory.csv'; a.click();
      } });
      var cap = rows.slice(0, 600);
      add(list, [h('div', { class: 'atc-actions', style: 'margin:0 0 8px' }, csv, rows.length > cap.length ? h('span', { class: 'small atc-muted', text: 'Showing the first ' + cap.length + '; use the filters or the CSV for the rest.' }) : null),
        h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', null,
          h('thead', null, h('tr', null, ['Company', 'Airports', 'Where we are', 'Live prices', 'Bookings', 'Backlink'].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
          h('tbody', null, cap.map(function (r) {
            var s = stage[r.stage] || [r.stage, 'grey', ''];
            var b = bl[r.backlink] || [r.backlink, 'grey'];
            return h('tr', null,
              h('td', null,
                r.url ? h('a', { href: r.url, target: '_blank', rel: 'noopener', text: r.name }) : h('strong', { text: r.name }),
                h('div', { class: 'small atc-muted', text: [r.location, r.email, r.id && !r.online ? 'profile offline' : '', r.id ? '' : 'no directory profile'].filter(Boolean).join(' · ') }),
                h('div', { class: 'small' }, r.party ? h('a', { href: C.base + 'providers/' + r.party + '/', 'data-go': 'providers/' + r.party, text: 'Provider page' }) : null, r.party && r.id ? ' · ' : null, r.id ? h('a', { href: r.edit, target: '_blank', rel: 'noopener', text: 'Edit profile' }) : null)),
              h('td', { class: 'small' }, r.airports.length ? r.airports.slice(0, 4).map(function (a) { return h('div', { text: a.label }); }) : h('span', { class: 'atc-muted', text: '–' }), r.airports.length > 4 ? h('div', { class: 'atc-muted', text: '+' + (r.airports.length - 4) + ' more' }) : null),
              h('td', null, h('span', { class: 'chip ' + s[1], title: s[2], text: s[0] }),
                h('div', { class: 'small atc-muted', text: [r.invited ? 'invited ' + r.invited : '', r.joined ? 'signed up ' + r.joined : '', r.party && !r.agreement ? 'agreement not accepted' : '', ''].filter(Boolean).join(' · ') }), r.claim ? h('div', { class: 'small' }, h('a', { href: C.base + 'providers/' + r.claim + '/', 'data-go': 'providers/' + r.claim, text: 'Claim waiting: check and approve →' })) : null),
              h('td', { text: r.prices ? String(r.prices) : '–' }),
              h('td', null, r.bookings ? h('strong', { text: String(r.bookings) }) : h('span', { class: 'atc-muted', text: '–' }), r.bookings ? h('div', { class: 'small atc-muted', text: r.completed + ' completed · last ' + r.last }) : null),
              h('td', null, h('span', { class: 'chip ' + b[1], text: b[0] }), r.bl_page && r.backlink === 'found' ? h('div', { class: 'small' }, h('a', { href: r.bl_page, target: '_blank', rel: 'noopener', text: 'Page ↗' })) : null, r.bl_check ? h('div', { class: 'small atc-muted', text: 'checked ' + r.bl_check }) : null));
          })))))]);
    }
    api('GET', '/directory/overview').then(function (d) {
      data = d;
      var seenA = {}, seenC = {};
      d.rows.forEach(function (r) { r.airports.forEach(function (a) { seenA[a.id] = a.label; }); if (r.country) seenC[r.country] = true; });
      add(air, h('option', { value: '', text: 'All airports' }));
      Object.keys(seenA).sort(function (x, y) { return seenA[x].localeCompare(seenA[y]); }).forEach(function (k) { add(air, h('option', { value: k, text: seenA[k] })); });
      add(ctry, h('option', { value: '', text: 'All countries' }));
      Object.keys(seenC).sort().forEach(function (k) { add(ctry, h('option', { value: k, text: k })); });
      draw();
    }).catch(function (e) { clear(list); add(list, h('p', { class: 'atc-muted', text: 'Could not load the directory.' })); fail(e); });
  }

  function viewCoverage() {
    clear(app);
    var st = { f: 'todo', q: '' };
    try { st.f = localStorage.getItem('atc_cov_f') || 'todo'; } catch (e) {}
    var data = null;
    var list = h('div', { class: 'cov-list' }, h('p', { class: 'atc-muted', text: 'Loading… (the first load takes a few seconds)' }));
    var sum = h('div', { class: 'stats cov-stats' });
    var pills = h('div', { class: 'pe-bar cov-pills' });
    var q = h('input', { type: 'search', placeholder: 'Airport, city or country', class: 'cov-q', oninput: function () { st.q = q.value.trim().toLowerCase(); draw(); } });
    var built = h('span', { class: 'small atc-muted' });
    var refresh = h('button', { class: 'btn', type: 'button', text: 'Refresh', onclick: function () { load(true); } });
    var stateTxt = { hub: ['Hub (city page)', 'blue'], no_airport: ['Not in our airports', 'red'], cant_sell: ['Can’t sell', 'red'], estimated: ['Estimated prices', 'orange'], sells: ['Sells', 'green'], parked: ['Parked', 'grey'] };
    var parkReasons = [['low_demand', 'Low demand'], ['covered', 'Covered by another airport'], ['private', 'Private aviation only']];
    var filters = [
      ['todo', 'To do', function (r) { return r.state === 'parked' ? false : r.state === 'hub' ? !!r.next : (r.state !== 'sells' || !r.page || r.page.status !== 'publish'); }, 'Everything that still needs work: airports that can’t sell yet, hubs with airports to finish, and selling airports without a published booking page. Parked airports are left out.'],
      ['wanted', 'Searched, can’t book', function (r) { return r.state !== 'sells' && r.people > 0; }, 'Real people searched for a ride at these airports in the last 30 days, but there is no provider price to book. Fix these first: find local companies and invite them.'],
      ['nothing', 'Searches that found nothing', function (r) { return r.none > 0; }, 'Searches on our site that showed no result at all (no vehicle for that place or date). The airport may sell, but not to the zone or hotel people asked for.'],
      ['cant_sell', 'Can’t sell', function (r) { return r.state === 'cant_sell'; }, 'Airports in our list where nothing can be booked: no live provider with prices and no estimated price.'],
      ['hub', 'Hubs', function (r) { return r.state === 'hub'; }, 'City pages with several airports (New York, Paris, London…). They sell through their airports; the colored codes show which ones can be booked.'],
      ['no_airport', 'Page but no airport', function (r) { return r.state === 'no_airport'; }, 'A booking page exists but its airport is not in our airport list, so the page can’t sell. Add the airport (Airports) and link it.'],
      ['estimated', 'Estimated only', function (r) { return r.state === 'estimated'; }, 'Bookable only at estimated prices (Local partner). Each booking becomes a price request to local companies; the goal is a real provider with their own prices.'],
      ['no_page', 'No booking page', function (r) { return r.state !== 'parked' && (!r.page || r.page.status !== 'publish'); }, 'Airports without a published booking page, so Google and travelers can’t land on them. Create or publish the page.'],
      ['sells', 'Sells', function (r) { return r.state === 'sells'; }, 'At least one live provider with prices: travelers can book here today.'],
      ['parked', 'Parked', function (r) { return r.state === 'parked'; }, 'Set aside on purpose (low demand, covered by another airport, or private aviation only). Not counted in To do.'],
      ['all', 'All', function () { return true; }, 'Every airport in our list, whatever its state.']
    ];
    add(app, [
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Coverage' }), h('p', { class: 'atc-muted', text: 'Every airport: do people want rides there, and can they book one? Ranked by our searches (last 30 days) mixed with Google searches. For each airport we look for at least 5 local companies with prices, add their directory profiles and invite them; estimated prices can go on with one.' }))),
      sum, h('div', { class: 'cov-tools' }, q, pills, h('div', { class: 'row-flat' }, built, refresh)), list
    ]);
    function n(x) { return x === null || x === undefined ? '–' : String(x); }
    function card(r) {
      var s = stateTxt[r.state];
      var vol = h('input', { type: 'number', min: 0, step: 10, value: r.volume === null ? '' : r.volume, placeholder: '–', class: 'cov-vol', 'aria-label': 'Google searches a month for ' + r.iata, onchange: function () {
        var k = r.key || r.iata, b = {}; b[k] = vol.value === '' ? null : parseInt(vol.value, 10);
        api('POST', '/coverage/volume', b).then(function () { r.volume = b[k]; toast('Saved. Refresh to re-rank.'); }).catch(fail);
      } });
      var pageEl = r.page
        ? h('a', { href: r.page.url, target: '_blank', rel: 'noopener', text: r.page.status === 'publish' ? 'Booking page ↗' : 'Booking page (draft) ↗' })
        : h('span', { class: 'atc-muted', text: 'No booking page' });
      var comp = r.companies + ' found · ' + r.priced + ' with prices' + (r.invited ? ' · ' + r.invited + ' invited' : '') + (r.joined ? ' · ' + r.joined + ' signed up' : '');
      return h('article', { class: 'cov-row card' },
        h('div', { class: 'cov-id' },
          r.id ? h('a', { class: 'cov-iata', href: C.base + 'content/' + r.id + '/', 'data-go': 'content/' + r.id, text: r.iata }) : h('span', { class: 'cov-iata', text: r.iata || (r.state === 'hub' ? 'HUB' : '?') }),
          h('div', null, h('strong', { text: r.city || r.name }), h('div', { class: 'small atc-muted', text: r.name + (r.country ? ' · ' + r.country : '') }))),
        h('div', { class: 'cov-state' }, h('span', { class: 'chip ' + s[1], text: s[0] }), r.bookings ? h('span', { class: 'chip green', text: r.bookings + ' booked' }) : null),
        h('dl', { class: 'cov-nums' },
          h('div', null, h('dt', { text: 'Our searchers' }), h('dd', { text: String(r.people) + (r.none ? ' · ' + r.none + ' found nothing' : '') })),
          h('div', null, h('dt', { text: 'Google / month' }), h('dd', null, vol)),
          r.state === 'hub'
            ? h('div', { class: 'cov-hub' }, h('dt', { text: 'Its airports (' + r.sellable + ' of ' + (r.airports || []).length + ' bookable)' }), h('dd', null, (r.airports || []).map(function (a) {
                var ok = a.state === 'sells' || a.state === 'estimated';
                return a.id ? h('a', { class: 'chip ' + (ok ? 'green' : 'red'), href: C.base + 'content/' + a.id + '/', 'data-go': 'content/' + a.id, text: a.iata }) : h('span', { class: 'chip ' + (ok ? 'green' : 'red'), text: a.iata });
              })))
            : h('div', null, h('dt', { text: 'Providers' }), h('dd', { text: r.sellable + ' selling' + (r.providers > r.sellable ? ' · ' + (r.providers - r.sellable) + ' not yet' : '') })),
          r.state === 'hub' ? null : h('div', null, h('dt', { text: 'Local companies' }), h('dd', { class: r.priced >= data.target ? '' : 'cov-low', text: comp }))),
        r.fails && r.fails.length ? h('div', { class: 'cov-fails' }, h('span', { class: 'small strong', text: 'Why searches found nothing (30 days):' }), h('ul', null, r.fails.map(function (f) {
          return h('li', null, h('strong', { text: f.n + ' × ' }), f.label + (f.reason === 'party' && f.pax ? ' (up to ' + f.pax + ' people)' : ''), f.dests.length ? h('div', { class: 'small atc-muted', text: f.dests.join(' · ') }) : null);
        }))) : null,
        r.unparked ? h('div', { class: 'cov-fails' }, h('strong', { class: 'small', text: r.unparked })) : null,
        r.parked ? h('div', { class: 'cov-parked' }, h('span', { class: 'small strong', text: 'Parked: ' + r.parked.label }), r.parked.note ? h('span', { class: 'small atc-muted', text: ' · ' + r.parked.note }) : null, h('span', { class: 'small atc-muted', text: ' · since ' + r.parked.at + (r.parked.reason === 'low_demand' ? '. It comes back by itself when someone searches it here or a provider adds zones. ' : '. It stays parked until you bring it back. ') }),
          h('button', { class: 'btn small', type: 'button', text: 'Bring it back', onclick: function (e) { var b = e.currentTarget; b.disabled = true; api('POST', '/coverage/park', { iata: r.iata, reason: '' }).then(function () { toast(r.iata + ' is back in the list.'); load(true); }).catch(function (x) { b.disabled = false; fail(x); }); } })) : null,
        h('div', { class: 'cov-next' }, r.next ? h('span', null, h('span', { class: 'small atc-muted', text: 'Next: ' }), h('strong', { text: r.next })) : h('span', { class: 'small atc-muted', text: 'Nothing to do' }), h('span', { class: 'cov-links' }, pageEl, r.id ? ' · ' : null, r.id ? h('a', { href: C.base + 'content/' + r.id + '/', 'data-go': 'content/' + r.id, text: 'Open in Content' }) : null, r.id && r.state !== 'sells' && r.state !== 'parked' ? parkCtl(r) : null)));
    }
    function parkCtl(r) {
      var sel = h('select', { class: 'cov-park', 'aria-label': 'Park ' + r.iata }, [h('option', { value: '', text: 'Park…' })].concat(parkReasons.map(function (p) { return h('option', { value: p[0], text: p[1] }); })));
      sel.addEventListener('change', function () {
        if (!sel.value) return;
        var note = sel.value === 'covered' ? (window.prompt('Covered by which airport? (e.g. DOH)') || '') : '';
        sel.disabled = true;
        api('POST', '/coverage/park', { iata: r.iata, reason: sel.value, note: note }).then(function () { toast(r.iata + ' parked.'); load(true); }).catch(function (x) { sel.disabled = false; sel.value = ''; fail(x); });
      });
      return h('span', null, ' · ', sel);
    }
    function draw() {
      if (!data) return;
      try { localStorage.setItem('atc_cov_f', st.f); } catch (e) {}
      clear(pills);
      var f = filters.filter(function (x) { return x[0] === st.f; })[0] || filters[0];
      filters.forEach(function (x) {
        var cnt = data.rows.filter(x[2]).length;
        add(pills, h('button', { type: 'button', class: 'pe-pill' + (st.f === x[0] ? ' on' : ''), 'aria-pressed': st.f === x[0] ? 'true' : 'false', text: x[1] + ' · ' + cnt, onclick: function () { st.f = x[0]; draw(); } }));
      });
      if (f[3]) add(pills, h('p', { class: 'small atc-muted cov-help', style: 'flex-basis:100%;margin:6px 2px 0', text: f[3] }));
      var rows = data.rows.filter(f[2]).filter(function (r) { return !st.q || (r.iata + ' ' + r.city + ' ' + r.name + ' ' + r.country).toLowerCase().indexOf(st.q) >= 0; });
      clear(list);
      var shown = rows.slice(0, 120);
      if (!shown.length) add(list, h('p', { class: 'atc-muted', text: 'No airports here.' }));
      shown.forEach(function (r) { add(list, card(r)); });
      if (rows.length > shown.length) add(list, h('p', { class: 'small atc-muted', text: 'Showing the first 120 of ' + rows.length + '. Search to find others.' }));
      if (st.f === 'wanted' || st.f === 'todo') {
        if (data.missing.length) add(list, h('section', { class: 'card pad' }, h('h2', { text: 'Searched, but not in our airports' }), h('p', { class: 'small atc-muted', text: 'People typed these in the last 30 days and we don’t have them yet. Add the airport here, set its 3-letter code in Airports, then research it.' }),
          h('ul', { class: 'cov-missing' }, data.missing.map(function (m) {
            var add = m.place ? h('button', { class: 'btn small', type: 'button', text: 'Add this airport', onclick: function () {
              add.disabled = true;
              api('POST', '/coverage/add-airport', { place: m.place }).then(function (a) { toast((a.is_new ? 'Added: ' : 'Already had it: ') + a.name + '. Set its 3-letter code in Airports.'); load(true); }).catch(function (x) { add.disabled = false; fail(x); });
            } }) : h('span', { class: 'small atc-muted', text: ' (not an airport)' });
            return h('li', null, h('strong', { text: m.name }), h('span', { class: 'small atc-muted', text: ' · ' + m.people + ' ' + (m.people === 1 ? 'person' : 'people') + ' ' }), add);
          }))));
      }
    }
    function load(fresh) {
      refresh.disabled = true;
      api('GET', '/coverage' + (fresh ? '?fresh=1' : '')).then(function (d) {
        data = d;
        var t = d.totals;
        clear(sum);
        add(sum, [
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Airports' }), h('span', { class: 'big', text: String(t.airports) })),
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Sell' }), h('span', { class: 'big', text: String(t.sells) })),
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Estimated only' }), h('span', { class: 'big', text: String(t.estimated) })),
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Can’t sell' }), h('span', { class: 'big', text: String(t.cant_sell + (t.no_airport || 0)) }), h('span', { class: 'small atc-muted', text: (t.hubs || 0) + ' hubs · ' + (t.no_airport || 0) + ' pages without an airport · ' + (t.parked || 0) + ' parked' })),
          h('div', { class: 'stat' }, h('span', { class: 'small atc-muted strong', text: 'Searched, can’t book' }), h('span', { class: 'big', text: String(t.wanted) }))
        ]);
        built.textContent = 'Updated ' + d.built.slice(11, 16) + ' UTC';
        draw();
      }).catch(fail).then(function () { refresh.disabled = false; });
    }
    load(false);
  }

  function viewProvider(id) {
    clear(app);
    add(app, h('p', { class: 'atc-muted', text: 'Loading…' }));
    api('GET', '/providers/' + id).then(function (d) {
      var p = d.provider;
      clear(app);

      var f = {
        name: h('input', { type: 'text', value: p.name }),
        legal_name: h('input', { type: 'text', value: p.legal_name || '' }),
        email: h('input', { type: 'email', value: p.email || '' }),
        booking_email: h('input', { type: 'email', value: p.booking_email || '', placeholder: 'same as Email' }),
        phone: h('input', { type: 'tel', value: p.phone || '' }),
        country: h('input', { type: 'text', value: p.country || '', maxlength: 2 }),
        languages: langPicker(p.languages),
        commission: h('input', { type: 'number', min: 0, max: 90, step: '0.5', value: p.commission_bp === null ? '' : p.commission_bp / 100, placeholder: String(state.boot.commission_bp / 100) }),
        min_notice: h('input', { type: 'number', min: 0, step: 1, value: p.min_notice_minutes === null ? '' : p.min_notice_minutes / 60, placeholder: '24' }),
        payout_method: h('select', null, ['manual', 'paypal', 'wise', 'bank', 'stripe'].map(function (m) { return h('option', { value: m, selected: p.payout_method === m, text: { manual: 'Manual', paypal: 'PayPal', wise: 'Wise', bank: 'Bank transfer', stripe: 'Stripe Connect' }[m] }); })),
        payout_currency: h('select', null, ['MXN', 'USD', 'EUR'].map(function (c) { return h('option', { value: c, selected: p.payout_currency === c, text: c }); })),
        status: h('select', null, ['pending', 'live', 'paused', 'suspended', 'closed', 'archived'].map(function (s) { return h('option', { value: s, selected: p.status === s, text: s.charAt(0).toUpperCase() + s.slice(1) }); }))
      };
      var saveBtn = h('button', { class: 'btn dark', type: 'submit', text: 'Save provider' });
      var form = h('form', { class: 'card pad', onsubmit: function (e) {
        e.preventDefault();
        saveBtn.disabled = true;
        api('PUT', '/providers/' + id, {
          name: f.name.value, legal_name: f.legal_name.value, email: f.email.value, booking_email: f.booking_email.value, phone: f.phone.value,
          country: f.country.value, languages: f.languages.value,
          commission_bp: f.commission.value === '' ? null : Math.round(parseFloat(f.commission.value) * 100),
          min_notice_minutes: f.min_notice.value === '' ? null : Math.round(parseFloat(f.min_notice.value) * 60),
          payout_method: f.payout_method.value, payout_currency: f.payout_currency.value, status: f.status.value
        }).then(function () { toast('Saved.'); viewProvider(id); }).catch(fail).then(function () { saveBtn.disabled = false; });
      } },
        h('h2', { text: 'Details' }),
        h('div', { class: 'grid3' },
          field('Name travelers see', f.name), field('Legal name', f.legal_name), field('Status', f.status, 'Live providers can be booked once they have live services with prices.'),
          field('Email', f.email), field('Emails for bookings', f.booking_email, 'Bookings, changes and reminders. Empty = Email.'), field('Phone / WhatsApp', f.phone), field('Country (2 letters)', f.country),
          field('Languages', f.languages), field('Commission %', f.commission, 'Empty = default ' + money(state.boot.commission_bp)), field('Minimum notice (hours)', f.min_notice, 'Empty = set per service'),
          field('Payout method', f.payout_method), field('Payout currency', f.payout_currency)),
        h('div', { class: 'atc-actions' }, saveBtn));

      function sec(key, el) { if (el) { el.id = 'pv-' + key; el.classList.add('pv-sec'); } return el; }
      var about = p.about ? h('section', { class: 'card pad' }, h('h2', { text: 'About the company (from sign-up)' }), h('p', { class: 'prewrap', text: p.about })) : null;
      var priceWrap = h('div', null, h('h2', { class: 'pe-title', text: 'Prices' }), h('div', { class: 'pe-root', id: 'atc-prices' }));
      var sections = [
        d.closure && d.closure.closure ? ['closure', 'Closure', closureCard(id, d.closure)] : null,
        ['summary', 'Summary', summaryCard(id, d)],
        ['directory', 'Directory', directoryCard(id)],
        ['about', 'About', about],
        ['documents', 'Documents', documentsCard(id, d)],
        ['notes', 'Our notes', teamNotesCard(id)],
        ['details', 'Details', form],
        ['prices', 'Prices', priceWrap],
        ['zones', 'Vehicles and zones', servicesCard(id, d)],
        ['vehicles', 'Vehicles and drivers', (state.provDrivers = d.drivers || [], vehiclesCard(id, d.vehicles))],
        ['fleet', 'Fleet', fleetCard(id, d.fleet || { counts: {} })],
        ['extras', 'Extras', h('section', { class: 'card pad' }, h('div', { class: 'row-flat' }, h('h2', { text: 'Extras' }), h('a', { class: 'btn', href: C.base + 'providers/' + id + '/extras/', 'data-go': 'providers/' + id + '/extras', text: 'Edit their extras' })))]
      ].concat(d.closure && !d.closure.closure ? [['closure', 'Close account', closureCard(id, d.closure)]] : []).filter(function (x) { return x && x[2]; });
      var links = {};
      var nav = h('nav', { class: 'pv-nav', 'aria-label': 'Sections' }, sections.map(function (x) {
        links[x[0]] = h('a', { href: '#pv-' + x[0], text: x[1], onclick: function (e) { e.preventDefault(); document.getElementById('pv-' + x[0]).scrollIntoView({ behavior: 'smooth', block: 'start' }); } });
        return links[x[0]];
      }));
      var topBtn = h('button', { class: 'pv-top', type: 'button', 'aria-label': 'Back to top', text: '↑ Top', onclick: function () { window.scrollTo({ top: 0, behavior: 'smooth' }); } });

      add(app, [
        h('a', { class: 'back', href: C.base + 'providers/', 'data-go': 'providers', text: '← Providers' }),
        h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: p.name }), h('p', { class: 'atc-muted', text: 'Provider since ' + (p.created_at || '').slice(0, 10) + (p.contact_name ? ' · ' + p.contact_name : '') })),
          h('div', { class: 'atc-actions' }, statusChip(p.status),
            h('a', { class: 'btn', href: '/portal/operations/?view_provider=' + id, target: '_blank', rel: 'noopener', text: 'Open their portal ↗' }),
            p.status !== 'live' ? h('button', { class: 'btn dark', type: 'button', onclick: function () {
              var notReady = ['company', 'vehicles', 'coverage', 'prices'].filter(function (k) { return d.steps[k] && d.steps[k].state !== 'done'; }).map(function (k) { return d.steps[k].name + ' (' + d.steps[k].label + ')'; });
              if (!confirm((notReady.length ? 'Not finished yet: ' + notReady.join(', ') + '.\n\n' : '') + 'Set ' + p.name + ' live? Their offered vehicle categories become bookable and they get an email.')) return;
              api('PUT', '/providers/' + id, { status: 'live' }).then(function () { toast('Live.'); viewProvider(id); }).catch(fail);
            }, text: p.status === 'paused' ? 'Turn back on' : 'Approve and set live' }) : null,
            p.status === 'live' ? h('button', { class: 'btn', type: 'button', onclick: function () {
              if (!confirm('Pause ' + p.name + '? They stop showing in search and get no new bookings. Rides already booked stay with them, their portal and directory profile keep working, and you can turn them back on any time.')) return;
              api('PUT', '/providers/' + id, { status: 'paused' }).then(function () { toast('Paused: no new bookings.'); viewProvider(id); }).catch(fail);
            }, text: 'Pause selling' }) : null,
            h('button', { class: 'btn', type: 'button', title: 'Email them every live price: what the traveler pays, what they get, passengers, bags and free waiting time', onclick: function (e) {
              if (!confirm('Email ' + p.name + ' their price sheet (every live price, what they get paid, passengers, bags and waiting time) and ask them to check it?')) return;
              e.target.disabled = true;
              api('POST', '/providers/' + id + '/price-sheet').then(function (r) { toast(r.sent ? 'Price sheet sent to ' + r.to + '.' : 'Could not send.', !r.sent); e.target.disabled = false; }).catch(function (x) { e.target.disabled = false; fail(x); });
            }, text: 'Email price sheet' }))),
        nav
      ].concat(sections.map(function (x) { return sec(x[0], x[2]); })).concat([topBtn]));

      // Highlight the section in view; show "Top" once scrolled down. Stops when the page changes.
      function onScroll() {
        if (!document.body.contains(nav)) { window.removeEventListener('scroll', onScroll); return; }
        topBtn.classList.toggle('show', window.scrollY > 500);
        var cur = sections[0][0];
        sections.forEach(function (x) { var el = document.getElementById('pv-' + x[0]); if (el && el.getBoundingClientRect().top < 120) cur = x[0]; });
        Object.keys(links).forEach(function (k) { links[k].classList.toggle('on', k === cur); });
      }
      window.addEventListener('scroll', onScroll, { passive: true });
      onScroll();
      window.ATCPrices.mount(document.getElementById('atc-prices'), { api: api, base: '/providers/' + id + '/prices', who: 'staff', toast: toast, fail: fail });
    }).catch(fail);
  }

  // First look at a provider: who, where, what they sell, and what is waiting on us or on them.
  function summaryCard(id, d) {
    var p = d.provider, pl = d.place || {}, keys = ['company', 'vehicles', 'coverage', 'prices', 'payout', 'agreement', 'directory', 'documents', 'approval'];
    var ap = function (aid) { var a = state.boot.airports.find(function (x) { return x.id == aid; }); return a ? (a.iata || a.name) : ''; };
    var byAp = {};
    d.services.forEach(function (x) { var k = ap(x.airport_id) || '?'; (byAp[k] = byAp[k] || { live: [], other: [] })[x.status === 'live' ? 'live' : 'other'].push(x.vehicle_type); });
    var docs = d.documents || [], waiting = docs.filter(function (x) { return x.status === 'pending'; }).length, okDocs = docs.filter(function (x) { return x.status === 'approved'; }).length;
    var pay = d.payout, fl = d.fleet || {};
    var linkTxt = { found: 'Links to us ✓', missing: 'No link to us', error: 'Their site did not answer', unchecked: 'Link not checked yet', no_site: 'No website', none: 'No directory profile' }[pl.link] || '';
    function tile(label, main, sub, tone) {
      return h('div', { class: 'pv-tile' + (tone ? ' ' + tone : '') }, h('span', { class: 'pv-l', text: label }), h('strong', { text: main || '—' }), sub ? h('span', { class: 'small atc-muted', text: sub }) : null);
    }
    var todo = [];
    if (waiting) todo.push(waiting + ' document' + (waiting > 1 ? 's' : '') + ' to check');
    if (p.status !== 'live' && ['company', 'vehicles', 'coverage', 'prices'].every(function (k) { return !d.steps[k] || d.steps[k].state === 'done'; })) todo.push('setup done: ready to approve');
    if (d.portal && d.portal.state === 'invited') todo.push('invited, has not chosen a password yet');
    var sell = Object.keys(byAp).map(function (k) { return k + ': ' + (byAp[k].live.length ? byAp[k].live.join(', ') : 'nothing live') + (byAp[k].other.length ? ' (+' + byAp[k].other.length + ' not live)' : ''); }).join(' · ');
    var priced = (d.prices || []).map(function (a) { return a.zones.length + ' zone' + (a.zones.length === 1 ? '' : 's') + ' at ' + a.iata; }).join(', ');
    return h('section', { class: 'card pad' },
      h('div', { class: 'row-flat' }, h('h2', { text: 'Summary' }), portalCell({ id: id, name: p.name, email: p.email, portal: d.portal }, function () { viewProvider(id); })),
      todo.length ? h('p', { class: 'pv-todo', text: 'Waiting: ' + todo.join(' · ') }) : null,
      (d.blocks || []).length ? h('p', { class: 'pv-todo', text: 'Blocked times: ' + d.blocks.map(function (b) { return b.from + ' → ' + b.to + ' (' + b.category + ')'; }).join(' · ') }) : null,
      h('div', { class: 'pv-grid' },
        tile('Contact', p.contact_name || p.email, [p.contact_name ? p.email : '', p.phone].filter(Boolean).join(' · ')),
        tile('Based in', [pl.city, pl.country || p.country].filter(Boolean).join(', '), p.home_airport_id ? 'Main airport ' + ap(p.home_airport_id) : 'No main airport set'),
        tile('Portal', d.portal && d.portal.state === 'active' ? 'Active' : d.portal && d.portal.state === 'invited' ? 'Invited' : 'Not invited', d.last_seen ? 'Last seen ' + d.last_seen + ' UTC' : 'Not seen yet'),
        tile('Sells', sell ? Object.keys(byAp).reduce(function (n, k) { return n + byAp[k].live.length; }, 0) + ' live vehicle categories' : 'Nothing yet', sell, sell ? '' : 'grey'),
        tile('Prices', priced ? 'Set' : 'Not set', priced, priced ? '' : 'grey'),
        tile('Fleet', fl.total ? fl.total + ' vehicles' : (fl.size ? fl.size + ' (sign-up)' : 'Not given'), fl.drivers ? fl.drivers + ' drivers' : ''),
        tile('Documents', docs.length ? okDocs + ' of ' + docs.length + ' approved' : 'None yet', waiting ? waiting + ' waiting for you' : '', waiting ? 'warn' : ''),
        tile('Payout', pay.set ? (pay.method === 'wise' ? 'Wise' : (pay.bank || 'Bank')) + ' · ' + pay.currency : 'Not given', pay.set ? (pay.method === 'wise' ? pay.email : 'ending ' + pay.last4) : ''),
        tile('Agreement', p.agreement_accepted_at ? 'Accepted' : 'Not yet', p.agreement_accepted_at ? p.agreement_version + ' · ' + p.agreement_accepted_at.slice(0, 10) : ''),
        tile('Directory', d.steps.directory ? d.steps.directory.label : '', linkTxt, pl.link === 'found' ? 'good' : ''),
        tile('Commission', p.commission_bp === null ? money(state.boot.commission_bp) + ' (default)' : money(p.commission_bp), p.languages ? 'Speaks ' + p.languages : '')),
      h('div', { class: 'ticks pv-steps' }, keys.map(function (k) {
        var st = d.steps[k];
        return st ? h('span', { class: 'chip ' + ({ done: 'green', waiting: 'orange', todo: 'grey' }[st.state]), text: st.name + ': ' + st.label }) : null;
      })));
  }

  // Our notes on a provider: what they told us (with a link to the email), for our team only.
  function teamNotesCard(partyId) {
    var card = h('section', { class: 'card pad' }, h('h2', { text: 'Our notes (team only)' }), h('p', { class: 'atc-muted', text: 'Loading…' }));
    var text = h('textarea', { rows: 3, placeholder: 'What they told us, or why we decided (the provider never sees this)' });
    var link = h('input', { type: 'url', placeholder: 'Link to the email (Gmail)' });
    var save = h('button', { class: 'btn', type: 'button', text: 'Add note', onclick: function () {
      save.disabled = true;
      api('POST', '/providers/' + partyId + '/notes', { text: text.value, link: link.value }).then(function (r) { text.value = ''; link.value = ''; toast('Note added.'); draw(r.notes); }).catch(fail).then(function () { save.disabled = false; });
    } });
    function draw(notes) {
      clear(card);
      add(card, [h('h2', { text: 'Our notes (team only)' }),
        h('p', { class: 'small atc-muted', text: 'Evidence and context for us: what the provider explained, why we accepted a document, with a link to the email. Never shown to the provider.' }),
        notes.length ? h('ol', { class: 'timeline' }, notes.map(function (n) {
          return h('li', null, h('span', { class: 'atc-muted small strong', text: n.when + ' · ' + n.who + (n.document ? ' · document #' + n.document : '') }),
            h('span', { class: 'prewrap', text: n.text }), n.link ? h('a', { class: 'small', href: n.link, target: '_blank', rel: 'noopener', text: 'Open the email ↗' }) : null);
        })) : h('p', { class: 'atc-muted', text: 'No notes yet.' }),
        h('label', { class: 'field' }, h('span', { text: 'New note' }), text), h('label', { class: 'field' }, h('span', { text: 'Email link' }), link), h('div', { class: 'atc-actions' }, save)]);
    }
    api('GET', '/providers/' + partyId + '/notes').then(function (r) { draw(r.notes); }).catch(function () { draw([]); });
    return card;
  }

  function documentsCard(partyId, d) {
    var card = h('section', { class: 'card pad' + (d.documents.some(function (x) { return x.status === 'pending'; }) ? ' warn' : '') }, h('h2', { text: 'Documents' }));
    if (!d.documents.length) { add(card, h('p', { class: 'atc-muted', text: 'Nothing uploaded yet.' })); return card; }
    d.documents.forEach(function (doc) {
      var name = (d.doc_types[doc.type] || [doc.type])[0];
      var note = h('input', { type: 'text', placeholder: 'Reason, if not accepted' });
      function review(status) {
        if (status === 'rejected' && !note.value.trim()) { note.focus(); toast('Say why, so the provider knows what to send.', true); return; }
        // Update this row in place (no reload), so Noel stays where he is and can approve the next file.
        api('POST', '/documents/' + doc.id + '/review', { status: status, note: note.value }).then(function () {
          toast(status === 'approved' ? 'Approved.' : 'Asked for a new one.');
          doc.status = status;
          chip.className = 'chip ' + (status === 'approved' ? 'green' : 'red');
          chip.textContent = status;
          pend.forEach(function (el) { if (el && el.parentNode) el.parentNode.removeChild(el); });
          if (!d.documents.some(function (x) { return x.status === 'pending'; })) card.classList.remove('warn');
        }).catch(fail);
      }
      var chip = h('span', { class: 'chip ' + ({ approved: 'green', rejected: 'red', pending: 'orange' }[doc.status] || 'grey'), text: doc.status });
      var pend = doc.status === 'pending' ? [
        h('button', { class: 'btn dark', type: 'button', onclick: function () { review('approved'); }, text: 'Approve' }),
        note,
        h('button', { class: 'btn danger', type: 'button', onclick: function () { review('rejected'); }, text: 'Ask for a new one' })
      ] : [];
      add(card, h('div', { class: 'row' },
        h('div', null, h('div', { class: 'strong', text: name }),
          h('div', { class: 'atc-muted small' }, h('a', { href: '/control/document/' + doc.id + '/', target: '_blank', rel: 'noopener', text: doc.original_name }), ' · ', h('a', { href: doc.url, target: '_blank', rel: 'noopener', text: 'file' }),
            ' · sent ' + doc.created_at.slice(0, 10) + (doc.expires_on ? ' · expires ' + doc.expires_on : '') + (doc.note ? ' · ' + doc.note : ''))),
        h('div', { class: 'atc-actions' },
          chip,
          pend,
          h('button', { class: 'link danger', type: 'button', text: 'Delete', title: 'Delete the file for good (no email to the provider)', onclick: function () {
            if (!window.confirm('Delete ' + doc.original_name + ' for good? The file is removed from the server and the provider is not told.')) return;
            api('DELETE', '/documents/' + doc.id).then(function () { toast('Deleted.'); viewProvider(partyId); }).catch(fail);
          } }))));
    });
    return card;
  }

  // The provider's own airports (main airport + where they sell), never another airport's zones by default.
  function servicesCard(partyId, d) {
    var p = d.provider, mine = [];
    function addAp(aid) { aid = parseInt(aid, 10); if (aid && mine.indexOf(aid) === -1) mine.push(aid); }
    addAp(p.home_airport_id);
    d.services.forEach(function (x) { addAp(x.airport_id); });
    var outer = h('section', { class: 'card pad' });
    var label = function (a) { return a ? (a.iata ? a.iata + ' · ' : '') + a.name + (a.city ? ', ' + a.city : '') : ''; };
    var others = state.boot.airports.filter(function (a) { return mine.indexOf(parseInt(a.id, 10)) === -1; });
    var sel = h('select', { 'aria-label': 'Airport' },
      mine.map(function (aid) { var a = state.boot.airports.find(function (x) { return x.id == aid; }); return h('option', { value: aid, text: a ? label(a) : 'Airport ' + aid }); }),
      others.length ? h('optgroup', { label: 'Add another airport' }, others.map(function (a) { return h('option', { value: a.id, text: label(a) }); })) : null);
    var inner = h('div');
    add(outer, [h('div', { class: 'row-flat' }, h('h2', { text: 'Vehicles and zones' }), sel), inner]);
    function draw() {
      clear(inner); add(inner, h('p', { class: 'atc-muted', text: 'Loading…' }));
      var aid = parseInt(sel.value, 10);
      api('GET', '/zones?airport_id=' + aid + '&party_id=' + partyId).then(function (zones) {
        clear(inner);
        add(inner, servicesBody(partyId, aid, d.services.filter(function (x) { return parseInt(x.airport_id, 10) === aid; }), zones));
      }).catch(fail);
    }
    sel.addEventListener('change', draw);
    if (!mine.length && state.airportId) sel.value = state.airportId;
    draw();
    return outer;
  }

  function servicesBody(partyId, airportId, services, zones) {
    var airport = state.boot.airports.find(function (a) { return a.id == airportId; });
    var card = h('div', null,
      h('p', { class: 'atc-muted', text: 'At ' + (airport ? (airport.iata || airport.name) : 'this airport') + ': tick each vehicle category this provider sells, then the zones it covers.' }));
    if (!zones.length) add(card, h('p', { class: 'chip orange', text: 'This airport has no zones yet. Draw them in Zones and hotels.' }));

    state.boot.vehicle_types.forEach(function (t) {
      var s = services.find(function (x) { return x.vehicle_type_id == t.id; });
      var offered = h('input', { type: 'checkbox', checked: !!s && s.status !== 'paused' });
      var status = h('select', null, ['draft', 'live', 'paused'].map(function (v) { return h('option', { value: v, selected: (s ? s.status : 'draft') === v, text: v.charAt(0).toUpperCase() + v.slice(1) }); }));
      var pax = h('input', { type: 'number', min: 1, max: 60, value: s ? s.max_passengers : t.max_passengers });
      var bags = h('input', { type: 'number', min: 0, max: 60, value: s ? s.max_bags : t.max_bags });
      var carry = h('input', { type: 'number', min: 0, max: 60, placeholder: '= passengers', value: s && s.max_carry_ons !== null && s.max_carry_ons !== undefined ? s.max_carry_ons : '' });
      var wait = h('input', { type: 'number', min: 0, max: 1440, title: '1440 = no waiting-time limit', value: s ? s.free_wait_minutes : 60 });
      var notice = h('input', { type: 'number', min: 0, step: '0.5', value: s ? s.min_notice_minutes / 60 : 24 });
      var zoneBoxes = zones.map(function (z) {
        var cb = h('input', { type: 'checkbox', value: z.id, checked: !!s && s.zone_ids.indexOf(z.id) !== -1 });
        return h('label', { class: 'tick' }, cb, z.name + (z.own ? ' (drawn by them)' : ''));
      });
      var body = h('div', { class: 'svc-body' + (offered.checked ? '' : ' hidden') },
        h('div', { class: 'grid6' },
          field('Status', status), field('Max passengers', pax), field('Max suitcases', bags), field('Max carry-ons', carry), field('Free waiting (min)', wait), field('Min notice (hours)', notice)),
        h('p', { class: 'label', text: 'Zones served' }),
        h('div', { class: 'ticks' }, zoneBoxes,
          zones.length ? h('button', { class: 'link', type: 'button', onclick: function () { zoneBoxes.forEach(function (l) { l.firstChild.checked = true; }); }, text: 'All' }) : null),
        h('div', { class: 'atc-actions' }, h('button', { class: 'btn dark', type: 'button', onclick: save, text: 'Save ' + t.name })));
      offered.addEventListener('change', function () {
        body.classList.toggle('hidden', !offered.checked);
        if (!offered.checked && s) { status.value = 'paused'; save(); }
      });
      function save() {
        api('POST', '/providers/' + partyId + '/services', {
          airport_id: airportId, vehicle_type_id: t.id, status: offered.checked ? status.value : 'paused',
          max_passengers: pax.value, max_bags: bags.value, max_carry_ons: carry.value, free_wait_minutes: wait.value,
          min_notice_minutes: Math.round(parseFloat(notice.value || '0') * 60),
          zone_ids: zoneBoxes.filter(function (l) { return l.firstChild.checked; }).map(function (l) { return parseInt(l.firstChild.value, 10); })
        }).then(function () { toast(t.name + ' saved.'); }).catch(fail);
      }
      add(card, h('div', { class: 'svc' },
        h('label', { class: 'svc-head' }, offered, h('strong', { text: t.name }), h('span', { class: 'atc-muted', text: 'up to ' + t.max_passengers + ' passengers · ' + t.max_bags + ' bags' })),
        body));
    });
    return card;
  }

  function vehiclesCard(partyId, vehicles) {
    var tbody = h('tbody');
    var types = state.boot.vehicle_types;
    vehicles.forEach(function (v) {
      add(tbody, h('tr', null,
        h('td', { class: 'strong', text: v.make_model + (v.year ? ' ' + v.year : '') }),
        h('td', { text: v.vehicle_type }), h('td', { text: v.plate || '' }), h('td', { text: v.seats || '' }), h('td', { text: v.insurance_until || '' }),
        h('td', null, h('button', { class: 'link', type: 'button', style: 'margin-right:12px', onclick: function () { edit(v); }, text: 'Edit' }), h('button', { class: 'link danger', type: 'button', onclick: function () {
          if (!confirm('Remove this vehicle?')) return;
          api('DELETE', '/providers/' + partyId + '/vehicles/' + v.id).then(function () { toast('Removed.'); viewProvider(partyId); }).catch(fail);
        }, text: 'Remove' }))));
    });
    if (!vehicles.length) add(tbody, h('tr', null, h('td', { colspan: 6, class: 'atc-muted', text: 'No vehicles yet.' })));

    var f = {
      model: h('input', { type: 'text', placeholder: 'Toyota Sienna' }),
      year: h('input', { type: 'number', min: 1990, max: 2100, placeholder: '2024' }),
      type: h('select', null, types.map(function (t) { return h('option', { value: t.id, text: t.name }); })),
      plate: h('input', { type: 'text' }),
      seats: h('input', { type: 'number', min: 1, max: 60 }),
      ins: h('input', { type: 'date' })
    };
    var editing = 0;
    var submit = h('button', { class: 'btn dark', type: 'submit', text: 'Add vehicle' });
    var formLabel = h('p', { class: 'label', text: 'Add a vehicle' });
    function edit(v) {
      editing = v.id; f.model.value = v.make_model || ''; f.year.value = v.year || ''; f.type.value = v.vehicle_type_id; f.plate.value = v.plate || ''; f.seats.value = v.seats || ''; f.ins.value = v.insurance_until || '';
      submit.textContent = 'Save vehicle'; formLabel.textContent = 'Edit ' + (v.make_model || 'vehicle'); formLabel.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    var form = h('form', { class: 'grid6', onsubmit: function (e) {
      e.preventDefault();
      var body = { make_model: f.model.value, year: f.year.value, vehicle_type_id: f.type.value, plate: f.plate.value, seats: f.seats.value || null, insurance_until: f.ins.value };
      (editing ? api('PUT', '/providers/' + partyId + '/vehicles/' + editing, body) : api('POST', '/providers/' + partyId + '/vehicles', body))
        .then(function () { toast(editing ? 'Vehicle saved.' : 'Vehicle added.'); viewProvider(partyId); }).catch(fail);
    } },
      field('Unit, or make and model', f.model), field('Year', f.year), field('Category', f.type), field('Plate', f.plate), field('Seats', f.seats), field('Insurance until', f.ins),
      h('div', { class: 'atc-actions' }, submit));

    return h('div', null, h('section', { class: 'card pad' },
      h('h2', { text: 'Vehicles' }),
      h('div', { class: 'scroll' }, h('table', null,
        h('thead', null, h('tr', null, ['Vehicle', 'Category', 'Plate', 'Seats', 'Insurance until', ''].map(function (t) { return h('th', { scope: 'col', text: t }); }))),
        tbody)),
      formLabel, form), driversCard(partyId, state.provDrivers || []));
  }

  // The provider's drivers (as used in Operations): change a name or phone, remove one, add one.
  function driversCard(partyId, drivers) {
    var tbody = h('tbody');
    drivers.forEach(function (d) {
      var n = h('input', { type: 'text', value: d.name, 'aria-label': 'Name' });
      var p = h('input', { type: 'tel', value: d.phone || '', 'aria-label': 'Phone' });
      var l = h('input', { type: 'text', value: d.languages || '', 'aria-label': 'Languages' });
      add(tbody, h('tr', null, h('td', null, n), h('td', null, p), h('td', null, l),
        h('td', null, h('button', { class: 'link', type: 'button', style: 'margin-right:12px', text: 'Save', onclick: function () {
          api('PUT', '/providers/' + partyId + '/drivers/' + d.id, { name: n.value, phone: p.value, languages: l.value }).then(function () { toast('Driver saved.'); }).catch(fail);
        } }), h('button', { class: 'link danger', type: 'button', text: 'Remove', onclick: function () {
          if (!confirm('Remove ' + d.name + '? Rides already given to this driver keep the name.')) return;
          api('PUT', '/providers/' + partyId + '/drivers/' + d.id, { remove: 1 }).then(function () { toast('Removed.'); viewProvider(partyId); }).catch(fail);
        } }))));
    });
    if (!drivers.length) add(tbody, h('tr', null, h('td', { colspan: 4, class: 'atc-muted', text: 'No drivers yet.' })));
    var an = h('input', { type: 'text', placeholder: 'Name' }), ap = h('input', { type: 'tel', placeholder: 'Phone with WhatsApp' }), al = h('input', { type: 'text', placeholder: 'English, Spanish' });
    var form = h('form', { class: 'grid6', onsubmit: function (e) {
      e.preventDefault();
      api('POST', '/providers/' + partyId + '/drivers', { name: an.value, phone: ap.value, languages: al.value }).then(function () { toast('Driver added.'); viewProvider(partyId); }).catch(fail);
    } }, field('Name', an), field('Phone', ap), field('Languages', al), h('div', { class: 'atc-actions' }, h('button', { class: 'btn dark', type: 'submit', text: 'Add driver' })));
    return h('section', { class: 'card pad', style: 'margin-top:16px' }, h('h2', { text: 'Drivers (' + drivers.length + ')' }),
      h('div', { class: 'scroll' }, h('table', null, h('thead', null, h('tr', null, ['Name', 'Phone', 'Languages', ''].map(function (t) { return h('th', { scope: 'col', text: t }); }))), tbody)),
      h('p', { class: 'label', text: 'Add a driver' }), form);
  }

  /* ---------- Provider onboarding: everyone at a glance ---------- */

  function viewOnboarding() {
    clear(app);
    var KEYS = [['company', 'Company'], ['vehicles', 'Vehicles'], ['coverage', 'Zones'], ['prices', 'Prices'], ['agreement', 'Agreement'], ['payout', 'Payout'], ['documents', 'Docs'], ['directory', 'Profile']];
    var GROUPS = { live: 'A · live', applied: 'C · applied', former: 'B · former' };
    var all = [], onlyDone = false;
    var tiles = h('div', { class: 'ob-tiles' });
    var tbody = h('tbody');
    var search = h('input', { type: 'search', placeholder: 'Find a provider', 'aria-label': 'Find a provider' });
    var grp = h('select', { 'aria-label': 'Group' }, [['', 'All groups'], ['live', GROUPS.live], ['applied', GROUPS.applied], ['former', GROUPS.former]].map(function (o) { return h('option', { value: o[0], text: o[1] }); }));
    var por = h('select', { 'aria-label': 'Portal' }, [['', 'Any portal state'], ['not_invited', 'Not invited'], ['invited', 'Invited, no password yet'], ['active', 'Chose a password']].map(function (o) { return h('option', { value: o[0], text: o[1] }); }));
    var stuck = h('select', { 'aria-label': 'Step not done' }, [h('option', { value: '', text: 'Any step' })].concat(KEYS.map(function (k) { return h('option', { value: k[0], text: k[1] + ' not done' }); })));
    var count = h('span', { class: 'atc-muted' });
    add(app, [
      h('a', { class: 'back', href: C.base + 'providers/', 'data-go': 'providers', text: '← Providers' }),
      h('div', { class: 'atc-head' }, h('div', null, h('h1', { text: 'Provider onboarding' }),
        h('p', { class: 'atc-muted', text: 'Who got the invitation, who chose a password, and how far each provider is in their setup. Green = done, orange = waiting for us, grey = to do.' }))),
      tiles,
      h('div', { class: 'atc-actions' }, search, grp, por, stuck, count),
      h('section', { class: 'card' }, h('div', { class: 'scroll' }, h('table', { class: 'ob-table' },
        h('thead', null, h('tr', null, ['Provider', 'Group', 'Portal', 'Last seen'].concat(KEYS.map(function (k) { return k[1]; })).concat(['Fleet', '']).map(function (t) { return h('th', { scope: 'col', text: t }); }))),
        tbody)))
    ]);
    function done(p) { return KEYS.every(function (k) { return p.steps[k[0]] && p.steps[k[0]].state === 'done'; }); }
    function tile(n, label, onclick) { return h('button', { type: 'button', class: 'ob-tile', onclick: onclick }, h('strong', { text: String(n) }), h('span', { text: label })); }
    function setF(g, p, s, d) { grp.value = g; por.value = p; stuck.value = s; onlyDone = !!d; render(); }
    function paintTiles() {
      clear(tiles);
      var inv = all.filter(function (p) { return p.portal.state !== 'not_invited'; }).length;
      var act = all.filter(function (p) { return p.portal.state === 'active'; }).length;
      var wait = all.filter(function (p) { return p.portal.state === 'invited'; }).length;
      var full = all.filter(done).length;
      var liveN = all.filter(function (p) { return p.status === 'live'; }).length;
      add(tiles, [tile(all.length, 'providers', function () { setF('', '', ''); }), tile(inv, 'invited', function () { setF('', '', ''); }),
        tile(wait, 'no password yet', function () { setF('', 'invited', ''); }), tile(act, 'chose a password', function () { setF('', 'active', ''); }),
        tile(full, 'all steps done', function () { setF('', '', '', true); }), tile(liveN, 'live', function () { setF('live', '', ''); })]);
    }
    function portalText(p) {
      var s = p.portal;
      if (s.state === 'active') return h('span', { class: 'chip green', text: 'Password ' + (s.active_since || '') });
      if (s.state === 'invited') return h('span', { class: 'chip orange', text: 'Invited ' + String(s.invited_at || '').slice(5, 10) + (s.invite_count > 1 ? ' ×' + s.invite_count : '') });
      return h('span', { class: 'chip grey', text: p.email ? 'Not invited' : 'No email' });
    }
    function render() {
      clear(tbody);
      var q = search.value.trim().toLowerCase();
      var rows = all.filter(function (p) {
        if (q && (p.name + ' ' + p.email + ' ' + p.airport).toLowerCase().indexOf(q) === -1) return false;
        if (grp.value && p.group !== grp.value) return false;
        if (por.value && p.portal.state !== por.value) return false;
        if (stuck.value && p.steps[stuck.value] && p.steps[stuck.value].state === 'done') return false;
        if (onlyDone && !done(p)) return false;
        return true;
      });
      count.textContent = rows.length + ' of ' + all.length;
      rows.forEach(function (p) {
        var re = p.portal.state === 'invited' ? h('button', { type: 'button', class: 'link', text: 'Re-invite', onclick: function (e) {
          if (!confirm('Send ' + p.name + ' a new invitation email?')) return;
          e.target.disabled = true;
          api('POST', '/providers/' + p.id + '/invite').then(function () { toast('Invitation sent.'); load(); }).catch(function (x) { e.target.disabled = false; fail(x); });
        } }) : null;
        add(tbody, h('tr', null,
          h('td', null, h('a', { class: 'strong', href: C.base + 'providers/' + p.id + '/', 'data-go': 'providers/' + p.id, text: p.name }), h('div', { class: 'small atc-muted', text: [p.airport, p.country, p.status].filter(Boolean).join(' · ') })),
          h('td', { class: 'small', text: GROUPS[p.group] || p.group }),
          h('td', null, portalText(p)),
          h('td', { class: 'small atc-muted', text: p.last_seen ? p.last_seen.slice(5) : '' }),
          KEYS.map(function (k) { var st = p.steps[k[0]] || { state: 'todo', label: '' }; return h('td', { class: 'ob-c' }, h('span', { class: 'ob-dot ' + st.state, title: k[1] + ': ' + st.label, 'aria-label': k[1] + ': ' + st.label })); }),
          h('td', { class: 'small', text: p.fleet ? String(p.fleet) : '' }),
          h('td', null, re)));
      });
      if (!rows.length) add(tbody, h('tr', null, h('td', { colspan: 14, class: 'atc-muted', text: 'No provider matches.' })));
    }
    function load() {
      count.textContent = 'Loading…';
      api('GET', '/providers/onboarding').then(function (r) { all = r.rows; paintTiles(); render(); }).catch(fail);
    }
    search.addEventListener('input', render);
    [grp, por, stuck].forEach(function (x) { x.addEventListener('change', function () { onlyDone = false; render(); }); });
    load();
  }

  // Fleet inventory: our team only, never on the directory. The provider fills it on their Vehicles page (optional).
  function fleetCard(partyId, fl) {
    var ins = {};
    var grid = h('div', { class: 'grid6' }, state.boot.vehicle_types.map(function (t) {
      ins[t.id] = h('input', { type: 'number', min: 0, max: 9999, placeholder: '0', value: (fl.counts && fl.counts[t.id]) || '' });
      return field(t.name, ins[t.id]);
    }));
    var drivers = h('input', { type: 'number', min: 0, max: 9999, value: fl.drivers === null || fl.drivers === undefined ? '' : fl.drivers });
    var notes = h('textarea', { rows: 2, maxlength: 2000, value: fl.notes || '', placeholder: 'What they told you on the phone, big events they handled…' });
    var btn = h('button', { class: 'btn dark', type: 'button', text: 'Save fleet', onclick: function () {
      var counts = {}; Object.keys(ins).forEach(function (k) { if (ins[k].value) counts[k] = ins[k].value; });
      btn.disabled = true;
      api('PUT', '/providers/' + partyId + '/fleet', { counts: counts, drivers: drivers.value, notes: notes.value }).then(function () { toast('Fleet saved.'); viewProvider(partyId); }).catch(function (e) { btn.disabled = false; fail(e); });
    } });
    var info = [fl.total ? fl.total + ' vehicles' : 'No counts yet', fl.size ? 'said ' + fl.size + ' at sign-up' : '', fl.updated_at ? 'updated ' + fl.updated_at.slice(0, 10) : ''].filter(Boolean).join(' · ');
    return h('section', { class: 'card pad' },
      h('div', { class: 'row-flat' }, h('h2', { text: 'Fleet inventory' }), h('span', { class: 'chip grey', text: 'Team only' })),
      h('p', { class: 'small atc-muted', text: info + '. Vehicles they own in each category, all airports together. Not shown on the directory.' }),
      grid, h('div', { class: 'grid3' }, field('Drivers', drivers)), field('Team notes', notes),
      h('div', { class: 'atc-actions' }, btn));
  }

  /* ---------- start ---------- */

  api('GET', '/bootstrap').then(function (boot) {
    state.boot = boot;
    var cun = boot.airports.find(function (a) { return a.iata === 'CUN'; }) || boot.airports[0];
    state.airportId = cun ? parseInt(cun.id, 10) : null;
    if (!state.airportId) { clear(app); add(app, h('p', { text: 'No airport set up yet.' })); return; }
    route();
  }).catch(function (e) {
    clear(app);
    add(app, h('p', { class: 'chip red', text: 'Could not load the control panel: ' + e.message }));
  });
})();
