<?php
/**
 * glulando.de — Course Tool Generator Service v1.1
 * v1.1: Tools sind 100% client-side — KEINE API-Kosten im Betrieb
 *        Nur die einmalige Erstellung kostet Credits (KI schreibt Code)
 *        Danach laeuft alles mit purem HTML/CSS/JS — ohne KI, ohne API
 *
 * Phase 1: generateIdeas() — KI schlaegt 1-2 Tools pro Kurs vor
 * Phase 2: buildTool() — KI schreibt HTML/JS Code (einmalig)
 * Runtime: Tool laeuft standalone, KEINE laufenden Kosten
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
    // Phase 1: Tool-Ideen (einmalig, ~1 Credit)
    // ═══════════════════════════════════════════

    public function generateIdeas(int $courseId, int $webappId): array
    {
        $course = $this->db->queryOne(
            "SELECT title, description, niche, target_audience FROM courses WHERE id = ?",
            [$courseId]
        );
        if (!$course) return [];

        $lessons = $this->db->query(
            "SELECT title FROM course_videos WHERE course_id = ? ORDER BY sort_order LIMIT 10",
            [$courseId]
        );
        $lessonList = implode(', ', array_map(fn($l) => $l->title, $lessons ?: []));

        $prompt = "Kurs: \"{$course->title}\"\n"
            . "Zielgruppe: {$course->target_audience}\n"
            . "Lektionen: {$lessonList}\n\n"
            . "Schlage 1-2 kleine OFFLINE-Tools vor die zum Kurs passen.\n\n"
            . "WICHTIG — die Tools muessen OHNE KI und OHNE externe APIs funktionieren!\n"
            . "Nur reine JavaScript-Logik: Berechnungen, Formeln, Zufallsgeneratoren, Tracker, Timer.\n\n"
            . "Gute Beispiele (funktionieren rein mit JS):\n"
            . "- BMI-Rechner (Formel: kg / m²)\n"
            . "- Kalorien-Rechner (Harris-Benedict-Formel)\n"
            . "- Hashtag-Generator (zufaellige Kombination aus Wortlisten)\n"
            . "- Posting-Zeitplaner (Kalender + localStorage)\n"
            . "- Workout-Tracker (Saetze/Wiederholungen zaehlen)\n"
            . "- Zinseszins-Rechner (Zinsformel)\n"
            . "- Farb-Palette-Generator (HSL-Algorithmus)\n"
            . "- Checkliste (abhakbare Items + Fortschrittsbalken)\n"
            . "- Quiz (vordefinierte Fragen + Auswertung)\n"
            . "- Timer/Stoppuhr (setInterval)\n\n"
            . "VERBOTEN: Tools die KI-APIs, externe Dienste oder fetch() zu Drittanbietern brauchen!\n\n"
            . "NUR JSON:\n"
            . "[{\"name\": \"Name\", \"description\": \"Was es tut\", "
            . "\"tool_type\": \"calculator\", \"icon\": \"\xF0\x9F\x93\x8A\", "
            . "\"has_persistence\": true, \"storage_fields\": [\"entries\"], "
            . "\"js_logic\": \"Kurz: welche Formel/Logik wird genutzt\"}]";

        try {
            $r = $this->ai->chat(
                'Erstelle Tool-Ideen die rein mit JavaScript funktionieren. KEINE APIs, KEINE KI. NUR JSON.',
                [['role' => 'user', 'content' => $prompt]],
                '', $webappId, 0.8, 600
            );
            $ideas = $this->parseJson($r['content'] ?? '');
            if (!is_array($ideas) || empty($ideas)) return [];

            foreach ($ideas as $idea) {
                $this->db->insert(
                    "INSERT INTO course_tools (webapp_id, course_id, name, description, tool_type, icon, has_persistence, storage_schema, code_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'idea')",
                    [$webappId, $courseId, $idea['name'] ?? 'Tool', $idea['description'] ?? '',
                     $idea['tool_type'] ?? 'calculator', $idea['icon'] ?? "\xF0\x9F\x9B\xA0",
                     !empty($idea['has_persistence']) ? 1 : 0, json_encode($idea['storage_fields'] ?? [])]
                );
            }
            return $ideas;
        } catch (\Throwable $e) {
            error_log("CourseToolGen Ideas: " . $e->getMessage());
            return [];
        }
    }

    // ═══════════════════════════════════════════
    // Phase 2: Code generieren (einmalig, ~2 Credits)
    // ═══════════════════════════════════════════

    public function buildTool(int $toolId, int $webappId): bool
    {
        $tool = $this->db->queryOne("SELECT * FROM course_tools WHERE id = ?", [$toolId]);
        if (!$tool) return false;

        $this->db->execute("UPDATE course_tools SET code_status = 'generating' WHERE id = ?", [$toolId]);
        $course = $this->db->queryOne("SELECT title FROM courses WHERE id = ?", [$tool->course_id]);

        // Persistenz-Code: nur internes Glulando API (kostenlos)
        $persistBlock = '';
        if ($tool->has_persistence) {
            $persistBlock = "\n\nDATEN SPEICHERN (optional, Glulando-intern, kostet nichts):\n"
                . "Nutze localStorage als primaeren Speicher.\n"
                . "Zusaetzlich Server-Sync ueber diese Funktionen:\n"
                . "```\n"
                . "async function serverLoad(key) {\n"
                . "  try { const r = await fetch('/api/v1/tool-data/{$toolId}/' + key,\n"
                . "    {headers:{'Authorization':'Bearer '+localStorage.getItem('jwt_token')}})\n"
                . "    return r.ok ? (await r.json()).data?.value : null } catch(e) { return null }\n"
                . "}\n"
                . "async function serverSave(key, val) {\n"
                . "  try { await fetch('/api/v1/tool-data/{$toolId}/' + key,\n"
                . "    {method:'POST', headers:{'Content-Type':'application/json',\n"
                . "    'Authorization':'Bearer '+localStorage.getItem('jwt_token')},\n"
                . "    body:JSON.stringify({value:val})}) } catch(e) {}\n"
                . "}\n```\n"
                . "Lade beim Start aus localStorage (schnell) und dann aus Server (Backup).\n"
                . "Speichere bei jeder Aenderung in localStorage + debounced zum Server.\n";
        }

        $prompt = "Erstelle ein KOMPLETT STANDALONE Mini-Web-Tool:\n\n"
            . "Tool: \"{$tool->name}\"\n"
            . "Beschreibung: {$tool->description}\n"
            . "Typ: {$tool->tool_type}\n"
            . "Fuer Kurs: \"" . ($course->title ?? '') . "\"\n"
            . "{$persistBlock}\n\n"
            . "STRENGE REGELN:\n"
            . "1. EINE HTML-Datei mit inline CSS + JS — keine externen Dateien\n"
            . "2. KEINE externen APIs, KEINE KI-Aufrufe, KEINE CDN-Libraries\n"
            . "3. Alle Berechnungen/Logik in purem JavaScript\n"
            . "4. 100% MOBIL-OPTIMIERT (min-width: 320px, Touch-freundlich)\n"
            . "5. Maximal 200 Zeilen Code\n"
            . "6. Modernes Design: CSS-Variablen, Gradient, border-radius, box-shadow\n"
            . "7. Deutsche UI-Texte\n"
            . "8. Sofort funktionsfaehig beim Oeffnen\n"
            . "9. WOW-Effekt: smooth transitions, schoene Farbgebung\n"
            . "10. KEIN fetch() zu externen Domains — nur zu /api/v1/ wenn Persistenz\n\n"
            . "Antworte NUR mit dem HTML-Code. Kein Markdown, keine Erklaerung.";

        try {
            $r = $this->ai->chat(
                'Senior Frontend-Dev. Erstelle ein standalone HTML-Tool. Pures JS, keine externen APIs. NUR Code.',
                [['role' => 'user', 'content' => $prompt]],
                '', $webappId, 0.7, 4096
            );

            $code = $this->extractHtml($r['content'] ?? '');
            if (empty($code) || mb_strlen($code) < 100) {
                $this->db->execute("UPDATE course_tools SET code_status = 'failed' WHERE id = ?", [$toolId]);
                return false;
            }

            $this->db->execute("UPDATE course_tools SET code_html = ?, code_status = 'ready' WHERE id = ?", [$code, $toolId]);
            return true;
        } catch (\Throwable $e) {
            error_log("CourseToolGen Build: " . $e->getMessage());
            $this->db->execute("UPDATE course_tools SET code_status = 'failed' WHERE id = ?", [$toolId]);
            return false;
        }
    }

    // ═══════════════════════════════════════════
    // Batch
    // ═══════════════════════════════════════════

    public function generateForCourse(int $courseId, int $webappId): array
    {
        $ideas = $this->generateIdeas($courseId, $webappId);
        $built = 0;
        $tools = $this->db->query("SELECT id FROM course_tools WHERE course_id = ? AND code_status = 'idea'", [$courseId]);
        foreach ($tools ?: [] as $t) {
            if ($this->buildTool((int)$t->id, $webappId)) $built++;
            usleep(500000);
        }
        return ['ideas' => count($ideas), 'built' => $built];
    }

    private function extractHtml(string $c): string
    {
        $c = preg_replace('/^```(?:html)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        if (preg_match('/<(!DOCTYPE|html|div|section|main|body)/i', $c)) return $c;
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
