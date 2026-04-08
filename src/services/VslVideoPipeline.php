<?php
/**
 * glulando.de — VSL Video Pipeline v1.1
 * v1.1: ★ Multi-Section Slides (10-20 statt 3) + B-Roll aktiviert + forceStandard
 * v1.0: Basis-Pipeline mit InfographicSlides + fal.ai
 */

namespace Glulando\Services;

class VslVideoPipeline
{
    private int $wid;
    private array $log = [];
    private const LOG_FILE = '/tmp/vsl-pipeline.log';

    public function __construct(int $webappId) { $this->wid = $webappId; }
    public function getLog(): array { return $this->log; }

    private function plog(int $id, string $msg): void
    {
        $line = date('H:i:s') . " [VSL #{$id}] {$msg}";
        $this->log[] = $line;
        @file_put_contents(self::LOG_FILE, $line . "\n", FILE_APPEND | LOCK_EX);
    }

    public function execute(int $vslId, string $script, string $headline, string $topic, string $voiceProvider, int $duration, array $opts = []): array
    {
        $steps = []; $errors = []; $videoUrl = '';

        // 1) TTS
        $tts = TtsService::create($this->wid, $voiceProvider);
        if (!$tts) $tts = TtsService::createBestAvailable($this->wid);
        if (!$tts) { $this->plog($vslId, 'FAIL: Kein TTS'); return ['video_url'=>'','steps'=>$steps,'errors'=>['Kein TTS']]; }

        $this->plog($vslId, 'TTS: ' . $tts->getProviderName());
        $ttsResult = $tts->synthesize($script);
        if (!$ttsResult['success']) {
            $err = isset($ttsResult['error']) ? $ttsResult['error'] : '?';
            $this->plog($vslId, 'TTS FAIL: ' . $err);
            return ['video_url'=>'','steps'=>$steps,'errors'=>['TTS: ' . $err]];
        }
        $steps[] = 'tts_done';
        $audioPath = $ttsResult['file'];
        $audioDur = isset($ttsResult['duration_seconds']) ? (int)$ttsResult['duration_seconds'] : 0;
        $this->plog($vslId, 'TTS OK: ' . filesize($audioPath) . 'B ' . $audioDur . 's');

        // 2) Script in Sektionen splitten → mehr Slides
        $sections = $this->splitScript($script, $headline);
        $this->plog($vslId, 'Script sections: ' . count($sections));

        // 3) Infografik-Slides fuer jede Sektion
        $slides = [];
        foreach ($sections as $i => $section) {
            $slideData = InfographicSlideService::extractFromScript($section['text'], $section['title'], 'de');
            $sectionSlides = InfographicSlideService::generateForLesson($slideData, $i + 1, count($sections), $i, null);
            $slides = array_merge($slides, $sectionSlides);
        }
        $this->plog($vslId, 'Infographic slides: ' . count($slides));

        // 4) KI-Bilder via fal.ai
        $aiImages = [];
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->wid);
        if ($falKey) {
            try {
                $fal = new FalAiService($falKey);
                $nicheProfile = VisualQualityEngine::nicheProfile($topic);
                $style = $nicheProfile['style'] ?? 'professional';
                $imgCount = min(4, max(2, (int)($audioDur / 60)));
                $prompts = VisualQualityEngine::aiImagePrompts($headline, mb_substr($script, 0, 400), $nicheProfile['category'] ?? 'general', $style, $imgCount);
                $this->plog($vslId, 'fal.ai: ' . count($prompts) . ' prompts');
                foreach ($prompts as $prompt) {
                    $result = $fal->generateImage($prompt, ['model' => 'fal-ai/flux/schnell', 'size' => 'landscape_16_9']);
                    if (isset($result['success']) && $result['success'] && isset($result['data']['images'][0]['url'])) {
                        $localFile = '/home/glulando/htdocs/glulando.de/storage/videos/' . uniqid('ai_vsl_') . '.png';
                        $imgData = @file_get_contents($result['data']['images'][0]['url']);
                        if ($imgData && file_put_contents($localFile, $imgData)) $aiImages[] = $localFile;
                    }
                }
                $this->plog($vslId, 'AI images: ' . count($aiImages));
            } catch (\Throwable $e) { $this->plog($vslId, 'fal.ai skip: ' . $e->getMessage()); }
        }

        // 5) Slides + AI-Bilder gleichmaessig verteilen
        $allImages = $this->interleaveImages($slides, $aiImages);

        if (empty($allImages)) {
            $renderer = new VideoRenderService();
            $fb = $renderer->generateSlideImage($headline, '', ['bg_color_1' => '#0F172A', 'bg_color_2' => '#1E40AF']);
            if ($fb) $allImages[] = $fb;
        }
        $this->plog($vslId, 'Total visuals: ' . count($allImages));
        $steps[] = 'slides_created';

        // 6) EnhancedVideoRenderer mit forceStandard (B-Roll + mehr Visuals)
        $visual = VisualQualityEngine::resolve($this->wid, 0, $topic, true);
        $lessonKw = VisualQualityEngine::lessonSearchTerms($headline, $topic);
        $visual['pexels_keywords'] = $lessonKw;

        $renderer = new EnhancedVideoRenderer($this->wid, 'de');
        $videoResult = $renderer->render($audioPath, [
            'title' => $headline, 'topic' => $topic,
            'chapter_number' => 1, 'total_chapters' => 1,
            'images' => $allImages, 'visual' => $visual,
        ]);

