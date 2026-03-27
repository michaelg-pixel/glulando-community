/**
 * glulando — Gruppen-Feed Mobile v2.0
 * v2.0: NUR Feed in Gruppen — kein Chat, kein Tab
 * Selbes Community-Feed Layout: Composer + Post-Karten
 */
(function() {
 var _origPageChatRoom = window.PageChatRoom || null;
 if (!_origPageChatRoom) return;

 async function PageChatRoomFeedOnly(params, el) {
  var roomId = params.id;
  var check = await API.get('/chat-rooms/' + roomId + '/messages?limit=1');
  if (!check?.room || check.room.type !== 'group') {
   return _origPageChatRoom(params, el);
  }
  var room = check.room;
  var rName = ((room.emoji || '') + ' ' + (room.name || 'Gruppe')).trim();
  Layout.setTitle(rName);

  el.innerHTML =
   '<div class="gf-mobile-head">' +
    '<button class="btn btn-ghost btn-sm" id="gf-back" style="padding:6px;">' + icon('close') + '</button>' +
    '<span class="font-semibold truncate" style="flex:1;min-width:0;">' + H.esc(rName) + '</span>' +
    '<span class="text-sm text-muted">' + (room.member_count || '') + ' Mitglieder</span>' +
    '<button class="btn btn-ghost btn-sm" id="gf-info" style="font-size:18px;">&#8942;</button>' +
   '</div>' +
   '<div id="gf-feed-wrap"></div>';
  injectMobileCSS();

  document.getElementById('gf-back')?.addEventListener('click', function() { Router.navigate('/messages'); });
  document.getElementById('gf-info')?.addEventListener('click', async function() {
   this.disabled = true;
   try {
    var r = await API.get('/chat-rooms/' + roomId + '/messages?limit=1');
    if (r?.room && typeof showGroupInfo === 'function') showGroupInfo(r.room);
   } catch(e) {}
   this.disabled = false;
  });

  loadMobileFeed(roomId);
 }

 var _mPage = 1;
 async function loadMobileFeed(roomId) {
  var wrap = document.getElementById('gf-feed-wrap');
  if (!wrap) return;
  _mPage = 1;

  wrap.innerHTML =
   '<div class="gf-m-composer card mb-3"><div class="card-body">' +
    '<textarea class="form-textarea" id="gf-m-txt" placeholder="Was beschaeftigt dich gerade?" rows="3" style="resize:vertical;"></textarea>' +
    '<div id="gf-m-img-prev" style="display:none;margin-top:10px;position:relative;">' +
     '<img id="gf-m-prev-src" style="max-height:180px;border-radius:8px;">' +
     '<button class="btn btn-ghost btn-sm" id="gf-m-rm-img" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:50%;width:26px;height:26px;padding:0;">&#10005;</button>' +
    '</div>' +
    '<div class="flex justify-between items-center mt-3">' +
     '<label class="btn btn-ghost btn-sm" style="cursor:pointer">&#128444;&#65039; Bild<input type="file" id="gf-m-img" accept="image/*" style="display:none;"></label>' +
     '<div class="flex gap-2 items-center">' +
      '<span class="text-sm text-muted" id="gf-m-chars">0/5000</span>' +
      '<button class="btn btn-primary btn-sm" id="gf-m-post">Posten</button>' +
     '</div>' +
    '</div>' +
   '</div></div>' +
   '<div id="gf-m-list"></div>' +
   '<div id="gf-m-more" class="flex justify-center mt-3" style="display:none;">' +
    '<button class="btn btn-ghost btn-sm" id="gf-m-load-more">Mehr laden</button>' +
   '</div>';

  var mediaUrl = null;

  document.getElementById('gf-m-txt')?.addEventListener('input', function(e) {
   document.getElementById('gf-m-chars').textContent = e.target.value.length + '/5000';
  });
  document.getElementById('gf-m-img')?.addEventListener('change', async function(e) {
   var f = e.target.files[0]; if (!f) return;
   if (f.size > 5*1024*1024) { Toast.error('Max 5 MB'); return; }
   var fd = new FormData(); fd.append('file', f); fd.append('purpose', 'post');
   Toast.info('Hochladen...');
   try {
    var r = await fetch(API.base + '/upload/image', { method: 'POST', headers: { 'Authorization': 'Bearer ' + State.token }, credentials: 'include', body: fd });
    var d = await r.json();
    if (r.ok && d.data?.url) { mediaUrl = d.data.url; document.getElementById('gf-m-prev-src').src = mediaUrl; document.getElementById('gf-m-img-prev').style.display = 'block'; }
    else Toast.error('Upload fehlgeschlagen');
   } catch(err) { Toast.error('Fehler'); }
   e.target.value = '';
  });
  document.getElementById('gf-m-rm-img')?.addEventListener('click', function() { mediaUrl = null; document.getElementById('gf-m-img-prev').style.display = 'none'; });

  document.getElementById('gf-m-post')?.addEventListener('click', async function() {
   var txt = document.getElementById('gf-m-txt')?.value?.trim();
   if (!txt && !mediaUrl) { Toast.error('Beitrag darf nicht leer sein'); return; }
   this.disabled = true; this.textContent = 'Wird gepostet...';
   var body = { content: txt }; if (mediaUrl) { body.media_url = mediaUrl; body.media_type = 'image'; }
   var res = await API.post('/chat-rooms/' + roomId + '/feed', body);
   if (res) { Toast.success('Gepostet!'); document.getElementById('gf-m-txt').value = ''; document.getElementById('gf-m-chars').textContent = '0/5000'; mediaUrl = null; document.getElementById('gf-m-img-prev').style.display = 'none'; _mPage = 1; await fetchMobile(roomId); }
   this.disabled = false; this.textContent = 'Posten';
  });
  document.getElementById('gf-m-load-more')?.addEventListener('click', function() { _mPage++; fetchMobile(roomId, true); });
  await fetchMobile(roomId);
 }

 async function fetchMobile(roomId, append) {
  var list = document.getElementById('gf-m-list'); if (!list) return;
  if (!append) list.innerHTML = '<div class="card"><div class="card-body skeleton" style="height:100px"></div></div>';
  var data = await API.get('/chat-rooms/' + roomId + '/feed?page=' + _mPage + '&limit=20');
  if (!data?.posts?.length && !append) {
   list.innerHTML = '<div class="empty-state"><div class="icon">&#128221;</div><h3>Noch keine Beitraege</h3><p class="text-muted">Starte die Diskussion!</p></div>';
   var m = document.getElementById('gf-m-more'); if (m) m.style.display = 'none'; return;
  }
  var html = (data.posts || []).map(renderMobilePost).join('');
  if (append) list.insertAdjacentHTML('beforeend', html); else list.innerHTML = html;
  bindMobileEvents(list, roomId);
  var more = document.getElementById('gf-m-more');
  if (more) more.style.display = (data.pagination?.page < data.pagination?.total_pages) ? 'flex' : 'none';
 }

 function renderMobilePost(p) {
  var i = (p.author?.name || '?')[0].toUpperCase(), n = H.esc(p.author?.name || 'Unbekannt');
  var badge = p.author?.role === 'admin' ? ' <span class="badge badge-info" style="font-size:10px;">Coach</span>' : '';
  var pin = p.is_pinned ? '<span class="badge badge-warning" style="font-size:10px;margin-left:6px;">&#128204; Angepinnt</span>' : '';
  var media = '';
  if (p.media_url && p.media_type === 'image') media = '<div style="margin:12px 0;"><img src="' + H.esc(p.media_url) + '" style="max-width:100%;max-height:400px;border-radius:8px;" loading="lazy"></div>';
  var likeIcon = p.liked_by_me ? '&#10084;&#65039;' : '&#128420;';
  var acts = '';
  if (p.is_mine) acts = '<button class="btn btn-ghost btn-sm gfm-del" data-id="' + p.id + '">&#128465;&#65039;</button>';
  return '<div class="card feed-post mb-3" data-post-id="' + p.id + '"><div class="card-body">' +
   '<div class="flex items-center gap-3 mb-3"><div class="avatar" style="width:40px;height:40px;font-size:16px;flex-shrink:0;">' + i + '</div>' +
   '<div style="flex:1;min-width:0;"><div class="font-semibold">' + n + badge + pin + '</div><div class="text-sm text-muted">' + H.ago(p.created_at) + '</div></div>' +
   '<div class="flex gap-1">' + acts + '</div></div>' +
   '<div style="white-space:pre-wrap;word-break:break-word;">' + H.esc(p.content || '') + '</div>' + media +
   '<div class="flex gap-3 mt-3" style="border-top:1px solid var(--border);padding-top:12px;">' +
    '<button class="btn btn-ghost btn-sm gfm-like" data-id="' + p.id + '">' + likeIcon + ' ' + (p.likes_count || 0) + '</button>' +
    '<button class="btn btn-ghost btn-sm gfm-cmt" data-id="' + p.id + '">&#128172; ' + (p.comments_count || 0) + ' Kommentare</button>' +
   '</div><div id="gfm-c-' + p.id + '" style="display:none;margin-top:12px;"></div></div></div>';
 }

 function bindMobileEvents(ct, roomId) {
  ct.querySelectorAll('.gfm-like').forEach(function(b) { b.onclick = async function() { await API.post('/posts/' + b.dataset.id + '/like'); fetchMobile(roomId); }; });
  ct.querySelectorAll('.gfm-del').forEach(function(b) { b.onclick = async function() { if (!confirm('Post loeschen?')) return; await API.del('/posts/' + b.dataset.id); Toast.success('Geloescht'); fetchMobile(roomId); }; });
  ct.querySelectorAll('.gfm-cmt').forEach(function(b) {
   b.onclick = async function() {
    var sec = document.getElementById('gfm-c-' + b.dataset.id); if (!sec) return;
    if (sec.style.display !== 'none') { sec.style.display = 'none'; return; }
    sec.style.display = 'block'; sec.innerHTML = '<div class="text-sm text-muted">Laden...</div>';
    var d = await API.get('/posts/' + b.dataset.id); if (!d) { sec.innerHTML = ''; return; }
    var cmts = d.comments || [];
    sec.innerHTML = (cmts.length ? cmts.map(function(c) {
     return '<div class="flex gap-2 mb-3"><div class="avatar" style="width:28px;height:28px;font-size:11px;flex-shrink:0;">' + (c.author?.name || '?')[0].toUpperCase() + '</div>' +
      '<div style="flex:1;min-width:0;"><div class="text-sm"><strong>' + H.esc(c.author?.name || '') + '</strong> <span class="text-muted">' + H.ago(c.created_at) + '</span></div>' +
      '<div class="text-sm" style="white-space:pre-wrap;">' + H.esc(c.content) + '</div></div>' +
      (c.is_mine ? '<button class="btn btn-ghost btn-sm gfm-dc" data-cid="' + c.id + '" style="font-size:12px;">&#128465;</button>' : '') + '</div>';
    }).join('') : '<div class="text-sm text-muted mb-3">Noch keine Kommentare</div>') +
    '<div class="flex gap-2 mt-3"><input class="form-input" style="flex:1;" placeholder="Kommentar schreiben..." id="gfm-ci-' + b.dataset.id + '"><button class="btn btn-primary btn-sm gfm-sc" data-id="' + b.dataset.id + '">Senden</button></div>';
    sec.querySelector('.gfm-sc')?.addEventListener('click', async function() {
     var inp = document.getElementById('gfm-ci-' + b.dataset.id); if (!inp?.value?.trim()) return;
     await API.post('/posts/' + b.dataset.id + '/comments', { content: inp.value.trim() });
     Toast.success('Kommentar gesendet'); inp.value = ''; sec.style.display = 'none'; setTimeout(function() { b.onclick(); }, 100); fetchMobile(roomId);
    });
    var ci = document.getElementById('gfm-ci-' + b.dataset.id);
    if (ci) ci.onkeydown = function(e) { if (e.key === 'Enter') sec.querySelector('.gfm-sc')?.click(); };
    sec.querySelectorAll('.gfm-dc').forEach(function(d) {
     d.onclick = async function() { if (!confirm('Loeschen?')) return; await API.del('/comments/' + d.dataset.cid); Toast.success('Geloescht'); sec.style.display = 'none'; setTimeout(function() { b.onclick(); }, 100); fetchMobile(roomId); };
    });
   };
  });
 }

 function injectMobileCSS() {
  if (document.getElementById('gfm-css')) return;
  var s = document.createElement('style'); s.id = 'gfm-css';
  s.textContent =
   '.gf-mobile-head{display:flex;align-items:center;gap:8px;padding:10px 16px;border-bottom:1px solid var(--border);margin-bottom:12px}' +
   '#gf-feed-wrap{padding:0 16px 16px;overflow-y:auto;flex:1}' +
   '@media(max-width:768px){#gf-feed-wrap{padding:0 12px 12px}}';
  document.head.appendChild(s);
 }

 Router.add('/messages/:id', PageChatRoomFeedOnly, { auth: true });
})();
