/**
 * member-ar-spam-check.js v2.2 (28.08.2026)
 *
 * v2.2: KRAEFTIGERE FARBEN. Die Zonen waren so blass, dass der Tacho auf
 *       hellem Grund kaum ablesbar war — vor allem auf dem Handy im
 *       Freien. Die inaktiven Zonen stehen jetzt bei 40 % statt 20 %
 *       Deckkraft, die Zonenfarben sind gesaettigter (Gruen dunkler,
 *       Gelb zu Orange), und die Kennzahl sitzt in einem staerker
 *       eingefaerbten Feld. Kontrast der Hinweistexte ebenfalls erhoeht.
 * v2.1: SCHNELLER. 1,2 Sekunden Wartezeit fuehlten sich an, als passiere
 *       nichts — man tippt ein Reizwort und der Zeiger steht still. Jetzt
 *       450 ms. Kuerzer waere nicht sinnvoll: dann liefe je Tastendruck
 *       ein eigener Aufruf, und die Antworten kaemen in falscher
 *       Reihenfolge zurueck.
 *       Zusaetzlich zaehlt jetzt auch das Verlassen eines Feldes (blur)
 *       als Anlass zu pruefen — wer den Betreff tippt und weiterspringt,
 *       sieht das Ergebnis sofort statt erst beim naechsten Zeichen.
 * v2.0: TACHO STATT BALKEN. Der Balken zeigte zwar den Wert, aber nicht,
 *       wie ein Messgeraet: man las eine Zahl. Jetzt ein halbrunder Tacho
 *       mit drei Zonen und einem Zeiger, der sich weich in die neue Lage
 *       dreht. Die Zonengrenzen sind dieselben wie im Backend (20 / 45) —
 *       eine Skala, die woanders endet als die Bewertung, waere gelogen.
 *       Die aktive Zone leuchtet, die beiden anderen bleiben blass.
 * v1.2: Zahl, Balken und Hinweise.
 * v1.1: Platzierung direkt hinter dem Textfeld.
 * v1.0: Spam-Ampel unter jedem Mail-Textfeld.
 *
 * Backend: POST /member/mail/spamcheck (MailSpamScoreService)
 * Werte: score 0..100 (klein = gut), level good|warn|bad, label, issues, stats.
 *
 * KLASSEN NICHT UMBENENNEN: member-ar-spam-guard.js liest den Wert aus
 * `.gl-arsp-n b` und die Gruende aus `.gl-arsp-u b`, um vor dem Speichern
 * zurueckzufragen. Beide Kennungen bleiben deshalb erhalten.
 *
 * NICHT BEI JEDEM TASTENDRUCK: geprueft wird knapp eine halbe Sekunde nach
 * der letzten Eingabe und nur, wenn sich der Inhalt wirklich geaendert hat.
 *
 * DER TACHO BLOCKIERT NICHTS. Er ist ein Hinweis.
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

  var DELAY = 450;
  var CX = 100, CY = 100, R = 76;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function styles() {
    if (document.getElementById('gl-arsp-styles')) return;
    var css =
      '.gl-arsp{margin-top:9px;padding:14px 12px 12px;border:1px solid #e2e8f0;' +
        'border-radius:13px;background:#fff;font-size:12.5px;line-height:1.5;color:#475569}' +
      '.gl-arsp-t{text-align:center}' +
      '.gl-arsp-svg{display:block;width:100%;max-width:210px;margin:0 auto}' +
      '.gl-arsp-nd{fill:#475569;transform-box:view-box;transform-origin:100px 100px;' +
        'transition:transform .55s cubic-bezier(.22,1.05,.36,1)}' +
      '.gl-arsp-e{font-size:9px;fill:#64748b;text-anchor:middle;font-weight:700}' +
      '.gl-arsp-n{display:inline-flex;align-items:baseline;gap:5px;margin-top:2px;' +
        'padding:4px 12px;border-radius:99px;background:#e2e8f0;color:#475569;' +
        'transition:background .3s,color .3s}' +
      '.gl-arsp-n b{font-size:22px;font-weight:800;line-height:1}' +
      '.gl-arsp-n i{font-size:10px;font-style:normal;font-weight:700;letter-spacing:.3px;' +
        'opacity:.9}' +
      '.gl-arsp-l{font-weight:800;color:#1e293b;font-size:13.5px;margin-top:7px}' +
      '.gl-arsp-s{font-size:11px;color:#64748b;margin-top:4px;text-align:center}' +
      '.gl-arsp.good .gl-arsp-n{background:#A7F3D0;color:#064E3B}' +
      '.gl-arsp.warn .gl-arsp-n{background:#FED7AA;color:#7C2D12}' +
      '.gl-arsp.bad  .gl-arsp-n{background:#FECACA;color:#7F1D1D}' +
      '.gl-arsp.good .gl-arsp-l,.gl-arsp.good .gl-arsp-nd{color:#047857;fill:#047857}' +
      '.gl-arsp.warn .gl-arsp-l,.gl-arsp.warn .gl-arsp-nd{color:#C2410C;fill:#C2410C}' +
      '.gl-arsp.bad  .gl-arsp-l,.gl-arsp.bad  .gl-arsp-nd{color:#B91C1C;fill:#B91C1C}' +
      '.gl-arsp-u{list-style:none;margin:12px 0 0;padding:0;text-align:left}' +
      '.gl-arsp-u li{padding:7px 0;border-top:1px solid #e2e8f0}' +
      '.gl-arsp-u b{display:block;color:#1e293b;font-size:12.5px;margin-bottom:2px}' +
      '.gl-arsp-u span{color:#64748b;font-size:11.5px}' +
      '@media(max-width:400px){.gl-arsp-svg{max-width:180px}.gl-arsp-n b{font-size:20px}}' +
      '@media(prefers-reduced-motion:reduce){.gl-arsp-nd{transition:none}}' +
      'body.gl-ar-dark .gl-arsp{background:#111C33;border-color:#1e2d4d;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-arsp-l,body.gl-ar-dark .gl-arsp-u b{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arsp-u span,body.gl-ar-dark .gl-arsp-s{color:#94a3b8}' +
      'body.gl-ar-dark .gl-arsp-n{background:#1e2d4d;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-arsp-u li{border-color:#1e2d4d}';
    var s = document.createElement('style');
    s.id = 'gl-arsp-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Punkt auf der Skala. 0 liegt links, 100 rechts, der Bogen ist halbrund. */
  function pt(v) {
    var th = (180 - v * 1.8) * Math.PI / 180;
    return [CX + R * Math.cos(th), CY - R * Math.sin(th)];
  }

  function arc(a, b, color, on) {
    var p0 = pt(a), p1 = pt(b);
    return '<path d="M' + p0[0].toFixed(1) + ' ' + p0[1].toFixed(1) +
      ' A' + R + ' ' + R + ' 0 0 1 ' + p1[0].toFixed(1) + ' ' + p1[1].toFixed(1) +
      '" fill="none" stroke="' + color + '" stroke-width="16" stroke-linecap="butt"' +
      ' opacity="' + (on ? '1' : '.4') + '"/>';
  }

  /**
   * Der Tacho. Die kleinen Luecken zwischen den Zonen liegen genau auf den
   * Schwellen 20 und 45 des Backends — man sieht, wo eine Stufe endet.
   * Gesaettigte Toene: blasse Zonen waren auf hellem Grund kaum zu sehen.
   */
  function gauge(level) {
    var z = [[0, 19, '#059669', 'good'], [21, 44, '#EA580C', 'warn'], [46, 100, '#DC2626', 'bad']];
    var h = '<svg class="gl-arsp-svg" viewBox="0 0 200 118" aria-hidden="true">';
    for (var i = 0; i < z.length; i++) h += arc(z[i][0], z[i][1], z[i][2], level === z[i][3]);
    h += '<text class="gl-arsp-e" x="24" y="116">0</text>' +
         '<text class="gl-arsp-e" x="176" y="116">100</text>' +
         '<g class="gl-arsp-nd"><path d="M100 95.5 L44 100 L100 104.5 Z"/>' +
         '<circle cx="100" cy="100" r="6.5"/></g></svg>';
    return h;
  }

  /** Zeiger von der alten in die neue Lage drehen, nicht springen lassen. */
  function point(box, sc) {
    var g = box.querySelector('.gl-arsp-nd');
    if (!g) return;
    var from = typeof box._deg === 'number' ? box._deg : 0;
    var to = sc * 1.8;
    g.style.transform = 'rotate(' + from + 'deg)';
    box._deg = to;
    if (from === to) return;
    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        if (g.isConnected) g.style.transform = 'rotate(' + to + 'deg)';
      });
    });
  }

  function clamp(v) {
    var n = parseInt(v, 10);
    if (isNaN(n)) n = 0;
    return Math.max(0, Math.min(100, n));
  }

  function render(box, r) {
    box.className = 'gl-arsp ' + (r.level || '');
    var sc = clamp(r.score);

    var st = r.stats || {};
    var w = parseInt(st.words, 10) || 0;
    var li = parseInt(st.links, 10) || 0;
    var meta = w + (w === 1 ? ' Wort' : ' W\u00f6rter') + ' \u00b7 ' +
      li + (li === 1 ? ' Link' : ' Links');

    var list = (r.issues || []).map(function (i) {
      return '<li><b>' + esc(i.title) + '</b><span>' + esc(i.hint) + '</span></li>';
    }).join('');

    box.innerHTML = '<div class="gl-arsp-t">' + gauge(r.level) +
        '<div class="gl-arsp-n"><b>' + sc + '</b><i>RISIKO</i></div>' +
        '<div class="gl-arsp-l">' + esc(r.label || '') + '</div>' +
      '</div>' +
      '<div class="gl-arsp-s">' + esc(meta) + '</div>' +
      (list ? '<ul class="gl-arsp-u">' + list + '</ul>' : '');

    point(box, sc);
  }

  function pending(box, text) {
    box.className = 'gl-arsp';
    box.innerHTML = '<div class="gl-arsp-t">' + gauge('') +
        '<div class="gl-arsp-n"><b>\u2013</b><i>RISIKO</i></div>' +
        '<div class="gl-arsp-l" style="font-weight:700;color:#64748b">' + esc(text) + '</div>' +
      '</div>';
    // Der Zeiger bleibt stehen, wo er war — er soll nicht bei jedem
    // Tastendruck auf Null zurueckfallen.
    point(box, (typeof box._deg === 'number' ? box._deg : 0) / 1.8);
  }

  async function run(set, box) {
    var bodyEl = document.getElementById(set.body);
    var subEl = document.getElementById(set.subject);
    if (!bodyEl) return;

    var body = bodyEl.value || '';
    var sub = subEl ? (subEl.value || '') : '';
    var key = sub + '\u0000' + body;

    if (!body.trim() && !sub.trim()) {
      box._deg = 0;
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
    box._deg = 0;
    // Klicks im Kasten duerfen die Blaetter nicht schliessen.
    box.addEventListener('click', function (e) { e.stopPropagation(); });

    // Direkt hinter das Textfeld. NICHT an das Elternelement anhaengen —
    // das ist der gesamte Rumpf des Blattes, der Tacho laege dann unter
    // der Knopfleiste.
    el.insertAdjacentElement('afterend', box);

    var t = null;
    var kick = function () {
      clearTimeout(t);
      t = setTimeout(function () { run(set, box); }, DELAY);
    };
    // blur zusaetzlich zu input: beim Feldwechsel soll nicht erst der
    // naechste Tastendruck die Pruefung ausloesen.
    el.addEventListener('input', kick);
    el.addEventListener('blur', kick);
    var sub = document.getElementById(set.subject);
    if (sub) {
      sub.addEventListener('input', kick);
      sub.addEventListener('blur', kick);
    }

    // Erstpruefung, falls das Feld schon Inhalt hat.
    setTimeout(function () { run(set, box); }, 400);
  }

  setInterval(function () {
    for (var i = 0; i < SETS.length; i++) attach(SETS[i]);
  }, 800);
})();
