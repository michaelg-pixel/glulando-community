/**
 * admin-ki-editor-copilot.js v1.0
 * KI kann Landing Pages direkt bearbeiten.
 * Varianten-Widget in Bubble + Apply + Undo
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

var _lastUndoKey = null;
var _lastPageId = null;

/* ── 1. Page-Builder-Kontext ──────────────────────── */
var _origContent = BubbleAgent._getPageContent;
var _origType = BubbleAgent._getPageType;

BubbleAgent._getPageType = function(){
  if(isInBuilder()) return 'admin_page_builder';
  return _origType.call(this);
};

BubbleAgent._getPageContent = function(){
  if(!isInBuilder()) return _origContent.call(this);
  var pid = getPageId();
  if(!pid) return _origContent.call(this);
  var d = typeof LPBuilder!=='undefined' ? LPBuilder.getData() : null;
  if(!d || !d.sections) return _origContent.call(this);
  var lines = ['=== PAGE BUILDER AKTIV ===','Page-ID: '+pid,''];
  var elCount = 0;
  d.sections.forEach(function(sec, si){
    lines.push('--- Sektion '+(si+1)+' ---');
    (sec.columns||[]).forEach(function(col){
      (col.elements||[]).forEach(function(el){
        var c = el.content||{};
        var val = c.text||c.html||c.quote||(c.items?c.items.join(', '):'')||'';
        if(val) { lines.push('['+el.id+'] '+el.type+': '+val.substring(0,120)); elCount++; }
      });
    });
  });
  lines.push('','Elemente gesamt: '+elCount);
  lines.push('Du kannst Texte, Headlines, CTAs, Listen und Testimonials direkt bearbeiten.');
  lines.push('Nutze: POST /admin/pages/'+pid+'/ki-edit mit scope und instruction.');
  return lines.join('\n');
};

/* ── 2. KI-Edit Intent erkennen ───────────────────── */
var _origSend = BubbleAgent.send;
BubbleAgent.send = async function(text){
  if(!isInBuilder() || !text?.trim()) return _origSend.call(this, text);
  var lower = text.toLowerCase();
  var editWords = ['optimier','verbesser','aender','schreib um','ueberarbeite',
    'cta','headline','ueberschrift','button','text','conversion',
    'a/b','splittest','split-test','variante'];
  var isEdit = editWords.some(function(w){ return lower.indexOf(w) !== -1; });
  if(!isEdit) return _origSend.call(this, text);

  // KI-Edit Flow starten
  var pid = getPageId();
  if(!pid) return _origSend.call(this, text);

  var msgs = this._getMsgs();
  if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
  this._scrollToBottom(msgs);
  showTyping(msgs);
  this.setState('thinking');
  this._sending = true;

  try {
    var scope = detectScope(lower);
    var res = await API.post('/admin/pages/'+pid+'/ki-edit', {
      scope: scope, instruction: text
    });
    removeTyping();
    if(res?.variants && res.variants.length){
      _lastUndoKey = res.undo_key;
      _lastPageId = pid;
      renderVariants(msgs, res.variants, pid, res.undo_key, res.credits_used);
      this._scrollToBottom(msgs);
    } else {
      addMsg(msgs, 'KI konnte keine Varianten generieren. Versuch es mit einer anderen Anweisung.', 'ai');
    }
  } catch(e) {
    removeTyping();
    var errMsg = e?.status===402 ? 'Nicht genug Credits.' : 'Fehler bei der KI-Generierung.';
    addMsg(msgs, errMsg, 'ai');
  }
  this.setState('idle');
  this._sending = false;
};

