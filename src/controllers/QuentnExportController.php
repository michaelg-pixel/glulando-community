<?php
/**
 * glulando.de — Quentn Export Controller v1.2
 * v1.2: baseUrl() robust — entfernt trailing Punkt/Slash/Whitespace (.env-Tippfehler-Schutz).
 * v1.1: queryOne null-safe (Zwischenvariablen statt ->c am Ausdruck).
 * Exportiert Community-Mitglieder (users role member/free) an Quentn.
 * - Zugang aus .env: QUENTN_API_KEY, QUENTN_BASE_URL
 *   (Base-URL z.B. https://<system_id>.<server_id>.quentn.com/public/api/v1)
 * - Exportiert NUR Mitglieder mit quentn_exported_at IS NULL (idempotent).
 * - Tag pro Export waehlbar (Quentn "terms", per ID).
 * - Uebergibt E-Mail, Name, Telefon + UTM-Quelldaten.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class QuentnExportController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /api/v1/admin/members/quentn/status — Konfig + Anzahl offener Leads */
    public function status(array $params = []): void
    {
        $tenantId = (int) ($GLOBALS['tenant_id'] ?? 0);
        $configured = $this->apiKey() !== '' && $this->baseUrl() !== '';

        $pRow = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM users
             WHERE tenant_id = ? AND role IN ('member','free')
               AND email IS NOT NULL AND email != ''
               AND quentn_exported_at IS NULL",
            [$tenantId]
        );
        $pending = (int) ($pRow->c ?? 0);

        $aRow = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM users
             WHERE tenant_id = ? AND role IN ('member','free')
               AND quentn_exported_at IS NOT NULL",
            [$tenantId]
        );
        $alreadyExported = (int) ($aRow->c ?? 0);

        Response::success([
            'configured'       => $configured,
            'pending'          => $pending,
            'already_exported' => $alreadyExported,
        ]);
    }

    /** GET /api/v1/admin/members/quentn/tags — verfuegbare Quentn-Tags (terms) */
    public function tags(array $params = []): void
    {
        if ($this->apiKey() === '' || $this->baseUrl() === '') {
            Response::error('Quentn ist nicht konfiguriert (.env).', 422);
            return;
        }
        [$code, $body] = $this->call('GET', '/terms', null);
        if ($code !== 200) {
            Response::error('Quentn-Tags konnten nicht geladen werden (HTTP ' . $code . ').', 502);
            return;
        }
        $data = json_decode($body, true) ?: [];
        $tags = [];
        foreach ($data as $t) {
            if (isset($t['id'], $t['name'])) {
                $tags[] = ['id' => (int) $t['id'], 'name' => $t['name']];
            }
        }
        Response::success(['tags' => $tags]);
    }

    /** POST /api/v1/admin/members/quentn/export — exportiert offene Leads */
    public function export(array $params = []): void
    {
        $tenantId = (int) ($GLOBALS['tenant_id'] ?? 0);

        if ($this->apiKey() === '' || $this->baseUrl() === '') {
            Response::error('Quentn ist nicht konfiguriert (.env).', 422);
            return;
        }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $tagIds = [];
        foreach (($input['tag_ids'] ?? []) as $id) {
            $id = (int) $id;
            if ($id > 0) $tagIds[] = $id;
        }

        $members = $this->db->query(
            "SELECT id, email, first_name, last_name, name, phone,
                    signup_utm_source, signup_utm_medium, signup_utm_campaign
             FROM users
             WHERE tenant_id = ? AND role IN ('member','free')
               AND email IS NOT NULL AND email != ''
               AND quentn_exported_at IS NULL
             ORDER BY created_at ASC
             LIMIT 500",
            [$tenantId]
        );

        if (empty($members)) {
            Response::success(['exported' => 0, 'failed' => 0], 'Keine neuen Leads zum Exportieren.');
            return;
        }

        $exported = 0;
        $failed   = 0;
        $errors   = [];

        foreach ($members as $m) {
            [$first, $last] = $this->splitName($m);
            $payload = [
                'mail'         => $m->email,
                'first_name'   => $first,
                'family_name'  => $last,
                'phone'        => $m->phone ?? '',
                'utm_source'   => $m->signup_utm_source ?? '',
                'utm_medium'   => $m->signup_utm_medium ?? '',
                'utm_campaign' => $m->signup_utm_campaign ?? '',
            ];
            if (!empty($tagIds)) {
                $payload['terms'] = $tagIds;
            }

            [$code, $resp] = $this->call('POST', '/contact', $payload);

            if ($code >= 200 && $code < 300) {
                $this->db->execute(
                    "UPDATE users SET quentn_exported_at = NOW() WHERE id = ?",
                    [(int) $m->id]
                );
                $exported++;
            } else {
                $failed++;
                if (count($errors) < 5) {
                    $errors[] = $m->email . ' (HTTP ' . $code . ')';
                }
                error_log("Quentn export failed uid={$m->id} http={$code} resp=" . substr((string) $resp, 0, 200));
            }
        }

        Response::success(
            ['exported' => $exported, 'failed' => $failed, 'errors' => $errors],
            "{$exported} Leads zu Quentn exportiert" . ($failed > 0 ? ", {$failed} fehlgeschlagen." : '.')
        );
    }

    // ═══════ HELPERS ═══════

    private function apiKey(): string
    {
        return trim((string) ($_ENV['QUENTN_API_KEY'] ?? getenv('QUENTN_API_KEY') ?: ''));
    }

    private function baseUrl(): string
    {
        $raw = (string) ($_ENV['QUENTN_BASE_URL'] ?? getenv('QUENTN_BASE_URL') ?: '');
        // Entfernt fuehrende/abschliessende Whitespaces sowie trailing Punkt/Slash
        // (schuetzt vor .env-Tippfehlern wie ".../api/v1." oder ".../api/v1/").
        return rtrim(trim($raw), " \t\n\r\0\x0B./");
    }

    /** @return array{0:int,1:string} [httpCode, responseBody] */
    private function call(string $method, string $path, ?array $payload): array
    {
        $url = $this->baseUrl() . $path;
        $ch  = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->apiKey(),
                'Content-Type: application/json',
            ],
        ];
        if ($payload !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($body === false) {
            $err = curl_error($ch);
            curl_close($ch);
            error_log("Quentn curl error: {$err}");
            return [0, $err];
        }
        curl_close($ch);
        return [$code, (string) $body];
    }

    /** @return array{0:string,1:string} [firstName, lastName] */
    private function splitName(object $m): array
    {
        $first = trim((string) ($m->first_name ?? ''));
        $last  = trim((string) ($m->last_name ?? ''));
        if ($first === '' && $last === '' && !empty($m->name)) {
            $parts = preg_split('/\s+/', trim($m->name), 2);
            $first = $parts[0] ?? '';
            $last  = $parts[1] ?? '';
        }
        return [$first, $last];
    }
}
