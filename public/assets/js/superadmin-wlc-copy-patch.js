/**
 * glulando.de — superadmin-wlc-copy-patch.js v1.0 (13.08.2026)
 *
 * Ergaenzt das Lead-Mail-Sheet um "Leads aus bestehender Kampagne
 * uebernehmen". Ohne diesen Weg begann jedes neue Webinar bei 0 Empfaengern,
 * obwohl dieselbe Liste bereits im System lag.
 *
 * ADDITIV, KEINE AENDERUNG an superadmin-wlc-leadmail.js. Die Karte wird vor
 * die CSV-Karte gesetzt, sobald das Sheet gerendert ist. Ankerpunkt ist der
 * Import-Button (#wlcImport) — ein stabiler Knoten mit fester ID, kein
 * Layout-Detail. Baut das Sheet neu (Webinarwechsel), verschwindet die Karte
 * mit und wird beim naechsten Durchlauf neu gesetzt.
 *
 * WARUM POLLING: das Basis-Script rendert per innerHTML ohne Event. Ein
 * MutationObserver auf dem Sheet waere praeziser, wuerde aber bei jedem
 * Tastendruck in den Textfeldern feuern. 800 ms sind hier guenstiger.
 *
 * Token aus State.token — dieselbe Quelle wie im Basis-Script. localStorage
 * ['access_token'] existiert nicht; ohne Header antwortet AuthMiddleware mit
 * "Nicht autorisiert".
 *
 * Mobile-first: gestapelte Felder, Touch-Ziele >= 44px.
 */
