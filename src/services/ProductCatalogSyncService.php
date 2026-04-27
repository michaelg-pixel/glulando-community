<?php
/**
 * glulando.de — ProductCatalogSyncService v1.0
 *
 * Auto-Sync zwischen courses ↔ product_catalog. Admin muss nichts mehr manuell anlegen.
 *
 * Workflow:
 * 1. CourseController::create()/update() ruft syncCourse() auf → Skeleton-Eintrag
 *    sofort vorhanden (mit Titel, Preis, Beschreibung, Bild)
 * 2. Cron ruft enrichPending() auf → KI generiert pain_points, benefits,
 *    target_audience, ai_pitch_hint (1-5 Min spaeter befuellt)
 * 3. Bei Update: Skeleton wird aktualisiert. KI-Felder bleiben unangetastet
 *    (Admin-Override hat Vorrang) — ausser sie sind leer.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ProductCatalogSyncService
{
    private Database $db;
    private const ENRICH_BATCH = 5;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Erstellt oder aktualisiert den Catalog-Eintrag fuer einen Kurs.
     * KI-Felder werden NICHT befuellt — das macht enrichPending() im Cron.
     */
    public function syncCourse(int $courseId): ?int
    {
        $course = $this->db->queryOne(
            "SELECT id, webapp_id, title, description, thumbnail_url, price, status,
                    payment_provider, stripe_price_id, digistore_product_id, sort_order
             FROM courses WHERE id = ?",
            [$courseId]
        );
        if (!$course) return null;

        $price = (float)($course->price ?? 0);
        $billingType = $price > 0 ? 'one_time' : 'free';
        $active = ($course->status === 'published') ? 1 : 0;

        $existing = $this->db->queryOne(
            "SELECT id, ai_pitch_hint, benefits, pain_points, target_audience
             FROM product_catalog WHERE ref_course_id = ? AND webapp_id = ?",
            [$courseId, $course->webapp_id]
        );

        if ($existing) {
            // Update Skeleton — KI-Felder NICHT ueberschreiben
            $this->db->execute(
                "UPDATE product_catalog SET
                    name = ?, description = ?, image_url = ?, price_eur = ?,
                    billing_type = ?, active = ?, sort_order = ?,
                    purchase_url = COALESCE(purchase_url, ?),
                    updated_at = NOW()
                 WHERE id = ?",
                [
                    $course->title,
                    mb_substr($course->description ?? '', 0, 2000),
                    $course->thumbnail_url,
                    $price,
                    $billingType,
                    $active,
                    (int)($course->sort_order ?? 0),
                    null, // purchase_url bleibt wenn schon gesetzt
                    $existing->id
                ]
            );
            return (int)$existing->id;
        }

        // Neuer Eintrag — Skeleton anlegen
        $catalogId = $this->db->insert(
            "INSERT INTO product_catalog
                (webapp_id, name, description, image_url, price_eur, billing_type,
                 currency, category, source, ref_course_id, active, sort_order,
                 priority, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 'eur', 'product', 'ai_generated', ?, ?, ?, 5, NOW(), NOW())",
            [
                $course->webapp_id,
                $course->title,
                mb_substr($course->description ?? '', 0, 2000),
                $course->thumbnail_url,
                $price,
                $billingType,
                $courseId,
                $active,
                (int)($course->sort_order ?? 0),
            ]
        );
        return (int)$catalogId;
    }

    /**
     * Loescht / deaktiviert Catalog-Eintrag wenn Kurs geloescht wird.
     */
    public function unsyncCourse(int $courseId, int $webappId): void
    {
        $this->db->execute(
            "UPDATE product_catalog SET active = 0, updated_at = NOW()
             WHERE ref_course_id = ? AND webapp_id = ?",
            [$courseId, $webappId]
        );
    }

    /**
     * Cron-Methode: Findet Catalog-Eintraege ohne KI-Felder und reichert sie an.
     * Laeuft im 5-Minuten-Takt. Begrenzt auf ENRICH_BATCH Eintraege pro Run.
     */
    public function enrichPending(): array
    {
        $pending = $this->db->query(
            "SELECT pc.id, pc.webapp_id, pc.ref_course_id
             FROM product_catalog pc
             WHERE pc.ref_course_id IS NOT NULL
               AND pc.active = 1
               AND (pc.ai_pitch_hint IS NULL OR pc.ai_pitch_hint = '')
               AND pc.created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY pc.created_at DESC
             LIMIT ?",
            [self::ENRICH_BATCH]
        );

        $stats = ['processed' => 0, 'enriched' => 0, 'failed' => 0];
        if (empty($pending)) return $stats;

        foreach ($pending as $row) {
            $stats['processed']++;
            try {
                if ($this->enrichOne((int)$row->id, (int)$row->ref_course_id, (int)$row->webapp_id)) {
                    $stats['enriched']++;
                } else {
                    $stats['failed']++;
                }
            } catch (\Throwable $e) {
                error_log('[ProductCatalogSync] enrich failed id=' . $row->id . ': ' . $e->getMessage());
                $stats['failed']++;
            }
        }
        return $stats;
    }

    /**
     * KI-Anreicherung fuer einen einzelnen Catalog-Eintrag.
     */
    private function enrichOne(int $catalogId, int $courseId, int $webappId): bool
    {
        $course = $this->db->queryOne(
            "SELECT title, description, niche, target_audience, course_goal
             FROM courses WHERE id = ?",
            [$courseId]
        );
        if (!$course) return false;

        $lessons = $this->db->query(
            "SELECT title, description FROM course_videos
             WHERE course_id = ? ORDER BY sort_order ASC LIMIT 10",
            [$courseId]
        );
        $lessonTitles = array_map(
            fn($l) => '- ' . ($l->title ?? '') . ($l->description ? ': ' . mb_substr($l->description, 0, 100) : ''),
            $lessons ?: []
        );

        $sys = "Du bist ein Verkaufs-Stratege. Analysiere einen Online-Kurs und generiere "
            . "Marketing-Felder fuer den KI-Verkaufsagenten. Antworte NUR mit gueltigem JSON. Auf Deutsch.";

        $prompt = "KURS-DATEN:\n"
            . "Titel: {$course->title}\n"
            . ($course->description ? "Beschreibung: " . mb_substr($course->description, 0, 800) . "\n" : '')
            . ($course->niche ? "Nische: {$course->niche}\n" : '')
            . ($course->target_audience ? "Zielgruppe: {$course->target_audience}\n" : '')
            . ($course->course_goal ? "Kursziel: {$course->course_goal}\n" : '')
            . (!empty($lessonTitles) ? "\nLEKTIONEN:\n" . implode("\n", $lessonTitles) . "\n" : '')
            . "\n\nGeneriere folgende Felder:\n"
            . "- target_audience: 1 Satz, max 200 Zeichen\n"
            . "- pain_points: 2-3 konkrete Probleme die der Kurs loest, je 1 Satz\n"
            . "- benefits: 3-4 konkrete Ergebnisse die der Kurs liefert, je 1 Satz\n"
            . "- ai_pitch_hint: Direkter Hinweis an die Verkaufs-KI, wann/wem sie diesen Kurs empfehlen soll. 1-2 Saetze, sehr konkret.\n\n"
            . "JSON: {\"target_audience\":\"...\",\"pain_points\":\"...\",\"benefits\":\"...\",\"ai_pitch_hint\":\"...\"}";

        $result = AiServiceHelper::callJson($webappId, $sys, $prompt, 0.6);
        if (!$result || empty($result['ai_pitch_hint'])) return false;

        $this->db->execute(
            "UPDATE product_catalog SET
                target_audience = COALESCE(NULLIF(target_audience, ''), ?),
                pain_points     = COALESCE(NULLIF(pain_points, ''), ?),
                benefits        = COALESCE(NULLIF(benefits, ''), ?),
                ai_pitch_hint   = ?,
                updated_at      = NOW()
             WHERE id = ?",
            [
                mb_substr($result['target_audience'] ?? '', 0, 500) ?: null,
                $result['pain_points'] ?? null,
                $result['benefits'] ?? null,
                $result['ai_pitch_hint'],
                $catalogId,
            ]
        );
        return true;
    }
}
