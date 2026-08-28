/**
 * member-ar-rte.js v1.1 (28.08.2026)
 *
 * v1.1 — FORMATIEREN AUF DEM HANDY: die Knoepfe blieben auf Android und
 * iOS wirkungslos. Zwei Gruende, beide behoben:
 *   1) preventDefault() auf touchstart unterdrueckt in Chrome/Android das
 *      nachfolgende click-Ereignis komplett — der Knopf loeste nie aus.
 *      Der Griff liegt jetzt allein auf mousedown (Maus) und click.
 *   2) Beim Antippen eines Knopfes verliert die Schreibflaeche auf dem
 *      Handy den Fokus und damit die Markierung. execCommand hatte danach
 *      nichts mehr zu formatieren und createLink keinen Text. Die letzte
 *      Markierung wird deshalb gemerkt und vor jedem Befehl wieder
 *      gesetzt — auch nach einem prompt(), das ebenfalls den Fokus nimmt.
 *
 * Bedien-Editor fuer die Mail-Textfelder des Autoresponders. Statt roher
 * HTML-Zeilen sieht der Kunde seinen Text und eine Leiste mit Fett,
 * Kursiv, Liste, Link, Knopf und Platzhalter.
 *
 * NUR DER RUMPF WIRD BEARBEITET: Vorlagen (member-ar-mail-templates.js)
 * legen einen Rahmen um den Text und markieren ihn mit <!--glbody-->.
 * Der Editor zeigt und schreibt ausschliesslich das Stueck dazwischen —
 * so kann der Rahmen weder zerschrieben noch verschachtelt werden.
 *
 * LINKS WERDEN AUTOMATISCH GEMESSEN. ArTrackingService::decorate schreibt
 * beim Versand jeden http-Link auf die eigene Zaehl-Adresse um.
 *
 * Kein MutationObserver — Intervall mit Wachflagge am Feld selbst.
 */
