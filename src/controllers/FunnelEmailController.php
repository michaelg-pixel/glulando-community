<?php
/**
 * glulando.de — Funnel Email Controller v2.0
 * v2.0: Kein Mail-Editor mehr. Nur Autoresponder-Anbindung + KPI.
 * Admin waehlt Tags/Listen/Automations vom externen Provider.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\EncryptionService;
use Glulando\Services\FunnelEmailStatsService;

class FunnelEmailController
{
    private Database $db;
    private EncryptionService $enc;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->enc = EncryptionService::getInstance();
    }

    /** GET /admin/autoresponder/data — Provider-Status + Listen/Tags/Automations */
    public function autoresponderData(array $params = []): void
    {
        $wid = $this->webappId();
        $config = $this->loadArConfig($wid);

        if (!$config || empty($config['provider']) || empty($config['api_key'])) {
            Response::success([
                'connected' => false,
                'provider' => null,
                'lists' => [],
                'tags' => [],
                'automations' => [],
                'message' => 'Kein Autoresponder konfiguriert. Bitte unter Einstellungen einrichten.',
            ]);
            return;
        }

        $provider = $config['provider'];
        $data = ['connected' => true, 'provider' => $provider, 'lists' => [], 'tags' => [], 'automations' => []];

        try {
            $fetched = match ($provider) {
                'klicktipp'      => $this->fetchKlickTippData($config),
                'activecampaign' => $this->fetchActiveCampaignData($config),
                'getresponse'    => $this->fetchGetResponseData($config),
                'mailchimp'      => $this->fetchMailchimpData($config),
                'sendinblue'     => $this->fetchBrevoData($config),
                'mailjet'        => $this->fetchMailjetData($config),
                default          => ['lists' => [], 'tags' => [], 'automations' => []],
            };
            $data = array_merge($data, $fetched);
        } catch (\Throwable $e) {
            $data['error'] = 'Fehler beim Laden: ' . $e->getMessage();
        }

        Response::success($data);
    }

    /** GET /admin/funnels/{id}/email-config — Step-Config + KPIs laden */
    public function getStepConfig(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $stepId = (int)($params['stepId'] ?? 0);
        $wid = $this->webappId();

        $step = $this->db->queryOne(
            "SELECT id, config FROM funnel_steps WHERE id = ? AND funnel_id = ?",
            [$stepId, $funnel->id]
        );

        $cfg = $step ? json_decode($step->config ?? '{}', true) : [];

        // Stats vom Provider holen wenn konfiguriert
        $stats = null;
        $arTag = $cfg['autoresponder_tag'] ?? '';
        if ($arTag) {
            $statsSvc = new FunnelEmailStatsService();
            $stats = $statsSvc->fetchAndUpdate($funnel->id, $wid);
        }

        // Interne Sequenz-Stats aus DB
        $seqStats = $this->db->query(
            "SELECT subject, stats_sent, stats_opened, stats_clicked, delay_hours, status
             FROM funnel_email_sequences WHERE funnel_id = ? AND (step_id = ? OR step_id IS NULL)
             ORDER BY delay_hours",
            [$funnel->id, $stepId]
        );

        Response::success([
            'config' => $cfg,
            'stats' => $stats,
            'sequences' => array_map(fn($s) => [
                'subject' => $s->subject,
                'sent' => (int)($s->stats_sent ?? 0),
                'opened' => (int)($s->stats_opened ?? 0),
                'clicked' => (int)($s->stats_clicked ?? 0),
                'delay_hours' => (int)$s->delay_hours,
            ], $seqStats),
        ]);
    }

    /** PATCH /admin/funnels/{id}/steps/{stepId}/email-config — Config speichern */
    public function saveStepConfig(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $stepId = (int)($params['stepId'] ?? 0);
        $input = $this->json();

        $step = $this->db->queryOne(
            "SELECT id, config FROM funnel_steps WHERE id = ? AND funnel_id = ?",
            [$stepId, $funnel->id]
        );
        if (!$step) { Response::error('Step nicht gefunden.', 404); return; }

        $cfg = json_decode($step->config ?? '{}', true) ?: [];
        $allowed = ['autoresponder_tag','autoresponder_list','autoresponder_automation','trigger_event','doi'];
        foreach ($allowed as $k) {
            if (array_key_exists($k, $input)) $cfg[$k] = $input[$k];
        }

        $this->db->execute(
            "UPDATE funnel_steps SET config = ? WHERE id = ?",
            [json_encode($cfg, JSON_UNESCAPED_UNICODE), $stepId]
        );

        Response::success(null, 'E-Mail-Konfiguration gespeichert.');
    }

    // ── Provider-Daten holen ────────────────────────────

    private function fetchKlickTippData(array $c): array
    {
        $tags = []; $automations = [];
        $r = $this->http('GET', 'https://api.klicktipp.com/tag', [], ['X-Auth-Token: ' . $c['api_key']]);
        $d = json_decode($r['body'] ?? '', true);
        if (is_array($d)) {
            foreach ($d as $id => $name) {
                $tags[] = ['id' => (string)$id, 'name' => $name];
            }
        }
        return ['tags' => $tags, 'automations' => $automations, 'lists' => []];
    }

    private function fetchActiveCampaignData(array $c): array
    {
        $base = rtrim($c['api_url'], '/');
        $h = ['Api-Token: ' . $c['api_key']];
        $lists = []; $tags = []; $automations = [];

        $r = $this->http('GET', "{$base}/api/3/lists?limit=100", [], $h);
        $d = json_decode($r['body'] ?? '', true);
        foreach (($d['lists'] ?? []) as $l) { $lists[] = ['id' => $l['id'], 'name' => $l['name']]; }

        $r = $this->http('GET', "{$base}/api/3/tags?limit=100", [], $h);
        $d = json_decode($r['body'] ?? '', true);
        foreach (($d['tags'] ?? []) as $t) { $tags[] = ['id' => $t['id'], 'name' => $t['tag']]; }

        $r = $this->http('GET', "{$base}/api/3/automations?limit=100", [], $h);
        $d = json_decode($r['body'] ?? '', true);
        foreach (($d['automations'] ?? []) as $a) { $automations[] = ['id' => $a['id'], 'name' => $a['name']]; }

        return compact('lists', 'tags', 'automations');
    }

    private function fetchGetResponseData(array $c): array
    {
        $h = ['X-Auth-Token: api-key ' . $c['api_key']];
        $lists = []; $tags = []; $automations = [];

        $r = $this->http('GET', 'https://api.getresponse.com/v3/campaigns?perPage=100', [], $h);
        $d = json_decode($r['body'] ?? '', true);
        foreach (($d ?? []) as $l) { $lists[] = ['id' => $l['campaignId'] ?? '', 'name' => $l['name'] ?? '']; }

        $r = $this->http('GET', 'https://api.getresponse.com/v3/tags?perPage=100', [], $h);
        $d = json_decode($r['body'] ?? '', true);
        foreach (($d ?? []) as $t) { $tags[] = ['id' => $t['tagId'] ?? '', 'name' => $t['name'] ?? '']; }

        return compact('lists', 'tags', 'automations');
    }

    private function fetchMailchimpData(array $c): array
    {
        $dc = explode('-', $c['api_key']); $datacenter = end($dc);
        $auth = 'Authorization: Basic ' . base64_encode("x:{$c['api_key']}");
        $lists = []; $tags = [];

        $r = $this->http('GET', "https://{$datacenter}.api.mailchimp.com/3.0/lists?count=100", [], [$auth]);
        $d = json_decode($r['body'] ?? '', true);
        foreach (($d['lists'] ?? []) as $l) { $lists[] = ['id' => $l['id'], 'name' => $l['name']]; }

        if (!empty($lists)) {
            $lid = $lists[0]['id'];
            $r = $this->http('GET', "https://{$datacenter}.api.mailchimp.com/3.0/lists/{$lid}/segments?count=100", [], [$auth]);
            $d = json_decode($r['body'] ?? '', true);
            foreach (($d['segments'] ?? []) as $s) { $tags[] = ['id' => $s['id'], 'name' => $s['name']]; }
        }

        return compact('lists', 'tags') + ['automations' => []];
    }

    private function fetchBrevoData(array $c): array
    {
        $h = ['api-key: ' . $c['api_key']];
        $lists = []; $tags = [];

        $r = $this->http('GET', 'https://api.brevo.com/v3/contacts/lists?limit=50', [], $h);
        $d = json_decode($r['body'] ?? '', true);
        foreach (($d['lists'] ?? []) as $l) { $lists[] = ['id' => (string)$l['id'], 'name' => $l['name']]; }

        return compact('lists', 'tags') + ['automations' => []];
    }

    private function fetchMailjetData(array $c): array
    {
        $lists = [];
        $userPwd = $c['api_key'] . ':' . ($c['api_secret'] ?? '');
        $ch = curl_init('https://api.mailjet.com/v3/REST/contactslist?Limit=100');
        curl_setopt_array($ch, [CURLOPT_USERPWD => $userPwd, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $body = curl_exec($ch); curl_close($ch);
        $d = json_decode($body ?: '', true);
        foreach (($d['Data'] ?? []) as $l) { $lists[] = ['id' => (string)$l['ID'], 'name' => $l['Name']]; }

        return compact('lists') + ['tags' => [], 'automations' => []];
    }

    // ── Helpers ─────────────────────────────────────

    private function loadArConfig(int $wid): ?array
    {
        $row = $this->db->queryOne(
            "SELECT email_provider, email_api_key, email_api_url, email_list_id, mailjet_api_secret
             FROM webapp_api_configs WHERE webapp_id = ?", [$wid]
        );
        if (!$row || empty($row->email_provider)) return null;
        return [
            'provider'   => $row->email_provider,
            'api_key'    => $this->enc->decryptSafe($row->email_api_key ?? ''),
            'api_secret' => $this->enc->decryptSafe($row->mailjet_api_secret ?? ''),
            'api_url'    => $row->email_api_url ?? '',
            'list_id'    => $row->email_list_id ?? '',
        ];
    }

    private function loadFunnel(array $params): object
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->webappId();
        $f = $this->db->queryOne("SELECT * FROM funnels WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$f) { Response::error('Funnel nicht gefunden.', 404); exit; }
        return $f;
    }

    private function webappId(): int
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if (!$wid) {
            $u = $GLOBALS['auth_user'] ?? null;
            if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
            $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]);
            if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
            $wid = $w->id;
        }
        return $wid;
    }

    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }

    private function http(string $method, string $url, array $data = [], array $headers = []): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $headers]);
        if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data)); }
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return ['code' => $code, 'body' => $body];
    }
}
