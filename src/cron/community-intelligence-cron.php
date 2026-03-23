<?php
/**
 * Community Intelligence Cron v1.0
 * Laeuft taeglich/woechentlich: Health Score, FAQ, Icebreaker, Spotlight, Digest, Lernpfade
 * REGEL: Alles was gepostet wird → Admin-Notification vorher
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\CommunityIntelligenceService;

$db = Database::getInstance();

// Alle aktiven WebApps durchlaufen
$webapps = $db->query("SELECT id FROM webapps WHERE status = 'active'");

foreach ($webapps as $wa) {
    $GLOBALS['webapp_id'] = $wa['id'];
    $svc = new CommunityIntelligenceService();

    $mode = $argv[1] ?? 'daily';

    if ($mode === 'daily') {
        // Health Score berechnen (taeglich)
        try {
            $svc->calculateHealthScore();
        } catch (\Throwable $e) {
            error_log("[CI-Cron] Health Score Error WA {$wa['id']}: " . $e->getMessage());
        }

        // FAQ aus Posts generieren (taeglich)
        try {
            $svc->buildFaqFromPosts();
        } catch (\Throwable $e) {
            error_log("[CI-Cron] FAQ Build Error WA {$wa['id']}: " . $e->getMessage());
        }

        // Genehmigte Icebreaker posten (taeglich pruefen)
        try {
            $approved = $db->query(
                "SELECT id, content FROM community_icebreakers WHERE webapp_id = ? AND status = 'approved' LIMIT 1",
                [$wa['id']]
            );
            if (!empty($approved)) {
                $ib = $approved[0];
                // Als System-Post in Community erstellen
                $postId = $db->insert(
                    "INSERT INTO posts (webapp_id, user_id, content, post_type, created_at)
                     SELECT ?, MIN(u.id), ?, 'discussion', NOW()
                     FROM users u WHERE u.webapp_id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
                    [$wa['id'], "[KI-Impuls] " . $ib['content'], $wa['id']]
                );
                $db->execute(
                    "UPDATE community_icebreakers SET status = 'posted', post_id = ? WHERE id = ?",
                    [$postId, $ib['id']]
                );
            }
        } catch (\Throwable $e) {
            error_log("[CI-Cron] Icebreaker Post Error WA {$wa['id']}: " . $e->getMessage());
        }

        // Genehmigte Spotlights posten (taeglich pruefen)
        try {
            $spotlights = $db->query(
                "SELECT s.id, s.user_id, u.name, s.achievements FROM community_spotlights s
                 JOIN users u ON u.id = s.user_id
                 WHERE s.webapp_id = ? AND s.admin_approved = 1 AND s.post_id IS NULL LIMIT 1",
                [$wa['id']]
            );
            if (!empty($spotlights)) {
                $sp = $spotlights[0];
                $achs = json_decode($sp['achievements'] ?: '[]', true);
                $text = "Member des Monats: {$sp['name']}! " . implode(', ', $achs) . ". Herzlichen Glueckwunsch!";
                $postId = $db->insert(
                    "INSERT INTO posts (webapp_id, user_id, content, post_type, created_at)
                     SELECT ?, MIN(u.id), ?, 'announcement', NOW()
                     FROM users u WHERE u.webapp_id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
                    [$wa['id'], $text, $wa['id']]
                );
                $db->execute("UPDATE community_spotlights SET post_id = ? WHERE id = ?", [$postId, $sp['id']]);
            }
        } catch (\Throwable $e) {
            error_log("[CI-Cron] Spotlight Post Error WA {$wa['id']}: " . $e->getMessage());
        }
    }

    if ($mode === 'weekly') {
        // Lernpfade analysieren (woechentlich)
        try {
            $svc->analyzeLearningPaths();
        } catch (\Throwable $e) {
            error_log("[CI-Cron] Learning Paths Error WA {$wa['id']}: " . $e->getMessage());
        }

        // Icebreaker generieren (woechentlich, braucht Admin-Freigabe)
        try {
            $svc->generateIcebreaker();
        } catch (\Throwable $e) {
            error_log("[CI-Cron] Icebreaker Gen Error WA {$wa['id']}: " . $e->getMessage());
        }
    }

    if ($mode === 'monthly') {
        // Spotlight generieren (monatlich, braucht Admin-Freigabe)
        try {
            $svc->generateSpotlight();
        } catch (\Throwable $e) {
            error_log("[CI-Cron] Spotlight Gen Error WA {$wa['id']}: " . $e->getMessage());
        }
    }
}

echo "[CI-Cron] {$mode} done for " . count($webapps) . " webapps\n";
