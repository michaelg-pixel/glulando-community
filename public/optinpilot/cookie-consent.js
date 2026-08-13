/**
 * OptinPilot – Standalone Cookie-Consent (TDDDG §25 / DSGVO Art. 7)
 * Fuer die statischen Landingpages /optinpilot/ und /optinpilot/partner.
 * Kein SPA, kein scripts.json – wird per <script defer> direkt eingebunden.
 *
 * Rechtliche Eckpunkte:
 *  - Marketing-Skripte (Meta-Pixel) laden NUR nach aktiver Einwilligung
 *  - Ablehnen ist auf der 1. Ebene gleichwertig sichtbar (kein Dark Pattern)
 *  - Widerruf jederzeit ueber Footer-Link "Cookie-Einstellungen"
 *  - Einwilligung wird mit Zeitstempel + Version protokolliert (localStorage)
 *
 * 13.08.2026 – v2: eigene Kategorie "partner" fuer die Affiliate-/
 * Provisionszuordnung (gl-ds24-aff.js). Bewusst getrennt vom Meta-Pixel,
 * weil es ein anderer Zweck ist: Zuordnung eines Verkaufs zum werbenden
 * Partner, nicht Reichweitenmessung. Ohne diese Einwilligung wird nichts
 * gespeichert (kein Cookie, kein localStorage).
 * KEIN VERSION-Bump: Altbestaende haben kein "partner"-Feld und erben den
 * Marketing-Wert, sonst muesste jeder Besucher erneut entscheiden.
 *
 * Integration Meta-Pixel (spaeter):
 *   window.addEventListener('gl:consent', function(e){
 *     if (e.detail.marketing) { ...Pixel-Snippet hier laden... }
 *   });
 */
