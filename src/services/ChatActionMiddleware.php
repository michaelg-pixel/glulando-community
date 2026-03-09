<?php
/**
 * glulando.de — Chat Action Middleware v1.0
 * Klinkt sich in ChatController ein:
 * 1. Erweitert System-Prompt um Action-Fähigkeiten
 * 2. Prüft AI-Response auf Action-Tags
 * 3. Führt Actions aus und ergänzt Response
 * 
 * Wird als Post-Processor im ChatController aufgerufen
 */

namespace Glulando\Services;

class ChatActionMiddleware
{
    /**
     * Erweitert den System-Prompt um Action-Fähigkeiten
     */
    public static function enrichSystemPrompt(string $systemPrompt): string
    {
        $actionBlock = IntentService::getCapabilitiesPrompt();
        return $systemPrompt . "\n\n---\n\n" . $actionBlock;
    }

    /**
     * Verarbeitet die AI-Response:
     * - Prüft auf Action-Tags
     * - Führt Actions aus
     * - Gibt erweiterte Response zurück
     * 
     * @return array ['text' => string, 'action_result' => array|null]
     */
    public static function processResponse(string $aiResponse, int $webappId, int $userId): array
    {
        $executor = new ActionExecutorService($webappId, $userId);
        $actionResult = $executor->processResponse($aiResponse);

        // Action-Tags aus dem sichtbaren Text entfernen
        $cleanText = ActionExecutorService::stripActionTags($aiResponse);

        // Auch MemberVslHandler Tags entfernen (bereits im ChatController)
        // und TOOL_GENERATE Tags (bereits im ChatController via member-tool-chat.js)

        if ($actionResult) {
            // Erfolgs-Meldung an den Text anhängen
            $card = $actionResult['card'] ?? null;
            if ($card && $actionResult['type'] !== 'error') {
                $cleanText .= "\n\n---\n✅ **" . ($card['title'] ?? 'Aktion ausgeführt') . "**";
                if (!empty($card['url'])) {
                    $cleanText .= "\n🔗 " . $card['url'];
                }
                $credits = $actionResult['credits'] ?? 0;
                if ($credits > 0) {
                    $cleanText .= "\n💎 {$credits} Credits verbraucht";
                }
            } elseif ($actionResult['type'] === 'error') {
                $cleanText .= "\n\n⚠️ " . ($actionResult['message'] ?? 'Aktion fehlgeschlagen');
            }
        }

        return [
            'text'          => $cleanText,
            'action_result' => $actionResult,
        ];
    }

    /**
     * Erkennt Intent VOR dem AI-Call (für schnelle Responses)
     * Optional: Kann genutzt werden um den Prompt zu modifizieren
     */
    public static function detectPreIntent(string $userMessage): ?array
    {
        return IntentService::detect($userMessage);
    }
}
