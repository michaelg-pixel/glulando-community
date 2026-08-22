<?php
/**
 * glulando.de — CoursePublishNotifyService v1.0 (22.08.2026)
 *
 * Benachrichtigt die Community, wenn der Admin einen Kurs veroeffentlicht
 * (Status draft -> published):
 *   1. Push an alle nicht stummgeschalteten Mitglieder
 *   2. In-App-Notification (Glocke)
 *   3. E-Mail mit Cover + Direktlink zum Kurs
 *
 * WARUM EINE QUEUE STATT SOFORTVERSAND: Der Publish-Klick laeuft in einem
 * PHP-FPM-Request. Bei 70+ Mitgliedern wuerde ein synchroner Mailversand die
 * Admin-Oberflaeche 60-90 Sekunden blockieren und bei Timeout mitten in der
 * Liste abbrechen — ohne Moeglichkeit, sauber weiterzumachen. Der Publish
 * legt daher nur einen Job an; der Minuten-Cron arbeitet ihn in Baetchen ab.
 * Verzoegerung: maximal 60 Sekunden.
 *
 * DOPPELVERSAND-SCHUTZ: UNIQUE (webapp_id, course_id) in course_publish_queue.
 * Ein Kurs wird also auch bei mehrfachem draft->published nur EINMAL
 * angekuendigt. Innerhalb eines Jobs sichert cursor_user_id (aufsteigende
 * user_id) ab, dass ein abgebrochener Batch nicht von vorne beginnt.
 *
 * E-MAIL IST WERBUNG ($marketing = true): Damit greift die Newsletter-
 * Abmeldung und der getrennte Werbe-Absender (MailService v3.3/3.4). Wer sich
 * abgemeldet hat, bekommt die Ankuendigung nicht — Push und Glocke bleiben
 * davon unberuehrt.
 *
 * Aufruf: cli/cron-minutely.php -> (new CoursePublishNotifyService)->run()
 * Enqueue: ContentNotificationService::notifyNewContent() (Hook im
 *          AdminCourseController v1.7 bei draft->published).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CoursePublishNotifyService
{
    /** Mails pro Cron-Minute. Bewusst niedrig — schont Mailjet-Limits. */
    private const MAILS_PER_RUN = 30;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ───────────────────────────────────────────── Enqueue

    /** Job anlegen. Idempotent, fail-silent (darf das Speichern nie stoppen). */
    public static function queue(int $webappId, int $courseId): void
    {
        if ($webappId <= 0 || $courseId <= 0) return;
        try {
            Database::getInstance()->execute(
                "INSERT IGNORE INTO course_publish_queue (webapp_id, course_id, status)
                 VALUES (?, ?, 'pending')",
                [$webappId, $courseId]
            );
        } catch (\Throwable $e) {
            error_log('[CoursePublishNotify] queue: ' . $e->getMessage());
        }
    }

    // ───────────────────────────────────────────── Cron

    /** @return array{job:int,pushed:int,mailed:int,done:bool} */
    public function run(): array
    {
        $out = ['job' => 0, 'pushed' => 0, 'mailed' => 0, 'done' => false];

        try {
            $job = $this->db->queryOne(
                "SELECT id, webapp_id, course_id, push_done, cursor_user_id
                 FROM course_publish_queue
                 WHERE status IN ('pending','sending')
                 ORDER BY id ASC LIMIT 1"
            );
            if (!$job) return $out;

            $out['job'] = (int)$job->id;
            $wid = (int)$job->webapp_id;

            $course = $this->db->queryOne(
                "SELECT id, title, slug, description, thumbnail_url, status, audience
                 FROM courses WHERE id = ? AND webapp_id = ? LIMIT 1",
                [(int)$job->course_id, $wid]
            );

            // Kurs geloescht, wieder auf draft gesetzt oder kein Community-Kurs
            // -> Job stillschweigend schliessen, nichts senden.
            if (!$course
                || (string)$course->status !== 'published'
                || (string)($course->audience ?? 'community') !== 'community') {
                $this->finish((int)$job->id, $wid, (int)$job->course_id, (string)($course->title ?? ''));
                $out['done'] = true;
                return $out;
            }

            $host  = $this->host($wid);
            $url   = 'https://' . $host . '/courses/' . rawurlencode((string)$course->slug);
            $title = (string)$course->title;

            // Schritt 1: Push + Glocke (einmalig pro Job)
            if ((int)$job->push_done === 0) {
                $out['pushed'] = $this->notifyInApp($wid, $title, $url);
                $this->db->execute(
                    "UPDATE course_publish_queue SET push_done = 1, status = 'sending' WHERE id = ?",
                    [(int)$job->id]
                );
            }

            // Schritt 2: E-Mails batchweise
            $rows = $this->recipients($wid, (int)$job->cursor_user_id);
            if (!$rows) {
                $this->finish((int)$job->id, $wid, (int)$job->course_id, $title);
                $out['done'] = true;
                return $out;
            }

            $mail    = new MailService();
            $subject = 'Neuer Kurs: ' . mb_substr($title, 0, 120);
            $lastId  = (int)$job->cursor_user_id;
            $sent    = 0;
            $failed  = 0;

            foreach ($rows as $u) {
                $first = trim((string)($u->first_name ?: $u->name ?: ''));
                $html  = $this->buildHtml(
                    $first, $title, (string)($course->description ?? ''),
                    (string)($course->thumbnail_url ?? ''), $url, $this->communityName($wid)
                );
                try {
                    $ok = $mail->send((string)$u->email, $first ?: 'Mitglied', $subject, $html, '', true);
                } catch (\Throwable $e) {
                    $ok = false;
                    error_log('[CoursePublishNotify] mail u#' . $u->id . ': ' . $e->getMessage());
                }
                if ($ok) $sent++; else $failed++;
                $lastId = (int)$u->id;
                usleep(150000); // ~6/Sek
            }

            $this->db->execute(
                "UPDATE course_publish_queue
                    SET cursor_user_id = ?, sent_count = sent_count + ?, failed_count = failed_count + ?
                  WHERE id = ?",
                [$lastId, $sent, $failed, (int)$job->id]
            );
            $out['mailed'] = $sent;

            if (count($rows) < self::MAILS_PER_RUN) {
                $this->finish((int)$job->id, $wid, (int)$job->course_id, $title);
                $out['done'] = true;
            }
        } catch (\Throwable $e) {
            error_log('[CoursePublishNotify] run: ' . $e->getMessage());
        }

        return $out;
    }

    // ───────────────────────────────────────────── Bausteine

    /**
     * Empfaenger: aktive, verifizierte Mitglieder dieser Community.
     * Admins/Moderatoren (users.role) sind bewusst aussen vor — der Absender
     * braucht seine eigene Ankuendigung nicht. Sortierung nach id, damit der
     * Cursor lueckenlos weiterlaeuft.
     */
    private function recipients(int $wid, int $afterId): array
    {
        return $this->db->query(
            "SELECT u.id, u.email, u.first_name, u.name
             FROM user_community_memberships m
             JOIN users u ON u.id = m.user_id
             WHERE m.webapp_id = ?
               AND u.id > ?
               AND u.role IN ('member','free')
               AND u.status = 'active'
               AND u.email IS NOT NULL AND u.email <> ''
               AND u.email_verified_at IS NOT NULL
             ORDER BY u.id ASC
             LIMIT " . self::MAILS_PER_RUN,
            [$wid, $afterId]
        ) ?: [];
    }

    /** Glocke + Push. Gibt die Zahl der erzeugten In-App-Eintraege zurueck. */
    private function notifyInApp(int $wid, string $title, string $url): int
    {
        $n = 0;
        $head = 'Neuer Kurs verfuegbar';
        $body = mb_substr($title, 0, 100);
        // Deep-Link relativ speichern (SPA-Route /courses/{slug}).
        $path = parse_url($url, PHP_URL_PATH) ?: '/courses';

        try {
            $members = $this->db->query(
                "SELECT DISTINCT user_id FROM user_community_memberships
                 WHERE webapp_id = ? AND (muted = 0 OR muted IS NULL)",
                [$wid]
            ) ?: [];
            foreach ($members as $m) {
                try {
                    $this->db->insert(
                        "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
                         VALUES (?, ?, 'new_course', ?, ?, ?, 0, NOW())",
                        [(int)$m->user_id, $wid, $head, $body, $path]
                    );
                    $n++;
                } catch (\Throwable $e) { /* einzelner Member darf nicht stoppen */ }
            }
        } catch (\Throwable $e) {
            error_log('[CoursePublishNotify] inapp: ' . $e->getMessage());
        }

        if (class_exists('\\Glulando\\Services\\SmartPushService')
            && method_exists('\\Glulando\\Services\\SmartPushService', 'broadcastToCommunity')) {
            try { SmartPushService::broadcastToCommunity($wid, $head, $body, $path); }
            catch (\Throwable $e) { error_log('[CoursePublishNotify] push: ' . $e->getMessage()); }
        }

        return $n;
    }

    /** Job abschliessen + im bestehenden Sende-Log vermerken. */
    private function finish(int $jobId, int $wid, int $courseId, string $title): void
    {
        try {
            $this->db->execute("UPDATE course_publish_queue SET status = 'done' WHERE id = ?", [$jobId]);
            $row = $this->db->queryOne("SELECT sent_count FROM course_publish_queue WHERE id = ?", [$jobId]);
            $this->db->execute(
                "INSERT INTO content_notifications_sent (webapp_id, entity_type, entity_id, title, sent_count, created_at)
                 VALUES (?, 'course', ?, ?, ?, NOW())",
                [$wid, $courseId, mb_substr($title, 0, 250), (int)($row->sent_count ?? 0)]
            );
        } catch (\Throwable $e) {
            error_log('[CoursePublishNotify] finish: ' . $e->getMessage());
        }
    }

    private function host(int $wid): string
    {
        try {
            $w = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ? LIMIT 1", [$wid]);
            $s = strtolower(trim((string)($w->subdomain ?? '')));
            if ($s !== '' && $s !== 'www') return $s . '.glulando.de';
        } catch (\Throwable $e) { /* Default unten */ }
        return 'glulando.de';
    }

    private function communityName(int $wid): string
    {
        try {
            $w = $this->db->queryOne("SELECT name FROM webapps WHERE id = ? LIMIT 1", [$wid]);
            $n = trim((string)($w->name ?? ''));
            if ($n !== '') return $n;
        } catch (\Throwable $e) { /* Default unten */ }
        return 'Community';
    }

    /**
     * Mobil-optimiert: eine Spalte, Cover 16:9 als volle Breite, ein grosser
     * Button. Impressum/Abmeldelink haengt MailService::ensureLegalFooter()
     * automatisch an — hier bewusst nicht doppelt.
     */
    private function buildHtml(string $first, string $title, string $desc, string $thumb, string $url, string $community): string
    {
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $f = $e($first !== '' ? $first : 'du');
        $t = $e($title);
        $u = $e($url);
        $c = $e($community);

        $intro = trim(strip_tags($desc));
        $intro = $intro !== '' ? $e(mb_substr($intro, 0, 220)) . (mb_strlen($intro) > 220 ? '&hellip;' : '') : '';

        $cover = '';
        if ($thumb !== '' && preg_match('#^https?://#i', $thumb)) {
            $cover = "<a href='{$u}'><img src='" . $e($thumb) . "' alt='" . $t . "' width='100%' "
                   . "style='display:block;width:100%;max-width:520px;height:auto;border-radius:10px;margin:0 0 20px;'></a>";
        }

        return "<!DOCTYPE html><html lang='de'><head><meta charset='utf-8'>"
          . "<meta name='viewport' content='width=device-width,initial-scale=1'></head>"
          . "<body style='margin:0;padding:0;background:#f4f4f5;"
          . "font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;'>"
          . "<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='padding:28px 14px;'>"
          . "<tr><td align='center'>"
          . "<table role='presentation' width='560' cellspacing='0' cellpadding='0' "
          . "style='max-width:560px;width:100%;background:#fff;border-radius:12px;overflow:hidden;'>"
          . "<tr><td style='background:#0f0f0f;padding:18px 22px;'>"
          . "<span style='color:#e8c97a;font-size:19px;font-weight:700;'>glulando</span></td></tr>"
          . "<tr><td style='padding:26px 22px;'>"
          . "<p style='margin:0 0 6px;font-size:13px;font-weight:700;color:#10b981;"
          . "text-transform:uppercase;letter-spacing:.6px;'>Neuer Kurs</p>"
          . "<h1 style='margin:0 0 14px;font-size:21px;line-height:1.3;color:#111827;'>{$t}</h1>"
          . $cover
          . "<p style='margin:0 0 12px;font-size:15px;line-height:1.6;color:#475569;'>"
          . "Hallo {$f}, in der {$c} ist gerade ein neuer Kurs freigeschaltet worden.</p>"
          . ($intro !== '' ? "<p style='margin:0 0 20px;font-size:15px;line-height:1.6;color:#475569;'>{$intro}</p>" : "")
          . "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:0 0 22px;'>"
          . "<tr><td style='background:#10b981;border-radius:50px;'>"
          . "<a href='{$u}' style='display:inline-block;padding:15px 32px;color:#fff;"
          . "text-decoration:none;font-weight:800;font-size:16px;'>Zum Kurs &rarr;</a></td></tr></table>"
          . "<p style='margin:0 0 8px;font-size:13px;color:#64748b;'>Falls der Button nicht funktioniert:</p>"
          . "<div style='background:#f8fafc;border-radius:8px;padding:12px 14px;word-break:break-all;'>"
          . "<a href='{$u}' style='font-size:13px;color:#1a8c63;text-decoration:none;'>{$u}</a></div>"
          . "</td></tr></table></td></tr></table></body></html>";
    }
}
