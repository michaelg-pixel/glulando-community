/**
 * member-ar-import.js v1.1 (27.08.2026)
 *
 * v1.1: Schreibfehler im Abschlusstext behoben; nach dem Import wird die
 *       Seite neu geladen statt die Liste von aussen neu zu zeichnen —
 *       ein Fremdaufruf in fremden Zustand ist die haeufigere Fehlerquelle
 *       als ein Neuladen. Kopfzeilen-Sonderfall aus dem Parser entfernt,
 *       er war ueberfluessig (Kopfzeilen enthalten kein @ und fallen
 *       ohnehin durch).
 * v1.0: Listenimport als Vollbild-Schritte ueber der Kontaktliste.
 *
 * WARUM ZUSATZDATEI: member-autoresponder-contacts.js bleibt unberuehrt.
 * Der Knopf wird per Intervall eingehaengt (kein MutationObserver — der
 * friert bei subtree:true die CPU ein).
 *
 * WARUM IN BLOECKEN: 25.000 Adressen passen in keinen einzelnen Aufruf.
 * Die Datei wird im Browser gelesen, in Bloecken von 2.000 Zeilen
 * geschickt, dann blockweise geprueft und blockweise uebernommen. Jeder
 * Schritt zeigt seinen Fortschritt — ein stiller Balken ueber Minuten
 * wirkt wie ein Absturz.
 *
 * Mobil zuerst: ein Feld je Zeile, grosse Flaechen, kein Nebeneinander.
 */
