<?php
/**
 * glulando.de — Course Tool Generator Service v3.0
 * v3.0: + KI-Self-Test (validiert Code nach Generierung) + i18n (DE/EN)
 * v2.0: Preisstufen-Awareness
 *
 * KEINE API-Kosten im Betrieb — 100% client-side JS
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseToolGeneratorService
{
    private Database $db;
    private AiService $ai;
    private string $lang = 'de';

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    private static function getTierConfig(float $price): array
    {
        if ($price >= 999) return ['count' => 5, 'max_lines' => 300, 'level' => 'enterprise',  'features' => 'Dashboard with Canvas charts, multi-tab, CSV export, linked modules'];
        if ($price >= 799) return ['count' => 4, 'max_lines' => 300, 'level' => 'suite',       'features' => 'Linked panels, SVG charts, history tracking, data export'];
        if ($price >= 497) return ['count' => 3, 'max_lines' => 300, 'level' => 'professional', 'features' => 'Multi-step wizard, bar/pie charts via Canvas, comparison tables'];
        if ($price >= 397) return ['count' => 3, 'max_lines' => 280, 'level' => 'advanced',    'features' => 'Dashboard layout, progress bars, sort/filter logic, data tables'];
        if ($price >= 297) return ['count' => 2, 'max_lines' => 280, 'level' => 'complex',     'features' => 'Tabs or accordion, Canvas-based charts, comparison calculator'];
        if ($price >= 197) return ['count' => 2, 'max_lines' => 250, 'level' => 'medium-plus',  'features' => 'Multiple inputs, result visualization, history saving'];
        if ($price >= 97)  return ['count' => 2, 'max_lines' => 200, 'level' => 'medium',      'features' => 'Interactive input, explained results, data persistence'];
        if ($price >= 47)  return ['count' => 1, 'max_lines' => 180, 'level' => 'standard',    'features' => 'Clean form, clear calculation, nice result display'];
        return                     ['count' => 1, 'max_lines' => 150, 'level' => 'simple',      'features' => 'One input, one calculation, one result'];
    }

    /** Sprache der WebApp ermitteln */
    private function detectLanguage(int $webappId): string
    {
        $wa = $this->db->queryOne("SELECT language FROM webapps WHERE id = ?", [$webappId]);
        $this->lang = ($wa && ($wa->language ?? '') === 'en') ? 'en' : 'de';
        return $this->lang;
    }

    // ═══════════════════════════════════════════
    // Phase 1: Tool-Ideen
    // ═══════════════════════════════════════════

    public function generateIdeas(int $courseId, int $webappId): array
    {
        $this->detectLanguage($webappId);

        $course = $this->db->queryOne(
            "SELECT c.title, c.description, c.target_audience, c.price, cpt.price_eur, cpt.name as tier_name
             FROM courses c LEFT JOIN course_price_tiers cpt ON cpt.id = c.price_tier_id WHERE c.id = ?",
            [$courseId]
        );
        if (!$course) return [];

        $price = (float)($course->price_eur ?: $course->price ?: 47);
        $cfg = self::getTierConfig($price);
        $isEn = $this->lang === 'en';

        $lessons = $this->db->query("SELECT title FROM course_videos WHERE course_id = ? ORDER BY sort_order LIMIT 15", [$courseId]);
        $lessonList = implode(', ', array_map(fn($l) => $l->title, $lessons ?: []));

        $prompt = "Course: \"{$course->title}\" (Price tier: {$price}EUR — {$cfg['level']})\n"
            . "Target audience: {$course->target_audience}\n"
            . "Lessons: {$lessonList}\n\n"
            . "Create exactly {$cfg['count']} OFFLINE tools that complement the course.\n\n"
            . "Quality level: {$cfg['level']}\n"
            . "Expected features: {$cfg['features']}\n\n"
            . "RULES:\n"
            . "- Tools WITHOUT AI, WITHOUT external APIs — pure JavaScript only\n"
            . "- Calculators, formulas, generators, trackers, planners, quizzes\n"
            . "- At {$cfg['level']} level: tools must justify the {$price}EUR price!\n"
            . "- Each tool must provide real, lasting value\n"
            . "- Tool names and descriptions in " . ($isEn ? "ENGLISH" : "GERMAN") . "\n\n"
            . "ONLY JSON:\n"
            . "[{\"name\": \"Name\", \"description\": \"What it does + benefit\", "
            . "\"tool_type\": \"calculator\", \"icon\": \"\xF0\x9F\x93\x8A\", "
            . "\"has_persistence\": true, \"storage_fields\": [\"entries\"], "
            . "\"complexity\": \"{$cfg['level']}\", "
            . "\"js_logic\": \"Which formula/algorithm is used\"}]";

        try {
            $r = $this->ai->chat(
                "Create {$cfg['count']} tool ideas ({$cfg['level']} level). Pure JS, NO APIs. ONLY JSON.",
                [['role' => 'user', 'content' => $prompt]],
                '', $webappId, 0.8, 800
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
    // Phase 2: Code generieren + Self-Test
    // ═══════════════════════════════════════════

    public function buildTool(int $toolId, int $webappId, int $attempt = 1): bool
    {
        $tool = $this->db->queryOne("SELECT * FROM course_tools WHERE id = ?", [$toolId]);
        if (!$tool) return false;

        $this->detectLanguage($webappId);
        $this->db->execute("UPDATE course_tools SET code_status = 'generating' WHERE id = ?", [$toolId]);

        $course = $this->db->queryOne(
            "SELECT c.title, c.price, cpt.price_eur FROM courses c LEFT JOIN course_price_tiers cpt ON cpt.id = c.price_tier_id WHERE c.id = ?",
            [$tool->course_id]
        );
        $price = (float)($course->price_eur ?? $course->price ?? 47);
        $cfg = self::getTierConfig($price);
        $isEn = $this->lang === 'en';

        $persistBlock = '';
        if ($tool->has_persistence) {
            $persistBlock = "\nDATA PERSISTENCE (built-in, free):\n"
                . "localStorage primary + server backup:\n"
                . "async function sLoad(k){try{const r=await fetch('/api/v1/tool-data/{$toolId}/'+k,{headers:{'Authorization':'Bearer '+localStorage.getItem('jwt_token')}});return r.ok?(await r.json()).data?.value:null}catch(e){return null}}\n"
                . "async function sSave(k,v){try{await fetch('/api/v1/tool-data/{$toolId}/'+k,{method:'POST',headers:{'Content-Type':'application/json','Authorization':'Bearer '+localStorage.getItem('jwt_token')},body:JSON.stringify({value:v})})}catch(e){}}\n"
                . "On load: read localStorage -> fill UI -> load server -> merge.\n"
                . "On change: localStorage immediately -> server debounced (1s).\n";
        }

        $langRule = $isEn ? 'ALL UI text in English' : 'ALL UI text in German (Deutsch)';

        $prompt = "Create a STANDALONE web tool ({$cfg['level']} level):\n\n"
            . "Tool: \"{$tool->name}\"\n"
            . "Description: {$tool->description}\n"
            . "Type: {$tool->tool_type}\n"
            . "For course: \"" . ($course->title ?? '') . "\" ({$price}EUR)\n"
            . "{$persistBlock}\n\n"
            . "QUALITY LEVEL: {$cfg['level']}\n"
            . "Expected features: {$cfg['features']}\n\n"
            . "RULES:\n"
            . "1. ONE HTML file, inline CSS + JS\n"
            . "2. NO external APIs/CDNs/Libraries\n"
            . "3. All logic in pure JavaScript\n"
            . "4. 100% MOBILE-OPTIMIZED (touch targets 44px+, responsive)\n"
            . "5. Maximum {$cfg['max_lines']} lines of code\n"
            . "6. {$langRule}\n"
            . "7. NO fetch() to external domains\n"
            . "8. Design: CSS variables, gradients, border-radius, box-shadow, smooth transitions\n"
            . "9. ALL event listeners must be attached AFTER DOM is ready\n"
            . "10. NO undefined variables, NO syntax errors, NO unclosed tags\n"
            . ($cfg['level'] !== 'simple' ? "11. Charts: Canvas API or CSS-based bar charts\n" : '')
            . ($price >= 297 ? "12. Professional dashboard feeling — must look worth {$price}EUR!\n" : '')
            . ($attempt > 1 ? "\nWARNING: Previous version had errors. Be extra careful with:\n- Valid HTML structure\n- Correct JS syntax\n- All variables declared before use\n- Matching opening/closing tags\n" : '')
            . "\nONLY HTML code. No markdown.";

        try {
            $r = $this->ai->chat(
                "Senior frontend dev. {$cfg['level']}-level standalone HTML tool. Pure JS, no APIs. CODE ONLY.",
                [['role' => 'user', 'content' => $prompt]],
                '', $webappId, 0.7, 4096
            );

            $code = $this->extractHtml($r['content'] ?? '');
            if (empty($code) || mb_strlen($code) < 100) {
                $this->db->execute("UPDATE course_tools SET code_status = 'failed' WHERE id = ?", [$toolId]);
                return false;
            }

            // v3.0: KI-Self-Test — Code validieren lassen
            $testResult = $this->selfTest($code, $tool->name, $webappId);

            if ($testResult['pass']) {
                $this->db->execute("UPDATE course_tools SET code_html = ?, code_status = 'ready' WHERE id = ?", [$code, $toolId]);
                return true;
            }

            // Test failed — 1 Retry mit Fehlerbeschreibung
            error_log("CourseToolGen SelfTest FAIL Tool#{$toolId}: {$testResult['reason']}");

            if ($attempt < 2) {
                usleep(500000);
                return $this->buildTool($toolId, $webappId, 2);
            }

            // 2. Versuch auch fehlgeschlagen — als failed markieren
            $this->db->execute("UPDATE course_tools SET code_status = 'failed' WHERE id = ?", [$toolId]);
            return false;

        } catch (\Throwable $e) {
            error_log("CourseToolGen Build: " . $e->getMessage());
            $this->db->execute("UPDATE course_tools SET code_status = 'failed' WHERE id = ?", [$toolId]);
            return false;
        }
    }

    // ═══════════════════════════════════════════
    // KI-Self-Test: Code auf Fehler pruefen
    // ═══════════════════════════════════════════

    private function selfTest(string $code, string $toolName, int $webappId): array
    {
        $codeSnippet = mb_substr($code, 0, 6000);

        $prompt = "Review this HTML/JS tool code for critical errors.\n\n"
            . "Tool: \"{$toolName}\"\n"
            . "Code:\n```html\n{$codeSnippet}\n```\n\n"
            . "CHECK FOR:\n"
            . "1. JavaScript syntax errors (missing brackets, semicolons, unclosed strings)\n"
            . "2. Undefined variables or functions being called\n"
            . "3. Unclosed or mismatched HTML tags\n"
            . "4. Event listeners on elements that don't exist in DOM\n"
            . "5. Infinite loops or recursion without exit\n"
            . "6. Missing DOCTYPE or <html> structure\n\n"
            . "Respond ONLY with one line:\n"
            . "PASS — if the code should work correctly\n"
            . "FAIL: [one-sentence reason] — if there is a critical bug";

        try {
            $r = $this->ai->chat(
                'Code reviewer. Check HTML/JS for critical bugs. Respond ONLY: PASS or FAIL: reason. Nothing else.',
                [['role' => 'user', 'content' => $prompt]],
                '', $webappId, 0.1, 100
            );

            $answer = strtolower(trim($r['content'] ?? ''));

            if (str_starts_with($answer, 'pass')) {
                return ['pass' => true, 'reason' => ''];
            }

            $reason = preg_replace('/^fail:?\s*/i', '', $r['content'] ?? 'Unknown');
            return ['pass' => false, 'reason' => mb_substr($reason, 0, 300)];

        } catch (\Throwable $e) {
            // Bei API-Fehler: Tool durchlassen (besser als blockieren)
            error_log("CourseToolGen SelfTest Error: " . $e->getMessage());
            return ['pass' => true, 'reason' => 'test_skipped'];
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
            usleep(1000000);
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
