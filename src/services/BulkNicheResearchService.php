<?php
/**
 * glulando — BulkNicheResearchService v1.3
 * v1.3: Fix — Nische-Keyword nutzen f\u{00fc}r gezielte Sub-Nischen-Recherche + Count durchsetzen
 * v1.2: Nischen-Filter — nur Pr\u{00e4}sentations-kompatible Themen
 * v1.1: Optimiert — k\u{00fc}rzerer Prompt + max_tokens reduziert
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class BulkNicheResearchService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * KI recherchiert lukrative Nischen — optional gefiltert nach Keyword
     */
    public function researchNiches(int $count, string $lang, int $webappId, string $niche = ''): array
    {
        $count = max(3, min(20, $count));
        $langLabel = $lang === 'en' ? 'English' : 'Deutsch';

        $system = 'You are a market research analyst for online coaching communities. Respond ONLY with a valid JSON array.';

        if (!empty($niche)) {
            $prompt = $this->buildNichePrompt($niche, $count, $langLabel);
        } else {
            $prompt = $this->buildGeneralPrompt($count, $langLabel);
        }

        $maxTokens = min(8000, max(2000, $count * 250 + 500));

        $r = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $webappId, 0.8, $maxTokens);
        $raw = trim($r['content'] ?? '');
        $raw = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```\s*$/m', '', $raw));
        if (preg_match('/\[[\s\S]*\]/m', $raw, $m)) {
            $raw = $m[0];
        }

        $list = json_decode($raw, true);
        if (!is_array($list) || empty($list)) {
            throw new \RuntimeException('KI-Antwort nicht parsbar');
        }

        foreach ($list as &$item) {
            $item['profitability_score'] = max(0, min(100, (int)($item['profitability_score'] ?? 50)));
            $item['avg_price_eur'] = max(0, (int)($item['avg_price_eur'] ?? 97));
            $item['sub_niches'] = array_slice($item['sub_niches'] ?? [], 0, 5);
            $item['seo_keywords'] = array_slice($item['seo_keywords'] ?? [], 0, 5);
            if (!in_array($item['demand_trend'] ?? '', ['growing','stable','declining'])) {
                $item['demand_trend'] = 'stable';
            }
            if (!in_array($item['competition'] ?? '', ['low','medium','high'])) {
                $item['competition'] = 'medium';
            }
        }
        unset($item);

        usort($list, fn($a, $b) => ($b['profitability_score'] ?? 0) - ($a['profitability_score'] ?? 0));

        return $list;
    }

    /**
     * Prompt MIT Nische-Keyword — Sub-Nischen innerhalb der Nische finden
     */
    private function buildNichePrompt(string $niche, int $count, string $langLabel): string
    {
        return <<<PROMPT
Find EXACTLY {$count} profitable sub-niches WITHIN the niche "{$niche}" for online coaching communities.

IMPORTANT:
- You MUST return EXACTLY {$count} items. Not fewer, not more.
- Every sub-niche MUST be directly related to "{$niche}".
- Each targets a different audience segment or specialization within "{$niche}".
- Prefer sub-niches suitable for slide-based video courses with voice-over narration.
- All text in {$langLabel}.

Return ONLY this JSON array (no markdown):
[{"niche":"Sub-Niche Name related to {$niche}","sub_niches":["a","b","c"],"avg_price_eur":197,"demand_trend":"growing|stable|declining","competition":"low|medium|high","pain_urgency":"low|medium|high","recurring_potential":"low|medium|high","profitability_score":92,"audience":"Target audience, 10 words","revenue_model":"courses|coaching|membership|hybrid","quick_win":"Quick monetization idea, 10 words","seo_keywords":["k1","k2","k3"]}]

Rules: profitability_score 0-100, sort desc. Be specific (not just "{$niche}" but e.g. "{$niche} for Beginners 40+").
REMINDER: EXACTLY {$count} items!
PROMPT;
    }

    /**
     * Prompt OHNE Keyword — allgemeine lukrative Nischen finden
     */
    private function buildGeneralPrompt(int $count, string $langLabel): string
    {
        return <<<PROMPT
List EXACTLY {$count} profitable niches for online coaching communities in {$langLabel}.

Prefer niches where knowledge can be taught through slide presentations with voice-over.
Good: Digital Marketing, Personal Finance, Mindset, Business Strategy, Leadership, SEO, Sales Psychology, Copywriting, E-Commerce, Career Development, Health Theory, Stress Management, Crypto/Investing.

Return ONLY this JSON array (no markdown):
[{"niche":"Name","sub_niches":["a","b","c"],"avg_price_eur":197,"demand_trend":"growing|stable|declining","competition":"low|medium|high","pain_urgency":"low|medium|high","recurring_potential":"low|medium|high","profitability_score":92,"audience":"10 words","revenue_model":"courses|coaching|membership|hybrid","quick_win":"Quick monetization idea, 10 words","seo_keywords":["k1","k2","k3"]}]

Rules: profitability_score 0-100, sort desc. Be specific (not "Health" but "Hormone Balance Women 40+"). All text in {$langLabel}.
You MUST return EXACTLY {$count} items!
PROMPT;
    }

    /**
     * Erstellt Fake Members f\u{00fc}r eine neue Community
     */
    public function seedFakeMembers(int $webappId, string $niche, string $lang, int $count = 5): array
    {
        $count = max(3, min(15, $count));
        $langLabel = $lang === 'en' ? 'English' : 'Deutsch';

        $sys = "Generate {$count} fake community member profiles for a {$langLabel} community about '{$niche}'. JSON array only.\n"
            . "Each: {\"name\":\"Full Name\",\"persona\":\"motivator|questioner|expert|newbie|storyteller|challenger\","
            . "\"gender\":\"male|female\",\"bio\":\"1 sentence\",\"writing_style\":\"style\","
            . "\"interests\":\"comma-separated\",\"activity\":\"low|medium|high\","
            . "\"time\":\"morning|afternoon|evening|mixed\"}\n"
            . "50/50 gender, unique names, bios in {$langLabel}.";

        try {
            $r = $this->ai->chat($sys, [['role' => 'user', 'content' => "Generate {$count} profiles."]], '', $webappId, 0.9, 1500);
            $text = trim($r['content'] ?? '');
            if (preg_match('/\[.*\]/s', $text, $m)) {
                $text = $m[0];
            }
            $profiles = json_decode($text, true);
            if (!is_array($profiles)) return [];
        } catch (\Throwable $e) {
            return [];
        }

        $waves = [null, null];
        for ($i = 2; $i < $count; $i++) {
            $waves[] = date('Y-m-d H:i:s', time() + rand(6, 72) * 3600 + rand(0, 3599));
        }

        $styles = ['notionists-neutral','avataaars-neutral','personas','adventurer-neutral','lorelei-neutral','micah'];
        $created = [];

        foreach ($profiles as $idx => $p) {
            if (empty($p['name'])) continue;
            $name = trim(mb_substr($p['name'], 0, 100));
            $style = $styles[array_rand($styles)];
            $seed = urlencode($name . '-' . rand(1000, 9999));
            $avatarUrl = "https://api.dicebear.com/9.x/{$style}/svg?seed={$seed}&size=128";
            $joinAfter = $waves[$idx] ?? null;

            $persona = in_array($p['persona'] ?? '', ['motivator','questioner','expert','newbie','storyteller','challenger'])
                ? $p['persona'] : 'motivator';
            $activity = in_array($p['activity'] ?? '', ['low','medium','high']) ? $p['activity'] : 'medium';
            $time = in_array($p['time'] ?? '', ['morning','afternoon','evening','mixed']) ? $p['time'] : 'mixed';

            try {
                $id = $this->db->insert(
                    "INSERT INTO fake_community_members (webapp_id, display_name, avatar_url, persona_type, bio, writing_style, interests, activity_level, preferred_time, is_active, join_after) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$webappId, $name, $avatarUrl, $persona, $p['bio'] ?? '', $p['writing_style'] ?? '', $p['interests'] ?? '', $activity, $time, $joinAfter ? 0 : 1, $joinAfter]
                );
                $created[] = ['id' => $id, 'name' => $name];
            } catch (\Throwable $e) { continue; }
        }

        if (!empty($created)) {
            $exists = $this->db->queryOne("SELECT id FROM community_ai_config WHERE webapp_id = ?", [$webappId]);
            if ($exists) {
                $this->db->execute(
                    "UPDATE community_ai_config SET fake_members_enabled = 1, fake_members_count = ?, autopost_enabled = 1, autopost_topics = ?, updated_at = NOW() WHERE webapp_id = ?",
                    [$count, $niche, $webappId]
                );
            } else {
                $this->db->insert(
                    "INSERT INTO community_ai_config (webapp_id, enabled, fake_members_enabled, fake_members_count, autopost_enabled, autopost_topics) VALUES (?, 1, 1, ?, 1, ?)",
                    [$webappId, $count, $niche]
                );
            }
        }

        return $created;
    }
}
