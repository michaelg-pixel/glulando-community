/**
 * member-ar-form-embed.js v1.1 (26.08.2026)
 *
 * v1.1: + Der alte Menuepunkt "Anmeldeformular" wird ausgeblendet. Er und
 *       "Formulare" standen direkt nebeneinander und versprachen dasselbe —
 *       zwei Wege zum gleichen Ziel sind kein Angebot, sondern eine Frage,
 *       die der Kunde nicht beantworten kann. Der Baukasten kann alles, was
 *       der Schnell-Code konnte, und seit v1.0 auch das Einbetten.
 *
 *       AUSGEBLENDET STATT ENTFERNT: die Schiene und die Startseite haengen
 *       ihre Eintraege im 500ms-Takt wieder ein (member-autoresponder-
 *       form.js). Ein Entfernen per DOM waere ein Dauerkampf zweier
 *       Intervalle mit sichtbarem Flackern. Eine CSS-Regel gewinnt einmal
 *       und bleibt.
 *
 *       DIE ROUTE /autoresponder/formular BLEIBT BESTEHEN. Wer den Code von
 *       dort schon auf seiner Seite hat, darf nicht ins Leere laufen; die
 *       Seite ist weiterhin direkt aufrufbar.
 *
 *       WICHTIG FUER DIE REIHENFOLGE: member-ar-form-builder.js haengt
 *       "Formulare" hinter den Eintrag "Anmeldeformular". Der bleibt im
 *       Dokument stehen (nur unsichtbar), die Reihenfolge stimmt also
 *       weiterhin.
 *
 * v1.0: Der fehlende Ausgang des Formular-Baukastens: ein Knopf
 *       "Einbetten", der den fertigen Code fuer die eigene Seite zeigt.
 *       Backend: ArFormRenderController, /api/v1/ar/f/{id}.
 *
 * WARUM ADDITIV: member-ar-form-builder.js zeichnet den Editor bei jeder
 * Aenderung neu (paint()). Ein Knopf im Markup haette bedeutet, diese
 * Datei anzufassen — fuer eine reine Ergaenzung zu viel Risiko. Der Knopf
 * wird stattdessen nach jedem Neuzeichnen wieder eingehaengt.
 *
 * KEIN MutationObserver (CPU-Freeze) — Abgleich per setInterval mit
 * Waechter-Abfrage, wie in der Navigationsschiene.
 *
 * BASIS-ADRESSE IST location.origin: dieselbe Anwendung laeuft unter
 * mehreren Hosts (community.glulando.de, Mandanten-Subdomains). Eine fest
 * eingetragene Domain waere in der Haelfte der Faelle die falsche.
 */
