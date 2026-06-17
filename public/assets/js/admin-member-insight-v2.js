/**
 * admin-member-insight-v2.js v2.4
 * v2.4: Push-Hinweis ehrlich — E-Mail-Nurture (DOI) laeuft unabhaengig vom Push weiter
 * v2.3: Autopilot-Text ehrlich (nur Push) + Warn-State wenn keine Push-Subscription
 * v2.2: FIX — Status-Badge ber\u00fccksichtigt Login-Recency + Score kombiniert
 * v2.1: KI-Autopilot im Fokus
 */
(function(){

const CSS = `
#miv2-ov{position:fixed;inset:0;z-index:10000;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.55);padding:12px;animation:miv2f .2s}
@keyframes miv2f{from{opacity:0}to{opacity:1}}
#miv2-bx{width:100%;max-width:560px;max-height:88vh;overflow-y:auto;border-radius:14px;scrollbar-width:thin}
body:not(.dark) #miv2-bx{background:#fff;border:1px solid #e2e8f0;color:#1e293b;box-shadow:0 16px 48px rgba(0,0,0,.18)}
.dark #miv2-bx{background:#13151b;border:1px solid rgba(255,255,255,.1);color:#e2e8f0}
.miv2-hd{padding:18px 20px 14px;display:flex;justify-content:space-between;align-items:flex-start;position:sticky;top:0;z-index:2;border-radius:14px 14px 0 0}
body:not(.dark) .miv2-hd{background:#fff;border-bottom:1px solid #f1f5f9}
.dark .miv2-hd{background:#13151b;border-bottom:1px solid rgba(255,255,255,.08)}
.miv2-nm{font-size:17px;font-weight:700;margin:0}
.miv2-em{font-size:12px;margin:3px 0 0;opacity:.6}
.miv2-x{background:none;border:none;font-size:20px;cursor:pointer;padding:4px 8px;border-radius:6px;color:inherit;opacity:.5}
.miv2-x:hover{opacity:1;background:rgba(128,128,128,.12)}
.miv2-bd{padding:16px 20px 20px}
.miv2-badge{display:inline-block;padding:3px 10px;border-radius:10px;font-size:11px;font-weight:700}
.miv2-bg{background:rgba(34,197,94,.14);color:#16a34a}
.miv2-by{background:rgba(234,179,8,.14);color:#ca8a04}
.miv2-br{background:rgba(239,68,68,.14);color:#dc2626}
.miv2-bb{background:rgba(59,130,246,.14);color:#2563eb}
.dark .miv2-bg{color:#4ade80}.dark .miv2-by{color:#facc15}.dark .miv2-br{color:#fca5a5}.dark .miv2-bb{color:#93c5fd}
.miv2-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:18px}
.miv2-st{border-radius:10px;padding:10px;text-align:center}
body:not(.dark) .miv2-st{background:#f8fafc;border:1px solid #e2e8f0}
.dark .miv2-st{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.08)}
.miv2-sv{font-size:20px;font-weight:700;line-height:1}
.miv2-sl{font-size:9px;text-transform:uppercase;letter-spacing:.5px;margin-top:4px;opacity:.55}
.miv2-sec{margin-bottom:16px}
.miv2-sh{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.7px;margin:0 0 8px;opacity:.5}
.miv2-ai{border-radius:10px;padding:14px 16px}
body:not(.dark) .miv2-ai{background:#f0f4ff;border:1px solid #bfdbfe}
.dark .miv2-ai{background:rgba(99,102,241,.08);border:1px solid rgba(99,102,241,.18)}
.miv2-ai p{margin:0;font-size:13px;line-height:1.6}
.miv2-ai b{font-size:13px}
.miv2-tags{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}
.miv2-tg{font-size:11px;padding:4px 10px;border-radius:8px;font-weight:600}
body:not(.dark) .miv2-tg-g{background:rgba(34,197,94,.1);color:#16a34a}
body:not(.dark) .miv2-tg-r{background:rgba(239,68,68,.08);color:#dc2626}
.dark .miv2-tg-g{background:rgba(34,197,94,.15);color:#4ade80}
.dark .miv2-tg-r{background:rgba(239,68,68,.12);color:#fca5a5}
.miv2-auto{border-radius:10px;padding:14px 16px}
body:not(.dark) .miv2-auto{background:#f0fdf4;border:1px solid #bbf7d0}
.dark .miv2-auto{background:rgba(34,197,94,.06);border:1px solid rgba(34,197,94,.18)}
.miv2-auto-warn{border-radius:10px;padding:14px 16px}
body:not(.dark) .miv2-auto-warn{background:#eff6ff;border:1px solid #bfdbfe}
.dark .miv2-auto-warn{background:rgba(59,130,246,.07);border:1px solid rgba(59,130,246,.22)}
.miv2-auto-hd{display:flex;align-items:center;gap:8px;margin-bottom:10px}
.miv2-auto-hd b{font-size:13px}
.miv2-auto-hd span{font-size:14px}
.miv2-al{padding:6px 0;border-bottom:1px solid rgba(128,128,128,.1);display:flex;gap:8px;align-items:flex-start;font-size:12px}
.miv2-al:last-child{border-bottom:none}
.miv2-al-icon{width:24px;height:24px;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:12px;flex-shrink:0}
body:not(.dark) .miv2-al-icon{background:rgba(99,102,241,.08)}
.dark .miv2-al-icon{background:rgba(99,102,241,.15)}
.miv2-al-title{font-weight:600;font-size:12px}
.miv2-al-body{font-size:11px;opacity:.6;margin-top:1px}
.miv2-al-date{font-size:10px;opacity:.4;margin-left:auto;white-space:nowrap;align-self:center}
.miv2-manual{text-align:center;padding-top:12px;border-top:1px solid rgba(128,128,128,.1)}
.miv2-manual-link{font-size:12px;color:#6366f1;cursor:pointer;border:none;background:none;text-decoration:underline;opacity:.7}
.miv2-manual-link:hover{opacity:1}
.miv2-manual-btns{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap}
.miv2-mb{flex:1;min-width:80px;padding:8px 12px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;border:none;text-align:center;transition:all .15s}
body:not(.dark) .miv2-mb{background:#f1f5f9;color:#475569;border:1px solid #e2e8f0}
.dark .miv2-mb{background:rgba(255,255,255,.07);color:#e2e8f0;border:1px solid rgba(255,255,255,.1)}
.miv2-mb:hover{transform:translateY(-1px);opacity:.85}
.miv2-mb-p{background:linear-gradient(135deg,#6366f1,#8b5cf6)!important;color:#fff!important;border:none!important}
.miv2-bars{display:flex;align-items:flex-end;gap:6px;height:48px}
.miv2-bc{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px}
.miv2-bar{width:100%;border-radius:3px 3px 0 0;min-height:3px;transition:height .4s}
.miv2-bl{font-size:9px;opacity:.5}
.miv2-crs{margin-bottom:8px}
.miv2-cr{display:flex;justify-content:space-between;font-size:13px;margin-bottom:3px}
.miv2-pb{height:6px;border-radius:3px;overflow:hidden}
body:not(.dark) .miv2-pb{background:#e2e8f0}.dark .miv2-pb{background:rgba(255,255,255,.08)}
.miv2-pf{height:100%;border-radius:3px;transition:width .5s}
.miv2-push-area{border-radius:10px;padding:12px 14px;margin-top:10px}
body:not(.dark) .miv2-push-area{background:#f8fafc;border:1px solid #e2e8f0}
.dark .miv2-push-area{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1)}
.miv2-pi{width:100%;padding:7px 10px;border-radius:6px;font-size:13px;box-sizing:border-box;outline:none;margin-top:4px}
body:not(.dark) .miv2-pi{background:#fff;border:1px solid #e2e8f0;color:#1e293b}
.dark .miv2-pi{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);color:#e2e8f0}
.miv2-pi:focus{border-color:#6366f1}
.miv2-pl{font-size:10px;font-weight:600;text-transform:uppercase;margin-top:8px;opacity:.55}
.miv2-empty{font-size:13px;opacity:.45}
.miv2-skel{border-radius:8px;animation:miv2p 1.2s infinite}
body:not(.dark) .miv2-skel{background:#f1f5f9}.dark .miv2-skel{background:rgba(255,255,255,.06)}
@keyframes miv2p{0%,100%{opacity:1}50%{opacity:.4}}
@media(max-width:520px){.miv2-grid{grid-template-columns:repeat(2,1fr)}.miv2-sv{font-size:17px}.miv2-manual-btns{flex-direction:column}.miv2-mb{min-width:auto}}
`;

function injectCSS(){if(!document.getElementById('miv2-css')){const s=document.createElement('style');s.id='miv2-css';s.textContent=CSS;document.head.appendChild(s)}}
function esc(s){const d=document.createElement('div');d.textContent=s||'';return d.innerHTML}
function daysSince(d){return d?Math.floor((Date.now()-new Date(d))/864e5):999}
function fmtDate(d){if(!d)return '';try{var dt=new Date(d);return dt.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})}catch(e){return ''}}

