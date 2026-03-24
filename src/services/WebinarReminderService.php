<?php
/**
 * WebinarReminderService v1.0
 * Automatische Push + Email Reminder-Serie vor Webinaren.
 *
 * Trigger-Zeitpunkte:
 *   48h vorher  — Ankuendigung + Vorfreude
 *   24h vorher  — Erinnerung + Vorbereitung
 *   1h vorher   — Urgency + direkter Link
 *
 * Laeuft im Hourly-Cron.
 * Respektiert Cooldowns und versendet nur 1x pro Reminder-Stufe.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WebinarReminderService
{
    private Database $db;
    private PushService $push;
    private const REMINDER_STAGES = [
        ['hours' => 48, 'type' => 'webinar_48h'],
        ['hours' => 24, 'type' => 'webinar_24h'],
        ['hours' => 1,  'type' => 'webinar_1h'],
    ];

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->push = new PushService();
    }

    /**
     * Hauptmethode — wird vom Hourly-Cron aufgerufen.
     */
    public function run(): array
    {
        $stats = ['sent' => 0, 'skipped' => 0, 'failed' => 0];

        // Upcoming webinars mit scheduled_at in den naechsten 49 Stunden
        $webinars = $this->db->query(
            "SELECT w.id, w.webapp_id, w.title, w.scheduled_at, w.type,
                    w.slug, w.thumbnail_url,
                    wa.name as webapp_name, wa.bubble_coach_name
             FROM webinars w
             JOIN webapps wa ON wa.id = w.webapp_id
             WHERE w.status = 'upcoming'
               AND w.type = 'live'
               AND w.scheduled_at IS NOT NULL
               AND w.scheduled_at > NOW()
               AND w.scheduled_at <= DATE_ADD(NOW(), INTERVAL 49 HOUR)
             ORDER BY w.scheduled_at ASC"
        );

        foreach ($webinars as $w) {
            $hoursUntil = (strtotime($w->scheduled_at) - time()) / 3600;

            foreach (self::REMINDER_STAGES as $stage) {
                // Nur senden wenn wir im richtigen Zeitfenster sind
                if (!$this->isInWindow($hoursUntil, $stage['hours'])) continue;

                $r = $this->sendReminders($w, $stage);
                $stats['sent']    += $r['sent'];
                $stats['skipped'] += $r['skipped'];
                $stats['failed']  += $r['failed'];
            }
        }

        return $stats;
    }

    /**
     * Zeitfenster-Check: z.B. 48h-Reminder nur zwischen 49h und 47h vor Start senden.
     */
    private function isInWindow(float $hoursUntil, int $targetHours): bool
    {
        return $hoursUntil <= ($targetHours + 1) && $hoursUntil > ($targetHours - 1);
    }

    /**
     * Reminders an alle Members einer WebApp senden.
     */
    private function sendReminders(object $w, array $stage): array
    {
        $r = ['sent' => 0, 'skipped' => 0, 'failed' => 0];

        // Alle aktiven Members mit Push-Subscription
        $members = $this->db->query(
            "SELECT DISTINCT u.id, u.name, u.first_name, u.email
             FROM users u
             JOIN push_subscriptions ps ON ps.user_id = u.id AND ps.webapp_id = u.webapp_id
             WHERE u.webapp_id = ? AND u.role = 'member' AND u.active = 1
             LIMIT 2000",
            [$w->webapp_id]
        );

        foreach ($members as $m) {
            // Bereits gesendet?
            $already = $this->db->queryOne(
                "SELECT id FROM webinar_email_log
                 WHERE webinar_id = ? AND user_id = ? AND email_type = ?",
                [$w->id, $m->id, $stage['type']]
            );
            if ($already) { $r['skipped']++; continue; }

            // Push senden
            $msg = $this->buildMessage($w, $m, $stage);
            try {
                $result = $this->push->sendToUser($m->id, $w->webapp_id, [
                    'title'   => $msg['title'],
                    'body'    => $msg['body'],
                    'url'     => $msg['url'],
                    'image'   => $w->thumbnail_url ?: null,
                    'tag'     => 'webinar-' . $w->id . '-' . $stage['type'],
                    'actions' => $msg['actions'],
                ]);

                // Log
                $this->db->insert(
                    "INSERT INTO webinar_email_log
                     (webinar_id, user_id, email_type, subject, sent_at, webapp_id)
                     VALUES (?, ?, ?, ?, NOW(), ?)",
                    [$w->id, $m->id, $stage['type'], $msg['title'], $w->webapp_id]
                );

                $r['sent']++;
            } catch (\Throwable $e) {
                $r['failed']++;
            }

            usleep(20000); // 20ms Throttle
        }

        return $r;
    }

    /**
     * Stage-spezifische Nachricht bauen.
     */
    private function buildMessage(object $w, object $m, array $stage): array
    {
        $name      = $m->first_name ?: $m->name ?: 'Hey';
        $time      = date('H:i', strtotime($w->scheduled_at));
        $date      = date('d.m.', strtotime($w->scheduled_at));
        $coachName = $w->bubble_coach_name ?: $w->webapp_name ?: 'Dein Coach';
        $url       = '/webinars/' . $w->id;

        $variants = match ($stage['type']) {
            'webinar_48h' => [
                [
                    'title' => "Webinar in 2 Tagen!",
                    'body'  => "{$name}, \"{$w->title}\" startet am {$date} um {$time} Uhr. Trag dir den Termin ein!",
                ],
                [
                    'title' => "{$coachName} laedt dich ein",
                    'body'  => "\"{$w->title}\" — am {$date} um {$time} Uhr. Sei dabei!",
                ],
            ],
            'webinar_24h' => [
                [
                    'title' => "Morgen geht's los!",
                    'body'  => "{$name}, \"{$w->title}\" startet morgen um {$time} Uhr. Nicht verpassen!",
                ],
                [
                    'title' => "Erinnerung: Webinar morgen",
                    'body'  => "\"{$w->title}\" — morgen {$time} Uhr. Bereite dich vor und notiere deine Fragen.",
                ],
            ],
            'webinar_1h' => [
                [
                    'title' => "In 1 Stunde live!",
                    'body'  => "{$name}, \"{$w->title}\" startet gleich um {$time} Uhr. Klicke hier zum Beitreten!",
                ],
                [
                    'title' => "Gleich geht es los!",
                    'body'  => "Dein Webinar startet in wenigen Minuten. Jetzt einschalten!",
                ],
            ],
            default => [['title' => 'Webinar-Erinnerung', 'body' => "\"{$w->title}\" startet bald."]],
        };

        $v = $variants[array_rand($variants)];

        $actions = match ($stage['type']) {
            'webinar_1h' => [
                ['action' => 'open', 'title' => 'Jetzt beitreten'],
            ],
            default => [
                ['action' => 'open',  'title' => 'Details ansehen'],
                ['action' => 'later', 'title' => 'Spaeter'],
            ],
        };

        return [
            'title'   => $v['title'],
            'body'    => $v['body'],
            'url'     => $url,
            'actions' => $actions,
        ];
    }
}
