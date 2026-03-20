/**
 * admin-funnel-upsell-panel.js v1.0
 * Upsell-Node: dediziertes Panel mit Preis, Originalpreis, Button-Label, Bump-Offer.
 * Zeigt Preis-Badge direkt auf dem Node. Intercept via Capture-Listener.
 */
(function(){

// CSS
(function(){
  if(document.getElementById('fup-css'))return;
  const s=document.createElement('style');s.id='fup-css';
  s.textContent=`
.fup-price-badge{position:absolute;bottom:6px;right:10px;font-size:10px;font-weight:800;
  color:#EAB308;background:rgba(234,179,8,.12);border:1px solid rgba(234,179,8,.4);
  border-radius:6px;padding:2px 8px;pointer-events:none;z-index:7;letter-spacing:.3px}
.fup-bump-row{display:flex;align-items:center;justify-content:space-between;padding:8px 10px;
  background:rgba(234,179,8,.07);border:1px solid rgba(234,179,8,.25);border-radius:8px;font-size:11px}
.fup-toggle{position:relative;width:36px;height:20px;flex-shrink:0;cursor:pointer}
.fup-toggle input{opacity:0;width:0;height:0;position:absolute}
.fup-toggle-track{position:absolute;inset:0;border-radius:10px;background:#3a4060;transition:background .2s}
.fup-toggle input:checked + .fup-toggle-track{background:#EAB308}
.fup-toggle-thumb{position:absolute;top:2px;left:2px;width:16px;height:16px;border-radius:50%;background:#fff;transition:transform .2s;pointer-events:none}
.fup-toggle input:checked ~ .fup-toggle-thumb{transform:translateX(16px)}
`;
  document.head.appendChild(s);
})();

// Preisbadge auf Upsell-Nodes rendern
function patchUpsellNodes(){
  document.querySelectorAll('[data-stype="upsell"]:not([data-fup-patched])').forEach(node=>{
    node.dataset.fupPatched='1';
    const price=node.dataset.upsellPrice;
    if(price){
      let b=node.querySelector('.fup-price-badge');
      if(!b){b=document.createElement('div');b.className='fup-price-badge';node.appendChild(b);}
      b.textContent=parseFloat(price).toFixed(2).replace('.',',')+'&nbsp;EUR';
      b.innerHTML=parseFloat(price).toFixed(2).replace('.',',')+'&nbsp;\u20AC';
    }
  });
}

const obs=new MutationObserver(patchUpsellNodes);
obs.observe(document.body,{childList:true,subtree:true});

// Capture-Klick: Upsell-Panel öffnen
document.addEventListener('click',e=>{
  const node=e.target.closest('[data-stype="upsell"]');
  if(!node)return;
  if(e.target.classList.contains('fc2-port'))return;
  e.stopImmediatePropagation();
  openUpsellPanel(parseInt(node.dataset.sid),node);
},true);

async function openUpsellPanel(stepId,node){
  const panel=document.getElementById('fc2-panel');if(!panel)return;
  const fid=location.hash?.match(/\/admin\/funnels\/(\d+)/)?.[1];if(!fid)return;
  const dm=document.body.classList.contains('dark')||window.State?.darkMode;
  const c=dm
    ?{s1:'#222636',s2:'#2a2f45',bd:'#3a4060',tx:'#e8eaf0',tx2:'#c0c6d4',mu:'#8a9ab8',bg:'#1b1e2c',acc:'#6c63ff'}
    :{s1:'#fff',s2:'#f8fafc',bd:'#e2e8f0',tx:'#1e293b',tx2:'#475569',mu:'#94a3b8',bg:'#f1f5f9',acc:'#6366f1'};

  // Aktuellen Step laden
  let step={title:'Upsell',upsell_price:'',upsell_original_price:'',upsell_label:'Ja, ich will das Upgrade!',linked_page_id:null};
  try{
    const res=await API.get(`/admin/funnels/${fid}/steps/${stepId}`);
    if(res?.step||res?.data?.step)step={...step,...(res.step||res.data.step)};
    else if(res?.id)step={...step,...res};
  }catch(_){}

  const hasBump=!!(step.upsell_bump_price||step.upsell_bump_label);

  panel.innerHTML=`<h3>\uD83D\uDCE6 Upsell konfigurieren<button class="close" id="fup-close">&times;</button></h3>
    <div class="fc2-pf" id="fup-body">
      <div><label>Name des Steps</label><input id="fup-title" value="${H.esc(step.title||'Upsell')}" /></div>

      <div style="background:${c.bg};border-radius:10px;padding:12px;display:flex;flex-direction:column;gap:8px">
        <div style="font-size:10px;font-weight:700;color:#EAB308;text-transform:uppercase;letter-spacing:.5px">&#128176; Preise</div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
          <div>
            <label>Upsell-Preis (\u20AC)</label>
            <input id="fup-price" type="number" min="0" step="0.01" placeholder="97.00" value="${H.esc(step.upsell_price||'')}" style="border-left:3px solid #EAB308" />
          </div>
          <div>
            <label>Originalpreis (\u20AC)</label>
            <input id="fup-orig" type="number" min="0" step="0.01" placeholder="197.00" value="${H.esc(step.upsell_original_price||'')}" style="border-left:3px solid #6b7280" />
            <div style="font-size:9px;color:${c.mu};margin-top:2px">wird durchgestrichen</div>
          </div>
        </div>
      </div>

      <div>
        <label>Button-Text</label>
        <input id="fup-label" placeholder="Ja, ich will das Upgrade!" value="${H.esc(step.upsell_label||'Ja, ich will das Upgrade!')}" />
      </div>

      <div class="fup-bump-row">
        <div>
          <div style="font-weight:600;color:${c.tx}">Bump-Offer</div>
          <div style="font-size:10px;color:${c.mu}">Zusatzprodukt im Checkout</div>
        </div>
        <label class="fup-toggle">
          <input type="checkbox" id="fup-bump-tog" ${hasBump?'checked':''} />
          <div class="fup-toggle-track"></div>
          <div class="fup-toggle-thumb"></div>
        </label>
      </div>

      <div id="fup-bump-fields" style="display:${hasBump?'flex':'none'};flex-direction:column;gap:8px;padding:10px;background:${c.bg};border-radius:8px;border:1px solid rgba(234,179,8,.2)">
        <div><label>Bump-Preis (\u20AC)</label><input id="fup-bprice" type="number" min="0" step="0.01" placeholder="27.00" value="${H.esc(step.upsell_bump_price||'')}" /></div>
        <div><label>Bump-Bezeichnung</label><input id="fup-blabel" placeholder="Exklusiver Bonus dazu" value="${H.esc(step.upsell_bump_label||'')}" /></div>
      </div>

      ${step.linked_page_id?`<button class="btn-s btn-e" id="fup-page">\u270F\uFE0F Im Page Builder bearbeiten</button>`:''}
      <button class="btn-s btn-p" id="fup-save">Speichern</button>
      <button class="btn-s btn-d" id="fup-del">&#128465; Step l\u00f6schen</button>
    </div>`;

  panel.classList.add('open');
  panel.querySelector('#fup-close').onclick=()=>panel.classList.remove('open');
  panel.querySelector('#fup-page')?.addEventListener('click',()=>{
    document.getElementById('fc2')?.remove();document.body.style.overflow='';
    Router.navigate('/admin/page-builder/'+step.linked_page_id);
  });

  // Bump-Toggle
  panel.querySelector('#fup-bump-tog').onchange=function(){
    panel.querySelector('#fup-bump-fields').style.display=this.checked?'flex':'none';
  };

  // Speichern
  panel.querySelector('#fup-save').onclick=async()=>{
    const title=panel.querySelector('#fup-title').value.trim()||'Upsell';
    const price=panel.querySelector('#fup-price').value;
    const orig=panel.querySelector('#fup-orig').value;
    const label=panel.querySelector('#fup-label').value.trim();
    const bumpOn=panel.querySelector('#fup-bump-tog').checked;
    const bumpPrice=panel.querySelector('#fup-bprice').value;
    const bumpLabel=panel.querySelector('#fup-blabel').value.trim();
    await API.patch(`/admin/funnels/${fid}/steps/${stepId}`,{
      title,
      upsell_price:price||null,
      upsell_original_price:orig||null,
      upsell_label:label||null,
      upsell_bump_price:bumpOn?(bumpPrice||null):null,
      upsell_bump_label:bumpOn?(bumpLabel||null):null,
    });
    // Badge auf Node aktualisieren
    if(node){
      node.dataset.upsellPrice=price||'';
      node.dataset.fupPatched='';
      const nn=node.querySelector('.fc2-nn');
      if(nn&&title)nn.textContent=title;
      patchUpsellNodes();
    }
    panel.classList.remove('open');
    Toast.success('Upsell gespeichert.');
  };

  panel.querySelector('#fup-del').onclick=async()=>{
    await API.del(`/admin/funnels/${fid}/steps/${stepId}`);
    panel.classList.remove('open');
    Toast.success('Step gel\u00f6scht.');
    setTimeout(()=>Router.navigate(location.hash.replace('#','')||`/admin/funnels/${fid}`),150);
  };
}
})();
