/**
 * member-gc-evergreen-video.js v1.0
 * Patch: Video-Player + CTA im Evergreen-Gruppencoaching-Raum
 *
 * Wenn der Room ein evergreen_video_url hat:
 * - Video-Player wird ueber dem Chat eingefuegt
 * - CTA-Button erscheint nach cta_delay_minutes
 * - Chat bleibt aktiv (Members stellen Fragen waehrend Video laeuft)
 */
(function(){
'use strict';

var css = document.createElement('style'); css.id = 'gc-ev-css';
css.textContent = [
'.gc-ev-player{background:#000;border-radius:12px;overflow:hidden;margin-bottom:12px;position:relative}',
'.gc-ev-player iframe,.gc-ev-player video{width:100%;aspect-ratio:16/9;display:block;border:none}',
'.gc-ev-badge{position:absolute;top:10px;left:10px;background:rgba(0,0,0,.7);color:#fff;padding:4px 10px;border-radius:6px;font-size:11px;font-weight:600;display:flex;align-items:center;gap:5px;z-index:2}',
'.gc-ev-badge .dot{width:8px;height:8px;background:#ef4444;border-radius:50%;animation:gc-pulse 1.5s infinite}',
'@keyframes gc-pulse{0%,100%{opacity:1}50%{opacity:.4}}',
'.gc-ev-cta{margin:10px 0;padding:14px;background:linear-gradient(135deg,#4f46e5,#7c3aed);border-radius:12px;text-align:center;animation:gc-cta-in .4s ease}',
'@keyframes gc-cta-in{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}',
'.gc-ev-cta-title{color:#fff;font-size:15px;font-weight:700;margin-bottom:6px}',
'.gc-ev-cta-sub{color:rgba(255,255,255,.8);font-size:12px;margin-bottom:10px}',
'.gc-ev-cta-btn{display:inline-block;background:#fff;color:#4f46e5;font-weight:700;font-size:14px;padding:10px 24px;border-radius:8px;text-decoration:none;transition:transform .15s}',
'.gc-ev-cta-btn:active{transform:scale(.96)}',
'.gc-ev-viewers{position:absolute;top:10px;right:10px;background:rgba(0,0,0,.7);color:#fff;padding:4px 10px;border-radius:6px;font-size:11px;z-index:2}',
'@media(max-width:640px){.gc-ev-player{border-radius:0;margin:0 -16px 12px}}'
].join('\n');
if(!document.getElementById('gc-ev-css'))document.head.appendChild(css);

/* Originale joinRoom-Response patchen */
var _origJoin = window.PageGroupCoachingRoom;
if(!_origJoin) return;

/* Nach Room-Render: Video einfuegen wenn evergreen */
var observer = new MutationObserver(function(){
 var roomEl = document.getElementById('gc-room');
 if(!roomEl || roomEl.dataset.evDone) return;

 var chatEl = roomEl.querySelector('.gc-room__chat');
 if(!chatEl) return;

 /* Room-Daten aus globalem State holen */
 var room = window.__gcCurrentRoom;
 if(!room || !room.evergreen_video_url) return;

 roomEl.dataset.evDone = '1';
 injectPlayer(chatEl, room);
});
observer.observe(document.body, {childList:true, subtree:true});

/* API-Response abfangen um Room-Daten zu speichern */
var _origPost = window.API?.post;
if(_origPost){
 window.API.post = function(url){
  var result = _origPost.apply(this, arguments);
  if(typeof url === 'string' && url.match(/\/group-coaching\/\d+\/join/)){
   result.then(function(res){
    if(res && res.room) window.__gcCurrentRoom = res.room;
   }).catch(function(){});
  }
  return result;
 };
}

function injectPlayer(chatEl, room){
 var videoUrl = room.evergreen_video_url || '';
 if(!videoUrl) return;

 var isEmbed = videoUrl.includes('iframe.mediadelivery.net') || videoUrl.includes('embed');
 var playerHtml = '<div class="gc-ev-player">';
 playerHtml += '<div class="gc-ev-badge"><span class="dot"></span> LIVE Workshop</div>';
 playerHtml += '<div class="gc-ev-viewers">\uD83D\uDC41 ' + randomViewers() + '</div>';

 if(isEmbed){
  playerHtml += '<iframe src="' + esc(videoUrl) + '" allow="autoplay;fullscreen" allowfullscreen loading="lazy"></iframe>';
 } else {
  playerHtml += '<video src="' + esc(videoUrl) + '" controls autoplay playsinline></video>';
 }
 playerHtml += '</div>';

 chatEl.insertAdjacentHTML('afterbegin', playerHtml);

 /* CTA nach Delay */
 var delayMin = parseInt(room.cta_delay_minutes || 0) || 0;
 if(room.cta_enabled && room.cta_url){
  if(delayMin > 0){
   setTimeout(function(){ showCta(chatEl, room); }, delayMin * 60 * 1000);
  } else {
   /* Wenn kein Delay: CTA bei 80% Video-Dauer */
   var video = chatEl.querySelector('video');
   if(video){
    video.addEventListener('timeupdate', function(){
     if(video.duration && video.currentTime > video.duration * 0.8 && !chatEl.querySelector('.gc-ev-cta')){
      showCta(chatEl, room);
     }
    });
   } else {
    /* iframe: nach geschaetzter Dauer */
    var estMin = parseInt(room.duration_minutes || 45);
    setTimeout(function(){ showCta(chatEl, room); }, estMin * 0.8 * 60 * 1000);
   }
  }
 }

 /* Fake Viewer Count Animation */
 var viewerEl = chatEl.querySelector('.gc-ev-viewers');
 if(viewerEl){
  var base = randomViewers();
  setInterval(function(){
   base += Math.random() > 0.5 ? 1 : (base > 5 ? -1 : 1);
   viewerEl.textContent = '\uD83D\uDC41 ' + base;
  }, 15000);
 }
}

function showCta(chatEl, room){
 if(chatEl.querySelector('.gc-ev-cta')) return;
 var player = chatEl.querySelector('.gc-ev-player');
 if(!player) return;

 var ctaText = room.cta_text || 'Jetzt Kurs sichern';
 var ctaUrl = room.cta_url || '#';
 var courseTitle = room.target_course_title || '';

 var html = '<div class="gc-ev-cta">';
 if(courseTitle) html += '<div class="gc-ev-cta-title">' + esc(courseTitle) + '</div>';
 html += '<div class="gc-ev-cta-sub">' + esc(ctaText) + '</div>';
 html += '<a href="' + esc(ctaUrl) + '" class="gc-ev-cta-btn" target="_blank">\uD83D\uDC49 Jetzt sichern</a>';
 html += '</div>';

 player.insertAdjacentHTML('afterend', html);

 /* Chat-Nachricht als System-Info */
 var msgs = document.getElementById('gc-messages');
 if(msgs){
  var sysMsg = document.createElement('div');
  sysMsg.className = 'gc-msg gc-msg--system';
  sysMsg.innerHTML = '<span>\uD83C\uDF81 Sonderangebot: ' + esc(ctaText) + '</span>';
  msgs.appendChild(sysMsg);
  msgs.scrollTop = msgs.scrollHeight;
 }
}

function randomViewers(){ return Math.floor(Math.random() * 20) + 12; }
function esc(s){ return s ? s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;') : ''; }

})();
