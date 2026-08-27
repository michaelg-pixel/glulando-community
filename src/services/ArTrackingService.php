<?php
/**
 * ArTrackingService v1.3 (27.08.2026)
 *
 * v1.3: KLICK AUF EINEN BESTIMMTEN LINK (didUrl). Bisher liess sich nur
 *       fragen "hat der Kontakt irgendwo geklickt". Wer zwei Angebote in
 *       einer Strecke bewirbt, konnte die Gruppen damit nicht trennen.
 *       Die Antwort lag laengst in ar_mail_events.url — sie wurde nur nie
 *       ausgewertet. Gesucht wird nach einem Textstueck der Adresse, nicht
 *       nach der ganzen: an echten Links haengen Kampagnen- und
 *       Partnerparameter, exakt gleich waere keine Adresse je.
 * v1.2: Oeffnung und Klick werden zusaetzlich an den Angebotsmotor
 *       gemeldet (ArOfferPicker::markReaction). Ohne diese Meldung saehe
 *       der Motor nichts: das Interesse bliebe leer, jeder Kontakt liefe
 *       dauerhaft im Kaltstart, und die Drosselung fuer Nichtleser griffe
 *       nie. Der Aufruf ist bewusst fehlertolerant — ein Problem in der
 *       Kampagnenlogik darf weder das Zaehlpixel noch die Weiterleitung
 *       zum Angebot kaputtmachen.
 * v1.1: Pixel- und Klick-Adressen liegen jetzt unter /api/v1/t/… statt
 *       unter /t/…. Grund: index.php gibt Nicht-/api/-Pfade nur an den
 *       Router weiter, wenn dort ein eigener Dispatch-Block steht — fuer
 *       /t/o/ und /t/c/ fehlte er. Jede Oeffnung waere im SPA-Fallback
 *       gelandet (kein Bild), jeder Klick haette die App-Huelle statt der
 *       Weiterleitung bekommen. Die kurzen Pfade bleiben registriert und
 *       koennen zurueckgeholt werden, sobald index.php den Block hat
 *       (kurze Pfade werden von Spamfiltern besser bewertet).
 *
 * Oeffnungen und Klicks fuer die Mails der grafischen Kampagnen.
 *
 * WARUM UEBERHAUPT: ohne Messung ist die Bedingung "Mail geoeffnet" oder
 * "Link geklickt" wertlos — sie muesste immer raten. Mit Messung wird aus
 * der Kampagne ein Ablauf, der auf Verhalten reagiert.
 *
 * AUFBAU
 *   ar_mail_sends   eine Zeile je versendeter Mail, mit Zufallstoken
 *   ar_mail_events  jede Oeffnung / jeder Klick (mehrfach moeglich)
 * Die erste Oeffnung bzw. der erste Klick stehen zusaetzlich direkt an der
 * Sendung (opened_at / clicked_at) — damit braucht die Bedingung im Runner
 * keinen Join.
 *
 * KEIN SIGNIERTES TOKEN, sondern ein zufaelliger Schluessel in der
 * Datenbank. Ein signiertes Token muesste einen Geheimschluessel tragen,
 * dessen Wechsel alle bereits versendeten Mails entwerten wuerde.
 *
 * DATENSCHUTZ: gespeichert werden Zeitpunkt und Ziel-URL. Keine IP, kein
 * User-Agent — beides waere fuer den Zweck (Verhalten im eigenen Ablauf)
 * nicht erforderlich, und was nicht erhoben wird, muss auch nicht geschuetzt
 * werden. Das Zaehlpixel ist kein Drittanbieter-Tracking: es liegt auf der
 * eigenen Domain und misst nur die eigene Zustellung.
 *
 * OEFFNUNGEN SIND UNSCHARF. Viele Mailprogramme laden Bilder nicht oder
 * laden sie vorab (Apple Mail Privacy). Eine gemessene Oeffnung ist ein
 * Hinweis, keine Tatsache — deshalb ist die Bedingung "geklickt" die
 * verlaesslichere.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArTrackingService
{
    /** Praefix der Zaehl-Adressen. Siehe Kopfkommentar v1.1. */
    private const PREFIX = '/api/v1';

    /** Basisadresse fuer Pixel und Klick-Weiterleitung. */
    private static function base(): string
    {
        $host = $_ENV['APP_HOST'] ?? ($_SERVER['HTTP_HOST'] ?? 'glulando.de');
        return 'https://' . $host . self::PREFIX;
    }

    /**
     * Legt die Sendung an und gibt Token zurueck. Ohne Token wird nicht
     * umgeschrieben — dann geht die Mail ungetrackt raus statt gar nicht.
     */
    public static function register(int $wid, int $flowId, string $nodeKey, ?int $runId, int $contactId, int $seq = 0): string
    {
        if ($wid <= 0 || $contactId <= 0) return '';
        try {
            $token = bin2hex(random_bytes(16));
            Database::getInstance()->execute(
                "INSERT INTO ar_mail_sends
                   (webapp_id, flow_id, node_key, run_id, contact_id, token, seq_index, sent_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                [$wid, $flowId, $nodeKey, $runId ?: null, $contactId, $token, max(0, $seq)]
            );
            return $token;
        } catch (\Throwable $e) {
            error_log('[ArTrack] register: ' . $e->getMessage());
            return '';
        }
    }

    /**
     * Schreibt Links auf die Zaehl-Adresse um und haengt das Pixel an.
     *
     * NUR http/https-Links werden umgeschrieben. mailto:, tel: und Anker
     * bleiben unangetastet — eine umgeschriebene Telefonnummer waere kaputt.
     * Der Abmeldelink darf ebenfalls nie ueber die Zaehlung laufen: er muss
     * auch dann funktionieren, wenn die Zaehlung ausfaellt.
     */
    public static function decorate(string $html, string $token): string
    {
        if ($token === '') return $html;
        $base = self::base();

        $html = preg_replace_callback(
            '~href=(["\'])(https?://[^"\']+)\1~i',
            static function ($m) use ($base, $token) {
                $url = $m[2];
                // Abmeldung nie ueber die Zaehlung: /unsubscribe, /abmelden
                // und der Kurzpfad /ab/ der Kundenkampagnen.
                if (stripos($url, '/unsubscribe') !== false
                    || stripos($url, '/abmelden') !== false
                    || stripos($url, '/ab/') !== false) {
                    return $m[0];
                }
                return 'href="' . $base . '/t/c/' . $token . '?u=' . urlencode($url) . '"';
            },
            $html
        ) ?? $html;

        return $html . '<img src="' . $base . '/t/o/' . $token . '.gif" width="1" height="1" ' .
            'alt="" style="display:block;width:1px;height:1px;border:0">';
    }

    /** Oeffnung verbuchen. Mehrfachoeffnungen zaehlen, die erste zaehlt fuer die Bedingung. */
    public static function open(string $token): void
    {
        $s = self::send($token);
        if (!$s) return;
        try {
            $db = Database::getInstance();
            $db->execute("INSERT INTO ar_mail_events (send_id, type, created_at) VALUES (?, 'open', NOW())", [(int)$s->id]);
            $db->execute("UPDATE ar_mail_sends SET opened_at = COALESCE(opened_at, NOW()) WHERE id = ?", [(int)$s->id]);
        } catch (\Throwable $e) {
            error_log('[ArTrack] open: ' . $e->getMessage());
        }
        self::toEngine($s, 'opened');
    }

    /**
     * Klick verbuchen und Ziel zurueckgeben. Ein Klick gilt zugleich als
     * Oeffnung — wer klickt, hat die Mail gesehen, auch wenn das Pixel
     * blockiert war.
     *
     * @return string Ziel-URL, leer wenn unzulaessig
     */
    public static function click(string $token, string $url): string
    {
        if (!preg_match('~^https?://~i', $url)) return '';
        $s = self::send($token);
        if (!$s) return $url;   // Ziel trotzdem ausliefern — der Nutzer kann nichts dafuer
        try {
            $db = Database::getInstance();
            $db->execute(
                "INSERT INTO ar_mail_events (send_id, type, url, created_at) VALUES (?, 'click', ?, NOW())",
                [(int)$s->id, mb_substr($url, 0, 500)]
            );
            $db->execute(
                "UPDATE ar_mail_sends SET clicked_at = COALESCE(clicked_at, NOW()),
                        opened_at = COALESCE(opened_at, NOW()) WHERE id = ?",
                [(int)$s->id]
            );
        } catch (\Throwable $e) {
            error_log('[ArTrack] click: ' . $e->getMessage());
        }
        self::toEngine($s, 'clicked');
        self::toEngine($s, 'opened');
        return $url;
    }

    /**
     * Meldung an den Angebotsmotor.
     *
     * Bewusst fehlertolerant und ganz am Ende: die Weiterleitung zum
     * Angebot und das Zaehlpixel sind das, was der Empfaenger merkt. Ein
     * Fehler in der Kampagnenlogik darf beides nicht aufhalten. Betrifft
     * nur Kampagnen mit Angebotsmotor; sonst trifft das Update keine Zeile.
     */
    private static function toEngine(object $s, string $kind): void
    {
        try {
            ArOfferPicker::markReaction((int)$s->flow_id, (int)$s->contact_id, $kind);
        } catch (\Throwable $e) {
            error_log('[ArTrack] engine: ' . $e->getMessage());
        }
    }

    /**
     * Hat der Kontakt in dieser Kampagne innerhalb des Fensters geoeffnet
     * bzw. geklickt? Gezaehlt werden alle Mails der Kampagne, nicht nur die
     * letzte — sonst haenge die Bedingung davon ab, welche Mail zufaellig
     * zuletzt lief.
     */
    public static function did(string $what, int $flowId, int $contactId, int $hours): bool
    {
        $col = $what === 'clicked' ? 'clicked_at' : 'opened_at';
        $h   = max(1, min(720, $hours));
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT id FROM ar_mail_sends
                  WHERE flow_id = ? AND contact_id = ? AND {$col} IS NOT NULL
                    AND {$col} >= DATE_SUB(NOW(), INTERVAL {$h} HOUR) LIMIT 1",
                [$flowId, $contactId]
            );
            return (bool)$r;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Hat der Kontakt einen Link angeklickt, dessen Adresse dieses
     * Textstueck enthaelt?
     *
     * WARUM UEBER ar_mail_events UND NICHT UEBER ar_mail_sends: an der
     * Sendung steht nur, DASS geklickt wurde. Welche Adresse es war, steht
     * ausschliesslich am Ereignis.
     *
     * Ein leeres Textstueck ergibt bewusst "nein" statt "ja": ein "%%"
     * traefe auf jeden Klick zu und die Bedingung waere still wirkungslos.
     * Die Sonderzeichen von LIKE werden maskiert, sonst wuerde ein
     * Unterstrich in der Adresse zum Platzhalter.
     */
    public static function didUrl(int $flowId, int $contactId, string $needle, int $hours): bool
    {
        $needle = trim($needle);
        if ($needle === '' || $flowId <= 0 || $contactId <= 0) return false;
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $needle) . '%';
        $h    = max(1, min(720, $hours));
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT e.id FROM ar_mail_events e
                   JOIN ar_mail_sends s ON s.id = e.send_id
                  WHERE s.flow_id = ? AND s.contact_id = ? AND e.type = 'click'
                    AND e.url LIKE ?
                    AND e.created_at >= DATE_SUB(NOW(), INTERVAL {$h} HOUR)
                  LIMIT 1",
                [$flowId, $contactId, $like]
            );
            return (bool)$r;
        } catch (\Throwable $e) {
            error_log('[ArTrack] didUrl: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Kennzahlen je Knoten fuer die Buehne.
     *
     * @return array node_key => ['sent'=>, 'opened'=>, 'clicked'=>, 'active'=>]
     */
    public static function statsFor(int $flowId): array
    {
        $out = [];
        try {
            $db = Database::getInstance();
            $rows = $db->query(
                "SELECT node_key,
                        COUNT(*) AS sent,
                        SUM(opened_at IS NOT NULL) AS opened,
                        SUM(clicked_at IS NOT NULL) AS clicked
                   FROM ar_mail_sends WHERE flow_id = ? GROUP BY node_key",
                [$flowId]
            );
            foreach ($rows ?: [] as $r) {
                $out[(string)$r->node_key] = [
                    'sent'    => (int)$r->sent,
                    'opened'  => (int)$r->opened,
                    'clicked' => (int)$r->clicked,
                ];
            }
            // Wer gerade auf dem Knoten wartet — zeigt Staus im Ablauf.
            $wait = $db->query(
                "SELECT current_key, COUNT(*) AS n FROM ar_flow_runs
                  WHERE flow_id = ? AND status = 'active' GROUP BY current_key",
                [$flowId]
            );
            foreach ($wait ?: [] as $w) {
                $k = (string)$w->current_key;
                if (!isset($out[$k])) $out[$k] = [];
                $out[$k]['active'] = (int)$w->n;
            }
        } catch (\Throwable $e) {
            error_log('[ArTrack] statsFor: ' . $e->getMessage());
        }
        return $out;
    }

    private static function send(string $token): ?object
    {
        if (!preg_match('~^[a-f0-9]{32}$~', $token)) return null;
        try {
            return Database::getInstance()->queryOne(
                "SELECT id, flow_id, contact_id FROM ar_mail_sends WHERE token = ? LIMIT 1", [$token]
            ) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
