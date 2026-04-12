/**
 * glulando SPA — Admin RAG Wissensdatenbank v2.1
 * v2.1: Resilientes Laden (Stats+Sources unabhaengig), Offline-Banner, Reindex-All
 * Tabs: Quellen | Import | Einstellungen
 * REGEL: < 300 Zeilen!
 */

window.PageAdminRag = async function(params, el) {
    Layout.setTitle('Wissensdatenbank');

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🧠 Wissensdatenbank</h1>
        <div class="flex gap-2">
            <button class="btn btn-secondary btn-sm" id="rag-reindex-all" title="Alle Quellen neu in Qdrant indexieren">🔄 Alle re-indexieren</button>
            <button class="btn btn-primary btn-sm" id="rag-add-btn">${icon('plus')} Hinzufuegen</button>
        </div>
    </div>
    <div id="rag-offline-banner"></div>
    <div id="rag-stats" class="mb-4"><div class="skeleton" style="height:80px"></div></div>
    <div class="tabs mb-4" id="rag-tabs">
        <button class="tab active" data-tab="sources">📋 Quellen</button>
        <button class="tab" data-tab="import">📥 Import</button>
        <button class="tab" data-tab="settings">⚙️ Einstellungen</button>
    </div>
    <div id="rag-content"><div class="skeleton" style="height:300px"></div></div>`;

    const typeIcons = { youtube_video:'📹', youtube_channel:'📺', pdf:'📄', text:'✏️', audio:'🎙️', video:'🎥', url:'🌐', image:'🖼️' };
    const typeLabels = { youtube_video:'YouTube', youtube_channel:'YT-Kanal', pdf:'PDF', text:'Text', audio:'Audio', video:'Video', url:'URL', image:'Bild' };
    const statusColors = { active:'var(--success)', processing:'var(--warning)', pending:'var(--warning)', error:'var(--danger)', deleted:'var(--text-muted)' };
    const statusLabel = { active:'Aktiv', processing:'⏳ Verarbeitung', pending:'🕐 Ausstehend', error:'❌ Fehler', deleted:'Geloescht' };

    // Stats und Sources UNABHAENGIG laden (kein Blocking)
    async function loadStats() {
        const s = await API.get('/admin/rag/stats');
        const box = document.getElementById('rag-stats');
        const banner = document.getElementById('rag-offline-banner');
        if (!s) { box.innerHTML = '<div class="text-sm text-muted">Stats konnten nicht geladen werden</div>'; return; }
        // Offline-Banner
        if (s.qdrant_status !== 'connected') {
            banner.innerHTML = `<div class="card mb-4" style="border-left:4px solid var(--danger);background:rgba(239,68,68,0.08);">
                <div class="card-body flex items-center gap-3" style="padding:12px 16px;">
                    <span style="font-size:24px;">⚠️</span>
                    <div style="flex:1;"><strong style="color:var(--danger);">Qdrant Cloud Offline</strong>
                    <div class="text-sm text-muted">Der Vektor-Cluster antwortet nicht. Deine Quellen sind in der DB gesichert. Pruefe <a href="https://cloud.qdrant.io" target="_blank" style="color:var(--primary);">cloud.qdrant.io</a> ob der Cluster aktiv ist. Nach Reaktivierung: "Alle re-indexieren" klicken.</div></div>
                </div></div>`;
        } else { banner.innerHTML = ''; }
        box.innerHTML = `<div class="kpi-grid">
            <div class="card kpi-card"><div class="kpi-label">Quellen</div><div class="kpi-value">${s.total_sources || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Chunks</div><div class="kpi-value">${formatNum(s.total_chunks || 0)}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Tokens</div><div class="kpi-value">${formatNum(s.total_tokens || 0)}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Qdrant</div><div class="kpi-value" style="font-size:14px;color:${s.qdrant_status === 'connected' ? 'var(--success)' : 'var(--danger)'};">${s.qdrant_status === 'connected' ? '● Verbunden' : '● Offline'}${s.qdrant_points ? ' (' + s.qdrant_points + ' Punkte)' : ''}</div></div>
        </div>`;
    }

    async function loadTab(tab) {
        const tc = document.getElementById('rag-content');
        if (tab === 'sources') return renderSources(tc);
        if (tab === 'import') return renderImport(tc);
        if (tab === 'settings') return renderSettings(tc);
    }

    // ─── TAB: Quellen ─────────────────────────────────
    async function renderSources(tc) {
        tc.innerHTML = '<div class="skeleton" style="height:200px"></div>';
        const sources = await API.get('/admin/rag/sources');
        if (!sources || !Array.isArray(sources) || !sources.length) {
            tc.innerHTML = `<div class="empty-state"><div class="icon">🧠</div><h3>Noch kein Wissen hinterlegt</h3><p>Importiere YouTube-Videos, PDFs, Bilder, URLs oder eigene Texte.</p><button class="btn btn-primary mt-3" onclick="document.querySelector('#rag-tabs .tab[data-tab=import]').click()">📥 Jetzt importieren</button></div>`;
            return;
        }
        tc.innerHTML = sources.map(s => `
            <div class="card mb-3" style="border-left:3px solid ${statusColors[s.status] || 'var(--border)'};">
                <div class="card-body" style="padding:12px 16px;">
                    <div class="flex justify-between items-start">
                        <div style="flex:1;min-width:0;">
                            <div class="flex items-center gap-2 mb-1">
                                <span style="font-size:18px;">${typeIcons[s.source_type] || '📎'}</span>
                                <div class="font-semibold" style="font-size:14px;">${H.esc(s.title)}</div>
                            </div>
                            <div class="flex gap-2 flex-wrap mt-2">
                                <span class="badge badge-${s.status === 'active' ? 'success' : s.status === 'error' ? 'danger' : 'warning'}" style="font-size:11px;">${statusLabel[s.status] || s.status}</span>
                                <span class="badge badge-neutral" style="font-size:11px;">${typeLabels[s.source_type] || s.source_type}</span>
                                ${s.chunks_count ? `<span class="badge badge-info" style="font-size:11px;">${s.chunks_count} Chunks</span>` : ''}
                                ${s.tokens_total ? `<span class="badge badge-neutral" style="font-size:11px;">${formatNum(s.tokens_total)} Tok</span>` : ''}
                            </div>
                            ${s.error_message ? `<div class="text-sm mt-2" style="color:var(--danger);font-size:12px;">⚠️ ${H.esc(H.truncate(s.error_message, 100))}</div>` : ''}
                        </div>
                        <div class="flex gap-1" style="flex-shrink:0;">
                            <button class="btn btn-ghost btn-sm rag-reindex" data-id="${s.id}" title="Neu indexieren">🔄</button>
                            <button class="btn btn-ghost btn-sm rag-del" data-id="${s.id}" title="Loeschen">🗑️</button>
                        </div>
                    </div>
                </div>
            </div>`).join('');

        tc.querySelectorAll('.rag-reindex').forEach(b => b.addEventListener('click', async () => {
            b.disabled = true; b.textContent = '⏳';
            await API.post(`/admin/rag/sources/${b.dataset.id}/reindex`);
            Toast.success('Neu indexiert!'); loadStats(); renderSources(tc);
        }));
        tc.querySelectorAll('.rag-del').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('Quelle und alle Chunks unwiderruflich loeschen?')) return;
            await API.del(`/admin/rag/sources/${b.dataset.id}`);
            Toast.success('Geloescht!'); loadStats(); renderSources(tc);
        }));
    }

    // ─── TAB: Import ──────────────────────────────────
    function renderImport(tc) {
        tc.innerHTML = `
        <div class="grid-2" style="gap:12px;">
            <div class="card"><div class="card-body">
                <h3 style="font-size:15px;margin-bottom:8px;">📹 YouTube-Video</h3>
                <input class="form-input mb-2" id="rag-yt-url" placeholder="https://youtube.com/watch?v=...">
                <button class="btn btn-primary btn-sm btn-block" id="rag-yt-btn">Importieren</button>
            </div></div>
            <div class="card"><div class="card-body">
                <h3 style="font-size:15px;margin-bottom:8px;">🌐 Website-URL</h3>
                <input class="form-input mb-2" id="rag-url-input" placeholder="https://meine-seite.de/...">
                <button class="btn btn-primary btn-sm btn-block" id="rag-url-btn">Importieren</button>
            </div></div>
            <div class="card"><div class="card-body">
                <h3 style="font-size:15px;margin-bottom:8px;">📄 PDF hochladen</h3>
                <input type="file" accept=".pdf" class="form-input mb-2" id="rag-pdf-file">
                <button class="btn btn-primary btn-sm btn-block" id="rag-pdf-btn">Importieren</button>
            </div></div>
            <div class="card"><div class="card-body">
                <h3 style="font-size:15px;margin-bottom:8px;">🖼️ Bild hochladen</h3>
                <input type="file" accept=".jpg,.jpeg,.png,.webp" class="form-input mb-2" id="rag-img-file">
                <button class="btn btn-primary btn-sm btn-block" id="rag-img-btn">Importieren</button>
            </div></div>
            <div class="card" style="grid-column:1/-1;"><div class="card-body">
                <h3 style="font-size:15px;margin-bottom:8px;">✏️ Text eingeben</h3>
                <input class="form-input mb-2" id="rag-text-title" placeholder="Titel (z.B. Meine Coaching-Methodik)">
                <textarea class="form-textarea mb-2" id="rag-text-content" rows="4" placeholder="Dein Expertenwissen..."></textarea>
                <button class="btn btn-primary btn-sm" id="rag-text-btn">✏️ Text importieren</button>
            </div></div>
        </div>`;

        const importHandler = (btnId, fn) => {
            document.getElementById(btnId).addEventListener('click', async () => {
                const btn = document.getElementById(btnId);
                btn.disabled = true; btn.textContent = '⏳ ...';
                try { await fn(); Toast.success('Importiert!'); loadStats(); }
                catch (e) { Toast.error(e.message || 'Fehler'); }
                btn.disabled = false; btn.textContent = 'Importieren';
            });
        };

        importHandler('rag-yt-btn', async () => {
            const url = document.getElementById('rag-yt-url').value.trim();
            if (!url) throw new Error('YouTube-URL eingeben!');
            await API.post('/admin/rag/sources/youtube', { url }); document.getElementById('rag-yt-url').value = '';
        });
        importHandler('rag-url-btn', async () => {
            const url = document.getElementById('rag-url-input').value.trim();
            if (!url) throw new Error('URL eingeben!');
            await API.post('/admin/rag/sources/url', { url }); document.getElementById('rag-url-input').value = '';
        });
        importHandler('rag-pdf-btn', async () => {
            const f = document.getElementById('rag-pdf-file');
            if (!f.files.length) throw new Error('PDF auswaehlen!');
            const fd = new FormData(); fd.append('file', f.files[0]);
            const resp = await fetch('/api/v1/admin/rag/sources/pdf', { method:'POST', headers:{'Authorization':'Bearer '+State.token}, body:fd });
            const res = await resp.json(); if (!res?.success) throw new Error(res?.message || 'Fehler'); f.value = '';
        });
        importHandler('rag-img-btn', async () => {
            const f = document.getElementById('rag-img-file');
            if (!f.files.length) throw new Error('Bild auswaehlen!');
            const fd = new FormData(); fd.append('file', f.files[0]);
            const resp = await fetch('/api/v1/admin/rag/sources/image', { method:'POST', headers:{'Authorization':'Bearer '+State.token}, body:fd });
            const res = await resp.json(); if (!res?.success) throw new Error(res?.message || 'Fehler'); f.value = '';
        });
        document.getElementById('rag-text-btn').addEventListener('click', async () => {
            const title = document.getElementById('rag-text-title').value.trim();
            const text = document.getElementById('rag-text-content').value.trim();
            if (!title || !text) { Toast.error('Titel + Text eingeben!'); return; }
            if (text.length < 50) { Toast.error('Min. 50 Zeichen'); return; }
            const btn = document.getElementById('rag-text-btn'); btn.disabled = true; btn.textContent = '⏳ ...';
            const res = await API.post('/admin/rag/sources/text', { title, text });
            if (res) { Toast.success('Importiert!'); document.getElementById('rag-text-title').value = ''; document.getElementById('rag-text-content').value = ''; loadStats(); }
            btn.disabled = false; btn.textContent = '✏️ Text importieren';
        });
    }

    // ─── TAB: Einstellungen ───────────────────────────
    async function renderSettings(tc) {
        const s = await API.get('/admin/rag/settings') || {};
        tc.innerHTML = `<div class="card"><div class="card-body">
            <h3 style="font-size:15px;margin-bottom:12px;">⚙️ RAG-Einstellungen</h3>
            <div class="form-group"><label class="form-label">RAG aktiviert</label>
                <select class="form-select" id="rag-s-enabled"><option value="1" ${s.rag_enabled !== false && s.rag_enabled !== 0 ? 'selected' : ''}>Ja</option><option value="0" ${s.rag_enabled === false || s.rag_enabled === 0 ? 'selected' : ''}>Nein</option></select></div>
            <div class="grid-2">
                <div class="form-group"><label class="form-label">Top-K</label><input class="form-input" type="number" id="rag-s-topk" value="${s.top_k || 5}" min="1" max="20"></div>
                <div class="form-group"><label class="form-label">Schwelle</label><input class="form-input" type="number" id="rag-s-threshold" value="${s.similarity_threshold || 0.70}" min="0.1" max="1" step="0.05"></div>
            </div>
            <div class="grid-2">
                <div class="form-group"><label class="form-label">Chunk-Groesse</label><input class="form-input" type="number" id="rag-s-chunksize" value="${s.chunk_size || 500}" min="100" max="2000" step="50"></div>
                <div class="form-group"><label class="form-label">Ueberlappung</label><input class="form-input" type="number" id="rag-s-overlap" value="${s.chunk_overlap || 50}" min="0" max="200" step="10"></div>
            </div>
            <div class="flex justify-end mt-3"><button class="btn btn-primary btn-sm" id="rag-s-save">💾 Speichern</button></div>
        </div></div>`;
        document.getElementById('rag-s-save').addEventListener('click', async () => {
            const res = await API.patch('/admin/rag/settings', {
                rag_enabled: document.getElementById('rag-s-enabled').value === '1',
                top_k: parseInt(document.getElementById('rag-s-topk').value),
                similarity_threshold: parseFloat(document.getElementById('rag-s-threshold').value),
                chunk_size: parseInt(document.getElementById('rag-s-chunksize').value),
                chunk_overlap: parseInt(document.getElementById('rag-s-overlap').value),
            });
            if (res) Toast.success('Gespeichert!');
        });
    }

    // ─── Event Handler ────────────────────────────────
    document.getElementById('rag-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#rag-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        loadTab(e.target.dataset.tab);
    });
    document.getElementById('rag-add-btn').addEventListener('click', () => {
        document.querySelector('#rag-tabs .tab[data-tab="import"]').click();
    });
    document.getElementById('rag-reindex-all').addEventListener('click', async () => {
        if (!confirm('Alle Quellen werden neu embedded und in Qdrant gepusht.\nDas kann einige Minuten dauern. Fortfahren?')) return;
        const btn = document.getElementById('rag-reindex-all');
        btn.disabled = true; btn.innerHTML = '⏳ Re-Indexierung laeuft...';
        const res = await API.post('/admin/rag/reindex-all');
        if (res) {
            Toast.success(res.message || `${res.processed}/${res.total} Quellen re-indexiert`);
            loadStats(); loadTab('sources');
        }
        btn.disabled = false; btn.innerHTML = '🔄 Alle re-indexieren';
    });

    function formatNum(n) { return n >= 1000000 ? (n/1000000).toFixed(1)+'M' : n >= 1000 ? (n/1000).toFixed(1)+'K' : n; }

    // Stats und Sources parallel laden
    loadStats();
    loadTab('sources');
};

Router.add('/admin/rag', window.PageAdminRag, { auth: true, admin: true });
