/**
 * glulando — Admin Home Mobile Overflow Fix v1.0
 * Verhindert horizontales Scrollen auf /admin/home (Mobile).
 * Laesst #ah-chips (by design horizontal scrollbar) intakt.
 */
(function(){
if(window.innerWidth > 768) return;
if(document.getElementById('ah-mob-of-css')) return;

var s = document.createElement('style');
s.id = 'ah-mob-of-css';
s.textContent = [
'@media(max-width:768px){',
/* Body-Level: kein seitliches Scrollen der ganzen Seite */
'  html,body{overflow-x:hidden!important;max-width:100vw}',
/* Admin-Home Container clampen */
'  #ah-wrap,#ah-bar,#ah-msgs,#ah-bottom{max-width:100vw!important;overflow-x:hidden}',
/* #ah-chips bleibt horizontal scrollbar (gewollt), aber clampen */
'  #ah-chips{max-width:100vw}',
/* Sicherheitsnetz: alle Bubble-Inhalte innerhalb 100% */
'  #ah-msgs *{max-width:100%}',
/* Tabellen + pre duerfen INNEN scrollen, nicht den Body schieben */
'  .ah-bub table,.ah-bub pre{display:block;overflow-x:auto;max-width:100%}',
'}'
].join('\n');
document.head.appendChild(s);
})();
