<?php
/**
 * glulando.de — Cron Runner v2.4
 * v2.4: + Bubble Enhanced (Habits, Reports, Vision/TestMode/Escalation Cleanup)
 * v2.3: + Night Tasks (hourly) + Morning Briefings (daily)
 * v2.2: + Smart Push Queue (minutely) + Streak/Inaktivitaet/Deferred (hourly) + Context Cleanup (daily)
 * v2.1: + Funnel Traffic Billing (hourly)
 * v2.0: + Funnel Analysis (daily)
 * v1.9: + Behavioral AI Engine (hourly), + cleanup (daily)
 */

require_once __DIR__ . '/micro-content-runner.php';
require_once __DIR__ . '/night-task-cron.php';
require_once __DIR__ . '/bubble-enhanced-cron.php';

use Glulando\Core\Database;

$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

$mode = $argv[1] ?? 'hourly';
$db = Database::getInstance();
echo "  Mode: {$mode}\n";

if ($mode === 'minutely') {
    processAutoReplyQueue($db);
    runSmartPushQueue();
    runHabitReminders();
}

if ($mode === 'hourly') {
    $activated = $db->execute(
        "UPDATE coaching_sessions cs JOIN bookings b ON b.id = cs.booking_id
         SET cs.status = 'active', cs.started_at = NOW()
         WHERE cs.status = 'scheduled' AND CONCAT(b.booked_date, ' ', b.booked_time_start) <= NOW()"
    );
    echo "  Sessions aktiviert: {$activated}\n";
    $reminders = $db->query(
        "SELECT b.id, b.booker_email, b.booker_name, b.booked_date, b.booked_time_start,
                b.booked_time_end, s.title as slot_title, s.meeting_url,
                s.reminder_hours_before, b.webapp_id
         FROM bookings b JOIN booking_slots s ON s.id = b.slot_id
         WHERE b.status = 'confirmed' AND b.reminder_sent = 0 AND s.reminder_hours_before > 0
           AND TIMESTAMPDIFF(HOUR, NOW(), CONCAT(b.booked_date, ' ', b.booked_time_start)) <= s.reminder_hours_before
           AND CONCAT(b.booked_date, ' ', b.booked_time_start) > NOW()"
    );
    foreach ($reminders as $r) {
        try {
            $mail = new \Glulando\Services\MailService();
            $mail->sendBookingReminder($r->booker_email, $r->booker_name, [
                'slot_title' => $r->slot_title, 'date' => date('d.m.Y', strtotime($r->booked_date)),
                'time' => $r->booked_time_start . ' - ' . $r->booked_time_end . ' Uhr',
                'meeting_url' => $r->meeting_url ?? '',
            ], (int)($r->reminder_hours_before ?? 24), (int)$r->webapp_id);
            $db->execute("UPDATE bookings SET reminder_sent = 1 WHERE id = ?", [$r->id]);
        } catch (\Throwable $e) { echo "  Erinnerung Fehler #{$r->id}: " . $e->getMessage() . "\n"; }
    }
    echo "  Erinnerungen: " . count($reminders) . "\n";
    publishScheduledPosts($db);
    processScheduledCalls($db);
    processAutoReplyQueue($db);
    runBehavioralEngine();
    runFunnelTrafficBilling();
    runSmartPushRetention($db);
    runMicroContent();
    runNightTasks();
}

