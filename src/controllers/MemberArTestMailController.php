<?php
/**
 * MemberArTestMailController v1.0 (04.09.2026)
 *
 * Schickt EINE Mail aus einem Kampagnen-, Sequenz- oder Node-Editor an
 * eine frei gewaehlte Adresse — zum Gegenlesen im echten Postfach.
 *
 * WARUM NICHT ArMailSender: die grafischen Kampagnen versenden ueber
 * MailService (siehe ArFlowRunnerService::sendMail). Ein Test ueber einen
 * anderen Weg wuerde etwas anderes pruefen als das, was spaeter beim
 * Empfaenger ankommt. Ausserdem greifen bei ArMailSender fuenf Sperren
 * (Domain, Kontingent, Aufwaermen), die einen reinen Korrekturblick
 * unnoetig blockieren wuerden.
 *
 * WARUM DER TEXT AUS DEM BODY KOMMT UND NICHT AUS DER DATENBANK: getestet
 * werden soll der Stand IM EDITOR, auch ungespeichert. Sonst muesste man
 * erst speichern, um zu sehen, ob es sich lohnt zu speichern.
 *
 * ES ENTSTEHT KEIN KONTAKT UND KEIN LAUF. Der Versand taucht in keiner
 * Kampagnenstatistik auf.
 *
 * MISSBRAUCHSSCHUTZ: die Adresse ist frei waehlbar, deshalb Wartezeit
 * zwischen zwei Sendungen und ein Tageslimit je Konto. Der Betreff traegt
 * sichtbar "[TEST]" — eine Werbemail an Fremde laesst sich damit nicht
 * tarnen.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\ArMailSender;

class MemberArTestMailController
{
    /** Sekunden zwischen zwei Testmails desselben Kontos. */
    private const COOLDOWN = 10;

    /** Testmails je Konto und Tag. */
    private const DAY_MAX = 60;

    /** POST /member/autoresponder/testmail */
    public function send(array $params): void
    {
        $acc = AutoresponderAccountService::forUser($this->userId());
        if (!$acc) {
            Response::error('Kein Autoresponder-Zugang vorhanden.', 403);
            return;
        }

        $in = json_decode(file_get_contents('php://input'), true) ?: [];

        $to = strtolower(trim((string)($in['email'] ?? '')));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Response::error('Bitte eine gültige E-Mail-Adresse angeben.', 422);
            return;
        }

        $subject = $this->oneLine((string)($in['subject'] ?? ''), 190);
        $body    = trim((string)($in['body_html'] ?? ''));
        if ($subject === '' || $body === '') {
            Response::error('Betreff und Text dürfen nicht leer sein.', 422);
            return;
        }

        $stop = $this->gate((int)$acc->user_id);
        if ($stop !== '') {
            Response::error($stop, 429);
            return;
        }

        $html = $this->compose(
            $body,
            $to,
            (string)($in['cta_url'] ?? ''),
            (string)($in['cta_text'] ?? '')
        );

        // Gleicher Weg wie der echte Versand (ArMailSender): Absender und Impressum der eigenen Domain, Abmeldelink im Fuss.
        // Der Abmeldelink der Testmail meldet niemanden ab.
        try {
            $r = ArMailSender::send((int)$acc->webapp_id, ['email' => $to, 'contact_id' => 0, 'test' => true], '[TEST] ' . $subject, $html);
        } catch (\Throwable $e) {
            error_log('[ArTestMail] send: ' . $e->getMessage());
            Response::error('Testmail konnte nicht gesendet werden.', 422);
            return;
        }
        if (empty($r['ok'])) {
            Response::error('Testmail konnte nicht gesendet werden: ' . ((string)($r['reason'] ?? '') ?: 'unbekannter Grund'), 422);
            return;
        }

        Response::success(['sent_to' => $to], 'Testmail unterwegs an ' . $to);
    }

    // ────────────────────────────────────────────── intern

    /**
     * Baut den Mailkoerper genau so wie ArFlowRunnerService::sendMail —
     * gleiche Platzhalter, gleicher Button. Nur das Zaehlpixel fehlt: ein
     * Test darf keine Oeffnungsrate erzeugen.
     */
    private function compose(string $body, string $to, string $ctaUrl, string $ctaText): string
    {
        $html = str_replace(['{name}', '{email}'], ['Max', $to], $body);

        $cta = trim($ctaUrl);
        if ($cta !== '' && preg_match('#^https?://#i', $cta)) {
            $txt = trim($ctaText) !== '' ? trim($ctaText) : 'Jetzt ansehen';
            $html .= "<p style='margin:22px 0'><a href='" . htmlspecialchars($cta, ENT_QUOTES, 'UTF-8')
                . "' style='background:#0891B2;color:#fff;padding:12px 22px;border-radius:8px;"
                . "text-decoration:none;font-weight:600'>"
                . htmlspecialchars($txt, ENT_QUOTES, 'UTF-8') . '</a></p>';
        }

        $note = '<p style="margin:26px 0 0;padding-top:12px;border-top:1px solid #e2e8f0;'
            . 'font-size:11px;color:#94a3b8">Testversand aus deinem Autoresponder. '
            . '{name} steht hier beispielhaft für "Max".</p>';

        return '<div style="font-family:-apple-system,BlinkMacSystemFont,sans-serif;'
            . 'font-size:15px;line-height:1.7;color:#0f172a">' . $html . $note . '</div>';
    }

    /**
     * Wartezeit und Tageslimit. Datei statt Tabelle: eine eigene Spalte
     * waere fuer eine Bremse ohne Auswertungsbedarf zu viel Aufwand.
     *
     * @return string Leer = darf senden, sonst der Grund im Klartext.
     */
    private function gate(int $userId): string
    {
        $file = sys_get_temp_dir() . '/ar-testmail-' . $userId . '.json';
        $now  = time();
        $day  = date('Y-m-d');

        $n = 0;
        $t = 0;
        if (is_file($file)) {
            $j = json_decode((string)@file_get_contents($file), true);
            if (is_array($j) && (string)($j['d'] ?? '') === $day) {
                $n = (int)($j['n'] ?? 0);
                $t = (int)($j['t'] ?? 0);
            }
        }

        if ($t > 0 && $now - $t < self::COOLDOWN) {
            return 'Bitte kurz warten — ein Testversand alle ' . self::COOLDOWN . ' Sekunden.';
        }
        if ($n >= self::DAY_MAX) {
            return 'Tageslimit für Testmails erreicht (' . self::DAY_MAX . ').';
        }

        @file_put_contents(
            $file,
            json_encode(['d' => $day, 'n' => $n + 1, 't' => $now]),
            LOCK_EX
        );
        return '';
    }

    /** Einzeilig und ohne Steuerzeichen — sonst waere Kopfzeilen-Injektion moeglich. */
    private function oneLine(string $raw, int $max): string
    {
        $v = preg_replace('/[\r\n\t\x00-\x1F\x7F]+/u', ' ', trim($raw)) ?? '';
        $v = trim(preg_replace('/\s{2,}/u', ' ', $v) ?? '');
        return $v !== '' ? mb_substr($v, 0, $max) : '';
    }

    private function userId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        return (int)$user->sub;
    }
}
