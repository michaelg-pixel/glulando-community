<?php
/**
 * glulando.de - KiExpertSeedingService v1.10 (LITE)
 * v1.10 16.06.2026: FIX KI-Experten antworteten systemweit NICHT. Ursache:
 *       community_ai_config.expert_reply_credit_cost stand auf 1 (DB-Default),
 *       webapp_credits.balance ist im Lite-Modell aber immer 0 (kein Credit-
 *       System). Der Credit-Guard in FakeMemberExpertReplyService::
 *       handleExpertReplies() ("$creditCost > 0 && balance < cost -> return 0")
 *       brach damit JEDE Experten-Antwort sofort ab. enableCommunityAi() setzt
 *       jetzt expert_reply_credit_cost = 0 explizit (doppelter Boden zum auf 0
 *       korrigierten DB-Default). Bestand wurde per DB-UPDATE auf 0 gesetzt.
 * v1.9 27.05.2026: + Antwort-Verhalten fest im generierten expertise_prompt
 *       verankert (Seed-Prompt-Regel + Fallback-Default): Experte beantwortet
 *       Member-Fragen ZUERST direkt/konkret, hilft auch bei angrenzenden Themen,
 *       stellt keine Gegenfragen statt Antworten, erfindet nichts. Doppelter
 *       Boden zu AiComplianceTextRules-Regel 5 (Runtime-Override) -> robuste
 *       Persona auch falls der Override je umgangen wird. Behebt Themen-Drift
 *       eng getrimmter Experten (Demo: "step by step" -> Selbstliebe-Antwort).
 * v1.8 21.05.2026: FIX KI-Experten antworteten bei frisch provisionierten
 *       Communities NICHT auf Member-Fragen. Ursache: community_ai_config.enabled
 *       hat DB-Default 0 und wurde von KEINEM Seeding-Pfad gesetzt. Der
 *       expert-post-reply-runner verarbeitet aber nur Webapps mit enabled=1.
 *       Folge: Experten existierten, blieben aber stumm bis jemand die
 *       Community-KI manuell im Admin-UI aktivierte. Fix: bei created>0 wird
 *       community_ai_config-Zeile sichergestellt (INSERT IGNORE) und
 *       enabled=1 + auto_comment=1 gesetzt. Garantie: Experten geseedet ->
 *       Antworten an. Betraf alle neuen Kaeufer-Communities.
 * v1.7 21.05.2026: SECURITY - platform_ai_fallback_blocked wird jetzt auf
 *       ALLEN Abschluss-Pfaden gesetzt, nicht nur bei Seeding-Erfolg.
 *       Vorher: schlug das Seeding fehl (ai_failed / created==0 / already_full),
 *       blieb der Tenant dauerhaft offen auf dem SuperAdmin-Plattform-Key
 *       und verbrauchte dessen AI-Kontingent unbemerkt. Ursache der historisch
 *       offenen Tenants (u.a. niche_too_short-Bug vor v1.5). Der Seeding-AI-Call
 *       laeuft immer ueber webapp_id=1 und ist vom Block NIE betroffen -> kein
 *       Onboarding-Risiko. Neuer Helper safeLock() kapselt try/catch.
 * v1.6 19.05.2026: + LinkValidatorService-Filter in insertExpert().
 *       Broken Links (4xx/5xx/DNS-Fail) werden VOR dem DB-Insert entfernt.
 *       Timeout pro Link 2s. Bei Service-Crash bleibt das alte Verhalten
 *       erhalten (try/catch -> failsafe). Loest das halluzinierte-URL-Problem
 *       der KI beim Seeding ohne den kritischen Onboarding-Pfad zu gefaehrden.
 * v1.5 15.05.2026: BUGFIX min-niche-length 5 -> 3. "Yoga" (4 Zeichen),
 *       "SEO" (3), "Keto" (4) wurden vorher mit niche_too_short geblockt
 *       und das Seeding lief nicht. Folge: Tenant hatte nur den KI-Coach
 *       von ContentCalendarSeedingService, nicht die 10 Experten.
 * v1.4 05.05.2026: BUGFIX Doppel-Seeding. Bei Onboarding-Doppel-Submit oder
 *       gleichzeitigem register_shutdown_function-Trigger wurden teilweise
 *       17 Experten erstellt (8 + 9). Fix: Atomarer Lock via
 *       INSERT IGNORE INTO feature_flags(experts_seeded) am Anfang. Wenn
 *       affectedRows==0, ist Lock bereits gesetzt -> zweiter Aufruf bricht ab.
 *       Unique Index (webapp_id, feature) garantiert Atomicity selbst bei
 *       Race Conditions zwischen parallelen Requests.
 * v1.3 04.05.2026: Defense-in-Depth - SOURCE-SCHUTZ.
 *       seedFromNiche() und lockPlatformFallback() weigern sich, fuer
 *       webapp_id <= 1 (SuperAdmin) zu arbeiten.
 * v1.2 02.05.2026: BUGFIX feature_flags.source ENUM. source = 'superadmin'.
 * v1.1: + Hard-Disable Plattform-Fallback nach erfolgreichem Seeding.
 * v1.0: Einmaliges Seeding von 10 KI-Experten beim Admin-Signup.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class KiExpertSeedingService
{
    private const MAX_EXPERTS = 10;
    private const MIN_NICHE_LEN = 3;
    private const PLATFORM_WEBAPP_ID = 1;
    private const DICEBEAR_STYLES = ['adventurer-neutral','avataaars-neutral','notionists-neutral','personas','lorelei-neutral','big-smile','micah'];
    private const VALID_TIMES = ['morning','afternoon','evening','mixed'];
    private const LINK_CHECK_TIMEOUT = 2;

    /**
     * Seedet bis zu 10 KI-Experten in fake_community_members des frisch erstellten Tenants.
     * AI-Call ueber Plattform-Key (webapp_id=1).
     * v1.4: Atomarer Lock via feature_flags(experts_seeded) gegen Doppel-Seeding.
     * v1.7: Block wird auf allen Abschluss-Pfaden via safeLock() gesetzt.
     *
     * @return array{created:int,requested:int,errors:array}
     */
    public static function seedFromNiche(int $newWebappId, string $niche, string $communityName, string $tone = 'professional'): array
    {
        // v1.3: Source-Schutz - SuperAdmin-Webapp niemals seeden
        if ($newWebappId <= self::PLATFORM_WEBAPP_ID) {
            error_log("[ExpertSeeding] REFUSED wid={$newWebappId} reason=superadmin_protected");
            return ['created' => 0, 'requested' => 0, 'errors' => ['superadmin_protected']];
        }

        $niche = trim(mb_substr($niche, 0, 400));
        $communityName = trim(mb_substr($communityName, 0, 200)) ?: 'Community';

        // v1.5: min-length 3 (vorher 5 hat Yoga/SEO/Keto geblockt)
        if (mb_strlen($niche) < self::MIN_NICHE_LEN) {
            error_log("[ExpertSeeding] skip wid={$newWebappId} reason=niche_too_short");
            return ['created' => 0, 'requested' => 0, 'errors' => ['niche_too_short']];
        }

        $db = Database::getInstance();

        // v1.4: ATOMARER LOCK gegen Doppel-Seeding.
        try {
            $locked = $db->execute(
                "INSERT IGNORE INTO feature_flags (webapp_id, feature, enabled, source, activated_at)
                 VALUES (?, 'experts_seeded', 1, 'superadmin', NOW())",
                [$newWebappId]
            );
            if ($locked === 0) {
                error_log("[ExpertSeeding] LOCKED wid={$newWebappId} reason=already_seeded");
                return ['created' => 0, 'requested' => 0, 'errors' => ['already_seeded']];
            }
        } catch (\Throwable $e) {
            error_log("[ExpertSeeding] lock_insert_fail wid={$newWebappId}: " . $e->getMessage());
            return ['created' => 0, 'requested' => 0, 'errors' => ['lock_failed']];
        }

        // v1.7: Ab hier sind wir Seeding-Owner dieser Webapp. Jeder Abschluss-Pfad
        // MUSS den Plattform-Fallback blocken, damit kein Tenant offen bleibt.

        $existing = $db->queryOne(
            "SELECT COUNT(*) AS cnt FROM fake_community_members WHERE webapp_id = ? AND specialty IS NOT NULL",
            [$newWebappId]
        );
        $freeSlots = self::MAX_EXPERTS - (int)($existing->cnt ?? 0);
        if ($freeSlots <= 0) {
            self::safeLock($db, $newWebappId); // v1.7
            return ['created' => 0, 'requested' => 0, 'errors' => ['already_full']];
        }

        $experts = self::generateExpertsConfig($niche, $tone, $communityName, $freeSlots);
        if (!$experts) {
            error_log("[ExpertSeeding] ai_failed wid={$newWebappId} niche={$niche}");
            // experts_seeded zuruecksetzen -> spaeterer Retry moeglich (Retry nutzt webapp 1)
            $db->execute(
                "UPDATE feature_flags SET enabled = 0 WHERE webapp_id = ? AND feature = 'experts_seeded'",
                [$newWebappId]
            );
            self::safeLock($db, $newWebappId); // v1.7: trotzdem blocken (kein Leck)
            return ['created' => 0, 'requested' => 0, 'errors' => ['ai_failed']];
        }

        $created = 0;
        $errors = [];
        foreach ($experts as $idx => $e) {
            if ($idx >= $freeSlots) break;
            try {
                if (self::insertExpert($db, $newWebappId, $e, $tone)) $created++;
            } catch (\Throwable $ex) {
                $errors[] = $ex->getMessage();
                error_log("[ExpertSeeding] insert_fail wid={$newWebappId}: " . $ex->getMessage());
            }
        }

        if ($created > 0) {
            self::safeLock($db, $newWebappId); // v1.7
            self::enableCommunityAi($db, $newWebappId); // v1.8: Experten geseedet -> Antworten an
        } else {
            $db->execute(
                "UPDATE feature_flags SET enabled = 0 WHERE webapp_id = ? AND feature = 'experts_seeded'",
                [$newWebappId]
            );
            self::safeLock($db, $newWebappId); // v1.7: trotzdem blocken (kein Leck)
        }

        error_log("[ExpertSeeding] done wid={$newWebappId} created={$created}/" . count($experts) . " niche={$niche}");
        return ['created' => $created, 'requested' => count($experts), 'errors' => $errors];
    }

    /**
     * v1.8: Aktiviert die Community-KI nach erfolgreichem Experten-Seeding.
     * Ohne enabled=1 verarbeitet der expert-post-reply-runner die Webapp nicht
     * und die geseedeten Experten antworten nie auf Member-Posts/-Kommentare.
     * Idempotent + failsafe: stoert den Onboarding-Pfad nie.
     * v1.10: expert_reply_credit_cost = 0 erzwingen. Lite-Modell hat KEIN
     * Credit-System (webapp_credits.balance bleibt 0). Stand der Wert auf 1,
     * brach der Credit-Guard in FakeMemberExpertReplyService jede Experten-
     * Antwort ab -> Experten blieben systemweit stumm. Doppelter Boden zum
     * DB-Default 0, falls der Default je wieder verstellt wird.
     */
    private static function enableCommunityAi(Database $db, int $webappId): void
    {
        if ($webappId <= self::PLATFORM_WEBAPP_ID) return;
        try {
            $db->execute("INSERT IGNORE INTO community_ai_config (webapp_id) VALUES (?)", [$webappId]);
            $db->execute(
                "UPDATE community_ai_config SET enabled = 1, auto_comment = 1, expert_reply_credit_cost = 0, updated_at = NOW() WHERE webapp_id = ?",
                [$webappId]
            );
            error_log("[ExpertSeeding] community_ai enabled wid={$webappId}");
        } catch (\Throwable $e) {
            error_log("[ExpertSeeding] enable_ai_fail wid={$webappId}: " . $e->getMessage());
        }
    }

    /**
     * v1.7: Kapselt lockPlatformFallback() failsafe (try/catch + Log).
     * Wird auf jedem Abschluss-Pfad nach erfolgreichem Atomar-Lock aufgerufen.
     */
    private static function safeLock(Database $db, int $webappId): void
    {
        try {
            self::lockPlatformFallback($db, $webappId);
        } catch (\Throwable $e) {
            error_log("[ExpertSeeding] safeLock_fail wid={$webappId}: " . $e->getMessage());
        }
    }

    /**
     * v1.2: source-ENUM. Erlaubte Werte: default,manual,digistore,
     *       lifetime,superadmin,plan_purchase. Wir nutzen 'superadmin'.
     * v1.3: REFUSE Block-Flag fuer webapp_id <= 1.
     */
    private static function lockPlatformFallback(Database $db, int $webappId): void
    {
        if ($webappId <= self::PLATFORM_WEBAPP_ID) {
            error_log("[ExpertSeeding] REFUSED to lock platform_fallback for SuperAdmin (wid={$webappId})");
            return;
        }
        $exists = $db->queryOne(
            "SELECT id FROM feature_flags WHERE webapp_id = ? AND feature = 'platform_ai_fallback_blocked' LIMIT 1",
            [$webappId]
        );
        if ($exists) {
            $db->execute(
                "UPDATE feature_flags SET enabled = 1, source = 'superadmin', activated_at = NOW() WHERE id = ?",
                [$exists->id]
            );
        } else {
            $db->execute(
                "INSERT INTO feature_flags (webapp_id, feature, enabled, source, activated_at) VALUES (?, 'platform_ai_fallback_blocked', 1, 'superadmin', NOW())",
                [$webappId]
            );
        }
        error_log("[ExpertSeeding] platform_fallback locked wid={$webappId}");
    }

    /**
     * Generiert Experten-Configs via KI.
     * WICHTIG: Nutzt webapp_id=1 (Plattform-Fallback ueber SuperAdmin-Key).
     */
    private static function generateExpertsConfig(string $niche, string $tone, string $com, int $maxCount): ?array
    {
        $count = min(self::MAX_EXPERTS, $maxCount);
        $toneMap = [
            'casual' => 'locker, du-Form, emotional, humorvoll',
            'professional' => 'professionell, sachlich, praezise',
            'inspirational' => 'inspirierend, motivierend, visionaer',
            'fatherly' => 'vaeterlich, ruhig, weise, ermutigend',
            'edgy' => 'direkt, provokant, unbequem, polarisierend',
        ];
        $toneDesc = $toneMap[$tone] ?? $toneMap['professional'];

        $system = 'Du bist Community-Strategie-Experte. Erstelle diverse KI-Experten-Profile fuer eine Nische. Antworte AUSSCHLIESSLICH mit validem JSON-Array. Nutze normale deutsche Schreibweise mit Umlauten. KEIN Markdown, KEIN Codeblock.';

        $user = "Erstelle {$count} DIVERSE KI-Experten fuer diese Community:\n"
              . "Community: {$com}\n"
              . "Nische: {$niche}\n"
              . "Schreibstil aller Experten: {$toneDesc}\n\n"
              . "Regeln:\n"
              . "- Jeder Experte hat ein ANDERES Fachgebiet\n"
              . "- Mische Geschlechter realistisch (ca. 50/50)\n"
              . "- Realistische deutsche Vor- und Nachnamen\n"
              . "- Verteile preferred_time: ca. 1/3 morning, 1/3 afternoon, 1/3 evening\n"
              . "- ca. 40% mit can_generate_images=1 (visuelle Themen)\n"
              . "- WICHTIG: resource_links nur ECHTE, ERREICHBARE URLs - keine erfundenen Domains!\n"
              . "  Nutze nur etablierte deutsche Seiten (z.B. wikipedia.org, bekannte Magazine, Behoerden).\n"
              . "  Im Zweifel weniger Links angeben als erfundene.\n"
              . "- VERHALTEN: Jeder expertise_prompt MUSS festlegen, dass der Experte Member-Fragen ZUERST direkt und konkret beantwortet, auch bei angrenzenden Themen hilft, KEINE Gegenfragen statt einer Antwort stellt und nichts erfindet (keine erfundenen Produkte/Preise/Links).\n\n"
              . "JSON-Array mit genau {$count} Objekten, jedes:\n"
              . '{"display_name":"Vor Nachname","specialty":"max 40 Zeichen","bio":"max 120 Zeichen","expertise_prompt":"800-1500 Zeichen Rolle/Frameworks/Verhalten","trigger_keywords":["10-15 deutsche keywords kleingeschrieben"],"frameworks":["3-5 Methoden"],"resource_links":[{"title":"Titel","url":"https://...","description":"kurz"}],"specialty_topics":["5-8 Unterthemen"],"preferred_time":"morning|afternoon|evening","can_generate_images":0}';

        try {
            $data = AiServiceHelper::callJson(self::PLATFORM_WEBAPP_ID, $system, $user, 0.8);
        } catch (\Throwable $e) {
            error_log("[ExpertSeeding] ai_exception: " . $e->getMessage());
            return null;
        }
        if (!$data) return null;
        if (is_array($data) && isset($data[0])) return $data;
        if (isset($data['experts']) && is_array($data['experts'])) return $data['experts'];
        if (isset($data['data']) && is_array($data['data'])) return $data['data'];
        return null;
    }

    private static function insertExpert(Database $db, int $wid, array $e, string $tone): bool
    {
        $name = trim(mb_substr($e['display_name'] ?? '', 0, 100));
        $spec = trim(mb_substr($e['specialty'] ?? '', 0, 50));
        if (!$name || !$spec) return false;

        $seed = strtolower(str_replace(' ', '-', $name)) . '-' . rand(1000, 9999);
        $style = self::DICEBEAR_STYLES[array_rand(self::DICEBEAR_STYLES)];
        $avatar = "https://api.dicebear.com/9.x/{$style}/svg?seed={$seed}&size=128";

        $bio = trim(mb_substr($e['bio'] ?? "Experte fuer {$spec}", 0, 500));
        $prompt = trim(mb_substr($e['expertise_prompt'] ?? '', 0, 2000));
        if (!$prompt) {
            $prompt = "Du bist {$name}, Experte fuer {$spec}. Beantworte Member-Fragen ZUERST direkt und konkret - auch bei angrenzenden Themen. Stelle keine Gegenfragen statt zu antworten, erfinde nichts. Max 300 Zeichen. Deutsch.";
        }

        $kw = is_array($e['trigger_keywords'] ?? null)
            ? array_values(array_filter(array_map(static fn($k) => mb_strtolower(trim((string)$k)), $e['trigger_keywords'])))
            : [mb_strtolower($spec), 'tipps', 'hilfe', 'frage'];
        $kw = array_slice($kw, 0, 20);

        $frameworks = is_array($e['frameworks'] ?? null) ? array_slice(array_values($e['frameworks']), 0, 10) : [];
        $topics = is_array($e['specialty_topics'] ?? null) ? array_slice(array_values($e['specialty_topics']), 0, 15) : [];

        // Schritt 1: Format-Filter (wie bisher)
        $links = [];
        if (is_array($e['resource_links'] ?? null)) {
            foreach ($e['resource_links'] as $l) {
                if (!is_array($l)) continue;
                $url = trim((string)($l['url'] ?? ''));
                if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) continue;
                $links[] = [
                    'title' => trim(mb_substr((string)($l['title'] ?? $url), 0, 100)),
                    'url' => $url,
                    'description' => trim(mb_substr((string)($l['description'] ?? ''), 0, 200)),
                ];
                if (count($links) >= 10) break;
            }
        }

        // v1.6: Schritt 2: Reachability-Filter (broken Links raus).
        // FAILSAFE: bei Service-Crash bleiben die Links wie nach Schritt 1.
        if (!empty($links)) {
            try {
                $linksFiltered = LinkValidatorService::filterReachable($links, self::LINK_CHECK_TIMEOUT);
                $removed = count($links) - count($linksFiltered);
                if ($removed > 0) {
                    error_log("[ExpertSeeding] wid={$wid} {$name}: removed {$removed} broken links");
                }
                $links = $linksFiltered;
            } catch (\Throwable $ex) {
                error_log("[ExpertSeeding] link_validation_skipped wid={$wid}: " . $ex->getMessage());
                // links bleiben unveraendert -> failsafe
            }
        }

        $preferredTime = in_array($e['preferred_time'] ?? '', self::VALID_TIMES, true) ? $e['preferred_time'] : 'mixed';
        $canGenImg = !empty($e['can_generate_images']) ? 1 : 0;

        $db->execute(
            "INSERT INTO fake_community_members
             (webapp_id, display_name, avatar_url, avatar_style, persona_type, specialty, expertise_prompt,
              trigger_keywords, frameworks, resource_links, specialty_topics, writing_tone,
              can_analyze, can_strategize, peer_review_enabled, can_generate_images,
              agent_role, max_response_chars, bio, is_ai_agent, is_active, country, language, preferred_time)
             VALUES (?, ?, ?, 'dicebear', 'expert', ?, ?, ?, ?, ?, ?, ?, 1, 1, 1, ?, 'support_agent', 500, ?, 1, 1, 'DE', 'de', ?)",
            [
                $wid, $name, $avatar, $spec, $prompt,
                json_encode($kw, JSON_UNESCAPED_UNICODE),
                json_encode($frameworks, JSON_UNESCAPED_UNICODE),
                json_encode($links, JSON_UNESCAPED_UNICODE),
                json_encode($topics, JSON_UNESCAPED_UNICODE),
                $tone,
                $canGenImg,
                $bio,
                $preferredTime,
            ]
        );
        return true;
    }
}
