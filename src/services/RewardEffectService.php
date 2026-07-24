<?php
/**
 * glulando.de — Reward Effect Service v1.3.1
 * Zentrale Logik fuer das Anwenden von Reward-Effekten nach einer Einloesung.
 *
 * v1.3.1 (24.07.2026): FIX — "W\u{00E4}hle" stand in EINFACHEN Quotes und
 *       wurde dem Member als Rohtext angezeigt. PHP interpretiert \u{...}
 *       nur in doppelten Quotes. Umlaut jetzt direkt als UTF-8.
 * v1.3 (24.07.2026): + feed_takeover (7-Tage-Pin, eigener Slot) und
 *       name_highlight (farbiger Name + Kennzeichnung, 90 Tage).
 *       Ersetzen coaching_discount und event_vip, die beide manuelle
 *       Nacharbeit ausserhalb der Plattform erforderten. Die alten
 *       Handler bleiben erhalten, damit bereits vergebene Perks
 *       weiterhin korrekt gerendert werden.
 * v1.2: Badge erzeugt sichtbaren Feed-Post.
 *
 * Wird von GamificationController::redeem() aufgerufen.
 * Jeder Reward-Type hat seinen eigenen Handler. Faellt ein Type aus dem Schema,
 * wird die Einloesung trotzdem gespeichert (no-op), damit die UI nicht bricht.
 *
 * Perks werden in der user_perks-Tabelle abgelegt und vom Frontend gerendert.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class RewardEffectService
{
    private Database $db;

    /** Dauer des Feed-Takeover in Tagen (Default, ueberschreibbar via reward_reference_id) */
    private const TAKEOVER_DAYS = 7;

    /** Dauer des Namens-Highlights in Tagen (Default) */
    private const HIGHLIGHT_DAYS = 90;

    /** Erlaubte Highlight-Farben. Frontend mappt diese auf CSS-Klassen. */
    private const HIGHLIGHT_COLORS = ['gold', 'violet', 'cyan', 'emerald'];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Wendet den Reward-Effekt an.
     */
    public function apply(object $reward, int $userId, int $webappId, int $redemptionId, array $context = []): array
    {
        $type = $reward->reward_type ?? 'custom';
        switch ($type) {
            case 'badge':            return $this->grantBadge($reward, $userId, $webappId, $redemptionId);
            case 'avatar_frame':     return $this->grantAvatarFrame($reward, $userId, $webappId, $redemptionId);
            case 'post_boost':       return $this->grantPostBoost($reward, $userId, $webappId, $redemptionId, $context);
            case 'feed_takeover':    return $this->grantFeedTakeover($reward, $userId, $webappId, $redemptionId);
            case 'name_highlight':   return $this->grantNameHighlight($reward, $userId, $webappId, $redemptionId);
            case 'multiplier':       return $this->grantMultiplier($reward, $userId, $webappId, $redemptionId);
            case 'referral_boost':   return $this->grantReferralBoost($reward, $userId, $webappId, $redemptionId);
            case 'super_like':       return $this->grantSuperLike($reward, $userId, $webappId, $redemptionId);
            case 'ai_premium':       return $this->grantAiPremium($reward, $userId, $webappId, $redemptionId);
            case 'coach_dm':         return $this->grantCoachDm($reward, $userId, $webappId, $redemptionId);
            case 'pdf_unlock':       return $this->grantPdfUnlock($reward, $userId, $webappId, $redemptionId);
            case 'event_vip':        return $this->grantEventVip($reward, $userId, $webappId, $redemptionId);
            case 'coaching_discount':return $this->grantCoachingDiscount($reward, $userId, $webappId, $redemptionId);
            case 'space_premium':    return $this->grantSpacePremium($reward, $userId, $webappId, $redemptionId);
        }
        return ['type' => $type, 'message' => 'Eingeloest.'];
    }

    private function createPerk(int $webappId, int $userId, string $type, ?string $value, ?array $meta, ?string $expiresAt, int $rewardId, int $redemptionId): int
    {
        return (int)$this->db->insert(
            "INSERT INTO user_perks (webapp_id, user_id, perk_type, perk_value, meta, reward_id, redemption_id, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$webappId, $userId, $type, $value, $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null, $rewardId, $redemptionId, $expiresAt]
        );
    }

    private function metaFromReward(object $r, array $defaults = []): array
    {
        $meta = $defaults;
        if (!empty($r->reward_reference_id)) $meta['reference_id'] = (int)$r->reward_reference_id;
        if (!empty($r->image_url))           $meta['image_url']    = $r->image_url;
        if (!empty($r->title))               $meta['title']        = $r->title;
        return $meta;
    }

    /**
     * BADGE: dauerhaft im Profil + im Achievement-Tab sichtbar + Feed-Post.
     */
    private function grantBadge(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $value = $r->reward_reference_id ? (string)$r->reward_reference_id : 'custom';
        $perkId = $this->createPerk($webappId, $userId, 'badge', $value, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);

        // member_achievements Mirror
        try {
            $achievementKey = 'reward_' . (int)$r->id;
            $title = (string)($r->title ?? 'Abzeichen');
            $icon = "\u{1F451}";
            $this->db->execute(
                "INSERT IGNORE INTO member_achievements (user_id, webapp_id, achievement_key, title, icon, notified)
                 VALUES (?, ?, ?, ?, ?, 0)",
                [$userId, $webappId, $achievementKey, $title, $icon]
            );
        } catch (\Throwable $e) {
            error_log('[grantBadge member_achievements] ' . $e->getMessage());
        }

        // Feed-Post erstellen
        try {
            $user = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$userId]);
            $name = $user ? (string)$user->name : 'Ein Member';
            $badgeTitle = (string)($r->title ?? 'Abzeichen');
            $content = "\u{1F389} " . $name . " hat das Abzeichen \u{1F451} " . $badgeTitle . " freigeschaltet! Gl\u{00FC}ckwunsch! \u{1F31F}";
            $meta = json_encode(['type' => 'achievement', 'badge_reward_id' => (int)$r->id, 'badge_title' => $badgeTitle], JSON_UNESCAPED_UNICODE);
            $this->db->insert(
                "INSERT INTO posts (webapp_id, user_id, content, metadata, moderation_status, is_ai_generated)
                 VALUES (?, ?, ?, ?, 'approved', 0)",
                [$webappId, $userId, $content, $meta]
            );
        } catch (\Throwable $e) {
            error_log('[grantBadge feed_post] ' . $e->getMessage());
        }

        return ['type' => 'badge', 'perk_id' => $perkId, 'message' => 'Abzeichen freigeschaltet!'];
    }

    private function grantAvatarFrame(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $this->db->execute(
            "UPDATE user_perks SET consumed_at = NOW()
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'avatar_frame' AND consumed_at IS NULL",
            [$userId, $webappId]
        );
        $value = $r->reward_reference_id ? (string)$r->reward_reference_id : 'gold';
        $perkId = $this->createPerk($webappId, $userId, 'avatar_frame', $value, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);
        return ['type' => 'avatar_frame', 'perk_id' => $perkId, 'message' => 'Avatar-Rahmen aktiviert!'];
    }

    private function grantPostBoost(object $r, int $userId, int $webappId, int $redemptionId, array $ctx): array
    {
        $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
        $perkId = $this->createPerk($webappId, $userId, 'post_boost_voucher', null, $this->metaFromReward($r), $expires, (int)$r->id, $redemptionId);
        return ['type' => 'post_boost', 'perk_id' => $perkId, 'message' => 'Boost-Gutschein erhalten! Wende ihn auf einen Post an.'];
    }

    /**
     * FEED-TAKEOVER: Gutschein fuer einen 7-Tage-Pin ganz oben im Feed.
     *
     * Bewusst als Voucher (nicht sofort angewendet): der Member soll selbst
     * entscheiden, WELCHER Post die Woche oben steht. Eingeloest wird er
     * ueber FeedTakeoverController::apply().
     *
     * Der Voucher laeuft nach 60 Tagen ab — laenger als der Post-Boost (30),
     * weil der Member auf den richtigen Beitrag warten koennen soll.
     */
    private function grantFeedTakeover(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $days = (int)($r->reward_reference_id ?: self::TAKEOVER_DAYS);
        if ($days < 1 || $days > 30) $days = self::TAKEOVER_DAYS;

        $expires = date('Y-m-d H:i:s', strtotime('+60 days'));
        $meta = $this->metaFromReward($r, ['days' => $days]);
        $perkId = $this->createPerk($webappId, $userId, 'feed_takeover_voucher', (string)$days, $meta, $expires, (int)$r->id, $redemptionId);

        return [
            'type'    => 'feed_takeover',
            'perk_id' => $perkId,
            'days'    => $days,
            'message' => "Feed-Takeover erhalten! W\u{00E4}hle einen Post — er steht {$days} Tage ganz oben.",
        ];
    }

    /**
     * NAMENS-HIGHLIGHT: farbiger Name + Kennzeichnung fuer 90 Tage.
     *
     * Wie beim Avatar-Rahmen wird ein evtl. bestehendes Highlight beendet,
     * damit nie zwei gleichzeitig aktiv sind (sonst waere unklar, welche
     * Farbe gilt). Die Farbe kommt aus dem Titel; Fallback ist gold.
     */
    private function grantNameHighlight(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        // Bestehendes Highlight beenden (nur eines gleichzeitig)
        $this->db->execute(
            "UPDATE user_perks SET consumed_at = NOW()
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'name_highlight' AND consumed_at IS NULL",
            [$userId, $webappId]
        );

        // Farbe bestimmen: Titel-Match > Default
        $color = 'gold';
        $titleLower = mb_strtolower((string)($r->title ?? ''));
        foreach (self::HIGHLIGHT_COLORS as $c) {
            if (str_contains($titleLower, $c)) { $color = $c; break; }
        }

        $days = self::HIGHLIGHT_DAYS;
        $expires = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
        $meta = $this->metaFromReward($r, ['color' => $color, 'days' => $days]);
        $perkId = $this->createPerk($webappId, $userId, 'name_highlight', $color, $meta, $expires, (int)$r->id, $redemptionId);

        return [
            'type'       => 'name_highlight',
            'perk_id'    => $perkId,
            'color'      => $color,
            'expires_at' => $expires,
            'message'    => 'Dein Name leuchtet jetzt ' . $days . ' Tage lang!',
        ];
    }

    private function grantMultiplier(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $days = (int)($r->reward_reference_id ?: 7);
        $expires = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
        $perkId = $this->createPerk($webappId, $userId, 'multiplier', '2x', $this->metaFromReward($r, ['factor' => 2.0, 'days' => $days]), $expires, (int)$r->id, $redemptionId);
        return ['type' => 'multiplier', 'perk_id' => $perkId, 'message' => $days . ' Tage doppelte Punkte aktiv!'];
    }

    private function grantReferralBoost(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $days = (int)($r->reward_reference_id ?: 7);
        $expires = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
        $perkId = $this->createPerk($webappId, $userId, 'referral_boost', '2x', $this->metaFromReward($r, ['factor' => 2.0]), $expires, (int)$r->id, $redemptionId);
        return ['type' => 'referral_boost', 'perk_id' => $perkId, 'message' => 'Referral-Boost aktiv!'];
    }

    private function grantSuperLike(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $perkId = $this->createPerk($webappId, $userId, 'super_like_voucher', null, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);
        return ['type' => 'super_like', 'perk_id' => $perkId, 'message' => 'Super-Reaktion freigeschaltet!'];
    }

    private function grantAiPremium(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $count = (int)($r->reward_reference_id ?: 5);
        $perkId = $this->createPerk($webappId, $userId, 'ai_premium_credits', (string)$count, $this->metaFromReward($r, ['credits' => $count]), null, (int)$r->id, $redemptionId);
        return ['type' => 'ai_premium', 'perk_id' => $perkId, 'message' => $count . ' Premium-KI-Antworten erhalten!'];
    }

    private function grantCoachDm(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $perkId = $this->createPerk($webappId, $userId, 'coach_dm_voucher', null, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);
        return ['type' => 'coach_dm', 'perk_id' => $perkId, 'message' => 'Direkter Draht zum Coach freigeschaltet!'];
    }

    private function grantPdfUnlock(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $value = $r->reward_reference_id ? (string)$r->reward_reference_id : null;
        $perkId = $this->createPerk($webappId, $userId, 'pdf_unlock', $value, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);
        return ['type' => 'pdf_unlock', 'perk_id' => $perkId, 'message' => 'PDF freigeschaltet!'];
    }

    /** @deprecated seit v1.3 — bleibt fuer Alt-Perks erhalten */
    private function grantEventVip(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $days = (int)($r->reward_reference_id ?: 90);
        $expires = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
        $perkId = $this->createPerk($webappId, $userId, 'event_vip', 'all', $this->metaFromReward($r, ['days' => $days]), $expires, (int)$r->id, $redemptionId);
        return ['type' => 'event_vip', 'perk_id' => $perkId, 'message' => 'VIP-Pass aktiv fuer ' . $days . ' Tage!'];
    }

    /** @deprecated seit v1.3 — bleibt fuer Alt-Perks erhalten */
    private function grantCoachingDiscount(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $percent = (int)($r->reward_reference_id ?: 10);
        $code = 'CDP-' . strtoupper(substr(md5($userId . '-' . $redemptionId . '-' . time()), 0, 8));
        $perkId = $this->createPerk($webappId, $userId, 'coaching_discount', $code, $this->metaFromReward($r, ['percent' => $percent]), null, (int)$r->id, $redemptionId);
        return ['type' => 'coaching_discount', 'perk_id' => $perkId, 'code' => $code, 'message' => $percent . '% Rabatt-Code: ' . $code];
    }

    private function grantSpacePremium(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $value = $r->reward_reference_id ? (string)$r->reward_reference_id : null;
        $perkId = $this->createPerk($webappId, $userId, 'space_premium', $value, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);
        return ['type' => 'space_premium', 'perk_id' => $perkId, 'message' => 'Premium-Space freigeschaltet!'];
    }
}
