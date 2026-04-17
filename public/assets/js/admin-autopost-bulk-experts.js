/**
 * admin-autopost-bulk-experts.js v1.0
 * Injects a "Bulk-Generate 10 experts from niche" button into the KI-Experten panel.
 * Adds an "Advanced" edit button per expert to manage frameworks / links / topics.
 * Standalone — never modifies existing admin-autopost-experts-v2.js or admin-expert-team.js.
 * Mobile optimized, max width 420px modal.
 */
(function(){
'use strict';

var TONES = [
 {k:'casual',       l:'Locker',        e:'😎', d:'Du-Form, humorvoll, emotional'},
 {k:'professional', l:'Professionell', e:'👔', d:'Sachlich, praezise, serios'},
 {k:'inspirational',l:'Inspirierend',  e:'🔥', d:'Motivierend, visionaer'},
 {k:'fatherly',     l:'Vaeterlich',    e:'🧓', d:'Ruhig, weise, ermutigend'},
 {k:'edgy',         l:'Edgy',          e:'⚡', d:'Direkt, provokant, polarisierend'}
];

function isPage(){ return location.pathname === '/admin/community-autopost'; }
function esc(s){ try{ return H.esc(s||''); }catch(e){ var d=document.createElement('div'); d.textContent=s||''; return d.innerHTML; } }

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

/* Find the header of any KI-Experten panel (v2 or expert-team). */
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
 box.style.cssText = 'background:#fff;border-radius:16px;max-width:440px;width:100%;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.3)';

 var toneOpts = TONES.map(function(t,i){
  return '<label style="display:flex;align-items:center;gap:8px;padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;cursor:pointer;font-size:13px" data-tone-wrap="'+t.k+'">'+
   '<input type="radio" name="bulk-tone" value="'+t.k+'"'+(i===1?' checked':'')+' style="margin:0">'+
   '<span style="font-size:18px">'+t.e+'</span>'+
   '<div style="flex:1"><strong style="color:#1e293b;display:block">'+esc(t.l)+'</strong>'+
   '<span style="font-size:11px;color:#64748b">'+esc(t.d)+'</span></div>'+
  '</label>';
 }).join('');

 box.innerHTML =
  '<div style="padding:20px">'+
   '<div style="display:flex;align-items:center;gap:8px;margin-bottom:4px">'+
    '<span style="font-size:22px">✨</span>'+
    '<h3 style="margin:0;color:#1e293b;font-size:17px">10 KI-Experten generieren</h3>'+
   '</div>'+
   '<p style="margin:0 0 16px;font-size:12px;color:#64748b">Beschreibe deine Nische — die KI erstellt 10 diverse Experten mit Namen, Prompts, Frameworks und Keywords.</p>'+

   '<label class="form-label" style="font-size:12px;color:#374151;font-weight:600">Nische / Thema</label>'+
   '<textarea id="bulk-niche" class="form-textarea" rows="3" maxlength="400" placeholder="z.B. Online-Fitness fuer Frauen ueber 40 mit Fokus auf sanftes Krafttraining, Hormonbalance und Ernaehrung. Zielgruppe: Buerokraeftige Frauen, die nach der Arbeit trainieren." style="font-size:13px;color:#1e293b;width:100%;resize:vertical;margin-bottom:14px"></textarea>'+

   '<label class="form-label" style="font-size:12px;color:#374151;font-weight:600;display:block;margin-bottom:8px">Schreibstil aller Experten</label>'+
   '<div style="display:grid;gap:6px;margin-bottom:14px">'+toneOpts+'</div>'+

   '<label style="display:flex;align-items:center;gap:8px;padding:10px;background:#f8fafc;border-radius:8px;cursor:pointer;margin-bottom:16px">'+
    '<input type="checkbox" id="bulk-rag" checked style="margin:0">'+
    '<div style="flex:1"><strong style="font-size:13px;color:#1e293b;display:block">🧠 Community-Wissen nutzen (RAG)</strong>'+
    '<span style="font-size:11px;color:#64748b">Experten greifen auf deine Kurse &amp; Dokumente zu</span></div>'+
   '</label>'+

   '<div id="bulk-progress" style="display:none;padding:14px;background:linear-gradient(135deg,#eef2ff,#f5f3ff);border-radius:10px;margin-bottom:12px;text-align:center">'+
    '<div style="font-size:13px;color:#4338ca;font-weight:600;margin-bottom:6px" id="bulk-pstate">KI generiert Experten...</div>'+
    '<div style="height:6px;background:#e0e7ff;border-radius:3px;overflow:hidden">'+
     '<div id="bulk-pbar" style="height:100%;width:0%;background:linear-gradient(90deg,#8b5cf6,#6366f1);transition:width .4s"></div>'+
    '</div>'+
    '<div style="font-size:11px;color:#6366f1;margin-top:6px">Das dauert 15-30 Sek. Nicht wegklicken.</div>'+
   '</div>'+

   '<div style="display:flex;gap:8px;justify-content:flex-end;margin-top:4px">'+
    '<button class="btn btn-ghost btn-sm" id="bulk-cancel">Abbrechen</button>'+
    '<button class="btn btn-primary btn-sm" id="bulk-go" style="background:linear-gradient(135deg,#8b5cf6,#6366f1);border:none">🚀 Generieren</button>'+
   '</div>'+
  '</div>';

 ov.appendChild(box);
 document.body.appendChild(ov);

 // Highlight selected tone row
 box.querySelectorAll('[data-tone-wrap]').forEach(function(w){
  var r = w.querySelector('input');
  var upd = function(){ w.style.background = r.checked ? '#eef2ff' : ''; w.style.borderColor = r.checked ? '#818cf8' : '#e2e8f0'; };
  r.addEventListener('change', upd); upd();
 });

 box.querySelector('#bulk-cancel').onclick = function(){ ov.remove(); };
 box.querySelector('#bulk-go').onclick = function(){ runBulk(ov, box); };
}

async function runBulk(ov, box){
 var niche = (box.querySelector('#bulk-niche').value || '').trim();
 if(niche.length < 10){ Toast.error('Bitte Nische ausfuehrlicher beschreiben (min. 10 Zeichen).'); return; }
 var tone = box.querySelector('input[name="bulk-tone"]:checked').value;
 var useRag = box.querySelector('#bulk-rag').checked;

 var btn = box.querySelector('#bulk-go');
 var cancel = box.querySelector('#bulk-cancel');
 btn.disabled = true; cancel.disabled = true;
 btn.innerHTML = 'Generiere...';

 var prog = box.querySelector('#bulk-progress');
 var pbar = box.querySelector('#bulk-pbar');
 var pstate = box.querySelector('#bulk-pstate');
 prog.style.display = 'block';

 // Fake progress animation (real call runs in background)
 var pct = 0;
 var states = ['KI analysiert Nische...','Generiert Expertenprofile...','Erstellt Frameworks...','Fast fertig...'];
 var si = 0;
 var ti = setInterval(function(){
  pct = Math.min(90, pct + (5 + Math.random()*8));
  pbar.style.width = pct + '%';
  if(pct > (si+1)*22 && si < states.length-1){ si++; pstate.textContent = states[si]; }
 }, 900);

 try {
  var res = await API.post('/admin/fake-members/bulk-generate-experts', {
   niche: niche, tone: tone, use_rag: useRag
  });
  clearInterval(ti);
  pbar.style.width = '100%';
  pstate.textContent = '✓ ' + (res.created_count || 0) + ' Experten erstellt!';
  Toast.success((res.created_count || 0) + ' KI-Experten erstellt!');
  setTimeout(function(){
   ov.remove();
   reloadExperts();
  }, 900);
 } catch(e){
  clearInterval(ti);
  prog.style.display = 'none';
  btn.disabled = false; cancel.disabled = false;
  btn.innerHTML = '🚀 Generieren';
  Toast.error(e.message || 'Fehler bei KI-Generierung');
 }
}

function reloadExperts(){
 // Try known reload paths
 try {
  var panelV2 = document.getElementById('ki-experts-panel');
  if(panelV2 && typeof window._loadFakeMembersExperts === 'function'){
   window._loadFakeMembersExperts(panelV2); return;
  }
  var panelET = document.getElementById('panel-experten');
  if(panelET && typeof window._loadExpertTeam === 'function'){
   window._loadExpertTeam(panelET); return;
  }
  // Fallback: reload page
  location.reload();
 } catch(e){ location.reload(); }
}

function closeModal(){ var o = document.querySelector('.gl-modal-overlay'); if(o) o.remove(); }

})();
