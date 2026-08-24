<?php
/**
 * processAutoReplyQueue v4.8 — Community-First + Admin-Reply-Guard + Smalltalk + Coach-First
 * v4.8 (2026-08-24): + Smalltalk-Gate (AiReplyPostGuard::worthAnswering).
 *      Der Trigger 'question' feuert schon bei Fuellwoertern ("was ", "wie ").
 *      Reine Zustimmung ("Hoert sich spannend an, was du da vorhast") bekommt
 *      jetzt keine KI-Antwort mehr. Ausnahme: direkte Ansprache
 *      (tagged/admin_mention/expert_mention oder target_fake_member_id).
 * v4.7 (2026-08-24): + AiReplyPostGuard. Unter eigenen Video-Beitraegen des
 *      Coaches (Admin/Superadmin + Video) antwortet der KI-Coach nicht mehr auf
 *      Kommentare. Seit Guard v1.1 sperrt er zusaetzlich Posts, unter denen eine
 *      KI-Antwort geloescht wurde. Freischaltbar pro Post:
 *      posts.metadata {"ai_replies":true}.
 * v4.6 (2026-07-26): Deep-Link-Fix in notifyMemberOfReply(). In-App-Notification
 *      und Push zeigten auf "/posts/{id}" -> das oeffnete eine separate
 *      Detail-Seite statt den Beitrag im Feed. Jetzt "/dashboard?openPost={id}"
 *      (analog CommentNotificationService v1.3) -> community-wa-open-post-from-url.js
 *      scrollt im Feed zum Beitrag und hebt ihn hervor.
 * v4.5 (2026-06-14): Coach-First-Guard adminWroteLastUnder(). Hat der echte
 *      Admin/Coach den LETZTEN Beitrag unter dem Kommentar (manuell) geschrieben
 *      und der Member nicht mehr reagiert, legt der KI-Coach NICHT nach.
 *      Ausnahme: direkte @-Ansprache (tagged/admin_mention). $isDirect dafuer
 *      vor den Guard vorgezogen. Spiegelt SpaceAutoReplyService v4.3 (Post-Pfad).
 * v4.4 (2026-06-13): Smalltalk-Heuristik (Variante A). humanRepliedToComment()
 *      wertet jetzt pro menschlichem Kommentar aus:
 *      - manueller Admin/Coach-Reply (role admin/superadmin) -> zaehlt IMMER.
 *      - Member-Reply -> zaehlt nur, wenn ReplyTriggerHelper::isSubstantialAnswer()
 *        (laenge >= 80 + keine reine Floskel). Reiner Smalltalk ("hab das auch",
 *        "+1", "genau") stoppt die KI NICHT -> die eigentliche Frage wird
 *        weiterhin beantwortet. Spiegelt SpaceAutoReplyService v4.1 (Post-Pfad).
 * v4.3 (2026-06-13): Admin-Reply-Guard. Der Member-Vorrang-Check zaehlt jetzt
 *      AUCH den manuellen Admin/Coach-Reply als menschliche Antwort. Hat der
 *      echte Coach persoenlich geantwortet, haelt sich der KI-Coach zurueck.
 *      Unterscheidung manuell vs. KI: is_ai_reply=0 + fake_member_id NULL =
 *      Mensch (Member ODER Admin). Funktion umbenannt:
 *      realMemberRepliedToComment -> humanRepliedToComment.
 * v4.2 (2026-06-13): Member-Vorrang. Vor dem Standard-KI-Coach-Reply wird
 *      geprueft, ob ein ECHTER Member bereits auf denselben Kommentar geantwortet
 *      hat (parent_id = comment_id). Falls ja -> Queue-Eintrag 'skipped'.
 *      Ausnahme: direkte Ansprache an die KI.
 * v4.1 (2026-06-02): FIX KI-Coach-Name. Der Vorname kommt jetzt ueber
 *      adminFirstName($db, $adminId) aus dem Admin-User -> immer
 *      "KI-Assistent von {Admin}", nicht vom Member.
 * v4.0 (2026-05-30): Standard-Pfad reicht comment_id an buildAiReply durch,
 *      damit der Parent-Kommentar-Kontext gezogen wird.
 * v3.9 (2026-05-27): KI-Coach-Reply laeuft nicht mehr unter dem Klarnamen.
 * v3.8 (2026-05-22): GUARD — KI antwortet NIE auf einen KI-Kommentar.
 * v3.7 (2026-05-10): Bei target_fake_member_id != NULL antwortet GENAU dieser
 *      Fake-Experte (TargetedExpertReplyService).
 * v3.6: Credit-Check entfernt (Lite-Flat).
 * v3.5: last_activity_at bump
 * v3.4: + CommentNotificationService
 * v3.3: FIX display_name_override for fake member comments
 */

