<?php
/**
 * glulando — ReferralDs24Controller v1.0 (15.08.2026)
 *
 * DS24-Partnerprogramm je Community. Bis hierher galt: der Werber hinterlegt
 * seinen DS24-Namen, und Ds24VendorLinkTagger setzt ihn in Kauf-Links —
 * aber ausschliesslich bei PLATTFORM-Produkten (globale Liste). Ein
 * Community-Admin mit eigenen DS24-Produkten hatte davon nichts.
 *
 * Dieser Controller gibt dem Admin drei Angaben an die Hand:
 *   ds24_product_ids        Seine eigenen DS24-Produkt-IDs (kommagetrennt).
 *                           Nur bei diesen wird der Werber eingesetzt.
 *   ds24_commission_percent Anzeigewert (0-50). WICHTIG: rein informativ —
 *                           die tatsaechliche Provision stellt der Admin im
 *                           DS24-Produkt ein. Hier steht nur, was dem Member
 *                           angezeigt wird. Weichen die Werte ab, waere das
 *                           ein falsches Versprechen; darum warnt die UI.
 *   ds24_signup_url         Affiliate-Anmeldeseite des Admins bei DS24.
 *                           Wird dem Member als Button gezeigt.
 *
 * Endpunkte:
 *   GET   /api/v1/admin/referral/ds24   (Auth + Role admin)
 *   PATCH /api/v1/admin/referral/ds24
 *   GET   /api/v1/referral/ds24-info    (Member: Prozentsatz + Anmeldelink)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ReferralDs24Controller
{
    /** Obergrenze laut Vorgabe: hoehere Saetze sind praktisch nie sinnvoll. */
    private const MAX_PERCENT = 50;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN
    // ═══════════════════════════════════════════════════════════

    /** GET /api/v1/admin/referral/ds24 */
    public function adminGet(array $params = []): void
    {
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $s = $this->db->queryOne(
            "SELECT ds24_product_ids, ds24_commission_percent, ds24_signup_url
             FROM referral_settings WHERE webapp_id = ?",
            [$wid]
        );

        Response::success([
            'product_ids'        => $s->ds24_product_ids ?? '',
            'commission_percent' => (int) ($s->ds24_commission_percent ?? 10),
            'signup_url'         => $s->ds24_signup_url ?? '',
            'max_percent'        => self::MAX_PERCENT,
        ]);
    }

    /**
     * PATCH /api/v1/admin/referral/ds24
     * Body: { product_ids, commission_percent, signup_url }
     */
    public function adminSave(array $params = []): void
    {
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $d = json_decode(file_get_contents('php://input'), true) ?: [];

        // Produkt-IDs: nur Ziffern, kommagetrennt, doppelte raus.
        $ids     = [];
        $skipped = [];
        foreach (explode(',', (string) ($d['product_ids'] ?? '')) as $raw) {
            $v = trim($raw);
            if ($v === '') continue;
            if (!preg_match('/^[0-9]{3,12}$/', $v)) { $skipped[] = $v; continue; }
            if (!in_array($v, $ids, true)) $ids[] = $v;
        }
        if (count($ids) > 50) $ids = array_slice($ids, 0, 50);
        $idsStr = implode(',', $ids);
        if (mb_strlen($idsStr) > 500) { Response::error('Zu viele Produkt-IDs.', 422); return; }

        // Prozentsatz: 0-50.
        $pct = (int) ($d['commission_percent'] ?? 10);
        if ($pct < 0 || $pct > self::MAX_PERCENT) {
            Response::error('Provision muss zwischen 0 und ' . self::MAX_PERCENT . ' % liegen.', 422);
            return;
        }

        // Anmeldelink: nur https, sonst leer. Kein http, kein javascript:.
        $url = trim((string) ($d['signup_url'] ?? ''));
        if ($url !== '') {
            if (!preg_match('#^https://#i', $url) || mb_strlen($url) > 500
                || !filter_var($url, FILTER_VALIDATE_URL)) {
                Response::error('Anmeldelink muss eine vollstaendige https-Adresse sein.', 422);
                return;
            }
        }

        $exists = $this->db->queryOne("SELECT webapp_id FROM referral_settings WHERE webapp_id = ?", [$wid]);
        if ($exists) {
            $this->db->execute(
                "UPDATE referral_settings
                    SET ds24_product_ids = ?, ds24_commission_percent = ?, ds24_signup_url = ?
                  WHERE webapp_id = ?",
                [$idsStr !== '' ? $idsStr : null, $pct, $url !== '' ? $url : null, $wid]
            );
        } else {
            $this->db->execute(
                "INSERT INTO referral_settings
                    (webapp_id, ds24_product_ids, ds24_commission_percent, ds24_signup_url)
                 VALUES (?, ?, ?, ?)",
                [$wid, $idsStr !== '' ? $idsStr : null, $pct, $url !== '' ? $url : null]
            );
        }

        Response::success([
            'product_ids'        => $idsStr,
            'commission_percent' => $pct,
            'signup_url'         => $url,
            'skipped'            => $skipped,
        ], empty($skipped)
            ? 'DS24-Partnerprogramm gespeichert.'
            : 'Gespeichert. Ungueltige Produkt-IDs wurden verworfen (nur Ziffern erlaubt).');
    }

    // ═══════════════════════════════════════════════════════════
    // MEMBER
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/referral/ds24-info
     * Liefert Prozentsatz + Anmeldelink fuer das Member-Modal, damit dort
     * nicht laenger eine fest verdrahtete 10 steht.
     */
    public function memberInfo(array $params = []): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert', 401); return; }
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $s = $this->db->queryOne(
            "SELECT ds24_commission_percent, ds24_signup_url, ds24_product_ids
             FROM referral_settings WHERE webapp_id = ?",
            [$wid]
        );

        $pct = (int) ($s->ds24_commission_percent ?? 10);
        $url = trim((string) ($s->ds24_signup_url ?? ''));

        Response::success([
            'commission_percent' => $pct,
            'signup_url'         => $url !== '' ? $url : null,
            // Ohne freigegebene Produkte greift der Tagger nicht — das Modal
            // kann dann einen ehrlicheren Hinweis zeigen statt Provision zu
            // versprechen, die nie ankommt.
            'active'             => trim((string) ($s->ds24_product_ids ?? '')) !== '',
        ]);
    }
}
