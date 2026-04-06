<?php
/**
 * glulando.de — Fake Community Members Controller v3.5
 * v3.5: SuperAdmin sieht ALLE Communities + darf auf alle zugreifen
 * v3.4: wid() liest users.active_webapp_id
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\IntegrationKeyHelper;
use Glulando\Services\FakeMemberCountryHelper;
use Glulando\Services\FakeMemberPortraitService;

class FakeMemberController
{
    private Database $db;
    private static array $REALISTIC_STYLES = ['notionists-neutral','avataaars-neutral','personas','adventurer-neutral','lorelei-neutral','micah'];
    private static array $FUN_STYLES = ['glass','big-smile','bottts-neutral','shapes'];
    private static array $COLORS = ['0ea5e9','6366f1','8b5cf6','ec4899','f59e0b','22c55e','14b8a6','ef4444','3b82f6','a855f7','06b6d4','d946ef','f97316','84cc16','10b981'];

    public function __construct() { $this->db = Database::getInstance(); }

    private function isSuperAdmin(): bool
    { return ($GLOBALS['auth_user']->role ?? '') === 'superadmin'; }

    private function generateAvatar(string $name, string $gender = 'male'): string
    { $roll = rand(1, 100); if ($roll <= 55) { $style = self::$REALISTIC_STYLES[array_rand(self::$REALISTIC_STYLES)]; $seed = urlencode($name . '-' . rand(1000, 9999)); $flip = $gender === 'female' ? '&flip=true' : ''; return "https://api.dicebear.com/9.x/{$style}/svg?seed={$seed}&size=128{$flip}"; } if ($roll <= 80) { $style = self::$FUN_STYLES[array_rand(self::$FUN_STYLES)]; $seed = urlencode($name . '-' . rand(1000, 9999)); return "https://api.dicebear.com/9.x/{$style}/svg?seed={$seed}&size=128"; } $bg = self::$COLORS[array_rand(self::$COLORS)]; $short = explode(' ', $name); $ini = mb_substr($short[0], 0, 1) . (isset($short[1]) ? mb_substr($short[1], 0, 1) : ''); return 'https://ui-avatars.com/api/?name=' . urlencode($ini) . '&background=' . $bg . '&color=fff&size=128&bold=true&format=svg'; }

    public function refreshAvatars(): void
    { $wid = $this->wid(); $members = $this->db->query("SELECT id, display_name, country FROM fake_community_members WHERE webapp_id = ?", [$wid]); if (empty($members)) { Response::success(['refreshed' => 0]); return; } $count = 0; foreach ($members as $m) { $url = $this->generateAvatar($m->display_name, $this->guessGender($m->display_name, $m->country ?? 'DE')); $this->db->execute("UPDATE fake_community_members SET avatar_url = ? WHERE id = ?", [$url, $m->id]); $count++; } $this->db->execute("UPDATE posts p JOIN fake_community_members f ON p.fake_member_id = f.id SET p.avatar_url_override = f.avatar_url WHERE p.fake_member_id IS NOT NULL AND p.webapp_id = ?", [$wid]); $this->db->execute("UPDATE comments c JOIN fake_community_members f ON c.fake_member_id = f.id SET c.avatar_url_override = f.avatar_url WHERE c.fake_member_id IS NOT NULL"); Response::success(['refreshed' => $count]); }

    private function guessGender(string $name, string $country = 'DE'): string
    { $female = FakeMemberCountryHelper::femaleNames($country); return in_array(mb_strtolower(explode(' ', $name)[0]), $female) ? 'female' : 'male'; }

    /** v3.5: SuperAdmin sieht ALLE Communities */
    public function communities(): void
    {
        $u = $this->auth();
        $activeWid = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$u->sub]);

        if ($this->isSuperAdmin()) {
            $list = $this->db->query(
                "SELECT w.id, w.name, w.emoji, w.subdomain, w.language, w.primary_color,
                        (SELECT COUNT(*) FROM fake_community_members WHERE webapp_id = w.id) as fake_count
                 FROM webapps w WHERE w.status = 'active' ORDER BY w.name ASC"
            );
        } else {
            $list = $this->db->query(
                "SELECT w.id, w.name, w.emoji, w.subdomain, w.language, w.primary_color,
                        (SELECT COUNT(*) FROM fake_community_members WHERE webapp_id = w.id) as fake_count
                 FROM webapps w JOIN tenants t ON t.id = w.tenant_id
                 WHERE t.owner_user_id = ? AND w.status = 'active'
                 ORDER BY w.name ASC", [$u->sub]
            );
        }
        Response::success([
            'communities' => $list ?: [],
            'active_webapp_id' => (int)($activeWid->active_webapp_id ?? 0)
        ]);
    }

    public function index(): void
    { $wid = $this->wid(); $members = $this->db->query("SELECT * FROM fake_community_members WHERE webapp_id = ? ORDER BY is_active DESC, created_at DESC", [$wid]); $stats = $this->db->queryOne("SELECT COUNT(*) as total, SUM(is_active) as active FROM fake_community_members WHERE webapp_id = ?", [$wid]); $countryStats = $this->db->query("SELECT country, COUNT(*) as cnt FROM fake_community_members WHERE webapp_id = ? GROUP BY country ORDER BY cnt DESC", [$wid]); $scheduled = $this->db->queryOne("SELECT COUNT(*) as c FROM fake_community_members WHERE webapp_id = ? AND is_active = 0 AND join_after IS NOT NULL AND join_after > NOW()", [$wid]); $actCount = $this->db->queryOne("SELECT COUNT(*) as c FROM fake_member_activities WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]); $realCount = $this->db->queryOne("SELECT COUNT(*) as c FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'member' AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)", [$wid]); Response::success(['members' => $members ?: [], 'total' => (int)($stats->total ?? 0), 'active' => (int)($stats->active ?? 0), 'country_stats' => $countryStats ?: [], 'scheduled' => (int)($scheduled->c ?? 0), 'activities_7d' => (int)($actCount->c ?? 0), 'real_active_members' => (int)($realCount->c ?? 0)]); }

    public function getConfig(): void
    {
        $wid = $this->wid();
        $cfg = $this->db->queryOne("SELECT fake_members_enabled, fake_members_count, fake_members_auto_retire, fake_members_retire_threshold, fake_members_min_active, fake_members_ai_images, fake_members_ai_portraits FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $cost = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = 'fake_member_generate' AND active = 1");
        $imgCost = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = 'fake_member_image' AND active = 1");
        $data = $cfg ? (array)$cfg : ['fake_members_enabled' => 0, 'fake_members_count' => 5, 'fake_members_auto_retire' => 1, 'fake_members_retire_threshold' => 10, 'fake_members_min_active' => 5, 'fake_members_ai_images' => 0, 'fake_members_ai_portraits' => 0];
        $data['credit_cost_per_member'] = (int)($cost->credits_required ?? 1);
        $data['credit_cost_per_image'] = (int)($imgCost->credits_required ?? 2);
        $data['fal_key_available'] = !empty(IntegrationKeyHelper::getKeySafe('fal', $wid));
        $data['countries'] = FakeMemberCountryHelper::countries();
        Response::success(['config' => $data]);
    }

    public function saveConfig(): void
    {
        $wid = $this->wid();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $sets = ['fake_members_enabled = ?', 'fake_members_count = ?', 'fake_members_auto_retire = ?'];
        $vals = [(int)($input['fake_members_enabled'] ?? 0), min(2000, max(1, (int)($input['fake_members_count'] ?? 5))), (int)($input['fake_members_auto_retire'] ?? 1)];
        if (isset($input['fake_members_retire_threshold'])) { $sets[] = 'fake_members_retire_threshold = ?'; $vals[] = min(100, max(3, (int)$input['fake_members_retire_threshold'])); }
        if (isset($input['fake_members_min_active'])) { $sets[] = 'fake_members_min_active = ?'; $vals[] = min(50, max(0, (int)$input['fake_members_min_active'])); }
        if (isset($input['fake_members_ai_images'])) { $sets[] = 'fake_members_ai_images = ?'; $vals[] = (int)$input['fake_members_ai_images']; }
        if (isset($input['fake_members_ai_portraits'])) { $sets[] = 'fake_members_ai_portraits = ?'; $vals[] = (int)$input['fake_members_ai_portraits']; }
        $vals[] = $wid;
        $this->db->execute("UPDATE community_ai_config SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE webapp_id = ?", $vals);
        Response::success(null, 'Gespeichert.');
    }

    public function update(array $params): void
    { $id = (int)($params['id'] ?? 0); $wid = $this->wid(); $m = $this->db->queryOne("SELECT id, display_name, country, persona_type FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]); if (!$m) { Response::error('Nicht gefunden.', 404); return; } $input = json_decode(file_get_contents('php://input'), true) ?: []; $sets = []; $vals = []; $nameChanged = false; $newName = $m->display_name; if (isset($input['display_name']) && trim($input['display_name']) !== '') { $newName = trim(mb_substr($input['display_name'], 0, 100)); $sets[] = 'display_name = ?'; $vals[] = $newName; $nameChanged = true; } if (array_key_exists('bio', $input)) { $sets[] = 'bio = ?'; $vals[] = trim(mb_substr($input['bio'] ?? '', 0, 500)); } if (array_key_exists('writing_style', $input)) { $sets[] = 'writing_style = ?'; $vals[] = trim(mb_substr($input['writing_style'] ?? '', 0, 500)); } if (isset($input['persona_type']) && in_array($input['persona_type'], ['motivator','questioner','expert','newbie','storyteller','challenger'])) { $sets[] = 'persona_type = ?'; $vals[] = $input['persona_type']; }
    if ($nameChanged || !empty($input['refresh_avatar'])) {
        $gender = $this->guessGender($newName, $m->country ?? 'DE');
        $cfg = $this->db->queryOne("SELECT fake_members_ai_portraits FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $url = null;
        if ($cfg && $cfg->fake_members_ai_portraits) {
            try { $url = (new FakeMemberPortraitService())->generate($wid, $newName, $gender, $m->country ?? 'DE', $m->persona_type ?? 'motivator'); } catch (\Throwable $e) {}
        }
        if (!$url) $url = $this->generateAvatar($newName, $gender);
        $sets[] = 'avatar_url = ?'; $vals[] = $url;
    }
    if (empty($sets)) { Response::error('Keine Aenderungen.', 422); return; } $vals[] = $id; $this->db->execute("UPDATE fake_community_members SET " . implode(', ', $sets) . " WHERE id = ?", $vals); Response::success(null, 'Aktualisiert.'); }

    public function generate(): void
    {
        $wid = $this->wid();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $count = min(10, max(1, (int)($input['count'] ?? 5)));
        $country = strtoupper(trim($input['country'] ?? 'DE'));
        $countries = FakeMemberCountryHelper::countries();
        if (!isset($countries[$country])) $country = 'DE';
        $lang = FakeMemberCountryHelper::getLanguage($country);
        $staggered = (bool)($input['staggered'] ?? true);
        $credits = new CreditService();
        $costPer = $credits->getCost('fake_member_generate', $wid);
        if (!$credits->webappHasCredits($wid, $costPer * $count)) { Response::error("Nicht genug Credits.", 402); return; }
        $cfg = $this->db->queryOne("SELECT autopost_topics, autopost_tone, fake_members_ai_portraits FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $usePortraits = $cfg && $cfg->fake_members_ai_portraits && !empty(IntegrationKeyHelper::getKeySafe('fal', $wid));
        $portraitSvc = $usePortraits ? new FakeMemberPortraitService() : null;
        $existing = $this->db->query("SELECT display_name FROM fake_community_members WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 200", [$wid]);
        $existingNames = array_map(fn($m) => $m->display_name, $existing ?: []);
        $sys = FakeMemberCountryHelper::buildPrompt($country, $count, $cfg->autopost_topics ?? 'allgemein', $existingNames);
        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => "Generiere {$count} Profile als JSON-Array."]], $model, $wid, 0.9);
            $text = trim($r['content'] ?? '');
            if (preg_match('/\[.*\]/s', $text, $m)) $text = $m[0];
            $profiles = json_decode($text, true);
            if (!is_array($profiles)) { Response::error('KI-Antwort nicht parsbar.', 500); return; }
            $waves = $staggered ? $this->buildWaveSchedule(count($profiles)) : array_fill(0, count($profiles), null);
            $created = []; $idx = 0;
            foreach ($profiles as $p) {
                if (empty($p['name']) || in_array($p['name'], $existingNames)) continue;
                $gender = in_array($p['gender'] ?? '', ['male','female']) ? $p['gender'] : $this->guessGender($p['name'], $country);
                $persona = in_array($p['persona'] ?? '', ['motivator','questioner','expert','newbie','storyteller','challenger']) ? $p['persona'] : 'motivator';
                $avatarUrl = null;
                if ($portraitSvc) { try { $avatarUrl = $portraitSvc->generate($wid, $p['name'], $gender, $country, $persona); } catch (\Throwable $e) {} }
                if (!$avatarUrl) $avatarUrl = $this->generateAvatar($p['name'], $gender);
                $joinAfter = $waves[$idx] ?? null; $isActive = $joinAfter ? 0 : 1;
                $id = $this->db->insert("INSERT INTO fake_community_members (webapp_id, display_name, avatar_url, persona_type, bio, writing_style, interests, country, language, activity_level, preferred_time, is_active, join_after) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", [$wid, $p['name'], $avatarUrl, $persona, $p['bio'] ?? '', $p['writing_style'] ?? '', $p['interests'] ?? '', $country, $lang, in_array($p['activity'] ?? '', ['low','medium','high']) ? $p['activity'] : 'medium', in_array($p['time'] ?? '', ['morning','afternoon','evening','mixed']) ? $p['time'] : 'mixed', $isActive, $joinAfter]);
                try { $credits->deductWebapp($wid, 'fake_member_generate', "Fake Member: {$p['name']} ({$country})"); } catch (\Throwable $e) {}
                $created[] = ['id' => $id, 'name' => $p['name'], 'persona' => $persona, 'country' => $country, 'portrait' => ($avatarUrl && !str_contains($avatarUrl, 'dicebear') && !str_contains($avatarUrl, 'ui-avatars')), 'active_now' => (bool)$isActive, 'join_after' => $joinAfter];
                $existingNames[] = $p['name']; $idx++;
            }
            $portraits = count(array_filter($created, fn($c) => $c['portrait'] ?? false));
            Response::success(['created' => $created, 'count' => count($created), 'portraits' => $portraits, 'active_now' => count(array_filter($created, fn($c) => $c['active_now'])), 'scheduled' => count(array_filter($created, fn($c) => !$c['active_now'])), 'credits_used' => count($created) * $costPer]);
        } catch (\Throwable $e) { error_log("[FakeMember] generate: " . $e->getMessage()); Response::error('Fehler bei der Generierung.', 500); }
    }

    private function buildWaveSchedule(int $total): array
    { $schedule = []; $waves = [[30, 0, 0], [20, 12, 28], [20, 28, 52], [15, 52, 96], [15, 96, 168]]; $assigned = 0; foreach ($waves as $i => [$pct, $minH, $maxH]) { $count = ($i === count($waves) - 1) ? $total - $assigned : max(1, (int)round($total * $pct / 100)); $count = min($count, $total - $assigned); if ($count <= 0) break; for ($j = 0; $j < $count; $j++) { if ($minH === 0 && $maxH === 0) { $schedule[] = null; } else { $delayH = rand($minH, $maxH); $jitter = rand(0, 59); $schedule[] = date('Y-m-d H:i:s', time() + ($delayH * 3600) + ($jitter * 60)); } $assigned++; } } return $schedule; }

    public function toggle(array $params): void
    { $id = (int)($params['id'] ?? 0); $wid = $this->wid(); $m = $this->db->queryOne("SELECT id, is_active FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]); if (!$m) { Response::error('Nicht gefunden.', 404); return; } $this->db->execute("UPDATE fake_community_members SET is_active = ?, join_after = NULL WHERE id = ?", [$m->is_active ? 0 : 1, $id]); Response::success(['is_active' => $m->is_active ? 0 : 1]); }

    public function destroy(array $params): void
    { $id = (int)($params['id'] ?? 0); $wid = $this->wid(); $posts = $this->db->query("SELECT id FROM posts WHERE fake_member_id = ? AND webapp_id = ?", [$id, $wid]); if ($posts) { $pids = array_map(fn($p) => (int)$p->id, $posts); $ph = implode(',', array_fill(0, count($pids), '?')); $this->db->execute("DELETE FROM post_bookmarks WHERE post_id IN ({$ph})", $pids); $this->db->execute("DELETE FROM comments WHERE post_id IN ({$ph})", $pids); $this->db->execute("DELETE FROM likes WHERE post_id IN ({$ph})", $pids); $this->db->execute("DELETE FROM posts WHERE fake_member_id = ? AND webapp_id = ?", [$id, $wid]); } $fakeComments = $this->db->query("SELECT id, post_id FROM comments WHERE fake_member_id = ?", [$id]); if ($fakeComments) { $this->db->execute("DELETE FROM comments WHERE fake_member_id = ?", [$id]); foreach (array_unique(array_map(fn($c) => (int)$c->post_id, $fakeComments)) as $pid) { $this->db->execute("UPDATE posts SET comments_count = (SELECT COUNT(*) FROM comments WHERE post_id = ?) WHERE id = ?", [$pid, $pid]); } } $this->db->execute("DELETE FROM fake_member_activities WHERE fake_member_id = ? AND webapp_id = ?", [$id, $wid]); $this->db->execute("DELETE FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]); Response::success(null, 'Gel&ouml;scht.'); }

    public function deleteAll(): void
    { $wid = $this->wid(); $posts = $this->db->query("SELECT id FROM posts WHERE fake_member_id IS NOT NULL AND webapp_id = ?", [$wid]); if ($posts) { $pids = array_map(fn($p) => (int)$p->id, $posts); $ph = implode(',', array_fill(0, count($pids), '?')); $this->db->execute("DELETE FROM post_bookmarks WHERE post_id IN ({$ph})", $pids); $this->db->execute("DELETE FROM comments WHERE post_id IN ({$ph})", $pids); $this->db->execute("DELETE FROM likes WHERE post_id IN ({$ph})", $pids); $this->db->execute("DELETE FROM posts WHERE fake_member_id IS NOT NULL AND webapp_id = ?", [$wid]); } $fakeIds = $this->db->query("SELECT id FROM fake_community_members WHERE webapp_id = ?", [$wid]); if ($fakeIds) { $ids = array_map(fn($f) => (int)$f->id, $fakeIds); $ph = implode(',', array_fill(0, count($ids), '?')); $ap = $this->db->query("SELECT DISTINCT post_id FROM comments WHERE fake_member_id IN ({$ph})", $ids); $this->db->execute("DELETE FROM comments WHERE fake_member_id IN ({$ph})", $ids); if ($ap) { foreach ($ap as $a) $this->db->execute("UPDATE posts SET comments_count = (SELECT COUNT(*) FROM comments WHERE post_id = ?) WHERE id = ?", [$a->post_id, $a->post_id]); } } $this->db->execute("DELETE FROM fake_member_activities WHERE webapp_id = ?", [$wid]); $this->db->execute("DELETE FROM fake_community_members WHERE webapp_id = ?", [$wid]); Response::success(null, 'Alle gel&ouml;scht.'); }

    public function activities(): void { $wid = $this->wid(); $acts = $this->db->query("SELECT a.*, f.display_name, f.avatar_url, f.country FROM fake_member_activities a JOIN fake_community_members f ON f.id = a.fake_member_id WHERE a.webapp_id = ? ORDER BY a.created_at DESC LIMIT 50", [$wid]); Response::success(['activities' => $acts ?: []]); }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Auth', 401); exit; } return $u; }

    /** v3.5: SuperAdmin darf auf JEDE Community zugreifen */
    private function wid(): int
    {
        $u = $this->auth();
        $uid = (int)$u->sub;
        $sa = $this->isSuperAdmin();

        // 1. Expliziter Query-Parameter
        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;

        // 2. Globaler Kontext
        if (!$override && !empty($GLOBALS['webapp_id'])) {
            $override = (int)$GLOBALS['webapp_id'];
        }

        // 3. Gespeicherter Kontext aus Admin Home
        if (!$override) {
            $activeRow = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($activeRow && $activeRow->active_webapp_id) {
                $override = (int)$activeRow->active_webapp_id;
            }
        }

        if ($override) {
            if ($sa) {
                // SuperAdmin: nur pruefen ob webapp existiert und aktiv ist
                $w = $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$override]);
            } else {
                // Admin: Ownership via tenant pruefen
                $w = $this->db->queryOne(
                    "SELECT w.id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ? AND t.owner_user_id = ? AND w.status = 'active'",
                    [$override, $uid]
                );
            }
            if ($w) return (int)$w->id;
        }

        // 4. Fallback
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}
