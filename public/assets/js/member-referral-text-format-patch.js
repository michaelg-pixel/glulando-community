/**
 * member-referral-text-format-patch.js v1.0  (17.08.2026)
 *
 * Die KI-Einladungstexte sind seit ReferralController v2.5 ausfuehrlich und
 * formatiert (Botschaft, Bullet-Punkte, Geschenk-Block, CTA). member-referral.js
 * rendert sie in ein textarea mit rows="3" — davon war ein Fuenftel sichtbar,
 * der Rest nur per Scrollen im winzigen Feld erreichbar. Auf dem Handy
 * unbrauchbar.
 *
 * Dieser Patch waechst die Felder auf ihre Inhaltshoehe (max. 70% Viewport)
 * und passt sie beim Tippen weiter an. Rein additiv: er greift nicht in die
 * Closure von member-referral.js ein, sondern beobachtet nur das Ergebnis-
 * Container-Element per Interval (kein MutationObserver).
 */
(function () {
    'use strict';

    var FLAG = 'data-glfmt';

    function grow(ta) {
        ta.style.height = 'auto';
        var max = Math.round(window.innerHeight * 0.7);
        ta.style.height = Math.min(ta.scrollHeight + 4, max) + 'px';
    }

    function tick() {
        var box = document.getElementById('ref-ki-result');
        if (!box || box.style.display === 'none') return;

        box.querySelectorAll('textarea').forEach(function (ta) {
            if (ta.hasAttribute(FLAG)) return;
            ta.setAttribute(FLAG, '1');
            ta.style.lineHeight = '1.5';
            ta.style.minHeight = '180px';
            grow(ta);
            ta.addEventListener('input', function () { grow(ta); });
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', tick);
    else tick();
    setInterval(tick, 1000);
})();
