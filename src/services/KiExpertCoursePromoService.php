<?php
/**
 * glulando.de — KI-Expert Course Promotion Service v1.0
 *
 * Generiert KI-Posts (im Namen eines Fake-Members / KI-Experten) die einen
 * bestimmten Kurs/Bundle organisch empfehlen. Anti-Spam-Limit: max. 3 Posts
 * pro Kurs in 7 Tagen.
 *
 * Used by:
 *   - AdminCoursePromoController::promoteByExpert() (manueller Trigger)
 *   - Optional: Cron (zukuenftig)
 *
 * Compliance: ai_generated=1, EU AI Act Art. 50 Badge wird vom Frontend
 * automatisch via fake_member_id >= 900000 erkannt.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class KiExpertCoursePromoService
{
    private Database $db;
    private const SPAM_LIMIT_PER_WEEK = 3;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Hauptmethode: KI-Experte empfiehlt einen Kurs.
     * Returns: ['post_id' => int, 'expert_name' => str, 'content' => str]
     *          oder ['error' => str] bei Fehler.
     */
    public function promoteCourse(int $webappId, int $courseId): array
    {
        return $this->promote($webappId, 'course', $courseId);
    }

    public function promoteBundle(int $webappId, int $bundleId): array
    {
        return $this->promote($webappId, 'course_bundle', $bundleId);
    }

    private function promote(int $webappId, string $linkedType, int $linkedId): array
    {
        // Anti-Spam: max. 3 KI-Posts pro Kurs/Bundle in 7 Tagen
        $recent = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM posts
             WHERE webapp_id = ? AND linked_type = ? AND linked_id = ?
               AND fake_member_id IS NOT NULL
               AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$webappId, $linkedType, $linkedId]
        );
        if ((int)($recent->n ?? 0) >= self::SPAM_LIMIT_PER_WEEK) {
            return ['error' => 'Anti-Spam: max. ' . self::SPAM_LIMIT_PER_WEEK . ' KI-Empfehlungen pro Woche fuer diesen Kurs erreicht'];
        }

        // Entity laden
        $entity = $this->loadEntity($webappId, $linkedType, $linkedId);
        if (!$entity) return ['error' => 'Kurs/Bundle nicht gefunden oder nicht veroeffentlicht'];

        // Random KI-Experten waehlen (nicht zuletzt verwendete bevorzugen)
        $expert = $this->pickRandomExpert($webappId);
        if (!$expert) return ['error' => 'Keine aktiven KI-Experten in dieser Community'];

        // Admin-User-ID (Owner)
        $adminId = $this->getAdminUserId($webappId);
        if (!$adminId) return ['error' => 'Kein Admin-User gefunden'];

        // KI-Post generieren
        try {
            $content = $this->generateContent($webappId, $expert, $entity, $linkedType);
        } catch (\Throwable $e) {
            error_log('[KiExpertPromo] AI-Fehler: ' . $e->getMessage());
            // Fallback: Template ohne AI
            $content = $this->fallbackTemplate($expert, $entity, $linkedType);
        }
        if (empty($content)) {
            $content = $this->fallbackTemplate($expert, $entity, $linkedType);
        }

        // Post erstellen
        $postId = (int)$this->db->insert(
            "INSERT INTO posts
                (webapp_id, user_id, fake_member_id, content, media_url, media_type,
                 linked_type, linked_id, is_ai_generated, moderation_status,
                 display_name_override, avatar_url_override, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, NULL, 'none', ?, ?, 1, 'approved', ?, ?, NOW(), NOW())",
            [
                $webappId,
                $adminId,
                (int)$expert->id,
                $content,
                $linkedType,
                $linkedId,
                (string)$expert->display_name,
                $expert->avatar_url,
            ]
        );

        return [
            'post_id'     => $postId,
            'expert_id'   => (int)$expert->id,
            'expert_name' => (string)$expert->display_name,
            'content'     => $content,
        ];
    }

    // ───────────────────────────────────────────────────────────────
    // Helpers
    // ───────────────────────────────────────────────────────────────
    private function loadEntity(int $wid, string $type, int $id): ?object
    {
        if ($type === 'course') {
            return $this->db->queryOne(
                "SELECT id, title, slug, sales_headline, description, sales_bullets, price
                 FROM courses
                 WHERE id = ? AND webapp_id = ? AND status = 'published'",
                [$id, $wid]
            );
        }
        if ($type === 'course_bundle') {
            return $this->db->queryOne(
                "SELECT id, name AS title, slug, description, bundle_price AS price
                 FROM course_bundles
                 WHERE id = ? AND webapp_id = ? AND active = 1",
                [$id, $wid]
            );
        }
        return null;
    }

    private function pickRandomExpert(int $wid): ?object
    {
        // Bevorzuge KI-Experten die NICHT zuletzt einen Kurs-Post gemacht haben
        return $this->db->queryOne(
            "SELECT f.id, f.display_name, f.avatar_url, f.persona_type, f.specialty,
                    f.writing_tone, f.bio, f.expertise_prompt
             FROM fake_community_members f
             WHERE f.webapp_id = ? AND IFNULL(f.is_active, 1) = 1
             ORDER BY (
               SELECT COALESCE(MAX(p.created_at), '2020-01-01')
               FROM posts p WHERE p.fake_member_id = f.id AND p.linked_type IN ('course','course_bundle')
             ) ASC, RAND()
             LIMIT 1",
            [$wid]
        );
    }

    private function generateContent(int $wid, object $expert, object $entity, string $linkedType): string
    {
        $isBundle = $linkedType === 'course_bundle';
        $title = (string)$entity->title;
        $headline = (string)($entity->sales_headline ?? '');
        $desc = mb_substr((string)($entity->description ?? ''), 0, 300);

        $persona = (string)($expert->persona_type ?? 'expert');
        $tone = (string)($expert->writing_tone ?? 'professional');
        $name = (string)$expert->display_name;
        $specialty = (string)($expert->specialty ?? '');
        $bio = mb_substr((string)($expert->bio ?? ''), 0, 200);

        $bullets = [];
        if (!$isBundle && !empty($entity->sales_bullets)) {
            $b = is_string($entity->sales_bullets) ? json_decode($entity->sales_bullets, true) : $entity->sales_bullets;
            if (is_array($b)) $bullets = array_slice(array_filter($b), 0, 3);
        }

        $sys  = "Du bist {$name}, ein Mitglied dieser Community. Deine Persoenlichkeit: {$persona}";
        if ($specialty) $sys .= ", spezialisiert auf {$specialty}";
        $sys .= ". Tonalitaet: {$tone}.";
        if ($bio) $sys .= "\nBio: {$bio}";

        $kursOderBundle = $isBundle ? 'Bundle' : 'Kurs';
        $sys .= "\n\nDu hast gerade den {$kursOderBundle} \"{$title}\" entdeckt und willst einen authentischen Community-Post darueber schreiben. Empfehle ihn ehrlich anderen Members.";
        $sys .= "\n\nKURS-DETAILS:";
        $sys .= "\nTitel: {$title}";
        if ($headline) $sys .= "\nHook: {$headline}";
        if ($desc) $sys .= "\nBeschreibung: {$desc}";
        if (!empty($bullets)) $sys .= "\nLernziele: " . implode(' | ', $bullets);

        $sys .= "\n\nREGELN:";
        $sys .= "\n- Max 600 Zeichen, deutsch, duzen.";
        $sys .= "\n- Max 2 Emojis.";
        $sys .= "\n- Schreibe wie ein echtes Community-Mitglied (\"Hey Leute\", \"Mal ehrlich\", \"Ich bin gerade...\").";
        $sys .= "\n- Empfehle den {$kursOderBundle} natuerlich, nicht aufdringlich.";
        $sys .= "\n- Erwaehne KEINEN Link (der Kauf-Button wird automatisch unter dem Post angezeigt).";
        $sys .= "\n- Stelle am Ende EINE Frage an die Community.";
        $sys .= "\n- Nur Post-Text, keine Ueberschrift, kein Label, kein Markdown.";

        // AdComplianceTextRules: Werbung-Hinweis
        try {
            $sys .= AiComplianceTextRules::block('community_post', $name, true);
        } catch (\Throwable $e) { /* optional */ }

        $ai = new AiService();
        $model = $ai->resolveModel($wid, 'coaching');
        $res = $ai->chat($sys, [['role' => 'user', 'content' => "Schreib jetzt deinen Post ueber den {$kursOderBundle}."]], $model, $wid, 0.85, 350);
        $text = trim($res['content'] ?? '');
        if ($text === '') return '';

        try { $text = AdvertLabelEnforcer::enforce($text); } catch (\Throwable $e) {}
        return $text;
    }

    private function fallbackTemplate(object $expert, object $entity, string $linkedType): string
    {
        $isBundle = $linkedType === 'course_bundle';
        $name = (string)$expert->display_name;
        $title = (string)$entity->title;
        $headline = (string)($entity->sales_headline ?? '');

        $kw = $isBundle ? 'Bundle' : 'Kurs';
        $intro = "Hey Leute! 👋\n\n";
        $body = "Ich bin gerade auf das {$kw} \"{$title}\" gestossen";
        if ($headline) $body .= " — und der Hook \"{$headline}\" hat mich sofort abgeholt";
        $body .= ".\n\nFalls jemand am Thema dran ist: lohnt sich anzuschauen. 🔥\n\nWer von euch hat schon Erfahrungen damit?";

        return $intro . $body;
    }

    private function getAdminUserId(int $wid): int
    {
        $row = $this->db->queryOne(
            "SELECT u.id FROM users u
             JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin')
             LIMIT 1",
            [$wid]
        );
        return $row ? (int)$row->id : 0;
    }
}
