/**
 * admin-funnel-vsl-patch.js v1.0
 * Erweitertes VSL-Panel im Funnel-Canvas:
 * - Link zu /admin/vsls
 * - VSL auswaehlen mit Details (Headline, CTA, Countdown, Script-Laenge)
 * - VSL-Einstellungen direkt konfigurierbar
 * - VslWizard.open() fuer neues VSL
 * MUSS vor admin-funnel-panels-v2.js geladen werden!
 */
(function(){
'use strict';
function dk(){return window.State?.darkMode||document.body.classList.contains('dark');}
function fid(){return((location.hash||'')+' '+(location.pathname||'')).match(/\/admin\/funnels\/(\d+)/)?.[1];}
function C(){
  return dk()
    ?{s1:'#222636',s2:'#2a2f45',bd:'#3a4060',tx:'#e8eaf0',mu:'#8a9ab8',bg:'#1b1e2c',acc:'#6c63ff',gr:'#43e5a0'}
    :{s1:'#fff',s2:'#f8fafc',bd:'#e2e8f0',tx:'#1e293b',mu:'#94a3b8',bg:'#f1f5f9',acc:'#6366f1',gr:'#10b981'};
}
function closeCanvas(){
  document.getElementById('fc2')?.remove();
  document.body.style.overflow='';
}

// Capture-Phase: VSL-Klick abfangen BEVOR panels-v2
document.addEventListener('click', function(e){
  if(e.target.classList.contains('fc2-port')||e.target.classList.contains('fst-port'))return;
  var node=e.target.closest('.fc2-node');if(!node)return;
  if(node.dataset.stype!=='vsl')return;
  e.stopImmediatePropagation();e.preventDefault();
  openVslPanel(parseInt(node.dataset.sid),node);
}, true);

var vslCache=null;
async function loadVsls(){
  if(vslCache)return vslCache;
  try{var r=await API.get('/admin/vsls');vslCache=r?.vsls||r?.data||[];}
  catch(_){vslCache=[];}
  return vslCache;
}

async function openVslPanel(sid,node){
  var f=fid();if(!f)return;
  var p=document.getElementById('fc2-panel');if(!p)return;
  var c=C();
  var step={title:'',config:{},linked_vsl_id:null,linked_page_id:null};
  try{var r=await API.get('/admin/funnels/'+f+'/steps/'+sid);
    step={...step,...(r?.step||r?.data?.step||r||{})};
  }catch(_){}
  var vsls=await loadVsls();
  var opts=vsls.map(function(v){
    var st=v.status==='published'?' \u2705':v.status==='draft'?' \u270F\uFE0F':' \uD83D\uDCC5';
    return '<option value="'+v.id+'"'+(step.linked_vsl_id==v.id?' selected':'')+'>'+H.esc(v.title)+st+'</option>';
  }).join('');

  var hp=step.linked_page_id;

  p.innerHTML='<h3>\uD83C\uDFAC VSL<button class="close" id="fvp-c">&times;</button></h3>'
    +'<div class="fc2-pf">'
    +'<div><label>Name</label><input id="fvp-t" value="'+H.esc(step.title||'VSL Seite')+'" /></div>'

    +'<div><label>VSL verkn\u00fcpfen</label>'
    +'<select id="fvp-vid" style="width:100%;padding:8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:7px;color:'+c.tx+';font-size:12px">'
    +'<option value="">\u2014 VSL w\u00e4hlen \u2014</option>'+opts+'</select></div>'

    +'<div id="fvp-details"></div>'

    +'<div class="fc2-kpi"><div><div class="kv" style="color:'+c.acc+'">0</div><div class="kl">Views</div></div>'
    +'<div><div class="kv" style="color:'+c.gr+'">0%</div><div class="kl">Conv.</div></div>'
    +'<div><div class="kv" style="color:'+c.tx+'">0</div><div class="kl">Leads</div></div></div>'

    +'<div style="display:flex;gap:6px">'
    +'<button class="btn-s btn-e" id="fvp-manage" style="flex:1">\uD83C\uDFAC VSLs verwalten</button>'
    +'<button class="btn-s btn-e" id="fvp-new" style="flex:1">\u2728 Neues erstellen</button></div>'

    +(hp?'<button class="btn-s btn-e" id="fvp-pb">\u270F\uFE0F Im Page Builder bearbeiten</button>':'')

    +'<button class="btn-s btn-p" id="fvp-s">Speichern</button>'
    +'<button class="btn-s btn-d" id="fvp-d">&#128465; Step l\u00f6schen</button>'
    +'</div>';

  p.classList.add('open');
  p.querySelector('#fvp-c').onclick=function(){p.classList.remove('open');};

  p.querySelector('#fvp-manage').onclick=function(){
    closeCanvas();Router.navigate('/admin/vsls');
  };

  p.querySelector('#fvp-new').onclick=function(){
    closeCanvas();
    if(window.VslWizard&&typeof VslWizard.open==='function'){
      setTimeout(function(){VslWizard.open();},150);
    } else {
      Toast.info('VSL-Wizard wird geladen...');
      Router.navigate('/admin/vsls');
    }
  };

  p.querySelector('#fvp-pb')?.addEventListener('click',function(){
    closeCanvas();
    if(window._funnelRef)_funnelRef.set(f);
    Router.navigate('/admin/page-builder/'+hp);
  });

  var selEl=p.querySelector('#fvp-vid');
  selEl.addEventListener('change',function(){showDetails(vsls,selEl.value,c);});
  if(step.linked_vsl_id)showDetails(vsls,step.linked_vsl_id,c);

  // Speichern
  p.querySelector('#fvp-s').onclick=async function(){
    var title=p.querySelector('#fvp-t')?.value.trim()||'VSL Seite';
    var vid=selEl.value||null;
    var config={};
    p.querySelectorAll('#fvp-details input,#fvp-details select').forEach(function(el){
      var k=el.dataset.key;if(k)config[k]=el.type==='checkbox'?el.checked:el.value;
    });
    await API.patch('/admin/funnels/'+f+'/steps/'+sid,{
      title:title,linked_vsl_id:vid?parseInt(vid):null,config:config
    });
    if(node){var nn=node.querySelector('.fc2-nn');if(nn)nn.textContent=title;}
    p.classList.remove('open');Toast.success('Gespeichert.');
    vslCache=null;
  };

  // Loeschen
  p.querySelector('#fvp-d').onclick=async function(){
    if(!confirm('Step wirklich l\u00f6schen?'))return;
    await API.del('/admin/funnels/'+f+'/steps/'+sid);
    p.classList.remove('open');Toast.success('Gel\u00f6scht.');
    setTimeout(function(){Router.navigate('/admin/funnels/'+f);},200);
  };
}

function showDetails(vsls,vid,c){
  var box=document.getElementById('fvp-details');if(!box)return;
  if(!vid){box.innerHTML='';return;}
  var v=vsls.find(function(x){return x.id==vid;});
  if(!v){box.innerHTML='';return;}

  var statusMap={draft:'\u270F\uFE0F Entwurf',published:'\u2705 Ver\u00f6ffentlicht',archived:'\uD83D\uDCE6 Archiviert'};
  var statusText=statusMap[v.status]||v.status||'Entwurf';
  var scriptLen=v.script?(v.script.length>500?Math.round(v.script.length/500)+' Min. Lesezeit':'Kurz'):'Kein Skript';

  box.innerHTML=''
    // Info-Card
    +'<div style="background:'+c.bg+';border-radius:10px;padding:12px;margin-bottom:8px">'
    +'<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">'
    +'<span style="font-size:12px;font-weight:600;color:'+c.tx+'">'+H.esc(v.title)+'</span>'
    +'<span style="font-size:10px;padding:2px 8px;border-radius:6px;background:'+c.s2+';color:'+c.mu+'">'+statusText+'</span></div>'
    +(v.headline?'<div style="font-size:10px;color:'+c.mu+';margin-bottom:4px;font-style:italic">\u201C'+H.esc(v.headline.substring(0,80))+(v.headline.length>80?'...':'')+'\u201D</div>':'')
    +'<div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;font-size:10px;color:'+c.mu+'">'
    +'<span>\u23F1 '+(v.duration_minutes||'--')+' Min.</span>'
    +'<span>\uD83C\uDFA4 '+(v.voice_provider||'Kein Voice')+'</span>'
    +'<span>\uD83D\uDCDD '+scriptLen+'</span>'
    +'<span>\uD83C\uDFA8 '+(v.style||'Standard')+'</span>'
    +'</div></div>'

    // VSL-Einstellungen
    +'<div style="font-size:10px;font-weight:700;color:'+c.mu+';text-transform:uppercase;letter-spacing:.5px;margin:8px 0 4px">VSL-Einstellungen</div>'

    +'<div style="display:flex;flex-direction:column;gap:6px">'

    +'<label style="display:flex;align-items:center;gap:8px;font-size:11px;color:'+c.tx+';cursor:pointer">'
    +'<input type="checkbox" data-key="cta_enabled" '+(v.cta_enabled!=0?'checked':'')+'>'
    +'\uD83C\uDFAF CTA-Button aktiv</label>'

    +'<label style="display:flex;align-items:center;gap:8px;font-size:11px;color:'+c.tx+';cursor:pointer">'
    +'<input type="checkbox" data-key="countdown_enabled" '+(v.countdown_enabled==1?'checked':'')+'>'
    +'\u23F0 Countdown aktiv</label>'

    +'<label style="display:flex;align-items:center;gap:8px;font-size:11px;color:'+c.tx+';cursor:pointer">'
    +'<input type="checkbox" data-key="exit_popup_enabled" '+(v.exit_popup_enabled==1?'checked':'')+'>'
    +'\uD83D\uDEAA Exit-Popup aktiv</label>'

    +'</div>'

    +'<div style="margin-top:8px"><label style="font-size:10px;font-weight:700;color:'+c.mu+';text-transform:uppercase">CTA-Button Text</label>'
    +'<input data-key="cta_text" value="'+H.esc(v.cta_text||'Jetzt sichern!')+'" style="width:100%;padding:6px 8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:6px;color:'+c.tx+';font-size:11px;box-sizing:border-box" /></div>'

    +'<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-top:4px">'
    +'<div><label style="font-size:10px;font-weight:700;color:'+c.mu+'">CTA nach Sek.</label>'
    +'<input data-key="cta_timestamp" type="number" min="0" value="'+(v.cta_timestamp||60)+'" style="width:100%;padding:6px 8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:6px;color:'+c.tx+';font-size:11px;box-sizing:border-box" /></div>'
    +'<div><label style="font-size:10px;font-weight:700;color:'+c.mu+'">Countdown Min.</label>'
    +'<input data-key="countdown_minutes" type="number" min="0" value="'+(v.countdown_minutes||30)+'" style="width:100%;padding:6px 8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:6px;color:'+c.tx+';font-size:11px;box-sizing:border-box" /></div>'
    +'</div>'

    +'<div style="margin-top:6px"><label style="font-size:10px;font-weight:700;color:'+c.mu+'">CTA Link</label>'
    +'<input data-key="cta_url" value="'+H.esc(v.cta_url||'')+'" placeholder="https://..." style="width:100%;padding:6px 8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:6px;color:'+c.tx+';font-size:11px;box-sizing:border-box" /></div>'

    +'<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-top:4px">'
    +'<div><label style="font-size:10px;font-weight:700;color:'+c.mu+'">Hintergrund</label>'
    +'<input data-key="background_color" type="color" value="'+(v.background_color||'#000000')+'" style="width:100%;height:28px;border:none;cursor:pointer;border-radius:6px" /></div>'
    +'<div><label style="font-size:10px;font-weight:700;color:'+c.mu+'">Textfarbe</label>'
    +'<input data-key="text_color" type="color" value="'+(v.text_color||'#ffffff')+'" style="width:100%;height:28px;border:none;cursor:pointer;border-radius:6px" /></div>'
    +'</div>';
}

})();
