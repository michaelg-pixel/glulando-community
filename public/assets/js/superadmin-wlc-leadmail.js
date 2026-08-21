/**
 * glulando.de — superadmin-wlc-leadmail.js v1.7 (21.08.2026)
 *
 * Lead-Mail-Kampagnen im SuperAdmin: CSV-Liste hochladen, Sequenz pflegen,
 * starten/pausieren.
 *
 * v1.7: Badge "gestoppt" aus der Statistik-Zeile entfernt. Der Wert
 *   (stopped + failed) beschreibt Empfaenger, die aus der Sequenz
 *   genommen wurden — er gehoert nicht in dieselbe Reihe wie Liste,
 *   gesendet, geoeffnet, Klicks und angemeldet, weil er keine Stufe
 *   desselben Trichters ist und die Zeile nur unruhig macht.
 *
 * v1.6: Die Ziel-Seite aller Buttons ist ein EINGABEFELD, kein fester Text
 *   mehr. Nicht jeder Workshop meldet ueber /webinarraum/{slug} an — bei
 *   OptinPilot laeuft die Anmeldung ueber eine eigene Partnerseite. Leer
 *   lassen = automatischer Webinarraum-Link (steht als Platzhalter drin).
 *   Die Vorschau der Mails zieht den Wert live nach, damit man vor dem
 *   Speichern sieht, wohin der Button zeigt.
 *
 * v1.4: + Mail-Vorschau. Je Mail zwei Ansichten, Vorschau ist die
 *   Voreinstellung — der rohe HTML-Block war zum Pruefen unbrauchbar.
 *   Gerendert wird in einem <iframe sandbox=""> : ohne Skripte, ohne
 *   Formulare, ohne Zugriff auf die Admin-Seite. Das ist hier keine
 *   Formalie — der Inhalt kann aus einer fremden Vorlage stammen, und die
 *   Seite drumherum ist ein eingeloggtes Superadmin-Dashboard.
 *   srcdoc wird als Property gesetzt, nicht als Attribut im HTML-String:
 *   sonst muesste die komplette Mail attributsicher maskiert werden.
 *
 * v1.5: FIX "Nicht autorisiert". Der Token steht in State.token, nicht in
 *   localStorage["access_token"] — ohne Header lehnt AuthMiddleware jede
 *   Anfrage ab. Betrifft ALLE Aufrufe des Sheets, nicht nur die Liste.
 *
 * v1.3: Webinar-Auswahl aus /leadmail/webinars statt aus der allgemeinen
 *   Liste — die filtert auf die im Community-Switcher gewaehlte Community.
 * v1.2: + Bedingung je Mail (always / no_open / no_click).
 * v1.0.1: esc() maskiert auch Anfuehrungszeichen.
 *
 * BEWUSST OHNE DOM-KOPPLUNG an superadmin-webinars.js — ein injizierter
 * Button in fremden Karten bricht bei jeder Layout-Aenderung dort.
 *
 * ZEICHENSATZ: deutsche Excel-Exporte sind haeufig Windows-1252, nicht UTF-8.
 * Findet der Reader beim UTF-8-Lesen ein Ersatzzeichen, liest er erneut als
 * windows-1252. Sonst landen Umlaute verstuemmelt in der Anrede.
 *
 * Mobile-first: Vollbild-Sheet, gestapelte Felder, Touch-Ziele >= 44px.
 */
