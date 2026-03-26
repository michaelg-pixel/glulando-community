<?php
/**
 * glulando.de — ChallengeEvaluatorService v1.0
 * Bewertet abgelaufene Challenges automatisch per KI,
 * vergibt Credits an Gewinner + Teilnehmer.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ChallengeEvaluatorService
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /** Cron: Alle abgelaufenen Challenges bewerten */
    public function evaluateExpired(): int
    {
        $challenges = $this->db->query(
            "SELECT c.*, p.content as post_content FROM community_challenges c 
             JOIN posts p ON p.id = c.post_id 
             WHERE c.status = 'active' AND c.deadline <= NOW()"
        );
        if (empty($challenges)) return 0;
        $count = 0;
        foreach ($challenges as $ch) {
            try { if ($this->evaluate($ch)) $count++; }
            catch (\Throwable $e) { error_log("[Challenge] Eval error #{$ch->id}: " . $e->getMessage()); }
        }
        return $count;
    }

    /** Einzelne Challenge bewerten */
    private function evaluate(object $ch): bool
    {
        $this->db->execute("UPDATE community_challenges SET status = 'evaluating' WHERE id = ?", [$ch->id]);

        // Kommentare laden (ohne Admin-Kommentare)
        $comments = $this->db->query(
            "SELECT c.id, c.user_id, c.content, u.first_name, u.name 
             FROM comments c JOIN users u ON u.id = c.user_id 
             WHERE c.post_id = ? AND u.role = 'member' 
             ORDER BY c.created_at ASC LIMIT 30",
            [$ch->post_id]
        );

        if (empty($comments)) {
            $this->db->execute("UPDATE community_challenges SET status = 'completed', evaluation_result = 'Keine Teilnehmer', evaluated_at = NOW() WHERE id = ?", [$ch->id]);
            $this->postComment($ch->webapp_id, $ch->post_id, "Die Challenge ist beendet, aber leider hat niemand teilgenommen. Beim naechsten Mal seid ihr dabei! 💪");
            return true;
        }

        // Budget-Check: Hat der Admin genug Credits?
        $adminId = $this->getAdminId($ch->webapp_id);
        if (!$adminId) return false;
        $weeklySpent = $this->getWeeklySpent($ch->webapp_id);
        $weeklyBudget = $this->getWeeklyBudget($ch->webapp_id);
        if ($weeklySpent >= $weeklyBudget) {
            $this->db->execute("UPDATE community_challenges SET status = 'completed', evaluation_result = 'Budget aufgebraucht', evaluated_at = NOW() WHERE id = ?", [$ch->id]);
            return true;
        }

        // Admin-Credit-Balance pruefen
        $adminBalance = $this->db->queryOne(
            "SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$ch->webapp_id]
        );
        $balance = (int)($adminBalance->balance ?? 0);
        if ($balance < $ch->credits_winner) {
            $this->db->execute("UPDATE community_challenges SET status = 'completed', evaluation_result = 'Admin-Credits nicht ausreichend', evaluated_at = NOW() WHERE id = ?", [$ch->id]);
            return true;
        }

        // KI bewertet die Beitraege
        $ranking = $this->aiEvaluate($ch, $comments);
        if (empty($ranking)) return false;

        // Credits vergeben
        $totalSpent = 0;
        $maxParticipants = min(count($comments), $ch->max_participants);
        $resultLines = [];

        foreach ($ranking as $i => $entry) {
            if ($i >= $maxParticipants) break;
            $credits = 0;
            $label = '';
            if ($i === 0) { $credits = $ch->credits_winner; $label = 'Gewinner'; }
            elseif ($i === 1) { $credits = $ch->credits_2nd; $label = '2. Platz'; }
            else { $credits = $ch->credits_participation; $label = 'Teilnehmer'; }

            if ($credits > 0 && ($totalSpent + $credits) <= ($weeklyBudget - $weeklySpent) && ($totalSpent + $credits) <= $balance) {
                $this->awardCredits($ch->webapp_id, $entry['user_id'], $credits, "Challenge: {$label}");
                $totalSpent += $credits;
                $resultLines[] = "{$label}: {$entry['name']} (+{$credits} Credits)";
            }
        }

        // Gewinner-Kommentar posten
        $winnerName = $ranking[0]['name'] ?? 'Unbekannt';
        $reason = $ranking[0]['reason'] ?? '';
        $commentText = "Die Challenge ist beendet! 🏆\n\n" .
            "Gewinner: {$winnerName} — {$reason}\n" .
            ($totalSpent > 0 ? "Insgesamt {$totalSpent} Credits vergeben.\n" : '') .
            "Danke an alle " . count($comments) . " Teilnehmer! 👏";
        $this->postComment($ch->webapp_id, $ch->post_id, $commentText);

        // Push an Gewinner
        if (!empty($ranking[0]['user_id'])) {
            try {
                $push = new PushService();
                $push->sendToUser($ranking[0]['user_id'], $ch->webapp_id, [
                    'title' => 'Du hast die Challenge gewonnen!',
                    'body'  => "{$ch->credits_winner} Credits gutgeschrieben",
                    'url'   => '/dashboard',
                ]);
            } catch (\Throwable $e) {}
        }

        $this->db->execute(
            "UPDATE community_challenges SET status = 'completed', winner_user_id = ?, winner_comment_id = ?, credits_spent = ?, evaluation_result = ?, evaluated_at = NOW() WHERE id = ?",
            [$ranking[0]['user_id'] ?? null, $ranking[0]['comment_id'] ?? null, $totalSpent, implode("\n", $resultLines), $ch->id]
        );

        return true;
    }

    /** KI bewertet Kommentare und erstellt Ranking */
    private function aiEvaluate(object $ch, array $comments): array
    {
        $commentList = [];
        foreach ($comments as $c) {
            $name = $c->first_name ?: $c->name ?: 'Member';
            $commentList[] = "- [{$c->id}] {$name}: " . mb_substr($c->content, 0, 200);
        }

        $sys = "Du bist ein fairer Jurymitglied. Bewerte die folgenden Challenge-Beitraege.\n\n" .
            "CHALLENGE: " . mb_substr($ch->post_content, 0, 300) . "\n\n" .
            "BEITRAEGE:\n" . implode("\n", $commentList) . "\n\n" .
            "Erstelle ein Ranking. Antworte NUR im Format (eine Zeile pro Platz):\n" .
            "1|COMMENT_ID|Kurze Begruendung (1 Satz)\n" .
            "2|COMMENT_ID|Kurze Begruendung\n" .
            "usw.\n\nBewerte nach: Kreativitaet, Qualitaet, Relevanz zur Aufgabe.";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($ch->webapp_id, 'coaching');
            $result = $ai->chat($sys, [['role'=>'user','content'=>'Bewerte jetzt.']], $model, $ch->webapp_id, 0.3);
            $text = trim($result['content'] ?? '');
            if (empty($text)) return [];

            $ranking = [];
            $commentMap = [];
            foreach ($comments as $c) { $commentMap[$c->id] = $c; }

            foreach (explode("\n", $text) as $line) {
                $line = trim($line);
                if (!preg_match('/^\d+\|(\d+)\|(.+)$/', $line, $m)) continue;
                $cid = (int)$m[1];
                $reason = trim($m[2]);
                if (!isset($commentMap[$cid])) continue;
                $c = $commentMap[$cid];
                $ranking[] = [
                    'comment_id' => $cid,
                    'user_id'    => $c->user_id,
                    'name'       => $c->first_name ?: $c->name ?: 'Member',
                    'reason'     => $reason,
                ];
            }
            return $ranking;
        } catch (\Throwable $e) {
            error_log("[Challenge] AI eval error: " . $e->getMessage());
            return [];
        }
    }

    /** Credits an User vergeben (vom Admin-Pool) */
    private function awardCredits(int $wid, int $userId, int $amount, string $reason): void
    {
        $creditSvc = new CreditService();
        $creditSvc->transfer($wid, $userId, $amount, 'challenge_reward', $reason);
    }

    /** Kommentar als Coach/Admin posten */
    private function postComment(int $wid, int $postId, string $text): void
    {
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return;
        $this->db->insert(
            "INSERT INTO comments (post_id, webapp_id, user_id, content, created_at) VALUES (?, ?, ?, ?, NOW())",
            [$postId, $wid, $adminId, $text]
        );
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$postId]);
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]);
        return $a ? (int)$a->id : null;
    }

    private function getWeeklySpent(int $wid): int
    {
        $r = $this->db->queryOne(
            "SELECT COALESCE(SUM(credits_spent), 0) as total FROM community_challenges WHERE webapp_id = ? AND status = 'completed' AND evaluated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$wid]
        );
        return (int)($r->total ?? 0);
    }

    private function getWeeklyBudget(int $wid): int
    {
        $r = $this->db->queryOne("SELECT autopost_challenge_budget_weekly FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        return (int)($r->autopost_challenge_budget_weekly ?? 20);
    }

    /** Challenge aus Post-Content erkennen + in DB tracken */
    public static function trackIfChallenge(int $wid, int $postId, string $content): void
    {
        $isChallenge = preg_match('/challenge|wettbewerb|gewinn.*credit|mitmachen.*credit/i', $content);
        if (!$isChallenge) return;

        $db = Database::getInstance();
        $cfg = $db->queryOne("SELECT autopost_challenge_credits, autopost_challenge_2nd_credits, autopost_challenge_participation_credits, autopost_challenge_max_participants, autopost_challenge_budget_weekly FROM community_ai_config WHERE webapp_id = ?", [$wid]);

        // Budget-Check
        $weeklySpent = (int)($db->queryOne("SELECT COALESCE(SUM(credits_spent),0) as t FROM community_challenges WHERE webapp_id = ? AND status='completed' AND evaluated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid])->t ?? 0);
        $budget = (int)($cfg->autopost_challenge_budget_weekly ?? 20);
        if ($weeklySpent >= $budget) return;

        // Max 1 aktive Challenge gleichzeitig
        $active = $db->queryOne("SELECT id FROM community_challenges WHERE webapp_id = ? AND status = 'active'", [$wid]);
        if ($active) return;

        // Deadline: 5 Tage ab jetzt
        $deadline = date('Y-m-d H:i:s', strtotime('+5 days'));

        $db->insert(
            "INSERT INTO community_challenges (webapp_id, post_id, deadline, credits_winner, credits_2nd, credits_participation, max_participants, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', NOW())",
            [$wid, $postId, $deadline, $cfg->autopost_challenge_credits ?? 5, $cfg->autopost_challenge_2nd_credits ?? 2, $cfg->autopost_challenge_participation_credits ?? 1, $cfg->autopost_challenge_max_participants ?? 10]
        );
    }
}
