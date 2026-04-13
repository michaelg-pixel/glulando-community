/**
 * admin-autopost-nocredit-patch.js v1.0
 * - Entfernt Credit-Banner, Warnungen und Badges aus AutoPost UI
 * - Fixt KI-Experten-Tab Race Condition (expert team l\u00e4dt nach restructure)
 * Flat-Subscription-Modell: Keine Credits f\u00fcr Admins.
 */
(function(){
'use strict';
if(typeof Router==='undefined')return;

var origRoute=null;
var _routes=Router._routes||[];
for(var i=0;i<_routes.length;i++){
 if(_routes[i]&&_routes[i].path==='/admin/community-autopost'){
  origRoute=_routes[i].handler;break;
 }
}

Router.add('/admin/community-autopost',async function(_,el){
 if(origRoute)await origRoute(_,el);
 else return;

 /* 1) Credit-Banner + Warnung entfernen */
 setTimeout(function(){cleanCredits(el);},50);
 setTimeout(function(){cleanCredits(el);},600);
 setTimeout(function(){cleanCredits(el);fixExpertTab(el);},1200);
},{auth:true,admin:true});

function cleanCredits(el){
 /* Credit-Info-Banner (primary-rgb background) */
 el.querySelectorAll('[style*="primary-rgb"]').forEach(function(b){
  if(b.textContent.indexOf('Credit')!==-1||b.textContent.indexOf('Guthaben')!==-1){
   b.remove();
  }
 });
 /* Warnung "Nicht genug Credits" */
 el.querySelectorAll('[style*="rgba(239,68,68"]').forEach(function(w){
  if(w.textContent.indexOf('Credit')!==-1)w.remove();
 });
 /* Credit-Badges aus Buttons entfernen */
 el.querySelectorAll('span').forEach(function(s){
  if(s.style.borderRadius&&(s.textContent.indexOf('Credit')!==-1||s.textContent.indexOf('Kostenlos')!==-1)){
   s.remove();
  }
 });
 /* Button-Labels aufr\u00e4umen */
 var testBtn=el.querySelector('#ap-test');
 if(testBtn&&testBtn.textContent.trim().indexOf('Credit')!==-1){
  testBtn.textContent='Jetzt testen';
  testBtn.style.background='rgba(var(--primary-rgb,26,158,122),.12)';
  testBtn.style.color='var(--primary)';
  testBtn.style.border='1px solid var(--primary)';
 }
 var genBtn=el.querySelector('#ap-generate');
 if(genBtn&&genBtn.innerHTML.indexOf('Credit')!==-1){
  genBtn.textContent='Posts generieren';
 }
 var prevBtn=el.querySelector('#ap-preview');
 if(prevBtn&&prevBtn.innerHTML.indexOf('Credit')!==-1){
  prevBtn.textContent='Vorschau';
 }
 /* Posten-Button in Vorschau-Result */
 var pnBtn=el.querySelector('#ap-pn');
 if(pnBtn&&pnBtn.innerHTML.indexOf('Credit')!==-1){
  pnBtn.textContent='Jetzt posten';
 }
 /* "1 Credit pro Post" Text aus Toggle-Beschreibung */
 el.querySelectorAll('.text-sm.text-muted').forEach(function(m){
  if(m.textContent.indexOf('1 Credit pro Post')!==-1){
   m.textContent=m.textContent.replace(/\s*\u2014\s*1 Credit pro Post/,'');
  }
  if(m.textContent.indexOf('kostet 1 Credit')!==-1){
   m.textContent=m.textContent.replace(/Posten kostet 1 Credit/,'Posten ist kostenlos');
  }
 });
}

/* 2) Expert-Tab Race Condition Fix */
function fixExpertTab(el){
 var panel=document.getElementById('panel-experten');
 if(!panel)return;
 var root=document.getElementById('expert-team-root');
 /* Wenn expert-team-root existiert aber nicht im Panel */
 if(root&&!panel.contains(root)){
  panel.innerHTML='';
  panel.appendChild(root);
  return;
 }
 /* Wenn expert-team-root noch nicht existiert: neu laden */
 if(!root&&typeof window._loadFakeMembers==='function'){
  window._loadFakeMembers(panel);
 }
}
})();
