<?php
/**
 * glulando.de — CommunityPublicService v1.1
 *
 * Zentraler Service für den Public Community Layer. EIN Eingriffspunkt statt
 * Eingriff in den fragilen Auto-Post-Code. Wird täglich via LazyCronService
 * (task 'community_public_sync') aufgerufen.
 *
 * Zwei Aufgaben:
 *   1. syncPublicPosts() — substanzielle KI-Posts in öffentlichen Communities
 *      (visibility='public') auf is_public=1 setzen (Quality-Gate: Mindestlänge)
 *      + public_slug ziehen. DSGVO-sicher: nur KI-Posts. Member-Posts = Phase 2.
 *   2. evaluateThresholds() — Aktivitäts-Schwelle pro Community. Erst wenn eine
 *      Community "lebendig" ist (genug öffentlicher Content UND ein echtes
 *      Lebenszeichen) wird public_indexable=1 gesetzt → Google darf indexieren.
 *      Leere/reine Hüllen bleiben noindex (Schutz vor Thin-Content-Penalty).
 *
 * Kein Opt-in-Toggle: öffentliche Communities (visibility='public') sind
 * automatisch Schaufenster — der Admin will gefunden werden.
 * webapp_id=1 (Michaels eigene Community) ist überall ausgenommen.
 *
 * Schwellenwerte sind Konstanten — bei Bedarf justierbar.
 *
 * v1.1 26.05.2026: is_discoverable als Bedingung entfernt (kein Opt-in mehr).
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Controllers\CommunityPublicController;

class CommunityPublicService
{
    private const EXCLUDED_WEBAPP_ID = 1;

    /** Quality-Gate: Mindest-Zeichen, damit ein KI-Post öffentlich wird. */
    private const MIN_CONTENT_LEN = 80;

    /** Schwelle: genug öffentlicher Content (nicht leer). */
    private const MIN_PUBLIC_POSTS = 10;

    /** Schwelle: echtes Lebenszeichen — Mitglieder ODER mind. 1 echter Post. */
    private const MIN_REAL_MEMBERS = 3;

    /** Slug-Backfill pro Lauf begrenzen (Last). */
    private const SLUG_BATCH = 500;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function run(): array
    {
        $slugged = $this->syncPublicPosts();
        $indexed = $this->evaluateThresholds();
        return ['slugged' => $slugged, 'indexed' => $indexed];
    }

    /**
     * Substanzielle KI-Posts in öffentlichen Communities öffentlich machen
     * + public_slug nachziehen. Idempotent.
     */
    private function syncPublicPosts(): int
    {
        $this->db->execute(
            "UPDATE posts p
             JOIN webapps w ON w.id = p.webapp_id
             SET p.is_public = 1
             WHERE p.is_public = 0
               AND p.is_ai_generated = 1
               AND p.archived_at IS NULL
               AND p.moderation_status = 'approved'
               AND CHAR_LENGTH(p.content) >= ?
               AND w.status = 'active'
               AND w.visibility = 'public'
               AND w.id <> ?",
            [self::MIN_CONTENT_LEN, self::EXCLUDED_WEBAPP_ID]
        );

        // public_slug für öffentliche Posts ohne Slug (sprechende URL + Sitemap).
        $rows = $this->db->query(
            "SELECT id, content FROM posts
             WHERE is_public = 1 AND (public_slug IS NULL OR public_slug = '')
             LIMIT " . self::SLUG_BATCH
        ) ?: [];
        foreach ($rows as $r) {
            $slug = CommunityPublicController::slugify((string)$r->content);
            $this->db->execute("UPDATE posts SET public_slug = ? WHERE id = ?", [$slug, $r->id]);
        }
        return count($rows);
    }

    /**
     * Aktivitäts-Schwelle: setzt public_indexable=1 sobald eine Community
     * lebendig ist. Einmal indexierbar → bleibt (kein Flackern Richtung Google).
     */
    private function evaluateThresholds(): int
    {
        $cands = $this->db->query(
            "SELECT id, members_count FROM webapps
             WHERE status = 'active' AND visibility = 'public'
               AND public_indexable = 0 AND id <> ?",
            [self::EXCLUDED_WEBAPP_ID]
        ) ?: [];

        $count = 0;
        foreach ($cands as $w) {
            $agg = $this->db->queryOne(
                "SELECT
                    SUM(CASE WHEN is_public = 1 THEN 1 ELSE 0 END) AS pub,
                    SUM(CASE WHEN is_ai_generated = 0 AND fake_member_id IS NULL THEN 1 ELSE 0 END) AS real_posts
                 FROM posts
                 WHERE webapp_id = ? AND archived_at IS NULL AND moderation_status = 'approved'",
                [$w->id]
            );
            $pub       = (int)($agg->pub ?? 0);
            $realPosts = (int)($agg->real_posts ?? 0);

            $hasContent = $pub >= self::MIN_PUBLIC_POSTS;
            $hasLife    = ($realPosts >= 1) || ((int)$w->members_count >= self::MIN_REAL_MEMBERS);

            if ($hasContent && $hasLife) {
                $this->db->execute(
                    "UPDATE webapps SET public_indexable = 1,
                        public_indexable_at = COALESCE(public_indexable_at, NOW())
                     WHERE id = ? AND public_indexable = 0",
                    [$w->id]
                );
                $count++;
            }
        }
        return $count;
    }
}
