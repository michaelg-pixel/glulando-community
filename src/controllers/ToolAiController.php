<?php
/**
 * glulando.de — Tool AI Controller v1.2
 * v1.2: FIX Punkte-only-Tools. Der KI-Zugang war hart auf is_paid=1 geprueft
 *       ("nur Premium"). Ein per Punkte eingeloestes Tool (points_price,
 *       is_paid=0) hatte ein gueltiges Token, wurde hier aber mit 403
 *       abgewiesen. Zugang gilt jetzt fuer is_paid ODER points_price>0 — die
 *       eigentliche Tuer bleibt das gueltige ?k=-Token (verifyToken).
 * v1.1.1: FIX 429-Text — Emoji als echtes UTF-8 (nicht \u{}-Escape in
 *       Single-Quotes, das waere Literal geworden), redundante Ternary weg.
 * v1.1: + TAGES-LIMIT pro Tool (generated_tools.daily_ai_limit). Schuetzt vor
 *       ausufernden API-Kosten: jeder Zugang darf ein Tool nur X mal pro Tag
 *       nutzen. Gezaehlt wird pro Tool + Tag + Zugangs-Schluessel
 *       (HMAC aus ?k=Token + IP) in tool_ai_usage. NULL/0 = unbegrenzt.
 *       Pruefung VOR dem KI-Call (kostet nichts, wenn Limit erreicht), Zaehler
 *       wird nur nach erfolgreicher Antwort erhoeht (fehlgeschlagene Calls
 *       zaehlen nicht gegen den Nutzer). 429 + Klartext bei Limit.
 * v1.0: Live-KI-Endpoint fuer generierte Tools (ToolGeneratorController).
 *
 * POST /api/v1/tool/{id}/ai   (public, kein AuthMiddleware — Token-gated)
 *   Body: { "input": "Nutella", "context": "optional Kurzkontext" }
 *
 * ZUGANGSREGEL (strikt):
 *   - Tool muss existieren, status='active'
 *   - Tool muss tool_type='ki_powered' sein
 *   - Tool muss kostenpflichtig (is_paid=1) ODER per Punkte einloesbar
 *     (points_price>0) sein — sonst 403 (freie/statische Tools haben keine
 *     serverseitige Live-KI).
 *   - gueltiger ?k= Token (ToolSalesController::verifyToken) — via
 *     Query-Param ODER Header X-Tool-Key. Gleiches Tages-HMAC-Gate wie
 *     der Paywall-Viewer (renderPublic).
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
            "SELECT id, webapp_id, tool_type, is_paid, points_price, daily_ai_limit, ki_model, prompt, title, category
             FROM generated_tools WHERE id = ? AND status = 'active'",
            [$id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        // Strikte Zugangsregel
        if (($tool->tool_type ?? '') !== 'ki_powered') {
            Response::error('Dieses Tool hat keine Live-KI.', 422); return;
        }
        // v1.2: Zugang gilt fuer kostenpflichtige UND per-Punkte-Tools. Die
        // eigentliche Absicherung ist das gueltige Token (unten).
        $pointsPrice = isset($tool->points_price) && $tool->points_price !== null ? (int)$tool->points_price : 0;
        $gated = !empty($tool->is_paid) || $pointsPrice > 0;
        if (!$gated) {
            Response::error('Live-KI ist nur in Premium-Tools verfuegbar.', 403); return;
        }

        $token = (string)($_GET['k'] ?? ($_SERVER['HTTP_X_TOOL_KEY'] ?? ''));
        if (!ToolSalesController::verifyToken($id, $token)) {
            Response::error('Kein gueltiger Zugang.', 403); return;
        }

        // v1.1: Tages-Limit pruefen (VOR dem KI-Call). NULL/0 = unbegrenzt.
        $limit = $tool->daily_ai_limit !== null ? (int)$tool->daily_ai_limit : 0;
        $usageKey = $this->usageKey($token);
        if ($limit > 0) {
            $used = $this->currentUsage($id, $usageKey);
            if ($used >= $limit) {
                Response::error(
                    'Tages-Limit erreicht. Du kannst dieses Tool ' . $limit . ' mal pro Tag nutzen. Komm morgen wieder 🙂',
                    429,
                    ['limit' => $limit, 'used' => $used]
                );
                return;
            }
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

        // v1.1: Nutzung fuer das Tages-Limit hochzaehlen (nur bei Erfolg).
        // Fail-silent: ein Zaehl-Fehler darf die Antwort nie verschlucken.
        if ($limit > 0) {
            try {
                $this->db->execute(
                    "INSERT INTO tool_ai_usage (tool_id, usage_day, usage_key, hits)
                     VALUES (?, CURDATE(), ?, 1)
                     ON DUPLICATE KEY UPDATE hits = hits + 1",
                    [$id, $usageKey]
                );
            } catch (\Throwable $e) { /* ignore */ }
        }

        // Nutzung tracken (fail-silent)
        try {
            $this->db->execute(
                "UPDATE generated_tools SET ki_interactions = ki_interactions + 1 WHERE id = ?",
                [$id]
            );
        } catch (\Throwable $e) { /* ignore */ }

        // Rest-Kontingent fuer heute mitliefern (fuer optionale UI-Anzeige).
        $remaining = null;
        if ($limit > 0) {
            $remaining = max(0, $limit - ($this->currentUsage($id, $usageKey)));
        }

        Response::success([
            'answer'          => trim((string)($res['content'] ?? '')),
            'daily_limit'     => $limit > 0 ? $limit : null,
            'daily_remaining' => $remaining,
        ]);
    }

    /**
     * v1.1: Stabiler Tages-Zugangs-Schluessel pro Member ohne Login.
     * HMAC aus Access-Token (pro Kaeufer aus /access) + Client-IP. Kein
     * Klartext-Token in der DB. Faellt bei fehlender IP auf reines Token
     * zurueck.
     */
    private function usageKey(string $token): string
    {
        $ip = (string)($_SERVER['HTTP_CF_CONNECTING_IP']
            ?? $_SERVER['HTTP_X_FORWARDED_FOR']
            ?? $_SERVER['REMOTE_ADDR']
            ?? '');
        if (str_contains($ip, ',')) { $ip = trim(explode(',', $ip)[0]); }
        $secret = getenv('JWT_SECRET') ?: ($_ENV['JWT_SECRET'] ?? 'gl-tool-fallback');
        return substr(hash_hmac('sha256', $token . '|' . $ip, $secret), 0, 40);
    }

    /** v1.1: Bisherige Nutzung heute fuer (Tool, Schluessel). */
    private function currentUsage(int $toolId, string $usageKey): int
    {
        $row = $this->db->queryOne(
            "SELECT hits FROM tool_ai_usage WHERE tool_id = ? AND usage_day = CURDATE() AND usage_key = ?",
            [$toolId, $usageKey]
        );
        return (int)($row->hits ?? 0);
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
