<?php
/**
 * glulando.de — ResourceDownloadLogger v1.0 (18.08.2026)
 *
 * Erfasst jeden Abruf von /resources/{id}. Bisher gab es dafuer keine Zahl:
 * link_count zaehlt nur Verlinkungen, nicht Abholungen. Ohne diese Zahl laesst
 * sich nicht sagen, ob das Workshop-Geschenk ueberhaupt abgeholt wird — und der
 * Download ist der staerkste Kaufindikator im Funnel.
 *
 * Zuordnung ueber zwei Query-Parameter:
 *   ?reg={optin_token}  -> Registrierung, Lauf, User, Webinar
 *   &src=gift_post|mail_gift|feed|mail|direct
 * Den reg-Token haengt WsfStepExecutor automatisch an Geschenk-Links.
 *
 * Ohne Token wird trotzdem gezaehlt (anonym). Bots werden verworfen, sonst
 * meldet jeder Linkchecker eine Abholung. Wirft nie — ein Zaehlfehler darf die
 * Auslieferung der Datei nicht verhindern.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ResourceDownloadLogger
{
    private const SOURCES = ['gift_post', 'mail_gift', 'feed', 'mail', 'direct'];

    /** Ein Abruf. Fehler werden geschluckt. */
    public static function log(int $resourceId, int $webappId): void
    {
        try {
            if ($resourceId <= 0) return;
            if (self::isBot()) return;

            $db = Database::getInstance();

            $src = strtolower(trim((string)($_GET['src'] ?? '')));
            if (!in_array($src, self::SOURCES, true)) $src = 'direct';

            $userId = null; $regId = null; $runId = null; $webinarId = null;

            $tok = trim((string)($_GET['reg'] ?? ''));
            if ($tok !== '' && strlen($tok) <= 191) {
                $r = $db->queryOne(
                    "SELECT id, user_id, wsf_run_id, webinar_id
                       FROM webinar_registrations WHERE optin_token = ? LIMIT 1",
                    [$tok]
                );
                if ($r) {
                    $regId     = (int)$r->id;
                    $userId    = ((int)($r->user_id ?? 0)) ?: null;
                    $runId     = ((int)($r->wsf_run_id ?? 0)) ?: null;
                    $webinarId = ((int)($r->webinar_id ?? 0)) ?: null;
                }
            }

            // Eingeloggtes Mitglied (falls der Aufruf doch durch Auth lief).
            if ($userId === null) {
                $au = $GLOBALS['auth_user'] ?? null;
                if ($au && !empty($au->sub)) $userId = (int)$au->sub;
            }

            $db->insert(
                "INSERT INTO resource_downloads
                   (webapp_id, resource_id, user_id, registration_id, wsf_run_id,
                    webinar_id, source, ip_hash, created_at)
                 VALUES (?,?,?,?,?,?,?,?,NOW())",
                [$webappId, $resourceId, $userId, $regId, $runId, $webinarId, $src, self::ipHash()]
            );

            $db->execute(
                "UPDATE pdf_resources SET download_count = download_count + 1 WHERE id = ?",
                [$resourceId]
            );
        } catch (\Throwable $e) {
            // bewusst still
        }
    }

    /**
     * IP nur als Hash — die Rohadresse wird fuer die Auswertung nicht gebraucht
     * (DSGVO: Datenminimierung). Salt aus APP_KEY, sonst waere der Hash
     * trivial rueckrechenbar.
     */
    private static function ipHash(): ?string
    {
        $ip = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? ''));
        if ($ip === '') return null;
        $salt = (string)(getenv('APP_KEY') ?: 'glulando');
        return hash('sha256', $salt . '|' . $ip);
    }

    private static function isBot(): bool
    {
        $ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if ($ua === '') return true;
        foreach (['bot', 'crawl', 'spider', 'slurp', 'preview', 'facebookexternalhit',
                  'headless', 'python-requests', 'curl/', 'wget', 'monitor', 'pingdom'] as $needle) {
            if (str_contains($ua, $needle)) return true;
        }
        return false;
    }
}
