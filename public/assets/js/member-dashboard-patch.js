/**
 * glulando — Member Dashboard Patch v1.1
 * - Kein Sidebar/Menü auf /dashboard (rendert OHNE Layout.shell)
 * - Einstellungen-Button → /profile
 * - Topbar nur mit Logout + Dark-Toggle
 * - Mobil optimiert
 */
(function() {
if (typeof Router === 'undefined') return;

/* CSS */
var style = document.createElement('style');
style.id = 'member-dash-patch-css';
style.textContent = [
    '.gl-dash-wrap{min-height:100vh;min-height:100dvh;background:var(--bg,#F9FAFB)}',
    '.dark .gl-dash-wrap{background:#0F172A}',
    '.gl-dash-top{display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid var(--border,#e2e8f0)}',
    '.dark .gl-dash-top{border-color:rgba(255,255,255,0.06)}',
    '.gl-dash-logo{font-size:18px;font-weight:700;color:var(--text,#111)}',
    '.gl-dash-logo span{color:#1E40AF}',
    '.dark .gl-dash-logo{color:#fff}',
    '.gl-dash-top-right{display:flex;align-items:center;gap:8px}',
    '.gl-dash-topbtn{padding:6px 12px;border-radius:8px;border:1px solid var(--border,#e2e8f0);background:transparent;color:var(--text,#334155);font-size:13px;cursor:pointer;display:flex;align-items:center;gap:4px;transition:all .15s}',
    '.gl-dash-topbtn:hover{border-color:var(--primary,#1E40AF);color:var(--primary,#1E40AF)}',
    '.dark .gl-dash-topbtn{border-color:rgba(255,255,255,0.1);color:#ccc}',
    '.gl-dash-body{max-width:640px;margin:0 auto;padding:24px 16px}',
    '.gl-dash-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:12px}',
    '.gl-dash-greeting{font-size:22px;font-weight:700;margin:0;line-height:1.3}',
    '.gl-dash-subtitle{font-size:14px;color:var(--text-muted,#6B7280);margin:4px 0 0}',
    '.gl-dash-settings{display:flex;align-items:center;gap:6px;padding:8px 16px;border-radius:10px;border:1px solid var(--border,#e2e8f0);background:var(--bg-secondary,#f8fafc);color:var(--text,#334155);font-size:13px;font-weight:500;cursor:pointer;transition:all .2s;text-decoration:none}',
    '.gl-dash-settings:hover{border-color:var(--primary,#1E40AF);color:var(--primary,#1E40AF);transform:translateY(-1px)}',
    '.gl-dash-settings svg{width:16px;height:16px}',
    '.dark .gl-dash-settings{background:rgba(255,255,255,0.06);border-color:rgba(255,255,255,0.1);color:#ccc}',
    '.gl-dash-quick{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:24px}',
    '@media(max-width:400px){.gl-dash-quick{grid-template-columns:1fr}}',
    '.gl-dash-qbtn{display:flex;align-items:center;gap:10px;padding:14px 16px;border-radius:12px;border:1px solid var(--border,#e2e8f0);background:var(--bg-card,#fff);cursor:pointer;transition:all .2s;text-decoration:none;color:var(--text,#334155)}',
    '.gl-dash-qbtn:hover{border-color:var(--primary,#1E40AF);transform:translateY(-2px);box-shadow:0 4px 12px rgba(0,0,0,.08)}',
    '.dark .gl-dash-qbtn{background:rgba(255,255,255,0.04);border-color:rgba(255,255,255,0.08);color:#e0e0e0}',
    '.gl-dash-qicon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0}',
    '.gl-dash-qlabel{font-size:14px;font-weight:600}',
    '.gl-dash-qdesc{font-size:12px;color:var(--text-muted,#6B7280);margin-top:2px}',
    '.gl-dash-kpi{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:12px;margin-bottom:24px}',
    '.gl-dash-kpi-card{padding:16px;border-radius:12px;border:1px solid var(--border,#e2e8f0);background:var(--bg-card,#fff);text-align:center}',
    '.dark .gl-dash-kpi-card{background:rgba(255,255,255,0.04);border-color:rgba(255,255,255,0.08)}',
    '.gl-dash-kpi-val{font-size:28px;font-weight:700;line-height:1.2}',
    '.gl-dash-kpi-lbl{font-size:12px;color:var(--text-muted,#6B7280);margin-top:4px}'
].join('\n');
document.head.appendChild(style);

/* Eigene Topbar ohne Sidebar */
function dashTopbar() {
    return '<div class="gl-dash-top">' +
        '<div class="gl-dash-logo"><span>glu</span>lando</div>' +
        '<div class="gl-dash-top-right">' +
            '<button class="gl-dash-topbtn" id="gl-dash-dark" title="Dark Mode">&#9681;</button>' +
            '<button class="gl-dash-topbtn" id="gl-dash-logout">' + (State.isGuest ? 'Registrieren' : 'Logout') + '</button>' +
        '</div>' +
    '</div>';
}

/* Route Override — auth:false damit kein Layout.shell() */
Router.add('/dashboard', async function(params, el) {
    /* Auth-Check manuell */
    if (!State.token) { Router.navigate('/login', true); return; }

    var u = State.user;
    var hour = new Date().getHours();
    var greet = hour < 12 ? 'Guten Morgen' : hour < 18 ? 'Hallo' : 'Guten Abend';

    el.innerHTML =
        '<div class="gl-dash-wrap">' +
            dashTopbar() +
            '<div class="gl-dash-body">' +
                '<div class="gl-dash-header">' +
                    '<div>' +
                        '<h1 class="gl-dash-greeting">' + greet + ', ' + H.esc(H.userName(u)) + '! &#128075;</h1>' +
                        '<p class="gl-dash-subtitle">Was m&ouml;chtest du heute erreichen?</p>' +
                    '</div>' +
                    '<a href="/profile" data-link class="gl-dash-settings">' +
                        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>' +
                        'Einstellungen' +
                    '</a>' +
                '</div>' +
                '<div id="gl-dash-kpis" class="gl-dash-kpi">' +
                    '<div class="gl-dash-kpi-card" style="height:70px;opacity:.5"></div>' +
                    '<div class="gl-dash-kpi-card" style="height:70px;opacity:.5"></div>' +
                '</div>' +
                '<div class="gl-dash-quick">' +
                    '<a href="/chat" data-link class="gl-dash-qbtn">' +
                        '<div class="gl-dash-qicon" style="background:linear-gradient(135deg,#3B82F6,#1E40AF);color:#fff;">&#129302;</div>' +
                        '<div><div class="gl-dash-qlabel">KI-Coach</div><div class="gl-dash-qdesc">Chat starten</div></div>' +
                    '</a>' +
                    '<a href="/feed" data-link class="gl-dash-qbtn">' +
                        '<div class="gl-dash-qicon" style="background:linear-gradient(135deg,#8B5CF6,#6D28D9);color:#fff;">&#128101;</div>' +
                        '<div><div class="gl-dash-qlabel">Community</div><div class="gl-dash-qdesc">Feed &amp; Austausch</div></div>' +
                    '</a>' +
                    '<a href="/courses" data-link class="gl-dash-qbtn">' +
                        '<div class="gl-dash-qicon" style="background:linear-gradient(135deg,#10B981,#059669);color:#fff;">&#128218;</div>' +
                        '<div><div class="gl-dash-qlabel">Kurse</div><div class="gl-dash-qdesc">Weiterlernen</div></div>' +
                    '</a>' +
                    '<a href="/credits" data-link class="gl-dash-qbtn">' +
                        '<div class="gl-dash-qicon" style="background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;">&#128142;</div>' +
                        '<div><div class="gl-dash-qlabel">Credits</div><div class="gl-dash-qdesc">Guthaben</div></div>' +
                    '</a>' +
                '</div>' +
            '</div>' +
        '</div>';

    /* Events */
    document.getElementById('gl-dash-dark')?.addEventListener('click', function() {
        State.darkMode = !State.darkMode;
        document.body.classList.toggle('dark', State.darkMode);
        document.documentElement.classList.toggle('dark', State.darkMode);
        localStorage.setItem('gl_dark', State.darkMode ? '1' : '0');
    });
    document.getElementById('gl-dash-logout')?.addEventListener('click', function() {
        if (State.isGuest) { Auth.clearState(); Router.navigate('/register', true); }
        else Auth.logout();
    });

    /* KPIs laden */
    try {
        var res = await Promise.all([API.get('/credits/balance'), API.get('/webapp/stats')]);
        var balance = res[0], stats = res[1];
        var kpiArea = document.getElementById('gl-dash-kpis');
        if (kpiArea) {
            kpiArea.innerHTML =
                '<div class="gl-dash-kpi-card"><div class="gl-dash-kpi-val">' + (balance?.balance ?? 0) + '</div><div class="gl-dash-kpi-lbl">Credits</div></div>' +
                '<div class="gl-dash-kpi-card"><div class="gl-dash-kpi-val">' + (stats?.posts_count ?? 0) + '</div><div class="gl-dash-kpi-lbl">Beitr&auml;ge</div></div>';
        }
    } catch(e) {}

}, { auth: false }); /* auth:false → kein Layout.shell(), kein Sidebar */

/* /settings Route → redirect zu /profile */
Router.add('/settings', function() {
    Router.navigate('/profile', true);
}, { auth: true });

})();
