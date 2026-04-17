/**
 * admin-expert-team.js v4.3
 * v4.3: + API.put Polyfill (app.js hat nur get/post/patch/del, put fehlte)
 *       Fix fuer "API.put is not a function" beim Experten-Bearbeiten
 * v4.2: FIX - force dark text colors, override branding variables
 */
(function(){
'use strict';

// v4.3: Polyfill - API.put fehlt in app.js, wird aber von saveExp() gebraucht
if (typeof API !== 'undefined' && typeof API.put !== 'function') {
  API.put = function(path, body) { return this.request('PUT', path, body); };
}

/* Force dark text in expert panel */
var oldExpCss=document.getElementById('expert-team-css');
if(oldExpCss)oldExpCss.remove();
var css=document.createElement('style');css.id='expert-team-css';
css.textContent='#panel-experten .card-header h3{color:#1e293b!important}#panel-experten .text-sm,#panel-experten .text-muted,#panel-experten .text-sm.text-muted,#panel-experten p{color:#64748b!important}#panel-experten .form-label{color:#374151!important}#panel-experten strong{color:#1e293b!important}#panel-experten label{color:#374151!important}#panel-experten .form-input,#panel-experten .form-textarea,#panel-experten select{color:#1e293b!important}#panel-experten .card{border-color:#e2e8f0!important}#panel-experten .card-header{border-color:#e2e8f0!important}#promote-section .text-sm,#promote-section .text-muted,#promote-section p{color:#64748b!important}#promote-section .form-label{color:#374151!important}#promote-section h3{color:#1e293b!important}';
document.head.appendChild(css);

var COLORS=['#22c55e','#8b5cf6','#ef4444','#3b82f6','#f59e0b','#ec4899','#06b6d4','#a855f7','#f97316','#14b8a6','#6366f1','#84cc16','#e11d48','#0891b2','#7c3aed','#059669'];
function specColor(s){if(!s)return'#6366f1';var h=0;for(var i=0;i<s.length;i++)h=s.charCodeAt(i)+((h<<5)-h);return COLORS[Math.abs(h)%COLORS.length];}
function esc(s){var d=document.createElement('div');d.textContent=s||'';return d.innerHTML;}

window._loadExpertTeam=function(parentEl){
  if(!parentEl)return;
  parentEl.innerHTML='<p style="padding:20px;color:#64748b">Lade KI-Experten...</p>';
  loadTeam(parentEl);
};

async function loadTeam(root){
  try {
    var r=await API.get('/admin/fake-members/agents');
    if(!r||!r.agents){root.innerHTML='<div class="card mt-3"><div class="card-body"><p style="color:#64748b">Keine KI-Experten vorhanden. Erstelle zuerst Agenten \u00fcber die Experten-Verwaltung.</p></div></div>';return;}
    var all=r.agents||[];
    var experts=all.filter(function(a){return a.specialty;});
    var nonExperts=all.filter(function(a){return !a.specialty;});
    render(root,experts,nonExperts,r.activity_stats||{},r.community_name||'');
  } catch(e){root.innerHTML='<div class="card mt-3"><div class="card-body"><p style="color:#ef4444">Fehler: '+esc(e.message)+'</p></div></div>';}
}

function render(root,experts,nonExperts,stats,comName){
  var active=experts.filter(function(a){return +a.is_active;}).length;
  var totalActs=0;
  Object.values(stats).forEach(function(m){Object.values(m).forEach(function(v){totalActs+=v;});});
  var usedSpecs=experts.map(function(a){return a.specialty;});

  var html='<div class="card mt-3"><div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px">'+
    '<h3 style="margin:0;color:#1e293b">\ud83e\uddd1\u200d\ud83d\udcbb KI-Experten-Team</h3>'+
    '<span style="font-size:13px;color:#64748b">'+active+'/'+experts.length+' aktiv \u00b7 '+totalActs+' Aktionen (7T)</span>'+
    '</div><div class="card-body">'+
    '<p style="margin:0 0 14px;font-size:13px;color:#64748b">Themen-Experten f\u00fcr deine Community. Sie antworten automatisch auf Member-Fragen basierend auf Trigger-Keywords und ihrem Fachgebiet \u2014 sie posten nicht selbst\u00e4ndig.</p>'+
    '<div id="expert-cards" style="display:grid;gap:10px"></div>'+
    '</div></div>';

  if(nonExperts.length){
    html+='<div class="card mt-3" id="promote-section"><div class="card-header"><h3 style="margin:0;color:#1e293b">\u2795 Neuen Experten zuweisen</h3></div><div class="card-body">'+
      '<p style="margin:0 0 12px;font-size:13px;color:#64748b">W\u00e4hle einen Agenten und gib ein Fachgebiet ein. Die KI generiert automatisch den Expertise-Prompt und passende Trigger-Keywords.</p>'+
      '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">'+
        '<div style="flex:1;min-width:140px"><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">Agent</label>'+
        '<select class="form-input" id="promo-member" style="font-size:13px;color:#1e293b">'+
        nonExperts.map(function(m){return '<option value="'+m.id+'">'+esc(m.display_name)+'</option>';}).join('')+
        '</select></div>'+
        '<div style="flex:1;min-width:140px"><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">Fachgebiet</label>'+
        '<input class="form-input" id="promo-spec" placeholder="z.B. Ern\u00e4hrung, SEO, Trading..." style="font-size:13px;color:#1e293b"></div>'+
        '<button class="btn btn-primary btn-sm" id="promo-btn" style="height:38px;white-space:nowrap">\ud83d\ude80 Zuweisen</button>'+
      '</div>'+
      '<div id="spec-suggest-area" style="margin-top:12px"></div>'+
      (comName?'<button class="btn btn-ghost btn-sm" id="suggest-btn" style="margin-top:8px;color:#64748b">\u2728 KI-Vorschl\u00e4ge f\u00fcr "'+esc(comName)+'"</button>':'')+
      '</div></div>';
  }

  root.innerHTML=html;
  var grid=document.getElementById('expert-cards');
  if(grid){experts.forEach(function(a){grid.appendChild(buildCard(a,stats,root));});}

  var promoBtn=document.getElementById('promo-btn');
  if(promoBtn){
    promoBtn.onclick=async function(){
      var mid=document.getElementById('promo-member')?.value;
      var spec=(document.getElementById('promo-spec')?.value||'').trim();
      if(!mid||!spec){Toast.error('Bitte Agent und Fachgebiet angeben.');return;}
      promoBtn.disabled=true;
      promoBtn.innerHTML='\u2728 KI generiert Prompt &amp; Keywords...';
      promoBtn.style.minWidth=promoBtn.offsetWidth+'px';
      try {
        var r=await API.post('/admin/fake-members/agents/'+mid+'/promote',{specialty:spec});
        Toast.success('Experte erstellt!'+(r?.ai_generated?' KI hat Prompt & Keywords generiert.':''));
        loadTeam(root);
      } catch(e){Toast.error(e.message);promoBtn.disabled=false;promoBtn.innerHTML='\ud83d\ude80 Zuweisen';promoBtn.style.minWidth='';}
    };
  }

  var suggestBtn=document.getElementById('suggest-btn');
  if(suggestBtn){
    suggestBtn.onclick=function(){
      var suggestions=generateSuggestions(comName,usedSpecs);
      var area=document.getElementById('spec-suggest-area');
      if(area){
        area.innerHTML='<div style="margin-bottom:6px;font-size:13px;color:#64748b">Vorschl\u00e4ge (klicken zum \u00dcbernehmen):</div>'+
          '<div style="display:flex;gap:6px;flex-wrap:wrap">'+suggestions.map(function(s){
            var c=specColor(s);
            return '<button class="btn btn-sm" style="background:'+c+'12;color:'+c+';border:1px solid '+c+'30;font-size:12px" data-sug="'+esc(s)+'">'+esc(s)+'</button>';
          }).join('')+'</div>';
        area.querySelectorAll('[data-sug]').forEach(function(b){
          b.onclick=function(){document.getElementById('promo-spec').value=b.dataset.sug;};
        });
      }
    };
  }
}

function generateSuggestions(name,used){
  var n=(name||'').toLowerCase();var all=[];
  var maps={
    'fitness':['Krafttraining','Cardio','Ern\u00e4hrung','Stretching','Motivation','Abnehmen','Supplements','Lauftraining','HIIT','Yoga','Bodybuilding','Regeneration'],
    'abnehm':['Ern\u00e4hrungsplan','Kalorienz\u00e4hlen','Intervallfasten','Motivation','Rezepte','Bewegung','Mindset','Stoffwechsel','Di\u00e4tformen','Meal Prep','Supplements','Erfolgsgeschichten'],
    'ern\u00e4hr':['Makron\u00e4hrstoffe','Meal Prep','Rezepte','Supplements','Intervallfasten','Allergien','Kinderern\u00e4hrung','Achtsamkeit','Darmgesundheit','Superfoods','Di\u00e4tformen','Kochen'],
    'keto':['Keto-Grundlagen','Makros','Rezepte','Meal Prep','Supplements','Intermittent Fasting','Keto-Fehler','Einkaufslisten','Keto-Sport','Keto-Desserts','Keto-Drinks','Erfahrungen'],
    'trad':['Chartanalyse','Risikomanagement','Daytrading','Swing Trading','Fundamentalanalyse','Psychologie','Portfolio','Optionen','Forex','Aktien','Krypto','Steuern'],
    'krypto':['Bitcoin','Ethereum','DeFi','NFTs','Wallets','Trading','Mining','Staking','Sicherheit','Altcoins','Chartanalyse','Regulierung'],
    'market':['SEO','Copywriting','Ads','Analytics','E-Mail','Content','Social Media','Funnel','Branding','Sales','Strategie','Design'],
    'coach':['Mindset','Kommunikation','F\u00fchrung','Zeitmanagement','Zielsetzung','Konfliktl\u00f6sung','Motivation','Resilienz','Karriere','Work-Life-Balance','Pr\u00e4sentation','Networking'],
    'immobil':['Kauf-Strategie','Finanzierung','Renditerechnung','Steuern','Mietrecht','Renovierung','Standortanalyse','Verwaltung','Crowdinvesting','Gewerbeimmobilien','Neubau','Verhandlung'],
    'e-com':['Shop-Aufbau','Produktfindung','Conversion','Logistik','Amazon FBA','Dropshipping','Payment','SEO','Ads','Skalierung','Kundenservice','Recht'],
    'social':['Instagram','TikTok','YouTube','LinkedIn','Reels','Storytelling','Hashtags','Analytics','Community','Ads','Influencer','Content-Plan'],
    'business':['Strategie','Finanzen','Leadership','Skalierung','Operations','Sales','Marketing','Mindset','Networking','Automatisierung','Team','Recht'],
    'kurs':['Kursdesign','Didaktik','Lernmethoden','Technik','Video','Community','Pricing','Launch','Gamification','Feedback','Zertifikate','Marketing'],
    'digital':['Digitalstrategie','Tools','Automatisierung','KI','No-Code','Produktivit\u00e4t','Cloud','Sicherheit','Daten','Websites','Apps','Integration'],
  };
  for(var key in maps){if(n.indexOf(key)!==-1){all=maps[key];break;}}
  if(!all.length)all=['Grundlagen','Fortgeschritten','Praxis','Theorie','Tools','Strategie','Mindset','Community','FAQ','Best Practices','Trends','Spezialthemen'];
  return all.filter(function(s){return used.indexOf(s)===-1;}).slice(0,12);
}

function buildCard(a,stats,root){
  var col=specColor(a.specialty);
  var s=stats[a.id]||{};var total=0;Object.values(s).forEach(function(v){total+=v;});
  var kw=(a.trigger_keywords&&typeof a.trigger_keywords==='string')?JSON.parse(a.trigger_keywords):a.trigger_keywords||[];
  var inactive=!+a.is_active;
  var card=document.createElement('div');
  card.style.cssText='border:1px solid #e2e8f0;border-radius:12px;border-left:3px solid '+col+';overflow:hidden;'+(inactive?'opacity:.5;':'');
  card.innerHTML=
    '<div style="padding:12px 14px;cursor:pointer" data-toggle="'+a.id+'">'+
      '<div style="display:flex;align-items:center;gap:10px">'+
        (a.avatar_url?'<img src="'+esc(a.avatar_url)+'" style="width:38px;height:38px;border-radius:50%;object-fit:cover;flex-shrink:0" onerror="this.style.display=\'none\'">':
        '<div style="width:38px;height:38px;border-radius:50%;background:'+col+'18;display:flex;align-items:center;justify-content:center;font-size:16px;font-weight:700;color:'+col+';flex-shrink:0">'+esc((a.specialty||'?')[0].toUpperCase())+'</div>')+
        '<div style="flex:1;min-width:0">'+
          '<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">'+
            '<strong style="font-size:14px;color:#1e293b">'+esc(a.display_name)+'</strong>'+
            '<span style="background:'+col+'18;color:'+col+';font-size:11px;padding:2px 8px;border-radius:20px;font-weight:600">'+esc(a.specialty)+'</span>'+
          '</div>'+
          '<p style="margin:2px 0 0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:13px;color:#64748b">'+esc(a.bio||'')+'</p>'+
        '</div>'+
        '<div style="text-align:right;flex-shrink:0">'+
          '<div style="font-size:13px;color:#64748b">'+total+' Akt.</div>'+
          '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" class="chev-'+a.id+'" style="transition:transform .2s"><path d="M4 6l4 4 4-4" stroke="#94a3b8" stroke-width="1.5" stroke-linecap="round"/></svg>'+
        '</div>'+
      '</div>'+
      (kw.length?'<div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:8px">'+kw.slice(0,6).map(function(k){return '<span style="font-size:10px;padding:1px 6px;border-radius:6px;background:'+col+'10;color:'+col+';border:1px solid '+col+'25">'+esc(k)+'</span>';}).join('')+(kw.length>6?'<span style="font-size:12px;color:#94a3b8">+'+String(kw.length-6)+'</span>':'')+'</div>':'')+
    '</div>'+
    '<div id="det-'+a.id+'" style="display:none;padding:0 14px 14px;border-top:1px solid #e2e8f0">'+
      '<div style="display:grid;gap:10px;margin-top:12px">'+
        '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">'+
          '<div><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">Fachgebiet</label>'+
          '<input class="form-input" id="sp-'+a.id+'" value="'+esc(a.specialty||'')+'" style="font-size:13px;color:#1e293b"></div>'+
          '<div><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">Trigger-Keywords</label>'+
          '<input class="form-input" id="kw-'+a.id+'" value="'+esc(kw.join(', '))+'" placeholder="keyword1, keyword2..." style="font-size:13px;color:#1e293b"></div>'+
        '</div>'+
        '<div><label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:4px">Expertise-Prompt</label>'+
        '<textarea class="form-textarea" id="ep-'+a.id+'" rows="3" style="font-size:12px;resize:vertical;color:#1e293b">'+esc(a.expertise_prompt||'')+'</textarea></div>'+
        '<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">'+
          '<label style="font-size:12px;display:flex;align-items:center;gap:4px;color:#374151"><input type="checkbox" id="ca-'+a.id+'"'+(+a.can_analyze?' checked':'')+'>Analyse</label>'+
          '<label style="font-size:12px;display:flex;align-items:center;gap:4px;color:#374151"><input type="checkbox" id="cs-'+a.id+'"'+(+a.can_strategize?' checked':'')+'>Strategie</label>'+
          '<label style="font-size:12px;display:flex;align-items:center;gap:4px;color:#374151"><input type="checkbox" id="pr-'+a.id+'"'+(+a.peer_review_enabled?' checked':'')+'>Peer Review</label>'+
          '<div style="margin-left:auto;display:flex;align-items:center;gap:4px"><span style="font-size:13px;color:#64748b">Max:</span>'+
          '<input class="form-input" id="mc-'+a.id+'" type="number" min="100" max="1500" value="'+(a.max_response_chars||500)+'" style="width:60px;font-size:12px;padding:4px 6px;color:#1e293b"></div>'+
        '</div>'+
        '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">'+
          '<button class="btn btn-sm" style="color:#ef4444;border:1px solid #fca5a5;background:rgba(239,68,68,.05)" data-demote="'+a.id+'">Experte entfernen</button>'+
          '<button class="btn btn-primary btn-sm" data-save="'+a.id+'">\ud83d\udcbe Speichern</button>'+
        '</div>'+
      '</div>'+
    '</div>';
  card.querySelector('[data-toggle="'+a.id+'"]').onclick=function(){
    var det=document.getElementById('det-'+a.id);var chev=card.querySelector('.chev-'+a.id);
    var open=det.style.display==='none';det.style.display=open?'block':'none';
    if(chev)chev.style.transform=open?'rotate(180deg)':'';
  };
  card.querySelector('[data-save="'+a.id+'"]').onclick=function(){saveExp(a.id);};
  card.querySelector('[data-demote="'+a.id+'"]').onclick=function(){demoteExp(a.id,root);};
  return card;
}

async function saveExp(id){
  var kwRaw=document.getElementById('kw-'+id)?.value||'';
  var keywords=kwRaw.split(',').map(function(k){return k.trim().toLowerCase();}).filter(Boolean);
  try {
    await API.put('/admin/fake-members/agents/'+id,{
      specialty:(document.getElementById('sp-'+id)?.value||'').trim(),
      trigger_keywords:keywords,expertise_prompt:document.getElementById('ep-'+id)?.value||'',
      can_analyze:document.getElementById('ca-'+id)?.checked?1:0,
      can_strategize:document.getElementById('cs-'+id)?.checked?1:0,
      peer_review_enabled:document.getElementById('pr-'+id)?.checked?1:0,
      max_response_chars:+(document.getElementById('mc-'+id)?.value||500)
    });Toast.success('Experte gespeichert!');
  } catch(e){Toast.error(e.message);}
}

async function demoteExp(id,root){
  if(!confirm('Experte zuru\u0308ck zum normalen Agenten machen?'))return;
  try {await API.post('/admin/fake-members/agents/'+id+'/demote');Toast.success('Experte entfernt.');loadTeam(root);
  } catch(e){Toast.error(e.message);}
}
})();
