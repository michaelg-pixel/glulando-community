<?php
/**
 * glulando.de — Admin Affiliate Products Controller v1.7 (LITE Phase 3.6)
 * v1.7: + KI-Vorschlag-Modus im preview-Endpoint. Wenn 'manual_name' gesendet
 *       wird, erzeugt die KI Pitch + Beschreibung allein aus dem eingegebenen
 *       Namen (ohne Sales-Page-Fetch). Loest das Problem, dass Amazon-Kurzlinks
 *       (amzn.eu) serverseitig oft gar keine Produktdaten liefern — der Admin
 *       tippt den Namen ein und laesst die KI den Rest generieren.
 * v1.6: + Amazon-Partnerprogramm. Neben DS24- und Custom-Domain-Links kann der
 *       Admin jetzt einen fertigen Amazon-Partnerlink (Tracking-Tag bereits drin)
 *       einfuegen. Der Link wird 1:1 gespeichert (source='amazon'), KEINE DS24-ID
 *       noetig. Erkennung ueber Pseudo-ID-Praefix 'az_' (vom Fetcher vergeben).
 *       Alle SELECT/Dubletten-Checks beruecksichtigen jetzt source IN (ds24,amazon).
 *       list() liefert zusaetzlich die source-Spalte fuer das Frontend-Label.
 * v1.5: + Custom-Domain-Promolinks (eigene Sales-Page + #aff=). Bei diesen Links
 *       gibt es keine DS24-Redir-URL — der Original-Link wird 1:1 gespeichert
 *       (serverseitig via parsePromolink revalidiert, kein Einschleusen moeglich).
 *       Klassische DS24-Links bleiben unveraendert (Redir mit Tenant-Affiliate-ID).
 * v1.4: + featured_until Support. Wenn Admin ein Produkt "diese Woche pusht",
 *       wird featured_until gesetzt. CommunityAutoPostController bevorzugt
 *       das Produkt dann massiv in den AutoPost-Empfehlungen.
 *       SELECT/UPDATE entsprechend erweitert. CREATE laesst es bewusst aus —
 *       Featured wird nachtraeglich per Edit gesetzt (kein Default beim Anlegen).
 * v1.3: + valid_until Support (Aktions-Endzeitpunkt fuer Live-Countdown)
 * v1.2: getTenantDs24Id() Fallback-Kette
 * v1.1: + AffiliateAiEnricher
 * v1.0: REST-CRUD + Promolink-Auto-Fetch
 *
 * Endpoints:
 *   POST   /preview     Promolink → Live-Preview
 *   GET    /            Liste
 *   POST   /            Speichern
 *   PATCH  /{id}        Update (inkl. featured_until)
 *   DELETE /{id}        Loeschen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\Ds24SalesPageFetcher;
use Glulando\Services\AffiliateAiEnricher;

class AdminAffiliateProductsController
{
    /** v1.6: Quellen die auf dieser Seite verwaltet werden (DS24 + Amazon). */
    private const SOURCES = ['digistore24', 'amazon'];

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
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);

        // v1.7: KI-Vorschlag-Modus. Wenn der Admin einen Produktnamen manuell
        // eingegeben hat (z.B. bei Amazon-Kurzlinks, die Amazon nicht ausliefert),
        // erzeugt die KI Pitch + Beschreibung allein aus Name/Beschreibung —
        // OHNE erneuten Sales-Page-Fetch. Liefert nur das angereicherte Ergebnis.
        $manualName = trim((string)($input['manual_name'] ?? ''));
        if ($manualName !== '') {
            $data = [
                'name'        => $manualName,
                'description' => trim((string)($input['manual_description'] ?? '')),
            ];
            if ($wid > 0) {
                $data = $this->enricher->enrich($data, $wid);
                if (!empty($data['description_improved'])) {
                    $data['description'] = $data['description_improved'];
                }
            }
            Response::success([
                'ai_pitch_hint' => (string)($data['ai_pitch_hint'] ?? ''),
                'description'   => (string)($data['description'] ?? ''),
                'ai_enriched'   => !empty($data['ai_enriched']),
            ]);
        }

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

        if ($wid > 0) {
            $data = $this->enricher->enrich($data, $wid);
            if (!empty($data['description_improved'])) {
                $data['description'] = $data['description_improved'];
            }
        }

        // v1.6: source bestimmen (amazon | custom-domain | digistore24) anhand Pseudo-ID.
        $source = self::detectSource($data);
        $data['source'] = $source;

        // v1.5/1.6: Bei klassischen DS24-Links wird der Link mit DER Tenant-ID gebaut.
        // Bei Custom-Domain- UND Amazon-Links bleibt der Original-Link 1:1 erhalten
        // (Affiliate-Tag steckt schon drin) — wir ueberschreiben NICHTS.
        $isOriginalLink = ($source !== 'digistore24');
        $tenantDs24 = $this->getTenantDs24Id();
        $warning = null;
        if (!$isOriginalLink && $tenantDs24 && !empty($data['affiliate_id']) && strcasecmp($tenantDs24, $data['affiliate_id']) !== 0) {
            $warning = "Achtung: Promolink enthaelt Affiliate-ID '{$data['affiliate_id']}', deine hinterlegte ID ist '{$tenantDs24}'. Wir speichern den Link mit DEINER ID.";
            $data['affiliate_id'] = $tenantDs24;
            $data['promolink_url'] = Ds24SalesPageFetcher::buildPromolink($data['product_id'], $tenantDs24);
        }

        $existing = null;
        if ($wid > 0) {
            $existing = $this->db->queryOne(
                "SELECT id, name FROM product_catalog
                 WHERE webapp_id = ? AND source IN ('digistore24','amazon') AND ref_digistore_product_id = ?",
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
                    source, valid_until, featured_until, created_at
             FROM product_catalog
             WHERE webapp_id = ? AND source IN ('digistore24','amazon') AND category = 'affiliate'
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
        $validUntil  = $this->parseValidUntil($input['valid_until'] ?? null);
        $promolinkUrl = trim((string)($input['promolink_url'] ?? ''));

        $errors = [];
        if (!preg_match('/^[a-zA-Z0-9_-]{1,50}$/', $productId)) $errors[] = 'Produkt-ID ungueltig';
        if ($name === '') $errors[] = 'Produktname erforderlich';
        if ($pitchHint === '') $errors[] = 'KI-Pitch-Hinweis erforderlich (wann soll empfohlen werden?)';
        if ($errors) Response::error('Validierungsfehler', 422, $errors);

        $existing = $this->db->queryOne(
            "SELECT id FROM product_catalog
             WHERE webapp_id = ? AND source IN ('digistore24','amazon') AND ref_digistore_product_id = ?",
            [$wid, $productId]
        );
        if ($existing) Response::error('Dieses Produkt ist bereits in deiner Liste', 409);

        // v1.6: Link + source bestimmen anhand Pseudo-ID-Praefix.
        //   az_  → Amazon: Original-Link 1:1 (Tracking-Tag steckt drin), source='amazon'
        //   cd_  → Custom-Domain: Original-Link 1:1, revalidiert, source='digistore24'
        //   sonst → klassisch DS24: Redir-Link mit Tenant-Affiliate-ID bauen
        $isAmazon = (strncmp($productId, 'az_', 3) === 0);
        $isCustom = (strncmp($productId, 'cd_', 3) === 0);

        if ($isAmazon) {
            $reparsed = $promolinkUrl !== '' ? Ds24SalesPageFetcher::parsePromolink($promolinkUrl) : null;
            if (!$reparsed || ($reparsed['product_id'] ?? '') !== $productId) {
                Response::error('Amazon-Partnerlink ungueltig oder manipuliert', 422);
            }
            $promolink = $promolinkUrl; // Original 1:1, Tag bleibt erhalten
            $source    = 'amazon';
        } elseif ($isCustom) {
            $reparsed = $promolinkUrl !== '' ? Ds24SalesPageFetcher::parsePromolink($promolinkUrl) : null;
            if (!$reparsed || empty($reparsed['is_custom_domain']) || $reparsed['product_id'] !== $productId) {
                Response::error('Custom-Domain-Promolink ungueltig oder manipuliert', 422);
            }
            $promolink = $promolinkUrl; // Original 1:1
            $source    = 'digistore24';
        } else {
            $tenantDs24 = $this->getTenantDs24Id();
            if (!$tenantDs24) Response::error('Keine DS24-Affiliate-ID hinterlegt — bitte in Einstellungen ergaenzen', 422);
            $promolink = Ds24SalesPageFetcher::buildPromolink($productId, $tenantDs24);
            $source    = 'digistore24';
        }

        $id = $this->db->insert(
            "INSERT INTO product_catalog
             (webapp_id, name, description, image_url, price_eur, billing_type, currency, category, source,
              affiliate_promo_url, commission_percent, ai_pitch_hint, priority, ref_digistore_product_id,
              valid_until, active, sort_order)
             VALUES (?, ?, ?, ?, ?, 'one_time', 'eur', 'affiliate', ?, ?, ?, ?, ?, ?, ?, 1, ?)",
            [$wid, $name, $description, $imageUrl, $priceEur, $source, $promolink, $commission, $pitchHint, $priority, $productId, $validUntil, $priority]
        );

        Response::success(['id' => $id], 'Produkt aktiviert', 201);
    }

    public function update(array $params): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $id  = (int)($params['id'] ?? 0);
        if ($wid <= 0 || $id <= 0) Response::error('Ungueltige Anfrage', 400);

        $row = $this->db->queryOne(
            "SELECT id FROM product_catalog
             WHERE id = ? AND webapp_id = ? AND source IN ('digistore24','amazon')",
            [$id, $wid]
        );
        if (!$row) Response::error('Produkt nicht gefunden', 404);

        $input = $this->getJsonInput();
        // v1.4: + featured_until
        $allowed = ['ai_pitch_hint','priority','active','commission_percent','valid_until','featured_until'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $input)) continue;
            $set[] = "$k = ?";
            $v = $input[$k];
            if ($k === 'active') $v = (int)(bool)$v;
            if ($k === 'priority') $v = max(0, min(10, (int)$v));
            if ($k === 'commission_percent') $v = (float)$v;
            if ($k === 'valid_until' || $k === 'featured_until') $v = $this->parseValidUntil($v);
            $vals[] = $v;
        }
        if (!$set) Response::error('Keine Aenderungen', 422);
        $vals[] = $id;
        $this->db->execute("UPDATE product_catalog SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function delete(array $params): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $id  = (int)($params['id'] ?? 0);
        if ($wid <= 0 || $id <= 0) Response::error('Ungueltige Anfrage', 400);
        $this->db->execute(
            "DELETE FROM product_catalog
             WHERE id = ? AND webapp_id = ? AND source IN ('digistore24','amazon')",
            [$id, $wid]
        );
        Response::success(null, 'Geloescht');
    }

    /**
     * v1.6: Bestimmt die Quelle eines geparsten Fetch-Results anhand der
     * Pseudo-Produkt-ID, die der Fetcher vergibt:
     *   az_… → 'amazon'   cd_… → 'digistore24' (Custom-Domain)   sonst → 'digistore24'
     */
    private static function detectSource(array $data): string
    {
        $pid = (string)($data['product_id'] ?? '');
        if (strncmp($pid, 'az_', 3) === 0) return 'amazon';
        return 'digistore24';
    }

    /**
     * Liefert die DS24-Affiliate-ID des aktuellen Tenants.
     * Fallback-Kette (v1.2):
     *   1. tenants.ds24_affiliate_id (primaer)
     *   2. webapp_api_configs.digistore_vendor_id
     *   3. users.referral_digistore_id des Tenant-Owners
     */
    private function getTenantDs24Id(): ?string
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) return null;

        $row = $this->db->queryOne(
            'SELECT t.ds24_affiliate_id, t.owner_user_id
             FROM webapps w JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ?',
            [$wid]
        );
        $id = $row ? trim((string)($row->ds24_affiliate_id ?? '')) : '';
        if ($id !== '') return $id;

        $cfg = $this->db->queryOne(
            'SELECT digistore_vendor_id FROM webapp_api_configs WHERE webapp_id = ?',
            [$wid]
        );
        $vid = $cfg ? trim((string)($cfg->digistore_vendor_id ?? '')) : '';
        if ($vid !== '') return $vid;

        $ownerId = (int)($row->owner_user_id ?? 0);
        if ($ownerId > 0) {
            $u = $this->db->queryOne(
                'SELECT referral_digistore_id FROM users WHERE id = ?',
                [$ownerId]
            );
            $rid = $u ? trim((string)($u->referral_digistore_id ?? '')) : '';
            if ($rid !== '') return $rid;
        }

        return null;
    }

    /**
     * Parst valid_until/featured_until-Input (datetime-local, ISO oder leer).
     * Rueckgabe: 'Y-m-d H:i:s' oder NULL.
     */
    private function parseValidUntil($raw): ?string
    {
        if ($raw === null) return null;
        $s = trim((string)$raw);
        if ($s === '') return null;
        $ts = strtotime($s);
        if ($ts === false) return null;
        return date('Y-m-d H:i:s', $ts);
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
