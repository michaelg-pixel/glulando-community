<?php
/**
 * glulando.de - Mailjet Config Helper v1.1
 *
 * Liest Mailjet API-Credentials aus webapp_api_configs (verschluesselt).
 * Fallback-Kette: webapp_id -> webapp_id=1 (Platform-Default) -> getenv().
 *
 * Warum: MailService/MailjetContactService lasen bisher nur aus getenv(),
 * aber die Keys werden im Admin-Bereich unter "Integrationen" in
 * webapp_api_configs.mailjet_api_key / mailjet_api_secret gepflegt.
 *
 * v1.1 19.08.2026: + GETRENNTER ACCOUNT FUER WERBUNG ($marketing).
 *   Die Absender-Trennung aus MailService v3.3 (kontakt@glulando.de vs.
 *   kontakt@michael-gluska.de) trennt nur die Domain-Reputation. Kontingent,
 *   Durchsatz und Account-Ebene bleiben geteilt — am 18.08. hat Mailjet ab
 *   18:24 gar nichts mehr verarbeitet, und zwar fuer JEDEN Empfaenger. Eine
 *   grosse Kampagne blockiert damit die Anmelde- und Zugangsmails, auf die
 *   Mitglieder in dem Moment warten.
 *
 *   Sind MAILJET_API_KEY_MARKETING / MAILJET_API_SECRET_MARKETING gesetzt
 *   (Sub-Account), laufen Kampagnen darueber; alles Transaktionale bleibt
 *   beim Haupt-Account. Getrennte Kontingente, getrennte Statistik.
 *
 *   Ohne diese Variablen aendert sich NICHTS — dann greift wie bisher die
 *   normale Kette. Der Aufrufer muss also nicht wissen, ob getrennt wird.
 *
 *   ACHTUNG beim Einrichten: Sub-Accounts haben EIGENE Absenderlisten. Die
 *   Freigabe von kontakt@michael-gluska.de im Haupt-Account gilt dort nicht
 *   automatisch — ohne Verifikation lehnt Mailjet jede Kampagnen-Mail ab.
 *   DKIM/SPF gelten dagegen domainweit und sind bereits gesetzt.
 *
 *   GRENZE: Sub-Accounts trennen Kontingent und Statistik, teilen sich aber
 *   denselben IP-Pool. Gegen Reputationsschaden durch grosse kalte Listen
 *   hilft langfristig nur ein eigener Anbieter fuer transaktionale Mails.
 *
 * Statisch-cached pro Request (Cache-Key beruecksichtigt $marketing).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MailjetConfigHelper
{
    private static array $cache = [];

    /**
     * @param int|null $webappId  null = aus $GLOBALS, sonst 1
     * @param bool $marketing     true = Kampagnen/Newsletter -> Sub-Account,
     *                            falls konfiguriert. Default false.
     * @return array{key:string, secret:string, source:string}
     */
    public static function resolve(?int $webappId = null, bool $marketing = false): array
    {
        $webappId = $webappId ?? ($GLOBALS['webapp_id'] ?? 1) ?: 1;

        $cacheKey = $webappId . ':' . ($marketing ? 'm' : 't');
        if (isset(self::$cache[$cacheKey])) return self::$cache[$cacheKey];

        // v1.1: Werbung ueber den getrennten Account, sofern hinterlegt.
        // Bewusst VOR der DB-Kette: ist der Sub-Account konfiguriert, soll er
        // auch genutzt werden — sonst waere die Trennung wirkungslos.
        if ($marketing) {
            $mKey    = trim((string)(getenv('MAILJET_API_KEY_MARKETING') ?: ''));
            $mSecret = trim((string)(getenv('MAILJET_API_SECRET_MARKETING') ?: ''));
            if ($mKey !== '' && $mSecret !== '') {
                $result = ['key' => $mKey, 'secret' => $mSecret, 'source' => 'env:marketing'];
                self::$cache[$cacheKey] = $result;
                return $result;
            }
        }

        $result = ['key' => '', 'secret' => '', 'source' => 'none'];

        try {
            $db = Database::getInstance();

            // 1) Tenant-eigene Credentials
            $row = $db->queryOne(
                "SELECT mailjet_api_key, mailjet_api_secret
                 FROM webapp_api_configs WHERE webapp_id = ? LIMIT 1",
                [$webappId]
            );

            // 2) Fallback auf Platform-Default (webapp_id=1)
            if ((!$row || empty($row->mailjet_api_key)) && $webappId !== 1) {
                $row = $db->queryOne(
                    "SELECT mailjet_api_key, mailjet_api_secret
                     FROM webapp_api_configs WHERE webapp_id = 1 LIMIT 1"
                );
                if ($row && !empty($row->mailjet_api_key)) $result['source'] = 'db:platform';
            } elseif ($row && !empty($row->mailjet_api_key)) {
                $result['source'] = 'db:tenant';
            }

            if ($row && !empty($row->mailjet_api_key)) {
                $enc = EncryptionService::getInstance();
                $k = $enc->decryptSafe((string)$row->mailjet_api_key) ?: '';
                $s = $enc->decryptSafe((string)$row->mailjet_api_secret) ?: '';
                if ($k !== '' && $s !== '') {
                    $result['key']    = $k;
                    $result['secret'] = $s;
                }
            }
        } catch (\Throwable $e) {
            error_log('[MailjetConfigHelper] DB-Fehler: ' . $e->getMessage());
        }

        // 3) .env-Fallback
        if ($result['key'] === '') {
            $envKey    = getenv('MAILJET_API_KEY')    ?: '';
            $envSecret = getenv('MAILJET_API_SECRET') ?: '';
            if ($envKey !== '' && $envSecret !== '') {
                $result['key']    = $envKey;
                $result['secret'] = $envSecret;
                $result['source'] = 'env';
            }
        }

        self::$cache[$cacheKey] = $result;
        return $result;
    }

    /** v1.1: Ist ein getrennter Werbe-Account hinterlegt? */
    public static function hasMarketingAccount(): bool
    {
        return trim((string)(getenv('MAILJET_API_KEY_MARKETING') ?: '')) !== ''
            && trim((string)(getenv('MAILJET_API_SECRET_MARKETING') ?: '')) !== '';
    }

    public static function clearCache(): void { self::$cache = []; }
}
