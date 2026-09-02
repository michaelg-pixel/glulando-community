<?php
/**
 * glulando — ESP Bridge Controller v1.3
 * 13.07.2026 / 16.07.2026 / 02.09.2026
 *
 * Verbindet eingehende Lead-Events (DMChamp o.a.) mit dem
 * Autoresponder des Tenants (Mailjet, Brevo, Quentn, GetResponse, Webhook).
 *
 *  Admin (Auth):
 *    GET    /api/v1/admin/esp         — Config lesen (Keys nie im Klartext)
 *    POST   /api/v1/admin/esp         — Config speichern
 *    POST   /api/v1/admin/esp/test    — Live-Verbindungstest
 *    GET    /api/v1/admin/esp/lists   — Listen + Tags vom ESP (Dropdowns)
 *    DELETE /api/v1/admin/esp         — Verbindung loeschen
 *
 *  Public:
 *    POST   /api/esp/in/{token}       — Inbound-Webhook
 *
 *  Cron (jede Minute):
 *    - HTTP:  curl "https://glulando.de/api/esp/worker?secret=$CRON_SECRET"
 *    - CLI:   runEspBridgeQueue() (src/cron/esp-worker-runner.php) ruft
 *             processQueue() direkt auf — bevorzugt im Unified Cron-Runner.
 *
 * v1.3 02.09.2026: FIX — extractContact() reichte DATENFELDER NICHT DURCH.
 *       EspWebinarSync v1.1 legt seit heute contact.fields in den Payload
 *       (Raum-Link, Titel, Datum, Uhrzeit als fieldNNNNN), und
 *       KlickTippAdapter v1.1 wertet genau dieses Element aus. Dazwischen
 *       baute extractContact() aber ein neues Array aus E-Mail, Namen und
 *       Telefon — die Felder fielen still weg. Die Kette waere vollstaendig
 *       gewesen und haette trotzdem unpersonalisierte Mails ausgeliefert,
 *       ohne dass irgendwo ein Fehler aufgetaucht waere.
 *       Neu: 'fields' wird uebernommen, wenn es ein Array ist. Gefiltert
 *       wird bewusst NICHT hier — die erlaubten Feldnamen kennt der jeweilige
 *       Adapter, und KlickTippAdapter::fieldsOf() prueft bereits streng.
 *       + tag_map-Schluessel 'webinar_done' (EspWsfDoneSync) laeuft ohne
 *       Codeaenderung mit, weil der Tag generisch ueber event_name aufgeloest
 *       wird. Nur der Vollstaendigkeit halber hier vermerkt.
 * v1.2 16.07.2026: worker() -> processQueue() extrahiert, damit der CLI-Cron
 *       dieselbe Logik ohne Secret/HTTP nutzen kann (kein Verhaltens-Change
 *       am HTTP-Endpoint). + Mailjet als Provider (siehe EspAdapter v1.1).
 * v1.1: FIX — execute() statt query() fuer INSERT/UPDATE/DELETE.
 *       Database::query() ist SELECT-only (gibt Array zurueck).
 *
 * Multi-Tenant: webapp_id aus $GLOBALS['webapp_id'] (TenantMiddleware).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\EncryptionService;
use Glulando\Services\EspAdapterFactory;

class EspBridgeController
{
    private const MAX_ATTEMPTS = 5;

    private function db(): Database { return Database::getInstance(); }

    private function webappId(): int { return (int)($GLOBALS['webapp_id'] ?? 0); }

    private function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    private function input(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $d = json_decode($raw, true);
        return is_array($d) ? $d : [];
    }

    private function enc(string $plain): ?string
    {
        if ($plain === '') return null;
        return EncryptionService::getInstance()->encrypt($plain);
    }

    private function conn(int $webappId): ?object
    {
        return $this->db()->queryOne(
            "SELECT * FROM esp_connections WHERE webapp_id = ? LIMIT 1",
            [$webappId]
        );
    }

    private function inboundUrl(string $token): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        return 'https://' . $host . '/api/esp/in/' . $token;
    }

    // ─────────────────────────── Admin ───────────────────────────

    public function get(): void
    {
        $wid = $this->webappId();
        if ($wid <= 0) { $this->json(['error' => 'Kein Tenant-Kontext'], 400); return; }

        $c = $this->conn($wid);
        if (!$c) {
            $this->json([
                'configured' => false,
                'providers'  => EspAdapterFactory::PROVIDERS,
            ]);
            return;
        }

        $this->json([
            'configured'   => true,
            'providers'    => EspAdapterFactory::PROVIDERS,
            'provider'     => $c->provider,
            'has_key'      => !empty($c->api_key_enc),
            'has_api_url'  => !empty($c->api_secret_enc),
            'list_id'      => $c->list_id,
            'tag_map'      => $c->tag_map ? (json_decode((string)$c->tag_map, true) ?: []) : [],
            'field_map'    => $c->field_map ? (json_decode((string)$c->field_map, true) ?: []) : [],
            'fallback_url' => $c->fallback_url,
            'status'       => $c->status,
            'last_error'   => $c->last_error,
            'last_sync_at' => $c->last_sync_at,
            'inbound_url'  => $this->inboundUrl((string)$c->webhook_token),
        ]);
    }

    public function save(): void
    {
        $wid = $this->webappId();
        if ($wid <= 0) { $this->json(['error' => 'Kein Tenant-Kontext'], 400); return; }

        $in       = $this->input();
        $provider = (string)($in['provider'] ?? '');
        if (!isset(EspAdapterFactory::PROVIDERS[$provider])) {
            $this->json(['error' => 'Unbekannter Anbieter.'], 422);
            return;
        }

        $apiKey   = trim((string)($in['api_key'] ?? ''));
        $apiUrl   = trim((string)($in['api_url'] ?? ''));
        $fallback = trim((string)($in['fallback_url'] ?? ''));
        $listId   = trim((string)($in['list_id'] ?? ''));
        $tagMap   = is_array($in['tag_map'] ?? null) ? $in['tag_map'] : [];
        $fieldMap = is_array($in['field_map'] ?? null) ? $in['field_map'] : null;

        if ($provider === 'webhook') {
            if (!preg_match('#^https://#i', $fallback)
                || filter_var($fallback, FILTER_VALIDATE_URL) === false) {
                $this->json(['error' => 'Bitte eine gueltige https-URL angeben.'], 422);
                return;
            }
        }
        if ($provider === 'quentn' && $apiUrl !== '' && !preg_match('#^https://#i', $apiUrl)) {
            $this->json(['error' => 'Quentn API-URL muss mit https:// beginnen.'], 422);
            return;
        }

        $db  = $this->db();
        $cur = $this->conn($wid);

        // Leeres Feld = bestehenden Wert behalten (UI zeigt Keys nie im Klartext).
        $keyEnc = $apiKey !== '' ? $this->enc($apiKey) : ($cur->api_key_enc ?? null);
        $secEnc = $apiUrl !== '' ? $this->enc($apiUrl) : ($cur->api_secret_enc ?? null);

        // Anbieterwechsel -> alte Credentials verwerfen.
        if ($cur && $cur->provider !== $provider) {
            $keyEnc = $apiKey !== '' ? $this->enc($apiKey) : null;
            $secEnc = $apiUrl !== '' ? $this->enc($apiUrl) : null;
        }

        $tagJson = $tagMap ? json_encode($tagMap, JSON_UNESCAPED_UNICODE) : null;

        // field_map nur anfassen, wenn das UI es mitschickt. Ein Speichern aus
        // einer aelteren Maske darf ein bestehendes Mapping nicht loeschen.
        if ($fieldMap === null) {
            $fieldJson = $cur->field_map ?? null;
        } else {
            $fieldJson = $fieldMap ? json_encode($fieldMap, JSON_UNESCAPED_UNICODE) : null;
        }

        if ($cur) {
            $db->execute(
                "UPDATE esp_connections
                 SET provider = ?, api_key_enc = ?, api_secret_enc = ?, list_id = ?,
                     tag_map = ?, field_map = ?, fallback_url = ?, status = 'active', last_error = NULL
                 WHERE id = ?",
                [$provider, $keyEnc, $secEnc, $listId ?: null,
                 $tagJson, $fieldJson, $fallback ?: null, (int)$cur->id]
            );
            $token = (string)$cur->webhook_token;
        } else {
            $token = bin2hex(random_bytes(16));
            $db->insert(
                "INSERT INTO esp_connections
                   (webapp_id, provider, api_key_enc, api_secret_enc, webhook_token,
                    list_id, tag_map, field_map, fallback_url, status)
                 VALUES (?,?,?,?,?,?,?,?,?,'active')",
                [$wid, $provider, $keyEnc, $secEnc, $token,
                 $listId ?: null, $tagJson, $fieldJson, $fallback ?: null]
            );
        }

        $this->json(['ok' => true, 'inbound_url' => $this->inboundUrl($token)]);
    }

    public function test(): void
    {
        $wid = $this->webappId();
        $c   = $wid > 0 ? $this->conn($wid) : null;
        if (!$c) { $this->json(['ok' => false, 'message' => 'Bitte zuerst speichern.'], 404); return; }

        $adapter = EspAdapterFactory::make($c);
        if (!$adapter) {
            $this->json(['ok' => false, 'message' => 'Zugangsdaten unvollstaendig.'], 422);
            return;
        }

        try {
            $res = $adapter->testConnection();
        } catch (\Throwable $e) {
            $res = ['ok' => false, 'message' => $e->getMessage()];
        }

        $this->db()->execute(
            "UPDATE esp_connections SET status = ?, last_error = ? WHERE id = ?",
            [
                !empty($res['ok']) ? 'active' : 'error',
                !empty($res['ok']) ? null : mb_substr((string)($res['message'] ?? ''), 0, 500),
                (int)$c->id,
            ]
        );
        $this->json($res);
    }

    /**
     * v1.3: liefert zusaetzlich die Datenfelder, sofern der Adapter sie kennt.
     * Ohne sie liesse sich field_map im UI nicht zuordnen — die fieldNNNNN-IDs
     * vergibt KlickTipp und sie sind nirgends sonst ablesbar.
     */
    public function lists(): void
    {
        $wid = $this->webappId();
        $c   = $wid > 0 ? $this->conn($wid) : null;
        $adapter = $c ? EspAdapterFactory::make($c) : null;
        if (!$adapter) { $this->json(['lists' => [], 'tags' => [], 'fields' => []]); return; }

        try {
            $fields = method_exists($adapter, 'getFields') ? $adapter->getFields() : [];
            $this->json([
                'lists'  => $adapter->getLists(),
                'tags'   => $adapter->getTags(),
                'fields' => $fields,
            ]);
        } catch (\Throwable $e) {
            $this->json(['lists' => [], 'tags' => [], 'fields' => [], 'error' => $e->getMessage()]);
        }
    }

    public function delete(): void
    {
        $wid = $this->webappId();
        if ($wid <= 0) { $this->json(['error' => 'Kein Tenant-Kontext'], 400); return; }
        $this->db()->execute("DELETE FROM esp_connections WHERE webapp_id = ?", [$wid]);
        $this->json(['ok' => true]);
    }

    // ─────────────────────── Inbound (public) ───────────────────────

    /**
     * Immer sofort 200 — sonst deaktiviert die Gegenseite den Endpoint.
     * Payload landet nur in der Queue, Verarbeitung im Worker.
     */
    public function inbound(array $params): void
    {
        $raw = file_get_contents('php://input') ?: '';

        http_response_code(200);
        header('Content-Type: application/json');
        echo '{"ok":true}';
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();

        try {
            $token = (string)($params['token'] ?? '');
            if ($token === '' || strlen($raw) > 65535) return;

            $c = $this->db()->queryOne(
                "SELECT id, webapp_id, status FROM esp_connections WHERE webhook_token = ? LIMIT 1",
                [$token]
            );
            if (!$c || $c->status === 'paused') return;

            $data = json_decode($raw, true);
            if (!is_array($data)) return;

            $this->db()->insert(
                "INSERT INTO esp_queue (connection_id, webapp_id, event_name, email, payload)
                 VALUES (?,?,?,?,?)",
                [
                    (int)$c->id,
                    (int)$c->webapp_id,
                    $this->extractEvent($data),
                    $this->extractEmail($data),
                    json_encode($data, JSON_UNESCAPED_UNICODE),
                ]
            );
        } catch (\Throwable $e) {
            error_log('EspBridge inbound: ' . $e->getMessage());
        }
    }

    /** Tolerant gegenueber verschiedenen Payload-Formen. */
    private function extractEmail(array $d): ?string
    {
        $cands = [
            $d['email'] ?? null,
            $d['contact']['email'] ?? null,
            $d['data']['email'] ?? null,
            $d['data']['contact']['email'] ?? null,
        ];
        foreach ($cands as $e) {
            if (is_string($e) && filter_var($e, FILTER_VALIDATE_EMAIL)) {
                return mb_substr($e, 0, 190);
            }
        }
        return null;
    }

    private function extractEvent(array $d): ?string
    {
        foreach (['event', 'event_name', 'type'] as $k) {
            if (!empty($d[$k]) && is_string($d[$k])) return mb_substr($d[$k], 0, 64);
        }
        return null;
    }

    private function extractContact(array $d): array
    {
        $c = $d['contact'] ?? $d['data']['contact'] ?? $d['data'] ?? $d;
        if (!is_array($c)) $c = [];

        $first = $c['first_name'] ?? $c['firstname'] ?? $c['firstName'] ?? '';
        $last  = $c['last_name']  ?? $c['lastname']  ?? $c['lastName']  ?? '';

        if ($first === '' && !empty($c['name']) && is_string($c['name'])) {
            $parts = preg_split('/\s+/', trim($c['name']), 2);
            $first = $parts[0] ?? '';
            $last  = $parts[1] ?? $last;
        }

        $out = [
            'email'      => (string)($this->extractEmail($d) ?? ''),
            'first_name' => is_string($first) ? mb_substr($first, 0, 80) : '',
            'last_name'  => is_string($last)  ? mb_substr($last, 0, 80)  : '',
            'phone'      => (isset($c['phone']) && is_string($c['phone'])) ? $c['phone'] : '',
            'raw'        => $d,
        ];

        // v1.3: Datenfelder durchreichen. Ohne diese Zeilen verwirft die Bruecke
        // still, was EspWebinarSync v1.1 mitgibt — die Mail waere leer, obwohl
        // Sync und Adapter beide korrekt arbeiten. Keine Filterung hier: welche
        // Feldnamen erlaubt sind, weiss nur der jeweilige Adapter.
        $fields = $c['fields'] ?? $d['fields'] ?? null;
        if (is_array($fields) && $fields !== []) {
            $out['fields'] = $fields;
        }

        return $out;
    }

    // ─────────────────────────── Worker ───────────────────────────

    /**
     * HTTP-Worker (Cron per curl). Secret-Check, dann processQueue().
     * curl "https://glulando.de/api/esp/worker?secret=$CRON_SECRET"
     */
    public function worker(): void
    {
        $secret = (string)(getenv('CRON_SECRET') ?: '');
        $given  = (string)($_GET['secret'] ?? '');
        if ($secret === '' || !hash_equals($secret, $given)) {
            $this->json(['error' => 'forbidden'], 403);
            return;
        }
        $this->json($this->processQueue());
    }

    /**
     * Reine Queue-Verarbeitung — von worker() (HTTP) und vom CLI-Cron
     * (runEspBridgeQueue) gemeinsam genutzt. Batch + exponentieller Backoff.
     *
     * @return array{processed:int,done:int,failed:int,skipped:int}
     */
    public function processQueue(int $limit = 200): array
    {
        $db   = $this->db();
        $jobs = $db->query(
            "SELECT q.*, c.provider, c.api_key_enc, c.api_secret_enc,
                    c.list_id, c.tag_map, c.fallback_url, c.status AS conn_status
             FROM esp_queue q
             JOIN esp_connections c ON c.id = q.connection_id
             WHERE q.status = 'pending' AND q.next_try_at <= NOW()
             ORDER BY q.id ASC
             LIMIT " . (int)$limit
        );

        $done = 0; $failed = 0; $skipped = 0;

        foreach ($jobs as $job) {
            if (($job->conn_status ?? '') === 'paused') { $skipped++; continue; }

            $payload = json_decode((string)$job->payload, true) ?: [];
            $contact = $this->extractContact($payload);

            if ($contact['email'] === '' && $job->provider !== 'webhook') {
                $db->execute(
                    "UPDATE esp_queue SET status='failed', last_error='Keine E-Mail im Payload' WHERE id=?",
                    [(int)$job->id]
                );
                $failed++;
                continue;
            }

            $adapter = EspAdapterFactory::make($job);
            if (!$adapter) {
                $this->retry($job, 'Zugangsdaten unvollstaendig.');
                $failed++;
                continue;
            }

            $tagMap = $job->tag_map ? (json_decode((string)$job->tag_map, true) ?: []) : [];
            $tagId  = $job->event_name ? ($tagMap[$job->event_name] ?? null) : null;
            $tagId  = ($tagId !== null && $tagId !== '') ? (string)$tagId : null;

            try {
                $res = $adapter->upsertContact($contact, $job->list_id, $tagId);
            } catch (\Throwable $e) {
                $res = ['ok' => false, 'message' => $e->getMessage()];
            }

            if (!empty($res['ok'])) {
                $db->execute("UPDATE esp_queue SET status='done', last_error=NULL WHERE id=?", [(int)$job->id]);
                $db->execute(
                    "UPDATE esp_connections SET last_sync_at=NOW(), status='active', last_error=NULL WHERE id=?",
                    [(int)$job->connection_id]
                );
                $done++;
            } else {
                $this->retry($job, (string)($res['message'] ?? 'Fehler'));
                $failed++;
            }
        }

        return [
            'processed' => count($jobs),
            'done'      => $done,
            'failed'    => $failed,
            'skipped'   => $skipped,
        ];
    }

    /** Backoff: 1, 4, 9, 16 Minuten — danach failed. */
    private function retry(object $job, string $err): void
    {
        $attempts = (int)$job->attempts + 1;
        $db  = $this->db();
        $msg = mb_substr($err, 0, 500);

        if ($attempts >= self::MAX_ATTEMPTS) {
            $db->execute(
                "UPDATE esp_queue SET status='failed', attempts=?, last_error=? WHERE id=?",
                [$attempts, $msg, (int)$job->id]
            );
            $db->execute(
                "UPDATE esp_connections SET status='error', last_error=? WHERE id=?",
                [$msg, (int)$job->connection_id]
            );
            return;
        }

        $delay = $attempts * $attempts; // Minuten
        $db->execute(
            "UPDATE esp_queue
             SET attempts=?, last_error=?, next_try_at = DATE_ADD(NOW(), INTERVAL ? MINUTE)
             WHERE id=?",
            [$attempts, $msg, $delay, (int)$job->id]
        );
    }
}
