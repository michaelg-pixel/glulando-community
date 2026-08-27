/**
 * member-ar-spam-check.js v1.1 (27.08.2026)
 *
 * v1.1: BUGFIX Platzierung. v1.0 haengte die Ampel mit appendChild an das
 *       Elternelement des Textfelds — das ist in allen drei Blaettern der
 *       gesamte Rumpf, nicht die Feldgruppe. Die Ampel landete dadurch
 *       UNTER der Knopfleiste "Zur\u00fcck / Speichern" und damit ausserhalb
 *       des Blickfelds. Jetzt direkt hinter dem Textfeld.
 * v1.0: Spam-Ampel unter jedem Mail-Textfeld.
 *
 * Zeigt vor dem Versand, wie wahrscheinlich die Mail aussortiert wird, und
 * nennt die Gruende im Klartext.
 *
 * Backend: POST /member/mail/spamcheck (MailSpamScoreService)
 *
 * WARUM WAECHTER STATT EINGRIFF: dieselbe Ampel soll unter jedem Feld
 * erscheinen, in dem eine Mail entsteht. Faellt dieses Blatt aus, bleiben
 * alle Editoren unveraendert benutzbar.
 *
 * NICHT BEI JEDEM TASTENDRUCK: geprueft wird 1,2 Sekunden nach der letzten
 * Eingabe und nur, wenn sich der Inhalt wirklich geaendert hat. Sonst
 * waere die Ampel ein Dauerfeuer aus Anfragen und der Wert spraenge bei
 * jedem halben Wort.
 *
 * DIE AMPEL BLOCKIERT NICHTS. Sie ist ein Hinweis. Ein Grenzwert, der den
 * Versand verhindert, wuerde frueher oder spaeter eine gute Mail aufhalten.
 *
 * Kein MutationObserver — Intervall mit Wachflagge am Feld selbst.
 */
