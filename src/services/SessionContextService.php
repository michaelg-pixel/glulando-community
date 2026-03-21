<?php
/**
 * glulando.de — Session Context Service v1.0
 * Session-Gedaechtnis fuer die KI-Bubble.
 * Merkt sich aufgeschobene Tasks, letzte Seite, offene Fragen.
 * TTL-basiert: Kontexte laufen automatisch ab.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SessionContextService
{
    private Database $db;

    private const DEFAULT_TTL = 86400; // 24h

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Kontext speichern/updaten.
     * @param int $ttl Sekunden bis Ablauf (0 = kein Ablauf)
     */
    public function set(int $userId, int $wid, string $key, array $value, int $ttl = 0): void
    {
        $expires = $ttl > 0 ? date('Y-m-d H:i:s', time() + $ttl) : null;
        $json = json_encode($value, JSON_UNESCAPED_UNICODE);

        $existing = $this->db->queryOne(
            "SELECT id FROM agent_context WHERE user_id = ? AND webapp_id = ? AND context_key = ?",
            [$userId, $wid, $key]
        );

        if ($existing) {
            $this->db->execute(
                "UPDATE agent_context SET context_value = ?, expires_at = ?, updated_at = NOW() WHERE id = ?",
                [$json, $expires, $existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO agent_context (webapp_id, user_id, context_key, context_value, expires_at) VALUES (?, ?, ?, ?, ?)",
                [$wid, $userId, $key, $json, $expires]
            );
        }
    }

    /** Kontext lesen (nur wenn nicht abgelaufen) */
    public function get(int $userId, int $wid, string $key): ?array
    {
        $row = $this->db->queryOne(
            "SELECT context_value FROM agent_context WHERE user_id = ? AND webapp_id = ? AND context_key = ? AND (expires_at IS NULL OR expires_at > NOW())",
            [$userId, $wid, $key]
        );
        return $row ? json_decode($row->context_value, true) : null;
    }

    /** Alle aktiven Kontexte eines Users */
    public function getAll(int $userId, int $wid): array
    {
        $rows = $this->db->query(
            "SELECT context_key, context_value, expires_at FROM agent_context WHERE user_id = ? AND webapp_id = ? AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY updated_at DESC LIMIT 20",
            [$userId, $wid]
        );
        $result = [];
        foreach ($rows as $r) {
            $result[$r->context_key] = json_decode($r->context_value, true);
        }
        return $result;
    }

    /** Kontext loeschen */
    public function delete(int $userId, int $wid, string $key): void
    {
        $this->db->execute(
            "DELETE FROM agent_context WHERE user_id = ? AND webapp_id = ? AND context_key = ?",
            [$userId, $wid, $key]
        );
    }

    /** Aufgeschobenen Task speichern ("mach ich spaeter") */
    public function deferTask(int $userId, int $wid, string $task, int $remindInHours = 24): void
    {
        $this->set($userId, $wid, 'deferred_task', [
            'task' => $task,
            'deferred_at' => date('Y-m-d H:i:s'),
            'remind_at' => date('Y-m-d H:i:s', time() + ($remindInHours * 3600)),
        ], $remindInHours * 3600 + 3600); // TTL: remind + 1h
    }

    /** Letzte Seite/Aktion speichern */
    public function saveLastAction(int $userId, int $wid, string $page, string $action = ''): void
    {
        $this->set($userId, $wid, 'last_action', [
            'page' => $page,
            'action' => $action,
            'at' => date('Y-m-d H:i:s'),
        ], self::DEFAULT_TTL);
    }

    /** Prompt-Block fuer den System-Prompt bauen */
    public function getPromptBlock(int $userId, int $wid): string
    {
        $contexts = $this->getAll($userId, $wid);
        if (empty($contexts)) return '';

        $lines = ["SESSION-KONTEXT (was der User aufgeschoben/angefangen hat):"];

        if (isset($contexts['deferred_task'])) {
            $t = $contexts['deferred_task'];
            $lines[] = "- Aufgeschobene Aufgabe: \"{$t['task']}\" (seit {$t['deferred_at']})";
            $lines[] = "  Erinnere den User freundlich daran wenn passend.";
        }

        if (isset($contexts['last_action'])) {
            $a = $contexts['last_action'];
            $lines[] = "- Letzte Aktion: {$a['page']}" . ($a['action'] ? " ({$a['action']})" : '');
        }

        if (isset($contexts['current_goal'])) {
            $g = $contexts['current_goal'];
            $lines[] = "- Aktuelles Ziel: {$g['goal']}";
        }

        return count($lines) > 1 ? implode("\n", $lines) : '';
    }

    /** Abgelaufene Kontexte bereinigen (Cron) */
    public static function cleanup(): int
    {
        $db = Database::getInstance();
        return $db->execute("DELETE FROM agent_context WHERE expires_at IS NOT NULL AND expires_at < NOW()");
    }
}
