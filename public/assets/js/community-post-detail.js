/**
 * glulando — Community Post Detail + Bookmarks v1.3
 * v1.3: FIX (EU AI Act Art. 50) — KI-Badge fehlte im /posts/:id Detail-Header
 *       bei KI-Experten-/KI-Coach-Posts (is_ai_generated=1). Der Renderer setzte
 *       weder data-ai-generated noch eine von member-ai-label.js erkannte
 *       Name-Klasse, daher blieb der Post ohne Kennzeichnung. Jetzt: KI-Badge
 *       (und Coach-Badge) direkt inline neben dem Autornamen. Backend liefert
 *       is_ai_generated seit PostController v4.8 im show()-Response.
 * v1.2: Back-Link "Zurueck zum Feed / Community" auf /posts/:id entfernt
 * v1.1: FIX back-links rollenbasiert: Admin → /dashboard, Member → /feed
 * Abhaengig von community-helpers.js
 */

function _feedRoute(){
 return (State.user && (State.user.role === 'admin' || State.user.role === 'superadmin')) ? '/dashboard' : '/feed';
}

Router.add('/feed/bookmarks', async function PageBookmarks(_, el) {
    Layout.setTitle('Gemerkte Posts');
    var backRoute = _feedRoute();
    let page = 1, loading = false, hasMore = true;
    el.innerHTML = `<div class="flex items-center gap-3 mb-4"><a href="${backRoute}" data-link class="btn btn-ghost btn-sm">\u2190 Feed</a><h1 class="page-title" style="margin:0">\uD83D\uDD16 Gemerkte Posts</h1></div><div id="bm-list"></div><div id="bm-sentinel" style="height:1px"></div><div id="bm-loader" class="text-center py-4" style="display:none"><div class="skeleton" style="height:80px;border-radius:8px"></div></div>`;

    function renderBmPost(p) {
        const aInit = (p.author?.name || '?')[0].toUpperCase(), aName = H.esc(p.author?.name || 'Unbekannt'), aRole = p.author?.role || 'member';
        const badge = aRole === 'admin' || aRole === 'superadmin' ? ' <span class="badge badge-info" style="font-size:10px">Coach</span>' : '';
        const kiBadge = parseInt(p.is_ai_generated, 10) === 1 ? ' <span class="ai-badge" title="Dieser Inhalt wurde durch k\u00fcnstliche Intelligenz erstellt" style="display:inline-flex;align-items:center;font-size:9px;font-weight:700;color:#8b5cf6;background:rgba(139,92,246,.12);padding:1px 6px;border-radius:5px;margin-left:4px;vertical-align:middle;letter-spacing:.3px">\uD83E\uDD16 KI</span>' : '';
        const media = renderMedia(p);
        const avatar = p.author?.avatar ? `<img src="${H.esc(p.author.avatar)}" style="width:40px;height:40px;border-radius:50%;object-fit:cover;flex-shrink:0">` : `<div class="avatar" style="width:40px;height:40px;font-size:16px;flex-shrink:0">${aInit}</div>`;
        return `<div class="card feed-post mb-3" data-post-id="${p.id}"><div class="card-body"><div class="flex items-center gap-3 mb-3">${avatar}<div style="flex:1;min-width:0"><div class="font-semibold">${aName}${badge}${kiBadge}</div><div class="text-sm text-muted">${H.ago(p.created_at)}</div></div><button class="btn btn-ghost btn-sm bm-remove" data-id="${p.id}" title="Lesezeichen entfernen" style="color:var(--primary)">\uD83D\uDD16</button></div><div style="white-space:pre-wrap;word-break:break-word;line-height:1.6">${renderContent(p.content, aRole)}</div>${media}<div class="mt-3" style="border-top:1px solid var(--border);padding-top:10px"><a href="/posts/${p.id}" data-link class="btn btn-ghost btn-sm" style="font-size:13px">Zum Post \u2192</a></div></div></div>`;
    }

    async function loadBm() {
        if (loading || !hasMore) return; loading = true;
        el.querySelector('#bm-loader').style.display = 'block';
        const data = await API.get(`/bookmarks?page=${page}`);
        el.querySelector('#bm-loader').style.display = 'none'; loading = false;
        if (!data?.posts?.length) { hasMore = false; if (page === 1) el.querySelector('#bm-list').innerHTML = '<div class="empty-state"><div class="icon">\uD83D\uDD16</div><h3>Keine gemerkten Posts</h3><p class="text-muted">Tippe \uD83C\uDFF7\uFE0F bei einem Post um ihn zu merken</p></div>'; return; }
        const frag = document.createElement('div');
        frag.innerHTML = data.posts.map(p => renderBmPost(p)).join('');
        frag.querySelectorAll('.bm-remove').forEach(b => { b.onclick = async () => { await API.post(`/posts/${b.dataset.id}/bookmark`); b.closest('.feed-post').remove(); Toast.success('Lesezeichen entfernt'); }; });
        el.querySelector('#bm-list').appendChild(frag);
        if (page >= data.pagination.total_pages) hasMore = false; page++;
    }
    const obs = new IntersectionObserver(entries => { if (entries[0].isIntersecting) loadBm(); }, { rootMargin: '200px' });
    obs.observe(el.querySelector('#bm-sentinel'));
    await loadBm();
}, { auth: true });

