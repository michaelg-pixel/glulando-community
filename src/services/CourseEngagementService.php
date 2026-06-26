<?php
/**
 * glulando.de — Course Engagement Service v1.1
 * 5 Engagement-Hebel die organisch verkaufen:
 *
 * 1. Erfolgs-Posts — Member teilt Abschluss in Community (Social Proof)
 * 2. Value-Posts — AutoPosts mit Kurs-Teasern die Neugier wecken
 * 3. Fortschritt feiern — Proaktive Push bei 25/50/75/100%
 * 4. Kurs-Teaser — Mini-Einblicke aus Kurs-Inhalten im Agent-Prompt
 * 5. Peer-Empfehlungen — "Lisa hat den Kurs gemacht, frag sie mal"
 *
 * Wird vom hourly Cron aufgerufen.
 *
 * v1.1 (2026-06-26): FIX — Fortschritt/Abschluss-Pushes nur noch fuer echte
 *      Member (u.role = 'member'). Admin-/SuperAdmin-Vorschauklicks (z.B. beim
 *      Testen frisch angelegter Kurse im SuperAdmin) schreiben zwar
 *      course_progress, sollen aber NIE eine "Kurs abgeschlossen"-/Meilenstein-
 *      Nachricht ausloesen. Behebt ungewollte Pushes beim Kurs-Erstellen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseEngagementService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function run(): array
    {
        $stats = ['milestones' => 0, 'completions' => 0, 'skipped' => 0];

        $webapps = $this->db->query("SELECT id FROM webapps WHERE status = 'active'");
        foreach ($webapps ?: [] as $wa) {
            $s = $this->processWebapp((int)$wa->id);
            $stats['milestones'] += $s['milestones'];
            $stats['completions'] += $s['completions'];
            $stats['skipped'] += $s['skipped'];
        }

        return $stats;
    }

    private function processWebapp(int $wid): array
    {
        $stats = ['milestones' => 0, 'completions' => 0, 'skipped' => 0];

        // ═══ 1+3: Fortschritt feiern + Erfolgs-Posts ═══
        // v1.1: nur echte Member (role='member') — Admin/SuperAdmin-Vorschau
        //       (Kurs-Test im SuperAdmin) loest keine Pushes aus.
        $progress = $this->db->query(
            "SELECT cp.user_id, cp.course_id,
                    MAX(cp.progress_percent) as pct,
                    MAX(cp.completed) as done,
                    c.title as course_title,
                    u.first_name, u.name
             FROM course_progress cp
             JOIN courses c ON c.id = cp.course_id AND c.webapp_id = ?
             JOIN users u ON u.id = cp.user_id
             WHERE cp.updated_at > DATE_SUB(NOW(), INTERVAL 2 HOUR)
               AND u.role = 'member'
             GROUP BY cp.user_id, cp.course_id",
            [$wid]
        );

        foreach ($progress ?: [] as $p) {
            $uid = (int)$p->user_id;
            $cid = (int)$p->course_id;
            $pct = (float)$p->pct;
            $firstName = $p->first_name ?: explode(' ', $p->name ?? '')[0] ?: 'Hey';

            // Bereits benachrichtigt fuer diesen Meilenstein?
            $milestone = $this->getMilestone($pct, (int)$p->done);
            if (!$milestone) { $stats['skipped']++; continue; }

            $alreadySent = $this->db->queryOne(
                "SELECT id FROM agent_proactive_queue WHERE webapp_id = ? AND user_id = ? AND trigger_event = ? AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)",
                [$wid, $uid, "course_milestone_{$cid}_{$milestone}"]
            );
            if ($alreadySent) { $stats['skipped']++; continue; }

            if ($milestone === 'completed') {
                // Idee 1: Erfolgs-Post ermutigen
                $this->queueProactive($wid, $uid, "course_milestone_{$cid}_completed",
                    $this->buildCompletionMessage($firstName, $p->course_title), 8);
                $stats['completions']++;
            } else {
                // Idee 3: Fortschritt feiern
                $this->queueProactive($wid, $uid, "course_milestone_{$cid}_{$milestone}",
                    $this->buildMilestoneMessage($firstName, $p->course_title, $milestone), 5);
                $stats['milestones']++;
            }
        }

        return $stats;
    }

    // ═══════════════════════════════════════════
    // Idee 1: Erfolgs-Post Nachrichten
    // ═══════════════════════════════════════════

    private function buildCompletionMessage(string $name, string $courseTitle): string
    {
        $variants = [
            "{$name}, du hast \"{$courseTitle}\" abgeschlossen! \xF0\x9F\x8E\x89 Mega! Wie hat er dir gefallen? Teile deine Erfahrung in der Community — das motiviert andere unglaublich.",
            "Wow {$name}! \"{$courseTitle}\" geschafft \xF0\x9F\x92\xAA Das ist ein echtes Achievement. Magst du kurz in der Community teilen was du gelernt hast? Andere Members wuerden sich freuen!",
            "Glueckwunsch {$name}! \xF0\x9F\x8E\x93 \"{$courseTitle}\" komplett durchgearbeitet. Was war dein groesster Aha-Moment? Schreib gern einen kurzen Post dazu — deine Erfahrung ist Gold wert fuer die Community.",
        ];
        return $variants[array_rand($variants)];
    }

    // ═══════════════════════════════════════════
    // Idee 3: Meilenstein-Nachrichten
    // ═══════════════════════════════════════════

    private function buildMilestoneMessage(string $name, string $courseTitle, string $milestone): string
    {
        return match ($milestone) {
            '25' => "{$name}, du bist bei 25% in \"{$courseTitle}\" \xF0\x9F\x91\x8D Guter Start! Wie gefaellts dir bisher?",
            '50' => "Halbzeit bei \"{$courseTitle}\"! \xF0\x9F\x8E\xAF {$name}, du bist auf einem super Weg. Hast du schon was umsetzen koennen?",
            '75' => "{$name}, 75% geschafft bei \"{$courseTitle}\"! \xF0\x9F\x94\xA5 Fast am Ziel. Der letzte Teil bringt nochmal richtig viel — dranbleiben!",
            default => "{$name}, toller Fortschritt bei \"{$courseTitle}\"!",
        };
    }

    private function getMilestone(float $pct, int $done): ?string
    {
        if ($done) return 'completed';
        if ($pct >= 75) return '75';
        if ($pct >= 50) return '50';
        if ($pct >= 25) return '25';
        return null;
    }

    // ═══════════════════════════════════════════
    // Idee 4: Kurs-Teaser fuer Agent-Prompt
    // ═══════════════════════════════════════════

    /**
     * Liefert Teaser-Inhalte aus Kursen fuer den Agent
     * Wird im SalesIntelligencePrompt genutzt
     */
    public static function getCourseTeasers(int $webappId): array
    {
        $db = Database::getInstance();
        $teasers = [];

        $videos = $db->query(
            "SELECT cv.title, cv.description, cv.summary, c.title as course_title, c.id as course_id
             FROM course_videos cv
             JOIN courses c ON c.id = cv.course_id
             WHERE c.webapp_id = ? AND c.status = 'published'
               AND (cv.summary IS NOT NULL OR cv.description IS NOT NULL)
             ORDER BY RAND() LIMIT 5",
            [$webappId]
        );

        foreach ($videos ?: [] as $v) {
            $teaser = $v->summary ?: $v->description;
            if ($teaser) {
                $teasers[] = [
                    'course' => $v->course_title,
                    'course_id' => $v->course_id,
                    'lesson' => $v->title,
                    'teaser' => mb_substr($teaser, 0, 150),
                ];
            }
        }

        return $teasers;
    }

    // ═══════════════════════════════════════════
    // Idee 5: Peer-Empfehlungen
    // ═══════════════════════════════════════════

    /**
     * Findet Members die einen Kurs abgeschlossen haben
     * Agent kann sagen: "Lisa hat den Kurs gemacht, frag sie mal"
     */
    public static function getPeerRecommenders(int $webappId, int $courseId, int $excludeUserId = 0): array
    {
        $db = Database::getInstance();

        $peers = $db->query(
            "SELECT DISTINCT u.first_name, u.name
             FROM course_progress cp
             JOIN users u ON u.id = cp.user_id
             JOIN courses c ON c.id = cp.course_id
             WHERE c.webapp_id = ? AND cp.course_id = ? AND cp.completed = 1
               AND u.role = 'member' AND u.id != ?
             ORDER BY cp.completed_at DESC LIMIT 3",
            [$webappId, $courseId, $excludeUserId]
        );

        $names = [];
        foreach ($peers ?: [] as $p) {
            $names[] = $p->first_name ?: explode(' ', $p->name ?? '')[0] ?: null;
        }

        return array_filter($names);
    }

    // ═══════════════════════════════════════════
    // Idee 2: Value-Post Themen aus Kursen
    // ═══════════════════════════════════════════

    /**
     * Generiert AutoPost-Themen basierend auf Kurs-Inhalten
     * Wird vom AutoPost-System genutzt
     */
    public static function getCourseBasedPostTopics(int $webappId): array
    {
        $db = Database::getInstance();

        $courses = $db->query(
            "SELECT c.title, c.description, c.niche
             FROM courses c WHERE c.webapp_id = ? AND c.status = 'published'",
            [$webappId]
        );

        $topics = [];
        foreach ($courses ?: [] as $c) {
            $topics[] = "5 haeufige Fehler bei '{$c->title}' und wie man sie vermeidet";
            $topics[] = "Was ich jedem Anfaenger zum Thema '{$c->title}' raten wuerde";
            $topics[] = "Die eine Sache die bei '{$c->title}' den groessten Unterschied macht";
        }

        shuffle($topics);
        return array_slice($topics, 0, 5);
    }

    // ═══════════════════════════════════════════
    // Helpers
    // ═══════════════════════════════════════════

    private function queueProactive(int $wid, int $uid, string $event, string $msg, int $priority = 5): void
    {
        $this->db->insert(
            "INSERT INTO agent_proactive_queue (webapp_id, user_id, trigger_event, message, priority, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
            [$wid, $uid, $event, $msg, $priority]
        );
    }
}