/**
 * v4.1: Vorname des Admin/Coaches dieser Webapp -> "KI-Assistent von {Admin}".
 */
function adminFirstName(\Glulando\Core\Database $db, int $adminId): string
{
    $a = $db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$adminId]);
    if (!$a) return 'Coach';
    $first = trim(($a->first_name ?? '') ?: '');
    if ($first !== '') return $first;
    $name = trim($a->name ?? '');
    return $name !== '' ? (explode(' ', $name)[0] ?: 'Coach') : 'Coach';
}

/**
 * v4.5: Hat der echte Admin/Coach (manuell) den LETZTEN Beitrag unter diesem
 * Kommentar-Thread geschrieben? Betrachtet den Quell-Kommentar + alle direkten
 * Antworten darauf (parent_id = comment_id), sortiert nach Zeit. Ist der
 * juengste Beitrag ein manueller Admin/Coach-Beitrag, haelt sich die KI zurueck.
 */
function adminWroteLastUnder(\Glulando\Core\Database $db, int $commentId): bool
{
    $last = $db->queryOne(
        "SELECT t.user_id, t.is_ai_reply, t.fake_member_id, u.role
         FROM (
             SELECT c.user_id, c.is_ai_reply, c.fake_member_id, c.created_at
             FROM comments c WHERE c.id = ?
             UNION ALL
             SELECT c2.user_id, c2.is_ai_reply, c2.fake_member_id, c2.created_at
             FROM comments c2 WHERE c2.parent_id = ?
         ) t
         JOIN users u ON u.id = t.user_id
         ORDER BY t.created_at DESC, t.is_ai_reply ASC
         LIMIT 1",
        [$commentId, $commentId]
    );
    if (!$last) return false;
    $isHuman = (int)($last->is_ai_reply ?? 0) === 0 && empty($last->fake_member_id);
    $isAdmin = in_array($last->role ?? '', ['admin', 'superadmin'], true);
    return $isHuman && $isAdmin;
}

/**
 * v4.4: Hat ein MENSCH substanziell auf denselben Kommentar geantwortet?
 * "Mensch" = fake_member_id NULL und is_ai_reply = 0, nicht der Kommentar-Autor.
 *   - Admin/Coach (role admin/superadmin) -> zaehlt IMMER.
 *   - Member -> zaehlt nur bei ReplyTriggerHelper::isSubstantialAnswer().
 */
function humanRepliedToComment(\Glulando\Core\Database $db, int $commentId, int $authorUserId): bool
{
    $rows = $db->query(
        "SELECT c.content, u.role
         FROM comments c
         JOIN users u ON u.id = c.user_id
         WHERE c.parent_id = ?
           AND c.fake_member_id IS NULL
           AND c.is_ai_reply = 0
           AND c.user_id <> ?",
        [$commentId, $authorUserId]
    );
    if (empty($rows)) return false;

    foreach ($rows as $r) {
        $isAdmin = in_array($r->role ?? '', ['admin', 'superadmin'], true);
        if ($isAdmin) return true; // manueller Coach-Reply -> zaehlt immer
        if (\Glulando\Services\ReplyTriggerHelper::isSubstantialAnswer($r->content ?? '')) return true;
    }
    return false;
}

