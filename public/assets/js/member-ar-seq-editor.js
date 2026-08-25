/**
 * member-ar-seq-editor.js v1.0 (25.08.2026)
 *
 * Bearbeitet das Element "E-Mail-Sequenz" (Knotentyp `sequence`): mehrere
 * Mails mit Abstaenden in EINEM Kasten, statt einer langen Kette aus
 * Mail/Warten/Mail auf der Buehne.
 *
 * WARUM LISTE STATT ZWEITER BUEHNE: innerhalb einer Sequenz wird nicht
 * verzweigt — der Ablauf ist immer eine Reihe. Eine Liste mit Hoch/Runter
 * ist mit dem Daumen treffsicher, eine zweite Zoom-Flaeche waere es nicht.
 *
 * ABSTAND GILT ZUR VORHERIGEN MAIL. 0 = sofort beim Eintritt.
 * Feldnamen entsprechen exakt AutoresponderFlowSchema::cleanConfig().
 *
 * ADDITIV: haengt sich vor GLArNodeEditor.open und vor GLArCanvas.render.
 * Muss in scripts.json NACH beiden stehen. Kein MutationObserver.
 */
(function () {
  'use strict';

  var MAX = 20;   // AutoresponderFlowSchema::MAX_SEQ_STEPS
  var UNITS = { minutes: 'Minuten', hours: 'Stunden', days: 'Tage' };

  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };
  var warn = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  function styles() {
    if (document.getElementById('gl-arsq-styles')) return;
    var css =
      '.gl-arsq-bg{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:10075;display:flex;align-items:center;justify-content:center;padding:20px 16px}' +
      '.gl-arsq{background:#fff;width:100%;max-width:600px;border-radius:16px;max-height:84vh;overflow-y:auto;box-shadow:0 18px 50px rgba(15,23,42,.28)}' +
      '.gl-arsq-h{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:15px 18px 9px;position:sticky;top:0;background:#fff;z-index:2}' +
      '.gl-arsq-h b{font-size:15px;color:#0f172a}' +
      '.gl-arsq-x{background:none;border:0;font-size:22px;line-height:1;cursor:pointer;color:#94a3b8;padding:0 4px;font-family:inherit}' +
      '.gl-arsq-b{padding:0 18px 22px}' +
      '.gl-arsq-s{border:1px solid #e2e8f0;border-radius:11px;margin-bottom:8px;overflow:hidden}' +
      '.gl-arsq-s.warn{border-color:#f59e0b}' +
      '.gl-arsq-top{display:flex;align-items:center;gap:8px;padding:10px 11px;cursor:pointer}' +
      '.gl-arsq-num{width:22px;height:22px;border-radius:50%;background:#ECFEFF;color:#155E75;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0}' +
      '.gl-arsq-txt{flex:1;min-width:0}' +
      '.gl-arsq-txt b{display:block;font-size:13px;color:#0f172a;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arsq-txt span{display:block;font-size:11px;color:#94a3b8;margin-top:2px}' +
      '.gl-arsq-ic{border:0;background:none;font-size:15px;line-height:1;cursor:pointer;color:#94a3b8;padding:4px;font-family:inherit;flex-shrink:0}' +
      '.gl-arsq-ic:disabled{opacity:.25;cursor:default}' +
      '.gl-arsq-f{padding:2px 11px 12px;border-top:1px solid #f1f5f9}' +
      '.gl-arsq-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;margin:12px 0 6px}' +
      '.gl-arsq-in,.gl-arsq-sel,.gl-arsq-ta{width:100%;box-sizing:border-box;padding:10px 12px;font-size:14px;border:1px solid #e2e8f0;border-radius:9px;background:#fff;color:#1e293b;font-family:inherit}' +
      '.gl-arsq-ta{min-height:120px;resize:vertical;line-height:1.6}' +
      '.gl-arsq-two{display:flex;gap:8px}.gl-arsq-two>*{flex:1;min-width:0}' +
      '.gl-arsq-row{display:flex;gap:8px;margin-top:14px}' +
      '.gl-arsq-row button{flex:1;padding:12px;border-radius:9px;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;background:#fff;color:#64748b}' +
      '.gl-arsq-row button.pri{background:#0891B2;color:#fff;border-color:#0891B2}' +
      '.gl-arsq-row button.dan{color:#dc2626}' +
      '.gl-arsq-note{font-size:11.5px;color:#94a3b8;margin-top:9px;line-height:1.55}' +
      '@media(max-width:760px){.gl-arsq-bg{align-items:flex-end;padding:0}.gl-arsq{border-radius:18px 18px 0 0;max-height:88vh}}' +
      'body.gl-ar-dark .gl-arsq,body.gl-ar-dark .gl-arsq-h{background:#111C33}' +
      'body.gl-ar-dark .gl-arsq-h b,body.gl-ar-dark .gl-arsq-txt b{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arsq-s,body.gl-ar-dark .gl-arsq-f{border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arsq-in,body.gl-ar-dark .gl-arsq-sel,body.gl-ar-dark .gl-arsq-ta,body.gl-ar-dark .gl-arsq-row button{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-arsq-row button.pri{background:#0891B2;border-color:#0891B2;color:#fff}';
    var s = document.createElement('style');
    s.id = 'gl-arsq-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function delayLabel(s) {
    var a = +s.delay_amount || 0;
    if (a <= 0) return 'sofort';
    return 'nach ' + a + ' ' + (UNITS[s.delay_unit] || 'Tage');
  }

  function form(s) {
    var u = s.delay_unit || 'days';
    return '<div class="gl-arsq-f">' +
      '<div class="gl-arsq-lbl">Abstand zur vorherigen Mail</div>' +
      '<div class="gl-arsq-two"><input class="gl-arsq-in" id="sq-delay_amount" type="number" min="0" max="365" ' +
          'value="' + (+s.delay_amount || 0) + '"><select class="gl-arsq-sel" id="sq-delay_unit">' +
          ['minutes', 'hours', 'days'].map(function (k) {
            return '<option value="' + k + '"' + (u === k ? ' selected' : '') + '>' +
              UNITS[k] + '</option>';
          }).join('') +
        '</select></div>' +
      '<div class="gl-arsq-lbl">Betreff</div>' +
      '<input class="gl-arsq-in" id="sq-subject" maxlength="200" value="' +
        esc(s.subject || '') + '">' +
      '<div class="gl-arsq-lbl">Text</div>' +
      '<textarea class="gl-arsq-ta" id="sq-body_html">' + esc(s.body_html || '') + '</textarea>' +
      '<div class="gl-arsq-lbl">Button (optional)</div>' +
      '<div class="gl-arsq-two"><input class="gl-arsq-in" id="sq-cta_url" placeholder="https://\u2026" value="' +
          esc(s.cta_url || '') + '"><input class="gl-arsq-in" id="sq-cta_text" maxlength="100" placeholder="Beschriftung" ' +
          'value="' + esc(s.cta_text || '') + '">' +
      '</div>' +
      '<div class="gl-arsq-note">{name} wird durch den Vornamen ersetzt.</div></div>';
  }

  function list(st) {
    if (!st.steps.length) {
      return '<div class="gl-arsq-note">Noch keine Mail. Die erste Mail geht raus, sobald der Kontakt die Sequenz betritt.</div>';
    }
    return st.steps.map(function (s, i) {
      var bad = !String(s.subject || '').trim() || !String(s.body_html || '').trim();
      return '<div class="gl-arsq-s' + (bad ? ' warn' : '') + '"><div class="gl-arsq-top" data-act="edit" data-i="' + i + '">' +
          '<span class="gl-arsq-num">' + (i + 1) + '</span>' +
          '<span class="gl-arsq-txt"><b>' + esc(s.subject || 'Betreff fehlt') + '</b>' +
            '<span>' + delayLabel(s) + '</span></span>' +
          '<button class="gl-arsq-ic" type="button" data-act="up" data-i="' + i + '"' +
            (i === 0 ? ' disabled' : '') + ' aria-label="Nach oben">\u25b2</button>' +
          '<button class="gl-arsq-ic" type="button" data-act="down" data-i="' + i + '"' +
            (i === st.steps.length - 1 ? ' disabled' : '') + ' aria-label="Nach unten">\u25bc</button>' +
          '<button class="gl-arsq-ic" type="button" data-act="del" data-i="' + i + '" ' +
            'aria-label="Mail entfernen">\u00d7</button></div>' + (st.open === i ? form(s) : '') + '</div>';
    }).join('');
  }

  /** Felder der offenen Mail in den Zustand uebernehmen, bevor neu gezeichnet wird. */
  function harvest(bg, st) {
    if (st.open < 0 || !st.steps[st.open]) return;
    var s = st.steps[st.open];
    ['subject', 'body_html', 'cta_url', 'cta_text'].forEach(function (k) {
      var el = bg.querySelector('#sq-' + k);
      if (el) s[k] = String(el.value).trim();
    });
    var a = bg.querySelector('#sq-delay_amount');
    if (a) s.delay_amount = Math.max(0, Math.min(365, parseInt(a.value, 10) || 0));
    var u = bg.querySelector('#sq-delay_unit');
    if (u && UNITS[u.value]) s.delay_unit = u.value;
  }

  function paint(bg, st) {
    var box = bg.querySelector('#sq-list');
    if (box) box.innerHTML = list(st);
  }

  function openSeq(S, key) {
    styles();
    var n = S.node(key);
    if (!n) return;

    // Eigene Kopie: Abbrechen darf den Knoten nicht schon veraendert haben.
    var raw = (n.config && Array.isArray(n.config.steps)) ? n.config.steps : [];
    var st = {
      open: -1,
      steps: raw.map(function (s) {
        return {
          subject: s.subject || '', body_html: s.body_html || '',
          cta_url: s.cta_url || '', cta_text: s.cta_text || '',
          delay_amount: +s.delay_amount || 0, delay_unit: s.delay_unit || 'days'
        };
      })
    };

    var bg = document.createElement('div');
    bg.className = 'gl-arsq-bg';
    bg.innerHTML = '<div class="gl-arsq"><div class="gl-arsq-h"><b>E-Mail-Sequenz</b>' +
      '<button class="gl-arsq-x" type="button" data-act="x">\u00d7</button></div>' +
      '<div class="gl-arsq-b"><div id="sq-list"></div>' +
      '<div class="gl-arsq-row"><button type="button" data-act="add">+ Mail hinzuf\u00fcgen</button></div>' +
      '<div class="gl-arsq-row"><button type="button" data-act="x">Abbrechen</button><button type="button" class="pri" data-act="ok">\u00dcbernehmen</button></div>' +
      '<div class="gl-arsq-row"><button type="button" class="dan" data-act="delnode">Sequenz l\u00f6schen</button></div>' +
      '<div class="gl-arsq-note">Der Abstand gilt jeweils zur vorherigen Mail. Verzweigt wird ausserhalb der Sequenz \u2014 mit Bedingung oder Split.</div>' +
      '</div></div>';
    document.body.appendChild(bg);
    paint(bg, st);

    bg.addEventListener('click', function (e) {
      if (e.target === bg) { bg.remove(); return; }
      var b = e.target.closest ? e.target.closest('[data-act]') : null;
      if (!b) return;
      var act = b.getAttribute('data-act');
      var i = parseInt(b.getAttribute('data-i'), 10);

      if (act === 'x') { bg.remove(); return; }

      if (act === 'edit') {
        harvest(bg, st);
        st.open = (st.open === i) ? -1 : i;
        paint(bg, st);
        return;
      }
      if (act === 'up' || act === 'down') {
        harvest(bg, st);
        var j = act === 'up' ? i - 1 : i + 1;
        if (j < 0 || j >= st.steps.length) return;
        var tmp = st.steps[i]; st.steps[i] = st.steps[j]; st.steps[j] = tmp;
        // Die offene Mail wandert mit, sonst klappt ploetzlich eine andere auf.
        if (st.open === i) st.open = j; else if (st.open === j) st.open = i;
        paint(bg, st);
        return;
      }
      if (act === 'del') {
        harvest(bg, st);
        if (!confirm('Diese Mail aus der Sequenz entfernen?')) return;
        st.steps.splice(i, 1);
        if (st.open === i) st.open = -1;
        else if (st.open > i) st.open--;
        paint(bg, st);
        return;
      }
      if (act === 'add') {
        harvest(bg, st);
        if (st.steps.length >= MAX) { warn('Mehr als ' + MAX + ' Mails sind nicht m\u00f6glich'); return; }
        // Erste Mail sofort, jede weitere standardmaessig einen Tag spaeter.
        st.steps.push({
          subject: '', body_html: '', cta_url: '', cta_text: '',
          delay_amount: st.steps.length === 0 ? 0 : 1, delay_unit: 'days'
        });
        st.open = st.steps.length - 1;
        paint(bg, st);
        var f = bg.querySelector('#sq-subject');
        if (f) f.focus();
        return;
      }
      if (act === 'delnode') {
        if (!confirm('Element wirklich entfernen?')) return;
        bg.remove();
        S.removeNode(key);
        return;
      }
      if (act === 'ok') {
        harvest(bg, st);
        // Leere Mails wuerde das Backend ohnehin verwerfen — hier schon raus,
        // damit der Kasten nicht mehr Mails anzeigt, als gespeichert werden.
        var keep = st.steps.filter(function (s) {
          return String(s.subject).trim() !== '' || String(s.body_html).trim() !== '';
        });
        var luecke = keep.some(function (s) {
          return !String(s.subject).trim() || !String(s.body_html).trim();
        });
        n.config = { steps: keep };
        S.markDirty();
        bg.remove();
        S.draw();
        if (luecke) warn('Eine Mail hat noch keinen Betreff oder Text');
      }
    });
  }

  // ── Kasten auf der Buehne beschriften: "3 Mails, letzte nach 5 Tagen" ──
  function label(host, S) {
    (S.nodes || []).forEach(function (n) {
      if (n.type !== 'sequence') return;
      var el = host.querySelector('.gl-arcv-n[data-k="' + n.key + '"] .gl-arcv-s');
      if (!el) return;
      var steps = (n.config && n.config.steps) || [];
      if (!steps.length) { el.textContent = 'Noch keine Mail'; return; }
      var last = steps[steps.length - 1];
      el.textContent = steps.length + (steps.length === 1 ? ' Mail' : ' Mails') +
        (steps.length > 1 ? ' \u00b7 letzte ' + delayLabel(last) : '');
    });
  }

  // ── Anbindung. Wiederholversuch, weil die Ladereihenfolge der Dateien
  //    nicht garantiert ist — wie in member-ar-ext.js. Kein Observer.
  function wrapEditor() {
    var E = window.GLArNodeEditor;
    if (!E || E._sqPatched) return !!E;
    var orig = E.open;
    if (typeof orig !== 'function') return false;
    E.open = function (S, key) {
      var n = (S && S.node) ? S.node(key) : null;
      if (n && n.type === 'sequence') return openSeq(S, key);
      return orig(S, key);
    };
    E._sqPatched = true;
    return true;
  }

  function wrapCanvas() {
    var C = window.GLArCanvas;
    if (!C || C._sqPatched) return !!C;
    var orig = C.render;
    if (typeof orig !== 'function') return false;
    C.render = function (host, S) {
      orig(host, S);
      try { label(host, S); } catch (e) { /* Buehne muss stehen bleiben */ }
    };
    C._sqPatched = true;
    return true;
  }

  function boot() { return wrapEditor() && wrapCanvas(); }

  if (!boot()) {
    var t = setInterval(function () { if (boot()) clearInterval(t); }, 200);
    setTimeout(function () { clearInterval(t); }, 15000);
  }

  window.GLArSeqEditor = { open: openSeq };
})();
