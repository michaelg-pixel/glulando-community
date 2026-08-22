<?php
/**
 * glulando.de — Signup Space Redirect Service v1.0
 * 22.08.2026
 *
 * ZWECK
 * Ein Besucher kommt ueber einen externen Kanal (YouTube-Video, Newsletter,
 * Anzeige) mit einem konkreten Versprechen — "die Aufloesung liegt im
 * Space X". Nach der Anmeldung landete er bisher pauschal im Feed
 * (/dashboard), das Versprechen verpuffte genau im entscheidenden Moment.
 *
 * Der bestehende Weg /dashboard?openSpace={id} funktioniert nur, solange
 * der Nutzer im SELBEN Browser bleibt: member-open-space-login-restore-
 * patch.js legt das Ziel im localStorage ab. Beim Magic Link wird der
 * Bestaetigungslink aber sehr oft in einem ANDEREN Kontext geoeffnet
 * (Gmail-/Instagram-Webview) -> localStorage weg -> Ziel verloren.
 * Dieselbe Ursache wie beim Referral-Bug, den MagicLinkController v1.1
 * geloest hat: die Absicht muss serverseitig am User haengen.
 *
 * Speicher: users.signup_open_space (BIGINT NULL). EINMALIG — consume()
 * leert das Feld, damit ein spaeterer Login wieder normal im Dashboard
 * endet.
 *
 * SICHERHEIT
 * - Nur eine Ganzzahl wird gespeichert, nie ein Pfad aus der URL
 *   -> Open-Redirect ist konstruktiv ausgeschlossen.
 * - Der Space muss existieren, aktiv und nicht archiviert sein UND zur
 *   webapp des Signups gehoeren. Sonst wird nichts gespeichert.
 * - Rueckgabe ist immer ein relativer In-App-Pfad.
 *
 * Alle Methoden sind fail-silent: die Anmeldung darf nie daran scheitern,
 * dass ein Ziel-Space hakt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SignupSpaceRedirectService
{
    /**
     * Merkt den gewuenschten Ziel-Space am User vor.
     *
     * @param mixed $raw Rohwert aus dem Request (String oder Int).
     */
    public static function store(int $userId, $raw, int $webappId): void
    {
        if ($userId <= 0 || $webappId <= 0) return;

        $spaceId = self::parseId($raw);
        if ($spaceId === null) return;

        try {
            $db = Database::getInstance();

            $ok = $db->queryOne(
                "SELECT id FROM community_spaces
                  WHERE id = ? AND webapp_id = ?
                    AND status = 'active' AND is_archived = 0
                  LIMIT 1",
                [$spaceId, $webappId]
            );
            if (!$ok) return;

            $db->execute(
                "UPDATE users SET signup_open_space = ? WHERE id = ?",
                [$spaceId, $userId]
            );
        } catch (\Throwable $e) {
            error_log('[SignupSpace] store failed u#' . $userId . ': ' . $e->getMessage());
        }
    }

    /**
     * Liefert den Zielpfad EINMALIG und leert das Feld.
     * Kein Eintrag / ungueltig -> null (Aufrufer faellt auf sein
     * bisheriges Ziel zurueck).
     */
    public static function consume(int $userId): ?string
    {
        if ($userId <= 0) return null;

        try {
            $db = Database::getInstance();

            $row = $db->queryOne(
                "SELECT signup_open_space FROM users WHERE id = ? LIMIT 1",
                [$userId]
            );
            $spaceId = self::parseId($row->signup_open_space ?? null);
            if ($spaceId === null) return null;

            // Immer leeren — auch wenn der Space inzwischen weg ist, sonst
            // haengt der Wert dauerhaft am Konto.
            $db->execute(
                "UPDATE users SET signup_open_space = NULL WHERE id = ?",
                [$userId]
            );

            $ok = $db->queryOne(
                "SELECT id FROM community_spaces
                  WHERE id = ? AND status = 'active' AND is_archived = 0
                  LIMIT 1",
                [$spaceId]
            );
            if (!$ok) return null;

            return '/dashboard?openSpace=' . $spaceId;
        } catch (\Throwable $e) {
            error_log('[SignupSpace] consume failed u#' . $userId . ': ' . $e->getMessage());
            return null;
        }
    }

    /** Nur positive Ganzzahlen, alles andere -> null. */
    private static function parseId($raw): ?int
    {
        if ($raw === null || $raw === '' || is_array($raw)) return null;
        $s = trim((string)$raw);
        if (!preg_match('/^\d{1,18}$/', $s)) return null;
        $id = (int)$s;
        return $id > 0 ? $id : null;
    }
}
