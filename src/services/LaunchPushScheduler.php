<?php
/**
 * glulando.de — Launch Push Scheduler v2.1
 * v2.1: fix getDayOffset sign bug, proper umlauts in posts, remove markdown
 *
 * Cron: GET /api/v1/cron/launch?secret=CRON_SECRET (alle 2h)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LaunchPushScheduler
{
    private Database $db;
    private const LAUNCH_DATE = '2026-06-11';
    private const LAUNCH_HOUR = 19;

    private const SERIES = [
        ['offset'=>0,'hour'=>19,'tag'=>'launch-live',
         'title'=>"\xF0\x9F\x94\x93 DER LIFETIME DEAL IST LIVE!",
         'body'=>"Nur 100 Lizenzen \xe2\x80\x94 499\xe2\x82\xac einmalig. Schau dir jetzt das Video in der Community an!",
         'post'=>null,'pin'=>false],

        ['offset'=>1,'hour'=>10,'tag'=>'launch-d1-morning',
         'title'=>"\xF0\x9F\x94\xa5 Die ersten Pl\xc3\xa4tze sind schon weg!",
         'body'=>"Gestern Abend ging es los und der Ansturm ist real.",
         'post'=>"\xF0\x9F\x94\xa5 WOW \xe2\x80\x94 was f\xc3\xbcr ein Start!\n\nGestern Abend haben wir den Lifetime Deal gestartet und die ersten Pl\xc3\xa4tze waren innerhalb von Minuten vergeben.\n\n[live-counter]\n\nWer noch nicht zugeschlagen hat: Das Angebotsvideo ist oben angepinnt. Schaut es euch an, bevor es zu sp\xc3\xa4t ist!\n\n\xF0\x9F\x91\x89 Scrollt hoch zum gepinnten Video-Post!",'pin'=>false],

        ['offset'=>2,'hour'=>11,'tag'=>'launch-d2-social',
         'title'=>"\xF0\x9F\x92\xac Was die ersten K\xc3\xa4ufer sagen...",
         'body'=>"Echte Stimmen aus der Community. Schau rein!",
         'post'=>"\xF0\x9F\x92\xac Die ersten Stimmen sind da!\n\nIch habe in den letzten 24 Stunden unglaubliches Feedback bekommen:\n\n\xe2\x9c\x85 \"Endlich eine Plattform die alles kann \xe2\x80\x94 ohne 10 Tools zusammenzubasteln.\"\n\xe2\x9c\x85 \"Der KI-Coach alleine ist die 499\xe2\x82\xac wert.\"\n\xe2\x9c\x85 \"Ich hab schon meinen ersten Kurs erstellt. In 15 Minuten. Krass.\"\n\n[live-counter]\n\nDu willst auch dabei sein? \xF0\x9F\x91\x86 Gepinntes Video anschauen!",'pin'=>false],

        ['offset'=>3,'hour'=>10,'tag'=>'launch-d3-halfpoint',
         'title'=>"\xe2\x9a\xa1 Halbzeit \xe2\x80\x94 \xc3\xbcber die H\xc3\xa4lfte vergeben!",
         'body'=>"Die Lizenzen gehen schneller weg als gedacht.",
         'post'=>"\xe2\x9a\xa1 HALBZEIT-UPDATE\n\nWir sind erst bei Tag 3 und schon \xc3\xbcber die H\xc3\xa4lfte der 100 Lizenzen ist weg.\n\n[live-counter]\n\nIch sage es ganz ehrlich: Ich wei\xc3\x9f nicht ob es eine 2. Welle geben wird. Wer den Lifetime Deal will, sollte JETZT handeln.\n\n499\xe2\x82\xac einmalig. Lebenslanger Zugang. Alle zuk\xc3\xbcnftigen Features inklusive.",'pin'=>false],

        ['offset'=>4,'hour'=>18,'tag'=>'launch-d4-reasons',
         'title'=>"\xF0\x9F\x92\xa1 3 Gr\xc3\xbcnde warum der Lifetime Deal sich lohnt",
         'body'=>"1 Zahlung, lebenslang Zugang, alle Updates inklusive.",
         'post'=>"\xF0\x9F\x92\xa1 3 Gr\xc3\xbcnde warum du den Lifetime Deal JETZT sichern solltest:\n\n1\xef\xb8\x8f\xe2\x83\xa3 Einmal zahlen, f\xc3\xbcr immer nutzen. Kein Abo, keine monatlichen Kosten. 499\xe2\x82\xac und die Plattform geh\xc3\xb6rt dir \xe2\x80\x94 lebenslang.\n\n2\xef\xb8\x8f\xe2\x83\xa3 Alle zuk\xc3\xbcnftigen Features inklusive. KI-Telefonie, Funnel-Builder, Kurs-Generator, Community \xe2\x80\x94 alles was noch kommt, ist f\xc3\xbcr dich kostenlos.\n\n3\xef\xb8\x8f\xe2\x83\xa3 Der Preis steigt. Nach dem Launch gibt es nur noch das Monatsabo. Der Lifetime Deal kommt nie wieder.\n\n[live-counter]\n\n\xF0\x9F\x91\x86 Gepinntes Video anschauen und Platz sichern!",'pin'=>false],

        ['offset'=>5,'hour'=>10,'tag'=>'launch-d5-urgency',
         'title'=>"\xe2\x9a\xa0\xef\xb8\x8f Nur noch wenige Pl\xc3\xa4tze der 1. Welle!",
         'body'=>"Die 100 Lizenzen sind fast weg.",
         'post'=>"\xe2\x9a\xa0\xef\xb8\x8f ACHTUNG: Die 1. Welle ist fast ausverkauft!\n\n[live-counter]\n\nMorgen Abend 23:59 Uhr schlie\xc3\x9fen die ersten 100 Lizenzen. Ob es eine 2. Welle gibt? Ich wei\xc3\x9f es noch nicht.\n\nWer auf Nummer sicher gehen will: JETZT zuschlagen.\n\n\xF0\x9F\x91\x89 499\xe2\x82\xac \xe2\x80\x94 einmalig \xe2\x80\x94 lebenslang",'pin'=>false],

        ['offset'=>6,'hour'=>10,'tag'=>'launch-d6-final-morning',
         'title'=>"\xF0\x9F\x9a\xa8 LETZTER TAG der 1. Welle!",
         'body'=>"Heute Abend 23:59 Uhr schlie\xc3\x9fen die ersten 100 Lizenzen.",
         'post'=>"\xF0\x9F\x9a\xa8 LETZTER TAG \xe2\x80\x94 1. Welle schlie\xc3\x9ft HEUTE!\n\n[live-counter]\n\nUm 23:59 Uhr ist Schluss. Danach sind die ersten 100 Lifetime-Lizenzen f\xc3\xbcr immer geschlossen.\n\nKein \"vielleicht sp\xc3\xa4ter\". Kein \"mach ich morgen\". Heute ist der Tag.\n\n\xF0\x9F\x91\x86 Gepinntes Video \xe2\x86\x92 Angebot sichern",'pin'=>false],

        ['offset'=>6,'hour'=>20,'tag'=>'launch-d6-final-evening',
         'title'=>"\xe2\x8f\xb3 Noch 4 Stunden!",
         'body'=>"Letzte Chance f\xc3\xbcr 499\xe2\x82\xac Lifetime!",
         'post'=>null,'pin'=>false],

        ['offset'=>9,'hour'=>10,'tag'=>'launch-w2-open',
         'title'=>"\xF0\x9F\x8e\x89 ZWEITE WELLE: 100 weitere Lizenzen!",
         'body'=>"Nochmal 100 Lifetime-Zug\xc3\xa4nge f\xc3\xbcr 499\xe2\x82\xac. Nur f\xc3\xbcr 7 Tage!",
         'post'=>"\xF0\x9F\x8e\x89 IHR HABT ES GESCHAFFT \xe2\x80\x94 2. WELLE IST DA!\n\nDie Nachfrage war so gro\xc3\x9f, dass ich nochmal 100 Lifetime-Lizenzen freigeschaltet habe.\n\n[live-counter]\n\nABER: Das ist wirklich die LETZTE Chance. Nach diesen 100 gibt es den Lifetime Deal nie wieder.\n\n499\xe2\x82\xac \xe2\x80\x94 einmalig \xe2\x80\x94 lebenslang \xe2\x80\x94 alle Features inklusive\n\n\xF0\x9F\x91\x86 Gepinntes Video anschauen!",'pin'=>true],

        ['offset'=>11,'hour'=>10,'tag'=>'launch-w2-reminder',
         'title'=>"\xF0\x9F\x92\xaa Deine letzte Chance \xe2\x80\x94 greif zu!",
         'body'=>"Das ist die zweite und letzte Chance auf den Lifetime Deal.",
         'post'=>null,'pin'=>false],

        ['offset'=>13,'hour'=>10,'tag'=>'launch-w2-urgency',
         'title'=>"\xe2\x9a\xa1 Nur noch wenige der 200 Lizenzen \xc3\xbcbrig!",
         'body'=>"Wenn alle 200 weg sind, ist Schluss. F\xc3\xbcr immer.",
         'post'=>"\xe2\x9a\xa1 ES WIRD ENG!\n\n[live-counter]\n\nWenn diese Zahl auf 0 f\xc3\xa4llt, gibt es den Lifetime Deal nie wieder. Nur noch das Monatsabo.\n\nJetzt oder nie. \xF0\x9F\x91\x86",'pin'=>false],

        ['offset'=>14,'hour'=>10,'tag'=>'launch-w2-final-morning',
         'title'=>"\xF0\x9F\x94\x92 ALLERLETZTER TAG \xe2\x80\x94 Lifetime endet HEUTE!",
         'body'=>"Heute 23:59 Uhr ist endg\xc3\xbcltig Schluss.",
         'post'=>"\xF0\x9F\x94\x92 DAS IST DAS ENDE.\n\nHeute um 23:59 Uhr schlie\xc3\x9ft der Lifetime Deal \xe2\x80\x94 f\xc3\xbcr immer.\n\n[live-counter]\n\nDanach gibt es Glulando nur noch als Monatsabo. Kein Lifetime mehr. Niemals.\n\n499\xe2\x82\xac jetzt \xe2\x80\x94 oder monatlich zahlen f\xc3\xbcr immer.\n\n\xF0\x9F\x91\x86 Letzter Call. Gepinntes Video.",'pin'=>false],

        ['offset'=>14,'hour'=>21,'tag'=>'launch-w2-final-evening',
         'title'=>"\xe2\x8f\xb0 Noch 3 Stunden \xe2\x80\x94 dann ist der Deal Geschichte!",
         'body'=>"Um Mitternacht schlie\xc3\x9ft der Lifetime Deal f\xc3\xbcr immer.",
         'post'=>null,'pin'=>false],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        return [
            'slots'   => $this->autoIncrementSlots(),
            'pushes'  => $this->sendScheduledContent(),
            'soldout' => $this->checkSoldOut(),
        ];
    }

    private function autoIncrementSlots(): array
    {
        $lastCheck = $this->getSetting('launch_slot_last_check') ?: '2026-01-01 00:00:00';
        $rows = $this->db->query("SELECT COUNT(*) as cnt FROM audit_log WHERE action='member_ds24_ipn' AND old_value LIKE 'payment:%' AND created_at > ?", [$lastCheck]);
        $n = (int)($rows[0]->cnt ?? 0);
        if ($n > 0) { $c = (int)$this->getSetting('launch_slots_sold'); $this->setSetting('launch_slots_sold', (string)($c + $n)); }
        $this->setSetting('launch_slot_last_check', date('Y-m-d H:i:s'));
        return ['new_sales' => $n];
    }

    private function checkSoldOut(): array
    {
        $total = (int)$this->getSetting('launch_slots_total');
        $sold  = (int)$this->getSetting('launch_slots_sold');
        if ($sold < $total || $total <= 0) return ['sold_out' => false];
        $sentLog = json_decode($this->getSetting('launch_pushes_sent') ?: '[]', true);
        if (in_array('launch-soldout', $sentLog)) return ['sold_out' => true, 'already_sent' => true];
        $this->broadcastPush([
            'title' => "\xF0\x9F\x9b\x91 AUSVERKAUFT \xe2\x80\x94 Alle {$total} Lizenzen vergeben!",
            'body'  => "Der Lifetime Deal ist Geschichte. Danke an alle!",
            'tag'   => 'launch-soldout',
        ]);
        $sentLog[] = 'launch-soldout';
        $this->setSetting('launch_pushes_sent', json_encode($sentLog));
        return ['sold_out' => true, 'push_sent' => true];
    }

    private function sendScheduledContent(): array
    {
        $total = (int)$this->getSetting('launch_slots_total');
        $sold  = (int)$this->getSetting('launch_slots_sold');
        if ($sold >= $total && $total > 0) return ['skipped' => 'sold_out'];

        $dayOffset = $this->getDayOffset();
        $hour = (int)date('H');
        if ($dayOffset === 0 && $hour < self::LAUNCH_HOUR) return ['waiting' => 'before_launch_hour'];
        if ($dayOffset < 0) return ['waiting' => 'before_launch', 'days_left' => abs($dayOffset)];

        $sentLog = json_decode($this->getSetting('launch_pushes_sent') ?: '[]', true);
        $sent = [];

        foreach (self::SERIES as $item) {
            if ($item['offset'] !== $dayOffset || $hour < $item['hour']) continue;
            if (in_array($item['tag'], $sentLog)) continue;

            $postId = null;
            if (!empty($item['post'])) {
                $postId = $this->createPost($item['post'], $item['pin']);
            }
            $this->broadcastPush(['title' => $item['title'], 'body' => $item['body'], 'tag' => $item['tag']]);
            $sentLog[] = $item['tag'];
            $sent[] = ['tag' => $item['tag'], 'post_id' => $postId];
        }

        if (!empty($sent)) $this->setSetting('launch_pushes_sent', json_encode($sentLog));
        return ['day' => $dayOffset, 'hour' => $hour, 'sent' => $sent];
    }

    private function createPost(string $content, bool $pin): ?int
    {
        $wa = $this->db->queryOne("SELECT id FROM webapps WHERE status='active' ORDER BY id LIMIT 1");
        if (!$wa) return null;
        $wid = (int)$wa->id;
        $admin = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id=u.tenant_id WHERE w.id=? AND u.role='admin' ORDER BY u.id LIMIT 1", [$wid]);
        if (!$admin) return null;
        return $this->db->insert(
            "INSERT INTO posts (webapp_id,user_id,content,media_type,likes_count,comments_count,is_pinned,created_at,last_activity_at) VALUES (?,?,?,'none',0,0,?,NOW(),NOW())",
            [$wid, (int)$admin->id, $content, $pin ? 1 : 0]
        ) ?: null;
    }

    private function broadcastPush(array $payload): void
    {
        $webapps = $this->db->query("SELECT id FROM webapps WHERE status='active'");
        $push = new PushService();
        $payload['url'] = $payload['url'] ?? '/dashboard';
        foreach ($webapps as $wa) {
            $wid = is_object($wa) ? (int)$wa->id : (int)$wa['id'];
            try { $push->sendToWebApp($wid, $payload); }
            catch (\Throwable $e) { error_log("[LaunchPush] {$wid}: " . $e->getMessage()); }
        }
    }

    /** Days since launch. 0 = launch day, 1 = day after, -1 = day before */
    private function getDayOffset(): int
    {
        $launch = new \DateTime(self::LAUNCH_DATE);
        $today  = new \DateTime('today');
        return (int)$launch->diff($today)->format('%r%a');
    }

    private function getSetting(string $k): string
    { $r = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key`=?", [$k]); return $r ? ($r->value ?? '') : ''; }

    private function setSetting(string $k, string $v): void
    { $this->db->execute("INSERT INTO platform_settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)", [$k, $v]); }
}
