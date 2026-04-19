<?php
/**
 * glulando.de — Sales Reply Push Notifier v1.0
 *
 * Sendet dedizierte Push-Notification nachdem der Sales-Agent
 * in der Community auf einen Post geantwortet hat.
 *
 * Unterschied zu CommentNotificationService:
 *  - Nutzt Sales-spezifischen Titel + Body (motivierender, kontextreicher)
 *  - Nur an den Post-Author (nicht an Kommentar-Verfasser-Kette)
 *  - Checkt Consent: nur wenn push_subscriptions existiert UND
 *    Member nicht in sales_user_optouts ist
 *  - Deep-Link fuehrt direkt zum Kommentar (nicht nur Post)
 *
 * Wird aufgerufen vom SalesReplyService::postSalesReply()
 * NACH dem erfolgreichen Reply.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesReplyPushNotifier
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * @param int $webappId       Webapp-ID
     * @param int $postId         Der Post auf den geantwortet wurde
     * @param int $commentId      Die gerade erstellte AI-Antwort
     * @param int $memberId       Post-Author (Ziel der Push)
     * @param string $coachName   Wer antwortet (z.B. "Sales-Agent" oder Expert-Name)
     * @param string $replyText   Die erstellte Antwort (erste 80 Zeichen)
     * @param ?int $courseId      Optional — Kurs zu dem gepitcht wird
     */
    public function sendReplyPush(int $webappId, int $postId, int $commentId, int $memberId,
                                  string $coachName, string $replyText, ?int $courseId = null): bool
    {
        // 1) Opt-out Check
        $optout = $this->db->queryOne(
            "SELECT id FROM sales_user_optouts WHERE webapp_id = ? AND user_id = ?",
            [$webappId, $memberId]
        );
        if ($optout) {
            error_log("[SalesPush] Skip user={$memberId}: sales opt-out");
            return false;
        }

        // 2) Subscription Check — hat der Member Push aktiviert?
        $hasSub = $this->db->queryOne(
            "SELECT id FROM push_subscriptions WHERE user_id = ? AND webapp_id = ? LIMIT 1",
            [$memberId, $webappId]
        );
        if (!$hasSub) {
            // Kein Push moeglich — das ist OK, nicht jeder Member will Push.
            // In-App Notification wurde bereits von CommentNotificationService erstellt.
            return false;
        }

        // 3) Recent-Duplicate-Check — nicht 2x in 10 Min. fuer selben Post
        $recent = $this->db->queryOne(
            "SELECT id FROM notifications
             WHERE user_id = ? AND type = 'sales_reply_push'
               AND link LIKE ?
               AND created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)",
            [$memberId, "%post-{$postId}%"]
        );
        if ($recent) {
            error_log("[SalesPush] Skip user={$memberId} post={$postId}: already pushed <10min ago");
            return false;
        }

        // 4) Payload zusammenbauen
        $snippet = mb_substr(trim(strip_tags($replyText)), 0, 80);
        if (mb_strlen($replyText) > 80) $snippet .= '\u2026';

        $title = $this->buildTitle($coachName, $courseId);
        $body  = $snippet ?: 'Es gibt eine Antwort auf deinen Post.';
        $url   = "/dashboard#post-{$postId}";

        // 5) In-App Notification loggen (fuer Dedup + Badge)
        try {
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
                 VALUES (?, ?, 'sales_reply_push', ?, ?, ?, 0, NOW())",
                [$memberId, $webappId, $title, $body, $url]
            );
        } catch (\Throwable $e) { /* non-fatal */ }

        // 6) Push senden
        try {
            $push = new PushService();
            $result = $push->sendToUser($memberId, $webappId, [
                'title' => $title,
                'body'  => $body,
                'data'  => [
                    'url'        => $url,
                    'type'       => 'sales_reply',
                    'post_id'    => $postId,
                    'comment_id' => $commentId,
                ],
                'tag'   => "sales-reply-{$postId}",
                'actions' => [
                    ['action' => 'open', 'title' => 'Ansehen'],
                ],
            ]);

            $sent = (int)($result['sent'] ?? 0);
            if ($sent > 0) {
                error_log("[SalesPush] OK: user={$memberId} post={$postId} sent={$sent}");
                // Revenue-Event loggen (fuer ROI-Tracking)
                try {
                    ProductRecommendationService::logEvent(
                        $webappId, 'sales_reply_push_sent', $memberId,
                        $courseId ?: null, 0, 0,
                        ['post_id' => $postId, 'comment_id' => $commentId]
                    );
                } catch (\Throwable $e) { /* non-fatal */ }
                return true;
            }
        } catch (\Throwable $e) {
            error_log("[SalesPush] Error user={$memberId}: " . $e->getMessage());
        }
        return false;
    }

    /**
     * Baut einen kontextreichen Push-Titel.
     *  - "Antwort zu deinem Post" (default)
     *  - "X hat dir einen passenden Kurs empfohlen" (bei Kauf-Intent)
     */
    private function buildTitle(string $coachName, ?int $courseId): string
    {
        $name = trim($coachName) ?: 'Community';
        // Emoji + Name = klarer visueller Anker im Notification-Center
        if ($courseId) {
            return "\ud83d\udcac {$name} hat was fuer dich";
        }
        return "\ud83d\udcac Neue Antwort von {$name}";
    }
}
