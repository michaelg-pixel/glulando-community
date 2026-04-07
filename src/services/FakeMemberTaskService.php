<?php
/**
 * glulando.de — FakeMemberTaskService v1.5
 * v1.5: agent_documents record + download_token in comment on every task execution
 * v1.4: Bug fix — pass $wid to NicheCapabilityMap calls
 * v1.3: NicheCapabilityMap integration
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberTaskService
{
    private Database $db;

    private const TASK_PATTERNS = [
        'create_plan'     => '/(erstell|mach|bau|gib mir|schreib|help me|create|make|build|give me).{0,30}(plan|programm|program|schedule|routine|roadmap)/i',
        'create_checklist'=> '/(checkliste|checklist|liste|list|schritt.{0,10}schritt|step.{0,10}step|was (muss|brauche)|what (do|should) i)/i',
        'analyze_request' => '/(analysier|analyse|check|bewert|prüf|audit|review|look at|schau|überprüf)/i',
        'create_template' => '/(vorlage|template|muster|beispiel|sample|example|script|skript)/i',
        'explain_concept' => '/(erkläre?|was ist|what is|how does|wie funk|what.{0,5}mean|erklär)/i',
        'calculate'       => '/(rechne?|kalkulier|berechne?|calculator|how much|wieviel|how many|wieviele)/i',
    ];

    private const TASK_TITLES = [
        'create_plan'      => ['de' => 'Dein persönlicher Plan', 'en' => 'Your Personal Plan'],
        'create_checklist' => ['de' => 'Deine Checkliste',       'en' => 'Your Checklist'],
        'analyze_request'  => ['de' => 'Deine Analyse',          'en' => 'Your Analysis'],
        'create_template'  => ['de' => 'Deine Vorlage',          'en' => 'Your Template'],
        'explain_concept'  => ['de' => 'Erklärung',              'en' => 'Explanation'],
        'calculate'        => ['de' => 'Deine Berechnung',       'en' => 'Your Calculation'],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function handleTaskRequests(int $wid): int
    {
        $niche = NicheCapabilityMap::getNicheForWebapp($wid);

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

            if ($item->item_type === 'post') {
                $hasReply = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id IS NOT NULL AND parent_id IS NULL LIMIT 1", [$item->post_id]);
            } else {
                $hasReply = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id IS NOT NULL AND parent_id = ? LIMIT 1", [$item->post_id, $item->comment_id]);
            }
            if ($hasReply) continue;

            $agent = $this->findTaskAgent($agents, $taskKey, $niche, $wid);
            if (!$agent) continue;

            $liveAgent = $agentMap[$agent->id];
            if ($liveAgent->last_activity_at && (time() - strtotime($liveAgent->last_activity_at)) < 900) continue;

            $output = $this->executeTask($wid, $liveAgent, $item, $taskKey, $niche);
            if (!$output) continue;

            // v1.5: Download-Token generieren
            $token = bin2hex(random_bytes(24));
            $isDE  = in_array($liveAgent->country ?? 'DE', ['DE','AT','CH']);
            $lang  = $isDE ? 'de' : 'en';

            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id,
                  display_name_override, avatar_url_override, is_ai_reply, download_token, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())",
                [$item->post_id, $adminId, $item->parent_id ?? null, $output,
                 $liveAgent->id, $liveAgent->display_name, $liveAgent->avatar_url, $token]
            );

            // v1.5: agent_documents Record
            $docTitle = (self::TASK_TITLES[$taskKey][$lang] ?? 'Dokument')
                . ' von ' . ($liveAgent->display_name ?? 'Experte');

            $this->db->insert(
                "INSERT INTO agent_documents
                 (webapp_id, comment_id, post_id, user_id, fake_member_id, agent_name,
                  title, task_type, content, download_token)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$wid, $commentId, $item->post_id, $item->user_id,
                 $liveAgent->id, $liveAgent->display_name,
                 $docTitle, $taskKey, $output, $token]
            );

            $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$item->post_id]);
            $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$liveAgent->id]);
            $agentMap[$liveAgent->id]->last_activity_at = date('Y-m-d H:i:s');

            $this->db->insert(
                "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at) VALUES (?, ?, 'task_execution', ?, ?, NOW())",
                [$wid, $liveAgent->id, $item->post_id, mb_substr($output, 0, 300)]
            );
            try { (new CommentNotificationService())->notify($item->post_id, $commentId, $liveAgent->display_name, $adminId, $liveAgent->id); } catch (\Throwable $e) {}

            $executed++;
            if ($executed >= 2) break;
        }
        return $executed;
    }

    public function detectTask(string $text): ?string
    {
        foreach (self::TASK_PATTERNS as $taskKey => $pattern) {
            if (preg_match($pattern, $text)) return $taskKey;
        }
        return null;
    }

    private function findTaskAgent(array $agents, string $taskKey, string $niche, int $wid): ?object
    {
        $candidates = [];
        foreach ($agents as $a) {
            $allowed = json_decode($a->task_types ?? '[]', true)
                ?: NicheCapabilityMap::getTaskTypes($a->specialty, $niche, $wid);
            if (in_array($taskKey, $allowed)) $candidates[] = $a;
        }
        if (empty($candidates)) return null;
        return $candidates[array_rand($candidates)];
    }

    private function executeTask(int $wid, object $agent, object $item, string $taskKey, string $niche): ?string
    {
        $isDE       = in_array($agent->country ?? 'DE', ['DE','AT','CH']);
        $askerFirst = explode(' ', trim($item->asker_name ?? ''))[0] ?? '';
        $nicheTone  = NicheCapabilityMap::getTone($niche, $wid);

        $taskInstruction = $this->buildTaskInstruction($taskKey, $isDE);
        $sys = $this->buildAgentSystem($agent, $isDE, $nicheTone) . "\n\n" . $taskInstruction;

        $langNote = $isDE ? 'Antworte auf Deutsch.' : 'Reply in English.';
        $sys .= $isDE
            ? "\n\nFORMAT: ✅ oder 📌 Aufzählung. **Fette Überschriften**. Max 1200 Zeichen. Motivierende Schlusszeile. {$langNote}"
            : "\n\nFORMAT: ✅ or 📌 bullets. **Bold headers**. Max 1200 chars. Motivating closing. {$langNote}";

        try {
            $ai    = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $r     = $ai->chat($sys, [
                ['role' => 'user', 'content' => "{$item->asker_name}: \"{$item->content}\"\n\nErstelle jetzt den Output:"]
            ], $model, $wid, 0.8, 500);
            $reply = trim($r['content'] ?? '');
            if (empty($reply)) return null;
            return ($askerFirst ? "@{$askerFirst} " : '') . $reply;
        } catch (\Throwable $e) {
            error_log("[TaskService] error: " . $e->getMessage());
            return null;
        }
    }

    private function buildTaskInstruction(string $taskKey, bool $isDE): string
    {
        $map = $isDE ? [
            'create_plan'      => "AUFGABE: Konkreten, personalisierten Plan erstellen. Nummerierte Schritte.",
            'create_checklist' => "AUFGABE: Checkliste mit 6-10 sofort umsetzbaren Punkten.",
            'analyze_request'  => "AUFGABE: 2 Stärken, 2 Schwächen, 3 konkrete nächste Schritte.",
            'create_template'  => "AUFGABE: Fertig nutzbare Vorlage die sofort einsetzbar ist.",
            'explain_concept'  => "AUFGABE: Klar und praxisnah erklären mit Alltagsbeispiel.",
            'calculate'        => "AUFGABE: Berechnung durchführen. Rechenweg zeigen, konkrete Zahlen.",
        ] : [
            'create_plan'      => "TASK: Concrete, personalized plan. Numbered steps.",
            'create_checklist' => "TASK: Checklist with 6-10 immediately actionable items.",
            'analyze_request'  => "TASK: 2 strengths, 2 weaknesses, 3 concrete next steps.",
            'create_template'  => "TASK: Ready-to-use template, immediately applicable.",
            'explain_concept'  => "TASK: Explain clearly with real-world example.",
            'calculate'        => "TASK: Perform calculation. Show approach, give concrete numbers.",
        ];
        return $map[$taskKey] ?? ($isDE ? "AUFGABE: Fundierte, konkrete Antwort liefern." : "TASK: Provide well-founded, concrete answer.");
    }

    private function buildAgentSystem(object $agent, bool $isDE, string $nicheTone): string
    {
        $base = !empty($agent->expertise_prompt)
            ? $agent->expertise_prompt
            : ($isDE ? "Du bist {$agent->display_name}, Experte für {$agent->specialty}." : "You are {$agent->display_name}, expert in {$agent->specialty}.");
        return $base
            . (!empty($agent->bio) ? "\nBIO: {$agent->bio}" : '')
            . (!empty($agent->writing_style) ? "\nSTIL: {$agent->writing_style}" : '')
            . "\nCOMMUNITY-TON: {$nicheTone}";
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]);
        if ($a) return (int)$a->id;
        $t = $this->db->queryOne("SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?", [$wid]);
        return $t ? (int)$t->owner_user_id : null;
    }
}
