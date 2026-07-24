<?php
/**
 * glulando.de — Name Highlight Controller v1.0
 *
 * Das Namens-Highlight (3.000 P) faerbt den Namen eines Members fuer 90 Tage
 * in Feed, Chat und Mitgliederliste ein.
 *
 * Anders als der Avatar-Rahmen (nur beim eigenen Nutzer sichtbar) muss das
 * Highlight bei ALLEN Betrachtern gerendert werden — sonst waere die
 * Belohnung wertlos. Deshalb dieser Batch-Endpoint: das Frontend sammelt
 * die sichtbaren user_ids und fragt sie in einem Rutsch ab.
 *
 * Bewusst KEIN Join auf jeden Feed-Query: der Feed ist heiss und soll nicht
 * fuer eine kosmetische Zusatzinfo teurer werden. Der Batch-Call ist
 * cachebar und faellt bei Fehler stillschweigend aus.
 *
 * Endpoints:
 *  GET /api/v1/name-highlights?ids=1,2,3
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class NameHighlightController
{
    private Database $db;

    /** Erlaubte Farben — muss mit RewardEffectService::HIGHLIGHT_COLORS uebereinstimmen */
    private const COLORS = ['gold', 'violet', 'cyan', 'emerald'];

    /** Schutz gegen zu grosse Abfragen */
    private const MAX_IDS = 100;

    public function __construct() { $this->db = Database::getInstance(); }

    public function batch(array $params): void
    {
        [$user, $webapp] = $this->auth();

        $idsRaw = $_GET['ids'] ?? '';
        $ids = array_filter(array_map('intval', explode(',', (string)$idsRaw)));
        if (empty($ids)) { Response::success(['highlights' => []]); return; }

        $ids = array_slice(array_values(array_unique($ids)), 0, self::MAX_IDS);
        $ph  = implode(',', array_fill(0, count($ids), '?'));

        $rows = $this->db->query(
            "SELECT user_id, perk_value, expires_at
             FROM user_perks
             WHERE webapp_id = ? AND perk_type = 'name_highlight'
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())
               AND user_id IN ({$ph})",
            array_merge([$webapp->id], $ids)
        );

        $out = [];
        foreach ($rows as $r) {
            $color = (string)($r->perk_value ?? 'gold');
            if (!in_array($color, self::COLORS, true)) $color = 'gold';
            // Nur der zuletzt gueltige Eintrag pro User (grantNameHighlight
            // beendet alte, aber Altdaten koennten mehrere liefern)
            $out[(string)(int)$r->user_id] = [
                'color'      => $color,
                'expires_at' => $r->expires_at,
            ];
        }

        Response::success(['highlights' => $out]);
    }

    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w
             JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }
}
