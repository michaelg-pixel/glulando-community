<?php
/**
 * glulando.de — Affiliate Pool Service v1.0 (LITE)
 *
 * Plattform-zentraler DS24-Produkt-Pool, gepflegt vom SuperAdmin.
 * Beim Tenant-Onboarding werden passende Niche-Produkte in den
 * webapp-spezifischen `product_catalog` kopiert — mit dem Affiliate-Link
 * der Admin-DS24-ID.
 *
 * Affiliate-Link-Format:
 *   https://www.digistore24.com/redir/{produktId}/{affiliateId}/
 *
 * Verwendung:
 *  - SuperAdmin pflegt Pool zentral (siehe SuperadminAffiliatePoolController)
 *  - Im OnboardingController::provision() oder via Helper-Aufruf:
 *      AffiliatePoolService::seedTenantCatalog($webappId, $niche, $ds24Id)
 *
 * Bestehender ProductRecommendationService + ProactiveSalesPostService
 * nutzen den befuellten product_catalog automatisch — kein Hook noetig.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AffiliatePoolService
{
    private Database $db;

    /** Anzahl Produkte die beim Onboarding pro Tenant kopiert werden */
    private const SEED_COUNT_PER_TENANT = 15;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ════════════════════════════════════════════════════════
    // POOL-CRUD (vom SuperAdmin-Controller genutzt)
    // ════════════════════════════════════════════════════════

    public function listPool(?string $niche = null, bool $onlyActive = false): array
    {
        $where = []; $params = [];
        if ($niche !== null && $niche !== '') { $where[] = 'niche = ?'; $params[] = $niche; }
        if ($onlyActive) { $where[] = 'active = 1'; }
        $sql = 'SELECT * FROM affiliate_niche_pool';
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY niche ASC, priority DESC, product_name ASC';
        return $this->db->query($sql, $params);
    }

    public function getById(int $id): ?object
    {
        return $this->db->queryOne('SELECT * FROM affiliate_niche_pool WHERE id = ?', [$id]);
    }

    public function create(array $data, ?int $userId = null): int
    {
        $niche = trim((string)($data['niche'] ?? ''));
        $productId = trim((string)($data['ds24_product_id'] ?? ''));
        $name = trim((string)($data['product_name'] ?? ''));
        if ($niche === '' || $productId === '' || $name === '') {
            throw new \InvalidArgumentException('niche, ds24_product_id, product_name sind Pflicht');
        }
        if (!preg_match('/^[a-zA-Z0-9_-]{1,50}$/', $productId)) {
            throw new \InvalidArgumentException('ds24_product_id: nur a-z 0-9 _ -');
        }
        return $this->db->insert(
            'INSERT INTO affiliate_niche_pool (niche, ds24_product_id, product_name, vendor_name, description, price_eur, commission_percent, category, target_audience, pain_points, benefits, ai_pitch_hint, image_url, priority, active, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $niche, $productId, $name,
                $data['vendor_name'] ?? null,
                $data['description'] ?? null,
                (float)($data['price_eur'] ?? 0),
                (float)($data['commission_percent'] ?? 0),
                $data['category'] ?? 'product',
                $data['target_audience'] ?? null,
                $data['pain_points'] ?? null,
                $data['benefits'] ?? null,
                $data['ai_pitch_hint'] ?? null,
                $data['image_url'] ?? null,
                (int)($data['priority'] ?? 5),
                isset($data['active']) ? (int)(bool)$data['active'] : 1,
                $userId,
            ]
        );
    }

    public function update(int $id, array $data): bool
    {
        $allowed = ['niche','ds24_product_id','product_name','vendor_name','description','price_eur','commission_percent','category','target_audience','pain_points','benefits','ai_pitch_hint','image_url','priority','active'];
        $set = []; $params = [];
        foreach ($allowed as $k) {
            if (array_key_exists($k, $data)) {
                $set[] = "$k = ?";
                $v = $data[$k];
                if ($k === 'active') $v = (int)(bool)$v;
                if (in_array($k, ['priority'], true)) $v = (int)$v;
                if (in_array($k, ['price_eur','commission_percent'], true)) $v = (float)$v;
                $params[] = $v;
            }
        }
        if (!$set) return false;
        $params[] = $id;
        $this->db->execute('UPDATE affiliate_niche_pool SET ' . implode(', ', $set) . ' WHERE id = ?', $params);
        return true;
    }

    public function delete(int $id): bool
    {
        $this->db->execute('DELETE FROM affiliate_niche_pool WHERE id = ?', [$id]);
        return true;
    }

    // ════════════════════════════════════════════════════════
    // AFFILIATE-LINK-BUILDER
    // ════════════════════════════════════════════════════════

    public static function buildAffiliateLink(string $productId, string $affiliateId): string
    {
        $pid = preg_replace('/[^a-zA-Z0-9_-]/', '', $productId);
        $aid = preg_replace('/[^a-zA-Z0-9_-]/', '', $affiliateId);
        return 'https://www.digistore24.com/redir/' . $pid . '/' . $aid . '/';
    }

    // ════════════════════════════════════════════════════════
    // TENANT-CATALOG-SEEDING (Onboarding-Hook)
    // ════════════════════════════════════════════════════════

    /**
     * Kopiert Top-N aktive Produkte einer Niche aus dem Pool in den
     * webapp-eigenen product_catalog. Setzt fuer jedes Produkt den
     * korrekten Affiliate-Link mit der Admin-DS24-ID.
     *
     * Idempotent: ueberschreibt vorhandene Eintraege per ds24_product_id NICHT,
     * fuegt nur fehlende hinzu.
     *
     * @return int Anzahl neu eingefuegter Produkte
     */
    public function seedTenantCatalog(int $webappId, string $niche, string $ds24AffiliateId, int $limit = self::SEED_COUNT_PER_TENANT): int
    {
        if ($webappId <= 0 || $niche === '' || $ds24AffiliateId === '') return 0;

        $poolItems = $this->db->query(
            'SELECT * FROM affiliate_niche_pool WHERE niche = ? AND active = 1 ORDER BY priority DESC, id ASC LIMIT ' . (int)$limit,
            [$niche]
        );
        if (empty($poolItems)) return 0;

        // Welche Pool-Produkte stecken bereits im Catalog (per ref_digistore_product_id)?
        $existing = $this->db->query(
            "SELECT ref_digistore_product_id FROM product_catalog WHERE webapp_id = ? AND source = 'digistore24' AND ref_digistore_product_id IS NOT NULL",
            [$webappId]
        );
        $existingIds = array_map(fn($r) => (string)$r->ref_digistore_product_id, $existing);

        $inserted = 0;
        foreach ($poolItems as $p) {
            if (in_array((string)$p->ds24_product_id, $existingIds, true)) continue;

            $affLink = self::buildAffiliateLink($p->ds24_product_id, $ds24AffiliateId);

            $this->db->insert(
                "INSERT INTO product_catalog
                 (webapp_id, name, description, image_url, price_eur, billing_type, currency, category, source, purchase_url, affiliate_promo_url, commission_percent, target_audience, pain_points, benefits, ai_pitch_hint, priority, ref_digistore_product_id, active, sort_order)
                 VALUES (?, ?, ?, ?, ?, 'one_time', 'eur', 'affiliate', 'digistore24', NULL, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)",
                [
                    $webappId,
                    $p->product_name,
                    $p->description,
                    $p->image_url,
                    (float)$p->price_eur,
                    $affLink,
                    (float)$p->commission_percent,
                    $p->target_audience,
                    $p->pain_points,
                    $p->benefits,
                    $p->ai_pitch_hint,
                    (int)$p->priority,
                    $p->ds24_product_id,
                    (int)$p->priority,
                ]
            );
            $inserted++;
        }
        return $inserted;
    }

    /**
     * Aktualisiert den Affiliate-Link aller existierenden Catalog-Eintraege
     * eines Tenants — wird gerufen wenn Admin DS24-ID nachtraeglich aendert.
     */
    public function refreshTenantAffiliateLinks(int $webappId, string $newAffiliateId): int
    {
        $rows = $this->db->query(
            "SELECT id, ref_digistore_product_id FROM product_catalog WHERE webapp_id = ? AND source = 'digistore24' AND ref_digistore_product_id IS NOT NULL",
            [$webappId]
        );
        $count = 0;
        foreach ($rows as $r) {
            $link = self::buildAffiliateLink((string)$r->ref_digistore_product_id, $newAffiliateId);
            $this->db->execute('UPDATE product_catalog SET affiliate_promo_url = ? WHERE id = ?', [$link, $r->id]);
            $count++;
        }
        return $count;
    }

    /**
     * Pool-Statistik fuer SuperAdmin-Dashboard.
     */
    public function stats(): array
    {
        $total = $this->db->queryOne('SELECT COUNT(*) c FROM affiliate_niche_pool');
        $active = $this->db->queryOne('SELECT COUNT(*) c FROM affiliate_niche_pool WHERE active = 1');
        $byNiche = $this->db->query('SELECT niche, COUNT(*) c FROM affiliate_niche_pool WHERE active = 1 GROUP BY niche ORDER BY c DESC');
        return [
            'total'    => (int)($total->c ?? 0),
            'active'   => (int)($active->c ?? 0),
            'by_niche' => array_map(fn($r) => ['niche' => $r->niche, 'count' => (int)$r->c], $byNiche),
        ];
    }
}
