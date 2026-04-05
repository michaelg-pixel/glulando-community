<?php
/**
 * glulando — BulkNicheResearchService v1.0
 * KI-gestützte Nischen-Recherche für Community-Generator
 * + Auto-Seed Fake Members für neue Communities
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
     * KI recherchiert die lukrativsten Nischen
     */
    public function researchNiches(int $count, string $lang, int $webappId): array
    {
        $count = max(3, min(20, $count));
        $langLabel = $lang === 'en' ? 'English' : 'Deutsch';

        $system = 'You are a market research analyst specializing in online communities and digital coaching. '
            . 'You identify profitable niches with high willingness to pay. '
            . 'Respond ONLY with a JSON array, no markdown, no text.';

        $prompt = <<<PROMPT
Research and rank the {$count} most profitable niches for online coaching communities in {$langLabel}.

Analyze each niche for:
- Monthly search volume trend (growing/stable/declining)
- Average willingness to pay for coaching/courses (EUR)
- Competition saturation (low/medium/high)
- Recurring revenue potential (one-time vs ongoing engagement)
- Audience pain urgency (how desperate is the audience for solutions)

Output ONLY this JSON array:
[{
  "niche": "Niche Name",
  "sub_niches": ["Sub-niche 1", "Sub-niche 2", "Sub-niche 3"],
  "avg_price_eur": 197,
  "demand_trend": "growing",
  "competition": "medium",
  "pain_urgency": "high",
  "recurring_potential": "high",
  "profitability_score": 92,
  "audience": "Target audience description, 10-15 words",
  "revenue_model": "courses|coaching|membership|hybrid",
  "quick_win": "What can be monetized within 30 days, 10-15 words",
  "seo_keywords": ["keyword1", "keyword2", "keyword3"]
}]

Rules:
- profitability_score: 0-100 based on (demand * price * low_competition * urgency)
- Sort by profitability_score descending (most profitable first)
- Include mix of evergreen and trending niches
- sub_niches: 3 specific sub-segments per niche
- seo_keywords: 3 high-intent keywords for subdomain inspiration
- All text in {$langLabel}
- Be specific — not "Health" but "Hormone Balance for Women 40+"
PROMPT;

        $r = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $webappId, 0.8, 4000);
        $raw = trim($r['content'] ?? '');
        $raw = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```\s*$/m', '', $raw));
        if (preg_match('/\[[\s\S]*\]/m', $raw, $m)) {
            $raw = $m[0];
        }

        $list = json_decode($raw, true);
        if (!is_array($list) || empty($list)) {
            throw new \RuntimeException('KI-Antwort nicht parsbar');
        }

        // Validierung + Defaults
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

        // Sort by score
        usort($list, fn($a, $b) => ($b['profitability_score'] ?? 0) - ($a['profitability_score'] ?? 0));

        return $list;
    }

    /**
     * Erstellt Fake Members für eine neue Community
     * Lightweight-Version ohne Credits (kostenlos bei Bulk-Create)
     */
    public function seedFakeMembers(int $webappId, string $niche, string $lang, int $count = 5): array
    {
        $count = max(3, min(15, $count));
        $langLabel = $lang === 'en' ? 'English' : 'Deutsch';

        $sys = "Generate {$count} realistic fake community member profiles for a {$langLabel} "
            . "online community about '{$niche}'. Respond ONLY with JSON array.\n"
            . "Persona types: motivator, questioner, expert, newbie, storyteller, challenger\n"
            . "Each: {\"name\":\"Full Name\",\"persona\":\"type\",\"gender\":\"male|female\","
            . "\"bio\":\"1-2 sentences\",\"writing_style\":\"concrete writing habit\","
            . "\"interests\":\"comma-separated\",\"activity\":\"low|medium|high\","
            . "\"time\":\"morning|afternoon|evening|mixed\"}\n"
            . "Rules: 50/50 gender, unique names, realistic bios in {$langLabel}.";

        try {
            $r = $this->ai->chat($sys, [['role' => 'user', 'content' => "Generate {$count} profiles."]], '', $webappId, 0.9);
            $text = trim($r['content'] ?? '');
            if (preg_match('/\[.*\]/s', $text, $m)) {
                $text = $m[0];
            }
            $profiles = json_decode($text, true);
            if (!is_array($profiles)) {
                return [];
            }
        } catch (\Throwable $e) {
            return [];
        }

        // Wave-Schedule: sofort, 6h, 24h, 48h, 72h
        $waves = [null, null]; // Erste 2 sofort
        for ($i = 2; $i < $count; $i++) {
            $hours = rand(6, 72);
            $waves[] = date('Y-m-d H:i:s', time() + $hours * 3600 + rand(0, 3599));
        }

        $colors = ['0ea5e9','6366f1','8b5cf6','ec4899','f59e0b','22c55e','14b8a6','ef4444'];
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
            } catch (\Throwable $e) {
                continue;
            }
        }

        // Enable fake members + autopost in community_ai_config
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
