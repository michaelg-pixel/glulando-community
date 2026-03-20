<?php
/**
 * FunnelTemplateService v2.0
 * v2.0: 12 Templates mit Split-Test, variant-Connections, neue Node-Typen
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

    // Connections: [from, to] oder [from, to, 'a'|'b'] fuer Split-Test variant
    private const TEMPLATES = [
        'webinar' => [
            'steps' => [
                ['type' => 'optin',          'title' => 'Webinar Anmeldung',  'x' => 60,  'y' => 140],
                ['type' => 'split_test',     'title' => 'A/B Anmeldeseite',   'x' => 280, 'y' => 140],
                ['type' => 'webinar',        'title' => 'Webinar',            'x' => 500, 'y' => 80],
                ['type' => 'salespage',      'title' => 'Salespage',          'x' => 720, 'y' => 140],
                ['type' => 'checkout',       'title' => 'Checkout',           'x' => 940, 'y' => 140],
                ['type' => 'thankyou',       'title' => 'Danke + Bonus',      'x' => 720, 'y' => 300],
                ['type' => 'email_sequence', 'title' => 'Follow-up E-Mails',  'x' => 280, 'y' => 300],
            ],
            'conns' => [[0,1],[1,2,'a'],[1,2,'b'],[2,3],[3,4],[4,5],[0,6]],
            'splits' => [1],
        ],
        'vsl' => [
            'steps' => [
                ['type' => 'vsl',         'title' => 'VSL Landing',    'x' => 60,  'y' => 140],
                ['type' => 'split_test',  'title' => 'A/B VSL-Hook',  'x' => 280, 'y' => 140],
                ['type' => 'optin',       'title' => 'Opt-in',        'x' => 500, 'y' => 80],
                ['type' => 'call_booking','title' => 'Call-Buchung',   'x' => 720, 'y' => 80],
                ['type' => 'phone_call',  'title' => 'KI-Anruf',      'x' => 720, 'y' => 240],
                ['type' => 'checkout',    'title' => 'Checkout',       'x' => 940, 'y' => 140],
                ['type' => 'upsell',      'title' => 'Upsell',        'x' => 1160,'y' => 140],
            ],
            'conns' => [[0,1],[1,2,'a'],[1,2,'b'],[2,3],[2,4],[3,5],[4,5],[5,6]],
            'splits' => [1],
        ],
        'course' => [
            'steps' => [
                ['type' => 'optin',          'title' => 'Freebie Opt-in',   'x' => 60,  'y' => 140],
                ['type' => 'split_test',     'title' => 'A/B Freebie',      'x' => 280, 'y' => 140],
                ['type' => 'salespage',      'title' => 'Kurs-Salespage',   'x' => 500, 'y' => 140],
                ['type' => 'checkout',       'title' => 'Checkout',         'x' => 720, 'y' => 140],
                ['type' => 'thankyou',       'title' => 'Kurs-Zugang',     'x' => 940, 'y' => 140],
                ['type' => 'email_sequence', 'title' => 'Nurture-Mails',   'x' => 280, 'y' => 300],
            ],
            'conns' => [[0,1],[1,2,'a'],[1,2,'b'],[2,3],[3,4],[0,5]],
            'splits' => [1],
        ],
        'optin' => [
            'steps' => [
                ['type' => 'split_test',     'title' => 'A/B Opt-in',       'x' => 60,  'y' => 140],
                ['type' => 'optin',          'title' => 'Lead-Magnet',      'x' => 280, 'y' => 80],
                ['type' => 'optin',          'title' => 'Lead-Magnet B',    'x' => 280, 'y' => 240],
                ['type' => 'thankyou',       'title' => 'Danke + Download', 'x' => 500, 'y' => 140],
                ['type' => 'email_sequence', 'title' => 'Follow-up Serie',  'x' => 720, 'y' => 140],
                ['type' => 'push',           'title' => 'Push Erinnerung',  'x' => 720, 'y' => 300],
            ],
            'conns' => [[0,1,'a'],[0,2,'b'],[1,3],[2,3],[3,4],[3,5]],
            'splits' => [0],
        ],
        'challenge' => [
            'steps' => [
                ['type' => 'optin',          'title' => 'Challenge-Anmeldung', 'x' => 60,  'y' => 140],
                ['type' => 'split_test',     'title' => 'A/B Anmeldeseite',   'x' => 280, 'y' => 140],
                ['type' => 'email_sequence', 'title' => 'Tag 1-5 Mails',      'x' => 500, 'y' => 80],
                ['type' => 'push',           'title' => 'Daily Push',          'x' => 500, 'y' => 260],
                ['type' => 'salespage',      'title' => 'Abschluss-Salespage', 'x' => 720, 'y' => 140],
                ['type' => 'checkout',       'title' => 'Checkout',            'x' => 940, 'y' => 140],
            ],
            'conns' => [[0,1],[1,2,'a'],[1,2,'b'],[0,3],[2,4],[3,4],[4,5]],
            'splits' => [1],
        ],
        'tripwire' => [
            'steps' => [
                ['type' => 'optin',      'title' => 'Opt-in',              'x' => 60,  'y' => 140],
                ['type' => 'split_test', 'title' => 'A/B Tripwire',       'x' => 280, 'y' => 140],
                ['type' => 'checkout',   'title' => 'Tripwire (7-47 EUR)','x' => 500, 'y' => 140],
                ['type' => 'upsell',     'title' => 'Upsell',             'x' => 720, 'y' => 60],
                ['type' => 'downsell',   'title' => 'Downsell',           'x' => 720, 'y' => 260],
                ['type' => 'thankyou',   'title' => 'Danke',              'x' => 940, 'y' => 140],
            ],
            'conns' => [[0,1],[1,2,'a'],[1,2,'b'],[2,3],[2,4],[3,5],[4,5]],
            'splits' => [1],
        ],
        'coaching' => [
            'steps' => [
                ['type' => 'salespage',      'title' => 'Coaching Salespage', 'x' => 60,  'y' => 140],
                ['type' => 'split_test',     'title' => 'A/B Salespage',     'x' => 280, 'y' => 140],
                ['type' => 'call_booking',   'title' => 'Termin buchen',     'x' => 500, 'y' => 140],
                ['type' => 'phone_call',     'title' => 'KI-Vorab-Call',     'x' => 720, 'y' => 80],
                ['type' => 'email_sequence', 'title' => 'Erinnerung',        'x' => 720, 'y' => 260],
                ['type' => 'thankyou',       'title' => 'Danke + Vorbereitung','x' => 940,'y' => 140],
            ],
            'conns' => [[0,1],[1,2,'a'],[1,2,'b'],[2,3],[2,4],[3,5],[4,5]],
            'splits' => [1],
        ],
        'highticket' => [
            'steps' => [
                ['type' => 'optin',      'title' => 'Opt-in',           'x' => 60,  'y' => 140],
                ['type' => 'vsl',        'title' => 'VSL',              'x' => 280, 'y' => 140],
                ['type' => 'split_test', 'title' => 'A/B VSL',         'x' => 480, 'y' => 140],
                ['type' => 'call_booking','title' => 'Call buchen',     'x' => 680, 'y' => 80],
                ['type' => 'phone_call', 'title' => 'Closer-Call',     'x' => 680, 'y' => 260],
                ['type' => 'checkout',   'title' => 'Checkout',         'x' => 880, 'y' => 140],
                ['type' => 'upsell',     'title' => 'Upsell',           'x' => 1080,'y' => 80],
                ['type' => 'downsell',   'title' => 'Downsell',         'x' => 1080,'y' => 260],
            ],
            'conns' => [[0,1],[1,2],[2,3,'a'],[2,4,'b'],[3,5],[4,5],[5,6],[5,7]],
            'splits' => [2],
        ],
        'membership' => [
            'steps' => [
                ['type' => 'optin',          'title' => 'Gratis-Content',      'x' => 60,  'y' => 140],
                ['type' => 'split_test',     'title' => 'A/B Gratis-Angebot', 'x' => 280, 'y' => 140],
                ['type' => 'salespage',      'title' => '7-Tage Trial',        'x' => 500, 'y' => 140],
                ['type' => 'checkout',       'title' => 'Membership Checkout', 'x' => 720, 'y' => 140],
                ['type' => 'email_sequence', 'title' => 'Onboarding-Mails',   'x' => 940, 'y' => 80],
                ['type' => 'push',           'title' => 'Engagement Push',     'x' => 940, 'y' => 260],
            ],
            'conns' => [[0,1],[1,2,'a'],[1,2,'b'],[2,3],[3,4],[3,5]],
            'splits' => [1],
        ],
        'launch' => [
            'steps' => [
                ['type' => 'optin',          'title' => 'Warteliste',          'x' => 60,  'y' => 140],
                ['type' => 'split_test',     'title' => 'A/B Warteliste',     'x' => 260, 'y' => 140],
                ['type' => 'email_sequence', 'title' => 'Launch-Sequenz',     'x' => 460, 'y' => 80],
                ['type' => 'push',           'title' => 'Push Countdown',     'x' => 460, 'y' => 260],
                ['type' => 'salespage',      'title' => 'Salespage',          'x' => 660, 'y' => 140],
                ['type' => 'checkout',       'title' => 'Checkout',           'x' => 860, 'y' => 140],
                ['type' => 'upsell',         'title' => 'Upsell',             'x' => 1060,'y' => 80],
                ['type' => 'thankyou',       'title' => 'Willkommen',         'x' => 1060,'y' => 260],
            ],
            'conns' => [[0,1],[1,2,'a'],[1,2,'b'],[0,3],[2,4],[3,4],[4,5],[5,6],[5,7]],
            'splits' => [1],
        ],
        'replay' => [
            'steps' => [
                ['type' => 'optin',          'title' => 'Opt-in',          'x' => 60,  'y' => 140],
                ['type' => 'salespage',      'title' => 'Replay-Seite',   'x' => 280, 'y' => 140],
                ['type' => 'split_test',     'title' => 'A/B Replay',     'x' => 500, 'y' => 140],
                ['type' => 'checkout',       'title' => 'Checkout',        'x' => 720, 'y' => 140],
                ['type' => 'upsell',         'title' => 'Upsell',          'x' => 940, 'y' => 80],
                ['type' => 'downsell',       'title' => 'Downsell',        'x' => 940, 'y' => 260],
                ['type' => 'email_sequence', 'title' => 'Nachfass',        'x' => 500, 'y' => 300],
            ],
            'conns' => [[0,1],[1,2],[2,3,'a'],[2,3,'b'],[3,4],[3,5],[1,6]],
            'splits' => [2],
        ],
        'application' => [
            'steps' => [
                ['type' => 'salespage',      'title' => 'Salespage',       'x' => 60,  'y' => 140],
                ['type' => 'split_test',     'title' => 'A/B Salespage',  'x' => 280, 'y' => 140],
                ['type' => 'optin',          'title' => 'Bewerbung',       'x' => 500, 'y' => 140],
                ['type' => 'condition',      'title' => 'KI-Scoring',     'x' => 720, 'y' => 140],
                ['type' => 'call_booking',   'title' => 'Termin buchen',  'x' => 940, 'y' => 80],
                ['type' => 'phone_call',     'title' => 'Erstgespraech',  'x' => 940, 'y' => 260],
                ['type' => 'email_sequence', 'title' => 'Follow-up',      'x' => 720, 'y' => 300],
            ],
            'conns' => [[0,1],[1,2,'a'],[1,2,'b'],[2,3],[3,4],[3,5],[3,6]],
            'splits' => [1],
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

        // Split-Test Configs erstellen
        foreach (($tpl['splits'] ?? []) as $splitIdx) {
            if (isset($stepIds[$splitIdx])) {
                try {
                    $this->db->insert(
                        "INSERT INTO funnel_split_tests (step_id, variant_a_title, variant_b_title, traffic_split_a, status, winner) VALUES (?, 'Variante A', 'Variante B', 50, 'running', 'none')",
                        [$stepIds[$splitIdx]]
                    );
                } catch (\Throwable $e) { /* table might not exist yet */ }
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
