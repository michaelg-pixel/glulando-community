<?php
/**
 * glulando.de — Route Loader v4.1.0
 *
 * Lädt alle Route-Dateien modular.
 * Neue Routes? → In die passende routes-*.php Datei einfügen.
 *
 * Struktur:
 *   routes-public.php      → Auth, Webhooks, Legal, Landing, Health
 *   routes-member.php      → Auth-Required Member-Endpoints
 *   routes-admin.php       → Admin-Endpoints
 *   routes-superadmin.php  → SuperAdmin-Endpoints
 *   routes-tools.php       → Tool Generator (Admin + Member)
 *
 * Recovery (falls nötig): git checkout 42f3cba -- src/routes/api.php
 */

return function (\Glulando\Core\Router $router) {
    $dir = __DIR__;

    (require $dir . '/routes-public.php')($router);
    (require $dir . '/routes-member.php')($router);
    (require $dir . '/routes-admin.php')($router);
    (require $dir . '/routes-superadmin.php')($router);
    (require $dir . '/routes-tools.php')($router);
};
