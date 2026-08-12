<?php
/**
 * glulando.de — Cron Runner v7.8
 * v7.8 12.08.2026: runPerformanceLearning() aus dem WEEKLY-Lauf entfernt
 *      (Aufruf auskommentiert, Funktion bleibt fuer spaetere Reaktivierung).
 *      Grund: Der Service war faktisch tot und warf bei jedem Weekly-Lauf
 *      einen SQL-Fehler ins Log:
 *        1) PerformanceLearningService::learnFromCourses/Webinars/Funnels/Vsls
 *           selektieren nicht-aggregierte Spalten (structure_types,
 *           content_pitch_ratio, cta_reveal_minute, funnel_step_count) bei
 *           GROUP BY niche, structure_signature -> Fehler 1055 unter
 *           sql_mode=only_full_group_by.
 *        2) Die Datenquelle content_performance hat 0 Zeilen — es gibt nichts
 *           zu lernen.
 *        3) indexLearning() ruft QdrantService auf; diese Klasse existiert im
 *           Repo nicht mehr (RAG laeuft auf MySQL-Vektorsuche). Jeder
 *           Index-Versuch scheiterte still im catch.
 *      Reaktivierung: erst wenn content_performance befuellt wird UND die
 *      Indexierung auf RagService/EmbeddingService umgestellt ist. Dann
 *      zusaetzlich die GROUP-BY-Queries mit ANY_VALUE() korrigieren.
 * v7.7 06.08.2026: + runWorkshopFunnel() (minutely) — verarbeitet die
 *      persoenlichen Zeitachsen des Workshop-Funnels (wsf_run_steps).
 *      MUSS minutely laufen: die Sequenz enthaelt Schritte mit Minuten-
 *      Aufloesung (T-10 Min "Startet gleich", T+50 Min CTA-Einblendung am
 *      angepinnten Post). Bei stuendlichem Lauf waeren diese wertlos.
 *      Logik im Service (WsfRunnerService::processDue): atomarer Claim je
 *      Schritt, Watch-Gate (min/max_watch_pct), Stale-Schutz von 12h damit
 *      nach einem Cron-Ausfall nicht die ganze Sequenz auf einmal feuert.
 *      File-Lock im Runner-File. HTTP-Fallback: WsfRunnerController::cron.
 * v7.6 30.07.2026: + runMemberEngagement() (daily) — MemberEngagementService
 *      + member-engagement-cron.php waren seit Bau NIE im Cron verdrahtet
 *      (weder required noch aufgerufen) -> member_engagement_log blieb leer,
 *      es ging nie ein Reaktivierungs-Push raus. Zusaetzlich hatte der Service
 *      3 Bugs (users.webapp_id/users.active existieren nicht, sendToUser()
 *      liefert array statt bool) -> in MemberEngagementService v3.1 gefixt.
 *      Segmentiert Member (welcome/reactivation/nudge/course_reminder/
 *      appreciation) und sendet hardcoded Push-Templates. Schutz im Service:
 *      3 Tage Cooldown pro Member, max. 15% der Member pro Tenant/Tag,
 *      max. 2000 pro Lauf. Keine KI-Kosten.
 *      Manueller Testlauf weiterhin via src/cron/engagement-daily.php
 *      (eigener File-Lock, KEIN eigener Crontab-Eintrag noetig).
 * v7.5 20.07.2026: + runDiaryReminders() (minutely, feuert nur 19:00-19:04) —
 *      Abend-Push an Member mit aktivem Streak, die heute noch keinen
 *      Tagebuch-Check-in haben (Streak-Retention). Logik/Lock im
 *      diary-reminder-runner.php, tages-idempotent via diary_reminders_sent.
 * v7.4 16.07.2026: + runEspBridgeQueue() (minutely) — verarbeitet die
 *      esp_queue (Lead-Events aus DM Champ o.a.) und schiebt Kontakte ins
 *      E-Mail-Tool des Tenants (Mailjet/Brevo/Quentn/GetResponse/Webhook).
 *      Backend (routes-esp.php / EspBridgeController / EspAdapter) existierte
 *      seit 13.07., der Worker wurde aber nie im Cron aufgerufen -> Queue blieb
 *      liegen. Muss minutely laufen (zeitnahe Zustellung + Backoff).
 * v7.3 16.07.2026: + runWebinarSequences() (minutely) — versendet die
 *      anpassbare Follow-up-Mail-Sequenz nach DOI/Termin
 *      (WebinarSequenceService::sendDueSequenceMails, definiert in
 *      content-push-runner.php). Der Service war gebaut, wurde aber nie im
 *      Cron aufgerufen -> die im SuperAdmin-Editor konfigurierten Sequenz-Mails
 *      gingen nie raus. Muss minutely laufen, damit die pro-Mail gesetzten
 *      Offsets (Min/Std/Tage nach Anker) zeitgenau greifen. Dedup + 48h-Fenster
 *      liegen im Service.
 * v7.2 04.07.2026: + runScheduledPushes() (minutely) — verarbeitet geplante
 *      Admin-Pushes (push_scheduled): Einzel-Planung, Launch-Sequenzen, A/B.
 *      File-Lock + Atomic Claim + Tageslimit-Gate zur Sendezeit + Quiet-Hours.
 * v7.1 13.06.2026: + runBulkMailCampaigns() (hourly) — verarbeitet geplante/
 *      wiederkehrende Rundmail-Kampagnen (bulk_mail_campaigns) batchweise.
 *      Reaktivierung an alle / Werbung nur an Newsletter-Opt-in (Filter im
 *      BulkMailService). Sofort-Versand laeuft direkt im Controller, der Cron
 *      uebernimmt geplante + grosse (mehrteilige) + wiederkehrende Kampagnen.
 * v7.0 30.05.2026: + runWpPluginPromote() (daily) — KI-Experten bewerben
 *      freigeschaltete WP-Plugins (promote_enabled=1, Startdatum erreicht)
 *      als DRAFTS in den erlaubten Communities (promote_webapp_ids).
 *      Admin gibt frei. Pro Plugin max. 1 Lauf/7 Tage. Default alles aus.
 * v6.9 25.05.2026: + runEmailSequenceQueue() (hourly) + runEmailSequenceTriggers()
 *      (daily) — EmailSequenceService war gebaut, aber nie im Cron verdrahtet.
 *      Aktiviert die Willkommens-Serie (registration) fuer neue Member/SEO-Leads.
 *      Auto-Stopp bei Engagement via condition_check=still_inactive im Service.
 * v6.8 23.05.2026: + runSeoAutoPilot() (daily) — Voll-Auto SEO-Leadgen:
 *      DataForSEO-Keyword-Discovery + Gemini-Generierung + Auto-Publish.
 *      Sicherungen im SeoAutoPilotService (Not-Aus seo_autopilot_enabled,
 *      Tageslimit, Fokus-Silos, Publish-Schalter, File-Lock). Default aus.
 * v6.7 21.05.2026: + runExpertPostReplies() (minutely) — KI-Experten
 *      beantworten Member-POSTS. Schliesst Luecke: bisher reagierte nur die
 *      comment_auto_reply_queue (Kommentare), Member-Posts (z.B. "Wie fange
 *      ich mit Yoga an?") blieben unbeantwortet, weil
 *      FakeMemberExpertReplyService::handleExpertReplies() nirgends im Cron
 *      aufgerufen wurde. Betraf alle Kaeufer-Communities.
 * v6.6 16.05.2026: + runSpaceAutoPost() (hourly) — KI-Posts pro Space
 *      via SpaceAutoPostService::cronRun(). Wird je Space anhand
 *      autopost_frequency (1-7/Woche) faellig, postet themenspezifisch
 *      mit korrekter space_id. Admin-UI: 🤖-Button pro Space-Card
 *      (admin-spaces-autopost-patch.js, schon in scripts.json).
 * v6.5 16.05.2026: + runDsgvoAutoDelete() (daily) — automatische
 *      Datenloeschung nach 7-Tage-Cooling-Off (DSGVO Art. 17).
 *      Ersetzt manuelle SuperAdmin-Bearbeitung. Verwendet
 *      Glulando\Services\DsgvoAutoDeleteService::executePending().
 * v6.4 15.05.2026: RACE-CONDITION-FIX in publishScheduledPosts.
 *      Problem (Bug 14.05.2026): scheduled_post 82 wurde 2x als Post 1323+1324
 *      veroeffentlicht, weil minutely+hourly Cron parallel/ueberlappend liefen.
 *      Alter Code: SELECT(scheduled) -> INSERT(posts) -> UPDATE(status=published).
 *      Zeitfenster zwischen SELECT und UPDATE -> zweiter Worker sieht Post noch
 *      als 'scheduled' und publiziert ihn ein zweites Mal.
 *      Fix: 1) File-Lock (flock) verhindert Parallel-Ausfuehrung der Funktion,
 *           2) Atomic Claim: UPDATE status='published' WHERE id=? AND status='scheduled'
 *              VOR dem INSERT — affected_rows=0 -> Race verloren, skip.
 *      Defense-in-Depth: selbst wenn Lock versagt, faengt der Claim das Duplikat.
 * v6.3 11.05.2026: publishScheduledPosts uebernimmt is_ai_generated,
 *      fake_member_id, display_name_override, avatar_url_override aus
 *      scheduled_posts (fuer 🤖-KI-Badge im Feed). Welcome-Posts der
 *      ContentCalendar-Seeding-Funktion (seeding_source='signup_30day_seed_welcome')
 *      werden automatisch 7 Tage gepinnt (is_pinned=1 + boost_until=NOW+7d).
 * v6.2: + runEventReminders() (minutely) — Push-Erinnerungen an Event-RSVPs (60min/15min/start)
 * v6.1: publishScheduledPosts normalisiert media_type (NULL -> 'none') + error_log im Fehlerfall
 * v6.0: + runAiLabelBackfill() (minutely) — EU AI Act Art.50 Selbstheilung
 * v5.9: + runCatalogEnrichment() (minutely) — Auto-Sync product_catalog mit KI-Feldern
 * v5.8: + runChallengeEvaluation() (hourly) — Auto-Auswertung community_challenges + Punktevergabe
 * v5.7: publishScheduledPosts nutzt buildPublishMetadata (CTA-URL + Scarcity)
 *         + externer CTA-Link ueberschreibt interne Verknuepfung beim Auto-Publish
 * v5.6: publishScheduledPosts liefert Scarcity-Metadata + sendet Push an Members
 * v5.5: publishScheduledPosts jetzt auch minutely
 * v5.4: + SupportAiQueue (minutely)
 * v5.3: + BuySignalScanner + SalesReply Queue (minutely)
 * v5.2: + ApiAutoApplyService (daily)
 * v5.1: + ApiBudgetTracker (daily)
 * v5.0: + API-Suggestions Spike-Check (hourly)
 * v4.9: + API-Suggestions Scan (daily)
 * v4.8: + GroupInvite Follow-Ups (hourly)
 * v4.7: + SalesChatRoom Follow-Ups (minutely)
 * v4.6: + ProactiveSalesPosts (hourly)
 * v4.5: + SpaceSeeding (minutely)
 * v4.4: + GC-Lifecycle (minutely)
 * v4.3: + GC-Autopilot (daily)
 * v4.2: + CourseEngagement (hourly)
 * v4.1: + SalesSignalDetector (minutely)
 * v4.0: + CourseGenerationQueue (minutely)
 */

