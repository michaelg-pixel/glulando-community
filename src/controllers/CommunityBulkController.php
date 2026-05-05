<?php
/**
 * glulando — Community Bulk Controller v2.8
 * v2.8 05.05.2026: SLOT-SCHUTZ. auth() jetzt nur noch SuperAdmin
 *      (role=superadmin oder tenant_id=1). Normale Admins koennen den
 *      Slot-basierten Quota-Schutz nicht mehr umgehen, indem sie ueber
 *      diesen Bulk-Generator beliebig viele Communities anlegen.
 *      → Bulk-Generator ist ein Plattform-Tool fuer Michael, kein
 *      Kunden-Feature. Normale Admins muessen den +Button nutzen
 *      (CommunityAdditionalController, mit Slot-Verbrauch).
 * v2.7: + Auto-Bunny-Provisioning (Phase 2)
 * v2.6: Kulturell spezifische Country-Prompts
 * v2.5: Englisch-L\u{00e4}nderauswahl
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\BunnyProvisionService;

class CommunityBulkController
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * v2.8: SuperAdmin-only. role=superadmin ODER tenant_id=1.
     * Normale Admins erhalten 403 mit Hinweis auf den +Button.
     */
    private function auth(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) {
            Response::error('Authentifizierung erforderlich', 401);
            exit;
        }
        $isSuper = (($user->role ?? '') === 'superadmin') || ((int)($user->tid ?? 0) === 1);
        if (!$isSuper) {
            Response::error("Bulk-Generator ist nur f\u{00fc}r Plattform-Owner. F\u{00fc}r weitere Communities nutze bitte den +Button (Slot-basiert).", 403);
            exit;
        }
    }

    private function getUserId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user) {
            if (!empty($user->id))  return (int)$user->id;
            if (!empty($user->sub)) return (int)$user->sub;
        }
        return 0;
    }

    public static function countryPrompt(string $code): string
    {
        $map = [
            'us' => "TARGET MARKET: United States\n"
                . "- Coach names: American names (e.g. Brandon Miller, Ashley Thompson)\n"
                . "- Hot markets: personal finance, real estate investing, side hustles, health/weight loss, career coaching, stock trading, e-commerce, self-improvement, parenting, credit repair\n"
                . "- Pricing: USD, high willingness to pay (\$97-\$997), subscription culture\n"
                . "- Culture: hustle mentality, self-made success stories, certifications matter\n",
            'gb' => "TARGET MARKET: United Kingdom\n"
                . "- Coach names: British names (e.g. Oliver Whitfield, Charlotte Pemberton)\n"
                . "- Hot markets: property investment, NHS alternative health, career transitions, financial independence (FIRE), gardening/allotment, small business, dog training, baking/food business\n"
                . "- Pricing: GBP, moderate spending (\u{00a3}47-\u{00a3}497), value-conscious buyers\n"
                . "- Culture: understated expertise, practical advice, work-life balance focus\n",
            'ca' => "TARGET MARKET: Canada\n"
                . "- Coach names: Canadian names (e.g. Tyler Mackenzie, Samantha Leblanc)\n"
                . "- Hot markets: real estate (Vancouver/Toronto), immigration coaching, outdoor lifestyle, French-English bilingual business, small business grants, winter wellness, remote work\n"
                . "- Pricing: CAD, moderate-high spending (\$79-\$697 CAD)\n"
                . "- Culture: multicultural, polite/inclusive tone, nature-connected, practical\n",
            'au' => "TARGET MARKET: Australia\n"
                . "- Coach names: Australian names (e.g. Lachlan O'Brien, Tahlia Jenkins)\n"
                . "- Hot markets: property investment, mining/trades career, surf/outdoor lifestyle, small business, mental health, fitness, agriculture tech, travel business, sun safety/skin care\n"
                . "- Pricing: AUD, high spending (\$97-\$797 AUD), lifestyle-oriented\n"
                . "- Culture: laid-back but results-driven, mate culture, outdoor lifestyle, practical\n",
            'in' => "TARGET MARKET: India\n"
                . "- Coach names: Indian names (e.g. Rajesh Sharma, Priya Krishnamurthy, Amit Patel, Sneha Iyer)\n"
                . "- Hot markets: competitive exam prep (UPSC/CAT/GATE/JEE), stock market/mutual funds, IT skills (coding, data science, cloud), spoken English, government job prep, digital marketing, matrimony/relationship, Ayurveda/yoga philosophy, startup ecosystem, freelancing for global clients\n"
                . "- AVOID: weight loss/dieting, luxury lifestyle, expensive hobbies — these have LOW demand in India\n"
                . "- Pricing: INR, price-sensitive market (\u{20b9}499-\u{20b9}9999), value for money critical\n"
                . "- Culture: education-obsessed, family-oriented, certification/degree matters, mobile-first, aspirational middle class, English as career advantage\n",
            'ie' => "TARGET MARKET: Ireland\n"
                . "- Coach names: Irish names (e.g. Ciaran Murphy, Siobhan O'Sullivan, Padraig Byrne)\n"
                . "- Hot markets: tech sector skills (Dublin tech hub), property/housing crisis solutions, pub/hospitality business, GAA coaching theory, EU business expansion, sustainable farming, creative arts, mental health/wellbeing, remote work from rural Ireland\n"
                . "- Pricing: EUR, moderate spending (\u{20ac}67-\u{20ac}497)\n"
                . "- Culture: community-driven, storytelling tradition, craic/humor appreciated, close-knit networks, strong diaspora connections\n",
        ];
        return $map[$code] ?? '';
    }

    // POST /admin/communities/bulk-generate
    public function bulkGenerate(array $params = []): void
    {
        $this->auth();
        $wid = (int)($GLOBALS['webapp_id'] ?? 1);
        $d   = json_decode(file_get_contents('php://input'), true) ?: [];

        $niche = trim($d['niche'] ?? '');
        $count = max(3, min(100, (int)($d['count'] ?? 10)));
        $lang  = in_array($d['language'] ?? '', ['de','en']) ? $d['language'] : 'de';

        if (empty($niche)) { Response::error('Nische erforderlich', 422); return; }

        $langLabel = $lang === 'en' ? 'English' : 'Deutsch';
        $countryCtx = ($lang === 'en') ? self::countryPrompt($d['country'] ?? '') : '';

        $system = 'You are an expert community strategist. Respond ONLY with a JSON array.';

        $prompt = <<<PROMPT
Generate EXACTLY {$count} unique online community concepts for "{$niche}".

RULES:
- EXACTLY {$count} items. Not fewer, not more.
- Every community MUST relate to "{$niche}".
- Each targets a different sub-niche within "{$niche}".
- Language: {$langLabel}
{$countryCtx}
Prefer sub-niches for slide-based video courses with voice-over.

JSON array only (no markdown):
[{"name":"Community Name","subdomain":"seo-slug","emoji":"\ud83c\udfcb","niche_tag":"Sub-Niche","primary_color":"#0d9488","secondary_color":"#64748b","accent_color":"#f59e0b","description":"max 80 chars","coach_name":"Full Name","coach_headline":"5-10 words","coach_bio":"2-3 sentences","welcome_message":"max 120 chars","onboarding_text":"max 150 chars"}]

- subdomain: a-z 0-9 hyphens, 3-35 chars
- coach_name: culturally appropriate for target market
- Each coach unique gender/background
- EXACTLY {$count} items!
PROMPT;

        $maxTokens = min(16000, max(4000, $count * 280 + 500));

        try {
            $r   = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.85, $maxTokens);
            $raw = trim($r['content'] ?? '');
            $raw = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```\s*$/m', '', $raw));
            if (preg_match('/\[[\s\S]*\]/m', $raw, $m)) $raw = $m[0];
            $list = json_decode($raw, true);
            if (!is_array($list) || empty($list)) { Response::error('KI-Antwort nicht parsbar', 500); return; }

            $usedSlugs = [];
            foreach ($list as &$item) {
                $slug = strtolower(preg_replace('/[^a-z0-9\-]/', '', str_replace(' ', '-', $item['subdomain'] ?? '')));
                if (strlen($slug) < 3) {
                    $slug = strtolower(preg_replace('/[^a-z0-9]/', '-', substr($item['name'] ?? 'community', 0, 30)));
                    $slug = preg_replace('/-+/', '-', trim($slug, '-'));
                }
                $base = substr($slug, 0, 33); $final = $base; $n = 2;
                while (in_array($final, $usedSlugs)) { $final = $base . '-' . $n++; }
                $usedSlugs[] = $final;
                $item['subdomain'] = $final;
                $exists = $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$final]);
                $item['taken'] = (bool)$exists;
                foreach (['primary_color','secondary_color','accent_color'] as $ck) {
                    if (empty($item[$ck]) || !preg_match('/^#[0-9a-fA-F]{6}$/', $item[$ck])) {
                        $item[$ck] = $ck === 'accent_color' ? '#f59e0b' : ($ck === 'secondary_color' ? '#64748b' : '#0d9488');
                    }
                }
            }
            unset($item);
            Response::success(['communities' => $list, 'count' => count($list), 'language' => $lang]);
        } catch (\Throwable $e) { Response::error('KI-Fehler: ' . $e->getMessage(), 500); }
    }

    // POST /admin/communities/bulk-create
    public function bulkCreate(array $params = []): void
    {
        $this->auth();
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Auth-Problem', 401); return; }
        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $communities = array_slice($d['communities'] ?? [], 0, 100);
        $lang = in_array($d['language'] ?? '', ['de','en']) ? $d['language'] : 'de';
        $generateAvatars = (bool)($d['generate_avatars'] ?? false);
        if (empty($communities)) { Response::error('communities-Array erforderlich', 422); return; }
        $created = []; $failed = [];

        foreach ($communities as $c) {
            $name = trim($c['name'] ?? '');
            $slug = strtolower(preg_replace('/[^a-z0-9\-]/', '', $c['subdomain'] ?? ''));
            if (empty($name) || strlen($slug) < 3) { $failed[] = ['name'=>$name,'reason'=>"Ung\u{00fc}ltig"]; continue; }
            if ($this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$slug])) { $failed[] = ['name'=>$name,'reason'=>'Vergeben']; continue; }
            try {
                $tid = $this->db->insert("INSERT INTO tenants (owner_user_id, name, subdomain, status, plan, created_at) VALUES (?, ?, ?, 'active', 'starter', NOW())", [$userId, $name, $slug]);
                $pc = $c['primary_color'] ?? '#0d9488';
                $wid = $this->db->insert("INSERT INTO webapps (tenant_id,name,emoji,subdomain,niche,description,language,primary_color,secondary_color,accent_color,coach_display_name,coach_headline,coach_bio,bubble_coach_name,bubble_chat_color,welcome_message,onboarding_text,visibility,is_discoverable,join_type,status,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'public',1,'free','active',NOW())",
                    [$tid,$name,$c['emoji']??null,$slug,$c['niche_tag']??null,$c['description']??null,$lang,$pc,$c['secondary_color']??'#64748b',$c['accent_color']??'#f59e0b',trim($c['coach_name']??'')?:null,trim($c['coach_headline']??'')?:null,trim($c['coach_bio']??'')?:null,trim($c['coach_name']??'')?:null,$pc,trim($c['welcome_message']??'')?:null,trim($c['onboarding_text']??'')?:null]);
                $this->db->insert("INSERT INTO user_community_memberships (user_id,webapp_id,role,joined_at) VALUES (?,?,'moderator',NOW())", [$userId,$wid]);
                $this->db->execute("INSERT IGNORE INTO webapp_credits (webapp_id,balance) VALUES (?,0)", [$wid]);
                $this->autoProvisionBunny((int)$wid);
                if ($generateAvatars && trim($c['coach_name']??'')) $this->queueAvatar($wid,trim($c['coach_name']),trim($c['coach_headline']??''),$c['niche_tag']??$name);
                $created[] = ['name'=>$name,'subdomain'=>$slug,'webapp_id'=>$wid,'coach_name'=>trim($c['coach_name']??'')];
            } catch (\Throwable $e) { $failed[] = ['name'=>$name,'reason'=>$e->getMessage()]; }
        }
        Response::success(['created'=>count($created),'failed'=>count($failed),'results'=>$created,'errors'=>$failed,'avatars_queued'=>$generateAvatars]);
    }

    private function autoProvisionBunny(int $webappId): void
    {
        try {
            $svc = new BunnyProvisionService();
            $r = $svc->provisionForWebApp($webappId);
            if (!$r['success']) {
                error_log("[BunnyProvision] WebApp {$webappId} skip: " . $r['message']);
            }
        } catch (\Throwable $e) {
            error_log("[BunnyProvision] WebApp {$webappId} exception: " . $e->getMessage());
        }
    }

    private function queueAvatar(int $wid, string $name, string $head, string $niche): void
    { try { $this->db->insert("INSERT INTO bulk_avatar_queue (webapp_id,coach_name,coach_headline,niche,status,created_at) VALUES (?,?,?,?,'pending',NOW())", [$wid,$name,$head,$niche]); } catch (\Throwable $e) {} }

    public function avatarStatus(array $params = []): void
    {
        $this->auth();
        $p = $this->db->queryOne("SELECT COUNT(*) as c FROM bulk_avatar_queue WHERE status='pending'");
        $d = $this->db->queryOne("SELECT COUNT(*) as c FROM bulk_avatar_queue WHERE status='done'");
        $f = $this->db->queryOne("SELECT COUNT(*) as c FROM bulk_avatar_queue WHERE status='failed'");
        Response::success(['pending'=>(int)($p->c??0),'done'=>(int)($d->c??0),'failed'=>(int)($f->c??0)]);
    }
}
