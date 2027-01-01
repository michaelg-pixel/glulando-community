<?php
/**
 * ArClickCountService v1.0 — anonyme Klickzaehlung fuer Newsletter und Sequenzen.
 *
 * Gezaehlt wird nur die Summe je Mail und Link. Es gibt kein Zaehlpixel und keinen
 * Bezug zum Empfaenger (kein Kontakt, keine IP, kein User-Agent wird gespeichert).
 * Links mit persoenlichen Teilen (Token, E-Mail, Antwortlinks) bleiben unveraendert.
 * Je Mandant schaltbar: ar_state 'tracking_{wid}' = '1'. Standard aus.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArClickCountService
{
    private const PERSONAL = '~(\{\{|@|%40|[?&](t|token|email|code|s)=|/start/|/situation|/antwort|unsubscribe|abmelden|/ab/|/api/v1/|[a-f0-9]{24,})~i';
    private const BOT_UA = '~(bot|crawl|spider|preview|scanner|safelinks|barracuda|mimecast|proofpoint|curl/|wget|python|go-http-client|java/|okhttp|headlesschrome|httpclient|axios)~i';

    private static bool $schemaOk = false;

    private static function ensureSchema(): void
    {
        if (self::$schemaOk) return;
        Database::getInstance()->execute(
            "CREATE TABLE IF NOT EXISTS ar_link_counts (
               token      CHAR(32)     NOT NULL PRIMARY KEY,
               webapp_id  INT UNSIGNED NOT NULL,
               node_key   VARCHAR(24)  NOT NULL,
               url        VARCHAR(700) NOT NULL,
               clicks     INT UNSIGNED NOT NULL DEFAULT 0,
               KEY idx_ar_lc_node (webapp_id, node_key)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        self::$schemaOk = true;
    }

    public static function enabled(int $wid): bool
    {
        $r = Database::getInstance()->queryOne('SELECT v FROM ar_state WHERE k = ?', ['tracking_' . $wid]);
        return $r && (string)$r->v === '1';
    }

    /** Links auf die Zaehl-Adresse umschreiben. Bei jedem Fehler bleibt die Mail unveraendert. */
    public static function rewrite(int $wid, string $key, string $html): string
    {
        try {
            if (!self::enabled($wid)) return $html;
            self::ensureSchema();
            $host = (string)($_ENV['APP_HOST'] ?? '');
            $base = $host !== '' ? 'https://' . $host : rtrim((string)(getenv('APP_URL') ?: 'https://glulando.de'), '/');
            return preg_replace_callback(
                '~href=(["\'])(https?://[^"\']+)\1~i',
                static function ($m) use ($wid, $key, $base) {
                    $url = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (strlen($url) > 700 || preg_match(self::PERSONAL, $url)) return $m[0];
                    // Gleiche Mail + gleiches Ziel = gleicher Zaehler fuer alle Empfaenger.
                    $token = substr(hash('sha256', $wid . '|' . $key . '|' . $url), 0, 32);
                    Database::getInstance()->execute(
                        'INSERT IGNORE INTO ar_link_counts (token, webapp_id, node_key, url) VALUES (?, ?, ?, ?)',
                        [$token, $wid, $key, $url]
                    );
                    return 'href="' . $base . '/api/v1/t/k/' . $token . '"';
                },
                $html
            ) ?? $html;
        } catch (\Throwable $e) {
            error_log('[ArClickCount] rewrite: ' . $e->getMessage());
            return $html;
        }
    }

    /** Ziel zum Token; zaehlt den Klick, ausser bei erkennbaren Scannern. Leer = unbekannt. */
    public static function hit(string $token, string $method, string $ua): string
    {
        if (!preg_match('~^[a-f0-9]{32}$~', $token)) return '';
        try {
            $db = Database::getInstance();
            $r = $db->queryOne('SELECT url FROM ar_link_counts WHERE token = ?', [$token]);
            if (!$r) return '';
            if (strtoupper($method) !== 'HEAD' && trim($ua) !== '' && !preg_match(self::BOT_UA, $ua)) {
                $db->execute('UPDATE ar_link_counts SET clicks = clicks + 1 WHERE token = ?', [$token]);
            }
            return (string)$r->url;
        } catch (\Throwable $e) {
            error_log('[ArClickCount] hit: ' . $e->getMessage());
            return '';
        }
    }

    /**
     * Klickzahlen der Newsletter an die Social-Media-Software melden, hoechstens alle 6 Stunden.
     * Anonym heisst: Klicks, keine eindeutigen Personen; auf die Empfaengerzahl gedeckelt.
     */
    public static function report(): void
    {
        $url   = trim((string)(getenv('AR_REPORT_URL') ?: ''));
        $token = trim((string)(getenv('AR_REPORT_TOKEN') ?: ''));
        if (!preg_match('#^https://.*/metrics$#i', $url) || $token === '') return;
        $url = preg_replace('#/metrics$#i', '/newsletter-stats', $url);

        try {
            $db = Database::getInstance();
            $last = $db->queryOne("SELECT v FROM ar_state WHERE k = 'last_stats_at'");
            if ($last && time() - (int)$last->v < 6 * 3600) return;

            $rows = $db->query(
                "SELECT n.id, n.webapp_id, n.external_id,
                        (SELECT COUNT(*) FROM ar_newsletter_recipients r WHERE r.newsletter_id = n.id AND r.status = 'sent') AS sent
                   FROM ar_newsletters n
                  WHERE n.status IN ('sending','sent') AND n.started_at >= (NOW() - INTERVAL 7 DAY)"
            );
            $done = false;
            foreach ($rows ?: [] as $n) {
                $sent = (int)$n->sent;
                if ($sent === 0 || !self::enabled((int)$n->webapp_id)) continue;
                self::ensureSchema();
                $links = $db->query(
                    'SELECT url, clicks FROM ar_link_counts WHERE webapp_id = ? AND node_key = ? ORDER BY clicks DESC LIMIT 200',
                    [(int)$n->webapp_id, 'nl' . $n->id]
                );
                $total = 0;
                $list = [];
                foreach ($links ?: [] as $l) {
                    $total += (int)$l->clicks;
                    $list[] = ['url' => (string)$l->url, 'unique_clicks' => (int)$l->clicks];
                }
                ArNewsletterService::post($url, $token, [
                    'newsletter' => (string)$n->external_id, 'sent' => $sent,
                    'unique_opens' => 0, 'unique_clicks' => min($total, $sent), 'links' => $list,
                ]);
                $done = true;
            }
            if ($done) {
                $db->execute(
                    "INSERT INTO ar_state (k, v) VALUES ('last_stats_at', ?) ON DUPLICATE KEY UPDATE v = VALUES(v), updated_at = CURRENT_TIMESTAMP",
                    [(string)time()]
                );
            }
        } catch (\Throwable $e) {
            error_log('[ArClickCount] report: ' . $e->getMessage());
        }
    }
}
