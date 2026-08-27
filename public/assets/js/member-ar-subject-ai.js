/**
 * member-ar-subject-ai.js v1.0 (27.08.2026)
 *
 * Drei Betreffvorschlaege zur Auswahl, direkt unter dem Betreff-Feld.
 *
 * WARUM GETRENNT VOM TEXT: "Neu schreiben" liefert Betreff und Text in
 * einem Zug — dabei faellt der Betreff als Nebenprodukt ab. Er entscheidet
 * aber allein darueber, ob die Mail ueberhaupt geoeffnet wird. Getrennt
 * angefordert und zur Auswahl gestellt bekommt er das Gewicht, das er
 * verdient, und der fertige Text bleibt unangetastet.
 *
 * DREI, NICHT FUENF: bei zwei faellt die Wahl auf die laengere, bei fuenf
 * faellt sie gar nicht.
 *
 * Backend: POST /member/mail/subjects
 *
 * Kein MutationObserver — Intervall mit Wachflagge am Feld selbst.
 */
(function () {
  'use strict';

  var SETS = [
    { subject: 'f-subject',   body: 'f-body' },
    { subject: 'sq-subject',  body: 'sq-body_html' },
    { subject: 'sqp-subject', body: 'sqp-body_html' }
  ];

  var A = '<!--glbody-->';
  var Z = '<!--/glbody-->';

  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };
  var ok  = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  /** Nur der Rumpf zaehlt — der Rahmen der Vorlage sagt nichts ueber den Inhalt. */
  function bodyOf(id) {
    var el = document.getElementById(id);
    var v = el ? String(el.value || '') : '';
    var a = v.indexOf(A), z = v.lastIndexOf(Z);
    if (a !== -1 && z !== -1 && z > a) v = v.slice(a + A.length, z);
    return v;
  }

  function styles() {
    if (document.getElementById('gl-arsu-styles')) return;
    var css =
      '.gl-arsu{margin-top:7px}' +
      '.gl-arsu-b{padding:8px 12px;border-radius:9px;font-size:12px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;background:#fff;' +
        'color:#334155;line-height:1.2}' +
      '.gl-arsu-b:disabled{opacity:.55;cursor:default}' +
      '.gl-arsu-l{list-style:none;margin:8px 0 0;padding:0;display:flex;' +
        'flex-direction:column;gap:6px}' +
      '.gl-arsu-l li{padding:10px 12px;border:1px solid #e2e8f0;border-radius:9px;' +
        'background:#fff;font-size:13px;color:#1e293b;cursor:pointer;line-height:1.45;' +
        'overflow-wrap:anywhere}' +
      '.gl-arsu-l li:active{background:#ECFEFF;border-color:#0891B2}' +
      '.gl-arsu-l li span{display:block;font-size:10.5px;color:#94a3b8;margin-top:3px}' +
      'body.gl-ar-dark .gl-arsu-b,body.gl-ar-dark .gl-arsu-l li{background:#0B1220;' +
        'border-color:#1e2d4d;color:#e2e8f0}';
    var s = document.createElement('style');
    s.id = 'gl-arsu-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  async function run(set, btn, list) {
    var subEl = document.getElementById(set.subject);
    var body = bodyOf(set.body);
    if (!body.replace(/<[^>]*>/g, '').trim()) {
      err('Bitte zuerst den Text der Mail schreiben');
      return;
    }

    btn.disabled = true;
    var old = btn.textContent;
    btn.textContent = 'Denkt nach\u2026';
    list.innerHTML = '';

    var res = null, msg = '';
    try {
      res = await API.post('/member/mail/subjects', {
        subject: subEl ? (subEl.value || '') : '',
        body_html: body
      });
    } catch (e) {
      res = null;
      msg = (e && e.message) ? e.message : '';
    }

    if (!list.isConnected) return;
    btn.disabled = false;
    btn.textContent = old;

    var arr = (res && res.subjects) ? res.subjects : null;
    if (!arr || !arr.length) { err(msg || 'Keine Vorschl\u00e4ge erhalten'); return; }

    list.innerHTML = arr.map(function (s) {
      var n = String(s).length;
      return '<li data-s="' + esc(s) + '">' + esc(s) +
        '<span>' + n + ' Zeichen \u00b7 antippen zum \u00dcbernehmen</span></li>';
    }).join('');
  }

  function attach(set) {
    var el = document.getElementById(set.subject);
    if (!el || el.getAttribute('data-glsu') === '1') return;
    if (!document.getElementById(set.body)) return;
    el.setAttribute('data-glsu', '1');
    styles();

    var box = document.createElement('div');
    box.className = 'gl-arsu';

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'gl-arsu-b';
    btn.textContent = '\u2728 3 Betreff-Vorschl\u00e4ge';

    var list = document.createElement('ul');
    list.className = 'gl-arsu-l';

    // Die Blaetter horchen auf Klicks im ganzen Fenster und wuerden sonst
    // jeden Klick hier als "Uebernehmen" oder "Schliessen" deuten.
    box.addEventListener('click', function (e) {
      e.stopPropagation();
      if (e.target === btn || btn.contains(e.target)) { run(set, btn, list); return; }
      var li = e.target.closest ? e.target.closest('[data-s]') : null;
      if (!li) return;
      var s2 = document.getElementById(set.subject);
      if (!s2) return;
      s2.value = li.getAttribute('data-s');
      try { s2.dispatchEvent(new Event('input', { bubbles: true })); } catch (x) {}
      list.innerHTML = '';
      ok('Betreff \u00fcbernommen');
    });

    box.appendChild(btn);
    box.appendChild(list);
    if (el.parentNode) el.parentNode.insertBefore(box, el.nextSibling);
  }

  setInterval(function () {
    for (var i = 0; i < SETS.length; i++) attach(SETS[i]);
  }, 800);
})();
