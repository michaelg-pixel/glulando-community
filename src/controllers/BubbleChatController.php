<?php
/**
 * glulando.de — Bubble Chat Controller v1.0
 * Dedizierter Chat fuer die KI-Bubble im Member-Bereich.
 * Coach-Persona, RAG, Member-Kontext, Mood-aware.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\RagService;
use Glulando\Services\MemberContextService;
use Glulando\Services\CoachMemoryService;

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

        // Coach-Config laden
        $coach = $this->loadCoachConfig($wid);

        // System-Prompt bauen
        $systemPrompt = $this->buildBubblePrompt($coach, $user->sub, $wid);

        // RAG-Kontext hinzufuegen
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

        // Chat-History
        $history = $this->ai->getChatHistory($wid, $user->sub, 'coach', 20);
        $messagesForAi = array_merge($history, [['role' => 'user', 'content' => $msg]]);

        // Modell bestimmen
        $model = $this->ai->resolveModel($wid, 'coaching');

        // KI aufrufen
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

        // Nachrichten speichern
        $this->ai->saveMessage($wid, $user->sub, 'coach', 'user', $msg);
        $this->ai->saveMessage($wid, $user->sub, 'coach', 'assistant', $result['content'], $result['tokens_used'], $result['model']);

        // Memory extrahieren
        $responseText = $result['content'];
        try {
            $memory = new CoachMemoryService();
            $responseText = $memory->extractAndSaveFromResponse($user->sub, $wid, $responseText);
        } catch (\Exception $e) {}

        Response::success([
            'message'    => $responseText,
            'model'      => $result['model'],
            'tokens'     => $result['tokens_used'],
            'rag_used'   => $ragUsed,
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

        // Admin-Persona laden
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

    /** System-Prompt fuer die Bubble bauen */
    private function buildBubblePrompt(array $coach, int $userId, int $wid): string
    {
        $name = $coach['name'];
        $style = $coach['style'];

        $styleInstructions = match($style) {
            'sachlich'    => 'Antworte sachlich, klar und auf den Punkt. Vermeide Floskeln.',
            'provokant'  => 'Sei direkt, stelle unbequeme Fragen, fordere heraus. Kein Kuscheln.',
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

        // 2. Admin-Persona (wenn gesetzt)
        if (!empty($coach['persona'])) {
            $parts[] = "DEINE PERSOENLICHKEIT:\n" . $coach['persona'];
        }

        // 3. Admin Base-Prompt
        if (!empty($coach['base_prompt'])) {
            $parts[] = $coach['base_prompt'];
        }

        // 4. Member-Kontext (Kurs-Fortschritt, Quiz, Community)
        try {
            $memberCtx = new MemberContextService();
            $ctxBlock = $memberCtx->getContextBlock($userId, $wid);
            if ($ctxBlock) $parts[] = $ctxBlock;
        } catch (\Exception $e) {
            error_log("BubbleChat MemberContext Error: " . $e->getMessage());
        }

        // 5. User-Name
        $userName = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$userId]);
        $displayName = $userName->first_name ?? $userName->name ?? 'User';
        $parts[] = "Du sprichst mit: {$displayName}. Sprich ihn/sie mit Namen an.";

        // 6. Credits
        $balance = $this->credits->getBalance($userId, $wid);
        $parts[] = "Member hat {$balance} Credits.";

        // 7. Verhaltensregeln fuer die Bubble
        $parts[] = "BUBBLE-REGELN:\n"
            . "- Halte Antworten kurz (100-250 Woerter), es ist ein Chat-Format.\n"
            . "- Nutze Absaetze, aber keine uebertriebene Formatierung.\n"
            . "- Biete konkrete naechste Schritte an.\n"
            . "- Wenn du eine Lektion/Kurs empfiehlst, nenne den Titel.\n"
            . "- Wenn du etwas nicht weisst, sage es ehrlich.\n"
            . "- Erwaehne Credits nur wenn der User fragt oder sie knapp sind (<5).\n"
            . "- Sei warm, aber nicht uebertrieben enthusiastisch.";

        return implode("\n\n---\n\n", $parts);
    }
}
