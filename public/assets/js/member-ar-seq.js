/**
 * member-ar-seq.js v1.0 (25.08.2026)
 *
 * Das Sequenz-Element: mehrere Mails samt Abstaenden in EINEM Kasten.
 *
 * WARUM: eine Willkommensstrecke aus fuenf Mails braucht sonst neun Kaesten
 * (Mail, Warten, Mail, Warten, …). Die Buehne wird unlesbar, obwohl der
 * Ablauf schnurgerade ist. Verzweigungen bleiben bewusst draussen — dafuer
 * sind Bedingung und Split da. Ein Element, das beides kann, waere wieder so
 * unuebersichtlich wie die lange Kette.
 *
 * Der Kern-Editor kennt nur feste Felder. Deshalb baut diese Datei den
 * Inhalt des Blattes fuer diesen Typ selbst und faengt "Uebernehmen" ab.
 *
 * ADDITIV. Kein MutationObserver.
 */
(function () {
  'use strict';

  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };

  var UNITS = { minutes: 'Min.', hours: 'Std.', days: 'Tage' };

  function styles() {
    if (document.getElementById('gl-arsq-styles')) return;
    var css =
      '.gl-arsq-l{display:flex;flex-direction:column;gap:7px;margin-top:6px}' +
      '.gl-arsq-r{display:flex;align-items:center;gap:9px;padding:10px 11px;' +
        'border:1px solid #e2e8f0;border-radius:11px;background:#fff;cursor:pointer;' +
        'text-align:left;font-family:inherit;width:100%;box-sizing:border-box}' +
      '.gl-arsq-r b{font-size:13px;color:#0f172a;display:block;overflow:hidden;' +
        'text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arsq-r span.d{font-size:11px;color:#94a3b8;display:block;margin-top:2px}' +
      '.gl-arsq-r .g{flex:1;min-width:0}' +
      '.gl-arsq-n{width:24px;height:24px;border-radius:50%;background:#ECFEFF;color:#155E75;' +
        'font-size:11.5px;font-weight:700;display:flex;align-items:center;justify-content:center;' +
        'flex-shrink:0}' +
      '.gl-arsq-x{border:0;background:none;color:#cbd5e1;font-size:19px;line-height:1;' +
        'cursor:pointer;padding:0 2px;font-family:inherit;flex-shrink:0}' +
      '.gl-arsq-add{width:100%;margin-top:9px;padding:11px;border:1px dashed #cbd5e1;' +
        'border-radius:11px;background:none;color:#0891B2;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit}' +
      'body.gl-ar-dark .gl-arsq-r{background:#0B1220;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arsq-r b{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arsq-n{background:rgba(34,211,238,.16);color:#a5f3fc}';
    var s = document.createElement('style');
    s.id = 'gl-arsq-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function delayText(s) {
    var a = parseInt(s.delay_amount, 10) || 0;
    if (a <= 0) return 'sofort';
    return 'nach ' + a + ' ' + (UNITS[s.delay_unit] || 'Tage');
  }

  function listHtml(steps) {
    var rows = steps.map(function (s, i) {
      return '<button class="gl-arsq-r" type="button" data-ed="' + i + '">' +
        '<span class="gl-arsq-n">' + (i + 1) + '</span>' +
        '<span class="g"><b>' + esc(s.subject || 'Betreff fehlt') + '</b>' +
        '<span class="d">' + delayText(s) + '</span></span>' +
        '<span class="gl-arsq-x" data-rm="' + i + '">\u00d7</span></button>';
    }).join('');
    return '<div class="gl-arne-lbl">Mails in dieser Sequenz</div>' +
      '<div class="gl-arsq-l">' + (rows ||
        '<div class="gl-arne-note">Noch keine Mail. Die Sequenz sendet so nichts.</div>') +
      '</div><button class="gl-arsq-add" type="button" data-new="1">+ Mail hinzuf\u00fcgen</button>' +
      '<div class="gl-arne-note">Die Abst\u00e4nde gelten jeweils zur vorherigen Mail. ' +
        'Verzweigungen geh\u00f6ren nach au\u00dfen \u2014 Bedingung oder A/B-Split.</div>';
  }

  function formHtml(s, i) {
    var u = s.delay_unit || 'days';
    return '<div class="gl-arne-lbl">Mail ' + (i + 1) + ' \u2014 Abstand zur vorherigen</div>' +
      '<div class="gl-arne-two">' +
        '<input class="gl-arne-in" id="q-amount" type="number" min="0" max="365" value="' +
          (parseInt(s.delay_amount, 10) || 0) + '">' +
        '<select class="gl-arne-sel" id="q-unit">' +
          ['minutes|Minuten', 'hours|Stunden', 'days|Tage'].map(function (o) {
            var p = o.split('|');
            return '<option value="' + p[0] + '"' + (u === p[0] ? ' selected' : '') + '>' +
              p[1] + '</option>';
          }).join('') +
        '</select></div>' +
      '<div class="gl-arne-lbl">Betreff</div>' +
      '<input class="gl-arne-in" id="q-subject" maxlength="200" value="' +
        esc(s.subject || '') + '">' +
      '<div class="gl-arne-lbl">Text</div>' +
      '<textarea class="gl-arne-ta" id="q-body">' + esc(s.body_html || '') + '</textarea>' +
      '<div class="gl-arne-lbl">Button (optional)</div>' +
      '<div class="gl-arne-two">' +
        '<input class="gl-arne-in" id="q-cta_url" placeholder="https://\u2026" value="' +
          esc(s.cta_url || '') + '">' +
        '<input class="gl-arne-in" id="q-cta_text" maxlength="100" placeholder="Beschriftung" ' +
          'value="' + esc(s.cta_text || '') + '"></div>' +
      '<div class="gl-arne-note">0 als Abstand bedeutet: sofort nach der vorherigen Mail. ' +
        '{name} wird durch den Vornamen ersetzt.</div>';
  }

  function footHtml(S, n, editing) {
    if (editing) {
      return '<div class="gl-arne-row">' +
        '<button type="button" data-back="1" class="pri">Fertig</button></div>';
    }
    var cut = S.edgeAt(n.key, 'out')
      ? '<div class="gl-arne-row"><button type="button" data-cut="out">Verbindung l\u00f6sen</button></div>'
      : '';
    return '<div class="gl-arne-row">' +
      '<button type="button" data-x="1">Abbrechen</button>' +
      '<button type="button" class="pri" id="gl-arne-ok">\u00dcbernehmen</button></div>' + cut +
      '<div class="gl-arne-row"><button type="button" class="dan" data-del="1">' +
        'Element l\u00f6schen</button></div>';
  }

  /** Baut den Inhalt des bereits geoeffneten Blattes komplett neu auf. */
  function mount(S, n, bg) {
    styles();
    var body = bg.querySelector('.gl-arne-b');
    if (!body) return;
    var steps = [];
    try {
      steps = JSON.parse(JSON.stringify((n.config && n.config.steps) || []));
    } catch (e) { steps = []; }
    var edit = -1;

    function grab() {
      // Felder des offenen Schritts sichern, bevor die Ansicht wechselt.
      if (edit < 0 || !steps[edit]) return;
      var g = function (id) {
        var el = body.querySelector('#q-' + id);
        return el ? String(el.value).trim() : '';
      };
      steps[edit] = {
        subject: g('subject'),
        body_html: g('body'),
        cta_url: g('cta_url'),
        cta_text: g('cta_text'),
        delay_amount: parseInt(g('amount'), 10) || 0,
        delay_unit: g('unit') || 'days'
      };
    }

    function draw() {
      body.innerHTML = (edit < 0 ? listHtml(steps) : formHtml(steps[edit], edit)) +
        footHtml(S, n, edit >= 0);
    }

    body.addEventListener('click', function (e) {
      var t = e.target;
      var rm = t.getAttribute && t.getAttribute('data-rm');
      if (rm !== null && rm !== undefined && rm !== '') {
        e.stopPropagation();
        steps.splice(+rm, 1);
        draw();
        return;
      }
      if (t.getAttribute && t.getAttribute('data-new')) {
        steps.push({ subject: '', body_html: '', delay_amount: steps.length ? 2 : 0,
          delay_unit: 'days' });
        edit = steps.length - 1;
        draw();
        return;
      }
      if (t.getAttribute && t.getAttribute('data-back')) {
        grab();
        edit = -1;
        draw();
        return;
      }
      var ed = t.closest ? t.closest('[data-ed]') : null;
      if (ed) { edit = +ed.getAttribute('data-ed'); draw(); }
    });

    // Uebernehmen abfangen: der Kern-Editor kennt diese Felder nicht.
    bg.addEventListener('click', function (e) {
      if (!e.target || e.target.id !== 'gl-arne-ok') return;
      e.stopImmediatePropagation();
      e.preventDefault();
      grab();
      n.config = { steps: steps.filter(function (s) {
        return (s.subject || '') !== '' || (s.body_html || '') !== '';
      }) };
      S.markDirty();
      bg.remove();
      S.draw();
    }, true);

    draw();
  }

  function lastSheet() {
    var all = document.querySelectorAll('.gl-arne-bg');
    return all.length ? all[all.length - 1] : null;
  }

  function wrapEditor() {
    var E = window.GLArNodeEditor;
    if (!E || E._seqPatched) return !!E;
    var origOpen = E.open, origPal = E.palette;
    if (typeof origOpen !== 'function' || typeof origPal !== 'function') return false;

    E.open = function (S, key) {
      origOpen(S, key);
      var n = S.node(key);
      if (!n || n.type !== 'sequence') return;
      var bg = lastSheet();
      if (bg) mount(S, n, bg);
    };

    // Der Kern ruft sein eigenes open() auf — ohne diesen Umweg bekaeme ein
    // frisch angehaengtes Sequenz-Element das leere Standardblatt.
    E.palette = function (S, fromKey, port) {
      origPal(S, fromKey, port);
      var bg = lastSheet();
      if (!bg) return;
      bg.addEventListener('click', function (e) {
        var a = e.target.closest ? e.target.closest('[data-add]') : null;
        if (!a || a.getAttribute('data-add') !== 'sequence') return;
        e.stopImmediatePropagation();
        e.preventDefault();
        var n = S.addNode('sequence', fromKey, port);
        bg.remove();
        if (!n) return;
        S.draw();
        window.GLArNodeEditor.open(S, n.key);
      }, true);
    };

    E._seqPatched = true;
    return true;
  }

  function wrapCanvas() {
    var C = window.GLArCanvas;
    if (!C || C._seqPatched) return !!C;
    var orig = C.render;
    if (typeof orig !== 'function') return false;
    C.render = function (host, S) {
      orig(host, S);
      try {
        var list = host.querySelectorAll('.gl-arcv-n');
        for (var i = 0; i < list.length; i++) {
          var n = S.node(list[i].getAttribute('data-k'));
          if (!n || n.type !== 'sequence') continue;
          var ic = list[i].querySelector('.gl-arcv-t span');
          if (ic) ic.textContent = '\uD83D\uDCEC';
          var sb = list[i].querySelector('.gl-arcv-s');
          var cnt = (n.config && n.config.steps) ? n.config.steps.length : 0;
          if (sb) sb.textContent = cnt ? (cnt + (cnt === 1 ? ' Mail' : ' Mails')) : 'Keine Mail';
          if (!cnt) list[i].classList.add('warn');
        }
      } catch (e) { /* Buehne muss stehen bleiben */ }
    };
    C._seqPatched = true;
    return true;
  }

  function wrapPalette() {
    var P = window.GLArPalette;
    if (!P || P._seqPatched) return !!P;
    var orig = P.render;
    if (typeof orig !== 'function') return false;
    P.render = function (host, S) {
      orig(host, S);
      if (!host) return;
      var t = host.querySelector('.gl-arp-t[data-type="sequence"] i');
      if (t) t.textContent = '\uD83D\uDCEC';
    };
    P._seqPatched = true;
    return true;
  }

  function boot() { return wrapEditor() && wrapCanvas() && wrapPalette(); }

  if (!boot()) {
    var t = setInterval(function () { if (boot()) clearInterval(t); }, 200);
    setTimeout(function () { clearInterval(t); }, 15000);
  }
})();
