/**
 * member-dashboard-channel-filter.js v1.2
 * v1.2: FIX Race-Condition — kein _origSwitch fuer channels, eigene UI-Updates
 * v1.1: ico/avatar im Item, Post-Count Badge, image_url Support
 * v1.0: Community filter pills for channels section
 */
(function(){
if(typeof WaDash==='undefined')return;

var _allSpaces=[],_communities=[],_selCom='all',_origSwitch=WaDash.switchSection;

WaDash.switchSection=function(s,isInit){
 if(s==='channels'){
  _selCom='all';
  /* v1.2: KEIN _origSwitch — verhindert Race-Condition mit loadSection */
  /* Stattdessen manuelle UI-Updates */
  document.querySelectorAll('.wa-rb[data-s]').forEach(function(b){b.classList.toggle('active',b.dataset.s==='channels');});
  document.querySelectorAll('.wa-mob-tabs button').forEach(function(b){b.classList.toggle('active',b.dataset.s==='channels');});
  var t=document.getElementById('wa-lh-title');if(t)t.textContent='Kan\u00e4le';
  var fl=document.getElementById('wa-filters');if(fl)fl.innerHTML='';
  if(!isInit){
   var w=document.getElementById('wa-welcome');if(w)w.style.display='';
   var ct=document.getElementById('wa-ct');if(ct)ct.innerHTML='<div class="wa-welcome" id="wa-welcome"><div class="wa-welcome-ico">&#128172;</div><h3>Kan\u00e4le</h3><p>W\u00e4hle einen Kanal.</p></div>';
   document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
  }
  loadAllChannels();
  return;
 }
 _origSwitch.call(WaDash,s,isInit);
};

async function loadAllChannels(){
 var box=document.getElementById('wa-items');
 var fl=document.getElementById('wa-filters');
 if(!box)return;
 box.innerHTML='<div class="wa-empty">Lade Kan\u00e4le...</div>';

 try{
  var r=await API.get('/hub/communities');
  _communities=(r&&r.communities)?r.communities:[];
 }catch(e){_communities=[];}

 /* Fallback: wenn /hub/communities leer, nutze Standard-Spaces API */
 if(!_communities.length){
  try{
   var sr=await API.get('/spaces');
   var spaces=(sr&&sr.spaces)?sr.spaces:[];
   if(spaces.length){
    _allSpaces=spaces;
    window._waSpacesCache=_allSpaces;
    renderFilteredChannels(box);
    return;
   }
  }catch(e){}
  box.innerHTML='<div class="wa-empty">Keine Kan\u00e4le</div>';
  return;
 }

 var promises=_communities.map(function(c){
  return API.get('/spaces?webapp_id='+c.webapp_id).then(function(res){
   var spaces=(res&&res.spaces)?res.spaces:[];
   spaces.forEach(function(s){s._community_name=c.name;s._community_id=c.webapp_id;s._community_color=c.primary_color||'#00a884';s._community_logo=c.logo_url||'';});
   return spaces;
  }).catch(function(){return[];});
 });
 var results=await Promise.all(promises);
 _allSpaces=[].concat.apply([],results);
 window._waSpacesCache=_allSpaces;

 renderCommunityPills(fl);
 renderFilteredChannels(box);
}

function renderCommunityPills(fl){
 if(!fl)return;
 if(_communities.length<=1){fl.innerHTML='';return;}

 var html='<button class="wa-fb'+(_selCom==='all'?' active':'')+'" data-cf="all">Alle</button>';
 _communities.forEach(function(c){
  var ini=(c.name||'?')[0].toUpperCase();
  var col=c.primary_color||'#00a884';
  html+='<button class="wa-fb'+(_selCom===''+c.webapp_id?' active':'')+'" data-cf="'+c.webapp_id+'" style="--pill-color:'+col+'">';
  if(c.logo_url){
   html+='<img src="'+H.esc(c.logo_url)+'" style="width:16px;height:16px;border-radius:4px;margin-right:4px;vertical-align:middle">';
  }else{
   html+='<span style="display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:4px;background:'+col+'18;color:'+col+';font-size:10px;font-weight:700;margin-right:4px;vertical-align:middle">'+ini+'</span>';
  }
  html+=H.esc(c.name)+'</button>';
 });
 fl.innerHTML=html;

 fl.querySelectorAll('.wa-fb[data-cf]').forEach(function(b){
  b.addEventListener('click',function(){
   _selCom=b.dataset.cf;
   fl.querySelectorAll('.wa-fb').forEach(function(x){x.classList.toggle('active',x.dataset.cf===_selCom);});
   renderFilteredChannels(document.getElementById('wa-items'));
  });
 });
}

function renderFilteredChannels(box){
 if(!box)return;
 var spaces=_allSpaces;
 if(_selCom!=='all'){
  spaces=spaces.filter(function(s){return''+s._community_id===_selCom;});
 }

 if(!spaces.length){
  box.innerHTML='<div class="wa-empty">Keine Kan\u00e4le'+((_selCom!=='all')?' in dieser Community':'')+'</div>';
  return;
 }

 var html='';
 if(_selCom==='all'&&_communities.length>1){
  var grouped={};
  spaces.forEach(function(s){
   var key=s._community_id||'default';
   if(!grouped[key])grouped[key]={name:s._community_name||'Community',color:s._community_color||'#00a884',spaces:[]};
   grouped[key].spaces.push(s);
  });
  Object.keys(grouped).forEach(function(key){
   var g=grouped[key];
   html+='<div class="wa-com-label" style="display:flex;align-items:center;gap:6px;border-left:3px solid '+g.color+';padding-left:8px">'+H.esc(g.name)+'</div>';
   g.spaces.forEach(function(s){html+=spaceItemHtml(s);});
  });
 }else{
  spaces.forEach(function(s){html+=spaceItemHtml(s);});
 }

 box.innerHTML=html;

 box.querySelectorAll('.wa-it[data-id]').forEach(function(el){
  el.addEventListener('click',function(){
   var sid=el.dataset.id.replace('sp-','');
   var sp=_allSpaces.find(function(s){return''+s.id===sid;});
   if(!sp)return;
   try{localStorage.setItem('gl_last_community',''+sp._community_id);}catch(e){}
   var item={
    id:el.dataset.id,
    type:'space',
    name:sp.name||'Space',
    ico:sp.icon||'&#128172;',
    avatar:sp.image_url||null,
    raw:sp
   };
   if(typeof WaDash!=='undefined')WaDash.selectItem(el.dataset.id,item);
  });
 });
}

function spaceItemHtml(s){
 var col=s.color||'#6366F1';
 var pc=parseInt(s.post_count)||0;
 var avHtml='';
 if(s.image_url){
  avHtml='<img src="'+H.esc(s.image_url)+'" style="width:100%;height:100%;object-fit:cover;border-radius:12px">';
 } else {
  avHtml=s.icon||'&#128172;';
 }
 return '<div class="wa-it" data-id="sp-'+s.id+'">'
  +'<div class="wa-it-av" style="border-radius:12px;background:'+col+'15;font-size:20px;display:flex;align-items:center;justify-content:center">'+avHtml+'</div>'
  +'<div class="wa-it-info">'
  +'<div class="wa-it-name">'+H.esc(s.name||'Space')+'</div>'
  +'<div class="wa-it-msg">'+H.esc(s.description?H.truncate(s.description,45):'')
  +(pc>0?' <span style="background:#25d366;color:#fff;font-size:10px;font-weight:700;padding:1px 6px;border-radius:8px">'+pc+'</span>':'')
  +'</div>'
  +'</div></div>';
}
})();
