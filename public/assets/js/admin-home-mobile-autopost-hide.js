/**
 * admin-home-mobile-autopost-hide.js v2.2
 * v2.2: Hide #ask-autopost (BELOW chat) on ALL viewports — keep only #ap-home-widget (ABOVE chat)
 * v2.1: Only hide #ask-autopost on desktop
 */
(function(){
if(document.getElementById('ahmah-css'))return;
var s=document.createElement('style');s.id='ahmah-css';
s.textContent='#ask-autopost{display:none!important}';
document.head.appendChild(s);
})();
