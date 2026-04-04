<?php
/**
 * glulando.de — PremiumSpaceContentEngine v1.0
 * Automatische KI-Content-Erstellung fuer kostenpflichtige Spaces.
 * - Generiert hochwertige Text-Posts zum Space-Thema
 * - Optional: KI-Video (Reel) zum Thema erstellen + zu Bunny hochladen
 * - Laeuft als hourly Cron, max 1 Post pro Space pro Tag
 * - Postet als Admin/Coach
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class PremiumSpaceContentEngine
{
    private Database $db;
    private const MAX_POSTS_PER_DAY = 2;
    private const VIDEO_CHANCE = 30; // 30% Chance auf Video-Post

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        $stats = ['text_posts' => 0, 'video_posts' => 0, 'skipped' => 0];

        $spaces = $this->db->query(
            "SELECT s.*, w.id as webapp_id, w.name as webapp_name, w.subdomain
             FROM community_spaces s
             JOIN webapps w ON w.id = s.webapp_id
             WHERE s.access_type IN ('paid','credits')
               AND s.status = 'active' AND s.is_archived = 0 AND w.status = 'active'"
        );

        foreach ($spaces as $space) {
            $wid = (int)$space->webapp_id;
            $sid = (int)$space->id;

            // Max-Posts pro Tag pruefen
            $todayCount = $this->db->queryOne(
                "SELECT COUNT(*) as c FROM posts WHERE space_id = ? AND webapp_id = ? AND is_ai_generated = 1
                 AND created_at > CURDATE()",
                [$sid, $wid]
            );
            if ((int)($todayCount->c ?? 0) >= self::MAX_POSTS_PER_DAY) {
                $stats['skipped']++;
                continue;
            }

            // Nur posten zwischen 8-21 Uhr (Berlin)
            $hour = (int)(new \DateTime('now', new \DateTimeZone('Europe/Berlin')))->format('H');
            if ($hour < 8 || $hour > 21) { $stats['skipped']++; continue; }

            // 50% Chance pro Stunde, damit nicht jede Stunde gepostet wird
            if (rand(1, 100) > 50) { $stats['skipped']++; continue; }

            $adminId = $this->getAdminId($wid);
            if (!$adminId) { $stats['skipped']++; continue; }

            // Video oder Text?
            $doVideo = rand(1, 100) <= self::VIDEO_CHANCE;
            if ($doVideo) {
                $ok = $this->createVideoPost($wid, $sid, $space, $adminId);
                if ($ok) { $stats['video_posts']++; continue; }
                // Fallback auf Text wenn Video fehlschlaegt
            }

            $ok = $this->createTextPost($wid, $sid, $space, $adminId);
            if ($ok) $stats['text_posts']++;
            else $stats['skipped']++;
        }

        return $stats;
    }

    private function createTextPost(int $wid, int $sid, object $space, int $adminId): bool
    {
        $topic = $this->buildTopicContext($space);
        $recent = $this->getRecentTopics($wid, $sid);
        $admin = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$adminId]);
        $coach = $admin->first_name ?: $admin->name ?: 'Coach';

        $sys = "Du bist {$coach}, der Experte und Coach im Premium-Space \"{$space->name}\".\n"
            . "THEMA: {$topic}\n"
            . "AUFGABE: Erstelle einen WERTVOLLEN Premium-Post, der echten Mehrwert liefert.\n\n"
            . "Der Post MUSS eines davon enthalten:\n"
            . "- Konkreter Praxis-Tipp mit Schritt-fuer-Schritt-Anleitung\n"
            . "- Fallstudie oder echtes Beispiel mit Zahlen\n"
            . "- Exklusive Strategie die nicht oeffentlich bekannt ist\n"
            . "- Checkliste oder Framework das sofort anwendbar ist\n"
            . "- Analyse eines aktuellen Trends im Themenbereich\n\n"
            . "REGELN:\n"
            . "- 150-400 Woerter. Tiefgehend, nicht oberflaechlich.\n"
            . "- Starte mit einer provokanten These oder ueberraschenden Erkenntnis.\n"
            . "- Mindestens 1 konkretes Beispiel oder Zahl.\n"
            . "- Schliesse mit einer Frage an die Community.\n"
            . "- Duzen. Kein Marketing-Blabla. Max 2 Emojis. Kein Markdown.\n"
            . "- Schreibe wie ein erfahrener Mentor, nicht wie ChatGPT.\n"
            . ($recent ? "\nNICHT WIEDERHOLEN (letzte Posts):\n{$recent}" : '');

        $content = $this->generateAi($wid, $sys, "Erstelle den Premium-Post. Thema: {$space->name}");
        if (!$content || mb_strlen($content) < 100) return false;

        $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, space_id, is_ai_generated, moderation_status, quality_score, likes_count, comments_count, is_pinned, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, 1, 'approved', 8, 0, 0, 0, NOW(), NOW())",
            [$wid, $adminId, $content, $sid]
        );

        error_log("[PremiumContent] Text-Post in Space '{$space->name}' (wid={$wid})");
        return true;
    }

    private function createVideoPost(int $wid, int $sid, object $space, int $adminId): bool
    {
        try {
            $reel = new ReelGeneratorService($wid, $adminId);
            $topic = trim($space->name . ' — ' . ($space->description ?: ''));
            $result = $reel->generate([
                'topic' => $topic,
                'format' => 'reel',
                'duration' => 30,
                'style' => 'educational',
                'language' => 'de',
            ]);

            if (!$result['success'] || empty($result['video_file'])) return false;

            // Video zu Bunny hochladen
            $videoUrl = null;
            $bunny = BunnyService::fromWebApp($wid);
            if ($bunny) {
                $upload = $bunny->uploadFile($result['video_file'], "Premium: {$space->name} — " . date('d.m.Y'));
                if ($upload['success']) {
                    $videoUrl = $upload['stream_url'] ?? $upload['embed_url'] ?? null;
                }
            }

            // Fallback: Lokale URL
            if (!$videoUrl && !empty($result['video_url'])) {
                $videoUrl = $result['video_url'];
            }

            if (!$videoUrl) return false;

            // Post-Text zum Video
            $script = $result['script'] ?? [];
            $caption = $script['caption'] ?? '';
            $hook = $script['hook'] ?? '';
            $text = $hook ?: $caption ?: "Neues Video zum Thema: {$space->name}";
            if ($caption && $hook && $caption !== $hook) $text = "{$hook}\n\n{$caption}";
            $hashtags = $script['hashtags'] ?? [];
            if (!empty($hashtags)) $text .= "\n\n" . implode(' ', array_slice($hashtags, 0, 3));

            $this->db->insert(
                "INSERT INTO posts (webapp_id, user_id, content, space_id, media_url, media_type, is_ai_generated, moderation_status, quality_score, likes_count, comments_count, is_pinned, created_at, last_activity_at)
                 VALUES (?, ?, ?, ?, ?, 'video', 1, 'approved', 9, 0, 0, 0, NOW(), NOW())",
                [$wid, $adminId, $text, $sid, $videoUrl]
            );

            // Lokale Datei aufraeumen
            if (!empty($result['video_file']) && file_exists($result['video_file'])) {
                @unlink($result['video_file']);
            }

            error_log("[PremiumContent] Video-Post in Space '{$space->name}' (wid={$wid})");
            return true;
        } catch (\Throwable $e) {
            error_log("[PremiumContent] Video Error: " . $e->getMessage());
            return false;
        }
    }

    private function buildTopicContext(object $space): string
    {
        $parts = [$space->name];
        if ($space->description) $parts[] = $space->description;
        if ($space->teaser_text) $parts[] = $space->teaser_text;
        $benefits = $space->teaser_benefits ? json_decode($space->teaser_benefits, true) : [];
        if (!empty($benefits)) $parts[] = "Vorteile: " . implode(', ', $benefits);
        return implode('. ', $parts);
    }

    private function getRecentTopics(int $wid, int $sid): string
    {
        $recent = $this->db->query(
            "SELECT LEFT(content, 80) as preview FROM posts WHERE webapp_id = ? AND space_id = ?
             ORDER BY created_at DESC LIMIT 5",
            [$wid, $sid]
        );
        if (empty($recent)) return '';
        return implode("\n", array_map(fn($p) => "- {$p->preview}", $recent));
    }

    private function generateAi(int $wid, string $sys, string $userMsg): ?string
    {
        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'content');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => $userMsg]], $model, $wid, 0.85, 600);
            $t = trim($r['content'] ?? '');
            return !empty($t) ? $t : null;
        } catch (\Throwable $e) {
            error_log("[PremiumContent] AI Error: " . $e->getMessage());
            return null;
        }
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$wid]
        );
        return $a ? (int)$a->id : null;
    }
}
