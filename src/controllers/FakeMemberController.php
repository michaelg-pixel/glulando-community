<?php
/**
 * glulando.de — Fake Community Members Controller v1.4
 * v1.4: + update() for bio/name/persona editing
 * v1.3: Realistic avatars (ui-avatars.com), no cartoon DiceBear
 * v1.2: + deleteAll endpoint
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class FakeMemberController
{
    private Database $db;
    private static array $COLORS = ['0ea5e9','6366f1','8b5cf6','ec4899','f59e0b','22c55e','14b8a6','ef4444','3b82f6','a855f7','06b6d4','d946ef','f97316','84cc16','10b981'];

    public function __construct() { $this->db = Database::getInstance(); }

    public function index(): void
    {
        $wid = $this->wid();
        $members = $this->db->query("SELECT * FROM fake_community_members WHERE webapp_id = ? ORDER BY is_active DESC, created_at DESC", [$wid]);
        $stats = $this->db->queryOne("SELECT COUNT(*) as total, SUM(is_active) as active FROM fake_community_members WHERE webapp_id = ?", [$wid]);
        $actCount = $this->db->queryOne("SELECT COUNT(*) as c FROM fake_member_activities WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        Response::success([
            'members' => $members ?: [],
            'total' => (int)($stats->total ?? 0),
            'active' => (int)($stats->active ?? 0),
            'activities_7d' => (int)($actCount->c ?? 0)
        ]);
    }

    public function getConfig(): void
    {
        $wid = $this->wid();
        $cfg = $this->db->queryOne("SELECT fake_members_enabled, fake_members_count, fake_members_auto_retire FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        Response::success(['config' => $cfg ?: ['fake_members_enabled' => 0, 'fake_members_count' => 5, 'fake_members_auto_retire' => 1]]);
    }

    public function saveConfig(): void
    {
        $wid = $this->wid();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $this->db->execute("UPDATE community_ai_config SET fake_members_enabled = ?, fake_members_count = ?, fake_members_auto_retire = ?, updated_at = NOW() WHERE webapp_id = ?", [
            (int)($input['fake_members_enabled'] ?? 0),
            min(200, max(1, (int)($input['fake_members_count'] ?? 5))),
            (int)($input['fake_members_auto_retire'] ?? 1),
            $wid
        ]);
        Response::success(null, 'Gespeichert.');
    }

    /** PATCH /admin/fake-members/{id} — Update name, bio, persona */
    public function update(int $id): void
    {
        $wid = $this->wid();
        $m = $this->db->queryOne("SELECT id, display_name FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$m) { Response::error('Nicht gefunden.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $sets = []; $vals = [];

        if (isset($input['display_name']) && trim($input['display_name']) !== '') {
            $name = trim(mb_substr($input['display_name'], 0, 100));
            $sets[] = 'display_name = ?'; $vals[] = $name;
            // Update avatar URL with new name
            $bg = self::$COLORS[array_rand(self::$COLORS)];
            $sets[] = 'avatar_url = ?';
            $vals[] = 'https://ui-avatars.com/api/?name=' . urlencode($name) . '&background=' . $bg . '&color=fff&size=128&bold=true&format=svg';
        }
        if (array_key_exists('bio', $input)) {
            $sets[] = 'bio = ?'; $vals[] = trim(mb_substr($input['bio'] ?? '', 0, 500));
        }
        if (isset($input['persona_type']) && in_array($input['persona_type'], ['motivator','questioner','expert','newbie','storyteller','challenger'])) {
            $sets[] = 'persona_type = ?'; $vals[] = $input['persona_type'];
        }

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
        $cfg = $this->db->queryOne("SELECT autopost_topics, autopost_tone FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $existing = $this->db->query("SELECT display_name FROM fake_community_members WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 200", [$wid]);
        $existingNames = array_map(fn($m) => $m->display_name, $existing ?: []);

        $sys = "Du generierst realistische deutsche Community-Mitglieder-Profile. Antworte NUR mit JSON-Array.\n"
            . "Community-Themen: " . ($cfg->autopost_topics ?? 'allgemein') . "\n"
            . "Bereits vorhanden (NICHT wiederholen): " . implode(', ', array_slice($existingNames, 0, 50)) . "\n"
            . "Persona-Typen: motivator, questioner, expert, newbie, storyteller, challenger\n"
            . "Generiere {$count} Profile. Jedes Profil:\n"
            . '{"name":"Vorname Nachname","persona":"typ","bio":"1-2 Saetze","interests":"kommagetrennt","activity":"low|medium|high","time":"morning|afternoon|evening|mixed"}'
            . "\nNatuerliche deutsche Namen, diverse Altersgruppen, realistische Bios passend zum Thema. Keine Duplikate!";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => "Generiere {$count} Community-Member-Profile als JSON-Array."]], $model, $wid, 0.9);
            $text = trim($r['content'] ?? '');
            if (preg_match('/\[.*\]/s', $text, $m)) $text = $m[0];
            $profiles = json_decode($text, true);
            if (!is_array($profiles)) { Response::error('KI-Antwort konnte nicht geparst werden.', 500); return; }

            $created = [];
            foreach ($profiles as $p) {
                if (empty($p['name'])) continue;
                if (in_array($p['name'], $existingNames)) continue;
                $bg = self::$COLORS[array_rand(self::$COLORS)];
                $avatarUrl = 'https://ui-avatars.com/api/?name=' . urlencode($p['name']) . '&background=' . $bg . '&color=fff&size=128&bold=true&format=svg';
                $id = $this->db->insert("INSERT INTO fake_community_members (webapp_id, display_name, avatar_url, persona_type, bio, interests, activity_level, preferred_time, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)", [
                    $wid, $p['name'], $avatarUrl,
                    in_array($p['persona'] ?? '', ['motivator','questioner','expert','newbie','storyteller','challenger']) ? $p['persona'] : 'motivator',
                    $p['bio'] ?? '', $p['interests'] ?? '',
                    in_array($p['activity'] ?? '', ['low','medium','high']) ? $p['activity'] : 'medium',
                    in_array($p['time'] ?? '', ['morning','afternoon','evening','mixed']) ? $p['time'] : 'mixed'
                ]);
                $created[] = ['id' => $id, 'name' => $p['name'], 'persona' => $p['persona'] ?? 'motivator'];
                $existingNames[] = $p['name'];
            }
            Response::success(['created' => $created, 'count' => count($created)]);
        } catch (\Throwable $e) {
            error_log("[FakeMember] generate: " . $e->getMessage());
            Response::error('Fehler bei der Generierung.', 500);
        }
    }

    public function toggle(int $id): void
    {
        $wid = $this->wid();
        $m = $this->db->queryOne("SELECT id, is_active FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$m) { Response::error('Nicht gefunden.', 404); return; }
        $new = $m->is_active ? 0 : 1;
        $this->db->execute("UPDATE fake_community_members SET is_active = ? WHERE id = ?", [$new, $id]);
        Response::success(['is_active' => $new]);
    }

    public function destroy(int $id): void
    {
        $wid = $this->wid();
        $this->db->execute("DELETE FROM fake_community_members WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        Response::success(null, 'Gel&ouml;scht.');
    }

    public function deleteAll(): void
    {
        $wid = $this->wid();
        $this->db->execute("DELETE FROM fake_member_activities WHERE webapp_id = ?", [$wid]);
        $this->db->execute("DELETE FROM fake_community_members WHERE webapp_id = ?", [$wid]);
        Response::success(null, 'Alle Fake Members gel&ouml;scht.');
    }

    public function activities(): void
    {
        $wid = $this->wid();
        $acts = $this->db->query("SELECT a.*, f.display_name, f.avatar_url FROM fake_member_activities a JOIN fake_community_members f ON f.id = a.fake_member_id WHERE a.webapp_id = ? ORDER BY a.created_at DESC LIMIT 50", [$wid]);
        Response::success(['activities' => $acts ?: []]);
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Auth', 401); exit; } return $u; }
    private function wid(): int { $u = $this->auth(); $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]); if (!$w) { Response::error('WebApp', 404); exit; } return (int)$w->id; }
}
