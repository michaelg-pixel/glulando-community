<?php
/**
 * glulando.de — GamificationService v1.9
 * v1.9 (27.07.2026): LEVEL ENTKOPPELT VOM GUTHABEN.
 *       Bisher galt: Level = balance = (verdient − ausgegeben). Wer Punkte
 *       einloeste (Praemie, Kurs, Bundle), verlor dadurch Level und
 *       Leaderboard-Position — ein Mitglied wurde also fuer das Nutzen des
 *       Systems bestraft. Das ist unfair und bremst genau das Verhalten, das
 *       die Gamification erzeugen soll.
 *       Neu:
 *         - LEVEL + xp_total + Leaderboard = LIFETIME-Punkte
 *           (nur type IN 'earn','admin','refund' — 'spend' zaehlt NICHT dagegen)
 *         - balance (ausgebbares Guthaben) = verdient − ausgegeben (unveraendert)
 *       getProfile() liefert zusaetzlich 'lifetime_points' und 'points_spent',
 *       damit das Frontend beides sauber trennen kann. Der Fortschrittsbalken
 *       rechnet jetzt mit den Lifetime-Punkten -> er faellt beim Einloesen
 *       nie zurueck. Einmalige Nachberechnung der Bestandsdaten per SQL.
 * v1.8 (23.07.2026): getLevelLadder() ergaenzt. Das Frontend hatte die
 *       Schwellen dupliziert (GL_LEVEL_LADDER in admin-gamification.js) —
 *       zwei Wahrheiten, die bei der naechsten Aenderung auseinanderlaufen.
 *       Jetzt liefert das Backend die Leiter aus; das Frontend nutzt seine
 *       lokale Kopie nur noch als Fallback.
 * v1.7: FIX Fortschrittsbalken + Max-Level-Anzeige.
 *       Das Frontend rechnete den Balken als balance / next_level_at.
 *       Das ist falsch: wer gerade Level 3 erreicht hat (5.000 P bei
 *       naechster Stufe 15.000) sah 33% statt 0% — der Balken sprang
 *       beim Level-Up nie auf null zurueck. Mit den alten engen
 *       Schwellen fiel das kaum auf, mit 15k->40k wird es offensichtlich.
 *       Korrekt ist der Fortschritt INNERHALB der Stufe:
 *         (punkte - level_min_at) / (next_level_at - level_min_at)
 *       Dafuer liefert das Profil jetzt 'level_min_at' (untere Schwelle)
 *       und den fertig berechneten 'level_progress' (0-100), damit jedes
 *       Frontend dieselbe Zahl nutzt und der Fehler sich nicht wiederholt.
 *       Bei Max-Level: level_progress = 100, next_level_at = null.
 * v1.6: LEVEL-REBALANCE. Die alten Schwellen (500/1500/4000/10000) waren
 *       viel zu niedrig: ein normal aktives Mitglied erreichte Level 2 am
 *       ERSTEN Tag (Onboarding-Boni 185 P + Abzeichen-Punkte reichten
 *       allein) und Level 5 nach ~8 Wochen. Danach gab es nichts mehr —
 *       bei einem Lifetime-Produkt zu frueh. Real gemessen: 395 Punkte an
 *       EINEM Tag bei nur 9 Aktionen.
 *       Neu: Schwellen angehoben UND Level 6-8 ergaenzt. Level 5 ist jetzt
 *       echtes Prestige (~1 Jahr), Level 8 ein Mehrjahresziel.
 *       Zusammen mit gesenkten Punktwerten (Post 70->40, Kommentar 30->15,
 *       KI-Chat 20->10) ergibt sich: normal aktiv -> Lv2 nach 7 Tagen,
 *       Lv5 nach ~1,2 Jahren.
 *       Praemienpreise bleiben BEWUSST unveraendert — durch die gesenkten
 *       Punktwerte werden sie automatisch wertvoller.
 * v1.5: Additives Stacking — User-Perk + Campaign werden ADDIERT statt MAX.
 *       Vorher: bei Campaign 2.0 + Perk 2.0 wurde nur 2.0 angewendet (Perk = wirkungslos).
 *       Jetzt: Campaign 2.0 + Perk 2.0 → effektiv 3.0 (Campaign + Perk-Bonus 1.0).
 *       Der gekaufte Perk bringt damit IMMER spürbaren Mehrwert.
 * v1.4: User-Perk-Multiplier (multiplier / referral_boost aus user_perks)
 * v1.3: points_multiplier Support (zeitlich begrenzte Doppelpunkte-Kampagnen)
 * v1.2: Fix Punkte-Notification Unicode-Escape
 * v1.1: In-App Notification + Achievement-Auto-Check
 * v1.0: Automatische Punktevergabe, Streak-Tracking, Level-Berechnung
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class GamificationService
{
    private Database $db;

    /**
     * v1.6: Rebalanced. Abstaende wachsen bewusst progressiv
     * (1k / 5k / 15k / 40k / 80k / 150k / 300k), damit jede Stufe
     * spuerbar mehr Einsatz kostet als die vorherige.
     */
    private const LEVELS = [
        1 => ['name' => 'Einsteiger',             'min' => 0],
        2 => ['name' => 'Content Creator',        'min' => 1000],
        3 => ['name' => 'Digitaler Unternehmer',  'min' => 5000],
        4 => ['name' => 'Online-Profi',           'min' => 15000],
        5 => ['name' => 'Business-Veteran',       'min' => 40000],
        6 => ['name' => 'Mentor',                 'min' => 80000],
        7 => ['name' => 'Legende',                'min' => 150000],
        8 => ['name' => 'Hall of Fame',           'min' => 300000],
    ];

    private const STREAK_BONUSES = [
        7  => 50,
        30 => 200,
        90 => 500,
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * v1.8: Level-Leiter fuer die Frontend-Anzeige.
     * Damit die Schwellen NUR hier definiert sind und nicht in jedem
     * Frontend erneut gepflegt werden muessen.
     */
    public function getLevelLadder(): array
    {
        $out = [];
        foreach (self::LEVELS as $lv => $info) {
            $out[] = [
                'lv'   => $lv,
                'name' => $info['name'],
                'min'  => (int)$info['min'],
            ];
        }
        return $out;
    }

    /**
     * v1.9: Verdiente (Lifetime) und ausgegebene Punkte in EINEM Query.
     * - earned: Grundlage fuer Level, xp_total, Leaderboard (Ausgaben zaehlen NICHT dagegen)
     * - spent:  Summe aller Einloesungen
     * - balance = earned - spent (ausgebbares Guthaben)
     *
     * @return array{earned:int,spent:int,balance:int}
     */
    private function pointTotals(int $webappId, int $userId): array
    {
        $row = $this->db->queryOne(
            "SELECT
                COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE 0 END), 0) AS earned,
                COALESCE(SUM(CASE WHEN type = 'spend' THEN points ELSE 0 END), 0) AS spent
             FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        $earned = (int)($row->earned ?? 0);
        $spent  = (int)($row->spent ?? 0);
        return [
            'earned'  => $earned,
            'spent'   => $spent,
            'balance' => $earned - $spent,
        ];
    }

    /** v1.9: Level-Nummer + Name fuer eine Lifetime-Punktzahl. */
    private function levelFor(int $lifetimePoints): array
    {
        $level = 1; $name = 'Einsteiger';
        foreach (self::LEVELS as $lv => $info) {
            if ($lifetimePoints >= $info['min']) { $level = $lv; $name = $info['name']; }
        }
        return [$level, $name];
    }

    /**
     * Punkte für eine Aktion vergeben (mit Checks)
     * Returns: ['points'=>int, 'label'=>str, 'icon'=>str, 'achievements'=>array, 'level_up'=>bool, 'multiplier'=>float]
     */
    public function award(int $webappId, int $userId, string $actionKey, ?int $refId = null): ?array
    {
        // Earn Rule laden (webapp-spezifisch oder global fallback)
        $rule = $this->db->queryOne(
            "SELECT * FROM gamification_earn_rules
             WHERE action_key = ? AND (webapp_id = ? OR webapp_id = 0) AND status = 'active'
             ORDER BY webapp_id DESC LIMIT 1",
            [$actionKey, $webappId]
        );
        if (!$rule) return null;

        // Einmalig-Check
        if ($rule->is_once) {
            $exists = $this->db->queryOne(
                "SELECT id FROM gamification_points
                 WHERE user_id = ? AND webapp_id = ? AND reference_type = ?",
                [$userId, $webappId, $actionKey]
            );
            if ($exists) return null;
        }

        // Tages-Limit prüfen
        if ($rule->max_per_day) {
            $today = $this->db->queryOne(
                "SELECT COUNT(*) as c FROM gamification_points
                 WHERE user_id = ? AND webapp_id = ? AND reference_type = ? AND DATE(created_at) = CURDATE()",
                [$userId, $webappId, $actionKey]
            );
            if ((int)$today->c >= $rule->max_per_day) return null;
        }

        // ─── v1.5: ADDITIVES STACKING ───────────────────────────
        // Campaign (webapp-weit) und User-Perk werden addiert.
        // Beispiel: Campaign ×2 + User-Perk ×2 → effektiv ×3
        //   (Campaign 2.0 + Perk-Bonus (2.0 - 1.0) = 3.0)
        // So bringt der gekaufte Perk immer Mehrwert.

        // 1. Campaign-Faktor ermitteln (webapp-weit, aus earn_rule)
        $campaignFactor = 1.0;
        if (!empty($rule->points_multiplier) && (float)$rule->points_multiplier > 1.0) {
            $expiresAt = $rule->multiplier_expires_at ?? null;
            if ($expiresAt === null || strtotime($expiresAt) > time()) {
                $campaignFactor = (float)$rule->points_multiplier;
            }
        }

        // 2. User-Perk laden (multiplier global + referral_boost nur bei member_referral)
        $perkTypes = ['multiplier'];
        if ($actionKey === 'member_referral') $perkTypes[] = 'referral_boost';
        $ph = implode(',', array_fill(0, count($perkTypes), '?'));
        $perk = $this->db->queryOne(
            "SELECT perk_type, meta FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type IN ($ph)
               AND consumed_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at DESC LIMIT 1",
            array_merge([$userId, $webappId], $perkTypes)
        );
        $userBonus = 0.0;
        $perkType = null;
        if ($perk) {
            $meta = is_string($perk->meta) ? (json_decode($perk->meta, true) ?: []) : ($perk->meta ?: []);
            $userFactor = (float)($meta['factor'] ?? 2.0);
            if ($userFactor > 1.0) {
                $userBonus = $userFactor - 1.0;  // additive Differenz zur 1.0-Basis
                $perkType = $perk->perk_type;
            }
        }

        // 3. Additive Kombination
        $multiplier = $campaignFactor + $userBonus;
        $multiplierActive = $multiplier > 1.0;
        $multiplierSource = null;
        if ($campaignFactor > 1.0 && $userBonus > 0) {
            $multiplierSource = 'stacked';
        } elseif ($userBonus > 0) {
            $multiplierSource = $perkType;
        } elseif ($campaignFactor > 1.0) {
            $multiplierSource = 'campaign';
        }

        $basePoints = (int)$rule->points;
        $actualPoints = (int)round($basePoints * $multiplier);

        // Label mit Bonus-Hinweis wenn Multiplier aktiv
        $displayLabel = $rule->label;
        if ($multiplierActive && $multiplier >= 2.0) {
            // 2.0 → "2", 3.0 → "3", 2.5 → "2.5"
            $multStr = (fmod($multiplier, 1.0) === 0.0)
                ? number_format($multiplier, 0)
                : number_format($multiplier, 1);
            $displayLabel = $rule->label . " \u{00D7}" . $multStr . " Bonus";
        }

        // Level vor Vergabe (für Level-Up-Detection)
        $oldLevel = $this->getCurrentLevel($webappId, $userId);

        // Punkte vergeben (mit Multiplikator)
        $this->db->insert(
            "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type, reference_id)
             VALUES (?, ?, ?, 'earn', ?, ?, ?)",
            [$webappId, $userId, $actualPoints, $displayLabel, $actionKey, $refId]
        );

        // Streak + Level aktualisieren
        $this->updateStreak($webappId, $userId);
        $this->updateLevel($webappId, $userId);

        $newLevel = $this->getCurrentLevel($webappId, $userId);
        $levelUp = $newLevel > $oldLevel;

        // In-App Notification
        $this->createPointsNotification($webappId, $userId, $actualPoints, $displayLabel, (string)$rule->icon);

        // Level-Up Notification + Push
        if ($levelUp) {
            $this->notifyLevelUp($webappId, $userId, $newLevel);
        }

        // Achievement-Check (Auto-Badges)
        $achievements = [];
        try {
            $achievements = (new AchievementService())->checkAfterAward($webappId, $userId, $actionKey);
        } catch (\Throwable $e) {
            error_log("Achievement check failed: " . $e->getMessage());
        }

        return [
            'points'             => $actualPoints,
            'base_points'        => $basePoints,
            'multiplier'         => $multiplier,
            'multiplier_source'  => $multiplierSource,
            'label'              => $displayLabel,
            'icon'               => $rule->icon,
            'achievements'       => $achievements,
            'level_up'           => $levelUp,
            'new_level'          => $newLevel,
        ];
    }

    /**
     * In-App Notification beim Punktegewinn
     */
    private function createPointsNotification(int $webappId, int $userId, int $points, string $label, string $icon): void
    {
        try {
            $title   = $icon . ' +' . $points . ' Punkte';
            $message = "Du hast {$points} Punkte erhalten f\u{00FC}r: {$label}";
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link)
                 VALUES (?, ?, 'gamification_points', ?, ?, '/rewards')",
                [$userId, $webappId, $title, $message]
            );
        } catch (\Throwable $e) {
            error_log("createPointsNotification Error: " . $e->getMessage());
        }
    }

    /**
     * Level-Up Notification + Push (Milestone)
     */
    private function notifyLevelUp(int $webappId, int $userId, int $newLevel): void
    {
        $levelName = self::LEVELS[$newLevel]['name'] ?? 'Level ' . $newLevel;
        try {
            $title   = "\u{1F389} Level " . $newLevel . " erreicht!";
            $message = "Gl\u{00FC}ckwunsch! Du bist jetzt: " . $levelName;
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link)
                 VALUES (?, ?, 'level_up', ?, ?, '/rewards')",
                [$userId, $webappId, $title, $message]
            );

            try {
                $push = new PushService();
                $push->sendToUser($userId, $webappId, [
                    'title' => $title,
                    'body'  => $message,
                    'data'  => ['url' => '/rewards'],
                ], 'admin_pushes');
            } catch (\Throwable $e) {
                error_log("LevelUp Push Error: " . $e->getMessage());
            }
        } catch (\Throwable $e) {
            error_log("notifyLevelUp Error: " . $e->getMessage());
        }
    }

    private function getCurrentLevel(int $webappId, int $userId): int
    {
        $row = $this->db->queryOne(
            "SELECT level FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        return (int)($row->level ?? 1);
    }

    /**
     * Streak aktualisieren
     */
    public function updateStreak(int $webappId, int $userId): void
    {
        $row = $this->db->queryOne(
            "SELECT * FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        $today = date('Y-m-d');

        if (!$row) {
            $this->db->insert(
                "INSERT INTO user_gamification (user_id, webapp_id, streak_days, streak_best, last_activity_date)
                 VALUES (?, ?, 1, 1, ?)",
                [$userId, $webappId, $today]
            );
            return;
        }

        if ($row->last_activity_date === $today) return;

        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $newStreak = ($row->last_activity_date === $yesterday) ? $row->streak_days + 1 : 1;
        $best = max($newStreak, $row->streak_best);

        $this->db->execute(
            "UPDATE user_gamification SET streak_days = ?, streak_best = ?, last_activity_date = ? WHERE user_id = ? AND webapp_id = ?",
            [$newStreak, $best, $today, $userId, $webappId]
        );

        // Streak-Bonus vergeben
        foreach (self::STREAK_BONUSES as $days => $bonus) {
            if ($newStreak === $days) {
                $label = "\u{1F525} {$days}-Tage-Streak Bonus!";
                $exists = $this->db->queryOne(
                    "SELECT id FROM gamification_points WHERE user_id = ? AND webapp_id = ? AND reason = ? AND DATE(created_at) = CURDATE()",
                    [$userId, $webappId, $label]
                );
                if (!$exists) {
                    $this->db->insert(
                        "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type)
                         VALUES (?, ?, ?, 'earn', ?, 'streak')",
                        [$webappId, $userId, $bonus, $label]
                    );
                }
            }
        }
    }

    /**
     * Level berechnen und aktualisieren.
     * v1.9: Basis sind die LIFETIME-Punkte (verdient), NICHT das Guthaben —
     * Einloesungen duerfen kein Level kosten. xp_total (auch Leaderboard-Sortierung)
     * spiegelt damit die Lebensleistung, nicht den Kontostand.
     */
    public function updateLevel(int $webappId, int $userId): void
    {
        $t = $this->pointTotals($webappId, $userId);
        $lifetime = $t['earned'];
        [$level, $name] = $this->levelFor($lifetime);

        $this->db->execute(
            "INSERT INTO user_gamification (user_id, webapp_id, xp_total, level, level_name)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE xp_total = ?, level = ?, level_name = ?",
            [$userId, $webappId, $lifetime, $level, $name, $lifetime, $level, $name]
        );
    }

    /**
     * Member-Profil laden (Balance, Level, Streak)
     *
     * v1.9: 'balance' = ausgebbares Guthaben (verdient − ausgegeben).
     *   Level + Fortschritt rechnen mit 'lifetime_points' (nur verdient),
     *   damit der Balken beim Einloesen NICHT zurueckfaellt.
     * v1.7: level_min_at + level_progress ergaenzt.
     *   Der Fortschritt MUSS innerhalb der Stufe gerechnet werden:
     *     (punkte - level_min_at) / (next_level_at - level_min_at)
     *   Bei Max-Level: next_level_at = null, level_progress = 100.
     * v1.6: max_level + is_max_level
     * v1.5: + effective_multiplier (campaign + user-bonus, additiv)
     */
    public function getProfile(int $webappId, int $userId): array
    {
        $t        = $this->pointTotals($webappId, $userId);
        $lifetime = $t['earned'];
        $spent    = $t['spent'];
        $balance  = $t['balance'];

        $gam = $this->db->queryOne(
            "SELECT * FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );

        // v1.9: Level immer aus den Lifetime-Punkten ableiten — auch wenn
        // user_gamification noch einen alten (guthabenbasierten) Wert haelt.
        [$level, $levelName] = $this->levelFor($lifetime);
        $maxLevel = max(array_keys(self::LEVELS));
        $isMax = $level >= $maxLevel;

        $levelMin = (int)self::LEVELS[$level]['min'];
        $nextMin  = $isMax ? null : (int)self::LEVELS[$level + 1]['min'];

        // Fortschritt INNERHALB der aktuellen Stufe (0-100), Basis: Lifetime
        $progress = 100;
        $toNext = 0;
        if (!$isMax) {
            $span = max(1, $nextMin - $levelMin);           // Division durch 0 verhindern
            $done = max(0, $lifetime - $levelMin);
            $progress = (int)min(100, max(0, round($done / $span * 100)));
            $toNext = max(0, $nextMin - $lifetime);
        }

        // Aktive Kampagne prüfen (für Frontend-Hinweis)
        $campaign = $this->db->queryOne(
            "SELECT MAX(points_multiplier) as max_mult, MIN(multiplier_expires_at) as expires
             FROM gamification_earn_rules
             WHERE webapp_id = ? AND status = 'active' AND points_multiplier > 1.0
               AND (multiplier_expires_at IS NULL OR multiplier_expires_at > NOW())",
            [$webappId]
        );
        $activeCampaign = null;
        $campaignFactor = 1.0;
        if ($campaign && (float)($campaign->max_mult ?? 1.0) > 1.0) {
            $campaignFactor = (float)$campaign->max_mult;
            $activeCampaign = [
                'multiplier'  => $campaignFactor,
                'expires_at'  => $campaign->expires,
            ];
        }

        // Aktiver User-Perk-Multiplier
        $userPerk = $this->db->queryOne(
            "SELECT perk_type, meta, expires_at FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type IN ('multiplier','referral_boost')
               AND consumed_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at DESC LIMIT 1",
            [$userId, $webappId]
        );
        $activeUserBoost = null;
        $userBonus = 0.0;
        if ($userPerk) {
            $meta = is_string($userPerk->meta) ? (json_decode($userPerk->meta, true) ?: []) : ($userPerk->meta ?: []);
            $userFactor = (float)($meta['factor'] ?? 2.0);
            if ($userFactor > 1.0) $userBonus = $userFactor - 1.0;
            $activeUserBoost = [
                'type'        => $userPerk->perk_type,
                'factor'      => $userFactor,
                'expires_at'  => $userPerk->expires_at,
            ];
        }

        // v1.5: Effektiver Gesamt-Multiplier (additiv gestackt)
        $effectiveMultiplier = $campaignFactor + $userBonus;
        $stacked = ($campaignFactor > 1.0 && $userBonus > 0);

        return [
            'balance'              => $balance,          // ausgebbares Guthaben
            'lifetime_points'      => $lifetime,         // v1.9: Basis fuer Level
            'points_spent'         => $spent,            // v1.9
            'level'                => $level,
            'level_name'           => $levelName,
            'level_min_at'         => $levelMin,
            'next_level_at'        => $nextMin,
            'next_level_name'      => $isMax ? null : self::LEVELS[$level + 1]['name'],
            'points_to_next'       => $toNext,
            'level_progress'       => $progress,
            'max_level'            => $maxLevel,
            'is_max_level'         => $isMax,
            'streak_days'          => (int)($gam->streak_days ?? 0),
            'streak_best'          => (int)($gam->streak_best ?? 0),
            'active_campaign'      => $activeCampaign,
            'active_user_boost'    => $activeUserBoost,
            'effective_multiplier' => $effectiveMultiplier,
            'multiplier_stacked'   => $stacked,
        ];
    }

    /**
     * Leaderboard (Top N)
     */
    public function getLeaderboard(int $webappId, int $limit = 20): array
    {
        return $this->db->query(
            "SELECT ug.user_id, u.name, u.avatar_url, ug.xp_total, ug.level, ug.level_name, ug.streak_days
             FROM user_gamification ug
             JOIN users u ON u.id = ug.user_id
             WHERE ug.webapp_id = ? AND ug.xp_total > 0
             ORDER BY ug.xp_total DESC LIMIT ?",
            [$webappId, $limit]
        );
    }

    /**
     * Earn Rules für WebApp laden (mit global-Fallback)
     */
    public function getEarnRules(int $webappId): array
    {
        $custom = $this->db->query(
            "SELECT * FROM gamification_earn_rules WHERE webapp_id = ? AND status = 'active' ORDER BY sort_order",
            [$webappId]
        );
        if (count($custom) > 0) return $custom;

        return $this->db->query(
            "SELECT * FROM gamification_earn_rules WHERE webapp_id = 0 AND status = 'active' ORDER BY sort_order"
        );
    }

    /**
     * Standard-Earn-Rules für eine WebApp kopieren
     */
    public function seedEarnRules(int $webappId): int
    {
        $globals = $this->db->query("SELECT * FROM gamification_earn_rules WHERE webapp_id = 0");
        $count = 0;
        foreach ($globals as $g) {
            $exists = $this->db->queryOne(
                "SELECT id FROM gamification_earn_rules WHERE webapp_id = ? AND action_key = ?",
                [$webappId, $g->action_key]
            );
            if ($exists) continue;
            $this->db->insert(
                "INSERT INTO gamification_earn_rules (webapp_id, action_key, label, icon, points, category, max_per_day, is_once, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$webappId, $g->action_key, $g->label, $g->icon, $g->points, $g->category, $g->max_per_day, $g->is_once, $g->sort_order]
            );
            $count++;
        }
        return $count;
    }
}
