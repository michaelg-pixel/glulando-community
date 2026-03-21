<?php
/**
 * glulando.de — Bubble Chat Controller v2.1
 * v2.1: + AgentLearningService (Learnings im Prompt + Topic-Tracking)
 * v2.0: + Mood-Detection, Churn-Alert an Admin
 * v1.0: Coach-Persona, RAG, Member-Kontext
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\RagService;
use Glulando\Services\MemberContextService;
use Glulando\Services\CoachMemoryService;
use Glulando\Services\MoodDetectorService;
use Glulando\Services\AgentLearningService;
use Glulando\Services\PushService;

class BubbleChatController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
    }

    /** POST /bubble/message */
    public function message(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }

        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $msg = trim($input['message'] ?? '');
        if (empty($msg) || mb_strlen($msg) > 5000) {
            Response::error('Nachricht erforderlich (max 5000 Zeichen).', 422);
            return;
        }

        // Credits
        $cost = $this->credits->getCost('chat_message');
        $balance = $this->credits->getBalance($user->sub, $wid);
        if ($cost > 0 && $balance < $cost) {
            Response::error('Nicht genug Credits.', 402, ['required' => $cost, 'balance' => $balance]);
            return;
        }

        // Mood Detection (NICHT gespeichert — nur fuer diesen Request)
        $mood = MoodDetectorService::detect($msg);

        $coach = $this->loadCoachConfig($wid);
        $systemPrompt = $this->buildBubblePrompt($coach, $user->sub, $wid, $mood);

        // RAG
        $ragUsed = false;
        try {
            $rag = new RagService();
            $chunks = $rag->retrieve($wid, $msg);
            if (!empty($chunks)) {
                $systemPrompt .= "\n\n" . $rag->buildContextBlock($chunks);
                $ragUsed = true;
            }
        } catch (\Exception $e) {
            error_log("BubbleChat RAG Error: " . $e->getMessage());
        }

        // Seiten-Kontext
        $context = $input['context'] ?? [];
        if (!empty($context['page_content'])) {
            $pc = mb_substr(strip_tags($context['page_content']), 0, 3000);
            $systemPrompt .= "\n\nAKTUELLE SEITE ({$context['type'] ?? 'unbekannt'}):\n{$pc}";
        }

        // AI-Call
        $history = $this->ai->getChatHistory($wid, $user->sub, 'coach', 20);
        $messagesForAi = array_merge($history, [['role' => 'user', 'content' => $msg]]);
        $model = $this->ai->resolveModel($wid, 'coaching');

        try {
            $result = $this->ai->chat($systemPrompt, $messagesForAi, $model, $wid, 0.7);
        } catch (\RuntimeException $e) {
            error_log("BubbleChat AI Error: " . $e->getMessage());
            Response::error('KI-Fehler: ' . $e->getMessage(), 502);
            return;
        }

        // Credits abziehen
        $newBalance = $cost > 0
            ? $this->credits->deduct($user->sub, $wid, 'chat_message', 'Bubble: ' . mb_substr($msg, 0, 50))
            : $balance;

        // Speichern
        $this->ai->saveMessage($wid, $user->sub, 'coach', 'user', $msg);
        $this->ai->saveMessage($wid, $user->sub, 'coach', 'assistant', $result['content'], $result['tokens_used'], $result['model']);

        // Memory
        $responseText = $result['content'];
        try {
            $memory = new CoachMemoryService();
            $responseText = $memory->extractAndSaveFromResponse($user->sub, $wid, $responseText);
        } catch (\Exception $e) {}

        // Lernverhalten: Thema tracken + Engagement
        try {
            $learner = new AgentLearningService();
            $topic = $this->extractTopic($msg);
            if ($topic) $learner->learnTopicPopularity($wid, $topic);
            $learner->learnMemberEngagement($wid, $user->sub, 'bubble_chat');
        } catch (\Exception $e) {}

        // Churn-Alert
        if (MoodDetectorService::shouldAlertAdmin($mood['mood'], $mood['score'])) {
            $this->sendChurnAlert($wid, $user->sub, $msg);
        }

        Response::success([
            'message'    => $responseText,
            'model'      => $result['model'],
            'tokens'     => $result['tokens_used'],
            'rag_used'   => $ragUsed,
            'mood'       => $mood['mood'],
            'coach_name' => $coach['name'],
            'credits'    => ['used' => $cost, 'balance' => $newBalance],
        ]);
    }

    private function loadCoachConfig(int $wid): array
    {
        $w = $this->db->queryOne(
            "SELECT name, bubble_coach_name, agent_avatar_url, primary_color, coaching_style FROM webapps WHERE id = ?",
            [$wid]
        );
        $name = 'KI-Coach'; $style = 'motivierend';
        if ($w) { $name = $w->bubble_coach_name ?: $w->name ?: 'KI-Coach'; $style = $w->coaching_style ?: 'motivierend'; }

        $settings = $this->ai->getWebappAiSettings($wid);
        return [
            'name'       => $name,
            'style'      => $style,
            'persona'    => ($settings && !empty($settings->agent_persona)) ? $settings->agent_persona : '',
            'base_prompt' => ($settings && !empty($settings->base_prompt)) ? $settings->base_prompt : '',
            'avatar'     => $w->agent_avatar_url ?? null,
        ];
    }

    private function buildBubblePrompt(array $coach, int $userId, int $wid, array $mood): string
    {
        $name = $coach['name'];
        $styleInstructions = match($coach['style']) {
            'sachlich'   => 'Antworte sachlich, klar, auf den Punkt.',
            'provokant'  => 'Sei direkt, stelle unbequeme Fragen, fordere heraus.',
            'empathisch' => 'Hoere aktiv zu, zeige Verstaendnis, validiere Gefuehle.',
            'direkt'     => 'Komm zum Punkt, klare Handlungsanweisungen.',
            default      => 'Sei motivierend, feiere kleine Siege, ermutige bei Rueckschlaegen.',
        };

        $parts = [];

        // 1. Coach-Identitaet
        $parts[] = "Du bist {$name} — der persoenliche Coach in dieser Community. "
            . "Kein generischer KI-Assistent. Ein echter Coach-Klon. "
            . "Sprich als {$name} in der ersten Person. Deutsch, du/dein.\n\n"
            . "Stil: {$styleInstructions}";

        if (!empty($coach['persona'])) $parts[] = "PERSOENLICHKEIT:\n" . $coach['persona'];
        if (!empty($coach['base_prompt'])) $parts[] = $coach['base_prompt'];

        // 4. Mood-Hint
        if (!empty($mood['prompt_hint'])) $parts[] = $mood['prompt_hint'];

        // 5. Gelernte Muster
        try {
            $learner = new AgentLearningService();
            $learnBlock = $learner->getPromptBlock($wid);
            if ($learnBlock) $parts[] = $learnBlock;
        } catch (\Exception $e) {}

        // 6. Member-Kontext
        try {
            $memberCtx = new MemberContextService();
            $ctxBlock = $memberCtx->getContextBlock($userId, $wid);
            if ($ctxBlock) $parts[] = $ctxBlock;
        } catch (\Exception $e) {}

        // 7. User
        $userName = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$userId]);
        $parts[] = "Sprichst mit: " . ($userName->first_name ?? $userName->name ?? 'User') . ". Mit Namen ansprechen.";

        $parts[] = "Credits: " . $this->credits->getBalance($userId, $wid);

        // 8. Regeln
        $parts[] = "BUBBLE-REGELN:\n"
            . "- Kurz (100-250 Woerter), Chat-Format.\n"
            . "- Absaetze ja, uebertriebene Formatierung nein.\n"
            . "- Konkrete naechste Schritte.\n"
            . "- Lektionen mit Titel empfehlen.\n"
            . "- Ehrlich wenn du es nicht weisst.\n"
            . "- Credits nur erwaehnen wenn gefragt oder <5.";

        return implode("\n\n---\n\n", $parts);
    }

    /** Einfache Themen-Extraktion (Keywords) */
    private function extractTopic(string $msg): ?string
    {
        $lower = mb_strtolower($msg);
        $topics = [
            'ernaehrung' => ['ernaehrung','essen','kalorien','protein','diaet','abnehmen','zunehmen','mahlzeit'],
            'training' => ['training','uebung','workout','sport','fitness','muskel','laufen','cardio'],
            'mindset' => ['mindset','motivation','angst','zweifel','disziplin','gewohnheit','routine'],
            'business' => ['business','umsatz','kunden','verkauf','marketing','funnel','launch','produkt'],
            'technik' => ['technik','tool','software','website','einstellung','app','plugin','integration'],
        ];
        foreach ($topics as $topic => $keywords) {
            foreach ($keywords as $kw) {
                if (mb_strpos($lower, $kw) !== false) return $topic;
            }
        }
        return null;
    }

    private function sendChurnAlert(int $wid, int $userId, string $msg): void
    {
        try {
            $member = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$userId]);
            $memberName = $member->first_name ?? $member->name ?? 'Unbekannt';
            $admins = $this->db->query(
                "SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 3",
                [$wid]
            );
            $snippet = mb_substr($msg, 0, 120);
            $title = "Churn-Risiko: {$memberName}";
            $body = "Member \"{$memberName}\" zeigt Abwanderungssignale: \"{$snippet}...\"";

            foreach ($admins as $admin) {
                $this->db->insert(
                    "INSERT INTO notifications (webapp_id, user_id, type, title, message, created_at) VALUES (?, ?, 'churn_alert', ?, ?, NOW())",
                    [$wid, $admin->id, $title, $body]
                );
                try {
                    if (class_exists(PushService::class)) {
                        (new PushService())->sendToUser($admin->id, $wid, $title, $body, '/admin/members');
                    }
                } catch (\Exception $e) {}
            }
        } catch (\Exception $e) {
            error_log("BubbleChat ChurnAlert Error: " . $e->getMessage());
        }
    }
}
