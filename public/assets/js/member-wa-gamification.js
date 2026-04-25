/**
 * member-wa-gamification.js v1.3
 * v1.3: Direkt-CTA in Reward-Detail bei freigeschalteten Inhalten
 *       (Kurs/Webinar/VSL → öffnet die jeweilige Member-Seite,
 *        plus Hinweis "Du findest ihn unter Kurse")
 * v1.2: Reward-Detail Bild-Skalierung (object-fit:contain + bg)
 *       Beschreibung mit white-space:pre-wrap fuer Zeilenumbrueche
 * v1.1: Removed mobile tab injection (Rewards accessible via Menü/Settings)
 * Desktop Rail Trophy-Icon bleibt erhalten
 */
(function(){
if(typeof Router==='undefined')return;

var svgTrophy='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 9H4.5a2.5 2.5 0 010-5H6"/><path d="M18 9h1.5a2.5 2.5 0 000-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20 17 22"/><path d="M18 2H6v7a6 6 0 0012 0V2z"/></svg>';

var _gamiPatchInt=setInterval(function(){
 var shell=document.getElementById('wa-shell');
 if(!shell||shell.dataset.gamiPatch)return;

 // === RAIL: Trophy-Icon einf\u00fcgen (nur Desktop) ===
 var railTop=shell.querySelector('.wa-rail-top');
 if(!railTop)return;
 shell.dataset.gamiPatch='1';

 if(!railTop.querySelector('[data-s="rewards"]')){
  var btn=document.createElement('button');
  btn.className='wa-rb';
  btn.dataset.s='rewards';
  btn.title='Rewards';
  btn.innerHTML=svgTrophy;
  railTop.appendChild(btn);

  btn.addEventListener('click',function(){
   activateRewards();
  });
 }
},500);

function activateRewards(){
 var shell=document.getElementById('wa-shell');
 if(!shell)return;

 shell.querySelectorAll('.wa-rb[data-s]').forEach(function(b){
  b.classList.toggle('active',b.dataset.s==='rewards');
 });
 shell.querySelectorAll('#wa-mob-tabs button[data-s]').forEach(function(b){
  b.classList.toggle('active',b.dataset.s==='rewards');
 });

 var title=document.getElementById('wa-lh-title');
 if(title)title.textContent='Rewards';

 var fl=document.getElementById('wa-filters');
 if(fl)fl.innerHTML='';

 shell.classList.remove('wa-show-ct');
 var ct=document.getElementById('wa-ct');
 if(ct)ct.innerHTML='<div class="wa-welcome" id="wa-welcome"><div class="wa-welcome-ico">&#127942;</div><h3>Rewards</h3><p>W&auml;hle einen Reward zum Einl&ouml;sen.</p></div>';

 loadRewards();
}

async function loadRewards(){
 var box=document.getElementById('wa-items');
 if(!box)return;
 box.innerHTML='<div class="wa-empty">Lade...</div>';

 try{
  var data=await API.get('/gamification/rewards');
  var rewards=data?.rewards||[];
  var balance=data?.balance??0;

  var html='';
  html+='<div style="padding:16px 20px;text-align:center;border-bottom:1px solid #e9edef">';
  html+='<div style="font-size:32px;font-weight:700;color:#00a884">&#129689; '+balance+'</div>';
  html+='<div style="font-size:13px;color:#667781;margin-top:4px">Deine Punkte</div>';
  html+='</div>';

  if(!rewards.length){
   html+='<div class="wa-empty" style="margin-top:40px">';
   html+='<div style="font-size:40px;margin-bottom:8px">&#127873;</div>';
   html+='Noch keine Rewards verf&uuml;gbar</div>';
  }else{
   rewards.forEach(function(r){
    var redeemed=parseInt(r.already_redeemed)>0;
    var canRedeem=balance>=r.points_cost&&!redeemed;
    html+='<div class="wa-it" data-reward="'+r.id+'" style="'+(redeemed?'opacity:0.6;':'')+'">';
    html+='<div class="wa-it-av" style="border-radius:10px;background:'+(redeemed?'#e8f5e9':'#fff8e1')+'">';
    html+=r.image_url?'<img src="'+H.esc(r.image_url)+'" style="border-radius:10px">':'&#127873;';
    html+='</div>';
    html+='<div class="wa-it-info">';
    html+='<div class="wa-it-row"><span class="wa-it-name">'+H.esc(r.title)+'</span>';
    if(redeemed)html+='<span style="font-size:12px;color:#00a884">&#9989;</span>';
    html+='</div>';
    html+='<div class="wa-it-row"><span class="wa-it-msg">&#129689; '+r.points_cost+' Punkte</span>';
    if(canRedeem)html+='<span class="wa-badge" style="background:#00a884">Einl&ouml;sen</span>';
    else if(!redeemed)html+='<span style="font-size:11px;color:#667781">Noch '+(r.points_cost-balance)+' n&ouml;tig</span>';
    html+='</div></div></div>';
   });
  }
  box.innerHTML=html;

  box.querySelectorAll('[data-reward]').forEach(function(el){
   el.addEventListener('click',function(){
    var rid=el.dataset.reward;
    var r=rewards.find(function(x){return''+x.id===rid;});
    if(r)openRewardDetail(r,balance);
   });
  });
 }catch(e){
  box.innerHTML='<div class="wa-empty">Fehler beim Laden</div>';
 }
}

// Direkt-CTA HTML fuer freigeschaltete Inhalte (Kurs/Webinar/VSL)
function _unlockedCta(r){
 var refId=r.reward_reference_id?parseInt(r.reward_reference_id):0;
 var btnStyle='display:flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:14px;border-radius:10px;background:#00a884;color:#fff;font-size:15px;font-weight:600;text-decoration:none;margin-bottom:10px;box-sizing:border-box';
 var hintStyle='display:flex;align-items:center;gap:8px;padding:10px 12px;background:#f0f9f5;border-left:3px solid #00a884;border-radius:6px;color:#3a5a4d;font-size:13px;line-height:1.4;margin-bottom:8px';

 if(r.reward_type==='course'&&refId){
  return '<div style="'+hintStyle+'"><span style="font-size:18px">&#128218;</span><span>Du findest diesen Kurs auch jederzeit unter <strong>Kurse</strong> in der Community.</span></div>'+
   '<a href="/courses/'+refId+'" data-link style="'+btnStyle+'"><span>&#9654;&#65039;</span> Kurs jetzt ansehen</a>'+
   '<a href="/courses" data-link style="display:block;text-align:center;color:#00a884;text-decoration:none;font-size:13px;padding:6px;font-weight:500">&rarr; Alle meine Kurse</a>';
 }
 if(r.reward_type==='webinar'&&refId){
  return '<div style="'+hintStyle+'"><span style="font-size:18px">&#127909;</span><span>Du findest dieses Webinar in der Community unter <strong>Webinare</strong>.</span></div>'+
   '<a href="/webinars/'+refId+'" data-link style="'+btnStyle+'"><span>&#127909;</span> Webinar &ouml;ffnen</a>';
 }
 if(r.reward_type==='vsl'&&refId){
  return '<a href="/vsl/'+refId+'" data-link style="'+btnStyle+'"><span>&#9654;&#65039;</span> Video ansehen</a>';
 }
 return '';
}

function openRewardDetail(r,balance){
 var shell=document.getElementById('wa-shell');
 if(shell)shell.classList.add('wa-show-ct');

 var ct=document.getElementById('wa-ct');
 if(!ct)return;

 var redeemed=parseInt(r.already_redeemed)>0;
 var canRedeem=balance>=r.points_cost&&!redeemed;
 var desc=(r.description||'').trim();

 // Bild: object-fit:contain zeigt vollstaendiges Bild + dezenter Hintergrund
 var imgBlock=r.image_url
  ?'<div style="width:100%;background:#f0f2f5;border-radius:12px;margin-bottom:16px;display:flex;align-items:center;justify-content:center;overflow:hidden;">'
   +'<img src="'+H.esc(r.image_url)+'" style="width:100%;max-height:340px;object-fit:contain;display:block">'
  +'</div>'
  :'';

 var unlockedCta=redeemed?_unlockedCta(r):'';

 ct.innerHTML='<div style="padding:24px;max-width:560px;margin:0 auto">'+
  '<button class="wa-ct-back" id="rw-back" style="background:none;border:none;cursor:pointer;font-size:14px;color:#00a884;padding:8px 0;margin-bottom:16px;display:flex;align-items:center;gap:6px">&larr; Zur&uuml;ck</button>'+
  imgBlock+
  '<h2 style="font-size:20px;font-weight:700;margin-bottom:8px">'+H.esc(r.title)+'</h2>'+
  (desc?'<p style="font-size:14px;color:#667781;margin-bottom:16px;line-height:1.5;white-space:pre-wrap">'+H.esc(desc)+'</p>':'')+
  '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px">'+
   '<span style="background:#fff8e1;padding:6px 12px;border-radius:16px;font-size:13px;font-weight:600">&#129689; '+r.points_cost+' Punkte</span>'+
   (redeemed?'<span style="background:#e8f5e9;padding:6px 12px;border-radius:16px;font-size:13px;color:#00a884">&#9989; Freigeschaltet</span>':'')+
  '</div>'+
  unlockedCta+
  (canRedeem?'<button id="rw-redeem" style="width:100%;padding:12px;border:none;border-radius:10px;background:#00a884;color:#fff;font-size:15px;font-weight:600;cursor:pointer">&#127881; Jetzt einl&ouml;sen</button>':'')+
  (!canRedeem&&!redeemed?'<div style="text-align:center;padding:16px;background:#f0f2f5;border-radius:10px;color:#667781;font-size:14px">Noch '+(r.points_cost-balance)+' Punkte n&ouml;tig</div>':'')+
 '</div>';

 document.getElementById('rw-back')?.addEventListener('click',function(){
  shell.classList.remove('wa-show-ct');
 });

 document.getElementById('rw-redeem')?.addEventListener('click',async function(){
  if(!confirm('Wirklich einl\u00f6sen? Die Punkte werden abgezogen.'))return;
  var btn=document.getElementById('rw-redeem');
  btn.disabled=true;btn.textContent='...';
  var res=await API.post('/gamification/redeem/'+r.id);
  if(res){Toast.success(res.message||'Eingel\u00f6st!');loadRewards();}
  else{btn.disabled=false;btn.textContent='Erneut versuchen';}
 });
}

// Cleanup bei Navigation weg
var _lastPath='';
setInterval(function(){
 var p=location.pathname;
 if(p!==_lastPath){
  _lastPath=p;
  if(p!=='/dashboard'){
   var shell=document.getElementById('wa-shell');
   if(shell)delete shell.dataset.gamiPatch;
  }
 }
},500);

})();
