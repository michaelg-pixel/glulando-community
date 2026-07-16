/**
 * superadmin-webinars-rte.js — v1.0 (16.07.2026)
 * Additiver Patch: verwandelt die Follow-up-Mail-Textareas (.wb-seq-body) im
 * Webinar-Editor in einen leichten Rich-Text-Editor mit Toolbar
 * (Fett, Kursiv, Unterstrichen, Liste, Link einfügen, Button einfügen, Quelltext).
 * Kein Framework — contenteditable + execCommand. Mobil-optimiert, gl-Prefix.
 *
 * Prinzip: Der Editor liegt VOR dem Original-Textarea; das Textarea wird
 * versteckt und bei jeder Eingabe mit dem HTML des Editors synchron gehalten.
 * Dadurch bleibt der bestehende collectSeqFromDom()/Speicher-Flow unverändert
 * (er liest weiterhin .wb-seq-body.value).
 */
(function () {
  'use strict';

  var STYLE_ID = 'gl-wrte-style';
  var MARK = 'glWrteBound';

  function injectStyle() {
    if (document.getElementById(STYLE_ID)) return;
    var s = document.createElement('style');
    s.id = STYLE_ID;
    s.textContent = [
      '.gl-wrte{border:1px solid var(--border,#e5e7eb);border-radius:10px;overflow:hidden;background:#fff}',
      '.gl-wrte-tb{display:flex;flex-wrap:wrap;gap:2px;padding:6px;background:var(--surface,#f9fafb);border-bottom:1px solid var(--border,#e5e7eb)}',
      '.gl-wrte-tb button{border:1px solid var(--border,#e5e7eb);background:#fff;border-radius:7px;min-width:34px;height:34px;padding:0 8px;font-size:14px;cursor:pointer;line-height:1;color:#111827;display:inline-flex;align-items:center;justify-content:center}',
      '.gl-wrte-tb button:active{transform:scale(.94)}',
      '.gl-wrte-tb button.gl-wrte-on{background:#ecfdf5;border-color:#a7f3d0}',
      '.gl-wrte-area{min-height:120px;padding:12px 14px;font-size:14px;line-height:1.55;color:#111827;outline:none;overflow-wrap:anywhere}',
      '.gl-wrte-area:empty:before{content:attr(data-ph);color:#9ca3af}',
      '.gl-wrte-area a{color:#2563eb;text-decoration:underline}',
      '.gl-wrte-area ul{margin:6px 0;padding-left:20px}',
      '.gl-wrte-src{width:100%;border:0;border-top:1px solid var(--border,#e5e7eb);padding:10px 14px;font-family:monospace;font-size:12px;min-height:120px;resize:vertical;display:none;box-sizing:border-box}',
      '.gl-wrte.gl-src-on .gl-wrte-area{display:none}',
      '.gl-wrte.gl-src-on .gl-wrte-src{display:block}'
    ].join('');
    document.head.appendChild(s);
  }

  function makeBtn(label, title, handler) {
    var b = document.createElement('button');
    b.type = 'button';
    b.innerHTML = label;
    b.title = title;
    b.setAttribute('aria-label', title);
    b.addEventListener('mousedown', function (e) { e.preventDefault(); }); // Fokus im Editor halten
    b.addEventListener('click', function (e) { e.preventDefault(); handler(b); });
    return b;
  }

  function enhance(ta) {
    if (!ta || ta.dataset[MARK]) return;
    ta.dataset[MARK] = '1';

    var wrap = document.createElement('div');
    wrap.className = 'gl-wrte';

    var tb = document.createElement('div');
    tb.className = 'gl-wrte-tb';

    var area = document.createElement('div');
    area.className = 'gl-wrte-area';
    area.contentEditable = 'true';
    area.setAttribute('data-ph', ta.getAttribute('placeholder') || 'Text der Mail');
    area.innerHTML = ta.value || '';

    var src = document.createElement('textarea');
    src.className = 'gl-wrte-src';
    src.value = ta.value || '';

    // Original-Textarea verstecken (bleibt im DOM, wird synchron gehalten)
    ta.style.display = 'none';

    function sync() {
      ta.value = wrap.classList.contains('gl-src-on') ? src.value : area.innerHTML;
    }

    // ── Toolbar-Buttons ──
    function cmd(command, arg) {
      area.focus();
      try { document.execCommand(command, false, arg || null); } catch (e) {}
      sync();
    }

    tb.appendChild(makeBtn('<b>B</b>', 'Fett', function () { cmd('bold'); }));
    tb.appendChild(makeBtn('<i>I</i>', 'Kursiv', function () { cmd('italic'); }));
    tb.appendChild(makeBtn('<u>U</u>', 'Unterstrichen', function () { cmd('underline'); }));
    tb.appendChild(makeBtn('• Liste', 'Aufzählung', function () { cmd('insertUnorderedList'); }));

    tb.appendChild(makeBtn('🔗 Link', 'Link einfügen', function () {
      area.focus();
      var sel = window.getSelection();
      var hasSel = sel && sel.rangeCount && !sel.isCollapsed;
      var url = prompt('Link-Adresse (URL):', 'https://');
      if (!url) return;
      url = url.trim();
      if (!/^https?:\/\//i.test(url) && !/^\{\{/.test(url)) url = 'https://' + url;
      if (hasSel) {
        cmd('createLink', url);
      } else {
        var text = prompt('Link-Text:', url) || url;
        var a = '<a href="' + escAttr(url) + '" target="_blank" rel="noopener">' + escHtml(text) + '</a>&nbsp;';
        cmd('insertHTML', a);
      }
    }));

    tb.appendChild(makeBtn('▬ Button', 'Button einfügen', function () {
      area.focus();
      var text = prompt('Button-Text:', 'Jetzt ansehen');
      if (text === null) return;
      var url = prompt('Button-Link (URL):', '{{webinar_url}}');
      if (url === null) return;
      url = url.trim();
      if (url && !/^https?:\/\//i.test(url) && !/^\{\{/.test(url)) url = 'https://' + url;
      var btn = '<p><a href="' + escAttr(url) + '" target="_blank" rel="noopener" ' +
        'style="background:#10b981;color:#ffffff;padding:12px 24px;border-radius:6px;' +
        'text-decoration:none;font-weight:600;display:inline-block;">' + escHtml(text || 'Hier klicken') + '</a></p><p><br></p>';
      cmd('insertHTML', btn);
    }));

    var srcBtn = makeBtn('&lt;/&gt;', 'HTML-Quelltext', function (b) {
      var on = wrap.classList.toggle('gl-src-on');
      if (on) { src.value = area.innerHTML; b.classList.add('gl-wrte-on'); }
      else { area.innerHTML = src.value; b.classList.remove('gl-wrte-on'); }
      sync();
    });
    tb.appendChild(srcBtn);

    // ── Events ──
    area.addEventListener('input', sync);
    area.addEventListener('blur', sync);
    src.addEventListener('input', sync);
    // Beim Absenden liest der Base-Code ta.value — bei Bedarf noch mal syncen
    area.addEventListener('keyup', function (e) {
      // Toolbar-Aktiv-Status grob aktualisieren
      try {
        tb.children[0].classList.toggle('gl-wrte-on', document.queryCommandState('bold'));
        tb.children[1].classList.toggle('gl-wrte-on', document.queryCommandState('italic'));
        tb.children[2].classList.toggle('gl-wrte-on', document.queryCommandState('underline'));
      } catch (err) {}
    });

    wrap.appendChild(tb);
    wrap.appendChild(area);
    wrap.appendChild(src);
    ta.parentNode.insertBefore(wrap, ta);
  }

  function escHtml(s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }
  function escAttr(s) {
    return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  function scan(root) {
    (root || document).querySelectorAll('textarea.wb-seq-body').forEach(enhance);
  }

  function init() {
    injectStyle();
    scan(document);
    var obs = new MutationObserver(function (muts) {
      for (var i = 0; i < muts.length; i++) {
        var m = muts[i];
        for (var j = 0; j < m.addedNodes.length; j++) {
          var n = m.addedNodes[j];
          if (n.nodeType !== 1) continue;
          if (n.matches && n.matches('textarea.wb-seq-body')) enhance(n);
          if (n.querySelectorAll) scan(n);
        }
      }
    });
    obs.observe(document.body, { childList: true, subtree: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
