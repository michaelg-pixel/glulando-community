/**
 * dashboard-bugfix-patch.js v6.0
 * 1. H.ago() → exakte Uhrzeit + korrekter UTC-Check (endsWith statt Regex)
 * 2. Body-Klasse gl-dash
 */
(function(){
'use strict';

setInterval(function(){
 if(document.body) document.body.classList.toggle('gl-dash',location.pathname==='/dashboard');
},200);

function patchAgo(){
 if(typeof H==='undefined') return;
 H.ago=function(date){
  if(!date) return '-';
  var d=new Date(date);
  if(typeof date==='string' && !date.endsWith('Z') && date.indexOf('+')===- 1 && date.indexOf('-',11)===-1){
   d=new Date(date.replace(' ','T')+'Z');
  }
  if(isNaN(d.getTime())) return '-';
  var now=new Date();
  var zeit=d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'});
  var diffS=Math.floor((now-d)/1000);
  if(diffS<0) return zeit;
  if(diffS<60) return 'gerade';
  if(d.toDateString()===now.toDateString()) return zeit;
  var g=new Date(now);g.setDate(g.getDate()-1);
  if(d.toDateString()===g.toDateString()) return 'gestern, '+zeit;
  if(diffS<604800){var tage=['So','Mo','Di','Mi','Do','Fr','Sa'];return tage[d.getDay()]+', '+zeit;}
  return d.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit'})+', '+zeit;
 };
}

patchAgo();
var _iv=setInterval(function(){if(typeof H!=='undefined'){patchAgo();clearInterval(_iv);}},50);
})();