/* ── 3. Varianten-Widget rendern ──────────────────── */
function renderVariants(msgs, variants, pageId, undoKey, creditsUsed){
  var wrap = document.createElement('div');
  wrap.className = 'ba-msg ba-msg-ai ki-variants-wrap';
  var costTag = creditsUsed ? ' <span style="opacity:.5;font-size:10px">(-'+creditsUsed+' Credits)</span>' : '';

  var html = '<div class="ki-v-head">'+variants.length+' Varianten erstellt'+costTag+'</div>';
  html += '<div class="ki-v-scroll">';

  variants.forEach(function(v, vi){
    html += '<div class="ki-v-card" data-vi="'+vi+'">';
    html += '<div class="ki-v-label">'+H.esc(v.label||('Variante '+(vi+1)))+'</div>';
    (v.changes||[]).forEach(function(ch){
      var oldVal = shorten(ch.old||'', 80);
      var newVal = shorten(typeof ch.new==='string' ? ch.new : JSON.stringify(ch.new), 80);
      html += '<div class="ki-v-diff">';
      html += '<div class="ki-v-old">'+H.esc(oldVal)+'</div>';
      html += '<div class="ki-v-arrow">&darr;</div>';
      html += '<div class="ki-v-new">'+H.esc(newVal)+'</div>';
      html += '</div>';
    });
    html += '<button class="ki-v-apply" data-vi="'+vi+'">&#10003; Uebernehmen</button>';
    html += '</div>';
  });

  html += '</div>';
  html += '<button class="ki-v-skip">Alle verwerfen</button>';
  wrap.innerHTML = html;
  msgs.appendChild(wrap);

  // Event: Apply
  wrap.querySelectorAll('.ki-v-apply').forEach(function(btn){
    btn.addEventListener('click', function(e){
      e.stopPropagation();
      var vi = parseInt(btn.dataset.vi);
      applyVariant(pageId, variants[vi], undoKey, msgs, wrap);
    });
  });
  // Event: Skip
  wrap.querySelector('.ki-v-skip')?.addEventListener('click', function(){
    wrap.innerHTML = '<div style="opacity:.5;font-size:12px;padding:8px">Verworfen.</div>';
  });
}

async function applyVariant(pageId, variant, undoKey, msgs, wrap){
  wrap.querySelectorAll('.ki-v-apply').forEach(function(b){ b.disabled = true; b.textContent = '...'; });
  try {
    await API.post('/admin/pages/'+pageId+'/ki-apply', { changes: variant.changes });
    wrap.innerHTML = '<div style="color:#43e5a0;font-weight:600;padding:8px">&#10003; Aenderungen angewendet!</div>';
    // Page Builder neu laden
    if(typeof LPBuilder!=='undefined' && LPBuilder.load) LPBuilder.load();
    // Undo-Chip zeigen
    showUndoChip(msgs, pageId, undoKey);
    Toast.success('Seite aktualisiert!');
  } catch(e) {
    wrap.innerHTML = '<div style="color:#ff6b6b;padding:8px">Fehler beim Anwenden.</div>';
  }
}

function showUndoChip(msgs, pageId, undoKey){
  var chip = document.createElement('div');
  chip.className = 'ba-msg ba-msg-ai';
  chip.innerHTML = '<button class="ki-undo-btn" title="Letzte KI-Aenderung rueckgaengig">&#8617; Rueckgaengig</button>';
  msgs.appendChild(chip);
  chip.querySelector('.ki-undo-btn').addEventListener('click', async function(){
    this.disabled = true; this.textContent = '...';
    try {
      await API.post('/admin/pages/'+pageId+'/ki-undo', { undo_key: undoKey });
      chip.innerHTML = '<div style="opacity:.5;font-size:12px">Rueckgaengig gemacht.</div>';
      if(typeof LPBuilder!=='undefined' && LPBuilder.load) LPBuilder.load();
      Toast.success('Aenderung rueckgaengig gemacht.');
    } catch(e) {
      chip.innerHTML = '<div style="color:#ff6b6b;font-size:12px">Undo fehlgeschlagen.</div>';
    }
  });
  BubbleAgent._scrollToBottom(msgs);
}

