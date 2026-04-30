/**
 * member-wa-nav-cleanup.js v1.0
 * Entfernt "Kurse" und "Rewards" aus der Community-Sidebar (Member WA-Layout).
 * - Desktop Rail: Kurse + Rewards-Trophy
 * - Mobile Tabs: Kurse
 * - Settings-Menue: Gamification-Eintrag
 *
 * Muss NACH member-dashboard-wa.js, member-wa-gamification.js
 * und member-wa-mobile-courses-tab.js laden (siehe scripts.json).
 */
(function(){
'use strict';

function clean(){
 // Desktop linke Icon-Rail
 var rail=document.querySelector('#wa-shell .wa-rail-top');
 if(rail){
  var c=rail.querySelector('[data-s="courses"]');
  if(c)c.remove();
  var r=rail.querySelector('[data-s="rewards"]');
  if(r)r.remove();
 }
 // Mobile Bottom-Tabs
 var tabs=document.getElementById('wa-mob-tabs');
 if(tabs){
  var tc=tabs.querySelector('[data-s="courses"]');
  if(tc)tc.remove();
 }
 // Settings-Liste: Gamification-Item raus
 var box=document.getElementById('wa-items');
 if(box){
  var gami=box.querySelector('[data-nav="/rewards"]');
  if(gami)gami.remove();
 }
}

// Polling: Original-Scripts re-rendern teils per setInterval/Switch.
// 500ms reicht und ist guenstig. Bei Navigation weg vom Dashboard
// existiert #wa-shell nicht — dann ist clean() ein No-Op.
setInterval(clean, 500);
// Sofort einmal versuchen
clean();
})();
