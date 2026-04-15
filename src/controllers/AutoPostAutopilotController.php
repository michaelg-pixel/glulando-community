<?php
/**
 * AutoPost Autopilot Controller v1.2
 * v1.2: FIX getWebappId — respects active_webapp_id + $_GET['webapp_id'] (same as CommunityAutoPostController)
 * v1.1: Umlaut-Fix in Reason-Strings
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

    public function analyze(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Auth', 401); return; }
        $wid = $this->getWebappId($user);
        $result = self::decideForWebapp($wid);
        Response::success($result);
    }

    public function toggle(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Auth', 401); return; }
        $wid = $this->getWebappId($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $enabled = !empty($input['enabled']) ? 1 : 0;

        // Ensure row exists
        $this->db->execute("INSERT IGNORE INTO community_ai_config (webapp_id) VALUES (?)", [$wid]);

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

    public static function decideForWebapp(int $wid): array
    {
        $db = Database::getInstance();
        $signals = self::gatherSignals($db, $wid);
        $decision = self::pickCampaign($signals);

        $db->execute("INSERT IGNORE INTO community_ai_config (webapp_id) VALUES (?)", [$wid]);
        $db->execute(
            "UPDATE community_ai_config SET autopost_campaign_type = ?, autopost_autopilot_reason = ?, autopost_autopilot_updated_at = NOW() WHERE webapp_id = ?",
            [$decision['campaign'], json_encode($decision, JSON_UNESCAPED_UNICODE), $wid]
        );

        return $decision;
    }

    private static function gatherSignals(Database $db, int $wid): array
    {
        $s = [];

        $members = $db->queryOne("SELECT COUNT(*) as total FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'member'", [$wid]);
        $s['members_total'] = (int)($members->total ?? 0);

        $newMembers = $db->queryOne("SELECT COUNT(*) as c FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'member' AND u.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        $s['new_members_7d'] = (int)($newMembers->c ?? 0);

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

        $newCourse = $db->queryOne("SELECT COUNT(*) as c FROM courses WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        $newProduct = $db->queryOne("SELECT COUNT(*) as c FROM product_catalog WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        $s['new_courses_7d'] = (int)($newCourse->c ?? 0);
        $s['new_products_7d'] = (int)($newProduct->c ?? 0);

        $first = $db->queryOne("SELECT MIN(created_at) as d FROM posts WHERE webapp_id = ?", [$wid]);
        $s['community_age_days'] = $first && $first->d ? (int)((time() - strtotime($first->d)) / 86400) : 0;

        $cfg = $db->queryOne("SELECT autopost_campaign_type, autopost_autopilot_updated_at FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $s['current_campaign'] = $cfg->autopost_campaign_type ?? 'mixed';
        $s['last_switch'] = $cfg->autopost_autopilot_updated_at ?? null;

        return $s;
    }

    private static function pickCampaign(array $s): array
    {
        $reasons = [];
        $scores = [
            'mixed' => 50, 'engagement' => 40, 'onboarding' => 30,
            'launch' => 30, 'value_8020' => 35, 'storytelling' => 30, 'expert_series' => 35,
        ];

        $newRatio = $s['members_total'] > 0 ? $s['new_members_7d'] / $s['members_total'] : 0;
        if ($s['new_members_7d'] >= 3 || $newRatio > 0.2) {
            $scores['onboarding'] += 40;
            $reasons[] = $s['new_members_7d'] . ' neue Members diese Woche — neue Mitglieder abholen';
        }

        if ($s['eng_trend_pct'] < -15) {
            $scores['engagement'] += 45;
            $reasons[] = 'Engagement ' . $s['eng_trend_pct'] . '% vs. Vorwoche — Interaktion pushen';
        }

        if ($s['new_courses_7d'] > 0 || $s['new_products_7d'] > 0) {
            $scores['launch'] += 50;
            $items = [];
            if ($s['new_courses_7d'] > 0) $items[] = $s['new_courses_7d'] . ' neue(r) Kurs(e)';
            if ($s['new_products_7d'] > 0) $items[] = $s['new_products_7d'] . ' neue(s) Produkt(e)';
            $reasons[] = implode(' + ', $items) . ' erstellt — Launch-Modus';
        }

        if ($s['eng_trend_pct'] >= -5 && $s['eng_trend_pct'] <= 15 && $s['eng_avg_reactions_7d'] >= 2) {
            $scores['expert_series'] += 20;
            $scores['storytelling'] += 20;
            $reasons[] = 'Engagement stabil — Deep-Dive oder Storytelling';
        }

        if ($s['eng_trend_pct'] > 15) {
            $scores['value_8020'] += 30;
            $reasons[] = 'Engagement +' . $s['eng_trend_pct'] . '% — guter Zeitpunkt fuer Mehrwert+Verkauf';
        }

        if ($s['community_age_days'] > 30 && $s['members_total'] >= 10) {
            $scores['storytelling'] += 15;
        }

        if ($s['eng_avg_reactions_7d'] < 1 && $s['eng_avg_comments_7d'] < 0.5 && $s['eng_posts_7d'] > 2) {
            $scores['engagement'] += 30;
            $reasons[] = 'Sehr wenig Interaktion — Engagement-Boost noetig';
        }

        if ($s['last_switch'] && (time() - strtotime($s['last_switch'])) > 14 * 86400) {
            $current = $s['current_campaign'];
            if (isset($scores[$current])) {
                $scores[$current] -= 20;
                $reasons[] = 'Kampagne laeuft >2 Wochen — Abwechslung';
            }
        }

        arsort($scores);
        $winner = array_key_first($scores);
        if (empty($reasons)) $reasons[] = 'Standard-Mix — Community laeuft normal';

        $labels = [
            'mixed' => 'Gemischter Mix', 'engagement' => 'Engagement-Boost',
            'onboarding' => 'Willkommens-Kampagne', 'launch' => 'Launch-Kampagne',
            'value_8020' => 'Verkaufskampagne 80/20', 'storytelling' => 'Storytelling-Serie',
            'expert_series' => 'Expert-Serie',
        ];

        return [
            'campaign' => $winner, 'campaign_label' => $labels[$winner] ?? $winner,
            'reasons' => $reasons, 'signals' => $s, 'scores' => $scores,
        ];
    }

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

    /**
     * v1.2 FIX: Same logic as CommunityAutoPostController::webappId()
     * Checks: $_GET[webapp_id] -> $GLOBALS[webapp_id] -> users.active_webapp_id -> fallback
     */
    private function getWebappId(object $user): int
    {
        $uid = (int)$user->sub;
        $sa  = ($user->role ?? '') === 'superadmin';

        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if (!$override && !empty($GLOBALS['webapp_id'])) $override = (int)$GLOBALS['webapp_id'];
        if (!$override) {
            $row = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($row && $row->active_webapp_id) $override = (int)$row->active_webapp_id;
        }

        if ($override) {
            $w = $sa
                ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$override])
                : $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ? AND t.owner_user_id = ? AND w.status = 'active'", [$override, $uid]);
            if ($w) return (int)$w->id;
        }

        $w = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$uid]
        );
        if (!$w) { Response::error('WebApp nicht gefunden', 404); exit; }
        return (int)$w->id;
    }
}
