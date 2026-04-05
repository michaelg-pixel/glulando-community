<?php
/**
 * glulando — BulkNicheResearchService v1.5
 * v1.5: Country-spezifische Nischen (US/UK/CA/AU/IN/IE)
 * v1.4: Nur lukrative Nischen (Score>=70), Fake Members bis 1000
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class BulkNicheResearchService
{
    private Database $db;
    private AiService $ai;

    private const COUNTRY_MAP = [
        'us' => 'United States', 'gb' => 'United Kingdom', 'ca' => 'Canada',
        'au' => 'Australia', 'in' => 'India', 'ie' => 'Ireland',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public function researchNiches(int $count, string $lang, int $webappId, string $niche = '', string $country = ''): array
    {
        $count = max(3, min(100, $count));
        $langLabel = $lang === 'en' ? 'English' : 'Deutsch';
        $countryName = self::COUNTRY_MAP[$country] ?? '';
        $countryCtx = $countryName ? "\nTARGET MARKET: {$countryName}. All niches must be relevant and profitable specifically in {$countryName}. Consider local trends, regulations, culture, and pricing.\n" : '';
        $system = 'You are a market research analyst. Respond ONLY with a valid JSON array.';

        $prompt = !empty($niche)
            ? $this->nichePrompt($niche, $count, $langLabel, $countryCtx)
            : $this->generalPrompt($count, $langLabel, $countryCtx);

        $maxTokens = min(16000, max(2000, $count * 250 + 500));

        $r = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $webappId, 0.8, $maxTokens);
        $raw = trim($r['content'] ?? '');
        $raw = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```\s*$/m', '', $raw));
        if (preg_match('/\[[\s\S]*\]/m', $raw, $m)) $raw = $m[0];
        $list = json_decode($raw, true);
        if (!is_array($list) || empty($list)) throw new \RuntimeException('KI-Antwort nicht parsbar');

        $list = array_values(array_filter($list, fn($i) => ($i['profitability_score'] ?? 0) >= 70));
        foreach ($list as &$item) {
            $item['profitability_score'] = max(0, min(100, (int)($item['profitability_score'] ?? 50)));
            $item['avg_price_eur'] = max(0, (int)($item['avg_price_eur'] ?? 97));
            $item['sub_niches'] = array_slice($item['sub_niches'] ?? [], 0, 5);
            $item['seo_keywords'] = array_slice($item['seo_keywords'] ?? [], 0, 5);
            if (!in_array($item['demand_trend'] ?? '', ['growing','stable','declining'])) $item['demand_trend'] = 'growing';
            if (!in_array($item['competition'] ?? '', ['low','medium','high'])) $item['competition'] = 'low';
        }
        unset($item);
        usort($list, fn($a, $b) => ($b['profitability_score'] ?? 0) - ($a['profitability_score'] ?? 0));
        return $list;
    }

    private function nichePrompt(string $niche, int $count, string $lang, string $countryCtx): string
    {
        return "Find EXACTLY {$count} HIGHLY PROFITABLE sub-niches within \"{$niche}\" for online coaching.\n"
            . $countryCtx
            . "\nCRITICAL: Only niches with HIGH profitability (score 75-100). NO mediocre niches.\n"
            . "Focus on: high demand, low-medium competition, high willingness to pay, recurring revenue.\n"
            . "Prefer sub-niches suitable for slide-based video courses. All text in {$lang}.\n\n"
            . "Return ONLY JSON array:\n"
            . "[{\"niche\":\"Sub-Niche\",\"sub_niches\":[\"a\",\"b\",\"c\"],\"avg_price_eur\":197,"
            . "\"demand_trend\":\"growing|stable\",\"competition\":\"low|medium\","
            . "\"pain_urgency\":\"medium|high\",\"recurring_potential\":\"medium|high\","
            . "\"profitability_score\":85,\"audience\":\"Target, 10 words\","
            . "\"revenue_model\":\"courses|coaching|membership|hybrid\","
            . "\"quick_win\":\"Quick monetization, 10 words\",\"seo_keywords\":[\"k1\",\"k2\",\"k3\"]}]\n\n"
            . "Sort by profitability_score DESC. Be specific. EXACTLY {$count} items!";
    }

    private function generalPrompt(int $count, string $lang, string $countryCtx): string
    {
        return "List EXACTLY {$count} HIGHLY PROFITABLE niches for online coaching communities in {$lang}.\n"
            . $countryCtx
            . "\nCRITICAL: Only highly profitable niches (score 75-100). NO mediocre results.\n"
            . "Focus on: strong buyer intent, high ticket potential, recurring revenue.\n"
            . "Prefer slide-based course niches.\n\n"
            . "Return ONLY JSON array:\n"
            . "[{\"niche\":\"Name\",\"sub_niches\":[\"a\",\"b\",\"c\"],\"avg_price_eur\":197,"
            . "\"demand_trend\":\"growing|stable\",\"competition\":\"low|medium\","
            . "\"pain_urgency\":\"medium|high\",\"recurring_potential\":\"medium|high\","
            . "\"profitability_score\":85,\"audience\":\"10 words\","
            . "\"revenue_model\":\"courses|coaching|membership|hybrid\","
            . "\"quick_win\":\"10 words\",\"seo_keywords\":[\"k1\",\"k2\",\"k3\"]}]\n\n"
            . "Sort DESC. Be specific (not 'Health' but 'Hormone Balance Women 40+'). EXACTLY {$count} items!";
    }

    public function seedFakeMembers(int $webappId, string $niche, string $lang, int $count = 50): array
    {
        $count = max(5, min(1000, $count));
        $langLabel = $lang === 'en' ? 'English' : 'Deutsch';
        $templateCount = min($count, 25);
        $templates = $this->generateProfilesViaAi($webappId, $niche, $langLabel, $templateCount);
        if (empty($templates)) return [];

        $allProfiles = $this->expandProfiles($templates, $count, $lang);
        $styles = ['notionists-neutral','avataaars-neutral','personas','adventurer-neutral','lorelei-neutral','micah'];
        $created = [];

        foreach ($allProfiles as $idx => $p) {
            $name = trim(mb_substr($p['name'], 0, 100));
            if (empty($name)) continue;
            $style = $styles[array_rand($styles)];
            $seed = urlencode($name . '-' . rand(1000, 9999));
            $avatarUrl = "https://api.dicebear.com/9.x/{$style}/svg?seed={$seed}&size=128";
            $joinAfter = null;
            if ($idx >= 5) {
                $maxHours = min(336, $count * 0.5);
                $joinAfter = date('Y-m-d H:i:s', time() + rand(1, (int)$maxHours) * 3600 + rand(0, 3599));
            }
            try {
                $id = $this->db->insert(
                    "INSERT INTO fake_community_members (webapp_id, display_name, avatar_url, persona_type, bio, writing_style, interests, activity_level, preferred_time, is_active, join_after) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$webappId, $name, $avatarUrl, $p['persona'] ?? 'motivator', $p['bio'] ?? '', $p['writing_style'] ?? '', $p['interests'] ?? '', $p['activity'] ?? 'medium', $p['time'] ?? 'mixed', $joinAfter ? 0 : 1, $joinAfter]
                );
                $created[] = ['id' => $id, 'name' => $name];
            } catch (\Throwable $e) { continue; }
        }

        if (!empty($created)) {
            $exists = $this->db->queryOne("SELECT id FROM community_ai_config WHERE webapp_id = ?", [$webappId]);
            if ($exists) {
                $this->db->execute("UPDATE community_ai_config SET fake_members_enabled = 1, fake_members_count = ?, autopost_enabled = 1, autopost_topics = ?, updated_at = NOW() WHERE webapp_id = ?", [count($created), $niche, $webappId]);
            } else {
                $this->db->insert("INSERT INTO community_ai_config (webapp_id, enabled, fake_members_enabled, fake_members_count, autopost_enabled, autopost_topics) VALUES (?, 1, 1, ?, 1, ?)", [$webappId, count($created), $niche]);
            }
        }
        return $created;
    }

    private function generateProfilesViaAi(int $wid, string $niche, string $langLabel, int $count): array
    {
        $sys = "Generate {$count} fake community member profiles for a {$langLabel} community about '{$niche}'. JSON array only.\n"
            . "Each: {\"name\":\"Full Name\",\"persona\":\"motivator|questioner|expert|newbie|storyteller|challenger\","
            . "\"gender\":\"male|female\",\"bio\":\"1 sentence\",\"writing_style\":\"style\","
            . "\"interests\":\"3 interests related to {$niche}\",\"activity\":\"low|medium|high\","
            . "\"time\":\"morning|afternoon|evening|mixed\"}\n50/50 gender, unique, bios in {$langLabel}.";
        try {
            $r = $this->ai->chat($sys, [['role' => 'user', 'content' => "Generate {$count} profiles."]], '', $wid, 0.9, 3000);
            $text = trim($r['content'] ?? '');
            if (preg_match('/\[.*\]/s', $text, $m)) $text = $m[0];
            $profiles = json_decode($text, true);
            return is_array($profiles) ? $profiles : [];
        } catch (\Throwable $e) { return []; }
    }

    private function expandProfiles(array $templates, int $targetCount, string $lang): array
    {
        $personas = ['motivator','questioner','expert','newbie','storyteller','challenger'];
        $activities = ['low','medium','high'];
        $times = ['morning','afternoon','evening','mixed'];
        foreach ($templates as &$t) {
            if (!in_array($t['persona'] ?? '', $personas)) $t['persona'] = $personas[array_rand($personas)];
            if (!in_array($t['activity'] ?? '', $activities)) $t['activity'] = 'medium';
            if (!in_array($t['time'] ?? '', $times)) $t['time'] = 'mixed';
        }
        unset($t);
        if (count($templates) >= $targetCount) return array_slice($templates, 0, $targetCount);

        $firstDe = ['Anna','Lukas','Marie','Jonas','Laura','Felix','Sophie','Tim','Clara','Nico','Jan','Lisa','Markus','Sara','Peter','Julia','Tom','Emma','Daniel','Nina','Max','Lena','Ben','Mia','Paul','Hanna','Finn','Lea','Leon','Sarah','Elias','Amelie','Noah','Emilia','Luis','Johanna','David','Lara','Jakob','Charlotte'];
        $firstEn = ['James','Emily','Michael','Sarah','David','Emma','Chris','Olivia','Alex','Sophie','Ryan','Jessica','Daniel','Rachel','Kevin','Ashley','Brandon','Lauren','Tyler','Madison','Jake','Megan','Nathan','Hannah','Ethan','Chloe','Mason','Abigail','Logan','Grace','Aiden','Lily','Lucas','Zoe','Owen','Ella','Caleb','Nora','Dylan','Aria'];
        $lastDe = ['M\u{00fc}ller','Schmidt','Weber','Fischer','Meyer','Wagner','Becker','Hoffmann','Schulz','Koch','Richter','Klein','Braun','Zimmermann','Kr\u{00fc}ger','Werner','Hartmann','Schwarz','Schmitt','Lange'];
        $lastEn = ['Smith','Johnson','Williams','Brown','Jones','Miller','Davis','Wilson','Moore','Taylor','Anderson','Thomas','Jackson','White','Harris','Martin','Thompson','Garcia','Robinson','Clark'];

        $firsts = $lang === 'en' ? $firstEn : $firstDe;
        $lasts = $lang === 'en' ? $lastEn : $lastDe;
        $usedNames = array_map(fn($t) => $t['name'] ?? '', $templates);
        $all = $templates;

        while (count($all) < $targetCount) {
            $tpl = $templates[array_rand($templates)];
            $attempts = 0;
            do { $name = $firsts[array_rand($firsts)] . ' ' . $lasts[array_rand($lasts)]; $attempts++; } while (in_array($name, $usedNames) && $attempts < 20);
            if (in_array($name, $usedNames)) continue;
            $usedNames[] = $name;
            $all[] = ['name' => $name, 'persona' => $personas[array_rand($personas)], 'bio' => $tpl['bio'] ?? '', 'writing_style' => $tpl['writing_style'] ?? '', 'interests' => $tpl['interests'] ?? '', 'activity' => $activities[array_rand($activities)], 'time' => $times[array_rand($times)]];
        }
        return $all;
    }
}
