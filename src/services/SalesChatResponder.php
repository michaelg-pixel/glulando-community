<?php
/**
 * glulando.de — Sales Chat Responder v2.0
 * v2.0: Dynamische Einwandbehandlung mit RAG, Member-Kontext,
 *        Wiederholungs-Vermeidung, alternativen Angeboten, Social Proof
 * v1.0: Keyword-basierte Intent-Erkennung + statische Antwort-Templates
 *
 * Wird vom ChatRoomMessageController::send() aufgerufen.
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

    public function handleMessage(int $roomId, int $senderId, string $content): bool
    {
        $sales = $this->db->queryOne(
            "SELECT scr.*, c.title as course_title, c.description as course_desc,
                    c.price, c.access_level, c.target_audience, c.free_preview_count,
                    c.launch_price, c.launch_price_until,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as video_count,
                    (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) as enrollments
             FROM sales_chat_rooms scr
             JOIN courses c ON c.id = scr.course_id
             WHERE scr.room_id = ? AND scr.status = 'active'",
            [$roomId]
        );
        if (!$sales) return false;

        $wid = (int)$sales->webapp_id;
        $admin = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
        );
        if (!$admin || (int)$senderId === (int)$admin->id) return false;

        // Follow-Up stoppen
        $this->db->execute("UPDATE sales_chat_rooms SET next_followup_at = NULL WHERE id = ?", [$sales->id]);

        // Chatverlauf (letzte 12)
        $history = $this->db->query(
            "SELECT sender_id, content, message_type FROM chat_room_messages
             WHERE room_id = ? AND is_deleted = 0 AND message_type = 'text'
             ORDER BY created_at DESC LIMIT 12", [$roomId]
        );
        $history = array_reverse($history ?: []);

        // v2.0: KI-basierte Intent-Erkennung (nicht nur Keywords)
        $intentData = $this->detectIntentWithAi($wid, $content, $history, $admin->id);
        $intent = $intentData['intent'] ?? 'neutral';
        $objectionType = $intentData['objection_type'] ?? null;

        // v2.0: Kontext anreichern
        $context = $this->buildRichContext($wid, $sales, $senderId, $admin->id, $history, $intent, $objectionType);

        // KI-Antwort generieren
        $response = $this->generateResponse($wid, $sales, $content, $context, $intent);
        if (!$response) return false;

        $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type, created_at)
             VALUES (?, ?, ?, 'text', NOW())",
            [$roomId, $admin->id, $response]
        );
        $this->db->execute("UPDATE chat_rooms SET last_message_at = NOW() WHERE id = ?", [$roomId]);

        if ($intent === 'rejection') {
            $this->db->execute(
                "UPDATE sales_chat_rooms SET status = 'expired', archived_at = DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id = ?",
                [$sales->id]
            );
            SalesEscalationService::trackSignal($wid, $senderId, (int)$sales->course_id, 'rejected', [
                'reason' => mb_substr($content, 0, 200),
            ]);
        }

        if ($intent === 'objection') {
            SalesEscalationService::trackSignal($wid, $senderId, (int)$sales->course_id, 'objection', [
                'text' => mb_substr($content, 0, 200),
                'type' => $objectionType,
            ]);
        }

        return true;
    }

    /**
     * v2.0: KI-basierte Intent-Erkennung — versteht Nuancen, nicht nur Keywords.
     */
    private function detectIntentWithAi(int $wid, string $text, array $history, int $adminId): array
    {
        // Schneller Keyword-Vorfilter fuer offensichtliche Faelle
        $lower = mb_strtolower($text);
        $quickReject = ['nein danke', 'kein interesse', 'lass mal', 'brauch ich nicht', 'will ich nicht', 'no thanks'];
        foreach ($quickReject as $r) { if (str_contains($lower, $r)) return ['intent' => 'rejection']; }

        $quickInterest = ['ja', 'kaufen', 'will ich', 'mach ich', 'link bitte', 'wo klicke'];
        foreach ($quickInterest as $i) { if ($lower === $i || str_starts_with($lower, $i . ' ')) return ['intent' => 'interest']; }

        // Fuer alles andere: KI analysiert den Intent
        $chatSnippet = '';
        $lastMsgs = array_slice($history, -4);
        foreach ($lastMsgs as $m) {
            $role = ((int)$m->sender_id === $adminId) ? 'Coach' : 'Member';
            $chatSnippet .= "{$role}: " . mb_substr($m->content, 0, 100) . "\n";
        }

        $prompt = "Letzte Chat-Nachrichten:\n{$chatSnippet}\nNeue Nachricht vom Member:\n\"{$text}\"\n\n"
            . "Analysiere den Intent. NUR JSON:\n"
            . "{\"intent\":\"objection|interest|rejection|question|neutral\","
            . "\"objection_type\":\"price|time|trust|relevance|alternative|experience|null\","
            . "\"emotion\":\"skeptisch|frustriert|neugierig|begeistert|neutral\","
            . "\"summary\":\"1 Satz was der Member meint\"}";

        try {
            $r = $this->ai->chat(
                'Intent-Analyst. Erkenne Kaufabsicht/Einwaende. NUR JSON, kein Markdown.',
                [['role' => 'user', 'content' => $prompt]],
                '', $wid, 0.2, 120
            );
            $parsed = json_decode(
                preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($r['content'] ?? '')),
                true
            );
            if ($parsed && !empty($parsed['intent'])) return $parsed;
        } catch (\Throwable $e) {
            error_log("SalesChatResponder Intent: " . $e->getMessage());
        }

        return ['intent' => str_contains($text, '?') ? 'question' : 'neutral'];
    }

    /**
     * v2.0: Reicher Kontext — RAG, Member-Profil, bisherige Einwaende, Alternativen.
     */
    private function buildRichContext(int $wid, object $sales, int $memberId, int $adminId, array $history, string $intent, ?string $objType): string
    {
        $ctx = '';

        // 1. RAG: Kurs-Wissen laden (was der Coach dazu weiss)
        if ($intent === 'objection' || $intent === 'question') {
            try {
                $rag = new RagService();
                $query = $sales->course_title . ' ' . ($objType ?? '');
                $chunks = $rag->retrieve($wid, $query);
                if (!empty($chunks)) {
                    $ctx .= "\nKURS-WISSEN (aus Coach-Wissensbasis):\n" . $rag->buildContextBlock($chunks) . "\n";
                }
            } catch (\Throwable $e) {}
        }

        // 2. Member-Profil laden
        $profile = $this->db->queryOne(
            "SELECT goal, experience_level, available_hours, niche
             FROM user_intent_profiles WHERE user_id = ? AND webapp_id = ?",
            [$memberId, $wid]
        );
        if ($profile) {
            $ctx .= "\nMEMBER-PROFIL:\n";
            if ($profile->goal) $ctx .= "- Ziel: {$profile->goal}\n";
            if ($profile->experience_level) $ctx .= "- Level: {$profile->experience_level}\n";
            if ($profile->available_hours) $ctx .= "- Zeit: {$profile->available_hours}\n";
            if ($profile->niche) $ctx .= "- Nische: {$profile->niche}\n";
        }

        // 3. Bisherige Einwaende (Wiederholung vermeiden)
        $prevObjections = $this->db->query(
            "SELECT signal_data FROM course_interest_signals
             WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND signal_type = 'objection'
             ORDER BY created_at DESC LIMIT 5",
            [$wid, $memberId, (int)$sales->course_id]
        );
        if (!empty($prevObjections)) {
            $types = [];
            foreach ($prevObjections as $o) {
                $d = json_decode($o->signal_data, true);
                if (!empty($d['type'])) $types[] = $d['type'];
            }
            $types = array_unique($types);
            if (!empty($types)) {
                $ctx .= "\nBEREITS BEHANDELTE EINWAENDE: " . implode(', ', $types) . "\n";
                $ctx .= "WICHTIG: Wiederhole NICHT dieselbe Argumentation. Probiere einen neuen Winkel.\n";
            }
        }

        // 4. Alternative Angebote (guenstigere Kurse, Bundles)
        if ($objType === 'price') {
            $cheaper = $this->db->query(
                "SELECT title, price FROM courses WHERE webapp_id = ? AND status = 'published'
                 AND id != ? AND price > 0 AND price < ? ORDER BY price ASC LIMIT 2",
                [$wid, (int)$sales->course_id, (float)$sales->price]
            );
            if (!empty($cheaper)) {
                $ctx .= "\nGUENSTIGERE ALTERNATIVEN:\n";
                foreach ($cheaper as $c) {
                    $ctx .= "- \"{$c->title}\" fuer " . number_format((float)$c->price, 0) . " EUR\n";
                }
            }

            // Launch-Preis?
            if ($sales->launch_price && $sales->launch_price_until && strtotime($sales->launch_price_until) > time()) {
                $days = (int)ceil((strtotime($sales->launch_price_until) - time()) / 86400);
                $ctx .= "AKTIONSPREIS: {$sales->launch_price} EUR (noch {$days} Tage)\n";
            }

            // Kostenlose Vorschau?
            if ((int)($sales->free_preview_count ?? 0) > 0) {
                $ctx .= "KOSTENLOSE VORSCHAU: {$sales->free_preview_count} Videos gratis\n";
            }
        }

        // 5. Social Proof (echte Daten)
        if ($intent === 'objection' && in_array($objType, ['trust', 'relevance', 'experience'])) {
            $completions = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM course_progress
                 WHERE course_id = ? AND completed = 1", [(int)$sales->course_id]
            );
            if ($completions && (int)$completions->cnt > 0) {
                $ctx .= "SOCIAL PROOF: {$completions->cnt} Members haben den Kurs abgeschlossen\n";
            }
        }

        // 6. Eskalationsstufe (wie viele Einwaende bisher?)
        $objCount = count($prevObjections ?? []);
        if ($objCount >= 3) {
            $ctx .= "\nESKALATION: {$objCount} Einwaende bisher. Member ist schwer zu ueberzeugen.\n"
                . "Strategie: Nicht mehr pushen. Anbieten: 'Soll ich dir eine kostenlose Probe schicken?' oder respektvoll loslassen.\n";
        }

        return $ctx;
    }

    /**
     * v2.0: Dynamische KI-Antwort mit vollem Kontext.
     */
    private function generateResponse(int $wid, object $sales, string $memberMsg, string $context, string $intent): ?string
    {
        $coach = $this->db->queryOne(
            "SELECT w.bubble_coach_name, u.first_name, cac.comment_style
             FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             LEFT JOIN community_ai_config cac ON cac.webapp_id = w.id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
        );
        $coachName = $coach->bubble_coach_name ?: $coach->first_name ?: 'Coach';
        $style = $coach->comment_style ?? 'empathisch, kompetent, locker';

        $priceStr = (float)($sales->price ?? 0) > 0
            ? number_format((float)$sales->price, 0, ',', '.') . ' EUR' : 'kostenlos';

        $intentBlock = match ($intent) {
            'rejection' => "AKTION: Akzeptiere respektvoll. Max 2 Saetze. Tuer offen lassen. KEIN Verkauf.",

            'objection' => "AKTION: Behandle den Einwand dynamisch.\n"
                . "- Verstehe GENAU was ihn stoert (nicht generisch antworten)\n"
                . "- Nutze die Kurs-Wissensbasis und Member-Profil fuer personalisierte Argumente\n"
                . "- Wenn du den Einwand schon behandelt hast: neuen Winkel finden\n"
                . "- Bei Preis: Alternativen/Vorschau anbieten, nicht nur 'ist es wert'\n"
                . "- Bei Vertrauen: Echte Zahlen/Ergebnisse nennen\n"
                . "- Bei Relevanz: Auf sein konkretes Ziel eingehen\n"
                . "- Nach 3+ Einwaenden: Nicht mehr verkaufen, stattdessen Probe anbieten oder respektvoll loslassen",

            'interest' => "AKTION: Closer. Checkout-Link hervorheben. Konkreten naechsten Schritt erklaeren.",

            'question' => "AKTION: Ehrlich beantworten. Kurs-Wissen nutzen. Wenn du es nicht weisst: sag es.",

            default => "AKTION: Natuerlich reagieren. Zum Kurs-Thema lenken wenn passend.",
        };

        $sys = "Du bist '{$coachName}'. Stil: {$style}\n"
            . "Kurs: \"{$sales->course_title}\" ({$sales->video_count} Videos, {$priceStr})\n"
            . "Teilnehmer: {$sales->enrollments}\nCheckout: {$sales->checkout_url}\n\n"
            . "{$intentBlock}\n{$context}\n"
            . "REGELN:\n"
            . "- Max 4 Saetze. WhatsApp-Stil.\n"
            . "- PERSONALISIERT antworten (Member-Profil + seine Worte aufgreifen)\n"
            . "- Checkout-Link nur bei Interest/Closer\n"
            . "- Ablehnung sofort respektieren\n"
            . "- Kein Markdown. Max 1 Emoji.\n"
            . "- Nie luegen oder versprechen was der Kurs nicht haelt.";

        try {
            $result = $this->ai->chat($sys,
                [['role' => 'user', 'content' => "Member: \"{$memberMsg}\""]],
                '', $wid, 0.8, 200
            );
            $reply = trim($result['content'] ?? '');
            return mb_strlen($reply) >= 5 ? $reply : null;
        } catch (\Throwable $e) {
            error_log("SalesChatResponder: " . $e->getMessage());
            return null;
        }
    }
}
