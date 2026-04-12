<?php
/**
 * glulando.de — PushFunnelController v1.0
 * KI-generierte Push-Serien im Frank Kern Stil
 *
 * POST   /api/v1/admin/push/funnel/generate  — KI generiert Sequenz
 * GET    /api/v1/admin/push/funnel/series     — Gespeicherte Serien laden
 * POST   /api/v1/admin/push/funnel/series     — Serie speichern
 * DELETE /api/v1/admin/push/funnel/series/{id} — Serie löschen
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class PushFunnelController
{
    private Database $db;
    private const KEY_PREFIX = 'push_series_';

    private const TYPE_LABELS = [
        'product_launch' => '7-teilige Product Launch Sequenz (Pre-Launch bis Close)',
        'webinar'        => '5-teilige Webinar-Promo Sequenz (Registrierung bis Follow-Up)',
        'challenge'      => '5-teilige Challenge Sequenz (täglich ein Hook)',
        'flash_sale'     => '4-teilige Flash Sale Sequenz (24h Countdown)',
        'nurture'        => '7-teilige Evergreen Nurture Sequenz (Story-basiert)',
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /api/v1/admin/push/funnel/generate */
    public function generate(array $params = []): void
    {
        $wid   = $this->wid();
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
        $type    = $input['type']    ?? 'product_launch';
        $product = trim($input['product'] ?? '');
        $benefit = trim($input['benefit'] ?? '');
        $ctaUrl  = trim($input['cta_url']  ?? '');

        if (empty($product)) { Response::error('Produkt/Thema fehlt.', 422); return; }

        $typeLabel = self::TYPE_LABELS[$type] ?? self::TYPE_LABELS['product_launch'];

        $prompt = "Erstelle eine {$typeLabel} fuer Push-Notifications.

Produkt/Thema: {$product}
Hauptbenefit: {$benefit}
CTA-URL: {$ctaUrl}

Stil-Vorgaben (Frank Kern):
- Story-first: Starte mit Hook oder persoenlicher Geschichte
- Titel max 50 Zeichen — packend, Curiosity Gap
- Body max 100 Zeichen — persoenlich, direkt (\"Hey,\" / \"Stell dir vor...\")
- Jede Message hat genau einen CTA (\"Jetzt ansehen\", \"Platz sichern\" etc.)
- Letzten 2 Messages: Scarcity + FOMO
- Auf Deutsch, duzen

Antworte NUR mit einem JSON-Array, kein Markdown, kein Text davor/danach:
[{\"day\":0,\"hour\":10,\"title\":\"...\",\"body\":\"...\",\"cta_label\":\"...\"},...]";

        try {
            $ai     = new AiService();
            $model  = $ai->resolveModel($wid, 'coaching');
            $result = $ai->chat(
                'Du bist ein Elite Online-Marketer. Antworte ausschliesslich mit einem JSON-Array.',
                [['role' => 'user', 'content' => $prompt]],
                $model, $wid, 0.92, 1500
            );
            $raw      = trim($result['content'] ?? '');
            $raw      = preg_replace('/^```json\s*/m', '', $raw);
            $raw      = preg_replace('/```\s*$/m', '', $raw);
            $messages = json_decode(trim($raw), true);
            if (!is_array($messages) || empty($messages)) throw new \Exception('KI-Antwort konnte nicht geparst werden.');
        } catch (\Throwable $e) {
            Response::error('KI nicht verfuegbar: ' . $e->getMessage(), 503);
            return;
        }

        Response::success(['messages' => $messages, 'type' => $type]);
    }

    /** GET /api/v1/admin/push/funnel/series */
    public function listSeries(array $params = []): void
    {
        Response::success(['series' => $this->load()]);
    }

    /** POST /api/v1/admin/push/funnel/series */
    public function saveSeries(array $params = []): void
    {
        $input  = json_decode(file_get_contents('php://input'), true) ?? [];
        $series = $this->load();
        $series[] = [
            'id'         => uniqid('pf_'),
            'name'       => trim($input['name'] ?? 'Push-Funnel'),
            'type'       => $input['type']     ?? 'product_launch',
            'cta_url'    => trim($input['cta_url'] ?? ''),
            'messages'   => $input['messages'] ?? [],
            'status'     => 'draft',
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $this->store($series);
        Response::success(['series' => $series], 'Funnel gespeichert!');
    }

    /** DELETE /api/v1/admin/push/funnel/series/{id} */
    public function deleteSeries(array $params = []): void
    {
        $id     = $params['id'] ?? '';
        $series = array_values(array_filter($this->load(), fn($s) => $s['id'] !== $id));
        $this->store($series);
        Response::success(['series' => $series]);
    }

    private function load(): array
    {
        $row = $this->db->queryOne(
            "SELECT `value` FROM platform_settings WHERE `key`=?",
            [self::KEY_PREFIX . $this->wid()]
        );
        return ($row && $row->value) ? (json_decode($row->value, true) ?: []) : [];
    }

    private function store(array $series): void
    {
        $key  = self::KEY_PREFIX . $this->wid();
        $json = json_encode($series, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->db->execute(
            "INSERT INTO platform_settings (`key`,`value`) VALUES(?,?)
             ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)",
            [$key, $json]
        );
    }

    private function wid(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid) return $wid;
        $r = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id
             WHERE u.id=? AND w.status='active' LIMIT 1",
            [(int)$u->sub]
        );
        if (!$r) { Response::error('WebApp nicht gefunden', 404); exit; }
        return (int)$r->id;
    }
}