(function () {
  'use strict';

  var BTN = 'gl-fbe-btn';
  var OLD = '/autoresponder/formular';

  /* ── v1.1: doppelten Eintrag verstecken ────────────────────────── */
  (function hideDupe() {
    if (document.getElementById('gl-fbe-hide')) return;
    var s = document.createElement('style');
    s.id = 'gl-fbe-hide';
    s.textContent =
      '#gl-ar-rail [data-go="' + OLD + '"]{display:none !important}' +
      '.gl-ar-tile[data-go="' + OLD + '"]{display:none !important}';
    (document.head || document.documentElement).appendChild(s);
  })();

  function form() {
    var b = window.GLArFormBuilder;
    return b && b.current ? b.current() : null;
  }

  function snippet(id) {
    var o = location.origin;
    return '<div id="glf-' + id + '"></div>\n' +
      '<' + 'script src="' + o + '/api/v1/ar/f/' + id + '" async><' + '/script>';
  }

  function link(id) {
    return location.origin + '/api/v1/ar/form/' + id;
  }

  function styles() {
    if (document.getElementById('gl-fbe-styles')) return;
    var css =
      '.gl-fbe-bd{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:92}' +
      '.gl-fbe{position:fixed;left:0;right:0;bottom:0;z-index:93;background:var(--card-bg,#fff);' +
        'border-radius:18px 18px 0 0;max-height:86vh;overflow-y:auto;' +
        '-webkit-overflow-scrolling:touch;padding:16px 16px calc(22px + env(safe-area-inset-bottom));' +
        'box-shadow:0 -10px 34px rgba(15,23,42,.22)}' +
      '.gl-fbe-hd{display:flex;align-items:center;gap:10px;margin-bottom:12px}' +
      '.gl-fbe-ti{flex:1;min-width:0;font-size:15px;font-weight:700;color:var(--text,#0f172a)}' +
      '.gl-fbe-x{background:none;border:0;font-size:22px;line-height:1;color:#94a3b8;' +
        'cursor:pointer;padding:2px 4px;font-family:inherit}' +
      '.gl-fbe-l{display:block;font-size:11px;font-weight:700;text-transform:uppercase;' +
        'letter-spacing:.5px;color:var(--text-muted,#94a3b8);margin:14px 0 6px}' +
      '.gl-fbe-l:first-of-type{margin-top:0}' +
      '.gl-fbe-code{background:#0B1220;color:#e2e8f0;border-radius:11px;padding:12px;' +
        'overflow-x:auto;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11.5px;' +
        'line-height:1.65;white-space:pre;margin:0;-webkit-overflow-scrolling:touch}' +
      '.gl-fbe-cp{width:100%;background:#0891B2;color:#fff;border:0;font-weight:700;font-size:14px;' +
        'padding:12px;border-radius:11px;cursor:pointer;font-family:inherit;margin-top:9px}' +
      '.gl-fbe-h{font-size:11.5px;line-height:1.6;color:var(--text-muted,#94a3b8);margin:7px 0 0}' +
      '.gl-fbe-w{background:#FFF7ED;color:#9A3412;font-size:12.5px;line-height:1.6;' +
        'border-radius:11px;padding:11px 12px;margin-bottom:12px}' +
      'body.gl-ar-dark .gl-fbe{background:#111C33}' +
      'body.gl-ar-dark .gl-fbe-ti{color:#e2e8f0}' +
      'body.gl-ar-dark .gl-fbe-w{background:rgba(245,158,11,.16);color:#fcd34d}' +
      '@media(min-width:820px){.gl-fbe{left:auto;right:24px;bottom:24px;width:440px;' +
        'border-radius:16px;max-height:78vh}}';
    var s = document.createElement('style');
    s.id = 'gl-fbe-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function close() {
    ['gl-fbe', 'gl-fbe-bd'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.remove();
    });
  }

  function copy(btn, text) {
    function done() {
      var old = btn.textContent;
      btn.textContent = 'Kopiert';
      setTimeout(function () { btn.textContent = old; }, 1400);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () { manual(text, done); });
    } else manual(text, done);
  }

  function manual(text, done) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.cssText = 'position:fixed;top:-2000px;opacity:0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); done(); } catch (e) { /* still */ }
    ta.remove();
  }

  function open() {
    var f = form();
    if (!f) return;
    if (!f.id) {
      if (window.Toast && Toast.error) Toast.error('Bitte zuerst speichern.');
      return;
    }

    styles();
    close();

    var warn = f.status === 'live' ? '' :
      '<div class="gl-fbe-w">Das Formular steht noch auf <b>Entwurf</b>. ' +
      'Der Code funktioniert erst nach dem Veröffentlichen.</div>';

    var bd = document.createElement('div');
    bd.id = 'gl-fbe-bd';
    bd.className = 'gl-fbe-bd';
    bd.addEventListener('click', close);
    document.body.appendChild(bd);

    var sh = document.createElement('div');
    sh.id = 'gl-fbe';
    sh.className = 'gl-fbe';
    sh.innerHTML =
      '<div class="gl-fbe-hd"><div class="gl-fbe-ti">Einbetten</div>' +
        '<button class="gl-fbe-x" type="button" data-cl="1" aria-label="Schließen">✕</button></div>' +
      warn +
      '<div class="gl-fbe-l">Code für deine Seite</div>' +
      '<pre class="gl-fbe-code" id="gl-fbe-c1"></pre>' +
      '<button class="gl-fbe-cp" type="button" data-cp="1">Code kopieren</button>' +
      '<div class="gl-fbe-h">Funktioniert in WordPress, Baukästen und purem HTML. ' +
        'Das Formular passt sich der Breite deiner Seite an.</div>' +
      '<div class="gl-fbe-l">Oder als eigene Seite verlinken</div>' +
      '<pre class="gl-fbe-code" id="gl-fbe-c2"></pre>' +
      '<button class="gl-fbe-cp" type="button" data-cp="2">Link kopieren</button>' +
      '<div class="gl-fbe-h">Nützlich für Social-Media-Profile oder eine Nachricht — ' +
        'ohne eigene Seite.</div>';
    document.body.appendChild(sh);

    // Als Text setzen, nicht als HTML: der Ausschnitt enthaelt Markup.
    document.getElementById('gl-fbe-c1').textContent = snippet(f.id);
    document.getElementById('gl-fbe-c2').textContent = link(f.id);

    sh.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.closest) return;
      if (t.closest('[data-cl]')) { close(); return; }
      var c = t.closest('[data-cp]');
      if (c) copy(c, c.getAttribute('data-cp') === '1' ? snippet(f.id) : link(f.id));
    });
  }

  /** Nach jedem Neuzeichnen des Editors wieder einhaengen. */
  function sync() {
    var pub = document.getElementById('gl-fb-pub');
    if (!pub || document.getElementById(BTN)) return;
    var f = form();
    if (!f || !f.id) return;

    var b = document.createElement('button');
    b.id = BTN;
    b.type = 'button';
    b.className = 'gl-fb-btn ghost';
    b.textContent = 'Einbetten';
    b.addEventListener('click', open);
    pub.parentNode.insertBefore(b, pub);
  }

  setInterval(sync, 500);
  sync();
})();
