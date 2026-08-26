/**
 * member-autoresponder-sender.js v1.0 (26.08.2026)
 *
 * Bereich "Absender": Postfach, Anzeigename, Antwort-an, Impressum.
 * Backend: GET/POST /api/v1/member/autoresponder/sender
 *
 * EIGENE SEITE statt Teil der Domain-Seite: die Domain richtet man einmal
 * ein (DNS, DKIM, Wartezeit), den Absender aendert man gelegentlich wieder.
 *
 * EIGENSTAENDIGES CSS: die Shell haengt ihr Stylesheet erst beim Rendern
 * einer ihrer Seiten ein. Beim Direktaufruf waere diese Seite sonst
 * ungestylt. Alle Klassen praefixiert (gl-snd-), keine fremde Regel
 * ueberschrieben.
 *
 * MOBIL: 16px in Eingabefeldern (sonst zoomt iOS), einspaltig, die
 * Domain-Endung bricht in eine eigene Zeile.
 *
 * Menueeintrag und Startseiten-Kachel additiv ueber die vorhandenen Muster
 * (data-go, GLAutoresponder.tiles). Kein MutationObserver (CPU-Freeze).
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/absender';
  var DOMAIN_PATH = '/autoresponder/domain';
  var API_BASE = '/member/autoresponder/sender';
  var _busy = false;
  var _state = null;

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

  function toast(kind, msg) {
    if (typeof Toast === 'undefined' || !msg) return;
    if (kind === 'error') { if (Toast.error) Toast.error(msg); }
    else if (Toast.success) Toast.success(msg);
  }

  // ── Styles ───────────────────────────────────────────────────────
  function styles() {
    if (document.getElementById('gl-snd-styles')) return;
    var css =
      '.gl-snd-wrap{max-width:640px;margin:0 auto;padding:16px}' +
      '.gl-snd-h1{font-size:19px;font-weight:700;margin:0 0 12px;color:var(--text,#1e293b)}' +
      '.gl-snd-card{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:12px;padding:14px;margin-bottom:12px}' +
      '.gl-snd-lead{font-size:13.5px;line-height:1.65;color:var(--text-muted,#64748b);margin:0}' +
      '.gl-snd-lbl{display:block;font-size:11px;font-weight:700;text-transform:uppercase;' +
        'letter-spacing:.5px;color:var(--text-muted,#94a3b8);margin:14px 0 5px}' +
      '.gl-snd-lbl:first-child{margin-top:0}' +
      '.gl-snd-in,.gl-snd-ta{width:100%;box-sizing:border-box;padding:12px 13px;font-size:16px;' +
        'font-family:inherit;border:1px solid var(--border,#e2e8f0);border-radius:11px;' +
        'background:var(--card-bg,#fff);color:var(--text,#0f172a);line-height:1.5}' +
      '.gl-snd-ta{min-height:120px;resize:vertical}' +
      '.gl-snd-in:focus,.gl-snd-ta:focus{outline:2px solid #22D3EE;outline-offset:-1px}' +
      '.gl-snd-row{display:flex;flex-wrap:wrap;align-items:center;gap:8px}.gl-snd-row .gl-snd-in{flex:1 1 160px;min-width:0}' +
      '.gl-snd-suf{font-size:14px;font-weight:600;color:var(--text-muted,#64748b);' +
        'overflow-wrap:anywhere}' +
      '.gl-snd-hint{font-size:11.5px;line-height:1.6;color:var(--text-muted,#94a3b8);margin-top:6px}' +
      '.gl-snd-cnt{float:right;font-variant-numeric:tabular-nums}' +
      '.gl-snd-btn{width:100%;background:#0891B2;color:#fff;border:0;font-weight:700;' +
        'font-size:14.5px;padding:13px;border-radius:11px;cursor:pointer;font-family:inherit}' +
      '.gl-snd-btn:disabled{opacity:.55;cursor:default}' +
      '.gl-snd-btn.ghost{background:transparent;color:#0E7490;' +
        'border:1px solid var(--border,#e2e8f0);margin-top:9px}' +
      '.gl-snd-st{display:flex;gap:9px;align-items:flex-start;font-size:12.5px;line-height:1.6;' +
        'border-radius:11px;padding:11px 12px;margin-bottom:12px}' +
      '.gl-snd-st.ok{background:#ECFEFF;color:#155E75}.gl-snd-st.no{background:#FFF7ED;color:#9A3412}' +
      '.gl-snd-prev{font-size:13px;line-height:1.6;background:#f1f5f9;border-radius:9px;' +
        'padding:10px 11px;overflow-wrap:anywhere;color:var(--text,#0f172a)}' +
      '.gl-snd-prev span{color:var(--text-muted,#64748b)}' +
      '.gl-snd-err{font-size:12.5px;color:#dc2626;line-height:1.5;margin-top:9px}' +
      '.gl-snd-empty{padding:40px 18px;text-align:center;font-size:14px;line-height:1.6;' +
        'color:var(--text-muted,#94a3b8)}' +
      'body.gl-ar-dark .gl-snd-h1{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-snd-card{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-snd-in,body.gl-ar-dark .gl-snd-ta,body.gl-ar-dark .gl-snd-prev{' +
        'background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-snd-st.ok{background:rgba(34,211,238,.16);color:#a5f3fc}' +
      'body.gl-ar-dark .gl-snd-st.no{background:rgba(245,158,11,.16);color:#fcd34d}';
    var s = document.createElement('style');
    s.id = 'gl-snd-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Ansicht ──────────────────────────────────────────────────────
  function status(s) {
    if (s.send_ready) {
      return '<div class="gl-snd-st ok"><span>\u2713</span><span>' +
        '<b>Versandbereit.</b> Deine Mails gehen unter ' +
        esc(s.from_email || 'deiner Adresse') + ' raus.</span></div>';
    }
    return '<div class="gl-snd-st no"><span>!</span><span><b>Noch kein Versand m\u00f6glich.</b> ' +
      esc(s.reason || 'Bitte Angaben vervollst\u00e4ndigen.') + '</span></div>';
  }

  function domainBox(s) {
    if (s.domain_verified) return '';
    return '<div class="gl-snd-card">' +
      '<p class="gl-snd-lead">' + (s.domain
        ? 'Die Domain <b>' + esc(s.domain) + '</b> ist noch nicht best\u00e4tigt. '
        : 'Du hast noch keine Absenderdomain hinterlegt. ') +
      'Du kannst die Angaben hier trotzdem schon speichern \u2014 versendet ' +
      'wird erst, wenn die Domain best\u00e4tigt ist.</p>' +
      '<button class="gl-snd-btn ghost" type="button" id="gl-snd-dom">' +
      'Zur Absenderdomain</button></div>';
  }

  function form(s) {
    var dom = s.domain || 'deine-domain.de';
    var max = s.imprint_max || 1200;
    return '<div class="gl-snd-card">' +
      '<label class="gl-snd-lbl" for="gl-snd-local">Absenderadresse</label>' +
      '<div class="gl-snd-row">' +
        '<input class="gl-snd-in" id="gl-snd-local" type="text" inputmode="email" ' +
        'autocapitalize="off" autocorrect="off" spellcheck="false" maxlength="64" ' +
        'placeholder="kontakt" value="' + esc(s.from_local) + '">' +
        '<span class="gl-snd-suf">@' + esc(dom) + '</span></div>' +
      '<div class="gl-snd-hint">Nur der Teil vor dem @. Kleinbuchstaben, Ziffern, ' +
        'Punkt, Minus, Unterstrich.</div>' +

      '<label class="gl-snd-lbl" for="gl-snd-name">Absendername</label>' +
      '<input class="gl-snd-in" id="gl-snd-name" type="text" maxlength="78" ' +
        'placeholder="Vorname Nachname" value="' + esc(s.from_name) + '">' +
      '<div class="gl-snd-hint">Das liest dein Empf\u00e4nger zuerst. Ein echter ' +
        'Name wird deutlich h\u00e4ufiger ge\u00f6ffnet als ein Firmenk\u00fcrzel.</div>' +

      '<label class="gl-snd-lbl" for="gl-snd-reply">Antwort-Adresse ' +
        '<span style="text-transform:none;letter-spacing:0">(optional)</span></label>' +
      '<input class="gl-snd-in" id="gl-snd-reply" type="email" inputmode="email" ' +
        'autocapitalize="off" autocorrect="off" spellcheck="false" maxlength="190" ' +
        'placeholder="antwort@deine-domain.de" value="' + esc(s.reply_to) + '">' +
      '<div class="gl-snd-hint">Leer lassen, wenn Antworten an die Absenderadresse ' +
        'gehen sollen.</div>' +

      '<label class="gl-snd-lbl" for="gl-snd-imp">Impressum ' +
        '<span class="gl-snd-cnt" id="gl-snd-cnt"></span></label>' +
      '<textarea class="gl-snd-ta" id="gl-snd-imp" maxlength="' + max + '" ' +
        'placeholder="Max Mustermann&#10;Musterstra\u00dfe 1&#10;12345 Musterstadt&#10;' +
        'kontakt@deine-domain.de">' + esc(s.imprint) + '</textarea>' +
      '<div class="gl-snd-hint">Wird automatisch an jede Kampagnenmail geh\u00e4ngt. ' +
        'Pflichtangabe \u2014 zusammen mit dem Abmeldelink, den wir selbst erg\u00e4nzen.</div>' +

      '<label class="gl-snd-lbl">Vorschau im Posteingang</label>' +
      '<div class="gl-snd-prev" id="gl-snd-prev"></div>' +

      '<div class="gl-snd-err" id="gl-snd-err" style="display:none"></div>' +
      '<button class="gl-snd-btn" type="button" id="gl-snd-save" ' +
        'style="margin-top:14px">Speichern</button></div>';
  }

  function view(root, s, reload) {
    root.innerHTML = '<div class="gl-snd-wrap">' +
      '<h1 class="gl-snd-h1">Absender</h1>' +
      status(s) + domainBox(s) + form(s) + '</div>';
    bind(root, reload);
    preview();
  }

  // ── Verhalten ────────────────────────────────────────────────────
  function val(id) {
    var el = document.getElementById(id);
    return el ? (el.value || '').trim() : '';
  }

  function preview() {
    var s = _state || {};
    var box = document.getElementById('gl-snd-prev');
    if (!box) return;
    var local = val('gl-snd-local').toLowerCase().replace(/[^a-z0-9._\-]/g, '') || 'kontakt';
    var name = val('gl-snd-name') || 'Absendername';
    var dom = s.domain || 'deine-domain.de';
    box.innerHTML = '<b>' + esc(name) + '</b><br><span>' + esc(local + '@' + dom) + '</span>';

    var cnt = document.getElementById('gl-snd-cnt');
    var ta = document.getElementById('gl-snd-imp');
    if (cnt && ta) cnt.textContent = (ta.value || '').length + '/' + (s.imprint_max || 1200);
  }

  function showErr(msg) {
    var el = document.getElementById('gl-snd-err');
    if (!el) { toast('error', msg); return; }
    el.textContent = msg;
    el.style.display = 'block';
  }

  // Container ueberlebt das Neuzeichnen: delegierten Handler genau EINMAL
  // setzen, sonst liefe die Vorschau nach dem zweiten Speichern mehrfach.
  function bind(root, reload) {
    if (!root.__glSndBound) {
      root.__glSndBound = true;
      root.addEventListener('input', function (e) {
        var id = e.target && e.target.id;
        if (id === 'gl-snd-local' || id === 'gl-snd-name' || id === 'gl-snd-imp') preview();
      });
    }

    var dom = document.getElementById('gl-snd-dom');
    if (dom) dom.onclick = function () { nav(DOMAIN_PATH); };

    var save = document.getElementById('gl-snd-save');
    if (save) save.onclick = function () { submit(save, reload); };
  }

  async function submit(btn, reload) {
    if (_busy) return;
    var err = document.getElementById('gl-snd-err');
    if (err) err.style.display = 'none';

    _busy = true;
    btn.disabled = true;
    btn.textContent = 'Wird gespeichert\u2026';

    var r = null, msg = '';
    try {
      r = await API.post(API_BASE, {
        from_local: val('gl-snd-local'),
        from_name: val('gl-snd-name'),
        reply_to: val('gl-snd-reply'),
        imprint: val('gl-snd-imp')
      });
    } catch (ex) {
      msg = (ex && (ex.message || ex.error)) || '';
    }

    _busy = false;
    btn.disabled = false;
    btn.textContent = 'Speichern';

    if (!r) {
      showErr(msg || 'Angaben konnten nicht gespeichert werden.');
      return;
    }
    toast('success', 'Absender gespeichert.');
    reload(r);
  }

  // ── Einstieg ─────────────────────────────────────────────────────
  async function render(el) {
    if (!el) return;
    styles();
    el.innerHTML = '<div class="gl-snd-wrap">' +
      '<div class="skeleton" style="height:220px;border-radius:14px"></div></div>';

    var s = null;
    try { s = await API.get(API_BASE); } catch (e) { s = null; }

    if (!s) {
      el.innerHTML = '<div class="gl-snd-wrap"><div class="gl-snd-empty">' +
        'Bereich gerade nicht erreichbar. Falls du den Autoresponder noch nicht ' +
        'aktiviert hast, starte auf der \u00dcbersicht.</div></div>';
      return;
    }
    _state = s;
    function paint() {
      view(el, _state, function (fresh) {
        if (fresh) _state = fresh;
        paint();
      });
    }
    paint();
  }

  async function Page(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Absender');
    await render(el);
  }

  if (typeof Router !== 'undefined' && Router.add) {
    Router.add(PATH, Page, { auth: true });
  }

  // ── Menueeintrag in der Schiene (Muster: nav-domain-patch) ───────
  var IC_MAIL = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<rect x="2" y="4" width="20" height="16" rx="2.5"/><path d="m22 7-10 6L2 7"/></svg>';

  function railSync() {
    var rail = document.getElementById('gl-ar-rail');
    if (!rail || rail.querySelector('[data-go="' + PATH + '"]')) return;

    // Vor den Domain-Eintrag: erst WER sendet, dann WOHER.
    var domBtn = rail.querySelector('[data-go="' + DOMAIN_PATH + '"]');
    var anchor = domBtn || rail.querySelector('div.gl-arn-sp');
    if (!anchor || !anchor.parentNode) return;

    var b = document.createElement('button');
    b.className = 'gl-arn-i';
    b.type = 'button';
    b.setAttribute('data-go', PATH);
    b.innerHTML = IC_MAIL + '<span>Absender</span>';
    anchor.parentNode.insertBefore(b, anchor);
    if (location.pathname === PATH) b.classList.add('on');
  }
  setInterval(railSync, 500);
  railSync();

  // ── Kachel auf der Startseite ────────────────────────────────────
  // Die Shell liefert die Kacheln als HTML-Block; eine weitere wird vor dem
  // schliessenden Container-Tag eingehaengt. Den Klick nimmt der vorhandene
  // delegierte Handler der Startseite mit.
  (function patchTiles() {
    var g = window.GLAutoresponder;
    if (!g || !g.tiles || g.__sndTiles) {
      if (!g || !g.tiles) return setTimeout(patchTiles, 300);
      return;
    }
    var orig = g.tiles;
    g.__sndTiles = true;
    g.tiles = function () {
      var html = orig.apply(null, arguments);
      if (typeof html !== 'string' || html.indexOf(PATH) !== -1) return html;
      var tile = '<button class="gl-ar-tile" data-go="' + PATH + '">' +
        '<span class="gl-ar-tile-ic">\u2709\uFE0F</span><span>' +
        '<span class="gl-ar-tile-t">Absender</span>' +
        '<span class="gl-ar-tile-s" style="display:block">Name, Adresse, Impressum</span>' +
        '</span></button>';
      var i = html.lastIndexOf('</div>');
      return i === -1 ? html + tile : html.slice(0, i) + tile + html.slice(i);
    };
  })();
})();
