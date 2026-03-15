/**
 * glulando SPA — Sidebar Patches v23
 * v23: SuperAdmin Sidebar KOMPLETT neu strukturiert (6 Kategorien, alle 16 Seiten)
 *      + Community-Zugang für SA (Tenant 0)
 * v22: SuperAdmin Telefonie → /superadmin/telephony (2-Stufen-Architektur)
 * v21: Telefonie Sidebar-Link (Admin) + Dashboard Discovery Widget
 */

const _sidebarPatchInterval = setInterval(() => {
    const sidebar = document.querySelector('.sidebar-nav');
    if (!sidebar) return;

    const isSuperAdmin = typeof State !== 'undefined' && State.user?.role === 'superadmin';
    const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
    const cur = location.pathname;

    // ═══════════════════════════════════════════════════
    // SUPERADMIN: Sidebar komplett ersetzen (v23)
    // 6 Kategorien: Plattform, Infrastruktur, Compliance, Tools, Meine WebApp, Community
    // ═══════════════════════════════════════════════════
    if (isSuperAdmin) {
        if (sidebar.dataset.saV23) {
            // Nur active-State updaten, nicht nochmal ersetzen
            sidebar.querySelectorAll('a[data-link]').forEach(a => {
                const href = a.getAttribute('href');
                const isActive = href === cur || (href.length > 1 && cur.startsWith(href) &&
                    !['a[href]'].some(() => Object.keys(typeof Router !== 'undefined' ? Router.routes : {}).some(r => r !== href && r.startsWith(href) && cur.startsWith(r))));
                a.classList.toggle('active', isActive);
            });
            return;
        }
        sidebar.dataset.saV23 = '1';

        const nav = (href, ico, label) => {
            const active = href === cur || (href.length > 1 && cur.startsWith(href));
            return `<a href="${href}" data-link class="${active ? 'active' : ''}"><span class="icon">${ico}</span> ${label}</a>`;
        };

        const ic = {
            chart: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
            users: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>',
            globe: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/></svg>',
            dollar: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>',
            credit: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v12M8 10h8M8 14h8"/></svg>',
            file: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>',
            plug: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"/><path d="M8 12h8M12 8v8"/></svg>',
            headset: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 18v-6a9 9 0 0118 0v6"/><path d="M21 19a2 2 0 01-2 2h-1a2 2 0 01-2-2v-3a2 2 0 012-2h3zM3 19a2 2 0 002 2h1a2 2 0 002-2v-3a2 2 0 00-2-2H3z"/></svg>',
            zap: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
            shield: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>',
            share: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>',
            list: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>',
            video: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>',
            settings: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>',
            admin: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
            home: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12l9-9 9 9"/><path d="M9 21V9h6v12"/></svg>',
            chat: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>',
            book: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>',
            robot: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="10" rx="2"/><path d="M12 11V3"/><circle cx="12" cy="3" r="1"/><path d="M7 15h.01M17 15h.01M7 19h10"/></svg>',
        };

        sidebar.innerHTML = `
            <div class="sidebar-section"><span><span class="icon">${ic.zap}</span> PLATTFORM</span></div>
            ${nav('/superadmin', ic.chart, 'Dashboard')}
            ${nav('/superadmin/tenants', ic.users, 'Kunden')}
            ${nav('/superadmin/webapps', ic.globe, 'WebApps')}
            ${nav('/superadmin/revenue', ic.dollar, 'Revenue')}
            ${nav('/superadmin/credits', ic.credit, 'Credits')}
            ${nav('/superadmin/contracts', ic.file, 'Vertraege')}

            <div class="sidebar-section"><span><span class="icon">${ic.globe}</span> INFRASTRUKTUR</span></div>
            ${nav('/superadmin/domains', ic.globe, 'Domains')}
            ${nav('/superadmin/providers', ic.plug, 'Provider-Katalog')}
            ${nav('/superadmin/telephony', ic.headset, 'Telefonie')}
            ${nav('/superadmin/launch', ic.zap, 'Launch-Check')}

            <div class="sidebar-section"><span><span class="icon">${ic.shield}</span> COMPLIANCE</span></div>
            ${nav('/superadmin/affiliates', ic.share, 'Affiliates')}
            ${nav('/superadmin/compliance', ic.shield, 'DSGVO')}
            ${nav('/superadmin/audit', ic.list, 'Audit-Log')}

            <div class="sidebar-section"><span><span class="icon">${ic.headset}</span> TOOLS</span></div>
            ${nav('/superadmin/support', ic.headset, 'Support-Center')}
            ${nav('/superadmin/tutorial-videos', ic.video, 'Tutorials')}
            ${nav('/superadmin/settings', ic.settings, 'Einstellungen')}

            <div class="sidebar-section"><span><span class="icon">${ic.admin}</span> MEINE WEBAPP</span></div>
            ${nav('/admin', ic.chart, 'Admin-Panel')}
            ${nav('/admin/integrations', ic.plug, 'Integrationen')}
            ${nav('/admin/credits', ic.credit, 'Marge-Kalkulator')}
            ${nav('/admin/rag', ic.robot, 'Wissensdatenbank')}
            ${nav('/admin/agent-tools', ic.robot, 'Agent-Tools')}

            <div class="sidebar-section"><span><span class="icon">${ic.home}</span> COMMUNITY</span></div>
            ${nav('/dashboard', ic.home, 'Dashboard')}
            ${nav('/chat', ic.chat, 'KI-Coach')}
            ${nav('/feed', ic.users, 'Community')}
            ${nav('/courses', ic.book, 'Kurse')}
        `;
        return;
    }

    // ═══════════════════════════════════════════════════
    // ADMIN + MEMBER: Sidebar Patches (wie bisher)
    // ═══════════════════════════════════════════════════
    if (isAdmin && !sidebar.querySelector('a[href="/admin/upgrade"]')) {
        const dashRef = sidebar.querySelector('a[href="/admin"]') || sidebar.querySelector('a[href="/admin/dashboard"]');
        if (dashRef) insertLink(dashRef, '/admin/upgrade', upgradeIcon(), 'Plan & Features', true);
    }
    if (!sidebar.querySelector('a[href="/admin/landing-pages"]')) {
        const ref = sidebar.querySelector('a[href="/admin/vsls"]') || sidebar.querySelector('a[href="/admin/webinars"]') || sidebar.querySelector('a[href="/admin/courses"]');
        if (ref) insertLink(ref, '/admin/landing-pages', pageIcon(), 'Landing Pages', true);
    }
    if (isAdmin && !sidebar.querySelector('a[href="/admin/quizzes"]')) {
        const ref = sidebar.querySelector('a[href="/admin/courses"]');
        if (ref) insertLink(ref, '/admin/quizzes', quizIcon(), 'Quizze', true);
    }
    if (isAdmin && !sidebar.querySelector('a[href="/admin/gamification"]')) {
        const ref = sidebar.querySelector('a[href="/admin/analytics"]') || sidebar.querySelector('a[href="/admin/support"]');
        if (ref) insertLink(ref, '/admin/gamification', trophyIcon(), 'Gamification', true);
    }
    if (!sidebar.querySelector('a[href="/admin/content"]')) {
        const ref = sidebar.querySelector('a[href="/admin/gamification"]') || sidebar.querySelector('a[href="/admin/analytics"]');
        if (ref) insertLink(ref, '/admin/content', calendarIcon(), 'ContentFlow', true);
    }
    if (isAdmin && !sidebar.querySelector('a[href="/admin/coaching"]')) {
        const ref = sidebar.querySelector('a[href="/admin/booking"]') || sidebar.querySelector('a[href="/admin/support"]');
        if (ref) insertLink(ref, '/admin/coaching', headsetIcon(), '1:1 Coaching', true);
    }
    if (isAdmin && !sidebar.querySelector('a[href="/admin/group-coaching"]')) {
        const ref = sidebar.querySelector('a[href="/admin/coaching"]') || sidebar.querySelector('a[href="/admin/booking"]') || sidebar.querySelector('a[href="/admin/support"]');
        if (ref) insertLink(ref, '/admin/group-coaching', groupIcon(), 'Gruppen-Coaching', true);
    }
    if (isAdmin && !sidebar.querySelector('a[href="/admin/telephony"]')) {
        const ref = sidebar.querySelector('a[href="/admin/group-coaching"]') || sidebar.querySelector('a[href="/admin/coaching"]') || sidebar.querySelector('a[href="/admin/booking"]');
        if (ref) insertLink(ref, '/admin/telephony', phoneIcon(), 'Telefonie', true);
    }
    if (!sidebar.querySelector('a[href="/admin/skills"]')) {
        const ref = sidebar.querySelector('a[href="/admin/content"]') || sidebar.querySelector('a[href="/admin/analytics"]');
        if (ref) insertLink(ref, '/admin/skills', brainIcon(), 'Skill Builder', true);
    }
    if (isAdmin && !sidebar.querySelector('a[href="/admin/rag"]')) {
        const ref = sidebar.querySelector('a[href="/admin/skills"]') || sidebar.querySelector('a[href="/admin/content"]');
        if (ref) insertLink(ref, '/admin/rag', dbIcon(), 'Wissensdatenbank', true);
    }
    if (!sidebar.querySelector('a[href="/admin/credits"]')) {
        const ref = sidebar.querySelector('a[href="/admin/rag"]') || sidebar.querySelector('a[href="/admin/skills"]') || sidebar.querySelector('a[href="/admin/analytics"]');
        if (ref) insertLink(ref, '/admin/credits', creditIcon(), 'Credits & Marge', true);
    }
    if (!sidebar.querySelector('a[href="/admin/integrations"]')) {
        const ref = sidebar.querySelector('a[href="/admin/credits"]') || sidebar.querySelector('a[href="/admin/skills"]');
        if (ref) insertLink(ref, '/admin/integrations', plugIcon(), 'API-Integrationen', true);
    }
    if (!sidebar.querySelector('a[href="/admin/agent-tools"]')) {
        const ref = sidebar.querySelector('a[href="/admin/integrations"]') || sidebar.querySelector('a[href="/admin/credits"]');
        if (ref) insertLink(ref, '/admin/agent-tools', robotIcon(), 'Agent-Tools', true);
    }
    if (isAdmin && !sidebar.querySelector('a[href="/admin/tools"]')) {
        const ref = sidebar.querySelector('a[href="/admin/agent-tools"]') || sidebar.querySelector('a[href="/admin/integrations"]');
        if (ref) insertLink(ref, '/admin/tools', wrenchIcon(), 'Tool Generator', true);
    }
    if (!isAdmin && !sidebar.querySelector('a[href="/rewards"]')) {
        const ref = sidebar.querySelector('a[href="/credits"]') || sidebar.querySelector('a[href="/courses"]');
        if (ref) insertLink(ref, '/rewards', trophyIcon(), 'Rewards', true);
    }
    if (!isAdmin && !sidebar.querySelector('a[href="/coaching"]')) {
        const ref = sidebar.querySelector('a[href="/support"]') || sidebar.querySelector('a[href="/credits"]');
        if (ref) insertLink(ref, '/coaching', headsetIcon(), '1:1 Coaching');
    }
    if (!isAdmin && !sidebar.querySelector('a[href="/group-coaching"]')) {
        const ref = sidebar.querySelector('a[href="/coaching"]') || sidebar.querySelector('a[href="/support"]') || sidebar.querySelector('a[href="/credits"]');
        if (ref) insertLink(ref, '/group-coaching', groupIcon(), 'Gruppen-Coaching', true);
    }
    if (!sidebar.querySelector('a[href="/crm"]')) {
        const ref = sidebar.querySelector('a[href="/admin/booking"]');
        if (ref) insertLink(ref, '/crm', targetIcon(), 'SmartCRM');
    }
    if (isAdmin && !sidebar.dataset.lockChecked) {
        sidebar.dataset.lockChecked = '1';
        applyFeatureLocks(sidebar);
    }
    sidebar.querySelectorAll('a[data-link]').forEach(a => {
        const href = a.getAttribute('href');
        if (href === cur || (href.length > 1 && cur.startsWith(href))) a.classList.add('active');
    });
}, 500);

