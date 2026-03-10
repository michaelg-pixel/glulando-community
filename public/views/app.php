<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="description" content="glulando — Deine KI-Business-Community">
    <meta name="theme-color" content="#1E40AF">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>glulando — KI Business Navigator</title>
    <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/app.css?v=20260310-v109">
    <link rel="stylesheet" href="/assets/css/member.css?v=20260310-v109">
    <link rel="stylesheet" href="/assets/css/course-wizard.css?v=20260310-v109">
    <link rel="stylesheet" href="/assets/css/member-enhancements.css?v=20260310-v109">
    <link rel="stylesheet" href="/assets/css/member-action-cards.css?v=20260310-v109">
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
    </style>
    <script>if(localStorage.getItem('gl_dark')==='1'){document.documentElement.classList.add('dark');document.addEventListener('DOMContentLoaded',function(){document.body.classList.add('dark')})}</script>
</head>
<body>
    <div id="app">
        <div id="app-loading">
            <div class="spinner"></div>
            <p>glulando wird geladen...</p>
        </div>
    </div>
    <script>window.__GLULANDO__ = { apiBase: '/api/v1', version: '3.24.0', env: 'production', debug: false };</script>
    <script src="/assets/js/app.js?v=20260310-v109"></script>
    <script src="/assets/js/guest-mode.js?v=20260310-v109"></script>
    <script src="/assets/js/pages.js?v=20260310-v109"></script>
    <script src="/assets/js/registration-pages.js?v=20260310-v109"></script>
    <script src="/assets/js/public-landing.js?v=20260310-v109"></script>
    <script src="/assets/js/public-legal.js?v=20260310-v109"></script>
    <script src="/assets/js/legal-footer.js?v=20260310-v109"></script>
    <script src="/assets/js/member-pages.js?v=20260310-v109"></script>
    <script src="/assets/js/member-quiz.js?v=20260310-v109"></script>
    <script src="/assets/js/member-course-quiz-patch.js?v=20260310-v109"></script>
    <script src="/assets/js/member-certificate.js?v=20260310-v109"></script>
    <script src="/assets/js/member-assets.js?v=20260310-v109"></script>
    <script src="/assets/js/member-support.js?v=20260310-v109"></script>
    <script src="/assets/js/member-video-player.js?v=20260310-v109"></script>
    <script src="/assets/js/member-webinar-player.js?v=20260310-v109"></script>
    <script src="/assets/js/missing-routes-patch.js?v=20260310-v109"></script>
    <script src="/assets/js/community-v2.js?v=20260310-v109"></script>
    <script src="/assets/js/chat-v2.js?v=20260310-v109"></script>
    <script src="/assets/js/member-tool-chat.js?v=20260310-v109"></script>
    <script src="/assets/js/coaching-room.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-coaching-setup.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-coaching-agent.js?v=20260310-v109"></script>
    <script src="/assets/js/group-coaching-room.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-editors.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-ai-generator.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-course-editor-v2.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-ai-integration.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-email-settings.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-pages.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-landing-pages.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-legal-wizard.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-webinar-schedule.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-webinar-landing.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-webinar-wizard.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-vsl-wizard.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-webinar-ai-btn.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-landing-wizard.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-core.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-sidebar.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-elements.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-elements-v2.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-settings.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-settings-v2.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-patches.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-start.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-page.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-wizard-apply.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-preview-v2.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-image-fx.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-dnd-fix.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-lp-builder-credits.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-quizzes.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-quiz-wizard.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-certificate.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-contentflow.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-skills.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-credit-packages.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-credits.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-telephony.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-integrations.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-agent-tools.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-assets.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-group-coaching.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-rag.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-plan.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-feature-pages.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-gamification.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-booking.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-stripe-products.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-product-catalog.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-video-kurs.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-course-wizard.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-tool-generator.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-notifications.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-email-templates.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-onboarding-autoresponder.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-patches.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-members-v2.js?v=20260310-v109"></script>
    <script src="/assets/js/settings-patches.js?v=20260310-v109"></script>
    <script src="/assets/js/sidebar-patches.js?v=20260310-v109"></script>
    <script src="/assets/js/superadmin-core.js?v=20260310-v109"></script>
    <script src="/assets/js/superadmin-dashboard-v2.js?v=20260310-v109"></script>
    <script src="/assets/js/superadmin-tenants.js?v=20260310-v109"></script>
    <script src="/assets/js/superadmin-finance.js?v=20260310-v109"></script>
    <script src="/assets/js/superadmin-support.js?v=20260310-v109"></script>
    <script src="/assets/js/superadmin-settings.js?v=20260310-v109"></script>
    <script src="/assets/js/superadmin-providers.js?v=20260310-v109"></script>
    <script src="/assets/js/superadmin-tutorial-videos.js?v=20260310-v109"></script>
    <script src="/assets/js/admin-support.js?v=20260310-v109"></script>
    <!-- Member Enhancements v1.0 + Action Layer -->
    <script src="/assets/js/member-action-renderer.js?v=20260310-v109"></script>
    <script src="/assets/js/member-enhancements.js?v=20260310-v109"></script>
    <script src="/assets/js/member-dashboard-v2.js?v=20260310-v109"></script>
    <script src="/assets/js/member-onboarding-v2.js?v=20260310-v109"></script>
    <script src="/assets/js/member-agent-bubble.js?v=20260310-v109"></script>
</body>
</html>