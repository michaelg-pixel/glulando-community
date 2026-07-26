/**
 * member-rewards-price-label-patch.js v1.0 (2026-07-26)
 *
 * PROBLEM: Bei nicht leistbaren Belohnungen stand im Button nur der FEHLBETRAG
 * ("Brauchst 193 P" im Sheet / "Noch 193 P" auf /rewards). Der tatsaechliche
 * Preis (z.B. 600 P) war nirgends sichtbar -> Mitglieder mit 407 Punkten dachten,
 * die Belohnung sei faelschlich gesperrt.
 *
 * FIX: Button zeigt immer den PREIS. Der Fehlbetrag wandert als kleine Zeile
 * unter die Beschreibung. Rein additiv per DOM-Nachbearbeitung, kein Eingriff in
 * member-wa-mobile-rewards-chip.js oder member-rewards-redeem-section-patch.js.
 */
(function () {
'use strict';

var RE = /^(?:Brauchst|Noch)\s+([\d.\u00A0]+)\s*P/;

function fmt(n) { return (parseInt(n, 10) || 0).toLocaleString('de-DE'); }

function injectCss() {
    if (document.getElementById('gl-rwd-price-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-rwd-price-css';
    s.textContent = [
        '.gl-rwd-need{font-size:11px;font-weight:700;color:#D97706;margin-top:3px;line-height:1.3}',
        '.m-rew-card-btn[data-gl-price],.gl-rwd-btn[data-gl-price]{white-space:nowrap}'
    ].join('');
    document.head.appendChild(s);
}

function infoOf(btn) {
    var row = btn.closest('.m-rew-card') || btn.closest('.gl-rwd-row');
    if (!row) return null;
    return row.querySelector('.m-rew-card-info') || row.querySelector('.gl-rwd-info');
}

function fixBtn(btn) {
    if (btn.getAttribute('data-gl-price')) return;

    var txt = (btn.textContent || '').trim();
    var m = RE.exec(txt);
    if (!m) return;                                  // andere Labels unangetastet

    var cost = parseInt(btn.getAttribute('data-cost'), 10) || 0;
    if (cost <= 0) return;

    var missing = parseInt(String(m[1]).replace(/[^\d]/g, ''), 10) || 0;

    btn.setAttribute('data-gl-price', '1');
    btn.textContent = fmt(cost) + ' P';
    btn.title = 'Kosten: ' + fmt(cost) + ' Punkte';

    var info = infoOf(btn);
    if (!info || info.querySelector('.gl-rwd-need')) return;

    var d = document.createElement('div');
    d.className = 'gl-rwd-need';
    d.textContent = missing > 0
        ? '\u{1F512} Dir fehlen noch ' + fmt(missing) + ' Punkte'
        : '\u{1F512} Noch nicht freigeschaltet';
    info.appendChild(d);
}

function scan() {
    var btns = document.querySelectorAll(
        '.m-rew-card-btn[data-cost], .gl-rwd-btn[data-cost]'
    );
    if (!btns.length) return;
    injectCss();
    for (var i = 0; i < btns.length; i++) {
        try { fixBtn(btns[i]); } catch (e) {}
    }
}

setInterval(scan, 500);
document.addEventListener('DOMContentLoaded', scan);
scan();

})();
