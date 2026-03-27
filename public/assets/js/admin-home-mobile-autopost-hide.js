/**
 * admin-home-mobile-autopost-hide.js v1.1
 * v1.1: Only hide injected widget above chat, keep #ask-autopost below chat
 * Hides #ap-home-widget on mobile, gives chat more height.
 */
(function(){
if(document.getElementById('ahmah-css'))return;
var s=document.createElement('style');s.id='ahmah-css';
s.textContent=[
'@media(max-width:768px){',
' #ap-home-widget{display:none!important}',
' #ah-msgs{max-height:420px!important;min-height:280px!important}',
'}'
].join('\n');
document.head.appendChild(s);
})();
