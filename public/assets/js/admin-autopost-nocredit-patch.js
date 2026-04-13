/**
 * admin-autopost-nocredit-patch.js v1.1
 * - Entfernt Credit-Banner, Warnungen und Badges aus AutoPost UI
 * - Fixt KI-Experten-Tab Race Condition
 * Flat-Subscription: Keine Credits fuer Admins.
 */
(function(){
'use strict';

var cleaned=false;
var expertFixed=false;

function isAutopostPage(){
 return location.pathname==='/admin/community-autopost';
}

function cleanCredits(){
 if(!isAutopostPage())return;
 var el=document.querySelector('.page-content')||document.querySelector('main .content')||document.body;

 /* Credit-Info-Banner entfernen */
 el.querySelectorAll('div').forEach(function(d){
  var s=d.getAttribute('style')||'';
  var t=d.textContent||'';
  if(s.indexOf('primary-rgb')!==-1&&(t.indexOf('1 Credit pro')!==-1||t.indexOf('Guthaben:')!==-1)){
   d.remove();
  }
  if(s.indexOf('rgba(239,68,68')!==-1&&t.indexOf('Credit')!==-1){
   d.remove();
  }
 });

 /* Credit-Badges aus Buttons */
 el.querySelectorAll('span').forEach(function(sp){
  var t=sp.textContent||'';
  var s=sp.getAttribute('style')||'';
  if(s.indexOf('border-radius')!==-1&&(t.indexOf('Credit')!==-1||t.indexOf('Kostenlos')!==-1)){
   sp.remove();
  }
 });

 /* Button-Labels */
 var test=document.getElementById('ap-test');
 if(test){
  test.innerHTML='Jetzt testen';
  test.style.cssText='background:rgba(var(--primary-rgb,26,158,122),.12);color:var(--primary);border:1px solid var(--primary);font-size:13px;padding:6px 14px;border-radius:8px;cursor:pointer;font-weight:600';
  test.disabled=false;
 }
 var gen=document.getElementById('ap-generate');
 if(gen&&gen.innerHTML.indexOf('Credit')!==-1){
  gen.textContent='Posts generieren';
 }
 var prev=document.getElementById('ap-preview');
 if(prev&&prev.innerHTML.indexOf('Credit')!==-1){
  prev.textContent='Vorschau';
 }

 /* Toggle-Beschreibung */
 el.querySelectorAll('.text-sm').forEach(function(m){
  var t=m.textContent||'';
  if(t.indexOf('1 Credit pro Post')!==-1){
   m.textContent=t.replace(/\s*[\u2014\-]\s*1 Credit pro Post/g,'');
  }
  if(t.indexOf('kostet 1 Credit')!==-1){
   m.textContent=t.replace('Posten kostet 1 Credit','Posten ist inklusive');
  }
 });

 cleaned=true;
}

function fixExpertTab(){
 if(!isAutopostPage()||expertFixed)return;
 var panel=document.getElementById('panel-experten');
 if(!panel)return;
 var root=document.getElementById('expert-team-root');

 if(root&&!panel.contains(root)){
  panel.innerHTML='';
  panel.appendChild(root);
  expertFixed=true;
  return;
 }

 if(!root&&panel.children.length===0&&typeof window._loadFakeMembers==='function'){
  window._loadFakeMembers(panel);
  expertFixed=true;
 }
}

/* Mehrfach pruefen, da Seite schrittweise rendert */
function run(){
 if(!isAutopostPage()){cleaned=false;expertFixed=false;return;}
 cleanCredits();
 fixExpertTab();
}

var timers=[200,500,1000,1500,2500];
function scheduleRuns(){
 timers.forEach(function(t){setTimeout(run,t);});
}

/* MutationObserver fuer SPA-Navigation */
var obs=new MutationObserver(function(){
 if(isAutopostPage()){
  cleaned=false;
  expertFixed=false;
  scheduleRuns();
 }
});
obs.observe(document.body,{childList:true,subtree:true});

window.addEventListener('popstate',function(){cleaned=false;expertFixed=false;});
scheduleRuns();
})();
