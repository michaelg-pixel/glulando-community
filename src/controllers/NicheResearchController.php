<?php
/**
 * glulando.de — Niche Research Controller v1.0
 * KI-Nischen-Finder: Admin gibt Nische ein, KI schlaegt bis zu 100 Kursthemen vor
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class NicheResearchController
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->ai  = new AiService();
    }

    /**
     * POST /api/v1/admin/niche-research/analyze
     * Body: { niche: string, language: 'de'|'en', count: 10-100 }
     */
    public function analyze(array $params): void
    {
        $user = $this->auth();
        $wid  = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $niche    = trim($input['niche'] ?? '');
        $language = in_array($input['language'] ?? '', ['de','en']) ? $input['language'] : 'de';
        $count    = max(5, min(100, (int)($input['count'] ?? 20)));

        if (empty($niche)) { Response::error('Bitte gib eine Nische ein.', 422); return; }

        // Nische in DB speichern
        $researchId = $this->db->insert(
            "INSERT INTO niche_research (webapp_id, niche_input, language, status, total_courses) VALUES (?, ?, ?, 'researching', ?)",
            [$wid, $niche, $language, $count]
        );

        // KI-Analyse: Erste Batch (max 20 pro Call)
        $batchSize = min($count, 20);
        $suggestions = $this->generateSuggestions($wid, $niche, $language, $batchSize, []);

        $this->db->execute(
            "UPDATE niche_research SET course_suggestions = ?, status = 'ready' WHERE id = ?",
            [json_encode($suggestions), $researchId]
        );

        Response::success([
            'research_id'  => $researchId,
            'niche'        => $niche,
            'suggestions'  => $suggestions,
            'count'        => count($suggestions),
            'total_target' => $count,
        ]);
    }

    /**
     * POST /api/v1/admin/niche-research/more
     * Body: { research_id: int, count: 10-30 }
     * Laedt weitere Kursvorschlaege nach
     */
    public function loadMore(array $params): void
    {
        $this->auth();
        $wid   = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $researchId = (int)($input['research_id'] ?? 0);
        $count      = max(5, min(30, (int)($input['count'] ?? 20)));

        $research = $this->db->queryOne(
            "SELECT * FROM niche_research WHERE id = ? AND webapp_id = ?",
            [$researchId, $wid]
        );
        if (!$research) { Response::error('Recherche nicht gefunden.', 404); return; }

        $existing    = json_decode($research->course_suggestions ?: '[]', true);
        $existTitles = array_column($existing, 'title');

        $newBatch = $this->generateSuggestions($wid, $research->niche_input, $research->language, $count, $existTitles);
        $merged   = array_merge($existing, $newBatch);

        $this->db->execute(
            "UPDATE niche_research SET course_suggestions = ?, total_courses = ? WHERE id = ?",
            [json_encode($merged), count($merged), $researchId]
        );

        Response::success([
            'new_suggestions' => $newBatch,
            'total'           => count($merged),
        ]);
    }

    /**
     * POST /api/v1/admin/niche-research/select
     * Body: { research_id: int, selected: [indices] }
     */
    public function selectCourses(array $params): void
    {
        $this->auth();
        $wid   = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $researchId = (int)($input['research_id'] ?? 0);
        $selected   = $input['selected'] ?? [];

        $research = $this->db->queryOne(
            "SELECT * FROM niche_research WHERE id = ? AND webapp_id = ?",
            [$researchId, $wid]
        );
        if (!$research) { Response::error('Nicht gefunden.', 404); return; }

        $all = json_decode($research->course_suggestions ?: '[]', true);
        $picked = [];
        foreach ($selected as $idx) {
            if (isset($all[$idx])) $picked[] = $all[$idx];
        }

        $this->db->execute(
            "UPDATE niche_research SET selected_courses = ?, total_courses = ? WHERE id = ?",
            [json_encode($picked), count($picked), $researchId]
        );

        // Credit-Schaetzung
        $creditsPerCourse = 56; // 5 Kapitel Durchschnitt
        $totalCredits     = count($picked) * $creditsPerCourse;
        $balance          = $this->getCredits($wid);

        Response::success([
            'selected_count'  => count($picked),
            'credits_needed'  => $totalCredits,
            'credits_balance' => $balance,
            'can_produce'     => $balance >= $totalCredits,
        ]);
    }

    /**
     * GET /api/v1/admin/niche-research/list
     */
    public function listResearch(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $list = $this->db->query(
            "SELECT id, niche_input, language, status, total_courses, completed_courses, created_at FROM niche_research WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 20",
            [$wid]
        );

        Response::success(['researches' => $list]);
    }

    /**
     * GET /api/v1/admin/niche-research/{id}
     */
    public function getResearch(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $id  = (int)($params['id'] ?? 0);

        $research = $this->db->queryOne(
            "SELECT * FROM niche_research WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$research) { Response::error('Nicht gefunden.', 404); return; }

        $research->course_suggestions = json_decode($research->course_suggestions ?: '[]', true);
        $research->selected_courses   = json_decode($research->selected_courses ?: '[]', true);

        Response::success($research);
    }

    // ═══════════════════════════════════════════
    // KI-Generierung
    // ═══════════════════════════════════════════

    private function generateSuggestions(int $wid, string $niche, string $lang, int $count, array $exclude): array
    {
        $langLabel = $lang === 'en' ? 'English' : 'German';
        $excludeBlock = '';
        if (!empty($exclude)) {
            $list = implode(', ', array_slice($exclude, 0, 50));
            $excludeBlock = "\n\nBereits vorgeschlagen (NICHT wiederholen): {$list}";
        }

        $system = "Du bist ein Experte fuer profitable Online-Videokurse. Antworte NUR mit einem JSON-Array, kein Markdown, kein Text drumherum.";

        $prompt = "Analysiere die Nische \"{$niche}\" und schlage {$count} profitable Videokurs-Themen vor.
Sprache der Kurse: {$langLabel}

Kriterien:
- Hohe Zahlungsbereitschaft der Zielgruppe
- Konkretes, loesbares Problem
- Einfach in 5-10 Video-Lektionen erklaerbar
- Mix aus Einsteiger- und Fortgeschrittenen-Kursen

Ausgabe NUR als JSON-Array:
[{
  \"title\": \"Kurstitel\",
  \"subtitle\": \"Kurze Beschreibung (1 Satz)\",
  \"target_audience\": \"Fuer wen\",
  \"chapters\": 5,
  \"difficulty\": \"beginner|intermediate|advanced\",
  \"price_suggestion\": 47,
  \"selling_point\": \"Warum kauft jemand das\"
}]{$excludeBlock}";

        try {
            $r = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.9, 4096);
            $parsed = $this->parseJson($r['content'] ?? '');
            if (is_array($parsed) && count($parsed) > 0) return $parsed;
        } catch (\Throwable $e) {
            error_log("NicheResearch AI Error: " . $e->getMessage());
        }

        // Fallback
        return [['title' => "{$niche} — Grundlagen", 'subtitle' => 'Einstiegskurs', 'target_audience' => 'Einsteiger', 'chapters' => 5, 'difficulty' => 'beginner', 'price_suggestion' => 47, 'selling_point' => 'Schneller Einstieg']];
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/\[[\s\S]*\]/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }

    private function getCredits(int $wid): int
    {
        $row = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        return $row ? (int)$row->balance : 0;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
