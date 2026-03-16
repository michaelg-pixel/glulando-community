/**
 * glulando — Community Feed Enhance v3.0
 * v3.0: Refactored — Helpers + PostDetail ausgelagert
 * Abhaengig von: community-helpers.js (MUSS vorher laden)
 */

Router.add('/feed', async function PageFeedEnhanced(_, el) {
    Layout.setTitle('Community');
    const isAdmin = State.user?.role === 'admin' || State.user?.role === 'superadmin';
    let page = 1, loading = false, hasMore = true, mediaUrl = null, videoUrl = null, searchQuery = '';

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4 flex-wrap gap-2">
        <h1 class="page-title" style="margin:0">Community Feed</h1>
        <div class="flex gap-2">
            <a href="/feed/bookmarks" data-link class="btn btn-ghost btn-sm">\uD83D\uDD16 Gemerkt</a>
            ${isAdmin ? '<a href="/admin/community-calendar" data-link class="btn btn-ghost btn-sm">\uD83D\uDCC5 Kalender</a>' : ''}
            <button class="btn btn-primary btn-sm" id="new-post-toggle">${icon('plus')} Beitrag</button>
        </div>
    </div>
    <div id="feed-search-bar" class="mb-3" style="position:relative">
        <input class="form-input" id="feed-search" placeholder="Community durchsuchen... #hashtag" style="border-radius:12px;padding-left:36px;padding-right:36px">
        <span style="position:absolute;left:12px;top:50%;transform:translateY(-50%);font-size:14px;opacity:.5">\uD83D\uDD0D</span>
        <button id="feed-search-clear" style="display:none;position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;font-size:16px;opacity:.5;padding:4px">\u2715</button>
    </div>
    <div id="feed-search-info" style="display:none" class="mb-3">
        <div style="display:inline-flex;align-items:center;gap:8px;background:rgba(59,130,246,.08);border:1px solid rgba(59,130,246,.2);border-radius:10px;padding:6px 14px;font-size:13px">
            <span id="search-label"></span><button id="search-reset" style="background:none;border:none;cursor:pointer;font-size:14px;opacity:.6">\u2715</button>
        </div>
    </div>
    <div id="post-composer" class="card mb-4" style="display:none"><div class="card-body">
        <textarea class="form-textarea" id="post-content" placeholder="Was beschaeftigt dich gerade?" rows="3" style="resize:vertical"></textarea>
        <div id="post-media-preview" style="display:none;margin-top:12px;position:relative">
            <img id="post-preview-img" style="max-height:180px;border-radius:8px">
            <button class="btn btn-ghost btn-sm" id="remove-media" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:50%;width:28px;height:28px;padding:0">\u2715</button>
        </div>
        ${isAdmin ? `<div id="post-video-area" style="display:none;margin-top:12px;position:relative"><video id="post-video-el" style="max-height:180px;border-radius:8px" controls></video><button class="btn btn-ghost btn-sm" id="remove-video" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:50%;width:28px;height:28px;padding:0">\u2715</button></div>` : ''}
        <div class="flex justify-between items-center mt-3"><div class="flex gap-2">
            <label class="btn btn-ghost btn-sm" style="cursor:pointer">\uD83D\uDDBC\uFE0F Bild<input type="file" id="post-image-input" accept="image/*" style="display:none"></label>
            ${isAdmin ? '<label class="btn btn-ghost btn-sm" style="cursor:pointer">\uD83C\uDFAC Video<input type="file" id="post-video-input" accept="video/mp4,video/webm" style="display:none"></label>' : ''}
            ${isAdmin ? '<button class="btn btn-ghost btn-sm" id="insert-link-btn">\uD83D\uDD17 Link</button>' : ''}
            <button class="btn btn-ghost btn-sm" id="ai-assist-btn">\u2728 KI <span class="text-muted" style="font-size:10px">1 Cr.</span></button>
        </div><div class="flex gap-2 items-center">
            <span class="text-sm text-muted" id="post-char-count">0/5000</span>
            <button class="btn btn-primary btn-sm" id="submit-post">Posten</button>
        </div></div>
    </div></div>
    <div id="feed-list"></div>
    <div id="feed-sentinel" style="height:1px"></div>
    <div id="feed-loader" class="text-center py-4" style="display:none"><div class="skeleton" style="height:80px;border-radius:8px"></div></div>`;

    // ── Search ──
    function doSearch(q) { searchQuery = q; page = 1; hasMore = true; el.querySelector('#feed-list').innerHTML = ''; el.querySelector('#feed-search').value = q; el.querySelector('#feed-search-clear').style.display = q ? 'block' : 'none'; if (q) { el.querySelector('#feed-search-info').style.display = 'block'; el.querySelector('#search-label').textContent = `Ergebnisse fuer "${q}"`; } else el.querySelector('#feed-search-info').style.display = 'none'; loadPage(); }
    let searchTimer = null;
    el.querySelector('#feed-search').oninput = e => { clearTimeout(searchTimer); searchTimer = setTimeout(() => doSearch(e.target.value.trim()), 400); };
    el.querySelector('#feed-search').onkeydown = e => { if (e.key === 'Enter') { clearTimeout(searchTimer); doSearch(e.target.value.trim()); } };
    el.querySelector('#feed-search-clear').onclick = () => doSearch('');
    el.querySelector('#search-reset').onclick = () => doSearch('');
    el.addEventListener('click', e => { const tag = e.target.closest('.hashtag'); if (tag) { e.preventDefault(); doSearch('#' + tag.dataset.tag); window.scrollTo({ top: 0, behavior: 'smooth' }); } });

    // ── Composer ──
    el.querySelector('#new-post-toggle').onclick = () => { const c = el.querySelector('#post-composer'); c.style.display = c.style.display === 'none' ? 'block' : 'none'; if (c.style.display === 'block') el.querySelector('#post-content').focus(); };
    el.querySelector('#post-content').oninput = e => el.querySelector('#post-char-count').textContent = `${e.target.value.length}/5000`;
    el.querySelector('#remove-media').onclick = () => { mediaUrl = null; el.querySelector('#post-media-preview').style.display = 'none'; };

    if (isAdmin) {
        el.querySelector('#insert-link-btn')?.addEventListener('click', () => { const ta = el.querySelector('#post-content'); const url = prompt('URL eingeben:', 'https://'); if (!url || url === 'https://') return; const label = prompt('Button-Text (leer = nur Link):', ''); const pos = ta.selectionStart || ta.value.length; const insert = label ? `\n[button:${label}|${url}]\n` : url; ta.value = ta.value.substring(0, pos) + insert + ta.value.substring(pos); ta.dispatchEvent(new Event('input')); ta.focus(); });
        el.querySelector('#post-video-input')?.addEventListener('change', async e => { const file = e.target.files[0]; if (!file) return; if (file.size > 50 * 1024 * 1024) { Toast.error('Max 50 MB'); return; } Toast.info('Video wird hochgeladen...'); const fd = new FormData(); fd.append('file', file); fd.append('purpose', 'post_video'); try { const res = await fetch(API.base + '/admin/upload/media', { method: 'POST', headers: { 'Authorization': `Bearer ${State.token}` }, credentials: 'include', body: fd }); const d = await res.json(); if (res.ok && d.data?.url) { videoUrl = d.data.url; el.querySelector('#post-video-el').src = videoUrl; el.querySelector('#post-video-area').style.display = 'block'; Toast.success('Video bereit!'); } else Toast.error(d.message || 'Upload fehlgeschlagen'); } catch { Toast.error('Upload-Fehler'); } e.target.value = ''; });
        el.querySelector('#remove-video')?.addEventListener('click', () => { videoUrl = null; el.querySelector('#post-video-area').style.display = 'none'; });
    }
    el.querySelector('#post-image-input').onchange = async e => { const file = e.target.files[0]; if (!file) return; if (file.size > 5 * 1024 * 1024) { Toast.error('Max 5 MB'); return; } const fd = new FormData(); fd.append('file', file); fd.append('purpose', 'post'); Toast.info('Bild wird hochgeladen...'); try { const res = await fetch(API.base + '/admin/upload/image', { method: 'POST', headers: { 'Authorization': `Bearer ${State.token}` }, credentials: 'include', body: fd }); const d = await res.json(); if (res.ok && d.data?.url) { mediaUrl = d.data.url; el.querySelector('#post-preview-img').src = mediaUrl; el.querySelector('#post-media-preview').style.display = 'block'; Toast.success('Bereit!'); } else Toast.error('Upload fehlgeschlagen'); } catch { Toast.error('Upload-Fehler'); } e.target.value = ''; };

    el.querySelector('#ai-assist-btn').onclick = async () => { const ta = el.querySelector('#post-content'), text = ta.value.trim(); if (!text) { Toast.error('Schreibe zuerst etwas'); return; } const btn = el.querySelector('#ai-assist-btn'); btn.disabled = true; btn.textContent = '\u23F3...'; try { const res = await API.post('/community/improve-text', { text }); if (res?.improved_text) { ta.value = res.improved_text; ta.dispatchEvent(new Event('input')); Toast.success(`\u2728 Verbessert! (${res.credits_used || 1} Credit)`); } else if (res?.message?.includes('Credits')) { Toast.error(res.message); } else Toast.error('KI nicht verfuegbar'); } catch (e) { Toast.error(e?.message || 'KI-Fehler'); } btn.disabled = false; btn.innerHTML = '\u2728 KI <span class="text-muted" style="font-size:10px">1 Cr.</span>'; };

    el.querySelector('#submit-post').onclick = async () => { const content = el.querySelector('#post-content').value.trim(); if (!content && !mediaUrl && !videoUrl) { Toast.error('Beitrag darf nicht leer sein'); return; } const btn = el.querySelector('#submit-post'); btn.disabled = true; btn.textContent = 'Wird gepostet...'; const body = { content }; if (videoUrl) { body.media_url = videoUrl; body.media_type = 'video'; } else if (mediaUrl) { body.media_url = mediaUrl; body.media_type = 'image'; } const res = await API.post('/posts', body); if (res) { Toast.success('Gepostet!'); el.querySelector('#post-content').value = ''; el.querySelector('#post-char-count').textContent = '0/5000'; mediaUrl = null; videoUrl = null; el.querySelector('#post-media-preview').style.display = 'none'; if (el.querySelector('#post-video-area')) el.querySelector('#post-video-area').style.display = 'none'; el.querySelector('#post-composer').style.display = 'none'; doSearch(''); } btn.disabled = false; btn.textContent = 'Posten'; };

    // ── renderPost ──
    function renderPost(p) {
        const aInit = (p.author?.name || '?')[0].toUpperCase(), aName = H.esc(p.author?.name || 'Unbekannt'), aRole = p.author?.role || 'member';
        const badge = aRole === 'admin' || aRole === 'superadmin' ? ' <span class="badge badge-info" style="font-size:10px">Coach</span>' : '';
        const pin = p.is_pinned ? '<span class="badge badge-warning" style="font-size:10px;margin-left:6px">\uD83D\uDCCC</span>' : '';
        const media = renderMedia(p), salespageLink = renderSalespageBadge(p), bmActive = p.bookmarked_by_me;
        const acts = [];
        if (p.is_mine) acts.push(`<button class="btn btn-ghost btn-sm edit-post" data-id="${p.id}" title="Bearbeiten">\u270F\uFE0F</button>`);
        if (p.is_mine || isAdmin) acts.push(`<button class="btn btn-ghost btn-sm delete-post" data-id="${p.id}" title="Loeschen">\uD83D\uDDD1\uFE0F</button>`);
        acts.push(`<button class="btn btn-ghost btn-sm bookmark-btn" data-id="${p.id}" title="${bmActive ? 'Gemerkt' : 'Merken'}" style="${bmActive ? 'color:var(--primary)' : ''}">${bmActive ? '\uD83D\uDD16' : '\uD83C\uDFF7\uFE0F'}</button>`);
        if (isAdmin) { acts.push(`<button class="btn btn-ghost btn-sm pin-post" data-id="${p.id}">${p.is_pinned ? '\uD83D\uDCCC' : '\uD83D\uDCCD'}</button>`); acts.push(`<button class="btn btn-ghost btn-sm ai-comment-btn" data-id="${p.id}" title="KI-Kommentar">\uD83E\uDD16</button>`); }
        const avatar = p.author?.avatar ? `<img src="${H.esc(p.author.avatar)}" style="width:40px;height:40px;border-radius:50%;object-fit:cover;flex-shrink:0">` : `<div class="avatar" style="width:40px;height:40px;font-size:16px;flex-shrink:0">${aInit}</div>`;
        return `<div class="card feed-post mb-3" data-post-id="${p.id}" data-author-id="${p.author?.id || ''}"><div class="card-body">
            <div class="flex items-center gap-3 mb-3">${avatar}<div style="flex:1;min-width:0"><div class="font-semibold">${aName}${badge}${pin}</div><div class="text-sm text-muted">${H.ago(p.created_at)}</div></div><div class="flex gap-1">${acts.join('')}</div></div>
            <div class="post-content" style="white-space:pre-wrap;word-break:break-word;line-height:1.6" data-raw="${H.esc(p.content)}" data-role="${aRole}">${renderContent(p.content, aRole)}</div>${media}${salespageLink}
            <div class="post-actions flex items-center gap-3 mt-3" style="border-top:1px solid var(--border);padding-top:12px;flex-wrap:wrap">${reactionBar(p.id, p.my_reaction, p.reaction_counts || {})}
                <button class="btn btn-ghost btn-sm comment-toggle" data-id="${p.id}">\uD83D\uDCAC ${p.comments_count || 0}</button></div>
            <div class="comments-section" id="comments-${p.id}" style="display:none;margin-top:12px"></div>
        </div></div>`;
    }

    // ── bindEvents ──
    function bindEvents(container) {
        bindSharedPostEvents(container, () => doSearch(searchQuery), isAdmin);
        container.querySelectorAll('.ai-comment-btn').forEach(b => { b.onclick = async () => { b.disabled = true; b.textContent = '\u23F3'; try { const res = await API.post(`/admin/community-ai/suggest-comment/${b.dataset.id}`); if (res?.suggestion && confirm(`KI-Vorschlag (2 Cr.):\n\n${res.suggestion}\n\nJetzt posten?`)) { await API.post(`/admin/community-ai/comment/${b.dataset.id}`); Toast.success('KI-Kommentar gepostet!'); doSearch(searchQuery); } } catch { Toast.error('KI-Fehler'); } b.disabled = false; b.textContent = '\uD83E\uDD16'; }; });
        container.querySelectorAll('.comment-toggle').forEach(b => { b.onclick = async () => {
            const id = b.dataset.id, sec = document.getElementById(`comments-${id}`);
            if (sec.style.display !== 'none') { sec.style.display = 'none'; return; }
            sec.style.display = 'block';
            await loadAndRenderComments(id, sec, isAdmin);
        }; });
    }

    // ── Infinite Scroll ──
    async function loadPage() {
        if (loading || !hasMore) return; loading = true;
        el.querySelector('#feed-loader').style.display = 'block';
        const q = searchQuery ? `&search=${encodeURIComponent(searchQuery)}` : '';
        const data = await API.get(`/feed?page=${page}&limit=15${q}`);
        el.querySelector('#feed-loader').style.display = 'none'; loading = false;
        if (!data?.posts?.length) { hasMore = false; if (page === 1) el.querySelector('#feed-list').innerHTML = searchQuery ? '<div class="empty-state"><div class="icon">\uD83D\uDD0D</div><h3>Keine Ergebnisse</h3><p class="text-muted">Versuche einen anderen Suchbegriff</p></div>' : '<div class="empty-state"><div class="icon">\uD83D\uDCDD</div><h3>Noch keine Beitraege</h3><p class="text-muted">Starte die Diskussion!</p></div>'; return; }
        const frag = document.createElement('div');
        frag.innerHTML = data.posts.map(p => renderPost(p)).join('');
        bindEvents(frag);
        el.querySelector('#feed-list').appendChild(frag);
        if (page >= data.pagination.total_pages) hasMore = false; page++;
    }

    const observer = new IntersectionObserver(entries => { if (entries[0].isIntersecting) loadPage(); }, { rootMargin: '200px' });
    observer.observe(el.querySelector('#feed-sentinel'));
    await loadPage();
}, { auth: true });
