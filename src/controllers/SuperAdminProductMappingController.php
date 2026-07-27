<?php
/**
 * glulando.de - SuperAdmin Produkt-Mapping v1.0 (27.07.2026)
 *
 * Schreibende Verwaltung von digistore_product_mappings.
 * Ergaenzt den read-only SuperAdminBillingExtController (bleibt unveraendert).
 *
 * Neu ggue. read-only: Spalte access_weeks (Zugangsdauer in Wochen).
 *   access_weeks = NULL  -> unbefristet (z.B. Lifetime-Produkte)
 *   access_weeks = 12/24 -> befristeter Zugang, additiv bei Upgrade/Verlaengerung
 *
 * Routen (routes-superadmin.php, Auth + SuperAdmin):
 *   GET    /api/v1/superadmin/billing/mappings
 *   POST   /api/v1/superadmin/billing/mappings
 *   PATCH  /api/v1/superadmin/billing/mappings/{id}
 *   DELETE /api/v1/superadmin/billing/mappings/{id}
 *
 * Hinweis: DS24-Produkt-IDs sind global eindeutig -> Dublettenpruefung
 * ueber alle Webapps hinweg, nicht nur pro Tenant.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminProductMappingController
{
    private const LEVELS  = ['free', 'member', 'premium'];
    private const BILLING = ['monthly', 'yearly', 'lifetime', 'one_time'];
    private const MAX_WEEKS = 520; // 10 Jahre - Schutz vor Tippfehlern

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ════════════════════════════════════════════
    // LISTE (inkl. Auswahllisten fuers Formular)
    // ════════════════════════════════════════════
    public function index(): void
    {
        $rows = $this->db->query(
            "SELECT m.id, m.webapp_id, m.product_id, m.digistore_product_id, m.label,
                    m.plan, m.billing_type, m.access_level, m.access_weeks, m.active,
                    m.created_at, w.name AS webapp_name
             FROM digistore_product_mappings m
             LEFT JOIN webapps w ON w.id = m.webapp_id
             ORDER BY m.active DESC, m.id DESC"
        );

        $webapps = $this->db->query("SELECT id, name FROM webapps ORDER BY id ASC");

        Response::success([
            'mappings' => $rows ?: [],
            'webapps'  => $webapps ?: [],
            'levels'   => self::LEVELS,
            'billing'  => self::BILLING,
            'count'    => is_array($rows) ? count($rows) : 0,
        ]);
    }

    // ════════════════════════════════════════════
    // ANLEGEN
    // ════════════════════════════════════════════
    public function create(): void
    {
        $v = $this->validate($this->input(), null);
        if (is_string($v)) { Response::error($v, 422); return; }

        $this->db->insert(
            "INSERT INTO digistore_product_mappings
                (webapp_id, product_id, digistore_product_id, label, plan,
                 billing_type, access_level, access_weeks, active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $v['webapp_id'], $v['product_id'], $v['digistore_product_id'],
                $v['label'], $v['plan'], $v['billing_type'],
                $v['access_level'], $v['access_weeks'], $v['active'],
            ]
        );

        Response::success(['message' => 'Produkt angelegt.']);
    }

    // ════════════════════════════════════════════
    // AENDERN
    // ════════════════════════════════════════════
    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ungueltige ID.', 422); return; }

        $row = $this->db->queryOne("SELECT id FROM digistore_product_mappings WHERE id = ?", [$id]);
        if (!$row) { Response::error('Produkt nicht gefunden.', 404); return; }

        $v = $this->validate($this->input(), $id);
        if (is_string($v)) { Response::error($v, 422); return; }

        $this->db->execute(
            "UPDATE digistore_product_mappings
             SET webapp_id = ?, product_id = ?, digistore_product_id = ?, label = ?,
                 plan = ?, billing_type = ?, access_level = ?, access_weeks = ?, active = ?
             WHERE id = ?",
            [
                $v['webapp_id'], $v['product_id'], $v['digistore_product_id'],
                $v['label'], $v['plan'], $v['billing_type'],
                $v['access_level'], $v['access_weeks'], $v['active'], $id,
            ]
        );

        Response::success(['message' => 'Produkt gespeichert.']);
    }

    // ════════════════════════════════════════════
    // LOESCHEN
    // ════════════════════════════════════════════
    public function destroy(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ungueltige ID.', 422); return; }

        $row = $this->db->queryOne("SELECT id FROM digistore_product_mappings WHERE id = ?", [$id]);
        if (!$row) { Response::error('Produkt nicht gefunden.', 404); return; }

        $this->db->execute("DELETE FROM digistore_product_mappings WHERE id = ?", [$id]);
        Response::success(['message' => 'Produkt geloescht.']);
    }

    // ════════════════════════════════════════════
    // HELPERS
    // ════════════════════════════════════════════

    /** JSON-Body einlesen (Fallback auf $_POST). */
    private function input(): array
    {
        $raw = file_get_contents('php://input');
        $d   = $raw ? json_decode($raw, true) : null;
        if (is_array($d)) return $d;
        return is_array($_POST) ? $_POST : [];
    }

    /**
     * Validiert + normalisiert. Rueckgabe:
     *   string  = Fehlermeldung
     *   array   = sauberer Datensatz
     */
    private function validate(array $in, ?int $ignoreId)
    {
        $webappId = (int)($in['webapp_id'] ?? 0);
        if ($webappId <= 0) return 'Bitte eine Community waehlen.';
        if (!$this->db->queryOne("SELECT id FROM webapps WHERE id = ?", [$webappId])) {
            return 'Community existiert nicht.';
        }

        $ds = trim((string)($in['digistore_product_id'] ?? ''));
        if ($ds === '')                          return 'DS24 Produkt-ID fehlt.';
        if (mb_strlen($ds) > 100)                return 'DS24 Produkt-ID ist zu lang.';
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $ds)) {
            return 'DS24 Produkt-ID enthaelt ungueltige Zeichen.';
        }

        // DS24-IDs sind global eindeutig
        $dupSql = "SELECT id FROM digistore_product_mappings WHERE digistore_product_id = ?";
        $dupPar = [$ds];
        if ($ignoreId !== null) { $dupSql .= " AND id != ?"; $dupPar[] = $ignoreId; }
        if ($this->db->queryOne($dupSql, $dupPar)) {
            return 'Diese DS24 Produkt-ID ist bereits vergeben.';
        }

        $label = trim((string)($in['label'] ?? ''));
        if ($label === '')          return 'Bitte eine Bezeichnung eingeben.';
        if (mb_strlen($label) > 255) $label = mb_substr($label, 0, 255);

        // Interner Key: uebergeben oder aus Label abgeleitet
        $productId = trim((string)($in['product_id'] ?? ''));
        if ($productId === '') $productId = $this->slug($label);
        if ($productId === '') $productId = 'produkt-' . $ds;
        $productId = mb_substr($productId, 0, 100);

        $level = (string)($in['access_level'] ?? 'member');
        if (!in_array($level, self::LEVELS, true)) return 'Unbekannte Zugangsstufe.';

        $billing = (string)($in['billing_type'] ?? 'one_time');
        if (!in_array($billing, self::BILLING, true)) return 'Unbekannter Abrechnungstyp.';

        // access_weeks: leer/0 = unbefristet
        $weeksRaw = $in['access_weeks'] ?? null;
        $weeks    = null;
        if ($weeksRaw !== null && $weeksRaw !== '' && (int)$weeksRaw !== 0) {
            $weeks = (int)$weeksRaw;
            if ($weeks < 1 || $weeks > self::MAX_WEEKS) {
                return 'Zugangsdauer muss zwischen 1 und ' . self::MAX_WEEKS . ' Wochen liegen.';
            }
        }

        $plan = trim((string)($in['plan'] ?? ''));
        if ($plan === '') $plan = $level;
        $plan = mb_substr($plan, 0, 50);

        return [
            'webapp_id'            => $webappId,
            'product_id'           => $productId,
            'digistore_product_id' => $ds,
            'label'                => $label,
            'plan'                 => $plan,
            'billing_type'         => $billing,
            'access_level'         => $level,
            'access_weeks'         => $weeks,
            'active'               => !empty($in['active']) ? 1 : 0,
        ];
    }

    /** Label -> schlanker Key (Umlaute aufgeloest, nur a-z0-9-). */
    private function slug(string $s): string
    {
        $map = [
            "\u{00E4}" => 'ae', "\u{00F6}" => 'oe', "\u{00FC}" => 'ue',
            "\u{00C4}" => 'ae', "\u{00D6}" => 'oe', "\u{00DC}" => 'ue',
            "\u{00DF}" => 'ss',
        ];
        $s = strtr($s, $map);
        $s = strtolower($s);
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        return trim($s, '-');
    }
}
