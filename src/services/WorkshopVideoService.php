<?php
/**
 * WorkshopVideoService v3.0 — Enhanced Workshop-Videos
 * v3.0: Multi-Slide Ken Burns + B-Roll + Bunny CDN + Auto-Untertitel
 *       Nutzt EnhancedVideoRenderer (gleiche Qualitaet wie Videokurse)
 * v2.0: Kurs-aware Skript-Generierung
 * v1.0: Static Title Card + Audio
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WorkshopVideoService
{
    private Database $db;
    private const WORK_DIR = '/home/glulando/htdocs/glulando.de/storage/workshops';

    public function __construct() { $this->db = Database::getInstance(); }

    public function generate(int $roomId, int $webappId): array
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id=?", [$roomId]);
        if (!$room) return ['success' => false, 'error' => 'Raum nicht gefunden'];

        @mkdir(self::WORK_DIR, 0755, true);

        $courseInfo = $room->target_course_id
            ? $this->loadCourseDetails($webappId, (int)$room->target_course_id) : null;

        $targetMinutes = max(30, min(60, (int)($room->duration_minutes ?: 45)));
        $lang = $this->detectLanguage($webappId);

        // 1) Workshop-Skript generieren
        $script = $this->generateScript($webappId, $room, $courseInfo, $targetMinutes, $lang);
        if (!$script) return ['success' => false, 'error' => 'Skript-Generierung fehlgeschlagen'];

        // 2) TTS: Skript → Audio
        $tts = TtsService::createBestAvailable($webappId);
        if (!$tts) return ['success' => false, 'error' => 'Kein TTS-Provider'];

        $audioFile = self::WORK_DIR . '/ws_' . $roomId . '_' . time() . '.mp3';
        $ttsResult = $tts->synthesize($script['full_text'], $audioFile);
        if (!$ttsResult['success']) return ['success' => false, 'error' => 'TTS: ' . ($ttsResult['error'] ?? 'Fehler')];

        $duration = (int)($ttsResult['duration_seconds'] ?? 0);

        // 3) v3.0: Sektions-Bilder generieren fuer Ken Burns / B-Roll
        $images = $this->generateSectionImages($webappId, $script['sections'] ?? [], $room->title);

        // 4) v3.0: EnhancedVideoRenderer statt statischer Titel-Folie
        $enhanced = new EnhancedVideoRenderer($webappId, $lang);
        $videoResult = $enhanced->render($audioFile, [
            'title'           => $room->title,
            'chapter_number'  => 0,
            'total_chapters'  => 0,
            'topic'           => $room->title,
            'images'          => $images,
        ]);

        // Bilder aufraeumen
        foreach ($images as $img) { if (file_exists($img)) @unlink($img); }

        if (!$videoResult['success']) {
            @unlink($audioFile);
            return ['success' => false, 'error' => 'Render: ' . ($videoResult['error'] ?? 'Fehler')];
        }

        // 5) v3.0: Bunny.net CDN Upload statt lokale Datei
        $videoUrl = null;
        $embedUrl = null;
        $bunnyVideoId = null;
        $bunny = BunnyService::fromWebApp($webappId);

        if ($bunny) {
            $uploadResult = $bunny->uploadFile($videoResult['file'], "Workshop: {$room->title}");
            if ($uploadResult['success'] ?? false) {
                $videoUrl = $uploadResult['stream_url'] ?? null;
                $embedUrl = $uploadResult['embed_url'] ?? null;
                $bunnyVideoId = $uploadResult['video_id'] ?? null;

                // 6) v3.0: Auto-Untertitel hochladen
                if ($bunnyVideoId && $duration > 5) {
                    $this->uploadCaptions($bunny, $bunnyVideoId, $script['full_text'], $duration, $lang);
                }
            }
        }

        // Fallback: lokale URL wenn Bunny nicht verfuegbar
        if (!$videoUrl) {
            $localName = 'ws_' . $roomId . '_' . time() . '.mp4';
            $localDir = '/home/glulando/htdocs/glulando.de/public/uploads/workshops';
            @mkdir($localDir, 0755, true);
            $localPath = $localDir . '/' . $localName;
            rename($videoResult['file'], $localPath);
            $videoUrl = (getenv('APP_URL') ?: 'https://glulando.de') . '/uploads/workshops/' . $localName;
        } else {
            @unlink($videoResult['file']);
        }

        @unlink($audioFile);

        // 7) Room updaten
        $this->db->execute(
            "UPDATE group_coaching_rooms SET evergreen_video_url=?, evergreen_enabled=1, session_mode='evergreen', duration_minutes=?, ai_system_prompt=? WHERE id=?",
            [$embedUrl ?: $videoUrl, max(1, (int)ceil($duration / 60)), $script['system_prompt'] ?? $room->ai_system_prompt, $roomId]
        );

        // 8) Transkript fuer KI-Kontext speichern
        $this->db->insert(
            "INSERT INTO group_coaching_messages (room_id,user_id,role,content,moderation_status) VALUES (?,NULL,'system',?,'approved')",
            [$roomId, '[Workshop-Transkript] ' . mb_substr($script['full_text'], 0, 5000)]
        );

        return [
            'success'        => true,
            'video_url'      => $embedUrl ?: $videoUrl,
            'bunny_video_id' => $bunnyVideoId,
            'duration'       => $duration,
            'provider'       => $tts->getProviderName(),
            'sections'       => count($script['sections'] ?? []),
            'render_mode'    => $videoResult['render_mode'] ?? 'unknown',
            'has_captions'   => (bool)$bunnyVideoId,
            'target_minutes' => $targetMinutes,
        ];
    }

    /** v3.0: Pro Sektion ein Bild generieren (fal.ai oder Fallback-Slide) */
    private function generateSectionImages(int $webappId, array $sections, string $workshopTitle): array
    {
        $images = [];
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $webappId);
        $pexels = new PexelsService();

        foreach (array_slice($sections, 0, 6) as $i => $section) {
            $sectionTitle = $section['title'] ?? "Section " . ($i + 1);

            // Versuch 1: fal.ai KI-Bild
            if (!empty($falKey)) {
                $fal = new FalAiService($falKey);
                $prompt = "Professional workshop slide background for '{$sectionTitle}'. "
                    . "Modern gradient, clean, 16:9, no text, cinematic lighting.";
                $result = $fal->generateImage($prompt, ['size' => 'landscape_16_9']);
                if ($result['success'] && !empty($result['data']['images'][0]['url'])) {
                    $localFile = self::WORK_DIR . '/' . uniqid('ws_bg_') . '.jpg';
                    $imgData = @file_get_contents($result['data']['images'][0]['url']);
                    if ($imgData) { file_put_contents($localFile, $imgData); $images[] = $localFile; continue; }
                }
            }

            // Versuch 2: Pexels Stock-Foto
            if ($pexels->isConfigured()) {
                usleep(300000);
                $photo = $pexels->searchPhoto($this->extractKeywords($sectionTitle), 'landscape');
                if ($photo) { $images[] = $photo; continue; }
            }

            // Fallback: generierter Slide
            $renderer = new VideoRenderService();
            $img = $renderer->generateSlideImage($sectionTitle, $workshopTitle);
            if ($img) $images[] = $img;
        }

        return $images;
    }

    /** v3.0: Untertitel zu Bunny hochladen */
    private function uploadCaptions(BunnyService $bunny, string $videoId, string $text, int $durationSec, string $lang): bool
    {
        try {
            $srt = SrtGeneratorService::fromScript($text, $durationSec * 1000);
            if (empty($srt)) return false;
            sleep(2);
            $label = $lang === 'en' ? 'English' : 'Deutsch';
            return $bunny->addCaptions($videoId, $srt, $lang, $label)['success'] ?? false;
        } catch (\Throwable $e) {
            error_log("Workshop caption upload: " . $e->getMessage());
            return false;
        }
    }

    private function detectLanguage(int $webappId): string
    {
        $wa = $this->db->queryOne("SELECT language FROM webapps WHERE id = ?", [$webappId]);
        return ($wa && ($wa->language ?? '') === 'en') ? 'en' : 'de';
    }

    private function extractKeywords(string $topic): string
    {
        $stop = ['der','die','das','und','fuer','mit','von','zu','ein','eine','wie','the','and','for','with','how','to'];
        $words = preg_split('/[\s\-:]+/', mb_strtolower($topic));
        $words = array_filter($words, fn($w) => mb_strlen($w) > 2 && !in_array($w, $stop));
        return implode(' ', array_slice(array_values($words), 0, 3));
    }

    private function loadCourseDetails(int $wid, int $courseId): ?array
    {
        $c = $this->db->queryOne(
            "SELECT c.title, c.description, c.target_audience, c.course_goal, c.price,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id=c.id) AS lessons,
                    (SELECT GROUP_CONCAT(cv.title ORDER BY cv.sort_order SEPARATOR ', ') FROM course_videos cv WHERE cv.course_id=c.id LIMIT 15) AS lesson_titles
             FROM courses c WHERE c.id=? AND c.webapp_id=?", [$courseId, $wid]);
        if (!$c) return null;

        $prod = $this->db->queryOne("SELECT price_eur, benefits, pain_points, ai_pitch_hint, purchase_url FROM product_catalog WHERE ref_course_id=? AND webapp_id=? AND active=1 LIMIT 1", [$courseId, $wid]);

        return [
            'title' => $c->title, 'description' => $c->description, 'target_audience' => $c->target_audience,
            'goal' => $c->course_goal, 'lessons' => (int)$c->lessons, 'lesson_titles' => $c->lesson_titles,
            'price' => $prod ? (float)$prod->price_eur : ($c->price ? (float)$c->price : null),
            'benefits' => $prod->benefits ?? null, 'pain_points' => $prod->pain_points ?? null,
            'pitch_hint' => $prod->ai_pitch_hint ?? null, 'purchase_url' => $prod->purchase_url ?? null,
        ];
    }

    private function generateScript(int $wid, object $room, ?array $course, int $targetMin, string $lang): ?array
    {
        $key = IntegrationKeyHelper::getKeySafe('gemini', $wid);
        if (!$key) return null;

        $targetWords = $targetMin * 150;
        $tipCount = $targetMin <= 35 ? 3 : ($targetMin <= 50 ? 4 : 5);
        $isEn = $lang === 'en';

        $courseBlock = '';
        if ($course) {
            $courseBlock = "\n\nTARGET COURSE FOR PITCH:\n";
            $courseBlock .= "Title: {$course['title']}\n";
            if ($course['description']) $courseBlock .= "Description: " . mb_substr($course['description'], 0, 300) . "\n";
            if ($course['lessons']) $courseBlock .= "Lessons: {$course['lessons']}" . ($course['lesson_titles'] ? " ({$course['lesson_titles']})" : '') . "\n";
            if ($course['target_audience']) $courseBlock .= "Target audience: {$course['target_audience']}\n";
            if ($course['pain_points']) $courseBlock .= "Pain Points: {$course['pain_points']}\n";
            if ($course['benefits']) $courseBlock .= "Benefits: {$course['benefits']}\n";
            if ($course['price']) $courseBlock .= "Price: " . number_format($course['price'], 0, ',', '.') . " EUR\n";
            if ($course['pitch_hint']) $courseBlock .= "Pitch hint: {$course['pitch_hint']}\n";
        }

        $langInstr = $isEn
            ? "Write ALL text in English. Professional, engaging, conversational."
            : "Schreibe ALLES auf Deutsch. Du-Form, motivierend, praxisnah, authentisch.";

        $prompt = "Create a workshop script ({$targetMin} minutes, approx. {$targetWords} words spoken text).
TOPIC: {$room->title}
DESCRIPTION: {$room->description}{$courseBlock}

{$langInstr}

STRUCTURE:
1. Welcome (1-2 min) — personal, spark curiosity, address pain point
2. Deepen the problem (2-3 min) — why listeners are here, what frustrates them
3. {$tipCount} concrete strategies/tips (4-8 min each) — REAL value, immediately actionable
4. Summary + quick wins (2-3 min)
5. Natural course pitch (3-5 min) — 'This was just the start. In the full course we go much deeper...'

RULES:
- Total approx. {$targetWords} words (= {$targetMin} min speaking time)
- Each tip must be IMMEDIATELY actionable
- The pitch must feel like a logical next step, not a sales push
- NO bullet points — flowing speech text like a real coach
- Reference course lessons in the pitch (show what else they'll learn)

ONLY JSON:
{\"sections\":[{\"title\":\"Section Title\",\"text\":\"Full spoken text for this section...\"},...],\"system_prompt\":\"You are the AI coach for this workshop...\"}";

        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-lite:generateContent?key={$key}");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_TIMEOUT => 90,
            CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['maxOutputTokens' => 12000, 'temperature' => 0.7]])]);
        $res = curl_exec($ch); curl_close($ch);
        $text = json_decode($res, true)['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if (!$text) return null;

        if (preg_match('/\{[\s\S]*\}/m', $text, $m)) {
            $parsed = json_decode($m[0], true);
            if ($parsed && !empty($parsed['sections'])) {
                $parsed['full_text'] = implode("\n\n", array_map(fn($s) => $s['text'], $parsed['sections']));
                return $parsed;
            }
        }
        return null;
    }
}
