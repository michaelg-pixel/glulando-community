<?php
/**
 * glulando — BulkNicheResearchService v1.7
 * v1.7: Bugfix — Endlosschleife bei >800 Fake Members (Suffix-Fallback)
 * v1.6: Kulturell spezifische Country-Prompts
 */
namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Controllers\CommunityBulkController;

class BulkNicheResearchService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public function researchNiches(int $count, string $lang, int $webappId, string $niche = '', string $country = ''): array
    {
        $count = max(3, min(100, $count));
        $langLabel = $lang === 'en' ? 'English' : 'Deutsch';
        $countryCtx = CommunityBulkController::countryPrompt($country);
        $system = 'You are a market research analyst specializing in online coaching. Respond ONLY with a valid JSON array.';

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

    private function nichePrompt(string $niche, int $count, string $lang, string $ctx): string
    {
        return "Find EXACTLY {$count} HIGHLY PROFITABLE sub-niches within \"{$niche}\" for online coaching.\n"
            . $ctx . "\nCRITICAL: Only niches with HIGH profitability (score 75-100) for this specific market.\n"
            . "Consider local culture, buying power, pain points. A niche profitable in the USA may be worthless in India.\n"
            . "Prefer sub-niches for slide-based video courses. All text in {$lang}.\n\n"
            . "JSON array only:\n"
            . "[{\"niche\":\"Sub-Niche\",\"sub_niches\":[\"a\",\"b\",\"c\"],\"avg_price_eur\":197,\"demand_trend\":\"growing|stable\",\"competition\":\"low|medium\",\"pain_urgency\":\"medium|high\",\"recurring_potential\":\"medium|high\",\"profitability_score\":85,\"audience\":\"10 words\",\"revenue_model\":\"courses|coaching|membership|hybrid\",\"quick_win\":\"10 words\",\"seo_keywords\":[\"k1\",\"k2\",\"k3\"]}]\n\n"
            . "Sort DESC. Market-specific. EXACTLY {$count} items!";
    }

    private function generalPrompt(int $count, string $lang, string $ctx): string
    {
        return "List EXACTLY {$count} HIGHLY PROFITABLE niches for online coaching in {$lang}.\n"
            . $ctx . "\nCRITICAL: Only niches scoring 75-100 for THIS specific market.\n"
            . "Different countries = different top niches. Be culturally accurate.\n"
            . "Prefer slide-based course niches.\n\n"
            . "JSON array only:\n"
            . "[{\"niche\":\"Name\",\"sub_niches\":[\"a\",\"b\",\"c\"],\"avg_price_eur\":197,\"demand_trend\":\"growing|stable\",\"competition\":\"low|medium\",\"pain_urgency\":\"medium|high\",\"recurring_potential\":\"medium|high\",\"profitability_score\":85,\"audience\":\"10 words\",\"revenue_model\":\"courses|coaching|membership|hybrid\",\"quick_win\":\"10 words\",\"seo_keywords\":[\"k1\",\"k2\",\"k3\"]}]\n\n"
            . "Sort DESC. Be specific. EXACTLY {$count} items!";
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
            $seed = urlencode($name . '-' . rand(1000, 9999));
            $avatarUrl = "https://api.dicebear.com/9.x/" . $styles[array_rand($styles)] . "/svg?seed={$seed}&size=128";
            $joinAfter = $idx >= 5 ? date('Y-m-d H:i:s', time() + rand(1, max(1, (int)min(336, $count * 0.5))) * 3600 + rand(0, 3599)) : null;
            try {
                $id = $this->db->insert(
                    "INSERT INTO fake_community_members (webapp_id,display_name,avatar_url,persona_type,bio,writing_style,interests,activity_level,preferred_time,is_active,join_after) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
                    [$webappId,$name,$avatarUrl,$p['persona']??'motivator',$p['bio']??'',$p['writing_style']??'',$p['interests']??'',$p['activity']??'medium',$p['time']??'mixed',$joinAfter?0:1,$joinAfter]
                );
                $created[] = ['id' => $id, 'name' => $name];
            } catch (\Throwable $e) { continue; }
        }

        if (!empty($created)) {
            $exists = $this->db->queryOne("SELECT id FROM community_ai_config WHERE webapp_id = ?", [$webappId]);
            if ($exists) {
                $this->db->execute("UPDATE community_ai_config SET fake_members_enabled=1, fake_members_count=?, autopost_enabled=1, autopost_topics=?, updated_at=NOW() WHERE webapp_id=?", [count($created), $niche, $webappId]);
            } else {
                $this->db->insert("INSERT INTO community_ai_config (webapp_id,enabled,fake_members_enabled,fake_members_count,autopost_enabled,autopost_topics) VALUES (?,1,1,?,1,?)", [$webappId, count($created), $niche]);
            }
        }
        return $created;
    }

    private function generateProfilesViaAi(int $wid, string $niche, string $langLabel, int $count): array
    {
        $sys = "Generate {$count} fake community member profiles for a {$langLabel} community about '{$niche}'. JSON array only.\n"
            . "Each: {\"name\":\"Full Name\",\"persona\":\"motivator|questioner|expert|newbie|storyteller|challenger\","
            . "\"gender\":\"male|female\",\"bio\":\"1 sentence\",\"writing_style\":\"style\","
            . "\"interests\":\"3 related interests\",\"activity\":\"low|medium|high\","
            . "\"time\":\"morning|afternoon|evening|mixed\"}\n50/50 gender, unique, bios in {$langLabel}.";
        try {
            $r = $this->ai->chat($sys, [['role'=>'user','content'=>"Generate {$count} profiles."]], '', $wid, 0.9, 3000);
            $text = trim($r['content'] ?? '');
            if (preg_match('/\[.*\]/s', $text, $m)) $text = $m[0];
            $p = json_decode($text, true);
            return is_array($p) ? $p : [];
        } catch (\Throwable $e) { return []; }
    }

    private function expandProfiles(array $templates, int $target, string $lang): array
    {
        $personas = ['motivator','questioner','expert','newbie','storyteller','challenger'];
        $activities = ['low','medium','high'];
        $times = ['morning','afternoon','evening','mixed'];
        foreach ($templates as &$t) {
            if (!in_array($t['persona']??'', $personas)) $t['persona'] = $personas[array_rand($personas)];
            if (!in_array($t['activity']??'', $activities)) $t['activity'] = 'medium';
            if (!in_array($t['time']??'', $times)) $t['time'] = 'mixed';
        }
        unset($t);
        if (count($templates) >= $target) return array_slice($templates, 0, $target);

        $fDe = ['Anna','Lukas','Marie','Jonas','Laura','Felix','Sophie','Tim','Clara','Nico','Jan','Lisa','Markus','Sara','Peter','Julia','Tom','Emma','Daniel','Nina','Max','Lena','Ben','Mia','Paul','Hanna','Finn','Lea','Leon','Sarah','Elias','Amelie','Noah','Emilia','Luis','Johanna','David','Lara','Jakob','Charlotte','Hannah','Moritz','Ida','Theo','Greta','Oscar','Klara','Anton','Frieda','Hugo','Nele','Erik','Mila','Oskar','Romy','Timo','Alina','Jona','Lilli','Hannes'];
        $fEn = ['James','Emily','Michael','Sarah','David','Emma','Chris','Olivia','Alex','Sophie','Ryan','Jessica','Daniel','Rachel','Kevin','Ashley','Brandon','Lauren','Tyler','Madison','Jake','Megan','Nathan','Hannah','Ethan','Chloe','Mason','Abigail','Logan','Grace','Aiden','Lily','Lucas','Zoe','Owen','Ella','Caleb','Nora','Dylan','Aria','Liam','Harper','Carter','Riley','Jack','Layla','Luke','Stella','Henry','Violet','Wyatt','Hazel','Leo','Aurora','Grayson','Savannah','Jack','Penelope','Sebastian','Brooklyn'];
        $lDe = ['M\u{00fc}ller','Schmidt','Weber','Fischer','Meyer','Wagner','Becker','Hoffmann','Schulz','Koch','Richter','Klein','Braun','Zimmermann','Kr\u{00fc}ger','Werner','Hartmann','Schwarz','Schmitt','Lange','Lehmann','Krause','Schreiber','Wolf','Frank','Berger','Kaiser','Fuchs','Scholz','Vogel'];
        $lEn = ['Smith','Johnson','Williams','Brown','Jones','Miller','Davis','Wilson','Moore','Taylor','Anderson','Thomas','Jackson','White','Harris','Martin','Thompson','Garcia','Robinson','Clark','Lewis','Walker','Hall','Allen','Young','King','Wright','Lopez','Hill','Scott'];

        $firsts = $lang === 'en' ? $fEn : $fDe;
        $lasts = $lang === 'en' ? $lEn : $lDe;
        $usedSet = [];
        foreach ($templates as $t) $usedSet[$t['name'] ?? ''] = true;
        $all = $templates;
        $suffix = 0; // Suffix-Z\u{00e4}hler f\u{00fc}r Fallback wenn Namen aufgebraucht
        $failStreak = 0;

        while (count($all) < $target) {
            $tpl = $templates[array_rand($templates)];
            $name = $firsts[array_rand($firsts)] . ' ' . $lasts[array_rand($lasts)];

            // Wenn Name schon vergeben: Suffix anh\u{00e4}ngen statt Endlosschleife
            if (isset($usedSet[$name])) {
                $failStreak++;
                if ($failStreak > 30) {
                    $suffix++;
                    $name = $firsts[array_rand($firsts)] . ' ' . $lasts[array_rand($lasts)] . ' ' . chr(64 + (($suffix % 26) + 1));
                    $failStreak = 0;
                }
                if (isset($usedSet[$name])) continue;
            } else {
                $failStreak = 0;
            }

            $usedSet[$name] = true;
            $all[] = [
                'name' => $name,
                'persona' => $personas[array_rand($personas)],
                'bio' => $tpl['bio'] ?? '',
                'writing_style' => $tpl['writing_style'] ?? '',
                'interests' => $tpl['interests'] ?? '',
                'activity' => $activities[array_rand($activities)],
                'time' => $times[array_rand($times)],
            ];
        }
        return $all;
    }
}
