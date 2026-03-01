<?php
/**
 * glulando.de — Custom Skill Controller
 * Admin erstellt Coaching-Skills fuer seinen KI-Agent.
 *
 * Endpunkte:
 * - GET    /admin/skills           → Alle Skills der WebApp
 * - POST   /admin/skills           → Skill manuell erstellen
 * - PATCH  /admin/skills/{id}      → Skill bearbeiten
 * - DELETE /admin/skills/{id}      → Skill loeschen
 * - PATCH  /admin/skills/{id}/toggle → Aktivieren/Deaktivieren
 * - GET    /admin/skills/templates → Vorlagen-Bibliothek
 * - POST   /admin/skills/import    → Vorlage importieren
 * - POST   /admin/skills/interview → Interview-Antworten verarbeiten
 * - GET    /admin/skills/analytics → Skill-Nutzungsstatistiken
 * - GET    /admin/skills/gaps      → Skill-Luecken Vorschlaege
 *
 * REGEL: < 400 Zeilen!
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SkillController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/skills */
    public function index(): void
    {
        $wid = $GLOBALS['webapp_id'];
        $skills = $this->db->query(
            "SELECT * FROM custom_skills WHERE webapp_id = ? ORDER BY priority DESC, name ASC",
            [$wid]
        );
        $counts = $this->db->query(
            "SELECT category, COUNT(*) as cnt, SUM(active) as active_cnt
             FROM custom_skills WHERE webapp_id = ? GROUP BY category",
            [$wid]
        );

        Response::success([
            'skills' => $skills,
            'count'  => count($skills),
            'by_category' => $counts,
        ]);
    }

    /** POST /admin/skills */
    public function create(): void
    {
        $wid = $GLOBALS['webapp_id'];
        $d = json_decode(file_get_contents('php://input'), true);

        $name = trim($d['name'] ?? '');
        $instruction = trim($d['instruction'] ?? '');
        if (empty($name) || empty($instruction)) {
            Response::error('Name und Anweisung sind erforderlich.', 422); return;
        }

        $id = $this->db->insert(
            "INSERT INTO custom_skills (webapp_id, name, description, category, instruction,
             situation_hint, keywords, priority, source, active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)",
            [
                $wid, $name, $d['description'] ?? null,
                $d['category'] ?? 'execution', $instruction,
                $d['situation_hint'] ?? null,
                json_encode($d['keywords'] ?? []),
                $d['priority'] ?? 50, $d['source'] ?? 'manual',
            ]
        );

        Response::success(['id' => $id], 'Skill erstellt.', 201);
    }

    /** PATCH /admin/skills/{id} */
    public function update(int $id): void
    {
        $wid = $GLOBALS['webapp_id'];
        $d = json_decode(file_get_contents('php://input'), true);

        $skill = $this->db->queryOne("SELECT id FROM custom_skills WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$skill) { Response::error('Skill nicht gefunden.', 404); return; }

        $allowed = ['name','description','category','instruction','situation_hint','keywords','priority','active'];
        $updates = []; $params = [];
        foreach ($d as $k => $v) {
            if (in_array($k, $allowed)) {
                $updates[] = "`{$k}` = ?";
                $params[] = $k === 'keywords' ? json_encode($v) : $v;
            }
        }
        if (empty($updates)) { Response::error('Keine Aenderungen.', 422); return; }
        $params[] = $id;
        $this->db->execute("UPDATE custom_skills SET " . implode(', ', $updates) . " WHERE id = ?", $params);
        Response::success(null, 'Skill aktualisiert.');
    }

    /** DELETE /admin/skills/{id} */
    public function delete(int $id): void
    {
        $wid = $GLOBALS['webapp_id'];
        $skill = $this->db->queryOne("SELECT id FROM custom_skills WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$skill) { Response::error('Skill nicht gefunden.', 404); return; }
        $this->db->execute("DELETE FROM custom_skills WHERE id = ?", [$id]);
        Response::success(null, 'Skill geloescht.');
    }

    /** PATCH /admin/skills/{id}/toggle */
    public function toggle(int $id): void
    {
        $wid = $GLOBALS['webapp_id'];
        $skill = $this->db->queryOne("SELECT id, active FROM custom_skills WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$skill) { Response::error('Skill nicht gefunden.', 404); return; }
        $newState = $skill->active ? 0 : 1;
        $this->db->execute("UPDATE custom_skills SET active = ? WHERE id = ?", [$newState, $id]);
        Response::success(['active' => (bool) $newState]);
    }

    /** GET /admin/skills/templates */
    public function templates(): void
    {
        $niche = $_GET['niche'] ?? null;
        if ($niche) {
            $templates = $this->db->query(
                "SELECT * FROM skill_templates WHERE niche = ? AND active = 1 ORDER BY category, name", [$niche]
            );
        } else {
            $templates = $this->db->query(
                "SELECT * FROM skill_templates WHERE active = 1 ORDER BY niche, category, name"
            );
        }
        $niches = $this->db->query("SELECT DISTINCT niche FROM skill_templates WHERE active = 1 ORDER BY niche");
        Response::success(['templates' => $templates, 'niches' => array_column($niches, 'niche')]);
    }

    /** POST /admin/skills/import — Vorlage importieren und anpassen */
    public function importTemplate(): void
    {
        $wid = $GLOBALS['webapp_id'];
        $d = json_decode(file_get_contents('php://input'), true);
        $templateId = $d['template_id'] ?? 0;

        $tpl = $this->db->queryOne("SELECT * FROM skill_templates WHERE id = ? AND active = 1", [$templateId]);
        if (!$tpl) { Response::error('Vorlage nicht gefunden.', 404); return; }

        $id = $this->db->insert(
            "INSERT INTO custom_skills (webapp_id, name, category, instruction, situation_hint, keywords, priority, source, active)
             VALUES (?, ?, ?, ?, ?, ?, 50, 'template', 1)",
            [$wid, $d['name'] ?? $tpl->name, $tpl->category,
             $d['instruction'] ?? $tpl->instruction,
             $tpl->situation_hint, $tpl->keywords]
        );
        $this->db->execute("UPDATE skill_templates SET import_count = import_count + 1 WHERE id = ?", [$templateId]);
        Response::success(['id' => $id], 'Vorlage importiert.');
    }

    /** POST /admin/skills/interview — KI-Interview verarbeiten */
    public function processInterview(): void
    {
        $wid = $GLOBALS['webapp_id'];
        $d = json_decode(file_get_contents('php://input'), true);
        $answers = $d['answers'] ?? [];
        $niche = $d['niche'] ?? 'allgemein';

        if (empty($answers)) { Response::error('Keine Interview-Antworten.', 422); return; }

        // Skills generieren basierend auf Interview-Antworten
        $skills = $this->generateSkillsFromInterview($answers, $niche);

        // In DB speichern
        $created = [];
        foreach ($skills as $s) {
            $id = $this->db->insert(
                "INSERT INTO custom_skills (webapp_id, name, category, instruction, situation_hint, keywords, priority, source, active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'interview', 1)",
                [$wid, $s['name'], $s['category'], $s['instruction'],
                 $s['situation_hint'] ?? null, json_encode($s['keywords'] ?? []),
                 $s['priority'] ?? 50]
            );
            $s['id'] = $id;
            $created[] = $s;
        }

        Response::success(['skills' => $created, 'count' => count($created)], count($created) . ' Skills erstellt.');
    }

    /** GET /admin/skills/analytics */
    public function analytics(): void
    {
        $wid = $GLOBALS['webapp_id'];
        $topSkills = $this->db->query(
            "SELECT cs.id, cs.name, cs.category,
                    COUNT(sa.id) as usage_count,
                    SUM(CASE WHEN sa.user_feedback='positive' THEN 1 ELSE 0 END) as positive,
                    SUM(CASE WHEN sa.user_feedback='negative' THEN 1 ELSE 0 END) as negative
             FROM custom_skills cs
             LEFT JOIN skill_activations sa ON sa.skill_id = cs.id AND sa.activated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             WHERE cs.webapp_id = ?
             GROUP BY cs.id ORDER BY usage_count DESC LIMIT 20", [$wid]);

        $total = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM skill_activations WHERE webapp_id = ? AND activated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$wid]);

        Response::success(['top_skills' => $topSkills, 'total_activations_30d' => (int)($total->cnt ?? 0)]);
    }

    /** GET /admin/skills/gaps */
    public function gaps(): void
    {
        $wid = $GLOBALS['webapp_id'];
        $gaps = $this->db->query(
            "SELECT * FROM skill_gap_suggestions WHERE webapp_id = ? AND status IN ('new','shown')
             ORDER BY occurrence_count DESC LIMIT 10", [$wid]);
        $this->db->execute(
            "UPDATE skill_gap_suggestions SET status = 'shown' WHERE webapp_id = ? AND status = 'new'", [$wid]);
        Response::success(['gaps' => $gaps]);
    }

    /** Interview → Skills (ohne externe KI, regelbasiert als Fallback) */
    private function generateSkillsFromInterview(array $answers, string $niche): array
    {
        $skills = [];

        // Boundaries (immer dabei)
        $skills[] = [
            'name' => 'Ehrlichkeit bei Grenzen',
            'category' => 'boundaries', 'priority' => 90,
            'instruction' => 'Wenn du eine Frage nicht sicher beantworten kannst, sag das ehrlich. Biete an, die Frage fuer die naechste Session zu notieren.',
            'situation_hint' => 'Immer aktiv',
            'keywords' => ['unsicher','weiss nicht','grenze'],
        ];

        // Niche-spezifische Vorlagen laden
        $templates = $this->db->query(
            "SELECT * FROM skill_templates WHERE niche = ? AND active = 1", [$niche]);
        foreach ($templates as $t) {
            $skills[] = [
                'name' => $t->name, 'category' => $t->category,
                'priority' => $t->category === 'boundaries' ? 90 : ($t->category === 'orientation' ? 70 : 50),
                'instruction' => $t->instruction,
                'situation_hint' => $t->situation_hint,
                'keywords' => json_decode($t->keywords ?: '[]', true),
            ];
        }

        // Aus Interview-Antworten zusaetzliche Skills ableiten
        foreach ($answers as $a) {
            $q = $a['question'] ?? '';
            $ans = $a['answer'] ?? '';
            if (empty($ans)) continue;

            if (stripos($q, 'absolut nicht') !== false || stripos($q, 'grenzen') !== false || stripos($q, 'niemals') !== false) {
                $skills[] = [
                    'name' => 'Grenze: ' . mb_substr($ans, 0, 80),
                    'category' => 'boundaries', 'priority' => 90,
                    'instruction' => $ans,
                    'situation_hint' => 'Immer beachten',
                    'keywords' => [],
                ];
            }
            if (stripos($q, 'motivier') !== false || stripos($q, 'aufmunter') !== false) {
                $skills[] = [
                    'name' => 'Motivations-Stil',
                    'category' => 'motivation', 'priority' => 60,
                    'instruction' => $ans,
                    'situation_hint' => 'Bei Rueckschlaegen oder Demotivation',
                    'keywords' => ['frustriert','aufgeben','motivation'],
                ];
            }
        }

        return $skills;
    }
}
