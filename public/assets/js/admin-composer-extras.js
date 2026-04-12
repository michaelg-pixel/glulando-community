/**
 * admin-composer-extras.js v3.0
 * v3.0: REWRITE — reliable polling instead of MutationObserver
 * Adds Countdown + CTA-Link buttons to WFC composer on /dashboard (admin only)
 */
(function(){
'use strict';

var _cdTarget = null, _cdLabel = '', _cdEmoji = '\ud83d\ude80';
var _ctaUrl = '', _ctaText = 'Jetzt sichern';

function isAdmin(){
 return window.State && State.user && (State.user.role === 'admin' || State.user.role === 'superadmin');
}

/* ── CSS ── */
function injectCSS(){
 if(document.getElementById('ace-css')) return;
 var s = document.createElement('style'); s.id = 'ace-css';
 s.textContent =
  '.ace-btn{display:inline-flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;border:1px solid #d1d5db;background:#f3f4f6;color:#6b7280;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s;font-family:inherit;white-space:nowrap}'+
  '.ace-btn:hover{border-color:#00a884;color:#00a884}'+
  '.ace-btn.active{border-color:#00a884;background:rgba(0,168,132,.08);color:#00a884}'+
  '.ace-panel{background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;margin:8px 0 0;font-size:13px}'+
  '.ace-panel label{display:block;font-size:12px;font-weight:600;color:#6b7280;margin-bottom:3px}'+
  '.ace-panel input,.ace-panel select{width:100%;padding:7px 10px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px;background:#fff;color:#1f2937;font-family:inherit;box-sizing:border-box;margin-bottom:6px}'+
  '.ace-row{display:flex;gap:8px}.ace-row>*{flex:1;min-width:0}'+
  '@media(max-width:480px){.ace-row{flex-direction:column}}';
 document.head.appendChild(s);
}

/* ── Inject buttons into .wfc-comp-btns ── */
function tryInject(){
 if(!isAdmin()) return;
 var btns = document.querySelector('#wfc-composer .wfc-comp-btns');
 if(!btns) return;
 if(btns.querySelector('.ace-btn')) return; // already injected
 injectCSS();

 var comp = document.getElementById('wfc-composer');

 var cdBtn = document.createElement('button');
 cdBtn.type = 'button'; cdBtn.className = 'ace-btn';
 cdBtn.innerHTML = '\u23f0 Countdown';
 cdBtn.onclick = function(e){ e.preventDefault(); e.stopPropagation(); togglePanel(comp, 'cd', cdBtn); };
 btns.appendChild(cdBtn);

 var ctaBtn = document.createElement('button');
 ctaBtn.type = 'button'; ctaBtn.className = 'ace-btn';
 ctaBtn.innerHTML = '\uD83D\uDD17 CTA';
 ctaBtn.onclick = function(e){ e.preventDefault(); e.stopPropagation(); togglePanel(comp, 'cta', ctaBtn); };
 btns.appendChild(ctaBtn);
}

/* ── Toggle panels ── */
function togglePanel(comp, type, btn){
 var cls = 'ace-' + type + '-panel';
 var existing = comp.querySelector('.' + cls);
 if(existing){
  existing.remove(); btn.classList.remove('active');
  if(type === 'cd') _cdTarget = null;
  if(type === 'cta') _ctaUrl = '';
  return;
 }
 btn.classList.add('active');

 var panel = document.createElement('div');
 panel.className = 'ace-panel ' + cls;

 if(type === 'cd'){
  var def = new Date(); def.setDate(def.getDate() + 60);
  _cdTarget = def.toISOString().slice(0,16);
  _cdLabel = 'Launch Countdown'; _cdEmoji = '\ud83d\ude80';
  panel.innerHTML =
   '<label>Countdown-Ziel</label>'+
   '<input type="datetime-local" class="ace-cd-target" value="' + _cdTarget + '">'+
   '<div class="ace-row">'+
    '<div><label>Label</label><input class="ace-cd-label" value="Launch Countdown" maxlength="60"></div>'+
    '<div><label>Emoji</label><select class="ace-cd-emoji">'+
     '<option value="\ud83d\ude80">\ud83d\ude80 Rakete</option>'+
     '<option value="\ud83d\udd25">\ud83d\udd25 Feuer</option>'+
     '<option value="\u23f0">\u23f0 Wecker</option>'+
     '<option value="\ud83c\udf89">\ud83c\udf89 Party</option>'+
     '<option value="\u26a1">\u26a1 Blitz</option>'+
    '</select></div>'+
   '</div>';
 }

 if(type === 'cta'){
  _ctaText = 'Jetzt sichern'; _ctaUrl = '';
  panel.innerHTML =
   '<label>CTA-Link URL</label>'+
   '<input type="url" class="ace-cta-url" placeholder="https://example.com/angebot">'+
   '<label>Button-Text</label>'+
   '<input type="text" class="ace-cta-text" value="Jetzt sichern" maxlength="40">'+
   '<div style="font-size:11px;color:#9ca3af;margin-top:2px">Wird als klickbarer Link unter dem Post angezeigt.</div>';
 }

 // Insert before .wfc-comp-toolbar
 var toolbar = comp.querySelector('.wfc-comp-toolbar');
 if(toolbar) comp.insertBefore(panel, toolbar);
 else comp.appendChild(panel);

 // Bind inputs
 if(type === 'cd'){
  panel.querySelector('.ace-cd-target').onchange = function(){ _cdTarget = this.value; };
  panel.querySelector('.ace-cd-label').oninput = function(){ _cdLabel = this.value; };
  panel.querySelector('.ace-cd-emoji').onchange = function(){ _cdEmoji = this.value; };
 }
 if(type === 'cta'){
  panel.querySelector('.ace-cta-url').oninput = function(){ _ctaUrl = this.value.trim(); };
  panel.querySelector('.ace-cta-text').oninput = function(){ _ctaText = this.value.trim() || 'Jetzt sichern'; };
 }
}

/* ── CTA: inject URL into textarea before send ── */
function hookSend(){
 document.addEventListener('click', function(e){
  if(!e.target.closest('#wfc-send')) return;
  if(!isAdmin() || !_ctaUrl) return;
  var ta = document.getElementById('wfc-ta');
  if(!ta) return;
  var sep = ta.value.trim() ? '\n\n' : '';
  ta.value += sep + '\ud83d\udc49 ' + (_ctaText || 'Jetzt sichern') + ': ' + _ctaUrl;
  ta.dispatchEvent(new Event('input', { bubbles: true }));
  _ctaUrl = '';
 }, true); // capture phase — before native handler
}

/* ── Countdown: apply after successful post ── */
function hookToast(){
 if(typeof Toast === 'undefined' || Toast._aceCD) return;
 Toast._aceCD = true;
 var _orig = Toast.success;
 Toast.success = function(msg){
  _orig.call(Toast, msg);
  if(!isAdmin() || !_cdTarget) return;
  if(typeof msg === 'string' && msg.indexOf('Gepostet') !== -1){
   var t = _cdTarget, l = _cdLabel, em = _cdEmoji;
   // Read fresh from panel
   var el = document.querySelector('.ace-cd-target'); if(el) t = el.value;
   var lE = document.querySelector('.ace-cd-label'); if(lE) l = lE.value || l;
   var eE = document.querySelector('.ace-cd-emoji'); if(eE) em = eE.value || em;
   _cdTarget = null;
   // Remove panel
   var p = document.querySelector('.ace-cd-panel'); if(p) p.remove();
   document.querySelectorAll('.ace-btn').forEach(function(b){ if(b.textContent.indexOf('Countdown') !== -1) b.classList.remove('active'); });
   // Apply countdown to newest post after short delay
   setTimeout(function(){ applyCD(t, l, em); }, 1200);
  }
 };
}

async function applyCD(target, label, emoji){
 try{
  var r = await API.get('/feed?limit=1');
  var posts = r?.posts || [];
  if(!posts.length) return;
  await API.post('/community/countdown-posts/' + posts[0].id, {
   countdown_target: target,
   countdown_label: label || 'Launch Countdown',
   countdown_emoji: emoji || '\ud83d\ude80'
  });
  Toast.info('\u23f0 Countdown gesetzt!');
 }catch(e){ console.warn('CD error', e); }
}

/* ── Boot: poll every 500ms ── */
var _pollId = setInterval(function(){
 if(typeof API === 'undefined' || typeof State === 'undefined' || typeof Toast === 'undefined') return;
 if(location.pathname !== '/dashboard' && location.pathname !== '/feed') return;
 if(!isAdmin()) return;
 tryInject();
}, 500);

/* One-time hooks */
var _hookDone = false;
var _hookI = setInterval(function(){
 if(typeof API === 'undefined' || typeof Toast === 'undefined') return;
 clearInterval(_hookI);
 if(_hookDone) return;
 _hookDone = true;
 hookSend();
 hookToast();
}, 100);

})();
