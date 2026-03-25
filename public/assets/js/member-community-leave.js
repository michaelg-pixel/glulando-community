/**
 * member-community-leave.js v2.0
 * Adds "Verlassen" option to joined communities on /dashboard
 * 3-dot menu positioned left of badge to avoid overlap
 */
(function(){
if(typeof Router==='undefined')return;

var sty=document.createElement('style');
sty.textContent=`
.wa-com-leave-btn{position:absolute;right:8px;top:50%;transform:translateY(-50%);
 width:28px;height:28px;border:none;background:transparent;cursor:pointer;
 border-radius:50%;display:flex;align-items:center;justify-content:center;
 color:#8696a0;font-size:18px;z-index:2;transition:background .15s;opacity:0}
.wa-com-joined:hover .wa-com-leave-btn,.wa-com-leave-btn.show{opacity:1}
.wa-com-leave-btn:hover{background:rgba(0,0,0,.06)}
.wa-com-joined{position:relative}
.wa-com-joined .wa-badge{z-index:3}
.wa-com-joined.has-badge .wa-com-leave-btn{right:38px}
.wa-leave-drop{position:absolute;right:8px;top:calc(50% + 18px);
 background:#fff;border-radius:10px;box-shadow:0 2px 12px rgba(0,0,0,.15);
 z-index:20;overflow:hidden;min-width:160px;animation:waDropIn .15s ease}
@keyframes waDropIn{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:translateY(0)}}
.wa-leave-drop-item{display:flex;align-items:center;gap:8px;padding:10px 14px;
 cursor:pointer;font-size:14px;color:#e53935;white-space:nowrap;transition:background .12s}
.wa-leave-drop-item:hover{background:#fef2f2}
.wa-leave-drop-item svg{width:16px;height:16px;flex-shrink:0}
.wa-leave-confirm{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:999;
 display:flex;align-items:center;justify-content:center;padding:20px}
.wa-leave-dialog{background:#fff;border-radius:14px;padding:24px;max-width:320px;
 width:100%;text-align:center;box-shadow:0 8px 32px rgba(0,0,0,.2)}
.wa-leave-dialog h4{margin:0 0 8px;font-size:16px;color:#111}
.wa-leave-dialog p{margin:0 0 20px;font-size:14px;color:#667;line-height:1.4}
.wa-leave-btns{display:flex;gap:10px;justify-content:center}
.wa-leave-btns button{padding:8px 20px;border-radius:8px;font-size:14px;
 font-weight:600;cursor:pointer;border:none;transition:opacity .15s}
.wa-leave-cancel{background:#f0f2f5;color:#333}
.wa-leave-go{background:#e53935;color:#fff}
.wa-leave-go:disabled{opacity:.5}
@media(max-width:768px){
 .wa-com-leave-btn{opacity:1}
}
`;document.head.appendChild(sty);

var exitSvg='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>';

function closeDrop(){document.querySelectorAll('.wa-leave-drop').forEach(function(d){d.remove();});}

function showConfirm(wid,name){
 closeDrop();
 var ov=document.createElement('div');ov.className='wa-leave-confirm';
 ov.innerHTML='<div class="wa-leave-dialog"><h4>Community verlassen?</h4>'+
  '<p>M&ouml;chtest du <strong>'+H.esc(name)+'</strong> wirklich verlassen?</p>'+
  '<div class="wa-leave-btns"><button class="wa-leave-cancel">Abbrechen</button>'+
  '<button class="wa-leave-go">Verlassen</button></div></div>';
 document.body.appendChild(ov);
 ov.querySelector('.wa-leave-cancel').onclick=function(){ov.remove();};
 ov.addEventListener('click',function(e){if(e.target===ov)ov.remove();});
 var goBtn=ov.querySelector('.wa-leave-go');
 goBtn.onclick=async function(){
  goBtn.disabled=true;goBtn.textContent='...';
  try{
   await API.post('/hub/leave/'+wid);
   Toast.success('Community verlassen');
   ov.remove();
   if(typeof WaDash!=='undefined')WaDash.switchSection('community');
  }catch(er){
   Toast.error(er?.message||'Fehler beim Verlassen');
   goBtn.disabled=false;goBtn.textContent='Verlassen';
  }
 };
}

function injectLeaveButtons(){
 var items=document.querySelectorAll('.wa-com-joined[data-id]');
 items.forEach(function(el){
  if(el.querySelector('.wa-com-leave-btn'))return;
  if(el.querySelector('.wa-badge'))el.classList.add('has-badge');
  var wid=el.dataset.id.replace('com-','');
  var btn=document.createElement('button');
  btn.className='wa-com-leave-btn';btn.innerHTML='&#8942;';btn.title='Optionen';
  btn.addEventListener('click',function(e){
   e.stopPropagation();closeDrop();
   btn.classList.add('show');
   var drop=document.createElement('div');drop.className='wa-leave-drop';
   drop.innerHTML='<div class="wa-leave-drop-item">'+exitSvg+' Verlassen</div>';
   el.appendChild(drop);
   drop.querySelector('.wa-leave-drop-item').addEventListener('click',function(ev){
    ev.stopPropagation();
    var nameEl=el.querySelector('.wa-it-name');
    showConfirm(wid,nameEl?nameEl.textContent:'Community');
   });
  });
  el.appendChild(btn);
 });
}

var obs=new MutationObserver(function(){
 if(location.pathname!=='/dashboard')return;
 injectLeaveButtons();
});

var poll=setInterval(function(){
 var box=document.getElementById('wa-items');
 if(!box)return;
 clearInterval(poll);
 obs.observe(box,{childList:true,subtree:true});
 injectLeaveButtons();
},500);

document.addEventListener('click',function(){
 closeDrop();
 document.querySelectorAll('.wa-com-leave-btn.show').forEach(function(b){b.classList.remove('show');});
});

})();
