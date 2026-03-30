<?php
/**
 * AutoPost Autopilot Controller v1.1
 * KI analysiert Community-Daten und waehlt selbstaendig den besten Kampagnen-Modus.
 * v1.1: Umlaut-Fix in Reason-Strings (laeuft→läuft, noetig→nötig)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AutoPostAutopilotController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Analyze community and decide best campaign mode.
     * Called via API or weekly cron.
     */
    public function analyze(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Auth', 401); return; }
        $wid = $this->getWebappId($user);
        $result = self::decideForWebapp($wid);
        Response::success($result);
    }

    /**
     * Toggle autopilot on/off
     */
    public function toggle(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Auth', 401); return; }
        $wid = $this->getWebappId($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $enabled = !empty($input['enabled']) ? 1 : 0;

        $this->db->execute(
            "UPDATE community_ai_config SET autopost_autopilot = ?, updated_at = NOW() WHERE webapp_id = ?",
            [$enabled, $wid]
        );

        $result = ['autopilot' => (bool)$enabled];
        if ($enabled) {
            $decision = self::decideForWebapp($wid);
            $result = array_merge($result, $decision);
        }

        Response::success($result);
    }

    /**
     * Core decision engine — can be called from cron or API.
     */
    public static function decideForWebapp(int $wid): array
    {
        $db = Database::getInstance();

        // Gather signals
        $signals = self::gatherSignals($db, $wid);

        // Decision logic
        $decision = self::pickCampaign($signals);

        // Persist
        $db->execute(
            "UPDATE community_ai_config SET autopost_campaign_type = ?, autopost_autopilot_reason = ?, autopost_autopilot_updated_at = NOW() WHERE webapp_id = ?",
            [$decision['campaign'], json_encode($decision, JSON_UNESCAPED_UNICODE), $wid]
        );

        return $decision;
    }

    /**
     * Gather all signals needed for the decision.
     */
    private static function gatherSignals(Database $db, int $wid): array
    {
        $s = [];

        // Member stats
        $members = $db->queryOne("SELECT COUNT(*) as total FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'member'", [$wid]);
        $s['members_total'] = (int)($members->total ?? 0);

        $newMembers = $db->queryOne("SELECT COUNT(*) as c FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'member' AND u.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        $s['new_members_7d'] = (int)($newMembers->c ?? 0);

        // Engagement: last 7 days vs previous 7 days
        $eng7 = $db->queryOne("SELECT COALESCE(AVG(likes_count),0) as avg_r, COALESCE(AVG(comments_count),0) as avg_c, COUNT(*) as cnt FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        $eng14 = $db->queryOne("SELECT COALESCE(AVG(likes_count),0) as avg_r, COALESCE(AVG(comments_count),0) as avg_c, COUNT(*) as cnt FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY) AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);

        $s['eng_avg_reactions_7d'] = round((float)($eng7->avg_r ?? 0), 1);
        $s['eng_avg_comments_7d'] = round((float)($eng7->avg_c ?? 0), 1);
        $s['eng_posts_7d'] = (int)($eng7->cnt ?? 0);
        $s['eng_avg_reactions_prev'] = round((float)($eng14->avg_r ?? 0), 1);
        $s['eng_avg_comments_prev'] = round((float)($eng14->avg_c ?? 0), 1);

        $score7 = $s['eng_avg_reactions_7d'] * 2 + $s['eng_avg_comments_7d'] * 3;
        $scorePrev = $s['eng_avg_reactions_prev'] * 2 + $s['eng_avg_comments_prev'] * 3;
        $s['eng_trend_pct'] = $scorePrev > 0 ? round(($score7 - $scorePrev) / $scorePrev * 100) : 0;

        // New content created recently?
        $newCourse = $db->queryOne("SELECT COUNT(*) as c FROM courses WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        $newProduct = $db->queryOne("SELECT COUNT(*) as c FROM product_catalog WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        $s['new_courses_7d'] = (int)($newCourse->c ?? 0);
        $s['new_products_7d'] = (int)($newProduct->c ?? 0);

        // Community age
        $first = $db->queryOne("SELECT MIN(created_at) as d FROM posts WHERE webapp_id = ?", [$wid]);
        $s['community_age_days'] = $first && $first->d ? (int)((time() - strtotime($first->d)) / 86400) : 0;

        // Current campaign
        $cfg = $db->queryOne("SELECT autopost_campaign_type, autopost_autopilot_updated_at FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $s['current_campaign'] = $cfg->autopost_campaign_type ?? 'mixed';
        $s['last_switch'] = $cfg->autopost_autopilot_updated_at ?? null;

        return $s;
    }

    /**
     * Pick the best campaign based on signals.
     */
    private static function pickCampaign(array $s): array
    {
        $reasons = [];
        $scores = [
            'mixed' => 50,
            'engagement' => 40,
            'onboarding' => 30,
            'launch' => 30,
            'value_8020' => 35,
            'storytelling' => 30,
            'expert_series' => 35,
        ];

        // Signal 1: Many new members → onboarding
        $newRatio = $s['members_total'] > 0 ? $s['new_members_7d'] / $s['members_total'] : 0;
        if ($s['new_members_7d'] >= 3 || $newRatio > 0.2) {
            $scores['onboarding'] += 40;
            $reasons[] = $s['new_members_7d'] . ' neue Members diese Woche — neue Mitglieder abholen';
        }

        // Signal 2: Engagement dropping → engagement boost
        if ($s['eng_trend_pct'] < -15) {
            $scores['engagement'] += 45;
            $reasons[] = 'Engagement ' . $s['eng_trend_pct'] . '% vs. Vorwoche — Interaktion pushen';
        }

        // Signal 3: New course/product → launch
        if ($s['new_courses_7d'] > 0 || $s['new_products_7d'] > 0) {
            $scores['launch'] += 50;
            $items = [];
            if ($s['new_courses_7d'] > 0) $items[] = $s['new_courses_7d'] . ' neue(r) Kurs(e)';
            if ($s['new_products_7d'] > 0) $items[] = $s['new_products_7d'] . ' neue(s) Produkt(e)';
            $reasons[] = implode(' + ', $items) . ' erstellt — Launch-Modus';
        }

        // Signal 4: Engagement stable & good → expert or storytelling
        if ($s['eng_trend_pct'] >= -5 && $s['eng_trend_pct'] <= 15 && $s['eng_avg_reactions_7d'] >= 2) {
            $scores['expert_series'] += 20;
            $scores['storytelling'] += 20;
            $reasons[] = 'Engagement stabil — Deep-Dive oder Storytelling';
        }

        // Signal 5: Engagement rising → value/sales
        if ($s['eng_trend_pct'] > 15) {
            $scores['value_8020'] += 30;
            $reasons[] = 'Engagement +' . $s['eng_trend_pct'] . '% — guter Zeitpunkt für Mehrwert+Verkauf';
        }

        // Signal 6: Mature community → storytelling
        if ($s['community_age_days'] > 30 && $s['members_total'] >= 10) {
            $scores['storytelling'] += 15;
        }

        // Signal 7: Very low engagement overall → engagement
        if ($s['eng_avg_reactions_7d'] < 1 && $s['eng_avg_comments_7d'] < 0.5 && $s['eng_posts_7d'] > 2) {
            $scores['engagement'] += 30;
            $reasons[] = 'Sehr wenig Interaktion — Engagement-Boost nötig';
        }

        // Avoid repeating same campaign for >2 weeks
        if ($s['last_switch'] && (time() - strtotime($s['last_switch'])) > 14 * 86400) {
            $current = $s['current_campaign'];
            if (isset($scores[$current])) {
                $scores[$current] -= 20;
                $reasons[] = 'Kampagne läuft >2 Wochen — Abwechslung';
            }
        }

        // Pick winner
        arsort($scores);
        $winner = array_key_first($scores);

        if (empty($reasons)) {
            $reasons[] = 'Standard-Mix — Community läuft normal';
        }

        $labels = [
            'mixed' => 'Gemischter Mix',
            'engagement' => 'Engagement-Boost',
            'onboarding' => 'Willkommens-Kampagne',
            'launch' => 'Launch-Kampagne',
            'value_8020' => 'Verkaufskampagne 80/20',
            'storytelling' => 'Storytelling-Serie',
            'expert_series' => 'Expert-Serie',
        ];

        return [
            'campaign' => $winner,
            'campaign_label' => $labels[$winner] ?? $winner,
            'reasons' => $reasons,
            'signals' => $s,
            'scores' => $scores,
        ];
    }

    /**
     * Cron: run autopilot for all enabled communities (weekly).
     */
    public static function cronWeekly(): int
    {
        $db = Database::getInstance();
        $configs = $db->query(
            "SELECT webapp_id FROM community_ai_config WHERE autopost_autopilot = 1 AND autopost_enabled = 1"
        );
        $count = 0;
        foreach ($configs as $cfg) {
            try {
                self::decideForWebapp((int)$cfg->webapp_id);
                $count++;
            } catch (\Throwable $e) {
                error_log("[Autopilot] Error wid={$cfg->webapp_id}: " . $e->getMessage());
            }
        }
        return $count;
    }

    private function getWebappId(object $user): int
    {
        $w = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('WebApp nicht gefunden', 404); exit; }
        return (int)$w->id;
    }
}
