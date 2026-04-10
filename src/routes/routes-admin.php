<?php
/**
 * glulando — Admin Routes Loader v5.4
 * v5.4: + routes-admin-pptx-course.php (PPTX-Upload Kurs-Wizard)
 * v5.3: + routes-admin-communities.php (Community-Panel fuer Admin Home)
 * v5.2: + routes-admin-community-intel.php (Community Intelligence 8 KI-Features)
 * v5.1: + routes-admin-funnels.php (Funnel Builder 3.0)
 *
 * Alle Admin-Routes aufgeteilt in logische Gruppen:
 *   routes-admin-core.php             → Tenants, Dashboard, Members, Settings, Plan, Upload, Domains, Mail
 *   routes-admin-generators.php       → Content Generation, Wizards, Page Builder, Transcription
 *   routes-admin-content.php          → Courses, Webinars, VSLs, Landing Pages, Quizzes, Certificates
 *   routes-admin-services.php         → Credits, Billing, Stripe, Integrations, Tools, Skills, RAG, Legal
 *   routes-admin-engagement.php       → Coaching, Group Coaching, Support, Booking, Gamification, Catalog, Telephony
 *   routes-admin-funnels.php          → Funnel Builder: Funnels, Steps, Connections
 *   routes-admin-community-intel.php  → Community Intelligence: Health, Challenges, FAQ, Icebreaker, Spotlights, Peer Review, Learning Paths
 *   routes-admin-communities.php      → Community-Panel: List, Create, Detail
 *   routes-admin-pptx-course.php      → PPTX Upload → Kurs-Erstellung Pipeline
 */

use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $dir = __DIR__;

    $router->group('/api/v1/admin', function ($r) use ($dir) {
        (require $dir . '/routes-admin-core.php')($r);
        (require $dir . '/routes-admin-generators.php')($r);
        (require $dir . '/routes-admin-content.php')($r);
        (require $dir . '/routes-admin-services.php')($r);
        (require $dir . '/routes-admin-engagement.php')($r);
        (require $dir . '/routes-admin-funnels.php')($r);
        (require $dir . '/routes-admin-community-intel.php')($r);
        (require $dir . '/routes-admin-communities.php')($r);
        (require $dir . '/routes-admin-pptx-course.php')($r);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
