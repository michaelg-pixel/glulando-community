<?php
/**
 * glulando.de — Course Community Announcement Controller v1.1
 * v1.1: + optional image_url im publish() — Hero-Bild aus Launch-Image-Generator
 *
 * Endpoints:
 *  POST /course-coach/community-announcement/preview  — 2 Varianten + passende Spaces
 *  POST /course-coach/community-announcement/publish  — Post in gewaehlten Spaces anlegen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class CourseCommunityAnnouncementController
{
    private Database $db;
    private AiService $ai;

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
            "SELECT id, title, description, target_audience, salespage_id
             FROM courses WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$courseId, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $ctaUrl = "/courses/{$courseId}";
        if ($course->salespage_id) {
            $sp = $this->db->queryOne("SELECT slug FROM landing_pages WHERE id = ?", [$course->salespage_id]);
            if ($sp && $sp->slug) $ctaUrl = "/p/{$sp->slug}";
        }

        $variants = $this->generateVariants($wid, $course, $ctaUrl);
        $spaces   = $this->matchSpaces($wid, $course);

        Response::success([
            'course' => ['id' => (int)$course->id, 'title' => $course->title],
            'variants' => $variants,
            'spaces' => $spaces,
            'cta_url' => $ctaUrl,
        ]);
    }

    public function publish(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $uid = (int) ($user->sub ?? 0);
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $courseId = (int) ($input['course_id'] ?? 0);
        $content  = trim((string) ($input['content'] ?? ''));
        $spaceIds = array_filter(array_map('intval', $input['space_ids'] ?? []));

        // v1.1: Optionales Hero-Bild
        $imageUrl = trim((string) ($input['image_url'] ?? ''));
        // Nur relative URLs (aus SocialMediaRenderer CDN_BASE) oder absolute https erlauben
        if ($imageUrl !== '' && !preg_match('#^(/storage/|https?://)#', $imageUrl)) {
            $imageUrl = '';
        }

        if (!$wid || !$courseId || empty($content) || empty($spaceIds)) {
            Response::error('course_id, content und space_ids benoetigt', 422);
            return;
        }

        $content = mb_substr($content, 0, 5000);

        $placeholders = implode(',', array_fill(0, count($spaceIds), '?'));
        $validSpaces = $this->db->query(
            "SELECT id, name FROM community_spaces
             WHERE webapp_id = ? AND id IN ({$placeholders}) AND status = 'active' AND is_archived = 0",
            array_merge([$wid], $spaceIds)
        );
        if (empty($validSpaces)) {
            Response::error('Keine gueltigen Spaces ausgewaehlt', 422);
            return;
        }

        $created = [];
        foreach ($validSpaces as $space) {
            try {
                // v1.1: image_url + media_url + media_type setzen wenn Bild dabei
                if ($imageUrl !== '') {
                    $postId = $this->db->insert(
                        "INSERT INTO posts
                            (webapp_id, space_id, user_id, content, image_url, media_url, media_type,
                             linked_type, linked_id, is_ai_generated, moderation_status, created_at, last_activity_at)
                         VALUES (?, ?, ?, ?, ?, ?, 'image', 'course', ?, 1, 'approved', NOW(), NOW())",
                        [$wid, (int)$space->id, $uid, $content, $imageUrl, $imageUrl, $courseId]
                    );
                } else {
                    $postId = $this->db->insert(
                        "INSERT INTO posts
                            (webapp_id, space_id, user_id, content,
                             linked_type, linked_id, is_ai_generated, moderation_status, created_at, last_activity_at)
                         VALUES (?, ?, ?, ?, 'course', ?, 1, 'approved', NOW(), NOW())",
                        [$wid, (int)$space->id, $uid, $content, $courseId]
                    );
                }
                $created[] = [
                    'post_id'    => (int) $postId,
                    'space_id'   => (int) $space->id,
                    'space_name' => $space->name,
                ];
            } catch (\Throwable $e) {
                error_log('[CourseAnnouncement] Post-Create fehlgeschlagen fuer Space ' . $space->id . ': ' . $e->getMessage());
            }
        }

        Response::success([
            'published' => count($created),
            'posts'     => $created,
            'has_image' => $imageUrl !== '',
        ]);
    }

    // ═══════════════════════════════════════════════════════
    // AI Variants
    // ═══════════════════════════════════════════════════════

    private function generateVariants(int $wid, object $course, string $ctaUrl): array
    {
        $title = $course->title;
        $audience = $course->target_audience ?: 'meine Community';

        $sys = "Du schreibst Community-Posts fuer einen neuen Online-Kurs-Launch (deutsch, Du-Form).\n"
             . "Erstelle 2 unterschiedliche Varianten:\n"
             . "1. story — persoenlich, warm, erzaehlerisch ('Weiss noch wie ich...'). 60-100 Woerter.\n"
             . "2. launch — feierlich, aktiv, Energie ('Es ist soweit!'). 50-80 Woerter.\n\n"
             . "REGELN:\n"
             . "- Kein uebertriebenes Marketing-Geschwurbel\n"
             . "- Ende: konkrete Einladung\n"
             . "- Keine Ueberschriften, reiner Fliesstext\n"
             . "- 1-2 Emojis max.\n"
             . "- Keine Platzhalter wie {{name}}\n\n"
             . "AUSGABE: NUR valides JSON-Array mit 2 Objekten, kein Markdown.";

        $prompt = "Kurs: \"{$title}\"\nZielgruppe: {$audience}\n\n"
                . "Gib 2 Varianten zurueck:\n"
                . "[\n"
                . "  {\"style\":\"story\", \"label\":\"Persoenlich\",   \"content\":\"...\"},\n"
                . "  {\"style\":\"launch\",\"label\":\"Launch-Vibes\", \"content\":\"...\"}\n"
                . "]";

        try {
            $r = $this->ai->chat($sys, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.85, 1200);
            $parsed = $this->parseJson($r['content'] ?? '');
            if (is_array($parsed) && count($parsed) >= 2) {
                return array_map(function ($v) use ($ctaUrl) {
                    return [
                        'style'   => $v['style'] ?? 'story',
                        'label'   => $v['label'] ?? 'Variante',
                        'content' => trim($v['content'] ?? '') . "\n\n👉 " . $ctaUrl,
                    ];
                }, array_slice($parsed, 0, 2));
            }
        } catch (\Throwable $e) {
            error_log('[CourseAnnouncement] AI-Fehler: ' . $e->getMessage());
        }

        return [
            [
                'style' => 'story',
                'label' => 'Persoenlich',
                'content' => "Hey! 👋\n\nIch habe in den letzten Wochen an etwas gearbeitet, das mir am Herzen liegt — einem kompletten Kurs rund um \"{$title}\". Gedacht fuer alle, die einfach endlich umsetzen wollen.\n\nAb sofort ist er verfuegbar. Schau mal rein, wenn's fuer dich passt.\n\n👉 " . $ctaUrl,
            ],
            [
                'style' => 'launch',
                'label' => 'Launch-Vibes',
                'content' => "🎉 Neuer Kurs ist live: **{$title}**\n\nAlles was du brauchst, in klaren Lektionen — sofort startklar. Wenn du schon lange geliebaeugelt hast, jetzt ist der Moment.\n\n👉 " . $ctaUrl,
            ],
        ];
    }

    // ═══════════════════════════════════════════════════════
    // Smart Space-Matching
    // ═══════════════════════════════════════════════════════

    private function matchSpaces(int $wid, object $course): array
    {
        $spaces = $this->db->query(
            "SELECT id, name, description, icon, access_type
             FROM community_spaces
             WHERE webapp_id = ? AND status = 'active' AND is_archived = 0
             ORDER BY sort_order ASC, name ASC",
            [$wid]
        );
        if (empty($spaces)) return [];

        $keywords = $this->extractKeywords($course->title . ' ' . ($course->target_audience ?? ''));
        $out = [];
        foreach ($spaces as $s) {
            $haystack = mb_strtolower($s->name . ' ' . ($s->description ?? ''));
            $score = 0;
            foreach ($keywords as $kw) {
                if ($kw !== '' && str_contains($haystack, $kw)) $score++;
            }
            $lowName = mb_strtolower($s->name);
            if (str_contains($lowName, 'news') || str_contains($lowName, 'ankuendig') || str_contains($lowName, 'feed') || str_contains($lowName, 'allgemein')) {
                $score += 2;
            }
            $out[] = [
                'id'           => (int) $s->id,
                'name'         => $s->name,
                'description'  => $s->description ?? '',
                'icon'         => $s->icon ?? '💬',
                'access_type'  => $s->access_type ?? 'free',
                'score'        => $score,
                'preselected'  => $score >= 2,
            ];
        }

        $anySelected = false;
        foreach ($out as $s) { if ($s['preselected']) { $anySelected = true; break; } }
        if (!$anySelected && count($out) > 0) {
            usort($out, fn($a, $b) => $b['score'] <=> $a['score']);
            $out[0]['preselected'] = true;
        }

        usort($out, fn($a, $b) => $b['score'] <=> $a['score']);
        return $out;
    }

    private function extractKeywords(string $text): array
    {
        $stop = ['der','die','das','und','oder','mit','ohne','fuer','von','in','im','am','an','zu','zum','zur','auf','aber','ein','eine','einen','dem','den','des','wie','ist','sind','bei','vom','als','es','so','nicht','auch','ich','du','er','sie','wir','ihr','sein','haben','machen','lassen','keine','keinen','kein','mal','schon','nur','noch','mehr','sehr','ja','wenn','dann','wo','was','wann','warum','da','hier','dort','the','a','an','for','of','and','or'];
        $text = mb_strtolower($text);
        $text = preg_replace('/[^a-z0-9aeioeuescoae\s]/u', ' ', $text) ?? $text;
        $parts = preg_split('/\s+/', $text) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if (mb_strlen($p) < 4) continue;
            if (in_array($p, $stop, true)) continue;
            $out[$p] = true;
        }
        return array_keys($out);
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/\[[\s\S]*\]/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }
}
