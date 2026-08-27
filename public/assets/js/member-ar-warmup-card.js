/**
 * member-ar-warmup-card.js v1.2 (27.08.2026)
 *
 * v1.2: KEIN ZWEITER SERVERAUFRUF. Die Karte hat /health ein zweites Mal
 *       geholt, obwohl die Seitendatei dieselbe Antwort bereits hatte —
 *       zwei identische Abfragen je Seitenaufruf. Jetzt wird
 *       window.GLHealth.data() gelesen; der eigene Aufruf bleibt nur als
 *       Rueckfallebene, falls die Seitendatei fehlt.
 * v1.1: BUGFIX. Ist das Aufwaermen abgeschlossen, wird keine Karte
 *       eingesetzt — die Sperre "Karte schon da" griff dann nie und der
 *       Zeitgeber hat alle 700 ms erneut /health abgefragt.
 * v1.0: Zeigt die Aufwaermstufe auf der Seite "Zustellbarkeit".
 *
 * WARUM DAS ANGEZEIGT WERDEN MUSS: das Aufwaermen bremst absichtlich. Ohne
 * sichtbare Erklaerung ist "meine Mails gehen nicht raus" die einzig
 * moegliche Deutung — und der Kunde sucht den Fehler an der falschen
 * Stelle.
 *
 * Kein MutationObserver (CPU-Freeze), Zustand per setInterval mit Sperre.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/zustellbarkeit';
  var ID = 'gl-warm-card';
  var busy = false;
  var tried = false;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function nf(n) {
    return String(n == null ? 0 : n).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function styles() {
    if (document.getElementById('gl-warm-styles')) return;
    var css =
      '#' + ID + '{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:12px;padding:14px;margin-bottom:12px}' +
      '#' + ID + '.hold{border-color:#fde68a;background:rgba(217,119,6,.05)}' +
      '#' + ID + '.paused{border-color:#fca5a5;background:rgba(220,38,38,.05)}' +
      '.gl-warm-h{display:flex;align-items:center;gap:8px;font-size:13px;font-weight:700;' +
        'color:var(--text,#0f172a);margin-bottom:3px}' +
      '.gl-warm-tag{margin-left:auto;font-size:10.5px;font-weight:700;text-transform:uppercase;' +
        'letter-spacing:.4px;padding:3px 8px;border-radius:99px;background:#e0e7ff;color:#3730a3}' +
      '.gl-warm-tag.hold{background:#fef3c7;color:#92400e}' +
      '.gl-warm-tag.paused{background:#fee2e2;color:#991b1b}' +
      '.gl-warm-tag.done{background:#dcfce7;color:#166534}' +
      '.gl-warm-top{display:flex;justify-content:space-between;gap:10px;font-size:12.5px;' +
        'color:var(--text-muted,#64748b);margin:9px 0 7px}' +
      '.gl-warm-top b{color:var(--text,#1e293b);font-size:13px}' +
      '.gl-warm-bar{height:6px;border-radius:99px;background:#e2e8f0;overflow:hidden}' +
      '.gl-warm-bar i{display:block;height:100%;background:#6366F1;border-radius:99px}' +
      '#' + ID + '.hold .gl-warm-bar i{background:#d97706}' +
      '.gl-warm-note{font-size:12px;line-height:1.6;color:var(--text-muted,#94a3b8);margin-top:9px}' +
      'body.gl-ar-dark #' + ID + '{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-warm-h,body.gl-ar-dark .gl-warm-top b{color:#e2e8f0}' +
      'body.gl-ar-dark .gl-warm-bar{background:#1e2d4d}';
    var s = document.createElement('style');
    s.id = 'gl-warm-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  var TAG = { running: 'Aufw\u00e4rmen', hold: 'Eingefroren',
              paused: 'Gestoppt', done: 'Abgeschlossen' };

  function note(w) {
    if (w.status === 'paused') {
      return esc(w.reason || 'Der Versand ist gestoppt.') +
        ' Sobald die Quote im Sieben-Tage-Fenster wieder f\u00e4llt, l\u00e4uft der ' +
        'Versand automatisch weiter \u2014 dann eine Stufe niedriger.';
    }
    if (w.status === 'hold') {
      return 'Die Tagesmenge steigt vorerst nicht weiter, weil deine Quoten grenzwertig ' +
        'sind. Gesendet wird weiter. Schreibe bevorzugt Kontakte an, die zuletzt ' +
        'ge\u00f6ffnet haben \u2014 das hebt die Zustellrate am schnellsten.';
    }
    return 'Neue Absenderdomains haben bei den Anbietern noch keinen Ruf. Die Tagesmenge ' +
      'w\u00e4chst deshalb schrittweise auf ' + nf(w.next_cap) + ' Mails \u2014 aber nur, ' +
      'wenn du die heutige Stufe zu mindestens der H\u00e4lfte nutzt und die Quoten sauber ' +
      'bleiben. Ab Stufe ' + w.graduate_day + ' entf\u00e4llt die Grenze.';
  }

  function html(w) {
    var cls = (w.status === 'hold' || w.status === 'paused') ? w.status : '';
    return '<div id="' + ID + '" class="' + cls + '">' +
      '<div class="gl-warm-h"><span>\uD83D\uDD25</span><span>Aufw\u00e4rmen der Domain</span>' +
        '<span class="gl-warm-tag ' + esc(w.status) + '">' +
        esc(TAG[w.status] || w.status) + '</span></div>' +
      '<div class="gl-warm-top"><span><b>' + nf(w.sent_today) + '</b> von ' +
        nf(w.cap) + ' Mails heute</span><span>Stufe ' + w.day + '</span></div>' +
      '<div class="gl-warm-bar"><i style="width:' + (w.pct || 0) + '%"></i></div>' +
      '<div class="gl-warm-note">' + note(w) + '</div></div>';
  }

  /** Erst die geteilte Antwort, dann erst das Netz. */
  async function data() {
    var api = window.GLHealth;
    var d = api && api.data ? api.data() : null;
    if (d) return d;
    try { return await API.get('/member/autoresponder/health'); } catch (e) { return null; }
  }

  async function inject() {
    if (location.pathname !== PATH) { tried = false; return; }
    if (busy || tried) return;
    if (document.getElementById(ID)) return;

    var st = document.querySelector('.gl-hlt-wrap .gl-hlt-st');
    if (!st || !st.parentNode) return; // Seite noch im Aufbau — spaeter erneut.

    busy = true;
    var d = await data();
    busy = false;
    tried = true;

    // Zweite Pruefung: waehrend des Ladens kann die Seite gewechselt haben.
    if (!d || !d.warmup || !d.warmup.active) return;
    if (location.pathname !== PATH || document.getElementById(ID)) return;
    st = document.querySelector('.gl-hlt-wrap .gl-hlt-st');
    if (!st || !st.parentNode) return;

    styles();
    st.insertAdjacentHTML('afterend', html(d.warmup));
  }

  setInterval(inject, 700);
  inject();
})();
