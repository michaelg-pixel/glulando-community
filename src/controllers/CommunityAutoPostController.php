<?php
/**
 * glulando.de - Community AutoPost Controller v10.1 (LITE Phase 3.6)
 *
 * v10.1 (2026-08-08): FIX Autor-Rotation. pickAiAuthor() nutzte ORDER BY RAND(),
 *   dadurch konnte derselbe KI-Autor mehrfach hintereinander posten (real:
 *   4 von 5 Posts von "Peter Marx"). Jetzt deterministische Rotation:
 *   der Autor mit dem aeltesten letzten Post kommt zuerst dran
 *   (Least-Recently-Posted), RAND() nur noch als Tiebreaker.
 *
 * v10.0 (2026-08-08): REFACTOR + FIX Community-Kontext.
 *   FIX: webappId() nutzt jetzt WebappContextResolver. Vorher schlug die
 *        Host-Subdomain die bewusste Community-Auswahl (active_webapp_id) und
 *        die Besitz-Pruefung testete nur t.owner_user_id. Folge: auf
 *        community.glulando.de landete JEDE Aenderung immer in der Config von
 *        webapp 1 - egal welche Community der Admin gewaehlt hatte.
 *   REFACTOR: Datei war ueber 600 Zeilen. Ausgelagert nach
 *        AutoPostPromptBuilder (System-Prompt + Kurs-/Affiliate-/Poll-/RAG-
 *        Bloecke), AutoPostContentParser (KI-Antwort zerlegen + Guards) und
 *        AutoPostCronRunner (Scheduling). Verhalten unveraendert.
 *
 * Historie der ausgelagerten Logik siehe AutoPostPromptBuilder /
 * AutoPostContentParser / AutoPostCronRunner. Wesentliche Vorversionen:
 * v9.7 Tageslimit-Fix (JSON_EXTRACT statt LIKE) + feste Slot-Verteilung.
 * v9.6 Deterministischer Themen-Ledger. v9.5 Anti-Wiederholung.
 * v9.4 Gezielte Post-Quelle (source_id). v9.3 RAG-Wissensbasis.
 * v9.2 Keine KI-Experten als Auto-Post-Autor. v9.1 mode='comments'.
 * v9.0 Nische als verbindliche Leitplanke. v8.6 KI-Autor statt Coach-Account.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiErrorHelper;
use Glulando\Services\AiSellingComplianceGuard;
use Glulando\Services\AiService;
use Glulando\Services\AutoPostContentParser;
use Glulando\Services\AutoPostCronRunner;
use Glulando\Services\AutoPostPromptBuilder;
use Glulando\Services\ChallengeEvaluatorService;
use Glulando\Services\PostVarietyGuard;
use Glulando\Services\ResourceUsageTracker;
use Glulando\Services\WebappContextResolver;

class CommunityAutoPostController
{
    private Database $db;
    private bool $lastErrorWasMissingKey = false;

    public function __construct() { $this->db = Database::getInstance(); }

    public function getConfig(array $params = []): void
    {
        $wid = $this->webappId();
        $cfg = $this->db->queryOne(
            "SELECT autopost_enabled, autopost_mode, autopost_frequency, autopost_days,
                    autopost_time, autopost_time_end, autopost_tone, autopost_topics,
                    autopost_campaign_type, autopost_autopilot, autopost_autopilot_reason,
                    autopost_use_courses, autopost_use_products, autopost_allow_affiliate,
                    autopost_allow_polls, autopost_allow_challenges, autopost_challenge_credits,
                    autopost_challenge_2nd_credits, autopost_challenge_participation_credits,
                    autopost_challenge_budget_weekly, autopost_challenge_max_participants,
                    autopost_comment_enabled, autopost_comment_count,
                    autopost_comment_delay_min, autopost_comment_delay_max,
                    autopost_comment_style, autopost_last_run
             FROM community_ai_config WHERE webapp_id = ?", [$wid]
        );
        $data = $cfg ? (array)$cfg : [
            'autopost_enabled' => 0, 'autopost_mode' => 'both',
            'autopost_frequency' => 3, 'autopost_days' => '1,3,5',
            'autopost_time' => '09:00', 'autopost_time_end' => '20:00',
            'autopost_tone' => '', 'autopost_topics' => '',
            'autopost_campaign_type' => 'mixed', 'autopost_autopilot' => 0,
            'autopost_use_courses' => 0, 'autopost_use_products' => 0,
            'autopost_allow_affiliate' => 0,
            'autopost_comment_enabled' => 1, 'autopost_comment_count' => 2,
            'autopost_comment_delay_min' => 5, 'autopost_comment_delay_max' => 30,
            'autopost_comment_style' => 'mixed',
            'autopost_challenge_credits' => 5, 'autopost_challenge_2nd_credits' => 2,
            'autopost_challenge_participation_credits' => 1,
            'autopost_challenge_budget_weekly' => 20, 'autopost_challenge_max_participants' => 10,
        ];
        $data['campaigns'] = AutoPostPromptBuilder::campaignKeys();
        $data['compliance_opt_in'] = AiSellingComplianceGuard::canEnrichWithAffiliate($wid);
        $data['webapp_id'] = $wid;
        Response::success(['config' => $data]);
    }

    public function saveConfig(array $params = []): void
    {
        $wid   = $this->webappId();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $fields = [
            'autopost_enabled' => 'int', 'autopost_mode' => 'string',
            'autopost_frequency' => 'int', 'autopost_days' => 'string',
            'autopost_time' => 'string', 'autopost_time_end' => 'string',
            'autopost_tone' => 'string', 'autopost_topics' => 'string',
            'autopost_campaign_type' => 'string', 'autopost_autopilot' => 'int',
            'autopost_use_courses' => 'int', 'autopost_use_products' => 'int',
            'autopost_allow_affiliate' => 'int',
            'autopost_allow_polls' => 'int', 'autopost_allow_challenges' => 'int',
            'autopost_challenge_credits' => 'int', 'autopost_challenge_2nd_credits' => 'int',
            'autopost_challenge_participation_credits' => 'int',
            'autopost_challenge_budget_weekly' => 'int',
            'autopost_challenge_max_participants' => 'int',
            'autopost_comment_enabled' => 'int', 'autopost_comment_count' => 'int',
            'autopost_comment_delay_min' => 'int', 'autopost_comment_delay_max' => 'int',
            'autopost_comment_style' => 'string',
        ];
        $sets = []; $vals = [];
        foreach ($fields as $f => $type) {
            if (!array_key_exists($f, $input)) continue;
            $sets[] = "$f = ?";
            $vals[] = $type === 'int' ? (int)$input[$f] : trim((string)$input[$f]);
        }
        if (empty($sets)) { Response::error('Keine Felder.', 422); return; }

        if (isset($input['autopost_allow_affiliate'])) {
            $sets[] = 'compliance_opt_in = ?';
            $vals[] = (int)$input['autopost_allow_affiliate'] === 1 ? 1 : 0;
            AiSellingComplianceGuard::clearCache();
        }

        $this->db->execute("INSERT IGNORE INTO community_ai_config (webapp_id) VALUES (?)", [$wid]);
        $vals[] = $wid;
        $this->db->execute("UPDATE community_ai_config SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE webapp_id = ?", $vals);
        Response::success(['webapp_id' => $wid], 'Gespeichert.');
    }

    public function preview(array $params = []): void
    {
        $wid = $this->webappId();
        $this->ensureConfigRow($wid);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $sourceId = (int)($input['source_id'] ?? 0);
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $result = $this->generatePostContent($wid, $cfg, $input['topic'] ?? '', $sourceId);
        if (!$result) {
            if ($this->lastErrorWasMissingKey) { AiErrorHelper::respondMissingKey(); return; }
            Response::error('KI konnte keinen Post generieren.', 500); return;
        }
        Response::success(['content' => $result['content'], 'course_id' => $result['course_id']]);
    }

    public function testNow(array $params = []): void
    {
        $wid = $this->webappId();
        $this->ensureConfigRow($wid);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $sourceId = (int)($input['source_id'] ?? 0);
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $result = $this->generatePostContent($wid, $cfg, '', $sourceId);
        if (!$result) {
            if ($this->lastErrorWasMissingKey) { AiErrorHelper::respondMissingKey(); return; }
            Response::error('KI konnte keinen Post generieren.', 500); return;
        }
        $userId = $this->getAdminUserId($wid);
        $postId = $this->insertPost($wid, $userId, $result);
        $this->db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [$wid]);
        Response::success(['content' => $result['content'], 'post_id' => $postId], 'Post erstellt.');
    }

    public function generate(array $params = []): void
    {
        $wid = $this->webappId();
        $this->ensureConfigRow($wid);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $count = min(max((int)($input['count'] ?? 3), 1), 10);
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $userId = $this->getAdminUserId($wid);
        $dayStart  = strtotime('tomorrow 00:00:00');
        $timeStart = ($cfg->autopost_time ?? '09:00') ?: '09:00';
        $timeEnd   = ($cfg->autopost_time_end ?? '20:00') ?: '20:00';
        $winStart  = strtotime($timeStart) - strtotime('today');
        $winEnd    = strtotime($timeEnd) - strtotime('today');
        $interval  = $count > 1 ? (int)(($winEnd - $winStart) / ($count - 1)) : 0;
        $posts = [];
        $usedAuthors = [];
        for ($i = 0; $i < $count; $i++) {
            $result = null;
            for ($try = 0; $try < 2 && !$result; $try++) {
                $result = $this->generatePostContent($wid, $cfg, '', 0, true, $usedAuthors);
            }
            if (!$result) continue;
            $schedAt = date('Y-m-d H:i:s', $dayStart + $winStart + ($i * $interval));
            $spAuthor = $result['author'] ?? null;
            if (!empty($spAuthor['id'])) $usedAuthors[] = (int)$spAuthor['id'];
            $spId = $this->db->insert(
                "INSERT INTO scheduled_posts (webapp_id, user_id, content, media_url, media_type, status, scheduled_at, recurrence, is_ai_generated, fake_member_id, display_name_override, avatar_url_override) VALUES (?,?,?,NULL,'none','scheduled',?,'none',1,?,?,?)",
                [$wid, $userId, $result['content'], $schedAt, $spAuthor['id'] ?? null, $spAuthor['name'] ?? null, $spAuthor['avatar'] ?? null]
            );
            if (!empty($result['topic_slug'])) {
                PostVarietyGuard::claimTopic($wid, (string)$result['topic_slug'], null);
            }
            $posts[] = ['id' => $spId, 'content' => $result['content'], 'scheduled_at' => $schedAt];
            ResourceUsageTracker::track($wid, $result['content']);
        }
        if (empty($posts)) {
            if ($this->lastErrorWasMissingKey) { AiErrorHelper::respondMissingKey(); return; }
            Response::error('KI konnte keine Posts generieren.', 500); return;
        }
        Response::success(['posts' => $posts, 'count' => count($posts)], count($posts) . ' Posts geplant.');
    }

    /** Einstiegspunkt fuer den Cron - Scheduling liegt in AutoPostCronRunner. */
    public static function cronAutoPost(): int
    {
        return AutoPostCronRunner::run();
    }

    /**
     * Erzeugt und veroeffentlicht genau einen Auto-Post fuer eine Community.
     * Wird vom Cron-Runner aufgerufen. $err traegt den Grund bei false.
     */
    public function runOnce(int $wid, ?object $cfg, ?string &$err = null): bool
    {
        $result = $this->generatePostContent($wid, $cfg, '', 0, true);
        if (!$result) {
            $err = 'AI-Generierung lieferte kein Ergebnis (AI-Key, Quality-Filter, Thema belegt oder Duplikat)';
            return false;
        }
        $userId = $this->getAdminUserId($wid);
        if (!$userId) {
            $err = 'Kein Admin-User in dieser Community gefunden';
            return false;
        }
        $this->insertPost($wid, $userId, $result);
        return true;
    }

    private function generatePostContent(int $wid, ?object $cfg, string $topic = '', int $sourceId = 0, bool $strict = false, array $excludeAuthorIds = []): ?array
    {
        $author = $this->pickAiAuthor($wid, $excludeAuthorIds);
        $sys = AutoPostPromptBuilder::build($this->db, $wid, $cfg, $topic, $sourceId, $author);
        try {
            $ai     = new AiService();
            $model  = $ai->resolveModel($wid, 'coaching');
            $result = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe den Post.']], $model, $wid, 0.9, 700);
            $text   = trim($result['content'] ?? '');
            if (!$text) return null;
            return AutoPostContentParser::parse($wid, $text, $author, $strict);
        } catch (\Throwable $e) {
            error_log("[AutoPost] AI Error wid={$wid}: " . $e->getMessage());
            if (AiErrorHelper::isMissingKey($e)) $this->lastErrorWasMissingKey = true;
            return null;
        }
    }

    private function insertPost(int $wid, int $userId, array $result): int
    {
        $linkedType = !empty($result['course_id']) ? 'course' : null;
        $linkedId   = !empty($result['course_id']) ? (int)$result['course_id'] : null;
        $metadata = ['type' => 'autopost'];
        if (!empty($result['poll'])) $metadata['poll'] = $result['poll'];

        $author         = $result['author'] ?? null;
        $fakeMemberId   = $author['id']     ?? null;
        $nameOverride   = $author['name']   ?? null;
        $avatarOverride = $author['avatar'] ?? null;

        if (!empty($result['affiliate_id'])) {
            $aff = $this->db->queryOne(
                "SELECT name, valid_until, affiliate_promo_url FROM product_catalog
                 WHERE id = ? AND webapp_id = ? AND category = 'affiliate' AND active = 1",
                [(int)$result['affiliate_id'], $wid]
            );
            if ($aff) {
                $metadata['affiliate_product_id'] = (int)$result['affiliate_id'];
                if (!empty($result['affiliate_button_label'])) $metadata['affiliate_button_label'] = $result['affiliate_button_label'];
                if (!empty($aff->valid_until)) {
                    $endTs = strtotime($aff->valid_until);
                    if ($endTs && $endTs > time()) {
                        $metadata['countdown_target']       = date('c', $endTs);
                        $metadata['countdown_label']        = 'Aktion endet';
                        $metadata['countdown_emoji']        = "\xF0\x9F\x94\xA5";
                        $metadata['countdown_url']          = $aff->affiliate_promo_url ?: '';
                        $metadata['countdown_cta_expires']  = date('c', $endTs);
                        $metadata['countdown_expired_text'] = "Diese Aktion ist nicht mehr verf\u{00fc}gbar.";
                    }
                }
            }
        }

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, likes_count, comments_count, is_pinned, is_ai_generated, linked_type, linked_id, metadata, fake_member_id, display_name_override, avatar_url_override, created_at, last_activity_at)
             VALUES (?,?,?,NULL,'none',0,0,0,1,?,?,?,?,?,?,NOW(),NOW())",
            [$wid, $userId, $result['content'], $linkedType, $linkedId, json_encode($metadata, JSON_UNESCAPED_UNICODE), $fakeMemberId, $nameOverride, $avatarOverride]
        );
        if (!empty($result['is_challenge']) && $postId) {
            try { ChallengeEvaluatorService::forceTrackChallenge($wid, $postId); }
            catch (\Throwable $e) { error_log("[AutoPost] Challenge track: " . $e->getMessage()); }
        }
        if (!empty($result['topic_slug'])) {
            PostVarietyGuard::claimTopic($wid, (string)$result['topic_slug'], (int)$postId ?: null);
        }
        ResourceUsageTracker::track($wid, (string)$result['content']);
        return (int)$postId;
    }

    /**
     * v10.1: Autor-Rotation statt Zufall.
     * NUR regulaere Fake-Member (specialty IS NULL, v9.2). Es gewinnt der
     * Member, dessen letzter Post am laengsten zurueckliegt; noch nie
     * verwendete Member zuerst. RAND() nur als Tiebreaker.
     * $excludeIds: bereits in diesem Batch verwendete Autoren (generate()).
     */
    private function pickAiAuthor(int $wid, array $excludeIds = []): ?array
    {
        $params = [$wid, $wid];
        $notIn  = '';
        $ids    = array_values(array_unique(array_map('intval', $excludeIds)));
        if (!empty($ids)) {
            $notIn = ' AND f.id NOT IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = array_merge($params, $ids);
        }

        $sql = "SELECT f.id, f.display_name, f.avatar_url,
                       (SELECT MAX(p.created_at) FROM posts p
                         WHERE p.webapp_id = ? AND p.fake_member_id = f.id) AS last_post
                  FROM fake_community_members f
                 WHERE f.webapp_id = ? AND f.is_active = 1 AND f.is_ai_agent = 1
                   AND f.specialty IS NULL{$notIn}
                 ORDER BY (last_post IS NOT NULL) ASC, last_post ASC, RAND()
                 LIMIT 1";

        $row = $this->db->queryOne($sql, $params);

        // Fallback: alle Kandidaten im Batch verbraucht -> ohne Ausschluss neu waehlen.
        if (!$row && !empty($ids)) return $this->pickAiAuthor($wid);
        if (!$row || empty($row->display_name)) return null;

        return [
            'id'     => (int)$row->id,
            'name'   => $row->display_name,
            'avatar' => $row->avatar_url ?: null,
        ];
    }

    private function getAdminUserId(int $wid): int
    {
        $row = $this->db->queryOne(
            "SELECT t.owner_user_id AS id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ? AND t.owner_user_id IS NOT NULL LIMIT 1", [$wid]
        );
        if ($row && (int)$row->id) return (int)$row->id;
        $row = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]
        );
        return $row ? (int)$row->id : (int)($GLOBALS['auth_user']->sub ?? 0);
    }

    private function ensureConfigRow(int $wid): void
    {
        $this->db->execute("INSERT IGNORE INTO community_ai_config (webapp_id) VALUES (?)", [$wid]);
    }

    private function webappId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        $wid = WebappContextResolver::resolve($this->db, $u);
        if (!$wid) { Response::error('WebApp', 404); exit; }
        return $wid;
    }
}
