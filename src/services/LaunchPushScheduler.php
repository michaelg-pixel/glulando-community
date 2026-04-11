<?php
/**
 * glulando.de — Launch Push Scheduler + Auto-Slot-Increment v1.0
 *
 * Cron: GET /api/v1/cron/launch?secret=CRON_SECRET
 * Laeuft 1x taeglich (CloudPanel Cronjob).
 *
 * 1. Auto-Increment: Zaehlt neue DS24-Payments im audit_log seit letztem Check
 * 2. Push-Serie: Sendet vordefinierte Push-Nachrichten basierend auf Launch-Offset
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LaunchPushScheduler
{
    private Database $db;

    // ══════════════════════════════════════════════════
    // LAUNCH CONFIG — hier anpassen
    // ══════════════════════════════════════════════════
    private const LAUNCH_DATE = '2026-06-01';

    // Push-Serie: day_offset relativ zum Launch-Tag (0 = Launch-Tag)
    private const PUSH_SERIES = [
        ['offset' => 0, 'hour' => 9, 'title' => "\xF0\x9F\x94\x93 Der Lifetime Deal ist LIVE!",
         'body' => "Nur 100 Plaetze verfuegbar — 499\xE2\x82\xAC einmalig, lebenslang Zugang. Jetzt in der Community sichern!",
         'tag' => 'launch-day1'],

        ['offset' => 0, 'hour' => 18, 'title' => "\xF0\x9F\x94\xA5 Bereits ueber 30 Plaetze vergeben!",
         'body' => "Der Ansturm ist riesig. Schau dir das Angebotsvideo in der Community an, bevor es zu spaet ist.",
         'tag' => 'launch-day1-evening'],

        ['offset' => 2, 'hour' => 10, 'title' => "\xF0\x9F\x8E\xAC Live-Webinar: Alles ueber die Plattform",
         'body' => "Heute Abend zeige ich dir live, was alles moeglich ist. Sei dabei!",
         'tag' => 'launch-day3-webinar'],

        ['offset' => 4, 'hour' => 10, 'title' => "\xE2\x9C\x85 Was andere Members sagen...",
         'body' => "Schau dir die ersten Erfahrungsberichte an — echte Resultate in nur wenigen Tagen!",
         'tag' => 'launch-day5-social'],

        ['offset' => 5, 'hour' => 10, 'title' => "\u26A1 Nur noch wenige Plaetze!",
         'body' => "Der Lifetime Deal laeuft bald aus. Wer jetzt nicht zuschlaegt, zahlt spaeter deutlich mehr.",
         'tag' => 'launch-day6-urgency'],

        ['offset' => 5, 'hour' => 20, 'title' => "\u23F0 Letzte 24 Stunden!",
         'body' => "Morgen Abend schliesst der Lifetime Deal fuer immer. 499\xE2\x82\xAC — dann nie wieder.",
         'tag' => 'launch-day6-countdown'],

        ['offset' => 6, 'hour' => 9, 'title' => "\xF0\x9F\x9A\xA8 LETZTER TAG — Lifetime Deal endet HEUTE!",
         'body' => "Heute Abend 23:59 Uhr ist Schluss. Danach nur noch Monatsabo. Jetzt letzte Chance sichern!",
         'tag' => 'launch-day7-final'],

        ['offset' => 6, 'hour' => 21, 'title' => "\xE2\x8F\xB3 Noch 3 Stunden!",
         'body' => "Um Mitternacht ist es vorbei. Wer den Lifetime Deal noch will, muss JETZT handeln.",
         'tag' => 'launch-day7-3h'],

        // Zweite Welle (3 Tage nach Ende)
        ['offset' => 9, 'hour' => 10, 'title' => "\xF0\x9F\x8E\x89 Ueberraschung: 100 weitere Plaetze freigeschaltet!",
         'body' => "Aufgrund der riesigen Nachfrage: Nochmal 100 Lifetime-Zugaenge — aber nur fuer 3 Tage!",
         'tag' => 'launch-wave2-open'],

        ['offset' => 11, 'hour' => 10, 'title' => "\xF0\x9F\x9B\x91 Letzte Plaetze der 2. Welle!",
         'body' => "Morgen ist endgueltig Schluss. Danach gibt es den Lifetime Deal nie wieder.",
         'tag' => 'launch-wave2-urgency'],

        ['offset' => 12, 'hour' => 9, 'title' => "\xF0\x9F\x94\x92 ENDGUELTIG LETZTER TAG",
         'body' => "Nach heute gibt es nur noch das Monatsabo. 499\xE2\x82\xAC Lifetime — jetzt oder nie.",
         'tag' => 'launch-wave2-final'],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Main cron entry — call daily
     */
    public function run(): array
    {
        $results = [];
        $results['slots'] = $this->autoIncrementSlots();
        $results['pushes'] = $this->sendScheduledPushes();
        return $results;
    }

    /**
     * 1. Auto-Increment: Count new DS24 payments since last check
     */
    private function autoIncrementSlots(): array
    {
        $lastCheck = $this->getSetting('launch_slot_last_check');
        $since = $lastCheck ?: '2026-01-01 00:00:00';

        // Count new payment events in audit_log
        $rows = $this->db->query(
            "SELECT COUNT(*) as cnt FROM audit_log
             WHERE action = 'member_ds24_ipn'
             AND old_value LIKE 'payment:%'
             AND created_at > ?",
            [$since]
        );
        $newSales = (int)($rows[0]->cnt ?? 0);

        if ($newSales > 0) {
            $current = (int)$this->getSetting('launch_slots_sold');
            $this->setSetting('launch_slots_sold', (string)($current + $newSales));
        }

        $this->setSetting('launch_slot_last_check', date('Y-m-d H:i:s'));

        return ['new_sales' => $newSales, 'since' => $since];
    }

    /**
     * 2. Push-Serie: Send scheduled pushes based on day offset
     */
    private function sendScheduledPushes(): array
    {
        $launchDate = new \DateTime(self::LAUNCH_DATE);
        $today = new \DateTime('today');
        $dayOffset = (int)$today->diff($launchDate)->format('%r%a');
        // dayOffset is negative before launch, 0 on launch day, positive after
        $dayOffset = -$dayOffset; // flip: 0 = launch, 1 = day after, etc.
        $currentHour = (int)date('H');

        $sent = [];
        $sentLog = json_decode($this->getSetting('launch_pushes_sent') ?: '[]', true);

        foreach (self::PUSH_SERIES as $push) {
            if ($push['offset'] !== $dayOffset) continue;
            if ($currentHour < $push['hour']) continue;
            if (in_array($push['tag'], $sentLog)) continue;

            // Find all active webapps to broadcast
            $webapps = $this->db->query("SELECT id FROM webapps WHERE status = 'active'");
            $pushService = new PushService();

            foreach ($webapps as $wa) {
                $wid = is_object($wa) ? (int)$wa->id : (int)$wa['id'];
                $payload = [
                    'title' => $push['title'],
                    'body'  => $push['body'],
                    'url'   => '/dashboard',
                    'tag'   => $push['tag'],
                ];
                try {
                    $pushService->sendToWebApp($wid, $payload);
                } catch (\Throwable $e) {
                    error_log("[LaunchPush] Error webapp {$wid}: " . $e->getMessage());
                }
            }

            $sentLog[] = $push['tag'];
            $sent[] = $push['tag'];
        }

        if (!empty($sent)) {
            $this->setSetting('launch_pushes_sent', json_encode($sentLog));
        }

        return ['day_offset' => $dayOffset, 'hour' => $currentHour, 'sent' => $sent];
    }

    private function getSetting(string $key): string
    {
        $row = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ?", [$key]);
        return $row ? ($row->value ?? '') : '';
    }

    private function setSetting(string $key, string $value): void
    {
        $this->db->execute(
            "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            [$key, $value]
        );
    }
}
