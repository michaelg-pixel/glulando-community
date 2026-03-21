<?php
/**
 * glulando.de — Smart Push Service v1.0
 * Intelligente Push-Nachrichten im Coach-Stil.
 *
 * Typen:
 *   streak_warning  — Streak droht zu brechen
 *   inactivity      — User war X Tage nicht da
 *   deferred_remind — Aufgeschobene Aufgabe erinnern
 *   course_continue — Kurs fortsetzen
 *   quiz_reminder   — Quiz noch nicht gemacht
 *   welcome_day2    — Tag 2 nach Registrierung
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
    private const QUIET_START = 22; // 22:00
    private const QUIET_END = 8;   // 08:00

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Push in Queue einreihen (wird vom Cron versendet).
     */
    public function schedule(int $wid, int $userId, string $type, string $title, string $body, ?string $url = null, ?string $scheduledAt = null, int $creditCost = 0): ?int
    {
        // Duplikat-Check: gleicher Typ fuer gleichen User in 24h
        $dup = $this->db->queryOne(
            "SELECT id FROM agent_push_queue WHERE webapp_id = ? AND user_id = ? AND push_type = ? AND status = 'scheduled' AND scheduled_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)",
            [$wid, $userId, $type]
        );
        if ($dup) return null;

        // Max-Check: nicht mehr als X pro Tag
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

    /**
     * Streak-Warnung: User hat heute noch nicht geoeffnet.
     */
    public function scheduleStreakWarning(int $wid, int $userId, string $coachName, int $currentStreak): ?int
    {
        if ($currentStreak < 2) return null; // Erst ab 2 Tagen relevant

        $title = "{$coachName}";
        $body = "Hey! Dein {$currentStreak}-Tage-Streak ist in Gefahr. Oeffne kurz die App und halte ihn am Leben!";
        return $this->schedule($wid, $userId, 'streak_warning', $title, $body, '/courses', $this->todayAt(18, 0));
    }

    /**
     * Inaktivitaet: User war X Tage nicht online.
     */
    public function scheduleInactivityNudge(int $wid, int $userId, string $coachName, int $daysInactive): ?int
    {
        if ($daysInactive < 3) return null;

        $messages = [
            3 => "Alles klar bei dir? Seit 3 Tagen nicht reingeschaut. Dein naechster Schritt wartet!",
            7 => "Eine Woche ohne dich! Ich hab neue Tipps vorbereitet. Schau mal rein.",
            14 => "2 Wochen sind lang. Soll ich dir einen frischen Einstieg vorschlagen?",
        ];

        $key = $daysInactive >= 14 ? 14 : ($daysInactive >= 7 ? 7 : 3);
        $body = $messages[$key];

        return $this->schedule($wid, $userId, 'inactivity', $coachName, $body, '/dashboard');
    }

    /**
     * Aufgeschobene Aufgabe erinnern.
     */
    public function scheduleDeferredReminder(int $wid, int $userId, string $coachName, string $task): ?int
    {
        $body = "Erinnerung: Du wolltest noch \"{$task}\" machen. Soll ich dir dabei helfen?";
        return $this->schedule($wid, $userId, 'deferred_remind', $coachName, $body);
    }

    /**
     * Kurs fortsetzen: User hat angefangen aber nicht weitergemacht.
     */
    public function scheduleCourseNudge(int $wid, int $userId, string $coachName, string $courseTitle, int $pct): ?int
    {
        $body = "Du bist bei {$pct}% in \"{$courseTitle}\". Die naechste Lektion dauert nur 10 Minuten!";
        return $this->schedule($wid, $userId, 'course_continue', $coachName, $body, '/courses');
    }

    /**
     * Cron: Faellige Push-Nachrichten versenden.
     * Aufruf: SmartPushService::processPushQueue()
     */
    public static function processPushQueue(): array
    {
        $db = Database::getInstance();
        $push = new PushService();
        $stats = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'expired' => 0];

        // Abgelaufene markieren (>24h ueberfaellig)
        $db->execute(
            "UPDATE agent_push_queue SET status = 'expired' WHERE status = 'scheduled' AND scheduled_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)"
        );

        // Faellige holen
        $due = $db->query(
            "SELECT * FROM agent_push_queue WHERE status = 'scheduled' AND scheduled_at <= NOW() ORDER BY scheduled_at ASC LIMIT 50"
        );

        foreach ($due as $item) {
            $stats['processed']++;

            $payload = [
                'title' => $item->title,
                'body' => $item->body,
                'icon' => '/assets/favicon.svg',
                'badge' => '/assets/favicon.svg',
                'data' => ['url' => $item->action_url ?? '/'],
            ];

            try {
                $result = $push->sendToUser($item->user_id, $item->webapp_id, $payload);
                if (($result['sent'] ?? 0) > 0) {
                    $db->execute("UPDATE agent_push_queue SET status = 'sent', sent_at = NOW() WHERE id = ?", [$item->id]);
                    $stats['sent']++;
                } else {
                    $db->execute("UPDATE agent_push_queue SET status = 'expired' WHERE id = ?", [$item->id]);
                    $stats['failed']++;
                }
            } catch (\Exception $e) {
                error_log("SmartPush Error #{$item->id}: " . $e->getMessage());
                $db->execute("UPDATE agent_push_queue SET status = 'expired' WHERE id = ?", [$item->id]);
                $stats['failed']++;
            }
        }

        return $stats;
    }

    /** Naechste erlaubte Sendezeit (respektiert Ruhezeiten) */
    private function nextAllowedTime(): string
    {
        $now = new \DateTime();
        $hour = (int)$now->format('G');

        if ($hour >= self::QUIET_START) {
            // Nach 22 Uhr -> morgen 09:00
            $now->modify('+1 day')->setTime(9, 0);
        } elseif ($hour < self::QUIET_END) {
            // Vor 8 Uhr -> heute 09:00
            $now->setTime(9, 0);
        }
        // Sonst: jetzt ist ok

        return $now->format('Y-m-d H:i:s');
    }

    /** Heute um bestimmte Uhrzeit */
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
