<?php
/**
 * glulando.de — ContractHelper v1.0
 * Erstellt AV-Vertraege (TOS + Data Processing) bei Admin-Signup.
 */

namespace Glulando\Helpers;

use Glulando\Core\Database;

class ContractHelper
{
    /**
     * Erstellt TOS + AV-Vertrag fuer einen neuen Tenant.
     */
    public static function createSignupContracts(int $tenantId, int $userId, string $tosVersion = '1.0'): void
    {
        $db = Database::getInstance();
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        // AGB / Terms of Service
        $db->insert(
            "INSERT INTO contracts (tenant_id, type, version, signed_at, signed_by_user_id, ip_address, created_at) 
             VALUES (?, 'tos', ?, NOW(), ?, ?, NOW())",
            [$tenantId, $tosVersion, $userId, $ip]
        );

        // Auftragsverarbeitungsvertrag (AVV / Data Processing Agreement)
        $db->insert(
            "INSERT INTO contracts (tenant_id, type, version, signed_at, signed_by_user_id, ip_address, created_at) 
             VALUES (?, 'data_processing', ?, NOW(), ?, ?, NOW())",
            [$tenantId, $tosVersion, $userId, $ip]
        );
    }
}
