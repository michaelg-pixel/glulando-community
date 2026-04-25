/**
 * admin-autopost-autopilot.js v1.3
 * v1.3: FIX — sucht "Kampagnen-Modus" Header in ALLEN Cards statt nur erster
 *       (Race-Bug: wenn admin-autopost-mode-patch.js zuerst die "AutoPost Modus"-
 *        Card oben einfuegt, war erste Card nicht mehr "Kampagnen-Modus" → Autopilot
 *        wurde nie injiziert. Daher das sporadische Auftauchen)
 * v1.2: "Inklusive"-Badge + Wert-Kommunikation (0 Credits)
 * v1.1: Admin-Branding var(--primary) + Umlaut-Fix
 */
(function(){
'use strict';

var _lastP='',_loaded=false;

function isPage(){return location.pathname==='/admin/community-autopost';}

// v1.3: ALLE Card-Header durchsuchen statt nur den ersten
function findCampaignCard(){
 var headers=document.querySelectorAll('.card .card-header h3');
 for(var i=0;i<headers.length;i++){
  if(headers[i].textContent.trim()==='Kampagnen-Modus'){
   return headers[i].closest('.card');
  }
 }
 return null;
}

async function inject(){
 if(!isPage()||_loaded)return;
 var campBox=findCampaignCard();
 if(!campBox)return;
 if(document.getElementById('ap-autopilot'))return;
 _loaded=true;

 var data=null;
 try{data=await API.post('/admin/community-autopost/autopilot/analyze');}catch(e){}

 var cfg=null;
 try{var r=await API.get('/admin/community-autopost/config');cfg=r?.config||{};}catch(e){}
 var isOn=cfg?.autopost_autopilot==1;

 var freeBadge='<span style="display:inline-flex;align-items:center;gap:3px;font-size:10px;font-weight:700;color:#16a34a;background:rgba(22,163,74,.1);border:1px solid rgba(22,163,74,.2);border-radius:20px;padding:2px 7px;vertical-align:middle;margin-left:6px">&#10004; Inklusive</span>';

 var wrap=document.createElement('div');
 wrap.id='ap-autopilot';
 wrap.innerHTML=
  '<div class="card mb-4" style="border:2px solid '+(isOn?'var(--primary)':'var(--border)')+';transition:border-color .3s">'+
   '<div class="card-body" style="padding:16px 20px">'+
    '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px">'+
     '<div style="display:flex;align-items:center;gap:10px;flex:1;min-width:0">'+
      '<span style="font-size:24px">&#129302;</span>'+
      '<div>'+
       '<div style="font-weight:700;font-size:15px">KI-Autopilot'+freeBadge+'</div>'+
       '<div class="text-sm text-muted" style="margin-top:2px">KI analysiert deine Community-Daten und w&auml;hlt automatisch den besten Kampagnen-Modus &mdash; <strong>kostenlos</strong>, ohne Credits.</div>'+
      '</div>'+
     '</div>'+
     '<label style="position:relative;width:52px;height:28px;cursor:pointer;flex-shrink:0">'+
      '<input type="checkbox" id="ap-auto-tog" style="opacity:0;width:0;height:0"'+(isOn?' checked':'')+'>'+
      '<span id="ap-auto-bg" style="position:absolute;inset:0;background:'+(isOn?'var(--primary)':'#ccc')+';border-radius:14px;transition:.3s"></span>'+
      '<span id="ap-auto-dot" style="position:absolute;top:3px;left:'+(isOn?'26px':'3px')+';width:22px;height:22px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></span>'+
     '</label>'+
    '</div>'+
    '<div id="ap-auto-info" style="margin-top:12px;'+(isOn?'':'display:none')+'">'+
     buildInfo(data, isOn)+
    '</div>'+
   '</div>'+
  '</div>';

 campBox.before(wrap);

 var tog=document.getElementById('ap-auto-tog');
 tog?.addEventListener('change',async function(){
  var on=tog.checked;
  var bg=document.getElementById('ap-auto-bg');
  var dot=document.getElementById('ap-auto-dot');
  var info=document.getElementById('ap-auto-info');
  var card=wrap.querySelector('.card');
  if(bg)bg.style.background=on?'var(--primary)':'#ccc';
  if(dot)dot.style.left=on?'26px':'3px';
  if(card)card.style.borderColor=on?'var(--primary)':'var(--border)';

  var res=await API.post('/admin/community-autopost/autopilot/toggle',{enabled:on});
  if(on&&res){
   if(info){info.innerHTML=buildInfo(res,true);info.style.display='';}
   var campVal=document.getElementById('ap-camp-val');
   if(campVal&&res.campaign)campVal.value=res.campaign;
   highlightCamp(res.campaign);
   Toast.success('KI-Autopilot aktiviert \u2014 '+res.campaign_label);
  }else{
   if(info)info.style.display='none';
   if(!on)Toast.info('Autopilot deaktiviert \u2014 du w\u00e4hlst wieder manuell');
  }
  greyOutCamps(on);
 });

 greyOutCamps(isOn);

 document.getElementById('ap-auto-reanalyze')?.addEventListener('click',async function(){
  var btn=this;btn.disabled=true;btn.textContent='Analysiere...';
  var res=await API.post('/admin/community-autopost/autopilot/analyze');
  btn.disabled=false;btn.textContent='Jetzt neu analysieren';
  if(res){
   var info=document.getElementById('ap-auto-info');
   if(info)info.innerHTML=buildInfo(res,true);
   var campVal=document.getElementById('ap-camp-val');
   if(campVal&&res.campaign)campVal.value=res.campaign;
   highlightCamp(res.campaign);
   Toast.success('Kampagne aktualisiert: '+res.campaign_label);
  }
 });
}

function buildInfo(data,isOn){
 if(!data||!isOn)return '';
 var reasons=(data.reasons||[]).map(function(r){return '<div style="display:flex;gap:6px;align-items:flex-start;font-size:13px;line-height:1.5"><span style="flex-shrink:0">&#128161;</span><span>'+H.esc(r)+'</span></div>';}).join('');
 var sig=data.signals||{};
 var updTxt=data.signals?.last_switch?'Letzte Analyse: '+H.ago(sig.last_switch):'Gerade analysiert';
 return '<div style="background:rgba(var(--primary-rgb,0,168,132),.06);border:1px solid rgba(var(--primary-rgb,0,168,132),.15);border-radius:10px;padding:12px 14px;margin-bottom:10px">'+
  '<div style="font-weight:700;font-size:14px;color:var(--primary);margin-bottom:6px">&#10004; Aktive Kampagne: '+(data.campaign_label||data.campaign||'?')+'</div>'+
  reasons+
  '<div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:10px;padding-top:10px;border-top:1px solid rgba(var(--primary-rgb,0,168,132),.1)">'+
   '<div style="text-align:center;flex:1;min-width:60px"><div style="font-size:16px;font-weight:700">'+(sig.members_total||0)+'</div><div style="font-size:10px;color:#64748b">Members</div></div>'+
   '<div style="text-align:center;flex:1;min-width:60px"><div style="font-size:16px;font-weight:700">'+(sig.new_members_7d||0)+'</div><div style="font-size:10px;color:#64748b">Neu (7T)</div></div>'+
   '<div style="text-align:center;flex:1;min-width:60px"><div style="font-size:16px;font-weight:700;color:'+(sig.eng_trend_pct>0?'#22c55e':sig.eng_trend_pct<-10?'#ef4444':'#64748b')+'">'+(sig.eng_trend_pct>0?'+':'')+sig.eng_trend_pct+'%</div><div style="font-size:10px;color:#64748b">Trend</div></div>'+
  '</div>'+
 '</div>'+
 '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">'+
  '<button class="btn btn-ghost btn-sm" id="ap-auto-reanalyze" style="font-size:12px">Jetzt neu analysieren</button>'+
  '<span class="text-sm text-muted">'+updTxt+' &middot; Inklusive, 0 Credits</span>'+
 '</div>';
}

function highlightCamp(key){
 document.querySelectorAll('.ap-camp').forEach(function(c){
  var on=c.dataset.camp===key;
  c.style.border='2px solid '+(on?'var(--primary)':'var(--border)');
  c.style.background=on?'rgba(var(--primary-rgb,26,158,122),.06)':'transparent';
 });
}

function greyOutCamps(isOn){
 var campBody=document.querySelector('#ap-camp-val')?.closest('.card-body');
 if(campBody){
  campBody.style.opacity=isOn?'0.5':'1';
  campBody.style.pointerEvents=isOn?'none':'auto';
 }
}

setInterval(function(){
 var p=location.pathname;
 if(p!==_lastP){_lastP=p;_loaded=false;}
 if(isPage()&&!_loaded)setTimeout(inject,300);
},400);

})();
