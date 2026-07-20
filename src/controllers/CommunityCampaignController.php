<?php
/**
 * glulando.de — Community Campaign Controller v1.2 (20.07.2026)
 *
 * Kampagne auf Knopfdruck: generiert eine mehrteilige, verkaufsstarke
 * Post-Serie (Story-Arc) rund um einen Videokurs und plant sie zeitversetzt
 * in scheduled_posts.
 *
 * Dramaturgie (bewaehrter Launch-Funnel, 5-8 Posts):
 *   1 HOOK/PAIN     — Problem aufreissen, Neugier
 *   2 MEHRWERT      — echter Gratis-Tipp aus dem Kurs -> Autoritaet
 *   3 STORY         — Transformation / Vorher-Nachher
 *   4 EINWAND       — typische Ausreden entkraeften
 *   5 SOCIAL PROOF  — Ergebnisse, Vertrauen
 *   6 ANGEBOT       — Kurs vorstellen + klarer CTA (Verknappung + Countdown)
 *   7 LAST CALL     — Dringlichkeit, letzter Aufruf (Countdown)
 *
 * EIN AI-Call liefert die gesamte Serie als JSON -> spart Credits und
 * garantiert einen dramaturgisch zusammenhaengenden Bogen. Der Kurs (Titel,
 * Bullets, Ziel, Zielgruppe, Preis) fliesst als Fakten-Block in den Prompt;
 * optional wird RAG-Wissen (Kurs-Videos) ergaenzt.
 *
 * Verkaufs-Posts (Angebot/Last Call) erhalten: linked_type=course + CTA-Button
 * + Verknappung + Countdown auf launch_price_until (falls gesetzt).
 * Mehrwert-Posts bleiben CTA-frei (80/20-Prinzip) -> Vertrauen zuerst.
 *
 * CTA-Ziel (v1.2): DS24-Checkout, wenn beim Kurs digistore_product_id
 * hinterlegt ist (https://www.digistore24.com/product/{id}) -> direkter Kauf,
 * kuerzester Weg = beste Conversion. Sonst Fallback auf die Kursseite der
 * Subdomain (/courses/{slug}). Kein Post bricht, wenn kein DS24-Link existiert.
 *
 * v1.2: + DS24-Checkout-Prioritaet im CTA. + Vorschau (dry_run) liefert
 *       cta_url/cta_text/countdown/scarcity pro Verkaufs-Post -> Frontend kann
 *       den echten CTA-Button in der Vorschau anzeigen.
 * v1.1: FIX scarcity_hours>0 (sonst kein Banner). + gueltige cta_style.
 *
 * Rein additiv. Kein DB-Schema-Change.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\AdvertLabelEnforcer;

class CommunityCampaignController
{
    private Database $db;

    /** Vordefinierte Bogen-Typen: Beats je Kampagnen-Ziel. */
    private const ARCS = [
        'launch' => ['hook','value','story','objection','proof','offer','lastcall'],
        'value'  => ['hook','value','story','value','proof','offer'],
        'fast'   => ['hook','value','proof','offer','lastcall'],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * POST /admin/community-autopost/campaign
     * Body: course_id, start_date (Y-m-d), interval_days (1-7),
     *       daily_time (HH:MM), arc ('launch'|'value'|'fast'),
     *       tone, dry_run (bool -> nur Vorschau, nichts speichern)
     */
    public function generate(array $params = []): void
    {
        $wid = $this->webappId();
        $in  = json_decode(file_get_contents('php://input'), true) ?: [];

        $courseId = (int)($in['course_id'] ?? 0);
        if (!$courseId) { Response::error('Bitte einen Videokurs waehlen.', 422); return; }

        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, sales_headline, sales_bullets,
                    course_goal, target_audience, price, launch_price, launch_price_until,
                    digistore_product_id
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

        $posts = $this->generateSeries($wid, $course, $beats, $tone);
        if (!$posts) {
            Response::error('KI konnte die Kampagne nicht erstellen. AI-Key pruefen und erneut versuchen.', 500);
            return;
        }

        // CTA-Ziel (DS24-Checkout > Kursseite) + Countdown vorbereiten
        $link      = $this->ctaLink($wid, $course);
        $isCheckout = $this->hasCheckout($course);
        $cdEndTs   = ($course->launch_price_until && strtotime($course->launch_price_until) > time())
            ? strtotime($course->launch_price_until) : 0;
        $countdown = $cdEndTs > 0 ? date('Y-m-d H:i:s', $cdEndTs) : null;

        $planned = [];
        $ts = strtotime("$startDate $time");
        foreach ($posts as $i => $p) {
            $beat    = $beats[$i] ?? 'value';
            $isSell  = in_array($beat, ['offer','lastcall'], true);
            $postTs  = $ts + ($i * $interval * 86400);
            $schedAt = date('Y-m-d H:i:s', $postTs);

            // Verknappungs-Restzeit: bis Countdown-Ende, sonst Default 72h.
            $scHours = 0;
            if ($isSell && !empty($p['scarcity'])) {
                $scHours = $cdEndTs > $postTs ? (int)ceil(($cdEndTs - $postTs) / 3600) : 72;
                $scHours = min(max($scHours, 1), 720);
            }

            $ctaText = $beat === 'lastcall' ? 'Jetzt sichern' : 'Zum Kurs';

            $row = [
                'content'      => $p['content'],
                'scheduled_at' => $schedAt,
                'beat'         => $beat,
                'is_sell'      => $isSell,
            ];
            // v1.2: CTA-/Countdown-/Scarcity-Infos fuer die Vorschau mitgeben.
            if ($isSell && $link) {
                $row['cta_url']       = $link;
                $row['cta_text']      = $ctaText;
                $row['cta_checkout']  = $isCheckout;
                if ($countdown) $row['countdown_until'] = $countdown;
                if ($scHours > 0 && !empty($p['scarcity'])) $row['scarcity_text'] = mb_substr((string)$p['scarcity'], 0, 120);
            }

            if (!$dryRun) {
                $row['id'] = $this->insertScheduled($wid, $p['content'], $schedAt, $beat, $isSell, $courseId, $link, $ctaText, $countdown, $p['scarcity'] ?? null, $scHours);
            }
            $planned[] = $row;
        }

        Response::success([
            'posts'   => $planned,
            'count'   => count($planned),
            'arc'     => $arcKey,
            'dry_run' => $dryRun,
            'course'  => ['id' => (int)$course->id, 'title' => $course->title],
        ], $dryRun ? 'Vorschau erstellt.' : count($planned) . ' Posts als Kampagne geplant.');
    }

    /** Ein AI-Call -> komplette Serie als JSON-Array. */
    private function generateSeries(int $wid, object $course, array $beats, string $tone): ?array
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
        $sys .= "\n\nTONALITAET: {$tone}\n";
        $sys .= "\nABLAUF DER SERIE (genau diese Reihenfolge, ein Post je Punkt):\n" . implode("\n", $order);
        $sys .= "\n\nREGELN PRO POST:\n";
        $sys .= "- 700-1100 Zeichen, kurze Absaetze mit Leerzeilen, max 2 Emojis, Duzen.\n";
        $sys .= "- Zeile 1 = starker Hook. Danach Substanz. Am Ende Frage an die Community ODER (bei Verkaufs-Posts) klarer CTA.\n";
        $sys .= "- KEINE Links in den Text schreiben (Button kommt automatisch). Kurs nur namentlich nennen.\n";
        $sys .= "- Nur Mehrwert/Story-Posts ohne Verkaufsdruck; Verkaufs-Posts duerfen klar zum Kurs auffordern.\n";
        $sys .= "\nANTWORTFORMAT: NUR valides JSON, kein Markdown, keine Backticks. Struktur:\n";
        $sys .= '{"posts":[{"content":"...","scarcity":""}, ...]}';
        $sys .= "\nBei Verkaufs-Posts darfst du \"scarcity\" mit einem kurzen Verknappungs-Text fuellen (z.B. \"Nur diese Woche zum Aktionspreis\"), sonst leer lassen.";
        $sys .= "\nGenau " . count($beats) . " Objekte im Array, in der vorgegebenen Reihenfolge.";

        try {
            $ai    = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $res   = $ai->chat($sys, [['role' => 'user', 'content' => 'Erstelle die komplette Serie als JSON.']], $model, $wid, 0.8, 2600);
            $text  = trim($res['content'] ?? '');
            if ($text === '') return null;

            // JSON robust extrahieren (Backticks/Prefix entfernen)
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
                $c = AdvertLabelEnforcer::enforce($c, 'de', $wid);
                $out[] = ['content' => $c, 'scarcity' => trim((string)($p['scarcity'] ?? ''))];
            }
            return count($out) >= 2 ? array_slice($out, 0, count($beats)) : null;
        } catch (\Throwable $ex) {
            error_log("[Campaign] AI err wid={$wid}: " . $ex->getMessage());
            return null;
        }
    }

    private function insertScheduled(int $wid, string $content, string $schedAt, string $beat, bool $isSell, int $courseId, ?string $link, string $ctaText, ?string $countdown, ?string $scarcity, int $scHours): int
    {
        $userId = $this->adminUserId($wid);

        $ctaUrl = $ctaTextOut = $ctaStyle = null;
        $linkedType = $linkedId = null;
        $cdTarget = $cdLabel = $cdEmoji = null;
        $scText = null; $scHoursOut = null;

        if ($isSell) {
            $linkedType = 'course';
            $linkedId   = $courseId;
            if ($link) {
                $ctaUrl     = $link;
                $ctaTextOut = $ctaText;
                // Gueltige Stile laut ScheduledPostController::VALID_CTA_STYLES.
                $ctaStyle = $beat === 'lastcall' ? 'fire' : 'sunset';
            }
            if ($countdown) {
                $cdTarget = $countdown;
                $cdLabel  = 'Aktion endet';
                $cdEmoji  = "\u{1F525}";
            }
            if ($scarcity !== '' && $scarcity !== null && $scHours > 0) {
                $scText     = mb_substr($scarcity, 0, 120);
                $scHoursOut = $scHours;
            }
        }

        return (int)$this->db->insert(
            "INSERT INTO scheduled_posts
                (webapp_id, user_id, content, media_type, status, is_ai_generated,
                 seeding_source, recurrence, linked_type, linked_id,
                 scarcity_text, scarcity_hours, cta_url, cta_text, cta_style,
                 countdown_target, countdown_label, countdown_emoji, scheduled_at)
             VALUES (?,?,?, 'none','scheduled',1, 'campaign','none', ?,?, ?,?, ?,?,?, ?,?,?, ?)",
            [$wid, $userId, $content, $linkedType, $linkedId,
             $scText, $scHoursOut, $ctaUrl, $ctaTextOut, $ctaStyle,
             $cdTarget, $cdLabel, $cdEmoji, $schedAt]
        );
    }

    /** Hat der Kurs einen DS24-Checkout hinterlegt? */
    private function hasCheckout(object $course): bool
    {
        return !empty($course->digistore_product_id) && preg_match('/^[A-Za-z0-9]+$/', (string)$course->digistore_product_id);
    }

    /**
     * CTA-Ziel: DS24-Checkout (direkter Kauf) wenn digistore_product_id gesetzt,
     * sonst Kursseite auf der Subdomain. Checkout = kuerzester Conversion-Weg.
     */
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

    /** Liste der Kurse fuer den Kampagnen-Picker. */
    public function courses(array $params = []): void
    {
        $wid  = $this->webappId();
        $rows = $this->db->query(
            "SELECT id, title, slug, price, launch_price, launch_price_until, digistore_product_id, status
             FROM courses WHERE webapp_id = ? AND status = 'published'
             ORDER BY updated_at DESC LIMIT 50", [$wid]
        );
        // has_checkout-Flag fuers Frontend (Info: Button geht direkt zum Kauf).
        $out = [];
        foreach (($rows ?: []) as $r) {
            $out[] = [
                'id'           => (int)$r->id,
                'title'        => $r->title,
                'slug'         => $r->slug,
                'price'        => $r->price,
                'launch_price' => $r->launch_price,
                'has_checkout' => !empty($r->digistore_product_id),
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
