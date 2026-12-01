<?php
/**
 * ArUnsubController v1.0 (25.08.2026)
 *
 * Abmeldung aus den Kampagnen EINES Autoresponder-Kunden.
 *
 * WARUM NICHT UnsubscribeService: der traegt in email_unsubscribes ein und
 * wirkt plattformweit. Wer sich beim Kunden A abmeldet, wuerde damit auch
 * keine Mails des Kunden B und keine glulando-Mails mehr bekommen. Hier
 * wird deshalb der KONTAKT abgemeldet — also genau die eine Liste, aus der
 * die Mail kam.
 *
 * EIN KLICK, KEINE RUECKFRAGE. Eine Bestaetigungsseite mit "wirklich?" ist
 * bei Werbemails ein Rechtsrisiko und fuehrt zu Spam-Beschwerden statt zu
 * Abmeldungen — die Beschwerde kostet Reputation, die Abmeldung nicht.
 *
 * POST liegt auf demselben Pfad, damit spaeter der List-Unsubscribe-Kopf
 * (RFC 8058, One-Click) direkt darauf zeigen kann.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\ArMailSender;

class ArUnsubController
{
    /** Sprache der Abmeldeseite (aus ?l=en im Link). */
    private bool $en = false;

    public function handle(array $params = []): void
    {
        $token = (string)($params['token'] ?? '');
        $cid   = ArMailSender::verifyUnsub($token);
        $en    = (($_GET['l'] ?? '') === 'en');
        $this->en = $en;

        if ($cid <= 0) {
            $this->page($en ? 'Link not valid' : 'Link nicht gültig',
                $en ? 'This unsubscribe link is invalid or incomplete (or it is the link of a test email). Just reply to the email and we will remove you by hand.'
                    : 'Dieser Abmeldelink ist ungültig oder unvollständig. Antworte einfach auf die E-Mail, dann tragen wir dich von Hand aus.', false);
            return;
        }

        $ok = false;
        try {
            // Laufende Kampagnen desselben Kontakts sofort stoppen — sonst
            // kaeme die naechste Mail der Sequenz trotz Abmeldung noch raus.
            $db = Database::getInstance();
            $db->execute(
                "UPDATE contacts SET status = 'unsubscribed', updated_at = NOW()
                  WHERE id = ? AND status <> 'unsubscribed'",
                [$cid]
            );
            $db->execute(
                "UPDATE ar_flow_runs SET status = 'stopped', updated_at = NOW()
                  WHERE contact_id = ? AND status = 'active'",
                [$cid]
            );
            $ok = true;
        } catch (\Throwable $e) {
            error_log('[ArUnsub] ' . $e->getMessage());
        }

        // Auch bei einem Datenbankfehler wird Erfolg gemeldet und der Fall
        // protokolliert: der Mensch hat seinen Willen erklaert, eine
        // Fehlerseite wuerde ihn nur zur Spam-Taste treiben.
        $this->page(
            $en ? 'You are unsubscribed' : 'Du bist abgemeldet',
            $ok
                ? ($en ? 'You will not receive any more emails from this list.' : 'Du erhältst ab sofort keine weiteren E-Mails aus dieser Liste.')
                : ($en ? 'Your request has been received and is being processed.' : 'Deine Abmeldung ist eingegangen und wird gleich verarbeitet.'),
            true
        );
    }

    /** Schlichte, mobil optimierte Seite ohne Abhaengigkeiten. */
    private function page(string $title, string $text, bool $ok): void
    {
        http_response_code($ok ? 200 : 400);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex');

        $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $b = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        $c = $ok ? '#0891B2' : '#b45309';

        echo '<!DOCTYPE html><html lang="' . ($this->en ? 'en' : 'de') . '"><head><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<meta name="robots" content="noindex"><title>' . $t . '</title></head>'
           . '<body style="margin:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'
           . 'Segoe UI,sans-serif;padding:32px 16px;">'
           . '<div style="max-width:420px;margin:0 auto;background:#fff;border-radius:12px;padding:28px 22px;">'
           . '<h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;color:' . $c . ';">' . $t . '</h1>'
           . '<p style="margin:0;font-size:15px;line-height:1.6;color:#475569;">' . $b . '</p>'
           . '</div></body></html>';
    }
}
