<?php
/**
 * glulando.de — Route Loader v5.0
 *
 * Lädt alle Route-Dateien modular.
 *
 * Struktur:
 *   routes-public.php       → Auth, Webhooks, Legal, Landing, Health
 *   routes-member.php       → Auth-Required Member-Endpoints
 *   routes-admin.php        → Admin-Loader (laedt 5 Sub-Dateien)
 *   routes-superadmin.php   → SuperAdmin-Endpoints
 *   routes-tools.php        → Tool Generator (Admin + Member)
 *   routes-avatar.php       → Avatar Upload (Admin Agent + Member Profil)
 *
 * Admin Sub-Dateien (geladen via routes-admin.php):
 *   routes-admin-core.php        → Tenants, Dashboard, Members, Settings, Plan
 *   routes-admin-generators.php  → Content Generation, Wizards, Page Builder
 *   routes-admin-content.php     → Courses, Webinars, VSLs, Quizzes, Certificates
 *   routes-admin-services.php    → Credits, Billing, Stripe, Integrations, Skills, RAG
 *   routes-admin-engagement.php  → Coaching, Support, Booking, Gamification, Telephony
 */

return function (\Glulando\Core\Router $router) {
    $dir = __DIR__;

    (require $dir . '/routes-public.php')($router);
    (require $dir . '/routes-member.php')($router);
    (require $dir . '/routes-admin.php')($router);
    (require $dir . '/routes-superadmin.php')($router);
    (require $dir . '/routes-tools.php')($router);
    (require $dir . '/routes-avatar.php')($router);
};
