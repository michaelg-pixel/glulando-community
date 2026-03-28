/**
 * admin-fake-members.js v4.0
 * v4.0: Writing-Style im Modal, Credit-Kosten vor Generierung, writing_style data
 * v3.1: Avatar preview + refresh
 */
(function(){
'use strict';
var PERSONAS={motivator:{l:'Motivator',i:'&#128170;',c:'#22c55e'},questioner:{l:'Fragensteller',i:'&#10067;',c:'#3b82f6'},expert:{l:'Experte',i:'&#127891;',c:'#8b5cf6'},newbie:{l:'Neuling',i:'&#128075;',c:'#f59e0b'},storyteller:{l:'Erz&auml;hler',i:'&#128214;',c:'#ec4899'},challenger:{l:'Challenger',i:'&#127942;',c:'#ef4444'}};
var COUNT_OPTIONS=[5,10,20,30,50,75,100,150,200];
var creditCost=1;

var sty=document.createElement('style');sty.textContent=
'.fm-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;animation:fmFI .2s}'+
'.fm-modal{background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:400px;padding:24px 20px 20px;position:relative;animation:fmSU .25s;max-height:90vh;overflow-y:auto}'+
'.fm-modal-close{position:absolute;top:10px;right:14px;background:none;border:none;font-size:20px;color:#94a3b8;cursor:pointer}'+
'@keyframes fmFI{from{opacity:0}to{opacity:1}}@keyframes fmSU{from{transform:translateY(16px);opacity:0}to{transform:translateY(0);opacity:1}}'+
'@media(max-width:480px){.fm-modal{max-width:100%;border-radius:12px;padding:20px 16px 16px}}';
document.head.appendChild(sty);

function tog(id,label,sub,checked){
 return '<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border)"><div style="flex:1;min-width:0"><div style="font-weight:600;font-size:14px">'+label+'</div><div class="text-sm text-muted">'+sub+'</div></div><label style="position:relative;width:44px;height:24px;cursor:pointer;flex-shrink:0"><input type="checkbox" id="'+id+'" style="opacity:0;width:0;height:0"'+(checked?' checked':'')+'><span class="tog-bg" style="position:absolute;inset:0;background:'+(checked?'var(--primary)':'#ccc')+';border-radius:12px;transition:.3s"></span><span class="tog-dot" style="position:absolute;top:2px;left:'+(checked?'22px':'2px')+';width:20px;height:20px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></span></label></div>';
}

function memberCard(m){
 var p=PERSONAS[m.persona_type]||PERSONAS.motivator;
 var ini=H.esc((m.display_name||'??').substring(0,2));
 var avUrl=H.esc(m.avatar_url||'');
 return '<div class="fm-card" data-id="'+m.id+'" data-name="'+H.esc(m.display_name||'')+'" data-bio="'+H.esc(m.bio||'')+'" data-style="'+H.esc(m.writing_style||'')+'" data-persona="'+H.esc(m.persona_type||'motivator')+'" data-avatar="'+avUrl+'" style="padding:10px;border:1px solid var(--border);border-radius:10px;background:'+(m.is_active?'transparent':'rgba(0,0,0,.03)')+';opacity:'+(m.is_active?'1':'.5')+';display:flex;align-items:center;gap:8px;cursor:pointer;transition:box-shadow .2s" onmouseover="this.style.boxShadow=\'0 2px 8px rgba(0,0,0,.08)\'" onmouseout="this.style.boxShadow=\'none\'">'+
  '<img src="'+avUrl+'" style="width:36px;height:36px;border-radius:50%;object-fit:cover;flex-shrink:0" onerror="this.outerHTML=\'<div style=\\\'width:36px;height:36px;border-radius:50%;background:'+p.c+';display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:13px;flex-shrink:0\\\'>'+ini+'</div>\'">'+
  '<div style="flex:1;min-width:0">'+
   '<div style="font-weight:600;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+H.esc(m.display_name)+' <span style="font-size:10px;padding:1px 5px;border-radius:3px;background:'+p.c+'18;color:'+p.c+';font-weight:600;vertical-align:middle">'+p.l+'</span></div>'+
   '<div class="text-sm text-muted" style="font-size:11px;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical">'+(m.bio?H.esc(m.bio):'<em style="color:#ccc">Keine Bio</em>')+'</div>'+
   (m.writing_style?'<div style="font-size:10px;color:#8b5cf6;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">&#9998; '+H.esc(m.writing_style)+'</div>':'')+
  '</div>'+
  '<button class="btn btn-ghost btn-sm fm-toggle" style="padding:2px 6px;font-size:12px" title="'+(m.is_active?'Deaktivieren':'Aktivieren')+'">'+(m.is_active?'&#9899;':'&#9898;')+'</button>'+
  '<button class="btn btn-ghost btn-sm fm-delete" style="padding:2px 6px;font-size:12px;color:#ef4444" title="L&ouml;schen">&#128465;</button>'+
 '</div>';
}

function openEditModal(card,wrap){
 var id=card.dataset.id,name=card.dataset.name,bio=card.dataset.bio,wstyle=card.dataset.style||'',persona=card.dataset.persona,avatar=card.dataset.avatar;
 document.querySelector('.fm-overlay')?.remove();
 var ov=document.createElement('div');ov.className='fm-overlay';
 var pOpts=Object.entries(PERSONAS).map(function(e){return '<option value="'+e[0]+'"'+(e[0]===persona?' selected':'')+'>'+e[1].i+' '+e[1].l+'</option>';}).join('');
 ov.innerHTML='<div class="fm-modal"><button class="fm-modal-close">&times;</button>'+
  '<div style="text-align:center;margin-bottom:16px">'+
   '<img id="fm-edit-av" src="'+H.esc(avatar)+'" style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:3px solid var(--border)" onerror="this.style.display=\'none\'">'+
   '<div style="margin-top:8px"><button class="btn btn-ghost btn-sm" id="fm-edit-refresh-av" style="font-size:12px">&#127922; Neues Avatar w&uuml;rfeln</button></div>'+
  '</div>'+
  '<div class="form-group" style="margin-bottom:10px"><label class="form-label">Name</label><input class="form-input" id="fm-edit-name" value="'+H.esc(name)+'" maxlength="100"></div>'+
  '<div class="form-group" style="margin-bottom:10px"><label class="form-label">Persona</label><select class="form-input" id="fm-edit-persona">'+pOpts+'</select></div>'+
  '<div class="form-group" style="margin-bottom:10px"><label class="form-label">Bio</label><textarea class="form-textarea" id="fm-edit-bio" rows="2" maxlength="500" placeholder="Kurze Bio..." style="resize:vertical">'+H.esc(bio)+'</textarea></div>'+
  '<div class="form-group" style="margin-bottom:12px"><label class="form-label">&#9998; Schreibstil</label><textarea class="form-textarea" id="fm-edit-style" rows="2" maxlength="500" placeholder="z.B. benutzt viele Emojis, schreibt kurz und motivierend..." style="resize:vertical">'+H.esc(wstyle)+'</textarea><div class="text-sm text-muted" style="margin-top:2px">Bestimmt wie Posts &amp; Kommentare dieses Members klingen</div></div>'+
  '<div style="padding:8px 12px;background:rgba(59,130,246,.06);border:1px solid rgba(59,130,246,.15);border-radius:8px;font-size:12px;color:#3b82f6;margin-bottom:16px">&#128274; Keine Gruppenanfragen oder privaten Gruppen.</div>'+
  '<div style="display:flex;gap:8px"><button class="btn btn-primary" id="fm-edit-save" style="flex:1">Speichern</button><button class="btn btn-ghost" id="fm-edit-cancel">Abbrechen</button></div>'+
 '</div>';
 document.body.appendChild(ov);
 ov.addEventListener('click',function(e){if(e.target===ov)ov.remove();});
 ov.querySelector('.fm-modal-close').onclick=function(){ov.remove();};
 ov.querySelector('#fm-edit-cancel').onclick=function(){ov.remove();};

 ov.querySelector('#fm-edit-refresh-av').onclick=async function(){
  var btn=this;btn.disabled=true;btn.textContent='W\u00fcrfle...';
  var r=await API.patch('/admin/fake-members/'+id,{refresh_avatar:true});
  if(r){Toast.success('Neues Avatar!');btn.textContent='\u2713';refreshMembers(wrap);
   var fresh=await API.get('/admin/fake-members');
   var fm=(fresh?.members||[]).find(function(m){return String(m.id)===String(id);});
   if(fm){var img=ov.querySelector('#fm-edit-av');if(img){img.src=fm.avatar_url||'';img.style.display='';}}
  }
  btn.disabled=false;setTimeout(function(){btn.textContent='&#127922; Neues Avatar w\u00fcrfeln';},2000);
 };

 ov.querySelector('#fm-edit-save').onclick=async function(){
  var btn=this;btn.disabled=true;btn.textContent='...';
  var payload={display_name:ov.querySelector('#fm-edit-name').value.trim(),bio:ov.querySelector('#fm-edit-bio').value,writing_style:ov.querySelector('#fm-edit-style').value,persona_type:ov.querySelector('#fm-edit-persona').value};
  if(!payload.display_name){Toast.error('Name darf nicht leer sein');btn.disabled=false;btn.textContent='Speichern';return;}
  var r=await API.patch('/admin/fake-members/'+id,payload);
  if(r){Toast.success('Profil aktualisiert!');ov.remove();refreshMembers(wrap);}
  else{btn.disabled=false;btn.textContent='Speichern';}
 };
}

function injectSection(container){
 Promise.all([API.get('/admin/fake-members/config'),API.get('/admin/fake-members')]).then(function(res){
  var cfg=res[0]?.config||{};var data=res[1]||{};var members=data.members||[];
  var total=data.total||0;var active=data.active||0;
  creditCost=cfg.credit_cost_per_member||1;
  var wrap=document.createElement('div');wrap.id='fm-section';wrap.style.marginTop='24px';
  wrap.innerHTML=
   '<div class="card mb-4"><div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px"><h3 style="margin:0">&#129302; Community Seeding</h3>'+
   '<span class="text-sm text-muted" id="fm-stats">'+active+'/'+total+' aktiv &middot; '+(data.activities_7d||0)+' Aktionen (7T)</span></div>'+
   '<div class="card-body">'+
    tog('fm-enabled','Fake Members aktivieren','KI-Phantom-Nutzer mit eigenem Schreibstil &amp; gemischten Avataren',cfg.fake_members_enabled)+
    '<div id="fm-config" style="'+(cfg.fake_members_enabled?'':'display:none')+'">'+
     '<div style="margin-top:14px"><label class="form-label">Wie viele Fake Members?</label>'+
     '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">'+
      '<select class="form-input" id="fm-count" style="max-width:160px" onchange="document.getElementById(\'fm-cost-info\').textContent=\'Kosten: \'+(Math.max(0,this.value-'+total+'))+\' Credits\'">'+COUNT_OPTIONS.map(function(n){return '<option value="'+n+'"'+(n==(cfg.fake_members_count||5)?' selected':'')+'>'+n+' Members</option>';}).join('')+'</select>'+
      '<button class="btn btn-primary btn-sm" id="fm-generate" style="white-space:nowrap">&#9889; Generieren</button>'+
     '</div>'+
     '<div class="text-sm text-muted" style="margin-top:4px"><span id="fm-cost-info">&#128142; '+creditCost+' Credit pro Profil</span> &middot; Jedes mit eigenem Schreibstil</div></div>'+
     '<div id="fm-progress" style="display:none;margin-top:12px">'+
      '<div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:4px"><span id="fm-prog-text">Generiere...</span><span id="fm-prog-pct">0%</span></div>'+
      '<div style="height:6px;background:var(--border);border-radius:3px;overflow:hidden"><div id="fm-prog-bar" style="height:100%;width:0%;background:var(--primary);border-radius:3px;transition:width .3s"></div></div></div>'+
     '<div style="margin-top:12px">'+tog('fm-retire','Auto-R&uuml;ckzug','Reduziert Fakes automatisch wenn genug echte Members aktiv sind',cfg.fake_members_auto_retire)+'</div>'+
     '<button class="btn btn-ghost btn-sm" id="fm-save-cfg" style="margin-top:12px">Einstellungen speichern</button>'+
     '<div style="margin-top:14px;padding:10px 14px;background:rgba(59,130,246,.05);border:1px solid rgba(59,130,246,.12);border-radius:10px;font-size:13px;color:#3b82f6">&#128274; Keine Gruppenanfragen/private Gruppen. Klicke auf ein Profil zum Bearbeiten (Bio, Schreibstil, Avatar).</div>'+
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
 if(retCb)retCb.onchange=function(){var bg=retCb.parentElement.querySelector('.tog-bg'),dot=retCb.parentElement.querySelector('.tog-dot');if(bg)bg.style.background=retCb.checked?'var(--primary)':'#ccc';if(dot)dot.style.left=retCb.checked?'22px':'2px';};
 var saveBtn=wrap.querySelector('#fm-save-cfg');
 if(saveBtn)saveBtn.onclick=async function(){saveBtn.disabled=true;saveBtn.textContent='...';await API.post('/admin/fake-members/config',{fake_members_enabled:wrap.querySelector('#fm-enabled').checked?1:0,fake_members_count:parseInt(wrap.querySelector('#fm-count').value)||5,fake_members_auto_retire:wrap.querySelector('#fm-retire').checked?1:0});Toast.success('Gespeichert!');saveBtn.disabled=false;saveBtn.textContent='Einstellungen speichern';};
 var genBtn=wrap.querySelector('#fm-generate');
 if(genBtn)genBtn.onclick=async function(){
  var target=parseInt(wrap.querySelector('#fm-count').value)||5;var needed=Math.max(0,target-currentTotal);
  if(needed===0){Toast.success('Bereits '+currentTotal+' Profile vorhanden!');return;}
  var totalCr=needed*creditCost;
  if(!confirm(needed+' Profile generieren?\n\nKosten: '+totalCr+' Credits ('+creditCost+' pro Profil)'))return;
  await API.post('/admin/fake-members/config',{fake_members_enabled:1,fake_members_count:target,fake_members_auto_retire:wrap.querySelector('#fm-retire').checked?1:0});
  genBtn.disabled=true;var prog=wrap.querySelector('#fm-progress'),progText=wrap.querySelector('#fm-prog-text'),progPct=wrap.querySelector('#fm-prog-pct'),progBar=wrap.querySelector('#fm-prog-bar');prog.style.display='block';
  var created=0,batches=Math.ceil(needed/10);
  for(var i=0;i<batches;i++){var bs=Math.min(10,needed-created);progText.textContent='Batch '+(i+1)+'/'+batches+' ('+bs+' Profile)...';progPct.textContent=Math.round(created/needed*100)+'%';progBar.style.width=Math.round(created/needed*100)+'%';
   try{var r=await API.post('/admin/fake-members/generate',{count:bs});if(r?.created?.length)created+=r.created.length;
    if(r?.error&&r.error.indexOf('Credits')!==-1){Toast.error(r.message||'Nicht genug Credits');break;}}
   catch(e){var msg=e?.message||'';if(msg.indexOf('402')!==-1||msg.indexOf('Credits')!==-1){Toast.error('Nicht genug Credits');break;}
    progText.textContent='Fehler bei Batch '+(i+1);await new Promise(function(r){setTimeout(r,1000);});}
   if(i<batches-1)await new Promise(function(r){setTimeout(r,500);});}
  progPct.textContent='100%';progBar.style.width='100%';progText.textContent='\u2713 '+created+' Profile! ('+(created*creditCost)+' Credits)';
  if(created>0)Toast.success(created+' Fake Members generiert!');genBtn.disabled=false;currentTotal+=created;refreshMembers(wrap);setTimeout(function(){prog.style.display='none';},5000);
 };
 bindCardEvents(wrap);
}

function bindCardEvents(wrap){
 var grid=wrap.querySelector('#fm-grid');
 if(grid)grid.onclick=async function(e){
  var togBtn=e.target.closest('.fm-toggle'),delBtn=e.target.closest('.fm-delete'),card=e.target.closest('.fm-card');
  if(!card)return;var id=card.dataset.id;
  if(togBtn){e.stopPropagation();await API.patch('/admin/fake-members/'+id+'/toggle');refreshMembers(wrap);return;}
  if(delBtn){e.stopPropagation();if(!confirm('Profil l\u00f6schen?'))return;await API.delete('/admin/fake-members/'+id);refreshMembers(wrap);return;}
  openEditModal(card,wrap);
 };
 var delAll=wrap.querySelector('#fm-delete-all');
 if(delAll)delAll.onclick=async function(){if(!confirm('ALLE Fake-Profile l\u00f6schen?'))return;delAll.disabled=true;delAll.textContent='L\u00f6sche...';await API.post('/admin/fake-members/delete-all');refreshMembers(wrap);};
}

async function refreshMembers(wrap){
 var r=await API.get('/admin/fake-members');if(!r)return;
 var mDiv=wrap.querySelector('#fm-members');
 if(mDiv){mDiv.innerHTML=renderMemberList(r.members||[]);bindCardEvents(wrap);}
 var stats=wrap.querySelector('#fm-stats');
 if(stats)stats.innerHTML=(r.active||0)+'/'+(r.total||0)+' aktiv &middot; '+(r.activities_7d||0)+' Aktionen (7T)';
}

setInterval(function(){
 if(!document.querySelector('#ap-save')||document.querySelector('#fm-section'))return;
 var c=document.querySelector('#ap-save').closest('[data-page]')||document.querySelector('#ap-save').closest('.page-content')||document.querySelector('#ap-save').parentElement;
 if(c)injectSection(c);
},1000);
})();
