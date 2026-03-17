/**
 * spaces-sidebar-patch.js — Spaces in Admin + Member Sidebar v1.0
 */
(function(){
const _s = (d) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">${d}</svg>`;
const spacesIcon = _s('<rect x="2" y="3" width="20" height="18" rx="3"/><line x1="2" y1="9" x2="22" y2="9"/><line x1="10" y1="9" x2="10" y2="21"/>');

function insertLink(el, href, ico, label, after) {
    if (!el) return;
    const a = document.createElement('a');
    a.href = href;
    a.setAttribute('data-link', '');
    a.innerHTML = `<span class="icon">${ico}</span> ${label}`;
    if (location.pathname === href) a.classList.add('active');
    if (after) el.parentNode.insertBefore(a, el.nextSibling);
    else el.parentNode.insertBefore(a, el);
}

const interval = setInterval(() => {
    const sidebar = document.querySelector('.sidebar-nav');
    if (!sidebar) return;

    const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
    const isSuperAdmin = typeof State !== 'undefined' && State.user?.role === 'superadmin';

    // Admin: /admin/spaces nach /admin/members
    if (isAdmin && !sidebar.querySelector('a[href="/admin/spaces"]')) {
        const ref = sidebar.querySelector('a[href="/admin/members"]');
        if (ref) insertLink(ref, '/admin/spaces', spacesIcon, 'Spaces', true);
    }

    // Member: /spaces statt /feed (oder daneben)
    if (!isSuperAdmin && !sidebar.querySelector('a[href="/spaces"]')) {
        const feedLink = sidebar.querySelector('a[href="/feed"]');
        if (feedLink) {
            insertLink(feedLink, '/spaces', spacesIcon, 'Spaces', true);
        }
    }
}, 500);
})();
