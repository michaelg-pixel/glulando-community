<?php
/**
 * WebinarIndexService v1.0 — Webinar-Skript in Qdrant indexieren
 * 
 * Wird aufgerufen nach:
 *   1. Wizard-Erstellung (Outline → Skript generieren → indexieren)
 *   2. Admin laedt eigenes Video hoch (Whisper-Transkription → indexieren)
 *   3. Manuell: Admin klickt "Skript indexieren" im Editor
 *
 * Chunking: Abschnitte der Outline werden als einzelne Chunks gespeichert.
 * Collection: Standard-RAG-Collection der WebApp, Metadaten type=webinar.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WebinarIndexService
{
    private Database $db;
    private AiService $ai;
    private RagService $rag;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->ai  = new AiService();
        $this->rag = new RagService();
    }

    /**
     * Aus Wizard-Outline ein Vollskript generieren + indexieren.
     * Wird nach create() im Wizard aufgerufen.
     *
     * @return array{script: string, chunks: int, indexed: bool}
     */
    public function generateAndIndex(int $webinarId, int $webappId): array
    {
        $w = $this->db->queryOne("SELECT * FROM webinars WHERE id = ?", [$webinarId]);
        if (!$w) return ['script' => '', 'chunks' => 0, 'indexed' => false];

        // 1. Skript aus Outline generieren
        $outline = $this->loadOutline($webinarId);
        $script = $this->generateScript($w, $outline, $webappId);

        if (empty($script)) {
            return ['script' => '', 'chunks' => 0, 'indexed' => false];
        }

        // 2. Skript in DB speichern
        $this->saveScript($webinarId, $script);

        // 3. In Qdrant indexieren
        $chunks = $this->indexScript($webinarId, $webappId, $w->title, $script);

        // 4. transcript_indexed = 1
        $this->db->execute(
            "UPDATE webinars SET transcript_indexed = 1 WHERE id = ?",
            [$webinarId]
        );

        return ['script' => $script, 'chunks' => $chunks, 'indexed' => true];
    }

    /**
     * Bereits vorhandenes Skript/Transkript direkt indexieren.
     * Fuer: Admin-Upload, Whisper-Transkription, manuelles Einfuegen.
     */
    public function indexExistingText(int $webinarId, int $webappId, string $text): int
    {
        $w = $this->db->queryOne("SELECT title FROM webinars WHERE id = ?", [$webinarId]);
        $title = $w->title ?? 'Webinar';

        $this->saveScript($webinarId, $text);
        $chunks = $this->indexScript($webinarId, $webappId, $title, $text);

        $this->db->execute(
            "UPDATE webinars SET transcript_indexed = 1 WHERE id = ?",
            [$webinarId]
        );

        return $chunks;
    }

    /**
     * Video-URL transkribieren (Whisper) und indexieren.
     * Nur fuer lokal gespeicherte oder herunterladbare Videos.
     */
    public function transcribeAndIndex(int $webinarId, int $webappId): array
    {
        $w = $this->db->queryOne("SELECT video_url, title FROM webinars WHERE id = ?", [$webinarId]);
        if (!$w || empty($w->video_url)) {
            return ['transcript' => '', 'chunks' => 0, 'indexed' => false];
        }

        // Audio extrahieren
        $audioFile = '/tmp/webinar_audio_' . $webinarId . '.mp3';
        $videoUrl = $w->video_url;

        // Nur lokale Dateien oder direkte URLs
        if (file_exists($videoUrl)) {
            exec("ffmpeg -y -i " . escapeshellarg($videoUrl) . " -vn -acodec libmp3lame -q:a 4 " . escapeshellarg($audioFile) . " 2>&1", $out, $code);
        } else {
            // Download + Extract
            $tmpVideo = '/tmp/webinar_video_' . $webinarId . '.mp4';
            exec("curl -sL -o " . escapeshellarg($tmpVideo) . " " . escapeshellarg($videoUrl) . " 2>&1");
            exec("ffmpeg -y -i " . escapeshellarg($tmpVideo) . " -vn -acodec libmp3lame -q:a 4 " . escapeshellarg($audioFile) . " 2>&1", $out, $code);
            @unlink($tmpVideo);
        }

        if (!file_exists($audioFile) || filesize($audioFile) < 1000) {
            @unlink($audioFile);
            return ['transcript' => '', 'chunks' => 0, 'indexed' => false, 'error' => 'Audio-Extraktion fehlgeschlagen'];
        }

        // Whisper API
        $transcript = $this->whisperTranscribe($audioFile, $webappId);
        @unlink($audioFile);

        if (empty($transcript)) {
            return ['transcript' => '', 'chunks' => 0, 'indexed' => false, 'error' => 'Transkription fehlgeschlagen'];
        }

        $chunks = $this->indexExistingText($webinarId, $webappId, $transcript);

        return ['transcript' => $transcript, 'chunks' => $chunks, 'indexed' => true];
    }

    // ═══════════════════════════════════════════════════════════
    //  SKRIPT GENERIEREN
    // ═══════════════════════════════════════════════════════════

    private function generateScript(object $w, array $outline, int $webappId): string
    {
        if (empty($outline)) {
            // Kein Outline → generisches Skript aus Titel+Beschreibung
            $outline = [
                ['title' => $w->title, 'description' => $w->description ?? '', 'minutes' => $w->duration_minutes ?? 60]
            ];
        }

        $outlineText = '';
        foreach ($outline as $i => $section) {
            $t = $section['title'] ?? "Abschnitt " . ($i + 1);
            $d = $section['description'] ?? '';
            $m = $section['minutes'] ?? 5;
            $outlineText .= "- {$t} ({$m} Min): {$d}\n";
        }

        $offerInfo = '';
        if (!empty($w->offer_title)) {
            $offerInfo = "\nAngebot: {$w->offer_title}" . ($w->offer_price ? " ({$w->offer_price}€)" : '');
        }

        $prompt = "Schreibe ein vollstaendiges Webinar-Skript in natuerlicher Sprache.

Webinar: \"{$w->title}\"
Beschreibung: {$w->description}
Dauer: {$w->duration_minutes} Minuten{$offerInfo}

Gliederung:
{$outlineText}

REGELN:
- Schreibe in natuerlichem Deutsch, als wuerdest du es live sprechen
- Jeder Abschnitt bekommt eine Ueberschrift als Marker (## Abschnittname)
- Keine Regieanweisungen, kein Markdown ausser Ueberschriften
- Konkrete Beispiele, Metaphern, Geschichten einbauen
- Am Ende: klarer CTA wenn Angebot vorhanden
- Gesamtlaenge: ca. " . ($w->duration_minutes * 120) . " Woerter (fuer {$w->duration_minutes} Min Redezeit)";

        try {
            $result = $this->ai->chat(
                'Du bist ein professioneller Webinar-Skript-Autor. Schreibe ausfuehrliche, konversationelle Skripte.',
                [['role' => 'user', 'content' => $prompt]],
                '', $webappId, 0.7, 4000
            );
            return trim($result['content'] ?? '');
        } catch (\Throwable $e) {
            error_log("WebinarIndexService::generateScript error: " . $e->getMessage());
            return '';
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  INDEXIERUNG (Qdrant)
    // ═══════════════════════════════════════════════════════════

    private function indexScript(int $webinarId, int $webappId, string $title, string $script): int
    {
        // Alte Chunks loeschen
        try {
            $this->rag->deleteByMeta($webappId, 'webinar', (string)$webinarId);
        } catch (\Throwable $e) {
            // Collection existiert evt. noch nicht
        }

        // In Chunks aufteilen (nach Abschnitten oder ~500 Woerter)
        $sections = preg_split('/^##\s+/m', $script);
        $chunks = [];
        foreach ($sections as $section) {
            $section = trim($section);
            if (empty($section) || mb_strlen($section) < 20) continue;

            // Abschnitt-Titel extrahieren
            $lines = explode("\n", $section, 2);
            $sectionTitle = trim($lines[0]);
            $sectionBody = trim($lines[1] ?? $section);

            // Grosse Abschnitte nochmal aufteilen (~500 Woerter)
            $words = explode(' ', $sectionBody);
            $subChunks = array_chunk($words, 400);

            foreach ($subChunks as $i => $wordGroup) {
                $text = implode(' ', $wordGroup);
                $prefix = $sectionTitle ? "[{$title} — {$sectionTitle}]\n" : "[{$title}]\n";
                $chunks[] = $prefix . $text;
            }
        }

        // Wenn keine Abschnitte gefunden, ganzen Text chunken
        if (empty($chunks)) {
            $words = explode(' ', $script);
            $subChunks = array_chunk($words, 400);
            foreach ($subChunks as $wg) {
                $chunks[] = "[{$title}]\n" . implode(' ', $wg);
            }
        }

        // In Qdrant speichern
        $indexed = 0;
        foreach ($chunks as $chunk) {
            try {
                $this->rag->store($webappId, $chunk, [
                    'type'       => 'webinar',
                    'source_id'  => (string)$webinarId,
                    'title'      => $title,
                ]);
                $indexed++;
            } catch (\Throwable $e) {
                error_log("WebinarIndexService chunk error: " . $e->getMessage());
            }
        }

        return $indexed;
    }

    // ═══════════════════════════════════════════════════════════
    //  WHISPER TRANSKRIPTION
    // ═══════════════════════════════════════════════════════════

    private function whisperTranscribe(string $audioFile, int $webappId): string
    {
        $apiKey = '';
        try { $apiKey = IntegrationKeyHelper::getKey('openai', $webappId); } catch (\Throwable $e) {}
        if (empty($apiKey)) $apiKey = getenv('OPENAI_API_KEY') ?: '';
        if (empty($apiKey)) return '';

        // Whisper hat 25MB Limit — pruefen
        if (filesize($audioFile) > 24 * 1024 * 1024) {
            error_log("WebinarIndexService: Audio zu gross fuer Whisper (" . filesize($audioFile) . " bytes)");
            return '';
        }

        $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
        $cFile = new \CURLFile($audioFile, 'audio/mpeg', 'audio.mp3');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => ['file' => $cFile, 'model' => 'whisper-1', 'language' => 'de', 'response_format' => 'text'],
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $apiKey],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 300,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200) {
            error_log("Whisper error HTTP {$code}: " . substr($body, 0, 300));
            return '';
        }

        return trim($body);
    }

    // ═══════════════════════════════════════════════════════════
    //  HELPERS
    // ═══════════════════════════════════════════════════════════

    private function loadOutline(int $webinarId): array
    {
        // Outline wird im Wizard-State gespeichert, aber auch in
        // einer separaten Tabelle wenn vorhanden
        $row = $this->db->queryOne(
            "SELECT script_outline FROM webinar_scripts WHERE webinar_id = ? ORDER BY id DESC LIMIT 1",
            [$webinarId]
        );
        if ($row && !empty($row->script_outline)) {
            return json_decode($row->script_outline, true) ?: [];
        }
        return [];
    }

    private function saveScript(int $webinarId, string $script): void
    {
        $existing = $this->db->queryOne(
            "SELECT id FROM webinar_scripts WHERE webinar_id = ? LIMIT 1",
            [$webinarId]
        );
        if ($existing) {
            $this->db->execute(
                "UPDATE webinar_scripts SET script_text = ?, updated_at = NOW() WHERE id = ?",
                [$script, $existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO webinar_scripts (webinar_id, script_text, created_at, updated_at) VALUES (?, ?, NOW(), NOW())",
                [$webinarId, $script]
            );
        }
    }
}
