<?php
/**
 * HealthConsentController v1.1 (31.07.2026)
 * v1.1: + deleteDiaryData() — Loeschung der Tagebuchdaten (Art. 17 DSGVO),
 *       getrennt vom Widerruf. Ein Widerruf beendet nur die kuenftige
 *       Verarbeitung; ob die bereits erfassten Eintraege geloescht werden,
 *       entscheidet der Nutzer bewusst selbst (Streak, Punkte und geteilte
 *       Beitraege haengen daran).
 * v1.0: Einwilligung fuer das Erfolgs-Tagebuch (Gesundheitsdaten, Art. 9 DSGVO).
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
 * Endpoints (Auth, NICHT durch HealthConsentMiddleware geschuetzt — sonst
 * koennte man weder einwilligen noch widerrufen noch loeschen):
 *   GET  /health-consent/status         Stand beider Einwilligungen
 *   POST /health-consent                {accept:bool} — erteilen/widerrufen
 *   POST /health-consent/delete-diary   Tagebuchdaten loeschen (Art. 17)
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
        $wid = $this->wid();

        $counts = ['diary' => 0, 'nutrition' => 0];
        try {
            $r = $this->db->queryOne(
                "SELECT COUNT(*) AS total, SUM(meals IS NOT NULL) AS meals
                 FROM diary_entries WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
            $counts['diary']     = (int)($r->total ?? 0);
            $counts['nutrition'] = (int)($r->meals ?? 0);
        } catch (\Throwable $e) { /* optional */ }

        Response::success([
            'diary'      => $this->latest($uid, self::TYPE),
            'nutrition'  => $this->latest($uid, 'health_nutrition'),
            'version'    => self::VERSION,
            'entries'    => $counts,
            'granted_at' => $this->grantedAt($uid, self::TYPE),
        ]);
    }

    public function save(array $params): void
    {
        $uid = $this->uid();
        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $accept = !empty($d['accept']);

        $tenantId = null;
        try {
            $w = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$this->wid()]);
            if ($w && !empty($w->tenant_id)) $tenantId = (int)$w->tenant_id;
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
                : 'Einwilligung widerrufen. Neue Einträge sind nicht mehr möglich. Deine bisherigen Einträge bleiben erhalten, bis du sie löschst.'
        );
    }

    /**
     * Art. 17: loescht saemtliche Tagebuchdaten des Nutzers in dieser Community.
     * Bewusst NICHT geloescht werden bereits geteilte Community-Beitraege — das
     * sind eigenstaendige Posts des Nutzers, die er ueber den Feed selbst
     * entfernen kann. Darauf weist das Frontend hin.
     */
    public function deleteDiaryData(array $params): void
    {
        $uid = $this->uid();
        $wid = $this->wid();
        $deleted = 0;

        try {
            $deleted = (int)$this->db->execute(
                "DELETE FROM diary_entries WHERE user_id = ? AND webapp_id = ?", [$uid, $wid]
            );
        } catch (\Throwable $e) {
            error_log('[HealthConsent] delete entries: ' . $e->getMessage());
            Response::error('Löschen fehlgeschlagen.', 500);
            return;
        }

        // Nebentabellen — fail-silent, damit ein fehlendes Feature die
        // Hauptloeschung nicht zurueckdreht.
        foreach (['diary_goals', 'diary_week_summaries', 'diary_streak_freezes'] as $t) {
            try {
                $this->db->execute("DELETE FROM {$t} WHERE user_id = ? AND webapp_id = ?", [$uid, $wid]);
            } catch (\Throwable $e) { /* Tabelle fehlt o.ae. */ }
        }

        Response::success(['deleted' => $deleted], 'Alle Tagebuch-Einträge wurden gelöscht.');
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

    private function grantedAt(int $uid, string $type): ?string
    {
        try {
            $r = $this->db->queryOne(
                "SELECT created_at FROM consent_log
                 WHERE user_id = ? AND consent_type = ? AND action = 'accepted'
                 ORDER BY created_at DESC, id DESC LIMIT 1",
                [$uid, $type]
            );
            return $r ? (string)$r->created_at : null;
        } catch (\Throwable $e) { return null; }
    }

    private function uid(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $uid = (int)($user->sub ?? $user->id ?? 0);
        if ($uid <= 0) { Response::error('Nicht autorisiert', 401); exit; }
        return $uid;
    }

    private function wid(): int
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid > 0) return $wid;
        try {
            $w = $this->db->queryOne(
                "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
                 WHERE u.id = ? AND w.status = 'active' LIMIT 1",
                [$this->uid()]
            );
            if ($w) return (int)$w->id;
        } catch (\Throwable $e) { /* fallthrough */ }
        Response::error('Keine WebApp.', 404); exit;
    }
}
