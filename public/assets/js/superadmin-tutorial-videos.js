/**
 * superadmin-tutorial-videos.js — v2.0
 * SuperAdmin kann pro Admin-Seite ein Tutorial-Video (Vimeo/Bunny) hinterlegen.
 * Admins sehen es als ausklappbares Banner oben auf der jeweiligen Seite.
 * Members sehen es NIE.
 * v1.1: Banner standardmäßig zugeklappt mit Erklärvideo-Hinweis
 * v1.2: Echtes Lazy Loading — iframe wird erst beim Öffnen injiziert.
 * v1.3: Mobile-Optimierung der Video-Karte.
 * v2.0: welcome_member (Member-Begrüßung) ist jetzt TENANT-SPEZIFISCH. Pro
 *       Community ein eigenes Begrüßungsvideo. Neues Community-Dropdown im
 *       Modal (nur bei page_key='welcome_member' sichtbar). welcome_member-
 *       Videos werden als eigener Block je Community gelistet. saveVideo/
 *       deleteVideo übergeben tenant_id. Alle anderen Videos unverändert.
 */

const TV_WELCOME_MEMBER_KEY = 'welcome_member';

// ── SuperAdmin: Tutorial-Videos Verwaltungs-Seite ───────────────────────────
async function PageSuperAdminTutorialVideos(_, el) {
    Layout.setTitle('Tutorial Videos');
    el.innerHTML = `
        <style>
            .tv-vid-body{display:flex;flex-wrap:wrap;gap:14px;align-items:flex-start;}
            .tv-vid-thumb{width:120px;height:68px;flex-shrink:0;border-radius:8px;overflow:hidden;background:#111;display:flex;align-items:center;justify-content:center;}
            .tv-vid-info{flex:1;min-width:0;}
            .tv-vid-actions{display:flex;gap:8px;flex-shrink:0;}
            @media (max-width:640px){
                .tv-vid-thumb{width:96px;height:54px;}
                .tv-vid-actions{width:100%;justify-content:flex-end;border-top:1px solid var(--border,#E5E7EB);padding-top:12px;}
                .tv-add-row{flex-direction:column;align-items:stretch;gap:12px;}
                .tv-add-row .btn{width:100%;}
            }
        </style>
        <div class="flex justify-between items-center mb-6 tv-add-row">
            <div>
                <h1 class="page-title" style="margin:0">Tutorial Videos</h1>
                <p class="text-sm text-muted mt-1">Füge lehrreiche Videos zu Admin-Seiten hinzu — nur sichtbar für Admins, nicht für deren Kunden. Member-Begrüßung kann je Community gesetzt werden.</p>
            </div>
            <button class="btn btn-primary" id="tv-add-btn">
                ${icon('plus')} Video hinzufügen
            </button>
        </div>

        <!-- Modal -->
        <div class="modal-backdrop hidden" id="tv-modal">
            <div class="modal-content" style="max-width:580px;">
                <div class="modal-header">
                    <h3 id="tv-modal-title">Tutorial-Video einfügen</h3>
                    <button class="btn btn-ghost btn-sm" id="tv-modal-close">${icon('close')}</button>
                </div>
                <div class="modal-body" style="display:flex;flex-direction:column;gap:16px;">
                    <div class="form-group">
                        <label class="form-label">Admin-Seite <span style="color:#EF4444;">*</span></label>
                        <select class="form-input" id="tv-page-key">
                            <option value="">Seite auswählen...</option>
                        </select>
                    </div>
                    <div class="form-group" id="tv-tenant-group" style="display:none;">
                        <label class="form-label">Community <span style="color:#EF4444;">*</span></label>
                        <select class="form-input" id="tv-tenant-id">
                            <option value="">Community auswählen...</option>
                        </select>
                        <div class="text-sm text-muted mt-1">Dieses Begrüßungsvideo sehen nur Mitglieder dieser Community — einmalig beim ersten Login.</div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Video-Titel (optional)</label>
                        <input class="form-input" type="text" id="tv-title" placeholder="z.B. So nutzt du die Mitglieder-Verwaltung">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Kurzbeschreibung (optional)</label>
                        <textarea class="form-input" id="tv-description" rows="2" placeholder="Was wird in diesem Video erklärt?"></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Video-Plattform <span style="color:#EF4444;">*</span></label>
                        <div class="flex gap-3">
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding:10px 16px;border:2px solid var(--border,#E5E7EB);border-radius:8px;flex:1;transition:all 0.15s;" id="tv-type-vimeo-label">
                                <input type="radio" name="tv-type" value="vimeo" id="tv-type-vimeo" checked style="accent-color:#1E40AF;">
                                <span style="font-weight:600;">🎬 Vimeo</span>
                            </label>
                            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding:10px 16px;border:2px solid var(--border,#E5E7EB);border-radius:8px;flex:1;transition:all 0.15s;" id="tv-type-bunny-label">
                                <input type="radio" name="tv-type" value="bunny" id="tv-type-bunny" style="accent-color:#1E40AF;">
                                <span style="font-weight:600;">🐰 Bunny.net</span>
                            </label>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Video-URL <span style="color:#EF4444;">*</span></label>
                        <input class="form-input" type="url" id="tv-url" placeholder="https://vimeo.com/123456789 oder https://iframe.mediadelivery.net/embed/...">
                        <div class="text-sm text-muted mt-1" id="tv-url-hint">
                            Vimeo: <code>https://vimeo.com/VIDEO_ID</code> | Bunny: <code>https://iframe.mediadelivery.net/embed/LIB_ID/VIDEO_GUID</code>
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <input type="checkbox" id="tv-active" checked style="width:18px;height:18px;accent-color:#1E40AF;">
                        <label for="tv-active" style="cursor:pointer;font-size:14px;">Video sofort aktivieren</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" id="tv-modal-cancel">Abbrechen</button>
                    <button class="btn btn-primary" id="tv-modal-save">${icon('video')} Speichern</button>
                </div>
            </div>
        </div>

        <!-- Liste -->
        <div id="tv-list"><div class="skeleton" style="height:300px;border-radius:12px;"></div></div>
    `;

    let allPages = [];
    let welcomeMemberBlock = null;   // { page_key, page_label, videos:[{tenant_id,...}] }
    let communities = null;          // lazy: [{tenant_id,name,subdomain}]

    async function loadCommunities() {
        if (communities) return communities;
        const data = await API.get('/superadmin/tutorial-videos/communities');
        communities = data?.communities || [];
        return communities;
    }

    function communityName(tenantId) {
        const c = (communities || []).find(x => x.tenant_id === tenantId);
        return c ? c.name : ('Community #' + tenantId);
    }

    async function loadVideos() {
        const data = await API.get('/superadmin/tutorial-videos');
        if (!data?.pages) return;
        allPages = data.pages;
        welcomeMemberBlock = data.welcome_member || null;

        // page_key-Dropdown: normale Pages + welcome_member separat oben
        const sel = document.getElementById('tv-page-key');
        if (sel) {
            let opts = '<option value="">Seite auswählen...</option>';
            if (welcomeMemberBlock) {
                opts += `<option value="${TV_WELCOME_MEMBER_KEY}">${H.esc(welcomeMemberBlock.page_label)}</option>`;
            }
            opts += allPages.map(p =>
                `<option value="${H.esc(p.page_key)}">${H.esc(p.page_label)} — ${H.esc(p.page_key)}</option>`
            ).join('');
            sel.innerHTML = opts;
        }

        const withVideos = allPages.filter(p => p.has_video);
        const withoutVideos = allPages.filter(p => !p.has_video);
        const wmVideos = welcomeMemberBlock?.videos || [];
        const list = document.getElementById('tv-list');

        list.innerHTML = `
            ${wmVideos.length > 0 ? `
            <div class="mb-4">
                <h3 class="font-semibold mb-3" style="font-size:14px;color:var(--text-muted,#6B7280);text-transform:uppercase;letter-spacing:0.05em;">
                    🎬 Member-Begrüßung je Community (${wmVideos.length})
                </h3>
                <div style="display:flex;flex-direction:column;gap:12px;">
                    ${wmVideos.map(v => renderWelcomeMemberCard(v)).join('')}
                </div>
            </div>` : ''}

            ${withVideos.length > 0 ? `
            <div class="mb-4">
                <h3 class="font-semibold mb-3" style="font-size:14px;color:var(--text-muted,#6B7280);text-transform:uppercase;letter-spacing:0.05em;">
                    ✅ Mit Video (${withVideos.length})
                </h3>
                <div style="display:flex;flex-direction:column;gap:12px;">
                    ${withVideos.map(p => renderVideoCard(p)).join('')}
                </div>
            </div>` : ''}

            <div>
                <h3 class="font-semibold mb-3" style="font-size:14px;color:var(--text-muted,#6B7280);text-transform:uppercase;letter-spacing:0.05em;">
                    ⬜ Ohne Video (${withoutVideos.length})
                </h3>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:10px;">
                    ${withoutVideos.map(p => `
                        <div class="card" style="padding:14px 16px;display:flex;align-items:center;justify-content:space-between;gap:8px;">
                            <div style="min-width:0;">
                                <div class="font-semibold text-sm">${H.esc(p.page_label)}</div>
                                <div class="text-sm" style="color:var(--text-muted,#6B7280);font-size:12px;">${H.esc(p.page_key)}</div>
                            </div>
                            <button class="btn btn-secondary btn-sm tv-quick-add" data-key="${H.esc(p.page_key)}" style="flex-shrink:0;">${icon('plus')}</button>
                        </div>
                    `).join('')}
                </div>
            </div>
        `;

        list.querySelectorAll('.tv-delete').forEach(btn => {
            btn.addEventListener('click', () => deleteVideo(btn.dataset.key, btn.dataset.label, btn.dataset.tenant));
        });
        list.querySelectorAll('.tv-toggle').forEach(btn => {
            btn.addEventListener('click', () => toggleVideo(parseInt(btn.dataset.id)));
        });
        list.querySelectorAll('.tv-edit').forEach(btn => {
            btn.addEventListener('click', () => openModal(btn.dataset.key, btn.dataset.tenant));
        });
        list.querySelectorAll('.tv-quick-add').forEach(btn => {
            btn.addEventListener('click', () => openModal(btn.dataset.key));
        });
    }

    function renderVideoCard(p) {
        return renderCardInner(p.page_label, p.page_key, p.video, null);
    }

    function renderWelcomeMemberCard(v) {
        const label = '🎬 ' + communityName(v.tenant_id);
        return renderCardInner(label, TV_WELCOME_MEMBER_KEY, v, v.tenant_id);
    }

    function renderCardInner(label, pageKey, v, tenantId) {
        const typeBadge = v.video_type === 'vimeo'
            ? '<span class="badge" style="background:#1AB7EA;color:#fff;font-size:11px;">🎬 Vimeo</span>'
            : '<span class="badge" style="background:#FF6B35;color:#fff;font-size:11px;">🐰 Bunny</span>';
        const activeBadge = v.is_active
            ? '<span class="badge badge-success" style="font-size:11px;">Aktiv</span>'
            : '<span class="badge badge-neutral" style="font-size:11px;">Inaktiv</span>';
        const tenantAttr = tenantId != null ? ` data-tenant="${tenantId}"` : '';

        return `
        <div class="card" style="border-left:4px solid ${v.is_active ? '#10B981' : '#D1D5DB'};">
            <div class="card-body tv-vid-body">
                <div class="tv-vid-thumb">${getThumbnail(v)}</div>
                <div class="tv-vid-info">
                    <div class="flex items-center gap-2 flex-wrap mb-1">
                        <span class="font-semibold">${H.esc(label)}</span>
                        ${typeBadge} ${activeBadge}
                    </div>
                    <div class="text-sm text-muted mb-1" style="font-size:12px;word-break:break-all;">${H.esc(pageKey)}</div>
                    ${v.title ? `<div class="text-sm font-semibold mb-1">${H.esc(v.title)}</div>` : ''}
                    ${v.description ? `<div class="text-sm text-muted truncate">${H.esc(v.description)}</div>` : ''}
                    <div class="text-sm text-muted mt-1" style="font-size:11px;">Video-ID: ${H.esc(v.video_id)}</div>
                </div>
                <div class="tv-vid-actions">
                    <button class="btn btn-secondary btn-sm tv-toggle" data-id="${v.id}" title="${v.is_active ? 'Deaktivieren' : 'Aktivieren'}">
                        ${v.is_active ? icon('eyeOff') : icon('eye')}
                    </button>
                    <button class="btn btn-secondary btn-sm tv-edit" data-key="${H.esc(pageKey)}"${tenantAttr} title="Bearbeiten">
                        ${icon('settings')}
                    </button>
                    <button class="btn btn-danger btn-sm tv-delete" data-key="${H.esc(pageKey)}" data-label="${H.esc(label)}"${tenantAttr} title="Löschen">
                        ${icon('close')}
                    </button>
                </div>
            </div>
        </div>`;
    }

    function getThumbnail(v) {
        if (v.video_type === 'vimeo') {
            return `<img src="https://vumbnail.com/${v.video_id}.jpg" alt="" style="width:100%;height:100%;object-fit:cover;" onerror="this.style.display='none';this.parentNode.innerHTML='<span style=color:#fff;font-size:20px>▶</span>'">`;
        }
        return `<div style="color:#fff;font-size:24px;text-align:center;">▶</div>`;
    }

    // tenant-Dropdown sichtbarkeit + Befüllung steuern
    async function syncTenantGroup(pageKey, selectedTenantId) {
        const group = document.getElementById('tv-tenant-group');
        const tsel  = document.getElementById('tv-tenant-id');
        if (pageKey !== TV_WELCOME_MEMBER_KEY) {
            group.style.display = 'none';
            return;
        }
        group.style.display = 'block';
        const list = await loadCommunities();
        tsel.innerHTML = '<option value="">Community auswählen...</option>' +
            list.map(c => `<option value="${c.tenant_id}">${H.esc(c.name)} (${H.esc(c.subdomain)})</option>`).join('');
        if (selectedTenantId != null && selectedTenantId !== '') {
            tsel.value = String(selectedTenantId);
        }
    }

    async function openModal(prefillPageKey = '', prefillTenantId = null) {
        const modal = document.getElementById('tv-modal');
        const sel = document.getElementById('tv-page-key');
        document.getElementById('tv-title').value = '';
        document.getElementById('tv-description').value = '';
        document.getElementById('tv-url').value = '';
        document.getElementById('tv-active').checked = true;
        document.getElementById('tv-type-vimeo').checked = true;

        let existingVideo = null;

        if (prefillPageKey) {
            sel.value = prefillPageKey;

            if (prefillPageKey === TV_WELCOME_MEMBER_KEY) {
                const tid = prefillTenantId != null ? parseInt(prefillTenantId) : null;
                if (tid != null) {
                    existingVideo = (welcomeMemberBlock?.videos || []).find(v => v.tenant_id === tid) || null;
                }
                await syncTenantGroup(TV_WELCOME_MEMBER_KEY, tid);
            } else {
                await syncTenantGroup(prefillPageKey, null);
                const page = allPages.find(p => p.page_key === prefillPageKey);
                if (page?.has_video) existingVideo = page.video;
            }
        } else {
            await syncTenantGroup('', null);
        }

        if (existingVideo) {
            const v = existingVideo;
            document.getElementById('tv-title').value = v.title || '';
            document.getElementById('tv-description').value = v.description || '';
            document.getElementById('tv-url').value = v.video_url || '';
            document.getElementById('tv-active').checked = v.is_active;
            if (v.video_type === 'bunny') document.getElementById('tv-type-bunny').checked = true;
            document.getElementById('tv-modal-title').textContent = 'Tutorial-Video bearbeiten';
        } else {
            document.getElementById('tv-modal-title').textContent = 'Tutorial-Video hinzufügen';
        }

        modal.classList.remove('hidden');
    }

    function closeModal() {
        document.getElementById('tv-modal').classList.add('hidden');
    }

    async function saveVideo() {
        const pageKey = document.getElementById('tv-page-key').value;
        const videoType = document.querySelector('input[name="tv-type"]:checked')?.value || 'vimeo';
        const videoUrl = document.getElementById('tv-url').value.trim();
        const title = document.getElementById('tv-title').value.trim();
        const description = document.getElementById('tv-description').value.trim();
        const isActive = document.getElementById('tv-active').checked;

        if (!pageKey) { Toast.error('Bitte eine Seite auswählen'); return; }
        if (!videoUrl) { Toast.error('Bitte eine Video-URL eingeben'); return; }

        const payload = {
            page_key: pageKey, video_type: videoType,
            video_url: videoUrl, title, description, is_active: isActive,
        };

        if (pageKey === TV_WELCOME_MEMBER_KEY) {
            const tid = document.getElementById('tv-tenant-id').value;
            if (!tid) { Toast.error('Bitte eine Community auswählen'); return; }
            payload.tenant_id = parseInt(tid);
        }

        const btn = document.getElementById('tv-modal-save');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';

        const res = await API.post('/superadmin/tutorial-videos', payload);

        btn.disabled = false;
        btn.innerHTML = `${icon('video')} Speichern`;

        if (res) {
            Toast.success('Tutorial-Video gespeichert!');
            closeModal();
            loadVideos();
        }
    }

    async function deleteVideo(pageKey, label, tenantId) {
        if (!confirm(`Tutorial-Video für "${label}" wirklich löschen?`)) return;
        let url = `/superadmin/tutorial-videos/${encodeURIComponent(pageKey)}`;
        if (pageKey === TV_WELCOME_MEMBER_KEY && tenantId != null && tenantId !== '') {
            url += `?tenant_id=${encodeURIComponent(tenantId)}`;
        }
        const res = await API.del(url);
        if (res) { Toast.success('Video gelöscht'); loadVideos(); }
    }

    async function toggleVideo(id) {
        const res = await API.patch(`/superadmin/tutorial-videos/${id}/toggle`);
        if (res) loadVideos();
    }

    document.getElementById('tv-add-btn').addEventListener('click', () => openModal());
    document.getElementById('tv-modal-close').addEventListener('click', closeModal);
    document.getElementById('tv-modal-cancel').addEventListener('click', closeModal);
    document.getElementById('tv-modal-save').addEventListener('click', saveVideo);
    document.getElementById('tv-modal').addEventListener('click', (e) => {
        if (e.target === document.getElementById('tv-modal')) closeModal();
    });

    // page_key-Wechsel im Modal -> tenant-Dropdown sichtbar/verbergen
    document.getElementById('tv-page-key').addEventListener('change', (e) => {
        syncTenantGroup(e.target.value, null);
    });

    document.querySelectorAll('input[name="tv-type"]').forEach(radio => {
        radio.addEventListener('change', () => {
            document.getElementById('tv-type-vimeo-label').style.borderColor =
                document.getElementById('tv-type-vimeo').checked ? '#1E40AF' : 'var(--border,#E5E7EB)';
            document.getElementById('tv-type-bunny-label').style.borderColor =
                document.getElementById('tv-type-bunny').checked ? '#1E40AF' : 'var(--border,#E5E7EB)';
        });
    });

    loadVideos();
}

