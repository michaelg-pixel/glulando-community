<?php
/**
 * ArSequenceRunnerService v1.0 (04.09.2026)
 *
 * Versendet die kontaktbasierten Sequenzen des Autoresponders
 * (`email_sequences.source = 'autoresponder'`).
 *
 * WARUM ES DEN DIENST BRAUCHT: AutoresponderSequenceService legt Sequenzen,
 * Schritte und Einschreibungen an — versendet aber nichts. Der vorhandene
 * EmailSequenceService::processQueue() joint hart auf `users` und laesst
 * Kontakt-Einschreibungen (user_id NULL, contact_id gesetzt) damit
 * vollstaendig liegen. Die Sequenzseite war bis hier ein Editor ohne
 * Versand: Schritte liessen sich schreiben, es kam nie etwas an.
 *
 * ABGRENZUNG: dieser Dienst fasst AUSSCHLIESSLICH Zeilen mit
 * `contact_id IS NOT NULL` an, EmailSequenceService ausschliesslich solche
 * mit `user_id`. Die beiden Pfade koennen sich dadurch nicht gegenseitig
 * doppelt versenden.
 *
 * ATOMARER CLAIM: vor der Verarbeitung wird next_send_at um 5 Minuten
 * vorgeschoben — genau wie bei den Kampagnen. Zwei parallele Laeufe
 * koennen dieselbe Einschreibung damit nicht gleichzeitig anfassen; ein
 * Absturz gibt sie spaetestens nach 5 Minuten wieder frei.
 *
 * NACHTRUHE: gesendet wird nur zwischen 6 und 21 Uhr (Europe/Berlin).
 * Eine Sequenz mit "nach 2 Tagen" wuerde sonst zu der Uhrzeit zustellen,
 * zu der der Kontakt zwei Tage vorher eingetragen wurde — auch um 3:40.
 *
 * TRACKING: ueber ArTrackingService::track() mit flow_id = 0 und
 * node_key 'seq{Sequenz}-{Schritt}'. Aus, solange nicht je Mandant
 * eingeschaltet.
 *
 * Fail-silent: jeder Fehler bleibt bei einer Einschreibung und stoppt
 * nicht den ganzen Lauf.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArSequenceRunnerService
{
    /** Hoechstens so viele Mails je Aufruf — der Cron laeuft minuetlich. */
    private const BATCH = 60;

    /** Diese Kontaktzustaende werden nie angeschrieben. */
    private const BLOCKED = ['unsubscribed', 'bounced', 'complained'];

    /** Frueheste und spaeteste Versandstunde (Europe/Berlin). */
    private const SEND_FROM = 6;
    private const SEND_TO   = 21;

    /** Je Sequenz und Lauf hoechstens so viele Nachzuegler einschreiben. */
    private const ENROLL_LIMIT = 200;

    /** Nach so vielen Fehlversuchen wird die Einschreibung beendet. */
    private const MAX_FAILS = 5;

    // ────────────────────────────────────────────── Cron-Einstieg

    public static function tick(): array
    {
        $out = ['enrolled' => 0, 'sent' => 0, 'done' => 0];
        try {
            $out['enrolled'] = self::enrollDue();
        } catch (\Throwable $e) {
            error_log('[ArSeqRun] enroll: ' . $e->getMessage());
        }
        try {
            $r = self::sendDue();
            $out['sent'] = $r['sent'];
            $out['done'] = $r['done'];
        } catch (\Throwable $e) {
            error_log('[ArSeqRun] send: ' . $e->getMessage());
        }
        return $out;
    }

    // ────────────────────────────────────────────── Einschreiben

    /**
     * Passende Kontakte nachtragen.
     *
     * WARUM SUCHEN UND NICHT NUR HOOKS: ein Tag kann vergeben oder eine
     * Anmeldung bestaetigt worden sein, bevor die Sequenz aktiv war. Ohne
     * die Suche startet eine gerade eingeschaltete Sequenz erst beim
     * naechsten Neuzugang — was aussieht, als tue sie gar nichts.
     *
     * BEI doi_confirmed ZAEHLT NUR AB ANLAGE DER SEQUENZ. Sonst wuerde
     * eine frisch gebaute Sequenz die gesamte Altliste anschreiben.
     */
    private static function enrollDue(): int
    {
        $db = Database::getInstance();
        $seqs = $db->query(
            "SELECT id, webapp_id, trigger_type, trigger_config, created_at
               FROM email_sequences
              WHERE source = 'autoresponder' AND active = 1
                AND trigger_type IN ('doi_confirmed', 'tag_added')"
        );
        if (!$seqs) return 0;

        $n = 0;
        foreach ($seqs as $s) {
            $wid = (int)$s->webapp_id;
            $sid = (int)$s->id;
            $cfg = json_decode((string)$s->trigger_config, true) ?: [];
            $rows = [];

            if ((string)$s->trigger_type === 'tag_added') {
                $tag = TagService::normalizeKey((string)($cfg['tag'] ?? ''));
                if ($tag === '') continue;
                $rows = $db->query(
                    "SELECT c.id FROM contacts c
                       JOIN contact_tag_assignments a ON a.contact_id = c.id
                       JOIN contact_tags t ON t.id = a.tag_id AND t.tag_key = ?
                      WHERE c.webapp_id = ? AND c.status = 'confirmed'
                        AND NOT EXISTS (SELECT 1 FROM email_sequence_enrollments e
                                         WHERE e.sequence_id = ? AND e.contact_id = c.id)
                      LIMIT " . self::ENROLL_LIMIT,
                    [$tag, $wid, $sid]
                );
            } else {
                $rows = $db->query(
                    "SELECT c.id FROM contacts c
                      WHERE c.webapp_id = ? AND c.status = 'confirmed'
                        AND c.consent_at >= ?
                        AND NOT EXISTS (SELECT 1 FROM email_sequence_enrollments e
                                         WHERE e.sequence_id = ? AND e.contact_id = c.id)
                      LIMIT " . self::ENROLL_LIMIT,
                    [$wid, (string)$s->created_at, $sid]
                );
            }

            foreach ($rows ?: [] as $c) {
                if (AutoresponderSequenceService::enroll($sid, (int)$c->id, $wid)) $n++;
            }
        }
        return $n;
    }

    // ────────────────────────────────────────────── Versenden

    private static function sendDue(): array
    {
        $db  = Database::getInstance();
        $out = ['sent' => 0, 'done' => 0];

        $due = $db->query(
            "SELECT e.id, e.sequence_id, e.contact_id, e.webapp_id, e.current_step, e.context_data
               FROM email_sequence_enrollments e
               JOIN email_sequences s ON s.id = e.sequence_id
                    AND s.source = 'autoresponder' AND s.active = 1
              WHERE e.contact_id IS NOT NULL AND e.status = 'active'
                AND e.next_send_at <= NOW()
              ORDER BY e.next_send_at ASC LIMIT " . self::BATCH
        );
        if (!$due) return $out;

        // Nachtruhe: die faelligen Zeilen werden nicht verworfen, sondern
        // geschlossen auf das naechste Fenster geschoben.
        if (!self::inSendWindow()) {
            $ts = date('Y-m-d H:i:s', self::nextSendWindow());
            foreach ($due as $e) {
                self::later((int)$e->id, $ts);
            }
            return $out;
        }

        foreach ($due as $e) {
            // Atomarer Claim — wer die Zeile bekommt, verarbeitet sie allein.
            $claim = $db->execute(
                "UPDATE email_sequence_enrollments
                    SET next_send_at = DATE_ADD(NOW(), INTERVAL 5 MINUTE)
                  WHERE id = ? AND status = 'active' AND next_send_at <= NOW()",
                [(int)$e->id]
            );
            if ($claim !== 1) continue;

            try {
                $r = self::one($e);
                if (!empty($r['sent'])) $out['sent']++;
                if (!empty($r['done'])) $out['done']++;
            } catch (\Throwable $ex) {
                error_log('[ArSeqRun] one #' . $e->id . ': ' . $ex->getMessage());
                // Ein kaputter Schritt darf den Kontakt nicht in
                // Dauerschleife schicken.
                self::finish((int)$e->id, 'completed');
            }
        }
        return $out;
    }

    /** Genau eine Einschreibung einen Schritt weiterbewegen. */
    private static function one(object $e): array
    {
        $db   = Database::getInstance();
        $next = (int)$e->current_step + 1;

        $step = $db->queryOne(
            "SELECT subject, body_html, cta_url, cta_text
               FROM email_sequence_steps WHERE sequence_id = ? AND step_number = ? LIMIT 1",
            [(int)$e->sequence_id, $next]
        );
        if (!$step) { self::finish((int)$e->id, 'completed'); return ['done' => 1]; }

        $c = $db->queryOne(
            "SELECT id, webapp_id, email, name, status FROM contacts WHERE id = ? AND webapp_id = ? LIMIT 1",
            [(int)$e->contact_id, (int)$e->webapp_id]
        );
        if (!$c || in_array((string)$c->status, self::BLOCKED, true)) {
            self::finish((int)$e->id, 'unsubscribed');
            return ['done' => 1];
        }

        $res  = self::sendMail($c, $step, 'seq' . (int)$e->sequence_id . '-' . $next);
        $sent = !empty($res['ok']);
        if (!$sent) {
            // Tagesmenge, Monatskontingent oder Pause: das ist KEIN Fehler dieser Mail. Spaeter erneut, ohne den Fehlerzaehler
            // hochzusetzen — sonst wuerde die Sequenz bei einer vollen Aufwaermmenge nach fuenf Versuchen einfach beendet.
            if (self::isDeferral((string)($res['reason'] ?? ''))) {
                self::later((int)$e->id, date('Y-m-d H:i:s', time() + 3 * 3600));
                return [];
            }
            // Fehlgeschlagener Versand: in einer Stunde erneut. Aber nicht
            // endlos — eine dauerhaft unzustellbare Adresse wuerde sonst
            // jede Stunde bis in alle Ewigkeit einen Versuch kosten.
            $ctx = json_decode((string)($e->context_data ?? '{}'), true) ?: [];
            $try = (int)($ctx['fails'] ?? 0) + 1;
            if ($try >= self::MAX_FAILS) { self::finish((int)$e->id, 'completed'); return ['done' => 1]; }
            $ctx['fails'] = $try;
            self::later((int)$e->id, date('Y-m-d H:i:s', time() + 3600), $ctx);
            return [];
        }

        $after = $db->queryOne(
            "SELECT delay_hours FROM email_sequence_steps
              WHERE sequence_id = ? AND step_number = ? LIMIT 1",
            [(int)$e->sequence_id, $next + 1]
        );
        if (!$after) {
            $db->execute(
                "UPDATE email_sequence_enrollments
                    SET current_step = ?, status = 'completed', completed_at = NOW()
                  WHERE id = ?",
                [$next, (int)$e->id]
            );
            return ['sent' => 1, 'done' => 1];
        }

        $h = max(0, min(8760, (int)$after->delay_hours));
        $db->execute(
            "UPDATE email_sequence_enrollments
                SET current_step = ?, next_send_at = DATE_ADD(NOW(), INTERVAL ? HOUR)
              WHERE id = ?",
            [$next, $h, (int)$e->id]
        );
        return ['sent' => 1];
    }

    /**
     * Mail bauen und abschicken — gleiche Platzhalter und derselbe Button
     * wie bei den Kampagnen (ArFlowRunnerService::sendMail) und bei der
     * Testmail. Waere der Button hier anders, pruefte die Testmail etwas
     * anderes als das, was ankommt.
     */
    private static function sendMail(object $c, object $s, string $trackKey): array
    {
        $subject = trim((string)($s->subject ?? ''));
        $body    = trim((string)($s->body_html ?? ''));
        if ($subject === '' || $body === '' || empty($c->email)) return ['ok' => false, 'reason' => 'Betreff oder Inhalt fehlt.'];

        $lang = ArMailSender::guessLang($body);
        $name = (string)($c->name ?? '');
        $html = str_replace(
            ['{name}', '{email}'],
            [$name !== '' ? $name : ($lang === 'en' ? 'there' : 'du'), (string)$c->email],
            $body
        );

        $cta = trim((string)($s->cta_url ?? ''));
        if ($cta !== '') {
            $txt = trim((string)($s->cta_text ?? '')) ?: 'Jetzt ansehen';
            $html .= "<p style='margin:22px 0'><a href='" . htmlspecialchars($cta, ENT_QUOTES) .
                "' style='background:#0891B2;color:#fff;padding:12px 22px;border-radius:8px;" .
                "text-decoration:none;font-weight:600'>" . htmlspecialchars($txt, ENT_QUOTES) . "</a></p>";
        }

        // Wie die Kampagnen und Newsletter ueber ArMailSender: Absender und Impressum der eigenen Domain, Abmeldelink je Kontakt,
        // Sperrliste. MailService haengt das glulando-Impressum und die Signatur des Betreibers an – das passt nicht zu fremden Marken.
        $wid = (int)($c->webapp_id ?? 0) ?: (int)($GLOBALS['ar_seq_wid'] ?? 0);
        [$html, $token] = ArTrackingService::track($wid, $trackKey, (int)$c->id, $html);
        try {
            $r = ArMailSender::send($wid, ['email' => (string)$c->email, 'contact_id' => (int)$c->id], $subject, $html, null, $lang);
            if (empty($r['ok'])) ArTrackingService::discard($token);
            return ['ok' => !empty($r['ok']), 'reason' => (string)($r['reason'] ?? '')];
        } catch (\Throwable $e) {
            error_log('[ArSeqRun] mail: ' . $e->getMessage());
            return ['ok' => false, 'reason' => 'Fehler beim Senden.'];
        }
    }

    /** Gruende, bei denen nur gewartet werden muss (Menge, Kontingent, Pause, Versandweg). */
    private static function isDeferral(string $reason): bool
    {
        return (bool)preg_match('/Tagesmenge|Monatskontingent|pausiert|nicht verfügbar|Zustellquoten/u', $reason);
    }

    // ────────────────────────────────────────────── Bausteine

    private static function inSendWindow(): bool
    {
        $h = (int)(new \DateTime('now', new \DateTimeZone('Europe/Berlin')))->format('G');
        return $h >= self::SEND_FROM && $h <= self::SEND_TO;
    }

    /**
     * Naechster erlaubter Versandzeitpunkt. Die gestreute Minute
     * verhindert, dass alle ueber Nacht angesammelten Mails um Punkt 6:00
     * gleichzeitig losschlagen.
     */
    private static function nextSendWindow(): int
    {
        $d = new \DateTime('now', new \DateTimeZone('Europe/Berlin'));
        if ((int)$d->format('G') > self::SEND_TO) $d->modify('+1 day');
        $d->setTime(self::SEND_FROM, random_int(0, 29));
        return $d->getTimestamp();
    }

    private static function later(int $id, string $ts, ?array $ctx = null): void
    {
        try {
            if ($ctx === null) {
                Database::getInstance()->execute(
                    "UPDATE email_sequence_enrollments SET next_send_at = ? WHERE id = ?",
                    [$ts, $id]
                );
                return;
            }
            Database::getInstance()->execute(
                "UPDATE email_sequence_enrollments SET next_send_at = ?, context_data = ? WHERE id = ?",
                [$ts, json_encode($ctx, JSON_UNESCAPED_UNICODE), $id]
            );
        } catch (\Throwable $e) {
            error_log('[ArSeqRun] later: ' . $e->getMessage());
        }
    }

    private static function finish(int $id, string $status): void
    {
        try {
            Database::getInstance()->execute(
                "UPDATE email_sequence_enrollments
                    SET status = ?, completed_at = NOW() WHERE id = ?",
                [$status, $id]
            );
        } catch (\Throwable $e) {
            error_log('[ArSeqRun] finish: ' . $e->getMessage());
        }
    }
}
