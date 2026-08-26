/**
 * member-autoresponder-form.js v1.0 (26.08.2026)
 *
 * Bereich "Anmeldeformular": fertiger Einbettungscode fuer die Seite des
 * Kunden. Backend: GET /api/v1/member/autoresponder/form
 *
 * WARUM CODE ZUM KOPIEREN statt eines gehosteten Formulars: der Kunde hat
 * schon eine Seite. Ein zweiter Link waere ein Bruch im Ablauf, der Code
 * laeuft dort, wo seine Besucher ohnehin sind — und funktioniert in
 * WordPress, Baukaesten und purem HTML gleichermassen.
 *
 * DER CODE ENTHAELT DIE HONIGFALLE (verstecktes Feld "website"). Sie kostet
 * nichts und haelt einen Grossteil automatischer Eintraege fern. Wer sie
 * aus dem Code loescht, macht sein Formular angreifbar — deshalb steht sie
 * mit Kommentar drin.
 *
 * Eigenes CSS (Praefix gl-frm-) fuer den Direktaufruf. Kein
 * MutationObserver (CPU-Freeze).
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/formular';
  var API_BASE = '/member/autoresponder/form';
  var _d = null;

  function G() { return window.GLAutoresponder || {}; }

  function esc(s) {
    var g = G();
    if (g.esc) return g.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function nav(p) {
    var g = G();
    if (g.nav) g.nav(p);
    else if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(p);
    else location.href = p;
  }

  function styles() {
    if (document.getElementById('gl-frm-styles')) return;
    var css =
      '.gl-frm-wrap{max-width:640px;margin:0 auto;padding:16px}' +
      '.gl-frm-h1{font-size:19px;font-weight:700;margin:0 0 12px;color:var(--text,#1e293b)}' +
      '.gl-frm-card{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:14px;margin-bottom:12px}' +
      '.gl-frm-lead{font-size:13.5px;line-height:1.65;color:var(--text-muted,#64748b);margin:0}' +
      '.gl-frm-lbl{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--text-muted,#94a3b8);margin:14px 0 5px}' +
      '.gl-frm-lbl:first-child{margin-top:0}' +
      '.gl-frm-in{width:100%;box-sizing:border-box;padding:12px 13px;font-size:16px;font-family:inherit;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:11px;background:var(--card-bg,#fff);color:var(--text,#0f172a)}' +
      '.gl-frm-in:focus{outline:2px solid #22D3EE;outline-offset:-1px}' +
      '.gl-frm-hint{font-size:11.5px;line-height:1.6;color:var(--text-muted,#94a3b8);margin-top:6px}' +
      '.gl-frm-code{background:#0B1220;color:#e2e8f0;border-radius:11px;padding:13px;overflow-x:auto;' +
        'font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11.5px;line-height:1.65;' +
        'white-space:pre;margin:0;-webkit-overflow-scrolling:touch}' +
      '.gl-frm-btn{width:100%;background:#0891B2;color:#fff;border:0;font-weight:700;font-size:14.5px;' +
        'padding:13px;border-radius:11px;cursor:pointer;font-family:inherit;margin-top:10px}' +
      '.gl-frm-btn.ghost{background:transparent;color:#0E7490;border:1px solid var(--border,#e2e8f0)}' +
      '.gl-frm-st{display:flex;gap:9px;align-items:flex-start;font-size:12.5px;line-height:1.6;' +
        'border-radius:11px;padding:11px 12px;margin-bottom:12px}' +
      '.gl-frm-st.ok{background:#ECFEFF;color:#155E75}.gl-frm-st.no{background:#FFF7ED;color:#9A3412}' +
      '.gl-frm-steps{font-size:13px;line-height:1.75;color:var(--text-muted,#64748b);margin:0;padding-left:18px}' +
      '.gl-frm-empty{padding:40px 18px;text-align:center;font-size:14px;line-height:1.6;color:var(--text-muted,#94a3b8)}' +
      'body.gl-ar-dark .gl-frm-h1{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-frm-card{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-frm-in{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-frm-st.ok{background:rgba(34,211,238,.16);color:#a5f3fc}' +
      'body.gl-ar-dark .gl-frm-st.no{background:rgba(245,158,11,.16);color:#fcd34d}';
    var s = document.createElement('style');
    s.id = 'gl-frm-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Einbettungscode ──────────────────────────────────────────────
  function val(id) {
    var el = document.getElementById(id);
    return el ? (el.value || '').trim() : '';
  }

  /** Der Code wird als reiner Text erzeugt und erst beim Anzeigen maskiert. */
  function snippet() {
    var url = (_d && _d.endpoint) || '';
    var tag = val('gl-frm-tag').toLowerCase().replace(/[^a-z0-9_\-]/g, '');
    var src = val('gl-frm-src').replace(/['"\\]/g, '');
    var q = "'";

    return '' +
'<form id="gl-optin">\n' +
'  <input type="email" name="email" placeholder="E-Mail-Adresse" required>\n' +
'  <input type="text" name="name" placeholder="Vorname">\n' +
'  <!-- Bitte stehen lassen: faengt automatische Eintraege ab -->\n' +
'  <input type="text" name="website" tabindex="-1" autocomplete="off" style="display:none">\n' +
'  <button type="submit">Eintragen</button>\n' +
'  <p id="gl-optin-msg"></p>\n' +
'</form>\n' +
'<script>\n' +
'document.getElementById(' + q + 'gl-optin' + q + ').addEventListener(' + q + 'submit' + q + ', function (e) {\n' +
'  e.preventDefault();\n' +
'  var f = e.target, m = document.getElementById(' + q + 'gl-optin-msg' + q + ');\n' +
'  m.textContent = ' + q + 'Wird gesendet\u2026' + q + ';\n' +
'  fetch(' + q + url + q + ', {\n' +
'    method: ' + q + 'POST' + q + ',\n' +
'    headers: { ' + q + 'Content-Type' + q + ': ' + q + 'application/json' + q + ' },\n' +
'    body: JSON.stringify({\n' +
'      email: f.email.value, name: f.name.value, website: f.website.value,\n' +
'      tag: ' + q + tag + q + ', source: ' + q + src + q + '\n' +
'    })\n' +
'  }).then(function (r) { return r.json(); })\n' +
'    .then(function (d) {\n' +
'      m.textContent = (d && d.message) || ' + q + 'Bitte best\u00e4tige den Link in deiner E-Mail.' + q + ';\n' +
'      f.reset();\n' +
'    })\n' +
'    .catch(function () { m.textContent = ' + q + 'Gerade nicht m\u00f6glich. Bitte sp\u00e4ter erneut.' + q + '; });\n' +
'});\n' +
'<' + '/script>';
  }

  function paintCode() {
    var box = document.getElementById('gl-frm-code');
    if (box) box.textContent = snippet();
  }

  function copy(btn) {
    var text = snippet();
    function done() {
      var old = btn.textContent;
      btn.textContent = 'Kopiert';
      setTimeout(function () { btn.textContent = old; }, 1400);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () { fallback(text, done); });
    } else fallback(text, done);
  }

  function fallback(text, done) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.cssText = 'position:fixed;top:-2000px;opacity:0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); done(); } catch (e) { /* still */ }
    ta.remove();
  }

  // ── Ansicht ──────────────────────────────────────────────────────
  function status(d) {
    if (d.send_ready) {
      return '<div class="gl-frm-st ok"><span>\u2713</span><span><b>Bereit.</b> ' +
        'Bestätigungsmails gehen über ' + esc(d.domain) + ' raus.</span></div>';
    }
    return '<div class="gl-frm-st no"><span>!</span><span><b>Noch nicht einsatzbereit.</b> ' +
      esc(d.reason || 'Bitte Einrichtung abschließen.') + ' Das Formular nimmt Anmeldungen ' +
      'zwar schon entgegen, die Bestätigungsmail kann aber nicht raus.</span></div>';
  }

  function view(root, d) {
    root.innerHTML = '<div class="gl-frm-wrap">' +
      '<h1 class="gl-frm-h1">Anmeldeformular</h1>' +
      status(d) +

      '<div class="gl-frm-card"><p class="gl-frm-lead">Setze diesen Code auf deine Seite. ' +
        'Wer sich einträgt, bekommt eine Bestätigungsmail und landet erst nach dem Klick ' +
        'in deiner Liste — so verlangt es § 7 UWG, und nur so ist die Einwilligung ' +
        'nachweisbar.</p></div>' +

      '<div class="gl-frm-card">' +
        '<label class="gl-frm-lbl" for="gl-frm-tag">Tag vergeben ' +
          '<span style="text-transform:none;letter-spacing:0">(optional)</span></label>' +
        '<input class="gl-frm-in" id="gl-frm-tag" type="text" maxlength="40" ' +
          'autocapitalize="off" spellcheck="false" placeholder="newsletter">' +
        '<div class="gl-frm-hint">Jede Anmeldung über dieses Formular bekommt den Tag. ' +
          'Damit startest du eine Sequenz vom Typ „Tag vergeben".</div>' +

        '<label class="gl-frm-lbl" for="gl-frm-src">Herkunft ' +
          '<span style="text-transform:none;letter-spacing:0">(optional)</span></label>' +
        '<input class="gl-frm-in" id="gl-frm-src" type="text" maxlength="60" ' +
          'placeholder="Startseite">' +
        '<div class="gl-frm-hint">Steht später beim Kontakt. Nützlich, wenn du das ' +
          'Formular auf mehreren Seiten einsetzt.</div>' +
      '</div>' +

      '<div class="gl-frm-card">' +
        '<pre class="gl-frm-code" id="gl-frm-code"></pre>' +
        '<button class="gl-frm-btn" type="button" id="gl-frm-copy">Code kopieren</button>' +
        '<div class="gl-frm-hint">Ohne eigenes Aussehen — er übernimmt die Schrift und ' +
          'Farben deiner Seite. Feld- und Knopftexte kannst du frei ändern.</div>' +
      '</div>' +

      '<div class="gl-frm-card"><div class="gl-frm-lbl" style="margin-top:0">So läuft es ab</div>' +
        '<ol class="gl-frm-steps">' +
          '<li>Besucher trägt sich ein → Kontakt steht auf „Offen"</li>' +
          '<li>Bestätigungsmail von deiner Domain</li>' +
          '<li>Klick → Status „Bestätigt", Zeitpunkt und IP gespeichert</li>' +
          '<li>Sequenzen mit Auslöser „Anmeldung bestätigt" starten</li>' +
        '</ol></div>' +

      '<button class="gl-frm-btn ghost" type="button" id="gl-frm-contacts">Zu den Kontakten</button>' +
      '</div>';

    bind(root);
    paintCode();
  }

  // Delegierter Handler genau EINMAL je Container.
  function bind(root) {
    if (!root.__glFrmBound) {
      root.__glFrmBound = true;
      root.addEventListener('input', function (e) {
        var id = e.target && e.target.id;
        if (id === 'gl-frm-tag' || id === 'gl-frm-src') paintCode();
      });
      root.addEventListener('click', function (e) {
        var t = e.target;
        if (!t || !t.closest) return;
        var c = t.closest('#gl-frm-copy');
        if (c) { copy(c); return; }
        if (t.closest('#gl-frm-contacts')) nav((G().CONTACTS) || '/autoresponder/kontakte');
      });
    }
  }

  async function render(el) {
    if (!el) return;
    styles();
    el.innerHTML = '<div class="gl-frm-wrap">' +
      '<div class="skeleton" style="height:200px;border-radius:14px"></div></div>';

    try { _d = await API.get(API_BASE); } catch (e) { _d = null; }

    if (!_d) {
      el.innerHTML = '<div class="gl-frm-wrap"><div class="gl-frm-empty">' +
        'Bereich gerade nicht erreichbar. Falls du den Autoresponder noch nicht ' +
        'aktiviert hast, starte auf der \u00dcbersicht.</div></div>';
      return;
    }
    view(el, _d);
  }

  async function Page(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Anmeldeformular');
    await render(el);
  }

  if (typeof Router !== 'undefined' && Router.add) {
    Router.add(PATH, Page, { auth: true });
  }

  // ── Menueeintrag: direkt nach "Kontakte" ─────────────────────────
  var IC = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<rect x="4" y="3" width="16" height="18" rx="2.5"/><path d="M8 8h8"/><path d="M8 12h8"/>' +
    '<path d="M8 16h4"/></svg>';

  function railSync() {
    var rail = document.getElementById('gl-ar-rail');
    if (!rail || rail.querySelector('[data-go="' + PATH + '"]')) return;

    var after = rail.querySelector('[data-go="/autoresponder/kontakte"]');
    var b = document.createElement('button');
    b.className = 'gl-arn-i';
    b.type = 'button';
    b.setAttribute('data-go', PATH);
    b.innerHTML = IC + '<span>Anmeldeformular</span>';

    if (after && after.parentNode) {
      after.parentNode.insertBefore(b, after.nextSibling);
    } else {
      var sp = rail.querySelector('div.gl-arn-sp');
      if (!sp || !sp.parentNode) return;
      sp.parentNode.insertBefore(b, sp);
    }
    if (location.pathname === PATH) b.classList.add('on');
  }
  setInterval(railSync, 500);
  railSync();

  // ── Kachel auf der Startseite ────────────────────────────────────
  (function patchTiles() {
    var g = window.GLAutoresponder;
    if (!g || !g.tiles) { setTimeout(patchTiles, 300); return; }
    if (g.__frmTiles) return;
    var orig = g.tiles;
    g.__frmTiles = true;
    g.tiles = function () {
      var html = orig.apply(null, arguments);
      if (typeof html !== 'string' || html.indexOf(PATH) !== -1) return html;
      var tile = '<button class="gl-ar-tile" data-go="' + PATH + '">' +
        '<span class="gl-ar-tile-ic">\uD83D\uDCDD</span><span>' +
        '<span class="gl-ar-tile-t">Anmeldeformular</span>' +
        '<span class="gl-ar-tile-s" style="display:block">Kontakte einsammeln</span>' +
        '</span></button>';
      var i = html.lastIndexOf('</div>');
      return i === -1 ? html + tile : html.slice(0, i) + tile + html.slice(i);
    };
  })();
})();
