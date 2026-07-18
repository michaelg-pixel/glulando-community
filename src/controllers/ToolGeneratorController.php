<?php
/**
 * glulando.de — Tool Generator Controller v1.8
 * v1.8: + space_id — Tool kann direkt einem Community-Space zugeordnet werden.
 *       generate() akzeptiert space_id, neuer Endpoint linkSpace()
 *       (PUT /admin/tools/generated/{id}/link-space), index() liefert
 *       space_id + space_name, communityTools() filtert per ?space_id=
 *       (kombinierbar mit ?category= via OR fuer Legacy tools-{cat} Spaces).
 * v1.7: FIX Timeout — Tools wurden zu gross/lang generiert (bis 27KB, 25s+
 *       Gemini-Latenz) → HTTP-Request lief in nginx/CF-Timeout → Frontend
 *       bekam keine JSON-Antwort → "Fehler bei der Generierung". Jetzt:
 *       maxTokens 8000→4000 + kompakter Prompt (≤180 Zeilen, ≤10KB), haelt
 *       die Antwortzeit zuverlaessig unter ~15s.
 * v1.6: FIX Generierung — Model via AiService::resolveModel() (Tenant-Provider,
 *       z.B. Gemini) statt hartcodiertem 'claude-sonnet-4'. Ohne Claude-Key
 *       fiel der Call zwar auf Gemini zurueck, aber maxTokens=1500 (Default)
 *       reichte nicht fuer eine vollstaendige HTML-Datei → extractHtml() fand
 *       kein </html> → 422 "kein valides Tool".
 * v1.5: + communityTools() — read-only Tool-Liste einer Kategorie fuer Space-Kacheln
 * v1.4: FIX community_name → name (column doesnt exist in webapps)
 * v1.3: FIX generateSlug (Umlaute), FIX return nach Validation-Errors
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

    /** Kompakte HTML-Tools: genug fuer ein vollstaendiges Tool, aber klein
     *  genug, dass die Gemini-Latenz unter der HTTP-Timeout-Grenze bleibt. */
    private const TOOL_MAX_TOKENS = 4000;

    public function __construct()
    {
        $this->db      = Database::getInstance();
        $this->ai      = new AiService();
        $this->credits = new CreditService();
    }

    /**
     * GET /tool/{id}
     */
    public function renderPublic(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { http_response_code(404); echo 'Tool nicht gefunden.'; exit; }

        $tool = $this->db->queryOne(
            "SELECT html_content, status FROM generated_tools WHERE id = ? AND status = 'active'",
            [$id]
        );

        if (!$tool || empty($tool->html_content)) {
            http_response_code(404);
            echo '<!DOCTYPE html><html><body style="font-family:sans-serif;text-align:center;padding:3rem;"><h2>Tool nicht gefunden</h2><p>Dieses Tool existiert nicht oder wurde deaktiviert.</p></body></html>';
            exit;
        }

        try {
            $this->db->execute("UPDATE generated_tools SET views = views + 1 WHERE id = ?", [$id]);
        } catch (\Throwable $e) { /* ignore */ }

        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: ALLOWALL');
        header('Cache-Control: public, max-age=300');
        echo $tool->html_content;
        exit;
    }

    /**
     * POST /api/v1/admin/tools/generate
     */
    public function generate(array $params = []): void
    {
        $user    = $this->getAuthUser();
        $webapp  = $this->getWebApp($user);
        $input   = $this->getJsonInput();
        $role    = $this->detectRole($user);
        $prompt  = trim($input['prompt'] ?? '');
        $category = trim($input['category'] ?? 'allgemein');
        $linkedCourseId = !empty($input['linked_course_id']) ? (int)$input['linked_course_id'] : null;
        $toolType = in_array($input['tool_type'] ?? '', ['static','ki_powered']) ? $input['tool_type'] : 'static';

        // v1.8: optionale Space-Zuordnung (nur Admin, Space muss zur WebApp gehoeren)
        $spaceId = !empty($input['space_id']) ? (int)$input['space_id'] : null;
        if ($spaceId && $role === 'admin') {
            $sp = $this->db->queryOne("SELECT id FROM community_spaces WHERE id = ? AND webapp_id = ?", [$spaceId, $webapp->id]);
            if (!$sp) { $spaceId = null; }
        } else {
            $spaceId = null;
        }

        if (empty($prompt) || mb_strlen($prompt) < 10) {
            Response::error('Beschreibe dein Tool in mindestens 10 Zeichen.', 422);
            return;
        }

        $cost = $this->credits->getCost(self::FEATURE_KEY);
        if ($cost <= 0) { $cost = 5; }
        if (!$this->credits->hasCredits($user->sub, $webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benoetigt: $cost.", 402, [
                'required' => $cost,
                'balance'  => $this->credits->getBalance($user->sub, $webapp->id),
            ]);
            return;
        }

        $settings = $this->db->queryOne(
            "SELECT primary_color, name FROM webapps WHERE id = ?",
            [$webapp->id]
        );
        $brandColor = $settings->primary_color ?? '#6366f1';
        $brandName  = $settings->name ?? 'glulando';

        $systemPrompt = $this->buildToolSystemPrompt($brandColor, $brandName, $category);
        $messages = [['role' => 'user', 'content' => $prompt]];
        $model = $this->ai->resolveModel($webapp->id, 'coaching');

        try {
            $aiResponse = $this->ai->chat($systemPrompt, $messages, $model, $webapp->id, 0.4, self::TOOL_MAX_TOKENS);
        } catch (\RuntimeException $e) {
            Response::error('KI-Fehler: ' . $e->getMessage(), 502);
            return;
        }

        $html = $this->extractHtml($aiResponse['content']);
        if (!$html) {
            Response::error('KI konnte kein valides Tool generieren. Bitte Prompt anpassen.', 422);
            return;
        }

        $newBalance = $this->credits->deduct(
            $user->sub, $webapp->id, self::FEATURE_KEY,
            "Tool generiert: " . mb_substr($prompt, 0, 50)
        );

        $slug = $this->generateSlug($prompt);

        $toolId = $this->db->insert(
            "INSERT INTO generated_tools (webapp_id, user_id, role, title, description, category, prompt, html_content, tool_slug, tool_type, linked_course_id, space_id, credits_used, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
            [
                $webapp->id,
                $role === 'member' ? $user->sub : null,
                $role,
                mb_substr($prompt, 0, 200),
                mb_substr($prompt, 0, 500),
                $category,
                $prompt,
                $html,
                $slug,
                $toolType,
                $linkedCourseId,
                $spaceId,
                $cost,
            ]
        );

        Response::success([
            'id'       => $toolId,
            'title'    => mb_substr($prompt, 0, 200),
            'slug'     => $slug,
            'html'     => $html,
            'space_id' => $spaceId,
            'credits'  => ['used' => $cost, 'balance' => $newBalance],
        ], 'Tool erfolgreich generiert!');
    }

    /**
     * POST /api/v1/admin/tools/generated/{id}/regenerate
     */
    public function regenerate(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $role   = $this->detectRole($user);
        $id     = (int)($params['id'] ?? 0);
        $input  = $this->getJsonInput();
        $extraPrompt = trim($input['prompt'] ?? '');

        $tool = $this->db->queryOne(
            "SELECT * FROM generated_tools WHERE id = ? AND webapp_id = ?",
            [$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        if ($role === 'member' && (int)$tool->user_id !== (int)$user->sub) {
            Response::error('Kein Zugriff.', 403); return;
        }

        $cost = $this->credits->getCost(self::FEATURE_KEY);
        if ($cost <= 0) { $cost = 5; }
        if (!$this->credits->hasCredits($user->sub, $webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benoetigt: $cost.", 402);
            return;
        }

        $settings = $this->db->queryOne("SELECT primary_color, name FROM webapps WHERE id = ?", [$webapp->id]);
        $brandColor = $settings->primary_color ?? '#6366f1';
        $brandName  = $settings->name ?? 'glulando';

        $fullPrompt = $tool->prompt;
        if ($extraPrompt) {
            $fullPrompt .= "\n\nAENDERUNGSWUNSCH: " . $extraPrompt;
        }

        $systemPrompt = $this->buildToolSystemPrompt($brandColor, $brandName, $tool->category);
        $messages = [['role' => 'user', 'content' => $fullPrompt]];
        $model = $this->ai->resolveModel($webapp->id, 'coaching');

        try {
            $aiResponse = $this->ai->chat($systemPrompt, $messages, $model, $webapp->id, 0.4, self::TOOL_MAX_TOKENS);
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
            [$html, $cost, $id]
        );

        Response::success([
            'id'   => $id,
            'html' => $html,
            'credits' => ['used' => $cost, 'balance' => $newBalance],
        ], 'Tool neu generiert!');
    }

    /**
     * PUT /api/v1/admin/tools/generated/{id}/link-course
     */
    public function linkCourse(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $id     = (int)($params['id'] ?? 0);
        $input  = $this->getJsonInput();
        $courseId = isset($input['course_id']) ? (int)$input['course_id'] : null;

        $tool = $this->db->queryOne(
            "SELECT id FROM generated_tools WHERE id = ? AND webapp_id = ?",
            [$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        $this->db->execute(
            "UPDATE generated_tools SET linked_course_id = ? WHERE id = ?",
            [$courseId ?: null, $id]
        );

        Response::success(null, $courseId ? 'Mit Kurs verknuepft.' : 'Verknuepfung entfernt.');
    }

    /**
     * PUT /api/v1/admin/tools/generated/{id}/link-space
     * v1.8: Tool einem Community-Space zuordnen (oder Zuordnung entfernen).
     */
    public function linkSpace(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $id     = (int)($params['id'] ?? 0);
        $input  = $this->getJsonInput();
        $spaceId = isset($input['space_id']) ? (int)$input['space_id'] : null;

        $tool = $this->db->queryOne(
            "SELECT id FROM generated_tools WHERE id = ? AND webapp_id = ?",
            [$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        if ($spaceId) {
            $sp = $this->db->queryOne("SELECT id FROM community_spaces WHERE id = ? AND webapp_id = ?", [$spaceId, $webapp->id]);
            if (!$sp) { Response::error('Space nicht gefunden.', 404); return; }
        }

        $this->db->execute(
            "UPDATE generated_tools SET space_id = ? WHERE id = ?",
            [$spaceId ?: null, $id]
        );

        Response::success(null, $spaceId ? 'Mit Space verknuepft.' : 'Space-Verknuepfung entfernt.');
    }

    /**
     * GET /api/v1/admin/tools/courses
     */
    public function listCourses(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $courses = $this->db->query(
            "SELECT id, title, status FROM courses WHERE webapp_id = ? ORDER BY title",
            [$webapp->id]
        );

        Response::success(['courses' => $courses ?: []]);
    }

    /**
     * GET /api/v1/admin/tools/generated
     */
    public function index(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $role   = $this->detectRole($user);

        if ($role === 'member') {
            $tools = $this->db->query(
                "SELECT id, title, category, tool_slug, tool_type, credits_used, status, created_at FROM generated_tools WHERE webapp_id = ? AND user_id = ? ORDER BY created_at DESC",
                [$webapp->id, $user->sub]
            );
        } else {
            $tools = $this->db->query(
                "SELECT gt.id, gt.title, gt.category, gt.tool_slug, gt.tool_type, gt.linked_course_id, gt.space_id, gt.views, gt.leads_captured, gt.credits_used, gt.status, gt.created_at, c.title AS course_title, cs.name AS space_name FROM generated_tools gt LEFT JOIN courses c ON c.id = gt.linked_course_id LEFT JOIN community_spaces cs ON cs.id = gt.space_id WHERE gt.webapp_id = ? AND gt.role = 'admin' ORDER BY gt.created_at DESC",
                [$webapp->id]
            );
        }

        Response::success(['tools' => $tools ?: [], 'count' => count($tools ?: [])]);
    }

    /**
     * GET /api/v1/community/tools?category=abnehmen&space_id=12
     * Read-only: aktive Admin-Tools der aktuellen WebApp.
     * v1.8: space_id-Filter. Bei space_id UND category: OR-Verknuepfung
     * (Legacy tools-{cat} Spaces zeigen Kategorie-Tools + zugeordnete Tools).
     * Fuer die Space-Kachel-Ansicht (member-space-tools.js).
     */
    public function communityTools(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $category = trim($_GET['category'] ?? '');
        $spaceId  = (int)($_GET['space_id'] ?? 0);

        $sql = "SELECT id, title, description, category, tool_slug, tool_type
                FROM generated_tools
                WHERE webapp_id = ? AND role = 'admin' AND status = 'active'";
        $args = [$webapp->id];

        if ($spaceId > 0 && $category !== '') {
            $sql .= " AND (space_id = ? OR category = ?)";
            $args[] = $spaceId;
            $args[] = $category;
        } elseif ($spaceId > 0) {
            $sql .= " AND space_id = ?";
            $args[] = $spaceId;
        } elseif ($category !== '') {
            $sql .= " AND category = ?";
            $args[] = $category;
        }
        $sql .= " ORDER BY created_at DESC LIMIT 60";

        $tools = $this->db->query($sql, $args);

        Response::success(['tools' => $tools ?: [], 'count' => count($tools ?: [])]);
    }

    /**
     * GET /api/v1/admin/tools/generated/{id}
     */
    public function show(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $role   = $this->detectRole($user);
        $id     = (int)($params['id'] ?? 0);

        $tool = $this->db->queryOne(
            "SELECT gt.*, c.title AS course_title, cs.name AS space_name FROM generated_tools gt LEFT JOIN courses c ON c.id = gt.linked_course_id LEFT JOIN community_spaces cs ON cs.id = gt.space_id WHERE gt.id = ? AND gt.webapp_id = ?",
            [$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        if ($role === 'member' && (int)$tool->user_id !== (int)$user->sub) {
            Response::error('Kein Zugriff.', 403); return;
        }

        Response::success(['tool' => $tool]);
    }

    /**
     * DELETE /api/v1/admin/tools/generated/{id}
     */
    public function delete(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $role   = $this->detectRole($user);
        $id     = (int)($params['id'] ?? 0);

        $tool = $this->db->queryOne(
            "SELECT id, user_id FROM generated_tools WHERE id = ? AND webapp_id = ?",
            [$id, $webapp->id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        if ($role === 'member' && (int)$tool->user_id !== (int)$user->sub) {
            Response::error('Kein Zugriff.', 403); return;
        }

        $this->db->execute("DELETE FROM generated_tools WHERE id = ?", [$id]);
        Response::success(null, 'Tool geloescht.');
    }

    // Helpers

    private function buildToolSystemPrompt(string $brandColor, string $brandName, string $category): string
    {
        return <<<PROMPT
Du bist ein professioneller Frontend-Entwickler. Erstelle ein vollstaendiges, lauffaehiges HTML/CSS/JS Tool als EINE EINZIGE HTML-Datei.

REGELN:
- Reines HTML5 + CSS3 + Vanilla JavaScript — KEINE externen Libraries
- Mobile-first, voll responsiv
- Modernes, professionelles Design mit abgerundeten Ecken und Schatten
- Primaerfarbe: {$brandColor}
- Markenname (falls noetig): {$brandName}
- Kein Backend noetig — alles laeuft im Browser
- Deutsche Texte als Default
- Barrierefreie Inputs (Labels, Placeholder)
- Ergebnisse visuell ansprechend darstellen (Fortschrittsbalken, Farben, Icons)
- Am Ende: Subtiler Hinweis "Erstellt mit {$brandName}"

WICHTIG — KOMPAKT HALTEN (Performance):
- Die gesamte Datei darf MAXIMAL 180 Zeilen bzw. ~10KB gross sein.
- Kein ueberfluessiger Code, keine langen Kommentare, kein Boilerplate.
- CSS knapp und effizient (nur was gebraucht wird). Kurze Variablennamen.
- Fasse dich kurz — lieber schlank und funktional als ausschweifend.

KATEGORIE: {$category}

ANTWORT-FORMAT:
Antworte NUR mit dem HTML-Code. Kein Markdown, keine Erklaerung.
Beginne direkt mit <!DOCTYPE html> und ende mit </html>.
PROMPT;
    }

    private function extractHtml(string $content): ?string
    {
        if (preg_match('/```html\s*(<!DOCTYPE.*?<\/html>)\s*```/si', $content, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/(<!DOCTYPE.*?<\/html>)/si', $content, $m)) {
            return trim($m[1]);
        }
        $trimmed = trim($content);
        if (str_starts_with($trimmed, '<!DOCTYPE') || str_starts_with($trimmed, '<html')) {
            return $trimmed;
        }
        return null;
    }

    private function generateSlug(string $text): string
    {
        $slug = mb_strtolower(trim($text));
        $search  = [chr(0xC3).chr(0xA4), chr(0xC3).chr(0xB6), chr(0xC3).chr(0xBC),
                    chr(0xC3).chr(0x84), chr(0xC3).chr(0x96), chr(0xC3).chr(0x9C),
                    chr(0xC3).chr(0x9F)];
        $replace = ['ae', 'oe', 'ue', 'ae', 'oe', 'ue', 'ss'];
        $slug = str_replace($search, $replace, $slug);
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
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if ($wid) {
            $w = $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$wid]);
            if ($w) return $w;
        }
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
