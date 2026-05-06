<?php
/**
 * glulando.de — Admin Setup Status Controller v1.0 (LITE Phase 3.5)
 *
 * Liefert dem Admin-Home einen Setup-Check:
 *  - AI-Key vorhanden?
 *  - DS24-Affiliate-ID hinterlegt?
 *  - Affiliate-Produkte eingetragen?
 *  - Branding gesetzt?
 *  - Rechtstexte veroeffentlicht (Impressum, Datenschutz, AGB)?
 *  - AVV signiert?
 *
 * Jeder Check: { ok, label, hint, action_url, priority }
 * priority: critical | recommended | done
 *
 * Route: GET /api/v1/admin/setup-status
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminSetupStatusController
{
    private const REQUIRED_LEGAL_PAGES = ['impressum', 'datenschutz', 'agb'];
    private const AI_PROVIDER_SLUGS = ['openai', 'anthropic', 'gemini'];

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /admin/setup-status */
    public function index(array $params = []): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $tid = (int)($GLOBALS['tenant_id'] ?? 0);
        if ($wid <= 0 || $tid <= 0) { Response::error('Kein WebApp-Kontext.', 400); return; }

        $checks = [
            $this->checkAiKey($wid),
            $this->checkDs24Id($wid, $tid),
            $this->checkAffiliateProducts($wid),
            $this->checkBranding($wid),
            $this->checkLegalPages($wid),
            $this->checkAvv($tid),
        ];

        $criticalOpen = 0; $recommendedOpen = 0; $done = 0;
        foreach ($checks as $c) {
            if ($c['ok']) { $done++; continue; }
            if ($c['priority'] === 'critical') $criticalOpen++;
            else $recommendedOpen++;
        }

        $totalOpen = $criticalOpen + $recommendedOpen;
        $progress = (int) round(($done / count($checks)) * 100);
        $allDone = ($totalOpen === 0);

        Response::success([
            'all_done'         => $allDone,
            'progress'         => $progress,
            'total_checks'     => count($checks),
            'done_count'       => $done,
            'critical_open'    => $criticalOpen,
            'recommended_open' => $recommendedOpen,
            'checks'           => $checks,
        ]);
    }

    /* ──────────────────── Einzelne Checks ──────────────────── */

    private function checkAiKey(int $wid): array
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM webapp_api_integrations i
             JOIN api_providers p ON p.id = i.provider_id
             WHERE i.webapp_id = ? AND i.active = 1
               AND i.api_key_enc IS NOT NULL AND LENGTH(i.api_key_enc) > 0
               AND p.slug IN ('" . implode("','", self::AI_PROVIDER_SLUGS) . "')",
            [$wid]
        );
        $ok = (int)($row->cnt ?? 0) > 0;
        return [
            'key'         => 'ai_key',
            'ok'          => $ok,
            'label'       => 'KI-Key hinterlegt',
            'hint'        => $ok ? 'Mindestens ein AI-Provider ist aktiv.' : 'Hinterlege deinen Claude/OpenAI/Gemini-Key, damit KI-Experten antworten koennen.',
            'action_url'  => '/admin/integrations',
            'action_text' => 'Integrationen oeffnen',
            'priority'    => $ok ? 'done' : 'recommended',
        ];
    }

    private function checkDs24Id(int $wid, int $tid): array
    {
        $tenant = $this->db->queryOne(
            "SELECT ds24_affiliate_id FROM tenants WHERE id = ?", [$tid]
        );
        $id = trim((string)($tenant->ds24_affiliate_id ?? ''));
        if ($id === '') {
            $cfg = $this->db->queryOne(
                "SELECT digistore_vendor_id FROM webapp_api_configs WHERE webapp_id = ?", [$wid]
            );
            $id = trim((string)($cfg->digistore_vendor_id ?? ''));
        }
        $ok = ($id !== '');
        return [
            'key'         => 'ds24_id',
            'ok'          => $ok,
            'label'       => 'Digistore24-Affiliate-ID',
            'hint'        => $ok ? "Deine ID: <strong>{$id}</strong>" : 'Trage deine DS24-Affiliate-ID ein, damit Provisionen dir zugeordnet werden.',
            'action_url'  => '/admin/settings#digistore',
            'action_text' => 'Einstellungen oeffnen',
            'priority'    => $ok ? 'done' : 'critical',
        ];
    }

    private function checkAffiliateProducts(int $wid): array
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM product_catalog
             WHERE webapp_id = ? AND source = 'digistore24' AND category = 'affiliate' AND active = 1",
            [$wid]
        );
        $count = (int)($row->cnt ?? 0);
        $ok = ($count > 0);
        return [
            'key'         => 'affiliate_products',
            'ok'          => $ok,
            'label'       => 'Affiliate-Produkte',
            'hint'        => $ok
                ? "{$count} aktive Produkte. KI-Experten koennen sie empfehlen."
                : 'Trage deine DS24-Promolinks ein, damit KI-Experten passende Empfehlungen geben koennen.',
            'action_url'  => '/admin/affiliate-products',
            'action_text' => 'Produkte hinzufuegen',
            'priority'    => $ok ? 'done' : 'recommended',
        ];
    }

    private function checkBranding(int $wid): array
    {
        $w = $this->db->queryOne(
            "SELECT logo_url, primary_color, name FROM webapps WHERE id = ?", [$wid]
        );
        $hasLogo = !empty($w->logo_url);
        $hasColor = !empty($w->primary_color) && $w->primary_color !== '#000000';
        $hasName = !empty($w->name);
        $ok = $hasLogo && $hasColor && $hasName;
        return [
            'key'         => 'branding',
            'ok'          => $ok,
            'label'       => 'Branding (Logo, Farbe, Name)',
            'hint'        => $ok ? 'Branding ist gesetzt.' : 'Lade dein Logo hoch und setze deine Markenfarben.',
            'action_url'  => '/admin/branding',
            'action_text' => 'Branding bearbeiten',
            'priority'    => $ok ? 'done' : 'recommended',
        ];
    }

    private function checkLegalPages(int $wid): array
    {
        $rows = $this->db->query(
            "SELECT page_type FROM legal_pages
             WHERE webapp_id = ? AND published = 1
               AND page_type IN ('" . implode("','", self::REQUIRED_LEGAL_PAGES) . "')",
            [$wid]
        );
        $present = array_map(fn($r) => $r->page_type, $rows ?: []);
        $missing = array_values(array_diff(self::REQUIRED_LEGAL_PAGES, $present));
        $ok = empty($missing);

        $labels = ['impressum' => 'Impressum', 'datenschutz' => 'Datenschutz', 'agb' => 'AGB'];
        $missingLabels = array_map(fn($t) => $labels[$t] ?? $t, $missing);

        return [
            'key'         => 'legal_pages',
            'ok'          => $ok,
            'label'       => 'Rechtstexte (Impressum, Datenschutz, AGB)',
            'hint'        => $ok
                ? 'Alle Rechtstexte sind veroeffentlicht.'
                : 'DSGVO-Pflicht — fehlt: ' . implode(', ', $missingLabels) . '. Im Legal-Wizard automatisch generieren lassen.',
            'action_url'  => '/admin/legal',
            'action_text' => 'Rechtstexte oeffnen',
            'priority'    => $ok ? 'done' : 'critical',
        ];
    }

    private function checkAvv(int $tid): array
    {
        $row = $this->db->queryOne(
            "SELECT signed_at FROM contracts
             WHERE tenant_id = ? AND type = 'data_processing' LIMIT 1",
            [$tid]
        );
        $ok = !empty($row->signed_at ?? null);
        return [
            'key'         => 'avv',
            'ok'          => $ok,
            'label'       => 'AVV-Vertrag (Auftragsverarbeitung)',
            'hint'        => $ok
                ? 'AVV ist akzeptiert (DSGVO-Audit-Trail vorhanden).'
                : 'Pflicht nach Art. 28 DSGVO — bitte den AVV-Vertrag akzeptieren.',
            'action_url'  => '/admin/legal',
            'action_text' => 'AVV akzeptieren',
            'priority'    => $ok ? 'done' : 'critical',
        ];
    }
}
