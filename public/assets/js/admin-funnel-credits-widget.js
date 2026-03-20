/**
 * admin-funnel-credits-widget.js v1.0
 * Credit-Anzeige im Funnel Canvas + Sidebar-Kosten-Labels + Error-Handling
 *
 * - Balance-Pill in der Toolbar (live aktualisiert)
 * - Kosten-Badge (2 Cr) an bezahlten Sidebar-Items
 * - "Kostenlos"-Label an freien Items
 * - Toast bei 402 (nicht genug Credits)
 * - Balance-Update nach jeder Step-Aktion
 */
(function(){

const PAID_TYPES = ['optin','vsl','salespage','thankyou','downsell','checkout','upsell'];
const COST_PER_PAGE = 2;
let currentBalance = null;

// ─── 1) Balance-Pill in Toolbar ──────────────────────────────────────────────
function addBalancePill(){
  const tb = document.querySelector('.fc2-tb');
  if(!tb || tb.querySelector('#fc2-credits')) return;

  const pill = document.createElement('div');
  pill.id = 'fc2-credits';
  pill.style.cssText = 'display:flex;align-items:center;gap:5px;padding:4px 10px;border-radius:8px;'
    + 'background:linear-gradient(135deg,#6366f115,#a855f715);border:1px solid #6366f130;'
    + 'font-size:11px;font-weight:600;color:#a78bfa;cursor:default;white-space:nowrap;margin-left:auto;margin-right:4px';
  pill.innerHTML = '<span style="font-size:13px">&#9733;</span><span id="fc2-cr-val">--</span><span style="opacity:.6">Credits</span>';
  // Vor dem Status-Dropdown einfuegen
  const status = tb.querySelector('select');
  if(status) tb.insertBefore(pill, status);
  else tb.appendChild(pill);

  loadBalance();
}

async function loadBalance(){
  const fid = getFunnelId();
  if(!fid) return;
  try{
    const res = await API.get('/admin/funnels/'+fid+'/credit-preview');
    const data = res?.data || res || {};
    currentBalance = data.balance ?? null;
    updatePill(currentBalance);
  }catch(e){}
}

function updatePill(balance){
  const el = document.getElementById('fc2-cr-val');
  if(!el) return;
  if(balance === null || balance === undefined){ el.textContent = '--'; return; }
  el.textContent = balance;
  const pill = document.getElementById('fc2-credits');
  if(!pill) return;
  if(balance <= 5){
    pill.style.background = 'linear-gradient(135deg,#ef444415,#f5920b15)';
    pill.style.borderColor = '#ef444440';
    pill.style.color = '#ef4444';
  } else {
    pill.style.background = 'linear-gradient(135deg,#6366f115,#a855f715)';
    pill.style.borderColor = '#6366f130';
    pill.style.color = '#a78bfa';
  }
}

// ─── 2) Kosten-Labels an Sidebar-Items ───────────────────────────────────────
function patchSidebarCosts(){
  const sb = document.getElementById('fc2-sb');
  if(!sb || sb.dataset.costLabels) return;
  sb.dataset.costLabels = '1';

  sb.querySelectorAll('.fc2-si[data-type]').forEach(item => {
    const type = item.dataset.type;
    if(!type) return;
    // Bestehende Labels nicht doppelt
    if(item.querySelector('.fc2-cost-tag')) return;

    const tag = document.createElement('span');
    tag.className = 'fc2-cost-tag';
    if(PAID_TYPES.includes(type)){
      tag.textContent = COST_PER_PAGE + ' Cr';
      tag.style.cssText = 'margin-left:auto;font-size:9px;padding:1px 6px;border-radius:4px;'
        + 'background:#f59e0b15;color:#f59e0b;font-weight:700;border:1px solid #f59e0b30;flex-shrink:0';
    } else {
      tag.textContent = 'Gratis';
      tag.style.cssText = 'margin-left:auto;font-size:9px;padding:1px 6px;border-radius:4px;'
        + 'background:#10b98110;color:#10b981;font-weight:600;border:1px solid #10b98125;flex-shrink:0';
    }
    item.appendChild(tag);
  });
}

// ─── 3) API-Response abfangen fuer Balance-Updates + 402 ─────────────────────
const origFetch = window.fetch;
if(origFetch && !window._fcrPatched){
  window._fcrPatched = true;
  window.fetch = async function(...args){
    const resp = await origFetch.apply(this, args);
    const url = typeof args[0] === 'string' ? args[0] : args[0]?.url || '';

    // 402 = nicht genug Credits
    if(resp.status === 402 && url.includes('/funnels/')){
      try{
        const clone = resp.clone();
        const body = await clone.json();
        const msg = body?.error || body?.message || 'Nicht genug Credits.';
        setTimeout(() => {
          Toast.error(msg + ' Credits aufladen unter Einstellungen > Credits.');
        }, 100);
      }catch(e){}
    }

    // Balance aus Response extrahieren
    if(resp.ok && url.includes('/funnels/')){
      try{
        const clone = resp.clone();
        const body = await clone.json();
        const bal = body?.credits_balance ?? body?.data?.credits_balance;
        if(bal !== undefined && bal !== null){
          currentBalance = bal;
          updatePill(bal);
        }
      }catch(e){}
    }

    return resp;
  };
}

// ─── 4) Publish-Button: Kosten-Hinweis ──────────────────────────────────────
function patchPublishButton(){
  const pub = document.getElementById('fc2-pub');
  if(!pub || pub.dataset.costHint) return;
  pub.dataset.costHint = '1';

  const origClick = pub.onclick;
  pub.onclick = async function(e){
    // Pruefen ob genug Credits
    if(currentBalance !== null && currentBalance < 1){
      e.preventDefault();
      Toast.error('Nicht genug Credits zum Aktivieren. Mindestens 1 Credit benoetigt.');
      return;
    }
    if(origClick) return origClick.call(this, e);
  };
}

// ─── 5) Drag-Drop: Warnung bei teurem Node ohne Credits ─────────────────────
document.addEventListener('dragstart', e => {
  const item = e.target.closest?.('.fc2-si[data-type]');
  if(!item) return;
  const type = item.dataset.type;
  if(PAID_TYPES.includes(type) && currentBalance !== null && currentBalance < COST_PER_PAGE){
    Toast.error(`Nicht genug Credits. "${type}" kostet ${COST_PER_PAGE} Credits.`);
  }
});

// ─── Observer: Canvas-Oeffnung erkennen ──────────────────────────────────────
function getFunnelId(){
  const url = (location.hash||'')+' '+(location.pathname||'');
  const m = url.match(/\/admin\/funnels\/(\d+)/);
  return m ? m[1] : null;
}

const obs = new MutationObserver(() => {
  if(document.getElementById('fc2')){
    addBalancePill();
    patchSidebarCosts();
    patchPublishButton();
  }
});
obs.observe(document.body, { childList:true, subtree:true });

// ─── CSS fuer niedrigen Balance-Zustand ──────────────────────────────────────
if(!document.getElementById('fc2-credits-css')){
  const s = document.createElement('style');
  s.id = 'fc2-credits-css';
  s.textContent = `
#fc2-credits{transition:all .3s}
@keyframes fc2-pulse{0%,100%{opacity:1}50%{opacity:.6}}
#fc2-credits.low{animation:fc2-pulse 2s infinite}
`;
  document.head.appendChild(s);
}

})();
