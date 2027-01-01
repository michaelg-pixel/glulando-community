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
 * RUECKMELDUNG AN DIE SOFTWARE (Zustellzahlen): tick() meldet die Zahlen der letzten 24 Stunden
 *   (gesendet, harte Bounces, Beschwerden, Abmeldungen) an die Social-Media-Software
 *   (POST AR_REPORT_URL, Bearer AR_REPORT_TOKEN = derselbe Schluessel wie AUTORESPONDER_TOKEN
 *   der Software). Ihr Waechter wertet aus und kann pausieren; die Antwort {"paused": true}
 *   haelt den Versand hier an, bis eine spaetere Antwort {"paused": false} kommt. Waehrend
 *   einer Pause wird alle 10 Minuten nachgefragt. Ohne AR_REPORT_URL/TOKEN passiert nichts
 *   (die Software meldet dann "keine Rueckmeldung").
 *   Gemeldet wird, wenn in diesem Lauf gesendet wurde, waehrend einer Pause, oder wenn in den
 *   letzten 48 Stunden versendet wurde und die letzte Meldung aelter als 3 Stunden ist
 *   (damit spaete Bounces und Beschwerden ankommen). Hoechstens alle 10 Minuten.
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
 * EINZELNE KONTAKTE (01.12.2026): `exclude_emails` schliesst genau diese Adressen aus (wer das Angebot
 *   eines Briefs nicht bekommen soll), `include_emails` beschraenkt auf genau diese Adressen (die Variante ohne
 *   Empfehlung fuer die Ausgeschlossenen). Eine vorhandene, auch leere Liste include_emails bedeutet: nur diese.
 *   Der Platzhalter {{answer_token}} im Text wird je Empfaenger durch seinen Antwort-Schluessel ersetzt
 *   (contacts.meta); fehlt er, fuehrt der Link auf die Seite mit E-Mail-Feld.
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
        $db->execute(
            "CREATE TABLE IF NOT EXISTS ar_state (
               k          VARCHAR(60)  NOT NULL PRIMARY KEY,
               v          TEXT         NULL,
               updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        // Bild oben im Newsletter (Foto der Figur mit KI-Kennzeichnung); aeltere Tabellen bekommen die Spalten nachtraeglich.
        foreach (['image_url' => 'VARCHAR(500) NULL', 'image_alt' => 'VARCHAR(200) NULL', 'image_caption' => 'VARCHAR(200) NULL',
                  'exclude_tags' => 'TEXT NULL', 'is_launch' => 'TINYINT(1) NOT NULL DEFAULT 0',
                  'exclude_emails' => 'MEDIUMTEXT NULL', 'include_emails' => 'MEDIUMTEXT NULL'] as $col => $ddl) {
            $has = $db->queryOne(
                "SELECT 1 AS x FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ar_newsletters' AND COLUMN_NAME = ?",
                [$col]
            );
            if (!$has) $db->execute("ALTER TABLE ar_newsletters ADD COLUMN {$col} {$ddl}");
        }
        self::$schemaOk = true;
    }

    private static function state(string $k): ?string
    {
        $r = Database::getInstance()->queryOne('SELECT v FROM ar_state WHERE k = ?', [$k]);
        return $r && $r->v !== null && $r->v !== '' ? (string)$r->v : null;
    }

    private static function setState(string $k, ?string $v): void
    {
        Database::getInstance()->execute(
            'INSERT INTO ar_state (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v), updated_at = CURRENT_TIMESTAMP',
            [$k, $v]
        );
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

        // Kontakte mit einem dieser Tags bekommen den Brief nicht (z. B. wer das beworbene Produkt schon gekauft hat).
        $excl = [];
        foreach (array_slice(is_array($d['exclude_tags'] ?? null) ? $d['exclude_tags'] : [], 0, 10) as $t) {
            if (!is_string($t)) continue;
            $k = TagService::normalizeKey($t);
            if ($k !== '') $excl[$k] = true;
        }
        $excl = array_keys($excl);
        // Launch-Mails duerfen mehrfach pro Woche gehen (sonst waere die Wochenbremse im Weg), alles andere bleibt gleich.
        $isLaunch = is_array($d['launch'] ?? null) && !empty($d['launch']['id']) ? 1 : 0;

        // Einzelne Adressen ausschliessen / beschraenken (hoechstens 5000 je Liste).
        $exclEmails = self::emailList($d['exclude_emails'] ?? null);
        $inclEmails = array_key_exists('include_emails', $d) && is_array($d['include_emails']) ? (self::emailList($d['include_emails']) ?? []) : null;
        $exclEmailsJson = $exclEmails ? json_encode($exclEmails) : null;
        $inclEmailsJson = $inclEmails !== null ? json_encode($inclEmails) : null;

        $sources = array_values(array_filter(
            is_array($d['sources'] ?? null) ? $d['sources'] : [],
            fn($u) => is_string($u) && preg_match('#^https?://#i', $u)
        ));

        // Optionales Bild: nur https-Adresse, mit Alt-Text und Kennzeichnung ("AI-generated image of ...").
        $img = is_array($d['image'] ?? null) ? $d['image'] : [];
        $imgUrl = trim((string)($img['url'] ?? ''));
        if (!preg_match('#^https://[^\s<>"\']{4,480}$#i', $imgUrl)) $imgUrl = '';
        $imgAlt = $imgUrl !== '' ? mb_substr(trim((string)($img['alt'] ?? '')), 0, 200) : '';
        $imgCap = $imgUrl !== '' ? mb_substr(trim((string)($img['caption'] ?? '')), 0, 200) : '';

        $db  = Database::getInstance();
        $row = $db->queryOne('SELECT id, status FROM ar_newsletters WHERE webapp_id = ? AND external_id = ?', [$wid, $ext]);
        $sendAt = $sendAtDb ?? date('Y-m-d H:i:s', time() + 900);

        if ($row) {
            $id = (int)$row->id;
            // Nach Versandbeginn nichts mehr aendern (Wiederholung der Software).
            if ($row->status === 'queued') {
                $db->execute(
                    'UPDATE ar_newsletters SET week=?, subject=?, preheader=?, body_text=?, sources_json=?, audience_tags=?, send_at=GREATEST(?, send_at), image_url=?, image_alt=?, image_caption=?, exclude_tags=?, is_launch=?, exclude_emails=?, include_emails=? WHERE id=?',
                    [mb_substr((string)($d['week'] ?? ''), 0, 10) ?: null, mb_substr($subject, 0, 200), mb_substr((string)($d['preheader'] ?? ''), 0, 300),
                     $body, json_encode($sources), json_encode($tags), $sendAt, $imgUrl ?: null, $imgAlt ?: null, $imgCap ?: null, $excl ? json_encode($excl) : null, $isLaunch, $exclEmailsJson, $inclEmailsJson, $id]
                );
            }
        } else {
            $id = (int)$db->insert(
                'INSERT INTO ar_newsletters (webapp_id, external_id, week, subject, preheader, body_text, sources_json, audience_tags, send_at, image_url, image_alt, image_caption, exclude_tags, is_launch, exclude_emails, include_emails)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$wid, $ext, mb_substr((string)($d['week'] ?? ''), 0, 10) ?: null, mb_substr($subject, 0, 200),
                 mb_substr((string)($d['preheader'] ?? ''), 0, 300), $body, json_encode($sources), json_encode($tags), $sendAt,
                 $imgUrl ?: null, $imgAlt ?: null, $imgCap ?: null, $excl ? json_encode($excl) : null, $isLaunch, $exclEmailsJson, $inclEmailsJson]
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
            'recipients' => self::countAudience($wid, $tags, $excl, $exclEmails ?? [], $inclEmails),
            'ready'      => $ready['ok'],
            'reason'     => $ready['reason'],
            'paused'     => self::state('paused_reason') !== null,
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
            $db = Database::getInstance();
            // Pause des Waechters (Software): nichts senden, nur nachfragen, ob sie aufgehoben ist.
            if (self::state('paused_reason') === null) {
                $due = $db->query(
                    "SELECT * FROM ar_newsletters WHERE status IN ('queued','sending') AND send_at <= NOW() ORDER BY send_at, id LIMIT 5"
                );
                foreach ($due as $n) $sent += self::sendBatch($n);
            }
            self::report($sent);
        } catch (\Throwable $e) {
            error_log('[ArNewsletter] tick: ' . $e->getMessage());
        } finally {
            flock($fp, LOCK_UN); fclose($fp);
        }
        return $sent;
    }

    // ────────────────────────────────────────────── Rueckmeldung

    /** Zahlen seit $since fuer einen Mandanten. */
    public static function metrics(int $wid, string $since): array
    {
        $db = Database::getInstance();
        $c = fn(string $sql, array $a) => (int)($db->queryOne($sql, $a)->c ?? 0);
        return [
            'sent'         => $c("SELECT COUNT(*) AS c FROM ar_newsletter_recipients r JOIN ar_newsletters n ON n.id = r.newsletter_id
                                   WHERE n.webapp_id = ? AND r.status = 'sent' AND r.sent_at >= ?", [$wid, $since]),
            'hard_bounces' => $c("SELECT COUNT(*) AS c FROM contacts WHERE webapp_id = ? AND status = 'bounced' AND updated_at >= ?", [$wid, $since]),
            'soft_bounces' => 0, // werden nicht einzeln erfasst
            'complaints'   => $c("SELECT COUNT(*) AS c FROM contacts WHERE webapp_id = ? AND status = 'complained' AND updated_at >= ?", [$wid, $since]),
            'unsubscribes' => $c("SELECT COUNT(*) AS c FROM contacts WHERE webapp_id = ? AND status = 'unsubscribed' AND updated_at >= ?", [$wid, $since]),
        ];
    }

    private static function report(int $sentNow): void
    {
        $url   = trim((string)(getenv('AR_REPORT_URL') ?: ''));
        $token = trim((string)(getenv('AR_REPORT_TOKEN') ?: ''));
        if ($url === '' || $token === '' || !preg_match('#^https://#i', $url)) return;

        $db     = Database::getInstance();
        $paused = self::state('paused_reason') !== null;
        $last   = self::state('last_report_at');
        $age    = $last ? time() - strtotime($last) : PHP_INT_MAX;
        if ($age < 600) return; // hoechstens alle 10 Minuten

        $recent = (int)($db->queryOne("SELECT COUNT(*) AS c FROM ar_newsletters WHERE status IN ('sending','sent') AND started_at >= (NOW() - INTERVAL 48 HOUR)")->c ?? 0) > 0;
        if (!($sentNow > 0 || $paused || ($recent && $age >= 3 * 3600))) return;

        $wids  = $db->query("SELECT DISTINCT webapp_id FROM ar_newsletters WHERE created_at >= (NOW() - INTERVAL 14 DAY) ORDER BY webapp_id");
        $since = date('Y-m-d H:i:s', time() - 86400);
        foreach ($wids as $w) {
            $m = self::metrics((int)$w->webapp_id, $since);
            $m['period_start'] = gmdate('c', time() - 86400);
            $m['period_end']   = gmdate('c');
            $r = self::post($url, $token, $m);
            self::setState('last_report_at', date('Y-m-d H:i:s'));
            if ($r === null) continue; // Fehler: naechster Versuch nach 10 Minuten, Zustand bleibt
            if (!empty($r['paused'])) {
                $why = trim(implode(' ', array_map('strval', (array)($r['reasons'] ?? []))));
                self::setState('paused_reason', 'Waechter der Software: ' . ($why !== '' ? $why : 'pausiert'));
            } else {
                self::setState('paused_reason', null);
            }
        }
    }

    /** @return array|null Antwort der Software oder null bei Fehler. Keine Umleitungen, der Schluessel geht nie woanders hin. */
    private static function post(string $url, string $token, array $body): ?array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false || $code < 200 || $code >= 300) {
            error_log('[ArNewsletter] report -> HTTP ' . $code);
            return null;
        }
        $j = json_decode((string)$raw, true);
        return is_array($j) ? $j : null;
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
        $excl = json_decode((string)($n->exclude_tags ?? ''), true);
        $exE = json_decode((string)($n->exclude_emails ?? ''), true);
        $inE = isset($n->include_emails) && $n->include_emails !== null ? json_decode((string)$n->include_emails, true) : null;
        [$where, $args] = self::audienceSql($wid, $tags, $id, (string)$n->send_at, is_array($excl) ? $excl : [], (int)($n->is_launch ?? 0) === 1, is_array($exE) ? $exE : [], is_array($inE) ? $inE : null);

        $rows = $db->query(
            "SELECT c.id, c.email, c.meta FROM contacts c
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

        $html = self::renderHtml(
            (string)$n->subject, (string)($n->preheader ?? ''), (string)$n->body_text,
            !empty($n->image_url) ? ['url' => (string)$n->image_url, 'alt' => (string)($n->image_alt ?? ''), 'caption' => (string)($n->image_caption ?? '')] : null
        );
        $sent = 0;
        $needsToken = str_contains($html, '{{answer_token}}');

        foreach ($rows as $c) {
            $cid = (int)$c->id;
            // Zeile ZUERST anlegen: wer sie nicht bekommt, wurde schon bedient.
            $claimed = $db->execute('INSERT IGNORE INTO ar_newsletter_recipients (newsletter_id, contact_id) VALUES (?, ?)', [$id, $cid]);
            if ((int)$claimed < 1) continue;

            [$mail, $track] = ArTrackingService::track($wid, 'nl' . $id, $cid, $needsToken ? self::mergeToken($html, $c->meta ?? null) : $html);
            $res = ArMailSender::send($wid, ['email' => (string)$c->email, 'contact_id' => $cid], (string)$n->subject, $mail);
            if (empty($res['ok'])) ArTrackingService::discard($track);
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
    private static function audienceSql(int $wid, array $tags, ?int $newsletterId = null, ?string $sendAt = null, array $exclude = [], bool $launch = false, array $excludeEmails = [], ?array $includeEmails = null): array
    {
        $where = "c.webapp_id = ? AND c.status = 'confirmed'";
        $args  = [$wid];
        if ($newsletterId !== null && $sendAt !== null && !$launch) {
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
        if ($exclude) {
            $ph = implode(',', array_fill(0, count($exclude), '?'));
            $where .= " AND NOT EXISTS (SELECT 1 FROM contact_tag_assignments ax JOIN contact_tags tx ON tx.id = ax.tag_id
                                         WHERE ax.contact_id = c.id AND tx.webapp_id = c.webapp_id AND tx.tag_key IN ({$ph}))";
            $args = array_merge($args, $exclude);
        }
        if ($excludeEmails) {
            $ph = implode(',', array_fill(0, count($excludeEmails), '?'));
            $where .= " AND c.email NOT IN ({$ph})";
            $args = array_merge($args, $excludeEmails);
        }
        if ($includeEmails !== null) {
            if (!$includeEmails) { $where .= ' AND 1 = 0'; }
            else {
                $ph = implode(',', array_fill(0, count($includeEmails), '?'));
                $where .= " AND c.email IN ({$ph})";
                $args = array_merge($args, $includeEmails);
            }
        }
        return [$where, $args];
    }

    /** @return string[]|null gueltige, kleingeschriebene, eindeutige Adressen oder null, wenn keine Liste uebergeben wurde. */
    private static function emailList($v): ?array
    {
        if (!is_array($v)) return null;
        $out = [];
        foreach (array_slice($v, 0, 5000) as $e) {
            if (!is_string($e)) continue;
            $m = ContactService::normalizeEmail($e);
            if (ContactService::isValidEmail($m)) $out[$m] = true;
        }
        return array_keys($out);
    }

    /** Ersetzt {{answer_token}} durch den Schluessel des Empfaengers; ohne Schluessel fuehrt der Link auf die Seite mit E-Mail-Feld. */
    public static function mergeToken(string $html, $meta): string
    {
        $m = is_string($meta) && $meta !== '' ? json_decode($meta, true) : (is_array($meta) ? $meta : null);
        $tok = is_array($m) ? (string)($m['answer_token'] ?? '') : '';
        if ($tok !== '' && preg_match('/^[a-f0-9]{32}$/', $tok)) return str_replace('{{answer_token}}', $tok, $html);
        $html = str_replace('/antwort?t={{answer_token}}&amp;s=', '/situation?s=', $html);
        $html = str_replace('/antwort?t={{answer_token}}&s=', '/situation?s=', $html);
        return str_replace('{{answer_token}}', '', $html);
    }

    public static function countAudience(int $wid, array $tags, array $exclude = [], array $excludeEmails = [], ?array $includeEmails = null): int
    {
        [$where, $args] = self::audienceSql($wid, $tags, null, null, $exclude, false, $excludeEmails, $includeEmails);
        $r = Database::getInstance()->queryOne("SELECT COUNT(*) AS c FROM contacts c WHERE {$where}", $args);
        return (int)($r->c ?? 0);
    }

    // ────────────────────────────────────────────── Darstellung

    /**
     * Text mit "## Ueberschrift" und Absaetzen in einfaches, sicheres HTML.
     * Alles wird zuerst maskiert; nur https-Adressen werden zu Links.
     * Abmeldelink und Impressum haengt ArMailSender an.
     */
    public static function renderHtml(string $subject, string $preheader, string $text, ?array $image = null): string
    {
        $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $link = fn(string $s) => preg_replace(
            '#(https?://[^\s<]+[^\s<.,;:!?)])#i',
            '<a href="$1" style="color:#2563eb;">$1</a>',
            $s
        );

        $out = '';
        $url = $image ? (string)($image['url'] ?? '') : '';
        if ($url !== '' && preg_match('#^https://#i', $url)) {
            // Kleines rundes Bild mit Kennzeichnung (KI-Figur), links neben der Zeile; kein grosses Bild ueber der Mail.
            $cap = trim((string)($image['caption'] ?? ''));
            $out .= '<table role="presentation" cellspacing="0" cellpadding="0" style="margin:0 0 22px;"><tr>'
                . '<td style="padding-right:12px;vertical-align:middle;"><img src="' . $e($url) . '" alt="' . $e((string)($image['alt'] ?? '')) . '" width="52" height="52" style="display:block;width:52px;height:52px;border-radius:50%;"></td>'
                . '<td style="vertical-align:middle;font-size:12px;line-height:1.4;color:#6b7280;">' . $e($cap !== '' ? $cap : 'AI-generated image') . '</td></tr></table>';
        }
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
