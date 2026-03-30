/**
 * admin-home-mobile-autopost-hide.js v2.1
 * v2.1: Only hide #ask-autopost (BELOW chat) on desktop, keep #ap-home-widget (ABOVE chat) visible
 */
(function(){
if(document.getElementById('ahmah-css'))return;
var s=document.createElement('style');s.id='ahmah-css';
s.textContent='@media(min-width:769px){#ask-autopost{display:none!important}}';
document.head.appendChild(s);
})();
