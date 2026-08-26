<?php
/**
 * MemberAutoresponderSenderController v1.0 (26.08.2026)
 *
 * Absenderangaben des Autoresponder-Kunden: Postfach, Anzeigename,
 * Antwort-an und Impressum.
 *
 * ABGRENZUNG zu MemberAutoresponderDomainController: dort geht es um die
 * technische Freigabe der Domain (DNS, DKIM). Hier um das, was der
 * Empfaenger im Posteingang liest. Zwei getrennte Vorgaenge, zwei
 * Controller — die Domain richtet man einmal ein, den Absender aendert man
 * gelegentlich wieder.
 *
 * WARUM DAS IMPRESSUM PFLICHT IST: ArMailSender haengt es an jede
 * Kampagnenmail (§ 5 DDG, frueher TMG). Fehlt es, versendet er zwar,
 * schreibt aber sichtbar "Impressum noch nicht hinterlegt" in den Fuss.
 * Diese Luecke gehoert beim Einrichten geschlossen, nicht beim ersten
 * Versand entdeckt.
 *
 * KOPFZEILEN-SICHERHEIT: Name und Antwort-an landen unveraendert im
 * Mailkopf. Zeilenumbrueche und Steuerzeichen werden deshalb entfernt,
 * bevor irgendetwas gespeichert wird — nicht erst beim Senden.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ArMailSender;
use Glulando\Services\AutoresponderAccountService;

class MemberAutoresponderSenderController
{
    /** Postfach, solange der Kunde keins gewaehlt hat (wie im ArMailSender). */
    private const DEFAULT_LOCAL = 'kontakt';

    /** Kurz genug fuer den Mailfuss, lang genug fuer eine vollstaendige Anschrift. */
    private const IMPRINT_MAX = 1200;

    /** GET /member/autoresponder/sender */
    public function show(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;
        Response::success($this->state($acc));
    }

    /**
     * POST /member/autoresponder/sender
     *
     * Body: { from_local, from_name, reply_to, imprint }
     *
     * Fehler kommen als 422 mit Klartext — der Kunde soll lesen, WAS an
     * seiner Eingabe nicht passt.
     */
    public function save(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $in = $this->json();

        $local = $this->localPart((string)($in['from_local'] ?? ''));
        if ($local === '') {
            Response::error('Bitte einen Postfachnamen angeben. Erlaubt sind '
                . 'Buchstaben, Ziffern, Punkt, Minus und Unterstrich.', 422);
            return;
        }

        $name = $this->oneLine((string)($in['from_name'] ?? ''), 78);
        if ($name === '') {
            Response::error('Bitte einen Absendernamen angeben. Er steht im '
                . 'Posteingang deiner Empfänger.', 422);
            return;
        }

        $reply = $this->oneLine((string)($in['reply_to'] ?? ''), 190);
        if ($reply !== '' && !filter_var($reply, FILTER_VALIDATE_EMAIL)) {
            Response::error('Die Antwort-Adresse ist keine gültige E-Mail-Adresse.', 422);
            return;
        }

        $imprint = $this->imprint((string)($in['imprint'] ?? ''));
        if (mb_strlen($imprint) < 20) {
            Response::error('Bitte ein vollständiges Impressum hinterlegen '
                . '(Name, Anschrift, Kontakt). Es ist in jeder Werbemail Pflicht '
                . 'und wird automatisch angehängt.', 422);
            return;
        }

        try {
            Database::getInstance()->execute(
                "UPDATE autoresponder_accounts
                    SET from_local = ?, from_name = ?, reply_to = ?, imprint = ?,
                        updated_at = NOW()
                  WHERE user_id = ?",
                [$local, $name, ($reply !== '' ? $reply : null), $imprint, (int)$acc->user_id]
            );
        } catch (\Throwable $e) {
            error_log('[ARSender] save: ' . $e->getMessage());
            Response::error('Absender konnte nicht gespeichert werden.', 500);
            return;
        }

        $fresh = AutoresponderAccountService::forUser((int)$acc->user_id);
        Response::success($this->state($fresh ?: $acc), 'Absender gespeichert.');
    }

    // ────────────────────────────────────────────── intern

    /**
     * Zustand fuer die Oberflaeche. Enthaelt bewusst auch den Versandgrund
     * aus ArMailSender::ready() — der Kunde soll auf DIESER Seite sehen,
     * ob er senden darf, statt es beim Start einer Kampagne zu erfahren.
     */
    private function state(object $acc): array
    {
        $domain   = trim((string)($acc->sending_domain ?? ''));
        $verified = $domain !== '' && (string)($acc->domain_status ?? 'none') === 'verified';

        $stored = (string)($acc->from_local ?? '');
        $local  = $this->localPart($stored);
        if ($local === '') $local = self::DEFAULT_LOCAL;

        $name    = trim((string)($acc->from_name ?? ''));
        $imprint = trim((string)($acc->imprint ?? ''));

        $ready = ArMailSender::ready($acc);

        return [
            'domain'          => $domain,
            'domain_verified' => $verified,
            'from_local'      => $stored !== '' ? $local : '',
            'from_email'      => $domain !== '' ? $local . '@' . $domain : '',
            'from_name'       => $name,
            'reply_to'        => (string)($acc->reply_to ?? ''),
            'imprint'         => $imprint,
            'imprint_max'     => self::IMPRINT_MAX,
            'complete'        => $verified && $name !== '' && $imprint !== '',
            'send_ready'      => !empty($ready['ok']),
            'reason'          => (string)($ready['reason'] ?? ''),
        ];
    }

    /**
     * Nur erlaubte Zeichen im Postfachnamen. Anders als im ArMailSender
     * wird hier KEIN Ersatzwert geliefert: eine leere Rueckgabe ist das
     * Signal fuer "Eingabe unbrauchbar" und soll eine Meldung ausloesen.
     */
    private function localPart(string $raw): string
    {
        $l = strtolower(trim($raw));
        $l = preg_replace('/[^a-z0-9._\-]/', '', $l) ?? '';
        $l = trim($l, '.-_');
        return $l !== '' ? mb_substr($l, 0, 64) : '';
    }

    /** Einzeilig und ohne Steuerzeichen — sonst waere Kopfzeilen-Injektion moeglich. */
    private function oneLine(string $raw, int $max): string
    {
        $v = preg_replace('/[\r\n\t\x00-\x1F\x7F]+/u', ' ', trim($raw)) ?? '';
        $v = trim(preg_replace('/\s{2,}/u', ' ', $v) ?? '');
        return $v !== '' ? mb_substr($v, 0, $max) : '';
    }

    /** Mehrzeilig erlaubt, aber ohne Wagenruecklauf und ohne Steuerzeichen. */
    private function imprint(string $raw): string
    {
        $v = str_replace(["\r\n", "\r"], "\n", trim($raw));
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $v) ?? '';
        $v = preg_replace('/\n{3,}/', "\n\n", $v) ?? '';
        return mb_substr(trim($v), 0, self::IMPRINT_MAX);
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
