/**
 * member-ar-seq-ai.js v1.0 (27.08.2026)
 *
 * "Serie per KI" auf der Sequenzen-Seite: Thema eingeben, Anzahl und
 * Abstand waehlen — die KI schreibt alle Mails und legt die Sequenz mit
 * allen Schritten an.
 *
 * WARUM DAS UEBERHAUPT: eine Willkommensserie von Hand bedeutet fuenf Mal
 * dasselbe Blatt, fuenf Betreffe und fuenf Mal die Frage, was schon gesagt
 * wurde. Genau dort bricht der Kunde ab.
 *
 * DIE SERIE BLEIBT PAUSIERT. Das Backend legt sie inaktiv an und mit
 * Ausloeser "nur manuell". Eine von der KI geschriebene Serie, die sich
 * selbst scharfstellt, waere die schnellste Art, ungelesenen Text an
 * echte Kontakte zu schicken. Nach dem Anlegen oeffnet sich direkt die
 * Schrittliste zum Durchlesen.
 *
 * WARUM WAECHTER STATT EINGRIFF: member-autoresponder-sequences.js baut
 * seine Liste bei jeder Aenderung neu auf. Der Waechter setzt den Knopf
 * jedes Mal nach — die gewachsene Datei bleibt unberuehrt.
 *
 * Backend: POST /member/mail/sequence
 *
 * Kein MutationObserver — Intervall mit Wachflagge am Knopf selbst.
 */
