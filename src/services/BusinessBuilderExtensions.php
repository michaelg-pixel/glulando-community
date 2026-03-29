<?php
/**
 * BusinessBuilderExtensions v1.0
 * Erweiterte Pipelines fuer den Business Builder:
 * 1. WebinarVideoPipeline — 60min Video mit TTS + Untertitel
 * 2. 3D-Produktbild via FalAiService
 * 3. Digistore24-Verknuepfung am Kurs
 * 4. KI-Call Automation Step im Funnel (no_purchase → phone_call)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class BusinessBuilderExtensions
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * 1. Webinar-Video via WebinarVideoPipeline erstellen
     * Generiert KI-Skript → TTS → Slide-Videos → Concat → Untertitel → Bunny
     * @return array{success:bool, video_url?:string, duration?:int}
     */
    public function createWebinarVideo(int $webinarId, int $wid, array $bp): array
    {
        $webinar = $bp['webinar'] ?? [];
        $niche = $bp['niche'] ?? 'Business';
        $duration = (int)($webinar['duration_minutes'] ?? 60);

        // KI-Skript erstellen und speichern
        $script = $this->generateWebinarScript($wid, $niche, $webinar, $duration);
        if (!$script) return ['success' => false, 'error' => 'Skript-Generierung fehlgeschlagen'];

        // Skript in DB speichern (WebinarVideoPipeline liest es von dort)
        $this->db->insert(
            "INSERT INTO webinar_scripts (webinar_id, script_text, script_outline, created_at) VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE script_text = VALUES(script_text), script_outline = VALUES(script_outline)",
            [$webinarId, $script['text'], json_encode($script['outline'])]
        );

        // Pipeline starten
        try {
            $pipeline = new WebinarVideoPipeline($webinarId);
            return $pipeline->run();
        } catch (\Throwable $e) {
            error_log("BB WebinarVideo: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * KI-Webinar-Skript generieren (60min = ~8000-12000 Woerter)
     */
    private function generateWebinarScript(int $wid, string $niche, array $webinar, int $minutes): ?array
    {
        $ai = new AiService();
        $sections = max(4, min(12, (int)($minutes / 8)));
        $wordsPerSection = (int)(($minutes * 140) / $sections); // ~140 Woerter/Minute

        $system = "Du bist ein Webinar-Skript-Experte. Erstelle ein {$minutes}-Minuten Webinar-Skript.\n"
            . "Antworte NUR als JSON.\n"
            . "Jeder Abschnitt: {$wordsPerSection} Woerter. Deutsch, professionell, conversion-optimiert.\n"
            . "Aufbau: Hook → Problem → Expertise → Content → Case Studies → Angebot → CTA → Bonus → Schluss\n"
            . 'JSON: {"sections":[{"title":"...","text":"VOLLSTAENDIGER TEXT '.$wordsPerSection.' Woerter"}]}';

        $msg = "Nische: {$niche}\nTitel: " . ($webinar['title'] ?? $niche . ' Webinar')
            . "\nAngebot: " . ($webinar['offer_title'] ?? 'Premium-Programm')
            . "\nPreis: " . ($webinar['offer_price'] ?? 297) . " EUR\nAbschnitte: {$sections}";

        try {
            $result = $ai->chat($system, [['role'=>'user','content'=>$msg]], $ai->resolveModel($wid, 'content'), $wid, 0.7, 8000);
            $json = preg_replace('/^```json?\s*|```$/m', '', trim($result['content'] ?? ''));
            $parsed = json_decode($json, true);
            if (!$parsed && preg_match('/\{[\s\S]*\}/m', $json, $m)) $parsed = json_decode($m[0], true);
            if (!$parsed || empty($parsed['sections'])) return null;

            // Zusammenbauen: ## Titel\nText
            $fullText = '';
            $outline = [];
            foreach ($parsed['sections'] as $sec) {
                $fullText .= "## " . ($sec['title'] ?? 'Abschnitt') . "\n\n" . ($sec['text'] ?? '') . "\n\n";
                $outline[] = ['title' => $sec['title'] ?? ''];
            }
            return ['text' => trim($fullText), 'outline' => $outline];
        } catch (\Throwable $e) {
            error_log("BB WebinarScript: " . $e->getMessage());
            return null;
        }
    }

    /**
     * 2. 3D-Produktbild generieren via FalAiService
     * @return string|null Image-URL
     */
    public function generate3dProductImage(int $wid, string $niche, string $productTitle, string $price): ?string
    {
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $wid);
        if (!$falKey) $falKey = getenv('FAL_AI_API_KEY') ?: '';
        if (empty($falKey)) return null;

        $fal = new FalAiService($falKey);
        $prompt = "Professional 3D product mockup box for digital course: \"{$productTitle}\". "
            . "Niche: {$niche}. Price: {$price} EUR. "
            . "Realistic 3D software box / DVD case design, floating on gradient background, "
            . "premium look, glossy material, studio lighting, no text on box, "
            . "clean modern design, suitable for Digistore24 product listing. 16:9 landscape.";

        try {
            $result = $fal->generateImage($prompt, [
                'model' => 'fal-ai/flux/dev', // bessere Qualitaet fuer Produktbilder
                'size' => 'landscape_16_9',
                'count' => 1,
            ]);
            return $result['data']['images'][0]['url'] ?? null;
        } catch (\Throwable $e) {
            error_log("BB 3D-Image: " . $e->getMessage());
            return null;
        }
    }

    /**
     * 3. Digistore24-Verknuepfung am Kurs setzen
     * Setzt digistore_product_id + payment_provider + price
     */
    public function linkDigistore(int $courseId, int $wid, string $price, ?string $dsProductId = null): bool
    {
        // Pruefen ob DS24-Config existiert
        $dsConfig = $this->db->queryOne(
            "SELECT digistore_api_key FROM webapp_api_configs WHERE webapp_id = ?", [$wid]
        );
        $hasDsKey = !empty($dsConfig->digistore_api_key ?? '');

        // Fallback: Platform-Level
        if (!$hasDsKey) {
            $platformDs = $this->db->queryOne(
                "SELECT `value` FROM platform_settings WHERE `key` = 'digistore_api_key'"
            );
            $hasDsKey = !empty($platformDs->value ?? '');
        }

        $provider = $hasDsKey ? 'digistore' : 'none';
        $priceVal = (float)preg_replace('/[^0-9.]/', '', $price);

        $fields = ['price = ?', 'payment_provider = ?'];
        $vals = [$priceVal, $provider];

        if ($dsProductId) {
            $fields[] = 'digistore_product_id = ?';
            $vals[] = $dsProductId;
        }

        $vals[] = $courseId;
        $vals[] = $wid;

        $this->db->execute(
            "UPDATE courses SET " . implode(', ', $fields) . " WHERE id = ? AND webapp_id = ?", $vals
        );

        return true;
    }

    /**
     * 4. KI-Call Automation in Funnel einfuegen
     * Fuegt einen phone_call Step nach dem Webinar/Salespage Step ein
     * mit Trigger "no_purchase" → KI ruft an wenn nicht gekauft
     */
    public function addCallAutomation(int $funnelId, int $wid, int $userId, array $bp): ?int
    {
        // Telefonie verfuegbar?
        if (!TelephonyDiscoveryService::isConfigured($wid)) return null;

        $niche = $bp['niche'] ?? 'Business';
        $offer = $bp['webinar']['offer_title'] ?? $bp['course']['title'] ?? 'Angebot';
        $price = $bp['price'] ?? '297';

        // Webinar oder Salespage Step finden (nach dem der Call kommen soll)
        $triggerStep = $this->db->queryOne(
            "SELECT id, step_order, canvas_x, canvas_y FROM funnel_steps
             WHERE funnel_id = ? AND step_type IN ('webinar','salespage','vsl')
             ORDER BY step_order DESC LIMIT 1",
            [$funnelId]
        );
        if (!$triggerStep) return null;

        // Phone-Call Step anlegen
        $callStepId = $this->db->insert(
            "INSERT INTO funnel_steps (funnel_id, title, step_type, step_order, config, push_title, push_body, canvas_x, canvas_y, status) VALUES (?, ?, 'phone_call', ?, ?, ?, ?, ?, ?, 'active')",
            [
                $funnelId,
                'KI-Closer Call',
                (int)$triggerStep->step_order + 10,
                json_encode([
                    'trigger' => 'no_purchase',
                    'delay_hours' => 2,
                    'purpose' => 'webinar_followup',
                    'script_prompt' => "Du bist ein freundlicher Sales-Agent fuer '{$niche}'. "
                        . "Der Teilnehmer war gerade in einem Webinar ueber '{$offer}' (Preis: {$price} EUR) "
                        . "und hat NICHT gekauft. Finde heraus warum nicht und hilf, Einwaende zu ueberwinden. "
                        . "Sei empathisch, nicht pushy. Biete ggf. einen Bonus oder Ratenzahlung an.",
                    'max_duration' => 5,
                ]),
                "Noch Fragen zu {$offer}?",
                "Hey! Ich wollte kurz nachfragen ob du noch Fragen zum {$offer} hast.",
                (int)$triggerStep->canvas_x + 280,
                (int)$triggerStep->canvas_y + 200,
            ]
        );

        // Connection: Trigger-Step → Call-Step (variant: keine/default = immer)
        $this->db->insert(
            "INSERT INTO funnel_connections (funnel_id, from_step_id, to_step_id, condition_type, variant) VALUES (?, ?, ?, 'no_purchase', NULL)",
            [$funnelId, (int)$triggerStep->id, $callStepId]
        );

        return $callStepId;
    }

    /**
     * Produktbild am Kurs speichern (als Thumbnail)
     */
    public function saveCourseProductImage(int $courseId, string $imageUrl): void
    {
        $this->db->execute(
            "UPDATE courses SET thumbnail_url = ? WHERE id = ?",
            [$imageUrl, $courseId]
        );
    }
}
