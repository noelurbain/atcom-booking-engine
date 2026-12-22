/* My bookings: the traveler account (sign in with an email code, my details, people who travel with me). */
(function () {
  var A = window.ATCAccount || {};
  function api(method, path, body) {
    return fetch(A.api + path, { method: method, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-ATC-Account': '1' }, body: body ? JSON.stringify(body) : undefined })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { if (!r.ok) throw new Error(d.message || 'Something went wrong. Please try again.'); return d; }); });
  }
  function say(box, sel, text) { var el = box && box.querySelector(sel); if (el) { if (text && sel === '[data-ac-error]') el.textContent = text; el.hidden = !text; } }
  // One request at a time from a button; its error shows in the same box.
  function run(btn, box, p) {
    btn.disabled = true; say(box, '[data-ac-error]', '');
    return p.catch(function (e) { say(box, '[data-ac-error]', e.message); throw e; }).finally(function () { btn.disabled = false; });
  }
  function quiet() {}

  // The page is an empty shell (a CDN may store it): the content is asked for with a POST.
  var box = document.querySelector('[data-ac-page]');
  function home() {
    if (location.search) { location.href = A.home; return; } // drop a used email link
    load().then(function () { window.scrollTo(0, 0); });
  }
  function load() {
    var t = new URLSearchParams(location.search).get('t') || '';
    return api('POST', 'traveler/page', { t: t }).then(function (d) { box.innerHTML = d.html; wire(); }, function (e) {
      box.innerHTML = '<div class="ab-alert" role="alert"></div><div class="ab-actions"><button type="button" class="ab-btn is-accent">Try again</button></div>';
      box.firstChild.textContent = e.message;
      box.querySelector('button').addEventListener('click', load);
    });
  }
  function wire() {
  var inn = document.querySelector('[data-ac-signin]'), sentTo = '';
  if (inn) inn.addEventListener('submit', function (e) {
    e.preventDefault();
    var em = inn.elements.email, code = inn.elements.code, btn = inn.querySelector('[type=submit]');
    if (!em.checkValidity()) { em.reportValidity(); return; }
    var mail = em.value.trim();
    if (sentTo === mail) {
      run(btn, inn, api('POST', 'auth/traveler', { email: mail, code: code.value, web: 1 })).then(home, quiet);
      return;
    }
    run(btn, inn, api('POST', 'auth/traveler-code', { email: mail })).then(function () {
      sentTo = mail; inn.querySelector('[data-ac-code]').hidden = false; btn.textContent = 'Sign in'; code.focus();
    }, quiet);
  });

  var keep = document.querySelector('[data-ac-keep]');
  if (keep) keep.addEventListener('click', function () { run(keep, keep.closest('.ab-card'), api('POST', 'auth/traveler', { t: keep.getAttribute('data-ac-keep'), web: 1 })).then(home, quiet); });

  var prof = document.querySelector('[data-ac-profile]');
  if (prof) prof.addEventListener('submit', function (e) {
    e.preventDefault();
    var x = prof.elements;
    say(prof, '[data-ac-ok]', '');
    run(prof.querySelector('[type=submit]'), prof, api('POST', 'traveler/me', { first_name: x.first_name.value, last_name: x.last_name.value, phone: x.phone.value, country: x.country.value, home_airport: x.home_airport.value, whatsapp: x.whatsapp.checked, driver_note: x.driver_note.value }))
      .then(function (d) { x.phone.value = d.profile.phone; say(prof, '[data-ac-ok]', 'Saved.'); }, quiet);
  });

  var per = document.querySelector('[data-ac-person]');
  if (per) per.addEventListener('submit', function (e) {
    e.preventDefault();
    var x = per.elements;
    run(per.querySelector('[type=submit]'), per, api('POST', 'traveler/people', { first_name: x.first_name.value, last_name: x.last_name.value, phone: x.phone.value, is_child: x.is_child.checked })).then(home, quiet);
  });
  document.querySelectorAll('[data-ac-remove]').forEach(function (b) {
    b.addEventListener('click', function () { run(b, per, api('DELETE', 'traveler/people/' + b.getAttribute('data-ac-remove'))).then(home, quiet); });
  });

  var out = document.querySelector('[data-ac-signout]'), ask = document.querySelector('[data-ac-confirm]');
  if (out) {
    out.addEventListener('click', function () { run(out, ask, api('POST', 'traveler/sign-out')).then(home, quiet); });
    document.querySelector('[data-ac-delete]').addEventListener('click', function () { ask.hidden = false; });
    document.querySelector('[data-ac-delete-no]').addEventListener('click', function () { ask.hidden = true; });
    var yes = document.querySelector('[data-ac-delete-yes]');
    yes.addEventListener('click', function () { run(yes, ask, api('DELETE', 'traveler/me')).then(home, quiet); });
  }
  }
  if (box) load();
})();
