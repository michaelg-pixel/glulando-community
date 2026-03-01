/**
 * glulando — Community Feed v2.0
 * Ersetzt PageFeed aus app.js mit vollstaendigem Feature-Set:
 * - Bild-Upload bei Posts (via /admin/upload/image)
 * - Kommentare anzeigen, schreiben, antworten
 * - Post-Detail-Seite (/posts/:id)
 * - Post bearbeiten + loeschen (eigene)
 * - Media-Rendering (Bilder/Videos im Feed)
 * - Pin/Unpin fuer Admins
 */

// ═══════════════════════════════════════════════════
// COMMUNITY FEED — Ueberschreibt PageFeed aus app.js
// ═══════════════════════════════════════════════════

async function PageFeedV2(_, el) {
    Layout.setTitle('Community');
    const isAdmin = State.user?.role === 'admin' || State.user?.role === 'superadmin';

    el.innerHTML = `
        <div class="flex justify-between items-center mb-4">
            <h1 class="page-title" style="margin:0">Community Feed</h1>
            <button class="btn btn-primary" id="new-post-toggle">${icon('plus')} Neuer Beitrag</button>
        </div>

        <div id="post-composer" class="card mb-4" style="display:none;">
            <div class="card-body">
                <textarea class="form-textarea" id="post-content" placeholder="Was beschaeftigt dich gerade?" rows="3" style="resize:vertical;"></textarea>
                <div id="post-media-preview" style="display:none;margin-top:12px;position:relative;">
                    <img id="post-preview-img" style="max-height:200px;border-radius:8px;">
                    <button class="btn btn-ghost btn-sm" id="remove-media" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,0.6);color:#fff;border-radius:50%;width:28px;height:28px;padding:0;">✕</button>
                </div>
                <div class="flex justify-between items-center mt-3">
                    <div class="flex gap-2">
                        <label class="btn btn-ghost btn-sm" style="cursor:pointer;" title="Bild anhaengen">
                            🖼️ Bild
                            <input type="file" id="post-image-input" accept="image/*" style="display:none;">
                        </label>
                    </div>
                    <div class="flex gap-2 items-center">
                        <span class="text-sm text-muted" id="post-char-count">0/5000</span>
                        <button class="btn btn-primary btn-sm" id="submit-post">Posten</button>
                    </div>
                </div>
            </div>
        </div>

        <div id="feed-list"></div>
        <div id="feed-pagination" class="flex justify-center mt-4" style="display:none;"></div>
    `;

    let currentMediaUrl = null;
    let currentPage = 1;

    // Toggle Composer
    document.getElementById('new-post-toggle').addEventListener('click', () => {
        const c = document.getElementById('post-composer');
        c.style.display = c.style.display === 'none' ? 'block' : 'none';
        if (c.style.display === 'block') document.getElementById('post-content').focus();
    });

    // Char Count
    document.getElementById('post-content').addEventListener('input', (e) => {
        const len = e.target.value.length;
        document.getElementById('post-char-count').textContent = `${len}/5000`;
    });

    // Image Upload
    document.getElementById('post-image-input').addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;
        if (file.size > 5 * 1024 * 1024) { Toast.error('Bild zu gross (max 5 MB)'); return; }

        const formData = new FormData();
        formData.append('file', file);
        formData.append('purpose', 'post');

        Toast.info('Bild wird hochgeladen...');
        try {
            const res = await fetch(API.base + '/admin/upload/image', {
                method: 'POST',
                headers: { 'Authorization': `Bearer ${State.token}` },
                credentials: 'include',
                body: formData,
            });
            const data = await res.json();
            if (res.ok && data.data?.url) {
                currentMediaUrl = data.data.url;
                document.getElementById('post-preview-img').src = currentMediaUrl;
                document.getElementById('post-media-preview').style.display = 'block';
                Toast.success('Bild bereit!');
            } else {
                // Fallback: Upload ueber allgemeinen Upload-Endpunkt
                const res2 = await fetch(API.base.replace('/v1', '/v1') + '/upload/voice', {
                    method: 'POST',
                    headers: { 'Authorization': `Bearer ${State.token}`, 'Content-Type': 'application/json' },
                    credentials: 'include',
                    body: JSON.stringify({ audio_base64: await fileToBase64(file), purpose: 'post' }),
                });
                Toast.error('Upload fehlgeschlagen. Versuche es erneut.');
            }
        } catch (err) { Toast.error('Upload-Fehler'); }
        e.target.value = '';
    });

    // Remove Media
    document.getElementById('remove-media').addEventListener('click', () => {
        currentMediaUrl = null;
        document.getElementById('post-media-preview').style.display = 'none';
    });

    // Submit Post
    document.getElementById('submit-post').addEventListener('click', async () => {
        const content = document.getElementById('post-content').value.trim();
        if (!content && !currentMediaUrl) { Toast.error('Beitrag darf nicht leer sein'); return; }

        const btn = document.getElementById('submit-post');
        btn.disabled = true;
        btn.textContent = 'Wird gepostet...';

        const body = { content };
        if (currentMediaUrl) {
            body.media_url = currentMediaUrl;
            body.media_type = 'image';
        }

        const res = await API.post('/posts', body);
        if (res) {
            Toast.success('Gepostet!');
            document.getElementById('post-content').value = '';
            document.getElementById('post-char-count').textContent = '0/5000';
            currentMediaUrl = null;
            document.getElementById('post-media-preview').style.display = 'none';
            document.getElementById('post-composer').style.display = 'none';
            currentPage = 1;
            await loadFeed();
        }
        btn.disabled = false;
        btn.textContent = 'Posten';
    });

    async function loadFeed() {
        const list = document.getElementById('feed-list');
        list.innerHTML = '<div class="card"><div class="card-body skeleton" style="height:120px"></div></div>';

        const data = await API.get(`/feed?page=${currentPage}&limit=20`);
        if (!data?.posts?.length) {
            list.innerHTML = '<div class="empty-state"><div class="icon">📝</div><h3>Noch keine Beitraege</h3><p class="text-muted">Starte die Diskussion mit dem ersten Post!</p></div>';
            return;
        }

        list.innerHTML = data.posts.map(p => renderPost(p, data.is_admin)).join('');
        bindPostEvents(list);

        // Pagination
        if (data.pagination.total_pages > 1) {
            const pag = document.getElementById('feed-pagination');
            pag.style.display = 'flex';
            pag.innerHTML = `
                ${currentPage > 1 ? `<button class="btn btn-ghost btn-sm" id="prev-page">← Zurueck</button>` : ''}
                <span class="text-sm text-muted" style="padding:8px;">Seite ${currentPage} / ${data.pagination.total_pages}</span>
                ${currentPage < data.pagination.total_pages ? `<button class="btn btn-ghost btn-sm" id="next-page">Weiter →</button>` : ''}
            `;
            document.getElementById('prev-page')?.addEventListener('click', () => { currentPage--; loadFeed(); });
            document.getElementById('next-page')?.addEventListener('click', () => { currentPage++; loadFeed(); });
        }
    }

    function renderPost(p, feedIsAdmin) {
        const authorInitial = (p.author?.name || '?')[0].toUpperCase();
        const authorName = H.esc(p.author?.name || 'Unbekannt');
        const roleBadge = p.author?.role === 'admin' ? ' <span class="badge badge-info" style="font-size:10px;">Coach</span>' : '';
        const pinnedBadge = p.is_pinned ? '<span class="badge badge-warning" style="font-size:10px;margin-left:6px;">📌 Angepinnt</span>' : '';

        let mediaHtml = '';
        if (p.media_url && p.media_type === 'image') {
            mediaHtml = `<div class="post-media" style="margin:12px 0;"><img src="${H.esc(p.media_url)}" style="max-width:100%;max-height:400px;border-radius:8px;cursor:pointer;" onclick="window.open('${H.esc(p.media_url)}','_blank')" loading="lazy"></div>`;
        } else if (p.media_url && p.media_type === 'video') {
            mediaHtml = `<div class="post-media" style="margin:12px 0;"><video src="${H.esc(p.media_url)}" controls style="max-width:100%;border-radius:8px;"></video></div>`;
        }

        const likeIcon = p.liked_by_me ? '❤️' : '🤍';
        const actions = [];
        if (p.is_mine) {
            actions.push(`<button class="btn btn-ghost btn-sm edit-post" data-id="${p.id}">✏️</button>`);
            actions.push(`<button class="btn btn-ghost btn-sm delete-post" data-id="${p.id}">🗑️</button>`);
        }
        if (feedIsAdmin) {
            actions.push(`<button class="btn btn-ghost btn-sm pin-post" data-id="${p.id}" title="${p.is_pinned ? 'Losloesung' : 'Anpinnen'}">${p.is_pinned ? '📌' : '📍'}</button>`);
        }

        return `
        <div class="card feed-post mb-3" data-post-id="${p.id}">
            <div class="card-body">
                <div class="post-header flex items-center gap-3 mb-3">
                    <div class="avatar" style="width:40px;height:40px;font-size:16px;flex-shrink:0;">${authorInitial}</div>
                    <div style="flex:1;min-width:0;">
                        <div class="font-semibold">${authorName}${roleBadge}${pinnedBadge}</div>
                        <div class="text-sm text-muted">${H.ago(p.created_at)}</div>
                    </div>
                    <div class="flex gap-1">${actions.join('')}</div>
                </div>
                <div class="post-content" style="white-space:pre-wrap;word-break:break-word;">${H.esc(p.content)}</div>
                ${mediaHtml}
                <div class="post-actions flex gap-3 mt-3" style="border-top:1px solid var(--border);padding-top:12px;">
                    <button class="btn btn-ghost btn-sm like-btn" data-id="${p.id}">${likeIcon} ${p.likes_count || 0}</button>
                    <button class="btn btn-ghost btn-sm comment-toggle" data-id="${p.id}">💬 ${p.comments_count || 0} Kommentare</button>
                </div>
                <div class="comments-section" id="comments-${p.id}" style="display:none;margin-top:12px;"></div>
            </div>
        </div>`;
    }

    function bindPostEvents(container) {
        // Like
        container.querySelectorAll('.like-btn').forEach(b => {
            b.addEventListener('click', async () => {
                await API.post(`/posts/${b.dataset.id}/like`);
                loadFeed();
            });
        });

        // Comment Toggle — laedt Kommentare
        container.querySelectorAll('.comment-toggle').forEach(b => {
            b.addEventListener('click', async () => {
                const postId = b.dataset.id;
                const section = document.getElementById(`comments-${postId}`);
                if (section.style.display !== 'none') {
                    section.style.display = 'none';
                    return;
                }
                section.style.display = 'block';
                section.innerHTML = '<div class="text-sm text-muted">Kommentare laden...</div>';

                const data = await API.get(`/posts/${postId}`);
                if (!data) { section.innerHTML = '<div class="text-sm text-muted">Fehler</div>'; return; }

                const comments = data.comments || [];
                section.innerHTML = `
                    ${comments.length > 0 ? comments.map(c => `
                        <div class="flex gap-2 mb-3" style="padding-left:${c.parent_id ? '24px' : '0'};">
                            <div class="avatar" style="width:28px;height:28px;font-size:11px;flex-shrink:0;">${(c.author?.name || '?')[0].toUpperCase()}</div>
                            <div style="flex:1;min-width:0;">
                                <div class="text-sm"><strong>${H.esc(c.author?.name || '')}</strong> <span class="text-muted">${H.ago(c.created_at)}</span></div>
                                <div class="text-sm" style="white-space:pre-wrap;">${H.esc(c.content)}</div>
                            </div>
                            ${c.is_mine ? `<button class="btn btn-ghost btn-sm del-comment" data-id="${c.id}" data-post="${postId}" style="font-size:12px;">🗑️</button>` : ''}
                        </div>
                    `).join('') : '<div class="text-sm text-muted mb-3">Noch keine Kommentare</div>'}
                    <div class="flex gap-2 mt-3">
                        <input class="form-input" style="flex:1;" placeholder="Kommentar schreiben..." id="comment-input-${postId}">
                        <button class="btn btn-primary btn-sm send-comment" data-id="${postId}">Senden</button>
                    </div>
                `;

                // Send Comment
                section.querySelector('.send-comment')?.addEventListener('click', async () => {
                    const input = document.getElementById(`comment-input-${postId}`);
                    const content = input.value.trim();
                    if (!content) return;
                    input.disabled = true;
                    const res = await API.post(`/posts/${postId}/comments`, { content });
                    if (res) {
                        Toast.success('Kommentar gesendet!');
                        b.click(); // Reload comments
                        setTimeout(() => b.click(), 100);
                        loadFeed(); // Update count
                    }
                    input.disabled = false;
                    input.value = '';
                });

                // Enter key
                document.getElementById(`comment-input-${postId}`)?.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') section.querySelector('.send-comment').click();
                });

                // Delete Comment
                section.querySelectorAll('.del-comment').forEach(d => {
                    d.addEventListener('click', async () => {
                        if (!confirm('Kommentar loeschen?')) return;
                        const res = await API.del(`/comments/${d.dataset.id}`);
                        if (res) { Toast.success('Geloescht'); b.click(); setTimeout(() => b.click(), 100); loadFeed(); }
                    });
                });
            });
        });

        // Edit Post
        container.querySelectorAll('.edit-post').forEach(b => {
            b.addEventListener('click', async () => {
                const postCard = b.closest('.feed-post');
                const contentEl = postCard.querySelector('.post-content');
                const oldContent = contentEl.textContent;
                const newContent = prompt('Post bearbeiten:', oldContent);
                if (newContent !== null && newContent.trim() !== oldContent) {
                    const res = await API.patch(`/posts/${b.dataset.id}`, { content: newContent.trim() });
                    if (res) { Toast.success('Post aktualisiert'); loadFeed(); }
                }
            });
        });

        // Delete Post
        container.querySelectorAll('.delete-post').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('Post wirklich loeschen?')) return;
                const res = await API.del(`/posts/${b.dataset.id}`);
                if (res) { Toast.success('Post geloescht'); loadFeed(); }
            });
        });

        // Pin Post (Admin)
        container.querySelectorAll('.pin-post').forEach(b => {
            b.addEventListener('click', async () => {
                const res = await API.post(`/posts/${b.dataset.id}/pin`);
                if (res) { Toast.success(res.is_pinned ? 'Angepinnt' : 'Losgeloedt'); loadFeed(); }
            });
        });
    }

    await loadFeed();
}

