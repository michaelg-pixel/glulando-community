<?php
/**
 * glulando.de — Bubble Enhancements v1.0
 * Zusaetzliche Logik die VOR dem AI-Call im BubbleChatController laeuft.
 * - Buddy-Match Check (spart Credits wenn Match gefunden)
 * - Feed-Reaction Kontext
 *
 * Aufgerufen in buildBubblePrompt() als zusaetzlicher Prompt-Block.
 */

namespace Glulando\Services;

class BubbleEnhancements
{
    /**
     * Prueft ob ein Buddy-Match vorgeschlagen werden kann.
     * Returnt Prompt-Block oder leer.
     */
    public static function checkBuddyMatch(int $wid, int $userId, string $message): string
    {
        // Nur bei Fragen (enthaelt ?)
        if (mb_strpos($message, '?') === false) return '';

        try {
            $svc = new BuddyMatchService();
            $match = $svc->findMatch($wid, $userId, $message);
            if ($match) {
                return $svc->getMatchPromptBlock($match);
            }
        } catch (\Exception $e) {
            error_log("BubbleEnhancements BuddyMatch Error: " . $e->getMessage());
        }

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
