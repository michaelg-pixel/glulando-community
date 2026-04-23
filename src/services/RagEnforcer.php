<?php
/**
 * glulando.de — RagEnforcer v1.0
 *
 * Anti-Halluzination-Layer fuer KI-Antworten.
 *
 * - Ruft IMMER Admin-RAG (Qdrant) ab
 * - Bei webapp_id = 1 (Glulando-Insider): zusaetzlich GlulandoKnowledgeBase
 * - Liefert Confidence-Score: Wie gut sind die RAG-Treffer?
 * - Baut strikten Prompt-Block mit Anti-Halluzination-Regel
 *
 * Wird vom FakeMemberExpertReplyService genutzt, damit Experten-Antworten
 * NUR auf echtem Wissen basieren — keine erfundenen Features/Preise/Tools.
 */

namespace Glulando\Services;

class RagEnforcer
{
    private const GLULANDO_WEBAPP_ID = 1;
    private const CONFIDENCE_HIGH   = 0.65;
    private const CONFIDENCE_LOW    = 0.30;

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
     *   sources: array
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

        // 2. Bei Glulando-Insider (wid=1) UND Plattform-Frage: Knowledge Base injizieren
        if ($webappId === self::GLULANDO_WEBAPP_ID && in_array($intent, ['platform_meta', 'hybrid'], true)) {
            $contextParts[] = GlulandoKnowledgeBase::getKnowledgeBlock();
            $hasPlatform   = true;
            $maxScore      = max($maxScore, 0.9); // Knowledge Base ist kuratiert → hohe Confidence
            $sources[]     = 'Glulando Produktwissen';
        }

        // 3. Gesamt-Kontext zusammensetzen
        $contextBlock = '';
        if (!empty($contextParts)) {
            $contextBlock = implode("\n\n", $contextParts);
            $contextBlock .= "\n\n" . $this->antiHallucinationRule($intent, $webappId);
        }

        return [
            'context_block'     => $contextBlock,
            'confidence'        => round($maxScore, 2),
            'has_platform_info' => $hasPlatform,
            'chunk_count'       => count($chunks),
            'sources'           => array_values(array_unique($sources)),
        ];
    }

    /**
     * Entscheidet, ob ein Experten-Agent antworten DARF.
     *
     * Regeln:
     *  - general_expertise  → JA, immer (Fachwissen + RAG-Kontext)
     *  - platform_meta + hohe Confidence → JA (RAG-Wissen reicht aus)
     *  - platform_meta + niedrige Confidence → NEIN (sonst Halluzination)
     *  - hybrid → JA (Experte antwortet Fachteil, weist Plattform-Teil weiter)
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
                    return ['allow' => true, 'reason' => 'Plattform-Frage, RAG schwach — strenger Anti-Hallu-Modus'];
                }
                return ['allow' => false, 'reason' => 'Plattform-Frage ohne RAG-Wissen — Admin muss antworten'];

            case 'hybrid':
                return ['allow' => true, 'reason' => 'Hybrid, Experte beantwortet Fachteil'];

            default:
                return ['allow' => true, 'reason' => 'Unbekanntes Intent, Fallback auf erlaubt'];
        }
    }

    /**
     * Strikter Anti-Halluzination-Block — wird ans Ende des Kontext-Blocks angehaengt.
     */
    private function antiHallucinationRule(string $intent, int $webappId): string
    {
        $isPlatform = in_array($intent, ['platform_meta', 'hybrid'], true);

        $rule = "## KRITISCH — ANTI-HALLUZINATION:\n";
        $rule .= "- Nutze AUSSCHLIESSLICH Informationen aus dem Wissensblock oben.\n";
        $rule .= "- Erfinde KEINE Zahlen, Features, Preise, Tools, URLs oder Limits.\n";
        $rule .= "- Wenn der Wissensblock die Frage NICHT beantwortet: Sage das ehrlich.\n";

        if ($isPlatform) {
            $rule .= "- Die Frage bezieht sich auf DIESE Plattform. Empfehle KEINE externen Tools\n";
            $rule .= "  (z.B. ActiveCampaign, Mailchimp, ConvertKit, HubSpot etc.) als Ersatz.\n";
            $rule .= "- Bei Unklarheit: Verweise den User an den Admin/Coach statt zu spekulieren.\n";
            $rule .= "  Beispiel: \"Das kann ich dir nicht verlaesslich beantworten — frag bitte {$this->adminHint($webappId)}.\"\n";
        }

        $rule .= "- Lieber kurz und ehrlich als lang und erfunden.\n";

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
     * Debug-Log fuer Admin-Dashboard (spaeter nutzbar).
     */
    public function logDecision(int $webappId, string $question, array $context, array $decision): void
    {
        $log = sprintf(
            "[RagEnforcer] wid=%d intent=decision=%s conf=%.2f chunks=%d allow=%s reason=%s",
            $webappId,
            $decision['reason'] ?? '',
            $context['confidence'] ?? 0,
            $context['chunk_count'] ?? 0,
            !empty($decision['allow']) ? 'yes' : 'no',
            $decision['reason'] ?? ''
        );
        error_log($log);
    }
}
