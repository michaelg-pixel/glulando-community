<!DOCTYPE html>
<html lang="de" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <meta name="description" content="glulando — Deine KI-Business-Community">
    <meta name="theme-color" content="#1E40AF">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>glulando — KI Business Navigator</title>
    <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <link rel="manifest" href="/manifest.json">
    <link rel="apple-touch-icon" href="/assets/icons/icon-192.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/app.css?v=20260413-v168" onload="document.documentElement.style.opacity='1'">
    <link rel="stylesheet" href="/assets/css/member.css?v=20260413-v168">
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
    <link rel="stylesheet" href="/assets/css/member-engage.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/lp-builder.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/webinar-landing.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/content-insights.css?v=20260413-v168">
    <link rel="stylesheet" href="/assets/css/sidebar-light-unified.css?v=20260502-v002">
    <style>
        html { opacity: 0; transition: opacity 0.12s ease; }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; background: #F9FAFB; color: #111827; }
        #app-loading { display: flex; align-items: center; justify-content: center; min-height: 100vh; min-height: 100dvh; flex-direction: column; gap: 16px; }
        #app-loading .spinner { width: 40px; height: 40px; border: 3px solid #DBEAFE; border-top-color: #1E40AF; border-radius: 50%; animation: spin 0.8s linear infinite; }
        #app-loading p { color: #6B7280; font-size: 14px; }
        @keyframes spin { to { transform: rotate(360deg); } }
        body.dark { background: #0F172A; color: #E2E8F0; }
        body.dark #app-loading .spinner { border-color: #1E3A5F; border-top-color: #3B82F6; }
        body.dark #app-loading p { color: #94A3B8; }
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
    (function(){
        var pref = localStorage.getItem('gl_dark');
        if (pref === '0') { document.documentElement.classList.remove('dark'); }
        else { document.documentElement.classList.add('dark'); document.addEventListener('DOMContentLoaded', function(){ document.body.classList.add('dark'); }); if (pref === null) localStorage.setItem('gl_dark', '1'); }
        setTimeout(function(){ document.documentElement.style.opacity = '1'; }, 3000);
    })();
    </script>
    <script>
    // Cache-Reset v9-lite (30.04.2026 — LITE-CLEANUP): HARTER Reset
    // Bump auf v9-lite zwingt Browser zu komplettem SW+Cache-Reset
    // Behebt: share-modal.js Cache-Geist, alte Bubble-JS-Refs, etc.
    (function(){
        var CV = 'gl-v9-lite';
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
        Promise.all(tasks).finally(function(){
            // Hard-Reload nach Kill — garantiert frische app.js etc.
            location.reload();
        });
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
<body class="dark">
    <div id="app">
        <div id="app-loading">
            <div class="spinner"></div>
            <p>glulando wird geladen...</p>
        </div>
    </div>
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
