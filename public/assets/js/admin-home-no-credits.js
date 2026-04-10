/**
 * admin-home-no-credits.js — Entfernt alle Credit-Anzeigen vom Admin Home
 * Grund: Umstellung auf Abo-Modell, Credits werden nicht mehr angezeigt
 */
(function(){

/* --- 1) Credit-Stat-Box aus der Stats-Leiste entfernen --- */
function removeCreditsFromStats(){
 var box = document.getElementById('as-credits');
 if(box) box.remove();
 /* Grid auf 3 Spalten anpassen */
 var grid = document.getElementById('ask-stats');
 if(grid) grid.style.gridTemplateColumns = 'repeat(3,1fr)';
}

/* --- 2) Credit-Guthaben-Box aus der Sidebar entfernen --- */
function removeCreditSidebar(){
 var boxes = document.querySelectorAll('.ask-cr-box');
 boxes.forEach(function(b){ b.remove(); });
}

/* --- 3) Credit-Kosten in Chat-Antworten ausblenden --- */
function hideCreditCosts(){
 var s = document.createElement('style');
 s.id = 'no-credits-css';
 s.textContent = '.ba-credit-cost{display:none!important}';
 document.head.appendChild(s);
}

/* --- 4) loadDashData patchen: Credit-Felder nicht mehr befüllen --- */
var _origLoadDash = window.loadDashData;
/* Falls nicht global, einfach nach DOM-Load aufräumen */

/* --- 5) Observer für dynamisch nachgeladene Credit-Elemente --- */
var obs = new MutationObserver(function(){
 if(location.pathname !== '/admin/home') return;
 var box = document.getElementById('as-credits');
 if(box) box.remove();
 var crBoxes = document.querySelectorAll('.ask-cr-box');
 crBoxes.forEach(function(b){ b.remove(); });
 var grid = document.getElementById('ask-stats');
 if(grid && grid.style.gridTemplateColumns !== 'repeat(3, 1fr)'){
  grid.style.gridTemplateColumns = 'repeat(3,1fr)';
 }
});

/* --- Init bei Route-Wechsel --- */
function init(){
 removeCreditsFromStats();
 removeCreditSidebar();
 hideCreditCosts();
 obs.observe(document.body, {childList:true, subtree:true});
}

/* Sofort ausführen falls schon auf /admin/home */
if(location.pathname === '/admin/home'){
 if(document.getElementById('ah-wrap')) init();
 else setTimeout(init, 200);
}

/* Bei jedem Route-Wechsel prüfen */
window.addEventListener('popstate', function(){
 if(location.pathname === '/admin/home') setTimeout(init, 100);
});

/* Router-Hook falls verfügbar */
if(typeof Router !== 'undefined' && Router.afterNavigate){
 Router.afterNavigate(function(path){
  if(path === '/admin/home') setTimeout(init, 100);
 });
}

/* Fallback: periodisch prüfen (leichtgewichtig) */
setInterval(function(){
 if(location.pathname !== '/admin/home') return;
 var box = document.getElementById('as-credits');
 if(box) box.remove();
 var cr = document.querySelector('.ask-cr-box');
 if(cr) cr.remove();
 var grid = document.getElementById('ask-stats');
 if(grid && !grid.style.gridTemplateColumns.includes('3')){
  grid.style.gridTemplateColumns = 'repeat(3,1fr)';
 }
}, 1500);

})();