Router.add('/posts/:id', async function PagePostDetail(params, el) {
    Layout.setTitle('Beitrag');
    const isAdmin = State.user?.role === 'admin' || State.user?.role === 'superadmin';
    const backRoute = _feedRoute();
    el.innerHTML = '<div class="skeleton" style="height:200px"></div>';
    const data = await API.get(`/posts/${params.id}`);
    if (!data?.post) { el.innerHTML = `<div class="empty-state"><div class="icon">\u274C</div><h3>Nicht gefunden</h3><a href="${backRoute}" data-link class="btn btn-primary mt-3">Zurueck</a></div>`; return; }

    const p = data.post, comments = data.comments || [], aRole = p.author?.role || 'member';
    const isCoachAuthor = aRole === 'admin' || aRole === 'superadmin';
    const coachBadge = isCoachAuthor ? ' <span class="badge badge-info" style="font-size:10px;background:rgba(0,168,132,.15);color:#00a884;padding:1px 6px;border-radius:4px;font-weight:600;vertical-align:middle">Coach</span>' : '';
    // EU AI Act Art. 50: KI-Kennzeichnung ist Pflicht bei is_ai_generated=1
    // (betrifft auch KI-Experten-/KI-Coach-Posts, die unter Admin-/Fake-UID laufen).
    const kiBadge = parseInt(p.is_ai_generated, 10) === 1 ? ' <span class="ai-badge" title="Dieser Inhalt wurde durch k\u00fcnstliche Intelligenz erstellt" style="display:inline-flex;align-items:center;font-size:10px;font-weight:700;color:#8b5cf6;background:rgba(139,92,246,.12);padding:2px 8px;border-radius:6px;margin-left:6px;vertical-align:middle;letter-spacing:.3px">\uD83E\uDD16 KI</span>' : '';
    const avatar = p.author?.avatar ? `<img src="${H.esc(p.author.avatar)}" style="width:48px;height:48px;border-radius:50%;object-fit:cover">` : `<div class="avatar" style="width:48px;height:48px;font-size:18px">${(p.author?.name || '?')[0].toUpperCase()}</div>`;
    const media = renderMedia(p);
    const salespageLink = renderSalespageBadge(p);
    const bmActive = p.bookmarked_by_me;
    const tree = buildCommentTree(comments);

    el.innerHTML = `<div class="card mb-4"><div class="card-body"><div class="flex items-center gap-3 mb-3">${avatar}<div style="flex:1"><div class="font-semibold">${H.esc(p.author?.name || '')}${coachBadge}${kiBadge}</div><div class="text-sm text-muted">${H.ago(p.created_at)}</div></div>
    <button class="btn btn-ghost btn-sm" id="detail-bm" style="${bmActive ? 'color:var(--primary)' : ''}">${bmActive ? '\uD83D\uDD16' : '\uD83C\uDFF7\uFE0F'}</button></div>
    <div style="white-space:pre-wrap;font-size:16px;line-height:1.6">${renderContent(p.content, aRole)}</div>${media}${salespageLink}
    <div class="flex items-center gap-3 mt-4 flex-wrap" style="border-top:1px solid var(--border);padding-top:12px">${reactionBar(p.id, p.my_reaction, p.reaction_counts)} <span class="text-sm text-muted" style="padding:8px">\uD83D\uDCAC ${p.comments_count}</span>
    ${isAdmin ? `<button class="btn btn-ghost btn-sm" id="detail-ai-comment" data-id="${p.id}">\uD83E\uDD16 KI-Kommentar</button>` : ''}</div></div></div>
    <div class="card"><div class="card-header"><h3>Kommentare</h3></div><div class="card-body" id="detail-comments-body">
    <div class="comments-list">${tree.length > 0 ? tree.map(c => renderCommentNode(c, params.id, 0, isAdmin)).join('') : '<p class="text-muted">Noch keine Kommentare.</p>'}</div>
    <div class="reply-indicator flex items-center gap-2 mb-2" style="display:none;font-size:12px;color:var(--primary-light);padding:4px 8px;background:rgba(59,130,246,.06);border-radius:8px">
        <span>\u21A9 Antwort an <strong class="reply-to-name"></strong></span>
        <button class="cancel-reply" style="background:none;border:none;cursor:pointer;font-size:14px;color:var(--text-muted);padding:0 4px">\u2715</button>
    </div>
    <div class="flex gap-2 mt-4" style="border-top:1px solid var(--border);padding-top:16px"><input class="form-input comment-input" placeholder="Kommentar schreiben..." style="flex:1"><button class="btn btn-primary send-c" data-id="${params.id}">Senden</button></div></div></div>`;

    const reloadDetail = () => Router.navigate(`/posts/${params.id}`, true);
    initCommentSection(el.querySelector('#detail-comments-body'), params.id, reloadDetail, isAdmin);

    el.querySelector('#detail-bm').onclick = async function () { this.disabled = true; const res = await API.post(`/posts/${params.id}/bookmark`); if (res != null) { const bm = res.bookmarked; this.textContent = bm ? '\uD83D\uDD16' : '\uD83C\uDFF7\uFE0F'; this.style.color = bm ? 'var(--primary)' : ''; Toast.success(bm ? '\uD83D\uDD16 Gemerkt' : 'Entfernt'); } this.disabled = false; };
    el.addEventListener('click', e => { const tag = e.target.closest('.hashtag'); if (tag) { e.preventDefault(); Router.navigate(backRoute); setTimeout(() => { const si = document.getElementById('feed-search'); if (si) { si.value = '#' + tag.dataset.tag; si.dispatchEvent(new Event('input', { bubbles: true })); } }, 200); } });
    el.querySelectorAll('.react-btn').forEach(b => { b.onclick = async () => { await API.post(`/posts/${b.dataset.id}/react`, { type: b.dataset.type }); reloadDetail(); }; });
    el.querySelector('#detail-ai-comment')?.addEventListener('click', async function () { this.disabled = true; this.textContent = '\u23F3...'; try { const res = await API.post(`/admin/community-ai/suggest-comment/${params.id}`); if (res?.suggestion && confirm(`KI-Vorschlag (2 Credits):\n\n${res.suggestion}\n\nJetzt posten?`)) { await API.post(`/admin/community-ai/comment/${params.id}`); Toast.success('Gepostet!'); reloadDetail(); } } catch { Toast.error('KI-Fehler'); } this.disabled = false; this.textContent = '\uD83E\uDD16 KI-Kommentar'; });
}, { auth: true });
