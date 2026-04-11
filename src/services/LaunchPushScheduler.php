<?php
/**
 * glulando.de — Launch Push Scheduler + Auto-Slot-Increment v1.1
 * v1.1: Launch 11.06.2026 19:00, Video statt Webinar, 7+7 Tage, 200 Lizenzen
 *
 * Cron: GET /api/v1/cron/launch?secret=CRON_SECRET
 * Empfohlen: alle 2 Stunden via CloudPanel Cronjob
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LaunchPushScheduler
{
    private Database $db;

    private const LAUNCH_DATE = '2026-06-11';
    private const LAUNCH_HOUR = 19;

    // Push-Serie: day_offset relativ zum Launch-Tag (0 = Launch-Tag)
    private const PUSH_SERIES = [
        // ══ WELLE 1: Tag 0–6 (100 Lizenzen) ══

        ['offset' => 0, 'hour' => 19, 'title' => "\xF0\x9F\x94\x93 DER LIFETIME DEAL IST LIVE!",
         'body' => "Nur 100 Lizenzen \xe2\x80\x94 499\xe2\x82\xac einmalig, lebenslanger Zugang. Schau dir jetzt das Video in der Community an!",
         'tag' => 'launch-live'],

        ['offset' => 1, 'hour' => 10, 'title' => "\xF0\x9F\x94\xa5 Die ersten Plaetze sind schon weg!",
         'body' => "Gestern Abend ging es los und der Ansturm ist real. Schau dir das Angebotsvideo an, bevor es zu spaet ist.",
         'tag' => 'launch-d1-morning'],

        ['offset' => 2, 'hour' => 11, 'title' => "\xF0\x9F\x92\xac Was die ersten Kaeufer sagen...",
         'body' => "Echte Stimmen aus der Community. Schau rein und ueberzeug dich selbst!",
         'tag' => 'launch-d2-social'],

        ['offset' => 3, 'hour' => 10, 'title' => "\xE2\x9A\xa1 Halbzeit \xe2\x80\x94 ueber die Haelfte vergeben!",
         'body' => "Die Lizenzen gehen schneller weg als gedacht. Wer noch rein will: jetzt ist der Moment.",
         'tag' => 'launch-d3-halfpoint'],

        ['offset' => 4, 'hour' => 18, 'title' => "\xF0\x9F\x92\xa1 3 Gruende warum der Lifetime Deal sich lohnt",
         'body' => "1 Zahlung, lebenslang Zugang, alle Updates inklusive. Schau dir das Video in der Community an.",
         'tag' => 'launch-d4-reasons'],

        ['offset' => 5, 'hour' => 10, 'title' => "\xE2\x9A\xa0\xef\xb8\x8f Nur noch wenige Plaetze der 1. Welle!",
         'body' => "Die 100 Lizenzen sind fast weg. Wer jetzt nicht zuschlaegt, muss auf die 2. Welle warten \xe2\x80\x94 falls es eine gibt.",
         'tag' => 'launch-d5-urgency'],

        ['offset' => 6, 'hour' => 10, 'title' => "\xF0\x9F\x9A\xa8 LETZTER TAG der 1. Welle!",
         'body' => "Heute Abend 23:59 Uhr schliessen die ersten 100 Lizenzen. Danach erstmal Schluss.",
         'tag' => 'launch-d6-final-morning'],

        ['offset' => 6, 'hour' => 20, 'title' => "\xe2\x8f\xb3 Noch 4 Stunden!",
         'body' => "Um Mitternacht sind die ersten 100 Lizenzen geschlossen. Letzte Chance fuer 499\xe2\x82\xac Lifetime!",
         'tag' => 'launch-d6-final-evening'],

        // ══ PAUSE: Tag 7-8 (kein Push — Spannung aufbauen) ══

        // ══ WELLE 2: Tag 9–15 (weitere 100 Lizenzen = 200 total) ══

        ['offset' => 9, 'hour' => 10, 'title' => "\xF0\x9F\x8E\x89 ZWEITE WELLE: 100 weitere Lizenzen!",
         'body' => "Aufgrund der riesigen Nachfrage: Nochmal 100 Lifetime-Zugaenge fuer 499\xe2\x82\xac. Aber nur fuer 7 Tage!",
         'tag' => 'launch-w2-open'],

        ['offset' => 11, 'hour' => 10, 'title' => "\xF0\x9F\x92\xaa Die 2. Welle laeuft \xe2\x80\x94 greif zu!",
         'body' => "Wer beim ersten Mal gezuegert hat: Das ist deine zweite und letzte Chance auf den Lifetime Deal.",
         'tag' => 'launch-w2-reminder'],

        ['offset' => 13, 'hour' => 10, 'title' => "\xE2\x9A\xa1 Nur noch wenige der 200 Lizenzen uebrig!",
         'body' => "Wenn alle 200 weg sind, ist Schluss. Fuer immer. Danach gibt es nur noch das Monatsabo.",
         'tag' => 'launch-w2-urgency'],

        ['offset' => 14, 'hour' => 10, 'title' => "\xF0\x9F\x94\x92 ALLERLETZTER TAG \xe2\x80\x94 499\xe2\x82\xac Lifetime endet HEUTE!",
         'body' => "Heute 23:59 Uhr ist endgueltig Schluss. Danach nie wieder zu diesem Preis. Jetzt oder nie!",
         'tag' => 'launch-w2-final-morning'],

        ['offset' => 14, 'hour' => 21, 'title' => "\xe2\x8f\xb0 Noch 3 Stunden \xe2\x80\x94 dann ist der Deal Geschichte!",
         'body' => "Um Mitternacht schliesst der Lifetime Deal fuer immer. 499\xe2\x82\xac, lebenslang. Letzte Chance.",
         'tag' => 'launch-w2-final-evening'],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function run(): array
    {
        $results = [];
        $results['slots'] = $this->autoIncrementSlots();
        $results['pushes'] = $this->sendScheduledPushes();
        $results['soldout'] = $this->checkSoldOut();
        return $results;
    }

    private function autoIncrementSlots(): array
    {
        $lastCheck = $this->getSetting('launch_slot_last_check');
        $since = $lastCheck ?: '2026-01-01 00:00:00';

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
     * Check if all 200 sold — if yes, stop all future pushes
     */
    private function checkSoldOut(): array
    {
        $total = (int)$this->getSetting('launch_slots_total');
        $sold  = (int)$this->getSetting('launch_slots_sold');

        if ($sold >= $total && $total > 0) {
            // Send one final "sold out" push if not already sent
            $sentLog = json_decode($this->getSetting('launch_pushes_sent') ?: '[]', true);
            if (!in_array('launch-soldout', $sentLog)) {
                $webapps = $this->db->query("SELECT id FROM webapps WHERE status = 'active'");
                $push = new PushService();
                foreach ($webapps as $wa) {
                    $wid = is_object($wa) ? (int)$wa->id : (int)$wa['id'];
                    $push->sendToWebApp($wid, [
                        'title' => "\xF0\x9F\x9B\x91 AUSVERKAUFT \xe2\x80\x94 Alle {$total} Lizenzen vergeben!",
                        'body'  => "Der Lifetime Deal ist Geschichte. Danke an alle die dabei sind! Wer es verpasst hat: Warteliste fuer das Monatsabo ist offen.",
                        'url'   => '/dashboard',
                        'tag'   => 'launch-soldout',
                    ]);
                }
                $sentLog[] = 'launch-soldout';
                $this->setSetting('launch_pushes_sent', json_encode($sentLog));
                return ['sold_out' => true, 'push_sent' => true];
            }
            return ['sold_out' => true, 'push_sent' => false];
        }
        return ['sold_out' => false];
    }

    private function sendScheduledPushes(): array
    {
        $total = (int)$this->getSetting('launch_slots_total');
        $sold  = (int)$this->getSetting('launch_slots_sold');
        if ($sold >= $total && $total > 0) return ['skipped' => 'sold_out'];

        $launchDate = new \DateTime(self::LAUNCH_DATE);
        $today = new \DateTime('today');
        $diff = $launchDate->diff($today);
        $dayOffset = (int)$diff->format('%r%a');
        $dayOffset = -$dayOffset;
        $currentHour = (int)date('H');

        // Before launch hour on launch day — don't send yet
        if ($dayOffset === 0 && $currentHour < self::LAUNCH_HOUR) {
            return ['day_offset' => 0, 'waiting' => 'before_launch_hour', 'sent' => []];
        }

        $sent = [];
        $sentLog = json_decode($this->getSetting('launch_pushes_sent') ?: '[]', true);

        foreach (self::PUSH_SERIES as $push) {
            if ($push['offset'] !== $dayOffset) continue;
            if ($currentHour < $push['hour']) continue;
            if (in_array($push['tag'], $sentLog)) continue;

            $webapps = $this->db->query("SELECT id FROM webapps WHERE status = 'active'");
            $pushService = new PushService();

            foreach ($webapps as $wa) {
                $wid = is_object($wa) ? (int)$wa->id : (int)$wa['id'];
                try {
                    $pushService->sendToWebApp($wid, [
                        'title' => $push['title'],
                        'body'  => $push['body'],
                        'url'   => '/dashboard',
                        'tag'   => $push['tag'],
                    ]);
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
