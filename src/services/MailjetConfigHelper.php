<?php
/**
 * glulando.de - Mailjet Config Helper v1.0
 *
 * Liest Mailjet API-Credentials aus webapp_api_configs (verschluesselt).
 * Fallback-Kette: webapp_id -> webapp_id=1 (Platform-Default) -> getenv().
 *
 * Warum: MailService/MailjetContactService lasen bisher nur aus getenv(),
 * aber die Keys werden im Admin-Bereich unter "Integrationen" in
 * webapp_api_configs.mailjet_api_key / mailjet_api_secret gepflegt.
 *
 * Statisch-cached pro Request.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MailjetConfigHelper
{
    private static array $cache = [];

    /**
     * @return array{key:string, secret:string, source:string}
     */
    public static function resolve(?int $webappId = null): array
    {
        $webappId = $webappId ?? ($GLOBALS['webapp_id'] ?? 1) ?: 1;
        if (isset(self::$cache[$webappId])) return self::$cache[$webappId];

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

        self::$cache[$webappId] = $result;
        return $result;
    }

    public static function clearCache(): void { self::$cache = []; }
}
