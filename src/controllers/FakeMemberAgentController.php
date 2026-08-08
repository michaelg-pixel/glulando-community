<?php
/**
 * glulando.de - FakeMemberAgentController v4.5
 * v4.5: FIX wid() Besitz-Pruefung. Vorher nur t.owner_user_id = uid. Admins, die
 *       nicht selbst Tenant-Owner sind, fielen dadurch immer auf die erste Webapp
 *       zurueck - der Community-Switcher hatte keine Wirkung. Jetzt zaehlt auch
 *       die Tenant-Zugehoerigkeit des Users.
 * v4.4: + has_ai_keys Flag im index() - Frontend zeigt Hinweis-Banner
 *       wenn keine KI-API-Keys konfiguriert sind (Bulk-Generate braucht KI).
 * v4.3: FIX wid() - active_webapp_id (Community-Switcher) priorisiert ueber
 *       $GLOBALS['webapp_id'] (Subdomain).
 * v4.2: + can_generate_images, avatar_style, preferred_time in index/update
 * v4.1: + frameworks, resource_links, specialty_topics, writing_tone
 * v4.0: + createExpert() - create KI expert directly
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiServiceHelper;
use Glulando\Services\AiKeyResolver;

class FakeMemberAgentController
{
    private Database $db;
    private const VALID_ROLES = ['support_agent','community_member','hybrid'];
    private const VALID_TONES = ['casual','professional','inspirational','fatherly','edgy'];
    private const VALID_TIMES = ['morning','afternoon','evening','mixed'];

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /api/fake-members/agents */
    public function index(): void
    {
        $wid = $this->wid();
        $agents = $this->db->query(
            "SELECT id, display_name, avatar_url, avatar_style, persona_type, specialty, expertise_prompt,
                    trigger_keywords, frameworks, resource_links, specialty_topics, writing_tone,
                    can_analyze, can_strategize, peer_review_enabled, can_generate_images,
                    agent_role, max_response_chars, bio, writing_style, interests,
                    country, activity_level, preferred_time, is_active
             FROM fake_community_members
             WHERE webapp_id = ? ORDER BY (specialty IS NOT NULL) DESC, specialty ASC, display_name ASC",
            [$wid]
        );
        foreach ($agents as &$a) {
            $a->trigger_keywords = $a->trigger_keywords ? json_decode($a->trigger_keywords, true) : [];
            $a->frameworks       = $a->frameworks ? json_decode($a->frameworks, true) : [];
            $a->resource_links   = $a->resource_links ? json_decode($a->resource_links, true) : [];
            $a->specialty_topics = $a->specialty_topics ? json_decode($a->specialty_topics, true) : [];
        }
        $stats = $this->db->query(
            "SELECT fake_member_id, activity_type, COUNT(*) as cnt
             FROM fake_member_activities
             WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY fake_member_id, activity_type", [$wid]
        );
        $statMap = [];
        foreach ($stats as $s) {
            $fid = (int)$s->fake_member_id;
            if (!isset($statMap[$fid])) $statMap[$fid] = [];
            $statMap[$fid][$s->activity_type] = (int)$s->cnt;
        }
        $webapp = $this->db->queryOne("SELECT name, description FROM webapps WHERE id = ?", [$wid]);

        // v4.4: KI-Key-Check fuer Hinweis-Banner im Frontend
        $hasKeys = false;
        try {
            $keys = AiKeyResolver::resolve($wid);
            $hasKeys = !empty($keys->gemini_api_key) || !empty($keys->openai_api_key)
                    || !empty($keys->claude_api_key) || !empty($keys->deepseek_api_key)
                    || !empty($keys->mistral_api_key) || !empty($keys->groq_api_key);
        } catch (\Throwable $e) { /* fallback: assume false */ }

        Response::success([
            'agents' => $agents ?: [], 'activity_stats' => $statMap,
            'roles' => self::VALID_ROLES,
            'tones' => self::VALID_TONES,
            'times' => self::VALID_TIMES,
            'community_name' => $webapp->name ?? '',
            'community_description' => $webapp->description ?? '',
            'has_ai_keys' => $hasKeys,
            'webapp_id' => $wid,
        ]);
    }

    /** POST /api/fake-members/create-expert - create KI expert directly */
    public function createExpert(): void
    {
        $wid = $this->wid();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $name = trim(mb_substr($input['display_name'] ?? '', 0, 100));
        $spec = trim(mb_substr($input['specialty'] ?? '', 0, 50));
        if (!$name || !$spec) {
            Response::error('Name und Fachgebiet erforderlich.', 422);
            return;
        }

        $count = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM fake_community_members WHERE webapp_id = ? AND specialty IS NOT NULL",
            [$wid]
        );
        if ($count && (int)$count->cnt >= 10) {
            Response::error('Maximum 10 KI-Experten pro Community.', 422);
            return;
        }

        $webapp = $this->db->queryOne("SELECT name FROM webapps WHERE id = ?", [$wid]);
        $comName = $webapp->name ?? 'Community';

        $seed = strtolower(str_replace(' ', '-', $name)) . '-' . rand(1000, 9999);
        $styles = ['adventurer-neutral', 'avataaars-neutral', 'notionists-neutral', 'personas', 'lorelei-neutral', 'big-smile', 'micah'];
        $style = $styles[array_rand($styles)];
        $avatar = "https://api.dicebear.com/9.x/{$style}/svg?seed={$seed}&size=128";

        $bio = trim(mb_substr($input['bio'] ?? '', 0, 500));
        $prompt = null;
        $keywords = null;
        $aiUsed = false;

        try {
            $aiData = $this->generateExpertConfig($wid, $name, $spec, $comName);
            if ($aiData) {
                $aiUsed = true;
                $prompt = $aiData['expertise_prompt'] ?? null;
                $keywords = $aiData['trigger_keywords'] ?? null;
                if (!$bio && !empty($aiData['bio'])) $bio = $aiData['bio'];
            }
        } catch (\Throwable $e) { /* fallback below */ }

        if (!$prompt) {
            $prompt = "Du bist {$name}, Experte fuer {$spec} in der {$comName} Community. Beantworte Member-Fragen zu {$spec} praxisnah und empathisch. Maximal 300 Zeichen pro Antwort. Deutsch.";
        }
        if (!$keywords || !is_array($keywords) || empty($keywords)) {
            $specLower = mb_strtolower($spec);
            $keywords = [$specLower, 'tipps', 'hilfe', 'frage', 'empfehlung', 'erfahrung'];
        }
        if (!$bio) $bio = "Experte fuer {$spec}";

        $kwJson = json_encode(array_values(array_filter(array_map('trim', $keywords))), JSON_UNESCAPED_UNICODE);

        $this->db->execute(
            "INSERT INTO fake_community_members
             (webapp_id, display_name, avatar_url, avatar_style, persona_type, specialty, expertise_prompt,
              trigger_keywords, can_analyze, can_strategize, peer_review_enabled,
              agent_role, max_response_chars, bio, is_ai_agent, is_active, country, language, writing_tone)
             VALUES (?, ?, ?, 'dicebear', 'expert', ?, ?, ?, ?, ?, ?, 'support_agent', 500, ?, 1, 1, 'DE', 'de', 'professional')",
            [
                $wid, $name, $avatar, $spec,
                trim(mb_substr($prompt, 0, 2000)),
                $kwJson,
                (int)(bool)($input['can_analyze'] ?? 1),
                (int)(bool)($input['can_strategize'] ?? 1),
                (int)(bool)($input['peer_review_enabled'] ?? 0),
                trim(mb_substr($bio, 0, 500)),
            ]
        );

        $newId = $this->db->lastInsertId();

        Response::success([
            'id' => $newId, 'display_name' => $name, 'specialty' => $spec,
            'avatar_url' => $avatar, 'ai_generated' => $aiUsed,
        ], 'KI-Experte erstellt.');
    }

    /** PUT /api/fake-members/agents/{id} */
    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        $m = $this->db->queryOne("SELECT id FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$m) { Response::error('Agent nicht gefunden.', 404); return; }
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $sets = []; $vals = [];
        if (array_key_exists('display_name', $input)) {
            $n = trim(mb_substr($input['display_name'] ?? '', 0, 100));
            if ($n) { $sets[] = 'display_name = ?'; $vals[] = $n; }
        }
        if (isset($input['specialty'])) { $sets[] = 'specialty = ?'; $vals[] = $input['specialty'] ? trim(mb_substr($input['specialty'], 0, 50)) : null; }
        if (array_key_exists('expertise_prompt', $input)) { $sets[] = 'expertise_prompt = ?'; $vals[] = trim(mb_substr($input['expertise_prompt'] ?? '', 0, 2000)) ?: null; }
        if (array_key_exists('trigger_keywords', $input) && is_array($input['trigger_keywords'])) {
            $kw = array_values(array_filter(array_map('trim', $input['trigger_keywords'])));
            $sets[] = 'trigger_keywords = ?'; $vals[] = !empty($kw) ? json_encode($kw, JSON_UNESCAPED_UNICODE) : null;
        }
        if (array_key_exists('frameworks', $input) && is_array($input['frameworks'])) {
            $fw = array_values(array_filter(array_map('trim', $input['frameworks'])));
            $sets[] = 'frameworks = ?'; $vals[] = !empty($fw) ? json_encode(array_slice($fw, 0, 10), JSON_UNESCAPED_UNICODE) : null;
        }
        if (array_key_exists('resource_links', $input) && is_array($input['resource_links'])) {
            $links = [];
            foreach ($input['resource_links'] as $l) {
                if (!is_array($l)) continue;
                $url = trim((string)($l['url'] ?? ''));
                if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) continue;
                $links[] = [
                    'title' => trim(mb_substr((string)($l['title'] ?? $url), 0, 100)),
                    'url' => $url,
                    'description' => trim(mb_substr((string)($l['description'] ?? ''), 0, 200)),
                ];
                if (count($links) >= 10) break;
            }
            $sets[] = 'resource_links = ?'; $vals[] = !empty($links) ? json_encode($links, JSON_UNESCAPED_UNICODE) : null;
        }
        if (array_key_exists('specialty_topics', $input) && is_array($input['specialty_topics'])) {
            $tp = array_values(array_filter(array_map('trim', $input['specialty_topics'])));
            $sets[] = 'specialty_topics = ?'; $vals[] = !empty($tp) ? json_encode(array_slice($tp, 0, 15), JSON_UNESCAPED_UNICODE) : null;
        }
        if (isset($input['writing_tone']) && in_array($input['writing_tone'], self::VALID_TONES)) {
            $sets[] = 'writing_tone = ?'; $vals[] = $input['writing_tone'];
        }
        if (isset($input['preferred_time']) && in_array($input['preferred_time'], self::VALID_TIMES)) {
            $sets[] = 'preferred_time = ?'; $vals[] = $input['preferred_time'];
        }
        if (isset($input['agent_role']) && in_array($input['agent_role'], self::VALID_ROLES)) { $sets[] = 'agent_role = ?'; $vals[] = $input['agent_role']; }
        if (isset($input['can_analyze'])) { $sets[] = 'can_analyze = ?'; $vals[] = (int)(bool)$input['can_analyze']; }
        if (isset($input['can_strategize'])) { $sets[] = 'can_strategize = ?'; $vals[] = (int)(bool)$input['can_strategize']; }
        if (isset($input['peer_review_enabled'])) { $sets[] = 'peer_review_enabled = ?'; $vals[] = (int)(bool)$input['peer_review_enabled']; }
        if (isset($input['can_generate_images'])) { $sets[] = 'can_generate_images = ?'; $vals[] = (int)(bool)$input['can_generate_images']; }
        if (isset($input['is_active'])) { $sets[] = 'is_active = ?'; $vals[] = (int)(bool)$input['is_active']; }
        if (isset($input['max_response_chars'])) { $sets[] = 'max_response_chars = ?'; $vals[] = min(1500, max(100, (int)$input['max_response_chars'])); }
        if (array_key_exists('bio', $input)) { $sets[] = 'bio = ?'; $vals[] = trim(mb_substr($input['bio'] ?? '', 0, 500)); }
        if (empty($sets)) { Response::error('Keine Aenderungen.', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE fake_community_members SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
        Response::success(null, 'Agent aktualisiert.');
    }

    /** POST /api/fake-members/agents/{id}/promote */
    public function promote(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        $member = $this->db->queryOne(
            "SELECT id, display_name FROM fake_community_members WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$member) { Response::error('Nicht gefunden.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $spec = isset($input['specialty']) ? trim(mb_substr($input['specialty'], 0, 50)) : null;
        if (!$spec) { Response::error('Fachgebiet erforderlich.', 422); return; }

        $webapp = $this->db->queryOne("SELECT name FROM webapps WHERE id = ?", [$wid]);
        $comName = $webapp->name ?? 'Community';

        $prompt = !empty($input['expertise_prompt']) ? $input['expertise_prompt'] : null;
        $keywords = !empty($input['trigger_keywords']) ? $input['trigger_keywords'] : null;
        $bio = !empty($input['bio']) ? $input['bio'] : null;
        $aiError = null;
        $aiUsed = false;

        if (!$prompt || !$keywords) {
            try {
                $aiData = $this->generateExpertConfig($wid, $member->display_name, $spec, $comName);
                if ($aiData) {
                    $aiUsed = true;
                    if (!$prompt && !empty($aiData['expertise_prompt'])) $prompt = $aiData['expertise_prompt'];
                    if (!$keywords && !empty($aiData['trigger_keywords'])) $keywords = $aiData['trigger_keywords'];
                    if (!$bio && !empty($aiData['bio'])) $bio = $aiData['bio'];
                }
            } catch (\Throwable $e) {
                $aiError = $e->getMessage();
            }
        }

        if (!$keywords || !is_array($keywords) || empty($keywords)) {
            $specLower = mb_strtolower($spec);
            $keywords = [$specLower, 'tipps', 'hilfe', 'frage', 'empfehlung', 'erfahrung', 'anfaenger', 'fortgeschritten'];
        }
        if (!$prompt) {
            $prompt = "Du bist {$member->display_name}, Experte fuer {$spec} in der {$comName} Community. Beantworte Member-Fragen zu {$spec} praxisnah und empathisch. Maximal 300 Zeichen pro Antwort. Deutsch.";
        }
        if (!$bio) { $bio = "Experte fuer {$spec}"; }

        $sets = ['specialty = ?', "agent_role = 'support_agent'", 'can_analyze = 1', 'can_strategize = 1', 'peer_review_enabled = 1', 'max_response_chars = 500'];
        $vals = [$spec];
        $sets[] = 'bio = ?'; $vals[] = trim(mb_substr($bio, 0, 500));
        $kw = array_values(array_filter(array_map('trim', $keywords)));
        $sets[] = 'trigger_keywords = ?'; $vals[] = json_encode($kw, JSON_UNESCAPED_UNICODE);
        $sets[] = 'expertise_prompt = ?'; $vals[] = trim(mb_substr($prompt, 0, 2000));

        $vals[] = $id;
        $this->db->execute("UPDATE fake_community_members SET " . implode(', ', $sets) . " WHERE id = ?", $vals);

        Response::success([
            'specialty' => $spec, 'bio' => $bio, 'trigger_keywords' => $kw,
            'ai_generated' => $aiUsed, 'ai_error' => $aiError,
        ], 'Zum Experten befoerdert.' . ($aiUsed ? ' KI hat Prompt & Keywords generiert.' : ''));
    }

    private function generateExpertConfig(int $wid, string $name, string $specialty, string $community): ?array
    {
        $system = 'Du bist ein Experte fuer Community-Management. Erstelle eine KI-Experten-Konfiguration. Antworte NUR mit validem JSON, kein Markdown.';
        $user = "Name: {$name}, Fachgebiet: {$specialty}, Community: {$community}. JSON: {\"bio\": \"max 120 Zeichen\", \"trigger_keywords\": [\"10-15 deutsche Keywords kleingeschrieben\"], \"expertise_prompt\": \"max 1500 Zeichen: Rolle, 3-5 Frameworks, Verhalten. Keine Umlaute, nutze ae/oe/ue/ss.\"}";
        return AiServiceHelper::callJson($wid, $system, $user, 0.7);
    }

    /** POST /api/fake-members/agents/{id}/demote - fully deletes the expert */
    public function demote(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        $m = $this->db->queryOne("SELECT id FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$m) { Response::error('Nicht gefunden.', 404); return; }
        $this->db->execute("DELETE FROM fake_community_members WHERE id = ?", [$id]);
        Response::success(null, 'KI-Experte entfernt.');
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        return $u;
    }

    /**
     * v4.5: Resolve webapp_id with correct priority:
     *   1. ?webapp_id= query param (explicit override)
     *   2. users.active_webapp_id (Community-Switcher)
     *   3. $GLOBALS['webapp_id'] (Subdomain default)
     *   4. First active webapp matching user's tenant (last fallback)
     * Zugriff gilt, wenn der User Tenant-Owner ist ODER zum selben Tenant gehoert.
     */
    private function wid(): int
    {
        $u = $this->auth();
        $uid = (int)$u->sub;
        $sa = ($u->role ?? '') === 'superadmin';

        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if (!$override) {
            $r = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($r && $r->active_webapp_id) $override = (int)$r->active_webapp_id;
        }
        if (!$override) {
            $override = (int)($GLOBALS['webapp_id'] ?? 0);
        }

        if ($override) {
            $w = $sa
                ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status='active'", [$override])
                : $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id=w.tenant_id WHERE w.id=? AND (t.owner_user_id=? OR w.tenant_id=(SELECT tenant_id FROM users WHERE id=?)) AND w.status='active'", [$override, $uid, $uid]);
            if ($w) return (int)$w->id;
        }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}
