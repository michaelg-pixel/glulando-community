<?php
/**
 * glulando.de — ContentCalendarSeedingService v1.2 (LITE)
 * v1.2 16.06.2026: Mehr Engagement. (1) MIX auf 12 value / 18 question gedreht
 *      (vorher 18/12) + jeder value-Post endet jetzt mit einer kurzen Mini-Frage
 *      an die Community -> mehr Anlaesse zum Antworten. (2) Welcome-Post (Post 1)
 *      bekommt einen klaren CTA: Member sollen ihre Fragen direkt in die
 *      Kommentare stellen ("Frag mich oder die Experten jederzeit"). Reine
 *      Prompt-Aenderung, keine Logikaenderung. Wirkt nur fuer NEU geseedete
 *      Communities (Bestand hat seine 30 Posts bereits).
 * v1.1 21.05.2026: FIX Admin-Aufloesung fuer Additional Communities. Die
 *      Admin-Abfrage nutzte users.tenant_id = webapp.tenant_id — bei einer
 *      2. Community desselben Admins (tenant_type='additional') hat der Owner
 *      einen anderen tenant_id -> Abfrage leer -> 'no_admin' -> KEIN Content
 *      wurde geseedet (kein Coach, keine 30 Posts). Fix: zuerst ueber
 *      tenants.owner_user_id aufloesen, Fallback bleibt die alte Logik.
 * v1.0:
 * Erstellt beim Admin-Signup:
 *   1. EINEN KI-Coach in fake_community_members (separater Eintrag, specialty=NULL)
 *      Name + Geschlecht werden via KI passend zur Nische generiert.
 *   2. 30 vorgeplante Posts in scheduled_posts (status=scheduled, is_ai_generated=1)
 *      mit fake_member_id=$coachId + display_name_override + avatar_url_override.
 *      Wochen-Story-Struktur:
 *        Woche 1: Grundlagen / Einstieg
 *        Woche 2: Mindset / Hindernisse
 *        Woche 3: Praxis / Tools
 *        Woche 4: Ergebnisse / Skalieren
 *      v1.2: 40% Mehrwert-Posts + 60% Diskussionsfragen (engagement-first).
 *      Saisonaler Anker im Prompt (Fruehling/Sommer/Herbst/Winter).
 *      Post 1 = Welcome-Vorstellung in 5min (auto-pinned via seeding_source-Marker).
 *
 * Atomarer Lock via feature_flags(content_calendar_seeded) gegen Doppel-Seeding.
 * AI-Call ueber Plattform-Key (webapp_id=1) wie KiExpertSeedingService.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContentCalendarSeedingService
{
    public const SOURCE_WELCOME = 'signup_30day_seed_welcome';
    public const SOURCE_REGULAR = 'signup_30day_seed';
    private const PLATFORM_WEBAPP_ID = 1;
    private const TOTAL_DAYS = 30;
    private const DICEBEAR_FEMALE = ['lorelei-neutral', 'big-smile', 'notionists-neutral', 'personas'];
    private const DICEBEAR_MALE = ['adventurer-neutral', 'avataaars-neutral', 'micah', 'notionists-neutral'];

    /**
     * @return array{created:int,requested:int,errors:array}
     */
    public static function seedForWebapp(int $newWebappId, string $niche, string $communityName, string $tone = 'friendly'): array
    {
        if ($newWebappId <= self::PLATFORM_WEBAPP_ID) {
            return ['created' => 0, 'requested' => 0, 'errors' => ['superadmin_protected']];
        }
        $niche = trim(mb_substr($niche, 0, 200));
        $communityName = trim(mb_substr($communityName, 0, 200)) ?: 'Community';
        if (mb_strlen($niche) < 3) {
            return ['created' => 0, 'requested' => 0, 'errors' => ['niche_too_short']];
        }

        $db = Database::getInstance();

        // Atomarer Lock — verhindert Doppel-Seeding bei parallel-Requests
        try {
            $locked = $db->execute(
                "INSERT IGNORE INTO feature_flags (webapp_id, feature, enabled, source, activated_at)
                 VALUES (?, 'content_calendar_seeded', 1, 'superadmin', NOW())",
                [$newWebappId]
            );
            if ($locked === 0) {
                error_log("[ContentCalendarSeeding] LOCKED wid={$newWebappId} already_seeded");
                return ['created' => 0, 'requested' => 0, 'errors' => ['already_seeded']];
            }
        } catch (\Throwable $e) {
            error_log("[ContentCalendarSeeding] lock_fail wid={$newWebappId}: " . $e->getMessage());
            return ['created' => 0, 'requested' => 0, 'errors' => ['lock_failed']];
        }

        // v1.1: Admin-User holen — zuerst ueber tenants.owner_user_id (funktioniert
        // auch fuer Additional Communities), Fallback = alte tenant_id-Logik.
        $adminRow = $db->queryOne(
            "SELECT u.id, u.first_name, u.name FROM users u
             JOIN tenants t ON t.owner_user_id = u.id
             JOIN webapps w ON w.tenant_id = t.id
             WHERE w.id = ? LIMIT 1",
            [$newWebappId]
        );
        if (!$adminRow) {
            $adminRow = $db->queryOne(
                "SELECT u.id, u.first_name, u.name FROM users u
                 JOIN webapps w ON w.tenant_id = u.tenant_id
                 WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
                [$newWebappId]
            );
        }
        if (!$adminRow) {
            self::unlock($db, $newWebappId);
            return ['created' => 0, 'requested' => 0, 'errors' => ['no_admin']];
        }
        $adminId = (int)$adminRow->id;
        $adminFirstName = trim($adminRow->first_name ?: $adminRow->name) ?: 'Coach';

        // KI-Coach anlegen (oder existierenden finden — defensiv)
        $coach = self::createOrGetCoach($db, $newWebappId, $niche, $tone);
        if (!$coach) {
            self::unlock($db, $newWebappId);
            return ['created' => 0, 'requested' => 0, 'errors' => ['coach_failed']];
        }

        // 30 Posts via 1 KI-Call
        $posts = self::generate30Posts($niche, $communityName, $coach['display_name'], $adminFirstName);
        if (!$posts || count($posts) < 5) {
            self::unlock($db, $newWebappId);
            return ['created' => 0, 'requested' => 0, 'errors' => ['ai_failed']];
        }

        // Posts in scheduled_posts einfuegen
        [$timeStart, $timeEnd] = self::loadAutopostTime($db, $newWebappId);
        $created = self::insertPosts($db, $newWebappId, $adminId, $coach, $posts, $timeStart, $timeEnd);

        error_log("[ContentCalendarSeeding] done wid={$newWebappId} created={$created}/" . count($posts) . " coach={$coach['display_name']}");
        return ['created' => $created, 'requested' => count($posts), 'errors' => []];
    }

    private static function unlock(Database $db, int $wid): void
    {
        try {
            $db->execute("UPDATE feature_flags SET enabled = 0 WHERE webapp_id = ? AND feature = 'content_calendar_seeded'", [$wid]);
        } catch (\Throwable $e) {}
    }

    private static function createOrGetCoach(Database $db, int $wid, string $niche, string $tone): ?array
    {
        // Existierenden Coach finden? (specialty IS NULL = nicht-Experte, is_ai_agent=1)
        $existing = $db->queryOne(
            "SELECT id, display_name, avatar_url FROM fake_community_members
             WHERE webapp_id = ? AND specialty IS NULL AND is_ai_agent = 1
             ORDER BY id LIMIT 1",
            [$wid]
        );
        if ($existing) {
            return [
                'id' => (int)$existing->id,
                'display_name' => $existing->display_name,
                'avatar_url' => $existing->avatar_url,
            ];
        }

        // KI generiert Name + Geschlecht passend zur Nische
        $identity = self::generateCoachIdentity($niche);
        $name = $identity['name'];
        $gender = $identity['gender'];

        // Avatar
        $styles = $gender === 'male' ? self::DICEBEAR_MALE : self::DICEBEAR_FEMALE;
        $style = $styles[array_rand($styles)];
        $seed = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name)) . '-' . rand(1000, 9999);
        $avatar = "https://api.dicebear.com/9.x/{$style}/svg?seed={$seed}&size=128";

        $prompt = "Du bist {$name}, der KI-Coach dieser Community zum Thema '{$niche}'. "
                . "Du sprichst Mitglieder freundlich, motivierend und auf Augenhoehe an. Du-Form. "
                . "Du machst transparent, dass du eine KI bist. Max 600 Zeichen pro Antwort.";

        try {
            $id = $db->insert(
                "INSERT INTO fake_community_members
                 (webapp_id, display_name, avatar_url, avatar_style, persona_type, specialty,
                  expertise_prompt, bio, writing_tone, agent_role, max_response_chars,
                  is_ai_agent, is_active, country, language, preferred_time, disclosure_icon, ai_disclosure_label)
                 VALUES (?, ?, ?, 'dicebear', 'motivator', NULL,
                  ?, ?, ?, 'community_member', 600,
                  1, 1, 'DE', 'de', 'mixed', '🤖', ?)",
                [$wid, $name, $avatar, $prompt, "KI-Coach fuer {$niche}", $tone, "KI-Assistent {$name}"]
            );
            return ['id' => (int)$id, 'display_name' => $name, 'avatar_url' => $avatar];
        } catch (\Throwable $e) {
            error_log("[ContentCalendarSeeding] coach_insert_fail: " . $e->getMessage());
            return null;
        }
    }

    private static function generateCoachIdentity(string $niche): array
    {
        $fallback = [
            ['name' => 'Lisa', 'gender' => 'female'],
            ['name' => 'Anna', 'gender' => 'female'],
            ['name' => 'Max', 'gender' => 'male'],
            ['name' => 'Tom', 'gender' => 'male'],
        ];
        $system = "Du erfindest sympathische deutsche Vornamen fuer KI-Coaches. Antworte AUSSCHLIESSLICH mit validem JSON-Object, ohne Markdown.";
        $user = "Erfinde einen einpraegsamen deutschen Vornamen (1 Wort, max 12 Zeichen) fuer einen KI-Community-Coach.\n"
              . "Nische: {$niche}\n\n"
              . 'Format: {"name":"Vorname","gender":"male oder female"}';
        try {
            $data = AiServiceHelper::callJson(self::PLATFORM_WEBAPP_ID, $system, $user, 0.9);
            if (is_array($data) && !empty($data['name'])) {
                $n = trim(mb_substr((string)$data['name'], 0, 30));
                $g = in_array($data['gender'] ?? '', ['male', 'female'], true) ? $data['gender'] : 'female';
                if ($n) return ['name' => $n, 'gender' => $g];
            }
        } catch (\Throwable $e) {
            error_log("[ContentCalendarSeeding] identity_fail: " . $e->getMessage());
        }
        return $fallback[array_rand($fallback)];
    }

    private static function generate30Posts(string $niche, string $communityName, string $coachName, string $adminFirstName): ?array
    {
        $season = self::getSeasonalAnchor();
        $system = "Du bist Community-Content-Stratege fuer KI-Communities. Antworte AUSSCHLIESSLICH mit validem JSON-Array von 30 Objekten, ohne Markdown, ohne Codeblocks. Normales Deutsch mit Umlauten.";

        $user = "Erstelle 30 Posts fuer eine Community.\n\n"
              . "KONTEXT:\n"
              . "- Community: {$communityName}\n"
              . "- Nische: {$niche}\n"
              . "- KI-Coach Name: {$coachName}\n"
              . "- Admin Vorname (echter Coach): {$adminFirstName}\n"
              . "- Aktuelle Jahreszeit: {$season}\n\n"
              . "WOCHEN-STORY:\n"
              . "Posts 1-7 (Woche 1): Grundlagen + Einstieg in {$niche}.\n"
              . "Posts 8-14 (Woche 2): Mindset, Mythen, erste Hindernisse aufdecken.\n"
              . "Posts 15-21 (Woche 3): Konkrete Praxis-Tipps, Tools, Schritt-Anleitungen.\n"
              . "Posts 22-30 (Woche 4): Ergebnisse, Skalieren, naechste Stufe, Erfolgsstories.\n\n"
              . "MIX (40/60 — engagement-first):\n"
              . "- 12 'value'-Posts: Tipp/Insight/How-to. WICHTIG: Jeder value-Post endet trotzdem mit EINER kurzen Mini-Frage an die Community (1 Satz), damit Member antworten.\n"
              . "- 18 'question'-Posts: klar im Mittelpunkt steht eine offene, konkrete Frage an die Community.\n"
              . "- Verteile die 18 Frage-Posts gleichmaessig ueber alle 4 Wochen (nicht clustern).\n\n"
              . "POST 1 (Welcome — wichtig!):\n"
              . "Beginne EXAKT mit: \"Hallo, ich bin {$coachName}, der KI-Assistent vom Coach {$adminFirstName}.\"\n"
              . "Erklaere kurz: taegliche Impulse, Tipps, Fragen. "
              . "ZWINGEND enthalten (eigener Satz, freundlich): dass Member jederzeit ihre eigene Frage direkt in die Kommentare schreiben koennen und dass {$coachName} sowie die Community-Experten darauf antworten. "
              . "Schliesse mit einer einladenden Frage (z.B. woran die Member gerade arbeiten / wo sie Hilfe brauchen). Type='value'. Max 600 Zeichen.\n\n"
              . "POSTS 2-30:\n"
              . "- Ich-Form vom KI-Coach. KEIN 'Hallo'-Anfang.\n"
              . "- Direkt in den Content einsteigen\n"
              . "- Am ENDE jedes Posts eine neue Zeile mit: \"🤖 _{$coachName}, KI-Assistent von Coach {$adminFirstName}_\"\n"
              . "- Die Mini-Frage (value) bzw. Hauptfrage (question) steht VOR der Signatur.\n"
              . "- Max 700 Zeichen TOTAL inkl. Signatur\n"
              . "- Max 2 Emojis im Hauptteil\n"
              . "- Du-Form\n\n"
              . "ANTWORT (genau 30 Objekte):\n"
              . '[{"day":1,"type":"value","content":"..."},{"day":2,"type":"question","content":"..."},...,{"day":30,"type":"question","content":"..."}]';

        try {
            $data = AiServiceHelper::callJson(self::PLATFORM_WEBAPP_ID, $system, $user, 0.85);
            if (is_array($data) && isset($data[0])) return $data;
            if (is_array($data) && isset($data['posts']) && is_array($data['posts'])) return $data['posts'];
            return null;
        } catch (\Throwable $e) {
            error_log("[ContentCalendarSeeding] generate30_fail: " . $e->getMessage());
            return null;
        }
    }

    private static function getSeasonalAnchor(): string
    {
        $month = (int)date('n');
        if (in_array($month, [12, 1, 2])) return 'Winter / Jahreswechsel (Reflexion, Neuanfang, Vorsaetze)';
        if (in_array($month, [3, 4, 5])) return 'Fruehling (Neuanfang, Aufbruch, frische Energie)';
        if (in_array($month, [6, 7, 8])) return 'Sommer (Hochphase, Energie, Konzentration)';
        return 'Herbst (Ernte, Bilanz, Vorbereitung)';
    }

    private static function loadAutopostTime(Database $db, int $wid): array
    {
        $row = $db->queryOne(
            "SELECT autopost_time, autopost_time_end FROM community_ai_config WHERE webapp_id = ?",
            [$wid]
        );
        $start = ($row && $row->autopost_time) ? (string)$row->autopost_time : '09:00';
        $end = ($row && $row->autopost_time_end) ? (string)$row->autopost_time_end : '20:00';
        return [$start, $end];
    }

    private static function insertPosts(Database $db, int $wid, int $adminId, array $coach, array $posts, string $timeStart, string $timeEnd): int
    {
        $startHour = (int)substr($timeStart, 0, 2);
        $endHour = (int)substr($timeEnd, 0, 2);
        if ($endHour <= $startHour) $endHour = $startHour + 1;
        $hourRange = max(1, $endHour - $startHour);

        $created = 0;
        $nowTs = time();

        foreach ($posts as $idx => $p) {
            if ($idx >= self::TOTAL_DAYS) break;
            $content = trim((string)($p['content'] ?? ''));
            if (mb_strlen($content) < 20) continue;
            $content = mb_substr($content, 0, 1500);

            // Tag 1 (Welcome) → NOW+5min, gepinnt via seeding_source-Marker
            // Tag 2-30 → 1 Post/Tag, verteilte Uhrzeit innerhalb des Time-Range
            if ($idx === 0) {
                $ts = $nowTs + 300;
                $source = self::SOURCE_WELCOME;
            } else {
                $dayTs = strtotime("+{$idx} day", $nowTs);
                $hour = $startHour + (($idx * 7) % $hourRange);
                $minute = ($idx * 13) % 60;
                $ts = mktime($hour, $minute, 0, (int)date('n', $dayTs), (int)date('j', $dayTs), (int)date('Y', $dayTs));
                $source = self::SOURCE_REGULAR;
            }

            try {
                $db->insert(
                    "INSERT INTO scheduled_posts
                     (webapp_id, user_id, content, media_url, media_type, status, scheduled_at,
                      is_ai_generated, fake_member_id, display_name_override, avatar_url_override, seeding_source)
                     VALUES (?, ?, ?, NULL, 'none', 'scheduled', ?, 1, ?, ?, ?, ?)",
                    [
                        $wid, $adminId, $content,
                        gmdate('Y-m-d H:i:s', $ts),
                        $coach['id'], $coach['display_name'], $coach['avatar_url'], $source
                    ]
                );
                $created++;
            } catch (\Throwable $e) {
                error_log("[ContentCalendarSeeding] insert_fail day={$idx}: " . $e->getMessage());
            }
        }
        return $created;
    }
}