/** v2.2: Status basiert auf Login + Score kombiniert */
function getStatus(score, ds){
    // Nie eingeloggt
    if(ds>=999) return {c:'r',l:'Nie eingeloggt'};
    // Aktiv: Score hoch ODER kuerzlich eingeloggt mit etwas Aktivitaet
    if(score>=70) return {c:'g',l:'Sehr aktiv'};
    if(score>=35) return {c:'g',l:'Aktiv'};
    // Kuerzlich online aber wenig Engagement
    if(ds<=3) return {c:'b',l:'Online'};
    if(ds<=7) return {c:'y',l:'Wenig aktiv'};
    if(ds<=14) return {c:'y',l:'Abnehmend'};
    // Lange nicht mehr da
    return {c:'r',l:'Inaktiv ('+ds+'d)'};
}

function injectBtns(root){
(root||document).querySelectorAll('.member-detail-btn:not([data-miv2])').forEach(function(btn){
btn.dataset.miv2='1';var id=btn.dataset.id;if(!id)return;
var b=document.createElement('button');
b.className='mi-insight-btn';b.title='KI-Analyse';b.innerHTML='&#128202;';b.dataset.insightId=id;
b.style.cssText='background:none;border:none;cursor:pointer;font-size:16px;padding:4px 6px;border-radius:6px;line-height:1;transition:background .15s';
btn.parentNode.insertBefore(b,btn.nextSibling);
});}
new MutationObserver(function(){if(location.pathname==='/admin/members')injectBtns()}).observe(document.body,{childList:true,subtree:true});

