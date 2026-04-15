/**
 * admin-autopost-experts-v2.js v1.0
 * Replaces Fake Members tab with standalone KI-Experten panel.
 * 10 KI-Experten pro Community, direkt erstellen/bearbeiten.
 * Loads AFTER admin-autopost-restructure.js
 */
(function(){
'use strict';
var MAX_EXPERTS=10;
var COLORS=['#22c55e','#8b5cf6','#ef4444','#3b82f6','#f59e0b','#ec4899','#06b6d4','#a855f7','#f97316','#14b8a6','#6366f1','#84cc16'];
function sCol(s){if(!s)return'#6366f1';var h=0;for(var i=0;i<s.length;i++)h=s.charCodeAt(i)+((h<<5)-h);return COLORS[Math.abs(h)%COLORS.length];}

var applied=false;
var pollId=setInterval(function(){
 if(location.pathname!=='/admin/community-autopost'){applied=false;return;}
 var bar=document.getElementById('ap-tab-bar');
 if(!bar||applied)return;
 rebuildTabs(bar);
 applied=true;
},400);

window.addEventListener('popstate',function(){applied=false;});

function rebuildTabs(bar){
 /* Remove Fake Members tab, keep AutoPost + rename Experten */
 bar.innerHTML='<button class="ap-tab active" data-tab="autopost">\ud83d\udcdd AutoPost</button>'+
  '<button class="ap-tab" data-tab="experten">\ud83e\uddd1\u200d\ud83d\udcbb KI-Experten ('+MAX_EXPERTS+')</button>';
 /* Hide fake members panel */
 var fmPanel=document.getElementById('panel-fakemembers');
 if(fmPanel)fmPanel.style.display='none';
 /* Wire tabs */
 bar.querySelectorAll('.ap-tab').forEach(function(t){
  t.onclick=function(){
   bar.querySelectorAll('.ap-tab').forEach(function(x){x.classList.remove('active');});
   t.classList.add('active');
   document.querySelectorAll('.ap-tab-panel').forEach(function(p){p.classList.remove('active');});
   var panel=document.getElementById('panel-'+t.dataset.tab);
   if(panel)panel.classList.add('active');
   if(t.dataset.tab==='experten')loadExperts();
  };
 });
}

async function loadExperts(){
 var panel=document.getElementById('panel-experten');
 if(!panel)return;
 panel.innerHTML='<div style="padding:20px;text-align:center;color:#64748b">Lade KI-Experten...</div>';
 try{
  var r=await API.get('/admin/fake-members/agents');
  var data=r||{};
  var agents=(data.agents||[]).filter(function(a){return a.specialty;});
  renderExperts(panel,agents,data.community_name||'');
 }catch(e){panel.innerHTML='<div style="padding:16px;color:#ef4444">Fehler: '+H.esc(e.message)+'</div>';}
}

function renderExperts(panel,experts,comName){
 var cnt=experts.length;
 var slots=MAX_EXPERTS-cnt;

 var headerHtml='<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:16px">'+
  '<div><h3 style="margin:0;font-size:16px;color:#1e293b">\ud83e\uddd1\u200d\ud83d\udcbb KI-Experten-Team</h3>'+
  '<p style="margin:4px 0 0;font-size:13px;color:#64748b">'+cnt+'/'+MAX_EXPERTS+' Experten'+(comName?' \u00b7 '+H.esc(comName):'')+'</p></div>'+
  (slots>0?'<button class="btn btn-primary btn-sm" id="exp-add">\u2795 Experte erstellen</button>':
  '<span style="font-size:12px;color:#f59e0b;font-weight:600">Maximum erreicht</span>')+
  '</div>';

 var infoHtml='<div style="padding:10px 14px;background:rgba(99,102,241,.06);border:1px solid rgba(99,102,241,.15);border-radius:10px;margin-bottom:16px;font-size:13px;color:#334155">'+
  '\ud83d\udca1 Jeder Experte postet eigenst\u00e4ndig zu seinem Fachgebiet. Du kannst Fachgebiet, F\u00e4higkeiten und Tonalit\u00e4t individuell einstellen.'+
  '</div>';

 var cardsHtml=experts.length?experts.map(function(a){return expertCard(a);}).join(''):'<div style="padding:24px;text-align:center;color:#94a3b8;font-size:14px">Noch keine Experten erstellt. Klicke oben auf "Experte erstellen".</div>';

 panel.innerHTML=headerHtml+infoHtml+'<div id="exp-grid" style="display:grid;gap:10px">'+cardsHtml+'</div>';

 var addBtn=document.getElementById('exp-add');
 if(addBtn)addBtn.onclick=function(){showCreateModal(panel);};
 /* Wire edit/delete */
 panel.querySelectorAll('[data-exp-edit]').forEach(function(b){b.onclick=function(){editExpert(parseInt(b.dataset.expEdit),experts,panel);};});
 panel.querySelectorAll('[data-exp-del]').forEach(function(b){b.onclick=function(){deleteExpert(parseInt(b.dataset.expDel),panel);};});
 panel.querySelectorAll('[data-exp-toggle]').forEach(function(b){
  b.onclick=function(){
   var det=document.getElementById('exp-det-'+b.dataset.expToggle);
   var chev=b.querySelector('.exp-chev');
   if(!det)return;
   var open=det.style.display==='none';
   det.style.display=open?'block':'none';
   if(chev)chev.style.transform=open?'rotate(180deg)':'';
  };
 });
}

function expertCard(a){
 var col=sCol(a.specialty);
 var kw=a.trigger_keywords||[];
 if(typeof kw==='string')try{kw=JSON.parse(kw);}catch(e){kw=[];}
 var caps=[];
 if(+a.can_analyze)caps.push('Analyse');
 if(+a.can_strategize)caps.push('Strategie');
 if(+a.peer_review_enabled)caps.push('Peer Review');
 var inactive=!+a.is_active;

 return '<div style="border:1px solid #e2e8f0;border-radius:12px;border-left:3px solid '+col+';overflow:hidden;'+(inactive?'opacity:.5;':'')+'">'+
  '<div style="padding:12px 14px;cursor:pointer" data-exp-toggle="'+a.id+'">'+
   '<div style="display:flex;align-items:center;gap:10px">'+
    (a.avatar_url?'<img src="'+H.esc(a.avatar_url)+'" style="width:38px;height:38px;border-radius:50%;object-fit:cover;flex-shrink:0" onerror="this.style.display=\'none\'">':
    '<div style="width:38px;height:38px;border-radius:50%;background:'+col+'18;display:flex;align-items:center;justify-content:center;font-size:16px;font-weight:700;color:'+col+';flex-shrink:0">'+H.esc((a.specialty||'?')[0].toUpperCase())+'</div>')+
    '<div style="flex:1;min-width:0">'+
     '<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">'+
      '<strong style="font-size:14px;color:#1e293b">'+H.esc(a.display_name)+'</strong>'+
      '<span style="background:'+col+'18;color:'+col+';font-size:11px;padding:2px 8px;border-radius:20px;font-weight:600">'+H.esc(a.specialty)+'</span>'+
      (inactive?'<span style="background:#ef444418;color:#ef4444;font-size:10px;padding:1px 6px;border-radius:10px">inaktiv</span>':'')+
     '</div>'+
     (a.bio?'<p style="margin:2px 0 0;font-size:12px;color:#64748b;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+H.esc(a.bio)+'</p>':'')+
    '</div>'+
    '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" class="exp-chev" style="transition:transform .2s;flex-shrink:0"><path d="M4 6l4 4 4-4" stroke="#94a3b8" stroke-width="1.5" stroke-linecap="round"/></svg>'+
   '</div>'+
   (kw.length||caps.length?'<div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:6px">'+
    caps.map(function(c){return '<span style="font-size:10px;padding:1px 6px;border-radius:6px;background:#f1f5f9;color:#475569">'+c+'</span>';}).join('')+
    kw.slice(0,4).map(function(k){return '<span style="font-size:10px;padding:1px 5px;border-radius:6px;background:'+col+'10;color:'+col+';border:1px solid '+col+'25">'+H.esc(k)+'</span>';}).join('')+
    (kw.length>4?'<span style="font-size:11px;color:#94a3b8">+'+String(kw.length-4)+'</span>':'')+
   '</div>':'')+
  '</div>'+
  '<div id="exp-det-'+a.id+'" style="display:none;padding:12px 14px;border-top:1px solid #e2e8f0">'+
   (a.expertise_prompt?'<div style="margin-bottom:10px"><label style="font-size:11px;font-weight:600;color:#374151;display:block;margin-bottom:3px">Expertise-Prompt</label><div style="font-size:12px;color:#64748b;line-height:1.5;max-height:80px;overflow-y:auto">'+H.esc(a.expertise_prompt)+'</div></div>':'')+
   '<div style="display:flex;gap:8px;flex-wrap:wrap">'+
    '<button class="btn btn-sm btn-ghost" data-exp-edit="'+a.id+'" style="font-size:12px">\u270f\ufe0f Bearbeiten</button>'+
    '<button class="btn btn-sm" data-exp-del="'+a.id+'" style="font-size:12px;color:#ef4444;border:1px solid #fca5a5;background:rgba(239,68,68,.05)">\ud83d\uddd1 Entfernen</button>'+
   '</div>'+
  '</div>'+
 '</div>';
}

function showCreateModal(panel){
 closeModal();
 var ov=document.createElement('div');ov.className='gl-modal-overlay';
 ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px';
 ov.onclick=function(e){if(e.target===ov)ov.remove();};
 var box=document.createElement('div');
 box.style.cssText='background:#fff;border-radius:16px;max-width:440px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.3);max-height:85vh;overflow-y:auto';
 box.innerHTML='<div style="padding:20px">'+
  '<h3 style="margin:0 0 16px;color:#1e293b">\u2795 Neuen KI-Experten erstellen</h3>'+
  '<div style="display:grid;gap:12px">'+
   '<div><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">Name</label>'+
   '<input class="form-input" id="nc-name" placeholder="z.B. Dr. Lisa M\u00fcller" style="color:#1e293b"></div>'+
   '<div><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">Fachgebiet</label>'+
   '<input class="form-input" id="nc-spec" placeholder="z.B. Ern\u00e4hrung, SEO, Trading..." style="color:#1e293b"></div>'+
   '<div><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">Bio (optional)</label>'+
   '<input class="form-input" id="nc-bio" placeholder="Kurze Beschreibung..." style="color:#1e293b"></div>'+
   '<div><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">F\u00e4higkeiten</label>'+
   '<div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:4px">'+
    '<label style="font-size:13px;color:#374151;display:flex;align-items:center;gap:4px"><input type="checkbox" id="nc-analyze" checked> Analyse</label>'+
    '<label style="font-size:13px;color:#374151;display:flex;align-items:center;gap:4px"><input type="checkbox" id="nc-strat" checked> Strategie</label>'+
    '<label style="font-size:13px;color:#374151;display:flex;align-items:center;gap:4px"><input type="checkbox" id="nc-peer"> Peer Review</label>'+
   '</div></div>'+
   '<div style="padding:10px 12px;background:#f8fafc;border-radius:8px;font-size:12px;color:#64748b">\ud83e\udd16 KI generiert automatisch: Avatar, Expertise-Prompt und Trigger-Keywords basierend auf dem Fachgebiet.</div>'+
  '</div>'+
  '<div style="display:flex;gap:8px;margin-top:16px;justify-content:flex-end">'+
   '<button class="btn btn-ghost btn-sm" id="nc-cancel">Abbrechen</button>'+
   '<button class="btn btn-primary btn-sm" id="nc-create">\ud83d\ude80 Erstellen</button>'+
  '</div></div>';
 ov.appendChild(box);document.body.appendChild(ov);
 box.querySelector('#nc-cancel').onclick=function(){ov.remove();};
 box.querySelector('#nc-create').onclick=async function(){
  var name=(document.getElementById('nc-name')?.value||'').trim();
  var spec=(document.getElementById('nc-spec')?.value||'').trim();
  if(!name||!spec){Toast.error('Name und Fachgebiet erforderlich');return;}
  var btn=this;btn.disabled=true;btn.textContent='KI erstellt...';
  try{
   await API.post('/admin/fake-members/create-expert',{
    display_name:name,specialty:spec,
    bio:(document.getElementById('nc-bio')?.value||'').trim(),
    can_analyze:document.getElementById('nc-analyze')?.checked?1:0,
    can_strategize:document.getElementById('nc-strat')?.checked?1:0,
    peer_review_enabled:document.getElementById('nc-peer')?.checked?1:0
   });
   ov.remove();Toast.success('KI-Experte erstellt!');loadExperts();
  }catch(e){Toast.error(e.message);btn.disabled=false;btn.textContent='\ud83d\ude80 Erstellen';}
 };
}

function editExpert(id,experts,panel){
 var a=experts.find(function(x){return +x.id===id;});
 if(!a)return;
 var kw=a.trigger_keywords||[];
 if(typeof kw==='string')try{kw=JSON.parse(kw);}catch(e){kw=[];}
 closeModal();
 var ov=document.createElement('div');ov.className='gl-modal-overlay';
 ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px';
 ov.onclick=function(e){if(e.target===ov)ov.remove();};
 var box=document.createElement('div');
 box.style.cssText='background:#fff;border-radius:16px;max-width:440px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.3);max-height:85vh;overflow-y:auto';
 box.innerHTML='<div style="padding:20px">'+
  '<h3 style="margin:0 0 16px;color:#1e293b">\u270f\ufe0f '+H.esc(a.display_name)+' bearbeiten</h3>'+
  '<div style="display:grid;gap:12px">'+
   '<div><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">Fachgebiet</label>'+
   '<input class="form-input" id="ed-spec" value="'+H.esc(a.specialty||'')+'" style="color:#1e293b"></div>'+
   '<div><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">Bio</label>'+
   '<input class="form-input" id="ed-bio" value="'+H.esc(a.bio||'')+'" style="color:#1e293b"></div>'+
   '<div><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">Trigger-Keywords</label>'+
   '<input class="form-input" id="ed-kw" value="'+H.esc(kw.join(', '))+'" placeholder="keyword1, keyword2..." style="color:#1e293b"></div>'+
   '<div><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">Expertise-Prompt</label>'+
   '<textarea class="form-textarea" id="ed-prompt" rows="4" style="font-size:12px;resize:vertical;color:#1e293b">'+H.esc(a.expertise_prompt||'')+'</textarea></div>'+
   '<div style="display:flex;gap:12px;flex-wrap:wrap">'+
    '<label style="font-size:13px;color:#374151;display:flex;align-items:center;gap:4px"><input type="checkbox" id="ed-analyze"'+(+a.can_analyze?' checked':'')+'> Analyse</label>'+
    '<label style="font-size:13px;color:#374151;display:flex;align-items:center;gap:4px"><input type="checkbox" id="ed-strat"'+(+a.can_strategize?' checked':'')+'> Strategie</label>'+
    '<label style="font-size:13px;color:#374151;display:flex;align-items:center;gap:4px"><input type="checkbox" id="ed-peer"'+(+a.peer_review_enabled?' checked':'')+'> Peer Review</label>'+
   '</div>'+
   '<div style="display:flex;gap:8px;align-items:center"><label style="font-size:12px;color:#374151">Max Zeichen</label>'+
   '<input class="form-input" id="ed-chars" type="number" min="100" max="1500" value="'+(a.max_response_chars||500)+'" style="width:80px;color:#1e293b"></div>'+
  '</div>'+
  '<div style="display:flex;gap:8px;margin-top:16px;justify-content:flex-end">'+
   '<button class="btn btn-ghost btn-sm" id="ed-cancel">Abbrechen</button>'+
   '<button class="btn btn-primary btn-sm" id="ed-save">\ud83d\udcbe Speichern</button>'+
  '</div></div>';
 ov.appendChild(box);document.body.appendChild(ov);
 box.querySelector('#ed-cancel').onclick=function(){ov.remove();};
 box.querySelector('#ed-save').onclick=async function(){
  var kwRaw=document.getElementById('ed-kw')?.value||'';
  var keywords=kwRaw.split(',').map(function(k){return k.trim().toLowerCase();}).filter(Boolean);
  var btn=this;btn.disabled=true;btn.textContent='Speichere...';
  try{
   await API.put('/admin/fake-members/agents/'+id,{
    specialty:(document.getElementById('ed-spec')?.value||'').trim(),
    bio:(document.getElementById('ed-bio')?.value||'').trim(),
    trigger_keywords:keywords,
    expertise_prompt:document.getElementById('ed-prompt')?.value||'',
    can_analyze:document.getElementById('ed-analyze')?.checked?1:0,
    can_strategize:document.getElementById('ed-strat')?.checked?1:0,
    peer_review_enabled:document.getElementById('ed-peer')?.checked?1:0,
    max_response_chars:+(document.getElementById('ed-chars')?.value||500)
   });
   ov.remove();Toast.success('Experte aktualisiert!');loadExperts();
  }catch(e){Toast.error(e.message);btn.disabled=false;btn.textContent='\ud83d\udcbe Speichern';}
 };
}

async function deleteExpert(id,panel){
 if(!confirm('Diesen KI-Experten wirklich entfernen?'))return;
 try{
  await API.post('/admin/fake-members/agents/'+id+'/demote');
  Toast.success('Experte entfernt.');loadExperts();
 }catch(e){Toast.error(e.message);}
}

function closeModal(){document.querySelector('.gl-modal-overlay')?.remove();}

})();
