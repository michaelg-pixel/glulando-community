<?php
/**
 * glulando.de — Fake Community Members Controller v2.1
 * v2.1: Natural avatar mix — 60% faces, 25% DiceBear, 15% initials
 * v2.0: Better avatars, refreshAvatars endpoint, gender detection
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;

class FakeMemberController
{
    private Database $db;
    private static array $DICEBEAR_STYLES = ['notionists-neutral','avataaars-neutral','glass','personas','adventurer-neutral','big-smile','lorelei-neutral','micah'];
    private static array $COLORS = ['0ea5e9','6366f1','8b5cf6','ec4899','f59e0b','22c55e','14b8a6','ef4444','3b82f6','a855f7','06b6d4','d946ef','f97316','84cc16','10b981'];

    public function __construct() { $this->db = Database::getInstance(); }

    /** v2.1: 60% faces, 25% DiceBear, 15% initials */
    private function generateAvatar(string $name, string $gender = 'male', array $usedPortraits = []): string
    {
        $roll = rand(1, 100);
        // 60% real faces
        if ($roll <= 60) {
            $folder = ($gender === 'female') ? 'women' : 'men';
            $available = array_diff(range(0, 99), $usedPortraits[$folder] ?? []);
            if (!empty($available)) {
                $num = $available[array_rand($available)];
                return "https://randomuser.me/api/portraits/{$folder}/{$num}.jpg";
            }
        }
        // 25% DiceBear (various styles)
        if ($roll <= 85) {
            $style = self::$DICEBEAR_STYLES[array_rand(self::$DICEBEAR_STYLES)];
            $seed = urlencode($name . '-' . rand(1000, 9999));
            return "https://api.dicebear.com/9.x/{$style}/svg?seed={$seed}&size=128";
        }
        // 15% Initialen (verschiedene Farben)
        $bg = self::$COLORS[array_rand(self::$COLORS)];
        $short = explode(' ', $name);
        $initials = mb_substr($short[0], 0, 1) . (isset($short[1]) ? mb_substr($short[1], 0, 1) : '');
        return 'https://ui-avatars.com/api/?name=' . urlencode($initials) . '&background=' . $bg . '&color=fff&size=128&bold=true&format=svg';
    }

    private function getUsedPortraits(int $wid): array
    {
        $used = ['men' => [], 'women' => []];
        $members = $this->db->query("SELECT avatar_url FROM fake_community_members WHERE webapp_id = ? AND avatar_url LIKE '%randomuser.me%'", [$wid]);
        foreach ($members ?: [] as $m) {
            if (preg_match('#portraits/(men|women)/(\d+)\.jpg#', $m->avatar_url, $match)) $used[$match[1]][] = (int)$match[2];
        }
        return $used;
    }

    public function refreshAvatars(): void
    {
        $wid = $this->wid();
        $members = $this->db->query("SELECT id, display_name FROM fake_community_members WHERE webapp_id = ?", [$wid]);
        if (empty($members)) { Response::success(['refreshed' => 0]); return; }
        $usedPortraits = ['men' => [], 'women' => []]; $count = 0;
        foreach ($members as $m) {
            $gender = $this->guessGender($m->display_name);
            $url = $this->generateAvatar($m->display_name, $gender, $usedPortraits);
            if (preg_match('#portraits/(men|women)/(\d+)\.jpg#', $url, $match)) $usedPortraits[$match[1]][] = (int)$match[2];
            $this->db->execute("UPDATE fake_community_members SET avatar_url = ? WHERE id = ?", [$url, $m->id]);
            $count++;
        }
        // Sync posts + comments
        $this->db->execute("UPDATE posts p JOIN fake_community_members f ON p.fake_member_id = f.id SET p.avatar_url_override = f.avatar_url WHERE p.fake_member_id IS NOT NULL AND p.webapp_id = ?", [$wid]);
        $this->db->execute("UPDATE comments c JOIN fake_community_members f ON c.fake_member_id = f.id SET c.avatar_url_override = f.avatar_url WHERE c.fake_member_id IS NOT NULL");
        Response::success(['refreshed' => $count]);
    }

    private function guessGender(string $name): string
    {
        $female = ['anna','clara','ella','emma','julia','klara','laura','lisa','marie','nina','sara','sophie','lena','mia','hannah','lea','johanna','katharina','stefanie','christina','sandra','petra','sabine','monika','andrea','martina','birgit','susanne','claudia','angelika'];
        $first = mb_strtolower(explode(' ', $name)[0]);
        return in_array($first, $female) ? 'female' : 'male';
    }

    public function index(): void
    {
        $wid = $this->wid();
        $members = $this->db->query("SELECT * FROM fake_community_members WHERE webapp_id = ? ORDER BY is_active DESC, created_at DESC", [$wid]);
        $stats = $this->db->queryOne("SELECT COUNT(*) as total, SUM(is_active) as active FROM fake_community_members WHERE webapp_id = ?", [$wid]);
        $actCount = $this->db->queryOne("SELECT COUNT(*) as c FROM fake_member_activities WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        $realCount = $this->db->queryOne("SELECT COUNT(*) as c FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'member' AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)", [$wid]);
        Response::success(['members' => $members ?: [], 'total' => (int)($stats->total ?? 0), 'active' => (int)($stats->active ?? 0), 'activities_7d' => (int)($actCount->c ?? 0), 'real_active_members' => (int)($realCount->c ?? 0)]);
    }

    public function getConfig(): void
    {
        $wid = $this->wid();
        $cfg = $this->db->queryOne("SELECT fake_members_enabled, fake_members_count, fake_members_auto_retire, fake_members_retire_threshold, fake_members_min_active FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $cost = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = 'fake_member_generate' AND active = 1");
        $data = $cfg ? (array)$cfg : ['fake_members_enabled' => 0, 'fake_members_count' => 5, 'fake_members_auto_retire' => 1, 'fake_members_retire_threshold' => 10, 'fake_members_min_active' => 5];
        $data['credit_cost_per_member'] = (int)($cost->credits_required ?? 1);
        Response::success(['config' => $data]);
    }

    public function saveConfig(): void
    {
        $wid = $this->wid();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $sets = ['fake_members_enabled = ?', 'fake_members_count = ?', 'fake_members_auto_retire = ?'];
        $vals = [(int)($input['fake_members_enabled'] ?? 0), min(200, max(1, (int)($input['fake_members_count'] ?? 5))), (int)($input['fake_members_auto_retire'] ?? 1)];
        if (isset($input['fake_members_retire_threshold'])) { $sets[] = 'fake_members_retire_threshold = ?'; $vals[] = min(100, max(3, (int)$input['fake_members_retire_threshold'])); }
        if (isset($input['fake_members_min_active'])) { $sets[] = 'fake_members_min_active = ?'; $vals[] = min(50, max(0, (int)$input['fake_members_min_active'])); }
        $vals[] = $wid;
        $this->db->execute("UPDATE community_ai_config SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE webapp_id = ?", $vals);
        Response::success(null, 'Gespeichert.');
    }

    public function update(int $id): void
    {
        $wid = $this->wid();
        $m = $this->db->queryOne("SELECT id, display_name FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$m) { Response::error('Nicht gefunden.', 404); return; }
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $sets = []; $vals = []; $nameChanged = false; $newName = $m->display_name;
        if (isset($input['display_name']) && trim($input['display_name']) !== '') { $newName = trim(mb_substr($input['display_name'], 0, 100)); $sets[] = 'display_name = ?'; $vals[] = $newName; $nameChanged = true; }
        if (array_key_exists('bio', $input)) { $sets[] = 'bio = ?'; $vals[] = trim(mb_substr($input['bio'] ?? '', 0, 500)); }
        if (array_key_exists('writing_style', $input)) { $sets[] = 'writing_style = ?'; $vals[] = trim(mb_substr($input['writing_style'] ?? '', 0, 500)); }
        if (isset($input['persona_type']) && in_array($input['persona_type'], ['motivator','questioner','expert','newbie','storyteller','challenger'])) { $sets[] = 'persona_type = ?'; $vals[] = $input['persona_type']; }
        if ($nameChanged || !empty($input['refresh_avatar'])) { $sets[] = 'avatar_url = ?'; $vals[] = $this->generateAvatar($newName, $this->guessGender($newName), $this->getUsedPortraits($wid)); }
        if (empty($sets)) { Response::error('Keine Aenderungen.', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE fake_community_members SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert.');
    }

    public function generate(): void
    {
        $wid = $this->wid();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $count = min(10, max(1, (int)($input['count'] ?? 5)));
        $credits = new CreditService(); $costPer = $credits->getCost('fake_member_generate', $wid);
        if (!$credits->webappHasCredits($wid, $costPer * $count)) { Response::error("Nicht genug Credits.", 402); return; }
        $cfg = $this->db->queryOne("SELECT autopost_topics, autopost_tone FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $existing = $this->db->query("SELECT display_name FROM fake_community_members WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 200", [$wid]);
        $existingNames = array_map(fn($m) => $m->display_name, $existing ?: []);
        $usedPortraits = $this->getUsedPortraits($wid);
        $sys = "Du generierst realistische deutsche Community-Mitglieder-Profile. Antworte NUR mit JSON-Array.\nCommunity-Themen: " . ($cfg->autopost_topics ?? 'allgemein') . "\nBereits vorhanden (NICHT wiederholen): " . implode(', ', array_slice($existingNames, 0, 50)) . "\nPersona-Typen: motivator, questioner, expert, newbie, storyteller, challenger\nGeneriere {$count} Profile. Jedes Profil:\n" . '{"name":"Vorname Nachname","persona":"typ","gender":"male|female","bio":"1-2 Saetze","writing_style":"Individueller Schreibstil","interests":"kommagetrennt","activity":"low|medium|high","time":"morning|afternoon|evening|mixed"}' . "\nWICHTIG: Jeder EINZIGARTIGER writing_style! Ca. 50/50 Geschlecht. Keine Duplikate! Verschiedene Nachnamen!";
        try {
            $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => "Generiere {$count} Profile als JSON-Array."]], $model, $wid, 0.9);
            $text = trim($r['content'] ?? '');
            if (preg_match('/\[.*\]/s', $text, $m)) $text = $m[0];
            $profiles = json_decode($text, true);
            if (!is_array($profiles)) { Response::error('KI-Antwort nicht parsbar.', 500); return; }
            $created = [];
            foreach ($profiles as $p) {
                if (empty($p['name']) || in_array($p['name'], $existingNames)) continue;
                $gender = in_array($p['gender'] ?? '', ['male','female']) ? $p['gender'] : $this->guessGender($p['name']);
                $avatarUrl = $this->generateAvatar($p['name'], $gender, $usedPortraits);
                if (preg_match('#portraits/(men|women)/(\d+)\.jpg#', $avatarUrl, $match)) $usedPortraits[$match[1]][] = (int)$match[2];
                $id = $this->db->insert("INSERT INTO fake_community_members (webapp_id, display_name, avatar_url, persona_type, bio, writing_style, interests, activity_level, preferred_time, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)", [$wid, $p['name'], $avatarUrl, in_array($p['persona'] ?? '', ['motivator','questioner','expert','newbie','storyteller','challenger']) ? $p['persona'] : 'motivator', $p['bio'] ?? '', $p['writing_style'] ?? '', $p['interests'] ?? '', in_array($p['activity'] ?? '', ['low','medium','high']) ? $p['activity'] : 'medium', in_array($p['time'] ?? '', ['morning','afternoon','evening','mixed']) ? $p['time'] : 'mixed']);
                try { $credits->deductWebapp($wid, 'fake_member_generate', "Fake Member: {$p['name']}"); } catch (\Throwable $e) {}
                $created[] = ['id' => $id, 'name' => $p['name'], 'persona' => $p['persona'] ?? 'motivator'];
                $existingNames[] = $p['name'];
            }
            Response::success(['created' => $created, 'count' => count($created), 'credits_used' => count($created) * $costPer]);
        } catch (\Throwable $e) { error_log("[FakeMember] generate: " . $e->getMessage()); Response::error('Fehler bei der Generierung.', 500); }
    }

    public function toggle(int $id): void
    {
        $wid = $this->wid();
        $m = $this->db->queryOne("SELECT id, is_active FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$m) { Response::error('Nicht gefunden.', 404); return; }
        $this->db->execute("UPDATE fake_community_members SET is_active = ? WHERE id = ?", [$m->is_active ? 0 : 1, $id]);
        Response::success(['is_active' => $m->is_active ? 0 : 1]);
    }

    public function destroy(int $id): void
    {
        $wid = $this->wid();
        $posts = $this->db->query("SELECT id FROM posts WHERE fake_member_id = ? AND webapp_id = ?", [$id, $wid]);
        if ($posts) { $pids = array_map(fn($p) => (int)$p->id, $posts); $ph = implode(',', array_fill(0, count($pids), '?')); $this->db->execute("DELETE FROM post_bookmarks WHERE post_id IN ({$ph})", $pids); $this->db->execute("DELETE FROM comments WHERE post_id IN ({$ph})", $pids); $this->db->execute("DELETE FROM likes WHERE post_id IN ({$ph})", $pids); $this->db->execute("DELETE FROM posts WHERE fake_member_id = ? AND webapp_id = ?", [$id, $wid]); }
        $fakeComments = $this->db->query("SELECT id, post_id FROM comments WHERE fake_member_id = ?", [$id]);
        if ($fakeComments) { $this->db->execute("DELETE FROM comments WHERE fake_member_id = ?", [$id]); foreach (array_unique(array_map(fn($c) => (int)$c->post_id, $fakeComments)) as $pid) { $this->db->execute("UPDATE posts SET comments_count = (SELECT COUNT(*) FROM comments WHERE post_id = ?) WHERE id = ?", [$pid, $pid]); } }
        $this->db->execute("DELETE FROM fake_member_activities WHERE fake_member_id = ? AND webapp_id = ?", [$id, $wid]);
        $this->db->execute("DELETE FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        Response::success(null, 'Gel&ouml;scht.');
    }

    public function deleteAll(): void
    {
        $wid = $this->wid();
        $posts = $this->db->query("SELECT id FROM posts WHERE fake_member_id IS NOT NULL AND webapp_id = ?", [$wid]);
        if ($posts) { $pids = array_map(fn($p) => (int)$p->id, $posts); $ph = implode(',', array_fill(0, count($pids), '?')); $this->db->execute("DELETE FROM post_bookmarks WHERE post_id IN ({$ph})", $pids); $this->db->execute("DELETE FROM comments WHERE post_id IN ({$ph})", $pids); $this->db->execute("DELETE FROM likes WHERE post_id IN ({$ph})", $pids); $this->db->execute("DELETE FROM posts WHERE fake_member_id IS NOT NULL AND webapp_id = ?", [$wid]); }
        $fakeIds = $this->db->query("SELECT id FROM fake_community_members WHERE webapp_id = ?", [$wid]);
        if ($fakeIds) { $ids = array_map(fn($f) => (int)$f->id, $fakeIds); $ph = implode(',', array_fill(0, count($ids), '?')); $ap = $this->db->query("SELECT DISTINCT post_id FROM comments WHERE fake_member_id IN ({$ph})", $ids); $this->db->execute("DELETE FROM comments WHERE fake_member_id IN ({$ph})", $ids); if ($ap) { foreach ($ap as $a) $this->db->execute("UPDATE posts SET comments_count = (SELECT COUNT(*) FROM comments WHERE post_id = ?) WHERE id = ?", [$a->post_id, $a->post_id]); } }
        $this->db->execute("DELETE FROM fake_member_activities WHERE webapp_id = ?", [$wid]);
        $this->db->execute("DELETE FROM fake_community_members WHERE webapp_id = ?", [$wid]);
        Response::success(null, 'Alle gel&ouml;scht.');
    }

    public function activities(): void { $wid = $this->wid(); $acts = $this->db->query("SELECT a.*, f.display_name, f.avatar_url FROM fake_member_activities a JOIN fake_community_members f ON f.id = a.fake_member_id WHERE a.webapp_id = ? ORDER BY a.created_at DESC LIMIT 50", [$wid]); Response::success(['activities' => $acts ?: []]); }
    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Auth', 401); exit; } return $u; }
    private function wid(): int { $u = $this->auth(); $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]); if (!$w) { Response::error('WebApp', 404); exit; } return (int)$w->id; }
}
