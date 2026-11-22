<?php
/**
 * glulando.de — ArNewsletterService v1.0 (22.11.2026)
 *
 * Wochen-Newsletter aus der Social-Media-Software (Ereignis
 * `newsletter.approved`, siehe ArLeadIngestController). Der Newsletter ist dort
 * schon geprueft und freigegeben; hier wird er NUR zugestellt.
 *
 * ABLAUF
 *   1. ingest()  speichert den Newsletter (ar_newsletters), Status 'queued'.
 *                Idempotent ueber external_id: eine Wiederholung aendert nichts,
 *                sobald der Versand begonnen hat.
 *   2. tick()    laeuft jede Minute (cli/cron-minutely.php). Nimmt Newsletter,
 *                deren send_at erreicht ist, und sendet in Bloecken von
 *                BATCH Kontakten ueber ArMailSender::send().
 *
 * WER BEKOMMT ES: nur Kontakte mit status 'confirmed' im Mandanten des Tokens.
 *   Optional `audience_tags` (Tag-Keys wie "thema-ki-einstieg"): dann nur Kontakte
 *   mit MINDESTENS einem dieser Tags. Ohne Angabe: alle bestaetigten Kontakte.
 *
 * SCHUTZ VOR DOPPELVERSAND: vor jedem Versand wird die Zeile in
 *   ar_newsletter_recipients angelegt (UNIQUE newsletter_id+contact_id). Nur wer
 *   die Zeile erfolgreich anlegt, bekommt die Mail. Stuerzt der Lauf zwischen
 *   Anlegen und Senden ab, bleibt die Zeile 'pending' stehen: lieber eine Mail
 *   zu wenig als zwei.
 *
 * HOECHSTENS EINE MAIL PRO WOCHE: Die Einwilligung nennt "1x pro Woche". Hat ein Kontakt
 *   mehrere Themen und gibt es mehrere Themen-Newsletter in derselben Kalenderwoche
 *   (YEARWEEK des send_at), bekommt er nur den, der zuerst an ihn geht. Das gilt fuer
 *   gesendete UND unklare ('pending') Zeilen.
 *
 * SPERREN: ArMailSender prueft Absender, Sperrliste, Versandweg, Kontingent und
 *   Aufwaermen und haengt Abmeldelink und Impressum an. Scheitert eine dieser
 *   Kontosperren, haelt der Lauf an und versucht es in der naechsten Minute
 *   wieder (Aufwaermen und Kontingent fallen von selbst). Nur Fehler, die an
 *   EINER Adresse haengen (Sperrliste, ungueltig), werden fuer diesen Kontakt
 *   endgueltig als 'failed' gebucht.
 *
 * KEINE VERKAUFSMAILS: die Software erlaubt in den ersten 3 Jahren nur Mehrwert.
 *   Das setzt sie vor der Freigabe durch (Verkaufssperre); hier wird nichts
 *   umgedeutet.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArNewsletterService
{
    /** Mails pro Minute und Newsletter. Der Rest kommt in der naechsten Minute. */
    private const BATCH = 50;

    /** Nach so vielen Stunden ohne Fortschritt gibt der Lauf auf (Rest = 'expired'). */
    private const GIVE_UP_HOURS = 48;

    private static bool $schemaOk = false;

    public static function ensureSchema(): void
    {
        if (self::$schemaOk) return;
        $db = Database::getInstance();
        $db->execute(
            "CREATE TABLE IF NOT EXISTS ar_newsletters (
               id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               webapp_id     INT UNSIGNED NOT NULL,
               external_id   VARCHAR(80)  NOT NULL,
               week          VARCHAR(10)  NULL,
               subject       VARCHAR(200) NOT NULL,
               preheader     VARCHAR(300) NULL,
               body_text     MEDIUMTEXT   NOT NULL,
               sources_json  TEXT         NULL,
               audience_tags TEXT         NULL,
               send_at       DATETIME     NOT NULL,
               status        ENUM('queued','sending','sent','cancelled','expired') NOT NULL DEFAULT 'queued',
               note          VARCHAR(300) NULL,
               created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
               started_at    DATETIME     NULL,
               finished_at   DATETIME     NULL,
               UNIQUE KEY uq_ar_nl_ext (webapp_id, external_id),
               KEY idx_ar_nl_due (status, send_at)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $db->execute(
            "CREATE TABLE IF NOT EXISTS ar_newsletter_recipients (
               newsletter_id INT UNSIGNED NOT NULL,
               contact_id    BIGINT UNSIGNED NOT NULL,
               status        ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
               error         VARCHAR(200) NULL,
               sent_at       DATETIME NULL,
               PRIMARY KEY (newsletter_id, contact_id),
               KEY idx_ar_nlr_status (newsletter_id, status)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        self::$schemaOk = true;
    }

    // ────────────────────────────────────────────── Annahme

    /**
     * Newsletter speichern. @return array{ok:bool,error?:string,body?:array}
     */
    public static function ingest(int $wid, array $d, ?string $sendAtDb): array
    {
        self::ensureSchema();

        $ext     = mb_substr(trim((string)($d['external_id'] ?? '')), 0, 80);
        $subject = trim((string)($d['subject'] ?? ''));
        $body    = trim((string)($d['body_text'] ?? ''));
        if ($ext === '' || $subject === '' || $body === '') return ['ok' => false, 'error' => 'missing_fields'];

        // Pflichten der Software: ohne sie darf nichts hinaus.
        $req = is_array($d['requirements'] ?? null) ? $d['requirements'] : [];
        foreach (['unsubscribe_link', 'legal_footer', 'only_confirmed'] as $k) {
            if (($req[$k] ?? null) !== true) return ['ok' => false, 'error' => 'requirements_not_accepted'];
        }

        $tags = [];
        foreach (array_slice(is_array($d['audience_tags'] ?? null) ? $d['audience_tags'] : [], 0, 20) as $t) {
            if (!is_string($t)) continue;
            $k = TagService::normalizeKey($t);
            if ($k !== '') $tags[$k] = true;
        }
        $tags = array_keys($tags);

        $sources = array_values(array_filter(
            is_array($d['sources'] ?? null) ? $d['sources'] : [],
            fn($u) => is_string($u) && preg_match('#^https?://#i', $u)
        ));

        $db  = Database::getInstance();
        $row = $db->queryOne('SELECT id, status FROM ar_newsletters WHERE webapp_id = ? AND external_id = ?', [$wid, $ext]);
        $sendAt = $sendAtDb ?? date('Y-m-d H:i:s', time() + 900);

        if ($row) {
            $id = (int)$row->id;
            // Nach Versandbeginn nichts mehr aendern (Wiederholung der Software).
            if ($row->status === 'queued') {
                $db->execute(
                    'UPDATE ar_newsletters SET week=?, subject=?, preheader=?, body_text=?, sources_json=?, audience_tags=?, send_at=GREATEST(?, send_at) WHERE id=?',
                    [mb_substr((string)($d['week'] ?? ''), 0, 10) ?: null, mb_substr($subject, 0, 200), mb_substr((string)($d['preheader'] ?? ''), 0, 300),
                     $body, json_encode($sources), json_encode($tags), $sendAt, $id]
                );
            }
        } else {
            $id = (int)$db->insert(
                'INSERT INTO ar_newsletters (webapp_id, external_id, week, subject, preheader, body_text, sources_json, audience_tags, send_at)
                 VALUES (?,?,?,?,?,?,?,?,?)',
                [$wid, $ext, mb_substr((string)($d['week'] ?? ''), 0, 10) ?: null, mb_substr($subject, 0, 200),
                 mb_substr((string)($d['preheader'] ?? ''), 0, 300), $body, json_encode($sources), json_encode($tags), $sendAt]
            );
            if ($id <= 0) return ['ok' => false, 'error' => 'store_failed'];
        }

        $n = $db->queryOne('SELECT status, send_at FROM ar_newsletters WHERE id = ?', [$id]);
        $acc = $db->queryOne('SELECT * FROM autoresponder_accounts WHERE webapp_id = ? LIMIT 1', [$wid]);
        $ready = $acc ? ArMailSender::ready($acc) : ['ok' => false, 'reason' => 'Kein Autoresponder-Konto.'];

        return ['ok' => true, 'body' => [
            'id'         => (string)$id,
            'status'     => (string)$n->status,
            'send_at'    => (string)$n->send_at,
            'audience'   => $tags ?: 'alle bestaetigten Kontakte',
            'recipients' => self::countAudience($wid, $tags),
            'ready'      => $ready['ok'],
            'reason'     => $ready['reason'],
        ]];
    }

    // ────────────────────────────────────────────── Versand

    /** Jede Minute aufrufen. @return int Zahl gesendeter Mails */
    public static function tick(): int
    {
        self::ensureSchema();
        $fp = @fopen(sys_get_temp_dir() . '/glulando_ar_newsletter.lock', 'c');
        if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) { if ($fp) fclose($fp); return 0; }

        $sent = 0;
        try {
            $db  = Database::getInstance();
            $due = $db->query(
                "SELECT * FROM ar_newsletters WHERE status IN ('queued','sending') AND send_at <= NOW() ORDER BY send_at, id LIMIT 5"
            );
            foreach ($due as $n) $sent += self::sendBatch($n);
        } catch (\Throwable $e) {
            error_log('[ArNewsletter] tick: ' . $e->getMessage());
        } finally {
            flock($fp, LOCK_UN); fclose($fp);
        }
        return $sent;
    }

    private static function sendBatch(object $n): int
    {
        $db  = Database::getInstance();
        $id  = (int)$n->id;
        $wid = (int)$n->webapp_id;

        // Zu lange ohne Abschluss: aufgeben statt ewig zu versuchen.
        if (strtotime((string)$n->send_at) < time() - self::GIVE_UP_HOURS * 3600 && $n->status === 'sending') {
            $db->execute("UPDATE ar_newsletters SET status='expired', finished_at=NOW(), note=? WHERE id=?",
                ['Nach ' . self::GIVE_UP_HOURS . ' Stunden abgebrochen (Konto konnte nicht senden).', $id]);
            return 0;
        }

        $db->execute("UPDATE ar_newsletters SET status='sending', started_at=COALESCE(started_at, NOW()) WHERE id=? AND status IN ('queued','sending')", [$id]);

        $tags = json_decode((string)$n->audience_tags, true);
        $tags = is_array($tags) ? $tags : [];
        [$where, $args] = self::audienceSql($wid, $tags, $id, (string)$n->send_at);

        $rows = $db->query(
            "SELECT c.id, c.email FROM contacts c
              WHERE {$where}
                AND NOT EXISTS (SELECT 1 FROM ar_newsletter_recipients r WHERE r.newsletter_id = ? AND r.contact_id = c.id)
              ORDER BY c.id LIMIT " . self::BATCH,
            array_merge($args, [$id])
        );

        if (!$rows) {
            $pending = (int)$db->queryOne("SELECT COUNT(*) AS c FROM ar_newsletter_recipients WHERE newsletter_id = ? AND status = 'pending'", [$id])->c;
            $db->execute("UPDATE ar_newsletters SET status='sent', finished_at=NOW(), note=? WHERE id=?",
                [$pending > 0 ? "{$pending} Mail(s) mit unklarem Ausgang (nicht erneut gesendet)." : null, $id]);
            return 0;
        }

        $html = self::renderHtml((string)$n->subject, (string)($n->preheader ?? ''), (string)$n->body_text);
        $sent = 0;

        foreach ($rows as $c) {
            $cid = (int)$c->id;
            // Zeile ZUERST anlegen: wer sie nicht bekommt, wurde schon bedient.
            $claimed = $db->execute('INSERT IGNORE INTO ar_newsletter_recipients (newsletter_id, contact_id) VALUES (?, ?)', [$id, $cid]);
            if ((int)$claimed < 1) continue;

            $res = ArMailSender::send($wid, ['email' => (string)$c->email, 'contact_id' => $cid], (string)$n->subject, $html);
            if (!empty($res['ok'])) {
                $db->execute("UPDATE ar_newsletter_recipients SET status='sent', sent_at=NOW() WHERE newsletter_id=? AND contact_id=?", [$id, $cid]);
                $sent++;
                continue;
            }

            $reason = (string)$res['reason'];
            if (self::isPerAddress($reason)) {
                $db->execute("UPDATE ar_newsletter_recipients SET status='failed', error=? WHERE newsletter_id=? AND contact_id=?",
                    [mb_substr($reason, 0, 200), $id, $cid]);
                continue;
            }
            // Kontosperre (Aufwaermen, Kontingent, Absender, Versandweg): Zeile
            // zuruecknehmen und den Lauf anhalten. Naechste Minute neuer Versuch.
            $db->execute('DELETE FROM ar_newsletter_recipients WHERE newsletter_id=? AND contact_id=?', [$id, $cid]);
            $db->execute('UPDATE ar_newsletters SET note=? WHERE id=?', [mb_substr($reason, 0, 300), $id]);
            break;
        }
        return $sent;
    }

    /** Fehler, die nur diese eine Adresse betreffen. */
    private static function isPerAddress(string $reason): bool
    {
        return str_contains($reason, 'Sperrliste') || str_contains($reason, 'ungültig');
    }

    // ────────────────────────────────────────────── Zielgruppe

    /** @return array{0:string,1:array} */
    private static function audienceSql(int $wid, array $tags, ?int $newsletterId = null, ?string $sendAt = null): array
    {
        $where = "c.webapp_id = ? AND c.status = 'confirmed'";
        $args  = [$wid];
        if ($newsletterId !== null && $sendAt !== null) {
            // Hoechstens eine Newsletter-Mail je Kontakt und Kalenderwoche (siehe Kopfkommentar).
            $where .= " AND NOT EXISTS (SELECT 1 FROM ar_newsletter_recipients r2
                                         JOIN ar_newsletters n2 ON n2.id = r2.newsletter_id
                                        WHERE r2.contact_id = c.id AND r2.newsletter_id <> ?
                                          AND r2.status IN ('sent','pending')
                                          AND YEARWEEK(n2.send_at, 3) = YEARWEEK(?, 3))";
            $args = array_merge($args, [$newsletterId, $sendAt]);
        }
        if ($tags) {
            $ph = implode(',', array_fill(0, count($tags), '?'));
            $where .= " AND EXISTS (SELECT 1 FROM contact_tag_assignments a JOIN contact_tags t ON t.id = a.tag_id
                                     WHERE a.contact_id = c.id AND t.webapp_id = c.webapp_id AND t.tag_key IN ({$ph}))";
            $args = array_merge($args, $tags);
        }
        return [$where, $args];
    }

    public static function countAudience(int $wid, array $tags): int
    {
        [$where, $args] = self::audienceSql($wid, $tags);
        $r = Database::getInstance()->queryOne("SELECT COUNT(*) AS c FROM contacts c WHERE {$where}", $args);
        return (int)($r->c ?? 0);
    }

    // ────────────────────────────────────────────── Darstellung

    /**
     * Text mit "## Ueberschrift" und Absaetzen in einfaches, sicheres HTML.
     * Alles wird zuerst maskiert; nur https-Adressen werden zu Links.
     * Abmeldelink und Impressum haengt ArMailSender an.
     */
    public static function renderHtml(string $subject, string $preheader, string $text): string
    {
        $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $link = fn(string $s) => preg_replace(
            '#(https?://[^\s<]+[^\s<.,;:!?)])#i',
            '<a href="$1" style="color:#2563eb;">$1</a>',
            $s
        );

        $out = '';
        foreach (preg_split("/\n{2,}/", str_replace("\r", '', trim($text))) as $block) {
            $block = trim($block);
            if ($block === '') continue;
            if (preg_match('/^##\s+(.+)$/s', $block, $m) && !str_contains(trim($m[1]), "\n")) {
                $out .= '<h2 style="margin:26px 0 8px;font-size:19px;color:#0f172a;">' . $e(trim($m[1])) . '</h2>';
                continue;
            }
            // Block, der mit einer Ueberschrift beginnt und Text enthaelt.
            if (preg_match('/^##\s+([^\n]+)\n(.+)$/s', $block, $m)) {
                $out .= '<h2 style="margin:26px 0 8px;font-size:19px;color:#0f172a;">' . $e(trim($m[1])) . '</h2>';
                $block = trim($m[2]);
            }
            $out .= '<p style="margin:0 0 14px;">' . nl2br($link($e($block))) . '</p>';
        }

        return '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><title>' . $e($subject) . '</title></head>'
            . '<body style="margin:0;background:#f1f5f9;">'
            . '<span style="display:none;max-height:0;overflow:hidden;opacity:0;">' . $e($preheader) . '</span>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:24px 12px;">'
            . '<table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;background:#ffffff;border-radius:10px;">'
            . '<tr><td style="padding:28px;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,sans-serif;font-size:16px;line-height:1.6;color:#334155;">'
            . $out
            . '</td></tr></table></td></tr></table></body></html>';
    }
}
