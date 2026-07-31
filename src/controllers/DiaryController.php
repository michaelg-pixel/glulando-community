<?php
/**
 * DiaryController v2.0
 * v2.0: SICHERHEIT + BUGFIX.
 *       1) Zielgewicht-Plausibilitaet: neues Feld height_cm; DiarySafetyHelper
 *          ::targetCheck() prueft gegen BMI 18.5 (Fallback: 78 % vom Start-
 *          gewicht ohne Groesse). Ziel wird IMMER gespeichert — bei unsicherem
 *          Ziel entfallen aber Punkte, Meilenstein-Feier und der oeffentliche
 *          Gratulations-Post. Kein Hard-Block (fuehrt nur zu Falscheingaben).
 *       2) Tempo-/Muster-Check: celebrationAllowed() kombiniert Ziel, Tempo
 *          (max. 1 % Koerpergewicht/Woche, bewertet erst ab 14 Tagen) und
 *          Restriktions-Signal (starker Hunger bei niedriger Energie). Steuert
 *          milestones() und maybeCompleteGoal().
 *       3) Alle 6 KI-Prompts laufen ueber DiarySafetyHelper::withGuardrail();
 *          bei Auffaelligkeiten wird zusaetzlich aiContextNote() angehaengt,
 *          damit die KI Gewichtsverlust nicht faelschlich lobt.
 *       4) BUGFIX Timezone: PHP laeuft auf Europe/Berlin, MySQL auf UTC. Die
 *          Inserts nutzen CURDATE() (UTC), die Streak-Logik nutzte date()
 *          (Berlin) -> zwischen 00:00 und 02:00 wich das Datum um einen Tag ab
 *          (Streak brach ab, Gnadentag landete falsch). Alle Datums-Rechnungen
 *          gehen jetzt ueber today() = MySQL CURDATE(). Zusaetzlich
 *          strtotime('-1 day') statt -86400 (DST-sicher).
 * v1.9: Share-Punkte ueber die Earn-Rule 'diary_share' (20 P, max_per_day=1)
 *       statt hardcodiert 5 P. Vorteile: reference_type='diary_share' (sauber
 *       getrennt vom taeglichen Check-in), Punkte-Notification, Multiplier/
 *       Perks und Achievement-Check greifen. Fehlt die Regel (fremde Tenants
 *       ohne Seed), faellt der Code auf den alten Direkt-Insert (5 P) zurueck.
 * v1.8: + Onboarding-Punkte. Beim ERSTEN Check-in ueberhaupt wird einmalig
 *       die earn_rule 'diary_use' (+50 P, is_once=1) via GamificationService
 *       vergeben. Dadurch schreibt der Insert das korrekte reference_type =
 *       'diary_use' -> die Onboarding-Checkliste erkennt den Task als erledigt.
 *       Fail-silent, blockiert den Check-in nie. Der bestehende taegliche
 *       diary_checkin-Bonus (awardPoints) bleibt unveraendert.
 * v1.7: Streak-Freeze (Gnadentag). Ein verpasster Tag killt die Serie nicht
 *       mehr sofort: Beim Check-in wird — wenn GESTERN kein Eintrag war,
 *       VORGESTERN aber schon und diese Woche noch kein Freeze verbraucht —
 *       automatisch ein Freeze fuer den fehlenden Tag gewaehrt
 *       (diary_streak_freezes, max. 1/Kalenderwoche). calcStreak() zaehlt
 *       gefreezte Tage als vorhanden -> die Serie laeuft weiter. Status +
 *       Check-in liefern 'freeze' {available, used_this_week, applied}.
 *       Cron-Streak (diary-reminder-runner) respektiert Freezes ebenfalls.
 * v1.6: Zielabschluss. Erreicht das aktuelle Gewicht das Zielgewicht (>=100%),
 *       feuert maybeCompleteGoal() EINMALIG (idempotent via diary_goals.
 *       completed_at): 1) Bonus-Punkte (100), 2) Gratulations-Auto-Post im
 *       Wins-Space (KI-Text, fail-silent), 3) Flag goal_completed im checkin-
 *       Response -> Frontend zeigt Feier + Urkunde. + nextGoal(): KI schlaegt
 *       nach Abschluss ein Anschlussziel vor (eigener, lazy Endpoint
 *       /diary/next-goal -> spart Tokens). goalWithProgress() liefert jetzt
 *       auch 'completed' (bool). Halbkreis-Gauge im Frontend (v1.6 JS).
 * v1.5: Share aufgewertet. 1) aiShareIntro(): KI schreibt aus den Check-in-Daten
 *       einen kurzen, persoenlichen Einleitungssatz (Fliesstext statt reiner
 *       Stats-Zeile). Fail-silent -> faellt auf die alte Kopfzeile zurueck.
 *       2) aiCoachComment(): Nach dem Teilen haengt der KI-Coach einen kurzen,
 *       wuerdigenden Kommentar unter den Post (is_ai_reply=1,
 *       display_name_override="KI-Assistent von {Vorname}", fake_member_id NULL
 *       -> Coach+KI-Badge). Nur bei NEUEM Post, nicht beim Update -> keine
 *       Doppel-Kommentare. Beide Features fail-silent.
 * v1.4: + Schlaf-Slider (sleep) + Non-Scale-Victory-Feld (nsv) im Check-in,
 *       Status, Verlauf, KI-Feedback/-Rueckblick und Share-Post. + Milestones
 *       (milestone in status/checkin): Streak-Meilensteine (7/14/30/50/100 Tage)
 *       und Ziel-Fortschritt-Stufen (25/50/75/100%) fuer Feier-Animation.
 *       Fuer Frauen 40+: Schlaf/Stress sind oft die echten Abnehm-Blocker,
 *       NSV haelt bei Waage-Plateaus bei der Stange.
 * v1.3: BUGFIX Teilen: erneutes Teilen aktualisiert bestehenden Post.
 * v1.2: + Ziel-Feature (diary_goals) + reicherer Share-Post + Foto opt-in.
 * v1.1: + share() + Nischen-Labels aus Widget-Config.
 * v1.0: Erfolgs-Tagebuch fuer Member.
 * Endpoints: GET /diary/status|/entries|/week-summary|/next-goal,
 *            POST /diary/checkin|/share|/goal
 * KI-Feedback ist als KI gekennzeichnet (ai_feedback-Feld, Frontend labelt).
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiServiceHelper;
use Glulando\Services\DiarySafetyHelper;
use Glulando\Services\GamificationService;

class DiaryController
{
    private Database $db;

    /** v2.0: Request-Cache fuer MySQL-CURDATE() (Timezone-Fix). */
    private ?string $todayCache = null;

    /** v2.0: Request-Cache fuer die Feier-Freigabe (spart Doppel-Queries). */
    private ?bool $celebrateCache = null;

    public function __construct() { $this->db = Database::getInstance(); }

    // ── STATUS (Widget + View-Header) ──
    public function status(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub; $wid = (int)$webapp->id;
        $today = $this->db->queryOne(
            "SELECT id FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND entry_date = CURDATE()",
            [$uid, $wid]
        );
        $last7 = $this->db->query(
            "SELECT entry_date, weight, mood FROM diary_entries
             WHERE user_id = ? AND webapp_id = ? AND entry_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
             ORDER BY entry_date ASC",
            [$uid, $wid]
        );
        $streak = $this->calcStreak($uid, $wid);
        $goal = $this->goalWithProgress($uid, $wid);
        Response::success([
            'done_today' => (bool)$today,
            'streak'     => $streak,
            'last7'      => array_map(fn($r) => [
                'date'   => $r->entry_date,
                'weight' => $r->weight !== null ? (float)$r->weight : null,
                'mood'   => $r->mood !== null ? (int)$r->mood : null,
            ], $last7),
            'labels'     => $this->nicheLabels($wid),
            'goal'       => $goal,
            'milestones' => $this->milestones($streak, $goal, $this->celebrationAllowed($uid, $wid, $goal)),
            'freeze'     => $this->freezeStatus($uid, $wid),
        ]);
    }

    // ── ZIEL SETZEN (Upsert) ──
    public function saveGoal(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub; $wid = (int)$webapp->id;
        $d = $this->json();

        $text   = $this->txt($d['goal_text'] ?? null);
        $start  = isset($d['start_weight'])  && $d['start_weight']  !== '' ? round((float)$d['start_weight'], 2)  : null;
        $target = isset($d['target_weight']) && $d['target_weight'] !== '' ? round((float)$d['target_weight'], 2) : null;
        if ($start !== null  && ($start <= 0  || $start > 500))  $start = null;
        if ($target !== null && ($target <= 0 || $target > 500)) $target = null;
        // v2.0: Koerpergroesse (optional) — Basis fuer die BMI-Plausibilitaet.
        $height = isset($d['height_cm']) && $d['height_cm'] !== '' ? (int)$d['height_cm'] : null;
        if ($height !== null && ($height < 120 || $height > 250)) $height = null;
        $date = null;
        if (!empty($d['target_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d['target_date'])) {
            $date = (string)$d['target_date'];
        }
        if (!$text && $target === null) { Response::error('Bitte Ziel-Text oder Zielgewicht angeben.', 422); return; }

        // v2.0: Fehlt das Startgewicht, den letzten gemessenen Wert heranziehen,
        // damit der Fallback-Check (ohne Groesse) ueberhaupt greifen kann.
        $startForCheck = $start;
        if ($startForCheck === null) {
            $cur = $this->db->queryOne(
                "SELECT weight FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND weight IS NOT NULL
                 ORDER BY entry_date DESC LIMIT 1",
                [$uid, $wid]
            );
            if ($cur && $cur->weight !== null) $startForCheck = (float)$cur->weight;
        }
        $check = DiarySafetyHelper::targetCheck($startForCheck, $target, $height);

        $this->db->execute(
            "INSERT INTO diary_goals (webapp_id, user_id, goal_text, start_weight, target_weight, target_date, height_cm)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE goal_text = VALUES(goal_text), start_weight = VALUES(start_weight),
               target_weight = VALUES(target_weight), target_date = VALUES(target_date),
               height_cm = COALESCE(VALUES(height_cm), height_cm)",
            [$wid, $uid, $text ? mb_substr($text, 0, 300) : null, $start, $target, $date, $height]
        );
        $this->celebrateCache = null; // Ziel geaendert -> Freigabe neu bewerten

        Response::success([
            'goal'        => $this->goalWithProgress($uid, $wid),
            'safe'        => $check['safe'],
            'safety_note' => $check['reason'],
        ], 'Ziel gespeichert.');
    }

    // ── CHECK-IN (Upsert pro Tag) ──
    public function checkin(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub; $wid = (int)$webapp->id;
        $d = $this->json();

        $weight = isset($d['weight']) && $d['weight'] !== '' ? round((float)$d['weight'], 2) : null;
        if ($weight !== null && ($weight <= 0 || $weight > 500)) $weight = null;
        $mood   = $this->slider($d['mood'] ?? null);
        $energy = $this->slider($d['energy'] ?? null);
        $hunger = $this->slider($d['hunger'] ?? null);
        $sleep  = $this->slider($d['sleep'] ?? null);
        $qGood  = $this->txt($d['q_good'] ?? null);
        $qBad   = $this->txt($d['q_bad'] ?? null);
        $qWhy   = $this->txt($d['q_why'] ?? null);
        $nsv    = $this->txt($d['nsv'] ?? null);
        $photo  = isset($d['photo_url']) ? mb_substr(trim((string)$d['photo_url']), 0, 500) : null;
        if ($photo === '') $photo = null;

        $existing = $this->db->queryOne(
            "SELECT id FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND entry_date = CURDATE()",
            [$uid, $wid]
        );
        $isNew = !$existing;

        if ($existing) {
            $this->db->execute(
                "UPDATE diary_entries SET weight = ?, mood = ?, energy = ?, hunger = ?, sleep = ?, q_good = ?, q_bad = ?, q_why = ?, nsv = ?, photo_url = COALESCE(?, photo_url) WHERE id = ?",
                [$weight, $mood, $energy, $hunger, $sleep, $qGood, $qBad, $qWhy, $nsv, $photo, (int)$existing->id]
            );
            $entryId = (int)$existing->id;
        } else {
            $entryId = $this->db->insert(
                "INSERT INTO diary_entries (webapp_id, user_id, entry_date, weight, mood, energy, hunger, sleep, q_good, q_bad, q_why, nsv, photo_url) VALUES (?, ?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$wid, $uid, $weight, $mood, $energy, $hunger, $sleep, $qGood, $qBad, $qWhy, $nsv, $photo]
            );
        }

        // Frische Daten -> Feier-Freigabe neu bewerten
        $this->celebrateCache = null;

        // v1.7: Vor der Streak-Berechnung ggf. einen Gnadentag gewaehren
        // (nur beim ersten Check-in des Tages, fail-silent).
        $freezeApplied = false;
        if ($isNew) $freezeApplied = $this->applyStreakFreeze($uid, $wid);

        $streak = $this->calcStreak($uid, $wid);

        // Punkte nur beim ersten Check-in des Tages. Der Check-in selbst wird
        // immer belohnt (belohnt das Dranbleiben, nicht den Gewichtsverlust).
        if ($isNew) $this->awardPoints($uid, $wid, $streak, 10, 'Tagebuch Check-in');

        // v1.8: Einmalige Onboarding-Punkte fuer die ERSTE Tagebuch-Nutzung.
        // GamificationService respektiert is_once=1 (Doppelvergabe unmoeglich)
        // und schreibt reference_type='diary_use' -> Onboarding-Checkliste
        // erkennt den Task als erledigt. Fail-silent.
        if ($isNew) {
            try { (new GamificationService())->award($wid, $uid, 'diary_use'); }
            catch (\Throwable $e) { error_log('[Diary] diary_use award: ' . $e->getMessage()); }
        }

        $goal = $this->goalWithProgress($uid, $wid);
        $mayCelebrate = $this->celebrationAllowed($uid, $wid, $goal);

        // KI-Feedback (fail-silent, nur wenn Reflexion/NSV vorhanden)
        $feedback = null;
        if ($qGood || $qBad || $qWhy || $nsv) {
            $feedback = $this->aiFeedback($wid, $uid, $weight, $mood, $energy, $hunger, $sleep, $qGood, $qBad, $qWhy, $nsv, $goal);
            if ($feedback) {
                $this->db->execute("UPDATE diary_entries SET ai_feedback = ? WHERE id = ?", [$feedback, $entryId]);
            }
        }

        // v1.6: Zielabschluss (idempotent). Nur wenn Gewicht das Ziel erreicht
        // und noch nicht als abgeschlossen markiert. Vergibt Bonus + Auto-Post.
        // v2.0: Bei unsicherem Ziel/Tempo wird still abgeschlossen (keine
        // Punkte, kein oeffentlicher Post, keine Feier im Frontend).
        $goalCompleted = false;
        if ($goal && $goal['progress_pct'] !== null && $goal['progress_pct'] >= 100 && empty($goal['completed'])) {
            $goalCompleted = $this->maybeCompleteGoal($uid, $wid, $goal, $mayCelebrate);
            if ($goalCompleted) $goal['completed'] = true; // Response-State aktualisieren
        }

        $freeze = $this->freezeStatus($uid, $wid);
        $freeze['applied'] = $freezeApplied;

        Response::success([
            'entry_id'       => $entryId,
            'streak'         => $streak,
            'celebrate'      => $isNew && $mayCelebrate && ($streak > 0 && $streak % 7 === 0),
            'ai_feedback'    => $feedback,
            'has_photo'      => $photo !== null,
            'milestone'      => $isNew ? $this->milestones($streak, $goal, $mayCelebrate) : null,
            'goal_completed' => $goalCompleted && $mayCelebrate,
            'goal'           => $goal,
            'freeze'         => $freeze,
        ], $isNew ? 'Check-in gespeichert.' : 'Eintrag aktualisiert.');
    }

    // ── EINTRAEGE ──
    public function entries(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $limit = max(1, min(60, (int)($_GET['limit'] ?? 30)));
        $rows = $this->db->query(
            "SELECT id, entry_date, weight, mood, energy, hunger, sleep, q_good, q_bad, q_why, nsv, photo_url, ai_feedback, shared_post_id
             FROM diary_entries WHERE user_id = ? AND webapp_id = ?
             ORDER BY entry_date DESC LIMIT ?",
            [(int)$user->sub, (int)$webapp->id, $limit]
        );
        Response::success(['entries' => $rows]);
    }

    // ── TEILEN (opt-in; erneutes Teilen aktualisiert den Post) ──
    public function share(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub; $wid = (int)$webapp->id;
        $d = $this->json();
        $entryId      = (int)($d['entry_id'] ?? 0);
        $includePhoto = !empty($d['include_photo']);

        $e = $this->db->queryOne(
            "SELECT id, entry_date, weight, mood, energy, hunger, sleep, q_good, q_bad, q_why, nsv, photo_url, shared_post_id
             FROM diary_entries WHERE id = ? AND user_id = ? AND webapp_id = ?",
            [$entryId, $uid, $wid]
        );
        if (!$e) { Response::error('Eintrag nicht gefunden.', 404); return; }

        // v1.3: Bestehenden Post pruefen (Update statt 409). Geloescht -> neu.
        $existingPostId = $e->shared_post_id ? (int)$e->shared_post_id : 0;
        if ($existingPostId) {
            $p = $this->db->queryOne(
                "SELECT id FROM posts WHERE id = ? AND webapp_id = ? AND user_id = ?",
                [$existingPostId, $wid, $uid]
            );
            if (!$p) $existingPostId = 0;
        }

        $streak = $this->calcStreak($uid, $wid);
        $totalDays = $this->db->queryOne(
            "SELECT COUNT(*) as c FROM diary_entries WHERE user_id = ? AND webapp_id = ?", [$uid, $wid]
        );
        $dayNo = (int)($totalDays->c ?? 1);

        // v1.5: Persoenliche KI-Einleitung (Fliesstext). Fail-silent -> Fallback
        // auf die neutrale Kopfzeile.
        $intro = $this->aiShareIntro($wid, $e, $dayNo, $streak);
        $parts = [$intro ?: ("\u{1F4D3} Tagebuch-Update \u{2014} Tag " . $dayNo . " meiner Reise")];

        $moodIcons = [1 => "\u{1F614}", 2 => "\u{1F615}", 3 => "\u{1F610}", 4 => "\u{1F642}", 5 => "\u{1F604}"];
        $stats = [];
        if ($e->mood)   $stats[] = ($moodIcons[(int)$e->mood] ?? '') . " Stimmung " . (int)$e->mood . "/5";
        if ($e->energy) $stats[] = "\u{26A1} Energie " . (int)$e->energy . "/5";
        if ($e->hunger) $stats[] = "Hunger " . (int)$e->hunger . "/5";
        if ($e->sleep)  $stats[] = "\u{1F634} Schlaf " . (int)$e->sleep . "/5";
        if ($stats) $parts[] = implode("  \u{00B7}  ", $stats);

        if (!empty($e->q_good)) $parts[] = "\u{2705} " . mb_substr((string)$e->q_good, 0, 400);
        if (!empty($e->nsv))    $parts[] = "\u{1F3C6} Erfolg ohne Waage: " . mb_substr((string)$e->nsv, 0, 300);

        // Ziel-Fortschritt (nur %, Gewichtszahlen bleiben privat).
        // v2.0: Bei unsicherem Ziel/Tempo keinen Fortschritt oeffentlich feiern.
        $goal = $this->goalWithProgress($uid, $wid);
        $mayCelebrate = $this->celebrationAllowed($uid, $wid, $goal);
        if ($goal) {
            $gLine = "\u{1F3AF} Mein Ziel: " . ($goal['goal_text'] ?: 'Zielgewicht erreichen');
            if ($goal['progress_pct'] !== null && $mayCelebrate) $gLine .= " \u{2014} " . $goal['progress_pct'] . "% geschafft!";
            $parts[] = $gLine;
        }

        if ($streak >= 2) $parts[] = "\u{1F525} " . $streak . " Tage in Folge dabei!";
        $content = implode("\n\n", $parts);

        // Foto nur mit explizitem Opt-in
        $mediaUrl  = ($includePhoto && !empty($e->photo_url)) ? (string)$e->photo_url : null;
        $mediaType = $mediaUrl ? 'image' : 'none';

        // v1.3: Update-Pfad — bestehenden Post aktualisieren, keine neuen Punkte
        if ($existingPostId) {
            $this->db->execute(
                "UPDATE posts SET content = ?, media_url = ?, media_type = ?, last_activity_at = NOW() WHERE id = ?",
                [$content, $mediaUrl, $mediaType, $existingPostId]
            );
            Response::success(['post_id' => $existingPostId, 'updated' => true], 'Geteilter Beitrag aktualisiert.');
            return;
        }

        // Ziel-Space: Wins/Erfolge-Space, sonst Haupt-Feed (space_id NULL)
        $space = $this->db->queryOne(
            "SELECT id, name FROM community_spaces
             WHERE webapp_id = ? AND is_archived = 0 AND status = 'active'
               AND (slug LIKE '%win%' OR slug LIKE '%erfolg%' OR name LIKE '%Erfolg%' OR name LIKE '%Win%')
             ORDER BY sort_order ASC LIMIT 1",
            [$wid]
        );

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, space_id, user_id, content, media_url, media_type, is_ai_generated, moderation_status, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, 'approved', NOW(), NOW())",
            [$wid, $space ? (int)$space->id : null, $uid, $content, $mediaUrl, $mediaType]
        );
        $this->db->execute("UPDATE diary_entries SET shared_post_id = ? WHERE id = ?", [$postId, $entryId]);

        // v1.9: Punkte fuers Teilen ueber die Earn-Rule 'diary_share'
        // (20 P, max 1/Tag) -> eigenes reference_type, Notification, Multiplier
        // und Achievement-Check. Nur wenn die Regel existiert; sonst Fallback
        // auf den alten Direkt-Insert (5 P), damit Tenants ohne Seed nicht
        // leer ausgehen. Fail-silent: blockiert das Teilen nie.
        $shareRule = null;
        try {
            $shareRule = $this->db->queryOne(
                "SELECT id FROM gamification_earn_rules
                 WHERE action_key = 'diary_share' AND (webapp_id = ? OR webapp_id = 0) AND status = 'active'
                 ORDER BY webapp_id DESC LIMIT 1",
                [$wid]
            );
        } catch (\Throwable $ex) { /* Tabelle fehlt -> Fallback */ }

        if ($shareRule) {
            try { (new GamificationService())->award($wid, $uid, 'diary_share', (int)$postId); }
            catch (\Throwable $ex) { error_log('[Diary] diary_share award: ' . $ex->getMessage()); }
        } else {
            $this->awardPoints($uid, $wid, $streak, 5, 'Tagebuch-Erfolg geteilt');
        }

        // v1.5: KI-Coach wuerdigt den geteilten Erfolg mit einem Kommentar.
        // Nur bei NEUEM Post (nicht im Update-Pfad) -> keine Doppel-Kommentare.
        $this->aiCoachComment($wid, $postId, $e, $streak, $goal, $mayCelebrate);

        Response::success([
            'post_id'    => $postId,
            'space_name' => $space->name ?? null,
        ], $space ? ('Geteilt in "' . $space->name . '".') : 'Im Feed geteilt.');
    }

    // ── WOCHEN-RUECKBLICK (KI, gecacht pro Kalenderwoche) ──
    public function weekSummary(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub; $wid = (int)$webapp->id;
        $weekStart = $this->weekStart();

        $cached = $this->db->queryOne(
            "SELECT summary FROM diary_week_summaries WHERE user_id = ? AND webapp_id = ? AND week_start = ?",
            [$uid, $wid, $weekStart]
        );
        if ($cached && $cached->summary) {
            Response::success(['summary' => $cached->summary, 'cached' => true]);
            return;
        }

        $rows = $this->db->query(
            "SELECT entry_date, weight, mood, energy, hunger, sleep, q_good, q_bad, q_why, nsv
             FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND entry_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
             ORDER BY entry_date ASC",
            [$uid, $wid]
        );
        if (count($rows) < 2) {
            Response::success(['summary' => null, 'cached' => false], "Mindestens 2 Eintr\u{00E4}ge f\u{00FC}r einen R\u{00FC}ckblick n\u{00F6}tig.");
            return;
        }

        $lines = [];
        foreach ($rows as $r) {
            $lines[] = sprintf(
                "%s | Gewicht: %s | Stimmung: %s/5 | Energie: %s/5 | Hunger: %s/5 | Schlaf: %s/5 | Gut: %s | Schwer: %s | Warum: %s | Erfolg-ohne-Waage: %s",
                $r->entry_date, $r->weight ?? '-', $r->mood ?? '-', $r->energy ?? '-', $r->hunger ?? '-', $r->sleep ?? '-',
                mb_substr((string)($r->q_good ?? '-'), 0, 200),
                mb_substr((string)($r->q_bad ?? '-'), 0, 200),
                mb_substr((string)($r->q_why ?? '-'), 0, 200),
                mb_substr((string)($r->nsv ?? '-'), 0, 200)
            );
        }
        // v1.2: Ziel als Kontext fuer den KI-Rueckblick
        $goal = $this->goalWithProgress($uid, $wid);
        if ($goal) {
            $lines[] = "ZIEL des Users: " . ($goal['goal_text'] ?: 'Zielgewicht erreichen') .
                ($goal['progress_pct'] !== null ? " (Fortschritt: " . $goal['progress_pct'] . "%)" : "");
        }
        // v2.0: Auffaelligkeiten als Kontext, damit die KI nicht faelschlich lobt.
        $note = DiarySafetyHelper::aiContextNote($goal['safe'] ?? true, $rows);
        if ($note !== '') $lines[] = $note;

        $role = $this->nicheLabels($wid)['ai_role'];
        $system = "Du bist " . $role . ". Erstelle aus den Tagebuch-Eintraegen der letzten 7 Tage einen kurzen Wochen-Rueckblick auf Deutsch (max. 140 Woerter): 1) Erkennbare Muster (Zusammenhaenge zwischen Schlaf, Stimmung, Hunger, Erfolgen — gerade Schlaf-Hunger-Zusammenhaenge sind wichtig), 2) Groesster Erfolg der Woche (auch Erfolge ohne Waage wuerdigen), 3) Ein konkreter Tipp fuer naechste Woche, bezogen auf das Ziel des Users falls vorhanden. Motivierender Ton, direkte Anrede (Du).";
        $result = AiServiceHelper::callRaw($wid, DiarySafetyHelper::withGuardrail($system), implode("\n", $lines), 0.7, 650);
        $summary = ($result['success'] && $result['content'] !== '') ? trim($result['content']) : null;

        if ($summary) {
            $this->db->execute(
                "INSERT INTO diary_week_summaries (webapp_id, user_id, week_start, summary) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE summary = VALUES(summary)",
                [$wid, $uid, $weekStart, $summary]
            );
        }
        Response::success(['summary' => $summary, 'cached' => false]);
    }

    // ── ANSCHLUSSZIEL-VORSCHLAG (KI, lazy nach Zielabschluss) ──
    public function nextGoal(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub; $wid = (int)$webapp->id;
        $goal = $this->goalWithProgress($uid, $wid);
        if (!$goal) { Response::success(['suggestion' => null]); return; }

        $role = $this->nicheLabels($wid)['ai_role'];
        $ctx = sprintf(
            "Erreichtes Ziel: %s\nStartgewicht: %s kg | Zielgewicht: %s kg (erreicht)",
            $goal['goal_text'] ?: 'Zielgewicht erreicht',
            $goal['start_weight'] ?? '-', $goal['target_weight'] ?? '-'
        );
        // v2.0: War das Ziel bereits unsicher, soll die KI aufs Halten/
        // Stabilisieren lenken und kein weiteres Abnehmziel vorschlagen.
        if (empty($goal['safe'])) {
            $ctx .= "\nHINWEIS: Das bisherige Zielgewicht lag unter dem gesunden Bereich. "
                . "Schlage ausschliesslich Stabilisieren, Kraftaufbau oder Wohlbefinden vor, kein weiteres Abnehmen.";
        }
        $system = "Du bist " . $role . ". Das Mitglied hat gerade sein Ziel erreicht. Schlage EIN motivierendes, gesundes Anschlussziel vor (Deutsch, max. 40 Woerter): entweder Gewicht halten/stabilisieren ODER ein neues, realistisches Etappenziel. Konkret und ermutigend, direkte Anrede (Du). Kein Markdown.";
        $suggestion = null;
        try {
            $r = AiServiceHelper::callRaw($wid, DiarySafetyHelper::withGuardrail($system), $ctx, 0.8, 200);
            if (($r['success'] ?? false) && trim($r['content'] ?? '') !== '') {
                $suggestion = trim(str_replace(['**', '##'], '', $r['content']));
            }
        } catch (\Throwable $e) { /* fail-silent */ }
        Response::success(['suggestion' => $suggestion]);
    }

    // ── WIDGET-DATEN (statisch, von CommunityWidgetController genutzt) ──
    public static function widgetData(Database $db, int $wid, int $uid): array
    {
        $self = new self();
        $today = $db->queryOne(
            "SELECT id FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND entry_date = CURDATE()",
            [$uid, $wid]
        );
        $last7 = $db->query(
            "SELECT entry_date, weight FROM diary_entries
             WHERE user_id = ? AND webapp_id = ? AND entry_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
             ORDER BY entry_date ASC",
            [$uid, $wid]
        );
        return [
            'done_today' => (bool)$today,
            'streak'     => $self->calcStreak($uid, $wid),
            'weights'    => array_values(array_filter(array_map(
                fn($r) => $r->weight !== null ? (float)$r->weight : null, $last7
            ), fn($v) => $v !== null)),
        ];
    }

    // ── INTERN ──

    /**
     * v2.0: Aktuelles Datum aus SICHT DER DATENBANK. PHP laeuft auf
     * Europe/Berlin, MySQL auf UTC — date() und CURDATE() koennen sich um
     * einen Tag unterscheiden. Alle Datums-Rechnungen muessen dieselbe Quelle
     * nutzen wie die Inserts (CURDATE()). Fail-safe: faellt auf date() zurueck.
     */
    private function today(): string
    {
        if ($this->todayCache !== null) return $this->todayCache;
        try {
            $r = $this->db->queryOne("SELECT CURDATE() AS d");
            $this->todayCache = ($r && !empty($r->d)) ? (string)$r->d : date('Y-m-d');
        } catch (\Throwable $e) {
            $this->todayCache = date('Y-m-d');
        }
        return $this->todayCache;
    }

    /** v2.0: Wochenstart (Montag) auf Basis des DB-Datums. */
    private function weekStart(): string
    {
        return date('Y-m-d', strtotime('monday this week', strtotime($this->today())));
    }

    /**
     * v2.0: Darf ein Erfolg gefeiert werden? Kombiniert Ziel-Plausibilitaet,
     * Abnehm-Tempo und Restriktions-Muster der letzten 28 Tage. Ergebnis wird
     * pro Request gecacht. Fail-safe: true (Feature faellt still aus).
     */
    private function celebrationAllowed(int $uid, int $wid, ?array $goal): bool
    {
        if ($this->celebrateCache !== null) return $this->celebrateCache;
        try {
            $rows = $this->db->query(
                "SELECT entry_date, weight, hunger, energy FROM diary_entries
                 WHERE user_id = ? AND webapp_id = ? AND entry_date >= DATE_SUB(CURDATE(), INTERVAL 28 DAY)
                 ORDER BY entry_date ASC",
                [$uid, $wid]
            );
            $this->celebrateCache = DiarySafetyHelper::mayCelebrate($goal['safe'] ?? true, $rows);
        } catch (\Throwable $e) {
            $this->celebrateCache = true;
        }
        return $this->celebrateCache;
    }

    /**
     * v1.7: Freeze-Status fuer die aktuelle Kalenderwoche (Mo-So). Liefert, ob
     * diese Woche noch ein Gnadentag verfuegbar ist. Fail-silent -> Default
     * available=true. 'applied' wird vom Aufrufer gesetzt.
     */
    private function freezeStatus(int $uid, int $wid): array
    {
        $weekStart = $this->weekStart();
        $used = false;
        try {
            $row = $this->db->queryOne(
                "SELECT id FROM diary_streak_freezes WHERE user_id = ? AND webapp_id = ? AND week_start = ? LIMIT 1",
                [$uid, $wid, $weekStart]
            );
            $used = (bool)$row;
        } catch (\Throwable $e) { /* Tabelle fehlt -> Default */ }
        return [
            'available'       => !$used,
            'used_this_week'  => $used,
            'applied'         => false,
        ];
    }

    /**
     * v1.7: Gewaehrt beim Check-in automatisch einen Gnadentag, falls GESTERN
     * kein Eintrag war, VORGESTERN aber schon, und diese Woche noch kein Freeze
     * verbraucht ist. Der Freeze wird auf das Datum GESTERN gesetzt und traegt
     * die Kalenderwoche von HEUTE (Limit "1 pro Woche"). Idempotent ueber den
     * UNIQUE-Key (user, webapp, freeze_date). Rueckgabe true = neu gewaehrt.
     * v2.0: Datumsbasis ist jetzt das DB-Datum (Timezone-Fix).
     */
    private function applyStreakFreeze(int $uid, int $wid): bool
    {
        try {
            $todayTs     = strtotime($this->today());
            $yesterday   = date('Y-m-d', strtotime('-1 day', $todayTs));
            $dayBefore   = date('Y-m-d', strtotime('-2 day', $todayTs));
            $weekStart   = $this->weekStart();

            // Nur wenn gestern KEIN Eintrag, vorgestern aber schon -> echte 1-Tages-Luecke
            $yEntry = $this->db->queryOne(
                "SELECT id FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND entry_date = ?",
                [$uid, $wid, $yesterday]
            );
            if ($yEntry) return false; // keine Luecke
            $dbEntry = $this->db->queryOne(
                "SELECT id FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND entry_date = ?",
                [$uid, $wid, $dayBefore]
            );
            if (!$dbEntry) return false; // Luecke laenger als 1 Tag -> kein Freeze

            // Schon ein Freeze diese Woche verbraucht?
            $used = $this->db->queryOne(
                "SELECT id FROM diary_streak_freezes WHERE user_id = ? AND webapp_id = ? AND week_start = ? LIMIT 1",
                [$uid, $wid, $weekStart]
            );
            if ($used) return false;

            // Freeze fuer den fehlenden Tag (gestern) setzen. INSERT IGNORE gegen Races.
            $this->db->execute(
                "INSERT IGNORE INTO diary_streak_freezes (webapp_id, user_id, freeze_date, week_start)
                 VALUES (?, ?, ?, ?)",
                [$wid, $uid, $yesterday, $weekStart]
            );
            // Nur als "neu gewaehrt" melden, wenn wirklich fuer gestern gesetzt
            $check = $this->db->queryOne(
                "SELECT id FROM diary_streak_freezes WHERE user_id = ? AND webapp_id = ? AND freeze_date = ?",
                [$uid, $wid, $yesterday]
            );
            return (bool)$check;
        } catch (\Throwable $e) {
            return false; // Tabelle fehlt / DB-Fehler -> Feature still aus
        }
    }

    /**
     * v1.5: Persoenlicher KI-Einleitungssatz fuer den geteilten Beitrag.
     * Aus Reflexion/NSV/Stimmung wird 1-2 Saetze Fliesstext in Ich-Perspektive
     * des Members (klingt nach der Person, nicht nach Formular). Fail-silent.
     */
    private function aiShareIntro(int $wid, object $e, int $dayNo, int $streak): ?string
    {
        // Nur wenn genug Substanz da ist, sonst neutrale Kopfzeile behalten
        if (empty($e->q_good) && empty($e->nsv) && empty($e->q_why) && (int)($e->mood ?? 0) === 0) {
            return null;
        }
        try {
            $system = "Du formulierst den Einstiegssatz fuer einen Community-Beitrag, den ein Mitglied ueber seinen heutigen Tagebuch-Eintrag teilt. Schreibe 1-2 kurze Saetze auf Deutsch in ICH-Perspektive des Mitglieds (nicht als Coach, nicht als KI). Warm, echt, motivierend, keine Uebertreibung, kein Marketing. Beginne mit einem passenden Emoji. Max 200 Zeichen. Nur der Satz, keine Anfuehrungszeichen, kein Markdown.";
            $ctx = sprintf(
                "Tag %d meiner Reise, %d Tage in Folge dabei.\nStimmung: %s/5 | Energie: %s/5 | Schlaf: %s/5\nWas lief gut: %s\nErfolg ohne Waage: %s\nWarum: %s",
                $dayNo, $streak,
                $e->mood ?? '-', $e->energy ?? '-', $e->sleep ?? '-',
                $e->q_good ?? '-', $e->nsv ?? '-', $e->q_why ?? '-'
            );
            $r = AiServiceHelper::callRaw($wid, DiarySafetyHelper::withGuardrail($system), $ctx, 0.8, 160);
            if (!($r['success'] ?? false) || trim($r['content'] ?? '') === '') return null;
            $line = trim($r['content']);
            $line = str_replace(['**', '##', '"'], '', $line);
            return mb_substr($line, 0, 220);
        } catch (\Throwable $ex) { return null; }
    }

    /**
     * v1.5: KI-Coach-Kommentar unter dem geteilten Erfolg. Identitaet wie in
     * SpaceAutoReplyService v3.6: user_id = Admin, is_ai_reply = 1,
     * display_name_override = "KI-Assistent von {Vorname}", fake_member_id NULL
     * -> Coach-Badge + KI-Badge. Fail-silent, blockiert das Teilen nie.
     * v2.0: $mayCelebrate steuert, ob der Fortschritt gewuerdigt werden darf.
     */
    private function aiCoachComment(int $wid, int $postId, object $e, int $streak, ?array $goal, bool $mayCelebrate = true): void
    {
        try {
            $admin = $this->db->queryOne(
                "SELECT u.id, u.name, u.first_name
                 FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
                 WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
                [$wid]
            );
            if (!$admin) return;

            $role = $this->nicheLabels($wid)['ai_role'];
            $system = "Du bist " . $role . " und kommentierst einen gerade geteilten Tagebuch-Erfolg eines Community-Mitglieds. Antworte auf Deutsch in max. 45 Woertern: wuerdige den Erfolg persoenlich, greife EIN konkretes Detail auf und gib EINEN kleinen Impuls fuer morgen. Direkte Anrede (Du). Kein Markdown, max 1 Emoji.";
            $ctx = sprintf(
                "Stimmung: %s/5 | Energie: %s/5 | Schlaf: %s/5 | %d Tage Streak\nWas lief gut: %s\nErfolg ohne Waage: %s\nZiel: %s%s",
                $e->mood ?? '-', $e->energy ?? '-', $e->sleep ?? '-', $streak,
                $e->q_good ?? '-', $e->nsv ?? '-',
                $goal['goal_text'] ?? '-',
                ($goal && $goal['progress_pct'] !== null && $mayCelebrate) ? (' (' . $goal['progress_pct'] . '%)') : ''
            );
            if (!$mayCelebrate) {
                $ctx .= "\nHINWEIS: Lobe hier keinen Gewichtsverlust und keinen Zielfortschritt. "
                    . "Wuerdige stattdessen das Dranbleiben, frage fuersorglich nach dem Befinden "
                    . "und betone ausreichendes Essen und Erholung.";
            }
            $r = AiServiceHelper::callRaw($wid, DiarySafetyHelper::withGuardrail($system), $ctx, 0.7, 200);
            if (!($r['success'] ?? false) || trim($r['content'] ?? '') === '') return;
            $reply = trim(str_replace(['**', '##'], '', $r['content']));
            if ($reply === '') return;

            $coachFirst = trim(($admin->first_name ?? '') ?: ($admin->name ?? '')) ?: 'Coach';
            $aiCoachName = 'KI-Assistent von ' . $coachFirst;

            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, content, display_name_override, is_ai_reply, created_at)
                 VALUES (?, ?, ?, ?, 1, NOW())",
                [$postId, (int)$admin->id, $reply, $aiCoachName]
            );
            if ($commentId) {
                $this->db->execute(
                    "UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?",
                    [$postId]
                );
            }
        } catch (\Throwable $ex) { error_log('[Diary] aiCoachComment: ' . $ex->getMessage()); }
    }

    /**
     * v1.4: Meilenstein-Erkennung fuer Feier-Animation. Liefert das aktuell
     * erreichte, hoechste Streak-/Fortschritts-Level (oder null). Frontend
     * feiert nur, wenn der Wert sich seit dem letzten Mal geaendert hat.
     * v2.0: Ziel-Meilensteine entfallen, wenn die Feier nicht freigegeben ist
     * (unsicheres Zielgewicht, zu schnelles Tempo, Restriktions-Muster).
     * Streak-Meilensteine bleiben — sie belohnen Dranbleiben, nicht Abnehmen.
     */
    private function milestones(int $streak, ?array $goal, bool $mayCelebrate = true): ?array
    {
        $out = null;
        // Streak-Meilensteine (exakt an der Schwelle feiern)
        $streakLevels = [100, 50, 30, 14, 7];
        foreach ($streakLevels as $lvl) {
            if ($streak === $lvl) {
                $out = ['type' => 'streak', 'value' => $lvl,
                        'label' => $lvl . " Tage in Folge \u{2014} unglaublich stark! \u{1F525}"];
                break;
            }
        }
        // Ziel-Fortschritts-Stufen (nur bei freigegebener Feier)
        if (!$out && $mayCelebrate && $goal && $goal['progress_pct'] !== null) {
            $pct = (int)$goal['progress_pct'];
            $pctLevels = [100 => "Ziel erreicht! Du hast es geschafft! \u{1F389}",
                          75  => "75% geschafft \u{2014} der Endspurt l\u{00E4}uft! \u{1F680}",
                          50  => "Halbzeit! 50% deines Ziels sind geschafft! \u{1F31F}",
                          25  => "25% geschafft \u{2014} ein starker Start! \u{1F4AA}"];
            foreach ($pctLevels as $lvl => $label) {
                if ($pct >= $lvl) {
                    $out = ['type' => 'goal', 'value' => $lvl, 'label' => $label];
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * v1.2: Ziel + Fortschritt. progress_pct = (start - aktuell) / (start - ziel),
     * geklemmt 0-100. Richtung egal (abnehmen ODER zunehmen).
     * v2.0: + height_cm, 'safe' und 'safety_note' aus DiarySafetyHelper.
     */
    private function goalWithProgress(int $uid, int $wid): ?array
    {
        try {
            $g = $this->db->queryOne(
                "SELECT goal_text, start_weight, target_weight, target_date, height_cm, completed_at FROM diary_goals WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
        } catch (\Throwable $e) { return null; }
        if (!$g) return null;

        $pct = null;
        $start  = $g->start_weight  !== null ? (float)$g->start_weight  : null;
        $target = $g->target_weight !== null ? (float)$g->target_weight : null;
        $height = isset($g->height_cm) && $g->height_cm !== null ? (int)$g->height_cm : null;
        if ($start !== null && $target !== null && abs($start - $target) > 0.01) {
            $cur = $this->db->queryOne(
                "SELECT weight FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND weight IS NOT NULL ORDER BY entry_date DESC LIMIT 1",
                [$uid, $wid]
            );
            if ($cur && $cur->weight !== null) {
                $pct = (int)round((($start - (float)$cur->weight) / ($start - $target)) * 100);
                $pct = max(0, min(100, $pct));
            }
        }
        $check = DiarySafetyHelper::targetCheck($start, $target, $height);
        return [
            'goal_text'     => $g->goal_text,
            'start_weight'  => $start,
            'target_weight' => $target,
            'target_date'   => $g->target_date,
            'height_cm'     => $height,
            'progress_pct'  => $pct,
            'completed'     => !empty($g->completed_at),
            'safe'          => $check['safe'],
            'safety_note'   => $check['reason'],
        ];
    }

    /**
     * v1.6: Zielabschluss — EINMALIG pro Ziel. Setzt completed_at atomar (nur
     * wenn noch NULL -> verhindert Doppel-Ausloesung bei parallelen Requests),
     * vergibt Bonus-Punkte und postet eine Gratulation im Wins-Space (KI-Text,
     * fail-silent). Rueckgabe true = jetzt erstmals abgeschlossen.
     * v2.0: Ist die Feier nicht freigegeben, wird das Ziel STILL abgeschlossen —
     * keine Bonus-Punkte, kein oeffentlicher Post. Das Ziel selbst bleibt
     * erhalten, nur die Belohnung entfaellt.
     */
    private function maybeCompleteGoal(int $uid, int $wid, array $goal, bool $mayCelebrate = true): bool
    {
        // Atomarer Guard: nur das erste UPDATE gewinnt (affectedRows == 1)
        try {
            $affected = $this->db->execute(
                "UPDATE diary_goals SET completed_at = NOW()
                 WHERE user_id = ? AND webapp_id = ? AND completed_at IS NULL",
                [$uid, $wid]
            );
        } catch (\Throwable $e) { return false; }
        if (!$affected) return false; // war schon abgeschlossen

        // v2.0: Ohne Freigabe still abschliessen (keine Belohnung, kein Post).
        if (!$mayCelebrate) return true;

        // 1) Bonus-Punkte
        try {
            $this->db->execute(
                "INSERT INTO gamification_points (user_id, webapp_id, points, type, reason, reference_type)
                 VALUES (?, ?, 100, 'earn', ?, 'diary_goal')",
                [$uid, $wid, 'Ziel erreicht: ' . mb_substr((string)($goal['goal_text'] ?: 'Zielgewicht'), 0, 120)]
            );
        } catch (\Throwable $e) { /* Gamification optional */ }

        // 2) Gratulations-Auto-Post im Wins-Space (fail-silent)
        try { $this->postGoalAchieved($uid, $wid, $goal); }
        catch (\Throwable $e) { error_log('[Diary] postGoalAchieved: ' . $e->getMessage()); }

        return true;
    }

    /**
     * v1.6: Gratulations-Post, wenn ein Mitglied sein Ziel erreicht. Post im
     * Namen des Members (feiert oeffentlich), KI formuliert den Text. Danach
     * legt der KI-Coach zusaetzlich einen Gratulations-Kommentar an (Wiederver-
     * wendung aiCoachComment ueber ein Pseudo-Entry). Gewichtszahlen bleiben
     * privat — nur der Ziel-Text + "geschafft" wird oeffentlich.
     */
    private function postGoalAchieved(int $uid, int $wid, array $goal): void
    {
        $role = $this->nicheLabels($wid)['ai_role'];
        $goalText = $goal['goal_text'] ?: 'mein Zielgewicht';
        $system = "Formuliere einen kurzen, freudigen Community-Beitrag (Deutsch, max. 45 Woerter) in ICH-Perspektive eines Mitglieds, das gerade sein Ziel erreicht hat. Beginne mit einem Feier-Emoji. Warm, stolz, echt, kein Marketing, kein Markdown. Nur der Text, keine Anfuehrungszeichen.";
        $content = null;
        try {
            $r = AiServiceHelper::callRaw($wid, DiarySafetyHelper::withGuardrail($system), "Erreichtes Ziel: " . $goalText, 0.85, 200);
            if (($r['success'] ?? false) && trim($r['content'] ?? '') !== '') {
                $content = trim(str_replace(['**', '##', '"'], '', $r['content']));
            }
        } catch (\Throwable $e) { /* Fallback unten */ }
        if (!$content) {
            $content = "\u{1F3C6} Geschafft! Ich habe mein Ziel erreicht: " . mb_substr($goalText, 0, 200) . " \u{2014} dranbleiben lohnt sich!";
        }

        $space = $this->db->queryOne(
            "SELECT id, name FROM community_spaces
             WHERE webapp_id = ? AND is_archived = 0 AND status = 'active'
               AND (slug LIKE '%win%' OR slug LIKE '%erfolg%' OR name LIKE '%Erfolg%' OR name LIKE '%Win%')
             ORDER BY sort_order ASC LIMIT 1",
            [$wid]
        );

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, space_id, user_id, content, media_type, is_ai_generated, moderation_status, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, 'none', 0, 'approved', NOW(), NOW())",
            [$wid, $space ? (int)$space->id : null, $uid, $content]
        );

        // KI-Coach gratuliert als Kommentar (Pseudo-Entry fuer aiCoachComment)
        if ($postId) {
            $pseudo = (object)[
                'mood' => null, 'energy' => null, 'sleep' => null,
                'q_good' => 'Ziel erreicht: ' . $goalText, 'nsv' => null,
            ];
            $this->aiCoachComment($wid, (int)$postId, $pseudo, 0, $goal, true);
        }
    }

    /**
     * v1.1: Nischen-Labels aus Widget-Config (community_widgets.config des
     * diary_checkin-Widgets). Defaults = Abnehm-Nische. Fail-silent.
     */
    private function nicheLabels(int $wid): array
    {
        $labels = [
            'title'        => "Mein Erfolgs-Tagebuch",
            'metric_label' => "Gewicht heute (kg, optional)",
            'q1'           => "Was lief heute gut?",
            'q2'           => "Was war schwer?",
            'q3'           => "Warum, glaubst du?",
            'ai_role'      => "ein empathischer Abnehm- und Gewohnheits-Coach",
        ];
        try {
            $w = $this->db->queryOne(
                "SELECT config FROM community_widgets WHERE webapp_id = ? AND widget_type = 'diary_checkin' LIMIT 1",
                [$wid]
            );
            if ($w && $w->config) {
                $cfg = json_decode($w->config, true);
                if (is_array($cfg)) {
                    foreach (array_keys($labels) as $k) {
                        if (!empty($cfg[$k]) && is_string($cfg[$k])) $labels[$k] = mb_substr($cfg[$k], 0, 200);
                    }
                }
            }
        } catch (\Throwable $e) { /* Defaults */ }
        return $labels;
    }

    /**
     * v1.7: Streak-Berechnung mit Freeze-Beruecksichtigung. Ein Tag zaehlt als
     * "vorhanden", wenn ein Eintrag ODER ein Gnadentag (diary_streak_freezes)
     * fuer dieses Datum existiert. Dadurch bricht die Serie bei einem durch
     * Freeze gedeckten Luecken-Tag nicht ab.
     * v2.0: Datumsbasis ist das DB-Datum (Timezone-Fix), Rueckwaerts-Schritte
     * ueber strtotime('-1 day') statt -86400 (DST-sicher).
     */
    private function calcStreak(int $uid, int $wid): int
    {
        $rows = $this->db->query(
            "SELECT entry_date FROM diary_entries WHERE user_id = ? AND webapp_id = ? ORDER BY entry_date DESC LIMIT 90",
            [$uid, $wid]
        );
        if (empty($rows)) return 0;

        // Freeze-Tage als Set laden (fail-silent)
        $freezes = [];
        try {
            $fr = $this->db->query(
                "SELECT freeze_date FROM diary_streak_freezes WHERE user_id = ? AND webapp_id = ?
                 ORDER BY freeze_date DESC LIMIT 90",
                [$uid, $wid]
            );
            foreach ($fr as $f) $freezes[(string)$f->freeze_date] = true;
        } catch (\Throwable $e) { /* Tabelle fehlt -> Verhalten wie v1.6 */ }

        // Menge aller "gedeckten" Tage (Eintrag oder Freeze)
        $days = [];
        foreach ($rows as $r) $days[(string)$r->entry_date] = true;
        foreach ($freezes as $d => $_) $days[$d] = true;

        // Startpunkt: heute oder gestern muss gedeckt sein, sonst Streak 0
        $todayTs   = strtotime($this->today());
        $yesterday = date('Y-m-d', strtotime('-1 day', $todayTs));
        $cursor = null;
        if (isset($days[date('Y-m-d', $todayTs)])) {
            $cursor = $todayTs;
        } elseif (isset($days[$yesterday])) {
            $cursor = strtotime('-1 day', $todayTs);
        } else {
            return 0;
        }

        // Rueckwaerts zaehlen, solange der jeweils vorige Tag gedeckt ist
        $streak = 0;
        while (isset($days[date('Y-m-d', $cursor)])) {
            $streak++;
            $cursor = strtotime('-1 day', $cursor);
        }
        return $streak;
    }

    private function awardPoints(int $uid, int $wid, int $streak, int $base, string $desc): void
    {
        $points = $base;
        if ($base === 10 && $streak > 0 && $streak % 7 === 0) $points += 25; // Wochen-Streak-Bonus
        try {
            $this->db->execute(
                "INSERT INTO gamification_points (user_id, webapp_id, points, type, reason, reference_type)
                 VALUES (?, ?, ?, 'earn', ?, 'diary_checkin')",
                [$uid, $wid, $points, $desc . " (Streak: {$streak})"]
            );
        } catch (\Throwable $e) { /* Gamification optional */ }
    }

    /**
     * v2.0: KI-Feedback mit Guardrail + Kontexthinweis bei Auffaelligkeiten.
     */
    private function aiFeedback(int $wid, int $uid, ?float $weight, ?int $mood, ?int $energy, ?int $hunger, ?int $sleep, ?string $g, ?string $b, ?string $w, ?string $nsv, ?array $goal = null): ?string
    {
        try {
            $role = $this->nicheLabels($wid)['ai_role'];
            $system = "Du bist " . $role . ". Antworte auf den heutigen Tagebuch-Eintrag in max. 60 Woertern auf Deutsch: Wuerdige die Reflexion, greife EIN konkretes Detail auf (gerne einen Schlaf-Hunger- oder Stress-Zusammenhang, oder einen Erfolg ohne Waage), gib EINEN kleinen Impuls fuer morgen. Direkte Anrede (Du).";
            $userMsg = sprintf(
                "Messwert: %s | Stimmung: %s/5 | Energie: %s/5 | Hunger: %s/5 | Schlaf: %s/5\nWas lief gut: %s\nWas war schwer: %s\nWarum: %s\nErfolg ohne Waage: %s",
                $weight ?? '-', $mood ?? '-', $energy ?? '-', $hunger ?? '-', $sleep ?? '-', $g ?? '-', $b ?? '-', $w ?? '-', $nsv ?? '-'
            );
            // Auffaelligkeiten der letzten 28 Tage als Kontext ergaenzen
            try {
                $recent = $this->db->query(
                    "SELECT entry_date, weight, hunger, energy FROM diary_entries
                     WHERE user_id = ? AND webapp_id = ? AND entry_date >= DATE_SUB(CURDATE(), INTERVAL 28 DAY)
                     ORDER BY entry_date ASC",
                    [$uid, $wid]
                );
                $userMsg .= DiarySafetyHelper::aiContextNote($goal['safe'] ?? true, $recent);
            } catch (\Throwable $ex) { /* Kontext optional */ }

            $result = AiServiceHelper::callRaw($wid, DiarySafetyHelper::withGuardrail($system), $userMsg, 0.7, 300);
            return ($result['success'] && $result['content'] !== '') ? trim($result['content']) : null;
        } catch (\Throwable $e) { return null; }
    }

    private function slider($v): ?int
    {
        if ($v === null || $v === '') return null;
        $n = (int)$v;
        return ($n >= 1 && $n <= 5) ? $n : null;
    }

    private function txt($v): ?string
    {
        if ($v === null) return null;
        $s = trim((string)$v);
        return $s !== '' ? mb_substr($s, 0, 1000) : null;
    }

    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $userId = (int)$user->sub;
        $wid = $GLOBALS['webapp_id'] ?? null;
        $webapp = $wid
            ? $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$wid])
            : $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$userId]);
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }

    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
