<?php
/**
 * glulando.de — Community AutoPost Controller v7.5
 * v7.5: + Serien-Kontext gegen Dubletten
 *        → letzte KI-Posts (14 Tage) gehen als "schon gepostet" in den Prompt
 *        → Themen-Rotation: pro Post EIN Schwerpunktthema, reihum durch die Liste
 *        → explizites Variations-Gebot fuer den Einstieg
 * v7.4: FIX Cron laeuft nur noch fuer existierende, aktive WebApps
 *        → JOIN webapps (status='active') statt reinem autopost_enabled-Filter
 *        → Admin-Check VOR dem KI-Call (kein Token-Verbrauch fuer Karteileichen)
 * v7.3: FIX cronAutoPost() respektiert autopost_frequency
 *        → Tageszaehler (COUNT posts metadata.type='autopost') statt 1x/Tag-Guard
 *        → Mindestabstand = Zeitfenster / frequency
 * v7.2: + FORMAT-Regeln im Prompt: Hook + Absaetze + Frage am Ende
 * v7.1: + Polls, Challenges, Punkte statt Credits im Prompt
 * v7.0: cronAutoPost() + Kurs/Produkt-Integration mit Links
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\ChallengeEvaluatorService;

class CommunityAutoPostController
{
    private Database $db;

    private static array $CAMPAIGNS = [
        'mixed'         => 'Abwechslungsreicher Mix: Tips, Fragen, Motivation, Erfahrungen.',
        'value_8020'    => 'VERKAUFSKAMPAGNE 80/20: 80% Mehrwert, 20% sanfte Produktempfehlungen.',
        'launch'        => 'LAUNCH-KAMPAGNE: Teaser, Reveal, Social Proof, Last-Call.',
        'storytelling'  => 'STORYTELLING-SERIE: Persoenliche Geschichten und Transformationen.',
        'expert_series' => 'EXPERT-SERIE: Deep-Dive Wissen, Grundlagen bis Profi-Tipps.',
        'engagement'    => 'ENGAGEMENT-BOOST: Fragen, Umfragen, Diskussionen — maximale Interaktion.',
        'onboarding'    => 'WILLKOMMENS-KAMPAGNE: Neue Mitglieder abholen und integrieren.',
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /* ═══ API Endpoints ═══ */

    public function getConfig(array $params = []): void
    {
        $wid = $this->webappId();
        $cfg = $this->db->queryOne(
            "SELECT autopost_enabled, autopost_mode, autopost_frequency, autopost_days,
                    autopost_time, autopost_time_end, autopost_tone, autopost_topics,
                    autopost_campaign_type, autopost_autopilot, autopost_autopilot_reason,
                    autopost_use_courses, autopost_use_products, autopost_allow_polls,
                    autopost_allow_challenges, autopost_challenge_credits,
                    autopost_challenge_2nd_credits, autopost_challenge_participation_credits,
                    autopost_challenge_budget_weekly, autopost_challenge_max_participants,
                    autopost_comment_enabled, autopost_comment_count,
                    autopost_comment_delay_min, autopost_comment_delay_max,
                    autopost_comment_style, autopost_last_run
             FROM community_ai_config WHERE webapp_id = ?", [$wid]
        );
        $data = $cfg ? (array)$cfg : [
            'autopost_enabled' => 0, 'autopost_mode' => 'both',
            'autopost_frequency' => 3, 'autopost_days' => '1,3,5',
            'autopost_time' => '09:00', 'autopost_time_end' => '20:00',
            'autopost_tone' => '', 'autopost_topics' => '',
            'autopost_campaign_type' => 'mixed', 'autopost_autopilot' => 0,
            'autopost_use_courses' => 0, 'autopost_use_products' => 0,
            'autopost_comment_enabled' => 1, 'autopost_comment_count' => 2,
            'autopost_comment_delay_min' => 5, 'autopost_comment_delay_max' => 30,
            'autopost_comment_style' => 'mixed',
            'autopost_challenge_credits' => 5, 'autopost_challenge_2nd_credits' => 2,
            'autopost_challenge_participation_credits' => 1,
            'autopost_challenge_budget_weekly' => 20, 'autopost_challenge_max_participants' => 10,
        ];
        $data['campaigns'] = array_keys(self::$CAMPAIGNS);
        Response::success(['config' => $data]);
    }

    public function saveConfig(array $params = []): void
    {
        $wid = $this->webappId();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $fields = [
            'autopost_enabled' => 'int', 'autopost_mode' => 'string',
            'autopost_frequency' => 'int', 'autopost_days' => 'string',
            'autopost_time' => 'string', 'autopost_time_end' => 'string',
            'autopost_tone' => 'string', 'autopost_topics' => 'string',
            'autopost_campaign_type' => 'string', 'autopost_autopilot' => 'int',
            'autopost_use_courses' => 'int', 'autopost_use_products' => 'int',
            'autopost_allow_polls' => 'int', 'autopost_allow_challenges' => 'int',
            'autopost_challenge_credits' => 'int', 'autopost_challenge_2nd_credits' => 'int',
            'autopost_challenge_participation_credits' => 'int',
            'autopost_challenge_budget_weekly' => 'int',
            'autopost_challenge_max_participants' => 'int',
            'autopost_comment_enabled' => 'int', 'autopost_comment_count' => 'int',
            'autopost_comment_delay_min' => 'int', 'autopost_comment_delay_max' => 'int',
            'autopost_comment_style' => 'string',
        ];
        $sets = []; $vals = [];
        foreach ($fields as $f => $type) {
            if (!array_key_exists($f, $input)) continue;
            $sets[] = "$f = ?";
            $vals[] = $type === 'int' ? (int)$input[$f] : trim((string)$input[$f]);
        }
        if (empty($sets)) { Response::error('Keine Felder.', 422); return; }
        $this->db->execute("INSERT IGNORE INTO community_ai_config (webapp_id) VALUES (?)", [$wid]);
        $vals[] = $wid;
        $this->db->execute("UPDATE community_ai_config SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE webapp_id = ?", $vals);
        Response::success(null, 'Gespeichert.');
    }

    public function preview(array $params = []): void
    {
        $wid = $this->webappId();
        $this->ensureConfigRow($wid);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $result = $this->generatePostContent($wid, $cfg, $input['topic'] ?? '');
        if (!$result) { Response::error('KI konnte keinen Post generieren.', 500); return; }
        Response::success(['content' => $result['content'], 'course_id' => $result['course_id']]);
    }

    public function testNow(array $params = []): void
    {
        $wid = $this->webappId();
        $this->ensureConfigRow($wid);
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $result = $this->generatePostContent($wid, $cfg);
        if (!$result) { Response::error('KI konnte keinen Post generieren.', 500); return; }
        $userId = $this->getAdminUserId($wid);
        $postId = $this->insertPost($wid, $userId, $result);
        $this->db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [$wid]);
        Response::success(['content' => $result['content'], 'post_id' => $postId], 'Post erstellt.');
    }

    public function generate(array $params = []): void
    {
        $wid = $this->webappId();
        $this->ensureConfigRow($wid);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $count = min(max((int)($input['count'] ?? 3), 1), 10);
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $userId = $this->getAdminUserId($wid);
        $dayStart  = strtotime('tomorrow 00:00:00');
        $timeStart = ($cfg->autopost_time ?? '09:00') ?: '09:00';
        $timeEnd   = ($cfg->autopost_time_end ?? '20:00') ?: '20:00';
        $winStart  = strtotime($timeStart) - strtotime('today');
        $winEnd    = strtotime($timeEnd) - strtotime('today');
        $interval  = $count > 1 ? (int)(($winEnd - $winStart) / ($count - 1)) : 0;
        $posts = [];
        $drafts = [];
        for ($i = 0; $i < $count; $i++) {
            // $i als Rotations-Offset + bereits erzeugte Entwuerfe als Dubletten-Sperre
            $result = $this->generatePostContent($wid, $cfg, '', $i, $drafts);
            if (!$result) continue;
            $drafts[] = $result['content'];
            $schedAt = date('Y-m-d H:i:s', $dayStart + $winStart + ($i * $interval));
            $spId = $this->db->insert(
                "INSERT INTO scheduled_posts (webapp_id, user_id, content, media_url, media_type, status, scheduled_at, recurrence) VALUES (?,?,?,NULL,'none','scheduled',?,'none')",
                [$wid, $userId, $result['content'], $schedAt]
            );
            $posts[] = ['id' => $spId, 'content' => $result['content'], 'scheduled_at' => $schedAt];
        }
        if (empty($posts)) { Response::error('KI konnte keine Posts generieren.', 500); return; }
        Response::success(['posts' => $posts, 'count' => count($posts)], count($posts) . ' Posts geplant.');
    }

    /* ═══ CRON: Automatisches Posten ═══ */

    /**
     * v7.4: Nur existierende WebApps mit status='active'.
     *       community_ai_config wird beim Loeschen einer WebApp nicht mit
     *       aufgeraeumt — ohne JOIN laeuft der Cron durch Karteileichen.
     *       Ausserdem: Admin-Check vor dem KI-Call statt danach.
     *
     * v7.3: Respektiert autopost_frequency (= Posts pro Tag).
     *   1. Tageszaehler — wie viele autopost-Posts existieren heute schon?
     *   2. Mindestabstand — Zeitfenster / frequency (5 Min Toleranz fuer Cron-Drift)
     */
    public static function cronAutoPost(): int
    {
        $db = Database::getInstance();
        $configs = $db->query(
            "SELECT c.webapp_id, c.autopost_days, c.autopost_time, c.autopost_time_end,
                    c.autopost_frequency, c.autopost_last_run
             FROM community_ai_config c
             JOIN webapps w ON w.id = c.webapp_id AND w.status = 'active'
             WHERE c.autopost_enabled = 1"
        );
        $today = (int)date('N'); $now = date('H:i'); $count = 0;
        foreach ($configs as $row) {
            $wid = (int)$row->webapp_id;
            $days = array_map('intval', explode(',', $row->autopost_days ?: '1,3,5'));
            if (!in_array($today, $days)) continue;
            $tStart = $row->autopost_time ?: '09:00';
            $tEnd   = $row->autopost_time_end ?: '20:00';
            if ($now < $tStart || $now > $tEnd) continue;

            $freq = max(1, min(24, (int)($row->autopost_frequency ?? 1)));

            // 1. Tages-Kontingent aufgebraucht?
            $doneRow = $db->queryOne(
                "SELECT COUNT(*) AS c FROM posts
                 WHERE webapp_id = ? AND DATE(created_at) = CURDATE()
                   AND JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.type')) = 'autopost'", [$wid]
            );
            if ((int)($doneRow->c ?? 0) >= $freq) continue;

            // 2. Mindestabstand seit letztem Post eingehalten?
            $winSec  = max(3600, strtotime($tEnd) - strtotime($tStart));
            $slotSec = (int)($winSec / $freq) - 300;
            if ($row->autopost_last_run && strtotime($row->autopost_last_run) > time() - $slotSec) continue;

            try {
                $ctrl = new self();
                // Autor zuerst pruefen — sonst verbrennt der KI-Call Tokens fuer
                // einen Post, der mangels Admin ohnehin verworfen wird.
                $userId = $ctrl->getAdminUserId($wid);
                if (!$userId) continue;
                $cfg = $db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
                $result = $ctrl->generatePostContent($wid, $cfg);
                if (!$result) continue;
                $ctrl->insertPost($wid, $userId, $result);
                $db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [$wid]);
                $count++;
            } catch (\Throwable $e) {
                error_log("[AutoPost-Cron] wid={$wid}: " . $e->getMessage());
            }
        }
        return $count;
    }

    /* ═══ Post-Generierung ═══ */

    /**
     * @param string $topic     Explizites Thema (Preview) — hebelt die Rotation aus
     * @param int    $rotOffset Verschiebt die Themen-Rotation (fuer Batch-Generierung)
     * @param array  $drafts    Noch nicht gespeicherte Entwuerfe aus demselben Batch
     */
    private function generatePostContent(int $wid, ?object $cfg, string $topic = '', int $rotOffset = 0, array $drafts = []): ?array
    {
        $campaign = $cfg?->autopost_campaign_type ?? 'mixed';
        $tone     = trim($cfg?->autopost_tone ?? '') ?: 'motivierend und locker';
        $campDesc = self::$CAMPAIGNS[$campaign] ?? self::$CAMPAIGNS['mixed'];

        // v7.5: EIN Schwerpunktthema pro Post statt der kompletten Liste
        $topicsRaw = trim($cfg?->autopost_topics ?? '');
        $topics    = trim($topic) ?: $this->pickTopic($topicsRaw, $wid, $rotOffset);
        if ($topics === '') $topics = 'allgemeine Community-Themen';

        $adminRow  = $this->db->queryOne(
            "SELECT u.name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
        );
        $coachName = trim(($adminRow->first_name ?? '') ?: ($adminRow->name ?? 'Coach'));

        $useCourses    = (int)($cfg?->autopost_use_courses ?? 0);
        $useProducts   = (int)($cfg?->autopost_use_products ?? 0);
        $allowPolls    = (int)($cfg?->autopost_allow_polls ?? 0);
        $allowChall    = (int)($cfg?->autopost_allow_challenges ?? 0);
        $courseBlock   = ($useCourses || $useProducts) ? $this->buildCourseBlock($wid, $useCourses, $useProducts) : '';
        $recentBlock   = $this->buildRecentPostsBlock($wid, 8, $drafts);

        $sys  = "Du bist {$coachName}, Coach dieser Community. Schreibe einen authentischen Community-Post auf Deutsch.";
        $sys .= "\n\nKAMPAGNEN-MODUS: {$campDesc}";
        $sys .= "\nTONALITAET: {$tone}";
        $sys .= "\nTHEMA (Schwerpunkt fuer genau diesen Post): {$topics}";
        if ($courseBlock) $sys .= "\n\n{$courseBlock}";
        if ($recentBlock) $sys .= "\n\n{$recentBlock}";
        $sys .= "\n\nREGELN: Max 800 Zeichen. Max 2 Emojis. Duzen. NUR Post-Text, keine Ueberschrift, kein Label, keine Markdown-Sterne.";
        $sys .= "\n\nVARIATION (PFLICHT): Der Einstieg muss sich klar von den oben gelisteten Posts unterscheiden.";
        $sys .= "\nVerbotene Einstiege: \"Mir faellt auf\", \"Viele von uns\", \"Kennst du das\" sowie jede Formulierung aus der Liste oben.";
        $sys .= "\nWechsle die Bauform: mal eine konkrete Szene, mal eine Zahl, mal eine direkte Frage, mal ein Satz aus einem Gespraech, mal ein Widerspruch zu einer verbreiteten Annahme.";
        $sys .= "\n\nFORMAT (PFLICHT — wirkt wie ein echter Social-Media-Post):";
        $sys .= "\n1. HOOK: Starte mit 1 kurzem Satz der neugierig macht oder ein Problem benennt.";
        $sys .= "\n2. LEERZEILE (\\n\\n).";
        $sys .= "\n3. HAUPTTEIL: 1-2 Absaetze, max. 3 Saetze pro Absatz. Trenne Absaetze mit \\n\\n.";
        $sys .= "\n4. LEERZEILE (\\n\\n).";
        $sys .= "\n5. ABSCHLUSS: Frage an die Community ODER kurzer CTA — auf eigener Zeile.";
        $sys .= "\nKein einziger Block-Text. Lieber kurze Saetze und Atempausen.";
        if ($courseBlock) {
            $sys .= "\n\nWenn du einen Kurs/Produkt empfiehlst, baue den EXAKTEN Link natuerlich in den Text ein. Nicht jeder Post muss empfehlen.";
            $sys .= "\nSchreibe am ENDE: KURS_ID:123 (oder KURS_ID:0)";
        }
        if ($allowPolls) {
            $sys .= "\n\nUMFRAGEN ERLAUBT: Du darfst gelegentlich (max. 1 von 4 Posts) eine Umfrage einbauen. Format am ENDE des Posts:\nPOLL:Frage hier?|Option 1|Option 2|Option 3";
            $sys .= "\nMax 4 Optionen. Wenn keine Umfrage: POLL:0";
        }
        if ($allowChall) {
            $cw = (int)($cfg?->autopost_challenge_credits ?? 5);
            $sys .= "\n\nCHALLENGES ERLAUBT: Du darfst gelegentlich (max. 1 von 5 Posts) eine Mini-Challenge erstellen.";
            $sys .= "\nFordere zur Teilnahme im Kommentarbereich auf (z.B. 'Schreibt eure beste X in die Kommentare'). Sieger erhalten {$cw} Punkte fuer Kurse, Deadline 5 Tage. Erwaehne die Punkte natuerlich im Text.";
            $sys .= "\nAm ENDE schreiben: CHALLENGE:1 (oder CHALLENGE:0 wenn keine)";
        }

        try {
            $ai     = new AiService();
            $model  = $ai->resolveModel($wid, 'coaching');
            $result = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe den Post.']], $model, $wid, 0.9, 500);
            $text   = trim($result['content'] ?? '');
            if (!$text) return null;

            $courseId = null; $poll = null; $isChall = false;
            if (preg_match('/KURS_ID:(\d+)/i', $text, $m)) {
                $courseId = (int)$m[1] ?: null;
                $text = trim(preg_replace('/\n?KURS_ID:\d+/i', '', $text));
            }
            if (preg_match('/POLL:(.+)/i', $text, $m)) {
                $raw = trim($m[1]);
                if ($raw !== '0' && strpos($raw, '|') !== false) {
                    $parts = array_map('trim', explode('|', $raw));
                    $q = array_shift($parts);
                    $opts = array_slice(array_filter($parts), 0, 4);
                    if ($q && count($opts) >= 2) $poll = ['question' => $q, 'options' => array_values($opts), 'votes' => []];
                }
                $text = trim(preg_replace('/\n?POLL:.+/i', '', $text));
            }
            if (preg_match('/CHALLENGE:(\d)/i', $text, $m)) {
                $isChall = ((int)$m[1] === 1);
                $text = trim(preg_replace('/\n?CHALLENGE:\d/i', '', $text));
            }
            return ['content' => $text, 'course_id' => $courseId, 'poll' => $poll, 'is_challenge' => $isChall];
        } catch (\Throwable $e) {
            error_log("[AutoPost] AI Error wid={$wid}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * v7.5: Themen-Rotation.
     * Zaehlt die bisherigen AutoPosts und waehlt daraus reihum ein Thema aus der
     * Komma-Liste. Damit ist die gesamte Liste einmal durch, bevor sich eines
     * wiederholt — statt dass die KI bei jedem Call frei aus 15 Themen greift
     * und dabei zu den immer gleichen zwei oder drei tendiert.
     */
    private function pickTopic(string $topicsRaw, int $wid, int $offset = 0): string
    {
        $list = array_values(array_filter(array_map('trim', explode(',', $topicsRaw)), fn($t) => $t !== ''));
        if (count($list) < 2) return $topicsRaw;
        $done = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM posts
             WHERE webapp_id = ?
               AND JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.type')) = 'autopost'", [$wid]
        );
        $idx = ((int)($done->c ?? 0) + $offset) % count($list);
        return $list[$idx];
    }

    /**
     * v7.5: Anti-Dubletten-Kontext.
     * Liefert die Einstiegszeilen der letzten AutoPosts, damit die KI weiss,
     * was sie schon geschrieben hat. Ohne das entsteht keine Serie, sondern
     * eine Reihe unabhaengiger Posts mit denselben Satzanfaengen.
     */
    private function buildRecentPostsBlock(int $wid, int $limit = 8, array $drafts = []): string
    {
        $limit = max(1, min(20, $limit));
        $rows = $this->db->query(
            "SELECT content FROM posts
             WHERE webapp_id = ?
               AND JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.type')) = 'autopost'
               AND created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
             ORDER BY created_at DESC LIMIT {$limit}", [$wid]
        );
        $lines = [];
        foreach ($drafts as $d) {
            $first = trim(explode("\n", trim((string)$d))[0]);
            if ($first !== '') $lines[] = '- ' . mb_substr($first, 0, 110);
        }
        foreach ($rows as $r) {
            $first = trim(explode("\n", trim((string)$r->content))[0]);
            if ($first !== '') $lines[] = '- ' . mb_substr($first, 0, 110);
        }
        if (empty($lines)) return '';
        return "BEREITS GEPOSTET (letzte 14 Tage) — weder Thema noch Einstieg wiederholen:\n" . implode("\n", $lines);
    }

    private function buildCourseBlock(int $wid, bool $courses, bool $products): string
    {
        $lines = [];
        $tn = $this->db->queryOne("SELECT subdomain FROM tenants WHERE id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$wid]);
        $sub = $tn->subdomain ?? 'app';
        $base = "https://{$sub}.glulando.de";

        if ($courses) {
            $rows = $this->db->query(
                "SELECT c.id, c.title, c.description, c.price,
                        pc.purchase_url, pc.price_eur, pc.ai_pitch_hint
                 FROM courses c
                 LEFT JOIN product_catalog pc ON pc.ref_course_id = c.id AND pc.webapp_id = c.webapp_id AND pc.active = 1
                 WHERE c.webapp_id = ? AND c.status = 'published' ORDER BY RAND() LIMIT 3", [$wid]
            );
            if ($rows) {
                $lines[] = "VERFUEGBARE KURSE (empfiehl max. 1 pro Post):";
                foreach ($rows as $r) {
                    $url = $r->purchase_url ?: "{$base}/courses/{$r->id}";
                    $price = (float)($r->price_eur ?: $r->price ?: 0);
                    $ps = $price > 0 ? number_format($price, 0, ',', '.') . ' EUR' : 'kostenlos';
                    $desc = mb_substr($r->description ?? '', 0, 100);
                    $lines[] = "- [ID:{$r->id}] \"{$r->title}\" ({$ps}) — {$desc}";
                    $lines[] = "  Link: {$url}";
                    if ($r->ai_pitch_hint) $lines[] = "  Pitch-Tipp: " . mb_substr($r->ai_pitch_hint, 0, 120);
                }
            }
        }
        if ($products) {
            $rows = $this->db->query(
                "SELECT name, description, price_eur, purchase_url
                 FROM product_catalog
                 WHERE webapp_id = ? AND active = 1 AND ref_course_id IS NULL ORDER BY RAND() LIMIT 2", [$wid]
            );
            if ($rows) {
                $lines[] = "\nVERFUEGBARE PRODUKTE:";
                foreach ($rows as $r) {
                    $ps = $r->price_eur ? number_format((float)$r->price_eur, 0, ',', '.') . ' EUR' : '';
                    $lines[] = "- \"{$r->name}\" {$ps}" . ($r->purchase_url ? " — Link: {$r->purchase_url}" : '');
                }
            }
        }
        return empty($lines) ? '' : implode("\n", $lines);
    }

    /* ═══ Helper ═══ */

    private function insertPost(int $wid, int $userId, array $result): int
    {
        $linkedType = $result['course_id'] ? 'course' : null;
        $linkedId   = $result['course_id'] ?: null;
        $metadata = ['type' => 'autopost'];
        if (!empty($result['poll'])) $metadata['poll'] = $result['poll'];
        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, likes_count, comments_count, is_pinned, is_ai_generated, linked_type, linked_id, metadata, created_at, last_activity_at)
             VALUES (?,?,?,NULL,'none',0,0,0,1,?,?,?,NOW(),NOW())",
            [$wid, $userId, $result['content'], $linkedType, $linkedId, json_encode($metadata)]
        );
        if (!empty($result['is_challenge']) && $postId) {
            try { ChallengeEvaluatorService::forceTrackChallenge($wid, $postId); }
            catch (\Throwable $e) { error_log("[AutoPost] Challenge track: " . $e->getMessage()); }
        }
        return (int)$postId;
    }

    private function getAdminUserId(int $wid): int
    {
        $row = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]
        );
        return $row ? (int)$row->id : (int)($GLOBALS['auth_user']->sub ?? 0);
    }

    private function ensureConfigRow(int $wid): void
    {
        $this->db->execute("INSERT IGNORE INTO community_ai_config (webapp_id) VALUES (?)", [$wid]);
    }

    private function webappId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        $uid = (int)$u->sub;
        $sa  = ($u->role ?? '') === 'superadmin';
        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if (!$override && !empty($GLOBALS['webapp_id'])) $override = (int)$GLOBALS['webapp_id'];
        if (!$override) {
            $row = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($row && $row->active_webapp_id) $override = (int)$row->active_webapp_id;
        }
        if ($override) {
            $w = $sa
                ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$override])
                : $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ? AND t.owner_user_id = ? AND w.status = 'active'", [$override, $uid]);
            if ($w) return (int)$w->id;
        }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}
