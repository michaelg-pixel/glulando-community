/**
 * admin-composer-extras.js v2.1
 * v2.1: FIX — correct selectors for #wfc-composer on /dashboard
 * Adds Countdown + CTA-Link buttons to post composer (admin only)
 */
(function(){
'use strict';

var _cdTarget = null, _cdLabel = '', _cdEmoji = '\ud83d\ude80';
var _ctaUrl = '', _ctaText = '';

function isAdmin(){
 return State.user && (State.user.role === 'admin' || State.user.role === 'superadmin');
}

function injectCSS(){
 if(document.getElementById('ace-css')) return;
 var s = document.createElement('style'); s.id = 'ace-css';
 s.textContent = [
  '.ace-btn{display:inline-flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;border:1px solid #e2e8f0;background:#f3f4f6;color:#64748b;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s;font-family:inherit;white-space:nowrap}',
  '.ace-btn:hover{border-color:#00a884;color:#00a884}',
  '.ace-btn.active{border-color:#00a884;background:rgba(0,168,132,.08);color:#00a884}',
  '.ace-panel{background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;margin:8px 12px 0;font-size:13px}',
  '.ace-panel label{display:block;font-size:12px;font-weight:600;color:#6b7280;margin-bottom:3px}',
  '.ace-panel input,.ace-panel select{width:100%;padding:7px 10px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px;background:#fff;color:#1f2937;font-family:inherit;box-sizing:border-box;margin-bottom:6px}',
  '.ace-row{display:flex;gap:8px}',
  '.ace-row>*{flex:1;min-width:0}',
  '@media(max-width:480px){.ace-row{flex-direction:column}}'
 ].join('\n');
 document.head.appendChild(s);
}

function inject(){
 if(!isAdmin()) return;
 injectCSS();

 // Target 1: /dashboard WFC composer
 var wfcBtns = document.querySelector('#wfc-composer .wfc-comp-btns');
 if(wfcBtns && !wfcBtns.querySelector('.ace-btn')){
  addButtons(wfcBtns, document.getElementById('wfc-composer'));
 }

 // Target 2: /feed CF composer
 var cfComp = document.getElementById('cf-composer-full');
 if(cfComp && cfComp.offsetParent !== null){
  var cfToolbar = cfComp.querySelector('.flex.gap-2') || cfComp.querySelector('.flex');
  if(cfToolbar && !cfToolbar.querySelector('.ace-btn')){
   addButtons(cfToolbar, cfComp);
  }
 }
}

function addButtons(toolbar, composer){
 var cdBtn = document.createElement('button');
 cdBtn.type = 'button';
 cdBtn.className = 'ace-btn';
 cdBtn.innerHTML = '\u23f0 Countdown';
 cdBtn.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); togglePanel(composer, 'cd', cdBtn); });
 toolbar.appendChild(cdBtn);

 var ctaBtn = document.createElement('button');
 ctaBtn.type = 'button';
 ctaBtn.className = 'ace-btn';
 ctaBtn.innerHTML = '\uD83D\uDD17 CTA';
 ctaBtn.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); togglePanel(composer, 'cta', ctaBtn); });
 toolbar.appendChild(ctaBtn);
}

function togglePanel(composer, type, btn){
 var cls = 'ace-' + type + '-panel';
 var existing = composer.querySelector('.' + cls);
 if(existing){ existing.remove(); btn.classList.remove('active'); if(type==='cd') _cdTarget=null; if(type==='cta') _ctaUrl=''; return; }
 btn.classList.add('active');

 var panel = document.createElement('div');
 panel.className = 'ace-panel ' + cls;

 if(type === 'cd'){
  var def = new Date(); def.setDate(def.getDate() + 60);
  _cdTarget = def.toISOString().slice(0,16);
  _cdLabel = 'Launch Countdown';
  _cdEmoji = '\ud83d\ude80';
  panel.innerHTML =
   '<label>Countdown-Ziel</label>'+
   '<input type="datetime-local" id="ace-cd-target" value="'+_cdTarget+'">'+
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

  // Insert before toolbar, not at end
  var toolbar = composer.querySelector('.wfc-comp-toolbar') || composer.querySelector('.flex.justify-between');
  if(toolbar) toolbar.parentNode.insertBefore(panel, toolbar);
  else composer.appendChild(panel);

  panel.querySelector('#ace-cd-target').addEventListener('change', function(){ _cdTarget = this.value; });
  panel.querySelector('#ace-cd-label').addEventListener('input', function(){ _cdLabel = this.value; });
  panel.querySelector('#ace-cd-emoji').addEventListener('change', function(){ _cdEmoji = this.value; });
  return;
 }

 if(type === 'cta'){
  _ctaText = 'Jetzt sichern';
  panel.innerHTML =
   '<label>CTA-Link URL</label>'+
   '<input type="url" id="ace-cta-url" placeholder="https://example.com/angebot">'+
   '<label>Button-Text</label>'+
   '<input type="text" id="ace-cta-text" value="Jetzt sichern" maxlength="40">'+
   '<div style="font-size:11px;color:#9ca3af">Wird als klickbarer Link unter dem Post angezeigt.</div>';

  var toolbar2 = composer.querySelector('.wfc-comp-toolbar') || composer.querySelector('.flex.justify-between');
  if(toolbar2) toolbar2.parentNode.insertBefore(panel, toolbar2);
  else composer.appendChild(panel);

  panel.querySelector('#ace-cta-url').addEventListener('input', function(){ _ctaUrl = this.value.trim(); });
  panel.querySelector('#ace-cta-text').addEventListener('input', function(){ _ctaText = this.value.trim() || 'Jetzt sichern'; });
 }
}

