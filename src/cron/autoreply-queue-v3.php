<?php
/**
 * processAutoReplyQueue v3.2 — Duplikat-Schutz
 * v3.2: FIX — Pruefe ob Kommentar bereits eine KI-Antwort hat (is_ai_reply=1)
 *       + Atomarer Status-Wechsel mit AND status='pending'
 * v3.1: In-App-Notification + Web-Push an Member nach KI-Antwort
 */

function processAutoReplyQueueV3(\Glulando\Core\Database $db): void
{
    $pending = $db->query(
        "SELECT q.*, c.content as comment_content, c.post_id, c.user_id as comment_user_id,
                u.name as author_name, u.first_name as author_first_name, p.content as post_content
         FROM comment_auto_reply_queue q
         JOIN comments c ON c.id = q.comment_id
         JOIN users u ON u.id = c.user_id
         JOIN posts p ON p.id = c.post_id
         WHERE q.status = 'pending'
           AND q.source_type = 'comment'
           AND (q.process_after IS NULL OR q.process_after <= NOW())
         ORDER BY q.created_at ASC LIMIT 10"
    );

    if (empty($pending)) { echo "  Auto-Reply: Keine pending\n"; return; }

    $ok = 0; $skip = 0; $fail = 0;

    foreach ($pending as $item) {
        // v3.2: Atomarer Status-Wechsel — verhindert Doppelverarbeitung bei Cron-Overlap
        $affected = $db->execute(
            "UPDATE comment_auto_reply_queue SET status = 'processing' WHERE id = ? AND status = 'pending'",
            [$item->id]
        );
        if (!$affected) { $skip++; continue; }

        try {
            // v3.2: Duplikat-Check — hat dieser Kommentar bereits eine KI-Antwort?
            $existingReply = $db->queryOne(
                "SELECT id FROM comments WHERE parent_id = ? AND is_ai_reply = 1 LIMIT 1",
                [$item->comment_id]
            );
            if ($existingReply) {
                $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                echo "    Queue #{$item->id}: skip (already has AI reply)\n";
                $skip++;
                continue;
            }

            // Credit-Check
            $isPaid = \Glulando\Services\SpaceCreditHelper::isPaidSpace((int)$item->post_id);
            $credits = null;
            if (!$isPaid) {
                $credits = new \Glulando\Services\CreditService();
                $cost = $credits->getCost('community_ai_comment', $item->webapp_id) ?: 1;
                if (!$credits->webappHasCredits($item->webapp_id, $cost)) {
                    $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                    echo "    Queue #{$item->id}: skip (no credits)\n";
                    $skip++;
                    continue;
                }
            }

            // KI-Antwort generieren
            $displayName = $item->author_first_name ?: $item->author_name;
            $reply = \Glulando\Controllers\CommunityAiController::buildAiReply(
                $item->webapp_id, (int)$item->post_id,
                $item->post_content, $item->comment_content,
                $displayName, (int)$item->comment_user_id
            );

            if (!$reply) {
                $db->execute("UPDATE comment_auto_reply_queue SET status = 'failed', processed_at = NOW() WHERE id = ?", [$item->id]);
                $msg = "Queue #{$item->id}: buildAiReply returned null for comment #{$item->comment_id}";
                echo "    {$msg}\n";
                error_log("[AutoReply] {$msg}");
                $fail++;
                continue;
            }

            // Admin-User finden
            $adminId = \Glulando\Controllers\CommunityAiController::getAdminId($item->webapp_id);
            if (!$adminId) {
                $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                echo "    Queue #{$item->id}: skip (no admin)\n";
                $skip++;
                continue;
            }

            // Kommentar einfuegen
            $newCommentId = $db->insert(
                "INSERT INTO comments (post_id, user_id, parent_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, ?, 1, NOW())",
                [$item->post_id, $adminId, $item->comment_id, $reply]
            );
            $db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$item->post_id]);

            // Credits abziehen
            if (!$isPaid && $credits) {
                $credits->deductWebapp($item->webapp_id, 'community_ai_comment', "Auto-Reply #{$item->comment_id}");
            }

            // Notification + Push an den Member
            notifyMemberOfReply($db, $item->webapp_id, (int)$item->comment_user_id, $adminId, (int)$item->post_id, $reply);

            $db->execute("UPDATE comment_auto_reply_queue SET status = 'done', processed_at = NOW() WHERE id = ?", [$item->id]);
            echo "    Queue #{$item->id}: OK -> Comment #{$item->comment_id} beantwortet\n";
            $ok++;

        } catch (\Throwable $e) {
            $db->execute("UPDATE comment_auto_reply_queue SET status = 'failed', processed_at = NOW() WHERE id = ?", [$item->id]);
            $msg = "Queue #{$item->id}: EXCEPTION: " . $e->getMessage() . " in " . basename($e->getFile()) . ":" . $e->getLine();
            echo "    {$msg}\n";
            error_log("[AutoReply] {$msg}");
            $fail++;
        }

        usleep(300000);
    }

    echo "  Auto-Reply: {$ok} ok, {$skip} skip, {$fail} fail\n";
}

/**
 * v3.1: In-App-Notification + Web-Push an den Member senden
 */
function notifyMemberOfReply(\Glulando\Core\Database $db, int $webappId, int $memberId, int $adminId, int $postId, string $replyText): void
{
    try {
        $admin = $db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$adminId]);
        $coachName = $admin->first_name ?: $admin->name ?: 'Dein Coach';
        $preview = mb_substr(strip_tags($replyText), 0, 80);
        if (mb_strlen($replyText) > 80) $preview .= '...';

        $db->insert(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'coach_reply', ?, ?, ?, 0, NOW())",
            [$memberId, $webappId, "{$coachName} hat geantwortet", $preview, "/posts/{$postId}"]
        );

        $push = new \Glulando\Services\PushService();
        $push->sendToUser($memberId, $webappId, [
            'title' => "{$coachName} hat geantwortet",
            'body'  => $preview,
            'icon'  => '/assets/img/icon-192.png',
            'badge' => '/assets/img/badge-72.png',
            'tag'   => "coach-reply-{$postId}",
            'data'  => ['url' => "/posts/{$postId}"],
        ]);

    } catch (\Throwable $e) {
        error_log("[AutoReply] Notification error: " . $e->getMessage());
    }
}
