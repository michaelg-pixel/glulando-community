<?php
/**
 * glulando.de — Member Context Service v1.0
 * Aggregiert alles, was ueber einen Member bekannt ist:
 * - Coach-Memory (Fakten aus Chat + Onboarding)
 * - Community-Posts (letzte Beitraege + Interessen)
 * - Kurs-Fortschritt (abgeschlossen, aktiv, Quiz-Ergebnisse)
 * 
 * Liefert einen kompakten Prompt-Block fuer jeden KI-Agent/Wizard.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MemberContextService
{
    private Database $db;
    private CoachMemoryService $memory;

    private const MAX_POSTS        = 5;
    private const MAX_POST_CHARS   = 200;
    private const MAX_COURSES      = 10;
    private const MAX_QUIZ_RESULTS = 5;

    public function __construct()
    {
        $this->db     = Database::getInstance();
        $this->memory = new CoachMemoryService();
    }

    /**
     * Kompakter Prompt-Block mit allem Member-Wissen.
     * Fuer System-Prompts in Wizards und Agents.
     */
    public function getContextBlock(int $userId, int $webappId): string
    {
        $parts = [];

        // 1) Coach-Memory
        $memBlock = $this->memory->getMemoryPromptBlock($userId, $webappId);
        if ($memBlock) $parts[] = $memBlock;

        // 2) Kurs-Fortschritt
        $courseBlock = $this->getCourseProgressBlock($userId, $webappId);
        if ($courseBlock) $parts[] = $courseBlock;

        // 3) Quiz-Ergebnisse
        $quizBlock = $this->getQuizResultsBlock($userId, $webappId);
        if ($quizBlock) $parts[] = $quizBlock;

        // 4) Community-Aktivitaet
        $postBlock = $this->getCommunityBlock($userId, $webappId);
        if ($postBlock) $parts[] = $postBlock;

        // 5) User-Profil Basics
        $profileBlock = $this->getProfileBlock($userId);
        if ($profileBlock) $parts[] = $profileBlock;

        if (empty($parts)) return '';

        return "MEMBER-KONTEXT (was du ueber diesen User weisst):\n\n" . implode("\n\n", $parts);
    }

    /**
     * Nur einen kompakten Kontext fuer Wizards (weniger Detail).
     */
    public function getWizardContext(int $userId, int $webappId): string
    {
        $parts = [];

        $memBlock = $this->memory->getMemoryPromptBlock($userId, $webappId);
        if ($memBlock) $parts[] = $memBlock;

        $courseBlock = $this->getCourseProgressBlock($userId, $webappId);
        if ($courseBlock) $parts[] = $courseBlock;

        if (empty($parts)) return '';
        return implode("\n\n", $parts);
    }

    // ═══════════════════════════════════════════════════════
    // KURS-FORTSCHRITT
    // ═══════════════════════════════════════════════════════

    private function getCourseProgressBlock(int $userId, int $webappId): ?string
    {
        $courses = $this->db->query(
            "SELECT c.id, c.title, c.video_ids,
                    COUNT(cp.id) as started,
                    SUM(CASE WHEN cp.completed = 1 THEN 1 ELSE 0 END) as done
             FROM courses c
             LEFT JOIN course_progress cp ON cp.course_id = c.id AND cp.user_id = ?
             WHERE c.webapp_id = ? AND c.status = 'published'
             GROUP BY c.id
             HAVING started > 0
             ORDER BY MAX(cp.completed_at) DESC
             LIMIT ?",
            [$userId, $webappId, self::MAX_COURSES]
        );

        if (empty($courses)) return null;

        $lines = ["KURS-FORTSCHRITT:"];
        foreach ($courses as $c) {
            $total = count(json_decode($c->video_ids ?? '[]', true) ?: []);
            $done  = (int) $c->done;
            $pct   = $total > 0 ? round(($done / $total) * 100) : 0;
            $status = $pct >= 100 ? '✅' : ($pct > 0 ? '📖' : '⏳');
            $lines[] = "- {$status} {$c->title}: {$done}/{$total} Lektionen ({$pct}%)";
        }

        return implode("\n", $lines);
    }

    // ═══════════════════════════════════════════════════════
    // QUIZ-ERGEBNISSE
    // ═══════════════════════════════════════════════════════

    private function getQuizResultsBlock(int $userId, int $webappId): ?string
    {
        try {
            $results = $this->db->query(
                "SELECT q.title, qr.score, qr.max_score, qr.passed, qr.completed_at
                 FROM quiz_results qr
                 JOIN quizzes q ON q.id = qr.quiz_id
                 WHERE qr.user_id = ? AND q.webapp_id = ?
                 ORDER BY qr.completed_at DESC
                 LIMIT ?",
                [$userId, $webappId, self::MAX_QUIZ_RESULTS]
            );
        } catch (\Throwable $e) {
            return null; // Tabelle existiert evtl. noch nicht
        }

        if (empty($results)) return null;

        $lines = ["QUIZ-ERGEBNISSE:"];
        foreach ($results as $r) {
            $pct    = $r->max_score > 0 ? round(($r->score / $r->max_score) * 100) : 0;
            $status = $r->passed ? '✅' : '❌';
            $lines[] = "- {$status} {$r->title}: {$pct}% ({$r->score}/{$r->max_score})";
        }

        return implode("\n", $lines);
    }

    // ═══════════════════════════════════════════════════════
    // COMMUNITY-AKTIVITAET
    // ═══════════════════════════════════════════════════════

    private function getCommunityBlock(int $userId, int $webappId): ?string
    {
        $posts = $this->db->query(
            "SELECT content, created_at FROM posts
             WHERE user_id = ? AND webapp_id = ?
             ORDER BY created_at DESC LIMIT ?",
            [$userId, $webappId, self::MAX_POSTS]
        );

        if (empty($posts)) return null;

        $totalPosts = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM posts WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );

        $lines = ["COMMUNITY-AKTIVITAET ({$totalPosts->cnt} Posts gesamt):"];
        foreach ($posts as $p) {
            $snippet = mb_substr(strip_tags($p->content), 0, self::MAX_POST_CHARS);
            $date    = date('d.m.', strtotime($p->created_at));
            $lines[] = "- [{$date}] {$snippet}";
        }

        return implode("\n", $lines);
    }

    // ═══════════════════════════════════════════════════════
    // USER-PROFIL
    // ═══════════════════════════════════════════════════════

    private function getProfileBlock(int $userId): ?string
    {
        $user = $this->db->queryOne(
            "SELECT name, first_name, created_at FROM users WHERE id = ?",
            [$userId]
        );
        if (!$user) return null;

        $name = $user->first_name ?: $user->name ?: 'Unbekannt';
        $since = date('d.m.Y', strtotime($user->created_at));

        $intent = $this->db->queryOne(
            "SELECT intent, niche, experience_level, monthly_goal_eur
             FROM user_intent_profiles WHERE user_id = ?",
            [$userId]
        );

        $lines = ["USER-PROFIL:", "- Name: {$name}", "- Dabei seit: {$since}"];
        if ($intent) {
            if ($intent->niche)            $lines[] = "- Nische: {$intent->niche}";
            if ($intent->experience_level) $lines[] = "- Level: {$intent->experience_level}";
            if ($intent->monthly_goal_eur) $lines[] = "- Ziel: {$intent->monthly_goal_eur} EUR/Monat";
        }

        return implode("\n", $lines);
    }

    // ═══════════════════════════════════════════════════════
    // MEMORY HELPERS — von aussen aufrufbar
    // ═══════════════════════════════════════════════════════

    /**
     * Speichert Kurs-Fortschritt als Memory.
     * Aufgerufen aus CourseController::completeVideo
     */
    public function saveCourseProgress(int $userId, int $webappId, string $courseTitle, int $done, int $total): void
    {
        $pct = $total > 0 ? round(($done / $total) * 100) : 0;
        if ($pct >= 100) {
            $this->memory->saveMemory($userId, $webappId, "Kurs abgeschlossen: {$courseTitle}", "Alle {$total} Lektionen abgeschlossen", 'system', 0.95);
        } else {
            $this->memory->saveMemory($userId, $webappId, "Kurs-Fortschritt: {$courseTitle}", "{$done}/{$total} Lektionen ({$pct}%)", 'system', 0.70);
        }
    }

    /**
     * Extrahiert Interessen/Themen aus einem Community-Post.
     * Aufgerufen aus PostController::create
     */
    public function extractFromPost(int $userId, int $webappId, string $content): void
    {
        $content = trim(strip_tags($content));
        if (mb_strlen($content) < 30) return; // Zu kurz, nichts zu lernen

        // Einfache Keyword-Erkennung statt KI-Call (kostenlos + schnell)
        $patterns = [
            '/(?:ich (?:bin|arbeite als|mache))\s+(.{5,60})/iu'  => 'Beruf/Taetigkeit',
            '/(?:mein (?:ziel|traum|wunsch) ist)\s+(.{5,80})/iu' => 'Ziel',
            '/(?:ich (?:interessiere mich|lerne|uebe))\s+(.{5,60})/iu' => 'Interesse',
            '/(?:mein problem|meine herausforderung)\s+(?:ist\s+)?(.{5,80})/iu' => 'Herausforderung',
            '/(?:ich habe (?:schon|bereits))\s+(.{5,60})/iu'     => 'Erfahrung',
        ];

        foreach ($patterns as $regex => $memKey) {
            if (preg_match($regex, $content, $m)) {
                $value = mb_substr(trim($m[1]), 0, 200);
                $this->memory->saveMemory($userId, $webappId, $memKey, $value, 'community_post', 0.60);
                return; // Max 1 Memory pro Post
            }
        }
    }

    /**
     * Speichert Quiz-Ergebnis als Memory.
     */
    public function saveQuizResult(int $userId, int $webappId, string $quizTitle, int $score, int $maxScore, bool $passed): void
    {
        $pct = $maxScore > 0 ? round(($score / $maxScore) * 100) : 0;
        $status = $passed ? 'bestanden' : 'nicht bestanden';
        $this->memory->saveMemory($userId, $webappId, "Quiz: {$quizTitle}", "{$pct}% — {$status}", 'system', 0.85);
    }
}
