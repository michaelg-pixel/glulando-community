/**
 * admin-fake-members.js v4.3
 * v4.3: FIX — robust refresh via document.getElementById, safe data attrs, auto-scroll
 * v4.2: Rotating status messages
 */
(function(){
'use strict';
var PERSONAS={motivator:{l:'Motivator',i:'&#128170;',c:'#22c55e'},questioner:{l:'Fragensteller',i:'&#10067;',c:'#3b82f6'},expert:{l:'Experte',i:'&#127891;',c:'#8b5cf6'},newbie:{l:'Neuling',i:'&#128075;',c:'#f59e0b'},storyteller:{l:'Erz&auml;hler',i:'&#128214;',c:'#ec4899'},challenger:{l:'Challenger',i:'&#127942;',c:'#ef4444'}};
var COUNT_OPTIONS=[5,10,20,30,50,75,100,150,200];
var creditCost=1;
var _allMembers=[];// Cache for edit modal
var STATUS_MSGS=[
 '&#129302; KI erstellt einzigartige Pers\u00f6nlichkeiten...',
 '&#9998; Schreibstile werden generiert...',
 '&#127912; Avatare werden zusammengestellt...',
 '&#128100; Bios werden geschrieben...',
 '&#127891; Personas werden zugewiesen...',
 '&#128172; Jedes Profil bekommt seinen eigenen Charakter...',
 '&#128640; Community-Mitglieder erwachen zum Leben...',
 '&#127775; Fast geschafft \u2014 letzte Profile werden erstellt...',
 '&#128161; Interessen und Hobbys werden verteilt...',
 '&#127793; Deine Community w\u00e4chst...'
];

var sty=document.createElement('style');sty.textContent=
'.fm-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;animation:fmFI .2s}'+
'.fm-modal{background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:400px;padding:24px 20px 20px;position:relative;animation:fmSU .25s;max-height:90vh;overflow-y:auto}'+
'.fm-modal-close{position:absolute;top:10px;right:14px;background:none;border:none;font-size:20px;color:#94a3b8;cursor:pointer}'+
'.fm-status{font-size:13px;color:var(--primary);margin-top:8px;min-height:20px;transition:opacity .3s}'+
'@keyframes fmFI{from{opacity:0}to{opacity:1}}@keyframes fmSU{from{transform:translateY(16px);opacity:0}to{transform:translateY(0);opacity:1}}'+
'@media(max-width:480px){.fm-modal{max-width:100%;border-radius:12px;padding:20px 16px 16px}}';
document.head.appendChild(sty);

function tog(id,label,sub,checked){
 return '<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border)"><div style="flex:1;min-width:0"><div style="font-weight:600;font-size:14px">'+label+'</div><div class="text-sm text-muted">'+sub+'</div></div><label style="position:relative;width:44px;height:24px;cursor:pointer;flex-shrink:0"><input type="checkbox" id="'+id+'" style="opacity:0;width:0;height:0"'+(checked?' checked':'')+'><span class="tog-bg" style="position:absolute;inset:0;background:'+(checked?'var(--primary)':'#ccc')+';border-radius:12px;transition:.3s"></span><span class="tog-dot" style="position:absolute;top:2px;left:'+(checked?'22px':'2px')+';width:20px;height:20px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></span></label></div>';
}

function memberCard(m){
 var p=PERSONAS[m.persona_type]||PERSONAS.motivator;var ini=H.esc((m.display_name||'??').substring(0,2));var avUrl=H.esc(m.avatar_url||'');
 // Use only data-id, fetch full data from _allMembers cache on click
 return '<div class="fm-card" data-id="'+m.id+'" style="padding:10px;border:1px solid var(--border);border-radius:10px;background:'+(m.is_active?'transparent':'rgba(0,0,0,.03)')+';opacity:'+(m.is_active?'1':'.5')+';display:flex;align-items:center;gap:8px;cursor:pointer;transition:box-shadow .2s" onmouseover="this.style.boxShadow=\'0 2px 8px rgba(0,0,0,.08)\'" onmouseout="this.style.boxShadow=\'none\'">'+
  '<img src="'+avUrl+'" style="width:36px;height:36px;border-radius:50%;object-fit:cover;flex-shrink:0" onerror="this.outerHTML=\'<div style=\\\'width:36px;height:36px;border-radius:50%;background:'+p.c+';display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:13px;flex-shrink:0\\\'>'+ini+'</div>\'">'+
  '<div style="flex:1;min-width:0"><div style="font-weight:600;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+H.esc(m.display_name)+' <span style="font-size:10px;padding:1px 5px;border-radius:3px;background:'+p.c+'18;color:'+p.c+';font-weight:600;vertical-align:middle">'+p.l+'</span></div>'+
   '<div class="text-sm text-muted" style="font-size:11px;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical">'+(m.bio?H.esc(m.bio):'<em style="color:#ccc">Keine Bio</em>')+'</div>'+
   (m.writing_style?'<div style="font-size:10px;color:#8b5cf6;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">&#9998; '+H.esc(m.writing_style)+'</div>':'')+
  '</div>'+
  '<button class="btn btn-ghost btn-sm fm-toggle" style="padding:2px 6px;font-size:12px">'+(m.is_active?'&#9899;':'&#9898;')+'</button>'+
  '<button class="btn btn-ghost btn-sm fm-delete" style="padding:2px 6px;font-size:12px;color:#ef4444">&#128465;</button></div>';
}

function openEditModal(memberId){
 var m=_allMembers.find(function(x){return String(x.id)===String(memberId);});
 if(!m)return;
 var id=m.id,name=m.display_name||'',bio=m.bio||'',wstyle=m.writing_style||'',persona=m.persona_type||'motivator',avatar=m.avatar_url||'';
 document.querySelector('.fm-overlay')?.remove();
 var ov=document.createElement('div');ov.className='fm-overlay';
 var pOpts=Object.entries(PERSONAS).map(function(e){return '<option value="'+e[0]+'"'+(e[0]===persona?' selected':'')+'>'+e[1].i+' '+e[1].l+'</option>';}).join('');
 ov.innerHTML='<div class="fm-modal"><button class="fm-modal-close">&times;</button>'+
  '<div style="text-align:center;margin-bottom:16px"><img id="fm-edit-av" src="'+H.esc(avatar)+'" style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:3px solid var(--border)" onerror="this.style.display=\'none\'"><div style="margin-top:8px"><button class="btn btn-ghost btn-sm" id="fm-edit-refresh-av" style="font-size:12px">&#127922; Neues Avatar</button></div></div>'+
  '<div class="form-group" style="margin-bottom:10px"><label class="form-label">Name</label><input class="form-input" id="fm-edit-name" value="'+H.esc(name)+'" maxlength="100"></div>'+
  '<div class="form-group" style="margin-bottom:10px"><label class="form-label">Persona</label><select class="form-input" id="fm-edit-persona">'+pOpts+'</select></div>'+
  '<div class="form-group" style="margin-bottom:10px"><label class="form-label">Bio</label><textarea class="form-textarea" id="fm-edit-bio" rows="2" maxlength="500" placeholder="Kurze Bio..." style="resize:vertical">'+H.esc(bio)+'</textarea></div>'+
  '<div class="form-group" style="margin-bottom:12px"><label class="form-label">&#9998; Schreibstil</label><textarea class="form-textarea" id="fm-edit-style" rows="2" maxlength="500" placeholder="z.B. viele Emojis, kurz..." style="resize:vertical">'+H.esc(wstyle)+'</textarea><div class="text-sm text-muted" style="margin-top:2px">Bestimmt wie Posts &amp; Kommentare klingen</div></div>'+
  '<div style="display:flex;gap:8px"><button class="btn btn-primary" id="fm-edit-save" style="flex:1">Speichern</button><button class="btn btn-ghost" id="fm-edit-cancel">Abbrechen</button></div></div>';
 document.body.appendChild(ov);
 ov.addEventListener('click',function(e){if(e.target===ov)ov.remove();});
 ov.querySelector('.fm-modal-close').onclick=function(){ov.remove();};
 ov.querySelector('#fm-edit-cancel').onclick=function(){ov.remove();};
 ov.querySelector('#fm-edit-refresh-av').onclick=async function(){
  var btn=this;btn.disabled=true;btn.textContent='...';
  var r=await API.patch('/admin/fake-members/'+id,{refresh_avatar:true});
  if(r){Toast.success('Neues Avatar!');await refreshMembers();
   var fm=_allMembers.find(function(x){return String(x.id)===String(id);});
   if(fm){var img=ov.querySelector('#fm-edit-av');if(img){img.src=fm.avatar_url||'';img.style.display='';}}}
  btn.disabled=false;btn.textContent='&#127922; Neues Avatar';};
 ov.querySelector('#fm-edit-save').onclick=async function(){
  var btn=this;btn.disabled=true;btn.textContent='...';
  var payload={display_name:ov.querySelector('#fm-edit-name').value.trim(),bio:ov.querySelector('#fm-edit-bio').value,writing_style:ov.querySelector('#fm-edit-style').value,persona_type:ov.querySelector('#fm-edit-persona').value};
  if(!payload.display_name){Toast.error('Name darf nicht leer sein');btn.disabled=false;btn.textContent='Speichern';return;}
  var r=await API.patch('/admin/fake-members/'+id,payload);
  if(r){Toast.success('Aktualisiert!');ov.remove();refreshMembers();}else{btn.disabled=false;btn.textContent='Speichern';}};
}

function injectSection(container){
 Promise.all([API.get('/admin/fake-members/config'),API.get('/admin/fake-members')]).then(function(res){
  var cfg=res[0]?.config||{};var data=res[1]||{};var members=data.members||[];
  _allMembers=members;
  var total=data.total||0;var active=data.active||0;var realActive=data.real_active_members||0;
  creditCost=cfg.credit_cost_per_member||1;
  var retireThreshold=cfg.fake_members_retire_threshold||10;
  var minActive=cfg.fake_members_min_active??5;
  var wrap=document.createElement('div');wrap.id='fm-section';wrap.style.marginTop='24px';
  wrap.innerHTML=
   '<div class="card mb-4"><div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px"><h3 style="margin:0">&#129302; Community Seeding</h3>'+
   '<span class="text-sm text-muted" id="fm-stats">'+active+'/'+total+' aktiv &middot; '+realActive+' echte Members &middot; '+(data.activities_7d||0)+' Aktionen (7T)</span></div>'+
   '<div class="card-body">'+
    tog('fm-enabled','Fake Members aktivieren','KI-Phantom-Nutzer mit eigenem Schreibstil &amp; gemischten Avataren',cfg.fake_members_enabled)+
    '<div id="fm-config" style="'+(cfg.fake_members_enabled?'':'display:none')+'">'+
     '<div style="margin-top:14px"><label class="form-label">Wie viele Fake Members?</label>'+
     '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">'+
      '<select class="form-input" id="fm-count" style="max-width:160px">'+COUNT_OPTIONS.map(function(n){return '<option value="'+n+'"'+(n==(cfg.fake_members_count||5)?' selected':'')+'>'+n+' Members</option>';}).join('')+'</select>'+
      '<button class="btn btn-primary btn-sm" id="fm-generate" style="white-space:nowrap">&#9889; Generieren</button></div>'+
     '<div class="text-sm text-muted" style="margin-top:4px">&#128142; '+creditCost+' Credit pro Profil &middot; Jedes mit eigenem Schreibstil</div></div>'+
     '<div id="fm-progress" style="display:none;margin-top:12px">'+
      '<div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:4px"><span id="fm-prog-text">Generiere...</span><span id="fm-prog-pct">0%</span></div>'+
      '<div style="height:6px;background:var(--border);border-radius:3px;overflow:hidden"><div id="fm-prog-bar" style="height:100%;width:0%;background:var(--primary);border-radius:3px;transition:width .3s"></div></div>'+
      '<div class="fm-status" id="fm-status"></div>'+
     '</div>'+
     '<div style="margin-top:14px">'+tog('fm-retire','Auto-R&uuml;ckzug','Fake Members ziehen sich graduell zur&uuml;ck wenn echte Members aktiv werden',cfg.fake_members_auto_retire)+'</div>'+
     '<div id="fm-retire-opts" style="'+(cfg.fake_members_auto_retire?'':'display:none')+';margin-top:10px;padding:12px 14px;background:var(--bg,#f8fafc);border-radius:10px;border:1px solid var(--border)">'+
      '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">'+
       '<div class="form-group" style="margin:0"><label class="form-label" style="font-size:12px">R&uuml;ckzug ab ... echten Members</label><input class="form-input" type="number" id="fm-threshold" value="'+retireThreshold+'" min="3" max="100" style="font-size:13px"></div>'+
       '<div class="form-group" style="margin:0"><label class="form-label" style="font-size:12px">Mindestens ... Fakes behalten</label><input class="form-input" type="number" id="fm-min-active" value="'+minActive+'" min="0" max="50" style="font-size:13px"></div>'+
      '</div>'+
      '<div class="text-sm text-muted" style="margin-top:6px">Aktuell <strong>'+realActive+'</strong> echte aktive Members (Login &lt; 14 Tage).</div>'+
     '</div>'+
     '<button class="btn btn-ghost btn-sm" id="fm-save-cfg" style="margin-top:12px">Einstellungen speichern</button>'+
     '<div style="margin-top:14px;padding:10px 14px;background:rgba(59,130,246,.05);border:1px solid rgba(59,130,246,.12);border-radius:10px;font-size:13px;color:#3b82f6">&#128274; Keine Gruppenanfragen/private Gruppen. Klicke auf ein Profil zum Bearbeiten.</div>'+
     '<div id="fm-members" style="margin-top:16px">'+renderMemberList(members)+'</div>'+
    '</div></div></div>';
  container.appendChild(wrap);bindEvents(wrap,total);
 }).catch(function(e){console.error('[FakeMembers]',e);});
}

function renderMemberList(members){
 if(!members.length)return '<div class="text-sm text-muted" style="text-align:center;padding:20px">Noch keine Fake Members.</div>';
 return '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px"><span style="font-weight:600;font-size:14px">'+members.length+' Profile <span class="text-sm text-muted" style="font-weight:400">(Klick = bearbeiten)</span></span><button class="btn btn-ghost btn-sm" id="fm-delete-all" style="color:#ef4444;font-size:12px">Alle l&ouml;schen</button></div>'+
  '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:6px" id="fm-grid">'+members.map(memberCard).join('')+'</div>';
}

function bindEvents(wrap,currentTotal){
 var enCb=wrap.querySelector('#fm-enabled');
 if(enCb)enCb.onchange=function(){var bg=enCb.parentElement.querySelector('.tog-bg'),dot=enCb.parentElement.querySelector('.tog-dot');if(bg)bg.style.background=enCb.checked?'var(--primary)':'#ccc';if(dot)dot.style.left=enCb.checked?'22px':'2px';wrap.querySelector('#fm-config').style.display=enCb.checked?'':'none';};
 var retCb=wrap.querySelector('#fm-retire');
 if(retCb)retCb.onchange=function(){var bg=retCb.parentElement.querySelector('.tog-bg'),dot=retCb.parentElement.querySelector('.tog-dot');if(bg)bg.style.background=retCb.checked?'var(--primary)':'#ccc';if(dot)dot.style.left=retCb.checked?'22px':'2px';
  var opts=document.getElementById('fm-retire-opts');if(opts)opts.style.display=retCb.checked?'':'none';};
 var saveBtn=wrap.querySelector('#fm-save-cfg');
 if(saveBtn)saveBtn.onclick=async function(){saveBtn.disabled=true;saveBtn.textContent='...';
  await API.post('/admin/fake-members/config',{
   fake_members_enabled:document.getElementById('fm-enabled')?.checked?1:0,
   fake_members_count:parseInt(document.getElementById('fm-count')?.value)||5,
   fake_members_auto_retire:document.getElementById('fm-retire')?.checked?1:0,
   fake_members_retire_threshold:parseInt(document.getElementById('fm-threshold')?.value)||10,
   fake_members_min_active:parseInt(document.getElementById('fm-min-active')?.value??5)
  });
  Toast.success('Gespeichert!');saveBtn.disabled=false;saveBtn.textContent='Einstellungen speichern';};
 var genBtn=wrap.querySelector('#fm-generate');
 if(genBtn)genBtn.onclick=async function(){
  var target=parseInt(document.getElementById('fm-count')?.value)||5;var needed=Math.max(0,target-currentTotal);
  if(needed===0){Toast.success('Bereits '+currentTotal+' Profile vorhanden!');return;}
  if(!confirm(needed+' Profile generieren?\nKosten: '+(needed*creditCost)+' Credits'))return;
  genBtn.disabled=true;
  var prog=document.getElementById('fm-progress'),progText=document.getElementById('fm-prog-text'),progPct=document.getElementById('fm-prog-pct'),progBar=document.getElementById('fm-prog-bar'),statusEl=document.getElementById('fm-status');
  if(prog)prog.style.display='block';
  var msgIdx=0;
  if(statusEl)statusEl.innerHTML=STATUS_MSGS[0];
  var statusIv=setInterval(function(){msgIdx=(msgIdx+1)%STATUS_MSGS.length;if(statusEl){statusEl.style.opacity='0';setTimeout(function(){statusEl.innerHTML=STATUS_MSGS[msgIdx];statusEl.style.opacity='1';},300);}},3000);

  var created=0,batches=Math.ceil(needed/10);
  for(var i=0;i<batches;i++){
   var bs=Math.min(10,needed-created);
   if(progText)progText.textContent='Batch '+(i+1)+'/'+batches+' ('+bs+' Profile)...';
   if(progPct)progPct.textContent=Math.round(created/needed*100)+'%';
   if(progBar)progBar.style.width=Math.round(created/needed*100)+'%';
   try{var r=await API.post('/admin/fake-members/generate',{count:bs});if(r?.created?.length)created+=r.created.length;if(r?.error&&String(r.error).indexOf('Credits')!==-1){Toast.error('Nicht genug Credits');break;}}
   catch(e){if(String(e?.message||'').indexOf('402')!==-1){Toast.error('Nicht genug Credits');break;}if(progText)progText.textContent='Fehler Batch '+(i+1);await new Promise(function(resolve){setTimeout(resolve,1000);});}
   if(i<batches-1)await new Promise(function(resolve){setTimeout(resolve,500);});
  }
  clearInterval(statusIv);
  if(progPct)progPct.textContent='100%';
  if(progBar)progBar.style.width='100%';
  if(progText)progText.textContent='\u2713 '+created+' Profile erstellt! ('+(created*creditCost)+' Credits)';
  if(statusEl)statusEl.innerHTML='&#127881; Fertig \u2014 deine Community ist bereit!';
  if(created>0)Toast.success(created+' Fake Members generiert!');
  genBtn.disabled=false;currentTotal+=created;
  await refreshMembers();
  // Auto-scroll to members grid
  var grid=document.getElementById('fm-grid');
  if(grid)grid.scrollIntoView({behavior:'smooth',block:'start'});
  setTimeout(function(){if(prog)prog.style.display='none';},6000);
 };
 bindCardEvents();
}

function bindCardEvents(){
 var grid=document.getElementById('fm-grid');
 if(!grid)return;
 grid.onclick=async function(e){
  var togBtn=e.target.closest('.fm-toggle'),delBtn=e.target.closest('.fm-delete'),card=e.target.closest('.fm-card');if(!card)return;var id=card.dataset.id;
  if(togBtn){e.stopPropagation();await API.patch('/admin/fake-members/'+id+'/toggle');refreshMembers();return;}
  if(delBtn){e.stopPropagation();if(!confirm('L\u00f6schen?'))return;await API.delete('/admin/fake-members/'+id);refreshMembers();return;}
  openEditModal(id);
 };
 var delAll=document.getElementById('fm-delete-all');
 if(delAll)delAll.onclick=async function(){if(!confirm('ALLE l\u00f6schen?'))return;delAll.disabled=true;await API.post('/admin/fake-members/delete-all');refreshMembers();};
}

async function refreshMembers(){
 try{
  var r=await API.get('/admin/fake-members');
  if(!r){console.warn('[FM] refresh: no data');return;}
  var members=r.members||[];
  _allMembers=members;
  // Use document.getElementById for robustness
  var mDiv=document.getElementById('fm-members');
  if(mDiv){mDiv.innerHTML=renderMemberList(members);bindCardEvents();}
  var stats=document.getElementById('fm-stats');
  if(stats)stats.innerHTML=(r.active||0)+'/'+(r.total||0)+' aktiv &middot; '+(r.real_active_members||0)+' echte &middot; '+(r.activities_7d||0)+' Aktionen (7T)';
 }catch(e){console.error('[FM] refresh error:',e);}
}

setInterval(function(){
 if(!document.querySelector('#ap-save')||document.getElementById('fm-section'))return;
 var c=document.querySelector('#ap-save').closest('[data-page]')||document.querySelector('#ap-save').closest('.page-content')||document.querySelector('#ap-save').parentElement;
 if(c)injectSection(c);
},1000);
})();
