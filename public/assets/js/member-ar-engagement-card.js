/**
 * member-ar-engagement-card.js v1.0 (27.08.2026)
 *
 * Karte "Beteiligung" auf der Seite Zustellbarkeit.
 *
 * WARUM DAS SICHTBAR SEIN MUSS: Google und Microsoft bewerten laengst
 * nicht mehr nur Bounces, sondern ob jemand oeffnet. Wer monatelang an
 * Nie-Oeffner sendet, sinkt in den Werbe- und dann in den Spam-Ordner —
 * ohne eine einzige Fehlermeldung. Diese Karte ist der einzige Ort, an
 * dem das auffaellt, bevor es zu spaet ist.
 *
 * ERST WENN ES ETWAS ZU ZEIGEN GIBT: solange keine Kampagnenmail
 * versendet wurde, waeren alle Zahlen null. Eine Karte voller Nullen
 * sieht aus wie ein Ladefehler — sie bleibt dann weg.
 *
 * ZWEI KNOEPFE, ABSICHTLICH GETRENNT: "merken" ist umkehrbar und der
 * erste Schritt (danach eine Rueckhol-Kampagne an das Merkmal).
 * "Ausmustern" nimmt Kontakte aus dem Versand und fragt vorher nach.
 *
 * Kein MutationObserver — Zustand per setInterval mit Sperre.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/zustellbarkeit';
  var ID = 'gl-eng-card';
  var busy = false;
  var tried = false;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function nf(n) {
    return String(n == null ? 0 : n).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function styles() {
    if (document.getElementById('gl-eng-styles')) return;
    var css =
      '#' + ID + '{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:12px;padding:14px;margin-bottom:12px}' +
      '#' + ID + '.warn{border-color:#fde68a;background:rgba(217,119,6,.05)}' +
      '.gl-eng-h{display:flex;align-items:center;gap:8px;font-size:13px;font-weight:700;' +
        'color:var(--text,#0f172a);margin-bottom:10px}' +
      '.gl-eng-tag{margin-left:auto;font-size:10.5px;font-weight:700;text-transform:uppercase;' +
        'letter-spacing:.4px;padding:3px 8px;border-radius:99px;background:#dcfce7;color:#166534}' +
      '.gl-eng-tag.warn{background:#fef3c7;color:#92400e}' +
      '.gl-eng-g{display:flex;gap:7px}' +
      '.gl-eng-g div{flex:1;min-width:0;text-align:center;padding:9px 4px;border-radius:9px;' +
        'background:rgba(148,163,184,.1)}' +
      '.gl-eng-g b{display:block;font-size:16px;font-weight:800;color:var(--text,#0f172a)}' +
      '.gl-eng-g span{font-size:10.5px;color:var(--text-muted,#94a3b8)}' +
      '.gl-eng-g div.a b{color:#047857}' +
      '.gl-eng-g div.c b{color:#B91C1C}' +
      '.gl-eng-note{font-size:12px;line-height:1.6;color:var(--text-muted,#94a3b8);margin-top:10px}' +
      '.gl-eng-r{display:flex;flex-direction:column;gap:7px;margin-top:11px}' +
      '.gl-eng-r button{width:100%;padding:11px;border-radius:9px;font-size:12.5px;' +
        'font-weight:700;cursor:pointer;font-family:inherit;border:1px solid #0891B2;' +
        'background:#0891B2;color:#fff;min-height:42px}' +
      '.gl-eng-r button.sec{background:transparent;color:#64748b;border-color:#e2e8f0}' +
      '.gl-eng-r button[disabled]{opacity:.55;cursor:default}' +
      '.gl-eng-msg{margin-top:9px;font-size:12px;color:#047857;font-weight:600}' +
      'body.gl-ar-dark #' + ID + '{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-eng-h,body.gl-ar-dark .gl-eng-g b{color:#e2e8f0}' +
      'body.gl-ar-dark .gl-eng-r button.sec{border-color:#1e2d4d;color:#cbd5e1}';
    var s = document.createElement('style');
    s.id = 'gl-eng-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function note(s) {
    if (s.cold > 0) {
      return nf(s.cold) + ' Kontakte haben seit ' + s.cold_days + ' Tagen auf keine von ' +
        'mindestens ' + s.min_sends + ' Mails reagiert. Schicke ihnen zuerst eine ' +
        'R\u00fcckhol-Mail \u2014 wer dann nicht reagiert, sollte aus dem Versand.';
    }
    return 'Alle angeschriebenen Kontakte haben in den letzten ' + s.cold_days +
      ' Tagen reagiert. Genau das h\u00e4lt deine Zustellrate oben.';
  }

  function html(s) {
    var warn = s.cold_pct >= 20;
    return '<div id="' + ID + '" class="' + (warn ? 'warn' : '') + '">' +
      '<div class="gl-eng-h"><span>\uD83D\uDCE8</span><span>Beteiligung deiner Liste</span>' +
        '<span class="gl-eng-tag ' + (warn ? 'warn' : '') + '">' +
        (warn ? s.cold_pct + ' % kalt' : 'Gesund') + '</span></div>' +
      '<div class="gl-eng-g">' +
        '<div class="a"><b>' + nf(s.active) + '</b><span>aktiv</span></div>' +
        '<div><b>' + nf(s.warm) + '</b><span>lauwarm</span></div>' +
        '<div class="c"><b>' + nf(s.cold) + '</b><span>kalt</span></div>' +
        '<div><b>' + nf(s.untouched) + '</b><span>unber\u00fchrt</span></div>' +
      '</div>' +
      '<div class="gl-eng-note">' + esc(note(s)) + '</div>' +
      (s.cold > 0
        ? '<div class="gl-eng-r">' +
            '<button type="button" data-a="tag">Als \u201eInaktiv" merken</button>' +
            '<button type="button" class="sec" data-a="retire">Aus dem Versand nehmen</button>' +
          '</div>'
        : '') +
    '</div>';
  }

  function msg(card, text) {
    var old = card.querySelector('.gl-eng-msg');
    if (old) old.remove();
    card.insertAdjacentHTML('beforeend', '<div class="gl-eng-msg">' + esc(text) + '</div>');
  }

  function lock(card, on) {
    var b = card.querySelectorAll('.gl-eng-r button');
    for (var i = 0; i < b.length; i++) b[i].disabled = !!on;
  }

  async function act(card, what) {
    if (what === 'retire') {
      var ok = window.confirm(
        'Inaktive Kontakte aus dem Versand nehmen?\n\n' +
        'Sie bekommen danach keine Mails mehr. Das l\u00e4sst sich nur einzeln ' +
        'r\u00fcckg\u00e4ngig machen.');
      if (!ok) return;
    }

    lock(card, true);
    var res = null;
    try {
      res = await API.post('/member/autoresponder/engagement/' + what,
        what === 'retire' ? { confirm: true } : {});
    } catch (e) { res = null; }

    if (!card.isConnected) return;
    lock(card, false);

    if (!res) { msg(card, 'Aktion gerade nicht m\u00f6glich.'); return; }
    msg(card, res.message || 'Erledigt.');

    // Zahlen neu holen: nach dem Ausmustern stimmt die Aufteilung nicht
    // mehr. Kurz warten, damit die Meldung noch gelesen werden kann.
    if (what === 'retire') {
      setTimeout(function () {
        if (!card.isConnected) return;
        card.remove();
        tried = false;
      }, 1800);
    }
  }

  async function inject() {
    if (location.pathname !== PATH) { tried = false; return; }
    if (busy || tried) return;
    if (document.getElementById(ID)) return;

    var st = document.querySelector('.gl-hlt-wrap .gl-hlt-st');
    if (!st || !st.parentNode) return; // Seite noch im Aufbau.

    busy = true;
    var d = null;
    try { d = await API.get('/member/autoresponder/engagement'); } catch (e) { d = null; }
    busy = false;
    tried = true;

    if (!d || !d.summary) return;
    // Nichts versendet, nichts zu zeigen — siehe Kopfkommentar.
    if (!d.summary.total) return;

    if (location.pathname !== PATH || document.getElementById(ID)) return;
    st = document.querySelector('.gl-hlt-wrap .gl-hlt-st');
    if (!st || !st.parentNode) return;

    styles();
    st.insertAdjacentHTML('afterend', html(d.summary));

    var card = document.getElementById(ID);
    if (!card) return;
    card.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-a]') : null;
      if (!b || b.disabled) return;
      act(card, b.getAttribute('data-a'));
    });
  }

  setInterval(inject, 700);
  inject();
})();
