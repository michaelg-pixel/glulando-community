/**
 * member-support-cat-chip-fix.js v1.0 (08.06.2026)
 *
 * Behebt auf /support (Neue Anfrage):
 *  1. Kategorie-Chips waren nicht sichtbar vorausgewaehlt — fehlendes
 *     CSS fuer .cat-chip.active.
 *  2. Klick-Auswahl unzuverlaessig — Buttons hatten kein type="button"
 *     (galten als submit) und Inline-Handler ging bei Re-Render verloren.
 *
 * Loesung: globaler Click-Delegation-Handler (ueberlebt SPA-Re-Renders) +
 * sauberes, mobil-optimiertes CSS. member-support.js setzt selectedCat
 * weiterhin ueber seinen eigenen Handler; dieser Patch sorgt nur fuer
 * korrektes visuelles Toggle + verhindert Submit-Verhalten.
 */
(function () {
  'use strict';

  if (window.__supportCatChipFix) return;
  window.__supportCatChipFix = true;

  // ─── CSS ───
  if (!document.getElementById('gl-support-cat-chip-css')) {
    var s = document.createElement('style');
    s.id = 'gl-support-cat-chip-css';
    s.textContent = [
      '#cat-chips{gap:8px}',
      '#cat-chips .cat-chip{',
      '  border:1px solid #e2e8f0;background:#f1f5f9;color:#475569;',
      '  font-weight:600;transition:all .15s;-webkit-tap-highlight-color:transparent;',
      '  cursor:pointer;user-select:none;',
      '}',
      '#cat-chips .cat-chip:hover{background:#e2e8f0}',
      '#cat-chips .cat-chip.active{',
      '  background:var(--primary,#1E40AF);border-color:var(--primary,#1E40AF);',
      '  color:#fff;box-shadow:0 2px 6px rgba(30,64,175,.25);',
      '}',
      '@media (max-width:768px){',
      '  #cat-chips .cat-chip{flex:1 1 auto;min-width:0;font-size:13px;padding:8px 12px}',
      '}'
    ].join('');
    document.head.appendChild(s);
  }

  // ─── Klick-Delegation (capture, ueberlebt Re-Render) ───
  document.addEventListener('click', function (e) {
    var chip = e.target.closest('.cat-chip');
    if (!chip) return;
    var wrap = chip.closest('#cat-chips');
    if (!wrap) return;

    // Submit-/Navigations-Verhalten verhindern
    e.preventDefault();

    wrap.querySelectorAll('.cat-chip').forEach(function (x) {
      x.classList.remove('active');
    });
    chip.classList.add('active');
  }, true);

  // Buttons defensiv auf type="button" setzen, sobald das Formular erscheint
  function hardenButtons() {
    var wrap = document.getElementById('cat-chips');
    if (!wrap) return;
    wrap.querySelectorAll('.cat-chip').forEach(function (b) {
      if (b.getAttribute('type') !== 'button') b.setAttribute('type', 'button');
    });
  }
  var mo = new MutationObserver(hardenButtons);
  mo.observe(document.body, { childList: true, subtree: true });
})();
