<?php
/**
 * glulando.de — SegmentBroadcastService v1.0 (07.08.2026)
 *
 * Versand an ein Tag-Segment statt an alle. Macht aus den Tags (TagService)
 * einen nutzbaren Kanal: "alle, die den Workshop gesehen aber nicht gekauft
 * haben" statt "alle Member".
 *
 * WARUM MIT WARTESCHLANGE: Ein Versand an mehrere tausend Empfaenger darf
 * nicht im HTTP-Request laufen — der laeuft in ein Timeout, und was dann
 * schon raus ist, weiss niemand. Stattdessen wird der Auftrag angelegt und
 * vom Minuten-Cron in Bloecken abgearbeitet. Der Fortschritt steht in
 * cursor_user_id, damit ein Abbruch nichts doppelt sendet.
 *
 * CURSOR STATT OFFSET: Das Segment wird pro Block frisch aufgeloest, aber
 * immer nur "user_id > cursor". Ein OFFSET waere fehleranfaellig, weil sich
 * die Menge zwischen zwei Bloecken aendern kann (jemand bekommt ein Tag dazu)
 * und dann Empfaenger uebersprungen oder doppelt bedient wuerden.
 *
 * SPERRLISTE UND ABMELDUNG gelten weiterhin: MailService prueft beides
 * selbst, PushService respektiert die User-Einstellungen. Dieser Service
 * umgeht nichts davon — er waehlt nur aus, WER angesprochen wird.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SegmentBroadcastService
{
    /** Empfaenger pro Cron-Durchlauf. Rest folgt in der naechsten Minute. */
    private const BATCH = 250;

    /** Gleichzeitig laufende Auftraege — mehr wuerde den Minutentakt sprengen. */
    private const MAX_CONCURRENT = 2;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ────────────────────────────────────────────── Anlegen

    /**
     * @return array{id:int,total:int}|null
     */
    public function queue(
        int $webappId,
        string $channel,
        array $include,
        array $exclude,
        string $title,
        string $body,
        string $url = '',
        ?int $createdBy = null
    ): ?array {
        $channel = in_array($channel, ['push', 'email'], true) ? $channel : 'push';
        $title = mb_substr(trim($title), 0, 200);
        $body  = mb_substr(trim($body), 0, 20000);
        if ($webappId <= 0 || $title === '' || $body === '') return null;

        // Vorab die Groesse bestimmen — der Admin soll wissen, was er ausloest.
        $total = TagService::segmentSize($webappId, $include, $exclude);
        if ($total <= 0) return null;

        try {
            $id = (int)$this->db->insert(
                "INSERT INTO segment_broadcasts
                   (webapp_id, channel, include_tags, exclude_tags, title, body, url,
                    status, total, sent, skipped, cursor_user_id, created_by, created_at)
                 VALUES (?,?,?,?,?,?,?, 'queued', ?, 0, 0, 0, ?, NOW())",
                [
                    $webappId, $channel,
                    json_encode(array_values($include), JSON_UNESCAPED_UNICODE),
                    json_encode(array_values($exclude), JSON_UNESCAPED_UNICODE),
                    $title, $body, mb_substr(trim($url), 0, 500) ?: null, $total, $createdBy,
                ]
            );
            return $id ? ['id' => $id, 'total' => $total] : null;
        } catch (\Throwable $e) {
            error_log('[SegmentBroadcast] queue: ' . $e->getMessage());
            return null;
        }
    }

    public function cancel(int $id): bool
    {
        try {
            $this->db->execute(
                "UPDATE segment_broadcasts SET status = 'cancelled', finished_at = NOW()
                 WHERE id = ? AND status IN ('queued','sending')",
                [$id]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[SegmentBroadcast] cancel: ' . $e->getMessage());
            return false;
        }
    }

    // ────────────────────────────────────────────── Abarbeiten

    /**
     * Vom Cron aufgerufen. Verarbeitet einen Block je offenem Auftrag.
     *
     * @return array{jobs:int,sent:int,skipped:int}
     */
    public function processDue(): array
    {
        $stats = ['jobs' => 0, 'sent' => 0, 'skipped' => 0];

        try {
            $jobs = $this->db->query(
                "SELECT * FROM segment_broadcasts
                 WHERE status IN ('queued','sending')
                 ORDER BY id ASC LIMIT " . self::MAX_CONCURRENT
            );
        } catch (\Throwable $e) {
            error_log('[SegmentBroadcast] processDue: ' . $e->getMessage());
            return $stats;
        }
        if (empty($jobs)) return $stats;

        foreach ($jobs as $job) {
            $stats['jobs']++;
            $r = $this->runBlock($job);
            $stats['sent'] += $r['sent'];
            $stats['skipped'] += $r['skipped'];
        }
        return $stats;
    }

    /** @return array{sent:int,skipped:int} */
    private function runBlock(object $job): array
    {
        $out = ['sent' => 0, 'skipped' => 0];
        $wid = (int)$job->webapp_id;

        $include = json_decode((string)($job->include_tags ?? '[]'), true) ?: [];
        $exclude = json_decode((string)($job->exclude_tags ?? '[]'), true) ?: [];

        $ids = $this->nextIds($wid, $include, $exclude, (int)$job->cursor_user_id);

        if (empty($ids)) {
            $this->db->execute(
                "UPDATE segment_broadcasts SET status = 'done', finished_at = NOW() WHERE id = ?",
                [(int)$job->id]
            );
            return $out;
        }

        $this->db->execute("UPDATE segment_broadcasts SET status = 'sending' WHERE id = ? AND status = 'queued'", [(int)$job->id]);

        foreach ($ids as $uid) {
            $ok = ($job->channel === 'email')
                ? $this->sendMail($uid, $job)
                : $this->sendPush($uid, $wid, $job);
            if ($ok) $out['sent']++; else $out['skipped']++;
        }

        // Cursor immer weiterschieben — auch bei Fehlschlaegen. Sonst haengt
        // der Auftrag ewig am selben Empfaenger fest.
        $this->db->execute(
            "UPDATE segment_broadcasts
             SET cursor_user_id = ?, sent = sent + ?, skipped = skipped + ?
             WHERE id = ?",
            [max($ids), $out['sent'], $out['skipped'], (int)$job->id]
        );

        return $out;
    }

    /** Naechster Block Empfaenger — cursorbasiert, siehe Kopf. */
    private function nextIds(int $wid, array $include, array $exclude, int $cursor): array
    {
        // TagService::segment() liefert aufsteigend sortierte IDs. Fuer den
        // Cursor wird grosszuegig geholt und dann gefiltert — so bleibt die
        // Segment-Logik an EINER Stelle statt hier dupliziert.
        $all = TagService::segment($wid, $include, $exclude, 5000, 0);
        $out = [];
        foreach ($all as $id) {
            if ($id <= $cursor) continue;
            $out[] = $id;
            if (count($out) >= self::BATCH) break;
        }
        return $out;
    }

    private function sendPush(int $userId, int $wid, object $job): bool
    {
        try {
            $icon = $this->pushIcon($wid);
            $res = (new PushService())->sendToUser($userId, $wid, [
                'title' => (string)$job->title,
                'body'  => mb_substr((string)$job->body, 0, 160),
                'icon'  => $icon,
                'tag'   => 'seg-' . (int)$job->id,
                'data'  => ['url' => (string)($job->url ?: '/dashboard')],
            ], 'auto_posts');
            return ($res['sent'] ?? 0) > 0;
        } catch (\Throwable $e) {
            error_log('[SegmentBroadcast] push: ' . $e->getMessage());
            return false;
        }
    }

    private function sendMail(int $userId, object $job): bool
    {
        try {
            $u = $this->db->queryOne(
                "SELECT email, COALESCE(NULLIF(first_name,''), name) AS nm FROM users WHERE id = ?",
                [$userId]
            );
            if (!$u || empty($u->email)) return false;

            $name = (string)($u->nm ?: 'Du');
            $body = str_replace('{{name}}', $name, (string)$job->body);
            if (!empty($job->url)) {
                $body .= "<p><a href='" . htmlspecialchars((string)$job->url, ENT_QUOTES) . "'>"
                       . htmlspecialchars((string)$job->url, ENT_QUOTES) . "</a></p>";
            }

            // marketing = true: Segment-Rundmails sind Werbung. Abmeldung und
            // Sperrliste werden dadurch von MailService respektiert.
            return (new MailService())->send(
                (string)$u->email, $name,
                str_replace('{{name}}', $name, (string)$job->title),
                $body, '', true
            );
        } catch (\Throwable $e) {
            error_log('[SegmentBroadcast] mail: ' . $e->getMessage());
            return false;
        }
    }

    private function pushIcon(int $wid): string
    {
        $row = $this->db->queryOne("SELECT push_icon_url FROM webapps WHERE id = ?", [$wid]);
        return ($row && !empty($row->push_icon_url)) ? $row->push_icon_url : '/assets/img/icon-192.png';
    }

    /** Letzte Auftraege einer Community — fuer die Admin-Ansicht. */
    public function recent(int $webappId, int $limit = 10): array
    {
        try {
            $limit = max(1, min(50, $limit));
            $rows = $this->db->query(
                "SELECT id, channel, title, status, total, sent, skipped, created_at, finished_at
                 FROM segment_broadcasts WHERE webapp_id = ?
                 ORDER BY id DESC LIMIT {$limit}",
                [$webappId]
            );
            return array_map(fn($r) => [
                'id' => (int)$r->id, 'channel' => (string)$r->channel,
                'title' => (string)$r->title, 'status' => (string)$r->status,
                'total' => (int)$r->total, 'sent' => (int)$r->sent, 'skipped' => (int)$r->skipped,
                'created_at' => $r->created_at, 'finished_at' => $r->finished_at,
            ], $rows ?: []);
        } catch (\Throwable $e) {
            return [];
        }
    }
}
