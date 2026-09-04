/**
 * member-ar-flow-live-patch.js v1.1 (04.09.2026)
 * v1.1: KEINE DOPPELTE ABFRAGE BEIM OEFFNEN. Die erste Fassung holte den
 *       Graphen sofort noch einmal, obwohl die Buehne ihn gerade erst
 *       geladen hatte. Die Zahlen stehen bereits in S.flow — von dort
 *       kommen sie jetzt, und die erste eigene Abfrage laeuft erst nach
 *       zwanzig Sekunden.
 *
 * Lebende Zahlen auf der Buehne: wie viele Kontakte gerade in einem Element
 * stehen, wie viele eingestiegen sind, und ob jemand gekauft hat.
 *
 * WAS VORHER FEHLTE: die Kennzahlen kamen genau einmal — beim Oeffnen der
 * Buehne. Wer sie sehen wollte, musste die Kampagne schliessen und neu
 * oeffnen. Und Kaeufe standen nirgends.
 *
 * WARUM NEU ZEICHNEN STATT DIE CHIPS EINZUSETZEN: die Kastenhoehe haengt
 * vom Inhalt ab (member-ar-canvas.js, hOf). Ein nachtraeglich eingesetzter
 * Chip wuerde bei der Sequenz unter den Rand rutschen — der Kasten hat
 * overflow:hidden, man saehe es nicht einmal.
 *
 * WARUM NIE WAEHREND EINER BERUEHRUNG: das Neuzeichnen ersetzt die
 * Zeichenflaeche samt Zeigerfang. Mitten in einem Zug waere der Kasten
 * unter dem Finger weg und der Zug haengengeblieben — genau der Fehler,
 * den member-ar-canvas.js v1.7 behoben hat.
 *
 * WARUM NUR ALLE 20 SEKUNDEN: die Antwort traegt den ganzen Graphen. Im
 * Sekundentakt waere das auf dem Telefon spuerbar, und die Zahlen aendern
 * sich ohnehin im Minutentakt.
 *
 * Kein MutationObserver — Intervall mit Wachflagge.
 */