(function () {
  'use strict';

  var CHUNK = 2000;
  var B = '/member/autoresponder/imports';
  var S = { id: 0, rows: [], job: null, busy: false, mode: 'doi', risky: false, filename: '' };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function styles() {
    if (document.getElementById('gl-ari-styles')) return;
    var css =
      '.gl-ari-btn{flex-shrink:0;background:var(--card-bg,#fff);color:#4F46E5;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:9px;padding:0 13px;' +
        'font-size:12.5px;font-weight:600;cursor:pointer;font-family:inherit}' +
      '.gl-ari-ov{position:fixed;inset:0;z-index:10050;background:var(--bg,#f8fafc);' +
        'overflow-y:auto;-webkit-overflow-scrolling:touch;font-family:inherit}' +
      '.gl-ari-in{max-width:560px;margin:0 auto;padding:18px 16px 60px}' +
      '.gl-ari-top{display:flex;align-items:center;gap:10px;margin-bottom:16px}' +
      '.gl-ari-top h2{flex:1;margin:0;font-size:17px;color:var(--text,#0f172a)}' +
      '.gl-ari-x{background:none;border:0;font-size:24px;line-height:1;cursor:pointer;' +
        'color:var(--text-muted,#64748b);font-family:inherit}' +
      '.gl-ari-c{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:12px;padding:14px;margin-bottom:12px}' +
      '.gl-ari-c h3{margin:0 0 4px;font-size:13.5px;color:var(--text,#0f172a)}' +
      '.gl-ari-c p{margin:0 0 10px;font-size:12px;line-height:1.5;color:var(--text-muted,#64748b)}' +
      '.gl-ari-f{width:100%;box-sizing:border-box;padding:11px 12px;font-size:14px;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--card-bg,#fff);' +
        'color:var(--text,#1e293b);font-family:inherit;margin-bottom:9px}' +
      'textarea.gl-ari-f{min-height:110px;resize:vertical}' +
      '.gl-ari-opt{display:flex;gap:8px;margin-bottom:9px}' +
      '.gl-ari-o{flex:1;text-align:left;padding:10px 11px;border-radius:9px;cursor:pointer;' +
        'border:1px solid var(--border,#e2e8f0);background:var(--card-bg,#fff);' +
        'color:var(--text-muted,#64748b);font-size:12px;font-family:inherit;line-height:1.4}' +
      '.gl-ari-o.on{border-color:#4F46E5;background:#eef2ff;color:#3730a3;font-weight:600}' +
      '.gl-ari-o b{display:block;font-size:13px;margin-bottom:2px}' +
      '.gl-ari-go{width:100%;padding:13px;border:0;border-radius:10px;background:#4F46E5;' +
        'color:#fff;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit}' +
      '.gl-ari-go[disabled]{opacity:.5;cursor:default}' +
      '.gl-ari-bar{height:7px;border-radius:99px;background:#e2e8f0;overflow:hidden;margin:10px 0 6px}' +
      '.gl-ari-bar i{display:block;height:100%;background:#4F46E5;width:0;transition:width .25s}' +
      '.gl-ari-st{font-size:12px;color:var(--text-muted,#64748b);text-align:center}' +
      '.gl-ari-n{display:flex;justify-content:space-between;padding:8px 0;font-size:13px;' +
        'border-bottom:1px solid var(--border,#eef2f7);color:var(--text,#1e293b)}' +
      '.gl-ari-n:last-child{border-bottom:0}' +
      '.gl-ari-n b{font-variant-numeric:tabular-nums}' +
      '.gl-ari-n.bad b{color:#dc2626}.gl-ari-n.warn b{color:#d97706}.gl-ari-n.ok b{color:#16a34a}' +
      '.gl-ari-ex{font-size:11px;color:var(--text-muted,#94a3b8);line-height:1.6;' +
        'word-break:break-all;margin-top:6px}' +
      '.gl-ari-hint{background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:9px;' +
        'padding:10px 12px;font-size:12px;line-height:1.5;margin-bottom:12px}' +
      'body.gl-ar-dark .gl-ari-ov{background:#0B1220}' +
      'body.gl-ar-dark .gl-ari-c,body.gl-ar-dark .gl-ari-f,body.gl-ar-dark .gl-ari-o,' +
        'body.gl-ar-dark .gl-ari-btn{background:#111C33;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-ari-top h2,body.gl-ar-dark .gl-ari-c h3{color:#f1f5f9}';
    var s = document.createElement('style');
    s.id = 'gl-ari-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Datei lesen ────────────────────────────────────────────────

  /**
   * Nimmt CSV, TSV oder eine Liste je Zeile. Als E-Mail gilt der erste
   * Abschnitt mit @, als Name der erste ohne. Kopfzeilen fallen von
   * selbst heraus, weil sie kein @ enthalten.
   */
  function parse(text) {
    var out = [];
    var lines = String(text || '').split(/\r\n|\r|\n/);
    for (var i = 0; i < lines.length; i++) {
      var line = lines[i].trim();
      if (!line) continue;
      var parts = line.split(/[,;\t]/);
      var mail = '', name = '';
      for (var j = 0; j < parts.length; j++) {
        var p = parts[j].trim().replace(/^["']|["']$/g, '');
        if (!p) continue;
        if (!mail && p.indexOf('@') > 0) mail = p;
        else if (!name && p.indexOf('@') < 0) name = p;
      }
      if (mail) out.push({ email: mail, name: name });
    }
    return out;
  }

  // ── Ablauf ────────────────────────────────────────────────────

  function ov() { return document.querySelector('.gl-ari-ov'); }

  function setStep(html) {
    var box = document.getElementById('gl-ari-body');
    if (box) box.innerHTML = html;
  }

  function progress(pct, text) {
    var b = document.getElementById('gl-ari-p');
    var t = document.getElementById('gl-ari-ps');
    if (b) b.style.width = Math.max(0, Math.min(100, pct)) + '%';
    if (t) t.textContent = text;
  }

  function busyView(title) {
    setStep('<div class="gl-ari-c"><h3>' + esc(title) + '</h3>' +
      '<div class="gl-ari-bar"><i id="gl-ari-p"></i></div>' +
      '<div class="gl-ari-st" id="gl-ari-ps">Einen Moment\u2026</div></div>');
  }

  function fail(msg) {
    S.busy = false;
    setStep('<div class="gl-ari-hint">' + esc(msg) + '</div>' +
      '<button class="gl-ari-go" id="gl-ari-again">Von vorn beginnen</button>');
  }

  async function upload() {
    var origin = (document.getElementById('gl-ari-origin') || {}).value || '';
    if (S.mode === 'direct' && !origin.trim()) {
      alert('Bitte gib an, woher die Liste stammt.');
      return;
    }
    if (!S.rows.length) { alert('Keine g\u00fcltigen Zeilen gefunden.'); return; }

    S.busy = true;
    busyView('Liste wird \u00fcbertragen');

    var r = null;
    try {
      r = await API.post(B, { filename: S.filename || '', origin: origin, mode: S.mode });
    } catch (e) { r = null; }
    if (!r || !r.id) { fail('Der Import konnte nicht angelegt werden.'); return; }
    S.id = r.id;

    for (var i = 0; i < S.rows.length; i += CHUNK) {
      try {
        await API.post(B + '/' + S.id + '/rows', { rows: S.rows.slice(i, i + CHUNK) });
      } catch (e) {
        fail('Die \u00dcbertragung wurde unterbrochen.');
        return;
      }
      progress((i + CHUNK) / S.rows.length * 100,
        Math.min(i + CHUNK, S.rows.length) + ' von ' + S.rows.length + ' \u00fcbertragen');
    }
    await checkAll();
  }

  async function checkAll() {
    busyView('Adressen werden gepr\u00fcft');
    var guard = 0;
    while (guard++ < 400) {
      var r = null;
      try { r = await API.post(B + '/' + S.id + '/check', {}); } catch (e) { r = null; }
      if (!r) { fail('Die Pr\u00fcfung wurde unterbrochen.'); return; }
      S.job = r.job || S.job;
      var t = (S.job && S.job.total) || 1;
      progress(((S.job && S.job.checked) || 0) / t * 100,
        ((S.job && S.job.checked) || 0) + ' von ' + t + ' gepr\u00fcft');
      if (r.done) break;
    }
    await result();
  }

  async function result() {
    S.busy = false;
    var r = null;
    try { r = await API.get(B + '/' + S.id); } catch (e) { r = null; }
    if (!r || !r.job) { fail('Das Ergebnis konnte nicht geladen werden.'); return; }
    S.job = r.job;
    var j = r.job, sm = r.samples || {};

    function line(cls, label, n, key) {
      var ex = (sm[key] || []).slice(0, 3).map(function (x) {
        return esc(x.email) + (x.reason ? ' (' + esc(x.reason) + ')' : '');
      }).join('<br>');
      return '<div class="gl-ari-n ' + cls + '"><span>' + label + '</span><b>' + n + '</b></div>' +
        (ex ? '<div class="gl-ari-ex">' + ex + '</div>' : '');
    }

    var willImport = j.valid + (S.risky ? j.risky : 0);
    var big = j.total > 25000;

    setStep(
      '<div class="gl-ari-c"><h3>Ergebnis der Pr\u00fcfung</h3>' +
      '<p>' + j.total + ' Zeilen gelesen.</p>' +
      line('ok', 'Sauber', j.valid, 'valid') +
      line('warn', 'Auff\u00e4llig', j.risky, 'risky') +
      line('bad', 'Ung\u00fcltig', j.invalid, 'invalid') +
      line('', 'Schon vorhanden', j.duplicate, 'duplicate') +
      line('bad', 'Gesperrt', j.suppressed, 'suppressed') +
      '</div>' +
      (j.risky ? '<button class="gl-ari-o' + (S.risky ? ' on' : '') + '" id="gl-ari-risky" ' +
        'style="width:100%;margin-bottom:12px">' +
        '<b>Auff\u00e4llige Adressen mitnehmen</b>Sammeladressen wie info@ und Wegwerfadressen. ' +
        'Sie bouncen h\u00e4ufiger und belasten deine Zustellrate.</button>' : '') +
      (big ? '<div class="gl-ari-hint">Bei ' + j.total + ' Adressen: schicke nicht alles auf ' +
        'einmal an. Beginne mit wenigen hundert Mails am Tag und steigere langsam \u2014 ' +
        'sonst stuft dein Anbieter die Domain herab.</div>' : '') +
      '<button class="gl-ari-go" id="gl-ari-commit"' + (willImport ? '' : ' disabled') + '>' +
      willImport + ' Kontakte \u00fcbernehmen</button>'
    );
  }

  async function commitAll() {
    S.busy = true;
    busyView('Kontakte werden \u00fcbernommen');
    var guard = 0;
    while (guard++ < 400) {
      var r = null;
      try {
        r = await API.post(B + '/' + S.id + '/commit', { include_risky: !!S.risky });
      } catch (e) { r = null; }
      if (!r) { fail('Die \u00dcbernahme wurde unterbrochen.'); return; }
      S.job = r.job || S.job;
      var goal = (S.job.valid || 0) + (S.risky ? (S.job.risky || 0) : 0) || 1;
      progress((S.job.imported || 0) / goal * 100,
        (S.job.imported || 0) + ' von ' + goal + ' \u00fcbernommen');
      if (r.done) break;
    }
    S.busy = false;
    var doi = S.mode === 'doi';
    setStep('<div class="gl-ari-c"><h3>Fertig</h3><p>' +
      (S.job.imported || 0) + ' Kontakte wurden angelegt.' +
      (doi ? ' Sie stehen auf <b>Offen</b> und werden erst angeschrieben, wenn sie deine ' +
             'Best\u00e4tigungsmail beantwortet haben.'
           : ' Sie stehen auf <b>Best\u00e4tigt</b> und k\u00f6nnen sofort angeschrieben werden.') +
      '</p></div><button class="gl-ari-go" id="gl-ari-done">Zur\u00fcck zu den Kontakten</button>');
  }

  // ── Startbildschirm ───────────────────────────────────────────

  function start() {
    S.id = 0; S.rows = []; S.job = null; S.busy = false;
    S.mode = 'doi'; S.risky = false; S.filename = '';
    setStep(
      '<div class="gl-ari-c"><h3>Liste ausw\u00e4hlen</h3>' +
      '<p>CSV oder Textdatei. Erkannt werden E-Mail und Name, getrennt durch Komma, ' +
      'Semikolon oder Tabulator.</p>' +
      '<input type="file" class="gl-ari-f" id="gl-ari-file" accept=".csv,.txt,.tsv,text/plain">' +
      '<textarea class="gl-ari-f" id="gl-ari-paste" placeholder="\u2026 oder Adressen hier ' +
      'einf\u00fcgen, eine je Zeile"></textarea>' +
      '<div class="gl-ari-st" id="gl-ari-count"></div></div>' +

      '<div class="gl-ari-c"><h3>Wie soll importiert werden?</h3>' +
      '<p>Du sendest \u00fcber deine eigene Domain \u2014 die Entscheidung und die ' +
      'Verantwortung f\u00fcr die Einwilligung liegen bei dir.</p>' +
      '<div class="gl-ari-opt" style="flex-direction:column">' +
      '<button class="gl-ari-o on" data-mode="doi"><b>Erst best\u00e4tigen lassen</b>' +
      'Jeder Kontakt bekommt eine Best\u00e4tigungsmail. Nur wer klickt, wird angeschrieben. ' +
      'Sicherster Weg f\u00fcr deine Zustellrate.</button>' +
      '<button class="gl-ari-o" data-mode="direct"><b>Direkt \u00fcbernehmen</b>' +
      'Die Kontakte gelten sofort als einwilligend. Nur w\u00e4hlen, wenn du den Nachweis ' +
      'der Einwilligung selbst hast.</button></div>' +
      '<input class="gl-ari-f" id="gl-ari-origin" maxlength="190" ' +
      'placeholder="Woher stammt die Liste? (z. B. Newsletter seit 2021)" ' +
      'style="margin-bottom:0"></div>' +

      '<button class="gl-ari-go" id="gl-ari-up" disabled>Pr\u00fcfen</button>'
    );
    bindStart();
  }

  function setCount() {
    var el = document.getElementById('gl-ari-count');
    var go = document.getElementById('gl-ari-up');
    if (el) el.textContent = S.rows.length ? S.rows.length + ' Adressen erkannt' : '';
    if (go) go.disabled = !S.rows.length;
  }

  function bindStart() {
    var f = document.getElementById('gl-ari-file');
    if (f) f.addEventListener('change', function () {
      var file = f.files && f.files[0];
      if (!file) return;
      S.filename = file.name;
      var rd = new FileReader();
      rd.onload = function () { S.rows = parse(rd.result); setCount(); };
      rd.onerror = function () { alert('Die Datei konnte nicht gelesen werden.'); };
      rd.readAsText(file);
    });

    var p = document.getElementById('gl-ari-paste');
    if (p) p.addEventListener('input', function () {
      if (p.value.trim()) { S.rows = parse(p.value); S.filename = 'Eingef\u00fcgt'; }
      else { S.rows = []; }
      setCount();
    });
  }

  function open() {
    styles();
    if (ov()) return;
    var el = document.createElement('div');
    el.className = 'gl-ari-ov';
    el.innerHTML = '<div class="gl-ari-in">' +
      '<div class="gl-ari-top"><h2>Kontakte importieren</h2>' +
      '<button class="gl-ari-x" id="gl-ari-close" aria-label="Schlie\u00dfen">\u00d7</button></div>' +
      '<div id="gl-ari-body"></div></div>';
    document.body.appendChild(el);

    el.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.closest) return;

      if (t.closest('#gl-ari-close')) {
        if (S.busy && !confirm('Der Vorgang l\u00e4uft noch. Wirklich schlie\u00dfen?')) return;
        el.remove();
        return;
      }
      var m = t.closest('[data-mode]');
      if (m) {
        S.mode = m.getAttribute('data-mode');
        var all = el.querySelectorAll('[data-mode]');
        for (var i = 0; i < all.length; i++) all[i].classList.remove('on');
        m.classList.add('on');
        return;
      }
      if (t.closest('#gl-ari-up')) { upload(); return; }
      if (t.closest('#gl-ari-risky')) { S.risky = !S.risky; result(); return; }
      if (t.closest('#gl-ari-commit')) { commitAll(); return; }
      if (t.closest('#gl-ari-again')) { start(); return; }
      if (t.closest('#gl-ari-done')) { el.remove(); location.reload(); }
    });

    start();
  }

  // ── Knopf einhaengen ──────────────────────────────────────────

  function inject() {
    var tools = document.querySelector('.gl-arc-tools');
    if (!tools || document.getElementById('gl-ari-open')) return;
    styles();
    var b = document.createElement('button');
    b.id = 'gl-ari-open';
    b.type = 'button';
    b.className = 'gl-ari-btn';
    b.textContent = 'Import';
    b.onclick = open;
    tools.appendChild(b);
  }

  setInterval(inject, 600);
  inject();
})();
