<?php
/**
 * glulando.de — Community AutoPost Controller v9.5 (LITE Phase 3.6)
 * v9.5 (2026-07-25): FIX Wiederholungen. Der Prompt kannte die bisherigen
 *      Posts nicht -> die KI startete fast jeden Post mit derselben Floskel
 *      ("Kennst du das Gefuehl, wenn ...") und behandelte Themen doppelt
 *      (z.B. zweimal Heisshunger). Fix ueber neuen PostVarietyGuard v1.0:
 *      1) promptBlock() haengt die Einstiegssaetze der letzten 12 KI-Posts
 *         (posts + geplante scheduled_posts) als Negativliste in den
 *         System-Prompt, verbietet die typischen Floskeln und gibt pro Post
 *         einen rotierenden HOOK-STIL vor.
 *      2) isDuplicate() prueft den fertigen Text gegen die letzten 20 Posts
 *         (Aehnlichkeit erster Satz + Wortprofil) — nur im automatischen
 *         Pfad (Cron/geplante Posts, $strict=true). Preview/TestNow bleiben
 *         unveraendert, damit der Admin nie einen Fehler statt Post sieht.
 *      3) generate() versucht pro geplantem Post bis zu 2x, damit ein
 *         verworfenes Duplikat nicht die Anzahl reduziert.
 *      Rein additiv, fail-silent: faellt PostVarietyGuard aus, laeuft alles
 *      exakt wie v9.4.
 * v9.4 (2026-07-20): + Gezielte Post-Quelle. preview() und testNow() nehmen
 *      optional source_id (aus knowledge_sources). Ist source_id gesetzt,
 *      nutzt generatePostContent() NICHT die globale RAG-Vektorsuche, sondern
 *      den Rohtext GENAU dieser Quelle (RagService::getSourceText) als
 *      WISSENSBASIS-Block -> der Post basiert garantiert auf diesem einen
 *      Video/Dokument. Rein additiv: ohne source_id exakt wie v9.3. Cron
 *      unveraendert (nutzt weiter themen-getriebene Vektorsuche).
 * v9.3 (2026-07-05): + Wissensbasis (RAG) im Auto-Post-Prompt. Neuer
 *      buildRagBlock(): holt via RagService v2.0 (MySQL-Vektorsuche) bis zu
 *      3 relevante Chunks passend zu autopost_topics (Fallback: Nische) und
 *      haengt sie als WISSENSBASIS-Block in den System-Prompt — gleiche
 *      Schicht wie bei den KI-Experten (RagEnforcer). Rein additiv: bei
 *      rag_enabled=0, fehlendem OpenAI-Key oder 0 Treffern liefert die
 *      Methode '' und der Post laeuft exakt wie v9.2. Kein DB/Parsing-Change.
 * v9.2 (2026-06-26): FIX KI-Experten wurden als Auto-Post-Autor gewaehlt.
 *      pickAiAuthor() selektierte per RAND() JEDEN aktiven KI-Member
 *      (is_ai_agent=1) — auch KI-Experten (specialty IS NOT NULL), die laut
 *      Architektur (FakeMemberCronService v5.5) NUR reaktiv kommentieren, nie
 *      eigene Posts erstellen sollen. Folge: Auto-Posts erschienen unter einem
 *      Experten-Profil, obwohl Experten nicht posten duerfen. Fix:
 *      + "AND specialty IS NULL" -> nur regulaere Fake-Member werden Autor.
 *      Existiert kein regulaerer Fake-Member, liefert pickAiAuthor() null ->
 *      Fallback auf Coach-Account (Verhalten wie ohne KI-Autor). Identische
 *      Aenderung in AutopilotService v1.5. Nur die SELECT-Query + Docblock
 *      geaendert, sonst identisch zu v9.1.
 * v9.1 (2026-06-12): FIX "Nur KI-Kommentare"-Modus wurde im Cron ignoriert.
 *      cronAutoPost() selektierte autopost_mode NICHT und erstellte daher
 *      auch bei autopost_mode='comments' weiterhin KI-Posts. Fix: Query
 *      laedt autopost_mode mit; Configs mit mode='comments' werden im Loop
 *      uebersprungen (continue) -> nur Posts werden unterdrueckt, die
 *      KI-Kommentar-Logik (SpaceAutoReplyService / comment_auto_reply_queue,
 *      gesteuert ueber enabled + auto_reply_mode) bleibt unberuehrt.
 *      Verhalten fuer mode='posts'/'both' exakt identisch. Nur diese zwei
 *      Stellen geaendert, sonst identisch zu v9.0.
 * v9.0 (2026-06-03): FIX Themen-Drift. generatePostContent() zog die
 *      Community-Nische (webapps.niche) NICHT in den Prompt — nur
 *      autopost_topics. Bei leerem autopost_topics fiel der Prompt auf
 *      "allgemeine Community-Themen" zurueck -> KI riet und produzierte
 *      generischen Affiliate/Geld-Content (z.B. in einer Eltern-Community
 *      "Top-KI-Tools fuers Affiliate-Business"). Fix: Nische wird immer
 *      geladen und als verbindliche NISCHE-Leitplanke in den System-Prompt
 *      gesetzt — auch wenn autopost_topics gefuellt ist (Topics praezisieren,
 *      Nische begrenzt). Nur Prompt-Aufbau geaendert, keine DB/Parsing-Logik.
 * v8.9 (2026-06-03): enforce()-Aufruf um $wid erweitert -> AdvertLabelEnforcer
 *      v1.3 autoLinkNamedResources(): nennt die KI einen echten Resource-Titel
 *      in Anfuehrungszeichen ohne /resources/{id}-Link, wird der Link jetzt
 *      automatisch nachgetragen (kein toter PDF-Verweis mehr im Feed).
 * v8.8 (2026-06-01): Prompt-Substanz fuer Public Community Layer. REGELN-Zeile:
 *      Mindestlaenge 850-1200 Zeichen (~130-170 Woerter) statt nur "Max 800".
 *      HAUPTTEIL: mind. EIN konkreter umsetzbarer Tipp/Schritt statt reinem
 *      Motivations-Snippet. max_tokens 500->700 (Platz fuer laengere Posts).
 *      Ziel: Auto-Posts ranking-faehig auf glulando.de/c/{tenant}/ statt
 *      duenner Content. Nur Prompt-Text + Token-Limit geaendert, keine
 *      Logik/Parsing/DB betroffen.
 * v8.7 (2026-05-29): + AiPostQualityFilter::passes() vor Return in
 *      generatePostContent(). Blockt KI-Posts ohne Substanz
 *      ("Hier sind die besten Affiliate-Produkte..." ohne Folge-Inhalt).
 *      Letzte Schicht VOR insertPost - rejected Posts werden gar nicht erst
 *      veroeffentlicht. Greift fuer alle drei Pfade: testNow, generate, cronAutoPost.
 * v8.6 (2026-05-27): FIX KI-Auto-Posts liefen unter dem ECHTEN Coach-Account
 *      (user_id des Admins, Klarname + echtes Foto). insertPost() setzte nie
 *      fake_member_id / display_name_override / avatar_url_override. Fix:
 *      pickAiAuthor() waehlt einen aktiven KI-Experten (fake_community_member)
 *      als sichtbaren Autor; Prompt-Identitaet + INSERT nutzen ihn. Fallback
 *      auf Admin nur wenn KEIN KI-Experte existiert (Verhalten wie vorher).
 *      Betraf bei webapp 1 ~143 Posts -> bei Kaeufer-Communities verhindert.
 *      Ausserdem: generate() (geplante Posts) speichert is_ai_generated + den
 *      KI-Autor in scheduled_posts -> beide Publish-Pfade (publishNow +
 *      run.php::publishScheduledPosts) zeigen den Experten statt des Admins.
 * v8.5 (2026-05-21): FIX Additional Communities. getAdminUserId() und die
 *      Coach-Namen-Abfrage in generatePostContent() loesten den Admin ueber
 *      users.tenant_id = webapp.tenant_id auf. Bei Additional Communities
 *      (ein Admin besitzt mehrere Tenants/Webapps) hat der Owner-User aber
 *      einen ANDEREN tenant_id -> Join leer -> Cron loggte "Kein Admin-User"
 *      und postete nie. Fix: zuerst ueber tenants.owner_user_id aufloesen,
 *      Fallback bleibt die alte tenant_id-Logik. Betraf alle Kaeufer mit
 *      mehr als einer Community.
 * v8.4 (2026-05-19): + ResourceUsageTracker::track() am Ende von insertPost()
 *      (Stufe 3 Smart-Rotation). Jeder KI-Auto-Post der einen /resources/{id}
 *      Link enthaelt aktualisiert last_linked_at -> AntiHallucinationGuard
 *      bevorzugt beim naechsten Call andere Resources.
 * v8.3 (2026-05-19): + AntiHallucinationGuard im System-Prompt aktiviert.
 *      KI darf nur noch ECHTE pdf_resources, courses und affiliate-products
 *      verlinken. Bei leerer Library: KI postet reinen Wissens-Content ohne
 *      jeden CTA. Verhindert "lade meine Checkliste"-Halluzinationen.
 * v8.2 (2026-05-19): Cron-Bugfix (autopost_frequency wurde ignoriert).
 * v8.1 (2026-05-18): + Poll-Insight-Block.
 * v8.0: Fix affiliate toggle: saveConfig() setzt compliance_opt_in=1
 *      automatisch wenn autopost_allow_affiliate aktiviert wird.
 * v7.9: + AdvertLabelEnforcer auf finalem Post-Content (UWG §5a Abs. 4).
 * v7.8: saveConfig() prueft AiSellingComplianceGuard (Compliance-Gate).
 * v7.7: + AiComplianceTextRules am Ende des System-Prompts.
 * v7.6: + AiErrorHelper-Integration.
 * v7.5: Featured-Produkt-Boost im Affiliate-Block.
 * v7.4: + Affiliate-Button statt Roh-Link.
 * v7.3: + Affiliate-Empfehlungen aus product_catalog.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AdvertLabelEnforcer;
use Glulando\Services\AiComplianceTextRules;
use Glulando\Services\AiPostQualityFilter;
use Glulando\Services\AiSellingComplianceGuard;
use Glulando\Services\AiService;
use Glulando\Services\AiErrorHelper;
use Glulando\Services\AntiHallucinationGuard;
use Glulando\Services\ChallengeEvaluatorService;
use Glulando\Services\PostVarietyGuard;
use Glulando\Services\RagService;
use Glulando\Services\ResourceUsageTracker;

class CommunityAutoPostController
{
    private Database $db;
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
        $data['compliance_opt_in'] = AiSellingComplianceGuard::canEnrichWithAffiliate($wid);
        Response::success(['config' => $data]);
    }

    public function saveConfig(array $params = []): void
    {
        $wid   = $this->webappId();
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

        if (isset($input['autopost_allow_affiliate'])) {
            $sets[] = 'compliance_opt_in = ?';
            $vals[] = (int)$input['autopost_allow_affiliate'] === 1 ? 1 : 0;
            AiSellingComplianceGuard::clearCache();
        }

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
        $sourceId = (int)($input['source_id'] ?? 0); // v9.4: gezielte Quelle
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $result = $this->generatePostContent($wid, $cfg, $input['topic'] ?? '', $sourceId);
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
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $sourceId = (int)($input['source_id'] ?? 0); // v9.4: gezielte Quelle
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $result = $this->generatePostContent($wid, $cfg, '', $sourceId);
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
            // v9.5: bis zu 2 Versuche — verworfene Duplikate sollen die Anzahl
            // der geplanten Posts nicht reduzieren.
            $result = null;
            for ($try = 0; $try < 2 && !$result; $try++) {
                $result = $this->generatePostContent($wid, $cfg, '', 0, true);
            }
            if (!$result) continue;
            $schedAt = date('Y-m-d H:i:s', $dayStart + $winStart + ($i * $interval));
            // v8.6: KI-Autor mitspeichern, damit beide Publish-Pfade
            // (publishNow + run.php::publishScheduledPosts) den Experten statt
            // des Admins als sichtbaren Autor uebernehmen.
            $spAuthor = $result['author'] ?? null;
            $spId = $this->db->insert(
                "INSERT INTO scheduled_posts (webapp_id, user_id, content, media_url, media_type, status, scheduled_at, recurrence, is_ai_generated, fake_member_id, display_name_override, avatar_url_override) VALUES (?,?,?,NULL,'none','scheduled',?,'none',1,?,?,?)",
                [$wid, $userId, $result['content'], $schedAt, $spAuthor['id'] ?? null, $spAuthor['name'] ?? null, $spAuthor['avatar'] ?? null]
            );
            $posts[] = ['id' => $spId, 'content' => $result['content'], 'scheduled_at' => $schedAt];
            // v8.4: Track-Usage auch fuer scheduled_posts (Stufe 3)
            ResourceUsageTracker::track($wid, $result['content']);
        }
        if (empty($posts)) {
            if ($this->lastErrorWasMissingKey) { AiErrorHelper::respondMissingKey(); return; }
            Response::error('KI konnte keine Posts generieren.', 500); return;
        }
        Response::success(['posts' => $posts, 'count' => count($posts)], count($posts) . ' Posts geplant.');
    }

    public static function cronAutoPost(): int
    {
        $db = Database::getInstance();
        // v9.1: autopost_mode mitselektieren, damit der "Nur KI-Kommentare"-
        // Modus (mode='comments') keine Posts mehr erzeugt.
        $configs = $db->query(
            "SELECT webapp_id, autopost_mode, autopost_days, autopost_time, autopost_time_end,
                    autopost_last_run, autopost_frequency
             FROM community_ai_config WHERE autopost_enabled = 1"
        );
        $today = (int)date('N'); $now = date('H:i'); $count = 0;

        foreach ($configs as $row) {
            // v9.1: "Nur KI-Kommentare" -> Cron erstellt KEINE Posts. Die
            // KI-Kommentar-Logik laeuft unabhaengig (enabled + auto_reply_mode).
            if (($row->autopost_mode ?? 'both') === 'comments') continue;

            $wid  = (int)$row->webapp_id;
            $freq = max(1, (int)($row->autopost_frequency ?: 1));
            $days = array_map('intval', explode(',', $row->autopost_days ?: '1,3,5'));
            if (!in_array($today, $days)) continue;
            $tStart = $row->autopost_time     ?: '09:00';
            $tEnd   = $row->autopost_time_end ?: '20:00';
            if ($now < $tStart || $now > $tEnd) continue;

            $todayRow = $db->queryOne(
                "SELECT COUNT(*) AS c FROM posts
                 WHERE webapp_id = ? AND is_ai_generated = 1
                   AND DATE(created_at) = CURDATE()
                   AND metadata LIKE '%\"type\":\"autopost\"%'",
                [$wid]
            );
            $todayPosted = $todayRow ? (int)$todayRow->c : 0;
            if ($todayPosted >= $freq) continue;

            $winSec = max(3600, strtotime($tEnd) - strtotime($tStart));
            $gapSec = (int)floor($winSec / $freq);
            if ($row->autopost_last_run) {
                $sinceLast = time() - strtotime($row->autopost_last_run);
                if ($sinceLast < (int)($gapSec * 0.9)) continue;
            }

            try {
                $ctrl = new self();
                $cfg  = $db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
                // v9.5: strict=true -> Duplikat-Guard aktiv. Wird ein Duplikat
                // verworfen, bleibt autopost_last_run unveraendert und der
                // naechste Cron-Lauf versucht es erneut.
                $result = $ctrl->generatePostContent($wid, $cfg, '', 0, true);
                if (!$result) {
                    self::logCronError($db, $wid, 'AI-Generierung lieferte kein Ergebnis (AI-Key, Quality-Filter oder Duplikat)');
                    continue;
                }
                $userId = $ctrl->getAdminUserId($wid);
                if (!$userId) {
                    self::logCronError($db, $wid, 'Kein Admin-User in dieser Community gefunden');
                    continue;
                }
                $ctrl->insertPost($wid, $userId, $result);
                $db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [$wid]);
                $count++;
            } catch (\Throwable $e) {
                self::logCronError($db, $wid, 'Exception: ' . $e->getMessage());
            }
        }
        return $count;
    }

    private static function logCronError(Database $db, int $wid, string $msg): void
    {
        error_log("[AutoPost-Cron] wid={$wid}: {$msg}");
        try {
            $db->execute(
                "INSERT INTO autopilot_log (webapp_id, action_type, description, credits_used, created_at)
                 VALUES (?, 'feed_post', ?, 0, NOW())",
                [$wid, 'AutoPost-Fehler: ' . mb_substr($msg, 0, 480)]
            );
        } catch (\Throwable $e) { /* never throw from logger */ }
    }

    private function generatePostContent(int $wid, ?object $cfg, string $topic = '', int $sourceId = 0, bool $strict = false): ?array
    {
        $campaign = $cfg?->autopost_campaign_type ?? 'mixed';
        $tone     = trim($cfg?->autopost_tone ?? '') ?: 'motivierend und locker';
        $topics   = trim($topic ?: ($cfg?->autopost_topics ?? '')) ?: 'allgemeine Community-Themen';
        $campDesc = self::$CAMPAIGNS[$campaign] ?? self::$CAMPAIGNS['mixed'];

        // v8.5: Coach-Name ueber tenants.owner_user_id aufloesen (Additional
        // Communities). Fallback: Admin-User mit gleichem tenant_id.
        $adminRow = $this->db->queryOne(
            "SELECT u.name, u.first_name FROM users u
             JOIN tenants t ON t.owner_user_id = u.id
             JOIN webapps w ON w.tenant_id = t.id
             WHERE w.id = ? LIMIT 1", [$wid]
        );
        if (!$adminRow) {
            $adminRow = $this->db->queryOne(
                "SELECT u.name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
            );
        }
        $coachName = trim(($adminRow->first_name ?? '') ?: ($adminRow->name ?? 'Coach'));

        // v9.0: Community-Nische als verbindliche Themen-Leitplanke.
        $nicheRow = $this->db->queryOne(
            "SELECT niche, name FROM webapps WHERE id = ? LIMIT 1", [$wid]
        );
        $niche = trim((string)($nicheRow->niche ?? ''));
        $communityName = trim((string)($nicheRow->name ?? '')) ?: 'die Community';

        // v8.6: KI-Auto-Post erscheint unter einem KI-Experten, NICHT unter dem
        // echten Coach-Account. Identitaet fuer Prompt + Author fuer insertPost.
        $author     = $this->pickAiAuthor($wid);
        $authorName = $author['name'] ?? $coachName;
        $authorRole = $author ? 'erfahrenes Mitglied dieser Community' : 'Coach dieser Community';

        $useCourses     = (int)($cfg?->autopost_use_courses ?? 0) && AiSellingComplianceGuard::canReferenceOwnProducts($wid) ? 1 : 0;
        $useProducts    = (int)($cfg?->autopost_use_products ?? 0) && AiSellingComplianceGuard::canReferenceOwnProducts($wid) ? 1 : 0;
        $allowAffiliate = (int)($cfg?->autopost_allow_affiliate ?? 0) && AiSellingComplianceGuard::canEnrichWithAffiliate($wid) ? 1 : 0;
        $allowPolls     = (int)($cfg?->autopost_allow_polls ?? 0);
        $allowChall     = (int)($cfg?->autopost_allow_challenges ?? 0);
        $courseBlock    = ($useCourses || $useProducts) ? $this->buildCourseBlock($wid, (bool)$useCourses, (bool)$useProducts) : '';
        $affiliateBlock = $allowAffiliate ? $this->buildAffiliateBlock($wid) : '';
        $pollInsight    = $allowPolls ? $this->buildPollInsightBlock($wid) : '';

        // v9.4: Ist source_id gesetzt -> Rohtext GENAU dieser Quelle (Video/Dok)
        // als Wissensbasis. Sonst v9.3-Verhalten (themen-getriebene Vektorsuche).
        $sourcePinned = false;
        if ($sourceId > 0) {
            $ragBlock = $this->buildRagBlockFromSource($wid, $sourceId);
            if ($ragBlock !== '') $sourcePinned = true;
        } else {
            $ragBlock = $this->buildRagBlock($wid, $topics !== 'allgemeine Community-Themen' ? $topics : $niche);
        }

        // v9.5: Anti-Wiederholung (letzte Einstiege als Negativliste + Hook-Stil).
        try { $varietyBlock = PostVarietyGuard::promptBlock($wid); }
        catch (\Throwable $e) { $varietyBlock = ''; }

        $sys  = "Du bist {$authorName}, {$authorRole} in \"{$communityName}\". Schreibe einen authentischen Community-Post auf Deutsch.";
        // v9.0: Nische zuerst — sie ist der verbindliche Rahmen, nicht optional.
        if ($niche !== '') {
            $sys .= "\n\nNISCHE (VERBINDLICH): Diese Community dreht sich ausschliesslich um \"{$niche}\". JEDER Post MUSS thematisch in diese Nische passen. Schreibe NIEMALS ueber fremde Themen (z.B. Geld verdienen, Affiliate-Marketing, KI-Tools), es sei denn, sie sind ein echter, natuerlicher Teil dieser Nische.";
        }
        $sys .= "\n\nKAMPAGNEN-MODUS: {$campDesc}";
        $sys .= "\nTONALITAET: {$tone}";
        $sys .= "\nTHEMA: {$topics}";
        if ($courseBlock)    $sys .= "\n\n{$courseBlock}";
        if ($affiliateBlock) $sys .= "\n\n{$affiliateBlock}";
        if ($pollInsight)    $sys .= "\n\n{$pollInsight}";
        if ($ragBlock)       $sys .= "\n\n{$ragBlock}";
        if ($varietyBlock)   $sys .= "\n\n{$varietyBlock}";
        // v9.4: Bei fixierter Quelle die KI verpflichten, GENAU dieses Wissen zu nutzen.
        if ($sourcePinned) {
            $sys .= "\n\nWICHTIG: Dieser Post soll INHALTLICH auf der oben stehenden Wissensbasis basieren. Greife die konkreten Aussagen, Fakten und Tipps daraus auf und mache daraus einen eigenstaendigen Community-Post. Erfinde nichts dazu, das der Wissensbasis widerspricht.";
        }
        $sys .= "\n\nREGELN: 850-1200 Zeichen (ca. 130-170 Woerter) — substanziell, kein Mini-Snippet. Max 2 Emojis. Duzen. NUR Post-Text, keine Ueberschrift, kein Label, keine Markdown-Sterne.";
        $sys .= "\n\nFORMAT (PFLICHT — wirkt wie ein echter Social-Media-Post):";
        $sys .= "\n1. HOOK: Starte mit 1 kurzem Satz nach dem oben vorgegebenen HOOK-STIL.";
        $sys .= "\n2. LEERZEILE (\\n\\n).";
        $sys .= "\n3. HAUPTTEIL: 2-3 Absaetze. Liefere mindestens EINEN konkreten, umsetzbaren Tipp oder Schritt — etwas das der Leser direkt anwenden kann, kein reines Motivations-Geschwafel. Max 3 Saetze pro Absatz, trenne Absaetze mit \\n\\n.";
        $sys .= "\n4. LEERZEILE (\\n\\n).";
        $sys .= "\n5. ABSCHLUSS: Frage an die Community ODER kurzer CTA — auf eigener Zeile.";
        $sys .= "\nKein einziger Block-Text. Lieber kurze Saetze und Atempausen.";
        if ($courseBlock) {
            $sys .= "\n\nWenn du einen Kurs/Produkt empfiehlst, baue den EXAKTEN Link natuerlich in den Text ein. Nicht jeder Post muss empfehlen.";
            $sys .= "\nBei JEDEM Link den du in den Text schreibst: direkt dahinter \" (Werbung)\" anfuegen.";
            $sys .= "\nSchreibe am ENDE: KURS_ID:123 (oder KURS_ID:0)";
        }
        if ($affiliateBlock) {
            $sys .= "\n\nAFFILIATE-EMPFEHLUNG: Wenn ein Affiliate-Produkt zum Post-Thema passt, erwaehne es natuerlich. Sei ehrlich — nicht jeder Post braucht eine Empfehlung. Bei Aktionen (\xF0\x9F\x94\xA5) leicht bevorzugen, bei Featured-Produkten (\xE2\xAD\x90) STARK bevorzugen.";
            $sys .= "\nWICHTIG: Schreibe KEINEN Link in den Text! Der Klick-Button mit Link erscheint AUTOMATISCH unter dem Post. Erwaehne das Produkt nur namentlich.";
            $sys .= "\nAm ENDE schreiben: AFFILIATE_ID:123|BUTTON:KurzLabel";
            $sys .= "\nLabel max. 22 Zeichen. Wenn keine Empfehlung passt: AFFILIATE_ID:0|BUTTON:0";
        }
        if ($allowPolls) {
            $sys .= "\n\nUMFRAGEN ERLAUBT: Du darfst gelegentlich (max. 1 von 4 Posts) eine Umfrage einbauen. Format am ENDE des Posts:\nPOLL:Frage hier?|Option 1|Option 2|Option 3";
            $sys .= "\nMax 4 Optionen. Wenn keine Umfrage: POLL:0";
        }
        if ($allowChall) {
            $cw = (int)($cfg?->autopost_challenge_credits ?? 5);
            $sys .= "\n\nCHALLENGES ERLAUBT: Du darfst gelegentlich (max. 1 von 5 Posts) eine Mini-Challenge erstellen.";
            $sys .= "\nFordere zur Teilnahme im Kommentarbereich auf. Sieger erhalten {$cw} Punkte, Deadline 5 Tage.";
            $sys .= "\nAm ENDE schreiben: CHALLENGE:1 (oder CHALLENGE:0 wenn keine)";
        }

        try { $sys .= AntiHallucinationGuard::block($wid, true); } catch (\Throwable $e) {}
        try { $sys .= AiComplianceTextRules::block('auto_post', $authorName, true); } catch (\Throwable $e) {}

        try {
            $ai     = new AiService();
            $model  = $ai->resolveModel($wid, 'coaching');
            $result = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe den Post.']], $model, $wid, 0.9, 700);
            $text   = trim($result['content'] ?? '');
            if (!$text) return null;

            $courseId = null; $affiliateId = null; $affiliateBtnLabel = null;
            $poll = null; $isChall = false;

            if (preg_match('/KURS_ID:(\d+)/i', $text, $m)) {
                $courseId = (int)$m[1] ?: null;
                $text = trim(preg_replace('/\n?KURS_ID:\d+/i', '', $text));
            }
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

            // v8.9: $wid mitgeben -> AdvertLabelEnforcer v1.3 verlinkt genannte
            // aber unverlinkte echte Resource-Titel automatisch nach.
            $text = AdvertLabelEnforcer::enforce($text, 'de', $wid);

            // v8.7: Quality-Filter als letzte Schicht vor Insert.
            if (!AiPostQualityFilter::passes($text, 'CommunityAutoPost')) {
                return null;
            }

            // v9.5: Duplikat-Guard nur im automatischen Pfad (Cron/geplant).
            // Preview/TestNow bleiben unblockiert -> Admin sieht nie einen
            // Fehler statt eines Posts.
            if ($strict && PostVarietyGuard::isDuplicate($wid, $text)) {
                error_log("[AutoPost] Duplikat verworfen wid={$wid}");
                return null;
            }

            return [
                'content'                => $text,
                'course_id'              => $courseId,
                'affiliate_id'           => $affiliateId,
                'affiliate_button_label' => $affiliateBtnLabel,
                'poll'                   => $poll,
                'is_challenge'           => $isChall,
                'author'                 => $author,
            ];
        } catch (\Throwable $e) {
            error_log("[AutoPost] AI Error wid={$wid}: " . $e->getMessage());
            if (AiErrorHelper::isMissingKey($e)) $this->lastErrorWasMissingKey = true;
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
                    $lines[] = "- [ID:{$r->id}] \"{$r->title}\" ({$ps}) — " . mb_substr($r->description ?? '', 0, 100);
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
            if (!empty($r->ai_pitch_hint)) $line .= "\n  Wann empfehlen: " . mb_substr($r->ai_pitch_hint, 0, 200);
            if (!empty($r->featured_until) && ($ts = strtotime($r->featured_until)) && $ts > $now)
                $line .= "\n  \xE2\xAD\x90 DIESE WOCHE GEPUSHT — bei halbwegs passendem Thema STARK BEVORZUGEN!";
            if (!empty($r->valid_until) && ($ts = strtotime($r->valid_until)) && $ts > $now)
                $line .= "\n  \xF0\x9F\x94\xA5 AKTION endet " . date('d.m.Y H:i', $ts) . " — bei passendem Thema bevorzugen.";
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }

    private function buildPollInsightBlock(int $wid): string
    {
        try {
            $rows = $this->db->query(
                "SELECT p.id, p.metadata,
                        (SELECT option_idx FROM post_poll_votes
                         WHERE post_id = p.id
                         GROUP BY option_idx ORDER BY COUNT(*) DESC LIMIT 1) AS top_opt,
                        (SELECT COUNT(*) FROM post_poll_votes WHERE post_id = p.id) AS total_votes
                 FROM posts p
                 WHERE p.webapp_id = ? AND p.is_ai_generated = 1
                   AND p.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                   AND JSON_EXTRACT(p.metadata, '$.poll') IS NOT NULL
                 ORDER BY p.created_at DESC LIMIT 6",
                [$wid]
            );
        } catch (\Throwable $e) {
            error_log("[AutoPost] PollInsight err: " . $e->getMessage());
            return '';
        }
        if (empty($rows)) return '';

        $insights = [];
        foreach ($rows as $r) {
            if ((int)$r->total_votes < 3) continue;
            $meta = is_string($r->metadata) ? json_decode($r->metadata, true) : (array)$r->metadata;
            $poll = $meta['poll'] ?? null;
            if (!$poll || empty($poll['question']) || empty($poll['options'])) continue;
            $opts = is_array($poll['options']) ? $poll['options'] : [];
            $topOption = $opts[(int)$r->top_opt] ?? null;
            if (!$topOption) continue;
            $insights[] = "- \"" . mb_substr((string)$poll['question'], 0, 80) . "\""
                        . " \u{2192} Mehrheit (" . (int)$r->total_votes . " Stimmen) w\u{00e4}hlte: \""
                        . mb_substr((string)$topOption, 0, 50) . "\"";
            if (count($insights) >= 3) break;
        }
        if (empty($insights)) return '';

        return "LETZTE COMMUNITY-UMFRAGEN (Mehrheits-Antworten der letzten 7 Tage):\n"
             . implode("\n", $insights)
             . "\nBeziehe dich gelegentlich darauf — z.B. \"Viele von euch sagten ...\", \""
             . "Eure letzte Umfrage hat gezeigt ...\". Nicht in jeden Post zwingen, nur wenn es thematisch passt.";
    }

    /**
     * v9.3: Wissensbasis (RAG) fuer Auto-Posts. Holt via RagService v2.0 bis
     * zu 3 relevante Chunks aus knowledge_sources/chunks passend zu Topic
     * (Fallback: Nische). Liefert '' bei rag_enabled=0, fehlendem OpenAI-Key
     * oder 0 Treffern — Post laeuft dann unveraendert ohne RAG-Kontext.
     */
    private function buildRagBlock(int $wid, string $query): string
    {
        $query = trim($query);
        if ($query === '') return '';
        try {
            $rag    = new RagService($wid);
            $chunks = $rag->retrieve($wid, mb_substr($query, 0, 300));
            if (empty($chunks)) return '';
            $block = $rag->buildContextBlock(array_slice($chunks, 0, 3));
            return $block !== ''
                ? $block . "\nNutze dieses Wissen wo es zum Thema passt — zitiere nicht woertlich, formuliere natuerlich."
                : '';
        } catch (\Throwable $e) {
            error_log("[AutoPost] RAG: " . $e->getMessage());
            return '';
        }
    }

    /**
     * v9.4: Wissensbasis-Block aus GENAU EINER Quelle (Video/Dokument). Nutzt
     * den Rohtext direkt (kein Embedding/keine Vektorsuche noetig). Liefert ''
     * wenn die Quelle nicht existiert/nicht aktiv/leer ist -> Aufrufer faellt
     * dann auf normalen themen-getriebenen Post zurueck.
     */
    private function buildRagBlockFromSource(int $wid, int $sourceId): string
    {
        try {
            $src = (new RagService($wid))->getSourceText($wid, $sourceId, 6000);
            if (!$src) return '';
            return "WISSENSBASIS (Auszug aus der Quelle \"{$src['title']}\"):\n" . $src['text'];
        } catch (\Throwable $e) {
            error_log("[AutoPost] RAG-Source: " . $e->getMessage());
            return '';
        }
    }

    private function insertPost(int $wid, int $userId, array $result): int
    {
        $linkedType = !empty($result['course_id']) ? 'course' : null;
        $linkedId   = !empty($result['course_id']) ? (int)$result['course_id'] : null;
        $metadata = ['type' => 'autopost'];
        if (!empty($result['poll'])) $metadata['poll'] = $result['poll'];

        // v8.6: Sichtbarer Autor = KI-Experte (fake_community_member), nicht der
        // echte Coach. user_id bleibt der technische Owner (FK), Anzeige kommt
        // aus den Override-Spalten — identisch zum bestehenden KI-Post-Muster.
        $author         = $result['author'] ?? null;
        $fakeMemberId   = $author['id']     ?? null;
        $nameOverride   = $author['name']   ?? null;
        $avatarOverride = $author['avatar'] ?? null;

        if (!empty($result['affiliate_id'])) {
            $aff = $this->db->queryOne(
                "SELECT name, valid_until, affiliate_promo_url FROM product_catalog
                 WHERE id = ? AND webapp_id = ? AND category = 'affiliate' AND active = 1",
                [(int)$result['affiliate_id'], $wid]
            );
            if ($aff) {
                $metadata['affiliate_product_id'] = (int)$result['affiliate_id'];
                if (!empty($result['affiliate_button_label'])) $metadata['affiliate_button_label'] = $result['affiliate_button_label'];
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
            "INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, likes_count, comments_count, is_pinned, is_ai_generated, linked_type, linked_id, metadata, fake_member_id, display_name_override, avatar_url_override, created_at, last_activity_at)
             VALUES (?,?,?,NULL,'none',0,0,0,1,?,?,?,?,?,?,NOW(),NOW())",
            [$wid, $userId, $result['content'], $linkedType, $linkedId, json_encode($metadata, JSON_UNESCAPED_UNICODE), $fakeMemberId, $nameOverride, $avatarOverride]
        );
        if (!empty($result['is_challenge']) && $postId) {
            try { ChallengeEvaluatorService::forceTrackChallenge($wid, $postId); }
            catch (\Throwable $e) { error_log("[AutoPost] Challenge track: " . $e->getMessage()); }
        }
        // v8.4: Resource-Usage-Tracking (Stufe 3 Smart-Rotation)
        ResourceUsageTracker::track($wid, (string)$result['content']);
        return (int)$postId;
    }

    /**
     * v8.6: Waehlt einen aktiven KI-Member als sichtbaren Autor des Auto-Posts.
     * Gibt [id, name, avatar] zurueck oder null (dann Fallback auf Coach-Account).
     * v9.2: NUR regulaere Fake-Member (specialty IS NULL). KI-Experten posten
     * nie eigene Posts (FakeMemberCronService v5.5) -> duerfen auch nicht als
     * Auto-Post-Autor erscheinen.
     */
    private function pickAiAuthor(int $wid): ?array
    {
        $row = $this->db->queryOne(
            "SELECT id, display_name, avatar_url FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1 AND is_ai_agent = 1 AND specialty IS NULL
             ORDER BY RAND() LIMIT 1",
            [$wid]
        );
        if (!$row || empty($row->display_name)) return null;
        return [
            'id'     => (int)$row->id,
            'name'   => $row->display_name,
            'avatar' => $row->avatar_url ?: null,
        ];
    }

    private function getAdminUserId(int $wid): int
    {
        // v8.5: Zuerst den Owner ueber tenants.owner_user_id aufloesen — das
        // funktioniert auch fuer Additional Communities, bei denen der Admin
        // einen anderen tenant_id hat als die Webapp.
        $row = $this->db->queryOne(
            "SELECT t.owner_user_id AS id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ? AND t.owner_user_id IS NOT NULL LIMIT 1", [$wid]
        );
        if ($row && (int)$row->id) return (int)$row->id;
        // Fallback: Admin/Superadmin-User mit gleichem tenant_id wie die Webapp.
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
