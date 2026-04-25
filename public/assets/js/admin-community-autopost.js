/**
 * admin-community-autopost.js v2.5
 * v2.5: TABS — AutoPost / Fake-Members / KI-Experten · Lazy-Loading
 *       FIX: Save-Button nur im AutoPost-Tab · Expert-Team Re-Load Guard
 *       Container fuer ExpertTeam heisst #panel-experten (CSS-Hook in admin-expert-team.js)
 * v2.4: Admin-Credit-UI komplett entfernt · Member-Credit-Belohnungen behalten
 * v2.3: Credit-Badges + Wert-Kommunikation
 * v2.2: "Jetzt testen" Button auf Admin-Branding
 * Max 300 Zeilen, mobil optimiert
 */
(function(){
'use strict';
var DAYS={1:'Mo',2:'Di',3:'Mi',4:'Do',5:'Fr',6:'Sa',7:'So'};
var HOURS=[];for(var h=6;h<=22;h++)HOURS.push(('0'+h).slice(-2)+':00');
var CAMPS={
 mixed:{l:'Gemischter Mix',d:'Abwechselnd: Tips, Fragen, Motivation, Erfahrungen',i:'&#127922;'},
 value_8020:{l:'Verkaufskampagne 80/20',d:'80% Mehrwert, 20% sanfte Produktempfehlungen',i:'&#128176;'},
 launch:{l:'Launch-Kampagne',d:'Teaser &rarr; Reveal &rarr; Launch &rarr; Follow-up',i:'&#128640;'},
 storytelling:{l:'Storytelling-Serie',d:'Zusammenh&auml;ngende Geschichte &uuml;ber mehrere Posts',i:'&#128214;'},
 expert_series:{l:'Expert-Serie',d:'Deep-Dive: Grundlagen bis Profi-Tipps',i:'&#127891;'},
 engagement:{l:'Engagement-Boost',d:'Maximale Interaktion: Fragen, Umfragen, Diskussionen',i:'&#128293;'},
 onboarding:{l:'Willkommens-Kampagne',d:'Neue Mitglieder abholen und integrieren',i:'&#128075;'}
};
var TABS=[
 {id:'autopost',  label:'\u26a1 AutoPost'},
 {id:'fakemembers',label:'\ud83d\udc65 Fake-Members'},
 {id:'experten',  label:'\ud83c\udf93 KI-Experten'}
];

// Tab-CSS einmalig injizieren (falls noch nicht vorhanden)
if(!document.getElementById('ap-tabs-css')){
 var apCss=document.createElement('style');apCss.id='ap-tabs-css';
 apCss.textContent='.ap-tabs{display:flex;gap:4px;border-bottom:1px solid var(--border);margin:0 -16px 18px;padding:0 16px;overflow-x:auto;scrollbar-width:none}.ap-tabs::-webkit-scrollbar{display:none}.ap-tab{padding:12px 14px;font-size:14px;font-weight:500;color:var(--text-muted);background:transparent;border:none;border-bottom:2px solid transparent;cursor:pointer;white-space:nowrap;flex-shrink:0;transition:all .15s}.ap-tab:hover{color:var(--text)}.ap-tab.active{color:var(--primary);border-bottom-color:var(--primary);font-weight:600}.ap-panel{animation:apFI .2s}@keyframes apFI{from{opacity:0}to{opacity:1}}';
 document.head.appendChild(apCss);
}

Router.add('/admin/community-autopost', async function(_,el){
 Layout.setTitle('Community AutoPost');
 el.innerHTML='<div class="skeleton" style="height:300px"></div>';
 var cfg=await API.get('/admin/community-autopost/config');
 var c=cfg?.config||{};
 var days=(c.autopost_days||'1,2,3,4,5,6,7').split(',').map(Number);
 var sh=(c.autopost_time||'08:00').substring(0,5);
 var eh=(c.autopost_time_end||'20:00').substring(0,5);
 var camp=c.autopost_campaign_type||'mixed';

 function tog(id,label,sub,checked){
  return '<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border)"><div style="flex:1;min-width:0"><div style="font-weight:600;font-size:14px">'+label+'</div><div class="text-sm text-muted">'+sub+'</div></div><label style="position:relative;width:44px;height:24px;cursor:pointer;flex-shrink:0"><input type="checkbox" id="'+id+'" style="opacity:0;width:0;height:0"'+(checked?' checked':'')+'><span class="tog-bg" style="position:absolute;inset:0;background:'+(checked?'var(--primary)':'#ccc')+';border-radius:12px;transition:.3s"></span><span class="tog-dot" style="position:absolute;top:2px;left:'+(checked?'22px':'2px')+';width:20px;height:20px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></span></label></div>';
 }
 function sel(id,val,opts,w){return '<select class="form-input" id="'+id+'" style="max-width:'+(w||'160px')+'">'+opts.map(function(o){var v=typeof o==='object'?o.v:o,l=typeof o==='object'?o.l:o;return '<option value="'+v+'"'+(v==val?' selected':'')+'>'+l+'</option>';}).join('')+'</select>';}

 var budgetPct=c.autopost_challenge_budget_weekly>0?Math.round((c.challenge_budget_spent||0)/(c.autopost_challenge_budget_weekly||20)*100):0;
 var campHtml=Object.entries(CAMPS).map(function(e){var k=e[0],v=e[1];return '<div class="ap-camp" data-camp="'+k+'" style="padding:10px 14px;border:2px solid '+(k===camp?'var(--primary)':'var(--border)')+';border-radius:10px;cursor:pointer;transition:.2s;background:'+(k===camp?'rgba(var(--primary-rgb,26,158,122),.06)':'transparent')+'"><div style="display:flex;align-items:center;gap:8px"><span style="font-size:20px">'+v.i+'</span><div><div style="font-weight:600;font-size:13px">'+v.l+'</div><div class="text-sm text-muted">'+v.d+'</div></div></div></div>';}).join('');

 var tabsHtml=TABS.map(function(t){return '<button class="ap-tab" data-tab="'+t.id+'">'+t.label+'</button>';}).join('');

 // AutoPost-Panel-Inhalt (war vorher die ganze Seite)
 var autopostPanel=
  '<div style="display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap;margin-bottom:14px">'+
   '<button class="btn btn-ghost btn-sm" id="ap-preview">&#128065; Vorschau</button>'+
   '<button class="btn btn-sm" id="ap-test" style="background:rgba(var(--primary-rgb,26,158,122),.12);color:var(--primary);border:1px solid var(--primary)">&#10003; Jetzt testen</button>'+
   '<button class="btn btn-primary btn-sm" id="ap-generate">&#9889; Posts generieren</button>'+
  '</div>'+
  (c.challenge_active?'<div style="padding:12px 16px;background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.3);border-radius:10px;margin-bottom:16px;font-size:13px"><strong>&#127942; Aktive Challenge</strong> &mdash; Deadline: '+H.esc(c.challenge_deadline?.substring(0,16)||'')+'</div>':'')+
  '<div class="card mb-4"><div class="card-header"><h3>Kampagnen-Modus</h3></div><div class="card-body"><input type="hidden" id="ap-camp-val" value="'+camp+'"><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:8px">'+campHtml+'</div></div></div>'+
  '<div class="card mb-4"><div class="card-header"><h3>Zeitplan</h3></div><div class="card-body">'+
   tog('ap-enabled','AutoPost aktivieren','KI postet vollautomatisch nach deinem Zeitplan',c.autopost_enabled)+
   '<div class="form-group" style="margin-top:14px"><label class="form-label">Posts pro Tag</label>'+sel('ap-freq',c.autopost_frequency||3,[1,2,3,4,5])+'</div>'+
   '<div class="form-group" style="margin-top:12px"><label class="form-label">Tage</label><div style="display:flex;gap:6px;flex-wrap:wrap" id="ap-days">'+Object.entries(DAYS).map(function(e){var n=parseInt(e[0]),l=e[1];return '<button class="btn btn-sm '+(days.indexOf(n)!==-1?'btn-primary':'btn-ghost')+' ap-day" data-d="'+n+'" style="min-width:42px">'+l+'</button>';}).join('')+'</div></div>'+
   '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:12px"><div class="form-group"><label class="form-label">Posten ab</label>'+sel('ap-time',sh,HOURS)+'</div><div class="form-group"><label class="form-label">Posten bis</label>'+sel('ap-time-end',eh,HOURS)+'</div></div>'+
   '<div class="text-sm text-muted" style="margin-top:8px">Posts werden gleichm&auml;&szlig;ig &uuml;ber das Zeitfenster verteilt.</div>'+
   '<div class="form-group" style="margin-top:12px"><label class="form-label">Tonalit&auml;t</label><input class="form-input" id="ap-tone" placeholder="motivierend, locker..." value="'+H.esc(c.autopost_tone||'')+'"></div>'+
   '<div class="form-group" style="margin-top:12px"><label class="form-label">Themen</label><input class="form-input" id="ap-topics" placeholder="Mindset, Marketing, Fitness..." value="'+H.esc(c.autopost_topics||'')+'"></div>'+
  '</div></div>'+
  '<div class="card mb-4"><div class="card-header"><h3>Post-Typen</h3></div><div class="card-body">'+
   tog('ap-courses','Kurse erw&auml;hnen','KI empfiehlt passende Kurse',c.autopost_use_courses!==0)+
   tog('ap-products','Produkte erw&auml;hnen','KI verweist auf Produkte',c.autopost_use_products!==0)+
   tog('ap-polls','Umfragen','KI erstellt Abstimmungen',c.autopost_allow_polls!==0)+
   tog('ap-challenges','Challenges','Wettbewerbe mit Member-Credit-Belohnungen',c.autopost_allow_challenges!==0)+
  '</div></div>'+
  '<div class="card mb-4" id="ap-budget-card" style="'+(c.autopost_allow_challenges===0?'display:none':'')+'"><div class="card-header"><h3>Challenge-Belohnungen</h3></div><div class="card-body">'+
   '<p class="text-sm text-muted mb-3">Belohnungen werden in <strong>Member-Credits</strong> vergeben &mdash; nicht aus deinem Abo.</p>'+
   '<div style="display:flex;gap:8px;align-items:center;margin-bottom:12px"><div style="flex:1;height:8px;background:var(--border);border-radius:4px;overflow:hidden"><div style="height:100%;width:'+Math.min(100,budgetPct)+'%;background:'+(budgetPct>80?'#ef4444':'#22c55e')+';border-radius:4px"></div></div><span class="text-sm">'+(c.challenge_budget_spent||0)+'/'+(c.autopost_challenge_budget_weekly||20)+' vergeben</span></div>'+
   '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">'+
    '<div class="form-group"><label class="form-label">Wochen-Budget (Credits)</label><input class="form-input" type="number" id="ap-budget" value="'+(c.autopost_challenge_budget_weekly||20)+'" min="5" max="200"></div>'+
    '<div class="form-group"><label class="form-label">Max. Teilnehmer</label><input class="form-input" type="number" id="ap-max-part" value="'+(c.autopost_challenge_max_participants||10)+'" min="3" max="50"></div>'+
    '<div class="form-group"><label class="form-label">1. Platz (Credits)</label><input class="form-input" type="number" id="ap-cr1" value="'+(c.autopost_challenge_credits||5)+'" min="1" max="50"></div>'+
    '<div class="form-group"><label class="form-label">2. Platz (Credits)</label><input class="form-input" type="number" id="ap-cr2" value="'+(c.autopost_challenge_2nd_credits||2)+'" min="0" max="30"></div>'+
    '<div class="form-group"><label class="form-label">Teilnahme (Credits)</label><input class="form-input" type="number" id="ap-crp" value="'+(c.autopost_challenge_participation_credits||1)+'" min="0" max="10"></div>'+
   '</div></div></div>'+
  (c.autopost_last_run?'<div class="text-sm text-muted mb-3">Letzter Post: '+H.ago(c.autopost_last_run)+'</div>':'')+
  '<button class="btn btn-primary" id="ap-save" style="width:100%;max-width:320px">Speichern</button>'+
  '<div class="card mt-4" id="ap-result" style="display:none"><div class="card-header"><h3 id="ap-result-title"></h3></div><div class="card-body" id="ap-result-body"></div></div>';

 // Gesamt-Layout: Header + Tabs + 3 Panels
 el.innerHTML=
  '<h1 class="page-title" style="margin:0 0 14px">Community AutoPost</h1>'+
  '<div class="ap-tabs" id="ap-tabs">'+tabsHtml+'</div>'+
  '<div class="ap-panel" id="panel-autopost">'+autopostPanel+'</div>'+
  '<div class="ap-panel" id="panel-fakemembers" style="display:none"></div>'+
  '<div class="ap-panel" id="panel-experten" style="display:none"></div>';

 // === Tab-Switching ===
 var expertLoaded=false;
 function switchTab(id){
  el.querySelectorAll('.ap-tab').forEach(function(t){t.classList.toggle('active',t.dataset.tab===id);});
  el.querySelectorAll('.ap-panel').forEach(function(p){p.style.display=p.id==='panel-'+id?'':'none';});
  if(id==='fakemembers'&&typeof window._loadFakeMembers==='function'){
   window._loadFakeMembers(document.getElementById('panel-fakemembers'));
  }
  if(id==='experten'&&!expertLoaded&&typeof window._loadExpertTeam==='function'){
   expertLoaded=true;
   window._loadExpertTeam(document.getElementById('panel-experten'));
  }
 }
 el.querySelectorAll('.ap-tab').forEach(function(t){t.onclick=function(){switchTab(t.dataset.tab);};});
 switchTab('autopost'); // Default

 // === AutoPost-Tab Event-Bindings (alle innerhalb #panel-autopost) ===
 var ap=document.getElementById('panel-autopost');
 ap.querySelectorAll('.ap-camp').forEach(function(card){card.onclick=function(){ap.querySelectorAll('.ap-camp').forEach(function(c2){c2.style.border='2px solid var(--border)';c2.style.background='transparent';});card.style.border='2px solid var(--primary)';card.style.background='rgba(var(--primary-rgb,26,158,122),.06)';ap.querySelector('#ap-camp-val').value=card.dataset.camp;};});
 ap.querySelectorAll('input[type=checkbox]').forEach(function(cb){cb.onchange=function(){var bg=cb.parentElement.querySelector('.tog-bg'),dot=cb.parentElement.querySelector('.tog-dot');if(bg)bg.style.background=cb.checked?'var(--primary)':'#ccc';if(dot)dot.style.left=cb.checked?'22px':'2px';if(cb.id==='ap-challenges'){var w=ap.querySelector('#ap-budget-card');if(w)w.style.display=cb.checked?'':'none';}};});
 ap.querySelectorAll('.ap-day').forEach(function(b){b.onclick=function(){b.classList.toggle('btn-primary');b.classList.toggle('btn-ghost');};});

 ap.querySelector('#ap-save').onclick=async function(){
  var btn=this;btn.disabled=true;btn.textContent='...';
  var sd=[];ap.querySelectorAll('.ap-day.btn-primary').forEach(function(b){sd.push(b.dataset.d);});
  if(!sd.length){Toast.error('Mind. 1 Tag');btn.disabled=false;btn.textContent='Speichern';return;}
  await API.post('/admin/community-autopost/config',{autopost_enabled:ap.querySelector('#ap-enabled').checked?1:0,autopost_frequency:parseInt(ap.querySelector('#ap-freq').value),autopost_days:sd.join(','),autopost_time:ap.querySelector('#ap-time').value,autopost_time_end:ap.querySelector('#ap-time-end').value,autopost_tone:ap.querySelector('#ap-tone').value.trim(),autopost_topics:ap.querySelector('#ap-topics').value.trim(),autopost_campaign_type:ap.querySelector('#ap-camp-val').value,autopost_use_courses:ap.querySelector('#ap-courses').checked?1:0,autopost_use_products:ap.querySelector('#ap-products').checked?1:0,autopost_allow_polls:ap.querySelector('#ap-polls').checked?1:0,autopost_allow_challenges:ap.querySelector('#ap-challenges').checked?1:0,autopost_challenge_credits:parseInt(ap.querySelector('#ap-cr1').value)||5,autopost_challenge_2nd_credits:parseInt(ap.querySelector('#ap-cr2').value)||2,autopost_challenge_participation_credits:parseInt(ap.querySelector('#ap-crp').value)||1,autopost_challenge_budget_weekly:parseInt(ap.querySelector('#ap-budget').value)||20,autopost_challenge_max_participants:parseInt(ap.querySelector('#ap-max-part').value)||10});
  Toast.success('Gespeichert!');btn.disabled=false;btn.textContent='Speichern';
 };

 ap.querySelector('#ap-test').onclick=async function(){
  var btn=this;btn.disabled=true;btn.innerHTML='KI denkt...';
  var r=await API.post('/admin/community-autopost/test-now');
  btn.disabled=false;btn.innerHTML='&#10003; Jetzt testen';
  if(r?.content){
   Toast.success('Post veröffentlicht!');
   var b=ap.querySelector('#ap-result');b.style.display='block';
   ap.querySelector('#ap-result-title').textContent='Gepostet';
   ap.querySelector('#ap-result-body').innerHTML='<div style="white-space:pre-wrap;line-height:1.6;padding:12px;background:rgba(34,197,94,.08);border-radius:8px;font-size:14px">'+H.esc(r.content)+'</div><div class="text-sm text-muted" style="margin-top:8px">ID: #'+r.post_id+'</div>';
   b.scrollIntoView({behavior:'smooth'});
  }
 };

 ap.querySelector('#ap-preview').onclick=async function(){
  var btn=this;btn.disabled=true;btn.innerHTML='KI denkt...';
  var r=await API.post('/admin/community-autopost/preview',{topic:ap.querySelector('#ap-topics').value.split(',')[0]?.trim()||''});
  btn.disabled=false;btn.innerHTML='&#128065; Vorschau';
  if(r?.content){
   var b=ap.querySelector('#ap-result');b.style.display='block';
   ap.querySelector('#ap-result-title').textContent='Vorschau';
   ap.querySelector('#ap-result-body').innerHTML='<div style="white-space:pre-wrap;line-height:1.6;padding:12px;background:var(--bg);border-radius:8px;font-size:14px">'+H.esc(r.content)+'</div><div style="display:flex;gap:8px;margin-top:12px;align-items:center;flex-wrap:wrap"><button class="btn btn-ghost btn-sm" id="ap-retry">Nochmal</button><button class="btn btn-primary btn-sm" id="ap-pn">Jetzt posten</button></div>';
   ap.querySelector('#ap-retry').onclick=function(){ap.querySelector('#ap-preview').click();};
   ap.querySelector('#ap-pn').onclick=async function(){var x=await API.post('/posts',{content:r.content});if(x){Toast.success('Gepostet!');b.style.display='none';}};
   b.scrollIntoView({behavior:'smooth'});
  }
 };

 ap.querySelector('#ap-generate').onclick=async function(){
  var n=parseInt(ap.querySelector('#ap-freq').value)||3;
  if(!confirm(n+' Posts generieren?'))return;
  var btn=this;btn.disabled=true;btn.innerHTML='KI generiert...';
  var r=await API.post('/admin/community-autopost/generate',{count:n});
  btn.disabled=false;btn.innerHTML='&#9889; Posts generieren';
  if(r?.posts?.length){
   Toast.success(r.count+' Posts geplant');
   var b=ap.querySelector('#ap-result');b.style.display='block';
   ap.querySelector('#ap-result-title').textContent=r.count+' Posts geplant';
   ap.querySelector('#ap-result-body').innerHTML=r.posts.map(function(p){return '<div style="padding:8px 12px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;gap:8px"><div style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:13px">'+H.esc(p.content)+'</div><div class="text-sm text-muted" style="flex-shrink:0">'+H.esc(p.scheduled_at?.substring(0,16)||'')+'</div></div>';}).join('');
   b.scrollIntoView({behavior:'smooth'});
  }
 };
},{auth:true,admin:true});
})();