/* Intercept send: inject CTA URL into textarea BEFORE native handler */
function hookSend(){
 document.addEventListener('click', function(e){
  var btn = e.target.closest('#wfc-send, #cf-send, #wa-send');
  if(!btn || !isAdmin()) return;
  if(!_ctaUrl) return;

  var ta = document.getElementById('wfc-ta') || document.getElementById('cf-post-ta') || document.getElementById('wa-post-ta');
  if(!ta) return;

  var text = _ctaText || 'Jetzt sichern';
  var sep = ta.value.trim() ? '\n\n' : '';
  ta.value = ta.value + sep + '\ud83d\udc49 ' + text + ': ' + _ctaUrl;
  ta.dispatchEvent(new Event('input', {bubbles: true}));
  _ctaUrl = '';
 }, true); // capture phase
}

/* After post: set countdown on newest post */
function watchToast(){
 if(!Toast || Toast._aceHooked) return;
 Toast._aceHooked = true;
 var orig = Toast.success.bind(Toast);
 Toast.success = function(msg){
  orig(msg);
  if(!isAdmin() || !_cdTarget) return;
  if(msg === 'Gepostet!' || msg.includes('Gepostet')){
   setTimeout(applyCountdown, 1000);
  }
 };
}

async function applyCountdown(){
 if(!_cdTarget) return;
 var target = _cdTarget;
 var label = _cdLabel || 'Launch Countdown';
 var emoji = _cdEmoji || '\ud83d\ude80';

 // Read fresh values from panel if still open
 var el = document.getElementById('ace-cd-target');
 if(el) target = el.value;
 var lEl = document.getElementById('ace-cd-label');
 if(lEl) label = lEl.value || label;
 var eEl = document.getElementById('ace-cd-emoji');
 if(eEl) emoji = eEl.value || emoji;

 try{
  var res = await API.get('/feed?limit=1');
  var posts = res?.posts || [];
  if(!posts.length) return;
  var id = posts[0].id;

  await API.post('/community/countdown-posts/' + id, {
   countdown_target: target,
   countdown_label: label,
   countdown_emoji: emoji
  });
  Toast.info('\u23f0 Countdown gesetzt!');
 }catch(e){
  console.warn('Countdown error:', e);
 }

 // Reset
 _cdTarget = null; _cdLabel = ''; _cdEmoji = '\ud83d\ude80';
 var panel = document.querySelector('.ace-cd-panel');
 if(panel) panel.remove();
 document.querySelectorAll('.ace-btn').forEach(function(b){
  if(b.textContent.includes('Countdown')) b.classList.remove('active');
 });
}

/* Observer */
var _obs = new MutationObserver(function(){
 if(!isAdmin()) return;
 if(location.pathname !== '/dashboard' && location.pathname !== '/feed') return;
 inject();
});

var _booted = false;
var _bootI = setInterval(function(){
 if(typeof API === 'undefined' || typeof State === 'undefined' || typeof Toast === 'undefined') return;
 clearInterval(_bootI);
 if(_booted) return;
 _booted = true;
 hookSend();
 watchToast();
 _obs.observe(document.body, {childList: true, subtree: true});
 if(location.pathname === '/dashboard' || location.pathname === '/feed') setTimeout(inject, 800);
}, 100);

var _lastP = '';
setInterval(function(){
 var p = location.pathname;
 if(p !== _lastP){
  _lastP = p;
  if(p === '/dashboard' || p === '/feed') setTimeout(inject, 600);
 }
}, 400);

})();
