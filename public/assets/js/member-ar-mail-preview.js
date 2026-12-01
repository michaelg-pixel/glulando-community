/**
 * member-ar-mail-preview.js v1.1 (04.09.2026)
 *
 * v1.1 — BUTTON FEHLTE IN DER VORSCHAU. Bisher wurden nur die Platzhalter
 *       {cta_url} / {cta_text} im Text ersetzt. Wer den Link stattdessen
 *       unten in das Feld "Button (optional)" schreibt — und genau das tut
 *       die Digistore24-Uebernahme — sah in der Vorschau keinen Button,
 *       obwohl der Versand ihn anhaengt. Die Vorschau zeigte damit etwas
 *       anderes als die Mail, was ihren Zweck aufhebt.
 *       Jetzt wird der Button genauso angehaengt wie beim Versand
 *       (MemberArTestMailController::compose): nur wenn eine http-Adresse
 *       im Feld steht UND der Text nicht bereits {cta_url} enthaelt —
 *       sonst stuende er zweimal in der Mail.
 *
 * Vorschau der Mail als Handy- oder Desktop-Ansicht. Vorlagen (Brief,
 * Karte, Newsletter) legen einen Rahmen um den Text — im Editor sieht man
 * nur den Rumpf, der Rahmen bleibt unsichtbar. Ohne Vorschau waehlt man
 * die Vorlage also blind.
 *
 * WARUM VOLLBILD STATT EINGEBETTETER FLAECHE: unter dem Textfeld sitzen
 * bereits Vorlagenleiste, Editor, KI-Zeile und Spam-Ampel. Eine weitere
 * Flaeche dazwischen haette auf dem Telefon jede davon aus dem Blick
 * geschoben. Die Vorschau legt sich darueber und geht wieder weg.
 *
 * WARUM EIN IFRAME MIT sandbox: der Mailtext ist HTML, das der Kunde
 * selbst einfuegen kann. Direkt in die Seite gerendert koennte er deren
 * Aussehen und Verhalten veraendern. Im abgeschotteten Rahmen kann er
 * nichts anderes als sich selbst darstellen — genau wie im Postfach.
 *
 * PLATZHALTER WERDEN GEFUELLT: {name} wird beim Versand ersetzt. In der
 * Vorschau stehen zu lassen hiesse, eine Mail zu zeigen, die so nie
 * ankommt.
 *
 * Kein MutationObserver — Intervall mit Wachflagge am Feld selbst.
 */
