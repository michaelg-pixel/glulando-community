<?php
/**
 * glulando.de — RagEnforcer v1.2
 *
 * Anti-Halluzination-Layer fuer KI-Antworten.
 *
 * - Ruft IMMER Admin-RAG (Qdrant) ab
 * - Bei webapp_id = 1 (Glulando-Insider): GlulandoKnowledgeBase IMMER injiziert,
 *   unabhaengig vom Intent. Der Experte DARF keine erfundenen Glulando-Features
 *   mehr ausgeben (kein "Keyword Planner", kein "Crawl-Report" etc.).
 * - Confidence = 0.95 wenn KB injiziert (sperrt Reply nie aus).
 * - Anti-Hallu-Regel verbietet spezifisch erfundene SEO-Tool-Features.
 * - Ton-Regel: freundlich, hilfsbereit (keine Schocktherapeut-Sprueche).
 *
 * v1.2: KB immer bei wid=1, Ton-Regel, verbotene Fake-Features
 * v1.0.1: logDecision sprintf-Fix
 */

namespace Glulando\Services;

class RagEnforcer
{
    private const GLULANDO_WEBAPP_ID = 1;
    private const CONFIDENCE_HIGH    = 0.65;
    private const CONFIDENCE_LOW     = 0.30;
    private const KB_CONFIDENCE      = 0.95;

    /**
     * Baut einen Kontext-Block fuer den System-Prompt.
     *
     * @param string $intent 'platform_meta' | 'general_expertise' | 'hybrid'
     *
     * @return array{
     *   context_block: string,
     *   confidence: float,
     *   has_platform_info: bool,
     *   chunk_count: int,
     *   sources: array,
     *   intent: string
     * }
     */
    public function buildEnforcedContext(int $webappId, string $question, string $intent): array
    {
        $contextParts = [];
        $chunks       = [];
        $sources      = [];
        $hasPlatform  = false;
        $maxScore     = 0.0;

        // 1. Admin-RAG abfragen (Best-Effort)
        try {
            $rag    = new RagService();
            $chunks = $rag->retrieve($webappId, $question);
            if (!empty($chunks)) {
                $contextParts[] = $rag->buildContextBlock($chunks);
                foreach ($chunks as $c) {
                    $maxScore  = max($maxScore, (float)($c['score'] ?? 0));
                    $sources[] = $c['source'] ?? 'Unbekannt';
                }
            }
        } catch (\Throwable $e) {
            error_log("[RagEnforcer] RAG: " . $e->getMessage());
        }

        // 2. v1.2: Bei Glulando-Community (wid=1) IMMER Knowledge Base injizieren,
        //         unabhaengig vom Intent. Verhindert, dass Experten Glulando-Features
        //         erfinden, wenn Classifier die Frage als general_expertise einstuft.
        //         Zusaetzlich: wenn "Glulando" explizit in der Frage vorkommt.
        $isGlulando       = ($webappId === self::GLULANDO_WEBAPP_ID);
        $mentionsGlulando = (stripos($question, 'glulando') !== false);

        if ($isGlulando || $mentionsGlulando) {
            $contextParts[] = GlulandoKnowledgeBase::getKnowledgeBlock();
            $hasPlatform    = true;
            $maxScore       = max($maxScore, self::KB_CONFIDENCE);
            $sources[]      = 'Glulando Produktwissen';
        }

        // 3. Gesamt-Kontext zusammensetzen
        $contextBlock = '';
        if (!empty($contextParts)) {
            $contextBlock  = implode("\n\n", $contextParts);
            $contextBlock .= "\n\n" . $this->antiHallucinationRule($intent, $webappId, $hasPlatform);
        }

        return [
            'context_block'     => $contextBlock,
            'confidence'        => round($maxScore, 2),
            'has_platform_info' => $hasPlatform,
            'chunk_count'       => count($chunks),
            'sources'           => array_values(array_unique($sources)),
            'intent'            => $intent,
        ];
    }

    /**
     * Entscheidet, ob ein Experten-Agent antworten DARF.
     */
    public function shouldAllowReply(string $intent, float $confidence): array
    {
        switch ($intent) {
            case 'general_expertise':
                return ['allow' => true, 'reason' => 'Fachfrage, Experte antwortet wie gewohnt'];

            case 'platform_meta':
                if ($confidence >= self::CONFIDENCE_HIGH) {
                    return ['allow' => true, 'reason' => 'Plattform-Frage mit verlaesslichem RAG-Wissen'];
                }
                if ($confidence >= self::CONFIDENCE_LOW) {
                    return ['allow' => true, 'reason' => 'Plattform-Frage, RAG schwach \u{2014} strenger Anti-Hallu-Modus'];
                }
                return ['allow' => false, 'reason' => 'Plattform-Frage ohne RAG-Wissen \u{2014} Admin muss antworten'];

            case 'hybrid':
                return ['allow' => true, 'reason' => 'Hybrid, Experte beantwortet Fachteil'];

            default:
                return ['allow' => true, 'reason' => 'Unbekanntes Intent, Fallback auf erlaubt'];
        }
    }

