/**
 * admin-funnel-canvas.js v2.9 — Split-Test eigene Kategorie + Wizard-Wissen
 * v2.9: A/B Split-Test unter eigener Sidebar-Kategorie, nicht mehr unter EXTRAS versteckt
 */
(function(){
function dk(){return State?.darkMode || document.body.classList.contains('dark')}
function C(){
  return dk()?{bg:'#1b1e2c',s1:'#222636',s2:'#2a2f45',bd:'#3a4060',acc:'#6c63ff',gr:'#43e5a0',
    tx:'#e8eaf0',tx2:'#c0c6d4',mu:'#8a9ab8',nodeBg:'#272d42',nodeBd:'#3d4668',shadow:'rgba(0,0,0,.45)',gridDot:'#3a4060'
  }:{bg:'#f1f5f9',s1:'#ffffff',s2:'#f8fafc',bd:'#e2e8f0',acc:'#6366f1',gr:'#10b981',
    tx:'#1e293b',tx2:'#475569',mu:'#94a3b8',nodeBg:'#ffffff',nodeBd:'#d1d5db',shadow:'rgba(0,0,0,.08)',gridDot:'#cbd5e1'};
}
const NW=190,NH=80,GRID=20,snap=v=>Math.round(v/GRID)*GRID;
const TYPES={
  optin:{i:'\uD83D\uDCE7',l:'Opt-in Seite',c:'#8B5CF6',g:'pages'},
  vsl:{i:'\uD83C\uDFAC',l:'VSL Seite',c:'#8B5CF6',g:'pages'},
  salespage:{i:'\uD83D\uDE80',l:'Salespage',c:'#8B5CF6',g:'pages'},
  thankyou:{i:'\uD83C\uDF89',l:'Danke-Seite',c:'#8B5CF6',g:'pages'},
  downsell:{i:'\u2198\uFE0F',l:'Downsell',c:'#8B5CF6',g:'pages'},
  webinar:{i:'\uD83D\uDCFA',l:'Webinar',c:'#F97316',g:'media'},
  course:{i:'\uD83C\uDF93',l:'Videokurs',c:'#F97316',g:'media'},
  email_sequence:{i:'\u2709\uFE0F',l:'E-Mail Sequenz',c:'#10B981',g:'auto'},
  push:{i:'\uD83D\uDD14',l:'Push',c:'#10B981',g:'auto'},
  wait:{i:'\u23F1\uFE0F',l:'Warten',c:'#10B981',g:'auto'},
  condition:{i:'\uD83D\uDD00',l:'Bedingung',c:'#10B981',g:'auto'},
  checkout:{i:'\uD83D\uDCB3',l:'Checkout',c:'#EAB308',g:'pay'},
  upsell:{i:'\uD83D\uDCE6',l:'Upsell',c:'#EAB308',g:'pay'},
  phone_call:{i:'\uD83D\uDCDE',l:'KI-Anruf',c:'#EC4899',g:'phone'},
  call_booking:{i:'\uD83D\uDCC5',l:'Call-Buchung',c:'#EC4899',g:'phone'},
  sms:{i:'\uD83D\uDCF1',l:'SMS',c:'#EC4899',g:'phone'},
  split_test:{i:'\u26A1',l:'A/B Split-Test',c:'#F59E0B',g:'test'},
  note:{i:'\uD83D\uDCDD',l:'Notiz',c:'#6B7280',g:'extra'},
  tag:{i:'\uD83C\uDFF7\uFE0F',l:'Tag',c:'#6B7280',g:'extra'},
};
// Split-Test hat eigene prominent platzierte Kategorie direkt nach ZAHLUNG
const CATS=[
  {k:'pages',l:'SEITEN'},
  {k:'media',l:'MEDIA'},
  {k:'auto',l:'AUTOMATION'},
  {k:'pay',l:'ZAHLUNG'},
  {k:'phone',l:'TELEFONIE'},
  {k:'test',l:'A/B TESTING'},
  {k:'extra',l:'EXTRAS'},
];

let funnel,steps=[],conns=[],scale=1,px=40,py=40;
let wireFrom=null;

function isPanTarget(el){
  if(!el)return false;
  return el.id==='fc2-cv'||el.id==='fc2-inner'||el.id==='fc2-svg'||el.classList.contains('fc2-grid');
}
function cvRect(){return document.getElementById('fc2-cv')?.getBoundingClientRect()||{left:0,top:0};}
function screenToCanvas(sx,sy){const r=cvRect();return{x:(sx-r.left-px)/scale,y:(sy-r.top-py)/scale};}

function injectCSS(){
  document.getElementById('fc2-css')?.remove();
  const c=C();const dm=dk();
  const s=document.createElement('style');s.id='fc2-css';s.textContent=`
.fc2{display:flex;flex-direction:column;height:100vh;background:${c.bg};color:${c.tx};font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;position:fixed;inset:0;z-index:9999}
.fc2-tb{display:flex;align-items:center;gap:8px;padding:0 14px;height:48px;background:${c.s1};border-bottom:1px solid ${c.bd};flex-shrink:0}
.fc2-tb button{padding:5px 12px;border-radius:8px;border:1px solid ${c.bd};background:transparent;color:${c.mu};font-size:12px;cursor:pointer;font-family:inherit}
.fc2-tb button:hover{background:${c.s2};color:${c.tx}}
.fc2-tb .pri{background:${c.acc};color:#fff;border-color:${c.acc}}
.fc2-tb select{background:${c.s2};border:1px solid ${c.bd};color:${c.tx};border-radius:8px;padding:5px 8px;font-size:12px;font-family:inherit}
.fc2-tb h2{font-size:14px;font-weight:600;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;margin:0;color:${c.tx}}
.fc2-main{display:flex;flex:1;overflow:hidden}
.fc2-sb{width:200px;flex-shrink:0;background:${c.s1};border-right:1px solid ${c.bd};overflow-y:auto;padding:10px 8px}
.fc2-sc{font-size:9px;font-weight:700;color:${c.mu};letter-spacing:1px;text-transform:uppercase;padding:8px 4px 3px}
.fc2-si{display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:8px;background:${c.s2};border:1px solid ${c.bd};cursor:grab;font-size:11px;color:${c.tx};margin-bottom:4px;user-select:none;transition:all .15s}
.fc2-si:hover{border-color:${c.acc};color:${c.acc};transform:translateX(2px)}
.fc2-si span{font-size:14px;width:18px;text-align:center}
.fc2-si-ab{background:linear-gradient(135deg,#3b82f610,#f59e0b10)!important;border-color:#f59e0b60!important;color:#f59e0b!important}
.fc2-si-ab:hover{border-color:#f59e0b!important;background:linear-gradient(135deg,#3b82f620,#f59e0b20)!important}
.fc2-dv{height:1px;background:${c.bd};margin:5px 0}
.fc2-cv{flex:1;position:relative;overflow:hidden;background:${c.bg};cursor:grab}
.fc2-cv.panning{cursor:grabbing!important}
.fc2-cv.panning *{cursor:grabbing!important;pointer-events:none}
.fc2-cv.wiring{cursor:crosshair!important}
.fc2-cv.wiring .fc2-node{cursor:crosshair!important}
.fc2-grid{position:absolute;inset:0;pointer-events:none;background-image:radial-gradient(circle,${dm?'rgba(140,160,210,.45)':'rgba(100,116,139,.35)'} 1.2px,transparent 1.2px);background-size:24px 24px}
.fc2-inner{position:absolute;top:0;left:0;width:4000px;height:4000px;transform-origin:0 0;cursor:inherit}
.fc2-svg{position:absolute;top:0;left:0;width:4000px;height:4000px;overflow:visible;transform-origin:0 0}
.fc2-node{position:absolute;width:${NW}px;border-radius:12px;background:${c.nodeBg};border:1.5px solid ${c.nodeBd};box-shadow:0 2px 14px ${c.shadow};cursor:pointer;user-select:none;transition:border-color .2s,box-shadow .2s}
.fc2-node:hover .fc2-port{opacity:1;transform:translateY(-50%) scale(1)}
.fc2-node.wire-target{border-color:${c.gr}!important;box-shadow:0 0 0 3px ${c.gr}40,0 4px 20px ${c.shadow}!important}
.fc2-nh{display:flex;align-items:center;gap:7px;padding:9px 11px 7px;border-bottom:1px solid ${c.bd};font-size:11px;font-weight:600}
.fc2-nn{padding:7px 11px 9px;font-size:11px;font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:${c.tx2}}
.fc2-port{position:absolute;right:-9px;top:50%;transform:translateY(-50%) scale(.8);width:18px;height:18px;border-radius:50%;background:${c.acc};border:2px solid ${c.s1};cursor:crosshair;z-index:6;display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .15s,transform .15s,box-shadow .15s;box-shadow:0 0 0 2px ${c.acc}50}
.fc2-port::after{content:'+';color:#fff;font-size:11px;font-weight:700;line-height:1;margin-top:-1px}
.fc2-port:hover{opacity:1!important;transform:translateY(-50%) scale(1.2)!important;box-shadow:0 0 0 4px ${c.acc}40!important}
.fc2-porti{position:absolute;left:-7px;top:50%;transform:translateY(-50%);width:12px;height:12px;border-radius:50%;background:${c.s2};border:1.5px solid ${c.bd};z-index:5;pointer-events:none}
.fc2-hint{position:absolute;bottom:14px;left:50%;transform:translateX(-50%);background:${c.s1};border:1px solid ${c.bd};border-radius:14px;padding:6px 16px;font-size:11px;color:${c.tx2};pointer-events:none;white-space:nowrap;z-index:20;box-shadow:0 2px 10px ${c.shadow};opacity:.95}
.fc2-zoom{position:absolute;bottom:14px;right:68px;display:flex;gap:2px;align-items:center;background:${c.s1};border:1px solid ${c.bd};border-radius:10px;padding:3px 6px;z-index:20;box-shadow:0 2px 10px ${c.shadow}}
.fc2-zoom button{width:28px;height:28px;border:none;background:transparent;color:${c.tx2};border-radius:6px;cursor:pointer;font-size:14px;display:flex;align-items:center;justify-content:center}
.fc2-zoom button:hover{background:${c.s2};color:${c.tx}}
.fc2-zoom span{font-size:11px;color:${c.tx2};min-width:40px;text-align:center;font-variant-numeric:tabular-nums}
.fc2-kibtn{position:absolute;bottom:14px;right:14px;width:48px;height:48px;border-radius:50%;background:linear-gradient(135deg,${c.acc},#a855f7);border:none;cursor:pointer;z-index:25;display:flex;align-items:center;justify-content:center;font-size:20px;box-shadow:0 4px 16px ${c.acc}60;transition:transform .15s,box-shadow .15s}
.fc2-kibtn:hover{transform:scale(1.1);box-shadow:0 6px 24px ${c.acc}80}
.fc2-kibtn-tt{position:absolute;bottom:56px;right:14px;background:${c.s1};border:1px solid ${c.bd};border-radius:8px;padding:5px 10px;font-size:11px;color:${c.tx};white-space:nowrap;z-index:25;box-shadow:0 2px 10px ${c.shadow};pointer-events:none;opacity:0;transition:opacity .15s}
.fc2-kibtn:hover + .fc2-kibtn-tt{opacity:1}
.fc2-panel{position:absolute;right:0;top:0;bottom:0;width:280px;background:${c.s1};border-left:1px solid ${c.bd};z-index:50;overflow-y:auto;transform:translateX(100%);transition:transform .25s}
.fc2-panel.open{transform:translateX(0)}
.fc2-panel h3{font-size:13px;font-weight:700;padding:14px 16px;border-bottom:1px solid ${c.bd};display:flex;align-items:center;gap:8px;margin:0;color:${c.tx}}
.fc2-panel .close{margin-left:auto;background:none;border:none;color:${c.mu};cursor:pointer;font-size:16px}
.fc2-pf{padding:14px 16px;display:flex;flex-direction:column;gap:10px}
.fc2-pf label{font-size:10px;font-weight:700;color:${c.mu};text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:3px}
.fc2-pf input,.fc2-pf select{width:100%;padding:8px 10px;background:${c.s2};border:1px solid ${c.bd};border-radius:7px;color:${c.tx};font-size:12px;outline:none;font-family:inherit;box-sizing:border-box}
.fc2-pf input:focus{border-color:${c.acc}}
.fc2-pf .btn-s{display:block;width:100%;padding:9px;border-radius:8px;border:none;font-size:12px;cursor:pointer;font-weight:600;text-align:center;font-family:inherit;box-sizing:border-box}
.fc2-pf .btn-p{background:${c.acc};color:#fff}
.fc2-pf .btn-d{background:transparent;color:#ff5c6c;border:1px solid #ff5c6c40}
.fc2-pf .btn-e{background:${c.s2};color:${c.acc};border:1px solid ${c.acc}40;text-decoration:none}
.fc2-kpi{display:flex;gap:4px;background:${c.bg};border-radius:8px;padding:6px}
.fc2-kpi>div{flex:1;text-align:center;padding:4px}
.fc2-kpi .kv{font-size:14px;font-weight:700}.fc2-kpi .kl{font-size:9px;color:${c.mu}}
@media(max-width:768px){.fc2-sb{display:none}.fc2-panel{width:100%}}
`;document.head.appendChild(s);
}

Router.add('/admin/funnels/:id', async (params) => {
  Layout.setTitle('Funnel Editor');
  document.getElementById('fc2')?.remove();
  injectCSS();const c=C();
  const ov=document.createElement('div');ov.className='fc2';ov.id='fc2';
  ov.innerHTML=`<div class="fc2-tb">
    <button id="fc2-back">\u2190 Zur\u00fcck</button><div style="width:1px;height:26px;background:${c.bd}"></div>
    <h2 id="fc2-title">Laden...</h2>
    <select id="fc2-status"><option value="draft">Entwurf</option><option value="active">Aktiv</option><option value="paused">Pausiert</option></select>
    <button id="fc2-save">\uD83D\uDCBE Speichern</button><button class="pri" id="fc2-pub">\uD83D\uDE80 Ver\u00f6ffentlichen</button>
  </div><div class="fc2-main">
    <div class="fc2-sb" id="fc2-sb"></div>
    <div class="fc2-cv" id="fc2-cv"><div class="fc2-grid"></div>
      <svg class="fc2-svg" id="fc2-svg"></svg>
      <div class="fc2-inner" id="fc2-inner"></div>
      <div class="fc2-hint" id="fc2-hint">\uD83D\uDCA1 Ziehen = Bewegen \u00b7 \u2295 rechts am Node = Verbinden \u00b7 Scrollrad = Zoom</div>
      <div class="fc2-zoom"><button id="fc2-zo">\u2212</button><span id="fc2-zv">100%</span><button id="fc2-zi">+</button><button id="fc2-zf">1:1</button></div>
      <button class="fc2-kibtn" id="fc2-kibtn">\u2728</button>
      <div class="fc2-kibtn-tt">KI-Funnel erstellen</div>
    </div><div class="fc2-panel" id="fc2-panel"></div>
  </div>`;
  document.body.appendChild(ov);document.body.style.overflow='hidden';
  buildSidebar();bindEvents();await loadFunnel(params.id);
});

function closeCanvas(){document.getElementById('fc2')?.remove();document.body.style.overflow='';Router.navigate('/admin/funnels');}
function goToPageBuilder(pageId){if(window._funnelRef&&funnel)_funnelRef.set(funnel.id);document.getElementById('fc2')?.remove();document.body.style.overflow='';Router.navigate('/admin/page-builder/'+pageId);}

function buildSidebar(){
  const sb=document.getElementById('fc2-sb');if(!sb)return;const c=C();
  sb.innerHTML=CATS.map(cat=>{
    const items=Object.entries(TYPES).filter(([,v])=>v.g===cat.k);
    return `<div class="fc2-sc">${cat.l}</div>`+items.map(([k,v])=>`<div class="fc2-si${k==='split_test'?' fc2-si-ab':''}" draggable="true" data-type="${k}"><span>${v.i}</span>${v.l}</div>`).join('')+'<div class="fc2-dv"></div>';
  }).join('')+`<div class="fc2-sc">KI</div><div class="fc2-si" style="border-color:${c.acc}40;color:${c.acc};cursor:pointer" id="fc2-ki"><span>\u2728</span>KI-Funnel</div>`;
  sb.querySelectorAll('[draggable]').forEach(el=>{el.addEventListener('dragstart',e=>e.dataTransfer.setData('ntype',el.dataset.type));});
  document.getElementById('fc2-ki')?.addEventListener('click',()=>{closeCanvas();setTimeout(()=>Router.navigate('/admin/funnels/wizard'),100);});
  const cv=document.getElementById('fc2-cv');if(!cv)return;
  cv.addEventListener('dragover',e=>e.preventDefault());
  cv.addEventListener('drop',async e=>{
    e.preventDefault();const type=e.dataTransfer.getData('ntype');if(!type||!funnel)return;
    const r=cv.getBoundingClientRect();const x=snap((e.clientX-r.left-px)/scale);const y=snap((e.clientY-r.top-py)/scale);
    try{const res=await API.post('/admin/funnels/'+funnel.id+'/steps',{title:TYPES[type]?.l||type,step_type:type,canvas_x:x,canvas_y:y});
      const id=res?.id||res?.data?.id;if(id){steps.push({id,title:TYPES[type]?.l||type,step_type:type,canvas_x:x,canvas_y:y,linked_page_id:res?.linked_page_id||null});renderNodes();}
    }catch(err){Toast.error('Fehler');}
  });
}

function bindEvents(){
  document.getElementById('fc2-back').onclick=closeCanvas;
  document.getElementById('fc2-save').onclick=savePositions;
  document.getElementById('fc2-pub').onclick=async()=>{if(!funnel)return;await API.patch('/admin/funnels/'+funnel.id,{status:'active'});Toast.success('Funnel aktiviert!');};
  document.getElementById('fc2-status').onchange=async function(){if(!funnel)return;await API.patch('/admin/funnels/'+funnel.id,{status:this.value});Toast.success('Status ge\u00e4ndert.');};
  document.getElementById('fc2-zi').onclick=()=>setZoom(scale+.15);
  document.getElementById('fc2-zo').onclick=()=>setZoom(scale-.15);
  document.getElementById('fc2-zf').onclick=()=>{scale=1;px=40;py=40;applyT();};
  document.getElementById('fc2-kibtn').onclick=()=>{closeCanvas();setTimeout(()=>Router.navigate('/admin/funnels/wizard'),100);};
  document.addEventListener('keydown',e=>{if(e.key==='Escape')cancelWire();});
  const cv=document.getElementById('fc2-cv');if(!cv)return;
  cv.addEventListener('wheel',e=>{e.preventDefault();setZoom(scale*(e.deltaY<0?1.08:.92),e.clientX-cvRect().left,e.clientY-cvRect().top);},{passive:false});
  let pan=false,hasMoved=false,ps={x:0,y:0},startX=0,startY=0;
  cv.addEventListener('mousedown',e=>{
    if(wireFrom||!isPanTarget(e.target))return;
    pan=true;hasMoved=false;startX=e.clientX;startY=e.clientY;ps={x:e.clientX-px,y:e.clientY-py};
  });
  window.addEventListener('mousemove',e=>{
    if(wireFrom){updateWire(e);return;}
    if(!pan)return;
    if(!hasMoved&&(Math.abs(e.clientX-startX)>3||Math.abs(e.clientY-startY)>3)){hasMoved=true;cv.classList.add('panning');}
    if(hasMoved){px=e.clientX-ps.x;py=e.clientY-ps.y;applyT();}
  });
  window.addEventListener('mouseup',e=>{
    if(wireFrom){finishWire(e);return;}
    if(!pan)return;pan=false;cv.classList.remove('panning');
  });
}

function startWire(step,e,variant){
  e.preventDefault();e.stopPropagation();
  wireFrom={step,variant:variant||null};
  document.getElementById('fc2-cv')?.classList.add('wiring');
  setHint('ESC = Abbrechen \u00b7 Auf Ziel-Node loslassen zum Verbinden');
}

function updateWire(e){
  if(!wireFrom)return;
  const p=screenToCanvas(e.clientX,e.clientY);
  const s=wireFrom.step;
  const yOff=wireFrom.variant==='b'?NH*0.7:NH/2;
  const x1=(s.canvas_x||0)+NW,y1=(s.canvas_y||0)+yOff,mx=(x1+p.x)/2;
  const svg=document.getElementById('fc2-svg');if(!svg)return;
  let live=svg.querySelector('#fc2-wire-live');
  if(!live){
    live=document.createElementNS('http://www.w3.org/2000/svg','path');live.id='fc2-wire-live';
    live.setAttribute('stroke',wireFrom.variant==='b'?'#f59e0b':(dk()?'#43e5a0':'#10b981'));
    live.setAttribute('stroke-width','2.5');live.setAttribute('stroke-dasharray','6 3');
    live.setAttribute('fill','none');live.setAttribute('pointer-events','none');svg.appendChild(live);
  }
  live.setAttribute('d',`M${x1},${y1} C${mx},${y1} ${mx},${p.y} ${p.x},${p.y}`);
  document.querySelectorAll('.fc2-node.wire-target').forEach(n=>n.classList.remove('wire-target'));
  const hit=steps.find(t=>{
    if(t.id===wireFrom.step.id)return false;
    const nx=t.canvas_x||0,ny=t.canvas_y||0;
    return p.x>=nx-10&&p.x<=nx+NW+10&&p.y>=ny-10&&p.y<=ny+NH+10;
  });
  if(hit)document.getElementById('fc2-inner')?.querySelector(`[data-sid="${hit.id}"]`)?.classList.add('wire-target');
  wireFrom.hoverId=hit?.id||null;
}

function finishWire(e){
  document.getElementById('fc2-cv')?.classList.remove('wiring');
  document.querySelectorAll('.fc2-node.wire-target').forEach(n=>n.classList.remove('wire-target'));
  svg_removeLive();
  setHint('\uD83D\uDCA1 Ziehen = Bewegen \u00b7 \u2295 rechts am Node = Verbinden \u00b7 Scrollrad = Zoom');
  if(wireFrom?.hoverId)createConn(wireFrom.step.id,wireFrom.hoverId,wireFrom.variant);
  wireFrom=null;
}

function cancelWire(){
  if(!wireFrom)return;wireFrom=null;
  document.getElementById('fc2-cv')?.classList.remove('wiring');
  document.querySelectorAll('.fc2-node.wire-target').forEach(n=>n.classList.remove('wire-target'));
  svg_removeLive();
  setHint('\uD83D\uDCA1 Ziehen = Bewegen \u00b7 \u2295 rechts am Node = Verbinden \u00b7 Scrollrad = Zoom');
}

function svg_removeLive(){document.getElementById('fc2-wire-live')?.remove();}
function setHint(t){const h=document.getElementById('fc2-hint');if(h)h.textContent=t;}
function setZoom(z,cx,cy){const nz=Math.max(.25,Math.min(2,z));if(cx!==undefined){px=cx-(cx-px)*(nz/scale);py=cy-(cy-py)*(nz/scale);}scale=nz;applyT();}
function applyT(){const t=`translate(${px}px,${py}px) scale(${scale})`;const i=document.getElementById('fc2-inner');if(i)i.style.transform=t;const sg=document.getElementById('fc2-svg');if(sg)sg.style.transform=t;const z=document.getElementById('fc2-zv');if(z)z.textContent=Math.round(scale*100)+'%';}

async function loadFunnel(id){
  try{const res=await API.get('/admin/funnels/'+id);funnel=res?.funnel||res?.data?.funnel;if(!funnel)funnel=res;
    if(!funnel?.id){Toast.error('Funnel nicht gefunden.');closeCanvas();return;}
    steps=funnel.steps||[];conns=funnel.connections||[];
    const el=document.getElementById('fc2-title');if(el)el.textContent='\u270F\uFE0F '+funnel.title;
    const sel=document.getElementById('fc2-status');if(sel)sel.value=funnel.status||'draft';
    renderNodes();
  }catch(e){Toast.error('Fehler beim Laden.');closeCanvas();}
}

function renderNodes(){
  const inner=document.getElementById('fc2-inner');if(!inner)return;inner.innerHTML='';
  steps.forEach(s=>{
    const t=TYPES[s.step_type]||{i:'?',l:s.step_type,c:'#6B7280'};
    const n=document.createElement('div');n.className='fc2-node';
    n.style.left=(s.canvas_x||0)+'px';n.style.top=(s.canvas_y||0)+'px';
    n.dataset.sid=s.id;n.dataset.stype=s.step_type;
    n.innerHTML=`<div class="fc2-nh" style="color:${t.c}"><span style="font-size:15px">${t.i}</span><span style="flex:1">${t.l}</span></div>
      <div class="fc2-nn">${H.esc(s.title)}</div>
      <div class="fc2-port" title="Verbindung ziehen"></div>
      <div class="fc2-porti"></div>`;
    n.addEventListener('mousedown',e=>{
      if(e.target.classList.contains('fc2-port')||e.target.classList.contains('fst-port')||wireFrom)return;
      e.preventDefault();e.stopPropagation();
      const sx=e.clientX/scale-s.canvas_x,sy=e.clientY/scale-s.canvas_y;n.style.zIndex=10;
      const mv=ev=>{s.canvas_x=snap(ev.clientX/scale-sx);s.canvas_y=snap(Math.max(0,ev.clientY/scale-sy));n.style.left=s.canvas_x+'px';n.style.top=s.canvas_y+'px';drawConns();};
      const up=()=>{n.style.zIndex='';document.removeEventListener('mousemove',mv);document.removeEventListener('mouseup',up);};
      document.addEventListener('mousemove',mv);document.addEventListener('mouseup',up);
    });
    n.querySelector('.fc2-port').addEventListener('mousedown',e=>{startWire(s,e,null);});
    n.addEventListener('click',e=>{
      if(e.target.classList.contains('fc2-port')||e.target.classList.contains('fst-port')||wireFrom)return;
      if(s.step_type==='split_test')return;
      openPanel(s);
    });
    n._startWire=(e,variant)=>startWire(s,e,variant);
    inner.appendChild(n);
  });
  drawConns();
}

function drawConns(){
  const svg=document.getElementById('fc2-svg');if(!svg)return;
  const connColor=dk()?'#43e5a0':'#10b981';
  const live=svg.querySelector('#fc2-wire-live');
  svg.innerHTML=`<defs>
    <marker id="arr2" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto"><path d="M0,1 L9,5 L0,9 Z" fill="${connColor}"/></marker>
    <marker id="arr-a" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto"><path d="M0,1 L9,5 L0,9 Z" fill="#3b82f6"/></marker>
    <marker id="arr-b" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto"><path d="M0,1 L9,5 L0,9 Z" fill="#f59e0b"/></marker>
  </defs>`;
  if(live)svg.appendChild(live);
  conns.forEach(cn=>{
    const f=steps.find(s=>s.id===cn.from_step_id),t=steps.find(s=>s.id===cn.to_step_id);if(!f||!t)return;
    const isSplit=f.step_type==='split_test';
    const variant=cn.variant||null;
    const lineCol=isSplit&&variant==='b'?'#f59e0b':isSplit&&variant==='a'?'#3b82f6':connColor;
    const arrowId=isSplit&&variant==='b'?'arr-b':isSplit&&variant==='a'?'arr-a':'arr2';
    const yOff=isSplit&&variant==='b'?NH*0.7:NH/2;
    const x1=(f.canvas_x||0)+NW,y1=(f.canvas_y||0)+yOff,x2=t.canvas_x||0,y2=(t.canvas_y||0)+NH/2,mx=(x1+x2)/2;
    const midX=mx,midY=(y1+y2)/2;
    const g=document.createElementNS('http://www.w3.org/2000/svg','g');
    const hit=document.createElementNS('http://www.w3.org/2000/svg','path');
    hit.setAttribute('d',`M${x1},${y1} C${mx},${y1} ${mx},${y2} ${x2},${y2}`);
    hit.setAttribute('stroke','transparent');hit.setAttribute('stroke-width','16');hit.setAttribute('fill','none');hit.style.cursor='pointer';
    const line=document.createElementNS('http://www.w3.org/2000/svg','path');
    line.setAttribute('d',`M${x1},${y1} C${mx},${y1} ${mx},${y2} ${x2},${y2}`);
    line.setAttribute('stroke',lineCol);line.setAttribute('stroke-width','2.5');line.setAttribute('fill','none');
    line.setAttribute('marker-end',`url(#${arrowId})`);line.setAttribute('pointer-events','none');line.style.transition='stroke .15s';
    const delBtn=document.createElementNS('http://www.w3.org/2000/svg','g');
    delBtn.setAttribute('transform',`translate(${midX},${midY})`);
    delBtn.style.cursor='pointer';delBtn.style.opacity='0';delBtn.style.transition='opacity .15s';
    delBtn.innerHTML=`<circle r="9" fill="#ff4d4f" stroke="${dk()?'#1b1e2c':'#fff'}" stroke-width="1.5"/>
      <line x1="-4" y1="-4" x2="4" y2="4" stroke="#fff" stroke-width="2" stroke-linecap="round"/>
      <line x1="4" y1="-4" x2="-4" y2="4" stroke="#fff" stroke-width="2" stroke-linecap="round"/>`;
    g.appendChild(hit);g.appendChild(line);g.appendChild(delBtn);
    g.addEventListener('mouseenter',()=>{line.setAttribute('stroke','#ff4d4f');delBtn.style.opacity='1';});
    g.addEventListener('mouseleave',()=>{line.setAttribute('stroke',lineCol);delBtn.style.opacity='0';});
    delBtn.addEventListener('mousedown',e=>e.stopPropagation());
    delBtn.addEventListener('click',e=>{e.stopPropagation();deleteConn(cn);});
    svg.appendChild(g);
  });
}

async function createConn(from,to,variant){
  if(conns.find(c=>c.from_step_id===from&&c.to_step_id===to))return;
  try{const body={from_step_id:from,to_step_id:to};if(variant)body.variant=variant;
    const res=await API.post('/admin/funnels/'+funnel.id+'/connections',body);
    conns.push({id:res?.id||res?.data?.id,from_step_id:from,to_step_id:to,variant:variant||null});drawConns();Toast.success('Verbunden!');
  }catch(e){Toast.error('Fehler.');}
}

async function deleteConn(cn){
  try{await API.del('/admin/funnels/'+funnel.id+'/connections/'+cn.id);
    conns=conns.filter(c=>c.id!==cn.id);drawConns();Toast.success('Verbindung gel\u00f6scht.');
  }catch(e){Toast.error('Fehler.');}
}

function openPanel(step){
  const p=document.getElementById('fc2-panel');if(!p)return;
  const c=C();const t=TYPES[step.step_type]||{i:'?',l:step.step_type};
  const hasPage=step.linked_page_id;
  const isPageType=['optin','vsl','salespage','thankyou','downsell','checkout','upsell'].includes(step.step_type);
  p.innerHTML=`<h3>${t.i} ${H.esc(step.title)}<button class="close" id="fc2-pc">&times;</button></h3>
    <div class="fc2-pf">
      <div><label>Name</label><input id="fc2-pt" value="${H.esc(step.title)}" /></div>
      <div><label>Typ</label><input value="${t.l}" disabled style="opacity:.5" /></div>
      <div class="fc2-kpi">
        <div><div class="kv" style="color:${c.acc}">0</div><div class="kl">Views</div></div>
        <div><div class="kv" style="color:${c.gr}">0%</div><div class="kl">Conv.</div></div>
        <div><div class="kv" style="color:${c.tx}">0</div><div class="kl">Leads</div></div>
      </div>
      ${hasPage?`<button class="btn-s btn-e" id="fc2-pb">\u270F\uFE0F Im Page Builder bearbeiten</button>`:isPageType?`<div style="font-size:11px;color:${c.mu};text-align:center;padding:8px;background:${c.bg};border-radius:8px">Seite wird beim Speichern erstellt</div>`:''}
      <button class="btn-s btn-p" id="fc2-ps">Speichern</button>
      <button class="btn-s btn-d" id="fc2-pd">&#128465; Step l\u00f6schen</button>
    </div>`;
  p.classList.add('open');
  p.querySelector('#fc2-pc').onclick=()=>p.classList.remove('open');
  p.querySelector('#fc2-pb')?.addEventListener('click',()=>goToPageBuilder(step.linked_page_id));
  p.querySelector('#fc2-ps').onclick=async()=>{
    const title=p.querySelector('#fc2-pt').value.trim();if(!title)return;
    await API.patch('/admin/funnels/'+funnel.id+'/steps/'+step.id,{title});
    step.title=title;renderNodes();p.classList.remove('open');Toast.success('Gespeichert.');
  };
  p.querySelector('#fc2-pd').onclick=async()=>{
    await API.del('/admin/funnels/'+funnel.id+'/steps/'+step.id);
    steps=steps.filter(s=>s.id!==step.id);conns=conns.filter(cn=>cn.from_step_id!==step.id&&cn.to_step_id!==step.id);
    renderNodes();p.classList.remove('open');Toast.success('Gel\u00f6scht.');
  };
}

async function savePositions(){
  if(!funnel)return;
  await API.post('/admin/funnels/'+funnel.id+'/steps/positions',{positions:steps.map(s=>({id:s.id,x:s.canvas_x,y:s.canvas_y}))});
  Toast.success('Positionen gespeichert.');
}
})();
