/**
 * sidebar-credits-hide.js v2.0
 * Entfernt "Credits" komplett aus Admin-Rail, Sidebar + SuperAdmin (Abo-Modell)
 */
(function(){
'use strict';

/* CSS: alle Credits-Links ausblenden */
var css = document.createElement('style');
css.id = 'sidebar-no-credits-css';
css.textContent = [
 'a[href="/admin/credits"]{display:none!important}',
 'a[href="/credits"]{display:none!important}',
 'a[href="/superadmin/credits"]{display:none!important}',
 '.ar-btn[data-path="/admin/credits"]{display:none!important}',
 '.ar-btn[data-path="/superadmin/credits"]{display:none!important}'
].join('\n');
document.head.appendChild(css);

/* MutationObserver: Credits-Elemente entfernen */
var obs = new MutationObserver(function(){
 document.querySelectorAll([
  'a[href="/admin/credits"]',
  'a[href="/credits"]',
  'a[href="/superadmin/credits"]',
  '.ar-btn[data-path="/admin/credits"]',
  '.ar-btn[data-path="/superadmin/credits"]'
 ].join(',')).forEach(function(el){ el.remove(); });
});
obs.observe(document.body, {childList:true, subtree:true});

})();