async function applyFeatureLocks(sidebar) {
    if (typeof PlanCheck === 'undefined') return;
    const data = await PlanCheck.loadFeatures();
    if (!data?.groups) return;
    const routeFeatureMap = {
        '/admin/content': 'contentflow', '/admin/domains': 'custom_domain',
        '/admin/rag': 'rag_knowledge', '/crm': 'smart_crm', '/admin/booking': 'smart_booking',
    };
    const allFeatures = {};
    for (const g of data.groups) { for (const f of g.features) { allFeatures[f.feature] = f; } }
    for (const [route, feature] of Object.entries(routeFeatureMap)) {
        const f = allFeatures[feature];
        if (!f || f.enabled) continue;
        const link = sidebar.querySelector(`a[href="${route}"]`);
        if (!link || link.querySelector('.lock-badge')) continue;
        const badge = document.createElement('span');
        badge.className = 'lock-badge'; badge.textContent = '🔒';
        badge.style.cssText = 'margin-left:auto;font-size:12px;opacity:0.5;';
        link.style.cssText += ';display:flex;align-items:center;';
        link.appendChild(badge);
        link.addEventListener('click', async (e) => {
            const allowed = await PlanCheck.requireFeature(feature);
            if (!allowed) { e.preventDefault(); e.stopPropagation(); }
        });
    }
}

