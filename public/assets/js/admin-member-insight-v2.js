/**
 * admin-member-insight-v2.js v1.2
 * v1.2: auto_actions from behavioral_notifications_sent (unified engagement system)
 * v1.1: auto_actions timeline
 * Unified member insight modal
 */
(function(){
var CSS_ID='miv2-css';
function injectCSS(){
if(document.getElementById(CSS_ID))return;
var s=document.createElement('style');s.id=CSS_ID;
s.textContent=`
#miv2-overlay{position:fixed;inset:0;z-index:10000;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.6);padding:12px;animation:miv2-fade .2s}
@keyframes miv2-fade{from{opacity:0}to{opacity:1}}
#miv2-box{width:100%;max-width:640px;max-height:90vh;overflow-y:auto;border-radius:16px;scrollbar-width:thin}
.dark #miv2-box{background:#111318;border:1px solid rgba(255,255,255,.1);color:#e8ecf1}
body:not(.dark) #miv2-box{background:#fff;border:1px solid #e2e8f0;color:#1e293b;box-shadow:0 20px 50px rgba(0,0,0,.18)}
.miv2-head{padding:20px 20px 16px;display:flex;justify-content:space-between;align-items:flex-start;position:sticky;top:0;z-index:2;border-radius:16px 16px 0 0}
.dark .miv2-head{background:#111318;border-bottom:1px solid rgba(255,255,255,.08)}
body:not(.dark) .miv2-head{background:#fff;border-bottom:1px solid #f1f5f9}
.miv2-name{font-size:18px;font-weight:700;margin:0}.dark .miv2-name{color:#f8fafc}
.miv2-email{font-size:12px;margin:2px 0 0}.dark .miv2-email{color:#94a3b8}body:not(.dark) .miv2-email{color:#64748b}
.miv2-badge{display:inline-block;padding:3px 10px;border-radius:10px;font-size:11px;font-weight:700}
.miv2-badge-green{background:rgba(34,197,94,.15);color:#22c55e}
.miv2-badge-yellow{background:rgba(234,179,8,.15);color:#eab308}
.miv2-badge-red{background:rgba(239,68,68,.15);color:#f87171}
.miv2-close{background:none;border:none;font-size:20px;cursor:pointer;padding:4px 8px;border-radius:6px;line-height:1}
.dark .miv2-close{color:#64748b}.dark .miv2-close:hover{color:#e2e8f0;background:rgba(255,255,255,.08)}
body:not(.dark) .miv2-close{color:#94a3b8}body:not(.dark) .miv2-close:hover{color:#1e293b;background:#f1f5f9}
.miv2-body{padding:16px 20px 24px}
.miv2-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:18px}
.miv2-stat{border-radius:10px;padding:10px;text-align:center}
.dark .miv2-stat{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.08)}
body:not(.dark) .miv2-stat{background:#f8fafc;border:1px solid #e2e8f0}
.miv2-stat-val{font-size:22px;font-weight:700;line-height:1}.dark .miv2-stat-val{color:#f8fafc}
.miv2-stat-lbl{font-size:10px;text-transform:uppercase;letter-spacing:.5px;margin-top:4px}.dark .miv2-stat-lbl{color:#94a3b8}body:not(.dark) .miv2-stat-lbl{color:#64748b}
.miv2-sec{margin-bottom:16px}
.miv2-sec-title{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.7px;margin:0 0 8px}.dark .miv2-sec-title{color:#94a3b8}body:not(.dark) .miv2-sec-title{color:#64748b}
.miv2-bars{display:flex;align-items:flex-end;gap:6px;height:52px}
.miv2-bar-col{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px}
.miv2-bar{width:100%;border-radius:4px 4px 0 0;min-height:3px;transition:height .4s}
.miv2-bar-lbl{font-size:9px}.dark .miv2-bar-lbl{color:#64748b}body:not(.dark) .miv2-bar-lbl{color:#94a3b8}
.miv2-course{margin-bottom:8px}
.miv2-course-row{display:flex;justify-content:space-between;font-size:13px;margin-bottom:3px}.dark .miv2-course-row{color:#e2e8f0}
.miv2-prog-bg{height:7px;border-radius:4px;overflow:hidden}.dark .miv2-prog-bg{background:rgba(255,255,255,.08)}body:not(.dark) .miv2-prog-bg{background:#e2e8f0}
.miv2-prog-fill{height:100%;border-radius:4px;transition:width .5s}
.miv2-ai{border-radius:12px;padding:14px 16px;margin-bottom:12px}
.dark .miv2-ai{background:rgba(99,102,241,.08);border:1px solid rgba(99,102,241,.18)}
body:not(.dark) .miv2-ai{background:#eff6ff;border:1px solid #bfdbfe}
.miv2-ai p{margin:0;font-size:13px;line-height:1.6}.dark .miv2-ai p{color:#cbd5e1}
.miv2-ai-heading{font-size:13px;font-weight:700;margin:0 0 6px}.dark .miv2-ai-heading{color:#e8ecf1}
.miv2-list{list-style:none;padding:0;margin:6px 0 0}
.miv2-list li{font-size:13px;line-height:1.6;padding:2px 0;display:flex;gap:6px}.dark .miv2-list li{color:#cbd5e1}
.miv2-list li::before{flex-shrink:0}
.miv2-list-green li::before{content:"\\2713";color:#22c55e;font-weight:700}
.miv2-list-red li::before{content:"\\26A0";color:#f87171}
.miv2-actions{display:flex;flex-wrap:wrap;gap:6px;padding-top:12px;border-top:1px solid rgba(128,128,128,.15)}
.miv2-btn{display:inline-flex;align-items:center;gap:5px;padding:8px 14px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;border:none;transition:all .15s}
.dark .miv2-btn{background:rgba(255,255,255,.08);color:#e2e8f0;border:1px solid rgba(255,255,255,.1)}
body:not(.dark) .miv2-btn{background:#f1f5f9;color:#475569;border:1px solid #e2e8f0}
.miv2-btn:hover{transform:translateY(-1px);opacity:.88}
.miv2-btn-primary{background:linear-gradient(135deg,#6366f1,#8b5cf6)!important;color:#fff!important;border:none!important}
.miv2-push-preview{border-radius:10px;padding:12px 14px;margin-top:10px}
.dark .miv2-push-preview{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1)}
body:not(.dark) .miv2-push-preview{background:#f8fafc;border:1px solid #e2e8f0}
.miv2-push-input{width:100%;padding:7px 10px;border-radius:6px;font-size:13px;box-sizing:border-box;outline:none;margin-top:4px}
.dark .miv2-push-input{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);color:#e2e8f0}
body:not(.dark) .miv2-push-input{background:#fff;border:1px solid #e2e8f0;color:#1e293b}
.miv2-push-input:focus{border-color:#6366f1}
.miv2-push-lbl{font-size:10px;font-weight:600;text-transform:uppercase;margin-top:8px}.dark .miv2-push-lbl{color:#94a3b8}
.miv2-skel{border-radius:8px;animation:miv2-pulse 1.2s infinite}
.dark .miv2-skel{background:rgba(255,255,255,.06)}body:not(.dark) .miv2-skel{background:#f1f5f9}
@keyframes miv2-pulse{0%,100%{opacity:1}50%{opacity:.4}}
.miv2-empty{font-size:13px}.dark .miv2-empty{color:#64748b}body:not(.dark) .miv2-empty{color:#94a3b8}
.miv2-auto-item{display:flex;gap:10px;padding:8px 0;font-size:12px;border-bottom:1px solid rgba(128,128,128,.1)}
.miv2-auto-item:last-child{border-bottom:none}
.miv2-auto-icon{width:28px;height:28px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0}
.dark .miv2-auto-icon{background:rgba(99,102,241,.12)}body:not(.dark) .miv2-auto-icon{background:rgba(99,102,241,.08)}
.miv2-auto-title{font-weight:600;font-size:12px}.dark .miv2-auto-title{color:#e2e8f0}
.miv2-auto-reason{font-size:11px;margin-top:1px}.dark .miv2-auto-reason{color:#64748b}body:not(.dark) .miv2-auto-reason{color:#94a3b8}
.miv2-auto-channel{font-size:9px;padding:1px 5px;border-radius:4px;font-weight:600;margin-left:4px}
.dark .miv2-auto-channel{background:rgba(255,255,255,.08);color:#94a3b8}body:not(.dark) .miv2-auto-channel{background:#f1f5f9;color:#64748b}
.miv2-auto-date{font-size:10px;margin-left:auto;white-space:nowrap;align-self:center}.dark .miv2-auto-date{color:#475569}body:not(.dark) .miv2-auto-date{color:#94a3b8}
@media(max-width:520px){.miv2-stats{grid-template-columns:repeat(2,1fr)}.miv2-stat-val{font-size:18px}.miv2-bars{height:40px}}
`;
document.head.appendChild(s);
}

function esc(s){return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;')}
function daysSince(d){return d?Math.floor((Date.now()-new Date(d))/864e5):999}
function fmtDate(d){if(!d)return '';try{var dt=new Date(d);return dt.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit'})}catch(e){return ''}}

function injectBtns(root){
(root||document).querySelectorAll('.member-detail-btn:not([data-miv2])').forEach(function(btn){
btn.dataset.miv2='1';var id=btn.dataset.id;if(!id)return;
var b=document.createElement('button');
b.className='mi-insight-btn';b.title='Mitglieder-Analyse';b.innerHTML='&#128202;';b.dataset.insightId=id;
b.style.cssText='background:none;border:none;cursor:pointer;font-size:16px;padding:4px 6px;border-radius:6px;line-height:1;transition:background .15s';
btn.parentNode.insertBefore(b,btn.nextSibling);
});
}
new MutationObserver(function(){
if(location.pathname==='/admin/members')injectBtns();
}).observe(document.body,{childList:true,subtree:true});

document.addEventListener('click',function(e){
var b=e.target.closest('[data-insight-id]')||e.target.closest('.mi-insight-btn');
if(b&&b.dataset.insightId)openInsight(b.dataset.insightId);
});

async function openInsight(mid){
document.getElementById('miv2-overlay')?.remove();
injectCSS();
var ov=document.createElement('div');ov.id='miv2-overlay';
ov.innerHTML='<div id="miv2-box"><div class="miv2-head"><div><div class="miv2-skel" style="height:18px;width:160px"></div></div><button class="miv2-close">&#10005;</button></div><div class="miv2-body"><div class="miv2-skel" style="height:220px"></div></div></div>';
document.body.appendChild(ov);
ov.querySelector('.miv2-close').onclick=function(){ov.remove()};
ov.onclick=function(e){if(e.target===ov)ov.remove()};
document.addEventListener('keydown',function onEsc(e){if(e.key==='Escape'){ov.remove();document.removeEventListener('keydown',onEsc)}});
var d;
try{d=await API.get('/admin/members/'+mid+'/insight')}catch(e){
ov.querySelector('.miv2-body').innerHTML='<p style="color:#f87171;padding:12px 0">Fehler beim Laden der Analyse.</p>';return}
if(!d){ov.querySelector('.miv2-body').innerHTML='<p class="miv2-empty">Keine Daten vorhanden.</p>';return}
render(d,ov,mid);
}

function render(d,ov,mid){
var m=d.member,beh=d.behavior,ai=d.analysis||{},auto=d.auto_actions||[];
var t=beh.totals||{},name=m.first_name||m.name||m.email;
var ds=daysSince(m.last_login_at);
var score=Math.min(100,Math.min((t.total_posts||0)*5,30)+Math.min((t.total_chats||0)*2,20)+Math.min((t.total_comments||0)*3,15)+Math.min((t.webinars||0)*10,20)+Math.min((beh.videos_14d||0)*3,15));
var bc=score>=70?'green':score>=35?'yellow':'red';
var bl=score>=70?'Aktiv':score>=35?'Moderat':'Inaktiv';
ov.querySelector('.miv2-head').innerHTML='<div><h3 class="miv2-name">'+esc(name)+'</h3><p class="miv2-email">'+esc(m.email)+'</p></div><div style="display:flex;align-items:center;gap:8px"><span class="miv2-badge miv2-badge-'+bc+'">'+bl+'</span><button class="miv2-close">&#10005;</button></div>';
ov.querySelector('.miv2-close').onclick=function(){ov.remove()};
var body=ov.querySelector('.miv2-body');
body.innerHTML=renderStats(score,t,ds)+renderChart(beh.act_weekly||[])+renderCourses(beh.courses||[])+renderAI(ai)+renderAutoActions(auto)+renderActions(ai,mid,name);
bindActions(body,mid,name,ov);
}

function renderStats(score,t,ds){return '<div class="miv2-stats">'+stat(score+'%','Engagement')+stat((t.total_posts||0)+(t.total_comments||0),'Posts/Komm.')+stat(t.total_chats||0,'KI-Chats')+stat(ds<999?ds+'d':'\u2013','Letzter Login')+'</div>'}
function stat(v,l){return '<div class="miv2-stat"><div class="miv2-stat-val">'+esc(v)+'</div><div class="miv2-stat-lbl">'+esc(l)+'</div></div>'}

function renderChart(w){
if(!w.length)return '<div class="miv2-sec"><p class="miv2-sec-title">Aktivit&auml;t (4 Wochen)</p><p class="miv2-empty">Noch keine Daten.</p></div>';
var max=1;var weeks=[0,0,0,0];
w.forEach(function(r){var i=3-parseInt(r.week_ago||0);if(i>=0&&i<4){weeks[i]=(parseInt(r.posts)||0)+(parseInt(r.chats)||0)+(parseInt(r.comments)||0);if(weeks[i]>max)max=weeks[i]}});
var labels=['W-3','W-2','W-1','Aktuell'];
var bars=weeks.map(function(v,i){var h=Math.round(v/max*44)+4;return '<div class="miv2-bar-col"><div class="miv2-bar" style="height:'+h+'px;background:'+(i===3?'#6366f1':'rgba(99,102,241,.3)')+'"></div><div class="miv2-bar-lbl">'+labels[i]+'</div></div>'}).join('');
return '<div class="miv2-sec"><p class="miv2-sec-title">Aktivit&auml;t (4 Wochen)</p><div class="miv2-bars">'+bars+'</div></div>';
}

function renderCourses(courses){
if(!courses.length)return '<div class="miv2-sec"><p class="miv2-sec-title">Kurs-Fortschritt</p><p class="miv2-empty">Keine Einschreibungen.</p></div>';
var h=courses.slice(0,5).map(function(c){var p=Math.min(100,parseInt(c.progress_percent)||0);var col=c.completed?'#22c55e':p>50?'#6366f1':'#f97316';
return '<div class="miv2-course"><div class="miv2-course-row"><span>'+esc(c.title)+'</span><span style="font-weight:600">'+p+'%'+(c.completed?' &#10003;':'')+'</span></div><div class="miv2-prog-bg"><div class="miv2-prog-fill" style="width:'+p+'%;background:'+col+'"></div></div></div>'}).join('');
return '<div class="miv2-sec"><p class="miv2-sec-title">Kurs-Fortschritt</p>'+h+'</div>';
}

function renderAI(ai){
if(!ai||!ai.profile)return '';
var str=(ai.strengths||[]).map(function(s){return '<li>'+esc(s)+'</li>'}).join('');
var ris=(ai.risks||[]).map(function(s){return '<li>'+esc(s)+'</li>'}).join('');
return '<div class="miv2-sec"><p class="miv2-sec-title">KI-Einsch&auml;tzung</p><div class="miv2-ai"><p class="miv2-ai-heading">&#129302; Profil</p><p>'+esc(ai.profile)+'</p></div>'+(str?'<p class="miv2-ai-heading" style="color:#22c55e;margin:10px 0 2px">St&auml;rken</p><ul class="miv2-list miv2-list-green">'+str+'</ul>':'')+(ris?'<p class="miv2-ai-heading" style="color:#f87171;margin:10px 0 2px">Risiken</p><ul class="miv2-list miv2-list-red">'+ris+'</ul>':'')+'</div>';
}

function renderAutoActions(auto){
if(!auto||!auto.length)return '';
var catIcons={onboarding:'\uD83D\uDC4B',retention:'\uD83D\uDD04',inactivity:'\uD83D\uDCA4',course:'\uD83D\uDCDA',community:'\uD83D\uDCAC',credits:'\uD83D\uDCB0',positive:'\u2B50',referral:'\uD83E\uDD1D'};
var catLabels={onboarding:'Willkommen',retention:'Retention',inactivity:'Inaktivit&auml;t',course:'Kurs',community:'Community',credits:'Credits',positive:'Lob',referral:'Empfehlung'};
var chLabels={push:'\uD83D\uDD14',chat:'\uD83D\uDCAC',email:'\u2709\uFE0F'};
var items=auto.map(function(a){
var cat=a.category||'retention';
return '<div class="miv2-auto-item"><div class="miv2-auto-icon">'+(catIcons[cat]||'\uD83D\uDCE8')+'</div>'+
'<div style="flex:1;min-width:0"><div class="miv2-auto-title">'+esc(a.title)+'<span class="miv2-auto-channel">'+(chLabels[a.action_type]||'')+' '+(a.action_type||'')+'</span></div>'+
'<div class="miv2-auto-reason">'+esc(a.body)+'</div></div>'+
'<div class="miv2-auto-date">'+fmtDate(a.created_at)+'</div></div>';
}).join('');
return '<div class="miv2-sec"><p class="miv2-sec-title">&#9889; Automatische Aktionen</p>'+items+'</div>';
}

function renderActions(ai,mid,name){
var acts=(ai.actions||[]).slice(0,3);
var btns=acts.map(function(a,i){return '<button class="miv2-btn'+(i===0?' miv2-btn-primary':'')+'" data-act="'+esc(a)+'">'+esc(a)+'</button>'}).join('');
return '<div class="miv2-actions" id="miv2-acts">'+btns+'<button class="miv2-btn" data-act="__push">&#128276; Push senden</button><button class="miv2-btn" data-act="__mail">&#9993; E-Mail</button><button class="miv2-btn" data-act="__login">&#128273; Als Member einloggen</button></div>';
}

function bindActions(body,mid,name,ov){
body.querySelectorAll('.miv2-btn').forEach(function(btn){btn.addEventListener('click',function(){
var a=btn.dataset.act;
if(a==='__push')startPush(mid,body);
else if(a==='__mail'){var subj=prompt('Betreff?','Hallo '+name+'!');if(!subj)return;var msg=prompt('Nachricht?');if(!msg)return;API.post('/admin/members/'+mid+'/mail',{subject:subj,message:msg}).then(function(){Toast.success('E-Mail gesendet!')}).catch(function(){Toast.error('Fehler beim Senden.')})}
else if(a==='__login'){API.post('/admin/members/'+mid+'/login-as').then(function(r){if(r?.token)window.open(r.url+'?imp_token='+encodeURIComponent(r.token),'_blank')}).catch(function(){Toast.error('Login fehlgeschlagen.')})}
else Toast.info(a+' \u2014 wird umgesetzt.');
})});
}

async function startPush(mid,body){
if(document.getElementById('miv2-push'))return;
var wrap=document.createElement('div');wrap.id='miv2-push';wrap.className='miv2-push-preview';
wrap.innerHTML='<p style="font-size:12px;font-weight:600;margin:0">&#9889; KI generiert Vorschlag...</p>';
document.getElementById('miv2-acts').after(wrap);
var s;try{s=await API.post('/admin/members/'+mid+'/ai-push',{send:false})}catch(e){wrap.innerHTML='<p style="color:#f87171;font-size:12px;margin:0">Fehler bei KI-Generierung.</p>';return}
wrap.innerHTML='<p class="miv2-push-lbl">Titel</p><input class="miv2-push-input" id="miv2-pt" maxlength="50" value="'+esc(s.title||'')+'"><p class="miv2-push-lbl">Nachricht</p><input class="miv2-push-input" id="miv2-pb" maxlength="100" value="'+esc(s.body||'')+'"><div style="display:flex;gap:8px;margin-top:10px"><button class="miv2-btn miv2-btn-primary" id="miv2-ps" style="flex:1">&#128640; Senden</button><button class="miv2-btn" id="miv2-pc">Abbrechen</button></div>';
document.getElementById('miv2-pc').onclick=function(){wrap.remove()};
document.getElementById('miv2-ps').onclick=async function(){
var ti=(document.getElementById('miv2-pt').value||'').trim(),bo=(document.getElementById('miv2-pb').value||'').trim();
if(!ti||!bo){Toast.error('Titel und Text erforderlich.');return}
this.disabled=true;this.textContent='Sende...';
try{await API.post('/admin/members/'+mid+'/ai-push',{send:true,title:ti,body:bo,url:s.url||'/community'});wrap.innerHTML='<p style="color:#22c55e;font-weight:600;font-size:13px;margin:0;text-align:center;padding:8px 0">&#10003; Push erfolgreich gesendet!</p>';Toast.success('Push gesendet!')}catch(e){Toast.error('Fehler. Hat das Mitglied Push aktiviert?');this.disabled=false;this.innerHTML='&#128640; Senden'}};
}

window.openMemberInsight=openInsight;
})();
