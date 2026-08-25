/**
 * member-autoresponder-onboarding.js v1.1 (25.08.2026)
 *
 * v1.1: Der Schritt "Absenderdomain" war als "bald" ohne Link markiert.
 *       Seit member-autoresponder.js v2.4 gibt es die Route
 *       /autoresponder/domain samt Oberflaeche (member-autoresponder-domain.js)
 *       und Backend (MemberAutoresponderDomainController). Der Hinweis war
 *       also veraltet — und ausgerechnet der wichtigste Schritt war damit
 *       aus der Anleitung heraus nicht erreichbar.
 *       Schritt 4 (erste Aussendung) bleibt bewusst auf "bald": der Versand
 *       ueber SES ist noch nicht angeschlossen. Ein Link dorthin waere genau
 *       der erfundene Fortschritt, den diese Datei vermeiden soll.
 * v1.0: Erstfassung.
 *
 * "Erste Schritte" auf der Autoresponder-Startseite: welche Schritte in
 * welcher Reihenfolge, was davon schon erledigt ist.
 *
 * WICHTIG — KEIN ERFUNDENER FORTSCHRITT: erledigt ist ein Schritt nur,
 * wenn die Daten es hergeben (Kontakte vorhanden, Tags vergeben, Domain
 * verifiziert, Kampagne versendet). Eine Checkliste, die Haken setzt, ohne
 * dass etwas passiert ist, ist schlimmer als keine.
 *
 * Schritte ohne fertige Oberflaeche bekommen bewusst KEINEN Link, sondern
 * den Zustand "in Vorbereitung". Ein Knopf, der ins Leere fuehrt, kostet
 * mehr Vertrauen als ein ehrlicher Hinweis.
 *
 * Die Klicks werden NICHT hier gebunden, sondern in
 * member-autoresponder-home.js (Handler auf `.gl-aron-s[data-go]`). Diese
 * Datei liefert nur HTML — deshalb kann sie mehrfach gerendert werden,
 * ohne Handler zu stapeln.
 *
 * Blendet sich aus, sobald alle verfuegbaren Schritte erledigt sind —
 * eine Anleitung, die man nicht mehr braucht, ist nur noch Ballast.
 */
