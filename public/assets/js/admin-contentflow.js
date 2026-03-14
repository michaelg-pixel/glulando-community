/**
 * glulando SPA — Admin ContentFlow Page v2.2
 * Content-Kalender mit plattform-spezifischer Bild/Video-Generierung + Text-Overlay
 * UPDATE 14.03.2026: Format-Auswahl, Text auf Bild/Video, Kalender
 * REGEL: < 300 Zeilen!
 */

window.PageAdminContentFlow = async function(params, el) {
    Layout.setTitle('ContentFlow');
    let currentStatus = '', currentPlatform = '', viewMode = 'list';

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4 flex-wrap gap-2">
        <h1 class="page-title" style="margin:0">📅 ContentFlow</h1>
        <div class="flex gap-2">
            <button class="btn btn-secondary btn-sm" id="acf-ai-ideas">🤖 Ideen</button>
            <button class="btn btn-primary btn-sm" id="acf-new">${icon('plus')} Neu</button>
        </div>
    </div>
    <div class="kpi-grid mb-4" id="acf-stats"></div>
    <div style="display:flex;flex-direction:column;gap:8px;" class="mb-4">
        <div class="flex justify-between items-center flex-wrap gap-2">
            <div class="tabs" id="acf-status-tabs" style="overflow-x:auto;flex-wrap:nowrap;-webkit-overflow-scrolling:touch;">
                <button class="tab active" data-status="">Alle</button><button class="tab" data-status="idea">💡 Ideen</button><button class="tab" data-status="draft">📝 Entwurf</button><button class="tab" data-status="scheduled">📅 Geplant</button><button class="tab" data-status="published">✅ Live</button>
            </div>
            <div class="flex gap-1" id="acf-view-toggle">
                <button class="btn btn-sm btn-secondary acf-view active" data-view="list">☰ Liste</button>
                <button class="btn btn-sm btn-ghost acf-view" data-view="calendar">📅 Kalender</button>
            </div>
        </div>
        <select class="form-select" id="acf-platform" style="width:100%;max-width:200px;">
            <option value="">Alle Plattformen</option><option value="instagram">Instagram</option><option value="facebook">Facebook</option><option value="linkedin">LinkedIn</option><option value="tiktok">TikTok</option><option value="youtube">YouTube</option><option value="twitter">Twitter/X</option><option value="blog">Blog</option><option value="email">E-Mail</option>
        </select>
    </div>
    <div id="acf-list"><div class="skeleton" style="height:300px"></div></div>
    <div id="acf-calendar" style="display:none;"></div>`;

    loadStats(); loadContent();

    document.getElementById('acf-view-toggle').addEventListener('click', (e) => {
        const btn = e.target.closest('.acf-view'); if (!btn) return;
        viewMode = btn.dataset.view;
        document.querySelectorAll('.acf-view').forEach(b => b.className = `btn btn-sm ${b.dataset.view===viewMode?'btn-secondary active':'btn-ghost'}`);
        document.getElementById('acf-list').style.display = viewMode==='list'?'':'none';
        document.getElementById('acf-calendar').style.display = viewMode==='calendar'?'':'none';
        if (viewMode==='calendar') ContentFlowCalendar.render(document.getElementById('acf-calendar'), (id)=>openEditor(id), (d)=>openEditor(null,d));
    });

    async function loadStats() {
        const s = await API.get('/content-calendar/stats'); const el = document.getElementById('acf-stats');
        if (!s) { el.innerHTML=''; return; }
        el.innerHTML = `<div class="card kpi-card"><div class="kpi-label">Gesamt</div><div class="kpi-value">${s.total??0}</div></div><div class="card kpi-card"><div class="kpi-label">💡 Ideen</div><div class="kpi-value">${s.ideas??0}</div></div><div class="card kpi-card"><div class="kpi-label">📅 Geplant</div><div class="kpi-value">${s.scheduled??0}</div></div><div class="card kpi-card"><div class="kpi-label">✅ Live</div><div class="kpi-value">${s.published??0}</div></div>`;
    }

    async function loadContent() {
        let url = '/content-calendar?limit=50';
        if (currentStatus) url += `&status=${currentStatus}`; if (currentPlatform) url += `&platform=${currentPlatform}`;
        const data = await API.get(url); const list = document.getElementById('acf-list');
        if (!data?.items?.length) { list.innerHTML = '<div class="empty-state"><div class="icon">📅</div><h3>Kein Content</h3><p class="text-muted">Erstelle Content oder lass die KI Ideen generieren.</p></div>'; return; }
        list.innerHTML = data.items.map(i => {
            const img = i.media_urls?.length ? i.media_urls[0] : null;
            const tags = i.hashtags?.length ? i.hashtags.slice(0,5).join(' ') : '';
            return `<div class="card mb-3" style="border-left:3px solid ${statusColor(i.status)};"><div class="card-body" style="padding:12px;"><div class="flex gap-3 items-start">${img?`<img src="${H.esc(img)}" style="width:64px;height:64px;border-radius:8px;object-fit:cover;flex-shrink:0;">`:''}<div style="flex:1;min-width:0;"><div class="font-semibold" style="font-size:15px;margin-bottom:4px;">${H.esc(i.title)}</div>${i.content?`<div class="text-sm text-muted mb-2" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">${H.esc(H.truncate(i.content,120))}</div>`:''}<div class="flex gap-2 flex-wrap items-center"><span class="badge ${statusBadge(i.status)}">${statusLabel(i.status)}</span><span class="badge badge-neutral">${i.platform||'-'}</span>${i.scheduled_at?`<span class="text-xs text-muted">📅 ${new Date(i.scheduled_at).toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})}</span>`:''}</div>${tags?`<div class="text-xs text-muted mt-1" style="opacity:.7">${H.esc(tags)}…</div>`:''}</div><div class="flex flex-col gap-1" style="flex-shrink:0;"><button class="btn btn-ghost btn-sm acf-edit" data-id="${i.id}">✏️</button><button class="btn btn-ghost btn-sm acf-del" data-id="${i.id}" style="color:var(--danger);">🗑️</button></div></div></div></div>`;
        }).join('');
        list.querySelectorAll('.acf-edit').forEach(b => b.addEventListener('click', () => openEditor(b.dataset.id)));
        list.querySelectorAll('.acf-del').forEach(b => b.addEventListener('click', () => delContent(b.dataset.id)));
    }

    document.getElementById('acf-status-tabs').addEventListener('click', (e) => { if (!e.target.classList.contains('tab')) return; document.querySelectorAll('#acf-status-tabs .tab').forEach(t=>t.classList.remove('active')); e.target.classList.add('active'); currentStatus=e.target.dataset.status; loadContent(); });
    document.getElementById('acf-platform').addEventListener('change', (e) => { currentPlatform=e.target.value; loadContent(); });
    document.getElementById('acf-new').addEventListener('click', () => openEditor(null));
    document.getElementById('acf-ai-ideas').addEventListener('click', async () => { const b=document.getElementById('acf-ai-ideas'); b.disabled=true; b.innerHTML='<span class="spinner-sm"></span>'; const r=await API.post('/content-calendar/ai-ideas',{niche:State.webapp?.niche||'Online-Business',platform:currentPlatform||'instagram',count:10}); b.disabled=false; b.innerHTML='🤖 Ideen'; if(r?.ideas){Toast.success(`${r.ideas.length} Ideen generiert!`);loadContent();loadStats();} });

    async function openEditor(contentId, presetDate) {
        let ex = null;
        if (contentId) { const r=await API.get(`/content-calendar/${contentId}`); ex=r?.item||null; }
        const ov = document.createElement('div'); ov.className='modal-overlay';
        const mediaHtml = (ex?.media_urls?.length) ? ex.media_urls.map(u=>`<img src="${H.esc(u)}" style="width:72px;height:72px;border-radius:8px;object-fit:cover;">`).join('') : '';
        const hashStr = (ex?.hashtags?.length) ? ex.hashtags.join(' ') : '';
        const schedVal = ex?.scheduled_at ? ex.scheduled_at.slice(0,16) : (presetDate?presetDate+'T10:00':'');

        ov.innerHTML = `
        <div class="modal" style="max-width:540px;width:calc(100% - 24px);margin:12px auto;max-height:90vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center"><h2 style="margin:0;font-size:18px;">${contentId?'✏️ Bearbeiten':'📝 Neuer Content'}</h2><button class="btn btn-ghost acf-close">✕</button></div>
            <div class="modal-body" style="padding:12px;">
                <div class="form-group"><label class="form-label">Titel</label><input class="form-input" id="acf-m-title" value="${H.esc(ex?.title||'')}" placeholder="z.B. 5 Tipps fuer mehr Reichweite"></div>
                <div class="form-group"><label class="form-label">Caption / Text</label><textarea class="form-textarea" id="acf-m-caption" rows="3">${H.esc(ex?.content||'')}</textarea>
                    <div class="flex gap-1 mt-1"><button class="btn btn-ghost btn-sm" id="acf-m-ai-caption">🤖 Caption</button><button class="btn btn-ghost btn-sm" id="acf-m-ai-hashtags">🏷️ Hashtags</button></div>
                </div>
                <div class="form-group"><label class="form-label">Hashtags</label><input class="form-input" id="acf-m-hashtags" value="${H.esc(hashStr)}" placeholder="#marketing #content"></div>
                <div class="grid-2" style="gap:8px;">
                    <div class="form-group"><label class="form-label">Plattform</label><select class="form-select" id="acf-m-platform"><option value="instagram">Instagram</option><option value="facebook">Facebook</option><option value="linkedin">LinkedIn</option><option value="tiktok">TikTok</option><option value="youtube">YouTube</option><option value="twitter">Twitter/X</option><option value="blog">Blog</option><option value="email">E-Mail</option></select></div>
                    <div class="form-group"><label class="form-label">Status</label><select class="form-select" id="acf-m-status"><option value="idea">Idee</option><option value="draft">Entwurf</option><option value="scheduled">Geplant</option></select></div>
                </div>
                <div class="form-group"><label class="form-label">Geplant fuer</label><input class="form-input" type="datetime-local" id="acf-m-scheduled" value="${schedVal}"></div>

                <div class="form-group" style="border-top:1px solid var(--border);padding-top:12px;">
                    <label class="form-label">🎨 Media erstellen</label>
                    <div id="acf-m-media" class="flex gap-2 flex-wrap mb-2">${mediaHtml}</div>
                    <select class="form-select mb-2" id="acf-m-format">
                        <option value="instagram_post">📸 Instagram Post (1080×1080)</option>
                        <option value="instagram_reel">🎬 Instagram Reel (1080×1920)</option>
                        <option value="instagram_story">📱 Instagram Story (1080×1920)</option>
                        <option value="facebook_post">📘 Facebook Post (1200×630)</option>
                        <option value="tiktok">🎵 TikTok (1080×1920)</option>
                        <option value="youtube_thumbnail">🖼️ YouTube Thumbnail (1280×720)</option>
                        <option value="youtube_short">🎬 YouTube Short (1080×1920)</option>
                        <option value="linkedin_post">💼 LinkedIn Post (1200×627)</option>
                        <option value="twitter_post">🐦 Twitter/X Post (1200×675)</option>
                        <option value="pinterest_pin">📌 Pinterest Pin (1000×1500)</option>
                    </select>
                    <div class="grid-2 mb-2" style="gap:8px;">
                        <input class="form-input" id="acf-m-headline" placeholder="Headline auf dem Bild (optional)">
                        <input class="form-input" id="acf-m-subline" placeholder="Untertitel (optional)">
                    </div>
                    <select class="form-select mb-2" id="acf-m-textpos">
                        <option value="bottom">Text unten</option><option value="center">Text mittig</option><option value="top">Text oben</option>
                    </select>
                    <div class="flex gap-2 flex-wrap">
                        <button class="btn btn-secondary btn-sm" id="acf-m-gen-img">🖼️ Bild erstellen <span class="text-xs text-muted">(1 Credit)</span></button>
                        <button class="btn btn-secondary btn-sm" id="acf-m-gen-video">🎬 Video erstellen <span class="text-xs text-muted">(3 Credits)</span></button>
                    </div>
                    <div id="acf-m-gen-status" class="text-sm mt-2" style="display:none;"></div>
                </div>

                <div class="flex justify-end gap-2 mt-4"><button class="btn btn-ghost acf-close">Abbrechen</button><button class="btn btn-primary" id="acf-m-save">💾 Speichern</button></div>
            </div></div>`;
        document.body.appendChild(ov);
        if (ex?.platform) document.getElementById('acf-m-platform').value = ex.platform;
        if (ex?.status) document.getElementById('acf-m-status').value = ex.status;
        if (presetDate) document.getElementById('acf-m-status').value = 'scheduled';

        let mediaUrls = ex?.media_urls||[];

        async function genMedia(type) {
            const title = document.getElementById('acf-m-title').value;
            if (!title) { Toast.error('Titel eingeben'); return; }
            const btn = type==='image'?document.getElementById('acf-m-gen-img'):document.getElementById('acf-m-gen-video');
            const status = document.getElementById('acf-m-gen-status');
            btn.disabled=true; btn.innerHTML=`<span class="spinner-sm"></span> Wird erstellt...`;
            status.style.display='block'; status.innerHTML='⏳ KI generiert Bild + Text-Overlay...';

            const payload = {
                media_type: type,
                format: document.getElementById('acf-m-format').value,
                title, headline: document.getElementById('acf-m-headline').value,
                subline: document.getElementById('acf-m-subline').value,
                text_position: document.getElementById('acf-m-textpos').value,
                content_id: contentId?parseInt(contentId):0,
                duration: type==='video'?5:0,
            };
            const res = await API.post('/content-calendar/generate-media', payload);
            btn.disabled=false;
            btn.innerHTML = type==='image'?'🖼️ Bild erstellen <span class="text-xs text-muted">(1 Credit)</span>':'🎬 Video erstellen <span class="text-xs text-muted">(3 Credits)</span>';

            if (res?.url) {
                mediaUrls.push(res.url);
                if (res.thumbnail_url) mediaUrls.push(res.thumbnail_url);
                const preview = res.media_type==='video'
                    ? `<video src="${H.esc(res.url)}" style="width:120px;height:auto;border-radius:8px;" controls muted></video>`
                    : `<img src="${H.esc(res.url)}" style="width:120px;height:auto;border-radius:8px;">`;
                document.getElementById('acf-m-media').insertAdjacentHTML('beforeend', preview);
                status.innerHTML=`✅ ${res.media_type==='video'?'Video':'Bild'} erstellt! (${res.credits_used} Credit${res.credits_used>1?'s':''}) — ${res.width}×${res.height}`;
                Toast.success(`${res.media_type==='video'?'Video':'Bild'} erstellt!`);
            } else { status.innerHTML='❌ Fehler bei der Generierung'; }
        }

        document.getElementById('acf-m-gen-img').addEventListener('click', ()=>genMedia('image'));
        document.getElementById('acf-m-gen-video').addEventListener('click', ()=>genMedia('video'));

        document.getElementById('acf-m-ai-caption').addEventListener('click', async ()=>{const b=document.getElementById('acf-m-ai-caption');const t=document.getElementById('acf-m-title').value;if(!t){Toast.error('Titel');return;}b.disabled=true;b.innerHTML='<span class="spinner-sm"></span>';const r=await API.post('/content-calendar/ai-caption',{title:t,platform:document.getElementById('acf-m-platform').value,content_id:contentId?parseInt(contentId):0});b.disabled=false;b.innerHTML='🤖 Caption';if(r?.caption){document.getElementById('acf-m-caption').value=r.caption;Toast.success('Caption!');}});
        document.getElementById('acf-m-ai-hashtags').addEventListener('click', async ()=>{const b=document.getElementById('acf-m-ai-hashtags');const t=document.getElementById('acf-m-title').value;if(!t){Toast.error('Titel');return;}b.disabled=true;b.innerHTML='<span class="spinner-sm"></span>';const r=await API.post('/content-calendar/ai-hashtags',{title:t,platform:document.getElementById('acf-m-platform').value,content_id:contentId?parseInt(contentId):0});b.disabled=false;b.innerHTML='🏷️ Hashtags';if(r?.hashtags?.length){document.getElementById('acf-m-hashtags').value=r.hashtags.join(' ');Toast.success('Hashtags!');}});

        document.getElementById('acf-m-save').addEventListener('click', async ()=>{
            const hi=document.getElementById('acf-m-hashtags').value.trim();
            const ht=hi?hi.split(/\s+/).filter(h=>h.length>1).map(h=>h.startsWith('#')?h:'#'+h):[];
            const p={title:document.getElementById('acf-m-title').value,caption:document.getElementById('acf-m-caption').value,platform:document.getElementById('acf-m-platform').value,status:document.getElementById('acf-m-status').value,scheduled_at:document.getElementById('acf-m-scheduled').value||null,media_urls:mediaUrls,hashtags:ht};
            if(!p.title){Toast.error('Titel!');return;}
            const r=contentId?await API.patch(`/content-calendar/${contentId}`,p):await API.post('/content-calendar',p);
            if(r){Toast.success('Gespeichert!');ov.remove();loadContent();loadStats();if(viewMode==='calendar')ContentFlowCalendar.render(document.getElementById('acf-calendar'),(id)=>openEditor(id),(d)=>openEditor(null,d));}
        });

        const close=()=>ov.remove();
        ov.querySelectorAll('.acf-close').forEach(b=>b.addEventListener('click',close));
        ov.addEventListener('click',(e)=>{if(e.target===ov)close();});
    }

    async function delContent(id){if(!confirm('Loeschen?'))return;const r=await API.del(`/content-calendar/${id}`);if(r){Toast.success('Geloescht!');loadContent();loadStats();}}
    function statusColor(s){return{idea:'var(--text-muted)',draft:'var(--info)',scheduled:'var(--warning)',published:'var(--success)'}[s]||'var(--border)';}
    function statusBadge(s){return{idea:'badge-neutral',draft:'badge-info',scheduled:'badge-warning',published:'badge-success'}[s]||'badge-neutral';}
    function statusLabel(s){return{idea:'💡 Idee',draft:'📝 Entwurf',scheduled:'📅 Geplant',published:'✅ Live'}[s]||s;}
};
if(typeof Router!=='undefined')Router.add('/admin/content',window.PageAdminContentFlow,{auth:true,admin:true});
