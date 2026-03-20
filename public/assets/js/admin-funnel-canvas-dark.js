/**
 * admin-funnel-canvas-dark.js v1.0
 * Overrides canvas with dark mode design from demo.
 * Dark theme, dot-grid, drag sidebar, dark nodes, minimap hint.
 */
(function(){
const C={bg:'#0d0f14',s1:'#161922',s2:'#1e2330',bd:'#2a3040',acc:'#6c63ff',gr:'#43e5a0',re:'#ff5c6c',or:'#ff8c42',ye:'#f7e463',tx:'#e8eaf0',mu:'#5a6278'};
const TYPES={
  optin:{icon:'📧',label:'Opt-in Seite',cat:'pages',color:'#8B5CF6'},
  vsl:{icon:'🎬',label:'VSL Seite',cat:'pages',color:'#8B5CF6'},
  salespage:{icon:'🚀',label:'Salespage',cat:'pages',color:'#8B5CF6'},
  thankyou:{icon:'🎉',label:'Danke-Seite',cat:'pages',color:'#8B5CF6'},
  downsell:{icon:'↘️',label:'Downsell',cat:'pages',color:'#8B5CF6'},
  webinar:{icon:'📺',label:'Webinar',cat:'media',color:'#F97316'},
  course:{icon:'🎓',label:'Videokurs',cat:'media',color:'#F97316'},
  email_sequence:{icon:'✉️',label:'E-Mail Sequenz',cat:'auto',color:'#10B981'},
  push:{icon:'🔔',label:'Push-Nachricht',cat:'auto',color:'#10B981'},
  wait:{icon:'⏱️',label:'Warte-Node',cat:'auto',color:'#10B981'},
  condition:{icon:'🔀',label:'Bedingung',cat:'auto',color:'#10B981'},
  checkout:{icon:'💳',label:'Checkout',cat:'pay',color:'#EAB308'},
  upsell:{icon:'📦',label:'Upsell',cat:'pay',color:'#EAB308'},
  phone_call:{icon:'📞',label:'KI-Anruf',cat:'phone',color:'#EC4899'},
  call_booking:{icon:'📅',label:'Call-Buchung',cat:'phone',color:'#EC4899'},
  sms:{icon:'📱',label:'SMS',cat:'phone',color:'#EC4899'},
  note:{icon:'📝',label:'Notiz',cat:'extra',color:'#6B7280'},
  tag:{icon:'🏷️',label:'Tag setzen',cat:'extra',color:'#6B7280'},
};
const CATS=[
  {key:'pages',label:'SEITEN'},
  {key:'media',label:'MEDIA'},
  {key:'auto',label:'AUTOMATION'},
  {key:'pay',label:'ZAHLUNG'},
  {key:'phone',label:'TELEFONIE'},
  {key:'extra',label:'EXTRAS'},
];

// Wait for canvas route
const mo=new MutationObserver(()=>{
  const ed=document.getElementById('funnel-editor');
  if(!ed||ed.dataset.dark)return;
  ed.dataset.dark='1';
  applyDark(ed);
});
mo.observe(document.body,{childList:true,subtree:true});

function applyDark(ed){
  injectCSS();
  // Restructure: add sidebar left of canvas
  const toolbar=document.getElementById('funnel-toolbar');
  const canvasWrap=document.getElementById('canvas-wrap');
  const mobileSteps=document.getElementById('mobile-steps');
  if(!toolbar||!canvasWrap)return;

  // Dark toolbar
  toolbar.style.cssText='display:flex;align-items:center;gap:8px;padding:0 12px;height:48px;background:#161922;border-bottom:1px solid #2a3040;flex-shrink:0;z-index:100';
  toolbar.querySelectorAll('button,select,h2').forEach(el=>{
    el.style.color='#e8eaf0';
    if(el.tagName==='BUTTON'&&!el.style.background) el.style.cssText+='background:transparent;border-color:#2a3040;color:#5a6278;';
    if(el.tagName==='SELECT') el.style.cssText+='background:#1e2330;border-color:#2a3040;color:#e8eaf0;';
  });
  const addBtn=document.getElementById('btn-add-step');
  if(addBtn) addBtn.style.cssText='background:#6c63ff;color:#fff;border:none;padding:5px 14px;border-radius:8px;font-size:12px;cursor:pointer;display:none';

  // Create sidebar
  if(!document.getElementById('fc-dark-sb')){
    const sb=document.createElement('div');
    sb.id='fc-dark-sb';
    sb.className='fc-dsb';
    sb.innerHTML=CATS.map(c=>{
      const items=Object.entries(TYPES).filter(([,v])=>v.cat===c.key);
      return `<div class="fc-dsb-cat">${c.label}</div>`+
        items.map(([k,v])=>`<div class="fc-dsb-item" draggable="true" data-type="${k}"><span class="fc-dsb-icon">${v.icon}</span>${v.label}</div>`).join('')+
        '<div class="fc-dsb-div"></div>';
    }).join('')+
    `<div class="fc-dsb-cat">KI</div>
     <div class="fc-dsb-item fc-dsb-ki" onclick="Router.navigate('/admin/funnels/wizard')"><span class="fc-dsb-icon">✨</span>KI-Funnel erstellen</div>`;

    // Insert sidebar before canvas
    const mainWrap=document.createElement('div');
    mainWrap.style.cssText='display:flex;flex:1;overflow:hidden';
    canvasWrap.parentNode.insertBefore(mainWrap,canvasWrap);
    mainWrap.appendChild(sb);
    mainWrap.appendChild(canvasWrap);
    if(mobileSteps) mainWrap.appendChild(mobileSteps);

    // Drag from sidebar
    sb.querySelectorAll('[draggable]').forEach(el=>{
      el.addEventListener('dragstart',e=>e.dataTransfer.setData('node-type',el.dataset.type));
    });
    canvasWrap.addEventListener('dragover',e=>e.preventDefault());
    canvasWrap.addEventListener('drop',async e=>{
      e.preventDefault();
      const type=e.dataTransfer.getData('node-type');
      if(!type)return;
      const rect=canvasWrap.getBoundingClientRect();
      const funnelId=location.pathname.match(/\/admin\/funnels\/(\d+)/)?.[1];
      if(!funnelId)return;
      try{
        const x=Math.round((e.clientX-rect.left)/20)*20;
        const y=Math.round((e.clientY-rect.top)/20)*20;
        const res=await API.post('/admin/funnels/'+funnelId+'/steps',{
          title:(TYPES[type]?.label||type),step_type:type,canvas_x:x,canvas_y:y
        });
        if(res?.data?.id){Toast.success('Node hinzugefuegt');Router.navigate('/admin/funnels/'+funnelId);}
      }catch(err){Toast.error('Fehler');}
    });
  }

  // Dark canvas bg
  canvasWrap.style.cssText='flex:1;position:relative;overflow:auto;background:#0d0f14;min-height:0';

  // Hint
  if(!canvasWrap.querySelector('.fc-dark-hint')){
    const hint=document.createElement('div');
    hint.className='fc-dark-hint';
    hint.innerHTML='💡 Sidebar-Elemente auf Canvas ziehen · Klick = bearbeiten · Scrollrad = Zoom';
    canvasWrap.appendChild(hint);
  }

  // Restyle all nodes
  darkNodes();
  const nmo=new MutationObserver(darkNodes);
  const cn=document.getElementById('canvas-nodes');
  if(cn) nmo.observe(cn,{childList:true});
}

function darkNodes(){
  document.querySelectorAll('#canvas-nodes>[data-step-id]:not([data-darkened])').forEach(node=>{
    node.dataset.darkened='1';
    const type=node.querySelector('.truncate')?.textContent?.trim()?.replace(/ /g,'_')||'optin';
    const t=TYPES[type]||TYPES.optin;
    const color=t?.color||'#6B7280';
    node.style.cssText+=`;background:#161922;border-color:#2a3040;border-width:1.5px;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.35)`;
    // Header
    const header=node.querySelector('div:first-child');
    if(header){
      header.style.cssText=`display:flex;align-items:center;gap:7px;padding:9px 11px 7px;border-bottom:1px solid #2a3040;background:transparent;border-radius:12px 12px 0 0;color:${color}`;
    }
    // Body text
    const body=node.querySelectorAll('div')[1];
    if(body) body.style.cssText='padding:7px 11px 9px;font-size:11px;font-weight:500;color:#e8eaf0';
    // Port dots
    const port=node.querySelector('.conn-target');
    if(port) port.style.cssText='position:absolute;bottom:-7px;left:50%;transform:translateX(-50%);width:12px;height:12px;border-radius:50%;background:#1e2330;border:1.5px solid #2a3040;z-index:10';
    // Hover
    node.onmouseenter=()=>{node.style.boxShadow=`0 4px 28px ${color}30`;node.style.borderColor=color};
    node.onmouseleave=()=>{node.style.boxShadow='0 4px 20px rgba(0,0,0,.35)';node.style.borderColor='#2a3040'};
  });
}

function injectCSS(){
  if(document.getElementById('fc-dark-css'))return;
  const s=document.createElement('style');s.id='fc-dark-css';
  s.textContent=`
.fc-dsb{width:200px;flex-shrink:0;background:#161922;border-right:1px solid #2a3040;display:flex;flex-direction:column;padding:10px 8px;gap:4px;overflow-y:auto}
.fc-dsb-cat{font-size:9px;font-weight:700;color:#5a6278;letter-spacing:1px;text-transform:uppercase;padding:8px 4px 2px}
.fc-dsb-item{display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:8px;background:#1e2330;border:1px solid #2a3040;cursor:grab;font-size:11px;font-weight:500;color:#e8eaf0;user-select:none;transition:all .15s}
.fc-dsb-item:hover{border-color:#6c63ff;color:#6c63ff;transform:translateX(2px)}
.fc-dsb-icon{font-size:14px;width:20px;text-align:center}
.fc-dsb-div{height:1px;background:#2a3040;margin:4px 0}
.fc-dsb-ki{border-color:#6c63ff40;color:#6c63ff;cursor:pointer}
.fc-dsb-ki:hover{background:#6c63ff15;border-color:#6c63ff}
.fc-dark-hint{position:absolute;bottom:12px;left:50%;transform:translateX(-50%);background:#1e2330;border:1px solid #2a3040;border-radius:14px;padding:6px 16px;font-size:11px;color:#5a6278;pointer-events:none;white-space:nowrap;z-index:30}
#canvas-wrap .fc-grid{background-color:#0d0f14!important;background-image:radial-gradient(circle,#2a3040 1px,transparent 1px)!important}
#funnel-editor{background:#0d0f14}
.fc-zoom-bar{background:#161922!important;border-color:#2a3040!important}
.fc-zoom-bar button{color:#5a6278!important}
.fc-zoom-bar button:hover{background:#1e2330!important;color:#e8eaf0!important}
.fc-zoom-bar .fc-zoom-val{color:#5a6278!important}
#step-panel{background:#161922!important;border-color:#2a3040!important;color:#e8eaf0!important}
#step-panel .border-b,#step-panel .border-t{border-color:#2a3040!important}
#step-panel input,#step-panel select{background:#1e2330!important;border-color:#2a3040!important;color:#e8eaf0!important}
#step-panel label{color:#5a6278!important}
#step-panel .bg-blue-600{background:#6c63ff!important}
#step-panel .border-red-300{border-color:#ff5c6c!important;color:#ff5c6c!important}
.fc-panel-section{background:#1e2330!important;border-color:#2a3040!important}
.fc-panel-section h4{color:#5a6278!important}
.fc-field input,.fc-field select,.fc-field textarea{background:#161922!important;border-color:#2a3040!important;color:#e8eaf0!important}
#conn-svg path{stroke:#2a3040!important;stroke-width:2}
@media(max-width:768px){.fc-dsb{display:none}}
`;
  document.head.appendChild(s);
}
})();
