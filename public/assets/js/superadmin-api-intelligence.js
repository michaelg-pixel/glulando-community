/**
 * superadmin-api-intelligence.js v1.0
 * Cross-tenant API-Nutzung + Quality-Ranking + Top-Spender.
 * Laedt sich automatisch unter /superadmin ein (eigener Tab oder Sektion).
 */
(function(){
'use strict';

var LOADED = false;
var WRAP_ID = 'sa-api-intel-wrap';

function isPage(){ return location.pathname.indexOf('/superadmin') === 0; }
function esc(s){ try{ return H.esc(s||''); }catch(e){ var d=document.createElement('div'); d.textContent=s||''; return d.innerHTML; } }
function eur(n){ return (n || 0).toFixed(2).replace('.', ',') + ' €'; }
function num(n){ return (n||0).toLocaleString('de-DE'); }

setInterval(function(){
 if(!isPage()){ LOADED = false; return; }
 if(LOADED) return;
 var host = findHost();
 if(!host) return;
 loadAndRender(host);
}, 1500);

function findHost(){
 // Prefer superadmin main area
 return document.querySelector('.superadmin-main')
     || document.querySelector('.superadmin .content')
     || document.querySelector('[data-sa-tab="dashboard"]')
     || document.querySelector('main');
}

async function loadAndRender(host){
 var ok = false;
 try {
  var ov = await API.get('/superadmin/api-intelligence/overview');
  var pv = await API.get('/superadmin/api-intelligence/providers');
  var tn = await API.get('/superadmin/api-intelligence/tenants');
  ok = true;
  render(host, ov || {}, (pv && pv.providers) || [], (tn && tn.tenants) || []);
 } catch(e){ /* silent retry */ }
 if (ok) LOADED = true;
}

function render(host, ov, providers, tenants){
 var old = document.getElementById(WRAP_ID);
 if(old) old.remove();

 var w = document.createElement('div');
 w.id = WRAP_ID;
 w.style.cssText = 'margin:16px 0;display:flex;flex-direction:column;gap:16px';

 w.appendChild(buildHeader());
 w.appendChild(buildKpiGrid(ov));
 w.appendChild(buildProvidersSection(providers));
 w.appendChild(buildTenantsSection(tenants));

 host.appendChild(w);
}

function buildHeader(){
 var h = document.createElement('div');
 h.style.cssText = 'display:flex;align-items:center;gap:8px;margin-bottom:4px';
 h.innerHTML = '<span style="font-size:22px">🧠</span><h2 style="margin:0;font-size:18px;color:#1e293b">API Intelligence <span style="font-size:11px;background:#eef2ff;color:#4338ca;padding:2px 6px;border-radius:4px;font-weight:600">Cross-Tenant</span></h2>';
 return h;
}

function buildKpiGrid(ov){
 var grid = document.createElement('div');
 grid.style.cssText = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px';
 var kpis = [
  { label: 'Aktive Tenants', value: num(ov.active_tenants), icon: '👥' },
  { label: 'Kosten 30 Tage', value: eur(ov.cost_30d_eur), icon: '💰', highlight: true },
  { label: 'API-Calls 30d', value: num(ov.calls_30d), icon: '📞' },
  { label: 'Ersparnis real.', value: eur(ov.savings_realized_30d_eur), icon: '✨', color: '#16a34a' },
  { label: 'Offene Vorschläge', value: num(ov.suggestions_pending), icon: '💡' },
  { label: 'Umgesetzt 30d', value: num(ov.suggestions_applied_30d), icon: '✅', color: '#16a34a' },
  { label: 'Abgelehnt 30d', value: num(ov.suggestions_dismissed_30d), icon: '🗑', color: '#ef4444' },
  { label: 'Plattform-Qualität', value: ov.platform_quality_score !== null ? (Math.round(ov.platform_quality_score*100)+'%') : '—', icon: '🎯', sub: num(ov.feedback_samples_30d) + ' Bewertungen' },
 ];
 kpis.forEach(function(k){
  var card = document.createElement('div');
  card.style.cssText = 'padding:12px;background:#fff;border:1px solid '+(k.highlight?'#c7d2fe':'#e2e8f0')+';border-radius:10px';
  card.innerHTML =
   '<div style="font-size:11px;color:#64748b;margin-bottom:4px">'+k.icon+' '+esc(k.label)+'</div>'+
   '<div style="font-size:18px;font-weight:700;color:'+(k.color||'#1e293b')+'">'+esc(String(k.value))+'</div>'+
   (k.sub ? '<div style="font-size:10px;color:#94a3b8;margin-top:2px">'+esc(k.sub)+'</div>' : '');
  grid.appendChild(card);
 });
 return grid;
}

function buildProvidersSection(providers){
 var wrap = document.createElement('div');
 wrap.style.cssText = 'background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:16px';

 var header = document.createElement('div');
 header.innerHTML = '<h3 style="margin:0 0 4px 0;font-size:14px;color:#1e293b">Provider-Ranking nach Qualität</h3>'+
  '<div style="font-size:11px;color:#94a3b8;margin-bottom:12px">Basierend auf User-Feedback der letzten 60 Tage (min. 5 Bewertungen pro Kombination)</div>';
 wrap.appendChild(header);

 if(providers.length === 0){
  wrap.insertAdjacentHTML('beforeend', '<div style="color:#94a3b8;font-size:12px;padding:20px;text-align:center">Noch zu wenig Feedback-Daten. Das Quality-System lernt mit User-Bewertungen.</div>');
  return wrap;
 }

 var table = document.createElement('div');
 table.style.cssText = 'display:flex;flex-direction:column;gap:4px';
 providers.forEach(function(p){
  var colorMap = { excellent:'#16a34a', good:'#22c55e', neutral:'#64748b', poor:'#ef4444' };
  var labelMap = { excellent:'Ausgezeichnet', good:'Gut', neutral:'Neutral', poor:'Schwach' };
  var row = document.createElement('div');
  row.style.cssText = 'display:grid;grid-template-columns:1.4fr 0.8fr 0.6fr 1fr 0.8fr;gap:8px;padding:8px;border-radius:6px;background:#f8fafc;font-size:12px;align-items:center';
  row.innerHTML =
   '<div style="font-weight:600;color:#1e293b">'+esc(p.provider_name)+' <span style="color:#94a3b8;font-weight:400">· '+esc(p.function_key)+'</span></div>'+
   '<div style="color:#64748b">'+p.samples+' Bewertungen</div>'+
   '<div style="color:'+colorMap[p.verdict]+';font-weight:600">'+Math.round(p.score*100)+'%</div>'+
   '<div style="color:#64748b">👍 '+p.positive+' · 👎 '+p.negative+'</div>'+
   '<div style="text-align:right"><span style="padding:2px 6px;background:'+colorMap[p.verdict]+'22;color:'+colorMap[p.verdict]+';border-radius:4px;font-weight:600;font-size:10px">'+labelMap[p.verdict]+'</span></div>';
  table.appendChild(row);
 });
 wrap.appendChild(table);
 return wrap;
}

function buildTenantsSection(tenants){
 var wrap = document.createElement('div');
 wrap.style.cssText = 'background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:16px';

 var header = document.createElement('div');
 header.innerHTML = '<h3 style="margin:0 0 4px 0;font-size:14px;color:#1e293b">Top-Spender (letzte 30 Tage)</h3>'+
  '<div style="font-size:11px;color:#94a3b8;margin-bottom:12px">Tenants mit der höchsten API-Nutzung · Monats-Projektion basiert auf täglichem Durchschnitt</div>';
 wrap.appendChild(header);

 if(tenants.length === 0){
  wrap.insertAdjacentHTML('beforeend', '<div style="color:#94a3b8;font-size:12px;padding:20px;text-align:center">Keine Nutzung in den letzten 30 Tagen.</div>');
  return wrap;
 }

 var table = document.createElement('div');
 table.style.cssText = 'display:flex;flex-direction:column;gap:2px';
 tenants.slice(0, 10).forEach(function(t, i){
  var row = document.createElement('div');
  row.style.cssText = 'display:grid;grid-template-columns:28px 1.5fr 1fr 1fr 1fr;gap:8px;padding:10px;border-radius:6px;background:'+(i<3?'#fef3c7':'#f8fafc')+';font-size:12px;align-items:center';
  var rankBadge = i===0 ? '🥇' : i===1 ? '🥈' : i===2 ? '🥉' : '#'+(i+1);
  var projBadge = '';
  if (t.projection_month_eur !== null && t.projection_month_eur !== undefined) {
   var projColor = t.projection_month_eur > t.cost_30d_eur ? '#ef4444' : '#64748b';
   projBadge = '<span style="color:'+projColor+'">→ '+eur(t.projection_month_eur)+' prog.</span>';
  }
  row.innerHTML =
   '<div style="font-weight:700;text-align:center">'+rankBadge+'</div>'+
   '<div><div style="font-weight:600;color:#1e293b">'+esc(t.webapp_name || 'Tenant #'+t.webapp_id)+'</div>'+
    (t.tenant_name ? '<div style="font-size:10px;color:#94a3b8">'+esc(t.tenant_name)+'</div>' : '')+'</div>'+
   '<div style="color:#1e293b;font-weight:600">'+eur(t.cost_30d_eur)+'</div>'+
   '<div style="color:#64748b">'+num(t.calls_30d)+' calls</div>'+
   '<div style="color:#64748b;font-size:11px">'+projBadge+'</div>';
  table.appendChild(row);
 });
 wrap.appendChild(table);
 return wrap;
}

window.addEventListener('popstate', function(){
 LOADED = false;
 var w = document.getElementById(WRAP_ID); if(w) w.remove();
});

})();
