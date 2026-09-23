/**
 * admin-booking.js v1.6 — Terminbuchung (Calendly-Clone) Admin-UI
 * v1.6: Buchungen-Tab aufgeraeumt — Filter "Anstehend" / "Archiv" (beendet +
 *       storniert, nichts wird geloescht). Antworten eingeklappt (<details>).
 *       Meet/Absagen nur bei aktiven Buchungen.
 * v1.5: FIX Fragen speichern — attribut-sicheres Escaping (H.esc wandelt " NICHT
 *       um -> value="..." zerbrach bei Anfuehrungszeichen, Frage ging verloren).
 *       collectQuestions ueberspringt jetzt nur die fehlerhafte Frage statt den
 *       gesamten Save zu blocken. Expliziter Fehler-Toast bei res===null.
 * v1.4: Fragen-Editor UX — Antwort-Optionen als einzelne Eingabefelder mit
 *       "+ Option"-Button (Calendly-Style) statt Textarea.
 * v1.3: Validierung min. 2 Optionen. v1.2: Fragen-Editor. v1.1: raw-fetch-DELETE.
 */
(function () {
'use strict';
if (typeof Router === 'undefined') return;

var BASE = '/admin/booking';

// v1.5: attribut-sicheres Escaping (H.esc laesst " und ' unangetastet)
function eA(s) {
  return String(s == null ? '' : s)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

var DAYS = [['1','Mo'],['2','Di'],['3','Mi'],['4','Do'],['5','Fr'],['6','Sa'],['7','So']];
var LOC = { jitsi: '\uD83D\uDCF9 Video (Meets)', phone: '\uD83D\uDCDE Telefon', custom: '\uD83D\uDD17 Eigener Link', in_person: '\uD83D\uDCCD Vor Ort' };
var QT = { text: '\u270D\uFE0F Textfrage', radio: '\uD83D\uDD18 Radio-Buttons (eine Antwort)', multi: '\u2611\uFE0F Checkboxen (mehrere Antworten)' };

function fmtDT(s) {
  if (!s) return '';
  var d = new Date(s.replace(' ', 'T'));
  return d.toLocaleDateString('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit' }) + ' ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
}

function apiDelete(path) {
  var token = (window.State && State.token) ? State.token : localStorage.getItem('gl_token');
  return fetch('/api/v1' + path, {
    method: 'DELETE',
    headers: { 'Authorization': 'Bearer ' + token },
    credentials: 'include'
  });
}

async function PageBooking(_, el) {
  Layout.setTitle('Termine');
  el.innerHTML =
    '<div class="gl-bkadm" style="max-width:860px;margin:0 auto;padding:20px 14px">' +
    '<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px">' +
      '<h1 style="font-size:21px;margin:0">\uD83D\uDCC5 Termine</h1>' +
      '<button class="btn btn-primary btn-sm" id="bka-new">+ Termin-Typ</button></div>' +
    '<div style="display:flex;gap:8px;margin-bottom:14px">' +
      '<button class="btn btn-sm" id="bka-t1">Termin-Typen</button>' +
      '<button class="btn btn-ghost btn-sm" id="bka-t2">Buchungen</button></div>' +
    '<div id="bka-body"><div class="skeleton" style="height:200px;border-radius:12px"></div></div>' +
    '<div id="bka-modal"></div></div>';

  function setTab(t) {
    document.getElementById('bka-t1').className = 'btn btn-sm ' + (t === 'types' ? 'btn-secondary' : 'btn-ghost');
    document.getElementById('bka-t2').className = 'btn btn-sm ' + (t === 'apps' ? 'btn-secondary' : 'btn-ghost');
    t === 'types' ? loadTypes() : loadApps();
  }
  document.getElementById('bka-t1').onclick = function () { setTab('types'); };
  document.getElementById('bka-t2').onclick = function () { setTab('apps'); };
  document.getElementById('bka-new').onclick = function () { openModal(null); };

  async function loadTypes() {
    var body = document.getElementById('bka-body');
    if (!body) return;
    body.innerHTML = '<div class="skeleton" style="height:200px;border-radius:12px"></div>';
    var r = await API.get('/admin/booking/event-types');
    var list = (r && (r.event_types || (r.data && r.data.event_types))) || [];
    if (!list.length) {
      body.innerHTML = '<div class="card"><div class="card-body" style="text-align:center;padding:40px 16px">' +
        '<div style="font-size:36px">\uD83D\uDCC5</div><h3 style="margin:10px 0 6px">Noch keine Termin-Typen</h3>' +
        '<p style="font-size:13px;color:var(--text-muted)">Erstelle z.B. "Erstgespr\u00e4ch 30 Min." und teile den Link \u00fcberall.</p></div></div>';
      return;
    }
    body.innerHTML = list.map(function (t) {
      var link = location.origin + '/termin/' + t.slug;
      return '<div class="card" style="margin-bottom:10px"><div class="card-body" style="padding:14px">' +
        '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">' +
        '<span style="width:10px;height:10px;border-radius:50%;background:' + eA(t.color) + ';flex-shrink:0"></span>' +
        '<div style="flex:1;min-width:150px"><b style="font-size:14.5px">' + H.esc(t.title) + '</b>' +
        '<div style="font-size:12px;color:var(--text-muted);margin-top:2px">' + t.duration_min + ' Min. \u00b7 ' + (LOC[t.location_type] || '') +
        ' \u00b7 ' + t.upcoming_count + ' anstehend' + (Number(t.is_active) ? '' : ' \u00b7 <span style="color:#dc2626">inaktiv</span>') + '</div></div>' +
        '<div style="display:flex;gap:6px;flex-wrap:wrap">' +
        '<button class="btn btn-secondary btn-sm" data-copy="' + eA(link) + '">\uD83D\uDD17 Link</button>' +
        '<button class="btn btn-ghost btn-sm" data-edit="' + t.id + '">\u270F\uFE0F</button>' +
        '<button class="btn btn-ghost btn-sm" data-del="' + t.id + '" style="color:#dc2626">\uD83D\uDDD1</button>' +
        '</div></div></div></div>';
    }).join('');
    body.querySelectorAll('[data-copy]').forEach(function (b) {
      b.onclick = function () {
        navigator.clipboard.writeText(b.dataset.copy).then(function () { Toast.success('Link kopiert!'); })
          .catch(function () { prompt('Link:', b.dataset.copy); });
      };
    });
    body.querySelectorAll('[data-edit]').forEach(function (b) {
      b.onclick = function () { var t = list.find(function (x) { return String(x.id) === b.dataset.edit; }); openModal(t); };
    });
    body.querySelectorAll('[data-del]').forEach(function (b) {
      b.onclick = async function () {
        if (!confirm('Termin-Typ inkl. aller Buchungen l\u00f6schen?')) return;
        var res = await apiDelete('/admin/booking/event-types/' + b.dataset.del);
        if (res.ok) { Toast.success('Gel\u00f6scht'); loadTypes(); }
        else Toast.error('L\u00f6schen fehlgeschlagen');
      };
    });
  }

  function answersHtml(a) {
    var arr = [];
    try { arr = JSON.parse(a.answers_json || '[]') || []; } catch (e) {}
    if (!arr.length) return '';
    return '<details style="margin-top:6px"><summary style="font-size:12px;cursor:pointer;color:var(--primary,#6366f1);user-select:none">Antworten anzeigen (' + arr.length + ')</summary>' +
      '<div style="font-size:12px;margin-top:6px;background:var(--bg-secondary,#f8fafc);border-radius:8px;padding:8px 10px">' +
      arr.map(function (qa) {
        return '<div style="color:var(--text-muted)">' + H.esc(qa.label || '') + '</div>' +
               '<div style="margin-bottom:4px">' + H.esc(qa.answer || '') + '</div>';
      }).join('') + '</div></details>';
  }

  // v1.6: Anstehend / Archiv (beendet + storniert) — nichts wird geloescht
  var appScope = 'upcoming', appData = { active: [], archive: [] };

  async function loadApps() {
    var body = document.getElementById('bka-body');
    if (!body) return;
    body.innerHTML = '<div class="skeleton" style="height:200px;border-radius:12px"></div>';
    var rs = await Promise.all([
      API.get('/admin/booking/appointments?scope=upcoming').catch(function () { return null; }),
      API.get('/admin/booking/appointments?scope=past').catch(function () { return null; })
    ]);
    function pick(r) { return (r && (r.appointments || (r.data && r.data.appointments))) || []; }
    var up = pick(rs[0]), past = pick(rs[1]);
    appData.active = up.filter(function (a) { return a.status !== 'cancelled'; });
    appData.archive = up.filter(function (a) { return a.status === 'cancelled'; }).concat(past)
      .sort(function (x, y) { return x.starts_at < y.starts_at ? 1 : (x.starts_at > y.starts_at ? -1 : 0); });
    renderApps();
  }

  function appCard(a, arch) {
    var cancelled = a.status === 'cancelled';
    var badge = cancelled ? ' \u00b7 <span style="color:#dc2626">storniert</span>' : (arch ? ' \u00b7 beendet' : '');
    return '<div class="card" style="margin-bottom:8px;' + (arch ? 'opacity:.7' : '') + '"><div class="card-body" style="padding:12px 14px">' +
      '<div style="display:flex;align-items:flex-start;gap:10px;flex-wrap:wrap">' +
      '<div style="flex:1;min-width:180px"><b style="font-size:14px">' + fmtDT(a.starts_at) + '</b> \u00b7 ' + H.esc(a.event_title) +
      '<div style="font-size:12px;color:var(--text-muted);margin-top:2px;word-break:break-word">' + H.esc(a.guest_name) + ' \u00b7 ' + H.esc(a.guest_email) +
      (a.guest_phone ? ' \u00b7 ' + H.esc(a.guest_phone) : '') + badge + '</div>' +
      (a.guest_note ? '<div style="font-size:12px;margin-top:4px;color:var(--text)">\uD83D\uDCDD ' + H.esc(a.guest_note) + '</div>' : '') +
      answersHtml(a) + '</div>' +
      (!arch && !cancelled ? '<div style="display:flex;gap:6px">' +
        (a.meet_url ? '<a class="btn btn-secondary btn-sm" href="' + eA(a.meet_url) + '" target="_blank" rel="noopener">\uD83D\uDCF9 Meet</a>' : '') +
        '<button class="btn btn-ghost btn-sm" data-cancel="' + a.id + '" style="color:#dc2626">Absagen</button></div>' : '') +
      '</div></div></div>';
  }

  function renderApps() {
    var body = document.getElementById('bka-body');
    if (!body) return;
    var arch = appScope === 'archive';
    var list = arch ? appData.archive : appData.active;
    function pill(k, lbl, n) {
      return '<button class="btn btn-sm ' + (appScope === k ? 'btn-secondary' : 'btn-ghost') + '" data-scope="' + k + '">' + lbl + ' (' + n + ')</button>';
    }
    body.innerHTML = '<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px">' +
      pill('upcoming', 'Anstehend', appData.active.length) + pill('archive', '\uD83D\uDDC4 Archiv', appData.archive.length) + '</div>' +
      (list.length ? list.map(function (a) { return appCard(a, arch); }).join('') :
        '<div class="card"><div class="card-body" style="text-align:center;padding:40px 16px;color:var(--text-muted);font-size:13px">' +
        (arch ? 'Archiv ist leer.' : 'Keine anstehenden Buchungen.') + '</div></div>');
    body.querySelectorAll('[data-scope]').forEach(function (b) {
      b.onclick = function () { appScope = b.dataset.scope; renderApps(); };
    });
    body.querySelectorAll('[data-cancel]').forEach(function (b) {
      b.onclick = async function () {
        if (!confirm('Buchung absagen?')) return;
        await API.post('/admin/booking/appointments/' + b.dataset.cancel + '/cancel', {});
        Toast.success('Abgesagt'); loadApps();
      };
    });
  }

  /* ── Fragen-Editor (v1.4: Optionen als einzelne Felder) ── */

  function optRow(val) {
    var d = document.createElement('div');
    d.className = 'bkm-optrow';
    d.style.cssText = 'display:flex;gap:6px;align-items:center;margin-bottom:6px';
    d.innerHTML = '<span style="color:var(--text-muted);font-size:13px">\u25CB</span>' +
      '<input class="form-input bkm-opt" placeholder="Antwort-Option" value="' + eA(val || '') + '" style="flex:1;padding:9px 12px">' +
      '<button type="button" class="btn btn-ghost btn-sm" style="color:#dc2626;padding:4px 8px">\u2715</button>';
    d.querySelector('button').onclick = function () { d.remove(); };
    return d;
  }

  function qRow(q) {
    q = q || { type: 'text', label: '', required: 0, options: [] };
    var row = document.createElement('div');
    row.className = 'bkm-q';
    row.style.cssText = 'border:1px solid var(--border,#e2e8f0);border-radius:10px;padding:10px;margin-bottom:8px;background:var(--bg-secondary,#f8fafc)';
    row.innerHTML =
      '<div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">' +
      '<select class="form-select bkm-q-type" style="flex:1;min-width:200px;padding:8px">' +
      Object.keys(QT).map(function (k) { return '<option value="' + k + '"' + (q.type === k ? ' selected' : '') + '>' + QT[k] + '</option>'; }).join('') +
      '</select>' +
      '<label style="display:flex;align-items:center;gap:5px;font-size:12.5px;white-space:nowrap;cursor:pointer"><input type="checkbox" class="bkm-q-req"' + (q.required ? ' checked' : '') + ' style="width:16px;height:16px"> Pflicht</label>' +
      '<button type="button" class="btn btn-ghost btn-sm bkm-q-del" style="color:#dc2626">\uD83D\uDDD1 Frage</button></div>' +
      '<input class="form-input bkm-q-label" placeholder="Frage, z.B. Wie hast du von uns geh\u00f6rt?" value="' + eA(q.label) + '" style="margin-top:8px">' +
      '<div class="bkm-q-optwrap" style="margin-top:8px;' + (q.type === 'text' ? 'display:none' : '') + '">' +
      '<div class="bkm-q-opts"></div>' +
      '<button type="button" class="btn btn-secondary btn-sm bkm-opt-add">+ Option hinzuf\u00fcgen</button></div>';

    var optsBox = row.querySelector('.bkm-q-opts');
    (q.options && q.options.length ? q.options : (q.type !== 'text' ? ['', ''] : []))
      .forEach(function (o) { optsBox.appendChild(optRow(o)); });

    row.querySelector('.bkm-opt-add').onclick = function () {
      optsBox.appendChild(optRow(''));
      var last = optsBox.querySelector('.bkm-optrow:last-child .bkm-opt');
      if (last) last.focus();
    };
    row.querySelector('.bkm-q-type').onchange = function () {
      var isText = this.value === 'text';
      row.querySelector('.bkm-q-optwrap').style.display = isText ? 'none' : '';
      if (!isText && !optsBox.querySelector('.bkm-opt')) {
        optsBox.appendChild(optRow('')); optsBox.appendChild(optRow(''));
      }
    };
    row.querySelector('.bkm-q-del').onclick = function () { row.remove(); };
    return row;
  }

  /** Sammelt Fragen. v1.5: fehlerhafte Frage wird uebersprungen (mit Hinweis),
   *  blockt aber nicht mehr den gesamten Save. */
  function collectQuestions(m) {
    var out = [], skipped = 0;
    m.querySelectorAll('.bkm-q').forEach(function (row) {
      var label = row.querySelector('.bkm-q-label').value.trim();
      var type = row.querySelector('.bkm-q-type').value;
      var opts = [].slice.call(row.querySelectorAll('.bkm-opt'))
        .map(function (i) { return i.value.trim(); }).filter(Boolean);
      if (!label) return; // Frage ohne Text ignorieren (kein Fehler)
      if (type !== 'text' && opts.length < 2) { skipped++; return; } // unvollstaendig -> ueberspringen
      out.push({ label: label, type: type, required: row.querySelector('.bkm-q-req').checked ? 1 : 0, options: type === 'text' ? [] : opts.slice(0, 10) });
    });
    if (skipped) Toast.info(skipped + ' Frage(n) ohne 2 Optionen wurden nicht gespeichert.');
    return out.slice(0, 10);
  }

  function openModal(t) {
    var av = {};
    try { av = t ? (JSON.parse(t.availability_json || '{}') || {}) : { '1': [['09:00','17:00']], '2': [['09:00','17:00']], '3': [['09:00','17:00']], '4': [['09:00','17:00']], '5': [['09:00','17:00']] }; } catch (e) { av = {}; }
    var qs = [];
    try { qs = t ? (JSON.parse(t.questions_json || '[]') || []) : []; } catch (e) { qs = []; }
    var isMobile = window.innerWidth < 640;
    var m = document.getElementById('bka-modal');
    m.innerHTML =
      '<div style="position:fixed;inset:0;background:rgba(15,23,42,.5);z-index:1000;display:flex;align-items:' + (isMobile ? 'flex-end' : 'center') + ';justify-content:center" id="bka-ov">' +
      '<div style="background:#fff;border-radius:' + (isMobile ? '16px 16px 0 0' : '16px') + ';width:100%;max-width:560px;max-height:92vh;overflow-y:auto;padding:20px 16px;-webkit-overflow-scrolling:touch">' +
      '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">' +
      '<b style="font-size:16px">' + (t ? 'Termin-Typ bearbeiten' : 'Neuer Termin-Typ') + '</b>' +
      '<button class="btn btn-ghost btn-sm" id="bka-x">\u2715</button></div>' +
      '<label class="form-label">Titel *</label><input class="form-input" id="bkm-title" value="' + eA(t ? t.title : '') + '" placeholder="Erstgespr\u00e4ch">' +
      '<label class="form-label" style="margin-top:10px">Beschreibung</label><textarea class="form-textarea" id="bkm-desc" rows="2">' + H.esc(t ? (t.description || '') : '') + '</textarea>' +
      '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px">' +
      '<div><label class="form-label">Dauer (Min.)</label><input class="form-input" id="bkm-dur" type="number" min="5" max="480" value="' + (t ? t.duration_min : 30) + '"></div>' +
      '<div><label class="form-label">Puffer (Min.)</label><input class="form-input" id="bkm-buf" type="number" min="0" max="120" value="' + (t ? t.buffer_min : 0) + '"></div>' +
      '<div><label class="form-label">Vorlauf (Min.)</label><input class="form-input" id="bkm-not" type="number" min="0" value="' + (t ? t.min_notice_min : 60) + '"></div>' +
      '<div><label class="form-label">Buchbar (Tage)</label><input class="form-input" id="bkm-rng" type="number" min="1" max="365" value="' + (t ? t.date_range_days : 30) + '"></div></div>' +
      '<label class="form-label" style="margin-top:10px">Ort / Meeting</label>' +
      '<select class="form-select" id="bkm-loc">' +
      Object.keys(LOC).map(function (k) { return '<option value="' + k + '"' + (t && t.location_type === k ? ' selected' : '') + '>' + LOC[k] + '</option>'; }).join('') +
      '</select>' +
      '<input class="form-input" id="bkm-locv" style="margin-top:8px" placeholder="Link / Adresse / Telefonnummer" value="' + eA(t ? (t.location_value || '') : '') + '">' +
      '<div style="font-size:11.5px;color:var(--text-muted);margin-top:4px">Bei "Video (Meets)" wird automatisch pro Buchung ein eigener Meeting-Raum erstellt.</div>' +
      '<label class="form-label" style="margin-top:14px">Verf\u00fcgbarkeit (w\u00f6chentlich)</label>' +
      DAYS.map(function (d) {
        var r = (av[d[0]] && av[d[0]][0]) || null;
        return '<div style="display:flex;align-items:center;gap:8px;margin-bottom:6px">' +
          '<label style="display:flex;align-items:center;gap:6px;width:64px;font-size:13px;cursor:pointer">' +
          '<input type="checkbox" class="bkm-day" data-d="' + d[0] + '"' + (r ? ' checked' : '') + ' style="width:17px;height:17px"> ' + d[1] + '</label>' +
          '<input type="time" class="form-input bkm-from" data-d="' + d[0] + '" value="' + (r ? r[0] : '09:00') + '" style="flex:1;padding:8px">' +
          '<span style="color:var(--text-muted)">\u2013</span>' +
          '<input type="time" class="form-input bkm-to" data-d="' + d[0] + '" value="' + (r ? r[1] : '17:00') + '" style="flex:1;padding:8px"></div>';
      }).join('') +
      '<div style="display:flex;align-items:center;justify-content:space-between;margin-top:16px">' +
      '<label class="form-label" style="margin:0">Fragen an den Gast (optional)</label>' +
      '<button type="button" class="btn btn-secondary btn-sm" id="bkm-q-add">+ Frage</button></div>' +
      '<div style="font-size:11.5px;color:var(--text-muted);margin:4px 0 8px">Eine Frage = ein Block. Bei Radio/Checkboxen tr\u00e4gst du die Antworten \u00fcber "+ Option hinzuf\u00fcgen" ein.</div>' +
      '<div id="bkm-qs"></div>' +
      (t ? '<label style="display:flex;align-items:center;gap:8px;margin-top:12px;font-size:13.5px;cursor:pointer"><input type="checkbox" id="bkm-act"' + (Number(t.is_active) ? ' checked' : '') + ' style="width:18px;height:18px"> Aktiv (buchbar)</label>' : '') +
      '<button class="btn btn-primary" id="bkm-save" style="width:100%;margin-top:16px">\uD83D\uDCBE Speichern</button>' +
      '<div style="height:10px"></div></div></div>';

    var qWrap = document.getElementById('bkm-qs');
    qs.forEach(function (q) { qWrap.appendChild(qRow(q)); });
    document.getElementById('bkm-q-add').onclick = function () { qWrap.appendChild(qRow(null)); };

    function close() { m.innerHTML = ''; }
    document.getElementById('bka-x').onclick = close;
    document.getElementById('bka-ov').addEventListener('click', function (e) { if (e.target.id === 'bka-ov') close(); });

    document.getElementById('bkm-save').onclick = async function () {
      var btn = this;
      try {
        var title = document.getElementById('bkm-title').value.trim();
        if (!title) { Toast.error('Titel fehlt'); return; }
        var avail = {};
        m.querySelectorAll('.bkm-day').forEach(function (c) {
          if (!c.checked) return;
          var d = c.dataset.d;
          var f = m.querySelector('.bkm-from[data-d="' + d + '"]').value || '09:00';
          var to = m.querySelector('.bkm-to[data-d="' + d + '"]').value || '17:00';
          if (f < to) avail[d] = [[f, to]];
        });
        if (!Object.keys(avail).length) { Toast.error('Mindestens einen Tag mit g\u00fcltiger Zeitspanne aktivieren'); return; }
        var questions = collectQuestions(m);
        var payload = {
          title: title,
          description: document.getElementById('bkm-desc').value.trim(),
          duration_min: parseInt(document.getElementById('bkm-dur').value, 10) || 30,
          buffer_min: parseInt(document.getElementById('bkm-buf').value, 10) || 0,
          min_notice_min: parseInt(document.getElementById('bkm-not').value, 10) || 0,
          date_range_days: parseInt(document.getElementById('bkm-rng').value, 10) || 30,
          location_type: document.getElementById('bkm-loc').value,
          location_value: document.getElementById('bkm-locv').value.trim(),
          availability: avail,
          questions: questions
        };
        var actEl = document.getElementById('bkm-act');
        if (actEl) payload.is_active = actEl.checked ? 1 : 0;
        btn.disabled = true;
        var res = t ? await API.patch('/admin/booking/event-types/' + t.id, payload)
                    : await API.post('/admin/booking/event-types', payload);
        if (res) { Toast.success('Gespeichert!'); close(); loadTypes(); }
        else Toast.error('Speichern fehlgeschlagen \u2014 bitte erneut versuchen.');
      } catch (e) {
        Toast.error('Speichern fehlgeschlagen: ' + (e && e.message ? e.message : 'Unbekannter Fehler'));
      } finally {
        btn.disabled = false;
      }
    };
  }

  setTab('types');
}

Router.add('/admin/booking', PageBooking, { auth: true });

// ─── Sidebar-Eintrag "Termine" (Fallback; primaer via sidebar-lite-patch.js) ───
var _bkSbIv = setInterval(function () {
  var sidebar = document.querySelector('.sidebar-nav');
  if (!sidebar) return;
  var isAdmin = typeof State !== 'undefined' && (State.user && (State.user.role === 'admin' || State.user.role === 'superadmin'));
  if (!isAdmin) return;
  if (sidebar.querySelector('a[href="' + BASE + '"]')) return; // schon vorhanden (z.B. sidebar-lite)
  var anchor = sidebar.querySelector('a[href="/admin/branding"]') || sidebar.querySelector('a[href="/admin/gamification"]');
  if (!anchor) return;
  var link = document.createElement('a');
  link.href = BASE;
  link.setAttribute('data-link', '');
  link.className = location.pathname.indexOf(BASE) === 0 ? 'active' : '';
  link.innerHTML = '<span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></span> Termine';
  anchor.parentNode.insertBefore(link, anchor);
}, 700);
})();
