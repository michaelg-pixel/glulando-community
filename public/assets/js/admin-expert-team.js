/**
 * admin-expert-team.js v3.0
 * v3.0: Full rewrite — promote fake members to experts, independent of community-select
 * Shows 12 specialty-based KI-Experten with edit, promote, and demote capabilities
 */
(function(){
'use strict';

const SPECS = {
  seo:{l:'SEO',i:'\ud83d\udd0d',c:'#22c55e'},
  copywriting:{l:'Copywriting',i:'\u270d\ufe0f',c:'#8b5cf6'},
  ads:{l:'Ads & Performance',i:'\ud83d\udce2',c:'#ef4444'},
  analytics:{l:'Analytics',i:'\ud83d\udcca',c:'#3b82f6'},
  finance:{l:'Finanzen',i:'\ud83d\udcb0',c:'#f59e0b'},
  mindset:{l:'Mindset',i:'\ud83e\udde0',c:'#ec4899'},
  tech:{l:'Technik & KI',i:'\u2699\ufe0f',c:'#06b6d4'},
  design:{l:'Design',i:'\ud83c\udfa8',c:'#a855f7'},
  sales:{l:'Sales',i:'\ud83d\udcbc',c:'#f97316'},
  strategy:{l:'Strategie',i:'\ud83c\udfaf',c:'#14b8a6'},
  content:{l:'Content',i:'\ud83d\udcf1',c:'#6366f1'},
  email:{l:'E-Mail',i:'\ud83d\udce7',c:'#84cc16'}
};

function esc(s){var d=document.createElement('div');d.textContent=s||'';return d.innerHTML;}

window._loadExpertTeam = function(parentEl){
  if(!parentEl)return;
  parentEl.innerHTML='<p style="padding:20px;color:#888">Lade KI-Experten...</p>';
  loadTeam(parentEl);
};

async function loadTeam(root){
  try {
    var r = await API.get('/admin/fake-members/agents');
    if(!r||!r.agents){root.innerHTML=noDataHtml();return;}
    var all=r.agents||[];
    var experts=all.filter(function(a){return a.specialty;});
    var nonExperts=all.filter(function(a){return !a.specialty;});
    var stats=r.activity_stats||{};
    render(root,experts,nonExperts,stats);
  } catch(e){root.innerHTML='<div class="card mt-3"><div class="card-body"><p style="color:#ef4444">Fehler: '+esc(e.message)+'</p></div></div>';}
}

function noDataHtml(){
  return '<div class="card mt-3"><div class="card-body"><p class="text-sm text-muted">Keine Fake Members vorhanden. Erstelle zuerst Fake Members im Tab "Fake Members", dann kannst du sie hier als KI-Experten konfigurieren.</p></div></div>';
}

function render(root,experts,nonExperts,stats){
  var active=experts.filter(function(a){return +a.is_active;}).length;
  var totalActs=0;
  Object.values(stats).forEach(function(m){Object.values(m).forEach(function(v){totalActs+=v;});});

  var usedSpecs={};
  experts.forEach(function(a){if(a.specialty)usedSpecs[a.specialty]=true;});
  var freeSpecs=Object.keys(SPECS).filter(function(k){return !usedSpecs[k];});

  var html='<div class="card mt-3"><div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px">'+
    '<h3 style="margin:0">\ud83e\uddd1\u200d\ud83d\udcbb KI-Experten-Team</h3>'+
    '<span class="text-sm text-muted">'+active+'/'+experts.length+' aktiv \u00b7 '+totalActs+' Aktionen (7T)</span>'+
    '</div><div class="card-body">'+
    '<p class="text-sm text-muted" style="margin:0 0 14px">Themen-Experten f\u00fcr deine Community. Sie reagieren automatisch auf Member-Fragen basierend auf Trigger-Keywords und ihrem Fachgebiet.</p>'+
    '<div id="expert-cards" style="display:grid;gap:10px"></div>'+
    '</div></div>';

  /* Promote section */
  if(nonExperts.length && freeSpecs.length){
    html+='<div class="card mt-3" id="promote-section"><div class="card-header"><h3 style="margin:0">\u2795 Fake Member zum Experten machen</h3></div>'+
      '<div class="card-body"><p class="text-sm text-muted" style="margin:0 0 12px">W\u00e4hle ein Fake Member und weise ein Fachgebiet zu. Der Experte reagiert dann automatisch auf passende Member-Fragen.</p>'+
      '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">'+
      '<div class="form-group" style="flex:1;min-width:160px;margin:0"><label class="form-label" style="font-size:12px">Fake Member</label>'+
      '<select class="form-input" id="promo-member" style="font-size:13px">'+
      nonExperts.map(function(m){return '<option value="'+m.id+'">'+esc(m.display_name)+'</option>';}).join('')+
      '</select></div>'+
      '<div class="form-group" style="flex:1;min-width:160px;margin:0"><label class="form-label" style="font-size:12px">Fachgebiet</label>'+
      '<select class="form-input" id="promo-spec" style="font-size:13px">'+
      freeSpecs.map(function(k){var s=SPECS[k];return '<option value="'+k+'">'+s.i+' '+s.l+'</option>';}).join('')+
      '</select></div>'+
      '<button class="btn btn-primary btn-sm" id="promo-btn" style="height:38px;white-space:nowrap">\ud83d\ude80 Zum Experten</button>'+
      '</div></div></div>';
  }

  root.innerHTML=html;

  /* Render expert cards */
  var grid=document.getElementById('expert-cards');
  if(grid){experts.forEach(function(a){grid.appendChild(buildCard(a,stats));});}

  /* Bind promote */
  var promoBtn=document.getElementById('promo-btn');
  if(promoBtn){
    promoBtn.onclick=async function(){
      var mid=document.getElementById('promo-member')?.value;
      var spec=document.getElementById('promo-spec')?.value;
      if(!mid||!spec)return;
      promoBtn.disabled=true;promoBtn.textContent='...';
      try {
        await API.post('/admin/fake-members/agents/'+mid+'/promote',{specialty:spec});
        Toast.success('Zum Experten bef\u00f6rdert!');
        loadTeam(root);
      } catch(e){Toast.error(e.message);promoBtn.disabled=false;promoBtn.textContent='\ud83d\ude80 Zum Experten';}
    };
  }
}

function buildCard(a,stats){
  var sp=SPECS[a.specialty]||{l:a.specialty,i:'\u2b50',c:'#6366f1'};
  var s=stats[a.id]||{};
  var total=0;Object.values(s).forEach(function(v){total+=v;});
  var kw=(a.trigger_keywords&&typeof a.trigger_keywords==='string')?JSON.parse(a.trigger_keywords):a.trigger_keywords||[];
  var inactive=!+a.is_active;

  var card=document.createElement('div');
  card.style.cssText='border:1px solid var(--border);border-radius:12px;border-left:3px solid '+sp.c+';overflow:hidden;'+(inactive?'opacity:.5;':'');
  card.innerHTML=
    '<div style="padding:12px 14px;cursor:pointer" data-toggle="'+a.id+'">'+
      '<div style="display:flex;align-items:center;gap:10px">'+
        (a.avatar_url?'<img src="'+esc(a.avatar_url)+'" style="width:38px;height:38px;border-radius:50%;object-fit:cover;flex-shrink:0" onerror="this.style.display=\'none\'">':
        '<div style="width:38px;height:38px;border-radius:50%;background:'+sp.c+'18;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0">'+sp.i+'</div>')+
        '<div style="flex:1;min-width:0">'+
          '<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">'+
            '<strong style="font-size:14px">'+esc(a.display_name)+'</strong>'+
            '<span style="background:'+sp.c+'18;color:'+sp.c+';font-size:11px;padding:2px 8px;border-radius:20px;font-weight:600">'+sp.i+' '+sp.l+'</span>'+
          '</div>'+
          '<p class="text-sm text-muted" style="margin:2px 0 0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+esc(a.bio||'')+'</p>'+
        '</div>'+
        '<div style="text-align:right;flex-shrink:0">'+
          '<div class="text-sm text-muted">'+total+' Akt.</div>'+
          '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" class="chev-'+a.id+'" style="transition:transform .2s"><path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" opacity=".4"/></svg>'+
        '</div>'+
      '</div>'+
      (kw.length?'<div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:8px">'+kw.slice(0,6).map(function(k){return '<span style="font-size:10px;padding:1px 6px;border-radius:6px;background:'+sp.c+'10;color:'+sp.c+';border:1px solid '+sp.c+'25">'+esc(k)+'</span>';}).join('')+(kw.length>6?'<span class="text-sm text-muted">+'+String(kw.length-6)+'</span>':'')+'</div>':'')+
    '</div>'+
    '<div id="det-'+a.id+'" style="display:none;padding:0 14px 14px;border-top:1px solid var(--border)">'+
      '<div style="display:grid;gap:10px;margin-top:12px">'+
        '<div><label class="form-label" style="font-size:12px">Trigger-Keywords</label>'+
        '<input class="form-input" id="kw-'+a.id+'" value="'+esc(kw.join(', '))+'" placeholder="seo, ranking, google..." style="font-size:13px">'+
        '<div class="text-sm text-muted" style="margin-top:2px">Kommagetrennt \u2014 Agent reagiert bei diesen W\u00f6rtern</div></div>'+
        '<div><label class="form-label" style="font-size:12px">Expertise-Prompt</label>'+
        '<textarea class="form-textarea" id="ep-'+a.id+'" rows="4" style="font-size:12px;resize:vertical">'+esc(a.expertise_prompt||'')+'</textarea></div>'+
        '<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">'+
          '<label style="font-size:12px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="ca-'+a.id+'"'+(+a.can_analyze?' checked':'')+'>Analyse</label>'+
          '<label style="font-size:12px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="cs-'+a.id+'"'+(+a.can_strategize?' checked':'')+'>Strategie</label>'+
          '<label style="font-size:12px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="pr-'+a.id+'"'+(+a.peer_review_enabled?' checked':'')+'>Peer Review</label>'+
          '<div style="margin-left:auto;display:flex;align-items:center;gap:4px"><span class="text-sm text-muted">Max:</span>'+
          '<input class="form-input" id="mc-'+a.id+'" type="number" min="100" max="1500" value="'+(a.max_response_chars||500)+'" style="width:60px;font-size:12px;padding:4px 6px"></div>'+
        '</div>'+
        '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">'+
          '<button class="btn btn-sm" style="color:#ef4444;border:1px solid #fca5a5;background:rgba(239,68,68,.05)" onclick="window._demoteExp('+a.id+')">Experte entfernen</button>'+
          '<button class="btn btn-primary btn-sm" onclick="window._saveExp('+a.id+')">\ud83d\udcbe Speichern</button>'+
        '</div>'+
      '</div>'+
    '</div>';

  card.querySelector('[data-toggle="'+a.id+'"]').onclick=function(){
    var det=document.getElementById('det-'+a.id);
    var chev=card.querySelector('.chev-'+a.id);
    var open=det.style.display==='none';
    det.style.display=open?'block':'none';
    if(chev)chev.style.transform=open?'rotate(180deg)':'';
  };
  return card;
}

window._saveExp=async function(id){
  var kwRaw=document.getElementById('kw-'+id)?.value||'';
  var keywords=kwRaw.split(',').map(function(k){return k.trim().toLowerCase();}).filter(Boolean);
  try {
    await API.put('/admin/fake-members/agents/'+id,{
      trigger_keywords:keywords,
      expertise_prompt:document.getElementById('ep-'+id)?.value||'',
      can_analyze:document.getElementById('ca-'+id)?.checked?1:0,
      can_strategize:document.getElementById('cs-'+id)?.checked?1:0,
      peer_review_enabled:document.getElementById('pr-'+id)?.checked?1:0,
      max_response_chars:+(document.getElementById('mc-'+id)?.value||500)
    });
    Toast.success('Experte gespeichert!');
  } catch(e){Toast.error(e.message);}
};

window._demoteExp=async function(id){
  if(!confirm('Diesen Experten wirklich zur\u00fcck zum normalen Fake Member machen?'))return;
  try {
    await API.post('/admin/fake-members/agents/'+id+'/demote');
    Toast.success('Experte entfernt.');
    var root=document.getElementById('expert-team-root');
    if(root)loadTeam(root);
  } catch(e){Toast.error(e.message);}
};

})();
