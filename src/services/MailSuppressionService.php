<?php
/**
 * glulando.de — MailSuppressionService v1.0 (06.08.2026)
 *
 * Sperrliste fuer E-Mail-Adressen. Schuetzt die Domain-Reputation.
 *
 * WARUM DAS DIE WICHTIGSTE SCHICHT IST: Wer nach einem Hard Bounce weiter an
 * dieselbe tote Adresse sendet oder nach einer Spam-Beschwerde weiter
 * zustellt, verliert bei Gmail/GMX/Web.de binnen weniger Aussendungen die
 * Zustellbarkeit. Das trifft dann NICHT nur Werbung, sondern auch
 * Passwort-Reset, Kurszugaenge und DS24-Bestaetigungen — also genau die
 * Mails, deren Ausbleiben Kunden kostet.
 *
 * ZWEI SPERR-EBENEN:
 *
 *   scope = 'all'        Die Adresse existiert nicht oder nimmt nichts an
 *                        (hard_bounce, blocked, invalid). Weitere Versuche
 *                        sind sinnlos UND schaedlich -> auch transaktionale
 *                        Mails werden geblockt.
 *
 *   scope = 'marketing'  Der Mensch will keine Werbung mehr (spam, unsub).
 *                        Die Adresse funktioniert weiterhin, also duerfen
 *                        transaktionale Mails (Passwort-Reset, Kurszugang)
 *                        zugestellt werden — sonst sperrt eine
 *                        Spam-Beschwerde jemanden aus seinem eigenen Konto aus.
 *
 * Die Trennung ist bewusst: pauschales Blocken waere technisch einfacher,
 * wuerde aber Kunden von gekauften Inhalten aussperren.
 *
 * Fail-open beim Lesen: Ist die Pruefung nicht moeglich (DB-Problem), wird
 * gesendet. Eine nicht zugestellte Zugangsmail ist der teurere Fehler als
 * eine zu viel gesendete.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MailSuppressionService
{
    /** Gruende, die JEDEN Versand blocken (Adresse ist tot). */
    private const HARD_REASONS = ['hard_bounce', 'blocked', 'invalid'];

    private static array $cache = [];

    /**
     * @param string $scope 'all' fuer transaktional, 'marketing' fuer Werbung
     */
    public static function isSuppressed(string $email, string $scope = 'marketing'): bool
    {
        $email = strtolower(trim($email));
        if ($email === '') return false;

        $key = $email . '|' . $scope;
        if (array_key_exists($key, self::$cache)) return self::$cache[$key];

        try {
            $row = Database::getInstance()->queryOne(
                "SELECT scope FROM mail_suppression WHERE email = ? LIMIT 1",
                [$email]
            );
        } catch (\Throwable $e) {
            error_log('[MailSuppression] Lesen fehlgeschlagen: ' . $e->getMessage());
            return false; // fail-open, siehe Kopf
        }

        if (!$row) return self::$cache[$key] = false;

        // 'all' blockt beides. 'marketing' blockt nur Werbung.
        $entryScope = (string)($row->scope ?? 'all');
        $blocked = ($entryScope === 'all') || ($scope === 'marketing');

        return self::$cache[$key] = $blocked;
    }

    /**
     * Adresse sperren. Idempotent — ein erneuter Bounce erhoeht nur den
     * Zaehler und verschaerft ggf. den Scope (marketing -> all), niemals
     * umgekehrt.
     */
    public static function suppress(
        string $email,
        string $reason,
        ?string $detail = null,
        ?int $webappId = null,
        string $source = 'mailjet'
    ): bool {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return false;

        $reason = in_array($reason, ['hard_bounce','blocked','spam','unsub','invalid'], true)
            ? $reason : 'blocked';
        $scope = in_array($reason, self::HARD_REASONS, true) ? 'all' : 'marketing';

        try {
            Database::getInstance()->execute(
                "INSERT INTO mail_suppression (email, reason, scope, source, detail, webapp_id, hits, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, 1, NOW())
                 ON DUPLICATE KEY UPDATE
                   hits = hits + 1,
                   reason = VALUES(reason),
                   -- Verschaerfung ja, Abschwaechung nein: wer einmal 'all'
                   -- ist, bleibt es. Sonst wuerde eine spaetere Abmeldung
                   -- eine tote Adresse wieder freigeben.
                   scope = IF(scope = 'all', 'all', VALUES(scope)),
                   detail = VALUES(detail),
                   updated_at = NOW()",
                [$email, $reason, $scope, mb_substr($source, 0, 30),
                 $detail !== null ? mb_substr($detail, 0, 255) : null, $webappId]
            );
            self::$cache = []; // Cache verwerfen, Eintrag hat sich geaendert
            return true;
        } catch (\Throwable $e) {
            error_log('[MailSuppression] suppress: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Sperre aufheben — nur manuell (SuperAdmin). Etwa wenn jemand seine
     * Adresse repariert hat oder ein Anbieter faelschlich geblockt hat.
     */
    public static function release(string $email): bool
    {
        $email = strtolower(trim($email));
        if ($email === '') return false;
        try {
            Database::getInstance()->execute("DELETE FROM mail_suppression WHERE email = ?", [$email]);
            self::$cache = [];
            return true;
        } catch (\Throwable $e) {
            error_log('[MailSuppression] release: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Kennzahlen fuer die Zustellbarkeit. Bounce-Quote ueber 2% oder
     * Beschwerde-Quote ueber 0,1% sind die Schwellen, ab denen Gmail und
     * GMX anfangen zu drosseln.
     *
     * @return array{hard_bounce:int,blocked:int,spam:int,unsub:int,invalid:int,total:int}
     */
    public static function stats(int $days = 30): array
    {
        $out = ['hard_bounce'=>0,'blocked'=>0,'spam'=>0,'unsub'=>0,'invalid'=>0,'total'=>0];
        try {
            $days = max(1, min(365, $days));
            $rows = Database::getInstance()->query(
                "SELECT reason, COUNT(*) AS c FROM mail_suppression
                 WHERE created_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)
                 GROUP BY reason"
            );
            foreach (($rows ?: []) as $r) {
                $k = (string)$r->reason;
                if (isset($out[$k])) $out[$k] = (int)$r->c;
                $out['total'] += (int)$r->c;
            }
        } catch (\Throwable $e) {
            error_log('[MailSuppression] stats: ' . $e->getMessage());
        }
        return $out;
    }
}
