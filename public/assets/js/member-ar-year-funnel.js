/**
 * member-ar-year-funnel.js v1.0 (27.08.2026)
 *
 * "Dauer-Kampagne": viele Promolinks auf einmal einfuegen. Die KI liest
 * jede Seite selbst, ordnet sie ein, und der Angebotsmotor entscheidet
 * danach bei jedem Versandtermin neu, welches Angebot zu welchem Kontakt
 * passt — nach Klickverhalten und Saison.
 *
 * Backend: POST /member/autoresponder/flows/year       -> anlegen
 *          GET  /member/autoresponder/flows/{id}/year  -> Fortschritt
 *
 * WARUM KEINE VORSCHAU WIE BEIM KI-FUNNEL: dort wird EINE Seite gelesen,
 * das dauert Sekunden. Hier sind es bis zu hundert. Eine Vorschau muesste
 * den Nutzer minutenlang warten lassen, bevor er ueberhaupt etwas sieht.
 * Stattdessen entsteht die Kampagne sofort als Entwurf, und der Aufbau
 * laeuft sichtbar im Hintergrund — abbrechen kann man ihn jederzeit, indem
 * man die Kampagne loescht.
 *
 * WARUM EIN EIGENES BLATT: member-ar-flows.js baut seine Liste bei jeder
 * Aenderung neu auf. Ein Ueberschreiben von GLArFlows.render haette den
 * internen reload-Aufruf nicht erwischt. Deshalb ein leiser Waechter, der
 * den Knopf nach jedem Neuaufbau wieder setzt.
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

  var DAYS = [['1', 'Mo'], ['2', 'Di'], ['3', 'Mi'], ['4', 'Do'],
              ['5', 'Fr'], ['6', 'Sa'], ['7', 'So']];
  var DEFAULT_DAYS = { 1: 1, 2: 1, 4: 1, 5: 1 };

  var busy = false;
  var poll = null;        // Kennung des Fortschritts-Intervalls
  var watchId = null;

  function styles() {
    if (document.getElementById('gl-aryf-styles')) return;
    var css =
      '.gl-aryf-btn{background:#0F766E;color:#fff;border:0;border-radius:9px;padding:9px 13px;' +
        'font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;flex-shrink:0;' +
        'margin-right:8px;line-height:1}' +
      '.gl-aryf-box{margin-bottom:12px;padding:14px;background:var(--card-bg,#fff);' +
        'border:1px solid var(--border,#e5e7eb);border-radius:12px}' +
      '.gl-aryf-h{font-size:14px;font-weight:700;color:var(--text,#1e293b);margin-bottom:4px}' +
      '.gl-aryf-sub{font-size:11.5px;color:var(--text-muted,#94a3b8);line-height:1.5;' +
        'margin-bottom:12px}' +
      '.gl-aryf-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:var(--text-muted,#94a3b8);margin:12px 0 6px}' +
      '.gl-aryf-in,.gl-aryf-sel,.gl-aryf-ta{width:100%;box-sizing:border-box;padding:10px 12px;' +
        'font-size:14px;border:1px solid var(--border,#e2e8f0);border-radius:9px;' +
        'background:var(--card-bg,#fff);color:var(--text,#1e293b);font-family:inherit}' +
      '.gl-aryf-ta{min-height:132px;resize:vertical;font-size:13px;line-height:1.5}' +
      '.gl-aryf-days{display:flex;gap:6px;flex-wrap:wrap}' +
      '.gl-aryf-d{flex:1;min-width:42px;padding:9px 0;text-align:center;border-radius:9px;' +
        'border:1px solid var(--border,#e2e8f0);background:var(--card-bg,#fff);cursor:pointer;' +
        'font-size:12.5px;font-weight:700;color:var(--text-muted,#94a3b8);font-family:inherit}' +
      '.gl-aryf-d.on{background:#0F766E;border-color:#0F766E;color:#fff}' +
      '.gl-aryf-two{display:flex;gap:8px}.gl-aryf-two>*{flex:1;min-width:0}' +
      '.gl-aryf-row{display:flex;gap:8px;margin-top:14px}' +
      '.gl-aryf-row button{flex:1;padding:11px;border-radius:9px;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;border:1px solid var(--border,#e2e8f0);' +
        'background:var(--card-bg,#fff);color:var(--text-muted,#64748b)}' +
      '.gl-aryf-row button.pri{background:#0F766E;color:#fff;border-color:#0F766E}' +
      '.gl-aryf-row button:disabled{opacity:.55;cursor:default}' +
      '.gl-aryf-st{margin-top:12px;font-size:12px;color:#134E4A;background:#F0FDFA;' +
        'border-radius:9px;padding:10px 12px;line-height:1.5}' +
      '.gl-aryf-bar{height:6px;border-radius:99px;background:rgba(148,163,184,.25);' +
        'margin-top:8px;overflow:hidden}' +
      '.gl-aryf-bar i{display:block;height:100%;background:#0F766E;border-radius:99px;' +
        'transition:width .4s ease}' +
      '.gl-aryf-warn{font-size:12px;color:#92400E;background:#FEF3C7;border-radius:9px;' +
        'padding:9px 11px;line-height:1.45;margin-bottom:12px}' +
      '.gl-aryf-cnt{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:5px}' +
      '@media(max-width:560px){.gl-aryf-btn{margin-right:6px;padding:9px 10px;font-size:12.5px}}' +
      'body.gl-ar-dark .gl-aryf-box{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-aryf-h{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-aryf-in,body.gl-ar-dark .gl-aryf-sel,body.gl-ar-dark .gl-aryf-ta,' +
        'body.gl-ar-dark .gl-aryf-d{background:#0B1220;color:#e2e8f0;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-aryf-d.on{background:#0F766E;border-color:#0F766E;color:#fff}' +
      'body.gl-ar-dark .gl-aryf-st{background:rgba(15,118,110,.18);color:#99f6e4}';
    var s = document.createElement('style');
    s.id = 'gl-aryf-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function stopPoll() {
    if (poll) { clearInterval(poll); poll = null; }
  }

  // ────────────────────────────────────────────── Eingabe

  function form() {
    return '<div class="gl-aryf-box" id="gl-aryf-box">' +
      '<div class="gl-aryf-h">\u267e\ufe0f Dauer-Kampagne</div>' +
      '<div class="gl-aryf-sub">Viele Promolinks auf einmal. Die KI liest jede Seite, ' +
        'ordnet sie nach Thema und Saison ein und schreibt die Mails. Danach entscheidet ' +
        'die Kampagne bei jedem Versand neu, welches Angebot zu welchem Kontakt passt \u2014 ' +
        'nach dem, worauf er geklickt hat.</div>' +
      '<div class="gl-aryf-lbl" style="margin-top:0">Name</div>' +
      '<input class="gl-aryf-in" id="gl-aryf-name" maxlength="120" ' +
        'placeholder="z.\u00a0B. Finanzangebote 2026">' +
      '<div class="gl-aryf-lbl">Links \u2014 einer je Zeile</div>' +
      '<textarea class="gl-aryf-ta" id="gl-aryf-links" ' +
        'placeholder="https://\u2026&#10;https://\u2026&#10;https://\u2026"></textarea>' +
      '<div class="gl-aryf-cnt" id="gl-aryf-cnt">Noch keine Links erkannt</div>' +
      '<div class="gl-aryf-lbl">Versandtage</div>' +
      '<div class="gl-aryf-days" id="gl-aryf-days">' +
        DAYS.map(function (d) {
          return '<button type="button" class="gl-aryf-d' + (DEFAULT_DAYS[d[0]] ? ' on' : '') +
            '" data-day="' + d[0] + '">' + d[1] + '</button>';
        }).join('') +
      '</div>' +
      '<div class="gl-aryf-lbl">Uhrzeit und Start</div>' +
      '<div class="gl-aryf-two">' +
        '<select class="gl-aryf-sel" id="gl-aryf-hour">' +
          [7, 9, 11, 14, 18].map(function (h) {
            return '<option value="' + h + '"' + (h === 9 ? ' selected' : '') + '>' +
              h + ':00 Uhr</option>';
          }).join('') +
        '</select>' +
        '<select class="gl-aryf-sel" id="gl-aryf-start">' +
          '<option value="start_doi">Anmeldung best\u00e4tigt</option>' +
          '<option value="start_manual">Nur manuell</option>' +
        '</select>' +
      '</div>' +
      '<div class="gl-aryf-lbl">Wunsch an die KI (optional)</div>' +
      '<textarea class="gl-aryf-ta" id="gl-aryf-extra" maxlength="600" style="min-height:64px" ' +
        'placeholder="z.\u00a0B. Zielgruppe, Tonfall, wer schreibt"></textarea>' +
      '<div class="gl-aryf-row">' +
        '<button type="button" id="gl-aryf-cancel">Abbrechen</button>' +
        '<button type="button" class="pri" id="gl-aryf-go">Kampagne anlegen</button>' +
      '</div>' +
      '<div id="gl-aryf-status"></div>' +
    '</div>';
  }

  /** Links im Feld zaehlen — sofortige Rueckmeldung statt Ueberraschung. */
  function countLinks() {
    var ta = document.getElementById('gl-aryf-links');
    var el = document.getElementById('gl-aryf-cnt');
    if (!ta || !el) return 0;
    var seen = {};
    (ta.value || '').split(/[\r\n]+/).forEach(function (line) {
      var m = line.match(/https?:\/\/[^\s<>"']{6,500}/i);
      if (m) seen[m[0].replace(/[.,;)]+$/, '')] = 1;
    });
    var n = Object.keys(seen).length;
    el.textContent = n === 0 ? 'Noch keine Links erkannt'
      : (n === 1 ? '1 Link erkannt \u2014 mindestens zwei werden gebraucht'
        : n + ' Links erkannt' + (n > 100 ? ' \u2014 nur die ersten 100 werden genommen' : ''));
    return n;
  }

  function pickedDays() {
    var out = [];
    document.querySelectorAll('#gl-aryf-days .gl-aryf-d.on').forEach(function (b) {
      out.push(parseInt(b.getAttribute('data-day'), 10));
    });
    return out;
  }

  // ────────────────────────────────────────────── Fortschritt

  function progress(id, root) {
    var wrap = document.getElementById('gl-arf-formwrap');
    if (!wrap) return;
    wrap.innerHTML = '<div class="gl-aryf-box" id="gl-aryf-box">' +
      '<div class="gl-aryf-h">Kampagne wird aufgebaut</div>' +
      '<div class="gl-aryf-sub">Die Seiten werden gelesen und die Mails geschrieben. ' +
        'Das l\u00e4uft im Hintergrund \u2014 du kannst die Seite verlassen.</div>' +
      '<div id="gl-aryf-prog"><div class="gl-aryf-st">Wird gestartet\u2026</div></div>' +
      '<div class="gl-aryf-row">' +
        '<button type="button" id="gl-aryf-close">Schlie\u00dfen</button>' +
        '<button type="button" class="pri" id="gl-aryf-open">Zur Kampagne</button>' +
      '</div></div>';

    document.getElementById('gl-aryf-close').onclick = function () {
      stopPoll();
      wrap.innerHTML = '';
      if (root && window.GLArFlows) window.GLArFlows.render(root);
    };
    document.getElementById('gl-aryf-open').onclick = function () {
      stopPoll();
      wrap.innerHTML = '';
      if (window.GLArStage) window.GLArStage.open(id, function () {
        if (root && window.GLArFlows) window.GLArFlows.render(root);
      });
    };

    var tick = function () {
      var box = document.getElementById('gl-aryf-prog');
      // Das Blatt ist weg (Seitenwechsel) — dann hat das Nachfragen keinen
      // Zweck mehr und wuerde nur weiter Anfragen erzeugen.
      if (!box) { stopPoll(); return; }
      Promise.resolve(API.get('/member/autoresponder/flows/' + id + '/year'))
        .then(function (r) {
          if (!r) return;
          var box2 = document.getElementById('gl-aryf-prog');
          if (!box2) { stopPoll(); return; }
          box2.innerHTML = render(r);
          var imp = (r.jobs && r.jobs.import) || {};
          var mails = (r.jobs && r.jobs.mails) || {};
          if (imp.status === 'done' && mails.status === 'done') stopPoll();
        })
        .catch(function () { /* naechster Durchlauf */ });
    };
    stopPoll();
    tick();
    poll = setInterval(tick, 6000);
  }

  function render(r) {
    var imp = (r.jobs && r.jobs.import) || null;
    var mai = (r.jobs && r.jobs.mails) || null;
    var offers = r.offers || [];
    var texts = 0;
    offers.forEach(function (o) { texts += (o.mails || 0); });

    var h = '';
    if (imp) {
      var pct = imp.total > 0 ? Math.round(100 * imp.done / imp.total) : 0;
      h += '<div class="gl-aryf-st">Seiten gelesen: ' + imp.done + ' von ' + imp.total +
        '<div class="gl-aryf-bar"><i style="width:' + pct + '%"></i></div></div>';
    }
    if (mai) {
      h += '<div class="gl-aryf-st">Mails geschrieben: ' + texts +
        (mai.status === 'done' ? ' \u2014 fertig' : ' \u2014 l\u00e4uft\u2026') + '</div>';
    }
    if (offers.length) {
      h += '<div class="gl-aryf-st">' + offers.length + ' Angebote in der Bibliothek' +
        (r.ready ? ' \u00b7 sendebereit' : '') + '</div>';
    }
    if (r.ready) {
      h += '<div class="gl-aryf-st">Die Kampagne ist noch ein <strong>Entwurf</strong>. ' +
        'Pr\u00fcfe ein paar Mails und stelle sie dann auf aktiv.</div>';
    }
    return h || '<div class="gl-aryf-st">Wird gestartet\u2026</div>';
  }

  // ────────────────────────────────────────────── Anlegen

  function create(root) {
    if (busy) return;
    var n = countLinks();
    if (n < 2) { err('Bitte mindestens zwei Links eingeben'); return; }
    var days = pickedDays();
    if (!days.length) { err('Bitte mindestens einen Versandtag w\u00e4hlen'); return; }

    var body = {
      links: (document.getElementById('gl-aryf-links').value || ''),
      name:  (document.getElementById('gl-aryf-name').value || '').trim(),
      extra: (document.getElementById('gl-aryf-extra').value || '').trim(),
      start: document.getElementById('gl-aryf-start').value,
      hour:  parseInt(document.getElementById('gl-aryf-hour').value, 10) || 9,
      days:  days
    };

    var btn = document.getElementById('gl-aryf-go');
    busy = true;
    btn.disabled = true;
    btn.textContent = 'Legt an\u2026';

    Promise.resolve(API.post('/member/autoresponder/flows/year', body))
      .then(function (r) {
        busy = false;
        if (!r || !r.id) { err('Die Kampagne konnte nicht angelegt werden'); return; }
        ok(r.links + ' Links werden eingelesen');
        progress(r.id, root);
      })
      .catch(function (e) {
        busy = false;
        var b = document.getElementById('gl-aryf-go');
        if (b) { b.disabled = false; b.textContent = 'Kampagne anlegen'; }
        err((e && e.message) ? e.message : 'Die Kampagne konnte nicht angelegt werden');
      });
  }

  async function openForm(root) {
    var wrap = document.getElementById('gl-arf-formwrap');
    if (!wrap) return;
    stopPoll();
    wrap.innerHTML = form();

    document.getElementById('gl-aryf-cancel').onclick = function () {
      if (busy) return;
      wrap.innerHTML = '';
    };
    document.getElementById('gl-aryf-go').onclick = function () { create(root); };
    document.getElementById('gl-aryf-links').addEventListener('input', countLinks);
    document.getElementById('gl-aryf-days').addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-day]') : null;
      if (b) b.classList.toggle('on');
    });

    // Versandbereitschaft vorab: ohne bestaetigte Absenderdomain kann die
    // Kampagne spaeter nichts senden. Das jetzt zu sagen kostet eine
    // schnelle Abfrage und spart einen langen, nutzlosen Aufbau.
    var h = null;
    try { h = await API.get('/member/autoresponder/health'); } catch (e) { h = null; }
    if (!h || h.send_ready !== false) return;
    var box = document.getElementById('gl-aryf-box');
    if (!box) return;
    var w = document.createElement('div');
    w.className = 'gl-aryf-warn';
    w.textContent = 'Versand noch nicht m\u00f6glich: ' +
      (h.reason || 'Es fehlt eine best\u00e4tigte Absenderdomain.') +
      ' Die Kampagne l\u00e4sst sich trotzdem aufbauen.';
    box.insertBefore(w, box.children[2] || null);
  }

  function toggle(root) {
    if (document.getElementById('gl-aryf-box')) {
      if (busy) return;
      stopPoll();
      var wrap = document.getElementById('gl-arf-formwrap');
      if (wrap) wrap.innerHTML = '';
      return;
    }
    openForm(root);
  }

  /** Waechter: setzt den Knopf nach jedem Neuaufbau der Liste wieder. */
  function watch() {
    var anchor = document.getElementById('gl-arf-new');
    if (!anchor || document.getElementById('gl-aryf-btn')) return;
    styles();
    var wrap = document.getElementById('gl-arf-formwrap');
    var root = (wrap && wrap.parentNode) ? wrap.parentNode : null;

    var b = document.createElement('button');
    b.id = 'gl-aryf-btn';
    b.type = 'button';
    b.className = 'gl-aryf-btn';
    b.textContent = '\u267e\ufe0f Dauer-Kampagne';
    b.setAttribute('aria-label', 'Dauer-Kampagne aus vielen Links erstellen');
    b.onclick = function () { toggle(root); };
    anchor.parentNode.insertBefore(b, anchor);
  }

  watchId = setInterval(watch, 900);
})();
