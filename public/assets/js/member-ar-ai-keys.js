/**
 * member-ar-ai-keys.js v1.0 (27.08.2026)
 *
 * Bereich "KI-Zugang": der Kunde hinterlegt seinen eigenen API-Schluessel
 * (Anthropic, OpenAI, Gemini). Backend: /member/autoresponder/ai-keys
 *
 * EIGENE SEITE statt Admin-Integrationen: dort stehen Bunny, fal.ai und
 * Agent-Werkzeuge — fuer den Autoresponder-Kunden Rauschen, und die Seite
 * verlangt die Adminrolle.
 *
 * EIN ANBIETER GENUEGT. Die Seite sagt das ausdruecklich, sonst legen
 * Kunden drei Schluessel an und zahlen dreimal Grundgebuehr.
 *
 * KEIN SCHLUESSEL IM KLARTEXT ZURUECK: das Backend liefert nur has_key.
 * Beim Ersetzen ist das Feld deshalb leer, nicht mit Punkten gefuellt —
 * ein Punktemuster wuerde beim Speichern versehentlich mitgeschickt.
 *
 * Aufbau und Muster wie member-autoresponder-doi.js (Route, Schiene,
 * Kachel in einer Datei). Kein MutationObserver — setInterval.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/ki';
  var DOMAIN_PATH = '/autoresponder/domain';
  var API_BASE = '/member/autoresponder/ai-keys';

  var _state = null;
  var _edit = {};
  var _busy = false;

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

  // ── Styles ───────────────────────────────────────────────────────
  function styles() {
    if (document.getElementById('gl-aik-styles')) return;
    var css =
      '.gl-aik-wrap{max-width:640px;margin:0 auto;padding:16px}' +
      '.gl-aik-h1{font-size:19px;font-weight:700;margin:0 0 10px;color:var(--text,#1e293b)}' +
      '.gl-aik-lead{font-size:13.5px;line-height:1.65;color:var(--text-muted,#64748b);margin:0 0 14px}' +
      '.gl-aik-card{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:12px;padding:14px;margin-bottom:11px}' +
      '.gl-aik-hd{display:flex;align-items:center;gap:10px}' +
      '.gl-aik-ic{font-size:20px;line-height:1;flex-shrink:0}' +
      '.gl-aik-nm{font-size:14.5px;font-weight:700;flex:1;min-width:0;color:var(--text,#0f172a)}' +
      '.gl-aik-bg{font-size:10.5px;font-weight:700;letter-spacing:.3px;padding:4px 8px;' +
        'border-radius:7px;flex-shrink:0;background:#f1f5f9;color:#64748b}' +
      '.gl-aik-bg.ok{background:#D1FAE5;color:#065F46}' +
      '.gl-aik-bg.no{background:#FEE2E2;color:#B91C1C}' +
      '.gl-aik-bg.wt{background:#FEF3C7;color:#92400E}' +
      '.gl-aik-hint{font-size:12px;line-height:1.6;color:var(--text-muted,#94a3b8);margin-top:8px;' +
        'overflow-wrap:anywhere}' +
      '.gl-aik-in{width:100%;box-sizing:border-box;padding:12px 13px;font-size:16px;' +
        'font-family:ui-monospace,SFMono-Regular,Menlo,monospace;border:1px solid ' +
        'var(--border,#e2e8f0);border-radius:11px;background:var(--card-bg,#fff);' +
        'color:var(--text,#0f172a);margin-top:10px}' +
      '.gl-aik-in:focus{outline:2px solid #22D3EE;outline-offset:-1px}' +
      '.gl-aik-row{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}' +
      '.gl-aik-btn{flex:1 1 auto;min-width:120px;background:#0891B2;color:#fff;border:0;' +
        'font-weight:700;font-size:13.5px;padding:12px;border-radius:10px;cursor:pointer;' +
        'font-family:inherit}' +
      '.gl-aik-btn:disabled{opacity:.55;cursor:default}' +
      '.gl-aik-btn.ghost{background:transparent;color:#0E7490;border:1px solid var(--border,#e2e8f0)}' +
      '.gl-aik-btn.warn{background:transparent;color:#B91C1C;border:1px solid var(--border,#e2e8f0)}' +
      '.gl-aik-note{display:flex;gap:9px;align-items:flex-start;font-size:12.5px;line-height:1.6;' +
        'border-radius:11px;padding:11px 12px;margin-bottom:12px;background:#EFF6FF;color:#1E40AF}' +
      '.gl-aik-empty{padding:40px 18px;text-align:center;font-size:14px;line-height:1.6;' +
        'color:var(--text-muted,#94a3b8)}' +
      'body.gl-ar-dark .gl-aik-h1,body.gl-ar-dark .gl-aik-nm{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-aik-card{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-aik-in{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-aik-bg{background:#0B1220;color:#94a3b8}' +
      'body.gl-ar-dark .gl-aik-note{background:rgba(59,130,246,.16);color:#bfdbfe}';
    var s = document.createElement('style');
    s.id = 'gl-aik-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Ansicht ──────────────────────────────────────────────────────
  function badge(p) {
    if (!p.has_key) {
      // Geliehener Zugang: in der Plattformfassung greift ein Schluessel
      // der Plattform. Im Kundeninstall gibt es den nicht — dann 'none'.
      if (p.source && p.source !== 'none' && p.source !== 'blocked' && p.source !== 'webapp') {
        return '<span class="gl-aik-bg">mitgenutzt</span>';
      }
      return '<span class="gl-aik-bg">nicht hinterlegt</span>';
    }
    if (p.test_status === 'success') return '<span class="gl-aik-bg ok">verbunden</span>';
    if (p.test_status === 'failed') return '<span class="gl-aik-bg no">Fehler</span>';
    return '<span class="gl-aik-bg wt">ungeprüft</span>';
  }

  function card(p) {
    var editing = !p.has_key || _edit[p.slug] === true;
    var h = '<div class="gl-aik-card"><div class="gl-aik-hd">' +
      '<span class="gl-aik-ic">' + esc(p.emoji) + '</span>' +
      '<span class="gl-aik-nm">' + esc(p.name) + '</span>' + badge(p) + '</div>';

    if (editing) {
      h += '<div class="gl-aik-hint">Schlüssel holen: ' + esc(p.hint) + '</div>' +
        '<input class="gl-aik-in" type="password" autocomplete="off" autocapitalize="off" ' +
        'autocorrect="off" spellcheck="false" data-in="' + esc(p.slug) + '" ' +
        'placeholder="Schlüssel hier einfügen">' +
        '<div class="gl-aik-row">' +
        '<button class="gl-aik-btn" type="button" data-act="save" data-slug="' +
          esc(p.slug) + '">Speichern und prüfen</button>' +
        (p.has_key ? '<button class="gl-aik-btn ghost" type="button" data-act="cancel" ' +
          'data-slug="' + esc(p.slug) + '">Abbrechen</button>' : '') +
        '</div>';
    } else {
      h += '<div class="gl-aik-row">' +
        '<button class="gl-aik-btn ghost" type="button" data-act="test" data-slug="' +
          esc(p.slug) + '">Erneut prüfen</button>' +
        '<button class="gl-aik-btn ghost" type="button" data-act="edit" data-slug="' +
          esc(p.slug) + '">Ersetzen</button>' +
        '<button class="gl-aik-btn warn" type="button" data-act="del" data-slug="' +
          esc(p.slug) + '">Entfernen</button></div>';
    }
    return h + '</div>';
  }

  function view(root, s) {
    var list = (s && s.providers) || [];
    root.innerHTML = '<div class="gl-aik-wrap">' +
      '<h1 class="gl-aik-h1">KI-Zugang</h1>' +
      '<p class="gl-aik-lead">Hinterlege den Schlüssel <b>eines</b> Anbieters. ' +
      'Er wird für Textvorschläge genutzt — Betreffzeilen, Mailtexte, ganze ' +
      'Sequenzen. Mehrere Schlüssel bringen keinen Vorteil.</p>' +
      '<div class="gl-aik-note"><span>i</span><span>Der Versand läuft ' +
      '<b>auch ohne Schlüssel</b> weiter. Ohne ihn schreibst du deine Texte ' +
      'nur selbst. Die Kosten rechnet der Anbieter direkt mit dir ab.</span></div>' +
      list.map(card).join('') +
      '<button class="gl-aik-btn ghost" type="button" data-act="dom" ' +
      'style="width:100%">Zur Absenderdomain</button></div>';
  }

  // ── Verhalten ────────────────────────────────────────────────────
  function nav(p) {
    var g = G();
    if (g.nav) g.nav(p);
    else if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(p);
    else location.href = p;
  }

  function keyOf(slug) {
    var el = document.querySelector('[data-in="' + slug + '"]');
    return el ? (el.value || '').trim() : '';
  }

  async function call(method, path, body, btn, label) {
    if (_busy) return null;
    _busy = true;
    if (btn) { btn.disabled = true; btn.textContent = label; }

    var r = null, msg = '';
    try {
      r = method === 'get' ? await API.get(path) : await API.post(path, body || {});
    } catch (ex) {
      msg = (ex && (ex.message || ex.error)) || '';
    }
    _busy = false;
    if (!r) toast('error', msg || 'Vorgang gerade nicht möglich.');
    return r;
  }

  async function act(a, slug, btn, paint) {
    if (a === 'dom') { nav(DOMAIN_PATH); return; }
    if (a === 'edit') { _edit[slug] = true; paint(); return; }
    if (a === 'cancel') { _edit[slug] = false; paint(); return; }

    if (a === 'save') {
      var k = keyOf(slug);
      if (!k) { toast('error', 'Bitte den Schlüssel einfügen.'); return; }
      var r = await call('post', API_BASE, { provider: slug, api_key: k },
        btn, 'Wird geprüft\u2026');
      if (!r) { if (btn) { btn.disabled = false; btn.textContent = 'Speichern und prüfen'; } return; }
      _edit[slug] = false;
      _state = r;
      paint();
      // Gespeichert heisst nicht verbunden: das Backend prueft sofort mit
      // und liefert den Status mit. Ein pauschales "Erfolg" waere gelogen.
      var p = (r.providers || []).filter(function (x) { return x.slug === slug; })[0];
      if (p && p.test_status === 'failed') {
        toast('error', 'Gespeichert, aber der Anbieter hat den Schlüssel abgelehnt.');
      } else {
        toast('success', 'Schlüssel gespeichert, Verbindung steht.');
      }
      return;
    }

    if (a === 'test') {
      var t = await call('post', API_BASE + '/test', { provider: slug }, btn, 'Prüfe\u2026');
      if (!t) { if (btn) { btn.disabled = false; btn.textContent = 'Erneut prüfen'; } return; }
      _state = t;
      paint();
      toast('success', 'Verbindung steht.');
      return;
    }

    if (a === 'del') {
      if (!window.confirm('Schlüssel wirklich entfernen? KI-Textvorschläge stehen ' +
          'danach nicht mehr zur Verfügung.')) return;
      var d = await call('post', API_BASE + '/delete', { provider: slug }, btn, 'Entferne\u2026');
      if (!d) { if (btn) { btn.disabled = false; btn.textContent = 'Entfernen'; } return; }
      _edit[slug] = false;
      _state = d;
      paint();
      toast('success', 'Schlüssel entfernt.');
    }
  }

  // Delegierter Handler genau EINMAL je Container — er ueberlebt das
  // Neuzeichnen, ein zweiter wuerde jede Aktion doppelt ausloesen.
  function bindOnce(root, paint) {
    if (root.__glAikBound) return;
    root.__glAikBound = true;
    root.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('[data-act]') : null;
      if (!b) return;
      act(b.getAttribute('data-act'), b.getAttribute('data-slug') || '', b, paint);
    });
  }

  // ── Einstieg ─────────────────────────────────────────────────────
  async function render(el) {
    if (!el) return;
    styles();
    el.innerHTML = '<div class="gl-aik-wrap">' +
      '<div class="skeleton" style="height:200px;border-radius:14px"></div></div>';

    var s = null;
    try { s = await API.get(API_BASE); } catch (e) { s = null; }

    if (!s) {
      el.innerHTML = '<div class="gl-aik-wrap"><div class="gl-aik-empty">' +
        'Bereich gerade nicht erreichbar. Falls du den Autoresponder noch nicht ' +
        'aktiviert hast, starte auf der Übersicht.</div></div>';
      return;
    }

    _state = s;
    _edit = {};
    function paint() { view(el, _state); bindOnce(el, paint); }
    paint();
  }

  async function Page(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('KI-Zugang');
    await render(el);
  }

  if (typeof Router !== 'undefined' && Router.add) {
    Router.add(PATH, Page, { auth: true });
  }

  // ── Menueeintrag in der Schiene ──────────────────────────────────
  var IC_AI = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<circle cx="12" cy="12" r="3"/><path d="M12 2v3"/><path d="M12 19v3"/>' +
    '<path d="M2 12h3"/><path d="M19 12h3"/><path d="M5 5l2 2"/><path d="M17 17l2 2"/>' +
    '<path d="M19 5l-2 2"/><path d="M7 17l-2 2"/></svg>';

  function railSync() {
    var rail = document.getElementById('gl-ar-rail');
    if (!rail || rail.querySelector('[data-go="' + PATH + '"]')) return;

    // Unter "Einrichtung", direkt vor der Absenderdomain: beides wird
    // einmal eingerichtet und danach kaum wieder angefasst.
    var dom = rail.querySelector('[data-go="' + DOMAIN_PATH + '"]');
    if (!dom || !dom.parentNode) return;

    var b = document.createElement('button');
    b.className = 'gl-arn-i';
    b.type = 'button';
    b.setAttribute('data-go', PATH);
    b.innerHTML = IC_AI + '<span>KI-Zugang</span>';
    dom.parentNode.insertBefore(b, dom);
    if (location.pathname === PATH) b.classList.add('on');
  }
  setInterval(railSync, 500);
  railSync();

  // ── Kachel auf der Startseite ────────────────────────────────────
  (function patchTiles() {
    var g = window.GLAutoresponder;
    if (!g || !g.tiles) return setTimeout(patchTiles, 300);
    if (g.__aikTiles) return;
    g.__aikTiles = true;

    var orig = g.tiles;
    g.tiles = function () {
      var html = orig.apply(null, arguments);
      if (typeof html !== 'string' || html.indexOf(PATH) !== -1) return html;
      var tile = '<button class="gl-ar-tile" data-go="' + PATH + '">' +
        '<span class="gl-ar-tile-ic">\u2728</span><span>' +
        '<span class="gl-ar-tile-t">KI-Zugang</span>' +
        '<span class="gl-ar-tile-s" style="display:block">Eigenen Schlüssel hinterlegen</span>' +
        '</span></button>';
      var i = html.lastIndexOf('</div>');
      return i === -1 ? html + tile : html.slice(0, i) + tile + html.slice(i);
    };
  })();
})();
