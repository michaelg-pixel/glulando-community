/**
 * member-ar-testmail.js v1.1 (04.09.2026)
 *
 * v1.1: Eine leere Antwort (`null`) gilt als Fehler. Nicht jede Fassung des
 *       API-Clients wirft bei einem Fehlschlag — manche liefern still
 *       nichts zurueck. Ohne diese Pruefung haette die Oberflaeche
 *       "unterwegs" gemeldet, obwohl nichts gesendet wurde. Eine falsche
 *       Erfolgsmeldung ist hier teurer als gar keine: man haelt die Mail
 *       fuer geprueft.
 * v1.0: Erste Fassung.
 *
 * Ein Knopf "Testmail senden" an JEDER Mail — im Kampagnen-Blatt
 * (member-ar-node-editor.js), in der Sequenz-Buehne (member-ar-seq-editor.js)
 * und in der Sequenz-Seite. Verschickt wird der Stand IM EDITOR, auch
 * ungespeichert.
 *
 * WARUM DIESELBE ANDOCKSTELLE WIE DIE VORSCHAU: der Knopf gehoert neben
 * "Vorschau ansehen" — beides prueft dieselbe Mail, nur einmal am Bildschirm
 * und einmal im echten Postfach. Deshalb dieselben Feld-Gruppen und dasselbe
 * Intervall-Muster (kein MutationObserver, CPU-Freeze).
 *
 * WARUM EIN EIGENES BLATT STATT prompt(): auf dem Telefon ist prompt() nicht
 * gestaltbar und die Adresse waere bei jedem Versand neu zu tippen. Die
 * zuletzt benutzte Adresse steht im localStorage.
 *
 * Backend: POST /member/autoresponder/testmail — legt keinen Kontakt und
 * keinen Lauf an, der Betreff bekommt sichtbar "[TEST]" vorangestellt.
 */
