/**
 * member-ar-spam-guard.js v1.0 (27.08.2026)
 *
 * Rueckfrage vor dem Speichern, wenn die Spam-Ampel im roten Bereich
 * steht (Wert ueber 45).
 *
 * WARUM UEBERHAUPT: die Ampel unter dem Textfeld ist ein stiller Hinweis.
 * Wer nach unten gescrollt hat, um zu speichern, sieht sie in dem Moment
 * nicht mehr. Die Mail geht dann in den Spam-Ordner, und niemand erfaehrt
 * je, warum die Serie nicht wirkt.
 *
 * SIE BLOCKIERT NICHT. Ein Grenzwert, der das Speichern verhindert, wuerde
 * frueher oder spaeter eine gute Mail aufhalten. "Trotzdem speichern"
 * steht deshalb gleichwertig daneben.
 *
 * WARUM WAECHTER STATT EINGRIFF: die Speichern-Knoepfe liegen in drei
 * verschiedenen, gewachsenen Editoren. Ein Listener in der Erfassungs-
 * phase am Dokument erreicht alle drei, ohne eine davon anzufassen.
 * Faellt dieses Blatt aus, wird wie bisher direkt gespeichert.
 *
 * ES WIRD NICHTS NEU GEMESSEN: der Wert steht schon im Ampel-Kasten von
 * member-ar-spam-check.js. Ein eigener Aufruf im Klickmoment haette den
 * Speichern-Vorgang um eine Netzrunde verzoegert.
 *
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  var LIMIT = 45;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function styles() {
    if (document.getElementById('gl-arsg-styles')) return;
    var css =
      '.gl-arsg-w{position:fixed;inset:0;z-index:10070;background:rgba(15,23,42,.55);' +
        'display:flex;align-items:flex-end;justify-content:center;font-family:inherit}' +
      '.gl-arsg-s{width:100%;max-width:480px;max-height:88vh;overflow-y:auto;' +
        '-webkit-overflow-scrolling:touch;background:#fff;border-radius:16px 16px 0 0;' +
        'padding:18px 16px 26px;box-sizing:border-box}' +
      '.gl-arsg-t{display:flex;align-items:center;gap:12px}' +
      '.gl-arsg-n{flex-shrink:0;width:52px;height:52px;border-radius:13px;background:#FEF2F2;' +
        'color:#B91C1C;display:flex;flex-direction:column;align-items:center;' +
        'justify-content:center;line-height:1}' +
      '.gl-arsg-n b{font-size:19px;font-weight:800}' +
      '.gl-arsg-n i{font-size:8px;font-style:normal;font-weight:700;letter-spacing:.5px;' +
        'margin-top:3px;opacity:.8}' +
      '.gl-arsg-h{font-size:15.5px;font-weight:800;color:#0f172a;line-height:1.35}' +
      '.gl-arsg-p{font-size:12.5px;color:#64748b;line-height:1.6;margin-top:12px}' +
      '.gl-arsg-u{list-style:none;margin:12px 0 0;padding:0}' +
      '.gl-arsg-u li{padding:8px 0;border-top:1px solid #f1f5f9;font-size:12.5px;color:#334155}' +
      '.gl-arsg-r{display:flex;flex-direction:column;gap:8px;margin-top:18px}' +
      '.gl-arsg-r button{width:100%;padding:13px;border-radius:10px;font-size:13.5px;' +
        'font-weight:700;cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;' +
        'background:#fff;color:#64748b}' +
      '.gl-arsg-r button.pri{background:#0891B2;color:#fff;border-color:#0891B2}' +
      'body.gl-ar-dark .gl-arsg-s{background:#111C33}' +
      'body.gl-ar-dark .gl-arsg-h{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arsg-n{background:#0B1220}' +
      'body.gl-ar-dark .gl-arsg-u li{border-color:#1e2d4d;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-arsg-r button{background:#0B1220;border-color:#1e2d4d;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-arsg-r button.pri{background:#0891B2;border-color:#0891B2;color:#fff}';
    var s = document.createElement('style');
    s.id = 'gl-arsg-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Die Gruende stehen bereits im Ampel-Kasten — hoechstens drei davon. */
  function reasons(box) {
    var out = [];
    var t = box.querySelectorAll('.gl-arsp-u b');
    for (var i = 0; i < t.length && i < 3; i++) {
      out.push('<li>' + esc(t[i].textContent || '') + '</li>');
    }
    return out.join('');
  }

  function ask(score, box, proceed) {
    styles();

    var w = document.createElement('div');
    w.className = 'gl-arsg-w';
    var list = reasons(box);
    w.innerHTML = '<div class="gl-arsg-s">' +
      '<div class="gl-arsg-t">' +
        '<div class="gl-arsg-n"><b>' + score + '</b><i>RISIKO</i></div>' +
        '<div class="gl-arsg-h">Diese Mail landet wahrscheinlich im Spam</div>' +
      '</div>' +
      (list
        ? '<ul class="gl-arsg-u">' + list + '</ul>'
        : '<div class="gl-arsg-p">Die Pr\u00fcfung hat mehrere Merkmale gefunden, ' +
          'die Filter aussortieren lassen.</div>') +
      '<div class="gl-arsg-p">Du kannst trotzdem speichern \u2014 gesendet wird ' +
        'dadurch noch nichts.</div>' +
      '<div class="gl-arsg-r">' +
        '<button type="button" class="pri" data-a="back">Zur\u00fcck und \u00fcberarbeiten</button>' +
        '<button type="button" data-a="go">Trotzdem speichern</button>' +
      '</div></div>';

    // Die Editoren horchen auf Klicks im ganzen Fenster.
    w.addEventListener('click', function (e) {
      e.stopPropagation();
      var b = e.target.closest ? e.target.closest('[data-a]') : null;
      if (!b) { if (e.target === w) w.remove(); return; }
      w.remove();
      if (b.getAttribute('data-a') === 'go') proceed();
    });

    document.body.appendChild(w);
  }

  // Der zuletzt durchgelassene Knopf. Ohne diese Merkung wuerde der
  // nachgereichte Klick die Rueckfrage erneut ausloesen — eine Schleife.
  var pass = null;

  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('button') : null;
    if (!b) return;
    if (b === pass) { pass = null; return; }
    // Der eigene Dialog traegt selbst das Wort "speichern".
    if (b.closest('.gl-arsg-w')) return;
    if (!/speicher|bernehm/i.test(b.textContent || '')) return;

    // Der zuletzt eingehaengte rote Ampel-Kasten gehoert zum obersten Blatt.
    var box = null;
    var all = document.querySelectorAll('.gl-arsp.bad');
    for (var i = 0; i < all.length; i++) if (all[i].isConnected) box = all[i];
    if (!box || box.contains(b)) return;

    var n = box.querySelector('.gl-arsp-n b');
    var score = n ? parseInt(n.textContent, 10) : 0;
    if (isNaN(score) || score <= LIMIT) return;

    e.preventDefault();
    e.stopPropagation();
    ask(score, box, function () { pass = b; b.click(); });
  }, true);
})();
