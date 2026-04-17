/**
 * admin-home-auto-apply-toggle.js v1.0
 * Toggle + Schwellwert-Einstellung fuer auto-apply API-Suggestions.
 * Rendert eine kleine Settings-Card am Ende der API-Suggestions-Sektion auf /admin/home.
 * Laedt /admin/api-suggestions/settings, PATCH bei Aenderung.
 */
(function(){
'use strict';

var LOADED = false;
var WRAP_ID = 'api-auto-apply-toggle';

function isPage(){ return location.pathname === '/admin/home' || location.pathname === '/admin' || location.pathname === '/'; }
function esc(s){ try{ return H.esc(s||''); }catch(e){ var d=document.createElement('div'); d.textContent=s||''; return d.innerHTML; } }

setInterval(function(){
 if(!isPage()){ LOADED = false; return; }
 if(LOADED) return;
 // Only render if main api-suggestions wrap exists — we attach after it
 var host = document.getElementById('api-suggestions-applied') || document.getElementById('api-suggestions-wrap');
 if(!host) return;
 loadAndRender(host);
}, 1500);

window.addEventListener('popstate', function(){
 LOADED = false;
 var w = document.getElementById(WRAP_ID); if(w) w.remove();
});

async function loadAndRender(anchor){
 var ok = false;
 try {
  var r = await API.get('/admin/api-suggestions/settings');
  ok = true;
  render(anchor, r || {});
 } catch(e){ /* silent */ }
 if (ok) LOADED = true;
}

function render(anchor, settings){
 var old = document.getElementById(WRAP_ID);
 if(old) old.remove();

 var w = document.createElement('div');
 w.id = WRAP_ID;
 var enabled = !!settings.auto_apply_suggestions;
 var minSav = Number(settings.auto_apply_min_savings_eur || 10).toFixed(0);
 var minQual = Number(settings.auto_apply_min_quality || 0.4);

 w.style.cssText = 'margin:10px 0;padding:12px 14px;background:#f8fafc;border:1px dashed '+(enabled?'#a78bfa':'#cbd5e1')+';border-radius:10px;font-size:12px';

 w.innerHTML =
  '<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">'+
   '<div style="flex:1;min-width:200px">'+
    '<div style="font-weight:600;color:#1e293b;display:flex;align-items:center;gap:6px">'+
     '🤖 Auto-Apply-Modus'+
     (enabled ? '<span style="padding:2px 6px;background:#ddd6fe;color:#6d28d9;border-radius:4px;font-size:10px;font-weight:700">AKTIV</span>' : '')+
    '</div>'+
    '<div style="color:#64748b;font-size:11px;margin-top:2px">Guenstigere Alternativen mit ueber '+minSav+'€ Ersparnis werden automatisch umgestellt. Max 2x/Tag. Immer rueckgaengig machbar.</div>'+
   '</div>'+
   '<label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer">'+
    '<input type="checkbox" '+(enabled?'checked':'')+' data-field="auto_apply_suggestions" style="width:18px;height:18px;cursor:pointer">'+
    '<span style="font-size:11px;color:#64748b">aktivieren</span>'+
   '</label>'+
  '</div>'+

  (enabled ?
   '<div style="margin-top:10px;padding-top:10px;border-top:1px solid #e2e8f0;display:grid;grid-template-columns:1fr 1fr;gap:10px">'+
    '<label style="display:block">'+
     '<div style="font-size:10px;color:#64748b;margin-bottom:4px;font-weight:600">Mindest-Ersparnis</div>'+
     '<div style="display:flex;align-items:center;gap:4px">'+
      '<input type="number" data-field="auto_apply_min_savings_eur" value="'+minSav+'" min="1" max="500" style="width:60px;padding:4px 6px;border:1px solid #cbd5e1;border-radius:4px;font-size:12px">'+
      '<span style="font-size:11px;color:#64748b">EUR/Monat</span>'+
     '</div>'+
    '</label>'+
    '<label style="display:block">'+
     '<div style="font-size:10px;color:#64748b;margin-bottom:4px;font-weight:600">Mindest-Qualitaet der Alternative</div>'+
     '<div style="display:flex;align-items:center;gap:4px">'+
      '<input type="range" data-field="auto_apply_min_quality" value="'+minQual+'" min="0" max="1" step="0.05" style="flex:1">'+
      '<span data-qual-label style="font-size:11px;color:#64748b;min-width:36px;text-align:right">'+Math.round(minQual*100)+'%</span>'+
     '</div>'+
    '</label>'+
   '</div>' : '')+

  '<div data-status style="margin-top:6px;font-size:10px;color:#16a34a;display:none"></div>';

 // Insert after anchor
 if (anchor.nextSibling) anchor.parentElement.insertBefore(w, anchor.nextSibling);
 else anchor.parentElement.appendChild(w);

 // Wire up handlers
 w.querySelectorAll('input[data-field]').forEach(function(el){
  el.addEventListener('change', function(){ handleChange(w); });
 });
 var range = w.querySelector('input[type="range"]');
 if(range){
  range.addEventListener('input', function(){
   var lbl = w.querySelector('[data-qual-label]');
   if(lbl) lbl.textContent = Math.round(range.value*100)+'%';
  });
 }
}

var SAVE_TIMER = null;
function handleChange(wrapper){
 var toggle = wrapper.querySelector('[data-field="auto_apply_suggestions"]');
 var sav = wrapper.querySelector('[data-field="auto_apply_min_savings_eur"]');
 var qual = wrapper.querySelector('[data-field="auto_apply_min_quality"]');
 var status = wrapper.querySelector('[data-status]');
 status.style.display = 'block';
 status.style.color = '#94a3b8';
 status.textContent = '⏳ Speichere…';

 var payload = {
  auto_apply_suggestions: toggle ? (toggle.checked ? 1 : 0) : 0
 };
 if (sav) payload.auto_apply_min_savings_eur = parseFloat(sav.value) || 10;
 if (qual) payload.auto_apply_min_quality = parseFloat(qual.value) || 0.4;

 clearTimeout(SAVE_TIMER);
 SAVE_TIMER = setTimeout(async function(){
  try {
   await API.patch('/admin/api-suggestions/settings', payload);
   status.style.color = '#16a34a';
   status.textContent = '✓ Gespeichert';
   // If toggle changed, re-render to show/hide threshold controls
   if (toggle) {
    LOADED = false;
    setTimeout(function(){
     var w = document.getElementById(WRAP_ID); if(w) w.remove();
    }, 800);
   } else {
    setTimeout(function(){ status.style.display = 'none'; }, 1500);
   }
  } catch(e){
   status.style.color = '#ef4444';
   status.textContent = '✗ Fehler: ' + (e.message || 'unbekannt');
  }
 }, 500);
}

})();
