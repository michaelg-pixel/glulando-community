<?php
/**
 * glulando.de — Smart Model Router v1.0
 * Routet Bubble-Nachrichten an das guenstigste passende KI-Modell.
 * Einfache Fragen -> Haiku (billig). Komplexe -> Sonnet (teuer).
 * Spart ~70% API-Kosten bei typischen Chat-Mustern.
 */

namespace Glulando\Services;

class SmartModelRouter
{
    /**
     * Model-Tiers mit Kosten pro 1K Tokens (Durchschnitt in/out).
     */
    private const TIERS = [
        'fast' => [
            'model'    => 'claude-haiku-4-5-20251001',
            'cost_1k'  => 0.0004,
            'max_ctx'  => 4000,
            'label'    => 'Haiku (schnell)',
        ],
        'standard' => [
            'model'    => 'claude-sonnet-4-20250514',
            'cost_1k'  => 0.006,
            'max_ctx'  => 8000,
            'label'    => 'Sonnet (standard)',
        ],
        'premium' => [
            'model'    => 'claude-sonnet-4-20250514',
            'cost_1k'  => 0.006,
            'max_ctx'  => 16000,
            'label'    => 'Sonnet (premium)',
        ],
    ];

    /**
     * Fast-Tier Patterns — Nachrichten die kein Premium-Modell brauchen.
     */
    private const FAST_PATTERNS = [
        // Begruessung
        '/^(hallo|hi|hey|moin|guten\s*(morgen|tag|abend)|servus|na)\b/iu',
        // Einfache Fakten-Fragen
        '/^(wie\s*spaet|welcher\s*tag|was\s*ist\s*das?\s*datum|wieviel\s*uhr)/iu',
        // Bestaetigungen
        '/^(ja|nein|ok|danke|alles\s*klar|verstanden|passt|super|cool|top|nice)\s*[.!]?$/iu',
        // Navigation
        '/^(oeffne|zeig|geh\s*zu|wo\s*ist|wo\s*finde|bring\s*mich|navigiere)/iu',
        // Kurze Messages (<20 Zeichen)
        '/^.{1,20}$/u',
    ];

    /**
     * Premium-Tier Patterns — brauchen starkes Modell.
     */
    private const PREMIUM_PATTERNS = [
        // Analyse-Auftraege
        '/\b(analysiere|analyse|optimiere|vergleiche|bewerte|evaluiere)\b/iu',
        // Content-Generierung
        '/\b(schreib|erstelle|generiere|formuliere|entwirf).{10,}/iu',
        // Komplexe Fragen (mit Konditional)
        '/\b(warum|wieso|weshalb|inwiefern|was\s*wuerde|was\s*passiert\s*wenn)\b/iu',
        // Strategie
        '/\b(strategie|plan|roadmap|konzept|empfehlung|vorschlag)\b/iu',
        // Funnel/Business
        '/\b(funnel|conversion|umsatz|revenue|pricing|marge)\b/iu',
        // Langer Input (>300 Zeichen)
        '/^.{300,}/us',
    ];

    /**
     * Tier bestimmen fuer eine Nachricht.
     * @return array{tier: string, model: string, reason: string}
     */
    public static function route(string $message, string $userRole = 'member', array $options = []): array
    {
        $msg = trim($message);
        $len = mb_strlen($msg);

        // Admin bekommt immer mindestens Standard
        $minTier = ($userRole === 'admin' || $userRole === 'superadmin') ? 'standard' : 'fast';

        // 1. Fast-Check: Einfache Messages
        if ($minTier === 'fast') {
            foreach (self::FAST_PATTERNS as $pattern) {
                if (preg_match($pattern, $msg)) {
                    return self::buildResult('fast', 'pattern_match');
                }
            }
        }

        // 2. Premium-Check: Komplexe Messages
        foreach (self::PREMIUM_PATTERNS as $pattern) {
            if (preg_match($pattern, $msg)) {
                return self::buildResult('premium', 'complexity_match');
            }
        }

        // 3. Laengenbasiert
        if ($len < 50) {
            return self::buildResult(max($minTier, 'fast'), 'short_message');
        }

        if ($len > 200) {
            return self::buildResult('standard', 'long_message');
        }

        // 4. RAG-Context vorhanden? -> Standard (braucht besseres Reasoning)
        if (!empty($options['has_rag']) && $options['has_rag']) {
            return self::buildResult('standard', 'rag_context');
        }

        // 5. Default
        return self::buildResult($minTier === 'fast' ? 'standard' : $minTier, 'default');
    }

    /**
     * Model-String fuer einen Tier zurueckgeben.
     */
    public static function getModel(string $tier): string
    {
        return self::TIERS[$tier]['model'] ?? self::TIERS['standard']['model'];
    }

    /**
     * Kosten-Schaetzung fuer einen Tier (pro 1K Tokens).
     */
    public static function getCostEstimate(string $tier): float
    {
        return self::TIERS[$tier]['cost_1k'] ?? 0.006;
    }

    /**
     * Max Kontext-Laenge fuer einen Tier.
     */
    public static function getMaxContext(string $tier): int
    {
        return self::TIERS[$tier]['max_ctx'] ?? 8000;
    }

    /**
     * Geschaetzte Ersparnis berechnen.
     */
    public static function estimateSaving(string $tier, int $tokens): float
    {
        $premiumCost = ($tokens / 1000) * self::TIERS['premium']['cost_1k'];
        $actualCost = ($tokens / 1000) * (self::TIERS[$tier]['cost_1k'] ?? self::TIERS['standard']['cost_1k']);
        return max(0, $premiumCost - $actualCost);
    }

    private static function buildResult(string $tier, string $reason): array
    {
        return [
            'tier'   => $tier,
            'model'  => self::getModel($tier),
            'reason' => $reason,
            'label'  => self::TIERS[$tier]['label'] ?? $tier,
        ];
    }

    /**
     * Fuer Übersteuerung: Admin kann fuer seine WebApp ein Min-Tier setzen.
     */
    private static function max(string $a, string $b): string
    {
        $order = ['fast' => 0, 'standard' => 1, 'premium' => 2];
        return ($order[$a] ?? 1) >= ($order[$b] ?? 1) ? $a : $b;
    }
}