if ($mode === 'daily') {
    $ended = $db->execute("UPDATE coaching_sessions cs JOIN bookings b ON b.id=cs.booking_id SET cs.status='completed',cs.ended_at=NOW() WHERE cs.status='active' AND b.booked_date<CURDATE()");
    echo "  Sessions beendet: {$ended}\n";
    $cb = $db->execute("UPDATE bookings SET status='completed' WHERE status='confirmed' AND booked_date<CURDATE()");
    echo "  Buchungen completed: {$cb}\n";
    checkFalAiBalance($db);
    cleanupTelephonyData($db);
    runFunnelAnalysis();
    $cleaned = $db->execute("DELETE FROM comment_auto_reply_queue WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY) AND status IN ('done','skipped','failed')");
    echo "  Auto-Reply Queue: {$cleaned} alte Eintraege\n";
    $bClean = $db->execute("DELETE FROM behavioral_notifications_sent WHERE sent_at < DATE_SUB(NOW(), INTERVAL 90 DAY)");
    echo "  Behavioral Cleanup: {$bClean} alte Eintraege\n";
    runSmartPushCleanup($db);
    scheduleMorningBriefings();
    $oldTasks = $db->execute("DELETE FROM agent_tasks WHERE status IN ('completed','failed') AND completed_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    echo "  Night-Task Cleanup: {$oldTasks} alte Eintraege\n";
    // v2.4: Bubble Enhanced Daily
    runHabitMissedCheckins();
    runVisionCleanup();
    runTestModeCleanup();
    runEscalationCleanup();
}

if ($mode === 'weekly') {
    syncStripePayoutFees($db);
    // v2.4: Weekly Reports generieren + Push
    runWeeklyReports();
}
echo "  Fertig.\n";

// ═══════════════════════════════════════════════════
// v2.2: SMART PUSH — Queue verarbeiten (minutely)
// ═══════════════════════════════════════════════════
function runSmartPushQueue(): void
{
    try {
        $stats = \Glulando\Services\SmartPushService::processPushQueue();
        if ($stats['sent'] > 0 || $stats['failed'] > 0) {
            echo "  SmartPush: {$stats['sent']} sent, {$stats['failed']} failed\n";
        }
    } catch (\Throwable $e) {
        echo "  SmartPush Error: " . $e->getMessage() . "\n";
    }
}

// ═══════════════════════════════════════════════════
// v2.2: SMART PUSH — Retention Checks (hourly)
// ═══════════════════════════════════════════════════
function runSmartPushRetention(Database $db): void
{
    $hour = (int)date('G');
    $push = new \Glulando\Services\SmartPushService();
    $webapps = $db->query("SELECT id, bubble_coach_name, name FROM webapps WHERE status = 'active'");
    $totalScheduled = 0;

    foreach ($webapps as $wa) {
        $coachName = $wa->bubble_coach_name ?: $wa->name ?: 'Coach';

        if ($hour >= 17 && $hour <= 18) {
            try {
                $atRisk = $db->query(
                    "SELECT u.id, g.current_streak FROM users u
                     JOIN gamification_balances g ON g.user_id = u.id AND g.webapp_id = ?
                     WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
                     AND u.role = 'member' AND g.current_streak >= 2
                     AND u.id NOT IN (
                         SELECT DISTINCT user_id FROM chat_messages
                         WHERE webapp_id = ? AND DATE(created_at) = CURDATE()
                     )
                     LIMIT 30",
                    [$wa->id, $wa->id, $wa->id]
                );
                foreach ($atRisk as $m) {
                    if ($push->scheduleStreakWarning($wa->id, $m->id, $coachName, $m->current_streak)) $totalScheduled++;
                }
            } catch (\Throwable $e) {}
        }

        if ($hour === 10) {
            foreach ([3, 7, 14] as $days) {
                try {
                    $inactive = $db->query(
                        "SELECT u.id FROM users u
                         WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
                         AND u.role = 'member' AND u.last_login_at IS NOT NULL
                         AND u.last_login_at < DATE_SUB(NOW(), INTERVAL ? DAY)
                         AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                         LIMIT 20",
                        [$wa->id, $days, $days + 1]
                    );
                    foreach ($inactive as $m) {
                        if ($push->scheduleInactivityNudge($wa->id, $m->id, $coachName, $days)) $totalScheduled++;
                    }
                } catch (\Throwable $e) {}
            }
        }

        try {
            $due = $db->query(
                "SELECT user_id, context_value FROM agent_context
                 WHERE webapp_id = ? AND context_key = 'deferred_task'
                 AND expires_at IS NOT NULL AND expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 65 MINUTE)",
                [$wa->id]
            );
            foreach ($due as $d) {
                $val = json_decode($d->context_value, true);
                if (!empty($val['task'])) {
                    if ($push->scheduleDeferredReminder($wa->id, $d->user_id, $coachName, $val['task'])) $totalScheduled++;
                }
            }
        } catch (\Throwable $e) {}
    }

    echo "  Retention: {$totalScheduled} Push scheduled\n";
}

