/**
 * admin-autopost-btn-clean.js v1.0
 * Removes credit badge from "Jetzt testen" button
 */
(function(){
function clean(){
  const btn = document.getElementById('ap-test');
  if(!btn) return;
  // Remove the credit badge span, keep only text
  const spans = btn.querySelectorAll('span');
  spans.forEach(s => s.remove());
  if(!btn.textContent.trim().startsWith('Jetzt')) btn.textContent = 'Jetzt testen';
}
const obs = new MutationObserver(()=>{
  if(location.pathname==='/admin/community-autopost') setTimeout(clean,900);
});
obs.observe(document.body,{childList:true,subtree:true});
})();
