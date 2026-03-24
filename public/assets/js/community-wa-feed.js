/**
 * glulando — Community WhatsApp Feed v1.0
 * Ersetzt Card-Feed mit WhatsApp-Style Chat-Bubbles
 * Abhaengig von: community-helpers.js
 */

(function(){
const WA_CSS_ID = 'wa-feed-css';
function injectCSS() {
    if (document.getElementById(WA_CSS_ID)) return;
    const s = document.createElement('style'); s.id = WA_CSS_ID;
    s.textContent = `
.wa-feed{display:flex;flex-direction:column;min-height:calc(100vh - 80px);position:relative;padding-bottom:80px}
.wa-header{position:sticky;top:0;z-index:20;background:var(--bg-card,#1a2332);border-bottom:1px solid var(--border);padding:12px 16px;display:flex;align-items:center;gap:12px}
.wa-header-title{font-size:17px;font-weight:700;flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wa-header-sub{font-size:12px;opacity:.55;margin-top:1px}
.wa-msgs{flex:1;padding:12px 10px 16px;display:flex;flex-direction:column;gap:4px}
.wa-date-sep{text-align:center;padding:8px 0;font-size:12px;opacity:.45;font-weight:600}
.wa-bubble-wrap{display:flex;flex-direction:column;max-width:88%;margin-bottom:2px;position:relative}
.wa-bubble-wrap.mine{align-self:flex-end}.wa-bubble-wrap.other{align-self:flex-start}
.wa-bubble{padding:7px 10px 4px;border-radius:12px;position:relative;word-break:break-word;line-height:1.5;font-size:14.5px}
.wa-bubble-wrap.mine .wa-bubble{background:var(--wa-mine,#0b4f3a);border-top-right-radius:4px}
.wa-bubble-wrap.other .wa-bubble{background:var(--wa-other,#1e2d3d);border-top-left-radius:4px}
.wa-sender{font-size:12.5px;font-weight:700;margin-bottom:2px;display:flex;align-items:center;gap:6px}
.wa-sender .coach-tag{font-size:10px;background:rgba(239,68,68,.2);color:#f87171;padding:1px 6px;border-radius:8px;font-weight:600}
.wa-meta{display:flex;align-items:center;justify-content:flex-end;gap:6px;margin-top:2px;font-size:11px;opacity:.45}
.wa-media{margin:6px -2px 4px;border-radius:8px;overflow:hidden}
.wa-media img,.wa-media video{width:100%;max-height:280px;object-fit:cover;display:block;cursor:pointer;border-radius:8px}
.wa-reactions{display:flex;gap:2px;flex-wrap:wrap;padding:4px 0 2px}
.wa-react-btn{font-size:14px;padding:2px 6px;background:var(--bg-hover,rgba(255,255,255,.06));border:1px solid transparent;border-radius:16px;cursor:pointer;display:inline-flex;align-items:center;gap:2px;transition:all .15s;line-height:1}
.wa-react-btn.active{background:rgba(59,130,246,.12);border-color:var(--primary)}
.wa-react-btn span{font-size:10px;font-weight:700}
.wa-comment-bar{font-size:12px;opacity:.5;cursor:pointer;padding:4px 0;display:flex;align-items:center;gap:4px}
.wa-comment-bar:hover{opacity:.8}
.wa-comments-sec{padding:6px 0 4px}
.wa-fab{position:fixed;bottom:24px;right:20px;z-index:30;width:56px;height:56px;border-radius:50%;background:var(--primary,#3b82f6);color:#fff;border:none;font-size:26px;cursor:pointer;box-shadow:0 4px 16px rgba(0,0,0,.35);display:flex;align-items:center;justify-content:center;transition:transform .15s}
.wa-fab:active{transform:scale(.9)}
.wa-composer{position:fixed;bottom:0;left:0;right:0;z-index:40;background:var(--bg-card,#1a2332);border-top:1px solid var(--border);padding:10px 12px 14px;transform:translateY(100%);transition:transform .2s ease}
.wa-composer.open{transform:translateY(0)}
.wa-composer textarea{width:100%;background:var(--bg-hover,#253345);border:1px solid var(--border);color:var(--text);border-radius:20px;padding:10px 16px;font-size:14px;resize:none;min-height:42px;max-height:120px;font-family:inherit}
.wa-composer-actions{display:flex;align-items:center;justify-content:space-between;margin-top:8px}
.wa-search{padding:8px 12px;background:var(--bg-card,#1a2332);border-bottom:1px solid var(--border)}
.wa-search input{width:100%;background:var(--bg-hover,#253345);border:1px solid var(--border);border-radius:20px;padding:8px 16px 8px 36px;color:var(--text);font-size:13px}
.wa-search-icon{position:absolute;left:24px;top:50%;transform:translateY(-50%);font-size:13px;opacity:.4}
@media(min-width:768px){.wa-bubble-wrap{max-width:65%}.wa-msgs{padding:16px 24px}}
`;
    document.head.appendChild(s);
}

Router.add('/feed', async function PageWaFeed(_, el) {
    injectCSS();
    Layout.setTitle('Community');
    const isAdmin = State.user?.role === 'admin' || State.user?.role === 'superadmin';
    let page = 1, loading = false, hasMore = true, composerOpen = false, mediaUrl = null, searchQuery = '';

    el.innerHTML = `<div class="wa-feed">
        <div class="wa-header">
            <div style="width:40px;height:40px;border-radius:50%;background:var(--primary);display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0">\uD83D\uDCAC</div>
            <div><div class="wa-header-title">Community Feed</div><div class="wa-header-sub">Tippe + um zu posten</div></div>
            <a href="/feed/bookmarks" data-link style="font-size:18px;text-decoration:none;opacity:.6" title="Gemerkt">\uD83D\uDD16</a>
            <button id="wa-search-toggle" style="font-size:18px;background:none;border:none;cursor:pointer;opacity:.6;color:var(--text)">\uD83D\uDD0D</button>
        </div>
        <div class="wa-search" id="wa-search-bar" style="display:none;position:relative">
            <span class="wa-search-icon">\uD83D\uDD0D</span>
            <input id="wa-search-input" placeholder="Suchen... #hashtag">
        </div>
        <div class="wa-msgs" id="wa-msgs"></div>
        <div id="wa-sentinel" style="height:1px"></div>
        <div id="wa-loader" style="display:none;text-align:center;padding:16px;opacity:.5">Laden...</div>
    </div>
    <button class="wa-fab" id="wa-fab">+</button>
    <div class="wa-composer" id="wa-composer">
        <textarea id="wa-post-ta" placeholder="Was beschaeftigt dich?" rows="2"></textarea>
        <div id="wa-media-prev" style="display:none;margin-top:6px;position:relative"><img id="wa-prev-img" style="height:80px;border-radius:10px"><button id="wa-rm-media" style="position:absolute;top:2px;right:2px;background:rgba(0,0,0,.6);color:#fff;border:none;border-radius:50%;width:22px;height:22px;cursor:pointer;font-size:12px">\u2715</button></div>
        <div class="wa-composer-actions">
            <div style="display:flex;gap:8px;align-items:center">
                <label style="cursor:pointer;font-size:18px;opacity:.6" title="Bild">\uD83D\uDDBC\uFE0F<input type="file" id="wa-img-input" accept="image/*" style="display:none"></label>
                <button id="wa-ai-btn" style="background:none;border:none;cursor:pointer;font-size:16px;opacity:.6" title="KI verbessern">\u2728</button>
            </div>
            <div style="display:flex;gap:8px;align-items:center">
                <span id="wa-char" style="font-size:11px;opacity:.4">0/5000</span>
                <button id="wa-send" class="btn btn-primary btn-sm" style="border-radius:20px;padding:6px 20px">Senden</button>
            </div>
        </div>
    </div>`;

    // ── Search ──
    const searchBar = el.querySelector('#wa-search-bar');
    el.querySelector('#wa-search-toggle').onclick = () => { const v = searchBar.style.display === 'none'; searchBar.style.display = v ? 'block' : 'none'; if (v) el.querySelector('#wa-search-input').focus(); };
    let sTimer;
    el.querySelector('#wa-search-input').oninput = e => { clearTimeout(sTimer); sTimer = setTimeout(() => { searchQuery = e.target.value.trim(); page = 1; hasMore = true; el.querySelector('#wa-msgs').innerHTML = ''; loadPage(); }, 400); };

    // ── Composer ──
    const composer = el.querySelector('#wa-composer'), fab = el.querySelector('#wa-fab');
    fab.onclick = () => { composerOpen = !composerOpen; composer.classList.toggle('open', composerOpen); fab.style.display = composerOpen ? 'none' : 'flex'; if (composerOpen) el.querySelector('#wa-post-ta').focus(); };
    el.querySelector('#wa-post-ta').oninput = e => el.querySelector('#wa-char').textContent = `${e.target.value.length}/5000`;
    el.querySelector('#wa-rm-media').onclick = () => { mediaUrl = null; el.querySelector('#wa-media-prev').style.display = 'none'; };
    el.querySelector('#wa-img-input').onchange = async e => { const f = e.target.files[0]; if (!f) return; if (f.size > 5*1024*1024) { Toast.error('Max 5 MB'); return; } const fd = new FormData(); fd.append('file', f); fd.append('purpose','post'); Toast.info('Hochladen...'); try { const r = await fetch(API.base+'/admin/upload/image',{method:'POST',headers:{'Authorization':`Bearer ${State.token}`},credentials:'include',body:fd}); const d = await r.json(); if (r.ok && d.data?.url) { mediaUrl = d.data.url; el.querySelector('#wa-prev-img').src = mediaUrl; el.querySelector('#wa-media-prev').style.display = 'block'; } else Toast.error('Fehler'); } catch { Toast.error('Upload-Fehler'); } e.target.value = ''; };
    el.querySelector('#wa-ai-btn').onclick = async () => { const ta = el.querySelector('#wa-post-ta'), t = ta.value.trim(); if (!t) { Toast.error('Schreib zuerst etwas'); return; } try { const r = await API.post('/community/improve-text',{text:t}); if (r?.improved_text) { ta.value = r.improved_text; ta.dispatchEvent(new Event('input')); Toast.success('\u2728 Verbessert!'); } } catch { Toast.error('KI-Fehler'); } };

    el.querySelector('#wa-send').onclick = async () => {
        const content = el.querySelector('#wa-post-ta').value.trim();
        if (!content && !mediaUrl) { Toast.error('Leer'); return; }
        const btn = el.querySelector('#wa-send'); btn.disabled = true;
        const body = { content }; if (mediaUrl) { body.media_url = mediaUrl; body.media_type = 'image'; }
        const res = await API.post('/posts', body);
        if (res) { Toast.success('Gepostet!'); el.querySelector('#wa-post-ta').value = ''; el.querySelector('#wa-char').textContent = '0/5000'; mediaUrl = null; el.querySelector('#wa-media-prev').style.display = 'none'; composerOpen = false; composer.classList.remove('open'); fab.style.display = 'flex'; page = 1; hasMore = true; el.querySelector('#wa-msgs').innerHTML = ''; loadPage(); }
        btn.disabled = false;
    };

    // ── Render Bubble ──
    function bubble(p) {
        const mine = p.is_mine, aName = H.esc(p.author?.name || '?'), aRole = p.author?.role || 'member';
        const isCoach = aRole === 'admin' || aRole === 'superadmin';
        const senderColor = isCoach ? '#4ade80' : 'var(--primary-light,#60a5fa)';
        const media = renderMedia(p).replace('max-height:400px','max-height:280px').replace('class="post-img"','class="post-img wa-media-img"');
        const link = renderSalespageBadge(p);
        const rc = p.reaction_counts || {}, myR = p.my_reaction;
        const hasReactions = Object.values(rc).some(v => v > 0);
        const rHtml = `<div class="wa-reactions">${Object.entries(REACTIONS).map(([k,v])=>{const c=rc[k]||0;const a=myR===k;return `<button class="wa-react-btn react-btn${a?' active':''}" data-id="${p.id}" data-type="${k}">${v}${c?`<span>${c}</span>`:''}</button>`;}).join('')}</div>`;
        const cCount = p.comments_count || 0;

        return `<div class="wa-bubble-wrap ${mine?'mine':'other'}" data-post-id="${p.id}" data-author-id="${p.author?.id||''}">
            <div class="wa-bubble">
                ${!mine ? `<div class="wa-sender" style="color:${senderColor}">${aName}${isCoach?' <span class="coach-tag">Coach</span>':''}</div>` : ''}
                <div class="post-content" data-raw="${H.esc(p.content)}" data-role="${aRole}" style="white-space:pre-wrap">${renderContent(p.content, aRole)}</div>
                ${media ? `<div class="wa-media">${media}</div>` : ''}${link}
                <div class="wa-meta"><span>${H.ago(p.created_at)}</span>${mine?'<span>\u2713\u2713</span>':''}</div>
            </div>
            ${rHtml}
            ${cCount > 0 ? `<div class="wa-comment-bar comment-toggle" data-id="${p.id}">\uD83D\uDCAC ${cCount} Kommentar${cCount>1?'e':''}</div>` : `<div class="wa-comment-bar comment-toggle" data-id="${p.id}">\uD83D\uDCAC Kommentieren</div>`}
            <div class="wa-comments-sec comments-section" id="comments-${p.id}" style="display:none"></div>
        </div>`;
    }

    // ── Bind Events ──
    function bindBubbleEvents(container) {
        bindSharedPostEvents(container, () => { page = 1; hasMore = true; el.querySelector('#wa-msgs').innerHTML = ''; loadPage(); }, isAdmin);
        container.querySelectorAll('.comment-toggle').forEach(b => { b.onclick = async () => {
            const id = b.dataset.id, sec = document.getElementById(`comments-${id}`);
            if (sec.style.display !== 'none') { sec.style.display = 'none'; return; }
            sec.style.display = 'block';
            await loadAndRenderComments(id, sec, isAdmin);
        }; });
    }

    // ── Context Menu (long press) ──
    let lpTimer;
    el.querySelector('#wa-msgs').addEventListener('pointerdown', e => {
        const wrap = e.target.closest('.wa-bubble-wrap'); if (!wrap) return;
        lpTimer = setTimeout(() => {
            const pid = wrap.dataset.postId, isMine = wrap.classList.contains('mine');
            const acts = ['Antworten', '\uD83D\uDD16 Merken'];
            if (isMine) acts.push('\u270F\uFE0F Bearbeiten', '\uD83D\uDDD1\uFE0F Loeschen');
            if (isAdmin && !isMine) acts.push('\uD83D\uDDD1\uFE0F Loeschen', '\uD83D\uDCCC Pinnen');
            const choice = prompt(acts.join('\n') + '\n\nAktion eingeben:');
            if (!choice) return;
            const c = choice.toLowerCase();
            if (c.includes('antwort')) { el.querySelector('#wa-post-ta').value = `@${wrap.querySelector('.wa-sender')?.textContent?.trim()||''} `; fab.click(); }
            else if (c.includes('merk')) { API.post(`/posts/${pid}/bookmark`).then(r => { if(r!=null) Toast.success(r.bookmarked ? 'Gemerkt' : 'Entfernt'); }); }
            else if (c.includes('bearbeit')) { const raw = wrap.querySelector('.post-content')?.dataset?.raw; if(raw){ const nv = prompt('Bearbeiten:', raw); if(nv && nv.trim()!==raw) API.patch(`/posts/${pid}`,{content:nv.trim()}).then(r => { if(r){ page=1;hasMore=true;el.querySelector('#wa-msgs').innerHTML='';loadPage(); }}); }}
            else if (c.includes('loesch') || c.includes('lösch')) { if(confirm('Loeschen?')) API.del(`/posts/${pid}`).then(r => { if(r){ wrap.remove(); Toast.success('Geloescht'); }}); }
            else if (c.includes('pin')) { API.post(`/posts/${pid}/pin`).then(r => { if(r) { Toast.success(r.is_pinned?'Angepinnt':'Losgeloest'); page=1;hasMore=true;el.querySelector('#wa-msgs').innerHTML='';loadPage(); }}); }
        }, 500);
    });
    el.querySelector('#wa-msgs').addEventListener('pointerup', () => clearTimeout(lpTimer));
    el.querySelector('#wa-msgs').addEventListener('pointerleave', () => clearTimeout(lpTimer));

    // ── Date Separator ──
    let lastDate = '';
    function dateSep(dateStr) {
        if (!dateStr) return '';
        const d = new Date(dateStr), today = new Date();
        const key = d.toLocaleDateString('de-DE');
        if (key === lastDate) return '';
        lastDate = key;
        const isToday = d.toDateString() === today.toDateString();
        const isYesterday = d.toDateString() === new Date(today - 86400000).toDateString();
        const label = isToday ? 'Heute' : isYesterday ? 'Gestern' : d.toLocaleDateString('de-DE', { day:'numeric', month:'long' });
        return `<div class="wa-date-sep">${label}</div>`;
    }

    // ── Infinite Scroll ──
    async function loadPage() {
        if (loading || !hasMore) return; loading = true;
        el.querySelector('#wa-loader').style.display = 'block';
        const q = searchQuery ? `&search=${encodeURIComponent(searchQuery)}` : '';
        const data = await API.get(`/feed?page=${page}&limit=20${q}`);
        el.querySelector('#wa-loader').style.display = 'none'; loading = false;
        if (!data?.posts?.length) { hasMore = false; if (page === 1) el.querySelector('#wa-msgs').innerHTML = '<div style="text-align:center;padding:60px 20px;opacity:.4"><div style="font-size:40px;margin-bottom:12px">\uD83D\uDCAC</div><div>Noch keine Nachrichten.<br>Starte die Diskussion!</div></div>'; return; }
        const frag = document.createElement('div');
        if (page === 1) lastDate = '';
        frag.innerHTML = data.posts.map(p => dateSep(p.created_at) + bubble(p)).join('');
        bindBubbleEvents(frag);
        el.querySelector('#wa-msgs').appendChild(frag);
        if (page >= data.pagination.total_pages) hasMore = false; page++;
    }
    const obs = new IntersectionObserver(entries => { if (entries[0].isIntersecting) loadPage(); }, { rootMargin: '200px' });
    obs.observe(el.querySelector('#wa-sentinel'));
    await loadPage();
}, { auth: true });
})();
