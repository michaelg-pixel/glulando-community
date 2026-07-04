<?php
/**
 * glulando.de — Push-Schedule Runner v1.1
 * v1.1: + segment='self' — geplanter Test-Push geht nur an die Subscriptions
 *       des Absenders (sender_user_id), ohne Preference-Filter (wie testPush).
 * v1.0: Verarbeitet faellige Eintraege aus push_scheduled (geplante Admin-Pushes,
 * Launch-Sequenzen, A/B). Minutely via run.php.
 * Sicherungen:
 *  - File-Lock gegen Parallel-Laeufe (Muster wie publishScheduledPosts v6.4)
 *  - Atomic Claim (UPDATE ... WHERE status='scheduled') gegen Doppel-Versand
 *  - Tageslimit-Gate zur SENDEZEIT: bei erreichtem Limit +1 Tag verschieben
 *    (max. 3x, danach status='failed') — gilt NICHT fuer 'self'-Tests
 *  - Quiet-Hours (22–8 Uhr) zur Sendezeit erneut geprueft
 */

use Glulando\Core\Database;
use Glulando\Services\PushService;
use Glulando\Services\PushTargetService;

if (!function_exists('runScheduledPushes')) {
    function runScheduledPushes(): void
    {
        $lockFile = sys_get_temp_dir() . '/glulando_push_schedule.lock';
        $fp = @fopen($lockFile, 'c');
        if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) { if ($fp) fclose($fp); return; }
        try {
            $db = Database::getInstance();
            $due = $db->query("SELECT * FROM push_scheduled WHERE status = 'scheduled' AND send_at <= NOW() ORDER BY send_at ASC LIMIT 20");
            if (empty($due)) return;

            $push = new PushService();
            $targets = new PushTargetService();
            $sentTotal = 0;

            foreach ($due as $row) {
                // Atomic Claim
                $claimed = $db->execute("UPDATE push_scheduled SET status = 'sent' WHERE id = ? AND status = 'scheduled'", [$row->id]);
                if ($claimed !== 1) continue;

                try {
                    $webappId = (int)$row->webapp_id;
                    $isSelf   = ((string)$row->segment === 'self');

                    // Quiet-Hours zur Sendezeit (falls Cron nachts nachholt)
                    [$qh, $shifted] = PushTargetService::applyQuietHours(new \DateTime());
                    if ($shifted && !$isSelf) {
                        $db->execute("UPDATE push_scheduled SET status = 'scheduled', send_at = ? WHERE id = ?", [$qh->format('Y-m-d H:i:s'), $row->id]);
                        continue;
                    }

                    // Tageslimit-Gate — bei Block: +1 Tag (max 3x). 'self'-Tests ausgenommen.
                    if (!$isSelf) {
                        $tenantId = $targets->tenantIdForWebapp($webappId);
                        if ($targets->dailyLimitReached($webappId, $tenantId)) {
                            if ((int)$row->postpone_count >= 3) {
                                $db->execute("UPDATE push_scheduled SET status = 'failed', error = 'Tageslimit — 3x verschoben' WHERE id = ?", [$row->id]);
                            } else {
                                $db->execute("UPDATE push_scheduled SET status = 'scheduled', send_at = DATE_ADD(send_at, INTERVAL 1 DAY), postpone_count = postpone_count + 1, error = 'Tageslimit — verschoben' WHERE id = ?", [$row->id]);
                            }
                            continue;
                        }
                    }

                    $payload = json_decode((string)$row->payload, true);
                    if (!is_array($payload) || empty($payload['title'])) {
                        $db->execute("UPDATE push_scheduled SET status = 'failed', error = 'Ungueltiger Payload' WHERE id = ?", [$row->id]);
                        continue;
                    }

                    // v1.1: 'self' -> nur Subscriptions des Absenders
                    if ($isSelf) {
                        $subs = $db->query("SELECT * FROM push_subscriptions WHERE user_id = ? AND webapp_id = ?", [(int)$row->sender_user_id, $webappId]);
                    } else {
                        $subs = $targets->resolveSubscriptions($webappId, (string)$row->segment, (int)($row->target_post_id ?? 0));
                    }
                    if (empty($subs)) {
                        $db->execute("UPDATE push_scheduled SET error = 'Keine Empfaenger' WHERE id = ?", [$row->id]);
                        continue; // status bleibt 'sent' (verarbeitet, 0 Empfaenger)
                    }

                    $titleB = trim((string)($row->title_b ?? ''));
                    $groups = [];
                    if ($titleB !== '' && !$isSelf) {
                        $a = []; $b = [];
                        foreach ($subs as $s) {
                            $uid = (int)(is_array($s) ? ($s['user_id'] ?? 0) : ($s->user_id ?? 0));
                            ($uid % 2 === 0) ? $a[] = $s : $b[] = $s;
                        }
                        if ($a) $groups[] = [$a, $payload['title'], 'scheduled_ab_a'];
                        if ($b) $groups[] = [$b, $titleB, 'scheduled_ab_b'];
                    } else {
                        $groups[] = [$subs, $payload['title'], 'scheduled'];
                    }

                    // 'self' ohne Preference-Filter (wie testPush), sonst 'admin_pushes'
                    $trigger = $isSelf ? null : 'admin_pushes';
                    $targetType = $isSelf ? 'self' : 'scheduled';

                    $firstLogId = 0;
                    foreach ($groups as [$list, $title, $source]) {
                        $pl = $payload; $pl['title'] = $title;
                        $logId = (int)$db->insert(
                            "INSERT INTO push_send_log (webapp_id, sender_user_id, target_type, title, body, url, image_url, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                            [$webappId, (int)$row->sender_user_id, $targetType, mb_substr($pl['title'], 0, 250), $pl['body'] ?? '', $pl['url'] ?? '', $pl['image'] ?? null, $source]
                        );
                        if ($logId) { $pl['send_log_id'] = $logId; if (!$firstLogId) $firstLogId = $logId; }
                        $r = $push->sendToSubscriptionList($webappId, $list, $pl, $trigger);
                        if ($logId) $db->execute("UPDATE push_send_log SET sent_count = ?, failed_count = ? WHERE id = ?", [(int)$r['sent'], (int)$r['failed'], $logId]);
                        $sentTotal += (int)$r['sent'];
                    }
                    if ($firstLogId) $db->execute("UPDATE push_scheduled SET result_log_id = ?, error = NULL WHERE id = ?", [$firstLogId, $row->id]);
                } catch (\Throwable $e) {
                    error_log('[PushSchedule #' . $row->id . '] ' . $e->getMessage());
                    $db->execute("UPDATE push_scheduled SET status = 'failed', error = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 490), $row->id]);
                }
            }
            if ($sentTotal > 0) echo "  Push-Schedule: {$sentTotal} gesendet\n";
        } catch (\Throwable $e) {
            error_log('[PushSchedule] FATAL: ' . $e->getMessage());
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}
