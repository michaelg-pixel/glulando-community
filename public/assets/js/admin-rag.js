/**
 * glulando SPA — Admin RAG Wissensdatenbank
 * Wissensquellen hochladen, verwalten, Statistiken einsehen.
 * 
 * UPDATE 07.03.2026: Bild-Upload als Wissensquelle (Vision-API Beschreibung)
 * Tabs: Quellen | Import | Einstellungen
 * REGEL: < 300 Zeilen!
 */

window.PageAdminRag = async function(params, el) {
    Layout.setTitle('Wissensdatenbank');

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🧠 Wissensdatenbank</h1>
        <button class="btn btn-primary btn-sm" id="rag-add-btn">${icon('plus')} Wissen hinzufuegen</button>
    </div>
    <div id="rag-stats" class="mb-4"><div class="skeleton" style="height:80px"></div></div>
    <div class="tabs mb-4" id="rag-tabs">
        <button class="tab active" data-tab="sources">📋 Quellen</button>
        <button class="tab" data-tab="import">📥 Import</button>
        <button class="tab" data-tab="settings">⚙️ Einstellungen</button>
    </div>
    <div id="rag-content"><div class="skeleton" style="height:300px"></div></div>`;

    const typeIcons = { youtube_video:'📹', youtube_channel:'📺', pdf:'📄', text:'✏️', audio:'🎙️', video:'🎥', url:'🌐', image:'🖼️' };
    const typeLabels = { youtube_video:'YouTube', youtube_channel:'YT-Kanal', pdf:'PDF', text:'Text', audio:'Audio', video:'Video', url:'URL', image:'Bild' };
    const statusBadge = { active:'success', processing:'warning', pending:'info', error:'danger', deleted:'neutral' };
    const statusLabel = { active:'✅ Aktiv', processing:'⏳ Wird verarbeitet', pending:'🕐 Ausstehend', error:'❌ Fehler', deleted:'🗑️ Geloescht' };

    async function loadStats() {
        const s = await API.get('/admin/rag/stats') || {};
        document.getElementById('rag-stats').innerHTML = `
        <div class="kpi-grid">
            <div class="card kpi-card"><div class="kpi-label">Quellen</div><div class="kpi-value">${s.total_sources || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Chunks</div><div class="kpi-value">${s.total_chunks || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Tokens</div><div class="kpi-value">${formatNum(s.total_tokens || 0)}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Qdrant</div><div class="kpi-value" style="font-size:14px;color:${s.qdrant_status === 'connected' ? 'var(--success)' : 'var(--danger)'};">${s.qdrant_status === 'connected' ? '● Verbunden' : '● Offline'}</div></div>
        </div>`;
    }

    async function loadTab(tab) {
        const tc = document.getElementById('rag-content');
        switch(tab) {
            case 'sources': return renderSources(tc);
            case 'import': return renderImport(tc);
            case 'settings': return renderSettings(tc);
        }
    }

    // ─── TAB: Quellen ─────────────────────────────────
    async function renderSources(tc) {
        const sources = await API.get('/admin/rag/sources') || [];
        if (!Array.isArray(sources) || !sources.length) {
            tc.innerHTML = `<div class="empty-state"><div class="icon">🧠</div><h3>Noch kein Wissen hinterlegt</h3><p>Importiere YouTube-Videos, PDFs, Bilder, URLs oder eigene Texte, damit dein KI-Coach auf dein Expertenwissen zugreifen kann.</p><button class="btn btn-primary mt-3" onclick="document.querySelector('#rag-tabs .tab[data-tab=import]').click()">📥 Jetzt importieren</button></div>`;
            return;
        }
        tc.innerHTML = sources.map(s => `
            <div class="card mb-3" style="border-left:3px solid ${s.status === 'active' ? 'var(--success)' : s.status === 'error' ? 'var(--danger)' : 'var(--warning)'};">
                <div class="card-body">
                    <div class="flex justify-between items-start">
                        <div style="flex:1;min-width:0;">
                            <div class="flex items-center gap-2 mb-1">
                                <span style="font-size:20px;">${typeIcons[s.source_type] || '📎'}</span>
                                <div class="font-semibold" style="font-size:15px;">${H.esc(s.title)}</div>
                            </div>
                            ${s.source_url ? `<div class="text-sm text-muted mb-1" style="word-break:break-all;">${H.truncate(s.source_url, 60)}</div>` : ''}
                            <div class="flex gap-2 flex-wrap mt-2">
                                <span class="badge badge-${statusBadge[s.status] || 'neutral'}">${statusLabel[s.status] || s.status}</span>
                                <span class="badge badge-neutral">${typeLabels[s.source_type] || s.source_type}</span>
                                ${s.chunks_count ? `<span class="badge badge-info">${s.chunks_count} Chunks</span>` : ''}
                                ${s.tokens_total ? `<span class="badge badge-neutral">${formatNum(s.tokens_total)} Tokens</span>` : ''}
                                ${s.processing_time_ms ? `<span class="badge badge-neutral">${(s.processing_time_ms/1000).toFixed(1)}s</span>` : ''}
                            </div>
                            ${s.error_message ? `<div class="text-sm mt-2" style="color:var(--danger);">⚠️ ${H.esc(s.error_message)}</div>` : ''}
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
            Toast.success('Neu indexiert!');
            loadStats(); renderSources(tc);
        }));
        tc.querySelectorAll('.rag-del').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('Quelle und alle Chunks unwiderruflich loeschen?')) return;
            await API.del(`/admin/rag/sources/${b.dataset.id}`);
            Toast.success('Quelle geloescht!');
            loadStats(); renderSources(tc);
        }));
    }

    // ─── TAB: Import ──────────────────────────────────
    function renderImport(tc) {
        tc.innerHTML = `
        <div class="grid-2" style="gap:16px;">
            <div class="card"><div class="card-header"><h3>📹 YouTube-Video</h3></div><div class="card-body">
                <p class="text-sm text-muted mb-3">Gemini analysiert das Video und extrahiert automatisch den kompletten Inhalt.</p>
                <input class="form-input mb-2" id="rag-yt-url" placeholder="https://youtube.com/watch?v=...">
                <input class="form-input mb-3" id="rag-yt-title" placeholder="Titel (optional)">
                <button class="btn btn-primary btn-sm" id="rag-yt-btn">📹 Video importieren</button>
            </div></div>
            <div class="card"><div class="card-header"><h3>🌐 Website-URL</h3></div><div class="card-body">
                <p class="text-sm text-muted mb-3">Text wird automatisch von der Seite extrahiert und indexiert.</p>
                <input class="form-input mb-2" id="rag-url-input" placeholder="https://meine-seite.de/blog/artikel">
                <input class="form-input mb-3" id="rag-url-title" placeholder="Titel (optional)">
                <button class="btn btn-primary btn-sm" id="rag-url-btn">🌐 URL importieren</button>
            </div></div>
            <div class="card"><div class="card-header"><h3>📄 PDF hochladen</h3></div><div class="card-body">
                <p class="text-sm text-muted mb-3">E-Books, Skripte, Anleitungen — Text wird automatisch extrahiert.</p>
                <input class="form-input mb-2" id="rag-pdf-title" placeholder="Titel (optional)">
                <input type="file" accept=".pdf" class="form-input mb-3" id="rag-pdf-file">
                <button class="btn btn-primary btn-sm" id="rag-pdf-btn">📄 PDF importieren</button>
            </div></div>
            <div class="card"><div class="card-header"><h3>🖼️ Bild hochladen</h3></div><div class="card-body">
                <p class="text-sm text-muted mb-3">Screenshots, Produktbilder, Webseiten — KI beschreibt das Bild automatisch als Wissensquelle.</p>
                <input class="form-input mb-2" id="rag-img-title" placeholder="Titel (z.B. Screenshot Startseite)">
                <input type="file" accept=".jpg,.jpeg,.png,.webp,.gif" class="form-input mb-3" id="rag-img-file">
                <div id="rag-img-preview" class="mb-3" style="display:none;"><img id="rag-img-thumb" style="max-height:120px;border-radius:8px;border:1px solid var(--border);"></div>
                <button class="btn btn-primary btn-sm" id="rag-img-btn">🖼️ Bild importieren</button>
            </div></div>
            <div class="card"><div class="card-header"><h3>✏️ Text eingeben</h3></div><div class="card-body">
                <p class="text-sm text-muted mb-3">Eigene Methoden, FAQs, Erfahrungen — direkt eintippen.</p>
                <input class="form-input mb-2" id="rag-text-title" placeholder="Titel (z.B. Meine Coaching-Methodik)">
                <textarea class="form-textarea mb-3" id="rag-text-content" rows="5" placeholder="Dein Expertenwissen hier eingeben..."></textarea>
                <button class="btn btn-primary btn-sm" id="rag-text-btn">✏️ Text importieren</button>
            </div></div>
        </div>`;

        // Bild-Preview
        document.getElementById('rag-img-file').addEventListener('change', (e) => {
            const f = e.target.files[0];
            if (f) {
                const url = URL.createObjectURL(f);
                document.getElementById('rag-img-thumb').src = url;
                document.getElementById('rag-img-preview').style.display = 'block';
            } else {
                document.getElementById('rag-img-preview').style.display = 'none';
            }
        });

        // YouTube Import
        document.getElementById('rag-yt-btn').addEventListener('click', async () => {
            const url = document.getElementById('rag-yt-url').value.trim();
            if (!url) { Toast.error('YouTube-URL eingeben!'); return; }
            const btn = document.getElementById('rag-yt-btn');
            btn.disabled = true; btn.textContent = '⏳ Wird verarbeitet...';
            const res = await API.post('/admin/rag/sources/youtube', { url, title: document.getElementById('rag-yt-title').value.trim() });
            if (res) { Toast.success('YouTube importiert!'); document.getElementById('rag-yt-url').value = ''; document.getElementById('rag-yt-title').value = ''; loadStats(); }
            btn.disabled = false; btn.textContent = '📹 Video importieren';
        });

        // URL Import
        document.getElementById('rag-url-btn').addEventListener('click', async () => {
            const url = document.getElementById('rag-url-input').value.trim();
            if (!url) { Toast.error('URL eingeben!'); return; }
            const btn = document.getElementById('rag-url-btn');
            btn.disabled = true; btn.textContent = '⏳ Wird verarbeitet...';
            const res = await API.post('/admin/rag/sources/url', { url, title: document.getElementById('rag-url-title').value.trim() });
            if (res) { Toast.success('URL importiert!'); document.getElementById('rag-url-input').value = ''; document.getElementById('rag-url-title').value = ''; loadStats(); }
            btn.disabled = false; btn.textContent = '🌐 URL importieren';
        });

        // PDF Upload
        document.getElementById('rag-pdf-btn').addEventListener('click', async () => {
            const fileInput = document.getElementById('rag-pdf-file');
            if (!fileInput.files.length) { Toast.error('PDF-Datei auswaehlen!'); return; }
            const btn = document.getElementById('rag-pdf-btn');
            btn.disabled = true; btn.textContent = '⏳ Wird verarbeitet...';
            const fd = new FormData();
            fd.append('file', fileInput.files[0]);
            fd.append('title', document.getElementById('rag-pdf-title').value.trim());
            try {
                const resp = await fetch('/api/v1/admin/rag/sources/pdf', { method: 'POST', headers: { 'Authorization': 'Bearer ' + State.token }, body: fd });
                const res = await resp.json();
                if (res?.success) { Toast.success(res.message || 'PDF importiert!'); fileInput.value = ''; document.getElementById('rag-pdf-title').value = ''; loadStats(); }
                else Toast.error(res?.message || 'PDF-Import fehlgeschlagen');
            } catch (e) { Toast.error('Upload-Fehler: ' + e.message); }
            btn.disabled = false; btn.textContent = '📄 PDF importieren';
        });

        // Bild Upload
        document.getElementById('rag-img-btn').addEventListener('click', async () => {
            const fileInput = document.getElementById('rag-img-file');
            if (!fileInput.files.length) { Toast.error('Bilddatei auswaehlen!'); return; }
            const btn = document.getElementById('rag-img-btn');
            btn.disabled = true; btn.textContent = '⏳ KI analysiert Bild...';
            const fd = new FormData();
            fd.append('file', fileInput.files[0]);
            fd.append('title', document.getElementById('rag-img-title').value.trim());
            try {
                const resp = await fetch('/api/v1/admin/rag/sources/image', { method: 'POST', headers: { 'Authorization': 'Bearer ' + State.token }, body: fd });
                const res = await resp.json();
                if (res?.success) { Toast.success(res.message || 'Bild importiert!'); fileInput.value = ''; document.getElementById('rag-img-title').value = ''; document.getElementById('rag-img-preview').style.display = 'none'; loadStats(); }
                else Toast.error(res?.message || 'Bild-Import fehlgeschlagen');
            } catch (e) { Toast.error('Upload-Fehler: ' + e.message); }
            btn.disabled = false; btn.textContent = '🖼️ Bild importieren';
        });

        // Text Import
        document.getElementById('rag-text-btn').addEventListener('click', async () => {
            const title = document.getElementById('rag-text-title').value.trim();
            const text = document.getElementById('rag-text-content').value.trim();
            if (!title || !text) { Toast.error('Titel und Text eingeben!'); return; }
            if (text.length < 50) { Toast.error('Text muss min. 50 Zeichen lang sein'); return; }
            const btn = document.getElementById('rag-text-btn');
            btn.disabled = true; btn.textContent = '⏳ Wird verarbeitet...';
            const res = await API.post('/admin/rag/sources/text', { title, text });
            if (res) { Toast.success('Text importiert!'); document.getElementById('rag-text-title').value = ''; document.getElementById('rag-text-content').value = ''; loadStats(); }
            btn.disabled = false; btn.textContent = '✏️ Text importieren';
        });
    }

    // ─── TAB: Einstellungen ───────────────────────────
    async function renderSettings(tc) {
        const s = await API.get('/admin/rag/settings') || {};
        tc.innerHTML = `
        <div class="card"><div class="card-header"><h3>⚙️ RAG-Einstellungen</h3></div><div class="card-body">
            <div class="form-group"><label class="form-label">RAG aktiviert</label>
                <select class="form-select" id="rag-s-enabled"><option value="1" ${s.rag_enabled !== false && s.rag_enabled !== 0 ? 'selected' : ''}>Ja — KI nutzt Wissensdatenbank</option><option value="0" ${s.rag_enabled === false || s.rag_enabled === 0 ? 'selected' : ''}>Nein — Nur Standard-Wissen</option></select>
            </div>
            <div class="grid-2">
                <div class="form-group"><label class="form-label">Top-K (Chunks pro Anfrage)</label><input class="form-input" type="number" id="rag-s-topk" value="${s.top_k || 5}" min="1" max="20"><div class="text-sm text-muted mt-1">Mehr = ausfuehrlichere Antworten, langsamer</div></div>
                <div class="form-group"><label class="form-label">Aehnlichkeits-Schwelle</label><input class="form-input" type="number" id="rag-s-threshold" value="${s.similarity_threshold || 0.70}" min="0.1" max="1" step="0.05"><div class="text-sm text-muted mt-1">Hoeher = nur sehr relevante Treffer</div></div>
            </div>
            <div class="grid-2">
                <div class="form-group"><label class="form-label">Chunk-Groesse (Tokens)</label><input class="form-input" type="number" id="rag-s-chunksize" value="${s.chunk_size || 500}" min="100" max="2000" step="50"></div>
                <div class="form-group"><label class="form-label">Chunk-Ueberlappung (Tokens)</label><input class="form-input" type="number" id="rag-s-overlap" value="${s.chunk_overlap || 50}" min="0" max="200" step="10"></div>
            </div>
            <div class="flex justify-end mt-4"><button class="btn btn-primary" id="rag-s-save">💾 Speichern</button></div>
        </div></div>
        <div class="card mt-4" style="border-left:4px solid #8B5CF6;"><div class="card-body">
            <div class="font-semibold mb-2">💡 Tipps</div>
            <div class="text-sm text-muted">
                <strong>Top-K 3-5:</strong> Fuer praezise Antworten zu spezifischen Fragen.<br>
                <strong>Top-K 8-10:</strong> Fuer umfassende Beratungen mit viel Kontext.<br>
                <strong>Schwelle 0.60:</strong> Toleranter — findet mehr, aber auch weniger relevante Treffer.<br>
                <strong>Schwelle 0.80:</strong> Strenger — nur sehr passende Treffer, evtl. weniger Ergebnisse.
            </div>
        </div></div>`;

        document.getElementById('rag-s-save').addEventListener('click', async () => {
            const payload = {
                rag_enabled: document.getElementById('rag-s-enabled').value === '1',
                top_k: parseInt(document.getElementById('rag-s-topk').value),
                similarity_threshold: parseFloat(document.getElementById('rag-s-threshold').value),
                chunk_size: parseInt(document.getElementById('rag-s-chunksize').value),
                chunk_overlap: parseInt(document.getElementById('rag-s-overlap').value),
            };
            const res = await API.patch('/admin/rag/settings', payload);
            if (res) Toast.success('Einstellungen gespeichert!');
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

    function formatNum(n) { return n >= 1000000 ? (n/1000000).toFixed(1) + 'M' : n >= 1000 ? (n/1000).toFixed(1) + 'K' : n; }

    loadStats();
    loadTab('sources');
};

Router.add('/admin/rag', window.PageAdminRag, { auth: true, admin: true });
