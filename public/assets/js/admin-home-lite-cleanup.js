/**
 * admin-home-lite-cleanup v1.0 (01.05.2026)
 * Blendet Lite-untaugliche UI-Elemente auf /admin/home aus,
 * ohne admin-home.js zu modifizieren.
 *
 * - Schnellaktionen-Box (#ask-quick) → weg (Kurse/Funnel/Content nicht in Lite)
 * - Credit-Box (.ask-cr-box) → weg (kein Credit-System in Lite)
 * - Credits-Stat-Tile (#as-credits) → weg (Lite hat Abo statt Credits)
 *
 * Nur CSS-basiert, kein DOM-Eingriff. Sicher rollback-bar durch Entfernen.
 */
(function(){
'use strict';

if (document.getElementById('ah-lite-cleanup-css')) return;

var s = document.createElement('style');
s.id = 'ah-lite-cleanup-css';
s.textContent = [
    /* Schnellaktionen-Box komplett weg */
    '#ask-quick{display:none!important}',
    /* Credit-Box weg (Lite = Abo, kein Credit) */
    '.ask-cr-box{display:none!important}',
    /* Credits-Stat-Tile weg → 3 Tiles statt 4 */
    '#as-credits{display:none!important}',
    /* Stats-Grid auf 3 Spalten umstellen wenn Credits weg */
    '.ask-stats{grid-template-columns:repeat(3,1fr)!important}',
    '@media(max-width:768px){',
    ' .ask-stats{grid-template-columns:1fr 1fr!important}',
    '}'
].join('\n');
document.head.appendChild(s);

console.log('[admin-home-lite-cleanup] v1.0 — Schnellaktionen + Credits ausgeblendet');
})();
