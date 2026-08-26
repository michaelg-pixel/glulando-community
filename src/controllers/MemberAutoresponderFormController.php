<?php
/**
 * MemberAutoresponderFormController v1.0 (26.08.2026)
 *
 * Liefert der Oberflaeche alles, was sie fuer den Einbettungscode des
 * Anmeldeformulars braucht.
 *
 * WARUM EIGENER ENDPUNKT: der Code enthaelt die `webapp_id` des Mandanten.
 * Die stand bisher in keiner Antwort — bewusst, weil sie nirgends im
 * Frontend gebraucht wurde. Hier ist sie unvermeidbar, denn das Formular
 * liegt auf einer fremden Seite und muss sagen, in welche Liste es
 * eintraegt. Sie ist kein Geheimnis: der oeffentliche Endpunkt prueft nur,
 * ob zu dieser Id ein aktives Konto gehoert, und legt ausschliesslich
 * unbestaetigte Kontakte an.
 *
 * ABGRENZUNG zu ArOptinController: der ist oeffentlich und nimmt
 * Anmeldungen entgegen. Dieser hier ist die angemeldete Innensicht.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\ArMailSender;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\TagService;

class MemberAutoresponderFormController
{
    /** GET /member/autoresponder/form */
    public function show(array $params): void
    {
        $acc = AutoresponderAccountService::forUser($this->userId());
        if (!$acc) {
            Response::error('Kein Autoresponder-Zugang vorhanden.', 403);
            return;
        }

        $base   = rtrim((string)(getenv('APP_URL') ?: 'https://glulando.de'), '/');
        $wid    = (int)$acc->webapp_id;
        $ready  = ArMailSender::ready($acc);
        $domain = trim((string)($acc->sending_domain ?? ''));

        Response::success([
            'webapp_id'       => $wid,
            'endpoint'        => $base . '/api/v1/ar/optin/' . $wid,
            'domain'          => $domain,
            'domain_verified' => $domain !== '' && (string)($acc->domain_status ?? 'none') === 'verified',
            'send_ready'      => !empty($ready['ok']),
            'reason'          => (string)($ready['reason'] ?? ''),
            'tags'            => TagService::listTags($wid),
        ]);
    }

    private function userId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        return (int)$user->sub;
    }
}
