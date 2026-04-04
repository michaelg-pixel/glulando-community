<?php
/**
 * glulando.de — Sales Chat Responder v1.0
 * Reagiert auf Member-Nachrichten in Sales-Chatraeumen.
 *
 * Erkennt:
 *  - Einwaende (zu teuer, keine Zeit, unsicher) → Einwandbehandlung
 *  - Fragen (was lerne ich, wie lange, Garantie?) → konkrete Antwort
 *  - Interesse (klingt gut, erzaehl mehr) → Closer mit CTA
 *  - Ablehnung (nein danke, kein Interesse) → respektvoller Abschluss
 *  - Smalltalk → zurueck zum Thema lenken
 *
 * Wird vom ChatRoomMessageController::send() aufgerufen (nach Message-Insert).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesChatResponder
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai  = new AiService();
    }

    /**
     * Prueft ob die Nachricht in einem Sales-Room ist und antwortet.
     * Returnt true wenn eine Antwort gesendet wurde.
     */
    public function handleMessage(int $roomId, int $senderId, string $content): bool
    {
        // Ist das ein aktiver Sales-Room?
        $sales = $this->db->queryOne(
            "SELECT scr.*, c.title as course_title, c.description as course_desc,
                    c.price, c.access_level,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as video_count,
                    (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) as enrollments
             FROM sales_chat_rooms scr
             JOIN courses c ON c.id = scr.course_id
             WHERE scr.room_id = ? AND scr.status = 'active'",
            [$roomId]
        );
        if (!$sales) return false;

        // Nur auf Member-Nachrichten reagieren, nicht auf eigene
        $admin = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$sales->webapp_id]
        );
        if (!$admin || (int)$senderId === (int)$admin->id) return false;

        // Follow-Up-Automation stoppen (Member ist aktiv)
        $this->db->execute(
            "UPDATE sales_chat_rooms SET next_followup_at = NULL WHERE id = ?",
            [$sales->id]
        );

        // Bisherigen Chatverlauf laden (letzte 10 Nachrichten)
        $history = $this->db->query(
            "SELECT sender_id, content, message_type FROM chat_room_messages
             WHERE room_id = ? AND is_deleted = 0 AND message_type = 'text'
             ORDER BY created_at DESC LIMIT 10",
            [$roomId]
        );
        $history = array_reverse($history ?: []);

        // Member-Intent erkennen
        $intent = $this->detectIntent($content);

        // KI-Antwort generieren
        $response = $this->generateResponse(
            $sales, $admin->id, $senderId, $content, $history, $intent
        );

        if (!$response) return false;

        // Antwort senden (als Admin/Coach)
        $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type, created_at)
             VALUES (?, ?, ?, 'text', NOW())",
            [$roomId, $admin->id, $response]
        );
        $this->db->execute("UPDATE chat_rooms SET last_message_at = NOW() WHERE id = ?", [$roomId]);

        // Bei klarer Ablehnung: Room schliessen
        if ($intent === 'rejection') {
            $this->db->execute(
                "UPDATE sales_chat_rooms SET status = 'expired', archived_at = DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id = ?",
                [$sales->id]
            );

            // Signal tracken
            SalesEscalationService::trackSignal(
                (int)$sales->webapp_id, $senderId, (int)$sales->course_id,
                'rejected', ['reason' => mb_substr($content, 0, 200)]
            );
        }

        // Bei Einwand: Signal tracken fuer Eskalations-Logik
        if ($intent === 'objection') {
            SalesEscalationService::trackSignal(
                (int)$sales->webapp_id, $senderId, (int)$sales->course_id,
                'objection', ['text' => mb_substr($content, 0, 200)]
            );
        }

        return true;
    }

    /**
     * Erkennt den Intent der Member-Nachricht (Keyword-basiert, schnell).
     */
    private function detectIntent(string $text): string
    {
        $lower = mb_strtolower($text);

        // Ablehnung
        $rejections = ['nein danke', 'kein interesse', 'nicht kaufen', 'zu teuer fuer mich',
                       'no thanks', 'not interested', 'lass mal', 'brauch ich nicht',
                       'will ich nicht', 'passt nicht', 'vielleicht spaeter nicht'];
        foreach ($rejections as $r) {
            if (str_contains($lower, $r)) return 'rejection';
        }

        // Einwaende
        $objections = ['zu teuer', 'kein geld', 'kein budget', 'keine zeit', 'zu wenig zeit',
                       'bin unsicher', 'weiss nicht', 'muss ueberlegen', 'spaeter',
                       'too expensive', 'no time', 'not sure', 'lohnt sich das',
                       'bringt das was', 'funktioniert das', 'erfahrung', 'bewertung'];
        foreach ($objections as $o) {
            if (str_contains($lower, $o)) return 'objection';
        }

        // Interesse
        $interest = ['klingt gut', 'interessant', 'erzaehl mehr', 'was lerne ich',
                     'wie lang', 'was kostet', 'gibt es rabatt', 'sounds good',
                     'tell me more', 'ok', 'ja', 'mach ich', 'will ich', 'kaufen',
                     'wo klicke', 'wie geht das', 'link'];
        foreach ($interest as $i) {
            if (str_contains($lower, $i)) return 'interest';
        }

        // Fragen
        if (str_contains($text, '?')) return 'question';

        return 'neutral';
    }

    /**
     * Generiert die KI-Antwort basierend auf Intent + Kontext.
     */
    private function generateResponse(
        object $sales, int $adminId, int $memberId, string $memberMsg,
        array $history, string $intent
    ): ?string {
        $wid = (int)$sales->webapp_id;

        $coachConfig = $this->db->queryOne(
            "SELECT w.bubble_coach_name, u.first_name as admin_first
             FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
        );
        $coachName = $coachConfig->bubble_coach_name ?: $coachConfig->admin_first ?: 'Coach';

        $member = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$memberId]);
        $memberFirst = $member->first_name ?: explode(' ', $member->name ?? '')[0] ?: '';

        $priceStr = (float)($sales->price ?? 0) > 0
            ? number_format((float)$sales->price, 0, ',', '.') . ' EUR' : 'kostenlos';

        // Chatverlauf als Context
        $chatContext = '';
        foreach ($history as $msg) {
            $role = ((int)$msg->sender_id === $adminId) ? 'Coach' : 'Member';
            $chatContext .= "{$role}: {$msg->content}\n";
        }

        $intentInstruction = match ($intent) {
            'rejection' => "Der Member lehnt klar ab. Akzeptiere es respektvoll. Kein weiterer Verkaufsversuch. "
                . "Sag sowas wie 'Kein Problem, die Tuer steht offen. Wenn du Fragen hast, meld dich jederzeit.' "
                . "Kurz und wuerdvoll. Max 2 Saetze.",

            'objection' => "Der Member hat einen Einwand. Behandle ihn empathisch:\n"
                . "- 'Zu teuer' → Wert betonen, Ratenzahlung erwaehnen falls vorhanden, kostenlose Vorschau anbieten\n"
                . "- 'Keine Zeit' → '5-10 Min Videos, eigenes Tempo'\n"
                . "- 'Unsicher' → 'Probier die kostenlosen Videos, dann entscheidest du'\n"
                . "- 'Muss ueberlegen' → 'Klar, nimm dir Zeit. Ich bin hier wenn du Fragen hast.'\n"
                . "Nie aufdringlich. Einmal ansprechen, nicht wiederholen.",

            'interest' => "Der Member zeigt Interesse! Jetzt den Deal abschliessen:\n"
                . "- Konkreten Nutzen nochmal nennen\n"
                . "- Checkout-Link klar hervorheben\n"
                . "- Wenn er fragt wie: Erklaere den Klick-Weg\n"
                . "- Begeisterung zeigen aber nicht uebertreiben",

            'question' => "Der Member hat eine Frage. Beantworte sie konkret und ehrlich.\n"
                . "Nutze Kursdetails aus dem Kontext. Bleib beim Thema.",

            default => "Der Member hat geantwortet. Reagiere natuerlich und halte das Gespraech am Laufen.\n"
                . "Finde einen Aufhaenger zum Kurs wenn es passt, aber nicht erzwingen.",
        };

        $sys = "Du bist '{$coachName}' in einem privaten 1:1 Sales-Chat.\n"
            . "Kurs: \"{$sales->course_title}\" ({$sales->video_count} Videos, {$priceStr})\n"
            . "Teilnehmer: {$sales->enrollments}\n"
            . "Checkout: {$sales->checkout_url}\n\n"
            . "INTENT: {$intent}\n{$intentInstruction}\n\n"
            . "REGELN:\n"
            . "- Max 3 Saetze. Wie WhatsApp, nicht wie eine Email.\n"
            . "- Kein Markdown. Max 1 Emoji.\n"
            . "- Sprich {$memberFirst} mit Namen an wenn passend.\n"
            . "- Bei Ablehnung: SOFORT aufhoeren zu verkaufen.\n"
            . "- Nie luegen oder uebertreiben.\n"
            . "- Checkout-Link NUR bei Interesse/Closer erwaehnen.\n\n"
            . "CHATVERLAUF:\n{$chatContext}";

        try {
            $result = $this->ai->chat($sys,
                [['role' => 'user', 'content' => "Member schreibt: \"{$memberMsg}\""]],
                '', $wid, 0.8, 150
            );
            $reply = trim($result['content'] ?? '');
            return mb_strlen($reply) >= 5 ? $reply : null;
        } catch (\Throwable $e) {
            error_log("SalesChatResponder: " . $e->getMessage());
            return null;
        }
    }
}