// ═══════════════════════════════════════════════════
// v2.2: SMART PUSH — Cleanup (daily)
// ═══════════════════════════════════════════════════
function runSmartPushCleanup(Database $db): void
{
    $pq = $db->execute("DELETE FROM agent_push_queue WHERE status IN ('sent','expired','cancelled') AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    echo "  Push-Queue Cleanup: {$pq} Eintraege\n";
    try {
        $sc = \Glulando\Services\SessionContextService::cleanup();
        echo "  Session-Context Cleanup: {$sc} Eintraege\n";
    } catch (\Throwable $e) {
        echo "  Context Cleanup Error: " . $e->getMessage() . "\n";
    }
}

// ═══════════════════════════════════════════════════
// v2.1: FUNNEL TRAFFIC BILLING (hourly)
// ═══════════════════════════════════════════════════
function runFunnelTrafficBilling(): void
{
    try {
        $db = Database::getInstance();
        $col = $db->queryOne("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'funnels' AND COLUMN_NAME = 'billed_views'");
        if (!$col) {
            $db->execute("ALTER TABLE funnels ADD COLUMN billed_views INT DEFAULT 0 AFTER total_views");
        }
        $svc = new \Glulando\Services\FunnelCreditService();
        $results = $svc->billTraffic();
        $billed = 0; $paused = 0;
        foreach ($results as $r) {
            if ($r['action'] === 'billed') $billed++;
            if ($r['action'] === 'paused') $paused++;
        }
        echo "  Traffic-Billing: {$billed} abgerechnet, {$paused} pausiert\n";
    } catch (\Throwable $e) {
        echo "  Traffic-Billing Error: " . $e->getMessage() . "\n";
    }
}

// ═══════════════════════════════════════════════════
// v2.0: FUNNEL ANALYSIS (daily)
// ═══════════════════════════════════════════════════
function runFunnelAnalysis(): void
{
    try {
        $svc = new \Glulando\Services\FunnelAnalysisCronService();
        $stats = $svc->run();
        echo "  Funnel-Analyse: {$stats['analyzed']} analysiert, {$stats['pushed']} Alerts, {$stats['failed']} Fehler\n";
    } catch (\Throwable $e) {
        echo "  Funnel-Analyse Error: " . $e->getMessage() . "\n";
    }
}

// ═══════════════════════════════════════════════════
// v1.9: BEHAVIORAL AI ENGINE
// ═══════════════════════════════════════════════════
function runBehavioralEngine(): void
{
    try {
        $engine = new \Glulando\Services\BehavioralEngineService();
        $stats = $engine->run();
        echo "  Behavioral: {$stats['sent']} sent, {$stats['skipped']} skip, {$stats['failed']} fail\n";
    } catch (\Throwable $e) {
        echo "  Behavioral Error: " . $e->getMessage() . "\n";
    }
}

// ═══════════════════════════════════════════════════
// v1.8: AUTO-REPLY
// ═══════════════════════════════════════════════════
function processAutoReplyQueue(Database $db): void
{
    $pending = $db->query(
        "SELECT q.*, c.content as comment_content, c.post_id, c.user_id as comment_user_id,
                u.name as author_name, u.first_name as author_first_name,
                p.content as post_content
         FROM comment_auto_reply_queue q
         JOIN comments c ON c.id = q.comment_id
         JOIN users u ON u.id = c.user_id
         JOIN posts p ON p.id = c.post_id
         WHERE q.status = 'pending' AND q.created_at <= DATE_SUB(NOW(), INTERVAL 45 SECOND)
         ORDER BY q.created_at ASC LIMIT 10"
    );
    if (empty($pending)) { echo "  Auto-Reply: Keine\n"; return; }

    $ok = 0; $skip = 0; $fail = 0;
    foreach ($pending as $item) {
        $db->execute("UPDATE comment_auto_reply_queue SET status = 'processing' WHERE id = ? AND status = 'pending'", [$item->id]);
        try {
            $isPaid = \Glulando\Services\SpaceCreditHelper::isPaidSpace((int)$item->post_id);
            $credits = null;
            if (!$isPaid) {
                $credits = new \Glulando\Services\CreditService();
                $cost = $credits->getCost('community_ai_comment', $item->webapp_id) ?: 1;
                if (!$credits->webappHasCredits($item->webapp_id, $cost)) {
                    $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                    $skip++; continue;
                }
            }

            $displayName = $item->author_first_name ?: $item->author_name;
            $reply = \Glulando\Controllers\CommunityAiController::buildAiReply(
                $item->webapp_id, (int)$item->post_id, $item->post_content,
                $item->comment_content, $displayName, (int)$item->comment_user_id
            );
            if (!$reply) {
                $db->execute("UPDATE comment_auto_reply_queue SET status = 'failed', processed_at = NOW() WHERE id = ?", [$item->id]);
                $fail++; continue;
            }

            $adminId = \Glulando\Controllers\CommunityAiController::getAdminId($item->webapp_id);
            if (!$adminId) {
                $db->execute("UPDATE comment_auto_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                $skip++; continue;
            }

            $db->insert("INSERT INTO comments (post_id, user_id, parent_id, content, created_at) VALUES (?, ?, ?, ?, NOW())",
                [$item->post_id, $adminId, $item->comment_id, $reply]
            );
            $db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$item->post_id]);

            if (!$isPaid && $credits) {
                $credits->deductWebapp($item->webapp_id, 'community_ai_comment', "Auto-Reply #{$item->comment_id}");
            }

            $db->execute("UPDATE comment_auto_reply_queue SET status = 'done', processed_at = NOW() WHERE id = ?", [$item->id]);
            $ok++;
            echo "  Auto-Reply #{$item->id}: OK" . ($isPaid ? ' (paid)' : '') . "\n";
        } catch (\Throwable $e) {
            $db->execute("UPDATE comment_auto_reply_queue SET status = 'failed', processed_at = NOW() WHERE id = ?", [$item->id]);
            $fail++;
            echo "  Auto-Reply #{$item->id}: " . $e->getMessage() . "\n";
        }
        usleep(300000);
    }
    echo "  Auto-Reply: {$ok} ok, {$skip} skip, {$fail} fail\n";
}

