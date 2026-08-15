<?php
/**
 * glulando — ReferralGiftController v1.0
 *
 * Admin-Verwaltung des Willkommensgeschenk-Pools (Double-Sided Incentive).
 * Bewusst eigener Controller statt Erweiterung von ReferralController
 * (additive Datei, kein Risiko fuer bestehende Referral-Endpunkte).
 *
 * Endpunkte (alle unter /api/v1/admin, Auth + Role admin via Loader):
 *   GET   /referral/gift-options  — waehlbare Kurse/PDFs dieses Tenants
 *   GET   /referral/gift-config   — aktueller Pool + Standard-Geschenk
 *   PATCH /referral/gift-config   — Pool speichern (mit Whitelist-Pruefung)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ReferralGiftService;

class ReferralGiftController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /api/v1/admin/referral/gift-options */
    public function adminOptions(array $params = []): void
    {
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $options = ReferralGiftService::availableOptions($wid);
        Response::success([
            'options'  => $options,
            'max_pool' => ReferralGiftService::MAX_POOL,
            'hint'     => empty($options)
                ? 'Noch keine veroeffentlichten Kurse oder PDF-Resources vorhanden.'
                : null,
        ]);
    }

    /** GET /api/v1/admin/referral/gift-config */
    public function adminGet(array $params = []): void
    {
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $s = $this->db->queryOne(
            "SELECT welcome_gift_enabled, welcome_gift_pool, welcome_gift_default
             FROM referral_settings WHERE webapp_id = ?",
            [$wid]
        );

        $refs = [];
        if ($s) {
            $decoded = json_decode($s->welcome_gift_pool ?? '[]', true);
            if (is_array($decoded)) $refs = $decoded;
        }

        // Aufloesen — geloeschte/depublizierte Eintraege werden nicht angezeigt
        $items = [];
        foreach ($refs as $ref) {
            if (!is_string($ref)) continue;
            $g = ReferralGiftService::resolve($wid, $ref);
            if ($g) {
                $g['label'] = ReferralGiftService::label($g);
                $items[]    = $g;
            }
        }

        $default = ($s && is_string($s->welcome_gift_default ?? null)) ? $s->welcome_gift_default : null;
        if ($default !== null && !$this->hasRef($items, $default)) $default = null;
        if ($default === null && !empty($items)) $default = $items[0]['ref'];

        Response::success([
            'enabled'  => $s ? (bool) $s->welcome_gift_enabled : false,
            'pool'     => $items,
            'default'  => $default,
            'max_pool' => ReferralGiftService::MAX_POOL,
        ]);
    }

    /**
     * PATCH /api/v1/admin/referral/gift-config
     * Body: { enabled: bool, pool: ["course_12","pdf_3"], default: "course_12" }
     */
    public function adminSave(array $params = []): void
    {
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $data    = json_decode(file_get_contents('php://input'), true) ?: [];
        $enabled = isset($data['enabled']) ? (int) (bool) $data['enabled'] : 0;

        $raw = $data['pool'] ?? [];
        if (!is_array($raw)) $raw = [];

        // Whitelist: nur Refs, die wirklich zu DIESER webapp gehoeren
        $valid   = [];
        $skipped = [];
        foreach ($raw as $ref) {
            if (!is_string($ref) || $ref === '') continue;
            if (in_array($ref, $valid, true)) continue;
            if (count($valid) >= ReferralGiftService::MAX_POOL) { $skipped[] = $ref; continue; }
            if (ReferralGiftService::resolve($wid, $ref)) $valid[] = $ref;
            else $skipped[] = $ref;
        }

        $default = (isset($data['default']) && is_string($data['default'])) ? $data['default'] : null;
        if ($default !== null && !in_array($default, $valid, true)) $default = null;
        if ($default === null && !empty($valid)) $default = $valid[0];

        if ($enabled === 1 && empty($valid)) {
            Response::error('Bitte mindestens ein Geschenk auswaehlen, bevor du die Funktion aktivierst.', 422);
            return;
        }

        $poolJson = json_encode(array_values($valid), JSON_UNESCAPED_UNICODE);
        if ($poolJson === false) $poolJson = '[]';

        $exists = $this->db->queryOne("SELECT webapp_id FROM referral_settings WHERE webapp_id = ?", [$wid]);
        if ($exists) {
            $this->db->execute(
                "UPDATE referral_settings
                 SET welcome_gift_enabled = ?, welcome_gift_pool = ?, welcome_gift_default = ?
                 WHERE webapp_id = ?",
                [$enabled, $poolJson, $default, $wid]
            );
        } else {
            // Restliche Spalten haben DB-Defaults (enabled=0, reward_credits=10, ...)
            $this->db->execute(
                "INSERT INTO referral_settings
                 (webapp_id, welcome_gift_enabled, welcome_gift_pool, welcome_gift_default)
                 VALUES (?, ?, ?, ?)",
                [$wid, $enabled, $poolJson, $default]
            );
        }

        Response::success([
            'enabled' => (bool) $enabled,
            'pool'    => array_values($valid),
            'default' => $default,
            'skipped' => $skipped,
        ], empty($skipped)
            ? 'Willkommensgeschenke gespeichert.'
            : 'Gespeichert. Einige Eintraege wurden verworfen (nicht verfuegbar oder Limit erreicht).');
    }

    private function hasRef(array $items, string $ref): bool
    {
        foreach ($items as $i) {
            if (($i['ref'] ?? null) === $ref) return true;
        }
        return false;
    }
}
