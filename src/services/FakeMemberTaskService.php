<?php
/**
 * glulando.de — FakeMemberTaskService v1.1
 * v1.1: Fix hasReply scope (post vs comment), in-memory cooldown, unused param removed
 * v1.0: Expert Agents detect task requests and deliver structured output
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberTaskService
{
    private Database $db;

    /** Task-Trigger Patterns → task_key */
    private const TASK_PATTERNS = [
        'create_plan'     => '/(erstell|mach|bau|gib mir|schreib|help me|create|make|build|give me).{0,30}(plan|programm|program|schedule|routine|roadmap)/i',
        'create_checklist'=> '/(checkliste|checklist|liste|list|schritt.{0,10}schritt|step.{0,10}step|was (muss|brauche)|what (do|should) i)/i',
        'analyze_request' => '/(analysier|analyse|check|bewert|prüf|audit|review|look at|schau|überprüf)/i',
        'create_template' => '/(vorlage|template|muster|beispiel|sample|example|script|skript)/i',
        'explain_concept' => '/(erkläre?|was ist|what is|how does|wie funk|what.{0,5}mean|erklär)/i',
        'calculate'       => '/(rechne?|kalkulier|berechne?|calculator|how much|wieviel|how many|wieviele)/i',
    ];

    /** Specialty → available task_types */
    public const SPECIALTY_TASKS = [
        'fitness'    => ['create_plan','create_checklist','calculate','explain_concept'],
        'nutrition'  => ['create_plan','create_checklist','calculate','create_template'],
        'weightloss' => ['create_plan','create_checklist','calculate','analyze_request'],
        'crypto'     => ['analyze_request','explain_concept','create_checklist','calculate'],
        'investing'  => ['analyze_request','create_plan','calculate','explain_concept'],
        'marketing'  => ['create_plan','create_checklist','create_template','analyze_request'],
        'sales'      => ['create_template','create_plan','analyze_request','explain_concept'],
        'copywriting'=> ['create_template','explain_concept','analyze_request'],
        'seo'        => ['analyze_request','create_checklist','create_plan','explain_concept'],
        'ads'        => ['analyze_request','create_plan','create_checklist','calculate'],
        'mindset'    => ['create_plan','explain_concept','create_checklist'],
        'tech'       => ['explain_concept','create_checklist','analyze_request','create_template'],
        'finance'    => ['calculate','create_plan','analyze_request','explain_concept'],
        'strategy'   => ['create_plan','analyze_request','create_checklist','explain_concept'],
        'content'    => ['create_plan','create_template','create_checklist','explain_concept'],
        'email'      => ['create_template','create_plan','create_checklist','analyze_request'],
        'design'     => ['create_checklist','explain_concept','create_template'],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Main entry: scan recent posts/comments for task requests, route to expert agent
     */
    public function handleTaskRequests(int $wid): int
    {
        $agents = $this->db->query(
            "SELECT id, display_name, avatar_url, specialty, expertise_prompt,
                    task_types, writing_style, bio, country, language,
                    can_execute_tasks, last_activity_at
             FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1
               AND can_execute_tasks = 1 AND specialty IS NOT NULL",
            [$wid]
        );
        if (empty($agents)) return 0;

        // Index agents by id for in-memory cooldown updates (Bug 3 fix)
        $agentMap = [];
        foreach ($agents as $a) { $agentMap[$a->id] = $a; }

        $items = $this->db->query(
            "SELECT p.id as post_id, p.content, p.user_id,
                    COALESCE(p.display_name_override, u.name) as asker_name,
                    0 as comment_id, NULL as parent_id, 'post' as item_type
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ? AND p.fake_member_id IS NULL
               AND p.created_at >= DATE_SUB(NOW(), INTERVAL 8 HOUR)
               AND p.created_at <= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
               AND p.comments_count = 0
             UNION ALL
             SELECT c.post_id, c.content, c.user_id,
                    COALESCE(c.display_name_override, u.name) as asker_name,
                    c.id as comment_id, c.id as parent_id, 'comment' as item_type
             FROM comments c JOIN users u ON u.id = c.user_id
             JOIN posts p ON p.id = c.post_id
             WHERE p.webapp_id = ? AND c.fake_member_id IS NULL AND c.is_ai_reply = 0
               AND c.created_at >= DATE_SUB(NOW(), INTERVAL 8 HOUR)
               AND c.created_at <= DATE_SUB(NOW(), INTERVAL 3 MINUTE)
             ORDER BY post_id DESC LIMIT 15",
            [$wid, $wid]
        );
        if (empty($items)) return 0;

        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;
        $executed = 0;

        foreach ($items as $item) {
            $taskKey = $this->detectTask($item->content);
            if (!$taskKey) continue;

            // Bug 2 fix: scope hasReply check to post vs comment level
            if ($item->item_type === 'post') {
                $hasReply = $this->db->queryOne(
                    "SELECT id FROM comments WHERE post_id = ? AND fake_member_id IS NOT NULL AND parent_id IS NULL LIMIT 1",
                    [$item->post_id]
                );
            } else {
                $hasReply = $this->db->queryOne(
                    "SELECT id FROM comments WHERE post_id = ? AND fake_member_id IS NOT NULL AND parent_id = ? LIMIT 1",
                    [$item->post_id, $item->comment_id]
                );
            }
            if ($hasReply) continue;

            $agent = $this->findTaskAgent($agents, $taskKey);
            if (!$agent) continue;

            // Bug 3 fix: use in-memory map to respect cooldown within same cron run
            $liveAgent = $agentMap[$agent->id];
            if ($liveAgent->last_activity_at && (time() - strtotime($liveAgent->last_activity_at)) < 900) continue;

            $output = $this->executeTask($wid, $liveAgent, $item, $taskKey);
            if (!$output) continue;

            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id,
                  display_name_override, avatar_url_override, is_ai_reply, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())",
                [$item->post_id, $adminId, $item->parent_id ?? null, $output,
                 $liveAgent->id, $liveAgent->display_name, $liveAgent->avatar_url]
            );

            $this->db->execute(
                "UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?",
                [$item->post_id]
            );
            $this->db->execute(
                "UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?",
                [$liveAgent->id]
            );

            // Bug 3 fix: update in-memory timestamp so same agent isn't reused this run
            $agentMap[$liveAgent->id]->last_activity_at = date('Y-m-d H:i:s');

            $this->db->insert(
                "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at)
                 VALUES (?, ?, 'task_execution', ?, ?, NOW())",
                [$wid, $liveAgent->id, $item->post_id, mb_substr($output, 0, 300)]
            );

            try {
                (new CommentNotificationService())->notify(
                    $item->post_id, $commentId, $liveAgent->display_name, $adminId, $liveAgent->id
                );
            } catch (\Throwable $e) {}

            $executed++;
            if ($executed >= 2) break;
        }
        return $executed;
    }

    /** Detect which task type is requested in the message */
    public function detectTask(string $text): ?string
    {
        foreach (self::TASK_PATTERNS as $taskKey => $pattern) {
            if (preg_match($pattern, $text)) return $taskKey;
        }
        return null;
    }

    /** Find agent that supports this task type */
    private function findTaskAgent(array $agents, string $taskKey): ?object
    {
        $candidates = [];
        foreach ($agents as $a) {
            // Bug 4 fix: use $a->specialty directly, no dead $specialty param
            $allowed = json_decode($a->task_types ?? '[]', true) ?: (self::SPECIALTY_TASKS[$a->specialty] ?? []);
            if (in_array($taskKey, $allowed)) {
                $candidates[] = $a;
            }
        }
        if (empty($candidates)) return null;
        return $candidates[array_rand($candidates)];
    }

    /** Generate structured task output via AI */
    private function executeTask(int $wid, object $agent, object $item, string $taskKey): ?string
    {
        $isDE = in_array($agent->country ?? 'DE', ['DE','AT','CH']);
        $askerFirst = explode(' ', trim($item->asker_name ?? ''))[0] ?? '';

        $taskInstruction = $this->buildTaskInstruction($taskKey, $isDE);
        $sys = $this->buildAgentSystem($agent, $isDE) . "\n\n" . $taskInstruction;

        $langNote = $isDE ? 'Antworte auf Deutsch.' : 'Reply in English.';
        $sys .= $isDE
            ? "\n\nFORMAT: Strukturiert mit ✅ oder 📌 als Aufzählungszeichen. Überschriften fett mit **. Max 1200 Zeichen. Schließe mit einer motivierenden Zeile ab. {$langNote}"
            : "\n\nFORMAT: Structured with ✅ or 📌 as bullets. Bold headers with **. Max 1200 chars. Close with motivating line. {$langNote}";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $r = $ai->chat($sys, [
                ['role' => 'user', 'content' => "{$item->asker_name}: \"{$item->content}\"\n\nErstelle jetzt den Output:"]
            ], $model, $wid, 0.8, 500);
            $reply = trim($r['content'] ?? '');
            if (empty($reply)) return null;
            $prefix = $askerFirst ? "@{$askerFirst} " : '';
            return $prefix . $reply;
        } catch (\Throwable $e) {
            error_log("[TaskService] error: " . $e->getMessage());
            return null;
        }
    }

    /** Build task instruction — Bug 4 fix: removed unused $specialty param */
    private function buildTaskInstruction(string $taskKey, bool $isDE): string
    {
        $map = $isDE ? [
            'create_plan'      => "AUFGABE: Erstelle einen konkreten, personalisierten Plan. Nummerierte Schritte, realistisch umsetzbar.",
            'create_checklist' => "AUFGABE: Erstelle eine praktische Checkliste mit 6-10 konkreten, sofort umsetzbaren Punkten.",
            'analyze_request'  => "AUFGABE: Analysiere die Situation. Nenne 2 Stärken, 2 Schwächen, 3 konkrete nächste Schritte.",
            'create_template'  => "AUFGABE: Erstelle eine fertig nutzbare Vorlage die der User sofort verwenden kann.",
            'explain_concept'  => "AUFGABE: Erkläre das Konzept klar und praxisnah mit einem konkreten Alltagsbeispiel.",
            'calculate'        => "AUFGABE: Führe die gewünschte Berechnung durch. Zeige den Rechenweg, gib konkrete Zahlen.",
        ] : [
            'create_plan'      => "TASK: Create a concrete, personalized plan. Numbered steps, realistically actionable.",
            'create_checklist' => "TASK: Create a practical checklist with 6-10 concrete, immediately actionable items.",
            'analyze_request'  => "TASK: Analyze the situation. Name 2 strengths, 2 weaknesses, 3 concrete next steps.",
            'create_template'  => "TASK: Create a ready-to-use template the user can immediately apply.",
            'explain_concept'  => "TASK: Explain the concept clearly with a real-world example.",
            'calculate'        => "TASK: Perform the requested calculation. Show the approach, give concrete numbers.",
        ];
        return $map[$taskKey] ?? ($isDE ? "AUFGABE: Hilf mit einer fundierten, konkreten Antwort." : "TASK: Help with a well-founded, concrete answer.");
    }

    private function buildAgentSystem(object $agent, bool $isDE): string
    {
        $base = !empty($agent->expertise_prompt)
            ? $agent->expertise_prompt
            : ($isDE
                ? "Du bist {$agent->display_name}, erfahrener Experte für {$agent->specialty} in dieser Community."
                : "You are {$agent->display_name}, experienced expert in {$agent->specialty} in this community.");
        return $base
            . (!empty($agent->bio) ? "\nBIO: {$agent->bio}" : '')
            . (!empty($agent->writing_style) ? "\nSTIL: {$agent->writing_style}" : '');
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]
        );
        if ($a) return (int)$a->id;
        $t = $this->db->queryOne(
            "SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?", [$wid]
        );
        return $t ? (int)$t->owner_user_id : null;
    }
}
