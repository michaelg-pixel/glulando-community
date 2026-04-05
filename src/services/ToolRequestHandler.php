<?php
/**
 * glulando.de — Tool Request Handler v1.0
 * Parsed tool_request-Bloecke aus KI-Antworten und queued Tool-Generierung.
 *
 * Erwartet:
 * ```tool_request
 * {"course_id":123,"tool_name":"BMI Rechner","tool_description":"...","tool_type":"calculator"}
 * ```
 *
 * Aufruf: ToolRequestHandler::process($responseText, $webappId, $userId);
 * Return: Bereinigter Text (ohne tool_request Block)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ToolRequestHandler
{
    /**
     * Parsed tool_request aus KI-Antwort, queued Erstellung, gibt bereinigten Text zurueck.
     */
    public static function process(string $text, int $webappId, int $userId): string
    {
        if (!str_contains($text, 'tool_request')) return $text;

        $pattern = '/```tool_request\s*([\s\S]*?)```/';
        if (!preg_match($pattern, $text, $match)) return $text;

        $json = trim($match[1]);
        $data = json_decode($json, true);
        if (!$data || empty($data['course_id']) || empty($data['tool_name'])) {
            return preg_replace($pattern, '', $text);
        }

        $db = Database::getInstance();
        $courseId = (int)$data['course_id'];

        // Kurs existiert und gehoert zur WebApp?
        $course = $db->queryOne(
            "SELECT id FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $webappId]
        );
        if (!$course) return preg_replace($pattern, '', $text);

        // Doppelt-Check: Tool mit gleichem Namen schon vorhanden?
        $exists = $db->queryOne(
            "SELECT id FROM course_tools WHERE course_id = ? AND webapp_id = ? AND name = ? AND code_status IN ('ready','generating','idea')",
            [$courseId, $webappId, $data['tool_name']]
        );
        if ($exists) return preg_replace($pattern, '', $text);

        // Rate-Limit: Max 3 tool_requests pro Stunde pro WebApp
        $recent = $db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_generation_queue WHERE webapp_id = ? AND task_type = 'tool_generation' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [$webappId]
        );
        if ((int)($recent->cnt ?? 0) >= 3) return preg_replace($pattern, '', $text);

        // Tool-Idee in DB anlegen
        $toolId = $db->insert(
            "INSERT INTO course_tools (webapp_id, course_id, name, description, tool_type, icon, has_persistence, code_status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, 'idea', NOW())",
            [
                $webappId, $courseId,
                mb_substr($data['tool_name'], 0, 200),
                mb_substr($data['tool_description'] ?? '', 0, 1000),
                $data['tool_type'] ?? 'calculator',
                "\xF0\x9F\x9B\xA0",
            ]
        );

        if (!$toolId) return preg_replace($pattern, '', $text);

        // Queue-Eintrag fuer sofortige Generierung (Prioritaet 2 = hoch)
        $db->insert(
            "INSERT INTO course_generation_queue (webapp_id, course_id, task_type, status, priority, payload, created_at)
             VALUES (?, ?, 'tool_generation', 'pending', 2, ?, NOW())",
            [$webappId, $courseId, json_encode([
                'course_id'    => $courseId,
                'tool_id'      => $toolId,
                'personalized' => true,
                'user_id'      => $userId,
                'reason'       => 'sales_conversation',
            ])]
        );

        error_log("ToolRequestHandler: Tool '{$data['tool_name']}' queued fuer Kurs #{$courseId} (WebApp #{$webappId})");

        return preg_replace($pattern, '', $text);
    }
}
