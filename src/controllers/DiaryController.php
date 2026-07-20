<?php
/**
 * DiaryController v1.1
 * v1.1: + share() (Erfolg in Wins-Space posten, opt-in, OHNE privates Foto,
 *       einmal pro Eintrag, +5 Punkte) + Nischen-Labels aus Widget-Config
 *       in status() (labels-Feld: title, metric_label, q1-q3, ai_role).
 * v1.0: Erfolgs-Tagebuch fuer Member (Nische via Widget-Config, z.B. Abnehmen).
 * - POST /diary/checkin: Upsert Tages-Eintrag (Slider mood/energy/hunger,
 *   Messwert weight, 3 Reflexionsfragen, optionales Foto) + KI-Feedback
 *   (fail-silent) + Gamification-Punkte (+10, Streak-Boni).
 * - GET  /diary/status: Heute erledigt? + Streak + 7-Tage-Sparkline + Labels.
 * - GET  /diary/entries: Liste letzte Eintraege.
 * - GET  /diary/week-summary: KI-Wochen-Rueckblick, gecacht pro Kalenderwoche.
 * - POST /diary/share: Eintrag als Community-Post teilen.
 * KI-Feedback ist als KI gekennzeichnet (ai_feedback-Feld, Frontend labelt).
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiServiceHelper;

class DiaryController
{
    private Database $db;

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
        Response::success([
            'done_today' => (bool)$today,
            'streak'     => $this->calcStreak($uid, $wid),
            'last7'      => array_map(fn($r) => [
                'date'   => $r->entry_date,
                'weight' => $r->weight !== null ? (float)$r->weight : null,
                'mood'   => $r->mood !== null ? (int)$r->mood : null,
            ], $last7),
            'labels'     => $this->nicheLabels($wid),
        ]);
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
        $qGood  = $this->txt($d['q_good'] ?? null);
        $qBad   = $this->txt($d['q_bad'] ?? null);
        $qWhy   = $this->txt($d['q_why'] ?? null);
        $photo  = isset($d['photo_url']) ? mb_substr(trim((string)$d['photo_url']), 0, 500) : null;
        if ($photo === '') $photo = null;

        $existing = $this->db->queryOne(
            "SELECT id FROM diary_entries WHERE user_id = ? AND webapp_id = ? AND entry_date = CURDATE()",
            [$uid, $wid]
        );
        $isNew = !$existing;

        if ($existing) {
            $this->db->execute(
                "UPDATE diary_entries SET weight = ?, mood = ?, energy = ?, hunger = ?, q_good = ?, q_bad = ?, q_why = ?, photo_url = COALESCE(?, photo_url) WHERE id = ?",
                [$weight, $mood, $energy, $hunger, $qGood, $qBad, $qWhy, $photo, (int)$existing->id]
            );
            $entryId = (int)$existing->id;
        } else {
            $entryId = $this->db->insert(
                "INSERT INTO diary_entries (webapp_id, user_id, entry_date, weight, mood, energy, hunger, q_good, q_bad, q_why, photo_url) VALUES (?, ?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?)",
                [$wid, $uid, $weight, $mood, $energy, $hunger, $qGood, $qBad, $qWhy, $photo]
            );
        }

        $streak = $this->calcStreak($uid, $wid);

        // Punkte nur beim ersten Check-in des Tages
        if ($isNew) $this->awardPoints($uid, $wid, $streak, 10, 'Tagebuch Check-in');

        // KI-Feedback (fail-silent, nur wenn Reflexion vorhanden)
        $feedback = null;
        if ($qGood || $qBad || $qWhy) {
            $feedback = $this->aiFeedback($wid, $weight, $mood, $energy, $hunger, $qGood, $qBad, $qWhy);
            if ($feedback) {
                $this->db->execute("UPDATE diary_entries SET ai_feedback = ? WHERE id = ?", [$feedback, $entryId]);
            }
        }

        Response::success([
            'entry_id'    => $entryId,
            'streak'      => $streak,
            'celebrate'   => $isNew && ($streak > 0 && $streak % 7 === 0),
            'ai_feedback' => $feedback,
        ], $isNew ? 'Check-in gespeichert.' : 'Eintrag aktualisiert.');
    }

    // ── EINTRAEGE ──
    public function entries(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $limit = max(1, min(60, (int)($_GET['limit'] ?? 30)));
        $rows = $this->db->query(
            "SELECT id, entry_date, weight, mood, energy, hunger, q_good, q_bad, q_why, photo_url, ai_feedback, shared_post_id
             FROM diary_entries WHERE user_id = ? AND webapp_id = ?
             ORDER BY entry_date DESC LIMIT ?",
            [(int)$user->sub, (int)$webapp->id, $limit]
        );
        Response::success(['entries' => $rows]);
    }

    // ── TEILEN (opt-in, ohne privates Foto) ──
    public function share(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $uid = (int)$user->sub; $wid = (int)$webapp->id;
        $d = $this->json();
        $entryId = (int)($d['entry_id'] ?? 0);

        $e = $this->db->queryOne(
            "SELECT id, entry_date, weight, q_good, shared_post_id FROM diary_entries WHERE id = ? AND user_id = ? AND webapp_id = ?",
            [$entryId, $uid, $wid]
        );
        if (!$e) { Response::error('Eintrag nicht gefunden.', 404); return; }
        if ($e->shared_post_id) { Response::error('Bereits geteilt.', 409); return; }

        $streak = $this->calcStreak($uid, $wid);
        $parts = ["\u{1F4D3} Tagebuch-Update:"];
        if (!empty($e->q_good)) $parts[] = mb_substr((string)$e->q_good, 0, 400);
        if ($streak >= 2) $parts[] = "\u{1F525} " . $streak . " Tage in Folge dabei!";
        $content = implode("\n\n", $parts);

        // Ziel-Space: Wins/Erfolge-Space, sonst Haupt-Feed (space_id NULL)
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
        $this->db->execute("UPDATE diary_entries SET shared_post_id = ? WHERE id = ?", [$postId, $entryId]);
        $this->awardPoints($uid, $wid, $streak, 5, 'Tagebuch-Erfolg geteilt');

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
        $weekStart = date('Y-m-d', strtotime('monday this week'));

        $cached = $this->db->queryOne(
            "SELECT summary FROM diary_week_summaries WHERE user_id = ? AND webapp_id = ? AND week_start = ?",
            [$uid, $wid, $weekStart]
        );
        if ($cached && $cached->summary) {
            Response::success(['summary' => $cached->summary, 'cached' => true]);
            return;
        }

        $rows = $this->db->query(
            "SELECT entry_date, weight, mood, energy, hunger, q_good, q_bad, q_why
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
                "%s | Gewicht: %s | Stimmung: %s/5 | Energie: %s/5 | Hunger: %s/5 | Gut: %s | Schwer: %s | Warum: %s",
                $r->entry_date, $r->weight ?? '-', $r->mood ?? '-', $r->energy ?? '-', $r->hunger ?? '-',
                mb_substr((string)($r->q_good ?? '-'), 0, 200),
                mb_substr((string)($r->q_bad ?? '-'), 0, 200),
                mb_substr((string)($r->q_why ?? '-'), 0, 200)
            );
        }

        $role = $this->nicheLabels($wid)['ai_role'];
        $system = "Du bist " . $role . ". Erstelle aus den Tagebuch-Eintraegen der letzten 7 Tage einen kurzen Wochen-Rueckblick auf Deutsch (max. 130 Woerter): 1) Erkennbare Muster (Zusammenhaenge zwischen Stimmung, Hunger, Erfolgen), 2) Groesster Erfolg der Woche, 3) Ein konkreter Tipp fuer naechste Woche. Keine medizinischen Diagnosen, keine Kalorienvorgaben, motivierender Ton, direkte Anrede (Du).";
        $result = AiServiceHelper::callRaw($wid, $system, implode("\n", $lines), 0.7, 600);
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
     * v1.1: Nischen-Labels aus Widget-Config (community_widgets.config des
     * diary_checkin-Widgets). Defaults = Abnehm-Nische. Fail-silent.
     * Config-Beispiel: {"title":"Lauf-Tagebuch","metric_label":"km heute",
     *   "q1":"...","q2":"...","q3":"...","ai_role":"ein Lauf-Coach"}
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

    private function calcStreak(int $uid, int $wid): int
    {
        $rows = $this->db->query(
            "SELECT entry_date FROM diary_entries WHERE user_id = ? AND webapp_id = ? ORDER BY entry_date DESC LIMIT 60",
            [$uid, $wid]
        );
        if (empty($rows)) return 0;
        $prev = strtotime($rows[0]->entry_date);
        $today = strtotime(date('Y-m-d'));
        if ($prev < $today - 86400) return 0; // weder heute noch gestern
        $streak = 1;
        for ($i = 1; $i < count($rows); $i++) {
            $curr = strtotime($rows[$i]->entry_date);
            if (($prev - $curr) / 86400 <= 1.5) { $streak++; $prev = $curr; }
            else break;
        }
        return $streak;
    }

    private function awardPoints(int $uid, int $wid, int $streak, int $base, string $desc): void
    {
        $points = $base;
        if ($base === 10 && $streak > 0 && $streak % 7 === 0) $points += 25; // Wochen-Streak-Bonus
        try {
            $this->db->execute(
                "INSERT INTO gamification_points (user_id, webapp_id, points, source, description, created_at)
                 VALUES (?, ?, ?, 'diary_checkin', ?, NOW())",
                [$uid, $wid, $points, $desc . " (Streak: {$streak})"]
            );
        } catch (\Throwable $e) { /* Gamification optional */ }
    }

    private function aiFeedback(int $wid, ?float $weight, ?int $mood, ?int $energy, ?int $hunger, ?string $g, ?string $b, ?string $w): ?string
    {
        try {
            $role = $this->nicheLabels($wid)['ai_role'];
            $system = "Du bist " . $role . ". Antworte auf den heutigen Tagebuch-Eintrag in max. 60 Woertern auf Deutsch: Wuerdige die Reflexion, greife EIN konkretes Detail auf, gib EINEN kleinen Impuls fuer morgen. Keine medizinischen Diagnosen, keine Kalorienvorgaben, direkte Anrede (Du).";
            $userMsg = sprintf(
                "Messwert: %s | Stimmung: %s/5 | Energie: %s/5 | Hunger: %s/5\nWas lief gut: %s\nWas war schwer: %s\nWarum: %s",
                $weight ?? '-', $mood ?? '-', $energy ?? '-', $hunger ?? '-', $g ?? '-', $b ?? '-', $w ?? '-'
            );
            $result = AiServiceHelper::callRaw($wid, $system, $userMsg, 0.7, 300);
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