        if (!isset($videoResult['success']) || !$videoResult['success']) {
            $renderErr = isset($videoResult['error']) ? $videoResult['error'] : '?';
            $errors[] = 'Render: ' . $renderErr;
            $this->plog($vslId, 'Render FAIL: ' . $renderErr);
        } else {
            $steps[] = 'video_rendered';
            $renderMode = isset($videoResult['render_mode']) ? $videoResult['render_mode'] : '?';
            $this->plog($vslId, 'Render OK: ' . filesize($videoResult['file']) . 'B ' . ($videoResult['duration_seconds'] ?? 0) . 's mode=' . $renderMode);

            // 7) Bunny Upload
            $bunny = BunnyService::fromWebApp($this->wid);
            if (!$bunny) { $errors[] = 'Bunny null'; $this->plog($vslId, 'Bunny FAIL'); }
            else {
                $this->plog($vslId, 'Upload start...');
                $uploadResult = $bunny->uploadFile($videoResult['file'], 'VSL: ' . $topic);
                if (!(isset($uploadResult['success']) ? $uploadResult['success'] : false)) {
                    $errors[] = 'Upload: ' . (isset($uploadResult['error']) ? $uploadResult['error'] : '?');
                    $this->plog($vslId, 'Upload FAIL');
                } else {
                    $videoUrl = isset($uploadResult['embed_url']) ? $uploadResult['embed_url'] : '';
                    $steps[] = 'uploaded_bunny';
                    $this->plog($vslId, 'Upload OK: ' . $videoUrl);
                    // SRT
                    try {
                        $vid = isset($uploadResult['video_id']) ? $uploadResult['video_id'] : '';
                        $vDur = isset($videoResult['duration_seconds']) ? $videoResult['duration_seconds'] : 0;
                        if ($vid && $vDur > 3) {
                            $srt = SrtGeneratorService::fromScript($script, $vDur * 1000);
                            if ($srt) { sleep(2); $bunny->addCaptions($vid, $srt, 'de', 'Deutsch'); $steps[] = 'captions'; }
                        }
                    } catch (\Throwable $e) {}
                }
            }
            if (isset($videoResult['file'])) @unlink($videoResult['file']);
        }

        // Cleanup
        @unlink($audioPath);
        foreach ($allImages as $img) { if (file_exists($img)) @unlink($img); }

        return ['video_url' => $videoUrl, 'steps' => $steps, 'errors' => $errors];
    }

    /**
     * v1.1: Script in 4-8 Sektionen splitten fuer mehr Slides
     * Ziel: ~15-20 Slides statt 3 → Bildwechsel alle 15-25 Sekunden
     */
    private function splitScript(string $script, string $headline): array
    {
        $paragraphs = preg_split('/\n{2,}/', trim($script));
        $paragraphs = array_values(array_filter($paragraphs, fn($p) => mb_strlen(trim($p)) > 50));

        if (count($paragraphs) < 4) {
            // Wenige Absaetze: nach Saetzen splitten
            $sentences = preg_split('/(?<=[.!?])\s+/', $script);
            $sentences = array_values(array_filter($sentences, fn($s) => mb_strlen(trim($s)) > 20));
            $targetSections = min(8, max(4, (int)(count($sentences) / 4)));
            $perSection = max(2, (int)ceil(count($sentences) / $targetSections));
            $sections = [];
            $labels = ['Hook', 'Problem', 'Herausforderung', 'Loesung', 'Beweis', 'Ergebnis', 'Angebot', 'Jetzt handeln'];
            for ($i = 0; $i < $targetSections; $i++) {
                $chunk = array_slice($sentences, $i * $perSection, $perSection);
                if (!empty($chunk)) {
                    $label = isset($labels[$i]) ? $labels[$i] : 'Teil ' . ($i + 1);
                    $sections[] = ['title' => $label, 'text' => implode(' ', $chunk)];
                }
            }
            return $sections;
        }

        // Genuegend Absaetze: je 2-3 Absaetze pro Sektion
        $targetSections = min(8, max(4, (int)ceil(count($paragraphs) / 2)));
        $perSection = max(1, (int)ceil(count($paragraphs) / $targetSections));
        $sections = [];
        $labels = ['Hook', 'Das Problem', 'Die Wahrheit', 'Der Weg', 'Transformation', 'Beweis', 'Dein Angebot', 'Jetzt starten'];

        for ($i = 0; $i < $targetSections; $i++) {
            $chunk = array_slice($paragraphs, $i * $perSection, $perSection);
            if (!empty($chunk)) {
                $text = implode("\n\n", $chunk);
                $label = isset($labels[$i]) ? $labels[$i] : 'Teil ' . ($i + 1);
                $sections[] = ['title' => $label, 'text' => $text];
            }
        }
        return $sections;
    }

    /**
     * Slides und AI-Bilder gleichmaessig verteilen
     * Pattern: 2-3 Slides, 1 AI-Bild, 2-3 Slides, 1 AI-Bild...
     */
    private function interleaveImages(array $slides, array $aiImages): array
    {
        if (empty($aiImages)) return $slides;
        if (empty($slides)) return $aiImages;

        $result = [];
        $aiIdx = 0;
        $gap = max(2, (int)ceil(count($slides) / (count($aiImages) + 1)));

        foreach ($slides as $i => $slide) {
            $result[] = $slide;
            if (($i + 1) % $gap === 0 && $aiIdx < count($aiImages)) {
                $result[] = $aiImages[$aiIdx++];
            }
        }
        // Restliche AI-Bilder anhaengen
        while ($aiIdx < count($aiImages)) { $result[] = $aiImages[$aiIdx++]; }

        return $result;
    }
}
