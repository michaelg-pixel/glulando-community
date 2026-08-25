/**
 * member-hermes-avatar.js v1.0 (25.08.2026)
 *
 * Eigenes Bild fuer Hermes. Wer den Agenten selbst gestaltet, behandelt
 * ihn anders — das ist der billigste Bindungshebel, den wir haben.
 *
 * ZWISCHENLOESUNG, BEWUSST: Das Bild liegt als verkleinertes Datenbild im
 * localStorage, nicht auf dem Server. Es gibt noch keine Tabelle
 * member_agent_state und keinen Hermes-Endpunkt — ein Upload ins Nichts
 * waere schlimmer als eine ehrliche lokale Ablage.
 *
 * FOLGE: Das Bild gilt nur auf diesem Geraet. Sobald der Hermes-Endpunkt
 * steht, wird derselbe Wert einmalig hochgeladen; die Schnittstelle
 * (get/set) ist dafuer schon getrennt gehalten.
 *
 * GROESSE: 160x160, JPEG 0.82 — rund 10-20 KB. Das passt in den
 * localStorage, ohne andere Daten zu verdraengen. Ohne Verkleinerung
 * waere ein Handyfoto 3-5 MB und wuerde das Kontingent sprengen.
 *
 * Kein MutationObserver. Der Knopf wird per setInterval nachgezogen.
 */
(function () {
  'use strict';

  var LS = 'gl_hermes_av_v1';
  var MAX_IN = 12 * 1024 * 1024;   // Rohdatei
  var SIZE = 160;

  function get() {
    try { return localStorage.getItem(LS) || ''; } catch (e) { return ''; }
  }
  function set(v) {
    try {
      if (v) localStorage.setItem(LS, v);
      else localStorage.removeItem(LS);
    } catch (e) { /* Kontingent voll — still, Roboter bleibt */ }
    redraw();
  }

  /** Kugeln neu zeichnen lassen: Markierung weg, orb-v2 macht den Rest. */
  function redraw() {
    var l = document.querySelectorAll('.gl-hz-orb[data-hz2]');
    for (var i = 0; i < l.length; i++) l[i].removeAttribute('data-hz2');
    paintBtn();
  }

  // ── Zeichnung ueberschreiben ─────────────────────────────────────
  var _wrapped = false;
  function wrapArt() {
    var a = window.GLHermesArt;
    if (!a || _wrapped || typeof a.svg !== 'function') return false;
    _wrapped = true;
    var orig = a.svg;

    a.svg = function (uid, bot) {
      var av = get();
      // Ohne Bild oder in der Miniatur bleibt alles wie gehabt.
      if (!av || bot === false) return orig(uid, bot);

      // Glaskoerper ohne Roboter holen und das Bild hineinsetzen.
      var base = orig(uid, false);
      var id = 'glav' + String(uid || 'a');
      var img =
        '<defs><clipPath id="' + id + '">' +
          '<circle cx="50" cy="50" r="33"/></clipPath></defs>' +
        '<image href="' + av + '" x="17" y="17" width="66" height="66" ' +
          'preserveAspectRatio="xMidYMid slice" clip-path="url(#' + id + ')" ' +
          'class="gl-hz-bot"/>' +
        '<circle cx="50" cy="50" r="33" fill="none" stroke="var(--hz-edge,#C4B5FD)" ' +
          'stroke-opacity=".8" stroke-width="1.2"/>';
      return base.replace('</svg>', img + '</svg>');
    };
    redraw();
    return true;
  }

  // ── Verkleinern ──────────────────────────────────────────────────
  /** Quadratischer Ausschnitt aus der Mitte, danach 160x160. */
  function shrink(file, done) {
    var r = new FileReader();
    r.onload = function () {
      var im = new Image();
      im.onload = function () {
        var side = Math.min(im.width, im.height);
        var sx = (im.width - side) / 2;
        var sy = (im.height - side) / 2;
        var c = document.createElement('canvas');
        c.width = SIZE;
        c.height = SIZE;
        var g = c.getContext('2d');
        g.drawImage(im, sx, sy, side, side, 0, 0, SIZE, SIZE);
        try { done(c.toDataURL('image/jpeg', 0.82)); }
        catch (e) { done(null); }
      };
      im.onerror = function () { done(null); };
      im.src = r.result;
    };
    r.onerror = function () { done(null); };
    r.readAsDataURL(file);
  }

  function toast(msg, bad) {
    if (typeof Toast === 'undefined') return;
    if (bad && Toast.error) Toast.error(msg);
    else if (Toast.success) Toast.success(msg);
  }

  function pick() {
    var inp = document.createElement('input');
    inp.type = 'file';
    inp.accept = 'image/*';
    inp.style.display = 'none';
    inp.addEventListener('change', function () {
      var f = inp.files && inp.files[0];
      inp.remove();
      if (!f) return;
      if (f.size > MAX_IN) { toast('Bild ist zu gro\u00df (max. 12 MB)', true); return; }
      shrink(f, function (data) {
        if (!data) { toast('Bild konnte nicht gelesen werden', true); return; }
        set(data);
        toast('Bild \u00fcbernommen');
      });
    });
    document.body.appendChild(inp);
    inp.click();
  }

  // ── Knopf im Overlay ─────────────────────────────────────────────
  function styles() {
    if (document.getElementById('gl-hzav-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-hzav-css';
    s.textContent =
      '.gl-hz-avrow{display:flex;gap:14px;justify-content:center;margin-top:2px}' +
      '.gl-hz-avrow button{background:none;border:0;color:rgba(255,255,255,.5);' +
        'font-size:12px;font-family:inherit;cursor:pointer;padding:10px 4px;' +
        'text-decoration:underline;text-underline-offset:3px}' +
      '.gl-hz-avrow button:hover{color:rgba(255,255,255,.85)}';
    document.head.appendChild(s);
  }

  function paintBtn() {
    var ov = document.getElementById('gl-hz-ov');
    if (!ov) return;
    var row = ov.querySelector('.gl-hz-avrow');
    var has = !!get();

    if (!row) {
      var skip = ov.querySelector('.gl-hz-skip');
      if (!skip) return;
      row = document.createElement('div');
      row.className = 'gl-hz-avrow';
      // Vor "Spaeter entscheiden": Gestalten steht ueber Aufschieben.
      skip.parentNode.insertBefore(row, skip);
      row.addEventListener('click', function (e) {
        var b = e.target.closest ? e.target.closest('[data-av]') : null;
        if (!b) return;
        if (b.getAttribute('data-av') === 'del') { set(''); toast('Bild entfernt'); }
        else pick();
      });
    }

    var want = '<button type="button" data-av="new">' +
      (has ? 'Anderes Bild' : 'Eigenes Bild') + '</button>' +
      (has ? '<button type="button" data-av="del">Zur\u00fccksetzen</button>' : '');
    if (row.innerHTML !== want) row.innerHTML = want;
  }

  // Nach aussen, damit der spaetere Hermes-Endpunkt denselben Wert
  // uebernehmen kann, ohne diese Datei anzufassen.
  window.GLHermesAvatar = { get: get, set: set, pick: pick };

  styles();
  var tries = 0;
  var iv = setInterval(function () {
    if (wrapArt() || ++tries > 40) clearInterval(iv);
  }, 300);
  setInterval(paintBtn, 500);
})();
