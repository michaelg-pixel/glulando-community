<?php
/**
 * glulando.de — Space Auto-Reply Service v4.4
 * v4.4 (2026-06-16): KI-Coach-Delay fix 60 Min (DELAY_MIN=DELAY_MAX=60). Vorher
 *      random 120-240 Min -> Rueckfragen konnten bis 4h unbeantwortet bleiben.
 *      Wunsch: spaetestens nach 60 Min. Betrifft den Comment-Pfad (Rueckfragen);
 *      Posts werden weiter ueber den Post-Guard (v4.2) den Experten ueberlassen.
 *      Pro Space weiter via auto_reply_delay_minutes (>0) uebersteuerbar.
 * v4.3 (2026-06-14): Coach-First-Guard adminWroteLast(). Hat der echte Admin/
 *      Coach den LETZTEN Beitrag im Post-Thread (manuell) geschrieben und der
 *      Member nicht mehr reagiert, legt der KI-Coach NICHT nach. Ausnahme:
 *      direkte @-Ansprache (tagged/admin_mention). Verhindert, dass die KI eine
 *      Antwort an einen manuellen Coach-Beitrag anhaengt.
 * v4.2 (2026-06-14): Cross-System-Guard + Post-Coach-Restriktion.
 *      1) Post-Pfad: Der KI-Coach antwortet auf Posts nur noch bei direkter
 *         @-Ansprache (trigger_reason tagged/admin_mention). Bei all/question/
 *         help uebernehmen die KI-Experten den ersten Post-Reply -> kein
 *         Doppel-Reply Coach+Experte mehr. Rueckfragen laufen ueber den
 *         Comment-Pfad (autoreply-queue) und bleiben unberuehrt.
 *      2) Max 1 KI-Antwort pro Post: aiAlreadyReplied() prueft, ob bereits eine
 *         KI-Antwort (Experte fake_member_id ODER Coach is_ai_reply=1) als
 *         Top-Level-Kommentar (parent_id NULL) auf dem Post liegt. Falls ja und
 *         nicht direkt getaggt -> skip.
 * v4.1 (2026-06-13): Smalltalk-Heuristik (Variante A) im Community-First-Guard.
 *      humanHasReplied() wertet jetzt pro menschlichem Kommentar aus:
 *      - manueller Admin/Coach-Reply -> zaehlt IMMER als Antwort.
 *      - Member-Reply -> zaehlt nur, wenn ReplyTriggerHelper::isSubstantialAnswer()
 *        (laenge >= 80 + keine reine Floskel). Reiner Smalltalk ("hab das auch",
 *        "genau", "+1") stoppt die KI NICHT mehr -> die eigentliche Frage wird
 *        weiterhin beantwortet. Spiegelt autoreply-queue v4.4 (Comment-Pfad).
 * v4.0 (2026-06-13): Admin-Reply-Guard (Post-Pfad). Der Vorrang-Check zaehlt
 *      jetzt AUCH den manuellen Admin/Coach-Kommentar als menschliche Antwort
 *      (vorher ueber user_id <> adminId ausgeschlossen). Hat der echte Coach den
 *      Post bereits persoenlich kommentiert, haelt sich der KI-Coach zurueck ->
 *      keine Doppel-Antwort. Unterscheidung manuell vs. KI: is_ai_reply=0 +
 *      fake_member_id NULL = Mensch (Member ODER Admin). KI-Coach
 *      (is_ai_reply=1) und KI-Experten (fake_member_id gesetzt) zaehlen NICHT.
 *      Funktion umbenannt: realMemberHasReplied -> humanHasReplied. Spiegelt
 *      autoreply-queue v4.3 (Comment-Pfad).
 * v3.9 (2026-06-13): Community-First-Logik.
 *      1) Delay nicht mehr fix 2 Min, sondern randomisiert 120-240 Min
 *         (randomDelayMinutes()). Gibt echten Membern Raum, selbst zu antworten.
 *         Pro Space weiter ueber auto_reply_delay_minutes uebersteuerbar (>0).
 *      2) processQueue(): Vor dem KI-Reply Pruefung. Hat ein Mensch inzwischen
 *         geantwortet -> KI haelt sich zurueck (status 'skipped').
 *         Ausnahme: Trigger war 'tagged'/'admin_mention' -> direkte Ansprache
 *         an die KI wird IMMER beantwortet.
 * v3.8 (2026-06-07): KI-Coach kennt + verlinkt jetzt echte PDF-Resources.
 *      1) + AntiHallucinationGuard::block() im System-Prompt -> echte
 *         /resources/{id}-PDFs (aus /admin/courses -> pdf_resources, is_public=1)
 *         + Kurse + Affiliates. Bisher nur GlulandoKnowledgeBase (Plattform-Wissen),
 *         nicht die echten Community-Downloads -> KI-Coach halluzinierte Assets.
 *      2) AdvertLabelEnforcer::enforce() mit $webappId -> v1.3/v1.4
 *         autoLinkNamedResources(): genannter Resource-Titel ohne Link wird
 *         automatisch verlinkt (kein toter PDF-Verweis + Werbe-Label).
 * v3.7 (2026-05-30): + CommunityEventContextService - bei Event-/Termin-Fragen
 *      bekommt der KI-Coach echte Kalenderdaten in den Prompt. Verhindert
 *      Termin-Halluzination ("kein Event" / falsches Datum).
 * v3.6 (2026-05-27): KI-Coach-Reply (Standard-Pfad, Admin antwortet) laeuft nicht
 *      mehr unter dem Klarnamen. Beide comment-INSERTs setzen jetzt
 *      display_name_override = "KI-Assistent von {Vorname}". fake_member_id bleibt
 *      NULL -> "Coach"-Badge + is_ai_reply=1 ("KI"-Badge) = KI-Coach. Avatar bleibt
 *      Coach-Foto (Override NULL). Notification nutzt denselben Namen. Analog
 *      autoreply-queue v3.9.
 * v3.5 (2026-05-11): isDepthRequest erkennt "strategie/plan/brauche hilfe" →
 *      Member die eine Strategie anfragen bekommen echte Step-by-Step-Antwort
 *      statt zufaelligem 280-Zeichen-Reply.
 *      System-Prompt: "keine Selbstvorstellung" Regel ergaenzt.
 * v3.4 (2026-05-09): ensureAdvertLabel delegiert jetzt an zentralen
 *      AdvertLabelEnforcer (gleiche Garantie auch in Experten/Mentions/Auto-Posts).
 * v3.3: Depth-Request-Detection + Markdown-Stripping.
 * v3.2: Dynamische Limits + ensureAdvertLabel + post_id an getBestMatch.
 * v3.1: + AiComplianceTextRules::block() im System-Prompt.
 * v3.0: Lite-Mode mit OfferContextHelper.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceAutoReplyService
{
    private Database $db;
    private AiService $ai;

    private const MAX_REPLY_CHARS = 280;
    private const MAX_REPLY_CHARS_WITH_PRODUCT = 600;
    private const MAX_REPLY_CHARS_DEPTH = 1500;

    // v4.4: KI-Coach-Delay fix 60 Min (MIN=MAX). Spaetestens nach 60 Min, gibt
    // echten Membern aber 60 Min Vorlauf. Pro Space via auto_reply_delay_minutes
    // (>0) uebersteuerbar.
    private const DELAY_MIN_MINUTES = 60;
    private const DELAY_MAX_MINUTES = 60;

    private const REPLY_STYLES = [
        'zustimmung'        => 'Stimme kurz zu oder teile eine aehnliche Erfahrung. 1 Satz reicht.',
        'gegenfrage'        => 'Stelle eine kurze Gegenfrage die zum Nachdenken anregt. Nur die Frage.',
        'tipp'              => 'Gib genau EINEN konkreten Tipp. Kein Aufzaehlen.',
        'persoenlich'       => 'Teile eine kurze persoenliche Anekdote. 1-2 Saetze.',
        'emoji_react'       => 'Reagiere sehr kurz (5-15 Woerter). Wie WhatsApp.',
        'inhaltlich'        => 'Geh auf einen Punkt ein und ergaenze etwas Neues. Max 2 Saetze.',
        'direkte_ansprache' => 'Sprich den Autor direkt mit @AUTHOR_NAME an und bezieh dich auf seinen Kommentar. Wie "@max guter Punkt!" oder "@lisa probier mal X". Immer mit @ anfangen.',
    ];

    public function __construct() { $this->db = Database::getInstance(); $this->ai = new AiService(); }

    /**
     * v4.4: Delay fix 60 Min (MIN=MAX). random_int(60,60)=60 — bewusst belassen,
     * damit die Aufruflogik unveraendert bleibt.
     */
    private static function randomDelayMinutes(): int
    {
        return random_int(self::DELAY_MIN_MINUTES, self::DELAY_MAX_MINUTES);
    }

    public function handleNewPost(int $postId, int $webappId, int $authorId): bool
    {
        try {
            $post = $this->db->queryOne("SELECT id, space_id, content FROM posts WHERE id = ? AND webapp_id = ?", [$postId, $webappId]);
            if (!$post || empty($post->content)) return false;
            $author = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$authorId]);
            if (in_array($author->role ?? '', ['admin', 'superadmin'])) return false;

            if ($post->space_id) {
                $config = SpaceAiConfigService::getConfig($webappId, $postId);
                $cfgDelay = (int)($config->auto_reply_delay_minutes ?? 0);
                $delayMin = $cfgDelay > 0 ? $cfgDelay : self::randomDelayMinutes();
            } else {
                $cfg = $this->db->queryOne("SELECT enabled, auto_reply_mode FROM community_ai_config WHERE webapp_id = ?", [$webappId]);
                if (!$cfg) return false;
                $config = (object)[
                    'enabled' => (bool)$cfg->enabled,
                    'auto_reply_mode' => $cfg->auto_reply_mode ?? 'smart',
                ];
                $delayMin = self::randomDelayMinutes();
            }

            if (!$config->enabled || $config->auto_reply_mode === 'off') return false;
            $reason = $this->checkTrigger($config->auto_reply_mode, $post->content);
            if (!$reason) return false;

            $this->db->insert(
                "INSERT INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, trigger_reason, source_type, status, process_after, created_at) VALUES (?, 0, ?, ?, ?, 'post', 'pending', DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())",
                [$webappId, $postId, $authorId, $reason, $delayMin]
            );
            return true;
        } catch (\Throwable $e) {
            error_log("SpaceAutoReply::handleNewPost: " . $e->getMessage());
            return false;
        }
    }

    public function processQueue(int $limit = 5): int
    {
        $pending = $this->db->query(
            "SELECT * FROM comment_auto_reply_queue WHERE status = 'pending' AND source_type = 'post' AND (process_after IS NULL OR process_after <= NOW()) ORDER BY created_at ASC LIMIT ?",
            [$limit]
        );
        $processed = 0;
        foreach ($pending as $item) {
            $affected = $this->db->execute("UPDATE comment_auto_reply_queue SET status = 'processing' WHERE id = ? AND status = 'pending'", [$item->id]);
            if (!$affected) continue;

            if (SalesSignalDetector::isHandled((int)$item->webapp_id, (int)$item->post_id, $item->comment_id ? (int)$item->comment_id : null)) {
                $this->db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                continue;
            }

            $isDirect = in_array($item->trigger_reason ?? '', ['tagged', 'admin_mention'], true);

            // v4.2: Post-Pfad — der KI-Coach antwortet auf Posts NUR bei direkter
            // @-Ansprache. Bei all/question/help uebernehmen die KI-Experten den
            // ersten Post-Reply -> verhindert Doppel-Reply Coach+Experte.
            // Comment-Pfad (Rueckfragen) laeuft ueber autoreply-queue, nicht hier.
            if (!$isDirect && ($item->source_type ?? '') === 'post') {
                $this->db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                continue;
            }

            // v4.2: Max 1 KI-Antwort pro Post. Liegt schon eine KI-Antwort
            // (Experte ODER Coach) als Top-Level-Kommentar vor -> Coach zurueck.
            if (!$isDirect && $this->aiAlreadyReplied($item)) {
                $this->db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                continue;
            }

            // v4.3: Coach-First — hat der echte Admin/Coach zuletzt (manuell)
            // geschrieben und der Member nicht mehr reagiert, legt die KI NICHT
            // nach. Ausnahme: direkte Ansprache an die KI (tagged/admin_mention).
            if (!$isDirect && $this->adminWroteLast($item)) {
                $this->db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                continue;
            }

            // v3.9/v4.0/v4.1: Community-First + Admin-Reply-Guard + Smalltalk-
            // Heuristik. Hat ein Mensch substanziell geantwortet (Coach immer,
            // Member nur bei echtem Inhalt), haelt sich die KI zurueck — ausser
            // sie wurde direkt getaggt.
            if (!$isDirect && $this->humanHasReplied($item)) {
                $this->db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                continue;
            }

            try {
                $result = $this->executeReply($item);
                $status = $result ? 'done' : 'skipped';
            } catch (\Throwable $e) {
                error_log("SpaceAutoReply queue #{$item->id}: " . $e->getMessage());
                $status = 'failed';
            }
            $this->db->execute("UPDATE comment_auto_reply_queue SET status = ?, processed_at = NOW() WHERE id = ?", [$status, $item->id]);
            if ($status === 'done') $processed++;
        }
        return $processed;
    }

    /**
     * v4.2: Liegt bereits eine KI-Antwort als Top-Level-Kommentar (parent_id
     * NULL) auf dem Post? "KI" = Experte (fake_member_id gesetzt) ODER KI-Coach
     * (is_ai_reply = 1). Verhindert, dass Coach + Experte beide auf denselben
     * Post antworten (max 1 KI pro Post).
     */
    private function aiAlreadyReplied(object $item): bool
    {
        $row = $this->db->queryOne(
            "SELECT id FROM comments
             WHERE post_id = ?
               AND parent_id IS NULL
               AND (fake_member_id IS NOT NULL OR is_ai_reply = 1)
             LIMIT 1",
            [(int)$item->post_id]
        );
        return (bool)$row;
    }

    /**
     * v4.3: Hat der echte Admin/Coach (manuell) den LETZTEN Beitrag im Thread
     * geschrieben? Betrachtet Post-Autor + alle Top-Level-Kommentare, sortiert
     * nach Zeit. Ist der juengste Beitrag ein manueller Admin/Coach-Beitrag
     * (role admin/superadmin, is_ai_reply=0, fake_member_id NULL), haelt sich
     * die KI zurueck — der Coach hat das Gespraech uebernommen und der Member
     * hat (noch) nicht reagiert. Kein erneutes KI-Nachlegen.
     */
    private function adminWroteLast(object $item): bool
    {
        $last = $this->db->queryOne(
            "SELECT t.user_id, t.is_ai_reply, t.fake_member_id, u.role
             FROM (
                 SELECT p.user_id, 0 AS is_ai_reply, NULL AS fake_member_id, p.created_at
                 FROM posts p WHERE p.id = ?
                 UNION ALL
                 SELECT c.user_id, c.is_ai_reply, c.fake_member_id, c.created_at
                 FROM comments c WHERE c.post_id = ? AND c.parent_id IS NULL
             ) t
             JOIN users u ON u.id = t.user_id
             ORDER BY t.created_at DESC, t.is_ai_reply ASC
             LIMIT 1",
            [(int)$item->post_id, (int)$item->post_id]
        );
        if (!$last) return false;
        $isHuman = (int)($last->is_ai_reply ?? 0) === 0 && empty($last->fake_member_id);
        $isAdmin = in_array($last->role ?? '', ['admin', 'superadmin'], true);
        return $isHuman && $isAdmin;
    }

    /**
     * v4.1: Hat ein MENSCH substanziell auf den Post geantwortet?
     * "Mensch" = fake_member_id NULL und is_ai_reply = 0, nicht der Post-Autor.
     * Pro Treffer:
     *   - Admin/Coach (role admin/superadmin) -> zaehlt IMMER.
     *   - Member -> zaehlt nur, wenn der Kommentar substanziell ist
     *     (ReplyTriggerHelper::isSubstantialAnswer), sonst Smalltalk -> ignorieren.
     * KI-Coach (is_ai_reply=1) und KI-Experten (fake_member_id gesetzt) zaehlen
     * nicht. Trifft zu -> KI haelt sich zurueck.
     */
    private function humanHasReplied(object $item): bool
    {
        $authorId = (int)$item->user_id;

        $rows = $this->db->query(
            "SELECT c.content, u.role
             FROM comments c
             JOIN users u ON u.id = c.user_id
             WHERE c.post_id = ?
               AND c.fake_member_id IS NULL
               AND c.is_ai_reply = 0
               AND c.user_id <> ?",
            [(int)$item->post_id, $authorId]
        );
        if (empty($rows)) return false;

        foreach ($rows as $r) {
            $isAdmin = in_array($r->role ?? '', ['admin', 'superadmin'], true);
            if ($isAdmin) return true; // manueller Coach-Reply -> zaehlt immer
            if (ReplyTriggerHelper::isSubstantialAnswer($r->content ?? '')) return true;
        }
        return false;
    }

    private function executeReply(object $item): bool
    {
        $post = $this->db->queryOne("SELECT id, space_id, content FROM posts WHERE id = ? AND webapp_id = ?", [$item->post_id, $item->webapp_id]);
        if (!$post) return false;
        $content = $post->content;
        $authorName = '';
        $authorUser = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$item->user_id]);
        if ($authorUser) $authorName = $authorUser->first_name ?: $authorUser->name ?: '';

        if ($item->source_type === 'comment' && $item->comment_id) {
            $comment = $this->db->queryOne("SELECT content, display_name_override, fake_member_id FROM comments WHERE id = ?", [$item->comment_id]);
            if (!$comment) return false;
            $content = $comment->content ?: $post->content;
            if (!empty($comment->display_name_override)) $authorName = $comment->display_name_override;
        }
        if (empty($content)) return false;
        $adminUser = $this->getAdminUser($item->webapp_id);
        if (!$adminUser) {
            error_log("[SpaceAutoReply] No admin user found for wid={$item->webapp_id}");
            return false;
        }

        if ($post->space_id) {
            $config = SpaceAiConfigService::getConfig($item->webapp_id, $item->post_id);
            $space = $this->db->queryOne("SELECT name, description FROM community_spaces WHERE id = ?", [$post->space_id]);
        } else {
            $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$item->webapp_id]);
            if (!$cfg || !$cfg->enabled) return false;
            $config = (object)[
                'enabled' => (bool)$cfg->enabled, 'auto_reply_mode' => $cfg->auto_reply_mode ?? 'smart',
                'comment_style' => $cfg->comment_style ?? 'freundlich, hilfsbereit',
                'comment_prompt' => $cfg->comment_prompt ?? '', 'use_rag' => (bool)($cfg->use_rag ?? true),
                'rag_collection' => null, 'ai_persona_name' => null, 'recommend_products' => (bool)($cfg->recommend_products ?? true),
            ];
            $space = null;
        }

        $genResult = $this->generateReply($content, $config, $space, (int)$item->webapp_id, (int)$item->user_id, $authorName, (int)$item->post_id);
        if (!$genResult || empty($genResult['reply'])) return false;
        $reply   = $genResult['reply'];
        $product = $genResult['product'] ?? null;

        // v3.6: KI-Coach-Identitaet statt Klarname. fake_member_id bleibt NULL
        // -> "Coach"-Badge + is_ai_reply=1 ("KI"-Badge) = KI-Coach. Avatar bleibt
        // Coach-Foto (Override NULL -> COALESCE faellt auf users.avatar_url).
        $coachFirst = trim(($adminUser->first_name ?? '') ?: ($adminUser->name ?? '')) ?: 'Coach';
        $aiCoachName = 'KI-Assistent von ' . $coachFirst;

        $commentId = 0;
        if ($item->source_type === 'comment' && $item->comment_id) {
            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, parent_id, content, display_name_override, is_ai_reply, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
                [$item->post_id, $adminUser->id, $item->comment_id, $reply, $aiCoachName]
            );
        } else {
            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, content, display_name_override, is_ai_reply, created_at) VALUES (?, ?, ?, ?, 1, NOW())",
                [$item->post_id, $adminUser->id, $reply, $aiCoachName]
            );
        }
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$item->post_id]);

        if ($product && $this->replyContainsProduct($reply, $product)) {
            try {
                (new ProductRecommendationService())->trackRecommendationShown(
                    (int)$item->webapp_id, (int)$item->user_id, (int)$product['id'], (float)($product['relevance'] ?? 0)
                );
            } catch (\Throwable $e) { error_log('[SpaceAutoReply] Product-Tracking: ' . $e->getMessage()); }
        }

        if ($commentId) {
            try { (new CommentNotificationService())->notify($item->post_id, $commentId, $aiCoachName, (int)$adminUser->id); } catch (\Throwable $e) {}
        }
        return true;
    }

    private function checkTrigger(string $mode, string $content): ?string
    {
        return ReplyTriggerHelper::getReason($mode, $content);
    }

    private function isDepthRequest(string $content): bool
    {
        $c = mb_strtolower($content);
        if (preg_match('/\b(\d{1,2})\s*(schritte|steps|tipps|punkte)\b/u', $c)) return true;
        if (preg_match('/(schritt[\s-]?fuer[\s-]?schritt|step[\s-]?by[\s-]?step)/u', $c)) return true;
        if (preg_match('/(anleitung|guide|tutorial|wie\s+gehe?\s+ich\s+vor|wie\s+fang|wie\s+sollte\s+ich|wie\s+kann\s+ich|how\s+do\s+i)/u', $c)) return true;
        if (preg_match('/(erklaer\w*\s+mir|kannst\s+du\s+mir.*(geben|zeigen|erklaer))/u', $c)) return true;
        if (preg_match('/(action\s?plan|aktionsplan|roadmap|vorgehen|vorgehensweise)/u', $c)) return true;
        // v3.5: Strategie-Anfragen → immer Depth-Modus
        if (preg_match('/(strategi|strateg|ich\s+brauche?\s+(einen?\s+)?(plan|tipp|hilfe|rat)|brauch\w*\s+hilfe|gib\s+mir\s+(einen?\s+)?(tipp|plan|rat))/u', $c)) return true;
        return false;
    }

    /**
     * @return array{reply:string,product:?array}|null
     */
    private function generateReply(string $content, object $config, ?object $space, int $webappId, int $authorId = 0, string $authorName = '', int $postId = 0): ?array
    {
        $spaceName = $space->name ?? 'Community';
        $spaceDesc = $space->description ?? '';
        $personaName = $config->ai_persona_name ?? null;
        if (!$personaName) {
            $personaUser = $this->getAdminUser($webappId);
            $personaName = $personaUser ? ($personaUser->first_name ?? $personaUser->name ?? 'Coach') : 'Coach';
        }

        $style = $config->comment_style ?? 'freundlich, hilfsbereit, motivierend';
        $customPrompt = $config->comment_prompt ?? '';
        $modeInstruction = match ($config->auto_reply_mode) {
            'questions' => 'Antworte NUR bei echten Fragen. Bei reinen Aussagen: [NO_REPLY]',
            'smart'     => 'Antworte bei Fragen ODER erkennbaren Hilfegesuchen / Problemen. Bei reinen Zustimmungen oder Erfolgsmeldungen: [NO_REPLY]',
            'all'       => 'Antworte auf jeden Beitrag.',
            'tagged'    => 'Antworte NUR wenn @ki/@bot enthalten. Sonst: [NO_REPLY]',
            default     => '[NO_REPLY]',
        };

        $isDepth = $this->isDepthRequest($content);

        if ($isDepth) {
            $firstName = $authorName ? explode(' ', trim($authorName))[0] : '';
            $askLine = $firstName ? "@{$firstName} " : '';
            $styleInstruction = "Strukturierte Step-by-Step-Antwort. Format:"
                . "\n- 1 kurzer Einstieg (max 1 Satz, beginne mit '{$askLine}')"
                . "\n- 3-5 nummerierte Schritte. Schreibe sie als '1. Titel: Beschreibung...' (NICHT mit '**' oder Markdown)"
                . "\n- Pro Schritt 1-2 Saetze, konkret, mit Tools/Zahlen wenn moeglich."
                . "\n- 1 Abschluss-Satz mit Frage oder Motivation."
                . "\n- Absaetze durch Leerzeilen trennen."
                . "\n- KEIN **fett**, KEIN ## Header, KEIN * Bullet (Frontend rendert KEIN Markdown).";
        } else {
            $styleKeys = array_keys(self::REPLY_STYLES);
            $chosenKey = $styleKeys[array_rand($styleKeys)];
            $styleInstruction = self::REPLY_STYLES[$chosenKey];
            if ($authorName) {
                $firstName = explode(' ', trim($authorName))[0];
                $styleInstruction = str_replace('AUTHOR_NAME', $firstName, $styleInstruction);
            } else {
                if ($chosenKey === 'direkte_ansprache') $styleInstruction = self::REPLY_STYLES['inhaltlich'];
            }
        }

        $product = null;
        if ($authorId > 0 && !empty($config->recommend_products)) {
            try {
                $rec = new ProductRecommendationService();
                $product = $rec->getBestMatch($webappId, $authorId, $content, $postId > 0 ? $postId : null);
            } catch (\Throwable $e) { error_log('[SpaceAutoReply] Product-Match: ' . $e->getMessage()); }
        }

        if ($isDepth) {
            $maxChars  = self::MAX_REPLY_CHARS_DEPTH;
            $maxTokens = 900;
        } elseif ($product) {
            $maxChars  = self::MAX_REPLY_CHARS_WITH_PRODUCT;
            $maxTokens = 450;
        } else {
            $maxChars  = self::MAX_REPLY_CHARS;
            $maxTokens = 220;
        }

        // v3.7: Event-Frage? Dann mehr Platz fuer die echte Terminliste.
        $isEvent = CommunityEventContextService::isEventQuestion($content);
        if ($isEvent && $maxChars < self::MAX_REPLY_CHARS_WITH_PRODUCT) {
            $maxChars  = self::MAX_REPLY_CHARS_WITH_PRODUCT;
            $maxTokens = max($maxTokens, 450);
        }

        $sys = "Du bist '{$personaName}' in der Community '{$spaceName}'. Stil: {$style}";
        if ($spaceDesc) $sys .= " | Thema: {$spaceDesc}";
        if ($customPrompt) $sys .= "\nAdmin-Vorgabe: {$customPrompt}";
        $sys .= "\n\n{$modeInstruction}\n\nDEINE AUFGABE: {$styleInstruction}";
        $sys .= "\n\nSTRIKTE REGELN:\n- MAX {$maxChars} Zeichen.";
        $sys .= "\n- ZWINGEND: Antwort MUSS vollstaendig abgeschlossen sein.";
        $sys .= "\n- KEIN Markdown (kein **, kein ##, kein * Bullet). Reiner Text.";
        $sys .= "\n- KEINE Selbstvorstellung wie 'Hallo, ich bin [Name]' oder 'Ich bin dein KI-Assistent'. Antworte direkt auf den Inhalt.";
        $sys .= "\n- KEINE Floskeln wie 'Lass es mich wissen!', 'Ich stehe zur Verfuegung', 'Wie kann ich dir helfen?'. Einfach antworten.";
        if (!$isDepth) $sys .= "\n- Max 1 Emoji. Wie WhatsApp.";
        $sys .= "\n- Du DARFST passende Angebote aus der ANGEBOTSLISTE mit Preis und Link nennen, wenn der Member danach fragt.";
        $sys .= "\n- Erfinde NIE Produkte, Preise oder Links die NICHT in der Angebotsliste stehen.";
        $sys .= "\n- Wenn du einen Link nennst: IMMER vollstaendigen URL + direkt dahinter \" (Werbung)\".";

        if (!$isDepth && !$isEvent) {
            $sys .= "\n\nBEISPIELE:\n- \"Guter Punkt! Bei mir hats geholfen, erstmal klein anzufangen.\"";
            $sys .= "\n- \"Spannend \xF0\x9F\x91\x80 Welche Nische hast du dir ausgeguckt?\"";
            if ($authorName) {
                $fn = explode(' ', trim($authorName))[0];
                $sys .= "\n- \"@{$fn} das kenn ich, die ersten Monate waren bei mir auch wild.\"";
            }
        }

        $sys .= $this->buildReferralHint($webappId, $authorId);

        try { $sys .= OfferContextHelper::getOfferBlock($webappId); } catch (\Throwable $e) {}

        // v3.7: Echte Eventtermine in den Prompt — gegen Termin-Halluzination.
        if ($isEvent) {
            try { $sys .= (new CommunityEventContextService())->buildEventBlock($webappId); }
            catch (\Throwable $e) { error_log("[SpaceAutoReply] EventContext: " . $e->getMessage()); }
        }

        $sys .= GlulandoKnowledgeBase::getGlobalGuardBlock();

        try { $sys .= AiComplianceTextRules::block('coach', $personaName, true); } catch (\Throwable $e) {}

        // v3.8: Echte PDF-Resources/Kurse/Affiliates in den Prompt geben, damit
        // der KI-Coach echte Downloads korrekt nennt UND verlinkt (statt zu
        // halluzinieren). Gleiche Schicht wie Auto-Post + Experten-Replies.
        try { $sys .= AntiHallucinationGuard::block($webappId, true); } catch (\Throwable $e) { error_log("[SpaceAutoReply] AntiHalluc: " . $e->getMessage()); }

        if ($config->use_rag ?? false) {
            try {
                $rag = new RagService();
                $collection = $config->rag_collection ?? null;
                $chunks = $collection ? $rag->retrieve($webappId, $content, $collection) : $rag->retrieve($webappId, $content);
                if (!empty($chunks)) $sys .= "\n\n---\nWissen (nur wenn relevant):\n" . $rag->buildContextBlock($chunks);
            } catch (\Throwable $e) {}
        }

        if ($product) {
            try {
                $rec = new ProductRecommendationService();
                $sys .= "\n\n---\n" . $rec->getRecommendationPromptBlock($product);
            } catch (\Throwable $e) {}
        }

        $model = $this->ai->resolveModel($webappId, 'coaching');
        $temp  = $isDepth ? 0.7 : 0.9;
        $result = $this->ai->chat($sys, [['role' => 'user', 'content' => $content]], $model, $webappId, $temp, $maxTokens);
        $reply = trim($result['content'] ?? '');
        if (empty($reply) || str_contains($reply, '[NO_REPLY]')) return null;

        $reply = $this->stripMarkdown($reply);
        // v3.8: $webappId mitgeben -> autoLinkNamedResources() + Werbe-Label.
        $reply = AdvertLabelEnforcer::enforce($reply, 'de', $webappId);

        return ['reply' => $this->enforceCharLimit($reply, $maxChars), 'product' => $product];
    }

    private function stripMarkdown(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/s', '$1', $text);
        $text = preg_replace('/__(.+?)__/s', '$1', $text);
        $text = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/s', '$1', $text);
        $text = preg_replace('/^#+\s+/m', '', $text);
        $text = preg_replace('/^[\*\-]\s+/m', '- ', $text);
        return $text;
    }

    private function replyContainsProduct(string $reply, array $product): bool
    {
        $hay = mb_strtolower($reply);
        $name = mb_strtolower($product['name'] ?? '');
        if ($name && mb_strlen($name) >= 4 && mb_strpos($hay, $name) !== false) return true;
        $url = $product['url'] ?? '';
        if ($url) {
            $host = parse_url($url, PHP_URL_HOST) ?: '';
            if ($host && mb_strpos($hay, mb_strtolower($host)) !== false) return true;
        }
        return false;
    }

    private function enforceCharLimit(string $text, int $max = self::MAX_REPLY_CHARS): string
    {
        if (mb_strlen($text) <= $max) return $text;
        $cut = mb_substr($text, 0, $max);
        $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?'));
        return $lastDot > 50 ? mb_substr($cut, 0, $lastDot + 1) : $cut;
    }

    private function buildReferralHint(int $webappId, int $authorId): string
    {
        if (!$authorId) return '';
        $rs = $this->db->query("SELECT reward_credits, reward_xp FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$webappId]);
        if (empty($rs)) return '';
        $isAffiliate = $this->db->query("SELECT 1 FROM affiliates WHERE user_id = ? AND webapp_id = ? AND status = 'active'", [$authorId, $webappId]);
        $credits = (int)$rs[0]->reward_credits; $xp = (int)$rs[0]->reward_xp;
        if (!empty($isAffiliate)) return "\n\nEMPFEHLUNGSPROGRAMM: Member nimmt teil.";
        return "\n\nEMPFEHLUNGSPROGRAMM: Vorhanden ({$credits} Credits + {$xp} XP). Bei positiven Posts dezent erwaehnen.";
    }

    private function getAdminUser(int $webappId): ?object
    {
        $admin = $this->db->queryOne(
            "SELECT u.id, u.name, u.first_name, u.avatar_url
             FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
            [$webappId]
        );
        if ($admin) return $admin;

        return $this->db->queryOne(
            "SELECT u.id, u.name, u.first_name, u.avatar_url
             FROM users u JOIN tenants t ON t.owner_user_id = u.id
             JOIN webapps w ON w.tenant_id = t.id
             WHERE w.id = ? LIMIT 1",
            [$webappId]
        );
    }
}
