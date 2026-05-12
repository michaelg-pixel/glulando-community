/**
 * glulando — Admin Courses Promote Button v1.0
 *
 * Fuegt einen "Im Feed posten"-Button zu jeder Kurs- und Bundle-Karte
 * im Admin-Bereich (/admin/courses) hinzu. Ruft POST /admin/courses/{id}/promote
 * bzw. /admin/courses/bundles/{id}/promote auf.
 *
 * MutationObserver sucht Karten mit data-course-id / data-bundle-id und
 * patcht sie nachtraeglich. Funktioniert unabhaengig vom Render-Cycle.
 *
 * Mobile-optimiert
 */
(function () {
    if (window.__glAdminCoursePromoBtn) return;
    window.__glAdminCoursePromoBtn = true;

    const BTN_CLASS = 'gl-promote-btn';

    function addBtnTo(card, kind, id) {
        if (card.querySelector('.' + BTN_CLASS)) return;

        // Suche existierende Action-Leiste oder erzeuge eigene
        let actions = card.querySelector('.course-card-actions, .bundle-card-actions, .card-actions, .actions');
        if (!actions) {
            actions = document.createElement('div');
            actions.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;padding:0 14px 12px';
            card.appendChild(actions);
        }

        const btn = document.createElement('button');
        btn.className = BTN_CLASS + ' btn btn-ghost btn-sm';
        btn.type = 'button';
        btn.style.cssText = 'display:inline-flex;align-items:center;gap:6px;padding:6px 12px;background:rgba(79,70,229,.08);border:1px solid rgba(79,70,229,.2);color:#4f46e5;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;font-family:inherit';
        btn.innerHTML = '📣 Im Feed posten';
        btn.onclick = async (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (!confirm('Diesen ' + (kind === 'bundle' ? 'Bundle' : 'Kurs') + ' als Verkaufs-Post im Community-Feed veroeffentlichen?')) return;
            btn.disabled = true;
            btn.innerHTML = '⏳ Wird gepostet...';
            const path = kind === 'bundle'
                ? `/admin/courses/bundles/${id}/promote`
                : `/admin/courses/${id}/promote`;
            try {
                const res = await API.post(path, {});
                if (res && res.post_id) {
                    btn.innerHTML = '✓ Im Feed';
                    btn.style.background = 'rgba(16,185,129,.1)';
                    btn.style.borderColor = 'rgba(16,185,129,.3)';
                    btn.style.color = '#10b981';
                    if (window.Toast) Toast.success('Im Community-Feed veroeffentlicht');
                    setTimeout(() => {
                        btn.disabled = false;
                        btn.innerHTML = '📣 Erneut posten';
                        btn.style.background = 'rgba(79,70,229,.08)';
                        btn.style.borderColor = 'rgba(79,70,229,.2)';
                        btn.style.color = '#4f46e5';
                    }, 3500);
                } else {
                    btn.disabled = false;
                    btn.innerHTML = '📣 Im Feed posten';
                }
            } catch (err) {
                btn.disabled = false;
                btn.innerHTML = '📣 Im Feed posten';
                if (window.Toast) Toast.error('Fehler beim Veroeffentlichen');
            }
        };
        actions.appendChild(btn);
    }

    function scan(root = document) {
        root.querySelectorAll('[data-course-id]:not([data-gl-promote-scanned])').forEach(card => {
            const id = parseInt(card.dataset.courseId, 10);
            if (id > 0) addBtnTo(card, 'course', id);
            card.dataset.glPromoteScanned = '1';
        });
        root.querySelectorAll('[data-bundle-id]:not([data-gl-promote-scanned])').forEach(card => {
            const id = parseInt(card.dataset.bundleId, 10);
            if (id > 0) addBtnTo(card, 'bundle', id);
            card.dataset.glPromoteScanned = '1';
        });
    }

    function init() {
        scan();
        new MutationObserver(muts => {
            for (const m of muts) {
                m.addedNodes.forEach(n => {
                    if (n.nodeType !== 1) return;
                    scan(n);
                });
            }
        }).observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
