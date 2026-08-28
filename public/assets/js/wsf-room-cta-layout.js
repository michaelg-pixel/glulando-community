/**
 * glulando.de — wsf-room-cta-layout.js v1.4 (28.08.2026)
 *
 * Layout-Umschaltung im Webinarraum, sobald der CTA einblendet:
 *  1) Der CTA-Block (#glCta) wandert in die Chat-Spalte. Nachrichtenliste und
 *     Eingabezeile werden ausgeblendet, die Kopfzeile heisst dann "Dein
 *     Angebot". Der Chat lenkt in der Kaufphase nur ab.
 *  2) Direkt unter dem Videoplayer erscheint eine breite CTA-Leiste ueber die
 *     volle Playerbreite. Bewusst flach gehalten, damit das Video nicht
 *     nennenswert schrumpft.
 *
 * v1.4 28.08.2026: Rueckbau von v1.3 — beide CTAs (Leiste unter dem Video und
 *      Box rechts neben dem Video) oeffnen wieder in einem NEUEN Fenster:
 *      target="_blank" + rel="noopener noreferrer". Grund: das laufende
 *      Webinar soll im Tab stehen bleiben, waehrend die Bestellung separat
 *      geoeffnet wird. Wird laufend in sync() nachgezogen, falls der Link
 *      neu gerendert wird. Nach Ablauf greift weiter die Sperre (href weg).
 * v1.3 28.08.2026: Beide CTAs oeffneten im selben Fenster (durch v1.4 ersetzt).
 * v1.2 28.08.2026: Guard-Flag window.__glWsfCtaLayout. Die Datei wird in
 *      webinarraum.php eingebunden; sollte sie zusaetzlich ueber einen
 *      anderen Weg geladen werden, laeuft sie nur einmal (sonst zwei Leisten).
 * v1.1 28.08.2026: Optik. Die Angebotsbox ist nicht mehr gruen, sondern weiss
 *      (Karte mit Rahmen) — das 3D-Cover steht damit auf weissem Grund statt
 *      auf einer gruenen Flaeche. Beide CTAs (Box + Leiste unter dem Video)
 *      sind jetzt knallrot und pulsieren, mit identischem, festem Text:
 *      "NUR 150 Plätze zur Verfügung." + "Hier sichern". Der Text aus
 *      webinars.cta_button_text wird dafuer bewusst ueberschrieben.
 *
 * Additiv, eigene Datei. webinar-room.js und wsf-room-cta-patch.js bleiben
 * unangetastet: Das Verschieben per appendChild laesst deren Referenzen auf
 * #glCta und den Ablauf-Timer gueltig. Kein MutationObserver — setInterval
 * mit Guard-Flag.
 *
 * Laedt NACH wsf-room-cta-patch.js (spiegelt dessen Countdown-Text und
 * uebernimmt dessen Sperre nach Ablauf).
 */
