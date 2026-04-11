<?php
/**
 * glulando.de — LearningPathAgentContext v1.0
 * Injiziert Lernpfad-Faehigkeiten in den Agent-System-Prompt.
 *
 * Wird in AgentSystemPromptBuilder eingebunden.
 * Gibt dem Agent die Faehigkeit:
 * - Lernpfade zu erstellen via AiCurationEngine
 * - [LEARNING_PATH:id] Marker in Antworten einzufuegen
 * - Bestehende Lernpfade des Members zu kennen
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LearningPathAgentContext
{
    /**
     * Kontext-Block fuer den Agent-System-Prompt.
     */
    public static function build(int $webappId, int $userId): string
    {
        $db = Database::getInstance();
        $lines = [];

        // Pruefen ob Feature aktiv
        $settings = $db->queryOne(
            "SELECT * FROM ai_bundle_settings WHERE webapp_id = ? AND enabled = 1", [$webappId]
        );
        if (!$settings) return '';

        // Verfuegbare Videos zaehlen
        $available = $db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_videos cv
             JOIN courses c ON c.id = cv.course_id
             WHERE c.webapp_id = ? AND c.status = 'published' AND cv.ai_bundle_available = 1",
            [$webappId]
        );
        $videoCount = (int)($available->cnt ?? 0);
        if ($videoCount < 2) return '';

        $lines[] = "\n=== PERSONALISIERTE LERNPFADE ===";
        $lines[] = "Du kannst personalisierte Lernpfade erstellen! {$videoCount} Videos stehen zur Verfuegung.";

        // Bestehende Lernpfade des Members
        $paths = $db->query(
            "SELECT lp.id, lp.title, lp.status, lp.price_cents,
                    COUNT(li.id) as video_count,
                    SUM(CASE WHEN li.completed = 1 THEN 1 ELSE 0 END) as done
             FROM ai_learning_paths lp
             LEFT JOIN ai_learning_path_items li ON li.learning_path_id = lp.id
             WHERE lp.webapp_id = ? AND lp.user_id = ? AND lp.status IN ('proposed','purchased')
             GROUP BY lp.id ORDER BY lp.created_at DESC LIMIT 3",
            [$webappId, $userId]
        );
        if (!empty($paths)) {
            $lines[] = "\nAktuelle Lernpfade des Members:";
            foreach ($paths as $p) {
                $status = $p->status === 'purchased' ? 'aktiv' : 'vorgeschlagen';
                $lines[] = "- \"{$p->title}\" ({$status}, {$p->done}/{$p->video_count} Videos)";
                if ($p->status === 'proposed') {
                    $lines[] = "  → Zeige mit: [LEARNING_PATH:{$p->id}]";
                }
            }
        }

        // Stagnations-Signale
        $stagnation = $db->queryOne(
            "SELECT cp.course_id, c.title, MAX(cp.updated_at) as last_activity
             FROM course_progress cp
             JOIN courses c ON c.id = cp.course_id
             WHERE cp.user_id = ? AND c.webapp_id = ? AND cp.completed = 0
             GROUP BY cp.course_id
             HAVING last_activity < DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY last_activity ASC LIMIT 1",
            [$userId, $webappId]
        );
        if ($stagnation) {
            $days = max(1, (int)((time() - strtotime($stagnation->last_activity)) / 86400));
            $lines[] = "\n⚠ STAGNATION: Member hat Kurs \"{$stagnation->title}\" seit {$days} Tagen nicht fortgesetzt.";
            $lines[] = "→ Erwaege einen Lernpfad vorzuschlagen der ihm weiterhilft.";
        }

        // Regeln
        $lines[] = "\nLernpfad-Regeln:";
        $lines[] = "- Wenn du merkst, dass der Member bei einem Thema nicht weiterkommt, schlage einen Lernpfad vor.";
        $lines[] = "- Nutze den Tool-Call 'create_learning_path' mit dem Thema als Parameter.";
        $lines[] = "- Nach Erstellung erhaelst du eine Path-ID. Fuege [LEARNING_PATH:ID] in deine Antwort ein.";
        $lines[] = "- Das Frontend rendert automatisch eine Preview-Card mit Kauf-Button.";
        $lines[] = "- Schlage Lernpfade natuerlich und hilfreich vor, nie aufdringlich.";
        $lines[] = "- Wenn ein Member explizit nach Hilfe zu einem Thema fragt, ist das der perfekte Moment.";
        $lines[] = "- Erwaehne, dass die Videos speziell fuer sein Problem zusammengestellt wurden.";

        return implode("\n", $lines);
    }

    /**
     * Erstellt einen Lernpfad und gibt die ID zurueck.
     * Wird als Agent-Tool-Call aufgerufen.
     */
    public static function handleToolCall(int $webappId, int $userId, array $params): array
    {
        $topic = trim($params['topic'] ?? '');
        if (empty($topic)) {
            return ['error' => 'Kein Thema angegeben.'];
        }

        $engine = new AiCurationEngine();
        $pathId = $engine->curate($webappId, $userId, $topic, 'context', [
            'source' => 'agent_tool_call',
            'topic' => $topic,
        ]);

        if (!$pathId) {
            return ['error' => 'Keine passenden Videos gefunden.'];
        }

        $db = Database::getInstance();
        $path = $db->queryOne("SELECT title, price_cents FROM ai_learning_paths WHERE id = ?", [$pathId]);

        return [
            'success' => true,
            'path_id' => $pathId,
            'title' => $path->title ?? '',
            'price_cents' => (int)($path->price_cents ?? 0),
            'marker' => "[LEARNING_PATH:{$pathId}]",
            'instruction' => "Fuege [LEARNING_PATH:{$pathId}] in deine Antwort ein. Das Frontend zeigt eine interaktive Card.",
        ];
    }
}
