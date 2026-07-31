<?php
/**
 * HealthConsentController v1.0 (31.07.2026)
 * Einwilligung fuer das Erfolgs-Tagebuch (Gesundheitsdaten, Art. 9 DSGVO).
 *
 * Das Tagebuch erfasst Gewicht, Hunger, Schlaf, Stimmung und Fortschrittsfotos.
 * Daraus laesst sich der Gesundheitszustand ableiten -> besondere Kategorie
 * nach Art. 9 Abs. 1 DSGVO. Eine allgemeine AGB-/Datenschutz-Zustimmung reicht
 * dafuer nicht; noetig ist eine ausdrueckliche, auf diese Kategorie bezogene
 * Einwilligung (Art. 9 Abs. 2 lit. a).
 *
 * Das Ernaehrungs-Journal hat eine eigene Einwilligung ('health_nutrition',
 * NutritionController) — sie bleibt getrennt, damit man das Tagebuch nutzen
 * kann, ohne Mahlzeiten zu erfassen.
 *
 * Endpoints (Auth, NICHT durch HealthConsentMiddleware geschuetzt):
 *   GET  /health-consent/status   Stand beider Einwilligungen
 *   POST /health-consent          {accept:bool} — erteilen/widerrufen
 *
 * Widerruf loescht die Tagebuchdaten NICHT automatisch: anders als beim
 * Ernaehrungs-Journal haengen daran Streak, Punkte und geteilte Beitraege.
 * Der Nutzer wird im Frontend auf die separate Loeschfunktion hingewiesen.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class HealthConsentController
{
    private const VERSION = '1.0';
    private const TYPE    = 'health_diary';

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function status(array $params): void
    {
        $uid = $this->uid();
        Response::success([
            'diary'     => $this->latest($uid, self::TYPE),
            'nutrition' => $this->latest($uid, 'health_nutrition'),
            'version'   => self::VERSION,
        ]);
    }

    public function save(array $params): void
    {
        $uid = $this->uid();
        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $accept = !empty($d['accept']);

        $tenantId = null;
        try {
            $wid = (int)($GLOBALS['webapp_id'] ?? 0);
            if ($wid > 0) {
                $w = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$wid]);
                if ($w && !empty($w->tenant_id)) $tenantId = (int)$w->tenant_id;
            }
        } catch (\Throwable $e) { /* optional */ }

        $this->db->execute(
            "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $uid,
                $tenantId,
                self::TYPE,
                self::VERSION,
                $accept ? 'accepted' : 'revoked',
                mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
                mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500) ?: null,
            ]
        );

        Response::success(
            ['consent' => $accept],
            $accept
                ? 'Einwilligung gespeichert.'
                : 'Einwilligung widerrufen. Neue Einträge sind nicht mehr möglich; bereits gespeicherte Einträge kannst du im Profil löschen.'
        );
    }

    private function latest(int $uid, string $type): bool
    {
        try {
            $r = $this->db->queryOne(
                "SELECT action FROM consent_log
                 WHERE user_id = ? AND consent_type = ?
                 ORDER BY created_at DESC, id DESC LIMIT 1",
                [$uid, $type]
            );
            return $r && $r->action === 'accepted';
        } catch (\Throwable $e) { return false; }
    }

    private function uid(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $uid = (int)($user->sub ?? $user->id ?? 0);
        if ($uid <= 0) { Response::error('Nicht autorisiert', 401); exit; }
        return $uid;
    }
}
