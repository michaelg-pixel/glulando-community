/**
 * glulando.de — superadmin-wlc-start-patch.js v1.0 (12.08.2026)
 *
 * IMMER erreichbarer Start/Pause-Regler fuer Lead-Mail-Kampagnen.
 *
 * WARUM: In superadmin-wlc-leadmail.js haengt der Start-Button am
 * Statistik-Block, und der wird nur gerendert, wenn zum GEWAEHLTEN Webinar
 * bereits eine Kampagne existiert. Steht die Auswahl auf einem Webinar ohne
 * Kampagne (Voreinstellung ist das zuletzt angelegte, oft ein Test-Webinar),
 * fehlt der Button kommentarlos — es sieht aus, als gaebe es die Funktion
 * nicht. Diese Leiste sitzt dagegen fest unter der Kopfzeile des Sheets,
 * zeigt immer den Status und sagt im Zweifel, was noch fehlt.
 *
 * BEWUSST ADDITIV: Die Basisdatei bleibt unangetastet. Sie ist gross, und ein
 * Vollersatz nur fuer einen Button waere unnoetiges Risiko. Der eigene
 * Statistik-Button dort bleibt bestehen — doppelt ist hier harmlos, beide
 * rufen denselben Endpunkt.
 *
 * PLATZIERUNG: Als Geschwister VOR #wlcBody, nicht darin. Die Basisdatei
 * ueberschreibt #wlcBody.innerHTML bei jedem Webinar-Wechsel — eine Leiste
 * darin waere sofort wieder weg.
 *
 * DATENQUELLE: derselbe Endpunkt wie die Basis
 * (GET /{id}/leadmail). Kein Zugriff auf deren internen Zustand — der liegt
 * in einer IIFE und ist von aussen nicht erreichbar.
 *
 * TOKEN: State.token, wie in der Basisdatei. localStorage['access_token']
 * gibt es nicht — ohne Header antwortet die AuthMiddleware mit 401.
 *
 * Mobile-first: sticky unter der Kopfzeile, Touch-Ziel 48px, ein Button je
 * Zeile.
 */
