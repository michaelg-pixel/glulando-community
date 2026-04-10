/**
 * admin-home-no-credits-ext.js v1.0
 * Entfernt verbleibende Credit-Anzeigen aus:
 * 1) Community-Panel Footer (renderFooter in admin-home-communities.js)
 * 2) Live-Insights Sparkline "Credits" + Burn-Rate Warnung
 * 3) HomeWidgets credit-bezogene Widgets
 */
(function(){
'use strict';

/* 1) Community-Panel Footer: Credits-Stat entfernen */
var _obs1 = new MutationObserver(function(){
 if(location.pathname !== '/admin/home') return;
 var footer = document.getElementById('ahc-footer');
 if(!footer) return;
 /* Stats-Grid: Credits-Spalte finden und entfernen */
 var stats = footer.querySelectorAll('.ahc-stat-lbl');
 stats.forEach(function(lbl){
  if(lbl.textContent.trim() === 'Credits'){
   var parent = lbl.closest('div');
   if(parent && parent.querySelector('.ahc-stat-val')) parent.remove();
  }
 });
});
_obs1.observe(document.body, {childList:true, subtree:true});

/* 2) Live-Insights: Credits-Sparkline + Burn-Rate ausblenden */
var css = document.createElement('style');
css.id = 'no-credits-ext-css';
css.textContent = [
 '.ali-burn{display:none!important}',
 '.ali-spark-card:has(.ali-spark-label){display:flex}',
].join('\n');
document.head.appendChild(css);

/* Sparkline "Credits" Card per Observer entfernen */
var _obs2 = new MutationObserver(function(){
 if(location.pathname !== '/admin/home') return;
 document.querySelectorAll('.ali-spark-label').forEach(function(lbl){
  if(lbl.textContent.trim() === 'Credits'){
   var card = lbl.closest('.ali-spark-card');
   if(card) card.remove();
  }
 });
});
_obs2.observe(document.body, {childList:true, subtree:true});

/* 3) HomeWidgets: credits-Widget aus Drawer/Grid entfernen */
setInterval(function(){
 if(location.pathname !== '/admin/home') return;
 /* Drawer-Card */
 var dc = document.querySelector('.bw-drawer-card[data-wtype="credits"]');
 if(dc) dc.remove();
 /* Grid-Box */
 var gb = document.querySelector('.bw-box[data-type="credits"]');
 if(gb) gb.remove();
}, 2000);

/* 4) Sidebar Credits in ask-stats (Fallback) */
setInterval(function(){
 if(location.pathname !== '/admin/home') return;
 var el = document.getElementById('as-credits');
 if(el) el.remove();
 var cr = document.querySelector('.ask-cr-box');
 if(cr) cr.remove();
}, 3000);

})();
