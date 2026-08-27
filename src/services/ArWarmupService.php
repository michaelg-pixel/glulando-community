<?php
/**
 * ArWarmupService v1.0 (27.08.2026)
 *
 * Automatisches Hochfahren der Versandmenge je Kunde.
 *
 * DAS PROBLEM: eine frische Absenderdomain hat bei Google, Microsoft und
 * GMX keinen Ruf. Wer am ersten Tag 25.000 Mails schickt, wird nicht
 * langsamer zugestellt — er wird als Massenversender eingestuft und landet
 * dauerhaft im Spam. Dieser Ruf laesst sich danach nur ueber Wochen
 * korrigieren, wenn ueberhaupt.
 *
 * DIE STUFE FOLGT DEM VERSAND, NICHT DEM KALENDER: die naechste Stufe wird
 * erst freigegeben, wenn der Kunde die aktuelle zu mindestens der Haelfte
 * genutzt hat. Sonst haette jemand, der zwei Wochen nichts sendet, danach
 * ein Tageskontingent von 60.000 auf einer weiterhin kalten Domain — genau
 * der Schaden, den diese Bremse verhindern soll.
 *
 * DREI ZUSTAENDE:
 *   running  Stufe steigt taeglich, wenn die Quoten sauber sind
 *   hold     Stufe bleibt stehen (Quoten grenzwertig) — Versand laeuft weiter
 *   paused   Versand gestoppt (Quoten ueber der Grenze)
 *   done     Aufwaermen abgeschlossen, keine Tagesgrenze mehr
 *
 * WARUM "hold" UND NICHT NUR "paused": ein sofortiger Vollstopp bei
 * 3 Prozent Bounces waere fuer den Kunden ein Ausfall. Das Einfrieren der
 * Stufe bremst den Schaden, ohne den Betrieb zu unterbrechen. Erst ab der
 * echten Anbietergrenze wird gestoppt.
 *
 * MESSFENSTER 7 TAGE: kuerzere Fenster schwanken zu stark, laengere
 * reagieren zu spaet. Unter MIN_BASE gesendeten Mails wird gar nicht
 * bewertet — jede Quote waere dort Zufall.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class ArWarmupService
{
    /** Tageskontingent der ersten Stufe. */
    public const START = 200;

    /** Steigerung je Stufe. 1.5 verdoppelt die Menge alle zwei Stufen. */
    public const FACTOR = 1.5;

    /** Obergrenze einer Stufe, bevor das Aufwaermen endet. */
    public const MAX_CAP = 100000;

    /** Ab dieser Stufe gilt die Domain als eingelaufen. */
    public const GRADUATE_DAY = 21;

    /** Anteil des Tageskontingents, ab dem die naechste Stufe freigegeben wird. */
    public const USE_RATIO = 0.5;

    /** Unter so vielen Mails im Fenster wird nicht bewertet. */
    public const MIN_BASE = 200;

    public const BOUNCE_HOLD    = 3.0;
    public const BOUNCE_STOP    = 5.0;
    public const COMPLAINT_HOLD = 0.05;
    public const COMPLAINT_STOP = 0.1;

    /** Tageskontingent einer Stufe. */
    public static function capFor(int $day): int
    {
        if ($day < 1) $day = 1;
        $cap = (int)round(self::START * pow(self::FACTOR, $day - 1));
        return min(self::MAX_CAP, $cap);
    }

    /**
     * Darf jetzt gesendet werden? Wird VOR jeder Kampagnenmail gefragt.
     *
     * @return array{ok:bool,reason:string}
     */
    public static function gate(object $acc): array
    {
        $wid = (int)($acc->webapp_id ?? 0);
        if ($wid <= 0) return ['ok' => true, 'reason' => ''];

        $row = self::row($wid);
        if (!$row) return ['ok' => true, 'reason' => '']; // Fail-open: nie den Versand blockieren, weil eine Hilfstabelle klemmt.

        if ((string)$row->status === 'done') return ['ok' => true, 'reason' => ''];

        if ((string)$row->status === 'paused') {
            return ['ok' => false, 'reason' => trim((string)($row->paused_reason ?? ''))
                ?: 'Versand pausiert: die Zustellquoten sind zu hoch.'];
        }

        $cap = self::capFor((int)$row->day_index);
        if ((int)$row->sent_today >= $cap) {
            return ['ok' => false, 'reason' =>
                'Tagesmenge erreicht (' . $cap . ' Mails). Der Versand läuft morgen weiter.'];
        }
        return ['ok' => true, 'reason' => ''];
    }

    /** Nach jedem erfolgreichen Versand. */
    public static function countUp(int $webappId): void
    {
        if ($webappId <= 0) return;
        try {
            Database::getInstance()->execute(
                'UPDATE ar_warmup SET sent_today = sent_today + 1 WHERE webapp_id = ?',
                [$webappId]
            );
        } catch (\Throwable $e) {
            error_log('[ArWarmup] countUp: ' . $e->getMessage());
        }
    }

    /** Alles, was die Oberflaeche braucht. */
    public static function state(object $acc): array
    {
        $wid = (int)($acc->webapp_id ?? 0);
        $row = $wid > 0 ? self::row($wid) : null;
        if (!$row) {
            return ['active' => false, 'status' => 'done', 'day' => 0, 'cap' => 0,
                    'sent_today' => 0, 'left' => 0, 'pct' => 0, 'reason' => '',
                    'bounce' => null, 'complaint' => null, 'measurable' => false,
                    'next_cap' => 0, 'graduate_day' => self::GRADUATE_DAY];
        }

        $st   = (string)$row->status;
        $day  = (int)$row->day_index;
        $cap  = $st === 'done' ? 0 : self::capFor($day);
        $sent = (int)$row->sent_today;

        return [
            'active'       => $st !== 'done',
            'status'       => $st,
            'day'          => $day,
            'cap'          => $cap,
            'sent_today'   => $sent,
            'left'         => $cap > 0 ? max(0, $cap - $sent) : 0,
            'pct'          => $cap > 0 ? min(100, (int)round($sent / $cap * 100)) : 0,
            'next_cap'     => $st === 'done' ? 0 : self::capFor($day + 1),
            'reason'       => (string)($row->paused_reason ?? ''),
            'bounce'       => $row->bounce_rate !== null ? (float)$row->bounce_rate : null,
            'complaint'    => $row->complaint_rate !== null ? (float)$row->complaint_rate : null,
            'measurable'   => (int)$row->base_sends >= self::MIN_BASE,
            'min_base'     => self::MIN_BASE,
            'graduate_day' => self::GRADUATE_DAY,
            'use_ratio'    => self::USE_RATIO,
        ];
    }

    // ────────────────────────────────────────────── intern

    /**
     * Holt die Zeile, legt sie bei Bedarf an und erledigt den Tageswechsel.
     * Bewusst der einzige Ort, an dem Stufe und Zustand fortgeschrieben
     * werden — sonst laufen Versand und Anzeige auseinander.
     */
    private static function row(int $webappId): ?object
    {
        $db = Database::getInstance();
        try {
            $row = $db->queryOne('SELECT * FROM ar_warmup WHERE webapp_id = ?', [$webappId]);
            if (!$row) {
                $db->execute(
                    'INSERT INTO ar_warmup (webapp_id, day_date) VALUES (?, UTC_DATE())
                     ON DUPLICATE KEY UPDATE ar_warmup.webapp_id = ar_warmup.webapp_id',
                    [$webappId]
                );
                $row = $db->queryOne('SELECT * FROM ar_warmup WHERE webapp_id = ?', [$webappId]);
            }
            if (!$row) return null;

            $today = gmdate('Y-m-d');
            if ((string)($row->day_date ?? '') !== $today) {
                $row = self::rollover($row, $today);
            }
            return $row;
        } catch (\Throwable $e) {
            error_log('[ArWarmup] row: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Tageswechsel: Quoten neu bewerten, Zustand setzen, Stufe ggf. erhoehen.
     * Laeuft hoechstens einmal je Tag und Mandant.
     */
    private static function rollover(object $row, string $today): object
    {
        $db  = Database::getInstance();
        $wid = (int)$row->webapp_id;

        $h    = self::health($wid);
        $day  = (int)$row->day_index;
        $sent = (int)$row->sent_today;
        $cap  = self::capFor($day);

        $status = (string)$row->status;
        $reason = '';

        if (!$h['measurable']) {
            // Zu wenig Versand fuer eine Aussage. Weiterlaufen lassen, aber
            // nicht aus einer Pause befreien — die hatte einen Grund.
            if ($status !== 'paused') $status = 'running';
        } elseif ($h['bounce'] >= self::BOUNCE_STOP || $h['complaint'] >= self::COMPLAINT_STOP) {
            $status = 'paused';
            $reason = $h['bounce'] >= self::BOUNCE_STOP
                ? 'Versand pausiert: ' . $h['bounce'] . ' % unzustellbar (Grenze ' . self::BOUNCE_STOP . ' %).'
                : 'Versand pausiert: ' . $h['complaint'] . ' % Beschwerden (Grenze ' . self::COMPLAINT_STOP . ' %).';
        } elseif ($h['bounce'] >= self::BOUNCE_HOLD || $h['complaint'] >= self::COMPLAINT_HOLD) {
            // Grenzwertig: Menge einfrieren, aber weiter senden.
            $status = 'hold';
            $reason = 'Menge eingefroren, bis die Quoten wieder fallen.';
        } else {
            if ($status === 'paused') {
                // Erholt. Nicht dort weitermachen, wo es schiefging —
                // eine Stufe zurueck ist der sichere Wiedereinstieg.
                $day = max(1, (int)floor($day / 2));
            }
            $status = 'running';
        }

        // Stufe steigt nur, wenn die aktuelle wirklich genutzt wurde.
        if ($status === 'running' && $sent >= (int)round($cap * self::USE_RATIO)) {
            $day++;
        }
        if ($status === 'running' && $day >= self::GRADUATE_DAY && $h['measurable']
            && $h['bounce'] < self::BOUNCE_HOLD && $h['complaint'] < self::COMPLAINT_HOLD) {
            $status = 'done';
            $reason = '';
        }

        try {
            $db->execute(
                'UPDATE ar_warmup
                    SET status = ?, day_index = ?, day_date = ?, sent_yesterday = sent_today,
                        sent_today = 0, base_sends = ?, bounce_rate = ?, complaint_rate = ?,
                        paused_reason = ?, evaluated_at = UTC_TIMESTAMP()
                  WHERE webapp_id = ?',
                [$status, $day, $today, $h['sent'],
                 $h['measurable'] ? $h['bounce'] : null,
                 $h['measurable'] ? $h['complaint'] : null,
                 $reason !== '' ? $reason : null, $wid]
            );
        } catch (\Throwable $e) {
            error_log('[ArWarmup] rollover: ' . $e->getMessage());
        }

        $fresh = $db->queryOne('SELECT * FROM ar_warmup WHERE webapp_id = ?', [$wid]);
        return $fresh ?: $row;
    }

    /**
     * Quoten der letzten sieben Tage.
     *
     * Grundgesamtheit sind die tatsaechlich gesendeten Mails, nicht die
     * Kontakte. Nur so bezieht sich die Quote auf denselben Zeitraum wie
     * die Rueckmeldungen — eine Bounce-Quote gegen die Gesamtliste waere
     * bei einer wachsenden Liste dauerhaft zu niedrig.
     */
    public static function health(int $webappId): array
    {
        $out = ['sent' => 0, 'bounced' => 0, 'complained' => 0,
                'bounce' => 0.0, 'complaint' => 0.0, 'measurable' => false];
        try {
            $db = Database::getInstance();

            $s = $db->queryOne(
                'SELECT COUNT(*) AS c FROM ar_mail_sends
                  WHERE webapp_id = ? AND sent_at > (UTC_TIMESTAMP() - INTERVAL 7 DAY)',
                [$webappId]
            );
            $out['sent'] = $s ? (int)$s->c : 0;

            $c = $db->queryOne(
                "SELECT SUM(status = 'bounced')    AS b,
                        SUM(status = 'complained') AS k
                   FROM contacts
                  WHERE webapp_id = ? AND updated_at > (UTC_TIMESTAMP() - INTERVAL 7 DAY)",
                [$webappId]
            );
            $out['bounced']    = $c ? (int)($c->b ?? 0) : 0;
            $out['complained'] = $c ? (int)($c->k ?? 0) : 0;

            if ($out['sent'] >= self::MIN_BASE) {
                $out['measurable'] = true;
                $out['bounce']     = round($out['bounced'] / $out['sent'] * 100, 2);
                $out['complaint']  = round($out['complained'] / $out['sent'] * 100, 2);
            }
        } catch (\Throwable $e) {
            error_log('[ArWarmup] health: ' . $e->getMessage());
        }
        return $out;
    }
}
