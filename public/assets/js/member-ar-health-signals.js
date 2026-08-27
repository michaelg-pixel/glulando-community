/**
 * member-ar-health-signals.js v1.0 (27.08.2026)
 *
 * Drei Ergaenzungen auf der Seite "Zustellbarkeit":
 *   1. Kurzstand der Absenderdomain
 *   2. Verlauf der letzten 14 Tage
 *   3. Hinweis auf die Inhaltspruefung
 *
 * WARUM DIE DOMAIN HIERHIN GEHOERT: bestaetigte DNS-Eintraege (SPF, DKIM)
 * sind der groesste einzelne Hebel fuer die Zustellung. Bisher stand der
 * Stand nur auf der Einrichtungsseite, die man einmal sieht und danach nie
 * wieder. Wer hier Rot sucht, soll es hier finden.
 *
 * WARUM DER VERLAUF: eine einzelne Prozentzahl sagt nicht, ob es besser
 * oder schlechter wird. Der Balken zeigt Versandmenge und Rueckmeldungen
 * nebeneinander — ein roter Ausschlag bei kleinem Versand ist etwas
 * anderes als derselbe Ausschlag bei grossem.
 *
 * KEIN EIGENER SERVERAUFRUF: die Daten liegen in der Antwort, die
 * member-autoresponder-health.js ohnehin holt (window.GLHealth.data()).
 * Eine zweite Abfrage waere reine Verdopplung.
 *
 * WARUM EIGENE DATEI: die Seitendatei baut ihre Ansicht in einem Zug auf.
 * Diese Karten haengen sich additiv an feste Anker. Faellt die Datei aus,
 * fehlen drei Karten und sonst nichts.
 *
 * Kein MutationObserver (CPU-Freeze) — Zeitgeber mit Anker- und Id-Pruefung.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/zustellbarkeit';
  var DOMAIN_PATH = '/autoresponder/domain';
  var SEQ_PATH = '/autoresponder/sequenzen';

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function nf(n) {
    return String(n == null ? 0 : n).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function styles() {
    if (document.getElementById('gl-hsig-styles')) return;
    var css =
      '.gl-hsig{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:12px;padding:13px 14px;margin-bottom:12px}' +
      '.gl-hsig.bad{border-color:#fca5a5;background:rgba(220,38,38,.04)}' +
      '.gl-hsig.warn{border-color:#fde68a;background:rgba(217,119,6,.05)}' +
      '.gl-hsig-h{display:flex;align-items:center;gap:8px;font-size:13px;font-weight:700;' +
        'color:var(--text,#0f172a)}' +
      '.gl-hsig-go{margin-left:auto;flex-shrink:0;border:0;background:transparent;padding:0;' +
        'font-size:12.5px;font-weight:600;color:#0E7490;cursor:pointer;font-family:inherit}' +
      '.gl-hsig-n{font-size:12px;line-height:1.6;color:var(--text-muted,#94a3b8);margin-top:7px}' +
      '.gl-hsig-dom{font-size:12.5px;color:var(--text-muted,#64748b);margin-top:6px;' +
        'overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-hsig-ok{color:#047857;font-weight:600}' +
      '.gl-hsig-no{color:#b91c1c;font-weight:600}' +
      '.gl-hsig-ch{display:block;width:100%;height:52px;margin-top:10px}' +
      '.gl-hsig-ax{display:flex;justify-content:space-between;font-size:10.5px;' +
        'color:var(--text-muted,#94a3b8);margin-top:5px}' +
      '.gl-hsig-lg{display:flex;gap:13px;font-size:11px;color:var(--text-muted,#94a3b8);' +
        'margin-top:8px}' +
      '.gl-hsig-lg i{display:inline-block;width:9px;height:9px;border-radius:3px;' +
        'margin-right:5px;vertical-align:-1px}' +
      'body.gl-ar-dark .gl-hsig{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-hsig-h{color:#e2e8f0}';
    var s = document.createElement('style');
    s.id = 'gl-hsig-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function go(path) {
    if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(path);
    else location.href = path;
  }

  // ── 1. Absenderdomain ────────────────────────────────────────────
  function domainHtml(d) {
    var t = d.total || 0;
    var v = d.verified || 0;

    if (t === 0) {
      return '<div class="gl-hsig warn" id="gl-hsig-dns">' +
        '<div class="gl-hsig-h"><span>\uD83C\uDF10</span><span>Absenderdomain</span>' +
          '<button class="gl-hsig-go" data-sig-go="' + DOMAIN_PATH + '">Einrichten</button></div>' +
        '<div class="gl-hsig-n">Noch keine eigene Absenderdomain hinterlegt. Ohne ' +
          'best\u00e4tigte DNS-Eintr\u00e4ge (SPF und DKIM) stuft ein Teil der Anbieter ' +
          'deine Mails grunds\u00e4tzlich als unsicher ein.</div></div>';
    }

    var items = (d.items || []).map(function (x) {
      var ok = x.status === 'verified';
      return '<div class="gl-hsig-dom">' +
        '<span class="' + (ok ? 'gl-hsig-ok' : 'gl-hsig-no') + '">' +
        (ok ? '\u2713' : '\u2717') + '</span> ' + esc(x.domain) +
        (ok ? '' : ' \u2014 ' + esc(x.status === 'failed' ? 'Pr\u00fcfung fehlgeschlagen'
                                                         : 'noch nicht best\u00e4tigt')) +
        '</div>';
    }).join('');

    var allOk = v === t;
    return '<div class="gl-hsig' + (allOk ? '' : ' bad') + '" id="gl-hsig-dns">' +
      '<div class="gl-hsig-h"><span>\uD83C\uDF10</span><span>Absenderdomain</span>' +
        '<button class="gl-hsig-go" data-sig-go="' + DOMAIN_PATH + '">' +
        (allOk ? 'Ansehen' : 'Pr\u00fcfen') + '</button></div>' +
      items +
      (allOk ? '' : '<div class="gl-hsig-n">Solange die Eintr\u00e4ge fehlen, landen ' +
        'deine Mails bei Gmail und Outlook deutlich h\u00e4ufiger im Spam. Der Versand ' +
        'l\u00e4uft trotzdem \u2014 nur schlechter.</div>') +
      '</div>';
  }

  // ── 2. Verlauf ───────────────────────────────────────────────────
  /** Balken je Tag: Versandmenge grau, Rueckmeldungen rot darueber. */
  function chart(h) {
    var W = 280, H = 44, n = h.length;
    var gap = 3;
    var bw = Math.max(3, (W - gap * (n - 1)) / n);

    var max = 1;
    for (var i = 0; i < n; i++) if (h[i].sent > max) max = h[i].sent;

    var bars = '';
    for (var j = 0; j < n; j++) {
      var x = j * (bw + gap);
      var ev = (h[j].bounced || 0) + (h[j].complained || 0);
      var sh = Math.round((h[j].sent / max) * (H - 2));
      if (h[j].sent > 0 && sh < 2) sh = 2;
      if (sh > 0) {
        bars += '<rect x="' + x.toFixed(1) + '" y="' + (H - sh) + '" width="' + bw.toFixed(1) +
          '" height="' + sh + '" rx="1.5" fill="#94a3b8" opacity=".45"></rect>';
      }
      if (ev > 0) {
        var eh = Math.max(3, Math.round((ev / max) * (H - 2)));
        bars += '<rect x="' + x.toFixed(1) + '" y="' + (H - eh) + '" width="' + bw.toFixed(1) +
          '" height="' + eh + '" rx="1.5" fill="#dc2626"></rect>';
      }
    }
    return '<svg class="gl-hsig-ch" viewBox="0 0 ' + W + ' ' + H +
      '" preserveAspectRatio="none" aria-hidden="true">' + bars + '</svg>';
  }

  function dm(d) { return String(d).slice(8, 10) + '.' + String(d).slice(5, 7) + '.'; }

  function historyHtml(h) {
    var sent = 0, ev = 0;
    for (var i = 0; i < h.length; i++) {
      sent += h[i].sent || 0;
      ev += (h[i].bounced || 0) + (h[i].complained || 0);
    }
    if (sent === 0 && ev === 0) return '';

    return '<div class="gl-hsig" id="gl-hsig-hist">' +
      '<div class="gl-hsig-h"><span>\uD83D\uDCC5</span><span>Letzte ' + h.length +
        ' Tage</span></div>' +
      chart(h) +
      '<div class="gl-hsig-ax"><span>' + dm(h[0].d) + '</span><span>' +
        dm(h[h.length - 1].d) + '</span></div>' +
      '<div class="gl-hsig-lg"><span><i style="background:#94a3b8;opacity:.45"></i>' +
        nf(sent) + ' gesendet</span><span><i style="background:#dc2626"></i>' +
        nf(ev) + ' R\u00fcckmeldungen</span></div></div>';
  }

  // ── 3. Inhaltspruefung ───────────────────────────────────────────
  function spamHtml() {
    return '<div class="gl-hsig" id="gl-hsig-spam">' +
      '<div class="gl-hsig-h"><span>\uD83D\uDD0D</span><span>Inhalt</span>' +
        '<button class="gl-hsig-go" data-sig-go="' + SEQ_PATH + '">Zu den Mails</button></div>' +
      '<div class="gl-hsig-n">Auch bei sauberer Technik entscheidet der Text mit. Beim ' +
        'Schreiben einer Mail pr\u00fcft eine Ampel Betreff und Inhalt auf typische ' +
        'Spam-Signale \u2014 zu viele Links, Reizw\u00f6rter, fehlender Textteil.</div></div>';
  }

  // ── Einsetzen ────────────────────────────────────────────────────
  function bind() {
    if (document.body.__glSigBound) return;
    document.body.__glSigBound = true;
    document.body.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('[data-sig-go]') : null;
      if (b) go(b.getAttribute('data-sig-go'));
    });
  }

  function inject() {
    if (location.pathname !== PATH) return;

    var api = window.GLHealth;
    var d = api && api.data ? api.data() : null;
    if (!d) return;

    var wrap = document.querySelector('.gl-hlt-wrap');
    if (!wrap) return;

    styles();
    bind();

    // Domain: vor die erste Abschnittsbeschriftung. Damit steht sie unter
    // Statusstreifen und Aufwaermkarte, aber ueber dem Kontingent.
    if (!document.getElementById('gl-hsig-dns') && d.domains) {
      var sec = wrap.querySelector('.gl-hlt-sec');
      if (sec && sec.parentNode) sec.insertAdjacentHTML('beforebegin', domainHtml(d.domains));
    }

    // Verlauf: direkt vor die Liste, also ans Ende des Quoten-Abschnitts.
    var listSec = document.getElementById('gl-hlt-sec-list');
    if (listSec) {
      if (!document.getElementById('gl-hsig-hist') && d.history && d.history.length) {
        var html = historyHtml(d.history);
        if (html) listSec.insertAdjacentHTML('beforebegin', html);
      }
      if (!document.getElementById('gl-hsig-spam')) {
        listSec.insertAdjacentHTML('beforebegin', spamHtml());
      }
    }
  }

  setInterval(inject, 600);
  inject();
})();