function processAutoReplyQueueV3(\Glulando\Core\Database $db): void
{
    $pending = $db->query(
        "SELECT q.*, c.content as comment_content, c.post_id, c.user_id as comment_user_id,
                c.fake_member_id, c.is_ai_reply, c.display_name_override,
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
        $affected = $db->execute("UPDATE comment_auto_reply_queue SET status = 'processing' WHERE id = ? AND status = 'pending'", [$item->id]);
        if (!$affected) { $skip++; continue; }

        // v3.8: KI antwortet NIE auf KI. Quell-Kommentar von Fake-Member/KI -> skip.
        if (!empty($item->fake_member_id) || (int)($item->is_ai_reply ?? 0) === 1) {
            $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
            $skip++; continue;
        }

        // v4.7: Coach-Videopost oder bereits geloeschte KI-Antwort -> nichts schreiben.
        if (\Glulando\Services\AiReplyPostGuard::isBlocked((int)$item->post_id)) {
            $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
            echo "    Queue #{$item->id}: SKIP -> Post fuer KI-Antworten gesperrt\n";
            $skip++; continue;
        }

        // v4.8: Direkte Ansprache an die KI wird immer beantwortet, sonst muss der
        // Kommentar eine echte Frage/Hilfe-Absicht enthalten.
        $isDirect = in_array($item->trigger_reason ?? '', ['tagged', 'admin_mention', 'expert_mention'], true)
                 || (int)($item->target_fake_member_id ?? 0) > 0;

        if (!$isDirect && !\Glulando\Services\AiReplyPostGuard::worthAnswering((string)($item->comment_content ?? ''))) {
            $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
            echo "    Queue #{$item->id}: SKIP -> Smalltalk, keine Frage\n";
            $skip++; continue;
        }

        try {
            $existingReply = $db->queryOne("SELECT id FROM comments WHERE parent_id = ? AND is_ai_reply = 1 LIMIT 1", [$item->comment_id]);
            if ($existingReply) { $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]); $skip++; continue; }

            // v3.7: Wenn target_fake_member_id gesetzt -> dedizierter Experten-Reply
            $targetFmId = (int)($item->target_fake_member_id ?? 0);
            if ($targetFmId > 0) {
                $result = (new \Glulando\Services\TargetedExpertReplyService())
                    ->buildReply((int)$item->webapp_id, $targetFmId, (int)$item->post_id, (int)$item->comment_id);

                if (!$result) {
                    $db->execute("UPDATE comment_auto_reply_queue SET status = 'failed', processed_at = NOW() WHERE id = ?", [$item->id]);
                    $fail++; continue;
                }

                $adminId = \Glulando\Controllers\CommunityAiController::getAdminId((int)$item->webapp_id);
                if (!$adminId) { $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]); $skip++; continue; }

                $agent = $result['agent'];
                $newCommentId = $db->insert(
                    "INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, is_ai_reply, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())",
                    [$item->post_id, $adminId, $item->comment_id, $result['reply'], $agent->id, $agent->display_name, $agent->avatar_url]
                );
                $db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$item->post_id]);
                $db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$agent->id]);

                // Activity-Log (analog FakeMemberExpertReplyService)
                try {
                    $db->insert(
                        "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at)
                         VALUES (?, ?, 'comment', ?, ?, NOW())",
                        [$item->webapp_id, $agent->id, $item->post_id, mb_substr($result['reply'], 0, 500)]
                    );
                } catch (\Throwable $e) {}

                notifyMemberOfReply($db, (int)$item->webapp_id, (int)$item->comment_user_id, $adminId, (int)$item->post_id, $result['reply'], $agent->display_name);

                try {
                    (new \Glulando\Services\CommentNotificationService())
                        ->notify((int)$item->post_id, $newCommentId, $agent->display_name, $adminId, (int)$agent->id);
                } catch (\Throwable $e) {}

                $db->execute("UPDATE comment_auto_reply_queue SET status = 'done', processed_at = NOW() WHERE id = ?", [$item->id]);
                echo "    Queue #{$item->id}: OK -> Comment #{$item->comment_id} beantwortet (Experte: {$agent->display_name})\n";
                $ok++;
                usleep(300000);
                continue;
            }

            // Standard-Pfad: KI-Coach (Admin) antwortet
            $isFake = !empty($item->fake_member_id);
            $displayName = $isFake ? ($item->display_name_override ?: 'Mitglied') : ($item->author_first_name ?: $item->author_name);

            $adminId = \Glulando\Controllers\CommunityAiController::getAdminId($item->webapp_id);
            if (!$adminId) { $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]); $skip++; continue; }

            // v4.5: Coach-First — hat der echte Admin/Coach zuletzt (manuell) unter
            // diesem Kommentar geschrieben und der Member nicht mehr reagiert, legt
            // die KI NICHT nach. Ausnahme: direkte Ansprache.
            if (!$isDirect && adminWroteLastUnder($db, (int)$item->comment_id)) {
                $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                echo "    Queue #{$item->id}: SKIP -> Coach hat zuletzt geschrieben, Member still\n";
                $skip++; continue;
            }

            // v4.3/v4.4: Community-First + Admin-Reply-Guard + Smalltalk-Heuristik.
            if (!$isDirect && humanRepliedToComment($db, (int)$item->comment_id, (int)$item->comment_user_id)) {
                $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                echo "    Queue #{$item->id}: SKIP -> Mensch (Member/Coach) hat substanziell geantwortet\n";
                $skip++; continue;
            }

            // v4.0: comment_id mitgeben -> Parent-Kontext wird im Controller gezogen
            $reply = \Glulando\Controllers\CommunityAiController::buildAiReply($item->webapp_id, (int)$item->post_id, $item->post_content, $item->comment_content, $displayName, (int)$item->comment_user_id, (int)$item->comment_id);
            if (!$reply) { $db->execute("UPDATE comment_auto_reply_queue SET status = 'failed', processed_at = NOW() WHERE id = ?", [$item->id]); $fail++; continue; }

            // v4.1: KI-Coach-Identitaet vom ADMIN, nicht vom Member.
            $aiCoachName = 'KI-Assistent von ' . adminFirstName($db, (int)$adminId);

            $newCommentId = $db->insert("INSERT INTO comments (post_id, user_id, parent_id, content, display_name_override, is_ai_reply, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())", [$item->post_id, $adminId, $item->comment_id, $reply, $aiCoachName]);
            $db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$item->post_id]);

            if (!$isFake) { notifyMemberOfReply($db, $item->webapp_id, (int)$item->comment_user_id, $adminId, (int)$item->post_id, $reply, $aiCoachName); }

            try {
                (new \Glulando\Services\CommentNotificationService())->notify((int)$item->post_id, $newCommentId, $aiCoachName, $adminId);
            } catch (\Throwable $e) {}

            $db->execute("UPDATE comment_auto_reply_queue SET status = 'done', processed_at = NOW() WHERE id = ?", [$item->id]);
            echo "    Queue #{$item->id}: OK -> Comment #{$item->comment_id} beantwortet" . ($isFake ? ' (fake)' : '') . "\n";
            $ok++;

        } catch (\Throwable $e) {
            $db->execute("UPDATE comment_auto_reply_queue SET status = 'failed', processed_at = NOW() WHERE id = ?", [$item->id]);
            echo "    Queue #{$item->id}: EXCEPTION: " . $e->getMessage() . "\n";
            error_log("[AutoReply] Queue #{$item->id}: " . $e->getMessage());
            $fail++;
        }
        usleep(300000);
    }
    echo "  Auto-Reply: {$ok} ok, {$skip} skip, {$fail} fail\n";
}

