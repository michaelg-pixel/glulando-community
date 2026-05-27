/**
 * admin-autopost-btn-clean.js v2.0 (27.05.2026)
 * v2.0: FIX Mobile-Bug - auf /admin/community-autopost reagierte das
 *       Burger-Menue / die Navigation auf dem Handy nicht.
 *       Ursache: MutationObserver(document.body,{subtree:true}) rief bei
 *       JEDER DOM-Aenderung (auch beim Oeffnen der Sidebar) clean() und
 *       aenderte dabei textContent -> loeste neue Mutationen aus ->
 *       Endlos-Kaskade ueberlappender clean()-TreeWalks ueber den ganzen
 *       body -> blockierte Touch-Events auf schwacher Mobile-CPU.
 *       Loesung: kein body-subtree-Observer mehr. clean() laeuft nur EINMAL
 *       pro Seiteneintritt via leichtem pathname-Poll, TreeWalker nur ueber
 *       #page-content (nicht ueber Sidebar/Topbar). Credits gibt es in Lite
 *       ohnehin nicht mehr -> clean() meist No-Op, defensiv beibehalten.
 * v1.2: Removes all credit hints from autopost page
 */
(function(){
'use strict';
var AP='/admin/community-autopost';
var _done=false;

function clean(){
 if(location.pathname!==AP)return;
 var btn=document.getElementById('ap-test');
 if(btn)btn.querySelectorAll('span').forEach(function(s){s.remove();});
 var pc=document.getElementById('page-content');
 if(!pc)return;
 var walk=document.createTreeWalker(pc,NodeFilter.SHOW_TEXT);
 var hits=[];
 while(walk.nextNode()){
  if(walk.currentNode.textContent.indexOf('Credit pro Post')!==-1)hits.push(walk.currentNode);
 }
 hits.forEach(function(n){
  n.textContent=n.textContent.replace(/\s*[—\-–]\s*\d+\s*Credits?\s*pro\s*Post/gi,'');
 });
}

setInterval(function(){
 if(location.pathname===AP){
  if(!_done){_done=true;setTimeout(clean,700);}
 }else if(_done){
  _done=false;
 }
},500);

console.log('[AutopostBtnClean] v2.0 - no body observer');
})();
