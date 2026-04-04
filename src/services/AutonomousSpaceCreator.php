<?php
/**
 * glulando.de — AutonomousSpaceCreator v1.0
 * KI erkennt Themen-Chancen und erstellt selbststaendig Paid Spaces.
 *
 * Pipeline: Signal-Erkennung → KI-Analyse → Space erstellen → Erst-Befuellung → Ankuendigung
 *
 * Safeguards: Min 10 Members, Max 5 Paid Spaces, Cooldown 7 Tage, Min 3 Free Spaces
 * Laeuft als daily Cron.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class AutonomousSpaceCreator
{
    private Database $db;
    private const MIN_MEMBERS = 10;
    private const MAX_PAID_SPACES = 5;
    private const COOLDOWN_DAYS = 7;
    private const INITIAL_POSTS = 4;

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        $stats = ['analyzed' => 0, 'created' => 0, 'skipped' => 0];

        $webapps = $this->db->query(
            "SELECT w.id, w.name, w.subdomain, w.niche,
                    (SELECT COUNT(*) FROM users u2 WHERE u2.tenant_id = w.tenant_id AND u2.role = 'member') as member_count,
                    (SELECT COUNT(*) FROM community_spaces WHERE webapp_id = w.id AND status = 'active') as space_count,
                    (SELECT COUNT(*) FROM community_spaces WHERE webapp_id = w.id AND access_type IN ('paid','credits') AND status = 'active') as paid_count
             FROM webapps w
             WHERE w.status = 'active'
               AND EXISTS (SELECT 1 FROM community_ai_config c WHERE c.webapp_id = w.id AND c.enabled = 1)"
        );

        foreach ($webapps as $wa) {
            $wid = (int)$wa->id;
            $stats['analyzed']++;

            // Safeguards
            if ((int)$wa->member_count < self::MIN_MEMBERS) { $stats['skipped']++; continue; }
            if ((int)$wa->paid_count >= self::MAX_PAID_SPACES) { $stats['skipped']++; continue; }
            if ((int)$wa->space_count < 3) { $stats['skipped']++; continue; }

            // Cooldown: Kein neuer Space in letzten 7 Tagen
            $recent = $this->db->queryOne(
                "SELECT id FROM space_auto_proposals WHERE webapp_id = ? AND status = 'created'
                 AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)",
                [$wid, self::COOLDOWN_DAYS]
            );
            if ($recent) { $stats['skipped']++; continue; }

            $signals = $this->collectSignals($wid);
            if (empty($signals['topics'])) { $stats['skipped']++; continue; }

            $opportunity = $this->analyzeOpportunity($wid, $wa, $signals);
            if (!$opportunity) { $stats['skipped']++; continue; }

            $spaceId = $this->createSpace($wid, $opportunity, $signals);
            if ($spaceId) {
                $this->fillInitialContent($wid, $spaceId, $opportunity);
                $this->announceInFeed($wid, $spaceId, $opportunity);
                $stats['created']++;
            } else {
                $stats['skipped']++;
            }
        }

        return $stats;
    }

    private function collectSignals(int $wid): array
    {
        $signals = ['topics' => [], 'pain_points' => [], 'frequent_questions' => [], 'hot_themes' => []];

        // 1. Trending Themen aus Posts + Kommentaren (letzte 14 Tage)
        $posts = $this->db->query(
            "SELECT content FROM posts WHERE webapp_id = ? AND space_id IS NULL
             AND created_at > DATE_SUB(NOW(), INTERVAL 14 DAY) AND content IS NOT NULL
             ORDER BY (comments_count + likes_count) DESC LIMIT 30",
            [$wid]
        );
        $postTexts = array_map(fn($p) => mb_substr($p->content, 0, 200), $posts);

        // 2. Kommentare mit Fragen
        $questions = $this->db->query(
            "SELECT c.content FROM comments c JOIN posts p ON p.id = c.post_id
             WHERE p.webapp_id = ? AND c.content LIKE '%?%'
             AND c.created_at > DATE_SUB(NOW(), INTERVAL 14 DAY)
             ORDER BY c.created_at DESC LIMIT 20",
            [$wid]
        );
        $signals['frequent_questions'] = array_map(fn($q) => mb_substr($q->content, 0, 150), $questions);

        // 3. Coach-Memory — was Members beschaeftigt
        $memories = $this->db->query(
            "SELECT memory_key, memory_value FROM coach_memory WHERE webapp_id = ?
             AND memory_key IN ('goals','interests','struggles','pain_points','topics')
             ORDER BY updated_at DESC LIMIT 30",
            [$wid]
        );
        foreach ($memories as $m) $signals['pain_points'][] = $m->memory_value;

        // 4. Existierende Spaces — was ist schon abgedeckt
        $existing = $this->db->query(
            "SELECT name, description FROM community_spaces WHERE webapp_id = ? AND status = 'active'",
            [$wid]
        );
        $signals['existing_spaces'] = array_map(fn($s) => $s->name . ': ' . ($s->description ?: ''), $existing);

        // 5. Engagement-Hotspots — welche Posts explodierten
        $hot = $this->db->query(
            "SELECT content, comments_count, likes_count FROM posts
             WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             AND (comments_count >= 3 OR likes_count >= 3)
             ORDER BY (comments_count + likes_count) DESC LIMIT 10",
            [$wid]
        );
        $signals['hot_themes'] = array_map(fn($p) => mb_substr($p->content, 0, 120) . " ({$p->comments_count}C/{$p->likes_count}L)", $hot);

        $signals['topics'] = array_merge($postTexts, $signals['frequent_questions']);
        return $signals;
    }

    private function analyzeOpportunity(int $wid, object $wa, array $signals): ?array
    {
        $niche = $wa->niche ?: $wa->name;
        $existingList = implode("\n", $signals['existing_spaces'] ?? []);
        $questionsBlock = implode("\n", array_slice($signals['frequent_questions'], 0, 10));
        $painBlock = implode("\n", array_slice($signals['pain_points'], 0, 10));
        $hotBlock = implode("\n", array_slice($signals['hot_themes'], 0, 5));
        $memberCount = (int)$wa->member_count;

        $sys = "Du bist ein Business-Stratege fuer Online-Communities.\n"
            . "Analysiere die Signale und entscheide: Lohnt sich ein NEUER kostenpflichtiger Space?\n\n"
            . "Community: \"{$wa->name}\" (Nische: {$niche}, {$memberCount} Members)\n\n"
            . "BEREITS EXISTIERENDE SPACES:\n{$existingList}\n\n"
            . "HAEUFIGE FRAGEN (letzte 14 Tage):\n{$questionsBlock}\n\n"
            . "MEMBER-PROBLEME (Coach-Memory):\n{$painBlock}\n\n"
            . "HIGH-ENGAGEMENT POSTS:\n{$hotBlock}\n\n"
            . "ENTSCHEIDUNGSKRITERIEN:\n"
            . "- Gibt es ein KLARES Themen-Cluster das KEIN existierender Space abdeckt?\n"
            . "- Haben mindestens 3+ Members dieses Thema angesprochen?\n"
            . "- Ist das Thema SPEZIFISCH genug fuer Premium-Content?\n"
            . "- Wuerde jemand dafuer bezahlen?\n\n"
            . "Antworte NUR mit JSON:\n"
            . "{\"create\": true/false, \"name\": \"...\", \"description\": \"...\", "
            . "\"teaser_text\": \"...\", \"benefits\": [\"...\",\"...\",\"...\"], "
            . "\"price_eur\": 9.99, \"interval\": \"monthly\", \"icon\": \"emoji\", "
            . "\"reasoning\": \"Warum diese Entscheidung\", \"confidence\": 0.8}\n\n"
            . "WENN NEIN: {\"create\": false, \"reasoning\": \"Warum nicht\"}\n"
            . "Preis-Richtlinie: 4.99-29.99 EUR/Monat je nach Tiefe. Einmalig: 19-99 EUR.";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'content');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => 'Analysiere und entscheide.']], $model, $wid, 0.7, 500);
            $text = trim($r['content'] ?? '');
            $text = preg_replace('/```json\s*|\s*```/', '', $text);
            $data = json_decode($text, true);

            if (!$data || !isset($data['create'])) return null;
            if (!$data['create']) {
                $this->db->insert(
                    "INSERT INTO space_auto_proposals (webapp_id, status, proposed_name, reasoning, created_at) VALUES (?, 'rejected', '', ?, NOW())",
                    [$wid, $data['reasoning'] ?? 'Kein Bedarf erkannt']
                );
                error_log("[AutoSpaceCreator] Rejected: wid={$wid} — " . ($data['reasoning'] ?? ''));
                return null;
            }

            if (empty($data['name']) || ($data['confidence'] ?? 0) < 0.6) return null;
            return $data;
        } catch (\Throwable $e) {
            error_log("[AutoSpaceCreator] AI Error: " . $e->getMessage());
            return null;
        }
    }

    private function createSpace(int $wid, array $opp, array $signals): ?int
    {
        $name = trim($opp['name'] ?? '');
        if (!$name) return null;

        // Duplikat-Check
        $exists = $this->db->queryOne(
            "SELECT id FROM community_spaces WHERE webapp_id = ? AND LOWER(name) = LOWER(?)",
            [$wid, $name]
        );
        if ($exists) return null;

        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-')) ?: 'premium-' . time();
        $benefits = isset($opp['benefits']) && is_array($opp['benefits']) ? json_encode($opp['benefits']) : null;
        $price = max(0, (float)($opp['price_eur'] ?? 9.99));
        $interval = in_array($opp['interval'] ?? '', ['once','monthly','yearly']) ? $opp['interval'] : 'monthly';

        $spaceId = $this->db->insert(
            "INSERT INTO community_spaces (webapp_id, name, slug, description, teaser_text, teaser_benefits,
                    icon, color, access_type, price_eur, price_interval, quality_ai_check, sort_order, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, '#F59E0B', 'paid', ?, ?, 1, 99, 'active')",
            [$wid, $name, $slug, $opp['description'] ?? '', $opp['teaser_text'] ?? '', $benefits,
             $opp['icon'] ?? "\xF0\x9F\x92\x8E", $price, $interval]
        );

        if (!$spaceId) return null;

        $this->db->insert(
            "INSERT INTO space_auto_proposals (webapp_id, status, proposed_name, proposed_description, proposed_price, proposed_interval, signals, reasoning, created_space_id, created_at)
             VALUES (?, 'created', ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$wid, $name, $opp['description'] ?? '', $price, $interval,
             json_encode(array_map(fn($v) => is_array($v) ? array_slice($v, 0, 5) : $v, $signals)),
             $opp['reasoning'] ?? '', $spaceId]
        );

        error_log("[AutoSpaceCreator] CREATED: '{$name}' (wid={$wid}, space={$spaceId}, {$price}EUR/{$interval})");
        return $spaceId;
    }

    private function fillInitialContent(int $wid, int $spaceId, array $opp): void
    {
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return;

        $space = $this->db->queryOne("SELECT name, description FROM community_spaces WHERE id = ?", [$spaceId]);
        if (!$space) return;

        $engine = new PremiumSpaceContentEngine();
        $created = 0;

        $formats = [
            "Schreibe einen tiefgehenden Willkommens-Post der das Thema einfuehrt und erklaert WARUM es wichtig ist.",
            "Erstelle eine konkrete Schritt-fuer-Schritt-Anleitung oder Checkliste zum Thema.",
            "Teile eine Fallstudie oder ein konkretes Beispiel mit echten Zahlen.",
            "Stelle eine provokante These auf und erklaere deine Position mit Argumenten.",
        ];

        foreach ($formats as $i => $format) {
            $sys = "Du bist der Premium-Coach im Space \"{$space->name}\".\n"
                . "Thema: " . ($space->description ?: $space->name) . "\n"
                . "AUFGABE: {$format}\n"
                . "REGELN: 200-400 Woerter. Tiefgehend, konkret, echte Beispiele. Duzen. Max 2 Emojis. Kein Markdown.\n"
                . "Kein oberflaechliches Gelaber — DAS hier ist Premium-Content fuer den Leute bezahlen.";

            try {
                $ai = new AiService();
                $model = $ai->resolveModel($wid, 'content');
                $r = $ai->chat($sys, [['role' => 'user', 'content' => "Post #{$i} erstellen."]], $model, $wid, 0.85, 600);
                $content = trim($r['content'] ?? '');
                if (mb_strlen($content) < 100) continue;

                $this->db->insert(
                    "INSERT INTO posts (webapp_id, user_id, content, space_id, is_ai_generated, moderation_status, quality_score, likes_count, comments_count, is_pinned, created_at, last_activity_at)
                     VALUES (?, ?, ?, ?, 1, 'approved', 8, 0, 0, ?, NOW() - INTERVAL ? HOUR, NOW() - INTERVAL ? HOUR)",
                    [$wid, $adminId, $content, $spaceId, $i === 0 ? 1 : 0, $i * 2, $i * 2]
                );
                $created++;
            } catch (\Throwable $e) {
                error_log("[AutoSpaceCreator] Fill error: " . $e->getMessage());
            }
        }

        $this->db->execute(
            "UPDATE space_auto_proposals SET initial_posts_count = ? WHERE created_space_id = ?",
            [$created, $spaceId]
        );
    }

    private function announceInFeed(int $wid, int $spaceId, array $opp): void
    {
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return;

        $name = $opp['name'] ?? 'Premium Space';
        $desc = $opp['teaser_text'] ?? $opp['description'] ?? '';
        $price = (float)($opp['price_eur'] ?? 9.99);
        $interval = $opp['interval'] ?? 'monthly';
        $iv = match ($interval) { 'monthly' => '/Monat', 'yearly' => '/Jahr', default => 'einmalig' };

        $content = "\xF0\x9F\x92\x8E Neuer Premium Space: \"{$name}\"\n\n"
            . ($desc ? "{$desc}\n\n" : '')
            . "Ab " . number_format($price, 2, ',', '.') . " \u20AC {$iv}.\n\n"
            . "Schau rein \u2192 /spaces/{$spaceId}/preview";

        $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, is_ai_generated, moderation_status, likes_count, comments_count, is_pinned, created_at, last_activity_at)
             VALUES (?, ?, ?, 1, 'approved', 0, 0, 0, NOW(), NOW())",
            [$wid, $adminId, $content]
        );
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]);
        return $a ? (int)$a->id : null;
    }
}
