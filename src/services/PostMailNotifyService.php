<?php
/**
 * glulando.de — PostMailNotifyService v1.0 (22.08.2026)
 *
 * Schickt zu einem Community-Post zusaetzlich eine E-Mail an die Mitglieder.
 * Ergaenzt PostBroadcastService (Push + Glocke) um den dritten Kanal — z.B.
 * wenn der Admin ein Video postet und es wirklich jeder sehen soll.
 *
 * OPT-IN, ZWEITER SCHALTER: Ausgeloest nur, wenn der Admin im Composer
 * "E-Mail" aktiviert (PostController -> notify_email=1). Bewusst getrennt vom
 * Push-Toggle und standardmaessig AUS: Push kostet den Empfaenger nichts,
 * eine Mail an die ganze Liste dagegen Aufmerksamkeit und Zustellreputation.
 *
 * WARUM QUEUE STATT SOFORTVERSAND: identisch zu CoursePublishNotifyService.
 * Der Post-Request laeuft im PHP-FPM; ein synchroner Versand an alle
 * Mitglieder wuerde den Composer minutenlang blockieren und bei Timeout
 * mitten in der Liste abbrechen. Verzoegerung hier: maximal 60 Sekunden.
 *
 * DOPPELVERSAND-SCHUTZ: UNIQUE (webapp_id, post_id) in post_mail_queue.
 * Innerhalb eines Jobs sichert cursor_user_id den Wiedereinstieg nach einem
 * abgebrochenen Batch.
 *
 * E-MAIL IST WERBUNG ($marketing = true): Newsletter-Abmeldung und der
 * getrennte Werbe-Absender (MailService v3.3+) greifen. Push und Glocke
 * bleiben davon unberuehrt.
 *
 * Aufruf: cli/cron-minutely.php -> (new PostMailNotifyService)->run()
 * Enqueue: PostController::create() bei notify_email=1 (Admins).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PostMailNotifyService
{
    /** Mails pro Cron-Minute. Wie beim Kurs-Publish bewusst niedrig. */
    private const MAILS_PER_RUN = 30;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ───────────────────────────────────────────── Enqueue

    /** Job anlegen. Idempotent, fail-silent (darf das Posten nie stoppen). */
    public static function queue(int $webappId, int $postId): void
    {
        if ($webappId <= 0 || $postId <= 0) return;
        try {
            Database::getInstance()->execute(
                "INSERT IGNORE INTO post_mail_queue (webapp_id, post_id, status)
                 VALUES (?, ?, 'pending')",
                [$webappId, $postId]
            );
        } catch (\Throwable $e) {
            error_log('[PostMailNotify] queue: ' . $e->getMessage());
        }
    }

    // ───────────────────────────────────────────── Cron

    /** @return array{job:int,mailed:int,done:bool} */
    public function run(): array
    {
        $out = ['job' => 0, 'mailed' => 0, 'done' => false];

        try {
            $job = $this->db->queryOne(
                "SELECT id, webapp_id, post_id, cursor_user_id
                 FROM post_mail_queue
                 WHERE status IN ('pending','sending')
                 ORDER BY id ASC LIMIT 1"
            );
            if (!$job) return $out;

            $out['job'] = (int)$job->id;
            $wid = (int)$job->webapp_id;

            $post = $this->db->queryOne(
                "SELECT id, content, image_url, media_url, media_type, visible_user_id, archived_at
                 FROM posts WHERE id = ? AND webapp_id = ? LIMIT 1",
                [(int)$job->post_id, $wid]
            );

            // Post geloescht, archiviert oder nur fuer EINEN User sichtbar
            // (Funnel-Post) -> Job stillschweigend schliessen, nichts senden.
            if (!$post || $post->archived_at !== null || $post->visible_user_id !== null) {
                $this->finish((int)$job->id, $wid, (int)$job->post_id, '');
                $out['done'] = true;
                return $out;
            }

            $host    = $this->host($wid);
            $url     = 'https://' . $host . '/dashboard?openPost=' . (int)$post->id;
            $teaser  = $this->teaser((string)($post->content ?? ''));
            $cover   = $this->cover($post);
            $comName = $this->communityName($wid);

            $rows = $this->recipients($wid, (int)$job->cursor_user_id);
            if (!$rows) {
                $this->finish((int)$job->id, $wid, (int)$post->id, $teaser);
                $out['done'] = true;
                return $out;
            }

            $mail    = new MailService();
            $subject = $this->subject($post, $comName);
            $lastId  = (int)$job->cursor_user_id;
            $sent    = 0;
            $failed  = 0;

            foreach ($rows as $u) {
                $first = trim((string)($u->first_name ?: $u->name ?: ''));
                $html  = $this->buildHtml($first, $teaser, $cover, $url, $comName, (string)$post->media_type);
                try {
                    $ok = $mail->send((string)$u->email, $first ?: 'Mitglied', $subject, $html, '', true);
                } catch (\Throwable $e) {
                    $ok = false;
                    error_log('[PostMailNotify] mail u#' . $u->id . ': ' . $e->getMessage());
                }
                if ($ok) $sent++; else $failed++;
                $lastId = (int)$u->id;
                usleep(150000); // ~6/Sek
            }

            $this->db->execute(
                "UPDATE post_mail_queue
                    SET cursor_user_id = ?, sent_count = sent_count + ?, failed_count = failed_count + ?,
                        status = 'sending'
                  WHERE id = ?",
                [$lastId, $sent, $failed, (int)$job->id]
            );
            $out['mailed'] = $sent;

            if (count($rows) < self::MAILS_PER_RUN) {
                $this->finish((int)$job->id, $wid, (int)$post->id, $teaser);
                $out['done'] = true;
            }
        } catch (\Throwable $e) {
            error_log('[PostMailNotify] run: ' . $e->getMessage());
        }

        return $out;
    }

    // ───────────────────────────────────────────── Bausteine

    /**
     * Empfaenger: aktive, verifizierte Mitglieder dieser Community.
     * Admins/Moderatoren bleiben aussen vor (der Absender braucht seine
     * eigene Ankuendigung nicht). Sortierung nach id fuer den Cursor.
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

    /** Job abschliessen + im bestehenden Sende-Log vermerken. */
    private function finish(int $jobId, int $wid, int $postId, string $title): void
    {
        try {
            $this->db->execute("UPDATE post_mail_queue SET status = 'done' WHERE id = ?", [$jobId]);
            $row = $this->db->queryOne("SELECT sent_count FROM post_mail_queue WHERE id = ?", [$jobId]);
            $this->db->execute(
                "INSERT INTO content_notifications_sent (webapp_id, entity_type, entity_id, title, sent_count, created_at)
                 VALUES (?, 'post', ?, ?, ?, NOW())",
                [$wid, $postId, mb_substr($title, 0, 250), (int)($row->sent_count ?? 0)]
            );
        } catch (\Throwable $e) {
            error_log('[PostMailNotify] finish: ' . $e->getMessage());
        }
    }

    /** Betreff: Video wird explizit benannt, sonst neutral. */
    private function subject(object $post, string $community): string
    {
        $isVideo = in_array((string)$post->media_type, ['video', 'bunny_video'], true);
        $lead    = $isVideo ? 'Neues Video' : 'Neuer Beitrag';
        return $lead . ' in ' . mb_substr($community, 0, 80);
    }

    /** Erste sinnvolle Zeile, hart begrenzt (Mail-Teaser, kein Volltext). */
    private function teaser(string $raw): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($raw)));
        if ($clean === '') return '';
        if (mb_strlen($clean) > 300) {
            $clean = mb_substr($clean, 0, 297);
            $sp = mb_strrpos($clean, ' ');
            if ($sp !== false && $sp > 150) $clean = mb_substr($clean, 0, $sp);
            $clean .= '…';
        }
        return $clean;
    }

    /**
     * Cover-Bild. Videos laufen in E-Mails nicht — es gibt nur ein Standbild
     * mit Link. image_url ist bei Video-Posts das Thumbnail, sonst das
     * Post-Bild. Nur absolute http(s)-URLs (relative Pfade zeigen im
     * Mailclient ins Leere).
     */
    private function cover(object $post): string
    {
        foreach ([$post->image_url ?? '', ($post->media_type === 'image' ? ($post->media_url ?? '') : '')] as $c) {
            $c = trim((string)$c);
            if ($c !== '' && preg_match('#^https?://#i', $c)) return $c;
        }
        return '';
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
        return 'der Community';
    }

    /**
     * Mobil-optimiert: eine Spalte, Cover volle Breite, ein grosser Button.
     * Impressum/Abmeldelink haengt MailService::ensureLegalFooter() an —
     * hier bewusst nicht doppelt.
     */
    private function buildHtml(string $first, string $teaser, string $cover, string $url, string $community, string $mediaType): string
    {
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $f = $e($first !== '' ? $first : 'du');
        $u = $e($url);
        $c = $e($community);

        $isVideo = in_array($mediaType, ['video', 'bunny_video'], true);
        $kicker  = $isVideo ? 'Neues Video' : 'Neuer Beitrag';
        $btn     = $isVideo ? 'Video ansehen &rarr;' : 'Beitrag lesen &rarr;';

        $coverHtml = '';
        if ($cover !== '') {
            // Play-Overlay bewusst NICHT als Grafik-Hack — viele Clients
            // blockieren Bilder; der Button darunter traegt den Klick.
            $coverHtml = "<a href='{$u}'><img src='" . $e($cover) . "' alt='' width='100%' "
                       . "style='display:block;width:100%;max-width:520px;height:auto;border-radius:10px;margin:0 0 20px;'></a>";
        }

        $teaserHtml = $teaser !== ''
            ? "<p style='margin:0 0 20px;font-size:15px;line-height:1.6;color:#475569;'>" . $e($teaser) . "</p>"
            : '';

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
          . "text-transform:uppercase;letter-spacing:.6px;'>{$kicker}</p>"
          . "<p style='margin:0 0 14px;font-size:15px;line-height:1.6;color:#475569;'>"
          . "Hallo {$f}, in {$c} gibt es etwas Neues fuer dich.</p>"
          . $coverHtml
          . $teaserHtml
          . "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:0 0 22px;'>"
          . "<tr><td style='background:#10b981;border-radius:50px;'>"
          . "<a href='{$u}' style='display:inline-block;padding:15px 32px;color:#fff;"
          . "text-decoration:none;font-weight:800;font-size:16px;'>{$btn}</a></td></tr></table>"
          . "<p style='margin:0 0 8px;font-size:13px;color:#64748b;'>Falls der Button nicht funktioniert:</p>"
          . "<div style='background:#f8fafc;border-radius:8px;padding:12px 14px;word-break:break-all;'>"
          . "<a href='{$u}' style='font-size:13px;color:#1a8c63;text-decoration:none;'>{$u}</a></div>"
          . "</td></tr></table></td></tr></table></body></html>";
    }
}
