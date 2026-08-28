/**
 * member-autoresponder-seq-detail.js v2.1 (28.08.2026)
 *
 * v2.1: SPEICHERN BLEIBT AUF DER SEITE. Bisher sprang die Ansicht nach
 *       jedem Speichern zurueck in die Schrittliste. Wer zwei Saetze
 *       aendern und dazwischen sichern wollte, musste sich jedes Mal neu
 *       hineinklicken — und der Spam-Tacho fing von vorn an.
 *       Jetzt bleibt der Editor stehen; der Knopf meldet kurz
 *       "Gespeichert" und wird wieder benutzbar. Zurueck geht ueber
 *       "Zurueck" oder den Pfeil oben, also genau dann, wenn man es will.
 *       Dafuer merkt sich das Blatt den bearbeiteten Schritt: nach dem
 *       ersten Speichern eines NEUEN Schrittes wird dessen frische
 *       Kennung uebernommen. Ohne das haette der zweite Klick einen
 *       zweiten Schritt angelegt statt den ersten zu aendern.
 * v2.0: VOLLBILD-EBENE STATT POPUP. Die Schritte werden nicht mehr in
 *       einem Bottom-Sheet angelegt, sondern auf einer eigenen Flaeche
 *       mit Zurueck-Knopf oben links. Grund: im Sheet lagen Textfeld,
 *       Tastatur und Knopfleiste auf dem Telefon uebereinander — beim
 *       Schreiben einer Mail sah man zwei Zeilen Text. Die Ebene nutzt
 *       die volle Hoehe und hat einen klaren Rueckweg.
 *       Die Mail-Felder heissen jetzt sqp-subject / sqp-body_html /
 *       sqp-cta_url, damit member-ar-ai-mail.js sich anhaengen kann
 *       ("Neu schreiben"). Eigenes Praefix statt sq-*, weil der
 *       Sequenz-Knoten der Buehne diese Kennungen schon belegt.
 * v1.0: Bottom-Sheet.
 *
 * Wird von member-autoresponder-sequences.js ueber window.GLArSeqDetail
 * aufgerufen. Schnittstelle unveraendert: open(id, onChange).
 *
 * VERZOEGERUNG wird in Stunden gespeichert, aber in Stunden ODER Tagen
 * eingegeben. "nach 3 Tagen" ist die Denkweise beim Planen einer Serie.
 *
 * Kein MutationObserver.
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
      '.gl-arse-w{position:fixed;inset:0;z-index:10050;background:#F1F5F9;' +
        'display:flex;flex-direction:column;font-family:inherit}' +
      '.gl-arse-bar{display:flex;align-items:center;gap:9px;padding:10px 12px;background:#fff;' +
        'border-bottom:1px solid #e2e8f0;flex-shrink:0}' +
      '.gl-arse-bar b{flex:1;min-width:0;font-size:14.5px;color:#0f172a;overflow:hidden;' +
        'text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arse-b{border:1px solid #e2e8f0;background:#fff;color:#334155;border-radius:9px;' +
        'padding:9px 13px;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;' +
        'flex-shrink:0;line-height:1}' +
      '.gl-arse-b.pri{background:#0891B2;border-color:#0891B2;color:#fff}' +
      '.gl-arse-b.dan{color:#dc2626}' +
      '.gl-arse-b:disabled{opacity:.55;cursor:default}' +
      '.gl-arse-b2{flex:1;padding:12px;border-radius:9px;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;background:#fff;color:#64748b}' +
      '.gl-arse-b2.pri{background:#0891B2;color:#fff;border-color:#0891B2}' +
      '.gl-arse-b2.dan{color:#dc2626}' +
      '.gl-arse-b2:disabled{opacity:.55;cursor:default}' +
      '.gl-arse-sc{flex:1;overflow-y:auto;-webkit-overflow-scrolling:touch;padding:16px 14px 40px}' +
      '.gl-arse-col{max-width:620px;margin:0 auto}' +
      '.gl-arse-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:#94a3b8;margin:16px 0 7px}' +
      '.gl-arse-lbl:first-child{margin-top:0}' +
      '.gl-arse-step{display:flex;align-items:flex-start;gap:10px;padding:12px 13px;background:#fff;' +
        'border:1px solid #e2e8f0;border-radius:11px;margin-bottom:8px}' +
      '.gl-arse-num{flex-shrink:0;width:24px;height:24px;border-radius:50%;background:#ECFEFF;' +
        'color:#155E75;font-size:12px;font-weight:700;display:flex;align-items:center;' +
        'justify-content:center}' +
      '.gl-arse-si{flex:1;min-width:0;cursor:pointer}' +
      '.gl-arse-ss{font-size:13.5px;font-weight:600;color:#1e293b;overflow:hidden;' +
        'text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arse-sd{font-size:11.5px;color:#94a3b8;margin-top:3px}' +
      '.gl-arse-del{background:none;border:0;color:#dc2626;font-size:18px;line-height:1;' +
        'cursor:pointer;padding:2px 5px;font-family:inherit;flex-shrink:0}' +
      '.gl-arse-in,.gl-arse-sel,.gl-arse-ta{width:100%;box-sizing:border-box;padding:11px 12px;' +
        'font-size:14px;border:1px solid #e2e8f0;border-radius:9px;background:#fff;color:#1e293b;' +
        'font-family:inherit}' +
      '.gl-arse-ta{min-height:240px;resize:vertical;line-height:1.6}' +
      '.gl-arse-two{display:flex;gap:8px}.gl-arse-two>*{flex:1;min-width:0}' +
      '.gl-arse-row{display:flex;gap:8px;margin-top:18px}' +
      '.gl-arse-note{font-size:11.5px;color:#94a3b8;margin-top:9px;line-height:1.55}' +
      '@media(max-width:520px){.gl-arse-ta{min-height:190px}.gl-arse-bar{padding:9px 10px}' +
        '.gl-arse-b{padding:9px 11px;font-size:12.5px}}' +
      'body.gl-ar-dark .gl-arse-w{background:#0B1220}' +
      'body.gl-ar-dark .gl-arse-bar,body.gl-ar-dark .gl-arse-step{background:#111C33;' +
        'border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arse-bar b,body.gl-ar-dark .gl-arse-ss{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arse-b,body.gl-ar-dark .gl-arse-b2,body.gl-ar-dark .gl-arse-in,' +
        'body.gl-ar-dark .gl-arse-sel,body.gl-ar-dark .gl-arse-ta{background:#0B1220;' +
        'border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-arse-b.pri,body.gl-ar-dark .gl-arse-b2.pri{background:#0891B2;' +
        'border-color:#0891B2;color:#fff}';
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
        '<button type="button" class="gl-arse-b2 pri" id="gl-arse-add">+ Schritt</button>' +
      '</div>' +
      '<div class="gl-arse-row">' +
        '<button type="button" class="gl-arse-b2 dan" id="gl-arse-delseq">Sequenz l\u00f6schen</button>' +
      '</div>' +
      '<div class="gl-arse-note">Die Verz\u00f6gerung z\u00e4hlt jeweils ab dem ' +
        'vorherigen Schritt, beim ersten ab dem Einschreiben.</div>';
  }

  /**
   * Die Kennungen sqp-subject / sqp-body_html / sqp-cta_url sind die
   * Anbindung fuer member-ar-ai-mail.js ("Neu schreiben") und die
   * Spam-Pruefung. Nicht umbenennen.
   */
  function editor(s) {
    s = s || {};
    var h = parseInt(s.delay_hours, 10);
    if (isNaN(h)) h = 24;
    var days = (h > 0 && h % 24 === 0);
    var val = days ? h / 24 : h;
    return '<div class="gl-arse-lbl">Verz\u00f6gerung</div>' +
      '<div class="gl-arse-two">' +
        '<input class="gl-arse-in" id="sqp-delay" type="number" min="0" max="365" value="' + val + '">' +
        '<select class="gl-arse-sel" id="sqp-unit">' +
          '<option value="h"' + (days ? '' : ' selected') + '>Stunden</option>' +
          '<option value="d"' + (days ? ' selected' : '') + '>Tage</option>' +
        '</select>' +
      '</div>' +
      '<div class="gl-arse-lbl">Betreff</div>' +
      '<input class="gl-arse-in" id="sqp-subject" maxlength="200" value="' + esc(s.subject || '') + '">' +
      '<div class="gl-arse-lbl">Text</div>' +
      '<textarea class="gl-arse-ta" id="sqp-body_html">' + esc(s.body_html || '') + '</textarea>' +
      '<div class="gl-arse-note">{name} wird durch den Vornamen ersetzt. ' +
        'Einfacher HTML-Text ist erlaubt.</div>' +
      '<div class="gl-arse-lbl">Button (optional)</div>' +
      '<div class="gl-arse-two">' +
        '<input class="gl-arse-in" id="sqp-cta_url" placeholder="https://\u2026" value="' +
          esc(s.cta_url || '') + '">' +
        '<input class="gl-arse-in" id="sqp-cta_text" maxlength="100" placeholder="Beschriftung" value="' +
          esc(s.cta_text || '') + '">' +
      '</div>' +
      '<div class="gl-arse-row">' +
        '<button type="button" class="gl-arse-b2" id="gl-arse-back">Zur\u00fcck</button>' +
        '<button type="button" class="gl-arse-b2 pri" id="gl-arse-save">Speichern</button>' +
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

    var w = document.createElement('div');
    w.className = 'gl-arse-w';
    w.innerHTML = '<div class="gl-arse-bar">' +
        '<button class="gl-arse-b" type="button" id="gl-arse-nav">\u2190 Zur\u00fcck</button>' +
        '<b>' + esc(seq.name) + '</b></div>' +
      '<div class="gl-arse-sc"><div class="gl-arse-col" id="gl-arse-body"></div></div>';
    document.body.appendChild(w);

    var changed = false;
    var mode = 'list';
    var editing = null;   // offener Schritt, null = noch nicht angelegt
    var body = w.querySelector('#gl-arse-body');
    var nav = w.querySelector('#gl-arse-nav');
    var sc = w.querySelector('.gl-arse-sc');

    function close() {
      w.remove();
      if (changed && onChange) onChange();
    }

    // Der Knopf oben fuehrt immer eine Ebene zurueck: aus dem Mail-Blatt
    // in die Schrittliste, aus der Liste heraus zur Sequenzuebersicht.
    nav.onclick = function () {
      if (mode === 'edit') { showOverview(); return; }
      close();
    };

    function showOverview() {
      mode = 'list';
      editing = null;
      body.innerHTML = overview(seq);
      if (sc) sc.scrollTop = 0;
      body.querySelector('#gl-arse-add').onclick = function () { showEditor(null); };
      body.querySelector('#gl-arse-delseq').onclick = delSeq;
    }

    function showEditor(step) {
      mode = 'edit';
      editing = step || null;
      body.innerHTML = editor(step);
      if (sc) sc.scrollTop = 0;
      body.querySelector('#gl-arse-back').onclick = showOverview;
      body.querySelector('#gl-arse-save').onclick = function () { saveStep(); };
    }

    /**
     * Den gespeicherten Schritt in der frischen Liste wiederfinden. Ein
     * neuer hat noch keine Kennung — dann ist es der mit der hoechsten,
     * denn die Datenbank vergibt aufsteigend.
     */
    function pick(list, prev) {
      list = list || [];
      var i;
      if (prev && prev.id) {
        for (i = 0; i < list.length; i++) {
          if (String(list[i].id) === String(prev.id)) return list[i];
        }
        return prev;
      }
      var best = null;
      for (i = 0; i < list.length; i++) {
        if (!best || (+list[i].id) > (+best.id)) best = list[i];
      }
      return best;
    }

    async function saveStep() {
      var btn = body.querySelector('#gl-arse-save');
      var num = parseInt(body.querySelector('#sqp-delay').value, 10);
      if (isNaN(num) || num < 0) num = 0;
      var unit = body.querySelector('#sqp-unit').value;
      var hours = unit === 'd' ? num * 24 : num;
      if (hours > 8760) hours = 8760;

      var subject = (body.querySelector('#sqp-subject').value || '').trim();
      var text = (body.querySelector('#sqp-body_html').value || '').trim();
      if (!subject || !text) { err('Betreff und Text werden ben\u00f6tigt'); return; }

      btn.disabled = true;
      btn.textContent = 'Wird gespeichert\u2026';
      var res = null;
      try {
        res = await API.post('/member/autoresponder/sequences/' + id + '/steps', {
          id: editing && editing.id ? editing.id : 0,
          delay_hours: hours,
          subject: subject,
          body_html: text,
          cta_url: (body.querySelector('#sqp-cta_url').value || '').trim(),
          cta_text: (body.querySelector('#sqp-cta_text').value || '').trim()
        });
      } catch (e) { res = null; }

      // Das Blatt kann zwischenzeitlich gewechselt haben.
      btn = body.querySelector('#gl-arse-save');
      if (!res) {
        if (btn) { btn.disabled = false; btn.textContent = 'Speichern'; }
        err('Schritt konnte nicht gespeichert werden');
        return;
      }
      if (res.sequence) {
        seq = res.sequence;
        // Ab jetzt hat auch ein neuer Schritt eine Kennung — der naechste
        // Klick aendert ihn, statt einen zweiten anzulegen.
        editing = pick(seq.steps_list, editing);
      }
      changed = true;
      ok('Schritt gespeichert');

      // BEWUSST KEIN RUECKSPRUNG: Text und Spam-Tacho bleiben stehen,
      // damit man weiterschreiben kann. Zurueck geht ueber den Knopf.
      if (btn) {
        btn.textContent = 'Gespeichert';
        setTimeout(function () {
          var b = body.querySelector('#gl-arse-save');
          if (b && mode === 'edit') { b.disabled = false; b.textContent = 'Speichern'; }
        }, 1200);
      }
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
