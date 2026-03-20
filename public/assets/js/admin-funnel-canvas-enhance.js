/**
 * admin-funnel-canvas-enhance.js v1.0
 * Enhances the base canvas with: zoom/pan, grid dots, better nodes, richer panel
 * Patches on top of admin-funnel-canvas.js
 */
(function () {
    let zoom = 1, panX = 0, panY = 0, isPanning = false, panStart = { x: 0, y: 0 };
    const MIN_ZOOM = 0.3, MAX_ZOOM = 2, ZOOM_STEP = 0.1;

    // Wait for canvas to render
    const observer = new MutationObserver(() => {
        const wrap = document.getElementById('canvas-wrap');
        if (!wrap || wrap.dataset.enhanced) return;
        wrap.dataset.enhanced = '1';
        initEnhance(wrap);
    });
    observer.observe(document.body, { childList: true, subtree: true });

    function initEnhance(wrap) {
        injectStyles();
        addGridBg(wrap);
        addZoomToolbar();
        setupZoomPan(wrap);
        enhanceNodes();
        upgradePanel();
    }

    // ── Styles ──────────────────────────────
    function injectStyles() {
        if (document.getElementById('fc-enhance-css')) return;
        const s = document.createElement('style');
        s.id = 'fc-enhance-css';
        s.textContent = `
.fc-grid{background-image:radial-gradient(circle,#d1d5db 1px,transparent 1px);background-size:20px 20px;background-color:#f8fafc}
.fc-inner{transform-origin:0 0;transition:transform .15s ease-out;will-change:transform;position:absolute;inset:0}
.fc-zoom-bar{position:absolute;bottom:16px;left:16px;z-index:20;display:flex;align-items:center;gap:4px;background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:4px 8px;box-shadow:0 2px 8px rgba(0,0,0,.08)}
.fc-zoom-bar button{width:28px;height:28px;border:none;background:transparent;border-radius:6px;cursor:pointer;font-size:14px;color:#475569;display:flex;align-items:center;justify-content:center}
.fc-zoom-bar button:hover{background:#f1f5f9}
.fc-zoom-bar .fc-zoom-val{font-size:11px;color:#64748b;min-width:36px;text-align:center;font-variant-numeric:tabular-nums}
#canvas-nodes>[data-step-id]{transition:box-shadow .2s,transform .15s;border-radius:12px!important}
#canvas-nodes>[data-step-id]:hover{box-shadow:0 4px 16px rgba(0,0,0,.12);transform:translateY(-1px)}
#canvas-nodes>[data-step-id] .node-header{border-radius:10px 10px 0 0;padding:8px 12px!important;font-size:12px}
#step-panel{transition:transform .25s ease}
.fc-panel-section{border:1px solid #f1f5f9;border-radius:10px;padding:12px;margin-bottom:12px;background:#fafbfc}
.fc-panel-section h4{font-size:11px;font-weight:600;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px}
.fc-field{margin-bottom:10px}
.fc-field label{display:block;font-size:12px;font-weight:500;color:#334155;margin-bottom:4px}
.fc-field input,.fc-field select,.fc-field textarea{width:100%;border:1px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:13px;outline:none;transition:border-color .15s}
.fc-field input:focus,.fc-field select:focus,.fc-field textarea:focus{border-color:#3b82f6}
.fc-field textarea{resize:vertical;min-height:60px}
@media(max-width:768px){.fc-zoom-bar{bottom:8px;left:8px;padding:2px 6px}.fc-zoom-bar button{width:32px;height:32px;font-size:16px}}
.fc-conn-delete{cursor:pointer;opacity:0;transition:opacity .2s}
.fc-conn-delete:hover{opacity:1!important}
svg:hover .fc-conn-delete{opacity:.6}
`;
        document.head.appendChild(s);
    }

    // ── Grid Background ─────────────────────
    function addGridBg(wrap) {
        wrap.classList.add('fc-grid');
        // Wrap nodes + svg in transformable container
        const nodes = document.getElementById('canvas-nodes');
        const svg = document.getElementById('conn-svg');
        if (!nodes || nodes.parentElement.classList.contains('fc-inner')) return;
        const inner = document.createElement('div');
        inner.className = 'fc-inner';
        inner.id = 'fc-inner';
        wrap.appendChild(inner);
        inner.appendChild(svg);
        inner.appendChild(nodes);
        applyTransform();
    }

    function applyTransform() {
        const inner = document.getElementById('fc-inner');
        if (inner) inner.style.transform = `translate(${panX}px,${panY}px) scale(${zoom})`;
        updateZoomLabel();
    }

    // ── Zoom Toolbar ────────────────────────
    function addZoomToolbar() {
        const wrap = document.getElementById('canvas-wrap');
        if (!wrap || wrap.querySelector('.fc-zoom-bar')) return;
        const bar = document.createElement('div');
        bar.className = 'fc-zoom-bar';
        bar.innerHTML = `
            <button id="fc-zoom-out" title="Verkleinern">&#x2212;</button>
            <span class="fc-zoom-val" id="fc-zoom-val">100%</span>
            <button id="fc-zoom-in" title="Vergr&ouml;ssern">+</button>
            <button id="fc-zoom-fit" title="Alles anzeigen" style="font-size:12px">&#x25A3;</button>
            <button id="fc-zoom-reset" title="Zur&uuml;cksetzen" style="font-size:11px">1:1</button>`;
        wrap.appendChild(bar);
        bar.querySelector('#fc-zoom-in').onclick = () => setZoom(zoom + ZOOM_STEP);
        bar.querySelector('#fc-zoom-out').onclick = () => setZoom(zoom - ZOOM_STEP);
        bar.querySelector('#fc-zoom-reset').onclick = () => { zoom = 1; panX = 0; panY = 0; applyTransform(); };
        bar.querySelector('#fc-zoom-fit').onclick = fitAll;
    }

    function setZoom(z, cx, cy) {
        const wrap = document.getElementById('canvas-wrap');
        if (!wrap) return;
        const nz = Math.max(MIN_ZOOM, Math.min(MAX_ZOOM, z));
        if (cx !== undefined && cy !== undefined) {
            panX = cx - (cx - panX) * (nz / zoom);
            panY = cy - (cy - panY) * (nz / zoom);
        }
        zoom = nz;
        applyTransform();
    }

    function updateZoomLabel() {
        const el = document.getElementById('fc-zoom-val');
        if (el) el.textContent = Math.round(zoom * 100) + '%';
    }

    function fitAll() {
        const wrap = document.getElementById('canvas-wrap');
        const nodes = document.querySelectorAll('#canvas-nodes>[data-step-id]');
        if (!wrap || !nodes.length) return;
        let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
        nodes.forEach(n => {
            const x = parseInt(n.style.left) || 0, y = parseInt(n.style.top) || 0;
            const w = n.offsetWidth || 180, h = n.offsetHeight || 70;
            minX = Math.min(minX, x); minY = Math.min(minY, y);
            maxX = Math.max(maxX, x + w); maxY = Math.max(maxY, y + h);
        });
        const pad = 60;
        const cw = wrap.clientWidth, ch = wrap.clientHeight;
        const bw = maxX - minX + pad * 2, bh = maxY - minY + pad * 2;
        zoom = Math.max(MIN_ZOOM, Math.min(1.2, Math.min(cw / bw, ch / bh)));
        panX = (cw - bw * zoom) / 2 - minX * zoom + pad * zoom;
        panY = (ch - bh * zoom) / 2 - minY * zoom + pad * zoom;
        applyTransform();
    }

    // ── Zoom/Pan Input ──────────────────────
    function setupZoomPan(wrap) {
        // Mouse wheel zoom
        wrap.addEventListener('wheel', e => {
            if (e.target.closest('#step-panel,.fc-zoom-bar')) return;
            e.preventDefault();
            const rect = wrap.getBoundingClientRect();
            const cx = e.clientX - rect.left, cy = e.clientY - rect.top;
            const delta = e.deltaY > 0 ? -ZOOM_STEP : ZOOM_STEP;
            setZoom(zoom + delta, cx, cy);
        }, { passive: false });

        // Middle-click or Space+drag pan
        wrap.addEventListener('mousedown', e => {
            if (e.button === 1 || (e.button === 0 && e.target === wrap)) {
                e.preventDefault();
                isPanning = true;
                panStart = { x: e.clientX - panX, y: e.clientY - panY };
                wrap.style.cursor = 'grabbing';
            }
        });
        window.addEventListener('mousemove', e => {
            if (!isPanning) return;
            panX = e.clientX - panStart.x;
            panY = e.clientY - panStart.y;
            applyTransform();
        });
        window.addEventListener('mouseup', () => {
            if (isPanning) { isPanning = false; wrap.style.cursor = ''; }
        });

        // Touch pinch zoom
        let lastDist = 0;
        wrap.addEventListener('touchstart', e => {
            if (e.touches.length === 2) {
                lastDist = Math.hypot(e.touches[0].clientX - e.touches[1].clientX, e.touches[0].clientY - e.touches[1].clientY);
            }
        }, { passive: true });
        wrap.addEventListener('touchmove', e => {
            if (e.touches.length === 2) {
                const dist = Math.hypot(e.touches[0].clientX - e.touches[1].clientX, e.touches[0].clientY - e.touches[1].clientY);
                if (lastDist > 0) {
                    const scale = dist / lastDist;
                    setZoom(zoom * scale);
                }
                lastDist = dist;
            }
        }, { passive: true });
    }

    // ── Enhance Nodes ───────────────────────
    function enhanceNodes() {
        const mo = new MutationObserver(() => {
            document.querySelectorAll('#canvas-nodes>[data-step-id]:not([data-enh])').forEach(n => {
                n.dataset.enh = '1';
                const header = n.querySelector('div:first-child');
                if (header) header.classList.add('node-header');
                // Add step-order badge
                const order = n.style.zIndex || '';
                if (!n.querySelector('.fc-order')) {
                    const badge = document.createElement('span');
                    badge.className = 'fc-order';
                    badge.style.cssText = 'position:absolute;top:-8px;left:-8px;width:20px;height:20px;border-radius:50%;background:#fff;border:2px solid #e2e8f0;font-size:9px;display:flex;align-items:center;justify-content:center;color:#64748b;font-weight:600;z-index:3';
                    const idx = Array.from(n.parentElement.children).indexOf(n) + 1;
                    badge.textContent = idx;
                    n.appendChild(badge);
                }
            });
        });
        const nodes = document.getElementById('canvas-nodes');
        if (nodes) mo.observe(nodes, { childList: true });
    }

    // ── Upgraded Side Panel ──────────────────
    function upgradePanel() {
        // Listen for panel open (via MutationObserver on body for #step-panel)
        const mo = new MutationObserver(() => {
            const panel = document.getElementById('step-panel');
            if (!panel || panel.dataset.upgraded) return;
            panel.dataset.upgraded = '1';
            enrichPanel(panel);
        });
        mo.observe(document.body, { childList: true, subtree: false });
    }

    function enrichPanel(panel) {
        const body = panel.querySelector('.p-4.space-y-4');
        if (!body) return;
        const titleInput = panel.querySelector('#panel-title');
        const typeInput = body.querySelector('input[disabled]');
        const stepType = typeInput ? typeInput.value : '';

        // Add type-specific fields after title
        const section = document.createElement('div');
        section.className = 'fc-panel-section';
        section.innerHTML = getFieldsForType(stepType);
        const saveBtn = panel.querySelector('#btn-save-step');
        if (saveBtn) body.insertBefore(section, saveBtn);

        // Add linked-page info
        const linkSection = document.createElement('div');
        linkSection.className = 'fc-panel-section';
        linkSection.innerHTML = `<h4>Verkn&uuml;pfung</h4>
            <div class="fc-field"><label>Landing Page</label>
            <select id="panel-linked-page" class="text-sm"><option value="">Keine</option></select></div>
            <p class="text-xs text-gray-400">Verkn&uuml;pfe eine bestehende Seite mit diesem Step</p>`;
        if (saveBtn) body.insertBefore(linkSection, saveBtn);
        loadLinkedPages();
    }

    function getFieldsForType(type) {
        const t = type.trim().replace(/ /g, '_');
        const fields = {
            optin: `<h4>Opt-in Konfiguration</h4>
                <div class="fc-field"><label>Freebie-Titel</label><input placeholder="z.B. Gratis E-Book" /></div>
                <div class="fc-field"><label>Autoresponder-Tag</label><input placeholder="z.B. optin_funnel_1" /></div>`,
            salespage: `<h4>Salespage</h4>
                <div class="fc-field"><label>Preis</label><input type="number" placeholder="z.B. 497" /></div>
                <div class="fc-field"><label>Garantie (Tage)</label><input type="number" value="14" /></div>`,
            checkout: `<h4>Checkout</h4>
                <div class="fc-field"><label>Zahlungsanbieter</label>
                <select><option>Stripe</option><option>Digistore24</option><option>CopeCart</option><option>Elopage</option><option>Auf Rechnung</option><option>Eigener Link</option></select></div>
                <div class="fc-field"><label>Produkt-ID</label><input placeholder="Produkt-ID beim Anbieter" /></div>`,
            email_sequence: `<h4>E-Mail Sequenz</h4>
                <div class="fc-field"><label>Anzahl Mails</label><input type="number" value="5" min="1" max="20" /></div>
                <div class="fc-field"><label>Intervall (Stunden)</label><input type="number" value="24" /></div>`,
            phone_call: `<h4>KI-Anruf</h4>
                <div class="fc-field"><label>Provider</label>
                <select><option>Retell AI</option><option>Vapi</option><option>Bland AI</option></select></div>
                <div class="fc-field"><label>Trigger-Delay (Stunden)</label><input type="number" value="2" /></div>`,
            push: `<h4>Push-Nachricht</h4>
                <div class="fc-field"><label>Nachricht</label><textarea placeholder="Push-Text..."></textarea></div>
                <div class="fc-field"><label>Delay (Stunden)</label><input type="number" value="1" /></div>`,
            wait: `<h4>Wartezeit</h4>
                <div class="fc-field"><label>Dauer</label><input type="number" value="24" /></div>
                <div class="fc-field"><label>Einheit</label>
                <select><option value="hours">Stunden</option><option value="days">Tage</option><option value="minutes">Minuten</option></select></div>`,
            condition: `<h4>Bedingung</h4>
                <div class="fc-field"><label>Typ</label>
                <select><option>UTM Source</option><option>Tag vorhanden</option><option>Seite besucht</option><option>E-Mail geoeffnet</option><option>Kauf abgeschlossen</option></select></div>
                <div class="fc-field"><label>Wert</label><input placeholder="z.B. facebook, vip_tag" /></div>`,
            webinar: `<h4>Webinar</h4>
                <div class="fc-field"><label>Webinar ausw&auml;hlen</label>
                <select id="panel-webinar"><option value="">Neues erstellen...</option></select></div>`,
            course: `<h4>Videokurs</h4>
                <div class="fc-field"><label>Kurs ausw&auml;hlen</label>
                <select id="panel-course"><option value="">Neuen erstellen...</option></select></div>`,
            vsl: `<h4>VSL</h4>
                <div class="fc-field"><label>VSL ausw&auml;hlen</label>
                <select id="panel-vsl"><option value="">Neue erstellen...</option></select></div>`,
        };
        return fields[t] || `<h4>Einstellungen</h4><p class="text-xs text-gray-400">Keine typ-spezifischen Einstellungen.</p>`;
    }

    async function loadLinkedPages() {
        try {
            const res = await API.get('/admin/landing-pages');
            const sel = document.getElementById('panel-linked-page');
            if (!sel || !res?.data?.pages) return;
            res.data.pages.forEach(p => {
                const o = document.createElement('option');
                o.value = p.id; o.textContent = p.title || 'Seite #' + p.id;
                sel.appendChild(o);
            });
        } catch (e) { /* silent */ }
    }

    // ── Cleanup on navigation ───────────────
    let lastPath = location.pathname;
    setInterval(() => {
        if (location.pathname !== lastPath) {
            lastPath = location.pathname;
            if (!location.pathname.match(/\/admin\/funnels\/\d+/)) {
                zoom = 1; panX = 0; panY = 0;
            }
        }
    }, 500);
})();
