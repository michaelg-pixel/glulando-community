<?php
/**
 * glulando.de — Legal Builder Bridge Controller v1.2
 *
 * v1.2 11.05.2026: Platform-Fallback (webapp_id IS NULL) im Seed-Lookup ENTFERNT.
 *       Frische Tenants bekamen sonst Michaels Plattform-Impressum/AGB als Seed
 *       (Adresse "Maerkische Allee 198, 12679 Berlin") — DSGVO-Problem, weil der
 *       Kunde die Texte versehentlich uebernommen haben koennte. Jetzt:
 *       parent → own → Placeholder. Keine Plattform-Daten mehr im neuen Tenant.
 * v1.1: Vererbung primary <-> additional — Legal-Builder-Pages werden auf
 *       effective_webapp_id (= parent bei additional) gehalten, damit
 *       der Admin nur in einer Community pflegt und alle Communities
 *       desselben Admins automatisch dieselbe Legal-Page sehen.
 * v1.0: Bruecke legal_pages (HTML-Texte) <-> landing_pages (Page Builder)
 *
 * POST /api/v1/admin/legal/open-in-builder/{type}
 *   - Findet/erstellt landing_page mit slug = "legal-{type}" auf effective_webapp_id
 *   - Seed-Inhalt: legal_pages.content (parent zuerst, dann own, sonst Placeholder)
 *   - Gibt page_id zurueck → Frontend navigiert zu /admin/page-builder/{id}
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class LegalBuilderBridgeController
{
    private Database $db;

    private const VALID_TYPES = ['impressum', 'datenschutz', 'agb', 'widerrufsbelehrung'];

    private const TITLE_MAP = [
        'impressum'         => 'Impressum',
        'datenschutz'       => 'Datenschutz',
        'agb'               => 'AGB',
        'widerrufsbelehrung'=> 'Widerrufsbelehrung',
    ];

    private const PLACEHOLDER_HINT = [
        'impressum' => 'Bitte fuelle dein Impressum aus. Klicke unter "Admin → Rechtstexte" auf den Legal-Generator, um automatisch einen DSGVO-konformen Entwurf erzeugen zu lassen.',
        'datenschutz' => 'Bitte fuelle deine Datenschutzerklaerung aus. Nutze den Legal-Generator unter "Admin → Rechtstexte" fuer einen automatisch erzeugten DSGVO-konformen Entwurf.',
        'agb' => 'Bitte fuelle deine AGB aus. Nutze den Legal-Generator unter "Admin → Rechtstexte" fuer einen automatisch erzeugten Entwurf.',
        'widerrufsbelehrung' => 'Bitte fuelle deine Widerrufsbelehrung aus. Nutze den Legal-Generator unter "Admin → Rechtstexte".',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * v1.1: Liefert effective_webapp_id (= parent_tenant_id bei additional, sonst self).
     */
    private function effectiveLegalWebappId(int $webappId): int
    {
        if ($webappId <= 0) return $webappId;
        $t = $this->db->queryOne(
            "SELECT tenant_type, parent_tenant_id FROM tenants WHERE id = ? LIMIT 1",
            [$webappId]
        );
        if ($t && ($t->tenant_type ?? null) === 'additional' && !empty($t->parent_tenant_id)) {
            return (int)$t->parent_tenant_id;
        }
        return $webappId;
    }

    public function openLegal(array $params = []): void
    {
        $wid  = (int)($GLOBALS['webapp_id'] ?? 0);
        $uid  = (int)($GLOBALS['auth_user']->sub ?? 0);
        $type = strtolower(trim((string)($params['type'] ?? '')));

        if (!in_array($type, self::VALID_TYPES, true)) {
            Response::error('Ungueltiger Legal-Typ.', 422);
            return;
        }
        if (!$wid) {
            Response::error('Kein WebApp-Kontext.', 400);
            return;
        }

        $effective = $this->effectiveLegalWebappId($wid);
        $slug      = 'legal-' . $type;
        $title     = self::TITLE_MAP[$type];

        $existing = $this->db->queryOne(
            "SELECT id FROM landing_pages WHERE webapp_id = ? AND slug = ? LIMIT 1",
            [$effective, $slug]
        );
        if ($existing && !empty($existing->id)) {
            Response::success([
                'id' => (int)$existing->id, 'slug' => $slug, 'title' => $title,
                'created' => false, 'effective_webapp_id' => $effective,
                'shared_across_communities' => ($effective !== $wid),
            ]);
            return;
        }

        $legalHtml = $this->fetchLegalHtml($wid, $effective, $type);

        $pageData = [
            'sections' => [[
                'id'      => 's_' . substr(md5(microtime()), 0, 6),
                'bg'      => '#ffffff',
                'padding' => '60px 0',
                'columns' => [[
                    'id'       => 'c_' . substr(md5(microtime() . '1'), 0, 6),
                    'width'    => '1',
                    'elements' => [[
                        'id'      => 'e_' . substr(md5(microtime() . '2'), 0, 6),
                        'type'    => 'html',
                        'content' => ['html' => $legalHtml],
                        'styles'  => [],
                    ]],
                ]],
            ]],
            'globalStyles' => [
                'fontFamily'   => 'Inter',
                'primaryColor' => '#1E40AF',
                'bgColor'      => '#ffffff',
                'textColor'    => '#1f2937',
                'footer'       => [
                    'layout'        => 'inline',
                    'bgColor'       => 'transparent',
                    'textColor'     => '#6B7280',
                    'borderTop'     => '1px solid #E5E7EB',
                    'fontSize'      => 12,
                    'padding'       => 12,
                    'columns'       => 1,
                    'showPowered'   => false,
                    'copyrightText' => '© {year}',
                    'links'         => [],
                    'social'        => [],
                    'about'         => [],
                ],
            ],
        ];
        $json = json_encode($pageData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $newId = $this->db->insert(
            "INSERT INTO landing_pages (webapp_id, title, slug, page_type, page_data, status, publish_count, created_by, created_at)
             VALUES (?, ?, ?, 'custom', ?, 'draft', 0, ?, NOW())",
            [$effective, $title, $slug, $json, $uid]
        );

        Response::success([
            'id'      => (int)$newId,
            'slug'    => $slug,
            'title'   => $title,
            'created' => true,
            'effective_webapp_id' => $effective,
            'shared_across_communities' => ($effective !== $wid),
        ]);
    }

    /**
     * v1.2: Sucht in dieser Reihenfolge:
     *  1) legal_pages auf effective_webapp_id (Parent bei additional)
     *  2) legal_pages auf own webapp_id (Backward-Compat fuer alte Daten auf additional)
     *  3) Placeholder mit Hinweis auf Legal-Generator
     *
     * v1.2 ENTFERNT: Schritt 3 alt (Plattform-Default webapp_id IS NULL) — DSGVO-Risiko,
     * weil neue Tenants Michaels Plattform-Texte versehentlich uebernommen haben.
     */
    private function fetchLegalHtml(int $wid, int $effective, string $type): string
    {
        // 1) Parent zuerst (bei additional Tenant)
        if ($effective > 0) {
            $row = $this->db->queryOne(
                "SELECT content FROM legal_pages WHERE webapp_id = ? AND page_type = ? LIMIT 1",
                [$effective, $type]
            );
            if ($row && !empty($row->content)) return (string)$row->content;
        }

        // 2) Own (Backward-Compat fuer alte Daten)
        if ($wid > 0 && $wid !== $effective) {
            $row = $this->db->queryOne(
                "SELECT content FROM legal_pages WHERE webapp_id = ? AND page_type = ? LIMIT 1",
                [$wid, $type]
            );
            if ($row && !empty($row->content)) return (string)$row->content;
        }

        // 3) Placeholder — KEIN Plattform-Fallback mehr (DSGVO-konforme Trennung)
        $label = self::TITLE_MAP[$type] ?? ucfirst($type);
        $hint  = self::PLACEHOLDER_HINT[$type] ?? 'Bitte fuelle diesen Rechtstext aus.';
        return "<h2>{$label}</h2>\n<p><em>{$hint}</em></p>\n<p>Pfad: <strong>Admin &rarr; Rechtstexte</strong></p>";
    }
}
