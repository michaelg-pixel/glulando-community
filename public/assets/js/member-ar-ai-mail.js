/**
 * member-ar-ai-mail.js v1.1 (27.08.2026)
 *
 * v1.1: + drittes Feldpaar sqp-* — die Sequenz-Schritte liegen seit
 *       member-autoresponder-seq-detail.js v2.0 auf einer eigenen
 *       Vollbild-Seite statt im Popup und benutzen eigene Kennungen.
 *       Ohne diesen Eintrag fehlte dort "Neu schreiben" komplett.
 * v1.0: "Neu schreiben" in beiden Mail-Blaettern: im Element-Editor der
 *       Buehne (member-ar-node-editor.js) und im Sequenz-Knoten
 *       (member-ar-seq-editor.js).
 *
 * Backend: POST /member/autoresponder/flows/ai/rewrite
 *
 * WARUM EIN EIGENES BLATT STATT EINGRIFF: die Editoren sind fertig und
 * laufen. Ein Eingriff haette gewachsene Dateien angefasst, um an jeweils
 * einer Stelle einen Knopf zu setzen. Der Waechter findet die Textfelder
 * ueber ihre Kennungen und haengt sich an — faellt er aus, bleiben alle
 * Editoren unveraendert benutzbar.
 *
 * Kein MutationObserver — Intervall mit Wachflagge am Feld selbst.
 */
(function () {
  'use strict';

  var ok = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  // Die Blaetter benennen ihre Felder unterschiedlich.
  var SETS = [
    { body: 'f-body',        subject: 'f-subject',   cta: 'f-cta_url' },
    { body: 'sq-body_html',  subject: 'sq-subject',  cta: 'sq-cta_url' },
    { body: 'sqp-body_html', subject: 'sqp-subject', cta: 'sqp-cta_url' }
  ];

  function styles() {
    if (document.getElementById('gl-arai-styles')) return;
    var css =
      '.gl-arai{display:flex;gap:7px;margin-top:8px;align-items:stretch}' +
      '.gl-arai input{flex:1;min-width:0;box-sizing:border-box;padding:9px 11px;font-size:13px;' +
        'border:1px solid #e2e8f0;border-radius:9px;background:#fff;color:#1e293b;' +
        'font-family:inherit}' +
      '.gl-arai button{flex-shrink:0;padding:9px 12px;border-radius:9px;font-size:12.5px;' +
        'font-weight:700;cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;' +
        'background:#111C33;color:#fff;line-height:1.2}' +
      '.gl-arai button:disabled{opacity:.55;cursor:default}' +
      '@media(max-width:480px){.gl-arai{flex-direction:column}.gl-arai button{width:100%}}' +
      'body.gl-ar-dark .gl-arai input{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}';
    var s = document.createElement('style');
    s.id = 'gl-arai-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  async function run(set, btn, wish) {
    var bodyEl = document.getElementById(set.body);
    var subEl  = document.getElementById(set.subject);
    var ctaEl  = document.getElementById(set.cta);
    if (!bodyEl) return;

    var body = bodyEl.value || '';
    var sub  = subEl ? (subEl.value || '') : '';
    if (!body.trim() && !sub.trim()) {
      err('Bitte zuerst Betreff oder Text eingeben');
      return;
    }

    btn.disabled = true;
    var old = btn.textContent;
    btn.textContent = 'Schreibt\u2026';

    var res = null, msg = '';
    try {
      res = await API.post('/member/autoresponder/flows/ai/rewrite', {
        subject: sub,
        body_html: body,
        instruction: wish,
        cta_url: ctaEl ? (ctaEl.value || '') : ''
      });
    } catch (e) {
      res = null;
      msg = (e && e.message) ? e.message : '';
    }

    // Das Blatt kann zwischenzeitlich geschlossen worden sein.
    btn = document.getElementById(btn.id) || btn;
    btn.disabled = false;
    btn.textContent = old;

    if (!res || !res.body_html) {
      err(msg || 'Die Mail konnte nicht neu geschrieben werden');
      return;
    }
    var b2 = document.getElementById(set.body);
    var s2 = document.getElementById(set.subject);
    if (!b2) { err('Das Fenster wurde geschlossen \u2014 nichts \u00fcbernommen'); return; }
    b2.value = res.body_html;
    if (s2 && res.subject) s2.value = res.subject;
    ok('Neu geschrieben \u2014 bitte durchlesen');
  }

  function attach(set) {
    var bodyEl = document.getElementById(set.body);
    if (!bodyEl || bodyEl.getAttribute('data-glai') === '1') return;
    bodyEl.setAttribute('data-glai', '1');
    styles();

    var row = document.createElement('div');
    row.className = 'gl-arai';

    var inp = document.createElement('input');
    inp.type = 'text';
    inp.maxLength = 400;
    inp.placeholder = 'Was soll anders sein? (optional)';
    inp.setAttribute('aria-label', 'Wunsch an die KI');

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'gl-arai-btn-' + set.body;
    btn.textContent = '\u2728 Neu schreiben';
    // Die Blaetter horchen auf Klicks im ganzen Fenster und wuerden den
    // Knopf sonst als "Uebernehmen" oder "Schliessen" deuten.
    btn.onclick = function (e) {
      e.stopPropagation();
      run(set, btn, (inp.value || '').trim());
    };
    inp.onclick = function (e) { e.stopPropagation(); };

    row.appendChild(inp);
    row.appendChild(btn);
    if (bodyEl.parentNode) bodyEl.parentNode.insertBefore(row, bodyEl.nextSibling);
  }

  setInterval(function () {
    for (var i = 0; i < SETS.length; i++) attach(SETS[i]);
  }, 800);
})();
