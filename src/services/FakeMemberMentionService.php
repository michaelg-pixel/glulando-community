<?php
/**
 * glulando.de — FakeMemberMentionService v2.4
 * v2.4 (2026-06-07): KI-Experten kennen + verlinken jetzt echte PDF-Resources
 *      auch bei @-Mentions.
 *      1) Toten RagService-Block ersetzt durch AntiHallucinationGuard::block()
 *         — RagService existiert im Lite-Plan nicht mehr (kein RAG/Qdrant), der
 *         alte try/catch fing den Fehler nur ab und lieferte nie Kontext.
 *         AntiHallucinationGuard gibt die echten /resources/{id}-PDFs (aus
 *         /admin/courses -> pdf_resources, is_public=1) + Kurse + Affiliates in
 *         den Prompt.
 *      2) AdvertLabelEnforcer::enforce() mit $wid aufgerufen -> v1.3/v1.4
 *         autoLinkNamedResources() greift: genannter Resource-Titel ohne Link
 *         wird automatisch verlinkt (kein toter PDF-Verweis + Werbe-Label).
 * v2.3 (2026-05-11): FIX is_ai_reply=1 wird beim INSERT gesetzt → KI-Badge im
 *      Frontend + EU AI Act Art. 50. Vorher fehlte das Flag, der DB-Trigger
 *      (cli/install-ai-flag-triggers.php) faengt es bereits ab, aber Code
 *      soll explizit sauber sein.
 * v2.2 (2026-05-09): + AdvertLabelEnforcer auf finalem Reply (UWG §5a Abs. 4).
 *      Garantiert Werbe-Kennzeichnung bei externen Links auch bei @-Mentions.
 * v2.1: + OfferContextHelper im Prompt
 * v2.0: Thread-Kontext + Deep-Dive-Erkennung. Char-Limit 150 -> 1500.
 * v1.2: CommentNotificationService
 * v1.1: Duplicate guard + better @name matching
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberMentionService
{
    private Database $db;

    /** Deep-Dive-Muster - loesen ausfuehrliche Antwort aus */
    private const DEEP_DIVE_PATTERNS = '/(genauer|erklae?r|erkl\u{00e4}r|detail|step \d|schritt \d|wie genau|kannst du|noch mehr|vertief|beispiel|konkret|preis|kostet|was kostet)/i';

    public function __construct() { $this->db = Database::getInstance(); }

    public function handleMentions(int $wid): int
    {
        $members = $this->db->query("SELECT id, display_name, avatar_url, bio, interests, persona_type, writing_style, specialty, expertise_prompt, max_response_chars, country FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$wid]);
        if (empty($members)) return 0;

        $byFull = []; $byFirst = []; $byJoined = [];
        foreach ($members as $m) {
            $full = mb_strtolower($m->display_name);
            $first = mb_strtolower(explode(' ', $m->display_name)[0]);
            $joined = str_replace(' ', '', $full);
            $byFull[$full] = $m;
            $byJoined[$joined] = $m;
            if (!isset($byFirst[$first])) $byFirst[$first] = $m;
        }

        $comments = $this->db->query(
            "SELECT c.id, c.post_id, c.content, c.user_id, u.name as author_name
             FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id
             WHERE p.webapp_id = ? AND c.fake_member_id IS NULL AND c.is_ai_reply = 0
               AND c.content LIKE '%@%' AND c.created_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
             ORDER BY c.created_at ASC LIMIT 10", [$wid]
        );
        if (empty($comments)) return 0;

        $replied = 0;
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;

        foreach ($comments as $c) {
            preg_match_all('/@(\w+(?:\s*\w+)?)/ui', $c->content, $matches);
            if (empty($matches[1])) continue;

            foreach ($matches[1] as $mentioned) {
                $key = mb_strtolower(trim($mentioned));
                $keyJoined = str_replace(' ', '', $key);
                $m = $byFull[$key] ?? $byJoined[$keyJoined] ?? $byFirst[$key] ?? null;
                if (!$m) continue;

                $dupOnThisComment = $this->db->queryOne(
                    "SELECT id FROM comments WHERE parent_id = ? AND fake_member_id = ? LIMIT 1",
                    [$c->id, $m->id]
                );
                if ($dupOnThisComment) continue;

                $previousOwnComment = $this->db->queryOne(
                    "SELECT content FROM comments WHERE post_id = ? AND fake_member_id = ?
                     ORDER BY created_at DESC LIMIT 1", [$c->post_id, $m->id]
                );

                $reply = $this->generateMentionReply($wid, $m, $c, $previousOwnComment);
                if (!$reply) continue;

                // v2.2/v2.4: Werbe-Kennzeichnung garantieren + echte Resource-Titel
                // nachverlinken ($wid aktiviert autoLinkNamedResources, v1.3/v1.4).
                $reply = AdvertLabelEnforcer::enforce($reply, 'de', $wid);

                // v2.3: is_ai_reply=1 → KI-Badge im Frontend + EU AI Act Art. 50.
                $commentId = $this->db->insert(
                    "INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, is_ai_reply, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())",
                    [$c->post_id, $adminId, $c->id, $reply, $m->id, $m->display_name, $m->avatar_url]
                );
                $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$c->post_id]);
                $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);

                $this->db->execute(
                    "UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW()
                     WHERE comment_id = ? AND status = 'pending'", [$c->id]
                );

                try { (new CommentNotificationService())->notify($c->post_id, $commentId, $m->display_name, $adminId, $m->id); } catch (\Throwable $e) {}

                $replied++;
                break;
            }
        }
        return $replied;
    }

    /** v2.4: Thread-Kontext + Deep-Dive-aware + AntiHallucinationGuard + OfferContext */
    private function generateMentionReply(int $wid, object $m, object $comment, ?object $previousOwnComment): ?string
    {
        $isDeep = (bool)preg_match(self::DEEP_DIVE_PATTERNS, $comment->content);
        $c = $m->country ?? 'DE'; $isDE = in_array($c, ['DE','AT','CH']);
        $maxChars = $isDeep ? max(1500, (int)($m->max_response_chars ?: 1500)) : 400;

        $persona = match ($m->persona_type) {
            'motivator'  => 'motivierend',
            'questioner' => 'neugierig',
            'expert'     => 'kompetent, gibst Tipps',
            'newbie'     => 'begeistert',
            'storyteller'=> 'erzaehlst aus Erfahrung',
            'challenger' => 'neue Perspektive',
            default      => 'freundlich'
        };

        $base = !empty($m->expertise_prompt)
            ? $m->expertise_prompt
            : "Du bist {$m->display_name}, Experte fuer " . ($m->specialty ?? 'Online-Business') . ".";

        $sys = "{$base}\nPERSONA: {$persona}";
        if (!empty($m->bio)) $sys .= "\nBIO: {$m->bio}";
        if (!empty($m->writing_style)) $sys .= "\nSTIL: {$m->writing_style}";

        if ($previousOwnComment && !empty($previousOwnComment->content)) {
            $prev = mb_substr($previousOwnComment->content, 0, 1200);
            $sys .= "\n\nDU HAST FRUEHER IN DIESEM THREAD GESCHRIEBEN:\n\"{$prev}\"\n\n"
                 . "Bezieh dich darauf. Die Person stellt jetzt eine FOLGEFRAGE dazu.";
        } else {
            $sys .= "\n\nJemand hat dich mit @{$m->display_name} erwaehnt. Beantworte die Frage als Experte.";
        }

        if ($isDeep) {
            $sys .= "\n\nMODUS: DEEP-DIVE. Die Person will es GENAUER wissen."
                  . "\nGib eine AUSFUEHRLICHE Antwort mit konkreten Details, Zahlen, Tools, Beispielen."
                  . "\nStruktur: Kurzer Einstieg, dann 3-5 Punkte oder Sub-Schritte, dann Abschluss."
                  . "\nMAX {$maxChars} Zeichen.";
        } else {
            $sys .= "\n\nMODUS: KURZE PEER-ANTWORT. 1-3 Saetze, authentisch, wie ein echter Mensch."
                  . "\nMAX {$maxChars} Zeichen.";
        }

        $sys .= "\n\nFORMATIERUNG (Frontend rendert KEIN Markdown):"
              . "\n- KEIN **bold**, KEIN ## Header, KEIN * Listen-Bullet."
              . "\n- Schritte als '1. Titel: Text'"
              . "\n- Du-Form, keine Signatur, kein Name am Ende."
              . "\n\nBEI PREISFRAGEN/EMPFEHLUNGEN:"
              . "\n- Nutze die ANGEBOTSLISTE unten und nenne EXAKT den Preis + Link."
              . "\n- Erfinde NIE Produkte oder Preise die NICHT in der Liste stehen."
              . "\n- Bei jedem externen Link: direkt dahinter \" (Werbung)\" anfuegen.";

        try { $sys .= OfferContextHelper::getOfferBlock($wid); } catch (\Throwable $e) {}

        // v2.4: Echte PDF-Resources/Kurse/Affiliates in den Prompt geben (ersetzt
        // den toten RagService-Block). So nennt + verlinkt der Experte echte
        // Downloads korrekt statt zu halluzinieren. Gleiche Schicht wie Auto-Post.
        try { $sys .= AntiHallucinationGuard::block($wid, $isDE); } catch (\Throwable $e) { error_log("[Mention] AntiHalluc: " . $e->getMessage()); }

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $tokens = $isDeep ? 1000 : 200;
            $r = $ai->chat(
                $sys,
                [['role'=>'user', 'content'=>"{$comment->author_name}: \"{$comment->content}\"\n\nDeine Antwort:"]],
                $model, $wid, 0.85, $tokens
            );
            $reply = trim($r['content'] ?? '');
            if (empty($reply)) return null;
            $reply = self::stripMarkdown($reply);
            return self::enforceCharLimit($reply, $maxChars);
        } catch (\Throwable $e) {
            error_log("[Mention] " . $e->getMessage());
            return null;
        }
    }

    private static function stripMarkdown(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/s', '$1', $text);
        $text = preg_replace('/__(.+?)__/s', '$1', $text);
        $text = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/s', '$1', $text);
        $text = preg_replace('/^#+\s+/m', '', $text);
        $text = preg_replace('/^[\*\-]\s+/m', '- ', $text);
        $text = preg_replace('/\[([^\]]+)\]\(([^)]+)\)/', '$1: $2', $text);
        return $text;
    }

    private static function enforceCharLimit(string $text, int $max): string
    {
        $text = trim($text, "\"'\xE2\x80\x9C\xE2\x80\x9D");
        if (mb_strlen($text) <= $max) return $text;
        $cut = mb_substr($text, 0, $max);
        $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?'));
        return $lastDot > 40 ? mb_substr($cut, 0, $lastDot + 1) : $cut;
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]
        );
        return $a ? (int)$a->id : null;
    }
}
