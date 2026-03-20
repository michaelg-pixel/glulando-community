<?php
/**
 * FunnelTemplateService v1.0
 * Erstellt fertige Steps + Connections + Landing Pages fuer Vorlagen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelTemplateService
{
    private Database $db;

    // Step-Typen die eine Landing Page bekommen
    private const PAGE_TYPES = [
        'optin' => 'optin', 'vsl' => 'vsl_page', 'salespage' => 'salespage',
        'thankyou' => 'thankyou', 'downsell' => 'salespage',
        'checkout' => 'funnel', 'upsell' => 'funnel',
    ];

    // Template-Definitionen: Steps mit Positionen + Connection-Map
    private const TEMPLATES = [
        'webinar' => [
            'steps' => [
                ['type' => 'optin',          'title' => 'Webinar Anmeldung',  'x' => 60,  'y' => 120],
                ['type' => 'webinar',         'title' => 'Webinar',            'x' => 300, 'y' => 120],
                ['type' => 'salespage',       'title' => 'Salespage',          'x' => 540, 'y' => 120],
                ['type' => 'checkout',        'title' => 'Checkout',           'x' => 780, 'y' => 120],
                ['type' => 'thankyou',        'title' => 'Danke + Bonus',      'x' => 640, 'y' => 300],
                ['type' => 'email_sequence',  'title' => 'Follow-up E-Mails',  'x' => 100, 'y' => 300],
            ],
            'conns' => [[0,1],[1,2],[2,3],[3,4],[0,5]],
        ],
        'vsl' => [
            'steps' => [
                ['type' => 'vsl',        'title' => 'VSL Landing',      'x' => 60,  'y' => 120],
                ['type' => 'optin',      'title' => 'Opt-in',           'x' => 300, 'y' => 120],
                ['type' => 'call_booking','title' => 'Call-Buchung',    'x' => 540, 'y' => 60],
                ['type' => 'phone_call', 'title' => 'KI-Anruf',        'x' => 540, 'y' => 220],
                ['type' => 'checkout',   'title' => 'Checkout',         'x' => 780, 'y' => 120],
                ['type' => 'upsell',     'title' => 'Upsell',           'x' => 1020,'y' => 120],
            ],
            'conns' => [[0,1],[1,2],[1,3],[2,4],[3,4],[4,5]],
        ],
        'course' => [
            'steps' => [
                ['type' => 'optin',          'title' => 'Freebie Opt-in',    'x' => 60,  'y' => 120],
                ['type' => 'email_sequence',  'title' => 'Nurture-Mails',    'x' => 300, 'y' => 120],
                ['type' => 'salespage',       'title' => 'Kurs-Salespage',   'x' => 540, 'y' => 120],
                ['type' => 'checkout',        'title' => 'Checkout',          'x' => 780, 'y' => 120],
                ['type' => 'thankyou',        'title' => 'Kurs-Zugang',      'x' => 1020,'y' => 120],
            ],
            'conns' => [[0,1],[1,2],[2,3],[3,4]],
        ],
        'optin' => [
            'steps' => [
                ['type' => 'optin',          'title' => 'Lead-Magnet',       'x' => 60,  'y' => 120],
                ['type' => 'thankyou',       'title' => 'Danke + Download',  'x' => 300, 'y' => 120],
                ['type' => 'email_sequence',  'title' => 'Follow-up Serie',  'x' => 540, 'y' => 120],
                ['type' => 'push',           'title' => 'Push Erinnerung',   'x' => 540, 'y' => 280],
            ],
            'conns' => [[0,1],[1,2],[1,3]],
        ],
        'challenge' => [
            'steps' => [
                ['type' => 'optin',          'title' => 'Challenge-Anmeldung', 'x' => 60,  'y' => 120],
                ['type' => 'email_sequence',  'title' => 'Tag 1-5 Mails',     'x' => 300, 'y' => 60],
                ['type' => 'push',           'title' => 'Daily Push',          'x' => 300, 'y' => 220],
                ['type' => 'salespage',       'title' => 'Abschluss-Salespage','x' => 540, 'y' => 120],
                ['type' => 'checkout',        'title' => 'Checkout',           'x' => 780, 'y' => 120],
            ],
            'conns' => [[0,1],[0,2],[1,3],[2,3],[3,4]],
        ],
        'tripwire' => [
            'steps' => [
                ['type' => 'optin',      'title' => 'Opt-in',          'x' => 60,  'y' => 120],
                ['type' => 'checkout',   'title' => 'Tripwire (7-47 EUR)', 'x' => 300, 'y' => 120],
                ['type' => 'upsell',     'title' => 'Upsell',          'x' => 540, 'y' => 60],
                ['type' => 'downsell',   'title' => 'Downsell',        'x' => 540, 'y' => 240],
                ['type' => 'thankyou',   'title' => 'Danke',           'x' => 780, 'y' => 120],
            ],
            'conns' => [[0,1],[1,2],[1,3],[2,4],[3,4]],
        ],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Erstellt alle Steps + Connections + Landing Pages fuer ein Template.
     */
    public function applyTemplate(int $funnelId, string $templateType, int $webappId, int $userId): int
    {
        $tpl = self::TEMPLATES[$templateType] ?? null;
        if (!$tpl) return 0;

        $stepIds = [];

        // Steps erstellen
        foreach ($tpl['steps'] as $idx => $s) {
            $stepId = $this->db->insert(
                "INSERT INTO funnel_steps (funnel_id, title, step_type, step_order, config, canvas_x, canvas_y)
                 VALUES (?, ?, ?, ?, '{}', ?, ?)",
                [$funnelId, $s['title'], $s['type'], $idx + 1, $s['x'], $s['y']]
            );
            $stepIds[] = $stepId;

            // Landing Page automatisch erstellen fuer Seiten-Nodes
            if (isset(self::PAGE_TYPES[$s['type']])) {
                $this->createPage($funnelId, $stepId, $s['title'], $s['type'], $webappId, $userId);
            }
        }

        // Connections erstellen
        foreach ($tpl['conns'] as $c) {
            $fromIdx = $c[0];
            $toIdx = $c[1];
            if (isset($stepIds[$fromIdx], $stepIds[$toIdx])) {
                $this->db->insert(
                    "INSERT INTO funnel_connections (funnel_id, from_step_id, to_step_id, condition_type)
                     VALUES (?, ?, ?, 'default')",
                    [$funnelId, $stepIds[$fromIdx], $stepIds[$toIdx]]
                );
            }
        }

        return count($stepIds);
    }

    private function createPage(int $funnelId, int $stepId, string $title, string $stepType, int $webappId, int $userId): void
    {
        $pageType = self::PAGE_TYPES[$stepType] ?? 'custom';
        $slug = $this->generateSlug($title, $webappId);

        $pageData = json_encode([
            'globalStyles' => ['maxWidth' => 'full', 'font' => 'system', 'bgColor' => '#ffffff', 'textColor' => '#1e293b'],
            'sections' => [['id' => 'hero_' . time() . '_' . $stepId, 'type' => 'headline', 'content' => $title, 'settings' => ['size' => '2xl', 'align' => 'center']]],
        ]);

        try {
            $pageId = $this->db->insert(
                "INSERT INTO landing_pages (webapp_id, title, slug, page_type, page_data, status, funnel_id, funnel_step_id, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, 'draft', ?, ?, ?, NOW())",
                [$webappId, $title, $slug, $pageType, $pageData, $funnelId, $stepId, $userId]
            );
            $this->db->execute("UPDATE funnel_steps SET linked_page_id = ? WHERE id = ?", [$pageId, $stepId]);
        } catch (\Throwable $e) {
            error_log("FunnelTemplate createPage: " . $e->getMessage());
        }
    }

    private function generateSlug(string $title, int $webappId): string
    {
        $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $title), '-'));
        if (empty($base)) $base = 'page';
        $slug = $base;
        $i = 1;
        while ($this->db->queryOne("SELECT id FROM landing_pages WHERE slug = ? AND webapp_id = ?", [$slug, $webappId])) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }
}
