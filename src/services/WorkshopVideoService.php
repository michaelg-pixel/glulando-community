<?php
/**
 * WorkshopVideoService v3.1 — Framework-basierte Workshop-Videos
 * v3.1: + WorkshopFrameworkService — KI waehlt bestes Muster nach Zielgruppe
 * v3.0: Multi-Slide Ken Burns + B-Roll + Bunny CDN + Auto-Untertitel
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

        // v3.1: Framework erkennen
        $niche = $courseInfo['target_audience'] ?? ($room->description ?? $room->title);
        $price = $courseInfo['price'] ?? 0;
        $lessons = $courseInfo['lessons'] ?? 5;
        $framework = WorkshopFrameworkService::detect($niche, $room->title, (float)$price, (int)$lessons);

        // 1) Workshop-Skript generieren MIT Framework
        $script = $this->generateScript($webappId, $room, $courseInfo, $targetMinutes, $lang, $framework);
        if (!$script) return ['success' => false, 'error' => 'Skript-Generierung fehlgeschlagen'];

        // 2) TTS: Skript → Audio
        $tts = TtsService::createBestAvailable($webappId);
        if (!$tts) return ['success' => false, 'error' => 'Kein TTS-Provider'];

        $audioFile = self::WORK_DIR . '/ws_' . $roomId . '_' . time() . '.mp3';
        $ttsResult = $tts->synthesize($script['full_text'], $audioFile);
        if (!$ttsResult['success']) return ['success' => false, 'error' => 'TTS: ' . ($ttsResult['error'] ?? 'Fehler')];

        $duration = (int)($ttsResult['duration_seconds'] ?? 0);

        // 3) Sektions-Bilder generieren
        $images = $this->generateSectionImages($webappId, $script['sections'] ?? [], $room->title);

        // 4) EnhancedVideoRenderer
        $enhanced = new EnhancedVideoRenderer($webappId, $lang);
        $videoResult = $enhanced->render($audioFile, [
            'title' => $room->title, 'chapter_number' => 0, 'total_chapters' => 0,
            'topic' => $room->title, 'images' => $images,
        ]);
        foreach ($images as $img) { if (file_exists($img)) @unlink($img); }

        if (!$videoResult['success']) {
            @unlink($audioFile);
            return ['success' => false, 'error' => 'Render: ' . ($videoResult['error'] ?? 'Fehler')];
        }

        // 5) Bunny.net CDN Upload
        $videoUrl = null; $embedUrl = null; $bunnyVideoId = null;
        $bunny = BunnyService::fromWebApp($webappId);
        if ($bunny) {
            $uploadResult = $bunny->uploadFile($videoResult['file'], "Workshop: {$room->title}");
            if ($uploadResult['success'] ?? false) {
                $videoUrl = $uploadResult['stream_url'] ?? null;
                $embedUrl = $uploadResult['embed_url'] ?? null;
                $bunnyVideoId = $uploadResult['video_id'] ?? null;
                if ($bunnyVideoId && $duration > 5) $this->uploadCaptions($bunny, $bunnyVideoId, $script['full_text'], $duration, $lang);
            }
        }
        if (!$videoUrl) {
            $localName = 'ws_' . $roomId . '_' . time() . '.mp4';
            $localDir = '/home/glulando/htdocs/glulando.de/public/uploads/workshops';
            @mkdir($localDir, 0755, true);
            rename($videoResult['file'], $localDir . '/' . $localName);
            $videoUrl = (getenv('APP_URL') ?: 'https://glulando.de') . '/uploads/workshops/' . $localName;
        } else { @unlink($videoResult['file']); }
        @unlink($audioFile);

        // 6) Room updaten
        $this->db->execute(
            "UPDATE group_coaching_rooms SET evergreen_video_url=?, evergreen_enabled=1, session_mode='evergreen', duration_minutes=?, ai_system_prompt=? WHERE id=?",
            [$embedUrl ?: $videoUrl, max(1, (int)ceil($duration / 60)), $script['system_prompt'] ?? $room->ai_system_prompt, $roomId]
        );
        $this->db->insert(
            "INSERT INTO group_coaching_messages (room_id,user_id,role,content,moderation_status) VALUES (?,NULL,'system',?,'approved')",
            [$roomId, '[Workshop-Transkript] ' . mb_substr($script['full_text'], 0, 5000)]
        );

        return [
            'success' => true, 'video_url' => $embedUrl ?: $videoUrl, 'bunny_video_id' => $bunnyVideoId,
            'duration' => $duration, 'provider' => $tts->getProviderName(),
            'sections' => count($script['sections'] ?? []), 'render_mode' => $videoResult['render_mode'] ?? 'unknown',
            'has_captions' => (bool)$bunnyVideoId, 'target_minutes' => $targetMinutes,
            'framework' => $framework, 'framework_name' => WorkshopFrameworkService::getName($framework),
        ];
    }

    private function generateSectionImages(int $webappId, array $sections, string $workshopTitle): array
    {
        $images = []; $falKey = IntegrationKeyHelper::getKeySafe('fal', $webappId); $pexels = new PexelsService();
        foreach (array_slice($sections, 0, 6) as $i => $section) {
            $sectionTitle = $section['title'] ?? "Section " . ($i + 1);
            if (!empty($falKey)) {
                $fal = new FalAiService($falKey);
                $result = $fal->generateImage("Professional workshop slide background for '{$sectionTitle}'. Modern gradient, clean, 16:9, no text, cinematic lighting.", ['size' => 'landscape_16_9']);
                if ($result['success'] && !empty($result['data']['images'][0]['url'])) {
                    $localFile = self::WORK_DIR . '/' . uniqid('ws_bg_') . '.jpg';
                    $imgData = @file_get_contents($result['data']['images'][0]['url']);
                    if ($imgData) { file_put_contents($localFile, $imgData); $images[] = $localFile; continue; }
                }
            }
            if ($pexels->isConfigured()) { usleep(300000); $photo = $pexels->searchPhoto($this->extractKeywords($sectionTitle), 'landscape'); if ($photo) { $images[] = $photo; continue; } }
            $renderer = new VideoRenderService(); $img = $renderer->generateSlideImage($sectionTitle, $workshopTitle); if ($img) $images[] = $img;
        }
        return $images;
    }

    private function uploadCaptions(BunnyService $bunny, string $videoId, string $text, int $durationSec, string $lang): bool
    {
        try { $srt = SrtGeneratorService::fromScript($text, $durationSec * 1000); if (empty($srt)) return false; sleep(2);
            return $bunny->addCaptions($videoId, $srt, $lang, $lang === 'en' ? 'English' : 'Deutsch')['success'] ?? false;
        } catch (\Throwable $e) { error_log("Workshop caption: " . $e->getMessage()); return false; }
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

    /**
     * v3.1: Framework-basierte Skript-Generierung
     */
    private function generateScript(int $wid, object $room, ?array $course, int $targetMin, string $lang, string $framework): ?array
    {
        $key = IntegrationKeyHelper::getKeySafe('gemini', $wid);
        if (!$key) return null;

        $targetWords = $targetMin * 150;
        $isEn = $lang === 'en';

        $courseBlock = '';
        if ($course) {
            $courseBlock = "\n\nTARGET COURSE FOR PITCH:\n"
                . "Title: {$course['title']}\n"
                . ($course['description'] ? "Description: " . mb_substr($course['description'], 0, 300) . "\n" : '')
                . ($course['lessons'] ? "Lessons: {$course['lessons']}" . ($course['lesson_titles'] ? " ({$course['lesson_titles']})" : '') . "\n" : '')
                . ($course['target_audience'] ? "Target audience: {$course['target_audience']}\n" : '')
                . ($course['pain_points'] ? "Pain Points: {$course['pain_points']}\n" : '')
                . ($course['benefits'] ? "Benefits: {$course['benefits']}\n" : '')
                . ($course['price'] ? "Price: " . number_format($course['price'], 0, ',', '.') . " EUR\n" : '')
                . ($course['pitch_hint'] ? "Pitch hint: {$course['pitch_hint']}\n" : '');
        }

        // v3.1: Framework-spezifische Struktur statt hardcodiertem Template
        $frameworkBlock = WorkshopFrameworkService::getStructurePrompt($framework, $targetMin, $lang);
        $frameworkName = WorkshopFrameworkService::getName($framework);

        $langInstr = $isEn
            ? "Write ALL text in English. Professional, engaging, conversational tone."
            : "Schreibe ALLES auf Deutsch. Du-Form, motivierend, praxisnah, authentisch.";

        $prompt = "Create a workshop script ({$targetMin} min, ~{$targetWords} words).
TOPIC: {$room->title}
DESCRIPTION: {$room->description}{$courseBlock}

{$langInstr}

{$frameworkBlock}

RULES:
- Total ~{$targetWords} words (= {$targetMin} min speaking time)
- Each section must be IMMEDIATELY actionable for the viewer
- The pitch must feel like a logical next step, NOT a sales push
- NO bullet points — flowing speech text like a real coach
- Reference specific course lessons in the pitch
- Match the {$frameworkName} style: " . match ($framework) {
    'PAS' => 'Start with strong pain, build urgency, then provide relief',
    'QUICK_WIN' => 'Promise fast results, deliver them step-by-step, build momentum',
    'TRANSFORM' => 'Emotional before/after contrast, clear milestone steps',
    'CASE_STUDY' => 'Data-driven, use specific numbers and metrics, show ROI',
    'MASTERCLASS' => 'Expert authority, deep insights, nuanced strategies',
    'BREAKTHROUGH' => 'Challenge assumptions, create aha-moments, inspire action',
    default => 'Professional and engaging',
} . "

ONLY JSON:
{\"sections\":[{\"title\":\"Section Title\",\"text\":\"Full spoken text...\"},...],\"system_prompt\":\"You are the AI coach...\"}";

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
                $parsed['framework'] = $framework;
                return $parsed;
            }
        }
        return null;
    }
}
