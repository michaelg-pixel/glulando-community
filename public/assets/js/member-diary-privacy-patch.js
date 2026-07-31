/**
 * member-diary-privacy-patch.js v1.1 (31.07.2026)
 * Erfuellt Art. 7 Abs. 3 DSGVO ("Widerruf so einfach wie die Erteilung") und
 * Art. 17 (Loeschung) fuer das Erfolgs-Tagebuch und das Ernaehrungs-Journal.
 *
 * Haengt eine Karte "Datenschutz & Einwilligungen" unter den Check-in-Tab:
 *  - Status beider Einwilligungen inkl. Datum der Erteilung
 *  - Widerruf je Einwilligung (ein Tap, kein Support-Ticket noetig)
 *  - Loeschung der Tagebuchdaten (Art. 17), getrennt vom Widerruf
 *
 * Widerruf und Loeschung sind bewusst getrennt: ein Widerruf beendet nur die
 * kuenftige Verarbeitung. Ob die bisherigen Eintraege verschwinden, entscheidet
 * der Nutzer selbst — daran haengen Streak, Punkte und geteilte Beitraege.
 *
 * v1.1: hoert auf 'gl:consent-changed' — wird eine Einwilligung an anderer
 *       Stelle erteilt oder widerrufen (Consent-Sheet, Ernaehrungs-Karte),
 *       aktualisiert sich diese Karte sofort ohne Reload.
 *
 * Additiv, fail-silent. Backend: HealthConsentController v1.1.
 */
