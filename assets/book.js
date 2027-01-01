/* ATCOM Booking Engine · traveler search box, results page and trip map. */
(function () {
  'use strict';
  var C = window.ATCBook || {};

  /* ---------- Google Maps (Website key) ---------- */
  var mapsReady;
  function loadMaps() {
    if (mapsReady) return mapsReady;
    mapsReady = new Promise(function (resolve, reject) {
      if (!C.mapsKey) { reject(new Error('nokey')); return; }
      if (window.google && google.maps && google.maps.importLibrary) { resolve(); return; }
      window.abMapsReady = function () { resolve(); };
      var s = document.createElement('script');
      s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(C.mapsKey) + '&v=weekly&loading=async&callback=abMapsReady';
      s.async = true;
      s.onerror = function () { reject(new Error('maps')); };
      document.head.appendChild(s);
    });
    return mapsReady;
  }

  /* ---------- A small accessible suggestion list ---------- */
  function suggest(input, list, fetcher, onPick) {
    var items = [], active = -1, timer, seq = 0;
    function close() { list.hidden = true; list.textContent = ''; items = []; active = -1; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); }
    function mark(i) {
      var opts = list.querySelectorAll('[role=option]');
      if (!opts.length) return;
      active = (i + opts.length) % opts.length;
      for (var k = 0; k < opts.length; k++) opts[k].classList.toggle('is-active', k === active);
      input.setAttribute('aria-activedescendant', opts[active].id);
    }
    function show(rows, note) {
      list.textContent = ''; items = rows; active = -1;
      rows.forEach(function (r, i) {
        var li = document.createElement('li');
        li.id = list.id + '-' + i; li.setAttribute('role', 'option');
        var b = document.createElement('strong'); b.textContent = r.label; li.appendChild(b);
        if (r.sub) { var s = document.createElement('small'); s.textContent = r.sub; li.appendChild(s); }
        li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(i); });
        list.appendChild(li);
      });
      if (note) { var n = document.createElement('li'); n.className = 'ab-note'; n.textContent = note; list.appendChild(n); }
      list.hidden = !rows.length && !note;
      input.setAttribute('aria-expanded', list.hidden ? 'false' : 'true');
    }
    function pick(i) { var r = items[i]; if (!r) return; close(); onPick(r); }
    input.addEventListener('input', function () {
      clearTimeout(timer);
      var v = input.value.trim(), my = ++seq;
      if (v.length < 2) { close(); return; }
      timer = setTimeout(function () {
        fetcher(v).then(function (res) { if (my === seq) show(res.rows, res.note); }).catch(function () { if (my === seq) close(); });
      }, 220);
    });
    input.addEventListener('keydown', function (e) {
      if (list.hidden) return;
      if (e.key === 'ArrowDown') { e.preventDefault(); mark(active + 1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); mark(active - 1); }
      else if (e.key === 'Enter' && active > -1) { e.preventDefault(); pick(active); }
      else if (e.key === 'Escape') { close(); }
    });
    input.addEventListener('blur', function () { setTimeout(close, 150); });
  }

  /* ---------- Search box ---------- */
  function initBox(form) {
    var trip = form.querySelector('input[name=trip]');
    var ret = form.querySelector('.ab-return');
    var retInput = ret ? ret.querySelector('input') : null;
    // Swap: airport → hotel, or hotel → airport (one way only; a round trip starts at the airport).
    var dirIn = form.querySelector('input[name=dir]');
    var swapBtn = form.querySelector('[data-ab-swap]');
    function setDir(rev) {
      var af = form.querySelector('[data-ab-airportfield]'), pf = form.querySelector('[data-ab-placefield]');
      if ((dirIn.value === 'to_airport') === rev) return;
      dirIn.value = rev ? 'to_airport' : '';
      var row = af.parentNode;
      if (rev) { row.insertBefore(pf, af); row.insertBefore(swapBtn, af); }
      else { row.insertBefore(af, pf); row.insertBefore(swapBtn, pf); }
      form.querySelector('[data-ab-airportlabel]').textContent = rev ? 'To' : 'From';
      form.querySelector('[data-ab-placelabel]').textContent = rev ? 'From' : 'To';
      form.querySelector('[data-ab-datelabel]').textContent = rev ? 'Pickup date' : 'Landing date';
      form.querySelector('[data-ab-timelabel]').textContent = rev ? 'Pickup time' : 'Landing time';
      swapBtn.setAttribute('aria-label', 'Swap: ' + (rev ? 'from the airport to a hotel' : 'from a hotel to the airport'));
      if (rev && trip.value === 'round_trip') form.querySelector('[data-trip=one_way]').click();
    }
    if (swapBtn) swapBtn.addEventListener('click', function () {
      setDir(dirIn.value !== 'to_airport');
      swapBtn.classList.remove('is-spin'); void swapBtn.offsetWidth; swapBtn.classList.add('is-spin');
    });
    form.querySelectorAll('[data-trip]').forEach(function (b) {
      b.addEventListener('click', function () {
        if (b.getAttribute('data-trip') === 'round_trip' && dirIn && dirIn.value === 'to_airport') setDir(false);
        trip.value = b.getAttribute('data-trip');
        form.querySelectorAll('[data-trip]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        var round = trip.value === 'round_trip';
        if (ret) ret.hidden = !round;
        if (retInput) { retInput.disabled = !round; retInput.required = round; }
      });
    });

    // Airport: only airports we serve.
    var from = form.querySelector('[data-ab-airport]');
    var fromCode = form.querySelector('input[name=airport]');
    var center = (form.getAttribute('data-center') || '').split(',');
    if (center.length !== 2 || center[0] === '' || isNaN(+center[0])) center = [];
    var RADIUS_KM = 600; // How far from the airport hotels and addresses are suggested.
    suggest(from, from.parentNode.querySelector('.ab-list'), function (v) {
      return fetch(C.airports + (C.airports.indexOf('?') > -1 ? '&' : '?') + 'local=1&q=' + encodeURIComponent(v)).then(function (r) { return r.json(); }).then(function (d) {
        // Airports we don't have yet come from Google: the traveler can still ask for a price.
        return { rows: (d.results || []).map(function (a) { return { label: a.label, sub: a.new ? (a.sub ? a.sub + ' · ' : '') + 'New airport: we’ll find you a driver' : a.sub, id: a.id, iata: a.iata, lat: a.lat, lng: a.lng, cc: a.cc, place: a.new ? a.place_id : '' }; }), note: (d.results || []).length ? '' : 'Type the airport name or city.' };
      });
    }, function (a) {
      from.value = a.label; fromCode.value = a.place ? 'g:' + a.place + '~' + a.label : (a.iata || a.id); from.setCustomValidity('');
      // Hotels and addresses are then looked up around this airport only.
      center = a.lat !== null && a.lat !== undefined ? [a.lat, a.lng] : [];
      to.value = ''; lat.value = ''; lng.value = ''; pid.value = '';
    });
    // Typing again clears any old warning; the results page finds a typed airport anyway.
    from.addEventListener('input', function () { fromCode.value = ''; center = []; from.setCustomValidity(''); });

    // An airport typed (or filled in by the browser) but not picked: take our best match for it.
    function airportCenter() {
      if (center.length === 2) return Promise.resolve(center);
      var v = from.value.trim();
      if (v.length < 2) return Promise.resolve(null);
      return fetch(C.airports + (C.airports.indexOf('?') > -1 ? '&' : '?') + 'local=1&q=' + encodeURIComponent(v)).then(function (r) { return r.json(); }).then(function (d) {
        var a = (d.results || []).find(function (x) { return x.lat !== null && x.lat !== undefined; });
        if (a) center = [a.lat, a.lng];
        return a ? center : null;
      }).catch(function () { return null; });
    }

    // Destination: Google places near the airport; typing without picking still works (looked up on the next page).
    var to = form.querySelector('[data-ab-to]');
    var lat = form.querySelector('input[name=lat]'), lng = form.querySelector('input[name=lng]'), pid = form.querySelector('input[name=pid]');
    var token = null;
    to.addEventListener('input', function () { lat.value = ''; lng.value = ''; pid.value = ''; });
    // Hotels we already know at this airport come first, from our own list: no Google call for them.
    // Google is asked only when we have no match, or when the traveler asks for every address.
    var allAddresses = false;
    function ours(v) {
      var code = (fromCode.value || from.value || '').trim();
      if (!C.places || allAddresses || !code || code.indexOf('g:') === 0) return Promise.resolve([]);
      return fetch(C.places + (C.places.indexOf('?') > -1 ? '&' : '?') + 'airport=' + encodeURIComponent(code) + '&q=' + encodeURIComponent(v))
        .then(function (r) { return r.ok ? r.json() : { results: [] }; })
        .then(function (d) { return d.results || []; })
        .catch(function () { return []; });
    }
    suggest(to, to.parentNode.querySelector('.ab-list'), function (v) {
      return ours(v).then(function (mine) {
        if (mine.length) {
          var rows = mine.map(function (p) { return { label: p.name, sub: p.address, own: p }; });
          rows.push({ label: 'Not here? Search every address', sub: '', more: true });
          return { rows: rows, note: '' };
        }
        allAddresses = false;
        return googlePlaces(v);
      });
    }, function (r) {
      if (r.more) {
        // Ask Google for the same text.
        allAddresses = true;
        to.focus();
        to.dispatchEvent(new Event('input'));
        return;
      }
      to.value = r.label + (r.sub ? ', ' + r.sub : '');
      if (r.own) {
        lat.value = r.own.lat; lng.value = r.own.lng; pid.value = r.own.pid || '';
        return;
      }
      var place = r.pred.toPlace();
      place.fetchFields({ fields: ['location', 'id'] }).then(function () {
        lat.value = place.location.lat(); lng.value = place.location.lng(); pid.value = place.id;
        token = null;
      }).catch(function () {});
    });
    function googlePlaces(v) {
      return airportCenter().then(function (c) {
        if (!c) return { rows: [], note: 'Choose your airport first, so we can find places near it.' };
        return loadMaps().then(function () { return google.maps.importLibrary('places'); }).then(function (lib) {
          if (!token) token = new lib.AutocompleteSessionToken();
          // Places by distance from the airport, whatever the country (border airports, islands).
          var la = +c[0], lo = +c[1], dLat = RADIUS_KM / 111, dLng = dLat / Math.max(0.2, Math.cos(la * Math.PI / 180));
          var req = { input: v, sessionToken: token, origin: { lat: la, lng: lo }, locationRestriction: { north: la + dLat, south: la - dLat, east: lo + dLng, west: lo - dLng } };
          return lib.AutocompleteSuggestion.fetchAutocompleteSuggestions(req).then(function (r) {
            return { rows: (r.suggestions || []).filter(function (s) {
              var p = s.placePrediction;
              return p && (typeof p.distanceMeters !== 'number' || p.distanceMeters <= RADIUS_KM * 1000);
            }).slice(0, 6).map(function (s) {
              var p = s.placePrediction;
              return { label: p.mainText ? p.mainText.text : p.text.text, sub: p.secondaryText ? p.secondaryText.text : '', pred: p };
            }), note: 'Can’t find it? Type the full address.' };
          });
        });
      });
    }

    // Hotel to hotel: the airport picks the area, then From and To are two places near it.
    var modeIn = form.querySelector('input[name=mode]'), modeBtn = form.querySelector('[data-ab-mode]');
    var bField = form.querySelector('[data-ab-bfield]');
    if (modeIn && modeBtn && bField) {
      var bIn = bField.querySelector('[data-ab-b]'), blat = bField.querySelector('input[name=blat]'), blng = bField.querySelector('input[name=blng]');
      var p2p = false;
      function setMode(on) {
        // Click One way first: its handler would switch hotel to hotel back off if p2p were already true.
        if (on) { setDir(false); form.querySelector('[data-trip=one_way]').click(); }
        p2p = on;
        modeIn.disabled = !on; modeIn.value = on ? 'p2p' : '';
        bField.hidden = !on; bIn.disabled = blat.disabled = blng.disabled = !on; bIn.required = on;
        modeBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
        form.querySelectorAll('[data-trip]').forEach(function (x) { if (on) x.setAttribute('aria-pressed', 'false'); });
        if (!on) form.querySelector('[data-trip=' + (trip.value === 'round_trip' ? 'round_trip' : 'one_way') + ']').setAttribute('aria-pressed', 'true');
        if (swapBtn) swapBtn.hidden = on;
        form.querySelector('[data-ab-airportlabel]').textContent = on ? 'Area (nearest airport)' : 'From';
        form.querySelector('[data-ab-placelabel]').textContent = on ? 'From' : 'To';
        form.querySelector('[data-ab-datelabel]').textContent = on ? 'Pickup date' : 'Landing date';
        form.querySelector('[data-ab-timelabel]').textContent = on ? 'Pickup time' : 'Landing time';
      }
      modeBtn.addEventListener('click', function () { setMode(!p2p); });
      form.querySelectorAll('[data-trip]').forEach(function (b) { b.addEventListener('click', function () { if (p2p) setMode(false); }); });
      bIn.addEventListener('input', function () { blat.value = ''; blng.value = ''; });
      suggest(bIn, bField.querySelector('.ab-list'), function (v) { return googlePlaces(v); }, function (r) {
        bIn.value = r.label + (r.sub ? ', ' + r.sub : '');
        var place = r.pred.toPlace();
        place.fetchFields({ fields: ['location'] }).then(function () { blat.value = place.location.lat(); blng.value = place.location.lng(); token = null; }).catch(function () {});
      });
    }

    // Passengers: Adults and Children.
    var btn = form.querySelector('[data-ab-paxbtn]'), pop = form.querySelector('.ab-paxpop');
    var label = btn.querySelector('span');
    var count = { adults: form.querySelector('input[name=adults]'), children: form.querySelector('input[name=children]') };
    function paint() {
      var a = +count.adults.value, c = +count.children.value, t = a + c;
      label.textContent = t + (t === 1 ? ' passenger' : ' passengers') + (c ? ' (' + c + (c === 1 ? ' child)' : ' children)') : '');
      form.querySelector('[data-ab-out=adults]').textContent = a;
      form.querySelector('[data-ab-out=children]').textContent = c;
    }
    function toggle(open) { pop.hidden = !open; btn.setAttribute('aria-expanded', open ? 'true' : 'false'); if (open) pop.querySelector('button').focus(); }
    btn.addEventListener('click', function () { toggle(pop.hidden); });
    pop.querySelectorAll('[data-ab-step]').forEach(function (b) {
      b.addEventListener('click', function () {
        var p = b.getAttribute('data-ab-step').split(':'), f = count[p[0]];
        var v = +f.value + +p[1];
        f.value = Math.max(p[0] === 'adults' ? 1 : 0, Math.min(p[0] === 'adults' ? 60 : 40, v));
        paint();
      });
    });
    form.querySelector('[data-ab-paxdone]').addEventListener('click', function () { toggle(false); btn.focus(); });
    document.addEventListener('click', function (e) { if (!pop.hidden && !pop.contains(e.target) && e.target !== btn && !btn.contains(e.target)) toggle(false); });
    pop.addEventListener('keydown', function (e) { if (e.key === 'Escape') { toggle(false); btn.focus(); } });
    // The first time the field is used, open the picker so Children is seen.
    paint();

    form.addEventListener('submit', function (e) {
      // Typed but not picked: send the text, the results page finds the airport.
      if (!fromCode.value) fromCode.value = from.value.trim();
      if (!lat.value) { lat.disabled = lng.disabled = pid.disabled = true; }
      if (modeIn && modeIn.disabled) { form.querySelectorAll('[data-ab-bfield] input').forEach(function (i) { i.disabled = true; }); }
      if (dirIn && !dirIn.value) dirIn.disabled = true;
      if (+count.children.value === 0) count.children.disabled = true;
    });
  }

  document.querySelectorAll('[data-ab-search]').forEach(initBox);

  // A person is looking at these results (robots don't scroll, tap or type): Control → Searches counts it.
  var sidBox = document.querySelector('[data-ab-sid]');
  if (sidBox && C.api) {
    var seen = false;
    var evs = ['scroll', 'pointerdown', 'keydown', 'touchstart', 'mousemove'];
    var mark = function () {
      if (seen) return; seen = true;
      evs.forEach(function (e) { window.removeEventListener(e, mark, true); });
      var body = JSON.stringify({ sid: +sidBox.getAttribute('data-ab-sid') });
      try {
        if (!(navigator.sendBeacon && navigator.sendBeacon(C.api + 'insights/seen', new Blob([body], { type: 'application/json' })))) {
          fetch(C.api + 'insights/seen', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true });
        }
      } catch (e) {}
    };
    evs.forEach(function (e) { window.addEventListener(e, mark, { capture: true, passive: true }); });
  }

  /* ---------- Results page ---------- */
  var editBox = document.querySelector('[data-ab-editbox]');
  document.querySelectorAll('[data-ab-edit]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!editBox) return;
      editBox.hidden = !editBox.hidden;
      b.setAttribute('aria-expanded', editBox.hidden ? 'false' : 'true');
      if (!editBox.hidden) { editBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); var i = editBox.querySelector('[data-ab-to]'); if (i) i.focus(); }
    });
  });

  // Select goes straight to step 2; a click anywhere on the card does the same.
  document.querySelectorAll('[data-ab-offer]').forEach(function (card) {
    card.addEventListener('click', function (e) {
      if (e.target.closest('a, button')) return;
      window.location.href = card.getAttribute('data-href');
    });
  });
  document.querySelectorAll('[data-ab-vt]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      var vt = chip.getAttribute('data-ab-vt');
      document.querySelectorAll('[data-ab-vt]').forEach(function (c) { c.setAttribute('aria-pressed', c === chip ? 'true' : 'false'); });
      document.querySelectorAll('[data-ab-offer]').forEach(function (card) { card.hidden = !!vt && card.getAttribute('data-vt') !== vt; });
    });
  });

  /* ---------- Trip map ----------
     Google charges for every map and every route drawn, so nothing loads until a person presses "Show map".
     Bots opening thousands of results pages (27 Dec 2026) each drew one; some fake scrolling, so scroll isn't enough. */
  var mapEl = document.querySelector('[data-ab-map]');
  if (mapEl) {
    var a = mapEl.getAttribute('data-from').split(','), b = mapEl.getAttribute('data-to').split(',');
    var A = { lat: +a[0], lng: +a[1] }, B = { lat: +b[0], lng: +b[1] };
    var showBtn = mapEl.querySelector('[data-ab-showmap]');
    if (!showBtn) { // a results page cached before 0.98.3
      showBtn = document.createElement('button');
      showBtn.type = 'button'; showBtn.className = 'ab-btn is-line'; showBtn.textContent = 'Show map';
      mapEl.classList.add('is-wait'); mapEl.appendChild(showBtn);
    }
    var drawMap = function () { loadMaps().then(function () {
      return Promise.all([google.maps.importLibrary('maps'), google.maps.importLibrary('routes'), google.maps.importLibrary('marker')]);
    }).then(function (libs) {
      var map = new libs[0].Map(mapEl, { center: A, zoom: 10, disableDefaultUI: true, zoomControl: true, gestureHandling: 'cooperative' });
      var bounds = new google.maps.LatLngBounds(); bounds.extend(A); bounds.extend(B); map.fitBounds(bounds, 40);
      var airAtEnd = mapEl.getAttribute('data-airport') === 'to';
      new google.maps.Marker({ map: map, position: A, title: mapEl.getAttribute('data-from-label'), label: airAtEnd ? undefined : { text: '✈', color: '#FFFFFF' } });
      new google.maps.Marker({ map: map, position: B, title: mapEl.getAttribute('data-to-label'), label: airAtEnd ? { text: '✈', color: '#FFFFFF' } : undefined });
      function say(mins, km) {
        var txt = 'About ' + (mins >= 60 ? Math.floor(mins / 60) + ' h ' + (mins % 60) + ' min' : mins + ' min') + ' · ' + km + ' km';
        var d = document.querySelector('[data-ab-dist]'); if (d) d.textContent = txt;
      }
      function straight() { new google.maps.Polyline({ map: map, path: [A, B], strokeColor: '#15171C', strokeWeight: 3, strokeOpacity: 0.6 }); }
      // Routes API (new Google projects), then the older Directions API, then a straight line.
      function legacy() {
        if (!libs[1].DirectionsService) { straight(); return; }
        new libs[1].DirectionsService().route({ origin: A, destination: B, travelMode: 'DRIVING' }).then(function (r) {
          new libs[1].DirectionsRenderer({ map: map, directions: r, suppressMarkers: true, polylineOptions: { strokeColor: '#15171C', strokeWeight: 5 } });
          var leg = r.routes[0].legs[0];
          say(Math.round(leg.duration.value / 60), Math.round(leg.distance.value / 1000));
        }).catch(straight);
      }
      if (libs[1].Route && libs[1].Route.computeRoutes) {
        libs[1].Route.computeRoutes({ origin: A, destination: B, travelMode: 'DRIVING', fields: ['path', 'distanceMeters', 'durationMillis'] }).then(function (r) {
          var route = r.routes && r.routes[0];
          if (!route) throw new Error('none');
          route.createPolylines().forEach(function (l) { l.setOptions({ strokeColor: '#15171C', strokeWeight: 5 }); l.setMap(map); });
          say(Math.round(route.durationMillis / 60000), Math.round(route.distanceMeters / 1000));
        }).catch(legacy);
      } else {
        legacy();
      }
    }).catch(function () {
      mapEl.classList.add('is-off');
      mapEl.textContent = 'Map not available right now.';
    }); };
    showBtn.addEventListener('click', function (e) {
      if (!e.isTrusted || !mapEl.contains(showBtn)) return; // a script's click() doesn't count
      mapEl.removeChild(showBtn);
      mapEl.classList.remove('is-wait');
      mapEl.tabIndex = -1; mapEl.focus({ preventScroll: true });
      drawMap();
    });
  }

  /* ---------- Shared bits for steps 2 and 3 ---------- */
  function post(url, body) {
    var hd = { 'Content-Type': 'application/json' };
    if (C.nonce) hd['X-WP-Nonce'] = C.nonce;
    return fetch(url, { method: 'POST', headers: hd, credentials: 'same-origin', body: JSON.stringify(body) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { if (!r.ok) { var e = new Error(d.message || 'Something went wrong. Please try again.'); e.data = d; throw e; } return d; }); });
  }
  var cpn = document.querySelector('[data-ab-coupon]');
  if (cpn) {
    var usd = function (c) { return 'USD ' + (c % 100 ? (c / 100).toFixed(2) : String(c / 100)); };
    var cpnErr = cpn.querySelector('[data-ab-coupon-error]');
    // Applies or removes a code without reloading: the card details typed so far stay in the form.
    var cpnSend = function (code, btn) {
      if (btn) btn.disabled = true;
      return post(C.api + 'checkout/coupon', { number: cpn.getAttribute('data-number'), key: cpn.getAttribute('data-key'), code: code })
        .then(function (d) {
          var els = window.__abElements;
          var after = function () { drawCoupon(d); };
          if (els && els.fetchUpdates) return els.fetchUpdates().then(after); else { location.reload(); }
        })
        .catch(function (x) { if (btn) btn.disabled = false; showError(cpnErr, x.message); });
    };
    var drawCoupon = function (d) {
      showError(cpnErr, '');
      var box = cpn.querySelector('[data-ab-coupon-body]');
      box.textContent = '';
      if (d.code) {
        var row = document.createElement('div'); row.className = 'ab-rev';
        row.innerHTML = '<span class="ab-k">Discount</span><span><strong></strong> · −<span data-off></span> <span class="ab-muted">(was <span data-was></span>)</span></span><button type="button" class="ab-link">Remove</button>';
        row.querySelector('strong').textContent = d.code;
        row.querySelector('[data-off]').textContent = usd(d.discount);
        row.querySelector('[data-was]').textContent = usd(d.retail);
        row.querySelector('button').addEventListener('click', function (e) { cpnSend('', e.target); });
        box.appendChild(row);
      } else {
        box.innerHTML = '<div class="ab-coupon-row"><input type="text" aria-label="Discount code" autocomplete="off" placeholder="Discount code" maxlength="30" style="text-transform:uppercase"><button type="button" class="ab-btn">Apply</button></div>';
        wireInput(box);
      }
      var pb = document.querySelector('[data-ab-submit]'); if (pb && d.total) pb.textContent = 'Pay ' + usd(d.total) + ' and book';
      document.querySelectorAll('[data-ab-grand]').forEach(function (g) { if (d.total) g.textContent = usd(d.total); });
    };
    var wireInput = function (scope) {
      var inp = scope.querySelector('input'), ap = scope.querySelector('button');
      if (!inp || !ap) return;
      ap.addEventListener('click', function () { if (inp.value.trim()) cpnSend(inp.value.trim(), ap); });
      inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); ap.click(); } });
    };
    wireInput(cpn);
    var rm = cpn.querySelector('[data-ab-coupon-remove]');
    if (rm) rm.addEventListener('click', function () { cpnSend('', rm); });
  }
  var sendBox = document.querySelector('[data-ab-sendlink]');
  if (sendBox) {
    var sendBtn = sendBox.querySelector('[data-ab-send]');
    sendBtn.addEventListener('click', function () {
      sendBtn.disabled = true;
      post(C.api + 'checkout/send-link', { number: sendBox.getAttribute('data-number'), key: sendBox.getAttribute('data-key') })
        .then(function (d) { sendBtn.textContent = 'Sent to ' + d.to + ' ✓'; showError(sendBox.querySelector('[data-ab-error]'), ''); })
        .catch(function (x) { sendBtn.disabled = false; showError(sendBox.querySelector('[data-ab-error]'), x.message); });
    });
  }
  function showError(box, msg) {
    if (!box) return;
    box.textContent = msg || ''; box.hidden = !msg;
    if (msg) { box.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
  }
  document.querySelectorAll('[data-ab-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  /* ---------- Step 2: contact, flight and trip details ---------- */
  var det = document.querySelector('[data-ab-checkout]');
  if (det) {
    var cfg = JSON.parse(det.getAttribute('data-ab-checkout'));
    var err = det.querySelector('[data-ab-error]');
    var f = function (n) { return det.elements[n]; };
    var starting = null;

    // Country code: a searchable list built from the select (which stays the form field).
    var ccSel = det.querySelector('select[name=phone_code]');
    if (ccSel) countryPicker(ccSel);

    // Luggage over what the vehicle takes blocks the booking (the server refuses it too).
    var bagWarn = function () {
      var w = det.querySelector('[data-ab-bagwarn]');
      if (!w) return;
      var over = ['suitcases', 'carry_ons'].some(function (n) {
        var el = f(n), max = +w.getAttribute('data-max-' + n);
        return el && max > 0 && +el.value > max;
      });
      w.hidden = !over;
      var btns = [].slice.call(det.querySelectorAll('button[type=submit]'));
      if (det.id) btns = btns.concat([].slice.call(document.querySelectorAll('button[form="' + det.id + '"]')));
      btns.forEach(function (b) { b.disabled = over; b.style.opacity = over ? '.5' : ''; });
    };
    bagWarn();

    // Steppers for suitcases and carry-ons.
    det.querySelectorAll('[data-ab-step]').forEach(function (b) {
      b.addEventListener('click', function () {
        var p = b.getAttribute('data-ab-step').split(':'), input = f(p[0]);
        input.value = Math.max(0, Math.min(60, +input.value + +p[1]));
        det.querySelector('[data-ab-out=' + p[0] + ']').textContent = input.value;
        bagWarn();
      });
    });

    // Extras: steppers and checkboxes, the total on the side follows.
    var xs = det.querySelector('[data-ab-extras]');
    if (xs) {
      var rides = +xs.getAttribute('data-rides') || 1, base = +xs.getAttribute('data-base') || 0;
      var usd = function (c) { return 'USD ' + (c % 100 ? (c / 100).toFixed(2) : String(c / 100)); };
      var xsum = function () {
        var sum = 0;
        xs.querySelectorAll('input[name^=extra_]').forEach(function (i) {
          var src = xs.querySelector('[data-ab-x="' + i.name.slice(6) + '"]'), n = +i.value || 0;
          if (!n || !src) return;
          var unit = src.getAttribute('data-unit'), price = +src.getAttribute('data-price');
          sum += price * (unit === 'per_ride' ? n * rides : (unit === 'per_booking' ? 1 : n));
        });
        var line = xs.querySelector('[data-ab-xsum]');
        line.hidden = !sum; line.textContent = sum ? 'Extras: ' + usd(sum) : '';
        document.querySelectorAll('[data-ab-grand]').forEach(function (g) { g.textContent = usd(base + sum); });
      };
      xs.querySelectorAll('[data-ab-xstep]').forEach(function (b) {
        b.addEventListener('click', function () {
          var p = b.getAttribute('data-ab-xstep').split(':'), input = xs.querySelector('input[name=extra_' + p[0] + ']');
          input.value = Math.max(0, Math.min(+input.getAttribute('data-max') || 1, +input.value + +p[1]));
          xs.querySelector('[data-ab-xout="' + p[0] + '"]').textContent = input.value;
          xsum();
        });
      });
      xs.querySelectorAll('input[type=checkbox][data-ab-x]').forEach(function (c) {
        c.addEventListener('change', function () { xs.querySelector('input[name=extra_' + c.getAttribute('data-ab-x') + ']').value = c.checked ? 1 : 0; xsum(); });
      });
      xsum();
    }

    // No flight yet: the flight number is not needed.
    var nf = det.querySelector('[data-ab-noflight]');
    function flightState() {
      var off = nf && nf.checked;
      f('flight').required = !off; f('airline').disabled = f('flight').disabled = off;
      det.querySelector('[data-ab-flight]').classList.toggle('is-off', !!off);
    }
    if (nf) { nf.addEventListener('change', flightState); flightState(); }

    // Round trip: suggest the hotel pickup from the flight time (3 h international, 2 h domestic).
    var rtime = det.querySelector('[data-ab-rtime]'), rpick = det.querySelector('[data-ab-rpick]'), dom = det.querySelector('[data-ab-domestic]');
    var touched = rpick && !!rpick.value;
    function suggestPickup() {
      if (!rtime || !rtime.value || touched) return;
      var t = rtime.value.split(':'), mins = (+t[0] * 60 + +t[1]) - (dom && dom.checked ? 120 : 180);
      if (mins < 0) mins += 1440; // the night before
      rpick.value = ('0' + Math.floor(mins / 60)).slice(-2) + ':' + ('0' + (mins % 60)).slice(-2);
      var note = det.querySelector('[data-ab-suggest-note]');
      if (note) note.textContent = 'Suggested: ' + (dom && dom.checked ? '2 hours before a domestic flight' : '3 hours before an international flight') + ', including the drive. You can change it.';
    }
    if (rpick) {
      rpick.addEventListener('input', function () { touched = !!rpick.value; });
      rtime.addEventListener('change', function () { touched = false; suggestPickup(); });
      if (dom) dom.addEventListener('change', function () { touched = false; suggestPickup(); });
    }

    // Signed in to a traveler account: their details come from a POST, never in the page (a CDN may store pages).
    var slot = det.querySelector('[data-ab-acct]');
    if (slot && slot.hasAttribute('data-fill') && /(?:^|; )atc_in=1/.test(document.cookie)) {
      fetch(C.api.replace('atc/v1/', 'atc/api/v1/') + 'traveler/checkout', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-ATC-Account': '1' }, body: '{}' })
        .then(function (r) { return r.ok ? r.json() : null; }).then(function (p) {
          if (!p) return;
          ['first_name', 'last_name', 'email'].forEach(function (k) { if (!f(k).value) f(k).value = p[k]; }); // never over what they typed
          if (p.phone && !f('phone').value) {
            f('phone').value = p.phone; f('phone_code').value = p.phone_code; f('phone_code').dispatchEvent(new Event('change', { bubbles: true }));
            det.querySelector('[name="whatsapp"]').checked = p.whatsapp;
          }
          if (p.driver_note && !f('notes').value) f('notes').value = p.driver_note;
          slot.innerHTML = p.people;
          people();
          f('first_name').dispatchEvent(new Event('change'));
        }).catch(function () {});
    }
    function people() {
    // Signed in: pick a saved person as lead traveler, and add who else is coming to the driver's notes.
    var lead = det.querySelector('[data-ab-lead]');
    if (lead) lead.addEventListener('change', function () {
      var p = JSON.parse(lead.value);
      f('first_name').value = p.first; f('last_name').value = p.last;
      if (p.num) { f('phone').value = p.num; f('phone_code').value = p.code; f('phone_code').dispatchEvent(new Event('change', { bubbles: true })); }
      along.forEach(function (x) { // the lead traveler is not "someone else"
        var same = x.getAttribute('data-ab-with') === p.first + ' ' + p.last;
        x.closest('label').style.display = same ? 'none' : '';
        if (same && x.checked) { x.checked = false; x.dispatchEvent(new Event('change')); }
      });
      f('first_name').dispatchEvent(new Event('change'));
    });
    var along = det.querySelectorAll('[data-ab-with]');
    along.forEach(function (x) {
      x.addEventListener('change', function () {
        var names = Array.prototype.filter.call(along, function (y) { return y.checked; }).map(function (y) { return y.getAttribute('data-ab-with'); });
        var rest = f('notes').value.split('\n').filter(function (l) { return l.indexOf('Also traveling: ') !== 0; }).join('\n').trim();
        f('notes').value = (rest + (names.length ? (rest ? '\n' : '') + 'Also traveling: ' + names.join(', ') : '')).slice(0, 1000);
      });
    });
    }

    function contact() {
      return { first_name: f('first_name').value.trim(), last_name: f('last_name').value.trim(), email: f('email').value.trim(), phone_code: f('phone_code').value, phone: f('phone').value.trim(), whatsapp: f('whatsapp').checked ? 1 : 0 };
    }
    function contactReady() {
      var c = contact();
      return c.first_name && c.last_name && /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(c.email) && c.phone.replace(/\D/g, '').length >= 6;
    }
    // As soon as the contact details are in, the booking exists (so we can help if the traveler leaves).
    function start() {
      if (cfg.number) return Promise.resolve();
      if (starting) return starting;
      var body = contact(); body.search = cfg.search; body.service = cfg.service;
      starting = post(cfg.start, body).then(function (d) {
        cfg.number = d.number; cfg.key = d.key;
        try { history.replaceState(null, '', location.pathname + '?b=' + encodeURIComponent(d.number) + '&k=' + encodeURIComponent(d.key)); } catch (e) {}
      }).catch(function (e) { starting = null; throw e; });
      return starting;
    }
    ['first_name', 'last_name', 'email', 'phone'].forEach(function (n) {
      f(n).addEventListener('change', function () { if (contactReady()) start().catch(function () {}); });
    });

    det.addEventListener('submit', function (e) {
      e.preventDefault();
      showError(err, '');
      // The browser's own checks first, on the fields that are on.
      var bad = Array.prototype.find.call(det.elements, function (el) { return el.willValidate && !el.checkValidity(); });
      if (bad) { bad.reportValidity ? bad.reportValidity() : bad.focus(); return; }
      if (!contactReady()) { showError(err, 'Please check your name, email and mobile number.'); return; }
      var btns = document.querySelectorAll('[form=ab-details], [data-ab-submit]');
      btns.forEach(function (b) { b.disabled = true; });
      start().then(function () {
        var body = contact();
        Array.prototype.forEach.call(det.elements, function (el) {
          if (!el.name || el.disabled || body[el.name] !== undefined) return;
          body[el.name] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value;
        });
        body.number = cfg.number; body.key = cfg.key;
        return post(cfg.details, body);
      }).then(function (d) {
        window.location.href = d.pay_url;
      }).catch(function (x) {
        btns.forEach(function (b) { b.disabled = false; });
        showError(err, x.message);
      });
    });
  }

  /* ---------- Step 3: Stripe payment ---------- */
  var payForm = document.querySelector('[data-ab-pay]');
  var P = window.ATCPay;
  if (payForm && P) {
    var perr = payForm.querySelector('[data-ab-error]');
    var payBtn = payForm.querySelector('[data-ab-submit]');
    var agree = payForm.querySelector('[data-ab-agree]');
    var holdEl = payForm.querySelector('[data-ab-hold]');
    var stripe, elements, ready = false, expired = false;

    // The price is held for 15 minutes; after that, reload to hold it again.
    var ends = Date.now() + P.left * 1000;
    var tick = setInterval(function () {
      var s = Math.max(0, Math.round((ends - Date.now()) / 1000));
      if (holdEl) holdEl.textContent = s ? 'Price held for ' + Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2) : '';
      if (!s) {
        clearInterval(tick); expired = true;
        payBtn.disabled = true;
        showError(perr, '');
        var box = document.createElement('div');
        box.className = 'ab-alert is-info'; box.setAttribute('role', 'status');
        box.innerHTML = 'Your 15-minute hold ended. <a href="#">Hold the price again</a>';
        box.querySelector('a').addEventListener('click', function (e) { e.preventDefault(); window.location.href = P.reload; });
        payBtn.parentNode.insertBefore(box, payBtn);
      }
    }, 1000);

    function canPay() { payBtn.disabled = !(ready && !expired); }

    function mount() {
      stripe = window.Stripe(P.pk);
      var dark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches && document.documentElement.getAttribute('data-theme') !== 'light';
      elements = stripe.elements({
        clientSecret: P.secret,
        fonts: [{ cssSrc: 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&display=swap' }],
        appearance: { theme: dark ? 'night' : 'stripe', variables: { colorPrimary: '#15171C', colorText: dark ? '#F3F0EA' : '#15171C', borderRadius: '12px', fontFamily: 'Manrope, system-ui, sans-serif', fontSizeBase: '15px' }, rules: { '.Label': { fontWeight: '700' }, '.Tab': { borderColor: '#D6D1C7' }, '.Input': { borderColor: '#D6D1C7' } } }
      });
      var el = payForm.querySelector('[data-ab-element]');
      el.textContent = '';
      var pe = elements.create('payment', { layout: 'tabs', defaultValues: { billingDetails: { name: P.name, email: P.email, phone: (P.phone || '').replace(/\s+/g, '') } } });
      pe.on('ready', function () { ready = true; canPay(); });
      window.__abElements = elements;
      pe.mount(el);
    }
    if (window.Stripe) mount(); else window.addEventListener('load', function () {
      if (window.Stripe) mount(); else showError(perr, 'The payment form could not load. Check your connection and refresh the page.');
    });

    payForm.addEventListener('submit', function (e) {
      e.preventDefault();
      showError(perr, '');
      if (!agree.checked) { agree.focus(); showError(perr, 'Please agree to the reservation policies and the privacy policy to book.'); return; }
      if (!ready || expired) return;
      payBtn.disabled = true;
      var label = payBtn.textContent; payBtn.textContent = 'Paying…';
      var tell = function (err, code) { // funnel step 4, and why a card failed
        if (!C.api || !P.number) return;
        try { fetch(C.api + 'checkout/attempt', { method: 'POST', headers: { 'Content-Type': 'application/json' }, keepalive: true, body: JSON.stringify({ number: P.number, key: P.key, error: err || '', code: code || '' }) }); } catch (x) {}
      };
      tell('', '');
      stripe.confirmPayment({
        elements: elements,
        confirmParams: { return_url: P.return, payment_method_data: { billing_details: { name: P.name, email: P.email, phone: P.phone } } }
      }).then(function (r) {
        // Only reached when the payment failed or needs another try; success leaves the page.
        if (r.error) { showError(perr, r.error.message || 'The payment did not go through. You were not charged.'); tell(r.error.message || 'failed', r.error.decline_code || r.error.code || r.error.type); }
        payBtn.textContent = label; canPay();
      });
    });
  }

  /* ---------- Policies in a pop-up, so the traveler stays on the payment page ---------- */
  var dlg = null, lastLink = null, cache = {};
  function policyDialog() {
    if (dlg) return dlg;
    dlg = document.createElement('dialog');
    dlg.className = 'ab-dialog';
    dlg.setAttribute('aria-labelledby', 'ab-dlg-title');
    dlg.innerHTML = '<div class="ab-dlghead"><h2 id="ab-dlg-title"></h2><button type="button" class="ab-dlgx" aria-label="Close">✕</button></div><div class="ab-dlgbody" tabindex="0"></div><div class="ab-dlgfoot"><a target="_blank" rel="noopener">Open in a new tab ↗</a><span class="ab-dlgbtns"><button type="button" class="ab-btn is-line" data-dlg-close>Close</button><button type="button" class="ab-btn is-accent" data-dlg-accept hidden>I agree</button></span></div>';
    dlg.querySelectorAll('.ab-dlgx, [data-dlg-close]').forEach(function (b) { b.addEventListener('click', function () { dlg.close(); }); });
    // From the checkout: agreeing here ticks the box, closes the pop-up and leaves the traveler on the Book button.
    dlg.querySelector('[data-dlg-accept]').addEventListener('click', function () {
      var cb = lastLink && lastLink.closest('label') && lastLink.closest('label').querySelector('[data-ab-agree]');
      if (cb) {
        cb.checked = true;
        cb.dispatchEvent(new Event('change', { bubbles: true }));
        var form = cb.closest('form'), err = form && form.querySelector('[data-ab-error]');
        if (err && /agree/i.test(err.textContent)) { err.textContent = ''; err.hidden = true; }
        var go = form && form.querySelector('[type=submit]');
        if (go) lastLink = go;
      }
      dlg.close();
    });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
    dlg.addEventListener('close', function () { if (lastLink) lastLink.focus(); });
    document.body.appendChild(dlg);
    return dlg;
  }
  document.querySelectorAll('[data-ab-policy]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (!C.pages || !window.HTMLDialogElement || e.metaKey || e.ctrlKey || e.shiftKey) return; // new tab as usual
      e.preventDefault();
      lastLink = a;
      var d = policyDialog(), slug = a.getAttribute('data-ab-policy');
      var title = d.querySelector('h2'), body = d.querySelector('.ab-dlgbody');
      title.textContent = a.textContent.charAt(0).toUpperCase() + a.textContent.slice(1);
      d.querySelector('.ab-dlgfoot a').href = a.href;
      var acc = d.querySelector('[data-dlg-accept]'), box = a.closest('label') && a.closest('label').querySelector('[data-ab-agree]');
      acc.hidden = !box;
      acc.textContent = box && box.checked ? 'Agreed ✓' : 'I agree to the policies';
      body.textContent = 'Loading…';
      d.showModal();
      var p = cache[slug] || (cache[slug] = fetch(C.pages + (C.pages.indexOf('?') > -1 ? '&' : '?') + 'slug=' + encodeURIComponent(slug) + '&_fields=title,content').then(function (r) { return r.json(); }));
      p.then(function (list) {
        var page = list && list[0];
        if (!page) throw new Error('none');
        title.innerHTML = page.title.rendered; // our own page title
        body.innerHTML = page.content.rendered; // our own page, written by our team
        body.scrollTop = 0;
      }).catch(function () {
        delete cache[slug];
        body.textContent = 'This page could not load here. ';
        var l = document.createElement('a'); l.href = a.href; l.target = '_blank'; l.rel = 'noopener'; l.textContent = 'Open it in a new tab.';
        body.appendChild(l);
      });
    });
  });

  /* ---------- Searchable country code ---------- */
  function flag(iso) {
    return iso && iso.length === 2 ? String.fromCodePoint(0x1F1E6 + iso.charCodeAt(0) - 65, 0x1F1E6 + iso.charCodeAt(1) - 65) : '';
  }
  function fold(t) { return t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
  function countryPicker(sel) {
    var rows = [];
    Array.prototype.forEach.call(sel.options, function (o) {
      var iso = o.value.split('|')[1] || '', code = o.value.split('|')[0];
      var top = o.parentNode && o.parentNode.label === 'Most used';
      var name = o.textContent.replace(/\s*\+\d+$/, '');
      rows.push({ value: o.value, iso: iso, code: code, name: name, top: top, key: fold(name + ' ' + code + ' ' + code.replace('+', '') + ' ' + iso) });
    });
    var wrap = document.createElement('div'); wrap.className = 'ab-cc';
    var uid = 'abcc' + Math.floor(Math.random() * 1e6);
    var btn = document.createElement('button'); btn.type = 'button'; btn.className = 'ab-ccbtn'; btn.setAttribute('aria-haspopup', 'dialog'); btn.setAttribute('aria-expanded', 'false');
    var pop = document.createElement('div'); pop.className = 'ab-ccpop'; pop.hidden = true; pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', 'Country code');
    var q = document.createElement('input'); q.type = 'search'; q.placeholder = 'Search a country or code'; q.setAttribute('aria-label', 'Search a country or code'); q.setAttribute('role', 'combobox'); q.setAttribute('aria-autocomplete', 'list'); q.setAttribute('aria-expanded', 'true'); q.setAttribute('aria-controls', uid); q.autocomplete = 'off';
    var ul = document.createElement('ul'); ul.id = uid; ul.setAttribute('role', 'listbox'); ul.setAttribute('aria-label', 'Countries');
    pop.appendChild(q); pop.appendChild(ul);
    sel.parentNode.insertBefore(wrap, sel); wrap.appendChild(btn); wrap.appendChild(pop); wrap.appendChild(sel);
    sel.hidden = true; sel.tabIndex = -1;
    var shown = [], active = -1;
    function paint() {
      var r = rows.find(function (x) { return x.value === sel.value; }) || rows[0];
      btn.innerHTML = '';
      var f = document.createElement('span'); f.className = 'ab-ccflag'; f.setAttribute('aria-hidden', 'true'); f.textContent = flag(r.iso);
      var c = document.createElement('span'); c.textContent = r.code;
      var v = document.createElement('span'); v.setAttribute('aria-hidden', 'true'); v.className = 'ab-ccv'; v.textContent = '▾';
      btn.appendChild(f); btn.appendChild(c); btn.appendChild(v);
      btn.setAttribute('aria-label', 'Country code: ' + r.name + ' ' + r.code + '. Change');
    }
    function list() {
      var t = fold(q.value.trim());
      var dup = {};
      shown = t ? rows.filter(function (r) { if (dup[r.value] || r.key.indexOf(t) < 0) return false; dup[r.value] = true; return true; }) : rows;
      // Names that start with what was typed come first.
      if (t) shown.sort(function (a, b) { return (fold(a.name).indexOf(t) === 0 ? 0 : 1) - (fold(b.name).indexOf(t) === 0 ? 0 : 1); });
      ul.innerHTML = ''; active = -1;
      var lastTop = null;
      shown.forEach(function (r, i) {
        if (!t && lastTop === true && !r.top) { var sep = document.createElement('li'); sep.className = 'ab-ccsep'; sep.setAttribute('role', 'presentation'); sep.textContent = 'All countries'; ul.appendChild(sep); }
        lastTop = r.top;
        var li = document.createElement('li'); li.id = uid + '-' + i; li.setAttribute('role', 'option'); li.setAttribute('aria-selected', r.value === sel.value ? 'true' : 'false');
        var f = document.createElement('span'); f.className = 'ab-ccflag'; f.setAttribute('aria-hidden', 'true'); f.textContent = flag(r.iso);
        var n = document.createElement('span'); n.className = 'ab-ccname'; n.textContent = r.name;
        var c = document.createElement('span'); c.className = 'ab-muted'; c.textContent = r.code;
        li.appendChild(f); li.appendChild(n); li.appendChild(c);
        li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(r); });
        ul.appendChild(li);
      });
      if (!shown.length) { var none = document.createElement('li'); none.className = 'ab-ccsep'; none.textContent = 'No country matches.'; ul.appendChild(none); }
    }
    function mark(i) {
      var opts = ul.querySelectorAll('[role=option]'); if (!opts.length) return;
      active = (i + opts.length) % opts.length;
      opts.forEach(function (o, k) { o.classList.toggle('is-active', k === active); });
      opts[active].scrollIntoView({ block: 'nearest' });
      q.setAttribute('aria-activedescendant', opts[active].id);
    }
    function open() { pop.hidden = false; btn.setAttribute('aria-expanded', 'true'); q.value = ''; list(); q.focus(); var on = ul.querySelector('[aria-selected=true]'); if (on) on.scrollIntoView({ block: 'center' }); }
    function close(back) { pop.hidden = true; btn.setAttribute('aria-expanded', 'false'); q.removeAttribute('aria-activedescendant'); if (back) btn.focus(); }
    function pick(r) { sel.value = r.value; sel.dispatchEvent(new Event('change', { bubbles: true })); paint(); close(true); }
    btn.addEventListener('click', function () { if (pop.hidden) open(); else close(true); });
    q.addEventListener('input', list);
    q.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); mark(active + 1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); mark(active - 1); }
      else if (e.key === 'Enter') { e.preventDefault(); var r = shown[active > -1 ? active : 0]; if (r && (active > -1 || q.value.trim())) pick(r); }
      else if (e.key === 'Escape') { e.preventDefault(); close(true); }
      else if (e.key === 'Tab') { close(false); }
    });
    document.addEventListener('mousedown', function (e) { if (!pop.hidden && !wrap.contains(e.target)) close(false); });
    paint();
  }

  /* ---------- Manage booking: change, cancel, rate, find ---------- */
  function formData(form) {
    var o = {};
    Array.prototype.forEach.call(form.elements, function (el) {
      if (!el.name || el.disabled) return;
      if (el.type === 'radio') { if (el.checked) o[el.name] = el.value; return; }
      o[el.name] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value;
    });
    return o;
  }
  function backTo(url, done, hash) {
    var u = new URL(url, location.href); u.searchParams.set('done', done);
    window.location.href = u.toString() + (hash || '');
  }
  var man = document.querySelector('[data-ab-manage]');
  if (man) {
    var mc = JSON.parse(man.getAttribute('data-ab-manage'));
    var panelOf = function (w) { return man.querySelector('[data-ab-' + w + ']'); };
    man.querySelectorAll('[data-ab-open]').forEach(function (b) {
      b.addEventListener('click', function (e) {
        e.preventDefault();
        var which = b.getAttribute('data-ab-open'), panel = panelOf(which);
        if (!panel) return;
        var show = panel.hidden || b.tagName === 'A';
        ['change', 'cancel', 'rebook'].forEach(function (w) { var p = panelOf(w); if (p) p.hidden = true; });
        panel.hidden = !show;
        man.querySelectorAll('button[data-ab-open]').forEach(function (x) { var p = panelOf(x.getAttribute('data-ab-open')); x.setAttribute('aria-expanded', p && !p.hidden ? 'true' : 'false'); });
        if (!panel.hidden) { var f = panel.querySelector('input, button'); if (f) f.focus(); }
      });
    });
    /* Change passengers, vehicle, address or extras: priced on the server, confirmed by the traveler. */
    var rb = panelOf('rebook');
    if (rb) {
      var usdR = function (c) { return 'USD ' + (c % 100 ? (c / 100).toFixed(2) : String(c / 100)); };
      var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
      var out = rb.querySelector('[data-ab-rbout]'), rerr = rb.querySelector('[data-ab-error]');
      var st = { service: 0, extras: null, last: null, busy: false }, timer = null;
      var field = function (n) { return rb.querySelector('[name=' + n + ']').value; };
      var body = function () {
        var o = { number: mc.number, key: mc.key, adults: field('adults'), children: field('children'), to: field('to'), service: st.service };
        if (st.extras) o.extras = st.extras;
        return o;
      };
      var unitTxt = function (u) { return u === 'per_ride' ? ' each ride' : (u === 'per_booking' ? ' per booking' : ' each'); };
      var render = function (d) {
        st.last = d; st.service = d.service;
        var h = '<p class="ab-muted">' + (d.moved ? 'New address: ' : 'Address: ') + '<strong>' + esc(d.place) + '</strong></p>';
        h += '<fieldset class="ab-rbopts"><legend class="ab-h3">Vehicle</legend>';
        d.offers.forEach(function (o) {
          h += '<label class="ab-rbopt"><input type="radio" name="rb-service" value="' + o.service_id + '"' + (o.service_id === d.service ? ' checked' : '') + '>'
            + '<span><strong>' + esc(o.name) + '</strong>' + (o.current ? ' <span class="ab-chip">your vehicle</span>' : '')
            + (o.same ? ' <span class="ab-rbtag is-same">Same provider</span>' : ' <span class="ab-rbtag is-diff">Different provider</span>')
            + '<br><span class="ab-muted">' + esc(o.provider) + ' · up to ' + o.max_passengers + ' passengers, ' + o.max_bags + ' suitcases, ' + (o.max_carry_ons != null ? o.max_carry_ons : o.max_passengers) + ' carry-ons</span></span>'
            + '<span class="ab-rbprice">' + usdR(o.ride) + '</span></label>';
        });
        h += '</fieldset>';
        if (d.extras.length) {
          h += '<fieldset class="ab-rbopts"><legend class="ab-h3">Extras</legend>';
          d.extras.forEach(function (x) {
            h += '<div class="ab-rbx"><label for="rbx-' + x.id + '"><strong>' + esc(x.name) + '</strong><br><span class="ab-muted">' + usdR(x.price) + unitTxt(x.unit) + '</span></label>'
              + '<input id="rbx-' + x.id + '" type="number" min="0" max="' + x.max_qty + '" value="' + x.qty + '" data-rbx="' + x.id + '"></div>';
          });
          h += '</fieldset>';
        }
        var sel = d.offers.filter(function (o) { return o.service_id === d.service; })[0];
        var moveTxt = d.current_provider && sel && d.current_provider !== sel.provider ? '<p>Your provider changes to <strong>' + esc(sel.provider) + '</strong>. We send you their contact.</p>' : '';
        var line = d.diff > 0 ? 'You pay <strong>' + usdR(d.diff) + '</strong> more.' : (d.diff < 0 ? 'We refund <strong>' + usdR(-d.diff) + '</strong> to your card.' : 'Same price, nothing to pay.');
        h += '<div class="ab-rbsum"><p>New total <strong>' + usdR(d.total) + '</strong>' + (d.discount ? ' (after your ' + usdR(d.discount) + ' discount)' : '') + ' · you paid ' + usdR(d.paid) + '</p><p>' + line + '</p>' + moveTxt + '</div>';
        h += '<div class="ab-actions"><button type="button" class="ab-btn is-accent" data-ab-rbgo>' + (d.diff > 0 ? 'Pay ' + usdR(d.diff) + ' and change my trip' : 'Confirm the change') + '</button></div>';
        out.innerHTML = h;
        out.querySelectorAll('[name=rb-service]').forEach(function (r) { r.addEventListener('change', function () { st.service = +r.value; st.extras = null; quote(); }); });
        out.querySelectorAll('[data-rbx]').forEach(function (i) {
          i.addEventListener('change', function () {
            st.extras = {};
            out.querySelectorAll('[data-rbx]').forEach(function (j) { st.extras[j.getAttribute('data-rbx')] = Math.max(0, +j.value || 0); });
            quote();
          });
        });
        out.querySelector('[data-ab-rbgo]').addEventListener('click', confirmGo);
      };
      var quote = function () {
        showError(rerr, '');
        if (st.busy) { clearTimeout(timer); timer = setTimeout(quote, 300); return; }
        st.busy = true; out.style.opacity = '.55';
        post(C.api + 'booking/rebook/quote', body()).then(function (d) { st.busy = false; out.style.opacity = ''; render(d); })
          .catch(function (x) { st.busy = false; out.style.opacity = ''; out.innerHTML = ''; showError(rerr, x.message); });
      };
      var confirmGo = function () {
        var go = out.querySelector('[data-ab-rbgo]'); go.disabled = true; go.textContent = 'One moment…';
        var b = body(); b.expect = st.last.diff;
        post(C.api + 'booking/rebook', b).then(function (d) {
          if (d.pay_url) { window.location.href = d.pay_url; return; }
          backTo(mc.back, 'rebooked');
        }).catch(function (x) { go.disabled = false; go.textContent = 'Confirm the change'; showError(rerr, x.message); if (/price changed/i.test(x.message)) quote(); });
      };
      rb.querySelector('[data-ab-rbquote]').addEventListener('click', function () { st.extras = null; quote(); });
      ['adults', 'children'].forEach(function (n) { rb.querySelector('[name=' + n + ']').addEventListener('change', function () { if (st.last) quote(); }); });
      rb.querySelector('[name=to]').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); st.extras = null; quote(); } });
    }
    var chg = man.querySelector('[data-ab-change]');
    if (chg) chg.addEventListener('submit', function (e) {
      e.preventDefault();
      var err = chg.querySelector('[data-ab-error]'); showError(err, '');
      var bad = Array.prototype.find.call(chg.elements, function (el) { return el.willValidate && !el.checkValidity(); });
      if (bad) { bad.reportValidity(); return; }
      var btn = chg.querySelector('[type=submit]'); btn.disabled = true;
      var body = formData(chg); body.number = mc.number; body.key = mc.key;
      post(C.api + 'booking/update', body).then(function (d) {
        if (!d.changed || !d.changed.length) { btn.disabled = false; showError(err, 'Nothing changed.'); return; }
        backTo(mc.back, 'updated');
      }).catch(function (x) { btn.disabled = false; showError(err, x.message); });
    });
    var go = man.querySelector('[data-ab-cancelgo]');
    if (go) go.addEventListener('click', function () {
      var box = man.querySelector('[data-ab-cancel]'), err = box.querySelector('[data-ab-error]');
      showError(err, '');
      var why = box.querySelector('[data-ab-cancelwhy]'), note = box.querySelector('[data-ab-cancelnote]');
      if (why && !why.value) { showError(err, 'Please tell us why you are cancelling.'); why.focus(); return; }
      go.disabled = true; go.textContent = 'Cancelling…';
      post(C.api + 'booking/cancel', { number: mc.number, key: mc.key, reason: why ? why.value : '', note: note ? note.value : '' }).then(function () { backTo(mc.back, 'cancelled'); })
        .catch(function (x) { go.disabled = false; go.textContent = 'Yes, cancel my booking'; showError(err, x.message); });
    });
  }
  var rate = document.querySelector('[data-ab-rate]');
  if (rate) {
    var rc = JSON.parse(rate.getAttribute('data-ab-rate'));
    if (location.hash === '#rate') rate.scrollIntoView({ block: 'center' });
    rate.addEventListener('submit', function (e) {
      e.preventDefault();
      var err = rate.querySelector('[data-ab-error]'), body = formData(rate);
      if (!body.rating) { showError(err, 'Tap the stars to choose a rating.'); return; }
      body.number = rc.number; body.key = rc.key;
      var btn = rate.querySelector('[type=submit]'); btn.disabled = true;
      post(C.api + 'booking/review', body).then(function () { backTo(rc.back, 'rated'); }).catch(function (x) { btn.disabled = false; showError(err, x.message); });
    });
  }
  document.querySelectorAll('[data-ab-ticket]').forEach(function (tf) {
    var tc = JSON.parse(tf.getAttribute('data-ab-ticket'));
    tf.addEventListener('submit', function (e) {
      e.preventDefault();
      var err = tf.querySelector('[data-ab-error]'), body = formData(tf);
      if (!body.body || !body.body.trim()) { showError(err, 'Write a few words first.'); return; }
      body.number = tc.number; body.key = tc.key; if (tc.id) body.id = tc.id;
      var btn = tf.querySelector('[type=submit]'); btn.disabled = true;
      post(C.api + 'booking/ticket', body).then(function () { var u = new URL(tc.back, location.href); u.searchParams.set('done', 'reported'); u.searchParams.set('t', Date.now()); location.href = u.toString() + '#help'; })
        .catch(function (x) { btn.disabled = false; showError(err, x.message); });
    });
  });
  if (location.hash === '#help') { var hp = document.getElementById('help'); if (hp) { if (hp.tagName === 'DETAILS') hp.open = true; hp.scrollIntoView({ block: 'start' }); } }
  var find = document.querySelector('[data-ab-find]');
  if (find) find.addEventListener('submit', function (e) {
    e.preventDefault();
    var err = find.querySelector('[data-ab-error]'), sent = find.querySelector('[data-ab-sent]');
    showError(err, ''); sent.hidden = true;
    var bad = Array.prototype.find.call(find.elements, function (el) { return el.willValidate && !el.checkValidity(); });
    if (bad) { bad.reportValidity(); return; }
    var btn = find.querySelector('[type=submit]'); btn.disabled = true;
    post(C.api + 'booking/find', { number: find.elements.number.value.trim(), email: find.elements.email.value.trim() })
      .then(function () { sent.hidden = false; }).catch(function (x) { showError(err, x.message); }).then(function () { btn.disabled = false; });
  });

  var acc = document.querySelector('[data-ab-account]');
  if (acc) acc.addEventListener('submit', function (e) {
    e.preventDefault();
    var sent = acc.querySelector('[data-ab-sent]'), em = acc.elements.email;
    sent.hidden = true;
    if (!em.checkValidity()) { em.reportValidity(); return; }
    var btn = acc.querySelector('[type=submit]'); btn.disabled = true;
    post(C.api + 'account/link', { email: em.value.trim() }).then(function () { sent.hidden = false; }).catch(function () { sent.hidden = false; }).then(function () { btn.disabled = false; });
  });

  /* ---------- Confirmation: copy the booking link, jump to Manage ---------- */
  document.querySelectorAll('[data-ab-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var url = b.getAttribute('data-ab-copy'), label = b.querySelector('[data-ab-copylabel]');
      function done(ok) { label.textContent = ok ? 'Link copied' : 'Copy failed'; setTimeout(function () { label.textContent = 'Copy link'; }, 2500); }
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(url).then(function () { done(true); }, function () { done(false); });
      else { var t = document.createElement('textarea'); t.value = url; document.body.appendChild(t); t.select(); try { done(document.execCommand('copy')); } catch (e) { done(false); } t.remove(); }
    });
  });
  document.querySelectorAll('[data-ab-tomanage]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      var card = document.getElementById('manage'); if (!card) return;
      e.preventDefault();
      card.scrollIntoView({ behavior: 'smooth', block: 'start' });
      var open = card.querySelector('[data-ab-open=change]');
      if (open && open.getAttribute('aria-expanded') !== 'true') open.click();
    });
  });
})();
