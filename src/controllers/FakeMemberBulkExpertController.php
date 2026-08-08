<?php
/**
 * glulando.de - FakeMemberBulkExpertController v2.4
 * v2.4: FIX wid() Besitz-Pruefung - Tenant-Zugehoerigkeit zaehlt jetzt auch,
 *       nicht nur t.owner_user_id. Sonst fiel jeder Admin, der nicht selbst
 *       Tenant-Owner ist, immer auf die erste Webapp zurueck.
 * v2.3: FIX wid() - active_webapp_id (Community-Switcher) priorisiert ueber
 *       $GLOBALS['webapp_id'] (Subdomain). Fixt "10 aus Nische" Bulk-Generate
 *       wenn Admin auf einer Subdomain eine andere Community aktiv hat.
 * v2.2: Prompt erlaubt jetzt normale deutsche Umlaute (\u00e4/\u00f6/\u00fc/\u00df)
 *       + detaillierter Fehlerlog (warum KI fehlschlaegt)
 * v2.1: BUGFIX guessGender + avatar_style propagated
 * v2.0: + niche presets, + can_generate_images, + preferred_time, + portrait endpoint
 * v1.0: Initial bulk-generate-experts
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiServiceHelper;
use Glulando\Services\FakeMemberPortraitService;

class FakeMemberBulkExpertController
{
    private Database $db;
    private const MAX_EXPERTS = 10;
    private const DICEBEAR_STYLES = ['adventurer-neutral','avataaars-neutral','notionists-neutral','personas','lorelei-neutral','big-smile','micah'];
    private const VALID_TIMES = ['morning','afternoon','evening','mixed'];
    private const VALID_AVATAR_STYLES = ['dicebear','falai'];

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /api/admin/fake-members/bulk-generate-experts */
    public function bulkGenerate(): void
    {
        $wid = $this->wid();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $niche = trim(mb_substr($input['niche'] ?? '', 0, 400));
        if (!$niche || mb_strlen($niche) < 10) { Response::error('Nische zu kurz (min. 10 Zeichen).', 422); return; }

        $tone = in_array($input['tone'] ?? '', ['casual','professional','inspirational','fatherly','edgy'])
            ? $input['tone'] : 'professional';
        $useRag = (bool)($input['use_rag'] ?? true);
        $avatarStyle = in_array($input['avatar_style'] ?? '', self::VALID_AVATAR_STYLES)
            ? $input['avatar_style'] : 'dicebear';

        $existing = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM fake_community_members WHERE webapp_id = ? AND specialty IS NOT NULL",
            [$wid]
        );
        $existingCount = (int)($existing->cnt ?? 0);
        $freeSlots = self::MAX_EXPERTS - $existingCount;
        if ($freeSlots <= 0) {
            Response::error('Maximum 10 Experten erreicht. Entferne zuerst einen Experten.', 422);
            return;
        }

        $webapp = $this->db->queryOne("SELECT name, description FROM webapps WHERE id = ?", [$wid]);
        $comName = $webapp->name ?? 'Community';
        $comDesc = $webapp->description ?? '';

        $aiError = null;
        $experts = $this->generateExpertsConfig($wid, $niche, $tone, $comName, $comDesc, $freeSlots, $aiError);
        if (!$experts || !is_array($experts) || empty($experts)) {
            error_log("[BulkExpert] AI-Generierung fehlgeschlagen wid={$wid}: " . ($aiError ?: 'Leere Response'));
            Response::error('KI-Generierung fehlgeschlagen: ' . ($aiError ?: 'Keine Antwort von der KI. Bitte erneut versuchen.'), 500);
            return;
        }

        $storedStyle = $avatarStyle === 'falai' ? 'dicebear-pending-falai' : 'dicebear';

        $created = [];
        $errors = [];
        foreach ($experts as $idx => $e) {
            if ($idx >= $freeSlots) break;
            try {
                $id = $this->insertExpert($wid, $e, $tone, $useRag, $storedStyle);
                if ($id) $created[] = [
                    'id' => $id,
                    'name' => $e['display_name'] ?? '-',
                    'specialty' => $e['specialty'] ?? '-',
                    'needs_portrait' => ($avatarStyle === 'falai'),
                ];
            } catch (\Throwable $ex) {
                $errors[] = $ex->getMessage();
                error_log("[BulkExpert] Insert-Fehler wid={$wid}: " . $ex->getMessage());
            }
        }

        if (empty($created)) {
            Response::error('Konnte keine Experten speichern. ' . (empty($errors) ? '' : implode(' | ', $errors)), 500);
            return;
        }

        Response::success([
            'created' => $created,
            'created_count' => count($created),
            'requested_count' => count($experts),
            'errors' => $errors,
            'niche' => $niche,
            'avatar_style' => $avatarStyle,
            'webapp_id' => $wid,
        ], count($created) . ' KI-Experten erstellt.');
    }

    /** POST /api/admin/fake-members/agents/{id}/generate-portrait */
    public function generatePortrait(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $this->wid();
        $agent = $this->db->queryOne(
            "SELECT id, display_name, specialty, country FROM fake_community_members WHERE id = ? AND webapp_id = ? AND specialty IS NOT NULL",
            [$id, $wid]
        );
        if (!$agent) { Response::error('Experte nicht gefunden.', 404); return; }

        $gender = $this->guessGender($agent->display_name);
        $portrait = new FakeMemberPortraitService();
        $newAvatar = $portrait->generate($wid, $agent->display_name, $gender, $agent->country ?: 'DE', 'expert');

        if (!$newAvatar) {
            Response::error('Portrait-Generierung fehlgeschlagen. Pruefe fal.ai-Key und Credits.', 500);
            return;
        }

        $this->db->execute(
            "UPDATE fake_community_members SET avatar_url = ?, avatar_style = 'falai' WHERE id = ?",
            [$newAvatar, $id]
        );
        Response::success(['avatar_url' => $newAvatar], 'Portrait aktualisiert.');
    }

    /**
     * Generiert via KI eine Liste Experten-Configs.
     * v2.2: Prompt erlaubt jetzt Umlaute und gibt bei Fehler den Grund zurueck.
     */
    private function generateExpertsConfig(int $wid, string $niche, string $tone, string $com, string $desc, int $maxCount, ?string &$errOut = null): ?array
    {
        $count = min(self::MAX_EXPERTS, $maxCount);
        $system = 'Du bist Community-Strategie-Experte. Erstelle diverse KI-Experten-Profile fuer eine Nische. Antworte AUSSCHLIESSLICH mit validem JSON-Array. Nutze normale deutsche Schreibweise mit Umlauten (a, o, u, ss). KEIN Markdown, KEIN Codeblock.';

        $toneMap = [
            'casual' => 'locker, du-Form, emotional, humorvoll',
            'professional' => 'professionell, sachlich, praezise',
            'inspirational' => 'inspirierend, motivierend, visionaer',
            'fatherly' => 'vaeterlich, ruhig, weise, ermutigend',
            'edgy' => 'direkt, provokant, unbequem, polarisierend',
        ];
        $toneDesc = $toneMap[$tone] ?? $toneMap['professional'];

        $user = "Erstelle {$count} DIVERSE KI-Experten fuer diese Community:\n"
              . "Community: {$com}\n"
              . ($desc ? "Beschreibung: " . mb_substr($desc, 0, 300) . "\n" : '')
              . "Nische: {$niche}\n"
              . "Schreibstil aller Experten: {$toneDesc}\n\n"
              . "Regeln:\n"
              . "- Jeder Experte hat ein ANDERES Fachgebiet\n"
              . "- Mische Geschlechter realistisch (ca. 50/50)\n"
              . "- Realistische deutsche Vor- und Nachnamen\n"
              . "- WICHTIG: Nutze normale deutsche Umlaute in Texten (Ernaehrung -> Ernaehrung mit Umlaut, fuer -> mit Umlaut, usw.)\n"
              . "- Verteile preferred_time: ca. 1/3 morning, 1/3 afternoon, 1/3 evening\n"
              . "- Markiere ca. 40% mit can_generate_images=1 (visuelle Themen wie Design, Tutorials, Vorher-Nachher)\n\n"
              . "JSON-Array mit genau {$count} Objekten, jedes:\n"
              . '{"display_name":"Vor Nachname","specialty":"max 40 Zeichen","bio":"max 120 Zeichen","expertise_prompt":"800-1500 Zeichen: Rolle, 3-5 Frameworks, Verhalten","trigger_keywords":["10-15 deutsche keywords kleingeschrieben"],"frameworks":["3-5 Methoden"],"resource_links":[{"title":"Titel","url":"https://...","description":"kurz"}],"specialty_topics":["5-8 Unterthemen"],"preferred_time":"morning|afternoon|evening","can_generate_images":0}';

        try {
            $data = AiServiceHelper::callJson($wid, $system, $user, 0.8);
        } catch (\Throwable $e) {
            $errOut = 'KI-Call-Fehler: ' . $e->getMessage();
            return null;
        }

        if (!$data) { $errOut = 'Leere Antwort von der KI'; return null; }
        if (is_array($data) && isset($data[0])) return $data;
        if (isset($data['experts']) && is_array($data['experts'])) return $data['experts'];
        if (isset($data['data']) && is_array($data['data'])) return $data['data'];

        $errOut = 'KI-Antwort hat falsches Format (erwartetes JSON-Array)';
        return null;
    }

    private function insertExpert(int $wid, array $e, string $tone, bool $useRag, string $avatarStyle = 'dicebear'): ?int
    {
        $name = trim(mb_substr($e['display_name'] ?? '', 0, 100));
        $spec = trim(mb_substr($e['specialty'] ?? '', 0, 50));
        if (!$name || !$spec) return null;

        $seed = strtolower(str_replace(' ', '-', $name)) . '-' . rand(1000, 9999);
        $style = self::DICEBEAR_STYLES[array_rand(self::DICEBEAR_STYLES)];
        $avatar = "https://api.dicebear.com/9.x/{$style}/svg?seed={$seed}&size=128";

        $bio = trim(mb_substr($e['bio'] ?? "Experte fuer {$spec}", 0, 500));
        $prompt = trim(mb_substr($e['expertise_prompt'] ?? '', 0, 2000));
        if (!$prompt) {
            $prompt = "Du bist {$name}, Experte fuer {$spec}. Beantworte Member-Fragen praxisnah. Max 300 Zeichen. Deutsch.";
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

        $preferredTime = in_array($e['preferred_time'] ?? '', self::VALID_TIMES)
            ? $e['preferred_time'] : 'mixed';
        $canGenImg = !empty($e['can_generate_images']) ? 1 : 0;

        $this->db->execute(
            "INSERT INTO fake_community_members
             (webapp_id, display_name, avatar_url, avatar_style, persona_type, specialty, expertise_prompt,
              trigger_keywords, frameworks, resource_links, specialty_topics, writing_tone,
              can_analyze, can_strategize, peer_review_enabled, can_generate_images,
              agent_role, max_response_chars, bio, is_ai_agent, is_active, country, language, preferred_time)
             VALUES (?, ?, ?, ?, 'expert', ?, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, 'support_agent', 500, ?, 1, 1, 'DE', 'de', ?)",
            [
                $wid, $name, $avatar, $avatarStyle, $spec, $prompt,
                json_encode($kw, JSON_UNESCAPED_UNICODE),
                json_encode($frameworks, JSON_UNESCAPED_UNICODE),
                json_encode($links, JSON_UNESCAPED_UNICODE),
                json_encode($topics, JSON_UNESCAPED_UNICODE),
                $tone,
                $canGenImg,
                $bio,
                $preferredTime,
            ]
        );
        return (int)$this->db->lastInsertId();
    }

    private function guessGender(string $name): string
    {
        $first = strtolower(explode(' ', trim($name))[0] ?? '');
        if (!$first) return 'male';

        $female = ['anna','lisa','sarah','sara','julia','maria','lena','laura','nina','emma','mia','sophie','sophia','hannah','clara','eva','leonie','marie','katrin','kathrin','stefanie','stephanie','petra','sabine','andrea','claudia','martina','susanne','birgit','monika','anja','silke','tanja','jessica','nicole','sandra','michaela','christina','christine','katharina','heike','angelika','gabriele','gabi','ursula','ute','karin','daniela','simone','natalie','natalia','caroline','karolina','carolin','verena','kerstin','melanie','annika','annette','barbara','beate','bianca','brigitte','carmen','cornelia','doris','elena','elisabeth','franziska','helga','ines','inga','ingrid','iris','johanna','judith','kristin','kristina','larissa','lisa','lucia','magdalena','manuela','margarete','margit','marion','marlene','melina','nadine','nora','pauline','rebecca','regina','renate','ricarda','rita','rosa','rosalie','sabrina','selina','sibylle','silvia','sylvia','sonja','stella','svenja','thea','theresa','tina','valentina','victoria','viktoria','yvonne'];
        $maleExceptions = ['andreas','tobias','lukas','matthias','jonas','mathias','elias','silas','luca','niklas','nikolas','thomas','lars','marcus','markus','uwe','ole','bode','hagen','helge','thore','kolja','mike','frederike'];

        if (in_array($first, $female, true)) return 'female';
        if (in_array($first, $maleExceptions, true)) return 'male';

        $last = substr($first, -1);
        if ($last === 'a' || $last === 'e') return 'female';
        return 'male';
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        return $u;
    }

    /**
     * v2.4: Resolve webapp_id with correct priority:
     *   1. ?webapp_id= query param (explicit override)
     *   2. users.active_webapp_id (Community-Switcher)
     *   3. $GLOBALS['webapp_id'] (Subdomain default)
     *   4. First active webapp matching user's tenant (last fallback)
     * Zugriff gilt, wenn der User Tenant-Owner ist ODER zum selben Tenant gehoert.
     */
    private function wid(): int
    {
        $u = $this->auth();
        $uid = (int)$u->sub;
        $sa = ($u->role ?? '') === 'superadmin';

        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if (!$override) {
            $r = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($r && $r->active_webapp_id) $override = (int)$r->active_webapp_id;
        }
        if (!$override) {
            $override = (int)($GLOBALS['webapp_id'] ?? 0);
        }

        if ($override) {
            $w = $sa
                ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status='active'", [$override])
                : $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id=w.tenant_id WHERE w.id=? AND (t.owner_user_id=? OR w.tenant_id=(SELECT tenant_id FROM users WHERE id=?)) AND w.status='active'", [$override, $uid, $uid]);
            if ($w) return (int)$w->id;
        }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}
