/**
 * member-spaces.js — Community Spaces Hub + Feed v1.0
 * Space-Uebersicht als Kacheln, Paywall-Anzeige, Feed pro Space
 */
(function(){
const ACCESS_LABELS = {free:'Frei',paid:'Premium',credits:'Credits',drip:'Zeitgesteuert',invite:'Einladung'};
const LOCK_ICONS = {paid:'💳',credits:'🪙',drip:'⏳',invite:'🔑'};

// ═══ Space-Hub (Uebersicht) ═══════════════════════
window.PageSpaces = async function(_,el){
    Layout.setTitle('Community');
    el.innerHTML = `<h1 class="page-title">Community Spaces</h1><div id="spaces-grid" class="kpi-grid"><div class="skeleton" style="height:200px"></div></div>`;
    const data = await API.get('/spaces');
    const grid = document.getElementById('spaces-grid');
    const spaces = data?.spaces || [];

    if(!spaces.length){
        grid.innerHTML = '<div class="empty-state"><div class="icon">🏠</div><h3>Noch keine Spaces</h3><p class="text-muted">Der Admin hat noch keine Community-Bereiche erstellt.</p></div>';
        return;
    }

    grid.innerHTML = spaces.map(s => {
        const locked = !s.has_access;
        const lockIcon = LOCK_ICONS[s.access_type] || '';
        return `<div class="card space-tile ${locked?'space-locked':''}" data-id="${s.id}" style="cursor:pointer;border-top:4px solid ${H.esc(s.color)};position:relative;${locked?'opacity:0.85':''}">
            ${locked?`<div style="position:absolute;top:12px;right:12px;font-size:20px;">${lockIcon}</div>`:''}
            <div class="card-body" style="text-align:center;padding:24px 16px;">
                <div style="font-size:40px;margin-bottom:8px;">${H.esc(s.icon)}</div>
                <h3 style="font-size:16px;margin-bottom:4px;">${H.esc(s.name)}</h3>
                <p class="text-sm text-muted mb-3">${H.truncate(s.description,60)}</p>
                <div class="flex gap-2 justify-center flex-wrap">
                    <span class="text-sm text-muted">${s.member_count||0} Mitglieder</span>
                    <span class="text-sm text-muted">${s.post_count||0} Posts</span>
                </div>
                ${locked ? renderPaywall(s, data.days_since_join) : '<div style="margin-top:12px;"><span class="badge badge-success">Zugang</span></div>'}
                ${s.is_archived?'<div class="text-sm text-muted mt-2">📦 Archiviert (nur lesen)</div>':''}
            </div>
        </div>`;
    }).join('');

    grid.querySelectorAll('.space-tile').forEach(tile => {
        tile.onclick = async function(){
            const sid = this.dataset.id;
            const space = spaces.find(s=>s.id==sid);
            if(!space) return;

            if(!space.has_access){
                if(space.access_type === 'free' || space.access_type === 'drip'){
                    // Auto-join fuer free/drip
                    const res = await API.post(`/spaces/${sid}/join`);
                    if(res){ Toast.success('Willkommen!'); Router.navigate('/spaces/'+sid); }
                } else if(space.access_type === 'credits'){
                    if(confirm(`Dieser Space kostet ${space.credit_cost} Credits${space.credit_interval==='monthly'?' pro Monat':''}. Beitreten?`)){
                        const res = await API.post(`/spaces/${sid}/join`);
                        if(res){ Toast.success('Willkommen!'); Router.navigate('/spaces/'+sid); }
                    }
                } else if(space.access_type === 'invite'){
                    const code = prompt('Einladungscode eingeben:');
                    if(code){
                        const res = await API.post(`/spaces/${sid}/join`, {invite_code:code});
                        if(res){ Toast.success('Willkommen!'); Router.navigate('/spaces/'+sid); }
                    }
                } else if(space.access_type === 'paid'){
                    Toast.info('Bezahlte Spaces werden bald verfuegbar sein.');
                }
                return;
            }
            Router.navigate('/spaces/'+sid);
        };
    });
};

function renderPaywall(s, daysSince){
    if(s.access_type === 'paid')
        return `<div class="mt-3"><span class="badge badge-warning">${H.formatEur(s.price_eur)}/${s.price_interval==='monthly'?'Mo':'Jahr'}</span></div>`;
    if(s.access_type === 'credits')
        return `<div class="mt-3"><span class="badge badge-info">${s.credit_cost} Credits${s.credit_interval==='monthly'?'/Mo':''}</span></div>`;
    if(s.access_type === 'drip')
        return `<div class="mt-3"><div class="text-sm text-muted">Freischaltung in ${Math.max(0, s.drip_days - (daysSince||0))} Tagen</div><div style="background:var(--border);border-radius:4px;height:6px;margin-top:6px;"><div style="background:var(--primary);height:100%;border-radius:4px;width:${Math.min(100,((daysSince||0)/s.drip_days)*100)}%;"></div></div></div>`;
    if(s.access_type === 'invite')
        return `<div class="mt-3"><span class="badge badge-neutral">Einladungscode noetig</span></div>`;
    return '';
}

// ═══ Space-Feed ═══════════════════════════════════
window.PageSpaceFeed = async function(params,el){
    const sid = params.id;
    el.innerHTML = '<div class="skeleton" style="height:300px"></div>';

    const data = await API.get(`/spaces/${sid}/feed`);
    if(!data){ el.innerHTML = '<div class="empty-state"><div class="icon">🔒</div><h3>Kein Zugang</h3></div>'; return; }

    const space = data.space;
    Layout.setTitle(space.name);

    el.innerHTML = `
        <div class="flex items-center gap-3 mb-4" style="flex-wrap:wrap;">
            <a href="/spaces" data-link class="btn btn-ghost btn-sm">&larr; Spaces</a>
            <div style="font-size:28px;">${H.esc(space.icon)}</div>
            <div>
                <h1 class="page-title" style="margin:0;font-size:20px;">${H.esc(space.name)}</h1>
                <p class="text-sm text-muted">${H.esc(space.description||'')}</p>
            </div>
        </div>
        ${space.is_archived?'':'<div class="card mb-4" id="sp-post-form"><div class="card-body"><textarea class="form-textarea" id="sp-post-input" placeholder="Schreibe etwas in diesen Space..." rows="2"></textarea><div class="flex justify-end mt-2"><button class="btn btn-primary btn-sm" id="sp-post-send">${icon("send")} Posten</button></div></div></div>'}
        <div id="sp-feed">${renderPosts(data.posts||[])}</div>`;

    if(!space.is_archived){
        document.getElementById('sp-post-send')?.addEventListener('click', async()=>{
            const input = document.getElementById('sp-post-input');
            const content = input.value.trim();
            if(!content) return;
            const res = await API.post('/posts', {content, space_id: parseInt(sid)});
            if(res){ Toast.success('Gepostet!'); input.value=''; reloadFeed(sid); }
        });
    }

    document.getElementById('sp-feed').querySelectorAll('.like-btn').forEach(b => {
        b.onclick = async()=>{ await API.post(`/posts/${b.dataset.id}/like`); reloadFeed(sid); };
    });
};

function renderPosts(posts){
    if(!posts.length) return '<div class="empty-state"><div class="icon">📝</div><h3>Noch keine Beitraege</h3></div>';
    return posts.map(p => `
        <div class="card feed-post mb-3"><div class="card-body">
            <div class="post-header"><div class="avatar" style="width:36px;height:36px;font-size:14px;">${H.initials(p)}</div>
            <div><div class="font-semibold text-sm">${H.esc(H.fullName(p))}</div><div class="post-meta">${H.ago(p.created_at)}${p.is_pinned?' 📌':''}</div></div></div>
            <div class="post-content" style="margin-top:8px;">${H.esc(p.content)}</div>
            <div class="post-actions mt-2"><button class="btn btn-ghost btn-sm like-btn" data-id="${p.id}">${icon('heart')} ${p.likes_count||0}</button><button class="btn btn-ghost btn-sm">${icon('comment')} ${p.comments_count||0}</button></div>
        </div></div>`).join('');
}

async function reloadFeed(sid){
    const data = await API.get(`/spaces/${sid}/feed`);
    const feed = document.getElementById('sp-feed');
    if(feed && data) feed.innerHTML = renderPosts(data.posts||[]);
    feed?.querySelectorAll('.like-btn').forEach(b => {
        b.onclick = async()=>{ await API.post(`/posts/${b.dataset.id}/like`); reloadFeed(sid); };
    });
}

Router.add('/spaces', window.PageSpaces, {auth:true});
Router.add('/spaces/:id', window.PageSpaceFeed, {auth:true});
})();
