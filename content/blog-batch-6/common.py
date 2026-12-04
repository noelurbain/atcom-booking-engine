"""Helpers for blog batch 5 (3 Dec 2026)."""
def tbl(head, rows):
    return '<table><thead><tr>' + ''.join('<th>' + h + '</th>' for h in head) + '</tr></thead><tbody>' + ''.join('<tr>' + ''.join('<td>' + c + '</td>' for c in r) + '</tr>' for r in rows) + '</tbody></table>'
def ol(items): return '<ol>' + ''.join('<li>' + i + '</li>' for i in items) + '</ol>'
def ul(items): return '<ul>' + ''.join('<li>' + i + '</li>' for i in items) + '</ul>'
def h2(t): return '<h2>' + t + '</h2>'
def p(t): return '<p>' + t + '</p>'
def faq(title, items): return h2('FAQ: ' + title) + ''.join('<h3>' + q + '</h3>' + p(a) for q, a in items)
def src(items): return h2('Sources') + '<ul>' + ''.join("<li><a href='%s' rel='noopener'>%s</a></li>" % (u, t) for t, u in items) + '</ul>'
def lnk(slug, text): return "<a href='/" + slug + "/'>" + text + "</a>"
def upd(prices=''):
    return p('<em>Updated December 2026. Facts were checked on the sources listed at the end' + (('; our prices are the live prices on our ' + prices + ' page on 4 December 2026') if prices else '') + '. They can change, so check again close to your trip.</em>')
LATE = h2('Late arrivals, accessibility and car seats') + ul([
    '<strong>Late flights:</strong> a pre-booked driver tracks your flight and waits if you land late, so you are not left negotiating at the curb at night.',
    '<strong>Wheelchairs:</strong> say so when you book so a suitable vehicle is sent.',
    '<strong>Car seats:</strong> taxis rarely carry them. Add child or booster seats to a private transfer so they are fitted before you land.'])
FIG = '{{INLINE}}'
def img(fn, alt, prompt=''): return dict(filename=fn, alt=alt, prompt=prompt)
PER = ' Prices are per vehicle, not per person, with free cancellation up to 24 hours before pickup.'
