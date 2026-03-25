/**
 * dashboard-bugfix-patch.js v5.0 — NUR 2 Dinge, sonst NICHTS
 *
 * 1. H.ago() → exakte Uhrzeit (z.B. "17:30") statt "vor 1 Stunde"
 * 2. Body-Klasse gl-dash fuer CSS
 */
(function(){
'use strict';

/* ═══ 1. Body-Klasse ═══ */
setInterval(function(){
 if(document.body) document.body.classList.toggle('gl-dash',location.pathname==='/dashboard');
},200);

/* ═══ 2. H.ago() → exakte Uhrzeit ═══ */
function patchAgo(){
 if(typeof H==='undefined') return;

 H.ago=function(date){
  if(!date) return '-';
  var d=new Date(date);
  /* MySQL-Timestamps ohne Timezone → als UTC lesen */
  if(typeof date==='string' && !/[Z+\-]\d{2}/.test(date.slice(-6))){
   d=new Date(date.replace(' ','T')+'Z');
  }
  if(isNaN(d.getTime())) return '-';

  var now=new Date();
  var diffMs=now.getTime()-d.getTime();
  var diffS=Math.floor(diffMs/1000);

  /* Uhrzeit immer anzeigen */
  var zeit=d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'});

  if(diffS<0) return zeit;
  if(diffS<60) return 'gerade';

  /* Heute → nur Uhrzeit */
  if(d.toDateString()===now.toDateString()) return zeit;

  /* Gestern → "gestern, 17:30" */
  var gestern=new Date(now);gestern.setDate(gestern.getDate()-1);
  if(d.toDateString()===gestern.toDateString()) return 'gestern, '+zeit;

  /* Diese Woche → "Mo, 17:30" */
  if(diffS<604800){
   var tage=['So','Mo','Di','Mi','Do','Fr','Sa'];
   return tage[d.getDay()]+', '+zeit;
  }

  /* Aelter → "25.03., 17:30" */
  return d.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit'})+', '+zeit;
 };
}

/* Sofort patchen, nicht warten */
patchAgo();
/* Sicherheits-Fallback falls H noch nicht geladen */
var _iv=setInterval(function(){
 if(typeof H!=='undefined'&&!H._agoV5){
  H._agoV5=true;patchAgo();clearInterval(_iv);
 }
},50);

})();
