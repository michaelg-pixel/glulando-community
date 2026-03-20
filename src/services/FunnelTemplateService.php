<?php
/**
 * FunnelTemplateService v2.1
 * v2.1: Split-Test IMMER an Position 0, breitere Canvas-Abstände (240px gap)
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

    // X-Positionen: 60, 320, 580, 840, 1100, 1360, 1620 (gap ~260px)
    // Y-Positionen: Hauptlinie 160, oben 60, unten 320
    private const TEMPLATES = [
        'webinar' => [
            'steps' => [
                ['type' => 'split_test',     'title' => 'A/B Anmeldeseite',   'x' => 60,   'y' => 160],
                ['type' => 'optin',          'title' => 'Webinar Anmeldung',  'x' => 340,  'y' => 60],
                ['type' => 'optin',          'title' => 'Anmeldung Var. B',   'x' => 340,  'y' => 300],
                ['type' => 'webinar',        'title' => 'Webinar',            'x' => 620,  'y' => 160],
                ['type' => 'salespage',      'title' => 'Salespage',          'x' => 900,  'y' => 160],
                ['type' => 'checkout',       'title' => 'Checkout',           'x' => 1180, 'y' => 160],
                ['type' => 'thankyou',       'title' => 'Danke + Bonus',      'x' => 1180, 'y' => 360],
                ['type' => 'email_sequence', 'title' => 'Follow-up E-Mails',  'x' => 620,  'y' => 360],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[3,4],[4,5],[5,6],[3,7]],
            'splits' => [0],
        ],
        'vsl' => [
            'steps' => [
                ['type' => 'split_test',  'title' => 'A/B VSL-Hook',    'x' => 60,   'y' => 160],
                ['type' => 'vsl',         'title' => 'VSL Landing A',   'x' => 340,  'y' => 60],
                ['type' => 'vsl',         'title' => 'VSL Landing B',   'x' => 340,  'y' => 300],
                ['type' => 'optin',       'title' => 'Opt-in',          'x' => 620,  'y' => 160],
                ['type' => 'call_booking','title' => 'Call-Buchung',    'x' => 900,  'y' => 60],
                ['type' => 'phone_call',  'title' => 'KI-Anruf',       'x' => 900,  'y' => 300],
                ['type' => 'checkout',    'title' => 'Checkout',        'x' => 1180, 'y' => 160],
                ['type' => 'upsell',      'title' => 'Upsell',         'x' => 1460, 'y' => 160],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[3,4],[3,5],[4,6],[5,6],[6,7]],
            'splits' => [0],
        ],
        'course' => [
            'steps' => [
                ['type' => 'split_test',     'title' => 'A/B Freebie',       'x' => 60,   'y' => 160],
                ['type' => 'optin',          'title' => 'Freebie Opt-in A',  'x' => 340,  'y' => 60],
                ['type' => 'optin',          'title' => 'Freebie Opt-in B',  'x' => 340,  'y' => 300],
                ['type' => 'salespage',      'title' => 'Kurs-Salespage',    'x' => 620,  'y' => 160],
                ['type' => 'checkout',       'title' => 'Checkout',          'x' => 900,  'y' => 160],
                ['type' => 'thankyou',       'title' => 'Kurs-Zugang',      'x' => 1180, 'y' => 160],
                ['type' => 'email_sequence', 'title' => 'Nurture-Mails',    'x' => 620,  'y' => 360],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[3,4],[4,5],[3,6]],
            'splits' => [0],
        ],
        'optin' => [
            'steps' => [
                ['type' => 'split_test',     'title' => 'A/B Opt-in',       'x' => 60,   'y' => 160],
                ['type' => 'optin',          'title' => 'Lead-Magnet A',    'x' => 340,  'y' => 60],
                ['type' => 'optin',          'title' => 'Lead-Magnet B',    'x' => 340,  'y' => 300],
                ['type' => 'thankyou',       'title' => 'Danke + Download', 'x' => 620,  'y' => 160],
                ['type' => 'email_sequence', 'title' => 'Follow-up Serie',  'x' => 900,  'y' => 160],
                ['type' => 'push',           'title' => 'Push Erinnerung',  'x' => 900,  'y' => 360],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[3,4],[3,5]],
            'splits' => [0],
        ],
        'challenge' => [
            'steps' => [
                ['type' => 'split_test',     'title' => 'A/B Anmeldeseite',    'x' => 60,   'y' => 160],
                ['type' => 'optin',          'title' => 'Challenge-Anm. A',    'x' => 340,  'y' => 60],
                ['type' => 'optin',          'title' => 'Challenge-Anm. B',    'x' => 340,  'y' => 300],
                ['type' => 'email_sequence', 'title' => 'Tag 1-5 Mails',       'x' => 620,  'y' => 60],
                ['type' => 'push',           'title' => 'Daily Push',           'x' => 620,  'y' => 300],
                ['type' => 'salespage',      'title' => 'Abschluss-Salespage',  'x' => 900,  'y' => 160],
                ['type' => 'checkout',       'title' => 'Checkout',             'x' => 1180, 'y' => 160],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[1,4],[2,4],[3,5],[4,5],[5,6]],
            'splits' => [0],
        ],
        'tripwire' => [
            'steps' => [
                ['type' => 'split_test', 'title' => 'A/B Tripwire',        'x' => 60,   'y' => 160],
                ['type' => 'optin',      'title' => 'Opt-in A',            'x' => 340,  'y' => 60],
                ['type' => 'optin',      'title' => 'Opt-in B',            'x' => 340,  'y' => 300],
                ['type' => 'checkout',   'title' => 'Tripwire (7-47 EUR)', 'x' => 620,  'y' => 160],
                ['type' => 'upsell',     'title' => 'Upsell',              'x' => 900,  'y' => 60],
                ['type' => 'downsell',   'title' => 'Downsell',            'x' => 900,  'y' => 300],
                ['type' => 'thankyou',   'title' => 'Danke',               'x' => 1180, 'y' => 160],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[3,4],[3,5],[4,6],[5,6]],
            'splits' => [0],
        ],
        'coaching' => [
            'steps' => [
                ['type' => 'split_test',     'title' => 'A/B Salespage',       'x' => 60,   'y' => 160],
                ['type' => 'salespage',      'title' => 'Coaching Sales A',    'x' => 340,  'y' => 60],
                ['type' => 'salespage',      'title' => 'Coaching Sales B',    'x' => 340,  'y' => 300],
                ['type' => 'call_booking',   'title' => 'Termin buchen',       'x' => 620,  'y' => 160],
                ['type' => 'phone_call',     'title' => 'KI-Vorab-Call',       'x' => 900,  'y' => 60],
                ['type' => 'email_sequence', 'title' => 'Erinnerung',          'x' => 900,  'y' => 300],
                ['type' => 'thankyou',       'title' => 'Danke + Vorbereitung','x' => 1180, 'y' => 160],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[3,4],[3,5],[4,6],[5,6]],
            'splits' => [0],
        ],
        'highticket' => [
            'steps' => [
                ['type' => 'split_test', 'title' => 'A/B Einstieg',    'x' => 60,   'y' => 160],
                ['type' => 'optin',      'title' => 'Opt-in A',        'x' => 340,  'y' => 60],
                ['type' => 'optin',      'title' => 'Opt-in B',        'x' => 340,  'y' => 300],
                ['type' => 'vsl',        'title' => 'VSL',             'x' => 620,  'y' => 160],
                ['type' => 'call_booking','title' => 'Call buchen',    'x' => 900,  'y' => 60],
                ['type' => 'phone_call', 'title' => 'Closer-Call',    'x' => 900,  'y' => 300],
                ['type' => 'checkout',   'title' => 'Checkout',        'x' => 1180, 'y' => 160],
                ['type' => 'upsell',     'title' => 'Upsell',          'x' => 1460, 'y' => 60],
                ['type' => 'downsell',   'title' => 'Downsell',        'x' => 1460, 'y' => 300],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[3,4],[3,5],[4,6],[5,6],[6,7],[6,8]],
            'splits' => [0],
        ],
        'membership' => [
            'steps' => [
                ['type' => 'split_test',     'title' => 'A/B Gratis-Angebot', 'x' => 60,   'y' => 160],
                ['type' => 'optin',          'title' => 'Gratis-Content A',   'x' => 340,  'y' => 60],
                ['type' => 'optin',          'title' => 'Gratis-Content B',   'x' => 340,  'y' => 300],
                ['type' => 'salespage',      'title' => '7-Tage Trial',       'x' => 620,  'y' => 160],
                ['type' => 'checkout',       'title' => 'Membership Checkout','x' => 900,  'y' => 160],
                ['type' => 'email_sequence', 'title' => 'Onboarding-Mails',  'x' => 1180, 'y' => 60],
                ['type' => 'push',           'title' => 'Engagement Push',    'x' => 1180, 'y' => 300],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[3,4],[4,5],[4,6]],
            'splits' => [0],
        ],
        'launch' => [
            'steps' => [
                ['type' => 'split_test',     'title' => 'A/B Warteliste',     'x' => 60,   'y' => 160],
                ['type' => 'optin',          'title' => 'Warteliste A',       'x' => 340,  'y' => 60],
                ['type' => 'optin',          'title' => 'Warteliste B',       'x' => 340,  'y' => 300],
                ['type' => 'email_sequence', 'title' => 'Launch-Sequenz',     'x' => 620,  'y' => 60],
                ['type' => 'push',           'title' => 'Push Countdown',     'x' => 620,  'y' => 300],
                ['type' => 'salespage',      'title' => 'Salespage',          'x' => 900,  'y' => 160],
                ['type' => 'checkout',       'title' => 'Checkout',           'x' => 1180, 'y' => 160],
                ['type' => 'upsell',         'title' => 'Upsell',            'x' => 1460, 'y' => 60],
                ['type' => 'thankyou',       'title' => 'Willkommen',         'x' => 1460, 'y' => 300],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[1,4],[2,4],[3,5],[4,5],[5,6],[6,7],[6,8]],
            'splits' => [0],
        ],
        'replay' => [
            'steps' => [
                ['type' => 'split_test',     'title' => 'A/B Opt-in',      'x' => 60,   'y' => 160],
                ['type' => 'optin',          'title' => 'Opt-in A',        'x' => 340,  'y' => 60],
                ['type' => 'optin',          'title' => 'Opt-in B',        'x' => 340,  'y' => 300],
                ['type' => 'salespage',      'title' => 'Replay-Seite',    'x' => 620,  'y' => 160],
                ['type' => 'checkout',       'title' => 'Checkout',         'x' => 900,  'y' => 160],
                ['type' => 'upsell',         'title' => 'Upsell',          'x' => 1180, 'y' => 60],
                ['type' => 'downsell',       'title' => 'Downsell',        'x' => 1180, 'y' => 300],
                ['type' => 'email_sequence', 'title' => 'Nachfass',        'x' => 900,  'y' => 360],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[3,4],[4,5],[4,6],[3,7]],
            'splits' => [0],
        ],
        'application' => [
            'steps' => [
                ['type' => 'split_test',     'title' => 'A/B Salespage',   'x' => 60,   'y' => 160],
                ['type' => 'salespage',      'title' => 'Salespage A',     'x' => 340,  'y' => 60],
                ['type' => 'salespage',      'title' => 'Salespage B',     'x' => 340,  'y' => 300],
                ['type' => 'optin',          'title' => 'Bewerbung',       'x' => 620,  'y' => 160],
                ['type' => 'condition',      'title' => 'KI-Scoring',     'x' => 900,  'y' => 160],
                ['type' => 'call_booking',   'title' => 'Termin buchen',  'x' => 1180, 'y' => 60],
                ['type' => 'phone_call',     'title' => 'Erstgespraech',  'x' => 1180, 'y' => 300],
                ['type' => 'email_sequence', 'title' => 'Follow-up',      'x' => 900,  'y' => 360],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[3,4],[4,5],[4,6],[4,7]],
            'splits' => [0],
        ],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function applyTemplate(int $funnelId, string $tplType, int $wid, int $userId, string $niche = '', string $price = '297'): int
    {
        $tpl = self::TEMPLATES[$tplType] ?? null;
        if (!$tpl) return 0;

        $this->ensureVariantColumn();
        $stepIds = [];
        foreach ($tpl['steps'] as $idx => $s) {
            $stepId = $this->db->insert(
                "INSERT INTO funnel_steps (funnel_id, title, step_type, step_order, config, canvas_x, canvas_y) VALUES (?, ?, ?, ?, '{}', ?, ?)",
                [$funnelId, $s['title'], $s['type'], $idx + 1, $s['x'], $s['y']]
            );
            $stepIds[] = $stepId;
            if (isset(self::PAGE_TYPES[$s['type']])) {
                $this->createRichPage($funnelId, $stepId, $s['title'], $s['type'], $wid, $userId, $niche, $price);
            }
        }

        foreach ($tpl['conns'] as $c) {
            if (isset($stepIds[$c[0]], $stepIds[$c[1]])) {
                $variant = $c[2] ?? null;
                $this->db->insert(
                    "INSERT INTO funnel_connections (funnel_id, from_step_id, to_step_id, condition_type, variant) VALUES (?, ?, ?, 'default', ?)",
                    [$funnelId, $stepIds[$c[0]], $stepIds[$c[1]], $variant]
                );
            }
        }

        foreach (($tpl['splits'] ?? []) as $splitIdx) {
            if (isset($stepIds[$splitIdx])) {
                try {
                    $this->db->insert(
                        "INSERT INTO funnel_split_tests (step_id, variant_a_title, variant_b_title, traffic_split_a, status, winner) VALUES (?, 'Variante A', 'Variante B', 50, 'running', 'none')",
                        [$stepIds[$splitIdx]]
                    );
                } catch (\Throwable $e) {}
            }
        }

        $this->deductCredits($wid, $userId, count($stepIds));
        return count($stepIds);
    }

    private function createRichPage(int $funnelId, int $stepId, string $title, string $stepType, int $wid, int $userId, string $niche, string $price): void
    {
        $pageType = self::PAGE_TYPES[$stepType] ?? 'custom';
        $slug = $this->generateSlug($title, $wid);
        $pageData = FunnelPageTemplates::generate($stepType, $niche, $title, $price);
        try {
            $pageId = $this->db->insert(
                "INSERT INTO landing_pages (webapp_id, title, slug, page_type, page_data, status, funnel_id, funnel_step_id, created_by, created_at) VALUES (?, ?, ?, ?, ?, 'draft', ?, ?, ?, NOW())",
                [$wid, $title, $slug, $pageType, $pageData, $funnelId, $stepId, $userId]
            );
            $this->db->execute("UPDATE funnel_steps SET linked_page_id = ? WHERE id = ?", [$pageId, $stepId]);
        } catch (\Throwable $e) {
            error_log("FunnelTemplate createRichPage: " . $e->getMessage());
        }
    }

    private function deductCredits(int $wid, int $userId, int $stepCount): void
    {
        $amount = 3 + ($stepCount * 2);
        try {
            $this->db->execute("UPDATE webapp_credits SET balance = GREATEST(0, balance - ?) WHERE webapp_id = ?", [$amount, $wid]);
            $this->db->insert(
                "INSERT INTO credit_transactions (webapp_id, user_id, amount, type, feature_key, description, created_at) VALUES (?, ?, ?, 'debit', 'funnel_template_create', ?, NOW())",
                [$wid, $userId, -$amount, "Funnel-Vorlage ({$stepCount} Steps)"]
            );
        } catch (\Throwable $e) { error_log("FunnelTemplate deductCredits: " . $e->getMessage()); }
    }

    private function ensureVariantColumn(): void
    {
        static $done = false;
        if ($done) return;
        try {
            $col = $this->db->queryOne("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'funnel_connections' AND COLUMN_NAME = 'variant'");
            if (!$col) {
                $this->db->execute("ALTER TABLE funnel_connections ADD COLUMN variant ENUM('a','b') NULL DEFAULT NULL");
            }
        } catch (\Throwable $e) {}
        $done = true;
    }

    private function generateSlug(string $title, int $wid): string
    {
        $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $title), '-'));
        if (empty($base)) $base = 'page';
        $slug = $base; $i = 1;
        while ($this->db->queryOne("SELECT id FROM landing_pages WHERE slug = ? AND webapp_id = ?", [$slug, $wid])) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }
}
