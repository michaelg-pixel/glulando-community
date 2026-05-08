<?php
/**
 * glulando.de — Sales Chat Responder v3.3
 * v3.3: + AiSellingComplianceGuard (EU AI Act Art. 5/50). KI antwortet nicht
 *       mehr automatisch in Sales-Chat-Rooms wenn Tenant kein explizites
 *       Opt-in (sales_replies_enabled=1) hat. Default ist seit Mai 2026 OFF.
 * v3.2: + Bonus-Tools als Verkaufsargument (Kurs-Tools laden + Prompt-Regeln)
 * v3.1: Bugfix UTF-8 Emoji
 * v3.0: + Dynamische Gutscheine bei Preis-Einwaenden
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
             FROM sales_chat_rooms scr JOIN courses c ON c.id = scr.course_id
             WHERE scr.room_id = ? AND scr.status = 'active'", [$roomId]
        );
        if (!$sales) return false;

        $wid = (int)$sales->webapp_id;

        // v3.3: Compliance-Guard. Wenn Tenant nicht explizit opt-in hat, KI
        // greift nicht ein. Sales-Chat-Room bleibt offen, aber ohne KI-Reply.
        if (!AiSellingComplianceGuard::canSendSalesReply($wid)) {
            return false;
        }

        $admin = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
        );
        if (!$admin || (int)$senderId === (int)$admin->id) return false;

        $this->db->execute("UPDATE sales_chat_rooms SET next_followup_at = NULL WHERE id = ?", [$sales->id]);

        $history = $this->db->query(
            "SELECT sender_id, content, message_type FROM chat_room_messages
             WHERE room_id = ? AND is_deleted = 0 AND message_type = 'text'
             ORDER BY created_at DESC LIMIT 12", [$roomId]
        );
        $history = array_reverse($history ?: []);

        $intentData = $this->detectIntentWithAi($wid, $content, $history, $admin->id);
        $intent = $intentData['intent'] ?? 'neutral';
        $objType = $intentData['objection_type'] ?? null;

        $couponData = null;
        if ($intent === 'objection' && $objType === 'price') {
            $couponData = $this->handlePriceEscalation($wid, $senderId, (int)$sales->course_id);
        }

        $context = $this->buildRichContext($wid, $sales, $senderId, $admin->id, $history, $intent, $objType, $couponData);
        $response = $this->generateResponse($wid, $sales, $content, $context, $intent);
        if (!$response) return false;

        if ($couponData && !empty($couponData['checkout_url']) && !str_contains($response, $couponData['code'])) {
            $response .= "\n\n\xF0\x9F\x8E\xAB Code: {$couponData['code']} \xE2\x80\x94 {$couponData['discount_percent']}% Rabatt"
                . "\n\xF0\x9F\x91\x89 {$couponData['checkout_url']}";
        }

        $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type, created_at)
             VALUES (?, ?, ?, 'text', NOW())", [$roomId, $admin->id, $response]
        );
        $this->db->execute("UPDATE chat_rooms SET last_message_at = NOW() WHERE id = ?", [$roomId]);

        if ($intent === 'rejection') {
            $this->db->execute("UPDATE sales_chat_rooms SET status = 'expired', archived_at = DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id = ?", [$sales->id]);
            SalesEscalationService::trackSignal($wid, $senderId, (int)$sales->course_id, 'rejected', ['reason' => mb_substr($content, 0, 200)]);
        }
        if ($intent === 'objection') {
            SalesEscalationService::trackSignal($wid, $senderId, (int)$sales->course_id, 'objection', ['text' => mb_substr($content, 0, 200), 'type' => $objType]);
        }

        return true;
    }

    private function handlePriceEscalation(int $wid, int $userId, int $courseId): ?array
    {
        $priceCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_interest_signals
             WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND signal_type = 'objection'
               AND JSON_UNQUOTE(JSON_EXTRACT(signal_data, '$.type')) = 'price'",
            [$wid, $userId, $courseId]
        );
        if ((int)($priceCount->cnt ?? 0) < 1) return null;

        try {
            return (new SalesCouponService())->generateCoupon($wid, $userId, $courseId);
        } catch (\Throwable $e) {
            error_log("SalesChatResponder Coupon: " . $e->getMessage());
            return null;
        }
    }

    private function detectIntentWithAi(int $wid, string $text, array $history, int $adminId): array
    {
        $lower = mb_strtolower($text);
        foreach (['nein danke', 'kein interesse', 'lass mal', 'brauch ich nicht', 'will ich nicht'] as $r) {
            if (str_contains($lower, $r)) return ['intent' => 'rejection'];
        }
        foreach (['ja', 'kaufen', 'will ich', 'mach ich', 'link bitte'] as $i) {
            if ($lower === $i || str_starts_with($lower, $i . ' ')) return ['intent' => 'interest'];
        }

        $chatSnippet = '';
        foreach (array_slice($history, -4) as $m) {
            $role = ((int)$m->sender_id === $adminId) ? 'Coach' : 'Member';
            $chatSnippet .= "{$role}: " . mb_substr($m->content, 0, 100) . "\n";
        }

        try {
            $r = $this->ai->chat('Intent-Analyst. NUR JSON.',
                [['role' => 'user', 'content' => "Chat:\n{$chatSnippet}\nNeu: \"{$text}\"\n\nJSON: {\"intent\":\"objection|interest|rejection|question|neutral\",\"objection_type\":\"price|time|trust|relevance|null\",\"summary\":\"1 Satz\"}"]],
                '', $wid, 0.2, 120);
            $parsed = json_decode(preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($r['content'] ?? '')), true);
            if ($parsed && !empty($parsed['intent'])) return $parsed;
        } catch (\Throwable $e) {}

        return ['intent' => str_contains($text, '?') ? 'question' : 'neutral'];
    }

    private function buildRichContext(int $wid, object $sales, int $memberId, int $adminId, array $history, string $intent, ?string $objType, ?array $couponData): string
    {
        $ctx = '';

        // v3.2: Bonus-Tools laden
        $tools = $this->db->query(
            "SELECT name, icon, tool_type FROM course_tools WHERE course_id = ? AND webapp_id = ? AND code_status = 'ready' AND active = 1",
            [(int)$sales->course_id, $wid]
        );
        if (!empty($tools)) {
            $toolList = array_map(fn($t) => ($t->icon ?: "\xF0\x9F\x9B\xA0") . ' ' . $t->name, $tools);
            $ctx .= "\nBONUS-TOOLS im Kurs: " . implode(', ', $toolList) . "\n"
                . "Erwaehne Tools als Mehrwert! Rechner/Tracker/Planer direkt im Browser, kostet nichts extra.\n";
        }

        if (in_array($intent, ['objection', 'question'])) {
            try {
                $rag = new RagService();
                $chunks = $rag->retrieve($wid, $sales->course_title . ' ' . ($objType ?? ''));
                if (!empty($chunks)) $ctx .= "\nKURS-WISSEN:\n" . $rag->buildContextBlock($chunks) . "\n";
            } catch (\Throwable $e) {}
        }

        $profile = $this->db->queryOne("SELECT intent, niche, experience_level, monthly_goal_eur, onboarding_answers FROM user_intent_profiles WHERE user_id = ?", [$memberId]);
        if ($profile) {
            $ctx .= "\nMEMBER: ";
            $parts = [];
            if ($profile->experience_level) $parts[] = $profile->experience_level;
            if ($profile->niche) $parts[] = "Nische: {$profile->niche}";
            if ($profile->monthly_goal_eur) $parts[] = "Ziel: {$profile->monthly_goal_eur} EUR/M";
            if ($profile->onboarding_answers) {
                $a = json_decode($profile->onboarding_answers, true);
                if (!empty($a['goal'])) $parts[] = $a['goal'];
            }
            $ctx .= implode(', ', $parts) . "\n";
        }

        $prevObj = $this->db->query(
            "SELECT signal_data FROM course_interest_signals WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND signal_type = 'objection' ORDER BY created_at DESC LIMIT 5",
            [$wid, $memberId, (int)$sales->course_id]
        );
        if (!empty($prevObj)) {
            $types = array_unique(array_filter(array_map(fn($o) => json_decode($o->signal_data, true)['type'] ?? null, $prevObj)));
            if (!empty($types)) $ctx .= "BEREITS BEHANDELT: " . implode(', ', $types) . " \xE2\x86\x92 Neuer Winkel!\n";
        }

        if ($couponData) {
            $ctx .= "\n\xF0\x9F\x8E\x81 GUTSCHEIN BEREIT:\n"
                . "Code: {$couponData['code']} | {$couponData['discount_percent']}% Rabatt\n"
                . "Neuer Preis: {$couponData['discounted_price']} EUR (statt {$couponData['original_price']} EUR)\n"
                . "Gueltig: {$couponData['expires_hours']}h\n"
                . (isset($couponData['checkout_url']) ? "Link: {$couponData['checkout_url']}\n" : '')
                . "Biete den Gutschein JETZT an mit Urgency!\n"
                . ($couponData['existing'] ?? false ? "Gutschein wurde schon frueher ausgestellt \xE2\x80\x94 erinnere daran!\n" : '');
        } elseif ($objType === 'price') {
            try { $ctx .= (new SalesCouponService())->buildCouponContext($wid, $memberId, (int)$sales->course_id); } catch (\Throwable $e) {}
            $cheaper = $this->db->query("SELECT title, price FROM courses WHERE webapp_id = ? AND status = 'published' AND id != ? AND price > 0 AND price < ? ORDER BY price ASC LIMIT 2", [$wid, (int)$sales->course_id, (float)$sales->price]);
            if (!empty($cheaper)) { $ctx .= "GUENSTIGER: "; foreach ($cheaper as $c) $ctx .= "\"{$c->title}\" ({$c->price} EUR) "; $ctx .= "\n"; }
            if ((int)($sales->free_preview_count ?? 0) > 0) $ctx .= "VORSCHAU: {$sales->free_preview_count} Videos gratis\n";

            // v3.2: Bei Preis-Einwand Tools als Bonus-Argument
            if (!empty($tools)) $ctx .= "BONUS-ARGUMENT: Erwaehne die kostenlosen Bonus-Tools als extra Wert!\n";
        }

        if ($intent === 'objection' && in_array($objType, ['trust', 'relevance', 'experience'])) {
            $done = $this->db->queryOne("SELECT COUNT(*) as cnt FROM course_progress WHERE course_id = ? AND completed = 1", [(int)$sales->course_id]);
            if ($done && (int)$done->cnt > 0) $ctx .= "ABGESCHLOSSEN: {$done->cnt} Members\n";
        }

        if (count($prevObj ?? []) >= 3) {
            $ctx .= "ESKALATION: 3+ Einwaende. Gutschein oder loslassen.\n";
        }

        return $ctx;
    }

    private function generateResponse(int $wid, object $sales, string $memberMsg, string $context, string $intent): ?string
    {
        $coach = $this->db->queryOne(
            "SELECT w.bubble_coach_name, u.first_name, cac.comment_style FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id LEFT JOIN community_ai_config cac ON cac.webapp_id = w.id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
        );
        $coachName = $coach->bubble_coach_name ?: $coach->first_name ?: 'Coach';
        $style = $coach->comment_style ?? 'empathisch, kompetent, locker';
        $priceStr = (float)($sales->price ?? 0) > 0 ? number_format((float)$sales->price, 0, ',', '.') . ' EUR' : 'kostenlos';

        $intentBlock = match ($intent) {
            'rejection' => "Respektvoll akzeptieren. Max 2 Saetze. KEIN Verkauf.",
            'objection' => "Einwand dynamisch behandeln. Wenn GUTSCHEIN BEREIT: Jetzt anbieten mit Urgency! Wenn nicht: Wert argumentieren, neuer Winkel.",
            'interest' => "Closer! Checkout-Link + ggf. Gutschein-Code klar nennen.",
            'question' => "Ehrlich beantworten mit Kurs-Wissen.",
            default => "Natuerlich reagieren.",
        };

        $sys = "Du bist '{$coachName}'. Stil: {$style}\n"
            . "Kurs: \"{$sales->course_title}\" ({$sales->video_count} Videos, {$priceStr})\n"
            . "Checkout: {$sales->checkout_url}\n\n"
            . "INTENT: {$intent} \xE2\x86\x92 {$intentBlock}\n{$context}\n"
            . "REGELN: Max 4 Saetze. WhatsApp-Stil. Personalisiert. Nie luegen. Max 1 Emoji. Kein Markdown.\n"
            . "Wenn Gutschein vorhanden: Code + reduzierten Preis + Ablaufzeit erwaehnen!\n"
            . "Wenn Bonus-Tools vorhanden: Natuerlich erwaehnen als Mehrwert (z.B. 'Plus ein interaktiver Rechner dabei!').";

        try {
            $result = $this->ai->chat($sys,
                [['role' => 'user', 'content' => "Member: \"{$memberMsg}\""]],
                '', $wid, 0.8, 200);
            $reply = trim($result['content'] ?? '');
            return mb_strlen($reply) >= 5 ? $reply : null;
        } catch (\Throwable $e) {
            error_log("SalesChatResponder: " . $e->getMessage());
            return null;
        }
    }
}
