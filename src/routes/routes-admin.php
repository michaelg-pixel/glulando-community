<?php
/**
 * glulando — Admin Routes Loader v5.5
 * v5.5: + routes-admin-contentflow.php (ContentFlow / Content Calendar)
 * v5.4: + routes-admin-pptx-course.php (PPTX-Upload Kurs-Wizard)
 * v5.3: + routes-admin-communities.php (Community-Panel fuer Admin Home)
 * v5.2: + routes-admin-community-intel.php (Community Intelligence 8 KI-Features)
 * v5.1: + routes-admin-funnels.php (Funnel Builder 3.0)
 */

use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $dir = __DIR__;

    $router->group('/api/v1/admin', function ($r) use ($dir) {
        (require $dir . '/routes-admin-core.php')($r);
        (require $dir . '/routes-admin-generators.php')($r);
        (require $dir . '/routes-admin-content.php')($r);
        (require $dir . '/routes-admin-contentflow.php')($r);
        (require $dir . '/routes-admin-services.php')($r);
        (require $dir . '/routes-admin-engagement.php')($r);
        (require $dir . '/routes-admin-funnels.php')($r);
        (require $dir . '/routes-admin-community-intel.php')($r);
        (require $dir . '/routes-admin-communities.php')($r);
        (require $dir . '/routes-admin-pptx-course.php')($r);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
