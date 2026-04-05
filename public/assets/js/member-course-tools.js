/**
 * member-course-tools.js v1.1
 * v1.1: + Report-Button im Overlay (Tool funktioniert nicht → Queue-Regenerate)
 * v1.0: Bonus-Tools Tab im Kursbereich fuer Members
 */
(function(){
'use strict';

/* CSS */
var css=document.createElement('style');css.id='mct-css';
css.textContent=[
'.mct-tabs{display:flex;gap:0;border-bottom:2px solid #e5e7eb;margin:0 -16px;padding:0 16px}',
'.mct-tab{padding:10px 16px;font-size:13px;font-weight:600;color:#6b7280;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;transition:all .2s;white-space:nowrap}',
'.mct-tab.on{color:#4f46e5;border-bottom-color:#4f46e5}',
'.mct-tab .mct-badge{display:inline-flex;align-items:center;justify-content:center;min-width:18px;height:18px;border-radius:9px;background:#e0e7ff;color:#4f46e5;font-size:10px;font-weight:700;margin-left:5px;padding:0 5px}',
'.mct-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;padding:16px 0}',
'.mct-card{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px;cursor:pointer;transition:all .2s;display:flex;flex-direction:column;gap:6px}',
'.mct-card:hover{border-color:#818cf8;box-shadow:0 2px 8px rgba(79,70,229,.1);transform:translateY(-1px)}',
'.mct-card:active{transform:scale(.98)}',
'.mct-ico{font-size:24px;line-height:1}',
'.mct-name{font-size:13px;font-weight:700;color:#1e293b;line-height:1.3}',
'.mct-desc{font-size:11px;color:#64748b;line-height:1.4;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}',
'.mct-type{font-size:10px;color:#8b5cf6;font-weight:600;text-transform:uppercase;letter-spacing:.3px}',
'.mct-empty{text-align:center;padding:40px 16px;color:#94a3b8;font-size:13px}',
'.mct-overlay{position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.6);display:flex;flex-direction:column;animation:mctIn .2s ease}',
'@keyframes mctIn{from{opacity:0}to{opacity:1}}',
'.mct-ov-head{display:flex;align-items:center;gap:10px;padding:12px 16px;background:#fff;border-bottom:1px solid #e5e7eb}',
'.mct-ov-title{flex:1;font-size:14px;font-weight:700;color:#1e293b;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
'.mct-ov-report{height:32px;border-radius:8px;border:1px solid #fca5a5;background:#fff;color:#dc2626;cursor:pointer;font-size:11px;font-weight:600;padding:0 10px;transition:all .15s;flex-shrink:0;display:flex;align-items:center;gap:4px}',
'.mct-ov-report:hover{background:#fef2f2;border-color:#f87171}',
'.mct-ov-report.sent{border-color:#86efac;color:#16a34a;background:#f0fdf4;pointer-events:none}',
'.mct-ov-close{width:36px;height:36px;border-radius:50%;border:none;background:#f1f5f9;cursor:pointer;font-size:18px;display:flex;align-items:center;justify-content:center;flex-shrink:0;transition:background .15s}',
'.mct-ov-close:hover{background:#e2e8f0}',
'.mct-ov-frame{flex:1;border:none;width:100%;background:#fff}',
'.mct-regen-banner{padding:12px 16px;background:#fef3c7;color:#92400e;font-size:12px;font-weight:600;text-align:center;display:none}',
'@media(max-width:640px){.mct-grid{grid-template-columns:1fr}.mct-tab{padding:8px 12px;font-size:12px}}'
].join('\n');
if(document.getElementById('mct-css'))document.getElementById('mct-css').remove();
document.head.appendChild(css);

var _cache={};

async function loadTools(courseId){
 if(_cache[courseId])return _cache[courseId];
 try{
  var r=await API.get('/course/'+courseId+'/tools');
  var tools=r?.tools||[];
  _cache[courseId]=tools;
  return tools;
 }catch(e){return [];}
}

function injectTabs(container,courseId,tools){
 var tabsEl=container.querySelector('.mct-tabs');
 if(tabsEl)return;
 var body=container.querySelector('.wa-ct-body')||container.querySelector('[id="wa-msgs"]');
 if(!body)return;
 var tabsHtml='<div class="mct-tabs">'
  +'<div class="mct-tab on" data-mct="videos">Videos</div>'
  +'<div class="mct-tab" data-mct="tools">Bonus-Tools<span class="mct-badge">'+tools.length+'</span></div>'
  +'</div>';
 body.insertAdjacentHTML('afterbegin',tabsHtml);
 body.querySelectorAll('.mct-tab').forEach(function(tab){
  tab.addEventListener('click',function(){
   body.querySelectorAll('.mct-tab').forEach(function(t){t.classList.remove('on');});
   tab.classList.add('on');
   var mode=tab.dataset.mct;
   var content=body.querySelector('.mct-content');
   if(mode==='tools'){
    if(!content){content=document.createElement('div');content.className='mct-content';body.appendChild(content);}
    renderToolsGrid(content,tools);
    body.querySelectorAll(':scope > div:not(.mct-tabs):not(.mct-content)').forEach(function(v){v.style.display='none';});
    content.style.display='';
   }else{
    if(content)content.style.display='none';
    body.querySelectorAll(':scope > div:not(.mct-tabs):not(.mct-content)').forEach(function(v){v.style.display='';});
   }
  });
 });
}

function renderToolsGrid(container,tools){
 if(!tools.length){container.innerHTML='<div class="mct-empty">Keine Bonus-Tools verf\u00fcgbar</div>';return;}
 var typeLabels={calculator:'Rechner',tracker:'Tracker',planner:'Planer',generator:'Generator',checker:'Pr\u00fcfer',quiz:'Quiz',template:'Vorlage'};
 container.innerHTML='<div class="mct-grid">'+tools.map(function(t){
  return '<div class="mct-card" data-tid="'+t.id+'">'
   +'<div class="mct-ico">'+(t.icon||'\uD83D\uDEE0')+'</div>'
   +'<div class="mct-name">'+H.esc(t.name)+'</div>'
   +'<div class="mct-desc">'+H.esc(t.description||'')+'</div>'
   +'<div class="mct-type">'+(typeLabels[t.tool_type]||t.tool_type)+'</div>'
   +'</div>';
 }).join('')+'</div>';
 container.querySelectorAll('.mct-card').forEach(function(card){
  card.addEventListener('click',function(){openToolOverlay(parseInt(card.dataset.tid),tools);});
 });
}

/* v1.1: Overlay mit Report-Button */
function openToolOverlay(toolId,tools){
 var tool=tools.find(function(t){return t.id===toolId;});
 if(!tool)return;
 var ov=document.createElement('div');
 ov.className='mct-overlay';ov.id='mct-overlay';
 ov.innerHTML='<div class="mct-ov-head">'
  +'<span style="font-size:20px">'+(tool.icon||'\uD83D\uDEE0')+'</span>'
  +'<div class="mct-ov-title">'+H.esc(tool.name)+'</div>'
  +'<button class="mct-ov-report" id="mct-report">\u26A0 Problem</button>'
  +'<button class="mct-ov-close" id="mct-close">&times;</button>'
  +'</div>'
  +'<div class="mct-regen-banner" id="mct-regen">\u2699\uFE0F Tool wird neu erstellt \u2014 bitte sp\u00e4ter nochmal schauen.</div>'
  +'<iframe class="mct-ov-frame" src="/api/v1/tool/'+toolId+'/render" sandbox="allow-scripts allow-same-origin"></iframe>';
 document.body.appendChild(ov);
 document.body.style.overflow='hidden';

 ov.querySelector('#mct-close').addEventListener('click',closeOverlay);
 ov.addEventListener('click',function(e){if(e.target===ov)closeOverlay();});
 document.addEventListener('keydown',escHandler);

 /* Report-Button Handler */
 ov.querySelector('#mct-report').addEventListener('click',function(){
  var btn=this;
  if(btn.classList.contains('sent'))return;
  btn.disabled=true;btn.textContent='\u23F3 Melden...';
  API.post('/tool/'+toolId+'/report',{reason:'Member-Report: Tool funktioniert nicht'}).then(function(r){
   btn.classList.add('sent');
   if(r?.regenerating){
    btn.innerHTML='\u2705 Wird neu erstellt';
    ov.querySelector('#mct-regen').style.display='block';
   }else{
    btn.innerHTML='\u2705 Gemeldet';
   }
  }).catch(function(){
   btn.disabled=false;btn.textContent='\u26A0 Problem';
  });
 });
}

function closeOverlay(){
 var ov=document.getElementById('mct-overlay');if(ov)ov.remove();
 document.body.style.overflow='';document.removeEventListener('keydown',escHandler);
}
function escHandler(e){if(e.key==='Escape')closeOverlay();}

function tryInject(){
 if(!/\/courses\/\d+/.test(location.pathname))return;
 var m=location.pathname.match(/\/courses\/(\d+)/);if(!m)return;
 var cid=parseInt(m[1]);
 var body=document.getElementById('wa-msgs')||document.querySelector('.wa-ct-body');
 if(!body||body.dataset.mctDone)return;
 loadTools(cid).then(function(tools){
  if(!tools.length)return;
  body.dataset.mctDone='1';
  injectTabs(body.parentElement||body,cid,tools);
 });
}

var _origOpen=window.WaContent?.open;
if(_origOpen){
 window.WaContent.open=function(item){
  _origOpen.call(window.WaContent,item);
  if(item?.type==='course'&&item?.raw?.id){
   setTimeout(function(){
    var body=document.getElementById('wa-msgs');
    if(!body||body.dataset.mctDone)return;
    loadTools(item.raw.id).then(function(tools){
     if(!tools.length)return;
     body.dataset.mctDone='1';
     injectTabs(body.parentElement||body,item.raw.id,tools);
    });
   },600);
  }
 };
}

var _obs=new MutationObserver(function(){tryInject();});
_obs.observe(document.body,{childList:true,subtree:true});
setTimeout(tryInject,500);

})();
