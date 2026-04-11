<?php
/**
 * glulando.de — Launch Push Scheduler v2.0
 * v2.0: + Auto-Post creation, Push links to post, combined workflow
 * Launch: 11.06.2026 19:00, 7+7 Tage, 200 Lizenzen
 *
 * Cron alle 2h: GET /api/v1/cron/launch?secret=CRON_SECRET
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LaunchPushScheduler
{
    private Database $db;
    private const LAUNCH_DATE = '2026-06-11';
    private const LAUNCH_HOUR = 19;

    // post = Community-Post Text (null = nur Push, kein Post)
    private const SERIES = [
        // ══ WELLE 1 ══
        ['offset'=>0,'hour'=>19,'tag'=>'launch-live',
         'title'=>"\xF0\x9F\x94\x93 DER LIFETIME DEAL IST LIVE!",
         'body'=>"Nur 100 Lizenzen \xe2\x80\x94 499\xe2\x82\xac einmalig. Schau jetzt das Video in der Community!",
         'post'=>null], // Admin postet Video manuell

        ['offset'=>1,'hour'=>10,'tag'=>'launch-d1',
         'title'=>"\xF0\x9F\x94\xa5 Die ersten Plaetze sind weg!",
         'body'=>"Der Ansturm ist real. Schau in die Community!",
         'post'=>"\xF0\x9F\x94\xa5 Was fuer ein Start!\n\nGestern Abend um 19 Uhr ging der Lifetime Deal live \xe2\x80\x94 und ihr habt direkt zugeschlagen.\n\n[live-counter]\n\nWer noch nicht dabei ist: Das Angebotsvideo ist oben angepinnt. Schaut es euch an, bevor die Plaetze weg sind.\n\n\xF0\x9F\x91\x89 499\xe2\x82\xac einmalig. Lebenslanger Zugang. Alle Updates inklusive."],

        ['offset'=>2,'hour'=>11,'tag'=>'launch-d2-social',
         'title'=>"\xF0\x9F\x92\xac Was die ersten Kaeufer sagen...",
         'body'=>"Echte Stimmen aus der Community!",
         'post'=>"\xF0\x9F\x92\xac Erste Stimmen aus der Community\n\nIhr fragt euch, ob sich der Lifetime Deal lohnt? Hier ein paar Nachrichten, die mich in den letzten 48 Stunden erreicht haben:\n\n\xe2\x9c\x85 \"Endlich eine Plattform, die alles kann was ich brauche\"\n\xe2\x9c\x85 \"KI-Kursgenerator allein ist schon den Preis wert\"\n\xe2\x9c\x85 \"Hatte vorher 3 Tools \xe2\x80\x94 jetzt nur noch eins\"\n\n[live-counter]\n\nDas Angebotsvideo ist oben angepinnt \xF0\x9F\x91\x86"],

        ['offset'=>3,'hour'=>10,'tag'=>'launch-d3-half',
         'title'=>"\xe2\x9a\xa1 Halbzeit \xe2\x80\x94 ueber die Haelfte vergeben!",
         'body'=>"Wer noch rein will: jetzt ist der Moment.",
         'post'=>"\xe2\x9a\xa1 HALBZEIT-UPDATE\n\nWir sind mitten in der ersten Woche und der Counter spricht fuer sich:\n\n[live-counter]\n\nWer den Lifetime Deal noch will \xe2\x80\x94 jetzt handeln. Nach den 100 Lizenzen ist erstmal Schluss.\n\n\xF0\x9F\x91\x89 Angepinntes Video anschauen & Platz sichern!"],

        ['offset'=>4,'hour'=>18,'tag'=>'launch-d4-reasons',
         'title'=>"\xF0\x9F\x92\xa1 3 Gruende fuer den Lifetime Deal",
         'body'=>"1 Zahlung, lebenslang Zugang, alle Updates.",
         'post'=>"\xF0\x9F\x92\xa1 3 Gruende warum der Lifetime Deal sich lohnt:\n\n\xF0\x9F\x94\xb9 1. EINMAL ZAHLEN, FUR IMMER NUTZEN\n499\xe2\x82\xac jetzt vs. 99\xe2\x82\xac/Monat spaeter \xe2\x80\x94 nach 5 Monaten hast du die Investition raus.\n\n\xF0\x9F\x94\xb9 2. ALLE ZUKUNFTIGEN FEATURES INKLUSIVE\nKI-Telefonie, Video-Kurse, Funnel-Builder, CRM \xe2\x80\x94 alles was kommt, ist in deinem Plan drin.\n\n\xF0\x9F\x94\xb9 3. KEINE LAUFENDEN KOSTEN\nKein Abo, keine Kuendigung, kein Stress. Einmal Setup, dann laeuft es.\n\n[live-counter]\n\n\xE2\x8F\xB0 Noch wenige Tage bis die 1. Welle schliesst!"],

        ['offset'=>5,'hour'=>10,'tag'=>'launch-d5-urgency',
         'title'=>"\xe2\x9a\xa0\xef\xb8\x8f Nur noch wenige Plaetze!",
         'body'=>"Die 100 Lizenzen sind fast weg!",
         'post'=>"\xE2\x9A\xa0\xEF\xB8\x8F ACHTUNG \xe2\x80\x94 Die Plaetze werden knapp!\n\n[live-counter]\n\nMorgen Abend 23:59 Uhr schliessen die ersten 100 Lizenzen.\n\nDanach gibt es KEINEN Lifetime Deal mehr \xe2\x80\x94 zumindest nicht zu diesem Preis.\n\n\xF0\x9F\x91\x89 Wer das angepinnte Video noch nicht gesehen hat: JETZT anschauen!"],

        ['offset'=>6,'hour'=>10,'tag'=>'launch-d6-final',
         'title'=>"\xF0\x9F\x9A\xa8 LETZTER TAG der 1. Welle!",
         'body'=>"Heute 23:59 schliessen die ersten 100 Lizenzen!",
         'post'=>"\xF0\x9F\x9A\xa8 LETZTER TAG \xe2\x80\x94 1. WELLE SCHLIESST HEUTE!\n\nHeute um 23:59 Uhr ist Schluss. Die ersten 100 Lifetime-Lizenzen sind dann geschlossen.\n\n[live-counter]\n\nWer jetzt nicht zuschlaegt, muss warten ob es eine 2. Welle gibt.\n\n\xF0\x9F\x91\x89 499\xe2\x82\xac einmalig \xe2\x80\x94 lebenslang dabei. Link im angepinnten Video!"],

        ['offset'=>6,'hour'=>20,'tag'=>'launch-d6-3h',
         'title'=>"\xe2\x8f\xb3 Noch 4 Stunden!",
         'body'=>"Letzte Chance fuer 499\xe2\x82\xac Lifetime!",
         'post'=>null], // Nur Push, kein extra Post

        // ══ PAUSE Tag 7-8 ══

        // ══ WELLE 2 ══
        ['offset'=>9,'hour'=>10,'tag'=>'launch-w2-open',
         'title'=>"\xF0\x9F\x8E\x89 ZWEITE WELLE: 100 weitere Lizenzen!",
         'body'=>"Nochmal 100 Lifetime-Zugaenge \xe2\x80\x94 nur 7 Tage!",
         'post'=>"\xF0\x9F\x8E\x89 IHR HABT ES EUCH GEWUENSCHT!\n\nDie 1. Welle war in Rekordzeit ausverkauft. Aufgrund der riesigen Nachfrage:\n\n\xF0\x9F\x94\x93 100 WEITERE LIFETIME-LIZENZEN \xe2\x80\x94 ab sofort!\n\n[live-counter]\n\nGleicher Preis: 499\xe2\x82\xac einmalig, lebenslanger Zugang.\nAber: Nur fuer 7 Tage. Danach ist endgueltig Schluss.\n\n\xF0\x9F\x91\x89 Angepinntes Video anschauen & Platz sichern!"],

        ['offset'=>11,'hour'=>10,'tag'=>'launch-w2-mid',
         'title'=>"\xF0\x9F\x92\xaa Deine letzte Chance!",
         'body'=>"Die 2. Welle laeuft \xe2\x80\x94 greif zu!",
         'post'=>null],

        ['offset'=>13,'hour'=>10,'tag'=>'launch-w2-urgency',
         'title'=>"\xe2\x9a\xa1 Nur noch wenige der 200 uebrig!",
         'body'=>"Wenn alle weg sind, ist Schluss. Fuer immer.",
         'post'=>"\xe2\x9a\xa1 DIE LETZTEN PLAETZE\n\n[live-counter]\n\nWenn alle 200 Lizenzen vergeben sind, gibt es den Lifetime Deal nie wieder.\n\nDanach: Nur noch Monatsabo.\n\n\xF0\x9F\x91\x89 Jetzt im angepinnten Video alle Details ansehen!"],

        ['offset'=>14,'hour'=>10,'tag'=>'launch-w2-final',
         'title'=>"\xF0\x9F\x94\x92 ALLERLETZTER TAG!",
         'body'=>"Heute 23:59 ist endgueltig Schluss!",
         'post'=>"\xF0\x9F\x94\x92 DAS IST DAS ENDE.\n\nHeute um 23:59 Uhr schliesst der Lifetime Deal \xe2\x80\x94 fuer immer.\n\n[live-counter]\n\nNach heute gibt es nur noch das Monatsabo fuer 99\xe2\x82\xac/Monat.\n\n499\xe2\x82\xac einmalig vs. 1.188\xe2\x82\xac pro Jahr \xe2\x80\x94 die Rechnung ist einfach.\n\n\xE2\x8F\xB0 Jetzt oder nie. Link im angepinnten Video!"],

        ['offset'=>14,'hour'=>21,'tag'=>'launch-w2-3h',
         'title'=>"\xe2\x8f\xb0 Noch 3 Stunden!",
         'body'=>"Um Mitternacht ist der Deal Geschichte.",
         'post'=>null],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        return [
            'slots'   => $this->autoIncrementSlots(),
            'actions' => $this->processSchedule(),
            'soldout' => $this->checkSoldOut(),
        ];
    }

    private function processSchedule(): array
    {
        $total = (int)$this->getSetting('launch_slots_total');
        $sold  = (int)$this->getSetting('launch_slots_sold');
        if ($sold >= $total && $total > 0) return ['skipped' => 'sold_out'];

        $dayOffset = $this->getDayOffset();
        $currentHour = (int)date('H');
        if ($dayOffset === 0 && $currentHour < self::LAUNCH_HOUR) return ['waiting' => 'before_launch'];

        $sent = [];
        $sentLog = json_decode($this->getSetting('launch_pushes_sent') ?: '[]', true);

        foreach (self::SERIES as $item) {
            if ($item['offset'] !== $dayOffset) continue;
            if ($currentHour < $item['hour']) continue;
            if (in_array($item['tag'], $sentLog)) continue;

            $webapps = $this->db->query("SELECT id FROM webapps WHERE status = 'active'");
            $pushService = new PushService();

            foreach ($webapps as $wa) {
                $wid = is_object($wa) ? (int)$wa->id : (int)$wa['id'];
                $postUrl = '/dashboard';

                // Create community post if defined
                if (!empty($item['post'])) {
                    $postId = $this->createPost($wid, $item['post']);
                    if ($postId) $postUrl = '/community/post/' . $postId;
                }

                try {
                    $pushService->sendToWebApp($wid, [
                        'title' => $item['title'],
                        'body'  => $item['body'],
                        'url'   => $postUrl,
                        'tag'   => $item['tag'],
                    ]);
                } catch (\Throwable $e) {
                    error_log("[LaunchPush] Error: " . $e->getMessage());
                }
            }

            $sentLog[] = $item['tag'];
            $sent[] = $item['tag'];
        }

        if (!empty($sent)) $this->setSetting('launch_pushes_sent', json_encode($sentLog));
        return ['day' => $dayOffset, 'hour' => $currentHour, 'sent' => $sent];
    }

    private function createPost(int $webappId, string $content): ?int
    {
        // Find admin user for this webapp
        $admin = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$webappId]
        );
        if (!$admin) return null;

        return $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_type, is_pinned, created_at, last_activity_at)
             VALUES (?, ?, ?, 'none', 0, NOW(), NOW())",
            [$webappId, (int)$admin->id, $content]
        );
    }

    private function autoIncrementSlots(): array
    {
        $lastCheck = $this->getSetting('launch_slot_last_check');
        $since = $lastCheck ?: '2026-01-01 00:00:00';
        $rows = $this->db->query(
            "SELECT COUNT(*) as cnt FROM audit_log WHERE action = 'member_ds24_ipn' AND old_value LIKE 'payment:%' AND created_at > ?",
            [$since]
        );
        $newSales = (int)($rows[0]->cnt ?? 0);
        if ($newSales > 0) {
            $current = (int)$this->getSetting('launch_slots_sold');
            $this->setSetting('launch_slots_sold', (string)($current + $newSales));
        }
        $this->setSetting('launch_slot_last_check', date('Y-m-d H:i:s'));
        return ['new_sales' => $newSales];
    }

    private function checkSoldOut(): array
    {
        $total = (int)$this->getSetting('launch_slots_total');
        $sold  = (int)$this->getSetting('launch_slots_sold');
        if ($sold < $total || $total <= 0) return ['sold_out' => false];

        $sentLog = json_decode($this->getSetting('launch_pushes_sent') ?: '[]', true);
        if (in_array('launch-soldout', $sentLog)) return ['sold_out' => true];

        $webapps = $this->db->query("SELECT id FROM webapps WHERE status = 'active'");
        $push = new PushService();
        foreach ($webapps as $wa) {
            $wid = is_object($wa) ? (int)$wa->id : (int)$wa['id'];
            $push->sendToWebApp($wid, [
                'title' => "\xF0\x9F\x9B\x91 AUSVERKAUFT!",
                'body'  => "Alle {$total} Lifetime-Lizenzen vergeben! Warteliste fuer Monatsabo ist offen.",
                'url' => '/dashboard', 'tag' => 'launch-soldout',
            ]);
        }
        $sentLog[] = 'launch-soldout';
        $this->setSetting('launch_pushes_sent', json_encode($sentLog));
        return ['sold_out' => true, 'push_sent' => true];
    }

    private function getDayOffset(): int
    {
        $launch = new \DateTime(self::LAUNCH_DATE);
        $today = new \DateTime('today');
        $diff = (int)$launch->diff($today)->format('%r%a');
        return -$diff;
    }

    private function getSetting(string $key): string
    {
        $row = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ?", [$key]);
        return $row ? ($row->value ?? '') : '';
    }

    private function setSetting(string $key, string $value): void
    {
        $this->db->execute(
            "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            [$key, $value]
        );
    }
}
