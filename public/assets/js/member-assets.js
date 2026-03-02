/**
 * glulando SPA — Member Asset-Delivery-Center (Mediathek)
 * 02.03.2026: Meine Assets — Übersicht + Detail + Download
 */

// ═══════════════════════════════════════════════════
// HELPER: Plattform-Icons + Labels
// ═══════════════════════════════════════════════════
const ASSET_PLATFORMS = {
    pinterest:  { icon: '📌', label: 'Pinterest',  color: '#E60023' },
    youtube:    { icon: '📺', label: 'YouTube',    color: '#FF0000' },
    instagram:  { icon: '📷', label: 'Instagram',  color: '#E4405F' },
    tiktok:     { icon: '🎵', label: 'TikTok',     color: '#000000' },
    etsy:       { icon: '🛍️', label: 'Etsy',       color: '#F56400' },
    facebook:   { icon: '📘', label: 'Facebook',   color: '#1877F2' },
    linkedin:   { icon: '💼', label: 'LinkedIn',   color: '#0A66C2' },
    kdp:        { icon: '📚', label: 'Amazon KDP', color: '#FF9900' },
    email:      { icon: '📧', label: 'Email',      color: '#6366F1' },
    general:    { icon: '📦', label: 'Allgemein',  color: '#6B7280' }
};

const ASSET_TYPE_LABELS = {
    social_media_pack: 'Social Media Paket',
    youtube_pack:      'YouTube Paket',
    course_pack:       'Kurs-Paket',
    ebook_pack:        'E-Book Paket',
    etsy_pack:         'Etsy Paket',
    email_pack:        'Email-Sequenz',
    branding_pack:     'Branding Paket',
    custom_pack:       'Asset-Paket'
};

const FILE_TYPE_ICONS = {
    image:    '🖼️',
    video:    '🎬',
    audio:    '🎵',
    document: '📄',
    text:     '📝',
    archive:  '📦'
};

