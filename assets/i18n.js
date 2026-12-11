/* Spanish (and later other languages) for text the browser draws: search results, checkout, Manage booking.
 * The page itself is translated on the server; this file translates what scripts add afterwards, with the
 * same translation memory (window.ATC_I18N.mem). Numbers are placeholders: "from USD {1}". Text without a
 * translation is reported once so it can go into the next batch. */
(function () {
  var I = window.ATC_I18N;
  if (!I || !I.mem) return;
  var mem = I.mem, missing = {}, queue = [], timer = null, ready = false;
  var SKIP = { SCRIPT: 1, STYLE: 1, NOSCRIPT: 1, TEXTAREA: 1, CODE: 1 };
  // The WordPress toolbar, Google's map widget and anything marked data-no-i18n stay as they are.
  function off(e) { return e.nodeType === 1 && (SKIP[e.nodeName] || e.id === 'wpadminbar' || (e.classList && e.classList.contains('gm-style')) || (e.hasAttribute && e.hasAttribute('data-no-i18n'))); }

  function norm(s) { return s.replace(/\s+/g, ' ').trim(); }
  function shape(s) { return s.replace(/\d+(?:[.,:]\d+)*/g, '#'); }
  // Text that is already a translation (ours) is never looked up or reported again.
  var outs = {};
  Object.keys(mem).forEach(function (k) { var d = norm(mem[k]); outs[d] = 1; outs[shape(d.replace(/\{\d+\}/g, '0'))] = 1; });
  function tr(s) {
    var n = norm(s);
    if (!n || !/\p{L}/u.test(n)) return null;
    if (mem[n] !== undefined) return mem[n];
    if (outs[n] || outs[shape(n)]) return null;
    var nums = [];
    var key = n.replace(/\d+(?:[.,:]\d+)*/g, function (m) { nums.push(m); return '{' + nums.length + '}'; });
    if (nums.length && mem[key] !== undefined) {
      return mem[key].replace(/\{(\d+)\}/g, function (_, i) { return nums[i - 1] !== undefined ? nums[i - 1] : _; });
    }
    var R = (I.rules || []);
    for (var j = 0; j < R.length; j++) {
      var re = new RegExp(R[j][0], 'u');
      if (re.test(n)) { var out = n.replace(re, R[j][1]); outs[norm(out)] = 1; return out; } // a rule's result is never translated again
    }
    if (/[€£]|CA\$/.test(n)) return null; // amounts already switched to the traveler's currency
    if (ready && n.length <= 300 && /\p{L}{2}/u.test(n) && !missing[key]) {
      missing[key] = 1;
      queue.push(n);
      if (!timer) timer = setTimeout(report, 4000);
    }
    return null;
  }
  function report() {
    timer = null;
    if (!queue.length || !I.seen) return;
    var body = JSON.stringify({ lang: I.lang, strings: queue.splice(0, 40), url: location.pathname, scope: I.scope || '' });
    try {
      if (navigator.sendBeacon) navigator.sendBeacon(I.seen, new Blob([body], { type: 'application/json' }));
      else fetch(I.seen, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true });
    } catch (e) {}
  }
  function textNode(t) {
    var v = t.nodeValue;
    if (!v || !v.trim()) return;
    var r = tr(v);
    if (r !== null && r !== norm(v)) {
      var a = v.match(/^\s*/)[0], b = v.match(/\s*$/)[0];
      t.nodeValue = a + r + b;
    }
  }
  var ATTR = ['placeholder', 'title', 'aria-label', 'alt'];
  function el(e) {
    for (var i = 0; i < ATTR.length; i++) {
      var v = e.getAttribute && e.getAttribute(ATTR[i]);
      if (v) { var r = tr(v); if (r !== null && r !== v) e.setAttribute(ATTR[i], r); } // same value: no write (it would fire the observer again, forever)
    }
    if ((e.tagName === 'INPUT' && /^(submit|button)$/i.test(e.type)) && e.value) {
      var r2 = tr(e.value); if (r2 !== null && r2 !== e.value) e.value = r2;
    }
  }
  function inside(e) { for (; e && e.nodeType === 1; e = e.parentNode) { if (off(e)) return true; } return false; }
  function walk(root) {
    if (!root) return;
    if (root.nodeType === 3) { if (!root.parentNode || !inside(root.parentNode)) textNode(root); return; }
    if (root.nodeType !== 1 || inside(root)) return;
    el(root);
    var w = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, {
      acceptNode: function (n) { return off(n) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT; }
    });
    var n;
    while ((n = w.nextNode())) { if (n.nodeType === 3) textNode(n); else el(n); }
  }
  var busy = false;
  var mo = new MutationObserver(function (list) {
    if (busy) return;
    busy = true;
    try {
      list.forEach(function (m) {
        if (m.type === 'characterData') { if (!inside(m.target.parentNode)) textNode(m.target); }
        else if (m.type === 'attributes') { if (!inside(m.target)) el(m.target); }
        else m.addedNodes.forEach(walk);
      });
    } finally { busy = false; }
  });
  // Messages from the booking scripts.
  ['alert', 'confirm'].forEach(function (f) {
    var orig = window[f];
    if (!orig) return;
    window[f] = function (msg) { var r = typeof msg === 'string' ? tr(msg) : null; return orig.call(window, r !== null ? r : msg); };
  });
  function start() {
    walk(document.body);
    ready = true;
    mo.observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTR });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
