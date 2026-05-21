<?php
/**
 * glulando.de — Expert-Post-Reply Runner v1.0 (2026-05-21)
 *
 * Schliesst eine Luecke: comment_auto_reply_queue + autoreply-queue-v3.php
 * beantworten nur Member-KOMMENTARE. Member-POSTS (z.B. "Wie fange ich mit
 * Yoga an?") wurden von keinem Cron-Job aufgegriffen, weil
 * FakeMemberExpertReplyService::handleExpertReplies() — der einzige Pfad der
 * auf Member-Posts reagiert — nirgends in run.php aufgerufen wurde.
 *
 * handleExpertReplies() ist idempotent (Atomic-Lock via posts.ai_commented +
 * Cooldown + Doppel-Kommentar-Check), daher unproblematisch im minutely-Lauf.
 *
 * Betraf alle Kaeufer-Communities deren Member als Post fragen.
 */

use Glulando\Core\Database;
use Glulando\Services\FakeMemberExpertReplyService;

function runExpertPostReplies(): void
{
    try {
        $db = Database::getInstance();
        // Nur aktive Webapps mit aktivierter Community-KI und vorhandenen
        // KI-Experten (specialty IS NOT NULL) durchgehen.
        $rows = $db->query(
            "SELECT DISTINCT w.id AS webapp_id
             FROM webapps w
             JOIN community_ai_config cfg ON cfg.webapp_id = w.id
             JOIN fake_community_members fm ON fm.webapp_id = w.id
                  AND fm.is_active = 1 AND fm.specialty IS NOT NULL
             WHERE w.status = 'active' AND cfg.enabled = 1"
        );
        if (empty($rows)) { return; }

        $svc = new FakeMemberExpertReplyService();
        $total = 0;
        foreach ($rows as $r) {
            try {
                $total += $svc->handleExpertReplies((int)$r->webapp_id);
            } catch (\Throwable $e) {
                error_log("[ExpertPostReply] wid={$r->webapp_id}: " . $e->getMessage());
            }
        }
        if ($total > 0) echo "  Expert-Post-Reply: {$total} Antworten\n";
    } catch (\Throwable $e) {
        echo "  Expert-Post-Reply Error: " . $e->getMessage() . "\n";
    }
}
