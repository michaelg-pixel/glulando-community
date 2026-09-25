/**
 * member-ar-node-editor.js v1.7 (25.09.2026)
 * v1.7: STARTELEMENT "GEWINNSPIEL AUSGELOST". Auswahl des Gewinnspiels
 *       (nachgeladen wie die Formularliste) und der Zielgruppe: nur
 *       Nicht-Gewinner (Vorgabe) oder alle Teilnehmer.
 * v1.6: STARTELEMENT "LINK GEKLICKT". Feld fuer das Textstueck der
 *       Adresse. Gleiche Mindestregel wie im Backend (3 Zeichen, kein
 *       reines "https"/"www") — hier frueher und ohne verlorene Eingaben.
 * v1.5: BEDINGUNG AUF EINEN BESTIMMTEN LINK. Neue Auswahl "Bestimmten Link
 *       geklickt" mit einem Feld fuer das Textstueck der Adresse. Ohne das
 *       Feld liesse sich die neue Pruefung nur ueber die Datenbank setzen.
 *       Das Textstueck wird getrennt eingesammelt: es darf Schraegstriche
 *       und Punkte enthalten und geht deshalb nicht durch die Tag-Reinigung.
 * v1.4: SAISON-WEICHE bearbeitbar. Ohne eigene Felder haette das neue
 *       Element "keine Einstellungen" gezeigt — der Monat waere dann nur
 *       ueber den KI-Aufbau setzbar gewesen und nachtraeglich gar nicht.
 *       Die Stunde wird getrennt eingesammelt, weil 0 (Mitternacht) ein
 *       gueltiger Wert ist und von der Sammelroutine sonst auf 1 gezogen
 *       wuerde.
 * v1.3: FORMULAR-AUSWAHL im Startelement "Anmeldung bestaetigt". Ohne sie
 *       startete die Kampagne fuer JEDE bestaetigte Anmeldung des Kontos —
 *       wer zwei Freebies betreibt, schickte beide Abfolgen an jeden
 *       Kontakt. "Alle Anmeldungen" (0) bleibt die Vorgabe, damit
 *       bestehende Kampagnen sich nicht stillschweigend aendern.
 *       Die Liste kommt erst beim Oeffnen des Blattes — sie hat auf der
 *       Buehne nichts zu suchen und waere dort ein Ladevorgang zuviel.
 * v1.2: GEISTERKLICK AUF DEM TELEFON. Das Blatt entsteht im pointerup.
 *       Danach schickt der Browser noch ein click-Ereignis hinterher —
 *       und trifft dabei die eben eingefuegte Overlay-Flaeche, weil sie
 *       nun unter dem Finger liegt. Deren eigener Handler ("Klick neben
 *       das Blatt schliesst es") hat das Blatt sofort wieder entfernt.
 *       Sichtbar war davon nichts: es sah aus, als passiere beim Antippen
 *       eines Elements gar nichts.
 *       Jetzt verschluckt das Blatt in seinen ersten 350 ms alle Klicks —
 *       in der Zeit kann kein Mensch bewusst getippt haben, wohl aber der
 *       Browser sein Nachzuegler-Ereignis geschickt haben.
 * v1.1: Blatt mittig auf dem Rechner; kein Zwangs-Editor nach dem Anlegen.
 *
 * Zwei Blaetter fuer die Buehne:
 *   palette(S, fromKey, port) — Element auswaehlen und anhaengen
 *   open(S, key)              — Element bearbeiten oder loeschen
 *
 * NICHTS WIRD HIER GESPEICHERT. Alle Aenderungen laufen in den Zustand der
 * Buehne; gespeichert wird der Gesamtgraph mit einem Klick. So bleibt ein
 * halb gebauter Ablauf im Entwurf, statt haeppchenweise im Backend zu
 * landen.
 *
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  var MONTHS = ['Januar', 'Februar', 'M\u00e4rz', 'April', 'Mai', 'Juni', 'Juli',
    'August', 'September', 'Oktober', 'November', 'Dezember'];

  /** Spiegel von AutoresponderFlowSchema::usableNeedle(). */
  function usableNeedle(v) {
    var n = String(v || '').trim();
    if (n.length < 3) return false;
    return !/^(https?:?\/{0,2}|www\.?|\.?(de|com|net|org))$/i.test(n);
  }

  function styles() {
    if (document.getElementById('gl-arne-styles')) return;
    var css =
      /* Mittig im Bild, mit Luft zum Rand — sonst klebt das Blatt am
         unteren Bedienstreifen und wirkt wie ein Teil davon. */
      '.gl-arne-bg{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:10070;' +
        'display:flex;align-items:center;justify-content:center;padding:20px 16px}' +
      '.gl-arne{background:#fff;width:100%;max-width:560px;border-radius:16px;' +
        'max-height:84vh;overflow-y:auto;box-shadow:0 18px 50px rgba(15,23,42,.28);' +
        'animation:glArneUp .18s ease}' +
      '@keyframes glArneUp{from{transform:translateY(14px);opacity:.6}to{transform:none;opacity:1}}' +
      '.gl-arne-h{display:flex;align-items:center;justify-content:space-between;gap:8px;' +
        'padding:15px 18px 9px;position:sticky;top:0;background:#fff;z-index:2}' +
      '.gl-arne-h b{font-size:15px;color:#0f172a}' +
      '.gl-arne-x{background:none;border:0;font-size:22px;line-height:1;cursor:pointer;' +
        'color:#94a3b8;padding:0 4px;font-family:inherit}' +
      '.gl-arne-b{padding:0 18px 22px}' +
      '.gl-arne-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:#94a3b8;margin:15px 0 7px}' +
      '.gl-arne-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}' +
      '.gl-arne-p{display:flex;align-items:center;gap:9px;padding:11px 12px;text-align:left;' +
        'border:1px solid #e2e8f0;border-radius:11px;background:#fff;cursor:pointer;' +
        'font-family:inherit;color:#0f172a}' +
      '.gl-arne-p b{font-size:13px;font-weight:700;display:block}' +
      '.gl-arne-p span.d{font-size:11px;color:#94a3b8;display:block;margin-top:2px;line-height:1.35}' +
      '.gl-arne-in,.gl-arne-sel,.gl-arne-ta{width:100%;box-sizing:border-box;padding:10px 12px;' +
        'font-size:14px;border:1px solid #e2e8f0;border-radius:9px;background:#fff;color:#1e293b;' +
        'font-family:inherit}' +
      '.gl-arne-ta{min-height:130px;resize:vertical;line-height:1.6}' +
      '.gl-arne-two{display:flex;gap:8px}.gl-arne-two>*{flex:1;min-width:0}' +
      '.gl-arne-row{display:flex;gap:8px;margin-top:16px}' +
      '.gl-arne-row button{flex:1;padding:12px;border-radius:9px;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;background:#fff;color:#64748b}' +
      '.gl-arne-row button.pri{background:#0891B2;color:#fff;border-color:#0891B2}' +
      '.gl-arne-row button.dan{color:#dc2626}' +
      '.gl-arne-note{font-size:11.5px;color:#94a3b8;margin-top:9px;line-height:1.55}' +
      /* Telefon: unten andocken, dort liegt der Daumen. */
      '@media(max-width:760px){' +
        '.gl-arne-bg{align-items:flex-end;padding:0}' +
        '.gl-arne{border-radius:18px 18px 0 0;max-height:88vh}' +
        '.gl-arne-grid{grid-template-columns:1fr}}' +
      'body.gl-ar-dark .gl-arne,body.gl-ar-dark .gl-arne-h{background:#111C33}' +
      'body.gl-ar-dark .gl-arne-h b,body.gl-ar-dark .gl-arne-p{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arne-p,body.gl-ar-dark .gl-arne-in,body.gl-ar-dark .gl-arne-sel,' +
        'body.gl-ar-dark .gl-arne-ta{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-arne-row button{background:#0B1220;border-color:#1e2d4d;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-arne-row button.pri{background:#0891B2;border-color:#0891B2;color:#fff}';
    var s = document.createElement('style');
    s.id = 'gl-arne-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function sheet(title, inner) {
    var bg = document.createElement('div');
    bg.className = 'gl-arne-bg';
    bg.innerHTML = '<div class="gl-arne"><div class="gl-arne-h"><b>' + esc(title) +
      '</b><button class="gl-arne-x" type="button">\u00d7</button></div>' +
      '<div class="gl-arne-b">' + inner + '</div></div>';
    document.body.appendChild(bg);

    // Nachzuegler-Klick abfangen. Das Blatt entsteht im pointerup; der
    // danach folgende click landet auf der frisch eingefuegten Flaeche und
    // wuerde sie sofort wieder schliessen. In der Abfangphase, damit auch
    // Zusatzmodule (member-ar-ext.js) nichts davon mitbekommen.
    var born = Date.now();
    bg.addEventListener('click', function (e) {
      if (Date.now() - born < 350) {
        e.stopImmediatePropagation();
        e.preventDefault();
      }
    }, true);

    bg.addEventListener('click', function (e) {
      if (e.target === bg || e.target.classList.contains('gl-arne-x')) bg.remove();
    });
    return bg;
  }

  // ── Palette ──────────────────────────────────────────────────────
  function palette(S, fromKey, port) {
    styles();
    var acts = S.catalog.filter(function (c) { return c.group === 'action'; });
    var cards = acts.map(function (c) {
      return '<button class="gl-arne-p" data-add="' + esc(c.type) + '"><span>' +
        '<b>' + esc(c.label) + '</b><span class="d">' + esc(c.hint) + '</span></span></button>';
    }).join('');

    // Bereits belegter Ausgang: der neue Weg ersetzt den alten. Das steht
    // dabei, sonst wirkt das spurlose Verschwinden der Kante wie ein Fehler.
    var busy = fromKey && S.edgeAt(fromKey, port);
    var others = fromKey ? S.nodes.filter(function (n) {
      return n.key !== fromKey && !S.isStart(n.type);
    }) : [];

    var inner = '<div class="gl-arne-lbl">Neues Element</div>' +
      '<div class="gl-arne-grid">' + cards + '</div>' +
      (others.length
        ? '<div class="gl-arne-lbl">Oder mit vorhandenem verbinden</div>' +
          '<select class="gl-arne-sel" id="gl-arne-link">' +
            '<option value="">\u2013 ausw\u00e4hlen \u2013</option>' +
            others.map(function (n) {
              var m = S.meta(n.type);
              return '<option value="' + esc(n.key) + '">' + esc(m ? m.label : n.type) +
                ' (' + esc(n.key) + ')</option>';
            }).join('') +
          '</select>' +
          '<div class="gl-arne-row"><button type="button" class="pri" id="gl-arne-dolink">' +
            'Verbinden</button></div>'
        : '') +
      (busy ? '<div class="gl-arne-note">Dieser Ausgang ist bereits verbunden. ' +
        'Die neue Verbindung ersetzt die bestehende.</div>' : '');

    var bg = sheet(fromKey ? 'Weiter geht es mit\u2026' : 'Element hinzuf\u00fcgen', inner);

    bg.addEventListener('click', function (e) {
      var a = e.target.closest ? e.target.closest('[data-add]') : null;
      if (a) {
        var n = S.addNode(a.getAttribute('data-add'), fromKey, port);
        bg.remove();
        if (!n) return;
        // Kein Zwangs-Editor: das Element steht erst da, bearbeitet wird
        // es durch Antippen. Der gelbe Rand zeigt, dass noch etwas fehlt.
        S.sel = n.key;
        S.draw();
        return;
      }
      if (e.target.id === 'gl-arne-dolink') {
        var sel = bg.querySelector('#gl-arne-link');
        var to = sel ? sel.value : '';
        if (!to) { err('Bitte ein Element w\u00e4hlen'); return; }
        S.connect(fromKey, port, to);
        bg.remove();
        S.draw();
      }
    });
  }

  // ── Formularliste nachladen ──────────────────────────────────────
  /**
   * Die Auswahl steht zuerst mit der gespeicherten Nummer da und wird dann
   * durch die echten Namen ersetzt. Faellt der Abruf aus, bleibt die
   * gespeicherte Bindung sichtbar und erhalten — sie darf durch einen
   * Netzfehler nicht stillschweigend auf "alle" zurueckfallen.
   */
  function fillForms(bg) {
    var sel = bg.querySelector('#f-form_id');
    if (!sel || typeof API === 'undefined') return;
    var cur = parseInt(sel.getAttribute('data-cur') || '0', 10) || 0;

    Promise.resolve(API.get('/member/autoresponder/forms')).then(function (r) {
      var list = (r && r.forms) || [];
      if (!bg.parentNode || !list.length) return;
      var found = false;
      var html = '<option value="0"' + (cur ? '' : ' selected') + '>Alle Anmeldungen</option>';
      list.forEach(function (f) {
        var id = parseInt(f.id, 10) || 0;
        if (id === cur) found = true;
        html += '<option value="' + id + '"' + (id === cur ? ' selected' : '') + '>' +
          esc(f.name) + (f.status === 'live' ? '' : ' (Entwurf)') + '</option>';
      });
      if (cur && !found) {
        html += '<option value="' + cur + '" selected>Formular #' + cur +
          ' (nicht mehr vorhanden)</option>';
      }
      sel.innerHTML = html;
    }).catch(function () { /* gespeicherte Auswahl bleibt stehen */ });
  }

  // ── Gewinnspiele nachladen ───────────────────────────────────────
  /** Gleiches Verhalten wie fillForms: gespeicherte Auswahl bleibt bei Netzfehler stehen. */
  function fillRaffles(bg) {
    var sel = bg.querySelector('#f-raffle_id');
    if (!sel || typeof API === 'undefined') return;
    var cur = parseInt(sel.getAttribute('data-cur') || '0', 10) || 0;

    Promise.resolve(API.get('/member/autoresponder/raffles')).then(function (r) {
      var list = (r && r.raffles) || [];
      if (!bg.parentNode) return;
      var found = false;
      var html = '<option value="0"' + (cur ? '' : ' selected') + '>\u2013 Gewinnspiel w\u00e4hlen \u2013</option>';
      list.forEach(function (x) {
        var id = parseInt(x.id, 10) || 0;
        if (id === cur) found = true;
        html += '<option value="' + id + '"' + (id === cur ? ' selected' : '') + '>' +
          esc(x.title) + (x.status === 'drawn' ? ' (ausgelost)' : ' (l\u00e4uft)') + '</option>';
      });
      if (cur && !found) {
        html += '<option value="' + cur + '" selected>Gewinnspiel #' + cur +
          ' (nicht mehr vorhanden)</option>';
      }
      sel.innerHTML = html;
    }).catch(function () { /* gespeicherte Auswahl bleibt stehen */ });
  }

  // ── Felder je Typ ────────────────────────────────────────────────
  function fields(S, n) {
    var c = n.config || {};
    var t = n.type;

    if (t === 'start_doi') {
      var fid = parseInt(c.form_id || 0, 10) || 0;
      return '<div class="gl-arne-lbl">Anmeldeformular</div>' +
        '<select class="gl-arne-sel" id="f-form_id" data-cur="' + fid + '">' +
          '<option value="0"' + (fid ? '' : ' selected') + '>Alle Anmeldungen</option>' +
          (fid ? '<option value="' + fid + '" selected>Formular #' + fid + '</option>' : '') +
        '</select>' +
        '<div class="gl-arne-note">Die Kampagne startet dann nur f\u00fcr Kontakte, ' +
          'die sich \u00fcber dieses Formular eingetragen und den Best\u00e4tigungslink ' +
          'geklickt haben. "Alle Anmeldungen" nimmt jede best\u00e4tigte Anmeldung ' +
          'dieses Kontos.</div>';
    }
    if (t === 'start_click') {
      return '<div class="gl-arne-lbl">Der geklickte Link enth\u00e4lt</div>' +
        '<input class="gl-arne-in" id="f-url_contains" maxlength="120" ' +
          'placeholder="z.\u00a0B. ?ref=webinar" value="' + esc(c.url_contains || '') + '">' +
        '<div class="gl-arne-note">Z\u00e4hlt f\u00fcr Klicks in allen Kampagnen-Mails ' +
          'dieses Kontos (au\u00dfer dieser Kampagne selbst). Am sichersten ist ein eigener ' +
          'Merker am Link, z.\u00a0B. ?ref=webinar \u2014 dann trifft er nur diesen einen Link. ' +
          'Klicks von Spam-Scannern werden aussortiert; der Start erfolgt deshalb ' +
          'nach etwa 2\u20133 Minuten. Sp\u00e4ter starten: "Warten" direkt dahinter h\u00e4ngen.</div>';
    }
    if (t === 'start_raffle') {
      var rid = parseInt(c.raffle_id || 0, 10) || 0;
      var who = c.who === 'all' ? 'all' : 'losers';
      return '<div class="gl-arne-lbl">Gewinnspiel</div>' +
        '<select class="gl-arne-sel" id="f-raffle_id" data-cur="' + rid + '">' +
          '<option value="0"' + (rid ? '' : ' selected') + '>\u2013 Gewinnspiel w\u00e4hlen \u2013</option>' +
          (rid ? '<option value="' + rid + '" selected>Gewinnspiel #' + rid + '</option>' : '') +
        '</select>' +
        '<div class="gl-arne-lbl">Wer bekommt die Kampagne?</div>' +
        '<select class="gl-arne-sel" id="f-who">' +
          '<option value="losers"' + (who === 'losers' ? ' selected' : '') + '>Nur Nicht-Gewinner</option>' +
          '<option value="all"' + (who === 'all' ? ' selected' : '') + '>Alle Teilnehmer</option>' +
        '</select>' +
        '<div class="gl-arne-note">Startet automatisch nach der Ziehung, f\u00fcr alle best\u00e4tigten ' +
          'Teilnehmer bis zum Teilnahmeschluss. Die Gewinner erreichst du separat \u00fcber den ' +
          'Tag \u201egewinner-\u2026\u201c.</div>';
    }
    if (t === 'mail') {
      return '<div class="gl-arne-lbl">Betreff</div>' +
        '<input class="gl-arne-in" id="f-subject" maxlength="200" value="' +
          esc(c.subject || '') + '">' +
        '<div class="gl-arne-lbl">Text</div>' +
        '<textarea class="gl-arne-ta" id="f-body">' + esc(c.body_html || '') + '</textarea>' +
        '<div class="gl-arne-note">{name} wird durch den Vornamen ersetzt. ' +
          'Einfacher HTML-Text ist erlaubt.</div>' +
        '<div class="gl-arne-lbl">Button (optional)</div>' +
        '<div class="gl-arne-two">' +
          '<input class="gl-arne-in" id="f-cta_url" placeholder="https://\u2026" value="' +
            esc(c.cta_url || '') + '">' +
          '<input class="gl-arne-in" id="f-cta_text" maxlength="100" placeholder="Beschriftung" ' +
            'value="' + esc(c.cta_text || '') + '">' +
        '</div>';
    }
    if (t === 'wait') {
      var u = c.unit || 'days';
      return '<div class="gl-arne-lbl">Wartezeit</div><div class="gl-arne-two">' +
        '<input class="gl-arne-in" id="f-amount" type="number" min="1" max="365" value="' +
          (c.amount || 1) + '">' +
        '<select class="gl-arne-sel" id="f-unit">' +
          ['minutes|Minuten', 'hours|Stunden', 'days|Tage'].map(function (o) {
            var p = o.split('|');
            return '<option value="' + p[0] + '"' + (u === p[0] ? ' selected' : '') + '>' +
              p[1] + '</option>';
          }).join('') +
        '</select></div>';
    }
    if (t === 'season') {
      var mo = parseInt(c.month || 1, 10) || 1;
      var hr = (c.hour === 0 || c.hour) ? parseInt(c.hour, 10) : 9;
      return '<div class="gl-arne-lbl">Kalendermonat</div>' +
        '<select class="gl-arne-sel" id="f-month">' +
          MONTHS.map(function (name, i) {
            return '<option value="' + (i + 1) + '"' + (mo === i + 1 ? ' selected' : '') + '>' +
              esc(name) + '</option>';
          }).join('') +
        '</select>' +
        '<div class="gl-arne-lbl">Tag im Monat und Uhrzeit</div><div class="gl-arne-two">' +
          '<input class="gl-arne-in" id="f-day" type="number" min="1" max="28" value="' +
            (parseInt(c.day || 1, 10) || 1) + '">' +
          '<input class="gl-arne-in" id="f-hour" type="number" min="0" max="23" value="' +
            hr + '">' +
        '</div>' +
        '<div class="gl-arne-note">Liegt der Termin noch vor uns, wartet die Kampagne ' +
          'bis dahin und geht \u00fcber "Ja" weiter. Ist der Monat in diesem Jahr schon ' +
          'vorbei, geht es sofort \u00fcber "Nein" \u2014 der Block wird \u00fcbersprungen. ' +
          'H\u00f6chster Tag ist der 28., damit der Termin in jedem Monat existiert.</div>';
    }
    if (t === 'start_tag' || t === 'tag_add' || t === 'tag_remove') {
      return '<div class="gl-arne-lbl">Tag</div>' +
        '<input class="gl-arne-in" id="f-tag" maxlength="60" placeholder="z.\u00a0B. interessent" ' +
          'value="' + esc(c.tag || '') + '">';
    }
    if (t === 'start_purchase') {
      return '<div class="gl-arne-lbl">Digistore24-Produkt (optional)</div>' +
        '<input class="gl-arne-in" id="f-product_id" maxlength="40" placeholder="Produkt-ID" ' +
          'value="' + esc(c.product_id || '') + '">' +
        '<div class="gl-arne-note">Leer lassen, wenn jeder Kauf z\u00e4hlen soll.</div>';
    }
    if (t === 'condition') {
      var ch = c.check || 'opened';
      return '<div class="gl-arne-lbl">Pr\u00fcfen ob</div>' +
        '<select class="gl-arne-sel" id="f-check">' +
          ['opened|Mail ge\u00f6ffnet', 'clicked|Irgendein Link geklickt',
           'clicked_url|Bestimmten Link geklickt', 'has_tag|Tag vorhanden',
           'purchased|Gekauft'].map(function (o) {
            var p = o.split('|');
            return '<option value="' + p[0] + '"' + (ch === p[0] ? ' selected' : '') + '>' +
              p[1] + '</option>';
          }).join('') +
        '</select>' +
        '<div class="gl-arne-lbl">Innerhalb von (Stunden)</div>' +
        '<input class="gl-arne-in" id="f-within_hours" type="number" min="1" max="720" value="' +
          (c.within_hours || 48) + '">' +
        '<div id="f-tagbox"' + (ch === 'has_tag' ? '' : ' style="display:none"') + '>' +
          '<div class="gl-arne-lbl">Tag</div>' +
          '<input class="gl-arne-in" id="f-tag" maxlength="60" value="' + esc(c.tag || '') + '">' +
        '</div>' +
        '<div id="f-urlbox"' + (ch === 'clicked_url' ? '' : ' style="display:none"') + '>' +
          '<div class="gl-arne-lbl">Der Link enth\u00e4lt</div>' +
          '<input class="gl-arne-in" id="f-url_contains" maxlength="120" ' +
            'placeholder="z.\u00a0B. /partner/" value="' + esc(c.url_contains || '') + '">' +
          '<div class="gl-arne-note">Ein Textst\u00fcck der Adresse gen\u00fcgt \u2014 nicht ' +
            'die ganze URL. An echten Links h\u00e4ngen Kampagnen- und Partnerparameter, ' +
            'exakt gleich w\u00e4re keine Adresse. Beispiel: "/partner/" trifft auf ' +
            'glulando.de/optinpilot/partner/?src=mail zu.</div>' +
        '</div>' +
        '<div class="gl-arne-note">Trifft die Bedingung zu, geht es \u00fcber "Ja" weiter, ' +
          'sonst \u00fcber "Nein". Bis das Zeitfenster abgelaufen ist, wartet die Kampagne ' +
          'und pr\u00fcft st\u00fcndlich nach.</div>';
    }
    return '<div class="gl-arne-note">Dieses Element hat keine Einstellungen.</div>';
  }

  function collect(bg, n) {
    var v = function (id) {
      var el = bg.querySelector('#f-' + id);
      return el ? el.value : undefined;
    };
    var c = {};
    ['subject', 'body_html', 'cta_url', 'cta_text', 'tag', 'product_id', 'check', 'unit']
      .forEach(function (k) {
        var val = v(k === 'body_html' ? 'body' : k);
        if (val !== undefined) c[k] = String(val).trim();
      });
    ['amount', 'within_hours', 'month', 'day'].forEach(function (k) {
      var val = v(k);
      if (val !== undefined) c[k] = parseInt(val, 10) || 1;
    });
    // Getrennt: 0 ist hier ein gueltiger Wert ("alle Anmeldungen") und darf
    // nicht wie oben auf 1 hochgezogen werden.
    var fid = v('form_id');
    if (fid !== undefined) c.form_id = parseInt(fid, 10) || 0;
    var rid = v('raffle_id');
    if (rid !== undefined) c.raffle_id = parseInt(rid, 10) || 0;
    var who = v('who');
    if (who !== undefined) c.who = who === 'all' ? 'all' : 'losers';
    // Ebenso die Stunde: 0 Uhr ist ein echter Zeitpunkt.
    var hr = v('hour');
    if (hr !== undefined) c.hour = Math.max(0, Math.min(23, parseInt(hr, 10) || 0));
    // Das Textstueck der Adresse steht bewusst nicht in der Sammelliste
    // oben: dort landet alles im selben Topf, und ein "/partner/" darf
    // nicht wie ein Tag behandelt werden.
    var uc = v('url_contains');
    if (uc !== undefined) c.url_contains = String(uc).trim();
    // has_tag ist der einzige Fall, in dem die Bedingung einen Tag braucht.
    if (n.type === 'condition' && c.check !== 'has_tag') delete c.tag;
    if (n.type === 'condition' && c.check !== 'clicked_url') delete c.url_contains;
    return c;
  }

  function open(S, key) {
    styles();
    var n = S.node(key);
    if (!n) return;
    var m = S.meta(n.type) || { label: n.type, ports: ['out'] };

    var links = (m.ports || []).filter(function (p) { return !!S.edgeAt(n.key, p); })
      .map(function (p) {
        var lbl = p === 'yes' ? 'Ja-Weg' : (p === 'no' ? 'Nein-Weg' : 'Verbindung');
        return '<div class="gl-arne-row"><button type="button" data-cut="' + p + '">' +
          lbl + ' l\u00f6sen</button></div>';
      }).join('');

    var inner = fields(S, n) +
      '<div class="gl-arne-row">' +
        '<button type="button" data-x="1">Abbrechen</button>' +
        '<button type="button" class="pri" id="gl-arne-ok">\u00dcbernehmen</button>' +
      '</div>' + links +
      (S.isStart(n.type) ? '' :
        '<div class="gl-arne-row"><button type="button" class="dan" data-del="1">' +
          'Element l\u00f6schen</button></div>');

    var bg = sheet(m.label, inner);

    if (n.type === 'start_doi') fillForms(bg);
    if (n.type === 'start_raffle') fillRaffles(bg);

    var ch = bg.querySelector('#f-check');
    if (ch) ch.onchange = function () {
      var box = bg.querySelector('#f-tagbox');
      if (box) box.style.display = ch.value === 'has_tag' ? '' : 'none';
      var ubox = bg.querySelector('#f-urlbox');
      if (ubox) ubox.style.display = ch.value === 'clicked_url' ? '' : 'none';
    };

    bg.addEventListener('click', function (e) {
      var el = e.target;
      if (el.id === 'gl-arne-ok') {
        // Ohne Textstueck traefe die Pruefung auf alles oder nichts zu.
        // Das Backend weist sie ohnehin ab — hier steht es frueher und
        // ohne verlorene Eingaben.
        if (n.type === 'condition') {
          var cv = bg.querySelector('#f-check');
          var uv = bg.querySelector('#f-url_contains');
          if (cv && cv.value === 'clicked_url' && (!uv || !uv.value.trim())) {
            err('Bitte angeben, was der Link enthalten soll');
            return;
          }
        }
        if (n.type === 'start_click') {
          var sv = bg.querySelector('#f-url_contains');
          if (!sv || !usableNeedle(sv.value)) {
            err('Bitte einen eindeutigen Teil des Links angeben (mind. 3 Zeichen, z.\u00a0B. ?ref=webinar)');
            return;
          }
        }
        if (n.type === 'start_raffle') {
          var rv = bg.querySelector('#f-raffle_id');
          if (!rv || !(parseInt(rv.value, 10) > 0)) {
            err('Bitte ein Gewinnspiel w\u00e4hlen');
            return;
          }
        }
        n.config = collect(bg, n);
        S.markDirty();
        bg.remove();
        S.draw();
        return;
      }
      if (el.getAttribute && el.getAttribute('data-x')) { bg.remove(); return; }
      var cut = el.getAttribute && el.getAttribute('data-cut');
      if (cut) { S.disconnect(n.key, cut); bg.remove(); S.draw(); return; }
      if (el.getAttribute && el.getAttribute('data-del')) {
        if (!confirm('Element wirklich entfernen?')) return;
        bg.remove();
        S.removeNode(n.key);
      }
    });
  }

  window.GLArNodeEditor = { open: open, palette: palette };
})();
