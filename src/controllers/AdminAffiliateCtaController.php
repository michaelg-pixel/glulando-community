<?php
/**
 * glulando.de — AdminAffiliateCtaController v1.0
 *
 * Verwaltet den festen CTA-Button-Text pro Affiliate-Produkt
 * (product_catalog.cta_label). Ohne festen Text erfindet die KI bei jedem
 * Auto-Post ein neues Button-Label — mit festem Text ist der CTA immer gleich.
 *
 * Bewusst als eigener, kleiner Controller (additiv) statt Erweiterung des
 * bereits ~330 Zeilen grossen AdminAffiliateProductsController.
 *
 * Endpoints (admin, webapp-scoped):
 *   GET   /api/v1/admin/affiliate-products/cta-labels
 *   PATCH /api/v1/admin/affiliate-products/{id}/cta-label
 *         Body: { cta_label: string|null, apply_existing?: bool }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminAffiliateCtaController
{
    private const MAX_LEN = 30;

    /** Backfill-Limit: mehr Posts als das hat keine Community im Feed. */
    private const BACKFILL_LIMIT = 500;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Map product_id => cta_label (oder null) */
    public function labels(array $params = []): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Webapp-Kontext fehlt', 400); return; }

        $rows = $this->db->query(
            "SELECT id, cta_label FROM product_catalog
             WHERE webapp_id = ? AND category = 'affiliate'",
            [$wid]
        );
        $map = [];
        foreach ($rows as $r) $map[(int)$r->id] = $r->cta_label;

        Response::success(['labels' => empty($map) ? (object)[] : $map]);
    }

    /** Speichert das Label; optional Backfill auf bestehende Posts. */
    public function save(array $params = []): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $id  = (int)($params['id'] ?? 0);
        if ($wid <= 0 || $id <= 0) { Response::error('Ungueltige Anfrage', 400); return; }

        $row = $this->db->queryOne(
            "SELECT id FROM product_catalog
             WHERE id = ? AND webapp_id = ? AND category = 'affiliate'",
            [$id, $wid]
        );
        if (!$row) { Response::error('Produkt nicht gefunden', 404); return; }

        $in    = json_decode(file_get_contents('php://input'), true) ?: [];
        $label = self::clean((string)($in['cta_label'] ?? ''));
        $apply = !empty($in['apply_existing']);

        $this->db->execute(
            "UPDATE product_catalog SET cta_label = ? WHERE id = ? AND webapp_id = ?",
            [$label, $id, $wid]
        );

        $updated = $apply ? $this->backfillPosts($wid, $id, $label) : 0;

        Response::success(
            ['cta_label' => $label, 'posts_updated' => $updated],
            'Gespeichert'
        );
    }

    /**
     * Setzt das Label in metadata.affiliate_button_label bestehender Posts.
     * metadata ist JSON — wir lesen, mergen und schreiben zurueck (kein
     * JSON_SET, damit invalides/leeres JSON nicht stillschweigend kippt).
     */
    private function backfillPosts(int $wid, int $productId, ?string $label): int
    {
        $rows = $this->db->query(
            "SELECT id, metadata FROM posts
             WHERE webapp_id = ? AND metadata LIKE '%affiliate_product_id%'
             ORDER BY id DESC LIMIT " . self::BACKFILL_LIMIT,
            [$wid]
        );

        $n = 0;
        foreach ($rows as $r) {
            $m = json_decode($r->metadata ?? 'null', true);
            if (!is_array($m)) continue;
            if ((int)($m['affiliate_product_id'] ?? 0) !== $productId) continue;

            if ($label === null) unset($m['affiliate_button_label']);
            else                 $m['affiliate_button_label'] = $label;

            $json = json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false) continue;

            $this->db->execute("UPDATE posts SET metadata = ? WHERE id = ?", [$json, (int)$r->id]);
            $n++;
        }
        return $n;
    }

    /** Trimmt, entfernt Tags/Quotes, kappt auf MAX_LEN. Leer => null. */
    private static function clean(string $raw): ?string
    {
        $s = strip_tags(trim($raw));
        $s = trim($s, " \t\"'`[]<>");
        if ($s === '' || $s === '0') return null;
        return mb_substr($s, 0, self::MAX_LEN);
    }
}
