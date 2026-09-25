/**
 * member-ar-meta-pixel.js v1.0 (25.09.2026)
 *
 * Bereich "Meta-Pixel": je Anmeldeformular (= je Nische) eigene Pixel-ID,
 * Conversions-API-Token und Test-Code. Backend: MemberArFormPixelController.
 *
 * DER TOKEN WIRD NIE ANGEZEIGT. Das Feld bleibt leer; ein Hinweis sagt, ob
 * einer hinterlegt ist. Leer speichern = Token bleibt.
 *
 * Muster wie member-ar-tags.js: eigene Route, Eintrag in der Schiene.
 * Kein MutationObserver — setInterval mit Waechter.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/meta-pixel';
  var FORMS_PATH = '/autoresponder/formulare';
  var FLOWS_PATH = '/autoresponder/kampagnen';
  var API_LIST = '/member/autoresponder/forms/pixels';
  var API_FORM = '/member/autoresponder/forms/';

  var _forms = [];
  var _busy = false;
  var _root = null;

  function G() { return window.GLAutoresponder || {}; }

  function esc(s) {
    var g = G();
    if (g.esc) return g.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function toast(kind, msg) {
    if (typeof Toast === 'undefined' || !msg) return;
    if (kind === 'error') { if (Toast.error) Toast.error(msg); }
    else if (Toast.success) Toast.success(msg);
  }

  function styles() {
    if (document.getElementById('gl-mp-styles')) return;
    var css =
      '.gl-mp-wrap{max-width:680px;margin:0 auto;padding:16px}' +
      '.gl-mp-h1{font-size:19px;font-weight:700;margin:0 0 4px;color:var(--text,#1e293b)}' +
      '.gl-mp-lead{font-size:13px;line-height:1.6;color:var(--text-muted,#64748b);margin:0 0 14px}' +
      '.gl-mp-card{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:12px;padding:14px;margin-bottom:12px}' +
      '.gl-mp-top{display:flex;align-items:center;gap:10px}' +
      '.gl-mp-t{flex:1;min-width:0;font-size:15px;font-weight:700;color:var(--text,#0f172a);' +
        'overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-mp-badge{font-size:10.5px;font-weight:700;border-radius:6px;padding:3px 7px;white-space:nowrap}' +
      '.gl-mp-badge.on{background:#DCFCE7;color:#15803D}.gl-mp-badge.off{background:#F1F5F9;color:#64748B}' +
      '.gl-mp-badge.warn{background:#FEF3C7;color:#B45309}' +
      '.gl-mp-lbl{display:block;font-size:11px;font-weight:700;text-transform:uppercase;' +
        'letter-spacing:.5px;color:var(--text-muted,#94a3b8);margin:12px 0 6px}' +
      '.gl-mp-in{width:100%;box-sizing:border-box;padding:12px 13px;font-size:16px;font-family:inherit;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:11px;background:var(--card-bg,#fff);' +
        'color:var(--text,#0f172a)}' +
      '.gl-mp-note{font-size:11.5px;line-height:1.55;color:var(--text-muted,#94a3b8);margin-top:6px}' +
      '.gl-mp-kpis{font-size:12px;color:var(--text-muted,#64748b);margin-top:8px}' +
      '.gl-mp-acts{display:flex;gap:8px;margin-top:12px;flex-wrap:wrap}' +
      '.gl-mp-b{flex:1;min-width:120px;border:1px solid var(--border,#e2e8f0);border-radius:9px;' +
        'padding:10px;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;' +
        'background:transparent;color:var(--text-muted,#475569)}' +
      '.gl-mp-b.pri{background:#0891B2;border-color:#0891B2;color:#fff}' +
      '.gl-mp-b.dan{color:#DC2626;border-color:rgba(220,38,38,.3)}' +
      '.gl-mp-b:disabled{opacity:.5;cursor:default}' +
      '.gl-mp-info{font-size:12.5px;line-height:1.6;color:var(--text,#334155)}' +
      '.gl-mp-info b{color:var(--text,#0f172a)}' +
      '.gl-mp-info code{background:var(--bg,#F1F5F9);border-radius:5px;padding:1px 5px;font-size:12px}' +
      '.gl-mp-empty{padding:26px 14px;text-align:center;font-size:13.5px;line-height:1.6;' +
        'color:var(--text-muted,#94a3b8)}' +
      'body.gl-ar-dark .gl-mp-h1,body.gl-ar-dark .gl-mp-t{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-mp-card{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-mp-in{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-mp-b{border-color:#1e2d4d;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-mp-b.pri{color:#fff}' +
      'body.gl-ar-dark .gl-mp-info{color:#cbd5e1}' +
      'body.gl-ar-dark .gl-mp-info code{background:#0B1220}';
    var s = document.createElement('style');
    s.id = 'gl-mp-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function badge(f) {
    if (!f.pixel_id) return '<span class="gl-mp-badge off">KEIN PIXEL</span>';
    if (!f.has_token) return '<span class="gl-mp-badge warn">NUR BROWSER</span>';
    return '<span class="gl-mp-badge on">AKTIV</span>';
  }

  function card(f) {
    return '<div class="gl-mp-card" data-form="' + f.id + '">' +
      '<div class="gl-mp-top"><div class="gl-mp-t">' + esc(f.name) +
        (f.status === 'live' ? '' : ' <span style="font-weight:500;color:#94a3b8">(Entwurf)</span>') +
      '</div>' + badge(f) + '</div>' +
      '<label class="gl-mp-lbl">Pixel-ID (Datensatz-ID)</label>' +
      '<input class="gl-mp-in" data-k="pixel_id" inputmode="numeric" maxlength="20" ' +
        'placeholder="z.\u2009B. 123456789012345" value="' + esc(f.pixel_id) + '">' +
      '<label class="gl-mp-lbl">Conversions-API-Token</label>' +
      '<input class="gl-mp-in" data-k="token" type="password" autocomplete="off" ' +
        'placeholder="' + (f.has_token ? 'hinterlegt \u2013 leer lassen zum Behalten' : 'EAA\u2026') + '">' +
      '<label class="gl-mp-lbl">Test-Code (optional)</label>' +
      '<input class="gl-mp-in" data-k="test_code" maxlength="40" placeholder="z.\u2009B. TEST12345" ' +
        'value="' + esc(f.test_code) + '">' +
      '<div class="gl-mp-note">Solange ein Test-Code eingetragen ist, landen <b>alle</b> Ereignisse ' +
        'dieses Formulars nur unter \u201eTestereignisse\u201c. Nach dem Test wieder leeren.</div>' +
      (f.sent || f.failed
        ? '<div class="gl-mp-kpis">An Meta gemeldet: <b>' + f.sent + '</b>' +
          (f.failed ? ' \u00b7 fehlgeschlagen: <b style="color:#DC2626">' + f.failed + '</b>' : '') + '</div>'
        : '') +
      '<div class="gl-mp-acts">' +
        '<button class="gl-mp-b pri" data-save="' + f.id + '">Speichern</button>' +
        '<button class="gl-mp-b" data-test="' + f.id + '"' +
          (f.pixel_id && f.has_token && f.test_code ? '' : ' disabled') + '>Test senden</button>' +
        (f.has_token ? '<button class="gl-mp-b dan" data-clear="' + f.id + '">Token entfernen</button>' : '') +
      '</div></div>';
  }

  function paint() {
    if (!_root) return;
    _root.innerHTML = '<div class="gl-mp-wrap">' +
      '<h1 class="gl-mp-h1">Meta-Pixel</h1>' +
      '<p class="gl-mp-lead">Jedes Formular meldet an seinen eigenen Pixel \u2014 so lernt ' +
        'jede Nische nur ihre Zielgruppe. Ohne Pixel-ID wird f\u00fcr das Formular nichts gesendet.</p>' +
      '<div class="gl-mp-card gl-mp-info">' +
        '<b>So funktioniert es</b><br>' +
        '\u2022 <b>Lead</b> geht erst nach Klick im Best\u00e4tigungslink an Meta (Conversions API) \u2014 ' +
          'Meta optimiert damit auf echte, best\u00e4tigte Kontakte.<br>' +
        '\u2022 Gesendet wird nur, wenn der Besucher auf der Formularseite Werbe-Cookies akzeptiert hat. ' +
          'Die Formularseite zeigt dazu automatisch einen Hinweis.<br>' +
        '\u2022 Eingebettet auf deiner eigenen Webseite: dein Cookie-Tool setzt nach Zustimmung ' +
          '<code>window.glfMarketingConsent = true</code>, sonst geht nichts an Meta.<br>' +
        '\u2022 Pixel-ID, Token und Test-Code findest du im Meta Events Manager unter ' +
          '<b>Datenquellen \u2192 Einstellungen</b> bzw. <b>Testereignisse</b>.' +
      '</div>' +
      (_forms.length ? _forms.map(card).join('')
        : '<div class="gl-mp-card"><div class="gl-mp-empty">Noch kein Formular. ' +
          'Lege zuerst unter <b>Formulare</b> eins an.</div></div>') +
    '</div>';
  }

  function val(cardEl, k) {
    var el = cardEl.querySelector('[data-k="' + k + '"]');
    return el ? String(el.value || '').trim() : '';
  }

  async function save(id, extra) {
    if (_busy) return;
    var el = _root.querySelector('[data-form="' + id + '"]');
    if (!el) return;
    var body = { pixel_id: val(el, 'pixel_id'), token: val(el, 'token'), test_code: val(el, 'test_code') };
    if (extra) for (var k in extra) body[k] = extra[k];
    if (body.pixel_id && !/^\d{10,20}$/.test(body.pixel_id.replace(/\D/g, ''))) {
      toast('error', 'Die Pixel-ID hat 10 bis 20 Ziffern.'); return;
    }
    _busy = true;
    var r = null;
    try { r = await API.post(API_FORM + id + '/pixel', body); } catch (e) { r = null; }
    _busy = false;
    if (!r) return;
    if (r.forms) _forms = r.forms;
    toast('success', 'Gespeichert.');
    paint();
  }

  async function test(id, btn) {
    if (_busy) return;
    _busy = true;
    if (btn) { btn.disabled = true; btn.textContent = 'Sende\u2026'; }
    var r = null;
    try { r = await API.post(API_FORM + id + '/pixel/test', {}); } catch (e) { r = null; }
    _busy = false;
    if (btn) { btn.disabled = false; btn.textContent = 'Test senden'; }
    if (r) toast('success', 'Testereignis gesendet \u2014 im Events Manager unter \u201eTestereignisse\u201c pr\u00fcfen.');
  }

  function bind(root) {
    if (root.__glMpBound) return;
    root.__glMpBound = true;
    root.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('button') : null;
      if (!b || b.disabled) return;
      var v;
      if ((v = b.getAttribute('data-save'))) { save(+v); return; }
      if ((v = b.getAttribute('data-test'))) { test(+v, b); return; }
      if ((v = b.getAttribute('data-clear'))) { save(+v, { clear_token: true, token: '' }); }
    });
  }

  async function render(el) {
    if (!el) return;
    styles();
    _root = el;
    el.innerHTML = '<div class="gl-mp-wrap"><div class="skeleton" style="height:220px;border-radius:14px"></div></div>';
    var r = null;
    try { r = await API.get(API_LIST); } catch (e) { r = null; }
    if (!r) {
      el.innerHTML = '<div class="gl-mp-wrap"><div class="gl-mp-empty">Bereich gerade nicht erreichbar.</div></div>';
      return;
    }
    _forms = r.forms || [];
    bind(el);
    paint();
  }

  async function Page(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Meta-Pixel');
    await render(el);
  }

  if (typeof Router !== 'undefined' && Router.add) {
    Router.add(PATH, Page, { auth: true });
  }

  // ── Menueeintrag: hinter "Formulare", sonst hinter "Kampagnen" ────
  var IC = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" ' +
    'stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<path d="M3 12h4l3-8 4 16 3-8h4"/></svg>';

  function railSync() {
    var rail = document.getElementById('gl-ar-rail');
    if (!rail || rail.querySelector('[data-go="' + PATH + '"]')) return;
    var anchor = rail.querySelector('[data-go="' + FORMS_PATH + '"]') ||
                 rail.querySelector('[data-go="' + FLOWS_PATH + '"]');
    if (!anchor || !anchor.parentNode) return;
    var b = document.createElement('button');
    b.className = 'gl-arn-i';
    b.type = 'button';
    b.setAttribute('data-go', PATH);
    b.innerHTML = IC + '<span>Meta-Pixel</span>';
    anchor.parentNode.insertBefore(b, anchor.nextSibling);
    if (location.pathname === PATH) b.classList.add('on');
  }
  setInterval(railSync, 500);
  railSync();
})();