function formatBytes(bytes) {
    if (!bytes || bytes === 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
}

// ═══════════════════════════════════════════════════
// #29 MEINE ASSETS — Übersicht (/assets)
// ═══════════════════════════════════════════════════
async function PageAssets(_, el) {
    Layout.setTitle('Meine Assets');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title">📦 Meine Assets</h1>
        <div id="asset-storage" class="text-sm text-muted"></div>
    </div>
    <div class="flex gap-2 mb-4 flex-wrap" id="asset-filters">
        <select class="form-select form-select-sm" id="filter-platform" style="width:auto;">
            <option value="">Alle Plattformen</option>
            <option value="pinterest">📌 Pinterest</option>
            <option value="youtube">📺 YouTube</option>
            <option value="instagram">📷 Instagram</option>
            <option value="tiktok">🎵 TikTok</option>
            <option value="etsy">🛍️ Etsy</option>
            <option value="facebook">📘 Facebook</option>
            <option value="email">📧 Email</option>
        </select>
        <select class="form-select form-select-sm" id="filter-status" style="width:auto;">
            <option value="">Alle Status</option>
            <option value="completed">✅ Fertig</option>
            <option value="generating">🔄 In Bearbeitung</option>
            <option value="failed">❌ Fehlgeschlagen</option>
        </select>
    </div>
    <div id="assets-list"><div class="skeleton" style="height:400px"></div></div>
    <div id="assets-pagination" class="mt-4"></div>`;

    let currentPage = 1;

    async function loadAssets(page) {
        currentPage = page || 1;
        const platform = document.getElementById('filter-platform')?.value || '';
        const status = document.getElementById('filter-status')?.value || '';

        let url = `/assets?page=${currentPage}&limit=12`;
        if (platform) url += `&platform=${platform}`;
        if (status) url += `&status=${status}`;

        const data = await API.get(url);
        const list = document.getElementById('assets-list');

        if (!data || !data.packages?.length) {
            list.innerHTML = `
            <div class="empty-state">
                <div class="icon">📦</div>
                <h3>Noch keine Assets</h3>
                <p class="text-muted">Wenn der KI-Agent Bilder, Videos oder andere Dateien fuer dich erstellt, findest du sie hier.</p>
                <a href="/chat" data-link class="btn btn-primary mt-4">💬 KI-Agent oeffnen</a>
            </div>`;
            document.getElementById('assets-pagination').innerHTML = '';
            return;
        }

        list.innerHTML = data.packages.map(pkg => {
            const plt = ASSET_PLATFORMS[pkg.platform] || ASSET_PLATFORMS.general;
            const statusBadge = pkg.status === 'completed'
                ? '<span class="badge badge-success">✅ Fertig</span>'
                : pkg.status === 'generating'
                    ? '<span class="badge badge-info">🔄 Wird erstellt</span>'
                    : pkg.status === 'partial'
                        ? '<span class="badge badge-warning">⏳ Teilweise</span>'
                        : '<span class="badge badge-danger">❌ Fehler</span>';

            const progress = pkg.status === 'generating' && pkg.total_assets > 0
                ? `<div style="margin-top:8px;">
                    <div class="text-sm text-muted mb-1">Fortschritt: ${pkg.completed_assets}/${pkg.total_assets}</div>
                    <div style="background:var(--border);height:6px;border-radius:3px;overflow:hidden;">
                        <div style="background:var(--primary);height:100%;width:${Math.round(pkg.completed_assets / pkg.total_assets * 100)}%;border-radius:3px;transition:width 0.3s;"></div>
                    </div>
                   </div>`
                : '';

            return `
            <div class="card mb-3" style="cursor:pointer;transition:transform 0.1s;" 
                 onclick="Router.navigate('/assets/${pkg.id}')"
                 onmouseenter="this.style.transform='translateY(-2px)'"
                 onmouseleave="this.style.transform='none'">
                <div class="card-body">
                    <div class="flex justify-between items-start">
                        <div class="flex items-start gap-3" style="flex:1;min-width:0;">
                            <div style="font-size:32px;flex-shrink:0;">${plt.icon}</div>
                            <div style="min-width:0;">
                                <h3 style="margin:0 0 4px 0;font-size:16px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${H.esc(pkg.title)}</h3>
                                <div class="flex gap-2 flex-wrap items-center">
                                    <span class="text-sm text-muted">${H.ago(pkg.created_at)}</span>
                                    <span class="text-sm text-muted">·</span>
                                    <span class="text-sm text-muted">${pkg.asset_count || pkg.total_assets || 0} Assets</span>
                                    ${pkg.credits_used ? `<span class="text-sm text-muted">· ${pkg.credits_used} Credits</span>` : ''}
                                </div>
                                ${progress}
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            ${statusBadge}
                            ${pkg.status === 'completed' && pkg.zip_url ? `
                            <a href="#" class="btn btn-primary btn-sm" onclick="event.stopPropagation(); downloadZip(${pkg.id})" title="ZIP Download">⬇️</a>` : ''}
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');

        // Pagination
        const pag = data.pagination;
        if (pag && pag.pages > 1) {
            let pagHtml = '<div class="flex justify-center gap-2">';
            for (let i = 1; i <= pag.pages; i++) {
                pagHtml += `<button class="btn btn-sm ${i === pag.page ? 'btn-primary' : 'btn-secondary'}" onclick="window.__loadAssets(${i})">${i}</button>`;
            }
            pagHtml += '</div>';
            document.getElementById('assets-pagination').innerHTML = pagHtml;
        } else {
            document.getElementById('assets-pagination').innerHTML = '';
        }
    }

    // Storage stats
    const stats = await API.get('/assets/stats');
    if (stats?.packages) {
        const storageEl = document.getElementById('asset-storage');
        const usedMB = Math.round((stats.items?.total_file_size || 0) / 1024 / 1024);
        const limitMB = Math.round((stats.storage_limit_bytes || 5368709120) / 1024 / 1024);
        storageEl.innerHTML = `💾 ${usedMB} MB / ${limitMB} MB · ${stats.packages.total_packages || 0} Pakete`;
    }

    window.__loadAssets = loadAssets;

    document.getElementById('filter-platform')?.addEventListener('change', () => loadAssets(1));
    document.getElementById('filter-status')?.addEventListener('change', () => loadAssets(1));

    await loadAssets(1);
}

// ZIP Download helper
async function downloadZip(packageId) {
    const data = await API.get(`/assets/${packageId}/download`);
    if (data?.download_url) {
        window.open(data.download_url, '_blank');
    } else {
        Toast.error('Download nicht verfuegbar');
    }
}
window.downloadZip = downloadZip;

