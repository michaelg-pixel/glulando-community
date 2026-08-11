<?php
/**
 * glulando.de — WlcGoController v1.0 (11.08.2026)
 *
 * GET /wlc/go?t={token} — Klick aus einer Lead-Mail.
 * Zaehlt den Klick und leitet auf die Anmeldeseite des Webinars weiter.
 *
 * WARUM EIN ZWISCHENSCHRITT statt direkter Verlinkung: ohne ihn gibt es
 * keinerlei Rueckmeldung, ob die Sequenz ueberhaupt wirkt. Eine Klickrate ist
 * die einzige belastbare Zahl vor der Anmeldung — Oeffnungsraten sind seit
 * Apple Mail Privacy Protection wertlos.
 *
 * BEWUSST OHNE AUTH: der Empfaenger hat keinen Account. Der Token ist ein
 * 32-stelliger Zufallswert je Empfaenger und taugt nur zum Zaehlen — er
 * gewaehrt keinen Zugriff und meldet niemanden an. Bei unbekanntem Token
 * wird trotzdem auf die Startseite geleitet statt einen Fehler zu zeigen:
 * ein toter Link in einer Werbemail ist schlimmer als ein ungezaehlter Klick.
 *
 * KEIN ABMELDE-ERSATZ: der 1-Klick-Abmeldelink kommt aus MailService
 * (UnsubscribeService), nicht von hier.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class WlcGoController
{
    public function go(array $params = []): void
    {
        $token = trim((string)($_GET['t'] ?? ''));
        $target = 'https://glulando.de/';

        if ($token !== '' && preg_match('/^[a-f0-9]{32}$/', $token)) {
            try {
                $db = Database::getInstance();
                $row = $db->queryOne(
                    "SELECT r.id, w.slug, wa.subdomain
                     FROM wlc_recipients r
                     JOIN wlc_campaigns c ON c.id = r.campaign_id
                     JOIN webinars w      ON w.id = c.webinar_id
                     JOIN webapps wa      ON wa.id = c.webapp_id
                     WHERE r.token = ? LIMIT 1",
                    [$token]
                );
                if ($row && !empty($row->slug)) {
                    $db->execute("UPDATE wlc_recipients SET clicks = clicks + 1 WHERE id = ?", [(int)$row->id]);
                    $sub  = strtolower(trim((string)($row->subdomain ?? '')));
                    $host = ($sub === '' || $sub === 'glulando' || $sub === 'www')
                        ? 'glulando.de' : "{$sub}.glulando.de";
                    $target = 'https://' . $host . '/webinarraum/' . rawurlencode((string)$row->slug);
                }
            } catch (\Throwable $e) {
                error_log('[WlcGo] ' . $e->getMessage());
            }
        }

        header('X-Robots-Tag: noindex');
        header('Cache-Control: private, no-store');
        header('Location: ' . $target, true, 302);
        exit;
    }
}
