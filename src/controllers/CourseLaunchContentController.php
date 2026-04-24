<?php
/**
 * glulando.de — Course Launch Content Controller v1.0
 *
 * Generiert einen 7-Tage-Launch-Plan mit Social-Media-Posts und
 * plant ihn direkt in ContentFlow (content_calendar) ein.
 *
 * Narrativ-Struktur:
 *   Tag 1: Teaser       ("Etwas Grosses kommt...")
 *   Tag 2: Launch       ("Es ist da!")
 *   Tag 3: Problem      ("Kennst du das?")
 *   Tag 4: Behind       (Hinter-den-Kulissen)
 *   Tag 5: Social Proof (Erfolge/Case)
 *   Tag 6: FAQ          (Einwand-Behandlung)
 *   Tag 7: Last Call    (Urgency)
 *
 * Endpoints:
 *   POST /course-coach/launch-content/preview   — 7 Post-Drafts
 *   POST /course-coach/launch-content/schedule  — Posts in ContentFlow einplanen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class CourseLaunchContentController
{
    private Database $db;
    private AiService $ai;

    private const DAYS = [
        1 => ['key' => 'teaser',    'icon' => '🎬', 'label' => 'Teaser',        'angle' => 'Kuendige etwas Grosses an, ohne es zu verraten. Neugierig machen, keine Details.'],
        2 => ['key' => 'launch',    'icon' => '🚀', 'label' => 'Launch',        'angle' => 'Feierlich ankuendigen: Der Kurs ist jetzt verfuegbar.'],
        3 => ['key' => 'problem',   'icon' => '💡', 'label' => 'Problem/Loesung','angle' => 'Sprich den Kern-Schmerz der Zielgruppe an und zeig wie der Kurs es loest.'],
        4 => ['key' => 'behind',    'icon' => '🎥', 'label' => 'Behind-the-Scenes','angle' => 'Persoenlich — warum du den Kurs gemacht hast, was dich angetrieben hat.'],
        5 => ['key' => 'proof',     'icon' => '🌟', 'label' => 'Social Proof',  'angle' => 'Erzaehl von einem typischen Erfolg oder einer Mini-Case. Auch hypothetisch ok.'],
        6 => ['key' => 'faq',       'icon' => '❓', 'label' => 'Haeufige Frage','angle' => 'Greif einen typischen Einwand auf ("Ist das was fuer mich wenn...?") und entkraefte ihn.'],
        7 => ['key' => 'lastcall',  'icon' => '⏰', 'label' => 'Last Call',     'angle' => 'Erinnere nochmal — sanfte Dringlichkeit, ohne Fake-Scarcity.'],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public function preview(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }

        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $courseId = (int) ($input['course_id'] ?? 0);
        if (!$wid || !$courseId) { Response::error('course_id fehlt', 422); return; }

        $course = $this->db->queryOne(
            "SELECT id, title, target_audience, salespage_id
             FROM courses WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$courseId, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $ctaUrl = "/courses/{$courseId}";
        if ($course->salespage_id) {
            $sp = $this->db->queryOne("SELECT slug FROM landing_pages WHERE id = ?", [$course->salespage_id]);
            if ($sp && $sp->slug) $ctaUrl = "/p/{$sp->slug}";
        }

        $platform = $this->normalizePlatform($input['platform'] ?? 'instagram');
        $posts = $this->generatePosts($wid, $course, $platform, $ctaUrl);

        // Schon geplant?
        $existing = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM content_calendar
             WHERE webapp_id = ? AND notes LIKE ? AND status IN ('draft','scheduled')",
            [$wid, '%course_launch:' . $courseId . '%']
        );

        Response::success([
            'course_id'       => $courseId,
            'course_title'    => $course->title,
            'platform'        => $platform,
            'posts'           => $posts,
            'already_planned' => ((int)($existing->n ?? 0)) > 0,
            'cta_url'         => $ctaUrl,
        ]);
    }

    public function schedule(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $uid = (int) ($user->sub ?? 0);
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $courseId  = (int) ($input['course_id'] ?? 0);
        $platform  = $this->normalizePlatform($input['platform'] ?? 'instagram');
        $startDate = trim((string) ($input['start_date'] ?? ''));
        $postTime  = trim((string) ($input['post_time'] ?? '10:00'));
        $posts     = $input['posts'] ?? [];

        if (!$wid || !$courseId || empty($posts) || !is_array($posts)) {
            Response::error('course_id + posts benoetigt', 422);
            return;
        }

        // Datum validieren — Standard: morgen
        $startTs = $this->parseStart($startDate, $postTime);
        if (!$startTs) { Response::error('Ungueltiges Startdatum', 422); return; }

        $created = [];
        foreach ($posts as $i => $p) {
            $dayOffset = (int) ($p['day'] ?? ($i + 1)) - 1;
            if ($dayOffset < 0) $dayOffset = $i;
            $scheduledAt = date('Y-m-d H:i:s', $startTs + ($dayOffset * 86400));

            $title    = mb_substr(trim((string)($p['title'] ?? 'Launch Post ' . ($i + 1))), 0, 240);
            $content  = mb_substr(trim((string)($p['content'] ?? '')), 0, 5000);
            $hashtags = $p['hashtags'] ?? [];
            if (empty($title) || empty($content)) continue;

            $id = $this->db->insert(
                "INSERT INTO content_calendar
                    (webapp_id, user_id, title, content, platform, post_type, status,
                     scheduled_at, hashtags, ai_generated, notes, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 'text', 'scheduled', ?, ?, 1, ?, NOW(), NOW())",
                [
                    $wid, $uid, $title, $content, $platform, $scheduledAt,
                    json_encode(array_slice((array)$hashtags, 0, 20)),
                    "course_launch:{$courseId}|day:" . ($dayOffset + 1),
                ]
            );
            $created[] = ['id' => (int) $id, 'day' => $dayOffset + 1, 'scheduled_at' => $scheduledAt];
        }

        Response::success([
            'scheduled_count' => count($created),
            'posts'           => $created,
            'calendar_url'    => '/admin/contentflow',
        ]);
    }

    // ═══════════════════════════════════════════════════════
    // AI Generation
    // ═══════════════════════════════════════════════════════

    private function generatePosts(int $wid, object $course, string $platform, string $ctaUrl): array
    {
        $platformHint = $this->platformStyleHint($platform);

        $daysBrief = '';
        foreach (self::DAYS as $d => $meta) {
            $daysBrief .= "Tag {$d} — {$meta['label']}: {$meta['angle']}\n";
        }

        $sys = "Du bist Top Social-Media-Copywriter (deutsch, Du-Form).\n"
             . "Erstelle einen 7-Tage-Launch-Plan fuer einen Online-Kurs. Jeder Tag hat einen klaren Zweck:\n\n"
             . $daysBrief . "\n"
             . "PLATTFORM: {$platform}\n{$platformHint}\n\n"
             . "REGELN:\n"
             . "- Kein uebertriebenes Marketing-Geschwurbel\n"
             . "- Kein FOMO/Fake-Scarcity\n"
             . "- 1-2 Emojis pro Post max.\n"
             . "- Hashtags: Mix Nische + allgemein\n"
             . "- content_caption enthaelt KEINE Hashtags (die kommen separat)\n"
             . "- Keine Platzhalter wie {{name}}\n\n"
             . "AUSGABE: NUR valides JSON-Array mit 7 Objekten, kein Markdown.";

        $title = $course->title;
        $aud   = $course->target_audience ?: 'die Zielgruppe';

        $prompt = "Kurs: \"{$title}\"\nZielgruppe: {$aud}\nLink im Post (am Ende anfuegen): {$ctaUrl}\n\n"
                . "Gib exakt folgendes JSON zurueck:\n"
                . "[\n"
                . "  {\"day\":1,\"title\":\"...\",\"content_caption\":\"...\",\"hashtags\":[\"...\"]},\n"
                . "  ... (Tag 2-7)\n"
                . "]";

        try {
            $r = $this->ai->chat($sys, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.8, 4000);
            $parsed = $this->parseJson($r['content'] ?? '');
            if (is_array($parsed) && count($parsed) >= 3) {
                return $this->normalizePosts($parsed, $ctaUrl);
            }
        } catch (\Throwable $e) {
            error_log('[LaunchContent] AI-Fehler: ' . $e->getMessage());
        }

        return $this->fallbackPosts($title, $ctaUrl);
    }

    private function normalizePosts(array $raw, string $ctaUrl): array
    {
        $out = [];
        foreach ($raw as $i => $p) {
            $day = (int) ($p['day'] ?? ($i + 1));
            if ($day < 1 || $day > 7) $day = $i + 1;
            $meta = self::DAYS[$day] ?? self::DAYS[1];

            $content = trim((string) ($p['content_caption'] ?? $p['content'] ?? ''));
            if ($content === '') continue;
            // CTA anhaengen wenn fehlt
            if (!str_contains($content, $ctaUrl) && !str_contains($content, 'http')) {
                $content .= "\n\n👉 " . $ctaUrl;
            }

            $out[] = [
                'day'      => $day,
                'icon'     => $meta['icon'],
                'label'    => $meta['label'],
                'title'    => mb_substr(trim((string) ($p['title'] ?? ($meta['label'] . ' · ' . $day))), 0, 200),
                'content'  => $content,
                'hashtags' => array_values(array_slice(array_filter((array) ($p['hashtags'] ?? []), 'is_string'), 0, 15)),
            ];
        }

        // Nach Tag sortieren + auf max 7 begrenzen
        usort($out, fn($a, $b) => $a['day'] <=> $b['day']);
        return array_slice($out, 0, 7);
    }

    private function fallbackPosts(string $title, string $ctaUrl): array
    {
        $fallback = [
            1 => ['Kommt bald …', "Es wird Zeit. Ich arbeite seit Wochen an etwas, das mir wirklich am Herzen liegt. Mehr dazu bald."],
            2 => ["Es ist live: {$title}", "Ab heute verfuegbar — alles was du brauchst, um loszulegen. Schau's dir an.\n\n👉 {$ctaUrl}"],
            3 => ['Kennst du das?', "Der Moment, in dem du weisst: so geht's nicht weiter. Genau hier setzen wir an.\n\n👉 {$ctaUrl}"],
            4 => ['Warum ich das mache', "Weil ich genau diese Fragen selbst hatte. Und weil mir damals jemand gefehlt hat, der's klar erklaert. Jetzt bin ich das.\n\n👉 {$ctaUrl}"],
            5 => ['So laeuft's bei anderen', "Erste Rueckmeldungen kommen rein — und sie zeigen: Die Struktur klickt. Probier's aus.\n\n👉 {$ctaUrl}"],
            6 => ['Ist das was fuer mich?', "Haeufigste Frage: 'Funktioniert das auch bei mir?' Kurz: Ja — wenn du bereit bist, 20 Min am Tag zu investieren.\n\n👉 {$ctaUrl}"],
            7 => ['Kurze Erinnerung', "Falls es bei dir untergegangen ist — der Kurs ist da. Kein Druck, aber wenn's dich seit Tagen juckt: Zeit zum Start.\n\n👉 {$ctaUrl}"],
        ];
        $out = [];
        foreach (self::DAYS as $d => $meta) {
            [$t, $c] = $fallback[$d];
            $out[] = [
                'day' => $d, 'icon' => $meta['icon'], 'label' => $meta['label'],
                'title' => $t, 'content' => $c, 'hashtags' => [],
            ];
        }
        return $out;
    }

    // ═══════════════════════════════════════════════════════
    // Helpers
    // ═══════════════════════════════════════════════════════

    private function normalizePlatform(string $p): string
    {
        $allowed = ['instagram', 'youtube', 'linkedin', 'tiktok', 'facebook', 'twitter', 'blog', 'other'];
        $p = strtolower(trim($p));
        return in_array($p, $allowed, true) ? $p : 'instagram';
    }

    private function platformStyleHint(string $platform): string
    {
        return match ($platform) {
            'instagram' => 'Kurze, kraftvolle Saetze. Zeilenumbrueche fuer Rhythmus. 80-150 Woerter. Hashtags am Ende der Caption.',
            'linkedin'  => 'Professioneller, strukturierter. Gerne Fliesstext mit Absaetzen. 100-200 Woerter. 3-5 Hashtags.',
            'facebook'  => 'Erzaehlender, laenger. Story-orientiert. 100-180 Woerter. Weniger Hashtags (2-4).',
            'twitter'   => 'Prägnant, unter 260 Zeichen Core-Message. Thread-tauglich. 2-4 Hashtags.',
            'tiktok'    => 'Sehr kurz, Hook-lastig. 30-60 Woerter. Trend-affine Hashtags.',
            'youtube'   => 'Als YouTube-Community-Post: 60-120 Woerter, direkt ansprechend.',
            default     => 'Klare, direkte Sprache. 80-150 Woerter.',
        };
    }

    private function parseStart(string $startDate, string $postTime): ?int
    {
        $time = preg_match('/^\d{1,2}:\d{2}$/', $postTime) ? $postTime : '10:00';

        if ($startDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $startDate = date('Y-m-d', strtotime('tomorrow'));
        }

        $ts = strtotime("{$startDate} {$time}:00");
        if (!$ts || $ts < (time() - 86400)) return null;
        return $ts;
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/\[[\s\S]*\]/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }
}
