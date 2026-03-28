/**
 * admin-fake-members.js v1.3
 * v1.3: FIX — path detection via pathname, not hash
 * v1.2: Dropdown bis 200, Batch-Generate
 */
(function(){
'use strict';
var PERSONAS={motivator:{l:'Motivator',i:'&#128170;',c:'#22c55e'},questioner:{l:'Fragensteller',i:'&#10067;',c:'#3b82f6'},expert:{l:'Experte',i:'&#127891;',c:'#8b5cf6'},newbie:{l:'Neuling',i:'&#128075;',c:'#f59e0b'},storyteller:{l:'Erz&auml;hler',i:'&#128214;',c:'#ec4899'},challenger:{l:'Challenger',i:'&#127942;',c:'#ef4444'}};
var ACTIVITY={low:'Niedrig',medium:'Mittel',high:'Hoch'};
var COUNT_OPTIONS=[3,5,10,15,20,30,50,75,100,150,200];

function tog(id,label,sub,checked){
 return '<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border)"><div style="flex:1;min-width:0"><div style="font-weight:600;font-size:14px">'+label+'</div><div class="text-sm text-muted">'+sub+'</div></div><label style="position:relative;width:44px;height:24px;cursor:pointer;flex-shrink:0"><input type="checkbox" id="'+id+'" style="opacity:0;width:0;height:0"'+(checked?' checked':'')+'><span class="tog-bg" style="position:absolute;inset:0;background:'+(checked?'var(--primary)':'#ccc')+';border-radius:12px;transition:.3s"></span><span class="tog-dot" style="position:absolute;top:2px;left:'+(checked?'22px':'2px')+';width:20px;height:20px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></span></label></div>';
}

function memberCard(m){
 var p=PERSONAS[m.persona_type]||PERSONAS.motivator;
 var av=m.avatar_url?'<img src="'+H.esc(m.avatar_url)+'" style="width:40px;height:40px;border-radius:50%;object-fit:cover" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'flex\'"><div style="display:none;width:40px;height:40px;border-radius:50%;background:'+p.c+';align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px">'+H.esc(m.display_name.substring(0,2))+'</div>':'<div style="width:40px;height:40px;border-radius:50%;background:'+p.c+';display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px">'+H.esc(m.display_name.substring(0,2))+'</div>';
 return '<div class="fm-card" data-id="'+m.id+'" style="padding:12px;border:1px solid var(--border);border-radius:10px;background:'+(m.is_active?'transparent':'rgba(0,0,0,.03)')+';opacity:'+(m.is_active?'1':'.6')+';transition:.2s">'+
  '<div style="display:flex;align-items:center;gap:10px">'+av+
  '<div style="flex:1;min-width:0"><div style="font-weight:600;font-size:14px;display:flex;align-items:center;gap:6px">'+H.esc(m.display_name)+'<span style="font-size:11px;padding:1px 6px;border-radius:4px;background:'+p.c+'20;color:'+p.c+';font-weight:600">'+p.i+' '+p.l+'</span></div>'+
  '<div class="text-sm text-muted" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+H.esc(m.bio||'')+'</div></div>'+
  '<div style="display:flex;gap:4px;flex-shrink:0">'+
   '<button class="btn btn-ghost btn-sm fm-toggle" title="'+(m.is_active?'Deaktivieren':'Aktivieren')+'" style="padding:4px 8px">'+(m.is_active?'&#9899;':'&#9898;')+'</button>'+
   '<button class="btn btn-ghost btn-sm fm-delete" title="L&ouml;schen" style="padding:4px 8px;color:#ef4444">&#128465;</button>'+
  '</div></div>'+
  '<div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap">'+
   '<span class="text-sm" style="padding:2px 8px;background:var(--bg);border-radius:4px">'+ACTIVITY[m.activity_level||'medium']+'</span>'+
   (m.interests?m.interests.split(',').slice(0,3).map(function(t){return '<span class="text-sm" style="padding:2px 8px;background:var(--bg);border-radius:4px">'+H.esc(t.trim())+'</span>';}).join(''):'')+'</div></div>';
}

function injectSection(container){
 Promise.all([API.get('/admin/fake-members/config'),API.get('/admin/fake-members')]).then(function(res){
  var cfg=res[0]?.config||{};
  var data=res[1]||{};
  var members=data.members||[];
  var wrap=document.createElement('div');
  wrap.id='fm-section';
  wrap.style.marginTop='24px';
  wrap.innerHTML=
   '<div class="card mb-4"><div class="card-header" style="display:flex;align-items:center;justify-content:space-between"><h3>&#129302; Community Seeding</h3>'+
   '<div style="display:flex;align-items:center;gap:8px"><span class="text-sm text-muted" id="fm-stats">'+(data.active||0)+' aktiv &middot; '+(data.activities_7d||0)+' Aktionen (7T)</span></div></div>'+
   '<div class="card-body">'+
    tog('fm-enabled','Fake Members aktivieren','KI-gesteuerte Phantom-Nutzer beleben die Community',cfg.fake_members_enabled)+
    '<div id="fm-config" style="'+(cfg.fake_members_enabled?'':'display:none')+'">'+
     '<div style="display:grid;grid-template-columns:1fr auto;gap:12px;margin-top:14px">'+
      '<div class="form-group"><label class="form-label">Anzahl aktiver Members</label><select class="form-input" id="fm-count">'+COUNT_OPTIONS.map(function(n){return '<option value="'+n+'"'+(n==(cfg.fake_members_count||5)?' selected':'')+'>'+n+' Members</option>';}).join('')+'</select></div>'+
      '<div class="form-group"><label class="form-label">Generieren</label><div style="display:flex;gap:6px"><input type="number" class="form-input" id="fm-gen-count" value="10" min="1" max="10" style="width:60px"><button class="btn btn-primary btn-sm" id="fm-generate" style="white-space:nowrap">KI generieren</button></div></div>'+
     '</div>'+
     tog('fm-retire','Auto-R&uuml;ckzug','Bei gen&uuml;gend echten Members automatisch reduzieren',cfg.fake_members_auto_retire)+
     '<button class="btn btn-primary btn-sm" id="fm-save-cfg" style="margin-top:12px">Einstellungen speichern</button>'+
     '<div id="fm-progress" style="display:none;margin-top:12px;padding:10px;background:rgba(34,197,94,.08);border-radius:8px;font-size:13px"></div>'+
     '<div id="fm-members" style="margin-top:16px">'+
      (members.length?'<div style="font-weight:600;font-size:14px;margin-bottom:10px">'+members.length+' Profile</div><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:8px" id="fm-grid">'+members.map(memberCard).join('')+'</div>':'<div class="text-sm text-muted" style="text-align:center;padding:24px">Noch keine Fake Members. Klicke &quot;KI generieren&quot; um zu starten.</div>')+
     '</div>'+
    '</div>'+
   '</div></div>';
  container.appendChild(wrap);
  bindEvents(wrap);
 }).catch(function(e){console.error('[FakeMembers] load error',e);});
}

function bindEvents(wrap){
 var enCb=wrap.querySelector('#fm-enabled');
 if(enCb)enCb.onchange=function(){
  var bg=enCb.parentElement.querySelector('.tog-bg'),dot=enCb.parentElement.querySelector('.tog-dot');
  if(bg)bg.style.background=enCb.checked?'var(--primary)':'#ccc';
  if(dot)dot.style.left=enCb.checked?'22px':'2px';
  var cfg=wrap.querySelector('#fm-config');
  if(cfg)cfg.style.display=enCb.checked?'':'none';
 };
 var retCb=wrap.querySelector('#fm-retire');
 if(retCb)retCb.onchange=function(){
  var bg=retCb.parentElement.querySelector('.tog-bg'),dot=retCb.parentElement.querySelector('.tog-dot');
  if(bg)bg.style.background=retCb.checked?'var(--primary)':'#ccc';
  if(dot)dot.style.left=retCb.checked?'22px':'2px';
 };
 var saveBtn=wrap.querySelector('#fm-save-cfg');
 if(saveBtn)saveBtn.onclick=async function(){
  saveBtn.disabled=true;saveBtn.textContent='...';
  await API.post('/admin/fake-members/config',{
   fake_members_enabled:wrap.querySelector('#fm-enabled').checked?1:0,
   fake_members_count:parseInt(wrap.querySelector('#fm-count').value)||5,
   fake_members_auto_retire:wrap.querySelector('#fm-retire').checked?1:0
  });
  Toast.success('Gespeichert!');saveBtn.disabled=false;saveBtn.textContent='Einstellungen speichern';
 };
 var genBtn=wrap.querySelector('#fm-generate');
 if(genBtn)genBtn.onclick=async function(){
  var count=Math.min(10,Math.max(1,parseInt(wrap.querySelector('#fm-gen-count').value)||10));
  genBtn.disabled=true;genBtn.innerHTML='&#9889; KI generiert...';
  var prog=wrap.querySelector('#fm-progress');
  if(prog){prog.style.display='block';prog.textContent='Generiere '+count+' Profile...';}
  var r=await API.post('/admin/fake-members/generate',{count:count});
  genBtn.disabled=false;genBtn.textContent='KI generieren';
  if(r?.created?.length){
   if(prog)prog.innerHTML='&#10003; '+r.count+' Profile erstellt!';
   Toast.success(r.count+' Profile erstellt!');
   refreshMembers(wrap);
   setTimeout(function(){if(prog)prog.style.display='none';},3000);
  } else {
   if(prog){prog.innerHTML='&#10060; Fehler bei der Generierung';setTimeout(function(){prog.style.display='none';},3000);}
  }
 };
 bindCardEvents(wrap);
}

function bindCardEvents(wrap){
 var grid=wrap.querySelector('#fm-grid');
 if(!grid)return;
 grid.onclick=async function(e){
  var togBtn=e.target.closest('.fm-toggle');
  var delBtn=e.target.closest('.fm-delete');
  if(!togBtn&&!delBtn)return;
  var card=e.target.closest('.fm-card');
  if(!card)return;
  var id=card.dataset.id;
  if(togBtn){
   await API.patch('/admin/fake-members/'+id+'/toggle');
   refreshMembers(wrap);
  }
  if(delBtn){
   if(!confirm('Dieses Profil l\u00f6schen?'))return;
   await API.delete('/admin/fake-members/'+id);
   refreshMembers(wrap);
  }
 };
}

async function refreshMembers(wrap){
 var r=await API.get('/admin/fake-members');
 if(!r)return;
 var members=r.members||[];
 var mDiv=wrap.querySelector('#fm-members');
 if(!mDiv)return;
 var stats=wrap.querySelector('#fm-stats');
 if(stats)stats.innerHTML=(r.active||0)+' aktiv &middot; '+(r.activities_7d||0)+' Aktionen (7T)';
 if(members.length){
  mDiv.innerHTML='<div style="font-weight:600;font-size:14px;margin-bottom:10px">'+members.length+' Profile</div><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:8px" id="fm-grid">'+members.map(memberCard).join('')+'</div>';
 } else {
  mDiv.innerHTML='<div class="text-sm text-muted" style="text-align:center;padding:24px">Noch keine Fake Members.</div>';
 }
 bindCardEvents(wrap);
}

// v1.3: Simple DOM polling — if #ap-save exists, we're on the autopost page
setInterval(function(){
 // Only inject when #ap-save is in DOM (= autopost page rendered) and #fm-section not yet present
 var apSave=document.querySelector('#ap-save');
 if(!apSave||document.querySelector('#fm-section'))return;
 // Find the page container — walk up from the save button
 var container=apSave.closest('[data-page]')||apSave.closest('.page-content')||apSave.parentElement;
 if(container)injectSection(container);
},1000);
})();
