<?php
/**
 * glulando.de — Digistore24 Products Controller v1.0
 *
 * Ruft die Produkt-Liste des Vendors via Digistore24 API v2 ab und gibt
 * sie normalisiert zurueck. Damit kann der Admin in /admin/settings seine
 * Produkte sehen und bequem mit Kursen / Credit-Paketen / Learning Paths
 * verknuepfen, statt Produkt-IDs manuell zu kopieren.
 *
 * GET /api/v1/admin/settings/digistore/products-list
 *
 * Nutzt den bereits in webapp_api_configs.digistore_api_key hinterlegten
 * Key (verschluesselt via EncryptionService).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\EncryptionService;

class DigistoreProductsController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function list(): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Kein Webapp-Kontext.', 400); return; }

        $config = $this->db->queryOne(
            "SELECT digistore_api_key FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );
        if (!$config || empty($config->digistore_api_key)) {
            Response::error('Digistore24 API-Key nicht hinterlegt. Bitte unter Payment-Einstellungen eintragen.', 422);
            return;
        }

        $apiKey = EncryptionService::getInstance()->decryptSafe($config->digistore_api_key);
        if (empty($apiKey)) {
            Response::error('API-Key konnte nicht entschluesselt werden.', 500);
            return;
        }

        $result = $this->callDigistore('listProducts', $apiKey);
        if ($result === null) {
            Response::error('Digistore24 API nicht erreichbar.', 502);
            return;
        }
        if (($result['result'] ?? '') !== 'success') {
            $msg = $result['message'] ?? 'Unbekannter API-Fehler';
            Response::error("Digistore24 meldet: {$msg}", 502);
            return;
        }

        $products = $this->normalizeProducts($result['data'] ?? []);

        // Bereits verknuepfte Produkt-IDs ermitteln, damit die UI zeigen kann
        // welche noch frei sind
        $linked = $this->getLinkedProductIds($webappId);

        Response::success([
            'products' => $products,
            'linked_product_ids' => $linked,
            'total' => count($products),
        ]);
    }

    /**
     * Ruft Digistore24 API v2 auf.
     * Endpoint: https://www.digistore24.com/api/call/{function}
     * Auth: Header X-DS-API-KEY
     */
    private function callDigistore(string $function, string $apiKey): ?array
    {
        $url = "https://www.digistore24.com/api/call/{$function}";
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'X-DS-API-KEY: ' . $apiKey,
                'Accept: application/json',
            ],
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err) { error_log("[DS24 API] cURL: {$err}"); return null; }
        if ($code < 200 || $code >= 300) { error_log("[DS24 API] HTTP {$code}: {$body}"); return null; }

        $json = json_decode($body, true);
        return is_array($json) ? $json : null;
    }

    /**
     * Normalisiert die Digistore-Produktliste. Digistore liefert je nach API-
     * Version leicht unterschiedliche Feldnamen; wir vereinheitlichen.
     */
    private function normalizeProducts(array $data): array
    {
        // Digistore kann 'data' direkt oder verschachtelt unter 'products' liefern
        $rows = $data['products'] ?? $data;
        if (!is_array($rows)) return [];

        $out = [];
        foreach ($rows as $p) {
            if (!is_array($p)) continue;
            $productId = (string)($p['id'] ?? $p['product_id'] ?? '');
            if (empty($productId)) continue;

            $price = $p['first_amount'] ?? $p['amount'] ?? $p['price'] ?? null;
            $isSub = (bool)($p['is_subscription'] ?? $p['subscription'] ?? false);
            $name  = $p['name'] ?? ($p['product_name'] ?? '(ohne Namen)');

            $out[] = [
                'product_id'      => $productId,
                'name'            => $name,
                'price'           => $price !== null ? (float)$price : null,
                'currency'        => $p['currency'] ?? 'EUR',
                'is_subscription' => $isSub,
                'language'        => $p['language'] ?? null,
            ];
        }

        // Alphabetisch nach Name sortieren fuer bessere UX
        usort($out, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return $out;
    }

    /**
     * Sammelt alle bereits verknuepften Produkt-IDs in dieser Webapp —
     * aus Kursen, Credit-Paketen, Learning Paths und Mappings.
     * Damit kann die UI zeigen welche Produkte noch frei sind.
     */
    private function getLinkedProductIds(int $webappId): array
    {
        $ids = [];

        $rows = $this->db->query("SELECT digistore_product_id FROM courses WHERE webapp_id = ? AND digistore_product_id IS NOT NULL AND digistore_product_id != ''", [$webappId]);
        foreach ($rows as $r) $ids[] = (string)$r->digistore_product_id;

        $rows = $this->db->query("SELECT digistore_product_id FROM credit_packages WHERE (webapp_id = ? OR webapp_id IS NULL) AND digistore_product_id IS NOT NULL AND digistore_product_id != ''", [$webappId]);
        foreach ($rows as $r) $ids[] = (string)$r->digistore_product_id;

        $rows = $this->db->query("SELECT digistore_product_id FROM digistore_product_mappings WHERE webapp_id = ? AND active = 1", [$webappId]);
        foreach ($rows as $r) $ids[] = (string)$r->digistore_product_id;

        $rows = $this->db->query("SELECT digistore_product_id FROM course_price_tiers WHERE webapp_id = ? AND active = 1 AND digistore_product_id IS NOT NULL AND digistore_product_id != ''", [$webappId]);
        foreach ($rows as $r) $ids[] = (string)$r->digistore_product_id;

        return array_values(array_unique(array_filter($ids)));
    }
}
