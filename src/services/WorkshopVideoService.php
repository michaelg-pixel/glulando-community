<?php
/**
 * WorkshopVideoService v2.0 — Kurs-aware Workshop-Videos
 * v2.0: Lädt Kurs-Details für gezielten Pitch, Dauer 30-60 Min aus Payload
 * v1.0: KI-Skript → TTS-Audio → MP4 (Audio + Titel-Slide)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WorkshopVideoService
{
    private Database $db;
    private const WORK_DIR = '/home/glulando/htdocs/glulando.de/storage/workshops';
    private const PUBLIC_DIR = '/home/glulando/htdocs/glulando.de/public/uploads/workshops';

    public function __construct() { $this->db = Database::getInstance(); }

    public function generate(int $roomId, int $webappId): array
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id=?",[$roomId]);
        if (!$room) return ['success'=>false,'error'=>'Raum nicht gefunden'];

        @mkdir(self::WORK_DIR, 0755, true);
        @mkdir(self::PUBLIC_DIR, 0755, true);

        // Kurs-Details laden wenn target_course_id gesetzt
        $courseInfo = null;
        if ($room->target_course_id) {
            $courseInfo = $this->loadCourseDetails($webappId, (int)$room->target_course_id);
        }

        // Ziel-Dauer: 30-60 Min aus Room-Config
        $targetMinutes = max(30, min(60, (int)($room->duration_minutes ?: 45)));

        // 1) Workshop-Skript generieren
        $script = $this->generateScript($webappId, $room, $courseInfo, $targetMinutes);
        if (!$script) return ['success'=>false,'error'=>'Skript-Generierung fehlgeschlagen'];

        // 2) TTS: Skript → Audio
        $tts = TtsService::createBestAvailable($webappId);
        if (!$tts) return ['success'=>false,'error'=>'Kein TTS-Provider'];

        $audioFile = self::WORK_DIR . '/ws_' . $roomId . '_' . time() . '.mp3';
        $ttsResult = $tts->synthesize($script['full_text'], $audioFile);
        if (!$ttsResult['success']) return ['success'=>false,'error'=>'TTS: '.($ttsResult['error']??'Fehler')];

        $duration = (int)($ttsResult['duration_seconds'] ?? 0);

        // 3) Video: Audio + Titel-Slide → MP4
        $videoFile = self::PUBLIC_DIR . '/ws_' . $roomId . '_' . time() . '.mp4';
        $videoOk = $this->createVideo($audioFile, $room->title, $videoFile);
        if ($videoOk) @unlink($audioFile);

        $fullUrl = (getenv('APP_URL') ?: 'https://glulando.de') . '/uploads/workshops/' . basename($videoFile);

        // 4) Room updaten
        $this->db->execute(
            "UPDATE group_coaching_rooms SET evergreen_video_url=?, evergreen_enabled=1, session_mode='evergreen', duration_minutes=?, ai_system_prompt=? WHERE id=?",
            [$fullUrl, max(1, (int)ceil($duration / 60)), $script['system_prompt'] ?? $room->ai_system_prompt, $roomId]
        );

        // 5) Transkript für KI-Kontext
        $this->db->insert(
            "INSERT INTO group_coaching_messages (room_id,user_id,role,content,moderation_status) VALUES (?,NULL,'system',?,'approved')",
            [$roomId, '[Workshop-Transkript] ' . mb_substr($script['full_text'], 0, 5000)]
        );

        return ['success'=>true,'video_url'=>$fullUrl,'duration'=>$duration,'provider'=>$tts->getProviderName(),'sections'=>count($script['sections']??[]),'target_minutes'=>$targetMinutes];
    }

    /** Kurs-Details laden (Lektionen, Preis, Benefits) */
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

    /** KI generiert Workshop-Skript — angepasst an Kurs + Dauer */
    private function generateScript(int $wid, object $room, ?array $course, int $targetMin): ?array
    {
        $key = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini', $wid);
        if (!$key) return null;

        // Wortanzahl basierend auf Ziel-Dauer (ca. 150 Woerter/Min gesprochen)
        $targetWords = $targetMin * 150;
        $tipCount = $targetMin <= 35 ? 3 : ($targetMin <= 50 ? 4 : 5);

        $courseBlock = '';
        if ($course) {
            $courseBlock = "\n\nZIEL-KURS FUER DEN PITCH:\n";
            $courseBlock .= "Titel: {$course['title']}\n";
            if ($course['description']) $courseBlock .= "Beschreibung: " . mb_substr($course['description'],0,300) . "\n";
            if ($course['lessons']) $courseBlock .= "Lektionen: {$course['lessons']}" . ($course['lesson_titles'] ? " ({$course['lesson_titles']})" : '') . "\n";
            if ($course['target_audience']) $courseBlock .= "Zielgruppe: {$course['target_audience']}\n";
            if ($course['pain_points']) $courseBlock .= "Pain Points: {$course['pain_points']}\n";
            if ($course['benefits']) $courseBlock .= "Benefits: {$course['benefits']}\n";
            if ($course['price']) $courseBlock .= "Preis: " . number_format($course['price'],0,',','.') . " EUR\n";
            if ($course['pitch_hint']) $courseBlock .= "Pitch-Hinweis vom Coach: {$course['pitch_hint']}\n";
        }

        $prompt = "Erstelle ein Workshop-Skript ({$targetMin} Minuten, ca. {$targetWords} Woerter Sprechtext).
THEMA: {$room->title}
BESCHREIBUNG: {$room->description}{$courseBlock}

STRUKTUR:
1. Begruessung (1-2 Min) — persoenlich, Neugier wecken, Pain Point ansprechen
2. Problem vertiefen (2-3 Min) — warum die Zuhoerer hier sind, was sie frustriert
3. {$tipCount} konkrete Strategien/Tipps (je 4-8 Min) — ECHTER Mehrwert, sofort umsetzbar
4. Zusammenfassung + Quick Wins (2-3 Min)
5. Natuerlicher Kurs-Pitch (3-5 Min) — 'Das war der Einstieg. Im Kurs gehen wir viel tiefer...'

REGELN:
- Gesamt ca. {$targetWords} Woerter (= {$targetMin} Min Sprechzeit)
- Du-Form, motivierend, praxisnah, authentisch
- Jeder Tipp muss SOFORT umsetzbar sein
- Der Pitch muss sich wie ein logischer naechster Schritt anfuehlen
- KEINE Aufzaehlungszeichen — fliessender Sprechtext wie ein echter Coach
- Beziehe dich auf die Kurs-Lektionen im Pitch (zeige was noch kommt)

NUR JSON:
{\"sections\":[{\"title\":\"...\",\"text\":\"...\"},...],\"system_prompt\":\"Du bist der KI-Coach...\"}";

        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$key}");
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_TIMEOUT=>90,
            CURLOPT_POSTFIELDS=>json_encode(['contents'=>[['parts'=>[['text'=>$prompt]]]],'generationConfig'=>['maxOutputTokens'=>12000,'temperature'=>0.7]])]);
        $res = curl_exec($ch); curl_close($ch);
        $text = json_decode($res,true)['candidates'][0]['content']['parts'][0]['text']??'';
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

    private function createVideo(string $audioFile, string $title, string $outFile): bool
    {
        $safeTitle = str_replace(["'",'"','\\'], '', mb_substr($title, 0, 50));
        $cmd = sprintf(
            'ffmpeg -y -f lavfi -i "color=c=0x1a1a2e:s=1280x720:r=1" -i %s -vf "drawtext=text=%s:fontsize=44:fontcolor=white:x=(w-text_w)/2:y=(h-text_h)/2-30:fontfile=/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf,drawtext=text=Workshop:fontsize=26:fontcolor=0xAAAAAA:x=(w-text_w)/2:y=(h-text_h)/2+30:fontfile=/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf" -c:v libx264 -preset ultrafast -tune stillimage -c:a aac -b:a 128k -shortest -movflags +faststart %s 2>&1',
            escapeshellarg($audioFile), escapeshellarg($safeTitle), escapeshellarg($outFile)
        );
        exec($cmd, $output, $rc);
        return $rc === 0 && file_exists($outFile);
    }
}
