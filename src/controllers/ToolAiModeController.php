<?php
/**
 * glulando.de — Tool AI Mode Controller v1.0
 *
 * Schaltet ein bestehendes Tool zwischen 'static' und 'ki_powered' um.
 * Grund: Der Generator (ToolGeneratorController::buildToolSystemPrompt) baut
 * den Live-KI-Fetch-Block NUR bei tool_type='ki_powered' ein. Bisher war der
 * Typ nur beim Erstellen (hart 'static') setzbar — "Regenerieren" konnte ein
 * Bestands-Tool daher nie zu einem KI-Tool machen.
 *
 * PUT /api/v1/admin/tools/generated/{id}/ai-mode
 *   Body: { "tool_type": "ki_powered"|"static",
 *           "daily_ai_limit": 5,        // 0/leer => NULL (unbegrenzt)
 *           "points_price": 10 }        // 0/leer => NULL
 *
 * Kostenschutz: ToolAiController laesst Live-KI nur bei Tools zu, die
 * kostenpflichtig (is_paid) ODER per Punkte einloesbar (points_price>0) sind.
 * Deshalb wird hier validiert: ki_powered ohne is_paid verlangt points_price.
 *
 * Nach dem Umschalten muss das Tool EINMAL regeneriert werden, damit die KI
 * den fetch-Block in die HTML schreibt (macht admin-tools-ki-patch.js direkt).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ToolAiModeController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** PUT /api/v1/admin/tools/generated/{id}/ai-mode */
    public function setMode(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }

        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $id    = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $tool = $this->db->queryOne(
            "SELECT id, webapp_id, is_paid, points_price, daily_ai_limit, tool_type
             FROM generated_tools WHERE id = ?",
            [$id]
        );
        if (!$tool || ($webappId && (int)$tool->webapp_id !== $webappId)) {
            Response::error('Tool nicht gefunden.', 404); return;
        }

        $type = (string)($input['tool_type'] ?? '');
        if (!in_array($type, ['static', 'ki_powered'], true)) {
            Response::error('Ungueltiger Tool-Typ.', 422); return;
        }

        // Punkte-Preis: nur uebernehmen, wenn mitgeschickt. Sonst Bestand halten.
        $pointsPrice = $tool->points_price !== null ? (int)$tool->points_price : null;
        if (array_key_exists('points_price', $input)) {
            $pp = (int)$input['points_price'];
            $pointsPrice = $pp > 0 ? $pp : null;
        }

        // Tages-Limit: 0/leer => NULL (unbegrenzt).
        $dailyLimit = $tool->daily_ai_limit !== null ? (int)$tool->daily_ai_limit : null;
        if (array_key_exists('daily_ai_limit', $input)) {
            $dl = (int)$input['daily_ai_limit'];
            $dailyLimit = $dl > 0 ? $dl : null;
        }

        // Kostenschutz: Live-KI braucht ein Zugangs-Gate (DS24 ODER Punkte),
        // sonst wuerde ToolAiController zur Laufzeit 403 liefern.
        if ($type === 'ki_powered' && (int)$tool->is_paid !== 1 && !$pointsPrice) {
            Response::error(
                'Live-KI braucht ein Zugangs-Gate: setze einen Punkte-Preis (z.B. 10) oder mache das Tool kostenpflichtig.',
                422
            );
            return;
        }

        $this->db->execute(
            "UPDATE generated_tools SET tool_type = ?, points_price = ?, daily_ai_limit = ? WHERE id = ?",
            [$type, $pointsPrice, $dailyLimit, $id]
        );

        Response::success([
            'tool_type'      => $type,
            'points_price'   => $pointsPrice,
            'daily_ai_limit' => $dailyLimit,
            'needs_regen'    => $type === 'ki_powered',
        ], $type === 'ki_powered'
            ? 'Live-KI aktiviert. Tool wird jetzt neu generiert.'
            : 'Tool ist wieder ein statisches Tool.');
    }
}
