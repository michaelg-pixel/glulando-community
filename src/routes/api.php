<?php
/**
 * glulando.de — Route Loader v4.3.0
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
 *   routes-avatar.php      → Avatar Upload (Admin Agent + Member Profil)
 *   routes-quiz-link.php   → Quiz Link/Unlink (Admin)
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
    (require $dir . '/routes-avatar.php')($router);
    (require $dir . '/routes-quiz-link.php')($router);
};