document.addEventListener('click',function(e){
var b=e.target.closest('[data-insight-id]')||e.target.closest('.mi-insight-btn');
if(b&&b.dataset.insightId)openInsight(b.dataset.insightId);
});

async function openInsight(mid){
document.getElementById('miv2-ov')?.remove();
injectCSS();
var ov=document.createElement('div');ov.id='miv2-ov';
ov.innerHTML='<div id="miv2-bx"><div class="miv2-hd"><div><div class="miv2-skel" style="height:18px;width:140px"></div></div><button class="miv2-x">&#10005;</button></div><div class="miv2-bd"><div class="miv2-skel" style="height:200px"></div></div></div>';
document.body.appendChild(ov);
ov.querySelector('.miv2-x').onclick=function(){ov.remove()};
ov.onclick=function(e){if(e.target===ov)ov.remove()};
document.addEventListener('keydown',function onEsc(e){if(e.key==='Escape'){ov.remove();document.removeEventListener('keydown',onEsc)}});
var d;
try{d=await API.get('/admin/members/'+mid+'/insight')}catch(e){
ov.querySelector('.miv2-bd').innerHTML='<p style="color:#f87171;padding:12px">Fehler beim Laden.</p>';return}
if(!d){ov.querySelector('.miv2-bd').innerHTML='<p class="miv2-empty">Keine Daten.</p>';return}
render(d,ov,mid);
}

