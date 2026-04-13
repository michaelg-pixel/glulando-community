<?php
/**
 * glulando.de — Community AutoPost Controller v5.6
 * v5.6: Reconstructed after file truncation — getConfig + saveConfig restored
 * v5.5: Removed credit checks — flat subscription model
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CommunityAutoPostController
{
    private Database $db;
    private static array $CAMPAIGNS = [
        'mixed'        => 'Abwechslungsreicher Mix: Tips, Fragen, Motivation, Erfahrungen. Jeder Post anders.',
        'value_8020'   => 'VERKAUFSKAMPAGNE 80/20: 80% reiner Mehrwert und nur 20% sanfte Produkt-Empfehlungen.',
        'launch'       => 'LAUNCH-KAMPAGNE: Teaser, Problem, Loesung, Reveal, Social Proof, Last-Call.',
        'storytelling'  => 'STORYTELLING-SERIE: Persoenliche Geschichten, Transformationen, Behind-the-Scenes.',
        'challenge'    => 'CHALLENGE-KAMPAGNE: Tages- oder Wochen-Challenges mit der Community.',
        'education'    => 'WISSENS-SERIE: Lehrreiche Posts in aufbauender Reihenfolge.',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getConfig(array $params = []): void
    {
        $wid = $this->webappId();
        $cfg = $this->db->queryOne(
            "SELECT autopost_enabled, autopost_mode, autopost_frequency, autopost_days,
                    autopost_time, autopost_time_end, autopost_tone, autopost_topics,
                    autopost_campaign_type, autopost_autopilot, autopost_autopilot_reason,
                    autopost_use_courses, autopost_use_products, autopost_allow_polls,
                    autopost_allow_challenges, autopost_challenge_credits,
                    autopost_challenge_budget_weekly, autopost_challenge_max_participants,
                    autopost_comment_enabled, autopost_comment_count,
                    autopost_comment_delay_min, autopost_comment_delay_max,
                    autopost_comment_style, autopost_last_run
             FROM community_ai_config WHERE webapp_id = ?", [$wid]
        );

        $data = $cfg ? (array)$cfg : [
            'autopost_enabled' => 0,
            'autopost_mode' => 'both',
            'autopost_frequency' => 3,
            'autopost_days' => '1,3,5',
            'autopost_time' => '09:00',
            'autopost_time_end' => '20:00',
            'autopost_tone' => '',
            'autopost_topics' => '',
            'autopost_campaign_type' => 'mixed',
            'autopost_autopilot' => 0,
            'autopost_comment_enabled' => 1,
            'autopost_comment_count' => 2,
            'autopost_comment_delay_min' => 5,
            'autopost_comment_delay_max' => 30,
            'autopost_comment_style' => 'mixed',
        ];
        $data['campaigns'] = array_keys(self::$CAMPAIGNS);
        Response::success(['config' => $data]);
    }

    public function saveConfig(array $params = []): void
    {
        $wid = $this->webappId();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $fields = [
            'autopost_enabled' => 'int',
            'autopost_mode' => 'string',
            'autopost_frequency' => 'int',
            'autopost_days' => 'string',
            'autopost_time' => 'string',
            'autopost_time_end' => 'string',
            'autopost_tone' => 'string',
            'autopost_topics' => 'string',
            'autopost_campaign_type' => 'string',
            'autopost_autopilot' => 'int',
            'autopost_use_courses' => 'int',
            'autopost_use_products' => 'int',
            'autopost_allow_polls' => 'int',
            'autopost_allow_challenges' => 'int',
            'autopost_comment_enabled' => 'int',
            'autopost_comment_count' => 'int',
            'autopost_comment_delay_min' => 'int',
            'autopost_comment_delay_max' => 'int',
            'autopost_comment_style' => 'string',
        ];

        $sets = [];
        $vals = [];
        foreach ($fields as $f => $type) {
            if (!array_key_exists($f, $input)) continue;
            $sets[] = "$f = ?";
            $vals[] = $type === 'int' ? (int)$input[$f] : trim((string)$input[$f]);
        }

        if (empty($sets)) {
            Response::error('Keine Felder.', 422);
            return;
        }

        $vals[] = $wid;
        $this->db->execute(
            "UPDATE community_ai_config SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE webapp_id = ?",
            $vals
        );

        Response::success(null, 'Gespeichert.');
    }

    private function webappId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        $uid = (int)$u->sub;
        $sa = ($u->role ?? '') === 'superadmin';

        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if (!$override && !empty($GLOBALS['webapp_id'])) $override = (int)$GLOBALS['webapp_id'];
        if (!$override) {
            $row = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($row && $row->active_webapp_id) $override = (int)$row->active_webapp_id;
        }

        if ($override) {
            if ($sa) {
                $w = $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$override]);
            } else {
                $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ? AND t.owner_user_id = ? AND w.status = 'active'", [$override, $uid]);
            }
            if ($w) return (int)$w->id;
        }

        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}
