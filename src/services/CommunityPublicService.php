<?php
/**
 * glulando.de — CommunityPublicService v2.0
 *
 * Zentraler Service für den Public Community Layer. EIN Eingriffspunkt statt
 * Eingriff in den fragilen Auto-Post-Code. Wird täglich via LazyCronService
 * (task 'community_public_sync') aufgerufen.
 *
 * Zwei Aufgaben:
 *   1. syncPublicPosts() — substanzielle KI-Posts in öffentlichen Communities
 *      (visibility='public') auf is_public=1 setzen + public_slug ziehen.
 *      DSGVO-sicher: nur KI-Posts. Member-Posts = Phase 2.
 *      Quality-Gates (v2.0):
 *        a) Mindestlänge (MIN_CONTENT_LEN, synchron zum AutoPost-Prompt)
 *        b) Deckel pro Community (MAX_PUBLIC_PER_WEBAPP) — Qualitätsdichte
 *           statt Masse, schützt Domain bei Skalierung
 *        c) Near-Duplicate-Schutz über Communities DERSELBEN Nische
 *           (normalisierter Content-Hash) — verhindert Scaled-Content-Muster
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
 * v2.0 01.06.2026: Skalierungs-Härtung für 100+ Kunden.
 *   - MIN_CONTENT_LEN 80 -> 550 (synchron zum Prompt-Mindestmass v8.8).
 *   - MAX_PUBLIC_PER_WEBAPP 200 (Deckel pro Community).
 *   - Near-Duplicate-Check pro Nische via normalisiertem Hash.
 *   - syncPublicPosts() von pauschalem UPDATE auf kandidatenweise Schleife
 *     umgestellt (nötig für Deckel + Dup-Check). Idempotent, batch-begrenzt.
 * v1.1 26.05.2026: is_discoverable als Bedingung entfernt (kein Opt-in mehr).
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Controllers\CommunityPublicController;

class CommunityPublicService
{
    private const EXCLUDED_WEBAPP_ID = 1;

    /** Quality-Gate: Mindest-Zeichen, damit ein KI-Post öffentlich wird.
     *  v2.0: synchron zur AutoPost-Prompt-Untergrenze (850 Zeichen) mit Puffer. */
    private const MIN_CONTENT_LEN = 550;

    /** Deckel: max. öffentliche Posts pro Community (Qualitätsdichte > Masse). */
    private const MAX_PUBLIC_PER_WEBAPP = 200;

    /** Schwelle: genug öffentlicher Content (nicht leer). */
    private const MIN_PUBLIC_POSTS = 10;

    /** Schwelle: echtes Lebenszeichen — Mitglieder ODER mind. 1 echter Post. */
    private const MIN_REAL_MEMBERS = 3;

    /** Kandidaten-Limit pro Lauf (Last). */
    private const CANDIDATE_BATCH = 500;

    /** Slug-Backfill pro Lauf begrenzen (Last). */
    private const SLUG_BATCH = 500;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function run(): array
    {
        $published = $this->syncPublicPosts();
        $slugged   = $this->backfillSlugs();
        $indexed   = $this->evaluateThresholds();
        return ['published' => $published, 'slugged' => $slugged, 'indexed' => $indexed];
    }

    /**
     * Substanzielle KI-Posts in öffentlichen Communities öffentlich machen.
     * Kandidatenweise (nötig für Deckel + Near-Duplicate-Check). Idempotent.
     */
    private function syncPublicPosts(): int
    {
        // Kandidaten: KI-Posts in öffentlichen, aktiven Communities, approved,
        // lang genug, noch nicht öffentlich. webapp_id=1 ausgenommen.
        $cands = $this->db->query(
            "SELECT p.id, p.webapp_id, p.content, w.niche
             FROM posts p
             JOIN webapps w ON w.id = p.webapp_id
             WHERE p.is_public = 0
               AND p.is_ai_generated = 1
               AND p.archived_at IS NULL
               AND p.moderation_status = 'approved'
               AND CHAR_LENGTH(p.content) >= ?
               AND w.status = 'active'
               AND w.visibility = 'public'
               AND w.id <> ?
             ORDER BY p.id ASC
             LIMIT " . self::CANDIDATE_BATCH,
            [self::MIN_CONTENT_LEN, self::EXCLUDED_WEBAPP_ID]
        ) ?: [];
        if (empty($cands)) return 0;

        // Deckel-Cache: aktuelle Anzahl öffentlicher Posts je Webapp (lazy).
        $publicCounts = [];
        // Hash-Cache je Nische: bereits öffentliche Hashes (lazy geladen).
        $nicheHashes = [];

        $published = 0;
        foreach ($cands as $c) {
            $wid   = (int)$c->webapp_id;
            $niche = $this->normalizeNiche($c->niche);

            // (b) Deckel pro Community.
            if (!isset($publicCounts[$wid])) {
                $row = $this->db->queryOne(
                    "SELECT COUNT(*) AS c FROM posts WHERE webapp_id = ? AND is_public = 1",
                    [$wid]
                );
                $publicCounts[$wid] = (int)($row->c ?? 0);
            }
            if ($publicCounts[$wid] >= self::MAX_PUBLIC_PER_WEBAPP) continue;

            // (c) Near-Duplicate-Check über Communities derselben Nische.
            $hash = $this->contentHash((string)$c->content);
            if (!isset($nicheHashes[$niche])) {
                $nicheHashes[$niche] = $this->loadNicheHashes($niche);
            }
            if (isset($nicheHashes[$niche][$hash])) continue; // Duplikat -> privat lassen

            // Öffentlich machen + Slug direkt ziehen.
            $slug = CommunityPublicController::slugify((string)$c->content);
            $this->db->execute(
                "UPDATE posts SET is_public = 1, public_slug = ? WHERE id = ? AND is_public = 0",
                [$slug, (int)$c->id]
            );
            $publicCounts[$wid]++;
            $nicheHashes[$niche][$hash] = true;
            $published++;
        }
        return $published;
    }

    /**
     * public_slug für öffentliche Posts ohne Slug nachziehen (Idempotenz-Netz
     * für Altbestand / Posts die anderweitig is_public=1 wurden).
     */
    private function backfillSlugs(): int
    {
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
     * Lädt normalisierte Content-Hashes aller bereits öffentlichen Posts in
     * Communities derselben Nische. Als Set [hash => true] für O(1)-Lookup.
     */
    private function loadNicheHashes(string $niche): array
    {
        $rows = $this->db->query(
            "SELECT p.content FROM posts p
             JOIN webapps w ON w.id = p.webapp_id
             WHERE p.is_public = 1
               AND LOWER(COALESCE(w.niche, '')) = ?",
            [$niche]
        ) ?: [];
        $set = [];
        foreach ($rows as $r) {
            $set[$this->contentHash((string)$r->content)] = true;
        }
        return $set;
    }

    /** Normalisierter Content-Hash (lowercase, nur Buchstaben/Ziffern). */
    private function contentHash(string $content): string
    {
        $norm = mb_strtolower($content);
        $norm = preg_replace('/[^a-z0-9äöüß]+/u', '', $norm) ?? '';
        return md5($norm);
    }

    /** Nische normalisieren (lowercase, leer -> '_none' als eigener Bucket). */
    private function normalizeNiche(?string $niche): string
    {
        $n = mb_strtolower(trim((string)$niche));
        return $n === '' ? '_none' : $n;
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