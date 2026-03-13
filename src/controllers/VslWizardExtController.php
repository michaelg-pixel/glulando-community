<?php
/**
 * glulando.de — VSL Wizard Extensions v1.1
 * v1.1: Dual-RAG-Query (Inhalt + Design getrennt), bessere Design-Referenz-Nutzung
 * Voice-Preview (30 Sek kostenlos) + Salespage-Generierung (Page Builder)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\CreditService;
use Glulando\Services\TtsService;

class VslWizardExtController
{
    private Database $db;
    private AiService $ai;
    private RagService $rag;

    private const SALESPAGE_COST = 8;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->rag = new RagService();
    }

    /**
     * 30-Sekunden Voice-Preview — kostenlos
     */
    public function voicePreview(array $params): void
    {
        $user = $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $provider = $input['provider'] ?? 'google';
        $script = $input['script'] ?? '';

        if (empty($script)) { Response::error('Kein Skript vorhanden.', 422); return; }

        $previewText = mb_substr($script, 0, 500);
        if ($provider === 'cartesia') $provider = 'google';

        $tts = TtsService::create($wid, $provider);
        if (!$tts) { Response::error("TTS Provider '{$provider}' nicht verfuegbar.", 400); return; }

        try {
            $result = $tts->synthesize($previewText);
            if (!$result['success']) { Response::error('Voice-Generierung fehlgeschlagen.', 500); return; }

            $audioUrl = $result['url'] ?? '';
            if (empty($audioUrl) && !empty($result['file'])) {
                $tmpDir = '/home/glulando/htdocs/glulando.de/public/tmp';
                if (!is_dir($tmpDir)) @mkdir($tmpDir, 0755, true);
                $tmpName = 'vsl_preview_' . bin2hex(random_bytes(8)) . '.mp3';
                $tmpPath = $tmpDir . '/' . $tmpName;
                @rename($result['file'], $tmpPath);
                $audioUrl = '/tmp/' . $tmpName;
                $this->scheduleCleanup($tmpPath, 600);
            }

            Response::success(['audio_url' => $audioUrl, 'provider' => $provider, 'chars' => mb_strlen($previewText)]);
        } catch (\Throwable $e) {
            Response::error('Voice-Preview Fehler: ' . $e->getMessage(), 500);
        }
    }

    /**
     * VSL-Salespage im Page Builder erstellen
     * Dual-RAG: 1) Inhaltliches Wissen (Topic) 2) Design-Referenzen (Farben, Layout, Sections)
     */
    public function createSalespage(array $params): void
    {
        $user = $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $vslId = (int)($input['vsl_id'] ?? 0);
        $s = $input['state'] ?? [];

        if (!$vslId) { Response::error('Keine VSL-ID.', 422); return; }

        $credits = new CreditService();
        $balance = $credits->getBalance($user->sub, $wid);
        if ($balance < self::SALESPAGE_COST) {
            Response::error("Nicht genuegend Credits. Benoetigt: " . self::SALESPAGE_COST . ", Guthaben: {$balance}", 402); return;
        }

        $vsl = $this->db->fetch("SELECT * FROM vsls WHERE id = ? AND webapp_id = ?", [$vslId, $wid]);
        if (!$vsl) { Response::error('VSL nicht gefunden.', 404); return; }

        $headline = $vsl->headline ?: $vsl->title;
        $sub = $vsl->subheadline ?: '';
        $ctaText = $vsl->cta_text ?: 'Jetzt sichern!';
        $ctaUrl = $vsl->cta_url ?: '#';
        $bgColor = $vsl->background_color ?: '#000000';
        $textColor = $vsl->text_color ?: '#FFFFFF';
        $videoUrl = $vsl->video_url ?: '';
        $audience = $s['audience'] ?? '';
        $topic = $s['topic'] ?? $vsl->title;

        // ═══════════════════════════════════════════════
        // DUAL-RAG: Inhalt + Design getrennt abfragen
        // ═══════════════════════════════════════════════
        $contentRag = '';
        $designRag = '';

        try {
            // Query 1: Inhaltliches Wissen (Produkt, Zielgruppe, Branche)
            $contentChunks = $this->rag->retrieve($wid, "{$topic} {$audience} Verkauf Angebot");
            if (!empty($contentChunks)) {
                $contentRag = $this->buildLabeledContext($contentChunks, 'Inhaltliches Fachwissen');
            }
        } catch (\Throwable $e) {}

        try {
            // Query 2: Design-Referenzen (Screenshots, Farben, Layout, Sections, CTA-Stil)
            $designChunks = $this->rag->retrieve($wid, "Salespage Landing Page Design Farbpalette Hero Section CTA Layout Typografie");
            if (!empty($designChunks)) {
                // Nur Chunks mit Design-Relevanz behalten (Score > 0.65 oder Design-Keywords)
                $filtered = array_filter($designChunks, function ($chunk) {
                    if ($chunk['score'] >= 0.72) return true;
                    $lower = strtolower($chunk['text']);
                    return str_contains($lower, 'farbpalette') || str_contains($lower, 'hero') ||
                           str_contains($lower, 'section') || str_contains($lower, 'layout') ||
                           str_contains($lower, 'cta') || str_contains($lower, 'typografie') ||
                           str_contains($lower, 'design') || str_contains($lower, '#') ||
                           str_contains($lower, 'gradient') || str_contains($lower, 'testimonial');
                });
                if (!empty($filtered)) {
                    $designRag = $this->buildLabeledContext(array_values($filtered), 'Design-Referenzen aus der Wissensdatenbank');
                }
            }
        } catch (\Throwable $e) {}

        // ═══════════════════════════════════════════════
        // Prompt mit getrennten RAG-Bloecken
        // ═══════════════════════════════════════════════
        $prompt = <<<PROMPT
Erstelle eine VSL-Salespage als JSON fuer den Page Builder.
Produkt: "{$topic}"
Zielgruppe: {$audience}
Headline: "{$headline}"
Sub-Headline: "{$sub}"
Video-URL: "{$videoUrl}"
CTA-Text: "{$ctaText}"
CTA-URL: "{$ctaUrl}"
Hintergrund: {$bgColor}, Text: {$textColor}

Erstelle ein JSON-Array mit Page-Builder-Elementen. Struktur pro Element:
{"type":"hero|text|video|cta|list|testimonial|faq|spacer","data":{...}}

Pflicht-Elemente (in dieser Reihenfolge):
1. hero: headline, subheadline, bg_color, text_color
2. video: video_url, autoplay:false
3. text: Kurzer Verkaufstext (3-4 Saetze, Benefit-fokussiert)
4. list: 4-5 Bullet Points (Benefits/Features)
5. cta: text, url, color
6. testimonial: 3 fiktive Testimonials (Name, Text, Sterne)
7. faq: 4 haeufige Fragen + Antworten
8. cta: Wiederholung am Ende

NUR JSON-Array zurueckgeben, kein weiterer Text.
PROMPT;

        $system = "Du bist ein Conversion-Experte. Erstelle hochkonvertierende VSL-Salespages. Deutsch, Du-Form. NUR valides JSON.";

        if ($designRag) {
            $prompt .= "\n\n" . $designRag;
            $system .= "\n\nWICHTIG: Nutze die Design-Referenzen als Vorlage! Uebernimm Farbpalette, Section-Reihenfolge, CTA-Stil, Layout und Typografie-Entscheidungen aus den Referenzen wenn passend. Die Referenzen stammen von erfolgreichen Seiten die der Admin als Vorlage hochgeladen hat.";
        }
        if ($contentRag) {
            $prompt .= "\n\n" . $contentRag;
            $system .= " Nutze das inhaltliche Fachwissen fuer praezise Texte und branchenspezifische Argumente.";
        }

        try {
            $result = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.7, 3000);
            $content = trim($result['content'] ?? '');

            $clean = preg_replace('/^```(?:json)?\s*/m', '', $content);
            $clean = preg_replace('/\s*```$/m', '', trim($clean));
            $pageData = json_decode($clean, true);
            if (!$pageData && preg_match('/[\[\{][\s\S]*[\]\}]/m', $clean, $m)) {
                $pageData = json_decode($m[0], true);
            }
            if (!$pageData) { Response::error('Seiten-Generierung fehlgeschlagen (KI-Antwort ungueltig).', 500); return; }

            $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($topic));
            $slug = 'vsl-' . substr(trim($slug, '-'), 0, 40) . '-' . substr(uniqid(), -4);

            $pageDataJson = base64_encode(json_encode($pageData));
            $pageId = $this->db->insert('landing_pages', [
                'webapp_id'   => $wid,
                'user_id'     => $user->sub ?? null,
                'title'       => "VSL: {$headline}",
                'slug'        => $slug,
                'page_type'   => 'vsl_page',
                'headline'    => $headline,
                'subheadline' => $sub,
                'page_data'   => $pageDataJson,
                'cta_text'    => $ctaText,
                'cta_url'     => $ctaUrl,
                'background_color' => $bgColor,
                'text_color'  => $textColor,
                'status'      => 'draft',
            ]);

            $credits->deduct($user->sub, $wid, self::SALESPAGE_COST, "VSL-Salespage: {$headline}");

            Response::success([
                'page_id' => $pageId,
                'slug'    => $slug,
                'credits_used' => self::SALESPAGE_COST,
                'elements' => count($pageData),
                'rag_used' => ['content' => !empty($contentRag), 'design' => !empty($designRag)],
            ]);
        } catch (\Throwable $e) {
            Response::error('Salespage-Generierung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Labeled RAG-Context (unterscheidet Inhalt vs Design im Prompt)
     */
    private function buildLabeledContext(array $chunks, string $label): string
    {
        if (empty($chunks)) return '';
        $ctx = "\n\n## {$label}:\n";
        foreach ($chunks as $i => $chunk) {
            $num = $i + 1;
            $src = $chunk['source'] ?? 'Unbekannt';
            $score = $chunk['score'] ?? 0;
            $ctx .= "---\n**Quelle {$num}** ({$src}, Relevanz: {$score}):\n{$chunk['text']}\n";
        }
        return $ctx;
    }

    private function scheduleCleanup(string $path, int $seconds): void
    {
        @exec("(sleep {$seconds} && rm -f " . escapeshellarg($path) . ") &");
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