require_once __DIR__ . '/../../vendor/autoload.php';

require_once __DIR__ . '/micro-content-runner.php';
require_once __DIR__ . '/night-task-cron.php';
require_once __DIR__ . '/bubble-enhanced-cron.php';
require_once __DIR__ . '/space-autoreply-post-runner.php';
require_once __DIR__ . '/space-seeding-runner.php';
require_once __DIR__ . '/content-push-runner.php';
require_once __DIR__ . '/autoreply-queue-v3.php';
require_once __DIR__ . '/course-queue-runner.php';
require_once __DIR__ . '/sales-signal-runner.php';
require_once __DIR__ . '/course-engagement-runner.php';
require_once __DIR__ . '/gc-autopilot-runner.php';
require_once __DIR__ . '/group-invite-runner.php';
require_once __DIR__ . '/buy-signal-runner.php';
require_once __DIR__ . '/support-ai-cron.php';
require_once __DIR__ . '/challenge-evaluator-runner.php';
require_once __DIR__ . '/catalog-enrich-runner.php';
require_once __DIR__ . '/ai-label-backfill.php';
require_once __DIR__ . '/dsgvo-auto-delete-runner.php';
require_once __DIR__ . '/space-autopost-runner.php';
require_once __DIR__ . '/expert-post-reply-runner.php';
require_once __DIR__ . '/seo-autopilot-runner.php';
require_once __DIR__ . '/email-sequence-runner.php';
require_once __DIR__ . '/wp-plugin-promote-runner.php';
require_once __DIR__ . '/bulk-mail-runner.php';
require_once __DIR__ . '/push-schedule-runner.php';
require_once __DIR__ . '/esp-worker-runner.php';
require_once __DIR__ . '/diary-reminder-runner.php';
require_once __DIR__ . '/member-engagement-cron.php';
require_once __DIR__ . '/wsf-runner.php'; // v7.7 Workshop-Funnel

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
    processAutoReplyQueueV3($db);
    runSpaceAutoReplyPosts();
    runSmartPushQueue();
    runHabitReminders();
    runDiaryReminders();
    runScheduledMessages();
    runFakeMemberActivity();
    runExpertPostReplies();
    runSpaceSeeding();
    runGcReminders();
    runCourseGenerationQueue();
    runSalesSignalDetector();
    runGcLifecycle();
    runBuySignalScanner();
    runSupportAiQueue();
    runCatalogEnrichment();
    runAiLabelBackfill();
    runEventReminders();
    runScheduledPushes();
    runWebinarSequences();
    runEspBridgeQueue();
    runWorkshopFunnel();
    publishScheduledPosts($db);
}

