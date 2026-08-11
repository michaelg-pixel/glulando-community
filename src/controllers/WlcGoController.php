<?php
/**
 * glulando.de — WlcGoController v1.1 (11.08.2026)
 *
 * GET /wlc/go?t={token} — Klick aus einer Lead-Mail.
 * Zaehlt den Klick und leitet auf die Anmeldeseite des Webinars weiter.
 *
 * v1.1: + Vorbelegung. Name und E-Mail des Empfaengers werden als ?n= und ?e=
 *   an die Anmeldeseite gehaengt und dort ins Formular gesetzt. Der Lead hat
 *   beides bereits einmal hinterlassen — es erneut abzutippen kostet auf dem
 *   Handy spuerbar Anmeldungen. Die Daten stammen aus der eigenen Datenbank,
 *   nicht aus der URL: uebergeben wird nur der Zufallstoken.
 *
 * WARUM EIN ZWISCHENSCHRITT statt direkter Verlinkung: ohne ihn gibt es
 * keinerlei Rueckmeldung, ob die Sequenz ueberhaupt wirkt. Eine Klickrate ist
 * die einzige belastbare Zahl vor der Anmeldung — Oeffnungsraten sind seit
 * Apple Mail Privacy Protection nur noch ein grober Anhaltspunkt.
 *
 * BEWUSST OHNE AUTH: der Empfaenger hat keinen Account. Der Token ist ein
 * 32-stelliger Zufallswert je Empfaenger und taugt nur zum Zaehlen und zur
 * Vorbelegung — er gewaehrt keinen Zugriff und meldet niemanden an. Bei
 * unbekanntem Token wird trotzdem auf die Startseite geleitet statt einen
 * Fehler zu zeigen: ein toter Link in einer Werbemail ist schlimmer als ein
 * ungezaehlter Klick.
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
                    "SELECT r.id, r.email, r.name, w.slug, wa.subdomain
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

                    $q = [];
                    $mail = trim((string)($row->email ?? ''));
                    $name = trim((string)($row->name ?? ''));
                    if ($mail !== '') $q['e'] = $mail;
                    if ($name !== '') $q['n'] = mb_substr($name, 0, 80);
                    if ($q) $target .= '?' . http_build_query($q);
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
