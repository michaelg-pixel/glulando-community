<?php
/**
 * glulando.de — FakeMemberBulkExpertController v1.0
 * Generates up to 10 KI experts in one call based on a niche input.
 * Each expert gets: name, specialty, bio, expertise_prompt, trigger_keywords,
 * frameworks, resource_links, specialty_topics, writing_tone.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiServiceHelper;

class FakeMemberBulkExpertController
{
    private Database $db;
    private const MAX_EXPERTS = 10;
    private const DICEBEAR_STYLES = ['adventurer-neutral','avataaars-neutral','notionists-neutral','personas','lorelei-neutral','big-smile','micah'];

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /api/admin/fake-members/bulk-generate-experts */
    public function bulkGenerate(): void
    {
        $wid = $this->wid();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $niche = trim(mb_substr($input['niche'] ?? '', 0, 200));
        if (!$niche) { Response::error('Nische erforderlich.', 422); return; }

        $tone = in_array($input['tone'] ?? '', ['casual','professional','inspirational','fatherly','edgy'])
            ? $input['tone'] : 'professional';
        $useRag = (bool)($input['use_rag'] ?? true);

        // Check free slots
        $existing = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM fake_community_members WHERE webapp_id = ? AND specialty IS NOT NULL",
            [$wid]
        );
        $existingCount = (int)($existing->cnt ?? 0);
        $freeSlots = self::MAX_EXPERTS - $existingCount;
        if ($freeSlots <= 0) {
            Response::error('Maximum 10 Experten erreicht. Entferne zuerst Experten.', 422);
            return;
        }

        $webapp = $this->db->queryOne("SELECT name, description FROM webapps WHERE id = ?", [$wid]);
        $comName = $webapp->name ?? 'Community';
        $comDesc = $webapp->description ?? '';

        // Generate experts via AI
        $experts = $this->generateExpertsConfig($wid, $niche, $tone, $comName, $comDesc, $freeSlots);
        if (!$experts || !is_array($experts) || empty($experts)) {
            Response::error('KI-Generierung fehlgeschlagen. Bitte erneut versuchen.', 500);
            return;
        }

        $created = [];
        $errors = [];
        foreach ($experts as $idx => $e) {
            if ($idx >= $freeSlots) break;
            try {
                $id = $this->insertExpert($wid, $e, $tone, $useRag);
                if ($id) $created[] = ['id' => $id, 'name' => $e['display_name'] ?? '—', 'specialty' => $e['specialty'] ?? '—'];
            } catch (\Throwable $ex) {
                $errors[] = $ex->getMessage();
            }
        }

        Response::success([
            'created' => $created,
            'created_count' => count($created),
            'requested_count' => count($experts),
            'errors' => $errors,
            'niche' => $niche,
        ], count($created) . ' KI-Experten erstellt.');
    }

    private function generateExpertsConfig(int $wid, string $niche, string $tone, string $com, string $desc, int $maxCount): ?array
    {
        $count = min(self::MAX_EXPERTS, $maxCount);
        $system = 'Du bist Community-Strategie-Experte. Erstelle diverse KI-Experten-Profile fuer eine Nische. Antworte AUSSCHLIESSLICH mit validem JSON (array), kein Markdown, kein Text drumherum. KEINE Umlaute - nutze ae/oe/ue/ss.';

        $toneMap = [
            'casual' => 'locker, du-Form, emotional, humorvoll',
            'professional' => 'professionell, sachlich, praezise',
            'inspirational' => 'inspirierend, motivierend, visionaer',
            'fatherly' => 'vaeterlich, ruhig, weise, ermutigend',
            'edgy' => 'direkt, provokant, unbequem, polarisierend',
        ];
        $toneDesc = $toneMap[$tone] ?? $toneMap['professional'];

        $user = "Erstelle {$count} DIVERSE KI-Experten fuer eine Community:\n"
              . "Community: {$com}\n"
              . ($desc ? "Beschreibung: " . mb_substr($desc, 0, 300) . "\n" : '')
              . "Nische: {$niche}\n"
              . "Schreibstil: {$toneDesc}\n\n"
              . "Jeder Experte muss ein ANDERES Fachgebiet innerhalb der Nische haben. Mische Geschlechter und Namen realistisch.\n\n"
              . "Antworte als JSON-Array mit genau {$count} Objekten, jedes Objekt:\n"
              . '{"display_name":"Vor- und Nachname","specialty":"Kurzes Fachgebiet max 40 Zeichen","bio":"Kurze Bio max 120 Zeichen","expertise_prompt":"System-Prompt 800-1500 Zeichen: Rolle, 3-5 Frameworks, Verhaltensregeln, Ton","trigger_keywords":["10-15 deutsche Keywords kleingeschrieben"],"frameworks":["3-5 konkrete Methoden/Strategien die dieser Experte beherrscht"],"resource_links":[{"title":"Ressourcen-Titel","url":"https://...","description":"Kurzbeschreibung"}],"specialty_topics":["5-8 Unterthemen"]}';

        try {
            $data = AiServiceHelper::callJson($wid, $system, $user, 0.8);
        } catch (\Throwable $e) {
            return null;
        }

        // Response can be array directly OR object with "experts" key
        if (isset($data[0])) return $data;
        if (isset($data['experts']) && is_array($data['experts'])) return $data['experts'];
        if (isset($data['data']) && is_array($data['data'])) return $data['data'];
        return null;
    }

    private function insertExpert(int $wid, array $e, string $tone, bool $useRag): ?int
    {
        $name = trim(mb_substr($e['display_name'] ?? '', 0, 100));
        $spec = trim(mb_substr($e['specialty'] ?? '', 0, 50));
        if (!$name || !$spec) return null;

        // Avatar via DiceBear (SVG, free)
        $seed = strtolower(str_replace(' ', '-', $name)) . '-' . rand(1000, 9999);
        $style = self::DICEBEAR_STYLES[array_rand(self::DICEBEAR_STYLES)];
        $avatar = "https://api.dicebear.com/9.x/{$style}/svg?seed={$seed}&size=128";

        $bio = trim(mb_substr($e['bio'] ?? "Experte fuer {$spec}", 0, 500));
        $prompt = trim(mb_substr($e['expertise_prompt'] ?? '', 0, 2000));
        if (!$prompt) {
            $prompt = "Du bist {$name}, Experte fuer {$spec}. Beantworte Member-Fragen praxisnah und empathisch. Max 300 Zeichen. Deutsch.";
        }

        $kw = is_array($e['trigger_keywords'] ?? null)
            ? array_values(array_filter(array_map(function($k){ return mb_strtolower(trim((string)$k)); }, $e['trigger_keywords'])))
            : [mb_strtolower($spec), 'tipps', 'hilfe', 'frage'];
        $kw = array_slice($kw, 0, 20);

        $frameworks = is_array($e['frameworks'] ?? null) ? array_slice(array_values($e['frameworks']), 0, 10) : [];
        $topics = is_array($e['specialty_topics'] ?? null) ? array_slice(array_values($e['specialty_topics']), 0, 15) : [];

        $links = [];
        if (is_array($e['resource_links'] ?? null)) {
            foreach ($e['resource_links'] as $l) {
                if (!is_array($l)) continue;
                $url = trim((string)($l['url'] ?? ''));
                if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) continue;
                $links[] = [
                    'title' => trim(mb_substr((string)($l['title'] ?? $url), 0, 100)),
                    'url' => $url,
                    'description' => trim(mb_substr((string)($l['description'] ?? ''), 0, 200)),
                ];
                if (count($links) >= 10) break;
            }
        }

        $this->db->execute(
            "INSERT INTO fake_community_members
             (webapp_id, display_name, avatar_url, persona_type, specialty, expertise_prompt,
              trigger_keywords, frameworks, resource_links, specialty_topics, writing_tone,
              can_analyze, can_strategize, peer_review_enabled,
              agent_role, max_response_chars, bio, is_ai_agent, is_active, country, language)
             VALUES (?, ?, ?, 'expert', ?, ?, ?, ?, ?, ?, ?, 1, 1, 1, 'support_agent', 500, ?, 1, 1, 'DE', 'de')",
            [
                $wid, $name, $avatar, $spec, $prompt,
                json_encode($kw, JSON_UNESCAPED_UNICODE),
                json_encode($frameworks, JSON_UNESCAPED_UNICODE),
                json_encode($links, JSON_UNESCAPED_UNICODE),
                json_encode($topics, JSON_UNESCAPED_UNICODE),
                $tone,
                $bio,
            ]
        );
        return (int)$this->db->lastInsertId();
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        return $u;
    }

    private function wid(): int
    {
        $u = $this->auth();
        $uid = (int)$u->sub;
        $sa = ($u->role ?? '') === 'superadmin';
        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : ((int)($GLOBALS['webapp_id'] ?? 0));
        if (!$override) {
            $r = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($r && $r->active_webapp_id) $override = (int)$r->active_webapp_id;
        }
        if ($override) {
            $w = $sa
                ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status='active'", [$override])
                : $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id=w.tenant_id WHERE w.id=? AND t.owner_user_id=? AND w.status='active'", [$override, $uid]);
            if ($w) return (int)$w->id;
        }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}
