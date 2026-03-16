/**
 * glulando — Community Feed Enhance v2.0
 * v2.0: Consistent video sizing, fix renderMedia
 * v1.9: KI-Antwort auf Kommentare für ALLE User (Member + Admin)
 * v1.8: Threaded Replies mit @mention + parent_id
 */

const REACTIONS = {like:'❤️', fire:'🔥', lightbulb:'💡', clap:'👏', target:'🎯'};
const LINKED_ICONS = {course:'🎓',webinar:'🎙️',vsl:'🎬',coaching:'👥'};
const LINKED_LABELS = {course:'Zum Kurs',webinar:'Zum Webinar',vsl:'Zum Video',coaching:'Zum Coaching'};

function renderContent(text, authorRole) {
    if (!text) return '';
    let s = H.esc(text);
    const isAdminPost = authorRole === 'admin' || authorRole === 'superadmin';
    if (isAdminPost) {
        s = s.replace(/\[button:([^\]|]+)\|([^\]]+)\]/g, '<a href="$2" target="_blank" rel="noopener" style="display:inline-block;margin:8px 0 4px;padding:10px 20px;background:var(--primary);color:#fff;border-radius:10px;text-decoration:none;font-weight:600;font-size:14px">$1</a>');
    } else {
        s = s.replace(/\[button:([^\]|]+)\|([^\]]+)\]/g, '$1');
    }
    if (isAdminPost) {
        s = s.replace(/(https?:\/\/[^\s<"']+)/g, '<a href="$1" target="_blank" rel="noopener" style="color:var(--primary);text-decoration:underline;word-break:break-all">$1</a>');
    }
    s = s.replace(/#(\w{2,30})/g, '<span class="hashtag" style="color:var(--primary);cursor:pointer;font-weight:600" data-tag="$1">#$1</span>');
    s = s.replace(/@(\w{2,30})/g, '<span class="mention" style="color:var(--primary-light);cursor:pointer;font-weight:600" data-user="$1">@$1</span>');
    return s;
}

function renderSalespageBadge(p) {
    if (!p.salespage_url || !p.linked_type) return '';
    const ic = LINKED_ICONS[p.linked_type] || '📄';
    const label = LINKED_LABELS[p.linked_type] || 'Mehr erfahren';
    return `<div style="margin:12px 0 4px"><a href="${H.esc(p.salespage_url)}" data-link style="display:inline-flex;align-items:center;gap:8px;padding:10px 18px;background:linear-gradient(135deg,rgba(59,130,246,.08),rgba(139,92,246,.08));border:1px solid rgba(59,130,246,.2);border-radius:12px;text-decoration:none;color:var(--text);font-size:14px;font-weight:600;transition:all .15s" onmouseover="this.style.borderColor='var(--primary)'" onmouseout="this.style.borderColor='rgba(59,130,246,.2)'">${ic} ${label} →</a></div>`;
}

function reactionBar(postId, myReaction, counts) {
    return `<div class="reaction-wrap" data-id="${postId}" style="display:inline-flex;gap:3px;flex-wrap:wrap">
        ${Object.entries(REACTIONS).map(([k,v])=>{
            const c=(counts||{})[k]||0;const active=myReaction===k;
            return `<button class="react-btn" data-id="${postId}" data-type="${k}" style="font-size:15px;padding:4px 8px;background:${active?'rgba(59,130,246,.12)':'var(--bg-hover,#f3f4f6)'};border:1px solid ${active?'var(--primary)':'transparent'};border-radius:20px;cursor:pointer;display:inline-flex;align-items:center;gap:3px;transition:all .15s;line-height:1">${v}${c?`<span style="font-size:11px;font-weight:600">${c}</span>`:''}</button>`;
        }).join('')}
    </div>`;
}

function renderMedia(p) {
    let html = '';
    const imgSrc = p.image_url || (p.media_type === 'image' ? p.media_url : null);
    const vidSrc = p.media_type === 'video' ? p.media_url : null;
    if (imgSrc) html += `<div style="margin:12px 0"><img src="${H.esc(imgSrc)}" style="max-width:100%;max-height:400px;border-radius:8px;cursor:zoom-in" class="post-img" loading="lazy"></div>`;
    if (vidSrc) html += `<div style="margin:12px 0;max-width:100%"><video src="${H.esc(vidSrc)}" controls playsinline preload="metadata" style="width:100%;max-height:400px;border-radius:8px;object-fit:contain;background:#000"></video></div>`;
    return html;
}

function buildCommentTree(comments) {
    const map = {}, roots = [];
    comments.forEach(c => { c._children = []; map[c.id] = c; });
    comments.forEach(c => {
        if (c.parent_id && map[c.parent_id]) map[c.parent_id]._children.push(c);
        else roots.push(c);
    });
    return roots;
}

function renderCommentNode(c, postId, depth, isAdmin) {
    const indent = Math.min(depth, 2) * 24;
    const aInit = (c.author?.name||'?')[0].toUpperCase();
    const aName = H.esc(c.author?.name||'');
    const nameSlug = (c.author?.name||'').replace(/\s+/g,'').substring(0,20);
    const canDel = c.is_mine || isAdmin;
    let html = `<div class="comment-node" data-cid="${c.id}" style="padding-left:${indent}px;margin-bottom:10px">
        <div class="flex gap-2">
            <div class="avatar" style="width:28px;height:28px;font-size:11px;flex-shrink:0">${aInit}</div>
            <div style="flex:1;min-width:0">
                <div class="text-sm"><strong>${aName}</strong> <span class="text-muted">${H.ago(c.created_at)}</span></div>
                <div class="text-sm" style="white-space:pre-wrap;margin-top:2px">${renderContent(c.content,'member')}</div>
                <div class="flex gap-3" style="margin-top:4px">
                    <button class="reply-btn" data-cid="${c.id}" data-name="${H.esc(nameSlug)}" data-post="${postId}" style="background:none;border:none;color:var(--primary-light);font-size:12px;cursor:pointer;padding:2px 0;font-weight:600">↩ Antworten</button>
                    <button class="ai-reply-btn" data-cid="${c.id}" style="background:none;border:none;color:var(--text-muted);font-size:12px;cursor:pointer;padding:2px 0;font-weight:600" title="KI-Antwort (1 Cr.)">🤖 KI</button>
                    ${canDel?`<button class="del-comment" data-cid="${c.id}" data-pid="${postId}" style="background:none;border:none;color:var(--text-muted);font-size:12px;cursor:pointer;padding:2px 0">🗑️</button>`:''}
                </div>
            </div>
        </div>
    </div>`;
    if (c._children?.length) {
        c._children.forEach(child => { html += renderCommentNode(child, postId, depth + 1, isAdmin); });
    }
    return html;
}

function initCommentSection(sec, postId, reloadFn, isAdmin) {
    let replyParentId = null;

    sec.querySelectorAll('.reply-btn').forEach(b => {
        b.onclick = () => {
            const inp = sec.querySelector('.comment-input');
            if (!inp) return;
            replyParentId = parseInt(b.dataset.cid);
            inp.value = `@${b.dataset.name} `;
            inp.focus();
            const indicator = sec.querySelector('.reply-indicator');
            if (indicator) {
                indicator.style.display = 'flex';
                indicator.querySelector('.reply-to-name').textContent = b.dataset.name;
            }
        };
    });

    sec.querySelector('.cancel-reply')?.addEventListener('click', () => {
        replyParentId = null;
        const inp = sec.querySelector('.comment-input');
        if (inp) inp.value = '';
        const indicator = sec.querySelector('.reply-indicator');
        if (indicator) indicator.style.display = 'none';
    });

    const sendFn = async () => {
        const inp = sec.querySelector('.comment-input');
        const val = inp.value.trim();
        if (!val) return;
        inp.disabled = true;
        const body = { content: val };
        if (replyParentId) body.parent_id = replyParentId;
        await API.post(`/posts/${postId}/comments`, body);
        inp.value = '';
        inp.disabled = false;
        replyParentId = null;
        const indicator = sec.querySelector('.reply-indicator');
        if (indicator) indicator.style.display = 'none';
        reloadFn();
    };
    sec.querySelector('.send-c')?.addEventListener('click', sendFn);
    sec.querySelector('.comment-input')?.addEventListener('keydown', e => {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendFn(); }
    });

    sec.querySelectorAll('.del-comment').forEach(d => {
        d.onclick = async () => {
            if (!confirm('Kommentar löschen?')) return;
            await API.del(`/comments/${d.dataset.cid}`);
            reloadFn();
        };
    });

    sec.querySelectorAll('.ai-reply-btn').forEach(b => {
        b.onclick = async () => {
            b.disabled = true;
            const origText = b.textContent;
            b.textContent = '⏳...';
            try {
                const res = await API.post(`/community/ai-reply/${b.dataset.cid}`);
                if (res?.reply) {
                    Toast.success(`🤖 KI-Antwort gepostet! (${res.credits_used || 1} Cr.)`);
                    reloadFn();
                } else {
                    Toast.error(res?.message || 'KI nicht verfügbar');
                }
            } catch (e) {
                Toast.error(e?.message || 'KI-Fehler');
            }
            b.disabled = false;
            b.textContent = origText;
        };
    });
}

Router.add('/feed', async function PageFeedEnhanced(_, el) {
    Layout.setTitle('Community');
    const isAdmin = State.user?.role==='admin'||State.user?.role==='superadmin';
    let page=1, loading=false, hasMore=true, mediaUrl=null, videoUrl=null, searchQuery='';

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4 flex-wrap gap-2">
        <h1 class="page-title" style="margin:0">Community Feed</h1>
        <div class="flex gap-2">
            <a href="/feed/bookmarks" data-link class="btn btn-ghost btn-sm">🔖 Gemerkt</a>
            ${isAdmin?'<a href="/admin/community-calendar" data-link class="btn btn-ghost btn-sm">📅 Kalender</a>':''}
            <button class="btn btn-primary btn-sm" id="new-post-toggle">${icon('plus')} Beitrag</button>
        </div>
    </div>
    <div id="feed-search-bar" class="mb-3" style="position:relative">
        <input class="form-input" id="feed-search" placeholder="Community durchsuchen... #hashtag" style="border-radius:12px;padding-left:36px;padding-right:36px">
        <span style="position:absolute;left:12px;top:50%;transform:translateY(-50%);font-size:14px;opacity:.5">🔍</span>
        <button id="feed-search-clear" style="display:none;position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;font-size:16px;opacity:.5;padding:4px">✕</button>
    </div>
    <div id="feed-search-info" style="display:none" class="mb-3">
        <div style="display:inline-flex;align-items:center;gap:8px;background:rgba(59,130,246,.08);border:1px solid rgba(59,130,246,.2);border-radius:10px;padding:6px 14px;font-size:13px">
            <span id="search-label"></span><button id="search-reset" style="background:none;border:none;cursor:pointer;font-size:14px;opacity:.6">✕</button>
        </div>
    </div>
    <div id="post-composer" class="card mb-4" style="display:none"><div class="card-body">
        <textarea class="form-textarea" id="post-content" placeholder="Was beschaeftigt dich gerade?" rows="3" style="resize:vertical"></textarea>
        <div id="post-media-preview" style="display:none;margin-top:12px;position:relative">
            <img id="post-preview-img" style="max-height:180px;border-radius:8px">
            <button class="btn btn-ghost btn-sm" id="remove-media" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:50%;width:28px;height:28px;padding:0">✕</button>
        </div>
        ${isAdmin?`<div id="post-video-area" style="display:none;margin-top:12px;position:relative">
            <video id="post-video-el" style="max-height:180px;border-radius:8px" controls></video>
            <button class="btn btn-ghost btn-sm" id="remove-video" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:50%;width:28px;height:28px;padding:0">✕</button>
        </div>`:''}
        <div class="flex justify-between items-center mt-3"><div class="flex gap-2">
            <label class="btn btn-ghost btn-sm" style="cursor:pointer">🖼️ Bild<input type="file" id="post-image-input" accept="image/*" style="display:none"></label>
            ${isAdmin?'<label class="btn btn-ghost btn-sm" style="cursor:pointer">🎬 Video<input type="file" id="post-video-input" accept="video/mp4,video/webm" style="display:none"></label>':''}
            ${isAdmin?'<button class="btn btn-ghost btn-sm" id="insert-link-btn">🔗 Link</button>':''}
            <button class="btn btn-ghost btn-sm" id="ai-assist-btn">✨ KI <span class="text-muted" style="font-size:10px">1 Cr.</span></button>
        </div><div class="flex gap-2 items-center">
            <span class="text-sm text-muted" id="post-char-count">0/5000</span>
            <button class="btn btn-primary btn-sm" id="submit-post">Posten</button>
        </div></div>
    </div></div>
    <div id="feed-list"></div>
    <div id="feed-sentinel" style="height:1px"></div>
    <div id="feed-loader" class="text-center py-4" style="display:none"><div class="skeleton" style="height:80px;border-radius:8px"></div></div>`;

    function doSearch(q){searchQuery=q;page=1;hasMore=true;el.querySelector('#feed-list').innerHTML='';el.querySelector('#feed-search').value=q;el.querySelector('#feed-search-clear').style.display=q?'block':'none';if(q){el.querySelector('#feed-search-info').style.display='block';el.querySelector('#search-label').textContent=`Ergebnisse für "${q}"`;}else el.querySelector('#feed-search-info').style.display='none';loadPage();}
    let searchTimer=null;
    el.querySelector('#feed-search').oninput=e=>{clearTimeout(searchTimer);searchTimer=setTimeout(()=>doSearch(e.target.value.trim()),400);};
    el.querySelector('#feed-search').onkeydown=e=>{if(e.key==='Enter'){clearTimeout(searchTimer);doSearch(e.target.value.trim());}};
    el.querySelector('#feed-search-clear').onclick=()=>doSearch('');
    el.querySelector('#search-reset').onclick=()=>doSearch('');
    el.addEventListener('click',e=>{const tag=e.target.closest('.hashtag');if(tag){e.preventDefault();doSearch('#'+tag.dataset.tag);window.scrollTo({top:0,behavior:'smooth'});}});

    el.querySelector('#new-post-toggle').onclick=()=>{const c=el.querySelector('#post-composer');c.style.display=c.style.display==='none'?'block':'none';if(c.style.display==='block')el.querySelector('#post-content').focus();};
    el.querySelector('#post-content').oninput=e=>el.querySelector('#post-char-count').textContent=`${e.target.value.length}/5000`;
    el.querySelector('#remove-media').onclick=()=>{mediaUrl=null;el.querySelector('#post-media-preview').style.display='none';};

    if(isAdmin){
        el.querySelector('#insert-link-btn')?.addEventListener('click',()=>{
            const ta=el.querySelector('#post-content');
            const url=prompt('URL eingeben:','https://');if(!url||url==='https://')return;
            const label=prompt('Button-Text (leer = nur Link):','');
            const pos=ta.selectionStart||ta.value.length;
            const insert=label?`\n[button:${label}|${url}]\n`:url;
            ta.value=ta.value.substring(0,pos)+insert+ta.value.substring(pos);
            ta.dispatchEvent(new Event('input'));ta.focus();
        });
        el.querySelector('#post-video-input')?.addEventListener('change',async e=>{const file=e.target.files[0];if(!file)return;if(file.size>50*1024*1024){Toast.error('Max 50 MB');return;}Toast.info('Video wird hochgeladen...');const fd=new FormData();fd.append('file',file);fd.append('purpose','post_video');try{const res=await fetch(API.base+'/admin/upload/media',{method:'POST',headers:{'Authorization':`Bearer ${State.token}`},credentials:'include',body:fd});const d=await res.json();if(res.ok&&d.data?.url){videoUrl=d.data.url;el.querySelector('#post-video-el').src=videoUrl;el.querySelector('#post-video-area').style.display='block';Toast.success('Video bereit!');}else Toast.error(d.message||'Upload fehlgeschlagen');}catch{Toast.error('Upload-Fehler');}e.target.value='';});
        el.querySelector('#remove-video')?.addEventListener('click',()=>{videoUrl=null;el.querySelector('#post-video-area').style.display='none';});
    }
    el.querySelector('#post-image-input').onchange=async e=>{const file=e.target.files[0];if(!file)return;if(file.size>5*1024*1024){Toast.error('Max 5 MB');return;}const fd=new FormData();fd.append('file',file);fd.append('purpose','post');Toast.info('Bild wird hochgeladen...');try{const res=await fetch(API.base+'/admin/upload/image',{method:'POST',headers:{'Authorization':`Bearer ${State.token}`},credentials:'include',body:fd});const d=await res.json();if(res.ok&&d.data?.url){mediaUrl=d.data.url;el.querySelector('#post-preview-img').src=mediaUrl;el.querySelector('#post-media-preview').style.display='block';Toast.success('Bereit!');}else Toast.error('Upload fehlgeschlagen');}catch{Toast.error('Upload-Fehler');}e.target.value='';};

    el.querySelector('#ai-assist-btn').onclick=async()=>{
        const ta=el.querySelector('#post-content'),text=ta.value.trim();if(!text){Toast.error('Schreibe zuerst etwas');return;}
        const btn=el.querySelector('#ai-assist-btn');btn.disabled=true;btn.textContent='⏳...';
        try{const res=await API.post('/community/improve-text',{text});if(res?.improved_text){ta.value=res.improved_text;ta.dispatchEvent(new Event('input'));Toast.success(`✨ Verbessert! (${res.credits_used||1} Credit)`);}else if(res?.message?.includes('Credits')){Toast.error(res.message);}else Toast.error('KI nicht verfügbar');}catch(e){Toast.error(e?.message||'KI-Fehler');}
        btn.disabled=false;btn.innerHTML='✨ KI <span class="text-muted" style="font-size:10px">1 Cr.</span>';
    };

    el.querySelector('#submit-post').onclick=async()=>{
        const content=el.querySelector('#post-content').value.trim();if(!content&&!mediaUrl&&!videoUrl){Toast.error('Beitrag darf nicht leer sein');return;}
        const btn=el.querySelector('#submit-post');btn.disabled=true;btn.textContent='Wird gepostet...';
        const body={content};if(videoUrl){body.media_url=videoUrl;body.media_type='video';}else if(mediaUrl){body.media_url=mediaUrl;body.media_type='image';}
        const res=await API.post('/posts',body);
        if(res){Toast.success('Gepostet!');el.querySelector('#post-content').value='';el.querySelector('#post-char-count').textContent='0/5000';mediaUrl=null;videoUrl=null;el.querySelector('#post-media-preview').style.display='none';if(el.querySelector('#post-video-area'))el.querySelector('#post-video-area').style.display='none';el.querySelector('#post-composer').style.display='none';doSearch('');}
        btn.disabled=false;btn.textContent='Posten';
    };

    function renderPost(p){
        const aInit=(p.author?.name||'?')[0].toUpperCase(),aName=H.esc(p.author?.name||'Unbekannt'),aRole=p.author?.role||'member';
        const badge=aRole==='admin'||aRole==='superadmin'?' <span class="badge badge-info" style="font-size:10px">Coach</span>':'';
        const pin=p.is_pinned?'<span class="badge badge-warning" style="font-size:10px;margin-left:6px">📌</span>':'';
        const media = renderMedia(p);
        const salespageLink = renderSalespageBadge(p);
        const bmActive = p.bookmarked_by_me;
        const acts=[];
        if(p.is_mine) acts.push(`<button class="btn btn-ghost btn-sm edit-post" data-id="${p.id}" title="Bearbeiten">✏️</button>`);
        if(p.is_mine || isAdmin) acts.push(`<button class="btn btn-ghost btn-sm delete-post" data-id="${p.id}" title="Löschen">🗑️</button>`);
        acts.push(`<button class="btn btn-ghost btn-sm bookmark-btn" data-id="${p.id}" title="${bmActive?'Gemerkt':'Merken'}" style="${bmActive?'color:var(--primary)':''}">${bmActive?'🔖':'🏷️'}</button>`);
        if(isAdmin){acts.push(`<button class="btn btn-ghost btn-sm pin-post" data-id="${p.id}">${p.is_pinned?'📌':'📍'}</button>`);acts.push(`<button class="btn btn-ghost btn-sm ai-comment-btn" data-id="${p.id}" title="KI-Kommentar">🤖</button>`);}
        const avatar=p.author?.avatar?`<img src="${H.esc(p.author.avatar)}" style="width:40px;height:40px;border-radius:50%;object-fit:cover;flex-shrink:0">`:`<div class="avatar" style="width:40px;height:40px;font-size:16px;flex-shrink:0">${aInit}</div>`;
        return `<div class="card feed-post mb-3" data-post-id="${p.id}"><div class="card-body">
            <div class="flex items-center gap-3 mb-3">${avatar}<div style="flex:1;min-width:0"><div class="font-semibold">${aName}${badge}${pin}</div><div class="text-sm text-muted">${H.ago(p.created_at)}</div></div><div class="flex gap-1">${acts.join('')}</div></div>
            <div class="post-content" style="white-space:pre-wrap;word-break:break-word;line-height:1.6" data-raw="${H.esc(p.content)}" data-role="${aRole}">${renderContent(p.content, aRole)}</div>${media}${salespageLink}
            <div class="post-actions flex items-center gap-3 mt-3" style="border-top:1px solid var(--border);padding-top:12px;flex-wrap:wrap">${reactionBar(p.id,p.my_reaction,p.reaction_counts||{})}
                <button class="btn btn-ghost btn-sm comment-toggle" data-id="${p.id}">💬 ${p.comments_count||0}</button></div>
            <div class="comments-section" id="comments-${p.id}" style="display:none;margin-top:12px"></div>
        </div></div>`;
    }

    function bindEvents(container){
        container.querySelectorAll('.react-btn').forEach(b=>{b.onclick=async()=>{
            b.style.opacity='.5';const res=await API.post(`/posts/${b.dataset.id}/react`,{type:b.dataset.type});
            if(res){const wrap=b.closest('.reaction-wrap');const counts=res.counts||{};const myType=res.type||null;
                wrap.innerHTML=Object.entries(REACTIONS).map(([k,v])=>{const c=(counts)[k]||0;const active=myType===k;
                    return `<button class="react-btn" data-id="${b.dataset.id}" data-type="${k}" style="font-size:15px;padding:4px 8px;background:${active?'rgba(59,130,246,.12)':'var(--bg-hover,#f3f4f6)'};border:1px solid ${active?'var(--primary)':'transparent'};border-radius:20px;cursor:pointer;display:inline-flex;align-items:center;gap:3px;transition:all .15s;line-height:1">${v}${c?`<span style="font-size:11px;font-weight:600">${c}</span>`:''}</button>`;
                }).join('');bindEvents(wrap);}else b.style.opacity='1';
        };});
        container.querySelectorAll('.bookmark-btn').forEach(b=>{b.onclick=async()=>{
            b.disabled=true;const res=await API.post(`/posts/${b.dataset.id}/bookmark`);
            if(res!=null){const bm=res.bookmarked;b.textContent=bm?'🔖':'🏷️';b.title=bm?'Gemerkt':'Merken';b.style.color=bm?'var(--primary)':'';Toast.success(bm?'🔖 Gemerkt':'Lesezeichen entfernt');}
            b.disabled=false;
        };});
        container.querySelectorAll('.ai-comment-btn').forEach(b=>{b.onclick=async()=>{b.disabled=true;b.textContent='⏳';try{const res=await API.post(`/admin/community-ai/suggest-comment/${b.dataset.id}`);if(res?.suggestion&&confirm(`KI-Vorschlag (2 Cr.):\n\n${res.suggestion}\n\nJetzt posten?`)){await API.post(`/admin/community-ai/comment/${b.dataset.id}`);Toast.success('KI-Kommentar gepostet!');doSearch(searchQuery);}}catch{Toast.error('KI-Fehler');}b.disabled=false;b.textContent='🤖';};});

        container.querySelectorAll('.comment-toggle').forEach(b=>{b.onclick=async()=>{
            const id=b.dataset.id, sec=document.getElementById(`comments-${id}`);
            if(sec.style.display!=='none'){sec.style.display='none';return;}
            sec.style.display='block';
            sec.innerHTML='<div class="text-sm text-muted">Laden...</div>';
            const loadComments = async () => {
                const data=await API.get(`/posts/${id}`);
                if(!data){sec.innerHTML='<div class="text-sm text-muted">Fehler</div>';return;}
                const comments=data.comments||[];
                const tree = buildCommentTree(comments);
                const commentsHtml = tree.length > 0
                    ? tree.map(c => renderCommentNode(c, id, 0, isAdmin)).join('')
                    : '<div class="text-sm text-muted mb-3">Noch keine Kommentare</div>';
                sec.innerHTML = `
                    <div class="comments-list">${commentsHtml}</div>
                    <div class="reply-indicator flex items-center gap-2 mb-2" style="display:none;font-size:12px;color:var(--primary-light);padding:4px 8px;background:rgba(59,130,246,.06);border-radius:8px">
                        <span>↩ Antwort an <strong class="reply-to-name"></strong></span>
                        <button class="cancel-reply" style="background:none;border:none;cursor:pointer;font-size:14px;color:var(--text-muted);padding:0 4px">✕</button>
                    </div>
                    <div class="flex gap-2 mt-3">
                        <input class="form-input comment-input" style="flex:1" placeholder="Kommentar schreiben...">
                        <button class="btn btn-primary btn-sm send-c" data-id="${id}">Senden</button>
                    </div>`;
                initCommentSection(sec, id, loadComments, isAdmin);
            };
            await loadComments();
        };});

        container.querySelectorAll('.edit-post').forEach(b=>{b.onclick=()=>{const card=b.closest('.feed-post'),cel=card.querySelector('.post-content'),raw=cel.dataset.raw||cel.textContent,role=cel.dataset.role||'member';cel.innerHTML=`<textarea class="form-textarea edit-ta" rows="3" style="width:100%;resize:vertical">${H.esc(raw)}</textarea><div class="flex gap-2 mt-2"><button class="btn btn-primary btn-sm save-edit" data-id="${b.dataset.id}">Speichern</button><button class="btn btn-ghost btn-sm cancel-edit">Abbrechen</button></div>`;cel.querySelector('.cancel-edit').onclick=()=>{cel.innerHTML=renderContent(raw,role);cel.dataset.raw=raw;};cel.querySelector('.save-edit').onclick=async()=>{const nv=cel.querySelector('.edit-ta').value.trim();if(!nv)return;const res=await API.patch(`/posts/${b.dataset.id}`,{content:nv});if(res){cel.innerHTML=renderContent(nv,role);cel.dataset.raw=nv;Toast.success('Aktualisiert');}};};});
        container.querySelectorAll('.delete-post').forEach(b=>{b.onclick=async()=>{if(!confirm('Post löschen?'))return;if(await API.del(`/posts/${b.dataset.id}`)){b.closest('.feed-post').remove();Toast.success('Gelöscht');}};});
        container.querySelectorAll('.pin-post').forEach(b=>{b.onclick=async()=>{const r=await API.post(`/posts/${b.dataset.id}/pin`);if(r){Toast.success(r.is_pinned?'Angepinnt':'Losgelöst');doSearch(searchQuery);}};});
        container.querySelectorAll('.post-img').forEach(img=>{img.onclick=()=>{const ov=document.createElement('div');ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px';ov.innerHTML=`<img src="${img.src}" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">`;ov.onclick=()=>ov.remove();document.body.appendChild(ov);};});
    }

    async function loadPage(){if(loading||!hasMore)return;loading=true;el.querySelector('#feed-loader').style.display='block';const q=searchQuery?`&search=${encodeURIComponent(searchQuery)}`:'';const data=await API.get(`/feed?page=${page}&limit=15${q}`);el.querySelector('#feed-loader').style.display='none';loading=false;if(!data?.posts?.length){hasMore=false;if(page===1)el.querySelector('#feed-list').innerHTML=searchQuery?'<div class="empty-state"><div class="icon">🔍</div><h3>Keine Ergebnisse</h3><p class="text-muted">Versuche einen anderen Suchbegriff</p></div>':'<div class="empty-state"><div class="icon">📝</div><h3>Noch keine Beiträge</h3><p class="text-muted">Starte die Diskussion!</p></div>';return;}const frag=document.createElement('div');frag.innerHTML=data.posts.map(p=>renderPost(p)).join('');bindEvents(frag);el.querySelector('#feed-list').appendChild(frag);if(page>=data.pagination.total_pages)hasMore=false;page++;}

    const observer=new IntersectionObserver(entries=>{if(entries[0].isIntersecting)loadPage();},{rootMargin:'200px'});
    observer.observe(el.querySelector('#feed-sentinel'));
    await loadPage();
},{auth:true});

Router.add('/feed/bookmarks', async function PageBookmarks(_, el) {
    Layout.setTitle('Gemerkte Posts');
    let page=1, loading=false, hasMore=true;
    el.innerHTML = `<div class="flex items-center gap-3 mb-4"><a href="/feed" data-link class="btn btn-ghost btn-sm">← Feed</a><h1 class="page-title" style="margin:0">🔖 Gemerkte Posts</h1></div><div id="bm-list"></div><div id="bm-sentinel" style="height:1px"></div><div id="bm-loader" class="text-center py-4" style="display:none"><div class="skeleton" style="height:80px;border-radius:8px"></div></div>`;
    function renderBmPost(p){
        const aInit=(p.author?.name||'?')[0].toUpperCase(),aName=H.esc(p.author?.name||'Unbekannt'),aRole=p.author?.role||'member';
        const badge=aRole==='admin'||aRole==='superadmin'?' <span class="badge badge-info" style="font-size:10px">Coach</span>':'';
        const media = renderMedia(p);
        const avatar=p.author?.avatar?`<img src="${H.esc(p.author.avatar)}" style="width:40px;height:40px;border-radius:50%;object-fit:cover;flex-shrink:0">`:`<div class="avatar" style="width:40px;height:40px;font-size:16px;flex-shrink:0">${aInit}</div>`;
        return `<div class="card feed-post mb-3" data-post-id="${p.id}"><div class="card-body"><div class="flex items-center gap-3 mb-3">${avatar}<div style="flex:1;min-width:0"><div class="font-semibold">${aName}${badge}</div><div class="text-sm text-muted">${H.ago(p.created_at)}</div></div><button class="btn btn-ghost btn-sm bm-remove" data-id="${p.id}" title="Lesezeichen entfernen" style="color:var(--primary)">🔖</button></div><div style="white-space:pre-wrap;word-break:break-word;line-height:1.6">${renderContent(p.content, aRole)}</div>${media}<div class="mt-3" style="border-top:1px solid var(--border);padding-top:10px"><a href="/posts/${p.id}" data-link class="btn btn-ghost btn-sm" style="font-size:13px">Zum Post →</a></div></div></div>`;
    }
    async function loadBm(){if(loading||!hasMore)return;loading=true;el.querySelector('#bm-loader').style.display='block';const data=await API.get(`/bookmarks?page=${page}`);el.querySelector('#bm-loader').style.display='none';loading=false;if(!data?.posts?.length){hasMore=false;if(page===1)el.querySelector('#bm-list').innerHTML='<div class="empty-state"><div class="icon">🔖</div><h3>Keine gemerkten Posts</h3><p class="text-muted">Tippe 🏷️ bei einem Post um ihn zu merken</p></div>';return;}
    const frag=document.createElement('div');frag.innerHTML=data.posts.map(p=>renderBmPost(p)).join('');
    frag.querySelectorAll('.bm-remove').forEach(b=>{b.onclick=async()=>{await API.post(`/posts/${b.dataset.id}/bookmark`);b.closest('.feed-post').remove();Toast.success('Lesezeichen entfernt');};});
    el.querySelector('#bm-list').appendChild(frag);if(page>=data.pagination.total_pages)hasMore=false;page++;}
    const obs=new IntersectionObserver(entries=>{if(entries[0].isIntersecting)loadBm();},{rootMargin:'200px'});
    obs.observe(el.querySelector('#bm-sentinel'));
    await loadBm();
},{auth:true});

Router.add('/posts/:id', async function(params,el){
    Layout.setTitle('Beitrag');
    const isAdmin=State.user?.role==='admin'||State.user?.role==='superadmin';
    el.innerHTML='<div class="skeleton" style="height:200px"></div>';
    const data=await API.get(`/posts/${params.id}`);
    if(!data?.post){el.innerHTML='<div class="empty-state"><div class="icon">❌</div><h3>Nicht gefunden</h3><a href="/feed" data-link class="btn btn-primary mt-3">Zurück</a></div>';return;}
    const p=data.post,comments=data.comments||[],aRole=p.author?.role||'member';
    const avatar=p.author?.avatar?`<img src="${H.esc(p.author.avatar)}" style="width:48px;height:48px;border-radius:50%;object-fit:cover">`:`<div class="avatar" style="width:48px;height:48px;font-size:18px">${(p.author?.name||'?')[0].toUpperCase()}</div>`;
    const media = renderMedia(p);
    const salespageLink = renderSalespageBadge(p);
    const bmActive = p.bookmarked_by_me;
    const tree = buildCommentTree(comments);

    el.innerHTML=`<a href="/feed" data-link class="btn btn-ghost btn-sm mb-3">← Feed</a>
    <div class="card mb-4"><div class="card-body"><div class="flex items-center gap-3 mb-3">${avatar}<div style="flex:1"><div class="font-semibold">${H.esc(p.author?.name||'')}</div><div class="text-sm text-muted">${H.ago(p.created_at)}</div></div>
    <button class="btn btn-ghost btn-sm" id="detail-bm" style="${bmActive?'color:var(--primary)':''}">${bmActive?'🔖':'🏷️'}</button></div>
    <div style="white-space:pre-wrap;font-size:16px;line-height:1.6">${renderContent(p.content,aRole)}</div>${media}${salespageLink}
    <div class="flex items-center gap-3 mt-4 flex-wrap" style="border-top:1px solid var(--border);padding-top:12px">${reactionBar(p.id,p.my_reaction,p.reaction_counts)} <span class="text-sm text-muted" style="padding:8px">💬 ${p.comments_count}</span>
    ${isAdmin?`<button class="btn btn-ghost btn-sm" id="detail-ai-comment" data-id="${p.id}">🤖 KI-Kommentar</button>`:''}</div></div></div>
    <div class="card"><div class="card-header"><h3>Kommentare</h3></div><div class="card-body" id="detail-comments-body">
    <div class="comments-list">${tree.length>0 ? tree.map(c=>renderCommentNode(c,params.id,0,isAdmin)).join('') : '<p class="text-muted">Noch keine Kommentare.</p>'}</div>
    <div class="reply-indicator flex items-center gap-2 mb-2" style="display:none;font-size:12px;color:var(--primary-light);padding:4px 8px;background:rgba(59,130,246,.06);border-radius:8px">
        <span>↩ Antwort an <strong class="reply-to-name"></strong></span>
        <button class="cancel-reply" style="background:none;border:none;cursor:pointer;font-size:14px;color:var(--text-muted);padding:0 4px">✕</button>
    </div>
    <div class="flex gap-2 mt-4" style="border-top:1px solid var(--border);padding-top:16px"><input class="form-input comment-input" placeholder="Kommentar schreiben..." style="flex:1"><button class="btn btn-primary send-c" data-id="${params.id}">Senden</button></div></div></div>`;

    const reloadDetail = () => Router.navigate(`/posts/${params.id}`, true);
    initCommentSection(el.querySelector('#detail-comments-body'), params.id, reloadDetail, isAdmin);

    el.querySelector('#detail-bm').onclick=async function(){this.disabled=true;const res=await API.post(`/posts/${params.id}/bookmark`);if(res!=null){const bm=res.bookmarked;this.textContent=bm?'🔖':'🏷️';this.style.color=bm?'var(--primary)':'';Toast.success(bm?'🔖 Gemerkt':'Entfernt');}this.disabled=false;};
    el.addEventListener('click',e=>{const tag=e.target.closest('.hashtag');if(tag){e.preventDefault();Router.navigate('/feed');setTimeout(()=>{const si=document.getElementById('feed-search');if(si){si.value='#'+tag.dataset.tag;si.dispatchEvent(new Event('input',{bubbles:true}));}},200);}});
    el.querySelectorAll('.react-btn').forEach(b=>{b.onclick=async()=>{await API.post(`/posts/${b.dataset.id}/react`,{type:b.dataset.type});reloadDetail();}});
    el.querySelector('#detail-ai-comment')?.addEventListener('click',async function(){this.disabled=true;this.textContent='⏳...';try{const res=await API.post(`/admin/community-ai/suggest-comment/${params.id}`);if(res?.suggestion&&confirm(`KI-Vorschlag (2 Credits):\n\n${res.suggestion}\n\nJetzt posten?`)){await API.post(`/admin/community-ai/comment/${params.id}`);Toast.success('Gepostet!');reloadDetail();}}catch{Toast.error('KI-Fehler');}this.disabled=false;this.textContent='🤖 KI-Kommentar';});
},{auth:true});
