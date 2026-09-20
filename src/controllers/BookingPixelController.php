<?php
/**
 * glulando.de — BookingPixelController v1.0
 * Meta-Pixel (Facebook) fuer das Buchungstool. Einstellungen liegen in
 * webapp_settings (Key-Value, UNIQUE webapp_id+setting_key).
 *
 * Admin (Auth):  GET|POST /api/v1/admin/booking/pixel
 * Public:        statisch via forWebapp() in routes-booking.php
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BookingPixelController
{
    /** Von Meta unterstuetzte Standard-Events fuer Terminbuchungen */
    public const EVENTS = ['Schedule', 'Lead', 'Contact', 'CompleteRegistration', 'SubmitApplication'];

    private const K_ID  = 'booking_meta_pixel_id';
    private const K_EV  = 'booking_meta_pixel_event';
    private const K_VAL = 'booking_meta_pixel_value';
    private const K_CUR = 'booking_meta_pixel_currency';

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    private function ctxWid(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $role = (string)($u->role ?? '');
        if (!$u || !in_array($role, ['admin', 'superadmin'], true)) {
            Response::error('Nicht autorisiert.', 403);
            return 0;
        }
        $wid = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Kein WebApp-Kontext.', 400); return 0; }
        return $wid;
    }

    /** Liest die Pixel-Konfiguration einer WebApp (auch fuer die oeffentliche Seite). */
    public static function forWebapp(int $wid): array
    {
        $out = ['id' => '', 'event' => 'Schedule', 'value' => 0.0, 'currency' => 'EUR'];
        if ($wid <= 0) return $out;
        try {
            $rows = Database::getInstance()->query(
                "SELECT setting_key, setting_value FROM webapp_settings
                 WHERE webapp_id = ? AND setting_key IN (?,?,?,?)",
                [$wid, self::K_ID, self::K_EV, self::K_VAL, self::K_CUR]
            ) ?: [];
            foreach ($rows as $r) {
                $v = (string)$r->setting_value;
                if ($r->setting_key === self::K_ID)  $out['id'] = $v;
                if ($r->setting_key === self::K_EV)  $out['event'] = $v;
                if ($r->setting_key === self::K_VAL) $out['value'] = round((float)$v, 2);
                if ($r->setting_key === self::K_CUR) $out['currency'] = $v;
            }
        } catch (\Throwable $e) {
            error_log('[BookingPixel] ' . $e->getMessage());
        }
        if (!preg_match('/^\d{10,20}$/', $out['id'])) $out['id'] = '';
        if (!in_array($out['event'], self::EVENTS, true)) $out['event'] = 'Schedule';
        if (!in_array($out['currency'], ['EUR', 'CHF', 'USD'], true)) $out['currency'] = 'EUR';
        if ($out['value'] < 0) $out['value'] = 0.0;
        return $out;
    }

    private function put(int $wid, string $key, string $val): void
    {
        $this->db->execute(
            "INSERT INTO webapp_settings (webapp_id, setting_key, setting_value)
             VALUES (?,?,?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
            [$wid, $key, $val]
        );
    }

    /** GET /api/v1/admin/booking/pixel */
    public function get(array $params = []): void
    {
        $wid = $this->ctxWid();
        if (!$wid) return;
        Response::success(['pixel' => self::forWebapp($wid), 'events' => self::EVENTS]);
    }

    /** POST /api/v1/admin/booking/pixel */
    public function save(array $params = []): void
    {
        $wid = $this->ctxWid();
        if (!$wid) return;

        $b = json_decode(file_get_contents('php://input'), true);
        if (!is_array($b)) $b = [];

        $id = preg_replace('/\D/', '', (string)($b['id'] ?? ''));
        if ($id !== '' && !preg_match('/^\d{10,20}$/', $id)) {
            Response::error('Pixel-ID muss 10-20 Ziffern haben.', 422);
            return;
        }
        $ev  = in_array($b['event'] ?? '', self::EVENTS, true) ? $b['event'] : 'Schedule';
        $val = max(0.0, min(999999.0, round((float)($b['value'] ?? 0), 2)));
        $cur = in_array($b['currency'] ?? '', ['EUR', 'CHF', 'USD'], true) ? $b['currency'] : 'EUR';

        $this->put($wid, self::K_ID, $id);
        $this->put($wid, self::K_EV, $ev);
        $this->put($wid, self::K_VAL, (string)$val);
        $this->put($wid, self::K_CUR, $cur);

        Response::success(['pixel' => self::forWebapp($wid)]);
    }
}
