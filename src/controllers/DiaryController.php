<?php
/**
 * DiaryController v2.1
 * v2.1: MODE-WEICHE (Nischen-Umschaltung). Die Widget-Config
 *       (community_widgets.config, widget_type='diary_checkin') kann jetzt
 *       "mode":"money" setzen. Dann wird aus dem Abnehm-Tagebuch ein
 *       Momentum-/Umsatz-Tagebuch:
 *         - Metrik = Tages-Einnahmen statt Gewicht (Spalte weight,
 *           DECIMAL(10,2), Limit 99.999.999,99 statt 500)
 *         - water_ml  = Fokus-Minuten, meals = Aktionen des Tages (JSON)
 *           Beide werden NUR im Money-Mode geschrieben (COALESCE -> die
 *           Ernaehrungs-Patches im weight-Mode bleiben unangetastet)
 *         - hunger/sleep entfallen im UI, bleiben nullbar in der DB
 *         - DiarySafetyHelper::setMode() schaltet Guardrail und Checks um
 *           (BMI/Tempo/Hunger-Muster wuerden hier sonst Feiern faelschlich
 *           sperren: ein Umsatzrueckgang haette wie zu schneller Gewichts-
 *           verlust gewirkt)
 *         - Meilenstein "Erster Euro" beim ersten Tag mit Umsatz > 0
 *         - Alle KI-Prompts und der Teilen-Post sind mode-abhaengig
 *       boot() setzt den Mode am Anfang jeder oeffentlichen Methode, bevor
 *       irgendeine Safety-Pruefung laeuft. Ohne "mode" in der Config bleibt
 *       das Verhalten exakt wie v2.0.
 * v2.0: SICHERHEIT + BUGFIX (Zielgewicht-Plausibilitaet, Tempo-/Muster-Check,
 *       Guardrails in allen KI-Prompts, Timezone-Fix ueber MySQL CURDATE()).
 * v1.9: Share-Punkte ueber die Earn-Rule 'diary_share'.
 * v1.8: Einmalige Onboarding-Punkte 'diary_use' beim ersten Check-in.
 * v1.7: Streak-Freeze (Gnadentag, max. 1 pro Kalenderwoche).
 * v1.6: Zielabschluss + Urkunde + KI-Anschlussziel (/diary/next-goal).
 * v1.5: KI-Einleitung beim Teilen + KI-Coach-Kommentar unter dem Post.
 * v1.4: Schlaf-Slider, Non-Scale-Victory-Feld, Meilensteine.
 * v1.3: Erneutes Teilen aktualisiert den bestehenden Post.
 * v1.2: Ziel-Feature (diary_goals) + reicherer Share-Post + Foto opt-in.
 * v1.1: share() + Nischen-Labels aus Widget-Config.
 * v1.0: Erfolgs-Tagebuch fuer Member.
 * Endpoints: GET /diary/status|/entries|/week-summary|/next-goal,
 *            POST /diary/checkin|/share|/goal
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

    /** v2.1: Request-Cache fuer die Nischen-Labels inkl. Mode. */
    private ?array $labelsCache = null;

    public function __construct() { $this->db = Database::getInstance(); }

    // ── STATUS (Widget + View-Header) ──
    public function status(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub; $wid = (int)$webapp->id;
        $labels = $this->boot($wid);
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
            'labels'     => $labels,
            'mode'       => $this->mode(),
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
        $this->boot($wid);
        $d = $this->json();

        $max = $this->metricMax();
        $text   = $this->txt($d['goal_text'] ?? null);
        $start  = isset($d['start_weight'])  && $d['start_weight']  !== '' ? round((float)$d['start_weight'], 2)  : null;
        $target = isset($d['target_weight']) && $d['target_weight'] !== '' ? round((float)$d['target_weight'], 2) : null;
        // Money-Mode: Start 0 ist zulaessig (typischer Einstieg mit 0 EUR Umsatz)
        $minVal = $this->isMoney() ? 0.0 : 0.01;
        if ($start !== null  && ($start < $minVal  || $start > $max))  $start = null;
        if ($target !== null && ($target < $minVal || $target > $max)) $target = null;
        // v2.0: Koerpergroesse (optional) - nur in der Abnehm-Nische relevant.
        $height = null;
        if (!$this->isMoney() && isset($d['height_cm']) && $d['height_cm'] !== '') {
            $height = (int)$d['height_cm'];
            if ($height < 120 || $height > 250) $height = null;
        }
        $date = null;
        if (!empty($d['target_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d['target_date'])) {
            $date = (string)$d['target_date'];
        }
        if (!$text && $target === null) { Response::error('Bitte Ziel-Text oder Zielwert angeben.', 422); return; }

        // v2.0: Fehlt der Startwert, den letzten gemessenen Wert heranziehen.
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
        $this->boot($wid);
        $d = $this->json();

        $max = $this->metricMax();
        $weight = isset($d['weight']) && $d['weight'] !== '' ? round((float)$d['weight'], 2) : null;
        // Money-Mode: 0 EUR ist ein gueltiger, wichtiger Eintrag.
        if ($weight !== null) {
            $tooLow = $this->isMoney() ? ($weight < 0) : ($weight <= 0);
            if ($tooLow || $weight > $max) $weight = null;
        }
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

        // v2.1: Nur im Money-Mode geschrieben - im weight-Mode bleiben diese
        // Spalten den Ernaehrungs-Patches vorbehalten (COALESCE schuetzt sie).
        $focusMin = null; $actionsJson = null;
        if ($this->isMoney()) {
            if (isset($d['focus_min']) && $d['focus_min'] !== '') {
                $fm = (int)$d['focus_min'];
                if ($fm >= 0 && $fm <= 1440) $focusMin = $fm;
            }
            $actionsJson = $this->actionsJson($d['actions'] ?? null);
        }

        $existing = $this->db->queryOne(
            "SELECT id FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND entry_date = CURDATE()",
            [$uid, $wid]
        );
        $isNew = !$existing;

        // v2.1: "Erster Euro" - vor dem Schreiben pruefen, ob es bisher noch
        // KEINEN Tag mit Umsatz > 0 gab (der heutige Eintrag zaehlt nicht mit).
        $firstEuro = false;
        if ($this->isMoney() && $weight !== null && $weight > 0) {
            try {
                $prev = $this->db->queryOne(
                    "SELECT COUNT(*) AS c FROM diary_entries
                     WHERE user_id = ? AND webapp_id = ? AND weight > 0 AND entry_date < CURDATE()",
                    [$uid, $wid]
                );
                $firstEuro = ((int)($prev->c ?? 0)) === 0;
            } catch (\Throwable $e) { $firstEuro = false; }
        }

        if ($existing) {
            $this->db->execute(
                "UPDATE diary_entries SET weight = ?, mood = ?, energy = ?, hunger = ?, sleep = ?, q_good = ?, q_bad = ?, q_why = ?, nsv = ?,
                   photo_url = COALESCE(?, photo_url), water_ml = COALESCE(?, water_ml), meals = COALESCE(?, meals) WHERE id = ?",
                [$weight, $mood, $energy, $hunger, $sleep, $qGood, $qBad, $qWhy, $nsv, $photo, $focusMin, $actionsJson, (int)$existing->id]
            );
            $entryId = (int)$existing->id;
        } else {
            $entryId = $this->db->insert(
                "INSERT INTO diary_entries (webapp_id, user_id, entry_date, weight, mood, energy, hunger, sleep, q_good, q_bad, q_why, nsv, photo_url, water_ml, meals)
                 VALUES (?, ?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$wid, $uid, $weight, $mood, $energy, $hunger, $sleep, $qGood, $qBad, $qWhy, $nsv, $photo, $focusMin, $actionsJson]
            );
        }

        // Frische Daten -> Feier-Freigabe neu bewerten
        $this->celebrateCache = null;

        // v1.7: Vor der Streak-Berechnung ggf. einen Gnadentag gewaehren.
        $freezeApplied = false;
        if ($isNew) $freezeApplied = $this->applyStreakFreeze($uid, $wid);

        $streak = $this->calcStreak($uid, $wid);

        // Punkte nur beim ersten Check-in des Tages (belohnt das Dranbleiben).
        if ($isNew) $this->awardPoints($uid, $wid, $streak, 10, 'Tagebuch Check-in');

        // v1.8: Einmalige Onboarding-Punkte fuer die ERSTE Tagebuch-Nutzung.
        if ($isNew) {
            try { (new GamificationService())->award($wid, $uid, 'diary_use'); }
            catch (\Throwable $e) { error_log('[Diary] diary_use award: ' . $e->getMessage()); }
        }

        $goal = $this->goalWithProgress($uid, $wid);
        $mayCelebrate = $this->celebrationAllowed($uid, $wid, $goal);

        // KI-Feedback (fail-silent, nur wenn Reflexion/NSV vorhanden)
        $feedback = null;
        if ($qGood || $qBad || $qWhy || $nsv) {
            $feedback = $this->aiFeedback($wid, $uid, $weight, $mood, $energy, $hunger, $sleep, $qGood, $qBad, $qWhy, $nsv, $goal, $focusMin);
            if ($feedback) {
                $this->db->execute("UPDATE diary_entries SET ai_feedback = ? WHERE id = ?", [$feedback, $entryId]);
            }
        }

        // v1.6: Zielabschluss (idempotent).
        $goalCompleted = false;
        if ($goal && $goal['progress_pct'] !== null && $goal['progress_pct'] >= 100 && empty($goal['completed'])) {
            $goalCompleted = $this->maybeCompleteGoal($uid, $wid, $goal, $mayCelebrate);
            if ($goalCompleted) $goal['completed'] = true;
        }

        $freeze = $this->freezeStatus($uid, $wid);
        $freeze['applied'] = $freezeApplied;

        // v2.1: "Erster Euro" hat Vorrang vor dem Streak-Meilenstein.
        $milestone = $isNew ? $this->milestones($streak, $goal, $mayCelebrate) : null;
        if ($firstEuro) {
            $milestone = ['type' => 'first_euro', 'value' => 1,
                          'label' => "Dein erster Euro ist da! Ab hier ist es nur noch Wiederholung. \u{1F4B6}"];
        }

        Response::success([
            'entry_id'       => $entryId,
            'streak'         => $streak,
            'celebrate'      => $isNew && $mayCelebrate && ($streak > 0 && $streak % 7 === 0),
            'ai_feedback'    => $feedback,
            'has_photo'      => $photo !== null,
            'milestone'      => $milestone,
            'first_euro'     => $firstEuro,
            'goal_completed' => $goalCompleted && $mayCelebrate,
            'goal'           => $goal,
            'freeze'         => $freeze,
        ], $isNew ? 'Check-in gespeichert.' : 'Eintrag aktualisiert.');
    }

    // ── EINTRAEGE ──
    public function entries(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $this->boot((int)$webapp->id);
        $limit = max(1, min(60, (int)($_GET['limit'] ?? 30)));
        $rows = $this->db->query(
            "SELECT id, entry_date, weight, mood, energy, hunger, sleep, q_good, q_bad, q_why, nsv, photo_url, water_ml, meals, ai_feedback, shared_post_id
             FROM diary_entries WHERE user_id = ? AND webapp_id = ?
             ORDER BY entry_date DESC LIMIT ?",
            [(int)$user->sub, (int)$webapp->id, $limit]
        );
        Response::success(['entries' => $rows, 'mode' => $this->mode()]);
    }

    // ── TEILEN (opt-in; erneutes Teilen aktualisiert den Post) ──
    public function share(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub; $wid = (int)$webapp->id;
        $labels = $this->boot($wid);
        $d = $this->json();
        $entryId      = (int)($d['entry_id'] ?? 0);
        $includePhoto = !empty($d['include_photo']);

        $e = $this->db->queryOne(
            "SELECT id, entry_date, weight, mood, energy, hunger, sleep, q_good, q_bad, q_why, nsv, photo_url, water_ml, meals, shared_post_id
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

        // v1.5: Persoenliche KI-Einleitung (Fliesstext). Fail-silent.
        $intro = $this->aiShareIntro($wid, $e, $dayNo, $streak);
        $parts = [$intro ?: ("\u{1F4D3} Tagebuch-Update \u{2014} Tag " . $dayNo . " meiner Reise")];

        $moodIcons = [1 => "\u{1F614}", 2 => "\u{1F615}", 3 => "\u{1F610}", 4 => "\u{1F642}", 5 => "\u{1F604}"];
        $stats = [];
        if ($e->mood)   $stats[] = ($moodIcons[(int)$e->mood] ?? '') . " Stimmung " . (int)$e->mood . "/5";
        if ($e->energy) $stats[] = "\u{26A1} Energie " . (int)$e->energy . "/5";
        if ($this->isMoney()) {
            // Umsatzzahlen bleiben privat - nur die Umsetzung wird geteilt.
            if ($e->water_ml) $stats[] = "\u{23F1} " . (int)$e->water_ml . " Fokus-Minuten";
            $acts = $this->actionsList($e->meals ?? null);
            if ($acts) $stats[] = "\u{2699} " . implode(', ', array_slice($acts, 0, 4));
        } else {
            if ($e->hunger) $stats[] = "Hunger " . (int)$e->hunger . "/5";
            if ($e->sleep)  $stats[] = "\u{1F634} Schlaf " . (int)$e->sleep . "/5";
        }
        if ($stats) $parts[] = implode("  \u{00B7}  ", $stats);

        if (!empty($e->q_good)) $parts[] = "\u{2705} " . mb_substr((string)$e->q_good, 0, 400);
        $nsvLabel = $this->isMoney() ? 'Fortschritt' : 'Erfolg ohne Waage';
        if (!empty($e->nsv))    $parts[] = "\u{1F3C6} " . $nsvLabel . ": " . mb_substr((string)$e->nsv, 0, 300);

        // Ziel-Fortschritt (nur %, absolute Zahlen bleiben privat).
        $goal = $this->goalWithProgress($uid, $wid);
        $mayCelebrate = $this->celebrationAllowed($uid, $wid, $goal);
        if ($goal) {
            $fallbackGoal = $this->isMoney() ? 'Mein Umsatzziel erreichen' : 'Zielgewicht erreichen';
            $gLine = "\u{1F3AF} Mein Ziel: " . ($goal['goal_text'] ?: $fallbackGoal);
            if ($goal['progress_pct'] !== null && $mayCelebrate) $gLine .= " \u{2014} " . $goal['progress_pct'] . "% geschafft!";
            $parts[] = $gLine;
        }

        if ($streak >= 2) $parts[] = "\u{1F525} " . $streak . " Tage in Folge dabei!";
        $content = implode("\n\n", $parts);

        // Foto nur mit explizitem Opt-in
        $mediaUrl  = ($includePhoto && !empty($e->photo_url)) ? (string)$e->photo_url : null;
        $mediaType = $mediaUrl ? 'image' : 'none';

        // v1.3: Update-Pfad - bestehenden Post aktualisieren, keine neuen Punkte
        if ($existingPostId) {
            $this->db->execute(
                "UPDATE posts SET content = ?, media_url = ?, media_type = ?, last_activity_at = NOW() WHERE id = ?",
                [$content, $mediaUrl, $mediaType, $existingPostId]
            );
            Response::success(['post_id' => $existingPostId, 'updated' => true], 'Geteilter Beitrag aktualisiert.');
            return;
        }

        $space = $this->winSpace($wid);

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, space_id, user_id, content, media_url, media_type, is_ai_generated, moderation_status, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, 'approved', NOW(), NOW())",
            [$wid, $space ? (int)$space->id : null, $uid, $content, $mediaUrl, $mediaType]
        );
        $this->db->execute("UPDATE diary_entries SET shared_post_id = ? WHERE id = ?", [$postId, $entryId]);

        // v1.9: Punkte fuers Teilen ueber die Earn-Rule 'diary_share'.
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
        $this->boot($wid);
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
            "SELECT entry_date, weight, mood, energy, hunger, sleep, q_good, q_bad, q_why, nsv, water_ml, meals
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
            if ($this->isMoney()) {
                $acts = $this->actionsList($r->meals ?? null);
                $lines[] = sprintf(
                    "%s | Einnahmen: %s EUR | Fokus: %s Min | Stimmung: %s/5 | Energie: %s/5 | Aktionen: %s | Lief gut: %s | Blockade: %s | Warum: %s | Fortschritt: %s",
                    $r->entry_date, $r->weight ?? '-', $r->water_ml ?? '-', $r->mood ?? '-', $r->energy ?? '-',
                    $acts ? implode(', ', $acts) : '-',
                    mb_substr((string)($r->q_good ?? '-'), 0, 200),
                    mb_substr((string)($r->q_bad ?? '-'), 0, 200),
                    mb_substr((string)($r->q_why ?? '-'), 0, 200),
                    mb_substr((string)($r->nsv ?? '-'), 0, 200)
                );
            } else {
                $lines[] = sprintf(
                    "%s | Gewicht: %s | Stimmung: %s/5 | Energie: %s/5 | Hunger: %s/5 | Schlaf: %s/5 | Gut: %s | Schwer: %s | Warum: %s | Erfolg-ohne-Waage: %s",
                    $r->entry_date, $r->weight ?? '-', $r->mood ?? '-', $r->energy ?? '-', $r->hunger ?? '-', $r->sleep ?? '-',
                    mb_substr((string)($r->q_good ?? '-'), 0, 200),
                    mb_substr((string)($r->q_bad ?? '-'), 0, 200),
                    mb_substr((string)($r->q_why ?? '-'), 0, 200),
                    mb_substr((string)($r->nsv ?? '-'), 0, 200)
                );
            }
        }
        $goal = $this->goalWithProgress($uid, $wid);
        if ($goal) {
            $fallbackGoal = $this->isMoney() ? 'Umsatzziel erreichen' : 'Zielgewicht erreichen';
            $lines[] = "ZIEL des Users: " . ($goal['goal_text'] ?: $fallbackGoal) .
                ($goal['progress_pct'] !== null ? " (Fortschritt: " . $goal['progress_pct'] . "%)" : "");
        }
        $note = DiarySafetyHelper::aiContextNote($goal['safe'] ?? true, $rows);
        if ($note !== '') $lines[] = $note;

        $role = $this->labels()['ai_role'];
        if ($this->isMoney()) {
            $system = "Du bist " . $role . ". Erstelle aus den Tagebuch-Eintraegen der letzten 7 Tage einen kurzen Wochen-Rueckblick auf Deutsch (max. 140 Woerter): 1) Welche Aktionen standen zeitlich VOR Einnahmen oder sichtbarem Fortschritt - benenne den erkennbaren Zusammenhang, 2) Groesster Umsetzungs-Erfolg der Woche (auch ohne Umsatz), 3) EINE konkrete Fokus-Aktion fuer naechste Woche, bezogen auf das Ziel des Users. Motivierender, pragmatischer Ton, direkte Anrede (Du).";
        } else {
            $system = "Du bist " . $role . ". Erstelle aus den Tagebuch-Eintraegen der letzten 7 Tage einen kurzen Wochen-Rueckblick auf Deutsch (max. 140 Woerter): 1) Erkennbare Muster (Zusammenhaenge zwischen Schlaf, Stimmung, Hunger, Erfolgen), 2) Groesster Erfolg der Woche (auch Erfolge ohne Waage wuerdigen), 3) Ein konkreter Tipp fuer naechste Woche, bezogen auf das Ziel des Users falls vorhanden. Motivierender Ton, direkte Anrede (Du).";
        }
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
        $this->boot($wid);
        $goal = $this->goalWithProgress($uid, $wid);
        if (!$goal) { Response::success(['suggestion' => null]); return; }

        $role = $this->labels()['ai_role'];
        if ($this->isMoney()) {
            $ctx = sprintf(
                "Erreichtes Ziel: %s\nStart: %s EUR | Ziel: %s EUR (erreicht)",
                $goal['goal_text'] ?: 'Umsatzziel erreicht',
                $goal['start_weight'] ?? '-', $goal['target_weight'] ?? '-'
            );
            $system = "Du bist " . $role . ". Das Mitglied hat gerade sein Ziel erreicht. Schlage EIN motivierendes, realistisches Anschlussziel vor (Deutsch, max. 40 Woerter): entweder das Ergebnis stabilisieren und wiederholbar machen ODER ein naechstes Etappenziel. Konkret und ermutigend, direkte Anrede (Du). Nenne keine Zahlen als Versprechen. Kein Markdown.";
        } else {
            $ctx = sprintf(
                "Erreichtes Ziel: %s\nStartgewicht: %s kg | Zielgewicht: %s kg (erreicht)",
                $goal['goal_text'] ?: 'Zielgewicht erreicht',
                $goal['start_weight'] ?? '-', $goal['target_weight'] ?? '-'
            );
            if (empty($goal['safe'])) {
                $ctx .= "\nHINWEIS: Das bisherige Zielgewicht lag unter dem gesunden Bereich. "
                    . "Schlage ausschliesslich Stabilisieren, Kraftaufbau oder Wohlbefinden vor, kein weiteres Abnehmen.";
            }
            $system = "Du bist " . $role . ". Das Mitglied hat gerade sein Ziel erreicht. Schlage EIN motivierendes, gesundes Anschlussziel vor (Deutsch, max. 40 Woerter): entweder Gewicht halten/stabilisieren ODER ein neues, realistisches Etappenziel. Konkret und ermutigend, direkte Anrede (Du). Kein Markdown.";
        }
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
            'mode'       => $self->boot($wid)['mode'] ?? 'weight',
            'weights'    => array_values(array_filter(array_map(
                fn($r) => $r->weight !== null ? (float)$r->weight : null, $last7
            ), fn($v) => $v !== null)),
        ];
    }

    // ── INTERN ──

    /**
     * v2.1: Initialisiert den Request: laedt die Nischen-Labels und setzt den
     * Mode im DiarySafetyHelper. MUSS am Anfang jeder oeffentlichen Methode
     * laufen, bevor eine Safety-Pruefung greift.
     */
    private function boot(int $wid): array
    {
        $labels = $this->nicheLabels($wid);
        DiarySafetyHelper::setMode($labels['mode']);
        return $labels;
    }

    /** v2.1: Labels aus dem Request-Cache (boot() muss vorher gelaufen sein). */
    private function labels(): array
    {
        return $this->labelsCache ?? $this->defaultLabels();
    }

    private function mode(): string
    {
        return $this->labels()['mode'] === 'money' ? 'money' : 'weight';
    }

    private function isMoney(): bool
    {
        return $this->mode() === 'money';
    }

    /** Obergrenze fuer den Metrik-Wert (Gewicht kg bzw. Umsatz EUR). */
    private function metricMax(): float
    {
        return $this->isMoney() ? 99999999.99 : 500.0;
    }

    /**
     * v2.1: Aktionen-Chips als JSON normalisieren (max. 10 Eintraege a 40
     * Zeichen). Leere Liste -> null (COALESCE laesst den Bestand stehen).
     */
    private function actionsJson($v): ?string
    {
        if (!is_array($v)) return null;
        $out = [];
        foreach ($v as $a) {
            if (!is_string($a) && !is_numeric($a)) continue;
            $s = trim((string)$a);
            if ($s === '') continue;
            $out[] = mb_substr($s, 0, 40);
            if (count($out) >= 10) break;
        }
        if (!$out) return null;
        $json = json_encode(array_values(array_unique($out)), JSON_UNESCAPED_UNICODE);
        return $json !== false ? $json : null;
    }

    /** Gegenstueck zu actionsJson(): JSON -> Liste. Fail-safe leeres Array. */
    private function actionsList($raw): array
    {
        if ($raw === null || $raw === '') return [];
        $v = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($v)) return [];
        $out = [];
        foreach ($v as $a) {
            if (is_string($a) && trim($a) !== '') $out[] = mb_substr(trim($a), 0, 40);
        }
        return $out;
    }

    /** Wins-/Erfolge-Space der Community (Fallback: Haupt-Feed). */
    private function winSpace(int $wid): ?object
    {
        return $this->db->queryOne(
            "SELECT id, name FROM community_spaces
             WHERE webapp_id = ? AND is_archived = 0 AND status = 'active'
               AND (slug LIKE '%win%' OR slug LIKE '%erfolg%' OR name LIKE '%Erfolg%' OR name LIKE '%Win%')
             ORDER BY sort_order ASC LIMIT 1",
            [$wid]
        );
    }

    /**
     * v2.0: Aktuelles Datum aus SICHT DER DATENBANK (Timezone-Fix).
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
     * v2.0: Darf ein Erfolg gefeiert werden? Im Money-Mode immer true
     * (DiarySafetyHelper entscheidet). Fail-safe: true.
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
     * v1.7: Freeze-Status fuer die aktuelle Kalenderwoche (Mo-So).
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
            'available'      => !$used,
            'used_this_week' => $used,
            'applied'        => false,
        ];
    }

    /**
     * v1.7: Gnadentag beim Check-in, wenn genau EIN Tag fehlt und diese Woche
     * noch kein Freeze verbraucht ist. Idempotent, fail-silent.
     */
    private function applyStreakFreeze(int $uid, int $wid): bool
    {
        try {
            $todayTs     = strtotime($this->today());
            $yesterday   = date('Y-m-d', strtotime('-1 day', $todayTs));
            $dayBefore   = date('Y-m-d', strtotime('-2 day', $todayTs));
            $weekStart   = $this->weekStart();

            $yEntry = $this->db->queryOne(
                "SELECT id FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND entry_date = ?",
                [$uid, $wid, $yesterday]
            );
            if ($yEntry) return false; // keine Luecke
            $dbEntry = $this->db->queryOne(
                "SELECT id FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND entry_date = ?",
                [$uid, $wid, $dayBefore]
            );
            if (!$dbEntry) return false; // Luecke laenger als 1 Tag

            $used = $this->db->queryOne(
                "SELECT id FROM diary_streak_freezes WHERE user_id = ? AND webapp_id = ? AND week_start = ? LIMIT 1",
                [$uid, $wid, $weekStart]
            );
            if ($used) return false;

            $this->db->execute(
                "INSERT IGNORE INTO diary_streak_freezes (webapp_id, user_id, freeze_date, week_start)
                 VALUES (?, ?, ?, ?)",
                [$wid, $uid, $yesterday, $weekStart]
            );
            $check = $this->db->queryOne(
                "SELECT id FROM diary_streak_freezes WHERE user_id = ? AND webapp_id = ? AND freeze_date = ?",
                [$uid, $wid, $yesterday]
            );
            return (bool)$check;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * v1.5: Persoenlicher KI-Einleitungssatz fuer den geteilten Beitrag.
     */
    private function aiShareIntro(int $wid, object $e, int $dayNo, int $streak): ?string
    {
        if (empty($e->q_good) && empty($e->nsv) && empty($e->q_why) && (int)($e->mood ?? 0) === 0) {
            return null;
        }
        try {
            $system = "Du formulierst den Einstiegssatz fuer einen Community-Beitrag, den ein Mitglied ueber seinen heutigen Tagebuch-Eintrag teilt. Schreibe 1-2 kurze Saetze auf Deutsch in ICH-Perspektive des Mitglieds (nicht als Coach, nicht als KI). Warm, echt, motivierend, keine Uebertreibung, kein Marketing. Beginne mit einem passenden Emoji. Max 200 Zeichen. Nur der Satz, keine Anfuehrungszeichen, kein Markdown.";
            if ($this->isMoney()) {
                $acts = $this->actionsList($e->meals ?? null);
                $ctx = sprintf(
                    "Tag %d meiner Reise, %d Tage in Folge dabei.\nStimmung: %s/5 | Energie: %s/5 | Fokus: %s Min\nAktionen: %s\nWas lief gut: %s\nFortschritt: %s\nWarum: %s",
                    $dayNo, $streak,
                    $e->mood ?? '-', $e->energy ?? '-', $e->water_ml ?? '-',
                    $acts ? implode(', ', $acts) : '-',
                    $e->q_good ?? '-', $e->nsv ?? '-', $e->q_why ?? '-'
                );
                $system .= " Nenne keine Umsatzzahlen und keine Verdienstversprechen.";
            } else {
                $ctx = sprintf(
                    "Tag %d meiner Reise, %d Tage in Folge dabei.\nStimmung: %s/5 | Energie: %s/5 | Schlaf: %s/5\nWas lief gut: %s\nErfolg ohne Waage: %s\nWarum: %s",
                    $dayNo, $streak,
                    $e->mood ?? '-', $e->energy ?? '-', $e->sleep ?? '-',
                    $e->q_good ?? '-', $e->nsv ?? '-', $e->q_why ?? '-'
                );
            }
            $r = AiServiceHelper::callRaw($wid, DiarySafetyHelper::withGuardrail($system), $ctx, 0.8, 160);
            if (!($r['success'] ?? false) || trim($r['content'] ?? '') === '') return null;
            $line = trim($r['content']);
            $line = str_replace(['**', '##', '"'], '', $line);
            return mb_substr($line, 0, 220);
        } catch (\Throwable $ex) { return null; }
    }

    /**
     * v1.5: KI-Coach-Kommentar unter dem geteilten Erfolg. Fail-silent.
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

            $role = $this->labels()['ai_role'];
            $system = "Du bist " . $role . " und kommentierst einen gerade geteilten Tagebuch-Erfolg eines Community-Mitglieds. Antworte auf Deutsch in max. 45 Woertern: wuerdige den Erfolg persoenlich, greife EIN konkretes Detail auf und gib EINEN kleinen Impuls fuer morgen. Direkte Anrede (Du). Kein Markdown, max 1 Emoji.";
            if ($this->isMoney()) {
                $acts = $this->actionsList($e->meals ?? null);
                $ctx = sprintf(
                    "Stimmung: %s/5 | Energie: %s/5 | Fokus: %s Min | %d Tage Streak\nAktionen: %s\nWas lief gut: %s\nFortschritt: %s\nZiel: %s%s",
                    $e->mood ?? '-', $e->energy ?? '-', $e->water_ml ?? '-', $streak,
                    $acts ? implode(', ', $acts) : '-',
                    $e->q_good ?? '-', $e->nsv ?? '-',
                    $goal['goal_text'] ?? '-',
                    ($goal && $goal['progress_pct'] !== null && $mayCelebrate) ? (' (' . $goal['progress_pct'] . '%)') : ''
                );
            } else {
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
     * v1.4: Meilenstein-Erkennung fuer die Feier-Animation.
     */
    private function milestones(int $streak, ?array $goal, bool $mayCelebrate = true): ?array
    {
        $out = null;
        $streakLevels = [100, 50, 30, 14, 7];
        foreach ($streakLevels as $lvl) {
            if ($streak === $lvl) {
                $out = ['type' => 'streak', 'value' => $lvl,
                        'label' => $lvl . " Tage in Folge \u{2014} unglaublich stark! \u{1F525}"];
                break;
            }
        }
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
     * geklemmt 0-100. Richtung egal (abnehmen ODER zunehmen, sinken ODER steigen).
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
            $cur = $this->currentMetric($uid, $wid);
            if ($cur !== null) {
                $pct = (int)round((($start - $cur) / ($start - $target)) * 100);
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
     * v2.1: Aktueller Metrik-Wert fuer den Ziel-Fortschritt.
     * weight-Mode: letzter gemessener Wert (Momentaufnahme).
     * money-Mode : Summe der letzten 30 Tage (Monatsumsatz) - ein einzelner
     *              Tagesumsatz waere als Vergleich zu einem Monatsziel sinnlos.
     */
    private function currentMetric(int $uid, int $wid): ?float
    {
        if ($this->isMoney()) {
            try {
                $r = $this->db->queryOne(
                    "SELECT SUM(weight) AS s FROM diary_entries
                     WHERE user_id = ? AND webapp_id = ? AND weight IS NOT NULL
                       AND entry_date >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)",
                    [$uid, $wid]
                );
                return ($r && $r->s !== null) ? (float)$r->s : null;
            } catch (\Throwable $e) { return null; }
        }
        $cur = $this->db->queryOne(
            "SELECT weight FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND weight IS NOT NULL ORDER BY entry_date DESC LIMIT 1",
            [$uid, $wid]
        );
        return ($cur && $cur->weight !== null) ? (float)$cur->weight : null;
    }

    /**
     * v1.6: Zielabschluss - EINMALIG pro Ziel (atomarer Guard).
     */
    private function maybeCompleteGoal(int $uid, int $wid, array $goal, bool $mayCelebrate = true): bool
    {
        try {
            $affected = $this->db->execute(
                "UPDATE diary_goals SET completed_at = NOW()
                 WHERE user_id = ? AND webapp_id = ? AND completed_at IS NULL",
                [$uid, $wid]
            );
        } catch (\Throwable $e) { return false; }
        if (!$affected) return false; // war schon abgeschlossen

        if (!$mayCelebrate) return true;

        // 1) Bonus-Punkte
        try {
            $this->db->execute(
                "INSERT INTO gamification_points (user_id, webapp_id, points, type, reason, reference_type)
                 VALUES (?, ?, 100, 'earn', ?, 'diary_goal')",
                [$uid, $wid, 'Ziel erreicht: ' . mb_substr((string)($goal['goal_text'] ?: 'Zielwert'), 0, 120)]
            );
        } catch (\Throwable $e) { /* Gamification optional */ }

        // 2) Gratulations-Auto-Post im Wins-Space (fail-silent)
        try { $this->postGoalAchieved($uid, $wid, $goal); }
        catch (\Throwable $e) { error_log('[Diary] postGoalAchieved: ' . $e->getMessage()); }

        return true;
    }

    /**
     * v1.6: Gratulations-Post, wenn ein Mitglied sein Ziel erreicht.
     * Absolute Zahlen bleiben privat - nur der Ziel-Text wird oeffentlich.
     */
    private function postGoalAchieved(int $uid, int $wid, array $goal): void
    {
        $goalText = $goal['goal_text'] ?: ($this->isMoney() ? 'mein Umsatzziel' : 'mein Zielgewicht');
        $system = "Formuliere einen kurzen, freudigen Community-Beitrag (Deutsch, max. 45 Woerter) in ICH-Perspektive eines Mitglieds, das gerade sein Ziel erreicht hat. Beginne mit einem Feier-Emoji. Warm, stolz, echt, kein Marketing, kein Markdown. Nur der Text, keine Anfuehrungszeichen.";
        if ($this->isMoney()) $system .= " Nenne keine konkreten Umsatzzahlen.";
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

        $space = $this->winSpace($wid);

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, space_id, user_id, content, media_type, is_ai_generated, moderation_status, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, 'none', 0, 'approved', NOW(), NOW())",
            [$wid, $space ? (int)$space->id : null, $uid, $content]
        );

        if ($postId) {
            $pseudo = (object)[
                'mood' => null, 'energy' => null, 'sleep' => null, 'water_ml' => null, 'meals' => null,
                'q_good' => 'Ziel erreicht: ' . $goalText, 'nsv' => null,
            ];
            $this->aiCoachComment($wid, (int)$postId, $pseudo, 0, $goal, true);
        }
    }

    /** v2.1: Default-Labels (Abnehm-Nische, Verhalten wie v2.0). */
    private function defaultLabels(): array
    {
        return [
            'mode'               => 'weight',
            'unit'               => 'kg',
            'title'              => "Mein Erfolgs-Tagebuch",
            'metric_label'       => "Gewicht heute (kg, optional)",
            'metric_placeholder' => "z.B. 78,4",
            'q1'                 => "Was lief heute gut?",
            'q2'                 => "Was war schwer?",
            'q3'                 => "Warum, glaubst du?",
            'nsv_label'          => "Erfolg ohne Waage",
            'nsv_hint'           => "z.B. Hose sitzt lockerer, mehr Energie, 7.000 Schritte",
            'focus_label'        => "Fokus-Minuten heute",
            'actions_label'      => "Was hast du heute umgesetzt?",
            'goal_label'         => "Mein Ziel",
            'goal_start_label'   => "Startgewicht (kg)",
            'goal_target_label'  => "Zielgewicht (kg)",
            'ai_role'            => "ein empathischer Abnehm- und Gewohnheits-Coach",
        ];
    }

    /**
     * v1.1: Nischen-Labels aus Widget-Config (community_widgets.config des
     * diary_checkin-Widgets). Defaults = Abnehm-Nische. Fail-silent.
     * v2.1: + 'mode' und die zusaetzlichen Money-Labels, Request-Cache.
     */
    private function nicheLabels(int $wid): array
    {
        if ($this->labelsCache !== null) return $this->labelsCache;
        $labels = $this->defaultLabels();
        try {
            $w = $this->db->queryOne(
                "SELECT config FROM community_widgets WHERE webapp_id = ? AND widget_type = 'diary_checkin' LIMIT 1",
                [$wid]
            );
            if ($w && $w->config) {
                $cfg = json_decode($w->config, true);
                if (is_array($cfg)) {
                    foreach (array_keys($labels) as $k) {
                        if (!empty($cfg[$k]) && is_string($cfg[$k])) $labels[$k] = mb_substr($cfg[$k], 0, 300);
                    }
                }
            }
        } catch (\Throwable $e) { /* Defaults */ }
        $labels['mode'] = ($labels['mode'] === 'money') ? 'money' : 'weight';
        $this->labelsCache = $labels;
        return $labels;
    }

    /**
     * v1.7: Streak-Berechnung mit Freeze-Beruecksichtigung.
     */
    private function calcStreak(int $uid, int $wid): int
    {
        $rows = $this->db->query(
            "SELECT entry_date FROM diary_entries WHERE user_id = ? AND webapp_id = ? ORDER BY entry_date DESC LIMIT 90",
            [$uid, $wid]
        );
        if (empty($rows)) return 0;

        $freezes = [];
        try {
            $fr = $this->db->query(
                "SELECT freeze_date FROM diary_streak_freezes WHERE user_id = ? AND webapp_id = ?
                 ORDER BY freeze_date DESC LIMIT 90",
                [$uid, $wid]
            );
            foreach ($fr as $f) $freezes[(string)$f->freeze_date] = true;
        } catch (\Throwable $e) { /* Tabelle fehlt -> Verhalten wie v1.6 */ }

        $days = [];
        foreach ($rows as $r) $days[(string)$r->entry_date] = true;
        foreach ($freezes as $d => $_) $days[$d] = true;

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
     * v2.1: mode-abhaengiger Prompt und Datensatz.
     */
    private function aiFeedback(int $wid, int $uid, ?float $weight, ?int $mood, ?int $energy, ?int $hunger, ?int $sleep, ?string $g, ?string $b, ?string $w, ?string $nsv, ?array $goal = null, ?int $focusMin = null): ?string
    {
        try {
            $role = $this->labels()['ai_role'];
            if ($this->isMoney()) {
                $system = "Du bist " . $role . ". Antworte auf den heutigen Tagebuch-Eintrag in max. 60 Woertern auf Deutsch: Wuerdige die Umsetzung (nicht die Hoehe des Umsatzes), greife EIN konkretes Detail auf und nenne EINEN kleinen, konkreten Schritt fuer morgen. Direkte Anrede (Du).";
                $userMsg = sprintf(
                    "Einnahmen heute: %s EUR | Fokus: %s Min | Stimmung: %s/5 | Energie: %s/5\nWas hat funktioniert: %s\nWas hat blockiert: %s\nWoran lag es: %s\nFortschritt ohne Umsatz: %s",
                    $weight === null ? '-' : number_format($weight, 2, ',', '.'),
                    $focusMin ?? '-', $mood ?? '-', $energy ?? '-', $g ?? '-', $b ?? '-', $w ?? '-', $nsv ?? '-'
                );
            } else {
                $system = "Du bist " . $role . ". Antworte auf den heutigen Tagebuch-Eintrag in max. 60 Woertern auf Deutsch: Wuerdige die Reflexion, greife EIN konkretes Detail auf (gerne einen Schlaf-Hunger- oder Stress-Zusammenhang, oder einen Erfolg ohne Waage), gib EINEN kleinen Impuls fuer morgen. Direkte Anrede (Du).";
                $userMsg = sprintf(
                    "Messwert: %s | Stimmung: %s/5 | Energie: %s/5 | Hunger: %s/5 | Schlaf: %s/5\nWas lief gut: %s\nWas war schwer: %s\nWarum: %s\nErfolg ohne Waage: %s",
                    $weight ?? '-', $mood ?? '-', $energy ?? '-', $hunger ?? '-', $sleep ?? '-', $g ?? '-', $b ?? '-', $w ?? '-', $nsv ?? '-'
                );
            }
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
