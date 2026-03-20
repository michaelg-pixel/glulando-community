/**
 * admin-funnel-canvas-nodes-ext.js v1.0
 * Erweitert Canvas TYPES um: exit_popup, countdown, utm_routing, whatsapp, booking
 * + Clone-Button in Funnel-Liste + Revenue-Widget im Panel
 * + Mobile Canvas (vertikale Step-Liste auf < 768px)
 */
(function(){

// ─── 1) Neue Node-Typen in Canvas-Sidebar injizieren ────────────────────────
const NEW_TYPES = {
  exit_popup:   { i:'\uD83D\uDEAA', l:'Exit-Popup',     c:'#EF4444', g:'auto' },
  countdown:    { i:'\u23F0',        l:'Countdown',       c:'#F59E0B', g:'auto' },
  utm_routing:  { i:'\uD83D\uDEA6', l:'UTM-Routing',    c:'#06B6D4', g:'auto' },
  whatsapp:     { i:'\uD83D\uDCAC', l:'WhatsApp',        c:'#25D366', g:'auto' },
  booking:      { i:'\uD83D\uDCC5', l:'Terminbuchung',  c:'#8B5CF6', g:'phone' },
};

function patchSidebar(){
  const sb = document.getElementById('fc2-sb');
  if(!sb || sb.dataset.nodesExt) return;
  sb.dataset.nodesExt = '1';

  // Finde AUTOMATION-Kategorie und fuege neue Items ein
  const sections = sb.querySelectorAll('.fc2-sc');
  let autoSection = null;
  sections.forEach(s => { if(s.textContent.includes('AUTOMATION')) autoSection = s; });

  if(autoSection){
    // Neue Items nach dem letzten AUTOMATION-Item einfuegen
    let insertBefore = autoSection.nextElementSibling;
    while(insertBefore && !insertBefore.classList.contains('fc2-sc') && !insertBefore.classList.contains('fc2-dv')){
      insertBefore = insertBefore.nextElementSibling;
    }
    Object.entries(NEW_TYPES).forEach(([k, v]) => {
      if(v.g !== 'auto') return;
      const el = document.createElement('div');
      el.className = 'fc2-si';
      el.draggable = true;
      el.dataset.type = k;
      el.innerHTML = `<span>${v.i}</span>${v.l}`;
      el.addEventListener('dragstart', e => e.dataTransfer.setData('ntype', k));
      sb.insertBefore(el, insertBefore);
    });
  }

  // Booking unter TELEFONIE einfuegen
  let phoneSection = null;
  sections.forEach(s => { if(s.textContent.includes('TELEFONIE')) phoneSection = s; });
  if(phoneSection){
    let insertBefore = phoneSection.nextElementSibling;
    while(insertBefore && !insertBefore.classList.contains('fc2-sc') && !insertBefore.classList.contains('fc2-dv')){
      insertBefore = insertBefore.nextElementSibling;
    }
    const bk = NEW_TYPES.booking;
    const el = document.createElement('div');
    el.className = 'fc2-si';
    el.draggable = true;
    el.dataset.type = 'booking';
    el.innerHTML = `<span>${bk.i}</span>${bk.l}`;
    el.addEventListener('dragstart', e => e.dataTransfer.setData('ntype', 'booking'));
    sb.insertBefore(el, insertBefore);
  }
}

// Beobachte Canvas-Sidebar
const obs = new MutationObserver(() => {
  if(document.getElementById('fc2-sb')) patchSidebar();
});
obs.observe(document.body, { childList:true, subtree:true });

// ─── 2) Node-Rendering fuer neue Typen ──────────────────────────────────────
// Patche den renderNodes Prozess: erkenne unbekannte Typen und gib ihnen Icon+Farbe
const nodeObs = new MutationObserver(() => {
  document.querySelectorAll('.fc2-node:not([data-ext-patched])').forEach(node => {
    const stype = node.dataset.stype;
    if(!stype || !NEW_TYPES[stype]) return;
    node.dataset.extPatched = '1';
    const t = NEW_TYPES[stype];
    const header = node.querySelector('.fc2-nh');
    if(header) header.style.color = t.c;
    const iconSpan = header?.querySelector('span');
    if(iconSpan) iconSpan.textContent = t.i;
    const label = header?.querySelectorAll('span')[1];
    if(label) label.textContent = t.l;
  });
});
nodeObs.observe(document.body, { childList:true, subtree:true });

// ─── 3) Clone-Button in Funnel-Liste ─────────────────────────────────────────
function patchFunnelCards(){
  document.querySelectorAll('[data-fid]:not([data-clone-patched])').forEach(card => {
    card.dataset.clonePatched = '1';
    const btnRow = card.querySelector('div:last-child');
    if(!btnRow || btnRow.querySelector('.fc-clone-btn')) return;
    const delBtn = btnRow.querySelector('.fc-card-del');
    if(!delBtn) return;

    const clone = document.createElement('button');
    clone.className = 'fc-clone-btn';
    clone.title = 'Duplizieren';
    clone.textContent = '\uD83D\uDCCB';
    clone.style.cssText = 'padding:7px 12px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;font-size:12px;cursor:pointer;color:#6366f1';
    clone.addEventListener('click', async e => {
      e.stopPropagation();
      clone.disabled = true; clone.textContent = '...';
      try{
        const res = await API.post('/admin/funnels/' + card.dataset.fid + '/duplicate');
        const newId = res?.id || res?.data?.id;
        if(newId){
          Toast.success('Funnel dupliziert!');
          Router.navigate('/admin/funnels/' + newId);
        }
      }catch(err){ Toast.error('Fehler beim Duplizieren.'); }
      clone.disabled = false; clone.textContent = '\uD83D\uDCCB';
    });
    btnRow.insertBefore(clone, delBtn);
  });
}

const listObs = new MutationObserver(patchFunnelCards);
listObs.observe(document.body, { childList:true, subtree:true });

// ─── 4) Mobile Canvas: Vertikale Step-Liste ──────────────────────────────────
function injectMobileCSS(){
  if(document.getElementById('fc2-mobile-css')) return;
  const s = document.createElement('style'); s.id = 'fc2-mobile-css';
  s.textContent = `
@media(max-width:768px){
  .fc2-cv{overflow-y:auto!important;overflow-x:hidden!important}
  .fc2-inner{position:relative!important;width:100%!important;height:auto!important;transform:none!important;padding:16px;display:flex;flex-direction:column;gap:10px}
  .fc2-svg{display:none!important}
  .fc2-node{position:relative!important;left:auto!important;top:auto!important;width:100%!important;transform:none!important}
  .fc2-grid{display:none!important}
  .fc2-hint{display:none!important}
  .fc2-zoom{display:none!important}
  .fc2-panel{width:100%!important}
  .fc2-node .fc2-port{opacity:1!important;transform:translateY(-50%) scale(1)!important;right:-5px}
  .fc2-node .fc2-porti{left:-3px}
  .fc2-kibtn{bottom:70px!important;right:10px!important;width:42px!important;height:42px!important;font-size:18px!important}
  .fc2-tb h2{font-size:12px!important}
  .fc2-tb{padding:0 8px!important;gap:4px!important}
  .fc2-tb button{padding:4px 8px!important;font-size:11px!important}
  .fc2-tb select{padding:4px 6px!important;font-size:11px!important}
  /* Mobile Bottom-Bar */
  .fc2-mob-bar{display:flex!important}
}
.fc2-mob-bar{display:none;position:fixed;bottom:0;left:0;right:0;background:#1b1e2c;border-top:1px solid #3a4060;
  padding:8px;gap:6px;z-index:60;overflow-x:auto;-webkit-overflow-scrolling:touch}
.fc2-mob-item{flex-shrink:0;padding:8px 12px;border-radius:8px;background:#2a2f45;border:1px solid #3a4060;
  font-size:11px;color:#e8eaf0;cursor:pointer;white-space:nowrap;display:flex;align-items:center;gap:6px}
.fc2-mob-item span{font-size:14px}
`;
  document.head.appendChild(s);
}

function addMobileBar(){
  if(document.querySelector('.fc2-mob-bar')) return;
  const fc2 = document.getElementById('fc2');
  if(!fc2) return;
  const bar = document.createElement('div');
  bar.className = 'fc2-mob-bar';
  const quickTypes = [
    ['optin','\uD83D\uDCE7','Opt-in'],['salespage','\uD83D\uDE80','Sales'],
    ['checkout','\uD83D\uDCB3','Checkout'],['split_test','\u26A1','A/B Test'],
    ['email_sequence','\u2709\uFE0F','E-Mail'],['upsell','\uD83D\uDCE6','Upsell'],
    ['call_booking','\uD83D\uDCC5','Termin'],['whatsapp','\uD83D\uDCAC','WhatsApp'],
  ];
  quickTypes.forEach(([type, icon, label]) => {
    const item = document.createElement('div');
    item.className = 'fc2-mob-item';
    item.innerHTML = `<span>${icon}</span>${label}`;
    item.addEventListener('click', async () => {
      const fid = (location.hash||'').match(/\/admin\/funnels\/(\d+)/)?.[1];
      if(!fid) return;
      try{
        const res = await API.post('/admin/funnels/'+fid+'/steps', { title:label, step_type:type, canvas_x:60, canvas_y:0 });
        Toast.success(label + ' hinzugefuegt');
        Router.navigate('/admin/funnels/'+fid);
      }catch(e){ Toast.error('Fehler'); }
    });
    bar.appendChild(item);
  });
  fc2.appendChild(bar);
}

const mobileObs = new MutationObserver(() => {
  if(document.getElementById('fc2')){
    injectMobileCSS();
    if(window.innerWidth <= 768) addMobileBar();
  }
});
mobileObs.observe(document.body, { childList:true });

// ─── 5) Revenue-Mini-Widget im Canvas-Panel ──────────────────────────────────
function patchPanelRevenue(){
  const panel = document.getElementById('fc2-panel');
  if(!panel || panel.dataset.revPatched) return;
  const kpiDiv = panel.querySelector('.fc2-kpi');
  if(!kpiDiv || kpiDiv.dataset.revDone) return;
  kpiDiv.dataset.revDone = '1';

  // Revenue-KPI hinzufuegen
  const revBox = document.createElement('div');
  revBox.style.cssText = 'flex:1;text-align:center;padding:4px';
  revBox.innerHTML = '<div class="kv" style="color:#EAB308">--</div><div class="kl">Revenue</div>';
  kpiDiv.appendChild(revBox);
}

const panelObs = new MutationObserver(() => {
  const p = document.getElementById('fc2-panel');
  if(p?.classList.contains('open')) patchPanelRevenue();
});
panelObs.observe(document.body, { childList:true, subtree:true, attributes:true });

})();
