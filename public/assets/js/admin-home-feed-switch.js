/**
 * admin-home-feed-switch.js v1.0
 * FIX: Community Feed auf /admin/home aktualisiert sich bei Community-Switch
 * - Hört auf 'community-switch' Event
 * - Übergibt webapp_id an /feed Endpoint
 */
(function(){
'use strict';

var _feedWid = 0;

/* Posts neu laden mit webapp_id */
async function reloadFeed(webappId){
 var el = document.getElementById('acb-posts-body');
 if(!el) return;
 _feedWid = webappId || 0;
 el.innerHTML = '<div style="text-align:center;padding:8px;color:#94a3b8;font-size:12px">Lade...</div>';
 try {
  var url = '/feed?limit=3' + (_feedWid ? '&webapp_id=' + _feedWid : '');
  var d = await API.get(url);
  var posts = d?.posts || d?.data || [];
  if(!posts.length){
   el.innerHTML = '<div style="text-align:center;padding:12px;color:#94a3b8;font-size:12px">Noch keine Beitr\u00e4ge</div>';
   return;
  }
  el.innerHTML = posts.map(function(p){
   var name = (p.author && p.author.name) || p.author_name || p.user_name || 'Unbekannt';
   var avatar = (p.author && p.author.avatar) || p.author_avatar || null;
   var ini = name.charAt(0).toUpperCase();
   var ago = typeof H !== 'undefined' && H.ago ? H.ago(p.created_at) : '';
   var txt = (p.content || p.body || '').replace(/<[^>]*>/g, '');
   var preview = txt.length > 80 ? txt.substring(0, 80) + '...' : txt;
   var likes = p.likes_count || p.like_count || 0;
   var comments = p.comments_count || p.comment_count || 0;
   var colors = ['#6366f1','#0ea5e9','#10b981','#f59e0b','#ef4444','#8b5cf6','#ec4899','#14b8a6'];
   var h = 0; for(var i = 0; i < name.length; i++) h = name.charCodeAt(i) + ((h << 5) - h);
   var bgCol = colors[Math.abs(h) % colors.length];
   var avHtml = avatar
    ? '<img src="' + H.esc(avatar) + '" class="acb-post-av" style="object-fit:cover" onerror="this.outerHTML=\'<div class=acb-post-av style=background:' + bgCol + '>' + H.esc(ini) + '</div>\'">'
    : '<div class="acb-post-av" style="background:' + bgCol + '">' + H.esc(ini) + '</div>';
   return '<div class="acb-post" data-id="' + p.id + '">' +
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
  el.querySelectorAll('.acb-post').forEach(function(p){
   p.addEventListener('click', function(){
    Router.navigate('/community/post/' + p.dataset.id);
   });
  });
 } catch(e){
  el.innerHTML = '<div style="color:#94a3b8;font-size:12px;padding:8px">Feed nicht verf\u00fcgbar</div>';
 }
}

/* Community-Switch abfangen */
window.addEventListener('community-switch', function(e){
 if(location.pathname !== '/admin/home') return;
 var wid = e.detail?.webapp_id;
 if(wid) reloadFeed(wid);
});

})();
