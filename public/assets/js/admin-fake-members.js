/**
 * admin-fake-members.js v5.2
 * v5.2: Credit-UI entfernt (Flat-Abo + BYOK) — Generieren-Confirm zeigt Anzahl, keine Kosten
 *       fal.ai Hinweis bleibt (echter Provider-Status), aber ohne Credit-Beträge
 * v5.1: KI-Portraits Toggle — realistische Profilbilder via fal.ai
 * v5.0: Länderspezifische Fake Members — Country Selector, bis 2000, Flaggen-Badges
 */
(function(){
'use strict';
var PERSONAS={motivator:{l:'Motivator',i:'&#128170;',c:'#22c55e'},questioner:{l:'Fragensteller',i:'&#10067;',c:'#3b82f6'},expert:{l:'Experte',i:'&#127891;',c:'#8b5cf6'},newbie:{l:'Neuling',i:'&#128075;',c:'#f59e0b'},storyteller:{l:'Erz\u00e4hler',i:'&#128214;',c:'#ec4899'},challenger:{l:'Challenger',i:'&#127942;',c:'#ef4444'}};
var COUNT_OPTIONS=[5,10,20,30,50,75,100,150,200,300,500,750,1000,1500,2000];
var _allMembers=[];var _countries={};var _countryFilter='ALL';
var STATUS_MSGS=['&#129302; KI erstellt Pers\u00f6nlichkeiten...','&#9998; Schreibstile werden generiert...','&#127912; Avatare werden zusammengestellt...','&#128247; KI-Portraits werden generiert...','&#128100; Bios werden geschrieben...','&#127891; Personas werden zugewiesen...','&#128172; Jedes Profil bekommt eigenen Charakter...','&#128640; Community-Mitglieder erwachen zum Leben...','&#127775; Fast geschafft...','&#128161; Interessen werden verteilt...','&#127793; Deine Community w\u00e4chst...'];

var sty=document.createElement('style');sty.textContent='.fm-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;animation:fmFI .2s}.fm-modal{background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:420px;padding:24px 20px 20px;position:relative;animation:fmSU .25s;max-height:90vh;overflow-y:auto}.fm-modal-close{position:absolute;top:10px;right:14px;background:none;border:none;font-size:20px;color:#94a3b8;cursor:pointer}.fm-status{font-size:13px;color:var(--primary);margin-top:8px;min-height:20px;transition:opacity .3s}.fm-country-badge{font-size:10px;padding:1px 5px;border-radius:3px;background:rgba(59,130,246,.08);color:#3b82f6;font-weight:600;margin-left:4px}.fm-filter-btn{padding:4px 10px;border-radius:6px;border:1px solid var(--border);background:transparent;font-size:12px;cursor:pointer;white-space:nowrap;transition:all .15s}.fm-filter-btn.active{background:var(--primary);color:#fff;border-color:var(--primary)}@keyframes fmFI{from{opacity:0}to{opacity:1}}@keyframes fmSU{from{transform:translateY(16px);opacity:0}to{transform:translateY(0);opacity:1}}@media(max-width:480px){.fm-modal{max-width:100%;border-radius:12px;padding:20px 16px 16px}}';
document.head.appendChild(sty);

function tog(id,label,sub,checked,disabled){return '<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border);'+(disabled?'opacity:.5':'')+'"><div style="flex:1;min-width:0"><div style="font-weight:600;font-size:14px">'+label+'</div><div class="text-sm text-muted">'+sub+'</div></div><label style="position:relative;width:44px;height:24px;cursor:'+(disabled?'not-allowed':'pointer')+';flex-shrink:0"><input type="checkbox" id="'+id+'" style="opacity:0;width:0;height:0"'+(checked?' checked':'')+(disabled?' disabled':'')+'><span class="tog-bg" style="position:absolute;inset:0;background:'+(checked?'var(--primary)':'#ccc')+';border-radius:12px;transition:.3s"></span><span class="tog-dot" style="position:absolute;top:2px;left:'+(checked?'22px':'2px')+';width:20px;height:20px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></span></label></div>';}

function countryFlag(code){var c=_countries[code];return c?c.flag:code;}
function countryLabel(code){var c=_countries[code];return c?c.flag+' '+c.label:code;}

function memberCard(m){
 var p=PERSONAS[m.persona_type]||PERSONAS.motivator;var avUrl=H.esc(m.avatar_url||'');var cc=m.country||'DE';
 var isPortrait=avUrl&&avUrl.indexOf('/portraits/')!==-1;
 return '<div class="fm-card" data-id="'+m.id+'" style="padding:10px;border:1px solid var(--border);border-radius:10px;background:'+(m.is_active?'transparent':'rgba(0,0,0,.03)')+';opacity:'+(m.is_active?'1':'.5')+';display:flex;align-items:center;gap:8px;cursor:pointer;transition:box-shadow .2s"><img src="'+avUrl+'" style="width:36px;height:36px;border-radius:50%;object-fit:cover;flex-shrink:0;'+(isPortrait?'border:2px solid var(--primary)':'')+'" onerror="this.style.display=\'none\'"><div style="flex:1;min-width:0"><div style="font-weight:600;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+H.esc(m.display_name)+' <span style="font-size:10px;padding:1px 5px;border-radius:3px;background:'+p.c+'18;color:'+p.c+';font-weight:600">'+p.l+'</span> <span class="fm-country-badge">'+countryFlag(cc)+'</span>'+(isPortrait?' <span style="font-size:9px;color:var(--primary)" title="KI-Portrait">&#128247;</span>':'')+'</div><div class="text-sm text-muted" style="font-size:11px;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical">'+(m.bio?H.esc(m.bio):'')+'</div>'+(m.writing_style?'<div style="font-size:10px;color:#8b5cf6;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">&#9998; '+H.esc(m.writing_style)+'</div>':'')+'</div><button class="btn btn-ghost btn-sm fm-toggle" style="padding:2px 6px;font-size:12px">'+(m.is_active?'&#9899;':'&#9898;')+'</button><button class="btn btn-ghost btn-sm fm-delete" style="padding:2px 6px;font-size:12px;color:#ef4444">&#128465;</button></div>';
}

function openEditModal(memberId){
 var m=_allMembers.find(function(x){return String(x.id)===String(memberId);});if(!m)return;
 document.querySelector('.fm-overlay')?.remove();
 var ov=document.createElement('div');ov.className='fm-overlay';
 var pOpts=Object.entries(PERSONAS).map(function(e){return '<option value="'+e[0]+'"'+(e[0]===(m.persona_type||'motivator')?' selected':'')+'>'+e[1].i+' '+e[1].l+'</option>';}).join('');
 ov.innerHTML='<div class="fm-modal"><button class="fm-modal-close">&times;</button><div style="text-align:center;margin-bottom:16px"><img id="fm-edit-av" src="'+H.esc(m.avatar_url||'')+'" style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:3px solid var(--border)" onerror="this.style.display=\'none\'"><div style="margin-top:4px;font-size:13px">'+countryLabel(m.country||'DE')+'</div><div style="margin-top:8px"><button class="btn btn-ghost btn-sm" id="fm-edit-refresh-av" style="font-size:12px">&#127922; Neues Avatar</button></div></div><div class="form-group" style="margin-bottom:10px"><label class="form-label">Name</label><input class="form-input" id="fm-edit-name" value="'+H.esc(m.display_name||'')+'" maxlength="100"></div><div class="form-group" style="margin-bottom:10px"><label class="form-label">Persona</label><select class="form-input" id="fm-edit-persona">'+pOpts+'</select></div><div class="form-group" style="margin-bottom:10px"><label class="form-label">Bio</label><textarea class="form-textarea" id="fm-edit-bio" rows="2" maxlength="500" style="resize:vertical">'+H.esc(m.bio||'')+'</textarea></div><div class="form-group" style="margin-bottom:12px"><label class="form-label">&#9998; Schreibstil</label><textarea class="form-textarea" id="fm-edit-style" rows="2" maxlength="500" style="resize:vertical">'+H.esc(m.writing_style||'')+'</textarea></div><div style="display:flex;gap:8px"><button class="btn btn-primary" id="fm-edit-save" style="flex:1">Speichern</button><button class="btn btn-ghost" id="fm-edit-cancel">Abbrechen</button></div></div>';
 document.body.appendChild(ov);
 ov.addEventListener('click',function(e){if(e.target===ov)ov.remove();});
 ov.querySelector('.fm-modal-close').onclick=function(){ov.remove();};
 ov.querySelector('#fm-edit-cancel').onclick=function(){ov.remove();};
 ov.querySelector('#fm-edit-refresh-av').onclick=async function(){this.disabled=true;this.textContent='&#128247; Generiere...';await API.patch('/admin/fake-members/'+m.id,{refresh_avatar:true});Toast.success('Neues Avatar!');await refreshMembers();ov.remove();};
 ov.querySelector('#fm-edit-save').onclick=async function(){var btn=this;btn.disabled=true;var pl={display_name:ov.querySelector('#fm-edit-name').value.trim(),bio:ov.querySelector('#fm-edit-bio').value,writing_style:ov.querySelector('#fm-edit-style').value,persona_type:ov.querySelector('#fm-edit-persona').value};if(!pl.display_name){Toast.error('Name leer');btn.disabled=false;return;}var r=await API.patch('/admin/fake-members/'+m.id,pl);if(r){Toast.success('Aktualisiert!');ov.remove();refreshMembers();}else btn.disabled=false;};
}

function buildCountryFilter(members){
 var counts={};members.forEach(function(m){var c=m.country||'DE';counts[c]=(counts[c]||0)+1;});
 var sorted=Object.entries(counts).sort(function(a,b){return b[1]-a[1];});
 if(sorted.length<2)return '';
 var html='<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px"><button class="fm-filter-btn'+(_countryFilter==='ALL'?' active':'')+'" data-filter="ALL">Alle ('+members.length+')</button>';
 sorted.forEach(function(e){html+='<button class="fm-filter-btn'+(_countryFilter===e[0]?' active':'')+'" data-filter="'+e[0]+'">'+countryFlag(e[0])+' '+e[1]+'</button>';});
 return html+'</div>';
}

function renderMemberList(members){
 if(!members.length)return '<div class="text-sm text-muted" style="text-align:center;padding:20px">Noch keine Fake Members.</div>';
 var filtered=_countryFilter==='ALL'?members:members.filter(function(m){return (m.country||'DE')===_countryFilter;});
 return '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;flex-wrap:wrap;gap:6px"><span style="font-weight:600;font-size:14px">'+members.length+' Profile <span class="text-sm text-muted" style="font-weight:400">(Klick = bearbeiten)</span></span><button class="btn btn-ghost btn-sm" id="fm-delete-all" style="color:#ef4444;font-size:12px">Alle l\u00f6schen</button></div>'+buildCountryFilter(members)+'<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:6px" id="fm-grid">'+filtered.map(memberCard).join('')+'</div>';
}

function bindCardEvents(){
 var grid=document.getElementById('fm-grid');if(!grid)return;
 grid.onclick=async function(e){var togBtn=e.target.closest('.fm-toggle'),delBtn=e.target.closest('.fm-delete'),card=e.target.closest('.fm-card');if(!card)return;var id=card.dataset.id;
  if(togBtn){e.stopPropagation();await API.patch('/admin/fake-members/'+id+'/toggle');refreshMembers();return;}
  if(delBtn){e.stopPropagation();if(!confirm('L\u00f6schen?'))return;await API.del('/admin/fake-members/'+id);refreshMembers();return;}
  openEditModal(id);};
 var delAll=document.getElementById('fm-delete-all');
 if(delAll)delAll.onclick=async function(){if(!confirm('ALLE l\u00f6schen?'))return;delAll.disabled=true;await API.post('/admin/fake-members/delete-all');refreshMembers();};
 document.querySelectorAll('.fm-filter-btn').forEach(function(btn){btn.onclick=function(){_countryFilter=btn.dataset.filter;var mDiv=document.getElementById('fm-members');if(mDiv){mDiv.innerHTML=renderMemberList(_allMembers);bindCardEvents();}};});
}

async function refreshMembers(){
 try{var r=await API.get('/admin/fake-members');if(!r)return;_allMembers=r.members||[];
  var mDiv=document.getElementById('fm-members');if(mDiv){mDiv.innerHTML=renderMemberList(_allMembers);bindCardEvents();}
  var stats=document.getElementById('fm-stats');if(stats){
   var cStats=(r.country_stats||[]).map(function(s){return countryFlag(s.country)+s.cnt;}).join(' ');
   stats.innerHTML=(r.active||0)+'/'+(r.total||0)+' aktiv \u00b7 '+(r.real_active_members||0)+' echte \u00b7 '+(r.activities_7d||0)+' Aktionen (7T)'+(cStats?' \u00b7 '+cStats:'');
  }
 }catch(e){console.error('[FM] refresh:',e);}
}

function bindToggle(id){var cb=document.getElementById(id);if(cb)cb.onchange=function(){var bg=cb.parentElement.querySelector('.tog-bg'),dot=cb.parentElement.querySelector('.tog-dot');if(bg)bg.style.background=cb.checked?'var(--primary)':'#ccc';if(dot)dot.style.left=cb.checked?'22px':'2px';};}

function countrySelect(countries){
 var opts=Object.entries(countries).map(function(e){return '<option value="'+e[0]+'">'+e[1].flag+' '+e[1].label+'</option>';}).join('');
 return '<div class="form-group" style="margin-top:12px"><label class="form-label">&#127758; Land / Region</label><select class="form-input" id="fm-country" style="max-width:240px">'+opts+'</select><div class="text-sm text-muted" style="margin-top:3px">Namen, Sprache &amp; Kultur passend zum Land</div></div>';
}

function bindEvents(currentTotal,countries){
 var enCb=document.getElementById('fm-enabled');
 if(enCb)enCb.onchange=function(){var bg=enCb.parentElement.querySelector('.tog-bg'),dot=enCb.parentElement.querySelector('.tog-dot');if(bg)bg.style.background=enCb.checked?'var(--primary)':'#ccc';if(dot)dot.style.left=enCb.checked?'22px':'2px';var cfg=document.getElementById('fm-config');if(cfg)cfg.style.display=enCb.checked?'':'none';};
 bindToggle('fm-retire');bindToggle('fm-ai-images');bindToggle('fm-ai-portraits');
 var retCb=document.getElementById('fm-retire');
 if(retCb){var origHandler=retCb.onchange;retCb.onchange=function(){if(origHandler)origHandler.call(this);var opts=document.getElementById('fm-retire-opts');if(opts)opts.style.display=retCb.checked?'':'none';};}
 var saveBtn=document.getElementById('fm-save-cfg');
 if(saveBtn)saveBtn.onclick=async function(){saveBtn.disabled=true;saveBtn.textContent='...';await API.post('/admin/fake-members/config',{fake_members_enabled:document.getElementById('fm-enabled')?.checked?1:0,fake_members_count:parseInt(document.getElementById('fm-count')?.value)||5,fake_members_auto_retire:document.getElementById('fm-retire')?.checked?1:0,fake_members_retire_threshold:parseInt(document.getElementById('fm-threshold')?.value)||10,fake_members_min_active:parseInt(document.getElementById('fm-min-active')?.value??5),fake_members_ai_images:document.getElementById('fm-ai-images')?.checked?1:0,fake_members_ai_portraits:document.getElementById('fm-ai-portraits')?.checked?1:0});Toast.success('Gespeichert!');saveBtn.disabled=false;saveBtn.textContent='Einstellungen speichern';};
 var genBtn=document.getElementById('fm-generate');
 if(genBtn)genBtn.onclick=async function(){
  var target=parseInt(document.getElementById('fm-count')?.value)||5;var needed=Math.max(0,target-currentTotal);
  var country=document.getElementById('fm-country')?.value||'DE';var cLabel=countryLabel(country);
  if(needed===0){Toast.success('Bereits '+currentTotal+' Profile vorhanden!');return;}
  var hasPortrait=document.getElementById('fm-ai-portraits')?.checked;
  // v5.2: Confirm zeigt nur Anzahl, keine Credit-Kosten
  var msg=needed+' Profile ('+cLabel+') generieren?'+(hasPortrait?'\nMit KI-Portraits (l\u00e4nger).':'');
  if(!confirm(msg))return;
  genBtn.disabled=true;
  var prog=document.getElementById('fm-progress'),progText=document.getElementById('fm-prog-text'),progPct=document.getElementById('fm-prog-pct'),progBar=document.getElementById('fm-prog-bar'),statusEl=document.getElementById('fm-status');
  if(prog)prog.style.display='block';
  var msgIdx=0;if(statusEl)statusEl.innerHTML=STATUS_MSGS[0];
  var statusIv=setInterval(function(){msgIdx=(msgIdx+1)%STATUS_MSGS.length;if(statusEl){statusEl.style.opacity='0';setTimeout(function(){statusEl.innerHTML=STATUS_MSGS[msgIdx];statusEl.style.opacity='1';},300);}},3000);
  var created=0,batches=Math.ceil(needed/10);
  for(var i=0;i<batches;i++){var bs=Math.min(10,needed-created);if(progText)progText.textContent='Batch '+(i+1)+'/'+batches+' ('+bs+' '+cLabel+')'+(hasPortrait?' + Portraits':'')+'...';if(progPct)progPct.textContent=Math.round(created/needed*100)+'%';if(progBar)progBar.style.width=Math.round(created/needed*100)+'%';
   try{var r=await API.post('/admin/fake-members/generate',{count:bs,country:country});if(r?.created?.length)created+=r.created.length;}catch(e){if(progText)progText.textContent='Fehler Batch '+(i+1);await new Promise(function(res){setTimeout(res,1000);});}
   if(i<batches-1)await new Promise(function(res){setTimeout(res,hasPortrait?1500:500);});}
  clearInterval(statusIv);if(progPct)progPct.textContent='100%';if(progBar)progBar.style.width='100%';if(progText)progText.textContent='\u2713 '+created+' Profile erstellt!';if(statusEl)statusEl.innerHTML='&#127881; Fertig!';
  if(created>0)Toast.success(created+' Fake Members ('+cLabel+') generiert!');genBtn.disabled=false;currentTotal+=created;await refreshMembers();
  var grid=document.getElementById('fm-grid');if(grid)grid.scrollIntoView({behavior:'smooth',block:'start'});
  setTimeout(function(){if(prog)prog.style.display='none';},6000);};
 bindCardEvents();
}

window._loadFakeMembers=function(parentEl){
 if(document.getElementById('fm-section'))return;
 Promise.all([API.get('/admin/fake-members/config'),API.get('/admin/fake-members')]).then(function(res){
  var cfg=res[0]?.config||{};var data=res[1]||{};var members=data.members||[];
  _allMembers=members;_countries=cfg.countries||{DE:{flag:'\ud83c\udde9\ud83c\uddea',label:'Deutschland',lang:'de'}};
  var total=data.total||0;var active=data.active||0;var realActive=data.real_active_members||0;
  var falAvail=cfg.fal_key_available||false;
  var retireThreshold=cfg.fake_members_retire_threshold||10;var minActive=cfg.fake_members_min_active??5;
  var wrap=document.createElement('div');wrap.id='fm-section';wrap.style.marginTop='24px';
  // v5.2: Hinweis ohne Credit-Kosten
  var imgNote=falAvail?'&#128142; KI-Bilder via fal.ai aktiv':'&#9888; Fal.ai Key fehlt \u2014 bitte unter Integrationen eintragen';
  var imgToggle=tog('fm-ai-images','KI-Bilder in Posts','~25% der Posts bekommen ein KI-generiertes Bild',cfg.fake_members_ai_images,!falAvail);
  var portraitToggle=tog('fm-ai-portraits','&#128247; KI-Portraits','Realistische, l\u00e4nderspezifische Profilfotos statt Cartoon-Avatare',cfg.fake_members_ai_portraits,!falAvail);
  wrap.innerHTML='<div class="card mb-4"><div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px"><h3 style="margin:0">&#129302; Community Seeding</h3><span class="text-sm text-muted" id="fm-stats">'+active+'/'+total+' aktiv \u00b7 '+realActive+' echte \u00b7 '+(data.activities_7d||0)+' Aktionen (7T)</span></div><div class="card-body">'+
   tog('fm-enabled','Fake Members aktivieren','KI-Phantom-Nutzer mit eigenem Schreibstil &amp; Avataren',cfg.fake_members_enabled)+
   '<div id="fm-config" style="'+(cfg.fake_members_enabled?'':'display:none')+'"><div style="margin-top:14px"><label class="form-label">Wie viele Fake Members?</label><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><select class="form-input" id="fm-count" style="max-width:160px">'+COUNT_OPTIONS.map(function(n){return '<option value="'+n+'"'+(n==(cfg.fake_members_count||5)?' selected':'')+'>'+n+'</option>';}).join('')+'</select><button class="btn btn-primary btn-sm" id="fm-generate" style="white-space:nowrap">&#9889; Generieren</button></div></div>'+
   countrySelect(_countries)+
   '<div id="fm-progress" style="display:none;margin-top:12px"><div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:4px"><span id="fm-prog-text">Generiere...</span><span id="fm-prog-pct">0%</span></div><div style="height:6px;background:var(--border);border-radius:3px;overflow:hidden"><div id="fm-prog-bar" style="height:100%;width:0%;background:var(--primary);border-radius:3px;transition:width .3s"></div></div><div class="fm-status" id="fm-status"></div></div>'+
   '<div style="margin-top:14px">'+portraitToggle+'</div>'+
   '<div style="margin-top:6px">'+imgToggle+'</div>'+
   '<div class="text-sm text-muted" style="margin-top:4px;font-size:12px">'+imgNote+'</div>'+
   '<div style="margin-top:14px">'+tog('fm-retire','Auto-R\u00fcckzug','Gradueller R\u00fcckzug wenn echte Members aktiv werden',cfg.fake_members_auto_retire)+'</div>'+
   '<div id="fm-retire-opts" style="'+(cfg.fake_members_auto_retire?'':'display:none')+';margin-top:10px;padding:12px 14px;background:var(--bg,#f8fafc);border-radius:10px;border:1px solid var(--border)"><div style="display:grid;grid-template-columns:1fr 1fr;gap:10px"><div class="form-group" style="margin:0"><label class="form-label" style="font-size:12px">R\u00fcckzug ab ... echten Members</label><input class="form-input" type="number" id="fm-threshold" value="'+retireThreshold+'" min="3" max="100" style="font-size:13px"></div><div class="form-group" style="margin:0"><label class="form-label" style="font-size:12px">Mindestens ... Fakes behalten</label><input class="form-input" type="number" id="fm-min-active" value="'+minActive+'" min="0" max="50" style="font-size:13px"></div></div><div class="text-sm text-muted" style="margin-top:6px">Aktuell <strong>'+realActive+'</strong> echte aktive Members (Login &lt; 14 Tage).</div></div>'+
   '<button class="btn btn-primary btn-sm" id="fm-save-cfg" style="margin-top:12px">Einstellungen speichern</button>'+
   '<div id="fm-members" style="margin-top:16px">'+renderMemberList(members)+'</div></div></div></div>';
  parentEl.appendChild(wrap);
  bindEvents(total,_countries);
 }).catch(function(e){console.error('[FM] load error:',e);});
};
})();
