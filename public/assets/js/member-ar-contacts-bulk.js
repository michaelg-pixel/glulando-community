/**
 * member-ar-contacts-bulk.js v1.0 (27.08.2026)
 *
 * Auswahlmodus, Sammelaktionen und CSV-Export fuer die Kontaktliste.
 *
 * WARUM ZUSATZDATEI: member-autoresponder-contacts.js bleibt schlank und
 * pruefbar. Angehaengt wird ueber das Ereignis `gl-arc-loaded` und ein
 * Intervall — kein MutationObserver (der friert bei subtree:true die CPU).
 *
 * WARUM EIN AUSWAHLMODUS statt dauerhafter Kaestchen: auf dem Telefon ist
 * jede Zeile eine Tippflaeche. Kaestchen neben jeder Zeile wuerden das
 * Oeffnen eines Kontakts zum Zielschiessen machen. Im Auswahlmodus wird
 * die ganze Zeile zur Auswahlflaeche, sonst bleibt sie ein Link.
 *
 * LOESCHEN ist endgueltig und verlangt eine Bestaetigung mit Anzahl —
 * "3 Kontakte" liest sich anders als "alle".
 *
 * Backend: POST /contacts/bulk, GET /contacts/export
 */
(function () {
  'use strict';

  var B = '/member/autoresponder';
  var S = { on: false, ids: {}, n: 0, busy: false };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }
  function ok(m) { if (typeof Toast !== 'undefined') Toast.success(m); }
  function err(m) { if (typeof Toast !== 'undefined') Toast.error(m); }

  function styles() {
    if (document.getElementById('gl-arb-styles')) return;
    var css =
      '.gl-arb-btn{flex-shrink:0;background:var(--card-bg,#fff);color:#4F46E5;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:9px;padding:0 12px;' +
        'font-size:15px;cursor:pointer;font-family:inherit}' +
      '.gl-arb-row-on{outline:2px solid #4F46E5;outline-offset:-2px}' +
      '.gl-arb-row-on .gl-arc-av::after{content:"\\2713";position:absolute;inset:0;' +
        'display:flex;align-items:center;justify-content:center;background:#4F46E5;' +
        'color:#fff;border-radius:50%;font-size:16px}' +
      'body.gl-arb-sel .gl-arc-av{position:relative}' +
      '.gl-arb-bar{position:fixed;left:0;right:0;bottom:0;z-index:10040;' +
        'background:var(--card-bg,#fff);border-top:1px solid var(--border,#e2e8f0);' +
        'padding:10px 12px calc(10px + env(safe-area-inset-bottom));display:flex;' +
        'gap:7px;align-items:center;flex-wrap:wrap;font-family:inherit}' +
      '.gl-arb-bar b{font-size:13px;color:var(--text,#0f172a);margin-right:auto}' +
      '.gl-arb-a{padding:9px 12px;border-radius:9px;font-size:12.5px;font-weight:600;' +
        'border:1px solid var(--border,#e2e8f0);background:var(--card-bg,#fff);' +
        'color:var(--text,#1e293b);cursor:pointer;font-family:inherit}' +
      '.gl-arb-a.bad{border-color:#fecaca;color:#dc2626}' +
      '.gl-arb-a[disabled]{opacity:.5;cursor:default}' +
      '.gl-arb-ov{position:fixed;inset:0;z-index:10060;background:rgba(15,23,42,.45);' +
        'display:flex;align-items:flex-end;justify-content:center}' +
      '.gl-arb-sheet{background:var(--card-bg,#fff);width:100%;max-width:560px;' +
        'border-radius:18px 18px 0 0;padding:18px 18px calc(24px + env(safe-area-inset-bottom))}' +
      '.gl-arb-sheet h3{margin:0 0 4px;font-size:15px;color:var(--text,#0f172a)}' +
      '.gl-arb-sheet p{margin:0 0 12px;font-size:12px;line-height:1.5;color:var(--text-muted,#64748b)}' +
      '.gl-arb-f{width:100%;box-sizing:border-box;padding:11px 12px;font-size:14px;margin-bottom:9px;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--card-bg,#fff);' +
        'color:var(--text,#1e293b);font-family:inherit}' +
      '.gl-arb-go{width:100%;padding:13px;border:0;border-radius:10px;background:#4F46E5;' +
        'color:#fff;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit}' +
      'body.gl-ar-dark .gl-arb-bar,body.gl-ar-dark .gl-arb-sheet,body.gl-ar-dark .gl-arb-a,' +
        'body.gl-ar-dark .gl-arb-btn,body.gl-ar-dark .gl-arb-f{background:#111C33;' +
        'border-color:#1e2d4d;color:#e2e8f0}';
    var s = document.createElement('style');
    s.id = 'gl-arb-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Auswahl ────────────────────────────────────────────────────

  function mark() {
    var rows = document.querySelectorAll('.gl-arc-row');
    for (var i = 0; i < rows.length; i++) {
      var id = rows[i].getAttribute('data-id');
      rows[i].classList.toggle('gl-arb-row-on', S.on && !!S.ids[id]);
    }
  }

  function count() {
    S.n = Object.keys(S.ids).length;
    var b = document.querySelector('.gl-arb-bar b');
    if (b) b.textContent = S.n ? S.n + ' ausgew\u00e4hlt' : 'Nichts ausgew\u00e4hlt';
    var acts = document.querySelectorAll('.gl-arb-a[data-act]');
    for (var i = 0; i < acts.length; i++) acts[i].disabled = !S.n || S.busy;
  }

  function bar() {
    if (document.querySelector('.gl-arb-bar')) return;
    var el = document.createElement('div');
    el.className = 'gl-arb-bar';
    el.innerHTML = '<b>Nichts ausgew\u00e4hlt</b>' +
      '<button class="gl-arb-a" data-act="tag" disabled>Merkmal</button>' +
      '<button class="gl-arb-a" data-act="unsubscribe" disabled>Abmelden</button>' +
      '<button class="gl-arb-a bad" data-act="delete" disabled>L\u00f6schen</button>' +
      '<button class="gl-arb-a" id="gl-arb-off">Fertig</button>';
    document.body.appendChild(el);

    el.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.closest) return;
      if (t.closest('#gl-arb-off')) { stop(); return; }
      var a = t.closest('.gl-arb-a[data-act]');
      if (a && !a.disabled) act(a.getAttribute('data-act'));
    });
  }

  function start() {
    S.on = true; S.ids = {};
    document.body.classList.add('gl-arb-sel');
    styles();
    bar();
    mark();
    count();
  }

  function stop() {
    S.on = false; S.ids = {};
    document.body.classList.remove('gl-arb-sel');
    var b = document.querySelector('.gl-arb-bar');
    if (b) b.remove();
    mark();
  }

  // Auffangen BEVOR die Liste den Klick sieht — sonst oeffnet sich das
  // Detail-Sheet, obwohl der Nutzer auswaehlen wollte.
  document.addEventListener('click', function (e) {
    if (!S.on || !e.target || !e.target.closest) return;
    var row = e.target.closest('.gl-arc-row');
    if (!row) return;
    e.preventDefault();
    e.stopPropagation();
    var id = row.getAttribute('data-id');
    if (S.ids[id]) delete S.ids[id]; else S.ids[id] = true;
    row.classList.toggle('gl-arb-row-on', !!S.ids[id]);
    count();
  }, true);

  // ── Aktionen ───────────────────────────────────────────────────

  function ids() { return Object.keys(S.ids).map(function (x) { return parseInt(x, 10); }); }

  function reload() {
    if (window.GLAutoresponderContacts && window.GLAutoresponderContacts.reload) {
      window.GLAutoresponderContacts.reload();
    }
  }

  async function send(action, key) {
    if (S.busy) return;
    S.busy = true; count();
    var r = null, msg = '';
    try {
      r = await API.post(B + '/contacts/bulk', { ids: ids(), action: action, key: key || '' });
    } catch (e) { r = null; msg = (e && e.message) ? e.message : ''; }
    S.busy = false;
    if (!r) { count(); err(msg || 'Die Aktion ist fehlgeschlagen.'); return; }
    ok((r.affected || 0) + ' Kontakte bearbeitet.');
    stop();
    reload();
  }

  function sheet(html) {
    var el = document.createElement('div');
    el.className = 'gl-arb-ov';
    el.innerHTML = '<div class="gl-arb-sheet">' + html + '</div>';
    el.addEventListener('click', function (e) { if (e.target === el) el.remove(); });
    document.body.appendChild(el);
    return el;
  }

  async function tagSheet() {
    var list = [];
    try {
      var r = await API.get(B + '/tags');
      list = (r && r.tags) ? r.tags : [];
    } catch (e) { list = []; }

    var opts = list.map(function (t) {
      return '<option value="' + esc(t.key) + '">' + esc(t.label || t.key) + '</option>';
    }).join('');

    var el = sheet(
      '<h3>Merkmal f\u00fcr ' + S.n + ' Kontakte</h3>' +
      '<p>Sequenzen werden dabei bewusst nicht gestartet \u2014 sonst l\u00f6st ein Klick ' +
      'hunderte Mails aus.</p>' +
      (opts ? '<select class="gl-arb-f" id="gl-arb-sel"><option value="">Vorhandenes Merkmal w\u00e4hlen\u2026</option>' +
        opts + '</select>' : '') +
      '<input class="gl-arb-f" id="gl-arb-new" maxlength="60" placeholder="\u2026 oder neues Merkmal eingeben">' +
      '<button class="gl-arb-go" id="gl-arb-set">Setzen</button>' +
      '<button class="gl-arb-a" id="gl-arb-unset" style="width:100%;margin-top:8px">Merkmal entfernen</button>'
    );

    function pick() {
      var s = el.querySelector('#gl-arb-sel');
      var n = el.querySelector('#gl-arb-new');
      return ((n && n.value.trim()) || (s && s.value) || '').trim();
    }

    el.querySelector('#gl-arb-set').onclick = function () {
      var k = pick();
      if (!k) { err('Bitte ein Merkmal w\u00e4hlen.'); return; }
      el.remove();
      send('tag', k);
    };
    el.querySelector('#gl-arb-unset').onclick = function () {
      var k = pick();
      if (!k) { err('Bitte ein Merkmal w\u00e4hlen.'); return; }
      el.remove();
      send('untag', k);
    };
  }

  function act(a) {
    if (!S.n) return;
    if (a === 'tag') { tagSheet(); return; }
    if (a === 'unsubscribe') {
      if (!confirm(S.n + ' Kontakte abmelden? Sie werden danach nicht mehr angeschrieben.')) return;
      send('unsubscribe');
      return;
    }
    if (a === 'delete') {
      if (!confirm(S.n + ' Kontakte endg\u00fcltig l\u00f6schen? Das l\u00e4sst sich nicht ' +
                   'r\u00fcckg\u00e4ngig machen.')) return;
      send('delete');
    }
  }

  // ── Export ─────────────────────────────────────────────────────

  async function exportCsv() {
    var f = (window.GLAutoresponderContacts && window.GLAutoresponderContacts.filters)
      ? window.GLAutoresponderContacts.filters() : {};
    var qs = '?' +
      (f.q ? 'q=' + encodeURIComponent(f.q) + '&' : '') +
      (f.status ? 'status=' + encodeURIComponent(f.status) + '&' : '') +
      (f.tag ? 'tag=' + encodeURIComponent(f.tag) + '&' : '') +
      (f.days ? 'days=' + f.days : '');

    ok('Export wird vorbereitet\u2026');
    var r = null;
    try { r = await API.get(B + '/contacts/export' + qs); } catch (e) { r = null; }
    if (!r || !r.csv) { err('Der Export ist fehlgeschlagen.'); return; }

    try {
      var blob = new Blob([r.csv], { type: 'text/csv;charset=utf-8;' });
      var url = URL.createObjectURL(blob);
      var a = document.createElement('a');
      a.href = url;
      a.download = r.filename || 'kontakte.csv';
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
    } catch (e) {
      err('Die Datei konnte nicht erzeugt werden.');
      return;
    }
    ok(r.count + ' Kontakte exportiert' + (r.truncated ? ' (gek\u00fcrzt)' : '') + '.');
  }

  // ── Menue in der Werkzeugleiste ────────────────────────────────

  function menu() {
    sheet(
      '<h3>Liste bearbeiten</h3>' +
      '<button class="gl-arb-go" id="gl-arb-m1">Kontakte ausw\u00e4hlen</button>' +
      '<button class="gl-arb-a" id="gl-arb-m2" style="width:100%;margin-top:8px">' +
      'Als CSV exportieren</button>'
    ).addEventListener('click', function (e) {
      var t = e.target, ov = this;
      if (!t || !t.closest) return;
      if (t.closest('#gl-arb-m1')) { ov.remove(); start(); }
      else if (t.closest('#gl-arb-m2')) { ov.remove(); exportCsv(); }
    });
  }

  function inject() {
    var tools = document.querySelector('.gl-arc-tools');
    if (!tools || document.getElementById('gl-arb-open')) return;
    styles();
    var b = document.createElement('button');
    b.id = 'gl-arb-open';
    b.type = 'button';
    b.className = 'gl-arb-btn';
    b.title = 'Liste bearbeiten';
    b.textContent = '\u22EF';
    b.onclick = menu;
    tools.appendChild(b);
  }

  // Nach jedem Nachladen die Markierungen wieder anlegen.
  document.addEventListener('gl-arc-loaded', function () { if (S.on) mark(); });

  setInterval(function () {
    inject();
    // Verlaesst der Nutzer die Kontaktliste, den Auswahlmodus beenden.
    if (S.on && !document.querySelector('.gl-arc-tools')) stop();
  }, 600);
  inject();
})();
