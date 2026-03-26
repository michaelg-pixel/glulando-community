<?php
/**
 * glulando.de — Community AutoPost Controller v4.0
 * v4.0: + analyzeEngagement() — letzte 50 Posts analysieren
 *       + Engagement-Analyse als KI-Kontext fuer smartere Posts
 *       + getAnalytics() API fuer Dashboard-Widget + Bericht
 * v3.0: + Umfragen + Challenges
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\PushService;

class CommunityAutoPostController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function getConfig(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $cfg = $this->db->queryOne("SELECT autopost_enabled, autopost_frequency, autopost_days, autopost_time, autopost_tone, autopost_topics, autopost_use_courses, autopost_use_products, autopost_allow_polls, autopost_allow_challenges, autopost_challenge_credits, autopost_last_run FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        Response::success(['config' => $cfg ? (array)$cfg : [
            'autopost_enabled'=>0,'autopost_frequency'=>3,'autopost_days'=>'1,3,5',
            'autopost_time'=>'09:00','autopost_tone'=>'','autopost_topics'=>'',
            'autopost_use_courses'=>1,'autopost_use_products'=>1,
            'autopost_allow_polls'=>1,'autopost_allow_challenges'=>1,'autopost_challenge_credits'=>5,
            'autopost_last_run'=>null
        ]]);
    }

    public function saveConfig(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $fields = ['autopost_enabled','autopost_frequency','autopost_days','autopost_time','autopost_tone','autopost_topics','autopost_use_courses','autopost_use_products','autopost_allow_polls','autopost_allow_challenges','autopost_challenge_credits'];
        $existing = $this->db->queryOne("SELECT id FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        if ($existing) {
            $sets = []; $vals = [];
            foreach ($fields as $f) { if (array_key_exists($f, $input)) { $sets[] = "$f = ?"; $vals[] = $input[$f]; } }
            if (!empty($sets)) { $vals[] = $wid; $this->db->execute("UPDATE community_ai_config SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE webapp_id = ?", $vals); }
        } else {
            $this->db->insert("INSERT INTO community_ai_config (webapp_id, enabled, autopost_enabled, autopost_frequency, autopost_days, autopost_time, autopost_tone, autopost_topics, autopost_use_courses, autopost_use_products, autopost_allow_polls, autopost_allow_challenges, autopost_challenge_credits, created_at) VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())", [
                $wid, $input['autopost_enabled']??0, $input['autopost_frequency']??3,
                $input['autopost_days']??'1,3,5', $input['autopost_time']??'09:00',
                $input['autopost_tone']??'', $input['autopost_topics']??'',
                $input['autopost_use_courses']??1, $input['autopost_use_products']??1,
                $input['autopost_allow_polls']??1, $input['autopost_allow_challenges']??1, $input['autopost_challenge_credits']??5
            ]);
        }
        Response::success(null, 'Gespeichert.');
    }

    public function preview(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $post = $this->generatePost($wid, trim($input['topic'] ?? ''));
        if (!$post) { Response::error('KI konnte keinen Post generieren.', 500); return; }
        Response::success(['content' => $post]);
    }

    public function testNow(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $content = $this->generatePost($wid);
        if (!$content) { Response::error('KI konnte keinen Post generieren.', 500); return; }
        $adminId = (int)$user->sub;
        $postId = $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, 0, 0, 0, NOW())", [$wid, $adminId, $content]);
        $this->db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [$wid]);
        $pushResult = self::notifyMembers($wid, $content, $adminId);
        Response::success(['content' => $content, 'post_id' => $postId, 'push_sent' => $pushResult]);
    }

    public function generate(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $count = min(7, max(1, (int)($input['count'] ?? 3)));
        $posts = [];
        for ($i = 0; $i < $count; $i++) { $c = $this->generatePost($wid, '', $posts); if ($c) $posts[] = $c; }
        if (empty($posts)) { Response::error('Fehler', 500); return; }
        $adminId = $this->getAdminId($wid);
        $cfg = $this->db->queryOne("SELECT autopost_days, autopost_time FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $scheduled = $this->scheduleOnDays($posts, explode(',', $cfg->autopost_days ?? '1,3,5'), $cfg->autopost_time ?? '09:00');
        $ids = [];
        foreach ($scheduled as $item) {
            $id = $this->db->insert("INSERT INTO scheduled_posts (webapp_id, user_id, content, status, scheduled_at, created_at) VALUES (?, ?, ?, 'scheduled', ?, NOW())", [$wid, $adminId, $item['content'], $item['date']]);
            $ids[] = ['id' => $id, 'content' => mb_substr($item['content'], 0, 100), 'scheduled_at' => $item['date']];
        }
        $this->db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [$wid]);
        Response::success(['posts' => $ids, 'count' => count($ids)]);
    }

    /** GET /admin/community-autopost/analytics — Engagement-Analyse der letzten 50 Posts */
    public function getAnalytics(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $analytics = self::analyzeEngagement($wid);
        Response::success($analytics);
    }

    /** Statische Analyse — wird auch vom Weekly Report genutzt */
    public static function analyzeEngagement(int $wid): array
    {
        $db = Database::getInstance();
        $posts = $db->query("SELECT p.id, p.content, p.comments_count, p.likes_count, p.created_at,
            (SELECT COUNT(*) FROM post_reactions WHERE post_id = p.id) as reaction_count
            FROM posts p WHERE p.webapp_id = ? ORDER BY p.created_at DESC LIMIT 50", [$wid]);

        if (empty($posts)) return ['total'=>0,'avg_reactions'=>0,'avg_comments'=>0,'top_posts'=>[],'low_posts'=>[],'trend'=>'keine Daten','recommendation'=>''];

        $totalReactions = 0; $totalComments = 0;
        $scored = [];
        foreach ($posts as $p) {
            $reactions = (int)($p->reaction_count ?? $p->likes_count ?? 0);
            $comments = (int)($p->comments_count ?? 0);
            $score = $reactions * 2 + $comments * 3;
            $totalReactions += $reactions;
            $totalComments += $comments;
            $scored[] = ['id'=>$p->id, 'content'=>mb_substr($p->content, 0, 100), 'reactions'=>$reactions, 'comments'=>$comments, 'score'=>$score, 'date'=>$p->created_at];
        }

        $cnt = count($posts);
        $avgReactions = round($totalReactions / $cnt, 1);
        $avgComments = round($totalComments / $cnt, 1);

        usort($scored, fn($a,$b) => $b['score'] - $a['score']);
        $top = array_slice($scored, 0, 5);
        $low = array_slice(array_reverse($scored), 0, 5);

        // Trend: letzte 10 vs. vorherige 10
        $recent10 = array_slice($scored, 0, min(10, $cnt));
        $prev10 = array_slice($scored, 10, 10);
        $avgRecent = count($recent10) ? array_sum(array_column($recent10, 'score')) / count($recent10) : 0;
        $avgPrev = count($prev10) ? array_sum(array_column($prev10, 'score')) / count($prev10) : 0;
        $trend = 'stabil';
        if ($avgPrev > 0) {
            $change = (($avgRecent - $avgPrev) / $avgPrev) * 100;
            if ($change > 15) $trend = 'steigend (+' . round($change) . '%)';
            elseif ($change < -15) $trend = 'fallend (' . round($change) . '%)';
        }

        // Erkennung: enthalten Top-Posts bestimmte Muster?
        $topContent = implode(' ', array_column($top, 'content'));
        $hasChallenge = preg_match('/challenge|wettbewerb|gewinn|credits/i', $topContent);
        $hasPoll = preg_match('/umfrage|abstimm|reagiert|option/i', $topContent);
        $hasQuestion = preg_match('/\?/', $topContent);

        $rec = [];
        if ($hasChallenge) $rec[] = 'Challenges kommen gut an — weiter einsetzen';
        if ($hasPoll) $rec[] = 'Umfragen erzeugen Engagement — Frequenz beibehalten';
        if ($hasQuestion) $rec[] = 'Fragen generieren Kommentare — immer eine Frage am Ende';
        if ($trend === 'fallend') $rec[] = 'Engagement sinkt — mehr interaktive Formate (Challenges, Umfragen) einsetzen';
        if ($avgComments < 1) $rec[] = 'Wenig Kommentare — provokantere Fragen stellen';

        return [
            'total' => $cnt,
            'avg_reactions' => $avgReactions,
            'avg_comments' => $avgComments,
            'trend' => $trend,
            'top_posts' => $top,
            'low_posts' => $low,
            'recommendations' => $rec,
            'patterns' => ['challenges_work' => $hasChallenge, 'polls_work' => $hasPoll, 'questions_work' => $hasQuestion],
        ];
    }

    public static function cronAutoPost(): int
    {
        $db = Database::getInstance();
        $configs = $db->query("SELECT c.webapp_id, c.autopost_days, c.autopost_time, c.autopost_last_run FROM community_ai_config c WHERE c.autopost_enabled = 1 AND c.autopost_frequency > 0");
        if (empty($configs)) return 0;
        $now = new \DateTime(); $today = (int)$now->format('N'); $hour = (int)$now->format('H');
        $count = 0;
        foreach ($configs as $cfg) {
            if (!in_array($today, array_map('intval', explode(',', $cfg->autopost_days ?: '1,3,5')))) continue;
            if ($hour !== (int)substr($cfg->autopost_time ?: '09:00', 0, 2)) continue;
            if ($cfg->autopost_last_run && (new \DateTime($cfg->autopost_last_run))->format('Y-m-d') === $now->format('Y-m-d')) continue;
            $ctrl = new self(); $content = $ctrl->generatePost((int)$cfg->webapp_id);
            if (!$content) continue;
            $adminId = $ctrl->getAdminId((int)$cfg->webapp_id);
            if (!$adminId) continue;
            $db->insert("INSERT INTO posts (webapp_id, user_id, content, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, 0, 0, 0, NOW())", [(int)$cfg->webapp_id, $adminId, $content]);
            $db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [(int)$cfg->webapp_id]);
            self::notifyMembers((int)$cfg->webapp_id, $content, $adminId);
            $count++;
        }
        return $count;
    }

    private static function notifyMembers(int $wid, string $postContent, int $adminId): int
    {
        try {
            $db = Database::getInstance();
            $admin = $db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$adminId]);
            $coachName = $admin ? ($admin->first_name ?: $admin->name) : 'Coach';
            $preview = mb_substr(strip_tags($postContent), 0, 80);
            if (mb_strlen($postContent) > 80) $preview .= '...';
            $push = new PushService();
            $r = $push->sendToWebApp($wid, ['title'=>"{$coachName} hat etwas gepostet",'body'=>$preview,'url'=>'/dashboard','tag'=>'autopost-'.date('YmdH')]);
            return $r['sent'] ?? 0;
        } catch (\Throwable $e) { return 0; }
    }

    private function generatePost(int $wid, string $topic = '', array $existingPosts = []): ?string
    {
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $context = [];

        // v4.0: Engagement-Analyse der letzten 50 Posts als KI-Kontext
        $analytics = self::analyzeEngagement($wid);
        if ($analytics['total'] > 5) {
            $engBlock = "ENGAGEMENT-ANALYSE (letzte {$analytics['total']} Posts):\n";
            $engBlock .= "- Durchschnitt: {$analytics['avg_reactions']} Reaktionen, {$analytics['avg_comments']} Kommentare pro Post\n";
            $engBlock .= "- Trend: {$analytics['trend']}\n";
            if (!empty($analytics['top_posts'])) {
                $engBlock .= "- TOP-POSTS (mache mehr davon):\n";
                foreach (array_slice($analytics['top_posts'], 0, 3) as $tp) {
                    $engBlock .= "  * \"{$tp['content']}\" ({$tp['reactions']}R, {$tp['comments']}K)\n";
                }
            }
            if (!empty($analytics['low_posts'])) {
                $engBlock .= "- SCHWACHE POSTS (vermeide diesen Stil):\n";
                foreach (array_slice($analytics['low_posts'], 0, 2) as $lp) {
                    $engBlock .= "  * \"{$lp['content']}\" ({$lp['reactions']}R, {$lp['comments']}K)\n";
                }
            }
            if (!empty($analytics['recommendations'])) {
                $engBlock .= "- EMPFEHLUNGEN: " . implode('; ', $analytics['recommendations']);
            }
            $context[] = $engBlock;
        }

        // Letzte Posts (Duplikat-Vermeidung)
        $recent = $this->db->query("SELECT content FROM posts WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 15", [$wid]);
        $recentTexts = array_map(fn($p) => mb_substr($p->content, 0, 80), $recent ?: []);
        if (!empty($recentTexts)) $context[] = "LETZTE POSTS (NICHT wiederholen):\n- " . implode("\n- ", $recentTexts);
        if (!empty($existingPosts)) $context[] = "BEREITS GENERIERT:\n- " . implode("\n- ", array_map(fn($p) => mb_substr($p, 0, 80), $existingPosts));

        // Kurse, Webinare, VSLs, Produkte
        if (!$cfg || $cfg->autopost_use_courses) {
            $courses = $this->db->query("SELECT title, description FROM courses WHERE webapp_id = ? AND status = 'published' LIMIT 5", [$wid]);
            if (!empty($courses)) $context[] = "KURSE:\n" . implode("\n", array_map(fn($c) => "- {$c->title}: " . mb_substr($c->description ?? '', 0, 80), $courses));
        }
        $webinars = $this->db->query("SELECT title, description FROM webinars WHERE webapp_id = ? AND status IN ('active','published','live') LIMIT 5", [$wid]);
        if (!empty($webinars)) $context[] = "WEBINARE:\n" . implode("\n", array_map(fn($w) => "- {$w->title}: " . mb_substr($w->description ?? '', 0, 80), $webinars));
        $vsls = $this->db->query("SELECT title, headline FROM vsls WHERE webapp_id = ? AND status IN ('active','published') LIMIT 5", [$wid]);
        if (!empty($vsls)) $context[] = "VIDEOS:\n" . implode("\n", array_map(fn($v) => "- {$v->title}: " . mb_substr($v->headline ?? '', 0, 80), $vsls));
        if (!$cfg || $cfg->autopost_use_products) {
            $products = $this->db->query("SELECT name, description FROM product_catalog WHERE webapp_id = ? AND active = 1 LIMIT 5", [$wid]);
            if (!empty($products)) $context[] = "PRODUKTE:\n" . implode("\n", array_map(fn($p) => "- {$p->name}: " . mb_substr($p->description ?? '', 0, 60), $products));
        }
        // RAG
        if (!$cfg || $cfg->use_rag) {
            try { $rag = new RagService(); $chunks = $rag->retrieve($wid, $topic ?: $this->pickRagQuery($cfg));
                if (!empty($chunks)) $context[] = "EXPERTENWISSEN:\n" . $rag->buildContextBlock($chunks);
            } catch (\Throwable $e) {}
        }
        // Member-Stats
        $total = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'member'", [$wid]);
        $active = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'member' AND last_login_at > DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        if ($total && (int)$total->cnt > 0) $context[] = "COMMUNITY: {$total->cnt} Members, " . ($active->cnt ?? 0) . " aktiv.";

        $topicHint = '';
        if ($topic) { $topicHint = "THEMA: {$topic}"; }
        elseif ($cfg && !empty($cfg->autopost_topics)) { $t = json_decode($cfg->autopost_topics, true) ?: explode(',', $cfg->autopost_topics); if (!empty($t)) $topicHint = "THEMA (waehle eins): " . implode(', ', array_map('trim', $t)); }

        $admin = $this->db->queryOne("SELECT first_name, name FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'admin' LIMIT 1", [$wid]);
        $coachName = $admin->first_name ?: $admin->name ?: 'Coach';
        $tone = ($cfg && !empty($cfg->autopost_tone)) ? $cfg->autopost_tone : 'motivierend, authentisch, nahbar';

        $allowPolls = $cfg->autopost_allow_polls ?? 1;
        $allowChallenges = $cfg->autopost_allow_challenges ?? 1;
        $challengeCredits = (int)($cfg->autopost_challenge_credits ?? 5);

        $postTypes = ['einen normalen Post (Tipp, Erfahrung, Frage, Motivation)'];
        if ($allowPolls) $postTypes[] = 'eine UMFRAGE';
        if ($allowChallenges) $postTypes[] = 'eine CHALLENGE ({$challengeCredits} Credits Belohnung)';

        $typeInst = count($postTypes) > 1 ? "POST-TYP (waehle basierend auf Engagement-Analyse):\n" . implode("\n", array_map(fn($t,$i)=>($i+1).") ".$t, $postTypes, array_keys($postTypes))) . "\nBevorzuge Formate die laut Analyse gut ankommen!" : '';

        $fmt = '';
        if ($allowPolls) $fmt .= "\nUMFRAGE: Frage + 2-4 Optionen, Members stimmen per Reaktion ab.";
        if ($allowChallenges) $fmt .= "\nCHALLENGE: Catchy Titel, klare Aufgabe, Deadline, {$challengeCredits} Credits Belohnung.";

        $sys = "Du bist {$coachName}, Coach einer Online-Community.\n\nTONALITAET: {$tone}\n" .
            ($topicHint ? "{$topicHint}\n" : '') . ($typeInst ? "\n{$typeInst}\n" : '') .
            implode("\n\n", $context) .
            "\n\nREGELN:\n- 3-8 Saetze, authentisch, Duzen\n- Orientiere dich an der Engagement-Analyse: mache mehr von dem was funktioniert\n- Kurs/Webinar/VSL erwaehnen wenn passend (kein harter Verkauf)\n- 1-3 Hashtags\n- Kein Marketing-Sprech\n- NUR Post-Text" . $fmt;

        try { $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
            $r = $ai->chat($sys, [['role'=>'user','content'=>'Schreibe einen neuen Community-Post.']], $model, $wid, 0.9);
            $text = trim($r['content'] ?? ''); return !empty($text) ? $text : null;
        } catch (\Throwable $e) { error_log("[AutoPost] AI: " . $e->getMessage()); return null; }
    }

    private function pickRagQuery(?object $cfg): string
    {
        $q = ['Tipps fuer Erfolg', 'Motivation', 'Fehler vermeiden', 'Mindset', 'Produktivitaet'];
        if ($cfg && !empty($cfg->autopost_topics)) { $t = json_decode($cfg->autopost_topics, true) ?: explode(',', $cfg->autopost_topics); if (!empty($t)) $q = array_map('trim', $t); }
        return $q[array_rand($q)];
    }

    private function scheduleOnDays(array $posts, array $days, string $time): array
    {
        $r = []; $d = new \DateTime('tomorrow'); $i = 0;
        for ($x = 0; $x < 30 && $i < count($posts); $x++) { if (in_array((int)$d->format('N'), $days)) { $r[] = ['content' => $posts[$i], 'date' => $d->format('Y-m-d').' '.$time.':00']; $i++; } $d->modify('+1 day'); }
        return $r;
    }

    private function getAdminId(int $wid): ?int { $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]); return $a ? (int)$a->id : null; }
    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webappId(object $user): int { $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine WebApp.', 404); exit; } return (int)$w->id; }
}
