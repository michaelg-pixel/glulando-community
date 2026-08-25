/**
 * member-autoresponder-seq-detail.js v1.0 (25.08.2026)
 *
 * Detail-Sheet einer Sequenz: Schritte anlegen, aendern, entfernen.
 * Wird von member-autoresponder-sequences.js ueber window.GLArSeqDetail
 * aufgerufen. Getrennte Datei, damit beide klein bleiben.
 *
 * Bottom-Sheet wie beim Kontaktdetail — der untere Bildschirmrand ist auf
 * dem Telefon mit dem Daumen erreichbar, die Mitte nicht.
 *
 * VERZOEGERUNG wird in Stunden gespeichert, aber in Stunden ODER Tagen
 * eingegeben. "nach 3 Tagen" ist die Denkweise beim Planen einer Serie,
 * "nach 72 Stunden" muesste man erst umrechnen.
 *
 * Die Liste dahinter wird erst beim Schliessen neu aufgebaut — ein Neuaufbau
 * unter dem offenen Sheet wuerde den Blick verlieren.
 */
(function () {
  'use strict';

  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };
  var ok = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  function styles() {
    if (document.getElementById('gl-arse-styles')) return;
    var css =
      '.gl-arse-bg{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:10050;' +
        'display:flex;align-items:flex-end;justify-content:center}' +
      '.gl-arse{background:var(--card-bg,#fff);width:100%;max-width:560px;border-radius:18px 18px 0 0;' +
        'max-height:90vh;overflow-y:auto;animation:glArseUp .2s ease}' +
      '@keyframes glArseUp{from{transform:translateY(24px);opacity:.6}to{transform:none;opacity:1}}' +
      '.gl-arse-h{display:flex;align-items:center;justify-content:space-between;gap:8px;' +
        'padding:16px 18px 10px;position:sticky;top:0;background:var(--card-bg,#fff);z-index:2}' +
      '.gl-arse-h b{font-size:15px;color:var(--text,#1e293b);overflow:hidden;' +
        'text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arse-x{background:none;border:0;font-size:22px;line-height:1;cursor:pointer;' +
        'color:var(--text-muted,#94a3b8);padding:0 4px;font-family:inherit}' +
      '.gl-arse-b{padding:0 18px 26px}' +
      '.gl-arse-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:var(--text-muted,#94a3b8);margin:16px 0 7px}' +
      '.gl-arse-step{display:flex;align-items:flex-start;gap:10px;padding:11px 12px;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:10px;margin-bottom:8px}' +
      '.gl-arse-num{flex-shrink:0;width:24px;height:24px;border-radius:50%;background:#ECFEFF;' +
        'color:#155E75;font-size:12px;font-weight:700;display:flex;align-items:center;' +
        'justify-content:center}' +
      '.gl-arse-si{flex:1;min-width:0;cursor:pointer}' +
      '.gl-arse-ss{font-size:13.5px;font-weight:600;color:var(--text,#1e293b);' +
        'overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arse-sd{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:3px}' +
      '.gl-arse-del{background:none;border:0;color:#dc2626;font-size:17px;line-height:1;' +
        'cursor:pointer;padding:2px 4px;font-family:inherit;flex-shrink:0}' +
      '.gl-arse-in,.gl-arse-sel,.gl-arse-ta{width:100%;box-sizing:border-box;padding:10px 12px;' +
        'font-size:14px;border:1px solid var(--border,#e2e8f0);border-radius:9px;' +
        'background:var(--card-bg,#fff);color:var(--text,#1e293b);font-family:inherit}' +
      '.gl-arse-ta{min-height:130px;resize:vertical;line-height:1.6}' +
      '.gl-arse-two{display:flex;gap:8px}.gl-arse-two>*{flex:1;min-width:0}' +
      '.gl-arse-row{display:flex;gap:8px;margin-top:16px}' +
      '.gl-arse-row button{flex:1;padding:12px;border-radius:9px;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;border:1px solid var(--border,#e2e8f0);' +
        'background:var(--card-bg,#fff);color:var(--text-muted,#64748b)}' +
      '.gl-arse-row button.pri{background:#0891B2;color:#fff;border-color:#0891B2}' +
      '.gl-arse-row button.dan{color:#dc2626}' +
      '.gl-arse-row button:disabled{opacity:.55;cursor:default}' +
      '.gl-arse-note{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:9px;line-height:1.55}' +
      'body.gl-ar-dark .gl-arse{background:#111C33}' +
      'body.gl-ar-dark .gl-arse-h{background:#111C33}' +
      'body.gl-ar-dark .gl-arse-h b,body.gl-ar-dark .gl-arse-ss{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arse-step{border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arse-in,body.gl-ar-dark .gl-arse-sel,body.gl-ar-dark .gl-arse-ta{' +
        'background:#0B1220;color:#e2e8f0;border-color:#1e2d4d}';
    var s = document.createElement('style');
    s.id = 'gl-arse-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Stunden lesbar machen. 0 = sofort beim Einschreiben. */
  function delayText(h) {
    h = parseInt(h, 10) || 0;
    if (h <= 0) return 'sofort';
    if (h % 24 === 0) { var d = h / 24; return 'nach ' + d + (d === 1 ? ' Tag' : ' Tagen'); }
    return 'nach ' + h + (h === 1 ? ' Stunde' : ' Stunden');
  }

  function stepRow(s) {
    return '<div class="gl-arse-step">' +
      '<span class="gl-arse-num">' + s.step_number + '</span>' +
      '<div class="gl-arse-si" data-edit="' + s.id + '">' +
        '<div class="gl-arse-ss">' + esc(s.subject) + '</div>' +
        '<div class="gl-arse-sd">' + esc(delayText(s.delay_hours)) + '</div>' +
      '</div>' +
      '<button class="gl-arse-del" type="button" data-dels="' + s.id + '" ' +
        'aria-label="Schritt entfernen">\u00d7</button>' +
    '</div>';
  }

  function overview(seq) {
    var steps = seq.steps_list || [];
    return '<div class="gl-arse-lbl">Schritte</div>' +
      (steps.length
        ? steps.map(stepRow).join('')
        : '<div class="gl-arse-note">Noch kein Schritt. Eine Sequenz ohne Schritt ' +
          'kann nicht starten.</div>') +
      '<div class="gl-arse-row">' +
        '<button type="button" class="pri" id="gl-arse-add">+ Schritt</button>' +
      '</div>' +
      '<div class="gl-arse-row">' +
        '<button type="button" class="dan" id="gl-arse-delseq">Sequenz l\u00f6schen</button>' +
      '</div>' +
      '<div class="gl-arse-note">Die Verz\u00f6gerung z\u00e4hlt jeweils ab dem ' +
        'vorherigen Schritt, beim ersten ab dem Einschreiben.</div>';
  }

  function editor(s) {
    s = s || {};
    var h = parseInt(s.delay_hours, 10);
    if (isNaN(h)) h = 24;
    var days = (h > 0 && h % 24 === 0);
    var val = days ? h / 24 : h;
    return '<div class="gl-arse-lbl">Verz\u00f6gerung</div>' +
      '<div class="gl-arse-two">' +
        '<input class="gl-arse-in" id="gl-arse-dv" type="number" min="0" max="365" value="' + val + '">' +
        '<select class="gl-arse-sel" id="gl-arse-du">' +
          '<option value="h"' + (days ? '' : ' selected') + '>Stunden</option>' +
          '<option value="d"' + (days ? ' selected' : '') + '>Tage</option>' +
        '</select>' +
      '</div>' +
      '<div class="gl-arse-lbl">Betreff</div>' +
      '<input class="gl-arse-in" id="gl-arse-su" maxlength="200" value="' + esc(s.subject || '') + '">' +
      '<div class="gl-arse-lbl">Text</div>' +
      '<textarea class="gl-arse-ta" id="gl-arse-bo">' + esc(s.body_html || '') + '</textarea>' +
      '<div class="gl-arse-note">{name} wird durch den Vornamen ersetzt. ' +
        'Einfacher HTML-Text ist erlaubt.</div>' +
      '<div class="gl-arse-lbl">Button (optional)</div>' +
      '<div class="gl-arse-two">' +
        '<input class="gl-arse-in" id="gl-arse-cu" placeholder="https://\u2026" value="' +
          esc(s.cta_url || '') + '">' +
        '<input class="gl-arse-in" id="gl-arse-ct" maxlength="100" placeholder="Beschriftung" value="' +
          esc(s.cta_text || '') + '">' +
      '</div>' +
      '<div class="gl-arse-row">' +
        '<button type="button" id="gl-arse-back">Zur\u00fcck</button>' +
        '<button type="button" class="pri" id="gl-arse-save">Speichern</button>' +
      '</div>';
  }

  async function open(id, onChange) {
    if (!id) return;
    styles();

    var seq = null;
    try {
      var r = await API.get('/member/autoresponder/sequences/' + id);
      seq = r && r.sequence;
    } catch (e) { seq = null; }
    if (!seq) { err('Sequenz nicht gefunden'); return; }

    var bg = document.createElement('div');
    bg.className = 'gl-arse-bg';
    bg.innerHTML = '<div class="gl-arse"><div class="gl-arse-h"><b>' + esc(seq.name) +
      '</b><button class="gl-arse-x" type="button">\u00d7</button></div>' +
      '<div class="gl-arse-b" id="gl-arse-body"></div></div>';
    document.body.appendChild(bg);

    var changed = false;
    var body = bg.querySelector('#gl-arse-body');

    function close() {
      bg.remove();
      if (changed && onChange) onChange();
    }

    bg.addEventListener('click', function (e) {
      if (e.target === bg || e.target.classList.contains('gl-arse-x')) close();
    });

    function showOverview() {
      body.innerHTML = overview(seq);
      body.querySelector('#gl-arse-add').onclick = function () { showEditor(null); };
      body.querySelector('#gl-arse-delseq').onclick = delSeq;
    }

    function showEditor(step) {
      body.innerHTML = editor(step);
      body.querySelector('#gl-arse-back').onclick = showOverview;
      body.querySelector('#gl-arse-save').onclick = function () { saveStep(step); };
    }

    async function saveStep(step) {
      var btn = body.querySelector('#gl-arse-save');
      var num = parseInt(body.querySelector('#gl-arse-dv').value, 10);
      if (isNaN(num) || num < 0) num = 0;
      var unit = body.querySelector('#gl-arse-du').value;
      var hours = unit === 'd' ? num * 24 : num;
      if (hours > 8760) hours = 8760;

      var subject = (body.querySelector('#gl-arse-su').value || '').trim();
      var text = (body.querySelector('#gl-arse-bo').value || '').trim();
      if (!subject || !text) { err('Betreff und Text werden ben\u00f6tigt'); return; }

      btn.disabled = true;
      btn.textContent = 'Wird gespeichert\u2026';
      var res = null;
      try {
        res = await API.post('/member/autoresponder/sequences/' + id + '/steps', {
          id: step ? step.id : 0,
          delay_hours: hours,
          subject: subject,
          body_html: text,
          cta_url: (body.querySelector('#gl-arse-cu').value || '').trim(),
          cta_text: (body.querySelector('#gl-arse-ct').value || '').trim()
        });
      } catch (e) { res = null; }

      if (!res) {
        btn.disabled = false;
        btn.textContent = 'Speichern';
        err('Schritt konnte nicht gespeichert werden');
        return;
      }
      if (res.sequence) seq = res.sequence;
      changed = true;
      ok('Schritt gespeichert');
      showOverview();
    }

    async function delStep(stepId) {
      if (!confirm('Diesen Schritt entfernen?')) return;
      var res = null;
      try {
        res = await API.del('/member/autoresponder/sequences/' + id + '/steps/' + stepId);
      } catch (e) { res = null; }
      if (!res) { err('Schritt nicht entfernt'); return; }
      if (res.sequence) seq = res.sequence;
      changed = true;
      ok('Schritt entfernt');
      showOverview();
    }

    async function delSeq() {
      if (!confirm('Sequenz mit allen Schritten und Einschreibungen l\u00f6schen?')) return;
      var res = null;
      try { res = await API.del('/member/autoresponder/sequences/' + id); } catch (e) { res = null; }
      if (!res) { err('Sequenz nicht gel\u00f6scht'); return; }
      changed = true;
      ok('Sequenz gel\u00f6scht');
      close();
    }

    body.addEventListener('click', function (e) {
      var d = e.target.closest ? e.target.closest('[data-dels]') : null;
      if (d) { delStep(d.getAttribute('data-dels')); return; }
      var ed = e.target.closest ? e.target.closest('[data-edit]') : null;
      if (!ed) return;
      var sid = String(ed.getAttribute('data-edit'));
      var list = seq.steps_list || [];
      for (var i = 0; i < list.length; i++) {
        if (String(list[i].id) === sid) { showEditor(list[i]); return; }
      }
    });

    showOverview();
  }

  window.GLArSeqDetail = { open: open };
})();
