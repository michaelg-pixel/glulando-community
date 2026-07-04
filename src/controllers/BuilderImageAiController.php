<?php
/**
 * glulando.de — BuilderImageAiController v1.2 (04.07.2026)
 *
 * KI-Bildgenerierung fuer den Page/Funnel-Builder (Phase 3c).
 *   POST /api/v1/admin/builder/ai/generate-image        {prompt, size?} -> {url}
 *   POST /api/v1/admin/builder/ai/generate-images/{id}  -> fuellt alle offenen
 *        Bild-Prompts einer Seite (image.prompt, hero.image_prompt,
 *        design.bg_prompt, split.image_prompt) via ImageService
 *        (Fal -> OpenAI -> Gemini) und speichert die Seite.
 *        -> {blocks, generated, failed, pending}
 *
 * v1.2: NO_TEXT_SUFFIX — jeder Bild-Prompt bekommt ein hartes Verbot fuer
 *       Text/Schrift/Buchstaben/Logos im Bild. Behebt "Bild mit Schrift
 *       im Header".
 * v1.1: split-Block — image_prompt -> image_src (nur wenn media_type != video).
 * Additiv — bestehende Builder-Controller bleiben unveraendert.
 * Max. 4 Bilder pro Aufruf (Timeout-Schutz), Rest via erneutem Aufruf.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ImageService;

class BuilderImageAiController
{
    private const MAX_PER_CALL = 4;

    /** v1.2: Bildmodelle rendern sonst gern Schrift ins Bild. */
    private const NO_TEXT_SUFFIX = '. Absolutely no text, no letters, no words, '
        . 'no typography, no captions, no signs with writing, no logos, no watermarks in the image';

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    private function jsonInput(): array
    {
        $d = json_decode(file_get_contents('php://input') ?: '[]', true);
        return is_array($d) ? $d : [];
    }

    /** v1.2: Prompt kuerzen + No-Text-Verbot anhaengen. */
    private function imagePrompt(string $prompt): string
    {
        return mb_substr(trim($prompt), 0, 400) . self::NO_TEXT_SUFFIX;
    }

    /** Offene Bild-Jobs aus Bloecken sammeln: [blockIndex, propKey, prompt, size]. */
    private function collectJobs(array $blocks): array
    {
        $jobs = [];
        foreach ($blocks as $i => $b) {
            if (!is_array($b) || empty($b['type'])) continue;
            $p = is_array($b['props'] ?? null) ? $b['props'] : [];
            $t = (string)$b['type'];

            if ($t === 'image' && trim((string)($p['prompt'] ?? '')) !== ''
                && trim((string)($p['src'] ?? '')) === '') {
                $jobs[] = [$i, 'src', (string)$p['prompt'], 'landscape_16_9'];
            }
            if ($t === 'hero' && trim((string)($p['image_prompt'] ?? '')) !== ''
                && trim((string)($p['image'] ?? '')) === '') {
                $jobs[] = [$i, 'image', (string)$p['image_prompt'], 'landscape_16_9'];
            }
            if ($t === 'design' && trim((string)($p['bg_prompt'] ?? '')) !== ''
                && trim((string)($p['bg_image'] ?? '')) === '') {
                $jobs[] = [$i, 'bg_image', (string)$p['bg_prompt'], 'landscape_16_9'];
            }
            // v1.1: split — nur bei Medium "Bild" (nicht Video)
            if ($t === 'split'
                && strtolower(trim((string)($p['media_type'] ?? 'image'))) !== 'video'
                && trim((string)($p['image_prompt'] ?? '')) !== ''
                && trim((string)($p['image_src'] ?? '')) === '') {
                $jobs[] = [$i, 'image_src', (string)$p['image_prompt'], 'square'];
            }
        }
        return $jobs;
    }

    // -------------------------------------------- EINZELBILD (Editor, manuell)
    public function generateImage(): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Keine Community', 400); return; }

        $in     = $this->jsonInput();
        $prompt = trim((string)($in['prompt'] ?? ''));
        if ($prompt === '' || mb_strlen($prompt) > 500) {
            Response::error('Bildbeschreibung fehlt oder zu lang (max 500)', 422); return;
        }
        $size = in_array(($in['size'] ?? ''), ['landscape_16_9','square','portrait_4_3'], true)
            ? (string)$in['size'] : 'landscape_16_9';

        $svc = new ImageService();
        $url = $svc->generate($wid, $this->imagePrompt($prompt), $size, false);
        if (!$url) {
            Response::error('Bild-KI nicht verfuegbar: ' . ($svc->lastError ?: 'unbekannt'), 502);
            return;
        }
        Response::success(['url' => $url]);
    }

    // -------------------------------------------- ALLE OFFENEN PROMPTS EINER SEITE
    public function generatePageImages(array $params): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $id  = (int)($params['id'] ?? 0);
        if ($wid <= 0 || $id <= 0) { Response::error('Ungueltige Anfrage', 400); return; }

        $page = $this->db->queryOne(
            "SELECT id, blocks_json FROM builder_pages WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$id, $wid]
        );
        if (!$page) { Response::error('Seite nicht gefunden', 404); return; }

        $blocks = json_decode((string)($page->blocks_json ?: '[]'), true);
        if (!is_array($blocks)) $blocks = [];

        $jobs = $this->collectJobs($blocks);
        if (!$jobs) {
            Response::success(['blocks' => $blocks, 'generated' => 0, 'failed' => 0, 'pending' => 0]);
            return;
        }

        @set_time_limit(180);
        $svc = new ImageService();
        $generated = 0; $failed = 0; $lastErr = '';

        foreach (array_slice($jobs, 0, self::MAX_PER_CALL) as [$i, $key, $prompt, $size]) {
            $url = $svc->generate($wid, $this->imagePrompt($prompt), $size, false);
            if ($url) {
                $blocks[$i]['props'][$key] = $url;
                $generated++;
            } else {
                $failed++;
                $lastErr = $svc->lastError;
            }
        }

        if ($generated > 0) {
            $this->db->execute(
                "UPDATE builder_pages SET blocks_json = ? WHERE id = ? AND webapp_id = ?",
                [json_encode($blocks, JSON_UNESCAPED_UNICODE), $id, $wid]
            );
        }

        $pending = count($this->collectJobs($blocks));
        if ($generated === 0 && $failed > 0) {
            Response::error('Bild-KI nicht verfuegbar: ' . ($lastErr ?: 'unbekannt'), 502);
            return;
        }

        Response::success([
            'blocks'    => $blocks,
            'generated' => $generated,
            'failed'    => $failed,
            'pending'   => $pending,
        ]);
    }
}