(function () {
  'use strict';

  var EVERY = 20000;

  var curS = null;      // Zustand der offenen Buehne (aus GLArCanvas.render)
  var last = 0;         // Zeitpunkt der letzten Abfrage
  var busy = false;
  var pressed = false;  // Finger oder Maus unten
  var wrapped = false;
  var purch = null;

  document.addEventListener('pointerdown', function () { pressed = true; }, true);
  document.addEventListener('pointerup', function () { pressed = false; }, true);
  document.addEventListener('pointercancel', function () { pressed = false; }, true);

  function styles() {
    if (document.getElementById('gl-arlv-styles')) return;
    var css =
      '.gl-arlv{display:flex;align-items:center;gap:6px;font-size:11.5px;font-weight:700;' +
        'color:#155E75;background:#ECFEFF;border-radius:99px;padding:5px 10px;' +
        'white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:52vw}' +
      '.gl-arlv.buy{color:#166534;background:#DCFCE7}' +
      '@media(max-width:560px){.gl-arlv{font-size:11px;padding:5px 8px;max-width:60vw}}' +
      'body.gl-ar-dark .gl-arlv{background:rgba(34,211,238,.16);color:#a5f3fc}' +
      'body.gl-ar-dark .gl-arlv.buy{background:rgba(22,163,74,.20);color:#bbf7d0}';
    var s = document.createElement('style');
    s.id = 'gl-arlv-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Kurzfassung aller Zahlen — nur daran wird ein Neuzeichnen entschieden. */
  function sig(S) {
    var out = [];
    (S.nodes || []).forEach(function (n) {
      var s = n.stats;
      if (!s) return;
      out.push(n.key + ':' + [s.sent, s.opened, s.clicked, s.active, s.passed, s.yes].join('/'));
    });
    return out.join('|');
  }

  function merge(S, nodes) {
    var map = {};
    (nodes || []).forEach(function (n) { if (n && n.key) map[n.key] = n.stats || null; });
    (S.nodes || []).forEach(function (n) {
      var s = map[n.key];
      // Bewusst loeschen, wenn nichts mehr kommt: eine stehengebliebene
      // alte Zahl waere schlimmer als gar keine.
      if (s) n.stats = s; else if (n.stats) delete n.stats;
    });
  }

  function ago(iso) {
    var t = Date.parse(String(iso || '').replace(' ', 'T'));
    if (!t) return '';
    var m = Math.floor((Date.now() - t) / 60000);
    if (m < 1) return 'gerade eben';
    if (m < 60) return 'vor ' + m + ' Min';
    var h = Math.floor(m / 60);
    if (h < 24) return 'vor ' + h + ' Std';
    return 'vor ' + Math.floor(h / 24) + ' Tagen';
  }

  function barText(S) {
    var inFlow = 0;
    (S.nodes || []).forEach(function (n) {
      if (n.stats && typeof n.stats.active === 'number') inFlow += n.stats.active;
    });
    var t = inFlow + (inFlow === 1 ? ' Kontakt' : ' Kontakte') + ' im Ablauf';
    if (!purch) return t;
    if (!purch.total) return t + ' \u00b7 noch kein Kauf verbucht';
    var k = purch.today ? (purch.today + ' Kauf' + (purch.today === 1 ? '' : 'e') + ' heute')
                        : ('letzter Kauf ' + ago(purch.last_at));
    return t + ' \u00b7 \uD83D\uDCB3 ' + k;
  }

  /**
   * Die Leiste sitzt in der Fussleiste der Buehne, nicht auf der Flaeche:
   * dort waere sie beim Verschieben staendig im Weg und muesste jedes
   * Neuzeichnen ueberstehen.
   */
  function bar(S) {
    var foot = document.querySelector('.gl-arst-foot');
    if (!foot) return;
    styles();
    var el = document.getElementById('gl-arlv');
    if (!el) {
      el = document.createElement('span');
      el.id = 'gl-arlv';
      el.className = 'gl-arlv';
      var sp = foot.querySelector('.sp');
      foot.insertBefore(el, sp || null);
    }
    var txt = barText(S);
    if (el.textContent !== txt) el.textContent = txt;
    el.classList.toggle('buy', !!(purch && purch.today));
  }

  function pull() {
    if (busy || !curS || !curS.id || typeof API === 'undefined') return;
    busy = true;
    last = Date.now();
    Promise.resolve(API.get('/member/autoresponder/flows/' + curS.id))
      .then(function (r) {
        busy = false;
        var S = curS;
        // Die Buehne kann in der Zwischenzeit geschlossen oder gewechselt
        // worden sein — dann gehoert die Antwort nicht mehr hierher.
        if (!S || !r || !r.flow || !document.querySelector('.gl-arst')) return;
        if (r.flow.purchases) purch = r.flow.purchases;
        var before = sig(S);
        merge(S, r.flow.nodes);
        bar(S);
        if (sig(S) !== before && !pressed && typeof S.draw === 'function') S.draw();
      })
      .catch(function () { busy = false; });
  }

  function watch() {
    if (!wrapped && window.GLArCanvas && window.GLArCanvas.render) {
      wrapped = true;
      var orig = window.GLArCanvas.render;
      // Der einzige verlaessliche Zugang zum Zustand der Buehne: sie
      // zeichnet ueber diesen Aufruf, und zwar bei jeder Aenderung.
      window.GLArCanvas.render = function (host, S) {
        if (S && S.id !== (curS && curS.id)) {
          // Die Buehne hat den Graphen gerade geladen — die Zahlen daraus
          // reichen fuer die naechsten zwanzig Sekunden.
          purch = (S.flow && S.flow.purchases) || null;
          last = Date.now();
        }
        curS = S;
        return orig.apply(this, arguments);
      };
    }
    if (!document.querySelector('.gl-arst')) { curS = null; return; }
    if (!curS) return;
    bar(curS);
    if (Date.now() - last >= EVERY) pull();
  }

  setInterval(watch, 1000);
})();
