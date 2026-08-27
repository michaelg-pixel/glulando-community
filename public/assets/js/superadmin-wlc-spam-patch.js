/**
 * superadmin-wlc-spam-patch.js v1.0 (27.08.2026)
 *
 * Spam-Ampel je Mail im Lead-Mail-Sheet (superadmin-wlc-leadmail.js).
 *
 * WARUM AUSGERECHNET HIER: das sind Kaltmails an eine importierte Liste,
 * gesendet ueber unsere eigene Absenderdomain. Ein schlechter Text kostet
 * hier nicht eine Kampagne, sondern den Ruf der Domain — und damit auch
 * die Zustellung aller anderen Mails. Ein Hinweis VOR dem Speichern ist
 * an keiner Stelle mehr wert als an dieser.
 *
 * Backend: POST /member/mail/spamcheck (MailSpamScoreService) — derselbe
 * Endpunkt wie im Autoresponder und in der Rundmail. Er haengt nur an der
 * Anmeldung, nicht an einer Rolle, deshalb ist er auch im SuperAdmin
 * erreichbar.
 *
 * ADDITIV: eigenes Blatt, kein Eingriff in superadmin-wlc-leadmail.js. Die
 * Datei baut ihre Mailkarten bei jedem Laden neu auf; der Waechter findet
 * die Textfelder ueber [data-f="html"] wieder und haengt sich an. Faellt
 * er aus, bleibt das Sheet unveraendert benutzbar.
 *
 * DIE AMPEL BLEIBT SICHTBAR, auch wenn die Karte auf "Vorschau"
 * umschaltet und die Textarea versteckt wird — sie haengt daneben, nicht
 * darin.
 *
 * Kein MutationObserver — Intervall mit Wachflagge am Feld selbst.
 */
(function () {
  'use strict';

  var DELAY = 1200;

  function esc(s) {
    var d = document.createElement('span');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  function styles() {
    if (document.getElementById('gl-wsp-styles')) return;
    var css =
      '.gl-wsp{margin-top:9px;padding:10px 13px;border:1px solid #e5e7eb;border-radius:9px;' +
        'background:#fff;font-size:12.5px;line-height:1.5;color:#6b7280;' +
        'font-family:-apple-system,BlinkMacSystemFont,sans-serif}' +
      '.gl-wsp-t{display:flex;align-items:center;gap:8px;flex-wrap:wrap}' +
      '.gl-wsp-d{width:10px;height:10px;border-radius:50%;background:#d1d5db;flex-shrink:0}' +
      '.gl-wsp-l{font-weight:700;color:#374151;font-size:13px}' +
      '.gl-wsp-s{font-size:11.5px;color:#9ca3af}' +
      '.gl-wsp.good{background:#ecfdf5;border-color:#a7f3d0}' +
      '.gl-wsp.good .gl-wsp-d{background:#059669}.gl-wsp.good .gl-wsp-l{color:#047857}' +
      '.gl-wsp.warn{background:#fffbeb;border-color:#fde68a}' +
      '.gl-wsp.warn .gl-wsp-d{background:#d97706}.gl-wsp.warn .gl-wsp-l{color:#b45309}' +
      '.gl-wsp.bad{background:#fef2f2;border-color:#fecaca}' +
      '.gl-wsp.bad .gl-wsp-d{background:#dc2626}.gl-wsp.bad .gl-wsp-l{color:#b91c1c}' +
      '.gl-wsp ul{margin:8px 0 0;padding-left:18px;color:#4b5563}' +
      '.gl-wsp li{margin-bottom:3px}';
    var s = document.createElement('style');
    s.id = 'gl-wsp-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function note(box, text) {
    box.className = 'gl-wsp';
    box.innerHTML = '<div class="gl-wsp-t"><span class="gl-wsp-d"></span>' +
      '<span class="gl-wsp-s">' + esc(text) + '</span></div>';
  }

  async function run(box, ta, sub) {
    if (!ta.isConnected) return;
    var body = ta.value || '';
    var subject = sub ? (sub.value || '') : '';

    if (!body.trim() && !subject.trim()) {
      note(box, 'Spam-Pr\u00fcfung startet, sobald Text da ist.');
      box._last = '';
      return;
    }
    var key = subject + '\u0000' + body;
    if (key === box._last) return;
    box._last = key;

    note(box, 'Wird gepr\u00fcft \u2026');

    var res = null;
    try {
      res = await API.post('/member/mail/spamcheck', { subject: subject, body_html: body });
    } catch (e) { res = null; }

    if (!box.isConnected) return;
    if (!res || typeof res.score === 'undefined') {
      note(box, 'Spam-Pr\u00fcfung gerade nicht m\u00f6glich.');
      box._last = '';
      return;
    }

    var st = res.stats || {};
    var html = '<div class="gl-wsp-t"><span class="gl-wsp-d"></span>' +
      '<span class="gl-wsp-l">' + esc(res.label || '') + '</span>' +
      '<span class="gl-wsp-s">\u00b7 ' + (st.words || 0) + ' W\u00f6rter \u00b7 ' +
      (st.links || 0) + ' Links</span></div>';

    if (res.issues && res.issues.length) {
      html += '<ul>';
      res.issues.forEach(function (i) {
        html += '<li><strong>' + esc(i.title) + '</strong> \u2014 ' + esc(i.hint) + '</li>';
      });
      html += '</ul>';
    }

    box.className = 'gl-wsp ' + (res.level || '');
    box.innerHTML = html;
  }

  function attach(ta) {
    if (ta.getAttribute('data-glwsp') === '1') return;
    ta.setAttribute('data-glwsp', '1');
    styles();

    var i = ta.getAttribute('data-i');
    var sub = document.querySelector('[data-f="subject"][data-i="' + i + '"]');

    var box = document.createElement('div');
    box.className = 'gl-wsp';
    box._last = '';
    ta.insertAdjacentElement('afterend', box);

    var t = null;
    var kick = function () {
      clearTimeout(t);
      t = setTimeout(function () { run(box, ta, sub); }, DELAY);
    };
    ta.addEventListener('input', kick);
    if (sub) sub.addEventListener('input', kick);

    // Die Vorgabetexte stehen beim Aufbau schon drin — einmal direkt
    // pruefen, damit die Ampel nicht leer wartet.
    setTimeout(function () { run(box, ta, sub); }, 500);
  }

  setInterval(function () {
    var list = document.querySelectorAll('#wlcSheet textarea[data-f="html"]');
    for (var i = 0; i < list.length; i++) attach(list[i]);
  }, 900);
})();