if ($mode === 'hourly') {
    $activated = $db->execute("UPDATE coaching_sessions cs JOIN bookings b ON b.id = cs.booking_id SET cs.status = 'active', cs.started_at = NOW() WHERE cs.status = 'scheduled' AND CONCAT(b.booked_date, ' ', b.booked_time_start) <= NOW()");
    echo "  Sessions aktiviert: {$activated}\n";
    $reminders = $db->query("SELECT b.id, b.booker_email, b.booker_name, b.booked_date, b.booked_time_start, b.booked_time_end, s.title as slot_title, s.meeting_url, s.reminder_hours_before, b.webapp_id FROM bookings b JOIN booking_slots s ON s.id = b.slot_id WHERE b.status = 'confirmed' AND b.reminder_sent = 0 AND s.reminder_hours_before > 0 AND TIMESTAMPDIFF(HOUR, NOW(), CONCAT(b.booked_date, ' ', b.booked_time_start)) <= s.reminder_hours_before AND CONCAT(b.booked_date, ' ', b.booked_time_start) > NOW()");
    foreach ($reminders as $r) { try { $mail = new \Glulando\Services\MailService(); $mail->sendBookingReminder($r->booker_email, $r->booker_name, ['slot_title' => $r->slot_title, 'date' => date('d.m.Y', strtotime($r->booked_date)), 'time' => $r->booked_time_start . ' - ' . $r->booked_time_end . ' Uhr', 'meeting_url' => $r->meeting_url ?? ''], (int)($r->reminder_hours_before ?? 24), (int)$r->webapp_id); $db->execute("UPDATE bookings SET reminder_sent = 1 WHERE id = ?", [$r->id]); } catch (\Throwable $e) { echo "  Erinnerung Fehler #{$r->id}: " . $e->getMessage() . "\n"; } }
    echo "  Erinnerungen: " . count($reminders) . "\n";
    publishScheduledPosts($db);
    processScheduledCalls($db);
    processAutoReplyQueueV3($db);
    runSpaceAutoReplyPosts();
    runBehavioralEngine();
    runFunnelTrafficBilling();
    runDeferredReminders($db);
    runMicroContent();
    runNightTasks();
    runContentNotifications();
    runWebinarReminders();
    runCommunityAutoPost();
    runSpaceAutoPost();
    runChallengeEvaluation();
    runFakeMemberMaintenance();
    runReferralFraudCheck();
    runAccountabilityPartner();
    runCourseEngagement();
    runProactiveSalesPosts();
    runGroupInviteFollowUps();
    runApiSpikeCheck();
    runEmailSequenceQueue();
    runBulkMailCampaigns();
}