(function () {
  'use strict';

  var BASE = '/api/v1/superadmin/webinars';
  var lastId = 0;
  var busy = false;

  var LABEL = {
    draft:   ['Entwurf',  '#f3f4f6', '#4b5563'],
    running: ['L\u00e4uft',    '#ecfdf5', '#047857'],
    paused:  ['Pausiert', '#fff7ed', '#c2410c'],
    done:    ['Fertig',   '#eff6ff', '#1d4ed8']
  };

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
    return d.innerHTML;
  }

  function toast(m, err) {
    if (window.Toast && window.Toast.show) { window.Toast.show(m, err ? 'error' : 'success'); return; }
    alert(m);
  }

  function pickId() {
    var el = document.getElementById('wlcPick');
    return el ? (parseInt(el.value, 10) || 0) : 0;
  }

  // ── Leiste einhaengen ───────────────────────────────────────────
  function ensureBar() {
    var sheet = document.getElementById('wlcSheet');
    if (!sheet) { lastId = 0; return null; }

    var bar = document.getElementById('wlcStartBar');
    if (bar) return bar;

    var body = document.getElementById('wlcBody');
    if (!body) return null;

    bar = document.createElement('div');
    bar.id = 'wlcStartBar';
    bar.style.cssText = 'position:sticky;top:66px;z-index:1;background:#fff;' +
      'border-bottom:1px solid #e5e7eb;padding:12px 16px';
    bar.innerHTML = '<div style="max-width:640px;margin:0 auto;color:#9ca3af;font-size:13px">' +
      'Status wird geladen \u2026</div>';
    body.parentNode.insertBefore(bar, body);
    return bar;
  }

  function paintInfo(bar, text, color) {
    bar.innerHTML = '<div style="max-width:640px;margin:0 auto;font-size:13px;line-height:1.5;color:' +
      (color || '#6b7280') + '">' + text + '</div>';
  }

  function refresh(id) {
    var bar = ensureBar();
    if (!bar) return;
    if (!id) { paintInfo(bar, 'Webinar w\u00e4hlen \u2026'); return; }

    req('GET', BASE + '/' + id + '/leadmail').then(function (res) {
      var b = document.getElementById('wlcStartBar');
      if (!b || pickId() !== id) return; // inzwischen umgeschaltet
      if (!res || res.success === false || !res.data) {
        paintInfo(b, 'Status konnte nicht geladen werden.', '#b91c1c');
        return;
      }
      render(b, id, res.data);
    }).catch(function () {
      var b = document.getElementById('wlcStartBar');
      if (b) paintInfo(b, 'Status konnte nicht geladen werden.', '#b91c1c');
    });
  }

  function render(bar, id, data) {
    var c = data.campaign;
    if (!c) {
      paintInfo(bar,
        '<strong style="color:#92400e">Noch keine Kampagne f\u00fcr dieses Webinar.</strong><br>' +
        'Erst unten Texte speichern, dann die CSV-Liste hochladen \u2014 danach kann gestartet werden.',
        '#92400e');
      bar.style.background = '#fffbeb';
      return;
    }
    bar.style.background = '#fff';

    var st = String(c.status || 'draft');
    var lab = LABEL[st] || LABEL.draft;
    var pending = (data.stats && data.stats.pending) || 0;
    var running = st === 'running';

    // Ohne offene Empfaenger lehnt der Server den Start ohnehin ab. Den
    // Button dann zu sperren ist ehrlicher als eine Fehlermeldung nach dem
    // Tippen.
    var canStart = pending > 0;

    var btn = running
      ? '<button id="wlcBarToggle" data-to="paused" style="' + btnCss('#b45309') + '">Kampagne pausieren</button>'
      : (canStart
          ? '<button id="wlcBarToggle" data-to="running" style="' + btnCss('#059669') + '">' +
            (st === 'done' ? 'Kampagne erneut starten' : 'Kampagne jetzt starten') + '</button>'
          : '<button disabled style="' + btnCss('#9ca3af') + ';cursor:not-allowed">Keine offenen Empf\u00e4nger</button>');

    bar.innerHTML =
      '<div style="max-width:640px;margin:0 auto">' +
        '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:9px">' +
          '<strong style="flex:1;min-width:120px;font-size:13.5px;color:#111827">' + esc(c.name || 'Kampagne') + '</strong>' +
          '<span style="background:' + lab[1] + ';color:' + lab[2] + ';padding:5px 11px;border-radius:20px;' +
          'font-size:12px;font-weight:800">' + lab[0] + '</span>' +
          '<span style="background:#eef2ff;color:#4338ca;padding:5px 11px;border-radius:20px;' +
          'font-size:12px;font-weight:800">offen: ' + pending + '</span>' +
        '</div>' + btn +
      '</div>';

    var t = document.getElementById('wlcBarToggle');
    if (t) t.addEventListener('click', function () { toggle(id, c.id, t.getAttribute('data-to')); });
  }

  function btnCss(bg) {
    return 'width:100%;border:0;border-radius:10px;padding:14px;font-size:15px;font-weight:800;' +
      'cursor:pointer;color:#fff;min-height:48px;background:' + bg;
  }

  function toggle(webinarId, campaignId, to) {
    if (busy) return;
    if (to === 'running' && !confirm('Kampagne jetzt starten? Der Versand beginnt innerhalb einer Minute.')) return;

    busy = true;
    var t = document.getElementById('wlcBarToggle');
    if (t) { t.disabled = true; t.textContent = 'Einen Moment \u2026'; }

    req('PATCH', BASE + '/leadmail/' + campaignId, { status: to }).then(function (r) {
      busy = false;
      if (r && r.success) {
        toast(r.message || 'OK');
        refresh(webinarId);
        // Basisdatei neu zeichnen lassen, damit deren Block dasselbe zeigt.
        var p = document.getElementById('wlcPick');
        if (p) p.dispatchEvent(new Event('change'));
      } else {
        toast((r && r.message) || 'Fehler', true);
        refresh(webinarId);
      }
    }).catch(function () {
      busy = false;
      toast('Verbindung fehlgeschlagen', true);
      refresh(webinarId);
    });
  }

  // Das Sheet baut die Auswahl erst nach dem Laden auf -> beobachten statt
  // einmalig zu binden. Nur bei ECHTEM Wechsel neu laden, sonst laeuft eine
  // Anfrage je Sekunde.
  function tick() {
    if (!document.getElementById('wlcSheet')) { lastId = 0; return; }
    ensureBar();
    var id = pickId();
    if (id !== lastId) { lastId = id; refresh(id); }
  }

  setInterval(tick, 900);
  document.addEventListener('DOMContentLoaded', tick);
  tick();
})();
