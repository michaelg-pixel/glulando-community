<?php
/**
 * glulando.de — Agent Tool Request Parser v1.0
 * Erkennt tool_request Bloecke in Agent-Antworten und triggert
 * die personalisierte Tool-Erstellung.
 *
 * Der Agent schreibt im Chat:
 *   "Ich baue dir dazu einen Hashtag-Generator!"
 *   ```tool_request
 *   {"course_id":42,"tool_name":"Hashtag-Generator","tool_description":"...","tool_type":"generator","member_need":"..."}
 *   ```
 *
 * Dieser Parser:
 * 1. Extrahiert den JSON-Block
 * 2. Speichert die Tool-Anfrage in agent_context
 * 3. Queued die Tool-Erstellung
 * 4. Entfernt den Block aus der sichtbaren Nachricht
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AgentToolRequestParser
{
    /**
     * Prueft Agent-Antwort auf tool_request Block
     * Gibt bereinigte Nachricht zurueck (ohne JSON-Block)
     */
    public static function processResponse(string $response, int $webappId, int $userId): string
    {
        // tool_request Block suchen
        $pattern = '/```tool_request\s*(\{[\s\S]*?\})\s*```/';
        if (!preg_match($pattern, $response, $m)) return $response;

        $json = json_decode(trim($m[1]), true);
        if (!$json || empty($json['tool_name'])) return $response;

        // Tool-Anfrage verarbeiten
        try {
            self::handleRequest($webappId, $userId, $json);
        } catch (\Throwable $e) {
            error_log("AgentToolRequest: " . $e->getMessage());
        }

        // JSON-Block aus sichtbarer Nachricht entfernen
        return trim(preg_replace($pattern, '', $response));
    }

    /**
     * Speichert Anfrage + Queued die Erstellung
     */
    private static function handleRequest(int $wid, int $uid, array $req): void
    {
        $db = Database::getInstance();
        $courseId = (int)($req['course_id'] ?? 0);
        $toolName = $req['tool_name'] ?? 'Persoenliches Tool';
        $toolDesc = $req['tool_description'] ?? $toolName;
        $toolType = $req['tool_type'] ?? 'calculator';
        $memberNeed = $req['member_need'] ?? '';

        // Anfrage in agent_context speichern (fuer Kontext bei naechstem Chat)
        $db->execute(
            "INSERT INTO agent_context (webapp_id, user_id, context_key, context_value, expires_at, created_at)
             VALUES (?, ?, 'pending_tool_request', ?, DATE_ADD(NOW(), INTERVAL 7 DAY), NOW())
             ON DUPLICATE KEY UPDATE context_value = VALUES(context_value), expires_at = VALUES(expires_at)",
            [$wid, $uid, json_encode($req)]
        );

        // Tool direkt erstellen (nicht warten auf Kauf)
        // Wenn Kurs noch nicht gekauft → Tool wird trotzdem gebaut als Goodwill
        $existingTool = $db->queryOne(
            "SELECT id FROM course_tools WHERE webapp_id = ? AND course_id = ? AND name = ? LIMIT 1",
            [$wid, $courseId, $toolName]
        );

        if (!$existingTool) {
            // Tool-Idee in DB speichern
            $toolId = $db->insert(
                "INSERT INTO course_tools (webapp_id, course_id, name, description, tool_type, icon, has_persistence, storage_schema, code_status) VALUES (?, ?, ?, ?, ?, ?, 1, ?, 'idea')",
                [$wid, $courseId, $toolName, $toolDesc . ($memberNeed ? "\nMember-Wunsch: {$memberNeed}" : ''),
                 $toolType, self::getIcon($toolType), json_encode(['user_data'])]
            );

            // Sofort in Queue → Cron baut es innerhalb 1-2 Min
            $db->insert(
                "INSERT INTO course_generation_queue (webapp_id, task_type, payload, priority, status) VALUES (?, 'tools', ?, 10, 'pending')",
                [$wid, json_encode([
                    'course_id' => $courseId,
                    'user_id' => $uid,
                    'tool_id' => $toolId,
                    'personalized' => true,
                    'member_need' => $memberNeed,
                ])]
            );

            error_log("[AgentToolRequest] Queued: \"{$toolName}\" for Course {$courseId}, User {$uid}");
        }
    }

    private static function getIcon(string $type): string
    {
        return match ($type) {
            'calculator' => "\xF0\x9F\x93\x8A",
            'tracker'    => "\xF0\x9F\x93\x88",
            'planner'    => "\xF0\x9F\x93\x85",
            'generator'  => "\xE2\x9A\xA1",
            'checker'    => "\xE2\x9C\x85",
            'quiz'       => "\xF0\x9F\xA7\xA0",
            'template'   => "\xF0\x9F\x93\x8B",
            default      => "\xF0\x9F\x9B\xA0",
        };
    }
}
