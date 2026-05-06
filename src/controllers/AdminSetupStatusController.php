<?php
/**
 * glulando.de — Admin Setup Status Controller v1.1 (LITE Phase 3.5)
 *
 * v1.1 (2026-05-06):
 *   - SECURITY: htmlspecialchars() um $id (DS24) und $count (Produkte) im Hint
 *     bevor sie ins HTML eingebettet werden (Frontend rendert via innerHTML).
 *   - Legal-Pages: content_len >= MIN_LEGAL_CONTENT_LEN (100 chars) — verhindert
 *     dass Stub-Texte (z.B. "..." mit 3 Zeichen) als "veroeffentlicht" zaehlen.
 *   - Branding: Logo-Pflicht statt unzuverlaessigem name/color-Check
 *     (name ist NOT NULL, primary_color hat Default #1E40AF — beide Checks
 *     waren effektiv immer true und damit sinnlos).
 *
 * Liefert dem Admin-Home einen Setup-Check:
 *  - AI-Key vorhanden?
 *  - DS24-Affiliate-ID hinterlegt?
 *  - Affiliate-Produkte eingetragen?
 *  - Branding gesetzt (Logo)?
 *  - Rechtstexte mit echtem Inhalt veroeffentlicht (Impressum, Datenschutz, AGB)?
 *  - AVV signiert?
 *
 * Jeder Check: { ok, label, hint, action_url, action_text, priority }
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
    private const MIN_LEGAL_CONTENT_LEN = 100;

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
        // v1.1: htmlspecialchars gegen XSS — Frontend rendert hint via innerHTML
        $idSafe = htmlspecialchars($id, ENT_QUOTES, 'UTF-8');
        return [
            'key'         => 'ds24_id',
            'ok'          => $ok,
            'label'       => 'Digistore24-Affiliate-ID',
            'hint'        => $ok
                ? "Deine ID: <strong>{$idSafe}</strong>"
                : 'Trage deine DS24-Affiliate-ID ein, damit Provisionen dir zugeordnet werden.',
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

    /**
     * v1.1: Branding-Check vereinfacht auf Logo-Pflicht.
     * name ist NOT NULL (immer da), primary_color hat Default #1E40AF
     * (kann nicht zwischen "nie geaendert" und "bewusst gewaehlt" unterscheiden).
     * logo_url ist der einzig verlaessliche Indikator fuer "Branding wurde eingerichtet".
     */
    private function checkBranding(int $wid): array
    {
        $w = $this->db->queryOne(
            "SELECT logo_url FROM webapps WHERE id = ?", [$wid]
        );
        $ok = !empty($w->logo_url);
        return [
            'key'         => 'branding',
            'ok'          => $ok,
            'label'       => 'Branding (Logo)',
            'hint'        => $ok ? 'Logo ist gesetzt.' : 'Lade dein Community-Logo hoch fuer professionelle Wiedererkennung.',
            'action_url'  => '/admin/branding',
            'action_text' => 'Branding bearbeiten',
            'priority'    => $ok ? 'done' : 'recommended',
        ];
    }

    /**
     * v1.1: Inhalts-Mindestlaenge (100 chars) erforderlich — verhindert dass
     * Stubs wie "..." (3 chars) oder leere Platzhalter als "veroeffentlicht" zaehlen.
     */
    private function checkLegalPages(int $wid): array
    {
        $rows = $this->db->query(
            "SELECT page_type, LENGTH(content) as content_len FROM legal_pages
             WHERE webapp_id = ? AND published = 1
               AND page_type IN ('" . implode("','", self::REQUIRED_LEGAL_PAGES) . "')",
            [$wid]
        );
        $present = [];
        $stubs = [];
        foreach ($rows ?: [] as $r) {
            if ((int)$r->content_len >= self::MIN_LEGAL_CONTENT_LEN) {
                $present[] = $r->page_type;
            } else {
                $stubs[] = $r->page_type;
            }
        }
        $missing = array_values(array_diff(self::REQUIRED_LEGAL_PAGES, $present));
        $ok = empty($missing);

        $labels = ['impressum' => 'Impressum', 'datenschutz' => 'Datenschutz', 'agb' => 'AGB'];
        $missingLabels = array_map(fn($t) => $labels[$t] ?? $t, $missing);
        $stubLabels = array_map(fn($t) => $labels[$t] ?? $t, $stubs);

        $hint = 'Alle Rechtstexte sind veroeffentlicht.';
        if (!$ok) {
            $parts = [];
            $reallyMissing = array_diff($missing, $stubs);
            if (!empty($reallyMissing)) {
                $parts[] = 'fehlt: ' . implode(', ', array_map(fn($t) => $labels[$t] ?? $t, $reallyMissing));
            }
            if (!empty($stubLabels)) {
                $parts[] = 'unvollstaendig: ' . implode(', ', $stubLabels);
            }
            $hint = 'DSGVO-Pflicht — ' . implode(' / ', $parts) . '. Im Legal-Wizard automatisch generieren lassen.';
        }

        return [
            'key'         => 'legal_pages',
            'ok'          => $ok,
            'label'       => 'Rechtstexte (Impressum, Datenschutz, AGB)',
            'hint'        => $hint,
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
