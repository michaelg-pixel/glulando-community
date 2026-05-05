<?php
/**
 * glulando.de — Legal Builder Bridge Controller v1.1
 *
 * v1.1: Vererbung primary↔additional — Legal-Builder-Pages werden auf
 *       effective_webapp_id (= parent bei additional) gehalten, damit
 *       der Admin nur in einer Community pflegt und alle Communities
 *       desselben Admins automatisch dieselbe Legal-Page sehen.
 * v1.0: Brücke legal_pages (HTML-Texte) ↔ landing_pages (Page Builder)
 *
 * POST /api/v1/admin/legal/open-in-builder/{type}
 *   - Findet/erstellt landing_page mit slug = "legal-{type}" auf effective_webapp_id
 *   - Seed-Inhalt: aktueller legal_pages.content (parent zuerst, dann own, dann platform)
 *   - Gibt page_id zurück → Frontend navigiert zu /admin/page-builder/{id}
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

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * v1.1: Liefert effective_webapp_id (= parent_tenant_id bei additional, sonst self).
     * Sorgt dafuer, dass Legal-Pages je Admin geteilt werden.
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
            Response::error('Ungültiger Legal-Typ.', 422);
            return;
        }
        if (!$wid) {
            Response::error('Kein WebApp-Kontext.', 400);
            return;
        }

        $effective = $this->effectiveLegalWebappId($wid);
        $slug      = 'legal-' . $type;
        $title     = self::TITLE_MAP[$type];

        // 1) Existierende Landing Page auf effective_webapp_id (Parent bei additional)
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

        // 2) Seed-HTML aus legal_pages (parent zuerst, dann own, dann platform)
        $legalHtml = $this->fetchLegalHtml($wid, $effective, $type);

        // 3) page_data mit einem HTML-Element bauen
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

        // 4) Neue landing_page auf effective_webapp_id (Parent) anlegen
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
     * v1.1: Sucht in dieser Reihenfolge:
     *  1) legal_pages auf effective_webapp_id (Parent bei additional)
     *  2) legal_pages auf own webapp_id (Backward-Compat fuer alte Daten auf additional)
     *  3) Plattform-Default (webapp_id IS NULL)
     *  4) Placeholder
     */
    private function fetchLegalHtml(int $wid, int $effective, string $type): string
    {
        // 1) Parent zuerst
        if ($effective > 0) {
            $row = $this->db->queryOne(
                "SELECT content FROM legal_pages WHERE webapp_id = ? AND page_type = ? LIMIT 1",
                [$effective, $type]
            );
            if ($row && !empty($row->content)) return (string)$row->content;
        }

        // 2) Own (Backward-Compat)
        if ($wid > 0 && $wid !== $effective) {
            $row = $this->db->queryOne(
                "SELECT content FROM legal_pages WHERE webapp_id = ? AND page_type = ? LIMIT 1",
                [$wid, $type]
            );
            if ($row && !empty($row->content)) return (string)$row->content;
        }

        // 3) Plattform-Default
        $pf = $this->db->queryOne(
            "SELECT content FROM legal_pages WHERE webapp_id IS NULL AND page_type = ? LIMIT 1",
            [$type]
        );
        if ($pf && !empty($pf->content)) return (string)$pf->content;

        // 4) Fallback-Placeholder
        $label = self::TITLE_MAP[$type] ?? ucfirst($type);
        return "<h2>{$label}</h2>\n<p>Bitte hier deinen Text einfügen.</p>";
    }
}
