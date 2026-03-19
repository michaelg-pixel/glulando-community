<?php
/**
 * glulando.de — Behavioral AI Controller v1.0
 * Admin-API: Regeln verwalten, Stats, Default-Seeding.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\BehavioralEngineService;

class BehavioralController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    private function wid(): int { return (int)($GLOBALS['webapp_id'] ?? 0); }

    /** GET /admin/behavioral/rules */
    public function list(array $params = []): void
    {
        $rules = $this->db->query(
            "SELECT * FROM ai_reaction_rules WHERE webapp_id = ? ORDER BY FIELD(category,'inactivity','course','community','credits','positive'), rule_key",
            [$this->wid()]
        );
        Response::success(['rules' => $rules]);
    }

    /** POST /admin/behavioral/seed — Default-Regeln erstellen */
    public function seed(array $params = []): void
    {
        $count = BehavioralEngineService::seedDefaults($this->wid());
        Response::success(['seeded' => $count], $count > 0 ? "{$count} Regeln erstellt" : 'Regeln existieren bereits');
    }

    /** PATCH /admin/behavioral/rules/{id} — Regel an/aus, Text ändern */
    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('Keine ID', 400); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $sets = []; $vals = [];

        foreach (['active','message_template','title','description','image_url','cooldown_hours'] as $f) {
            if (array_key_exists($f, $data)) {
                $sets[] = "`{$f}` = ?";
                $vals[] = $f === 'active' ? (int)$data[$f] : $data[$f];
            }
        }
        if (empty($sets)) { Response::error('Keine Aenderungen', 400); return; }

        $vals[] = $id; $vals[] = $this->wid();
        $this->db->execute(
            "UPDATE ai_reaction_rules SET " . implode(', ', $sets) . " WHERE id = ? AND webapp_id = ?",
            $vals
        );
        Response::success(null, 'Regel aktualisiert');
    }

    /** GET /admin/behavioral/stats */
    public function stats(array $params = []): void
    {
        $wid = $this->wid();
        $rules = $this->db->queryOne("SELECT COUNT(*) as c FROM ai_reaction_rules WHERE webapp_id = ? AND active = 1", [$wid]);
        $sent7d = $this->db->queryOne("SELECT COUNT(*) as c FROM behavioral_notifications_sent WHERE webapp_id = ? AND sent_at > DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        $sentTotal = $this->db->queryOne("SELECT COUNT(*) as c FROM behavioral_notifications_sent WHERE webapp_id = ?", [$wid]);

        $byType = $this->db->query(
            "SELECT action_type, COUNT(*) as cnt FROM behavioral_notifications_sent WHERE webapp_id = ? AND sent_at > DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY action_type",
            [$wid]
        );
        $byRule = $this->db->query(
            "SELECT rule_key, COUNT(*) as cnt FROM behavioral_notifications_sent WHERE webapp_id = ? AND sent_at > DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY rule_key ORDER BY cnt DESC LIMIT 5",
            [$wid]
        );

        Response::success([
            'active_rules' => (int)$rules->c,
            'sent_7d' => (int)$sent7d->c,
            'sent_total' => (int)$sentTotal->c,
            'by_type' => $byType,
            'by_rule' => $byRule,
        ]);
    }

    /** DELETE /admin/behavioral/rules/{id} */
    public function delete(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $this->db->execute("DELETE FROM ai_reaction_rules WHERE id = ? AND webapp_id = ?", [$id, $this->wid()]);
        Response::success(null, 'Regel geloescht');
    }
}
