/**
 * admin-fake-members.js v2.0
 * v2.0: Auto-batch generate to target count, unified UX
 */
(function(){
'use strict';
var PERSONAS={motivator:{l:'Motivator',i:'&#128170;',c:'#22c55e'},questioner:{l:'Fragensteller',i:'&#10067;',c:'#3b82f6'},expert:{l:'Experte',i:'&#127891;',c:'#8b5cf6'},newbie:{l:'Neuling',i:'&#128075;',c:'#f59e0b'},storyteller:{l:'Erz&auml;hler',i:'&#128214;',c:'#ec4899'},challenger:{l:'Challenger',i:'&#127942;',c:'#ef4444'}};
var ACTIVITY={low:'Niedrig',medium:'Mittel',high:'Hoch'};
var COUNT_OPTIONS=[5,10,20,30,50,75,100,150,200];

function tog(id,label,sub,checked){
 return '<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border)"><div style="flex:1;min-width:0"><div style="font-weight:600;font-size:14px">'+label+'</div><div class="text-sm text-muted">'+sub+'</div></div><label style="position:relative;width:44px;height:24px;cursor:pointer;flex-shrink:0"><input type="checkbox" id="'+id+'" style="opacity:0;width:0;height:0"'+(checked?' checked':'')+'><span class="tog-bg" style="position:absolute;inset:0;background:'+(checked?'var(--primary)':'#ccc')+';border-radius:12px;transition:.3s"></span><span class="tog-dot" style="position:absolute;top:2px;left:'+(checked?'22px':'2px')+';width:20px;height:20px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></span></label></div>';
}

function memberCard(m){
 var p=PERSONAS[m.persona_type]||PERSONAS.motivator;
 var initials=H.esc((m.display_name||'??').substring(0,2));
 return '<div class="fm-card" data-id="'+m.id+'" style="padding:10px;border:1px solid var(--border);border-radius:10px;background:'+(m.is_active?'transparent':'rgba(0,0,0,.03)')+';opacity:'+(m.is_active?'1':'.5')+';display:flex;align-items:center;gap:8px">'+
  '<img src="'+H.esc(m.avatar_url||'')+'" style="width:36px;height:36px;border-radius:50%;object-fit:cover;flex-shrink:0" onerror="this.outerHTML=\'<div style=\\\'width:36px;height:36px;border-radius:50%;background:'+p.c+';display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:13px;flex-shrink:0\\\'>'+initials+'</div>\'">'+
  '<div style="flex:1;min-width:0">'+
   '<div style="font-weight:600;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+H.esc(m.display_name)+' <span style="font-size:10px;padding:1px 5px;border-radius:3px;background:'+p.c+'18;color:'+p.c+';font-weight:600;vertical-align:middle">'+p.l+'</span></div>'+
   '<div class="text-sm text-muted" style="font-size:11px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+H.esc(m.bio||'')+'</div>'+
  '</div>'+
  '<button class="btn btn-ghost btn-sm fm-toggle" style="padding:2px 6px;font-size:12px" title="'+(m.is_active?'Deaktivieren':'Aktivieren')+'">'+(m.is_active?'&#9899;':'&#9898;')+'</button>'+
  '<button class="btn btn-ghost btn-sm fm-delete" style="padding:2px 6px;font-size:12px;color:#ef4444" title="L&ouml;schen">&#128465;</button>'+
 '</div>';
}

function injectSection(container){
 Promise.all([API.get('/admin/fake-members/config'),API.get('/admin/fake-members')]).then(function(res){
  var cfg=res[0]?.config||{};
  var data=res[1]||{};
  var members=data.members||[];
  var total=data.total||0;
  var active=data.active||0;
  var wrap=document.createElement('div');
  wrap.id='fm-section';
  wrap.style.marginTop='24px';

  wrap.innerHTML=
   '<div class="card mb-4"><div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px"><h3 style="margin:0">&#129302; Community Seeding</h3>'+
   '<span class="text-sm text-muted" id="fm-stats">'+active+'/'+total+' aktiv &middot; '+(data.activities_7d||0)+' Aktionen (7T)</span></div>'+
   '<div class="card-body">'+
    tog('fm-enabled','Fake Members aktivieren','KI-Phantom-Nutzer beleben deine Community automatisch',cfg.fake_members_enabled)+
    '<div id="fm-config" style="'+(cfg.fake_members_enabled?'':'display:none')+'">'+

     // Anzahl + Generate
     '<div style="margin-top:14px"><label class="form-label">Wie viele Fake Members?</label>'+
     '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">'+
      '<select class="form-input" id="fm-count" style="max-width:160px">'+COUNT_OPTIONS.map(function(n){return '<option value="'+n+'"'+(n==(cfg.fake_members_count||5)?' selected':'')+'>'+n+' Members</option>';}).join('')+'</select>'+
      '<button class="btn btn-primary btn-sm" id="fm-generate" style="white-space:nowrap">&#9889; Generieren &amp; Aktivieren</button>'+
     '</div>'+
     '<div class="text-sm text-muted" style="margin-top:4px">Fehlende Profile werden automatisch per KI erstellt (10er Batches).</div>'+
     '</div>'+

     // Progress
     '<div id="fm-progress" style="display:none;margin-top:12px">'+
      '<div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:4px"><span id="fm-prog-text">Generiere...</span><span id="fm-prog-pct">0%</span></div>'+
      '<div style="height:6px;background:var(--border);border-radius:3px;overflow:hidden"><div id="fm-prog-bar" style="height:100%;width:0%;background:var(--primary);border-radius:3px;transition:width .3s"></div></div>'+
     '</div>'+

     // Auto-Retire
     '<div style="margin-top:12px">'+tog('fm-retire','Auto-R&uuml;ckzug','Reduziert Fakes automatisch wenn genug echte Members aktiv sind',cfg.fake_members_auto_retire)+'</div>'+

     // Save
     '<button class="btn btn-ghost btn-sm" id="fm-save-cfg" style="margin-top:12px">Einstellungen speichern</button>'+

     // Members Grid
     '<div id="fm-members" style="margin-top:16px">'+renderMemberList(members)+'</div>'+
    '</div>'+
   '</div></div>';

  container.appendChild(wrap);
  bindEvents(wrap,total);
 }).catch(function(e){console.error('[FakeMembers]',e);});
}

function renderMemberList(members){
 if(!members.length)return '<div class="text-sm text-muted" style="text-align:center;padding:20px">Noch keine Fake Members. Klicke &quot;Generieren &amp; Aktivieren&quot;.</div>';
 return '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px"><span style="font-weight:600;font-size:14px">'+members.length+' Profile</span><button class="btn btn-ghost btn-sm" id="fm-delete-all" style="color:#ef4444;font-size:12px">Alle l&ouml;schen</button></div>'+
  '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:6px" id="fm-grid">'+members.map(memberCard).join('')+'</div>';
}

function bindEvents(wrap,currentTotal){
 // Toggle enable
 var enCb=wrap.querySelector('#fm-enabled');
 if(enCb)enCb.onchange=function(){
  var bg=enCb.parentElement.querySelector('.tog-bg'),dot=enCb.parentElement.querySelector('.tog-dot');
  if(bg)bg.style.background=enCb.checked?'var(--primary)':'#ccc';
  if(dot)dot.style.left=enCb.checked?'22px':'2px';
  wrap.querySelector('#fm-config').style.display=enCb.checked?'':'none';
 };
 // Auto-retire toggle
 var retCb=wrap.querySelector('#fm-retire');
 if(retCb)retCb.onchange=function(){
  var bg=retCb.parentElement.querySelector('.tog-bg'),dot=retCb.parentElement.querySelector('.tog-dot');
  if(bg)bg.style.background=retCb.checked?'var(--primary)':'#ccc';
  if(dot)dot.style.left=retCb.checked?'22px':'2px';
 };
 // Save config (without generating)
 var saveBtn=wrap.querySelector('#fm-save-cfg');
 if(saveBtn)saveBtn.onclick=async function(){
  saveBtn.disabled=true;saveBtn.textContent='...';
  await API.post('/admin/fake-members/config',{
   fake_members_enabled:wrap.querySelector('#fm-enabled').checked?1:0,
   fake_members_count:parseInt(wrap.querySelector('#fm-count').value)||5,
   fake_members_auto_retire:wrap.querySelector('#fm-retire').checked?1:0
  });
  Toast.success('Einstellungen gespeichert!');
  saveBtn.disabled=false;saveBtn.textContent='Einstellungen speichern';
 };

 // Generate & Activate — auto-batch to target
 var genBtn=wrap.querySelector('#fm-generate');
 if(genBtn)genBtn.onclick=async function(){
  var target=parseInt(wrap.querySelector('#fm-count').value)||5;
  var needed=Math.max(0,target-currentTotal);
  if(needed===0){Toast.success('Bereits '+currentTotal+' Profile vorhanden!');return;}

  // Save config first
  await API.post('/admin/fake-members/config',{
   fake_members_enabled:1,
   fake_members_count:target,
   fake_members_auto_retire:wrap.querySelector('#fm-retire').checked?1:0
  });

  genBtn.disabled=true;
  var prog=wrap.querySelector('#fm-progress');
  var progText=wrap.querySelector('#fm-prog-text');
  var progPct=wrap.querySelector('#fm-prog-pct');
  var progBar=wrap.querySelector('#fm-prog-bar');
  prog.style.display='block';

  var created=0;
  var batches=Math.ceil(needed/10);
  for(var i=0;i<batches;i++){
   var batchSize=Math.min(10,needed-created);
   progText.textContent='Batch '+(i+1)+'/'+batches+' ('+batchSize+' Profile)...';
   progPct.textContent=Math.round(created/needed*100)+'%';
   progBar.style.width=Math.round(created/needed*100)+'%';

   try{
    var r=await API.post('/admin/fake-members/generate',{count:batchSize});
    if(r?.created?.length)created+=r.created.length;
   }catch(e){
    progText.textContent='Fehler bei Batch '+(i+1)+' — weiter...';
    await new Promise(function(r){setTimeout(r,1000);});
   }
   // Small delay between batches
   if(i<batches-1)await new Promise(function(r){setTimeout(r,500);});
  }

  progPct.textContent='100%';
  progBar.style.width='100%';
  progText.textContent='&#10003; '+created+' neue Profile erstellt!';
  Toast.success(created+' Fake Members generiert!');
  genBtn.disabled=false;
  currentTotal+=created;
  refreshMembers(wrap);
  setTimeout(function(){prog.style.display='none';},4000);
 };

 bindCardEvents(wrap);
}

function bindCardEvents(wrap){
 var grid=wrap.querySelector('#fm-grid');
 if(grid)grid.onclick=async function(e){
  var togBtn=e.target.closest('.fm-toggle');
  var delBtn=e.target.closest('.fm-delete');
  if(!togBtn&&!delBtn)return;
  var card=e.target.closest('.fm-card');
  if(!card)return;
  var id=card.dataset.id;
  if(togBtn){await API.patch('/admin/fake-members/'+id+'/toggle');refreshMembers(wrap);}
  if(delBtn){if(!confirm('Profil l\u00f6schen?'))return;await API.delete('/admin/fake-members/'+id);refreshMembers(wrap);}
 };
 var delAll=wrap.querySelector('#fm-delete-all');
 if(delAll)delAll.onclick=async function(){
  if(!confirm('ALLE Fake-Profile l\u00f6schen? Das kann nicht r\u00fcckg\u00e4ngig gemacht werden.'))return;
  delAll.disabled=true;delAll.textContent='L\u00f6sche...';
  await API.post('/admin/fake-members/delete-all');
  refreshMembers(wrap);
 };
}

async function refreshMembers(wrap){
 var r=await API.get('/admin/fake-members');
 if(!r)return;
 var members=r.members||[];
 var mDiv=wrap.querySelector('#fm-members');
 if(mDiv){mDiv.innerHTML=renderMemberList(members);bindCardEvents(wrap);}
 var stats=wrap.querySelector('#fm-stats');
 if(stats)stats.innerHTML=(r.active||0)+'/'+(r.total||0)+' aktiv &middot; '+(r.activities_7d||0)+' Aktionen (7T)';
}

// Poll for autopost page
setInterval(function(){
 if(!document.querySelector('#ap-save')||document.querySelector('#fm-section'))return;
 var container=document.querySelector('#ap-save').closest('[data-page]')||document.querySelector('#ap-save').closest('.page-content')||document.querySelector('#ap-save').parentElement;
 if(container)injectSection(container);
},1000);
})();
