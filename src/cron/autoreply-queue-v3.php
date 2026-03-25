<?php
/**
 * processAutoReplyQueue v3.0 — MIT Error-Logging + is_ai_reply
 * Wird von run.php included als Override
 * 
 * Aenderungen:
 * - catch loggt Fehler in cron.log UND error_log
 * - buildAiReply null → Fehler wird geloggt  
 * - INSERT setzt is_ai_reply = 1
 * - process_after wird respektiert (statt nur created_at)
 */

// Ueberschreibt die Funktion wenn bereits definiert — muss VOR dem originalen Code geladen werden
// Oder: run.php muss diese Datei nach der Funktionsdefinition includen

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
           AND (q.process_after IS NULL OR q.process_after <= NOW())
         ORDER BY q.created_at ASC LIMIT 10"
    );

    if (empty($pending)) { echo "  Auto-Reply: Keine pending\n"; return; }

    $ok = 0; $skip = 0; $fail = 0;

    foreach ($pending as $item) {
        $db->execute("UPDATE comment_auto_reply_queue SET status = 'processing' WHERE id = ? AND status = 'pending'", [$item->id]);

        try {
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

            // Kommentar einfuegen (mit is_ai_reply Flag)
            $db->insert(
                "INSERT INTO comments (post_id, user_id, parent_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, ?, 1, NOW())",
                [$item->post_id, $adminId, $item->comment_id, $reply]
            );
            $db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$item->post_id]);

            // Credits abziehen
            if (!$isPaid && $credits) {
                $credits->deductWebapp($item->webapp_id, 'community_ai_comment', "Auto-Reply #{$item->comment_id}");
            }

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