function render(d,ov,mid){
var m=d.member,beh=d.behavior,ai=d.analysis||{},auto=d.auto_actions||[];
var pushEnabled=d.push_enabled===true;
var t=beh.totals||{},name=m.first_name||m.name||m.email;
var ds=daysSince(m.last_login_at);
var score=Math.min(100,
    Math.min((t.total_posts||0)*5,30)+Math.min((t.total_chats||0)*2,20)+
    Math.min((t.total_comments||0)*3,15)+Math.min((t.webinars||0)*10,20)+
    Math.min((beh.videos_14d||0)*3,15));

var status=getStatus(score,ds);

ov.querySelector('.miv2-hd').innerHTML=
    '<div><h3 class="miv2-nm">'+esc(name)+'</h3><p class="miv2-em">'+esc(m.email)+'</p></div>'+
    '<div style="display:flex;align-items:center;gap:8px"><span class="miv2-badge miv2-b'+status.c+'">'+status.l+'</span><button class="miv2-x">&#10005;</button></div>';
ov.querySelector('.miv2-x').onclick=function(){ov.remove()};

var bd=ov.querySelector('.miv2-bd');
var html='';

html+='<div class="miv2-grid">'+st(score+'%','Engagement')+st((t.total_posts||0)+(t.total_comments||0),'Beitr\u00e4ge')+st(t.total_chats||0,'KI-Chats')+st(ds<999?ds+'d':'\u2013','Letzter Login')+'</div>';
html+=renderChart(beh.act_weekly||[]);
html+=renderCourses(beh.courses||[]);

if(ai&&ai.profile){
    html+='<div class="miv2-sec"><p class="miv2-sh">KI-Einsch\u00e4tzung</p>';
    html+='<div class="miv2-ai"><b>&#129302; '+esc(name)+'</b><p style="margin-top:6px">'+esc(ai.profile)+'</p>';
    var tags='';
    (ai.strengths||[]).forEach(function(s){tags+='<span class="miv2-tg miv2-tg-g">&#10003; '+esc(s)+'</span>'});
    (ai.risks||[]).forEach(function(s){tags+='<span class="miv2-tg miv2-tg-r">&#9888; '+esc(s)+'</span>'});
    if(tags)html+='<div class="miv2-tags">'+tags+'</div>';
    html+='</div></div>';
}

html+=renderAutopilot(auto,pushEnabled);

html+='<div class="miv2-manual" id="miv2-manual">'+
    '<button class="miv2-manual-link" id="miv2-manual-toggle">Manuell eingreifen</button>'+
    '<div class="miv2-manual-btns" id="miv2-manual-btns" style="display:none">'+
    '<button class="miv2-mb miv2-mb-p" data-act="push">&#128276; Push</button>'+
    '<button class="miv2-mb" data-act="mail">&#9993; E-Mail</button>'+
    '<button class="miv2-mb" data-act="login">&#128273; Einloggen als</button>'+
    '</div></div>';

bd.innerHTML=html;
document.getElementById('miv2-manual-toggle')?.addEventListener('click',function(){
    var btns=document.getElementById('miv2-manual-btns');
    btns.style.display=btns.style.display==='none'?'flex':'none';
    this.textContent=btns.style.display==='none'?'Manuell eingreifen':'Ausblenden';
});
bindActions(bd,mid,name,ov);
}

