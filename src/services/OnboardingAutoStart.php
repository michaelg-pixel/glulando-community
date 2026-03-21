<?php
/**
 * glulando.de — Onboarding Auto-Start Hook v1.0
 * Startet die 7-Tage-Sequenz automatisch bei neuen Members.
 * Wird als Middleware-Hook bei /bubble/config aufgerufen (erster Bubble-Load).
 *
 * Alternativ: Kann auch direkt in AuthController::register() eingefuegt werden:
 *   (new OnboardingSequenceService())->startSequence($webappId, $userId);
 */

namespace Glulando\Services;

class OnboardingAutoStart
{
    /**
     * Pruefen ob Onboarding gestartet werden soll.
     * Aufgerufen beim ersten Bubble-Load eines neuen Members.
     */
    public static function checkAndStart(int $wid, int $userId): void
    {
        $db = \Glulando\Core\Database::getInstance();

        // Nur fuer Members die in den letzten 24h registriert wurden
        $user = $db->queryOne(
            "SELECT created_at FROM users WHERE id = ? AND role IN ('free','member') AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)",
            [$userId]
        );
        if (!$user) return;

        // Pruefen ob schon gestartet
        $existing = $db->queryOne(
            "SELECT id FROM agent_onboarding WHERE webapp_id = ? AND user_id = ? LIMIT 1",
            [$wid, $userId]
        );
        if ($existing) return;

        // Sequenz starten
        try {
            $svc = new OnboardingSequenceService();
            $svc->startSequence($wid, $userId);
        } catch (\Exception $e) {
            error_log("OnboardingAutoStart Error: " . $e->getMessage());
        }
    }
}
