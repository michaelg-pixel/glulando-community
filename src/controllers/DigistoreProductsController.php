<?php
/**
 * glulando.de — Digistore24 Products Controller v1.1
 *
 * v1.1: Defensive API-Calls mit zwei URL-Varianten (www.digistore24-api.com
 *       + Fallback www.digistore24.com). Besseres Error-Reporting an den
 *       Client. Debug-Logs fuer Diagnose.
 * v1.0: Initial
 *
 * Ruft die Produkt-Liste des Vendors via Digistore24 API v2 ab.
 *
 * GET /api/v1/admin/settings/digistore/products-list
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\EncryptionService;

class DigistoreProductsController
{
    private Database $db;

    // API v2-Endpoints in Prio-Reihenfolge — Digistore24 hat historisch
    // verschiedene Hostnames verwendet. Wir probieren sie durch.
    private const API_HOSTS = [
        'https://www.digistore24-api.com/api/call',
        'https://www.digistore24.com/api/call',
    ];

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
            error_log("[DS-Products] API-Key entschluesseln fehlgeschlagen fuer webapp_id={$webappId}");
            Response::error('API-Key konnte nicht entschluesselt werden. Bitte neu speichern.', 500);
            return;
        }

        $errors = [];
        $result = null;

        foreach (self::API_HOSTS as $host) {
            $url = $host . '/listProducts';
            [$status, $body, $curlErr] = $this->httpGet($url, $apiKey);

            error_log("[DS-Products] GET {$url} -> HTTP {$status}" . ($curlErr ? " curl:{$curlErr}" : ""));

            if ($curlErr) { $errors[] = "{$host}: {$curlErr}"; continue; }
            if ($status === 404) { $errors[] = "{$host}: 404 (Endpoint unbekannt)"; continue; }
            if ($status < 200 || $status >= 300) { $errors[] = "{$host}: HTTP {$status}"; continue; }

            $json = json_decode($body, true);
            if (!is_array($json)) { $errors[] = "{$host}: kein JSON"; continue; }

            // Digistore24 API Response-Format
            // Erfolg: {"result": "success", "data": [...]} oder {"status":"success","data":...}
            // Fehler: {"result": "error", "message": "..."} oder {"status":"error","message":"..."}
            $resultStatus = $json['result'] ?? $json['status'] ?? '';
            if ($resultStatus === 'error') {
                $msg = $json['message'] ?? 'Unbekannter Digistore-Fehler';
                $code = $json['code'] ?? '';
                Response::error("Digistore24 meldet: {$msg}" . ($code ? " ({$code})" : ''), 502);
                return;
            }
            if ($resultStatus !== 'success' && !isset($json['data'])) {
                $errors[] = "{$host}: Antwort ohne result=success und ohne data";
                error_log("[DS-Products] Unerwartete Antwort: " . substr($body, 0, 500));
                continue;
            }

            $result = $json;
            break; // Erfolgreich
        }

        if ($result === null) {
            $detail = implode(' | ', $errors);
            error_log("[DS-Products] Alle Hosts failed: {$detail}");
            Response::error("Digistore24 nicht erreichbar. Details: {$detail}", 502);
            return;
        }

        $products = $this->normalizeProducts($result['data'] ?? []);
        $linked = $this->getLinkedProductIds($webappId);

        Response::success([
            'products'           => $products,
            'linked_product_ids' => $linked,
            'total'              => count($products),
        ]);
    }

    /**
     * Ruft einen Digistore24-API-Endpoint mit Auth-Header auf.
     * Returns: [int httpStatus, string responseBody, string|null curlError]
     */
    private function httpGet(string $url, string $apiKey): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER     => [
                'X-DS-API-KEY: ' . $apiKey,
                'Accept: application/json',
                'User-Agent: Glulando/1.0',
            ],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return [$status, (string)$body, $err ?: null];
    }

    /**
     * Normalisiert die Digistore-Produktliste.
     */
    private function normalizeProducts(array $data): array
    {
        // Digistore kann 'products' verschachtelt oder direktes Array liefern
        $rows = $data['products'] ?? $data;
        if (!is_array($rows)) return [];

        $out = [];
        foreach ($rows as $p) {
            if (!is_array($p)) continue;
            $productId = (string)($p['id'] ?? $p['product_id'] ?? '');
            if (empty($productId)) continue;

            $price = $p['first_amount'] ?? $p['amount'] ?? $p['price'] ?? null;
            $isSub = (bool)($p['is_subscription'] ?? $p['subscription'] ?? false);
            $name  = $p['name'] ?? $p['product_name'] ?? '(ohne Namen)';

            $out[] = [
                'product_id'      => $productId,
                'name'            => $name,
                'price'           => $price !== null ? (float)$price : null,
                'currency'        => $p['currency'] ?? 'EUR',
                'is_subscription' => $isSub,
                'language'        => $p['language'] ?? null,
            ];
        }

        usort($out, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return $out;
    }

    /**
     * Sammelt alle bereits verknuepften Produkt-IDs.
     */
    private function getLinkedProductIds(int $webappId): array
    {
        $ids = [];
        try {
            $rows = $this->db->query("SELECT digistore_product_id FROM courses WHERE webapp_id = ? AND digistore_product_id IS NOT NULL AND digistore_product_id != ''", [$webappId]);
            foreach ($rows as $r) $ids[] = (string)$r->digistore_product_id;

            $rows = $this->db->query("SELECT digistore_product_id FROM credit_packages WHERE (webapp_id = ? OR webapp_id IS NULL) AND digistore_product_id IS NOT NULL AND digistore_product_id != ''", [$webappId]);
            foreach ($rows as $r) $ids[] = (string)$r->digistore_product_id;

            $rows = $this->db->query("SELECT digistore_product_id FROM digistore_product_mappings WHERE webapp_id = ? AND active = 1", [$webappId]);
            foreach ($rows as $r) $ids[] = (string)$r->digistore_product_id;

            $rows = $this->db->query("SELECT digistore_product_id FROM course_price_tiers WHERE webapp_id = ? AND active = 1 AND digistore_product_id IS NOT NULL AND digistore_product_id != ''", [$webappId]);
            foreach ($rows as $r) $ids[] = (string)$r->digistore_product_id;
        } catch (\Throwable $e) {
            error_log("[DS-Products] Linked-IDs Lookup Fehler: " . $e->getMessage());
        }

        return array_values(array_unique(array_filter($ids)));
    }
}
