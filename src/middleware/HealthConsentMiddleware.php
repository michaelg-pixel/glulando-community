<?php
/**
 * HealthConsentMiddleware v1.0 (31.07.2026)
 * Serverseitiger Gate fuer Endpoints, die Gesundheitsdaten (Art. 9 DSGVO)
 * verarbeiten. Ohne protokollierte, ausdrueckliche Einwilligung wird die
 * Anfrage mit 403 abgewiesen — der Frontend-Dialog allein ist keine
 * Zugriffskontrolle.
 *
 * Warum als Middleware: der Gate laesst sich so pro Route in routes-diary.php
 * setzen, ohne den 1000-Zeilen-DiaryController anfassen zu muessen.
 *
 * Laeuft NACH AuthMiddleware (die $GLOBALS['auth_user'] setzt).
 * Fail-closed bei fehlendem User, fail-open bei DB-Fehler (sonst waere das
 * Tagebuch bei einem DB-Problem komplett unbenutzbar — der Zugriff auf eigene
 * Daten ist das kleinere Risiko als ein Totalausfall).
 */

namespace Glulando\Middleware;

use Glulando\Core\Database;
use Glulando\Core\Response;

class HealthConsentMiddleware
{
    private string $type;

    public function __construct(string $type = 'health_diary')
    {
        $this->type = $type;
    }

    public function handle(array &$params): bool
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) {
            Response::error('Nicht autorisiert', 401);
            return false;
        }
        $uid = (int)($user->sub ?? $user->id ?? 0);
        if ($uid <= 0) {
            Response::error('Nicht autorisiert', 401);
            return false;
        }

        if ($this->hasConsent($uid)) return true;

        // 403 + maschinenlesbarer Code, damit das Frontend gezielt das
        // Einwilligungs-Sheet oeffnen kann statt einen generischen Fehler zu zeigen.
        Response::error('CONSENT_REQUIRED:' . $this->type, 403);
        return false;
    }

    private function hasConsent(int $uid): bool
    {
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT action FROM consent_log
                 WHERE user_id = ? AND consent_type = ?
                 ORDER BY created_at DESC, id DESC LIMIT 1",
                [$uid, $this->type]
            );
            return $r && $r->action === 'accepted';
        } catch (\Throwable $e) {
            error_log('[HealthConsent] ' . $e->getMessage());
            return true; // fail-open, siehe Klassen-Doc
        }
    }
}