// ── Admin-Seiten: Tutorial-Video-Banner ──────────────────────────────────────
async function initAdminTutorialBanner(container) {
    const role = State.user?.role;
    if (!role || !['admin', 'superadmin'].includes(role)) return;

    const pageKey = location.pathname;
    const data = await API.get(`/tutorial-videos/page?page=${encodeURIComponent(pageKey)}`);
    if (!data?.video) return;

    const v = data.video;
    const embedUrl = buildEmbedUrl(v);
    if (!embedUrl) return;

    const storageKey = `tv_open_${pageKey.replace(/\//g, '_')}`;
    const isOpen = localStorage.getItem(storageKey) === '1';

    const banner = document.createElement('div');
    banner.id = 'tutorial-video-banner';
    banner.style.cssText = `
        background: linear-gradient(135deg, #1E3A8A 0%, #1E40AF 100%);
        border-radius: 12px;
        margin-bottom: 20px;
        overflow: hidden;
        box-shadow: 0 4px 20px rgba(30,64,175,0.2);
    `;

    const videoTitle = v.title ? H.esc(v.title) : 'Erklärvideo ansehen';
    const videoDesc  = v.description ? H.esc(v.description) : 'Hier findest du eine Schritt-für-Schritt-Erklärung zu dieser Seite.';

    banner.innerHTML = `
        <div class="tv-banner-header" style="
            display:flex;align-items:center;justify-content:space-between;
            padding:13px 16px;cursor:pointer;user-select:none;gap:10px;flex-wrap:wrap;
        ">
            <div style="display:flex;align-items:center;gap:12px;min-width:0;flex:1;">
                <div style="
                    width:36px;height:36px;border-radius:50%;
                    background:rgba(255,255,255,0.2);
                    display:flex;align-items:center;justify-content:center;
                    flex-shrink:0;
                ">
                    <span style="font-size:16px;line-height:1;" id="tv-play-icon">${isOpen ? '⏸' : '▶'}</span>
                </div>
                <div style="min-width:0;">
                    <div style="font-weight:700;color:#fff;font-size:14px;line-height:1.3;">
                        ${videoTitle}
                    </div>
                    <div style="color:rgba(255,255,255,0.65);font-size:12px;margin-top:2px;">
                        ${videoDesc}
                    </div>
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:8px;flex-shrink:0;">
                <span style="
                    background:rgba(255,255,255,0.15);color:rgba(255,255,255,0.9);
                    font-size:11px;padding:3px 10px;border-radius:20px;font-weight:600;
                    white-space:nowrap;
                ">🔒 Nur für Admins</span>
                <span style="
                    color:#fff;font-size:13px;font-weight:600;
                    background:rgba(255,255,255,0.12);
                    padding:5px 12px;border-radius:8px;
                    transition:background 0.15s;
                    white-space:nowrap;
                " id="tv-toggle-btn">
                    ${isOpen ? '▲ Schließen' : '▼ Erklärvideo ansehen'}
                </span>
            </div>
        </div>
        <div id="tv-banner-video-wrap" style="
            height:${isOpen ? 'auto' : '0'};
            overflow:hidden;
            transition:height 0.35s cubic-bezier(0.4,0,0.2,1);
        ">
            <div style="padding:0 16px 16px;" id="tv-banner-iframe-host"></div>
        </div>
    `;

    container.insertBefore(banner, container.firstChild);

    const buildIframeHTML = () => `
        <div style="position:relative;padding-bottom:56.25%;height:0;border-radius:8px;overflow:hidden;background:#000;">
            <iframe
                src="${embedUrl}"
                style="position:absolute;top:0;left:0;width:100%;height:100%;border:none;"
                allow="autoplay; fullscreen; picture-in-picture"
                allowfullscreen
                loading="lazy"
            ></iframe>
        </div>
    `;

    let iframeInjected = false;
    const host = banner.querySelector('#tv-banner-iframe-host');

    if (isOpen) {
        host.innerHTML = buildIframeHTML();
        iframeInjected = true;
    }

    banner.querySelector('.tv-banner-header').addEventListener('click', () => {
        const wrap    = document.getElementById('tv-banner-video-wrap');
        const btn     = document.getElementById('tv-toggle-btn');
        const playIco = document.getElementById('tv-play-icon');
        const open    = wrap.style.height === '0px' || wrap.style.height === '0' || wrap.style.height === '';

        if (open) {
            if (!iframeInjected) {
                host.innerHTML = buildIframeHTML();
                iframeInjected = true;
            }
            wrap.style.height = wrap.scrollHeight + 'px';
            setTimeout(() => { wrap.style.height = 'auto'; }, 360);
            btn.textContent     = '▲ Schließen';
            playIco.textContent = '⏸';
            localStorage.setItem(storageKey, '1');
        } else {
            wrap.style.height = wrap.scrollHeight + 'px';
            requestAnimationFrame(() => { wrap.style.height = '0'; });
            btn.textContent     = '▼ Erklärvideo ansehen';
            playIco.textContent = '▶';
            localStorage.removeItem(storageKey);
        }
    });
}

function buildEmbedUrl(v) {
    if (v.video_type === 'vimeo') {
        return `https://player.vimeo.com/video/${v.video_id}?autoplay=0&title=0&byline=0&portrait=0&dnt=1`;
    } else if (v.video_type === 'bunny') {
        const parts = v.video_id.split('/');
        if (parts.length >= 2) {
            return `https://iframe.mediadelivery.net/embed/${parts[0]}/${parts[1]}?autoplay=false&preload=false`;
        }
    }
    return null;
}

// Route registrieren
Router.add('/superadmin/tutorial-videos', PageSuperAdminTutorialVideos, { auth: true, superadmin: true });
