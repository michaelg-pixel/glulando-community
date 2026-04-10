/**
 * admin-feed-post-link-fix.js v2.0
 * v2.0: Komplett — Widget erstellen falls noetig, Feed bei Community-Switch
 *       neu laden, Posts korrekt auf /posts/:id verlinken
 * v1.0: Nur Link-Fix
 */
(function(){
'use strict';

/* ── 1) Klick-Handler: /posts/:id statt /community/post/:id ── */
document.addEventListener('click', function(e){
 var post = e.target.closest('.acb-post[data-id]');
 if(!post) return;
 e.stopPropagation();
 e.preventDefault();
 var id = post.dataset.id;
 if(id && typeof Router !== 'undefined') Router.navigate('/posts/' + id);
}, true);

/* ── 2) Feed laden + rendern ── */
function renderPosts(el, posts){
 if(!posts || !posts.length){
  el.innerHTML = '<div style="text-align:center;padding:12px;color:#94a3b8;font-size:12px">Noch keine Beitr\u00e4ge</div>';
  return;
 }
 var colors = ['#6366f1','#0ea5e9','#10b981','#f59e0b','#ef4444','#8b5cf6','#ec4899','#14b8a6'];
 el.innerHTML = posts.map(function(p){
  var name = (p.author && p.author.name) || p.author_name || p.user_name || 'Unbekannt';
  var avatar = (p.author && p.author.avatar) || p.author_avatar || null;
  var ini = name.charAt(0).toUpperCase();
  var ago = typeof H !== 'undefined' && H.ago ? H.ago(p.created_at) : '';
  var txt = (p.content || p.body || '').replace(/<[^>]*>/g, '');
  var preview = txt.length > 80 ? txt.substring(0, 80) + '...' : txt;
  var likes = p.likes_count || p.like_count || 0;
  var comments = p.comments_count || p.comment_count || 0;
  var h = 0; for(var i = 0; i < name.length; i++) h = name.charCodeAt(i) + ((h << 5) - h);
  var bgCol = colors[Math.abs(h) % colors.length];
  var avHtml = avatar
   ? '<img src="' + H.esc(avatar) + '" class="acb-post-av" style="object-fit:cover" onerror="this.style.display=\'none\'">'
   : '<div class="acb-post-av" style="background:' + bgCol + '">' + H.esc(ini) + '</div>';
  return '<div class="acb-post" data-id="' + p.id + '" style="cursor:pointer">' +
   '<div class="acb-post-head">' + avHtml +
    '<div style="flex:1;min-width:0">' +
     '<div class="acb-post-name">' + H.esc(name) + '</div>' +
     '<div class="acb-post-time">' + ago + '</div>' +
    '</div>' +
   '</div>' +
   '<div class="acb-post-text">' + H.esc(preview) + '</div>' +
   '<div class="acb-post-stats">' +
    '<span>\u2764\uFE0F ' + likes + '</span>' +
    '<span>\uD83D\uDCAC ' + comments + '</span>' +
   '</div>' +
  '</div>';
 }).join('');
}

async function loadFeed(webappId){
 var el = document.getElementById('acb-posts-body');
 if(!el){
  /* Widget erstellen falls nicht vorhanden */
  var side = document.querySelector('.ask-side');
  if(!side) return;
  var box = document.createElement('div');
  box.id = 'ask-posts-widget';
  box.className = 'ask-box';
  box.innerHTML = '<div class="ask-bh"><span>\uD83D\uDCAC Community Feed</span><a href="#" id="acb-feed-link" style="font-size:11px;color:#1E40AF;text-decoration:none;font-weight:500">Alle &rarr;</a></div><div class="ask-bp" id="acb-posts-body"><div style="text-align:center;padding:8px;color:#94a3b8;font-size:12px">Lade...</div></div>';
  var coms = document.getElementById('ask-coms');
  if(coms && coms.nextSibling) side.insertBefore(box, coms.nextSibling);
  else side.appendChild(box);
  box.querySelector('#acb-feed-link')?.addEventListener('click', function(e){
   e.preventDefault(); Router.navigate('/community');
  });
  el = document.getElementById('acb-posts-body');
 }
 if(!el) return;
 el.innerHTML = '<div style="text-align:center;padding:8px;color:#94a3b8;font-size:12px">Lade...</div>';
 try {
  var url = '/feed?limit=5' + (webappId ? '&webapp_id=' + webappId : '');
  var d = await API.get(url);
  var posts = d?.posts || d?.data || [];
  renderPosts(el, posts);
 } catch(e){
  el.innerHTML = '<div style="color:#94a3b8;font-size:12px;padding:8px">Feed nicht verf\u00fcgbar</div>';
 }
}

/* ── 3) Community-Switch: Feed neu laden ── */
window.addEventListener('community-switch', function(e){
 if(location.pathname !== '/admin/home') return;
 var wid = e.detail?.webapp_id;
 setTimeout(function(){ loadFeed(wid); }, 300);
});

/* ── 4) Initial-Load sicherstellen ── */
function tryInitFeed(){
 if(location.pathname !== '/admin/home') return;
 if(document.querySelector('.ask-side') && !document.getElementById('ask-posts-widget')){
  loadFeed();
 }
}

/* Nach Page-Render pruefen */
var _initObs = new MutationObserver(function(){
 if(location.pathname !== '/admin/home') return;
 if(document.querySelector('.ask-side') && !document.getElementById('ask-posts-widget')){
  _initObs.disconnect();
  setTimeout(function(){ loadFeed(); }, 400);
 }
});
_initObs.observe(document.body, {childList:true, subtree:true});

/* Route-Wechsel */
var _lastP = '';
setInterval(function(){
 var p = location.pathname;
 if(p !== _lastP){
  _lastP = p;
  if(p === '/admin/home') setTimeout(tryInitFeed, 500);
 }
}, 800);

})();
