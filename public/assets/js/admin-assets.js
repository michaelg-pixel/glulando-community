/**
 * glulando SPA — Admin Asset-Center
 * 02.03.2026: Übersicht aller Member-Assets mit Statistiken
 */

const ADMIN_ASSET_PLATFORMS = {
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

function adminFormatBytes(bytes) {
    if (!bytes || bytes === 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
}

// ═══════════════════════════════════════════════════
// ADMIN ASSET-CENTER — Hauptseite (/admin/assets)
// ═══════════════════════════════════════════════════
async function PageAdminAssets(_, el) {
    Layout.setTitle('Asset-Center');

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title">📦 Asset-Center</h1>
        <button class="btn btn-secondary btn-sm" id="refresh-assets">🔄 Aktualisieren</button>
    </div>

    <div id="asset-stats" class="mb-4"><div class="skeleton" style="height:100px"></div></div>

    <div class="card mb-4">
        <div class="card-body">
            <div class="flex gap-2 flex-wrap items-end">
                <div class="form-group" style="margin:0;">
                    <label class="form-label text-sm">Plattform</label>
                    <select class="form-select form-select-sm" id="adm-filter-platform" style="width:auto;">
                        <option value="">Alle</option>
                        <option value="pinterest">📌 Pinterest</option>
                        <option value="youtube">📺 YouTube</option>
                        <option value="instagram">📷 Instagram</option>
                        <option value="tiktok">🎵 TikTok</option>
                        <option value="etsy">🛍️ Etsy</option>
                        <option value="facebook">📘 Facebook</option>
                        <option value="email">📧 Email</option>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label text-sm">Status</label>
                    <select class="form-select form-select-sm" id="adm-filter-status" style="width:auto;">
                        <option value="">Alle</option>
                        <option value="completed">✅ Fertig</option>
                        <option value="generating">🔄 In Bearbeitung</option>
                        <option value="failed">❌ Fehlgeschlagen</option>
                    </select>
                </div>
                <div class="form-group" style="margin:0;">
                    <label class="form-label text-sm">Suche</label>
                    <input class="form-input form-input-sm" id="adm-filter-search" placeholder="Name oder Email..." style="width:200px;">
                </div>
            </div>
        </div>
    </div>

    <div id="admin-assets-list"><div class="skeleton" style="height:400px"></div></div>
    <div id="admin-assets-pagination" class="mt-4"></div>`;

    let currentPage = 1;
    let searchTimeout = null;

    // Stats laden
    async function loadStats() {
        const stats = await API.get('/admin/assets/stats');
        const area = document.getElementById('asset-stats');
        if (!stats || !area) return;

        const o = stats.overview || {};
        const storageMB = Math.round((o.total_storage || 0) / 1024 / 1024);

        area.innerHTML = `
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(140px, 1fr));gap:12px;">
            <div class="card"><div class="card-body text-center">
                <div class="text-2xl font-bold">${o.total_packages || 0}</div>
                <div class="text-sm text-muted">Pakete gesamt</div>
            </div></div>
            <div class="card"><div class="card-body text-center">
                <div class="text-2xl font-bold">${o.unique_users || 0}</div>
                <div class="text-sm text-muted">Aktive Nutzer</div>
            </div></div>
            <div class="card"><div class="card-body text-center">
                <div class="text-2xl font-bold">${o.total_assets || 0}</div>
                <div class="text-sm text-muted">Assets gesamt</div>
            </div></div>
            <div class="card"><div class="card-body text-center">
                <div class="text-2xl font-bold">${o.total_credits || 0}</div>
                <div class="text-sm text-muted">Credits verbraucht</div>
            </div></div>
            <div class="card"><div class="card-body text-center">
                <div class="text-2xl font-bold">${storageMB} MB</div>
                <div class="text-sm text-muted">Speicher</div>
            </div></div>
        </div>

        ${stats.top_users?.length ? `
        <div class="card mt-3">
            <div class="card-header"><h3 class="text-sm">Top-Nutzer</h3></div>
            <div class="card-body" style="padding:0;">
                <table class="table table-sm">
                    <thead><tr><th>User</th><th class="text-right">Pakete</th><th class="text-right">Credits</th></tr></thead>
                    <tbody>
                        ${stats.top_users.slice(0, 5).map(u => `
                        <tr>
                            <td>${H.esc(u.name || 'User #' + u.user_id)}</td>
                            <td class="text-right">${u.packages}</td>
                            <td class="text-right">${u.credits || 0}</td>
                        </tr>`).join('')}
                    </tbody>
                </table>
            </div>
        </div>` : ''}`;
    }

    // Pakete laden
    async function loadPackages(page) {
        currentPage = page || 1;
        const platform = document.getElementById('adm-filter-platform')?.value || '';
        const status = document.getElementById('adm-filter-status')?.value || '';

        let url = `/admin/assets?page=${currentPage}&limit=15`;
        if (platform) url += `&platform=${platform}`;
        if (status) url += `&status=${status}`;

        const data = await API.get(url);
        const list = document.getElementById('admin-assets-list');

        if (!data || !data.packages?.length) {
            list.innerHTML = `
            <div class="empty-state">
                <div class="icon">📦</div>
                <h3>Keine Asset-Pakete</h3>
                <p class="text-muted">Noch wurden keine Assets vom KI-Agenten erstellt.</p>
            </div>`;
            document.getElementById('admin-assets-pagination').innerHTML = '';
            return;
        }

        // Client-side Suche
        let packages = data.packages;
        const search = (document.getElementById('adm-filter-search')?.value || '').toLowerCase().trim();
        if (search) {
            packages = packages.filter(p =>
                (p.title || '').toLowerCase().includes(search) ||
                (p.user_name || '').toLowerCase().includes(search) ||
                (p.user_email || '').toLowerCase().includes(search)
            );
        }

        list.innerHTML = `
        <div class="card">
            <div class="card-body" style="padding:0;overflow-x:auto;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Paket</th>
                            <th>User</th>
                            <th>Plattform</th>
                            <th class="text-center">Assets</th>
                            <th class="text-center">Credits</th>
                            <th>Status</th>
                            <th>Erstellt</th>
                            <th class="text-right">Aktion</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${packages.map(pkg => {
                            const plt = ADMIN_ASSET_PLATFORMS[pkg.platform] || ADMIN_ASSET_PLATFORMS.general;
                            const statusBadge = pkg.status === 'completed'
                                ? '<span class="badge badge-success">Fertig</span>'
                                : pkg.status === 'generating'
                                    ? '<span class="badge badge-info">🔄 Erstellt</span>'
                                    : pkg.status === 'partial'
                                        ? '<span class="badge badge-warning">Teilweise</span>'
                                        : '<span class="badge badge-danger">Fehler</span>';
                            return `
                            <tr>
                                <td>
                                    <div class="font-semibold text-sm">${H.esc(pkg.title)}</div>
                                    <div class="text-xs text-muted">${pkg.package_type || ''}</div>
                                </td>
                                <td>
                                    <div class="text-sm">${H.esc(pkg.user_name || 'Unbekannt')}</div>
                                    <div class="text-xs text-muted">${H.esc(pkg.user_email || '')}</div>
                                </td>
                                <td><span title="${plt.label}">${plt.icon} ${plt.label}</span></td>
                                <td class="text-center">${pkg.asset_count || pkg.total_assets || 0}</td>
                                <td class="text-center">${pkg.credits_used || 0}</td>
                                <td>${statusBadge}</td>
                                <td class="text-sm text-muted">${H.ago(pkg.created_at)}</td>
                                <td class="text-right">
                                    <button class="btn btn-danger btn-sm" 
                                            onclick="adminDeleteAssetPackage(${pkg.id}, '${H.esc(pkg.title).replace(/'/g, "\\'")}')">
                                        🗑️
                                    </button>
                                </td>
                            </tr>`;
                        }).join('')}
                    </tbody>
                </table>
            </div>
        </div>`;

        // Pagination
        const pag = data.pagination;
        if (pag && pag.pages > 1) {
            let pagHtml = '<div class="flex justify-center gap-2">';
            for (let i = 1; i <= Math.min(pag.pages, 10); i++) {
                pagHtml += `<button class="btn btn-sm ${i === pag.page ? 'btn-primary' : 'btn-secondary'}" onclick="window.__loadAdminAssets(${i})">${i}</button>`;
            }
            if (pag.pages > 10) pagHtml += `<span class="text-sm text-muted self-center">... ${pag.pages}</span>`;
            pagHtml += '</div>';
            document.getElementById('admin-assets-pagination').innerHTML = pagHtml;
        } else {
            document.getElementById('admin-assets-pagination').innerHTML = '';
        }
    }

    window.__loadAdminAssets = loadPackages;

    // Filter Events
    document.getElementById('adm-filter-platform')?.addEventListener('change', () => loadPackages(1));
    document.getElementById('adm-filter-status')?.addEventListener('change', () => loadPackages(1));
    document.getElementById('adm-filter-search')?.addEventListener('input', () => {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => loadPackages(1), 300);
    });
    document.getElementById('refresh-assets')?.addEventListener('click', () => {
        loadStats();
        loadPackages(currentPage);
        Toast.success('Aktualisiert');
    });

    await Promise.all([loadStats(), loadPackages(1)]);
}

// Admin Delete
async function adminDeleteAssetPackage(id, title) {
    if (!confirm(`Paket "${title}" und alle enthaltenen Assets wirklich loeschen?`)) return;
    const res = await API.del(`/admin/assets/${id}`);
    if (res) {
        Toast.success('Paket geloescht');
        if (typeof window.__loadAdminAssets === 'function') window.__loadAdminAssets(1);
    }
}
window.adminDeleteAssetPackage = adminDeleteAssetPackage;

// Route registrieren
Router.add('/admin/assets', PageAdminAssets, { auth: true, admin: true });
