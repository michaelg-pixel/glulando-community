<?php
/**
 * glulando.de — Tool Generator Controller
 * KI-generierte HTML/CSS/JS Tools (ohne DB, rein clientseitig)
 * Für Admin (Lead-Magnets) und Member (Business-Tools)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;

class ToolGeneratorController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;

    private const FEATURE_KEY = 'tool_generate';
    private const MAX_TOOLS_FREE = 3;

    public function __construct()
    {
        $this->db      = Database::getInstance();
        $this->ai      = new AiService();
        $this->credits = new CreditService();
    }

    /**
     * POST /api/v1/admin/tools/generate
     * POST /api/v1/member/tools/generate
     */
    public function generate(array $params = []): void
    {
        $user    = $this->getAuthUser();
        $webapp  = $this->getWebApp($user);
        $input   = $this->getJsonInput();
        $role    = $this->detectRole($user);
        $prompt  = trim($input['prompt'] ?? '');
        $category = trim($input['category'] ?? 'general');

        if (empty($prompt) || mb_strlen($prompt) < 10) {
            Response::error('Beschreibe dein Tool in mindestens 10 Zeichen.', 422);
        }

        // Credit-Check
        $cost = $this->credits->getCost(self::FEATURE_KEY);
        if ($cost <= 0) { $cost = 5; }
        if (!$this->credits->hasCredits($user->sub, $webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benötigt: $cost.", 402, [
                'required' => $cost,
                'balance'  => $this->credits->getBalance($user->sub, $webapp->id),
            ]);
        }

        // Brand-Farben laden
        $settings = $this->db->queryOne(
            "SELECT primary_color, community_name FROM webapps WHERE id = ?",
            [$webapp->id]
        );
        $brandColor = $settings->primary_color ?? '#6366f1';
        $brandName  = $settings->community_name ?? 'glulando';

        // System-Prompt für sauberen HTML-Code
        $systemPrompt = $this->buildToolSystemPrompt($brandColor, $brandName, $category);

        $messages = [['role' => 'user', 'content' => $prompt]];
        $model = 'claude-sonnet-4';

        try {
            $aiResponse = $this->ai->chat($systemPrompt, $messages, $model, $webapp->id, 0.4);
        } catch (\RuntimeException $e) {
            Response::error('KI-Fehler: ' . $e->getMessage(), 502);
            return;
        }

        $html = $this->extractHtml($aiResponse['content']);
        if (!$html) {
            Response::error('KI konnte kein valides Tool generieren. Bitte Prompt anpassen.', 422);
            return;
        }

        // Credits abziehen
        $newBalance = $this->credits->deduct(
            $user->sub, $webapp->id, self::FEATURE_KEY,
            "Tool generiert: " . mb_substr($prompt, 0, 50)
        );

        // Slug generieren
        $slug = $this->generateSlug($prompt);

        // In DB speichern
        $toolId = $this->db->insert(
            "INSERT INTO generated_tools (webapp_id, user_id, role, title, description, category, prompt, html_content, tool_slug, credits_used, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
            [
                $webapp->id,
                $role === 'member' ? $user->sub : null,
                $role,
                mb_substr($prompt, 0, 200),
                $category,
                $category,
                $prompt,
                $html,
                $slug,
                $cost,
            ]
        );

        Response::success([
            'id'       => $toolId,
            'title'    => mb_substr($prompt, 0, 200),
            'slug'     => $slug,
            'html'     => $html,
            'credits'  => ['used' => $cost, 'balance' => $newBalance],
        ], 'Tool erfolgreich generiert!');
    }

    /**
     * POST /api/v1/admin/tools/{id}/regenerate
     * POST /api/v1/member/tools/{id}/regenerate
     */
    public function regenerate(string $id = ''): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $role   = $this->detectRole($user);
        $input  = $this->getJsonInput();
        $extraPrompt = trim($input['prompt'] ?? '');

        $tool = $this->db->queryOne(
            "SELECT * FROM generated_tools WHERE id = ? AND webapp_id = ?",
            [(int)$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        // Rollencheck: Member darf nur eigene Tools
        if ($role === 'member' && (int)$tool->user_id !== (int)$user->sub) {
            Response::error('Kein Zugriff.', 403); return;
        }

        $cost = $this->credits->getCost(self::FEATURE_KEY);
        if ($cost <= 0) { $cost = 5; }
        if (!$this->credits->hasCredits($user->sub, $webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benötigt: $cost.", 402);
        }

        $settings = $this->db->queryOne("SELECT primary_color, community_name FROM webapps WHERE id = ?", [$webapp->id]);
        $brandColor = $settings->primary_color ?? '#6366f1';
        $brandName  = $settings->community_name ?? 'glulando';

        $fullPrompt = $tool->prompt;
        if ($extraPrompt) {
            $fullPrompt .= "\n\nÄNDERUNGSWUNSCH: " . $extraPrompt;
        }

        $systemPrompt = $this->buildToolSystemPrompt($brandColor, $brandName, $tool->category);
        $messages = [['role' => 'user', 'content' => $fullPrompt]];

        try {
            $aiResponse = $this->ai->chat($systemPrompt, $messages, 'claude-sonnet-4', $webapp->id, 0.4);
        } catch (\RuntimeException $e) {
            Response::error('KI-Fehler: ' . $e->getMessage(), 502);
            return;
        }

        $html = $this->extractHtml($aiResponse['content']);
        if (!$html) {
            Response::error('Regenerierung fehlgeschlagen.', 422);
            return;
        }

        $newBalance = $this->credits->deduct($user->sub, $webapp->id, self::FEATURE_KEY, "Tool regeneriert: #$id");

        $this->db->execute(
            "UPDATE generated_tools SET html_content = ?, credits_used = credits_used + ?, updated_at = NOW() WHERE id = ?",
            [$html, $cost, (int)$id]
        );

        Response::success([
            'id'   => (int)$id,
            'html' => $html,
            'credits' => ['used' => $cost, 'balance' => $newBalance],
        ], 'Tool neu generiert!');
    }

    /**
     * GET /api/v1/admin/tools
     * GET /api/v1/member/tools
     */
    public function index(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $role   = $this->detectRole($user);

        if ($role === 'member') {
            $tools = $this->db->query(
                "SELECT id, title, category, tool_slug, credits_used, status, created_at FROM generated_tools WHERE webapp_id = ? AND user_id = ? ORDER BY created_at DESC",
                [$webapp->id, $user->sub]
            );
        } else {
            $tools = $this->db->query(
                "SELECT id, title, category, tool_slug, views, leads_captured, credits_used, status, created_at FROM generated_tools WHERE webapp_id = ? AND role = 'admin' ORDER BY created_at DESC",
                [$webapp->id]
            );
        }

        Response::success(['tools' => $tools, 'count' => count($tools)]);
    }

    /**
     * GET /api/v1/admin/tools/{id}
     * GET /api/v1/member/tools/{id}
     */
    public function show(string $id = ''): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $role   = $this->detectRole($user);

        $tool = $this->db->queryOne(
            "SELECT * FROM generated_tools WHERE id = ? AND webapp_id = ?",
            [(int)$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        if ($role === 'member' && (int)$tool->user_id !== (int)$user->sub) {
            Response::error('Kein Zugriff.', 403); return;
        }

        Response::success(['tool' => $tool]);
    }

    /**
     * DELETE /api/v1/admin/tools/{id}
     * DELETE /api/v1/member/tools/{id}
     */
    public function delete(string $id = ''): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $role   = $this->detectRole($user);

        $tool = $this->db->queryOne(
            "SELECT id, user_id FROM generated_tools WHERE id = ? AND webapp_id = ?",
            [(int)$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        if ($role === 'member' && (int)$tool->user_id !== (int)$user->sub) {
            Response::error('Kein Zugriff.', 403); return;
        }

        $this->db->execute("DELETE FROM generated_tools WHERE id = ?", [(int)$id]);
        Response::success(null, 'Tool gelöscht.');
    }

    // ─── Helpers ─────────────────────────────────────────

    private function buildToolSystemPrompt(string $brandColor, string $brandName, string $category): string
    {
        return <<<PROMPT
Du bist ein professioneller Frontend-Entwickler. Erstelle ein vollständiges, lauffähiges HTML/CSS/JS Tool als EINE EINZIGE HTML-Datei.

REGELN:
- Reines HTML5 + CSS3 + Vanilla JavaScript — KEINE externen Libraries
- Mobile-first, voll responsiv
- Modernes, professionelles Design
- Primärfarbe: {$brandColor}
- Markenname (falls nötig): {$brandName}
- Kein Backend nötig — alles läuft im Browser
- Maximale Dateigröße: 15KB
- Sauberer, kommentierter Code
- Deutsche Texte als Default
- Barrierefreie Inputs (Labels, Placeholder)
- Ergebnisse visuell ansprechend darstellen (Fortschrittsbalken, Farben, Icons)
- Am Ende: Subtiler Hinweis "Erstellt mit {$brandName}"

KATEGORIE: {$category}

ANTWORT-FORMAT:
Antworte NUR mit dem HTML-Code. Kein Markdown, keine Erklärung.
Beginne direkt mit <!DOCTYPE html> und ende mit </html>.
PROMPT;
    }

    private function extractHtml(string $content): ?string
    {
        // Versuche HTML zwischen ```html ... ``` zu finden
        if (preg_match('/```html\s*(<!DOCTYPE.*?<\/html>)\s*```/si', $content, $m)) {
            return trim($m[1]);
        }
        // Oder direkt <!DOCTYPE ... </html>
        if (preg_match('/(<!DOCTYPE.*?<\/html>)/si', $content, $m)) {
            return trim($m[1]);
        }
        // Fallback: ganzer Content wenn er mit < beginnt
        $trimmed = trim($content);
        if (str_starts_with($trimmed, '<!DOCTYPE') || str_starts_with($trimmed, '<html')) {
            return $trimmed;
        }
        return null;
    }

    private function generateSlug(string $text): string
    {
        $slug = mb_strtolower(trim($text));
        $slug = preg_replace('/[äÄ]/', 'ae', $slug);
        $slug = preg_replace('/[öÖ]/', 'oe', $slug);
        $slug = preg_replace('/[üÜ]/', 'ue', $slug);
        $slug = preg_replace('/ß/', 'ss', $slug);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        return mb_substr($slug, 0, 80) . '-' . substr(uniqid(), -4);
    }

    private function detectRole(object $user): string
    {
        $row = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        return ($row && $row->role === 'admin') ? 'admin' : 'member';
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function getWebApp(object $user): object
    {
        $w = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $w;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
