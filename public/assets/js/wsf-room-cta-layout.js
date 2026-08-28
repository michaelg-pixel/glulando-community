/**
 * glulando.de — wsf-room-cta-layout.js v1.0 (28.08.2026)
 *
 * Layout-Umschaltung im Webinarraum, sobald der CTA einblendet:
 *  1) Der CTA-Block (#glCta) wandert in die Chat-Spalte. Nachrichtenliste und
 *     Eingabezeile werden ausgeblendet, die Kopfzeile heisst dann "Dein
 *     Angebot". Der Chat lenkt in der Kaufphase nur ab.
 *  2) Direkt unter dem Videoplayer erscheint eine breite CTA-Leiste ueber die
 *     volle Playerbreite. Bewusst flach gehalten, damit das Video nicht
 *     nennenswert schrumpft.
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

  var box = document.getElementById('glCta');
  if (!box) return;
  var link = box.querySelector('a');
  if (!link) return;

  var wrap = document.getElementById('glVideoWrap');
  var stage = wrap ? wrap.parentElement : null;
  var chat = document.getElementById('glChat');
  var msgs = document.getElementById('glMsgs');

  // ── Styles ────────────────────────────────────────────────────
  var css = document.createElement('style');
  css.textContent =
    '.gl-wr-ctabar{display:none;align-items:center;justify-content:center;' +
    'flex-wrap:wrap;gap:4px 12px;width:100%;text-decoration:none;color:#fff;' +
    'background:linear-gradient(135deg,var(--gl-green2),var(--gl-green));' +
    'font-weight:800;font-size:17px;line-height:1.25;text-align:center;' +
    'padding:15px 18px;border-radius:12px;position:relative;overflow:hidden;' +
    'box-shadow:0 8px 22px -8px rgba(16,185,129,.6);' +
    'animation:glCtaBarPulse 2.2s ease-in-out infinite}' +
    '.gl-wr-ctabar.on{display:flex}' +
    '.gl-wr-ctabar .tm{font-size:12.5px;font-weight:700;color:#fef9c3}' +
    '.gl-wr-ctabar.off{opacity:.55;pointer-events:none;cursor:default;' +
    'animation:none;box-shadow:none}' +
    '.gl-wr-ctahold{flex:1 1 auto;min-height:0;overflow-y:auto;padding:14px;' +
    'background:var(--gl-panel2)}' +
    '.gl-wr-ctahold .gl-wr-cta{margin:0}' +
    '@keyframes glCtaBarPulse{0%,100%{box-shadow:0 8px 22px -8px rgba(16,185,129,.55),' +
    '0 0 0 0 rgba(16,185,129,.4)}50%{box-shadow:0 10px 26px -8px rgba(16,185,129,.7),' +
    '0 0 0 10px rgba(16,185,129,0)}}' +
    '@media(max-width:860px){.gl-wr-ctabar{border-radius:0;font-size:16px;padding:14px}' +
    '.gl-wr-ctahold{padding:12px}}' +
    '@media(prefers-reduced-motion:reduce){.gl-wr-ctabar{animation:none}}';
  document.head.appendChild(css);

  // ── Breite CTA-Leiste unter dem Player ────────────────────────
  var bar = null;
  function buildBar() {
    if (bar || !stage || !wrap) return;
    var href = link.getAttribute('href');
    bar = document.createElement('a');
    bar.className = 'gl-wr-ctabar';
    if (href) bar.setAttribute('href', href);
    bar.setAttribute('target', '_blank');
    bar.setAttribute('rel', 'noopener');

    var lb = document.createElement('span');
    lb.className = 'lb';
    lb.textContent = '👉 ' + (link.textContent || 'Jetzt sichern').trim();
    var tm = document.createElement('span');
    tm.className = 'tm';
    bar.appendChild(lb);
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
    if (!bar) return;
    var exp = box.querySelector('.exp');
    var tm = bar.querySelector('.tm');
    if (exp && tm) tm.textContent = exp.textContent || '';
    if (link.getAttribute('aria-disabled') === 'true' || !link.getAttribute('href')) {
      bar.classList.add('off');
      bar.removeAttribute('href');
    }
  }

  // ── Auf Einblendung warten (Poll statt MutationObserver) ──────
  var done = false;
  var watch = setInterval(function () {
    if (done) return;
    var vis = box.style.display && box.style.display !== 'none';
    if (!vis) return;
    done = true;
    clearInterval(watch);
    buildBar();
    moveToChat();
    sync();
    setInterval(sync, 1000);
  }, 700);
})();
