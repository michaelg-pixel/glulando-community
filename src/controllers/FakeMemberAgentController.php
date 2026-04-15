<?php
/**
 * glulando.de — FakeMemberAgentController v2.0
 * v2.0: Custom specialties — any community topic supported (fitness, trading, etc.)
 * v1.1: + trigger_keywords support (JSON column)
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class FakeMemberAgentController
{
    private Database $db;
    private const VALID_ROLES = ['support_agent','community_member','hybrid'];

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /api/fake-members/agents */
    public function index(): void
    {
        $wid = $this->wid();
        $agents = $this->db->query(
            "SELECT id, display_name, avatar_url, persona_type, specialty, expertise_prompt,
                    trigger_keywords, can_analyze, can_strategize, peer_review_enabled,
                    agent_role, max_response_chars, bio, writing_style, interests,
                    country, activity_level, is_active
             FROM fake_community_members
             WHERE webapp_id = ? ORDER BY (specialty IS NOT NULL) DESC, specialty ASC, display_name ASC",
            [$wid]
        );

        foreach ($agents as &$a) {
            $a->trigger_keywords = $a->trigger_keywords ? json_decode($a->trigger_keywords, true) : [];
        }

        $stats = $this->db->query(
            "SELECT fake_member_id, activity_type, COUNT(*) as cnt
             FROM fake_member_activities
             WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY fake_member_id, activity_type",
            [$wid]
        );
        $statMap = [];
        foreach ($stats as $s) {
            $fid = (int)$s->fake_member_id;
            if (!isset($statMap[$fid])) $statMap[$fid] = [];
            $statMap[$fid][$s->activity_type] = (int)$s->cnt;
        }

        // Get community name for AI suggestions
        $webapp = $this->db->queryOne("SELECT name, description FROM webapps WHERE id = ?", [$wid]);

        Response::success([
            'agents' => $agents ?: [],
            'activity_stats' => $statMap,
            'roles' => self::VALID_ROLES,
            'community_name' => $webapp->name ?? '',
            'community_description' => $webapp->description ?? '',
        ]);
    }

    /** PUT /api/fake-members/agents/{id} */
    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        $m = $this->db->queryOne("SELECT id FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$m) { Response::error('Agent nicht gefunden.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $sets = [];
        $vals = [];

        if (isset($input['specialty'])) {
            $spec = $input['specialty'] ? trim(mb_substr($input['specialty'], 0, 50)) : null;
            $sets[] = 'specialty = ?';
            $vals[] = $spec;
        }

        if (array_key_exists('expertise_prompt', $input)) {
            $sets[] = 'expertise_prompt = ?';
            $vals[] = trim(mb_substr($input['expertise_prompt'] ?? '', 0, 2000)) ?: null;
        }

        if (array_key_exists('trigger_keywords', $input)) {
            $kw = $input['trigger_keywords'];
            if (is_array($kw)) {
                $kw = array_values(array_filter(array_map('trim', $kw)));
                $sets[] = 'trigger_keywords = ?';
                $vals[] = !empty($kw) ? json_encode($kw, JSON_UNESCAPED_UNICODE) : null;
            }
        }

        if (isset($input['agent_role'])) {
            if (!in_array($input['agent_role'], self::VALID_ROLES)) {
                Response::error('Ung\u00fcltige Rolle.', 422); return;
            }
            $sets[] = 'agent_role = ?';
            $vals[] = $input['agent_role'];
        }

        if (isset($input['can_analyze'])) { $sets[] = 'can_analyze = ?'; $vals[] = (int)(bool)$input['can_analyze']; }
        if (isset($input['can_strategize'])) { $sets[] = 'can_strategize = ?'; $vals[] = (int)(bool)$input['can_strategize']; }
        if (isset($input['peer_review_enabled'])) { $sets[] = 'peer_review_enabled = ?'; $vals[] = (int)(bool)$input['peer_review_enabled']; }
        if (isset($input['max_response_chars'])) { $sets[] = 'max_response_chars = ?'; $vals[] = min(1500, max(100, (int)$input['max_response_chars'])); }
        if (array_key_exists('bio', $input)) { $sets[] = 'bio = ?'; $vals[] = trim(mb_substr($input['bio'] ?? '', 0, 500)); }
        if (array_key_exists('writing_style', $input)) { $sets[] = 'writing_style = ?'; $vals[] = trim(mb_substr($input['writing_style'] ?? '', 0, 500)); }

        if (empty($sets)) { Response::error('Keine \u00c4nderungen.', 422); return; }

        $vals[] = $id;
        $this->db->execute("UPDATE fake_community_members SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
        Response::success(null, 'Agent aktualisiert.');
    }

    /** POST /api/fake-members/agents/{id}/promote — any custom specialty allowed */
    public function promote(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        $m = $this->db->queryOne("SELECT id FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$m) { Response::error('Nicht gefunden.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $spec = isset($input['specialty']) ? trim(mb_substr($input['specialty'], 0, 50)) : null;
        if (!$spec) { Response::error('Fachgebiet erforderlich.', 422); return; }

        $sets = ['specialty = ?', "agent_role = 'support_agent'", 'can_analyze = 1', 'can_strategize = 1', 'peer_review_enabled = 1'];
        $vals = [$spec];

        // Optional: bio + trigger_keywords + expertise_prompt on promote
        if (!empty($input['bio'])) {
            $sets[] = 'bio = ?';
            $vals[] = trim(mb_substr($input['bio'], 0, 500));
        }
        if (!empty($input['trigger_keywords']) && is_array($input['trigger_keywords'])) {
            $kw = array_values(array_filter(array_map('trim', $input['trigger_keywords'])));
            $sets[] = 'trigger_keywords = ?';
            $vals[] = json_encode($kw, JSON_UNESCAPED_UNICODE);
        }
        if (!empty($input['expertise_prompt'])) {
            $sets[] = 'expertise_prompt = ?';
            $vals[] = trim(mb_substr($input['expertise_prompt'], 0, 2000));
        }
        $sets[] = 'max_response_chars = 500';

        $vals[] = $id;
        $this->db->execute("UPDATE fake_community_members SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
        Response::success(['specialty' => $spec], 'Zum Experten bef\u00f6rdert.');
    }

    /** POST /api/fake-members/agents/{id}/demote */
    public function demote(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        $m = $this->db->queryOne("SELECT id FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$m) { Response::error('Nicht gefunden.', 404); return; }

        $this->db->execute(
            "UPDATE fake_community_members SET specialty = NULL, expertise_prompt = NULL,
             trigger_keywords = NULL, agent_role = 'community_member', can_analyze = 0,
             can_strategize = 0, peer_review_enabled = 0, max_response_chars = 500 WHERE id = ?",
            [$id]
        );
        Response::success(null, 'Zur\u00fcck zum Community-Mitglied.');
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        return $u;
    }

    private function wid(): int
    {
        $u = $this->auth();
        $uid = (int)$u->sub;
        $sa = ($u->role ?? '') === 'superadmin';
        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : ((int)($GLOBALS['webapp_id'] ?? 0));
        if (!$override) {
            $r = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($r && $r->active_webapp_id) $override = (int)$r->active_webapp_id;
        }
        if ($override) {
            $w = $sa
                ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status='active'", [$override])
                : $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id=w.tenant_id WHERE w.id=? AND t.owner_user_id=? AND w.status='active'", [$override, $uid]);
            if ($w) return (int)$w->id;
        }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}
