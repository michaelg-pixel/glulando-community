/**
 * member-wa-feed-race-fix.js v1.0
 * Fix: Race Condition wenn Community ge&ouml;ffnet wird BEVOR
 * die Feed-Card-Patches aktiviert sind.
 * Erkennt "Lade..." Zustand und triggert Reload.
 */
(function(){
'use strict';

var _checked=false;

function checkAndFix(){
 if(_checked)return;
 if(typeof WaContent==='undefined')return;
 if(!WaContent._cardPatched)return;

 /* Patch ist jetzt aktiv — pruefen ob Community stuck ist */
 var lastItem=WaContent._lastItem;
 if(!lastItem||lastItem.type!=='community')return;

 /* Community ist offen — wurde sie vom Patch gerendert? */
 var feed=document.getElementById('wfc-feed');
 if(feed)return; /* Cards-Feed existiert bereits = alles ok */

 /* wfc-feed fehlt = originale openCommunityFeed lief statt openCardFeed */
 var msgs=document.getElementById('wa-msgs');
 if(!msgs)return;

 _checked=true;
 /* Re-open mit dem gepatchten Handler */
 WaContent.open(lastItem);
}

/* Alle 300ms pruefen, max 40 Versuche (12 Sek) */
var _tries=0;
var _iv=setInterval(function(){
 _tries++;
 if(_tries>40){clearInterval(_iv);return;}
 checkAndFix();
 if(_checked)clearInterval(_iv);
},300);

/* Auch bei spaeteren Section-Wechseln pruefen */
var _origSwitch;
if(typeof WaDash!=='undefined'&&WaDash.switchSection){
 _origSwitch=WaDash.switchSection;
 WaDash.switchSection=function(s,init){
  _origSwitch.call(WaDash,s,init);
  if(s==='community'){
   _checked=false;_tries=0;
   if(!_iv||_tries>=40){
    _iv=setInterval(function(){
     _tries++;
     if(_tries>40){clearInterval(_iv);return;}
     checkAndFix();
     if(_checked)clearInterval(_iv);
    },300);
   }
  }
 };
}

})();
