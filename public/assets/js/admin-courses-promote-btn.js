/**
 * glulando — Admin Courses Promote Button v1.1
 * v1.1: Sucht nach existierenden .c-edit/.b-edit Buttons (von admin-courses.js)
 *       statt nach data-course-id. Funktioniert ohne Änderungen an admin-courses.js.
 *
 * Fuegt einen "Im Feed posten"-Button zu jeder Kurs- und Bundle-Karte
 * im Admin-Bereich (/admin/courses) hinzu. Ruft POST /admin/courses/{id}/promote
 * bzw. /admin/courses/bundles/{id}/promote auf.
 *
 * Mobile-optimiert
 */
(function () {
    if (window.__glAdminCoursePromoBtn) return;
    window.__glAdminCoursePromoBtn = true;

    const FLAG = 'data-gl-promote-added';

    function makeBtn(kind, id) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-ghost gl-promote-btn';
        btn.dataset.id = String(id);
        btn.title = 'Als Verkaufs-Post im Community-Feed veröffentlichen';
        btn.style.cssText = 'padding:6px 8px;font-size:12px;background:rgba(79,70,229,.08);border:1px solid rgba(79,70,229,.2);color:#4f46e5';
        btn.innerHTML = '📣';

        btn.onclick = async (e) => {
            e.preventDefault();
            e.stopPropagation();
            const label = kind === 'bundle' ? 'Bundle' : 'Kurs';
            if (!confirm(`Diesen ${label} als Verkaufs-Post im Community-Feed veröffentlichen?\n\nDer Post erscheint sofort im Feed mit Thumbnail, Beschreibung und Kauf-Button.`)) return;

            btn.disabled = true;
            const orig = btn.innerHTML;
            btn.innerHTML = '⏳';
            const path = kind === 'bundle'
                ? `/admin/courses/bundles/${id}/promote`
                : `/admin/courses/${id}/promote`;
            try {
                const res = await API.post(path, {});
                if (res && (res.post_id || res.data?.post_id)) {
                    btn.innerHTML = '✓';
                    btn.style.background = 'rgba(16,185,129,.1)';
                    btn.style.borderColor = 'rgba(16,185,129,.3)';
                    btn.style.color = '#10b981';
                    if (window.Toast) Toast.success('Im Community-Feed veröffentlicht');
                    setTimeout(() => {
                        btn.disabled = false;
                        btn.innerHTML = orig;
                        btn.style.background = 'rgba(79,70,229,.08)';
                        btn.style.borderColor = 'rgba(79,70,229,.2)';
                        btn.style.color = '#4f46e5';
                    }, 3500);
                } else {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                    if (window.Toast) Toast.error(res?.message || 'Fehler');
                }
            } catch (err) {
                btn.disabled = false;
                btn.innerHTML = orig;
                if (window.Toast) Toast.error('Fehler beim Veröffentlichen');
            }
        };
        return btn;
    }

    function scan(root = document) {
        // Kurs-Karten: .c-edit[data-id="N"] ist der Editor-Button
        root.querySelectorAll('.c-edit[data-id]').forEach(editBtn => {
            const actions = editBtn.parentElement;
            if (!actions || actions.hasAttribute(FLAG)) return;
            const id = parseInt(editBtn.dataset.id, 10);
            if (!id) return;
            // Einfügen NACH dem ⚙️ Meta-Button, VOR dem 🗑 Delete-Button
            const delBtn = actions.querySelector('.c-del[data-id]');
            const promo = makeBtn('course', id);
            if (delBtn) actions.insertBefore(promo, delBtn);
            else actions.appendChild(promo);
            actions.setAttribute(FLAG, '1');
        });

        // Bundle-Karten: .b-edit[data-id]
        root.querySelectorAll('.b-edit[data-id]').forEach(editBtn => {
            const actions = editBtn.parentElement;
            if (!actions || actions.hasAttribute(FLAG)) return;
            const id = parseInt(editBtn.dataset.id, 10);
            if (!id) return;
            const delBtn = actions.querySelector('.b-del[data-id]');
            const promo = makeBtn('bundle', id);
            if (delBtn) actions.insertBefore(promo, delBtn);
            else actions.appendChild(promo);
            actions.setAttribute(FLAG, '1');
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
