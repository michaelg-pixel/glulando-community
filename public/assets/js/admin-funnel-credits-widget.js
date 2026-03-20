/**
 * admin-funnel-credits-widget.js v2.0
 * v2.0: KEINE Sidebar-Labels mehr. Alle Elemente gratis.
 * Credits nur fuer Traffic (Besucher auf aktiven Funnels).
 * Balance-Pill bleibt in Toolbar. 402-Handling bleibt.
 */
(function(){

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
  el.textContent = balance.toLocaleString('de-DE');
  const pill = document.getElementById('fc2-credits');
  if(!pill) return;
  if(balance <= 5){
    pill.style.background = 'linear-gradient(135deg,#ef444415,#f5920b15)';
    pill.style.borderColor = '#ef444440';
    pill.style.color = '#ef4444';
    pill.classList.add('low');
  } else {
    pill.style.background = 'linear-gradient(135deg,#6366f115,#a855f715)';
    pill.style.borderColor = '#6366f130';
    pill.style.color = '#a78bfa';
    pill.classList.remove('low');
  }
}

// ─── 2) API-Response abfangen fuer Balance-Updates + 402 ─────────────────────
const origFetch = window.fetch;
if(origFetch && !window._fcrPatched){
  window._fcrPatched = true;
  window.fetch = async function(...args){
    const resp = await origFetch.apply(this, args);
    const url = typeof args[0] === 'string' ? args[0] : args[0]?.url || '';

    if(resp.status === 402 && url.includes('/funnels/')){
      try{
        const clone = resp.clone();
        const body = await clone.json();
        const msg = body?.error || body?.message || 'Nicht genug Credits.';
        setTimeout(() => Toast.error(msg + ' Credits aufladen unter Einstellungen > Credits.'), 100);
      }catch(e){}
    }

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

// ─── Observer ────────────────────────────────────────────────────────────────
function getFunnelId(){
  const url = (location.hash||'')+' '+(location.pathname||'');
  const m = url.match(/\/admin\/funnels\/(\d+)/);
  return m ? m[1] : null;
}

const obs = new MutationObserver(() => {
  if(document.getElementById('fc2')) addBalancePill();
});
obs.observe(document.body, { childList:true, subtree:true });

// ─── CSS ─────────────────────────────────────────────────────────────────────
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
