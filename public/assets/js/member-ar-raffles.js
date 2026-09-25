/**
 * member-ar-raffles.js v1.0 (25.09.2026)
 *
 * Bereich "Gewinnspiele": anlegen, Teilnehmer sehen, auslosen, Gewinner
 * und Nachweis anzeigen. Backend: /api/v1/member/autoresponder/raffles
 * (ArRaffleService). Muster wie member-ar-tags.js: eigene Route, Eintrag
 * in der Schiene, keine Aenderung an Shell oder Navigation.
 *
 * ZWEISTUFIG statt confirm(): Auslosen und Loeschen fragen in der Karte
 * selbst nach. Auslosen ist endgueltig — die Frage nennt die Teilnehmerzahl.
 *
 * TEILNAHMESCHLUSS: Eingabe per datetime-local in Ortszeit des Browsers
 * (Berlin); das Backend rechnet nach UTC um und zeigt Berliner Zeit an.
 *
 * Eigenes CSS (gl-rf-), 16px in Eingaben (iOS-Zoom), Dark Mode ueber
 * body.gl-ar-dark. Kein MutationObserver — setInterval mit Waechter.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/gewinnspiele';
  var FLOWS_PATH = '/autoresponder/kampagnen';
  var API_BASE = '/member/autoresponder/raffles';

  var _list = [];
  var _tags = [];
  var _open = 0;       // aufgeklappte Karte (Details)
  var _detail = null;  // geladene Details der aufgeklappten Karte
  var _ask = '';       // 'draw:ID' | 'del:ID'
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

  /** "2026-10-31 20:00" -> "31.10.2026, 20:00" */
  function de(s) {
    var m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(s || ''));
    return m ? m[3] + '.' + m[2] + '.' + m[1] + ', ' + m[4] + ':' + m[5] : '';
  }

  /** Teilnahmeschluss erreicht? Vergleich in Ortszeit — Anzeige kommt als Berliner Zeit. */
  function ended(r) {
    if (!r.ends_at) return true;
    var t = Date.parse(String(r.ends_at).replace(' ', 'T'));
    return isNaN(t) ? true : t <= Date.now();
  }

  // ── Styles ───────────────────────────────────────────────────────
  function styles() {
    if (document.getElementById('gl-rf-styles')) return;
    var css =
      '.gl-rf-wrap{max-width:680px;margin:0 auto;padding:16px}' +
      '.gl-rf-h1{font-size:19px;font-weight:700;margin:0 0 4px;color:var(--text,#1e293b)}' +
      '.gl-rf-lead{font-size:13px;line-height:1.6;color:var(--text-muted,#64748b);margin:0 0 14px}' +
      '.gl-rf-card{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:12px;padding:14px;margin-bottom:12px}' +
      '.gl-rf-lbl{display:block;font-size:11px;font-weight:700;text-transform:uppercase;' +
        'letter-spacing:.5px;color:var(--text-muted,#94a3b8);margin:12px 0 6px}' +
      '.gl-rf-lbl:first-child{margin-top:0}' +
      '.gl-rf-in{width:100%;box-sizing:border-box;padding:12px 13px;font-size:16px;' +
        'font-family:inherit;border:1px solid var(--border,#e2e8f0);border-radius:11px;' +
        'background:var(--card-bg,#fff);color:var(--text,#0f172a)}' +
      '.gl-rf-in:focus{outline:2px solid #22D3EE;outline-offset:-1px}' +
      '.gl-rf-two{display:flex;gap:10px}.gl-rf-two>div{flex:1;min-width:0}' +
      '.gl-rf-note{font-size:11.5px;line-height:1.55;color:var(--text-muted,#94a3b8);margin-top:6px}' +
      '.gl-rf-btn{width:100%;background:#0891B2;color:#fff;border:0;font-weight:700;' +
        'font-size:14.5px;padding:13px;border-radius:11px;cursor:pointer;font-family:inherit;margin-top:14px}' +
      '.gl-rf-btn:disabled{opacity:.55;cursor:default}' +
      '.gl-rf-top{display:flex;align-items:flex-start;gap:10px}' +
      '.gl-rf-main{flex:1;min-width:0}' +
      '.gl-rf-t{font-size:15px;font-weight:700;color:var(--text,#0f172a)}' +
      '.gl-rf-s{font-size:12.5px;color:var(--text-muted,#64748b);margin-top:3px;line-height:1.5}' +
      '.gl-rf-badge{font-size:10.5px;font-weight:700;letter-spacing:.3px;border-radius:6px;' +
        'padding:3px 7px;white-space:nowrap;flex-shrink:0}' +
      '.gl-rf-badge.open{background:#ECFEFF;color:#0E7490}' +
      '.gl-rf-badge.drawn{background:#DCFCE7;color:#15803D}' +
      '.gl-rf-badge.drawing{background:#FEF3C7;color:#B45309}' +
      '.gl-rf-kpis{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}' +
      '.gl-rf-kpis span{font-size:11.5px;font-weight:600;background:var(--bg,#F1F5F9);' +
        'color:var(--text,#334155);border-radius:99px;padding:4px 9px}' +
      '.gl-rf-acts{display:flex;gap:8px;margin-top:12px}' +
      '.gl-rf-mini{flex:1;border:1px solid var(--border,#e2e8f0);border-radius:9px;padding:10px;' +
        'font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;' +
        'background:transparent;color:var(--text-muted,#475569)}' +
      '.gl-rf-mini.pri{background:#0891B2;border-color:#0891B2;color:#fff}' +
      '.gl-rf-mini.dan{color:#DC2626;border-color:rgba(220,38,38,.3)}' +
      '.gl-rf-mini.red{background:#DC2626;border-color:#DC2626;color:#fff}' +
      '.gl-rf-mini:disabled{opacity:.5;cursor:default}' +
      '.gl-rf-ask{font-size:12.5px;line-height:1.55;color:#9A3412;background:#FFF7ED;' +
        'border-radius:10px;padding:10px 11px;margin-top:12px}' +
      '.gl-rf-ask b{display:block;margin-bottom:4px}' +
      '.gl-rf-det{margin-top:12px;border-top:1px solid var(--border,#eef2f7);padding-top:12px}' +
      '.gl-rf-win{display:flex;gap:10px;align-items:center;padding:7px 0;font-size:13.5px}' +
      '.gl-rf-rank{width:24px;height:24px;border-radius:50%;background:#FEF3C7;color:#B45309;' +
        'font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0}' +
      '.gl-rf-proof{font-size:11.5px;line-height:1.6;color:var(--text-muted,#64748b);' +
        'background:var(--bg,#F8FAFC);border-radius:9px;padding:9px 10px;margin-top:10px;' +
        'word-break:break-all}' +
      '.gl-rf-ok{color:#15803D;font-weight:700}.gl-rf-bad{color:#DC2626;font-weight:700}' +
      '.gl-rf-empty{padding:26px 14px;text-align:center;font-size:13.5px;line-height:1.6;' +
        'color:var(--text-muted,#94a3b8)}' +
      '@media(max-width:560px){.gl-rf-two{flex-direction:column;gap:0}}' +
      'body.gl-ar-dark .gl-rf-h1,body.gl-ar-dark .gl-rf-t{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-rf-card{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-rf-in{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-rf-kpis span,body.gl-ar-dark .gl-rf-proof{background:#0B1220;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-rf-mini{border-color:#1e2d4d;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-rf-mini.pri{color:#fff}' +
      'body.gl-ar-dark .gl-rf-det{border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-rf-win{color:#e2e8f0}' +
      'body.gl-ar-dark .gl-rf-ask{background:rgba(245,158,11,.16);color:#fcd34d}';
    var s = document.createElement('style');
    s.id = 'gl-rf-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Ansicht ──────────────────────────────────────────────────────
  var STATUS = { open: 'L\u00c4UFT', drawing: 'WIRD GEZOGEN', drawn: 'AUSGELOST' };

  function formView() {
    var opts = _tags.map(function (t) {
      return '<option value="' + esc(t.tag_key) + '">' + esc(t.label) + '</option>';
    }).join('');
    return '<div class="gl-rf-card">' +
      '<label class="gl-rf-lbl" for="rf-title">Neues Gewinnspiel</label>' +
      '<input class="gl-rf-in" id="rf-title" maxlength="160" placeholder="z.\u2009B. Abnehm-Paket Oktober">' +
      '<label class="gl-rf-lbl" for="rf-prize">Preis</label>' +
      '<input class="gl-rf-in" id="rf-prize" maxlength="200" placeholder="z.\u2009B. 3 Monate Ern\u00e4hrungscoaching">' +
      '<label class="gl-rf-lbl" for="rf-tag">Teilnahme-Tag</label>' +
      '<input class="gl-rf-in" id="rf-tag" maxlength="60" list="rf-tags" placeholder="z.\u2009B. gs-abnehmen-2026-10">' +
      '<datalist id="rf-tags">' + opts + '</datalist>' +
      '<div class="gl-rf-note">Diesen Tag vergibt das Anmeldeformular des Gewinnspiels. ' +
        'Es nehmen nur Kontakte teil, die ihre Anmeldung best\u00e4tigt haben.</div>' +
      '<div class="gl-rf-two">' +
        '<div><label class="gl-rf-lbl" for="rf-ends">Teilnahmeschluss</label>' +
          '<input class="gl-rf-in" id="rf-ends" type="datetime-local"></div>' +
        '<div><label class="gl-rf-lbl" for="rf-win">Gewinner</label>' +
          '<input class="gl-rf-in" id="rf-win" type="number" min="1" max="20" value="1"></div>' +
      '</div>' +
      '<button class="gl-rf-btn" type="button" id="rf-add">Anlegen</button>' +
    '</div>';
  }

  function detailView(r) {
    var d = _detail && _detail.id === r.id ? _detail : null;
    if (!d) return '<div class="gl-rf-det"><div class="gl-rf-s">L\u00e4dt\u2026</div></div>';

    var wins = (d.winner_list || []).map(function (w) {
      return '<div class="gl-rf-win"><span class="gl-rf-rank">' + w.rank + '</span>' +
        '<span style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis">' +
        (w.name ? '<b>' + esc(w.name) + '</b> \u00b7 ' : '') + esc(w.email) + '</span></div>';
    }).join('');

    var p = d.proof;
    var proof = p ? '<div class="gl-rf-proof">' +
      '<b>Nachweis:</b> ' + p.pool_size + ' Teilnehmer \u00b7 ' +
      (p.verified ? '<span class="gl-rf-ok">\u2713 nachgerechnet</span>'
                  : '<span class="gl-rf-bad">\u2717 Pr\u00fcfung fehlgeschlagen</span>') + '<br>' +
      'Liste (SHA-256): ' + esc(p.pool_hash) + '<br>' +
      'Zufallswert: ' + esc(p.seed) + '<br>' +
      'Verfahren: ' + esc(p.method) + '</div>' : '';

    return '<div class="gl-rf-det">' +
      (wins || '<div class="gl-rf-s">Noch nicht ausgelost.</div>') + proof +
      (d.status === 'drawn'
        ? '<div class="gl-rf-note">Gewinner tragen jetzt den Tag <b>gewinner-' + esc(d.tag) + '</b>. ' +
          'Eine Kampagne mit Start \u201eTag wird vergeben\u201c auf diesen Tag verschickt die ' +
          'Gewinnbenachrichtigung automatisch.</div>' +
          '<div class="gl-rf-acts"><button class="gl-rf-mini" data-flows="1">Zu den Kampagnen</button></div>'
        : '') +
    '</div>';
  }

  function cardView(r) {
    var canDraw = r.status === 'open' && ended(r);
    var ask = '';
    if (_ask === 'draw:' + r.id) {
      ask = '<div class="gl-rf-ask"><b>Jetzt auslosen?</b>' +
        r.participants + ' best\u00e4tigte Teilnehmer, ' + r.winners + ' Gewinner. ' +
        'Die Ziehung ist endg\u00fcltig und kann nicht wiederholt werden.' +
        '<div class="gl-rf-acts"><button class="gl-rf-mini pri" data-drawyes="' + r.id + '">Auslosen</button>' +
        '<button class="gl-rf-mini" data-no="1">Abbrechen</button></div></div>';
    } else if (_ask === 'del:' + r.id) {
      ask = '<div class="gl-rf-ask"><b>Gewinnspiel l\u00f6schen?</b>' +
        'Kontakte und Tags bleiben erhalten.' +
        '<div class="gl-rf-acts"><button class="gl-rf-mini red" data-delyes="' + r.id + '">L\u00f6schen</button>' +
        '<button class="gl-rf-mini" data-no="1">Behalten</button></div></div>';
    }

    var acts = '<div class="gl-rf-acts">' +
      (r.status === 'open'
        ? '<button class="gl-rf-mini pri" data-draw="' + r.id + '"' + (canDraw ? '' : ' disabled') + '>' +
            (canDraw ? 'Auslosen' : 'L\u00e4uft noch') + '</button>' +
          '<button class="gl-rf-mini dan" data-del="' + r.id + '">L\u00f6schen</button>'
        : '<button class="gl-rf-mini" data-det="' + r.id + '">' +
            (_open === r.id ? 'Schlie\u00dfen' : 'Gewinner & Nachweis') + '</button>') +
      '</div>';

    return '<div class="gl-rf-card">' +
      '<div class="gl-rf-top"><div class="gl-rf-main">' +
        '<div class="gl-rf-t">' + esc(r.title) + '</div>' +
        (r.prize ? '<div class="gl-rf-s">\uD83C\uDF81 ' + esc(r.prize) + '</div>' : '') +
      '</div><span class="gl-rf-badge ' + esc(r.status) + '">' + (STATUS[r.status] || r.status) + '</span></div>' +
      '<div class="gl-rf-kpis">' +
        '<span>' + r.participants + ' Teilnehmer</span>' +
        '<span>' + r.winners + ' Gewinner</span>' +
        '<span>Tag: ' + esc(r.tag) + '</span>' +
        (r.ends_at ? '<span>Schluss: ' + esc(de(r.ends_at)) + '</span>' : '<span>Kein Schluss</span>') +
      '</div>' + acts + ask +
      (_open === r.id ? detailView(r) : '') +
    '</div>';
  }

  function paint() {
    if (!_root) return;
    var keep = snapshot();
    _root.innerHTML = '<div class="gl-rf-wrap">' +
      '<h1 class="gl-rf-h1">Gewinnspiele</h1>' +
      '<p class="gl-rf-lead">Teilnehmer sind best\u00e4tigte Kontakte mit dem Teilnahme-Tag. ' +
        'Die Ziehung wird mit Teilnehmerliste und Zufallswert gespeichert und ist jederzeit ' +
        'nachrechenbar.</p>' +
      formView() +
      (_list.length ? _list.map(cardView).join('')
        : '<div class="gl-rf-card"><div class="gl-rf-empty">Noch kein Gewinnspiel. ' +
          'Lege oben das erste an.</div></div>') +
    '</div>';
    restore(keep);
  }

  /** Eingaben im Formular ueber ein Neuzeichnen retten. */
  function snapshot() {
    var o = {};
    ['rf-title', 'rf-prize', 'rf-tag', 'rf-ends', 'rf-win'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) o[id] = el.value;
    });
    return o;
  }
  function restore(o) {
    Object.keys(o || {}).forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.value = o[id];
    });
  }
  function clearForm() {
    ['rf-title', 'rf-prize', 'rf-tag', 'rf-ends'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.value = '';
    });
    var w = document.getElementById('rf-win');
    if (w) w.value = '1';
  }

  // ── Aktionen ─────────────────────────────────────────────────────
  function val(id) {
    var el = document.getElementById(id);
    return el ? String(el.value || '').trim() : '';
  }

  async function reload() {
    var r = null;
    try { r = await API.get(API_BASE); } catch (e) { r = null; }
    if (r && r.raffles) _list = r.raffles;
  }

  async function add(btn) {
    if (_busy) return;
    var body = {
      title: val('rf-title'), prize: val('rf-prize'), tag: val('rf-tag'),
      ends_at: val('rf-ends'), winners: parseInt(val('rf-win'), 10) || 1
    };
    if (!body.title) { toast('error', 'Bitte einen Titel angeben.'); return; }
    if (!body.tag) { toast('error', 'Bitte den Teilnahme-Tag angeben.'); return; }

    _busy = true;
    if (btn) { btn.disabled = true; btn.textContent = 'Wird angelegt\u2026'; }
    var r = null;
    try { r = await API.post(API_BASE, body); } catch (e) { r = null; }
    _busy = false;
    if (!r) { if (btn) { btn.disabled = false; btn.textContent = 'Anlegen'; } return; }

    toast('success', 'Gewinnspiel angelegt.');
    await reload();
    paint();
    clearForm();
  }

  async function draw(id) {
    if (_busy) return;
    _busy = true;
    var r = null;
    try { r = await API.post(API_BASE + '/' + id + '/draw', {}); } catch (e) { r = null; }
    _busy = false;
    _ask = '';
    if (!r) { paint(); return; }

    toast('success', 'Ausgelost.');
    await reload();
    _open = id;
    _detail = null;
    paint();
    await loadDetail(id);
  }

  async function remove(id) {
    if (_busy) return;
    _busy = true;
    var r = null;
    try { r = await API.post(API_BASE + '/' + id + '/delete', {}); } catch (e) { r = null; }
    _busy = false;
    _ask = '';
    if (r && r.raffles) { _list = r.raffles; toast('success', 'Gewinnspiel gel\u00f6scht.'); }
    paint();
  }

  async function loadDetail(id) {
    var r = null;
    try { r = await API.get(API_BASE + '/' + id); } catch (e) { r = null; }
    if (_open !== id) return;   // inzwischen zugeklappt
    _detail = r && r.raffle ? r.raffle : { id: id, winner_list: [], proof: null, status: '' };
    paint();
  }

  function bind(root) {
    if (root.__glRfBound) return;
    root.__glRfBound = true;

    root.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('button') : null;
      if (!b || b.disabled) return;
      var v;
      if (b.id === 'rf-add') { add(b); return; }
      if ((v = b.getAttribute('data-draw'))) { _ask = 'draw:' + v; paint(); return; }
      if ((v = b.getAttribute('data-del'))) { _ask = 'del:' + v; paint(); return; }
      if (b.getAttribute('data-no')) { _ask = ''; paint(); return; }
      if ((v = b.getAttribute('data-drawyes'))) { draw(+v); return; }
      if ((v = b.getAttribute('data-delyes'))) { remove(+v); return; }
      if (b.getAttribute('data-flows')) { nav(FLOWS_PATH); return; }
      if ((v = b.getAttribute('data-det'))) {
        var id = +v;
        if (_open === id) { _open = 0; _detail = null; paint(); return; }
        _open = id; _detail = null; paint(); loadDetail(id);
      }
    });
  }

  // ── Einstieg ─────────────────────────────────────────────────────
  async function render(el) {
    if (!el) return;
    styles();
    _root = el;
    _open = 0; _detail = null; _ask = '';
    el.innerHTML = '<div class="gl-rf-wrap">' +
      '<div class="skeleton" style="height:220px;border-radius:14px"></div></div>';

    var s = null, t = null;
    try { s = await API.get(API_BASE); } catch (e) { s = null; }
    if (!s) {
      el.innerHTML = '<div class="gl-rf-wrap"><div class="gl-rf-empty">' +
        'Bereich gerade nicht erreichbar. Falls du den Autoresponder noch nicht ' +
        'aktiviert hast, starte auf der \u00dcbersicht.</div></div>';
      return;
    }
    // Tag-Vorschlaege sind Komfort — faellt der Abruf aus, geht es ohne.
    try { t = await API.get('/member/autoresponder/tags/manage'); } catch (e) { t = null; }
    _list = s.raffles || [];
    _tags = (t && t.tags) || [];
    bind(el);
    paint();
  }

  async function Page(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Gewinnspiele');
    await render(el);
  }

  if (typeof Router !== 'undefined' && Router.add) {
    Router.add(PATH, Page, { auth: true });
  }

  // ── Menueeintrag in der Schiene (Muster: member-ar-tags.js) ──────
  var IC_GIFT = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/>' +
    '<path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/>' +
    '<path d="M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg>';

  function railSync() {
    var rail = document.getElementById('gl-ar-rail');
    if (!rail || rail.querySelector('[data-go="' + PATH + '"]')) return;

    // Hinter die Kampagnen: Gewinnspiele fuettern Kampagnen mit Kontakten.
    var anchor = rail.querySelector('[data-go="' + FLOWS_PATH + '"]');
    if (!anchor || !anchor.parentNode) return;

    var b = document.createElement('button');
    b.className = 'gl-arn-i';
    b.type = 'button';
    b.setAttribute('data-go', PATH);
    b.innerHTML = IC_GIFT + '<span>Gewinnspiele</span>';
    anchor.parentNode.insertBefore(b, anchor.nextSibling);
    if (location.pathname === PATH) b.classList.add('on');
  }
  setInterval(railSync, 500);
  railSync();
})();
