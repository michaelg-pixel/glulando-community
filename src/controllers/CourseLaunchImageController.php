<?php
/**
 * glulando.de — Course Launch Image Controller v1.0
 *
 * AI-Bild-Generator fuer Launch-Hub-Assets (Announcement Hero-Bild + optional
 * Post-Grafiken fuer den 7-Tage-Plan).
 *
 * Endpoint:
 *  POST /course-coach/launch-image/generate
 *    Body: {
 *      course_id: int,
 *      context: 'announcement'|'launch_plan_day'|'custom',
 *      format?: 'instagram_post'|'facebook_post'|'linkedin_post'|'twitter_post'|'tiktok'|'instagram_story',
 *      prompt?: string,              // falls nicht gesetzt: KI baut eins aus Kurs-Daten
 *      headline?: string,
 *      subline?: string,
 *      day?: int,                    // optional (fuer launch_plan_day)
 *    }
 *
 * Credits: 1 pro Bild (webapp_credits)
 *
 * Nutzt bestehenden SocialMediaRenderer (fal.ai + GD Text-Overlay).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\AiKeyResolver;
use Glulando\Services\FalAiService;
use Glulando\Services\SocialMediaRenderer;

class CourseLaunchImageController
{
    private Database $db;
    private AiService $ai;

    private const ALLOWED_FORMATS = [
        'instagram_post', 'instagram_story', 'facebook_post',
        'linkedin_post', 'twitter_post', 'tiktok',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public function generate(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }

        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $courseId = (int) ($input['course_id'] ?? 0);
        $context  = (string) ($input['context'] ?? 'custom');
        $format   = (string) ($input['format'] ?? 'instagram_post');
        if (!in_array($format, self::ALLOWED_FORMATS, true)) $format = 'instagram_post';

        if (!$wid || !$courseId) { Response::error('course_id fehlt', 422); return; }

        $course = $this->db->queryOne(
            "SELECT id, title, target_audience FROM courses WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$courseId, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        // Credits checken (webapp_credits = admin-level)
        $balance = $this->db->queryOne(
            "SELECT balance FROM webapp_credits WHERE webapp_id = ?",
            [$wid]
        );
        $currentBalance = (int) ($balance->balance ?? 0);
        if ($currentBalance < 1) {
            Response::error('Nicht genug Credits. Bitte Guthaben aufladen.', 402);
            return;
        }

        // fal.ai Service holen
        $keys = AiKeyResolver::resolve($wid);
        $falKey = $keys->fal_api_key ?? null;
        if (!$falKey || strlen($falKey) < 10) {
            Response::error('fal.ai API-Key nicht konfiguriert. Bitte unter Einstellungen → Integrationen hinterlegen.', 422);
            return;
        }
        $fal = new FalAiService($falKey);
        $renderer = new SocialMediaRenderer($fal);

        // Prompt + Overlay-Texte bauen
        [$prompt, $headline, $subline] = $this->buildPromptAndCopy($wid, $course, $input, $context);

        // Bild generieren
        try {
            $result = $renderer->createImage($format, $prompt, $headline, $subline, [
                'text_position' => $input['text_position'] ?? 'bottom',
            ]);
        } catch (\Throwable $e) {
            error_log('[LaunchImage] Renderer-Exception: ' . $e->getMessage());
            Response::error('Bild-Generierung fehlgeschlagen.', 500);
            return;
        }

        if (empty($result['success'])) {
            Response::error('Bild-Generierung fehlgeschlagen: ' . ($result['error'] ?? 'Unbekannter Fehler'), 500);
            return;
        }

        // Credits abziehen
        $this->deductCredit($wid, $context);

        Response::success([
            'image_url' => $result['url'],
            'width'     => $result['width'],
            'height'    => $result['height'],
            'format'    => $format,
            'headline'  => $headline,
            'subline'   => $subline,
            'prompt'    => $prompt,
            'credits_used' => 1,
            'credits_remaining' => max(0, $currentBalance - 1),
        ]);
    }

    // ═══════════════════════════════════════════════════════════════

    /**
     * Erstellt (1) fal.ai-Prompt, (2) Overlay-Headline, (3) Overlay-Subline
     * basierend auf Context + Kurs-Daten. Wenn User prompt/headline selber
     * liefert, werden die genommen — nur leere Felder werden AI-ergaenzt.
     */
    private function buildPromptAndCopy(int $wid, object $course, array $input, string $context): array
    {
        $userPrompt   = trim((string) ($input['prompt']   ?? ''));
        $userHeadline = trim((string) ($input['headline'] ?? ''));
        $userSubline  = trim((string) ($input['subline']  ?? ''));

        // Falls alle 3 Felder gesetzt sind: nichts generieren, direkt nehmen
        if ($userPrompt !== '' && $userHeadline !== '') {
            return [$userPrompt, $userHeadline, $userSubline];
        }

        $title   = $course->title;
        $audience = $course->target_audience ?: '';

        $sys = "Du bist Visual-Brand-Direktor fuer Online-Kurse. Erstellst kurze Text-Bausteine "
             . "fuer Social-Media-Grafiken. Antworte IMMER als valides JSON, ohne Markdown.";

        $contextHint = match ($context) {
            'announcement'     => 'Kontext: Hero-Bild fuer eine Community-Ankuendigung (feierlich, einladend).',
            'launch_plan_day'  => 'Kontext: Post-Grafik fuer einen 7-Tage-Launch-Plan (aufmerksamkeitsstark, scroll-stopper).',
            default            => 'Kontext: Marketing-Grafik fuer einen Online-Kurs.',
        };

        $prompt = "{$contextHint}\n"
               . "Kurs: \"{$title}\"\n"
               . ($audience ? "Zielgruppe: {$audience}\n" : '')
               . "\nGib zurueck:\n"
               . "{\n"
               . '  "fal_prompt": "...",   // englisch, visueller Bildprompt, kein Text im Bild, 20-30 Worte'
               . "\n"
               . '  "headline": "...",     // max 6 Worte deutsch, fuer Text-Overlay'
               . "\n"
               . '  "subline": "..."       // max 8 Worte deutsch, optional'
               . "\n}";

        $aiPrompt = "";
        $aiHeadline = "";
        $aiSubline = "";
        try {
            $r = $this->ai->chat($sys, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.7, 600);
            $parsed = $this->parseJson($r['content'] ?? '');
            if (is_array($parsed)) {
                $aiPrompt   = trim((string) ($parsed['fal_prompt'] ?? ''));
                $aiHeadline = trim((string) ($parsed['headline']   ?? ''));
                $aiSubline  = trim((string) ($parsed['subline']    ?? ''));
            }
        } catch (\Throwable $e) {
            error_log('[LaunchImage] AI-Fehler: ' . $e->getMessage());
        }

        // Fallbacks
        if ($aiPrompt === '') {
            $aiPrompt = "Modern, clean marketing visual for an online course about: {$title}. "
                      . "Vibrant colors, professional aesthetic, abstract background, "
                      . "no text in image, high quality, 4k, editorial style.";
        }
        if ($aiHeadline === '') $aiHeadline = mb_substr($title, 0, 40);

        return [
            $userPrompt   !== '' ? $userPrompt   : $aiPrompt,
            $userHeadline !== '' ? $userHeadline : $aiHeadline,
            $userSubline  !== '' ? $userSubline  : $aiSubline,
        ];
    }

    private function deductCredit(int $webappId, string $context): void
    {
        try {
            $this->db->execute(
                "UPDATE webapp_credits SET balance = GREATEST(0, balance - 1), total_used = total_used + 1 WHERE webapp_id = ?",
                [$webappId]
            );
            $this->db->insert(
                "INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, description, created_at)
                 VALUES (?, -1, 'debit', ?, ?, NOW())",
                [$webappId, "launch_image_{$context}", "Launch-Bild ({$context})"]
            );
        } catch (\Throwable $e) {
            error_log('[LaunchImage] Credit-Deduct Fehler: ' . $e->getMessage());
        }
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/\{[\s\S]*\}/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }
}
