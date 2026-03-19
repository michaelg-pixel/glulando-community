<?php
/**
 * glulando.de — ReferralAutomationService v2
 * v2: Auto-Affiliate-Erstellung + Link direkt im Chat anzeigen
 * v1: Basis Push+Chat Combo
 *
 * Flow: BehavioralEngine findet eligible Member → Push → /chat
 *       Service erstellt automatisch Affiliate-Eintrag (falls noetig)
 *       Chat-Injection zeigt den persoenlichen Link direkt an.
 *       KI-Agent kennt den Link und kann Follow-Up-Fragen beantworten.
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

    public function findEligible(int $wid, string $triggerType, array $cfg): array
    {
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
     * Combo-Send: Push → /chat + Chat-Injection MIT Link.
     * Erstellt automatisch den Affiliate-Eintrag falls noetig.
     */
    public function sendReferralNudge(int $userId, int $wid, string $title, string $body, object $user): bool
    {
        $name = $user->first_name ?: $user->name ?: 'du';

        // Auto-Affiliate erstellen + Link generieren
        $linkData = $this->ensureAffiliateAndGetLink($userId, $wid);
        if (!$linkData) return false;

        // Chat-Nachricht MIT direktem Link injizieren
        $chatMsg = $this->buildChatMessage($userId, $wid, $name, $linkData);
        $this->db->insert(
            "INSERT INTO chat_messages (webapp_id, user_id, agent_key, role, content, model, created_at)
             VALUES (?, ?, 'coach', 'assistant', ?, 'referral-automation', NOW())",
            [$wid, $userId, $chatMsg]
        );

        // Push → /chat
        $payload = [
            'title'   => str_replace('{name}', $name, $title),
            'body'    => str_replace('{name}', $name, $body),
            'url'     => '/chat',
            'icon'    => '/assets/img/icon-192.png',
            'tag'     => 'referral-nudge',
            'actions' => [
                ['action' => 'open_chat', 'title' => 'Mehr erfahren'],
                ['action' => 'later',     'title' => 'Spaeter'],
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
     * Erstellt Affiliate-Eintrag falls noetig, gibt Link-Daten zurueck.
     */
    public function ensureAffiliateAndGetLink(int $userId, int $wid): ?array
    {
        $webapp = $this->db->query("SELECT subdomain FROM webapps WHERE id = ?", [$wid]);
        $sub = $webapp[0]->subdomain ?? 'app';

        // Bereits vorhanden?
        $existing = $this->db->query(
            "SELECT promo_code FROM affiliates WHERE user_id = ? AND webapp_id = ?",
            [$userId, $wid]
        );
        if (!empty($existing)) {
            $code = $existing[0]->promo_code;
            return ['code' => $code, 'link' => "https://{$sub}.glulando.de/ref/{$code}"];
        }

        // Neuen Promo-Code generieren
        $user = $this->db->query("SELECT first_name, last_name FROM users WHERE id = ?", [$userId]);
        $base = strtolower(preg_replace('/[^a-z0-9]/', '', ($user[0]->first_name ?? '') . ($user[0]->last_name ?? '')));
        $code = ($base ?: 'ref') . rand(100, 999);

        for ($i = 0; $i < 10; $i++) {
            $ex = $this->db->query("SELECT id FROM affiliates WHERE promo_code = ?", [$code]);
            if (empty($ex)) break;
            $code = ($base ?: 'ref') . rand(1000, 9999);
        }

        $this->db->insert(
            "INSERT INTO affiliates (user_id, webapp_id, promo_code, status) VALUES (?, ?, ?, 'active')",
            [$userId, $wid, $code]
        );

        return ['code' => $code, 'link' => "https://{$sub}.glulando.de/ref/{$code}"];
    }

    public function isParticipating(int $userId, int $wid): bool
    {
        $r = $this->db->query(
            "SELECT id FROM affiliates WHERE user_id = ? AND webapp_id = ? AND status = 'active'",
            [$userId, $wid]
        );
        return !empty($r);
    }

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
    // CHAT MESSAGE BUILDER — MIT DIREKTEM LINK
    // ════════════════════════════════════════════════

    private function buildChatMessage(int $userId, int $wid, string $name, array $linkData): string
    {
        $settings = $this->db->query(
            "SELECT reward_credits, reward_xp FROM referral_settings WHERE webapp_id = ?", [$wid]
        );
        $credits = $settings[0]->reward_credits ?? 10;
        $xp      = $settings[0]->reward_xp ?? 50;
        $link    = $linkData['link'];

        return "Hey {$name}! 🎉\n\n"
            . "Mir ist aufgefallen, dass du hier richtig gut vorankommst — das freut mich!\n\n"
            . "Ich hab direkt deinen persoenlichen Empfehlungslink fuer dich erstellt:\n\n"
            . "**Dein Link:** {$link}\n\n"
            . "So funktioniert's:\n"
            . "- Teile den Link per WhatsApp, Social Media oder E-Mail\n"
            . "- Fuer jede Person die sich anmeldet bekommst du **{$credits} Credits** + **{$xp} XP**\n"
            . "- Du kannst deine Stats jederzeit unter **Empfehlungen** im Menue sehen\n\n"
            . "Der Link ist ab sofort aktiv — du kannst ihn direkt kopieren und teilen! "
            . "Hast du Fragen dazu?";
    }
}
