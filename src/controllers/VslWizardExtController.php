<?php
/**
 * glulando.de — VSL Wizard Extensions v1.0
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

        if (empty($script)) {
            Response::error('Kein Skript vorhanden.', 422); return;
        }

        // Max 500 Zeichen fuer Preview (ca. 30 Sekunden)
        $previewText = mb_substr($script, 0, 500);

        // Cartesia nicht erlaubt
        if ($provider === 'cartesia') $provider = 'google';

        $tts = TtsService::create($wid, $provider);
        if (!$tts) {
            Response::error("TTS Provider '{$provider}' nicht verfuegbar.", 400); return;
        }

        try {
            $result = $tts->synthesize($previewText);
            if (!$result['success']) {
                Response::error('Voice-Generierung fehlgeschlagen.', 500); return;
            }

            // Audio-URL zurueckgeben (temporaer auf Server)
            $audioUrl = $result['url'] ?? '';
            if (empty($audioUrl) && !empty($result['file'])) {
                // Datei in public/tmp verschieben fuer temporaeren Zugriff
                $tmpDir = '/home/glulando/htdocs/glulando.de/public/tmp';
                if (!is_dir($tmpDir)) @mkdir($tmpDir, 0755, true);
                $tmpName = 'vsl_preview_' . bin2hex(random_bytes(8)) . '.mp3';
                $tmpPath = $tmpDir . '/' . $tmpName;
                @rename($result['file'], $tmpPath);
                $audioUrl = '/tmp/' . $tmpName;
                // Auto-Cleanup nach 10 Minuten
                $this->scheduleCleanup($tmpPath, 600);
            }

            Response::success(['audio_url' => $audioUrl, 'provider' => $provider, 'chars' => mb_strlen($previewText)]);
        } catch (\Throwable $e) {
            Response::error('Voice-Preview Fehler: ' . $e->getMessage(), 500);
        }
    }

    /**
     * VSL-Salespage im Page Builder erstellen
     */
    public function createSalespage(array $params): void
    {
        $user = $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $vslId = (int)($input['vsl_id'] ?? 0);
        $s = $input['state'] ?? [];

        if (!$vslId) {
            Response::error('Keine VSL-ID.', 422); return;
        }

        // Credit-Check
        $credits = new CreditService();
        $balance = $credits->getBalance($user->sub, $wid);
        if ($balance < self::SALESPAGE_COST) {
            Response::error("Nicht genuegend Credits. Benoetigt: " . self::SALESPAGE_COST . ", Guthaben: {$balance}", 402); return;
        }

        // VSL-Daten laden
        $vsl = $this->db->fetch("SELECT * FROM vsls WHERE id = ? AND webapp_id = ?", [$vslId, $wid]);
        if (!$vsl) {
            Response::error('VSL nicht gefunden.', 404); return;
        }

        // RAG-Kontext fuer Design + Inhalt
        $ragCtx = '';
        try {
            $query = ($s['topic'] ?? $vsl->title) . ' Salespage Design Layout';
            $chunks = $this->rag->retrieve($wid, $query);
            if (!empty($chunks)) $ragCtx = $this->rag->buildContextBlock($chunks);
        } catch (\Throwable $e) {}

        // KI generiert Page-Builder JSON
        $headline = $vsl->headline ?: $vsl->title;
        $sub = $vsl->subheadline ?: '';
        $ctaText = $vsl->cta_text ?: 'Jetzt sichern!';
        $ctaUrl = $vsl->cta_url ?: '#';
        $bgColor = $vsl->background_color ?: '#000000';
        $textColor = $vsl->text_color ?: '#FFFFFF';
        $videoUrl = $vsl->video_url ?: '';
        $audience = $s['audience'] ?? '';
        $topic = $s['topic'] ?? $vsl->title;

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
        if ($ragCtx) {
            $prompt .= "\n\nDesign-Referenz aus der Wissensdatenbank:\n{$ragCtx}";
            $system .= " Nutze die Design-Referenzen wenn passend.";
        }

        try {
            $result = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.7, 3000);
            $content = trim($result['content'] ?? '');

            // JSON parsen
            $clean = preg_replace('/^```(?:json)?\s*/m', '', $content);
            $clean = preg_replace('/\s*```$/m', '', trim($clean));
            $pageData = json_decode($clean, true);
            if (!$pageData && preg_match('/[\[\{][\s\S]*[\]\}]/m', $clean, $m)) {
                $pageData = json_decode($m[0], true);
            }
            if (!$pageData) {
                Response::error('Seiten-Generierung fehlgeschlagen (KI-Antwort ungueltig).', 500); return;
            }

            // Slug generieren
            $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($topic));
            $slug = trim($slug, '-');
            $slug = 'vsl-' . substr($slug, 0, 40) . '-' . substr(uniqid(), -4);

            // In landing_pages Tabelle speichern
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

            // Credits abziehen
            $credits->deduct($user->sub, $wid, self::SALESPAGE_COST, "VSL-Salespage: {$headline}");

            Response::success([
                'page_id' => $pageId,
                'slug'    => $slug,
                'credits_used' => self::SALESPAGE_COST,
                'elements' => count($pageData),
            ]);
        } catch (\Throwable $e) {
            Response::error('Salespage-Generierung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    private function scheduleCleanup(string $path, int $seconds): void
    {
        // Einfacher Cleanup via at-Befehl oder ignorieren (Cron raumt /tmp auf)
        @exec("(sleep {$seconds} && rm -f " . escapeshellarg($path) . ") &");
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
