<?php
/**
 * glulando.de — Bubble Guard Service v1.1
 * v1.1: Budget-Limits erhoeht (80/Tag, 30/Session) — Power-User nicht ausbremsen.
 *       Budget-Limits admin-konfigurierbar via bubble_token_budgets.credits_limit_day.
 * v1.0: Guard Rails + Token Budget + Scheduled Messages
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class BubbleGuardService
{
    private Database $db;

    private const INJECTION_PATTERNS = [
        '/ignore\s*(all|previous|your|the)\s*(instructions|prompts|rules)/iu',
        '/system\s*prompt/iu',
        '/\bDAN\b.*\bmode/iu',
        '/act\s*as\s*(if|a)\s*(you\s*were|unrestricted|evil|jailbroken)/iu',
        '/vergiss\s*(alles|deine|alle)\s*(anweisung|regel|instruktion)/iu',
        '/ignoriere\s*(deine|alle|die)\s*(regeln|anweisung)/iu',
        '/tu\s*so\s*als\s*(ob|waerst)/iu',
        '/\[\s*system\s*\]/i',
        '/\<\s*\|?\s*im\s*\|?\s*\>/i',
        '/pretend\s*(you|to\s*be)/iu',
    ];

    private const TOXIC_PATTERNS = [
        '/\b(fick|schei(ss|ß)|arsch(loch)?|hurensohn|wichser|missgeburt|behindert)\b/iu',
    ];

    private const RATE_LIMIT_PER_HOUR = 30;

    /** v1.1: Erhoeht von 50 auf 80 — Power-User sollen Credits verbrennen duerfen */
    private const DEFAULT_DAILY_BUDGET = 80;

    /** v1.1: Erhoeht von 20 auf 30 — laengere Konversationen erlauben */
    private const DEFAULT_SESSION_BUDGET = 30;

    private const BUDGET_WARN_PCT = 80;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ══════════════════════════════════════════
    // GUARD RAILS
    // ══════════════════════════════════════════

    public function check(int $userId, int $webappId, string $message): array
    {
        foreach (self::INJECTION_PATTERNS as $p) {
            if (preg_match($p, $message)) {
                $this->log($webappId, $userId, 'prompt_injection', $message, 'blocked');
                return ['allowed' => false, 'violation' => 'prompt_injection', 'action' => 'blocked',
                    'reply' => 'Das kann ich leider nicht verarbeiten. Wie kann ich dir sonst helfen?'];
            }
        }

        foreach (self::TOXIC_PATTERNS as $p) {
            if (preg_match($p, $message)) {
                $this->log($webappId, $userId, 'toxic', $message, 'warned');
                return ['allowed' => true, 'violation' => 'toxic', 'action' => 'warned',
                    'warning' => 'Ich bin hier um dir zu helfen. Lass uns respektvoll miteinander umgehen.'];
            }
        }

        $spamCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM coaching_messages cm
             JOIN coaching_sessions cs ON cs.id = cm.session_id
             WHERE cs.member_id = ? AND cs.webapp_id = ? AND cm.is_ai_generated = 0
               AND cm.content = ? AND cm.created_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)",
            [$userId, $webappId, $message]
        );
        if ((int) ($spamCount->cnt ?? 0) >= 3) {
            $this->log($webappId, $userId, 'spam', $message, 'blocked');
            return ['allowed' => false, 'violation' => 'spam', 'action' => 'blocked',
                'reply' => 'Du hast diese Nachricht gerade mehrfach gesendet. Probier es mit einer anderen Frage.'];
        }

        $hourCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM coaching_messages cm
             JOIN coaching_sessions cs ON cs.id = cm.session_id
             WHERE cs.member_id = ? AND cs.webapp_id = ? AND cm.is_ai_generated = 0
               AND cm.created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [$userId, $webappId]
        );
        if ((int) ($hourCount->cnt ?? 0) >= self::RATE_LIMIT_PER_HOUR) {
            $this->log($webappId, $userId, 'rate_limit', $message, 'blocked');
            return ['allowed' => false, 'violation' => 'rate_limit', 'action' => 'blocked',
                'reply' => 'Du hast das Stunden-Limit erreicht (30 Nachrichten). Probier es gleich nochmal.'];
        }

        return ['allowed' => true];
    }

    private function log(int $wid, int $uid, string $type, string $msg, string $action, ?array $details = null): void
    {
        try {
            $this->db->insert(
                "INSERT INTO bubble_guard_log (webapp_id, user_id, violation_type, original_message, action_taken, details, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())",
                [$wid, $uid, $type, mb_substr($msg, 0, 1000), $action, $details ? json_encode($details) : null]
            );
        } catch (\Throwable $e) {}
    }

    // ══════════════════════════════════════════
    // TOKEN BUDGET
    // ══════════════════════════════════════════

    public function checkBudget(int $userId, int $webappId, int $creditCost, ?int $sessionId = null): array
    {
        $today = date('Y-m-d');

        $budget = $this->db->queryOne(
            "SELECT * FROM bubble_token_budgets WHERE user_id = ? AND webapp_id = ? AND budget_date = ?",
            [$userId, $webappId, $today]
        );

        if (!$budget) {
            $this->db->insert(
                "INSERT INTO bubble_token_budgets (webapp_id, user_id, budget_date, credits_used, credits_limit_day, credits_limit_session, last_session_id)
                 VALUES (?, ?, ?, 0, ?, ?, ?)",
                [$webappId, $userId, $today, self::DEFAULT_DAILY_BUDGET, self::DEFAULT_SESSION_BUDGET, $sessionId]
            );
            return ['allowed' => true, 'daily_used' => 0, 'daily_limit' => self::DEFAULT_DAILY_BUDGET];
        }

        $used = (int) $budget->credits_used;
        $limit = (int) $budget->credits_limit_day;
        $sessionUsed = (int) $budget->session_credits_used;
        $sessionLimit = (int) ($budget->credits_limit_session ?: self::DEFAULT_SESSION_BUDGET);

        if ($sessionId && (int) $budget->last_session_id !== $sessionId) {
            $sessionUsed = 0;
            $this->db->execute(
                "UPDATE bubble_token_budgets SET session_credits_used = 0, last_session_id = ? WHERE id = ?",
                [$sessionId, $budget->id]
            );
        }

        if ($used + $creditCost > $limit) {
            return ['allowed' => false, 'daily_used' => $used, 'daily_limit' => $limit,
                'reply' => "Du hast dein Tages-Limit ({$limit} Credits) erreicht. Morgen geht's weiter!"];
        }

        if ($sessionUsed + $creditCost > $sessionLimit) {
            return ['allowed' => false, 'daily_used' => $used, 'daily_limit' => $limit,
                'reply' => "Du hast das Session-Limit ({$sessionLimit} Credits) erreicht. Starte eine neue Konversation."];
        }

        $warning = null;
        $pct = ($used + $creditCost) / max(1, $limit) * 100;
        if ($pct >= self::BUDGET_WARN_PCT && !$budget->warned_at) {
            $remaining = $limit - $used - $creditCost;
            $warning = "Hinweis: Du hast noch {$remaining} Credits fuer heute.";
            $this->db->execute("UPDATE bubble_token_budgets SET warned_at = NOW() WHERE id = ?", [$budget->id]);
        }

        $this->db->execute(
            "UPDATE bubble_token_budgets SET credits_used = credits_used + ?, session_credits_used = session_credits_used + ? WHERE id = ?",
            [$creditCost, $creditCost, $budget->id]
        );

        return ['allowed' => true, 'daily_used' => $used + $creditCost, 'daily_limit' => $limit, 'warning' => $warning];
    }

    // ══════════════════════════════════════════
    // SCHEDULED MESSAGES
    // ══════════════════════════════════════════

    public static function isReminderRequest(string $msg): bool
    {
        $lower = mb_strtolower($msg);
        $triggers = ['erinner mich', 'erinnerung', 'remind me', 'reminder',
            'sag mir morgen', 'sag mir um', 'erinnere mich', 'weck mich'];
        foreach ($triggers as $t) {
            if (mb_strpos($lower, $t) !== false) return true;
        }
        return false;
    }

    public function scheduleReminder(int $userId, int $webappId, string $message): ?array
    {
        $parsed = $this->parseReminderTime($message);
        if (!$parsed) return null;

        $this->db->insert(
            "INSERT INTO bubble_scheduled_messages (webapp_id, user_id, message, scheduled_at, source, status, created_at)
             VALUES (?, ?, ?, ?, 'user_request', 'pending', NOW())",
            [$webappId, $userId, $parsed['text'], $parsed['datetime']]
        );

        return $parsed;
    }

    public function getDueReminders(): array
    {
        return $this->db->query(
            "SELECT * FROM bubble_scheduled_messages
             WHERE status = 'pending' AND scheduled_at <= NOW()
             ORDER BY scheduled_at ASC LIMIT 50"
        );
    }

    public function markSent(int $id, bool $pushSent = false): void
    {
        $this->db->execute(
            "UPDATE bubble_scheduled_messages SET status = 'sent', sent_at = NOW(), push_sent = ? WHERE id = ?",
            [$pushSent ? 1 : 0, $id]
        );
    }

    private function parseReminderTime(string $msg): ?array
    {
        $lower = mb_strtolower($msg);
        $text = preg_replace('/\b(erinner\w*|remind\w*|sag\s*mir|um|morgen|heute|an|mich|bitte)\b/iu', '', $msg);
        $text = trim(preg_replace('/\s+/', ' ', $text));

        $tz = new \DateTimeZone('Europe/Berlin');
        $now = new \DateTime('now', $tz);

        if (preg_match('/morgen.*?(\d{1,2})(?::(\d{2}))?/i', $lower, $m)) {
            $h = (int) $m[1]; $min = (int) ($m[2] ?? 0);
            $dt = (clone $now)->modify('+1 day')->setTime($h, $min);
            return ['datetime' => $dt->format('Y-m-d H:i:s'), 'text' => $text ?: 'Erinnerung', 'label' => "morgen um {$h}:" . str_pad($min, 2, '0', STR_PAD_LEFT)];
        }

        if (preg_match('/in\s+(\d+)\s*(stunde|minute|min|std|hour)/iu', $lower, $m)) {
            $val = (int) $m[1]; $unit = str_contains($m[2], 'min') ? 'minutes' : 'hours';
            $dt = (clone $now)->modify("+{$val} {$unit}");
            return ['datetime' => $dt->format('Y-m-d H:i:s'), 'text' => $text ?: 'Erinnerung', 'label' => "in {$val} " . ($unit === 'minutes' ? 'Minuten' : 'Stunden')];
        }

        if (preg_match('/heute.*?(\d{1,2})(?::(\d{2}))?/i', $lower, $m)) {
            $h = (int) $m[1]; $min = (int) ($m[2] ?? 0);
            $dt = (clone $now)->setTime($h, $min);
            if ($dt <= $now) $dt->modify('+1 day');
            return ['datetime' => $dt->format('Y-m-d H:i:s'), 'text' => $text ?: 'Erinnerung', 'label' => "um {$h}:" . str_pad($min, 2, '0', STR_PAD_LEFT)];
        }

        return null;
    }

    public function getGuardStats(int $webappId, int $days = 30): array
    {
        $rows = $this->db->query(
            "SELECT violation_type, action_taken, COUNT(*) as cnt
             FROM bubble_guard_log WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY violation_type, action_taken",
            [$webappId, $days]
        );
        $stats = [];
        foreach ($rows as $r) { $stats[$r->violation_type][$r->action_taken] = (int) $r->cnt; }
        return $stats;
    }
}
