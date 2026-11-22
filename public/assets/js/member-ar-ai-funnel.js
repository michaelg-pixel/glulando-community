/**
 * member-ar-ai-funnel.js v1.8 (22.11.2026)
 * v1.8: Entwurf als Hintergrund-Auftrag (gl-ar-ai-job.js).
 * v1.7 (22.11.2026)
 * v1.7: FEHLER BLEIBT STEHEN. Die Ursache (kein Schluessel, Zeitlimit, ...)
 *       stand nur in einem Hinweis, der nach Sekunden verschwand. Jetzt
 *       steht sie im Statusfeld unter dem Knopf, bis neu gestartet wird.
 * v1.6: KLICKER-STRECKE IN DER VORSCHAU. Der Entwurf enthaelt jetzt eine
 *       dritte Strecke (seq3) fuer alle, die den Angebotslink geklickt
 *       haben. Ohne Anzeige waeren das Mails, die der Nutzer erst auf der
 *       Buehne entdeckt — und die Mailzahl in der Kopfzeile waere falsch.
 * v1.5: WORAN WIRD DER ERFOLG GEMESSEN. Bei einem fremden Affiliate-Link
 *       kommt der Digistore24-IPN beim VERKAEUFER an, nicht bei uns —
 *       ein Kauf ist dort nicht messbar. Wer das nicht weiss, waehlt
 *       "Gekauft" und wundert sich, warum alle im Nein-Weg landen.
 *       Deshalb eine eigene Auswahl mit Klartext daneben.
 * v1.4: FUNNEL-ART. Erkennt die KI eine Freebie- oder Anmeldeseite, zeigt
 *       die Vorschau eine Aufbau-Strecke statt einer Verkaufsstrecke —
 *       ohne Kaufabfrage und ohne Dankes-Mail nach dem Kauf.
 * v1.3: VERSANDZEIT. Die erste Mail geht sofort raus, alle weiteren zu
 *       einer festen Uhrzeit — sonst landen sie irgendwann nachts, weil
 *       die Wartezeiten ab dem Eintritt rechnen. Waehlbar in der Vorschau.
 * v1.2: • DIGISTORE24-LINK WIRD ERKANNT. Produktname und Preis stehen im
 *         Entwurf; bei einer echten Produktnummer kommt der Start
 *         "Kauf ueber Digistore24" dazu (fuer Upsell-Strecken).
 *       • DIE STARTAUSWAHL WANDERT IN DIE VORSCHAU. Vorher musste man sie
 *         treffen, bevor irgendetwas ueber das Angebot bekannt war.
 * v1.1: Vorschau statt Blindflug, Absender-Vorabpruefung.
 *
 * "KI-Funnel": Link einer Angebotsseite eingeben, die komplette Kampagne
 * entsteht auf der Buehne — Tags, Sequenzen, Wartezeiten, Bedingung.
 *
 * Backend: POST /member/autoresponder/flows/ai/preview  -> Entwurf
 *          POST /member/autoresponder/flows/ai          -> anlegen
 *
 * WARUM EIN EIGENES BLATT: member-ar-flows.js baut seine Liste bei jeder
 * Aenderung neu auf. Ein Ueberschreiben von GLArFlows.render haette den
 * internen reload-Aufruf nicht erwischt (der zeigt auf die lokale Funktion).
 * Deshalb ein leiser Waechter, der den Knopf nach jedem Neuaufbau setzt.
 *
 * Kein MutationObserver — Intervall mit Wachflagge.
 */
