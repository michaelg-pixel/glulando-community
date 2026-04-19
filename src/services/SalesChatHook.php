<?php
/**
 * glulando.de — Sales Chat Hook v1.0
 *
 * Klinkt sich in den Chat-Flow ein:
 *
 *  A) routeAgent() — VOR dem LLM-Call:
 *     Analysiert die Member-Nachricht mit SalesIntentDetector.
 *     Bei erkanntem Kaufsignal und aktivem sales_agent Feature
 *     wird der Agent-Typ auf 'sales' umgeschaltet.
 *
 *  B) processResponse() — NACH dem LLM-Call:
 *     Findet {TOOL:sales_xxx}{...}{/TOOL} Markierungen im Text.
 *     Fuehrt diese via SalesToolExecutor aus.
 *     Sammelt UI-Cards (Pitch-Card, Checkout-CTA, Booking-Link).
 *     Entfernt die Tool-Tags aus dem sichtbaren Text.
 *
 * Tool-Call-Format fuer den Agent (im System-Prompt dokumentiert):
 *   {TOOL:sales_present_offer}{"product_id":42,"angle":"pain"}{/TOOL}
 *
 * Integration: ChatController ruft VOR dem LLM-Call routeAgent(),
 * NACH dem LLM-Call processResponse().
 */

namespace Glulando\Services;

class SalesChatHook
{
    /**
     * Entscheidet ob die Nachricht zum sales-Agent geroutet werden soll.
     * Wird VOR dem LLM-Call aufgerufen.
     */
    public static function routeAgent(string $message, int $webappId, int $userId,
                                      string $currentAgent = 'coach'): array
    {
        // Wenn Admin/Author schon explizit sales will: nicht aendern
        if ($currentAgent === 'sales') {
            return ['agent_type' => 'sales', 'reason' => 'explicit', 'signal' => null];
        }

        $detector = new SalesIntentDetector();
        $detection = $detector->detect($message, $webappId, $userId);

        if ($detection['should_route_to_sales']) {
            // Signal loggen (best-effort, kein course_id)
            $detector->logSignal($webappId, $userId, $detection['signal'],
                                 $detection['confidence'], $detection['matched_keyword']);
            return [
                'agent_type'      => 'sales',
                'reason'          => 'sales_signal_detected',
                'signal'          => $detection['signal'],
                'confidence'      => $detection['confidence'],
                'matched_keyword' => $detection['matched_keyword'],
            ];
        }

        return [
            'agent_type' => $currentAgent,
            'reason'     => $detection['reason'],
            'signal'     => null,
        ];
    }

    /**
     * Verarbeitet LLM-Response:
     *  - Extrahiert {TOOL:sales_xxx}{...}{/TOOL} Bloecke
     *  - Fuehrt jeden via SalesToolExecutor aus
     *  - Returnt cleanText + cards[]
     *
     * @return array {text: string, cards: array[], tool_results: array[]}
     */
    public static function processResponse(string $response, int $webappId, int $userId): array
    {
        $pattern = '/\{TOOL:(sales_[a-z_]+)\}(\{[^}]*\}|\{[\s\S]*?\})\{\/TOOL\}/';

        if (!preg_match_all($pattern, $response, $matches, PREG_SET_ORDER)) {
            return ['text' => $response, 'cards' => [], 'tool_results' => []];
        }

        $executor = new SalesToolExecutor();
        $cards = [];
        $toolResults = [];
        $cleanText = $response;

        foreach ($matches as $match) {
            $fullTag  = $match[0];
            $toolName = $match[1];
            $rawJson  = $match[2];

            $args = json_decode($rawJson, true);
            if (!is_array($args)) {
                error_log("[SalesChatHook] Invalid JSON in tool call {$toolName}: {$rawJson}");
                $cleanText = str_replace($fullTag, '', $cleanText);
                continue;
            }

            try {
                $result = $executor->execute($toolName, $args, $webappId, $userId);
                $toolResults[] = $result;
                if (!empty($result['ui_card'])) {
                    $cards[] = $result['ui_card'];
                }
            } catch (\Throwable $e) {
                error_log("[SalesChatHook] Tool {$toolName} failed: " . $e->getMessage());
            }

            // Tag aus Text entfernen
            $cleanText = str_replace($fullTag, '', $cleanText);
        }

        // Doppelte Whitespaces / Leerzeilen bereinigen
        $cleanText = preg_replace('/\n{3,}/', "\n\n", trim($cleanText));

        return [
            'text'         => $cleanText,
            'cards'        => $cards,
            'tool_results' => $toolResults,
        ];
    }

    /**
     * Dokumentation des Tool-Call-Formats fuer den System-Prompt.
     * Wird vom AgentSystemPromptBuilder eingefuegt fuer sales-Agent.
     */
    public static function getProtocolPromptBlock(): string
    {
        return "\n\n## Tool-Call Protokoll\n"
             . "Wenn du ein sales_* Tool nutzen willst, schreibe es EXAKT in diesem Format:\n"
             . "`{TOOL:tool_name}{\"arg\":\"wert\"}{/TOOL}`\n\n"
             . "Beispiele:\n"
             . "- Produkt pitchen: `{TOOL:sales_present_offer}{\"product_id\":42,\"user_id\":7,\"angle\":\"pain\"}{/TOOL}`\n"
             . "- Checkout: `{TOOL:sales_create_checkout}{\"product_id\":42,\"user_id\":7}{/TOOL}`\n"
             . "- Einwand: `{TOOL:sales_handle_objection}{\"objection_type\":\"price\",\"member_text\":\"zu teuer\",\"product_id\":42}{/TOOL}`\n\n"
             . "WICHTIG:\n"
             . "- Tool-Tags stehen AM ENDE deiner Nachricht, separat.\n"
             . "- Der Text vor dem Tool ist deine Antwort an den Member (warm, menschlich).\n"
             . "- Das System fuehrt das Tool aus und rendert automatisch die passende Card.\n"
             . "- Rufe nach jedem wichtigen Step auch sales_track_funnel auf (intern).\n";
    }
}
