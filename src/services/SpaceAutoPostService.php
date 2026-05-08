<?php
/**
 * glulando.de — Space Auto-Post Service v1.2
 * v1.2 (2026-05-09): + AiComplianceTextRules am Ende des System-Prompts.
 *      EU KI-VO Art. 50 + UWG: KI-Identitaetsklarstellung,
 *      Werbekennzeichnung Affiliate-Links, vorsichtige Preisaussagen.
 * v1.1: Bugfixes
 *   - is_archived NULL-robust via COALESCE
 *   - SpaceNotificationService-Hook (Member-Push + Teaser-Upsell)
 *   - moderation_status aus INSERT entfernt (Tabelle hat NOT NULL DEFAULT 'approved')
 * v1.0: Initial
 *
 * Generiert KI-Posts direkt in Spaces (inkl. Paid-Spaces).
 * Komplett separat vom CommunityAutoPostController — kein Eingriff dort.
 *
 * Konfiguration pro Space in community_space_ai_config:
 *   autopost_enabled (0/1)
 *   autopost_frequency (Posts pro Woche, 1-7)
 *   autopost_topics (Themen-Hint fuer Prompt, optional)
 *   autopost_as ('coach' | 'expert' | 'mix')
 *   autopost_last_run (TIMESTAMP)
 *
 * Aufruf: SpaceAutoPostService::cronRun() — stuendlich, picked nur faellige Slots.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceAutoPostService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /** Hourly Cron-Entrypoint. Returns Anzahl erstellter Posts. */
    public static function cronRun(): int
    {
        $svc = new self();
        return $svc->run();
    }

    public function run(): int
    {
        $rows = $this->db->query(
            "SELECT sc.space_id, sc.webapp_id, sc.autopost_frequency, sc.autopost_topics,
                    sc.autopost_as, sc.autopost_last_run,
                    s.name AS space_name, s.description AS space_description, s.access_type
             FROM community_space_ai_config sc
             JOIN community_spaces s ON s.id = sc.space_id
             WHERE sc.autopost_enabled = 1
               AND s.status = 'active'
               AND COALESCE(s.is_archived, 0) = 0"
        );
        if (empty($rows)) return 0;

        $created = 0;
        foreach ($rows as $cfg) {
            try {
                if (!$this->isDue($cfg)) continue;
                $postId = $this->generateAndInsert($cfg);
                if ($postId) {
                    $this->db->execute(
                        "UPDATE community_space_ai_config SET autopost_last_run = NOW() WHERE space_id = ?",
                        [$cfg->space_id]
                    );
                    // v1.1: Push an Member + Teaser-Upsell an Nicht-Member
                    try {
                        (new SpaceNotificationService())->onNewSpacePost(
                            (int)$postId, (int)$cfg->webapp_id, (int)$cfg->space_id
                        );
                    } catch (\Throwable $e) {
                        error_log("[SpaceAutoPost] notify err: " . $e->getMessage());
                    }
                    $created++;
                }
            } catch (\Throwable $e) {
                error_log("[SpaceAutoPost] space={$cfg->space_id} err: " . $e->getMessage());
            }
        }
        return $created;
    }

    /** Frequency = Posts/Woche -> minimaler Abstand in Stunden. */
    private function isDue(object $cfg): bool
    {
        $freq = max(1, min(7, (int)($cfg->autopost_frequency ?? 3)));
        $minHours = (int)floor(168 / $freq);
        if (empty($cfg->autopost_last_run)) return true;
        $lastTs = strtotime($cfg->autopost_last_run);
        if (!$lastTs) return true;
        return (time() - $lastTs) >= ($minHours * 3600);
    }

    private function generateAndInsert(object $cfg): ?int
    {
        $adminId = $this->getAdminUserId((int)$cfg->webapp_id);
        if (!$adminId) return null;

        // Persona waehlen
        $persona = $this->pickPersona((int)$cfg->webapp_id, (string)($cfg->autopost_as ?? 'mix'));

        // Post-Content generieren
        $content = $this->generateContent($cfg, $persona);
        if (!$content) return null;

        // v1.1: moderation_status weggelassen (NOT NULL DEFAULT 'approved' greift)
        $fakeMemberId = $persona['fake_member_id'] ?? null;
        $displayName  = $persona['display_name']  ?? null;
        $avatarUrl    = $persona['avatar_url']    ?? null;

        $postId = $this->db->insert(
            "INSERT INTO posts
                (webapp_id, user_id, content, space_id, media_url, media_type,
                 likes_count, comments_count, is_pinned, is_ai_generated,
                 fake_member_id, display_name_override, avatar_url_override,
                 created_at, last_activity_at)
             VALUES (?, ?, ?, ?, NULL, 'none', 0, 0, 0, 1, ?, ?, ?, NOW(), NOW())",
            [
                (int)$cfg->webapp_id, $adminId, $content, (int)$cfg->space_id,
                $fakeMemberId, $displayName, $avatarUrl,
            ]
        );

        if ($postId && $fakeMemberId) {
            try {
                $this->db->insert(
                    "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at)
                     VALUES (?, ?, 'post', ?, ?, NOW())",
                    [(int)$cfg->webapp_id, $fakeMemberId, $postId, mb_substr($content, 0, 500)]
                );
                $this->db->execute(
                    "UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?",
                    [$fakeMemberId]
                );
            } catch (\Throwable $e) {}
        }

        return (int)$postId;
    }

    /**
     * Persona-Auswahl:
     *   coach  -> immer Admin (kein fake_member_id)
     *   expert -> zufaelliger KI-Experte (specialty IS NOT NULL)
     *   mix    -> 50/50
     * Bei Fehlen von Experten -> Fallback auf Coach.
     */
    private function pickPersona(int $webappId, string $mode): array
    {
        $useExpert = match ($mode) {
            'expert' => true,
            'coach'  => false,
            default  => (mt_rand(0, 1) === 1),
        };

        if ($useExpert) {
            $expert = $this->db->queryOne(
                "SELECT id, display_name, avatar_url, specialty, expertise_prompt, writing_style
                 FROM fake_community_members
                 WHERE webapp_id = ? AND is_active = 1 AND specialty IS NOT NULL
                 ORDER BY RAND() LIMIT 1",
                [$webappId]
            );
            if ($expert) {
                return [
                    'fake_member_id' => (int)$expert->id,
                    'display_name'   => $expert->display_name,
                    'avatar_url'     => $expert->avatar_url,
                    'specialty'      => $expert->specialty,
                    'extra_prompt'   => trim(($expert->expertise_prompt ?? '') . "\n" . ($expert->writing_style ?? '')),
                    'role_label'     => 'Experte',
                ];
            }
        }

        // Coach-Fallback
        $admin = $this->db->queryOne(
            "SELECT u.first_name, u.name FROM users u
             JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
            [$webappId]
        );
        $coachName = trim(($admin->first_name ?? '') ?: ($admin->name ?? 'Coach'));
        return [
            'fake_member_id' => null,
            'display_name'   => null,
            'avatar_url'     => null,
            'role_label'     => 'Coach',
            'coach_name'     => $coachName,
        ];
    }

    private function generateContent(object $cfg, array $persona): ?string
    {
        $spaceName = $cfg->space_name ?? 'diesem Space';
        $spaceDesc = trim((string)($cfg->space_description ?? ''));
        $topics    = trim((string)($cfg->autopost_topics ?? '')) ?: $spaceDesc ?: 'Mehrwert-Tipp passend zum Space';
        $isPaid    = ($cfg->access_type ?? '') === 'paid';

        $personaIntro = !empty($persona['fake_member_id'])
            ? "Du bist '{$persona['display_name']}', Experte fuer '{$persona['specialty']}' in der Community."
            : "Du bist '{$persona['coach_name']}', der Coach dieser Community.";

        $sys  = "{$personaIntro}\n";
        $sys .= "Schreibe einen authentischen Post fuer den Space '{$spaceName}'.\n";
        if ($spaceDesc) $sys .= "Space-Thema: {$spaceDesc}\n";
        $sys .= "Inhaltlicher Fokus: {$topics}\n";
        if ($isPaid) {
            $sys .= "Hinweis: Das ist ein KOSTENPFLICHTIGER Premium-Space. Liefere echten Mehrwert, kein Smalltalk.\n";
        }
        if (!empty($persona['extra_prompt'])) {
            $sys .= "Stil: " . mb_substr($persona['extra_prompt'], 0, 300) . "\n";
        }
        $sys .= "\nFORMAT:\n";
        $sys .= "1. HOOK (1 Satz, neugierig machen)\n";
        $sys .= "2. Leerzeile\n";
        $sys .= "3. HAUPTTEIL (1-2 kurze Absaetze, max 3 Saetze pro Absatz, mit Leerzeile getrennt)\n";
        $sys .= "4. Leerzeile\n";
        $sys .= "5. ABSCHLUSS: Frage an die Community auf eigener Zeile\n\n";
        $sys .= "REGELN: Max 700 Zeichen. Max 2 Emojis. Du-Form. Keine Markdown-Sterne. Keine Headlines. Kein Label am Anfang.";

        // v1.2: EU KI-VO Art. 50 + UWG - Pflicht-Regeln am Ende
        try {
            $coachName = $persona['coach_name'] ?? '';
            $sys .= AiComplianceTextRules::block('auto_post', $coachName, true);
        } catch (\Throwable $e) { error_log("[SpaceAutoPost] ComplianceRules: " . $e->getMessage()); }

        try {
            $model  = $this->ai->resolveModel((int)$cfg->webapp_id, 'coaching');
            $result = $this->ai->chat(
                $sys,
                [['role' => 'user', 'content' => 'Schreibe den Post.']],
                $model, (int)$cfg->webapp_id, 0.85, 500
            );
            $text = trim($result['content'] ?? '');
            if (!$text) return null;
            return mb_substr($text, 0, 1200);
        } catch (\Throwable $e) {
            error_log("[SpaceAutoPost] AI err: " . $e->getMessage());
            return null;
        }
    }

    private function getAdminUserId(int $webappId): ?int
    {
        $row = $this->db->queryOne(
            "SELECT u.id FROM users u
             JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
            [$webappId]
        );
        if ($row) return (int)$row->id;
        $t = $this->db->queryOne(
            "SELECT t.owner_user_id FROM tenants t
             JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?",
            [$webappId]
        );
        return $t ? (int)$t->owner_user_id : null;
    }
}
