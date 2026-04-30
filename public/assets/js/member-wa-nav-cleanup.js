/**
 * member-wa-nav-cleanup.js v1.0
 * Entfernt "Kurse" und "Rewards" aus der Community-Sidebar (Member WA-Layout).
 * - Desktop Rail: Kurse + Rewards-Trophy
 * - Mobile Tabs: Kurse (falls vorhanden)
 * - Settings-Menue: Gamification-Eintrag
 *
 * Muss NACH member-dashboard-wa.js und member-wa-gamification.js laden.
 */
(function(){
'use strict';

function clean(){
 var rail=document.querySelector('#wa-shell .wa-rail-top');
 if(rail){
  var c=rail.querySelector('[data-s="courses"]');
  if(c)c.remove();
  var r=rail.querySelector('[data-s="rewards"]');
  if(r)r.remove();
 }
 var tabs=document.getElementById('wa-mob-tabs');
 if(tabs){
  var tc=tabs.querySelector('[data-s="courses"]');
  if(tc)tc.remove();
 }
 var box=document.getElementById('wa-items');
 if(box){
  var gami=box.querySelector('[data-nav="/rewards"]');
  if(gami)gami.remove();
 }
}

setInterval(clean, 500);
clean();
})();