if ($mode === 'daily') {
    $ended = $db->execute("UPDATE coaching_sessions cs JOIN bookings b ON b.id=cs.booking_id SET cs.status='completed',cs.ended_at=NOW() WHERE cs.status='active' AND b.booked_date<CURDATE()");
    echo "  Sessions beendet: {$ended}\n";
    $cb = $db->execute("UPDATE bookings SET status='completed' WHERE status='confirmed' AND booked_date<CURDATE()");
    echo "  Buchungen completed: {$cb}\n";
    checkFalAiBalance($db);
    cleanupTelephonyData($db);
    runFunnelAnalysis();
    runContentRecommendations();
    runContentMetricsCollector();
    runGcAutopilot();
    runApiSuggestionsScan();
    runApiBudgetTracker();
    runApiAutoApply();
    runDsgvoAutoDelete();
    runSeoAutoPilot();
    runEmailSequenceTriggers();
    runWpPluginPromote();
    runMemberEngagement();
    $cleaned = $db->execute("DELETE FROM comment_auto_reply_queue WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY) AND status IN ('done','skipped','failed')");
    echo "  Auto-Reply Queue: {$cleaned} alte Eintraege\n";
    $bClean = $db->execute("DELETE FROM behavioral_notifications_sent WHERE sent_at < DATE_SUB(NOW(), INTERVAL 90 DAY)");
    echo "  Behavioral Cleanup: {$bClean} alte Eintraege\n";
    runSmartPushCleanup($db);
    scheduleMorningBriefings();
    $oldTasks = $db->execute("DELETE FROM agent_tasks WHERE status IN ('completed','failed') AND completed_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    echo "  Night-Task Cleanup: {$oldTasks} alte Eintraege\n";
    runHabitMissedCheckins(); runVisionCleanup(); runTestModeCleanup(); runEscalationCleanup(); runSemanticCacheCleanup(); runAnalyticsCleanup(); runGuardLogCleanup(); runTokenBudgetCleanup(); runScheduledMessagesCleanup();
    $fmClean = $db->execute("DELETE FROM fake_member_activities WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    if ($fmClean) echo "  FakeMember Cleanup: {$fmClean} alte Eintraege\n";
    $gcClean = $db->execute("DELETE FROM group_coaching_reminders WHERE status IN ('sent','failed') AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    if ($gcClean) echo "  GC-Reminder Cleanup: {$gcClean} alte Eintraege\n";
    $cqClean = $db->execute("DELETE FROM course_generation_queue WHERE status IN ('done','failed') AND finished_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    if ($cqClean) echo "  CourseQueue Cleanup: {$cqClean} alte Eintraege\n";
    $ssClean = $db->execute("DELETE FROM course_interest_signals WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)");
    if ($ssClean) echo "  SalesSignal Cleanup: {$ssClean} alte Eintraege\n";
    $srClean = $db->execute("DELETE FROM sales_reply_queue WHERE created_at < DATE_SUB(NOW(), INTERVAL 14 DAY) AND status IN ('done','skipped','failed')");
    if ($srClean) echo "  SalesReply Queue Cleanup: {$srClean} alte Eintraege\n";
    $scClean = $db->execute("DELETE FROM sales_reply_conversions WHERE created_at < DATE_SUB(NOW(), INTERVAL 180 DAY) AND purchased_at IS NULL AND clicked_at IS NULL");
    if ($scClean) echo "  SalesConversion Cleanup: {$scClean} alte Eintraege\n";
    $apiClean = $db->execute("UPDATE api_suggestions SET status='expired' WHERE status='pending' AND created_at < DATE_SUB(NOW(), INTERVAL 60 DAY)");
    if ($apiClean) echo "  API-Suggestions Expire: {$apiClean} Eintraege\n";
    $qfClean = $db->execute("DELETE FROM ai_quality_feedback WHERE created_at < DATE_SUB(NOW(), INTERVAL 180 DAY)");
    if ($qfClean) echo "  Quality-Feedback Cleanup: {$qfClean} Eintraege\n";
    $bgClean = $db->execute("DELETE FROM api_budget_tracking WHERE period_month < DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 12 MONTH), '%Y-%m')");
    if ($bgClean) echo "  Budget-Snapshots Cleanup: {$bgClean} Eintraege\n";
    $erClean = $db->execute("DELETE FROM event_reminders_sent WHERE sent_at < DATE_SUB(NOW(), INTERVAL 60 DAY)");
    if ($erClean) echo "  Event-Reminder Cleanup: {$erClean} alte Eintraege\n";
    $bmClean = $db->execute("DELETE r FROM bulk_mail_recipients r JOIN bulk_mail_campaigns c ON c.id = r.campaign_id WHERE c.status = 'sent' AND c.finished_at < DATE_SUB(NOW(), INTERVAL 90 DAY)");
    if ($bmClean) echo "  BulkMail Cleanup: {$bmClean} alte Empfaenger-Logs\n";
    $psClean = $db->execute("DELETE FROM push_scheduled WHERE status IN ('sent','failed','cancelled') AND send_at < DATE_SUB(NOW(), INTERVAL 60 DAY)");
    if ($psClean) echo "  Push-Schedule Cleanup: {$psClean} alte Eintraege\n";
    $drClean = $db->execute("DELETE FROM diary_reminders_sent WHERE sent_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY)");
    if ($drClean) echo "  Diary-Reminder Cleanup: {$drClean} alte Eintraege\n";
    $wsfClean = $db->execute("DELETE rs FROM wsf_run_steps rs JOIN wsf_runs r ON r.id = rs.run_id WHERE r.status IN ('done','cancelled') AND r.updated_at < DATE_SUB(NOW(), INTERVAL 180 DAY)");
    if ($wsfClean) echo "  Workshop-Funnel Cleanup: {$wsfClean} alte Schritte\n";
    runSalesChatCleanup();
    cleanupGroupInvitations();
}

// v7.8: runPerformanceLearning() bewusst NICHT mehr aufgerufen — siehe Changelog oben.
if ($mode === 'weekly') { syncStripePayoutFees($db); runWeeklyReports(); }
echo "  Fertig.\n";

// ═══ Funktionen ═══
function runApiSuggestionsScan(): void { try { $svc = new \Glulando\Services\ApiAlternativeEngine(); $stats = $svc->runForAll(); echo "  API-Suggestions: {$stats['webapps_scanned']} gescannt, {$stats['suggestions_created']} neue Vorschlaege, {$stats['errors']} Fehler\n"; } catch (\Throwable $e) { echo "  API-Suggestions Error: " . $e->getMessage() . "\n"; } }
function runApiSpikeCheck(): void { $hour = (int)date('G'); if ($hour < 8 || $hour > 22) return; try { $svc = new \Glulando\Services\ApiAlternativeEngine(); $stats = $svc->checkSpikes(); if ($stats['spikes_triggered'] > 0) echo "  API-Spike-Check: {$stats['spikes_triggered']} neue Vorschlaege von {$stats['scanned']} gescannten Tenants\n"; } catch (\Throwable $e) { echo "  API-Spike-Check Error: " . $e->getMessage() . "\n"; } }
function runApiBudgetTracker(): void { try { $svc = new \Glulando\Services\ApiBudgetTracker(); $stats = $svc->runForAll(); echo "  Budget-Tracker: {$stats['webapps']} Tenants, {$stats['updated']} Snapshots, {$stats['alerted']} Alerts, {$stats['errors']} Fehler\n"; } catch (\Throwable $e) { echo "  Budget-Tracker Error: " . $e->getMessage() . "\n"; } }
function runApiAutoApply(): void { try { $svc = new \Glulando\Services\ApiAutoApplyService(); $stats = $svc->runForAll(); if ($stats['tenants_enabled'] > 0 || $stats['applied'] > 0) echo "  API-AutoApply: {$stats['tenants_enabled']} Tenants opt-in, {$stats['applied']} auto-applied, {$stats['skipped']} skipped, {$stats['errors']} Fehler\n"; } catch (\Throwable $e) { echo "  API-AutoApply Error: " . $e->getMessage() . "\n"; } }
function runGcReminders(): void { try { $svc = new \Glulando\Services\GroupCoachingLiveService(); $stats = $svc->processReminders(); if ($stats['sent'] > 0 || $stats['failed'] > 0) echo "  GC-Reminder: {$stats['sent']} sent, {$stats['failed']} failed\n"; } catch (\Throwable $e) { echo "  GC-Reminder Error: " . $e->getMessage() . "\n"; } }
function runEventReminders(): void { try { $svc = new \Glulando\Services\EventReminderService(); $stats = $svc->processDue(); $total = ($stats['60min'] ?? 0) + ($stats['15min'] ?? 0) + ($stats['start'] ?? 0); if ($total > 0) echo "  Event-Reminder: 60min={$stats['60min']} 15min={$stats['15min']} start={$stats['start']}\n"; } catch (\Throwable $e) { echo "  Event-Reminder Error: " . $e->getMessage() . "\n"; } }
function runAccountabilityPartner(): void { $hour = (int)date('G'); if ($hour < 8 || $hour > 10) return; try { $svc = new \Glulando\Services\AccountabilityPartnerService(); $stats = $svc->runDaily(); if ($stats['sent'] > 0) echo "  Accountability: {$stats['sent']} sent, {$stats['skipped']} skipped\n"; } catch (\Throwable $e) { echo "  Accountability Error: " . $e->getMessage() . "\n"; } }
function runReferralFraudCheck(): void { try { $svc = new \Glulando\Services\ReferralFraudService(); $stats = $svc->cronProcessPending(); if ($stats['granted'] > 0 || $stats['blocked'] > 0) echo "  Referral-Fraud: {$stats['granted']} granted, {$stats['blocked']} blocked\n"; } catch (\Throwable $e) { echo "  Referral-Fraud Error: " . $e->getMessage() . "\n"; } }
function runContentMetricsCollector(): void { try { $svc = new \Glulando\Services\ContentMetricsCollector(); $stats = $svc->run(); echo "  Content-Metriken: {$stats['updated']} aktualisiert, {$stats['tracked_new']} neu getrackt, {$stats['skipped']} uebersprungen\n"; } catch (\Throwable $e) { echo "  Content-Metriken Error: " . $e->getMessage() . "\n"; } }
/* v7.8: bleibt definiert, wird aber nicht mehr aufgerufen (siehe Changelog).
   Reaktivierung nur zusammen mit ANY_VALUE()-Fix + Umstellung von Qdrant auf RagService. */
function runPerformanceLearning(): void { try { $svc = new \Glulando\Services\PerformanceLearningService(); $stats = $svc->run(); echo "  Performance-Learning: {$stats['patterns_found']} Muster, {$stats['indexed']} indexiert, {$stats['insights_updated']} Insights\n"; } catch (\Throwable $e) { echo "  Performance-Learning Error: " . $e->getMessage() . "\n"; } }
function runCommunityAutoPost(): void { try { $count = \Glulando\Controllers\CommunityAutoPostController::cronAutoPost(); if ($count > 0) echo "  AutoPost: {$count} Posts erstellt\n"; } catch (\Throwable $e) { echo "  AutoPost Error: " . $e->getMessage() . "\n"; } }
function runFakeMemberActivity(): void { try { $svc = new \Glulando\Services\FakeMemberCronService(); $stats = $svc->run(); $total = $stats['posts'] + $stats['comments'] + $stats['reactions']; if ($total > 0 || ($stats['seeded'] ?? 0) > 0) { $parts = []; if ($stats['posts']) $parts[] = "{$stats['posts']}P"; if ($stats['comments']) $parts[] = "{$stats['comments']}C"; if ($stats['reactions']) $parts[] = "{$stats['reactions']}R"; if ($stats['seeded'] ?? 0) $parts[] = "{$stats['seeded']} seeded"; echo "  FM: " . implode(' ', $parts) . "\n"; } } catch (\Throwable $e) { echo "  FM Error: " . $e->getMessage() . "\n"; } }
function runFakeMemberMaintenance(): void { try { $svc = new \Glulando\Services\FakeMemberCronService(); $stats = $svc->runHourlyMaintenance(); if ($stats['retired'] > 0 || $stats['fading'] > 0) { echo "  FM-Maintenance:"; if ($stats['fading'] > 0) echo " {$stats['fading']} fading"; if ($stats['retired'] > 0) echo " {$stats['retired']} retired"; echo "\n"; } } catch (\Throwable $e) { echo "  FM-Maintenance Error: " . $e->getMessage() . "\n"; } }
function runSmartPushQueue(): void { try { $stats = \Glulando\Services\SmartPushService::processPushQueue(); if ($stats['sent'] > 0 || $stats['failed'] > 0) echo "  SmartPush: {$stats['sent']} sent, {$stats['failed']} failed\n"; } catch (\Throwable $e) { echo "  SmartPush Error: " . $e->getMessage() . "\n"; } }
function runDeferredReminders(Database $db): void { $push = new \Glulando\Services\SmartPushService(); $webapps = $db->query("SELECT id, bubble_coach_name, name FROM webapps WHERE status = 'active'"); $total = 0; foreach ($webapps as $wa) { $coachName = $wa->bubble_coach_name ?: $wa->name ?: 'Coach'; try { $due = $db->query("SELECT user_id, context_value FROM agent_context WHERE webapp_id = ? AND context_key = 'deferred_task' AND expires_at IS NOT NULL AND expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 65 MINUTE)", [$wa->id]); foreach ($due as $d) { $val = json_decode($d->context_value, true); if (!empty($val['task'])) { if ($push->scheduleDeferredReminder($wa->id, $d->user_id, $coachName, $val['task'])) $total++; } } } catch (\Throwable $e) {} } if ($total) echo "  Deferred: {$total} scheduled\n"; }
function runSmartPushCleanup(Database $db): void { $pq = $db->execute("DELETE FROM agent_push_queue WHERE status IN ('sent','expired','cancelled') AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)"); echo "  Push-Queue Cleanup: {$pq} Eintraege\n"; try { $sc = \Glulando\Services\SessionContextService::cleanup(); echo "  Session-Context Cleanup: {$sc} Eintraege\n"; } catch (\Throwable $e) { echo "  Context Cleanup Error: " . $e->getMessage() . "\n"; } }
function runFunnelTrafficBilling(): void { try { $db = Database::getInstance(); $col = $db->queryOne("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'funnels' AND COLUMN_NAME = 'billed_views'"); if (!$col) { $db->execute("ALTER TABLE funnels ADD COLUMN billed_views INT DEFAULT 0 AFTER total_views"); } $svc = new \Glulando\Services\FunnelCreditService(); $results = $svc->billTraffic(); $billed = 0; $paused = 0; foreach ($results as $r) { if ($r['action'] === 'billed') $billed++; if ($r['action'] === 'paused') $paused++; } echo "  Traffic-Billing: {$billed} abgerechnet, {$paused} pausiert\n"; } catch (\Throwable $e) { echo "  Traffic-Billing Error: " . $e->getMessage() . "\n"; } }
function runFunnelAnalysis(): void { try { $svc = new \Glulando\Services\FunnelAnalysisCronService(); $stats = $svc->run(); echo "  Funnel-Analyse: {$stats['analyzed']} analysiert, {$stats['pushed']} Alerts, {$stats['failed']} Fehler\n"; } catch (\Throwable $e) { echo "  Funnel-Analyse Error: " . $e->getMessage() . "\n"; } }
function runBehavioralEngine(): void { try { $engine = new \Glulando\Services\BehavioralEngineService(); $stats = $engine->run(); echo "  Behavioral: {$stats['sent']} sent, {$stats['skipped']} skip, {$stats['failed']} fail\n"; } catch (\Throwable $e) { echo "  Behavioral Error: " . $e->getMessage() . "\n"; } }
function processAutoReplyQueue(Database $db): void { processAutoReplyQueueV3($db); }

/* v6.4 RACE-CONDITION-FIX: File-Lock + Atomic Claim.
   - File-Lock (flock LOCK_EX|LOCK_NB) verhindert, dass minutely+hourly Cron
     gleichzeitig in die Funktion laufen.
   - Atomic Claim: UPDATE scheduled_posts SET status='published' WHERE id=? AND
     status='scheduled' VOR dem INSERT. Affected-Rows=0 -> Race verloren -> skip.
     Damit selbst bei Lock-Versagen (z.B. anderer Mount, anderer Server) keine
     Duplikat-Posts mehr moeglich.
   - published_post_id wird NACH dem INSERT separat geschrieben (Reihenfolge egal,
     da Status bereits geclaimt). */
function publishScheduledPosts(Database $db): void {
    $lockFile = sys_get_temp_dir() . '/glulando_publish_scheduled.lock';
    $fp = @fopen($lockFile, 'c');
    if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
        if ($fp) fclose($fp);
        return; // anderer Worker laeuft bereits
    }
    try {
        $pending = $db->query("SELECT * FROM scheduled_posts WHERE status = 'scheduled' AND scheduled_at <= NOW() ORDER BY scheduled_at ASC LIMIT 50");
        if (empty($pending)) return;
        $published = 0;
        foreach ($pending as $sp) {
            // Atomic Claim: nur ein Worker bekommt diese Zeile.
            $claimed = $db->execute(
                "UPDATE scheduled_posts SET status = 'published' WHERE id = ? AND status = 'scheduled'",
                [$sp->id]
            );
            if ($claimed !== 1) continue; // Race verloren
            try {
                $meta = \Glulando\Controllers\ScheduledPostController::buildPublishMetadata($sp);
                $linkedType = !empty($sp->cta_url) ? null : ($sp->linked_type ?? null);
                $linkedId   = !empty($sp->cta_url) ? null : ($sp->linked_id ?? null);
                $mediaType  = \Glulando\Controllers\ScheduledPostController::normalizeMediaType($sp->media_type);
                $isAi       = (int)($sp->is_ai_generated ?? 0);
                $fakeMid    = $sp->fake_member_id ?? null;
                $nameOv     = $sp->display_name_override ?? null;
                $avatarOv   = $sp->avatar_url_override ?? null;
                $isWelcome  = ($sp->seeding_source ?? '') === 'signup_30day_seed_welcome';
                $isPinned   = $isWelcome ? 1 : 0;
                $boostUntil = $isWelcome ? gmdate('Y-m-d H:i:s', time() + 7*86400) : null;
                $postId = $db->insert(
                    "INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, image_url, likes_count, comments_count, is_pinned, boost_until, is_ai_generated, fake_member_id, display_name_override, avatar_url_override, linked_type, linked_id, metadata, created_at, last_activity_at) VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
                    [$sp->webapp_id, $sp->user_id, $sp->content, $sp->media_url, $mediaType, $sp->image_url ?? null, $isPinned, $boostUntil, $isAi, $fakeMid, $nameOv, $avatarOv, $linkedType, $linkedId, $meta]
                );
                $db->execute("UPDATE scheduled_posts SET published_post_id = ? WHERE id = ?", [$postId, $sp->id]);
                try { \Glulando\Controllers\ScheduledPostController::sendPublishPush((int)$sp->webapp_id, (int)$postId, (string)$sp->content); } catch (\Throwable $e) {}
                $published++;
            } catch (\Throwable $e) {
                error_log("[ScheduledPost #{$sp->id}] publish failed: " . $e->getMessage());
                $db->execute("UPDATE scheduled_posts SET status = 'failed', published_post_id = NULL WHERE id = ?", [$sp->id]);
            }
        }
        if ($published > 0) echo "  Scheduled Posts: {$published} veroeffentlicht\n";
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function processScheduledCalls(Database $db): void { $pEnabled = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key`='telephony_enabled'"); if (!$pEnabled || $pEnabled->value !== 'true') { echo "  Telefonie: nicht aktiv\n"; return; } $pProvider = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key`='telephony_provider'"); $pKeyEnc = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key`='telephony_api_key_enc'"); $provider = $pProvider->value ?? ''; $apiKey = !empty($pKeyEnc->value) ? base64_decode($pKeyEnc->value) : ''; if (empty($provider) || empty($apiKey)) { echo "  Telefonie: Kein Provider/Key\n"; return; } $pending = $db->query("SELECT sc.* FROM telephony_scheduled_calls sc WHERE sc.status = 'pending' AND sc.scheduled_at <= NOW() AND sc.retry_count < 3 ORDER BY sc.scheduled_at ASC LIMIT 20"); if (empty($pending)) { echo "  Telefonie: Keine pending Calls\n"; return; } $adapter = match($provider) { 'retell'=>new \Glulando\Services\Adapters\RetellAdapter($apiKey), 'vapi'=>new \Glulando\Services\Adapters\VapiAdapter($apiKey), 'bland'=>new \Glulando\Services\Adapters\BlandAdapter($apiKey), default=>null }; if (!$adapter) { echo "  Telefonie: Unbekannter Provider\n"; return; } $processed = 0; $failed = 0; foreach ($pending as $call) { $consentType = match($call->call_type) { 'reminder'=>'outbound_reminder', 'followup','webinar_followup'=>'outbound_followup', 'sales','lead_qualify'=>'outbound_sales', 'accountability'=>'outbound_accountability', default=>'outbound_followup' }; $consent = $db->queryOne("SELECT id FROM telephony_consents WHERE user_id=? AND webapp_id=? AND consent_type=? AND granted=1 AND revoked_at IS NULL", [$call->user_id, $call->webapp_id, $consentType]); if (!$consent) { $db->execute("UPDATE telephony_scheduled_calls SET status='no_consent' WHERE id=?", [$call->id]); continue; } try { $credits = new \Glulando\Services\CreditService(); $balance = $credits->getBalance($call->user_id, $call->webapp_id); if ($balance < 5) { $db->execute("UPDATE telephony_scheduled_calls SET status='failed',retry_count=retry_count+1 WHERE id=?", [$call->id]); $failed++; continue; } $result = $adapter->createCall(['to_number'=>$call->phone_number,'context'=>$call->script_prompt??'','purpose'=>$call->call_type]); $db->execute("INSERT INTO telephony_calls (webapp_id,user_id,call_id,to_number,purpose,status,credits_used,provider,direction,call_type,consent_verified,created_at) VALUES (?,?,?,?,?,'initiated',5,?,'outbound',?,1,NOW())", [$call->webapp_id,$call->user_id,$result['call_id']??'',$call->phone_number,$call->call_type,$provider,$call->call_type]); $credits->deduct($call->user_id, $call->webapp_id, 5, 'phone_scheduled', "Scheduled: {$call->call_type}"); $db->execute("UPDATE telephony_scheduled_calls SET status='executed' WHERE id=?", [$call->id]); $processed++; } catch (\Throwable $e) { $db->execute("UPDATE telephony_scheduled_calls SET retry_count=retry_count+1 WHERE id=?", [$call->id]); $failed++; } usleep(500000); } $db->execute("UPDATE telephony_scheduled_calls SET status='failed' WHERE status='pending' AND retry_count>=3"); echo "  Telefonie: {$processed} ok, {$failed} failed\n"; }
function cleanupTelephonyData(Database $db): void { $rec = $db->execute("UPDATE telephony_calls SET recording_url=NULL WHERE recording_url IS NOT NULL AND created_at<DATE_SUB(NOW(),INTERVAL 30 DAY)"); $tr = $db->execute("UPDATE telephony_calls SET transcript=NULL WHERE transcript IS NOT NULL AND created_at<DATE_SUB(NOW(),INTERVAL 90 DAY)"); echo "  DSGVO: {$rec} Recordings, {$tr} Transkripte\n"; $revoked = $db->query("SELECT DISTINCT user_id,webapp_id FROM telephony_consents WHERE consent_type IN ('call_recording','call_transcript') AND revoked_at IS NOT NULL AND revoked_at>DATE_SUB(NOW(),INTERVAL 1 DAY)"); foreach ($revoked as $r) { $db->execute("UPDATE telephony_calls SET recording_url=NULL,transcript=NULL WHERE user_id=? AND webapp_id=?", [$r->user_id, $r->webapp_id]); } echo "  DSGVO: " . count($revoked) . " widerrufen\n"; }
function syncStripePayoutFees(Database $db): void { $pending = $db->query("SELECT id,stripe_payout_id,amount_cents,lexoffice_status FROM stripe_payouts WHERE fee_cents=0 AND status='paid' ORDER BY created_at DESC LIMIT 20"); if (empty($pending)) { echo "  Stripe: Keine\n"; return; } $row = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key`='stripe_secret_key'"); $sk = $row->value ?? (getenv('STRIPE_SECRET_KEY') ?: ''); if (empty($sk)) { echo "  Stripe: Kein Key\n"; return; } foreach ($pending as $p) { $fees = fetchPayoutFees($sk, $p->stripe_payout_id); if ($fees === null) continue; $net = $p->amount_cents - $fees; $db->execute("UPDATE stripe_payouts SET fee_cents=?,net_cents=?,updated_at=NOW() WHERE id=?", [$fees,$net,$p->id]); if ($p->lexoffice_status === 'pending' && $fees > 0) createLexofficeBelege($db, $p, $fees, $net); usleep(200000); } }
function fetchPayoutFees(string $sk, string $pid): ?int { $total=0;$more=true;$after=''; while($more){$url="https://api.stripe.com/v1/balance_transactions?payout={$pid}&limit=100";if($after)$url.="&starting_after={$after}";$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>["Authorization: Bearer {$sk}"],CURLOPT_TIMEOUT=>30]);$b=curl_exec($ch);$c=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);if($c!==200)return null;$d=json_decode($b,true);if(!isset($d['data']))return null;foreach($d['data'] as $t){$total+=abs((int)($t['fee']??0));$after=$t['id'];}$more=$d['has_more']??false;} return $total; }
function createLexofficeBelege(Database $db, object $p, int $fees, int $net): void { try{$lex=new \Glulando\Services\LexofficeService();if(!$lex->isConfigured())return;$r=$lex->createPayoutVouchers(['stripe_payout_id'=>$p->stripe_payout_id,'amount_cents'=>$p->amount_cents,'fee_cents'=>$fees,'net_cents'=>$net,'arrival_date'=>$p->arrival_date??date('Y-m-d')]);if($r&&$r['status']==='created'){$db->execute("UPDATE stripe_payouts SET lexoffice_voucher_id=?,lexoffice_status='created' WHERE id=?",[json_encode($r),$p->id]);}}catch(\Throwable $e){echo "  lexoffice: ".$e->getMessage()."\n";} }
function checkFalAiBalance(Database $db): void { $k=$_ENV['FAL_API_KEY']??'';if(empty($k)){echo "  fal.ai: kein Key\n";return;} $ch=curl_init('https://fal.run/fal-ai/billing/balance');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>["Authorization: Key {$k}"],CURLOPT_TIMEOUT=>10]);$r=curl_exec($ch);$c=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch); if($c!==200){echo "  fal.ai: HTTP {$c}\n";return;}$d=json_decode($r,true);$bal=(float)($d['balance']??0);$thr=(float)($_ENV['FAL_BALANCE_THRESHOLD']??50);echo "  fal.ai: \${$bal}\n"; if($bal<$thr){try{$m=new \Glulando\Services\MailService();$m->sendRaw($_ENV['SUPERADMIN_EMAIL']??'michael@glulando.de','SuperAdmin','fal.ai Guthaben niedrig',"<p>Aktuell: \${$bal} (Schwelle: \${$thr})</p>");}catch(\Throwable $e){}} }
