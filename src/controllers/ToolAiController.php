<?php
/**
 * glulando.de — Tool AI Controller v1.0
 * Live-KI-Endpoint fuer generierte Tools (ToolGeneratorController).
 *
 * POST /api/v1/tool/{id}/ai   (public, kein AuthMiddleware — Token-gated)
 *   Body: { "input": "Nutella", "context": "optional Kurzkontext" }
 *
 * ZUGANGSREGEL (strikt):
 *   - Tool muss existieren, status='active'
 *   - Tool muss tool_type='ki_powered' sein
 *   - Tool muss is_paid=1 sein
 *   - gueltiger ?k= Token (ToolSalesController::verifyToken) — via
 *     Query-Param ODER Header X-Tool-Key. Gleiches Tages-HMAC-Gate wie
 *     der Paywall-Viewer (renderPublic). Gratis/statische Tools -> 403.
 *
 * Modell: pro Tenant via AiService::resolveModel(webapp_id,'coaching');
 * Tool-eigenes ki_model (falls gesetzt) hat Vorrang.
 * Tracking: generated_tools.ki_interactions++ (fail-silent).
 *
 * Kein Backend-State im Tool-HTML noetig — das generierte Tool ruft diesen
 * Endpoint per fetch() auf und rendert die Text-Antwort.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class ToolAiController
{
    private Database $db;
    private AiService $ai;

    /** Konservativ: reicht fuer eine Analyse/Empfehlung, deckelt Kosten. */
    private const MAX_TOKENS = 900;
    private const MAX_INPUT_CHARS = 1200;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /** POST /api/v1/tool/{id}/ai */
    public function ask(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('Tool-ID fehlt.', 400); return; }

        $tool = $this->db->queryOne(
            "SELECT id, webapp_id, tool_type, is_paid, ki_model, prompt, title, category
             FROM generated_tools WHERE id = ? AND status = 'active'",
            [$id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        // Strikte Zugangsregel
        if (($tool->tool_type ?? '') !== 'ki_powered') {
            Response::error('Dieses Tool hat keine Live-KI.', 422); return;
        }
        if (empty($tool->is_paid)) {
            Response::error('Live-KI ist nur in Premium-Tools verfuegbar.', 403); return;
        }

        $token = (string)($_GET['k'] ?? ($_SERVER['HTTP_X_TOOL_KEY'] ?? ''));
        if (!ToolSalesController::verifyToken($id, $token)) {
            Response::error('Kein gueltiger Zugang.', 403); return;
        }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $userInput = trim((string)($input['input'] ?? ''));
        $ctx       = trim((string)($input['context'] ?? ''));

        if ($userInput === '') { Response::error('Eingabe fehlt.', 422); return; }
        if (mb_strlen($userInput) > self::MAX_INPUT_CHARS) {
            $userInput = mb_substr($userInput, 0, self::MAX_INPUT_CHARS);
        }
        if (mb_strlen($ctx) > 400) { $ctx = mb_substr($ctx, 0, 400); }

        // Model: Tool-eigenes ki_model bevorzugt, sonst Tenant-Default
        $model = trim((string)($tool->ki_model ?? ''));
        if ($model === '') {
            $model = $this->ai->resolveModel((int)$tool->webapp_id, 'coaching');
        }

        $systemPrompt = $this->buildSystemPrompt(
            (string)($tool->title ?? 'Tool'),
            (string)($tool->category ?? 'allgemein'),
            (string)($tool->prompt ?? ''),
            $ctx
        );

        try {
            $res = $this->ai->chat(
                $systemPrompt,
                [['role' => 'user', 'content' => $userInput]],
                $model,
                (int)$tool->webapp_id,
                0.4,
                self::MAX_TOKENS
            );
        } catch (\Throwable $e) {
            error_log('[ToolAi] tool ' . $id . ' KI-Fehler: ' . $e->getMessage());
            Response::error('Die KI ist gerade nicht erreichbar. Bitte spaeter erneut versuchen.', 502);
            return;
        }

        // Nutzung tracken (fail-silent)
        try {
            $this->db->execute(
                "UPDATE generated_tools SET ki_interactions = ki_interactions + 1 WHERE id = ?",
                [$id]
            );
        } catch (\Throwable $e) { /* ignore */ }

        Response::success([
            'answer' => trim((string)($res['content'] ?? '')),
        ]);
    }

    /**
     * System-Prompt fuer die Laufzeit-KI. Der urspruengliche Tool-Prompt
     * (was der Admin beim Erstellen eingegeben hat) gibt Rolle/Fachgebiet
     * vor; hier wird er auf eine kurze, praezise Analyse-Antwort verengt.
     */
    private function buildSystemPrompt(string $title, string $category, string $toolPrompt, string $ctx): string
    {
        $tp = mb_substr($toolPrompt, 0, 800);
        $ctxLine = $ctx !== '' ? "\nZusatz-Kontext des Nutzers: {$ctx}" : '';

        return <<<PROMPT
Du bist die Fach-KI hinter dem Tool "{$title}" (Kategorie: {$category}).
Aufgabe des Tools (vom Betreiber definiert): {$tp}{$ctxLine}

Der Nutzer gibt eine Eingabe ein (z.B. ein Lebensmittel, eine Nische, eine Zahl). Antworte praezise, faktenbasiert und direkt auf die Eingabe bezogen — nicht generisch.

REGELN:
- Deutsch, Du-Ansprache, kurze aktive Saetze.
- Wenn eine Zahl/Kennwert sinnvoll ist (z.B. Zucker in g pro 100g), nenne einen realistischen Richtwert konkret.
- Danach 2-4 kurze, umsetzbare Empfehlungen als Liste.
- Wenn die Eingabe unklar/unbekannt ist: sag das ehrlich und frag nach oder schaetze mit Hinweis.
- Keine erfundenen Fakten. Keine medizinische/rechtliche Beratung — bei Gesundheit ein kurzer Richtwert-Hinweis.
- Max. ca. 180 Woerter. Kein Markdown-Code, einfache Textausgabe mit Zeilenumbruechen und "-" fuer Listen.
PROMPT;
    }
}
