<?php
/**
 * glulando — ESP Adapter Factory
 * 16.07.2026 — aus EspAdapter.php ausgelagert (PSR-4: Dateiname = Klassenname).
 * 31.08.2026 — + KlickTipp (Benutzername + Passwort, Management-API).
 *
 * Baut den passenden Adapter aus einer esp_connections-Zeile.
 * Keys werden hier entschluesselt, nirgendwo sonst.
 */

namespace Glulando\Services;

class EspAdapterFactory
{
    public const PROVIDERS = [
        'klicktipp'   => 'KlickTipp',
        'brevo'       => 'Brevo',
        'quentn'      => 'Quentn',
        'getresponse' => 'GetResponse',
        'mailjet'     => 'Mailjet',
        'webhook'     => 'Anderes Tool (Webhook)',
    ];

    public static function make(object $conn): ?EspAdapterInterface
    {
        $key    = self::dec($conn->api_key_enc ?? null);
        $secret = self::dec($conn->api_secret_enc ?? null);

        switch ((string)($conn->provider ?? '')) {
            case 'klicktipp':
                return ($key !== '' && $secret !== '') ? new KlickTippAdapter($key, $secret) : null;
            case 'brevo':
                return $key !== '' ? new BrevoAdapter($key) : null;
            case 'quentn':
                return ($key !== '' && $secret !== '') ? new QuentnAdapter($key, $secret) : null;
            case 'getresponse':
                return $key !== '' ? new GetResponseAdapter($key) : null;
            case 'mailjet':
                return ($key !== '' && $secret !== '') ? new MailjetAdapter($key, $secret) : null;
            case 'webhook':
                $url = (string)($conn->fallback_url ?? '');
                return $url !== '' ? new GenericWebhookAdapter($url) : null;
        }
        return null;
    }

    private static function dec(?string $enc): string
    {
        if ($enc === null || $enc === '') return '';
        try {
            return (string)EncryptionService::getInstance()->decryptSafe($enc);
        } catch (\Throwable $e) {
            error_log('EspAdapterFactory decrypt: ' . $e->getMessage());
            return '';
        }
    }
}