(function () {
  'use strict';

  function esc(s) {
    var g = window.GLAutoresponder || {};
    if (g.esc) return g.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function styles() {
    if (document.getElementById('gl-aron-styles')) return;
    var css =
      '.gl-aron{background:linear-gradient(135deg,#4F46E5,#6D28D9);border-radius:14px;' +
        'padding:15px 15px 13px;color:#fff;margin-bottom:14px}' +
      '.gl-aron-h{display:flex;align-items:baseline;gap:9px;margin-bottom:3px}' +
      '.gl-aron-h b{font-size:15px;font-weight:700}' +
      '.gl-aron-h span{font-size:11.5px;opacity:.75;margin-left:auto;white-space:nowrap}' +
      '.gl-aron-p{font-size:12px;line-height:1.5;opacity:.8;margin:0 0 12px}' +
      '.gl-aron-bar{height:5px;border-radius:99px;background:rgba(255,255,255,.22);' +
        'overflow:hidden;margin-bottom:12px}' +
      '.gl-aron-bar i{display:block;height:100%;background:#fff;border-radius:99px;' +
        'transition:width .3s}' +
      '.gl-aron-s{display:flex;align-items:flex-start;gap:10px;width:100%;text-align:left;' +
        'background:rgba(255,255,255,.09);border:0;border-radius:10px;padding:10px 11px;' +
        'margin-bottom:6px;font-family:inherit;color:#fff}' +
      '.gl-aron-s.go{cursor:pointer}' +
      '.gl-aron-s.go:hover{background:rgba(255,255,255,.16)}' +
      '.gl-aron-s.done{opacity:.55}' +
      '.gl-aron-n{width:21px;height:21px;flex-shrink:0;border-radius:50%;font-size:11px;' +
        'font-weight:700;display:flex;align-items:center;justify-content:center;' +
        'background:rgba(255,255,255,.24);margin-top:1px}' +
      '.gl-aron-s.done .gl-aron-n{background:#10B981}' +
      '.gl-aron-t{flex:1;min-width:0}' +
      '.gl-aron-t b{display:block;font-size:13px;font-weight:600;line-height:1.35}' +
      '.gl-aron-t small{display:block;font-size:11.5px;opacity:.75;margin-top:2px;' +
        'line-height:1.45}' +
      '.gl-aron-soon{font-size:10px;font-weight:700;text-transform:uppercase;' +
        'letter-spacing:.4px;opacity:.7;flex-shrink:0;margin-top:3px}' +
      /* Pfeil nur bei anklickbaren Schritten — auf dem Telefon ist sonst
         nicht erkennbar, welche Zeile etwas tut und welche nur informiert. */
      '.gl-aron-go{font-size:15px;line-height:1;opacity:.7;flex-shrink:0;margin-top:3px}';
    var s = document.createElement('style');
    s.id = 'gl-aron-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Pfad eines Bereichs, mit Rueckfallwert falls die Shell fehlt. */
  function path(key, fallback) {
    var g = window.GLAutoresponder || {};
    return g[key] || fallback;
  }

  /**
   * @param r Antwort von /member/autoresponder/overview
   * @returns {steps:Array,done:number,total:number}
   */
  function plan(r) {
    var s = (r && r.stats) || {};
    var c = s.contacts || {};
    var camps = (r && r.campaigns) || [];
    var tags = (r && r.tags) || [];
    var domainOk = !!(r && r.domain && r.domain.verified);
    var sentOne = camps.some(function (x) { return x.status === 'sent' && x.sent > 0; });

    var CONTACTS = path('CONTACTS', '/autoresponder/kontakte');

    var steps = [
      {
        t: 'Kontakte sammeln',
        d: 'Ohne Empf\u00e4nger l\u00e4uft nichts. Kontakte kommen aus deinen ' +
           'Anmeldeformularen oder du legst sie von Hand an.',
        done: (c.total || 0) > 0,
        go: CONTACTS
      },
      {
        t: 'Mit Tags ordnen',
        d: 'Tags sind die Grundlage daf\u00fcr, gezielt statt an alle zu senden. ' +
           'Gezielte Mails werden seltener abbestellt.',
        done: tags.length > 0,
        go: CONTACTS
      },
      {
        t: 'Absenderdomain mit DKIM verbinden',
        d: 'Ohne eigene Domain landen deine Mails im Spam oder kommen gar nicht an. ' +
           'DKIM beweist dem Empf\u00e4nger, dass die Mail wirklich von dir stammt.',
        done: domainOk,
        go: path('DOMAIN', '/autoresponder/domain')
      },
      {
        t: 'Erste Mail schreiben und senden',
        d: 'Erst danach entstehen Zustellwerte, an denen du siehst, ob deine ' +
           'Liste gesund ist.',
        done: sentOne,
        soon: true
      }
    ];

    var done = 0;
    steps.forEach(function (x) { if (x.done) done++; });
    return { steps: steps, done: done, total: steps.length };
  }

  function step(x, i) {
    var clickable = !x.done && !!x.go;
    var cls = 'gl-aron-s' + (x.done ? ' done' : (clickable ? ' go' : ''));
    var attr = clickable ? ' data-go="' + esc(x.go) + '"' : '';
    var tag = clickable ? 'button' : 'div';

    return '<' + tag + ' class="' + cls + '"' + attr +
      (clickable ? ' type="button"' : '') + '>' +
      '<span class="gl-aron-n">' + (x.done ? '\u2713' : (i + 1)) + '</span>' +
      '<span class="gl-aron-t"><b>' + esc(x.t) + '</b><small>' + esc(x.d) + '</small></span>' +
      (clickable ? '<span class="gl-aron-go">\u2192</span>' : '') +
      (!x.done && x.soon ? '<span class="gl-aron-soon">bald</span>' : '') +
      '</' + tag + '>';
  }

  function block(r) {
    styles();
    var p = plan(r);
    if (p.done >= p.total) return '';

    var pct = Math.round(p.done / p.total * 100);

    return '<div class="gl-aron">' +
      '<div class="gl-aron-h"><b>Erste Schritte</b>' +
        '<span>' + p.done + ' von ' + p.total + '</span></div>' +
      '<p class="gl-aron-p">In dieser Reihenfolge kommst du am schnellsten zur ' +
        'ersten funktionierenden Aussendung.</p>' +
      '<div class="gl-aron-bar"><i style="width:' + pct + '%"></i></div>' +
      p.steps.map(step).join('') +
      '</div>';
  }

  window.GLAutoresponderOnboarding = { block: block };
})();