(function () {
  'use strict';

  var BASE = '/api/v1/superadmin/webinars';
  var IN = 'width:100%;padding:11px;border:1px solid #d1d5db;border-radius:9px;' +
           'font-size:15px;box-sizing:border-box';
  var LB = 'display:block;font-size:12px;font-weight:700;color:#374151;margin:0 0 5px';

  function authToken() {
    try { if (typeof State !== 'undefined' && State && State.token) return State.token; } catch (e) {}
    try { if (window.Auth && window.Auth.token) return window.Auth.token; } catch (e) {}
    return '';
  }

  function req(method, path, body) {
    var h = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
    var t = authToken();
    if (t) h['Authorization'] = 'Bearer ' + t;
    var opt = { method: method, headers: h, credentials: 'include' };
    if (body && method !== 'GET') opt.body = JSON.stringify(body);
    return fetch(path, opt).then(function (r) {
      return r.json().catch(function () {
        return { success: false, message: 'Unerwartete Antwort (HTTP ' + r.status + ')' };
      });
    });
  }

  function esc(s) {
    var d = document.createElement('span');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function toast(m, err) {
    if (window.Toast && window.Toast.show) { window.Toast.show(m, err ? 'error' : 'success'); return; }
    alert(m);
  }

  function webinarId() {
    var el = document.getElementById('wlcPick');
    return el ? parseInt(el.value, 10) || 0 : 0;
  }

  // ── Karte einsetzen ─────────────────────────────────────────────
  function mount() {
    if (document.getElementById('wlcSrcCard')) return;
    var anchor = document.getElementById('wlcImport');
    if (!anchor) return;
    var uploadCard = anchor.parentNode;
    if (!uploadCard || !uploadCard.parentNode) return;

    var id = webinarId();
    if (!id) return;

    var box = document.createElement('div');
    box.id = 'wlcSrcCard';
    box.style.cssText = 'background:#fff;border:1px solid #e5e7eb;border-radius:12px;' +
      'padding:14px;margin-bottom:12px';
    box.innerHTML =
      '<label style="' + LB + '">Leads aus bestehender Kampagne \u00fcbernehmen</label>' +
      '<div id="wlcSrcSlot" style="font-size:13px;color:#9ca3af">L\u00e4dt \u2026</div>';

    uploadCard.parentNode.insertBefore(box, uploadCard);
    loadSources(id);
  }

  function loadSources(id) {
    req('GET', BASE + '/' + id + '/leadmail/sources').then(function (res) {
      var slot = document.getElementById('wlcSrcSlot');
      if (!slot) return;

      if (!res || res.success === false) {
        slot.innerHTML = '<span style="color:#b91c1c">' +
          esc((res && res.message) || 'Kampagnen konnten nicht geladen werden.') + '</span>';
        return;
      }

      var list = (res.data && res.data.sources) || [];
      if (!list.length) {
        slot.innerHTML = '<span style="color:#6b7280;line-height:1.5">' +
          'Es gibt in dieser Community noch keine andere Kampagne mit Empf\u00e4ngern. ' +
          'Nutze den CSV-Upload unten.</span>';
        return;
      }

      var opts = list.map(function (s) {
        var label = s.name || ('Kampagne ' + s.id);
        if (s.webinar) label += ' \u2014 ' + s.webinar;
        label += ' (' + s.count + ' Kontakte)';
        return '<option value="' + s.id + '">' + esc(label) + '</option>';
      }).join('');

      slot.innerHTML =
        '<select id="wlcSrcPick" style="' + IN + ';background:#fff;margin-bottom:10px">' + opts + '</select>' +
        '<button id="wlcSrcBtn" style="width:100%;background:#0f766e;color:#fff;border:0;' +
        'border-radius:10px;padding:14px;font-size:15px;font-weight:700;cursor:pointer">' +
        '\u00dcbernehmen</button>' +
        '<p style="font-size:12px;color:#6b7280;line-height:1.5;margin:9px 0 0">' +
        'Abgemeldete, gesperrte und bereits f\u00fcr dieses Webinar angemeldete Adressen ' +
        'werden dabei automatisch aussortiert \u2014 dieselbe Pr\u00fcfung wie beim CSV-Upload.</p>' +
        '<div id="wlcSrcReport" style="margin-top:10px"></div>';

      var btn = document.getElementById('wlcSrcBtn');
      if (btn) btn.addEventListener('click', doCopy);
    }).catch(function () {
      var slot = document.getElementById('wlcSrcSlot');
      if (slot) slot.innerHTML = '<span style="color:#b91c1c">Kampagnen konnten nicht geladen werden.</span>';
    });
  }

  function doCopy() {
    var pick = document.getElementById('wlcSrcPick');
    var btn = document.getElementById('wlcSrcBtn');
    var id = webinarId();
    if (!pick || !btn || !id) return;

    var src = parseInt(pick.value, 10) || 0;
    if (!src) return;

    var label = pick.options[pick.selectedIndex] ? pick.options[pick.selectedIndex].text : '';
    if (!window.confirm('Leads aus \u201e' + label + '\u201c \u00fcbernehmen?')) return;

    btn.disabled = true;
    btn.textContent = 'Wird \u00fcbernommen \u2026';

    req('POST', BASE + '/' + id + '/leadmail/copy', { source_campaign_id: src })
      .then(function (r) {
        var rep = document.getElementById('wlcSrcReport');
        if (r && r.success) {
          toast('\u00dcbernahme fertig');
          if (rep) {
            rep.innerHTML = '<div style="background:#ecfdf5;border:1px solid #a7f3d0;' +
              'border-radius:10px;padding:13px 15px;font-size:13.5px;line-height:1.55;' +
              'color:#065f46">' + esc(r.message) + '</div>';
          }
          // Statistik-Karte neu aufbauen lassen: Webinar-Auswahl feuern.
          setTimeout(function () {
            var el = document.getElementById('wlcPick');
            if (el) el.dispatchEvent(new Event('change'));
          }, 1500);
        } else {
          toast((r && r.message) || 'Fehler', true);
          btn.disabled = false;
          btn.textContent = '\u00dcbernehmen';
        }
      })
      .catch(function () {
        toast('\u00dcbernahme fehlgeschlagen', true);
        btn.disabled = false;
        btn.textContent = '\u00dcbernehmen';
      });
  }

  setInterval(mount, 800);
  document.addEventListener('DOMContentLoaded', mount);
})();
