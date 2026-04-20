<?php
/**
 * glulando.de — Partner Referral Routes v1.0
 *
 * /r/{digistore_id}  →  Partner-Klick-Landing
 *
 *   Flow:
 *     1. Validiert die digistore_id gegen affiliate_preregistrations.
 *     2. Erhöht den Klick-Counter.
 *     3. Redirect zu community.glulando.de/register?ref={id}
 *        (Admin-Flow per ?a=1 → app.glulando.de/signup?ref={id})
 *     4. KEINE Cookies werden gesetzt. Die digistore_id wird ausschließlich
 *        per URL-Parameter übergeben. Das Frontend speichert sie ggf. in
 *        localStorage (nicht im Cookie) bis zum Signup.
 *
 *   Registriert in: src/routes/api.php
 */

use Glulando\Services\PartnerReferralService;

return function ($router) {

    $router->get('/r/{digistore_id}', function (array $params) {
        $raw = (string)($params['digistore_id'] ?? '');
        $svc = new PartnerReferralService();
        $dsid = $svc->validateAndTrackClick($raw);

        // Ungültige ID → still auf Startseite
        if (!$dsid) {
            header('Location: https://glulando.de/', true, 302);
            exit;
        }

        // Admin-Flow (Coach-Signup) oder Member-Community (Standard)
        $isAdminFlow = !empty($_GET['a']) || !empty($_GET['admin']);

        if ($isAdminFlow) {
            $target = 'https://app.glulando.de/signup?ref=' . urlencode($dsid);
        } else {
            $target = 'https://community.glulando.de/register?ref=' . urlencode($dsid);
        }

        // Optional: zusätzliche UTM-Parameter durchreichen
        foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $utm) {
            if (!empty($_GET[$utm])) {
                $target .= '&' . $utm . '=' . urlencode((string)$_GET[$utm]);
            }
        }

        // 302 statt 301 — Digistore-Launches können später neue Ziele bekommen,
        // kein permanent cachen im Browser.
        header('Location: ' . $target, true, 302);
        exit;
    });

};
