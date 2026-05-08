<?php
/**
 * glulando.de — Admin Setup Status Controller v1.6 (LITE Phase 3.5)
 *
 * v1.6 (2026-05-08): Owner-basierte Vererbung. Globale Items (KI-Key, DS24-ID,
 *       Rechtstexte, AVV) werden bei ALLEN Communities desselben owner_user_id
 *       als done gewertet, sobald sie in EINER seiner Communities hinterlegt sind.
 *       Damit funktioniert die Vererbung auch wenn die zweite Community als
 *       eigene 'primary' angelegt ist (nicht als additional mit parent_tenant_id).
 *       Affiliate-Produkte + Branding bleiben strikt community-spezifisch.
 *
 * v1.5: Child-Bypass via parent_tid (ersetzt durch v1.6 Owner-Vererbung).
 * v1.4: JWT-Feld heisst 'tid' (nicht 'tenant_id').
 * v1.3: Multi-Community: ?webapp_id=X + Parent-Tenant-Fallback.
 *
 * Route: GET /api/v1/admin/setup-status?webapp_id=X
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

    /** GET /admin/setup-status?webapp_id=X */
    public function index(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }

        $reqWid = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : (int)($GLOBALS['webapp_id'] ?? 0);
        if ($reqWid <= 0) { Response::error('Kein WebApp-Kontext.', 400); return; }

        $ctx = $this->resolveContext($reqWid, $user);
        if (!$ctx) { Response::error('Zugriff verweigert.', 403); return; }

        $checks = [
            $this->checkAiKey($ctx),
            $this->checkDs24Id($ctx),
            $this->checkAffiliateProducts($ctx['wid']),
            $this->checkBranding($ctx['wid']),
            $this->checkLegalPages($ctx),
            $this->checkAvv($ctx),
        ];

        $criticalOpen = 0; $recommendedOpen = 0; $done = 0;
        foreach ($checks as $c) {
            if ($c['ok']) { $done++; continue; }
            if ($c['priority'] === 'critical') $criticalOpen++;
            else $recommendedOpen++;
        }
        $totalOpen = $criticalOpen + $recommendedOpen;
        $progress = (int) round(($done / count($checks)) * 100);

        Response::success([
            'all_done' => ($totalOpen === 0),
            'progress' => $progress,
            'total_checks' => count($checks),
            'done_count' => $done,
            'critical_open' => $criticalOpen,
            'recommended_open' => $recommendedOpen,
            'webapp_id' => $ctx['wid'],
            'is_secondary_community' => !empty($ctx['is_secondary']),
            'checks' => $checks,
        ]);
    }

    /**
     * v1.6: Sammelt zusaetzlich alle webapp/tenant-IDs des gleichen owner_user_id
     * fuer Owner-basierte Vererbung der globalen Pflicht-Items.
     */
    private function resolveContext(int $wid, object $user): ?array
    {
        $w = $this->db->queryOne(
            "SELECT w.id, w.tenant_id, t.parent_tenant_id, t.owner_user_id, t.tenant_type
             FROM webapps w JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ? AND w.status = 'active'",
            [$wid]
        );
        if (!$w) return null;

        $tid = (int)$w->tenant_id;
        $parentTid = !empty($w->parent_tenant_id) ? (int)$w->parent_tenant_id : null;
        $ownerUid  = !empty($w->owner_user_id)  ? (int)$w->owner_user_id  : null;

        $userTid = (int)($user->tid ?? $user->tenant_id ?? 0);
        $userId  = (int)($user->sub ?? $user->id ?? 0);
        $isSuperadmin = ($user->role ?? '') === 'superadmin';

        $parentOwnerUid = null;
        if ($parentTid) {
            $pt = $this->db->queryOne("SELECT owner_user_id FROM tenants WHERE id = ?", [$parentTid]);
            $parentOwnerUid = $pt && !empty($pt->owner_user_id) ? (int)$pt->owner_user_id : null;
        }

        $allowed = $isSuperadmin
            || ($userTid && ($userTid === $tid || ($parentTid && $userTid === $parentTid)))
            || ($userId && ($userId === $ownerUid || $userId === $parentOwnerUid));
        if (!$allowed) return null;

        // v1.6: Alle webapps/tenants des gleichen Owners sammeln (Owner-Vererbung)
        $ownerWids = []; $ownerTids = [];
        if ($ownerUid) {
            $rows = $this->db->query(
                "SELECT t.id AS tid, w.id AS wid
                 FROM tenants t
                 LEFT JOIN webapps w ON w.tenant_id = t.id AND w.status = 'active'
                 WHERE t.owner_user_id = ?",
                [$ownerUid]
            );
            foreach ($rows ?: [] as $r) {
                if (!empty($r->tid)) $ownerTids[] = (int)$r->tid;
                if (!empty($r->wid)) $ownerWids[] = (int)$r->wid;
            }
        }

        // Parent-IDs zusaetzlich aufnehmen falls Parent einem anderen Owner gehoert
        $parentWid = null;
        if ($parentTid) {
            $pw = $this->db->queryOne(
                "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
                [$parentTid]
            );
            $parentWid = $pw ? (int)$pw->id : null;
        }
        if ($parentTid) $ownerTids[] = $parentTid;
        if ($parentWid) $ownerWids[] = $parentWid;

        $ownerWids = array_values(array_unique(array_filter($ownerWids)));
        $ownerTids = array_values(array_unique(array_filter($ownerTids)));

        // Secondary = User hat mehr als 1 webapp, und das ist nicht die einzige
        $isSecondary = (count($ownerWids) > 1) || !empty($parentTid);

        return [
            'wid' => (int)$w->id,
            'tid' => $tid,
            'parent_wid' => $parentWid,
            'parent_tid' => $parentTid,
            'owner_wids' => $ownerWids,
            'owner_tids' => $ownerTids,
            'is_secondary' => $isSecondary,
        ];
    }

    /** Globale Pflicht-Items: alle Owner-Webapps */
    private function ownerWidList(array $ctx): array
    {
        return !empty($ctx['owner_wids']) ? $ctx['owner_wids'] : [$ctx['wid']];
    }

    /** Globale Pflicht-Items: alle Owner-Tenants */
    private function ownerTidList(array $ctx): array
    {
        return !empty($ctx['owner_tids']) ? $ctx['owner_tids'] : [$ctx['tid']];
    }

    /* ──────────────────── Einzelne Checks ──────────────────── */

    private function checkAiKey(array $ctx): array
    {
        $wids = $this->ownerWidList($ctx);
        $placeholders = implode(',', array_fill(0, count($wids), '?'));
        $row = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM webapp_api_integrations i
             JOIN api_providers p ON p.id = i.provider_id
             WHERE i.webapp_id IN ($placeholders) AND i.active = 1
               AND i.api_key_enc IS NOT NULL AND LENGTH(i.api_key_enc) > 0
               AND p.slug IN ('" . implode("','", self::AI_PROVIDER_SLUGS) . "')",
            $wids
        );
        $ok = (int)($row->cnt ?? 0) > 0;
        return [
            'key' => 'ai_key',
            'ok' => $ok,
            'label' => 'KI-Key hinterlegt',
            'hint' => $ok ? 'Mindestens ein AI-Provider ist aktiv.' : "Hinterlege deinen Claude/OpenAI/Gemini-Key, damit KI-Experten antworten k\u{00F6}nnen.",
            'action_url' => '/admin/integrations',
            'action_text' => "Integrationen \u{00F6}ffnen",
            'priority' => $ok ? 'done' : 'recommended',
        ];
    }

    private function checkDs24Id(array $ctx): array
    {
        $tids = $this->ownerTidList($ctx);
        $placeholders = implode(',', array_fill(0, count($tids), '?'));
        $row = $this->db->queryOne(
            "SELECT ds24_affiliate_id FROM tenants WHERE id IN ($placeholders) AND ds24_affiliate_id IS NOT NULL AND ds24_affiliate_id != '' LIMIT 1",
            $tids
        );
        $id = trim((string)($row->ds24_affiliate_id ?? ''));
        if ($id === '') {
            $wids = $this->ownerWidList($ctx);
            $ph2 = implode(',', array_fill(0, count($wids), '?'));
            $cfg = $this->db->queryOne(
                "SELECT digistore_vendor_id FROM webapp_api_configs WHERE webapp_id IN ($ph2) AND digistore_vendor_id IS NOT NULL AND digistore_vendor_id != '' LIMIT 1",
                $wids
            );
            $id = trim((string)($cfg->digistore_vendor_id ?? ''));
        }
        $ok = ($id !== '');
        $idSafe = htmlspecialchars($id, ENT_QUOTES, 'UTF-8');
        return [
            'key' => 'ds24_id',
            'ok' => $ok,
            'label' => 'Digistore24-Affiliate-ID',
            'hint' => $ok
                ? "Deine ID: <strong>{$idSafe}</strong>"
                : 'Trage deine DS24-Affiliate-ID ein, damit Provisionen dir zugeordnet werden.',
            'action_url' => '/admin/settings#digistore',
            'action_text' => "Einstellungen \u{00F6}ffnen",
            'priority' => $ok ? 'done' : 'critical',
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
            'key' => 'affiliate_products',
            'ok' => $ok,
            'label' => 'Affiliate-Produkte',
            'hint' => $ok
                ? "{$count} aktive Produkte. KI-Experten k\u{00F6}nnen sie empfehlen."
                : "Trage deine DS24-Promolinks ein, damit KI-Experten passende Empfehlungen geben k\u{00F6}nnen.",
            'action_url' => '/admin/affiliate-products',
            'action_text' => "Produkte hinzuf\u{00FC}gen",
            'priority' => $ok ? 'done' : 'recommended',
        ];
    }

    private function checkBranding(int $wid): array
    {
        $w = $this->db->queryOne("SELECT logo_url FROM webapps WHERE id = ?", [$wid]);
        $ok = !empty($w->logo_url);
        return [
            'key' => 'branding',
            'ok' => $ok,
            'label' => 'Branding (Logo)',
            'hint' => $ok ? 'Logo ist gesetzt.' : "Lade dein Community-Logo hoch f\u{00FC}r professionelle Wiedererkennung.",
            'action_url' => '/admin/branding',
            'action_text' => 'Branding bearbeiten',
            'priority' => $ok ? 'done' : 'recommended',
        ];
    }

    private function checkLegalPages(array $ctx): array
    {
        $wids = $this->ownerWidList($ctx);
        $placeholders = implode(',', array_fill(0, count($wids), '?'));
        $rows = $this->db->query(
            "SELECT page_type, MAX(LENGTH(content)) as content_len FROM legal_pages
             WHERE webapp_id IN ($placeholders) AND published = 1
               AND page_type IN ('" . implode("','", self::REQUIRED_LEGAL_PAGES) . "')
             GROUP BY page_type",
            $wids
        );
        $present = []; $stubs = [];
        foreach ($rows ?: [] as $r) {
            if ((int)$r->content_len >= self::MIN_LEGAL_CONTENT_LEN) $present[] = $r->page_type;
            else $stubs[] = $r->page_type;
        }
        $missing = array_values(array_diff(self::REQUIRED_LEGAL_PAGES, $present));
        $ok = empty($missing);

        $labels = ['impressum' => 'Impressum', 'datenschutz' => 'Datenschutz', 'agb' => 'AGB'];
        $stubLabels = array_map(fn($t) => $labels[$t] ?? $t, $stubs);

        $hint = "Alle Rechtstexte sind ver\u{00F6}ffentlicht.";
        if (!$ok) {
            $parts = [];
            $reallyMissing = array_diff($missing, $stubs);
            if (!empty($reallyMissing)) {
                $parts[] = 'fehlt: ' . implode(', ', array_map(fn($t) => $labels[$t] ?? $t, $reallyMissing));
            }
            if (!empty($stubLabels)) {
                $parts[] = "unvollst\u{00E4}ndig: " . implode(', ', $stubLabels);
            }
            $hint = "DSGVO-Pflicht \u{2014} " . implode(' / ', $parts) . '. Im Legal-Wizard automatisch generieren lassen.';
        }

        return [
            'key' => 'legal_pages',
            'ok' => $ok,
            'label' => 'Rechtstexte (Impressum, Datenschutz, AGB)',
            'hint' => $hint,
            'action_url' => '/admin/legal',
            'action_text' => "Rechtstexte \u{00F6}ffnen",
            'priority' => $ok ? 'done' : 'critical',
        ];
    }

    private function checkAvv(array $ctx): array
    {
        $tids = $this->ownerTidList($ctx);
        $placeholders = implode(',', array_fill(0, count($tids), '?'));
        $row = $this->db->queryOne(
            "SELECT signed_at FROM contracts
             WHERE tenant_id IN ($placeholders) AND type = 'data_processing'
               AND signed_at IS NOT NULL LIMIT 1",
            $tids
        );
        $ok = !empty($row->signed_at ?? null);
        return [
            'key' => 'avv',
            'ok' => $ok,
            'label' => 'AVV-Vertrag (Auftragsverarbeitung)',
            'hint' => $ok
                ? 'AVV ist akzeptiert (DSGVO-Audit-Trail vorhanden).'
                : "Pflicht nach Art. 28 DSGVO \u{2014} bitte den AVV-Vertrag akzeptieren.",
            'action_url' => '/admin/legal',
            'action_text' => 'AVV akzeptieren',
            'priority' => $ok ? 'done' : 'critical',
        ];
    }
}
