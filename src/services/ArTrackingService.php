<?php
/**
 * ArTrackingService v1.4.1 (25.09.2026)
 *
 * v1.4.1: Schluessel fuer die Klick-Signatur auch aus getenv() lesen —
 *       sonst signiert der Cron mit einem Schluessel, den der Webserver
 *       nicht sieht, und jeder Klick landet auf der Startseite.
 *
 * v1.4: DREI KORREKTUREN FUER DEN KLICK-START (start_click).
 *
 *       BOT-KLICKS. Sicherheitsfilter der Firmenpostfaecher (Microsoft
 *       Safe Links, Mimecast, Proofpoint …) rufen JEDEN Link einer Mail
 *       direkt nach der Zustellung auf. Ohne Filter landete jede
 *       Firmenadresse in jeder Klick-Kampagne. Erkannt werden:
 *         - HEAD-Anfragen und bekannte Scanner-Kennungen (User-Agent wird
 *           nur geprueft, nie gespeichert),
 *         - Klicks weniger als FAST_SECONDS nach dem Versand,
 *         - mehrere VERSCHIEDENE Links derselben Mail binnen BURST_SECONDS.
 *           Dann werden auch die kurz zuvor gezaehlten Klicks nachtraeglich
 *           als Bot markiert.
 *       Bot-Klicks werden mit bot = 1 protokolliert (Nachvollziehbarkeit),
 *       setzen aber weder clicked_at noch zaehlen sie fuer Bedingungen,
 *       Angebotsmotor oder Klick-Start. Die Weiterleitung laeuft trotzdem.
 *
 *       OFFENE WEITERLEITUNG. /t/c/{token}?u=… leitete auf JEDE Adresse
 *       weiter, auch mit erfundenem Token — ein fertiges Werkzeug fuer
 *       Phishing unter unserer Domain. Jede Klick-Adresse traegt jetzt
 *       eine HMAC-Signatur (`s`) ueber Token und Ziel. Ohne gueltige
 *       Signatur geht es zur Startseite. Altlasten gibt es nicht:
 *       ar_mail_sends war bei Einfuehrung leer.
 *
 *       &amp; IM ZIEL. Links wurden roh aus dem HTML genommen. Die
 *       CTA-Knoepfe laufen durch htmlspecialchars — aus ?a=1&b=2 wurde
 *       ?a=1&amp;b=2, und genau das ging in die Weiterleitung. Jeder
 *       Digistore-Link mit Partnerparameter kam damit verstuemmelt an.
 *       Die Adresse wird jetzt vor dem Umschreiben entschluesselt.
 *
 * v1.3: KLICK AUF EINEN BESTIMMTEN LINK (didUrl).
 * v1.2: Oeffnung und Klick an den Angebotsmotor (ArOfferPicker::markReaction).
 * v1.1: Pixel- und Klick-Adressen unter /api/v1/t/….
 *
 * AUFBAU
 *   ar_mail_sends   eine Zeile je versendeter Mail, mit Zufallstoken
 *   ar_mail_events  jede Oeffnung / jeder Klick (mehrfach moeglich, bot-Flag)
 *
 * DATENSCHUTZ: gespeichert werden Zeitpunkt, Ziel-URL und das Bot-Flag.
 * Keine IP, kein User-Agent.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArTrackingService
{
    /** Praefix der Zaehl-Adressen. Siehe v1.1. */
    private const PREFIX = '/api/v1';

    /** Klicks so kurz nach dem Versand sind Scanner, kein Mensch. */
    private const FAST_SECONDS = 10;

    /** Zwei verschiedene Links derselben Mail in diesem Abstand = Scanner. */
    private const BURST_SECONDS = 3;

    /** Laenge der Klick-Signatur (Hex-Zeichen). 80 Bit reichen gegen Raten. */
    private const SIG_LEN = 20;

    /**
     * Kennungen von Scannern, Vorschaudiensten und Skripten. Bewusst grob:
     * ein Mensch klickt mit einem Browser, dessen Kennung keinen dieser
     * Begriffe traegt.
     */
    private const BOT_UA = '~(bot|crawl|spider|preview|scanner|safelinks|barracuda|mimecast|proofpoint|'
        . 'messagelabs|symantec|forcepoint|trendmicro|sophos|fortiguard|zscaler|cisco|ironport|'
        . 'curl/|wget|python|go-http-client|java/|okhttp|headlesschrome|phantomjs|libwww|httpclient|axios)~i';

    private static function base(): string
    {
        // Cron hat keinen HTTP_HOST: dann APP_URL, wie beim Abmeldelink.
        $host = (string)($_ENV['APP_HOST'] ?? '');
        if ($host !== '') return 'https://' . $host . self::PREFIX;
        return rtrim((string)(getenv('APP_URL') ?: 'https://glulando.de'), '/') . self::PREFIX;
    }

    /**
     * Zaehlung fuer Sequenzen und Newsletter (flow_id = 0). Nur wenn fuer den
     * Mandanten eingeschaltet (ar_state 'tracking_{wid}' = '1'), denn Oeffnungs-
     * und Klickmessung braucht eine Einwilligung bzw. den Hinweis im Datenschutz.
     *
     * @return array{0:string,1:string} [HTML, Token]; Token leer = nicht gezaehlt
     */
    public static function track(int $wid, string $key, int $contactId, string $html): array
    {
        try {
            $r = Database::getInstance()->queryOne('SELECT v FROM ar_state WHERE k = ?', ['tracking_' . $wid]);
            if (!$r || (string)$r->v !== '1') return [$html, ''];
        } catch (\Throwable $e) {
            return [$html, ''];
        }
        $token = self::register($wid, 0, $key, null, $contactId);
        return [self::decorate($html, $token), $token];
    }

    /** Mail ging nicht raus: Sendung wieder entfernen, sonst zaehlt sie als versendet. */
    public static function discard(string $token): void
    {
        if ($token === '') return;
        try {
            Database::getInstance()->execute('DELETE FROM ar_mail_sends WHERE token = ?', [$token]);
        } catch (\Throwable $e) {
            error_log('[ArTrack] discard: ' . $e->getMessage());
        }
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
     * NUR http/https-Links. mailto:, tel: und Anker bleiben unangetastet.
     * Der Abmeldelink laeuft nie ueber die Zaehlung.
     */
    public static function decorate(string $html, string $token): string
    {
        if ($token === '') return $html;
        $base = self::base();

        $html = preg_replace_callback(
            '~href=(["\'])(https?://[^"\']+)\1~i',
            static function ($m) use ($base, $token) {
                // v1.4: &amp; aus dem HTML zurueck in & — sonst kommt das
                // Ziel mit "&amp;" in den Parametern an.
                $url = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (stripos($url, '/unsubscribe') !== false
                    || stripos($url, '/abmelden') !== false
                    || stripos($url, '/ab/') !== false
                    // Interessen-Links tragen eigenen Token und Signatur.
                    || stripos($url, '/api/v1/i/') !== false) {
                    return $m[0];
                }
                $sig = self::sig($token, $url);
                return 'href="' . $base . '/t/c/' . $token . '?u=' . urlencode($url) .
                    ($sig !== '' ? '&amp;s=' . $sig : '') . '"';
            },
            $html
        ) ?? $html;

        return $html . '<img src="' . $base . '/t/o/' . $token . '.gif" width="1" height="1" ' .
            'alt="" style="display:block;width:1px;height:1px;border:0">';
    }

    /** Oeffnung verbuchen. */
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
     * Ist das Ziel fuer diesen Token signiert? Einziger Weg zu einer
     * Weiterleitung. Oeffentlich, damit der Controller auch im Fehlerfall
     * noch sicher entscheiden kann.
     */
    public static function verified(string $token, string $url, string $sig): bool
    {
        if (!preg_match('~^[a-f0-9]{32}$~', $token) || !preg_match('~^https?://~i', $url)) return false;
        $want = self::sig($token, $url);
        if ($want === '') {
            // Ohne Schluessel kann nicht signiert worden sein. Dann gilt
            // wenigstens: nur echte Sendungen leiten weiter.
            return self::send($token) !== null;
        }
        return $sig !== '' && hash_equals($want, $sig);
    }

    /**
     * Klick verbuchen und Ziel zurueckgeben.
     *
     * @param array $client ['method' => 'GET', 'ua' => '…'] — wird nur geprueft, nie gespeichert
     * @return string Ziel-URL, leer wenn unzulaessig (Signatur fehlt/falsch)
     */
    public static function click(string $token, string $url, string $sig = '', array $client = []): string
    {
        if (!self::verified($token, $url, $sig)) return '';
        $s = self::send($token);
        if (!$s) return $url;   // signiert, also echt — Ziel trotzdem ausliefern

        $reason = self::botReason($s, $client);
        try {
            $db  = Database::getInstance();
            $sid = (int)$s->id;
            $db->execute(
                "INSERT INTO ar_mail_events (send_id, type, url, bot, created_at) VALUES (?, 'click', ?, ?, NOW())",
                [$sid, mb_substr($url, 0, 500), $reason !== '' ? 1 : 0]
            );

            if ($reason === '' && self::burst($sid)) {
                // Mehrere verschiedene Links in Sekunden: auch die eben noch
                // als echt gezaehlten Klicks dieser Mail waren der Scanner.
                $reason = 'burst';
                $db->execute(
                    "UPDATE ar_mail_events SET bot = 1
                      WHERE send_id = ? AND type = 'click'
                        AND created_at >= DATE_SUB(NOW(), INTERVAL " . self::BURST_SECONDS . " SECOND)",
                    [$sid]
                );
                // clicked_at aus den verbliebenen echten Klicks neu bilden.
                $db->execute(
                    "UPDATE ar_mail_sends SET clicked_at =
                        (SELECT MIN(e.created_at) FROM ar_mail_events e
                          WHERE e.send_id = ? AND e.type = 'click' AND e.bot = 0)
                      WHERE id = ?",
                    [$sid, $sid]
                );
            }

            if ($reason === '') {
                $db->execute(
                    "UPDATE ar_mail_sends SET clicked_at = COALESCE(clicked_at, NOW()),
                            opened_at = COALESCE(opened_at, NOW()) WHERE id = ?",
                    [$sid]
                );
            }
        } catch (\Throwable $e) {
            error_log('[ArTrack] click: ' . $e->getMessage());
        }

        if ($reason === '') {
            self::toEngine($s, 'clicked');
            self::toEngine($s, 'opened');
        }
        return $url;
    }

    /** Leerer String = Mensch. Sonst der Grund (nur fuer Lesbarkeit). */
    private static function botReason(object $s, array $client): string
    {
        $method = strtoupper((string)($client['method'] ?? 'GET'));
        if ($method === 'HEAD') return 'head';

        $ua = trim((string)($client['ua'] ?? ''));
        if ($ua === '') return 'no-ua';
        if (preg_match(self::BOT_UA, $ua)) return 'ua';

        // Alter in SQL gerechnet (age), damit PHP- und DB-Zeitzone nicht
        // auseinanderlaufen koennen.
        if (isset($s->age) && (int)$s->age < self::FAST_SECONDS) return 'fast';
        return '';
    }

    /** Wurden binnen BURST_SECONDS mindestens zwei VERSCHIEDENE Links dieser Mail geklickt? */
    private static function burst(int $sendId): bool
    {
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT COUNT(DISTINCT url) AS n FROM ar_mail_events
                  WHERE send_id = ? AND type = 'click'
                    AND created_at >= DATE_SUB(NOW(), INTERVAL " . self::BURST_SECONDS . " SECOND)",
                [$sendId]
            );
            return $r && (int)$r->n >= 2;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Signatur ueber Token und Ziel. Abgeleiteter Schluessel statt
     * ENCRYPTION_KEY direkt — derselbe Schluessel verschluesselt sonst
     * auch die API-Keys, und die beiden Zwecke sollen sich nie beruehren.
     */
    private static function sig(string $token, string $url): string
    {
        // $_ENV UND getenv(): der Cron fuellt beides, der Webserver je nach
        // Setup nur eines davon. Liest der Versand einen anderen Schluessel
        // als die Weiterleitung, passt keine Signatur mehr.
        $root = (string)($_ENV['ENCRYPTION_KEY'] ?? getenv('ENCRYPTION_KEY') ?: '');
        if ($root === '') $root = (string)($_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET') ?: '');
        if ($root === '') return '';
        $key = hash_hmac('sha256', 'ar-track-click-v1', $root);
        return substr(hash_hmac('sha256', $token . '|' . $url, $key), 0, self::SIG_LEN);
    }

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
     * bzw. geklickt? clicked_at wird von Bot-Klicks nie gesetzt (v1.4).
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
     * Textstueck enthaelt? Bot-Klicks zaehlen nicht (v1.4).
     */
    public static function didUrl(int $flowId, int $contactId, string $needle, int $hours): bool
    {
        $needle = trim($needle);
        if ($needle === '' || $flowId <= 0 || $contactId <= 0) return false;
        $h = max(1, min(720, $hours));
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT e.id FROM ar_mail_events e
                   JOIN ar_mail_sends s ON s.id = e.send_id
                  WHERE s.flow_id = ? AND s.contact_id = ? AND e.type = 'click' AND e.bot = 0
                    AND e.url LIKE ?
                    AND e.created_at >= DATE_SUB(NOW(), INTERVAL {$h} HOUR)
                  LIMIT 1",
                [$flowId, $contactId, self::like($needle)]
            );
            return (bool)$r;
        } catch (\Throwable $e) {
            error_log('[ArTrack] didUrl: ' . $e->getMessage());
            return false;
        }
    }

    /** LIKE-Muster mit maskierten Sonderzeichen. Auch vom Klick-Start genutzt. */
    public static function like(string $needle): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($needle)) . '%';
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
                "SELECT id, flow_id, contact_id, webapp_id,
                        TIMESTAMPDIFF(SECOND, sent_at, NOW()) AS age
                   FROM ar_mail_sends WHERE token = ? LIMIT 1",
                [$token]
            ) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
