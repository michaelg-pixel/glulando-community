/**
 * sidebar-credits-hide.js v1.0
 * Entfernt "Credits" Menuepunkt aus Rail + Mobile Sidebar (Abo-Modell)
 */
(function(){
'use strict';

/* CSS: Credits-Link in Sidebar ausblenden */
var css = document.createElement('style');
css.id = 'sidebar-no-credits-css';
css.textContent = [
 'a[href="/admin/credits"]{display:none!important}',
 'a[href="/credits"]{display:none!important}',
 '.ar-btn[data-path="/admin/credits"]{display:none!important}'
].join('\n');
document.head.appendChild(css);

/* Rail: Credits-Button entfernen */
var obs = new MutationObserver(function(){
 var btn = document.querySelector('.ar-btn[data-path="/admin/credits"]');
 if(btn) btn.remove();
 /* Sidebar-Link */
 document.querySelectorAll('a[href="/admin/credits"],a[href="/credits"]').forEach(function(a){
  a.remove();
 });
});
obs.observe(document.body, {childList:true, subtree:true});

})();
