/**
 * member-spaces.js — Community Spaces v2.0
 * v2.0: Redesign — Header mit Banner, Avatar-Ring, Kommentare inline, besseres Feed-Layout
 */
(function(){
const SVG = {
    heart: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>',
    heartFill: '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>',
    comment: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
    send: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>',
    pin: '<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M16 12V4h1V2H7v2h1v8l-2 2v2h5v6h2v-6h5v-2z"/></svg>',
    back: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>'
};

function initials(author) {
    const n = author?.name || '?';
    return n.split(' ').map(w => w[0]).join('').substring(0,2).toUpperCase();
}
function avatarHtml(author, size) {
    size = size || 36;
    if (author?.avatar) return `<img src="${H.esc(author.avatar)}" style="width:${size}px;height:${size}px;border-radius:50%;object-fit:cover;">`;
    return `<div class="avatar" style="width:${size}px;height:${size}px;font-size:${size*0.38}px;">${initials(author)}</div>`;
}

// ═══ Space Hub ═══
window.PageSpaces = async function(_,el){
    Layout.setTitle('Spaces');
    el.innerHTML = '<div class="skeleton" style="height:200px"></div>';
    const data = await API.get('/spaces');
    const spaces = data?.spaces || [];
    if(!spaces.length){
        el.innerHTML = '<div class="empty-state"><div class="icon" style="font-size:48px;">&#x1F3E0;</div><h3>Noch keine Spaces</h3><p class="text-muted">Der Admin hat noch keine Community-Bereiche erstellt.</p></div>';
        return;
    }
    el.innerHTML = `<h1 class="page-title" style="margin-bottom:20px;">Community Spaces</h1><div class="kpi-grid">${spaces.map(s => {
        const locked = !s.has_access;
        return `<div class="card space-tile" data-id="${s.id}" style="cursor:pointer;border-top:4px solid ${H.esc(s.color)};${locked?'opacity:0.7':''}">
            <div class="card-body" style="text-align:center;padding:20px 16px;">
                <div style="font-size:36px;margin-bottom:6px;">${H.esc(s.icon)}</div>
                <h3 style="font-size:15px;margin:0 0 4px;">${H.esc(s.name)}</h3>
                <p class="text-sm text-muted" style="margin:0 0 8px;">${H.truncate(s.description,60)}</p>
                <div class="text-sm text-muted">${s.member_count||0} Mitglieder &middot; ${s.post_count||0} Posts</div>
                ${locked ? `<div style="margin-top:10px;"><span class="badge badge-neutral">Gesperrt</span></div>` : `<div style="margin-top:10px;"><span class="badge badge-success">Beitreten</span></div>`}
            </div></div>`;
    }).join('')}</div>`;
    el.querySelectorAll('.space-tile').forEach(t => t.onclick = () => {
        const s = spaces.find(x => x.id == t.dataset.id);
        if(!s) return;
        if(!s.has_access){ handleJoin(s, data.days_since_join); return; }
        Router.navigate('/spaces/'+s.id);
    });
};

async function handleJoin(s, daysSince){
    if(s.access_type==='free'||s.access_type==='drip'){
        const r = await API.post(`/spaces/${s.id}/join`);
        if(r){ Toast.success('Willkommen!'); Router.navigate('/spaces/'+s.id); }
    } else if(s.access_type==='credits'){
        if(confirm(`Dieser Space kostet ${s.credit_cost} Credits. Beitreten?`)){
            const r = await API.post(`/spaces/${s.id}/join`);
            if(r){ Toast.success('Willkommen!'); Router.navigate('/spaces/'+s.id); }
        }
    } else if(s.access_type==='invite'){
        const code = prompt('Einladungscode eingeben:');
        if(code){ const r = await API.post(`/spaces/${s.id}/join`,{invite_code:code}); if(r){ Toast.success('Willkommen!'); Router.navigate('/spaces/'+s.id); }}
    } else { Toast.info('Bezahlte Spaces bald verf\u00FCgbar.'); }
}

// ═══ Space Feed ═══
window.PageSpaceFeed = async function(params,el){
    const sid = params.id;
    el.innerHTML = '<div class="skeleton" style="height:300px"></div>';
    const data = await API.get(`/spaces/${sid}/feed`);
    if(!data){ el.innerHTML = '<div class="empty-state"><h3>Kein Zugang</h3></div>'; return; }
    const sp = data.space, members = data.members||[], mc = data.member_count||0;
    Layout.setTitle(sp.name);

    const membersHtml = members.length ? `<div style="display:flex;align-items:center;gap:4px;margin-top:10px;">
        ${members.slice(0,6).map(m => {
            if(m.avatar_url) return `<img src="${H.esc(m.avatar_url)}" title="${H.esc(m.first_name||m.name)}" style="width:28px;height:28px;border-radius:50%;border:2px solid #fff;object-fit:cover;">`;
            const ini = (m.first_name||m.name||'?').substring(0,1).toUpperCase();
            return `<div class="avatar" title="${H.esc(m.first_name||m.name)}" style="width:28px;height:28px;font-size:11px;border:2px solid #fff;">${ini}</div>`;
        }).join('')}${mc>6?`<span class="text-sm text-muted" style="margin-left:4px;">+${mc-6}</span>`:''}</div>` : '';

    el.innerHTML = `
        <div style="background:linear-gradient(135deg,${H.esc(sp.color)}22,${H.esc(sp.color)}08);border-radius:12px;padding:20px;margin-bottom:20px;">
            <div style="display:flex;align-items:flex-start;gap:12px;flex-wrap:wrap;">
                <a href="/spaces" data-link style="color:var(--text-muted);text-decoration:none;padding:4px;">${SVG.back}</a>
                <div style="font-size:36px;line-height:1;">${H.esc(sp.icon)}</div>
                <div style="flex:1;min-width:180px;">
                    <h1 style="margin:0;font-size:20px;font-weight:700;">${H.esc(sp.name)}</h1>
                    <p class="text-sm text-muted" style="margin:4px 0 0;">${H.esc(sp.description||'')}</p>
                    <div class="text-sm text-muted" style="margin-top:6px;">${mc} Mitglieder</div>
                    ${membersHtml}
                </div>
            </div>
        </div>
        ${sp.is_archived?'<div class="text-sm text-muted" style="text-align:center;margin-bottom:16px;">Archiviert &mdash; nur lesen</div>':`
        <div class="card" style="margin-bottom:20px;"><div class="card-body" style="padding:14px;">
            <div style="display:flex;gap:10px;align-items:flex-start;">
                ${avatarHtml({name:State.user?.name,avatar:State.user?.avatar_url},34)}
                <textarea id="sp-input" class="form-textarea" placeholder="Teile etwas mit der Community..." rows="2" style="flex:1;resize:vertical;min-height:44px;"></textarea>
            </div>
            <div style="display:flex;justify-content:flex-end;margin-top:8px;">
                <button class="btn btn-primary btn-sm" id="sp-send">${SVG.send} Posten</button>
            </div>
        </div></div>`}
        <div id="sp-feed"></div>`;

    renderFeed(data.posts||[], sid);

    document.getElementById('sp-send')?.addEventListener('click', async()=>{
        const inp = document.getElementById('sp-input');
        const txt = inp.value.trim();
        if(!txt) return;
        const r = await API.post('/posts',{content:txt, space_id:parseInt(sid)});
        if(r){ Toast.success('Gepostet!'); inp.value=''; reloadFeed(sid); }
    });
};

function renderFeed(posts, sid){
    const feed = document.getElementById('sp-feed');
    if(!feed) return;
    if(!posts.length){
        feed.innerHTML = '<div class="empty-state" style="padding:40px 20px;"><div style="font-size:40px;margin-bottom:8px;">&#x1F4DD;</div><h3>Noch keine Beitr\u00E4ge</h3><p class="text-muted">Sei der Erste!</p></div>';
        return;
    }
    feed.innerHTML = posts.map(p => postCard(p)).join('');
    bindPostActions(feed, sid);
}

function postCard(p){
    const pinBadge = p.is_pinned ? `<span style="color:var(--warning);margin-left:auto;">${SVG.pin} Angepinnt</span>` : '';
    const likeClass = p.liked_by_me ? 'color:var(--danger);' : '';
    const likeIcon = p.liked_by_me ? SVG.heartFill : SVG.heart;
    return `<div class="card" style="margin-bottom:12px;" data-post-id="${p.id}">
        <div class="card-body" style="padding:14px;">
            <div style="display:flex;align-items:center;gap:10px;">
                ${avatarHtml(p.author, 36)}
                <div style="flex:1;min-width:0;">
                    <div style="font-weight:600;font-size:14px;">${H.esc(p.author?.name||'Unbekannt')}${p.author?.role==='admin'?' <span class="badge badge-primary" style="font-size:10px;padding:1px 6px;">Admin</span>':''}</div>
                    <div class="text-sm text-muted">${H.ago(p.created_at)}</div>
                </div>
                ${pinBadge}
            </div>
            <div style="margin-top:10px;font-size:14px;line-height:1.6;white-space:pre-wrap;word-break:break-word;">${H.esc(p.content)}</div>
            ${p.image_url?`<img src="${H.esc(p.image_url)}" style="margin-top:10px;border-radius:8px;max-width:100%;max-height:400px;object-fit:cover;">`:''}
            <div style="display:flex;gap:12px;margin-top:12px;padding-top:10px;border-top:1px solid var(--border);">
                <button class="btn btn-ghost btn-sm like-btn" data-id="${p.id}" style="${likeClass}font-size:13px;display:flex;align-items:center;gap:4px;">${likeIcon} ${p.likes_count||''}</button>
                <button class="btn btn-ghost btn-sm comment-toggle" data-id="${p.id}" style="font-size:13px;display:flex;align-items:center;gap:4px;">${SVG.comment} ${p.comments_count||''}</button>
            </div>
            <div class="comments-section" id="comments-${p.id}" style="display:none;margin-top:10px;"></div>
        </div></div>`;
}

function bindPostActions(container, sid){
    container.querySelectorAll('.like-btn').forEach(b => {
        b.onclick = async()=>{ await API.post(`/posts/${b.dataset.id}/like`); reloadFeed(sid); };
    });
    container.querySelectorAll('.comment-toggle').forEach(b => {
        b.onclick = () => toggleComments(b.dataset.id);
    });
}

async function toggleComments(postId){
    const section = document.getElementById('comments-'+postId);
    if(!section) return;
    if(section.style.display !== 'none'){ section.style.display='none'; return; }
    section.style.display='block';
    section.innerHTML='<div class="text-sm text-muted">Lade...</div>';
    const data = await API.get(`/posts/${postId}`);
    if(!data){ section.innerHTML='<div class="text-sm text-muted">Fehler</div>'; return; }
    const comments = data.comments||[];
    section.innerHTML = `${comments.map(c => `
        <div style="display:flex;gap:8px;padding:8px 0;${c.parent_id?'margin-left:24px;':''}border-bottom:1px solid var(--border);">
            ${avatarHtml(c.author, 26)}
            <div style="flex:1;min-width:0;">
                <div style="font-size:12px;"><strong>${H.esc(c.author?.name||'?')}</strong>${c.author?.role==='admin'?' <span class="badge badge-primary" style="font-size:9px;padding:0 4px;">Admin</span>':''} <span class="text-muted">${H.ago(c.created_at)}</span></div>
                <div style="font-size:13px;margin-top:2px;">${H.esc(c.content)}</div>
            </div>
        </div>`).join('')}
        <div style="display:flex;gap:8px;margin-top:10px;align-items:center;">
            <input class="form-input" id="ci-${postId}" placeholder="Kommentar schreiben..." style="flex:1;font-size:13px;padding:6px 10px;">
            <button class="btn btn-primary btn-sm comment-send" data-id="${postId}" style="white-space:nowrap;">${SVG.send}</button>
        </div>`;
    section.querySelector('.comment-send')?.addEventListener('click', async()=>{
        const inp = document.getElementById('ci-'+postId);
        const txt = inp?.value?.trim();
        if(!txt) return;
        const r = await API.post(`/posts/${postId}/comments`,{content:txt});
        if(r){ Toast.success('Kommentar gepostet!'); toggleComments(postId); toggleComments(postId); }
    });
}

async function reloadFeed(sid){
    const data = await API.get(`/spaces/${sid}/feed`);
    if(data) renderFeed(data.posts||[], sid);
}

Router.add('/spaces', window.PageSpaces, {auth:true});
Router.add('/spaces/:id', window.PageSpaceFeed, {auth:true});
})();