(function () {
  'use strict';

  var ok = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };
  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };

  var busy = false;
  var draft = null;      // Entwurf der KI, reist beim Anlegen zurueck
  var lastUrl = '';
  var measure = '';      // 'purchase' oder 'click' — Wahl bleibt beim Neuzeichnen

  function styles() {
    if (document.getElementById('gl-araf-styles')) return;
    var css =
      '.gl-araf-btn{background:#111C33;color:#fff;border:0;border-radius:9px;padding:9px 13px;' +
        'font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;flex-shrink:0;' +
        'margin-right:8px;line-height:1}' +
      '.gl-araf-box{margin-bottom:12px;padding:14px;background:var(--card-bg,#fff);' +
        'border:1px solid var(--border,#e5e7eb);border-radius:12px}' +
      '.gl-araf-h{font-size:14px;font-weight:700;color:var(--text,#1e293b);margin-bottom:4px}' +
      '.gl-araf-sub{font-size:11.5px;color:var(--text-muted,#94a3b8);line-height:1.5;' +
        'margin-bottom:12px}' +
      '.gl-araf-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:var(--text-muted,#94a3b8);margin:12px 0 6px}' +
      '.gl-araf-in,.gl-araf-sel,.gl-araf-ta{width:100%;box-sizing:border-box;padding:10px 12px;' +
        'font-size:14px;border:1px solid var(--border,#e2e8f0);border-radius:9px;' +
        'background:var(--card-bg,#fff);color:var(--text,#1e293b);font-family:inherit}' +
      '.gl-araf-ta{min-height:64px;resize:vertical}' +
      '.gl-araf-row{display:flex;gap:8px;margin-top:14px}' +
      '.gl-araf-row button{flex:1;padding:11px;border-radius:9px;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;border:1px solid var(--border,#e2e8f0);' +
        'background:var(--card-bg,#fff);color:var(--text-muted,#64748b)}' +
      '.gl-araf-row button.pri{background:#0891B2;color:#fff;border-color:#0891B2}' +
      '.gl-araf-row button:disabled{opacity:.55;cursor:default}' +
      '.gl-araf-st{margin-top:12px;font-size:12px;color:#155E75;background:#ECFEFF;' +
        'border-radius:9px;padding:9px 11px;line-height:1.45}' +
      '.gl-araf-warn{font-size:12px;color:#92400E;background:#FEF3C7;border-radius:9px;' +
        'padding:9px 11px;line-height:1.45;margin-bottom:12px}' +
      '.gl-araf-ds{font-size:12px;color:#166534;background:#DCFCE7;border-radius:9px;' +
        'padding:9px 11px;line-height:1.45;margin-bottom:12px}' +
      '.gl-araf-sec{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:var(--text-muted,#94a3b8);margin:14px 0 7px}' +
      '.gl-araf-m{display:flex;gap:9px;padding:9px 0;border-top:1px solid var(--border,#eef2f7)}' +
      '.gl-araf-no{flex-shrink:0;width:22px;height:22px;border-radius:50%;background:#ECFEFF;' +
        'color:#155E75;font-size:11px;font-weight:700;display:flex;align-items:center;' +
        'justify-content:center;margin-top:1px}' +
      '.gl-araf-mb{flex:1;min-width:0}' +
      '.gl-araf-ms{font-size:13px;font-weight:600;color:var(--text,#1e293b);line-height:1.35}' +
      '.gl-araf-mx{font-size:11px;color:var(--text-muted,#94a3b8);margin-top:3px;line-height:1.45;' +
        'display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}' +
      '.gl-araf-d{flex-shrink:0;font-size:10px;font-weight:700;color:#64748b;background:#F1F5F9;' +
        'border-radius:99px;padding:3px 7px;align-self:flex-start;margin-top:1px;white-space:nowrap}' +
      '@media(max-width:560px){.gl-araf-btn{margin-right:6px;padding:9px 10px;font-size:12.5px}}' +
      'body.gl-ar-dark .gl-araf-box{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-araf-h,body.gl-ar-dark .gl-araf-ms{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-araf-m{border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-araf-d{background:rgba(148,163,184,.14);color:#cbd5e1}' +
      'body.gl-ar-dark .gl-araf-in,body.gl-ar-dark .gl-araf-sel,body.gl-ar-dark .gl-araf-ta{' +
        'background:#0B1220;color:#e2e8f0;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-araf-st{background:rgba(34,211,238,.14);color:#a5f3fc}' +
      'body.gl-ar-dark .gl-araf-ds{background:rgba(22,163,74,.16);color:#bbf7d0}';
    var s = document.createElement('style');
    s.id = 'gl-araf-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Reiner Text aus dem Mail-HTML, gekuerzt fuer die Vorschauzeile. */
  function plain(html) {
    var d = document.createElement('div');
    d.innerHTML = String(html || '');
    var t = (d.textContent || '').replace(/\s+/g, ' ').trim();
    return t.length > 140 ? t.slice(0, 140) + '\u2026' : t;
  }

  function delayLbl(s) {
    if (!s.delay_amount) return 'sofort';
    var u = { minutes: 'Min', hours: 'Std', days: s.delay_amount === 1 ? 'Tag' : 'Tage' };
    return '+' + s.delay_amount + ' ' + (u[s.delay_unit] || 'Tage');
  }

  function mailRow(s, i) {
    return '<div class="gl-araf-m"><div class="gl-araf-no">' + (i + 1) + '</div>' +
      '<div class="gl-araf-mb"><div class="gl-araf-ms">' + esc(s.subject) + '</div>' +
      '<div class="gl-araf-mx">' + esc(plain(s.body_html)) + '</div></div>' +
      '<div class="gl-araf-d">' + esc(delayLbl(s)) + '</div></div>';
  }

  /** Was aus dem Link erkannt wurde. Leer, wenn es kein Haendlerlink war. */
  function productNote(p) {
    if (!p || !p.id) return '';
    var t = [];
    if (p.source === 'ds24') t.push('Digistore24-Produkt ' + p.id);
    else if (p.source === 'amazon') t.push('Amazon-Partnerlink');
    else t.push('Seite mit Partner-Kennung');
    if (p.name) t.push(p.name);
    var pr = Number(p.price) || 0;
    if (pr > 0) t.push(pr.toFixed(2).replace('.', ',') + ' \u20ac');
    return 'Erkannt: ' + t.join(' \u00b7 ');
  }

  // ────────────────────────────────────────────── Schritt 1: Eingabe

  function form() {
    return '<div class="gl-araf-box" id="gl-araf-box">' +
      '<div class="gl-araf-h">\u2728 Funnel aus Verkaufsseite</div>' +
      '<div class="gl-araf-sub">Die KI liest die Seite und schl\u00e4gt die komplette ' +
        'Kampagne vor: Tags, Mail-Strecke, Wartezeiten, Pr\u00fcfung und Abschluss. ' +
        'Verkaufsseite oder Freebie-Seite erkennt sie selbst. Du siehst den Entwurf, ' +
        'bevor etwas angelegt wird.</div>' +
      '<div class="gl-araf-lbl" style="margin-top:0">Link zur Seite</div>' +
      '<input class="gl-araf-in" id="gl-araf-url" type="url" inputmode="url" ' +
        'autocomplete="off" placeholder="https://\u2026" value="' + esc(lastUrl) + '">' +
      '<div class="gl-araf-sub" style="margin:6px 0 0">Promolinks von Digistore24 werden ' +
        'erkannt \u2014 Produktname und Preis kommen dann automatisch dazu.</div>' +
      '<div class="gl-araf-lbl">Wunsch an die KI (optional)</div>' +
      '<textarea class="gl-araf-ta" id="gl-araf-extra" maxlength="600" ' +
        'placeholder="z.\u00a0B. Zielgruppe, Tonfall, Angebot endet am \u2026"></textarea>' +
      '<div class="gl-araf-row">' +
        '<button type="button" id="gl-araf-cancel">Abbrechen</button>' +
        '<button type="button" class="pri" id="gl-araf-go">Vorschau erstellen</button>' +
      '</div>' +
      '<div id="gl-araf-status"></div>' +
    '</div>';
  }

  /** Fortschritt in Worten. Der Aufruf dauert bis zu einer Minute. */
  function ticker(box) {
    var steps = [
      'Seite wird gelesen\u2026',
      'Angebot und Zielgruppe werden erfasst\u2026',
      'Hauptstrecke wird geschrieben \u2014 das dauert ein bis zwei Minuten\u2026',
      'Nachfass-Mails werden geschrieben\u2026',
      'Fast fertig\u2026'
    ];
    var i = 0;
    box.innerHTML = '<div class="gl-araf-st">' + steps[0] + '</div>';
    return setInterval(function () {
      i = Math.min(i + 1, steps.length - 1);
      box.innerHTML = '<div class="gl-araf-st">' + steps[i] + '</div>';
    }, 9000);
  }

  // ────────────────────────────────────────────── Schritt 2: Vorschau

  function preview(root) {
    var wrap = document.getElementById('gl-arf-formwrap');
    if (!wrap || !draft) return;
    var s1 = draft.seq1 || [], s2 = draft.seq2 || [], s3 = draft.seq3 || [];
    var th = draft.thanks || {};
    var p = draft.product || {};
    var note = productNote(p);
    // Freebie-Seite: es gibt keinen Kauf, auf den geprueft werden koennte.
    var isLead = draft.type === 'lead';
    // Vorgabe: bei einem Digistore24-Promolink ist der Affiliate-Fall der
    // haeufigere. Falsch herum waere es teuer — "Gekauft" ohne eigenen IPN
    // schickt am Ende ALLE in den Nein-Weg, auch die Kaeufer.
    if (!measure) measure = (isLead || p.source === 'ds24') ? 'click' : 'purchase';
    var byClick = measure === 'click';
    // Der Kauf-Start ergibt nur mit echter Produktnummer Sinn — sonst
    // wuerde ihn JEDER Kauf des Mandanten ausloesen.
    var buyStart = p.source === 'ds24' && p.id;
    // Die Klicker-Strecke laeuft nur, wenn der Klick das Signal ist. Bei
    // gemessenem Kauf steht dort die Dankes-Mail.
    var nClick = byClick ? s3.length : 0;

    wrap.innerHTML = '<div class="gl-araf-box" id="gl-araf-box">' +
      '<div class="gl-araf-h">Entwurf</div>' +
      '<div class="gl-araf-sub">' + (s1.length + s2.length + nClick + (byClick ? 0 : 1)) +
        ' Mails \u00b7 ' + (isLead ? 'Aufbau-Strecke' : 'Verkaufsstrecke') + '. ' +
        'Nach dem Anlegen kannst du jede einzelne auf der B\u00fchne \u00e4ndern.</div>' +
      (note ? '<div class="gl-araf-ds">' + esc(note) + '</div>' : '') +
      (isLead ? '<div class="gl-araf-ds">Erkannt: Seite mit kostenlosem Angebot. ' +
        'Die Strecke liefert erst aus und baut Vertrauen auf \u2014 statt einer ' +
        'Kaufabfrage wird sortiert, wer die Links anklickt.</div>' : '') +
      '<div class="gl-araf-lbl" style="margin-top:0">Name der Kampagne</div>' +
      '<input class="gl-araf-in" id="gl-araf-name" maxlength="120" value="' +
        esc(draft.name) + '">' +
      '<div class="gl-araf-lbl">Wann startet die Kampagne?</div>' +
      '<select class="gl-araf-sel" id="gl-araf-start">' +
        '<option value="start_doi">Anmeldung best\u00e4tigt</option>' +
        '<option value="start_tag">Tag wird vergeben (lead-' + esc(draft.tag) + ')</option>' +
        (buyStart ? '<option value="start_purchase">Kauf von Produkt ' +
          esc(p.id) + '</option>' : '') +
        '<option value="start_manual">Nur manuell</option>' +
      '</select>' +
      '<div class="gl-araf-lbl">Versandzeit der Folge-Mails</div>' +
      '<select class="gl-araf-sel" id="gl-araf-hour">' +
        [7, 9, 11, 14, 18].map(function (h) {
          return '<option value="' + h + '"' + (h === 9 ? ' selected' : '') + '>' +
            h + ':00 Uhr</option>';
        }).join('') +
      '</select>' +
      '<div class="gl-araf-sub" style="margin:6px 0 0">Mail 1 geht sofort raus. ' +
        'Alle weiteren laufen \u00fcber ein Zeitfenster \u2014 so kommt nichts ' +
        'mitten in der Nacht an.</div>' +
      (isLead ? '' :
        '<div class="gl-araf-lbl">Woran wird der Erfolg gemessen?</div>' +
        '<select class="gl-araf-sel" id="gl-araf-measure">' +
          '<option value="purchase"' + (byClick ? '' : ' selected') + '>' +
            'Kauf \u2014 mein eigenes Produkt mit Digistore24-IPN</option>' +
          '<option value="click"' + (byClick ? ' selected' : '') + '>' +
            'Klick auf den Angebotslink \u2014 fremdes Produkt als Affiliate</option>' +
        '</select>' +
        '<div class="gl-araf-sub" style="margin:6px 0 0">Bei einem fremden Produkt ' +
          'geht die Kaufmeldung an den Verk\u00e4ufer, nicht an dich \u2014 ein Kauf ' +
          'ist dann nicht messbar. Die Kampagne sortiert stattdessen nach Klick auf ' +
          'den Angebotslink.</div>') +
      '<div class="gl-araf-sec">' +
        (isLead ? 'Auslieferung und Aufbau' : 'Verkaufssequenz') + '</div>' +
      s1.map(mailRow).join('') +
      (nClick ? '<div class="gl-araf-sec">Wenn geklickt \u2014 Interessenten</div>' +
        s3.map(mailRow).join('') : '') +
      (s2.length ? '<div class="gl-araf-sec">Nachfassen \u2014 wenn ' +
        (byClick ? 'kein Klick' : 'kein Kauf') + '</div>' +
        s2.map(mailRow).join('') : '') +
      (byClick ? '' : '<div class="gl-araf-sec">Nach dem Kauf</div>' +
        mailRow({ subject: th.subject, body_html: th.body_html, delay_amount: 0 }, 0)) +
      '<div class="gl-araf-row">' +
        '<button type="button" id="gl-araf-back">Zur\u00fcck</button>' +
        '<button type="button" class="pri" id="gl-araf-apply">Kampagne anlegen</button>' +
      '</div>' +
      '<div id="gl-araf-status"></div>' +
    '</div>';

    document.getElementById('gl-araf-back').onclick = function () {
      if (busy) return;
      draft = null;
      measure = '';
      openForm(root);
    };
    document.getElementById('gl-araf-apply').onclick = function () { apply(root); };

    // Die Auswahl aendert, was unten steht (Dankes-Mail, Beschriftungen).
    // Deshalb neu zeichnen statt nur den Wert zu merken.
    var mEl = document.getElementById('gl-araf-measure');
    if (mEl) mEl.onchange = function () {
      if (busy) return;
      measure = mEl.value === 'click' ? 'click' : 'purchase';
      preview(root);
    };
  }

  // ────────────────────────────────────────────── Aufrufe

  async function post(path, body) {
    try {
      API.lastError = '';
      var r = await API.post(path, body);
      return { r: r, m: r ? '' : (API.lastError || '') };
    } catch (e) {
      return { r: null, m: (e && e.message) ? e.message : '' };
    }
  }

  async function makeDraft(root) {
    if (busy) return;
    var url = (document.getElementById('gl-araf-url').value || '').trim();
    var extra = (document.getElementById('gl-araf-extra').value || '').trim();
    if (!/^https?:\/\/.{6,}/i.test(url)) {
      err('Bitte den vollst\u00e4ndigen Link zur Seite eingeben');
      return;
    }
    lastUrl = url;

    var btn = document.getElementById('gl-araf-go');
    var box = document.getElementById('gl-araf-status');
    busy = true;
    btn.disabled = true;
    btn.textContent = 'Arbeitet\u2026';
    var tick = ticker(box);

    var out;
    if (window.GLArAiJob) {
      var jr = await window.GLArAiJob.draft(url, extra);
      out = jr.draft ? { r: { draft: jr.draft, url: jr.url }, m: '' } : { r: null, m: jr.error || '' };
    } else {
      out = await post('/member/autoresponder/flows/ai/preview', { url: url, extra: extra });
    }

    clearInterval(tick);
    busy = false;
    // Die Liste kann sich waehrend des Wartens neu aufgebaut haben.
    btn = document.getElementById('gl-araf-go') || btn;
    box = document.getElementById('gl-araf-status') || box;
    btn.disabled = false;
    btn.textContent = 'Vorschau erstellen';

    if (!out.r || !out.r.draft) {
      var msg = out.m || 'Der Entwurf konnte nicht erstellt werden';
      box.innerHTML = '<div class="gl-araf-warn" role="alert"><strong>Nicht geklappt:</strong> ' +
        esc(msg) + '</div>';
      return;
    }
    draft = out.r.draft;
    preview(root);
  }

  async function apply(root) {
    if (busy || !draft) return;
    var nameEl = document.getElementById('gl-araf-name');
    var startEl = document.getElementById('gl-araf-start');
    if (nameEl && nameEl.value.trim()) draft.name = nameEl.value.trim();
    var start = startEl ? startEl.value : 'start_doi';

    var btn = document.getElementById('gl-araf-apply');
    busy = true;
    btn.disabled = true;
    btn.textContent = 'Legt an\u2026';

    var hourEl = document.getElementById('gl-araf-hour');
    var hour = hourEl ? parseInt(hourEl.value, 10) : 9;

    var out = await post('/member/autoresponder/flows/ai',
      { url: lastUrl, start: start, draft: draft,
        hour: isNaN(hour) ? 9 : hour, measure: measure });

    busy = false;
    btn = document.getElementById('gl-araf-apply') || btn;
    btn.disabled = false;
    btn.textContent = 'Kampagne anlegen';

    if (!out.r || !out.r.id) {
      err(out.m || 'Die Kampagne konnte nicht angelegt werden');
      return;
    }
    ok('Kampagne angelegt \u2014 bitte alle Mails pr\u00fcfen');
    if (out.r.warn) err(out.r.warn);

    draft = null;
    measure = '';
    var b = document.getElementById('gl-araf-box');
    if (b) b.remove();
    var reload = function () { if (root && window.GLArFlows) window.GLArFlows.render(root); };
    if (window.GLArStage) window.GLArStage.open(out.r.id, reload);
    else reload();
  }

  /**
   * Versandbereitschaft VOR dem KI-Aufruf. Ohne bestaetigte Absenderdomain
   * kann die Kampagne spaeter nichts senden — das jetzt zu sagen kostet eine
   * schnelle Abfrage und spart einen teuren, nutzlosen KI-Lauf.
   */
  async function openForm(root) {
    var wrap = document.getElementById('gl-arf-formwrap');
    if (!wrap) return;
    wrap.innerHTML = form();

    var url = document.getElementById('gl-araf-url');
    document.getElementById('gl-araf-cancel').onclick = function () {
      if (busy) return;
      wrap.innerHTML = '';
    };
    document.getElementById('gl-araf-go').onclick = function () { makeDraft(root); };
    if (url) url.focus();

    var h = null;
    try { h = await API.get('/member/autoresponder/health'); } catch (e) { h = null; }
    if (!h || h.send_ready !== false) return;
    var box = document.getElementById('gl-araf-box');
    if (!box) return;
    var w = document.createElement('div');
    w.className = 'gl-araf-warn';
    w.textContent = 'Versand noch nicht m\u00f6glich: ' +
      (h.reason || 'Es fehlt eine best\u00e4tigte Absenderdomain.') +
      ' Der Entwurf l\u00e4sst sich trotzdem erstellen.';
    box.insertBefore(w, box.children[2] || null);
  }

  function toggle(root) {
    if (document.getElementById('gl-araf-box')) {
      if (busy) return;
      var wrap = document.getElementById('gl-arf-formwrap');
      if (wrap) wrap.innerHTML = '';
      draft = null;
      measure = '';
      return;
    }
    if (draft) { preview(root); return; }
    openForm(root);
  }

  /** Waechter: setzt den Knopf nach jedem Neuaufbau der Liste wieder. */
  function watch() {
    var anchor = document.getElementById('gl-arf-new');
    if (!anchor || document.getElementById('gl-araf-btn')) return;
    styles();
    var wrap = document.getElementById('gl-arf-formwrap');
    var root = (wrap && wrap.parentNode) ? wrap.parentNode : null;

    var b = document.createElement('button');
    b.id = 'gl-araf-btn';
    b.type = 'button';
    b.className = 'gl-araf-btn';
    b.textContent = '\u2728 KI-Funnel';
    b.setAttribute('aria-label', 'Funnel aus einer Verkaufsseite erstellen');
    b.onclick = function () { toggle(root); };
    anchor.parentNode.insertBefore(b, anchor);
  }

  setInterval(watch, 900);
})();
