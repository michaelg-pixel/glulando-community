<?php
/**
 * glulando — Admin Routes Loader v6.5
 * v6.5 (25.08.2026): + routes-admin-contacts.php (Autoresponder Stufe 1:
 *       Kontakte, Tags, Status, CSV-Export)
 * v6.4 (15.08.2026): + routes-admin-referral-gift.php (Willkommensgeschenk-Pool
 *       fuer das Empfehlungsprogramm / Double-Sided Incentive)
 * v6.3 (20.05.2026): + routes-admin-wp-plugin-promote.php (KI-Experten-Plugin-Posts)
 * v6.2: routes-admin-content.php entfernt
 * v6.1: + routes-admin-widgets.php
 * v6.0: + routes-admin-gc-ext.php
 * v5.9: + routes-launches.php
 * v5.8: + routes-scheduled-posts.php
 * v5.7: + FeatureMiddleware
 * v5.6: + routes-admin-api-suggestions.php
 * v5.5: + routes-admin-repurpose.php
 * v5.4: + routes-admin-pptx-course.php
 * v5.3: + routes-admin-communities.php
 * v5.2: + routes-admin-community-intel.php
 * v5.1: + routes-admin-funnels.php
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
        (require $dir . '/routes-admin-referral-gift.php')($r); // v6.4
        (require $dir . '/routes-admin-contacts.php')($r);      // v6.5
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
        (require $dir . '/routes-admin-wp-plugin-promote.php')($r); // v6.3
    }, [new AuthMiddleware(), RoleMiddleware::admin(), new FeatureMiddleware()]);
};
