/**
 * glulando.de — superadmin-wsf-funnel.js v1.1 (11.08.2026)
 *
 * Workshop-Funnel-Editor im SuperAdmin. Ersetzt die bisherige SQL-Pflege von
 * wsf_sequences / wsf_steps.
 *
 * v1.1: FIX "Nicht autorisiert" (401). req() pruefte auf window.API — API und
 *   State sind aber globale const-Bindings und liegen NICHT auf window. Die
 *   Pruefung schlug immer fehl, der Fallback las localStorage['access_token'],
 *   einen Schluessel, den es in dieser App nie gab (Token: State.token bzw.
 *   'gl_token'). Jeder Request ging damit ohne Authorization-Header raus.
 *   Bewusst weiter direktes fetch statt API.request: der Wrapper liefert nur
 *   data.data und bei Fehlern null — hier wird success/message gebraucht.
 *
 * BEWUSST OHNE DOM-KOPPLUNG an superadmin-webinars.js: statt einen Button in
 * dessen Karten zu injizieren (was bei jeder Layout-Aenderung dort bricht),
 * haengt hier ein eigener, fest positionierter Einstieg an der Seite. Das
 * Overlay holt sich die Webinar-Liste selbst ueber die API.
 *
 * WICHTIG FUER DEN ADMIN — was wann wirkt:
 *   Texte (payload)  wirken SOFORT, auch fuer laufende Teilnehmer, weil sie
 *                    erst zur Ausfuehrungszeit gelesen werden. Tippfehler
 *                    lassen sich also nachtraeglich korrigieren.
 *   Zeitpunkte       wirken NUR fuer neue Anmeldungen. Faelligkeiten werden
 *                    beim Enrollment einmalig festgeschrieben; eine
 *                    nachtraegliche Verschiebung wuerde bei laufenden
 *                    Sequenzen Schritte ueberspringen oder doppeln.
 * Dieser Hinweis steht auch im UI — er ist die haeufigste Fehlerquelle.
 *
 * Mobile-first: Overlay als Vollbild-Sheet, Felder gestapelt, Buttons >= 44px.
 */