// Helper: File to Base64
function fileToBase64(file) {
    return new Promise((resolve) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.readAsDataURL(file);
    });
}

// ═══════════════════════════════════════════════════
// POST DETAIL PAGE (/posts/:id)
// ═══════════════════════════════════════════════════

async function PagePostDetail(params, el) {
    Layout.setTitle('Beitrag');
    const postId = params.id;

    el.innerHTML = '<div class="skeleton" style="height:200px"></div>';

    const data = await API.get(`/posts/${postId}`);
    if (!data?.post) {
        el.innerHTML = '<div class="empty-state"><div class="icon">❌</div><h3>Post nicht gefunden</h3><a href="/feed" data-link class="btn btn-primary mt-3">Zurueck zum Feed</a></div>';
        return;
    }

    const p = data.post;
    const comments = data.comments || [];
    const authorInitial = (p.author?.name || '?')[0].toUpperCase();

    let mediaHtml = '';
    if (p.media_url && p.media_type === 'image') {
        mediaHtml = `<div style="margin:16px 0;"><img src="${H.esc(p.media_url)}" style="max-width:100%;border-radius:8px;" loading="lazy"></div>`;
    } else if (p.media_url && p.media_type === 'video') {
        mediaHtml = `<div style="margin:16px 0;"><video src="${H.esc(p.media_url)}" controls style="max-width:100%;border-radius:8px;"></video></div>`;
    }

    el.innerHTML = `
        <a href="/feed" data-link class="btn btn-ghost btn-sm mb-3">← Zurueck zum Feed</a>
        <div class="card mb-4">
            <div class="card-body">
                <div class="flex items-center gap-3 mb-3">
                    <div class="avatar" style="width:48px;height:48px;font-size:18px;">${authorInitial}</div>
                    <div>
                        <div class="font-semibold">${H.esc(p.author?.name || '')}</div>
                        <div class="text-sm text-muted">${H.ago(p.created_at)}</div>
                    </div>
                </div>
                <div style="white-space:pre-wrap;font-size:16px;line-height:1.6;">${H.esc(p.content)}</div>
                ${mediaHtml}
                <div class="flex gap-3 mt-4" style="border-top:1px solid var(--border);padding-top:12px;">
                    <button class="btn btn-ghost btn-sm" id="detail-like" data-id="${p.id}">${p.liked_by_me ? '❤️' : '🤍'} ${p.likes_count}</button>
                    <span class="text-sm text-muted" style="padding:8px;">💬 ${p.comments_count} Kommentare</span>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3>Kommentare</h3></div>
            <div class="card-body">
                <div id="comments-list">
                    ${comments.length > 0 ? comments.map(c => `
                        <div class="flex gap-3 mb-4" style="padding-left:${c.parent_id ? '32px' : '0'};">
                            <div class="avatar" style="width:32px;height:32px;font-size:13px;flex-shrink:0;">${(c.author?.name || '?')[0].toUpperCase()}</div>
                            <div style="flex:1;min-width:0;">
                                <div class="text-sm"><strong>${H.esc(c.author?.name || '')}</strong> · ${H.ago(c.created_at)}</div>
                                <div style="margin-top:4px;white-space:pre-wrap;">${H.esc(c.content)}</div>
                            </div>
                        </div>
                    `).join('') : '<p class="text-muted">Noch keine Kommentare. Sei der Erste!</p>'}
                </div>
                <div class="flex gap-2 mt-4" style="border-top:1px solid var(--border);padding-top:16px;">
                    <input class="form-input" id="detail-comment-input" placeholder="Schreibe einen Kommentar..." style="flex:1;">
                    <button class="btn btn-primary" id="detail-comment-send">Senden</button>
                </div>
            </div>
        </div>
    `;

    // Like
    document.getElementById('detail-like').addEventListener('click', async () => {
        await API.post(`/posts/${postId}/like`);
        Router.navigate(`/posts/${postId}`, true);
    });

    // Comment
    const sendComment = async () => {
        const input = document.getElementById('detail-comment-input');
        const content = input.value.trim();
        if (!content) return;
        const res = await API.post(`/posts/${postId}/comments`, { content });
        if (res) {
            Toast.success('Kommentar gesendet!');
            Router.navigate(`/posts/${postId}`, true);
        }
    };
    document.getElementById('detail-comment-send').addEventListener('click', sendComment);
    document.getElementById('detail-comment-input').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') sendComment();
    });
}

// ═══════════════════════════════════════════════════
// ROUTE REGISTRATION
// ═══════════════════════════════════════════════════

// PageFeed aus app.js ueberschreiben
Router.add('/feed', PageFeedV2, { auth: true });
Router.add('/posts/:id', PagePostDetail, { auth: true });
