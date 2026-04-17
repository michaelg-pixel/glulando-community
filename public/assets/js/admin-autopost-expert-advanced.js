/**
 * admin-autopost-expert-advanced.js v1.0
 * Advanced tabbed edit modal for KI experts.
 * Injects a "🔧 Erweitert" button on each expert card.
 * Tabs: Basis / Frameworks / Links / Topics / Zeit & Bilder
 * Mobile-first, max 480px modal width.
 */
(function(){
'use strict';

var TONES = [
 {k:'casual', l:'Locker', e:'😎'},
 {k:'professional', l:'Professionell', e:'👔'},
 {k:'inspirational', l:'Inspirierend', e:'🔥'},
 {k:'fatherly', l:'Vaeterlich', e:'🧓'},
 {k:'edgy', l:'Edgy', e:'⚡'}
];
var TIMES = [
 {k:'morning', l:'Morgen (6-12)', e:'🌅'},
 {k:'afternoon', l:'Mittag (12-18)', e:'☀️'},
 {k:'evening', l:'Abend (18-24)', e:'🌙'},
 {k:'mixed', l:'Gemischt', e:'🔀'}
];

function isPage(){ return location.pathname === '/admin/community-autopost'; }
function esc(s){ try{ return H.esc(s||''); }catch(e){ var d=document.createElement('div'); d.textContent=s||''; return d.innerHTML; } }
function closeModal(){ var o = document.querySelector('.gl-advanced-overlay'); if(o) o.remove(); }

setInterval(function(){
 if(!isPage()) return;
 document.querySelectorAll('[data-xedit], [data-save]').forEach(decorateCard);
}, 900);

function decorateCard(existingBtn){
 var card = existingBtn.closest('div[style*="border-left"]') || existingBtn.closest('.card');
 if(!card || card.dataset.advDone) return;
 var idAttr = existingBtn.dataset.xedit || existingBtn.dataset.save;
 if(!idAttr) return;
 card.dataset.advDone = '1';

 var actionRow = existingBtn.parentElement;
 if(!actionRow) return;

 var advBtn = document.createElement('button');
 advBtn.className = 'btn btn-sm btn-ghost';
 advBtn.style.cssText = 'font-size:11px;color:#6366f1;border:1px solid #c7d2fe;background:#eef2ff';
 advBtn.innerHTML = '🔧 Erweitert';
 advBtn.onclick = function(e){
  e.preventDefault(); e.stopPropagation();
  openAdvanced(parseInt(idAttr, 10));
 };
 actionRow.insertBefore(advBtn, actionRow.firstChild);
}

async function openAdvanced(id){
 closeModal();
 var loading = buildLoading();
 document.body.appendChild(loading);
 try {
  var r = await API.get('/admin/fake-members/agents');
  var agent = (r.agents || []).find(function(a){ return +a.id === id; });
  loading.remove();
  if(!agent){ Toast.error('Experte nicht gefunden.'); return; }
  renderModal(agent);
 } catch(e){ loading.remove(); Toast.error(e.message); }
}

function buildLoading(){
 var ov = document.createElement('div');
 ov.className = 'gl-advanced-overlay';
 ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:10000;display:flex;align-items:center;justify-content:center';
 ov.innerHTML = '<div style="background:#fff;padding:20px 28px;border-radius:12px;font-size:13px;color:#1e293b">Laedt Experte...</div>';
 return ov;
}

function renderModal(a){
 var ov = document.createElement('div');
 ov.className = 'gl-advanced-overlay';
 ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:10000;display:flex;align-items:center;justify-content:center;padding:12px';
 ov.onclick = function(e){ if(e.target===ov) ov.remove(); };

 var box = document.createElement('div');
 box.style.cssText = 'background:#fff;border-radius:16px;max-width:480px;width:100%;max-height:94vh;overflow:hidden;display:flex;flex-direction:column;box-shadow:0 20px 60px rgba(0,0,0,.3)';

 var kw = a.trigger_keywords || []; if(typeof kw === 'string') try{ kw = JSON.parse(kw); }catch(e){ kw = []; }
 var fw = a.frameworks || []; if(typeof fw === 'string') try{ fw = JSON.parse(fw); }catch(e){ fw = []; }
 var rl = a.resource_links || []; if(typeof rl === 'string') try{ rl = JSON.parse(rl); }catch(e){ rl = []; }
 var tp = a.specialty_topics || []; if(typeof tp === 'string') try{ tp = JSON.parse(tp); }catch(e){ tp = []; }

 var tabs = [
  {k:'basis', l:'Basis', e:'📝'},
  {k:'fw', l:'Frameworks', e:'🧭'},
  {k:'links', l:'Links', e:'🔗'},
  {k:'topics', l:'Themen', e:'🎯'},
  {k:'meta', l:'Zeit', e:'⏰'}
 ];

 box.innerHTML =
  '<div style="padding:14px 16px;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;gap:10px;flex-shrink:0">'+
   (a.avatar_url ? '<img src="'+esc(a.avatar_url)+'" style="width:36px;height:36px;border-radius:50%;object-fit:cover" onerror="this.style.display=\'none\'">' : '<div style="width:36px;height:36px;border-radius:50%;background:#eef2ff;display:flex;align-items:center;justify-content:center">👤</div>')+
   '<div style="flex:1;min-width:0"><strong style="font-size:14px;color:#1e293b;display:block">'+esc(a.display_name)+'</strong>'+
    '<span style="font-size:11px;color:#64748b">'+esc(a.specialty||'Experte')+'</span></div>'+
   '<button class="btn btn-sm btn-ghost" id="adv-close" style="font-size:20px;padding:2px 8px;color:#64748b">×</button>'+
  '</div>'+

  '<div style="display:flex;gap:2px;padding:8px 10px 0;border-bottom:1px solid #e2e8f0;overflow-x:auto;flex-shrink:0">'+
   tabs.map(function(t,i){
    return '<button class="adv-tab" data-tab="'+t.k+'" style="background:none;border:none;padding:8px 12px;font-size:12px;color:'+(i===0?'#6366f1':'#64748b')+';font-weight:'+(i===0?'600':'500')+';border-bottom:2px solid '+(i===0?'#6366f1':'transparent')+';cursor:pointer;white-space:nowrap">'+t.e+' '+esc(t.l)+'</button>';
   }).join('')+
  '</div>'+

  '<div style="padding:16px;overflow-y:auto;flex:1;min-height:0">'+
   // BASIS
   '<div class="adv-panel" data-panel="basis">'+
    '<label class="form-label" style="font-size:11px;color:#374151;font-weight:600">Name</label>'+
    '<input class="form-input" id="adv-name" value="'+esc(a.display_name)+'" style="font-size:13px;color:#1e293b;margin-bottom:10px">'+
    '<label class="form-label" style="font-size:11px;color:#374151;font-weight:600">Fachgebiet</label>'+
    '<input class="form-input" id="adv-spec" value="'+esc(a.specialty||'')+'" style="font-size:13px;color:#1e293b;margin-bottom:10px">'+
    '<label class="form-label" style="font-size:11px;color:#374151;font-weight:600">Bio</label>'+
    '<textarea class="form-textarea" id="adv-bio" rows="2" maxlength="500" style="font-size:13px;color:#1e293b;margin-bottom:10px;resize:vertical">'+esc(a.bio||'')+'</textarea>'+
    '<label class="form-label" style="font-size:11px;color:#374151;font-weight:600">Trigger-Keywords (komma-getrennt)</label>'+
    '<input class="form-input" id="adv-kw" value="'+esc(kw.join(', '))+'" style="font-size:12px;color:#1e293b;margin-bottom:10px">'+
    '<label class="form-label" style="font-size:11px;color:#374151;font-weight:600">Expertise-Prompt</label>'+
    '<textarea class="form-textarea" id="adv-prompt" rows="5" maxlength="2000" style="font-size:12px;color:#1e293b;resize:vertical">'+esc(a.expertise_prompt||'')+'</textarea>'+
   '</div>'+

   // FRAMEWORKS
   '<div class="adv-panel" data-panel="fw" style="display:none">'+
    '<p style="margin:0 0 8px;font-size:12px;color:#64748b">Methoden/Strategien die der Experte beherrscht. Ein Framework pro Zeile.</p>'+
    '<textarea class="form-textarea" id="adv-fw" rows="8" style="font-size:12px;color:#1e293b;font-family:monospace;resize:vertical">'+esc(fw.join('\n'))+'</textarea>'+
    '<p style="margin:6px 0 0;font-size:10px;color:#94a3b8">Max. 10 Eintraege</p>'+
   '</div>'+

   // LINKS
   '<div class="adv-panel" data-panel="links" style="display:none">'+
    '<p style="margin:0 0 8px;font-size:12px;color:#64748b">Wichtige Ressourcen, die der Experte empfehlen kann.</p>'+
    '<div id="adv-links-wrap">'+
     rl.map(function(l,i){ return linkRow(i, l); }).join('')+
    '</div>'+
    '<button class="btn btn-sm btn-ghost" id="adv-add-link" style="margin-top:8px;font-size:12px;color:#6366f1;border:1px dashed #c7d2fe">+ Link hinzufuegen</button>'+
   '</div>'+

   // TOPICS
   '<div class="adv-panel" data-panel="topics" style="display:none">'+
    '<p style="margin:0 0 8px;font-size:12px;color:#64748b">Unterthemen/Spezialisierungen. Eines pro Zeile.</p>'+
    '<textarea class="form-textarea" id="adv-topics" rows="8" style="font-size:12px;color:#1e293b;font-family:monospace;resize:vertical">'+esc(tp.join('\n'))+'</textarea>'+
    '<p style="margin:6px 0 0;font-size:10px;color:#94a3b8">Max. 15 Eintraege</p>'+
   '</div>'+

   // META — Zeit, Ton, Bilder
   '<div class="adv-panel" data-panel="meta" style="display:none">'+
    '<label class="form-label" style="font-size:11px;color:#374151;font-weight:600;display:block;margin-bottom:4px">Schreibstil</label>'+
    '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(100px,1fr));gap:5px;margin-bottom:14px">'+
     TONES.map(function(t){ var chk = (a.writing_tone||'professional')===t.k;
      return '<label style="display:flex;align-items:center;gap:4px;padding:6px 8px;border:1px solid '+(chk?'#818cf8':'#e2e8f0')+';background:'+(chk?'#eef2ff':'#fff')+';border-radius:8px;font-size:11px;cursor:pointer">'+
       '<input type="radio" name="adv-tone" value="'+t.k+'"'+(chk?' checked':'')+' style="margin:0"> '+t.e+' '+esc(t.l)+
      '</label>';
     }).join('')+
    '</div>'+

    '<label class="form-label" style="font-size:11px;color:#374151;font-weight:600;display:block;margin-bottom:4px">Bevorzugte Aktivzeit</label>'+
    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:5px;margin-bottom:14px">'+
     TIMES.map(function(t){ var chk = (a.preferred_time||'mixed')===t.k;
      return '<label style="display:flex;align-items:center;gap:4px;padding:7px 9px;border:1px solid '+(chk?'#818cf8':'#e2e8f0')+';background:'+(chk?'#eef2ff':'#fff')+';border-radius:8px;font-size:11px;cursor:pointer">'+
       '<input type="radio" name="adv-time" value="'+t.k+'"'+(chk?' checked':'')+' style="margin:0"> '+t.e+' '+esc(t.l)+
      '</label>';
     }).join('')+
    '</div>'+

    '<label style="display:flex;align-items:flex-start;gap:8px;padding:10px;background:#f8fafc;border-radius:8px;cursor:pointer;margin-bottom:10px">'+
     '<input type="checkbox" id="adv-can-img"'+(+a.can_generate_images?' checked':'')+' style="margin-top:2px">'+
     '<div style="flex:1"><strong style="font-size:12px;color:#1e293b;display:block">🎨 Kann Bilder generieren</strong>'+
     '<span style="font-size:10px;color:#64748b">Postet eigenstaendig Infografiken &amp; Bilder zum Thema</span></div>'+
    '</label>'+
    '<label style="display:flex;align-items:flex-start;gap:8px;padding:10px;background:#f8fafc;border-radius:8px;cursor:pointer;margin-bottom:14px">'+
     '<input type="checkbox" id="adv-active"'+(+a.is_active?' checked':'')+' style="margin-top:2px">'+
     '<div style="flex:1"><strong style="font-size:12px;color:#1e293b;display:block">✅ Aktiv</strong>'+
     '<span style="font-size:10px;color:#64748b">Nur aktive Experten reagieren auf Fragen</span></div>'+
    '</label>'+

    '<div style="padding:12px;background:linear-gradient(135deg,#eef2ff,#f5f3ff);border-radius:10px;text-align:center">'+
     '<div style="font-size:11px;color:#6366f1;margin-bottom:6px">Avatar aktuell: <strong>'+esc(a.avatar_style||'dicebear')+'</strong></div>'+
     '<button class="btn btn-sm" id="adv-portrait" style="background:linear-gradient(135deg,#8b5cf6,#6366f1);color:#fff;border:none;font-size:12px">📸 Fotorealistisches Portrait (fal.ai, ~2 Credits)</button>'+
    '</div>'+
   '</div>'+
  '</div>'+

  '<div style="padding:12px 16px;border-top:1px solid #e2e8f0;display:flex;gap:8px;justify-content:space-between;flex-shrink:0">'+
   '<button class="btn btn-sm" id="adv-del" style="color:#ef4444;border:1px solid #fca5a5;background:rgba(239,68,68,.05)">🗑 Entfernen</button>'+
   '<button class="btn btn-primary btn-sm" id="adv-save" style="font-size:13px">💾 Speichern</button>'+
  '</div>';

 ov.appendChild(box);
 document.body.appendChild(ov);

 box.querySelector('#adv-close').onclick = function(){ ov.remove(); };
 box.querySelectorAll('.adv-tab').forEach(function(t){
  t.onclick = function(){
   var k = t.dataset.tab;
   box.querySelectorAll('.adv-tab').forEach(function(x){
    var on = x.dataset.tab === k;
    x.style.color = on ? '#6366f1' : '#64748b';
    x.style.fontWeight = on ? '600' : '500';
    x.style.borderBottom = '2px solid ' + (on ? '#6366f1' : 'transparent');
   });
   box.querySelectorAll('.adv-panel').forEach(function(p){
    p.style.display = p.dataset.panel === k ? 'block' : 'none';
   });
  };
 });

 box.querySelector('#adv-add-link').onclick = function(){
  var wrap = box.querySelector('#adv-links-wrap');
  var idx = wrap.children.length;
  wrap.insertAdjacentHTML('beforeend', linkRow(idx, {}));
 };

 box.querySelector('#adv-portrait').onclick = async function(){
  if(!confirm('Fotorealistisches Portrait generieren? Das kostet ca. 2 Credits.')) return;
  var b = this; b.disabled = true; b.innerHTML = '⏳ Generiere... (~20 Sek)';
  try {
   var r = await API.post('/admin/fake-members/agents/'+a.id+'/generate-portrait', {});
   Toast.success('Portrait aktualisiert!');
   if(r && r.avatar_url){
    var img = box.parentElement.querySelector('img[src]');
    if(img) img.src = r.avatar_url + '?t=' + Date.now();
   }
   b.innerHTML = '✓ Aktualisiert';
   setTimeout(function(){ b.disabled=false; b.innerHTML = '📸 Fotorealistisches Portrait (fal.ai, ~2 Credits)'; }, 2000);
  } catch(e){ Toast.error(e.message); b.disabled=false; b.innerHTML = '📸 Fotorealistisches Portrait (fal.ai, ~2 Credits)'; }
 };

 box.querySelector('#adv-del').onclick = async function(){
  if(!confirm('Diesen Experten endgueltig loeschen?')) return;
  try { await API.post('/admin/fake-members/agents/'+a.id+'/demote'); Toast.success('Entfernt.'); ov.remove(); location.reload(); }
  catch(e){ Toast.error(e.message); }
 };

 box.querySelector('#adv-save').onclick = async function(){
  var b = this; b.disabled = true; b.innerHTML = 'Speichert...';
  var payload = {
   display_name: box.querySelector('#adv-name').value.trim(),
   specialty: box.querySelector('#adv-spec').value.trim(),
   bio: box.querySelector('#adv-bio').value,
   expertise_prompt: box.querySelector('#adv-prompt').value,
   trigger_keywords: box.querySelector('#adv-kw').value.split(',').map(function(k){ return k.trim().toLowerCase(); }).filter(Boolean),
   frameworks: box.querySelector('#adv-fw').value.split('\n').map(function(x){ return x.trim(); }).filter(Boolean),
   specialty_topics: box.querySelector('#adv-topics').value.split('\n').map(function(x){ return x.trim(); }).filter(Boolean),
   writing_tone: (box.querySelector('input[name="adv-tone"]:checked')||{}).value || 'professional',
   preferred_time: (box.querySelector('input[name="adv-time"]:checked')||{}).value || 'mixed',
   can_generate_images: box.querySelector('#adv-can-img').checked ? 1 : 0,
   is_active: box.querySelector('#adv-active').checked ? 1 : 0,
   resource_links: collectLinks(box)
  };
  try { await API.put('/admin/fake-members/agents/'+a.id, payload); Toast.success('Gespeichert!'); ov.remove(); location.reload(); }
  catch(e){ Toast.error(e.message); b.disabled=false; b.innerHTML='💾 Speichern'; }
 };
}

function linkRow(idx, l){
 return '<div class="adv-link-row" data-link-idx="'+idx+'" style="display:grid;grid-template-columns:1fr auto;gap:6px;margin-bottom:6px;align-items:start">'+
  '<div style="display:grid;gap:4px">'+
   '<input class="form-input" data-link-title value="'+esc(l.title||'')+'" placeholder="Titel" style="font-size:12px;padding:6px 8px;color:#1e293b">'+
   '<input class="form-input" data-link-url value="'+esc(l.url||'')+'" placeholder="https://..." style="font-size:12px;padding:6px 8px;color:#1e293b">'+
   '<input class="form-input" data-link-desc value="'+esc(l.description||'')+'" placeholder="Kurzbeschreibung (optional)" style="font-size:11px;padding:5px 8px;color:#64748b">'+
  '</div>'+
  '<button class="btn btn-sm" onclick="this.parentElement.remove()" style="font-size:11px;color:#ef4444;border:1px solid #fca5a5;background:rgba(239,68,68,.05);padding:4px 8px">✕</button>'+
 '</div>';
}

function collectLinks(box){
 var out = [];
 box.querySelectorAll('.adv-link-row').forEach(function(row){
  var url = row.querySelector('[data-link-url]').value.trim();
  if(!url) return;
  out.push({
   title: row.querySelector('[data-link-title]').value.trim(),
   url: url,
   description: row.querySelector('[data-link-desc]').value.trim()
  });
 });
 return out;
}

})();
