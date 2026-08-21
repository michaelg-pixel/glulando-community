<?php
/**
 * glulando.de — PostBroadcastService v1.3
 * v1.3 (2026-08-21): TAGES-CAP FUER DEN PUSH-KANAL + Logging in push_send_log.
 *      Anlass: Die Workshop-Slots laufen alle 5 Minuten. Nach jedem Slot
 *      wandert ein Follow-up-Post ("hier ist dein Geschenk") in den Feed, und
 *      seit member-wa-notify-members-toggle.js v1.4 steht das Benachrichtigen-
 *      Toggle standardmaessig auf AN. An einem Promo-Tag mit ein paar hundert
 *      Teilnehmern waeren das dutzende Broadcasts an dieselben Abonnenten —
 *      der sicherste Weg, die muehsam gewonnenen Opt-ins wieder zu verlieren.
 *      Ab dem CAP-ten Broadcast des Tages geht deshalb NUR noch die In-App-
 *      Notification raus; der Push wird uebersprungen (kein Fehler, kein
 *      Abbruch — der Post selbst ist davon nie betroffen).
 *      Zusaetzlich wird jeder Push-Versand jetzt in push_send_log geschrieben
 *      (source='new_post'). Damit taucht er in der Admin-Analytik auf, das
 *      Klick-Tracking greift ueber send_log_id, und der Zaehler fuer den Cap
 *      hat eine belastbare Quelle statt einer Heuristik.
 * v1.2 (2026-06-27): FIX Push-Deep-Link. Fallback-Link war
 *      '/community/post/{id}' — diese SPA-Route existiert NICHT, der Klick auf
 *      die Benachrichtigung oeffnete den Post nie. Korrektes Format ist
 *      '/dashboard?openPost={id}' (Handler: community-wa-open-post-from-url.js).
 *      Verknuepfte Posts (Kurs/Webinar) liefern weiterhin ihre echte
 *      Salespage-URL via $link (aus PostController) — die bleibt unangetastet.
 * v1.1 (2026-06-27): Web-Push geht jetzt an Segment 'all' statt 'active'.
 *      Vorher erreichte der Push nur Member mit Login <=7 Tage (Segment
 *      'active') — also gerade NICHT die inaktiven Member, die ein Push
 *      zurueckholen soll. In-App-Notification ging dagegen schon immer an
 *      alle aktiven Member. 'all' gleicht beide Kanaele an. User-Preferences
 *      (Trigger 'admin_pushes') werden weiterhin respektiert.
 *
 * Benachrichtigt aktive Community-Member ueber einen neuen (Admin-)Post —
 * z.B. wenn ein Kurs in die Community gepostet wird.
 *
 * Zwei Kanaele:
 *   1. In-App-Notification (notifications-Tabelle) fuer ALLE aktiven Member
 *      der Community (ausser dem Autor selbst). Kein Limit — kostet den
 *      Member nichts und wird nur beim Oeffnen der App gesehen.
 *   2. Web-Push an alle Subscriber via PushService::sendToSegment('all').
 *      Limitiert auf MAX_PUSH_PER_DAY je webapp_id und Tag.
 *
 * Opt-in: Wird NUR aufgerufen, wenn der Admin beim Posten "Member
 * benachrichtigen" aktiviert (PostController -> notify_members=true).
 *
 * Fail-silent: Wirft nie. Ein Fehler hier darf das Posten nicht abbrechen.
 * Scoping: Strikt nach webapp_id.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PostBroadcastService
{
    private Database $db;

    // Schutz gegen versehentlichen Massenversand: hoechstens so viele
    // In-App-Notifications pro Aufruf (groesse Communities -> Cron-Segment
    // waere besser, fuer Lite reicht dieser Deckel).
    private const MAX_RECIPIENTS = 2000;

    // v1.3: Broadcast-Pushes aus Community-Posts pro webapp und Tag.
    // Bewusst niedrig: mehr als das empfindet der Empfaenger als Spam.
    private const MAX_PUSH_PER_DAY = 3;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * @return array{notified:int,pushed:int,push_skipped:bool}
     */
    public function broadcastNewPost(int $webappId, int $postId, int $authorUserId, string $rawContent, ?string $link = null): array
    {
        $out = ['notified' => 0, 'pushed' => 0, 'push_skipped' => false];

        try {
            $title   = $this->buildTitle($webappId);
            $message = $this->buildMessage($rawContent);
            // v1.2: Fallback auf /dashboard?openPost={id} (existierende SPA-Route).
            //   $link ist bei verknuepften Posts die echte Salespage-URL (bleibt).
            $url     = $link ?: ('/dashboard?openPost=' . $postId);

            // 1) In-App-Notifications fuer alle aktiven Member (ausser Autor)
            $members = $this->db->query(
                "SELECT u.id FROM users u
                 JOIN webapps w ON w.tenant_id = u.tenant_id
                 WHERE w.id = ? AND u.status = 'active'
                   AND u.role IN ('member','free') AND u.id <> ?
                 LIMIT " . self::MAX_RECIPIENTS,
                [$webappId, $authorUserId]
            );

            foreach ($members ?: [] as $m) {
                try {
                    $this->db->insert(
                        "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
                         VALUES (?, ?, 'new_post', ?, ?, ?, 0, NOW())",
                        [(int)$m->id, $webappId, $title, $message, $url]
                    );
                    $out['notified']++;
                } catch (\Throwable $e) {
                    // einzelne Inserts duerfen den Rest nicht stoppen
                }
            }

            // 2) Web-Push an ALLE Subscriber (respektiert User-Preferences via Trigger).
            //    v1.3: nur solange das Tageskontingent nicht ausgeschoepft ist.
            if ($this->pushCapReached($webappId)) {
                $out['push_skipped'] = true;
                error_log('[PostBroadcast] Push uebersprungen (Tages-Cap ' . self::MAX_PUSH_PER_DAY . ') webapp=' . $webappId);
                return $out;
            }

            try {
                $payload = [
                    'title' => $title,
                    'body'  => $message,
                    'url'   => $url,
                ];

                // v1.3: Log VOR dem Versand — zaehlt fuer den Cap und traegt
                // die send_log_id fuer das Klick-Tracking.
                $logId = $this->openLog($webappId, $authorUserId, $payload);
                if ($logId > 0) $payload['send_log_id'] = $logId;

                $res = (new PushService())->sendToSegment($webappId, $payload, 'admin_pushes', 'all');
                $out['pushed'] = (int)($res['sent'] ?? 0);

                if ($logId > 0) $this->closeLog($logId, $out['pushed'], (int)($res['failed'] ?? 0));
            } catch (\Throwable $e) {
                error_log('[PostBroadcast] push: ' . $e->getMessage());
            }
        } catch (\Throwable $e) {
            error_log('[PostBroadcast] broadcastNewPost: ' . $e->getMessage());
        }

        return $out;
    }

    /**
     * v1.3: Wurde das Tageskontingent fuer Post-Broadcasts schon erreicht?
     * Zaehlt nur eigene Eintraege (source='new_post') — geplante Kampagnen und
     * Tests bleiben unberuehrt. Im Fehlerfall bewusst false: ein defekter
     * Zaehler darf die Benachrichtigung nicht dauerhaft blockieren.
     */
    private function pushCapReached(int $webappId): bool
    {
        try {
            $row = $this->db->queryOne(
                "SELECT COUNT(*) AS n FROM push_send_log
                 WHERE webapp_id = ? AND source = 'new_post'
                   AND created_at >= CURDATE()",   // DB laeuft UTC -> Reset 02:00 Berlin
                [$webappId]
            );
            return ((int)($row->n ?? 0)) >= self::MAX_PUSH_PER_DAY;
        } catch (\Throwable $e) {
            error_log('[PostBroadcast] cap: ' . $e->getMessage());
            return false;
        }
    }

    /** v1.3: Log-Zeile anlegen. 0 = fehlgeschlagen (Versand laeuft trotzdem). */
    private function openLog(int $webappId, int $authorUserId, array $payload): int
    {
        try {
            return (int)$this->db->insert(
                "INSERT INTO push_send_log (webapp_id, sender_user_id, target_type, title, body, url, source)
                 VALUES (?, ?, 'broadcast', ?, ?, ?, 'new_post')",
                [
                    $webappId,
                    $authorUserId,
                    mb_substr((string)$payload['title'], 0, 250),
                    (string)($payload['body'] ?? ''),
                    (string)($payload['url'] ?? ''),
                ]
            );
        } catch (\Throwable $e) {
            error_log('[PostBroadcast] openLog: ' . $e->getMessage());
            return 0;
        }
    }

    /** v1.3: Ergebniszahlen nachtragen. */
    private function closeLog(int $logId, int $sent, int $failed): void
    {
        try {
            $this->db->execute(
                "UPDATE push_send_log SET sent_count = ?, failed_count = ? WHERE id = ?",
                [$sent, $failed, $logId]
            );
        } catch (\Throwable $e) {
            error_log('[PostBroadcast] closeLog: ' . $e->getMessage());
        }
    }

    private function buildTitle(int $webappId): string
    {
        try {
            $w = $this->db->queryOne("SELECT name FROM webapps WHERE id = ?", [$webappId]);
            $name = trim((string)($w->name ?? ''));
            return $name !== '' ? "\xF0\x9F\x93\xA2 Neu in {$name}" : "\xF0\x9F\x93\xA2 Neuer Beitrag";
        } catch (\Throwable $e) {
            return "\xF0\x9F\x93\xA2 Neuer Beitrag";
        }
    }

    private function buildMessage(string $rawContent): string
    {
        // Erste sinnvolle Zeile als Teaser, hart auf 120 Zeichen begrenzt.
        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($rawContent)));
        if ($clean === '') return 'Schau in der Community vorbei.';
        if (mb_strlen($clean) > 120) {
            $clean = mb_substr($clean, 0, 117);
            $lastSpace = mb_strrpos($clean, ' ');
            if ($lastSpace !== false && $lastSpace > 60) $clean = mb_substr($clean, 0, $lastSpace);
            $clean .= '…';
        }
        return $clean;
    }
}
