/**
 * glulando — Community Feed Cards v1.1
 * v1.1: + data-ai-generated Attribut am Card-Element fuer sofortiges KI-Badge
 *         (member-ai-label.js v1.5 prueft dieses Attribut direkt, kein API-Cache noetig)
 * v1.0: Card-basiertes Feed-Layout (ersetzt WA-Bubbles)
 * Abhaengig von: community-helpers.js
 */
(function(){
const CF_CSS_ID = 'card-feed-css';
function injectCSS() {
    if (document.getElementById(CF_CSS_ID)) return;
    const s = document.createElement('style'); s.id = CF_CSS_ID;
    s.textContent = `
.cf-wrap{min-height:100vh;background:var(--bg,#f5f6f8)}
.cf-banner{background:linear-gradient(135deg,var(--primary,#1a9e7a),#0d6b52);padding:20px 16px 16px;color:#fff}
.cf-banner-inner{max-width:680px;margin:0 auto;display:flex;align-items:center;gap:12px}
.cf-banner-avatar{width:48px;height:48px;border-radius:12px;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:800;flex-shrink:0}
.cf-banner-avatar img{width:100%;height:100%;border-radius:12px;object-fit:cover}
.cf-banner h1{margin:0;font-size:17px;font-weight:800}
.cf-banner-sub{font-size:12px;opacity:.8;margin-top:1px}
.cf-banner-desc{max-width:680px;margin:8px auto 0;font-size:13px;opacity:.8;line-height:1.4}
.cf-tabs{max-width:680px;margin:0 auto;display:flex;background:var(--bg-card,#fff);border-bottom:1px solid var(--border);position:sticky;top:0;z-index:15}
.cf-tab{flex:1;padding:11px 0;background:none;border:none;border-bottom:2px solid transparent;cursor:pointer;font-size:13px;font-weight:500;color:var(--text-muted);transition:all .15s;font-family:inherit}
.cf-tab.active{color:var(--primary);font-weight:700;border-bottom-color:var(--primary)}
.cf-body{max-width:680px;margin:0 auto;padding:12px 12px 80px}
.cf-compose{background:var(--bg-card,#fff);border-radius:12px;border:1px solid var(--border);padding:12px 14px;display:flex;align-items:center;gap:10px;cursor:pointer;margin-bottom:12px}
.cf-compose-avatar{width:36px;height:36px;border-radius:50%;background:var(--primary);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px;flex-shrink:0}
.cf-compose-avatar img{width:100%;height:100%;border-radius:50%;object-fit:cover}
.cf-compose-text{flex:1;color:var(--text-muted);font-size:14px}
.cf-compose-btns{display:flex;gap:4px}
.cf-compose-btns button{background:var(--bg,#f5f6f8);border:none;border-radius:8px;width:32px;height:32px;cursor:pointer;font-size:14px;display:flex;align-items:center;justify-content:center}
.cf-card{background:var(--bg-card,#fff);border-radius:12px;border:1px solid var(--border);margin-bottom:12px;overflow:hidden;transition:box-shadow .15s}
.cf-card:hover{box-shadow:0 2px 8px rgba(0,0,0,.06)}
.cf-card-head{padding:14px 16px 0;display:flex;align-items:center;gap:10px}
.cf-card-avatar{width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;flex-shrink:0;color:#fff}
.cf-card-avatar img{width:100%;height:100%;border-radius:50%;object-fit:cover}
.cf-card-author{font-weight:700;font-size:14px;display:flex;align-items:center;gap:5px;flex-wrap:wrap}
.cf-card-time{font-size:12px;color:var(--text-muted)}
.cf-card-badge{font-size:10px;font-weight:700;color:var(--primary);background:rgba(26,158,122,.1);padding:1px 6px;border-radius:4px}
.cf-card-pin{font-size:10px;background:rgba(245,158,11,.1);color:#f59e0b;padding:2px 7px;border-radius:4px;font-weight:600}
.cf-card-content{padding:10px 16px 0;font-size:14px;line-height:1.55;word-break:break-word;white-space:pre-wrap}
.cf-card-media{margin:10px 12px 0}
.cf-card-media img,.cf-card-media video{width:100%;border-radius:8px;max-height:380px;object-fit:cover;display:block;cursor:zoom-in}
.cf-card-stats{padding:6px 16px 0;display:flex;justify-content:space-between;font-size:12px;color:var(--text-muted)}
.cf-card-actions{display:flex;border-top:1px solid var(--border);margin:8px 16px 0}
.cf-card-actions button{flex:1;display:flex;align-items:center;justify-content:center;gap:5px;padding:10px 0;background:none;border:none;cursor:pointer;font-size:13px;font-weight:500;color:var(--text-muted);transition:color .15s;font-family:inherit}
.cf-card-actions button:hover{color:var(--primary)}
.cf-card-actions button.active{color:var(--primary);font-weight:700}
.cf-comments{border-top:1px solid var(--border);padding:12px 16px;background:var(--bg,#f5f6f8)}
.cf-menu-actions{display:flex;gap:2px}
.cf-menu-actions button{background:none;border:none;cursor:pointer;padding:4px;color:var(--text-muted);font-size:16px;border-radius:6px;line-height:1}
.cf-menu-actions button:hover{background:var(--bg-hover,#f0f0f0)}
.cf-search{margin-bottom:12px;position:relative}
.cf-search input{width:100%;background:var(--bg-card,#fff);border:1px solid var(--border);border-radius:10px;padding:9px 14px 9px 36px;font-size:13px;color:var(--text);font-family:inherit}
.cf-search-icon{position:absolute;left:12px;top:50%;transform:translateY(-50%);font-size:13px;opacity:.4}
@media(max-width:640px){.cf-body{padding:8px 8px 80px}.cf-card-head{padding:12px 12px 0}.cf-card-content{padding:8px 12px 0}.cf-card-media{margin:8px 8px 0}.cf-card-stats{padding:4px 12px 0}.cf-card-actions{margin:6px 12px 0}.cf-comments{padding:10px 12px}.cf-banner{padding:16px 12px 12px}}
`;
    document.head.appendChild(s);
}

Router.add('/feed', async function PageCardFeed(_, el) {
    injectCSS();
    Layout.setTitle('Community');
    const isAdmin = State.user?.role === 'admin' || State.user?.role === 'superadmin';
    const userName = State.user?.name || 'Du';
    const userInit = userName[0].toUpperCase();
    const userAvatar = State.user?.avatar;
    let page = 1, loading = false, hasMore = true, searchQuery = '';

    const webapp = State.webapp || {};
    const wName = webapp.name || 'Community';
    const wLogo = webapp.logo_url || '';
    const wInit = wName[0]?.toUpperCase() || 'C';

    const avatarHtml = (url, initials, bg) => url
        ? `<img src="${H.esc(url)}" loading="lazy">`
        : initials;

    el.innerHTML = `<div class="cf-wrap">
        <div class="cf-banner">
            <div class="cf-banner-inner">
                <div class="cf-banner-avatar">${avatarHtml(wLogo, wInit)}</div>
                <div style="flex:1"><h1>${H.esc(wName)}</h1><div class="cf-banner-sub">Community Feed</div></div>
                <a href="/feed/bookmarks" data-link style="color:#fff;opacity:.7;font-size:18px;text-decoration:none" title="Gemerkte Beitraege">&#128278;</a>
            </div>
        </div>
        <div class="cf-tabs">
            <button class="cf-tab active" data-tab="feed">&#128221; Feed</button>
            <button class="cf-tab" data-tab="members">&#128101; Mitglieder</button>
            <button class="cf-tab" data-tab="files">&#128193; Dateien</button>
        </div>
        <div class="cf-body">
            <div class="cf-search"><span class="cf-search-icon">&#128269;</span><input id="cf-search" placeholder="Community durchsuchen... #hashtag"></div>
            <div class="cf-compose" id="cf-compose-trigger">
                <div class="cf-compose-avatar">${avatarHtml(userAvatar, userInit)}</div>
                <span class="cf-compose-text">Teile etwas mit der Community...</span>
                <div class="cf-compose-btns">
                    <button title="Bild">&#128247;</button>
                    <button title="KI">&#10024;</button>
                </div>
            </div>
            <div id="cf-composer-full" style="display:none" class="cf-card" style="margin-bottom:12px">
                <div style="padding:14px 16px">
                    <textarea class="form-textarea" id="cf-post-ta" placeholder="Was beschaeftigt dich gerade?" rows="3" style="resize:vertical;width:100%;font-family:inherit"></textarea>
                    <div id="cf-media-prev" style="display:none;margin-top:8px;position:relative"><img id="cf-prev-img" style="max-height:160px;border-radius:8px"><button id="cf-rm-media" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border:none;border-radius:50%;width:24px;height:24px;cursor:pointer;font-size:12px">&#10005;</button></div>
                    <div class="flex justify-between items-center mt-3">
                        <div class="flex gap-2">
                            <label class="btn btn-ghost btn-sm" style="cursor:pointer">&#128444;&#65039; Bild<input type="file" id="cf-img-input" accept="image/*" style="display:none"></label>
                            <button class="btn btn-ghost btn-sm" id="cf-ai-btn">&#10024; KI</button>
                        </div>
                        <div class="flex gap-2 items-center">
                            <span class="text-sm text-muted" id="cf-char">0/5000</span>
                            <button class="btn btn-primary btn-sm" id="cf-send">Posten</button>
                        </div>
                    </div>
                </div>
            </div>
            <div id="cf-feed-list"></div>
            <div id="cf-sentinel" style="height:1px"></div>
            <div id="cf-loader" style="display:none;text-align:center;padding:16px"><div class="skeleton" style="height:80px;border-radius:12px"></div></div>
        </div>
    </div>`;

    el.querySelectorAll('.cf-tab').forEach(t => t.onclick = () => {
        el.querySelectorAll('.cf-tab').forEach(x => x.classList.remove('active'));
        t.classList.add('active');
        if (t.dataset.tab !== 'feed') Toast.info('Kommt bald!');
    });

    let sTimer;
    el.querySelector('#cf-search').oninput = e => { clearTimeout(sTimer); sTimer = setTimeout(() => { searchQuery = e.target.value.trim(); page = 1; hasMore = true; el.querySelector('#cf-feed-list').innerHTML = ''; loadPage(); }, 400); };

    let mediaUrl = null;
    el.querySelector('#cf-compose-trigger').onclick = () => { const c = el.querySelector('#cf-composer-full'); c.style.display = c.style.display === 'none' ? 'block' : 'none'; if (c.style.display === 'block') el.querySelector('#cf-post-ta').focus(); };
    el.querySelector('#cf-post-ta').oninput = e => el.querySelector('#cf-char').textContent = `${e.target.value.length}/5000`;
    el.querySelector('#cf-rm-media').onclick = () => { mediaUrl = null; el.querySelector('#cf-media-prev').style.display = 'none'; };
    el.querySelector('#cf-img-input').onchange = async e => { const f = e.target.files[0]; if (!f) return; if (f.size > 5*1024*1024) { Toast.error('Max 5 MB'); return; } const fd = new FormData(); fd.append('file',f); fd.append('purpose','post'); Toast.info('Hochladen...'); try { const r = await fetch(API.base+'/admin/upload/image',{method:'POST',headers:{'Authorization':`Bearer ${State.token}`},credentials:'include',body:fd}); const d=await r.json(); if(r.ok&&d.data?.url){mediaUrl=d.data.url;el.querySelector('#cf-prev-img').src=mediaUrl;el.querySelector('#cf-media-prev').style.display='block';Toast.success('Bereit!');}else Toast.error('Fehler');} catch{Toast.error('Upload-Fehler');}e.target.value=''; };
    el.querySelector('#cf-ai-btn').onclick = async () => { const ta=el.querySelector('#cf-post-ta'),t=ta.value.trim(); if(!t){Toast.error('Schreib zuerst etwas');return;} try{const r=await API.post('/community/improve-text',{text:t});if(r?.improved_text){ta.value=r.improved_text;ta.dispatchEvent(new Event('input'));Toast.success('Verbessert!');}}catch{Toast.error('KI-Fehler');} };
    el.querySelector('#cf-send').onclick = async () => { const content=el.querySelector('#cf-post-ta').value.trim(); if(!content&&!mediaUrl){Toast.error('Beitrag darf nicht leer sein');return;} const btn=el.querySelector('#cf-send');btn.disabled=true;btn.textContent='...'; const body={content};if(mediaUrl){body.media_url=mediaUrl;body.media_type='image';} const res=await API.post('/posts',body); if(res){Toast.success('Gepostet!');el.querySelector('#cf-post-ta').value='';el.querySelector('#cf-char').textContent='0/5000';mediaUrl=null;el.querySelector('#cf-media-prev').style.display='none';el.querySelector('#cf-composer-full').style.display='none';page=1;hasMore=true;el.querySelector('#cf-feed-list').innerHTML='';loadPage();}btn.disabled=false;btn.textContent='Posten'; };

    // ── Render Card ──
    // v1.1: data-ai-generated="${p.is_ai_generated ? '1' : '0'}" fuer sofortiges KI-Badge
    function renderCard(p) {
        const aInit=(p.author?.name||'?')[0].toUpperCase(), aName=H.esc(p.author?.name||'Unbekannt'), aRole=p.author?.role||'member';
        const isCoach=aRole==='admin'||aRole==='superadmin';
        const avBg=isCoach?'var(--primary)':'#6366f1';
        const avHtml=p.author?.avatar?`<img src="${H.esc(p.author.avatar)}" loading="lazy">`:`<span>${aInit}</span>`;
        const badge=isCoach?`<span class="cf-card-badge">Coach</span>`:'';
        const pin=p.is_pinned?`<span class="cf-card-pin">&#128204; Angepinnt</span>`:'';
        const media=renderMedia(p);
        const link=renderSalespageBadge(p);
        const rc=p.reaction_counts||{}, totalR=Object.values(rc).reduce((a,b)=>a+b,0);
        const myR=p.my_reaction;
        const cCount=p.comments_count||0;
        const aiGenerated=p.is_ai_generated?'1':'0';
        const acts=[];
        if(p.is_mine) acts.push(`<button class="btn btn-ghost btn-sm edit-post" data-id="${p.id}" title="Bearbeiten" style="font-size:14px">&#9999;&#65039;</button>`);
        if(p.is_mine||isAdmin) acts.push(`<button class="btn btn-ghost btn-sm delete-post" data-id="${p.id}" title="Loeschen" style="font-size:14px">&#128465;&#65039;</button>`);
        acts.push(`<button class="btn btn-ghost btn-sm bookmark-btn" data-id="${p.id}" style="font-size:14px;${p.bookmarked_by_me?'color:var(--primary)':''}">${p.bookmarked_by_me?'&#128278;':'&#127991;&#65039;'}</button>`);
        if(isAdmin) acts.push(`<button class="btn btn-ghost btn-sm pin-post" data-id="${p.id}" style="font-size:14px">${p.is_pinned?'&#128204;':'&#128205;'}</button>`);

        return `<div class="cf-card feed-post" data-post-id="${p.id}" data-author-id="${p.author?.id||''}" data-ai-generated="${aiGenerated}">
            <div class="cf-card-head">
                <div class="cf-card-avatar" style="background:${avBg}">${avHtml}</div>
                <div style="flex:1;min-width:0">
                    <div class="cf-card-author">${aName} ${badge} ${pin}</div>
                    <div class="cf-card-time">${H.ago(p.created_at)}</div>
                </div>
                <div class="cf-menu-actions">${acts.join('')}</div>
            </div>
            <div class="cf-card-content post-content" data-raw="${H.esc(p.content)}" data-role="${aRole}">${renderContent(p.content, aRole)}</div>
            ${media?`<div class="cf-card-media">${media}</div>`:''}${link}
            <div class="cf-card-stats">
                <span>${totalR>0?reactionSummary(rc,totalR):''}</span>
                <span class="comment-toggle" data-id="${p.id}" style="cursor:pointer">${cCount} Kommentar${cCount!==1?'e':''}</span>
            </div>
            <div class="cf-card-actions">
                ${Object.entries(REACTIONS).map(([k,v])=>{const c=(rc)[k]||0;const a=myR===k;return `<button class="react-btn${a?' active':''}" data-id="${p.id}" data-type="${k}">${v}${c?` ${c}`:''}</button>`;}).join('')}
                <button class="comment-toggle" data-id="${p.id}">&#128172; Kommentar</button>
            </div>
            <div class="cf-comments comments-section" id="comments-${p.id}" style="display:none"></div>
        </div>`;
    }

    function reactionSummary(rc, total) {
        const top = Object.entries(rc).filter(([,v])=>v>0).sort((a,b)=>b[1]-a[1]).slice(0,3).map(([k])=>REACTIONS[k]).join('');
        return `${top} ${total}`;
    }

    function bindEvents(container) {
        bindSharedPostEvents(container, () => { page=1;hasMore=true;el.querySelector('#cf-feed-list').innerHTML='';loadPage(); }, isAdmin);
        container.querySelectorAll('.comment-toggle').forEach(b => { b.onclick = async () => {
            const id=b.dataset.id, sec=document.getElementById(`comments-${id}`);
            if(sec.style.display!=='none'){sec.style.display='none';return;}
            sec.style.display='block';
            await loadAndRenderComments(id, sec, isAdmin);
        }; });
    }

    async function loadPage() {
        if(loading||!hasMore) return; loading=true;
        el.querySelector('#cf-loader').style.display='block';
        const q=searchQuery?`&search=${encodeURIComponent(searchQuery)}`:'';
        const data=await API.get(`/feed?page=${page}&limit=15${q}`);
        el.querySelector('#cf-loader').style.display='none'; loading=false;
        if(!data?.posts?.length){hasMore=false;if(page===1)el.querySelector('#cf-feed-list').innerHTML='<div class="empty-state"><div class="icon">&#128221;</div><h3>Noch keine Beitraege</h3><p class="text-muted">Starte die Diskussion mit dem ersten Post!</p></div>';return;}
        const frag=document.createElement('div');
        frag.innerHTML=data.posts.map(p=>renderCard(p)).join('');
        bindEvents(frag);
        el.querySelector('#cf-feed-list').appendChild(frag);
        if(page>=data.pagination.total_pages) hasMore=false; page++;
    }
    const obs=new IntersectionObserver(entries=>{if(entries[0].isIntersecting)loadPage();},{rootMargin:'200px'});
    obs.observe(el.querySelector('#cf-sentinel'));
    await loadPage();
}, { auth: true });
})();
