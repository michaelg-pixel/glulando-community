<?php
/**
 * MailSpamCheckController v1.0 (27.08.2026)
 *
 * Prueft eine E-Mail vor dem Versand auf Spam-Merkmale.
 *
 * NUR AUTHENTIFIZIERT, ABER OHNE AUTORESPONDER-KONTO: die Pruefung wird
 * auch dort gebraucht, wo Mitglieder ohne eigenen Autoresponder Texte
 * schreiben (Kampagnen, Benachrichtigungen). Sie liest und schreibt keine
 * Daten, deshalb reicht die Anmeldung.
 *
 * DIE ANTWORT IST EIN VORSCHLAG, KEIN VERBOT. Es gibt bewusst keinen Weg,
 * ueber den ein hoher Wert den Versand blockiert — sonst wuerde eine
 * Faustregel eine gute Mail verhindern.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\MailSpamScoreService;

class MailSpamCheckController
{
    /** Mehr braucht keine Pruefung — schuetzt vor riesigen Rumpfdaten. */
    private const MAX = 200000;

    /** POST /member/mail/spamcheck  Body: { subject, body_html } */
    public function check(array $params): void
    {
        if (!($GLOBALS['auth_user'] ?? null)) {
            Response::error('Nicht autorisiert', 401);
            return;
        }

        $d = json_decode(file_get_contents('php://input'), true) ?: [];

        $subject = mb_substr(trim((string)($d['subject'] ?? '')), 0, 500);
        $html    = (string)($d['body_html'] ?? '');
        if (strlen($html) > self::MAX) $html = substr($html, 0, self::MAX);

        if ($subject === '' && trim($html) === '') {
            Response::error('Betreff oder Text werden benötigt.', 422);
            return;
        }

        try {
            Response::success(MailSpamScoreService::check($subject, $html));
        } catch (\Throwable $e) {
            error_log('[SpamCheck] ' . $e->getMessage());
            Response::error('Prüfung derzeit nicht möglich.', 500);
        }
    }
}
