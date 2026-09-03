<?php
/**
 * MemberArDs24OwnController v1.0 (03.09.2026)
 *
 * Digistore24 fuer EIGENE Produkte des Autoresponder-Kunden.
 *
 * ABGRENZUNG zu ArDs24PostbackController (/ds24): dort geht es um FREMDE
 * Produkte (Affiliate-Postback). Hier um die eigenen: Zugangsdaten
 * hinterlegen, Produktliste per API holen, IPN-Adresse und -Status zeigen.
 * Eigener Praefix /ds24-own, damit sich beide nicht in die Quere kommen.
 *
 * WO DIE DATEN LIEGEN: webapp_api_configs des Autoresponder-Webapps
 * (autoresponder_accounts.webapp_id). Genau dort liest ArDigistoreController
 * die IPN-Passphrase — ein Speicherort, kein zweiter Weg.
 *
 * Schluessel werden verschluesselt (EncryptionService) und NIE zurueckgegeben,
 * nur ob sie gesetzt sind.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\EncryptionService;

class MemberArDs24OwnController
{
    private const API_HOSTS = [
        'https://www.digistore24-api.com/api/call',
        'https://www.digistore24.com/api/call',
    ];

    /** GET /member/autoresponder/ds24-own */
    public function show(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        Response::success($this->state((int)$acc->webapp_id));
    }

    /**
     * POST /member/autoresponder/ds24-own
     * Body: { api_key?, ipn_password? } — leere Felder bleiben unveraendert.
     */
    public function save(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;
        $in  = $this->json();
        $key = trim((string)($in['api_key'] ?? ''));
        $pw  = trim((string)($in['ipn_password'] ?? ''));

        if ($key === '' && $pw === '') {
            Response::error('Bitte API-Schlüssel oder IPN-Passphrase angeben.', 422);
            return;
        }
        try {
            $enc = EncryptionService::getInstance();
            $db  = Database::getInstance();
            $db->execute(
                "INSERT INTO webapp_api_configs (webapp_id, created_at, updated_at) VALUES (?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE updated_at = NOW()",
                [$wid]
            );
            if ($key !== '') {
                $db->execute("UPDATE webapp_api_configs SET digistore_api_key = ? WHERE webapp_id = ?",
                    [$enc->encrypt($key), $wid]);
            }
            if ($pw !== '') {
                $db->execute("UPDATE webapp_api_configs SET digistore_ipn_password = ? WHERE webapp_id = ?",
                    [$enc->encrypt($pw), $wid]);
            }
        } catch (\Throwable $e) {
            error_log('[ArDs24Own] save: ' . $e->getMessage());
            Response::error('Zugangsdaten konnten nicht gespeichert werden.', 500);
            return;
        }
        Response::success($this->state($wid), 'Digistore24-Zugang gespeichert.');
    }

    /** GET /member/autoresponder/ds24-own/products */
    public function products(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;

        $apiKey = '';
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT digistore_api_key FROM webapp_api_configs WHERE webapp_id = ?", [$wid]);
            if ($row && !empty($row->digistore_api_key)) {
                $apiKey = (string)EncryptionService::getInstance()->decryptSafe($row->digistore_api_key);
            }
        } catch (\Throwable $e) {
            error_log('[ArDs24Own] key: ' . $e->getMessage());
        }
        if ($apiKey === '') {
            Response::error('Kein Digistore24 API-Schlüssel hinterlegt.', 422);
            return;
        }

        $errors = [];
        foreach (self::API_HOSTS as $host) {
            [$status, $body, $err] = $this->httpGet($host . '/listProducts', $apiKey);
            if ($err) { $errors[] = $err; continue; }
            if ($status < 200 || $status >= 300) { $errors[] = "HTTP {$status}"; continue; }
            $json = json_decode($body, true);
            if (!is_array($json)) { $errors[] = 'kein JSON'; continue; }
            if (($json['result'] ?? $json['status'] ?? '') === 'error') {
                Response::error('Digistore24 meldet: ' . (string)($json['message'] ?? 'Fehler'), 502);
                return;
            }
            Response::success(['products' => $this->normalize($json['data'] ?? [])]);
            return;
        }
        error_log('[ArDs24Own] listProducts: ' . implode(' | ', $errors));
        Response::error('Digistore24 nicht erreichbar.', 502);
    }

    // ────────────────────────────────────────────── intern

    private function state(int $wid): array
    {
        $hasKey = false; $hasPw = false; $last = null;
        try {
            $db = Database::getInstance();
            $r = $db->queryOne(
                "SELECT digistore_api_key, digistore_ipn_password FROM webapp_api_configs WHERE webapp_id = ?", [$wid]);
            $hasKey = $r && !empty($r->digistore_api_key);
            $hasPw  = $r && !empty($r->digistore_ipn_password);

            $l = $db->queryOne(
                "SELECT new_value, created_at FROM audit_log
                  WHERE action = 'ar_ds24_ipn' AND entity_type = 'order' AND entity_id = ?
                  ORDER BY id DESC LIMIT 1", [$wid]);
            if ($l) {
                $v = json_decode((string)$l->new_value, true) ?: [];
                $last = ['at' => (string)$l->created_at,
                         'event' => (string)($v['event'] ?? ''),
                         'product_id' => (string)($v['product_id'] ?? '')];
            }
        } catch (\Throwable $e) {
            error_log('[ArDs24Own] state: ' . $e->getMessage());
        }
        return [
            'has_api_key'      => $hasKey,
            'has_ipn_password' => $hasPw,
            'ipn_url'          => 'https://glulando.de/api/webhooks/digistore24/ar/' . $wid,
            'last_ipn'         => $last,
        ];
    }

    private function httpGet(string $url, string $apiKey): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER     => ['X-DS-API-KEY: ' . $apiKey, 'Accept: application/json',
                                       'User-Agent: Glulando/1.0'],
        ]);
        $body = curl_exec($ch);
        $st   = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        return [$st, (string)$body, $err ?: null];
    }

    private function normalize(array $data): array
    {
        $rows = $data['products'] ?? $data;
        if (!is_array($rows)) return [];
        $out = [];
        foreach ($rows as $p) {
            if (!is_array($p)) continue;
            $id = (string)($p['id'] ?? $p['product_id'] ?? '');
            if ($id === '') continue;
            $price = $p['first_amount'] ?? $p['amount'] ?? $p['price'] ?? null;
            $out[] = [
                'product_id'      => $id,
                'name'            => (string)($p['name'] ?? $p['product_name'] ?? '(ohne Namen)'),
                'price'           => $price !== null ? (float)$price : null,
                'currency'        => (string)($p['currency'] ?? 'EUR'),
                'is_subscription' => (bool)($p['is_subscription'] ?? $p['subscription'] ?? false),
            ];
        }
        usort($out, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        return $out;
    }

    private function account(): ?object
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return null; }
        $acc = AutoresponderAccountService::forUser((int)$user->sub);
        if (!$acc) { Response::error('Kein Autoresponder-Zugang vorhanden.', 403); return null; }
        return $acc;
    }

    private function json(): array
    {
        return json_decode((string)file_get_contents('php://input'), true) ?: [];
    }
}
