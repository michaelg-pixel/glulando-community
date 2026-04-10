/**
 * admin-autopost-btn-clean.js v1.2
 * Removes all credit hints from autopost page
 */
(function(){
function clean(){
  if(location.pathname!=='/admin/community-autopost') return;
  // Find all text nodes containing "Credit pro Post" and strip that part
  const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  while(walk.nextNode()){
    const n = walk.currentNode;
    if(n.textContent.includes('Credit pro Post')){
      n.textContent = n.textContent.replace(/\s*[—\-–]\s*\d+\s*Credits?\s*pro\s*Post/gi,'');
    }
  }
  // Remove badge span from "Jetzt testen"
  const btn = document.getElementById('ap-test');
  if(btn) btn.querySelectorAll('span').forEach(s=>s.remove());
}
const obs = new MutationObserver(()=>{
  if(location.pathname==='/admin/community-autopost') setTimeout(clean,1000);
});
obs.observe(document.body,{childList:true,subtree:true});
})();
