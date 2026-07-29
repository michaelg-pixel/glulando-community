<?php
/**
 * glulando.de — SeoGeneratorService v2.3
 * Generiert eine Ratgeber-Seite (seo_pages) aus Keyword (+ optional YouTube-Video):
 *   0. Falls kein Video gesetzt: passendes aus seo_youtube_pool ziehen (Auto-Match)
 *   1. Content via Gemini (aus Transkript ODER Keyword) → strukturiertes JSON
 *   2. Titelbild via fal.ai Flux schnell → public/uploads/seo/{id}.jpg
 *   3. Interne Silo-Links injizieren (Pillar + Geschwister) — GARANTIERT >=3
 *   4. Quality-Gate → status=live (bestanden) oder draft (durchgefallen)
 *   5. Passenden Freebie-Videokurs aus Bibliothek zuordnen (zusätzlich zum PDF)
 *   6. PDF-Freebie (Lead-Magnet) generieren → freebie_ref setzen
 *
 * v2.3 29.07.2026:
 *   - Quality-Gate Tabellen-Check repariert. Alt: str_contains($md, '|') — ein
 *     einziges Pipe-Zeichen irgendwo im Text (auch in einem Link oder Fliesstext)
 *     hat gereicht. Folge: 97 von 137 Live-Seiten hatten faktisch KEINE eigene
 *     Datentabelle, obwohl der Gate 99/100 vergeben hat → fehlendes Original-
 *     Element = Hauptursache fuer "Gecrawlt, zurzeit nicht indexiert" (GSC).
 *     Neu: hasRealTable() prueft auf eine echte Markdown-Trennzeile mit
 *     mindestens 2 Spalten (|---|---|). Fehlt sie → HARD FAIL (draft), nicht
 *     nur Punktabzug. Prompt fordert die Trennzeile jetzt explizit.
 * v2.2 03.07.2026:
 *   - injectInternalLinks (Longtail): Geschwister-Auswahl nach WENIGSTEN
 *     eingehenden internen Links statt ORDER BY RAND(). Verteilt Link-Equity
 *     gleichmaessig -> neue Seiten (bisher schwach verlinkt) bekommen zuerst
 *     eingehende Links -> besseres Indexierungssignal. Zusaetzlich: nur auf
 *     status=live verlinken (verhindert kuenftige tote Links auf Drafts).
 * v2.1 11.06.2026:
 *   - KI-Titelbild wird nach dem Speichern via AiImageTagger als KI-generiert
 *     gekennzeichnet (EU KI-VO Art. 50): sichtbares Badge (oeffentliches Bild)
 *     + maschinenlesbare IPTC-Metadaten. Fail-silent, beruehrt Bildlogik nicht.
 * v2.0 01.06.2026:
 *   - Einstiegs-Floskel "Du kennst das vielleicht…" aus dem System-Prompt
 *     entfernt. Sie war als Beispiel angegeben und wurde vom LLM fast immer
 *     1:1 übernommen → alle Ratgeber-Seiten starteten identisch. Jetzt:
 *     Anweisung für einen variantenreichen, themenspezifischen Einstieg
 *     (Szene/Frage/Zahl/Mini-Story) mit ausdrücklichem Verbot von
 *     Standard-Floskeln.
 * v1.9 25.05.2026:
 *   - Pillar bekommt KEINEN statischen "Verwandte Artikel"-Block mit Links zu
 *     eigenen Kindern mehr. Grund: Die Silo-View rendert die Kinder-Longtails
 *     ohnehin dynamisch als Karten-Grid (immer live-aktuell). Ein eingefrorener
 *     Block zeigte nach Keyword-Dedup/Aufräumen auf tote/gedraftete Seiten.
 *     Pillar erhält stattdessen 3 stabile Silo-Brücken-Links (andere Silos) →
 *     Quality-Gate (>=3 Links) bleibt erfüllt, ohne kannibalisierende Selbst-
 *     /Permutationslinks. Longtails unverändert (Hub + Geschwister), werden
 *     beim Rendern via RatgeberController::fixInternalLinks() live-gefiltert.
 * v1.8 24.05.2026:
 *   - Pillar bevorzugt page_type='top' bei interner Verlinkung (Link-Kaskade).
 * v1.7 24.05.2026:
 *   - injectInternalLinks GARANTIERT >=3 interne Links. Pillar-aware (leerer slug).
 *   - Quality-Gate: <3 interne Links Hard-Fail. word_count persistiert.
 * v1.6 23.05.2026: BUGFIXES (UTF-8-Wortzählung, MIN_WORDS 900, maxOutputTokens 16384).
 * v1.5 23.05.2026: + YouTube-Pool-Auto-Match.
 * v1.4 23.05.2026: + PDF-Freebie-Generierung.
 * v1.3 23.05.2026: + Freebie-Kurs-Matching.
 * v1.2 23.05.2026: + Aktuelles Jahr dynamisch im Prompt.
 * v1.1 23.05.2026: + Stil-Verankerung (YMYL-sicher).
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
    private const KNOWN_SILOS = [
        'online-geld-verdienen', 'geld-verdienen-mit-ki', 'passives-einkommen',
        'nebenjob', 'affiliate-marketing', 'online-business-starten',
    ];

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

        $isPillar = (($page->page_type ?? 'standard') === 'pillar');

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
            $data = $this->generateContent($page->keyword, $context, $isPillar);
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

            // 4. Interne Silo-Links injizieren (garantiert >=3)
            $md = $this->injectInternalLinks($page, $md, $isPillar);
            $linkCount = substr_count($md, '/ratgeber/');

            // 5. Titelbild generieren
            [$imagePath, $imageAlt] = $this->generateImage($pageId, $data);

            // 6. Slug + Hash. Pillar behält leeren slug (= Silo-Root-URL).
            $slug = $isPillar ? '' : ($page->slug ?: $this->slugify($page->keyword));
            $hash = hash('sha256', preg_replace('/\s+/', ' ', strip_tags($md)));
            $wordCount = $this->countWords($md);

            // 7. Quality-Gate
            [$passed, $score, $reasons] = $this->qualityGate(
                $md, $page->keyword, $data['h1'], $linkCount, (bool)$imagePath,
                !empty($data['meta_title']) && !empty($data['meta_desc']), $hash, $pageId
            );

            // 8. Persistieren (page_type bleibt unangetastet, word_count neu)
            $status = $passed ? 'live' : 'draft';
            $this->db->execute(
                "UPDATE seo_pages SET h1=?, slug=?, content_md=?, content_hash=?, word_count=?, image_path=?, image_alt=?,
                    meta_title=?, meta_desc=?, quality_score=?, status=? WHERE id=?",
                [
                    mb_substr($data['h1'], 0, 255), $slug, $md, $hash, $wordCount, $imagePath, mb_substr($imageAlt, 0, 255),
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

    private function generateContent(string $keyword, string $context, bool $isPillar = false): array
    {
        $key = IntegrationKeyHelper::getKey('gemini', $this->webappId);
        $year = date('Y');
        $system = $this->systemPrompt();
        $user = "Aktuelles Jahr: {$year}. Verwende AUSSCHLIESSLICH {$year} (oder neuer) "
              . "wenn eine Jahreszahl genannt wird. NIEMALS ältere Jahre wie 2023/2024.\n\n"
              . "Ziel-Keyword: \"{$keyword}\"\n";
        if ($isPillar) {
            $user .= "\nWICHTIG: Dies ist die PILLAR-/Hauptseite des Themas. Schreibe besonders "
                   . "umfassend und tiefgehend, mindestens 1800 Wörter, und decke alle wichtigen "
                   . "Unterthemen ab (Überblick statt Einzelaspekt).\n";
        }
        if ($context !== '') {
            $user .= "\nNutze folgendes Video-Transkript als inhaltliche Grundlage (umschreiben, NICHT kopieren):\n"
                   . mb_substr($context, 0, 12000) . "\n";
        }
        $user .= "\nFinde für diesen Artikel einen eigenen, zum Keyword passenden Einstieg. "
               . "Wiederhole KEINE Standard-Floskel.\n";
        $user .= "\nPFLICHT: Der Artikel MUSS mindestens eine echte Markdown-Tabelle mit Trennzeile "
               . "enthalten (Beispiel: | Spalte | Spalte |\\n| --- | --- |\\n| Wert | Wert |). "
               . "Ohne diese Tabelle wird der Artikel automatisch abgelehnt.\n";
        $user .= "\nErstelle jetzt die Ratgeber-Seite als JSON.";

        $payload = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['parts' => [['text' => $user]]]],
            'generationConfig' => [
                'temperature' => 0.85,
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
            . "- Einstieg: Steige individuell und zum konkreten Thema passend ein — z.B. mit einer kurzen "
            . "Szene, einer überraschenden Zahl, einer konkreten Frage oder einer Mini-Geschichte. Jeder "
            . "Artikel soll einen ANDEREN, eigenständigen Einstieg haben.\n"
            . "- WICHTIG: Beginne NICHT mit Standard-Floskeln wie \"Du kennst das vielleicht\", "
            . "\"Stell dir vor\", \"Hast du dich schon mal gefragt\" oder ähnlichen austauschbaren "
            . "Phrasen. Kein trockener Definitions-Einstieg.\n"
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
            . "- PFLICHT: Mindestens eine echte Markdown-Tabelle mit mindestens 2 Spalten und "
            . "Trennzeile (| --- | --- |) — als Vergleichstabelle oder Beispielrechnung mit "
            . "konkreten, realistischen Zahlen. Ein Artikel ohne diese Tabelle wird abgelehnt.\n"
            . "- Mobil-lesbar: kurze Absätze (2-4 Sätze), Zwischenüberschriften, gelegentlich Aufzählungen.\n\n"
            . "Antworte AUSSCHLIESSLICH mit gültigem JSON in genau dieser Struktur:\n"
            . "{\n"
            . "  \"h1\": \"...\",\n"
            . "  \"meta_title\": \"max 60 Zeichen, Keyword vorne\",\n"
            . "  \"meta_desc\": \"max 155 Zeichen, mit Keyword, neugierig machend\",\n"
            . "  \"content_md\": \"vollständiger Markdown-Artikel ab H1, inkl. Markdown-Tabelle\",\n"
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

            // EU KI-VO Art. 50: KI-Bild kennzeichnen — oeffentliches Bild, daher
            // sichtbares Badge + maschinenlesbare IPTC-Metadaten. Fail-silent.
            try {
                AiImageTagger::tag($file, true);
            } catch (\Throwable $e) {
                error_log("[SeoGen] KI-Bild-Tag fehl p#{$pageId}: " . $e->getMessage());
            }

            return ["/uploads/seo/{$pageId}.jpg", $alt];
        } catch (\Throwable $e) {
            error_log("[SeoGen] Bild-Ausnahme p#{$pageId}: " . $e->getMessage());
            return [null, $alt];
        }
    }

    // ─── Interne Verlinkung (Silo-Logik) — garantiert >=3 Links ──────────────

    private function injectInternalLinks(object $page, string $md, bool $isPillar = false): string
    {
        $silo = $page->silo;
        $links = [];

        if ($isPillar) {
            // Pillar/Hub: KEINE statischen Links zu eigenen Kindern. Die Silo-View
            // rendert die Kinder-Longtails dynamisch als Karten-Grid (immer live).
            // Stattdessen 3 STABILE Silo-Brücken-Links (andere Silos) -> erfüllt das
            // Quality-Gate (>=3 Links) dauerhaft, ohne dass Dedup/Aufräumen je tote
            // Links im Pillar-Text erzeugt. Bevorzugt Silos mit Live-Seiten.
            $others = $this->db->query(
                "SELECT silo, COUNT(*) AS n FROM seo_pages
                 WHERE silo <> ? AND status='live' AND silo IS NOT NULL
                 GROUP BY silo ORDER BY n DESC LIMIT 3",
                [$silo]
            ) ?: [];
            foreach ($others as $o) {
                $label = ucwords(str_replace('-', ' ', $o->silo));
                $links[] = "- [Ratgeber: {$label}](/ratgeber/{$o->silo}/)";
            }
            // Auffüllen aus KNOWN_SILOS, falls noch keine anderen Silos live sind.
            if (count($links) < self::MIN_INTERNAL_LINKS) {
                foreach (self::KNOWN_SILOS as $s) {
                    if ($s === $silo) continue;
                    $label = ucwords(str_replace('-', ' ', $s));
                    $entry = "- [Ratgeber: {$label}](/ratgeber/{$s}/)";
                    if (!in_array($entry, $links, true)) $links[] = $entry;
                    if (count($links) >= self::MIN_INTERNAL_LINKS) break;
                }
            }
            // Letzter Fallback: Übersicht (zählt als interner /ratgeber/-Link).
            if (count($links) < self::MIN_INTERNAL_LINKS) {
                $links[] = "- [Alle Ratgeber im Überblick](/ratgeber/)";
            }
            return $md . "\n\n## Weitere Themen\n" . implode("\n", $links) . "\n";
        } else {
            // Longtail: Pillar-Hub (immer) + bis zu 3 Geschwister.
            // Geschwister-Auswahl nach WENIGSTEN eingehenden internen Links
            // (statt RAND()): verteilt Link-Equity gleichmaessig, sodass neue
            // Seiten zuerst eingehende Links bekommen -> besseres Indexsignal.
            // inbound = wie oft der Slug bereits in anderen Live-content_md
            // verlinkt ist. Nur status=live als Ziel (keine toten Draft-Links).
            $links[] = "- [Übersicht: " . ucwords(str_replace('-', ' ', $silo)) . "](/ratgeber/{$silo}/)";
            $siblings = $this->db->query(
                "SELECT s.slug, s.h1, s.keyword,
                    (SELECT COUNT(*) FROM seo_pages t
                     WHERE t.silo = s.silo AND t.id <> s.id AND t.status = 'live'
                       AND t.content_md LIKE CONCAT('%/ratgeber/', s.silo, '/', s.slug, '%')
                    ) AS inbound
                 FROM seo_pages s
                 WHERE s.silo = ? AND s.id != ? AND s.slug IS NOT NULL AND s.slug != ''
                   AND s.page_type <> 'pillar' AND s.status = 'live'
                 ORDER BY inbound ASC, s.id DESC LIMIT 3",
                [$silo, $page->id]
            );
            foreach (($siblings ?: []) as $s) {
                $label = $s->h1 ?: $s->keyword;
                $links[] = "- [{$label}](/ratgeber/{$silo}/{$s->slug})";
            }
        }

        // Garantie >=3 interne Links: Fallbacks anhängen, falls zu wenige.
        if (count($links) < self::MIN_INTERNAL_LINKS) {
            $links[] = "- [Alle Ratgeber im Überblick](/ratgeber/)";
        }
        if (count($links) < self::MIN_INTERNAL_LINKS) {
            $bridge = $this->pickBridgeSilo($silo);
            if ($bridge) {
                $links[] = "- [Ratgeber: " . ucwords(str_replace('-', ' ', $bridge)) . "](/ratgeber/{$bridge}/)";
            }
        }

        return $md . "\n\n## Verwandte Artikel\n" . implode("\n", $links) . "\n";
    }

    /** Wählt ein anderes Silo als Brücken-Linkziel (bevorzugt eines mit Live-Seiten). */
    private function pickBridgeSilo(string $current): ?string
    {
        $row = $this->db->queryOne(
            "SELECT silo FROM seo_pages
             WHERE silo <> ? AND status = 'live' AND silo IS NOT NULL
             GROUP BY silo ORDER BY COUNT(*) DESC LIMIT 1",
            [$current]
        );
        if ($row && !empty($row->silo)) return $row->silo;
        foreach (self::KNOWN_SILOS as $s) {
            if ($s !== $current) return $s;
        }
        return null;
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

        // v2.3: echte Markdown-Tabelle statt "irgendwo ein Pipe-Zeichen".
        $hasTable = $this->hasRealTable($md);
        if (!$hasTable) { $reasons[] = 'Keine echte Tabelle/Beispielrechnung'; $score -= 25; }

        if ($linkCount < self::MIN_INTERNAL_LINKS) { $reasons[] = "Zu wenig interne Links ({$linkCount})"; $score -= 15; }

        if (!$hasImage) { $reasons[] = 'Kein Bild'; $score -= 10; }
        if (!$metaOk) { $reasons[] = 'Meta unvollständig'; $score -= 10; }

        // Duplikat-Check gegen bestehende Seiten
        $dup = $this->db->queryOne(
            "SELECT id FROM seo_pages WHERE content_hash = ? AND id != ? LIMIT 1",
            [$hash, $pageId]
        );
        if ($dup) { $reasons[] = 'Duplikat erkannt'; $score -= 40; }

        // Hard-Fail-Kriterien: Score, Mindestlänge, kein Duplikat, >=3 interne
        // Links (Backstop — Injektion garantiert >=3) UND echte Tabelle.
        // Ohne Original-Element (Tabelle/Beispielrechnung) ist die Seite für
        // Google austauschbarer KI-Text -> geht als Entwurf in den Review.
        $passed = (
            $score >= 70
            && $words >= self::MIN_WORDS
            && !$dup
            && $linkCount >= self::MIN_INTERNAL_LINKS
            && $hasTable
        );
        return [$passed, max(0, $score), $reasons];
    }

    /**
     * Echte Markdown-Tabelle erkennen: eine Zeile, die nur aus |, -, : und
     * Leerzeichen besteht und mindestens 2 Spalten-Trenner (---) enthält.
     * Verhindert False-Positives durch einzelne Pipe-Zeichen im Fließtext.
     */
    private function hasRealTable(string $md): bool
    {
        foreach (preg_split('/\r?\n/', $md) as $line) {
            $t = trim($line);
            if ($t === '' || strpos($t, '-') === false || strpos($t, '|') === false) continue;
            if (!preg_match('/^\|?[\s:|-]+\|?$/', $t)) continue;
            if (preg_match_all('/-{3,}/', $t) >= 2) return true;
        }
        return false;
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
