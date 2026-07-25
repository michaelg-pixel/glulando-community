<?php
/**
 * glulando.de — Autopilot Service v1.6
 * v1.6 (2026-07-25): + Prompt-Regel gegen medizinische Wertaussagen in
 *      createFeedPost(). Anlass: Post #3552 behauptete "HBA1C 6,3 gilt
 *      offiziell als normal" (fachlich falsch, 5,7-6,4 % = Praediabetes).
 *      Quelle war ein Arzt-Interview-Transkript (knowledge_sources #57), in
 *      dem 6,3 nur als "unter der Diabetes-Grenze 6,5" vorkam — die KI hat
 *      das falsch verdichtet. Solche Transkript-Chunks sind umgangssprachlich
 *      und enthalten keine Referenzbereiche, daher verbietet der Prompt jetzt
 *      explizit Laborwerte, Grenzwerte und Diagnosen. Deterministischer
 *      Backstop dahinter: MedicalClaimGuard via AiPostQualityFilter v1.4
 *      (Regel 6). Nur der $prompt-String geaendert, sonst identisch zu v1.5.
 * v1.5 (2026-06-26): FIX Experten posteten als Auto-Autor. pickAiAuthor()
 *      waehlte per RAND() JEDEN aktiven KI-Member (is_ai_agent=1) als
 *      sichtbaren Autor — auch KI-Experten (specialty IS NOT NULL), die laut
 *      Architektur (FakeMemberCronService v5.5) NUR reaktiv kommentieren, nie
 *      posten sollen. Folge: Auto-/Autopilot-Posts erschienen unter einem
 *      Experten-Profil. Fix: + "AND specialty IS NULL" -> nur regulaere
 *      Fake-Member werden Autor. Existiert kein regulaerer Fake-Member,
 *      liefert pickAiAuthor() null -> Fallback auf Coach-Account (Verhalten
 *      wie ohne KI-Autor). Identische Aenderung in CommunityAutoPostController
 *      v8.10. Nur die SELECT-Query geaendert, sonst identisch zu v1.4.
 * v1.4 (2026-06-26): FIX autopost_mode wurde im Autopilot-Pfad ignoriert.
 *      createFeedPost() pruefte autopost_enabled + autopost_days, aber NIE
 *      community_ai_config.autopost_mode. Folge: Stand der Modus im
 *      AutoPost-UI (/admin/community-autopost) auf "Nur KI-Kommentare"
 *      (mode='comments'), erzeugte der Autopilot trotzdem Feed-Posts (unter
 *      einem KI-Experten als Autor) — entgegen der Admin-Einstellung.
 *      CommunityAutoPostController::cronAutoPost() respektiert mode='comments'
 *      bereits seit v9.1; der Autopilot-Pfad lief daran vorbei.
 *      Fix: respectsAutopostSchedule() laedt autopost_mode mit und liefert
 *      false, wenn AutoPost aktiv ist UND mode='comments'. mode='posts' und
 *      mode='both' bleiben unveraendert (Posts erlaubt). Kein Regress fuer
 *      Communities ohne aktiven AutoPost (autopost_enabled=0 -> alte Quota).
 *      Nur respectsAutopostSchedule() geaendert, sonst identisch zu v1.3.
 * v1.3 (2026-06-11): FIX Wochentag-Zeitplan. createFeedPost() pruefte NUR
 *      feed_posts_per_week + Budget, aber NIE den Wochentag-Zeitplan aus
 *      community_ai_config.autopost_days. Folge: Autopilot-Feed-Posts liefen
 *      um 9/13/17 Uhr an JEDEM Tag — auch an Tagen, die der Admin im AutoPost-
 *      Zeitplan (community-autopost UI) bewusst deaktiviert hatte (z.B. Do).
 *      Der reguläre CommunityAutoPostController respektiert autopost_days
 *      bereits korrekt; der Autopilot-Pfad lief parallel daran vorbei.
 *      Fix: respectsAutopostSchedule() prueft date('N') gegen autopost_days
 *      (gleiche Logik wie CommunityAutoPostController::cronAutoPost). Wenn
 *      AutoPost aktiv ist und der heutige Wochentag nicht freigegeben ist,
 *      wird kein Feed-Post erstellt. Ist community_ai_config nicht vorhanden
 *      oder autopost_enabled=0, bleibt das alte Verhalten (Autopilot postet
 *      nach eigener Quota) — kein Regress fuer Communities ohne AutoPost.
 *      Nur createFeedPost() um einen frühen Guard erweitert, sonst identisch.
 * v1.2 (2026-05-29): + AiPostQualityFilter::passes() vor INSERT in
 *      createFeedPost(). Blockt KI-Posts ohne Substanz wie inhaltsleere
 *      Marketing-Header. Greift fuer den 9/13/17-Uhr Autopilot-Lauf.
 * v1.1 (2026-05-27): FIX EU AI Act Art. 50 Compliance.
 *      createFeedPost() lief unter dem ECHTEN Coach-Account ohne KI-Badge:
 *      - is_ai_generated war 0
 *      - fake_member_id / display_name_override / avatar_url_override NULL
 *      - metadata NULL -> ai-label-backfill konnte Post nicht erkennen
 *      Fix: pickAiAuthor() waehlt aktiven KI-Experten als sichtbaren Autor
 *      (analog CommunityAutoPostController v8.6). INSERT setzt is_ai_generated=1
 *      + KI-Author + metadata.type='autopilot_feed'. Fallback auf Coach-Account
 *      nur wenn KEIN KI-Experte existiert (Verhalten dann wie vorher, aber
 *      mit is_ai_generated=1 -> Badge wird trotzdem gerendert).
 * v1.0: Admin uebergibt: "Kuemmere dich um alles." Bubble managed autonom
 *       mit Budget-Limit + taeglichem Report.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AutopilotService
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
    }

    public function getConfig(int $wid): ?object
    {
        return $this->db->queryOne("SELECT * FROM autopilot_config WHERE webapp_id = ?", [$wid]);
    }

    public function saveConfig(int $wid, array $data): void
    {
        $existing = $this->getConfig($wid);
        $allowed = ['enabled','feed_posts_enabled','feed_posts_per_week','daily_nuggets_enabled','quiz_enabled','answer_questions','feed_reactions_enabled','feed_reactions_max_day','welcome_new_members','buddy_matching','inactivity_push','churn_intervention','product_recommendations','max_credits_day','max_credits_week','daily_report_enabled','daily_report_via','weekly_report_enabled'];

        if ($existing) {
            $sets = []; $vals = [];
            foreach ($data as $k => $v) {
                if (in_array($k, $allowed)) { $sets[] = "{$k} = ?"; $vals[] = $v; }
            }
            if (!empty($sets)) {
                $vals[] = $wid;
                $this->db->execute("UPDATE autopilot_config SET " . implode(', ', $sets) . " WHERE webapp_id = ?", $vals);
            }
        } else {
            $this->db->insert("INSERT INTO autopilot_config (webapp_id) VALUES (?)", [$wid]);
            if (!empty($data)) $this->saveConfig($wid, $data);
        }
    }

    public function budgetAvailable(int $wid, int $needed = 1): bool
    {
        $config = $this->getConfig($wid);
        if (!$config || !$config->enabled) return false;

        $todayUsed = $this->db->queryOne(
            "SELECT COALESCE(SUM(credits_used), 0) as used FROM autopilot_log WHERE webapp_id = ? AND DATE(created_at) = CURDATE()",
            [$wid]
        );
        $weekUsed = $this->db->queryOne(
            "SELECT COALESCE(SUM(credits_used), 0) as used FROM autopilot_log WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$wid]
        );

        $dayOk = ((int)($todayUsed->used ?? 0) + $needed) <= (int)$config->max_credits_day;
        $weekOk = ((int)($weekUsed->used ?? 0) + $needed) <= (int)$config->max_credits_week;

        return $dayOk && $weekOk;
    }

    public function logAction(int $wid, string $type, ?int $userId, string $desc, int $credits = 0): void
    {
        $this->db->insert(
            "INSERT INTO autopilot_log (webapp_id, action_type, target_user_id, description, credits_used) VALUES (?, ?, ?, ?, ?)",
            [$wid, $type, $userId, mb_substr($desc, 0, 500), $credits]
        );
    }

    /**
     * v1.3: Prueft, ob heute laut AutoPost-Zeitplan (community_ai_config.
     * autopost_days) gepostet werden darf. Gleiche Logik wie
     * CommunityAutoPostController::cronAutoPost (date('N'): Mo=1 .. So=7).
     * v1.4: + autopost_mode-Guard. Bei mode='comments' (Nur KI-Kommentare)
     * erstellt der Autopilot KEINE Feed-Posts. mode='posts'/'both' unveraendert.
     *
     * Rueckgabe:
     *   true  -> heute erlaubt ODER AutoPost ist nicht aktiv (kein Zeitplan,
     *            dann gilt nur die Autopilot-Quota -> altes Verhalten).
     *   false -> AutoPost aktiv, aber heutiger Wochentag nicht freigegeben
     *            ODER Modus = 'comments' (nur Kommentare, keine Posts).
     */
    private function respectsAutopostSchedule(int $wid): bool
    {
        $cfg = $this->db->queryOne(
            "SELECT autopost_enabled, autopost_mode, autopost_days FROM community_ai_config WHERE webapp_id = ?",
            [$wid]
        );
        // Kein AutoPost konfiguriert/aktiv -> Autopilot laeuft nach eigener Quota.
        if (!$cfg || (int)$cfg->autopost_enabled !== 1) return true;

        // v1.4: "Nur KI-Kommentare" -> Autopilot erstellt KEINE Feed-Posts.
        // Identisches Verhalten wie CommunityAutoPostController::cronAutoPost v9.1.
        if (($cfg->autopost_mode ?? 'both') === 'comments') return false;

        $days = array_filter(array_map('intval', explode(',', (string)($cfg->autopost_days ?: ''))));
        // Leere Tagesliste = nie posten (defensiv: kein Tag freigegeben).
        if (empty($days)) return false;

        $today = (int)date('N'); // 1=Mo .. 7=So
        return in_array($today, $days, true);
    }

    /**
     * Cron: Autopilot-Feed-Post erstellen (aus RAG).
     * Max X pro Woche laut Config.
     * v1.1: is_ai_generated=1 + KI-Expert-Author + metadata.type='autopilot_feed'.
     * v1.2: + AiPostQualityFilter vor INSERT.
     * v1.3: + Wochentag-Guard gegen community_ai_config.autopost_days.
     * v1.4: + autopost_mode-Guard (mode='comments' -> kein Post).
     * v1.6: + Prompt-Regel gegen Laborwerte/Diagnosen (Backstop: Regel 6 im
     *       AiPostQualityFilter -> MedicalClaimGuard).
     */
    public function createFeedPost(int $wid, string $coachName): ?int
    {
        $config = $this->getConfig($wid);
        if (!$config || !$config->enabled || !$config->feed_posts_enabled) return null;

        // v1.3/v1.4: AutoPost-Zeitplan + Modus respektieren. Wenn der Admin den
        // heutigen Tag deaktiviert hat ODER "Nur KI-Kommentare" eingestellt ist,
        // wird kein Feed-Post erstellt.
        if (!$this->respectsAutopostSchedule($wid)) return null;

        $weekPosts = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM autopilot_log WHERE webapp_id = ? AND action_type = 'feed_post' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$wid]
        );
        if ((int)($weekPosts->cnt ?? 0) >= (int)$config->feed_posts_per_week) return null;

        if (!$this->budgetAvailable($wid, 2)) return null;

        $chunks = $this->db->query(
            "SELECT kc.chunk_text, ks.title FROM knowledge_chunks kc JOIN knowledge_sources ks ON ks.id = kc.source_id WHERE kc.webapp_id = ? AND ks.status = 'active' ORDER BY RAND() LIMIT 3",
            [$wid]
        );
        if (empty($chunks)) return null;

        $chunkText = implode("\n\n", array_map(fn($c) => $c->chunk_text, $chunks));

        // v1.1: KI-Expert als sichtbaren Autor waehlen (analog CommunityAutoPost v8.6)
        $author     = $this->pickAiAuthor($wid);
        $authorName = $author['name'] ?? $coachName;
        $authorRole = $author ? 'erfahrenes Mitglied dieser Community' : 'Coach dieser Community';

        // v1.6: Harte Prompt-Regel gegen medizinische Wertaussagen. Das Wissen
        // stammt teils aus Interview-Transkripten ohne Referenzbereiche; die KI
        // verdichtet solche Passagen sonst zu falschen Aussagen (Post #3552).
        $medRule = "WICHTIG: Nenne KEINE konkreten Laborwerte, Grenzwerte oder Messwerte "
                 . "(z.B. HbA1c, Blutzucker, Blutdruck, Cholesterin) und bewerte keine "
                 . "Gesundheitswerte als normal, unbedenklich oder auffaellig. Stelle keine "
                 . "Diagnosen. Das gilt auch dann, wenn im WISSEN solche Zahlen vorkommen. "
                 . "Bleib bei alltagstauglichen Handlungstipps.";

        $prompt = "Du bist {$authorName}, {$authorRole}. Erstelle einen kurzen, wertvollen Community-Post (max 150 Woerter) basierend auf diesem Wissen. Der Post soll einen konkreten Tipp oder eine Erkenntnis teilen. Im du/dein Stil. Kein Titel, nur den Post-Text. Am Ende eine Frage an die Community.\n\n" . $medRule . "\n\nWISSEN:\n" . mb_substr($chunkText, 0, 2000);

        try {
            $model = $this->ai->resolveModel($wid, 'coaching');
            $result = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Erstelle den Post.']], $model, $wid, 0.8, 400);
            $text = trim($result['content'] ?? '');
            if (empty($text) || mb_strlen($text) < 30) return null;

            // v1.2: Quality-Filter blockt Marketing-Floskel-Header.
            // v1.6: enthaelt zusaetzlich Regel 6 (MedicalClaimGuard).
            if (!AiPostQualityFilter::passes($text, 'AutopilotFeed')) {
                return null;
            }

            $adminId = $this->getAdminId($wid);
            if (!$adminId) return null;

            // v1.1: EU AI Act Art. 50 - is_ai_generated=1 + Author-Override + Metadata
            $fakeMemberId   = $author['id']     ?? null;
            $nameOverride   = $author['name']   ?? null;
            $avatarOverride = $author['avatar'] ?? null;
            $metadata       = json_encode(['type' => 'autopilot_feed'], JSON_UNESCAPED_UNICODE);

            $postId = $this->db->insert(
                "INSERT INTO posts (webapp_id, user_id, content, is_ai_generated, fake_member_id, display_name_override, avatar_url_override, metadata, likes_count, comments_count, is_pinned, created_at, last_activity_at)
                 VALUES (?, ?, ?, 1, ?, ?, ?, ?, 0, 0, 0, NOW(), NOW())",
                [$wid, $adminId, $text, $fakeMemberId, $nameOverride, $avatarOverride, $metadata]
            );

            $this->deductCredits($wid, 2, 'Autopilot Feed-Post');
            $this->logAction($wid, 'feed_post', null, mb_substr($text, 0, 100), 2);

            return $postId;
        } catch (\Exception $e) {
            error_log("Autopilot FeedPost Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * v1.1: Waehlt aktiven KI-Member als sichtbaren Autor (analog
     * CommunityAutoPostController v8.6). Gibt [id,name,avatar] oder null.
     * v1.5: NUR regulaere Fake-Member (specialty IS NULL), keine Experten.
     */
    private function pickAiAuthor(int $wid): ?array
    {
        $row = $this->db->queryOne(
            // v1.5: AND specialty IS NULL -> Experten werden NIE Auto-Post-Autor.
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

    public function generateDailyReport(int $wid, string $coachName): ?array
    {
        $config = $this->getConfig($wid);
        if (!$config || !$config->enabled || !$config->daily_report_enabled) return null;

        $actions = $this->db->query(
            "SELECT action_type, COUNT(*) as cnt, SUM(credits_used) as credits FROM autopilot_log WHERE webapp_id = ? AND DATE(created_at) = CURDATE() GROUP BY action_type",
            [$wid]
        );

        if (empty($actions)) return null;

        $totalCredits = 0;
        $lines = [];
        $labels = [
            'feed_post' => 'Posts erstellt',
            'question_answered' => 'Fragen beantwortet',
            'push_sent' => 'Push gesendet',
            'product_recommendation' => 'Produkt-Empfehlungen',
            'feed_reaction' => 'Feed-Reaktionen',
            'welcome' => 'Neue Members begruesst',
            'buddy_match' => 'Buddy-Matches',
            'churn_intervention' => 'Churn-Interventionen',
            'nudge' => 'Nudges',
        ];

        foreach ($actions as $a) {
            $label = $labels[$a->action_type] ?? $a->action_type;
            $lines[] = "{$a->cnt} {$label}";
            $totalCredits += (int)$a->credits;
        }

        $title = "Autopilot-Report von {$coachName}";
        $body = "Heute: " . implode(', ', $lines) . ". {$totalCredits} Credits verbraucht.";

        return ['title' => $title, 'body' => $body, 'credits_used' => $totalCredits, 'actions' => $actions];
    }

    private function getAdminId(int $wid): ?int
    {
        $admin = $this->db->queryOne(
            "SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 1",
            [$wid]
        );
        return $admin ? (int)$admin->id : null;
    }

    private function deductCredits(int $wid, int $cost, string $reason): void
    {
        try { $this->credits->deductWebapp($wid, 'autopilot', $reason); }
        catch (\Exception $e) {}
    }
}
