/**
 * glulando — Gruppen-Feed v1.0
 * Feed-Layout (Beitraege, Likes, Kommentare) in Gruppen-Chats
 * Injiziert Tab-Leiste (Chat | Feed) in Gruppen-Ansicht
 */
(function() {
    // Originale PageChatRoom merken
    const _origPageChatRoom = window.PageChatRoom || null;
    if (!_origPageChatRoom) return;

    // Patched Version mit Tabs
    async function PageChatRoomWithFeed(params, el) {
        const roomId = params.id;
        // Raum-Info holen um type zu pruefen
        const check = await API.get('/chat-rooms/' + roomId + '/messages?limit=1');
        if (!check?.room || check.room.type !== 'group') {
            return _origPageChatRoom(params, el);
        }
        const room = check.room;
        const rName = (room.emoji || '') + ' ' + (room.name || 'Gruppe');
        Layout.setTitle(rName.trim());

        el.innerHTML = '<div class="gf-wrap">' +
            '<div class="gf-header">' +
                '<button class="btn btn-ghost btn-sm" id="gf-back" style="padding:6px;">' + icon('close') + '</button>' +
                '<span class="font-semibold truncate" style="flex:1;min-width:0;">' + H.esc(rName) + '</span>' +
                '<span class="text-sm text-muted">' + (room.member_count || '') + ' Mitglieder</span>' +
            '</div>' +
            '<div class="gf-tabs">' +
                '<button class="gf-tab active" data-tab="chat">Chat</button>' +
                '<button class="gf-tab" data-tab="feed">Feed</button>' +
            '</div>' +
            '<div id="gf-content"></div>' +
        '</div>';
        injectGfCSS();

        document.getElementById('gf-back')?.addEventListener('click', function() { Router.navigate('/messages'); });

        let activeTab = 'chat';
        el.querySelectorAll('.gf-tab').forEach(function(t) {
            t.addEventListener('click', function() {
                if (t.dataset.tab === activeTab) return;
                activeTab = t.dataset.tab;
                el.querySelectorAll('.gf-tab').forEach(function(x) { x.classList.remove('active'); });
                t.classList.add('active');
                if (activeTab === 'chat') showChat(roomId, room, el);
                else showFeed(roomId, el);
            });
        });

        showChat(roomId, room, el);
    }

    // ── Chat-Tab: delegiert an Original-Logik ──
    function showChat(roomId, room, parentEl) {
        var content = document.getElementById('gf-content');
        if (!content) return;
        // Wir brauchen den Chat-Inhalt im gf-content Container
        content.innerHTML = '<div id="gf-chat-inner"></div>';
        var inner = document.getElementById('gf-chat-inner');
        // Original PageChatRoom in den inner-Container rendern
        _origPageChatRoom({ id: roomId }, inner);
    }

    // ── Feed-Tab ──
    let _gfPage = 1;
    async function showFeed(roomId, parentEl) {
        var content = document.getElementById('gf-content');
        if (!content) return;
        _gfPage = 1;

        content.innerHTML =
            '<div class="gf-composer card mb-3">' +
                '<div class="card-body">' +
                    '<textarea class="form-textarea" id="gf-post-text" placeholder="Was gibt es Neues?" rows="3" style="resize:vertical;"></textarea>' +
                    '<div id="gf-media-prev" style="display:none;margin-top:10px;position:relative;">' +
                        '<img id="gf-prev-img" style="max-height:180px;border-radius:8px;">' +
                        '<button class="btn btn-ghost btn-sm" id="gf-rm-media" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:50%;width:26px;height:26px;padding:0;">&#10005;</button>' +
                    '</div>' +
                    '<div class="flex justify-between items-center mt-3">' +
                        '<label class="btn btn-ghost btn-sm" style="cursor:pointer;" title="Bild">' +
                            '&#128444;&#65039; Bild <input type="file" id="gf-img-input" accept="image/*" style="display:none;">' +
                        '</label>' +
                        '<div class="flex gap-2 items-center">' +
                            '<span class="text-sm text-muted" id="gf-chars">0/5000</span>' +
                            '<button class="btn btn-primary btn-sm" id="gf-submit">Posten</button>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
            '</div>' +
            '<div id="gf-feed-list"></div>' +
            '<div id="gf-feed-more" class="flex justify-center mt-3" style="display:none;">' +
                '<button class="btn btn-ghost btn-sm" id="gf-load-more">Mehr laden</button>' +
            '</div>';

        var mediaUrl = null;

        // Char count
        document.getElementById('gf-post-text')?.addEventListener('input', function(e) {
            document.getElementById('gf-chars').textContent = e.target.value.length + '/5000';
        });

        // Image upload
        document.getElementById('gf-img-input')?.addEventListener('change', async function(e) {
            var file = e.target.files[0];
            if (!file) return;
            if (file.size > 5 * 1024 * 1024) { Toast.error('Max 5 MB'); return; }
            var fd = new FormData(); fd.append('file', file); fd.append('purpose', 'post');
            Toast.info('Bild wird hochgeladen...');
            try {
                var res = await fetch(API.base + '/admin/upload/image', {
                    method: 'POST', headers: { 'Authorization': 'Bearer ' + State.token }, credentials: 'include', body: fd
                });
                var d = await res.json();
                if (res.ok && d.data?.url) {
                    mediaUrl = d.data.url;
                    document.getElementById('gf-prev-img').src = mediaUrl;
                    document.getElementById('gf-media-prev').style.display = 'block';
                } else Toast.error('Upload fehlgeschlagen');
            } catch(err) { Toast.error('Upload-Fehler'); }
            e.target.value = '';
        });

        document.getElementById('gf-rm-media')?.addEventListener('click', function() {
            mediaUrl = null;
            document.getElementById('gf-media-prev').style.display = 'none';
        });

        // Submit
        document.getElementById('gf-submit')?.addEventListener('click', async function() {
            var txt = document.getElementById('gf-post-text')?.value?.trim();
            if (!txt && !mediaUrl) { Toast.error('Beitrag darf nicht leer sein'); return; }
            var btn = document.getElementById('gf-submit');
            btn.disabled = true; btn.textContent = 'Wird gepostet...';
            var body = { content: txt };
            if (mediaUrl) { body.media_url = mediaUrl; body.media_type = 'image'; }
            var res = await API.post('/chat-rooms/' + roomId + '/feed', body);
            if (res) {
                Toast.success('Gepostet!');
                document.getElementById('gf-post-text').value = '';
                document.getElementById('gf-chars').textContent = '0/5000';
                mediaUrl = null;
                document.getElementById('gf-media-prev').style.display = 'none';
                _gfPage = 1;
                await loadGfFeed(roomId);
            }
            btn.disabled = false; btn.textContent = 'Posten';
        });

        document.getElementById('gf-load-more')?.addEventListener('click', function() {
            _gfPage++; loadGfFeed(roomId, true);
        });

        await loadGfFeed(roomId);
    }

    async function loadGfFeed(roomId, append) {
        var list = document.getElementById('gf-feed-list');
        if (!list) return;
        if (!append) list.innerHTML = '<div class="card"><div class="card-body skeleton" style="height:100px"></div></div>';

        var data = await API.get('/chat-rooms/' + roomId + '/feed?page=' + _gfPage + '&limit=20');
        if (!data?.posts?.length && !append) {
            list.innerHTML = '<div class="empty-state"><div class="icon">&#128221;</div><h3>Noch keine Beitraege</h3><p class="text-muted">Starte die Diskussion!</p></div>';
            document.getElementById('gf-feed-more').style.display = 'none';
            return;
        }
        var html = (data.posts || []).map(function(p) { return renderGfPost(p, data.is_admin); }).join('');
        if (append) list.insertAdjacentHTML('beforeend', html);
        else list.innerHTML = html;

        bindGfEvents(list, roomId);
        var more = document.getElementById('gf-feed-more');
        if (more) more.style.display = (data.pagination?.page < data.pagination?.total_pages) ? 'flex' : 'none';
    }

    function renderGfPost(p, isAdmin) {
        var init = (p.author?.name || '?')[0].toUpperCase();
        var name = H.esc(p.author?.name || 'Unbekannt');
        var badge = p.author?.role === 'admin' ? ' <span class="badge badge-info" style="font-size:10px;">Coach</span>' : '';
        var pin = p.is_pinned ? '<span class="badge badge-warning" style="font-size:10px;margin-left:6px;">&#128204;</span>' : '';
        var media = '';
        if (p.media_url && p.media_type === 'image') {
            media = '<div style="margin:10px 0;"><img src="' + H.esc(p.media_url) + '" style="max-width:100%;max-height:360px;border-radius:8px;" loading="lazy"></div>';
        }
        var likeIcon = p.liked_by_me ? '&#10084;&#65039;' : '&#128420;';
        var actions = '';
        if (p.is_mine) actions = '<button class="btn btn-ghost btn-sm gf-del" data-id="' + p.id + '">&#128465;&#65039;</button>';

        return '<div class="card feed-post mb-3" data-post-id="' + p.id + '">' +
            '<div class="card-body">' +
                '<div class="flex items-center gap-3 mb-3">' +
                    '<div class="avatar" style="width:38px;height:38px;font-size:15px;flex-shrink:0;">' + init + '</div>' +
                    '<div style="flex:1;min-width:0;">' +
                        '<div class="font-semibold">' + name + badge + pin + '</div>' +
                        '<div class="text-sm text-muted">' + H.ago(p.created_at) + '</div>' +
                    '</div>' +
                    '<div class="flex gap-1">' + actions + '</div>' +
                '</div>' +
                '<div class="post-content" style="white-space:pre-wrap;word-break:break-word;">' + H.esc(p.content || '') + '</div>' +
                media +
                '<div class="flex gap-3 mt-3" style="border-top:1px solid var(--border);padding-top:10px;">' +
                    '<button class="btn btn-ghost btn-sm gf-like" data-id="' + p.id + '">' + likeIcon + ' ' + (p.likes_count || 0) + '</button>' +
                    '<button class="btn btn-ghost btn-sm gf-cmt-toggle" data-id="' + p.id + '">&#128172; ' + (p.comments_count || 0) + '</button>' +
                '</div>' +
                '<div class="gf-comments" id="gf-cmt-' + p.id + '" style="display:none;margin-top:10px;"></div>' +
            '</div></div>';
    }

    function bindGfEvents(container, roomId) {
        container.querySelectorAll('.gf-like').forEach(function(b) {
            b.onclick = async function() {
                await API.post('/posts/' + b.dataset.id + '/like');
                loadGfFeed(roomId);
            };
        });
        container.querySelectorAll('.gf-del').forEach(function(b) {
            b.onclick = async function() {
                if (!confirm('Post loeschen?')) return;
                await API.del('/posts/' + b.dataset.id);
                Toast.success('Geloescht');
                loadGfFeed(roomId);
            };
        });
        container.querySelectorAll('.gf-cmt-toggle').forEach(function(b) {
            b.onclick = async function() {
                var sec = document.getElementById('gf-cmt-' + b.dataset.id);
                if (!sec) return;
                if (sec.style.display !== 'none') { sec.style.display = 'none'; return; }
                sec.style.display = 'block';
                sec.innerHTML = '<div class="text-sm text-muted">Laden...</div>';
                var d = await API.get('/posts/' + b.dataset.id);
                if (!d) { sec.innerHTML = '<div class="text-sm text-muted">Fehler</div>'; return; }
                var cmts = d.comments || [];
                sec.innerHTML = (cmts.length ? cmts.map(function(c) {
                    return '<div class="flex gap-2 mb-2">' +
                        '<div class="avatar" style="width:26px;height:26px;font-size:11px;flex-shrink:0;">' + (c.author?.name||'?')[0].toUpperCase() + '</div>' +
                        '<div style="flex:1;min-width:0;">' +
                            '<div class="text-sm"><strong>' + H.esc(c.author?.name||'') + '</strong> <span class="text-muted">' + H.ago(c.created_at) + '</span></div>' +
                            '<div class="text-sm" style="white-space:pre-wrap;">' + H.esc(c.content) + '</div>' +
                        '</div>' +
                        (c.is_mine ? '<button class="btn btn-ghost btn-sm gf-del-cmt" data-cid="' + c.id + '" data-pid="' + b.dataset.id + '" style="font-size:11px;">&#128465;</button>' : '') +
                    '</div>';
                }).join('') : '<div class="text-sm text-muted mb-2">Noch keine Kommentare</div>') +
                '<div class="flex gap-2 mt-2">' +
                    '<input class="form-input" style="flex:1;" placeholder="Kommentar..." id="gf-ci-' + b.dataset.id + '">' +
                    '<button class="btn btn-primary btn-sm gf-send-cmt" data-id="' + b.dataset.id + '">Senden</button>' +
                '</div>';

                sec.querySelector('.gf-send-cmt')?.addEventListener('click', async function() {
                    var inp = document.getElementById('gf-ci-' + b.dataset.id);
                    if (!inp?.value?.trim()) return;
                    await API.post('/posts/' + b.dataset.id + '/comments', { content: inp.value.trim() });
                    Toast.success('Kommentar gesendet');
                    inp.value = '';
                    b.onclick();
                    setTimeout(function() { b.onclick(); }, 120);
                    loadGfFeed(roomId);
                });

                var ciInput = document.getElementById('gf-ci-' + b.dataset.id);
                if (ciInput) ciInput.addEventListener('keydown', function(e) { if (e.key === 'Enter') sec.querySelector('.gf-send-cmt')?.click(); });

                sec.querySelectorAll('.gf-del-cmt').forEach(function(d) {
                    d.onclick = async function() {
                        if (!confirm('Kommentar loeschen?')) return;
                        await API.del('/comments/' + d.dataset.cid);
                        Toast.success('Geloescht');
                        b.onclick(); setTimeout(function() { b.onclick(); }, 120);
                        loadGfFeed(roomId);
                    };
                });
            };
        });
    }

    function injectGfCSS() {
        if (document.getElementById('gf-feed-css')) return;
        var s = document.createElement('style'); s.id = 'gf-feed-css';
        s.textContent = '.gf-wrap{display:flex;flex-direction:column;height:calc(100dvh - var(--header-h,64px) - 48px)}' +
            '.gf-header{display:flex;align-items:center;gap:8px;padding:10px 16px;border-bottom:1px solid var(--border);flex-shrink:0}' +
            '.gf-tabs{display:flex;border-bottom:1px solid var(--border);flex-shrink:0}' +
            '.gf-tab{flex:1;padding:10px;text-align:center;font-size:14px;font-weight:600;background:none;border:none;color:var(--text-muted);cursor:pointer;border-bottom:2px solid transparent;transition:all .2s}' +
            '.gf-tab.active{color:var(--primary);border-bottom-color:var(--primary)}' +
            '.gf-tab:hover{color:var(--text)}' +
            '#gf-content{flex:1;overflow-y:auto;padding:12px 16px}' +
            '.gf-composer textarea{min-height:70px}' +
            '@media(max-width:768px){.gf-wrap{height:calc(100dvh - 56px - 16px)}#gf-content{padding:10px 12px}}';
        document.head.appendChild(s);
    }

    // Route ueberschreiben
    Router.add('/messages/:id', PageChatRoomWithFeed, { auth: true });
})();
