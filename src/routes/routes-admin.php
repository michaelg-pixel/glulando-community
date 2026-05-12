<?php
/**
 * glulando — Admin Routes Loader v6.2
 * v6.2: routes-admin-content.php entfernt — referenzierte tote Lite-Controller
 *       (CourseController, WebinarController, VslController, LandingPageController)
 *       und blockierte echte /admin/courses-Routes via /courses/{id}-Wildcard.
 * v6.1: + routes-admin-widgets.php (Community-Widget CRUD)
 * v6.0: + routes-admin-gc-ext.php (DELETE Group Coaching Räume)
 * v5.9: + routes-launches.php (KI-Launch-Mail-Engine Admin)
 * v5.8: + routes-scheduled-posts.php (Post-Kalender / Launch-Planung)
 * v5.7: + FeatureMiddleware — schuetzt gated Admin-Routes gegen URL-Hack (Phase 5)
 * v5.6: + routes-admin-api-suggestions.php (API-Alternativen-Vorschlaege im Home)
 * v5.5: + routes-admin-repurpose.php (Content Upload & KI-Repurposing)
 * v5.4: + routes-admin-pptx-course.php (PPTX-Upload Kurs-Wizard)
 * v5.3: + routes-admin-communities.php (Community-Panel fuer Admin Home)
 * v5.2: + routes-admin-community-intel.php (Community Intelligence 8 KI-Features)
 * v5.1: + routes-admin-funnels.php (Funnel Builder 3.0)
 */

use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\FeatureMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $dir = __DIR__;

    $router->group('/api/v1/admin', function ($r) use ($dir) {
        (require $dir . '/routes-admin-core.php')($r);
        (require $dir . '/routes-admin-generators.php')($r);
        (require $dir . '/routes-admin-services.php')($r);
        (require $dir . '/routes-admin-engagement.php')($r);
        (require $dir . '/routes-admin-funnels.php')($r);
        (require $dir . '/routes-admin-community-intel.php')($r);
        (require $dir . '/routes-admin-communities.php')($r);
        (require $dir . '/routes-admin-pptx-course.php')($r);
        (require $dir . '/routes-admin-repurpose.php')($r);
        (require $dir . '/routes-admin-api-suggestions.php')($r);
        (require $dir . '/routes-admin-widgets.php')($r);
        (require $dir . '/routes-scheduled-posts.php')($r);
        (require $dir . '/routes-launches.php')($r);
        (require $dir . '/routes-admin-gc-ext.php')($r);
    }, [new AuthMiddleware(), RoleMiddleware::admin(), new FeatureMiddleware()]);
};
