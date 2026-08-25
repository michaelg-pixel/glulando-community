/**
 * member-autoresponder-contacts.js v1.0 (25.08.2026)
 *
 * Bereich "Kontakte": Suche, Statusfilter, Tagfilter, Liste, Nachladen.
 * Aus member-autoresponder.js v1.0 herausgeloest, damit keine Datei zu
 * gross wird.
 *
 * Backend: GET /api/v1/member/autoresponder/contacts
 * Detail-Sheet: member-autoresponder-detail.js
 *
 * Mobil zuerst: Karten statt Tabelle, Filter als Chip-Leiste, kein
 * horizontales Scrollen ausser in der Chip-Leiste selbst.
 */
(function () {
  'use strict';

  var PAGE = 25;

  function G() { return window.GLAutoresponder || {}; }
  function esc(s) {
    var g = G();
    if (g.esc) return g.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  var LABEL = {
    pending: 'Offen', confirmed: 'Best\u00e4tigt', unsubscribed: 'Abgemeldet',
    bounced: 'Unzustellbar', complained: 'Beschwerde'
  };

  // Modul-State, bewusst nicht im Browser-Speicher.
  var S = { q: '', status: '', tag: '', offset: 0, total: 0 };

  function styles() {
    if (document.getElementById('gl-arc-styles')) return;
    var css =
      '.gl-arc-tools{display:flex;gap:7px;margin-bottom:10px}' +
      '.gl-arc-search{flex:1;min-width:0;padding:10px 12px;font-size:14px;border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--card-bg,#fff);color:var(--text,#1e293b);font-family:inherit}' +
      '.gl-arc-add{flex-shrink:0;background:#1E40AF;color:#fff;border:0;border-radius:9px;padding:0 15px;font-size:19px;cursor:pointer;font-family:inherit}' +
      '.gl-arc-chips{display:flex;gap:6px;overflow-x:auto;padding-bottom:9px;margin-bottom:4px;-webkit-overflow-scrolling:touch;scrollbar-width:none}' +
      '.gl-arc-chips::-webkit-scrollbar{display:none}' +
      '.gl-arc-chip{flex-shrink:0;padding:6px 13px;font-size:12.5px;border-radius:99px;border:1px solid var(--border,#e2e8f0);background:var(--card-bg,#fff);color:var(--text-muted,#64748b);cursor:pointer;white-space:nowrap;font-family:inherit}' +
      '.gl-arc-chip.on{background:#1E40AF;color:#fff;border-color:#1E40AF;font-weight:600}' +
      '.gl-arc-tagbar{display:flex;align-items:center;gap:8px;background:#eef2ff;color:#3730a3;border-radius:9px;padding:8px 12px;margin-bottom:9px;font-size:12.5px;font-weight:600}' +
      '.gl-arc-tagbar button{margin-left:auto;background:none;border:0;color:#3730a3;font-size:16px;cursor:pointer;font-family:inherit;line-height:1}' +
      '.gl-arc-row{display:flex;align-items:center;gap:11px;padding:12px 13px;background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:11px;margin-bottom:7px;cursor:pointer}' +
      '.gl-arc-row:active{background:#f8fafc}' +
      '.gl-arc-av{width:36px;height:36px;flex-shrink:0;border-radius:50%;background:#e0e7ff;color:#3730a3;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px;text-transform:uppercase}' +
      '.gl-arc-info{flex:1;min-width:0}' +
      '.gl-arc-mail{font-size:13.5px;font-weight:600;color:var(--text,#1e293b);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arc-sub{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arc-dot{width:9px;height:9px;border-radius:50%;flex-shrink:0}' +
      '.gl-arc-d-confirmed{background:#16a34a}.gl-arc-d-pending{background:#d97706}' +
      '.gl-arc-d-unsubscribed{background:#94a3b8}.gl-arc-d-bounced{background:#dc2626}' +
      '.gl-arc-d-complained{background:#dc2626}' +
      '.gl-arc-more{width:100%;padding:11px;margin-top:4px;font-size:13px;border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--card-bg,#fff);color:#1E40AF;font-weight:600;cursor:pointer;font-family:inherit}';
    var s = document.createElement('style');
    s.id = 'gl-arc-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function row(c) {
    var initial = esc((c.email || '?').charAt(0));
    var name = c.name ? esc(c.name) : '';
    var sub = (name ? name + ' \u00b7 ' : '') + (LABEL[c.status] || esc(c.status));
    return '<div class="gl-arc-row" data-id="' + c.id + '">' +
      '<div class="gl-arc-av">' + initial + '</div>' +
      '<div class="gl-arc-info"><div class="gl-arc-mail">' + esc(c.email) + '</div>' +
      '<div class="gl-arc-sub">' + sub + '</div></div>' +
      '<span class="gl-arc-dot gl-arc-d-' + esc(c.status) + '"></span></div>';
  }

  function chips() {
    var f = [['', 'Alle'], ['confirmed', 'Best\u00e4tigt'], ['pending', 'Offen'],
             ['unsubscribed', 'Abgemeldet'], ['bounced', 'Unzustellbar']];
    return '<div class="gl-arc-chips">' + f.map(function (x) {
      return '<button class="gl-arc-chip' + (S.status === x[0] ? ' on' : '') +
        '" data-st="' + x[0] + '">' + x[1] + '</button>';
    }).join('') + '</div>';
  }

  function tagBar() {
    if (!S.tag) return '';
    return '<div class="gl-arc-tagbar">Gefiltert nach: ' + esc(S.tag) +
      '<button id="gl-arc-tagx" type="button" title="Filter entfernen">\u00d7</button></div>';
  }

  async function load(append) {
    var box = document.getElementById('gl-arc-list');
    if (!box) return;
    if (!append) box.innerHTML = '<div class="skeleton" style="height:70px;border-radius:11px"></div>';

    var qs = '?limit=' + PAGE + '&offset=' + S.offset +
      (S.q ? '&q=' + encodeURIComponent(S.q) : '') +
      (S.status ? '&status=' + encodeURIComponent(S.status) : '') +
      (S.tag ? '&tag=' + encodeURIComponent(S.tag) : '');

    var r = null;
    try { r = await API.get('/member/autoresponder/contacts' + qs); } catch (e) { r = null; }
    if (!r) {
      box.innerHTML = '<div class="gl-ar-empty">Konnte die Kontakte nicht laden.</div>';
      return;
    }

    S.total = r.total || 0;
    var list = r.contacts || [];
    var html = list.map(row).join('');

    if (!append) {
      box.innerHTML = html || '<div class="gl-ar-empty">' +
        (S.q || S.status || S.tag
          ? 'Keine Kontakte f\u00fcr diesen Filter.'
          : 'Noch keine Kontakte.<br>Sie entstehen automatisch aus deinen Anmeldeformularen.') +
        '</div>';
    } else {
      var old = document.getElementById('gl-arc-more');
      if (old) old.remove();
      box.insertAdjacentHTML('beforeend', html);
    }

    var shown = S.offset + list.length;
    if (shown < S.total) {
      box.insertAdjacentHTML('beforeend',
        '<button class="gl-arc-more" id="gl-arc-more">Weitere laden (' +
        (S.total - shown) + ')</button>');
    }
  }

  function render(root) {
    if (!root) return;
    styles();
    var g = G();

    root.innerHTML =
      (g.head ? g.head('Kontakte') : '') +
      tagBar() +
      '<div class="gl-arc-tools">' +
        '<input class="gl-arc-search" id="gl-arc-q" placeholder="E-Mail oder Name suchen\u2026">' +
        '<button class="gl-arc-add" id="gl-arc-add" title="Kontakt hinzuf\u00fcgen">+</button>' +
      '</div>' +
      chips() +
      '<div id="gl-arc-list"></div>';

    var q = document.getElementById('gl-arc-q');
    if (q) {
      q.value = S.q;
      var timer = null;
      q.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
          S.q = q.value.trim(); S.offset = 0; load(false);
        }, 350);
      });
    }

    var add = document.getElementById('gl-arc-add');
    if (add) add.onclick = function () {
      if (window.GLAutoresponderDetail) {
        window.GLAutoresponderDetail.openNew(function () { S.offset = 0; load(false); });
      }
    };

    load(false);

    // Listener nur EINMAL je Element binden. render() wird beim Entfernen
    // des Tag-Filters erneut aufgerufen — ohne diese Sperre haette das
    // Element danach zwei Listener und jeder Klick wuerde doppelt feuern.
    if (root.dataset.glArcBound === '1') return;
    root.dataset.glArcBound = '1';

    root.addEventListener('click', function (e) {
      if (e.target.id === 'gl-arc-tagx') {
        S.tag = ''; S.offset = 0;
        render(root);
        return;
      }
      var chip = e.target.closest ? e.target.closest('.gl-arc-chip') : null;
      if (chip) {
        S.status = chip.getAttribute('data-st') || '';
        S.offset = 0;
        root.querySelectorAll('.gl-arc-chip').forEach(function (c) { c.classList.remove('on'); });
        chip.classList.add('on');
        load(false);
        return;
      }
      if (e.target.id === 'gl-arc-more') {
        S.offset += PAGE;
        load(true);
        return;
      }
      var r = e.target.closest ? e.target.closest('.gl-arc-row') : null;
      if (r && window.GLAutoresponderDetail) {
        window.GLAutoresponderDetail.open(parseInt(r.getAttribute('data-id'), 10), function () {
          S.offset = 0; load(false);
        });
      }
    });
  }

  /** Von der Startseite gesetzt, bevor dorthin navigiert wird. */
  function presetTag(key) {
    S.tag = key || '';
    S.q = '';
    S.status = '';
    S.offset = 0;
  }

  window.GLAutoresponderContacts = { render: render, presetTag: presetTag };
})();