(function () {
  'use strict';

  var BASE = '/api/v1/superadmin/webinars';
  var st = { webinars: [], webinarId: null, data: null, csv: '' };

  var COND = [
    ['always',   'Immer senden'],
    ['no_open',  'Nur wenn nicht ge\u00f6ffnet'],
    ['no_click', 'Nur wenn nicht geklickt']
  ];

  // Beispielwerte fuer die Vorschau.
  var DEMO_NAME = 'Maria';

  /**
   * Eigener Fetch statt API.request(): der Wrapper liefert nur data.data
   * zurueck und verschluckt success/message. Der Import-Report ("412
   * importiert, 38 bereits angemeldet, ...") steckt aber genau in message.
   *
   * Token kommt aus State.token — dieselbe Quelle wie api-resilience-patch.
   * Frueher stand hier localStorage['access_token']; den Schluessel gibt es
   * nicht, also ging gar kein Authorization-Header raus -> "Nicht autorisiert".
   * Zusaetzlich EIN Refresh-Versuch bei 401, danach aufgeben.
   */
  function authToken() {
    try { if (typeof State !== 'undefined' && State && State.token) return State.token; } catch (e) {}
    try { if (window.Auth && window.Auth.token) return window.Auth.token; } catch (e) {}
    return '';
  }

  function req(method, path, body, retried) {
    var h = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
    var t = authToken();
    if (t) h['Authorization'] = 'Bearer ' + t;
    var opt = { method: method, headers: h, credentials: 'include' };
    if (body && method !== 'GET') opt.body = JSON.stringify(body);

    return fetch(path, opt).then(function (r) {
      return r.json().catch(function () {
        return { success: false, message: 'Unerwartete Antwort (HTTP ' + r.status + ')' };
      }).then(function (j) {
        if (r.status === 401 && !retried && typeof API !== 'undefined'
            && API && typeof API.refreshToken === 'function') {
          return API.refreshToken().then(function (ok) {
            if (!ok) return j;
            return req(method, path, body, true);
          }).catch(function () { return j; });
        }
        return j;
      });
    });
  }

  // Auch Quotes maskieren — die Werte landen in value="…"-Attributen.
  function esc(s) {
    var d = document.createElement('span');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function toast(m, err) {
    if (window.Toast && window.Toast.show) { window.Toast.show(m, err ? 'error' : 'success'); return; }
    alert(m);
  }

  var IN = 'width:100%;padding:11px;border:1px solid #d1d5db;border-radius:9px;font-size:15px;box-sizing:border-box';
  var LB = 'display:block;font-size:12px;font-weight:700;color:#374151;margin:0 0 5px';
  var TAB = 'border:1px solid #d1d5db;background:#fff;color:#374151;border-radius:8px;' +
            'padding:8px 14px;font-size:13px;font-weight:700;cursor:pointer;min-height:38px';
  var TAB_ON = 'border:1px solid #4f46e5;background:#4f46e5;color:#fff;border-radius:8px;' +
               'padding:8px 14px;font-size:13px;font-weight:700;cursor:pointer;min-height:38px';

  function card(inner) {
    return '<div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px;margin-bottom:12px">' + inner + '</div>';
  }

  function notice(text, color, bg, border) {
    return '<div style="background:' + bg + ';border:1px solid ' + border + ';border-radius:10px;' +
      'padding:13px 15px;font-size:13.5px;line-height:1.55;color:' + color + '">' + text + '</div>';
  }

  // ── Einstieg ────────────────────────────────────────────────────
  function mountEntry() {
    var onPage = location.pathname.indexOf('/superadmin/webinars') === 0;
    var b = document.getElementById('wlcEntry');
    if (!onPage) { if (b) b.remove(); return; }
    if (b) return;

    b = document.createElement('button');
    b.id = 'wlcEntry';
    b.type = 'button';
    b.textContent = '\u2709\uFE0F Lead-Mails';
    b.style.cssText = 'position:fixed;right:16px;bottom:calc(78px + env(safe-area-inset-bottom));' +
      'z-index:9000;background:#4f46e5;color:#fff;border:0;border-radius:50px;padding:14px 22px;' +
      'font-size:15px;font-weight:800;cursor:pointer;min-height:48px;' +
      'box-shadow:0 8px 24px -6px rgba(79,70,229,.55)';
    b.addEventListener('click', openSheet);
    document.body.appendChild(b);
  }

  function openSheet() {
    var w = document.createElement('div');
    w.id = 'wlcSheet';
    w.style.cssText = 'position:fixed;inset:0;z-index:9500;background:#f4f4f5;overflow-y:auto;' +
      '-webkit-overflow-scrolling:touch;font-family:-apple-system,BlinkMacSystemFont,sans-serif';
    w.innerHTML =
      '<div style="position:sticky;top:0;background:#fff;border-bottom:1px solid #e5e7eb;padding:14px 16px;' +
      'display:flex;align-items:center;gap:12px;z-index:2">' +
        '<strong style="flex:1;font-size:16px;color:#111827">Lead-Mails zum Workshop</strong>' +
        '<button id="wlcClose" style="border:0;background:#f3f4f6;border-radius:8px;width:38px;height:38px;' +
        'font-size:20px;cursor:pointer;color:#374151">&times;</button>' +
      '</div>' +
      '<div id="wlcBody" style="padding:16px;max-width:640px;margin:0 auto">' +
      '<p style="color:#9ca3af">L\u00e4dt \u2026</p></div>';
    document.body.appendChild(w);
    document.getElementById('wlcClose').addEventListener('click', function () { w.remove(); });

    req('GET', BASE + '/leadmail/webinars').then(function (res) {
      if (!res || res.success === false) {
        document.getElementById('wlcBody').innerHTML = notice(
          esc((res && res.message) || 'Die Webinare konnten nicht geladen werden.'),
          '#991b1b', '#fef2f2', '#fecaca');
        return;
      }
      var list = (res.data && res.data.webinars) || [];
      st.webinars = Array.isArray(list) ? list : [];
      renderPicker();
    }).catch(function () {
      document.getElementById('wlcBody').innerHTML = notice(
        'Die Webinare konnten nicht geladen werden. Bitte Seite neu laden.',
        '#991b1b', '#fef2f2', '#fecaca');
    });
  }

  function renderPicker() {
    if (!st.webinars.length) {
      document.getElementById('wlcBody').innerHTML = notice(
        '<strong>Noch kein Webinar vorhanden.</strong><br>' +
        'Lege zuerst unter <em>Webinare</em> ein Evergreen-Webinar an \u2014 die Lead-Mails ' +
        'brauchen ein Webinar als Bezug.',
        '#78350f', '#fffbeb', '#fde68a');
      return;
    }

    // Community nur anzeigen, wenn mehrere im Spiel sind — sonst nur Rauschen.
    var multi = false, first = st.webinars[0].webapp_id;
    for (var i = 1; i < st.webinars.length; i++) {
      if (st.webinars[i].webapp_id !== first) { multi = true; break; }
    }

    var opts = st.webinars.map(function (w) {
      var label = w.title || ('Webinar ' + w.id);
      if (multi && w.community) label += ' \u2014 ' + w.community;
      return '<option value="' + w.id + '">' + esc(label) + '</option>';
    }).join('');

    document.getElementById('wlcBody').innerHTML =
      '<label style="' + LB + '">Webinar</label>' +
      '<select id="wlcPick" style="' + IN + ';background:#fff">' + opts + '</select>' +
      '<div id="wlcMain" style="margin-top:18px"></div>';
    document.getElementById('wlcPick').addEventListener('change', load);
    load();
  }

  function load() {
    var el = document.getElementById('wlcPick');
    var id = el ? parseInt(el.value, 10) : 0;
    if (!id) return;
    st.webinarId = id;
    st.csv = '';
    document.getElementById('wlcMain').innerHTML = '<p style="color:#9ca3af">L\u00e4dt \u2026</p>';
    req('GET', BASE + '/' + id + '/leadmail').then(function (res) {
      if (!res || res.success === false || !res.data) {
        document.getElementById('wlcMain').innerHTML = notice(
          esc((res && res.message) || 'Fehler beim Laden.'), '#991b1b', '#fef2f2', '#fecaca');
        return;
      }
      st.data = res.data;
      render();
    }).catch(function () {
      document.getElementById('wlcMain').innerHTML = notice(
        'Fehler beim Laden.', '#991b1b', '#fef2f2', '#fecaca');
    });
  }

  function steps() {
    var d = st.data;
    if (!d) return [];
    var s = (d.campaign && d.campaign.steps && d.campaign.steps.length) ? d.campaign.steps : d.defaults;
    return s || [];
  }

  /** Automatisch gebauter Webinarraum-Link (Fallback, wenn Feld leer). */
  function defaultUrl() {
    var w = st.data && st.data.webinar;
    return (w && (w.landing_default || w.landing_url)) || '';
  }

  /** Eigener Wert im Feld gewinnt — sonst der gespeicherte bzw. Standard. */
  function customUrl() {
    return (st.data && st.data.campaign && st.data.campaign.landing_url) || '';
  }

  function landingUrl() {
    var el = document.getElementById('wlcLanding');
    if (el) {
      var v = el.value.trim();
      return v || defaultUrl();
    }
    return customUrl() || defaultUrl();
  }

  function webinarTitle() {
    return (st.data && st.data.webinar && st.data.webinar.title) || '';
  }

  /** Platzhalter mit Beispielwerten fuellen (nur fuer die Vorschau). */
  function fill(text) {
    return String(text == null ? '' : text)
      .split('{{name}}').join(DEMO_NAME)
      .split('{{titel}}').join(webinarTitle())
      .split('{{cta_url}}').join(landingUrl());
  }

  function render() {
    var d = st.data;
    if (!d) return;
    var c = d.campaign;
    var running = !!(c && c.status === 'running');
    var stats = d.stats || {};

    var head = card(
      '<label style="' + LB + '">Name</label>' +
      '<input id="wlcName" value="' + esc(c ? c.name : '') + '" style="' + IN + ';margin-bottom:12px">' +
      '<div style="display:flex;gap:8px;margin-bottom:12px">' +
        '<div style="flex:1"><label style="' + LB + '">Versand ab</label>' +
        '<input id="wlcFrom" type="number" min="0" max="23" value="' + (c ? c.send_from_hour : 9) + '" style="' + IN + '"></div>' +
        '<div style="flex:1"><label style="' + LB + '">bis (Uhr)</label>' +
        '<input id="wlcTo" type="number" min="0" max="23" value="' + (c ? c.send_to_hour : 20) + '" style="' + IN + '"></div>' +
        '<div style="flex:1"><label style="' + LB + '">Mails/Std</label>' +
        '<input id="wlcLimit" type="number" min="10" max="2000" value="' + (c ? c.hourly_limit : 120) + '" style="' + IN + '"></div>' +
      '</div>' +
      '<button id="wlcSave" style="width:100%;background:#4f46e5;color:#fff;border:0;border-radius:10px;' +
      'padding:14px;font-size:15px;font-weight:700;cursor:pointer">Texte &amp; Einstellungen speichern</button>'
    );

    // "gestoppt" (stopped + failed) bewusst nicht in dieser Reihe — siehe v1.7.
    var statsHtml = c ? card(
      '<div style="display:flex;flex-wrap:wrap;gap:8px;font-size:13px">' +
        pill('Liste', c.total, '#f3f4f6', '#374151') +
        pill('offen', stats.pending, '#eef2ff', '#4338ca') +
        pill('gesendet', c.sent, '#ecfdf5', '#047857') +
        pill('ge\u00f6ffnet', d.opens, '#f0f9ff', '#0369a1') +
        pill('Klicks', d.clicks, '#f5f3ff', '#6d28d9') +
        pill('angemeldet', c.converted, '#fef3c7', '#92400e') +
      '</div>' +
      '<button id="wlcToggle" style="width:100%;margin-top:12px;border:0;border-radius:10px;padding:14px;' +
      'font-size:15px;font-weight:700;cursor:pointer;color:#fff;background:' + (running ? '#b45309' : '#059669') + '">' +
      (running ? 'Kampagne pausieren' : 'Kampagne starten') + '</button>'
    ) : '';

    var link = card(
      '<label style="' + LB + '">Ziel aller Buttons \u2014 die Anmeldeseite</label>' +
      '<input id="wlcLanding" type="url" inputmode="url" autocapitalize="off" spellcheck="false" ' +
      'value="' + esc(customUrl()) + '" placeholder="' + esc(defaultUrl()) + '" style="' + IN + '">' +
      '<div style="font-size:12px;color:#6b7280;margin:8px 0 0;word-break:break-all">Aktuelles Ziel: ' +
      '<span id="wlcTarget" style="color:#4f46e5;font-family:ui-monospace,monospace">' +
      esc(landingUrl()) + '</span></div>' +
      '<div style="display:flex;gap:8px;margin-top:9px">' +
        '<button id="wlcCopy" style="' + TAB + ';flex:1">Link kopieren</button>' +
        '<button id="wlcOpen" style="' + TAB + ';flex:1">Seite \u00f6ffnen</button>' +
      '</div>' +
      '<p style="font-size:12px;color:#6b7280;line-height:1.5;margin:9px 0 0">' +
      'Leer lassen = automatischer Webinarraum-Link. In der echten Mail steht ' +
      '<code>/wlc/go?t=\u2026</code> \u2014 der z\u00e4hlt den Klick, leitet auf genau diese Seite ' +
      'weiter und belegt Name und E-Mail vor.</p>'
    );

    var upload = card(
      '<label style="' + LB + '">Leads als CSV</label>' +
      '<input id="wlcFile" type="file" accept=".csv,text/csv,text/plain" style="' + IN + ';background:#fff;padding:9px">' +
      '<p style="font-size:12px;color:#6b7280;line-height:1.5;margin:8px 0 10px">' +
      'Spalten <strong>email</strong> und <strong>name</strong>. Semikolon oder Komma. ' +
      'Bereits Angemeldete, Abgemeldete und gesperrte Adressen werden automatisch aussortiert.</p>' +
      '<button id="wlcImport" style="width:100%;background:#111827;color:#fff;border:0;border-radius:10px;' +
      'padding:14px;font-size:15px;font-weight:700;cursor:pointer" disabled>Erst Datei w\u00e4hlen</button>' +
      '<div id="wlcReport" style="margin-top:10px"></div>'
    );

    var hint = '<div style="background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:12px 14px;' +
      'margin-bottom:14px;font-size:12.5px;line-height:1.55;color:#78350f">' +
      'Zeitpunkte z\u00e4hlen <strong>ab Import</strong>, nicht ab einem Termin \u2014 das Webinar l\u00e4uft evergreen.<br>' +
      'Meldet sich jemand an, stoppen die restlichen Mails automatisch.<br>' +
      'In der Vorschau steht \u201e' + esc(DEMO_NAME) + '\u201c als Beispielname; echte Mails nutzen den Namen aus der CSV.</div>';

    document.getElementById('wlcMain').innerHTML =
      head + statsHtml + link + upload + hint + steps().map(stepCard).join('');

    document.getElementById('wlcSave').addEventListener('click', save);
    var tg = document.getElementById('wlcToggle');
    if (tg) tg.addEventListener('click', function () { toggle(running ? 'paused' : 'running'); });
    var cp = document.getElementById('wlcCopy');
    if (cp) cp.addEventListener('click', copyLink);
    var op = document.getElementById('wlcOpen');
    if (op) op.addEventListener('click', function () {
      var u = landingUrl();
      if (u) window.open(u, '_blank', 'noopener');
    });
    var lu = document.getElementById('wlcLanding');
    // 'change' statt 'input': jede Eingabe wuerde alle Vorschau-Iframes neu
    // rendern — auf dem Handy spuerbar traege.
    if (lu) lu.addEventListener('change', refreshTarget);

    document.getElementById('wlcFile').addEventListener('change', pickFile);
    document.getElementById('wlcImport').addEventListener('click', doImport);

    bindSteps();
  }

  /** Ziel-Anzeige und alle Mail-Vorschauen auf den neuen Link ziehen. */
  function refreshTarget() {
    var t = document.getElementById('wlcTarget');
    if (t) t.textContent = landingUrl();
    var frames = document.querySelectorAll('[data-prev]');
    Array.prototype.forEach.call(frames, function (f) { paint(f.getAttribute('data-prev')); });
  }

  function copyLink() {
    var url = landingUrl();
    if (!url) return;
    try {
      navigator.clipboard.writeText(url).then(function () { toast('Link kopiert'); });
    } catch (e) {
      toast('Kopieren nicht m\u00f6glich \u2014 bitte markieren.', true);
    }
  }

  function pill(label, n, bg, fg) {
    return '<span style="background:' + bg + ';color:' + fg + ';padding:6px 11px;border-radius:20px;font-weight:700">' +
      esc(label) + ': ' + (n || 0) + '</span>';
  }

  function condLabel(v) {
    for (var i = 0; i < COND.length; i++) { if (COND[i][0] === v) return COND[i][1]; }
    return COND[0][1];
  }

  function stepCard(s, i) {
    var tage = Math.round((s.offset_hours || 0) / 24 * 10) / 10;
    var cur = s.only_if || 'always';
    var opts = COND.map(function (o) {
      return '<option value="' + o[0] + '"' + (o[0] === cur ? ' selected' : '') + '>' + o[1] + '</option>';
    }).join('');
    var condBadge = cur === 'always' ? '' :
      '<span style="font-size:11px;background:#fff7ed;color:#c2410c;padding:4px 9px;border-radius:20px;font-weight:700">' +
      esc(condLabel(cur)) + '</span>';

    return card(
      '<div style="display:flex;align-items:center;flex-wrap:wrap;gap:6px;margin-bottom:10px">' +
        '<strong style="flex:1;min-width:70px;font-size:14px;color:#111827">Mail ' + (i + 1) + '</strong>' +
        condBadge +
        '<span style="font-size:11px;background:#eef2ff;color:#4338ca;padding:4px 9px;border-radius:20px;font-weight:700">' +
        (!s.offset_hours ? 'sofort' : 'Tag ' + (tage + 1)) + '</span>' +
      '</div>' +
      '<div style="display:flex;gap:8px;margin-bottom:8px">' +
        '<div style="flex:1"><label style="' + LB + '">Std. nach Import</label>' +
        '<input type="number" min="0" data-f="off" data-i="' + i + '" value="' + (s.offset_hours || 0) + '" style="' + IN + '"></div>' +
        '<div style="flex:1.4"><label style="' + LB + '">Bedingung</label>' +
        '<select data-f="cond" data-i="' + i + '" style="' + IN + ';background:#fff">' + opts + '</select></div>' +
      '</div>' +
      '<label style="' + LB + '">Betreff</label>' +
      '<input data-f="subject" data-i="' + i + '" value="' + esc(s.subject || '') + '" placeholder="Betreff" style="' + IN + ';margin-bottom:10px">' +
      '<div style="display:flex;gap:8px;margin-bottom:9px">' +
        '<button type="button" data-tab="prev" data-i="' + i + '" style="' + TAB_ON + '">Vorschau</button>' +
        '<button type="button" data-tab="code" data-i="' + i + '" style="' + TAB + '">HTML bearbeiten</button>' +
      '</div>' +
      '<div data-box="prev" data-i="' + i + '">' +
        '<div data-subline="' + i + '" style="font-size:12.5px;color:#6b7280;margin-bottom:7px;' +
        'word-break:break-word"></div>' +
        '<iframe data-prev="' + i + '" sandbox="" title="Vorschau" ' +
        'style="width:100%;height:380px;border:1px solid #e5e7eb;border-radius:9px;background:#fff"></iframe>' +
      '</div>' +
      '<textarea data-f="html" data-i="' + i + '" rows="12" placeholder="HTML-Inhalt" ' +
      'style="' + IN + ';display:none;font-family:ui-monospace,monospace;font-size:12.5px;resize:vertical">' +
      esc(s.html || '') + '</textarea>'
    );
  }

  /** Vorschau-Iframes befuellen und Tabs verdrahten. */
  function bindSteps() {
    var tabs = document.querySelectorAll('[data-tab]');
    Array.prototype.forEach.call(tabs, function (b) {
      b.addEventListener('click', function () { switchTab(b.getAttribute('data-i'), b.getAttribute('data-tab')); });
    });
    var frames = document.querySelectorAll('[data-prev]');
    Array.prototype.forEach.call(frames, function (f) { paint(f.getAttribute('data-prev')); });
  }

  /**
   * srcdoc als PROPERTY setzen, nicht im HTML-String — sonst muesste die
   * komplette Mail attributsicher maskiert werden, und ein einziges
   * uebersehenes Anfuehrungszeichen zerlegt die Seite.
   */
  function paint(i) {
    var fr = document.querySelector('[data-prev="' + i + '"]');
    var ta = document.querySelector('[data-f="html"][data-i="' + i + '"]');
    var su = document.querySelector('[data-f="subject"][data-i="' + i + '"]');
    var sl = document.querySelector('[data-subline="' + i + '"]');
    if (!fr || !ta) return;
    fr.srcdoc = fill(ta.value);
    if (sl && su) sl.innerHTML = '<strong>Betreff:</strong> ' + esc(fill(su.value));
  }

  function switchTab(i, mode) {
    var box = document.querySelector('[data-box="prev"][data-i="' + i + '"]');
    var ta  = document.querySelector('[data-f="html"][data-i="' + i + '"]');
    var bp  = document.querySelector('[data-tab="prev"][data-i="' + i + '"]');
    var bc  = document.querySelector('[data-tab="code"][data-i="' + i + '"]');
    if (!box || !ta || !bp || !bc) return;

    if (mode === 'code') {
      box.style.display = 'none';
      ta.style.display = 'block';
      bp.style.cssText = TAB;
      bc.style.cssText = TAB_ON;
    } else {
      // Beim Zurueckwechseln neu rendern, damit Aenderungen sichtbar werden.
      paint(i);
      box.style.display = 'block';
      ta.style.display = 'none';
      bp.style.cssText = TAB_ON;
      bc.style.cssText = TAB;
    }
  }

  function collect() {
    var out = [];
    var offs = document.querySelectorAll('[data-f="off"]');
    Array.prototype.forEach.call(offs, function (el) {
      var i = el.getAttribute('data-i');
      var sub = document.querySelector('[data-f="subject"][data-i="' + i + '"]');
      var htm = document.querySelector('[data-f="html"][data-i="' + i + '"]');
      var cnd = document.querySelector('[data-f="cond"][data-i="' + i + '"]');
      if (!sub || !htm) return;
      out.push({
        offset_hours: parseInt(el.value, 10) || 0,
        only_if: cnd ? cnd.value : 'always',
        subject: sub.value,
        html: htm.value
      });
    });
    return out;
  }

  function save() {
    var lu = document.getElementById('wlcLanding');
    var land = lu ? lu.value.trim() : '';
    if (land && !/^https:\/\//i.test(land)) {
      toast('Die Ziel-Seite muss mit https:// beginnen.', true);
      return;
    }
    req('POST', BASE + '/' + st.webinarId + '/leadmail', {
      name: document.getElementById('wlcName').value,
      send_from_hour: parseInt(document.getElementById('wlcFrom').value, 10),
      send_to_hour: parseInt(document.getElementById('wlcTo').value, 10),
      hourly_limit: parseInt(document.getElementById('wlcLimit').value, 10),
      landing_url: land,
      steps: collect()
    }).then(function (r) {
      if (r && r.success) { toast('Gespeichert'); load(); }
      else toast((r && r.message) || 'Fehler', true);
    });
  }

  function toggle(status) {
    if (!st.data || !st.data.campaign) return;
    req('PATCH', BASE + '/leadmail/' + st.data.campaign.id, { status: status }).then(function (r) {
      if (r && r.success) { toast(r.message || 'OK'); load(); }
      else toast((r && r.message) || 'Fehler', true);
    });
  }

  // ── CSV lesen (UTF-8 mit Windows-1252-Fallback) ─────────────────
  function pickFile(e) {
    var f = e.target.files && e.target.files[0];
    var btn = document.getElementById('wlcImport');
    if (!f) { st.csv = ''; btn.disabled = true; btn.textContent = 'Erst Datei w\u00e4hlen'; return; }

    readAs(f, 'utf-8', function (txt) {
      if (txt.indexOf('\uFFFD') >= 0) {
        readAs(f, 'windows-1252', function (t2) { setCsv(t2, f); });
      } else {
        setCsv(txt, f);
      }
    });
  }

  function readAs(file, enc, cb) {
    var r = new FileReader();
    r.onload = function () { cb(String(r.result || '')); };
    r.onerror = function () { toast('Datei konnte nicht gelesen werden.', true); };
    r.readAsText(file, enc);
  }

  function setCsv(txt, f) {
    st.csv = txt;
    var btn = document.getElementById('wlcImport');
    if (!btn) return;
    btn.disabled = false;
    btn.textContent = 'Importieren (' + Math.round(f.size / 1024) + ' KB)';
  }

  function doImport() {
    if (!st.csv) return;
    var btn = document.getElementById('wlcImport');
    btn.disabled = true;
    btn.textContent = 'Wird eingelesen \u2026';
    req('POST', BASE + '/' + st.webinarId + '/leadmail/import', { csv: st.csv }).then(function (r) {
      if (r && r.success) {
        toast('Import fertig');
        var el = document.getElementById('wlcReport');
        if (el) el.innerHTML = notice(esc(r.message), '#065f46', '#ecfdf5', '#a7f3d0');
        setTimeout(load, 1500);
      } else {
        toast((r && r.message) || 'Fehler', true);
        btn.disabled = false;
        btn.textContent = 'Erneut versuchen';
      }
    }).catch(function () {
      toast('Import fehlgeschlagen', true);
      btn.disabled = false;
      btn.textContent = 'Erneut versuchen';
    });
  }

  // SPA: Route wechselt ohne Reload -> beobachten.
  function tick() { mountEntry(); }
  document.addEventListener('DOMContentLoaded', tick);
  window.addEventListener('popstate', tick);
  setInterval(tick, 1200);
  tick();
})();
