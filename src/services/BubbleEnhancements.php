<?php
/**
 * glulando.de — Bubble Enhancements v1.1
 * v1.1: + Intent-Router (erkennt Navigation, Quiz, Zusammenfassung etc.)
 * v1.0: Buddy-Match Check + pending buddies
 *
 * Aufgerufen in BubbleChatController::buildPrompt().
 */

namespace Glulando\Services;

class BubbleEnhancements
{
    /**
     * Intent erkennen und Prompt-Hint liefern.
     */
    public static function detectIntent(string $message): string
    {
        try {
            $result = BubbleIntentRouter::detect($message);
            return $result['hint'] ?? '';
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * Prueft ob ein Buddy-Match vorgeschlagen werden kann.
     */
    public static function checkBuddyMatch(int $wid, int $userId, string $message): string
    {
        if (mb_strpos($message, '?') === false) return '';

        try {
            $svc = new BuddyMatchService();
            $match = $svc->findMatch($wid, $userId, $message);
            if ($match) return $svc->getMatchPromptBlock($match);
        } catch (\Exception $e) {}

        return '';
    }

    /**
     * Pending Buddy-Suggestions als Kontext.
     */
    public static function getPendingBuddies(int $wid, int $userId): string
    {
        try {
            $svc = new BuddyMatchService();
            $pending = $svc->getPendingSuggestions($wid, $userId);
            if (empty($pending)) return '';

            $lines = ["OFFENE BUDDY-VORSCHLAEGE:"];
            foreach ($pending as $p) {
                $name = $p->buddy_first_name ?: $p->buddy_name;
                $lines[] = "- {$name} (Thema: " . mb_substr($p->match_reason, 0, 80) . ")";
            }
            $lines[] = "Erwaehne diese NUR wenn der User nach Community/Austausch/Hilfe fragt.";
            return implode("\n", $lines);
        } catch (\Exception $e) {
            return '';
        }
    }
}