/* ── 4. Helpers ───────────────────────────────────── */
function isInBuilder(){
  return location.pathname.indexOf('/admin/page-builder/') !== -1;
}
function getPageId(){
  var m = location.pathname.match(/\/admin\/page-builder\/(\d+)/);
  return m ? m[1] : (typeof LPBuilder!=='undefined' ? LPBuilder.getPageId() : null);
}
function detectScope(text){
  if(text.indexOf('headline')!==-1||text.indexOf('ueberschrift')!==-1) return 'element';
  if(text.indexOf('cta')!==-1||text.indexOf('button')!==-1) return 'element';
  if(text.indexOf('sektion')!==-1||text.indexOf('section')!==-1) return 'section';
  return 'page';
}
function shorten(s, max){ return s.length > max ? s.substring(0, max) + '...' : s; }
function showTyping(msgs){
  if(!msgs) return;
  msgs.innerHTML += '<div class="ba-msg ba-msg-ai ba-typing" id="ki-typing"><span></span><span></span><span></span></div>';
  BubbleAgent._scrollToBottom(msgs);
}
function removeTyping(){ document.getElementById('ki-typing')?.remove(); }
function addMsg(msgs, text, type){
  if(!msgs) return;
  msgs.innerHTML += '<div class="ba-msg ba-msg-'+type+'">'+text+'</div>';
  BubbleAgent._scrollToBottom(msgs);
}

/* ── 5. CSS ───────────────────────────────────────── */
var css = document.createElement('style');
css.id = 'ki-copilot-css';
css.textContent = [
'.ki-variants-wrap{padding:10px 12px!important;max-width:95%!important}',
'.ki-v-head{font-size:12px;font-weight:700;margin-bottom:8px;color:#a78bfa}',
'.ki-v-scroll{display:flex;flex-direction:column;gap:8px;max-height:300px;overflow-y:auto}',
'.ki-v-card{border:1px solid rgba(167,139,250,.2);border-radius:10px;padding:10px;background:rgba(167,139,250,.05)}',
'.ki-v-label{font-size:11px;font-weight:700;color:#a78bfa;margin-bottom:6px}',
'.ki-v-diff{margin-bottom:6px}',
'.ki-v-old{font-size:11px;color:#ff6b6b;text-decoration:line-through;opacity:.7;padding:4px 6px;background:rgba(255,107,107,.08);border-radius:4px}',
'.ki-v-arrow{text-align:center;font-size:10px;color:#64748b;padding:2px 0}',
'.ki-v-new{font-size:11px;color:#43e5a0;padding:4px 6px;background:rgba(67,229,160,.08);border-radius:4px;font-weight:500}',
'.ki-v-apply{width:100%;margin-top:6px;padding:7px;border:none;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;transition:all .15s}',
'.ki-v-apply:hover{transform:scale(1.02);box-shadow:0 2px 12px rgba(99,102,241,.3)}',
'.ki-v-apply:disabled{opacity:.5;cursor:wait;transform:none}',
'.ki-v-skip{width:100%;margin-top:6px;padding:6px;border:1px solid rgba(255,255,255,.1);border-radius:8px;background:transparent;color:#94a3b8;font-size:11px;cursor:pointer;transition:all .15s}',
'.ki-v-skip:hover{border-color:rgba(255,255,255,.2);color:#e2e8f0}',
'.ki-undo-btn{padding:8px 16px;border:1px solid rgba(99,102,241,.3);border-radius:10px;background:rgba(99,102,241,.08);color:#a78bfa;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s}',
'.ki-undo-btn:hover{background:rgba(99,102,241,.15);border-color:rgba(99,102,241,.5)}',
'body:not(.dark) .ki-v-card{background:rgba(99,102,241,.04);border-color:rgba(99,102,241,.15)}',
'body:not(.dark) .ki-v-old{background:rgba(239,68,68,.06);color:#dc2626}',
'body:not(.dark) .ki-v-new{background:rgba(16,185,129,.06);color:#059669}',
'body:not(.dark) .ki-v-skip{border-color:#e2e8f0;color:#64748b}',
'@media(max-width:640px){.ki-v-scroll{max-height:220px}.ki-v-card{padding:8px}.ki-variants-wrap{padding:8px!important}}'
].join('\n');
if(document.getElementById('ki-copilot-css')) document.getElementById('ki-copilot-css').remove();
document.head.appendChild(css);

})();