function renderAutopilot(auto,pushEnabled){
var icons={push:'\uD83D\uDD14',chat:'\uD83D\uDCAC',email:'\u2709\uFE0F'};

// Kein Push aktiviert → E-Mail-Nurture (DOI) laeuft trotzdem weiter
if(!pushEnabled){
    return '<div class="miv2-sec"><p class="miv2-sh">&#9889; KI-Autopilot</p>'+
    '<div class="miv2-auto-warn"><div class="miv2-auto-hd"><span>&#9993;&#65039;</span><b>Nur per E-Mail erreichbar</b></div>'+
    '<p style="font-size:12px;opacity:.75;margin:0">Dieses Mitglied hat Browser-Push nicht aktiviert. Automatische Push-Erinnerungen kommen daher nicht an. Da die Anmeldung per Double-Opt-In best\u00e4tigt wurde, laufen E-Mail-Sequenzen (z.B. Onboarding &amp; Reaktivierung) aber weiterhin automatisch. F\u00fcr eine pers\u00f6nliche Nachricht: unten &#8222;Manuell eingreifen &#8594; E-Mail&#8220;.</p>'+
    '</div></div>';
}

if(!auto||!auto.length){
    return '<div class="miv2-sec"><p class="miv2-sh">&#9889; KI-Autopilot</p>'+
    '<div class="miv2-auto"><div class="miv2-auto-hd"><span>&#9889;</span><b>Automatisch aktiv</b></div>'+
    '<p style="font-size:12px;opacity:.6;margin:0">Die KI \u00fcberwacht dieses Mitglied und sendet bei Inaktivit\u00e4t automatisch eine Push-Erinnerung. Zus\u00e4tzlich laufen die E-Mail-Sequenzen. Bisher keine Push-Aktion n\u00f6tig.</p>'+
    '</div></div>';
}
var items=auto.map(function(a){
    return '<div class="miv2-al">'+
    '<div class="miv2-al-icon">'+(icons[a.action_type]||'\uD83D\uDCE8')+'</div>'+
    '<div style="flex:1;min-width:0"><div class="miv2-al-title">'+esc(a.title)+'</div>'+
    (a.body?'<div class="miv2-al-body">'+esc(a.body).substring(0,80)+'</div>':'')+
    '</div><div class="miv2-al-date">'+fmtDate(a.created_at)+'</div></div>';
}).join('');
return '<div class="miv2-sec"><p class="miv2-sh">&#9889; KI-Autopilot</p>'+
'<div class="miv2-auto"><div class="miv2-auto-hd"><span>&#9889;</span><b>'+auto.length+' automatische Aktionen</b></div>'+items+'</div></div>';
}

function st(v,l){return '<div class="miv2-st"><div class="miv2-sv">'+esc(String(v))+'</div><div class="miv2-sl">'+esc(l)+'</div></div>'}

function renderChart(w){
if(!w.length)return '<div class="miv2-sec"><p class="miv2-sh">Aktivit\u00e4t (4 Wochen)</p><p class="miv2-empty">Noch keine Daten.</p></div>';
var max=1;var weeks=[0,0,0,0];
w.forEach(function(r){var i=3-parseInt(r.week_ago||0);if(i>=0&&i<4){weeks[i]=(parseInt(r.posts)||0)+(parseInt(r.chats)||0)+(parseInt(r.comments)||0);if(weeks[i]>max)max=weeks[i]}});
var labels=['W-3','W-2','W-1','Aktuell'];
var bars=weeks.map(function(v,i){var h=Math.round(v/max*40)+4;return '<div class="miv2-bc"><div class="miv2-bar" style="height:'+h+'px;background:'+(i===3?'#6366f1':'rgba(99,102,241,.3)')+'"></div><div class="miv2-bl">'+labels[i]+'</div></div>'}).join('');
return '<div class="miv2-sec"><p class="miv2-sh">Aktivit\u00e4t (4 Wochen)</p><div class="miv2-bars">'+bars+'</div></div>';
}

