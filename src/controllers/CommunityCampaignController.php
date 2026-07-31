<?php
/**
 * glulando.de — Community Campaign Controller v1.9 (31.07.2026)
 *
 * Kampagne auf Knopfdruck: generiert eine mehrteilige, verkaufsstarke
 * Post-Serie (Story-Arc) rund um einen Videokurs und plant sie zeitversetzt
 * in scheduled_posts.
 *
 * Dramaturgie (Launch-Funnel):
 *   1 HOOK/PAIN · 2 MEHRWERT · 3 STORY · 4 EINWAND · 5 SOCIAL PROOF ·
 *   6 ANGEBOT (CTA+Verknappung+Countdown) · 7 LAST CALL (Countdown)
 *
 * Verkaufs-Posts (Angebot/Last Call) erhalten:
 *  - linked_type=course + CTA-Button (DS24-Checkout > Kursseite)
 *  - Kurs-Thumbnail als Bild
 *  - Countdown mit Button-Deaktivierung (countdown_target + countdown_cta_expires)
 *  - Platzbegrenzung: ECHTER Live-Restplatz-Zaehler aus course_enrollments
 *    (jeder DS24-Kauf schreibt dort ein aktives Enrollment). Endpoint
 *    GET /community/campaign-slots?post_id=X liefert {limit, sold, remaining,
 *    sold_out}. Bei 0 -> Frontend deaktiviert Button + zeigt "Ausverkauft".
 *
 * v1.9: ENTWURFS-KOPPLUNG — Bisher musste ein Kurs veroeffentlicht sein, um
 *       ueberhaupt in der Kampagnen-Auswahl zu erscheinen (courses() filterte
 *       status='published'). Damit war der Kurs waehrend der gesamten
 *       Aufwaerm-Phase (Hook/Mehrwert/Story/Einwand/Proof) oeffentlich
 *       sichtbar — der Angebots-Post war keine Neuigkeit mehr.
 *       Zwei Aenderungen:
 *       (1) courses() liefert auch Entwuerfe (Feld 'status'/'is_draft' zur
 *           Kennzeichnung im Picker).
 *       (2) Ist der gewaehlte Kurs ein Entwurf, setzt generate() courses.
 *           publish_at auf den Zeitpunkt des ANGEBOTS-Posts minus 5 Minuten.
 *           Der bestehende Cron (course-queue-runner.php ::
 *           runCourseScheduledPublish, minutely) schaltet ihn dann live —
 *           der Kurs ist online, kurz bevor der erste CTA im Feed landet.
 *           Der Vorlauf von 5 Minuten verhindert das Rennen zwischen
 *           Post-Publish und Kurs-Publish.
 *       publish_at wird als UTC geschrieben (der Runner vergleicht gegen
 *       NOW(), MySQL laeuft auf UTC) — siehe auch AdminCourseScheduleController
 *       v1.2, der denselben Fix bekommen hat.
 *       Fail-silent: schlaegt das UPDATE fehl, bleibt die Kampagne bestehen.
 * v1.8: TIMING-FIX — Der LAST CALL wurde bisher stur im Tagesraster geplant
 *       (Start + n*Abstand) und der Countdown erst AB diesem Post gestartet.
 *       Folge: Der Last-Call-Post lag z.B. 48h vor Ende im Feed, rutschte
 *       binnen Stunden nach unten und das Angebot verschwand in der Masse,
 *       waehrend der Timer noch lief. Zwei Aenderungen:
 *       (1) COUNTDOWN-ANKER = ERSTER Verkaufs-Post ('offer'), nicht mehr der
 *           letzte. Der Angebots-Post zeigt den Timer damit von Anfang an
 *           tickend; die Aktion endet countdown_hours nach dem Angebot.
 *       (2) LAST CALL wird RUECKWAERTS vom Aktionsende geplant:
 *           scheduled_at = countdown_ende - final_hours (Default 12h),
 *           statt im Tagesraster. Damit passt die Dramaturgie immer zum
 *           Timer, unabhaengig von Abstand und Anzahl der Posts.
 *       Ergaenzend (ausserhalb dieser Datei): src/cron/campaign-pin-runner.php
 *       pinnt den Last-Call-Post nach dem Publish bis zum Countdown-Ende
 *       (is_pinned=1 + boost_until=countdown_target); entpinnt wird er vom
 *       bestehenden runBoostCleanup(). Erkennung ueber cta_style='fire',
 *       das ausschliesslich der Beat 'lastcall' setzt (siehe insertScheduled).
 * v1.7: PREIS-WAHRHEIT-FIX — Die KI erzeugte fuer einen Kurs mit 97 EUR den
 *       Verknappungstext "Nur diese Woche kostenlos!" (Vorfall 24.07.2026).
 *       Unwahre Preisangabe = UWG-Risiko (§ 5 irrefuehrende Werbung).
 *       Zwei Ebenen: (1) Prompt verbietet Gratis-Behauptungen bei bezahlten
 *       Kursen explizit. (2) ScarcityClaimGuard prueft DETERMINISTISCH nach
 *       der Generierung und ersetzt unzulaessige Gratis-Aussagen durch einen
 *       sicheren Standardtext. Ebene 2 ist die eigentliche Absicherung —
 *       Prompts allein sind nicht verlaesslich.
 * v1.6: KALENDER-FIX — insertScheduled() speichert user_id jetzt auf den
 *       EINGELOGGTEN Ersteller (auth_user->sub), nicht mehr pauschal auf den
 *       Tenant-Owner via adminUserId(). Der Kalender (ScheduledPostController::
 *       index) filtert WHERE user_id = <eingeloggter User>; vorher landete die
 *       Kampagne stets auf User 1 (Owner) und war fuer andere Admins (z.B.
 *       User 18) unsichtbar, obwohl korrekt geplant + gepostet. adminUserId()
 *       bleibt Fallback fuer systemseitige Aufrufe ohne Login.
 * v1.5: TIMEZONE-FIX — DB ist UTC, PHP-Default-TZ Europe/Berlin. Inserts fuer
 *       scheduled_at, countdown_target, countdown_cta_expires jetzt via
 *       gmdate() (wie ScheduledPostController v3.2). Vorher landeten Berlin-
 *       Wallclock-Strings in der UTC-DB -> Cron publizierte 2h (CEST) zu
 *       spaet, Countdown endete 2h zu spaet. Die JSON-Vorschau (dry_run)
 *       zeigt weiterhin Lokalzeit (date()) fuer korrekte Anzeige im Modal.
 * v1.4: + slot_limit in scheduled_posts speichern. + public slots()-Endpoint
 *       fuer echten Restplatz-Zaehler (course_enrollments). Loest den Post ueber
 *       posts.id -> scheduled_posts.published_post_id auf -> kein Eingriff in
 *       den grossen ScheduledPostController noetig.
 * v1.3: Thumbnail + countdown_hours + limit_slots (Text) + Formatierung.
 * v1.2: DS24-Checkout + Vorschau-CTA. v1.1: scarcity_hours>0.
 *
 * Rein additiv. DB: 1 neue Spalte scheduled_posts.slot_limit (nullable).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\AdvertLabelEnforcer;
use Glulando\Services\ScarcityClaimGuard;

class CommunityCampaignController
{
    private Database $db;

    /** v1.9: Vorlauf, mit dem ein Entwurfs-Kurs vor dem Angebots-Post live geht. */
    private const PUBLISH_LEAD_SECONDS = 300;

    private const ARCS = [
        'launch' => ['hook','value','story','objection','proof','offer','lastcall'],
        'value'  => ['hook','value','story','value','proof','offer'],
        'fast'   => ['hook','value','proof','offer','lastcall'],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * POST /admin/community-autopost/campaign
     * Body: course_id, start_date, interval_days, daily_time, arc, tone,
     *       countdown_hours (0=aus), limit_slots (0=aus), final_hours, dry_run
     */
    public function generate(array $params = []): void
    {
        $wid = $this->webappId();
        $in  = json_decode(file_get_contents('php://input'), true) ?: [];

        $courseId = (int)($in['course_id'] ?? 0);
        if (!$courseId) { Response::error('Bitte einen Videokurs waehlen.', 422); return; }

        // v1.9: status mitlesen — entscheidet ueber die publish_at-Kopplung.
        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, sales_headline, sales_bullets,
                    course_goal, target_audience, price, launch_price, launch_price_until,
                    digistore_product_id, thumbnail_url, status
             FROM courses WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$courseId, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

        $arcKey    = in_array($in['arc'] ?? 'launch', array_keys(self::ARCS), true) ? $in['arc'] : 'launch';
        $beats     = self::ARCS[$arcKey];
        $tone      = trim((string)($in['tone'] ?? '')) ?: 'motivierend, ehrlich, verkaufsstark ohne marktschreierisch zu sein';
        $interval  = min(max((int)($in['interval_days'] ?? 1), 1), 7);
        $time      = preg_match('/^\d{2}:\d{2}$/', $in['daily_time'] ?? '') ? $in['daily_time'] : '09:00';
        $startDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $in['start_date'] ?? '') ? $in['start_date'] : date('Y-m-d', strtotime('tomorrow'));
        $dryRun    = !empty($in['dry_run']);
        $cdHours   = min(max((int)($in['countdown_hours'] ?? 0), 0), 720);
        $limitSlots = min(max((int)($in['limit_slots'] ?? 0), 0), 100000);

        // v1.8: Vorlauf des Last Calls vor dem Aktionsende (Default 12h).
        $finalHours = min(max((int)($in['final_hours'] ?? 12), 1), 72);

        // v1.7: Effektiver Preis fuer die Wahrheitspruefung der Verknappung.
        $effPrice = ScarcityClaimGuard::effectivePrice($course);

        $posts = $this->generateSeries($wid, $course, $beats, $tone, $effPrice);
        if (!$posts) {
            Response::error('KI konnte die Kampagne nicht erstellen. AI-Key pruefen und erneut versuchen.', 500);
            return;
        }

        $link       = $this->ctaLink($wid, $course);
        $isCheckout = $this->hasCheckout($course);
        $thumb      = trim((string)($course->thumbnail_url ?? '')) ?: null;

        /* v1.5: $ts ist lokaler Unix-Timestamp (strtotime nutzt PHP-TZ Berlin).
           DB-Inserts erfolgen mit gmdate() (UTC), Vorschau mit date() (Lokal). */
        $ts = strtotime("$startDate $time");

        /* v1.8: Countdown-Anker = ERSTER Verkaufs-Post ('offer'). Fehlt dieser
           Beat, faellt der Anker auf 'lastcall' zurueck; gibt es gar keinen
           Verkaufs-Post, auf den Serienstart. */
        $offerIdx    = array_search('offer', $beats, true);
        $lastCallIdx = array_search('lastcall', $beats, true);
        $anchorIdx   = $offerIdx !== false ? (int)$offerIdx : ($lastCallIdx !== false ? (int)$lastCallIdx : -1);
        $anchorTs    = $anchorIdx >= 0 ? $ts + ($anchorIdx * $interval * 86400) : $ts;

        $cdEndTs = 0;
        if ($cdHours > 0) {
            $cdEndTs = $anchorTs + $cdHours * 3600;
        } elseif ($course->launch_price_until && strtotime($course->launch_price_until . ' UTC') > time()) {
            $cdEndTs = strtotime($course->launch_price_until . ' UTC');
        }

        /* v1.8: Last Call rueckwaerts vom Aktionsende planen statt im Raster.
           Clamps: mindestens 1h nach dem Angebots-Post, immer vor dem Ende.
           Passt beides nicht (z.B. sehr kurzer Countdown), bleibt es beim
           regulaeren Raster (lastCallTs = 0). */
        $lastCallTs = 0;
        if ($lastCallIdx !== false && $cdEndTs > 0) {
            $lastCallTs = $cdEndTs - $finalHours * 3600;
            $minTs = $anchorTs + 3600;
            if ($lastCallTs < $minTs)  $lastCallTs = $minTs;
            if ($lastCallTs >= $cdEndTs) $lastCallTs = 0;
        }

        $countdownUtc   = $cdEndTs > 0 ? gmdate('Y-m-d H:i:s', $cdEndTs) : null; // v1.5: UTC fuer DB
        $countdownLocal = $cdEndTs > 0 ? date('Y-m-d H:i:s', $cdEndTs) : null;   // Lokal fuer Vorschau
        $ctaExpiresUtc  = $countdownUtc;

        // Bereits verkaufte Plaetze (fuer Vorschau-Anzeige "noch X von Y").
        $soldNow = $limitSlots > 0 ? $this->soldCount($wid, $courseId) : 0;

        $planned = [];
        foreach ($posts as $i => $p) {
            $beat    = $beats[$i] ?? 'value';
            $isSell  = in_array($beat, ['offer','lastcall'], true);
            $postTs  = $ts + ($i * $interval * 86400);
            // v1.8: Last Call haengt am Aktionsende, nicht am Tagesraster.
            if ($beat === 'lastcall' && $lastCallTs > 0) $postTs = $lastCallTs;
            $schedAtUtc   = gmdate('Y-m-d H:i:s', $postTs); // v1.5: UTC fuer DB
            $schedAtLocal = date('Y-m-d H:i:s', $postTs);   // Lokal fuer Vorschau

            // Verknappungstext: Platzbegrenzung (mit echtem Rest) hat Vorrang.
            $scarcityText = '';
            if ($isSell) {
                if ($limitSlots > 0) {
                    $remaining = max(0, $limitSlots - $soldNow);
                    $scarcityText = "Nur noch {$remaining} von {$limitSlots} Plaetzen frei";
                } elseif (!empty($p['scarcity'])) {
                    // v1.7: Deterministischer Backstop gegen falsche Gratis-Aussagen.
                    $scarcityText = ScarcityClaimGuard::sanitize((string)$p['scarcity'], $effPrice);
                }
            }
            $scHours = 0;
            if ($isSell && $scarcityText !== '') {
                $scHours = $cdEndTs > $postTs ? (int)ceil(($cdEndTs - $postTs) / 3600) : 72;
                $scHours = min(max($scHours, 1), 720);
            }

            $ctaText = $beat === 'lastcall' ? 'Jetzt sichern' : 'Zum Kurs';

            $row = [
                'content'      => $p['content'],
                'scheduled_at' => $schedAtLocal,
                'beat'         => $beat,
                'is_sell'      => $isSell,
            ];
            if ($isSell && $link) {
                $row['cta_url']      = $link;
                $row['cta_text']     = $ctaText;
                $row['cta_checkout'] = $isCheckout;
                if ($thumb)              $row['image_url']       = $thumb;
                if ($countdownLocal)     $row['countdown_until'] = $countdownLocal;
                if ($limitSlots > 0) { $row['slot_limit'] = $limitSlots; $row['slot_sold'] = $soldNow; }
                if ($scarcityText !== '') $row['scarcity_text'] = mb_substr($scarcityText, 0, 120);
                // v1.8: Vorschau-Hinweis fuer den Admin.
                if ($beat === 'lastcall' && $lastCallTs > 0) {
                    $row['pinned_until'] = $countdownLocal;
                    $row['note'] = "Laeuft {$finalHours}h vor Ende und bleibt bis zum Ablauf oben im Feed.";
                }
            }

            if (!$dryRun) {
                $row['id'] = $this->insertScheduled(
                    $wid, $p['content'], $schedAtUtc, $beat, $isSell, $courseId,
                    $link, $ctaText, $countdownUtc, $ctaExpiresUtc, $scarcityText, $scHours,
                    ($isSell ? $thumb : null),
                    ($isSell && $limitSlots > 0 ? $limitSlots : null)
                );
            }
            $planned[] = $row;
        }

        // v1.9: Entwurfs-Kurs geht automatisch kurz vor dem Angebots-Post live.
        $coursePublishAt = $this->scheduleCoursePublish(
            $wid, $courseId, $course, $beats, $anchorIdx, $anchorTs, $lastCallTs, $dryRun
        );

        Response::success([
            'posts'             => $planned,
            'count'             => count($planned),
            'arc'               => $arcKey,
            'dry_run'           => $dryRun,
            'countdown_end'     => $countdownLocal,
            'final_hours'       => $finalHours,
            'course_publish_at' => $coursePublishAt,
            'course'            => ['id' => (int)$course->id, 'title' => $course->title, 'status' => $course->status],
        ], $dryRun ? 'Vorschau erstellt.' : count($planned) . ' Posts als Kampagne geplant.');
    }

    /**
     * v1.9: Setzt courses.publish_at auf den Zeitpunkt des Verkaufs-Ankers
     * minus Vorlauf — aber nur, wenn der Kurs ein Entwurf ist. Der Cron
     * runCourseScheduledPublish() schaltet ihn dann live.
     * Gibt die geplante Lokalzeit zurueck (auch im dry_run, fuer die Vorschau)
     * oder null, wenn nichts zu tun ist.
     * Fail-silent: ein Fehler darf die fertige Kampagne nie kippen.
     */
    private function scheduleCoursePublish(int $wid, int $courseId, object $course, array $beats, int $anchorIdx, int $anchorTs, int $lastCallTs, bool $dryRun): ?string
    {
        try {
            if (($course->status ?? '') !== 'draft' || $anchorIdx < 0) return null;

            // Tatsaechlicher Zeitpunkt des Anker-Posts (Last Call haengt am Ende).
            $publishTs = $anchorTs;
            if (($beats[$anchorIdx] ?? '') === 'lastcall' && $lastCallTs > 0) $publishTs = $lastCallTs;
            $publishTs -= self::PUBLISH_LEAD_SECONDS;

            if (!$dryRun) {
                $this->db->execute(
                    "UPDATE courses SET publish_at = ?
                     WHERE id = ? AND webapp_id = ? AND status = 'draft'",
                    [gmdate('Y-m-d H:i:s', $publishTs), $courseId, $wid]
                );
            }
            return date('Y-m-d H:i:s', $publishTs); // Lokalzeit fuer die Anzeige
        } catch (\Throwable $e) {
            error_log("[Campaign] publish_at wid={$wid} course={$courseId}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * GET /community/campaign-slots?post_id=X  (public, im Feed genutzt)
     * Echter Live-Restplatz-Zaehler. Loest den veroeffentlichten Post ueber
     * scheduled_posts.published_post_id auf, liest slot_limit + linked_id
     * (course) und zaehlt aktive course_enrollments (jeder DS24-Kauf zaehlt).
     * Antwort: {has_limit, limit, sold, remaining, sold_out}.
     */
    public function slots(array $params = []): void
    {
        $postId = (int)($_GET['post_id'] ?? 0);
        if ($postId <= 0) { Response::success(['has_limit' => false]); return; }

        $row = $this->db->queryOne(
            "SELECT sp.slot_limit, sp.linked_id, sp.webapp_id
             FROM scheduled_posts sp
             WHERE sp.published_post_id = ? AND sp.seeding_source = 'campaign'
               AND sp.slot_limit IS NOT NULL AND sp.linked_type = 'course'
             LIMIT 1",
            [$postId]
        );
        if (!$row || (int)$row->slot_limit <= 0) { Response::success(['has_limit' => false]); return; }

        $limit = (int)$row->slot_limit;
        $sold  = $this->soldCount((int)$row->webapp_id, (int)$row->linked_id);
        $remaining = max(0, $limit - $sold);

        Response::success([
            'has_limit' => true,
            'limit'     => $limit,
            'sold'      => $sold,
            'remaining' => $remaining,
            'sold_out'  => $remaining <= 0,
        ]);
    }

    /** Aktive Kaeufe eines Kurses (DS24 + Stripe + Funnel etc.). */
    private function soldCount(int $wid, int $courseId): int
    {
        $r = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM course_enrollments
             WHERE course_id = ? AND webapp_id = ? AND status = 'active'",
            [$courseId, $wid]
        );
        return $r ? (int)$r->c : 0;
    }

    /** Ein AI-Call -> komplette Serie als JSON-Array. */
    private function generateSeries(int $wid, object $course, array $beats, string $tone, float $effPrice = 0.0): ?array
    {
        $bullets = [];
        if (!empty($course->sales_bullets)) {
            $b = is_string($course->sales_bullets) ? json_decode($course->sales_bullets, true) : $course->sales_bullets;
            if (is_array($b)) $bullets = array_slice(array_filter(array_map('strval', $b)), 0, 6);
        }
        $priceTxt = $course->launch_price && (float)$course->launch_price > 0
            ? number_format((float)$course->launch_price, 0, ',', '.') . ' EUR (Aktionspreis)'
            : ($course->price ? number_format((float)$course->price, 0, ',', '.') . ' EUR' : 'siehe Kursseite');

        $beatDesc = [
            'hook'      => 'HOOK/PAIN: Reisse das groesste Problem der Zielgruppe auf. Scrollstopp in Zeile 1. KEINE Kurs-Erwaehnung, KEIN Link.',
            'value'     => 'MEHRWERT: Liefere EINEN konkreten, sofort umsetzbaren Gratis-Tipp aus dem Kursthema. Beweise Kompetenz. KEIN Verkauf, KEIN Link.',
            'story'     => 'STORY: Erzaehle eine kurze Transformations-/Vorher-Nachher-Geschichte (darf beispielhaft/anonym sein). Emotion + Hoffnung. Kein harter Verkauf.',
            'objection' => 'EINWAND-KILLER: Nimm die haeufigste Ausrede ("keine Zeit/kein Geld/zu spaet") und entkraefte sie ehrlich. Sanfter Bezug zum Kurs erlaubt.',
            'proof'     => 'SOCIAL PROOF: Zeige, dass es funktioniert (Ergebnisse, Zahlen, Erfahrungen). Vertrauen aufbauen. Sanfter Bezug zum Kurs erlaubt.',
            'offer'     => 'ANGEBOT: Stelle den Kurs klar vor — was drin ist, fuer wen, welches Ergebnis. Klarer Call-to-Action zum Beitritt. Verknappung erlaubt.',
            'lastcall'  => 'LAST CALL: Letzter Aufruf. Dringlichkeit + Zusammenfassung des Nutzens. Starker CTA. Verknappung.',
        ];

        $order = [];
        foreach ($beats as $i => $b) { $order[] = ($i + 1) . '. ' . ($beatDesc[$b] ?? $beatDesc['value']); }

        $ragBlock = '';
        try {
            $rag    = new RagService($wid);
            $chunks = $rag->retrieve($wid, mb_substr(($course->title ?? '') . ' ' . ($course->course_goal ?? ''), 0, 300));
            if (!empty($chunks)) {
                $ctx = $rag->buildContextBlock(array_slice($chunks, 0, 3));
                if ($ctx !== '') $ragBlock = "\n\nZUSAETZLICHES KURS-WISSEN (fuer echte Tipps nutzen, nicht woertlich zitieren):\n" . $ctx;
            }
        } catch (\Throwable $e) { /* optional */ }

        $sys  = "Du bist ein erfahrener Copywriter fuer verkaufsstarke Community-Posts auf Deutsch.\n";
        $sys .= "Erstelle eine zusammenhaengende KAMPAGNEN-SERIE aus " . count($beats) . " Posts, die auf einen Videokurs hinfuehren und am Ende verkaufen.\n\n";
        $sys .= "KURS-FAKTEN:\n";
        $sys .= "- Titel: \"{$course->title}\"\n";
        if ($course->sales_headline)  $sys .= "- Headline: {$course->sales_headline}\n";
        if ($course->course_goal)     $sys .= "- Ziel/Ergebnis: " . mb_substr($course->course_goal, 0, 300) . "\n";
        if ($course->target_audience) $sys .= "- Zielgruppe: " . mb_substr($course->target_audience, 0, 200) . "\n";
        if ($bullets) $sys .= "- Inhalte: " . implode('; ', $bullets) . "\n";
        $sys .= "- Preis: {$priceTxt}\n";
        $sys .= $ragBlock;

        // v1.7: Preis-Wahrheit als harte Regel im Prompt.
        if ($effPrice > 0.0) {
            $sys .= "\n\nWICHTIGE PREIS-REGEL (NICHT VERLETZEN):\n";
            $sys .= "Dieser Kurs ist KOSTENPFLICHTIG ({$priceTxt}).\n";
            $sys .= "- Behaupte NIEMALS, der Kurs sei kostenlos, gratis, umsonst, geschenkt oder free.\n";
            $sys .= "- Auch nicht zeitlich begrenzt (\"nur diese Woche kostenlos\" ist VERBOTEN).\n";
            $sys .= "- Verknappung immer ueber Zeit/Plaetze/Aktionspreis, niemals ueber Kostenlosigkeit.\n";
            $sys .= "- Unwahre Preisangaben sind rechtswidrig (irrefuehrende Werbung).\n";
        }

        $sys .= "\n\nTONALITAET: {$tone}\n";
        $sys .= "\nABLAUF DER SERIE (genau diese Reihenfolge, ein Post je Punkt):\n" . implode("\n", $order);
        $sys .= "\n\nFORMATIERUNG (SEHR WICHTIG fuer Lesbarkeit auf dem Handy):\n";
        $sys .= "- Schreibe in KURZEN Absaetzen mit je 1-2 Saetzen.\n";
        $sys .= "- Trenne JEDEN Absatz mit einer LEERZEILE (\\n\\n). Niemals ein Textblock am Stueck.\n";
        $sys .= "- Zeile 1 = Hook (max 1 Satz), danach Leerzeile.\n";
        $sys .= "- Nutze wo sinnvoll kurze Aufzaehlungen mit einem fuehrenden Emoji oder Bindestrich je Zeile.\n";
        $sys .= "- Letzte Zeile = Frage an die Community ODER (bei Verkaufs-Posts) klarer Handlungsaufruf, auf EIGENER Zeile.\n";
        $sys .= "\nWEITERE REGELN PRO POST:\n";
        $sys .= "- 700-1100 Zeichen, max 2 Emojis gesamt, Duzen.\n";
        $sys .= "- KEINE Links/URLs in den Text schreiben (Button kommt automatisch). Kurs nur namentlich nennen.\n";
        $sys .= "- Nur Mehrwert/Story-Posts ohne Verkaufsdruck; Verkaufs-Posts duerfen klar zum Kurs auffordern.\n";
        $sys .= "\nANTWORTFORMAT: NUR valides JSON, kein Markdown, keine Backticks. Struktur:\n";
        $sys .= '{"posts":[{"content":"...","scarcity":""}, ...]}';
        $sys .= "\nIm content-Feld die Leerzeilen als \\n\\n schreiben (echte Zeilenumbrueche im JSON-String).";
        $sys .= "\nBei Verkaufs-Posts darfst du \"scarcity\" mit einem kurzen Verknappungs-Text fuellen (z.B. \"Nur fuer kurze Zeit zum Aktionspreis\"), sonst leer lassen.";
        if ($effPrice > 0.0) {
            $sys .= "\nDer scarcity-Text darf NIEMALS behaupten, der Kurs sei kostenlos oder gratis.";
        }
        $sys .= "\nGenau " . count($beats) . " Objekte im Array, in der vorgegebenen Reihenfolge.";

        try {
            $ai    = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $res   = $ai->chat($sys, [['role' => 'user', 'content' => 'Erstelle die komplette Serie als JSON.']], $model, $wid, 0.8, 2800);
            $text  = trim($res['content'] ?? '');
            if ($text === '') return null;

            $text = preg_replace('/^```(?:json)?|```$/m', '', $text);
            $s = strpos($text, '{'); $e = strrpos($text, '}');
            if ($s === false || $e === false) return null;
            $json = substr($text, $s, $e - $s + 1);
            $data = json_decode($json, true);
            if (!is_array($data) || empty($data['posts']) || !is_array($data['posts'])) return null;

            $out = [];
            foreach ($data['posts'] as $p) {
                $c = trim((string)($p['content'] ?? ''));
                if ($c === '') continue;
                $c = $this->tidyFormatting($c);
                $c = AdvertLabelEnforcer::enforce($c, 'de', $wid);
                // v1.7: Auch der Post-Text darf bei bezahlten Kursen keine
                // Gratis-Behauptung enthalten -> geloggt zur Nachverfolgung.
                if ($effPrice > 0.0 && ScarcityClaimGuard::claimsFree($c)) {
                    error_log("[Campaign] WARN wid={$wid} course={$course->id}: Post-Text behauptet Kostenlosigkeit trotz Preis {$effPrice} EUR.");
                }
                $out[] = ['content' => $c, 'scarcity' => trim((string)($p['scarcity'] ?? ''))];
            }
            return count($out) >= 2 ? array_slice($out, 0, count($beats)) : null;
        } catch (\Throwable $ex) {
            error_log("[Campaign] AI err wid={$wid}: " . $ex->getMessage());
            return null;
        }
    }

    /** Formatierung nachbessern, falls die KI Blocktext liefert. */
    private function tidyFormatting(string $c): string
    {
        $c = str_replace(["\r\n", "\r"], "\n", $c);
        $c = preg_replace("/\n{3,}/", "\n\n", $c);
        if (mb_strlen($c) > 300 && strpos($c, "\n\n") === false) {
            $sentences = preg_split('/(?<=[.!?])\s+/u', $c) ?: [$c];
            $chunks = []; $buf = '';
            foreach ($sentences as $k => $sen) {
                $buf .= ($buf === '' ? '' : ' ') . $sen;
                if (($k + 1) % 2 === 0) { $chunks[] = trim($buf); $buf = ''; }
            }
            if ($buf !== '') $chunks[] = trim($buf);
            $c = implode("\n\n", array_filter($chunks));
        }
        return trim($c);
    }

    private function insertScheduled(int $wid, string $content, string $schedAt, string $beat, bool $isSell, int $courseId, ?string $link, string $ctaText, ?string $countdown, ?string $ctaExpires, string $scarcity, int $scHours, ?string $imageUrl, ?int $slotLimit): int
    {
        /* v1.6: FIX — user_id = eingeloggter Ersteller, nicht pauschal Tenant-Owner.
           Der Kalender (ScheduledPostController::index) filtert WHERE user_id =
           <eingeloggter User>. Vorher schrieb adminUserId() stets den Owner
           (User 1) -> Kampagne war fuer andere Admins (z.B. User 18) im Kalender
           unsichtbar. adminUserId() bleibt Fallback fuer Aufrufe ohne Login. */
        $loggedInUid = (int)($GLOBALS['auth_user']->sub ?? 0);
        $userId = $loggedInUid > 0 ? $loggedInUid : $this->adminUserId($wid);

        $ctaUrl = $ctaTextOut = $ctaStyle = null;
        $linkedType = $linkedId = null;
        $cdTarget = $cdLabel = $cdEmoji = $cdCtaExpires = null;
        $scText = null; $scHoursOut = null;
        $imgOut = null; $mediaType = 'none';
        $slotOut = null;

        if ($isSell) {
            $linkedType = 'course';
            $linkedId   = $courseId;
            if ($link) {
                $ctaUrl     = $link;
                $ctaTextOut = $ctaText;
                /* v1.8: 'fire' markiert den Last Call. campaign-pin-runner.php
                   erkennt den Post daran und pinnt ihn bis Countdown-Ende. */
                $ctaStyle   = $beat === 'lastcall' ? 'fire' : 'sunset';
            }
            if ($countdown) {
                $cdTarget = $countdown;
                $cdLabel  = 'Aktion endet';
                $cdEmoji  = "\u{1F525}";
                if ($ctaExpires) $cdCtaExpires = $ctaExpires;
            }
            if ($scarcity !== '' && $scHours > 0) {
                $scText     = mb_substr($scarcity, 0, 120);
                $scHoursOut = $scHours;
            }
            if ($imageUrl) { $imgOut = $imageUrl; }
            if ($slotLimit && $slotLimit > 0) { $slotOut = $slotLimit; }
        }

        return (int)$this->db->insert(
            "INSERT INTO scheduled_posts
                (webapp_id, user_id, content, media_type, image_url, status, is_ai_generated,
                 seeding_source, recurrence, linked_type, linked_id,
                 scarcity_text, scarcity_hours, slot_limit, cta_url, cta_text, cta_style,
                 countdown_target, countdown_label, countdown_emoji, countdown_cta_expires, scheduled_at)
             VALUES (?,?,?, ?,?, 'scheduled',1, 'campaign','none', ?,?, ?,?,?, ?,?,?, ?,?,?,?, ?)",
            [$wid, $userId, $content, $mediaType, $imgOut, $linkedType, $linkedId,
             $scText, $scHoursOut, $slotOut, $ctaUrl, $ctaTextOut, $ctaStyle,
             $cdTarget, $cdLabel, $cdEmoji, $cdCtaExpires, $schedAt]
        );
    }

    private function hasCheckout(object $course): bool
    {
        return !empty($course->digistore_product_id) && preg_match('/^[A-Za-z0-9]+$/', (string)$course->digistore_product_id);
    }

    private function ctaLink(int $wid, object $course): ?string
    {
        if ($this->hasCheckout($course)) {
            return 'https://www.digistore24.com/product/' . (string)$course->digistore_product_id;
        }
        $tn = $this->db->queryOne(
            "SELECT subdomain FROM tenants WHERE id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$wid]
        );
        $sub = $tn->subdomain ?? 'app';
        $path = $course->slug ? ('/courses/' . $course->slug) : ('/courses/' . $course->id);
        return "https://{$sub}.glulando.de{$path}";
    }

    private function adminUserId(int $wid): int
    {
        $row = $this->db->queryOne(
            "SELECT t.owner_user_id AS id FROM webapps w JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ? AND t.owner_user_id IS NOT NULL LIMIT 1", [$wid]
        );
        if ($row && (int)$row->id) return (int)$row->id;
        $row = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]
        );
        return $row ? (int)$row->id : (int)($GLOBALS['auth_user']->sub ?? 0);
    }

    /**
     * Liste der Kurse fuer den Kampagnen-Picker.
     * v1.9: Entwuerfe sind jetzt waehlbar — sie gehen automatisch mit dem
     * Angebots-Post live (siehe scheduleCoursePublish). Veroeffentlichte
     * Kurse stehen oben, damit sich am gewohnten Verhalten nichts aendert.
     */
    public function courses(array $params = []): void
    {
        $wid  = $this->webappId();
        $rows = $this->db->query(
            "SELECT id, title, slug, price, launch_price, launch_price_until,
                    digistore_product_id, thumbnail_url, status, publish_at
             FROM courses
             WHERE webapp_id = ? AND status IN ('published','draft')
             ORDER BY (status = 'published') DESC, updated_at DESC LIMIT 50", [$wid]
        );
        $out = [];
        foreach (($rows ?: []) as $r) {
            $out[] = [
                'id'           => (int)$r->id,
                'title'        => $r->title,
                'slug'         => $r->slug,
                'price'        => $r->price,
                'launch_price' => $r->launch_price,
                'status'       => $r->status,
                'is_draft'     => $r->status === 'draft',
                'has_checkout' => !empty($r->digistore_product_id),
                'has_thumb'    => !empty($r->thumbnail_url),
            ];
        }
        Response::success(['courses' => $out]);
    }

    private function webappId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        $uid = (int)$u->sub;
        $sa  = ($u->role ?? '') === 'superadmin';
        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if (!$override && !empty($GLOBALS['webapp_id'])) $override = (int)$GLOBALS['webapp_id'];
        if (!$override) {
            $row = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($row && $row->active_webapp_id) $override = (int)$row->active_webapp_id;
        }
        if ($override) {
            $w = $sa
                ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$override])
                : $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ? AND t.owner_user_id = ? AND w.status = 'active'", [$override, $uid]);
            if ($w) return (int)$w->id;
        }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}
