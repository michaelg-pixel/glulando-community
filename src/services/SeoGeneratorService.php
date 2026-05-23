<?php
/**
 * glulando.de — SeoGeneratorService v1.0
 * Generiert eine Ratgeber-Seite (seo_pages) aus Keyword (+ optional YouTube-Video):
 *   1. Content via Gemini (aus Transkript ODER Keyword) → strukturiertes JSON
 *   2. Titelbild via fal.ai Flux schnell → public/uploads/seo/{id}.jpg
 *   3. Interne Silo-Links injizieren (Pillar + Geschwister)
 *   4. Quality-Gate → status=live (bestanden) oder draft (durchgefallen)
 *
 * Eigenständig — wird von Cron/SuperAdmin angestoßen. Berührt keinen Altcode.
 * webappId default 1 = Michaels primäre Community (Plattform-Keys, nicht geblockt).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SeoGeneratorService
{
    private Database $db;
    private int $webappId;

    private const GEMINI_URL = 'https://generativelanguage.googleapis.com/v1beta/models/';
    private const GEMINI_MODELS = ['gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-flash-latest'];
    private const MIN_WORDS = 800;
    private const MIN_INTERNAL_LINKS = 3;

    public function __construct(int $webappId = 1)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
    }

    /**
     * Haupteinstieg: generiert eine Seite anhand ihrer ID (Status keyword_ready/draft).
     * @return array{ok:bool, status:string, score:int, reasons:array}
     */
    public function generatePage(int $pageId): array
    {
        $page = $this->db->queryOne("SELECT * FROM seo_pages WHERE id = ?", [$pageId]);
        if (!$page) return ['ok' => false, 'status' => 'error', 'score' => 0, 'reasons' => ['Seite nicht gefunden']];

        try {
            // 1. Content-Quelle: Video-Transkript oder reines Keyword
            $context = '';
            if (!empty($page->youtube_url)) {
                try {
                    $context = GeminiYouTubeHelper::transcribe($page->youtube_url, $this->webappId);
                } catch (\Throwable $e) {
                    error_log("[SeoGen] Transkript fehlgeschlagen p#{$pageId}, nutze Keyword: " . $e->getMessage());
                }
            }

            // 2. Content generieren (strukturiertes JSON)
            $data = $this->generateContent($page->keyword, $context);
            if (empty($data['content_md']) || empty($data['h1'])) {
                return $this->markDraft($pageId, 0, ['Content-Generierung leer']);
            }

            // 3. FAQ in Content einbetten (für FAQPage-Schema beim Rendern)
            $md = $data['content_md'];
            if (!empty($data['faq']) && is_array($data['faq'])) {
                $md .= "\n\n## Häufige Fragen\n";
                foreach ($data['faq'] as $f) {
                    $q = trim($f['q'] ?? ''); $a = trim($f['a'] ?? '');
                    if ($q && $a) $md .= "\n### {$q}\n{$a}\n";
                }
            }

            // 4. Interne Silo-Links injizieren (Pillar + Geschwister)
            $md = $this->injectInternalLinks($page, $md);
            $linkCount = substr_count($md, '/ratgeber/');

            // 5. Titelbild generieren
            [$imagePath, $imageAlt] = $this->generateImage($pageId, $data);

            // 6. Slug + Hash
            $slug = $page->slug ?: $this->slugify($page->keyword);
            $hash = hash('sha256', preg_replace('/\s+/', ' ', strip_tags($md)));

            // 7. Quality-Gate
            [$passed, $score, $reasons] = $this->qualityGate(
                $md, $page->keyword, $data['h1'], $linkCount, (bool)$imagePath,
                !empty($data['meta_title']) && !empty($data['meta_desc']), $hash, $pageId
            );

            // 8. Persistieren
            $status = $passed ? 'live' : 'draft';
            $this->db->execute(
                "UPDATE seo_pages SET h1=?, slug=?, content_md=?, content_hash=?, image_path=?, image_alt=?,
                    meta_title=?, meta_desc=?, quality_score=?, status=? WHERE id=?",
                [
                    mb_substr($data['h1'], 0, 255), $slug, $md, $hash, $imagePath, mb_substr($imageAlt, 0, 255),
                    mb_substr($data['meta_title'], 0, 255), mb_substr($data['meta_desc'], 0, 320),
                    $score, $status, $pageId
                ]
            );

            return ['ok' => true, 'status' => $status, 'score' => $score, 'reasons' => $reasons];

        } catch (\Throwable $e) {
            error_log("[SeoGen] Fehler p#{$pageId}: " . $e->getMessage());
            return $this->markDraft($pageId, 0, ['Ausnahme: ' . $e->getMessage()]);
        }
    }

    // ─── Content-Generierung (Gemini) ────────────────────────────────────────

    private function generateContent(string $keyword, string $context): array
    {
        $key = IntegrationKeyHelper::getKey('gemini', $this->webappId);
        $system = $this->systemPrompt();
        $user = "Ziel-Keyword: \"{$keyword}\"\n";
        if ($context !== '') {
            $user .= "\nNutze folgendes Video-Transkript als inhaltliche Grundlage (umschreiben, NICHT kopieren):\n"
                   . mb_substr($context, 0, 12000) . "\n";
        }
        $user .= "\nErstelle jetzt die Ratgeber-Seite als JSON.";

        $payload = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['parts' => [['text' => $user]]]],
            'generationConfig' => [
                'temperature' => 0.6,
                'maxOutputTokens' => 8192,
                'responseMimeType' => 'application/json',
            ],
        ];

        $lastErr = '';
        foreach (self::GEMINI_MODELS as $model) {
            $res = $this->callGemini($key, $model, $payload);
            if ($res !== null) return $res;
            $lastErr = "Modell {$model} fehlgeschlagen";
        }
        throw new \RuntimeException("Gemini-Content fehlgeschlagen: {$lastErr}");
    }

    private function callGemini(string $key, string $model, array $payload): ?array
    {
        $ch = curl_init(self::GEMINI_URL . "{$model}:generateContent?key={$key}");
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $result = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http >= 400 || empty($result)) return null;
        $body = json_decode($result, true);
        $text = $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if (empty(trim($text))) return null;

        $text = trim(preg_replace('/^```json|```$/m', '', $text));
        $data = json_decode($text, true);
        if (!is_array($data) || empty($data['content_md'])) return null;
        return $data;
    }

    private function systemPrompt(): string
    {
        // Identisch über alle Seiten → später Context-Caching möglich.
        return "Du bist ein erfahrener deutscher SEO-Redakteur für seriöse Ratgeber zum Thema "
            . "Online Geld verdienen (DACH-Markt). Schreibe hochwertigen, einzigartigen Content.\n\n"
            . "REGELN:\n"
            . "- Mindestens 900 Wörter, einzigartig, sachlich, vertrauenswürdig (YMYL).\n"
            . "- KEINE 'schnell reich werden'-Versprechen. Realistische, ehrliche Zahlen.\n"
            . "- Das Ziel-Keyword MUSS in der H1 und im ersten Absatz (Intro) vorkommen.\n"
            . "- Saubere Gliederung: H1 (1x), dann mehrere H2/H3. Markdown-Format.\n"
            . "- Mindestens eine echte Vergleichstabelle ODER Beispielrechnung (Markdown-Tabelle).\n"
            . "- Deutsche Sprache, Du-Ansprache, mobil-lesbar (kurze Absätze).\n\n"
            . "Antworte AUSSCHLIESSLICH mit gültigem JSON in genau dieser Struktur:\n"
            . "{\n"
            . "  \"h1\": \"...\",\n"
            . "  \"meta_title\": \"max 60 Zeichen, Keyword vorne\",\n"
            . "  \"meta_desc\": \"max 155 Zeichen, mit Keyword\",\n"
            . "  \"content_md\": \"vollständiger Markdown-Artikel ab H1\",\n"
            . "  \"image_prompt\": \"englischer Prompt für ein passendes Titelbild, kein Text im Bild\",\n"
            . "  \"image_alt\": \"deutscher Alt-Text fürs Bild\",\n"
            . "  \"faq\": [{\"q\":\"Frage\",\"a\":\"Antwort\"}, ...4 Stück]\n"
            . "}";
    }

    // ─── Bild-Generierung (fal.ai) ───────────────────────────────────────────

    private function generateImage(int $pageId, array $data): array
    {
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->webappId);
        if ($falKey === '') return [null, $data['image_alt'] ?? ''];

        $prompt = $data['image_prompt'] ?? ('clean modern illustration about ' . ($data['h1'] ?? 'online income'));
        try {
            $fal = new FalAiService($falKey, 90);
            $res = $fal->generateImage($prompt, ['model' => 'fal-ai/flux/schnell', 'size' => 'landscape_16_9']);
            $url = $res['data']['images'][0]['url'] ?? '';
            if (!$res['success'] || $url === '') return [null, $data['image_alt'] ?? ''];

            $bytes = @file_get_contents($url);
            if ($bytes === false) return [null, $data['image_alt'] ?? ''];

            $dir = __DIR__ . '/../../public/uploads/seo';
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            $file = "{$dir}/{$pageId}.jpg";
            if (@file_put_contents($file, $bytes) === false) return [null, $data['image_alt'] ?? ''];

            return ["/uploads/seo/{$pageId}.jpg", $data['image_alt'] ?? ''];
        } catch (\Throwable $e) {
            error_log("[SeoGen] Bild fehlgeschlagen p#{$pageId}: " . $e->getMessage());
            return [null, $data['image_alt'] ?? ''];
        }
    }

    // ─── Interne Verlinkung (Silo-Logik) ─────────────────────────────────────

    private function injectInternalLinks(object $page, string $md): string
    {
        $links = [];
        // Pillar (Silo-Hub)
        $links[] = "- [Übersicht: {$page->silo}](/ratgeber/{$page->silo}/)";
        // 2-3 Geschwister im selben Silo (bereits live oder draft)
        $siblings = $this->db->query(
            "SELECT slug, h1, keyword FROM seo_pages
             WHERE silo = ? AND id != ? AND slug IS NOT NULL AND slug != ''
             ORDER BY RAND() LIMIT 3",
            [$page->silo, $page->id]
        );
        foreach (($siblings ?: []) as $s) {
            $label = $s->h1 ?: $s->keyword;
            $links[] = "- [{$label}](/ratgeber/{$page->silo}/{$s->slug})";
        }
        if (count($links) < 2) return $md; // zu wenig Kontext → Render-Layer ergänzt später
        return $md . "\n\n## Verwandte Artikel\n" . implode("\n", $links) . "\n";
    }

    // ─── Quality-Gate ────────────────────────────────────────────────────────

    private function qualityGate(
        string $md, string $keyword, string $h1, int $linkCount,
        bool $hasImage, bool $metaOk, string $hash, int $pageId
    ): array {
        $reasons = [];
        $score = 100;
        $plain = mb_strtolower(strip_tags($md));
        $kw = mb_strtolower($keyword);

        $words = str_word_count(strip_tags($md));
        if ($words < self::MIN_WORDS) { $reasons[] = "Zu kurz ({$words} Wörter)"; $score -= 30; }

        if (!str_contains(mb_strtolower($h1), $kw)) { $reasons[] = 'Keyword nicht in H1'; $score -= 20; }

        $intro = mb_substr($plain, 0, 600);
        if (!str_contains($intro, $kw)) { $reasons[] = 'Keyword nicht im Intro'; $score -= 15; }

        if (!str_contains($md, '|')) { $reasons[] = 'Keine Tabelle/echtes Element'; $score -= 15; }

        if ($linkCount < self::MIN_INTERNAL_LINKS) { $reasons[] = "Zu wenig interne Links ({$linkCount})"; $score -= 15; }

        if (!$hasImage) { $reasons[] = 'Kein Bild'; $score -= 10; }
        if (!$metaOk) { $reasons[] = 'Meta unvollständig'; $score -= 10; }

        // Duplikat-Check gegen bestehende Seiten
        $dup = $this->db->queryOne(
            "SELECT id FROM seo_pages WHERE content_hash = ? AND id != ? LIMIT 1",
            [$hash, $pageId]
        );
        if ($dup) { $reasons[] = 'Duplikat erkannt'; $score -= 40; }

        $passed = ($score >= 70 && $words >= self::MIN_WORDS && !$dup);
        return [$passed, max(0, $score), $reasons];
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function markDraft(int $pageId, int $score, array $reasons): array
    {
        $this->db->execute("UPDATE seo_pages SET status='draft', quality_score=? WHERE id=?", [$score, $pageId]);
        return ['ok' => false, 'status' => 'draft', 'score' => $score, 'reasons' => $reasons];
    }

    private function slugify(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss'];
        $text = strtr($text, $map);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        return trim($text, '-');
    }
}
