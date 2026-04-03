/**
 * layout-shell-patch.js v1.0
 * Fuegt Layout.hideShell() und Layout.showShell() hinzu.
 * Ben&ouml;tigt von /courses/:id und /webinars/:id (Immersive Player).
 */
(function(){
'use strict';
if(typeof Layout==='undefined')return;

Layout.hideShell=function(){
 var sb=document.querySelector('.sidebar');
 var tb=document.querySelector('.topbar');
 var pc=document.getElementById('page-content');
 var mc=document.querySelector('.main-content');
 if(sb)sb.style.display='none';
 if(tb)tb.style.display='none';
 if(pc){pc.style.padding='0';pc.style.maxWidth='none';}
 if(mc){mc.style.marginLeft='0';}
};

Layout.showShell=function(){
 var sb=document.querySelector('.sidebar');
 var tb=document.querySelector('.topbar');
 var pc=document.getElementById('page-content');
 var mc=document.querySelector('.main-content');
 if(sb)sb.style.display='';
 if(tb)tb.style.display='';
 if(pc){pc.style.padding='';pc.style.maxWidth='';}
 if(mc){mc.style.marginLeft='';}
};

})();
