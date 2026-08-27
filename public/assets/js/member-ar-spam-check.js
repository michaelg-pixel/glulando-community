/**
 * member-ar-spam-check.js v1.2 (27.08.2026)
 *
 * v1.2: GRAFISCHE ANZEIGE. Der farbige Punkt aus v1.1 war zu leise — man
 *       sah eine Farbe, aber nicht, WIE weit die Mail vom gruenen Bereich
 *       entfernt ist. Jetzt: Zahl in einem farbigen Feld, ein Balken mit
 *       den beiden Schwellen (20 und 45, dieselben wie im Backend) und
 *       die Hinweise darunter. Der Balken wandert weich, damit man beim
 *       Umformulieren sieht, dass sich etwas bewegt.
 * v1.1: Platzierung direkt hinter dem Textfeld.
 * v1.0: Spam-Ampel unter jedem Mail-Textfeld.
 *
 * Backend: POST /member/mail/spamcheck (MailSpamScoreService)
 * Werte: score 0..100 (klein = gut), level good|warn|bad, label, issues, stats.
 *
 * NICHT BEI JEDEM TASTENDRUCK: geprueft wird 1,2 Sekunden nach der letzten
 * Eingabe und nur, wenn sich der Inhalt wirklich geaendert hat.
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
      '.gl-arsp{margin-top:9px;padding:12px;border:1px solid #e2e8f0;border-radius:11px;' +
        'background:#fff;font-size:12.5px;line-height:1.5;color:#64748b}' +
      '.gl-arsp-t{display:flex;align-items:center;gap:11px}' +
      '.gl-arsp-n{flex-shrink:0;width:48px;height:48px;border-radius:12px;background:#f1f5f9;' +
        'color:#94a3b8;display:flex;flex-direction:column;align-items:center;' +
        'justify-content:center;line-height:1;transition:background .3s,color .3s}' +
      '.gl-arsp-n b{font-size:17px;font-weight:800}' +
      '.gl-arsp-n i{font-size:8px;font-style:normal;font-weight:700;letter-spacing:.5px;' +
        'margin-top:3px;opacity:.8}' +
      '.gl-arsp-c{flex:1;min-width:0}' +
      '.gl-arsp-l{font-weight:700;color:#334155;font-size:13.5px;overflow:hidden;' +
        'text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arsp-bar{position:relative;height:9px;border-radius:99px;background:#e2e8f0;' +
        'margin-top:8px;overflow:hidden}' +
      '.gl-arsp-fill{height:100%;width:0;border-radius:99px;background:#cbd5e1;' +
        'transition:width .35s ease,background .35s ease}' +
      '.gl-arsp-tick{position:absolute;top:0;bottom:0;width:2px;background:#fff;opacity:.9}' +
      '.gl-arsp-s{font-size:11px;color:#94a3b8;margin-top:6px}' +
      '.gl-arsp.good .gl-arsp-n{background:#ECFDF5;color:#047857}' +
      '.gl-arsp.warn .gl-arsp-n{background:#FFFBEB;color:#B45309}' +
      '.gl-arsp.bad  .gl-arsp-n{background:#FEF2F2;color:#B91C1C}' +
      '.gl-arsp.good .gl-arsp-fill{background:#10B981}' +
      '.gl-arsp.warn .gl-arsp-fill{background:#F59E0B}' +
      '.gl-arsp.bad  .gl-arsp-fill{background:#DC2626}' +
      '.gl-arsp.good .gl-arsp-l{color:#047857}' +
      '.gl-arsp.warn .gl-arsp-l{color:#B45309}' +
      '.gl-arsp.bad  .gl-arsp-l{color:#B91C1C}' +
      '.gl-arsp-u{list-style:none;margin:11px 0 0;padding:0}' +
      '.gl-arsp-u li{padding:7px 0;border-top:1px solid #f1f5f9}' +
      '.gl-arsp-u b{display:block;color:#334155;font-size:12.5px;margin-bottom:2px}' +
      '.gl-arsp-u span{color:#94a3b8;font-size:11.5px}' +
      '@media(max-width:400px){.gl-arsp-n{width:42px;height:42px}.gl-arsp-n b{font-size:15px}}' +
      'body.gl-ar-dark .gl-arsp{background:#111C33;border-color:#1e2d4d;color:#94a3b8}' +
      'body.gl-ar-dark .gl-arsp-l,body.gl-ar-dark .gl-arsp-u b{color:#e2e8f0}' +
      'body.gl-ar-dark .gl-arsp-bar{background:#1e2d4d}' +
      'body.gl-ar-dark .gl-arsp-n{background:#0B1220}' +
      'body.gl-ar-dark .gl-arsp-tick{background:#111C33}' +
      'body.gl-ar-dark .gl-arsp-u li{border-color:#1e2d4d}';
    var s = document.createElement('style');
    s.id = 'gl-arsp-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Balken samt Schwellenmarken. 20 und 45 sind die Grenzen im Backend. */
  function bar(pct) {
    return '<div class="gl-arsp-bar">' +
      '<div class="gl-arsp-fill" style="width:' + pct + '%"></div>' +
      '<span class="gl-arsp-tick" style="left:20%"></span>' +
      '<span class="gl-arsp-tick" style="left:45%"></span>' +
    '</div>';
  }

  function render(box, r) {
    box.className = 'gl-arsp ' + (r.level || '');

    var sc = parseInt(r.score, 10);
    if (isNaN(sc)) sc = 0;
    if (sc < 0) sc = 0;
    if (sc > 100) sc = 100;

    var st = r.stats || {};
    var w = parseInt(st.words, 10) || 0;
    var li = parseInt(st.links, 10) || 0;
    var meta = w + (w === 1 ? ' Wort' : ' W\u00f6rter') + ' \u00b7 ' +
      li + (li === 1 ? ' Link' : ' Links') + ' \u00b7 Spam-Risiko ' + sc + ' von 100';

    var list = (r.issues || []).map(function (i) {
      return '<li><b>' + esc(i.title) + '</b><span>' + esc(i.hint) + '</span></li>';
    }).join('');

    box.innerHTML = '<div class="gl-arsp-t">' +
        '<div class="gl-arsp-n"><b>' + sc + '</b><i>RISIKO</i></div>' +
        '<div class="gl-arsp-c">' +
          '<div class="gl-arsp-l">' + esc(r.label || '') + '</div>' +
          bar(sc) +
          '<div class="gl-arsp-s">' + esc(meta) + '</div>' +
        '</div>' +
      '</div>' +
      (list ? '<ul class="gl-arsp-u">' + list + '</ul>' : '');
  }

  function pending(box, text) {
    box.className = 'gl-arsp';
    box.innerHTML = '<div class="gl-arsp-t">' +
        '<div class="gl-arsp-n"><b>\u2013</b><i>RISIKO</i></div>' +
        '<div class="gl-arsp-c">' +
          '<div class="gl-arsp-l" style="font-weight:600;color:#94a3b8">' + esc(text) + '</div>' +
          bar(0) +
        '</div>' +
      '</div>';
  }

  async function run(set, box) {
    var bodyEl = document.getElementById(set.body);
    var subEl = document.getElementById(set.subject);
    if (!bodyEl) return;

    var body = bodyEl.value || '';
    var sub = subEl ? (subEl.value || '') : '';
    var key = sub + '\u0000' + body;

    if (!body.trim() && !sub.trim()) {
      pending(box, 'Pr\u00fcfung startet, sobald Text da ist');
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
    // der Knopfleiste.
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