function renderCourses(courses){
if(!courses.length)return '<div class="miv2-sec"><p class="miv2-sh">Kurs-Fortschritt</p><p class="miv2-empty">Keine Einschreibungen.</p></div>';
var h=courses.slice(0,4).map(function(c){var p=Math.min(100,parseInt(c.progress_percent)||0);var col=c.completed?'#22c55e':p>50?'#6366f1':'#f97316';
return '<div class="miv2-crs"><div class="miv2-cr"><span>'+esc(c.title)+'</span><span style="font-weight:600">'+p+'%'+(c.completed?' &#10003;':'')+'</span></div><div class="miv2-pb"><div class="miv2-pf" style="width:'+p+'%;background:'+col+'"></div></div></div>'}).join('');
return '<div class="miv2-sec"><p class="miv2-sh">Kurs-Fortschritt</p>'+h+'</div>';
}

function bindActions(bd,mid,name,ov){
bd.querySelectorAll('.miv2-mb').forEach(function(btn){btn.addEventListener('click',function(){
var a=btn.dataset.act;
if(a==='push')startPush(mid,bd);
else if(a==='mail'){
    var subj=prompt('Betreff?','Hallo '+name+'!');if(!subj)return;
    var msg=prompt('Nachricht?');if(!msg)return;
    API.post('/admin/members/'+mid+'/mail',{subject:subj,message:msg}).then(function(){Toast.success('E-Mail gesendet!')}).catch(function(){Toast.error('Fehler')});
}
else if(a==='login'){
    API.post('/admin/members/'+mid+'/login-as').then(function(r){if(r&&r.token)window.open(r.url+'?imp_token='+encodeURIComponent(r.token),'_blank')}).catch(function(){Toast.error('Login fehlgeschlagen')});
}
})});
}

async function startPush(mid,bd){
if(document.getElementById('miv2-push'))return;
var wrap=document.createElement('div');wrap.id='miv2-push';wrap.className='miv2-push-area';
wrap.innerHTML='<p style="font-size:12px;font-weight:600;margin:0">&#9889; KI generiert Vorschlag...</p>';
document.getElementById('miv2-manual')?.after(wrap);
var s;
try{s=await API.post('/admin/members/'+mid+'/ai-push',{send:false})}catch(e){wrap.innerHTML='<p style="color:#f87171;font-size:12px;margin:0">Fehler.</p>';return}
wrap.innerHTML=
    '<p class="miv2-pl">Titel</p><input class="miv2-pi" id="miv2-pt" maxlength="50" value="'+esc(s.title||'')+'">'+
    '<p class="miv2-pl">Nachricht</p><input class="miv2-pi" id="miv2-pb2" maxlength="100" value="'+esc(s.body||'')+'">'+
    '<div style="display:flex;gap:8px;margin-top:10px">'+
    '<button class="miv2-mb miv2-mb-p" id="miv2-ps" style="flex:1">&#128640; Senden</button>'+
    '<button class="miv2-mb" id="miv2-pc">Abbrechen</button></div>';
document.getElementById('miv2-pc').onclick=function(){wrap.remove()};
document.getElementById('miv2-ps').onclick=async function(){
    var ti=(document.getElementById('miv2-pt').value||'').trim();
    var bo=(document.getElementById('miv2-pb2').value||'').trim();
    if(!ti||!bo){Toast.error('Titel und Text erforderlich.');return}
    this.disabled=true;this.textContent='Sende...';
    try{await API.post('/admin/members/'+mid+'/ai-push',{send:true,title:ti,body:bo,url:s.url||'/community'});
    wrap.innerHTML='<p style="color:#22c55e;font-weight:600;font-size:13px;margin:0;text-align:center;padding:10px 0">&#10003; Push gesendet!</p>';
    Toast.success('Push gesendet!')}catch(e){Toast.error('Fehler.');this.disabled=false;this.innerHTML='&#128640; Senden'}
};
}

window.openMemberInsight=openInsight;
})();
