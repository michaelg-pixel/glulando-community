<?php
/**
 * glulando.de — API Key Inheritance Service v1.1 (15.05.2026)
 *
 * v1.1: + propagateMasterKey() — bei Update eines SuperAdmin-Keys werden alle
 *       auto_provisioned=1 Kopien in Plattform-Admin-Webapps automatisch
 *       mit-synchronisiert. Verhindert Master-Slave-Drift (z.B. wenn Key
 *       ablaeuft und in Hauptcommunity neu eingetragen wird, aber Sub-Communities
 *       noch den alten Key haben).
 *
 * Kopiert beim Anlegen einer NEUEN Community automatisch die share_with_tenant=1
 * API-Keys aus der Superadmin-Hauptcommunity in die neue Webapp — aber NUR fuer
 * Owner-Emails die auf der Plattform-Admin-Whitelist stehen.
 *
 * Whitelist:  platform_settings.platform_admin_emails (CSV)
 *
 * Fremdkunden bekommen NICHTS uebertragen (Kostenschutz fuer Plattform).
 * Plattform-Admins (Michael) sehen die Keys sofort in /admin/integrations.
 *
 * Idempotent: Bestehende provider_id-Eintraege werden uebersprungen.
 * Markiert die kopierten Eintraege als auto_provisioned=1 — Admin kann sie
 * deaktivieren aber nicht versehentlich loeschen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ApiKeyInheritanceService
{
    /**
     * Erbt API-Keys vom Superadmin in die Ziel-Webapp.
     *
     * @return array{copied:int, skipped:int, reason?:string}
     */
    public static function inheritForWebapp(int $webappId, int $ownerUserId): array
    {
        $db = Database::getInstance();

        if ($webappId <= 0 || $ownerUserId <= 0) {
            return ['copied' => 0, 'skipped' => 0, 'reason' => 'invalid_params'];
        }

        // Owner-Email lesen
        $owner = $db->queryOne("SELECT email, role FROM users WHERE id = ? LIMIT 1", [$ownerUserId]);
        if (!$owner) {
            return ['copied' => 0, 'skipped' => 0, 'reason' => 'owner_not_found'];
        }

        // Whitelist-Check: Owner muss Plattform-Admin sein (per Whitelist ODER superadmin-Rolle).
        if (!self::isPlatformAdmin($db, (string)$owner->email, (string)($owner->role ?? ''))) {
            return ['copied' => 0, 'skipped' => 0, 'reason' => 'not_platform_admin'];
        }

        // Source-Keys: alle share_with_tenant=1 + active aus Webapps die einem Superadmin gehoeren.
        $sourceKeys = $db->query(
            "SELECT wai.provider_id, wai.api_key_enc, wai.api_endpoint, wai.auth_type,
                    wai.auth_header, wai.auth_prefix, wai.config_json, wai.custom_name, wai.custom_category
             FROM webapp_api_integrations wai
             JOIN webapps w_src ON w_src.id = wai.webapp_id
             JOIN tenants t_src ON t_src.id = w_src.tenant_id
             JOIN users u_src ON u_src.id = t_src.owner_user_id
             WHERE wai.share_with_tenant = 1
               AND wai.active = 1
               AND w_src.status = 'active'
               AND u_src.role = 'superadmin'
               AND wai.webapp_id != ?
             ORDER BY wai.provider_id ASC"
        , [$webappId]);

        if (empty($sourceKeys)) {
            return ['copied' => 0, 'skipped' => 0, 'reason' => 'no_source_keys'];
        }

        $copied = 0;
        $skipped = 0;

        foreach ($sourceKeys as $src) {
            // Bereits vorhanden? -> skip (Idempotenz)
            if ($src->provider_id) {
                $exists = $db->queryOne(
                    "SELECT id FROM webapp_api_integrations WHERE webapp_id = ? AND provider_id = ? LIMIT 1",
                    [$webappId, $src->provider_id]
                );
                if ($exists) { $skipped++; continue; }
            }

            try {
                $db->insert(
                    "INSERT INTO webapp_api_integrations
                       (webapp_id, provider_id, custom_name, custom_category, api_key_enc, api_endpoint,
                        auth_type, auth_header, auth_prefix, config_json, active, share_with_tenant, auto_provisioned)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1)",
                    [
                        $webappId,
                        $src->provider_id,
                        $src->custom_name,
                        $src->custom_category,
                        $src->api_key_enc,
                        $src->api_endpoint,
                        $src->auth_type ?: 'bearer',
                        $src->auth_header ?: 'Authorization',
                        $src->auth_prefix ?: 'Bearer',
                        is_string($src->config_json) ? $src->config_json : ($src->config_json ? json_encode($src->config_json) : null),
                    ]
                );
                $copied++;
            } catch (\Throwable $e) {
                error_log("[ApiKeyInheritance] Fehler beim Kopieren provider {$src->provider_id} -> webapp {$webappId}: " . $e->getMessage());
            }
        }

        if ($copied > 0) {
            error_log("[ApiKeyInheritance] webapp={$webappId} owner={$ownerUserId}: {$copied} Keys kopiert, {$skipped} skipped.");
        }

        return ['copied' => $copied, 'skipped' => $skipped];
    }

    /**
     * v1.1: Wenn ein SuperAdmin seinen Master-Key aktualisiert hat,
     * verteile den neuen Wert an alle auto_provisioned=1 Kopien.
     *
     * Wird aufgerufen aus ApiIntegrationController::update() nach erfolgreichem Save.
     *
     * @return array{synced:int, reason?:string}
     */
    public static function propagateMasterKey(int $integrationId): array
    {
        $db = Database::getInstance();

        // Master-Eintrag lesen — nur wenn share_with_tenant=1 + Owner=superadmin
        $master = $db->queryOne(
            "SELECT wai.id, wai.webapp_id, wai.provider_id, wai.api_key_enc, wai.api_endpoint,
                    wai.auth_type, wai.auth_header, wai.auth_prefix, wai.config_json,
                    wai.share_with_tenant, wai.active, u.role AS owner_role
             FROM webapp_api_integrations wai
             JOIN webapps w ON w.id = wai.webapp_id
             JOIN tenants t ON t.id = w.tenant_id
             JOIN users u ON u.id = t.owner_user_id
             WHERE wai.id = ? LIMIT 1",
            [$integrationId]
        );

        if (!$master) return ['synced' => 0, 'reason' => 'not_found'];
        if (($master->owner_role ?? '') !== 'superadmin') return ['synced' => 0, 'reason' => 'not_superadmin'];
        if (!$master->share_with_tenant) return ['synced' => 0, 'reason' => 'not_shared'];
        if (!$master->provider_id) return ['synced' => 0, 'reason' => 'custom_provider_unsupported'];

        // Alle auto_provisioned=1 Kopien fuer DIESEN provider_id finden
        $synced = $db->execute(
            "UPDATE webapp_api_integrations
                SET api_key_enc = ?,
                    api_endpoint = ?,
                    auth_type = ?,
                    auth_header = ?,
                    auth_prefix = ?,
                    config_json = ?,
                    test_status = 'untested',
                    tested_at = NULL
              WHERE provider_id = ?
                AND auto_provisioned = 1
                AND webapp_id != ?",
            [
                $master->api_key_enc,
                $master->api_endpoint,
                $master->auth_type ?: 'bearer',
                $master->auth_header ?: 'Authorization',
                $master->auth_prefix ?: 'Bearer',
                is_string($master->config_json) ? $master->config_json : ($master->config_json ? json_encode($master->config_json) : null),
                $master->provider_id,
                $master->webapp_id,
            ]
        );

        if ($synced > 0) {
            error_log("[ApiKeyInheritance] propagateMasterKey: provider {$master->provider_id} -> {$synced} Kopien synchronisiert");
        }

        return ['synced' => (int)$synced];
    }

    /**
     * Whitelist-Check: ist die Email ein Plattform-Admin?
     * - role='superadmin' immer
     * - sonst: Email muss in platform_settings.platform_admin_emails (CSV) sein
     */
    public static function isPlatformAdmin(Database $db, string $email, string $role = ''): bool
    {
        if ($role === 'superadmin') return true;

        $row = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'platform_admin_emails' LIMIT 1");
        if (!$row || empty($row->value)) return false;

        $list = array_filter(array_map('trim', explode(',', strtolower((string)$row->value))));
        return in_array(strtolower(trim($email)), $list, true);
    }
}
