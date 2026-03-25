<!DOCTYPE html>
<html lang="de" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <meta name="description" content="glulando — Deine KI-Business-Community">
    <meta name="theme-color" content="#07080f">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>glulando — KI Business Navigator</title>
    <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/app.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/member.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/course-wizard.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/member-enhancements.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/member-action-cards.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/admin-members-responsive.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/admin-members-modal-dark.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/admin-integrations-mobile.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/admin-help-center.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/bubble-agent.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/bubble-widgets.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/chat-v3-ui.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/sidebar-autopin.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/mobile-bottom-fix.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/mobile-responsive-patch.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/admin-home-communities.css?v=20260325-v146">
    <link rel="stylesheet" href="/assets/css/member-dashboard-mobile.css?v=20260325-v146">
    <style>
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
        body.ah-active #ba-back-btn,
        body.ah-active #ah-back-btn{display:none!important;visibility:hidden!important;width:0!important;height:0!important;overflow:hidden!important;position:absolute!important;left:-9999px!important;pointer-events:none!important;}
        /* v146: Member Home-Button Hide + Compose pointer-events fix */
        body.gl-member #ah-back-btn{display:none!important;}
        .wfc-compose,.wfc-compose *{pointer-events:auto!important;}
    </style>
    <script>
    (function(){
        var pref = localStorage.getItem('gl_dark');
        if (pref === '0') { document.documentElement.classList.remove('dark'); }
        else { document.documentElement.classList.add('dark'); document.addEventListener('DOMContentLoaded', function(){ document.body.classList.add('dark'); }); if (pref === null) localStorage.setItem('gl_dark', '1'); }
    })();
    </script>
    <script>
    setInterval(function(){document.body.classList.toggle('ah-active',location.pathname==='/admin/home')},80);
    </script>
</head>
<body class="dark">
    <div id="app">
        <div id="app-loading">
            <div class="spinner"></div>
            <p>glulando wird geladen...</p>
        </div>
    </div>
    <script>window.__GLULANDO__ = { apiBase: '/api/v1', version: '4.1.0', env: 'production', debug: false };</script>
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
    })();
    </script>
    <script>
    /* INLINE FIX v146: Home-Button hide fuer Members + Compose-Toggle */
    (function(){
        setInterval(function(){
            if(typeof State==='undefined'||!State.user)return;
            var role=State.user.role;
            var isMember=role!=='admin'&&role!=='superadmin';

            /* Body-Klasse fuer CSS */
            document.body.classList.toggle('gl-member',isMember);

            if(location.pathname!=='/dashboard')return;

            /* 1) Home-Button: ALLES mit "Home" im Text entfernen fuer Members */
            if(isMember){
                document.querySelectorAll('#ah-back-btn').forEach(function(el){el.remove();});
                document.querySelectorAll('button,a').forEach(function(el){
                    if(el.closest('.wa-shell')||el.closest('.wfc-card')||el.closest('.wfc-comp-full'))return;
                    var t=el.textContent.trim();
                    if(t==='Home'||t.indexOf('Home')===0||t.indexOf('KI-Home')>=0){
                        el.style.display='none';
                    }
                });
            }

            /* 2) Compose: sicherstellen dass #wfc-compose-btn klickbar ist */
            var btn=document.getElementById('wfc-compose-btn');
            if(btn&&!btn.dataset.inlineFix){
                btn.dataset.inlineFix='1';
                btn.addEventListener('click',function(e){
                    e.preventDefault();
                    var comp=document.getElementById('wfc-composer');
                    if(!comp)return;
                    var isOpen=comp.style.display==='block';
                    comp.style.display=isOpen?'none':'block';
                    if(!isOpen){
                        var ta=document.getElementById('wfc-ta');
                        if(ta)setTimeout(function(){ta.focus();},50);
                    }
                });
            }
        },250);
    })();
    </script>
</body>
</html>
