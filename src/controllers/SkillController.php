<?php
/**
 * glulando.de — Custom Skill Controller
 * Admin erstellt Coaching-Skills fuer seinen KI-Agent.
 * FIX 07.03.2026: Router v2.3 compat (array $params)
 * UPD 14.03.2026: ★ LLM-basiertes Interview + SkillPromptHelper
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class SkillController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/skills */
    public function index(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $skills = $this->db->query(
            "SELECT * FROM custom_skills WHERE webapp_id = ? ORDER BY priority DESC, name ASC", [$wid]
        );
        $counts = $this->db->query(
            "SELECT category, COUNT(*) as cnt, SUM(active) as active_cnt
             FROM custom_skills WHERE webapp_id = ? GROUP BY category", [$wid]
        );
        Response::success(['skills' => $skills, 'count' => count($skills), 'by_category' => $counts]);
    }

    /** POST /admin/skills */
    public function create(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $d = json_decode(file_get_contents('php://input'), true);
        $name = trim($d['name'] ?? '');
        $instruction = trim($d['instruction'] ?? '');
        if (empty($name) || empty($instruction)) { Response::error('Name und Anweisung sind erforderlich.', 422); return; }
        $id = $this->db->insert(
            "INSERT INTO custom_skills (webapp_id, name, description, category, instruction, situation_hint, keywords, priority, source, active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)",
            [$wid, $name, $d['description'] ?? null, $d['category'] ?? 'execution', $instruction,
             $d['situation_hint'] ?? null, json_encode($d['keywords'] ?? []), $d['priority'] ?? 50, $d['source'] ?? 'manual']
        );
        Response::success(['id' => $id], 'Skill erstellt.', 201);
    }

    /** PATCH /admin/skills/{id} */
    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'];
        $d = json_decode(file_get_contents('php://input'), true);
        $skill = $this->db->queryOne("SELECT id FROM custom_skills WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$skill) { Response::error('Skill nicht gefunden.', 404); return; }
        $allowed = ['name','description','category','instruction','situation_hint','keywords','priority','active'];
        $updates = []; $vals = [];
        foreach ($d as $k => $v) {
            if (in_array($k, $allowed)) { $updates[] = "`{$k}` = ?"; $vals[] = $k === 'keywords' ? json_encode($v) : $v; }
        }
        if (empty($updates)) { Response::error('Keine Aenderungen.', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE custom_skills SET " . implode(', ', $updates) . " WHERE id = ?", $vals);
        Response::success(null, 'Skill aktualisiert.');
    }

    /** DELETE /admin/skills/{id} */
    public function delete(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'];
        $skill = $this->db->queryOne("SELECT id FROM custom_skills WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$skill) { Response::error('Skill nicht gefunden.', 404); return; }
        $this->db->execute("DELETE FROM custom_skills WHERE id = ?", [$id]);
        Response::success(null, 'Skill geloescht.');
    }

    /** PATCH /admin/skills/{id}/toggle */
    public function toggle(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'];
        $skill = $this->db->queryOne("SELECT id, active FROM custom_skills WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$skill) { Response::error('Skill nicht gefunden.', 404); return; }
        $newState = $skill->active ? 0 : 1;
        $this->db->execute("UPDATE custom_skills SET active = ? WHERE id = ?", [$newState, $id]);
        Response::success(['active' => (bool) $newState]);
    }

    /** GET /admin/skills/templates */
    public function templates(array $params = []): void
    {
        $niche = $_GET['niche'] ?? null;
        if ($niche) {
            $templates = $this->db->query("SELECT * FROM skill_templates WHERE niche = ? AND active = 1 ORDER BY category, name", [$niche]);
        } else {
            $templates = $this->db->query("SELECT * FROM skill_templates WHERE active = 1 ORDER BY niche, category, name");
        }
        $niches = $this->db->query("SELECT DISTINCT niche FROM skill_templates WHERE active = 1 ORDER BY niche");
        Response::success(['templates' => $templates, 'niches' => array_column($niches, 'niche')]);
    }

    /** POST /admin/skills/import */
    public function importTemplate(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $d = json_decode(file_get_contents('php://input'), true);
        $templateId = $d['template_id'] ?? 0;
        $tpl = $this->db->queryOne("SELECT * FROM skill_templates WHERE id = ? AND active = 1", [$templateId]);
        if (!$tpl) { Response::error('Vorlage nicht gefunden.', 404); return; }
        $id = $this->db->insert(
            "INSERT INTO custom_skills (webapp_id, name, category, instruction, situation_hint, keywords, priority, source, active)
             VALUES (?, ?, ?, ?, ?, ?, 50, 'template', 1)",
            [$wid, $d['name'] ?? $tpl->name, $tpl->category, $d['instruction'] ?? $tpl->instruction, $tpl->situation_hint, $tpl->keywords]
        );
        $this->db->execute("UPDATE skill_templates SET import_count = import_count + 1 WHERE id = ?", [$templateId]);
        Response::success(['id' => $id], 'Vorlage importiert.');
    }

    /** POST /admin/skills/interview — ★ Jetzt mit echtem LLM-Call */
    public function processInterview(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $d = json_decode(file_get_contents('php://input'), true);
        $answers = $d['answers'] ?? [];
        $niche = $d['niche'] ?? 'allgemein';
        if (empty($answers)) { Response::error('Keine Interview-Antworten.', 422); return; }

        $skills = $this->generateSkillsViaAI($answers, $niche, $wid);

        $created = [];
        foreach ($skills as $s) {
            $cat = $s['category'] ?? 'execution';
            $prio = match($cat) { 'boundaries' => 90, 'orientation' => 70, 'execution','motivation' => 60, 'recommendation' => 40, default => 50 };
            $id = $this->db->insert(
                "INSERT INTO custom_skills (webapp_id, name, category, instruction, situation_hint, keywords, priority, source, active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'interview', 1)",
                [$wid, $s['name'] ?? 'Skill', $cat, $s['instruction'] ?? '',
                 $s['situation_hint'] ?? null, json_encode($s['keywords'] ?? []), $s['priority'] ?? $prio]
            );
            $s['id'] = $id;
            $created[] = $s;
        }
        Response::success(['skills' => $created, 'count' => count($created)], count($created) . ' Skills erstellt.');
    }

    /** GET /admin/skills/analytics */
    public function analytics(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $topSkills = $this->db->query(
            "SELECT cs.id, cs.name, cs.category, COUNT(sa.id) as usage_count,
                    SUM(CASE WHEN sa.user_feedback='positive' THEN 1 ELSE 0 END) as positive,
                    SUM(CASE WHEN sa.user_feedback='negative' THEN 1 ELSE 0 END) as negative
             FROM custom_skills cs
             LEFT JOIN skill_activations sa ON sa.skill_id = cs.id AND sa.activated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             WHERE cs.webapp_id = ? GROUP BY cs.id ORDER BY usage_count DESC LIMIT 20", [$wid]);
        $total = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM skill_activations WHERE webapp_id = ? AND activated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$wid]);
        Response::success(['top_skills' => $topSkills, 'total_activations_30d' => (int)($total->cnt ?? 0)]);
    }

    /** GET /admin/skills/gaps */
    public function gaps(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $gaps = $this->db->query(
            "SELECT * FROM skill_gap_suggestions WHERE webapp_id = ? AND status IN ('new','shown')
             ORDER BY occurrence_count DESC LIMIT 10", [$wid]);
        $this->db->execute(
            "UPDATE skill_gap_suggestions SET status = 'shown' WHERE webapp_id = ? AND status = 'new'", [$wid]);
        Response::success(['gaps' => $gaps]);
    }

    /**
     * ★ KI-basierte Skill-Generierung aus Interview-Antworten.
     * Nutzt AiService fuer echte LLM-Analyse statt Keyword-Matching.
     * Fallback auf einfache Logik wenn AI-Call fehlschlaegt.
     */
    private function generateSkillsViaAI(array $answers, string $niche, int $wid): array
    {
        // Interview-Antworten als lesbaren Text formatieren
        $interviewText = "Nische: {$niche}\n\n";
        foreach ($answers as $a) {
            $q = $a['question'] ?? $a['key'] ?? '';
            $ans = $a['answer'] ?? '';
            if (!empty($ans)) $interviewText .= "Frage: {$q}\nAntwort: {$ans}\n\n";
        }

        $systemPrompt = 'Du bist ein Experte fuer KI-Coaching-Systeme. Analysiere die Interview-Antworten eines Coaches und erstelle daraus praezise Coaching-Skills.

WICHTIG — Regeln fuer Skills:
- Skills sind LEITPLANKEN, keine Skripte
- Jeder Skill in natuerlicher Sprache geschrieben
- Ein Skill beschreibt eine HALTUNG oder METHODE
- Nutze den Ton und die Wortwahl des Coaches
- Erstelle 8-12 Skills gut verteilt ueber alle Kategorien
- "boundaries" Skills IMMER dabei (Sicherheit!)

Antworte NUR als JSON-Array (kein Markdown, kein Text drumherum):
[{"name": "Kurzname max 60 Zeichen",
  "category": "orientation|execution|motivation|boundaries|recommendation|knowledge_rules",
  "instruction": "Die eigentliche Anweisung in natuerlicher Sprache, 1-3 Saetze",
  "situation_hint": "Wann dieser Skill aktiv werden soll",
  "keywords": ["keyword1", "keyword2"]}]';

        try {
            $ai = new AiService();
            $r = $ai->chat(
                $systemPrompt,
                [['role' => 'user', 'content' => $interviewText]],
                '',
                $wid,
                0.7,
                3000
            );

            $content = $r['content'] ?? '';
            // JSON parsen
            $content = preg_replace('/^```(?:json)?\s*/m', '', trim($content));
            $content = preg_replace('/\s*```$/m', '', $content);
            $parsed = json_decode($content, true);

            if (!$parsed && preg_match('/\[[\s\S]*\]/m', $content, $m)) {
                $parsed = json_decode($m[0], true);
            }

            if (is_array($parsed) && count($parsed) >= 3) {
                // Validierung: Nur gueltige Kategorien und nicht-leere Instructions
                $valid = ['orientation','execution','motivation','boundaries','recommendation','knowledge_rules'];
                return array_values(array_filter($parsed, function($s) use ($valid) {
                    return !empty($s['name']) && !empty($s['instruction'])
                        && in_array($s['category'] ?? '', $valid);
                }));
            }
        } catch (\Throwable $e) {
            error_log("[SkillController] AI interview failed: " . $e->getMessage());
        }

        // Fallback: einfache Logik wenn AI fehlschlaegt
        return $this->generateSkillsFallback($answers, $niche);
    }

    /** Fallback ohne AI (alte Logik) */
    private function generateSkillsFallback(array $answers, string $niche): array
    {
        $skills = [];
        $skills[] = [
            'name' => 'Ehrlichkeit bei Grenzen', 'category' => 'boundaries', 'priority' => 90,
            'instruction' => 'Wenn du eine Frage nicht sicher beantworten kannst, sag das ehrlich.',
            'situation_hint' => 'Immer aktiv', 'keywords' => ['unsicher','grenze'],
        ];

        $templates = $this->db->query("SELECT * FROM skill_templates WHERE niche = ? AND active = 1", [$niche]);
        foreach ($templates as $t) {
            $skills[] = [
                'name' => $t->name, 'category' => $t->category,
                'priority' => $t->category === 'boundaries' ? 90 : 50,
                'instruction' => $t->instruction, 'situation_hint' => $t->situation_hint,
                'keywords' => json_decode($t->keywords ?: '[]', true),
            ];
        }

        foreach ($answers as $a) {
            $q = $a['question'] ?? ''; $ans = $a['answer'] ?? '';
            if (empty($ans)) continue;
            if (stripos($q, 'niemals') !== false || stripos($q, 'grenzen') !== false || stripos($q, 'NIEMALS') !== false) {
                $skills[] = ['name' => 'Grenze: ' . mb_substr($ans, 0, 60), 'category' => 'boundaries', 'priority' => 90, 'instruction' => $ans, 'situation_hint' => 'Immer beachten', 'keywords' => []];
            }
            if (stripos($q, 'motivier') !== false || stripos($q, 'Rückschläge') !== false) {
                $skills[] = ['name' => 'Motivations-Stil', 'category' => 'motivation', 'priority' => 60, 'instruction' => $ans, 'situation_hint' => 'Bei Frust oder Demotivation', 'keywords' => ['frustriert','aufgeben']];
            }
        }
        return $skills;
    }
}
