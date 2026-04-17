/**
 * admin-home-api-suggestions.js v1.1
 * v1.1: BUGFIX findHost() — removed invalid ':contains()' CSS selector
 *       (caused SyntaxError, broke entire script on /admin/home)
 * v1.0: Initial
 */
(function(){
'use strict';

var LOADED = false;
var CONTAINER_ID = 'api-suggestions-wrap';

function isPage(){ return location.pathname === '/admin/home' || location.pathname === '/admin' || location.pathname === '/'; }
function esc(s){ try{ return H.esc(s||''); }catch(e){ var d=document.createElement('div'); d.textContent=s||''; return d.innerHTML; } }

setInterval(function(){
 if(!isPage()){ LOADED = false; return; }
 if(LOADED) return;
 var host = findHost();
 if(!host) return;
 LOADED = true;
 loadAndRender(host);
}, 1200);

window.addEventListener('popstate', function(){ LOADED = false; var w = document.getElementById(CONTAINER_ID); if(w) w.remove(); });

function findHost(){
 // Try briefing block first (most natural location, right after evening briefing)
 var briefing = document.querySelector('[data-briefing-list]')
             || document.querySelector('.agent-bubble-chat')
             || document.querySelector('#admin-home-chat');
 if(briefing && briefing.parentElement) return briefing.parentElement;
 // Fallback: main content area
 var main = document.querySelector('.admin-home main')
         || document.querySelector('.admin-home .content')
         || document.querySelector('main');
 return main || null;
}

async function loadAndRender(host){
 try {
  var r = await API.get('/admin/api-suggestions');
  var items = (r && r.suggestions) || [];
  if(!items.length) return;
  renderCards(host, items.slice(0, 3));
 } catch(e){ /* silent - no pending suggestions or auth issue */ }
}

function renderCards(host, items){
 var wrap = document.getElementById(CONTAINER_ID);
 if(wrap) wrap.remove();
 wrap = document.createElement('div');
 wrap.id = CONTAINER_ID;
 wrap.style.cssText = 'margin:12px 0;display:flex;flex-direction:column;gap:10px';

 items.forEach(function(s){ wrap.appendChild(buildCard(s)); });

 // Insert right after the briefing block if possible
 var briefing = host.querySelector('[data-briefing-list]')
             || host.querySelector('.agent-bubble-chat')
             || host.querySelector('#admin-home-chat');
 if(briefing && briefing.nextSibling){
  host.insertBefore(wrap, briefing.nextSibling);
 } else if(briefing){
  host.insertBefore(wrap, briefing);
  host.insertBefore(briefing, wrap); // keep briefing first, suggestions after
 } else {
  host.appendChild(wrap);
 }
}

function buildCard(s){
 var card = document.createElement('div');
 card.className = 'card';
 card.setAttribute('data-suggestion-id', s.id);
 card.style.cssText = 'padding:14px;border-radius:14px;border:1px solid #c7d2fe;background:linear-gradient(135deg,#eef2ff,#f5f3ff);box-shadow:0 2px 8px rgba(99,102,241,.08)';

 var savings = s.payload && s.payload.savings_pct ? (s.payload.savings_pct + '%') : '';
 var monthlyCalls = s.payload && s.payload.monthly_calls ? s.payload.monthly_calls : 0;

 card.innerHTML =
  '<div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">'+
   '<span style="font-size:20px">💡</span>'+
   '<strong style="color:#4338ca;font-size:14px;line-height:1.3">'+esc(s.title)+'</strong>'+
  '</div>'+

  '<div style="font-size:12px;color:#475569;line-height:1.5;margin-bottom:10px">'+esc(s.reason || '')+'</div>'+

  (s.payload ?
   '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;font-size:11px">'+
    '<span style="padding:4px 8px;background:rgba(255,255,255,.7);border-radius:6px;color:#64748b">📊 '+monthlyCalls+' Calls/Monat</span>'+
    (savings ? '<span style="padding:4px 8px;background:#dcfce7;color:#166534;border-radius:6px;font-weight:600">💰 -'+savings+'</span>' : '')+
    (s.confidence ? '<span style="padding:4px 8px;background:rgba(255,255,255,.7);border-radius:6px;color:#64748b">🎯 '+s.confidence+'% sicher</span>' : '')+
   '</div>'
  : '')+

  '<div style="display:flex;gap:6px;flex-wrap:wrap">'+
   (s.can_auto_apply
    ? '<button class="btn btn-sm" data-act="apply" style="background:linear-gradient(135deg,#8b5cf6,#6366f1);color:#fff;border:none;font-size:12px;padding:7px 12px;font-weight:600">🔄 Umstellen</button>'
    : '<button class="btn btn-sm" data-act="apply" disabled style="background:#e2e8f0;color:#94a3b8;border:none;font-size:12px;padding:7px 12px" title="Manuell in Einstellungen umstellen">🔄 Umstellen</button>')+
   '<button class="btn btn-sm btn-ghost" data-act="snooze" style="font-size:12px;padding:7px 10px;color:#64748b;border:1px solid #e2e8f0;background:#fff">😴 Später</button>'+
   '<button class="btn btn-sm btn-ghost" data-act="dismiss" style="font-size:12px;padding:7px 10px;color:#ef4444;border:1px solid #fca5a5;background:#fff">🗑 Ablehnen</button>'+
  '</div>';

 card.querySelectorAll('button[data-act]').forEach(function(b){
  b.onclick = function(){ handleAction(card, s.id, b.dataset.act, b); };
 });

 return card;
}

async function handleAction(card, id, act, btn){
 btn.disabled = true;
 var originalHtml = btn.innerHTML;
 btn.innerHTML = '⏳';
 try {
  if(act === 'apply'){
   var r = await API.post('/admin/api-suggestions/'+id+'/apply', {});
   Toast.success(r && r.message ? r.message : 'Umgestellt!');
  } else if(act === 'snooze'){
   await API.post('/admin/api-suggestions/'+id+'/snooze', {});
   Toast.success('Erinnere in 14 Tagen.');
  } else if(act === 'dismiss'){
   if(!confirm('Vorschlag endgueltig ablehnen?')){ btn.disabled=false; btn.innerHTML=originalHtml; return; }
   await API.post('/admin/api-suggestions/'+id+'/dismiss', {});
   Toast.success('Abgelehnt.');
  }
  // Fade out + remove card
  card.style.transition = 'opacity .4s, max-height .4s';
  card.style.opacity = '0';
  card.style.maxHeight = card.offsetHeight + 'px';
  setTimeout(function(){
   card.style.maxHeight = '0';
   card.style.padding = '0';
   card.style.margin = '0';
   card.style.border = 'none';
   setTimeout(function(){ card.remove(); }, 400);
  }, 50);
 } catch(e){
  btn.disabled = false;
  btn.innerHTML = originalHtml;
  Toast.error(e.message || 'Fehler');
 }
}

})();
