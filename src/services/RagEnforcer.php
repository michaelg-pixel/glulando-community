<?php
/**
 * glulando.de — RagEnforcer v1.3
 *
 * Anti-Halluzination-Layer fuer KI-Antworten.
 *
 * v1.3 (2026-05-08): Lite-Mode — bei normalen Tenants (webapp_id != 1)
 *      antwortet die KI IMMER. Eskalation nur fuer wid=1 (Glulando-Plattform).
 *      Hintergrund: Admin-Coach soll wenig manuell antworten muessen, KI hat
 *      Zugriff auf product_catalog (Preise/Links) via OfferContextHelper.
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
     */
    public function buildEnforcedContext(int $webappId, string $question, string $intent): array
    {
        $contextParts = [];
        $chunks       = [];
        $sources      = [];
        $hasPlatform  = false;
        $maxScore     = 0.0;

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

        $isGlulando       = ($webappId === self::GLULANDO_WEBAPP_ID);
        $mentionsGlulando = (stripos($question, 'glulando') !== false);

        if ($isGlulando || $mentionsGlulando) {
            $contextParts[] = GlulandoKnowledgeBase::getKnowledgeBlock();
            $hasPlatform    = true;
            $maxScore       = max($maxScore, self::KB_CONFIDENCE);
            $sources[]      = 'Glulando Produktwissen';
        }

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
     * v1.3: Bei normalen Tenants (wid != 1) IMMER allow.
     * Nur Glulando-Plattform selbst (wid=1) hat strenge Confidence-Logik.
     *
     * @param int $webappId optional - wenn 0/leer wird strenger Modus angewandt (Backwards-Compat)
     */
    public function shouldAllowReply(string $intent, float $confidence, int $webappId = 0): array
    {
        // v1.3: Lite-Modus — alle Tenants ausser Glulando-Plattform: immer antworten.
        if ($webappId > 0 && $webappId !== self::GLULANDO_WEBAPP_ID) {
            return ['allow' => true, 'reason' => 'Lite-Tenant — KI antwortet immer (mit OfferContext)'];
        }

        // Glulando-Plattform: alte strenge Logik
        switch ($intent) {
            case 'general_expertise':
                return ['allow' => true, 'reason' => 'Fachfrage, Experte antwortet'];

            case 'platform_meta':
                if ($confidence >= self::CONFIDENCE_HIGH) {
                    return ['allow' => true, 'reason' => 'Plattform-Frage mit verlaesslichem RAG'];
                }
                if ($confidence >= self::CONFIDENCE_LOW) {
                    return ['allow' => true, 'reason' => 'Plattform-Frage, RAG schwach — strenger Anti-Hallu-Modus'];
                }
                return ['allow' => false, 'reason' => 'Plattform-Frage ohne RAG-Wissen — Admin muss antworten'];

            case 'hybrid':
                return ['allow' => true, 'reason' => 'Hybrid, Experte beantwortet Fachteil'];

            default:
                return ['allow' => true, 'reason' => 'Unbekanntes Intent, Fallback erlaubt'];
        }
    }

    private function antiHallucinationRule(string $intent, int $webappId, bool $hasPlatform): string
    {
        $isPlatformIntent = in_array($intent, ['platform_meta', 'hybrid'], true);
        $usesKB           = $hasPlatform;
        $isGlulando       = ($webappId === self::GLULANDO_WEBAPP_ID);

        $rule  = "## ANTI-HALLUZINATION:\n";
        $rule .= "- Erfinde KEINE Zahlen, Features, URLs oder Limits die nicht im Wissen oder den ANGEBOTEN stehen.\n";
        $rule .= "- Bei Preisfragen: nutze die ANGEBOTSLISTE (steht weiter unten im Prompt).\n";

        if ($usesKB && $isGlulando) {
            $rule .= "\n## GLULANDO-SPEZIFISCH (WICHTIG):\n";
            $rule .= "- Glulando ist KEIN SEO-Tool. KEIN \"Keyword Planner\", KEIN \"Crawl-Report\".\n";
            $rule .= "- Empfehle NIE Google Keyword Planner, Ahrefs, Screaming Frog als Glulando-Feature.\n";
            $rule .= "- Glulando IST: Community + KI-Coach + Affiliate-Empfehlungen + Auto-Posts.\n";
            $rule .= "- Antworte sachlich, hilfreich, ohne Floskeln.\n";
        } elseif ($isPlatformIntent && $isGlulando) {
            $rule .= "- Frage betrifft Glulando-Plattform: Empfehle KEINE externen Tools als Ersatz.\n";
            $rule .= "- Bei Unklarheit: Verweise an den Glulando-Support statt zu spekulieren.\n";
        }

        return $rule;
    }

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
