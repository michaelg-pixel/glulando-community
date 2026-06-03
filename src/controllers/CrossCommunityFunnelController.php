<?php
/**
 * glulando.de — Cross-Community Funnel Controller v1.4
 * v1.4 03.06.2026: ISOLATION — Empfehlungen (Discover-Overlay + Discovery-Email)
 *      zeigen jetzt AUSSCHLIESSLICH Communities desselben Coaches an
 *      (gleiche tenants.owner_user_id wie die Quell-Community). Member sehen
 *      keine Communities fremder Coaches mehr und koennen ihnen nicht
 *      beitreten. Fehlt der Quell-Owner (Edge-Case), werden keine
 *      Empfehlungen erzeugt statt plattformweit zu streuen.
 * v1.3 21.05.2026: Paid-Join — buy_url traegt jetzt ?u={userId} mit, damit
 *      die /join-Salespage die Identitaet des eingeloggten Members an den
 *      DS24-Checkout (custom=cjoin_{uid}) weiterreichen kann. Folge: IPN
 *      ordnet den Kauf dem BESTEHENDEN Account zu -> keine neuen
 *      Zugangsdaten, kein Doppel-Account. Siehe JoinController v1.8 +
 *      MemberDigistoreController.
 * v1.2 18.05.2026: SECURITY — joinRecommended() + joinAll() respektieren
 *      jetzt visibility='paid'. Vorher konnten Member \u{00fc}ber das
 *      Discover-Overlay (/api/v1/cross-community/join/{wid}) kostenpflichtige
 *      Communities ohne Bezahlung beitreten. Jetzt: 402 Payment Required
 *      mit buy_url, der das Frontend auf die /join-Sales-Seite leitet.
 *      joinAll() \u{00fc}berspringt paid Communities komplett.
 * v1.1: i18n — Email + Match-Reasons sprachgesteuert via webapps.language
 *
 * Flow: Ad -> Landing -> Registration -> KI empfiehlt 5 Communities -> Auto-Join
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;

class CrossCommunityFunnelController
{
    private Database $db;

    private const T = [
        'de' => [
            'match_interest'  => 'Passt zu deinem Interesse an %s',
            'match_popular'   => 'Beliebte Community mit %d+ Mitgliedern',
            'match_topic'     => 'Thema: %s',
            'match_default'   => 'Empfohlen f\u{00fc}r dich',
            'email_subject'   => 'Entdecke Communities die zu dir passen',
            'email_greeting'  => 'Hey %s,',
            'email_intro'     => 'du hast dich gerade bei <strong>%s</strong> angemeldet \u{2014} super!',
            'email_found'     => 'Wir haben <strong>%d weitere Communities</strong> gefunden, die perfekt zu dir passen:',
            'email_cta'       => 'Jetzt entdecken &rarr;',
            'email_footer'    => 'Mit einem Klick bist du dabei \u{2014} kostenlos und unverbindlich.',
            'welcome'         => 'Willkommen bei %s!',
            'paid_required'   => 'Diese Community ist kostenpflichtig. Bitte schliesse zuerst deinen Kauf ab.',
        ],
        'en' => [
            'match_interest'  => 'Matches your interest in %s',
            'match_popular'   => 'Popular community with %d+ members',
            'match_topic'     => 'Topic: %s',
            'match_default'   => 'Recommended for you',
            'email_subject'   => 'Discover communities that match your interests',
            'email_greeting'  => 'Hey %s,',
            'email_intro'     => 'you just signed up for <strong>%s</strong> \u{2014} awesome!',
            'email_found'     => 'We found <strong>%d more communities</strong> that are a perfect fit for you:',
            'email_cta'       => 'Discover now &rarr;',
            'email_footer'    => 'Join with one click \u{2014} free and no commitment.',
            'welcome'         => 'Welcome to %s!',
            'paid_required'   => 'This community is paid. Please complete your purchase first.',
        ],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private static function t(string $lang, string $key, mixed ...$args): string
    {
        $tpl = self::T[$lang][$key] ?? self::T['en'][$key] ?? $key;
        return $args ? sprintf($tpl, ...$args) : $tpl;
    }

    private function getUserId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (is_object($u)) return (int)($u->id ?? $u->sub ?? 0);
        if (is_array($u)) return (int)($u['id'] ?? $u['sub'] ?? 0);
        return (int)($GLOBALS['auth_user_id'] ?? 0);
    }

    private function getWebappLang(int $wid): string
    {
        if (!$wid) return 'de';
        $wa = $this->db->queryOne("SELECT language FROM webapps WHERE id = ?", [$wid]);
        $lang = $wa->language ?? 'de';
        return in_array($lang, ['de', 'en']) ? $lang : 'de';
    }

    /**
     * v1.4: Ermittelt den Coach (owner_user_id) einer Community. Wird zur
     * Isolation der Empfehlungen genutzt: nur Communities mit demselben
     * Owner duerfen empfohlen werden.
     */
    private function getOwnerForWebapp(int $wid): int
    {
        if (!$wid) return 0;
        $row = $this->db->queryOne(
            "SELECT t.owner_user_id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ?",
            [$wid]
        );
        return (int)($row->owner_user_id ?? 0);
    }

    /**
     * v1.2: Pr\u{00fc}ft ob eine Community paid ist + ob der User die
     * Membership-Bedingungen erf\u{00fc}llt. Liest aus webapps.* (visibility,
     * digistore_product_id) UND aus webapp_access_settings (alte Quelle) damit
     * beide Datenmodelle abgedeckt sind.
     */
    private function isPaidCommunity(int $wid): array
    {
        $wa = $this->db->queryOne(
            "SELECT visibility, join_price_eur, digistore_product_id, payment_type, subdomain, name FROM webapps WHERE id = ?",
            [$wid]
        );
        if (!$wa) return ['paid' => false];

        $isPaid = ($wa->visibility ?? '') === 'paid' && !empty($wa->digistore_product_id);
        if (!$isPaid) {
            $acc = $this->db->queryOne(
                "SELECT member_paid_enabled, member_digistore_product_id, member_price_monthly FROM webapp_access_settings WHERE webapp_id = ?",
                [$wid]
            );
            if ($acc && (int)$acc->member_paid_enabled === 1 && !empty($acc->member_digistore_product_id)) {
                $isPaid = true;
                $wa->digistore_product_id = $acc->member_digistore_product_id;
                $wa->join_price_eur = $wa->join_price_eur ?? $acc->member_price_monthly;
            }
        }

        if (!$isPaid) return ['paid' => false];

        return [
            'paid' => true,
            'price_eur' => $wa->join_price_eur,
            'payment_type' => $wa->payment_type ?? 'recurring',
            'buy_url' => 'https://' . $wa->subdomain . '.glulando.de/join',
            'subdomain' => $wa->subdomain,
            'name' => $wa->name,
        ];
    }

    public function recommendations(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht authentifiziert.', 401); return; }

        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $lang = $this->getWebappLang($wid);

        // v1.4: Nur Empfehlungen desselben Coaches zeigen. Bereits gespeicherte
        // Recs werden gegen den aktuellen Owner gefiltert, damit alte
        // (plattformweite) Recs aus der Zeit vor v1.4 nicht mehr erscheinen.
        $ownerId = $this->getOwnerForWebapp($wid);

        $existing = $this->db->query(
            "SELECT r.*, w.name, w.emoji, w.logo_url, w.subdomain, w.primary_color,
                    w.description, w.niche, w.cover_image_url, w.visibility, w.join_price_eur,
                    w.members_count + COALESCE((SELECT COUNT(*) FROM fake_community_members f WHERE f.webapp_id = w.id AND f.is_active = 1), 0) as member_count
             FROM cross_community_recommendations r
             JOIN webapps w ON w.id = r.target_webapp_id
             JOIN tenants t ON t.id = w.tenant_id
             WHERE r.user_id = ? AND r.status IN ('pending','shown') AND w.status = 'active'
               AND t.owner_user_id = ?
             ORDER BY r.match_score DESC LIMIT 6",
            [$userId, $ownerId]
        );

        if (!empty($existing)) {
            $this->db->execute(
                "UPDATE cross_community_recommendations SET status = 'shown', shown_at = NOW() WHERE user_id = ? AND status = 'pending'",
                [$userId]
            );
            Response::success(['recommendations' => $existing, 'source' => 'cached', 'lang' => $lang]);
            return;
        }

        $recs = $this->generateRecommendations($userId, $wid);
        Response::success(['recommendations' => $recs, 'source' => 'generated', 'lang' => $lang]);
    }

    private function generateRecommendations(int $userId, int $sourceWid): array
    {
        // v1.4: Coach (Owner) der Quell-Community ermitteln. Ohne Owner keine
        // Empfehlungen (statt plattformweit zu streuen) -> strikte Isolation.
        $ownerId = $this->getOwnerForWebapp($sourceWid);
        if (!$ownerId) return [];

        $source = $sourceWid ? $this->db->queryOne(
            "SELECT niche, description, language FROM webapps WHERE id = ?", [$sourceWid]
        ) : null;

        $sourceNiche = $source->niche ?? '';
        $sourceLang = $source->language ?? 'de';

        $joinedIds = $this->db->query("SELECT webapp_id FROM user_community_memberships WHERE user_id = ?", [$userId]);
        $excludeIds = array_map(fn($j) => (int)$j->webapp_id, $joinedIds ?: []);
        if ($sourceWid && !in_array($sourceWid, $excludeIds)) $excludeIds[] = $sourceWid;
        $placeholders = $excludeIds ? implode(',', $excludeIds) : '0';

        // v1.4: Kandidaten strikt auf Communities desselben Coaches begrenzen.
        $candidates = $this->db->query(
            "SELECT w.id, w.name, w.emoji, w.logo_url, w.subdomain, w.primary_color,
                    w.description, w.niche, w.cover_image_url, w.language, w.visibility, w.join_price_eur,
                    w.members_count + COALESCE((SELECT COUNT(*) FROM fake_community_members f WHERE f.webapp_id = w.id AND f.is_active = 1), 0) as member_count
             FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             WHERE w.status = 'active' AND w.is_discoverable = 1 AND w.visibility != 'secret'
               AND t.owner_user_id = ?
               AND w.id NOT IN ({$placeholders})
             ORDER BY w.members_count DESC LIMIT 20",
            [$ownerId]
        );

        if (empty($candidates)) return [];

        $scored = [];
        foreach ($candidates as $c) {
            $score = $this->calcMatchScore($sourceNiche, $sourceLang, $c);
            $reason = $this->buildMatchReason($sourceNiche, $sourceLang, $c);
            $scored[] = ['community' => $c, 'score' => $score, 'reason' => $reason];
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        $top = array_slice($scored, 0, 5);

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
            /* v1.2: Paid-Flag damit Frontend Button-Text anpassen kann */
            $rec->visibility = $c->visibility ?? 'public';
            $rec->is_paid = ($c->visibility ?? '') === 'paid';
            $rec->join_price_eur = $c->join_price_eur ?? null;
            $results[] = $rec;
        }

        return $results;
    }

    private function calcMatchScore(string $sourceNiche, string $sourceLang, object $c): float
    {
        $score = 50.0;
        if ($sourceLang === ($c->language ?? 'de')) $score += 15;
        if ($sourceNiche && ($c->niche ?? '')) {
            $srcWords = array_map('mb_strtolower', preg_split('/[\s,;\/\-]+/', $sourceNiche));
            $tgtWords = array_map('mb_strtolower', preg_split('/[\s,;\/\-]+/', $c->niche));
            $score += min(count(array_intersect($srcWords, $tgtWords)) * 10, 25);
        }
        $members = (int)($c->member_count ?? 0);
        if ($members > 100) $score += 10;
        elseif ($members > 20) $score += 5;
        return min($score, 100);
    }

    private function buildMatchReason(string $sourceNiche, string $lang, object $c): string
    {
        $niche = $c->niche ?? '';
        if ($sourceNiche && $niche) return self::t($lang, 'match_interest', $sourceNiche);
        $members = (int)($c->member_count ?? 0);
        if ($members > 50) return self::t($lang, 'match_popular', $members);
        return $niche ? self::t($lang, 'match_topic', $niche) : self::t($lang, 'match_default');
    }

    /** POST /api/v1/cross-community/join/{webappId}
     *  v1.2: SECURITY — paid Communities blockieren + buy_url zurueckgeben.
     *  v1.3: buy_url traegt ?u={userId} -> Identitaet bis zum DS24-Checkout.
     *  v1.4: ISOLATION — Beitritt nur zu Communities desselben Coaches.
     */
    public function joinRecommended(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht authentifiziert.', 401); return; }
        $wid = (int)($params['webappId'] ?? 0);
        if (!$wid) { Response::error('webapp_id fehlt.', 422); return; }

        $wa = $this->db->queryOne("SELECT id, name, visibility, subdomain FROM webapps WHERE id = ? AND status = 'active'", [$wid]);
        if (!$wa) { Response::error('Community nicht gefunden.', 404); return; }
        if (($wa->visibility ?? '') === 'secret') { Response::error('Nicht verf\u{00fc}gbar.', 403); return; }

        // v1.4: Sicherstellen, dass Ziel-Community demselben Coach gehoert wie
        // die aktuelle Community des Members. Sonst 403 (kein Cross-Coach-Join).
        $sourceOwner = $this->getOwnerForWebapp((int)($GLOBALS['webapp_id'] ?? 0));
        $targetOwner = $this->getOwnerForWebapp($wid);
        if (!$sourceOwner || $sourceOwner !== $targetOwner) {
            Response::error('Nicht verf\u{00fc}gbar.', 403);
            return;
        }

        $lang = $this->getWebappLang((int)($GLOBALS['webapp_id'] ?? 0));

        /* v1.2: Paid-Community? -> kein Auto-Join, sondern Buy-URL zurueck
           v1.3: buy_url um ?u={userId} ergaenzen */
        $paid = $this->isPaidCommunity($wid);
        if ($paid['paid']) {
            $buyUrl = $paid['buy_url'] . '?u=' . $userId;
            Response::error(self::t($lang, 'paid_required'), 402, [
                'paid_community'  => true,
                'webapp_id'       => $wid,
                'name'            => $paid['name'],
                'price_eur'       => $paid['price_eur'],
                'payment_type'    => $paid['payment_type'],
                'buy_url'         => $buyUrl,
            ]);
            return;
        }

        $ex = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$userId, $wid]);
        if ($ex) {
            $this->db->execute("UPDATE cross_community_recommendations SET status = 'joined', acted_at = NOW() WHERE user_id = ? AND target_webapp_id = ?", [$userId, $wid]);
            Response::success(['webapp_id' => $wid, 'already' => true]);
            return;
        }

        $this->db->insert("INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())", [$userId, $wid]);
        $this->db->execute("UPDATE webapps SET members_count = members_count + 1 WHERE id = ?", [$wid]);
        $this->db->execute("UPDATE cross_community_recommendations SET status = 'joined', acted_at = NOW() WHERE user_id = ? AND target_webapp_id = ?", [$userId, $wid]);

        Response::success(['webapp_id' => $wid, 'name' => $wa->name], self::t($lang, 'welcome', $wa->name));
    }

    /** POST /api/v1/cross-community/join-all
     *  v1.2: SECURITY — paid Communities werden \u{00fc}bersprungen.
     *  v1.3: skipped_paid.buy_url traegt ?u={userId}.
     *  v1.4: ISOLATION — join-all wirkt nur auf Recs desselben Coaches
     *        (Recs werden in recommendations()/generateRecommendations()
     *        bereits Owner-gefiltert erzeugt; hier zusaetzlich gegengeprueft).
     */
    public function joinAll(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht authentifiziert.', 401); return; }

        $sourceOwner = $this->getOwnerForWebapp((int)($GLOBALS['webapp_id'] ?? 0));

        $recs = $this->db->query(
            "SELECT r.target_webapp_id, w.name, w.visibility, w.digistore_product_id, w.subdomain
             FROM cross_community_recommendations r
             JOIN webapps w ON w.id = r.target_webapp_id
             JOIN tenants t ON t.id = w.tenant_id
             WHERE r.user_id = ? AND r.status IN ('pending','shown') AND w.status = 'active' AND w.visibility != 'secret'
               AND t.owner_user_id = ?",
            [$userId, $sourceOwner]
        );

        $joined = [];
        $skippedPaid = [];
        foreach ($recs ?: [] as $r) {
            $wid = (int)$r->target_webapp_id;

            /* v1.2: Paid \u{00fc}berspringen — User muss explizit kaufen */
            if (($r->visibility ?? '') === 'paid' || $this->isPaidCommunity($wid)['paid']) {
                $skippedPaid[] = [
                    'webapp_id' => $wid,
                    'name'      => $r->name,
                    'buy_url'   => 'https://' . $r->subdomain . '.glulando.de/join?u=' . $userId,
                ];
                continue;
            }

            $ex = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$userId, $wid]);
            if (!$ex) {
                $this->db->insert("INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())", [$userId, $wid]);
                $this->db->execute("UPDATE webapps SET members_count = members_count + 1 WHERE id = ?", [$wid]);
            }
            $this->db->execute("UPDATE cross_community_recommendations SET status = 'joined', acted_at = NOW() WHERE user_id = ? AND target_webapp_id = ?", [$userId, $wid]);
            $joined[] = ['webapp_id' => $wid, 'name' => $r->name];
        }

        Response::success([
            'joined'       => $joined,
            'count'        => count($joined),
            'skipped_paid' => $skippedPaid,
        ]);
    }

    /** POST /api/v1/cross-community/dismiss/{webappId} */
    public function dismiss(array $params = []): void
    {
        $userId = $this->getUserId();
        $wid = (int)($params['webappId'] ?? 0);
        $this->db->execute("UPDATE cross_community_recommendations SET status = 'dismissed', acted_at = NOW() WHERE user_id = ? AND target_webapp_id = ?", [$userId, $wid]);
        Response::success(null, 'ok');
    }

    /**
     * Cron: Discovery-Email — sprachgesteuert via webapps.language
     * v1.4: Empfehlungen sind durch generateRecommendations() bereits
     *       Owner-isoliert; der Recs-Query filtert zusaetzlich auf den
     *       Owner der aktiven Community.
     */
    public static function cronSendDiscoveryEmails(): void
    {
        $db = Database::getInstance();

        $users = $db->query(
            "SELECT u.id, u.email, u.name, u.first_name, u.active_webapp_id,
                    w.name as community_name, w.subdomain, w.primary_color, w.language,
                    t.owner_user_id
             FROM users u
             JOIN webapps w ON w.id = u.active_webapp_id
             JOIN tenants t ON t.id = w.tenant_id
             WHERE u.role IN ('free','member')
               AND u.created_at BETWEEN DATE_SUB(NOW(), INTERVAL 6 HOUR) AND DATE_SUB(NOW(), INTERVAL 2 HOUR)
               AND u.id NOT IN (SELECT DISTINCT user_id FROM cross_community_recommendations WHERE email_sent = 1)
             LIMIT 50"
        );

        if (empty($users)) return;

        foreach ($users as $u) {
            $uid = (int)$u->id;
            $wid = (int)($u->active_webapp_id ?? 0);
            $ownerId = (int)($u->owner_user_id ?? 0);
            $lang = in_array($u->language ?? 'de', ['de', 'en']) ? $u->language : 'de';

            $ctrl = new self();
            $existing = $db->query("SELECT id FROM cross_community_recommendations WHERE user_id = ? LIMIT 1", [$uid]);
            if (empty($existing)) {
                $ctrl->generateRecommendations($uid, $wid);
            }

            // v1.4: Recs strikt auf Communities desselben Coaches begrenzen.
            $recs = $db->query(
                "SELECT w.name, w.emoji, w.niche, w.subdomain
                 FROM cross_community_recommendations r
                 JOIN webapps w ON w.id = r.target_webapp_id
                 JOIN tenants t ON t.id = w.tenant_id
                 WHERE r.user_id = ? AND r.status IN ('pending','shown') AND w.status = 'active'
                   AND t.owner_user_id = ?
                 ORDER BY r.match_score DESC LIMIT 5",
                [$uid, $ownerId]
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

            $recCount = count($recs);
            $html = "<p>" . self::t($lang, 'email_greeting', $displayName) . "</p>
<p>" . self::t($lang, 'email_intro', $u->community_name) . "</p>
<p>" . self::t($lang, 'email_found', $recCount) . "</p>
<table style=\"width:100%;margin:16px 0\">{$listHtml}</table>
<p style=\"text-align:center;margin:24px 0\">
  <a href=\"{$link}\" style=\"display:inline-block;padding:14px 32px;background:{$color};color:#fff;text-decoration:none;border-radius:10px;font-weight:700;font-size:16px\">" . self::t($lang, 'email_cta') . "</a>
</p>
<p style=\"color:#64748b;font-size:13px\">" . self::t($lang, 'email_footer') . "</p>";

            try {
                $mail = new MailService();
                $mail->send($wid, $u->email, self::t($lang, 'email_subject'), $html);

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
