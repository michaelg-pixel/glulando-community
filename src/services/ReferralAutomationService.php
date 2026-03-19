<?php
/**
 * glulando.de — ReferralAutomationService v1
 * KI-gesteuerte Referral-Empfehlungen via Push + Chat-Injection.
 *
 * Flow: BehavioralEngine findet eligible Member → Push → /chat
 *       Gleichzeitig wird eine proaktive Chat-Nachricht injiziert,
 *       damit der KI-Agent sofort das Referral-Programm erklärt.
 *
 * Trigger:
 *   - referral_milestone:     Kurs abgeschlossen oder Login-Streak
 *   - referral_social_active: Aktive Community-Poster
 *   - referral_happy_user:    Langzeit-Nutzer mit regelmäßiger Aktivität
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ReferralAutomationService
{
    private Database $db;
    private PushService $push;

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->push = new PushService();
    }

    /**
     * Wird vom BehavioralEngineService aufgerufen.
     * Gibt eligible User-Liste zurück basierend auf trigger_type.
     */
    public function findEligible(int $wid, string $triggerType, array $cfg): array
    {
        // Nur wenn Referral-Programm aktiv
        $rs = $this->db->query(
            "SELECT enabled FROM referral_settings WHERE webapp_id = ?", [$wid]
        );
        if (empty($rs) || !$rs[0]->enabled) return [];

        return match ($triggerType) {
            'referral_milestone'    => $this->qMilestone($wid, $cfg),
            'referral_social_active'=> $this->qSocialActive($wid, $cfg),
            'referral_happy_user'   => $this->qHappyUser($wid, $cfg),
            default => [],
        };
    }

    /**
     * Combo-Send: Push-Nachricht + Chat-Injection.
     * Push leitet zu /chat, dort wartet schon die KI-Nachricht.
     */
    public function sendReferralNudge(int $userId, int $wid, string $title, string $body, object $user): bool
    {
        $name = $user->first_name ?: $user->name ?: 'du';

        // 1) Chat-Nachricht injizieren (KI-Agent erklärt Referral)
        $chatMsg = $this->buildChatMessage($userId, $wid, $name);
        $this->db->insert(
            "INSERT INTO chat_messages (webapp_id, user_id, agent_key, role, content, model, created_at)
             VALUES (?, ?, 'coach', 'assistant', ?, 'referral-automation', NOW())",
            [$wid, $userId, $chatMsg]
        );

        // 2) Push-Nachricht mit Link zu /chat + Action-Buttons
        $payload = [
            'title'   => str_replace('{name}', $name, $title),
            'body'    => str_replace('{name}', $name, $body),
            'url'     => '/chat',
            'icon'    => '/assets/img/icon-192.png',
            'tag'     => 'referral-nudge',
            'actions' => [
                ['action' => 'open_chat', 'title' => 'Mehr erfahren'],
                ['action' => 'later',     'title' => 'Später'],
            ],
            'actionUrls' => [
                'open_chat' => '/chat',
                'later'     => '/dashboard',
            ],
        ];

        $result = $this->push->sendToUser($userId, $wid, $payload);
        return ($result['sent'] ?? 0) > 0;
    }

    /**
     * Prüft ob Member bereits am Referral-Programm teilnimmt.
     */
    public function isParticipating(int $userId, int $wid): bool
    {
        $r = $this->db->query(
            "SELECT id FROM affiliates WHERE user_id = ? AND webapp_id = ? AND status = 'active'",
            [$userId, $wid]
        );
        return !empty($r);
    }

    /**
     * Holt Referral-Info für den KI-Agent System-Prompt.
     */
    public function getReferralContext(int $userId, int $wid): ?array
    {
        $settings = $this->db->query(
            "SELECT * FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$wid]
        );
        if (empty($settings)) return null;

        $s = $settings[0];
        $aff = $this->db->query(
            "SELECT promo_code, total_clicks, total_sales, credits_earned
             FROM affiliates WHERE user_id = ? AND webapp_id = ?", [$userId, $wid]
        );
        $webapp = $this->db->query("SELECT subdomain FROM webapps WHERE id = ?", [$wid]);
        $sub = $webapp[0]->subdomain ?? 'app';

        return [
            'enabled'          => true,
            'reward_credits'   => (int)$s->reward_credits,
            'reward_xp'        => (int)$s->reward_xp,
            'is_participating' => !empty($aff),
            'promo_code'       => $aff[0]->promo_code ?? null,
            'referral_link'    => !empty($aff) ? "https://{$sub}.glulando.de/ref/{$aff[0]->promo_code}" : null,
            'stats'            => !empty($aff) ? [
                'clicks'  => (int)$aff[0]->total_clicks,
                'sales'   => (int)$aff[0]->total_sales,
                'earned'  => (int)$aff[0]->credits_earned,
            ] : null,
        ];
    }

    // ════════════════════════════════════════════════
    // TRIGGER QUERIES
    // ════════════════════════════════════════════════

    /** Kurs abgeschlossen oder 7+ Tage Streak */
    private function qMilestone(int $w, array $c): array
    {
        $minCourses = (int)($c['min_courses_completed'] ?? 1);
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email
             FROM users u
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
               AND u.role = 'member' AND u.status = 'active'
               AND NOT EXISTS (SELECT 1 FROM affiliates a WHERE a.user_id = u.id AND a.webapp_id = ?)
               AND (
                 (SELECT COUNT(DISTINCT course_id) FROM course_progress
                  WHERE user_id = u.id AND completed = 1) >= ?
                 OR
                 (SELECT COUNT(DISTINCT DATE(FROM_UNIXTIME(last_activity)))
                  FROM sessions WHERE user_id = u.id
                  AND FROM_UNIXTIME(last_activity) > DATE_SUB(NOW(), INTERVAL 7 DAY)) >= 7
               )", [$w, $w, $minCourses]
        );
    }

    /** Aktive Community-Poster */
    private function qSocialActive(int $w, array $c): array
    {
        $minPosts = (int)($c['min_posts'] ?? 3);
        $days     = (int)($c['days'] ?? 14);
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email,
                    COUNT(p.id) as post_count
             FROM users u
             JOIN posts p ON p.user_id = u.id AND p.webapp_id = ?
             WHERE u.role = 'member' AND u.status = 'active'
               AND p.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
               AND NOT EXISTS (SELECT 1 FROM affiliates a WHERE a.user_id = u.id AND a.webapp_id = ?)
             GROUP BY u.id, u.name, u.first_name, u.email
             HAVING post_count >= ?", [$w, $days, $w, $minPosts]
        );
    }

    /** Langzeit-Nutzer mit regelmäßiger Aktivität */
    private function qHappyUser(int $w, array $c): array
    {
        $minDays     = (int)($c['min_days'] ?? 14);
        $minSessions = (int)($c['min_sessions'] ?? 7);
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email
             FROM users u
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
               AND u.role = 'member' AND u.status = 'active'
               AND u.created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
               AND NOT EXISTS (SELECT 1 FROM affiliates a WHERE a.user_id = u.id AND a.webapp_id = ?)
               AND (SELECT COUNT(DISTINCT DATE(FROM_UNIXTIME(last_activity)))
                    FROM sessions WHERE user_id = u.id) >= ?", [$w, $minDays, $w, $minSessions]
        );
    }

    // ════════════════════════════════════════════════
    // CHAT MESSAGE BUILDER
    // ════════════════════════════════════════════════

    private function buildChatMessage(int $userId, int $wid, string $name): string
    {
        $settings = $this->db->query(
            "SELECT reward_credits, reward_xp FROM referral_settings WHERE webapp_id = ?", [$wid]
        );
        $credits = $settings[0]->reward_credits ?? 10;
        $xp      = $settings[0]->reward_xp ?? 50;

        return "Hey {$name}! 🎉\n\n"
            . "Mir ist aufgefallen, dass du hier richtig gut vorankommst — das freut mich!\n\n"
            . "Wusstest du, dass es ein **Empfehlungsprogramm** gibt? So funktioniert's:\n\n"
            . "✅ Du teilst deinen persönlichen Link mit Freunden oder Kollegen\n"
            . "✅ Für jede erfolgreiche Empfehlung bekommst du **{$credits} Credits** + **{$xp} XP**\n"
            . "✅ Deinen Link findest du unter **Empfehlungen** im Menü\n\n"
            . "Möchtest du, dass ich dir deinen persönlichen Empfehlungslink zeige? "
            . "Oder hast du Fragen dazu, wie das genau funktioniert?";
    }
}