function publishScheduledPosts(Database $db): void
{
    $pending = $db->query("SELECT * FROM scheduled_posts WHERE status = 'scheduled' AND scheduled_at <= NOW() ORDER BY scheduled_at ASC LIMIT 50");
    if (empty($pending)) { echo "  Scheduled Posts: Keine\n"; return; }
    $published = 0;
    foreach ($pending as $sp) {
        try {
            $postId = $db->insert("INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, ?, ?, 0, 0, 0, NOW())", [$sp->webapp_id, $sp->user_id, $sp->content, $sp->media_url, $sp->media_type]);
            $db->execute("UPDATE scheduled_posts SET status = 'published', published_post_id = ? WHERE id = ?", [$postId, $sp->id]);
            $published++;
        } catch (\Throwable $e) {
            $db->execute("UPDATE scheduled_posts SET status = 'failed' WHERE id = ?", [$sp->id]);
        }
    }
    echo "  Scheduled Posts: {$published} veroeffentlicht\n";
}

function processScheduledCalls(Database $db): void
{
    $pEnabled = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key`='telephony_enabled'");
    if (!$pEnabled || $pEnabled->value !== 'true') { echo "  Telefonie: nicht aktiv\n"; return; }
    $pProvider = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key`='telephony_provider'");
    $pKeyEnc   = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key`='telephony_api_key_enc'");
    $provider  = $pProvider->value ?? ''; $apiKey = !empty($pKeyEnc->value) ? base64_decode($pKeyEnc->value) : '';
    if (empty($provider) || empty($apiKey)) { echo "  Telefonie: Kein Provider/Key\n"; return; }
    $pending = $db->query("SELECT sc.* FROM telephony_scheduled_calls sc WHERE sc.status = 'pending' AND sc.scheduled_at <= NOW() AND sc.retry_count < 3 ORDER BY sc.scheduled_at ASC LIMIT 20");
    if (empty($pending)) { echo "  Telefonie: Keine pending Calls\n"; return; }
    $adapter = match($provider) { 'retell'=>new \Glulando\Services\Adapters\RetellAdapter($apiKey), 'vapi'=>new \Glulando\Services\Adapters\VapiAdapter($apiKey), 'bland'=>new \Glulando\Services\Adapters\BlandAdapter($apiKey), default=>null };
    if (!$adapter) { echo "  Telefonie: Unbekannter Provider\n"; return; }
    $processed = 0; $failed = 0;
    foreach ($pending as $call) {
        $consentType = match($call->call_type) { 'reminder'=>'outbound_reminder', 'followup','webinar_followup'=>'outbound_followup', 'sales','lead_qualify'=>'outbound_sales', 'accountability'=>'outbound_accountability', default=>'outbound_followup' };
        $consent = $db->queryOne("SELECT id FROM telephony_consents WHERE user_id=? AND webapp_id=? AND consent_type=? AND granted=1 AND revoked_at IS NULL", [$call->user_id, $call->webapp_id, $consentType]);
        if (!$consent) { $db->execute("UPDATE telephony_scheduled_calls SET status='no_consent' WHERE id=?", [$call->id]); continue; }
        try {
            $credits = new \Glulando\Services\CreditService(); $balance = $credits->getBalance($call->user_id, $call->webapp_id);
            if ($balance < 5) { $db->execute("UPDATE telephony_scheduled_calls SET status='failed',retry_count=retry_count+1 WHERE id=?", [$call->id]); $failed++; continue; }
            $result = $adapter->createCall(['to_number'=>$call->phone_number,'context'=>$call->script_prompt??'','purpose'=>$call->call_type]);
            $db->execute("INSERT INTO telephony_calls (webapp_id,user_id,call_id,to_number,purpose,status,credits_used,provider,direction,call_type,consent_verified,created_at) VALUES (?,?,?,?,?,'initiated',5,?,'outbound',?,1,NOW())", [$call->webapp_id,$call->user_id,$result['call_id']??'',$call->phone_number,$call->call_type,$provider,$call->call_type]);
            $credits->deduct($call->user_id, $call->webapp_id, 5, 'phone_scheduled', "Scheduled: {$call->call_type}");
            $db->execute("UPDATE telephony_scheduled_calls SET status='executed' WHERE id=?", [$call->id]); $processed++;
        } catch (\Throwable $e) { $db->execute("UPDATE telephony_scheduled_calls SET retry_count=retry_count+1 WHERE id=?", [$call->id]); $failed++; }
        usleep(500000);
    }
    $db->execute("UPDATE telephony_scheduled_calls SET status='failed' WHERE status='pending' AND retry_count>=3");
    echo "  Telefonie: {$processed} ok, {$failed} failed\n";
}

function cleanupTelephonyData(Database $db): void
{
    $rec = $db->execute("UPDATE telephony_calls SET recording_url=NULL WHERE recording_url IS NOT NULL AND created_at<DATE_SUB(NOW(),INTERVAL 30 DAY)");
    echo "  DSGVO: {$rec} Recordings\n";
    $tr = $db->execute("UPDATE telephony_calls SET transcript=NULL WHERE transcript IS NOT NULL AND created_at<DATE_SUB(NOW(),INTERVAL 90 DAY)");
    echo "  DSGVO: {$tr} Transkripte\n";
    $revoked = $db->query("SELECT DISTINCT user_id,webapp_id FROM telephony_consents WHERE consent_type IN ('call_recording','call_transcript') AND revoked_at IS NOT NULL AND revoked_at>DATE_SUB(NOW(),INTERVAL 1 DAY)");
    foreach ($revoked as $r) { $db->execute("UPDATE telephony_calls SET recording_url=NULL,transcript=NULL WHERE user_id=? AND webapp_id=?", [$r->user_id, $r->webapp_id]); }
    echo "  DSGVO: " . count($revoked) . " widerrufen\n";
}

function syncStripePayoutFees(Database $db): void {
    $pending = $db->query("SELECT id,stripe_payout_id,amount_cents,lexoffice_status FROM stripe_payouts WHERE fee_cents=0 AND status='paid' ORDER BY created_at DESC LIMIT 20");
    if (empty($pending)) { echo "  Stripe: Keine\n"; return; }
    $row = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key`='stripe_secret_key'");
    $sk = $row->value ?? (getenv('STRIPE_SECRET_KEY') ?: '');
    if (empty($sk)) { echo "  Stripe: Kein Key\n"; return; }
    foreach ($pending as $p) {
        $fees = fetchPayoutFees($sk, $p->stripe_payout_id); if ($fees === null) continue;
        $net = $p->amount_cents - $fees;
        $db->execute("UPDATE stripe_payouts SET fee_cents=?,net_cents=?,updated_at=NOW() WHERE id=?", [$fees,$net,$p->id]);
        if ($p->lexoffice_status === 'pending' && $fees > 0) createLexofficeBelege($db, $p, $fees, $net);
        usleep(200000);
    }
}

