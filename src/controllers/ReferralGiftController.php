<?php
/**
 * glulando — ReferralGiftController v1.1
 *
 * v1.1 15.08.2026: + Member-Endpunkte. Der Werber waehlt aus dem vom Admin
 *      freigegebenen Pool EIN Geschenk, das seine Eingeladenen bekommen.
 *      Gespeichert in affiliates.welcome_gift_ref — die Wahl wird bei der
 *      Einloesung erneut gegen den Pool geprueft, ein alter oder manipulierter
 *      Wert kann also nichts erzwingen.
 * v1.0: Admin-Verwaltung des Willkommensgeschenk-Pools.
 *
 * Bewusst eigener Controller statt Erweiterung von ReferralController
 * (additive Datei, kein Risiko fuer bestehende Referral-Endpunkte).
 *
 * Admin (Gruppe /api/v1/admin, Auth + Role admin):
 *   GET   /referral/gift-options  — waehlbare Kurse/PDFs dieses Tenants
 *   GET   /referral/gift-config   — aktueller Pool + Standard-Geschenk
 *   PATCH /referral/gift-config   — Pool speichern (mit Whitelist-Pruefung)
 *
 * Member (Gruppe /api/v1, Auth):
 *   GET   /referral/gift-choice   — Pool + eigene Wahl + Link mit ?g=
 *   POST  /referral/gift-choice   — Wahl speichern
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

    // ═══════════════════════════════════════════════════════════
    // ADMIN
    // ═══════════════════════════════════════════════════════════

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

    // ═══════════════════════════════════════════════════════════
    // MEMBER (Werber)
    // ═══════════════════════════════════════════════════════════

    /** GET /api/v1/referral/gift-choice */
    public function memberGet(array $params = []): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert', 401); return; }
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $pool = ReferralGiftService::pool($wid);
        if (!$pool['enabled']) { Response::success(['enabled' => false, 'items' => []]); return; }

        $aff = $this->db->queryOne(
            "SELECT promo_code, welcome_gift_ref FROM affiliates WHERE user_id = ? AND webapp_id = ?",
            [(int) $auth->sub, $wid]
        );

        // Aktuelle Wahl erneut gegen den Pool pruefen (Kurs kann depubliziert sein)
        $current = ReferralGiftService::sanitizeChoice($wid, $aff->welcome_gift_ref ?? null);

        $items = array_map(function ($i) {
            $i['label'] = ReferralGiftService::label($i);
            return $i;
        }, $pool['items']);

        Response::success([
            'enabled'  => true,
            'items'    => $items,
            'current'  => $current['ref'] ?? null,
            'is_default' => empty($aff->welcome_gift_ref),
            'link'     => $this->buildLink($wid, $aff->promo_code ?? null, $current['ref'] ?? null),
        ]);
    }

    /**
     * POST /api/v1/referral/gift-choice
     * Body: { ref: "course_12" }  — leer/null = zurueck zum Standard
     */
    public function memberSet(array $params = []): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert', 401); return; }
        $userId = (int) $auth->sub;
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $pool = ReferralGiftService::pool($wid);
        if (!$pool['enabled']) { Response::error('Willkommensgeschenk ist nicht aktiv.', 403); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $raw  = isset($data['ref']) && is_string($data['ref']) ? trim($data['ref']) : '';

        // Leer = Standard verwenden. Sonst MUSS die Wahl im Pool liegen —
        // ein fremder Ref wird abgelehnt, nicht stillschweigend ersetzt.
        $store = null;
        if ($raw !== '') {
            $found = null;
            foreach ($pool['items'] as $i) {
                if ($i['ref'] === $raw) { $found = $i; break; }
            }
            if (!$found) { Response::error('Dieses Geschenk steht nicht zur Auswahl.', 422); return; }
            $store = $found['ref'];
        }

        $promoCode = $this->ensureAffiliate($userId, $wid);
        if ($promoCode === null) { Response::error('Referral-Konto konnte nicht angelegt werden.', 500); return; }

        $this->db->execute(
            "UPDATE affiliates SET welcome_gift_ref = ? WHERE user_id = ? AND webapp_id = ?",
            [$store, $userId, $wid]
        );

        $effective = ReferralGiftService::sanitizeChoice($wid, $store);

        Response::success([
            'current'    => $effective['ref'] ?? null,
            'is_default' => $store === null,
            'label'      => ReferralGiftService::label($effective),
            'link'       => $this->buildLink($wid, $promoCode, $effective['ref'] ?? null),
        ], $store === null ? 'Standard-Geschenk aktiv.' : 'Geschenk gespeichert.');
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

    /** Einladungslink inkl. Geschenk-Kennung (?g=) fuer die Landing-Anzeige. */
    private function buildLink(int $webappId, ?string $promoCode, ?string $giftRef): ?string
    {
        if (!$promoCode) return null;
        $w = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        $sub = $w->subdomain ?? 'app';
        $url = 'https://' . $sub . '.glulando.de/ref/' . rawurlencode($promoCode);
        if ($giftRef) $url .= '?g=' . rawurlencode($giftRef);
        return $url;
    }

    /** Legt bei Bedarf einen affiliates-Eintrag an. Gibt den Promo-Code zurueck. */
    private function ensureAffiliate(int $userId, int $webappId): ?string
    {
        try {
            $ex = $this->db->queryOne(
                "SELECT promo_code FROM affiliates WHERE user_id = ? AND webapp_id = ?",
                [$userId, $webappId]
            );
            if ($ex) return (string) $ex->promo_code;

            $u = $this->db->queryOne("SELECT first_name, last_name FROM users WHERE id = ?", [$userId]);
            $base = strtolower(preg_replace('/[^a-z0-9]/', '', ($u->first_name ?? '') . ($u->last_name ?? '')));
            $code = ($base ?: 'ref') . rand(100, 999);
            for ($i = 0; $i < 10; $i++) {
                $dup = $this->db->queryOne("SELECT id FROM affiliates WHERE promo_code = ?", [$code]);
                if (!$dup) break;
                $code = ($base ?: 'ref') . rand(1000, 9999);
            }

            $this->db->execute(
                "INSERT INTO affiliates (user_id, webapp_id, promo_code, status) VALUES (?, ?, ?, 'active')",
                [$userId, $webappId, $code]
            );
            return $code;
        } catch (\Throwable $e) {
            error_log('[ReferralGift] ensureAffiliate failed u#' . $userId . ': ' . $e->getMessage());
            return null;
        }
    }

    private function hasRef(array $items, string $ref): bool
    {
        foreach ($items as $i) {
            if (($i['ref'] ?? null) === $ref) return true;
        }
        return false;
    }
}
