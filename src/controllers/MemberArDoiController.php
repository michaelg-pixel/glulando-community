<?php
/**
 * MemberArDoiController v1.0 (26.08.2026)
 *
 * Bestaetigungsmail (Double-Opt-in) des Kunden bearbeiten.
 *
 * ABGRENZUNG zu MemberAutoresponderSenderController: dort steht, WER
 * sendet (Postfach, Name, Impressum). Hier steht, WAS in der allerersten
 * Mail steht. Zwei Vorgaenge, zwei Controller.
 *
 * NICHTS IST PFLICHT: leere Felder bedeuten "Vorgabetext verwenden"
 * (ArDoiMailService::defaults). Ein leerer Betreff wuerde die Mail sonst
 * unbrauchbar machen — deshalb wird beim Speichern NICHT abgelehnt,
 * sondern zurueckgefallen.
 *
 * DIE MECHANIK BLEIBT UNANGETASTET: Knopf, Ersatzlink und der Hinweis
 * "nicht angemeldet?" erzeugt ArDoiMailService selbst. Sie sind der
 * Nachweis der Einwilligung (§ 7 UWG) und stehen nicht zur Wahl.
 *
 * KEINE WERBUNG: HTML wird aus allen Feldern entfernt (ArDoiMailService),
 * damit in dieser Mail kein Angebot, Bild oder fremder Link landen kann.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ArDoiMailService;
use Glulando\Services\AutoresponderAccountService;

class MemberArDoiController
{
    /** GET /member/autoresponder/doi */
    public function show(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;
        Response::success($this->state($acc));
    }

    /**
     * POST /member/autoresponder/doi
     * Body: { subject, headline, text, button } — alle optional.
     */
    public function save(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $c = ArDoiMailService::sanitize($this->json());

        try {
            Database::getInstance()->execute(
                "UPDATE autoresponder_accounts
                    SET doi_subject = ?, doi_headline = ?, doi_text = ?, doi_button = ?,
                        updated_at = NOW()
                  WHERE user_id = ?",
                [
                    $c['subject']  !== '' ? $c['subject']  : null,
                    $c['headline'] !== '' ? $c['headline'] : null,
                    $c['text']     !== '' ? $c['text']     : null,
                    $c['button']   !== '' ? $c['button']   : null,
                    (int)$acc->user_id,
                ]
            );
        } catch (\Throwable $e) {
            error_log('[ARDoi] save: ' . $e->getMessage());
            Response::error('Bestätigungsmail konnte nicht gespeichert werden.', 500);
            return;
        }

        $fresh = AutoresponderAccountService::forUser((int)$acc->user_id);
        Response::success($this->state($fresh ?: $acc), 'Bestätigungsmail gespeichert.');
    }

    // ────────────────────────────────────────────── intern

    /**
     * `values` = was gespeichert ist (leer erlaubt), `defaults` = was
     * stattdessen greift. Die Oberflaeche zeigt die Vorgabe als
     * Platzhalter — so sieht der Kunde, was er ueberschreibt.
     */
    private function state(object $acc): array
    {
        $domain = trim((string)($acc->sending_domain ?? ''));
        $local  = trim((string)($acc->from_local ?? '')) ?: 'kontakt';

        return [
            'values'   => ArDoiMailService::stored($acc),
            'defaults' => ArDoiMailService::defaults(),
            'preview'  => ArDoiMailService::html($acc, '#', ''),
            'from_name'  => trim((string)($acc->from_name ?? '')),
            'from_email' => $domain !== '' ? $local . '@' . $domain : '',
            'limits'   => [
                'subject'  => ArDoiMailService::SUBJECT_MAX,
                'headline' => ArDoiMailService::HEADLINE_MAX,
                'text'     => ArDoiMailService::TEXT_MAX,
                'button'   => ArDoiMailService::BUTTON_MAX,
            ],
        ];
    }

    private function account(): ?object
    {
        $acc = AutoresponderAccountService::forUser($this->userId());
        if (!$acc) {
            Response::error('Kein Autoresponder-Zugang vorhanden.', 403);
            return null;
        }
        return $acc;
    }

    private function userId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        return (int)$user->sub;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
