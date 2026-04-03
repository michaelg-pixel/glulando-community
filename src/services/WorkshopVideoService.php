<?php
/**
 * WorkshopVideoService v1.0
 * Generiert Workshop-Videos: KI-Skript → TTS-Audio → MP4 (Audio + Titel-Slide)
 * Wird vom GC-Autopilot gequeued und vom Cron verarbeitet.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WorkshopVideoService
{
    private Database $db;
    private const WORK_DIR = '/home/glulando/htdocs/glulando.de/storage/workshops';
    private const PUBLIC_DIR = '/home/glulando/htdocs/glulando.de/public/uploads/workshops';

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Workshop-Video erstellen: Skript → TTS → Video → GC-Room updaten
     */
    public function generate(int $roomId, int $webappId): array
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id=?",[$roomId]);
        if (!$room) return ['success'=>false,'error'=>'Raum nicht gefunden'];

        @mkdir(self::WORK_DIR, 0755, true);
        @mkdir(self::PUBLIC_DIR, 0755, true);

        // 1) Workshop-Skript generieren
        $script = $this->generateScript($webappId, $room);
        if (!$script) return ['success'=>false,'error'=>'Skript-Generierung fehlgeschlagen'];

        // 2) TTS: Skript → Audio
        $tts = TtsService::createBestAvailable($webappId);
        if (!$tts) return ['success'=>false,'error'=>'Kein TTS-Provider verfuegbar'];

        $audioFile = self::WORK_DIR . '/ws_' . $roomId . '_' . time() . '.mp3';
        $ttsResult = $tts->synthesize($script['full_text'], $audioFile);
        if (!$ttsResult['success']) return ['success'=>false,'error'=>'TTS: '.($ttsResult['error']??'Fehler')];

        $duration = (int)($ttsResult['duration_seconds'] ?? 0);

        // 3) Video erstellen: Audio + Titel-Slide → MP4
        $videoFile = self::PUBLIC_DIR . '/ws_' . $roomId . '_' . time() . '.mp4';
        $videoOk = $this->createVideo($audioFile, $room->title, $script['sections'] ?? [], $videoFile);

        // Aufräumen Audio-Temp
        if ($videoOk) @unlink($audioFile);

        $publicUrl = '/uploads/workshops/' . basename($videoFile);
        $fullUrl = (getenv('APP_URL') ?: 'https://glulando.de') . $publicUrl;

        // 4) GC-Room updaten: Evergreen-Video setzen
        $this->db->execute(
            "UPDATE group_coaching_rooms SET evergreen_video_url=?, evergreen_enabled=1, session_mode='evergreen', duration_minutes=?, ai_system_prompt=? WHERE id=?",
            [$fullUrl, max(1, (int)ceil($duration / 60)), $script['system_prompt'] ?? $room->ai_system_prompt, $roomId]
        );

        // 5) Transkript als erste KI-Nachricht speichern (für RAG-Kontext)
        $this->db->insert(
            "INSERT INTO group_coaching_messages (room_id,user_id,role,content,moderation_status) VALUES (?,NULL,'system',?,'approved')",
            [$roomId, '[Workshop-Transkript] ' . mb_substr($script['full_text'], 0, 5000)]
        );

        return ['success'=>true,'video_url'=>$fullUrl,'duration'=>$duration,'provider'=>$tts->getProviderName(),'sections'=>count($script['sections']??[])];
    }

    /**
     * KI generiert Workshop-Skript mit Sektionen + Pitch am Ende
     */
    private function generateScript(int $wid, object $room): ?array
    {
        $key = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini', $wid);
        if (!$key) return null;

        // Kurse laden für Pitch
        $courses = $this->db->query("SELECT title,description,price FROM courses WHERE webapp_id=? AND status='published' ORDER BY sort_order LIMIT 3",[$wid]);
        $courseInfo = implode("\n", array_map(fn($c) => "- {$c->title}: " . mb_substr($c->description??'',0,100), $courses));

        $prompt = "Erstelle ein Workshop-Skript (10-15 Minuten Sprechzeit, ca. 2000-2500 Woerter).
THEMA: {$room->title}
BESCHREIBUNG: {$room->description}

STRUKTUR:
1. Begruessung (30 Sek) — persoenlich, Neugier wecken
2. Problem benennen (1-2 Min) — Pain Point der Zielgruppe
3. Hauptteil: 3 konkrete Tipps/Strategien (je 2-3 Min) — echter Mehrwert
4. Zusammenfassung (1 Min)
5. Natuerlicher Uebergang zum Kurs-Pitch (2 Min) — nicht aufdringlich, sondern als logischer naechster Schritt

VERFUEGBARE KURSE FUER DEN PITCH:
{$courseInfo}

REGELN:
- Sprich den Zuhoerer direkt an (Du-Form)
- Sei motivierend, praxisnah, authentisch
- Die 3 Tipps muessen sofort umsetzbar sein
- Der Pitch am Ende muss sich natuerlich anfuehlen: 'Wenn du das vertiefen willst...'
- Keine Aufzaehlungszeichen, sondern fliessender Sprechtext

Antworte NUR als JSON:
{\"sections\":[{\"title\":\"Begruessung\",\"text\":\"...\"},{\"title\":\"Das Problem\",\"text\":\"...\"},{\"title\":\"Tipp 1: ...\",\"text\":\"...\"},{\"title\":\"Tipp 2: ...\",\"text\":\"...\"},{\"title\":\"Tipp 3: ...\",\"text\":\"...\"},{\"title\":\"Zusammenfassung\",\"text\":\"...\"},{\"title\":\"Naechster Schritt\",\"text\":\"...\"}],\"system_prompt\":\"Du bist der KI-Coach fuer diesen Workshop. Du kennst den Workshop-Inhalt und kannst Fragen beantworten. Empfehle bei passender Gelegenheit den Kurs.\"}";

        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$key}");
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_TIMEOUT=>60,
            CURLOPT_POSTFIELDS=>json_encode(['contents'=>[['parts'=>[['text'=>$prompt]]]],'generationConfig'=>['maxOutputTokens'=>6000,'temperature'=>0.7]])]);
        $res = curl_exec($ch); curl_close($ch);
        $text = json_decode($res,true)['candidates'][0]['content']['parts'][0]['text']??'';
        if (!$text) return null;

        if (preg_match('/\{[\s\S]*\}/m', $text, $m)) {
            $parsed = json_decode($m[0], true);
            if ($parsed && !empty($parsed['sections'])) {
                $fullText = implode("\n\n", array_map(fn($s) => $s['text'], $parsed['sections']));
                $parsed['full_text'] = $fullText;
                return $parsed;
            }
        }
        return null;
    }

    /**
     * FFmpeg: Audio + Titel-Slides → MP4 Video
     */
    private function createVideo(string $audioFile, string $title, array $sections, string $outFile): bool
    {
        // Einfache Version: Schwarzer Hintergrund + Titel-Text + Audio
        $safeTitle = str_replace(["'", '"', '\\'], ['', '', ''], $title);
        $escapedTitle = escapeshellarg($safeTitle);

        // Drawtext mit Workshop-Titel zentriert
        $drawtext = "drawtext=text={$escapedTitle}:fontsize=48:fontcolor=white:x=(w-text_w)/2:y=(h-text_h)/2-40:fontfile=/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf";
        $drawtext .= ",drawtext=text='Workshop':fontsize=28:fontcolor=0xCCCCCC:x=(w-text_w)/2:y=(h-text_h)/2+40:fontfile=/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf";

        $cmd = sprintf(
            'ffmpeg -y -f lavfi -i "color=c=0x1a1a2e:s=1280x720:r=1" -i %s -vf "%s" -c:v libx264 -preset ultrafast -tune stillimage -c:a aac -b:a 128k -shortest -movflags +faststart %s 2>&1',
            escapeshellarg($audioFile), $drawtext, escapeshellarg($outFile)
        );

        exec($cmd, $output, $returnCode);
        return $returnCode === 0 && file_exists($outFile);
    }
}
