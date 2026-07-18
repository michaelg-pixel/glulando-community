<?php
/**
 * glulando.de — Community AI Controller v3.4
 * v3.4 (2026-07-18): aiCoachName() nutzt jetzt CommunityDisplayNameHelper ->
 *      frei gewaehlter KI-Coach-Name aus webapp_ai_settings.agent_name. Ist er
 *      leer, bleibt der bisherige Fallback "KI-Assistent von {Vorname}". Damit
 *      erscheinen manuell ausgeloeste KI-Kommentare unter dem eingestellten
 *      Namen statt unter dem Klarnamen des Coaches.
 * v3.3 (2026-06-14): FIX manuell ausgeloeste KI-Kommentare (replyToComment +
 *      generateComment) liefen unter dem Klarnamen des Coaches
 *      (display_name_override war NULL). Beide INSERTs setzen jetzt
 *      "KI-Assistent von {Vorname}" via aiCoachName(). is_ai_reply bleibt 1.
 *      Analog autoreply-queue v4.1.
 * v3.2 (2026-06-08): LITE-FIX improveText() — Credit-Check + deductWebapp
 *      entfernt. Im Lifetime/Flat-Modell gibt es keine Credits mehr; der alte
 *      402-Check ("Nicht genug Credits") blockierte den KI-Verbessern-Button im
 *      Member-Composer (Tenant-Community) und loeste vorne "KI-Fehler" aus.
 *      Verhalten jetzt wie autopost: kein Credit-Gate.
 * v3.1 (2026-05-30): + CommunityEventContextService in buildAiReply + buildAiComment.
 *      Bei Event-/Termin-Fragen werden ECHTE kommende Events aus dem Kalender in
 *      den Prompt gegeben → keine Termin-Halluzination mehr ("kein Event" /
 *      falsches Datum). Greift im KI-Coach-Standardpfad (autoreply-queue v4.0).
 * v3.0 (2026-05-30): FIX fehlender Parent-Kommentar-Kontext. buildAiReply nimmt
 *      jetzt optional $commentId entgegen. Ist gesetzt UND der Kommentar hat ein
 *      parent_id, wird der Parent-Kommentar als "VORHERIGER BEITRAG" in den
 *      System-Prompt gegeben, inkl. Anweisung sich GENAU darauf zu beziehen
 *      (z.B. "Schritt 3" = dritter Punkt aus diesem Beitrag, keine neue Liste).
 *      Verhindert, dass die KI bei Rueckfragen wie "erklaer step 3" eine
 *      voellig neue Liste erfindet. getParentContext() Helper. Abwaertskompatibel
 *      ($commentId default 0 -> Verhalten wie vorher).
 * v2.9 (2026-05-11): + Thread-Kontext im System-Prompt (verhindert doppelte
 *      KI-Antworten von verschiedenen Experten). + Hard-Cap: max 2 KI-Kommentare
 *      pro Post. + getThreadContext() Helper.
 * v2.8 (2026-05-10): MAX_REPLY_CHARS 280→800, max_tokens 220→500.
 * v2.7 (2026-05-09): + AiComplianceTextRules in buildAiReply + buildAiComment.
 * v2.6 (2026-05-08): + OfferContextHelper im Prompt.
 * v2.5: COMPLIANCE — is_ai_reply=1 beim INSERT.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\CreditService;
use Glulando\Services\SpaceCreditHelper;
use Glulando\Services\MemberContextService;
use Glulando\Services\SpaceAiConfigService;
use Glulando\Services\CourseRecommendationContext;
use Glulando\Services\OfferContextHelper;
use Glulando\Services\AiComplianceTextRules;
use Glulando\Services\CommunityEventContextService;
use Glulando\Services\CommunityDisplayNameHelper;

class CommunityAiController
{
    private Database $db;

    private const MAX_REPLY_CHARS = 800;
    private const MAX_AI_COMMENTS_PER_POST = 2; // Hard-Cap gegen KI-Spam
    private const THREAD_CONTEXT_LIMIT = 10;    // letzte N Kommentare als Kontext

    private const VALID_EXPERT_TONES = ['friendly','professional','direct'];

    private const REPLY_STYLES = [
        'zustimmung'        => 'Stimme kurz zu oder teile eine aehnliche Erfahrung. 1-2 Saetze.',
        'gegenfrage'        => 'Stelle eine kurze Gegenfrage die zum Nachdenken anregt.',
        'tipp'              => 'Gib einen konkreten Tipp. Klar und direkt.',
        'persoenlich'       => 'Teile eine kurze persoenliche Anekdote. 2-3 Saetze.',
        'emoji_react'       => 'Reagiere kurz und herzlich. Wie WhatsApp.',
        'inhaltlich'        => 'Geh auf einen Punkt ein und ergaenze etwas Neues. 2-3 Saetze.',
        'direkte_ansprache' => 'Sprich den Autor direkt mit @AUTHOR_NAME an. Immer mit @ anfangen.',
        'kurs_empfehlung'   => 'Wenn thematisch passend, empfiehl ein Angebot aus der Liste mit Preis und vollstaendigem Link. Z.B. "@AUTHOR_NAME schau dir XYZ an, das kostet Y\u{20ac}: [vollstaendiger Link]". Nur wenn wirklich relevant.',
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function getConfig(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$webapp->id]);
        Response::success(['config' => $cfg ? (array)$cfg : [
            'enabled'=>1,'auto_comment'=>1,'comment_style'=>'','comment_prompt'=>'',
            'max_comments_per_day'=>50,'recommend_products'=>1,'use_rag'=>1,
            'auto_reply_mode'=>'smart','auto_reply_cooldown_minutes'=>60,
            'expert_tone'=>'friendly',
        ]]);
    }

    public function saveConfig(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $input['enabled'] = 1;

        if (isset($input['expert_tone']) && !in_array($input['expert_tone'], self::VALID_EXPERT_TONES, true)) {
            unset($input['expert_tone']);
        }

        if (isset($input['sales_replies_enabled'])) $input['sales_replies_enabled'] = $input['sales_replies_enabled'] ? 1 : 0;
        if (isset($input['sales_user_rate_limit_7d'])) $input['sales_user_rate_limit_7d'] = max(0, min(50, (int)$input['sales_user_rate_limit_7d']));
        if (isset($input['sales_post_cooldown_minutes'])) $input['sales_post_cooldown_minutes'] = max(0, min(1440, (int)$input['sales_post_cooldown_minutes']));

        $fields = ['enabled','auto_comment','comment_style','comment_prompt','max_comments_per_day','recommend_products','use_rag','auto_reply_mode','auto_reply_cooldown_minutes','expert_tone','sales_replies_enabled','sales_user_rate_limit_7d','sales_post_cooldown_minutes'];
        $existing = $this->db->queryOne("SELECT id FROM community_ai_config WHERE webapp_id = ?", [$webapp->id]);
        if ($existing) {
            $sets = []; $vals = [];
            foreach ($fields as $f) { if (isset($input[$f])) { $sets[] = "$f = ?"; $vals[] = $input[$f]; } }
            if (!empty($sets)) { $vals[] = $webapp->id; $this->db->execute("UPDATE community_ai_config SET " . implode(', ', $sets) . " WHERE webapp_id = ?", $vals); }
        } else {
            $this->db->insert("INSERT INTO community_ai_config (webapp_id, enabled, auto_comment, comment_style, comment_prompt, max_comments_per_day, recommend_products, use_rag, auto_reply_mode, auto_reply_cooldown_minutes, expert_tone) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", [
                $webapp->id, 1, $input['auto_comment']??1, $input['comment_style']??'', $input['comment_prompt']??'',
                $input['max_comments_per_day']??50, $input['recommend_products']??1, $input['use_rag']??1,
                $input['auto_reply_mode']??'smart', $input['auto_reply_cooldown_minutes']??60,
                $input['expert_tone']??'friendly',
            ]);
        }
        Response::success(null, 'Gespeichert.');
    }

    public function getSpaceAiConfig(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $cfg = SpaceAiConfigService::getSpaceConfig((int)($params['id'] ?? 0));
        Response::success(['config' => $cfg ? (array)$cfg : null]);
    }

    public function saveSpaceAiConfig(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $spaceId = (int)($params['id'] ?? 0);
        $space = $this->db->queryOne("SELECT id FROM community_spaces WHERE id = ? AND webapp_id = ?", [$spaceId, $webapp->id]);
        if (!$space) Response::error('Space nicht gefunden.', 404);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        SpaceAiConfigService::saveSpaceConfig($spaceId, $webapp->id, $input);
        Response::success(null, 'Space-KI-Config gespeichert.');
    }

    public function improveText(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $text = trim($input['text'] ?? ''); $linkedType = $input['linked_type'] ?? null; $linkedName = $input['linked_name'] ?? null;
        if (empty($text) && empty($linkedName)) { Response::error('Text erforderlich.', 422); return; }
        // v3.2: Kein Credit-Gate mehr (Lifetime/Flat-Modell).
        $typeLabels = ['course'=>'Videokurs','webinar'=>'Webinar','vsl'=>'VSL','coaching'=>'Group Coaching'];
        if ($linkedName && !$text) { $prompt = "Schreibe einen engagierenden Community-Post fuer meinen " . ($typeLabels[$linkedType]??$linkedType) . " \"{$linkedName}\". Neugier wecken, CTA, Hashtags. NUR Post-Text."; }
        elseif ($linkedName && $text) { $prompt = "Verbessere diesen Post fuer " . ($typeLabels[$linkedType]??$linkedType) . " \"{$linkedName}\". Klarer, engagierender, CTA+Hashtags. NUR Text:\n\n{$text}"; }
        else { $prompt = "Verbessere diesen Community-Post. Klarer, engagierender, Hashtags. NUR Text:\n\n{$text}"; }
        try {
            $ai = new AiService(); $model = $ai->resolveModel($webapp->id, 'coaching');
            $result = $ai->chat('Du bist ein Community-Experte. Authentische Posts. Duzen.', [['role'=>'user','content'=>$prompt]], $model, $webapp->id, 0.8);
            $improved = trim($result['content'] ?? '');
        } catch (\Throwable $e) { error_log("[CommunityAi] improveText: " . $e->getMessage()); Response::error('KI nicht verfuegbar.', 503); return; }
        if (empty($improved)) { Response::error('KI konnte nichts generieren.', 500); return; }
        Response::success(['improved_text'=>$improved], 'Text verbessert.');
    }

    public function replyToComment(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $commentId = (int)($params['commentId'] ?? 0);
        $comment = $this->db->queryOne(
            "SELECT c.*, u.name as author_name, u.first_name as author_first_name,
                    p.id as post_id, p.content as post_content
             FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id
             WHERE c.id = ? AND p.webapp_id = ?", [$commentId, $webapp->id]
        );
        if (!$comment) { Response::error('Kommentar nicht gefunden.', 404); return; }
        $displayName = $comment->author_first_name ?: $comment->author_name;
        // v3.0: commentId mitgeben -> Parent-Kontext wird beruecksichtigt
        $reply = self::buildAiReply($webapp->id, (int)$comment->post_id, $comment->post_content, $comment->content, $displayName, (int)$comment->user_id, $commentId);
        if (!$reply) { Response::error('KI nicht verfuegbar.', 503); return; }
        $adminId = self::getAdminId($webapp->id) ?? $user->sub;
        $aiCoachName = self::aiCoachName($webapp->id);
        $newId = $this->db->insert(
            "INSERT INTO comments (post_id, user_id, parent_id, content, display_name_override, is_ai_reply, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())",
            [$comment->post_id, $adminId, $commentId, $reply, $aiCoachName]
        );
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$comment->post_id]);
        Response::success(['reply'=>$reply,'comment_id'=>$newId,'parent_id'=>$commentId,'post_id'=>$comment->post_id]);
    }

    public function generateComment(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $postId = (int)($params['postId'] ?? 0);
        $post = $this->db->queryOne("SELECT p.*, u.name as author_name FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND p.webapp_id = ?", [$postId, $webapp->id]);
        if (!$post) Response::error('Post nicht gefunden.', 404);

        // v2.9: Hard-Cap pruefen — max N KI-Kommentare pro Post
        if (self::aiCommentCount($postId) >= self::MAX_AI_COMMENTS_PER_POST) {
            Response::error('Bereits genug KI-Antworten auf diesem Post (Anti-Spam-Limit).', 429);
            return;
        }

        $comment = $this->buildAiComment($post, $webapp->id, $postId);
        if (!$comment) Response::error('KI konnte nicht generieren.', 500);
        $commenterId = self::getAdminId($webapp->id) ?? $user->sub;
        $aiCoachName = self::aiCoachName($webapp->id);
        $this->db->insert(
            "INSERT INTO comments (post_id, user_id, content, display_name_override, is_ai_reply, created_at) VALUES (?, ?, ?, ?, 1, NOW())",
            [$postId, $commenterId, $comment, $aiCoachName]
        );
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, ai_commented = 1 WHERE id = ?", [$postId]);
        Response::success(['comment'=>$comment,'post_id'=>$postId]);
    }

    public function suggestComment(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $postId = (int)($params['postId'] ?? 0);
        $post = $this->db->queryOne("SELECT p.*, u.name as author_name FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND p.webapp_id = ?", [$postId, $webapp->id]);
        if (!$post) Response::error('Post nicht gefunden.', 404);
        Response::success(['suggestion' => $this->buildAiComment($post, $webapp->id, $postId)]);
    }

    /**
     * v2.9: Laedt bestehende Kommentare als Thread-Kontext.
     * Verhindert, dass mehrere KI-Experten identische Antworten geben.
     */
    private static function getThreadContext(int $postId, ?int $excludeCommentId = null): string
    {
        $db = Database::getInstance();
        $sql = "SELECT c.content, c.is_ai_reply, u.first_name, u.name
                FROM comments c JOIN users u ON u.id = c.user_id
                WHERE c.post_id = ? AND c.parent_id IS NULL";
        $params = [$postId];
        if ($excludeCommentId) { $sql .= " AND c.id <> ?"; $params[] = $excludeCommentId; }
        $sql .= " ORDER BY c.created_at ASC LIMIT " . self::THREAD_CONTEXT_LIMIT;
        $rows = $db->query($sql, $params);
        if (empty($rows)) return '';

        $lines = [];
        foreach ($rows as $r) {
            $who = $r->first_name ?: $r->name ?: 'Member';
            $marker = $r->is_ai_reply ? '[KI]' : '[Member]';
            $preview = mb_substr(trim(preg_replace('/\s+/', ' ', (string)$r->content)), 0, 220);
            $lines[] = "- {$marker} {$who}: {$preview}";
        }
        return "\n\nBEREITS IM THREAD GESCHRIEBEN — WIEDERHOLE DIESE INHALTE NICHT:\n"
             . implode("\n", $lines)
             . "\n\nDeine Antwort MUSS einen ANDEREN Aspekt/Winkel bringen als oben. "
             . "Keine Listen wiederholen, die schon genannt wurden. Wenn du nichts wirklich Neues beitragen kannst, "
             . "antworte kurz und persoenlich (1-2 Saetze, eigene Erfahrung oder Gegenfrage) — niemals eine generische Liste.";
    }

    /**
     * v3.0: Laedt den Parent-Kommentar (auf den der User antwortet) als Kontext.
     * Liefert leeren String wenn $commentId 0 ist oder der Kommentar kein
     * parent_id hat. Verhindert, dass die KI bei Rueckfragen wie "erklaer step 3"
     * eine neue Liste erfindet statt sich auf den vorigen Beitrag zu beziehen.
     */
    private static function getParentContext(int $commentId): string
    {
        if ($commentId <= 0) return '';
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT parent_id FROM comments WHERE id = ?", [$commentId]);
        if (!$row || empty($row->parent_id)) return '';
        $parent = $db->queryOne(
            "SELECT content FROM comments WHERE id = ?",
            [(int)$row->parent_id]
        );
        if (!$parent || trim((string)$parent->content) === '') return '';
        $ctx = mb_substr(trim((string)$parent->content), 0, 1500);
        return "\n\nVORHERIGER BEITRAG (auf den sich der Member mit seinem Kommentar bezieht):\n\"{$ctx}\"\n\n"
             . "WICHTIG: Beziehe dich GENAU auf diesen vorherigen Beitrag. Wenn nach \"Schritt 3\", \"Step 3\", "
             . "\"Punkt 2\" o.ae. gefragt wird, erklaere genau diesen Punkt AUS DIESEM Beitrag. "
             . "Erfinde KEINE neue Liste und keine neuen Schritte.";
    }

    /**
     * v3.1: Event-Block — echte Kalenderdaten bei Event-/Termin-Fragen.
     * Liefert '' wenn die Frage nichts mit Events zu tun hat.
     */
    private static function getEventContext(int $webappId, string $question): string
    {
        try {
            if (!CommunityEventContextService::isEventQuestion($question)) return '';
            return (new CommunityEventContextService())->buildEventBlock($webappId);
        } catch (\Throwable $e) {
            error_log("[CommunityAi] EventContext: " . $e->getMessage());
            return '';
        }
    }

    /** v2.9: Zaehlt bestehende KI-Kommentare auf einem Post (Top-Level). */
    private static function aiCommentCount(int $postId): int
    {
        $r = Database::getInstance()->queryOne(
            "SELECT COUNT(*) as cnt FROM comments WHERE post_id = ? AND parent_id IS NULL AND is_ai_reply = 1",
            [$postId]
        );
        return $r ? (int)$r->cnt : 0;
    }

    public static function buildAiReply(int $webappId, int $postId, string $postContent, string $commentContent, string $authorName, int $commentUserId = 0, int $commentId = 0): ?string
    {
        $db = Database::getInstance();
        $cfg = SpaceAiConfigService::getConfig($webappId, $postId);

        $coachName = $cfg->ai_persona_name ?: null;
        if (!$coachName) {
            $admin = $db->queryOne("SELECT u.name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$webappId]);
            $coachName = $admin->first_name ?: $admin->name ?: 'Coach';
        }

        $firstName = $authorName ? explode(' ', trim($authorName))[0] : '';
        $chosenStyle = self::pickStyle($firstName);

        $sys = "Du bist {$coachName}, Coach dieser Community. Du antwortest auf einen Kommentar eines Members.";
        if (!empty($cfg->comment_style)) $sys .= "\nTonalitaet: {$cfg->comment_style}";
        if (!empty($cfg->comment_prompt)) $sys .= "\nAdmin-Vorgabe: {$cfg->comment_prompt}";

        if ($commentUserId > 0) {
            try { $mcs = new MemberContextService(); $mb = $mcs->getContextBlock($commentUserId, $webappId); if ($mb) $sys .= "\n\n" . $mb; } catch (\Throwable $e) {}
        }
        if ($cfg->use_rag) {
            try { $rag = new RagService(); $col = $cfg->rag_collection ?: null;
                $chunks = $col ? $rag->retrieve($webappId, $commentContent, $col) : $rag->retrieve($webappId, $commentContent);
                if (!empty($chunks)) $sys .= "\n\nWissen (nur wenn relevant):\n" . $rag->buildContextBlock($chunks);
            } catch (\Throwable $e) {}
        }

        try { $sys .= OfferContextHelper::getOfferBlock($webappId); } catch (\Throwable $e) {}

        // v3.1: Echte Eventtermine bei Event-/Termin-Fragen (gegen Halluzination)
        $sys .= self::getEventContext($webappId, $commentContent);

        if ($cfg->recommend_products ?? true) {
            try { $sys .= CourseRecommendationContext::getFullProductContext($webappId); } catch (\Throwable $e) {}
        }

        // v3.0: Parent-Kommentar-Kontext (gegen erfundene Listen bei Rueckfragen)
        $sys .= self::getParentContext($commentId);

        // v2.9: Thread-Kontext einfuegen (gegen Duplikate)
        $sys .= self::getThreadContext($postId);

        $sys .= "\n\nDEINE AUFGABE: {$chosenStyle}";
        $sys .= "\n\nSTRIKTE REGELN:";
        $sys .= "\n- Max " . self::MAX_REPLY_CHARS . " Zeichen. Versuche kuerzere Antworten, aber NIEMALS mitten in einer URL oder einem Satz abbrechen.";
        $sys .= "\n- Keine Bullet-Points oder Nummerierungen ausser bei Produkt-Empfehlungen.";
        $sys .= "\n- Max 2 Emojis.";
        $sys .= "\n- Du DARFST und SOLLST Angebote aus der ANGEBOTSLISTE mit vollstaendigem Preis und vollstaendigem Link nennen.";
        $sys .= "\n- Erfinde NIE Produkte, Preise oder Links die NICHT in der Liste stehen.";
        if ($firstName) {
            $sys .= "\n\nBEISPIELE:";
            $sys .= "\n- \"@{$firstName} das kenn ich, bei mir war das genauso!\"";
            $sys .= "\n- \"Ich empfehle FunnelCockpit, das ist genau das richtige fuer dich: https://www.digistore24.com/redir/12345/abc\"";
        }

        try { $sys .= AiComplianceTextRules::block('coach', $coachName, true); } catch (\Throwable $e) {}

        try {
            $ai = new AiService(); $model = $ai->resolveModel($webappId, 'coaching');
            $result = $ai->chat($sys, [['role'=>'user','content'=>"Post:\n{$postContent}\n\nKommentar von {$authorName}:\n{$commentContent}"]], $model, $webappId, 0.9, 500);
            $reply = trim($result['content'] ?? '');
            if (empty($reply)) return null;
            return self::enforceCharLimit($reply);
        } catch (\Throwable $e) { error_log("AutoReply AI: " . $e->getMessage()); return null; }
    }

    public static function getAdminId(int $webappId): ?int
    {
        $admin = Database::getInstance()->queryOne("SELECT id FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'admin' LIMIT 1", [$webappId]);
        if ($admin) return (int)$admin->id;
        $owner = Database::getInstance()->queryOne(
            "SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?",
            [$webappId]
        );
        return $owner ? (int)$owner->owner_user_id : null;
    }

    /**
     * v3.4: Sichtbarer Name des KI-Coachs. Delegiert an
     * CommunityDisplayNameHelper -> nutzt webapp_ai_settings.agent_name, sonst
     * Fallback "KI-Assistent von {Vorname}". Verhindert, dass manuell
     * ausgeloeste KI-Kommentare unter dem Klarnamen des Coaches erscheinen.
     */
    private static function aiCoachName(int $webappId): string
    {
        try {
            return CommunityDisplayNameHelper::aiCoachName($webappId, self::getAdminId($webappId));
        } catch (\Throwable $e) {
            error_log("[CommunityAi] aiCoachName: " . $e->getMessage());
            $adminId = self::getAdminId($webappId);
            if (!$adminId) return 'KI-Assistent';
            $a = Database::getInstance()->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$adminId]);
            $first = trim((string)($a->first_name ?? '')) ?: (trim((string)($a->name ?? '')) ? explode(' ', trim((string)$a->name))[0] : '');
            return 'KI-Assistent von ' . ($first ?: 'Coach');
        }
    }

    private function buildAiComment(object $post, int $webappId, int $postId): ?string
    {
        $cfg = SpaceAiConfigService::getConfig($webappId, $postId);
        $coachName = $cfg->ai_persona_name ?: null;
        if (!$coachName) {
            $admin = $this->db->queryOne("SELECT u.name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$webappId]);
            $coachName = $admin->first_name ?: $admin->name ?: 'Coach';
        }

        $postAuthorFirst = $post->author_name ? explode(' ', trim($post->author_name))[0] : '';
        $chosenStyle = self::pickStyle($postAuthorFirst);

        $sys = "Du bist {$coachName}, Coach dieser Community. Du kommentierst einen Post.";
        if (!empty($cfg->comment_style)) $sys .= "\nTonalitaet: {$cfg->comment_style}";
        if (!empty($cfg->comment_prompt)) $sys .= "\nAdmin-Vorgabe: {$cfg->comment_prompt}";

        try { $mcs = new MemberContextService(); $mb = $mcs->getContextBlock((int)$post->user_id, $webappId); if ($mb) $sys .= "\n\n" . $mb; } catch (\Throwable $e) {}
        if ($cfg->use_rag) {
            try { $rag = new RagService(); $col = $cfg->rag_collection ?: null;
                $chunks = $col ? $rag->retrieve($webappId, $post->content, $col) : $rag->retrieve($webappId, $post->content);
                if (!empty($chunks)) $sys .= "\n\nWissen (nur wenn relevant):\n" . $rag->buildContextBlock($chunks);
            } catch (\Throwable $e) {}
        }

        try { $sys .= OfferContextHelper::getOfferBlock($webappId); } catch (\Throwable $e) {}

        // v3.1: Echte Eventtermine bei Event-/Termin-Posts (gegen Halluzination)
        $sys .= self::getEventContext($webappId, (string)$post->content);

        if ($cfg->recommend_products ?? true) {
            try { $sys .= CourseRecommendationContext::getFullProductContext($webappId); } catch (\Throwable $e) {}
        }

        // v2.9: Thread-Kontext einfuegen (gegen Duplikate)
        $sys .= self::getThreadContext($postId);

        $sys .= "\n\nDEINE AUFGABE: {$chosenStyle}";
        $sys .= "\n\nSTRIKTE REGELN:";
        $sys .= "\n- Max " . self::MAX_REPLY_CHARS . " Zeichen. Niemals mitten in einer URL oder einem Satz abbrechen.";
        $sys .= "\n- Max 2 Emojis.";
        $sys .= "\n- Du DARFST aus der ANGEBOTSLISTE mit vollstaendigem Preis und Link empfehlen wenn passend.";
        $sys .= "\n- Erfinde NIE Produkte oder Preise die NICHT in der Liste stehen.";
        if ($postAuthorFirst) {
            $sys .= "\n\nBEISPIELE:";
            $sys .= "\n- \"@{$postAuthorFirst} mega Beitrag, das sehe ich genauso!\"";
            $sys .= "\n- \"Schau dir FunnelCockpit an (197\u{20ac}): https://www.digistore24.com/redir/12345/abc\"";
        }

        try { $sys .= AiComplianceTextRules::block('coach', $coachName, true); } catch (\Throwable $e) {}

        try {
            $ai = new AiService(); $model = $ai->resolveModel($webappId, 'coaching');
            $result = $ai->chat($sys, [['role'=>'user','content'=>"Post von {$post->author_name}:\n\n{$post->content}"]], $model, $webappId, 0.9, 500);
            $reply = trim($result['content'] ?? '');
            if (empty($reply)) return null;
            return self::enforceCharLimit($reply);
        } catch (\Throwable $e) { error_log("CommunityAI: " . $e->getMessage()); return null; }
    }

    private static function pickStyle(string $firstName): string
    {
        $styleKeys = array_keys(self::REPLY_STYLES);
        $key = $styleKeys[array_rand($styleKeys)];
        $style = self::REPLY_STYLES[$key];
        if (($key === 'direkte_ansprache' || $key === 'kurs_empfehlung') && empty($firstName)) {
            $style = self::REPLY_STYLES['inhaltlich'];
        } elseif ($firstName) {
            $style = str_replace('AUTHOR_NAME', $firstName, $style);
        }
        return $style;
    }

    private static function enforceCharLimit(string $text): string
    {
        if (mb_strlen($text) <= self::MAX_REPLY_CHARS) return $text;
        $cut = mb_substr($text, 0, self::MAX_REPLY_CHARS);
        if (preg_match('/https?:\/\/\S+$/', $cut)) {
            $cut = preg_replace('/\s*https?:\/\/\S+$/', '', $cut);
        }
        $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?'));
        return $lastDot > 50 ? mb_substr($cut, 0, $lastDot + 1) : $cut;
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(object $user): object { $w = Database::getInstance()->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine WebApp.', 404); exit; } return $w; }
}
