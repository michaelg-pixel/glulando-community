<?php
/**
 * glulando.de — FakeMemberExpertReplyService v1.3
 * v1.3: @name mentions, 200 char enforceLimit, WhatsApp-kurze Antworten
 * v1.2: CommentNotificationService — push + in-app for post/comment authors
 * v1.1: STRICT duplicate guard
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberExpertReplyService
{
    private Database $db;
    private const MAX_CHARS = 200;

    private const REPLY_STYLES = [
        'tipp'       => 'Nenne genau EIN Tool oder EINEN Tipp. Ein Satz reicht.',
        'erfahrung'  => 'Teile kurz deine Erfahrung. 1 Satz. Wie WhatsApp.',
        'zustimmung' => 'Stimme kurz zu und ergaenze einen Gedanken. Max 1 Satz.',
        'mention'    => 'Sprich den Fragenden mit @AUTHOR_FIRST an. Z.B. "@lisa probier mal X, das hat bei mir super funktioniert"',
        'emoji'      => 'Reagiere kurz mit maximal 10-15 Woertern. 1 Emoji erlaubt.',
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function handleExpertReplies(int $wid): int
    {
        $members = $this->db->query("SELECT id, display_name, avatar_url, bio, interests, persona_type, writing_style, last_activity_at FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND persona_type IN ('expert','motivator','storyteller')", [$wid]);
        if (empty($members)) return 0;
        $questions = $this->db->query("SELECT c.id, c.post_id, c.content, c.fake_member_id as asker_fm_id, COALESCE(c.display_name_override, u.name) as asker_name FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id WHERE p.webapp_id = ? AND c.created_at >= DATE_SUB(NOW(), INTERVAL 6 HOUR) AND c.created_at <= DATE_SUB(NOW(), INTERVAL 5 MINUTE) AND (c.content LIKE '%?%' OR c.content REGEXP '(tool|strategie|tipp|empfehl|wie |welche |was nutzt)') ORDER BY c.created_at DESC LIMIT 8", [$wid]);
        if (empty($questions)) return 0;
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;
        $replied = 0;

        foreach ($questions as $q) {
            $hasReply = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND parent_id = ? AND fake_member_id IS NOT NULL", [$q->post_id, $q->id]);
            if ($hasReply) continue;
            $post = $this->db->queryOne("SELECT comments_count FROM posts WHERE id = ?", [$q->post_id]);
            $maxC = ($q->post_id % 5) + 2;
            if (($post->comments_count ?? 0) >= $maxC + 1) continue;
            $expert = $this->findMatchingExpert($q->content, $q->post_id, $members, (int)($q->asker_fm_id ?? 0));
            if (!$expert) continue;
            if ($expert->last_activity_at && (time() - strtotime($expert->last_activity_at)) < 600) continue;
            $reply = $this->generateExpertReply($wid, $expert, $q);
            if (!$reply) continue;
            $dup = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1", [$q->post_id, $expert->id]);
            if ($dup) continue;

            $commentId = $this->db->insert("INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())", [$q->post_id, $adminId, $q->id, $reply, $expert->id, $expert->display_name, $expert->avatar_url]);
            $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$q->post_id]);
            $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$expert->id]);
            $this->db->insert("INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at) VALUES (?, ?, 'comment', ?, ?, NOW())", [$wid, $expert->id, $q->post_id, mb_substr($reply, 0, 200)]);

            try { (new CommentNotificationService())->notify($q->post_id, $commentId, $expert->display_name, $adminId, $expert->id); } catch (\Throwable $e) {}

            $replied++;
            if ($replied >= 2) break;
        }
        return $replied;
    }

    private function findMatchingExpert(string $question, int $postId, array $members, int $excludeFmId): ?object
    {
        $qLower = mb_strtolower($question);
        $qWords = preg_split('/[\s,;.!?]+/', $qLower);
        $scored = [];
        foreach ($members as $m) {
            if ((int)$m->id === $excludeFmId) continue;
            $already = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1", [$postId, $m->id]);
            if ($already) continue;
            $pool = mb_strtolower($m->bio . ' ' . $m->interests);
            $score = 0;
            foreach ($qWords as $w) {
                if (mb_strlen($w) < 3) continue;
                if (str_contains($pool, $w)) $score += 2;
            }
            if ($m->persona_type === 'expert') $score += 3;
            if ($score >= 4) $scored[] = ['member' => $m, 'score' => $score];
        }
        if (empty($scored)) return null;
        usort($scored, fn($a, $b) => $b['score'] - $a['score']);
        $top = array_slice($scored, 0, min(3, count($scored)));
        return $top[array_rand($top)]['member'];
    }

    private function generateExpertReply(int $wid, object $expert, object $question): ?string
    {
        $askerFirst = explode(' ', trim($question->asker_name))[0] ?? '';

        // v1.3: Stil zufaellig waehlen + @name einsetzen
        $styleKeys = array_keys(self::REPLY_STYLES);
        $styleKey = $styleKeys[array_rand($styleKeys)];
        $style = self::REPLY_STYLES[$styleKey];
        if ($styleKey === 'mention' && empty($askerFirst)) {
            $style = self::REPLY_STYLES['tipp'];
        } elseif ($askerFirst) {
            $style = str_replace('AUTHOR_FIRST', $askerFirst, $style);
        }

        $persona = match ($expert->persona_type) {
            'expert'      => 'Experte, gibst kurze konkrete Tipps.',
            'motivator'   => 'Motivator, ermutigst kurz.',
            'storyteller' => 'Erzaehlst mini-Anekdoten.',
            default       => 'Hilfreiches Mitglied.'
        };

        $sys = "Du bist {$expert->display_name}, Community-Mitglied (kein Bot). {$persona}";
        if (!empty($expert->writing_style)) $sys .= "\nStil: {$expert->writing_style}";

        $sys .= "\n\nAUFGABE: {$style}";
        $sys .= "\n\nSTRIKTE REGELN:";
        $sys .= "\n- MAX " . self::MAX_CHARS . " Zeichen. Das ist HART.";
        $sys .= "\n- Max 1-2 Saetze. KEINE Aufzaehlungen.";
        $sys .= "\n- Nenne hoechstens EIN Tool/Ressource.";
        $sys .= "\n- Max 1 Emoji. Wie WhatsApp-Nachricht.";
        $sys .= "\n- Du-Form. NUR Antwort-Text, kein Drumherum.";

        if ($askerFirst) {
            $sys .= "\n\nBEISPIELE guter Antworten:";
            $sys .= "\n- \"@{$askerFirst} probier mal Canva dafuer, hat bei mir super funktioniert \xF0\x9F\x91\x8D\"";
            $sys .= "\n- \"Ich nutz dafuer TubeBuddy, macht echt den Unterschied!\"";
            $sys .= "\n- \"@{$askerFirst} 100%, genau so hab ich auch angefangen\"";
            $sys .= "\n- \"Oh ja, kenn ich! Buffer hat mir da mega geholfen.\"";
        }

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $r = $ai->chat($sys, [
                ['role' => 'user', 'content' => "{$question->asker_name} fragt: \"{$question->content}\"\n\nDeine kurze Antwort:"]
            ], $model, $wid, 0.9, 100);
            $reply = trim($r['content'] ?? '');
            if (empty($reply)) return null;
            return self::enforceCharLimit($reply);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** v1.3: Harte Zeichenbegrenzung wie CommunityAiController */
    private static function enforceCharLimit(string $text): string
    {
        // Anfuehrungszeichen entfernen falls KI die Antwort in Quotes wrapped
        $text = trim($text, "\"'\xE2\x80\x9C\xE2\x80\x9D");
        if (mb_strlen($text) <= self::MAX_CHARS) return $text;
        $cut = mb_substr($text, 0, self::MAX_CHARS);
        $lastDot = max(
            (int)mb_strrpos($cut, '.'),
            (int)mb_strrpos($cut, '!'),
            (int)mb_strrpos($cut, '?')
        );
        return $lastDot > 40 ? mb_substr($cut, 0, $lastDot + 1) : $cut;
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]);
        return $a ? (int)$a->id : null;
    }
}
