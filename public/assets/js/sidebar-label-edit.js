/**
 * sidebar-label-edit.js — Admin kann Sidebar-Kategorienamen aendern
 * Stift-Icon neben jeder sidebar-section, Inline-Edit
 * Speichert in webapp_settings key='sidebar_labels'
 * Member sieht die Custom-Labels automatisch
 */

(function() {
    let labels = null;
    let loaded = false;

    // Labels beim Start laden
    async function loadLabels() {
        if (loaded) return labels;
        try {
            const res = await API.get('/admin/settings/sidebar-labels');
            labels = res?.labels || {};
        } catch(e) { labels = {}; }
        loaded = true;
        return labels;
    }

    async function saveLabels(data) {
        labels = data;
        await API.post('/admin/settings/sidebar-labels', { labels: data });
    }

    // Standard-Keys aus dem Text extrahieren
    function labelKey(text) {
        return (text || '').replace(/[^a-zA-Z0-9_]/g, '_').toLowerCase().replace(/_+/g, '_').slice(0, 40);
    }

    // Sidebar patchen — Stift-Icons + Custom Labels
    async function patchSidebar() {
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;

        const isAdmin = State.user?.role === 'admin' || State.user?.role === 'superadmin';
        const data = await loadLabels();

        sidebar.querySelectorAll('.sidebar-section').forEach(sec => {
            const span = sec.querySelector('span');
            if (!span) return;

            // Text ohne Icon extrahieren
            const iconEl = span.querySelector('.icon');
            const rawText = span.textContent.trim();
            const key = labelKey(rawText);
            if (!key) return;

            // Custom Label anwenden (fuer alle Rollen)
            if (data[key]) {
                // Nur den Textknoten ersetzen
                for (const node of span.childNodes) {
                    if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) {
                        node.textContent = ' ' + data[key];
                        break;
                    }
                }
            }

            // Stift-Icon nur fuer Admins
            if (isAdmin && !sec.querySelector('.lbl-edit')) {
                const btn = document.createElement('button');
                btn.className = 'lbl-edit';
                btn.innerHTML = '&#9998;';
                btn.title = 'Kategorie umbenennen';
                btn.style.cssText = 'background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:13px;padding:2px 4px;margin-left:auto;opacity:0;transition:opacity .2s;line-height:1;';
                sec.style.cssText += ';display:flex;align-items:center;';
                sec.appendChild(btn);

                // Hover-Effekt
                sec.addEventListener('mouseenter', () => btn.style.opacity = '1');
                sec.addEventListener('mouseleave', () => { if (!sec.querySelector('.lbl-inp')) btn.style.opacity = '0'; });

                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    // Aktuellen Text ermitteln
                    let currentText = '';
                    for (const node of span.childNodes) {
                        if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) {
                            currentText = node.textContent.trim();
                            break;
                        }
                    }

                    // Inline-Input erstellen
                    const inp = document.createElement('input');
                    inp.className = 'lbl-inp';
                    inp.value = currentText;
                    inp.maxLength = 30;
                    inp.style.cssText = 'background:var(--bg-secondary,rgba(255,255,255,.1));border:1px solid var(--primary);color:var(--text,#fff);font-size:11px;font-weight:600;letter-spacing:.5px;text-transform:uppercase;padding:2px 6px;border-radius:4px;width:100%;outline:none;';

                    // Text verstecken, Input zeigen
                    span.style.display = 'none';
                    btn.style.display = 'none';
                    sec.insertBefore(inp, span);
                    inp.focus();
                    inp.select();

                    const finish = async () => {
                        const newVal = inp.value.trim();
                        inp.remove();
                        span.style.display = '';
                        btn.style.display = '';
                        btn.style.opacity = '0';

                        if (newVal && newVal !== rawText) {
                            // Label aktualisieren
                            for (const node of span.childNodes) {
                                if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) {
                                    node.textContent = ' ' + newVal;
                                    break;
                                }
                            }
                            data[key] = newVal;
                            await saveLabels(data);
                            Toast.success('Kategorie umbenannt');
                        }
                    };

                    inp.addEventListener('blur', finish);
                    inp.addEventListener('keydown', (ev) => {
                        if (ev.key === 'Enter') { ev.preventDefault(); inp.blur(); }
                        if (ev.key === 'Escape') { inp.value = currentText; inp.blur(); }
                    });
                });
            }
        });
    }

    // Intervall — wartet auf Sidebar-Rendering (nach sidebar-patches.js)
    let patchCount = 0;
    const iv = setInterval(() => {
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;
        const sections = sidebar.querySelectorAll('.sidebar-section');
        if (sections.length === 0) return;
        // Nur patchen wenn noch nicht gepatcht
        if (sidebar.dataset.lblPatched) return;
        sidebar.dataset.lblPatched = '1';
        patchSidebar();
        patchCount++;
        if (patchCount > 1) clearInterval(iv);
    }, 800);

    // Bei Navigation neu patchen
    if (typeof Router !== 'undefined') {
        const origResolve = Router.resolve.bind(Router);
        Router.resolve = async function() {
            await origResolve();
            // Sidebar koennte neu gerendert werden
            setTimeout(() => {
                const sidebar = document.querySelector('.sidebar-nav');
                if (sidebar && !sidebar.dataset.lblPatched) {
                    sidebar.dataset.lblPatched = '1';
                    patchSidebar();
                }
            }, 600);
        };
    }
})();
