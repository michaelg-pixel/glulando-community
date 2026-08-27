<?php
/**
 * MemberArAiKeyController v1.0 (27.08.2026)
 *
 * Eigener KI-Zugang des Autoresponder-Kunden (Anthropic, OpenAI, Gemini).
 *
 * EIGENER ENDPUNKT, weil /admin/integrations die Adminrolle verlangt und
 * dem Kunden zugleich Bunny, fal.ai und die Agent-Werkzeuge oeffnen
 * wuerde. Hier ist die Auswahl hart auf drei Text-Provider begrenzt.
 *
 * SPEICHERORT: webapp_api_integrations unter autoresponder_accounts.webapp_id
 * — nicht unter der Community, in der der Nutzer gerade unterwegs ist.
 * Damit greift IntegrationKeyHelper Stufe 1 von selbst; an der
 * Aufloesung muss nichts geaendert werden. share_with_tenant = 0.
 *
 * DELETE hat einen POST-Zwilling, wie bei /flows (Proxy-Sicherheit).
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\EncryptionService;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Helpers\IntegrationKeyHelper;

class MemberArAiKeyController
{
    /** Reihenfolge = Anzeigereihenfolge. Anthropic zuerst (Vorgabe der Plattform). */
    private const ALLOWED = ['anthropic', 'openai', 'gemini'];

    private const HINTS = [
        'anthropic' => 'console.anthropic.com → Settings → API Keys',
        'openai'    => 'platform.openai.com → API keys',
        'gemini'    => 'aistudio.google.com → Get API key',
    ];

    /** GET /member/autoresponder/ai-keys */
    public function index(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        Response::success($this->state((int)$acc->webapp_id));
    }

    /**
     * POST /member/autoresponder/ai-keys — Body: { provider, api_key }
     * Speichert und prueft in einem Schritt: ein ungepruefter Schluessel
     * faellt sonst erst beim ersten Textvorschlag auf.
     */
    public function save(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;

        $d    = $this->json();
        $slug = strtolower(trim((string)($d['provider'] ?? '')));
        $key  = trim((string)($d['api_key'] ?? ''));

        if (!in_array($slug, self::ALLOWED, true)) {
            Response::error('Unbekannter Anbieter.', 422);
            return;
        }
        if ($key === '' || strpos($key, "\u{25CF}") !== false) {
            Response::error('Bitte den Schlüssel vollständig einfügen.', 422);
            return;
        }

        $prov = Database::getInstance()->queryOne(
            "SELECT id, base_url, auth_type, auth_header, auth_prefix
               FROM api_providers WHERE slug = ? LIMIT 1", [$slug]);
        if (!$prov) { Response::error('Anbieter nicht verfügbar.', 404); return; }

        try {
            $enc = EncryptionService::getInstance()->encrypt($key);
            $db  = Database::getInstance();
            $row = $db->queryOne("SELECT id FROM webapp_api_integrations
                  WHERE webapp_id = ? AND provider_id = ? LIMIT 1", [$wid, (int)$prov->id]);
            if ($row) {
                $db->execute(
                    "UPDATE webapp_api_integrations
                        SET api_key_enc = ?, active = 1, share_with_tenant = 0,
                            test_status = 'untested', tested_at = NULL
                      WHERE id = ?",
                    [$enc, (int)$row->id]);
            } else {
                $db->insert(
                    "INSERT INTO webapp_api_integrations
                        (webapp_id, provider_id, api_key_enc, api_endpoint,
                         auth_type, auth_header, auth_prefix, active, share_with_tenant)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0)",
                    [
                        $wid, (int)$prov->id, $enc, $prov->base_url,
                        $prov->auth_type ?: 'bearer',
                        $prov->auth_header ?: 'Authorization',
                        $prov->auth_prefix ?: 'Bearer',
                    ]);
            }
            IntegrationKeyHelper::clearCache();
        } catch (\Throwable $e) {
            error_log('[ArAiKey] save: ' . $e->getMessage());
            Response::error('Schlüssel konnte nicht gespeichert werden.', 500);
            return;
        }

        $res = $this->runTest($slug, $key);
        $this->mark($wid, (int)$prov->id, $res['success'] ? 'success' : 'failed');
        Response::success($this->state($wid),
            $res['success'] ? 'Verbindung steht.' : ('Gespeichert, aber: ' . $res['message']));
    }

    /** POST /member/autoresponder/ai-keys/test — Body: { provider } */
    public function test(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;

        $slug = strtolower(trim((string)($this->json()['provider'] ?? '')));
        if (!in_array($slug, self::ALLOWED, true)) {
            Response::error('Unbekannter Anbieter.', 422);
            return;
        }

        $row = Database::getInstance()->queryOne(
            "SELECT wai.id, wai.provider_id, wai.api_key_enc
               FROM webapp_api_integrations wai
               JOIN api_providers ap ON ap.id = wai.provider_id
              WHERE wai.webapp_id = ? AND ap.slug = ? LIMIT 1", [$wid, $slug]);
        if (!$row || empty($row->api_key_enc)) {
            Response::error('Für diesen Anbieter ist kein Schlüssel hinterlegt.', 404);
            return;
        }

        $key = '';
        try { $key = (string)EncryptionService::getInstance()->decryptSafe($row->api_key_enc); }
        catch (\Throwable $e) { $key = ''; }

        if ($key === '') {
            $this->mark($wid, (int)$row->provider_id, 'failed');
            Response::error('Schlüssel konnte nicht gelesen werden. Bitte neu eintragen.', 500);
            return;
        }

        $res = $this->runTest($slug, $key);
        $this->mark($wid, (int)$row->provider_id, $res['success'] ? 'success' : 'failed');

        if (!$res['success']) { Response::error($res['message'], 422); return; }
        Response::success($this->state($wid), 'Verbindung steht.');
    }

    /**
     * DELETE /member/autoresponder/ai-keys/{provider}
     * POST   /member/autoresponder/ai-keys/delete  — Body: { provider }
     */
    public function destroy(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;

        $slug = strtolower(trim((string)($params['provider'] ?? '')));
        if ($slug === '') $slug = strtolower(trim((string)($this->json()['provider'] ?? '')));
        if (!in_array($slug, self::ALLOWED, true)) {
            Response::error('Unbekannter Anbieter.', 422);
            return;
        }

        try {
            Database::getInstance()->execute(
                "DELETE wai FROM webapp_api_integrations wai
                   JOIN api_providers ap ON ap.id = wai.provider_id
                  WHERE wai.webapp_id = ? AND ap.slug = ?", [$wid, $slug]);
            IntegrationKeyHelper::clearCache();
        } catch (\Throwable $e) {
            error_log('[ArAiKey] destroy: ' . $e->getMessage());
            Response::error('Schlüssel konnte nicht entfernt werden.', 500);
            return;
        }

        Response::success($this->state($wid), 'Schlüssel entfernt.');
    }

    // ────────────────────────────────────────────── intern

    private function state(int $wid): array
    {
        $db   = Database::getInstance();
        $list = [];

        foreach (self::ALLOWED as $slug) {
            $row = $db->queryOne(
                "SELECT ap.name, ap.logo_emoji, ap.website_url,
                        wai.api_key_enc, wai.active, wai.test_status, wai.tested_at
                   FROM api_providers ap
              LEFT JOIN webapp_api_integrations wai
                     ON wai.provider_id = ap.id AND wai.webapp_id = ?
                  WHERE ap.slug = ? LIMIT 1", [$wid, $slug]);
            if (!$row) continue;

            $source = 'none';
            try { $source = IntegrationKeyHelper::getKeySource($slug, $wid); }
            catch (\Throwable $e) { $source = 'none'; }

            // source: 'webapp' = eigener Schluessel, alles andere = geliehen.
            $list[] = [
                'slug' => $slug, 'name' => $row->name, 'emoji' => $row->logo_emoji ?: '🔑',
                'website' => $row->website_url, 'hint' => self::HINTS[$slug] ?? '',
                'has_key' => !empty($row->api_key_enc), 'active' => (bool)($row->active ?? 0),
                'test_status' => $row->test_status ?? 'untested',
                'tested_at' => $row->tested_at, 'source' => $source,
            ];
        }

        $own = false;
        foreach ($list as $p) { if ($p['has_key']) { $own = true; break; } }

        return ['providers' => $list, 'has_own_key' => $own];
    }

    private function mark(int $wid, int $providerId, string $status): void
    {
        try {
            Database::getInstance()->execute(
                "UPDATE webapp_api_integrations SET test_status = ?, tested_at = NOW()
                  WHERE webapp_id = ? AND provider_id = ?", [$status, $wid, $providerId]);
        } catch (\Throwable $e) {
            error_log('[ArAiKey] mark: ' . $e->getMessage());
        }
    }

    /** Billigster echter Aufruf je Anbieter — ein Formatcheck wuerde
     *  abgelaufene oder gesperrte Schluessel durchlassen. */
    private function runTest(string $slug, string $key): array
    {
        if ($slug === 'gemini') {
            return $this->curl('https://generativelanguage.googleapis.com/v1beta/models?key='
                . urlencode($key), [], null, 'Google Gemini');
        }
        if ($slug === 'openai') {
            return $this->curl('https://api.openai.com/v1/models',
                ['Authorization: Bearer ' . $key], null, 'OpenAI');
        }
        $body = json_encode(['model' => 'claude-haiku-4-5-20251001', 'max_tokens' => 5,
            'messages' => [['role' => 'user', 'content' => 'hi']]]);
        return $this->curl('https://api.anthropic.com/v1/messages',
            ['Content-Type: application/json', 'x-api-key: ' . $key,
             'anthropic-version: 2023-06-01'], $body, 'Anthropic Claude');
    }

    private function curl(string $url, array $headers, ?string $body, string $label): array
    {
        $headers[] = 'Accept: application/json';
        $headers[] = 'User-Agent: Glulando/1.0 (+https://glulando.de)';

        $ch   = curl_init($url);
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
                 CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20,
                 CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2];
        if ($body !== null) {
            $opts[CURLOPT_POST]       = true;
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opts);

        $res   = curl_exec($ch);
        $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        $err   = curl_error($ch);
        curl_close($ch);

        if ($res === false || $errno !== 0) return ['success' => false, 'message' => $label . ': keine Verbindung (' . $err . ')'];
        if ($code >= 200 && $code < 300) return ['success' => true, 'message' => $label . ' verbunden.'];
        if ($code === 401 || $code === 403) return ['success' => false, 'message' => $label . ': Schlüssel wurde abgelehnt.'];
        if ($code === 429) return ['success' => false, 'message' => $label . ': Kontingent erschöpft oder kein Guthaben.'];

        $d   = json_decode((string)$res, true);
        $msg = is_array($d) ? (string)($d['error']['message'] ?? $d['message'] ?? '') : '';
        return ['success' => false,
                'message' => $label . ': HTTP ' . $code . ($msg !== '' ? ' — ' . mb_substr($msg, 0, 160) : '')];
    }

    private function account(): ?object
    {
        $acc = AutoresponderAccountService::forUser($this->userId());
        if (!$acc) {
            Response::error('Kein Autoresponder-Zugang vorhanden.', 403);
            return null;
        }
        return $acc;
    }

    private function userId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        return (int)$user->sub;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
