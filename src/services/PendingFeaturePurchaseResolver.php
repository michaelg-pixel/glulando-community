<?php
/**
 * glulando.de — Pending Feature Purchase Resolver v1.5
 *
 * v1.5 03.06.2026: BUGFIX — upgradePlan() setzt bei billing='lifetime' KEIN
 *       tenants.lifetime_upgrades=1 mehr. Das Flag gehoert ausschliesslich zum
 *       separaten Upsell 'lifetime_future_upgrades' (DS24 693091), das ueber
 *       FeatureService::grantLifetime() laeuft. Der 599€-Plan (plan_pro_lifetime,
 *       DS24 693089) ist nur ein Einmal-Zahlungsmodell und darf NICHT alle
 *       kostenpflichtigen Upsell-Features (z.B. video_courses 487892) gratis
 *       freischalten. lifetime_granted_at/lifetime_order_id bleiben gesetzt
 *       (kennzeichnen das Lifetime-Billing, kein Folge-Abo) — nur das
 *       Founders-Feature-Flag wird nicht mehr fehlerhaft gesetzt.
 * v1.4 03.06.2026: (ZURUECKGEZOGEN) setzte faelschlich lifetime_upgrades=1 bei
 *       Plan-Lifetime — Geister-Freischaltung aller non-meta Features.
 * v1.3 04.05.2026: Tenant-Subdomain wird beim User-Lookup mitgeladen und als
 *       Login-URL (https://<subdomain>.glulando.de/admin/login) an die
 *       Aktivierungs-Mail uebergeben (vorher: hardcoded community.glulando.de).
 *
 * v1.2: + Plan-Kaeufe (feature_key='plan_<plan>_<billing>') werden erkannt
 *         und fuehren ein Tenant-Plan-Upgrade durch (plan, plan_billing,
 *         lifetime_granted_at, member_limit, monthly_price_eur,
 *         + Sync der Feature-Flags aus plan_feature_defaults).
 *         Sendet danach eine §356 Abs.5 BGB-konforme Aktivierungsmail.
 *       + User-Lookup auf role IN ('admin','superadmin') eingeschraenkt
 *         (verhindert dass Free-Members faelschlich getroffen werden).
 *
 * v1.1: + §356 Abs.5 BGB rechtssichere Aktivierungsmail.
 *
 * Aufruf: AuthController::signupAdmin() am Ende.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PendingFeaturePurchaseResolver
{
    public static function resolveForEmail(string $email): int
    {
        $db    = Database::getInstance();
        $email = strtolower(trim($email));
        if ($email === '') return 0;

        $pendings = $db->query(
            "SELECT id, feature_key, digistore_order_id, digistore_product_id, amount_eur, raw_ipn_payload
             FROM feature_purchases
             WHERE pending_email = ? AND status = 'pending_signup'",
            [$email]
        );
        if (empty($pendings)) return 0;

        // v1.2: Nur Admin-/SuperAdmin-User koennen Pending-Kaeufe einloesen
        // v1.3: + Tenant-Subdomain via JOIN (fuer Login-URL in Aktivierungs-Mail)
        $user = $db->queryOne(
            "SELECT u.id, u.tenant_id, u.email, u.first_name, u.last_name, u.active_webapp_id,
                    t.subdomain AS tenant_subdomain
             FROM users u
             LEFT JOIN tenants t ON t.id = u.tenant_id
             WHERE u.email = ? AND u.role IN ('admin','superadmin') LIMIT 1",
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

        // v1.3: Login-URL = https://<subdomain>.glulando.de/admin/login (Fallback: app.glulando.de)
        $sub = trim((string)($user->tenant_subdomain ?? ''));
        $loginUrl = ($sub !== '' && preg_match('/^[a-z0-9][a-z0-9-]*[a-z0-9]$/', $sub))
            ? "https://{$sub}.glulando.de/admin/login"
            : 'https://app.glulando.de/admin/login';

        $service  = new FeatureService();
        $mailer   = new PlatformPurchaseMailService();
        $resolved = 0;

        foreach ($pendings as $p) {
            try {
                $featureKey = (string)$p->feature_key;

                // Pending -> paid (User+Webapp zuordnen)
                $db->execute(
                    "UPDATE feature_purchases
                     SET webapp_id = ?, tenant_id = ?, status = 'paid', pending_email = NULL
                     WHERE id = ?",
                    [$webappId, (int)$user->tenant_id, $p->id]
                );

                // ─── v1.2: Plan-Kauf? Tenant-Plan-Upgrade ──────────────────
                if (strpos($featureKey, 'plan_') === 0) {
                    self::upgradePlan(
                        $db,
                        (int)$user->tenant_id,
                        $webappId,
                        $featureKey,
                        (string)$p->digistore_order_id,
                        (string)$p->digistore_product_id
                    );
                    self::sendPlanActivationMail(
                        $mailer, $user, $featureKey,
                        (string)$p->digistore_order_id,
                        (float)($p->amount_eur ?? 0),
                        $loginUrl
                    );
                    $resolved++;
                    error_log("[PendingResolver] Plan eingeloest: {$featureKey} fuer User {$user->id} (Order {$p->digistore_order_id})");
                    continue;
                }

                // ─── Feature-Kauf (wie v1.1) ───────────────────────────────
                if ($featureKey === 'lifetime_future_upgrades') {
                    $service->grantLifetime((int)$user->tenant_id, $p->digistore_order_id);
                } else {
                    $service->setFlag(
                        $webappId, $featureKey, true, 'digistore',
                        (int)$user->id, $p->digistore_order_id
                    );
                }

                $feature = $db->queryOne(
                    "SELECT feature_key, label, icon FROM platform_features WHERE feature_key = ? LIMIT 1",
                    [$featureKey]
                );
                if ($feature) {
                    $mailer->sendActivationConfirmed(
                        $user, $feature,
                        (string)$p->digistore_order_id,
                        (float)($p->amount_eur ?? 0),
                        $loginUrl
                    );
                }

                $resolved++;
                error_log("[PendingResolver] Feature eingeloest: {$featureKey} fuer User {$user->id}");
            } catch (\Throwable $e) {
                error_log("[PendingResolver] Fehler #{$p->id}: " . $e->getMessage());
            }
        }

        return $resolved;
    }

    /**
     * v1.2: Tenant-Plan auf den gekauften Plan upgraden + Feature-Flags syncen.
     * featureKey: 'plan_<plan>_<billing>' (z.B. plan_pro_lifetime, plan_starter_monthly)
     * v1.5: Bei billing='lifetime' werden NUR lifetime_granted_at + lifetime_order_id
     *       gesetzt (Lifetime-Billing-Kennzeichnung). lifetime_upgrades bleibt
     *       unangetastet — das Founders-Feature-Flag setzt ausschliesslich
     *       FeatureService::grantLifetime() beim 693091-Upsell-Kauf.
     */
    private static function upgradePlan(
        Database $db,
        int $tenantId,
        int $webappId,
        string $featureKey,
        string $orderId,
        string $productId
    ): void {
        $parts   = explode('_', $featureKey, 3); // ['plan','pro','lifetime']
        $plan    = $parts[1] ?? 'starter';
        $billing = $parts[2] ?? 'monthly';
        if (!in_array($plan, ['starter', 'pro', 'business', 'enterprise'], true)) return;
        if (!in_array($billing, ['monthly', 'yearly', 'lifetime'], true))         $billing = 'monthly';

        // Synchron mit BillingController::$b2bPlans
        $cfg = match ($plan) {
            'enterprise' => ['limit' => 9999, 'price' => 199],
            'business'   => ['limit' => 750,  'price' => 149],
            'pro'        => ['limit' => 500,  'price' => 99],
            default      => ['limit' => 250,  'price' => 69],
        };

        $isLifetime = ($billing === 'lifetime');
        $sets = [
            'plan = ?', 'plan_billing = ?', 'member_limit = ?', 'monthly_price_eur = ?',
            'subscription_status = ?', 'status = ?', 'digistore_order_id = ?', 'digistore_product_id = ?',
        ];
        $params = [
            $plan, $billing, $cfg['limit'], $isLifetime ? 0 : $cfg['price'],
            'active', 'active', $orderId, $productId,
        ];
        if ($isLifetime) {
            // v1.5: KEIN lifetime_upgrades=1 hier. Nur Billing-Kennzeichnung.
            $sets[] = 'lifetime_granted_at = NOW()';
            $sets[] = 'lifetime_order_id = ?';      // Order fuer Refund-Bezug
            $params[] = $orderId;
            $sets[] = 'next_billing_date = NULL';
        } else {
            $sets[] = 'next_billing_date = DATE_ADD(NOW(), INTERVAL 30 DAY)';
        }
        $params[] = $tenantId;

        $db->execute("UPDATE tenants SET " . implode(', ', $sets) . " WHERE id = ?", $params);

        // WebApps des Tenants gleichziehen
        $db->execute(
            "UPDATE webapps SET billing_plan = ?, billing_type = ?, billing_price = ?
             WHERE tenant_id = ?",
            [$plan, $billing, $isLifetime ? 0 : $cfg['price'], $tenantId]
        );

        // Feature-Flags aus plan_feature_defaults syncen (UPSERT)
        $defaults = $db->query(
            "SELECT feature, enabled, `limit` FROM plan_feature_defaults WHERE plan = ?",
            [$plan]
        );
        foreach ($defaults as $d) {
            $db->execute(
                "INSERT INTO feature_flags (webapp_id, feature, enabled, `limit`, source, activated_at)
                 VALUES (?, ?, ?, ?, 'plan_purchase', NOW())
                 ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), `limit` = VALUES(`limit`),
                                         source = 'plan_purchase'",
                [$webappId, $d->feature, (int)$d->enabled, $d->limit]
            );
        }
    }

    /**
     * v1.3: Sendet die §356-konforme Aktivierungsmail fuer Plan-Kaeufe inkl. Login-URL.
     */
    private static function sendPlanActivationMail(
        PlatformPurchaseMailService $mailer,
        object $user,
        string $featureKey,
        string $orderId,
        float $amount,
        string $loginUrl
    ): void {
        $parts   = explode('_', $featureKey, 3);
        $plan    = $parts[1] ?? 'starter';
        $billing = $parts[2] ?? 'monthly';

        $names    = ['starter' => 'Starter', 'pro' => 'Pro', 'business' => 'Business', 'enterprise' => 'Enterprise'];
        $billings = ['monthly' => 'Monatsplan', 'yearly' => 'Jahresplan', 'lifetime' => 'Lifetime'];
        $icons    = [
            'starter'    => "\u{2B50}",
            'pro'        => "\u{1F680}",
            'business'   => "\u{1F48E}",
            'enterprise' => "\u{1F451}",
        ];

        $fakeFeature = (object)[
            'feature_key' => $featureKey,
            'label'       => trim('Glulando ' . ($names[$plan] ?? $plan) . ' ' . ($billings[$billing] ?? '')),
            'icon'        => $icons[$plan] ?? "\u{2B50}",
        ];
        $mailer->sendActivationConfirmed($user, $fakeFeature, $orderId, $amount, $loginUrl);
    }
}