(function () {
  'use strict';

  var BASE = '/api/v1/superadmin/webinars';
  var state = { webinars: [], webinarId: null, data: null };

  // ── Auth: Token aus dem globalen State, NICHT ueber window.API ───
  function token() {
    try {
      if (typeof State !== 'undefined' && State && State.token) return State.token;
      if (typeof window.getValidToken === 'function') return window.getValidToken() || '';
      return localStorage.getItem('gl_token') || '';
    } catch (e) { return ''; }
  }

  function req(method, path, body) {
    var opt = {
      method: method,
      credentials: 'include',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }
    };
    var t = token();
    if (t) opt.headers['Authorization'] = 'Bearer ' + t;
    if (body) opt.body = JSON.stringify(body);
    return fetch(path, opt).then(function (r) { return r.json(); });
  }

  function esc(s) {
    var d = document.createElement('span');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  function toast(msg, err) {
    if (window.Toast && window.Toast.show) { window.Toast.show(msg, err ? 'error' : 'success'); return; }
    alert(msg);
  }

  // ── Einstieg ────────────────────────────────────────────────────
  function mountEntry() {
    if (document.getElementById('wsfEntry')) return;
    if (location.pathname.indexOf('/superadmin/webinars') !== 0) return;

    var b = document.createElement('button');
    b.id = 'wsfEntry';
    b.type = 'button';
    b.textContent = '\u26A1 Funnel';
    b.style.cssText = 'position:fixed;right:16px;bottom:calc(16px + env(safe-area-inset-bottom));' +
      'z-index:9000;background:#10b981;color:#fff;border:0;border-radius:50px;' +
      'padding:14px 22px;font-size:15px;font-weight:800;cursor:pointer;' +
      'box-shadow:0 8px 24px -6px rgba(16,185,129,.55)';
    b.addEventListener('click', openSheet);
    document.body.appendChild(b);
  }

  function unmountEntry() {
    var b = document.getElementById('wsfEntry');
    if (b && location.pathname.indexOf('/superadmin/webinars') !== 0) b.remove();
  }

  // ── Sheet ───────────────────────────────────────────────────────
  function openSheet() {
    var w = document.createElement('div');
    w.id = 'wsfSheet';
    w.style.cssText = 'position:fixed;inset:0;z-index:9500;background:#f4f4f5;overflow-y:auto;' +
      '-webkit-overflow-scrolling:touch;font-family:-apple-system,BlinkMacSystemFont,sans-serif';
    w.innerHTML =
      '<div style="position:sticky;top:0;background:#fff;border-bottom:1px solid #e5e7eb;' +
      'padding:14px 16px;display:flex;align-items:center;gap:12px;z-index:2">' +
        '<strong style="flex:1;font-size:16px;color:#111827">Workshop-Funnel</strong>' +
        '<button id="wsfClose" style="border:0;background:#f3f4f6;border-radius:8px;' +
        'width:38px;height:38px;font-size:20px;cursor:pointer;color:#374151">&times;</button>' +
      '</div>' +
      '<div id="wsfBody" style="padding:16px;max-width:640px;margin:0 auto"><p style="color:#9ca3af">L\u00e4dt \u2026</p></div>';
    document.body.appendChild(w);
    document.getElementById('wsfClose').addEventListener('click', function () { w.remove(); });

    req('GET', BASE).then(function (res) {
      if (!res || res.success === false) {
        document.getElementById('wsfBody').innerHTML =
          '<p style="color:#b91c1c">' + esc((res && res.message) || 'Webinare konnten nicht geladen werden.') + '</p>';
        return;
      }
      var list = (res.data && (res.data.webinars || res.data)) || res.webinars || [];
      if (!Array.isArray(list)) list = [];
      state.webinars = list;
      renderPicker();
    }).catch(function () {
      document.getElementById('wsfBody').innerHTML = '<p style="color:#b91c1c">Webinare konnten nicht geladen werden.</p>';
    });
  }

  function renderPicker() {
    var opts = state.webinars.map(function (w) {
      return '<option value="' + w.id + '">' + esc(w.title || ('Webinar ' + w.id)) + '</option>';
    }).join('');
    document.getElementById('wsfBody').innerHTML =
      '<label style="display:block;font-size:12px;font-weight:700;color:#374151;' +
      'text-transform:uppercase;letter-spacing:.4px;margin:0 0 6px">Webinar</label>' +
      '<select id="wsfPick" style="width:100%;padding:13px;border:1px solid #d1d5db;' +
      'border-radius:10px;font-size:15px;background:#fff">' + opts + '</select>' +
      '<div id="wsfMain" style="margin-top:18px"></div>';
    document.getElementById('wsfPick').addEventListener('change', loadFunnel);
    loadFunnel();
  }

  function loadFunnel() {
    var id = parseInt(document.getElementById('wsfPick').value, 10);
    if (!id) return;
    state.webinarId = id;
    document.getElementById('wsfMain').innerHTML = '<p style="color:#9ca3af">L\u00e4dt \u2026</p>';
    req('GET', BASE + '/' + id + '/funnel').then(function (res) {
      state.data = (res && res.data) || null;
      renderFunnel();
    }).catch(function () {
      document.getElementById('wsfMain').innerHTML = '<p style="color:#b91c1c">Fehler beim Laden.</p>';
    });
  }

  function card(inner) {
    return '<div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;' +
      'padding:14px;margin-bottom:12px">' + inner + '</div>';
  }

  function renderFunnel() {
    var d = state.data;
    if (!d) return;
    var seq = d.sequence;
    var courseOpts = '<option value="">\u2014 kein Angebot \u2014</option>' + (d.courses || []).map(function (c) {
      var sel = seq && seq.course_id === c.id ? ' selected' : '';
      return '<option value="' + c.id + '"' + sel + '>' + esc(c.title) + ' (' + c.price.toFixed(0) + ' \u20AC)</option>';
    }).join('');

    var head = card(
      '<label style="font-size:12px;font-weight:700;color:#374151">Name</label>' +
      '<input id="wsfName" value="' + esc(seq ? seq.name : '') + '" ' +
      'style="width:100%;padding:11px;border:1px solid #d1d5db;border-radius:9px;margin:5px 0 12px;font-size:15px">' +
      '<label style="font-size:12px;font-weight:700;color:#374151">Angebot (Kurs)</label>' +
      '<select id="wsfCourse" style="width:100%;padding:11px;border:1px solid #d1d5db;border-radius:9px;margin:5px 0 12px;font-size:15px;background:#fff">' + courseOpts + '</select>' +
      '<label style="display:flex;align-items:center;gap:10px;font-size:14px;color:#374151;margin-bottom:12px">' +
        '<input type="checkbox" id="wsfActive"' + (seq && seq.is_active ? ' checked' : '') +
        ' style="width:20px;height:20px;accent-color:#10b981"> Sequenz aktiv</label>' +
      '<button id="wsfSaveSeq" style="width:100%;background:#10b981;color:#fff;border:0;border-radius:10px;' +
      'padding:13px;font-size:15px;font-weight:700;cursor:pointer">Speichern</button>' +
      (seq ? '<p style="font-size:12px;color:#9ca3af;margin:10px 0 0">L\u00e4ufe: ' +
        (d.runs.active || 0) + ' aktiv \u00b7 ' + (d.runs.done || 0) + ' fertig \u00b7 ' +
        (d.runs.cancelled || 0) + ' beendet</p>' : '')
    );

    var hint = '<div style="background:#fffbeb;border:1px solid #fde68a;border-radius:10px;' +
      'padding:12px 14px;margin-bottom:14px;font-size:12.5px;line-height:1.55;color:#78350f">' +
      '<strong>Texte</strong> wirken sofort \u2014 auch f\u00fcr laufende Teilnehmer.<br>' +
      '<strong>Zeitpunkte</strong> wirken nur f\u00fcr neue Anmeldungen, weil F\u00e4lligkeiten ' +
      'bei der Anmeldung festgeschrieben werden.</div>';

    var steps = (d.steps || []).map(stepCard).join('');
    var add = seq
      ? '<button id="wsfAdd" style="width:100%;background:#fff;border:1px dashed #10b981;color:#059669;' +
        'border-radius:10px;padding:13px;font-size:15px;font-weight:700;cursor:pointer">+ Schritt</button>'
      : '';

    document.getElementById('wsfMain').innerHTML = head + hint + steps + add;

    document.getElementById('wsfSaveSeq').addEventListener('click', saveSeq);
    if (document.getElementById('wsfAdd')) document.getElementById('wsfAdd').addEventListener('click', addStep);
    Array.prototype.forEach.call(document.querySelectorAll('[data-save]'), function (b) {
      b.addEventListener('click', function () { saveStep(parseInt(b.getAttribute('data-save'), 10)); });
    });
    Array.prototype.forEach.call(document.querySelectorAll('[data-del]'), function (b) {
      b.addEventListener('click', function () { delStep(parseInt(b.getAttribute('data-del'), 10)); });
    });
  }

  function fmtOffset(m) {
    if (m === 0) return 'T0';
    var s = m < 0 ? '\u2212' : '+', a = Math.abs(m);
    if (a % 1440 === 0) return s + (a / 1440) + ' Tage';
    if (a % 60 === 0) return s + (a / 60) + ' Std';
    return s + a + ' Min';
  }

  function stepCard(s) {
    var p = s.payload || {};
    var txt = p.content || p.body || p.html || '';
    var ttl = p.title || p.subject || '';
    var needsTitle = (s.channel === 'push' || s.channel === 'email');

    return card(
      '<div style="display:flex;align-items:center;gap:8px;margin-bottom:10px">' +
        '<strong style="flex:1;font-size:14px;color:#111827">' + esc(s.step_key) + '</strong>' +
        '<span style="font-size:11px;background:#f3f4f6;color:#374151;padding:4px 9px;border-radius:20px;font-weight:700">' +
          esc(s.channel) + '</span>' +
        '<span style="font-size:11px;background:#eef2ff;color:#4338ca;padding:4px 9px;border-radius:20px;font-weight:700">' +
          fmtOffset(s.offset_minutes) + '</span>' +
      '</div>' +
      '<div style="display:flex;gap:8px;margin-bottom:8px">' +
        '<div style="flex:1"><label style="font-size:11px;color:#6b7280">Offset (Min)</label>' +
        '<input type="number" data-f="off" data-id="' + s.id + '" value="' + s.offset_minutes + '" ' +
        'style="width:100%;padding:9px;border:1px solid #d1d5db;border-radius:8px;font-size:14px"></div>' +
        '<div style="flex:1"><label style="font-size:11px;color:#6b7280">Sehquote %</label>' +
        '<div style="display:flex;gap:5px">' +
          '<input type="number" data-f="min" data-id="' + s.id + '" value="' + s.min_watch_pct + '" ' +
          'style="width:50%;padding:9px;border:1px solid #d1d5db;border-radius:8px;font-size:14px">' +
          '<input type="number" data-f="max" data-id="' + s.id + '" value="' + s.max_watch_pct + '" ' +
          'style="width:50%;padding:9px;border:1px solid #d1d5db;border-radius:8px;font-size:14px">' +
        '</div></div>' +
      '</div>' +
      (needsTitle ? '<input data-f="title" data-id="' + s.id + '" value="' + esc(ttl) + '" ' +
        'placeholder="Titel / Betreff" style="width:100%;padding:10px;border:1px solid #d1d5db;' +
        'border-radius:8px;font-size:14px;margin-bottom:8px">' : '') +
      '<textarea data-f="text" data-id="' + s.id + '" rows="4" placeholder="Text \u2014 {{name}} und {{stop_url}} m\u00f6glich" ' +
      'style="width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;' +
      'font-family:inherit;resize:vertical">' + esc(txt) + '</textarea>' +
      '<label style="display:flex;align-items:center;gap:9px;font-size:13.5px;color:#374151;margin:10px 0">' +
        '<input type="checkbox" data-f="active" data-id="' + s.id + '"' + (s.is_active ? ' checked' : '') +
        ' style="width:19px;height:19px;accent-color:#10b981"> aktiv</label>' +
      '<div style="display:flex;gap:8px">' +
        '<button data-save="' + s.id + '" style="flex:1;background:#10b981;color:#fff;border:0;' +
        'border-radius:9px;padding:12px;font-size:14px;font-weight:700;cursor:pointer">Speichern</button>' +
        '<button data-del="' + s.id + '" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;' +
        'border-radius:9px;padding:12px 16px;font-size:14px;font-weight:700;cursor:pointer">L\u00f6schen</button>' +
      '</div>'
    );
  }

  function val(id, f) {
    var el = document.querySelector('[data-f="' + f + '"][data-id="' + id + '"]');
    if (!el) return null;
    return el.type === 'checkbox' ? el.checked : el.value;
  }

  function saveSeq() {
    req('POST', BASE + '/' + state.webinarId + '/funnel', {
      name: document.getElementById('wsfName').value,
      course_id: document.getElementById('wsfCourse').value,
      is_active: document.getElementById('wsfActive').checked ? 1 : 0
    }).then(function (r) {
      if (r && r.success) { toast('Gespeichert'); loadFunnel(); }
      else toast((r && r.message) || 'Fehler', true);
    });
  }

  function saveStep(id) {
    var step = (state.data.steps || []).filter(function (s) { return s.id === id; })[0];
    if (!step) return;
    var p = Object.assign({}, step.payload || {});
    var text = val(id, 'text'), title = val(id, 'title');

    // Feld je Kanal an die richtige Stelle schreiben — der Executor liest
    // je nach Kanal content / body / html bzw. title / subject.
    if (step.channel === 'push') { p.body = text; if (title !== null) p.title = title; }
    else if (step.channel === 'email') { p.html = text; if (title !== null) p.subject = title; }
    else { p.content = text; }

    req('PATCH', BASE + '/funnel/steps/' + id, {
      offset_minutes: parseInt(val(id, 'off'), 10) || 0,
      min_watch_pct: parseInt(val(id, 'min'), 10) || 0,
      max_watch_pct: parseInt(val(id, 'max'), 10) || 100,
      channel: step.channel,
      anchor_key: step.anchor_key,
      sort_order: step.sort_order,
      is_active: val(id, 'active') ? 1 : 0,
      payload: p
    }).then(function (r) {
      if (r && r.success) { toast('Schritt gespeichert'); loadFunnel(); }
      else toast((r && r.message) || 'Fehler', true);
    });
  }

  function delStep(id) {
    if (!confirm('Diesen Schritt wirklich l\u00f6schen?')) return;
    req('DELETE', BASE + '/funnel/steps/' + id).then(function (r) {
      if (r && r.success) { toast('Gel\u00f6scht'); loadFunnel(); }
      else toast((r && r.message) || 'Fehler', true);
    });
  }

  function addStep() {
    var key = prompt('Schl\u00fcssel (z.B. reminder_1h):');
    if (!key) return;
    var ch = prompt('Kanal: post, post_update, comment, push oder email', 'post');
    if (!ch) return;
    var off = prompt('Offset in Minuten (negativ = vor dem Termin):', '0');
    req('POST', BASE + '/' + state.webinarId + '/funnel/steps', {
      step_key: key, channel: ch, offset_minutes: parseInt(off, 10) || 0,
      min_watch_pct: 0, max_watch_pct: 100, is_active: 0, payload: { content: '' }
    }).then(function (r) {
      if (r && r.success) { toast('Angelegt \u2014 noch inaktiv'); loadFunnel(); }
      else toast((r && r.message) || 'Fehler', true);
    });
  }

  // SPA: Route wechselt ohne Reload -> beobachten.
  function tick() { mountEntry(); unmountEntry(); }
  document.addEventListener('DOMContentLoaded', tick);
  window.addEventListener('popstate', tick);
  setInterval(tick, 1200);
  tick();
})();
