/**
 * member-autoresponder-doi.js v1.1 (26.08.2026)
 *
 * Bereich "Bestaetigungsmail": Betreff, Ueberschrift, Text, Knopf.
 * Backend: GET/POST /api/v1/member/autoresponder/doi
 *
 * v1.1: Vorschau zeigt den Ersatz-Textlink unter dem Knopf (ArDoiMailService
 *       v1.1). Die Vorschau muss zeigen, was wirklich rausgeht — sonst
 *       waere sie eine zweite, falsche Wahrheit.
 *
 * EIGENE SEITE statt Teil der Absender-Seite: dort steht, WER sendet,
 * hier WAS in der ersten Mail steht. Zwei Vorgaenge, zwei Seiten.
 *
 * LIVE-VORSCHAU IM BROWSER: der Kunde sieht beim Tippen, was ankommt.
 * Aufbau und Wortlaut entsprechen ArDoiMailService::html() — Knopf,
 * Ersatzlink und der Hinweis "nicht angemeldet?" sind fest und werden
 * hier nur ANGEZEIGT, nicht bearbeitet. Sie sind der Nachweis der
 * Einwilligung (§ 7 UWG).
 *
 * Leere Felder = Vorgabetext. Der steht als Platzhalter im Feld.
 *
 * EIGENSTAENDIGES CSS (gl-doi-), mobil einspaltig, 16px in Eingaben
 * (sonst zoomt iOS). Kein MutationObserver — setInterval mit Wachflagge.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/bestaetigungsmail';
  var SENDER_PATH = '/autoresponder/absender';
  var API_BASE = '/member/autoresponder/doi';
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
    if (document.getElementById('gl-doi-styles')) return;
    var css =
      '.gl-doi-wrap{max-width:640px;margin:0 auto;padding:16px}' +
      '.gl-doi-h1{font-size:19px;font-weight:700;margin:0 0 12px;color:var(--text,#1e293b)}' +
      '.gl-doi-card{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:12px;padding:14px;margin-bottom:12px}' +
      '.gl-doi-lead{font-size:13.5px;line-height:1.65;color:var(--text-muted,#64748b);margin:0}' +
      '.gl-doi-lbl{display:block;font-size:11px;font-weight:700;text-transform:uppercase;' +
        'letter-spacing:.5px;color:var(--text-muted,#94a3b8);margin:14px 0 5px}' +
      '.gl-doi-lbl:first-child{margin-top:0}' +
      '.gl-doi-in,.gl-doi-ta{width:100%;box-sizing:border-box;padding:12px 13px;font-size:16px;' +
        'font-family:inherit;border:1px solid var(--border,#e2e8f0);border-radius:11px;' +
        'background:var(--card-bg,#fff);color:var(--text,#0f172a);line-height:1.5}' +
      '.gl-doi-ta{min-height:110px;resize:vertical}' +
      '.gl-doi-in:focus,.gl-doi-ta:focus{outline:2px solid #22D3EE;outline-offset:-1px}' +
      '.gl-doi-hint{font-size:11.5px;line-height:1.6;color:var(--text-muted,#94a3b8);margin-top:6px}' +
      '.gl-doi-cnt{float:right;font-variant-numeric:tabular-nums}' +
      '.gl-doi-note{display:flex;gap:9px;align-items:flex-start;font-size:12.5px;line-height:1.6;' +
        'border-radius:11px;padding:11px 12px;margin-bottom:12px;background:#FFF7ED;color:#9A3412}' +
      '.gl-doi-btn{width:100%;background:#0891B2;color:#fff;border:0;font-weight:700;' +
        'font-size:14.5px;padding:13px;border-radius:11px;cursor:pointer;font-family:inherit}' +
      '.gl-doi-btn:disabled{opacity:.55;cursor:default}' +
      '.gl-doi-btn.ghost{background:transparent;color:#0E7490;' +
        'border:1px solid var(--border,#e2e8f0);margin-top:9px}' +
      '.gl-doi-mail{background:#fff;border:1px solid #e2e8f0;border-radius:11px;padding:14px;' +
        'color:#0f172a;overflow-wrap:anywhere}' +
      '.gl-doi-from{font-size:12px;color:#64748b;border-bottom:1px solid #e2e8f0;' +
        'padding-bottom:9px;margin-bottom:11px;line-height:1.6}' +
      '.gl-doi-subj{font-size:15px;font-weight:700;line-height:1.4;margin:0 0 10px}' +
      '.gl-doi-head{font-size:17px;font-weight:800;line-height:1.35;margin:0 0 9px}' +
      '.gl-doi-body{font-size:14px;line-height:1.65;margin:0 0 14px;white-space:pre-wrap}' +
      '.gl-doi-cta{display:inline-block;background:#0891B2;color:#fff;font-weight:700;' +
        'font-size:14px;padding:11px 18px;border-radius:10px}' +
      '.gl-doi-alt{font-size:12px;color:#64748b;line-height:1.6;margin:13px 0 0}' +
      '.gl-doi-alt u{color:#0E7490;font-weight:600}' +
      '.gl-doi-fix{font-size:11.5px;color:#94a3b8;line-height:1.6;margin:9px 0 0}' +
      '.gl-doi-err{font-size:12.5px;color:#dc2626;line-height:1.5;margin-top:9px}' +
      '.gl-doi-empty{padding:40px 18px;text-align:center;font-size:14px;line-height:1.6;' +
        'color:var(--text-muted,#94a3b8)}' +
      'body.gl-ar-dark .gl-doi-h1{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-doi-card{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-doi-in,body.gl-ar-dark .gl-doi-ta{' +
        'background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-doi-note{background:rgba(245,158,11,.16);color:#fcd34d}';
    var s = document.createElement('style');
    s.id = 'gl-doi-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Ansicht ──────────────────────────────────────────────────────
  function form(s) {
    var v = s.values || {};
    var d = s.defaults || {};
    var l = s.limits || {};
    return '<div class="gl-doi-card">' +
      '<label class="gl-doi-lbl" for="gl-doi-subj">Betreff</label>' +
      '<input class="gl-doi-in" id="gl-doi-subj" type="text" maxlength="' + (l.subject || 120) +
        '" placeholder="' + esc(d.subject) + '" value="' + esc(v.subject) + '">' +
      '<div class="gl-doi-hint">Klar und wiedererkennbar. Kein Angebot, keine ' +
        'Reisserei \u2014 diese Mail fordert nur zur Best\u00e4tigung auf.</div>' +

      '<label class="gl-doi-lbl" for="gl-doi-head">\u00dcberschrift ' +
        '<span style="text-transform:none;letter-spacing:0">(optional)</span></label>' +
      '<input class="gl-doi-in" id="gl-doi-head" type="text" maxlength="' + (l.headline || 90) +
        '" placeholder="Leer lassen f\u00fcr keine \u00dcberschrift" value="' + esc(v.headline) + '">' +

      '<label class="gl-doi-lbl" for="gl-doi-text">Text ' +
        '<span class="gl-doi-cnt" id="gl-doi-cnt"></span></label>' +
      '<textarea class="gl-doi-ta" id="gl-doi-text" maxlength="' + (l.text || 600) + '" ' +
        'placeholder="' + esc(d.text) + '">' + esc(v.text) + '</textarea>' +
      '<div class="gl-doi-hint">Die Anrede setzen wir davor. Leerzeile = neuer Absatz. ' +
        'Formatierungen und Links werden entfernt.</div>' +

      '<label class="gl-doi-lbl" for="gl-doi-cta">Beschriftung des Knopfes</label>' +
      '<input class="gl-doi-in" id="gl-doi-cta" type="text" maxlength="' + (l.button || 40) +
        '" placeholder="' + esc(d.button) + '" value="' + esc(v.button) + '">' +

      '<div class="gl-doi-err" id="gl-doi-err" style="display:none"></div>' +
      '<button class="gl-doi-btn" type="button" id="gl-doi-save" ' +
        'style="margin-top:14px">Speichern</button>' +
      '<button class="gl-doi-btn ghost" type="button" id="gl-doi-snd">' +
        'Zum Absender</button></div>';
  }

  function previewBox() {
    return '<div class="gl-doi-card">' +
      '<label class="gl-doi-lbl">Vorschau</label>' +
      '<div class="gl-doi-mail">' +
        '<div class="gl-doi-from" id="gl-doi-p-from"></div>' +
        '<p class="gl-doi-subj" id="gl-doi-p-subj"></p>' +
        '<p class="gl-doi-head" id="gl-doi-p-head" style="display:none"></p>' +
        '<div class="gl-doi-body" id="gl-doi-p-body"></div>' +
        '<span class="gl-doi-cta" id="gl-doi-p-cta"></span>' +
        '<p class="gl-doi-alt">Der Knopf funktioniert nicht? Dann nutze diesen Link: ' +
        '<u>Anmeldung best\u00e4tigen</u></p>' +
        '<p class="gl-doi-fix">Oder kopiere diese Adresse in deinen Browser: ' +
        '[Best\u00e4tigungslink]<br>' +
        'Du hast dich nicht angemeldet? Dann ignoriere diese Mail einfach.<br>' +
        'Darunter: dein Impressum und der Abmeldelink.</p>' +
      '</div></div>';
  }

  function view(root, s, reload) {
    root.innerHTML = '<div class="gl-doi-wrap">' +
      '<h1 class="gl-doi-h1">Best\u00e4tigungsmail</h1>' +
      '<div class="gl-doi-note"><span>!</span><span>Diese Mail darf <b>keine Werbung</b> ' +
        'enthalten \u2014 nur die Aufforderung zur Best\u00e4tigung. Knopf, Ersatzlink und ' +
        'der Hinweis am Ende sind fest: sie sind dein Nachweis der Einwilligung.</span></div>' +
      form(s) + previewBox() + '</div>';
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
    var d = s.defaults || {};
    var from = document.getElementById('gl-doi-p-from');
    if (!from) return;

    from.innerHTML = '<b>' + esc(s.from_name || 'Absendername') + '</b> &lt;' +
      esc(s.from_email || 'kontakt@deine-domain.de') + '&gt;';

    var subj = document.getElementById('gl-doi-p-subj');
    if (subj) subj.textContent = val('gl-doi-subj') || d.subject || '';

    var head = document.getElementById('gl-doi-p-head');
    var hv = val('gl-doi-head');
    if (head) {
      head.textContent = hv;
      head.style.display = hv ? 'block' : 'none';
    }

    var body = document.getElementById('gl-doi-p-body');
    if (body) body.textContent = 'Hallo Vorname,\n' + (val('gl-doi-text') || d.text || '');

    var cta = document.getElementById('gl-doi-p-cta');
    if (cta) cta.textContent = val('gl-doi-cta') || d.button || '';

    var cnt = document.getElementById('gl-doi-cnt');
    var ta = document.getElementById('gl-doi-text');
    var max = (s.limits && s.limits.text) || 600;
    if (cnt && ta) cnt.textContent = (ta.value || '').length + '/' + max;
  }

  function showErr(msg) {
    var el = document.getElementById('gl-doi-err');
    if (!el) { toast('error', msg); return; }
    el.textContent = msg;
    el.style.display = 'block';
  }

  // Delegierten Handler genau EINMAL setzen — der Container ueberlebt das
  // Neuzeichnen, sonst liefe die Vorschau nach dem Speichern mehrfach.
  function bind(root, reload) {
    if (!root.__glDoiBound) {
      root.__glDoiBound = true;
      root.addEventListener('input', function (e) {
        var id = e.target && e.target.id;
        if (id === 'gl-doi-subj' || id === 'gl-doi-head' ||
            id === 'gl-doi-text' || id === 'gl-doi-cta') preview();
      });
    }

    var snd = document.getElementById('gl-doi-snd');
    if (snd) snd.onclick = function () { nav(SENDER_PATH); };

    var save = document.getElementById('gl-doi-save');
    if (save) save.onclick = function () { submit(save, reload); };
  }

  async function submit(btn, reload) {
    if (_busy) return;
    var err = document.getElementById('gl-doi-err');
    if (err) err.style.display = 'none';

    _busy = true;
    btn.disabled = true;
    btn.textContent = 'Wird gespeichert\u2026';

    var r = null, msg = '';
    try {
      r = await API.post(API_BASE, {
        subject: val('gl-doi-subj'),
        headline: val('gl-doi-head'),
        text: val('gl-doi-text'),
        button: val('gl-doi-cta')
      });
    } catch (ex) {
      msg = (ex && (ex.message || ex.error)) || '';
    }

    _busy = false;
    btn.disabled = false;
    btn.textContent = 'Speichern';

    if (!r) {
      showErr(msg || 'Best\u00e4tigungsmail konnte nicht gespeichert werden.');
      return;
    }
    toast('success', 'Best\u00e4tigungsmail gespeichert.');
    reload(r);
  }

  // ── Einstieg ─────────────────────────────────────────────────────
  async function render(el) {
    if (!el) return;
    styles();
    el.innerHTML = '<div class="gl-doi-wrap">' +
      '<div class="skeleton" style="height:220px;border-radius:14px"></div></div>';

    var s = null;
    try { s = await API.get(API_BASE); } catch (e) { s = null; }

    if (!s) {
      el.innerHTML = '<div class="gl-doi-wrap"><div class="gl-doi-empty">' +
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
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Best\u00e4tigungsmail');
    await render(el);
  }

  if (typeof Router !== 'undefined' && Router.add) {
    Router.add(PATH, Page, { auth: true });
  }

  // ── Menueeintrag in der Schiene (Muster: sender/nav-domain-patch) ─
  var IC_OK = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<path d="M22 12v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h11"/>' +
    '<path d="m6 9 6 4 4-2.6"/><path d="m17 6 2.5 2.5L24 4"/></svg>';

  function railSync() {
    var rail = document.getElementById('gl-ar-rail');
    if (!rail || rail.querySelector('[data-go="' + PATH + '"]')) return;

    // Direkt hinter den Absender: erst wer sendet, dann die erste Mail.
    var sndBtn = rail.querySelector('[data-go="' + SENDER_PATH + '"]');
    if (!sndBtn || !sndBtn.parentNode) return;

    var b = document.createElement('button');
    b.className = 'gl-arn-i';
    b.type = 'button';
    b.setAttribute('data-go', PATH);
    b.innerHTML = IC_OK + '<span>Best\u00e4tigungsmail</span>';
    sndBtn.parentNode.insertBefore(b, sndBtn.nextSibling);
    if (location.pathname === PATH) b.classList.add('on');
  }
  setInterval(railSync, 500);
  railSync();

  // ── Kachel auf der Startseite ────────────────────────────────────
  (function patchTiles() {
    var g = window.GLAutoresponder;
    if (!g || !g.tiles || g.__doiTiles) {
      if (!g || !g.tiles) return setTimeout(patchTiles, 300);
      return;
    }
    var orig = g.tiles;
    g.__doiTiles = true;
    g.tiles = function () {
      var html = orig.apply(null, arguments);
      if (typeof html !== 'string' || html.indexOf(PATH) !== -1) return html;
      var tile = '<button class="gl-ar-tile" data-go="' + PATH + '">' +
        '<span class="gl-ar-tile-ic">\u2705</span><span>' +
        '<span class="gl-ar-tile-t">Best\u00e4tigungsmail</span>' +
        '<span class="gl-ar-tile-s" style="display:block">Text des Double-Opt-in</span>' +
        '</span></button>';
      var i = html.lastIndexOf('</div>');
      return i === -1 ? html + tile : html.slice(0, i) + tile + html.slice(i);
    };
  })();
})();
