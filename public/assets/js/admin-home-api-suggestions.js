/**
 * admin-home-api-suggestions.js v2.0
 * v2.0: + Applied-History-Sektion mit Rollback-Buttons
 *       BUGFIX F1: LOADED flag erst nach erfolgreichem Fetch setzen (sonst kein Retry)
 *       BUGFIX F2: briefing insertion vereinfacht (war unsaubere Reihenfolge)
 * v1.1: Removed invalid :contains() CSS selector
 * v1.0: Initial
 */
(function(){
'use strict';

var LOADED = false;
var PENDING_ID = 'api-suggestions-wrap';
var APPLIED_ID = 'api-suggestions-applied';

function isPage(){ return location.pathname === '/admin/home' || location.pathname === '/admin' || location.pathname === '/'; }
function esc(s){ try{ return H.esc(s||''); }catch(e){ var d=document.createElement('div'); d.textContent=s||''; return d.innerHTML; } }

setInterval(function(){
 if(!isPage()){ LOADED = false; return; }
 if(LOADED) return;
 var host = findHost();
 if(!host) return;
 loadAndRender(host);
}, 1200);

window.addEventListener('popstate', function(){
 LOADED = false;
 var p = document.getElementById(PENDING_ID); if(p) p.remove();
 var a = document.getElementById(APPLIED_ID); if(a) a.remove();
});

function findHost(){
 var briefing = document.querySelector('[data-briefing-list]')
             || document.querySelector('.agent-bubble-chat')
             || document.querySelector('#admin-home-chat');
 if(briefing && briefing.parentElement) return briefing.parentElement;
 var main = document.querySelector('.admin-home main')
         || document.querySelector('.admin-home .content')
         || document.querySelector('main');
 return main || null;
}

async function loadAndRender(host){
 // v2.0 BUGFIX F1: only set LOADED when fetch succeeds
 var ok = false;
 try {
  var pending = await API.get('/admin/api-suggestions');
  var applied = await API.get('/admin/api-suggestions/applied');
  ok = true;
  renderAll(host, (pending && pending.suggestions) || [], (applied && applied.applied) || []);
 } catch(e){
  // silent - retry next interval
 }
 if (ok) LOADED = true;
}

function renderAll(host, pending, applied){
 var oldP = document.getElementById(PENDING_ID); if(oldP) oldP.remove();
 var oldA = document.getElementById(APPLIED_ID); if(oldA) oldA.remove();

 if(pending.length === 0 && applied.length === 0) return;

 var anchor = findAnchor(host);
 // Pending goes directly after briefing (higher priority)
 if(pending.length > 0){
  var pw = buildWrapper(PENDING_ID);
  pending.slice(0, 3).forEach(function(s){ pw.appendChild(buildCard(s, 'pending')); });
  insertAfter(host, pw, anchor);
  anchor = pw; // next block goes after pending
 }
 if(applied.length > 0){
  var aw = buildWrapper(APPLIED_ID);
  aw.appendChild(buildAppliedHeader());
  applied.slice(0, 5).forEach(function(s){ aw.appendChild(buildCard(s, 'applied')); });
  insertAfter(host, aw, anchor);
 }
}

function findAnchor(host){
 return host.querySelector('[data-briefing-list]')
     || host.querySelector('.agent-bubble-chat')
     || host.querySelector('#admin-home-chat')
     || null;
}

function insertAfter(host, el, anchor){
 if(anchor && anchor.nextSibling){
  host.insertBefore(el, anchor.nextSibling);
 } else if(anchor){
  anchor.parentElement.appendChild(el);
 } else {
  host.appendChild(el);
 }
}

function buildWrapper(id){
 var w = document.createElement('div');
 w.id = id;
 w.style.cssText = 'margin:12px 0;display:flex;flex-direction:column;gap:10px';
 return w;
}

function buildAppliedHeader(){
 var h = document.createElement('div');
 h.style.cssText = 'font-size:11px;color:#94a3b8;font-weight:600;letter-spacing:.5px;text-transform:uppercase;padding:4px 2px;margin-top:4px';
 h.innerHTML = '✓ Aktive Optimierungen (letzte 14 Tage)';
 return h;
}

function buildCard(s, mode){
 var card = document.createElement('div');
 card.className = 'card';
 card.setAttribute('data-suggestion-id', s.id);
 card.setAttribute('data-card-mode', mode);

 if(mode === 'pending'){
  card.style.cssText = 'padding:14px;border-radius:14px;border:1px solid #c7d2fe;background:linear-gradient(135deg,#eef2ff,#f5f3ff);box-shadow:0 2px 8px rgba(99,102,241,.08)';
 } else {
  card.style.cssText = 'padding:10px 12px;border-radius:12px;border:1px solid #d1fae5;background:#f0fdf4;font-size:12px';
 }

 var savings = s.payload && s.payload.savings_pct ? (s.payload.savings_pct + '%') : '';
 var monthlyCalls = s.payload && s.payload.monthly_calls ? s.payload.monthly_calls : 0;

 if(mode === 'pending'){
  card.innerHTML = buildPendingInner(s, savings, monthlyCalls);
 } else {
  card.innerHTML = buildAppliedInner(s);
 }

 card.querySelectorAll('button[data-act]').forEach(function(b){
  b.onclick = function(){ handleAction(card, s.id, b.dataset.act, b); };
 });
 return card;
}

function buildPendingInner(s, savings, monthlyCalls){
 var qualityBadge = '';
 if(s.payload && s.payload.quality_current !== null && s.payload.quality_current !== undefined){
  var q = s.payload.quality_current;
  if(q < 0.4) qualityBadge = '<span style="padding:4px 8px;background:#fee2e2;color:#991b1b;border-radius:6px;font-weight:600">⚠ Qualitaet niedrig</span>';
  else if(q > 0.7) qualityBadge = '<span style="padding:4px 8px;background:#dcfce7;color:#166534;border-radius:6px">✓ Qualitaet ok</span>';
 }

 return '<div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">'+
   '<span style="font-size:20px">💡</span>'+
   '<strong style="color:#4338ca;font-size:14px;line-height:1.3">'+esc(s.title)+'</strong>'+
  '</div>'+
  '<div style="font-size:12px;color:#475569;line-height:1.5;margin-bottom:10px">'+esc(s.reason || '')+'</div>'+
  (s.payload ?
   '<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px;font-size:11px">'+
    '<span style="padding:4px 8px;background:rgba(255,255,255,.7);border-radius:6px;color:#64748b">📊 '+monthlyCalls+' Calls/Mon</span>'+
    (savings ? '<span style="padding:4px 8px;background:#dcfce7;color:#166534;border-radius:6px;font-weight:600">💰 -'+savings+'</span>' : '')+
    (s.confidence ? '<span style="padding:4px 8px;background:rgba(255,255,255,.7);border-radius:6px;color:#64748b">🎯 '+s.confidence+'%</span>' : '')+
    qualityBadge+
   '</div>' : '')+
  '<div style="display:flex;gap:6px;flex-wrap:wrap">'+
   (s.can_auto_apply
    ? '<button class="btn btn-sm" data-act="apply" style="background:linear-gradient(135deg,#8b5cf6,#6366f1);color:#fff;border:none;font-size:12px;padding:7px 12px;font-weight:600">🔄 Umstellen</button>'
    : '<button class="btn btn-sm" data-act="apply" disabled style="background:#e2e8f0;color:#94a3b8;border:none;font-size:12px;padding:7px 12px" title="Manuell in Einstellungen">🔄 Umstellen</button>')+
   '<button class="btn btn-sm btn-ghost" data-act="snooze" style="font-size:12px;padding:7px 10px;color:#64748b;border:1px solid #e2e8f0;background:#fff">😴 Spaeter</button>'+
   '<button class="btn btn-sm btn-ghost" data-act="dismiss" style="font-size:12px;padding:7px 10px;color:#ef4444;border:1px solid #fca5a5;background:#fff">🗑 Ablehnen</button>'+
  '</div>';
}

function buildAppliedInner(s){
 var actedDate = s.acted_at ? new Date(s.acted_at).toLocaleDateString('de-DE', {day:'2-digit',month:'2-digit'}) : '';
 var savings = s.estimated_savings_eur ? ('~' + parseFloat(s.estimated_savings_eur).toFixed(2).replace('.', ',') + '€/Mon') : '';
 return '<div style="display:flex;align-items:center;gap:8px">'+
   '<span style="font-size:14px">✅</span>'+
   '<div style="flex:1;min-width:0">'+
    '<div style="color:#15803d;font-weight:600;font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+esc(s.current_provider_name)+' → '+esc(s.suggested_provider_name)+'</div>'+
    '<div style="color:#16a34a;font-size:10px">'+esc(s.function_key || '')+(savings?' · '+savings:'')+(actedDate?' · '+actedDate:'')+'</div>'+
   '</div>'+
   (s.can_rollback
    ? '<button class="btn btn-sm" data-act="rollback" style="font-size:11px;padding:5px 8px;color:#64748b;border:1px solid #e2e8f0;background:#fff;white-space:nowrap">↩ Zurueck</button>'
    : '')+
  '</div>';
}

async function handleAction(card, id, act, btn){
 btn.disabled = true;
 var originalHtml = btn.innerHTML;
 btn.innerHTML = '⏳';
 try {
  if(act === 'apply'){
   var r = await API.post('/admin/api-suggestions/'+id+'/apply', {});
   Toast.success((r && r.message) ? r.message : 'Umgestellt!');
  } else if(act === 'snooze'){
   await API.post('/admin/api-suggestions/'+id+'/snooze', {});
   Toast.success('Erinnere in 14 Tagen.');
  } else if(act === 'dismiss'){
   if(!confirm('Vorschlag endgueltig ablehnen?')){ btn.disabled=false; btn.innerHTML=originalHtml; return; }
   await API.post('/admin/api-suggestions/'+id+'/dismiss', {});
   Toast.success('Abgelehnt.');
  } else if(act === 'rollback'){
   if(!confirm('Zurueck zum vorherigen Provider?')){ btn.disabled=false; btn.innerHTML=originalHtml; return; }
   var rr = await API.post('/admin/api-suggestions/'+id+'/rollback', {});
   Toast.success((rr && rr.message) ? rr.message : 'Rueckgaengig gemacht.');
  }
  fadeRemove(card);
 } catch(e){
  btn.disabled = false;
  btn.innerHTML = originalHtml;
  Toast.error(e.message || 'Fehler');
 }
}

function fadeRemove(card){
 card.style.transition = 'opacity .4s, max-height .4s, padding .4s, margin .4s';
 card.style.opacity = '0';
 card.style.maxHeight = card.offsetHeight + 'px';
 setTimeout(function(){
  card.style.maxHeight = '0';
  card.style.padding = '0';
  card.style.margin = '0';
  card.style.border = 'none';
  setTimeout(function(){ card.remove(); }, 400);
 }, 50);
}

})();