(function () {
  'use strict';

  var FIELDS = ['f-body', 'sq-body_html', 'sqp-body_html'];
  var A = '<!--glbody-->';
  var Z = '<!--/glbody-->';

  function escHtml(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }
  function escAttr(s) {
    return escHtml(s).replace(/"/g, '&quot;');
  }

  /** Rahmen und Rumpf trennen. Ohne Markierung ist alles Rumpf. */
  function split(v) {
    v = String(v || '');
    var a = v.indexOf(A);
    var z = v.lastIndexOf(Z);
    if (a !== -1 && z !== -1 && z > a) {
      return { pre: v.slice(0, a + A.length), body: v.slice(a + A.length, z), post: v.slice(z) };
    }
    return { pre: '', body: v, post: '' };
  }

  function styles() {
    if (document.getElementById('gl-arrte-styles')) return;
    var css =
      '.gl-arrte{border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;background:#fff}' +
      '.gl-arrte-tb{display:flex;gap:4px;overflow-x:auto;-webkit-overflow-scrolling:touch;' +
        'padding:6px;background:#f8fafc;border-bottom:1px solid #e2e8f0;scrollbar-width:none}' +
      '.gl-arrte-tb::-webkit-scrollbar{display:none}' +
      '.gl-arrte-tb button{flex-shrink:0;min-width:38px;height:38px;padding:0 10px;' +
        'border:1px solid #e2e8f0;border-radius:8px;background:#fff;color:#1e293b;' +
        'font-size:13px;font-family:inherit;line-height:1;cursor:pointer;' +
        '-webkit-tap-highlight-color:transparent;touch-action:manipulation;' +
        'display:inline-flex;align-items:center;justify-content:center;white-space:nowrap}' +
      '.gl-arrte-tb button:active{transform:scale(.94)}' +
      '.gl-arrte-tb button.on{background:#ECFEFF;border-color:#0891B2;color:#155E75}' +
      '.gl-arrte-a{min-height:150px;max-height:46vh;overflow-y:auto;padding:13px 14px;' +
        'font-size:15px;line-height:1.7;color:#1e293b;outline:none;overflow-wrap:anywhere}' +
      '.gl-arrte-a:empty:before{content:attr(data-ph);color:#94a3b8}' +
      '.gl-arrte-a a{color:#0891B2;text-decoration:underline}' +
      '.gl-arrte-a ul{margin:6px 0;padding-left:20px}' +
      '.gl-arrte-s{width:100%;box-sizing:border-box;display:none;border:0;' +
        'border-top:1px solid #e2e8f0;padding:11px 14px;font-family:monospace;' +
        'font-size:12px;min-height:150px;resize:vertical;background:#fff;color:#334155}' +
      '.gl-arrte.src .gl-arrte-a{display:none}.gl-arrte.src .gl-arrte-s{display:block}' +
      '.gl-arrte-n{font-size:11.5px;color:#94a3b8;margin-top:6px;line-height:1.5}' +
      'body.gl-ar-dark .gl-arrte{border-color:#1e2d4d;background:#0B1220}' +
      'body.gl-ar-dark .gl-arrte-tb{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arrte-tb button{background:#0B1220;border-color:#1e2d4d;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-arrte-a,body.gl-ar-dark .gl-arrte-s{color:#e2e8f0;background:#0B1220}';
    var s = document.createElement('style');
    s.id = 'gl-arrte-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /**
   * Kein preventDefault auf touchstart — Chrome/Android verwirft danach
   * das click-Ereignis, der Knopf bliebe stumm. Auf dem Handy darf die
   * Flaeche den Fokus also verlieren; die Markierung holt restore()
   * zurueck.
   */
  function btn(label, title, fn) {
    var b = document.createElement('button');
    b.type = 'button';
    b.innerHTML = label;
    b.title = title;
    b.setAttribute('aria-label', title);
    b.addEventListener('mousedown', function (e) { e.preventDefault(); });
    b.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); fn(b); });
    return b;
  }

  function normUrl(u) {
    u = String(u || '').trim();
    if (!u) return '';
    if (/^(https?:|mailto:|\{)/i.test(u)) return u;
    return 'https://' + u;
  }

  function attach(id) {
    var ta = document.getElementById(id);
    if (!ta || ta.getAttribute('data-glrte') === '1') return;
    ta.setAttribute('data-glrte', '1');
    styles();

    var wrap = document.createElement('div');
    wrap.className = 'gl-arrte';
    var tb = document.createElement('div');
    tb.className = 'gl-arrte-tb';
    var area = document.createElement('div');
    area.className = 'gl-arrte-a';
    area.contentEditable = 'true';
    area.setAttribute('data-ph', 'Text der Mail\u2026');
    var src = document.createElement('textarea');
    src.className = 'gl-arrte-s';

    var frame = { pre: '', post: '' };
    var last = '';
    var mark = null;   // zuletzt gesehene Markierung innerhalb der Flaeche

    /** Markierung merken, solange sie noch im Editor liegt. */
    function save() {
      var s = window.getSelection();
      if (!s || !s.rangeCount) return;
      var r = s.getRangeAt(0);
      if (area.contains(r.commonAncestorContainer)) {
        try { mark = r.cloneRange(); } catch (e) {}
      }
    }

    /** Fokus und Markierung zurueckholen, bevor ein Befehl laeuft. */
    function restore() {
      try { area.focus(); } catch (e) {}
      if (!mark) return;
      try {
        var s = window.getSelection();
        s.removeAllRanges();
        s.addRange(mark);
      } catch (e) {}
    }

    function onSelChange() { save(); }
    document.addEventListener('selectionchange', onSelChange);

    /** Feldinhalt in den Editor holen. */
    function load() {
      var p = split(ta.value);
      frame.pre = p.pre;
      frame.post = p.post;
      area.innerHTML = p.body;
      src.value = p.body;
      mark = null;
      last = ta.value;
    }

    /** Editor zurueck ins Feld schreiben — Rahmen bleibt unangetastet. */
    function sync(fire) {
      var body = wrap.classList.contains('src') ? src.value : area.innerHTML;
      ta.value = frame.pre + body + frame.post;
      last = ta.value;
      // Spam-Pruefung und Entwurfsspeicher horchen auf Tippen im Feld.
      if (fire) { try { ta.dispatchEvent(new Event('input', { bubbles: true })); } catch (e) {} }
    }

    // Im Quelltext-Modus liegt die Wahrheit im Textfeld darunter.
    function locked() { return wrap.classList.contains('src'); }

    function cmd(c, arg) {
      if (locked()) return;
      restore();
      try { document.execCommand(c, false, arg || null); } catch (e) {}
      save();
      sync(true);
    }

    function insert(html) {
      if (locked()) return;
      restore();
      try { document.execCommand('insertHTML', false, html); } catch (e) {}
      save();
      sync(true);
    }

    tb.appendChild(btn('<b>B</b>', 'Fett', function () { cmd('bold'); }));
    tb.appendChild(btn('<i>I</i>', 'Kursiv', function () { cmd('italic'); }));
    tb.appendChild(btn('&bull;', 'Aufz\u00e4hlung', function () { cmd('insertUnorderedList'); }));

    tb.appendChild(btn('\uD83D\uDD17 Link', 'Link einf\u00fcgen', function () {
      // Auf die gemerkte Markierung schauen, nicht auf die aktuelle: der
      // Fingertipp auf den Knopf hat sie auf dem Handy schon geloescht.
      var hasSel = !!(mark && !mark.collapsed);
      var url = normUrl(prompt('Link-Adresse:', 'https://'));
      if (!url) return;
      if (hasSel) { cmd('createLink', url); return; }
      var t = prompt('Link-Text:', url);
      if (t === null) return;
      insert('<a href="' + escAttr(url) + '" target="_blank" rel="noopener">' +
        escHtml(t || url) + '</a>&nbsp;');
    }));

    tb.appendChild(btn('\u25AC Knopf', 'Knopf einf\u00fcgen', function () {
      var t = prompt('Beschriftung:', 'Jetzt ansehen');
      if (t === null) return;
      var url = normUrl(prompt('Link-Adresse:', 'https://'));
      if (!url) return;
      insert('<div style="text-align:center;margin:22px 0"><a href="' + escAttr(url) + '" ' +
        'target="_blank" rel="noopener" style="display:inline-block;background:#0891B2;' +
        'color:#ffffff;text-decoration:none;padding:13px 26px;border-radius:9px;' +
        'font-size:15px;font-weight:700">' + escHtml(t || 'Hier klicken') + '</a></div><p></p>');
    }));

    tb.appendChild(btn('{name}', 'Vornamen einsetzen', function () { insert('{name}&nbsp;'); }));

    tb.appendChild(btn('&lt;/&gt;', 'HTML-Quelltext', function (b) {
      var on = wrap.classList.toggle('src');
      if (on) { src.value = area.innerHTML; b.classList.add('on'); }
      else { area.innerHTML = src.value; mark = null; b.classList.remove('on'); }
      sync(false);
    }));

    // Eingefuegter Text aus Word bringt fremde Formatierung mit, die in
    // Mailprogrammen zerfaellt. Nur der reine Text wird uebernommen.
    area.addEventListener('paste', function (e) {
      var cb = e.clipboardData || window.clipboardData;
      if (!cb) return;
      e.preventDefault();
      var t = cb.getData('text/plain') || '';
      save();
      insert(escHtml(t).replace(/\r?\n/g, '<br>'));
    });

    area.addEventListener('input', function () { save(); sync(true); });
    area.addEventListener('keyup', function () { save(); });
    area.addEventListener('mouseup', function () { save(); });
    area.addEventListener('touchend', function () { setTimeout(save, 0); });
    area.addEventListener('blur', function () { sync(false); });
    src.addEventListener('input', function () { sync(true); });

    area.addEventListener('keyup', function () {
      try {
        tb.children[0].classList.toggle('on', document.queryCommandState('bold'));
        tb.children[1].classList.toggle('on', document.queryCommandState('italic'));
      } catch (e) {}
    });

    // Die Blaetter horchen auf Klicks im ganzen Fenster und wuerden sonst
    // jeden Klick im Editor als "Uebernehmen" oder "Schliessen" deuten.
    wrap.addEventListener('click', function (e) { e.stopPropagation(); });

    var note = document.createElement('div');
    note.className = 'gl-arrte-n';
    note.textContent = 'Text markieren, dann Fett, Kursiv oder Link antippen. ' +
      'Klicks auf Links werden automatisch gemessen. ' +
      '{name} wird durch den Vornamen ersetzt.';

    wrap.appendChild(tb);
    wrap.appendChild(area);
    wrap.appendChild(src);

    ta.style.display = 'none';
    if (ta.parentNode) {
      ta.parentNode.insertBefore(wrap, ta);
      ta.parentNode.insertBefore(note, ta);
    }
    load();

    // Vorlagenwechsel und "Neu schreiben" setzen den Feldwert direkt.
    var t = setInterval(function () {
      if (!document.body.contains(ta)) {
        clearInterval(t);
        document.removeEventListener('selectionchange', onSelChange);
        return;
      }
      if (ta.value !== last) {
        if (wrap.classList.contains('src')) { wrap.classList.remove('src'); }
        load();
      }
      // Die Vorlagenleiste haengt sich unabhaengig an dasselbe Feld und
      // gehoert ueber den Editor.
      var box = ta.parentNode && ta.parentNode.querySelector('.gl-armt');
      if (box && (box.compareDocumentPosition(wrap) & 2)) {
        box.parentNode.insertBefore(box, wrap);
      }
    }, 600);
  }

  setInterval(function () {
    for (var i = 0; i < FIELDS.length; i++) attach(FIELDS[i]);
  }, 800);
})();
