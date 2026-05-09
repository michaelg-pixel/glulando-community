<?php
/**
 * glulando.de — Reward Effect Service
 * Zentrale Logik fuer das Anwenden von Reward-Effekten nach einer Einloesung.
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

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Wendet den Reward-Effekt an.
     *
     * @param object $reward       Datensatz aus gamification_rewards
     * @param int    $userId       Empfaenger
     * @param int    $webappId     Tenant
     * @param int    $redemptionId ID der Einloesung
     * @param array  $context      Optionale Zusatzdaten (z.B. post_id beim Boost)
     * @return array               Daten fuer Frontend (perk_id, expires_at, message)
     */
    public function apply(object $reward, int $userId, int $webappId, int $redemptionId, array $context = []): array
    {
        $type = $reward->reward_type ?? 'custom';
        switch ($type) {
            case 'badge':            return $this->grantBadge($reward, $userId, $webappId, $redemptionId);
            case 'avatar_frame':     return $this->grantAvatarFrame($reward, $userId, $webappId, $redemptionId);
            case 'post_boost':       return $this->grantPostBoost($reward, $userId, $webappId, $redemptionId, $context);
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

    // ─── Helper: Perk anlegen ────────────────────────────────
    private function createPerk(int $webappId, int $userId, string $type, ?string $value, ?array $meta, ?string $expiresAt, int $rewardId, int $redemptionId): int
    {
        return (int)$this->db->insert(
            "INSERT INTO user_perks (webapp_id, user_id, perk_type, perk_value, meta, reward_id, redemption_id, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$webappId, $userId, $type, $value, $meta ? json_encode($meta) : null, $rewardId, $redemptionId, $expiresAt]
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

    // ─── BADGE: dauerhaft im Profil ──────────────────────────
    private function grantBadge(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $value = $r->reward_reference_id ? (string)$r->reward_reference_id : 'custom';
        $perkId = $this->createPerk($webappId, $userId, 'badge', $value, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);
        return ['type' => 'badge', 'perk_id' => $perkId, 'message' => 'Abzeichen freigeschaltet!'];
    }

    // ─── AVATAR FRAME: dauerhaft ums Avatar ──────────────────
    private function grantAvatarFrame(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        // Vorherigen aktiven Frame deaktivieren — nur 1 Frame gleichzeitig sichtbar
        $this->db->execute(
            "UPDATE user_perks SET consumed_at = NOW()
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'avatar_frame' AND consumed_at IS NULL",
            [$userId, $webappId]
        );
        $value = $r->reward_reference_id ? (string)$r->reward_reference_id : 'gold';
        $perkId = $this->createPerk($webappId, $userId, 'avatar_frame', $value, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);
        return ['type' => 'avatar_frame', 'perk_id' => $perkId, 'message' => 'Avatar-Rahmen aktiviert!'];
    }

    // ─── POST BOOST: 24h Pin (Gutschein-Pattern) ─────────────
    private function grantPostBoost(object $r, int $userId, int $webappId, int $redemptionId, array $ctx): array
    {
        // Speichert einen "Gutschein" — Member wendet ihn spaeter auf einen seiner Posts an
        $expires = date('Y-m-d H:i:s', strtotime('+30 days')); // Gutschein 30 Tage gueltig
        $perkId = $this->createPerk($webappId, $userId, 'post_boost_voucher', null, $this->metaFromReward($r), $expires, (int)$r->id, $redemptionId);
        return ['type' => 'post_boost', 'perk_id' => $perkId, 'message' => 'Boost-Gutschein erhalten! Wende ihn auf einen Post an.'];
    }

    // ─── MULTIPLIER: 7 Tage doppelte Punkte ──────────────────
    private function grantMultiplier(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $days = (int)($r->reward_reference_id ?? 7);
        $expires = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
        $perkId = $this->createPerk($webappId, $userId, 'multiplier', '2x', $this->metaFromReward($r, ['factor' => 2.0, 'days' => $days]), $expires, (int)$r->id, $redemptionId);
        return ['type' => 'multiplier', 'perk_id' => $perkId, 'message' => $days . ' Tage doppelte Punkte aktiv!'];
    }

    // ─── REFERRAL BOOST ──────────────────────────────────────
    private function grantReferralBoost(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $days = (int)($r->reward_reference_id ?? 7);
        $expires = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
        $perkId = $this->createPerk($webappId, $userId, 'referral_boost', '2x', $this->metaFromReward($r, ['factor' => 2.0]), $expires, (int)$r->id, $redemptionId);
        return ['type' => 'referral_boost', 'perk_id' => $perkId, 'message' => 'Referral-Boost aktiv!'];
    }

    // ─── SUPER LIKE: 1× Verbrauchs-Reaktion ──────────────────
    private function grantSuperLike(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $perkId = $this->createPerk($webappId, $userId, 'super_like_voucher', null, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);
        return ['type' => 'super_like', 'perk_id' => $perkId, 'message' => 'Super-Reaktion freigeschaltet!'];
    }

    // ─── AI PREMIUM: 5 erweiterte KI-Antworten ───────────────
    private function grantAiPremium(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $count = (int)($r->reward_reference_id ?? 5);
        $perkId = $this->createPerk($webappId, $userId, 'ai_premium_credits', (string)$count, $this->metaFromReward($r, ['credits' => $count]), null, (int)$r->id, $redemptionId);
        return ['type' => 'ai_premium', 'perk_id' => $perkId, 'message' => $count . ' Premium-KI-Antworten erhalten!'];
    }

    // ─── COACH DM: 1× direkte Nachricht ──────────────────────
    private function grantCoachDm(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $perkId = $this->createPerk($webappId, $userId, 'coach_dm_voucher', null, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);
        return ['type' => 'coach_dm', 'perk_id' => $perkId, 'message' => 'Direkter Draht zum Coach freigeschaltet!'];
    }

    // ─── PDF UNLOCK ──────────────────────────────────────────
    private function grantPdfUnlock(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $value = $r->reward_reference_id ? (string)$r->reward_reference_id : null;
        $perkId = $this->createPerk($webappId, $userId, 'pdf_unlock', $value, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);
        return ['type' => 'pdf_unlock', 'perk_id' => $perkId, 'message' => 'PDF freigeschaltet!'];
    }

    // ─── EVENT VIP ───────────────────────────────────────────
    private function grantEventVip(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $value = $r->reward_reference_id ? (string)$r->reward_reference_id : null;
        $perkId = $this->createPerk($webappId, $userId, 'event_vip', $value, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);
        return ['type' => 'event_vip', 'perk_id' => $perkId, 'message' => 'VIP-Event-Zugang freigeschaltet!'];
    }

    // ─── COACHING DISCOUNT ───────────────────────────────────
    private function grantCoachingDiscount(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $percent = (int)($r->reward_reference_id ?? 10);
        $code = 'CDP-' . strtoupper(substr(md5($userId . '-' . $redemptionId . '-' . time()), 0, 8));
        $perkId = $this->createPerk($webappId, $userId, 'coaching_discount', $code, $this->metaFromReward($r, ['percent' => $percent]), null, (int)$r->id, $redemptionId);
        return ['type' => 'coaching_discount', 'perk_id' => $perkId, 'code' => $code, 'message' => $percent . '% Rabatt-Code: ' . $code];
    }

    // ─── SPACE PREMIUM ───────────────────────────────────────
    private function grantSpacePremium(object $r, int $userId, int $webappId, int $redemptionId): array
    {
        $value = $r->reward_reference_id ? (string)$r->reward_reference_id : null;
        $perkId = $this->createPerk($webappId, $userId, 'space_premium', $value, $this->metaFromReward($r), null, (int)$r->id, $redemptionId);
        return ['type' => 'space_premium', 'perk_id' => $perkId, 'message' => 'Premium-Space freigeschaltet!'];
    }
}