function insertLink(beforeEl, href, iconSvg, label, after = false) {
    const a = document.createElement('a');
    a.href = href; a.setAttribute('data-link', '');
    a.innerHTML = `<span class="icon">${iconSvg}</span> ${label}`;
    if (after && beforeEl) beforeEl.parentNode.insertBefore(a, beforeEl.nextSibling);
    else if (beforeEl) beforeEl.parentNode.insertBefore(a, beforeEl);
}

function calendarIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>'; }
function brainIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2a7 7 0 0 0-7 7c0 3 2 5 4 6v3h6v-3c2-1 4-3 4-6a7 7 0 0 0-7-7z"/><line x1="9" y1="21" x2="15" y2="21"/></svg>'; }
function targetIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>'; }
function pageIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>'; }
function creditIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><line x1="12" y1="6" x2="12" y2="8"/><line x1="12" y1="16" x2="12" y2="18"/></svg>'; }
function plugIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"/><path d="M8 12h8"/><path d="M12 8v8"/></svg>'; }
function robotIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="10" rx="2"/><path d="M12 11V3"/><circle cx="12" cy="3" r="1"/><path d="M7 15h.01M17 15h.01M7 19h10"/></svg>'; }
function headsetIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 18v-6a9 9 0 0118 0v6"/><path d="M21 19a2 2 0 01-2 2h-1a2 2 0 01-2-2v-3a2 2 0 012-2h3zM3 19a2 2 0 002 2h1a2 2 0 002-2v-3a2 2 0 00-2-2H3z"/></svg>'; }
function groupIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>'; }
function quizIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3"/><circle cx="12" cy="17" r=".5"/></svg>'; }
function dbIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>'; }
function upgradeIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>'; }
function trophyIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9H4.5a2.5 2.5 0 010-5H6"/><path d="M18 9h1.5a2.5 2.5 0 000-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20 17 22"/><path d="M18 2H6v7a6 6 0 0012 0V2z"/></svg>'; }
function wrenchIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>'; }
function phoneIcon() { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72 12.84 12.84 0 00.7 2.81 2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45 12.84 12.84 0 002.81.7A2 2 0 0122 16.92z"/></svg>'; }

// ── Layout.hideShell / showShell ───────
if (typeof Layout !== 'undefined') {
    Layout.hideShell = function () {
        const sidebar = document.querySelector('.sidebar');
        const topbar  = document.querySelector('.topbar');
        const main    = document.querySelector('.main-content');
        if (sidebar) sidebar.style.display = 'none';
        if (topbar)  topbar.style.display  = 'none';
        if (main) { main.style.padding='0';main.style.margin='0';main.style.marginLeft='0';main.style.paddingTop='0';main.style.height='100dvh';main.style.maxHeight='100dvh';main.style.overflow='hidden';main.style.position='fixed';main.style.inset='0'; }
    };
    Layout.showShell = function () {
        const sidebar = document.querySelector('.sidebar');
        const topbar  = document.querySelector('.topbar');
        const main    = document.querySelector('.main-content');
        if (sidebar) sidebar.style.display = '';
        if (topbar)  topbar.style.display  = '';
        if (main) { main.style.padding='';main.style.margin='';main.style.marginLeft='';main.style.paddingTop='';main.style.height='';main.style.maxHeight='';main.style.overflow='';main.style.position='';main.style.inset=''; }
    };
}

// ── Fallback-Routes ─────────────────────────────────────────
if (typeof Router !== 'undefined') {
    Router.add('/admin/crm', async (p, el) => {
        Layout.setTitle('SmartCRM');
        if (typeof PageCRM === 'function') await PageCRM(p, el);
        else el.innerHTML = '<div class="empty-state"><div class="icon">🎯</div><h3>SmartCRM</h3></div>';
    }, { auth: true, admin: true });

    Router.add('/admin/telephony', async (p, el) => {
        Layout.setTitle('KI-Telefonie');
        el.innerHTML = '<h1 class="page-title">📞 KI-Telefonie</h1><div id="tel-page-area"></div>';
        if (typeof renderTelephony === 'function') renderTelephony(document.getElementById('tel-page-area'));
        else el.innerHTML += '<div class="empty-state"><div class="icon">📞</div><h3>Telefonie-Modul wird geladen...</h3></div>';
    }, { auth: true, admin: true });
}

// ── Dashboard Telefonie-Widget ──────────────────────────────
const _telDashboardInterval = setInterval(() => {
    if (location.pathname !== '/admin') return;
    const grid = document.querySelector('#admin-area .kpi-grid:last-of-type');
    if (!grid || grid.dataset.telWidget) return;
    grid.dataset.telWidget = '1';
    (async () => {
        const cfg = await API.get('/admin/telephony/config');
        const card = document.createElement('a');
        card.href = '/admin/telephony'; card.setAttribute('data-link', '');
        card.className = 'card'; card.style.textDecoration = 'none';
        if (cfg?.available) {
            card.innerHTML = `<div class="card-body flex items-center gap-3"><span style="font-size:20px;">📞</span><div><div class="font-semibold">KI-Telefonie</div><div class="text-sm" style="color:var(--success);">✅ Verfügbar</div></div></div>`;
        } else {
            card.innerHTML = `<div class="card-body flex items-center gap-3"><span style="font-size:20px;">📞</span><div><div class="font-semibold">KI-Telefonie</div><div class="text-sm text-muted">Vom Betreiber noch nicht aktiviert</div></div></div>`;
        }
        grid.appendChild(card);
    })();
}, 1000);
