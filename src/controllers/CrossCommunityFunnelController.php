<?php
/**
 * glulando.de — Cross-Community Funnel Controller v1.0
 * 
 * Flow: Ad → Landing → Registration → KI empfiehlt 5 Communities → Auto-Join
 * Nutzt Niche-Matching + Description-Analyse fuer Empfehlungen.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;

class CrossCommunityFunnelController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function getUserId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (is_object($u)) return (int)($u->id ?? $u->sub ?? 0);
        if (is_array($u)) return (int)($u['id'] ?? $u['sub'] ?? 0);
        return (int)($GLOBALS['auth_user_id'] ?? 0);
    }

    /**
     * GET /api/v1/cross-community/recommendations
     * Liefert KI-Empfehlungen fuer den eingeloggten User
     */
    public function recommendations(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht authentifiziert.', 401); return; }

        $wid = (int)($GLOBALS['webapp_id'] ?? 0);

        // Bereits vorhandene Empfehlungen laden
        $existing = $this->db->query(
            "SELECT r.*, w.name, w.emoji, w.logo_url, w.subdomain, w.primary_color,
                    w.description, w.niche, w.cover_image_url,
                    w.members_count + COALESCE((SELECT COUNT(*) FROM fake_community_members f WHERE f.webapp_id = w.id AND f.is_active = 1), 0) as member_count
             FROM cross_community_recommendations r
             JOIN webapps w ON w.id = r.target_webapp_id
             WHERE r.user_id = ? AND r.status IN ('pending','shown') AND w.status = 'active'
             ORDER BY r.match_score DESC LIMIT 6",
            [$userId]
        );

        if (!empty($existing)) {
            // Status auf 'shown' setzen
            $this->db->execute(
                "UPDATE cross_community_recommendations SET status = 'shown', shown_at = NOW() WHERE user_id = ? AND status = 'pending'",
                [$userId]
            );
            Response::success(['recommendations' => $existing, 'source' => 'cached']);
            return;
        }

        // Neue Empfehlungen generieren
        $recs = $this->generateRecommendations($userId, $wid);
        Response::success(['recommendations' => $recs, 'source' => 'generated']);
    }

    /**
     * Generiert Empfehlungen basierend auf Niche-Matching
     */
    private function generateRecommendations(int $userId, int $sourceWid): array
    {
        // Aktuelle Community-Infos holen
        $source = $sourceWid ? $this->db->queryOne(
            "SELECT niche, description, language FROM webapps WHERE id = ?", [$sourceWid]
        ) : null;

        $sourceNiche = $source->niche ?? '';
        $sourceLang = $source->language ?? 'de';

        // Bereits beigetretene Communities
        $joinedIds = $this->db->query(
            "SELECT webapp_id FROM user_community_memberships WHERE user_id = ?", [$userId]
        );
        $excludeIds = array_map(fn($j) => (int)$j->webapp_id, $joinedIds ?: []);
        if ($sourceWid && !in_array($sourceWid, $excludeIds)) $excludeIds[] = $sourceWid;

        $placeholders = $excludeIds ? implode(',', $excludeIds) : '0';

        // Discoverable Communities laden, nach Relevanz sortiert
        $candidates = $this->db->query(
            "SELECT w.id, w.name, w.emoji, w.logo_url, w.subdomain, w.primary_color,
                    w.description, w.niche, w.cover_image_url, w.language,
                    w.members_count + COALESCE((SELECT COUNT(*) FROM fake_community_members f WHERE f.webapp_id = w.id AND f.is_active = 1), 0) as member_count
             FROM webapps w
             WHERE w.status = 'active'
               AND w.is_discoverable = 1
               AND w.visibility != 'secret'
               AND w.id NOT IN ({$placeholders})
             ORDER BY w.members_count DESC
             LIMIT 20"
        );

        if (empty($candidates)) return [];

        // Niche-Matching Score berechnen
        $scored = [];
        foreach ($candidates as $c) {
            $score = $this->calcMatchScore($sourceNiche, $sourceLang, $c);
            $reason = $this->buildMatchReason($sourceNiche, $c);
            $scored[] = [
                'community' => $c,
                'score' => $score,
                'reason' => $reason
            ];
        }

        // Nach Score sortieren, Top 5 nehmen
        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        $top = array_slice($scored, 0, 5);

        // In DB speichern
        $results = [];
        foreach ($top as $item) {
            $c = $item['community'];
            $this->db->execute(
                "INSERT INTO cross_community_recommendations 
                 (user_id, source_webapp_id, target_webapp_id, match_score, match_reason, status, created_at)
                 VALUES (?, ?, ?, ?, ?, 'shown', NOW())
                 ON DUPLICATE KEY UPDATE match_score = VALUES(match_score), match_reason = VALUES(match_reason), status = 'shown', shown_at = NOW()",
                [$userId, $sourceWid ?: 0, (int)$c->id, $item['score'], $item['reason']]
            );

            $rec = new \stdClass();
            $rec->target_webapp_id = (int)$c->id;
            $rec->match_score = $item['score'];
            $rec->match_reason = $item['reason'];
            $rec->status = 'shown';
            $rec->name = $c->name;
            $rec->emoji = $c->emoji;
            $rec->logo_url = $c->logo_url;
            $rec->subdomain = $c->subdomain;
            $rec->primary_color = $c->primary_color;
            $rec->description = $c->description;
            $rec->niche = $c->niche;
            $rec->cover_image_url = $c->cover_image_url;
            $rec->member_count = (int)$c->member_count;
            $results[] = $rec;
        }

        return $results;
    }

    private function calcMatchScore(string $sourceNiche, string $sourceLang, object $c): float
    {
        $score = 50.0; // Basis

        // Sprach-Match
        if ($sourceLang === ($c->language ?? 'de')) $score += 15;

        // Niche-Keyword-Match
        if ($sourceNiche && ($c->niche ?? '')) {
            $srcWords = array_map('mb_strtolower', preg_split('/[\s,;\/\-]+/', $sourceNiche));
            $tgtWords = array_map('mb_strtolower', preg_split('/[\s,;\/\-]+/', $c->niche));
            $overlap = count(array_intersect($srcWords, $tgtWords));
            $score += min($overlap * 10, 25);
        }

        // Member-Popularitaet (log-skaliert)
        $members = (int)($c->member_count ?? 0);
        if ($members > 100) $score += 10;
        elseif ($members > 20) $score += 5;

        return min($score, 100);
    }

    private function buildMatchReason(string $sourceNiche, object $c): string
    {
        $niche = $c->niche ?? '';
        if ($sourceNiche && $niche) {
            return "Passt zu deinem Interesse an {$sourceNiche}";
        }
        $members = (int)($c->member_count ?? 0);
        if ($members > 50) return "Beliebte Community mit {$members}+ Mitgliedern";
        return $niche ? "Thema: {$niche}" : 'Empfohlen f\u{00fc}r dich';
    }

    /**
     * POST /api/v1/cross-community/join/{webappId}
     * Member tritt empfohlener Community bei
     */
    public function joinRecommended(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht authentifiziert.', 401); return; }

        $wid = (int)($params['webappId'] ?? 0);
        if (!$wid) { Response::error('webapp_id fehlt.', 422); return; }

        $wa = $this->db->queryOne("SELECT id, name, visibility FROM webapps WHERE id = ? AND status = 'active'", [$wid]);
        if (!$wa) { Response::error('Community nicht gefunden.', 404); return; }
        if (($wa->visibility ?? '') === 'secret') { Response::error('Nicht verf\u{00fc}gbar.', 403); return; }

        $ex = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$userId, $wid]);
        if ($ex) {
            $this->db->execute("UPDATE cross_community_recommendations SET status = 'joined', acted_at = NOW() WHERE user_id = ? AND target_webapp_id = ?", [$userId, $wid]);
            Response::success(['webapp_id' => $wid, 'already' => true], 'Bereits beigetreten.');
            return;
        }

        $this->db->insert("INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())", [$userId, $wid]);
        $this->db->execute("UPDATE webapps SET members_count = members_count + 1 WHERE id = ?", [$wid]);
        $this->db->execute("UPDATE cross_community_recommendations SET status = 'joined', acted_at = NOW() WHERE user_id = ? AND target_webapp_id = ?", [$userId, $wid]);

        Response::success(['webapp_id' => $wid, 'name' => $wa->name], 'Willkommen bei ' . $wa->name . '!');
    }

    /**
     * POST /api/v1/cross-community/join-all
     * Alle empfohlenen Communities auf einmal beitreten
     */
    public function joinAll(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht authentifiziert.', 401); return; }

        $recs = $this->db->query(
            "SELECT r.target_webapp_id, w.name FROM cross_community_recommendations r
             JOIN webapps w ON w.id = r.target_webapp_id
             WHERE r.user_id = ? AND r.status IN ('pending','shown') AND w.status = 'active' AND w.visibility != 'secret'",
            [$userId]
        );

        $joined = [];
        foreach ($recs ?: [] as $r) {
            $wid = (int)$r->target_webapp_id;
            $ex = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$userId, $wid]);
            if (!$ex) {
                $this->db->insert("INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())", [$userId, $wid]);
                $this->db->execute("UPDATE webapps SET members_count = members_count + 1 WHERE id = ?", [$wid]);
            }
            $this->db->execute("UPDATE cross_community_recommendations SET status = 'joined', acted_at = NOW() WHERE user_id = ? AND target_webapp_id = ?", [$userId, $wid]);
            $joined[] = ['webapp_id' => $wid, 'name' => $r->name];
        }

        Response::success(['joined' => $joined, 'count' => count($joined)], count($joined) . ' Communities beigetreten!');
    }

    /**
     * POST /api/v1/cross-community/dismiss/{webappId}
     */
    public function dismiss(array $params = []): void
    {
        $userId = $this->getUserId();
        $wid = (int)($params['webappId'] ?? 0);
        $this->db->execute("UPDATE cross_community_recommendations SET status = 'dismissed', acted_at = NOW() WHERE user_id = ? AND target_webapp_id = ?", [$userId, $wid]);
        Response::success(null, 'ok');
    }

    /**
     * Cron: Sendet Discovery-Email an neue User die noch keine Empfehlungen gesehen haben.
     * Aufgerufen aus cron-hourly: CrossCommunityFunnelController::cronSendDiscoveryEmails()
     */
    public static function cronSendDiscoveryEmails(): void
    {
        $db = Database::getInstance();

        // User die vor 2-6h registriert wurden, noch keine Email bekommen haben
        $users = $db->query(
            "SELECT u.id, u.email, u.name, u.first_name, u.active_webapp_id,
                    w.name as community_name, w.subdomain, w.primary_color
             FROM users u
             JOIN webapps w ON w.id = u.active_webapp_id
             WHERE u.role IN ('free','member')
               AND u.created_at BETWEEN DATE_SUB(NOW(), INTERVAL 6 HOUR) AND DATE_SUB(NOW(), INTERVAL 2 HOUR)
               AND u.id NOT IN (SELECT DISTINCT user_id FROM cross_community_recommendations WHERE email_sent = 1)
             LIMIT 50"
        );

        if (empty($users)) return;

        foreach ($users as $u) {
            $uid = (int)$u->id;
            $wid = (int)($u->active_webapp_id ?? 0);

            // Empfehlungen generieren falls noetig
            $ctrl = new self();
            $existing = $db->query("SELECT id FROM cross_community_recommendations WHERE user_id = ? LIMIT 1", [$uid]);
            if (empty($existing)) {
                $ctrl->generateRecommendations($uid, $wid);
            }

            // Empfehlungen fuer Email laden
            $recs = $db->query(
                "SELECT w.name, w.emoji, w.niche, w.subdomain
                 FROM cross_community_recommendations r
                 JOIN webapps w ON w.id = r.target_webapp_id
                 WHERE r.user_id = ? AND r.status IN ('pending','shown') AND w.status = 'active'
                 ORDER BY r.match_score DESC LIMIT 5",
                [$uid]
            );

            if (empty($recs)) continue;

            $displayName = $u->first_name ?: $u->name ?: 'Member';
            $color = $u->primary_color ?: '#1E40AF';
            $link = "https://{$u->subdomain}.glulando.de/dashboard#discover-communities";

            $listHtml = '';
            foreach ($recs as $r) {
                $emoji = $r->emoji ?: '';
                $niche = $r->niche ? " \u{2014} {$r->niche}" : '';
                $listHtml .= "<tr><td style=\"padding:8px 0;border-bottom:1px solid #f1f5f9\">{$emoji} <strong>{$r->name}</strong>{$niche}</td></tr>";
            }

            $html = "<p>Hey {$displayName},</p>
<p>du hast dich gerade bei <strong>{$u->community_name}</strong> angemeldet \u{2014} super!</p>
<p>Wir haben <strong>" . count($recs) . " weitere Communities</strong> gefunden, die perfekt zu dir passen:</p>
<table style=\"width:100%;margin:16px 0\">{$listHtml}</table>
<p style=\"text-align:center;margin:24px 0\">
  <a href=\"{$link}\" style=\"display:inline-block;padding:14px 32px;background:{$color};color:#fff;text-decoration:none;border-radius:10px;font-weight:700;font-size:16px\">Jetzt entdecken &rarr;</a>
</p>
<p style=\"color:#64748b;font-size:13px\">Mit einem Klick bist du dabei \u{2014} kostenlos und unverbindlich.</p>";

            try {
                $mail = new MailService();
                $mail->send($wid, $u->email, "Entdecke Communities die zu dir passen", $html);

                $db->execute(
                    "UPDATE cross_community_recommendations SET email_sent = 1, email_sent_at = NOW() WHERE user_id = ?",
                    [$uid]
                );
            } catch (\Throwable $e) {
                error_log("CrossCommunity Email Error uid={$uid}: " . $e->getMessage());
            }
        }
    }
}
