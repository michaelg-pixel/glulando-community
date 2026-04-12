/**
 * admin-composer-extras.js v1.0
 * Adds Countdown + CTA buttons to post composer (admin only)
 * Works on /dashboard and /feed
 */
(function(){
'use strict';

var _countdownTarget = null;
var _ctaType = null;
var _ctaId = null;

function isAdmin(){
 return State.user && (State.user.role === 'admin' || State.user.role === 'superadmin');
}

function injectCSS(){
 if(document.getElementById('ace-css')) return;
 var s = document.createElement('style'); s.id = 'ace-css';
 s.textContent = [
  '.ace-btn{display:inline-flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;border:1px solid var(--border,#e2e8f0);background:var(--bg,#f5f6f8);color:var(--text-muted,#64748b);font-size:12px;font-weight:600;cursor:pointer;transition:all .15s;font-family:inherit;white-space:nowrap}',
  '.ace-btn:hover{border-color:var(--primary,#00a884);color:var(--primary,#00a884)}',
  '.ace-btn.active{border-color:var(--primary,#00a884);background:rgba(0,168,132,.08);color:var(--primary,#00a884)}',
  '.ace-panel{background:var(--bg,#f5f6f8);border:1px solid var(--border,#e2e8f0);border-radius:10px;padding:10px 12px;margin-top:8px;font-size:13px}',
  '.ace-panel label{display:block;font-size:12px;font-weight:600;color:var(--text-muted);margin-bottom:4px}',
  '.ace-panel input,.ace-panel select{width:100%;padding:7px 10px;border:1px solid var(--border);border-radius:8px;font-size:13px;background:var(--bg-card,#fff);color:var(--text);font-family:inherit;box-sizing:border-box;margin-bottom:6px}',
  '.ace-panel .ace-row{display:flex;gap:8px}',
  '.ace-panel .ace-row>*{flex:1}',
  '@media(max-width:480px){.ace-panel .ace-row{flex-direction:column}}'
 ].join('\n');
 document.head.appendChild(s);
}

function findComposer(){
 // Card feed composer
 var full = document.getElementById('cf-composer-full');
 if(full && full.style.display !== 'none') return full;
 // WA-style composer (member-wa-upload-credits adds buttons)
 var waComp = document.querySelector('.wfc-compose-form, .wa-compose-expanded');
 if(waComp) return waComp;
 return null;
}

function findToolbar(composer){
 if(!composer) return null;
 // Look for the button row with Bild/Video/KI
 var rows = composer.querySelectorAll('.flex, div');
 for(var i = 0; i < rows.length; i++){
  var r = rows[i];
  if(r.querySelector('label[class*="btn"], button[id*="ai"], .wfc-upload-btn, [id="cf-ai-btn"]')){
   return r;
  }
 }
 // Fallback: find row with multiple buttons before the submit button
 var btns = composer.querySelectorAll('.btn');
 for(var j = 0; j < btns.length; j++){
  if(btns[j].textContent.includes('Bild') || btns[j].textContent.includes('KI')){
   return btns[j].parentElement;
  }
 }
 return null;
}

function inject(){
 if(!isAdmin()) return;
 injectCSS();

 // Find all composer toolbars on page
 var targets = [];
 var cf = document.getElementById('cf-composer-full');
 if(cf) targets.push(cf);
 document.querySelectorAll('.wfc-compose-form, .wa-compose-expanded, [id*="compose"]').forEach(function(el){
  if(el.id !== 'cf-compose-trigger') targets.push(el);
 });

 targets.forEach(function(composer){
  if(composer.dataset.aceInjected) return;

  var toolbar = findToolbar(composer);
  if(!toolbar) return;
  composer.dataset.aceInjected = '1';

  // Create buttons container
  var wrap = document.createElement('div');
  wrap.style.cssText = 'display:flex;gap:6px;flex-wrap:wrap;margin-top:6px';

  // Countdown button
  var cdBtn = document.createElement('button');
  cdBtn.type = 'button';
  cdBtn.className = 'ace-btn';
  cdBtn.id = 'ace-cd-btn-' + Math.random().toString(36).substr(2,4);
  cdBtn.innerHTML = '\u23f0 Countdown';
  cdBtn.addEventListener('click', function(){ toggleCountdown(composer, cdBtn); });
  wrap.appendChild(cdBtn);

  // CTA button
  var ctaBtn = document.createElement('button');
  ctaBtn.type = 'button';
  ctaBtn.className = 'ace-btn';
  ctaBtn.id = 'ace-cta-btn-' + Math.random().toString(36).substr(2,4);
  ctaBtn.innerHTML = '\uD83D\uDD17 CTA';
  ctaBtn.addEventListener('click', function(){ toggleCta(composer, ctaBtn); });
  wrap.appendChild(ctaBtn);

  // Insert after toolbar
  toolbar.parentNode.insertBefore(wrap, toolbar.nextSibling);
 });
}

function toggleCountdown(composer, btn){
 var panel = composer.querySelector('.ace-cd-panel');
 if(panel){ panel.remove(); btn.classList.remove('active'); _countdownTarget = null; return; }

 btn.classList.add('active');
 var def = new Date(); def.setDate(def.getDate() + 60);
 var defVal = def.toISOString().slice(0,16);

 panel = document.createElement('div');
 panel.className = 'ace-panel ace-cd-panel';
 panel.innerHTML =
  '<label>Countdown-Ziel</label>'+
  '<input type="datetime-local" class="ace-cd-target" value="'+defVal+'">'+
  '<div class="ace-row">'+
   '<div><label>Label</label><input class="ace-cd-label" value="Launch Countdown" maxlength="60" placeholder="z.B. Launch Countdown"></div>'+
   '<div><label>Emoji</label><select class="ace-cd-emoji">'+
    '<option value="\ud83d\ude80">\ud83d\ude80 Rakete</option>'+
    '<option value="\ud83d\udd25">\ud83d\udd25 Feuer</option>'+
    '<option value="\u23f0">\u23f0 Wecker</option>'+
    '<option value="\ud83c\udf89">\ud83c\udf89 Party</option>'+
    '<option value="\u26a1">\u26a1 Blitz</option>'+
   '</select></div>'+
  '</div>';
 composer.appendChild(panel);

 _countdownTarget = defVal;
 panel.querySelector('.ace-cd-target').addEventListener('change', function(){ _countdownTarget = this.value; });
}

function toggleCta(composer, btn){
 var panel = composer.querySelector('.ace-cta-panel');
 if(panel){ panel.remove(); btn.classList.remove('active'); _ctaType = null; _ctaId = null; return; }

 btn.classList.add('active');
 panel = document.createElement('div');
 panel.className = 'ace-panel ace-cta-panel';
 panel.innerHTML =
  '<label>Verlinkung (CTA-Button im Post)</label>'+
  '<div class="ace-row">'+
   '<div><select class="ace-cta-type">'+
    '<option value="">Kein CTA</option>'+
    '<option value="course">Kurs</option>'+
    '<option value="webinar">Webinar</option>'+
    '<option value="vsl">VSL</option>'+
    '<option value="coaching">Coaching</option>'+
   '</select></div>'+
   '<div><input class="ace-cta-id" type="number" placeholder="ID" min="1"></div>'+
  '</div>'+
  '<div class="text-sm text-muted" style="margin-top:2px">Die ID findest du in der URL des Kurses/Webinars.</div>';
 composer.appendChild(panel);

 panel.querySelector('.ace-cta-type').addEventListener('change', function(){ _ctaType = this.value || null; });
 panel.querySelector('.ace-cta-id').addEventListener('input', function(){ _ctaId = parseInt(this.value) || null; });
}

// Hook into post creation to apply countdown + CTA
function hookPostCreation(){
 if(window._aceHooked) return;
 window._aceHooked = true;

 var origPost = API.post.bind(API);
 API.post = async function(path, body){
  // Intercept post creation
  if(path === '/posts' && body && isAdmin()){
   if(_ctaType && _ctaId){
    body.linked_type = _ctaType;
    body.linked_id = _ctaId;
   }
  }
  var result = await origPost(path, body);

  // After post created, set countdown
  if(path === '/posts' && result && _countdownTarget && isAdmin()){
   var postId = result.post?.id || result.id;
   if(postId){
    var composer = findComposer() || document.querySelector('[data-ace-injected]');
    var label = 'Launch Countdown';
    var emoji = '\ud83d\ude80';
    if(composer){
     var lEl = composer.querySelector('.ace-cd-label');
     var eEl = composer.querySelector('.ace-cd-emoji');
     if(lEl) label = lEl.value || label;
     if(eEl) emoji = eEl.value || emoji;
    }
    try{
     await origPost('/community/countdown-posts/' + postId, {
      countdown_target: _countdownTarget,
      countdown_label: label,
      countdown_emoji: emoji
     });
    }catch(e){ console.warn('Countdown set failed:', e); }
   }
   _countdownTarget = null;
  }

  // Reset after successful post
  if(path === '/posts' && result){
   _ctaType = null; _ctaId = null; _countdownTarget = null;
   document.querySelectorAll('.ace-cd-panel, .ace-cta-panel').forEach(function(p){ p.remove(); });
   document.querySelectorAll('.ace-btn.active').forEach(function(b){ b.classList.remove('active'); });
   document.querySelectorAll('[data-ace-injected]').forEach(function(c){ delete c.dataset.aceInjected; });
  }

  return result;
 };
}

// Observer — inject when composer appears
var _obs = new MutationObserver(function(){ inject(); });

function init(){
 if(!isAdmin()) return;
 hookPostCreation();
 inject();
 _obs.observe(document.body, { childList: true, subtree: true });
}

// Boot
var _lastP = '';
setInterval(function(){
 var p = location.pathname;
 if(p !== _lastP){
  _lastP = p;
  if(p === '/dashboard' || p === '/feed'){
   document.querySelectorAll('[data-ace-injected]').forEach(function(c){ delete c.dataset.aceInjected; });
   setTimeout(init, 600);
  }
 }
}, 400);

var _boot = setInterval(function(){
 if(typeof API === 'undefined' || typeof State === 'undefined') return;
 clearInterval(_boot);
 if(location.pathname === '/dashboard' || location.pathname === '/feed') setTimeout(init, 800);
}, 100);

})();
