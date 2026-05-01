/**
 * glulando — Admin Home Mobile Fix v4.1
 * v4.1: Konflikt-Cleanup — .ah-bub / .ah-act / .ah-action-chip Regeln
 *       entfernt (kommen jetzt aus admin-home-mobile-patch.js v2.8).
 *       :has() Fallback-Regeln entfernt (browser-incompat). Behalten:
 *       Stats, Box-Headers, Quick-Action-Buttons, Credits, Health-Bar,
 *       Chips, Skeleton, Safe-Area-Android.
 * v4.0: Schriftgroessen erhoeht
 */
(function(){
if(window.innerWidth > 768) return;
if(document.getElementById('ahm-fix3-css')) return;

var s = document.createElement('style');
s.id = 'ahm-fix3-css';
s.textContent = [
'@media(max-width:768px){',

/* === Agent Name / Title groesser === */
'  #ah-title{font-size:16px!important}',
'  #ah-bar{padding:12px 14px!important}',
'  #ah-bar div[style*="font-size:11px"]{font-size:13px!important}',

/* === Stats groesser === */
'  .ask-sv{font-size:20px!important}',
'  .ask-sl{font-size:12px!important}',
'  .ask-ss{font-size:11px!important}',
'  .ask-sb{padding:12px 10px!important}',

/* === Box Headers groesser === */
'  .ask-bh{font-size:15px!important;padding:12px 14px!important}',
'  .ask-bp{padding:12px 14px!important;font-size:14px!important}',
'  .ask-pill{font-size:11px!important}',

/* === Quick Action Buttons groesser === */
'  .ask-qab{font-size:14px!important;padding:10px!important}',

/* === Credit Box groesser === */
'  .ask-cr-label{font-size:12px!important}',
'  .ask-cr-val{font-size:32px!important}',
'  .ask-cr-sub{font-size:13px!important}',
'  .ask-cr-btn{font-size:14px!important;padding:10px!important}',

/* === Community List groesser === */
'  .ask-com div[style*="font-size:13px"]{font-size:15px!important}',
'  .ask-com div[style*="font-size:11px"]{font-size:13px!important}',

/* === Health Bar Text === */
'  #ask-hv{font-size:18px!important}',

/* === Action-Chips volle Breite (mobile-patch.js bestimmt font-size) === */
'  .ah-actions{flex-direction:column!important;gap:8px!important;width:100%!important}',
'  .ah-action-chips,.ba-action-chips{flex-direction:column!important;gap:8px!important;width:100%!important}',

/* === Nachrichten-Bereich === */
'  .ah-dot{flex-shrink:0!important}',

/* === Bottom Bar Safe-Area Android === */
'  #ah-bottom{padding-bottom:max(10px, env(safe-area-inset-bottom, 10px))!important}',

/* === Skeleton Fix === */
'  .ah-skel{margin:5px 0!important;height:16px!important}',

/* === KI-Home Header kompakter === */
'  #ah-bar{min-height:auto!important}',

/* === AutoPost Box === */
'  #ask-autopost .ask-bp div[style*="font-size:13px"]{font-size:14px!important}',

'}',

/* === Extra kleine Phones === */
'@media(max-width:380px){',
'  .ask-sv{font-size:18px!important}',
'  #ah-input{font-size:14px!important;padding:9px 12px!important}',
'}'
].join('\n');

document.head.appendChild(s);

/* v4.1: ensureInputRow entfernt — wird zuverlaessig von admin-home-mobile-patch.js v2.8 erledigt */

})();
