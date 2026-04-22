/**
 * admin-community-calendar-mobile-patch.js v1.0
 * Mobile-Optimierung fuer /admin/community-calendar
 * - Doppelter Titel entfernt
 * - Post-Badges lesbarer
 * - Max 3 Posts pro Zelle sichtbar (Rest als "+N"-Indikator via Gradient-Fade)
 * - Legende in 2 Zeilen
 */
(function(){
'use strict';

if (document.getElementById('cal-mobile-patch-css')) return;

var css = `
@media(max-width:768px){
 /* Topbar zeigt schon "Post-Kalender" — H1 ausblenden spart Platz */
 .cal-header-bar h1{display:none!important}
 .cal-header-bar{margin-bottom:10px!important}
 .cal-header-btns{width:100%!important;gap:6px!important}

 /* Hauptbutton prominenter, aber nicht ueberdimensioniert */
 #cal-new-post{min-height:42px!important;font-size:14px!important;font-weight:600!important;flex:1;border-radius:12px!important}

 /* Kalender-Card: weniger padding, mehr Inhalt */
 .cal-header-bar + .card > .card-body{padding:10px!important}

 /* Wochen-Header ('Mo','Di',...) kompakter */
 .cal-grid-wrap > div:nth-child(-n+7){font-size:10px!important;padding:2px 0!important;letter-spacing:.5px}

 /* Einheitliche Zellen-Hoehe — keine explodierenden Zellen */
 .cal-day{
  min-height:58px!important;
  max-height:92px!important;
  padding:4px!important;
  overflow:hidden!important;
  position:relative!important;
  border-radius:8px!important
 }

 /* Tageszahl oben, bessere Lesbarkeit */
 .cal-day > div:first-child{
  font-size:12px!important;
  font-weight:600!important;
  margin-bottom:2px!important;
  padding-left:1px
 }

 /* Post-Badges: lesbarer, klarer abgegrenzt */
 .cal-post{
  font-size:10.5px!important;
  padding:2px 4px!important;
  margin-top:2px!important;
  border-left-width:3px!important;
  border-radius:3px!important;
  line-height:1.25!important;
  letter-spacing:-.1px;
  font-weight:500
 }

 /* Wenn Zelle gefuellt ist, am unteren Rand ausblenden (deutet "mehr" an) */
 .cal-day::after{
  content:"";
  position:absolute;
  bottom:0;
  left:0;right:0;
  height:14px;
  background:linear-gradient(to bottom,transparent,var(--bg-card,#fff) 85%);
  pointer-events:none;
  border-radius:0 0 8px 8px
 }

 /* Legende: 2 Zeilen auf schmalen Screens, lesbare Groesse */
 .cal-legend{
  gap:10px!important;
  font-size:11.5px!important;
  margin-top:10px!important;
  flex-wrap:wrap!important;
  justify-content:flex-start!important
 }
 .cal-legend > span{display:inline-flex;align-items:center;white-space:nowrap}

 /* Monats-Navigation etwas groesser — bessere Touch-Ziele */
 #cal-prev,#cal-next{min-width:36px;min-height:36px;font-size:18px!important}
 #cal-title{font-size:15px!important;font-weight:700}
}

@media(max-width:480px){
 .cal-day{min-height:52px!important;max-height:82px!important;padding:3px!important}
 .cal-day > div:first-child{font-size:11px!important}
 .cal-post{font-size:10px!important;padding:1px 3px!important}
 #cal-new-post{font-size:13px!important}
 .cal-grid-wrap{gap:2px!important}
}
`;

var style = document.createElement('style');
style.id = 'cal-mobile-patch-css';
style.textContent = css;
document.head.appendChild(style);

})();