function notifyMemberOfReply(\Glulando\Core\Database $db, int $webappId, int $memberId, int $adminId, int $postId, string $replyText, ?string $senderNameOverride = null): void
{
    try {
        if ($senderNameOverride) {
            $coachName = $senderNameOverride;
        } else {
            $admin = $db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$adminId]);
            $coachName = $admin->first_name ?: $admin->name ?: 'Dein Coach';
        }
        $preview = mb_substr(strip_tags($replyText), 0, 80);
        if (mb_strlen($replyText) > 80) $preview .= '...';

        // v4.6: Deep-Link in den Feed (Scroll + Highlight) statt Detail-Seite.
        $link = "/dashboard?openPost={$postId}";

        $db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'coach_reply', ?, ?, ?, 0, NOW())", [$memberId, $webappId, "{$coachName} hat geantwortet", $preview, $link]);
        $push = new \Glulando\Services\PushService();
        $push->sendToUser($memberId, $webappId, ['title' => "{$coachName} hat geantwortet", 'body' => $preview, 'icon' => '/assets/img/icon-192.png', 'badge' => '/assets/img/badge-72.png', 'tag' => "coach-reply-{$postId}", 'data' => ['url' => $link]]);
    } catch (\Throwable $e) { error_log("[AutoReply] Notification: " . $e->getMessage()); }
}
