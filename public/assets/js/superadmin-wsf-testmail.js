/**
 * glulando.de — superadmin-wsf-testmail.js v1.0 (11.08.2026)
 *
 * Test-Versand im Workshop-Funnel-Sheet: eine feste Test-Adresse hinterlegen
 * und alle Mails (Funnel + Lead-Mail-Kampagne) einzeln oder am Stueck an sich
 * selbst schicken. Ersetzt den bisherigen Weg ueber eine CSV mit der eigenen
 * Adresse — der legt echte Empfaenger an und verfaelscht die Statistik.
 *
 * ADDITIV: superadmin-wsf-funnel.js wird nicht angefasst. Die Karte wird nach
 * dem Rendern in #wsfMain eingehaengt und bei jedem Neu-Rendern (Webinar-
 * Wechsel, Speichern) erneut gesetzt. Deshalb ein Tick statt eines einmaligen
 * Hooks: das Sheet baut sein Innenleben mehrfach neu auf.
 *
 * Mobile-first: gestapelte Felder, Buttons >= 44px, keine feste Breite.
 */
(function () {
  'use strict';

  var BASE = '/api/v1/superadmin/webinars';
  var busy = false;

  function token() {
    try {
      if (typeof State !== 'undefined' && State && State.token) return State.token;
      if (typeof window.getValidToken === 'function') return window.getValidToken() || '';
      return localStorage.getItem('gl_token') || '';
    } catch (e) { return ''; }
  }

  function req(method, path, body) {
    var opt = {
      method: method,
      credentials: 'include',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }
    };
    var t = token();
    if (t) opt.headers['Authorization'] = 'Bearer ' + t;
    if (body) opt.body = JSON.stringify(body);
    return fetch(path, opt).then(function (r) { return r.json(); });
  }

  function esc(s) {
    var d = document.createElement('span');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  function toast(msg, err) {
    if (window.Toast && window.Toast.show) { window.Toast.show(msg, err ? 'error' : 'success'); return; }
    alert(msg);
  }

  function wid() {
    var p = document.getElementById('wsfPick');
    return p ? (parseInt(p.value, 10) || 0) : 0;
  }

  // ── Karte einhaengen ────────────────────────────────────────────
  function tick() {
    var main = document.getElementById('wsfMain');
    if (!main || !main.querySelector('#wsfSaveSeq')) return;

    var id = wid();
    if (!id) return;

    var card = document.getElementById('wsfTestCard');
    if (card && card.getAttribute('data-wid') === String(id)) return;
    if (card) card.remove();

    card = document.createElement('div');
    card.id = 'wsfTestCard';
    card.setAttribute('data-wid', String(id));
    card.style.cssText = 'background:#fff;border:1px solid #e5e7eb;border-radius:12px;' +
      'padding:14px;margin-bottom:12px';
    card.innerHTML = '<p style="margin:0;color:#9ca3af;font-size:13px">Test-Versand \u2026</p>';

    // Direkt unter die Sequenz-Karte — dort sucht man Einstellungen zuerst.
    if (main.children.length > 1) main.insertBefore(card, main.children[1]);
    else main.appendChild(card);

    card.addEventListener('click', onClick);
    load(id, card);
  }

  function load(id, card) {
    req('GET', BASE + '/' + id + '/testmail').then(function (res) {
      if (!document.body.contains(card)) return;
      var d = (res && res.data) || {};
      render(card, d.email || '', d.mails || []);
    }).catch(function () {
      if (document.body.contains(card)) {
        card.innerHTML = '<p style="margin:0;color:#b91c1c;font-size:13px">Test-Versand konnte nicht geladen werden.</p>';
      }
    });
  }

  function render(card, email, mails) {
    var rows = mails.map(function (m, i) {
      return '<div style="display:flex;align-items:center;gap:8px;padding:9px 0;border-top:1px solid #f3f4f6">' +
        '<div style="flex:1;min-width:0">' +
          '<div style="font-size:13px;font-weight:700;color:#111827;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' +
            esc(m.subject) + '</div>' +
          '<div style="font-size:11.5px;color:#6b7280;margin-top:2px">' + esc(m.label) + '</div>' +
        '</div>' +
        '<button type="button" data-tm-one="' + i + '" style="min-height:44px;padding:0 14px;' +
        'background:#eef2ff;color:#4338ca;border:0;border-radius:9px;font-size:13px;font-weight:700;' +
        'cursor:pointer;flex:0 0 auto">Senden</button>' +
      '</div>';
    }).join('');

    card.innerHTML =
      '<div style="display:flex;align-items:center;gap:8px;margin-bottom:10px">' +
        '<strong style="flex:1;font-size:14px;color:#111827">\u2709\uFE0F Test-Versand</strong>' +
        '<span style="font-size:11px;background:#f3f4f6;color:#374151;padding:4px 9px;border-radius:20px;font-weight:700">' +
          mails.length + ' Mail' + (mails.length === 1 ? '' : 's') + '</span>' +
      '</div>' +
      '<input id="wsfTestMail" type="email" inputmode="email" autocomplete="email" ' +
      'placeholder="deine@adresse.de" value="' + esc(email) + '" ' +
      'style="width:100%;padding:12px;border:1px solid #d1d5db;border-radius:9px;font-size:15px;' +
      'box-sizing:border-box;margin-bottom:8px">' +
      '<button type="button" data-tm-all="1" style="width:100%;min-height:44px;background:#10b981;' +
      'color:#fff;border:0;border-radius:10px;font-size:15px;font-weight:700;cursor:pointer">' +
      'Alle Test-Mails an mich senden</button>' +
      '<p style="font-size:11.5px;color:#9ca3af;line-height:1.5;margin:9px 0 0">' +
      'Adresse wird gespeichert. Es entstehen keine Empf\u00e4nger und keine L\u00e4ufe. ' +
      'Platzhalter werden ersetzt \u2014 klickbare Token-Links nur, wenn diese Adresse ' +
      'selbst zum Webinar angemeldet ist.</p>' +
      (rows ? '<div style="margin-top:10px">' + rows + '</div>'
            : '<p style="font-size:12.5px;color:#b45309;margin:10px 0 0">Noch keine Mail-Texte gespeichert.</p>');
  }

  // ── Versand ─────────────────────────────────────────────────────
  function onClick(ev) {
    var b = ev.target && ev.target.closest ? ev.target.closest('[data-tm-all],[data-tm-one]') : null;
    if (!b) return;
    ev.preventDefault();
    if (busy) return;

    var input = document.getElementById('wsfTestMail');
    var mail = input ? input.value.trim() : '';
    if (!mail || mail.indexOf('@') < 1) { toast('Bitte eine g\u00fcltige E-Mail eintragen.', true); return; }

    var id = wid();
    if (!id) return;

    var body = { email: mail, source: 'all' };
    var one = b.getAttribute('data-tm-one');
    if (one !== null) body.index = parseInt(one, 10);

    busy = true;
    var label = b.textContent;
    b.textContent = 'Sendet \u2026';
    b.disabled = true;

    req('POST', BASE + '/' + id + '/testmail', body).then(function (r) {
      toast((r && r.message) || (r && r.success ? 'Verschickt' : 'Fehler'), !(r && r.success));
    }).catch(function () {
      toast('Versand fehlgeschlagen.', true);
    }).then(function () {
      busy = false;
      b.disabled = false;
      b.textContent = label;
    });
  }

  setInterval(function () {
    if (document.getElementById('wsfSheet')) tick();
  }, 900);
})();