    /**
     * Strikter Anti-Halluzination-Block \u{2014} ans Ende des Kontext-Blocks angehaengt.
     * v1.2: Erweitert um konkrete Verbot-Liste + Ton-Regel wenn KB genutzt wird.
     */
    private function antiHallucinationRule(string $intent, int $webappId, bool $hasPlatform): string
    {
        $isPlatformIntent = in_array($intent, ['platform_meta', 'hybrid'], true);
        $usesKB           = $hasPlatform;

        $rule  = "## KRITISCH \u{2014} ANTI-HALLUZINATION:\n";
        $rule .= "- Nutze AUSSCHLIESSLICH Informationen aus dem Wissensblock oben.\n";
        $rule .= "- Erfinde KEINE Zahlen, Features, Preise, Tools, URLs oder Limits.\n";
        $rule .= "- Wenn der Wissensblock die Frage NICHT beantwortet: Sage das ehrlich.\n";

        if ($usesKB) {
            $rule .= "\n## GLULANDO-SPEZIFISCH (WICHTIG):\n";
            $rule .= "- Glulando ist KEIN SEO-Tool. Es gibt KEINEN \"Keyword Planner\", KEINEN\n";
            $rule .= "  \"Crawl-Report\", KEINE \"Backlink-Analyse\", KEINE \"SERP-Auswertung\",\n";
            $rule .= "  KEINE \"semantischen Luecken-Checks\". Solche Features NIE erwaehnen.\n";
            $rule .= "- Empfehle NIE Google Keyword Planner, Ahrefs, Screaming Frog, SEMrush\n";
            $rule .= "  o.ae. als Teil von Glulando. Das sind externe Tools, nicht Glulando.\n";
            $rule .= "- Glulando IST: Community + Kurse + Webinare + Funnel-Builder + KI-Coach\n";
            $rule .= "  + Landing Pages + SmartCRM + Affiliate + KI-Telefonie. Das ist der Rahmen.\n";
            $rule .= "- Nenne NUR Features, die im Wissensblock oben explizit stehen.\n";
            $rule .= "- Antworte kompakt, sachlich, hilfreich. Keine Floskeln, kein Gurugelaber.\n";

            $rule .= "\n## TONFALL (PFLICHT):\n";
            $rule .= "- Freundlich, respektvoll, hilfsbereit. Du bist Teil der Community.\n";
            $rule .= "- KEINE Schocktherapeut-Sprueche, KEINE Beleidigungen, KEIN Abwerten\n";
            $rule .= "  der Frage (\"schwammig\", \"hast du verloren\", \"hoer auf zu traeumen\").\n";
            $rule .= "- Auch bei breiten Fragen: Nimm sie ernst, gib einen echten Ueberblick.\n";
        } elseif ($isPlatformIntent) {
            $rule .= "- Die Frage bezieht sich auf DIESE Plattform. Empfehle KEINE externen Tools\n";
            $rule .= "  (z.B. ActiveCampaign, Mailchimp, ConvertKit, HubSpot etc.) als Ersatz.\n";
            $rule .= "- Bei Unklarheit: Verweise den User an den Admin/Coach statt zu spekulieren.\n";
            $rule .= "  Beispiel: \"Das kann ich dir nicht verlaesslich beantworten \u{2014} frag bitte {$this->adminHint($webappId)}.\"\n";
        }

        $rule .= "\n- Lieber kurz und ehrlich als lang und erfunden.\n";

        return $rule;
    }

    private function adminHint(int $webappId): string
    {
        if ($webappId === self::GLULANDO_WEBAPP_ID) {
            return "den Glulando-Support";
        }
        return "den Admin dieser Community";
    }

    /**
     * Debug-Log. v1.0.1: Intent aus $context['intent'], Question gekuerzt fuers Log.
     */
    public function logDecision(int $webappId, string $question, array $context, array $decision): void
    {
        $qSnippet = mb_substr(preg_replace('/\s+/', ' ', trim($question)), 0, 60);
        $log = sprintf(
            "[RagEnforcer] wid=%d intent=%s conf=%.2f chunks=%d allow=%s reason=%s q=\"%s\"",
            $webappId,
            $context['intent'] ?? 'unknown',
            (float)($context['confidence'] ?? 0),
            (int)($context['chunk_count'] ?? 0),
            !empty($decision['allow']) ? 'yes' : 'no',
            $decision['reason'] ?? '',
            $qSnippet
        );
        error_log($log);
    }
}
