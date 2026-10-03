/**
 * admin-booking-embed-patch.js v1.0
 * Additive Karte "Auf Webseite einbetten" auf /admin/booking (unter der Pixel-Karte).
 * Termin-Typ waehlen, optional Danke-Seite angeben -> Code zum Kopieren.
 * Kein Eingriff in admin-booking.js. Mobil-optimiert.
 */
(function () {
'use strict';
if (window.__glBkEmbedAdmin) return;
window.__glBkEmbedAdmin = true;

var types = [];

function esc(s) {
  return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
  });
}

function pickList(r) {
  var cands = [r, r && r.data];
  for (var i = 0; i < cands.length; i++) {
    var c = cands[i];
    if (!c) continue;
    if (Array.isArray(c)) return c;
    var k = ['event_types', 'eventTypes', 'items', 'types'];
    for (var j = 0; j < k.length; j++) if (Array.isArray(c[k[j]])) return c[k[j]];
  }
  return [];
}

function cardHtml() {
  return '<div class="card" id="gl-bkemb" style="margin-top:18px"><div class="card-body" style="padding:14px">' +
    '<b style="font-size:14.5px">\uD83E\uDDE9 Auf eigener Webseite einbetten</b>' +
    '<div style="font-size:12px;color:var(--text-muted);margin-top:3px;line-height:1.5">' +
      'Kalender per Code auf deiner Seite einbinden. Die Conversion feuert mit dem Meta-Pixel <b>deiner Webseite</b> ' +
      '(Event &amp; Wert aus der Pixel-Karte oben).</div>' +
    '<label class="form-label" style="margin-top:12px">Termin-Typ</label>' +
    '<select class="form-select" id="glemb-slug"><option value="">Wird geladen\u2026</option></select>' +
    '<label class="form-label" style="margin-top:10px">Eigene Danke-Seite (optional)</label>' +
    '<input class="form-input" id="glemb-thx" type="url" inputmode="url" autocomplete="off" placeholder="https://deine-seite.de/danke">' +
    '<div style="font-size:11.5px;color:var(--text-muted);margin-top:4px;line-height:1.5">' +
      'Leer = Best\u00e4tigung erscheint im Kalender. Meeting-Link &amp; Storno bekommt der Kunde immer per Mail.</div>' +
    '<label class="form-label" style="margin-top:10px">Code f\u00fcr deine Webseite</label>' +
    '<textarea class="form-input" id="glemb-code" rows="4" readonly style="font-family:monospace;font-size:12px;line-height:1.45;resize:vertical"></textarea>' +
    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px">' +
      '<button class="btn btn-primary btn-sm" id="glemb-copy">\uD83D\uDCCB Code kopieren</button>' +
      '<a class="btn btn-secondary btn-sm" id="glemb-prev" target="_blank" rel="noopener" style="text-align:center">\uD83D\uDC41 Vorschau</a>' +
    '</div>' +
    '<div style="font-size:11.5px;color:var(--text-muted);margin-top:8px;line-height:1.55">' +
      'Den Code als HTML-Block einf\u00fcgen (WordPress, Elementor, Page-Builder). ' +
      'Auf der Seite muss dein eigener Meta-Pixel samt Cookie-Banner laufen.</div>' +
    '</div></div>';
}

function render() {
  var sel = document.getElementById('glemb-slug');
  var code = document.getElementById('glemb-code');
  var prev = document.getElementById('glemb-prev');
  if (!sel || !code) return;
  var slug = sel.value;
  var thx = (document.getElementById('glemb-thx').value || '').trim();
  if (thx && !/^https?:\/\//i.test(thx)) thx = '';
  if (!slug) { code.value = ''; if (prev) prev.removeAttribute('href'); return; }
  var o = location.origin;
  code.value = '<div data-gl-booking="' + slug + '"' + (thx ? ' data-thanks="' + esc(thx) + '"' : '') + '></div>\n' +
    '<script src="' + o + '/assets/js/booking-embed.js" async></' + 'script>';
  if (prev) prev.href = o + '/termin/' + encodeURIComponent(slug) + '?embed=1';
}

async function load() {
  var sel = document.getElementById('glemb-slug');
  if (!sel) return;
  var r = null;
  try { r = await API.get('/admin/booking/event-types'); } catch (e) { r = null; }
  types = pickList(r).filter(function (t) { return t && t.slug; });
  if (!types.length) {
    sel.innerHTML = '<option value="">Lege zuerst einen Termin-Typ an</option>';
  } else {
    sel.innerHTML = types.map(function (t) {
      return '<option value="' + esc(t.slug) + '">' + esc(t.title || t.name || t.slug) + '</option>';
    }).join('');
  }
  render();
}

function copy() {
  var code = document.getElementById('glemb-code');
  if (!code || !code.value) { Toast.error('Bitte zuerst einen Termin-Typ w\u00e4hlen.'); return; }
  var ok = function () { Toast.success('Code kopiert!'); };
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(code.value).then(ok, function () { code.select(); document.execCommand('copy'); ok(); });
  } else {
    code.select(); document.execCommand('copy'); ok();
  }
}

function mount() {
  var wrap = document.querySelector('.gl-bkadm');
  var body = document.getElementById('bka-body');
  if (!wrap || !body) return;
  if (document.getElementById('gl-bkemb')) return;
  var anchor = document.getElementById('gl-bkpx') || body;
  var host = document.createElement('div');
  host.innerHTML = cardHtml();
  var card = host.firstChild;
  anchor.parentNode.insertBefore(card, anchor.nextSibling);
  document.getElementById('glemb-slug').onchange = render;
  document.getElementById('glemb-thx').oninput = render;
  document.getElementById('glemb-copy').onclick = copy;
  load();
}

setInterval(function () {
  if (location.pathname.indexOf('/admin/booking') !== 0) return;
  if (typeof API === 'undefined' || typeof Toast === 'undefined') return;
  mount();
}, 800);
})();
