<?php
/**
 * glulando.de — Community Display Name Helper v1.0
 * v1.0 (2026-07-18): Zentrale Aufloesung der sichtbaren Namen in der Community.
 *      Bisher waren beide Namen ueber mehrere Dateien verstreut und leiteten
 *      sich hart aus dem Admin-Klarnamen ab (u.name / "KI-Assistent von X").
 *      Jetzt frei einstellbar, webapp-weit:
 *        - Admin-Name  -> webapp_settings.community_admin_name
 *        - KI-Coach     -> webapp_ai_settings.agent_name (existiert bereits)
 *      Fail-safe: leere Werte fallen auf den bisherigen Klarnamen zurueck,
 *      d.h. bestehendes Verhalten bleibt erhalten, solange nichts gesetzt ist.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CommunityDisplayNameHelper
{
    /**
     * Frei gewaehlter Anzeigename fuer manuelle Admin-Posts/Kommentare.
     * Leer -> null (Aufrufer nutzt dann u.name via COALESCE wie bisher).
     */
    public static function adminName(int $webappId): ?string
    {
        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT setting_value FROM webapp_settings
             WHERE webapp_id = ? AND setting_key = 'community_admin_name' LIMIT 1",
            [$webappId]
        );
        $name = trim((string)($row->setting_value ?? ''));
        return $name !== '' ? mb_substr($name, 0, 100) : null;
    }

    /**
     * Sichtbarer Name des KI-Coachs. Prioritaet:
     *   1) webapp_ai_settings.agent_name (frei einstellbar)
     *   2) "KI-Assistent von {Admin-Vorname}" (bisheriger Fallback)
     */
    public static function aiCoachName(int $webappId, ?int $adminId = null): string
    {
        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT agent_name FROM webapp_ai_settings WHERE webapp_id = ? LIMIT 1",
            [$webappId]
        );
        $name = trim((string)($row->agent_name ?? ''));
        if ($name !== '') return mb_substr($name, 0, 100);

        // Fallback: bisheriger Klarname-abgeleiteter Name
        if ($adminId === null) {
            $a = $db->queryOne(
                "SELECT id FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role IN ('admin','superadmin') LIMIT 1",
                [$webappId]
            );
            $adminId = $a ? (int)$a->id : null;
        }
        if (!$adminId) return 'KI-Assistent';
        $u = $db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$adminId]);
        $first = trim((string)($u->first_name ?? ''));
        if ($first === '' && !empty($u->name)) $first = explode(' ', trim((string)$u->name))[0];
        return 'KI-Assistent von ' . ($first ?: 'Coach');
    }

    /**
     * Save-Helper fuer den Admin-Namen (UPSERT auf webapp_settings).
     * Leerer Wert loescht den Override (zurueck zu u.name).
     */
    public static function saveAdminName(int $webappId, string $name): void
    {
        $db = Database::getInstance();
        $name = trim($name);
        if ($name === '') {
            $db->execute(
                "DELETE FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'community_admin_name'",
                [$webappId]
            );
            return;
        }
        $name = mb_substr($name, 0, 100);
        $existing = $db->queryOne(
            "SELECT id FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'community_admin_name' LIMIT 1",
            [$webappId]
        );
        if ($existing) {
            $db->execute(
                "UPDATE webapp_settings SET setting_value = ? WHERE id = ?",
                [$name, $existing->id]
            );
        } else {
            $db->insert(
                "INSERT INTO webapp_settings (webapp_id, setting_key, setting_value) VALUES (?, 'community_admin_name', ?)",
                [$webappId, $name]
            );
        }
    }
}
