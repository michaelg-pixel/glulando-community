/**
 * admin-funnel-canvas-dark.js v1.1
 * v1.1: FIX Kontraste Funnel-Liste + Canvas. Alle Texte lesbar.
 */
(function(){
function injectCSS(){
  if(document.getElementById('fc-dark-css'))return;
  const s=document.createElement('style');s.id='fc-dark-css';
  s.textContent=`
/* ── FUNNEL LISTE Dark Mode ──────────── */
#fc-root h1,#fc-root h2,#fc-root h3{color:#e8eaf0!important}
#fc-root p,#fc-root span,#fc-root div{color:#c0c6d4}
#fc-root [data-fid]{background:#161922!important;border-color:#2a3040!important}
#fc-root [data-fid] h3{color:#e8eaf0!important}
#fc-root [data-fid] span,#fc-root [data-fid] div{color:#8892a8}
#fc-root [data-fid]:hover{box-shadow:0 8px 25px rgba(0,0,0,.3)!important}
#fc-root [data-fid] .fc-card-open{background:#1e2330!important;border-color:#2a3040!important;color:#c0c6d4!important}
#fc-root [data-fid] .fc-card-del{background:#1e2330!important}
#fc-root #fc-create-form{background:#161922!important;border-color:#6c63ff!important}
#fc-root #fc-create-form input{background:#1e2330!important;border-color:#2a3040!important;color:#e8eaf0!important}
#fc-root #fc-create-form h3{color:#e8eaf0!important}
#fc-root{background:transparent}
.page-content:has(#fc-root){background:#0d0f14}
/* Template Cards */
.fc-tpl-card{background:#161922!important;border-color:#2a3040!important}
.fc-tpl-card:hover{border-color:var(--c)!important;box-shadow:0 4px 20px rgba(0,0,0,.3)!important}
.fc-tpl-card div{color:#c0c6d4}
.fc-tpl-card [style*="font-weight:600"]{color:#e8eaf0!important}
.fc-tpl-step{background:#0d0f14!important;border-color:#2a3040!important;color:#8892a8!important}
.fc-tpl-meta{border-color:#2a3040!important;color:#8892a8!important}
.fc-tpl-meta strong{color:#c0c6d4!important}
.fc-tpl-arrow{color:#3a4560!important}
/* ── CANVAS Dark Mode ────────────────── */
.fc-dsb{width:200px;flex-shrink:0;background:#161922;border-right:1px solid #2a3040;display:flex;flex-direction:column;padding:10px 8px;gap:4px;overflow-y:auto}
.fc-dsb-cat{font-size:9px;font-weight:700;color:#5a6278;letter-spacing:1px;text-transform:uppercase;padding:8px 4px 2px}
.fc-dsb-item{display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:8px;background:#1e2330;border:1px solid #2a3040;cursor:grab;font-size:11px;font-weight:500;color:#e8eaf0;user-select:none;transition:all .15s}
.fc-dsb-item:hover{border-color:#6c63ff;color:#6c63ff;transform:translateX(2px)}
.fc-dsb-icon{font-size:14px;width:20px;text-align:center}
.fc-dsb-div{height:1px;background:#2a3040;margin:4px 0}
.fc-dsb-ki{border-color:#6c63ff40;color:#6c63ff;cursor:pointer}
.fc-dsb-ki:hover{background:#6c63ff15;border-color:#6c63ff}
.fc-dark-hint{position:absolute;bottom:12px;left:50%;transform:translateX(-50%);background:#1e2330;border:1px solid #2a3040;border-radius:14px;padding:6px 16px;font-size:11px;color:#5a6278;pointer-events:none;white-space:nowrap;z-index:30}
#funnel-editor{background:#0d0f14}
#funnel-toolbar{background:#161922!important;border-color:#2a3040!important}
#funnel-toolbar *{color:#e8eaf0!important}
#funnel-toolbar button{border-color:#2a3040!important}
#funnel-toolbar select{background:#1e2330!important;border-color:#2a3040!important;color:#e8eaf0!important}
#canvas-wrap{background:#0d0f14!important}
.fc-grid{background-color:#0d0f14!important;background-image:radial-gradient(circle,#2a3040 1px,transparent 1px)!important;background-size:24px 24px!important}
#canvas-nodes>[data-step-id]{background:#161922!important;border-color:#2a3040!important;box-shadow:0 4px 20px rgba(0,0,0,.35)!important}
#canvas-nodes>[data-step-id]:hover{box-shadow:0 4px 28px rgba(108,99,255,.2)!important}
#canvas-nodes>[data-step-id] div:last-child{color:#e8eaf0!important}
.fc-zoom-bar{background:#161922!important;border-color:#2a3040!important}
.fc-zoom-bar button{color:#5a6278!important}
.fc-zoom-bar button:hover{background:#1e2330!important;color:#e8eaf0!important}
.fc-zoom-bar .fc-zoom-val{color:#5a6278!important}
#step-panel{background:#161922!important;border-color:#2a3040!important;color:#e8eaf0!important}
#step-panel input,#step-panel select{background:#1e2330!important;border-color:#2a3040!important;color:#e8eaf0!important}
#step-panel label{color:#8892a8!important}
#step-panel [style*="background:#6366f1"],#step-panel [style*="background: #6366f1"]{color:#fff!important}
#step-panel [style*="color:#ef4444"]{color:#ff5c6c!important;border-color:#ff5c6c40!important}
#conn-svg path{stroke:#3a4560!important}
/* Wizard Dark */
.fw-wrap{background:#161922!important;border-color:#2a3040!important}
.fw-header{background:#0d0f14!important;border-color:#2a3040!important}
.fw-title{color:#e8eaf0!important}
.fw-phase{color:#5a6278!important}
.fw-back{color:#8892a8!important}
.fw-bubble-bot{background:#1e2330!important;border-color:#2a3040!important;color:#e8eaf0!important}
.fw-btn{background:#1e2330!important;border-color:#2a3040!important;color:#c0c6d4!important}
.fw-btn:hover{border-color:#6c63ff!important;color:#6c63ff!important;background:#6c63ff15!important}
.fw-btn-primary{background:#6c63ff!important;color:#fff!important;border-color:#6c63ff!important}
.fw-input-row{background:#0d0f14!important;border-color:#2a3040!important}
.fw-input{background:#1e2330!important;border-color:#2a3040!important;color:#e8eaf0!important}
@media(max-width:768px){.fc-dsb{display:none}}
`;
  document.head.appendChild(s);
}

const TYPES={
  optin:{icon:'\uD83D\uDCE7',label:'Opt-in Seite',cat:'pages'},vsl:{icon:'\uD83C\uDFAC',label:'VSL Seite',cat:'pages'},
  salespage:{icon:'\uD83D\uDE80',label:'Salespage',cat:'pages'},thankyou:{icon:'\uD83C\uDF89',label:'Danke-Seite',cat:'pages'},
  downsell:{icon:'\u2198\uFE0F',label:'Downsell',cat:'pages'},webinar:{icon:'\uD83D\uDCFA',label:'Webinar',cat:'media'},
  course:{icon:'\uD83C\uDF93',label:'Videokurs',cat:'media'},email_sequence:{icon:'\u2709\uFE0F',label:'E-Mail Sequenz',cat:'auto'},
  push:{icon:'\uD83D\uDD14',label:'Push',cat:'auto'},wait:{icon:'\u23F1\uFE0F',label:'Warten',cat:'auto'},
  condition:{icon:'\uD83D\uDD00',label:'Bedingung',cat:'auto'},checkout:{icon:'\uD83D\uDCB3',label:'Checkout',cat:'pay'},
  upsell:{icon:'\uD83D\uDCE6',label:'Upsell',cat:'pay'},phone_call:{icon:'\uD83D\uDCDE',label:'KI-Anruf',cat:'phone'},
  call_booking:{icon:'\uD83D\uDCC5',label:'Call-Buchung',cat:'phone'},sms:{icon:'\uD83D\uDCF1',label:'SMS',cat:'phone'},
  note:{icon:'\uD83D\uDCDD',label:'Notiz',cat:'extra'},tag:{icon:'\uD83C\uDFF7\uFE0F',label:'Tag',cat:'extra'},
};
const CATS=[{key:'pages',label:'SEITEN'},{key:'media',label:'MEDIA'},{key:'auto',label:'AUTOMATION'},{key:'pay',label:'ZAHLUNG'},{key:'phone',label:'TELEFONIE'},{key:'extra',label:'EXTRAS'}];

// Inject on any funnel page
injectCSS();

// Sidebar for canvas
const mo=new MutationObserver(()=>{
  const ed=document.getElementById('funnel-editor');
  if(!ed||ed.dataset.dark)return;
  ed.dataset.dark='1';
  const toolbar=document.getElementById('funnel-toolbar');
  const canvasWrap=document.getElementById('canvas-wrap');
  if(!toolbar||!canvasWrap)return;

  // Hide default + Node button (sidebar replaces it)
  const addBtn=document.getElementById('btn-add-step');
  if(addBtn)addBtn.style.display='none';

  if(!document.getElementById('fc-dark-sb')){
    const sb=document.createElement('div');sb.id='fc-dark-sb';sb.className='fc-dsb';
    sb.innerHTML=CATS.map(c=>{
      const items=Object.entries(TYPES).filter(([,v])=>v.cat===c.key);
      return `<div class="fc-dsb-cat">${c.label}</div>`+items.map(([k,v])=>`<div class="fc-dsb-item" draggable="true" data-type="${k}"><span class="fc-dsb-icon">${v.icon}</span>${v.label}</div>`).join('')+'<div class="fc-dsb-div"></div>';
    }).join('')+`<div class="fc-dsb-cat">KI</div><div class="fc-dsb-item fc-dsb-ki" onclick="Router.navigate('/admin/funnels/wizard')"><span class="fc-dsb-icon">\u2728</span>KI-Funnel</div>`;

    const mainWrap=document.createElement('div');
    mainWrap.style.cssText='display:flex;flex:1;overflow:hidden';
    canvasWrap.parentNode.insertBefore(mainWrap,canvasWrap);
    mainWrap.appendChild(sb);mainWrap.appendChild(canvasWrap);
    const ms=document.getElementById('mobile-steps');
    if(ms)mainWrap.appendChild(ms);

    sb.querySelectorAll('[draggable]').forEach(el=>{
      el.addEventListener('dragstart',e=>e.dataTransfer.setData('node-type',el.dataset.type));
    });
    canvasWrap.addEventListener('dragover',e=>e.preventDefault());
    canvasWrap.addEventListener('drop',async e=>{
      e.preventDefault();const type=e.dataTransfer.getData('node-type');if(!type)return;
      const fid=location.pathname.match(/\/admin\/funnels\/(\d+)/)?.[1];if(!fid)return;
      const rect=canvasWrap.getBoundingClientRect();
      try{
        const res=await API.post('/admin/funnels/'+fid+'/steps',{title:(TYPES[type]?.label||type),step_type:type,canvas_x:Math.round((e.clientX-rect.left)/20)*20,canvas_y:Math.round((e.clientY-rect.top)/20)*20});
        if(res?.id||res?.data?.id){Toast.success('Node hinzugef\u00fcgt');Router.navigate('/admin/funnels/'+fid);}
      }catch(err){Toast.error('Fehler');}
    });
  }

  // Grid bg + hint
  canvasWrap.classList.add('fc-grid');
  if(!canvasWrap.querySelector('.fc-dark-hint')){
    const h=document.createElement('div');h.className='fc-dark-hint';
    h.textContent='\uD83D\uDCA1 Sidebar-Elemente auf Canvas ziehen \u00b7 Klick = bearbeiten \u00b7 Scrollrad = Zoom';
    canvasWrap.appendChild(h);
  }
});
mo.observe(document.body,{childList:true,subtree:true});
})();
