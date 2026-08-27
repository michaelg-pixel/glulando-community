/**
 * member-ar-ai-keys.js v1.1 (27.08.2026)
 *
 * v1.1: Fuehrung statt reiner Schluesselverwaltung — Kostenanker,
 *       Anthropic als Empfehlung (andere hinter Aufklapper), Direktlink
 *       zur Anbieterkonsole, Sichtbarkeits-Umschalter, Praefix-Vorpruefung
 *       (spart den teuren Roundtrip), Fehlergrund bleibt in der Karte
 *       stehen, tested_at sichtbar, Entfernen inline bestaetigt,
 *       Badge "mitgenutzt" -> "Plattform-Zugang", CTA zum KI-Funnel.
 * v1.0: Bereich "KI-Zugang" (Anthropic, OpenAI, Gemini).
 *
 * Backend: /member/autoresponder/ai-keys — liefert nie den Klartext,
 * darum ist das Feld beim Ersetzen leer. Kein MutationObserver.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/ki';
  var DOMAIN_PATH = '/autoresponder/domain';
  var FLOWS_PATH = '/autoresponder/kampagnen';
  var API_BASE = '/member/autoresponder/ai-keys';
  var PRIMARY = 'anthropic';

  // Praefixe sind bei allen dreien stabil — ein Tippfehler faellt so ohne
  // Netzaufruf auf.
  var PFX = { anthropic: /^sk-ant-/, openai: /^sk-/, gemini: /^AIza/ };
  var PFX_TXT = { anthropic: 'sk-ant-…', openai: 'sk-…', gemini: 'AIza…' };

  var _state = null;
  var _edit = {};
  var _msg = {};
  var _confirm = '';
  var _more = false;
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

  /** "vor 3 Tagen" — ohne Bibliothek, tolerant gegen MySQL-Format. */
  function since(ts) {
    if (!ts) return '';
    // MySQL laeuft in UTC, der Browser in Europe/Berlin — ohne das Z
    // waere die Angabe um den Zeitzonenversatz daneben.
    var v = String(ts).replace(' ', 'T');
    if (!/[Zz]|[+-]\d{2}:?\d{2}$/.test(v)) v += 'Z';
    var d = new Date(v);
    var s = (Date.now() - d.getTime()) / 1000;
    if (isNaN(s) || s < -300) return '';
    if (s < 90) return 'gerade eben';
    if (s < 5400) return 'vor ' + Math.round(s / 60) + ' Min.';
    if (s < 129600) return 'vor ' + Math.round(s / 3600) + ' Std.';
    return 'vor ' + Math.round(s / 86400) + ' Tagen';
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
      '.gl-aik-card.rec{border-color:#22D3EE}' +
      '.gl-aik-hd{display:flex;align-items:center;gap:9px;flex-wrap:wrap}' +
      '.gl-aik-ic{font-size:20px;line-height:1;flex-shrink:0}' +
      '.gl-aik-nm{font-size:14.5px;font-weight:700;flex:1;min-width:0;color:var(--text,#0f172a)}' +
      '.gl-aik-bg{font-size:10.5px;font-weight:700;letter-spacing:.3px;padding:4px 8px;' +
        'border-radius:7px;flex-shrink:0;background:#f1f5f9;color:#64748b}' +
      '.gl-aik-bg.ok{background:#D1FAE5;color:#065F46}' +
      '.gl-aik-bg.no{background:#FEE2E2;color:#B91C1C}' +
      '.gl-aik-bg.wt{background:#FEF3C7;color:#92400E}' +
      '.gl-aik-bg.rc{background:#CFFAFE;color:#155E75}' +
      '.gl-aik-hint{font-size:12px;line-height:1.6;color:var(--text-muted,#94a3b8);margin-top:8px;' +
        'overflow-wrap:anywhere}' +
      '.gl-aik-lk{color:#0E7490;font-weight:700;text-decoration:none;white-space:nowrap}' +
      '.gl-aik-inw{position:relative;margin-top:10px}' +
      '.gl-aik-in{width:100%;box-sizing:border-box;padding:12px 46px 12px 13px;font-size:16px;' +
        'font-family:ui-monospace,SFMono-Regular,Menlo,monospace;border:1px solid ' +
        'var(--border,#e2e8f0);border-radius:11px;background:var(--card-bg,#fff);' +
        'color:var(--text,#0f172a)}' +
      '.gl-aik-in:focus{outline:2px solid #22D3EE;outline-offset:-1px}' +
      '.gl-aik-eye{position:absolute;right:4px;top:50%;transform:translateY(-50%);width:38px;' +
        'height:38px;border:0;background:transparent;cursor:pointer;font-size:16px;line-height:1;' +
        'color:#64748b;border-radius:9px}' +
      '.gl-aik-row{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}' +
      '.gl-aik-btn{flex:1 1 auto;min-width:120px;background:#0891B2;color:#fff;border:0;' +
        'font-weight:700;font-size:13.5px;padding:12px;border-radius:10px;cursor:pointer;' +
        'font-family:inherit}' +
      '.gl-aik-btn:disabled{opacity:.55;cursor:default}' +
      '.gl-aik-btn.ghost{background:transparent;color:#0E7490;border:1px solid var(--border,#e2e8f0)}' +
      '.gl-aik-btn.warn{background:transparent;color:#B91C1C;border:1px solid var(--border,#e2e8f0)}' +
      '.gl-aik-btn.solidwarn{background:#B91C1C;color:#fff}' +
      '.gl-aik-note{display:flex;gap:9px;align-items:flex-start;font-size:12.5px;line-height:1.6;' +
        'border-radius:11px;padding:11px 12px;margin-bottom:12px;background:#EFF6FF;color:#1E40AF}' +
      '.gl-aik-err{font-size:12.5px;line-height:1.6;background:#FEE2E2;color:#991B1B;' +
        'border-radius:10px;padding:10px 11px;margin-top:10px;overflow-wrap:anywhere}' +
      '.gl-aik-meta{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:8px}' +
      '.gl-aik-cta{background:#ECFEFF;border:1px solid #A5F3FC;border-radius:12px;padding:14px;' +
        'margin-bottom:11px}' +
      '.gl-aik-cta b{display:block;font-size:14px;color:#155E75;margin-bottom:4px}' +
      '.gl-aik-cta span{font-size:12.5px;line-height:1.6;color:#0E7490}' +
      '.gl-aik-empty{padding:40px 18px;text-align:center;font-size:14px;line-height:1.6;' +
        'color:var(--text-muted,#94a3b8)}' +
      'body.gl-ar-dark .gl-aik-h1,body.gl-ar-dark .gl-aik-nm{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-aik-card{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-aik-card.rec{border-color:#0E7490}' +
      'body.gl-ar-dark .gl-aik-in{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-aik-bg{background:#0B1220;color:#94a3b8}' +
      'body.gl-ar-dark .gl-aik-note{background:rgba(59,130,246,.16);color:#bfdbfe}' +
      'body.gl-ar-dark .gl-aik-err{background:rgba(220,38,38,.18);color:#fecaca}' +
      'body.gl-ar-dark .gl-aik-cta{background:rgba(34,211,238,.12);border-color:#155E75}' +
      'body.gl-ar-dark .gl-aik-cta b{color:#a5f3fc}' +
      'body.gl-ar-dark .gl-aik-cta span{color:#cffafe}';
    var s = document.createElement('style');
    s.id = 'gl-aik-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Ansicht ──────────────────────────────────────────────────────
  function badge(p) {
    if (!p.has_key) {
      // Geliehener Zugang der Plattform. Im Kundeninstall gibt es den nicht.
      if (p.source && p.source !== 'none' && p.source !== 'blocked' && p.source !== 'webapp') {
        return '<span class="gl-aik-bg">Plattform-Zugang</span>';
      }
      return '<span class="gl-aik-bg">nicht hinterlegt</span>';
    }
    if (p.test_status === 'success') return '<span class="gl-aik-bg ok">verbunden</span>';
    if (p.test_status === 'failed') return '<span class="gl-aik-bg no">Fehler</span>';
    return '<span class="gl-aik-bg wt">ungeprüft</span>';
  }

  function card(p) {
    var editing = !p.has_key || _edit[p.slug] === true;
    var rec = p.slug === PRIMARY;
    var h = '<div class="gl-aik-card' + (rec ? ' rec' : '') + '"><div class="gl-aik-hd">' +
      '<span class="gl-aik-ic">' + esc(p.emoji) + '</span>' +
      '<span class="gl-aik-nm">' + esc(p.name) + '</span>' +
      (rec ? '<span class="gl-aik-bg rc">Empfohlen</span>' : '') + badge(p) + '</div>';

    if (editing) {
      h += '<div class="gl-aik-hint">Schlüssel holen: ' + esc(p.hint) +
        (p.website ? ' &middot; <a class="gl-aik-lk" href="' + esc(p.website) +
          '" target="_blank" rel="noopener">Öffnen \u2197</a>' : '') + '</div>' +
        '<div class="gl-aik-inw">' +
        '<input class="gl-aik-in" type="password" autocomplete="off" autocapitalize="off" ' +
        'autocorrect="off" spellcheck="false" data-in="' + esc(p.slug) + '" ' +
        'placeholder="' + esc(PFX_TXT[p.slug] || 'Schlüssel einfügen') + '">' +
        '<button class="gl-aik-eye" type="button" data-act="eye" data-slug="' + esc(p.slug) +
        '" aria-label="Schlüssel anzeigen">\uD83D\uDC41</button></div>' +
        '<div class="gl-aik-row">' +
        '<button class="gl-aik-btn" type="button" data-act="save" data-slug="' +
          esc(p.slug) + '">Speichern und prüfen</button>' +
        (p.has_key ? '<button class="gl-aik-btn ghost" type="button" data-act="cancel" ' +
          'data-slug="' + esc(p.slug) + '">Abbrechen</button>' : '') +
        '</div>';
    } else if (_confirm === p.slug) {
      h += '<div class="gl-aik-hint">Schlüssel wirklich entfernen? KI-Textvorschläge ' +
        'stehen danach nicht mehr zur Verfügung.</div><div class="gl-aik-row">' +
        '<button class="gl-aik-btn solidwarn" type="button" data-act="delyes" data-slug="' +
          esc(p.slug) + '">Ja, entfernen</button>' +
        '<button class="gl-aik-btn ghost" type="button" data-act="delno" data-slug="' +
          esc(p.slug) + '">Behalten</button></div>';
    } else {
      var t = since(p.tested_at);
      h += (t ? '<div class="gl-aik-meta">Zuletzt geprüft: ' + esc(t) + '</div>' : '') +
        '<div class="gl-aik-row">' +
        '<button class="gl-aik-btn ghost" type="button" data-act="test" data-slug="' +
          esc(p.slug) + '">Erneut prüfen</button>' +
        '<button class="gl-aik-btn ghost" type="button" data-act="edit" data-slug="' +
          esc(p.slug) + '">Ersetzen</button>' +
        '<button class="gl-aik-btn warn" type="button" data-act="del" data-slug="' +
          esc(p.slug) + '">Entfernen</button></div>';
    }

    if (_msg[p.slug]) h += '<div class="gl-aik-err">' + esc(_msg[p.slug]) + '</div>';
    return h + '</div>';
  }

  function view(root, s) {
    var list = (s && s.providers) || [];
    var prim = [], rest = [], restHas = false, connected = false;
    for (var i = 0; i < list.length; i++) {
      var p = list[i];
      if (p.has_key && p.test_status === 'success') connected = true;
      if (p.slug === PRIMARY) prim.push(p);
      else { rest.push(p); if (p.has_key) restHas = true; }
    }
    var showRest = _more || restHas;

    root.innerHTML = '<div class="gl-aik-wrap">' +
      '<h1 class="gl-aik-h1">KI-Zugang</h1>' +
      '<p class="gl-aik-lead">Hinterlege den Schlüssel <b>eines</b> Anbieters. ' +
      'Er wird für Textvorschläge genutzt — Betreffzeilen, Mailtexte, ganze ' +
      'Sequenzen. Mehrere Schlüssel bringen keinen Vorteil.<br>' +
      'Kosten: rund <b>1–3 €</b> für 100 geschriebene Mails.</p>' +
      '<div class="gl-aik-note"><span>i</span><span>Der Versand läuft ' +
      '<b>auch ohne Schlüssel</b> weiter — ohne ihn schreibst du deine Texte ' +
      'selbst. Abgerechnet wird direkt beim Anbieter; setze dort am besten ein ' +
      'monatliches Ausgabenlimit.</span></div>' +
      (connected ? '<div class="gl-aik-cta"><b>Zugang steht \u2713</b>' +
        '<span>Damit kann die KI ganze Kampagnen aus einer Verkaufsseite ' +
        'entwerfen.</span><div class="gl-aik-row">' +
        '<button class="gl-aik-btn" type="button" data-act="flows">' +
        '\u2728 Jetzt KI-Funnel erstellen</button></div></div>' : '') +
      prim.map(card).join('') +
      (showRest ? rest.map(card).join('')
        : '<button class="gl-aik-btn ghost" type="button" data-act="more" ' +
          'style="width:100%;margin-bottom:11px">Anderen Anbieter nutzen</button>') +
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

  /** Eingefuegte Schluessel bringen oft Leerzeichen oder Umbrueche mit. */
  function keyOf(slug) {
    var el = document.querySelector('[data-in="' + slug + '"]');
    return el ? (el.value || '').replace(/\s+/g, '') : '';
  }

  async function call(method, path, body) {
    if (_busy) return { r: null, msg: '' };
    _busy = true;
    var r = null, msg = '';
    try {
      r = method === 'get' ? await API.get(path) : await API.post(path, body || {});
    } catch (ex) {
      msg = (ex && (ex.message || ex.error)) || '';
    }
    _busy = false;
    return { r: r, msg: msg || (r ? '' : 'Vorgang gerade nicht möglich.') };
  }

  function nameOf(slug) {
    var l = (_state && _state.providers) || [];
    for (var i = 0; i < l.length; i++) if (l[i].slug === slug) return l[i].name;
    return slug;
  }

  function lock(btn, label) { if (btn) { btn.disabled = true; btn.textContent = label; } }

  async function act(a, slug, btn, paint) {
    if (a === 'dom') { nav(DOMAIN_PATH); return; }
    if (a === 'flows') { nav(FLOWS_PATH); return; }
    if (a === 'more') { _more = true; paint(); return; }
    if (a === 'edit') { _edit[slug] = true; _msg[slug] = ''; _confirm = ''; paint(); return; }
    if (a === 'cancel') { _edit[slug] = false; _msg[slug] = ''; paint(); return; }
    if (a === 'del') { _confirm = slug; _msg[slug] = ''; paint(); return; }
    if (a === 'delno') { _confirm = ''; paint(); return; }

    if (a === 'eye') {
      var el = document.querySelector('[data-in="' + slug + '"]');
      if (!el) return;
      var show = el.type === 'password';
      el.type = show ? 'text' : 'password';
      if (btn) btn.setAttribute('aria-label', show ? 'Schlüssel verbergen' : 'Schlüssel anzeigen');
      return;
    }

    if (a === 'save') {
      var k = keyOf(slug);
      if (!k) { _msg[slug] = 'Bitte den Schlüssel einfügen.'; paint(); return; }
      // Vorabpruefung spart einen Netzaufruf bei offensichtlich falschem Feld.
      var wrong = slug === 'openai' && /^sk-ant-/.test(k);
      if (k.length < 20 || wrong || (PFX[slug] && !PFX[slug].test(k))) {
        _msg[slug] = 'Das sieht nicht nach einem Schlüssel von ' + nameOf(slug) +
          ' aus — er beginnt mit ' + (PFX_TXT[slug] || '') + '.';
        paint();
        return;
      }
      lock(btn, 'Wird geprüft\u2026');
      var s = await call('post', API_BASE, { provider: slug, api_key: k });
      if (!s.r) {
        _msg[slug] = s.msg;
        paint();
        return;
      }
      _edit[slug] = false;
      _state = s.r;
      // Gespeichert heisst nicht verbunden — das Backend prueft sofort mit.
      var p = (s.r.providers || []).filter(function (x) { return x.slug === slug; })[0];
      if (p && p.test_status === 'failed') {
        _msg[slug] = 'Gespeichert, aber der Anbieter hat den Schlüssel abgelehnt. ' +
          'Bitte prüfe, ob er noch gültig ist und Guthaben vorhanden ist.';
        toast('error', 'Schlüssel wurde abgelehnt.');
      } else {
        _msg[slug] = '';
        toast('success', 'Schlüssel gespeichert, Verbindung steht.');
      }
      paint();
      return;
    }

    if (a === 'test') {
      lock(btn, 'Prüfe\u2026');
      var t = await call('post', API_BASE + '/test', { provider: slug });
      if (!t.r) { _msg[slug] = t.msg; paint(); return; }
      _state = t.r;
      _msg[slug] = '';
      paint();
      toast('success', 'Verbindung steht.');
      return;
    }

    if (a === 'delyes') {
      lock(btn, 'Entferne\u2026');
      var d = await call('post', API_BASE + '/delete', { provider: slug });
      if (!d.r) { _msg[slug] = d.msg; _confirm = ''; paint(); return; }
      _edit[slug] = false;
      _confirm = '';
      _msg[slug] = '';
      _state = d.r;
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
      if (!b || b.disabled) return;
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
    _msg = {};
    _confirm = '';
    _more = false;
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

    // Unter "Einrichtung", direkt vor der Absenderdomain.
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
