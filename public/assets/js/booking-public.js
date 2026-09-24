/**
 * booking-public.js v1.6 — Public Buchungswidget für /termin/{slug}
 * v1.6: UX-Validierung: alle fehlenden Pflichtfelder werden rot markiert
 *       (inkl. Hinweistext direkt am Feld), automatischer Scroll + Fokus
 *       zum ersten fehlenden Feld, Markierung verschwindet beim Korrigieren.
 * v1.1–v1.5: ICS-Fix, Layout-Fix, Custom-Fragen, DSGVO-Checkbox, eigene Datenschutzseite.
 * Standalone (kein SPA). Kalender → Slots → Formular → Bestätigung + Meet-Link + ICS.
 */
(function () {
  'use strict';
  var root = document.getElementById('gl-booking');
  if (!root) return;
  var slug = root.dataset.slug || '';
  var app = document.getElementById('bk-app');
  var head = document.getElementById('bk-head');
  if (app) app.classList.remove('bk-skel'); // v1.2

  var cfg = null;
  var cache = {};            // "YYYY-MM" -> {date:[times]}
  var cur = new Date();      // angezeigter Monat
  cur.setDate(1);
  var minMonth = new Date(); minMonth.setDate(1);
  var sel = { date: null, time: null };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function mKey(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0'); }
  function fmtDate(iso) {
    var p = iso.split('-');
    var d = new Date(+p[0], +p[1] - 1, +p[2]);
    return d.toLocaleDateString('de-DE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
  }
  var MONTHS = ['Januar','Februar','M\u00e4rz','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
  var LOC = { jitsi: '\uD83D\uDCF9 Video-Meeting', phone: '\uD83D\uDCDE Telefon', custom: '\uD83D\uDD17 Online', in_person: '\uD83D\uDCCD Vor Ort' };

  function api(path) {
    return fetch('/api/v1/booking/public/' + encodeURIComponent(slug) + path, { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); });
  }

  function renderHead() {
    var h = cfg.host || {}, e = cfg.event_type || {};
    if (e.color) document.documentElement.style.setProperty('--p', e.color);
    head.innerHTML =
      (h.logo_url ? '<img src="' + esc(h.logo_url) + '" alt="">' : '') +
      '<div class="bk-title">' + esc(e.title) + '</div>' +
      (e.description ? '<div class="bk-sub">' + esc(e.description) + '</div>' : '') +
      '<div class="bk-meta"><span>\u23F1 ' + esc(e.duration_min) + ' Min.</span><span>' + (LOC[e.location_type] || '') + '</span>' +
      (h.name ? '<span>\uD83D\uDC64 ' + esc(h.name) + '</span>' : '') + '</div>';
  }

  function loadMonth(d) {
    var k = mKey(d);
    if (cache[k]) return Promise.resolve(cache[k]);
    return api('/slots?month=' + k).then(function (j) {
      var data = (j && (j.data || j)) || {};
      cache[k] = data.days || {};
      return cache[k];
    });
  }

  function renderCalendar() {
    var k = mKey(cur);
    app.innerHTML = '<div class="bk-skel"></div>';
    loadMonth(cur).then(function (days) {
      var y = cur.getFullYear(), m = cur.getMonth();
      var firstDow = (new Date(y, m, 1).getDay() + 6) % 7; // Mo=0
      var dim = new Date(y, m + 1, 0).getDate();
      var html = '<div class="bk-cal-head">' +
        '<button class="bk-nav" id="bk-prev"' + (mKey(cur) <= mKey(minMonth) ? ' disabled' : '') + '>&#8249;</button>' +
        '<b>' + MONTHS[m] + ' ' + y + '</b>' +
        '<button class="bk-nav" id="bk-next">&#8250;</button></div>' +
        '<div class="bk-grid">';
      ['Mo','Di','Mi','Do','Fr','Sa','So'].forEach(function (d) { html += '<div class="bk-dow">' + d + '</div>'; });
      for (var i = 0; i < firstDow; i++) html += '<div></div>';
      for (var day = 1; day <= dim; day++) {
        var iso = k + '-' + String(day).padStart(2, '0');
        var on = days[iso] && days[iso].length;
        html += '<button class="bk-day' + (on ? ' on' : '') + '" ' + (on ? 'data-d="' + iso + '"' : 'disabled') + '>' + day + '</button>';
      }
      html += '</div>';
      app.innerHTML = html;

      var prev = document.getElementById('bk-prev');
      if (prev) prev.onclick = function () { cur.setMonth(cur.getMonth() - 1); renderCalendar(); };
      document.getElementById('bk-next').onclick = function () { cur.setMonth(cur.getMonth() + 1); renderCalendar(); };
      app.querySelectorAll('.bk-day.on').forEach(function (b) {
        b.onclick = function () { sel.date = b.dataset.d; renderSlots(days[sel.date]); };
      });
    }).catch(function () { app.innerHTML = '<div class="bk-err">Fehler beim Laden. Bitte Seite neu laden.</div>'; });
  }

  function renderSlots(times) {
    var html = '<button class="bk-back" id="bk-b1">&#8249; Anderes Datum</button>' +
      '<b style="font-size:15px;display:block">' + fmtDate(sel.date) + '</b>' +
      '<div class="bk-slots">' +
      times.map(function (t) { return '<button class="bk-slot" data-t="' + t + '">' + t + '</button>'; }).join('') +
      '</div>';
    app.innerHTML = html;
    document.getElementById('bk-b1').onclick = renderCalendar;
    app.querySelectorAll('.bk-slot').forEach(function (b) {
      b.onclick = function () { sel.time = b.dataset.t; renderForm(); };
    });
  }

  /** v1.3: HTML für Custom-Fragen (Index i = Position im questions-Array) */
  function questionsHtml() {
    var qs = (cfg.event_type && cfg.event_type.questions) || [];
    return qs.map(function (q, i) {
      var req = q.required ? ' *' : '';
      var h = '<label class="bk-lbl">' + esc(q.label) + req + '</label>';
      if (q.type === 'radio' || q.type === 'multi') {
        var t = q.type === 'radio' ? 'radio' : 'checkbox';
        h += '<div class="bk-qgrp" data-i="' + i + '" data-type="' + q.type + '" style="display:flex;flex-direction:column;gap:6px;margin-bottom:4px">';
        (q.options || []).forEach(function (o) {
          h += '<label style="display:flex;align-items:center;gap:9px;font-size:14.5px;padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;cursor:pointer">' +
            '<input type="' + t + '" name="bkq' + i + '" value="' + esc(o) + '" style="width:18px;height:18px;accent-color:var(--p);flex-shrink:0">' +
            '<span>' + esc(o) + '</span></label>';
        });
        h += '</div>';
      } else {
        h += '<input class="bk-in bk-qtext" data-i="' + i + '">';
      }
      return h;
    }).join('');
  }

  /** v1.3: Antworten einsammeln; null bei fehlender Pflichtantwort */
  function collectAnswers() {
    var qs = (cfg.event_type && cfg.event_type.questions) || [];
    var answers = [];
    for (var i = 0; i < qs.length; i++) {
      var q = qs[i], val;
      if (q.type === 'radio') {
        var r = app.querySelector('input[name="bkq' + i + '"]:checked');
        val = r ? r.value : '';
      } else if (q.type === 'multi') {
        val = [].slice.call(app.querySelectorAll('input[name="bkq' + i + '"]:checked')).map(function (c) { return c.value; });
        if (q.required && !val.length) return null;
      } else {
        var inp = app.querySelector('.bk-qtext[data-i="' + i + '"]');
        val = inp ? inp.value.trim() : '';
      }
      if (q.required && q.type !== 'multi' && !val) return null;
      answers.push(val);
    }
    return answers;
  }

  /** v1.6: Validierungs-Styles einmalig injizieren */
  (function () {
    if (document.getElementById('gl-bk-val-css')) return;
    var st = document.createElement('style');
    st.id = 'gl-bk-val-css';
    st.textContent =
      '.bk-in.gl-bk-bad{border-color:#dc2626;background:#fef2f2;box-shadow:0 0 0 3px rgba(220,38,38,.12)}' +
      '.bk-qgrp.gl-bk-bad label{border-color:#fca5a5!important;background:#fef2f2}' +
      '.bk-consent.gl-bk-bad{border-color:#dc2626;background:#fef2f2}' +
      '.gl-bk-bad{animation:glBkShake .35s;scroll-margin:90px}' +
      '.gl-bk-hint{color:#dc2626;font-size:12.5px;font-weight:600;margin:5px 2px 0}' +
      '@keyframes glBkShake{0%,100%{transform:none}25%{transform:translateX(-5px)}75%{transform:translateX(5px)}}' +
      '@media (prefers-reduced-motion:reduce){.gl-bk-bad{animation:none}}' +
      '@media (max-width:600px){.bk-in{font-size:16px}}';
    document.head.appendChild(st);
  })();

  function unmark(el) {
    if (!el || !el.classList.contains('gl-bk-bad')) return;
    el.classList.remove('gl-bk-bad');
    var n = el.nextElementSibling;
    if (n && n.classList.contains('gl-bk-hint')) n.remove();
  }
  function mark(el, msg) {
    el.classList.add('gl-bk-bad');
    var h = document.createElement('div');
    h.className = 'gl-bk-hint';
    h.textContent = msg;
    el.insertAdjacentElement('afterend', h);
  }
  // Markierung entfernen, sobald der Nutzer das Feld korrigiert
  function onFix(e) {
    var t = e.target;
    if (!t || !t.closest) return;
    unmark(t.closest('.bk-qgrp, .bk-consent') || t);
    var err = document.getElementById('bk-err');
    if (err && !app.querySelector('.gl-bk-bad')) err.textContent = '';
  }
  if (app) { app.addEventListener('input', onFix); app.addEventListener('change', onFix); }

  /** v1.6: Alle fehlenden Pflichtfelder in DOM-Reihenfolge ermitteln */
  function findInvalid() {
    var bad = [];
    var nameEl = document.getElementById('bk-name');
    var emailEl = document.getElementById('bk-email');
    var em = emailEl.value.trim();
    if (!nameEl.value.trim()) bad.push([nameEl, 'Bitte gib deinen Namen ein.']);
    if (!em) bad.push([emailEl, 'Bitte gib deine E-Mail-Adresse ein.']);
    else if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(em)) bad.push([emailEl, 'Diese E-Mail-Adresse ist ung\u00fcltig.']);
    var qs = (cfg.event_type && cfg.event_type.questions) || [];
    qs.forEach(function (q, i) {
      if (!q.required) return;
      if (q.type === 'radio' || q.type === 'multi') {
        if (!app.querySelector('input[name="bkq' + i + '"]:checked'))
          bad.push([app.querySelector('.bk-qgrp[data-i="' + i + '"]'), 'Bitte w\u00e4hle eine Antwort.']);
      } else {
        var inp = app.querySelector('.bk-qtext[data-i="' + i + '"]');
        if (inp && !inp.value.trim()) bad.push([inp, 'Bitte beantworte diese Frage.']);
      }
    });
    var ds = document.getElementById('bk-dsgvo');
    if (!ds || !ds.checked) bad.push([document.getElementById('bk-consent-box'), 'Bitte stimme den Datenschutzhinweisen zu.']);
    return bad.filter(function (b) { return b[0]; });
  }
  function renderForm() {
    app.innerHTML =
      '<button class="bk-back" id="bk-b2">&#8249; Zur\u00fcck</button>' +
      '<b style="font-size:15px;display:block">' + fmtDate(sel.date) + ' \u00b7 ' + esc(sel.time) + ' Uhr</b>' +
      '<label class="bk-lbl">Name *</label><input class="bk-in" id="bk-name" autocomplete="name">' +
      '<label class="bk-lbl">E-Mail *</label><input class="bk-in" id="bk-email" type="email" autocomplete="email" inputmode="email">' +
      '<label class="bk-lbl">Telefon (optional)</label><input class="bk-in" id="bk-phone" type="tel" autocomplete="tel" inputmode="tel">' +
      questionsHtml() +
      '<label class="bk-lbl">Worum geht es? (optional)</label><textarea class="bk-in" id="bk-note" rows="3"></textarea>' +
      '<label class="bk-consent" id="bk-consent-box"><input type="checkbox" id="bk-dsgvo">' +
      '<span>Ich habe die <a href="/termin/' + encodeURIComponent(slug) + '?legal=datenschutz" target="_blank" rel="noopener">Datenschutzhinweise zur Terminbuchung</a> gelesen und stimme der Verarbeitung meiner Daten zur Terminabwicklung zu. *</span></label>' +
      '<button class="bk-btn" id="bk-go">Termin best\u00e4tigen</button>' +
      '<div class="bk-err" id="bk-err"></div>';
    document.getElementById('bk-b2').onclick = function () {
      var mo = cache[sel.date.slice(0, 7)];
      if (mo && mo[sel.date] && mo[sel.date].length) renderSlots(mo[sel.date]);
      else renderCalendar();
    };
    document.getElementById('bk-go').onclick = submit;
  }

  function submit() {
    var err = document.getElementById('bk-err');
    // v1.6: alte Markierungen entfernen, alle Fehler auf einmal zeigen
    [].slice.call(app.querySelectorAll('.gl-bk-bad')).forEach(unmark);
    var bad = findInvalid();
    if (bad.length) {
      bad.forEach(function (b) { mark(b[0], b[1]); });
      err.textContent = bad.length === 1 ? 'Bitte erg\u00e4nze das markierte Feld.' : 'Bitte erg\u00e4nze die ' + bad.length + ' markierten Felder.';
      var first = bad[0][0];
      first.scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (first.tagName === 'INPUT' || first.tagName === 'TEXTAREA') {
        setTimeout(function () { try { first.focus({ preventScroll: true }); } catch (e) { first.focus(); } }, 400);
      }
      return;
    }
    var name = document.getElementById('bk-name').value.trim();
    var email = document.getElementById('bk-email').value.trim();
    var answers = collectAnswers();
    if (answers === null) { err.textContent = 'Bitte alle Pflichtfragen (*) beantworten.'; return; }
    var btn = document.getElementById('bk-go');
    btn.disabled = true; btn.textContent = 'Wird gebucht\u2026';
    fetch('/api/v1/booking/public/' + encodeURIComponent(slug) + '/book', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        date: sel.date, time: sel.time, name: name, email: email,
        phone: document.getElementById('bk-phone').value.trim(),
        note: document.getElementById('bk-note').value.trim(),
        answers: answers
      })
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (!res.ok) {
          btn.disabled = false; btn.textContent = 'Termin best\u00e4tigen';
          err.textContent = (res.j && (res.j.message || res.j.error)) || 'Buchung fehlgeschlagen.';
          if (String(err.textContent).indexOf('vergeben') > -1) { delete cache[sel.date.slice(0, 7)]; }
          return;
        }
        renderDone((res.j && res.j.data) || res.j);
      })
      .catch(function () { btn.disabled = false; btn.textContent = 'Termin best\u00e4tigen'; err.textContent = 'Netzwerkfehler.'; });
  }

  /** 'YYYY-MM-DD HH:MM' -> 'YYYYMMDDTHHMM00' */
  function icsTs(v) {
    return v.slice(0, 10).replace(/-/g, '') + 'T' + v.slice(11, 16).replace(':', '') + '00';
  }

  function icsHref(d) {
    var loc = d.meet_url || d.location_value || '';
    var ics = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//glulando//booking//DE', 'BEGIN:VEVENT',
      'UID:' + (d.cancel_token || Date.now()) + '@glulando',
      'DTSTART;TZID=Europe/Berlin:' + icsTs(d.starts_at),
      'DTEND;TZID=Europe/Berlin:' + icsTs(d.ends_at),
      'SUMMARY:' + String(d.title || 'Termin').replace(/[\n,;]/g, ' '),
      loc ? 'LOCATION:' + loc.replace(/[\n,;]/g, ' ') : '',
      d.meet_url ? 'DESCRIPTION:Meeting-Link: ' + d.meet_url : '',
      'END:VEVENT', 'END:VCALENDAR'].filter(Boolean).join('\r\n');
    return 'data:text/calendar;charset=utf-8,' + encodeURIComponent(ics);
  }

  function renderDone(d) {
    var when = fmtDate(d.starts_at.slice(0, 10)) + ' \u00b7 ' + d.starts_at.slice(11, 16) + ' Uhr';
    app.innerHTML =
      '<div class="bk-ok"><div class="big">\u2705</div>' +
      '<b style="font-size:18px;display:block;margin-top:8px">Termin best\u00e4tigt!</b>' +
      '<div class="bk-sub" style="margin-top:8px">' + esc(d.title || '') + '<br>' + esc(when) + '</div>' +
      (d.meet_url ? '<a class="bk-meet" href="' + esc(d.meet_url) + '" target="_blank" rel="noopener">\uD83D\uDCF9 Zum Meeting-Raum</a><div class="bk-sub" style="margin-top:6px">Speichere dir diesen Link \u2014 damit trittst du zum Termin bei.</div>' : '') +
      '<br><a class="bk-ics" id="bk-ics" download="termin.ics" href="' + icsHref(d) + '">\uD83D\uDCC5 Zum Kalender hinzuf\u00fcgen (.ics)</a>' +
      '<div class="bk-sub" style="margin-top:14px;font-size:11.5px">Storno-Link: <a href="/api/v1/booking/cancel/' + esc(d.cancel_token) + '" style="color:#94a3b8">Termin absagen</a></div>' +
      '</div>';
  }

  // Init
  api('').then(function (j) {
    var data = (j && (j.data || j)) || {};
    if (!data.event_type) { app.innerHTML = '<div class="bk-err">Dieser Buchungslink existiert nicht (mehr).</div>'; return; }
    cfg = data;
    renderHead();
    renderCalendar();
  }).catch(function () { app.innerHTML = '<div class="bk-err">Fehler beim Laden.</div>'; });
})();
