<?php
/**
 * glulando.de — Bubble Chat Controller v2.0
 * v2.0: + Mood-Detection (MoodDetectorService), Churn-Alert an Admin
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

        // Credits pruefen
        $cost = $this->credits->getCost('chat_message');
        $balance = $this->credits->getBalance($user->sub, $wid);
        if ($cost > 0 && $balance < $cost) {
            Response::error('Nicht genug Credits.', 402, ['required' => $cost, 'balance' => $balance]);
            return;
        }

        // Mood Detection (NICHT gespeichert — nur fuer diesen Request)
        $mood = MoodDetectorService::detect($msg);

        // Coach-Config laden
        $coach = $this->loadCoachConfig($wid);

        // System-Prompt bauen (inkl. Mood-Hint)
        $systemPrompt = $this->buildBubblePrompt($coach, $user->sub, $wid, $mood);

        // RAG-Kontext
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
            $pageContent = mb_substr(strip_tags($context['page_content']), 0, 3000);
            $systemPrompt .= "\n\nAKTUELLE SEITE ({$context['type'] ?? 'unbekannt'}):\n{$pageContent}";
        }

        // Chat-History + AI-Call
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

        // Credits
        $newBalance = $cost > 0
            ? $this->credits->deduct($user->sub, $wid, 'chat_message', 'Bubble: ' . mb_substr($msg, 0, 50))
            : $balance;

        // Nachrichten speichern
        $this->ai->saveMessage($wid, $user->sub, 'coach', 'user', $msg);
        $this->ai->saveMessage($wid, $user->sub, 'coach', 'assistant', $result['content'], $result['tokens_used'], $result['model']);

        // Memory extrahieren
        $responseText = $result['content'];
        try {
            $memory = new CoachMemoryService();
            $responseText = $memory->extractAndSaveFromResponse($user->sub, $wid, $responseText);
        } catch (\Exception $e) {}

        // Churn-Alert an Admin (async, blockiert nicht)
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

    /** Coach-Konfiguration laden */
    private function loadCoachConfig(int $wid): array
    {
        $w = $this->db->queryOne(
            "SELECT name, bubble_coach_name, agent_avatar_url, primary_color, coaching_style FROM webapps WHERE id = ?",
            [$wid]
        );

        $name = 'KI-Coach';
        $style = 'motivierend';
        if ($w) {
            $name = $w->bubble_coach_name ?: $w->name ?: 'KI-Coach';
            $style = $w->coaching_style ?: 'motivierend';
        }

        $settings = $this->ai->getWebappAiSettings($wid);
        $persona = ($settings && !empty($settings->agent_persona)) ? $settings->agent_persona : '';
        $basePrompt = ($settings && !empty($settings->base_prompt)) ? $settings->base_prompt : '';

        return [
            'name'       => $name,
            'style'      => $style,
            'persona'    => $persona,
            'base_prompt' => $basePrompt,
            'avatar'     => $w->agent_avatar_url ?? null,
        ];
    }

    /** System-Prompt bauen (mit Mood-Hint) */
    private function buildBubblePrompt(array $coach, int $userId, int $wid, array $mood): string
    {
        $name = $coach['name'];
        $style = $coach['style'];

        $styleInstructions = match($style) {
            'sachlich'    => 'Antworte sachlich, klar und auf den Punkt. Vermeide Floskeln.',
            'provokant'  => 'Sei direkt, stelle unbequeme Fragen, fordere heraus.',
            'empathisch'  => 'Hoere aktiv zu, zeige Verstaendnis, validiere Gefuehle zuerst.',
            'direkt'     => 'Komm schnell zum Punkt, gib klare Handlungsanweisungen.',
            default      => 'Sei motivierend, feiere kleine Siege, ermutige bei Rueckschlaegen.',
        };

        $parts = [];

        // 1. Coach-Identitaet
        $parts[] = "Du bist {$name} — der persoenliche Coach in dieser Community. "
            . "Du bist KEIN generischer KI-Assistent. Du bist ein echter Coach-Klon. "
            . "Sprich IMMER als {$name} in der ersten Person. "
            . "Antworte auf Deutsch. Benutze du/dein.\n\n"
            . "Dein Coaching-Stil: {$styleInstructions}";

        // 2. Admin-Persona
        if (!empty($coach['persona'])) {
            $parts[] = "DEINE PERSOENLICHKEIT:\n" . $coach['persona'];
        }

        // 3. Admin Base-Prompt
        if (!empty($coach['base_prompt'])) {
            $parts[] = $coach['base_prompt'];
        }

        // 4. Mood-Hint (dynamisch pro Nachricht)
        if (!empty($mood['prompt_hint'])) {
            $parts[] = $mood['prompt_hint'];
        }

        // 5. Member-Kontext
        try {
            $memberCtx = new MemberContextService();
            $ctxBlock = $memberCtx->getContextBlock($userId, $wid);
            if ($ctxBlock) $parts[] = $ctxBlock;
        } catch (\Exception $e) {
            error_log("BubbleChat MemberContext Error: " . $e->getMessage());
        }

        // 6. User-Name
        $userName = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$userId]);
        $displayName = $userName->first_name ?? $userName->name ?? 'User';
        $parts[] = "Du sprichst mit: {$displayName}. Sprich ihn/sie mit Namen an.";

        // 7. Credits
        $balance = $this->credits->getBalance($userId, $wid);
        $parts[] = "Member hat {$balance} Credits.";

        // 8. Bubble-Regeln
        $parts[] = "BUBBLE-REGELN:\n"
            . "- Halte Antworten kurz (100-250 Woerter), Chat-Format.\n"
            . "- Nutze Absaetze, keine uebertriebene Formatierung.\n"
            . "- Biete konkrete naechste Schritte an.\n"
            . "- Wenn du Lektionen empfiehlst, nenne den Titel.\n"
            . "- Wenn du etwas nicht weisst, sage es ehrlich.\n"
            . "- Erwaehne Credits nur wenn gefragt oder knapp (<5).\n"
            . "- Sei warm, aber nicht uebertrieben enthusiastisch.";

        return implode("\n\n---\n\n", $parts);
    }

    /** Churn-Alert: Admin per Notification + optional Push benachrichtigen */
    private function sendChurnAlert(int $wid, int $userId, string $msg): void
    {
        try {
            $member = $this->db->queryOne("SELECT name, first_name, email FROM users WHERE id = ?", [$userId]);
            $memberName = $member->first_name ?? $member->name ?? 'Unbekannt';

            // Admin(s) der WebApp finden
            $admins = $this->db->query(
                "SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 3",
                [$wid]
            );

            $snippet = mb_substr($msg, 0, 120);
            $title = "Churn-Risiko: {$memberName}";
            $body = "Member \"{$memberName}\" zeigt Abwanderungssignale: \"{$snippet}...\"";

            foreach ($admins as $admin) {
                // In-App Notification
                $this->db->insert(
                    "INSERT INTO notifications (webapp_id, user_id, type, title, message, created_at) VALUES (?, ?, 'churn_alert', ?, ?, NOW())",
                    [$wid, $admin->id, $title, $body]
                );

                // Push (wenn PushService existiert)
                try {
                    if (class_exists(PushService::class)) {
                        $push = new PushService();
                        $push->sendToUser($admin->id, $wid, $title, $body, '/admin/members');
                    }
                } catch (\Exception $e) {}
            }
        } catch (\Exception $e) {
            error_log("BubbleChat ChurnAlert Error: " . $e->getMessage());
        }
    }
}
