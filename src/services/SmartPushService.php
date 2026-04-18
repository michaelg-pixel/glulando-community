<?php
/**
 * glulando.de — Smart Push Service v2.2
 * v2.2: Error-Messages werden in agent_push_queue.error_message persistiert (Debug-Fähigkeit)
 * v2.1: Push-Icon aus webapp.push_icon_url statt hardcoded Fallback
 * v2.0: Emojis, Action-Buttons, Varianten, Tags, Urgency/FOMO
 *
 * Ruhezeiten: 22:00 - 08:00 (konfigurierbar)
 * Max Push/Tag/User: 2 (konfigurierbar)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SmartPushService
{
    private Database $db;

    private const MAX_PUSH_PER_DAY = 2;
    private const QUIET_START = 22;
    private const QUIET_END = 8;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ──────────────────────────────────────────────
    // Push Icon Resolution
    // ──────────────────────────────────────────────

    private static function resolvePushIcon(int $webappId): string
    {
        $db = Database::getInstance();
        $row = $db->query(
            "SELECT push_icon_url FROM webapps WHERE id = ? LIMIT 1",
            [$webappId]
        );
        if (!empty($row)) {
            $url = is_object($row[0]) ? ($row[0]->push_icon_url ?? '') : ($row[0]['push_icon_url'] ?? '');
            if ($url !== '' && $url !== null) return $url;
        }
        return '/assets/img/icon-192.png';
    }

    // ──────────────────────────────────────────────
    // Scheduling
    // ──────────────────────────────────────────────

    public function schedule(int $wid, int $userId, string $type, string $title, string $body, ?string $url = null, ?string $scheduledAt = null, int $creditCost = 0): ?int
    {
        $dup = $this->db->queryOne(
            "SELECT id FROM agent_push_queue WHERE webapp_id = ? AND user_id = ? AND push_type = ? AND status = 'scheduled' AND scheduled_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)",
            [$wid, $userId, $type]
        );
        if ($dup) return null;

        $today = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM agent_push_queue WHERE webapp_id = ? AND user_id = ? AND status IN ('scheduled','sent') AND DATE(scheduled_at) = CURDATE()",
            [$wid, $userId]
        );
        if (($today->cnt ?? 0) >= self::MAX_PUSH_PER_DAY) return null;

        $at = $scheduledAt ?: $this->nextAllowedTime();

        return $this->db->insert(
            "INSERT INTO agent_push_queue (webapp_id, user_id, push_type, title, body, action_url, scheduled_at, credit_cost) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$wid, $userId, $type, $title, $body, $url, $at, $creditCost]
        );
    }

    // ──────────────────────────────────────────────
    // Trigger-Methoden (conversionstarke Varianten)
    // ──────────────────────────────────────────────

    public function scheduleStreakWarning(int $wid, int $userId, string $coachName, int $currentStreak): ?int
    {
        if ($currentStreak < 2) return null;

        $variants = [
            ["title" => "{$coachName} warnt dich", "body" => "Dein {$currentStreak}-Tage-Streak bricht gleich ab! 2 Min reichen, um ihn zu retten."],
            ["title" => "{$currentStreak} Tage am Stueck!", "body" => "Das willst du doch nicht verlieren, oder? Kurz reinschauen und Streak sichern."],
            ["title" => "Streak-Alarm!", "body" => "{$currentStreak} Tage harte Arbeit stehen auf dem Spiel. Oeffne die App und bleib dran!"],
        ];

        $v = $variants[array_rand($variants)];
        return $this->schedule($wid, $userId, 'streak_warning', $v['title'], $v['body'], '/courses', $this->todayAt(18, 0));
    }

    public function scheduleInactivityNudge(int $wid, int $userId, string $coachName, int $daysInactive): ?int
    {
        if ($daysInactive < 3) return null;

        $msgs = [
            3 => [
                ["title" => "{$coachName} vermisst dich", "body" => "3 Tage ohne dich! Dein naechster Schritt ist vorbereitet und wartet auf dich."],
                ["title" => "Kurz reinschauen?", "body" => "Dein Coach hat was Neues fuer dich. Dauert nur 5 Minuten!"],
            ],
            7 => [
                ["title" => "1 Woche Pause?", "body" => "Kein Problem, jeder braucht mal eine Auszeit. Aber dein Plan wartet - starte jetzt neu durch!"],
                ["title" => "{$coachName} hat was vorbereitet", "body" => "Nach einer Woche Pause: Ich hab einen Neustart-Plan fuer dich. Schau mal rein!"],
            ],
            14 => [
                ["title" => "Wir vermissen dich!", "body" => "2 Wochen sind lang. Soll ich dir einen ganz neuen Einstieg vorschlagen? 1 Klick genuegt."],
                ["title" => "Neustart in 5 Min?", "body" => "Egal wie lange die Pause war - heute ist der perfekte Tag, um wieder anzufangen."],
            ],
        ];

        $key = $daysInactive >= 14 ? 14 : ($daysInactive >= 7 ? 7 : 3);
        $pool = $msgs[$key];
        $v = $pool[array_rand($pool)];

        return $this->schedule($wid, $userId, 'inactivity', $v['title'], $v['body'], '/dashboard');
    }

    public function scheduleDeferredReminder(int $wid, int $userId, string $coachName, string $task): ?int
    {
        $variants = [
            ["title" => "Noch offen: {$task}", "body" => "Du wolltest das erledigen. Jetzt ist ein guter Zeitpunkt - ich helfe dir dabei!"],
            ["title" => "{$coachName} erinnert dich", "body" => "\"{$task}\" steht noch auf deiner Liste. Zusammen schaffen wir das in wenigen Minuten."],
        ];

        $v = $variants[array_rand($variants)];
        return $this->schedule($wid, $userId, 'deferred_remind', $v['title'], $v['body']);
    }

    public function scheduleCourseNudge(int $wid, int $userId, string $coachName, string $courseTitle, int $pct): ?int
    {
        $remaining = 100 - $pct;

        $variants = [
            ["title" => "{$pct}% geschafft!", "body" => "Nur noch {$remaining}% bis du \"{$courseTitle}\" abschliesst. Die naechste Lektion dauert nur 10 Min!"],
            ["title" => "Weiter bei \"{$courseTitle}\"", "body" => "Du bist schon bei {$pct}%. Nicht aufhoeren wenn es spannend wird!"],
            ["title" => "Fast am Ziel!", "body" => "{$pct}% von \"{$courseTitle}\" sind durch. Mach jetzt weiter und hol dir dein Zertifikat!"],
        ];

        if ($pct >= 80) {
            $variants[] = ["title" => "So kurz vor dem Ziel!", "body" => "Noch {$remaining}% in \"{$courseTitle}\"! Du bist fast durch - jetzt nicht aufhoeren!"];
        }

        $v = $variants[array_rand($variants)];
        return $this->schedule($wid, $userId, 'course_continue', $v['title'], $v['body'], '/courses');
    }

    // ──────────────────────────────────────────────
    // Queue Processing (Rich Push Payload)
    // ──────────────────────────────────────────────

    public static function processPushQueue(): array
    {
        $db = Database::getInstance();
        $stats = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'expired' => 0];

        // v2.2: PushService-Konstruktion außerhalb des Loops, mit eigenem Try/Catch
        // Fehler wie "VAPID Keys nicht konfiguriert" werden sonst als Exception pro Push verloren
        try {
            $push = new PushService();
        } catch (\Throwable $e) {
            $msg = 'PushService-Init: ' . $e->getMessage();
            error_log("SmartPush Init-Error: " . $msg);
            // Fehler in DB persistieren für offene Queue-Einträge
            $db->execute(
                "UPDATE agent_push_queue SET error_message = ? WHERE status = 'scheduled' AND scheduled_at <= NOW()",
                [substr($msg, 0, 500)]
            );
            return $stats;
        }

        // Alte scheduled Pushes als expired markieren (>24h alt)
        $db->execute(
            "UPDATE agent_push_queue SET status = 'expired', error_message = COALESCE(error_message, 'scheduled_at >24h old — cron did not run in time') WHERE status = 'scheduled' AND scheduled_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)"
        );

        $due = $db->query(
            "SELECT * FROM agent_push_queue WHERE status = 'scheduled' AND scheduled_at <= NOW() ORDER BY scheduled_at ASC LIMIT 50"
        );

        $iconCache = [];

        foreach ($due as $item) {
            $stats['processed']++;
            $wid = (int)$item->webapp_id;

            if (!isset($iconCache[$wid])) {
                $iconCache[$wid] = self::resolvePushIcon($wid);
            }

            $payload = self::buildRichPayload($item, $iconCache[$wid]);

            try {
                $result = $push->sendToUser($item->user_id, $wid, $payload);
                if (($result['sent'] ?? 0) > 0) {
                    $db->execute(
                        "UPDATE agent_push_queue SET status = 'sent', sent_at = NOW(), error_message = NULL WHERE id = ?",
                        [$item->id]
                    );
                    $stats['sent']++;
                } else {
                    // v2.2: Fehlermeldungen aus PushService persistieren
                    $errs = $result['errors'] ?? [];
                    $errMsg = !empty($errs)
                        ? ('WebPush failed: ' . substr(implode(' | ', array_map('strval', $errs)), 0, 450))
                        : ('No subscriptions for user_id=' . $item->user_id . ' webapp_id=' . $wid);
                    $db->execute(
                        "UPDATE agent_push_queue SET status = 'expired', error_message = ? WHERE id = ?",
                        [$errMsg, $item->id]
                    );
                    $stats['failed']++;
                }
            } catch (\Throwable $e) {
                $errMsg = 'Exception: ' . substr($e->getMessage(), 0, 450);
                error_log("SmartPush Error #{$item->id}: " . $e->getMessage());
                $db->execute(
                    "UPDATE agent_push_queue SET status = 'expired', error_message = ? WHERE id = ?",
                    [$errMsg, $item->id]
                );
                $stats['failed']++;
            }
        }

        return $stats;
    }

    /**
     * Rich Payload mit Action-Buttons, Tags und Urgency.
     */
    private static function buildRichPayload(object $item, string $iconUrl = '/assets/img/icon-192.png'): array
    {
        $url = $item->action_url ?? '/dashboard';
        $type = $item->push_type ?? 'generic';

        $payload = [
            'title' => $item->title ?? 'Neue Nachricht',
            'body'  => $item->body ?? '',
            'icon'  => $iconUrl,
            'badge' => '/assets/img/icon-72.png',
            'tag'   => 'gl-' . $type . '-' . $item->webapp_id,
            'renotify' => true,
            'data'  => [
                'url' => $url,
                'actionUrls' => [
                    'open'  => $url,
                    'later' => '/dashboard',
                ],
            ],
        ];

        // Action-Buttons je nach Typ
        $actionConfig = [
            'streak_warning'  => ['open' => 'Streak retten',  'later' => 'Spaeter'],
            'inactivity'      => ['open' => 'Jetzt starten',  'later' => 'Morgen'],
            'deferred_remind' => ['open' => 'Jetzt erledigen', 'later' => 'Erinnere mich'],
            'course_continue' => ['open' => 'Weitermachen',    'later' => 'Spaeter'],
            'quiz_reminder'   => ['open' => 'Quiz starten',    'later' => 'Spaeter'],
            'welcome_day2'    => ['open' => 'Loslegen',        'later' => 'Spaeter'],
        ];

        $ac = $actionConfig[$type] ?? ['open' => 'Oeffnen', 'later' => 'Spaeter'];
        $payload['actions'] = [
            ['action' => 'open',  'title' => $ac['open']],
            ['action' => 'later', 'title' => $ac['later']],
        ];

        // Urgency bei Streak/Inactivity
        if (in_array($type, ['streak_warning', 'inactivity'])) {
            $payload['requireInteraction'] = true;
        }

        return $payload;
    }

    // ──────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────

    private function nextAllowedTime(): string
    {
        $now = new \DateTime();
        $hour = (int)$now->format('G');

        if ($hour >= self::QUIET_START) {
            $now->modify('+1 day')->setTime(9, 0);
        } elseif ($hour < self::QUIET_END) {
            $now->setTime(9, 0);
        }

        return $now->format('Y-m-d H:i:s');
    }

    private function todayAt(int $h, int $m): string
    {
        $dt = new \DateTime();
        $dt->setTime($h, $m);
        if ($dt < new \DateTime()) {
            $dt->modify('+1 day');
        }
        return $dt->format('Y-m-d H:i:s');
    }
}
