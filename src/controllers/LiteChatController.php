<?php
/**
 * glulando.de — LiteChatController v1.2
 * v1.2: Nutzt AiErrorHelper fuer einheitliche 503-Response (error_code=AI_KEY_MISSING).
 *       Frontend kann damit speziell reagieren (Toast + Link auf /admin/integrations).
 * v1.1: + messageWithImage() (Vision via VisionAnalysisService, Gemini->OpenAI Fallback)
 * v1.0: Schlanker Chat-Endpoint fuer /admin/home (ersetzt geloeschten BubbleChatController).
 * Statischer System-Prompt — kein RAG, keine Credits, kein Bubble-Stack.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\AiErrorHelper;
use Glulando\Services\VisionAnalysisService;

class LiteChatController
{
    private Database $db;
    private AiService $ai;

    private const MAX_IMG_BYTES   = 5 * 1024 * 1024; // 5 MB raw
    private const ALLOWED_MIMES   = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->ai  = new AiService();
    }

    /**
     * POST /api/v1/bubble/message
     * Body: { message: string, context?: { page?, page_title?, page_content? } }
     */
    public function message(array $params): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht authentifiziert', 401); return; }

        $userId = (int) ($auth->sub ?? 0);
        $role   = $auth->role ?? 'member';

        $raw   = file_get_contents('php://input');
        $input = json_decode($raw, true) ?: [];
        $msg   = trim($input['message'] ?? '');
        if ($msg === '') { Response::error('Nachricht fehlt', 422); return; }
        if (mb_strlen($msg) > 4000) { Response::error('Nachricht zu lang (max. 4000 Zeichen)', 422); return; }

        [$wid, $waName, $userName] = $this->resolveContext($userId);
        if ($wid <= 0) { Response::error('Keine aktive Community', 422); return; }

        $ctx         = $input['context'] ?? [];
        $page        = is_array($ctx) ? trim((string) ($ctx['page'] ?? '')) : '';
        $pageContent = is_array($ctx) ? trim((string) ($ctx['page_content'] ?? '')) : '';

        $system  = $this->buildSystemPrompt($waName, $userName, $role, $page, $pageContent);
        $history = $this->ai->getChatHistory($wid, $userId, 'lite_admin_home', 10);
        $history[] = ['role' => 'user', 'content' => $msg];

        try {
            $model = $this->ai->resolveModel($wid, 'coaching');
            $resp  = $this->ai->chat($system, $history, $model, $wid, 0.6, 900);
        } catch (\Throwable $e) {
            if (AiErrorHelper::isMissingKey($e)) {
                AiErrorHelper::respondMissingKey();
                return;
            }
            error_log('[LiteChat] ' . $e->getMessage());
            Response::error('KI-Anbieter aktuell nicht erreichbar. Bitte in Kuerze erneut versuchen.', 503);
            return;
        }

        $reply     = trim($resp['content'] ?? '');
        $tokens    = (int) ($resp['tokens_used'] ?? 0);
        $usedModel = (string) ($resp['model'] ?? $model);

        try {
            $this->ai->saveMessage($wid, $userId, 'lite_admin_home', 'user', $msg, 0, $usedModel);
            $this->ai->saveMessage($wid, $userId, 'lite_admin_home', 'assistant', $reply, $tokens, $usedModel);
        } catch (\Throwable $e) {
            error_log('[LiteChat] saveMessage failed: ' . $e->getMessage());
        }

        Response::success([
            'message' => $reply,
            'model'   => $usedModel,
        ]);
    }

    /**
     * POST /api/v1/bubble/message-with-image
     * Body: { message: string, image_base64: string, media_type: string, context?: {...} }
     */
    public function messageWithImage(array $params): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht authentifiziert', 401); return; }

        $userId = (int) ($auth->sub ?? 0);
        $role   = $auth->role ?? 'member';

        $raw   = file_get_contents('php://input');
        $input = json_decode($raw, true) ?: [];
        $msg   = trim($input['message'] ?? '') ?: 'Analysiere dieses Bild.';
        $b64   = (string) ($input['image_base64'] ?? '');
        $mime  = strtolower((string) ($input['media_type'] ?? ''));

        if ($b64 === '')                          { Response::error('Bild fehlt', 422); return; }
        if (!in_array($mime, self::ALLOWED_MIMES, true)) {
            Response::error('Bild-Typ nicht unterstuetzt (jpeg/png/gif/webp)', 422); return;
        }
        // Base64 ist ~33% groesser als Rohdaten -> Limit anpassen
        if (strlen($b64) > (int) (self::MAX_IMG_BYTES * 1.4)) {
            Response::error('Bild zu gross (max. 5 MB)', 422); return;
        }
        if (mb_strlen($msg) > 2000) { Response::error('Nachricht zu lang (max. 2000 Zeichen)', 422); return; }

        [$wid, $waName, $userName] = $this->resolveContext($userId);
        if ($wid <= 0) { Response::error('Keine aktive Community', 422); return; }

        $ctx         = $input['context'] ?? [];
        $page        = is_array($ctx) ? trim((string) ($ctx['page'] ?? '')) : '';
        $pageContent = is_array($ctx) ? trim((string) ($ctx['page_content'] ?? '')) : '';
        $system      = $this->buildSystemPrompt($waName, $userName, $role, $page, $pageContent);

        try {
            $vision = new VisionAnalysisService();
            $result = $vision->analyze($wid, $b64, $mime, $msg, $system);
        } catch (\Throwable $e) {
            error_log('[LiteChat] Vision failed: ' . $e->getMessage());
            if (AiErrorHelper::isMissingKey($e)) {
                AiErrorHelper::respondMissingKey('Kein KI-API-Key (Gemini oder OpenAI) konfiguriert. Bitte unter Einstellungen hinterlegen.');
                return;
            }
            Response::error('Bild-Analyse fehlgeschlagen. Bitte erneut versuchen.', 503);
            return;
        }

        $reply     = trim($result['text']  ?? '');
        $usedModel = (string) ($result['model']  ?? 'vision');
        $tokens    = (int)    ($result['tokens'] ?? 0);

        // Persistieren — Bild selbst NICHT speichern (Datenschutz, Speicher)
        try {
            $this->ai->saveMessage($wid, $userId, 'lite_admin_home', 'user', '[Bild] ' . $msg, 0, $usedModel);
            $this->ai->saveMessage($wid, $userId, 'lite_admin_home', 'assistant', $reply, $tokens, $usedModel);
        } catch (\Throwable $e) {
            error_log('[LiteChat] saveMessage (vision) failed: ' . $e->getMessage());
        }

        Response::success([
            'message' => $reply,
            'model'   => $usedModel,
        ]);
    }

    /**
     * Kontext (webapp_id, name, user) ermitteln.
     * @return array{0:int,1:string,2:string}
     */
    private function resolveContext(int $userId): array
    {
        $user = $this->db->queryOne(
            "SELECT id, active_webapp_id, first_name, name FROM users WHERE id = ?",
            [$userId]
        );
        $wid = (int) ($user->active_webapp_id ?? 0);
        if ($wid <= 0) {
            $w = $this->db->queryOne("SELECT id FROM webapps WHERE status='active' ORDER BY id ASC LIMIT 1");
            $wid = (int) ($w->id ?? 0);
        }
        if ($wid <= 0) return [0, '', ''];

        $webapp   = $this->db->queryOne("SELECT id, name FROM webapps WHERE id = ?", [$wid]);
        $waName   = $webapp->name ?? 'Glulando Insider Community';
        $userName = $user->first_name ?: ($user->name ?: 'Admin');

        return [$wid, $waName, $userName];
    }

    private function buildSystemPrompt(string $waName, string $userName, string $role, string $page, string $pageContent): string
    {
        $roleLabel = $role === 'superadmin' ? 'SuperAdmin (Plattformbetreiber)' : 'Admin (Community-Inhaber)';

        $sys  = "Du bist der KI-Assistent der Glulando-Plattform — einer KI-gesteuerten Affiliate-Community-SaaS.\n";
        $sys .= "Aktueller Nutzer: {$userName} ({$roleLabel})\n";
        $sys .= "Aktuelle Community: {$waName}\n";
        if ($page !== '')        $sys .= "Aktuelle Seite: {$page}\n";
        if ($pageContent !== '') $sys .= "Seiten-Kontext: " . mb_substr($pageContent, 0, 500) . "\n";

        $sys .= "\nDeine Aufgabe: Hilf dem Admin beim Aufbau und Betrieb seiner Community.\n";
        $sys .= "Glulando-Lite-Features die du kennst:\n";
        $sys .= "- Auto-Posting durch 10 KI-Experten + 1 KI-Coach (laufen automatisch)\n";
        $sys .= "- Affiliate-Empfehlungen ueber Digistore24 (Admin-DS24-ID hinterlegt)\n";
        $sys .= "- Community-Feed mit Posts, Kommentaren, Likes, Push-Notifications\n";
        $sys .= "- Member-Verwaltung & manuelle Push-Nachrichten\n";
        $sys .= "- Branding (Logo, Farben), eigener AI-Key fuer volle Kontrolle\n";
        $sys .= "- KEIN: Funnel, Kurse, Webinare, VSLs, Coaching, Kalender (alles entfernt im Lite-Plan)\n";

        $sys .= "\nAntworte:\n";
        $sys .= "- Auf Deutsch, kurz und konkret (max. 6 Saetze sofern moeglich)\n";
        $sys .= "- Praktisch, umsetzbar — keine Marketing-Floskeln\n";
        $sys .= "- Bei Fragen zu entfernten Features: hinweisen, dass Lite das nicht enthaelt\n";
        $sys .= "- Nie behaupten du koenntest Aktionen direkt ausfuehren — der Admin muss klicken\n";

        return $sys;
    }
}
