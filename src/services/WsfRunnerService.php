<?php
/**
 * glulando.de — WsfRunnerService v1.5 (19.08.2026)
 *
 * v1.5: ZWEI Korrekturen aus dem Cron-Ausfall vom 19.08.2026.
 *
 *       1) cancelInactiveRuns() nutzte "JOIN users". Ist der Teilnehmer-
 *          Account GELOESCHT, liefert der INNER JOIN keine Zeile — der Lauf
 *          wurde also nie beendet, obwohl der Mensch gar nicht mehr
 *          existiert. Folge: seine E-Mail-Schritte liefen dreimal auf
 *          "Keine E-Mail-Adresse" und blieben danach als Leichen liegen; bei
 *          jedem Durchgang wurden sie erneut selektiert. Genau das war der
 *          Grund fuer die 12 dauerhaft haengenden Schritte.
 *          Jetzt LEFT JOIN + "u.id IS NULL" als eigene Abbruchbedingung.
 *
 *       2) + heartbeat(): schreibt bei JEDEM Durchgang platform_settings
 *          'wsf_runner_last_run' (UTC). Damit ist ein Stillstand messbar.
 *          Am 19.08. fehlte der minuetliche Crontab-Eintrag komplett — der
 *          Funnel stand 4 Stunden still und es fiel erst auf, weil ein
 *          angepinnter Workshop-Post fehlte. Die Auswertung liegt bewusst
 *          NICHT hier, sondern im stuendlichen Lauf
 *          (runWsfHeartbeatCheck in src/cron/wsf-runner.php): ein Runner
 *          kann seinen eigenen Ausfall nicht melden.
 *          Der Schreibvorgang steht VOR dem Leer-Return, sonst waere ein
 *          ereignisloser Durchgang von einem Ausfall nicht zu unterscheiden.
 *
 * v1.4: + cancelDs24ProductRuns() — Kauf-Stopp fuer Angebote, die KEIN Kurs
 *       sind (Plan-/Abo-/Feature-Produkte wie 693090 oder 696629).
 *       cancelPurchasedRuns() erkennt den Kauf ausschliesslich ueber
 *       course_enrollments. Bei einem Nicht-Kurs-Produkt entsteht dort nie
 *       ein Eintrag — der Kaeufer bekam also weiterhin Einwand-Post,
 *       Last-Call und Push, mit laufendem Countdown. Genau der Fall, den
 *       WsfRunService::cancelForPurchase() eigentlich verhindern soll.
 *       Erkennung jetzt zusaetzlich ueber den DS24-IPN im audit_log:
 *       Produkt-ID der Sequenz + Kaeufer-Email + Zeitpunkt nach Lauf-Start.
 *       Bewusst zwei Abfragen statt eines korrelierten EXISTS mit
 *       JSON-Extraktion: gibt es keine Sequenz mit digistore_product_id,
 *       wird audit_log gar nicht erst angefasst.
 * v1.3: + cancelInactiveRuns() — Laeufe enden, wenn der Teilnehmer die
 *       Community verlassen hat oder sein Account nicht mehr aktiv ist.
 *       Vorher lief die Sequenz stur weiter und legte Posts fuer jemanden an,
 *       der gar nicht mehr da ist. Zusammen mit {{stop_url}} (Executor v1.2)
 *       gibt es damit einen echten Ausstieg — vorher konnte man Push
 *       abschalten und den Newsletter abbestellen, die Feed-Posts liefen
 *       trotzdem weiter.
 *       Ausserdem: registration_id wandert in den $run, damit der Executor den
 *       Ausstiegs-Link bauen kann.
 * v1.2: Kauf-Stopp erkennt den Kauf primaer ueber wsf_sequences.course_id —
 *       Checkout-Link und Kauf-Erkennung stammen damit aus DERSELBEN Quelle.
 * v1.1: + cancelPurchasedRuns(). Laeuft bei JEDEM Durchgang, unabhaengig
 *       davon ob gerade ein Schritt faellig ist. Bewusst hier und NICHT im
 *       DS24-IPN-Controller: MemberDigistoreController sind ~800 dichte Zeilen
 *       fuer saemtliche Zahlungen der Plattform. Preis: bis zu 1 Minute
 *       Verzoegerung — in der der Kaeufer ohnehin auf der DS24-Dankeseite ist.
 *
 * ZEITBASIS: MySQL laeuft auf UTC, due_at ist UTC -> UTC_TIMESTAMP(),
 * niemals PHP-date(). Auch audit_log.created_at wird per MySQL-NOW()
 * geschrieben und ist damit UTC — direkt mit wsf_runs.start_at vergleichbar.
 *
 * NEBENLAEUFIGKEIT: bedingter Claim auf 'processing'; nur affectedRows = 1
 * fuehrt aus.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WsfRunnerService
{
    public const BATCH = 200;
    private const MAX_ATTEMPTS = 3;
    private const STALE_HOURS = 12;
    private const PURCHASE_LOOKBACK_DAYS = 30;
    /** v1.4: Obergrenze der ausgewerteten IPN-Zeilen pro Durchgang. */
    private const IPN_SCAN_LIMIT = 2000;
    /** v1.5: Schluessel des Lebenszeichens in platform_settings. */
    public const HEARTBEAT_KEY = 'wsf_runner_last_run';

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * @return array{due:int,sent:int,skipped:int,failed:int,stale:int,purchased:int,inactive:int}
     */
    public function processDue(int $limit = self::BATCH): array
    {
        $limit = max(1, min(1000, $limit));
        $stats = ['due' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0,
                  'stale' => 0, 'purchased' => 0, 'inactive' => 0];

        // v1.5: Lebenszeichen ZUERST — ein Durchgang ohne faellige Schritte
        // ist ein gesunder Durchgang und muss als solcher erkennbar sein.
        $this->heartbeat();

        // ZUERST aussortieren, wer keine Nachrichten mehr bekommen darf —
        // danach sind deren Schritte nicht mehr 'pending'.
        $stats['purchased']  = $this->cancelPurchasedRuns();
        $stats['purchased'] += $this->cancelDs24ProductRuns();
        $stats['inactive']   = $this->cancelInactiveRuns();

        $rows = $this->db->query(
            "SELECT rs.id AS rs_id, rs.run_id, rs.step_id, rs.attempts, rs.due_at,
                    r.id AS r_id, r.webapp_id, r.user_id, r.start_at, r.watch_pct,
                    r.sequence_id, r.registration_id,
                    s.step_key, s.channel, s.anchor_key, s.offset_minutes,
                    s.min_watch_pct, s.max_watch_pct, s.payload
             FROM wsf_run_steps rs
             JOIN wsf_runs  r ON r.id = rs.run_id  AND r.status = 'active'
             JOIN wsf_steps s ON s.id = rs.step_id AND s.is_active = 1
             WHERE rs.status = 'pending' AND rs.due_at <= UTC_TIMESTAMP()
             ORDER BY rs.due_at ASC
             LIMIT {$limit}"
        );
        if (empty($rows)) return $stats;

        $executor = new WsfStepExecutor();
        $runSvc   = new WsfRunService();
        $touched  = [];

        foreach ($rows as $row) {
            $stats['due']++;
            $rsId  = (int)$row->rs_id;
            $runId = (int)$row->run_id;

            if ($this->isStale((string)$row->due_at)) {
                $this->finish($rsId, 'skipped', null, 'ueberfaellig > ' . self::STALE_HOURS . 'h');
                $stats['stale']++;
                $touched[$runId] = true;
                continue;
            }

            if (!$this->claim($rsId)) continue;

            // Watch-Gate: Schritte VOR dem Termin laufen immer durch
            // (watch_pct = 0, min_watch_pct = 0).
            $pct = (int)$row->watch_pct;
            if ($pct < (int)$row->min_watch_pct || $pct > (int)$row->max_watch_pct) {
                $this->finish($rsId, 'skipped', null, 'watch_pct ' . $pct . ' ausserhalb Fenster');
                $stats['skipped']++;
                $touched[$runId] = true;
                continue;
            }

            $run = (object)[
                'id' => (int)$row->r_id, 'webapp_id' => (int)$row->webapp_id,
                'user_id' => (int)$row->user_id, 'start_at' => (string)$row->start_at,
                'watch_pct' => $pct, 'sequence_id' => (int)$row->sequence_id,
                'registration_id' => (int)($row->registration_id ?? 0),
            ];
            $step = (object)[
                'step_key' => (string)$row->step_key, 'channel' => (string)$row->channel,
                'anchor_key' => $row->anchor_key, 'offset_minutes' => (int)$row->offset_minutes,
            ];

            $res = $executor->execute($run, $step, $this->decodePayload($row->payload));

            if (!empty($res['ok'])) {
                $this->finish($rsId, 'sent', $res['post_id'] ?? null, null);
                $stats['sent']++;
            } else {
                $final = ((int)$row->attempts + 1) >= self::MAX_ATTEMPTS;
                $this->finish($rsId, $final ? 'failed' : 'pending', null, $res['error'] ?? 'unbekannt');
                if ($final) $stats['failed']++;
                error_log('[WsfRunner] Schritt ' . $rsId . ' (' . $row->channel . '): ' . ($res['error'] ?? '?'));
            }
            $touched[$runId] = true;
        }

        foreach (array_keys($touched) as $runId) {
            $runSvc->closeIfDone((int)$runId);
        }
        return $stats;
    }

    /**
     * v1.5: Lebenszeichen des Runners. Bewusst ein einzelnes UPSERT ohne
     * Transaktion — schlaegt es fehl, ist das kein Grund den Versand zu
     * stoppen, deshalb wird der Fehler nur geloggt.
     */
    private function heartbeat(): void
    {
        try {
            $this->db->execute(
                "INSERT INTO platform_settings (`key`, `value`)
                 VALUES (?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE `value` = UTC_TIMESTAMP()",
                [self::HEARTBEAT_KEY]
            );
        } catch (\Throwable $e) {
            error_log('[WsfRunner] heartbeat: ' . $e->getMessage());
        }
    }

    /**
     * Kauf-Stopp ueber Kurs-Einschreibungen. Erkennung in dieser Reihenfolge:
     *  1) wsf_sequences.course_id -> nur der Kauf GENAU dieses Kurses zaehlt
     *     (derselbe Kurs, aus dem der Checkout-Link gebaut wird).
     *  2) sonst digistore_product_id (Alt-Konfiguration ohne Kurs).
     *  3) sonst jeder DS24-Kurskauf in dieser Community. Grosszuegig, aber im
     *     Zweifel ist "Funnel zu frueh gestoppt" harmloser als "Last-Call an
     *     einen Kunden".
     */
    private function cancelPurchasedRuns(): int
    {
        try {
            $rows = $this->db->query(
                "SELECT r.id
                 FROM wsf_runs r
                 JOIN wsf_sequences s ON s.id = r.sequence_id
                 WHERE r.status = 'active'
                   AND r.start_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL " . self::PURCHASE_LOOKBACK_DAYS . " DAY)
                   AND EXISTS (
                         SELECT 1
                         FROM course_enrollments ce
                         JOIN courses c ON c.id = ce.course_id
                         WHERE ce.user_id = r.user_id
                           AND ce.webapp_id = r.webapp_id
                           AND ce.source = 'digistore24'
                           AND ce.created_at >= r.start_at
                           AND (
                                 (s.course_id IS NOT NULL AND ce.course_id = s.course_id)
                              OR (s.course_id IS NULL AND s.digistore_product_id IS NOT NULL
                                  AND s.digistore_product_id <> ''
                                  AND c.digistore_product_id = s.digistore_product_id)
                              OR (s.course_id IS NULL AND (s.digistore_product_id IS NULL OR s.digistore_product_id = ''))
                           )
                   )
                 LIMIT 200"
            );
        } catch (\Throwable $e) {
            error_log('[WsfRunner] cancelPurchasedRuns: ' . $e->getMessage());
            return 0;
        }
        if (empty($rows)) return 0;

        $svc = new WsfRunService();
        $n = 0;
        foreach ($rows as $r) {
            if ($svc->cancelForPurchase((int)$r->id)) {
                $n++;
                error_log('[WsfRunner] Kauf-Stopp (Kurs): Lauf ' . (int)$r->id . ' beendet');
            }
        }
        return $n;
    }

    /**
     * v1.4: Kauf-Stopp fuer Nicht-Kurs-Angebote.
     *
     * Ist das Funnel-Angebot ein Plan-, Abo- oder Feature-Produkt, entsteht
     * kein course_enrollments-Eintrag; cancelPurchasedRuns() greift dann nie.
     * Hier wird stattdessen der rohe DS24-IPN ausgewertet, den
     * BillingController::digistore24Webhook() ohnehin in audit_log schreibt.
     *
     * Bedingungen fuer einen Treffer (alle drei):
     *  - IPN-Produkt-ID == wsf_sequences.digistore_product_id
     *  - IPN-Kaeufer-Email == Email des Teilnehmers (case-insensitiv)
     *  - IPN-Zeitpunkt >= Lauf-Start (frueherer Kauf gehoert nicht zum Lauf)
     *
     * Ohne gesetzte digistore_product_id passiert hier NICHTS — kein
     * Rateverhalten, kein Fallback "irgendein Kauf". Das ist Absicht: die
     * grosszuegige Fallback-Regel aus cancelPurchasedRuns() waere bei
     * plattformweiten Produkten viel zu breit.
     */
    private function cancelDs24ProductRuns(): int
    {
        try {
            $cands = $this->db->query(
                "SELECT r.id AS run_id, r.start_at,
                        s.digistore_product_id AS pid,
                        LOWER(TRIM(u.email)) AS mail
                 FROM wsf_runs r
                 JOIN wsf_sequences s ON s.id = r.sequence_id
                 JOIN users u ON u.id = r.user_id
                 WHERE r.status = 'active'
                   AND r.start_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL " . self::PURCHASE_LOOKBACK_DAYS . " DAY)
                   AND s.digistore_product_id IS NOT NULL
                   AND s.digistore_product_id <> ''
                   AND u.email IS NOT NULL
                   AND u.email <> ''
                 LIMIT 200"
            );
        } catch (\Throwable $e) {
            error_log('[WsfRunner] cancelDs24ProductRuns Kandidaten: ' . $e->getMessage());
            return 0;
        }
        if (empty($cands)) return 0;

        // Frueheste Lauf-Startzeit bestimmt, wie weit wir in audit_log zurueck
        // schauen muessen — mehr nicht.
        $minStart = null;
        foreach ($cands as $c) {
            $ts = strtotime(((string)$c->start_at) . ' UTC');
            if ($ts === false) continue;
            if ($minStart === null || $ts < $minStart) $minStart = $ts;
        }
        if ($minStart === null) return 0;

        try {
            $ipns = $this->db->query(
                "SELECT JSON_UNQUOTE(JSON_EXTRACT(al.new_value, '$.product_id')) AS pid,
                        LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(al.new_value, '$.email')))) AS mail,
                        al.created_at
                 FROM audit_log al
                 WHERE al.action = 'digistore24_ipn'
                   AND al.created_at >= ?
                   AND JSON_UNQUOTE(JSON_EXTRACT(al.old_value, '$.event')) IN ('payment', 'subscription_payment')
                 ORDER BY al.created_at DESC
                 LIMIT " . self::IPN_SCAN_LIMIT,
                [gmdate('Y-m-d H:i:s', $minStart)]
            );
        } catch (\Throwable $e) {
            error_log('[WsfRunner] cancelDs24ProductRuns IPN-Scan: ' . $e->getMessage());
            return 0;
        }
        if (empty($ipns)) return 0;

        // Pro Produkt+Email den SPAETESTEN Kauf merken. Der Vergleich gegen
        // start_at faellt damit auf einen einzigen Zahlenvergleich zusammen.
        $latest = [];
        foreach ($ipns as $row) {
            $pid  = trim((string)($row->pid ?? ''));
            $mail = trim((string)($row->mail ?? ''));
            if ($pid === '' || $pid === 'null' || $mail === '' || $mail === 'null') continue;
            $ts = strtotime(((string)$row->created_at) . ' UTC');
            if ($ts === false) continue;
            $key = $pid . "\0" . $mail;
            if (!isset($latest[$key]) || $ts > $latest[$key]) $latest[$key] = $ts;
        }
        if (empty($latest)) return 0;

        $svc = new WsfRunService();
        $n = 0;
        foreach ($cands as $c) {
            $key = trim((string)$c->pid) . "\0" . trim((string)$c->mail);
            if (!isset($latest[$key])) continue;

            $startTs = strtotime(((string)$c->start_at) . ' UTC');
            if ($startTs === false || $latest[$key] < $startTs) continue;

            if ($svc->cancelForPurchase((int)$c->run_id)) {
                $n++;
                error_log('[WsfRunner] Kauf-Stopp (DS24-Produkt ' . $c->pid . '): Lauf ' . (int)$c->run_id . ' beendet');
            }
        }
        return $n;
    }

    /**
     * v1.3/v1.5: Laeufe beenden, deren Teilnehmer nicht mehr erreichbar sein
     * will oder kann:
     *  - Account GELOESCHT (v1.5: u.id IS NULL — vorher fiel dieser Fall durch
     *    den INNER JOIN komplett raus und der Lauf blieb ewig aktiv)
     *  - Account nicht mehr 'active' (gesperrt, Refund-Suspend)
     *  - Community-Mitgliedschaft entfernt (ausgetreten oder per Ausstiegs-Link)
     *
     * Ohne diese Pruefung wuerde die Sequenz weiter Posts fuer jemanden
     * anlegen, der gar nicht mehr da ist — unsichtbarer Muell in der DB und
     * im schlechteren Fall Pushes an einen Menschen, der gehen wollte.
     */
    private function cancelInactiveRuns(): int
    {
        try {
            $rows = $this->db->query(
                "SELECT r.id
                 FROM wsf_runs r
                 LEFT JOIN users u ON u.id = r.user_id
                 WHERE r.status = 'active'
                   AND (
                         u.id IS NULL
                      OR u.status <> 'active'
                      OR NOT EXISTS (
                             SELECT 1 FROM user_community_memberships m
                             WHERE m.user_id = r.user_id AND m.webapp_id = r.webapp_id
                         )
                   )
                 LIMIT 200"
            );
        } catch (\Throwable $e) {
            error_log('[WsfRunner] cancelInactiveRuns: ' . $e->getMessage());
            return 0;
        }
        if (empty($rows)) return 0;

        $svc = new WsfRunService();
        $n = 0;
        foreach ($rows as $r) {
            if ($svc->cancel((int)$r->id)) {
                $n++;
                error_log('[WsfRunner] Lauf ' . (int)$r->id . ' beendet (inaktiv/geloescht/ausgetreten)');
            }
        }
        return $n;
    }

    private function claim(int $rsId): bool
    {
        try {
            $affected = $this->db->execute(
                "UPDATE wsf_run_steps SET status = 'processing', attempts = attempts + 1
                 WHERE id = ? AND status = 'pending'",
                [$rsId]
            );
            return (int)$affected === 1;
        } catch (\Throwable $e) {
            error_log('[WsfRunner] claim: ' . $e->getMessage());
            return false;
        }
    }

    private function finish(int $rsId, string $status, ?int $postId, ?string $err): void
    {
        try {
            $this->db->execute(
                "UPDATE wsf_run_steps
                 SET status = ?, post_id = COALESCE(?, post_id),
                     sent_at = CASE WHEN ? = 'sent' THEN UTC_TIMESTAMP() ELSE sent_at END,
                     error_msg = ?
                 WHERE id = ?",
                [$status, $postId, $status, $err !== null ? mb_substr($err, 0, 240) : null, $rsId]
            );
        } catch (\Throwable $e) {
            error_log('[WsfRunner] finish: ' . $e->getMessage());
        }
    }

    private function isStale(string $dueAt): bool
    {
        $due = strtotime($dueAt . ' UTC');
        if ($due === false) return false;
        return (time() - $due) > (self::STALE_HOURS * 3600);
    }

    private function decodePayload($raw): array
    {
        if (is_array($raw)) return $raw;
        if (!is_string($raw) || $raw === '') return [];
        $d = json_decode($raw, true);
        return is_array($d) ? $d : [];
    }
}
