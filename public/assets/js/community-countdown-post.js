/**
 * community-countdown-post.js v1.1
 * v1.1: better contrast, CTA link at zero, global reinit function
 */
(function(){
'use strict';

var countdowns = null;
var timers = [];

async function loadCountdowns(){
 try {
  var wid = window.__GL_WEBAPP_ID__ || '';
  var url = '/community/countdown-posts' + (wid ? '?webapp_id=' + wid : '');
  var res = await API.get(url);
  countdowns = res?.countdowns || [];
 } catch(e){ countdowns = []; }
}

function injectCountdowns(){
 if(!countdowns || !countdowns.length) return;
 document.querySelectorAll('[data-post-id]').forEach(function(postEl){
  if(postEl.querySelector('.cd-countdown-widget')) return;
  var postId = postEl.dataset.postId || postEl.getAttribute('data-post-id');
  if(!postId) return;
  var cd = countdowns.find(function(c){ return String(c.post_id) === String(postId); });
  if(!cd) return;

  var div = document.createElement('div');
  div.className = 'cd-countdown-widget';
  div.dataset.cdUrl = cd.countdown_url || '';
  div.style.cssText = 'margin:10px 12px 6px;padding:16px;background:linear-gradient(135deg,#0f172a,#1e293b);border-radius:14px;text-align:center;position:relative;overflow:hidden';

  div.innerHTML =
   '<div style="position:absolute;top:-30px;left:50%;transform:translateX(-50%);width:200px;height:60px;background:radial-gradient(ellipse,rgba(16,185,129,.25),transparent);pointer-events:none"></div>' +
   '<div style="position:relative;z-index:1">' +
    '<div style="font-size:20px;margin-bottom:2px">' + (cd.countdown_emoji || '\ud83d\ude80') + '</div>' +
    '<div style="font-size:13px;font-weight:700;color:#e2e8f0;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px">' + escHtml(cd.countdown_label || 'Launch Countdown') + '</div>' +
    '<div class="cd-boxes" style="display:flex;justify-content:center;gap:8px;margin-bottom:8px"></div>' +
    '<div class="cd-date" style="font-size:12px;color:#94a3b8;font-weight:500"></div>' +
    '<div class="cd-cta" style="display:none;margin-top:12px"></div>' +
   '</div>';

  var content = postEl.querySelector('.post-content, .wfc-body');
  if(content) content.parentElement.insertBefore(div, content.nextSibling);
  else postEl.appendChild(div);

  startTimer(div, cd.countdown_target, cd.countdown_url);
 });
}

function makeBox(val, label){
 return '<div style="background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.15);border-radius:10px;padding:8px 10px;min-width:56px">' +
  '<div style="font-size:22px;font-weight:800;color:#fff;font-variant-numeric:tabular-nums">' + val + '</div>' +
  '<div style="font-size:10px;color:#cbd5e1;text-transform:uppercase;letter-spacing:.5px;margin-top:2px">' + label + '</div>' +
 '</div>';
}

function startTimer(widget, target, ctaUrl){
 var boxesEl = widget.querySelector('.cd-boxes');
 var dateEl = widget.querySelector('.cd-date');
 var ctaEl = widget.querySelector('.cd-cta');
 var endMs = new Date(target).getTime();

 var endDate = new Date(target);
 dateEl.textContent = endDate.toLocaleDateString('de-DE', {day:'2-digit', month:'long', year:'numeric', hour:'2-digit', minute:'2-digit'}) + ' Uhr';

 function update(){
  var diff = Math.max(0, endMs - Date.now());
  if(diff <= 0){
   boxesEl.innerHTML = '<div style="font-size:18px;font-weight:700;color:#10b981">\ud83c\udf89 Es ist soweit!</div>';
   if(ctaUrl && ctaEl){
    ctaEl.style.display = 'block';
    ctaEl.innerHTML = '<a href="' + escHtml(ctaUrl) + '" target="_blank" rel="noopener" style="display:inline-block;padding:10px 24px;background:linear-gradient(135deg,#10b981,#059669);color:#fff;border-radius:10px;text-decoration:none;font-weight:700;font-size:15px;transition:transform .15s" onmouseover="this.style.transform=\'scale(1.05)\'" onmouseout="this.style.transform=\'scale(1)\'">\ud83d\ude80 Jetzt sichern</a>';
   }
   return;
  }
  var d = Math.floor(diff / 86400000);
  var h = Math.floor((diff % 86400000) / 3600000);
  var m = Math.floor((diff % 3600000) / 60000);
  var s = Math.floor((diff % 60000) / 1000);
  boxesEl.innerHTML = makeBox(pad(d), 'Tage') + makeBox(pad(h), 'Std') + makeBox(pad(m), 'Min') + makeBox(pad(s), 'Sek');

  if(diff < 86400000) widget.style.background = 'linear-gradient(135deg,#450a0a,#7f1d1d)';
  else if(diff < 259200000) widget.style.background = 'linear-gradient(135deg,#1c1917,#451a03)';
 }
 update();
 timers.push(setInterval(update, 1000));
}

function pad(n){ return n < 10 ? '0' + n : '' + n; }
function escHtml(s){ var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

async function init(){
 await loadCountdowns();
 if(!countdowns.length) return;
 injectCountdowns();
 if(!window._cdObs){
  window._cdObs = new MutationObserver(function(){ injectCountdowns(); });
  window._cdObs.observe(document.body, {childList:true, subtree:true});
 }
}

/* Global reinit — called by admin-composer-extras after setting countdown */
window.reinitCountdowns = function(){
 timers.forEach(clearInterval); timers = [];
 document.querySelectorAll('.cd-countdown-widget').forEach(function(w){ w.remove(); });
 setTimeout(init, 500);
};

var lastPath = '';
setInterval(function(){
 var p = location.pathname;
 if(p === lastPath) return;
 lastPath = p;
 timers.forEach(clearInterval); timers = [];
 if(p === '/feed' || p === '/dashboard') setTimeout(init, 600);
}, 400);

if(location.pathname === '/feed' || location.pathname === '/dashboard') setTimeout(init, 800);

})();
