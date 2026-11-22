<?php
/**
 * ArAiJobService v1.0 (22.11.2026)
 *
 * KI-ENTWURF IM HINTERGRUND. Ein KI-Funnel braucht ein bis drei Minuten.
 * Haelt der Browser so lange eine Anfrage offen, reisst sie ab, sobald
 * sich das Handy sperrt oder die App gewechselt wird — die Arbeit ist dann
 * verloren. Deshalb: Auftrag anlegen, sofort antworten, auf dem Server
 * weiterarbeiten; der Browser fragt nur noch nach dem Ergebnis.
 *
 * Ablauf:
 *   start()  legt den Auftrag an (pending)
 *   run()    uebernimmt ihn atomar (running) und schreibt das Ergebnis
 *   get()    liefert Stand und Ergebnis — nur fuer das eigene Konto
 *   sweep()  Cron-Netz: bleibt ein Auftrag liegen (Prozess beendet, bevor
 *            er starten konnte), holt der Minuten-Cron ihn nach; haengt
 *            einer ueber 10 Minuten, wird er als fehlgeschlagen markiert.
 *
 * Die Tabelle legt der Dienst selbst an (wie ar_lead_tokens): Migrationen
 * laufen beim Ausrollen nicht automatisch.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArAiJobService
{
    /** Mehr gleichzeitige Auftraege je Konto wuerden nur Kosten erzeugen. */
    private const MAX_OPEN = 3;
    private static bool $ready = false;

    public static function ensure(): void
    {
        if (self::$ready) return;
        Database::getInstance()->execute(
            "CREATE TABLE IF NOT EXISTS ar_ai_jobs (
               id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               webapp_id   INT UNSIGNED NOT NULL,
               user_id     INT UNSIGNED NULL,
               kind        VARCHAR(30)  NOT NULL DEFAULT 'funnel_draft',
               status      VARCHAR(12)  NOT NULL DEFAULT 'pending',
               input_json  TEXT         NOT NULL,
               result_json MEDIUMTEXT   NULL,
               msg         VARCHAR(500) NULL,
               created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
               started_at  DATETIME     NULL,
               finished_at DATETIME     NULL,
               KEY idx_ar_ai_jobs_wid (webapp_id, status),
               KEY idx_ar_ai_jobs_st (status, created_at)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        self::$ready = true;
    }

    /** @return array{ok:bool,msg:string,id?:int} */
    public static function start(int $wid, int $uid, string $url, string $extra): array
    {
        self::ensure();
        $db = Database::getInstance();
        $open = $db->queryOne(
            "SELECT COUNT(*) AS n FROM ar_ai_jobs WHERE webapp_id = ? AND status IN ('pending','running')
               AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)", [$wid]);
        if ($open && (int)$open->n >= self::MAX_OPEN) {
            return ['ok' => false, 'msg' => 'Es laufen schon ' . self::MAX_OPEN
                . ' Entw\u{00FC}rfe. Bitte warten, bis einer fertig ist.'];
        }
        $id = (int)$db->insert(
            "INSERT INTO ar_ai_jobs (webapp_id, user_id, kind, input_json) VALUES (?, ?, 'funnel_draft', ?)",
            [$wid, $uid ?: null, json_encode(['url' => $url, 'extra' => mb_substr($extra, 0, 600)], JSON_UNESCAPED_UNICODE)]
        );
        return $id > 0 ? ['ok' => true, 'msg' => 'Auftrag angenommen.', 'id' => $id]
                       : ['ok' => false, 'msg' => 'Der Auftrag konnte nicht angelegt werden.'];
    }

    /** Fuehrt einen Auftrag aus. Nur wer ihn atomar uebernimmt, arbeitet. */
    public static function run(int $id): void
    {
        self::ensure();
        $db = Database::getInstance();
        $claimed = $db->execute(
            "UPDATE ar_ai_jobs SET status = 'running', started_at = NOW() WHERE id = ? AND status = 'pending'", [$id]);
        if ($claimed < 1) return;

        $job = $db->queryOne("SELECT * FROM ar_ai_jobs WHERE id = ?", [$id]);
        if (!$job) return;
        $in = json_decode((string)$job->input_json, true) ?: [];

        try {
            $res = ArFunnelAiService::draft((int)$job->webapp_id, (string)($in['url'] ?? ''), (string)($in['extra'] ?? ''));
        } catch (\Throwable $e) {
            error_log('[ArAiJob] #' . $id . ': ' . $e->getMessage());
            $res = ['ok' => false, 'msg' => 'Beim Erstellen ist ein Fehler aufgetreten. Bitte erneut versuchen.'];
        }

        $db->execute(
            "UPDATE ar_ai_jobs SET status = ?, result_json = ?, msg = ?, finished_at = NOW() WHERE id = ?",
            [
                $res['ok'] ? 'done' : 'failed',
                $res['ok'] ? json_encode(['draft' => $res['draft'], 'url' => (string)($in['url'] ?? '')], JSON_UNESCAPED_UNICODE) : null,
                mb_substr((string)$res['msg'], 0, 500),
                $id,
            ]
        );
    }

    /** @return array|null {id,status,msg,draft?,url?} — null, wenn nicht vom Konto */
    public static function get(int $id, int $wid): ?array
    {
        self::ensure();
        $job = Database::getInstance()->queryOne(
            "SELECT id, status, msg, result_json, input_json, created_at FROM ar_ai_jobs WHERE id = ? AND webapp_id = ?",
            [$id, $wid]);
        if (!$job) return null;
        $out = ['id' => (int)$job->id, 'status' => (string)$job->status, 'msg' => (string)($job->msg ?? '')];
        if ($job->status === 'done') {
            $r = json_decode((string)$job->result_json, true) ?: [];
            $out['draft'] = $r['draft'] ?? null;
            $out['url'] = (string)($r['url'] ?? '');
        }
        return $out;
    }

    /** Minuten-Cron: liegengebliebene Auftraege nachholen, haengende beenden. */
    public static function sweep(): int
    {
        self::ensure();
        $db = Database::getInstance();
        $db->execute(
            "UPDATE ar_ai_jobs SET status = 'failed', finished_at = NOW(),
               msg = 'Der Entwurf hat zu lange gedauert und wurde abgebrochen. Bitte erneut versuchen.'
             WHERE status = 'running' AND started_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
        // Alte Ergebnisse brauchen niemand mehr: nach 7 Tagen weg.
        $db->execute("DELETE FROM ar_ai_jobs WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)");

        $rows = $db->query(
            "SELECT id FROM ar_ai_jobs WHERE status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL 45 SECOND)
             ORDER BY id ASC LIMIT 1");
        foreach ($rows as $r) self::run((int)$r->id);
        return count($rows);
    }
}