(function () {
  'use strict';

  // Textfeld -> zugehoeriges Betrefffeld.
  var SETS = [
    { body: 'f-body',        subject: 'f-subject' },
    { body: 'sq-body_html',  subject: 'sq-subject' },
    { body: 'sqp-body_html', subject: 'sqp-subject' }
  ];

  var DELAY = 1200;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function styles() {
    if (document.getElementById('gl-arsp-styles')) return;
    var css =
      '.gl-arsp{margin-top:9px;padding:11px 12px;border:1px solid #e2e8f0;border-radius:10px;' +
        'background:#fff;font-size:12.5px;line-height:1.5;color:#64748b}' +
      '.gl-arsp-t{display:flex;align-items:center;gap:9px}' +
      '.gl-arsp-d{width:10px;height:10px;border-radius:50%;background:#cbd5e1;flex-shrink:0}' +
      '.gl-arsp-l{flex:1;min-width:0;font-weight:700;color:#334155;font-size:13px}' +
      '.gl-arsp-s{flex-shrink:0;font-size:11.5px;color:#94a3b8}' +
      '.gl-arsp.good .gl-arsp-d{background:#10B981}' +
      '.gl-arsp.warn .gl-arsp-d{background:#F59E0B}' +
      '.gl-arsp.bad  .gl-arsp-d{background:#DC2626}' +
      '.gl-arsp.good .gl-arsp-l{color:#047857}' +
      '.gl-arsp.warn .gl-arsp-l{color:#B45309}' +
      '.gl-arsp.bad  .gl-arsp-l{color:#B91C1C}' +
      '.gl-arsp-u{list-style:none;margin:10px 0 0;padding:0}' +
      '.gl-arsp-u li{padding:7px 0;border-top:1px solid #f1f5f9}' +
      '.gl-arsp-u b{display:block;color:#334155;font-size:12.5px;margin-bottom:2px}' +
      '.gl-arsp-u span{color:#94a3b8;font-size:11.5px}' +
      'body.gl-ar-dark .gl-arsp{background:#111C33;border-color:#1e2d4d;color:#94a3b8}' +
      'body.gl-ar-dark .gl-arsp-l,body.gl-ar-dark .gl-arsp-u b{color:#e2e8f0}' +
      'body.gl-ar-dark .gl-arsp-u li{border-color:#1e2d4d}';
    var s = document.createElement('style');
    s.id = 'gl-arsp-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function render(box, r) {
    box.className = 'gl-arsp ' + (r.level || '');
    var st = r.stats || {};
    var meta = (st.words || 0) + ' W\u00f6rter \u00b7 ' + (st.links || 0) +
      (st.links === 1 ? ' Link' : ' Links');

    var list = (r.issues || []).map(function (i) {
      return '<li><b>' + esc(i.title) + '</b><span>' + esc(i.hint) + '</span></li>';
    }).join('');

    box.innerHTML = '<div class="gl-arsp-t">' +
      '<span class="gl-arsp-d"></span>' +
      '<span class="gl-arsp-l">' + esc(r.label || '') + '</span>' +
      '<span class="gl-arsp-s">' + esc(meta) + '</span></div>' +
      (list ? '<ul class="gl-arsp-u">' + list + '</ul>' : '');
  }

  function pending(box, text) {
    box.className = 'gl-arsp';
    box.innerHTML = '<div class="gl-arsp-t"><span class="gl-arsp-d"></span>' +
      '<span class="gl-arsp-l" style="font-weight:600;color:#94a3b8">' +
      esc(text) + '</span></div>';
  }

  async function run(set, box) {
    var bodyEl = document.getElementById(set.body);
    var subEl = document.getElementById(set.subject);
    if (!bodyEl) return;

    var body = bodyEl.value || '';
    var sub = subEl ? (subEl.value || '') : '';
    var key = sub + '\u0000' + body;

    if (!body.trim() && !sub.trim()) {
      pending(box, 'Spam-Pr\u00fcfung startet, sobald Text da ist');
      box._last = '';
      return;
    }
    if (key === box._last) return;
    box._last = key;

    pending(box, 'Wird gepr\u00fcft\u2026');

    var res = null;
    try {
      res = await API.post('/member/mail/spamcheck', { subject: sub, body_html: body });
    } catch (e) { res = null; }

    // Das Blatt kann zwischenzeitlich geschlossen worden sein.
    if (!box.isConnected) return;
    if (!res || typeof res.score === 'undefined') {
      pending(box, 'Pr\u00fcfung gerade nicht m\u00f6glich');
      box._last = '';
      return;
    }
    render(box, res);
  }

  function attach(set) {
    var el = document.getElementById(set.body);
    if (!el || el.getAttribute('data-glsp') === '1') return;
    el.setAttribute('data-glsp', '1');
    styles();

    var box = document.createElement('div');
    box.className = 'gl-arsp';
    box._last = '';
    // Klicks im Kasten duerfen die Blaetter nicht schliessen.
    box.addEventListener('click', function (e) { e.stopPropagation(); });

    // Direkt hinter das Textfeld. NICHT an das Elternelement anhaengen —
    // das ist der gesamte Rumpf des Blattes, die Ampel laege dann unter
    // der Knopfleiste. Die KI-Zeile setzt sich ebenfalls hierhin; welche
    // von beiden naeher am Feld steht, haengt an der Reihenfolge und ist
    // ohne Belang.
    el.insertAdjacentElement('afterend', box);

    var t = null;
    var kick = function () {
      clearTimeout(t);
      t = setTimeout(function () { run(set, box); }, DELAY);
    };
    el.addEventListener('input', kick);
    var sub = document.getElementById(set.subject);
    if (sub) sub.addEventListener('input', kick);

    // Erstpruefung, falls das Feld schon Inhalt hat.
    setTimeout(function () { run(set, box); }, 400);
  }

  setInterval(function () {
    for (var i = 0; i < SETS.length; i++) attach(SETS[i]);
  }, 800);
})();
