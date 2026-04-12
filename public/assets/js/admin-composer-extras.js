/**
 * admin-composer-extras.js v2.0
 * v2.0: REWRITE — no API.post hook, plain URL for CTA, reliable countdown
 * Adds Countdown + CTA buttons to post composer (admin only)
 */
(function(){
'use strict';

var _cdTarget = null, _cdLabel = '', _cdEmoji = '\ud83d\ude80';
var _ctaUrl = '';

function isAdmin(){
 return State.user && (State.user.role === 'admin' || State.user.role === 'superadmin');
}

function injectCSS(){
 if(document.getElementById('ace-css')) return;
 var s = document.createElement('style'); s.id = 'ace-css';
 s.textContent = [
  '.ace-wrap{display:flex;gap:6px;flex-wrap:wrap;margin-top:6px}',
  '.ace-btn{display:inline-flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;border:1px solid var(--border,#e2e8f0);background:var(--bg,#f5f6f8);color:var(--text-muted,#64748b);font-size:12px;font-weight:600;cursor:pointer;transition:all .15s;font-family:inherit;white-space:nowrap}',
  '.ace-btn:hover{border-color:var(--primary,#00a884);color:var(--primary,#00a884)}',
  '.ace-btn.active{border-color:var(--primary,#00a884);background:rgba(0,168,132,.08);color:var(--primary,#00a884)}',
  '.ace-panel{background:var(--bg,#f5f6f8);border:1px solid var(--border,#e2e8f0);border-radius:10px;padding:10px 12px;margin-top:8px;font-size:13px}',
  '.ace-panel label{display:block;font-size:12px;font-weight:600;color:var(--text-muted);margin-bottom:3px}',
  '.ace-panel input,.ace-panel select{width:100%;padding:7px 10px;border:1px solid var(--border);border-radius:8px;font-size:13px;background:var(--bg-card,#fff);color:var(--text);font-family:inherit;box-sizing:border-box;margin-bottom:6px}',
  '.ace-row{display:flex;gap:8px}',
  '.ace-row>*{flex:1;min-width:0}',
  '@media(max-width:480px){.ace-row{flex-direction:column}}'
 ].join('\n');
 document.head.appendChild(s);
}

/* ── Inject buttons into composer ── */
function inject(){
 if(!isAdmin()) return;
 injectCSS();

 // Find composer areas
 var composers = [];
 var cf = document.getElementById('cf-composer-full');
 if(cf && cf.offsetParent !== null) composers.push(cf);
 document.querySelectorAll('.wfc-compose-form').forEach(function(el){ composers.push(el); });

 composers.forEach(function(comp){
  if(comp.querySelector('.ace-wrap')) return;

  // Find the toolbar row (has Bild/Video/KI buttons)
  var toolbar = null;
  var allBtns = comp.querySelectorAll('.btn, button, label');
  for(var i = 0; i < allBtns.length; i++){
   var t = allBtns[i].textContent || '';
   if(t.includes('Bild') || t.includes('KI') || t.includes('Video')){
    toolbar = allBtns[i].parentElement;
    break;
   }
  }
  if(!toolbar) return;

  var wrap = document.createElement('div');
  wrap.className = 'ace-wrap';

  // Countdown button
  var cdBtn = document.createElement('button');
  cdBtn.type = 'button';
  cdBtn.className = 'ace-btn';
  cdBtn.innerHTML = '\u23f0 Countdown';
  cdBtn.addEventListener('click', function(){ togglePanel(comp, 'cd', cdBtn); });
  wrap.appendChild(cdBtn);

  // CTA button
  var ctaBtn = document.createElement('button');
  ctaBtn.type = 'button';
  ctaBtn.className = 'ace-btn';
  ctaBtn.innerHTML = '\uD83D\uDD17 CTA-Link';
  ctaBtn.addEventListener('click', function(){ togglePanel(comp, 'cta', ctaBtn); });
  wrap.appendChild(ctaBtn);

  toolbar.parentNode.insertBefore(wrap, toolbar.nextSibling);
 });
}

function togglePanel(comp, type, btn){
 var cls = 'ace-' + type + '-panel';
 var existing = comp.querySelector('.' + cls);
 if(existing){
  existing.remove();
  btn.classList.remove('active');
  if(type === 'cd') _cdTarget = null;
  if(type === 'cta') _ctaUrl = '';
  return;
 }
 btn.classList.add('active');

 var panel = document.createElement('div');
 panel.className = 'ace-panel ' + cls;

 if(type === 'cd'){
  var def = new Date();
  def.setDate(def.getDate() + 60);
  _cdTarget = def.toISOString().slice(0,16);
  _cdLabel = 'Launch Countdown';
  _cdEmoji = '\ud83d\ude80';

  panel.innerHTML =
   '<label>Countdown-Ziel</label>'+
   '<input type="datetime-local" id="ace-cd-target" value="' + _cdTarget + '">'+
   '<div class="ace-row">'+
    '<div><label>Label</label><input id="ace-cd-label" value="Launch Countdown" maxlength="60"></div>'+
    '<div><label>Emoji</label><select id="ace-cd-emoji">'+
     '<option value="\ud83d\ude80">\ud83d\ude80 Rakete</option>'+
     '<option value="\ud83d\udd25">\ud83d\udd25 Feuer</option>'+
     '<option value="\u23f0">\u23f0 Wecker</option>'+
     '<option value="\ud83c\udf89">\ud83c\udf89 Party</option>'+
     '<option value="\u26a1">\u26a1 Blitz</option>'+
    '</select></div>'+
   '</div>';
  comp.appendChild(panel);
  panel.querySelector('#ace-cd-target').addEventListener('change', function(){ _cdTarget = this.value; });
  panel.querySelector('#ace-cd-label').addEventListener('input', function(){ _cdLabel = this.value; });
  panel.querySelector('#ace-cd-emoji').addEventListener('change', function(){ _cdEmoji = this.value; });
 }

 if(type === 'cta'){
  panel.innerHTML =
   '<label>CTA-Link URL</label>'+
   '<input type="url" id="ace-cta-url" placeholder="https://example.com/angebot" value="">'+
   '<label>Button-Text (optional)</label>'+
   '<input type="text" id="ace-cta-text" placeholder="Jetzt sichern" value="Jetzt sichern" maxlength="40">'+
   '<div style="font-size:11px;color:var(--text-muted);margin-top:2px">' +
    'Der Link wird als CTA-Button unter dem Post angezeigt.</div>';
  comp.appendChild(panel);
  panel.querySelector('#ace-cta-url').addEventListener('input', function(){ _ctaUrl = this.value.trim(); });
 }
}

/* ── Intercept post submit buttons ── */
function hookSendButtons(){
 // Hook: before native send, inject CTA into content
 document.addEventListener('click', function(e){
  var btn = e.target.closest('#cf-send, .wfc-send-btn, #wa-send-btn');
  if(!btn || !isAdmin()) return;
  if(!_ctaUrl && !_cdTarget) return;

  // Inject CTA URL into textarea content
  if(_ctaUrl){
   var ctaText = document.getElementById('ace-cta-text')?.value?.trim() || 'Jetzt sichern';
   var ta = document.querySelector('#cf-post-ta, .wfc-textarea, #wa-input');
   if(ta){
    var sep = ta.value.trim() ? '\n\n' : '';
    ta.value = ta.value + sep + '\ud83d\udc49 ' + ctaText + ': ' + _ctaUrl;
    ta.dispatchEvent(new Event('input', {bubbles: true}));
   }
   _ctaUrl = '';
  }
 }, true); // capture phase — runs BEFORE native handlers
}

/* ── After post creation: set countdown on newest post ── */
function watchForNewPost(){
 var origToastSuccess = Toast.success.bind(Toast);
 Toast.success = function(msg){
  origToastSuccess(msg);
  if(!isAdmin() || !_cdTarget) return;
  if(msg === 'Gepostet!' || msg === 'Beitrag erstellt!' || msg.includes('Gepostet')){
   setTimeout(applyCountdownToNewest, 800);
  }
 };
}

async function applyCountdownToNewest(){
 if(!_cdTarget) return;
 try{
  var res = await API.get('/feed?limit=1');
  var posts = res?.posts || [];
  if(!posts.length) return;
  var newest = posts[0];
  if(!newest.id) return;

  await API.post('/community/countdown-posts/' + newest.id, {
   countdown_target: _cdTarget,
   countdown_label: _cdLabel || 'Launch Countdown',
   countdown_emoji: _cdEmoji || '\ud83d\ude80'
  });
  Toast.info('\u23f0 Countdown gesetzt!');
 }catch(e){
  console.warn('Countdown set failed:', e);
 }
 // Reset
 _cdTarget = null;
 _cdLabel = '';
 _cdEmoji = '\ud83d\ude80';
 document.querySelectorAll('.ace-cd-panel').forEach(function(p){ p.remove(); });
 document.querySelectorAll('.ace-btn.active').forEach(function(b){
  if(b.textContent.includes('Countdown')) b.classList.remove('active');
 });
}

/* ── Reset UI after post ── */
function watchReset(){
 var origSuccess = Toast.success;
 // Already wrapped in watchForNewPost, so just add cleanup
 var _resetTimer = null;
 new MutationObserver(function(){
  // If composer disappears or resets, clean up state
  var panels = document.querySelectorAll('.ace-cta-panel');
  panels.forEach(function(p){
   if(!p.closest('#cf-composer-full, .wfc-compose-form')){
    p.remove();
    _ctaUrl = '';
   }
  });
 }).observe(document.body, {childList: true, subtree: true});
}

/* ── Init ── */
function init(){
 if(!isAdmin()) return;
 inject();
}

var _hooked = false;
function boot(){
 if(_hooked) return;
 _hooked = true;
 hookSendButtons();
 watchForNewPost();
}

// Observer for dynamic composer
new MutationObserver(function(){
 if(!isAdmin()) return;
 if(location.pathname !== '/dashboard' && location.pathname !== '/feed') return;
 inject();
}).observe(document.body, {childList: true, subtree: true});

// Route changes
var _lastP = '';
setInterval(function(){
 var p = location.pathname;
 if(p !== _lastP){
  _lastP = p;
  if(p === '/dashboard' || p === '/feed'){
   setTimeout(init, 600);
  }
 }
}, 400);

// Boot
var _bootI = setInterval(function(){
 if(typeof API === 'undefined' || typeof State === 'undefined' || typeof Toast === 'undefined') return;
 clearInterval(_bootI);
 boot();
 if(location.pathname === '/dashboard' || location.pathname === '/feed') setTimeout(init, 800);
}, 100);

})();
