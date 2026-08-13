<?php
/**
 * glulando.de — Partner Referral Routes v1.1
 *
 * /r/{digistore_id}  →  Partner-Klick-Landing
 *
 *   Flow:
 *     1. Validiert die digistore_id gegen affiliate_preregistrations.
 *     2. Erhöht den Klick-Counter + schreibt Einzel-Klick.
 *     3. Redirect auf das konfigurierte Ziel.
 *     4. KEINE Cookies. Die digistore_id wird ausschließlich per
 *        URL-Parameter übergeben (?aff=), damit der Workshop-Funnel sie bei
 *        der Anmeldung dauerhaft verankern kann.
 *
 *   v1.1 (13.08.2026): Standard-Ziel ist jetzt der Workshop-Funnel, nicht mehr
 *   die Community-Registrierung. Grund: /partnerprogramm verspricht dem Partner
 *   ausdrücklich den kostenlosen Workshop als Einstieg — der Traffic landete
 *   aber auf /register und damit im falschen Funnel. Das Ziel ist über
 *   platform_settings.partner_ref_target pflegbar; die alten Ziele bleiben
 *   über Flags erreichbar:
 *       ?a=1 (oder ?admin=1) → app.glulando.de/signup      (Coach-Signup)
 *       ?c=1 (oder ?community=1) → community.glulando.de/register
 *
 *   Registriert in: src/routes/api.php
 */

use Glulando\Services\PartnerReferralService;
use Glulando\Core\Database;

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

        $isAdminFlow     = !empty($_GET['a']) || !empty($_GET['admin']);
        $isCommunityFlow = !empty($_GET['c']) || !empty($_GET['community']);

        if ($isAdminFlow) {
            $target = 'https://app.glulando.de/signup?ref=' . urlencode($dsid);
        } elseif ($isCommunityFlow) {
            $target = 'https://community.glulando.de/register?ref=' . urlencode($dsid);
        } else {
            // Standard: Workshop-Funnel. Ziel pflegbar, Fallback fest verdrahtet,
            // damit ein leerer/fehlender Setting-Eintrag den Link nicht bricht.
            $base = 'https://glulando.de/optinpilot/';
            try {
                $row = Database::getInstance()->queryOne(
                    "SELECT `value` FROM platform_settings WHERE `key` = 'partner_ref_target' LIMIT 1"
                );
                $val = trim((string)($row->value ?? ''));
                if ($val !== '' && preg_match('#^https://#i', $val)) {
                    $base = $val;
                }
            } catch (\Throwable $e) {
                error_log('[PartnerRef] Ziel-Lookup: ' . $e->getMessage());
            }
            $target = $base . (strpos($base, '?') !== false ? '&' : '?') . 'aff=' . urlencode($dsid);
        }

        // Optional: zusätzliche UTM-Parameter durchreichen
        foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $utm) {
            if (!empty($_GET[$utm])) {
                $sep = (strpos($target, '?') !== false) ? '&' : '?';
                $target .= $sep . $utm . '=' . urlencode((string)$_GET[$utm]);
            }
        }

        // 302 statt 301 — Ziele können sich pro Launch ändern, kein permanentes
        // Caching im Browser.
        header('Location: ' . $target, true, 302);
        exit;
    });

};
