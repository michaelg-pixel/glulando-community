<?php
/**
 * glulando.de — Course Tool Generator Service v1.0
 * KI generiert Mini-Tools passend zu Videokursen:
 *
 * Phase 1: generateIdeas() — KI schlaegt 1-2 Tools pro Kurs vor
 * Phase 2: buildTool() — KI schreibt funktionsfaehigen HTML/JS Code
 *
 * Tool-Typen: Calculator, Tracker, Planner, Generator, Checker, Quiz, Template
 * Persistenz: Tools koennen User-Daten dauerhaft speichern (course_tool_user_data)
 *
 * Beispiele:
 *   Instagram-Kurs → Hashtag-Generator, Content-Kalender
 *   Fitness-Kurs → Workout-Tracker, BMI-Rechner
 *   Finance-Kurs → Budget-Planer, ROI-Rechner
 *   Koch-Kurs → Rezept-Skalierer, Ernaehrungsrechner
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseToolGeneratorService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    // ═══════════════════════════════════════════
    // Phase 1: Tool-Ideen generieren
    // ═══════════════════════════════════════════

    /**
     * KI schlaegt 1-2 Mini-Tools pro Kurs vor
     * Wird nach Kurserstellung aufgerufen
     */
    public function generateIdeas(int $courseId, int $webappId): array
    {
        $course = $this->db->queryOne(
            "SELECT title, description, niche, target_audience, category FROM courses WHERE id = ?",
            [$courseId]
        );
        if (!$course) return [];

        // Lektionen laden fuer Kontext
        $lessons = $this->db->query(
            "SELECT title, description FROM course_videos WHERE course_id = ? ORDER BY sort_order LIMIT 10",
            [$courseId]
        );
        $lessonList = implode(', ', array_map(fn($l) => $l->title, $lessons ?: []));

        $prompt = "Kurs: \"{$course->title}\"\n"
            . "Beschreibung: {$course->description}\n"
            . "Zielgruppe: {$course->target_audience}\n"
            . "Lektionen: {$lessonList}\n\n"
            . "Schlage 1-2 kleine Web-Tools vor die perfekt zu diesem Kurs passen.\n"
            . "Die Tools sollen dem Kursteilnehmer einen echten Mehrwert bieten.\n\n"
            . "Tool-Typen: calculator, tracker, planner, generator, checker, quiz, template\n\n"
            . "Beispiele guter Tools:\n"
            . "- Instagram-Kurs → Hashtag-Generator, Posting-Zeitplaner\n"
            . "- Fitness-Kurs → Workout-Tracker, Kalorien-Rechner\n"
            . "- Finance-Kurs → Budget-Planer, Zinseszins-Rechner\n"
            . "- Ernaehrungs-Kurs → Makro-Rechner, Meal-Planer\n\n"
            . "NUR JSON-Array:\n"
            . "[{\"name\": \"Tool-Name\", \"description\": \"Was es tut (1 Satz)\", "
            . "\"tool_type\": \"calculator\", \"icon\": \"📊\", "
            . "\"has_persistence\": true, \"storage_fields\": [\"field1\", \"field2\"], "
            . "\"wow_factor\": \"Warum der User begeistert sein wird\"}]";

        try {
            $r = $this->ai->chat(
                'Du bist ein Produkt-Designer. Erstelle Mini-Tool-Ideen. NUR JSON, kein Markdown.',
                [['role' => 'user', 'content' => $prompt]],
                '', $webappId, 0.8, 800
            );
            $ideas = $this->parseJson($r['content'] ?? '');
            if (!is_array($ideas) || empty($ideas)) return [];

            // In DB speichern
            foreach ($ideas as $idea) {
                $this->db->insert(
                    "INSERT INTO course_tools (webapp_id, course_id, name, description, tool_type, icon, has_persistence, storage_schema, code_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'idea')",
                    [
                        $webappId, $courseId,
                        $idea['name'] ?? 'Tool',
                        $idea['description'] ?? '',
                        $idea['tool_type'] ?? 'calculator',
                        $idea['icon'] ?? "\xF0\x9F\x9B\xA0",
                        !empty($idea['has_persistence']) ? 1 : 0,
                        json_encode($idea['storage_fields'] ?? []),
                    ]
                );
            }

            return $ideas;
        } catch (\Throwable $e) {
            error_log("CourseToolGen Ideas: " . $e->getMessage());
            return [];
        }
    }

    // ═══════════════════════════════════════════
    // Phase 2: Tool-Code generieren
    // ═══════════════════════════════════════════

    /**
     * KI schreibt den kompletten HTML/CSS/JS Code fuer ein Tool
     */
    public function buildTool(int $toolId, int $webappId): bool
    {
        $tool = $this->db->queryOne("SELECT * FROM course_tools WHERE id = ?", [$toolId]);
        if (!$tool) return false;

        $this->db->execute("UPDATE course_tools SET code_status = 'generating' WHERE id = ?", [$toolId]);

        $course = $this->db->queryOne("SELECT title FROM courses WHERE id = ?", [$tool->course_id]);
        $storageFields = json_decode($tool->storage_schema ?: '[]', true);

        $persistenceApi = '';
        if ($tool->has_persistence) {
            $persistenceApi = "\n\nDas Tool hat Datenpersistenz. Nutze diese JS-Funktionen:\n"
                . "async function loadData(key) {\n"
                . "  const r = await fetch('/api/v1/tool-data/{$toolId}/' + key, {headers: {'Authorization': 'Bearer ' + getToken()}});\n"
                . "  return r.ok ? (await r.json()).data?.value : null;\n"
                . "}\n"
                . "async function saveData(key, value) {\n"
                . "  await fetch('/api/v1/tool-data/{$toolId}/' + key, {method:'POST', headers:{'Content-Type':'application/json','Authorization':'Bearer '+getToken()}, body:JSON.stringify({value})});\n"
                . "}\n"
                . "function getToken() { return localStorage.getItem('jwt_token') || ''; }\n"
                . "Speicherbare Felder: " . implode(', ', $storageFields);
        }

        $prompt = "Erstelle ein komplettes, funktionsfaehiges Mini-Web-Tool:\n\n"
            . "Tool: \"{$tool->name}\"\n"
            . "Beschreibung: {$tool->description}\n"
            . "Typ: {$tool->tool_type}\n"
            . "Fuer Kurs: \"" . ($course->title ?? '') . "\"\n"
            . "{$persistenceApi}\n\n"
            . "ANFORDERUNGEN:\n"
            . "- Komplettes HTML mit inline CSS + JS in EINER Datei\n"
            . "- Modernes, schickes Design (dunkler Hintergrund, Glassmorphism oder Gradient)\n"
            . "- 100% MOBIL-OPTIMIERT (Touch-freundlich, responsive)\n"
            . "- Maximal 250 Zeilen Code\n"
            . "- Sofort funktionsfaehig ohne externe Abhaengigkeiten\n"
            . "- Deutsche Sprache\n"
            . "- WOW-Effekt: Animationen, schoene UX, professionelles Feeling\n"
            . "- Wenn Persistenz: Lade gespeicherte Daten beim Start, speichere bei Aenderung\n\n"
            . "Antworte NUR mit dem HTML-Code, kein Markdown, keine Erklaerung.";

        try {
            $r = $this->ai->chat(
                'Du bist ein Senior Frontend-Entwickler. Erstelle ein komplettes Mini-Tool als HTML. NUR Code, kein Markdown.',
                [['role' => 'user', 'content' => $prompt]],
                '', $webappId, 0.7, 4096
            );

            $code = $this->extractHtml($r['content'] ?? '');
            if (empty($code) || mb_strlen($code) < 100) {
                $this->db->execute("UPDATE course_tools SET code_status = 'failed' WHERE id = ?", [$toolId]);
                return false;
            }

            $this->db->execute(
                "UPDATE course_tools SET code_html = ?, code_status = 'ready' WHERE id = ?",
                [$code, $toolId]
            );
            return true;
        } catch (\Throwable $e) {
            error_log("CourseToolGen Build: " . $e->getMessage());
            $this->db->execute("UPDATE course_tools SET code_status = 'failed' WHERE id = ?", [$toolId]);
            return false;
        }
    }

    // ═══════════════════════════════════════════
    // Batch: Fuer ganzen Kurs Ideen + Code erstellen
    // ═══════════════════════════════════════════

    /**
     * Kompletter Ablauf: Ideen generieren → Code bauen
     * Wird vom CourseGenerationQueueHandler aufgerufen
     */
    public function generateForCourse(int $courseId, int $webappId): array
    {
        $ideas = $this->generateIdeas($courseId, $webappId);
        $built = 0;

        $tools = $this->db->query(
            "SELECT id FROM course_tools WHERE course_id = ? AND code_status = 'idea'",
            [$courseId]
        );

        foreach ($tools ?: [] as $t) {
            if ($this->buildTool((int)$t->id, $webappId)) $built++;
            usleep(500000); // 0.5s Pause zwischen Builds
        }

        return ['ideas' => count($ideas), 'built' => $built];
    }

    // ═══════════════════════════════════════════
    // Helpers
    // ═══════════════════════════════════════════

    private function extractHtml(string $content): string
    {
        $content = preg_replace('/^```(?:html)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($content)));
        if (preg_match('/<(!DOCTYPE|html|div|section|main|body)/i', $content)) return $content;
        return '';
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/\[[\s\S]*\]/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }
}
