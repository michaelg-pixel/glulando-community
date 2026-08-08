<?php
/**
 * HealthConsentMiddleware v1.1 (08.08.2026)
 * Serverseitiger Gate fuer Endpoints, die Gesundheitsdaten (Art. 9 DSGVO)
 * verarbeiten. Ohne protokollierte, ausdrueckliche Einwilligung wird die
 * Anfrage mit 403 abgewiesen — der Frontend-Dialog allein ist keine
 * Zugriffskontrolle.
 *
 * v1.1: MONEY-MODE. Laeuft das Tagebuch der Community im Modus "money"
 *       (Widget-Config community_widgets.config des diary_checkin-Widgets,
 *       DiaryController v2.1), werden dort keine Gesundheitsdaten erfasst,
 *       sondern Einnahmen, Fokus-Minuten und Umsetzungs-Aktionen. Der
 *       Art.9-Gate entfaellt dann fuer 'health_diary' — sonst muessten
 *       Mitglieder einer Online-Business-Community eine sachlich falsche
 *       Gesundheitsdaten-Einwilligung erteilen, um ueberhaupt speichern zu
 *       koennen. Fail-safe: bei jedem Zweifel bleibt der Gate aktiv.
 *       Andere Consent-Typen sind nicht betroffen.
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

        // v1.1: Money-Mode -> keine Gesundheitsdaten -> kein Art.9-Gate.
        if ($this->type === 'health_diary' && $this->diaryModeIsMoney($uid)) return true;

        if ($this->hasConsent($uid)) return true;

        // 403 + maschinenlesbarer Code, damit das Frontend gezielt das
        // Einwilligungs-Sheet oeffnen kann statt einen generischen Fehler zu zeigen.
        Response::error('CONSENT_REQUIRED:' . $this->type, 403);
        return false;
    }

    /**
     * v1.1: Prueft, ob das Tagebuch dieser Community im Money-Mode laeuft.
     * Fail-safe false -> im Zweifel bleibt der Gate aktiv.
     */
    private function diaryModeIsMoney(int $uid): bool
    {
        try {
            $db = Database::getInstance();
            $wid = (int)($GLOBALS['webapp_id'] ?? 0);
            if ($wid <= 0) {
                $w = $db->queryOne(
                    "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
                     WHERE u.id = ? AND w.status = 'active' LIMIT 1",
                    [$uid]
                );
                $wid = $w ? (int)$w->id : 0;
            }
            if ($wid <= 0) return false;

            $row = $db->queryOne(
                "SELECT JSON_UNQUOTE(JSON_EXTRACT(config, '$.mode')) AS mode
                 FROM community_widgets
                 WHERE webapp_id = ? AND widget_type = 'diary_checkin' LIMIT 1",
                [$wid]
            );
            return $row && $row->mode === 'money';
        } catch (\Throwable $e) {
            error_log('[HealthConsent] mode check: ' . $e->getMessage());
            return false;
        }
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
