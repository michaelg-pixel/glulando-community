/**
 * sidebar-label-edit.js v2 — Admin kann Sidebar-Kategorien umbenennen
 * Stift-Icon (immer sichtbar) neben jeder sidebar-section
 * Klick → Inline-Edit → Enter speichert → Toast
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
        try { await API.post('/admin/settings/sidebar-labels', { labels: data }); } catch(e) {}
    }

    function labelKey(text) {
        return (text || '').replace(/[^a-zA-Z0-9]/g, '_').toLowerCase().replace(/_+/g, '_').replace(/^_|_$/g, '').slice(0, 40);
    }

    function getTextNode(el) {
        for (const node of el.childNodes) {
            if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) return node;
        }
        return null;
    }

    async function patchSidebar() {
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar || !State.user) return;

        const isAdmin = State.user.role === 'admin' || State.user.role === 'superadmin';
        const data = await loadLabels();
        if (!data) return;

        const sections = sidebar.querySelectorAll('.sidebar-section');
        if (!sections.length) return;

        sections.forEach(sec => {
            if (sec.dataset.lblV2) return;
            sec.dataset.lblV2 = '1';

            // Die sidebar-section hat ein <span> mit Icon + Text
            const span = sec.querySelector('span');
            if (!span) return;

            const textNode = getTextNode(span);
            if (!textNode) return;

            const rawText = textNode.textContent.trim();
            const key = labelKey(rawText);
            if (!key) return;

            // Custom Label anwenden
            if (data[key]) {
                textNode.textContent = ' ' + data[key];
            }

            // Stift nur fuer Admins
            if (!isAdmin) return;

            // Stift-Button erstellen
            const pencil = document.createElement('span');
            pencil.textContent = '\u270E';
            pencil.title = 'Kategorie umbenennen';
            pencil.style.cssText = [
                'cursor:pointer',
                'font-size:13px',
                'opacity:0.35',
                'margin-left:6px',
                'transition:opacity .15s',
                'display:inline-block',
                'vertical-align:middle',
                'line-height:1',
            ].join(';');

            pencil.addEventListener('mouseenter', () => pencil.style.opacity = '1');
            pencil.addEventListener('mouseleave', () => pencil.style.opacity = '0.35');

            // Stift an das span anhaengen (nach dem Text)
            span.appendChild(pencil);

            pencil.addEventListener('click', (e) => {
                e.stopPropagation();
                e.preventDefault();

                // Aktuellen Text auslesen
                const tn = getTextNode(span);
                const cur = tn ? tn.textContent.trim() : rawText;

                // Input erstellen
                const inp = document.createElement('input');
                inp.value = cur;
                inp.maxLength = 30;
                inp.style.cssText = [
                    'background:rgba(255,255,255,0.15)',
                    'border:1px solid var(--primary,#6C63FF)',
                    'color:#fff',
                    'font-size:10px',
                    'font-weight:600',
                    'letter-spacing:0.5px',
                    'text-transform:uppercase',
                    'padding:2px 6px',
                    'border-radius:3px',
                    'outline:none',
                    'width:100px',
                ].join(';');

                // Span-Inhalt verstecken, Input einfuegen
                const origDisplay = span.style.display;
                span.style.display = 'none';
                sec.appendChild(inp);
                inp.focus();
                inp.select();

                let done = false;
                const finish = async () => {
                    if (done) return;
                    done = true;
                    const val = inp.value.trim();
                    inp.remove();
                    span.style.display = origDisplay || '';

                    if (!val || val === cur) return;

                    // Text aktualisieren
                    const tn2 = getTextNode(span);
                    if (tn2) tn2.textContent = ' ' + val;

                    if (val === rawText) {
                        delete data[key];
                    } else {
                        data[key] = val;
                    }
                    await saveLabels(data);
                    Toast.success('Kategorie umbenannt!');
                };

                inp.addEventListener('blur', finish);
                inp.addEventListener('keydown', (ev) => {
                    if (ev.key === 'Enter') { ev.preventDefault(); inp.blur(); }
                    if (ev.key === 'Escape') { inp.value = cur; inp.blur(); }
                });
            });
        });
    }

    // Regelmaessig pruefen ob neue Sections da sind
    setInterval(() => {
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar || !State.user) return;
        const unpatched = sidebar.querySelectorAll('.sidebar-section:not([data-lbl-v2])');
        if (unpatched.length > 0) patchSidebar();
    }, 1500);

    // Auch nach Navigation
    document.addEventListener('click', (e) => {
        if (e.target.closest('a[data-link]')) {
            setTimeout(() => patchSidebar(), 1200);
        }
    });
})();
