<?php
// app.php SPA-Shell — frisches HTML erzwingen (verhindert dass CF/Browser
// die alte Shell mit altem Login-Markup ausliefert).
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <meta name="description" content="glulando — Deine KI-Business-Community">
    <meta name="theme-color" content="#F9FAFB">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <title>glulando — KI Business Navigator</title>
    <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <link rel="manifest" href="/manifest.json">
    <link rel="apple-touch-icon" href="/assets/icons/icon-192.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/app.css?v=20260504-v171">
    <link rel="stylesheet" href="/assets/css/member.css?v=20260504-v171">
    <link rel="stylesheet" href="/assets/css/course-wizard.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/member-enhancements.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/member-action-cards.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/admin-members-responsive.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/admin-members-modal-dark.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/admin-integrations-mobile.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/admin-pages-mobile.css?v=20260502-v003">
    <link rel="stylesheet" href="/assets/css/admin-courses-mobile.css?v=20260421-v001">
    <link rel="stylesheet" href="/assets/css/admin-help-center.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/bubble-agent.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/bubble-panel-light.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/bubble-widgets.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/chat-v3-ui.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/sidebar-autopin.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/mobile-bottom-fix.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/mobile-responsive-patch.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/admin-home-communities.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/member-dashboard-mobile.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/branding-contrast.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/member-rewards.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/course-reward-lock.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/group-coaching.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/niche-finder.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/course-production.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/sales-cta-button.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/member-wa-chat.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/member-wa-desktop.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/member-wa-mobile.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/wa-landscape-scroll.css?v=20260724-v002">
    <link rel="stylesheet" href="/assets/css/member-engage.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/lp-builder.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/webinar-landing.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/content-insights.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/sidebar-light-unified.css?v=20260502-v002">
    <!-- Member Dark Mode: MUSS als letztes CSS laden (ueberschreibt die
         hardcoded Farben der member-wa-*.css). Aktiv nur bei body.dark.
         Teil 2/3 decken die JS-injizierten Bloecke ab (Widgets, Spaces-
         Strip, Fridge-Tool + Rezepte, Kurs-Cards, Erfolgs-Tagebuch,
         Werbelink, Feed-Cards + Kommentare) und nutzen body.dark-Prefix,
         da deren style-Tags spaeter im Head landen. -->
    <link rel="stylesheet" href="/assets/css/member-dark-theme.css?v=20260724-v001">
    <link rel="stylesheet" href="/assets/css/member-dark-theme-2.css?v=20260724-v004">
    <link rel="stylesheet" href="/assets/css/member-dark-theme-3.css?v=20260724-v003">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        /* Lite: immer Light-Mode — kein dunkles html/body */
        html, body { background: #F9FAFB; }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; color: #111827; min-height: 100vh; min-height: 100dvh; }
        body.light-mode, html.light-mode { background: #F9FAFB; }
        body.light-mode { color: #111827; }
        body.admin-light, html:has(body.admin-light) { background: #f0f2f5 !important; color: #1e293b; }
        #gl-loading-overlay { position: fixed; inset: 0; z-index: 2147483647; display: flex; align-items: center; justify-content: center; flex-direction: column; gap: 16px; background: #F9FAFB; transition: opacity 0.25s ease; }
        #gl-loading-overlay .spinner { width: 40px; height: 40px; border: 3px solid #DBEAFE; border-top-color: #1E40AF; border-radius: 50%; animation: glspin 0.8s linear infinite; }
        #gl-loading-overlay p { color: #6B7280; font-size: 14px; margin: 0; }
        @keyframes glspin { to { transform: rotate(360deg); } }
        .modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:1000;display:flex;align-items:center;justify-content:center;padding:16px;}
        .modal{background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:560px;box-shadow:0 25px 50px rgba(0,0,0,0.25);}
        .modal-header{padding:16px 20px;border-bottom:1px solid var(--border,#E5E7EB);display:flex;justify-content:space-between;align-items:center;}
        .modal-body{padding:16px 20px;}
        .modal-footer{padding:12px 20px;border-top:1px solid var(--border,#E5E7EB);display:flex;justify-content:flex-end;gap:8px;}
        body.dark .modal{background:#1E293B;}
        .modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:1000;display:flex;align-items:center;justify-content:center;padding:16px;}
        .modal-backdrop.hidden{display:none;}
        .modal-content{background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:560px;max-height:90vh;overflow-y:auto;box-shadow:0 25px 50px rgba(0,0,0,0.25);}
        body.dark .modal-content{background:#1E293B;}
        .flex-row-reverse{flex-direction:row-reverse;}
        #ba-pin-btn{display:none!important;}
        body.ah-active #ba-back-btn,body.ah-active #ah-back-btn{display:none!important;visibility:hidden!important;width:0!important;height:0!important;overflow:hidden!important;position:absolute!important;left:-9999px!important;pointer-events:none!important;}
        body.gl-dash .topbar{display:none!important;}body.gl-dash .sidebar{display:none!important;}body.gl-dash .sidebar-backdrop{display:none!important;}body.gl-dash #ah-back-btn{display:none!important;}body.gl-dash #ba-back-btn{display:none!important;}body.gl-dash #ba-feature-wrap{display:none!important;}body.gl-dash .page-content{padding:0!important;margin:0!important;height:100vh!important;height:100dvh!important;overflow:hidden!important;}body.gl-dash .main-content{margin:0!important;padding:0!important;}
        body.sa-active .ba-home{display:none!important;height:0!important;overflow:hidden!important;}
        body.sa-active #ba-feature-wrap{display:none!important;}
        body.sa-active #ba-back-btn{display:none!important;}
        body.sa-active .ba-circle{display:none!important;}
        body.sa-active .ba-panel{display:none!important;}
        body.sa-active .bubble-toggle{display:none!important;}
        body.sa-active .ba-topbar-home{display:none!important;}
        body.sa-active .ba-input-wrap{display:none!important;}
        body.sa-active .ba-home-top{display:none!important;}
        body.sa-active .ba-quick-menu{display:none!important;}
    </style>
    <script>
    /* Dark-Mode-Handling im Head, vor jedem CSS-Render.
       Admin/SuperAdmin: Dark bleibt hart deaktiviert (CSS dort nicht
       dark-faehig -> dunkle .sidebar 260px + Layout-Bruch).
       Member-Community: hat seit 24.07.2026 einen eigenen Umschalter
       (member-dark-toggle.js). Dessen Praeferenz liegt in
       'gl_member_dark' und wird hier sofort angewandt, damit beim
       Reload kein heller Blitz entsteht (FOUC). */
    (function(){
        var isAdmin = location.pathname.indexOf('/admin') === 0
                   || location.pathname.indexOf('/superadmin') === 0;
        var memberDark = false;
        try { memberDark = localStorage.getItem('gl_member_dark') === '1'; } catch(e){}

        if (memberDark && !isAdmin) {
            document.documentElement.classList.remove('light-mode');
            document.addEventListener('DOMContentLoaded', function(){
                document.body.classList.add('dark');
            });
        } else {
            document.documentElement.classList.remove('dark');
            document.documentElement.classList.add('light-mode');
        }
        try { localStorage.setItem('gl_dark', '0'); } catch(e){}
    })();
    </script>
    <script>
    // Cache-Reset v13-light-mode-fix (08.05.2026): Force light mode + dark mode kill
    (function(){
        var CV = 'gl-v13-light-mode-fix';
        if (localStorage.getItem('gl_cache_v') === CV) return;
        localStorage.setItem('gl_cache_v', CV);
        var tasks = [];
        if ('caches' in window) {
            tasks.push(caches.keys().then(function(keys){
                return Promise.all(keys.map(function(k){ return caches.delete(k); }));
            }));
        }
        if ('serviceWorker' in navigator) {
            tasks.push(navigator.serviceWorker.getRegistrations().then(function(regs){
                return Promise.all(regs.map(function(r){ return r.unregister(); }));
            }));
        }
        Promise.all(tasks).finally(function(){ location.reload(); });
    })();
    </script>
    <script>
    (function(){
        function sync(){
            if(!document.body) return;
            document.body.classList.toggle('ah-active',location.pathname==='/admin/home');
            document.body.classList.toggle('gl-dash',location.pathname==='/dashboard');
            document.body.classList.toggle('sa-active',location.pathname.indexOf('/superadmin')===0);
        }
        document.addEventListener('DOMContentLoaded', sync);
        setInterval(sync, 500);
    })();
    </script>
</head>
<body>
    <!-- Loading-Overlay: ueberlagert SPA bis 'gl-ready' Event (boot-final-resolve.js v2.3) -->
    <div id="gl-loading-overlay" aria-hidden="true">
        <div class="spinner"></div>
        <p>glulando wird geladen...</p>
    </div>
    <div id="app" style="opacity:0!important;visibility:hidden!important;pointer-events:none!important"></div>
    <script>
    (function(){
        var revealed = false;
        function reveal(){
            if (revealed) return; revealed = true;
            var app = document.getElementById('app');
            if (app) app.removeAttribute('style');
            document.body.classList.add('gl-ready');
            var ov = document.getElementById('gl-loading-overlay');
            if (ov) {
                ov.style.transition = 'opacity 0.25s ease';
                ov.style.opacity = '0';
                ov.style.pointerEvents = 'none';
                setTimeout(function(){ if (ov.parentNode) ov.parentNode.removeChild(ov); }, 320);
            }
        }
        document.addEventListener('gl-ready', reveal, { once: true });
        setTimeout(reveal, 4000);
    })();
    </script>
    <script>window.__GLULANDO__ = { apiBase: '/api/v1', version: '4.3.0-lite', env: 'production', debug: false, turnstileSiteKey: '<?php echo addslashes((string)(getenv("TURNSTILE_SITE_KEY") ?: "")); ?>' };</script>
    <script>
    (function(){
        fetch('/assets/js/scripts.json?_=' + Date.now())
            .then(function(r){ return r.json(); })
            .then(function(manifest){
                var v = manifest.version || Date.now();
                manifest.scripts.forEach(function(file){
                    var s = document.createElement('script');
                    s.src = '/assets/js/' + file + '?v=' + v;
                    s.async = false;
                    document.body.appendChild(s);
                });
            })
            .catch(function(err){ console.error('Script-Manifest konnte nicht geladen werden:', err); });
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/sw.js').then(function(reg) { reg.update(); }).catch(function(){});
        }
    })();
    </script>
</body>
</html>
