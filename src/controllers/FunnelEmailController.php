<?php
/**
 * glulando.de — Funnel Email Controller v1.0
 * Email-Sequenzen CRUD, KI-generierte Texte, Stats, Test-Mail
 * Nutzt bestehenden AutoresponderService fuer Provider-Anbindung
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\AutoresponderService;

class FunnelEmailController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /funnels/{id}/emails */
    public function list(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $emails = $this->db->query(
            "SELECT * FROM funnel_email_sequences WHERE funnel_id = ? ORDER BY delay_hours ASC",
            [$funnel->id]
        );
        Response::success(['emails' => array_map([$this, 'fmt'], $emails), 'count' => count($emails)]);
    }

    /** POST /funnels/{id}/emails */
    public function create(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $input = $this->json();

        $id = $this->db->insert(
            "INSERT INTO funnel_email_sequences (funnel_id, step_id, trigger_event, delay_hours, subject, body_html, body_text, autoresponder_action, autoresponder_value)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $funnel->id,
                $input['step_id'] ?? null,
                $input['trigger_event'] ?? 'optin',
                (int)($input['delay_hours'] ?? 0),
                $input['subject'] ?? '',
                $input['body_html'] ?? '',
                $input['body_text'] ?? '',
                $input['autoresponder_action'] ?? null,
                $input['autoresponder_value'] ?? null,
            ]
        );
        Response::success(['id' => $id], 'E-Mail hinzugefuegt.', 201);
    }

    /** PATCH /funnels/{id}/emails/{emailId} */
    public function update(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $emailId = (int)($params['emailId'] ?? 0);
        $email = $this->db->queryOne(
            "SELECT id FROM funnel_email_sequences WHERE id = ? AND funnel_id = ?",
            [$emailId, $funnel->id]
        );
        if (!$email) { Response::error('E-Mail nicht gefunden.', 404); }

        $input = $this->json();
        $allowed = ['step_id','trigger_event','delay_hours','subject','body_html','body_text','autoresponder_action','autoresponder_value','status'];
        $fields = []; $values = [];
        foreach ($allowed as $f) {
            if (!array_key_exists($f, $input)) continue;
            $fields[] = "{$f} = ?";
            $values[] = $input[$f];
        }
        if (empty($fields)) { Response::error('Keine Aenderungen.', 422); }

        $values[] = $emailId;
        $this->db->execute("UPDATE funnel_email_sequences SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        Response::success(null, 'E-Mail aktualisiert.');
    }

    /** DELETE /funnels/{id}/emails/{emailId} */
    public function delete(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $emailId = (int)($params['emailId'] ?? 0);
        $this->db->execute("DELETE FROM funnel_email_sequences WHERE id = ? AND funnel_id = ?", [$emailId, $funnel->id]);
        Response::success(null, 'E-Mail geloescht.');
    }

    /** POST /funnels/{id}/emails/generate — KI generiert Email-Serie */
    public function generate(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->json();
        $count = min((int)($input['count'] ?? 5), 10);
        $context = $input['context'] ?? '';
        $niche = $input['niche'] ?? '';
        $offer = $input['offer'] ?? '';

        $ai = new AiService();
        $prompt = "Erstelle eine E-Mail-Serie mit {$count} E-Mails fuer einen Marketing-Funnel.
Nische: {$niche}
Angebot: {$offer}
Kontext: {$context}

NUR JSON-Array zurueckgeben:
[{\"subject\":\"...\",\"body_text\":\"...\",\"delay_hours\":0,\"trigger_event\":\"optin\"}]

Regeln:
- Erste Mail: sofort (delay_hours=0), Willkommen + Mehrwert
- Folgemails: steigend (24h, 48h, 72h...)
- Letzte Mail: Verknappung / letzter CTA
- Alle Texte auf Deutsch, duzen, empathisch
- Betreffzeilen kurz + neugierig machend";

        try {
            $result = $ai->chat('E-Mail-Marketing-Experte. NUR JSON.', [['role' => 'user', 'content' => $prompt]], '', $wid, 0.8, 2000);
            $emails = $this->parseJson($result['content'] ?? '');

            if (!$emails || !is_array($emails)) {
                Response::error('KI konnte keine Mails generieren.', 500);
                return;
            }

            $ids = [];
            foreach ($emails as $e) {
                $id = $this->db->insert(
                    "INSERT INTO funnel_email_sequences (funnel_id, trigger_event, delay_hours, subject, body_text, body_html)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [
                        $funnel->id,
                        $e['trigger_event'] ?? 'optin',
                        (int)($e['delay_hours'] ?? 0),
                        $e['subject'] ?? 'Follow-up',
                        $e['body_text'] ?? '',
                        nl2br(htmlspecialchars($e['body_text'] ?? '')),
                    ]
                );
                $ids[] = $id;
            }

            Response::success(['count' => count($ids), 'ids' => $ids], "{$count} E-Mails generiert.");
        } catch (\Throwable $e) {
            Response::error('Generierung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /** POST /funnels/{id}/emails/{emailId}/optimize — KI optimiert Betreff */
    public function optimize(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $emailId = (int)($params['emailId'] ?? 0);
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $email = $this->db->queryOne(
            "SELECT * FROM funnel_email_sequences WHERE id = ? AND funnel_id = ?",
            [$emailId, $funnel->id]
        );
        if (!$email) { Response::error('E-Mail nicht gefunden.', 404); }

        $ai = new AiService();
        $prompt = "Aktuelle Betreffzeile: \"{$email->subject}\"\nMailinhalt: " . substr($email->body_text ?? '', 0, 300) .
            "\n\nGeneriere 3 bessere Betreffzeilen. NUR JSON-Array von Strings.";

        try {
            $result = $ai->chat('E-Mail-Betreff-Experte. NUR JSON.', [['role' => 'user', 'content' => $prompt]], '', $wid, 0.9, 200);
            $suggestions = $this->parseJson($result['content'] ?? '');
            Response::success(['suggestions' => $suggestions ?: []]);
        } catch (\Throwable $e) {
            Response::success(['suggestions' => []]);
        }
    }

    // ─── Helpers ─────────────────────────────────────

    private function fmt(object $e): array
    {
        return [
            'id' => $e->id, 'funnel_id' => $e->funnel_id, 'step_id' => $e->step_id,
            'trigger_event' => $e->trigger_event, 'delay_hours' => (int)$e->delay_hours,
            'subject' => $e->subject, 'body_html' => $e->body_html, 'body_text' => $e->body_text,
            'autoresponder_action' => $e->autoresponder_action,
            'autoresponder_value' => $e->autoresponder_value,
            'stats_sent' => (int)($e->stats_sent ?? 0),
            'stats_opened' => (int)($e->stats_opened ?? 0),
            'stats_clicked' => (int)($e->stats_clicked ?? 0),
            'status' => $e->status,
        ];
    }

    private function loadFunnel(array $params): object
    {
        $id = (int)($params['id'] ?? 0);
        $webapp = $this->webapp();
        $f = $this->db->queryOne("SELECT * FROM funnels WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$f) { Response::error('Funnel nicht gefunden.', 404); exit; }
        return $f;
    }

    private function parseJson(string $c): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($clean, true);
        if (!$p && preg_match('/[\[\{][\s\S]*[\]\}]/m', $clean, $m)) $p = json_decode($m[0], true);
        return $p;
    }

    private function user(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(): object { $u = $this->user(); $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
