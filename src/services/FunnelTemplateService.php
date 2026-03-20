<?php
/**
 * FunnelTemplateService v1.1
 * v1.1: Rich page_data via FunnelPageTemplates, Nische+Preis durchreichen
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelTemplateService
{
    private Database $db;

    private const PAGE_TYPES = [
        'optin' => 'optin', 'vsl' => 'vsl_page', 'salespage' => 'salespage',
        'thankyou' => 'thankyou', 'downsell' => 'salespage',
        'checkout' => 'funnel', 'upsell' => 'funnel',
    ];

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
                ['type' => 'optin',      'title' => 'Opt-in',             'x' => 60,  'y' => 120],
                ['type' => 'checkout',   'title' => 'Tripwire (7-47 EUR)','x' => 300, 'y' => 120],
                ['type' => 'upsell',     'title' => 'Upsell',             'x' => 540, 'y' => 60],
                ['type' => 'downsell',   'title' => 'Downsell',           'x' => 540, 'y' => 240],
                ['type' => 'thankyou',   'title' => 'Danke',              'x' => 780, 'y' => 120],
            ],
            'conns' => [[0,1],[1,2],[1,3],[2,4],[3,4]],
        ],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function applyTemplate(int $funnelId, string $templateType, int $webappId, int $userId, string $niche = '', string $price = '297'): int
    {
        $tpl = self::TEMPLATES[$templateType] ?? null;
        if (!$tpl) return 0;

        $stepIds = [];
        foreach ($tpl['steps'] as $idx => $s) {
            $stepId = $this->db->insert(
                "INSERT INTO funnel_steps (funnel_id, title, step_type, step_order, config, canvas_x, canvas_y)
                 VALUES (?, ?, ?, ?, '{}', ?, ?)",
                [$funnelId, $s['title'], $s['type'], $idx + 1, $s['x'], $s['y']]
            );
            $stepIds[] = $stepId;

            if (isset(self::PAGE_TYPES[$s['type']])) {
                $this->createRichPage($funnelId, $stepId, $s['title'], $s['type'], $webappId, $userId, $niche, $price);
            }
        }

        foreach ($tpl['conns'] as $c) {
            if (isset($stepIds[$c[0]], $stepIds[$c[1]])) {
                $this->db->insert(
                    "INSERT INTO funnel_connections (funnel_id, from_step_id, to_step_id, condition_type)
                     VALUES (?, ?, ?, 'default')",
                    [$funnelId, $stepIds[$c[0]], $stepIds[$c[1]]]
                );
            }
        }

        // Credits abziehen (3 Basis + 2 pro Seiten-Step)
        $this->deductCredits($webappId, $userId, count($stepIds));

        return count($stepIds);
    }

    private function createRichPage(int $funnelId, int $stepId, string $title, string $stepType, int $webappId, int $userId, string $niche, string $price): void
    {
        $pageType = self::PAGE_TYPES[$stepType] ?? 'custom';
        $slug = $this->generateSlug($title, $webappId);

        // Rich page_data von FunnelPageTemplates
        $pageData = FunnelPageTemplates::generate($stepType, $niche, $title, $price);

        try {
            $pageId = $this->db->insert(
                "INSERT INTO landing_pages (webapp_id, title, slug, page_type, page_data, status, funnel_id, funnel_step_id, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, 'draft', ?, ?, ?, NOW())",
                [$webappId, $title, $slug, $pageType, $pageData, $funnelId, $stepId, $userId]
            );
            $this->db->execute("UPDATE funnel_steps SET linked_page_id = ? WHERE id = ?", [$pageId, $stepId]);
        } catch (\Throwable $e) {
            error_log("FunnelTemplate createRichPage: " . $e->getMessage());
        }
    }

    private function deductCredits(int $webappId, int $userId, int $stepCount): void
    {
        $credits = 3 + ($stepCount * 2); // Basis + pro Step
        try {
            $this->db->execute(
                "UPDATE webapp_credits SET balance = GREATEST(0, balance - ?) WHERE webapp_id = ?",
                [$credits, $webappId]
            );
            $this->db->insert(
                "INSERT INTO credit_transactions (webapp_id, user_id, amount, type, description, created_at)
                 VALUES (?, ?, ?, 'debit', ?, NOW())",
                [$webappId, $userId, -$credits, "Funnel-Vorlage erstellt ({$stepCount} Steps)"]
            );
        } catch (\Throwable $e) {
            error_log("FunnelTemplate deductCredits: " . $e->getMessage());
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
