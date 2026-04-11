<?php
/**
 * glulando.de — Launch Content Controller v1.0
 * Draft-System: Generate, review, edit launch posts + AI images
 *
 * POST   /api/v1/admin/launch/generate-drafts    — create all drafts from templates
 * GET    /api/v1/admin/launch/drafts              — list all drafts
 * PATCH  /api/v1/admin/launch/drafts/{index}      — edit a draft
 * POST   /api/v1/admin/launch/drafts/{index}/image — generate AI image for one draft
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ImageService;

class LaunchContentController
{
    private Database $db;
    private const SETTINGS_KEY = 'launch_content_drafts';

    // Templates — same as LaunchPushScheduler SERIES but editable
    private const TEMPLATES = [
        ['offset'=>1,'hour'=>10,'tag'=>'launch-d1-morning',
         'push_title'=>'🔥 Die ersten Plaetze sind schon weg!',
         'push_body'=>'Gestern Abend ging es los und der Ansturm ist real.',
         'post'=>"🔥 WOW — was fuer ein Start!\n\nGestern Abend haben wir den Lifetime Deal gestartet und die ersten Plaetze waren innerhalb von Minuten vergeben.\n\n[live-counter]\n\nWer noch nicht zugeschlagen hat: Das Angebotsvideo ist oben angepinnt.\n\n👉 Scrollt hoch zum gepinnten Video-Post!",
         'image_prompt'=>'Excited crowd celebrating a product launch, dynamic energy, modern digital aesthetic'],

        ['offset'=>2,'hour'=>11,'tag'=>'launch-d2-social',
         'push_title'=>'💬 Was die ersten Kaeufer sagen...',
         'push_body'=>'Echte Stimmen aus der Community!',
         'post'=>"💬 Die ersten Stimmen sind da!\n\nFeedback der letzten 24 Stunden:\n\n✅ \"Endlich eine Plattform die alles kann — ohne 10 Tools.\"\n✅ \"Der KI-Coach alleine ist die 499€ wert.\"\n✅ \"Ersten Kurs in 15 Minuten erstellt. Krass.\"\n\n[live-counter]\n\nDu willst dabei sein? 👆 Gepinntes Video anschauen!",
         'image_prompt'=>'Happy customers giving testimonials, five star reviews floating, modern SaaS'],

        ['offset'=>3,'hour'=>10,'tag'=>'launch-d3-halfpoint',
         'push_title'=>'⚡ Halbzeit — ueber die Haelfte vergeben!',
         'push_body'=>'Wer noch rein will: jetzt ist der Moment.',
         'post'=>"⚡ HALBZEIT-UPDATE\n\nTag 3 und schon ueber die Haelfte weg.\n\n[live-counter]\n\nIch weiss nicht ob es eine 2. Welle gibt. Wer den Lifetime Deal will: JETZT handeln.\n\n499€ einmalig. Lebenslang. Alle Features inklusive.",
         'image_prompt'=>'Progress bar almost at 50 percent, urgency clock, modern dark UI'],

        ['offset'=>4,'hour'=>18,'tag'=>'launch-d4-reasons',
         'push_title'=>'💡 3 Gruende fuer den Lifetime Deal',
         'push_body'=>'1 Zahlung, lebenslang Zugang, alle Updates.',
         'post'=>"💡 3 Gruende warum du JETZT zuschlagen solltest:\n\n1️⃣ **Einmal zahlen, fuer immer nutzen.** 499€ und die Plattform gehoert dir.\n\n2️⃣ **Alle Features inklusive.** KI-Telefonie, Funnel-Builder, Kurs-Generator — alles was kommt, kostenlos.\n\n3️⃣ **Der Preis steigt.** Danach nur noch Monatsabo. Lifetime kommt nie wieder.\n\n[live-counter]\n\n👆 Gepinntes Video anschauen!",
         'image_prompt'=>'Three golden keys unlocking a treasure chest, modern digital coaching platform'],

        ['offset'=>5,'hour'=>10,'tag'=>'launch-d5-urgency',
         'push_title'=>'⚠️ Nur noch wenige Plaetze!',
         'push_body'=>'Die 100 Lizenzen sind fast weg.',
         'post'=>"⚠️ Die 1. Welle ist fast ausverkauft!\n\n[live-counter]\n\nMorgen Abend 23:59 schliessen die ersten 100 Lizenzen.\n\nWer sicher gehen will: JETZT zuschlagen.\n\n👉 499€ — einmalig — lebenslang",
         'image_prompt'=>'Almost empty shelf with last few items glowing, scarcity urgency red accents'],

        ['offset'=>6,'hour'=>10,'tag'=>'launch-d6-final-morning',
         'push_title'=>'🚨 LETZTER TAG der 1. Welle!',
         'push_body'=>'Heute 23:59 schliessen die ersten 100 Lizenzen.',
         'post'=>"🚨 LETZTER TAG — 1. Welle schliesst HEUTE!\n\n[live-counter]\n\nUm 23:59 ist Schluss. Kein \"morgen\". Heute ist der Tag.\n\n👆 Gepinntes Video → Angebot sichern",
         'image_prompt'=>'Countdown timer at final hours, red alert, dramatic lighting'],

        ['offset'=>9,'hour'=>10,'tag'=>'launch-w2-open',
         'push_title'=>'🎉 ZWEITE WELLE: 100 weitere Lizenzen!',
         'push_body'=>'Nochmal 100 Lifetime-Zugaenge — nur 7 Tage!',
         'post'=>"🎉 2. WELLE IST DA!\n\nDie Nachfrage war riesig. Nochmal 100 Lifetime-Lizenzen!\n\n[live-counter]\n\nDas ist die LETZTE Chance. Nach diesen 100: nie wieder.\n\n499€ — einmalig — lebenslang\n\n👆 Gepinntes Video anschauen!",
         'image_prompt'=>'Grand reopening celebration, golden tickets, second chance opportunity'],

        ['offset'=>13,'hour'=>10,'tag'=>'launch-w2-urgency',
         'push_title'=>'⚡ Nur noch wenige der 200 uebrig!',
         'push_body'=>'Wenn alle weg sind, ist Schluss.',
         'post'=>"⚡ ES WIRD ENG!\n\n[live-counter]\n\nWenn die Zahl auf 0 faellt, gibt es Lifetime nie wieder. Nur noch Monatsabo.\n\nJetzt oder nie. 👆",
         'image_prompt'=>'Last few golden coins disappearing, now or never, dramatic final countdown'],

        ['offset'=>14,'hour'=>10,'tag'=>'launch-w2-final-morning',
         'push_title'=>'🔒 ALLERLETZTER TAG!',
         'push_body'=>'Heute 23:59 ist endgueltig Schluss.',
         'post'=>"🔒 DAS IST DAS ENDE.\n\nHeute 23:59 schliesst der Lifetime Deal — fuer immer.\n\n[live-counter]\n\nDanach nur noch Monatsabo. Kein Lifetime. Niemals.\n\n499€ jetzt — oder monatlich fuer immer.\n\n👆 Letzter Call.",
         'image_prompt'=>'Vault door closing forever, final opportunity, dramatic cinematic lighting'],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /api/v1/admin/launch/generate-drafts */
    public function generateDrafts(array $params = []): void
    {
        $drafts = [];
        foreach (self::TEMPLATES as $t) {
            $drafts[] = [
                'offset'     => $t['offset'],
                'hour'       => $t['hour'],
                'tag'        => $t['tag'],
                'push_title' => $t['push_title'],
                'push_body'  => $t['push_body'],
                'post'       => $t['post'],
                'image_prompt'=> $t['image_prompt'],
                'image_url'  => null,
                'status'     => 'draft',
                'post_id'    => null,
            ];
        }
        $this->saveDrafts($drafts);
        Response::success(['count' => count($drafts)], count($drafts) . ' Drafts erstellt');
    }

    /** GET /api/v1/admin/launch/drafts */
    public function getDrafts(array $params = []): void
    {
        $drafts = $this->loadDrafts();
        Response::success(['drafts' => $drafts]);
    }

    /** PATCH /api/v1/admin/launch/drafts/{index} */
    public function updateDraft(array $params = []): void
    {
        $index = (int)($params['index'] ?? -1);
        $drafts = $this->loadDrafts();
        if ($index < 0 || $index >= count($drafts)) { Response::error('Ungültiger Index', 404); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $allowed = ['push_title','push_body','post','image_url','status','image_prompt'];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $data)) $drafts[$index][$key] = $data[$key];
        }

        $this->saveDrafts($drafts);
        Response::success(['draft' => $drafts[$index]], 'Gespeichert');
    }

    /** POST /api/v1/admin/launch/drafts/{index}/image — generate AI image */
    public function generateImage(array $params = []): void
    {
        $index = (int)($params['index'] ?? -1);
        $drafts = $this->loadDrafts();
        if ($index < 0 || $index >= count($drafts)) { Response::error('Ungültiger Index', 404); return; }

        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp', 400); return; }

        $prompt = $drafts[$index]['image_prompt'] ?? $drafts[$index]['push_title'] ?? 'launch banner';

        try {
            $img = new ImageService();
            $url = $img->generate($webappId, $prompt, 'landscape_16_9');
            if (!$url) { Response::error('Bildgenerierung fehlgeschlagen — API-Keys pruefen.', 500); return; }

            $drafts[$index]['image_url'] = $url;
            $this->saveDrafts($drafts);
            Response::success(['url' => $url, 'index' => $index], 'Bild generiert');
        } catch (\Throwable $e) {
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
    }

    private function loadDrafts(): array
    {
        $row = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key`=?", [self::SETTINGS_KEY]);
        if (!$row || empty($row->value)) return [];
        return json_decode($row->value, true) ?: [];
    }

    private function saveDrafts(array $drafts): void
    {
        $json = json_encode($drafts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->db->execute(
            "INSERT INTO platform_settings (`key`,`value`) VALUES(?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)",
            [self::SETTINGS_KEY, $json]
        );
    }
}
