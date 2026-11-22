<?php
/**
 * glulando.de — ArTransport v1.2 (22.11.2026)
 *
 * v1.2: + 'mailjet-smtp' (MailjetSmtpClient). Grund: api.mailjet.com bricht vom
 *       Server aus den TLS-Aufbau ab, der SMTP-Port 587 ist erreichbar.
 *       Umschalten je Konto ueber `provider` = 'mailjet-smtp'.
 *
 * v1.1: + Mailjet als dritter Weg (MailjetMailClient). Grund: SES hat den
 *       Produktionszugriff verweigert, der eigene Hetzner-Server folgt erst
 *       spaeter. Mailjet ueberbrueckt. Umschalten je Konto ueber die Spalte
 *       `provider` ('mailjet'), spaeter auf 'postal' — ohne Umbau.
 *
 * Entscheidet, ueber welchen Weg eine Autoresponder-Mail hinausgeht.
 * NUR fuer den Autoresponder. MailService (Mailjet, Haupt-Account) und
 * Mailgun bleiben unberuehrt und weiter zustaendig fuer alles Transaktionale —
 * Zugaenge, Passwoerter, Auslieferung. Diese Klasse wird von dort nie
 * aufgerufen. Auch der Mailjet-Weg hier nutzt NICHT den Haupt-Account,
 * sondern eigene Zugangsdaten (siehe MailjetMailClient).
 *
 * WARUM EINE WEICHE: der Versandanbieter ist die instabilste Annahme im
 * ganzen Modul. SES verweigert den Produktionszugriff, ein eigener
 * Postal-Server braucht Wochen Aufwaermzeit, ein Dienstleister kann teurer
 * oder unpassend werden. Steht die Wahl an einer Stelle, ist ein Wechsel
 * eine Einstellung — sonst ein Umbau.
 *
 * REIHENFOLGE
 *   1. Spalte `provider` des Kontos (je Kunde umschaltbar)
 *   2. .env AR_PROVIDER (Standard fuer alle)
 *   3. 'ses' (Altbestand — bestehende Konten aendern ihr Verhalten nicht)
 *
 * Ist der gewaehlte Weg nicht eingerichtet, wird NICHT still auf einen
 * anderen ausgewichen. Ein Kunde, dessen Domain bei einem Anbieter
 * bestaetigt ist, darf nicht unbemerkt ueber einen anderen senden — das
 * waere ein Zustellungs- und ein Nachweisproblem zugleich.
 */

namespace Glulando\Services;

class ArTransport
{
    public const SES     = 'ses';
    public const POSTAL  = 'postal';
    public const MAILJET = 'mailjet';
    public const MAILJET_SMTP = 'mailjet-smtp';

    /** @var array<string,object> Ein Zugang je Weg, pro Anfrage. */
    private static array $cache = [];

    /**
     * Zugang fuer ein Konto. Alle Klassen bieten configured() und send()
     * mit gleicher Rueckgabe, deshalb kann der Aufrufer sie gleich behandeln.
     *
     * @param object|null $acc Zeile aus autoresponder_accounts
     */
    public static function client(?object $acc = null): object
    {
        return self::byName(self::nameFor($acc));
    }

    /** Welcher Weg gilt fuer dieses Konto? Auch fuer Anzeige/Diagnose. */
    public static function nameFor(?object $acc = null): string
    {
        $p = strtolower(trim((string)($acc->provider ?? '')));
        if ($p === '') {
            $p = strtolower(trim((string)(getenv('AR_PROVIDER') ?: '')));
        }
        return match ($p) {
            self::POSTAL  => self::POSTAL,
            self::MAILJET => self::MAILJET,
            self::MAILJET_SMTP => self::MAILJET_SMTP,
            default       => self::SES,
        };
    }

    /** Menschenlesbar, fuer die Oberflaeche. */
    public static function label(?object $acc = null): string
    {
        return match (self::nameFor($acc)) {
            self::POSTAL  => 'Eigener Mailserver',
            self::MAILJET => 'Mailjet',
            self::MAILJET_SMTP => 'Mailjet (SMTP)',
            default       => 'Amazon SES',
        };
    }

    private static function byName(string $name): object
    {
        if (isset(self::$cache[$name])) return self::$cache[$name];

        $c = match ($name) {
            self::POSTAL  => new PostalMailClient(),
            self::MAILJET => new MailjetMailClient(),
            self::MAILJET_SMTP => new MailjetSmtpClient(),
            default       => new AwsSesClient(),
        };
        return self::$cache[$name] = $c;
    }
}
