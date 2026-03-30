/**
 * admin-home-mobile-autopost-hide.js v2.0
 * v2.0: Hide autopost widget on DESKTOP, show on mobile
 * v1.1: Was mobile-hide, now inverted per request
 */
(function(){
if(document.getElementById('ahmah-css'))return;
var s=document.createElement('style');s.id='ahmah-css';
s.textContent=[
'@media(min-width:769px){',
' #ap-home-widget{display:none!important}',
' #ask-autopost{display:none!important}',
'}'
].join('\n');
document.head.appendChild(s);
})();
