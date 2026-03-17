/**
 * member-spaces.js — Community Spaces v4.2 (Thematische Kanaele)
 * v4.2: + autoGrow ohne max-height Limit (Textarea passt sich dynamisch an)
 * v4.1: + Space-Bild (image_url) in Kanalliste + Feed-Header
 * Abhaengig von: community-helpers.js
 */
(function(){
const SVG = {
    send: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>',
    pin: '<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M16 12V4h1V2H7v2h1v8l-2 2v2h5v6h2v-6h5v-2z"/></svg>',
    back: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>',
    hash: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="9" x2="20" y2="9"/><line x1="4" y1="15" x2="20" y2="15"/><line x1="10" y1="3" x2="8" y2="21"/><line x1="16" y1="3" x2="14" y2="21"/></svg>',
    lock: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
    comment: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>'
};
function av(a,s){
    s=s||36;
    if(a?.avatar) return `<img src="${H.esc(a.avatar)}" style="width:${s}px;height:${s}px;border-radius:50%;object-fit:cover;">`;
    const ini = (a?.name||'?').split(' ').map(w=>w[0]).join('').substring(0,2).toUpperCase();
    return `<div class="avatar" style="width:${s}px;height:${s}px;font-size:${s*0.38}px;">${ini}</div>`;
}
function spaceThumb(s, size){
    size = size || 36;
    if(s.image_url) return `<img src="${H.esc(s.image_url)}" style="width:${size}px;height:${size}px;border-radius:8px;object-fit:cover;flex-shrink:0;">`;
    return `<div style="flex-shrink:0;width:${size}px;height:${size}px;border-radius:8px;background:${H.esc(s.color)}18;display:flex;align-items:center;justify-content:center;font-size:${Math.round(size*0.5)}px;">${H.esc(s.icon)}</div>`;
}
const isAdmin = () => State.user?.role === 'admin' || State.user?.role === 'superadmin';

// ═══ Kanalliste ═══
window.PageSpaces = async function(_,el){
    Layout.setTitle('Spaces');
    el.innerHTML = '<div class="skeleton" style="height:200px"></div>';
    const data = await API.get('/spaces');
    const spaces = data?.spaces || [];
    if(!spaces.length){
        el.innerHTML = '<div class="empty-state" style="padding:60px 20px;"><div style="font-size:48px;margin-bottom:12px;">&#x1F4AC;</div><h3>Noch keine Kan\u00E4le</h3><p class="text-muted">Der Admin hat noch keine Themenkan\u00E4le erstellt.</p></div>';
        return;
    }
    const open = spaces.filter(s => s.has_access || s.access_type==='free');
    const locked = spaces.filter(s => !s.has_access && s.access_type!=='free');
    el.innerHTML = `<h1 class="page-title" style="margin-bottom:4px;">Spaces</h1>
        <p class="text-muted text-sm" style="margin-bottom:20px;">Themenkan\u00E4le deiner Community</p>
        <div id="sp-channels">${chList(open,false)}${locked.length?`<div class="text-sm text-muted" style="margin:16px 0 8px;font-weight:600;text-transform:uppercase;letter-spacing:.5px;">Exklusiv</div>${chList(locked,true)}`:''}</div>`;
    el.querySelectorAll('.ch-row').forEach(row => {
        row.onclick = () => {
            const s = spaces.find(x => x.id == row.dataset.id);
            if(!s) return;
            if(!s.has_access && s.access_type!=='free'){ joinFlow(s); return; }
            Router.navigate('/spaces/'+s.id);
        };
    });
};
function chList(list,locked){
    return list.map(s => `<div class="ch-row" data-id="${s.id}" style="display:flex;align-items:center;gap:12px;padding:10px 14px;border-radius:8px;cursor:pointer;transition:background .15s;margin-bottom:2px;${locked?'opacity:.65':''}">
        ${spaceThumb(s, 36)}
        <div style="flex:1;min-width:0;"><div style="display:flex;align-items:center;gap:6px;">
            ${locked?SVG.lock:`<span style="color:var(--text-muted);opacity:.5;">${SVG.hash}</span>`}
            <span style="font-weight:${s.post_count>0?'700':'500'};font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${H.esc(s.name)}</span>
        </div>${s.description?`<div class="text-sm text-muted" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;margin-top:1px;">${H.truncate(s.description,50)}</div>`:''}</div>
        <div class="text-sm text-muted" style="flex-shrink:0;text-align:right;"><div>${s.member_count||0} Mitgl.</div><div>${s.post_count||0} Posts</div></div>
    </div>`).join('');
}
async function joinFlow(s){
    if(s.access_type==='credits'){
        if(!confirm(`Dieser Kanal kostet ${s.credit_cost} Credits. Beitreten?`)) return;
        const r=await API.post(`/spaces/${s.id}/join`); if(r){Toast.success('Willkommen!');Router.navigate('/spaces/'+s.id);}
    } else if(s.access_type==='invite'){
        const code=prompt('Einladungscode:'); if(code){const r=await API.post(`/spaces/${s.id}/join`,{invite_code:code});if(r){Toast.success('Willkommen!');Router.navigate('/spaces/'+s.id);}}
    } else if(s.access_type==='paid'){ Toast.info('Bezahlte Kan\u00E4le bald verf\u00FCgbar.');
    } else if(s.access_type==='drip'){ Toast.info('Wird sp\u00E4ter freigeschaltet.'); }
}

// ═══ Space Feed ═══
window.PageSpaceFeed = async function(params,el){
    const sid = params.id;
    el.innerHTML = '<div class="skeleton" style="height:300px"></div>';
    let data = await API.get(`/spaces/${sid}/feed`);
    if(!data){ await API.post(`/spaces/${sid}/join`); data = await API.get(`/spaces/${sid}/feed`); }
    if(!data){ el.innerHTML='<div class="empty-state"><h3>Kein Zugang</h3></div>'; return; }
    const sp=data.space, members=data.members||[], mc=data.member_count||0;
    Layout.setTitle(sp.name);
    const ring = members.slice(0,5).map(m => {
        if(m.avatar_url) return `<img src="${H.esc(m.avatar_url)}" title="${H.esc(m.first_name||m.name)}" style="width:24px;height:24px;border-radius:50%;border:2px solid var(--bg);object-fit:cover;margin-left:-6px;">`;
        return `<div class="avatar" title="${H.esc(m.first_name||m.name)}" style="width:24px;height:24px;font-size:10px;border:2px solid var(--bg);margin-left:-6px;">${(m.first_name||m.name||'?')[0].toUpperCase()}</div>`;
    }).join('');

    el.innerHTML = `
        <div style="display:flex;align-items:center;gap:10px;padding-bottom:14px;border-bottom:1px solid var(--border);margin-bottom:16px;flex-wrap:wrap;">
            <a href="/spaces" data-link style="color:var(--text-muted);display:flex;padding:4px;">${SVG.back}</a>
            ${spaceThumb(sp, 32)}
            <div style="flex:1;min-width:120px;">
                <div style="font-weight:700;font-size:16px;">${H.esc(sp.name)}</div>
                ${sp.description?`<div class="text-sm text-muted">${H.esc(sp.description)}</div>`:''}
            </div>
            <div style="display:flex;align-items:center;">${ring}${mc>5?`<span class="text-sm text-muted" style="margin-left:6px;">+${mc-5}</span>`:''}<span class="text-sm text-muted" style="margin-left:8px;">${mc} Mitgl.</span></div>
        </div>
        ${sp.is_archived?'<div class="text-sm text-muted" style="text-align:center;margin-bottom:16px;">Archiviert</div>':`
        <div class="card mb-4" id="sp-composer"><div class="card-body" style="padding:12px 14px;">
            <div style="display:flex;gap:10px;align-items:flex-start;">
                ${av({name:State.user?.name,avatar:State.user?.avatar_url},32)}
                <textarea id="sp-input" class="form-textarea" placeholder="Nachricht an #${H.esc(sp.name)}..." rows="1" style="flex:1;resize:none;min-height:38px;font-size:14px;padding:8px 12px;overflow:hidden;"></textarea>
            </div>
            <div id="sp-media-preview" style="display:none;margin:8px 0 0 42px;position:relative;">
                <img id="sp-preview-img" style="max-height:160px;border-radius:8px;">
                <button class="btn btn-ghost btn-sm" id="sp-remove-media" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:50%;width:24px;height:24px;padding:0;">&#x2715;</button>
            </div>
            <div id="sp-video-preview" style="display:none;margin:8px 0 0 42px;position:relative;">
                <video id="sp-preview-video" style="max-height:160px;border-radius:8px;" controls></video>
                <button class="btn btn-ghost btn-sm" id="sp-remove-video" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:50%;width:24px;height:24px;padding:0;">&#x2715;</button>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;padding-left:42px;flex-wrap:wrap;gap:6px;">
                <div class="flex gap-1" id="sp-composer-btns"></div>
                <button class="btn btn-primary btn-sm" id="sp-send" style="height:34px;padding:0 14px;">${SVG.send} Posten</button>
            </div>
        </div></div>`}
        <div id="sp-feed"></div>`;

    window.__spaceId = sid;
    window.__spaceMediaUrl = null;
    window.__spaceVideoUrl = null;
    renderFeed(data.posts||[], sid);
    autoGrow();

    document.getElementById('sp-remove-media')?.addEventListener('click',()=>{ window.__spaceMediaUrl=null; document.getElementById('sp-media-preview').style.display='none'; });
    document.getElementById('sp-remove-video')?.addEventListener('click',()=>{ window.__spaceVideoUrl=null; document.getElementById('sp-video-preview').style.display='none'; });

    document.getElementById('sp-send')?.addEventListener('click', async()=>{
        const inp=document.getElementById('sp-input'), txt=inp.value.trim();
        if(!txt && !window.__spaceMediaUrl && !window.__spaceVideoUrl) return;
        const body = {content:txt, space_id:parseInt(sid)};
        if(window.__spaceVideoUrl){ body.media_url=window.__spaceVideoUrl; body.media_type='video'; }
        else if(window.__spaceMediaUrl){ body.image_url=window.__spaceMediaUrl; body.media_type='image'; }
        const r=await API.post('/posts',body);
        if(r){ Toast.success('Gepostet!'); inp.value=''; inp.style.height='38px'; window.__spaceMediaUrl=null; window.__spaceVideoUrl=null;
            document.getElementById('sp-media-preview').style.display='none'; document.getElementById('sp-video-preview').style.display='none'; reloadFeed(sid); }
    });
};

function autoGrow(){
    const ta=document.getElementById('sp-input'); if(!ta) return;
    ta.addEventListener('input',()=>{ta.style.height='auto';ta.style.height=ta.scrollHeight+'px';});
    ta.addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();document.getElementById('sp-send')?.click();}});
}

function renderFeed(posts,sid){
    const feed=document.getElementById('sp-feed'); if(!feed) return;
    if(!posts.length){ feed.innerHTML='<div class="empty-state" style="padding:40px 20px;"><div style="font-size:36px;margin-bottom:8px;">&#x1F4AD;</div><h3>Noch keine Beitr\u00E4ge</h3><p class="text-muted">Starte die Unterhaltung!</p></div>'; return; }
    feed.innerHTML = posts.map(p=>postCard(p)).join('');
    bindActions(feed, sid);
}

function postCard(p){
    const pinned = p.is_pinned?`<span class="text-sm" style="color:var(--warning);margin-left:auto;display:flex;align-items:center;gap:3px;">${SVG.pin} Angepinnt</span>`:'';
    const role = p.author?.role||'member';
    const badge = (role==='admin'||role==='superadmin')?' <span class="badge badge-info" style="font-size:10px">Coach</span>':'';
    const media = (typeof renderMedia==='function') ? renderMedia(p) : '';
    const content = (typeof renderContent==='function') ? renderContent(p.content, role) : H.esc(p.content||'');
    const reactions = (typeof reactionBar==='function') ? reactionBar(p.id, p.my_reaction, p.reaction_counts||{}) : '';
    const acts = [];
    if(p.is_mine) acts.push(`<button class="btn btn-ghost btn-sm edit-post" data-id="${p.id}" title="Bearbeiten" style="font-size:12px;">&#x270F;&#xFE0F;</button>`);
    if(p.is_mine||isAdmin()) acts.push(`<button class="btn btn-ghost btn-sm delete-post" data-id="${p.id}" title="L\u00F6schen" style="font-size:12px;">&#x1F5D1;&#xFE0F;</button>`);
    if(isAdmin()) acts.push(`<button class="btn btn-ghost btn-sm pin-post" data-id="${p.id}" style="font-size:12px;">${p.is_pinned?'&#x1F4CC;':'&#x1F4CD;'}</button>`);

    return `<div class="card feed-post" style="margin-bottom:10px;" data-post-id="${p.id}" data-author-id="${p.author?.id||''}"><div class="card-body" style="padding:12px 14px;">
        <div style="display:flex;align-items:center;gap:8px;">
            ${av(p.author,32)}
            <div style="flex:1;min-width:0;"><span style="font-weight:600;font-size:13px;">${H.esc(p.author?.name||'?')}${badge}</span> <span class="text-sm text-muted">&middot; ${H.ago(p.created_at)}</span></div>
            ${pinned}<div class="flex gap-1">${acts.join('')}</div>
        </div>
        <div class="post-content" style="margin:8px 0 0 40px;font-size:14px;line-height:1.55;white-space:pre-wrap;word-break:break-word;" data-raw="${H.esc(p.content||'')}" data-role="${role}">${content}</div>
        <div style="margin-left:40px;">${media}</div>
        <div class="post-actions" style="display:flex;align-items:center;gap:8px;margin:10px 0 0 40px;padding-top:8px;border-top:1px solid var(--border);flex-wrap:wrap;">
            ${reactions}
            <button class="btn btn-ghost btn-sm comment-toggle" data-id="${p.id}" style="font-size:12px;display:flex;align-items:center;gap:4px;">${SVG.comment} ${p.comments_count||0}</button>
        </div>
        <div class="comments-section" id="comments-${p.id}" style="display:none;margin:10px 0 0 40px;"></div>
    </div></div>`;
}

function bindActions(el, sid){
    const reload = ()=>reloadFeed(sid);
    if(typeof bindSharedPostEvents==='function') bindSharedPostEvents(el, reload, isAdmin());
    el.querySelectorAll('.comment-toggle').forEach(b=>{
        b.onclick = async()=>{
            const sec=document.getElementById('comments-'+b.dataset.id);
            if(sec.style.display!=='none'){sec.style.display='none';return;}
            sec.style.display='block';
            if(typeof loadAndRenderComments==='function') await loadAndRenderComments(b.dataset.id, sec, isAdmin());
            else sec.innerHTML='<div class="text-sm text-muted">Kommentare nicht verf\u00FCgbar</div>';
        };
    });
}

async function reloadFeed(sid){
    const d=await API.get(`/spaces/${sid}/feed`);
    if(d) renderFeed(d.posts||[], sid);
}

if(!document.getElementById('sp-ch-style')){
    const st=document.createElement('style'); st.id='sp-ch-style';
    st.textContent='.ch-row:hover{background:var(--bg-hover,rgba(0,0,0,.04));}';
    document.head.appendChild(st);
}

Router.add('/spaces', window.PageSpaces, {auth:true});
Router.add('/spaces/:id', window.PageSpaceFeed, {auth:true});
})();