<?php
/**
 * glulando.de — Pending Feature Purchase Resolver v1.1
 *
 * v1.1: + Sendet §356 Abs. 5 BGB rechtssichere Aktivierungsmail per
 *         PlatformPurchaseMailService nach jedem erfolgreichen Resolve.
 *         Mail enthaelt Feature, Bestellnummer, Aktivierungszeitpunkt,
 *         Login-Email und Widerrufsrecht-Hinweis.
 *       + lifetime_future_upgrades sendet KEINE Einzel-Mail (sonst
 *         Mail-Spam falls weitere Cohorts vorhanden); stattdessen einmalig
 *         Sammel-Mail mit "Lifetime aktiv".
 *
 * Wenn ein Kaeufer ein Feature via Digistore kauft, bevor er sich
 * bei Glulando registriert, wird der Kauf mit status='pending_signup'
 * und tenant_id=0, webapp_id=0 abgelegt.
 *
 * Diese Service-Klasse wird nach jedem erfolgreichen Admin-Signup
 * aufgerufen und ordnet offene Pending-Purchases dem neu registrierten
 * User zu.
 *
 * Aufruf: im AuthController::signupAdmin() am Ende, oder im
 * EmailVerify-Flow wenn der Account aktiviert wird.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PendingFeaturePurchaseResolver
{
    /**
     * Pruefe und loese pending Purchases fuer eine Email ein.
     * Returns: Anzahl der eingeloesten Purchases.
     */
    public static function resolveForEmail(string $email): int
    {
        $db = Database::getInstance();

        $pendings = $db->query(
            "SELECT id, feature_key, digistore_order_id, digistore_product_id, amount_eur, raw_ipn_payload
             FROM feature_purchases
             WHERE pending_email = ? AND status = 'pending_signup'",
            [$email]
        );
        if (empty($pendings)) return 0;

        // User + WebApp ermitteln
        $user = $db->queryOne(
            "SELECT id, tenant_id, email, first_name, last_name, active_webapp_id FROM users WHERE email = ? LIMIT 1",
            [$email]
        );
        if (!$user) return 0;

        $webappId = (int)($user->active_webapp_id ?? 0);
        if (!$webappId) {
            $wa = $db->queryOne(
                "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
                [$user->tenant_id]
            );
            $webappId = $wa ? (int)$wa->id : 0;
        }
        if (!$webappId) return 0;

        $service  = new FeatureService();
        $mailer   = new PlatformPurchaseMailService();
        $resolved = 0;

        foreach ($pendings as $p) {
            try {
                // Purchase auf den User uebertragen
                $db->execute(
                    "UPDATE feature_purchases
                     SET webapp_id = ?, tenant_id = ?, status = 'paid', pending_email = NULL
                     WHERE id = ?",
                    [$webappId, (int)$user->tenant_id, $p->id]
                );

                // Feature-Flag aktivieren
                if ($p->feature_key === 'lifetime_future_upgrades') {
                    $service->grantLifetime((int)$user->tenant_id, $p->digistore_order_id);
                } else {
                    $service->setFlag(
                        $webappId,
                        $p->feature_key,
                        true,
                        'digistore',
                        (int)$user->id,
                        $p->digistore_order_id
                    );
                }

                // v1.1: §356-konforme Aktivierungsmail (mit Feature-Details aus platform_features)
                $feature = $db->queryOne(
                    "SELECT feature_key, label, icon FROM platform_features WHERE feature_key = ? LIMIT 1",
                    [$p->feature_key]
                );
                if ($feature) {
                    $mailer->sendActivationConfirmed(
                        $user,
                        $feature,
                        (string)$p->digistore_order_id,
                        (float)($p->amount_eur ?? 0)
                    );
                }

                $resolved++;
                error_log("[PendingResolver] Eingeloest: {$p->feature_key} fuer User {$user->id} (Order: {$p->digistore_order_id})");
            } catch (\Throwable $e) {
                error_log("[PendingResolver] Fehler fuer Purchase #{$p->id}: " . $e->getMessage());
            }
        }

        return $resolved;
    }
}
