/**
 * admin-autopost-bulk-experts.js v2.2
 * v2.2: BUGFIX reload bei Fal.ai — mehrfache Reload-Strategien (reload → href-assign → Router)
 *       + UMLAUTE korrekt (ä/ö/ü/ß) statt ae/oe/ue/ss
 * v2.1: BUGFIX modal stayed open after success
 * v2.0: + niche presets (chips), + avatar style picker
 * v1.0: Initial bulk-generate modal
 */
(function(){
'use strict';

var TONES = [
 {k:'casual',       l:'Locker',        e:'😎'},
 {k:'professional', l:'Professionell', e:'👔'},
 {k:'inspirational',l:'Inspirierend',  e:'🔥'},
 {k:'fatherly',     l:'Väterlich',     e:'🧓'},
 {k:'edgy',         l:'Edgy',          e:'⚡'}
];

var PRESETS = [
 {k:'fitness', e:'💪', l:'Fitness & Abnehmen', txt:'Online-Fitness & Abnehmen für Berufstätige. Krafttraining, Cardio, Ernährung, Mindset, Supplements, Regeneration. Zielgruppe: Menschen 25-50 mit wenig Zeit.'},
 {k:'marketing', e:'📣', l:'Online-Marketing', txt:'Digital-Marketing für Selbstständige: SEO, Funnel-Aufbau, E-Mail-Marketing, Performance-Ads, Copywriting, Conversion-Optimierung. Zielgruppe: Solo-Unternehmer & kleine Teams.'},
 {k:'trading', e:'📈', l:'Trading & Börse', txt:'Aktien- und Kryptotrading für Einsteiger bis Fortgeschrittene: Chartanalyse, Risikomanagement, Daytrading, Swing-Trading, Trading-Psychologie. Zielgruppe: Interessierte mit eigenem Depot.'},
 {k:'ecom', e:'🛒', l:'E-Commerce', txt:'Shopify/Amazon FBA/Dropshipping für Online-Händler: Produktfindung, Ads, Logistik, Conversion, Skalierung. Zielgruppe: Menschen die einen Online-Shop aufbauen wollen.'},
 {k:'coaching', e:'🧠', l:'Coaching & Mindset', txt:'Mindset, Selbstführung und Persönlichkeitsentwicklung: Ziele, Gewohnheiten, Resilienz, Kommunikation, Zeitmanagement. Zielgruppe: Menschen die sich weiterentwickeln wollen.'},
 {k:'nutrition', e:'🥗', l:'Ernährung', txt:'Gesunde Ernährung & Meal Prep: Makronährstoffe, Intervallfasten, Rezepte, Supplements, Darmgesundheit, Allergien. Zielgruppe: Menschen mit Fokus auf Gesundheit.'},
 {k:'realestate', e:'🏠', l:'Immobilien', txt:'Immobilien-Investing für Privatanleger: Kaufstrategie, Finanzierung, Renditerechnung, Steuern, Vermietung, Renovierung. Zielgruppe: Menschen die Vermögen mit Immobilien aufbauen wollen.'},
 {k:'social', e:'📱', l:'Social Media', txt:'Content-Creator-Business für Instagram/TikTok/YouTube: Reels, Storytelling, Wachstum, Monetarisierung, Personal Branding. Zielgruppe: angehende Creator & Unternehmer.'}
];

function isPage(){ return location.pathname === '/admin/community-autopost'; }
function esc(s){ try{ return H.esc(s||''); }catch(e){ var d=document.createElement('div'); d.textContent=s||''; return d.innerHTML; } }
function safeToast(kind, msg){ try{ if(window.Toast && Toast[kind]) Toast[kind](msg); }catch(e){} }

var injected = false;
setInterval(function(){
 if(!isPage()){ injected = false; return; }
 if(injected) return;
 var host = findPanel();
 if(!host) return;
 injectBulkButton(host);
 injected = true;
}, 700);

window.addEventListener('popstate', function(){ injected = false; });

function findPanel(){
 var cards = document.querySelectorAll('#ki-experts-panel .card-header, #panel-experten .card-header');
 for(var i=0;i<cards.length;i++){
  var h = cards[i].querySelector('h3');
  if(h && /Experten/i.test(h.textContent||'')) return cards[i];
 }
 return null;
}

function injectBulkButton(headerEl){
 if(headerEl.querySelector('[data-bulk-btn]')) return;
 var btn = document.createElement('button');
 btn.className = 'btn btn-sm';
 btn.setAttribute('data-bulk-btn','1');
 btn.style.cssText = 'background:linear-gradient(135deg,#8b5cf6,#6366f1);color:#fff;border:none;font-size:12px;padding:6px 12px;font-weight:600;white-space:nowrap;margin-left:6px';
 btn.innerHTML = '✨ 10 aus Nische';
 btn.onclick = showBulkModal;
 headerEl.appendChild(btn);
}

function showBulkModal(){
 closeModal();
 var ov = document.createElement('div');
 ov.className = 'gl-modal-overlay';
 ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px';
 ov.onclick = function(e){ if(e.target===ov) ov.remove(); };

 var box = document.createElement('div');
 box.style.cssText = 'background:#fff;border-radius:16px;max-width:460px;width:100%;max-height:92vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.3)';

 var presetChips = PRESETS.map(function(p){
  return '<button type="button" class="bulk-preset" data-preset="'+p.k+'" style="border:1px solid #e2e8f0;background:#fff;color:#334155;padding:6px 10px;border-radius:20px;font-size:12px;cursor:pointer;white-space:nowrap">'+p.e+' '+esc(p.l)+'</button>';
 }).join('');

 var toneOpts = TONES.map(function(t,i){
  return '<label style="display:flex;align-items:center;gap:6px;padding:8px 10px;border:1px solid #e2e8f0;border-radius:10px;cursor:pointer;font-size:12px" data-tone-wrap="'+t.k+'">'+
   '<input type="radio" name="bulk-tone" value="'+t.k+'"'+(i===1?' checked':'')+' style="margin:0">'+
   '<span style="font-size:15px">'+t.e+'</span>'+
   '<strong style="color:#1e293b;font-size:12px">'+esc(t.l)+'</strong>'+
  '</label>';
 }).join('');

 box.innerHTML =
  '<div style="padding:18px">'+
   '<div style="display:flex;align-items:center;gap:8px;margin-bottom:4px">'+
    '<span style="font-size:22px">✨</span>'+
    '<h3 style="margin:0;color:#1e293b;font-size:17px">10 KI-Experten generieren</h3>'+
   '</div>'+
   '<p style="margin:0 0 14px;font-size:12px;color:#64748b">Beschreibe deine Nische — oder wähle ein Preset. KI erstellt 10 Experten mit Frameworks, Links und Keywords.</p>'+

   '<label class="form-label" style="font-size:11px;color:#374151;font-weight:600;display:block;margin-bottom:6px">Nischen-Preset (optional)</label>'+
   '<div style="display:flex;gap:5px;flex-wrap:wrap;margin-bottom:12px">'+presetChips+'</div>'+

   '<label class="form-label" style="font-size:11px;color:#374151;font-weight:600">Deine Nische</label>'+
   '<textarea id="bulk-niche" class="form-textarea" rows="3" maxlength="400" placeholder="z.B. Online-Fitness für Frauen über 40..." style="font-size:13px;color:#1e293b;width:100%;resize:vertical;margin-bottom:12px"></textarea>'+

   '<label class="form-label" style="font-size:11px;color:#374151;font-weight:600;display:block;margin-bottom:6px">Schreibstil</label>'+
   '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:5px;margin-bottom:12px">'+toneOpts+'</div>'+

   '<label class="form-label" style="font-size:11px;color:#374151;font-weight:600;display:block;margin-bottom:6px">Avatar-Stil</label>'+
   '<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-bottom:12px">'+
    '<label style="display:flex;align-items:center;gap:6px;padding:10px;border:2px solid #818cf8;background:#eef2ff;border-radius:10px;cursor:pointer">'+
     '<input type="radio" name="bulk-avatar" value="dicebear" checked style="margin:0">'+
     '<div style="flex:1"><strong style="font-size:12px;color:#1e293b;display:block">🎨 DiceBear</strong>'+
     '<span style="font-size:10px;color:#64748b">Gratis, sofort</span></div>'+
    '</label>'+
    '<label style="display:flex;align-items:center;gap:6px;padding:10px;border:1px solid #e2e8f0;border-radius:10px;cursor:pointer">'+
     '<input type="radio" name="bulk-avatar" value="falai" style="margin:0">'+
     '<div style="flex:1"><strong style="font-size:12px;color:#1e293b;display:block">📸 Fal.ai</strong>'+
     '<span style="font-size:10px;color:#64748b">Per Klick, ~2 Credits/Kopf</span></div>'+
    '</label>'+
   '</div>'+

   '<label style="display:flex;align-items:center;gap:8px;padding:9px;background:#f8fafc;border-radius:8px;cursor:pointer;margin-bottom:14px">'+
    '<input type="checkbox" id="bulk-rag" checked style="margin:0">'+
    '<div style="flex:1"><strong style="font-size:12px;color:#1e293b;display:block">🧠 Community-Wissen (RAG)</strong>'+
    '<span style="font-size:10px;color:#64748b">Experten nutzen deine Kurse &amp; Dokumente</span></div>'+
   '</label>'+

   '<div id="bulk-progress" style="display:none;padding:12px;background:linear-gradient(135deg,#eef2ff,#f5f3ff);border-radius:10px;margin-bottom:10px;text-align:center">'+
    '<div style="font-size:12px;color:#4338ca;font-weight:600;margin-bottom:6px" id="bulk-pstate">KI generiert...</div>'+
    '<div style="height:5px;background:#e0e7ff;border-radius:3px;overflow:hidden">'+
     '<div id="bulk-pbar" style="height:100%;width:0%;background:linear-gradient(90deg,#8b5cf6,#6366f1);transition:width .4s"></div>'+
    '</div>'+
    '<div style="font-size:10px;color:#6366f1;margin-top:4px" id="bulk-phint">15-30 Sek. Nicht wegklicken.</div>'+
   '</div>'+

   '<div style="display:flex;gap:8px;justify-content:flex-end">'+
    '<button class="btn btn-ghost btn-sm" id="bulk-cancel">Abbrechen</button>'+
    '<button class="btn btn-primary btn-sm" id="bulk-go" style="background:linear-gradient(135deg,#8b5cf6,#6366f1);border:none">🚀 Generieren</button>'+
   '</div>'+
  '</div>';

 ov.appendChild(box);
 document.body.appendChild(box.parentNode === ov ? ov : ov);
 if (!ov.parentNode) document.body.appendChild(ov);

 box.querySelectorAll('[data-tone-wrap]').forEach(function(w){
  var r = w.querySelector('input');
  var upd = function(){ w.style.background = r.checked ? '#eef2ff' : ''; w.style.borderColor = r.checked ? '#818cf8' : '#e2e8f0'; };
  r.addEventListener('change', upd); upd();
 });
 box.querySelectorAll('input[name="bulk-avatar"]').forEach(function(r){
  r.addEventListener('change', function(){
   box.querySelectorAll('input[name="bulk-avatar"]').forEach(function(x){
    var l = x.closest('label');
    if(!l) return;
    if(x.checked){ l.style.border='2px solid #818cf8'; l.style.background='#eef2ff'; }
    else { l.style.border='1px solid #e2e8f0'; l.style.background=''; }
   });
  });
 });
 box.querySelectorAll('.bulk-preset').forEach(function(b){
  b.onclick = function(){
   var p = PRESETS.find(function(x){ return x.k === b.dataset.preset; });
   if(p) box.querySelector('#bulk-niche').value = p.txt;
   box.querySelectorAll('.bulk-preset').forEach(function(x){ x.style.background='#fff'; x.style.borderColor='#e2e8f0'; x.style.color='#334155'; });
   b.style.background='#eef2ff'; b.style.borderColor='#818cf8'; b.style.color='#4338ca';
  };
 });

 box.querySelector('#bulk-cancel').onclick = function(){ ov.remove(); };
 box.querySelector('#bulk-go').onclick = function(){ runBulk(ov, box); };
}

/**
 * Robuste Refresh-Strategie: probiert mehrere Methoden der Reihe nach.
 * Wichtig: Wenn eine Methode funktioniert, wird die Seite gewechselt und der Code stoppt.
 * Falls nicht, läuft der Code weiter zum nächsten Fallback.
 */
function hardRefresh(){
 // Strategie 1: href.assign mit Cache-Buster (funktioniert zuverlässiger als reload()
 // wenn Background-Requests noch laufen, weil es eine echte Navigation ist)
 try {
  var p = location.pathname + '?r=' + Date.now();
  location.assign(p);
  return;
 } catch(e){}

 // Strategie 2: Standard-Reload
 try { location.reload(); return; } catch(e){}

 // Strategie 3: SPA-Router neu triggern (re-rendert die Komponente ohne Page-Reload)
 try {
  if (window.Router && typeof Router.navigate === 'function') {
   Router.navigate(location.pathname);
   return;
  }
  if (window.Router && typeof Router.resolve === 'function') {
   Router.resolve();
   return;
  }
 } catch(e){}

 // Strategie 4: Hard-Fallback mit href direkt
 try { location.href = location.pathname; } catch(e){}
}

async function runBulk(ov, box){
 var niche = (box.querySelector('#bulk-niche').value || '').trim();
 if(niche.length < 10){ safeToast('error','Nische zu kurz (min. 10 Zeichen).'); return; }
 var tone = box.querySelector('input[name="bulk-tone"]:checked').value;
 var avatar = box.querySelector('input[name="bulk-avatar"]:checked').value;
 var useRag = box.querySelector('#bulk-rag').checked;

 var btn = box.querySelector('#bulk-go');
 var cancel = box.querySelector('#bulk-cancel');
 btn.disabled = true; cancel.disabled = true;
 btn.innerHTML = 'Generiere...';

 var prog = box.querySelector('#bulk-progress');
 var pbar = box.querySelector('#bulk-pbar');
 var pstate = box.querySelector('#bulk-pstate');
 var phint = box.querySelector('#bulk-phint');
 prog.style.display = 'block';

 var pct = 0, si = 0;
 var states = ['KI analysiert Nische...','Generiert Expertenprofile...','Erstellt Frameworks...','Fast fertig...'];
 var ti = setInterval(function(){
  pct = Math.min(90, pct + (5 + Math.random()*8));
  pbar.style.width = pct + '%';
  if(pct > (si+1)*22 && si < states.length-1){ si++; pstate.textContent = states[si]; }
 }, 900);

 var res = null;
 var apiError = null;
 try {
  res = await API.post('/admin/fake-members/bulk-generate-experts', {
   niche: niche, tone: tone, use_rag: useRag, avatar_style: avatar
  });
 } catch(e){
  apiError = e;
 }

 try { clearInterval(ti); } catch(e){}

 if (apiError) {
  prog.style.display = 'none';
  btn.disabled = false; cancel.disabled = false;
  btn.innerHTML = '🚀 Generieren';
  safeToast('error', (apiError && apiError.message) || 'Fehler bei KI-Generierung');
  return;
 }

 var createdCount = (res && (res.created_count || res.count)) || 0;

 try {
  pbar.style.width = '100%';
  pstate.textContent = '✓ ' + createdCount + ' Experten erstellt!';
  if (phint) phint.textContent = 'Seite wird neu geladen...';
 } catch(e){}

 safeToast('success', createdCount + ' KI-Experten erstellt!' + (avatar==='falai' ? ' Portraits werden im Hintergrund erstellt.' : ''));

 // Modal sofort entfernen
 setTimeout(function(){
  try { if (ov && ov.parentNode) ov.parentNode.removeChild(ov); } catch(e){}
 }, 300);

 // Refresh nach kurzem Moment — mit Fallback-Chain
 setTimeout(hardRefresh, 600);
}

function closeModal(){
 try {
  var o = document.querySelector('.gl-modal-overlay');
  if(o && o.parentNode) o.parentNode.removeChild(o);
 } catch(e){}
}

})();