(function () {
  'use strict';

  var KEY = 'gl_ar_testmail';

  var SETS = [
    { body: 'f-body',        subject: 'f-subject',   url: 'f-cta_url',   text: 'f-cta_text' },
    { body: 'sq-body_html',  subject: 'sq-subject',  url: 'sq-cta_url',  text: 'sq-cta_text' },
    { body: 'sqp-body_html', subject: 'sqp-subject', url: 'sqp-cta_url', text: 'sqp-cta_text' }
  ];

  var A = '<!--glbody-->';
  var Z = '<!--/glbody-->';

  function val(id) {
    var el = id ? document.getElementById(id) : null;
    return el ? String(el.value || '') : '';
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function ok(m) { if (typeof Toast !== 'undefined' && Toast.success) Toast.success(m); }
  function err(m) { if (typeof Toast !== 'undefined' && Toast.error) Toast.error(m); }

  function saved() {
    try { return localStorage.getItem(KEY) || ''; } catch (e) { return ''; }
  }
  function remember(v) {
    try { localStorage.setItem(KEY, v); } catch (e) {}
  }

  function styles() {
    if (document.getElementById('gl-armtm-styles')) return;
    var css =
      '.gl-armtm-bar{margin-top:8px}' +
      '.gl-armtm-open{width:100%;box-sizing:border-box;min-height:44px;padding:11px;' +
        'border-radius:9px;font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit;' +
        'border:1px solid #e2e8f0;background:#fff;color:#334155}' +
      '.gl-armtm-bg{position:fixed;inset:0;z-index:10090;background:rgba(15,23,42,.5);' +
        'display:flex;align-items:center;justify-content:center;padding:20px 16px;' +
        'font-family:inherit}' +
      '.gl-armtm{background:#fff;width:100%;max-width:420px;border-radius:16px;padding:18px;' +
        'box-shadow:0 18px 50px rgba(15,23,42,.3);box-sizing:border-box}' +
      '.gl-armtm h3{margin:0 0 4px;font-size:15px;color:#0f172a}' +
      '.gl-armtm-sub{font-size:12px;color:#94a3b8;line-height:1.5;margin:0 0 14px;' +
        'overflow-wrap:anywhere}' +
      '.gl-armtm-in{width:100%;box-sizing:border-box;min-height:44px;padding:11px 12px;' +
        'font-size:15px;border:1px solid #e2e8f0;border-radius:9px;background:#fff;' +
        'color:#1e293b;font-family:inherit}' +
      '.gl-armtm-n{font-size:11.5px;color:#94a3b8;line-height:1.5;margin:9px 0 0}' +
      '.gl-armtm-row{display:flex;gap:8px;margin-top:15px}' +
      '.gl-armtm-row button{flex:1;min-height:44px;padding:12px;border-radius:9px;font-size:13px;' +
        'font-weight:700;cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;' +
        'background:#fff;color:#64748b}' +
      '.gl-armtm-row button.pri{background:#0891B2;color:#fff;border-color:#0891B2}' +
      '.gl-armtm-row button:disabled{opacity:.55;cursor:default}' +
      '@media(max-width:760px){.gl-armtm-bg{align-items:flex-end;padding:0}' +
        '.gl-armtm{border-radius:18px 18px 0 0;max-width:none}}' +
      'body.gl-ar-dark .gl-armtm-open{background:#0B1220;border-color:#1e2d4d;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-armtm{background:#111C33}' +
      'body.gl-ar-dark .gl-armtm h3{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-armtm-in,body.gl-ar-dark .gl-armtm-row button{background:#0B1220;' +
        'border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-armtm-row button.pri{background:#0891B2;border-color:#0891B2;color:#fff}';
    var s = document.createElement('style');
    s.id = 'gl-armtm-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Rumpf ohne die unsichtbaren Vorlagen-Markierungen. */
  function bodyOf(set) {
    return val(set.body).split(A).join('').split(Z).join('');
  }

  function post(payload) {
    if (typeof API !== 'undefined' && API.post) {
      return Promise.resolve(API.post('/member/autoresponder/testmail', payload));
    }
    var h = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
    var t = '';
    try {
      t = (typeof State !== 'undefined' && State && State.token)
        ? State.token : (localStorage.getItem('gl_token') || '');
    } catch (e) { t = ''; }
    if (t) h['Authorization'] = 'Bearer ' + t;
    return fetch('/api/v1/member/autoresponder/testmail', {
      method: 'POST', credentials: 'include', headers: h, body: JSON.stringify(payload)
    }).then(function (r) {
      return r.json().then(function (j) {
        if (!r.ok || (j && j.success === false)) {
          throw new Error((j && (j.message || j.error)) || 'Versand fehlgeschlagen');
        }
        return j || {};
      });
    });
  }

  function open(set) {
    styles();

    var subject = val(set.subject).trim();
    var body = bodyOf(set).trim();
    if (!subject || !body) {
      err('Betreff und Text ausf\u00fcllen, bevor du testest');
      return;
    }

    var bg = document.createElement('div');
    bg.className = 'gl-armtm-bg';
    bg.innerHTML =
      '<div class="gl-armtm">' +
        '<h3>\u2709\uFE0F Testmail senden</h3>' +
        '<p class="gl-armtm-sub">' + esc(subject) + '</p>' +
        '<input class="gl-armtm-in" id="gl-armtm-to" type="email" inputmode="email" ' +
          'autocomplete="email" placeholder="deine@adresse.de" value="' + esc(saved()) + '">' +
        '<p class="gl-armtm-n">Gesendet wird der Stand aus dem Editor \u2014 auch ungespeichert. ' +
          'Es entsteht kein Kontakt und keine Statistik. {name} steht beispielhaft ' +
          'f\u00fcr "Max".</p>' +
        '<div class="gl-armtm-row">' +
          '<button type="button" data-x="1">Abbrechen</button>' +
          '<button type="button" class="pri" data-go="1">Senden</button>' +
        '</div>' +
      '</div>';

    // Klicks bleiben in diesem Blatt: darunter liegen Node-Editor und
    // Sequenz-Buehne mit eigenen Schliess-Handlern.
    bg.addEventListener('click', function (e) {
      e.stopPropagation();
      var b = e.target.closest ? e.target.closest('button') : null;
      if (!b && e.target !== bg) return;
      if (!b || b.getAttribute('data-x')) { bg.remove(); return; }
      if (!b.getAttribute('data-go')) return;

      var input = bg.querySelector('#gl-armtm-to');
      var to = input ? input.value.trim() : '';
      if (!to || to.indexOf('@') < 1) { err('Bitte eine g\u00fcltige E-Mail eintragen'); return; }
      remember(to);

      b.disabled = true;
      b.textContent = 'Sendet \u2026';

      post({
        email: to,
        subject: subject,
        body_html: body,
        cta_url: val(set.url).trim(),
        cta_text: val(set.text).trim()
      }).then(function (r) {
        // Leere Antwort = Fehlschlag, siehe Kopf v1.1.
        if (r === null || r === undefined || r === false) {
          throw new Error('Testmail konnte nicht gesendet werden');
        }
        ok('Testmail unterwegs an ' + to);
        bg.remove();
      }).catch(function (e2) {
        err((e2 && e2.message) ? e2.message : 'Testmail konnte nicht gesendet werden');
        b.disabled = false;
        b.textContent = 'Senden';
      });
    });

    document.body.appendChild(bg);
    var f = bg.querySelector('#gl-armtm-to');
    if (f && !f.value) f.focus();
  }

  function attach(set) {
    var el = document.getElementById(set.body);
    if (!el || el.getAttribute('data-glmt') === '1') return;
    el.setAttribute('data-glmt', '1');
    styles();

    var bar = document.createElement('div');
    bar.className = 'gl-armtm-bar';
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'gl-armtm-open';
    b.textContent = '\u2709\uFE0F Testmail senden';
    b.onclick = function (e) { e.stopPropagation(); e.preventDefault(); open(set); };
    bar.appendChild(b);

    // v1.2: Der Knopf sitzt jetzt neben "Vorschau ansehen" (member-ar-mail-preview.js); hier nur, wenn dort keiner steht.
    setTimeout(function () {
      if (!document.querySelector('.gl-armv-test') && el.parentNode && document.body.contains(el)) el.parentNode.insertBefore(bar, el);
    }, 3000);
  }

  setInterval(function () {
    for (var i = 0; i < SETS.length; i++) attach(SETS[i]);
  }, 800);
})();