(function () {
  'use strict';

  var KEY = 'gl_op_consent';
  var VERSION = 1;
  var PRIVACY_URL = 'https://glulando.de/legal/datenschutz';
  var IMPRINT_URL = 'https://glulando.de/legal/impressum';
  var ID = 'gl-op-cc';

  /* ---------- State ---------- */

  function read() {
    try {
      var raw = localStorage.getItem(KEY);
      if (!raw) return null;
      var o = JSON.parse(raw);
      if (!o || o.v !== VERSION) return null;
      // Altbestand ohne eigene Partner-Entscheidung: erbt Marketing
      if (typeof o.partner !== 'boolean') o.partner = !!o.marketing;
      return o;
    } catch (e) { return null; }
  }

  function write(marketing, partner) {
    var o = {
      v: VERSION,
      marketing: !!marketing,
      partner: !!partner,
      ts: new Date().toISOString()
    };
    try { localStorage.setItem(KEY, JSON.stringify(o)); } catch (e) {}
    window.glConsent = o;
    try {
      window.dispatchEvent(new CustomEvent('gl:consent', { detail: o }));
    } catch (e) {}
  }

  /* ---------- Styles ---------- */

  var CSS = [
    '#' + ID + '{position:fixed;left:0;right:0;bottom:0;z-index:9998;padding:16px 16px calc(16px + env(safe-area-inset-bottom));background:rgba(7,11,18,.97);backdrop-filter:blur(10px);border-top:1px solid #1e2a40;color:#eaf0fa;font-size:14px;line-height:1.55}',
    '#' + ID + ' .cc-in{max-width:1080px;margin:0 auto;display:grid;gap:14px}',
    '@media(min-width:820px){#' + ID + ' .cc-in{grid-template-columns:1fr auto;align-items:center;gap:24px}}',
    '#' + ID + ' h2{margin:0 0 6px;font-size:15px;font-weight:800;color:#fff;letter-spacing:-.01em}',
    '#' + ID + ' p{margin:0;color:#9aa8c0;font-size:13.5px}',
    '#' + ID + ' a{color:#38bdf8}',
    '#' + ID + ' .cc-btns{display:grid;gap:10px;grid-template-columns:1fr 1fr}',
    '@media(min-width:820px){#' + ID + ' .cc-btns{grid-template-columns:auto auto auto}}',
    '#' + ID + ' .cc-more{grid-column:1/-1}',
    '@media(min-width:820px){#' + ID + ' .cc-more{grid-column:auto}}',
    '.cc-b{min-height:46px;padding:12px 18px;border-radius:10px;font-weight:700;font-size:14px;cursor:pointer;border:1px solid transparent;font-family:inherit;white-space:nowrap}',
    '.cc-b-ok{background:#22c55e;color:#06210f}',
    '.cc-b-no{background:#1b2436;color:#eaf0fa;border-color:#2b3a55}',
    '.cc-b-set{background:transparent;color:#9aa8c0;text-decoration:underline}',
    '.cc-b:hover{filter:brightness(1.08)}',
    '#gl-op-cc-ov{position:fixed;inset:0;z-index:9999;background:rgba(3,6,12,.72);display:flex;align-items:center;justify-content:center;padding:16px;overflow-y:auto}',
    '#gl-op-cc-ov .cc-box{background:#121a2b;border:1px solid #1e2a40;border-radius:16px;padding:22px;max-width:460px;width:100%;color:#eaf0fa;box-shadow:0 24px 60px -20px rgba(0,0,0,.9)}',
    '#gl-op-cc-ov h2{margin:0 0 4px;font-size:17px;font-weight:800;color:#fff}',
    '#gl-op-cc-ov .cc-row{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;padding:14px 0;border-bottom:1px solid #1e2a40}',
    '#gl-op-cc-ov .cc-row:last-of-type{border-bottom:0}',
    '#gl-op-cc-ov .cc-row b{display:block;font-size:14px;margin-bottom:2px}',
    '#gl-op-cc-ov .cc-row span{font-size:12.5px;color:#9aa8c0}',
    '#gl-op-cc-ov .cc-fix{font-size:12px;color:#7d8aa1;white-space:nowrap;padding-top:2px}',
    '.cc-sw{position:relative;flex:0 0 auto;width:48px;height:28px;cursor:pointer}',
    '.cc-sw input{position:absolute;opacity:0;width:100%;height:100%;margin:0;cursor:pointer}',
    '.cc-sw i{position:absolute;inset:0;background:#2b3a55;border-radius:999px;transition:background .18s;pointer-events:none}',
    '.cc-sw i::after{content:"";position:absolute;top:3px;left:3px;width:22px;height:22px;background:#fff;border-radius:50%;transition:transform .18s}',
    '.cc-sw input:checked + i{background:#22c55e}',
    '.cc-sw input:checked + i::after{transform:translateX(20px)}',
    '.cc-sw input:focus-visible + i{outline:2px solid #38bdf8;outline-offset:2px}'
  ].join('');

  function injectCss() {
    if (document.getElementById('gl-op-cc-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-op-cc-css';
    s.textContent = CSS;
    document.head.appendChild(s);
  }

  /* ---------- Banner (Ebene 1) ---------- */

  function removeBanner() {
    var el = document.getElementById(ID);
    if (el && el.parentNode) el.parentNode.removeChild(el);
    document.body.style.removeProperty('padding-bottom');
  }

  function showBanner() {
    if (document.getElementById(ID)) return;
    injectCss();

    var bar = document.createElement('div');
    bar.id = ID;
    bar.setAttribute('role', 'dialog');
    bar.setAttribute('aria-modal', 'false');
    bar.setAttribute('aria-label', 'Cookie-Hinweis');
    bar.innerHTML =
      '<div class="cc-in">' +
        '<div>' +
          '<h2>Cookies &amp; Reichweitenmessung</h2>' +
          '<p>Technisch notwendige Cookies setzen wir immer. Zusätzlich möchten wir Cookies für Marketing und Reichweitenmessung verwenden (u.&nbsp;a. Meta-Pixel) sowie für die Zuordnung einer Empfehlung zum werbenden Partner. Dabei können Daten in die USA übertragen werden. Die Einwilligung ist freiwillig und jederzeit widerrufbar. Mehr dazu in der <a href="' + PRIVACY_URL + '" target="_blank" rel="noopener">Datenschutzerklärung</a>.</p>' +
        '</div>' +
        '<div class="cc-btns">' +
          '<button type="button" class="cc-b cc-b-ok" data-cc="all">Alle akzeptieren</button>' +
          '<button type="button" class="cc-b cc-b-no" data-cc="none">Nur notwendige</button>' +
          '<button type="button" class="cc-b cc-b-set cc-more" data-cc="settings">Einstellungen</button>' +
        '</div>' +
      '</div>';
    document.body.appendChild(bar);

    // Sticky-CTA-Bar der Seite nicht ueberdecken
    try {
      document.body.style.paddingBottom = bar.offsetHeight + 'px';
    } catch (e) {}

    bar.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-cc]') : null;
      if (!b) return;
      var a = b.getAttribute('data-cc');
      if (a === 'all') { write(true, true); removeBanner(); }
      else if (a === 'none') { write(false, false); removeBanner(); }
      else if (a === 'settings') { openSettings(); }
    });
  }

  /* ---------- Einstellungen (Ebene 2) ---------- */

  function openSettings() {
    injectCss();
    if (document.getElementById('gl-op-cc-ov')) return;
    var cur = read();

    var ov = document.createElement('div');
    ov.id = 'gl-op-cc-ov';
    ov.setAttribute('role', 'dialog');
    ov.setAttribute('aria-modal', 'true');
    ov.setAttribute('aria-label', 'Cookie-Einstellungen');
    ov.innerHTML =
      '<div class="cc-box">' +
        '<h2>Cookie-Einstellungen</h2>' +
        '<p style="margin:0 0 8px;color:#9aa8c0;font-size:13px">Du entscheidest, was gesetzt werden darf.</p>' +
        '<div class="cc-row">' +
          '<div><b>Notwendig</b><span>Sicherheit, Formularfunktion und Speicherung deiner Cookie-Entscheidung.</span></div>' +
          '<div class="cc-fix">Immer aktiv</div>' +
        '</div>' +
        '<div class="cc-row">' +
          '<div><b>Marketing &amp; Reichweitenmessung</b><span>Meta-Pixel. Misst, welche Anzeige zur Anmeldung geführt hat. Datenübermittlung in die USA möglich.</span></div>' +
          '<label class="cc-sw"><input type="checkbox" id="cc-mk" ' + (cur && cur.marketing ? 'checked' : '') + ' aria-label="Marketing erlauben"><i></i></label>' +
        '</div>' +
        '<div class="cc-row">' +
          '<div><b>Partnerprogramm</b><span>Merkt sich, über welchen Partner du hergekommen bist, damit dessen Empfehlung bei einem späteren Kauf zugeordnet werden kann. Keine Werbeprofile.</span></div>' +
          '<label class="cc-sw"><input type="checkbox" id="cc-pt" ' + (cur && cur.partner ? 'checked' : '') + ' aria-label="Partnerprogramm erlauben"><i></i></label>' +
        '</div>' +
        '<div style="display:grid;gap:10px;grid-template-columns:1fr 1fr;margin-top:18px">' +
          '<button type="button" class="cc-b cc-b-ok" data-cc="save">Auswahl speichern</button>' +
          '<button type="button" class="cc-b cc-b-no" data-cc="allmodal">Alle akzeptieren</button>' +
        '</div>' +
        '<p style="margin:14px 0 0;font-size:12px;color:#7d8aa1;text-align:center">' +
          '<a href="' + PRIVACY_URL + '" target="_blank" rel="noopener">Datenschutz</a> &middot; ' +
          '<a href="' + IMPRINT_URL + '" target="_blank" rel="noopener">Impressum</a>' +
        '</p>' +
      '</div>';
    document.body.appendChild(ov);

    var mk = ov.querySelector('#cc-mk');
    var pt = ov.querySelector('#cc-pt');

    function done(marketing, partner) {
      write(marketing, partner);
      if (ov.parentNode) ov.parentNode.removeChild(ov);
      removeBanner();
    }

    ov.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-cc]') : null;
      if (b) {
        if (b.getAttribute('data-cc') === 'save') return done(!!(mk && mk.checked), !!(pt && pt.checked));
        if (b.getAttribute('data-cc') === 'allmodal') return done(true, true);
      }
      if (e.target === ov && read()) { ov.parentNode.removeChild(ov); }
    });

    document.addEventListener('keydown', function esc(e) {
      if (e.key !== 'Escape') return;
      document.removeEventListener('keydown', esc);
      if (ov.parentNode && read()) ov.parentNode.removeChild(ov);
    });
  }

  /* ---------- Public API ---------- */

  window.glCookieSettings = openSettings;

  /* ---------- Boot ---------- */

  function boot() {
    var cur = read();
    if (cur) {
      window.glConsent = cur;
      try { window.dispatchEvent(new CustomEvent('gl:consent', { detail: cur })); } catch (e) {}
    } else {
      showBanner();
    }

    document.addEventListener('click', function (e) {
      var t = e.target.closest ? e.target.closest('[data-gl-cookie-settings]') : null;
      if (!t) return;
      e.preventDefault();
      openSettings();
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
