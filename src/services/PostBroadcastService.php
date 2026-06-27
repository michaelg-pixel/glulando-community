<?php
/**
 * glulando.de — PostBroadcastService v1.2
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
 *      der Community (ausser dem Autor selbst).
 *   2. Web-Push an alle Subscriber via PushService::sendToSegment('all').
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

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * @return array{notified:int,pushed:int}
     */
    public function broadcastNewPost(int $webappId, int $postId, int $authorUserId, string $rawContent, ?string $link = null): array
    {
        $out = ['notified' => 0, 'pushed' => 0];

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
            //    v1.1: Segment 'all' statt 'active' — erreicht auch inaktive Member
            //    (Reaktivierungs-Effekt), konsistent zur In-App-Notification oben.
            try {
                $payload = [
                    'title' => $title,
                    'body'  => $message,
                    'url'   => $url,
                ];
                $res = (new PushService())->sendToSegment($webappId, $payload, 'admin_pushes', 'all');
                $out['pushed'] = (int)($res['sent'] ?? 0);
            } catch (\Throwable $e) {
                error_log('[PostBroadcast] push: ' . $e->getMessage());
            }
        } catch (\Throwable $e) {
            error_log('[PostBroadcast] broadcastNewPost: ' . $e->getMessage());
        }

        return $out;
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
