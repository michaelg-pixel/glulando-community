<?php
/**
 * glulando.de — Launch Push Scheduler v2.1
 * v2.1: CRITICAL FIX getDayOffset sign inversion
 * v2.0: Auto-creates community posts + links pushes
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
         'body'=>"Nur 100 Lizenzen \xe2\x80\x94 499\xe2\x82\xac einmalig. Schau jetzt das Video in der Community an!",
         'post'=>null,'pin'=>false],

        ['offset'=>1,'hour'=>10,'tag'=>'launch-d1-morning',
         'title'=>"\xF0\x9F\x94\xa5 Die ersten Plaetze sind schon weg!",
         'body'=>"Gestern Abend ging es los und der Ansturm ist real.",
         'post'=>"\xF0\x9F\x94\xa5 WOW \xe2\x80\x94 was fuer ein Start!\n\nGestern Abend haben wir den Lifetime Deal gestartet und die ersten Plaetze waren innerhalb von Minuten vergeben.\n\n[live-counter]\n\nWer noch nicht zugeschlagen hat: Das Angebotsvideo ist oben angepinnt.\n\n\xF0\x9F\x91\x89 Scrollt hoch zum gepinnten Video-Post!",'pin'=>false],

        ['offset'=>2,'hour'=>11,'tag'=>'launch-d2-social',
         'title'=>"\xF0\x9F\x92\xac Was die ersten Kaeufer sagen...",
         'body'=>"Echte Stimmen aus der Community. Schau rein!",
         'post'=>"\xF0\x9F\x92\xac Die ersten Stimmen sind da!\n\nFeedback der letzten 24 Stunden:\n\n\xe2\x9c\x85 \"Endlich eine Plattform die alles kann \xe2\x80\x94 ohne 10 Tools.\"\n\xe2\x9c\x85 \"Der KI-Coach alleine ist die 499\xe2\x82\xac wert.\"\n\xe2\x9c\x85 \"Ersten Kurs in 15 Minuten erstellt. Krass.\"\n\n[live-counter]\n\nDu willst dabei sein? \xF0\x9F\x91\x86 Gepinntes Video anschauen!",'pin'=>false],

        ['offset'=>3,'hour'=>10,'tag'=>'launch-d3-halfpoint',
         'title'=>"\xe2\x9a\xa1 Halbzeit \xe2\x80\x94 ueber die Haelfte vergeben!",
         'body'=>"Wer noch rein will: jetzt ist der Moment.",
         'post'=>"\xe2\x9a\xa1 HALBZEIT-UPDATE\n\nTag 3 und schon ueber die Haelfte weg.\n\n[live-counter]\n\nIch weiss nicht ob es eine 2. Welle gibt. Wer den Lifetime Deal will: JETZT handeln.\n\n499\xe2\x82\xac einmalig. Lebenslang. Alle Features inklusive.",'pin'=>false],

        ['offset'=>4,'hour'=>18,'tag'=>'launch-d4-reasons',
         'title'=>"\xF0\x9F\x92\xa1 3 Gruende fuer den Lifetime Deal",
         'body'=>"1 Zahlung, lebenslang Zugang, alle Updates.",
         'post'=>"\xF0\x9F\x92\xa1 3 Gruende warum du JETZT zuschlagen solltest:\n\n1\xef\xb8\x8f\xe2\x83\xa3 **Einmal zahlen, fuer immer nutzen.** 499\xe2\x82\xac und die Plattform gehoert dir.\n\n2\xef\xb8\x8f\xe2\x83\xa3 **Alle Features inklusive.** KI-Telefonie, Funnel-Builder, Kurs-Generator \xe2\x80\x94 alles was kommt, kostenlos.\n\n3\xef\xb8\x8f\xe2\x83\xa3 **Der Preis steigt.** Danach nur noch Monatsabo. Lifetime kommt nie wieder.\n\n[live-counter]\n\n\xF0\x9F\x91\x86 Gepinntes Video anschauen!",'pin'=>false],

        ['offset'=>5,'hour'=>10,'tag'=>'launch-d5-urgency',
         'title'=>"\xe2\x9a\xa0\xef\xb8\x8f Nur noch wenige Plaetze!",
         'body'=>"Die 100 Lizenzen sind fast weg.",
         'post'=>"\xe2\x9a\xa0\xef\xb8\x8f Die 1. Welle ist fast ausverkauft!\n\n[live-counter]\n\nMorgen Abend 23:59 schliessen die ersten 100 Lizenzen.\n\nWer sicher gehen will: JETZT zuschlagen.\n\n\xF0\x9F\x91\x89 499\xe2\x82\xac \xe2\x80\x94 einmalig \xe2\x80\x94 lebenslang",'pin'=>false],

        ['offset'=>6,'hour'=>10,'tag'=>'launch-d6-final-morning',
         'title'=>"\xF0\x9F\x9a\xa8 LETZTER TAG der 1. Welle!",
         'body'=>"Heute 23:59 schliessen die ersten 100 Lizenzen.",
         'post'=>"\xF0\x9F\x9a\xa8 LETZTER TAG \xe2\x80\x94 1. Welle schliesst HEUTE!\n\n[live-counter]\n\nUm 23:59 ist Schluss. Kein \"morgen\". Heute ist der Tag.\n\n\xF0\x9F\x91\x86 Gepinntes Video \xe2\x86\x92 Angebot sichern",'pin'=>false],

        ['offset'=>6,'hour'=>20,'tag'=>'launch-d6-final-evening',
         'title'=>"\xe2\x8f\xb3 Noch 4 Stunden!",
         'body'=>"Letzte Chance fuer 499\xe2\x82\xac Lifetime!",
         'post'=>null,'pin'=>false],

        ['offset'=>9,'hour'=>10,'tag'=>'launch-w2-open',
         'title'=>"\xF0\x9F\x8e\x89 ZWEITE WELLE: 100 weitere Lizenzen!",
         'body'=>"Nochmal 100 Lifetime-Zugaenge \xe2\x80\x94 nur 7 Tage!",
         'post'=>"\xF0\x9F\x8e\x89 2. WELLE IST DA!\n\nDie Nachfrage war riesig. Nochmal 100 Lifetime-Lizenzen!\n\n[live-counter]\n\nDas ist die LETZTE Chance. Nach diesen 100: nie wieder.\n\n499\xe2\x82\xac \xe2\x80\x94 einmalig \xe2\x80\x94 lebenslang\n\n\xF0\x9F\x91\x86 Gepinntes Video anschauen!",'pin'=>true],

        ['offset'=>11,'hour'=>10,'tag'=>'launch-w2-reminder',
         'title'=>"\xF0\x9F\x92\xaa Deine letzte Chance!",
         'body'=>"Zweite und letzte Chance auf den Lifetime Deal.",
         'post'=>null,'pin'=>false],

        ['offset'=>13,'hour'=>10,'tag'=>'launch-w2-urgency',
         'title'=>"\xe2\x9a\xa1 Nur noch wenige der 200 uebrig!",
         'body'=>"Wenn alle weg sind, ist Schluss. Fuer immer.",
         'post'=>"\xe2\x9a\xa1 ES WIRD ENG!\n\n[live-counter]\n\nWenn die Zahl auf 0 faellt, gibt es Lifetime nie wieder. Nur noch Monatsabo.\n\nJetzt oder nie. \xF0\x9F\x91\x86",'pin'=>false],

        ['offset'=>14,'hour'=>10,'tag'=>'launch-w2-final-morning',
         'title'=>"\xF0\x9F\x94\x92 ALLERLETZTER TAG!",
         'body'=>"Heute 23:59 ist endgueltig Schluss.",
         'post'=>"\xF0\x9F\x94\x92 DAS IST DAS ENDE.\n\nHeute 23:59 schliesst der Lifetime Deal \xe2\x80\x94 fuer immer.\n\n[live-counter]\n\nDanach nur noch Monatsabo. Kein Lifetime. Niemals.\n\n499\xe2\x82\xac jetzt \xe2\x80\x94 oder monatlich fuer immer.\n\n\xF0\x9F\x91\x86 Letzter Call.",'pin'=>false],

        ['offset'=>14,'hour'=>21,'tag'=>'launch-w2-final-evening',
         'title'=>"\xe2\x8f\xb0 Noch 3 Stunden!",
         'body'=>"Um Mitternacht ist der Deal Geschichte.",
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
        $since = $this->getSetting('launch_slot_last_check') ?: '2026-01-01 00:00:00';
        $rows = $this->db->query("SELECT COUNT(*) as cnt FROM audit_log WHERE action='member_ds24_ipn' AND old_value LIKE 'payment:%' AND created_at > ?", [$since]);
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
        $log = json_decode($this->getSetting('launch_pushes_sent') ?: '[]', true);
        if (in_array('launch-soldout', $log)) return ['sold_out' => true];
        $this->broadcastPush(['title'=>"\xF0\x9F\x9b\x91 AUSVERKAUFT!",
            'body'=>"Alle {$total} Lifetime-Lizenzen vergeben! Warteliste ist offen.",
            'tag'=>'launch-soldout']);
        $log[] = 'launch-soldout';
        $this->setSetting('launch_pushes_sent', json_encode($log));
        return ['sold_out' => true, 'push_sent' => true];
    }

    private function sendScheduledContent(): array
    {
        $total = (int)$this->getSetting('launch_slots_total');
        $sold  = (int)$this->getSetting('launch_slots_sold');
        if ($sold >= $total && $total > 0) return ['skipped' => 'sold_out'];

        $day  = $this->getDayOffset();
        $hour = (int)date('H');
        if ($day === 0 && $hour < self::LAUNCH_HOUR) return ['waiting' => 'before_launch_hour'];

        $log  = json_decode($this->getSetting('launch_pushes_sent') ?: '[]', true);
        $sent = [];

        foreach (self::SERIES as $item) {
            if ($item['offset'] !== $day || $hour < $item['hour']) continue;
            if (in_array($item['tag'], $log)) continue;

            if (!empty($item['post'])) $this->createPost($item['post'], $item['pin']);
            $this->broadcastPush(['title'=>$item['title'],'body'=>$item['body'],'tag'=>$item['tag']]);

            $log[] = $item['tag'];
            $sent[] = $item['tag'];
        }

        if (!empty($sent)) $this->setSetting('launch_pushes_sent', json_encode($log));
        return ['day'=>$day, 'hour'=>$hour, 'sent'=>$sent];
    }

    private function createPost(string $content, bool $pin): ?int
    {
        $wa = $this->db->queryOne("SELECT id FROM webapps WHERE status='active' ORDER BY id LIMIT 1");
        if (!$wa) return null;
        $wid = (int)$wa->id;
        $admin = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id=u.tenant_id WHERE w.id=? AND u.role='admin' ORDER BY u.id LIMIT 1", [$wid]);
        if (!$admin) return null;
        return $this->db->insert(
            "INSERT INTO posts (webapp_id,user_id,content,media_type,likes_count,comments_count,is_pinned,created_at,last_activity_at) VALUES(?,?,?,'none',0,0,?,NOW(),NOW())",
            [$wid, (int)$admin->id, $content, $pin ? 1 : 0]
        ) ?: null;
    }

    private function broadcastPush(array $p): void
    {
        $was = $this->db->query("SELECT id FROM webapps WHERE status='active'");
        $svc = new PushService();
        $p['url'] = $p['url'] ?? '/dashboard';
        foreach ($was as $wa) {
            $id = is_object($wa) ? (int)$wa->id : (int)$wa['id'];
            try { $svc->sendToWebApp($id, $p); } catch (\Throwable $e) { error_log("[LaunchPush] {$id}: ".$e->getMessage()); }
        }
    }

    /** FIXED: $launch->diff($today) returns positive offset for days after launch */
    private function getDayOffset(): int
    {
        $launch = new \DateTime(self::LAUNCH_DATE);
        $today  = new \DateTime('today');
        return (int)$launch->diff($today)->format('%r%a');
    }

    private function getSetting(string $k): string
    { $r = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key`=?",[$k]); return $r?($r->value??''):''; }

    private function setSetting(string $k, string $v): void
    { $this->db->execute("INSERT INTO platform_settings (`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)",[$k,$v]); }
}
