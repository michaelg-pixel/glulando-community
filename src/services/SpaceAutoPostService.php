<?php
/**
 * glulando.de — Space Auto-Post Service v2.4
 * v2.4 (2026-07-25): + ResourcePushSelector NACH dem AntiHallucinationGuard.
 *      Der Guard listet Resources nur defensiv ("lieber gar keine verlinken")
 *      -> pdf_resources wurden faktisch nie verlinkt. Der Selector waehlt
 *      deterministisch EINE thematisch passende Resource vor und fordert die
 *      Verlinkung aktiv ein (Recency: letzte Anweisung gewinnt). Premium 50%,
 *      sonst 40% der Posts. Fail-safe. + Typo im Premium-Prompt korrigiert.
 * v2.3 (2026-07-25): Premium-Spaces (VIP / Punkte-Space)
 *      a) run()-Query: webapp_id=1 bleibt ausgeschlossen, ABER Premium-Spaces
 *         (access_type IN 'paid','credits') sind ausgenommen. Grund: der
 *         VIP-/Punkte-Space der Insider-Community soll exklusiven KI-Content
 *         bekommen. Freie Spaces von webapp_id=1 bleiben unberuehrt.
 *      b) Premium-Erkennung jetzt 'paid' ODER 'credits' (bisher nur 'paid') —
 *         Punkte-Spaces bekamen den Premium-Prompt gar nicht.
 *      c) Verschaerfter Premium-Prompt: Schritt-fuer-Schritt, Zahlen, Protokolle,
 *         Fallbeispiele; keine Allgemeinplaetze; 600-1100 Zeichen statt 700.
 *      d) Space-Dedup: letzte 6 KI-Posts desselben Space als "NICHT wiederholen"
 *         im Prompt (fail-safe) → keine Themen-Doppler im VIP-Bereich.
 * v2.2 (2026-07-19): + KI-Bilder fuer Experten-Posts via FakeMemberImageService
 *      (bestehende Pipeline: Tenant-Toggle fake_members_ai_images, 25%-Quote,
 *      Topic-Match, Credit-Check, fal.ai Flux). Nur bei fake_member_id (Experte),
 *      NICHT beim Coach. Fail-silent: scheitert die Bildgenerierung, wird der
 *      Post ohne Bild veroeffentlicht. pickPersona liefert dafuer zusaetzlich
 *      persona_type + country aus fake_community_members.
 * v2.1 (2026-07-18): Coach-Persona setzt jetzt display_name_override auf den
 *      eingestellten KI-Coach-Namen (CommunityDisplayNameHelper ->
 *      webapp_ai_settings.agent_name). Bisher war display_name_override im
 *      Coach-Fall NULL -> der Post erschien unter dem Admin-Klarnamen. Experten
 *      (fake_member) unveraendert. Fail-safe: leerer agent_name faellt auf den
 *      bisherigen Fallback zurueck.
 * v2.0 (2026-07-06): + KI-Wissensbasis (RAG) im Prompt. Hinterlegte PDFs/Texte
 *      (knowledge_chunks) werden thematisch ueber die Space-Topics als Query
 *      abgerufen und als Kontextblock angehaengt. Additiv + fail-safe (try/catch),
 *      keine Aenderung an bestehender Logik. Analog Reply-Pfad
 *      (FakeMemberExpertReplyService nutzt RagEnforcer->buildEnforcedContext).
 *      Bisher floss die Wissensbasis NUR in Antworten/Kommentare, nicht in
 *      eigenstaendige Auto-Posts.
 * v1.9 (2026-06-08): run()-Query schliesst webapp_id=1 (SuperAdmin Insider-
 *      Community) aus -> AND sc.webapp_id <> 1. Geschaeftsregel: webapp_id=1
 *      wird IMMER von automatisierten Operationen ausgenommen, die auf
 *      Tenant-Communities zielen. Bisher liefen Space-Auto-Posts auch in der
 *      eigenen Insider-Community (Space "Templates & Tools" etc.). Nur diese
 *      eine WHERE-Bedingung ergaenzt, sonst identisch zu v1.8.
 * v1.8 (2026-06-07): AdvertLabelEnforcer::enforce() mit $webappId aufgerufen ->
 *      v1.3/v1.4 autoLinkNamedResources() greift jetzt auch fuer Space-Auto-Posts:
 *      nennt ein KI-Experte einen echten Resource-Titel ohne Link, wird der
 *      /resources/{id}-Link automatisch nachgetragen (kein toter PDF-Verweis +
 *      Werbe-Label). Vorher ohne $webappId -> Backstop lief nicht (gleicher Bug
 *      wie im Auto-Post bis v8.9 + Experten-Replies). Nur diese eine Zeile
 *      geaendert, sonst identisch zu v1.7.
 * v1.7 (2026-05-29): + AiPostQualityFilter::passes() vor Return in
 *      generateContent(). Blockt KI-Posts ohne Substanz (z.B. inhaltsleere
 *      Marketing-Header). Greift fuer alle Space-Auto-Posts.
 * v1.6 (2026-05-22): + AdvertLabelEnforcer::enforce() nach PostContentSanitizer
 *      als deterministischer Werbe-Label-Backstop (UWG §5a Abs. 4). Vorher
 *      haftete die Kennzeichnung allein an AiComplianceTextRules (Prompt);
 *      der AntiHallucinationGuard erlaubt KI-Experten aber das Verlinken
 *      echter Affiliate-Produkte — fremde Links koennten so ungelabelt
 *      durchrutschen. Jetzt analog CommunityAutoPostController v7.9.
 * v1.5 (2026-05-22): + PostContentSanitizer::clean() auf dem generierten Text
 *      (deterministische 2. Schicht). Entfernt halluzinierte Platzhalter-Links
 *      wie "[Link zum Kurs]", die der AntiHallucinationGuard (Prompt) zwar
 *      verbietet, ein LLM aber gelegentlich trotzdem erzeugt.
 * v1.4 (2026-05-22): + AntiHallucinationGuard im System-Prompt — KI-Experten
 *      duerfen NUR echte pdf_resources/courses/affiliate-products verlinken,
 *      niemals Templates/Checklisten/PDFs erfinden. Bei leerer Library:
 *      reiner Wissens-Content ohne CTA. Steht als letzte Anweisung im Prompt
 *      (Recency). + ResourceUsageTracker::track() nach Insert (Smart-Rotation
 *      greift jetzt auch fuer Space-Posts) — analog CommunityAutoPostController.
 * v1.3 (2026-05-10): + Coach-Dedup: Wenn admin heute bereits als KI gepostet hat
 *      (via CommunityAutoPostController) und mode='mix', wird stattdessen ein
 *      KI-Experte gewaehlt → kein doppelter Coach-Post mehr.
 *      + Kurs-Dedup: Kurse die in den letzten 24h bereits empfohlen wurden,
 *      werden im Prompt als "bereits genutzt" markiert → kein doppelter Kurs.
 * v1.2 (2026-05-09): + AiComplianceTextRules am Ende des System-Prompts.
 * v1.1: Bugfixes - is_archived NULL-robust, SpaceNotificationService-Hook.
 * v1.0: Initial
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceAutoPostService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public static function cronRun(): int
    {
        $svc = new self();
        return $svc->run();
    }

    public function run(): int
    {
        // v2.3: webapp_id=1 weiterhin ausgeschlossen — ausser Premium-Spaces
        // (paid/credits), die exklusiven Content bekommen sollen.
        $rows = $this->db->query(
            "SELECT sc.space_id, sc.webapp_id, sc.autopost_frequency, sc.autopost_topics,
                    sc.autopost_as, sc.autopost_last_run,
                    s.name AS space_name, s.description AS space_description, s.access_type
             FROM community_space_ai_config sc
             JOIN community_spaces s ON s.id = sc.space_id
             WHERE sc.autopost_enabled = 1
               AND (sc.webapp_id <> 1 OR s.access_type IN ('paid','credits'))
               AND s.status = 'active'
               AND COALESCE(s.is_archived, 0) = 0"
        );
        if (empty($rows)) return 0;

        $created = 0;
        foreach ($rows as $cfg) {
            try {
                if (!$this->isDue($cfg)) continue;
                $postId = $this->generateAndInsert($cfg);
                if ($postId) {
                    $this->db->execute(
                        "UPDATE community_space_ai_config SET autopost_last_run = NOW() WHERE space_id = ?",
                        [$cfg->space_id]
                    );
                    try {
                        (new SpaceNotificationService())->onNewSpacePost(
                            (int)$postId, (int)$cfg->webapp_id, (int)$cfg->space_id
                        );
                    } catch (\Throwable $e) {
                        error_log("[SpaceAutoPost] notify err: " . $e->getMessage());
                    }
                    $created++;
                }
            } catch (\Throwable $e) {
                error_log("[SpaceAutoPost] space={$cfg->space_id} err: " . $e->getMessage());
            }
        }
        return $created;
    }

    private function isDue(object $cfg): bool
    {
        $freq = max(1, min(7, (int)($cfg->autopost_frequency ?? 3)));
        $minHours = (int)floor(168 / $freq);
        if (empty($cfg->autopost_last_run)) return true;
        $lastTs = strtotime($cfg->autopost_last_run);
        if (!$lastTs) return true;
        return (time() - $lastTs) >= ($minHours * 3600);
    }

    private function generateAndInsert(object $cfg): ?int
    {
        $adminId = $this->getAdminUserId((int)$cfg->webapp_id);
        if (!$adminId) return null;

        $persona = $this->pickPersona((int)$cfg->webapp_id, (string)($cfg->autopost_as ?? 'mix'));
        $content = $this->generateContent($cfg, $persona);
        if (!$content) return null;

        $fakeMemberId = $persona['fake_member_id'] ?? null;
        $displayName  = $persona['display_name']  ?? null;
        $avatarUrl    = $persona['avatar_url']    ?? null;

        // v2.2: KI-Bild fuer Experten-Posts — bestehende FakeMemberImageService-
        // Pipeline (Toggle, Quote, Topic-Match, Credits alles darin). Nur bei
        // Experten (fake_member_id), nie beim Coach. Fail-silent.
        $mediaUrl  = null;
        $mediaType = 'none';
        if ($fakeMemberId) {
            try {
                $memberObj = (object)[
                    'display_name' => $displayName,
                    'persona_type' => $persona['persona_type'] ?? 'expert',
                    'country'      => $persona['country'] ?? 'DE',
                ];
                $img = (new FakeMemberImageService())->maybeGenerateImage(
                    (int)$cfg->webapp_id, $content, $memberObj
                );
                if (!empty($img['media_url'])) {
                    $mediaUrl  = $img['media_url'];
                    $mediaType = $img['media_type'] ?? 'image';
                }
            } catch (\Throwable $e) {
                error_log("[SpaceAutoPost] image: " . $e->getMessage());
            }
        }

        $postId = $this->db->insert(
            "INSERT INTO posts
                (webapp_id, user_id, content, space_id, media_url, media_type,
                 likes_count, comments_count, is_pinned, is_ai_generated,
                 fake_member_id, display_name_override, avatar_url_override,
                 created_at, last_activity_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, 0, 0, 1, ?, ?, ?, NOW(), NOW())",
            [
                (int)$cfg->webapp_id, $adminId, $content, (int)$cfg->space_id,
                $mediaUrl, $mediaType,
                $fakeMemberId, $displayName, $avatarUrl,
            ]
        );

        if ($postId && $fakeMemberId) {
            try {
                $this->db->insert(
                    "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at)
                     VALUES (?, ?, 'post', ?, ?, NOW())",
                    [(int)$cfg->webapp_id, $fakeMemberId, $postId, mb_substr($content, 0, 500)]
                );
                $this->db->execute(
                    "UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?",
                    [$fakeMemberId]
                );
            } catch (\Throwable $e) {}
        }

        // v1.4: Resource-Usage-Tracking (Smart-Rotation) — wenn der Post einen
        // /resources/{id} Link enthaelt, last_linked_at + link_count updaten,
        // damit AntiHallucinationGuard beim naechsten Call andere Resources zeigt.
        if ($postId) {
            try { ResourceUsageTracker::track((int)$cfg->webapp_id, (string)$content); }
            catch (\Throwable $e) { error_log("[SpaceAutoPost] usage-track: " . $e->getMessage()); }
        }

        return (int)$postId;
    }

    /**
     * Persona-Auswahl:
     *   coach  -> immer Admin (kein fake_member_id)
     *   expert -> zufaelliger KI-Experte (specialty IS NOT NULL)
     *   mix    -> 50/50, ABER: v1.3 Coach-Dedup — wenn Admin heute bereits
     *             als KI gepostet hat, immer Experte waehlen.
     */
    private function pickPersona(int $webappId, string $mode): array
    {
        // v1.3: Coach-Dedup — verhindert doppelten Coach-Post am selben Tag
        if ($mode === 'mix' || $mode === 'coach') {
            $adminId = $this->getAdminUserId($webappId);
            if ($adminId) {
                $coachPostedToday = $this->db->queryOne(
                    "SELECT id FROM posts
                     WHERE webapp_id = ? AND user_id = ? AND is_ai_generated = 1
                       AND space_id IS NULL AND DATE(created_at) = CURDATE()
                     LIMIT 1",
                    [$webappId, $adminId]
                );
                if ($coachPostedToday) {
                    // Admin (Coach) hat heute bereits via CommunityAutoPost gepostet → Experte erzwingen
                    $mode = 'expert';
                }
            }
        }

        $useExpert = match ($mode) {
            'expert' => true,
            'coach'  => false,
            default  => (mt_rand(0, 1) === 1),
        };

        if ($useExpert) {
            // v2.2: + persona_type, country (fuer FakeMemberImageService)
            $expert = $this->db->queryOne(
                "SELECT id, display_name, avatar_url, specialty, expertise_prompt, writing_style,
                        persona_type, country
                 FROM fake_community_members
                 WHERE webapp_id = ? AND is_active = 1 AND specialty IS NOT NULL
                 ORDER BY RAND() LIMIT 1",
                [$webappId]
            );
            if ($expert) {
                return [
                    'fake_member_id' => (int)$expert->id,
                    'display_name'   => $expert->display_name,
                    'avatar_url'     => $expert->avatar_url,
                    'specialty'      => $expert->specialty,
                    'extra_prompt'   => trim(($expert->expertise_prompt ?? '') . "\n" . ($expert->writing_style ?? '')),
                    'role_label'     => 'Experte',
                    'persona_type'   => $expert->persona_type ?? 'expert',
                    'country'        => $expert->country ?? 'DE',
                ];
            }
        }

        // Coach-Fallback
        $admin = $this->db->queryOne(
            "SELECT u.first_name, u.name FROM users u
             JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
            [$webappId]
        );
        $coachName = trim(($admin->first_name ?? '') ?: ($admin->name ?? 'Coach'));

        // v2.1: Eingestellter KI-Coach-Name als sichtbarer Autor. Ist ein
        // agent_name gesetzt, erscheint der Post unter diesem Namen (nicht mehr
        // unter dem Admin-Klarnamen via COALESCE). Fail-safe: bei Fehler bleibt
        // display_name NULL (Fallback auf u.name wie bisher).
        $coachDisplayName = null;
        try {
            $coachDisplayName = CommunityDisplayNameHelper::aiCoachName($webappId, $this->getAdminUserId($webappId));
        } catch (\Throwable $e) { error_log("[SpaceAutoPost] coachName: " . $e->getMessage()); }

        return [
            'fake_member_id' => null,
            'display_name'   => $coachDisplayName,
            'avatar_url'     => null,
            'role_label'     => 'Coach',
            'coach_name'     => $coachName,
        ];
    }

    /**
     * v2.3: Letzte KI-Posts desselben Space als Anti-Doppler-Kontext.
     * Fail-safe: bei Fehler leerer String.
     */
    private function getRecentSpacePosts(int $webappId, int $spaceId): string
    {
        try {
            $rows = $this->db->query(
                "SELECT LEFT(content, 90) AS preview FROM posts
                 WHERE webapp_id = ? AND space_id = ? AND is_ai_generated = 1
                 ORDER BY created_at DESC LIMIT 6",
                [$webappId, $spaceId]
            );
            if (empty($rows)) return '';
            $lines = [];
            foreach ($rows as $r) {
                $p = trim(preg_replace('/\s+/', ' ', (string)$r->preview));
                if ($p !== '') $lines[] = '- ' . $p;
            }
            return implode("\n", $lines);
        } catch (\Throwable $e) {
            error_log("[SpaceAutoPost] recent: " . $e->getMessage());
            return '';
        }
    }

    private function generateContent(object $cfg, array $persona): ?string
    {
        $spaceName = $cfg->space_name ?? 'diesem Space';
        $spaceDesc = trim((string)($cfg->space_description ?? ''));
        $topics    = trim((string)($cfg->autopost_topics ?? '')) ?: $spaceDesc ?: 'Mehrwert-Tipp passend zum Space';
        // v2.3: Premium = bezahlt ODER punktebasiert (VIP-Space)
        $isPremium = in_array((string)($cfg->access_type ?? ''), ['paid', 'credits'], true);

        $personaIntro = !empty($persona['fake_member_id'])
            ? "Du bist '{$persona['display_name']}', Experte fuer '{$persona['specialty']}' in der Community."
            : "Du bist '{$persona['coach_name']}', der Coach dieser Community.";

        $sys  = "{$personaIntro}\n";
        $sys .= "Schreibe einen authentischen Post fuer den Space '{$spaceName}'.\n";
        if ($spaceDesc) $sys .= "Space-Thema: {$spaceDesc}\n";
        $sys .= "Inhaltlicher Fokus: {$topics}\n";
        if ($isPremium) {
            // v2.3: verschaerfter Premium-Prompt
            $sys .= "WICHTIG: Das ist ein EXKLUSIVER Premium-Space. Nur freigeschaltete Mitglieder lesen das.\n";
            $sys .= "- Liefere Inhalte, die es im freien Feed NICHT gibt.\n";
            $sys .= "- Pflicht: konkrete Schritt-fuer-Schritt-Anleitung ODER Protokoll/Wochenplan ODER Fallbeispiel mit Zahlen ODER Checkliste.\n";
            $sys .= "- Erklaere das WIE, nicht nur das WAS. Gehe in die Tiefe.\n";
            $sys .= "- Verboten: Allgemeinplaetze, Motivationssprueche, Smalltalk, reine Anmoderation.\n";
        }
        if (!empty($persona['extra_prompt'])) {
            $sys .= "Stil: " . mb_substr($persona['extra_prompt'], 0, 300) . "\n";
        }

        // v2.3: Space-Dedup — Themen der letzten Posts nicht wiederholen
        $recentSpace = $this->getRecentSpacePosts((int)$cfg->webapp_id, (int)$cfg->space_id);
        if ($recentSpace !== '') {
            $sys .= "\nBEREITS IN DIESEM SPACE GEPOSTET — Thema NICHT wiederholen:\n{$recentSpace}\n";
        }

        // v1.3: Kurs-Dedup — bereits in den letzten 24h erwaehnte Kurse vermeiden
        $recentCoursePosts = $this->db->query(
            "SELECT content FROM posts
             WHERE webapp_id = ? AND is_ai_generated = 1
               AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
               AND content LIKE '%Kurs%'
             ORDER BY created_at DESC LIMIT 3",
            [(int)$cfg->webapp_id]
        );
        if (!empty($recentCoursePosts)) {
            $sys .= "\nWICHTIG: Folgende Kurse wurden in den letzten 24h bereits erwaehnt — bitte NICHT nochmal empfehlen:\n";
            foreach ($recentCoursePosts as $rp) {
                if (preg_match('/\"([^\"]{5,80})\"\s*(?:Kurs|Modul|Lektion)/u', $rp->content, $m)) {
                    $sys .= "- {$m[1]}\n";
                }
            }
        }

        $sys .= "\nFORMAT:\n";
        $sys .= "1. HOOK (1 Satz, neugierig machen)\n";
        $sys .= "2. Leerzeile\n";
        if ($isPremium) {
            $sys .= "3. HAUPTTEIL (2-4 kurze Absaetze oder nummerierte Schritte, mit Leerzeile getrennt)\n";
        } else {
            $sys .= "3. HAUPTTEIL (1-2 kurze Absaetze, max 3 Saetze pro Absatz, mit Leerzeile getrennt)\n";
        }
        $sys .= "4. Leerzeile\n";
        $sys .= "5. ABSCHLUSS: Frage an die Community auf eigener Zeile\n\n";
        if ($isPremium) {
            $sys .= "REGELN: 600-1100 Zeichen, tiefgehend und konkret. Max 2 Emojis. Du-Form. Keine Markdown-Sterne. Keine Headlines. Kein Label am Anfang.";
        } else {
            $sys .= "REGELN: Max 700 Zeichen. Max 2 Emojis. Du-Form. Keine Markdown-Sterne. Keine Headlines. Kein Label am Anfang.";
        }

        // v1.2: EU KI-VO Art. 50 + UWG
        try {
            $coachName = $persona['coach_name'] ?? '';
            $sys .= AiComplianceTextRules::block('auto_post', $coachName, true);
        } catch (\Throwable $e) { error_log("[SpaceAutoPost] ComplianceRules: " . $e->getMessage()); }

        // v2.0: KI-Wissensbasis (RAG) — hinterlegte PDFs/Texte thematisch
        // einbinden. Query = Space-Topics + Space-Thema. Additiv, fail-safe.
        // Greift nur, wenn RAG aktiv + Embedder bereit + Treffer ueber Threshold.
        try {
            $ragQuery = trim(($topics ?? '') . ' ' . $spaceDesc);
            if ($ragQuery !== '') {
                $rag    = new RagService();
                $chunks = $rag->retrieve((int)$cfg->webapp_id, $ragQuery);
                if (!empty($chunks)) {
                    $sys .= "\n\n" . $rag->buildContextBlock($chunks);
                }
            }
        } catch (\Throwable $e) { error_log("[SpaceAutoPost] RAG: " . $e->getMessage()); }

        // v1.4: AntiHallucinationGuard — KI-Experte darf NUR echte Resources/Kurse/
        // Affiliates verlinken, niemals PDFs/Templates/Checklisten erfinden. Bei leerer
        // Library: reiner Wissens-Content ohne CTA.
        try {
            $sys .= AntiHallucinationGuard::block((int)$cfg->webapp_id, true);
        } catch (\Throwable $e) { error_log("[SpaceAutoPost] AntiHalluc: " . $e->getMessage()); }

        // v2.4: ResourcePushSelector — MUSS nach dem Guard stehen (Recency).
        // Waehlt EINE thematisch passende Resource vor und fordert die
        // Verlinkung aktiv ein. Ohne Keyword-Treffer passiert nichts.
        try {
            $sys .= ResourcePushSelector::rule(
                (int)$cfg->webapp_id,
                trim($topics . ' ' . $spaceDesc),
                $isPremium ? 50 : 40
            );
        } catch (\Throwable $e) { error_log("[SpaceAutoPost] resPush: " . $e->getMessage()); }

        try {
            $model  = $this->ai->resolveModel((int)$cfg->webapp_id, 'coaching');
            $result = $this->ai->chat(
                $sys,
                [['role' => 'user', 'content' => 'Schreibe den Post.']],
                $model, (int)$cfg->webapp_id, 0.85, $isPremium ? 750 : 500
            );
            $text = trim($result['content'] ?? '');
            if (!$text) return null;
            // v1.5: Deterministische 2. Schicht — halluzinierte Platzhalter-Links raus.
            $text = PostContentSanitizer::clean($text);
            // v1.6/v1.8: Werbe-Label-Backstop (UWG §5a Abs. 4) + autoLinkNamedResources.
            $text = AdvertLabelEnforcer::enforce($text, 'de', (int)$cfg->webapp_id);
            $text = mb_substr($text, 0, 1400);
            // v1.7: Quality-Filter blockt inhaltsleere Marketing-Header-Posts.
            if (!AiPostQualityFilter::passes($text, 'SpaceAutoPost')) {
                return null;
            }
            return $text;
        } catch (\Throwable $e) {
            error_log("[SpaceAutoPost] AI err: " . $e->getMessage());
            return null;
        }
    }

    private function getAdminUserId(int $webappId): ?int
    {
        $row = $this->db->queryOne(
            "SELECT u.id FROM users u
             JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
            [$webappId]
        );
        if ($row) return (int)$row->id;
        $t = $this->db->queryOne(
            "SELECT t.owner_user_id FROM tenants t
             JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?",
            [$webappId]
        );
        return $t ? (int)$t->owner_user_id : null;
    }
}