(function () {
  'use strict';

  if (window.__glWsfCtaLayout) return;
  window.__glWsfCtaLayout = true;

  var box = document.getElementById('glCta');
  if (!box) return;
  var link = box.querySelector('a');
  if (!link) return;

  var wrap = document.getElementById('glVideoWrap');
  var stage = wrap ? wrap.parentElement : null;
  var chat = document.getElementById('glChat');
  var msgs = document.getElementById('glMsgs');

  var L1 = 'NUR 150 Plätze zur Verfügung.';
  var L2 = 'Hier sichern';

  /** v1.4: in neuem Fenster oeffnen (nur solange der Link aktiv ist). */
  function newTab(a) {
    if (!a || !a.getAttribute('href')) return;
    if (a.getAttribute('target') !== '_blank') a.setAttribute('target', '_blank');
    if (a.getAttribute('rel') !== 'noopener noreferrer') {
      a.setAttribute('rel', 'noopener noreferrer');
    }
  }

  // ── Styles ────────────────────────────────────────────────────
  var css = document.createElement('style');
  css.textContent =
    /* Angebotsbox: weisse Karte statt gruener Flaeche */
    '.gl-wr-cta{background:#fff;border:1px solid var(--gl-line);' +
    'box-shadow:0 10px 28px -14px rgba(0,0,0,.25)}' +
    '.gl-wr-cta .t{color:var(--gl-text);font-size:17px}' +
    '.gl-wr-cta .u{color:var(--gl-muted)}' +
    '.gl-wr-cta .exp{color:#b91c1c}' +
    '.gl-wr-ctaimg{background:#fff;box-shadow:none;padding:4px}' +
    /* Roter CTA in der Box */
    '.gl-wr-cta a{display:block;width:100%;background:linear-gradient(135deg,#e11d1d,#b80f0f);' +
    'color:#fff;border-radius:14px;padding:14px 18px;box-shadow:0 8px 22px -8px rgba(225,29,29,.7);' +
    'animation:glCtaRedPulse 1.8s ease-in-out infinite}' +
    '.gl-wr-cta a .c1,.gl-wr-ctabar .c1{display:block;font-size:12.5px;font-weight:800;' +
    'letter-spacing:.03em;text-transform:uppercase;opacity:.95;margin-bottom:3px}' +
    '.gl-wr-cta a .c2,.gl-wr-ctabar .c2{display:block;font-size:18px;font-weight:900}' +
    /* Breite Leiste unter dem Player */
    '.gl-wr-ctabar{display:none;flex-direction:column;align-items:center;' +
    'justify-content:center;gap:2px;width:100%;text-decoration:none;color:#fff;' +
    'background:linear-gradient(135deg,#e11d1d,#b80f0f);' +
    'line-height:1.25;text-align:center;padding:13px 18px;border-radius:12px;' +
    'position:relative;overflow:hidden;' +
    'box-shadow:0 8px 22px -8px rgba(225,29,29,.7);' +
    'animation:glCtaRedPulse 1.8s ease-in-out infinite}' +
    '.gl-wr-ctabar.on{display:flex}' +
    '.gl-wr-ctabar .tm{font-size:12.5px;font-weight:700;color:#fee2e2}' +
    '.gl-wr-ctabar.off{opacity:.55;pointer-events:none;cursor:default;' +
    'animation:none;box-shadow:none}' +
    '.gl-wr-ctahold{flex:1 1 auto;min-height:0;overflow-y:auto;padding:14px;' +
    'background:var(--gl-panel2)}' +
    '.gl-wr-ctahold .gl-wr-cta{margin:0}' +
    '@keyframes glCtaRedPulse{0%,100%{box-shadow:0 8px 22px -8px rgba(225,29,29,.6),' +
    '0 0 0 0 rgba(225,29,29,.45)}50%{box-shadow:0 10px 26px -8px rgba(225,29,29,.8),' +
    '0 0 0 10px rgba(225,29,29,0)}}' +
    '@media(max-width:860px){.gl-wr-ctabar{border-radius:0;padding:12px 14px}' +
    '.gl-wr-ctabar .c2,.gl-wr-cta a .c2{font-size:16px}' +
    '.gl-wr-ctabar .c1,.gl-wr-cta a .c1{font-size:11.5px}' +
    '.gl-wr-ctahold{padding:12px}}' +
    '@media(prefers-reduced-motion:reduce){.gl-wr-ctabar,.gl-wr-cta a{animation:none}}';
  document.head.appendChild(css);

  // Zwei Textzeilen in ein Element schreiben (ohne innerHTML)
  function fillLabel(el) {
    el.textContent = '';
    var c1 = document.createElement('span');
    c1.className = 'c1';
    c1.textContent = L1;
    var c2 = document.createElement('span');
    c2.className = 'c2';
    c2.textContent = '👉 ' + L2;
    el.appendChild(c1);
    el.appendChild(c2);
  }

  // ── Breite CTA-Leiste unter dem Player ────────────────────────
  var bar = null;
  function buildBar() {
    if (bar || !stage || !wrap) return;
    var href = link.getAttribute('href');
    bar = document.createElement('a');
    bar.className = 'gl-wr-ctabar';
    if (href) bar.setAttribute('href', href);
    newTab(bar); // v1.4: neues Fenster

    fillLabel(bar);
    var tm = document.createElement('span');
    tm.className = 'tm';
    bar.appendChild(tm);

    if (wrap.nextSibling) stage.insertBefore(bar, wrap.nextSibling);
    else stage.appendChild(bar);
    bar.classList.add('on');
  }

  // ── CTA in die Chat-Spalte umziehen ───────────────────────────
  function moveToChat() {
    if (!chat || !msgs) return;
    msgs.style.display = 'none';
    var inputBar = chat.querySelector('.gl-wr-chatbar');
    if (inputBar) inputBar.style.display = 'none';

    var head = chat.querySelector('.gl-wr-chathead');
    if (head) {
      for (var i = 0; i < head.childNodes.length; i++) {
        var n = head.childNodes[i];
        if (n.nodeType === 3 && n.nodeValue.trim() !== '') {
          n.nodeValue = '🎁 Dein Angebot ';
          break;
        }
      }
    }

    var hold = document.createElement('div');
    hold.className = 'gl-wr-ctahold';
    chat.appendChild(hold);
    hold.appendChild(box);
    box.style.display = 'block';
  }

  // ── Timer spiegeln + Sperre nach Ablauf uebernehmen ───────────
  function sync() {
    var dead = link.getAttribute('aria-disabled') === 'true' || !link.getAttribute('href');
    if (!dead) newTab(link);
    if (!bar) return;
    var exp = box.querySelector('.exp');
    var tm = bar.querySelector('.tm');
    if (exp && tm) tm.textContent = exp.textContent || '';
    if (dead) {
      bar.classList.add('off');
      bar.removeAttribute('href');
    }
    // wsf-room-cta-patch.js setzt bei Ablauf den Button-Text neu (textContent).
    // Solange das Angebot laeuft, bleibt unser fester Zwei-Zeilen-Text stehen.
    if (!dead && !link.querySelector('.c2')) fillLabel(link);
  }

  // ── Auf Einblendung warten (Poll statt MutationObserver) ──────
  var done = false;
  var watch = setInterval(function () {
    if (done) return;
    var vis = box.style.display && box.style.display !== 'none';
    if (!vis) return;
    done = true;
    clearInterval(watch);
    newTab(link);
    fillLabel(link);
    buildBar();
    moveToChat();
    sync();
    setInterval(sync, 1000);
  }, 700);
})();
