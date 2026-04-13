/**
 * admin-autopost-nocredit-patch.js v2.0
 * - Entfernt Credit-Banner, Warnungen, Badges komplett
 * - Patcht onclick-Handler: keine canAfford-Pruefung mehr
 * - Fixt KI-Experten-Tab: laedt nach Restructure erneut
 * Flat-Subscription: Keine Credits fuer Admins.
 */
(function(){
'use strict';

var patched = false;

function isAP(){ return location.pathname==='/admin/community-autopost'; }

/* ---- 1) Credit-UI entfernen ---- */
function cleanUI(){
 if(!isAP()) return;
 var el = document.querySelector('.page-content') || document.querySelector('main .content') || document.body;

 /* Credit-Info-Banner (primary-rgb background) */
 el.querySelectorAll('div').forEach(function(d){
  var s = d.getAttribute('style')||'';
  var t = d.textContent||'';
  if(s.indexOf('primary-rgb')!==-1 && (t.indexOf('1 Credit pro')!==-1 || t.indexOf('Guthaben:')!==-1)) d.remove();
  if(s.indexOf('rgba(239,68,68')!==-1 && t.indexOf('Credit')!==-1) d.remove();
 });

 /* Credit-Badges aus allen Buttons */
 ['ap-test','ap-generate','ap-preview'].forEach(function(id){
  var btn = document.getElementById(id);
  if(!btn) return;
  btn.querySelectorAll('span').forEach(function(sp){
   if((sp.textContent||'').indexOf('Credit')!==-1 || (sp.textContent||'').indexOf('Kostenlos')!==-1) sp.remove();
  });
 });

 /* Toggle-Beschreibungen */
 el.querySelectorAll('.text-sm').forEach(function(m){
  var t = m.textContent||'';
  if(t.indexOf('1 Credit pro Post')!==-1) m.textContent = t.replace(/\s*[\u2014\u2013\-]\s*1 Credit pro Post/g,'');
  if(t.indexOf('kostet 1 Credit')!==-1) m.textContent = t.replace('Posten kostet 1 Credit','Posten ist inklusive');
 });

 /* Vorschau-Bereich Credit-Hinweis */
 el.querySelectorAll('.text-sm.text-muted').forEach(function(m){
  var t = m.textContent||'';
  if(t.indexOf('Vorschau ist kostenlos')!==-1) m.textContent = '';
  if(t.indexOf('Credits verwendet')!==-1 || t.indexOf('Credits verbleibend')!==-1){
   m.textContent = t.replace(/\d+\s*Credits?\s*(verwendet|verbleibend)/g,'').replace(/[·\u00b7]\s*Verbleibend:\s*\d+/g,'').trim();
  }
 });
}

/* ---- 2) Click-Handler patchen (canAfford bypass) ---- */
function patchHandlers(){
 if(!isAP() || patched) return;

 var testBtn = document.getElementById('ap-test');
 var genBtn  = document.getElementById('ap-generate');

 if(!testBtn || !genBtn) return;
 patched = true;

 /* Test-Button: einfach posten ohne Credit-Check */
 testBtn.onclick = async function(){
  var btn = this;
  btn.disabled = true; btn.textContent = 'KI denkt...';
  try {
   var r = await API.post('/admin/community-autopost/test-now');
   if(r && r.content){
    Toast.success('Gepostet!');
    var b = document.getElementById('ap-result');
    if(b){
     b.style.display = 'block';
     var title = document.getElementById('ap-result-title');
     var body  = document.getElementById('ap-result-body');
     if(title) title.textContent = 'Gepostet';
     if(body) body.innerHTML = '<div style="white-space:pre-wrap;line-height:1.6;padding:12px;background:rgba(34,197,94,.08);border-radius:8px;font-size:14px">' + H.esc(r.content) + '</div>';
     b.scrollIntoView({behavior:'smooth'});
    }
   }
  } catch(e){ Toast.error(e.message||'Fehler'); }
  btn.disabled = false; btn.textContent = 'Jetzt testen';
 };

 /* Generate-Button: ohne Credit-Check */
 genBtn.onclick = async function(){
  var freqEl = document.getElementById('ap-freq');
  var n = freqEl ? parseInt(freqEl.value)||3 : 3;
  if(!confirm(n + ' Posts generieren?')) return;
  var btn = this;
  btn.disabled = true; btn.textContent = 'KI generiert...';
  try {
   var r = await API.post('/admin/community-autopost/generate',{count:n});
   if(r && r.posts && r.posts.length){
    Toast.success(r.count + ' Posts geplant!');
    var b = document.getElementById('ap-result');
    if(b){
     b.style.display = 'block';
     var title = document.getElementById('ap-result-title');
     var body  = document.getElementById('ap-result-body');
     if(title) title.textContent = r.count + ' Posts geplant';
     if(body) body.innerHTML = r.posts.map(function(p){
      return '<div style="padding:8px 12px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;gap:8px"><div style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:13px">' + H.esc(p.content) + '</div><div class="text-sm text-muted" style="flex-shrink:0">' + H.esc((p.scheduled_at||'').substring(0,16)) + '</div></div>';
     }).join('');
     b.scrollIntoView({behavior:'smooth'});
    }
   }
  } catch(e){ Toast.error(e.message||'Fehler'); }
  btn.disabled = false; btn.textContent = 'Posts generieren';
 };

 /* Test-Button Styling */
 testBtn.style.cssText = 'background:rgba(var(--primary-rgb,26,158,122),.12);color:var(--primary);border:1px solid var(--primary);font-size:13px;padding:6px 14px;border-radius:8px;cursor:pointer;font-weight:600';
 testBtn.disabled = false;
 testBtn.textContent = 'Jetzt testen';
 genBtn.textContent = 'Posts generieren';
}

/* ---- 3) KI-Experten Tab fixen ---- */
function fixExperts(){
 if(!isAP()) return;
 var panel = document.getElementById('panel-experten');
 if(!panel) return;
 var root = document.getElementById('expert-team-root');

 /* Wenn root existiert aber nicht im Panel -> verschieben */
 if(root && !panel.contains(root)){
  panel.innerHTML = '';
  panel.appendChild(root);
  return;
 }

 /* Wenn kein root und Panel leer -> neu laden */
 if(!root && panel.children.length === 0 && typeof window._loadFakeMembers === 'function'){
  window._loadFakeMembers(panel);
 }
}

/* ---- Scheduling ---- */
function run(){
 if(!isAP()){ patched = false; return; }
 cleanUI();
 patchHandlers();
 fixExperts();
}

var timers = [300,600,1000,1500,2500,4000];
function schedule(){ timers.forEach(function(t){ setTimeout(run, t); }); }

var obs = new MutationObserver(function(){
 if(isAP()){ patched = false; schedule(); }
});
obs.observe(document.body, {childList:true, subtree:true});
window.addEventListener('popstate', function(){ patched = false; });
schedule();

})();