function fetchPayoutFees(string $sk, string $pid): ?int {
    $total=0;$more=true;$after='';
    while($more){$url="https://api.stripe.com/v1/balance_transactions?payout={$pid}&limit=100";if($after)$url.="&starting_after={$after}";$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>["Authorization: Bearer {$sk}"],CURLOPT_TIMEOUT=>30]);$b=curl_exec($ch);$c=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);if($c!==200)return null;$d=json_decode($b,true);if(!isset($d['data']))return null;foreach($d['data'] as $t){$total+=abs((int)($t['fee']??0));$after=$t['id'];}$more=$d['has_more']??false;}
    return $total;
}

function createLexofficeBelege(Database $db, object $p, int $fees, int $net): void {
    try{$lex=new \Glulando\Services\LexofficeService();if(!$lex->isConfigured())return;$r=$lex->createPayoutVouchers(['stripe_payout_id'=>$p->stripe_payout_id,'amount_cents'=>$p->amount_cents,'fee_cents'=>$fees,'net_cents'=>$net,'arrival_date'=>$p->arrival_date??date('Y-m-d')]);if($r&&$r['status']==='created'){$db->execute("UPDATE stripe_payouts SET lexoffice_voucher_id=?,lexoffice_status='created' WHERE id=?",[json_encode($r),$p->id]);}}catch(\Throwable $e){echo "  lexoffice: ".$e->getMessage()."\n";}
}

function checkFalAiBalance(Database $db): void {
    $k=$_ENV['FAL_API_KEY']??'';if(empty($k)){echo "  fal.ai: kein Key\n";return;}
    $ch=curl_init('https://fal.run/fal-ai/billing/balance');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>["Authorization: Key {$k}"],CURLOPT_TIMEOUT=>10]);$r=curl_exec($ch);$c=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if($c!==200){echo "  fal.ai: HTTP {$c}\n";return;}$d=json_decode($r,true);$bal=(float)($d['balance']??0);$thr=(float)($_ENV['FAL_BALANCE_THRESHOLD']??50);echo "  fal.ai: \${$bal}\n";
    if($bal<$thr){try{$m=new \Glulando\Services\MailService();$m->sendRaw($_ENV['SUPERADMIN_EMAIL']??'michael@glulando.de','SuperAdmin','fal.ai Guthaben niedrig',"<p>Aktuell: \${$bal} (Schwelle: \${$thr})</p>");}catch(\Throwable $e){}}
}
