<?php
/**
 * glulando.de — Bubble Enhancements v1.2 (FINAL)
 * v1.2: + Editor context hint fuer Content-Seiten
 * v1.1: + Intent-Router
 * v1.0: Buddy-Match + pending buddies
 */

namespace Glulando\Services;

class BubbleEnhancements
{
    /** Intent erkennen */
    public static function detectIntent(string $message): string
    {
        try { return BubbleIntentRouter::detect($message)['hint'] ?? ''; }
        catch (\Exception $e) { return ''; }
    }

    /** Editor-Kontext Hint (wenn User auf Content-Seiten ist) */
    public static function getEditorHint(string $pageType): string
    {
        try { return BubbleEditorBridge::getEditorContextHint($pageType); }
        catch (\Exception $e) { return ''; }
    }

    /** Buddy-Match Check */
    public static function checkBuddyMatch(int $wid, int $userId, string $message): string
    {
        if (mb_strpos($message, '?') === false) return '';
        try {
            $match = (new BuddyMatchService())->findMatch($wid, $userId, $message);
            return $match ? (new BuddyMatchService())->getMatchPromptBlock($match) : '';
        } catch (\Exception $e) { return ''; }
    }

    /** Pending Buddy-Suggestions */
    public static function getPendingBuddies(int $wid, int $userId): string
    {
        try {
            $pending = (new BuddyMatchService())->getPendingSuggestions($wid, $userId);
            if (empty($pending)) return '';
            $lines = ["OFFENE BUDDY-VORSCHLAEGE:"];
            foreach ($pending as $p) {
                $lines[] = "- " . ($p->buddy_first_name ?: $p->buddy_name) . " (" . mb_substr($p->match_reason, 0, 80) . ")";
            }
            $lines[] = "Erwaehne NUR wenn User nach Community/Austausch fragt.";
            return implode("\n", $lines);
        } catch (\Exception $e) { return ''; }
    }
}
