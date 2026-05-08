<?php
/**
 * glulando.de — Community AutoPost Controller v7.7 (LITE Phase 3.5)
 * v7.7 (2026-05-09): + AiComplianceTextRules am Ende des System-Prompts.
 *       EU KI-VO Art. 50 + UWG: KI-Identitaetsklarstellung,
 *       Werbekennzeichnung Affiliate-Links, vorsichtige Preisaussagen.
 * v7.6 (2026-05-04): + AiErrorHelper-Integration. preview/testNow/generate
 *       liefern 503 mit error_code=AI_KEY_MISSING wenn der Tenant keinen
 *       AI-Key hat (statt generischer 500). Frontend zeigt Toast mit
 *       Link auf /admin/integrations.
 * v7.5: Featured-Produkt-Boost im Affiliate-Block.
 *       1) SQL-Fix: Aktionsprodukte (valid_until > NOW) UND Featured-Produkte
 *          (featured_until > NOW) landen IMMER in den Top-5 — kein Zufall mehr.
 *       2) Featured-Marker im Prompt: bei Featured-Produkten bekommt die KI
 *          einen starken Push-Hinweis. Bei "halbwegs passendem" Thema empfehlen.
 *       3) Reihenfolge: featured > aktion > priority > random.
 * v7.4: + Affiliate-Button statt Roh-Link.
 * v7.3: + Affiliate-Empfehlungen aus product_catalog (category='affiliate').
 * v7.2: + FORMAT-Regeln im Prompt: Hook + Absaetze + Frage am Ende
 * v7.1: + Polls + Challenges
 * v7.0: cronAutoPost() + Kurs/Produkt-Integration mit Links
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiComplianceTextRules;
use Glulando\Services\AiService;
use Glulando\Services\AiErrorHelper;
use Glulando\Services\ChallengeEvaluatorService;

class CommunityAutoPostController
{
    private Database $db;
    /** v7.6: Sentinel - wird in generatePostContent() gesetzt wenn AI-Key fehlt */
    private bool $lastErrorWasMissingKey = false;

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
                    autopost_use_courses, autopost_use_products, autopost_allow_affiliate,
                    autopost_allow_polls, autopost_allow_challenges, autopost_challenge_credits,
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
            'autopost_allow_affiliate' => 0,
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
            'autopost_allow_affiliate' => 'int',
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
        if (!$result) {
            if ($this->lastErrorWasMissingKey) { AiErrorHelper::respondMissingKey(); return; }
            Response::error('KI konnte keinen Post generieren.', 500); return;
        }
        Response::success(['content' => $result['content'], 'course_id' => $result['course_id']]);
    }

    public function testNow(array $params = []): void
    {
        $wid = $this->webappId();
        $this->ensureConfigRow($wid);
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $result = $this->generatePostContent($wid, $cfg);
        if (!$result) {
            if ($this->lastErrorWasMissingKey) { AiErrorHelper::respondMissingKey(); return; }
            Response::error('KI konnte keinen Post generieren.', 500); return;
        }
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
        for ($i = 0; $i < $count; $i++) {
            $result = $this->generatePostContent($wid, $cfg);
            if (!$result) continue;
            $schedAt = date('Y-m-d H:i:s', $dayStart + $winStart + ($i * $interval));
            $spId = $this->db->insert(
                "INSERT INTO scheduled_posts (webapp_id, user_id, content, media_url, media_type, status, scheduled_at, recurrence) VALUES (?,?,?,NULL,'none','scheduled',?,'none')",
                [$wid, $userId, $result['content'], $schedAt]
            );
            $posts[] = ['id' => $spId, 'content' => $result['content'], 'scheduled_at' => $schedAt];
        }
        if (empty($posts)) {
            if ($this->lastErrorWasMissingKey) { AiErrorHelper::respondMissingKey(); return; }
            Response::error('KI konnte keine Posts generieren.', 500); return;
        }
        Response::success(['posts' => $posts, 'count' => count($posts)], count($posts) . ' Posts geplant.');
    }

    /* ═══ CRON: Automatisches Posten ═══ */

    public static function cronAutoPost(): int
    {
        $db = Database::getInstance();
        $configs = $db->query(
            "SELECT webapp_id, autopost_days, autopost_time, autopost_time_end, autopost_last_run
             FROM community_ai_config WHERE autopost_enabled = 1"
        );
        $today = (int)date('N'); $now = date('H:i'); $count = 0;
        foreach ($configs as $row) {
            $wid = (int)$row->webapp_id;
            $days = array_map('intval', explode(',', $row->autopost_days ?: '1,3,5'));
            if (!in_array($today, $days)) continue;
            $tStart = $row->autopost_time ?: '09:00';
            $tEnd   = $row->autopost_time_end ?: '20:00';
            if ($now < $tStart || $now > $tEnd) continue;
            if ($row->autopost_last_run && date('Y-m-d', strtotime($row->autopost_last_run)) === date('Y-m-d')) continue;
            try {
                $ctrl = new self();
                $cfg = $db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
                $result = $ctrl->generatePostContent($wid, $cfg);
                if (!$result) continue;
                $userId = $ctrl->getAdminUserId($wid);
                if (!$userId) continue;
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

    private function generatePostContent(int $wid, ?object $cfg, string $topic = ''): ?array
    {
        $campaign = $cfg?->autopost_campaign_type ?? 'mixed';
        $tone     = trim($cfg?->autopost_tone ?? '') ?: 'motivierend und locker';
        $topics   = trim($topic ?: ($cfg?->autopost_topics ?? '')) ?: 'allgemeine Community-Themen';
        $campDesc = self::$CAMPAIGNS[$campaign] ?? self::$CAMPAIGNS['mixed'];

        $adminRow  = $this->db->queryOne(
            "SELECT u.name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
        );
        $coachName = trim(($adminRow->first_name ?? '') ?: ($adminRow->name ?? 'Coach'));

        $useCourses     = (int)($cfg?->autopost_use_courses ?? 0);
        $useProducts    = (int)($cfg?->autopost_use_products ?? 0);
        $allowAffiliate = (int)($cfg?->autopost_allow_affiliate ?? 0);
        $allowPolls     = (int)($cfg?->autopost_allow_polls ?? 0);
        $allowChall     = (int)($cfg?->autopost_allow_challenges ?? 0);
        $courseBlock    = ($useCourses || $useProducts) ? $this->buildCourseBlock($wid, $useCourses, $useProducts) : '';
        $affiliateBlock = $allowAffiliate ? $this->buildAffiliateBlock($wid) : '';

        $sys  = "Du bist {$coachName}, Coach dieser Community. Schreibe einen authentischen Community-Post auf Deutsch.";
        $sys .= "\n\nKAMPAGNEN-MODUS: {$campDesc}";
        $sys .= "\nTONALITAET: {$tone}";
        $sys .= "\nTHEMA: {$topics}";
        if ($courseBlock)    $sys .= "\n\n{$courseBlock}";
        if ($affiliateBlock) $sys .= "\n\n{$affiliateBlock}";
        $sys .= "\n\nREGELN: Max 800 Zeichen. Max 2 Emojis. Duzen. NUR Post-Text, keine Ueberschrift, kein Label, keine Markdown-Sterne.";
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
        if ($affiliateBlock) {
            $sys .= "\n\nAFFILIATE-EMPFEHLUNG: Wenn ein Affiliate-Produkt zum Post-Thema passt, erwaehne es natuerlich. Sei ehrlich — nicht jeder Post braucht eine Empfehlung. Bei Aktionen (\xF0\x9F\x94\xA5) leicht bevorzugen, bei Featured-Produkten (\xE2\xAD\x90) STARK bevorzugen.";
            $sys .= "\nWICHTIG: Schreibe KEINEN Link in den Text! Der Klick-Button mit Link erscheint AUTOMATISCH unter dem Post. Erwaehne das Produkt nur namentlich (z.B. \"FunnelCockpit\" oder \"das Tool von Klick-Tipp\").";
            $sys .= "\nAm ENDE schreiben: AFFILIATE_ID:123|BUTTON:KurzLabel";
            $sys .= "\nLabel max. 22 Zeichen, klar und konkret. Beispiele: \"FunnelCockpit ansehen\", \"Mehr erfahren\", \"Jetzt testen\", \"Zum Angebot\".";
            $sys .= "\nWenn keine Empfehlung passt: AFFILIATE_ID:0|BUTTON:0";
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

        // v7.7: EU KI-VO Art. 50 + UWG - Pflicht-Regeln am Ende
        try { $sys .= AiComplianceTextRules::block('auto_post', $coachName, true); } catch (\Throwable $e) {}

        try {
            $ai     = new AiService();
            $model  = $ai->resolveModel($wid, 'coaching');
            $result = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe den Post.']], $model, $wid, 0.85, 500);
            $text   = trim($result['content'] ?? '');
            if (!$text) return null;

            $courseId = null; $affiliateId = null; $affiliateBtnLabel = null;
            $poll = null; $isChall = false;

            if (preg_match('/KURS_ID:(\d+)/i', $text, $m)) {
                $courseId = (int)$m[1] ?: null;
                $text = trim(preg_replace('/\n?KURS_ID:\d+/i', '', $text));
            }
            // v7.4: AFFILIATE_ID:123|BUTTON:Label  (BUTTON-Teil optional, fallback auf Produktname)
            if (preg_match('/AFFILIATE_ID:(\d+)(?:\s*\|\s*BUTTON:\s*([^\r\n|]+))?/i', $text, $m)) {
                $affiliateId = (int)$m[1] ?: null;
                if (!empty($m[2])) {
                    $lbl = trim($m[2]);
                    if ($lbl !== '' && $lbl !== '0') $affiliateBtnLabel = mb_substr($lbl, 0, 30);
                }
                $text = trim(preg_replace('/\n?AFFILIATE_ID:\d+(?:\s*\|\s*BUTTON:[^\r\n|]+)?/i', '', $text));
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
            return [
                'content'                => $text,
                'course_id'              => $courseId,
                'affiliate_id'           => $affiliateId,
                'affiliate_button_label' => $affiliateBtnLabel,
                'poll'                   => $poll,
                'is_challenge'           => $isChall,
            ];
        } catch (\Throwable $e) {
            error_log("[AutoPost] AI Error wid={$wid}: " . $e->getMessage());
            // v7.6: Sentinel setzen damit Caller 503 mit error_code zurueckgeben kann
            if (AiErrorHelper::isMissingKey($e)) {
                $this->lastErrorWasMissingKey = true;
            }
            return null;
        }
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

    /**
     * v7.5: Liefert Top-5 aktive Affiliate-Produkte als KI-Prompt-Block.
     * SQL-Boost: featured_until > NOW UND valid_until > NOW landen IMMER
     * in den Top-5 — kein Zufall mehr.
     * Featured-Produkte bekommen einen starken Push-Hinweis im Prompt.
     */
    private function buildAffiliateBlock(int $wid): string
    {
        $rows = $this->db->query(
            "SELECT id, name, ai_pitch_hint, price_eur, valid_until, featured_until
             FROM product_catalog
             WHERE webapp_id = ? AND category = 'affiliate' AND source = 'digistore24' AND active = 1
             ORDER BY
               (featured_until IS NOT NULL AND featured_until > NOW()) DESC,
               (valid_until    IS NOT NULL AND valid_until    > NOW()) DESC,
               priority DESC,
               RAND()
             LIMIT 5",
            [$wid]
        );
        if (empty($rows)) return '';
        $now = time();
        $lines = ['VERFUEGBARE AFFILIATE-PRODUKTE (max. 1 Empfehlung pro Post — nur wenn das Thema passt):'];
        foreach ($rows as $r) {
            $price = (float)($r->price_eur ?? 0);
            $ps = $price > 0 ? ' (' . number_format($price, 0, ',', '.') . ' EUR)' : '';
            $line  = "- [ID:{$r->id}] \"{$r->name}\"{$ps}";
            if (!empty($r->ai_pitch_hint)) {
                $line .= "\n  Wann empfehlen: " . mb_substr($r->ai_pitch_hint, 0, 200);
            }
            // v7.5: Featured-Boost (stark) — Admin hat dieses Produkt explizit gepusht
            if (!empty($r->featured_until)) {
                $endTs = strtotime($r->featured_until);
                if ($endTs && $endTs > $now) {
                    $line .= "\n  \xE2\xAD\x90 DIESE WOCHE GEPUSHT vom Coach — bei nur halbwegs passendem Thema STARK BEVORZUGEN!";
                }
            }
            // Aktion-Boost (leicht) — Live-Countdown wird automatisch gerendert
            if (!empty($r->valid_until)) {
                $endTs = strtotime($r->valid_until);
                if ($endTs && $endTs > $now) {
                    $until = date('d.m.Y H:i', $endTs);
                    $line .= "\n  \xF0\x9F\x94\xA5 AKTION endet {$until} — bei passendem Thema bevorzugen. Live-Countdown wird automatisch eingeblendet.";
                }
            }
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }

    /* ═══ Helper ═══ */

    private function insertPost(int $wid, int $userId, array $result): int
    {
        $linkedType = !empty($result['course_id']) ? 'course' : null;
        $linkedId   = !empty($result['course_id']) ? (int)$result['course_id'] : null;
        $metadata = ['type' => 'autopost'];
        if (!empty($result['poll'])) $metadata['poll'] = $result['poll'];

        // v7.4: Affiliate-Empfehlung mit Button-Label + optionalem Auto-Countdown
        if (!empty($result['affiliate_id'])) {
            $aff = $this->db->queryOne(
                "SELECT name, valid_until, affiliate_promo_url FROM product_catalog
                 WHERE id = ? AND webapp_id = ? AND category = 'affiliate' AND active = 1",
                [(int)$result['affiliate_id'], $wid]
            );
            if ($aff) {
                $metadata['affiliate_product_id'] = (int)$result['affiliate_id'];
                if (!empty($result['affiliate_button_label'])) {
                    $metadata['affiliate_button_label'] = $result['affiliate_button_label'];
                }
                if (!empty($aff->valid_until)) {
                    $endTs = strtotime($aff->valid_until);
                    if ($endTs && $endTs > time()) {
                        $metadata['countdown_target']       = date('c', $endTs);
                        $metadata['countdown_label']        = 'Aktion endet';
                        $metadata['countdown_emoji']        = "\xF0\x9F\x94\xA5";
                        $metadata['countdown_url']          = $aff->affiliate_promo_url ?: '';
                        $metadata['countdown_cta_expires']  = date('c', $endTs);
                        $metadata['countdown_expired_text'] = "Diese Aktion ist nicht mehr verf\u{00fc}gbar.";
                    }
                }
            }
        }

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, likes_count, comments_count, is_pinned, is_ai_generated, linked_type, linked_id, metadata, created_at, last_activity_at)
             VALUES (?,?,?,NULL,'none',0,0,0,1,?,?,?,NOW(),NOW())",
            [$wid, $userId, $result['content'], $linkedType, $linkedId, json_encode($metadata, JSON_UNESCAPED_UNICODE)]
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
