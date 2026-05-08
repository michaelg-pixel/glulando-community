/**
 * member-wa-nav-cleanup.js v1.1
 * v1.1: + "channels" (Weltkugel-Icon) raus — Spaces sind jetzt direkt im Menue
 *       (community-spaces-sidebar-icons.js zeigt sie als eigene Icons in .wa-rail-top)
 * v1.0: Entfernt "Kurse" und "Rewards" aus der Community-Sidebar (Member WA-Layout).
 *
 * Muss NACH member-dashboard-wa.js und member-wa-gamification.js laden.
 */
(function(){
'use strict';

function clean(){
 var rail=document.querySelector('#wa-shell .wa-rail-top');
 if(rail){
  var c=rail.querySelector('[data-s="courses"]');     if(c)c.remove();
  var r=rail.querySelector('[data-s="rewards"]');     if(r)r.remove();
  var ch=rail.querySelector('[data-s="channels"]');   if(ch)ch.remove();
 }
 var tabs=document.getElementById('wa-mob-tabs');
 if(tabs){
  var tc=tabs.querySelector('[data-s="courses"]');    if(tc)tc.remove();
  var tch=tabs.querySelector('[data-s="channels"]');  if(tch)tch.remove();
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
