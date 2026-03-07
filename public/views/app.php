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
    <link rel="stylesheet" href="/assets/css/app.css?v=20260307-v90">
    <link rel="stylesheet" href="/assets/css/member.css?v=20260307-v90">
    <link rel="stylesheet" href="/assets/css/course-wizard.css?v=20260307-v90">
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
        .modal-overlay { position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:1000;display:flex;align-items:center;justify-content:center;padding:16px; }
        .modal { background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:560px;box-shadow:0 25px 50px rgba(0,0,0,0.25); }
        .modal-header { padding:16px 20px;border-bottom:1px solid var(--border,#E5E7EB);display:flex;justify-content:space-between;align-items:center; }
        .modal-body { padding:16px 20px; }
        .modal-footer { padding:12px 20px;border-top:1px solid var(--border,#E5E7EB);display:flex;justify-content:flex-end;gap:8px; }
        body.dark .modal { background:#1E293B; }
        .modal-backdrop { position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:1000;display:flex;align-items:center;justify-content:center;padding:16px; }
        .modal-backdrop.hidden { display:none; }
        .modal-content { background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:560px;max-height:90vh;overflow-y:auto;box-shadow:0 25px 50px rgba(0,0,0,0.25); }
        body.dark .modal-content { background:#1E293B; }
        .flex-row-reverse { flex-direction: row-reverse; }
        .gc-room { display:flex;flex-direction:column;height:calc(100vh - 120px); }
        .gc-room__header { display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-bottom:1px solid var(--border,#E5E7EB);flex-shrink:0; }
        .gc-room__header-left { display:flex;align-items:center;gap:12px; }
        .gc-room__title { display:flex;align-items:center;gap:8px; }
        .gc-room__title h2 { margin:0;font-size:18px; }
        .gc-room__body { display:flex;flex:1;overflow:hidden; }
        .gc-room__chat { display:flex;flex-direction:column;flex:1;min-width:0; }
        .gc-room__sidebar { width:240px;flex-shrink:0;border-left:1px solid var(--border,#E5E7EB);padding:16px;overflow-y:auto; }
        .gc-room__sidebar h3 { margin:0 0 12px;font-size:14px; }
        .gc-messages { flex:1;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:12px; }
        .gc-messages__empty { text-align:center;padding:40px;color:var(--text-secondary,#6B7280); }
        .gc-room__input { padding:12px 16px;border-top:1px solid var(--border,#E5E7EB);flex-shrink:0; }
        .gc-input__form { display:flex;gap:8px;align-items:flex-end; }
        .gc-input__textarea { flex:1;resize:none;border:1px solid var(--border,#E5E7EB);border-radius:8px;padding:10px 12px;font-size:14px;font-family:inherit;background:var(--bg-card,#fff);color:inherit; }
        body.dark .gc-input__textarea { background:#1E293B;border-color:#334155; }
        .gc-input__send { height:42px;width:42px;display:flex;align-items:center;justify-content:center;font-size:18px; }
        .gc-input__hint { font-size:12px;color:var(--text-secondary,#6B7280);margin-top:8px; }
        .gc-msg { display:flex;gap:8px;animation:gcFadeIn 0.2s ease; }
        .gc-msg--system { justify-content:center;padding:4px 0; }
        .gc-msg--system span { font-size:12px;color:var(--text-secondary,#6B7280);font-style:italic; }
        .gc-msg--ai .gc-msg__avatar { background:#059669; }
        .gc-msg__body { max-width:75%;padding:10px 14px;border-radius:12px;background:var(--bg-input,#F3F4F6);border-bottom-left-radius:4px; }
        body.dark .gc-msg__body { background:#1E293B; }
        .gc-msg--own .gc-msg__body { background:var(--primary,#1E40AF);color:#fff;border-radius:12px;border-bottom-right-radius:4px;margin-left:auto; }
        .gc-msg--own { flex-direction:row-reverse; }
        .gc-msg--ai .gc-msg__body { background:#ECFDF5;border-left:3px solid #059669; }
        body.dark .gc-msg--ai .gc-msg__body { background:#064E3B; }
        .gc-msg--pending { opacity:0.6; }
        .gc-msg__name { font-size:12px;font-weight:600;margin-bottom:4px;color:var(--text-secondary,#6B7280); }
        .gc-msg--own .gc-msg__name { color:rgba(255,255,255,0.7); }
        .gc-msg__text { font-size:14px;line-height:1.5; }
        .gc-msg__meta { font-size:11px;color:var(--text-secondary,#6B7280);margin-top:6px; }
        .gc-voice-player { margin-top:8px; }
        .gc-badge { display:inline-block;padding:2px 8px;border-radius:20px;font-size:11px;font-weight:600; }
        .gc-badge--live { background:#DC2626;color:#fff;animation:gcPulse 2s infinite; }
        .gc-badge--mode { background:var(--bg-input,#F3F4F6);color:var(--text-secondary,#6B7280); }
        .gc-badge--voice { background:#7C3AED;color:#fff; }
        .gc-participant { display:flex;align-items:center;gap:6px;padding:4px 0;font-size:13px; }
        .gc-participant--me { font-weight:600; }
        .gc-participant__status { font-size:10px; }
        .gc-hand-queue { margin-top:16px;padding-top:12px;border-top:1px solid var(--border,#E5E7EB); }
        .gc-hand-queue h4 { margin:0 0 8px;font-size:13px; }
        .gc-hand-queue__empty { font-size:12px;color:var(--text-secondary,#6B7280); }
        .gc-msg__avatar { width:32px;height:32px;border-radius:50%;background:var(--primary,#1E40AF);color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:600;flex-shrink:0; }
        .admin-gc__grid { display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:16px; }
        @keyframes gcFadeIn { from { opacity:0;transform:translateY(4px); } to { opacity:1;transform:none; } }
        @keyframes gcPulse { 0%,100% { opacity:1; } 50% { opacity:0.7; } }
        @media (max-width:768px) {
            .gc-room__sidebar { display:none; }
            .gc-room__body { flex-direction:column; }
            .gc-msg__body { max-width:90%; }
            .admin-gc__grid { grid-template-columns:1fr; }
        }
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
    <script>window.__GLULANDO__ = { apiBase: '/api/v1', version: '3.12.0', env: 'production', debug: false };</script>
    <script src="/assets/js/app.js?v=20260307-v90"></script>
    <script src="/assets/js/guest-mode.js?v=20260307-v90"></script>
    <script src="/assets/js/pages.js?v=20260307-v90"></script>
    <script src="/assets/js/registration-pages.js?v=20260307-v90"></script>
    <script src="/assets/js/public-landing.js?v=20260307-v90"></script>
    <script src="/assets/js/member-pages.js?v=20260307-v90"></script>
    <script src="/assets/js/member-quiz.js?v=20260307-v90"></script>
    <script src="/assets/js/member-course-quiz-patch.js?v=20260307-v90"></script>
    <script src="/assets/js/member-certificate.js?v=20260307-v90"></script>
    <script src="/assets/js/member-assets.js?v=20260307-v90"></script>
    <script src="/assets/js/member-support.js?v=20260307-v90"></script>
    <script src="/assets/js/member-video-player.js?v=20260307-v90"></script>
    <script src="/assets/js/member-webinar-player.js?v=20260307-v90"></script>
    <script src="/assets/js/missing-routes-patch.js?v=20260307-v90"></script>
    <script src="/assets/js/community-v2.js?v=20260307-v90"></script>
    <script src="/assets/js/chat-v2.js?v=20260307-v90"></script>
    <script src="/assets/js/member-tool-chat.js?v=20260307-v90"></script>
    <script src="/assets/js/coaching-room.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-coaching-setup.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-coaching-agent.js?v=20260307-v90"></script>
    <script src="/assets/js/group-coaching-room.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-editors.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-ai-generator.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-course-editor-v2.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-ai-integration.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-email-settings.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-pages.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-webinar-schedule.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-webinar-landing.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-webinar-wizard.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-webinar-ai-btn.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-landing-wizard.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-landing-editor.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-quizzes.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-quiz-wizard.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-certificate.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-contentflow.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-skills.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-credit-packages.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-credits.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-telephony.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-integrations.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-agent-tools.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-assets.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-group-coaching.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-rag.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-plan.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-feature-pages.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-gamification.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-booking.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-stripe-products.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-product-catalog.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-video-kurs.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-course-wizard.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-tool-generator.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-patches.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-members-v2.js?v=20260307-v90"></script>
    <script src="/assets/js/settings-patches.js?v=20260307-v90"></script>
    <script src="/assets/js/sidebar-patches.js?v=20260307-v90"></script>
    <script src="/assets/js/superadmin-core.js?v=20260307-v90"></script>
    <script src="/assets/js/superadmin-dashboard-v2.js?v=20260307-v90"></script>
    <script src="/assets/js/superadmin-tenants.js?v=20260307-v90"></script>
    <script src="/assets/js/superadmin-finance.js?v=20260307-v90"></script>
    <script src="/assets/js/superadmin-support.js?v=20260307-v90"></script>
    <script src="/assets/js/superadmin-settings.js?v=20260307-v90"></script>
    <script src="/assets/js/superadmin-providers.js?v=20260307-v90"></script>
    <script src="/assets/js/superadmin-tutorial-videos.js?v=20260307-v90"></script>
    <script src="/assets/js/admin-support.js?v=20260307-v90"></script>
</body>
</html>
