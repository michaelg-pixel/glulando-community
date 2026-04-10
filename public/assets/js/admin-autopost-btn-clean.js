/**
 * admin-autopost-btn-clean.js v1.1
 * v1.1: + remove credit hints from toggle subtitles
 * Removes credit badges and cost hints from buttons/labels
 */
(function(){
function clean(){
  // Remove badge from "Jetzt testen"
  const btn = document.getElementById('ap-test');
  if(btn){ btn.querySelectorAll('span').forEach(s=>s.remove()); if(!btn.textContent.trim().startsWith('Jetzt')) btn.textContent='Jetzt testen'; }
  // Remove "— 1 Credit pro Post" from toggle subtitle
  document.querySelectorAll('.text-sm.text-muted, .tog-bg').forEach(el=>{
    const p = el.closest('div');
    if(!p) return;
    const sub = p.querySelector('.text-sm');
    if(sub && sub.textContent.includes('Credit pro Post')){
      sub.textContent = sub.textContent.replace(/\s*[—\-–]\s*\d+\s*Credits?\s*pro\s*Post/gi,'').trim();
    }
  });
  // Also clean any standalone text nodes mentioning credits in toggle areas
  document.querySelectorAll('[style*="border-bottom"]').forEach(row=>{
    const sub = row.querySelector('.text-sm, [class*="muted"]');
    if(sub && sub.textContent.includes('Credit pro Post')){
      sub.textContent = sub.textContent.replace(/\s*[—\-–]\s*\d+\s*Credits?\s*pro\s*Post/gi,'').trim();
    }
  });
}
const obs = new MutationObserver(()=>{
  if(location.pathname==='/admin/community-autopost') setTimeout(clean,900);
});
obs.observe(document.body,{childList:true,subtree:true});
})();
