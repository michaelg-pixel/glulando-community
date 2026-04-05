<?php
/**
 * glulando — Community Bulk Controller v2.4
 * v2.4: Fix — Keywords korrekt nutzen, Anzahl durchsetzen, max_tokens skalieren
 * v2.3: Prompt-Constraint — nur Pr\u{00e4}sentations-kompatible Nischen
 * v2.2: Fix — Auth erlaubt admin + superadmin
 * v2.0: Enhanced — Coach-Persona, Full Branding, Language, Welcome Msg, Avatar-Queue
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class CommunityBulkController
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    private function auth(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user || !in_array($user->role ?? '', ['admin', 'superadmin'])) {
            Response::error('Nur Admin/SuperAdmin', 403);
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

        $system = 'You are an expert community strategist and branding specialist. '
            . 'Respond ONLY with a JSON array, no markdown, no explanation.';

        $prompt = <<<PROMPT
Generate EXACTLY {$count} unique online community concepts directly related to "{$niche}".

IMPORTANT RULES:
- You MUST return EXACTLY {$count} items in the JSON array. Not fewer, not more.
- Every community MUST stay within the "{$niche}" niche. The keyword "{$niche}" must be central to each concept.
- Each community targets a different sub-niche, audience segment, or specialization WITHIN "{$niche}".
- Do NOT drift to unrelated topics. If the niche is "Fitness", all communities must be about fitness-related topics.
- Language for all names, descriptions and texts: {$langLabel}

The communities will feature AI-generated slide-based video courses with voice-over.
Prefer sub-niches that work well with educational slide content (theory, strategy, knowledge).

Return ONLY this JSON array (no markdown, no backticks):
[{
  "name": "Community Name",
  "subdomain": "seo-slug",
  "emoji": "\ud83c\udfcb\ufe0f",
  "niche_tag": "Sub-Niche Tag",
  "primary_color": "#0d9488",
  "secondary_color": "#64748b",
  "accent_color": "#f59e0b",
  "description": "Short description max 80 chars",
  "coach_name": "Dr. Sarah Mitchell",
  "coach_headline": "Certified Expert in X",
  "coach_bio": "2-3 sentences about the coach, expertise and approach",
  "welcome_message": "Welcome message for new members, max 120 chars",
  "onboarding_text": "What members can expect, max 150 chars"
}]

Rules:
- subdomain: lowercase, a-z 0-9 hyphens only, 3-35 chars, SEO-optimized for "{$niche}"
- name: 2-5 words, must relate to "{$niche}", clear and memorable
- primary_color: thematically fitting hex (no black/white/gray)
- secondary_color: complementary muted color
- accent_color: vibrant highlight that pairs well
- coach_name: realistic full name with optional title (Dr., Prof.)
- coach_headline: 5-10 words, professional title related to "{$niche}"
- coach_bio: 2-3 sentences, believable expert background in "{$niche}"
- Each coach unique: different gender, background, expertise
- welcome_message + onboarding_text: in {$langLabel}
- Every subdomain must be unique

REMINDER: Return EXACTLY {$count} community objects in the array!
PROMPT;

        // Skaliere max_tokens: ~250 Tokens pro Community + Buffer
        $maxTokens = min(16000, max(4000, $count * 280 + 500));

        try {
            $r   = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.85, $maxTokens);
            $raw = trim($r['content'] ?? '');
            $raw = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```\s*$/m', '', $raw));
            if (preg_match('/\[[\s\S]*\]/m', $raw, $m)) $raw = $m[0];
            $list = json_decode($raw, true);

            if (!is_array($list) || empty($list)) {
                Response::error('KI-Antwort konnte nicht verarbeitet werden', 500);
                return;
            }

            $usedSlugs = [];
            foreach ($list as &$item) {
                $slug = strtolower(preg_replace('/[^a-z0-9\-]/', '', str_replace(' ', '-', $item['subdomain'] ?? '')));
                if (strlen($slug) < 3) {
                    $slug = strtolower(preg_replace('/[^a-z0-9]/', '-', substr($item['name'] ?? 'community', 0, 30)));
                    $slug = preg_replace('/-+/', '-', trim($slug, '-'));
                }
                $base = substr($slug, 0, 33);
                $final = $base;
                $n = 2;
                while (in_array($final, $usedSlugs)) { $final = $base . '-' . $n++; }
                $usedSlugs[] = $final;
                $item['subdomain'] = $final;

                $exists = $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$final]);
                $item['taken']     = (bool)$exists;
                $item['available'] = !(bool)$exists;

                foreach (['primary_color','secondary_color','accent_color'] as $ck) {
                    if (empty($item[$ck]) || !preg_match('/^#[0-9a-fA-F]{6}$/', $item[$ck])) {
                        $item[$ck] = $ck === 'accent_color' ? '#f59e0b' : ($ck === 'secondary_color' ? '#64748b' : '#0d9488');
                    }
                }
            }
            unset($item);

            Response::success(['communities' => $list, 'count' => count($list), 'language' => $lang]);
        } catch (\Throwable $e) {
            Response::error('KI-Fehler: ' . $e->getMessage(), 500);
        }
    }

    // POST /admin/communities/bulk-create
    public function bulkCreate(array $params = []): void
    {
        $this->auth();
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Auth-Problem', 401); return; }

        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $communities = $d['communities'] ?? [];
        $lang = in_array($d['language'] ?? '', ['de','en']) ? $d['language'] : 'de';
        $generateAvatars = (bool)($d['generate_avatars'] ?? false);

        if (empty($communities) || !is_array($communities)) {
            Response::error('communities-Array erforderlich', 422);
            return;
        }
        $communities = array_slice($communities, 0, 100);

        $created = [];
        $failed  = [];

        foreach ($communities as $c) {
            $name = trim($c['name'] ?? '');
            $slug = strtolower(preg_replace('/[^a-z0-9\-]/', '', $c['subdomain'] ?? ''));

            if (empty($name) || strlen($slug) < 3) {
                $failed[] = ['name' => $name, 'reason' => "Name/Subdomain ung\u{00fc}ltig"];
                continue;
            }

            $exists = $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$slug]);
            if ($exists) {
                $failed[] = ['name' => $name, 'subdomain' => $slug, 'reason' => 'Subdomain bereits vergeben'];
                continue;
            }

            try {
                $tenantId = $this->db->insert(
                    "INSERT INTO tenants (owner_user_id, name, subdomain, status, plan, created_at) VALUES (?, ?, ?, 'active', 'starter', NOW())",
                    [$userId, $name, $slug]
                );

                $coachName = trim($c['coach_name'] ?? '');
                $coachHead = trim($c['coach_headline'] ?? '');
                $coachBio  = trim($c['coach_bio'] ?? '');
                $welcome   = trim($c['welcome_message'] ?? '');
                $onboard   = trim($c['onboarding_text'] ?? '');
                $secColor  = $c['secondary_color'] ?? '#64748b';
                $accColor  = $c['accent_color'] ?? '#f59e0b';
                $priColor  = $c['primary_color'] ?? '#0d9488';

                $webappId = $this->db->insert(
                    "INSERT INTO webapps (
                        tenant_id, name, emoji, subdomain, niche, description,
                        language, primary_color, secondary_color, accent_color,
                        coach_display_name, coach_headline, coach_bio,
                        bubble_coach_name, bubble_chat_color,
                        welcome_message, onboarding_text,
                        visibility, is_discoverable, join_type, status, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'public', 1, 'free', 'active', NOW())",
                    [
                        $tenantId, $name, $c['emoji'] ?? null, $slug,
                        $c['niche_tag'] ?? null, $c['description'] ?? null,
                        $lang, $priColor, $secColor, $accColor,
                        $coachName ?: null, $coachHead ?: null, $coachBio ?: null,
                        $coachName ?: null, $priColor,
                        $welcome ?: null, $onboard ?: null,
                    ]
                );

                $this->db->insert(
                    "INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'moderator', NOW())",
                    [$userId, $webappId]
                );
                $this->db->execute("INSERT IGNORE INTO webapp_credits (webapp_id, balance) VALUES (?, 0)", [$webappId]);

                if ($generateAvatars && $coachName) {
                    $this->queueAvatarGeneration($webappId, $coachName, $coachHead, $c['niche_tag'] ?? $name);
                }

                $created[] = [
                    'name' => $name, 'subdomain' => $slug,
                    'webapp_id' => $webappId, 'coach_name' => $coachName,
                ];
            } catch (\Throwable $e) {
                $failed[] = ['name' => $name, 'subdomain' => $slug, 'reason' => $e->getMessage()];
            }
        }

        Response::success([
            'created' => count($created),
            'failed'  => count($failed),
            'results' => $created,
            'errors'  => $failed,
            'avatars_queued' => $generateAvatars,
        ]);
    }

    private function queueAvatarGeneration(int $webappId, string $coachName, string $headline, string $niche): void
    {
        try {
            $this->db->insert(
                "INSERT INTO bulk_avatar_queue (webapp_id, coach_name, coach_headline, niche, status, created_at) VALUES (?, ?, ?, ?, 'pending', NOW())",
                [$webappId, $coachName, $headline, $niche]
            );
        } catch (\Throwable $e) {}
    }

    // GET /admin/communities/bulk-avatar-status
    public function avatarStatus(array $params = []): void
    {
        $this->auth();
        $pending = $this->db->queryOne("SELECT COUNT(*) as cnt FROM bulk_avatar_queue WHERE status = 'pending'");
        $done    = $this->db->queryOne("SELECT COUNT(*) as cnt FROM bulk_avatar_queue WHERE status = 'done'");
        $failed  = $this->db->queryOne("SELECT COUNT(*) as cnt FROM bulk_avatar_queue WHERE status = 'failed'");

        Response::success([
            'pending' => (int)($pending->cnt ?? 0),
            'done'    => (int)($done->cnt ?? 0),
            'failed'  => (int)($failed->cnt ?? 0),
        ]);
    }
}
