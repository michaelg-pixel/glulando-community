<?php
/**
 * glulando.de — Community AutoPost Controller v2.0
 * v2.0: + RAG immer aktiv (auch ohne Topic), + Webinare/VSLs als Kontext,
 *       + Push-Benachrichtigung an alle Members nach AutoPost
 * v1.0: KI generiert automatisch Community-Posts
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\PushService;

class CommunityAutoPostController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /admin/community-autopost/config */
    public function getConfig(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $cfg = $this->db->queryOne("SELECT autopost_enabled, autopost_frequency, autopost_days, autopost_time, autopost_tone, autopost_topics, autopost_use_courses, autopost_use_products, autopost_last_run FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        Response::success(['config' => $cfg ? (array)$cfg : [
            'autopost_enabled'=>0,'autopost_frequency'=>3,'autopost_days'=>'1,3,5',
            'autopost_time'=>'09:00','autopost_tone'=>'','autopost_topics'=>'',
            'autopost_use_courses'=>1,'autopost_use_products'=>1,'autopost_last_run'=>null
        ]]);
    }

    /** POST /admin/community-autopost/config */
    public function saveConfig(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $fields = ['autopost_enabled','autopost_frequency','autopost_days','autopost_time','autopost_tone','autopost_topics','autopost_use_courses','autopost_use_products'];
        $existing = $this->db->queryOne("SELECT id FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        if ($existing) {
            $sets = []; $vals = [];
            foreach ($fields as $f) { if (array_key_exists($f, $input)) { $sets[] = "$f = ?"; $vals[] = $input[$f]; } }
            if (!empty($sets)) { $vals[] = $wid; $this->db->execute("UPDATE community_ai_config SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE webapp_id = ?", $vals); }
        } else {
            $this->db->insert("INSERT INTO community_ai_config (webapp_id, enabled, autopost_enabled, autopost_frequency, autopost_days, autopost_time, autopost_tone, autopost_topics, autopost_use_courses, autopost_use_products, created_at) VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?, NOW())", [
                $wid, $input['autopost_enabled']??0, $input['autopost_frequency']??3,
                $input['autopost_days']??'1,3,5', $input['autopost_time']??'09:00',
                $input['autopost_tone']??'', $input['autopost_topics']??'',
                $input['autopost_use_courses']??1, $input['autopost_use_products']??1
            ]);
        }
        Response::success(null, 'AutoPost-Einstellungen gespeichert.');
    }

    /** POST /admin/community-autopost/preview */
    public function preview(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $post = $this->generatePost($wid, trim($input['topic'] ?? ''));
        if (!$post) { Response::error('KI konnte keinen Post generieren.', 500); return; }
        Response::success(['content' => $post]);
    }

    /** POST /admin/community-autopost/generate */
    public function generate(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $count = min(7, max(1, (int)($input['count'] ?? 3)));
        $posts = [];
        for ($i = 0; $i < $count; $i++) {
            $content = $this->generatePost($wid, '', $posts);
            if ($content) $posts[] = $content;
        }
        if (empty($posts)) { Response::error('KI konnte keine Posts generieren.', 500); return; }
        $adminId = $this->getAdminId($wid);
        $cfg = $this->db->queryOne("SELECT autopost_days, autopost_time FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $days = $cfg ? explode(',', $cfg->autopost_days) : [1,3,5];
        $time = $cfg->autopost_time ?? '09:00';
        $scheduled = $this->scheduleOnDays($posts, $days, $time);
        $ids = [];
        foreach ($scheduled as $item) {
            $id = $this->db->insert(
                "INSERT INTO scheduled_posts (webapp_id, user_id, content, status, scheduled_at, created_at) VALUES (?, ?, ?, 'scheduled', ?, NOW())",
                [$wid, $adminId, $item['content'], $item['date']]
            );
            $ids[] = ['id' => $id, 'content' => mb_substr($item['content'], 0, 100), 'scheduled_at' => $item['date']];
        }
        $this->db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [$wid]);
        Response::success(['posts' => $ids, 'count' => count($ids)], count($ids) . ' Posts geplant.');
    }

    /** Cron: Wird stuendlich aufgerufen */
    public static function cronAutoPost(): int
    {
        $db = Database::getInstance();
        $configs = $db->query("SELECT c.webapp_id, c.autopost_frequency, c.autopost_days, c.autopost_time, c.autopost_last_run FROM community_ai_config c WHERE c.autopost_enabled = 1 AND c.autopost_frequency > 0");
        if (empty($configs)) return 0;
        $now = new \DateTime(); $today = (int)$now->format('N');
        $currentHour = (int)$now->format('H');
        $count = 0;
        foreach ($configs as $cfg) {
            $days = array_map('intval', explode(',', $cfg->autopost_days ?: '1,3,5'));
            if (!in_array($today, $days)) continue;
            $postHour = (int)substr($cfg->autopost_time ?: '09:00', 0, 2);
            if ($currentHour !== $postHour) continue;
            if ($cfg->autopost_last_run) {
                $lastRun = new \DateTime($cfg->autopost_last_run);
                if ($lastRun->format('Y-m-d') === $now->format('Y-m-d')) continue;
            }
            $ctrl = new self();
            $content = $ctrl->generatePost((int)$cfg->webapp_id);
            if (!$content) continue;
            $adminId = $ctrl->getAdminId((int)$cfg->webapp_id);
            if (!$adminId) continue;
            $postId = $db->insert("INSERT INTO posts (webapp_id, user_id, content, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, 0, 0, 0, NOW())", [(int)$cfg->webapp_id, $adminId, $content]);
            $db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [(int)$cfg->webapp_id]);
            // v2.0: Push an alle Members
            self::notifyMembers((int)$cfg->webapp_id, $content, $adminId);
            $count++;
            error_log("[AutoPost] Post #{$postId} fuer webapp {$cfg->webapp_id}");
        }
        return $count;
    }

    /** v2.0: Push-Benachrichtigung an alle Members senden */
    private static function notifyMembers(int $wid, string $postContent, int $adminId): void
    {
        try {
            $db = Database::getInstance();
            $admin = $db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$adminId]);
            $coachName = $admin ? ($admin->first_name ?: $admin->name) : 'Coach';
            $preview = mb_substr(strip_tags($postContent), 0, 80);
            if (mb_strlen($postContent) > 80) $preview .= '...';
            $push = new PushService();
            $push->sendToWebApp($wid, [
                'title' => "{$coachName} hat etwas gepostet",
                'body'  => $preview,
                'url'   => '/dashboard',
                'tag'   => 'autopost-' . date('Ymd'),
            ]);
        } catch (\Throwable $e) {
            error_log("[AutoPost] Push error: " . $e->getMessage());
        }
    }

    private function generatePost(int $wid, string $topic = '', array $existingPosts = []): ?string
    {
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $context = [];

        // 1) Letzte Posts (Duplikat-Vermeidung)
        $recent = $this->db->query("SELECT content FROM posts WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 10", [$wid]);
        $recentTexts = array_map(fn($p) => mb_substr($p->content, 0, 80), $recent ?: []);
        if (!empty($recentTexts)) $context[] = "LETZTE POSTS (NICHT wiederholen):\n- " . implode("\n- ", $recentTexts);
        if (!empty($existingPosts)) $context[] = "BEREITS GENERIERT (NICHT wiederholen):\n- " . implode("\n- ", array_map(fn($p) => mb_substr($p, 0, 80), $existingPosts));

        // 2) Kurse
        if (!$cfg || $cfg->autopost_use_courses) {
            $courses = $this->db->query("SELECT title, description FROM courses WHERE webapp_id = ? AND status = 'published' LIMIT 5", [$wid]);
            if (!empty($courses)) $context[] = "DEINE KURSE (empfehle wenn passend):\n" . implode("\n", array_map(fn($c) => "- {$c->title}: " . mb_substr($c->description ?? '', 0, 80), $courses));
        }

        // 3) Webinare
        $webinars = $this->db->query("SELECT title, description FROM webinars WHERE webapp_id = ? AND status IN ('active','published','live') LIMIT 5", [$wid]);
        if (!empty($webinars)) $context[] = "DEINE WEBINARE (empfehle wenn thematisch passend):\n" . implode("\n", array_map(fn($w) => "- {$w->title}: " . mb_substr($w->description ?? '', 0, 80), $webinars));

        // 4) VSLs
        $vsls = $this->db->query("SELECT title, description FROM vsls WHERE webapp_id = ? AND status IN ('active','published') LIMIT 5", [$wid]);
        if (!empty($vsls)) $context[] = "DEINE VIDEOS/VSLs (empfehle wenn passend):\n" . implode("\n", array_map(fn($v) => "- {$v->title}: " . mb_substr($v->description ?? '', 0, 80), $vsls));

        // 5) Produkte
        if (!$cfg || $cfg->autopost_use_products) {
            $products = $this->db->query("SELECT name, description FROM product_catalog WHERE webapp_id = ? AND active = 1 LIMIT 5", [$wid]);
            if (!empty($products)) $context[] = "DEINE PRODUKTE (empfehle wenn passend):\n" . implode("\n", array_map(fn($p) => "- {$p->name}: " . mb_substr($p->description ?? '', 0, 60), $products));
        }

        // 6) RAG — v2.0: IMMER aktiv, nicht nur bei Topic
        if (!$cfg || $cfg->use_rag) {
            try {
                $rag = new RagService();
                $ragQuery = $topic ?: $this->pickRagQuery($cfg);
                $chunks = $rag->retrieve($wid, $ragQuery);
                if (!empty($chunks)) $context[] = "DEIN EXPERTENWISSEN (nutze als Grundlage):\n" . $rag->buildContextBlock($chunks);
            } catch (\Throwable $e) { error_log("[AutoPost] RAG: " . $e->getMessage()); }
        }

        // 7) Member-Aktivitaet als Kontext
        $activeMembers = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'member' AND last_login_at > DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        $totalMembers = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'member'", [$wid]);
        if ($totalMembers && (int)$totalMembers->cnt > 0) {
            $context[] = "COMMUNITY-STATUS: {$totalMembers->cnt} Members, davon {$activeMembers->cnt} in letzten 7 Tagen aktiv.";
        }

        // Topic-Hinweis
        $topicHint = '';
        if ($topic) { $topicHint = "THEMA: {$topic}"; }
        elseif ($cfg && !empty($cfg->autopost_topics)) {
            $topics = json_decode($cfg->autopost_topics, true) ?: explode(',', $cfg->autopost_topics);
            if (!empty($topics)) $topicHint = "THEMA (waehle eins): " . implode(', ', array_map('trim', $topics));
        }

        // Coach-Name
        $admin = $this->db->queryOne("SELECT first_name, name FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'admin' LIMIT 1", [$wid]);
        $coachName = $admin->first_name ?: $admin->name ?: 'Coach';
        $tone = ($cfg && !empty($cfg->autopost_tone)) ? $cfg->autopost_tone : 'motivierend, authentisch, nahbar';

        $sys = "Du bist {$coachName}, Coach einer Online-Community. Schreibe einen Community-Post.\n\n" .
            "TONALITAET: {$tone}\n" .
            ($topicHint ? "{$topicHint}\n" : '') .
            implode("\n\n", $context) .
            "\n\nREGELN:\n" .
            "- 3-8 Saetze, authentisch, Duzen\n" .
            "- Nutze dein Expertenwissen aus dem RAG wenn vorhanden\n" .
            "- Wenn ein Kurs, Webinar oder VSL thematisch passt, erwaehne es natuerlich (kein harter Verkauf, eher: 'Uebrigens, in meinem Kurs XY gehe ich genauer darauf ein')\n" .
            "- Frage am Ende die Engagement foerdert\n" .
            "- 1-3 passende Hashtags\n" .
            "- KEIN Marketing-Sprech, keine Emojis am Anfang\n" .
            "- Abwechslungsreich: Tipps, Erfahrungen, Fragen, Challenges, Motivation\n" .
            "- NUR den Post-Text, sonst nichts.";

        try {
            $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
            $result = $ai->chat($sys, [['role'=>'user','content'=>'Schreibe jetzt einen neuen Community-Post.']], $model, $wid, 0.9);
            $text = trim($result['content'] ?? '');
            return !empty($text) ? $text : null;
        } catch (\Throwable $e) { error_log("[AutoPost] AI Error: " . $e->getMessage()); return null; }
    }

    /** v2.0: Intelligenter RAG-Query wenn kein Topic angegeben */
    private function pickRagQuery(?object $cfg): string
    {
        $queries = ['Tipps fuer Erfolg', 'Motivation und Durchhaltevermoegen', 'Haeufige Fehler vermeiden', 'Mindset fuer Wachstum', 'Produktivitaet steigern'];
        if ($cfg && !empty($cfg->autopost_topics)) {
            $topics = json_decode($cfg->autopost_topics, true) ?: explode(',', $cfg->autopost_topics);
            if (!empty($topics)) $queries = array_map('trim', $topics);
        }
        return $queries[array_rand($queries)];
    }

    private function scheduleOnDays(array $posts, array $days, string $time): array
    {
        $result = []; $date = new \DateTime('tomorrow'); $idx = 0;
        for ($i = 0; $i < 30 && $idx < count($posts); $i++) {
            if (in_array((int)$date->format('N'), $days)) {
                $result[] = ['content' => $posts[$idx], 'date' => $date->format('Y-m-d') . ' ' . $time . ':00'];
                $idx++;
            }
            $date->modify('+1 day');
        }
        return $result;
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]);
        return $a ? (int)$a->id : null;
    }
    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webappId(object $user): int { $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine WebApp.', 404); exit; } return (int)$w->id; }
}
