<?php
/**
 * glulando.de — Admin Affiliate Products Controller v1.1 (LITE Phase 3.1)
 * v1.1: + AffiliateAiEnricher — KI fuellt Pitch-Hint + verbessert Beschreibung
 * v1.0: REST-CRUD + Promolink-Auto-Fetch
 *
 * Endpoints:
 *   POST   /preview     Promolink → Live-Preview (OG-Fetch + KI-Anreicherung)
 *   GET    /            Liste
 *   POST   /            Speichern
 *   PATCH  /{id}        Update (Pitch/Priority/Active)
 *   DELETE /{id}        Loeschen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\Ds24SalesPageFetcher;
use Glulando\Services\AffiliateAiEnricher;

class AdminAffiliateProductsController
{
    private Database $db;
    private Ds24SalesPageFetcher $fetcher;
    private AffiliateAiEnricher $enricher;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->fetcher = new Ds24SalesPageFetcher();
        $this->enricher = new AffiliateAiEnricher();
    }

    public function preview(array $params): void
    {
        $input = $this->getJsonInput();
        $promolink = trim((string)($input['promolink'] ?? ''));
        if ($promolink === '') Response::error('Promolink erforderlich', 422);

        try {
            $data = $this->fetcher->fetchByPromolink($promolink);
        } catch (\InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (\Throwable $e) {
            error_log('[AffiliateProducts] preview fetch failed: ' . $e->getMessage());
            Response::error('Sales-Page konnte nicht geladen werden — bitte Daten manuell eingeben', 502);
        }

        // KI-Anreicherung: Pitch-Hint generieren + Beschreibung optimieren
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid > 0) {
            $data = $this->enricher->enrich($data, $wid);
            // Wenn KI eine bessere Beschreibung geliefert hat → uebernehmen
            if (!empty($data['description_improved'])) {
                $data['description'] = $data['description_improved'];
            }
        }

        // Tenant-DS24-ID gegen Promolink-Affiliate-ID checken (warnen wenn unterschiedlich)
        $tenantDs24 = $this->getTenantDs24Id();
        $warning = null;
        if ($tenantDs24 && !empty($data['affiliate_id']) && strcasecmp($tenantDs24, $data['affiliate_id']) !== 0) {
            $warning = "Achtung: Promolink enthaelt Affiliate-ID '{$data['affiliate_id']}', deine hinterlegte ID ist '{$tenantDs24}'. Wir speichern den Link mit DEINER ID.";
            $data['affiliate_id'] = $tenantDs24;
            $data['promolink_url'] = Ds24SalesPageFetcher::buildPromolink($data['product_id'], $tenantDs24);
        }

        // Doppel-Check: Produkt schon im Catalog?
        $existing = null;
        if ($wid > 0) {
            $existing = $this->db->queryOne(
                "SELECT id, name FROM product_catalog WHERE webapp_id = ? AND source = 'digistore24' AND ref_digistore_product_id = ?",
                [$wid, $data['product_id']]
            );
        }

        Response::success([
            'preview'         => $data,
            'warning'         => $warning,
            'already_in_list' => $existing ? ['id' => (int)$existing->id, 'name' => $existing->name] : null,
        ]);
    }

    public function list(array $params): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) Response::error('Webapp-Kontext fehlt', 400);

        $rows = $this->db->query(
            "SELECT id, name, description, image_url, price_eur, commission_percent,
                    affiliate_promo_url, ai_pitch_hint, priority, active, ref_digistore_product_id,
                    created_at
             FROM product_catalog
             WHERE webapp_id = ? AND source = 'digistore24' AND category = 'affiliate'
             ORDER BY active DESC, priority DESC, created_at DESC",
            [$wid]
        );
        Response::success(['items' => $rows, 'count' => count($rows)]);
    }

    public function create(array $params): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) Response::error('Webapp-Kontext fehlt', 400);

        $input = $this->getJsonInput();
        $productId   = trim((string)($input['product_id'] ?? ''));
        $name        = trim((string)($input['name'] ?? ''));
        $pitchHint   = trim((string)($input['ai_pitch_hint'] ?? ''));
        $description = trim((string)($input['description'] ?? ''));
        $imageUrl    = trim((string)($input['image_url'] ?? ''));
        $priceEur    = (float)($input['price_eur'] ?? 0);
        $commission  = (float)($input['commission_percent'] ?? 0);
        $priority    = max(0, min(10, (int)($input['priority'] ?? 5)));

        $errors = [];
        if (!preg_match('/^[a-zA-Z0-9_-]{1,50}$/', $productId)) $errors[] = 'Produkt-ID ungueltig';
        if ($name === '') $errors[] = 'Produktname erforderlich';
        if ($pitchHint === '') $errors[] = 'KI-Pitch-Hinweis erforderlich (wann soll empfohlen werden?)';
        if ($errors) Response::error('Validierungsfehler', 422, $errors);

        $tenantDs24 = $this->getTenantDs24Id();
        if (!$tenantDs24) Response::error('Keine DS24-Affiliate-ID hinterlegt — bitte in Einstellungen ergaenzen', 422);

        // Duplikat-Check
        $existing = $this->db->queryOne(
            "SELECT id FROM product_catalog WHERE webapp_id = ? AND source = 'digistore24' AND ref_digistore_product_id = ?",
            [$wid, $productId]
        );
        if ($existing) Response::error('Dieses Produkt ist bereits in deiner Liste', 409);

        $promolink = Ds24SalesPageFetcher::buildPromolink($productId, $tenantDs24);

        $id = $this->db->insert(
            "INSERT INTO product_catalog
             (webapp_id, name, description, image_url, price_eur, billing_type, currency, category, source,
              affiliate_promo_url, commission_percent, ai_pitch_hint, priority, ref_digistore_product_id, active, sort_order)
             VALUES (?, ?, ?, ?, ?, 'one_time', 'eur', 'affiliate', 'digistore24', ?, ?, ?, ?, ?, 1, ?)",
            [$wid, $name, $description, $imageUrl, $priceEur, $promolink, $commission, $pitchHint, $priority, $productId, $priority]
        );

        Response::success(['id' => $id], 'Produkt aktiviert', 201);
    }

    public function update(array $params): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $id  = (int)($params['id'] ?? 0);
        if ($wid <= 0 || $id <= 0) Response::error('Ung&#xFC;ltige Anfrage', 400);

        $row = $this->db->queryOne(
            "SELECT id FROM product_catalog WHERE id = ? AND webapp_id = ? AND source = 'digistore24'",
            [$id, $wid]
        );
        if (!$row) Response::error('Produkt nicht gefunden', 404);

        $input = $this->getJsonInput();
        $allowed = ['ai_pitch_hint','priority','active','commission_percent'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $input)) continue;
            $set[] = "$k = ?";
            $v = $input[$k];
            if ($k === 'active') $v = (int)(bool)$v;
            if ($k === 'priority') $v = max(0, min(10, (int)$v));
            if ($k === 'commission_percent') $v = (float)$v;
            $vals[] = $v;
        }
        if (!$set) Response::error('Keine A&#xCC;nderungen', 422);
        $vals[] = $id;
        $this->db->execute("UPDATE product_catalog SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function delete(array $params): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $id  = (int)($params['id'] ?? 0);
        if ($wid <= 0 || $id <= 0) Response::error('Ung&#xFC;ltige Anfrage', 400);
        $this->db->execute(
            "DELETE FROM product_catalog WHERE id = ? AND webapp_id = ? AND source = 'digistore24'",
            [$id, $wid]
        );
        Response::success(null, 'Geloescht');
    }

    private function getTenantDs24Id(): ?string
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) return null;
        $row = $this->db->queryOne(
            'SELECT t.ds24_affiliate_id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ?',
            [$wid]
        );
        $id = $row ? trim((string)($row->ds24_affiliate_id ?? '')) : '';
        return $id !== '' ? $id : null;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
