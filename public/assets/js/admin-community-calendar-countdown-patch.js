/**
 * admin-community-calendar-countdown-patch.js v1.2
 * v1.2: Wenn Countdown aktiv + Target gesetzt → scheduled_at wird auf JETZT
 *        ueberschrieben (Datum/Uhrzeit-Felder oben werden ignoriert + visuell
 *        ausgegraut + Hinweis-Banner sichtbar). Countdown ist die fuehrende Zeit.
 * v1.1: + Banner-Farbe (countdown_banner_color, 6 Presets, Live-Preview)
 * v1.0: Countdown-Block im Calendar-Modal.
 */
(function(){
'use strict';
if (document.getElementById('accd-css')) return;

var st = document.createElement('style'); st.id = 'accd-css';
st.textContent =
 '#accd-wrap{margin-top:10px;padding:12px 14px;border-radius:12px;border:1px dashed;background:linear-gradient(135deg,rgba(124,58,237,.05),rgba(236,72,153,.07));border-color:rgba(124,58,237,.3)}' +
 '#accd-wrap label{display:block;font-size:11px;color:var(--text-muted);margin-bottom:3px}' +
 '#accd-wrap .accd-row{display:flex;gap:8px;margin-top:8px;flex-wrap:wrap}' +
 '#accd-wrap .accd-row>div{flex:1;min-width:120px}' +
 '#accd-wrap .accd-head{display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600}' +
 '#accd-wrap .accd-switch{margin-left:auto;font-size:11px;color:var(--text-muted);cursor:pointer;user-select:none}' +
 '#accd-wrap input.form-input,#accd-wrap select.form-input{border-radius:10px;width:100%;box-sizing:border-box;padding:9px 12px;border:1px solid var(--border);font-size:14px;background:var(--bg,#f5f6f8);color:var(--text);font-family:inherit}' +
 '#accd-wrap .accd-hint{font-size:11px;color:var(--text-muted);margin-top:6px;line-height:1.4}' +
 '#accd-wrap .accd-hint b{color:#7c3aed}' +
 '#accd-wrap .accd-bg-prev{height:10px;border-radius:5px;margin-top:4px}' +
 '#accd-lock-hint{background:rgba(124,58,237,.1);border:1px solid rgba(124,58,237,.3);border-radius:8px;padding:8px 10px;margin-top:8px;font-size:12px;color:#6d28d9;line-height:1.4}' +
 '@media(max-width:480px){#accd-wrap .accd-row>div{flex:1 1 100%;min-width:0}}';
document.head.appendChild(st);

var EMOJIS = [
 {v:'\uD83D\uDE80', l:'\uD83D\uDE80 Rakete'},
 {v:'\uD83D\uDD25', l:'\uD83D\uDD25 Feuer'},
 {v:'\u23F0', l:'\u23F0 Wecker'},
 {v:'\uD83C\uDF89', l:'\uD83C\uDF89 Party'},
 {v:'\u26A1', l:'\u26A1 Blitz'},
 {v:'\uD83C\uDF1F', l:'\uD83C\uDF1F Stern'}
];

var COLORS = {
 green: ['#059669','#10b981','\uD83D\uDFE2 Gr\u00fcn'],
 blue:  ['#1d4ed8','#3b82f6','\uD83D\uDD35 Blau'],
 purple:['#7c3aed','#a855f7','\uD83D\uDFE3 Lila'],
 red:   ['#dc2626','#ef4444','\uD83D\uDD34 Rot'],
 orange:['#ea580c','#f97316','\uD83D\uDFE0 Orange'],
 dark:  ['#1e293b','#475569','\u26AB Dunkel']
};
function colorOptions(selected){
 selected = selected || 'green';
 var html = '';
 Object.keys(COLORS).forEach(function(k){
  var sel = k === selected ? ' selected' : '';
  html += '<option value="'+k+'"'+sel+'>'+COLORS[k][2]+'</option>';
 });
 return html;
}
function colorGradient(k){var c=COLORS[k]||COLORS.green;return 'linear-gradient(135deg,'+c[0]+','+c[1]+')';}

function emojiOptions(selected){
 selected = selected || '\uD83D\uDE80';
 var html = '';
 EMOJIS.forEach(function(e){
  var sel = e.v === selected ? ' selected' : '';
  html += '<option value="'+e.v+'"'+sel+'>'+e.l+'</option>';
 });
 return html;
}

function tpl(){
 return '<div class="accd-head">\u23F3 Countdown <span class="accd-switch" id="accd-toggle">+ hinzuf\u00fcgen</span></div>' +
   '<div class="accd-body" style="display:none">' +
     '<div class="accd-row">' +
       '<div><label>Zieldatum & Uhrzeit</label><input class="form-input" id="accd-target" type="datetime-local"></div>' +
     '</div>' +
     '<div class="accd-row">' +
       '<div><label>Label</label><input class="form-input" id="accd-label" placeholder="Launch Countdown" maxlength="60"></div>' +
       '<div><label>Emoji</label><select class="form-input" id="accd-emoji">'+emojiOptions()+'</select></div>' +
     '</div>' +
     '<div class="accd-row">' +
       '<div><label>Banner-Farbe (CTA nach Ablauf)</label><select class="form-input" id="accd-bg">'+colorOptions()+'</select>' +
       '<div class="accd-bg-prev" id="accd-bg-prev" style="background:'+colorGradient('green')+'"></div></div>' +
     '</div>' +
     '<div class="accd-row">' +
       '<div><label>CTA-Ablauf (optional)</label><input class="form-input" id="accd-cta-expires" type="datetime-local"></div>' +
     '</div>' +
     '<div class="accd-hint">Countdown z\u00e4hlt bis Zieldatum runter. Danach erscheint der CTA-Button (aus "Externer Link") im gew\u00e4hlten Banner. Wenn <b>CTA-Ablauf</b> gesetzt ist, wird der Button danach <b>deaktiviert</b>. Posts werden 24h nach CTA-Ablauf automatisch archiviert.</div>' +
   '</div>';
}

function anchor(){
 return document.getElementById('accc-wrap')
     || document.getElementById('accs-wrap')
     || document.getElementById('accs-cta')
     || document.getElementById('linked-badge');
}

function inject(){
 var modal = document.getElementById('cal-modal-overlay');
 if (!modal || modal.dataset.accdInjected) return;
 var anc = anchor(); if (!anc) return;
 modal.dataset.accdInjected = '1';

 var box = document.createElement('div');
 box.id = 'accd-wrap';
 box.innerHTML = tpl();
 anc.parentNode.insertBefore(box, anc.nextSibling);

 box.querySelector('#accd-toggle').addEventListener('click', function(){
  toggleBody(box, this);
  updateLockState(box);
 });
 box.querySelector('#accd-bg').addEventListener('change', function(){
  box.querySelector('#accd-bg-prev').style.background = colorGradient(this.value);
 });
 box.querySelector('#accd-target').addEventListener('input', function(){
  updateLockState(box);
 });
 box.querySelector('#accd-target').addEventListener('change', function(){
  updateLockState(box);
 });

 hookOpen(modal, box);
 hookSave();
}

function toggleBody(root, btn){
 var body = root.querySelector('.accd-body');
 var hidden = body.style.display === 'none';
 body.style.display = hidden ? 'block' : 'none';
 btn.textContent = hidden ? '\u2212 ausblenden' : '+ hinzuf\u00fcgen';
 if (!hidden){
  root.querySelector('#accd-target').value = '';
  root.querySelector('#accd-label').value = '';
  root.querySelector('#accd-cta-expires').value = '';
  root.querySelector('#accd-emoji').value = '\uD83D\uDE80';
  root.querySelector('#accd-bg').value = 'green';
  root.querySelector('#accd-bg-prev').style.background = colorGradient('green');
 }
}

/* v1.2: Wenn Countdown aktiv + target gesetzt → Datum/Uhrzeit-Felder ausgrauen + Hint zeigen */
function updateLockState(box){
 var bodyEl = box.querySelector('.accd-body');
 var open = bodyEl && bodyEl.style.display !== 'none';
 var target = (box.querySelector('#accd-target') || {}).value || '';
 var locked = open && !!target;
 applyLockUI(box, locked);
}

function applyLockUI(box, locked){
 var modal = document.getElementById('cal-modal-overlay');
 if (!modal) return;
 var inputs = modal.querySelectorAll('input[type="date"],input[type="time"],input[type="datetime-local"]');
 inputs.forEach(function(inp){
  if (inp.closest('#accd-wrap')) return;
  if (locked){
   inp.style.opacity = '0.4';
   inp.style.pointerEvents = 'none';
   inp.dataset.cdLocked = '1';
  } else if (inp.dataset.cdLocked){
   inp.style.opacity = '';
   inp.style.pointerEvents = '';
   delete inp.dataset.cdLocked;
  }
 });
 var hint = document.getElementById('accd-lock-hint');
 if (locked){
  if (!hint){
   hint = document.createElement('div');
   hint.id = 'accd-lock-hint';
   hint.innerHTML = '\u2139\uFE0F Post wird <b>sofort ver\u00f6ffentlicht</b> \u2014 Datum/Uhrzeit oben werden ignoriert. Der Countdown bestimmt die Zeit.';
   box.appendChild(hint);
  }
 } else if (hint){
  hint.remove();
 }
}

function toLocalInput(dt){
 if (!dt) return '';
 var d = new Date(dt.replace(' ', 'T'));
 if (isNaN(d.getTime())) return '';
 var pad = function(n){ return n < 10 ? '0' + n : '' + n; };
 return d.getFullYear() + '-' + pad(d.getMonth()+1) + '-' + pad(d.getDate())
   + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
}

/* v1.2: Format "JETZT + 30s" für scheduled_at-Override */
function nowPlus30s(){
 var d = new Date(); d.setSeconds(d.getSeconds() + 30);
 var pad = function(n){return n<10?'0'+n:''+n;};
 return d.getFullYear() + '-' + pad(d.getMonth()+1) + '-' + pad(d.getDate())
  + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':00';
}

function _currentEditId(){
 var del = document.getElementById('modal-delete');
 return del && del.style.display !== 'none' ? (del.dataset.id || null) : null;
}

var _posts = {};
(function hookApi(){
 if (typeof API === 'undefined' || !API.get){ setTimeout(hookApi, 200); return; }
 if (API._accdHooked) return; API._accdHooked = true;
 var _o = API.get.bind(API);
 API.get = function(path){
  var p = _o.apply(null, arguments);
  if (typeof path === 'string' && path.indexOf('/admin/scheduled-posts') === 0){
   Promise.resolve(p).then(function(r){
    var cal = (r && r.calendar) || {};
    Object.keys(cal).forEach(function(day){
     (cal[day] || []).forEach(function(p){ if (p && p.id) _posts[p.id] = p; });
    });
   }).catch(function(){});
  }
  return p;
 };
})();

function hookOpen(modal, box){
 new MutationObserver(function(){
  if (modal.style.display !== 'flex'){ applyLockUI(box, false); return; }
  setTimeout(function(){
   var title = document.getElementById('modal-title');
   if (!title) return;
   var isEdit = title.textContent.indexOf('bearbeiten') !== -1;
   var bodyEl = box.querySelector('.accd-body');
   var btn = box.querySelector('#accd-toggle');
   if (!isEdit){
    box.querySelector('#accd-target').value = '';
    box.querySelector('#accd-label').value = '';
    box.querySelector('#accd-emoji').value = '\uD83D\uDE80';
    box.querySelector('#accd-cta-expires').value = '';
    box.querySelector('#accd-bg').value = 'green';
    box.querySelector('#accd-bg-prev').style.background = colorGradient('green');
    bodyEl.style.display = 'none';
    btn.textContent = '+ hinzuf\u00fcgen';
    applyLockUI(box, false);
    return;
   }
   var postId = _currentEditId();
   var cached = postId && _posts[postId];
   if (!cached) return;
   if (cached.countdown_target){
    box.querySelector('#accd-target').value = toLocalInput(cached.countdown_target);
    box.querySelector('#accd-label').value = cached.countdown_label || 'Launch Countdown';
    box.querySelector('#accd-emoji').value = cached.countdown_emoji || '\uD83D\uDE80';
    box.querySelector('#accd-cta-expires').value = toLocalInput(cached.countdown_cta_expires);
    var col = cached.countdown_banner_color || 'green';
    box.querySelector('#accd-bg').value = col;
    box.querySelector('#accd-bg-prev').style.background = colorGradient(col);
    bodyEl.style.display = 'block';
    btn.textContent = '\u2212 ausblenden';
    updateLockState(box);
   }
  }, 70);
 }).observe(modal, { attributes: true, attributeFilter: ['style'] });
}

function isModalOpen(){
 var ov = document.getElementById('cal-modal-overlay');
 return !!(ov && ov.style.display === 'flex');
}

function injectIntoBody(body){
 body = body || {};
 if (!isModalOpen()) return body;
 var bodyEl = document.querySelector('#accd-wrap .accd-body');
 var active = bodyEl && bodyEl.style.display !== 'none';
 if (!active){
  body.countdown_target = '';
  body.countdown_label = '';
  body.countdown_emoji = '';
  body.countdown_cta_expires = '';
  body.countdown_banner_color = 'green';
  return body;
 }
 var t = (document.getElementById('accd-target') || {}).value || '';
 var l = (document.getElementById('accd-label') || {}).value || '';
 var e = (document.getElementById('accd-emoji') || {}).value || '\uD83D\uDE80';
 var x = (document.getElementById('accd-cta-expires') || {}).value || '';
 var c = (document.getElementById('accd-bg') || {}).value || 'green';
 if (!t){
  body.countdown_target = '';
  body.countdown_label = '';
  body.countdown_emoji = '';
  body.countdown_cta_expires = '';
  body.countdown_banner_color = 'green';
  return body;
 }
 body.countdown_target = t.replace('T', ' ') + ':00';
 body.countdown_label = (l || 'Launch Countdown').slice(0, 60);
 body.countdown_emoji = e;
 body.countdown_cta_expires = x ? (x.replace('T', ' ') + ':00') : '';
 body.countdown_banner_color = c;
 /* v1.2: Countdown ist fuehrend → Post wird sofort live, scheduled_at = jetzt */
 body.scheduled_at = nowPlus30s();
 body.status = 'scheduled';
 return body;
}

function isPostsRoute(path){
 return typeof path === 'string'
  && (path.indexOf('/admin/scheduled-posts') === 0
   || path === '/posts' || path === 'posts');
}

function hookSave(){
 if (typeof API === 'undefined' || !API.post || !API.patch){
  setTimeout(hookSave, 200); return;
 }
 if (API._accdSaveHooked) return; API._accdSaveHooked = true;
 var realPost = API.post.bind(API);
 API.post = function(path, body){
  if (isPostsRoute(path)) body = injectIntoBody(body || {});
  return realPost(path, body);
 };
 var realPatch = API.patch.bind(API);
 API.patch = function(path, body){
  if (isPostsRoute(path)) body = injectIntoBody(body || {});
  return realPatch(path, body);
 };
}

setInterval(function(){
 if (location.pathname === '/admin/community-calendar') inject();
}, 600);

})();
