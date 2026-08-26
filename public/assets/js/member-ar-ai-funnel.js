/**
 * member-ar-ai-funnel.js v1.0 (26.08.2026)
 *
 * "KI-Funnel": Link einer Verkaufsseite eingeben, die komplette Kampagne
 * entsteht auf der Buehne — Tags, Sequenzen, Wartezeiten, Kauf-Bedingung.
 *
 * Backend: POST /member/autoresponder/flows/ai
 *
 * WARUM EIN EIGENES BLATT: member-ar-flows.js baut seine Liste bei jeder
 * Aenderung neu auf. Ein Eingriff in der Datei selbst haette sie ueber die
 * Grenze wachsen lassen, ein Ueberschreiben von GLArFlows.render haette den
 * internen reload-Aufruf nicht erwischt (der zeigt auf die lokale Funktion).
 * Deshalb ein leiser Waechter, der den Knopf nach jedem Neuaufbau wieder
 * setzt.
 *
 * Kein MutationObserver — Intervall mit Wachflagge.
 */
(function () {
  'use strict';

  var ok = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  var busy = false;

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
      '@media(max-width:560px){.gl-araf-btn{margin-right:6px;padding:9px 10px;font-size:12.5px}}' +
      'body.gl-ar-dark .gl-araf-box{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-araf-h{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-araf-in,body.gl-ar-dark .gl-araf-sel,body.gl-ar-dark .gl-araf-ta{' +
        'background:#0B1220;color:#e2e8f0;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-araf-st{background:rgba(34,211,238,.14);color:#a5f3fc}';
    var s = document.createElement('style');
    s.id = 'gl-araf-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function panel() {
    return '<div class="gl-araf-box" id="gl-araf-box">' +
      '<div class="gl-araf-h">\u2728 Funnel aus Verkaufsseite</div>' +
      '<div class="gl-araf-sub">Die KI liest die Seite und legt die komplette Kampagne an: ' +
        'Tags, Verkaufssequenz, Nachfass-Strecke, Kauf-Pr\u00fcfung und Dankes-Mail. ' +
        'Danach kannst du jede Mail auf der B\u00fchne \u00e4ndern.</div>' +
      '<div class="gl-araf-lbl" style="margin-top:0">Link zur Verkaufsseite</div>' +
      '<input class="gl-araf-in" id="gl-araf-url" type="url" inputmode="url" ' +
        'autocomplete="off" placeholder="https://\u2026">' +
      '<div class="gl-araf-lbl">Start</div>' +
      '<select class="gl-araf-sel" id="gl-araf-start">' +
        '<option value="start_doi">Anmeldung best\u00e4tigt</option>' +
        '<option value="start_tag">Tag wird vergeben</option>' +
        '<option value="start_manual">Nur manuell</option>' +
      '</select>' +
      '<div class="gl-araf-lbl">Wunsch an die KI (optional)</div>' +
      '<textarea class="gl-araf-ta" id="gl-araf-extra" maxlength="600" ' +
        'placeholder="z.\u00a0B. Zielgruppe, Tonfall, Angebot endet am \u2026"></textarea>' +
      '<div class="gl-araf-row">' +
        '<button type="button" id="gl-araf-cancel">Abbrechen</button>' +
        '<button type="button" class="pri" id="gl-araf-go">Funnel erstellen</button>' +
      '</div>' +
      '<div id="gl-araf-status"></div>' +
    '</div>';
  }

  /** Fortschritt in Worten. Der Aufruf dauert bis zu einer Minute. */
  function ticker(box) {
    var steps = [
      'Verkaufsseite wird gelesen\u2026',
      'Angebot und Zielgruppe werden erfasst\u2026',
      'Mails werden geschrieben \u2014 das dauert bis zu einer Minute\u2026',
      'Kampagne wird auf der B\u00fchne aufgebaut\u2026'
    ];
    var i = 0;
    box.innerHTML = '<div class="gl-araf-st">' + steps[0] + '</div>';
    return setInterval(function () {
      i = Math.min(i + 1, steps.length - 1);
      box.innerHTML = '<div class="gl-araf-st">' + steps[i] + '</div>';
    }, 9000);
  }

  function reloadList(root) {
    if (root && window.GLArFlows) window.GLArFlows.render(root);
  }

  async function run(root) {
    if (busy) return;
    var url = (document.getElementById('gl-araf-url').value || '').trim();
    var start = document.getElementById('gl-araf-start').value;
    var extra = (document.getElementById('gl-araf-extra').value || '').trim();
    if (!/^https?:\/\/.{6,}/i.test(url)) {
      err('Bitte den vollst\u00e4ndigen Link zur Verkaufsseite eingeben');
      return;
    }

    var btn = document.getElementById('gl-araf-go');
    var box = document.getElementById('gl-araf-status');
    busy = true;
    btn.disabled = true;
    btn.textContent = 'Arbeitet\u2026';
    var tick = ticker(box);

    var res = null, msg = '';
    try {
      res = await API.post('/member/autoresponder/flows/ai',
        { url: url, start: start, extra: extra });
    } catch (e) {
      res = null;
      msg = (e && e.message) ? e.message : '';
    }

    clearInterval(tick);
    busy = false;
    // Die Liste kann sich waehrend des Wartens neu aufgebaut haben — dann
    // zeigen btn und box auf entfernte Knoten.
    btn = document.getElementById('gl-araf-go') || btn;
    box = document.getElementById('gl-araf-status') || box;
    btn.disabled = false;
    btn.textContent = 'Funnel erstellen';

    if (!res || !res.id) {
      box.innerHTML = '';
      err(msg || 'Der Funnel konnte nicht erstellt werden');
      return;
    }
    ok('Kampagne erstellt \u2014 bitte alle Mails pr\u00fcfen');
    if (res.warn) err(res.warn);

    var b = document.getElementById('gl-araf-box');
    if (b) b.remove();
    if (window.GLArStage) window.GLArStage.open(res.id, function () { reloadList(root); });
    else reloadList(root);
  }

  function openPanel(root) {
    var wrap = document.getElementById('gl-arf-formwrap');
    if (!wrap) return;
    if (document.getElementById('gl-araf-box')) { wrap.innerHTML = ''; return; }
    wrap.innerHTML = panel();
    document.getElementById('gl-araf-cancel').onclick = function () {
      if (busy) return;
      wrap.innerHTML = '';
    };
    document.getElementById('gl-araf-go').onclick = function () { run(root); };
    document.getElementById('gl-araf-url').focus();
  }

  /**
   * Waechter: setzt den Knopf nach jedem Neuaufbau der Liste wieder.
   * Zwei Abfragen je Durchlauf — guenstiger als jede Alternative ohne
   * Eingriff in member-ar-flows.js.
   */
  function watch() {
    var anchor = document.getElementById('gl-arf-new');
    if (!anchor || document.getElementById('gl-araf-btn')) return;
    styles();
    var root = null;
    var wrap = document.getElementById('gl-arf-formwrap');
    if (wrap && wrap.parentNode) root = wrap.parentNode;

    var b = document.createElement('button');
    b.id = 'gl-araf-btn';
    b.type = 'button';
    b.className = 'gl-araf-btn';
    b.textContent = '\u2728 KI-Funnel';
    b.setAttribute('aria-label', 'Funnel aus einer Verkaufsseite erstellen');
    b.onclick = function () { openPanel(root); };
    anchor.parentNode.insertBefore(b, anchor);
  }

  setInterval(watch, 900);
})();
