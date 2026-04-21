<?php
/**
 * glulando.de — Legal Builder Bridge Controller v1.0
 *
 * Brücke zwischen legal_pages (HTML-Texte) und landing_pages (Page Builder).
 *
 * POST /api/v1/admin/legal/open-in-builder/{type}
 *   - Findet oder erstellt eine landing_page mit slug = "legal-{type}"
 *   - Seed-Inhalt: aktueller legal_pages.content als HTML-Element
 *   - Gibt page_id zurück, damit Frontend zu /admin/page-builder/{id} navigieren kann
 *
 * Wenn der Admin die Seite im Builder veröffentlicht, übernimmt
 * ComplianceController::legalPage() automatisch die neue Version
 * (dort schaut er zuerst in landing_pages mit slug=legal-{type} nach).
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

        $slug  = 'legal-' . $type;
        $title = self::TITLE_MAP[$type];

        // 1) Existierende Landing Page für diesen Legal-Typ suchen
        $existing = $this->db->queryOne(
            "SELECT id FROM landing_pages WHERE webapp_id = ? AND slug = ? LIMIT 1",
            [$wid, $slug]
        );
        if ($existing && !empty($existing->id)) {
            Response::success(['id' => (int)$existing->id, 'slug' => $slug, 'title' => $title, 'created' => false]);
            return;
        }

        // 2) Seed-HTML aus legal_pages holen (eigener Text > Plattform-Default)
        $legalHtml = $this->fetchLegalHtml($wid, $type);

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

        // 4) Neue landing_page anlegen
        $newId = $this->db->insert(
            "INSERT INTO landing_pages (webapp_id, title, slug, page_type, page_data, status, publish_count, created_by, created_at)
             VALUES (?, ?, ?, 'custom', ?, 'draft', 0, ?, NOW())",
            [$wid, $title, $slug, $json, $uid]
        );

        Response::success([
            'id'      => (int)$newId,
            'slug'    => $slug,
            'title'   => $title,
            'created' => true,
        ]);
    }

    private function fetchLegalHtml(int $wid, string $type): string
    {
        // Eigener Text des Admins
        $own = $this->db->queryOne(
            "SELECT content FROM legal_pages WHERE webapp_id = ? AND page_type = ? LIMIT 1",
            [$wid, $type]
        );
        if ($own && !empty($own->content)) {
            return (string)$own->content;
        }

        // Plattform-Default
        $pf = $this->db->queryOne(
            "SELECT content FROM legal_pages WHERE webapp_id IS NULL AND page_type = ? LIMIT 1",
            [$type]
        );
        if ($pf && !empty($pf->content)) {
            return (string)$pf->content;
        }

        // Fallback-Placeholder
        $label = self::TITLE_MAP[$type] ?? ucfirst($type);
        return "<h2>{$label}</h2>\n<p>Bitte hier deinen Text einfügen.</p>";
    }
}
