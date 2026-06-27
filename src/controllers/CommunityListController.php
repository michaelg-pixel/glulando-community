<?php
/**
 * glulando — Community List Controller v2.14
 * v2.14 27.06.2026: Zahlungsart 'yearly' (jaehrliches Abo) zusaetzlich zu
 *       'one_time' + 'recurring' in create() + updateVisibility() erlaubt.
 *       DB-ENUM webapps.payment_type wurde entsprechend erweitert.
 * v2.13 16.06.2026: switchContext() erlaubt jetzt auch Membern den
 *       Community-Wechsel. Bisher durften nur superadmin/moderator wechseln —
 *       ein normaler Member bekam 403, konnte also active_webapp_id nie auf
 *       seine Zweit-Community setzen und sah dort keine Kurse. Jetzt: Member
 *       duerfen in JEDE Community wechseln, in der sie Mitglied sind
 *       (user_community_memberships, beliebige Rolle). Greift mit AuthMiddleware
 *       v2.6 (Member-Context-Switch) zusammen.
 * v2.12 03.06.2026: SLOT-GATE in create() respektiert jetzt UNLIMITED_USER_IDS
 *       (Plattform-Inhaber id 1 + 18 = kontakt@michael-gluska.de) sowie
 *       tid=1 (Master-Tenant). Bisher galt der Slot-Gate fuer JEDEN nicht-
 *       superadmin — daher bekam der Inhaber-Admin (Rolle 'admin', mehrere
 *       primary-Tenants mit available=0) ueber das grosse "+"-Modal (Endpoint
 *       POST /admin/communities) ein 402 "Keine freien Slots". Jetzt wird der
 *       Gate uebersprungen und die Community gratis als 'additional' am
 *       Master-Tenant angelegt — analog zu CommunityAdditionalController v1.9.
 * v2.11 28.05.2026: SLOT-GATE in create(). Bisher legte create() (Endpoint
 *       POST /admin/communities, genutzt vom grossen "+"-Modal) JEDE Community
 *       als neuen tenant_type='primary' an — OHNE addon_communities_available
 *       zu dekrementieren und OHNE parent_tenant_id. Folge: Der Slot-Banner
 *       zaehlte nie herunter und es entstanden mehrere primary-Tenants pro
 *       Owner. Fix: Besitzt der User bereits eine primary-Community, ist die
 *       neue eine ZUSATZ-Community -> atomarer Slot-Decrement (race-safe,
 *       Rollback im catch), tenant_type='additional' + parent_tenant_id.
 *       Bei available<1 -> 402 (Frontend zeigt Kauf-Dialog). Die allererste
 *       Community (kein primary vorhanden) bleibt gratis. SuperAdmin unberuehrt.
 * v2.10 18.05.2026: Bug-Fix updateVisibility() — bei Wechsel auf 'paid'
 *       OHNE Payment-IDs (weder im Request noch in der DB) wird jetzt mit
 *       422 abgelehnt statt einen kaputten Half-Paid-State zu erzeugen
 *       (member_paid_enabled=1 mit NULL Provider-IDs). Auch
 *       syncAccessSettings() ueberspringt jetzt defensiv den Insert wenn
 *       paid ohne Provider gesetzt waere.
 * v2.9 18.05.2026: create() + updateVisibility() syncen webapp_access_settings.
 * v2.8 15.05.2026: SECURITY — list() liest role + tenant_id frisch aus der DB.
 * v2.7: create() — ApiKeyInheritanceService aufrufen.
 * v2.6: create() — niche + KI-Seeding async.
 * v2.5: SECURITY-FIX — list()-Fallback prueft tenants.owner_user_id.
 * v2.4: + is_system_protected im list()-Response + delete()-Guard.
 * v2.3: Auto-Bunny-Provisioning bei create() + Deprovisioning bei delete().
 * v2.2: create() wechselt NICHT mehr active_webapp_id + legt community_ai_config an.
 * v2.1: FIX — list() filtert nach status='active'.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\BunnyProvisionService;
use Glulando\Services\KiExpertSeedingService;
use Glulando\Services\ContentCalendarSeedingService;
use Glulando\Services\ApiKeyInheritanceService;

class CommunityListController
{
    private Database $db;

    // v2.12: User-IDs mit unbegrenztem Anlegen-Recht (Plattform-Inhaber).
    // 1 = michael.gluska@gmail.com, 18 = kontakt@michael-gluska.de
    private const UNLIMITED_USER_IDS = [1, 18];

    // v2.14: erlaubte Zahlungsarten (DB-ENUM webapps.payment_type)
    private const PAYMENT_TYPES = ['one_time', 'recurring', 'yearly'];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function getUserId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user) {
            if (!empty($user->id)) return (int)$user->id;
            if (!empty($user->sub)) return (int)$user->sub;
            if (is_array($user) && !empty($user['id'])) return (int)$user['id'];
        }
        if (!empty($GLOBALS['auth_user_id'])) return (int)$GLOBALS['auth_user_id'];
        return 0;
    }

    /**
     * v2.12: Unbegrenztes Anlegen fuer Plattform-Inhaber.
     * Greift bei superadmin-Rolle, Master-Tenant (tid=1) oder Allowlist-User.
     */
    private function isUnlimited(int $userId, string $role): bool
    {
        if ($role === 'superadmin') return true;
        if (in_array($userId, self::UNLIMITED_USER_IDS, true)) return true;
        $auth = $GLOBALS['auth_user'] ?? null;
        if ($auth && (int)($auth->tid ?? 0) === 1) return true;
        return false;
    }

    private function getDbRole(int $userId): string
    {
        if ($userId <= 0) return '';
        $u = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$userId]);
        return $u ? (string)($u->role ?? '') : '';
    }

    private function visibilityFields(string $visibility): array
    {
        return match ($visibility) {
            'paid'   => ['is_discoverable' => 1, 'join_type' => 'paid'],
            'secret' => ['is_discoverable' => 0, 'join_type' => 'invite'],
            default  => ['is_discoverable' => 1, 'join_type' => 'free'],
        };
    }

    /** v2.14: Zahlungsart validieren (Fallback one_time) */
    private function normPaymentType($v): string
    {
        return in_array($v, self::PAYMENT_TYPES, true) ? $v : 'one_time';
    }

    /**
     * v2.10: Defensive Validierung — paid ohne Provider-ID ist nie ein
     * valider State. In dem Fall wird der Insert/Update uebersprungen und
     * eine Warnung geloggt. Aufrufer muss vorher selbst validieren.
     */
    private function syncAccessSettings(int $webappId, string $visibility, ?float $joinPrice, ?string $stripeId, ?string $ds24Id): void
    {
        try {
            if ($visibility === 'paid') {
                if (empty($ds24Id) && empty($stripeId)) {
                    error_log("[CommunityList] syncAccessSettings wid={$webappId} SKIP: paid ohne Provider-ID (would create half-paid state).");
                    return;
                }
                $provider = !empty($ds24Id) ? 'digistore24' : 'stripe';
                $this->db->execute(
                    "INSERT INTO webapp_access_settings
                        (webapp_id, registration_mode, member_paid_enabled,
                         member_price_monthly, member_payment_provider,
                         member_digistore_product_id, member_stripe_price_id,
                         created_at, updated_at)
                     VALUES (?, 'open', 1, ?, ?, ?, ?, NOW(), NOW())
                     ON DUPLICATE KEY UPDATE
                        member_paid_enabled = 1,
                        member_price_monthly = VALUES(member_price_monthly),
                        member_payment_provider = VALUES(member_payment_provider),
                        member_digistore_product_id = VALUES(member_digistore_product_id),
                        member_stripe_price_id = VALUES(member_stripe_price_id),
                        updated_at = NOW()",
                    [$webappId, $joinPrice, $provider, $ds24Id, $stripeId]
                );
            } else {
                $this->db->execute(
                    "UPDATE webapp_access_settings SET member_paid_enabled = 0, updated_at = NOW() WHERE webapp_id = ?",
                    [$webappId]
                );
            }
        } catch (\Throwable $e) {
            error_log("[CommunityList] syncAccessSettings wid={$webappId} failed: " . $e->getMessage());
        }
    }

    private function autoProvisionBunny(int $webappId): void
    {
        try {
            $r = (new BunnyProvisionService())->provisionForWebApp($webappId);
            if (!$r['success']) error_log("[BunnyProvision] WebApp {$webappId} skip: " . $r['message']);
        } catch (\Throwable $e) {
            error_log("[BunnyProvision] WebApp {$webappId} exception: " . $e->getMessage());
        }
    }

    private function autoDeprovisionBunny(int $webappId): void
    {
        try {
            (new BunnyProvisionService())->deprovisionForWebApp($webappId);
        } catch (\Throwable $e) {
            error_log("[BunnyProvision] Deprovision {$webappId} exception: " . $e->getMessage());
        }
    }

    /**
     * v2.13: Community-Kontext wechseln (setzt users.active_webapp_id).
     * Berechtigung:
     *  - superadmin: jede aktive Community
     *  - sonst (admin ODER member): nur Communities, in denen der User
     *    Mitglied ist (user_community_memberships, beliebige Rolle).
     * Vorher war der Wechsel auf role='moderator' beschraenkt -> normale
     * Member bekamen 403 und konnten ihre Zweit-Community nie aktivieren.
     */
    public function switchContext(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht authentifiziert.', 401); return; }
        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $webappId = (int)($d['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('webapp_id erforderlich.', 422); return; }
        $webapp = $this->db->queryOne("SELECT id, name, emoji, subdomain, primary_color FROM webapps WHERE id = ? AND status = 'active'", [$webappId]);
        if (!$webapp) { Response::error('Community nicht gefunden.', 404); return; }
        $role = $this->getDbRole($userId);
        if ($role !== 'superadmin') {
            // v2.13: Mitgliedschaft (beliebige Rolle) genuegt — nicht mehr nur moderator.
            $access = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]);
            if (!$access) { Response::error('Kein Zugriff auf diese Community.', 403); return; }
        }
        $this->db->execute("UPDATE users SET active_webapp_id = ? WHERE id = ?", [$webappId, $userId]);
        $GLOBALS['webapp_id'] = $webappId;
        Response::success(['active_webapp_id' => $webappId, 'community_name' => ($webapp->emoji ?? '') . ' ' . $webapp->name, 'subdomain' => $webapp->subdomain, 'primary_color' => $webapp->primary_color], 'Kontext gewechselt zu: ' . $webapp->name);
    }

    public function list(array $params = []): void
    {
        $userId = $this->getUserId();
        $role = '';
        $tenantId = 0;
        if ($userId) {
            $dbUser = $this->db->queryOne("SELECT role, tenant_id FROM users WHERE id = ?", [$userId]);
            if ($dbUser) {
                $role = (string)($dbUser->role ?? '');
                $tenantId = (int)($dbUser->tenant_id ?? 0);
            }
        }

        try {
            if ($role === 'superadmin') {
                $communities = $this->db->query("SELECT id, name, emoji, subdomain, logo_url, primary_color, secondary_color, accent_color, status, visibility, join_price_eur, stripe_price_id, digistore_product_id, payment_type, is_system_protected FROM webapps WHERE status = 'active' ORDER BY id ASC");
            } elseif ($userId) {
                $communities = $this->db->query("SELECT w.id, w.name, w.emoji, w.subdomain, w.logo_url, w.primary_color, w.secondary_color, w.accent_color, w.status, w.visibility, w.join_price_eur, w.stripe_price_id, w.digistore_product_id, w.payment_type, w.is_system_protected FROM webapps w JOIN user_community_memberships ucm ON ucm.webapp_id = w.id WHERE ucm.user_id = ? AND ucm.role = 'moderator' AND w.status = 'active' ORDER BY w.id ASC", [$userId]);

                if (empty($communities) && $tenantId > 0) {
                    $ownTenant = $this->db->queryOne("SELECT id FROM tenants WHERE id = ? AND owner_user_id = ?", [$tenantId, $userId]);
                    if ($ownTenant) {
                        $communities = $this->db->query("SELECT id, name, emoji, subdomain, logo_url, primary_color, secondary_color, accent_color, status, visibility, join_price_eur, stripe_price_id, digistore_product_id, payment_type, is_system_protected FROM webapps WHERE tenant_id = ? AND status = 'active' ORDER BY id ASC", [$tenantId]);
                        foreach ($communities as $c) {
                            $this->db->execute("INSERT IGNORE INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'moderator', NOW())", [$userId, $c->id]);
                        }
                    }
                }
            } else {
                $communities = [];
            }

            $activeWid = null;
            if ($userId) { $u = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$userId]); $activeWid = $u->active_webapp_id ?? null; }

            foreach ($communities as &$c) {
                $cnt = $this->db->queryOne("SELECT COUNT(*) as cnt FROM user_community_memberships WHERE webapp_id = ? AND role = 'member'", [$c->id]);
                $fakeCnt = $this->db->queryOne("SELECT COUNT(*) as cnt FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$c->id]);
                $c->member_count = (int)($cnt->cnt ?? 0) + (int)($fakeCnt->cnt ?? 0);
                $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$c->id]);
                $c->credit_balance = (int)($bal->balance ?? 0);
                $c->is_active = ($activeWid && (int)$activeWid === (int)$c->id);
                $c->is_system_protected = (int)($c->is_system_protected ?? 0);
            }

            Response::success(['communities' => $communities ?: [], 'active_webapp_id' => $activeWid ? (int)$activeWid : null]);
        } catch (\Throwable $e) {
            Response::error('DB: ' . $e->getMessage(), 500);
        }
    }

    public function create(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Auth-Problem.', 401); return; }
        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $name = trim($d['name'] ?? ''); $subdomain = trim($d['subdomain'] ?? '');
        if (empty($name) || empty($subdomain)) { Response::error('Name + Subdomain noetig.', 422); return; }
        $subdomain = strtolower(preg_replace('/[^a-z0-9\-]/', '', $subdomain));
        if (strlen($subdomain) < 3) { Response::error('Subdomain min. 3 Zeichen.', 422); return; }
        $exists = $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$subdomain]);
        if ($exists) { Response::error('Subdomain vergeben.', 409); return; }

        $niche = trim((string)($d['niche'] ?? ''));
        $niche = mb_substr($niche, 0, 200);
        if (mb_strlen($niche) < 3) { Response::error('Nische erforderlich (mind. 3 Zeichen).', 422); return; }

        $visibility = in_array($d['visibility'] ?? '', ['public','paid','secret']) ? $d['visibility'] : 'public';
        $vf = $this->visibilityFields($visibility);

        $joinPrice = null; $stripePriceId = null; $digistoreProductId = null; $paymentType = 'one_time';
        if ($visibility === 'paid') {
            $joinPrice = isset($d['join_price_eur']) ? round((float)$d['join_price_eur'], 2) : null;
            $stripePriceId = !empty($d['stripe_price_id']) ? trim($d['stripe_price_id']) : null;
            $digistoreProductId = !empty($d['digistore_product_id']) ? trim($d['digistore_product_id']) : null;
            $paymentType = $this->normPaymentType($d['payment_type'] ?? '');
            if (empty($stripePriceId) && empty($digistoreProductId)) {
                Response::error("F\u{00fc}r kostenpflichtige Communities ist eine Stripe-Price-ID oder Digistore24-Produkt-ID Pflicht.", 422);
                return;
            }
        }

        // v2.11/v2.12: SLOT-GATE — Besitzt der User bereits eine primary-Community,
        // ist die neue eine ZUSATZ-Community und kostet einen Add-on-Slot.
        // Die allererste Community (kein primary vorhanden) bleibt gratis.
        // v2.12: Plattform-Inhaber (Allowlist / tid=1 / superadmin) sind komplett
        // vom Slot-Gate ausgenommen (unbegrenztes Anlegen).
        $role = $this->getDbRole($userId);
        $isUnlimited = $this->isUnlimited($userId, $role);
        $primaryTenant = null;
        $isAddon = false;
        if (!$isUnlimited) {
            $primaryTenant = $this->db->queryOne(
                "SELECT id, addon_communities_available FROM tenants
                 WHERE owner_user_id = ? AND tenant_type = 'primary' ORDER BY id ASC LIMIT 1",
                [$userId]
            );
            if ($primaryTenant) {
                $isAddon = true;
                if ((int)$primaryTenant->addon_communities_available < 1) {
                    Response::error("Keine freien Community-Slots. Bitte erst einen Slot \u{00fc}ber Digistore24 erwerben.", 402);
                    return;
                }
            }
        }

        // v2.11: Atomarer Slot-Decrement VOR dem Insert (race-safe). Rollback im catch.
        if ($isAddon) {
            $affected = $this->db->execute(
                "UPDATE tenants SET addon_communities_available = addon_communities_available - 1
                 WHERE id = ? AND addon_communities_available > 0",
                [(int)$primaryTenant->id]
            );
            if ((int)$affected !== 1) {
                Response::error('Slot konnte nicht reserviert werden (bitte erneut versuchen).', 409);
                return;
            }
        }

        // v2.12: Fuer unbegrenzte Inhaber die neue Community als 'additional' am
        // Master-Tenant (tid=1) anhaengen, falls vorhanden — sonst als primary.
        $unlimitedParentId = 0;
        if ($isUnlimited) {
            $auth = $GLOBALS['auth_user'] ?? null;
            $authTid = (int)($auth->tid ?? 0);
            if ($authTid > 0) {
                $pt = $this->db->queryOne("SELECT id FROM tenants WHERE id = ? AND status = 'active' LIMIT 1", [$authTid]);
                if ($pt) $unlimitedParentId = (int)$pt->id;
            }
        }

        try {
            // v2.11: Zusatz-Community als 'additional' + parent_tenant_id anlegen,
            // damit quota()->used korrekt zaehlt und der Banner herunterzaehlt.
            if ($isAddon) {
                $tenantId = $this->db->insert(
                    "INSERT INTO tenants (owner_user_id, name, subdomain, status, plan, tenant_type, parent_tenant_id, created_at)
                     VALUES (?, ?, ?, 'active', 'starter', 'additional', ?, NOW())",
                    [$userId, $name, $subdomain, (int)$primaryTenant->id]
                );
            } elseif ($isUnlimited && $unlimitedParentId > 0) {
                $tenantId = $this->db->insert(
                    "INSERT INTO tenants (owner_user_id, name, subdomain, status, plan, tenant_type, parent_tenant_id, created_at)
                     VALUES (?, ?, ?, 'active', 'starter', 'additional', ?, NOW())",
                    [$userId, $name, $subdomain, $unlimitedParentId]
                );
            } else {
                $tenantId = $this->db->insert(
                    "INSERT INTO tenants (owner_user_id, name, subdomain, status, plan, created_at)
                     VALUES (?, ?, ?, 'active', 'starter', NOW())",
                    [$userId, $name, $subdomain]
                );
            }
            $webappId = $this->db->insert(
                "INSERT INTO webapps (tenant_id, name, emoji, subdomain, niche, logo_url, primary_color, secondary_color, accent_color, visibility, is_discoverable, join_type, join_price_eur, stripe_price_id, digistore_product_id, payment_type, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW())",
                [$tenantId, $name, trim($d['emoji'] ?? '') ?: null, $subdomain, $niche, $d['logo_url'] ?? null, $d['primary_color'] ?? '#0d9488', $d['secondary_color'] ?? '#64748b', $d['accent_color'] ?? '#f59e0b', $visibility, $vf['is_discoverable'], $vf['join_type'], $joinPrice, $stripePriceId, $digistoreProductId, $paymentType]
            );
            $this->db->insert("INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'moderator', NOW())", [$userId, $webappId]);
            $this->db->execute("INSERT IGNORE INTO webapp_credits (webapp_id, balance) VALUES (?, 0)", [$webappId]);
            $this->db->execute("INSERT IGNORE INTO community_ai_config (webapp_id, fake_members_enabled, fake_members_count, fake_members_auto_retire, created_at, updated_at) VALUES (?, 0, 5, 1, NOW(), NOW())", [$webappId]);

            $this->syncAccessSettings((int)$webappId, $visibility, $joinPrice, $stripePriceId, $digistoreProductId);
            $this->autoProvisionBunny((int)$webappId);

            $inheritResult = ['copied' => 0, 'skipped' => 0];
            try {
                $inheritResult = ApiKeyInheritanceService::inheritForWebapp((int)$webappId, (int)$userId);
            } catch (\Throwable $e) {
                error_log("[CommunityCreate] ApiKeyInheritance failed wid={$webappId}: " . $e->getMessage());
            }

            $seedWid = (int)$webappId;
            $seedNiche = $niche;
            $seedCom = $name;
            register_shutdown_function(function () use ($seedWid, $seedNiche, $seedCom) {
                if (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); }
                @ignore_user_abort(true);
                @set_time_limit(180);
                try {
                    KiExpertSeedingService::seedFromNiche($seedWid, $seedNiche, $seedCom);
                } catch (\Throwable $e) {
                    error_log("[CommunityCreate] Expert seeding failed wid={$seedWid}: " . $e->getMessage());
                }
                try {
                    ContentCalendarSeedingService::seedForWebapp($seedWid, $seedNiche, $seedCom);
                } catch (\Throwable $e) {
                    error_log("[CommunityCreate] Calendar seeding failed wid={$seedWid}: " . $e->getMessage());
                }
            });

            $responseData = [
                'webapp_id' => $webappId,
                'subdomain' => $subdomain . '.glulando.de',
                'visibility' => $visibility,
                'niche' => $niche,
                'seeding_started' => true,
                'api_keys_inherited' => (int)($inheritResult['copied'] ?? 0),
            ];
            if ($visibility === 'paid') {
                $thankYouUrl = "https://{$subdomain}.glulando.de/join?danke=1";
                $joinUrl = "https://{$subdomain}.glulando.de/join";
                $ipnUrl = "https://{$subdomain}.glulando.de/api/v1/webhooks/digistore24/member";
                $responseData['payment'] = [
                    'price_eur' => $joinPrice,
                    'stripe_price_id' => $stripePriceId,
                    'digistore_product_id' => $digistoreProductId,
                    'payment_type' => $paymentType,
                    'thank_you_url' => $thankYouUrl,
                    'join_url' => $joinUrl,
                    'ipn_url' => $ipnUrl,
                ];
            }
            Response::success($responseData, 'Community erstellt!', 201);
        } catch (\Throwable $e) {
            // v2.11: Slot zurueckbuchen bei Fehler.
            if ($isAddon && $primaryTenant) {
                try {
                    $this->db->execute(
                        "UPDATE tenants SET addon_communities_available = addon_communities_available + 1 WHERE id = ?",
                        [(int)$primaryTenant->id]
                    );
                } catch (\Throwable $e2) {
                    error_log("[CommunityCreate] Slot-Rollback failed: " . $e2->getMessage());
                }
            }
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
    }

    /** v2.10: Bei paid ohne IDs (weder Request noch DB) -> 422 Sackgasse-Schutz */
    public function updateVisibility(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Auth-Problem.', 401); return; }
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt.', 422); return; }

        $role = $this->getDbRole($userId);
        if ($role !== 'superadmin') {
            $access = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ? AND role = 'moderator'", [$userId, $id]);
            if (!$access) { Response::error('Kein Zugriff.', 403); return; }
        }

        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $visibility = in_array($d['visibility'] ?? '', ['public','paid','secret']) ? $d['visibility'] : null;
        if (!$visibility) { Response::error('Ungueltige Visibility.', 422); return; }

        // v2.10: Bei Wechsel auf paid pruefen ob mindestens eine ID verfuegbar
        // sein wird (Request ODER bereits in DB). Sonst entstehen Half-Paid-States.
        if ($visibility === 'paid') {
            $reqStripe = !empty($d['stripe_price_id']) ? trim($d['stripe_price_id']) : null;
            $reqDs24 = !empty($d['digistore_product_id']) ? trim($d['digistore_product_id']) : null;
            if (empty($reqStripe) && empty($reqDs24)) {
                $existing = $this->db->queryOne("SELECT stripe_price_id, digistore_product_id FROM webapps WHERE id = ?", [$id]);
                $hasExisting = $existing && (!empty($existing->stripe_price_id) || !empty($existing->digistore_product_id));
                if (!$hasExisting) {
                    Response::error("F\u{00fc}r kostenpflichtige Communities ist eine Stripe-Price-ID oder Digistore24-Produkt-ID Pflicht. Bitte trage sie im Payment-Tab ein bevor du auf 'paid' wechselst.", 422);
                    return;
                }
            }
        }

        $vf = $this->visibilityFields($visibility);
        $updates = "visibility = ?, is_discoverable = ?, join_type = ?";
        $params_arr = [$visibility, $vf['is_discoverable'], $vf['join_type']];

        $newPrice = null; $newStripe = null; $newDs24 = null;
        if ($visibility === 'paid') {
            if (isset($d['join_price_eur'])) { $newPrice = round((float)$d['join_price_eur'], 2); $updates .= ", join_price_eur = ?"; $params_arr[] = $newPrice; }
            if (!empty($d['stripe_price_id'])) { $newStripe = trim($d['stripe_price_id']); $updates .= ", stripe_price_id = ?"; $params_arr[] = $newStripe; }
            if (!empty($d['digistore_product_id'])) { $newDs24 = trim($d['digistore_product_id']); $updates .= ", digistore_product_id = ?"; $params_arr[] = $newDs24; }
            if (isset($d['payment_type'])) { $updates .= ", payment_type = ?"; $params_arr[] = $this->normPaymentType($d['payment_type']); }
        }

        $params_arr[] = $id;
        $this->db->execute("UPDATE webapps SET {$updates} WHERE id = ?", $params_arr);

        if ($visibility === 'paid' && ($newPrice === null || (empty($newStripe) && empty($newDs24)))) {
            $row = $this->db->queryOne("SELECT join_price_eur, stripe_price_id, digistore_product_id FROM webapps WHERE id = ?", [$id]);
            if ($row) {
                if ($newPrice === null) $newPrice = $row->join_price_eur !== null ? (float)$row->join_price_eur : null;
                if (empty($newStripe))  $newStripe = $row->stripe_price_id ?? null;
                if (empty($newDs24))    $newDs24 = $row->digistore_product_id ?? null;
            }
        }
        $this->syncAccessSettings((int)$id, $visibility, $newPrice, $newStripe, $newDs24);

        Response::success(['visibility' => $visibility], 'Sichtbarkeit aktualisiert.');
    }

    public function detail(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $c = $this->db->queryOne("SELECT * FROM webapps WHERE id = ?", [$id]);
        if (!$c) { Response::error('Nicht gefunden.', 404); return; }
        Response::success(['community' => $c]);
    }

    public function delete(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht authentifiziert.', 401); return; }
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt.', 422); return; }

        $role = $this->getDbRole($userId);

        $webapp = $this->db->queryOne("SELECT id, name, tenant_id, is_system_protected FROM webapps WHERE id = ? AND status = 'active'", [$id]);
        if (!$webapp) { Response::error('Community nicht gefunden.', 404); return; }

        if ((int)($webapp->is_system_protected ?? 0) === 1) {
            Response::error("Diese System-Community ist gesch\u{00fc}tzt und kann nicht gel\u{00f6}scht werden.", 403);
            return;
        }

        if ($role !== 'superadmin') {
            $access = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ? AND role = 'moderator'", [$userId, $id]);
            if (!$access) { Response::error('Kein Zugriff.', 403); return; }
        }

        $remaining = $this->db->queryOne("SELECT COUNT(*) as cnt FROM webapps w JOIN user_community_memberships ucm ON ucm.webapp_id = w.id WHERE ucm.user_id = ? AND ucm.role = 'moderator' AND w.status = 'active'", [$userId]);
        if ($role !== 'superadmin' && (int)($remaining->cnt ?? 0) <= 1) {
            Response::error('Die letzte Community kann nicht geloescht werden.', 422);
            return;
        }

        try {
            // v2.11: Beim Loeschen einer Zusatz-Community den Slot zurueckbuchen,
            // damit der Admin ihn erneut verwenden kann.
            $tRow = $this->db->queryOne(
                "SELECT tenant_type, parent_tenant_id FROM tenants WHERE id = ?",
                [(int)$webapp->tenant_id]
            );
            if ($tRow && ($tRow->tenant_type ?? '') === 'additional' && !empty($tRow->parent_tenant_id)) {
                $this->db->execute(
                    "UPDATE tenants SET addon_communities_available = addon_communities_available + 1 WHERE id = ?",
                    [(int)$tRow->parent_tenant_id]
                );
            }

            $this->autoDeprovisionBunny($id);
            $this->db->execute("UPDATE webapps SET status = 'deleted' WHERE id = ?", [$id]);
            $this->db->execute("UPDATE tenants SET status = 'deleted' WHERE id = ?", [(int)$webapp->tenant_id]);
            $this->db->execute("DELETE FROM user_community_memberships WHERE webapp_id = ?", [$id]);

            $u = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$userId]);
            if ((int)($u->active_webapp_id ?? 0) === $id) {
                $other = $this->db->queryOne("SELECT w.id FROM webapps w JOIN user_community_memberships ucm ON ucm.webapp_id = w.id WHERE ucm.user_id = ? AND ucm.role = 'moderator' AND w.status = 'active' AND w.id != ? LIMIT 1", [$userId, $id]);
                if ($other) {
                    $this->db->execute("UPDATE users SET active_webapp_id = ? WHERE id = ?", [$other->id, $userId]);
                }
            }
            Response::success(['deleted_id' => $id], 'Community "' . $webapp->name . '" wurde entfernt.');
        } catch (\Throwable $e) {
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
    }
}
