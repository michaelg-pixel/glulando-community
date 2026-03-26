/**
 * admin-community-autopost.js v1.3
 * v1.3: + Challenge-Budget UI (wöchentliches Limit, Platz-Credits, Status)
 */
(function(){
'use strict';
var DAYS={1:'Mo',2:'Di',3:'Mi',4:'Do',5:'Fr',6:'Sa',7:'So'};
var HOURS=['06:00','07:00','08:00','09:00','10:00','11:00','12:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00','20:00','21:00'];

Router.add('/admin/community-autopost', async function(_,el){
 Layout.setTitle('Community AutoPost');
 el.innerHTML='<div class="skeleton" style="height:300px"></div>';
 var cfg=await API.get('/admin/community-autopost/config');
 var c=cfg?.config||{};
 var days=(c.autopost_days||'1,3,5').split(',').map(Number);
 var sh=(c.autopost_time||'09:00').substring(0,5);

 function tog(id,label,sub,checked){
  return '<div class="flex items-center justify-between" style="padding:10px 0;border-bottom:1px solid var(--border)"><div><div class="font-semibold" style="font-size:14px">'+label+'</div><div class="text-sm text-muted">'+sub+'</div></div><label style="position:relative;width:44px;height:24px;cursor:pointer;flex-shrink:0"><input type="checkbox" id="'+id+'" style="opacity:0;width:0;height:0"'+(checked?' checked':'')+'><span class="tog-bg" style="position:absolute;inset:0;background:'+(checked?'var(--primary)':'#ccc')+';border-radius:12px;transition:.3s"></span><span class="tog-dot" style="position:absolute;top:2px;left:'+(checked?'22px':'2px')+';width:20px;height:20px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></span></label></div>';
 }

 var budgetPct=c.autopost_challenge_budget_weekly>0?Math.round((c.challenge_budget_spent||0)/(c.autopost_challenge_budget_weekly||20)*100):0;

 el.innerHTML=
  '<div class="flex justify-between items-center mb-4 flex-wrap gap-2"><h1 class="page-title" style="margin:0">Community AutoPost</h1><div class="flex gap-2 flex-wrap"><button class="btn btn-ghost btn-sm" id="ap-preview">Vorschau</button><button class="btn btn-sm" id="ap-test" style="background:#f59e0b;color:#fff;border-color:#f59e0b">Jetzt testen</button><button class="btn btn-primary btn-sm" id="ap-generate">Posts generieren</button></div></div>'+

  // Challenge-Status Banner
  (c.challenge_active?'<div style="padding:12px 16px;background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.3);border-radius:10px;margin-bottom:16px;font-size:13px"><strong>&#127942; Aktive Challenge</strong> &mdash; Deadline: '+H.esc(c.challenge_deadline?.substring(0,16)||'')+'<br>Budget: '+(c.challenge_budget_spent||0)+'/'+(c.autopost_challenge_budget_weekly||20)+' Credits diese Woche</div>':'')+

  '<div class="card mb-4"><div class="card-header"><h3>Zeitplan</h3></div><div class="card-body">'+
   tog('ap-enabled','AutoPost aktivieren','KI postet vollautomatisch',c.autopost_enabled)+
   '<div class="form-group mb-3" style="margin-top:14px"><label class="form-label">Posts pro Woche</label><select class="form-input" id="ap-freq" style="max-width:180px">'+[1,2,3,4,5,6,7].map(function(n){return '<option value="'+n+'"'+(n==(c.autopost_frequency||3)?' selected':'')+'>'+n+'x</option>';}).join('')+'</select></div>'+
   '<div class="form-group mb-3"><label class="form-label">Tage</label><div class="flex gap-2 flex-wrap" id="ap-days">'+Object.entries(DAYS).map(function(e){var n=parseInt(e[0]),l=e[1];return '<button class="btn btn-sm '+(days.indexOf(n)!==-1?'btn-primary':'btn-ghost')+' ap-day" data-d="'+n+'" style="min-width:42px">'+l+'</button>';}).join('')+'</div></div>'+
   '<div class="form-group mb-3"><label class="form-label">Uhrzeit</label><select class="form-input" id="ap-time" style="max-width:180px">'+HOURS.map(function(h){return '<option value="'+h+'"'+(h===sh?' selected':'')+'>'+h+'</option>';}).join('')+'</select></div>'+
   '<div class="form-group mb-3"><label class="form-label">Tonalit\u00e4t</label><input class="form-input" id="ap-tone" placeholder="motivierend, locker..." value="'+H.esc(c.autopost_tone||'')+'"></div>'+
   '<div class="form-group mb-3"><label class="form-label">Themen</label><input class="form-input" id="ap-topics" placeholder="Mindset, Marketing..." value="'+H.esc(c.autopost_topics||'')+'"></div>'+
  '</div></div>'+

  '<div class="card mb-4"><div class="card-header"><h3>Inhalte</h3></div><div class="card-body">'+
   tog('ap-courses','Kurse erw\u00e4hnen','KI empfiehlt passende Kurse',c.autopost_use_courses!==0)+
   tog('ap-products','Produkte erw\u00e4hnen','KI verweist auf Produkte',c.autopost_use_products!==0)+
   tog('ap-polls','Umfragen','KI erstellt Abstimmungen',c.autopost_allow_polls!==0)+
   tog('ap-challenges','Challenges','KI erstellt Wettbewerbe mit Credit-Belohnung',c.autopost_allow_challenges!==0)+
  '</div></div>'+

  '<div class="card mb-4" id="ap-budget-card" style="'+(c.autopost_allow_challenges===0?'display:none':'')+'"><div class="card-header"><h3>Challenge-Budget</h3></div><div class="card-body">'+
   '<div style="display:flex;gap:8px;align-items:center;margin-bottom:12px"><div style="flex:1;height:8px;background:var(--border);border-radius:4px;overflow:hidden"><div style="height:100%;width:'+Math.min(100,budgetPct)+'%;background:'+(budgetPct>80?'#ef4444':'#22c55e')+';border-radius:4px"></div></div><span class="text-sm">'+(c.challenge_budget_spent||0)+'/'+(c.autopost_challenge_budget_weekly||20)+' Credits</span></div>'+
   '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">'+
    '<div class="form-group"><label class="form-label">Wochen-Budget (Credits)</label><input class="form-input" type="number" id="ap-budget" value="'+(c.autopost_challenge_budget_weekly||20)+'" min="5" max="200"></div>'+
    '<div class="form-group"><label class="form-label">Max. Teilnehmer</label><input class="form-input" type="number" id="ap-max-part" value="'+(c.autopost_challenge_max_participants||10)+'" min="3" max="50"></div>'+
    '<div class="form-group"><label class="form-label">1. Platz (Credits)</label><input class="form-input" type="number" id="ap-cr1" value="'+(c.autopost_challenge_credits||5)+'" min="1" max="50"></div>'+
    '<div class="form-group"><label class="form-label">2. Platz (Credits)</label><input class="form-input" type="number" id="ap-cr2" value="'+(c.autopost_challenge_2nd_credits||2)+'" min="0" max="30"></div>'+
    '<div class="form-group"><label class="form-label">Teilnahme-Credits</label><input class="form-input" type="number" id="ap-crp" value="'+(c.autopost_challenge_participation_credits||1)+'" min="0" max="10"></div>'+
   '</div>'+
   '<div class="text-sm text-muted" style="margin-top:8px">KI bewertet automatisch nach Deadline und vergibt Credits. Max 1 Challenge gleichzeitig.</div>'+
  '</div></div>'+

  (c.autopost_last_run?'<div class="text-sm text-muted mb-3">Letzter Post: '+H.ago(c.autopost_last_run)+'</div>':'')+
  '<button class="btn btn-primary" id="ap-save">Speichern</button>'+
  '<div class="card mt-4" id="ap-result" style="display:none"><div class="card-header"><h3 id="ap-result-title"></h3></div><div class="card-body" id="ap-result-body"></div></div>';

 // Toggles
 el.querySelectorAll('input[type=checkbox]').forEach(function(cb){cb.onchange=function(){var bg=cb.parentElement.querySelector('.tog-bg'),dot=cb.parentElement.querySelector('.tog-dot');if(bg)bg.style.background=cb.checked?'var(--primary)':'#ccc';if(dot)dot.style.left=cb.checked?'22px':'2px';if(cb.id==='ap-challenges'){var w=el.querySelector('#ap-budget-card');if(w)w.style.display=cb.checked?'':'none';}};});
 el.querySelectorAll('.ap-day').forEach(function(b){b.onclick=function(){b.classList.toggle('btn-primary');b.classList.toggle('btn-ghost');};});

 // Save
 el.querySelector('#ap-save').onclick=async function(){
  var btn=this;btn.disabled=true;btn.textContent='...';
  var sd=[];el.querySelectorAll('.ap-day.btn-primary').forEach(function(b){sd.push(b.dataset.d);});
  if(!sd.length){Toast.error('Mind. 1 Tag');btn.disabled=false;btn.textContent='Speichern';return;}
  await API.post('/admin/community-autopost/config',{
   autopost_enabled:el.querySelector('#ap-enabled').checked?1:0,
   autopost_frequency:parseInt(el.querySelector('#ap-freq').value),
   autopost_days:sd.join(','), autopost_time:el.querySelector('#ap-time').value,
   autopost_tone:el.querySelector('#ap-tone').value.trim(),
   autopost_topics:el.querySelector('#ap-topics').value.trim(),
   autopost_use_courses:el.querySelector('#ap-courses').checked?1:0,
   autopost_use_products:el.querySelector('#ap-products').checked?1:0,
   autopost_allow_polls:el.querySelector('#ap-polls').checked?1:0,
   autopost_allow_challenges:el.querySelector('#ap-challenges').checked?1:0,
   autopost_challenge_credits:parseInt(el.querySelector('#ap-cr1').value)||5,
   autopost_challenge_2nd_credits:parseInt(el.querySelector('#ap-cr2').value)||2,
   autopost_challenge_participation_credits:parseInt(el.querySelector('#ap-crp').value)||1,
   autopost_challenge_budget_weekly:parseInt(el.querySelector('#ap-budget').value)||20,
   autopost_challenge_max_participants:parseInt(el.querySelector('#ap-max-part').value)||10
  });
  Toast.success('Gespeichert!');btn.disabled=false;btn.textContent='Speichern';
 };

 // Test
 el.querySelector('#ap-test').onclick=async function(){var btn=this;btn.disabled=true;btn.textContent='KI...';var r=await API.post('/admin/community-autopost/test-now');btn.disabled=false;btn.textContent='Jetzt testen';if(r?.content){Toast.success('Gepostet!');var b=el.querySelector('#ap-result');b.style.display='block';el.querySelector('#ap-result-title').textContent='Gepostet';el.querySelector('#ap-result-body').innerHTML='<div style="white-space:pre-wrap;line-height:1.6;padding:12px;background:rgba(34,197,94,.08);border-radius:8px;font-size:14px">'+H.esc(r.content)+'</div><div class="text-sm text-muted mt-2">ID: #'+r.post_id+'</div>';b.scrollIntoView({behavior:'smooth'});}};

 // Preview
 el.querySelector('#ap-preview').onclick=async function(){var btn=this;btn.disabled=true;btn.textContent='KI...';var r=await API.post('/admin/community-autopost/preview',{topic:el.querySelector('#ap-topics').value.split(',')[0]?.trim()||''});btn.disabled=false;btn.textContent='Vorschau';if(r?.content){var b=el.querySelector('#ap-result');b.style.display='block';el.querySelector('#ap-result-title').textContent='Vorschau';el.querySelector('#ap-result-body').innerHTML='<div style="white-space:pre-wrap;line-height:1.6;padding:12px;background:var(--bg);border-radius:8px;font-size:14px">'+H.esc(r.content)+'</div><div class="flex gap-2 mt-3"><button class="btn btn-ghost btn-sm" id="ap-retry">Nochmal</button><button class="btn btn-primary btn-sm" id="ap-pn">Jetzt posten</button></div>';el.querySelector('#ap-retry').onclick=function(){el.querySelector('#ap-preview').click();};el.querySelector('#ap-pn').onclick=async function(){var x=await API.post('/posts',{content:r.content});if(x){Toast.success('Gepostet!');b.style.display='none';}};b.scrollIntoView({behavior:'smooth'});}};

 // Generate
 el.querySelector('#ap-generate').onclick=async function(){var n=parseInt(el.querySelector('#ap-freq').value)||3;if(!confirm(n+' Posts generieren?'))return;var btn=this;btn.disabled=true;btn.textContent='...';var r=await API.post('/admin/community-autopost/generate',{count:n});btn.disabled=false;btn.textContent='Posts generieren';if(r?.posts?.length){var b=el.querySelector('#ap-result');b.style.display='block';el.querySelector('#ap-result-title').textContent=r.count+' geplant';el.querySelector('#ap-result-body').innerHTML=r.posts.map(function(p){return '<div style="padding:8px 12px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;gap:8px"><div style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:13px">'+H.esc(p.content)+'</div><div class="text-sm text-muted" style="flex-shrink:0">'+H.esc(p.scheduled_at?.substring(0,16)||'')+'</div></div>';}).join('');b.scrollIntoView({behavior:'smooth'});}};
},{auth:true,admin:true});
})();
