<?php
/**
 * glulando.de — Cookie Banner Controller v1.0 (02.07.2026)
 *
 * Tenant-eigener Cookie-Banner. Zwei Modi:
 *   - mode='custom'  -> eigener HTML/Script-Code (z.B. PrivacyBee) wird eingebunden
 *   - mode='builtin' -> Glulando-Standardbanner (Text + Position konfigurierbar)
 *
 * Speicherung: platform_settings, Key 'cookie_banner_{webappId}' (JSON).
 * Kein Schema-Change noetig (key-value, pro Tenant isoliert).
 *
 * Routes:
 *   GET  /api/v1/admin/legal/cookie-banner   (Admin: Config laden)
 *   POST /api/v1/admin/legal/cookie-banner   (Admin: Config speichern)
 *   GET  /api/v1/legal/cookie-banner         (public: aktive Config fuer Frontend)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CookieBannerController
{
    private Database $db;

    private const VALID_MODES = ['off', 'custom', 'builtin'];
    private const VALID_POSITIONS = ['bottom', 'bottom-left', 'bottom-right', 'popup'];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function key(int $webappId): string
    {
        return 'cookie_banner_' . $webappId;
    }

    private function defaults(): array
    {
        return [
            'mode'        => 'off',
            'position'    => 'bottom',
            'text'        => "Wir verwenden Cookies, um dir das beste Erlebnis zu bieten. "
                           . "Weitere Infos in der Datenschutzerkl\u{00e4}rung.",
            'accept_text' => 'Akzeptieren',
            'custom_html' => '',
        ];
    }

    private function load(int $webappId): array
    {
        $row = $this->db->queryOne(
            "SELECT `value` FROM platform_settings WHERE `key` = ?",
            [$this->key($webappId)]
        );
        if (!$row || empty($row->value)) return $this->defaults();
        $cfg = json_decode($row->value, true);
        if (!is_array($cfg)) return $this->defaults();
        return array_merge($this->defaults(), $cfg);
    }

    /** GET /api/v1/admin/legal/cookie-banner */
    public function get(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($webappId <= 0) { Response::error('Kein Tenant-Kontext.', 400); return; }
        Response::success(['config' => $this->load($webappId)]);
    }

    /** POST /api/v1/admin/legal/cookie-banner */
    public function save(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($webappId <= 0) { Response::error('Kein Tenant-Kontext.', 400); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];

        $mode = in_array($data['mode'] ?? '', self::VALID_MODES, true) ? $data['mode'] : 'off';
        $position = in_array($data['position'] ?? '', self::VALID_POSITIONS, true) ? $data['position'] : 'bottom';

        // Eigener Code: Laenge begrenzen (Abuse-Schutz), roh speichern (Admin-Verantwortung).
        $customHtml = (string)($data['custom_html'] ?? '');
        if (mb_strlen($customHtml) > 20000) $customHtml = mb_substr($customHtml, 0, 20000);

        $cfg = [
            'mode'        => $mode,
            'position'    => $position,
            'text'        => mb_substr(trim((string)($data['text'] ?? '')), 0, 1000),
            'accept_text' => mb_substr(trim((string)($data['accept_text'] ?? 'Akzeptieren')), 0, 60) ?: 'Akzeptieren',
            'custom_html' => $customHtml,
        ];

        $json = json_encode($cfg, JSON_UNESCAPED_UNICODE);
        $this->db->execute(
            "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            [$this->key($webappId), $json]
        );

        Response::success(['config' => $cfg], 'Cookie-Banner gespeichert.');
    }

    /**
     * GET /api/v1/legal/cookie-banner (public)
     * Liefert die aktive Config fuer das Community-Frontend. Bei mode='off'
     * wird nur {mode:'off'} zurueckgegeben (Frontend rendert dann nichts).
     */
    public function publicConfig(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($webappId <= 0) { Response::success(['config' => ['mode' => 'off']]); return; }
        $cfg = $this->load($webappId);
        if (($cfg['mode'] ?? 'off') === 'off') {
            Response::success(['config' => ['mode' => 'off']]);
            return;
        }
        Response::success(['config' => $cfg]);
    }
}
