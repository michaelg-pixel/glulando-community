/**
 * member-ar-year-mails-patch.js v1.1 (04.09.2026)
 * v1.1: PRUEFUNG AUF DIE ZEICHENFLAECHE EINGEGRENZT. Gesucht wurde das
 *       Wort "Angebotsmotor" in der ganzen Buehne — die Elementeschiene
 *       fuehrt es aber als Kachel auf. Der Knopf waere damit in JEDER
 *       Kampagne erschienen und haette bei gewoehnlichen Abfolgen eine
 *       leere Liste geladen. Jetzt zaehlt nur #gl-arst-host.
 *
 * Die Texte der Dauer-Kampagne auf der Buehne sichtbar machen.
 *
 * WARUM UEBERHAUPT: die Buehne zeichnet bei der Dauer-Kampagne nur den
 * Rahmen — Tags, Bedingungen, Angebotsmotor. Die Mails liegen in der
 * Bibliothek und werden erst beim Versand je Kontakt ausgewaehlt. Wer
 * wissen wollte, was seine Kampagne eigentlich schreibt, musste bisher in
 * die Datenbank sehen.
 *
 * WARUM EIN KNOPF IN DER FUSSLEISTE UND NICHTS IM MOTOR-KASTEN: der Kasten
 * wird bei jedem Zeichnen neu gebaut, und jede Einfuegung darin muesste
 * sich gegen die Zieh- und Verbinde-Gesten der Buehne wehren. Der Knopf
 * liegt ausserhalb des Zeichenbereichs und stoert dort nichts.
 *
 * WARUM DIE TEXTE ERST BEIM ANTIPPEN KOMMEN: die Liste traegt nur Betreff
 * und Aufhaenger. Hundert Angebote mit vollen Texten waeren auf dem Telefon
 * ein spuerbarer Ladevorgang fuer etwas, wovon man drei Zeilen liest.
 *
 * Backend: GET /member/autoresponder/flows/{id}/year/mails
 *          GET /member/autoresponder/flows/{id}/year/mails?mail={id}
 *
 * Kein MutationObserver — Intervall mit Wachflagge.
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

  var curId = 0;     // Kampagne der offenen Buehne
  var cache = null;  // Antwort der Liste, einmal je Buehne
  var wrapped = false;

  function styles() {
    if (document.getElementById('gl-arym-styles')) return;
    var css =
      '.gl-arym-bg{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:10080;' +
        'display:flex;align-items:center;justify-content:center;padding:20px 16px}' +
      '.gl-arym{background:#fff;width:100%;max-width:560px;border-radius:16px;max-height:86vh;' +
        'display:flex;flex-direction:column;box-shadow:0 18px 50px rgba(15,23,42,.28)}' +
      '.gl-arym-h{display:flex;align-items:center;gap:8px;padding:14px 16px 10px;' +
        'border-bottom:1px solid #eef2f7;flex-shrink:0}' +
      '.gl-arym-h b{flex:1;min-width:0;font-size:15px;color:#0f172a;overflow:hidden;' +
        'text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arym-h button{border:0;background:none;font-size:20px;line-height:1;cursor:pointer;' +
        'color:#94a3b8;font-family:inherit;padding:6px 8px;min-height:36px}' +
      '.gl-arym-b{padding:12px 16px 20px;overflow-y:auto;-webkit-overflow-scrolling:touch}' +
      '.gl-arym-sum{font-size:11.5px;font-weight:700;color:#0F766E;background:#F0FDFA;' +
        'border-radius:8px;padding:7px 10px;margin-bottom:10px}' +
      '.gl-arym-o{border:1px solid #e2e8f0;border-radius:12px;padding:10px 11px;margin-bottom:9px}' +
      '.gl-arym-ot{font-size:13px;font-weight:700;color:#0f172a;line-height:1.35}' +
      '.gl-arym-ot em{font-style:normal;font-weight:600;color:#94a3b8}' +
      '.gl-arym-ou{display:block;font-size:11px;color:#0891B2;margin:3px 0 7px;' +
        'word-break:break-all;text-decoration:none}' +
      '.gl-arym-m{display:block;width:100%;text-align:left;border:0;background:#F8FAFC;' +
        'border-radius:9px;padding:9px 10px;margin-top:5px;cursor:pointer;font-family:inherit;' +
        'min-height:44px}' +
      '.gl-arym-m b{display:block;font-size:10px;font-weight:700;text-transform:uppercase;' +
        'letter-spacing:.4px;color:#0891B2}' +
      '.gl-arym-m span{display:block;font-size:12.5px;color:#334155;line-height:1.4;margin-top:2px}' +
      '.gl-arym-none{font-size:11.5px;color:#94a3b8;margin-top:6px}' +
      '.gl-arym-note{font-size:12.5px;color:#64748b;line-height:1.5;padding:8px 0}' +
      '.gl-arym-sub{font-size:14px;font-weight:700;color:#0f172a;line-height:1.4;margin-bottom:8px}' +
      '.gl-arym-body{font-size:13.5px;color:#334155;line-height:1.65;word-break:break-word}' +
      '.gl-arym-body img{max-width:100%;height:auto}' +
      '.gl-arym-back{border:1px solid #e2e8f0;background:#fff;border-radius:9px;padding:9px 12px;' +
        'font-size:12.5px;font-weight:700;color:#334155;cursor:pointer;font-family:inherit;' +
        'margin-bottom:12px;min-height:40px}' +
      '@media(max-width:760px){.gl-arym-bg{align-items:flex-end;padding:0}' +
        '.gl-arym{border-radius:18px 18px 0 0;max-height:90vh}}' +
      'body.gl-ar-dark .gl-arym{background:#111C33}' +
      'body.gl-ar-dark .gl-arym-h{border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arym-h b,body.gl-ar-dark .gl-arym-ot,' +
        'body.gl-ar-dark .gl-arym-sub{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arym-o{border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arym-m{background:rgba(148,163,184,.12)}' +
      'body.gl-ar-dark .gl-arym-m span,body.gl-ar-dark .gl-arym-body{color:#cbd5e1}' +
      'body.gl-ar-dark .gl-arym-back{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}';
    var s = document.createElement('style');
    s.id = 'gl-arym-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function shortUrl(u) {
    var s = String(u || '').replace(/^https?:\/\//i, '');
    return s.length > 60 ? s.slice(0, 57) + '\u2026' : s;
  }

  // ────────────────────────────────────────────── Ansichten

  function listHtml(d) {
    var offers = (d && d.offers) || [];
    if (!offers.length) {
      return '<div class="gl-arym-note">Noch keine Angebote in dieser Kampagne. ' +
        'Sobald die Links eingelesen sind, stehen die Texte hier.</div>';
    }
    var t = (d && d.totals) || {};
    var h = '<div class="gl-arym-sum">' + (t.offers || 0) + ' Angebote \u00b7 ' +
      (t.mails || 0) + ' Mails</div>';

    offers.forEach(function (o) {
      var mails = o.mails || [];
      h += '<div class="gl-arym-o">' +
        '<div class="gl-arym-ot">' + esc(o.title || 'Ohne Titel') +
          (o.status !== 'active' ? ' <em>(pausiert)</em>' : '') + '</div>' +
        '<a class="gl-arym-ou" href="' + esc(o.url) + '" target="_blank" rel="noopener">' +
          esc(shortUrl(o.url)) + '</a>';
      if (!mails.length) {
        h += '<div class="gl-arym-none">Noch kein Text geschrieben</div>';
      }
      mails.forEach(function (m) {
        h += '<button type="button" class="gl-arym-m" data-mail="' + m.id + '">' +
          '<b>' + esc(m.angle || 'Mail') + '</b>' +
          '<span>' + esc(m.subject || 'Betreff fehlt') + '</span></button>';
      });
      var rest = (o.total || 0) - mails.length;
      if (rest > 0) h += '<div class="gl-arym-none">+' + rest + ' weitere</div>';
      h += '</div>';
    });
    return h;
  }

  /**
   * Der Text kommt aus der eigenen Bibliothek des Kontos und wird als HTML
   * gezeigt — genau so geht er auch raus. Eine Textdarstellung waere hier
   * irrefuehrend: man saehe nicht, was der Empfaenger sieht.
   */
  function mailHtml(m) {
    return '<button type="button" class="gl-arym-back" id="gl-arym-back">' +
        '\u2190 Zur\u00fcck zur Liste</button>' +
      '<div class="gl-arym-sub">' + esc(m.subject || 'Betreff fehlt') + '</div>' +
      '<div class="gl-arym-none">' + esc(m.offer_title || '') + ' \u00b7 ' +
        esc(m.angle || '') + '</div>' +
      '<div class="gl-arym-body">' + (m.body_html || '<em>Kein Text</em>') + '</div>';
  }

  // ────────────────────────────────────────────── Blatt

  function openSheet() {
    styles();
    var bg = document.createElement('div');
    bg.className = 'gl-arym-bg';
    bg.innerHTML = '<div class="gl-arym">' +
      '<div class="gl-arym-h"><b>Angebote &amp; Mails</b>' +
        '<button type="button" data-x="1" aria-label="Schlie\u00dfen">\u00d7</button></div>' +
      '<div class="gl-arym-b" id="gl-arym-body">' +
        '<div class="gl-arym-note">Wird geladen\u2026</div></div></div>';
    document.body.appendChild(bg);

    var body = bg.querySelector('#gl-arym-body');

    function showList() {
      body.innerHTML = listHtml(cache);
      body.scrollTop = 0;
    }

    function load() {
      if (cache) { showList(); return; }
      Promise.resolve(API.get('/member/autoresponder/flows/' + curId + '/year/mails'))
        .then(function (r) {
          if (!bg.parentNode) return;
          cache = r || { offers: [], totals: {} };
          showList();
        })
        .catch(function () {
          if (!bg.parentNode) return;
          body.innerHTML = '<div class="gl-arym-note">Die Texte konnten nicht geladen ' +
            'werden. Bitte sp\u00e4ter noch einmal versuchen.</div>';
        });
    }

    function showMail(id) {
      body.innerHTML = '<div class="gl-arym-note">Wird geladen\u2026</div>';
      Promise.resolve(API.get('/member/autoresponder/flows/' + curId +
        '/year/mails?mail=' + id))
        .then(function (r) {
          if (!bg.parentNode) return;
          if (!r || !r.mail) { err('Text nicht gefunden'); showList(); return; }
          body.innerHTML = mailHtml(r.mail);
          body.scrollTop = 0;
        })
        .catch(function () {
          if (!bg.parentNode) return;
          showList();
        });
    }

    bg.addEventListener('click', function (e) {
      var el = e.target;
      if (el === bg || (el.getAttribute && el.getAttribute('data-x'))) { bg.remove(); return; }
      if (el.id === 'gl-arym-back' || (el.closest && el.closest('#gl-arym-back'))) {
        showList();
        return;
      }
      var m = el.closest ? el.closest('[data-mail]') : null;
      if (m) showMail(parseInt(m.getAttribute('data-mail'), 10) || 0);
    });

    load();
  }

  // ────────────────────────────────────────────── Waechter

  /**
   * Der Knopf kommt nur, wenn auf der Zeichenflaeche wirklich ein
   * Angebotsmotor steht. Bei einer gewoehnlichen Kampagne gaebe es nichts
   * zu sehen — und die Abfrage waere ein Ladevorgang fuer eine leere Liste.
   */
  function watch() {
    if (!wrapped && window.GLArStage && window.GLArStage.open) {
      wrapped = true;
      var orig = window.GLArStage.open;
      window.GLArStage.open = function (id) {
        curId = parseInt(id, 10) || 0;
        cache = null;   // andere Kampagne: alte Liste waere falsch
        return orig.apply(this, arguments);
      };
    }
    if (!curId || typeof API === 'undefined') return;
    var foot = document.querySelector('.gl-arst-foot');
    if (!foot || document.getElementById('gl-arym-btn')) return;

    // NUR die Zeichenflaeche: die Elementeschiene (#gl-arp) fuehrt
    // "Angebotsmotor" als Kachel und traefe deshalb immer zu.
    var host = document.getElementById('gl-arst-host');
    if (!host || host.textContent.indexOf('Angebotsmotor') < 0) return;

    styles();
    var b = document.createElement('button');
    b.id = 'gl-arym-btn';
    b.type = 'button';
    b.className = 'gl-arst-b';
    b.textContent = '\uD83D\uDCEC Mails';
    b.setAttribute('aria-label', 'Angebote und Mails dieser Kampagne ansehen');
    b.onclick = openSheet;
    var tidy = foot.querySelector('[data-act="tidy"]');
    foot.insertBefore(b, tidy ? tidy.nextSibling : foot.firstChild);
  }

  setInterval(watch, 900);
})();
