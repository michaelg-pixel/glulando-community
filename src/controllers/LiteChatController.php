<?php
/**
 * glulando.de — LiteChatController v1.0
 * Schlanker Chat-Endpoint fuer /admin/home (ersetzt geloeschten BubbleChatController).
 * Statischer System-Prompt — kein RAG, keine Credits, kein Bubble-Stack.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class LiteChatController
{
    private Database $db;
    private AiService $ai;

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

        // Webapp-Kontext (active_webapp_id auf User)
        $user = $this->db->queryOne(
            "SELECT id, active_webapp_id, first_name, name FROM users WHERE id = ?",
            [$userId]
        );
        $wid = (int) ($user->active_webapp_id ?? 0);
        if ($wid <= 0) {
            $w = $this->db->queryOne("SELECT id FROM webapps WHERE status='active' ORDER BY id ASC LIMIT 1");
            $wid = (int) ($w->id ?? 0);
        }
        if ($wid <= 0) { Response::error('Keine aktive Community', 422); return; }

        $webapp = $this->db->queryOne("SELECT id, name FROM webapps WHERE id = ?", [$wid]);
        $waName = $webapp->name ?? 'Glulando Insider Community';
        $userName = $user->first_name ?: ($user->name ?: 'Admin');

        // Kontext-Hinweis aus Frontend (optional, fuer Seiten-Kontext)
        $ctx = $input['context'] ?? [];
        $page = is_array($ctx) ? trim((string) ($ctx['page'] ?? '')) : '';
        $pageContent = is_array($ctx) ? trim((string) ($ctx['page_content'] ?? '')) : '';

        $system = $this->buildSystemPrompt($waName, $userName, $role, $page, $pageContent);

        // History (letzte 10 Messages, nach gleichem Schema wie AiService)
        $history = $this->ai->getChatHistory($wid, $userId, 'lite_admin_home', 10);
        $history[] = ['role' => 'user', 'content' => $msg];

        try {
            $model = $this->ai->resolveModel($wid, 'coaching');
            $resp  = $this->ai->chat($system, $history, $model, $wid, 0.6, 900);
        } catch (\Throwable $e) {
            $err = $e->getMessage();
            if (stripos($err, 'kein KI-API-Key') !== false || stripos($err, 'Kein KI') !== false) {
                Response::error('Kein KI-API-Key konfiguriert. Bitte unter Einstellungen hinterlegen.', 503);
                return;
            }
            error_log('[LiteChat] ' . $err);
            Response::error('KI-Anbieter aktuell nicht erreichbar. Bitte in Kuerze erneut versuchen.', 503);
            return;
        }

        $reply  = trim($resp['content'] ?? '');
        $tokens = (int) ($resp['tokens_used'] ?? 0);
        $usedModel = (string) ($resp['model'] ?? $model);

        // Persistieren (best-effort, Fehler nicht weiterreichen)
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

    private function buildSystemPrompt(string $waName, string $userName, string $role, string $page, string $pageContent): string
    {
        $roleLabel = $role === 'superadmin' ? 'SuperAdmin (Plattformbetreiber)' : 'Admin (Community-Inhaber)';

        $sys = "Du bist der KI-Assistent der Glulando-Plattform — einer KI-gesteuerten Affiliate-Community-SaaS.\n";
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
