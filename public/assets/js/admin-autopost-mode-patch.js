/**
 * admin-autopost-mode-patch.js v1.3
 * v1.3 (2026-06-12): "Nur KI-Kommentare"/"Beides" schalten jetzt auch die
 *      echte Kommentar-Engine scharf. Beim Speichern wird zusaetzlich ein
 *      2. Call an /admin/community-ai/config gesendet, der auto_reply_mode
 *      auf 'smart' setzt (nur bei mode 'comments'|'both'). Vorher war der
 *      Modus rein kosmetisch — KI-Kommentare auf Member-Posts laufen ueber
 *      community_ai_config.auto_reply_mode, nicht ueber autopost_comment_*.
 *      Nicht-destruktiv: bei mode='posts' wird auto_reply_mode NICHT
 *      angefasst (User-Einstellung unter /admin/community-ai bleibt erhalten).
 * v1.2: Fix _done guard conflict
 * v1.1: Fix double API call, preview btn hide, safer save hook
 */
(function(){
'use strict';
var _injected=false,_loading=false,_lastP='';

function isPage(){return location.pathname==='/admin/community-autopost';}

async function inject(){
 if(!isPage()||_injected)return;
 var title=document.querySelector('.page-title');
 if(!title)return;
 _injected=true;

 var cfg=window._apCfgData||{};
 var mode=cfg.autopost_mode||'both';

 var MODES=[
  {v:'posts',   i:'&#128221;',l:'Nur KI-Posts',      d:'KI erstellt neue Beitr&auml;ge in deiner Community'},
  {v:'comments',i:'&#128172;',l:'Nur KI-Kommentare', d:'KI kommentiert automatisch bestehende Posts'},
  {v:'both',    i:'&#9889;',  l:'Beides',            d:'KI erstellt Posts UND kommentiert &mdash; maximale Aktivit&auml;t'}
 ];

 var wrap=document.createElement('div');
 wrap.id='ap-mode-card';
 wrap.className='card mb-4';
 wrap.innerHTML=
  '<div class="card-header"><h3>AutoPost Modus</h3></div>'+
  '<div class="card-body">'+
   '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px" id="ap-mode-grid">'+
    MODES.map(function(m){
     var on=m.v===mode;
     return '<div class="ap-mode-opt" data-mode="'+m.v+'" style="'+
      'padding:12px 14px;border:2px solid '+(on?'var(--primary)':'var(--border)')+';'+
      'border-radius:10px;cursor:pointer;transition:.2s;text-align:center;'+
      'background:'+(on?'rgba(var(--primary-rgb,26,158,122),.06)':'transparent')+'">'+
      '<div style="font-size:24px;margin-bottom:4px">'+m.i+'</div>'+
      '<div style="font-weight:700;font-size:14px">'+m.l+'</div>'+
      '<div class="text-sm text-muted" style="margin-top:2px;line-height:1.3">'+m.d+'</div>'+
     '</div>';
    }).join('')+
   '</div>'+
   '<input type="hidden" id="ap-mode-val" value="'+mode+'">'+
  '</div>';

 var campCard=document.querySelector('#ap-camp-val');
 var target=campCard?campCard.closest('.card'):null;
 if(target){target.before(wrap);}
 else{title.closest('div')?.after(wrap);}

 wrap.querySelectorAll('.ap-mode-opt').forEach(function(opt){
  opt.onclick=function(){
   wrap.querySelectorAll('.ap-mode-opt').forEach(function(o){
    o.style.border='2px solid var(--border)';
    o.style.background='transparent';
   });
   opt.style.border='2px solid var(--primary)';
   opt.style.background='rgba(var(--primary-rgb,26,158,122),.06)';
   document.getElementById('ap-mode-val').value=opt.dataset.mode;
   toggleSections(opt.dataset.mode);
  };
 });

 toggleSections(mode);
 hookSave();
}

function toggleSections(mode){
 var genBtn=document.getElementById('ap-generate');
 var testBtn=document.getElementById('ap-test');
 var previewBtn=document.getElementById('ap-preview');

 var postCards=[];
 document.querySelectorAll('.card-header h3').forEach(function(h){
  var t=h.textContent.trim();
  if(t==='Zeitplan'||t==='Post-Typen'||t==='Challenge-Budget'||t==='Kampagnen-Modus'){
   postCards.push(h.closest('.card'));
  }
 });
 var autopilotCard=document.getElementById('ap-autopilot');

 var showPosts=mode==='posts'||mode==='both';
 var showComments=mode==='comments'||mode==='both';

 postCards.forEach(function(c){if(c)c.style.display=showPosts?'':'none';});
 if(autopilotCard)autopilotCard.style.display=showPosts?'':'none';
 if(genBtn)genBtn.style.display=showPosts?'':'none';
 if(testBtn)testBtn.style.display=showPosts?'':'none';
 if(previewBtn)previewBtn.style.display=showPosts?'':'none';

 var commentCard=document.getElementById('ap-comment-settings');
 if(showComments&&!commentCard){
  buildCommentCard(window._apCfgData||{});
 }
 commentCard=document.getElementById('ap-comment-settings');
 if(commentCard)commentCard.style.display=showComments?'':'none';
}

function buildCommentCard(cfg){
 var card=document.createElement('div');
 card.id='ap-comment-settings';
 card.className='card mb-4';
 card.innerHTML=
  '<div class="card-header"><h3>KI-Kommentar Einstellungen</h3></div>'+
  '<div class="card-body">'+
   togHtml('ap-comment-enabled','KI-Kommentare aktivieren',
    'Fake Members kommentieren automatisch neue Posts',
    cfg.autopost_comment_enabled!=0)+
   '<div class="form-group" style="margin-top:14px">'+
    '<label class="form-label">Kommentare pro Post</label>'+
    '<select class="form-input" id="ap-comment-count" style="max-width:160px">'+
     [1,2,3,4,5].map(function(n){
      return '<option value="'+n+'"'+(n==(cfg.autopost_comment_count||2)?' selected':'')+'>'+n+'</option>';
     }).join('')+
    '</select>'+
   '</div>'+
   '<div class="form-group" style="margin-top:12px">'+
    '<label class="form-label">Verz&ouml;gerung (Minuten)</label>'+
    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">'+
     '<div><label class="text-sm text-muted">Min</label>'+
      '<input class="form-input" type="number" id="ap-comment-delay-min" value="'+(cfg.autopost_comment_delay_min||5)+'" min="1" max="120">'+
     '</div>'+
     '<div><label class="text-sm text-muted">Max</label>'+
      '<input class="form-input" type="number" id="ap-comment-delay-max" value="'+(cfg.autopost_comment_delay_max||30)+'" min="1" max="240">'+
     '</div>'+
    '</div>'+
    '<div class="text-sm text-muted" style="margin-top:4px">Kommentare erscheinen verteilt in diesem Zeitfenster nach einem neuen Post.</div>'+
   '</div>'+
   '<div class="form-group" style="margin-top:12px">'+
    '<label class="form-label">Kommentar-Stil</label>'+
    '<select class="form-input" id="ap-comment-style" style="max-width:240px">'+
     [{v:'supportive',l:'Unterst\u00fctzend & motivierend'},
      {v:'curious',l:'Neugierig & fragend'},
      {v:'expert',l:'Fachlich & hilfreich'},
      {v:'casual',l:'Locker & pers\u00f6nlich'},
      {v:'mixed',l:'Gemischt (abwechselnd)'}
     ].map(function(s){
      return '<option value="'+s.v+'"'+(s.v==(cfg.autopost_comment_style||'mixed')?' selected':'')+'>'+s.l+'</option>';
     }).join('')+
    '</select>'+
   '</div>'+
   '<div style="padding:10px 14px;background:rgba(var(--primary-rgb,26,158,122),.05);border:1px solid rgba(var(--primary-rgb,26,158,122),.15);border-radius:8px;margin-top:14px;font-size:13px">'+
    '<strong>&#128161; So funktioniert es:</strong> Wenn ein neuer Post erstellt wird (manuell oder per AutoPost), kommentieren deine Fake Members automatisch mit KI-generierten, nat&uuml;rlichen Kommentaren. Das erh&ouml;ht die wahrgenommene Aktivit&auml;t.'+
   '</div>'+
  '</div>';

 var saveBtn=document.getElementById('ap-save');
 if(saveBtn)saveBtn.before(card);

 card.querySelectorAll('input[type=checkbox]').forEach(function(cb){
  cb.onchange=function(){
   var bg=cb.parentElement.querySelector('.tog-bg');
   var dot=cb.parentElement.querySelector('.tog-dot');
   if(bg)bg.style.background=cb.checked?'var(--primary)':'#ccc';
   if(dot)dot.style.left=cb.checked?'22px':'2px';
  };
 });
}

function togHtml(id,label,sub,checked){
 return '<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border)">'+
  '<div style="flex:1;min-width:0"><div style="font-weight:600;font-size:14px">'+label+'</div>'+
  '<div class="text-sm text-muted">'+sub+'</div></div>'+
  '<label style="position:relative;width:44px;height:24px;cursor:pointer;flex-shrink:0">'+
  '<input type="checkbox" id="'+id+'" style="opacity:0;width:0;height:0"'+(checked?' checked':'')+'>'+
  '<span class="tog-bg" style="position:absolute;inset:0;background:'+(checked?'var(--primary)':'#ccc')+';border-radius:12px;transition:.3s"></span>'+
  '<span class="tog-dot" style="position:absolute;top:2px;left:'+(checked?'22px':'2px')+';width:20px;height:20px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></span>'+
  '</label></div>';
}

// v1.3: Schaltet die echte Kommentar-Engine (community_ai_config.auto_reply_mode)
// passend zum gewaehlten Modus scharf. Nicht-destruktiv: bei 'posts' wird die
// bestehende User-Einstellung NICHT angefasst. Fehler hier brechen den
// Haupt-Speichervorgang nicht ab (Best-Effort).
async function syncCommentEngine(modeVal){
 if(modeVal!=='comments'&&modeVal!=='both')return;
 try{
  await API.post('/admin/community-ai/config',{
   enabled:1,
   auto_comment:1,
   auto_reply_mode:'smart'
  });
 }catch(e){/* Best-Effort — Haupt-Save nicht blockieren */}
}

function hookSave(){
 var saveBtn=document.getElementById('ap-save');
 if(!saveBtn||saveBtn._modeHooked)return;
 saveBtn._modeHooked=true;
 var origClick=saveBtn.onclick;
 saveBtn.onclick=async function(){
  var modeVal=document.getElementById('ap-mode-val')?.value||'both';
  var commentData={};
  var ce=document.getElementById('ap-comment-enabled');
  if(ce){
   commentData={
    autopost_comment_enabled:ce.checked?1:0,
    autopost_comment_count:parseInt(document.getElementById('ap-comment-count')?.value)||2,
    autopost_comment_delay_min:parseInt(document.getElementById('ap-comment-delay-min')?.value)||5,
    autopost_comment_delay_max:parseInt(document.getElementById('ap-comment-delay-max')?.value)||30,
    autopost_comment_style:document.getElementById('ap-comment-style')?.value||'mixed'
   };
  }
  var _orig=API.post;
  API.post=function(url,data){
   if(url==='/admin/community-autopost/config'&&data){
    data.autopost_mode=modeVal;
    Object.assign(data,commentData);
   }
   API.post=_orig;
   return _orig.call(API,url,data);
  };
  try{if(origClick)await origClick.call(saveBtn);}
  finally{API.post=_orig;}
  // v1.3: Nach dem Haupt-Save die echte Kommentar-Engine scharf schalten.
  await syncCommentEngine(modeVal);
 };
}

setInterval(function(){
 var p=location.pathname;
 if(p!==_lastP){_lastP=p;_injected=false;_loading=false;}
 if(isPage()&&!_injected&&!_loading){
  _loading=true;
  API.get('/admin/community-autopost/config').then(function(r){
   window._apCfgData=r?.config||{};
  }).catch(function(){
   window._apCfgData={};
  }).finally(function(){
   _loading=false;
   setTimeout(inject,200);
  });
 }
},400);
})();
