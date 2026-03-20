<?php
/**
 * glulando.de — Funnel Phone Controller v1.0
 * Call-Script KI-Generierung, Call-Trigger, Call-Logs
 * Nutzt bestehende Telephony-Adapter (Retell/Vapi/Bland)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class FunnelPhoneController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /funnels/{id}/phone/logs */
    public function logs(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $logs = $this->db->query(
            "SELECT * FROM funnel_phone_logs WHERE funnel_id = ? ORDER BY created_at DESC LIMIT 50",
            [$funnel->id]
        );
        Response::success(['logs' => $logs, 'count' => count($logs)]);
    }

    /** POST /funnels/{id}/phone/generate-script — KI generiert Call-Script */
    public function generateScript(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->json();

        $niche = $input['niche'] ?? '';
        $offer = $input['offer'] ?? '';
        $price = $input['price'] ?? '';
        $provider = $input['provider'] ?? 'retell';

        $ai = new AiService();
        $prompt = "Erstelle ein KI-Telefon-Call-Script fuer einen Sales-Call.
Nische: {$niche}
Angebot: {$offer}
Preis: {$price}
Provider: {$provider}

Das Script soll:
1. Freundliche Begruessung (5 Sek)
2. Qualifizierungsfragen (3 Fragen, je 10 Sek)
3. Kurze Angebotsvorstellung (15 Sek)
4. CTA: Termin buchen oder Checkout-Link per SMS
5. Verabschiedung

Format: Einfacher Text, Absaetze mit Sprecheranweisungen in [Klammern].
Sprache: Deutsch, freundlich, professionell.
Max. 2 Minuten Gespraechsdauer.";

        try {
            $result = $ai->chat(
                'Du bist ein Sales-Call-Script-Experte. Erstelle natuerlich klingende Scripts.',
                [['role' => 'user', 'content' => $prompt]],
                '', $wid, 0.7, 1000
            );
            $script = trim($result['content'] ?? '');
            Response::success(['script' => $script, 'provider' => $provider]);
        } catch (\Throwable $e) {
            Response::error('Script-Generierung fehlgeschlagen.', 500);
        }
    }

    /** POST /funnels/{id}/phone/save-script — Script an Step speichern */
    public function saveScript(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $input = $this->json();
        $stepId = (int)($input['step_id'] ?? 0);
        $script = $input['script'] ?? '';
        $provider = $input['provider'] ?? 'retell';

        if ($stepId < 1) { Response::error('step_id erforderlich.', 422); }

        $this->db->execute(
            "UPDATE funnel_steps SET call_script = ?, phone_provider = ? WHERE id = ? AND funnel_id = ?",
            [$script, $provider, $stepId, $funnel->id]
        );
        Response::success(null, 'Script gespeichert.');
    }

    /** POST /funnels/{id}/phone/trigger — Call triggern */
    public function trigger(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->json();

        $stepId = (int)($input['step_id'] ?? 0);
        $leadEmail = $input['email'] ?? '';
        $leadPhone = $input['phone'] ?? '';

        if (empty($leadPhone)) { Response::error('Telefonnummer erforderlich.', 422); }

        $step = $this->db->queryOne(
            "SELECT * FROM funnel_steps WHERE id = ? AND funnel_id = ?",
            [$stepId, $funnel->id]
        );
        if (!$step) { Response::error('Step nicht gefunden.', 404); }

        $provider = $step->phone_provider ?? 'retell';

        // Log anlegen
        $logId = $this->db->insert(
            "INSERT INTO funnel_phone_logs (funnel_id, step_id, lead_email, lead_phone, provider, status)
             VALUES (?, ?, ?, ?, ?, 'scheduled')",
            [$funnel->id, $stepId, $leadEmail, $leadPhone, $provider]
        );

        // Adapter laden und Call starten
        try {
            $adapter = $this->getAdapter($provider, $wid);
            if (!$adapter) {
                $this->db->execute("UPDATE funnel_phone_logs SET status = 'failed' WHERE id = ?", [$logId]);
                Response::error("Provider {$provider} nicht konfiguriert.", 422);
                return;
            }

            $callId = $adapter->initiateCall($leadPhone, $step->call_script ?? '', [
                'funnel_id' => $funnel->id,
                'step_id'   => $stepId,
                'log_id'    => $logId,
            ]);

            $this->db->execute(
                "UPDATE funnel_phone_logs SET status = 'calling', call_id = ? WHERE id = ?",
                [$callId, $logId]
            );

            Response::success(['log_id' => $logId, 'call_id' => $callId, 'status' => 'calling']);
        } catch (\Throwable $e) {
            $this->db->execute("UPDATE funnel_phone_logs SET status = 'failed' WHERE id = ?", [$logId]);
            Response::error('Call fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /** GET /funnels/{id}/phone/stats */
    public function stats(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $stats = $this->db->queryOne(
            "SELECT 
                COUNT(*) as total_calls,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN qualified = 1 THEN 1 ELSE 0 END) as qualified,
                AVG(duration_seconds) as avg_duration
             FROM funnel_phone_logs WHERE funnel_id = ?",
            [$funnel->id]
        );
        Response::success(['stats' => $stats]);
    }

    // ─── Helpers ─────────────────────────────────────

    private function getAdapter(string $provider, int $wid): ?object
    {
        $adapterClass = match ($provider) {
            'retell' => \Glulando\Services\Adapters\RetellAdapter::class,
            'vapi'   => \Glulando\Services\Adapters\VapiAdapter::class,
            'bland'  => \Glulando\Services\Adapters\BlandAdapter::class,
            default  => null,
        };
        if (!$adapterClass) return null;
        try { return new $adapterClass($wid); } catch (\Throwable $e) { return null; }
    }

    private function loadFunnel(array $params): object
    {
        $id = (int)($params['id'] ?? 0);
        $webapp = $this->webapp();
        $f = $this->db->queryOne("SELECT * FROM funnels WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$f) { Response::error('Funnel nicht gefunden.', 404); exit; }
        return $f;
    }

    private function user(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(): object { $u = $this->user(); $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
