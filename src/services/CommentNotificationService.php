<?php
/**
 * glulando.de — CommentNotificationService v1.3 (Lite)
 * v1.3: In-App-Notification-Link ebenfalls auf /dashboard?openPost={id}
 *       umgestellt (war noch /dashboard#post-{id}). Der Hash hatte keinen
 *       Handler -> Klick im Notification-Center oeffnete den Post nicht.
 *       Push war bereits v1.2 korrekt; jetzt In-App + Push konsistent.
 *       Dedup-Link in createNotification analog angepasst.
 * v1.2: Push deep-link auf /dashboard?openPost={id} (Query-Param) statt
 *       /dashboard#post-{id} (Hash). Der Hash hatte keinen Handler -> der
 *       Post oeffnete nie, die alte App-Shell ("Burger-Menue") erschien.
 *       community-wa-open-post-from-url.js liest ?openPost und oeffnet den
 *       Post-Detail in der WA-Shell.
 * v1.1: Pushes laufen mit Trigger 'replies' -> respektieren User-Push-Preferences.
 * v1.0: Sends in-app notification + push when someone comments on your post
 *       or replies to your comment. Works for real users, fake members, and coach AI.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class CommentNotificationService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Notify post author + parent comment author about a new comment.
     * @param int $postId - the post being commented on
     * @param int $commentId - the new comment
     * @param string $commenterName - display name of who commented
     * @param int $commenterUserId - user_id of commenter (admin for fakes)
     * @param int|null $fakeMemberId - fake member ID if applicable
     */
    public function notify(int $postId, int $commentId, string $commenterName, int $commenterUserId, ?int $fakeMemberId = null): void
    {
        try {
            $post = $this->db->queryOne("SELECT user_id, webapp_id, fake_member_id, LEFT(content, 60) as snippet FROM posts WHERE id = ?", [$postId]);
            if (!$post) return;
            $wid = (int)$post->webapp_id;

            $comment = $this->db->queryOne("SELECT parent_id, LEFT(content, 60) as snippet FROM comments WHERE id = ?", [$commentId]);
            if (!$comment) return;

            $notified = []; // track user IDs already notified

            // 1) Notify post author (if real user and not self-commenting)
            $postAuthorId = (int)$post->user_id;
            $postIsFake = !empty($post->fake_member_id);
            if (!$postIsFake && $postAuthorId !== $commenterUserId) {
                if (!$fakeMemberId || $postAuthorId !== $commenterUserId) {
                    $this->createNotification($postAuthorId, $wid, 'comment_on_post', "{$commenterName} hat deinen Post kommentiert", $postId);
                    $this->sendPush($postAuthorId, $wid, "{$commenterName} hat kommentiert", mb_substr($comment->snippet, 0, 50), $postId);
                    $notified[$postAuthorId] = true;
                }
            }

            // 2) Notify parent comment author (if reply)
            if ($comment->parent_id) {
                $parent = $this->db->queryOne("SELECT user_id, fake_member_id FROM comments WHERE id = ?", [$comment->parent_id]);
                if ($parent && empty($parent->fake_member_id)) {
                    $parentAuthorId = (int)$parent->user_id;
                    if ($parentAuthorId !== $commenterUserId && !isset($notified[$parentAuthorId])) {
                        $this->createNotification($parentAuthorId, $wid, 'reply_to_comment', "{$commenterName} hat auf deinen Kommentar geantwortet", $postId);
                        $this->sendPush($parentAuthorId, $wid, "{$commenterName} hat geantwortet", mb_substr($comment->snippet, 0, 50), $postId);
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log("[CommentNotify] Error: " . $e->getMessage());
        }
    }

    private function createNotification(int $userId, int $wid, string $type, string $message, int $postId): void
    {
        // v1.3: gueltiger Deep-Link statt Hash
        $link = "/dashboard?openPost={$postId}";

        // Deduplicate: don't send same type for same post within 5 min
        $recent = $this->db->queryOne(
            "SELECT id FROM notifications WHERE user_id = ? AND type = ? AND link = ? AND created_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)",
            [$userId, $type, $link]
        );
        if ($recent) return;

        $this->db->insert(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, NOW())",
            [$userId, $wid, $type, $type === 'comment_on_post' ? 'Neuer Kommentar' : 'Neue Antwort', $message, $link]
        );
    }

    private function sendPush(int $userId, int $wid, string $title, string $body, int $postId): void
    {
        try {
            $push = new PushService();
            // v1.1: Trigger 'replies' -> User-Preferences werden respektiert
            // v1.2: openPost-Query-Param -> WA-Shell oeffnet Post-Detail direkt
            $push->sendToUser($userId, $wid, [
                'title' => $title,
                'body' => $body,
                'data' => ['url' => "/dashboard?openPost={$postId}", 'type' => 'comment'],
                'tag' => "comment-{$postId}",
            ], 'replies');
        } catch (\Throwable $e) {}
    }
}
