/**
 * admin-home-chip-compact.js v1.0
 * Macht Action-Chips im Admin-Home Chat kompakt:
 * - Inline statt Full-Width
 * - Max 4 Wörter, horizontal nebeneinander
 * - WhatsApp/Telegram-Style
 */
(function(){

var css = document.createElement('style');
css.id = 'ah-chip-compact-css';
css.textContent = [
    /* Action-Chips im Chat: kompakt, horizontal, inline */
    '.ah-bub .ba-action-chips{display:flex!important;flex-wrap:wrap!important;gap:6px!important;margin-top:10px!important}',
    '.ah-bub .ba-action-chip{display:inline-flex!important;align-items:center!important;padding:6px 14px!important;border-radius:18px!important;font-size:12px!important;font-weight:600!important;cursor:pointer!important;border:1.5px solid #6366f1!important;background:rgba(99,102,241,0.06)!important;color:#4f46e5!important;white-space:nowrap!important;max-width:200px!important;overflow:hidden!important;text-overflow:ellipsis!important;transition:all .15s!important;width:auto!important;text-align:center!important;line-height:1.3!important}',
    '.ah-bub .ba-action-chip:hover{background:rgba(99,102,241,0.15)!important;transform:translateY(-1px)!important;box-shadow:0 2px 6px rgba(99,102,241,0.2)!important}',
    '.ah-bub .ba-action-chip:active{transform:scale(0.97)!important}',

    /* Erster Chip prominent */
    '.ah-bub .ba-action-chip:first-child{background:linear-gradient(135deg,#1E40AF,#4f46e5)!important;color:#fff!important;border-color:transparent!important}',
    '.ah-bub .ba-action-chip:first-child:hover{box-shadow:0 3px 10px rgba(30,64,175,0.3)!important}',

    /* Auch Chips die von bubble-chip-style.js gestylt werden */
    '.ah-bub [data-chip]{display:inline-flex!important;padding:6px 14px!important;border-radius:18px!important;font-size:12px!important;width:auto!important;max-width:200px!important;white-space:nowrap!important;overflow:hidden!important;text-overflow:ellipsis!important;margin:3px 3px 3px 0!important}',

    /* Container für data-chip Listen */
    '.ah-bub ul,.ah-bub ol{display:flex!important;flex-wrap:wrap!important;gap:6px!important;padding:0!important;margin:8px 0 0!important;list-style:none!important}',
    '.ah-bub li[data-chip]{list-style:none!important}',

    /* Mobile: etwas kleiner */
    '@media(max-width:640px){',
    '  .ah-bub .ba-action-chip{padding:5px 12px!important;font-size:11px!important;max-width:160px!important}',
    '  .ah-bub [data-chip]{padding:5px 12px!important;font-size:11px!important;max-width:160px!important}',
    '}'
].join('\n');

if (document.getElementById('ah-chip-compact-css')) document.getElementById('ah-chip-compact-css').remove();
document.head.appendChild(css);

})();