(function () {
  'use strict';

  var S = { data: null, loading: false, busy: false };

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s == null ? '' : s);
    return d.innerHTML;
  }

  function fmt(iso) {
    if (!iso) return '';
    var d = new Date(String(iso).replace(' ', 'T'));
    return isNaN(d) ? '' : d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' });
  }

  function css() {
    if (document.getElementById('gl-dyp2-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-dyp2-css';
    s.textContent =
      '.gl-dyp2{background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:16px;margin-bottom:12px}' +
      '.gl-dyp2-h{font-size:13px;font-weight:800;color:#64748b;letter-spacing:.3px;margin-bottom:12px}' +
      '.gl-dyp2-row{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;' +
        'padding:11px 0;border-bottom:1px solid #f1f5f9}' +
      '.gl-dyp2-row:last-of-type{border-bottom:0}' +
      '.gl-dyp2-t{font-size:13.5px;font-weight:700;color:#1e293b}' +
      '.gl-dyp2-m{font-size:11.5px;color:#94a3b8;margin-top:2px;line-height:1.45}' +
      '.gl-dyp2-act{flex-shrink:0;min-height:36px;padding:0 12px;border-radius:9px;font-size:12px;' +
        'font-weight:700;cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;background:#fff;color:#475569}' +
      '.gl-dyp2-act.on{border-color:#fecaca;color:#b91c1c;background:#fef2f2}' +
      '.gl-dyp2-act:disabled{opacity:.5}' +
      '.gl-dyp2-pill{display:inline-block;font-size:10.5px;font-weight:800;padding:2px 8px;border-radius:999px;margin-left:6px}' +
      '.gl-dyp2-yes{background:#f0fdf6;color:#15803d;border:1px solid #bbf7d0}' +
      '.gl-dyp2-no{background:#f8fafc;color:#94a3b8;border:1px solid #e2e8f0}' +
      '.gl-dyp2-del{width:100%;min-height:44px;margin-top:12px;border-radius:11px;border:1px solid #fecaca;' +
        'background:#fef2f2;color:#b91c1c;font-size:13px;font-weight:800;cursor:pointer;font-family:inherit}' +
      '.gl-dyp2-del:disabled{opacity:.5}' +
      '.gl-dyp2-note{font-size:11px;color:#94a3b8;line-height:1.5;margin-top:8px}';
    document.head.appendChild(s);
  }

  function row(key, title, meta, on) {
    return '<div class="gl-dyp2-row">' +
        '<div><div class="gl-dyp2-t">' + esc(title) +
          '<span class="gl-dyp2-pill ' + (on ? 'gl-dyp2-yes">erteilt' : 'gl-dyp2-no">nicht erteilt') + '</span></div>' +
          '<div class="gl-dyp2-m">' + esc(meta) + '</div></div>' +
        (on
          ? '<button class="gl-dyp2-act on" data-rev="' + key + '">Widerrufen</button>'
          : '<button class="gl-dyp2-act" data-grant="' + key + '">Erteilen</button>') +
      '</div>';
  }

  function html() {
    var d = S.data || {};
    var n = d.entries || {};
    var dMeta = d.diary
      ? ('Gewicht, Stimmung, Schlaf u. a.' + (d.granted_at ? ' \u00b7 seit ' + fmt(d.granted_at) : ''))
      : 'Ohne Einwilligung bleibt das Tagebuch gesperrt.';
    var nMeta = d.nutrition
      ? 'Mahlzeiten und Wasser'
      : 'Nicht aktiviert.';

    return '<div class="gl-dyp2-h">\uD83D\uDD12 Datenschutz &amp; Einwilligungen</div>' +
      row('diary', 'Erfolgs-Tagebuch', dMeta, !!d.diary) +
      row('nutrition', 'Ern\u00e4hrungs-Journal', nMeta, !!d.nutrition) +
      '<button class="gl-dyp2-del" id="gl-dyp2-del"' + (!n.diary ? ' disabled' : '') + '>' +
        (n.diary ? 'Alle ' + n.diary + ' Tagebuch-Eintr\u00e4ge l\u00f6schen' : 'Keine Eintr\u00e4ge vorhanden') +
      '</button>' +
      '<div class="gl-dyp2-note">Ein Widerruf beendet nur die k\u00fcnftige Speicherung \u2014 bestehende Eintr\u00e4ge ' +
        'l\u00f6schst du separat. Beitr\u00e4ge, die du in der Community geteilt hast, bleiben bestehen und ' +
        'kannst du dort selbst entfernen.</div>';
  }

  async function load() {
    if (S.loading) return;
    S.loading = true;
    try {
      S.data = await API.get('/health-consent/status');
    } catch (e) { S.data = null; }
    S.loading = false;
    render(true);
  }

  function render(force) {
    var body = document.getElementById('gl-dy-body');
    var save = document.getElementById('gl-dy-save');
    if (!body || !save) return;              // nur im Check-in-Tab
    if (!S.data) return;
    var card = document.getElementById('gl-dyp2');
    if (card && !force) return;
    css();
    if (card) card.remove();
    var div = document.createElement('div');
    div.className = 'gl-dyp2';
    div.id = 'gl-dyp2';
    div.innerHTML = html();
    body.appendChild(div);
    bind();
  }

  function bind() {
    var card = document.getElementById('gl-dyp2');
    if (!card) return;

    card.querySelectorAll('[data-rev],[data-grant]').forEach(function (b) {
      b.onclick = async function () {
        if (S.busy) return;
        var key = b.dataset.rev || b.dataset.grant;
        var accept = !b.dataset.rev;
        if (!accept && !confirm(
          key === 'diary'
            ? 'Einwilligung f\u00fcr das Erfolgs-Tagebuch widerrufen?\n\nNeue Eintr\u00e4ge sind dann nicht mehr m\u00f6glich. Bestehende Eintr\u00e4ge bleiben erhalten, bis du sie l\u00f6schst.'
            : 'Einwilligung f\u00fcr das Ern\u00e4hrungs-Journal widerrufen?\n\nDeine Ern\u00e4hrungsdaten werden dabei sofort gel\u00f6scht.'
        )) return;

        S.busy = true; b.disabled = true;
        try {
          if (key === 'diary') await API.post('/health-consent', { accept: accept });
          else await API.post('/nutrition/consent', { accept: accept });
          if (typeof Toast !== 'undefined') Toast.success(accept ? 'Einwilligung erteilt.' : 'Einwilligung widerrufen.');
          await load();
        } catch (e) {
          b.disabled = false;
          if (typeof Toast !== 'undefined') Toast.error('Aktion fehlgeschlagen.');
        }
        S.busy = false;
      };
    });

    var del = document.getElementById('gl-dyp2-del');
    if (del && !del.disabled) {
      del.onclick = async function () {
        if (S.busy) return;
        if (!confirm('Wirklich alle Tagebuch-Eintr\u00e4ge unwiderruflich l\u00f6schen?\n\nGewicht, Notizen, Ziele und Serie gehen dabei verloren. Das l\u00e4sst sich nicht r\u00fcckg\u00e4ngig machen.')) return;
        S.busy = true; del.disabled = true; del.textContent = 'L\u00f6scht \u2026';
        try {
          var r = await API.post('/health-consent/delete-diary', {});
          if (typeof Toast !== 'undefined') Toast.success((r && r.message) || 'Gel\u00f6scht.');
          await load();
          setTimeout(function () { location.reload(); }, 900);
        } catch (e) {
          del.disabled = false; del.textContent = 'L\u00f6schen fehlgeschlagen \u2014 nochmal';
          if (typeof Toast !== 'undefined') Toast.error('L\u00f6schen fehlgeschlagen.');
        }
        S.busy = false;
      };
    }
  }

  /* Consent-Wechsel an anderer Stelle -> Karte sofort aktualisieren */
  window.addEventListener('gl:consent-changed', function () {
    if (!document.getElementById('gl-dy-body')) return;
    if (typeof API === 'undefined' || !API.get) return;
    load();
  });

  function boot() {
    var loaded = false;
    setInterval(function () {
      if (typeof State === 'undefined' || !State.user) return;
      if (typeof API === 'undefined' || !API.get) return;
      if (!document.getElementById('gl-dy-body')) return;
      if (!loaded) { loaded = true; load(); return; }
      render(false);
    }, 900);
    console.log('[member-diary-privacy v1.1] active');
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else { boot(); }
})();