(function () {
  'use strict';

  var ok  = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  function styles() {
    if (document.getElementById('gl-arsai-styles')) return;
    var css =
      '.gl-arsai-add{background:#111C33;color:#fff;border:0;border-radius:9px;padding:9px 13px;' +
        'font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit;flex-shrink:0;' +
        'margin-right:7px;line-height:1.2;white-space:nowrap}' +
      '.gl-arsai-w{position:fixed;inset:0;z-index:10055;background:rgba(15,23,42,.55);' +
        'display:flex;align-items:flex-end;justify-content:center;font-family:inherit}' +
      '.gl-arsai-s{width:100%;max-width:520px;max-height:92vh;overflow-y:auto;' +
        '-webkit-overflow-scrolling:touch;background:#fff;border-radius:16px 16px 0 0;' +
        'padding:18px 16px 26px;box-sizing:border-box}' +
      '.gl-arsai-h{font-size:16px;font-weight:800;color:#0f172a;margin-bottom:4px}' +
      '.gl-arsai-p{font-size:12px;color:#94a3b8;line-height:1.55;margin-bottom:14px}' +
      '.gl-arsai-l{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:#94a3b8;margin:14px 0 6px}' +
      '.gl-arsai-in,.gl-arsai-ta,.gl-arsai-sel{width:100%;box-sizing:border-box;padding:11px 12px;' +
        'font-size:14px;border:1px solid #e2e8f0;border-radius:9px;background:#fff;' +
        'color:#1e293b;font-family:inherit}' +
      '.gl-arsai-ta{min-height:92px;resize:vertical;line-height:1.6}' +
      '.gl-arsai-two{display:flex;gap:8px}.gl-arsai-two>*{flex:1;min-width:0}' +
      '.gl-arsai-row{display:flex;gap:8px;margin-top:18px}' +
      '.gl-arsai-row button{flex:1;padding:12px;border-radius:9px;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;background:#fff;color:#64748b}' +
      '.gl-arsai-row button.pri{background:#0891B2;color:#fff;border-color:#0891B2}' +
      '.gl-arsai-row button:disabled{opacity:.55;cursor:default}' +
      'body.gl-ar-dark .gl-arsai-s{background:#111C33}' +
      'body.gl-ar-dark .gl-arsai-h{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arsai-in,body.gl-ar-dark .gl-arsai-ta,body.gl-ar-dark .gl-arsai-sel,' +
        'body.gl-ar-dark .gl-arsai-row button{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-arsai-row button.pri{background:#0891B2;border-color:#0891B2;color:#fff}';
    var s = document.createElement('style');
    s.id = 'gl-arsai-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function opts(list, sel) {
    return list.map(function (v) {
      return '<option value="' + v[0] + '"' + (v[0] === sel ? ' selected' : '') + '>' +
        v[1] + '</option>';
    }).join('');
  }

  function sheet(root) {
    styles();

    var w = document.createElement('div');
    w.className = 'gl-arsai-w';
    w.innerHTML = '<div class="gl-arsai-s">' +
      '<div class="gl-arsai-h">Serie per KI</div>' +
      '<div class="gl-arsai-p">Die Serie wird <b>pausiert</b> angelegt und startet nicht ' +
        'von selbst. Du liest sie erst durch.</div>' +
      '<div class="gl-arsai-l">Worum geht es?</div>' +
      '<textarea class="gl-arsai-ta" id="gl-arsai-topic" maxlength="600" ' +
        'placeholder="z.\u00a0B. Willkommensserie f\u00fcr neue Leser meines Newsletters ' +
        '\u00fcber Online-Business"></textarea>' +
      '<div class="gl-arsai-l">Umfang</div>' +
      '<div class="gl-arsai-two">' +
        '<select class="gl-arsai-sel" id="gl-arsai-count">' +
          opts([[3, '3 Mails'], [5, '5 Mails'], [7, '7 Mails']], 5) + '</select>' +
        '<select class="gl-arsai-sel" id="gl-arsai-days">' +
          opts([[1, 't\u00e4glich'], [2, 'alle 2 Tage'], [3, 'alle 3 Tage'], [7, 'w\u00f6chentlich']], 2) +
        '</select>' +
      '</div>' +
      '<div class="gl-arsai-l">Link zum Angebot (optional)</div>' +
      '<input class="gl-arsai-in" id="gl-arsai-url" placeholder="https://\u2026" maxlength="500">' +
      '<div class="gl-arsai-row">' +
        '<button type="button" id="gl-arsai-x">Abbrechen</button>' +
        '<button type="button" class="pri" id="gl-arsai-go">Serie schreiben</button>' +
      '</div></div>';

    w.addEventListener('click', function (e) {
      e.stopPropagation();
      if (e.target === w) w.remove();
    });

    document.body.appendChild(w);
    w.querySelector('#gl-arsai-x').onclick = function () { w.remove(); };
    w.querySelector('#gl-arsai-go').onclick = function () { go(w, root); };
    w.querySelector('#gl-arsai-topic').focus();
  }

  async function go(w, root) {
    var btn = w.querySelector('#gl-arsai-go');
    var topic = (w.querySelector('#gl-arsai-topic').value || '').trim();
    if (topic.length < 5) { err('Bitte das Thema kurz beschreiben'); return; }

    var url = (w.querySelector('#gl-arsai-url').value || '').trim();
    if (url && !/^https?:\/\//i.test(url)) url = 'https://' + url;

    btn.disabled = true;
    // Mehrere Mails brauchen ihre Zeit — ohne Ansage haelt man es fuer
    // haengen geblieben und tippt ein zweites Mal.
    btn.textContent = 'Schreibt\u2026 (bis zu 1 Min.)';

    var res = null, msg = '';
    try {
      res = await API.post('/member/mail/sequence', {
        topic: topic,
        count: parseInt(w.querySelector('#gl-arsai-count').value, 10) || 5,
        days: parseInt(w.querySelector('#gl-arsai-days').value, 10) || 2,
        url: url
      });
    } catch (e) {
      res = null;
      msg = (e && e.message) ? e.message : '';
    }

    if (!res || !res.id) {
      if (w.isConnected) {
        btn.disabled = false;
        btn.textContent = 'Serie schreiben';
      }
      err(msg || 'Die Serie konnte nicht erstellt werden');
      return;
    }

    w.remove();
    ok((res.steps || 0) + ' Mails erstellt \u2014 bitte durchlesen');

    var reload = function () {
      if (window.GLAutoresponderSequences && root && root.isConnected) {
        window.GLAutoresponderSequences.render(root);
      }
    };
    reload();
    if (window.GLArSeqDetail) window.GLArSeqDetail.open(res.id, reload);
  }

  /**
   * Der Knopf sitzt neben "+ Neue Sequenz". root ist das Elternelement der
   * Kopfzeile — genau das Element, das die Liste neu rendert.
   */
  setInterval(function () {
    var top = document.querySelector('.gl-ars-top');
    if (!top || top.querySelector('.gl-arsai-add')) return;
    var add = top.querySelector('#gl-ars-new');
    if (!add) return;
    styles();

    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'gl-arsai-add';
    b.textContent = '\u2728 Serie per KI';
    var root = top.parentNode;
    b.onclick = function (e) { e.stopPropagation(); sheet(root); };
    add.parentNode.insertBefore(b, add);
  }, 900);
})();
