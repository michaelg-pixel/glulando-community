/**
 * community-challenge-countdown.js v1.0
 * Zeigt einen Live-Countdown-Timer in Challenge-Posts
 */
(function(){
'use strict';

var challenges = null;
var timers = [];

async function loadChallenges(){
 try {
  var res = await API.get('/community/challenges/active');
  challenges = res?.challenges || [];
 } catch(e){ challenges = []; }
}

function injectCountdowns(){
 if(!challenges || !challenges.length) return;
 // Alle Post-Elemente finden
 var posts = document.querySelectorAll('[data-post-id], .wfc-card, .post-card');
 posts.forEach(function(postEl){
  if(postEl.querySelector('.ch-countdown')) return; // schon injected
  var postId = postEl.dataset?.postId || postEl.getAttribute('data-post-id');
  // Fallback: ID aus Link oder innerem Element extrahieren
  if(!postId){
   var link = postEl.querySelector('a[href*="/post/"]');
   if(link) postId = link.href.split('/post/').pop();
  }
  if(!postId) return;

  var ch = challenges.find(function(c){ return String(c.post_id) === String(postId); });
  if(!ch) return;

  // Countdown-Element erstellen
  var div = document.createElement('div');
  div.className = 'ch-countdown';
  div.style.cssText = 'margin:8px 0 4px;padding:10px 14px;background:linear-gradient(135deg,rgba(245,158,11,.1),rgba(239,68,68,.05));border:1px solid rgba(245,158,11,.25);border-radius:10px;display:flex;align-items:center;gap:10px;flex-wrap:wrap';
  div.innerHTML =
   '<div style="display:flex;align-items:center;gap:6px;flex:1;min-width:200px">'+
    '<span style="font-size:18px">&#9203;</span>'+
    '<div>'+
     '<div class="ch-time" style="font-weight:700;font-size:15px;color:var(--text)">Lade...</div>'+
     '<div style="font-size:11px;color:var(--text-muted)">Challenge endet am '+formatDate(ch.deadline)+'</div>'+
    '</div>'+
   '</div>'+
   '<div style="display:flex;gap:12px;font-size:12px;color:var(--text-muted)">'+
    '<span>&#127942; '+ch.credits_winner+' Cr.</span>'+
    '<span>&#129333; '+(ch.participants||0)+' dabei</span>'+
   '</div>';

  // Nach dem Post-Content einfuegen
  var content = postEl.querySelector('.post-content, .wfc-text, [class*="content"]');
  if(content && content.parentElement){
   content.parentElement.insertBefore(div, content.nextSibling);
  } else {
   postEl.appendChild(div);
  }

  // Timer starten
  startTimer(div.querySelector('.ch-time'), ch.deadline, ch.status);
 });
}

function startTimer(el, deadline, status){
 if(!el) return;
 if(status === 'evaluating'){
  el.textContent = 'KI bewertet die Beitr\u00e4ge...';
  el.style.color = '#f59e0b';
  return;
 }
 function update(){
  var now = Date.now();
  var end = new Date(deadline.replace(' ','T')+'Z').getTime();
  // Lokale Zeitzone beruecksichtigen
  var endLocal = new Date(deadline.replace(' ','T')).getTime();
  var diff = endLocal - now;
  if(diff <= 0){
   el.textContent = 'Abgelaufen \u2014 Gewinner wird ermittelt...';
   el.style.color = '#ef4444';
   return;
  }
  var d = Math.floor(diff/86400000);
  var h = Math.floor((diff%86400000)/3600000);
  var m = Math.floor((diff%3600000)/60000);
  var s = Math.floor((diff%60000)/1000);
  var text = '';
  if(d > 0) text += d+'T ';
  text += pad(h)+':'+pad(m)+':'+pad(s);
  el.textContent = 'Noch '+text;
  if(diff < 3600000) el.style.color = '#ef4444'; // letzte Stunde: rot
  else if(diff < 86400000) el.style.color = '#f59e0b'; // letzter Tag: orange
  else el.style.color = 'var(--text)';
 }
 update();
 var id = setInterval(update, 1000);
 timers.push(id);
}

function pad(n){ return n < 10 ? '0'+n : ''+n; }

function formatDate(d){
 if(!d) return '';
 var dt = new Date(d.replace(' ','T'));
 return dt.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'});
}

// Observer: Re-inject nach Feed-Updates
var obs = new MutationObserver(function(){
 if(!challenges) return;
 injectCountdowns();
});

async function init(){
 await loadChallenges();
 if(!challenges.length) return;
 injectCountdowns();
 obs.observe(document.body, {childList:true, subtree:true});
}

// Bei Route-Wechsel neu laden
var lastPath = '';
setInterval(function(){
 var p = location.pathname;
 if(p === lastPath) return;
 lastPath = p;
 // Cleanup alte Timer
 timers.forEach(clearInterval);
 timers = [];
 if(p === '/feed' || p === '/dashboard' || p.startsWith('/community') || p.startsWith('/spaces')){
  setTimeout(init, 600);
 }
},400);

// Initial
if(location.pathname === '/feed' || location.pathname === '/dashboard'){
 setTimeout(init, 800);
}

})();