(function () {
  'use strict';

  var SETS = [
    { body: 'f-body',        subject: 'f-subject',   text: 'f-cta_text',   url: 'f-cta_url' },
    { body: 'sq-body_html',  subject: 'sq-subject',  text: 'sq-cta_text',  url: 'sq-cta_url' },
    { body: 'sqp-body_html', subject: 'sqp-subject', text: 'sqp-cta_text', url: 'sqp-cta_url' }
  ];

  var A = '<!--glbody-->';
  var Z = '<!--/glbody-->';

  function val(id) {
    var el = id ? document.getElementById(id) : null;
    return el ? (el.value || '') : '';
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function styles() {
    if (document.getElementById('gl-armv-styles')) return;
    var css =
      '.gl-armv-bar{margin-top:8px}' +
      '.gl-armv-open{width:100%;box-sizing:border-box;padding:10px;border-radius:9px;' +
        'font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit;' +
        'border:1px solid #e2e8f0;background:#fff;color:#334155}' +
      '.gl-armv-w{position:fixed;inset:0;z-index:10060;background:#F1F5F9;' +
        'display:flex;flex-direction:column;font-family:inherit}' +
      '.gl-armv-top{display:flex;align-items:center;gap:8px;padding:10px 12px;background:#fff;' +
        'border-bottom:1px solid #e2e8f0;flex-shrink:0}' +
      '.gl-armv-top button{border:1px solid #e2e8f0;background:#fff;color:#334155;' +
        'border-radius:9px;padding:9px 12px;font-size:12.5px;font-weight:700;cursor:pointer;' +
        'font-family:inherit;line-height:1;flex-shrink:0}' +
      '.gl-armv-top button.on{background:#ECFEFF;border-color:#0891B2;color:#155E75}' +
      '.gl-armv-sp{flex:1}' +
      '.gl-armv-sc{flex:1;overflow-y:auto;-webkit-overflow-scrolling:touch;padding:16px 12px 40px;' +
        'display:flex;flex-direction:column;align-items:center}' +
      '.gl-armv-dev{width:100%;max-width:720px;transition:max-width .25s ease}' +
      '.gl-armv-dev.phone{max-width:390px}' +
      '.gl-armv-head{background:#fff;border:1px solid #e2e8f0;border-bottom:0;' +
        'border-radius:12px 12px 0 0;padding:12px 14px}' +
      '.gl-armv-from{font-size:11px;color:#94a3b8}' +
      '.gl-armv-sub{font-size:14px;font-weight:700;color:#0f172a;margin-top:3px;' +
        'overflow-wrap:anywhere}' +
      '.gl-armv-fr{width:100%;border:1px solid #e2e8f0;border-radius:0 0 12px 12px;' +
        'background:#fff;display:block;height:60vh}' +
      '.gl-armv-n{font-size:11.5px;color:#94a3b8;margin-top:10px;text-align:center;' +
        'line-height:1.5;max-width:420px}' +
      'body.gl-ar-dark .gl-armv-open{background:#0B1220;border-color:#1e2d4d;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-armv-w{background:#0B1220}' +
      'body.gl-ar-dark .gl-armv-top{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-armv-top button{background:#0B1220;border-color:#1e2d4d;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-armv-head{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-armv-sub{color:#f1f5f9}';
    var s = document.createElement('style');
    s.id = 'gl-armv-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Derselbe Button wie beim Versand — gleiche Farbe, gleicher Abstand. */
  function ctaHtml(url, text) {
    return "<p style='margin:22px 0'><a href='" + esc(url) +
      "' style='background:#0891B2;color:#fff;padding:12px 22px;border-radius:8px;" +
      "text-decoration:none;font-weight:600;display:inline-block'>" +
      esc(text) + '</a></p>';
  }

  /** Feldwert in versandfertiges HTML uebersetzen. */
  function build(set) {
    var raw = val(set.body);
    // Die Markierungen der Vorlage sind Kommentare und stoeren nicht,
    // fliegen aber trotzdem raus — sie gehoeren nicht in die Vorschau.
    raw = raw.split(A).join('').split(Z).join('');

    var url = String(val(set.url)).trim();
    var cta = String(val(set.text)).trim() || 'Jetzt ansehen';
    // Steht der Platzhalter im Text, setzt der Kunde den Knopf selbst —
    // dann darf unten keiner zusaetzlich angehaengt werden.
    var inline = raw.indexOf('{cta_url}') !== -1;

    var html = raw.split('{name}').join('Max')
                  .split('{cta_text}').join(esc(cta))
                  .split('{cta_url}').join(url || '#');

    if (!html.trim()) {
      html = '<p style="color:#94a3b8;font-family:sans-serif;padding:20px">' +
        'Noch kein Text.</p>';
    }
    if (!inline && url && /^https?:\/\//i.test(url)) {
      html += ctaHtml(url, cta);
    }

    return '<!doctype html><html lang="de"><head><meta charset="utf-8">' +
      '<meta name="viewport" content="width=device-width,initial-scale=1">' +
      '<base target="_blank"></head>' +
      '<body style="margin:0;padding:0;background:#ffffff">' + html + '</body></html>';
  }

  function open(set) {
    styles();

    var w = document.createElement('div');
    w.className = 'gl-armv-w';
    w.innerHTML =
      '<div class="gl-armv-top">' +
        '<button type="button" data-x="1">\u2190 Zur\u00fcck</button>' +
        '<span class="gl-armv-sp"></span>' +
        '<button type="button" data-m="phone" class="on">\uD83D\uDCF1 Handy</button>' +
        '<button type="button" data-m="desk">\uD83D\uDDA5 Desktop</button>' +
      '</div>' +
      '<div class="gl-armv-sc">' +
        '<div class="gl-armv-dev phone" id="gl-armv-dev">' +
          '<div class="gl-armv-head">' +
            '<div class="gl-armv-from">Posteingang \u00b7 Vorschau</div>' +
            '<div class="gl-armv-sub">' + esc(val(set.subject).trim() || '(kein Betreff)') + '</div>' +
          '</div>' +
          '<iframe class="gl-armv-fr" id="gl-armv-fr" sandbox referrerpolicy="no-referrer" ' +
            'title="Vorschau der Mail"></iframe>' +
        '</div>' +
        '<div class="gl-armv-n">Abmeldelink und Impressum h\u00e4ngt der Versand ' +
          'selbst an \u2014 sie fehlen hier absichtlich.</div>' +
      '</div>';

    // Die Blaetter horchen auf Klicks im ganzen Fenster.
    w.addEventListener('click', function (e) {
      e.stopPropagation();
      var b = e.target.closest ? e.target.closest('button') : null;
      if (!b) return;
      if (b.getAttribute('data-x')) { w.remove(); return; }
      var m = b.getAttribute('data-m');
      if (!m) return;
      var dev = w.querySelector('#gl-armv-dev');
      dev.classList.toggle('phone', m === 'phone');
      var all = w.querySelectorAll('[data-m]');
      for (var i = 0; i < all.length; i++) {
        all[i].classList.toggle('on', all[i].getAttribute('data-m') === m);
      }
    });

    document.body.appendChild(w);
    var fr = w.querySelector('#gl-armv-fr');
    if (fr) fr.srcdoc = build(set);
  }

  function attach(set) {
    var el = document.getElementById(set.body);
    if (!el || el.getAttribute('data-glmv') === '1') return;
    el.setAttribute('data-glmv', '1');
    styles();

    var bar = document.createElement('div');
    bar.className = 'gl-armv-bar';
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'gl-armv-open';
    b.textContent = '\uD83D\uDC41 Vorschau ansehen';
    b.onclick = function (e) { e.stopPropagation(); e.preventDefault(); open(set); };
    bar.appendChild(b);

    // Testmail direkt neben der Vorschau (v1.1): derselbe Stand, aber im echten Postfach. Eigenstaendig, weil der separate
    // Testmail-Knopf (member-ar-testmail.js) auf manchen Seiten nicht erschien.
    var tb = document.createElement('button');
    tb.type = 'button';
    tb.className = 'gl-armv-open gl-armv-test';
    tb.style.marginTop = '8px';
    tb.textContent = '✉️ Testmail an mich senden';
    tb.onclick = function (e) {
      e.stopPropagation(); e.preventDefault();
      var subject = String(val(set.subject)).trim();
      var body = String(val(set.body)).split(A).join('').split(Z).join('').trim();
      if (!subject || !body) { alert('Betreff und Text ausfüllen, bevor du testest.'); return; }
      var last = '';
      try { last = localStorage.getItem('gl_ar_testmail') || ''; } catch (x) {}
      var to = window.prompt('An welche E-Mail-Adresse soll die Testmail gehen?', last);
      if (!to) return;
      to = to.trim();
      if (to.indexOf('@') < 1) { alert('Bitte eine gültige E-Mail-Adresse eintragen.'); return; }
      try { localStorage.setItem('gl_ar_testmail', to); } catch (x) {}
      var old = tb.textContent;
      tb.disabled = true; tb.textContent = 'Wird gesendet …';
      var payload = { email: to, subject: subject, body_html: body, cta_url: val(set.url).trim(), cta_text: val(set.text).trim() };
      var call;
      if (typeof API !== 'undefined' && API.post) call = Promise.resolve(API.post('/member/autoresponder/testmail', payload));
      else {
        var h = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
        var t = '';
        try { t = (typeof State !== 'undefined' && State && State.token) ? State.token : (localStorage.getItem('gl_token') || ''); } catch (x) {}
        if (t) h['Authorization'] = 'Bearer ' + t;
        call = fetch('/api/v1/member/autoresponder/testmail', { method: 'POST', credentials: 'include', headers: h, body: JSON.stringify(payload) })
          .then(function (r) { return r.json().then(function (j) { if (!r.ok || (j && j.success === false)) throw new Error((j && (j.message || j.error)) || 'Versand fehlgeschlagen'); return j || {}; }); });
      }
      call.then(function (r) {
        if (r === null || r === undefined || r === false) throw new Error('Testmail konnte nicht gesendet werden');
        tb.textContent = '✓ Unterwegs an ' + to;
        setTimeout(function () { tb.textContent = old; tb.disabled = false; }, 4000);
      }).catch(function (e2) {
        alert((e2 && e2.message) ? e2.message : 'Testmail konnte nicht gesendet werden.');
        tb.textContent = old; tb.disabled = false;
      });
    };
    bar.appendChild(tb);

    // Vor das (vom Editor versteckte) Textfeld: damit sitzt der Knopf
    // unter dem Editor und ueber KI-Zeile und Spam-Ampel.
    if (el.parentNode) el.parentNode.insertBefore(bar, el);
  }

  setInterval(function () {
    for (var i = 0; i < SETS.length; i++) attach(SETS[i]);
  }, 800);
})();
