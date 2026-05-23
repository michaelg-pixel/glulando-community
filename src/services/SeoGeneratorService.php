<?php
/**
 * glulando.de — SeoGeneratorService v1.6
 * Generiert eine Ratgeber-Seite (seo_pages) aus Keyword (+ optional YouTube-Video):
 *   0. Falls kein Video gesetzt: passendes aus seo_youtube_pool ziehen (Auto-Match)
 *   1. Content via Gemini (aus Transkript ODER Keyword) → strukturiertes JSON
 *   2. Titelbild via fal.ai Flux schnell → public/uploads/seo/{id}.jpg
 *   3. Interne Silo-Links injizieren (Pillar + Geschwister)
 *   4. Quality-Gate → status=live (bestanden) oder draft (durchgefallen)
 *   5. Passenden Freebie-Videokurs aus Bibliothek zuordnen (zusätzlich zum PDF)
 *   6. PDF-Freebie (Lead-Magnet) generieren → freebie_ref setzen
 *
 * v1.6 23.05.2026: BUGFIXES.
 *   - Wortzählung UTF-8-sicher (\p{L}+) statt str_word_count() — letzteres
 *     unterzählt deutsche Umlaut-Wörter → gute Artikel fielen als "zu kurz" durch.
 *   - MIN_WORDS 800→900 (konsistent mit Prompt + Master-Plan).
 *   - injectInternalLinks injiziert IMMER mind. den Pillar-Link (kein
 *     stiller Return mehr) → keine Live-Seite mehr mit 0 internen Links.
 *   - maxOutputTokens 8192→16384 (Pillar-Artikel wurden sonst abgeschnitten
 *     → ungültiges JSON → Generierung scheiterte).
 *   - meta_title/meta_desc im UPDATE null-safe (PHP-Deprecation vermieden).
 * v1.5 23.05.2026: + YouTube-Pool-Auto-Match via SeoYoutubeMatchService.
 * v1.4 23.05.2026: + PDF-Freebie-Generierung via SeoPdfFreebieService.
 * v1.3 23.05.2026: + Freebie-Kurs-Matching via SeoFreebieMatchService.
 * v1.2 23.05.2026: + Aktuelles Jahr (date('Y')) dynamisch im Prompt.
 * v1.1 23.05.2026: + Stil-Verankerung (Direkt/Story ohne Hype, YMYL-sicher).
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
    private const MIN_WORDS = 900;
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
            // 0. Kein Video manuell gesetzt? → passendes aus dem Pool ziehen.
            if (empty($page->youtube_url)) {
                try {
                    $vurl = (new SeoYoutubeMatchService())->matchForPage($page->silo, $page->keyword);
                    if ($vurl) {
                        $this->db->execute("UPDATE seo_pages SET youtube_url=? WHERE id=?", [$vurl, $pageId]);
                        $page->youtube_url = $vurl;
                    }
                } catch (\Throwable $e) {
                    error_log("[SeoGen] YT-Match fehl p#{$pageId}: " . $e->getMessage());
                }
            }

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
                    mb_substr((string)($data['meta_title'] ?? ''), 0, 255), mb_substr((string)($data['meta_desc'] ?? ''), 0, 320),
                    $score, $status, $pageId
                ]
            );

            // 9. Passenden Freebie-Videokurs aus Bibliothek zuordnen (zusätzlich zum PDF)
            try {
                $cid = (new SeoFreebieMatchService())->matchForPage($page->silo, $page->keyword);
                $this->db->execute("UPDATE seo_pages SET freebie_course_id=? WHERE id=?", [$cid, $pageId]);
            } catch (\Throwable $e) {
                error_log("[SeoGen] Freebie-Match fehl p#{$pageId}: " . $e->getMessage());
            }

            // 10. PDF-Freebie (Lead-Magnet) generieren — nur wenn noch keins gesetzt
            //     und Freebie-Typ pdf. Fail-silent: Seite bleibt auch ohne live.
            if (empty($page->freebie_ref) && ($page->freebie_type ?? 'pdf') === 'pdf') {
                try {
                    $ref = (new SeoPdfFreebieService($this->webappId))
                        ->generateForPage($pageId, $page->keyword, $data['h1']);
                    if ($ref) {
                        $this->db->execute(
                            "UPDATE seo_pages SET freebie_ref=?, freebie_type='pdf' WHERE id=?",
                            [$ref, $pageId]
                        );
                    }
                } catch (\Throwable $e) {
                    error_log("[SeoGen] Freebie-PDF fehl p#{$pageId}: " . $e->getMessage());
                }
            }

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
        $year = date('Y');
        $system = $this->systemPrompt();
        $user = "Aktuelles Jahr: {$year}. Verwende AUSSCHLIESSLICH {$year} (oder neuer) "
              . "wenn eine Jahreszahl genannt wird. NIEMALS ältere Jahre wie 2023/2024.\n\n"
              . "Ziel-Keyword: \"{$keyword}\"\n";
        if ($context !== '') {
            $user .= "\nNutze folgendes Video-Transkript als inhaltliche Grundlage (umschreiben, NICHT kopieren):\n"
                   . mb_substr($context, 0, 12000) . "\n";
        }
        $user .= "\nErstelle jetzt die Ratgeber-Seite als JSON.";

        $payload = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['parts' => [['text' => $user]]]],
            'generationConfig' => [
                'temperature' => 0.7,
                'maxOutputTokens' => 16384,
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

    /**
     * System-Prompt — Direkt/Story-Stil OHNE Hype (YMYL-sicher).
     * Identisch über alle Seiten → später Context-Caching möglich.
     */
    private function systemPrompt(): string
    {
        return "Du bist ein erfahrener deutscher Online-Marketing-Redakteur. Du schreibst seriöse, "
            . "hochwertige Ratgeber zum Thema Online Geld verdienen (DACH-Markt).\n\n"
            . "SCHREIBSTIL (verbindlich):\n"
            . "- Direkte, persönliche Du-Ansprache. Sprich den Leser an wie ein erfahrener Mentor, der "
            . "es ehrlich meint — nicht wie ein Verkäufer.\n"
            . "- Storytelling-Einstieg: Beginne mit dem Problem/der Situation des Lesers ('Du kennst das "
            . "vielleicht…'), nicht mit einer trockenen Definition.\n"
            . "- Klare, kurze Sätze. Konkrete Beispiele und Zahlen statt Floskeln.\n"
            . "- Spannungsbogen: Problem → warum die meisten scheitern → konkreter Weg → realistische Erwartung.\n"
            . "- Aktiv, lebendig, motivierend — aber bodenständig und glaubwürdig.\n\n"
            . "ABSOLUTE TABUS (sonst Google-Abstrafung in dieser Nische):\n"
            . "- KEINE 'schnell reich werden'-, 'mühelos', 'garantiert', 'über Nacht'-Versprechen.\n"
            . "- KEINE unrealistischen Einkommenszahlen. Immer ehrlich: Aufwand, Zeit, Risiko benennen.\n"
            . "- Kein reißerischer Hype, keine Übertreibungen, keine leeren Marketing-Phrasen.\n\n"
            . "QUALITÄT & SEO:\n"
            . "- Mindestens 900 Wörter, einzigartig, vertrauenswürdig (YMYL).\n"
            . "- Das Ziel-Keyword MUSS in der H1 und im ersten Absatz (Intro) natürlich vorkommen.\n"
            . "- Saubere Gliederung: H1 (genau 1x), dann mehrere H2/H3. Markdown-Format.\n"
            . "- Mindestens eine echte Vergleichstabelle ODER Beispielrechnung (Markdown-Tabelle mit |).\n"
            . "- Mobil-lesbar: kurze Absätze (2-4 Sätze), Zwischenüberschriften, gelegentlich Aufzählungen.\n\n"
            . "Antworte AUSSCHLIESSLICH mit gültigem JSON in genau dieser Struktur:\n"
            . "{\n"
            . "  \"h1\": \"...\",\n"
            . "  \"meta_title\": \"max 60 Zeichen, Keyword vorne\",\n"
            . "  \"meta_desc\": \"max 155 Zeichen, mit Keyword, neugierig machend\",\n"
            . "  \"content_md\": \"vollständiger Markdown-Artikel ab H1\",\n"
            . "  \"image_prompt\": \"englischer Prompt für ein passendes Titelbild, modern, clean, kein Text im Bild\",\n"
            . "  \"image_alt\": \"deutscher Alt-Text fürs Bild\",\n"
            . "  \"faq\": [{\"q\":\"Frage\",\"a\":\"Antwort\"}, ...4 Stück]\n"
            . "}";
    }

    // ─── Bild-Generierung (fal.ai) ───────────────────────────────────────────

    private function generateImage(int $pageId, array $data): array
    {
        $alt = $data['image_alt'] ?? '';
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->webappId);
        if ($falKey === '') { error_log("[SeoGen] Kein fal-Key p#{$pageId}"); return [null, $alt]; }

        $prompt = $data['image_prompt'] ?? ('clean modern illustration about ' . ($data['h1'] ?? 'online income'));
        try {
            $fal = new FalAiService($falKey, 90);
            $res = $fal->generateImage($prompt, ['model' => 'fal-ai/flux/schnell', 'size' => 'landscape_16_9']);

            if (empty($res['success'])) {
                error_log("[SeoGen] fal-Fehler p#{$pageId}: " . ($res['error'] ?? 'unbekannt'));
                return [null, $alt];
            }

            // Robustes Auslesen — URL kann auf mehreren Pfaden liegen
            $d = $res['data'] ?? [];
            $url = $d['images'][0]['url']
                ?? $d['image']['url']
                ?? $d['images'][0]
                ?? ($d['output'][0] ?? '')
                ?? '';
            if (!is_string($url) || $url === '') {
                error_log("[SeoGen] fal: keine URL in Response p#{$pageId}: " . json_encode(array_keys($d)));
                return [null, $alt];
            }

            $bytes = @file_get_contents($url);
            if ($bytes === false) { error_log("[SeoGen] Bild-Download fehl p#{$pageId}"); return [null, $alt]; }

            $dir = __DIR__ . '/../../public/uploads/seo';
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            if (!is_writable($dir)) { error_log("[SeoGen] Ordner nicht beschreibbar: {$dir}"); return [null, $alt]; }

            $file = "{$dir}/{$pageId}.jpg";
            if (@file_put_contents($file, $bytes) === false) { error_log("[SeoGen] Schreiben fehl p#{$pageId}"); return [null, $alt]; }

            return ["/uploads/seo/{$pageId}.jpg", $alt];
        } catch (\Throwable $e) {
            error_log("[SeoGen] Bild-Ausnahme p#{$pageId}: " . $e->getMessage());
            return [null, $alt];
        }
    }

    // ─── Interne Verlinkung (Silo-Logik) ─────────────────────────────────────

    private function injectInternalLinks(object $page, string $md): string
    {
        $links = [];
        // Pillar (Silo-Hub) — wird IMMER gesetzt.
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
        // Immer mind. den Pillar-Link anhängen (kein stiller Return mehr).
        // Bei dünnem Silo (wenige Geschwister) bleibt der Pillar als Minimum —
        // weitere Querverlinkungen ergänzt der Render-Layer beim Anzeigen.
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

        $words = $this->countWords($md);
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

    /** UTF-8-sichere Wortzählung (str_word_count zählt deutsche Umlaute falsch). */
    private function countWords(string $md): int
    {
        $plain = strip_tags($md);
        return preg_match_all('/\p{L}+/u', $plain, $m) ? count($m[0]) : 0;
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