// ═══════════════════════════════════════════════════
// #30 ASSET-PAKET DETAIL (/assets/:id)
// ═══════════════════════════════════════════════════
async function PageAssetDetail({ id }, el) {
    Layout.setTitle('Asset-Paket');
    el.innerHTML = '<div id="asset-detail"><div class="skeleton" style="height:500px"></div></div>';

    const data = await API.get(`/assets/${id}`);
    const area = document.getElementById('asset-detail');

    if (!data || !data.package) {
        area.innerHTML = `
        <div class="empty-state">
            <div class="icon">📦</div>
            <h3>Paket nicht gefunden</h3>
            <a href="/assets" data-link class="btn btn-secondary mt-4">Zurueck zu Meine Assets</a>
        </div>`;
        return;
    }

    const pkg = data.package;
    const items = pkg.items || [];
    const instructions = pkg.instructions || [];
    const plt = ASSET_PLATFORMS[pkg.platform] || ASSET_PLATFORMS.general;
    const images = items.filter(i => i.file_type === 'image');
    const videos = items.filter(i => i.file_type === 'video');
    const docs = items.filter(i => i.file_type === 'document' || i.file_type === 'text');
    const audio = items.filter(i => i.file_type === 'audio');

    area.innerHTML = `
    <div class="flex items-center gap-3 mb-4">
        <a href="/assets" data-link class="btn btn-ghost btn-sm">← Zurueck</a>
        <div style="font-size:28px;">${plt.icon}</div>
        <div style="flex:1;">
            <h1 class="page-title" style="margin:0;">${H.esc(pkg.title)}</h1>
            <div class="text-sm text-muted">
                ${H.ago(pkg.created_at)} · ${items.length} Assets · ${pkg.credits_used || 0} Credits
                ${pkg.platform ? ` · ${plt.label}` : ''}
            </div>
        </div>
        <span class="badge badge-${pkg.status === 'completed' ? 'success' : 'info'}">${pkg.status === 'completed' ? '✅ Fertig' : '🔄 ' + pkg.status}</span>
    </div>

    ${pkg.description ? `<p class="text-muted mb-4">${H.esc(pkg.description)}</p>` : ''}

    ${pkg.status === 'completed' && pkg.zip_url ? `
    <div class="card mb-4" style="border:2px solid var(--primary);">
        <div class="card-body flex justify-between items-center">
            <div>
                <span class="font-semibold">⬇️ Komplett-Download</span>
                <span class="text-sm text-muted ml-2">(${formatBytes(pkg.zip_size_bytes)})</span>
            </div>
            <button class="btn btn-primary" onclick="downloadZip(${pkg.id})">ZIP herunterladen</button>
        </div>
    </div>` : ''}

    ${pkg.status === 'generating' ? `
    <div class="card mb-4" style="border:2px solid var(--info);">
        <div class="card-body">
            <div class="flex items-center gap-3 mb-2">
                <span class="spinner-sm"></span>
                <span class="font-semibold">Paket wird erstellt...</span>
            </div>
            <div style="background:var(--border);height:8px;border-radius:4px;overflow:hidden;">
                <div style="background:var(--primary);height:100%;width:${pkg.total_assets > 0 ? Math.round(pkg.completed_assets / pkg.total_assets * 100) : 0}%;border-radius:4px;"></div>
            </div>
            <div class="text-sm text-muted mt-1">${pkg.completed_assets}/${pkg.total_assets} Assets fertig</div>
        </div>
    </div>` : ''}

    ${images.length ? `
    <div class="card mb-4">
        <div class="card-header"><h3>🖼️ Bilder (${images.length})</h3></div>
        <div class="card-body">
            <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(160px, 1fr));gap:12px;">
                ${images.map(img => `
                <div style="border:1px solid var(--border);border-radius:8px;overflow:hidden;">
                    <div style="position:relative;padding-top:${img.height_px && img.width_px ? Math.round(img.height_px / img.width_px * 100) : 100}%;background:#f0f0f0;">
                        <img src="${H.esc(img.thumbnail_url || img.file_url)}" 
                             alt="${H.esc(img.title || img.file_name)}"
                             style="position:absolute;top:0;left:0;width:100%;height:100%;object-fit:cover;"
                             loading="lazy">
                    </div>
                    <div style="padding:8px;">
                        <div class="text-sm font-semibold" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${H.esc(img.title || img.file_name)}</div>
                        ${img.width_px ? `<div class="text-sm text-muted">${img.width_px}×${img.height_px}px</div>` : ''}
                        <a href="${H.esc(img.file_url)}" target="_blank" download class="btn btn-ghost btn-sm btn-block mt-1">⬇️ Download</a>
                    </div>
                </div>`).join('')}
            </div>
        </div>
    </div>` : ''}

    ${videos.length ? `
    <div class="card mb-4">
        <div class="card-header"><h3>🎬 Videos (${videos.length})</h3></div>
        <div class="card-body">
            ${videos.map(vid => `
            <div class="flex items-center gap-3 mb-3" style="padding:12px;border:1px solid var(--border);border-radius:8px;">
                <div style="font-size:24px;">🎬</div>
                <div style="flex:1;min-width:0;">
                    <div class="font-semibold text-sm">${H.esc(vid.title || vid.file_name)}</div>
                    <div class="text-sm text-muted">
                        ${vid.width_px ? vid.width_px + '×' + vid.height_px + 'px' : ''}
                        ${vid.duration_seconds ? ' · ' + Math.floor(vid.duration_seconds / 60) + ':' + String(vid.duration_seconds % 60).padStart(2, '0') : ''}
                        ${vid.file_size_bytes ? ' · ' + formatBytes(vid.file_size_bytes) : ''}
                    </div>
                </div>
                <a href="${H.esc(vid.file_url)}" target="_blank" download class="btn btn-primary btn-sm">⬇️</a>
            </div>`).join('')}
        </div>
    </div>` : ''}

    ${docs.length ? `
    <div class="card mb-4">
        <div class="card-header"><h3>📄 Dokumente (${docs.length})</h3></div>
        <div class="card-body">
            ${docs.map(doc => `
            <div class="flex items-center justify-between mb-2" style="padding:10px 12px;border:1px solid var(--border);border-radius:8px;">
                <div class="flex items-center gap-2">
                    <span>${FILE_TYPE_ICONS[doc.file_type] || '📄'}</span>
                    <span class="text-sm font-semibold">${H.esc(doc.title || doc.file_name)}</span>
                    ${doc.file_size_bytes ? `<span class="text-sm text-muted">(${formatBytes(doc.file_size_bytes)})</span>` : ''}
                </div>
                <div class="flex gap-2">
                    ${doc.description ? `<button class="btn btn-ghost btn-sm" onclick="navigator.clipboard.writeText(${JSON.stringify(doc.description).replace(/"/g, '&quot;')});Toast.success('Kopiert!')">📋 Kopieren</button>` : ''}
                    <a href="${H.esc(doc.file_url)}" target="_blank" download class="btn btn-primary btn-sm">⬇️</a>
                </div>
            </div>`).join('')}
        </div>
    </div>` : ''}

    ${audio.length ? `
    <div class="card mb-4">
        <div class="card-header"><h3>🎵 Audio (${audio.length})</h3></div>
        <div class="card-body">
            ${audio.map(aud => `
            <div class="flex items-center gap-3 mb-2" style="padding:10px 12px;border:1px solid var(--border);border-radius:8px;">
                <span>🎵</span>
                <div style="flex:1;">
                    <div class="text-sm font-semibold">${H.esc(aud.title || aud.file_name)}</div>
                    <audio controls style="width:100%;height:32px;margin-top:4px;"><source src="${H.esc(aud.file_url)}"></audio>
                </div>
                <a href="${H.esc(aud.file_url)}" target="_blank" download class="btn btn-primary btn-sm">⬇️</a>
            </div>`).join('')}
        </div>
    </div>` : ''}

    ${instructions.length ? `
    <div class="card mb-4">
        <div class="card-header"><h3>📖 Anleitungen</h3></div>
        <div class="card-body">
            ${instructions.map(ins => `
            <details style="margin-bottom:12px;border:1px solid var(--border);border-radius:8px;overflow:hidden;">
                <summary style="padding:12px 16px;cursor:pointer;font-weight:600;background:var(--bg-active);">
                    ${ins.instruction_type === 'upload_guide' ? '📤' : ins.instruction_type === 'posting_plan' ? '📅' : ins.instruction_type === 'seo_tips' ? '🔍' : '📋'}
                    ${H.esc(ins.title)}
                    ${ins.estimated_minutes ? `<span class="text-sm text-muted font-normal ml-2">(ca. ${ins.estimated_minutes} Min)</span>` : ''}
                </summary>
                <div style="padding:16px;" class="text-sm">${ins.content_html}</div>
            </details>`).join('')}
        </div>
    </div>` : ''}

    <div class="flex justify-between items-center mt-4">
        <a href="/assets" data-link class="btn btn-secondary">← Alle Assets</a>
        <button class="btn btn-danger btn-sm" id="delete-package">🗑️ Paket loeschen</button>
    </div>`;

    document.getElementById('delete-package')?.addEventListener('click', async () => {
        if (!confirm('Paket und alle enthaltenen Assets wirklich loeschen?')) return;
        const res = await API.del(`/assets/${id}`);
        if (res) {
            Toast.success('Paket geloescht');
            Router.navigate('/assets');
        }
    });
}

// ═══════════════════════════════════════════════════
// REGISTER ASSET ROUTES
// ═══════════════════════════════════════════════════
Router.add('/assets', PageAssets, { auth: true });
Router.add('/assets/:id', PageAssetDetail, { auth: true });
