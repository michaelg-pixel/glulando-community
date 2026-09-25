<?php
/**
 * EmailGuardService v1.0 (25.09.2026)
 *
 * Prueft eine Adresse beim Eintragen, BEVOR ein Kontakt entsteht. Gerade bei
 * Gewinnspielen kommen viele erfundene Adressen — jede davon ist ein Bounce
 * und kostet Reputation auf dem eigenen Mailserver.
 *
 * GEPRUEFT WIRD, IN DIESER REIHENFOLGE:
 *   1. Syntax (filter_var + Grenzen der Laenge)
 *   2. Tippfehler bei grossen Anbietern ("gmial.com") -> Vorschlag
 *   3. Beispiel-/Testdomains (example.com, test.de, mustermann.de …)
 *   4. Wegwerfanbieter (Liste + Muster wie "tempmail", "trashmail")
 *   5. Offensichtlich erfundene Namen vor dem @ (test, asdf, aaaa, 123 …)
 *   6. Systemadressen (noreply, postmaster, abuse …)
 *   7. MX-Eintrag der Domain (Zwischenspeicher ar_domain_mx, 30 Tage)
 *
 * NICHT GEPRUEFT: ob das Postfach existiert (SMTP-Abfrage). Grosse Anbieter
 * antworten darauf nicht verlaesslich und werten Pruefverbindungen als
 * Spam-Verhalten — genau das, was den eigenen Server auf Sperrlisten bringt.
 * Der DOI-Klick ist der eigentliche Existenznachweis.
 *
 * KANONISCHE ADRESSE (canonical): bei Gmail, GMX, Web.de, Outlook, iCloud
 * landen "max+1@gmail.com" und "m.a.x@gmail.com" im selben Postfach. Fuer
 * Gewinnspiele heisst das: beliebig viele Lose mit einem Postfach. Diese
 * Anbieter werden deshalb auf die Grundform zurueckgefuehrt — zugestellt
 * wird trotzdem, weil die Anbieter den Zusatz ohnehin ignorieren.
 * Bei eigenen Domains bleibt die Adresse unangetastet: dort kann "+" eine
 * echte, eigene Bedeutung haben.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class EmailGuardService
{
    private const MX_TTL = 30;

    /** Vertipper grosser Anbieter. Wert = gemeinte Domain. */
    private const TYPO = [
        'gmail.de' => 'gmail.com', 'gmail.con' => 'gmail.com', 'gmial.com' => 'gmail.com',
        'gmai.com' => 'gmail.com', 'gamil.com' => 'gmail.com', 'gmaill.com' => 'gmail.com',
        'gmail.co' => 'gmail.com', 'gmail.cm' => 'gmail.com', 'gmail.om' => 'gmail.com',
        'gmail.comm' => 'gmail.com', 'gnail.com' => 'gmail.com', 'gmal.com' => 'gmail.com',
        'googlemail.de' => 'googlemail.com',
        'gmx.d' => 'gmx.de', 'gmx.dee' => 'gmx.de', 'gmx.com.de' => 'gmx.de', 'gxm.de' => 'gmx.de',
        'gmx.ed' => 'gmx.de', 'gmc.de' => 'gmx.de',
        'web.d' => 'web.de', 'wed.de' => 'web.de', 'web.dee' => 'web.de', 'we.de' => 'web.de',
        'web.com' => 'web.de',
        't-onlie.de' => 't-online.de', 't-onine.de' => 't-online.de', 'tonline.de' => 't-online.de',
        't-online.com' => 't-online.de', 't-onlne.de' => 't-online.de',
        'hotmial.com' => 'hotmail.com', 'hotmai.com' => 'hotmail.com', 'hotmail.con' => 'hotmail.com',
        'hotmal.com' => 'hotmail.com', 'hotmil.com' => 'hotmail.com',
        'outlok.com' => 'outlook.com', 'outlook.con' => 'outlook.com', 'outloo.com' => 'outlook.com',
        'outlook.dee' => 'outlook.de',
        'yahoo.con' => 'yahoo.com', 'yaho.com' => 'yahoo.com', 'yahoo.de.com' => 'yahoo.de',
        'icloud.con' => 'icloud.com', 'iclod.com' => 'icloud.com', 'icoud.com' => 'icloud.com',
        'freenet.d' => 'freenet.de', 'bluewin.c' => 'bluewin.ch', 'gmx.a' => 'gmx.at',
    ];

    /** Anbieter, bei denen +Zusatz (und bei Gmail Punkte) dasselbe Postfach meinen. */
    private const CANON_PLUS = ['gmail.com', 'googlemail.com', 'gmx.de', 'gmx.net', 'gmx.at', 'gmx.ch',
                                'web.de', 'outlook.com', 'outlook.de', 'hotmail.com', 'hotmail.de',
                                'live.com', 'live.de', 'icloud.com', 'me.com', 'posteo.de', 'mailbox.org'];

    private const FAKE_DOMAINS = ['example.com', 'example.de', 'example.org', 'example.net',
                                  'test.de', 'test.com', 'test.org', 'beispiel.de', 'domain.de',
                                  'domain.com', 'mustermann.de', 'musterfirma.de', 'email.de.de',
                                  'localhost', 'invalid.com'];

    private const DISPOSABLE = [
        'mailinator.com', 'trashmail.com', 'trashmail.de', 'trashmail.net', 'wegwerfmail.de',
        'wegwerfmail.net', 'wegwerfemail.de', 'guerrillamail.com', 'guerrillamail.de',
        'guerrillamailblock.com', 'sharklasers.com', 'grr.la', '10minutemail.com', '10minutemail.de',
        'yopmail.com', 'yopmail.fr', 'yopmail.net', 'tempmail.com', 'temp-mail.org', 'temp-mail.io',
        'tempmail.net', 'tempmailo.com', 'tempail.com', 'byom.de', 'spambog.com', 'spambog.de',
        'spamgourmet.com', 'mailnesia.com', 'mintemail.com', 'dispostable.com', 'fakeinbox.com',
        'getnada.com', 'nada.email', 'maildrop.cc', 'mohmal.com', 'emailondeck.com', 'throwawaymail.com',
        'mailcatch.com', 'mytemp.email', 'tempr.email', 'discard.email', 'burnermail.io',
        'einrot.com', 'sofort-mail.de', 'trash-mail.com', 'wegwerf-email.de', 'mail-temporaire.fr',
        'spam4.me', 'mailpoof.com', 'moakt.com', 'tmail.ws', 'tmpmail.org', 'tmpmail.net',
        'emailfake.com', 'fake-mail.net', 'crazymailing.com', 'spamfree24.org', 'kurzepost.de',
        'objectmail.com', 'proxymail.eu', 'rcpt.at', 'trashmail.at', 'trashmail.me', 'wh4f.org',
        'mailexpire.com', 'meltmail.com', 'jetable.org', 'filzmail.com', 'nospam.ze.tc',
        'harakirimail.com', 'mail.tm', 'inboxkitten.com', 'emlhub.com', 'minuteinbox.com',
        'luxusmail.org', 'anonbox.net', 'spoofmail.de', 'squizzy.de', 'teleworm.us', 'dayrep.com',
        'armyspy.com', 'cuvox.de', 'fleckens.hu', 'gustr.com', 'jourrapide.com', 'rhyta.com',
        'superrito.com', 'einrot.de',
    ];

    /** Muster im Domainnamen, die praktisch nur Wegwerfanbieter tragen. */
    private const DISPOSABLE_RE = '~(tempmail|temp-mail|trashmail|trash-mail|wegwerf|throwaway|10minute|'
        . 'minutemail|fakemail|fake-mail|spambox|spamgourmet|disposable|burnermail|mailinator|yopmail)~i';

    /** Erfundene Namen vor dem @. Ziffern dahinter zaehlen mit (test123). */
    private const FAKE_LOCAL_RE = '~^(test(ing|er)?|asdf+|asd|qwe|qwer|qwert[yz]?|yxcv|abc|abcd|abcdef|'
        . 'fake|spam|dummy|muster|mustermann|max\.?mustermann|erika\.?mustermann|nobody|niemand|keine?r?|'
        . 'nein|none|null|foo|foobar|bla+|blabla|xyz|name|email|e-mail)[0-9._-]*$~i';

    private const SYSTEM_LOCAL = ['noreply', 'no-reply', 'donotreply', 'do-not-reply', 'postmaster',
                                  'abuse', 'mailer-daemon', 'hostmaster', 'root'];

    /**
     * @return array{ok:bool, email:string, reason:string, msg:string}
     *         email = kanonische Form (nur bei ok), msg = Text fuer den Besucher
     */
    public static function check(string $raw): array
    {
        $email = strtolower(trim($raw));
        if ($email === '' || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return self::no('syntax', 'Bitte eine gültige E-Mail-Adresse angeben.');
        }
        $at     = strrpos($email, '@');
        $local  = substr($email, 0, $at);
        $domain = substr($email, $at + 1);

        if (isset(self::TYPO[$domain])) {
            return self::no('typo', 'Meintest du ' . $local . '@' . self::TYPO[$domain] . '? Bitte prüfe die Adresse.');
        }
        if (preg_match('~\.(con|cmo|ocm|comm|dee|dde|ed)$~', $domain)) {
            return self::no('typo', 'Die Endung der Adresse sieht vertippt aus. Bitte prüfe sie.');
        }
        if (in_array($domain, self::FAKE_DOMAINS, true)) {
            return self::no('fake_domain', 'Bitte gib deine echte E-Mail-Adresse an.');
        }
        if (in_array($domain, self::DISPOSABLE, true) || preg_match(self::DISPOSABLE_RE, $domain)) {
            return self::no('disposable', 'Wegwerf-Adressen sind leider nicht möglich. Bitte nutze deine echte E-Mail-Adresse.');
        }
        $bare = preg_replace('~\+.*$~', '', $local);
        if (preg_match(self::FAKE_LOCAL_RE, $bare) || preg_match('~^(.)\1{3,}$~', $bare)
            || preg_match('~^[0-9]{1,5}$~', $bare) || strlen($bare) < 2) {
            return self::no('fake_local', 'Bitte gib deine echte E-Mail-Adresse an.');
        }
        if (in_array($bare, self::SYSTEM_LOCAL, true)) {
            return self::no('system', 'Diese Adresse kann keine Nachrichten empfangen. Bitte nutze deine eigene.');
        }
        if (!self::hasMx($domain)) {
            return self::no('no_mx', 'Diese E-Mail-Domain existiert nicht. Bitte prüfe die Adresse.');
        }

        return ['ok' => true, 'email' => self::canonical($email), 'reason' => '', 'msg' => ''];
    }

    /** Grundform bei Anbietern, die +Zusatz/Punkte ignorieren. Sonst unveraendert. */
    public static function canonical(string $email): string
    {
        $email = strtolower(trim($email));
        $at = strrpos($email, '@');
        if ($at === false) return $email;
        $local  = substr($email, 0, $at);
        $domain = substr($email, $at + 1);
        if (!in_array($domain, self::CANON_PLUS, true)) return $email;

        $local = preg_replace('~\+.*$~', '', $local);
        if ($domain === 'gmail.com' || $domain === 'googlemail.com') {
            $local  = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }
        return $local !== '' ? $local . '@' . $domain : $email;
    }

    // ────────────────────────────────────────────── intern

    private static function no(string $reason, string $msg): array
    {
        return ['ok' => false, 'email' => '', 'reason' => $reason, 'msg' => $msg];
    }

    /**
     * MX (oder ersatzweise A) vorhanden? Ergebnis 30 Tage in ar_domain_mx —
     * dieselbe Tabelle nutzt der Listenimport. Eine DNS-Stoerung darf eine
     * echte Adresse nicht abweisen: im Zweifel ja.
     */
    private static function hasMx(string $domain): bool
    {
        $db = Database::getInstance();
        try {
            $r = $db->queryOne(
                "SELECT has_mx FROM ar_domain_mx
                  WHERE domain = ? AND checked_at > (UTC_TIMESTAMP() - INTERVAL " . self::MX_TTL . " DAY) LIMIT 1",
                [$domain]
            );
            if ($r) return (int)$r->has_mx === 1;
        } catch (\Throwable $e) {
            error_log('[EmailGuard] mx cache: ' . $e->getMessage());
        }

        $ok = true;
        try {
            $ok = checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A');
        } catch (\Throwable $e) {
            return true;
        }
        try {
            $db->execute(
                'INSERT INTO ar_domain_mx (domain, has_mx, checked_at) VALUES (?,?,UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE has_mx = VALUES(has_mx), checked_at = UTC_TIMESTAMP()',
                [mb_substr($domain, 0, 190), $ok ? 1 : 0]
            );
        } catch (\Throwable $e) {
            error_log('[EmailGuard] mx save: ' . $e->getMessage());
        }
        return $ok;
    }
}
