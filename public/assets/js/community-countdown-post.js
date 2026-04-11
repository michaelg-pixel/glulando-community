/**
 * community-countdown-post.js v1.0
 * Rendert einen visuellen Live-Countdown-Timer in Community-Posts.
 * Nutzt GET /community/countdown-posts — gleicher Pattern wie challenge-countdown.
 */
(function(){
'use strict';

var countdowns = null;
var timers = [];

async function loadCountdowns(){
 try {
  var wid = window.__GL_WEBAPP_ID__ || '';
  var url = '/community/countdown-posts' + (wid ? '?webapp_id=' + wid : '');
  var res = await (window.API ? API.get(url) : fetch('/api/v1' + url, {headers:{'Authorization':'Bearer '+(localStorage.getItem('gl_token')||'')}}).then(function(r){return r.json()}).then(function(r){return r.data||r}));
  countdowns = res?.countdowns || [];
 } catch(e){ countdowns = []; }
}

function injectCountdowns(){
 if(!countdowns || !countdowns.length) return;
 var posts = document.querySelectorAll('[data-post-id], .wfc-card, .post-card');
 posts.forEach(function(postEl){
  if(postEl.querySelector('.cd-countdown-widget')) return;
  var postId = postEl.dataset?.postId || postEl.getAttribute('data-post-id');
  if(!postId){
   var link = postEl.querySelector('a[href*="/post/"]');
   if(link) postId = link.href.split('/post/').pop();
  }
  if(!postId) return;

  var cd = countdowns.find(function(c){ return String(c.post_id) === String(postId); });
  if(!cd) return;

  var div = document.createElement('div');
  div.className = 'cd-countdown-widget';
  div.style.cssText = 'margin:10px 16px 6px;padding:16px;background:linear-gradient(135deg,#0f172a,#1e293b);border-radius:14px;text-align:center;position:relative;overflow:hidden';

  // Glow-Effekt
  var glow = '<div style="position:absolute;top:-30px;left:50%;transform:translateX(-50%);width:200px;height:60px;background:radial-gradient(ellipse,rgba(16,185,129,.25),transparent);pointer-events:none"></div>';

  div.innerHTML = glow +
   '<div style="position:relative;z-index:1">' +
    '<div style="font-size:20px;margin-bottom:2px">' + (cd.countdown_emoji || '\ud83d\ude80') + '</div>' +
    '<div style="font-size:13px;font-weight:600;color:#94a3b8;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px">' + escHtml(cd.countdown_label || 'Launch Countdown') + '</div>' +
    '<div class="cd-boxes" style="display:flex;justify-content:center;gap:8px;margin-bottom:8px"></div>' +
    '<div class="cd-date" style="font-size:11px;color:#64748b"></div>' +
   '</div>';

  var content = postEl.querySelector('.post-content, .wfc-text, [class*="content"]');
  if(content && content.parentElement){
   content.parentElement.insertBefore(div, content.nextSibling);
  } else {
   postEl.appendChild(div);
  }

  startTimer(div, cd.countdown_target);
 });
}

function makeBox(val, label){
 return '<div style="background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.1);border-radius:10px;padding:8px 10px;min-width:56px">' +
  '<div class="cd-val" style="font-size:22px;font-weight:800;color:#fff;font-variant-numeric:tabular-nums">' + val + '</div>' +
  '<div style="font-size:9px;color:#64748b;text-transform:uppercase;letter-spacing:.5px;margin-top:2px">' + label + '</div>' +
 '</div>';
}

function startTimer(widget, target){
 var boxesEl = widget.querySelector('.cd-boxes');
 var dateEl = widget.querySelector('.cd-date');
 var endMs = new Date(target).getTime();

 // Zieldatum anzeigen
 var endDate = new Date(target);
 dateEl.textContent = endDate.toLocaleDateString('de-DE', {day:'2-digit', month:'long', year:'numeric', hour:'2-digit', minute:'2-digit'}) + ' Uhr';

 function update(){
  var diff = Math.max(0, endMs - Date.now());
  var d = Math.floor(diff / 86400000);
  var h = Math.floor((diff % 86400000) / 3600000);
  var m = Math.floor((diff % 3600000) / 60000);
  var s = Math.floor((diff % 60000) / 1000);

  if(diff <= 0){
   boxesEl.innerHTML = '<div style="font-size:18px;font-weight:700;color:#10b981">\ud83c\udf89 Es ist soweit!</div>';
   return;
  }

  boxesEl.innerHTML = makeBox(pad(d), 'Tage') + makeBox(pad(h), 'Std') + makeBox(pad(m), 'Min') + makeBox(pad(s), 'Sek');

  // Urgency: letzte 24h pulsiert
  if(diff < 86400000){
   widget.style.background = 'linear-gradient(135deg,#450a0a,#7f1d1d)';
  } else if(diff < 259200000){
   widget.style.background = 'linear-gradient(135deg,#1c1917,#451a03)';
  }
 }

 update();
 var id = setInterval(update, 1000);
 timers.push(id);
}

function pad(n){ return n < 10 ? '0' + n : '' + n; }
function escHtml(s){ var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

var obs = new MutationObserver(function(){
 if(!countdowns) return;
 injectCountdowns();
});

async function init(){
 await loadCountdowns();
 if(!countdowns.length) return;
 injectCountdowns();
 obs.observe(document.body, {childList:true, subtree:true});
}

var lastPath = '';
setInterval(function(){
 var p = location.pathname;
 if(p === lastPath) return;
 lastPath = p;
 timers.forEach(clearInterval);
 timers = [];
 if(p === '/feed' || p === '/dashboard' || p.startsWith('/community') || p.startsWith('/spaces')){
  setTimeout(init, 600);
 }
}, 400);

if(location.pathname === '/feed' || location.pathname === '/dashboard'){
 setTimeout(init, 800);
}

})();
