/**
 * sidebar-label-edit.js — Admin kann Sidebar-Kategorienamen aendern
 * Stift-Icon neben jeder sidebar-section, Inline-Edit
 * Admin: GET/POST /admin/settings/sidebar-labels
 * Member: Labels kommen via /webapp/branding → sidebar_labels
 */

(function() {
    let labels = null;
    let loaded = false;

    async function loadLabels() {
        if (loaded) return labels;
        try {
            const isAdmin = State.user?.role === 'admin' || State.user?.role === 'superadmin';
            if (isAdmin) {
                const res = await API.get('/admin/settings/sidebar-labels');
                labels = res?.labels || {};
            } else {
                const res = await API.get('/webapp/branding');
                labels = res?.sidebar_labels || {};
            }
        } catch(e) { labels = {}; }
        loaded = true;
        return labels;
    }

    async function saveLabels(data) {
        labels = data;
        await API.post('/admin/settings/sidebar-labels', { labels: data });
    }

    function labelKey(text) {
        return (text || '').replace(/[^a-zA-Z0-9_]/g, '_').toLowerCase().replace(/_+/g, '_').replace(/^_|_$/g, '').slice(0, 40);
    }

    async function patchSidebar() {
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;

        const isAdmin = State.user?.role === 'admin' || State.user?.role === 'superadmin';
        const data = await loadLabels();

        sidebar.querySelectorAll('.sidebar-section').forEach(sec => {
            if (sec.dataset.lblDone) return;
            sec.dataset.lblDone = '1';

            const span = sec.querySelector('span');
            if (!span) return;

            // Originaltext merken (ohne Icon)
            let rawText = '';
            for (const node of span.childNodes) {
                if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) {
                    rawText = node.textContent.trim();
                    break;
                }
            }
            const key = labelKey(rawText);
            if (!key) return;
            sec.dataset.lblKey = key;

            // Custom Label anwenden
            if (data[key]) {
                for (const node of span.childNodes) {
                    if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) {
                        node.textContent = ' ' + data[key];
                        break;
                    }
                }
            }

            // Stift-Icon nur fuer Admins
            if (!isAdmin) return;

            const btn = document.createElement('button');
            btn.className = 'lbl-edit';
            btn.innerHTML = '&#9998;';
            btn.title = 'Umbenennen';
            btn.style.cssText = 'background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:14px;padding:2px 6px;margin-left:auto;opacity:0;transition:opacity .2s;line-height:1;flex-shrink:0;';
            sec.style.cssText += ';display:flex;align-items:center;gap:4px;';
            sec.appendChild(btn);

            sec.addEventListener('mouseenter', () => btn.style.opacity = '0.7');
            sec.addEventListener('mouseleave', () => { if (!sec.querySelector('.lbl-inp')) btn.style.opacity = '0'; });

            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                e.preventDefault();

                let currentText = '';
                for (const node of span.childNodes) {
                    if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) {
                        currentText = node.textContent.trim();
                        break;
                    }
                }

                const inp = document.createElement('input');
                inp.className = 'lbl-inp';
                inp.value = currentText;
                inp.maxLength = 30;
                inp.style.cssText = 'background:rgba(255,255,255,.12);border:1px solid var(--primary,#6C63FF);color:#fff;font-size:11px;font-weight:600;letter-spacing:.5px;text-transform:uppercase;padding:3px 8px;border-radius:4px;width:100%;outline:none;min-width:0;';

                span.style.display = 'none';
                btn.style.display = 'none';
                sec.insertBefore(inp, span);
                inp.focus();
                inp.select();

                let finished = false;
                const finish = async () => {
                    if (finished) return;
                    finished = true;
                    const newVal = inp.value.trim();
                    inp.remove();
                    span.style.display = '';
                    btn.style.display = '';
                    btn.style.opacity = '0';

                    if (newVal && newVal !== rawText && newVal !== currentText) {
                        for (const node of span.childNodes) {
                            if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) {
                                node.textContent = ' ' + newVal;
                                break;
                            }
                        }
                        data[key] = newVal;
                        await saveLabels(data);
                        Toast.success('Kategorie umbenannt!');
                    } else if (newVal === rawText) {
                        // Zurueck zum Original — Label loeschen
                        delete data[key];
                        for (const node of span.childNodes) {
                            if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) {
                                node.textContent = ' ' + rawText;
                                break;
                            }
                        }
                        await saveLabels(data);
                    }
                };

                inp.addEventListener('blur', finish);
                inp.addEventListener('keydown', (ev) => {
                    if (ev.key === 'Enter') { ev.preventDefault(); inp.blur(); }
                    if (ev.key === 'Escape') { inp.value = currentText; inp.blur(); }
                });
            });
        });
    }

    // Auf Sidebar warten und patchen
    const iv = setInterval(() => {
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar || !State.user) return;
        const sections = sidebar.querySelectorAll('.sidebar-section');
        if (sections.length === 0) return;
        // Nur ungepatched Sections
        const unpatched = sidebar.querySelectorAll('.sidebar-section:not([data-lbl-done])');
        if (unpatched.length > 0) patchSidebar();
    }, 1000);

    // Nach Navigation: neue Sections patchen
    if (typeof Router !== 'undefined') {
        const origResolve = Router.resolve.bind(Router);
        Router.resolve = async function() {
            await origResolve();
            setTimeout(() => patchSidebar(), 700);
        };
    }
})();
