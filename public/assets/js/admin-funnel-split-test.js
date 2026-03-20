/**
 * admin-funnel-split-test.js v1.0
 * A/B Split-Test Nodes: Dual-Ports (A/B), Panel mit Traffic-Slider, Live-Ergebnisse, Winner-Auswahl.
 */
(function(){

function dk(){return window.State?.darkMode||document.body.classList.contains('dark');}
function funnelId(){const m=location.hash?.match(/\/admin\/funnels\/(\d+)/);return m?m[1]:null;}

// ─── CSS ─────────────────────────────────────────────────────────────────────
(function injectCSS(){
  if(document.getElementById('fst-css'))return;
  const s=document.createElement('style');s.id='fst-css';
  s.textContent=`
.fst-body{display:flex;align-items:center;justify-content:space-between;padding:5px 12px 9px;gap:6px}
.fst-badge{font-size:9px;font-weight:800;padding:3px 7px;border-radius:5px;letter-spacing:.5px;flex-shrink:0}
.fst-badge-a{background:#3b82f620;color:#3b82f6;border:1px solid #3b82f650}
.fst-badge-b{background:#f59e0b20;color:#f59e0b;border:1px solid #f59e0b50}
.fst-pct{font-size:10px;font-weight:600;opacity:.7}
.fst-vs{font-size:9px;opacity:.3;font-weight:500}
.fst-port{position:absolute;right:-9px;width:18px;height:18px;border-radius:50%;border:2px solid;cursor:crosshair;z-index:7;display:flex;align-items:center;justify-content:center;font-size:8px;font-weight:800;opacity:0;transition:opacity .15s,transform .15s;pointer-events:auto}
.fst-port-a{top:28%;transform:translateY(-50%) scale(.85);background:#3b82f6;border-color:#1b1e2c;color:#fff}
.fst-port-b{top:72%;transform:translateY(-50%) scale(.85);background:#f59e0b;border-color:#1b1e2c;color:#fff}
.fc2-node:hover .fst-port{opacity:1;transform:translateY(-50%) scale(1)!important}
.fst-port:hover{opacity:1!important;transform:translateY(-50%) scale(1.25)!important;box-shadow:0 0 0 4px currentColor20}
.fst-winner-badge{position:absolute;top:-10px;left:50%;transform:translateX(-50%);font-size:8px;font-weight:800;padding:2px 8px;border-radius:6px;white-space:nowrap;pointer-events:none;z-index:8}
.fst-bar-wrap{height:5px;border-radius:3px;background:rgba(255,255,255,.08);overflow:hidden;flex:1}
.fst-bar{height:5px;border-radius:3px;transition:width .5s}
.fst-row{display:flex;align-items:center;gap:8px;font-size:11px}
.fst-slider{width:100%;accent-color:#6c63ff;cursor:pointer}
`;
  document.head.appendChild(s);
})();

// ─── MutationObserver: Split-Test Nodes nach renderNodes patchen ──────────────
const obs=new MutationObserver(()=>{
  document.querySelectorAll('[data-stype="split_test"]:not([data-fst-patched])').forEach(node=>{
    node.dataset.fstPatched='1';
    enhanceNode(node);
  });
});
obs.observe(document.body,{childList:true,subtree:true});

function enhanceNode(node){
  // Standard .fc2-port verstecken — A/B Ports übernehmen
  const std=node.querySelector('.fc2-port');
  if(std){std.style.display='none';}

  // Body umbauen: A | pct vs pct | B
  const nn=node.querySelector('.fc2-nn');
  if(nn){
    const pA=parseInt(node.dataset.pctA||'50'),pB=100-pA;
    nn.outerHTML=`<div class="fst-body">
      <span class="fst-badge fst-badge-a">A</span>
      <span class="fst-pct">${pA}%</span>
      <span class="fst-vs">vs</span>
      <span class="fst-pct">${pB}%</span>
      <span class="fst-badge fst-badge-b">B</span>
    </div>`;
  }

  // Winner-Badge
  const winner=node.dataset.winner;
  if(winner&&winner!=='none'){
    const wb=document.createElement('div');
    wb.className='fst-winner-badge';
    wb.style.cssText=`background:${winner==='a'?'#3b82f6':'#f59e0b'};color:#fff`;
    wb.textContent=`Gewinner: ${winner.toUpperCase()}`;
    node.appendChild(wb);
  }

  // Port A (oben rechts)
  const portA=document.createElement('div');
  portA.className='fst-port fst-port-a';portA.title='Variante A verbinden';portA.textContent='A';
  node.appendChild(portA);

  // Port B (unten rechts)
  const portB=document.createElement('div');
  portB.className='fst-port fst-port-b';portB.title='Variante B verbinden';portB.textContent='B';
  node.appendChild(portB);

  // Wire-Events über node._startWire vom Canvas
  portA.addEventListener('mousedown',e=>{e.stopPropagation();node._startWire&&node._startWire(e,'a');});
  portB.addEventListener('mousedown',e=>{e.stopPropagation();node._startWire&&node._startWire(e,'b');});
}

// ─── Click-Intercept (Capture) — öffnet Split-Test Panel statt Normal-Panel ──
document.addEventListener('click',e=>{
  if(e.target.classList.contains('fst-port'))return;
  const node=e.target.closest('[data-stype="split_test"]');
  if(!node)return;
  e.stopImmediatePropagation();
  openSplitPanel(parseInt(node.dataset.sid),node);
},true);

// ─── Panel öffnen ─────────────────────────────────────────────────────────────
async function openSplitPanel(stepId,node){
  const panel=document.getElementById('fc2-panel');if(!panel)return;
  const fid=funnelId();if(!fid)return;
  const dm=dk();
  const c=dm
    ?{s1:'#222636',s2:'#2a2f45',bd:'#3a4060',tx:'#e8eaf0',tx2:'#c0c6d4',mu:'#8a9ab8',bg:'#1b1e2c',acc:'#6c63ff'}
    :{s1:'#fff',s2:'#f8fafc',bd:'#e2e8f0',tx:'#1e293b',tx2:'#475569',mu:'#94a3b8',bg:'#f1f5f9',acc:'#6366f1'};

  panel.innerHTML=`<h3>\u26A1 A/B Split-Test <button class="close" id="fst-pc">&times;</button></h3>
    <div class="fc2-pf" id="fst-body"><div style="text-align:center;padding:20px;color:${c.mu};font-size:12px">Lade...</div></div>`;
  panel.classList.add('open');
  panel.querySelector('#fst-pc').onclick=()=>panel.classList.remove('open');

  let cfg={variant_a_title:'Variante A',variant_b_title:'Variante B',traffic_split_a:50,status:'running',winner:'none'};
  let results={a:{views:0,conversions:0},b:{views:0,conversions:0}};
  try{
    const r=await API.get(`/admin/funnels/${fid}/split-tests/${stepId}`);
    if(r?.config)cfg={...cfg,...(r.config||r.data?.config||{})};
    if(r?.results)results=r.results;
    else if(r?.data?.results)results=r.data.results;
  }catch(_){}

  renderPanel(panel,fid,stepId,node,cfg,results,c);
}

function renderPanel(panel,fid,stepId,node,cfg,results,c){
  const pA=cfg.traffic_split_a||50,pB=100-pA;
  const maxV=Math.max(results.a.views,results.b.views,1);
  const cvA=results.a.views>0?Math.round(results.a.conversions/results.a.views*100):0;
  const cvB=results.b.views>0?Math.round(results.b.conversions/results.b.views*100):0;
  const running=cfg.status==='running';
  const winner=cfg.winner||'none';

  const body=panel.querySelector('#fst-body');if(!body)return;
  body.innerHTML=`
    <div style="display:flex;gap:6px;flex-wrap:wrap">
      <span style="padding:3px 10px;border-radius:6px;font-size:10px;font-weight:700;background:${running?'#10b98120':'#f59e0b20'};color:${running?'#10b981':'#f59e0b'};border:1px solid ${running?'#10b98140':'#f59e0b40'}">${running?'Läuft':'Beendet'}</span>
      ${winner!=='none'?`<span style="padding:3px 10px;border-radius:6px;font-size:10px;font-weight:700;background:${winner==='a'?'#3b82f620':'#f59e0b20'};color:${winner==='a'?'#3b82f6':'#f59e0b'};border:1px solid ${winner==='a'?'#3b82f640':'#f59e0b40'}">Gewinner: ${winner.toUpperCase()}</span>`:''}
    </div>
    <div><label>Variante A — Name</label><input id="fst-va" value="${H.esc(cfg.variant_a_title)}" style="border-left:3px solid #3b82f6" /></div>
    <div><label>Variante B — Name</label><input id="fst-vb" value="${H.esc(cfg.variant_b_title)}" style="border-left:3px solid #f59e0b" /></div>
    <div>
      <label>Traffic-Split &nbsp;<span style="font-weight:400">A: <b id="fst-pa">${pA}</b>% / B: <b id="fst-pb">${pB}</b>%</span></label>
      <input class="fst-slider" type="range" id="fst-sl" min="10" max="90" step="5" value="${pA}" />
      <div style="display:flex;justify-content:space-between;font-size:9px;color:${c.mu};margin-top:2px"><span>10%</span><span>50/50</span><span>90%</span></div>
    </div>
    <div style="background:${c.bg};border-radius:10px;padding:12px;display:flex;flex-direction:column;gap:10px">
      <div style="font-size:10px;font-weight:700;color:${c.mu};text-transform:uppercase;letter-spacing:.5px">Live-Ergebnisse</div>
      <div class="fst-row">
        <span class="fst-badge fst-badge-a" style="font-size:8px">A</span>
        <div class="fst-bar-wrap"><div class="fst-bar" style="width:${Math.round(results.a.views/maxV*100)}%;background:#3b82f6"></div></div>
        <span style="color:${c.tx2};min-width:26px;font-size:11px">${results.a.views}</span>
        <span style="color:#10b981;font-weight:700;min-width:32px;font-size:11px">${cvA}%</span>
      </div>
      <div class="fst-row">
        <span class="fst-badge fst-badge-b" style="font-size:8px">B</span>
        <div class="fst-bar-wrap"><div class="fst-bar" style="width:${Math.round(results.b.views/maxV*100)}%;background:#f59e0b"></div></div>
        <span style="color:${c.tx2};min-width:26px;font-size:11px">${results.b.views}</span>
        <span style="color:#10b981;font-weight:700;min-width:32px;font-size:11px">${cvB}%</span>
      </div>
      <div style="font-size:9px;color:${c.mu};text-align:center">Besucher · Conversion</div>
    </div>
    <button class="btn-s btn-p" id="fst-save">Speichern</button>
    ${running?`<div style="display:flex;gap:6px">
      <button class="btn-s" id="fst-wa" style="flex:1;background:#3b82f615;color:#3b82f6;border:1px solid #3b82f640;font-size:11px">A gewinnt \uD83C\uDFC6</button>
      <button class="btn-s" id="fst-wb" style="flex:1;background:#f59e0b15;color:#f59e0b;border:1px solid #f59e0b40;font-size:11px">B gewinnt \uD83C\uDFC6</button>
    </div>`:''}
    <button class="btn-s btn-d" id="fst-del" style="margin-top:2px">&#128465; Step löschen</button>`;

  // Slider live
  const sl=body.querySelector('#fst-sl');
  sl?.addEventListener('input',()=>{const v=+sl.value;body.querySelector('#fst-pa').textContent=v;body.querySelector('#fst-pb').textContent=100-v;});

  // Speichern
  body.querySelector('#fst-save').onclick=async()=>{
    const pct=parseInt(sl.value);
    await API.post(`/admin/funnels/${fid}/split-tests/${stepId}`,{
      variant_a_title:body.querySelector('#fst-va').value.trim()||'Variante A',
      variant_b_title:body.querySelector('#fst-vb').value.trim()||'Variante B',
      traffic_split_a:pct,
    });
    if(node){node.dataset.pctA=pct;node.dataset.fstPatched='';enhanceNode(node);}
    Toast.success('Split-Test gespeichert.');
  };

  // Winner
  body.querySelector('#fst-wa')?.addEventListener('click',async()=>{
    await API.post(`/admin/funnels/${fid}/split-tests/${stepId}/winner`,{winner:'a'});
    if(node){node.dataset.winner='a';node.dataset.fstPatched='';enhanceNode(node);}
    Toast.success('Variante A als Gewinner gesetzt!');panel.classList.remove('open');
  });
  body.querySelector('#fst-wb')?.addEventListener('click',async()=>{
    await API.post(`/admin/funnels/${fid}/split-tests/${stepId}/winner`,{winner:'b'});
    if(node){node.dataset.winner='b';node.dataset.fstPatched='';enhanceNode(node);}
    Toast.success('Variante B als Gewinner gesetzt!');panel.classList.remove('open');
  });

  // Step löschen
  body.querySelector('#fst-del').onclick=async()=>{
    await API.del(`/admin/funnels/${fid}/steps/${stepId}`);
    panel.classList.remove('open');Toast.success('Gelöscht.');
    // Canvas re-render via step-stats Trigger nicht möglich von hier — Router reload
    setTimeout(()=>Router.navigate(location.hash.replace('#','')||'/admin/funnels/'+fid),200);
  };
}
})();
