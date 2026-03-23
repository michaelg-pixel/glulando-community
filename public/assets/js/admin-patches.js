/**
 * glulando SPA — Admin Button Patches v6
 * v6: homeForRole() Patch — Admins landen nach Login auf /admin/home
 * v5: Courses-Patch entfernt — wird jetzt von admin-course-wizard.js gehandelt
 */

function fixAdminButtons(selector, fixFn) {
    setTimeout(() => {
        document.querySelectorAll(selector).forEach(btn => {
            if (btn.dataset.fixed) return;
            btn.dataset.fixed = '1';
            const newBtn = btn.cloneNode(true);
            newBtn.dataset.fixed = '1';
            btn.parentNode.replaceChild(newBtn, btn);
            fixFn(newBtn);
        });
    }, 150);
}

// ═══════════════════════════════════════════════════
// PATCH: homeForRole — Admins -> /admin/home
// ═══════════════════════════════════════════════════
if (typeof Router !== 'undefined') {
    Router.homeForRole = function() {
        if (State.user?.role === 'superadmin') return '/superadmin';
        if (State.user?.role === 'admin')      return '/admin/home';
        return '/dashboard';
    };
}

// ═══════════════════════════════════════════════════
// PATCH: PageAdminWebinars
// ═══════════════════════════════════════════════════
const _origWebinars = window.PageAdminWebinars;
window.PageAdminWebinars = async function(p, el) {
    if (_origWebinars) await _origWebinars(p, el);
    setTimeout(() => {
        const addBtn = document.getElementById('add-webinar-btn');
        if (addBtn && !addBtn.dataset.fixed) {
            addBtn.dataset.fixed = '1';
            const nb = addBtn.cloneNode(true); nb.dataset.fixed = '1';
            addBtn.parentNode.replaceChild(nb, addBtn);
            nb.addEventListener('click', () => openWebinarEditor(null, {}, () => Router.navigate('/admin/webinars')));
        }
        fixAdminButtons('.del-webinar', (btn) => {
            btn.addEventListener('click', async () => {
                if (!confirm('Webinar loeschen?')) return;
                await API.del(`/admin/webinars/${btn.dataset.id}`);
                Toast.success('Geloescht!'); Router.navigate('/admin/webinars');
            });
        });
    }, 150);
};
if (typeof Router !== 'undefined') Router.add('/admin/webinars', window.PageAdminWebinars, { auth: true, admin: true });

// ═══════════════════════════════════════════════════
// PATCH: PageAdminVSLs
// ═══════════════════════════════════════════════════
const _origVSLs = window.PageAdminVSLs;
window.PageAdminVSLs = async function(p, el) {
    if (_origVSLs) await _origVSLs(p, el);
    setTimeout(() => {
        const addBtn = document.getElementById('add-vsl-btn');
        if (addBtn && !addBtn.dataset.fixed) {
            addBtn.dataset.fixed = '1';
            const nb = addBtn.cloneNode(true); nb.dataset.fixed = '1';
            addBtn.parentNode.replaceChild(nb, addBtn);
            nb.addEventListener('click', () => openVslEditor(null, {}, () => Router.navigate('/admin/vsls')));
        }
        fixAdminButtons('.del-vsl', (btn) => {
            btn.addEventListener('click', async () => {
                if (!confirm('VSL loeschen?')) return;
                await API.del(`/admin/vsls/${btn.dataset.id}`);
                Toast.success('Geloescht!'); Router.navigate('/admin/vsls');
            });
        });
    }, 150);
};
if (typeof Router !== 'undefined') Router.add('/admin/vsls', window.PageAdminVSLs, { auth: true, admin: true });
