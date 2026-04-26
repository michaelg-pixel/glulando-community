/**
 * admin-autopost-experts-v2.js v3.2
 * v3.2: + Hinweis-Banner wenn has_ai_keys=false (mit Link zu /admin/integrations).
 *       "10 aus Nische" Button disabled wenn keine Keys.
 * v3.1: + window._reloadExperts() exportiert
 * v3.0: FIX — blocks restructure tabs, preserves autopilot, robust cleanup
 */
(function(){
'use strict';
var MAX_EXP=10;
var COLS=['#22c55e','#8b5cf6','#ef4444','#3b82f6','#f59e0b','#ec4899','#06b6d4','#a855f7','#f97316','#14b8a6'];
function sC(s){if(!s)return'#6366f1';var h=0;for(var i=0;i<s.length;i++)h=s.charCodeAt(i)+((h<<5)-h);return COLS[Math.abs(h)%COLS.length];}

/* Kill _loadFakeMembers on autopost page */
var _origLFM=window._loadFakeMembers;
window._loadFakeMembers=function(el){
 if(location.pathname==='/admin/community-autopost')return;
 if(_origLFM)_origLFM(el);
};

/* Block restructure tabs: inject hidden dummy so restructure guard skips */
var _rBlock=false;
function blockRestructure(){
 if(_rBlock)return;
 if(location.pathname!=='/admin/community-autopost')return;
 if(!document.getElementById('ap-save'))return;
 if(document.getElementById('ap-tab-bar'))return;
 var dummy=document.createElement('div');
 dummy.id='ap-tab-bar';
 dummy.style.display='none';
 document.body.appendChild(dummy);
 _rBlock=true;
}

var injected=false;
var poll=setInterval(function(){
 if(location.pathname!=='/admin/community-autopost'){injected=false;_rBlock=false;return;}
 blockRestructure();
 if(injected)return;
 var saveBtn=document.getElementById('ap-save');
 if(!saveBtn)return;
 if(!document.getElementById('ki-experts-panel')){
  injected=true;
  cleanupFakeStuff();
  injectPanel(saveBtn);
 }
},600);
window.addEventListener('popstate',function(){injected=false;_rBlock=false;});

function cleanupFakeStuff(){
 var pc=document.getElementById('page-content');
 if(!pc)return;
 pc.querySelectorAll('.card').forEach(function(card){
  var h3=card.querySelector('.card-header h3, .card-header strong');
  if(!h3)return;
  var t=(h3.textContent||'').trim();
  if(t.indexOf('Fake Members')!==-1||t.indexOf('Community Seeding')!==-1){
   card.remove();
  }
 });
 pc.querySelectorAll('div').forEach(function(d){
  if(d.id==='fmcs-wrap'||d.id==='fm-section'){d.remove();return;}
  var txt=d.textContent||'';
  if(txt.indexOf('Community f\u00fcr Fake Members')!==-1&&d.querySelectorAll('.card').length<=5&&!d.id){
   d.remove();
  }
 });
}

function injectPanel(saveBtn){
 var wrap=document.createElement('div');
 wrap.id='ki-experts-panel';
 wrap.style.cssText='margin-top:20px';
 wrap.innerHTML='<div style="text-align:center;padding:20px;color:#64748b">Lade KI-Experten...</div>';
 saveBtn.parentElement.insertBefore(wrap,saveBtn.nextSibling);
 loadExperts(wrap);
}

async function loadExperts(wrap){
 try{
  var r=await API.get('/admin/fake-members/agents');
  var experts=((r||{}).agents||[]).filter(function(a){return a.specialty;});
  var hasKeys=(r||{}).has_ai_keys!==false;
  renderPanel(wrap,experts,(r||{}).community_name||'',hasKeys);
 }catch(e){wrap.innerHTML='<div style="padding:16px;color:#ef4444;font-size:13px">Fehler: '+H.esc(e.message)+'</div>';}
}

window._reloadExperts=function(){
 var wrap=document.getElementById('ki-experts-panel');
 if(wrap) return loadExperts(wrap);
 return null;
};

/* v3.2: Hinweis-Banner wenn keine KI-Keys konfiguriert */
function keysBanner(){
 return '<div style="background:#fef3c7;border:1px solid #fcd34d;border-radius:10px;padding:12px 14px;margin-bottom:14px;display:flex;gap:10px;align-items:flex-start">'+
  '<span style="font-size:18px;flex-shrink:0">\u26a0\ufe0f</span>'+
  '<div style="flex:1;min-width:0">'+
   '<div style="font-weight:600;color:#92400e;font-size:13px;margin-bottom:4px">Keine KI-API-Keys konfiguriert</div>'+
   '<div style="font-size:12px;color:#78350f;line-height:1.5">F\u00fcr <strong>"10 aus Nische"</strong> wird ein KI-Provider ben\u00f6tigt (OpenAI, Gemini, DeepSeek o.\u00e4.). Einzelne Experten k\u00f6nnen weiterhin manuell erstellt werden.</div>'+
   '<a href="/admin/integrations" data-link style="display:inline-block;margin-top:8px;font-size:12px;color:#1e40af;text-decoration:none;font-weight:600">\u2192 KI-Keys hinzuf\u00fcgen</a>'+
  '</div></div>';
}

function renderPanel(wrap,experts,comName,hasKeys){
 var cnt=experts.length, canAdd=cnt<MAX_EXP;
 var bulkDisabled=!hasKeys;
 var html='<div class="card"><div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px">'+
  '<h3 style="margin:0">\ud83e\uddd1\u200d\ud83d\udcbb KI-Experten-Team</h3>'+
  '<div style="display:flex;align-items:center;gap:10px">'+
   '<span class="text-sm text-muted">'+cnt+'/'+MAX_EXP+(comName?' \u00b7 '+H.esc(comName):'')+'</span>'+
   (canAdd?'<button class="btn btn-primary btn-sm" id="exp-add-btn">\u2795 Experte erstellen</button>':
   '<span style="font-size:12px;color:#f59e0b;font-weight:600">Max. erreicht</span>')+
  '</div></div><div class="card-body">'+
  (hasKeys?'':keysBanner())+
  '<p class="text-sm text-muted" style="margin:0 0 14px">Jeder KI-Experte postet eigenst\u00e4ndig und reagiert auf Member-Fragen. Keine Fake Members n\u00f6tig.</p>';
 if(!experts.length){
  html+='<div style="text-align:center;padding:24px;color:#94a3b8"><div style="font-size:28px;margin-bottom:6px">\ud83e\uddd1\u200d\ud83d\udcbb</div>Noch keine Experten erstellt.</div>';
 } else {
  html+='<div style="display:grid;gap:10px">';
  experts.forEach(function(a){html+=expertCard(a);});
  html+='</div>';
 }
 html+='</div></div>';
 wrap.innerHTML=html;
 /* v3.2: bulk-button disable signal — andere Scripts pruefen data-attr */
 wrap.dataset.hasAiKeys=hasKeys?'1':'0';
 var addBtn=document.getElementById('exp-add-btn');
 if(addBtn)addBtn.onclick=function(){showCreate(wrap);};
 wrap.querySelectorAll('[data-xt]').forEach(function(b){
  b.onclick=function(){
   var det=document.getElementById('xd-'+b.dataset.xt);if(!det)return;
   var open=det.style.display==='none';det.style.display=open?'block':'none';
   var ch=b.querySelector('.xchev');if(ch)ch.style.transform=open?'rotate(180deg)':'';
  };
 });
 wrap.querySelectorAll('[data-xedit]').forEach(function(b){b.onclick=function(){editExp(parseInt(b.dataset.xedit),experts,wrap);};});
 wrap.querySelectorAll('[data-xdel]').forEach(function(b){b.onclick=function(){delExp(parseInt(b.dataset.xdel),wrap);};});
}

function expertCard(a){
 var col=sC(a.specialty);
 var kw=a.trigger_keywords||[];if(typeof kw==='string')try{kw=JSON.parse(kw);}catch(e){kw=[];}
 var caps=[];if(+a.can_analyze)caps.push('Analyse');if(+a.can_strategize)caps.push('Strategie');if(+a.peer_review_enabled)caps.push('Review');
 return '<div style="border:1px solid #e2e8f0;border-radius:12px;border-left:3px solid '+col+';overflow:hidden'+(!+a.is_active?';opacity:.5':'')+'">'+
  '<div style="padding:12px 14px;cursor:pointer" data-xt="'+a.id+'">'+
   '<div style="display:flex;align-items:center;gap:10px">'+
    (a.avatar_url?'<img src="'+H.esc(a.avatar_url)+'" style="width:36px;height:36px;border-radius:50%;object-fit:cover;flex-shrink:0" onerror="this.style.display=\'none\'">':
    '<div style="width:36px;height:36px;border-radius:50%;background:'+col+'18;display:flex;align-items:center;justify-content:center;font-weight:700;color:'+col+'">'+H.esc((a.specialty||'?')[0].toUpperCase())+'</div>')+
    '<div style="flex:1;min-width:0">'+
     '<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">'+
      '<strong style="font-size:14px">'+H.esc(a.display_name)+'</strong>'+
      '<span style="background:'+col+'18;color:'+col+';font-size:11px;padding:2px 8px;border-radius:20px;font-weight:600">'+H.esc(a.specialty)+'</span>'+
      caps.map(function(c){return '<span style="font-size:10px;padding:1px 6px;border-radius:6px;background:#f1f5f9;color:#475569">'+c+'</span>';}).join('')+
     '</div>'+
     (a.bio?'<p class="text-sm text-muted" style="margin:2px 0 0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+H.esc(a.bio)+'</p>':'')+
    '</div>'+
    '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" class="xchev" style="transition:transform .2s;flex-shrink:0"><path d="M4 6l4 4 4-4" stroke="#94a3b8" stroke-width="1.5" stroke-linecap="round"/></svg>'+
   '</div>'+
   (kw.length?'<div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:6px">'+kw.slice(0,5).map(function(k){return '<span style="font-size:10px;padding:1px 5px;border-radius:6px;background:'+col+'10;color:'+col+';border:1px solid '+col+'25">'+H.esc(k)+'</span>';}).join('')+(kw.length>5?'<span style="font-size:11px;color:#94a3b8">+'+String(kw.length-5)+'</span>':'')+'</div>':'')+
  '</div>'+
  '<div id="xd-'+a.id+'" style="display:none;padding:12px 14px;border-top:1px solid #e2e8f0">'+
   (a.expertise_prompt?'<div style="margin-bottom:10px"><label class="form-label" style="font-size:11px">Expertise-Prompt</label><div class="text-sm text-muted" style="line-height:1.5;max-height:80px;overflow-y:auto">'+H.esc(a.expertise_prompt)+'</div></div>':'')+
   '<div style="display:flex;gap:8px">'+
    '<button class="btn btn-sm btn-ghost" data-xedit="'+a.id+'">\u270f\ufe0f Bearbeiten</button>'+
    '<button class="btn btn-sm" data-xdel="'+a.id+'" style="color:#ef4444;border:1px solid #fca5a5;background:rgba(239,68,68,.05)">\ud83d\uddd1 Entfernen</button>'+
   '</div></div></div>';
}

function showCreate(wrap){
 closeM();
 var ov=document.createElement('div');ov.className='gl-modal-overlay';
 ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px';
 ov.onclick=function(e){if(e.target===ov)ov.remove();};
 var box=document.createElement('div');
 box.style.cssText='background:#fff;border-radius:16px;max-width:420px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.3);max-height:85vh;overflow-y:auto';
 box.innerHTML='<div style="padding:20px"><h3 style="margin:0 0 16px;color:#1e293b">\u2795 KI-Experte erstellen</h3>'+
  '<div style="display:grid;gap:12px">'+
   '<div><label class="form-label">Name</label><input class="form-input" id="nc-n" placeholder="z.B. Dr. Lisa M\u00fcller"></div>'+
   '<div><label class="form-label">Fachgebiet</label><input class="form-input" id="nc-s" placeholder="z.B. Ern\u00e4hrung, SEO, Trading..."></div>'+
   '<div><label class="form-label">Bio (optional)</label><input class="form-input" id="nc-b" placeholder="Kurze Beschreibung..."></div>'+
   '<div><label class="form-label">F\u00e4higkeiten</label>'+
    '<div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:4px">'+
     '<label style="font-size:13px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="nc-a" checked> Analyse</label>'+
     '<label style="font-size:13px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="nc-st" checked> Strategie</label>'+
     '<label style="font-size:13px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="nc-p"> Peer Review</label>'+
    '</div></div>'+
   '<div style="padding:10px 12px;background:#f8fafc;border-radius:8px;font-size:12px;color:#64748b">\ud83e\udd16 KI generiert automatisch: Avatar, Expertise-Prompt und Trigger-Keywords.</div>'+
  '</div>'+
  '<div style="display:flex;gap:8px;margin-top:16px;justify-content:flex-end">'+
   '<button class="btn btn-ghost btn-sm" id="nc-x">Abbrechen</button>'+
   '<button class="btn btn-primary btn-sm" id="nc-go">\ud83d\ude80 Erstellen</button>'+
  '</div></div>';
 ov.appendChild(box);document.body.appendChild(ov);
 box.querySelector('#nc-x').onclick=function(){ov.remove();};
 box.querySelector('#nc-go').onclick=async function(){
  var name=(document.getElementById('nc-n')?.value||'').trim();
  var spec=(document.getElementById('nc-s')?.value||'').trim();
  if(!name||!spec){Toast.error('Name und Fachgebiet erforderlich');return;}
  var btn=this;btn.disabled=true;btn.textContent='KI erstellt...';
  try{
   await API.post('/admin/fake-members/create-expert',{display_name:name,specialty:spec,
    bio:(document.getElementById('nc-b')?.value||'').trim(),
    can_analyze:document.getElementById('nc-a')?.checked?1:0,
    can_strategize:document.getElementById('nc-st')?.checked?1:0,
    peer_review_enabled:document.getElementById('nc-p')?.checked?1:0});
   ov.remove();Toast.success('KI-Experte erstellt!');loadExperts(wrap);
  }catch(e){Toast.error(e.message);btn.disabled=false;btn.textContent='\ud83d\ude80 Erstellen';}
 };
}

function editExp(id,experts,wrap){
 var a=experts.find(function(x){return +x.id===id;});if(!a)return;
 var kw=a.trigger_keywords||[];if(typeof kw==='string')try{kw=JSON.parse(kw);}catch(e){kw=[];}
 closeM();
 var ov=document.createElement('div');ov.className='gl-modal-overlay';
 ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px';
 ov.onclick=function(e){if(e.target===ov)ov.remove();};
 var box=document.createElement('div');
 box.style.cssText='background:#fff;border-radius:16px;max-width:420px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.3);max-height:85vh;overflow-y:auto';
 box.innerHTML='<div style="padding:20px"><h3 style="margin:0 0 16px;color:#1e293b">\u270f\ufe0f '+H.esc(a.display_name)+'</h3>'+
  '<div style="display:grid;gap:10px">'+
   '<div><label class="form-label">Fachgebiet</label><input class="form-input" id="ed-s" value="'+H.esc(a.specialty||'')+'"></div>'+
   '<div><label class="form-label">Bio</label><input class="form-input" id="ed-b" value="'+H.esc(a.bio||'')+'"></div>'+
   '<div><label class="form-label">Keywords</label><input class="form-input" id="ed-k" value="'+H.esc(kw.join(', '))+'"></div>'+
   '<div><label class="form-label">Expertise-Prompt</label><textarea class="form-textarea" id="ed-p" rows="3" style="font-size:12px;resize:vertical">'+H.esc(a.expertise_prompt||'')+'</textarea></div>'+
   '<div style="display:flex;gap:12px;flex-wrap:wrap">'+
    '<label style="font-size:13px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="ed-a"'+(+a.can_analyze?' checked':'')+'> Analyse</label>'+
    '<label style="font-size:13px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="ed-st"'+(+a.can_strategize?' checked':'')+'> Strategie</label>'+
    '<label style="font-size:13px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="ed-pr"'+(+a.peer_review_enabled?' checked':'')+'> Review</label>'+
   '</div></div>'+
  '<div style="display:flex;gap:8px;margin-top:16px;justify-content:flex-end">'+
   '<button class="btn btn-ghost btn-sm" id="ed-x">Abbrechen</button>'+
   '<button class="btn btn-primary btn-sm" id="ed-go">\ud83d\udcbe Speichern</button>'+
  '</div></div>';
 ov.appendChild(box);document.body.appendChild(ov);
 box.querySelector('#ed-x').onclick=function(){ov.remove();};
 box.querySelector('#ed-go').onclick=async function(){
  var kwArr=(document.getElementById('ed-k')?.value||'').split(',').map(function(k){return k.trim().toLowerCase();}).filter(Boolean);
  var btn=this;btn.disabled=true;btn.textContent='Speichere...';
  try{
   await API.put('/admin/fake-members/agents/'+id,{specialty:(document.getElementById('ed-s')?.value||'').trim(),
    bio:(document.getElementById('ed-b')?.value||'').trim(),trigger_keywords:kwArr,
    expertise_prompt:document.getElementById('ed-p')?.value||'',
    can_analyze:document.getElementById('ed-a')?.checked?1:0,
    can_strategize:document.getElementById('ed-st')?.checked?1:0,
    peer_review_enabled:document.getElementById('ed-pr')?.checked?1:0});
   ov.remove();Toast.success('Gespeichert!');loadExperts(wrap);
  }catch(e){Toast.error(e.message);btn.disabled=false;btn.textContent='\ud83d\udcbe Speichern';}
 };
}

async function delExp(id,wrap){
 if(!confirm('KI-Experten entfernen?'))return;
 try{await API.post('/admin/fake-members/agents/'+id+'/demote');Toast.success('Entfernt.');loadExperts(wrap);}
 catch(e){Toast.error(e.message);}
}
function closeM(){document.querySelector('.gl-modal-overlay')?.remove();}
})();
