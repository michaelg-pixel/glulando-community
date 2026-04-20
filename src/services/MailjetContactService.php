<?php
/**
 * glulando.de - Mailjet Contact Service v1.1
 *
 * v1.1: Keys werden jetzt via MailjetConfigHelper aus webapp_api_configs
 *       gelesen (mit .env Fallback). Loest "Emails landen nicht in Mailjet".
 *
 * Fuegt Kontakte in eine Mailjet-Kontaktliste ein (z.B. "Glulando" Liste 10583213).
 * Nutzt die Mailjet REST API v3 (nicht v3.1 wie Send-API).
 *
 * Konfiguration:
 *   Primaer: Admin-Bereich -> webapp_api_configs.mailjet_api_key/secret
 *   Fallback: .env (MAILJET_API_KEY, MAILJET_API_SECRET)
 *   Liste: MAILJET_CONTACT_LIST_ID env (Fallback: 10583213)
 *
 * Design-Prinzip: Fail silent. Fehler werden geloggt, aber nie geworfen.
 * Registrierung/Login darf niemals am Mailjet-Sync haengen.
 */

namespace Glulando\Services;

class MailjetContactService
{
    private string $apiKey;
    private string $apiSecret;
    private string $baseUrl = 'https://api.mailjet.com/v3/REST';
    private int $defaultListId;

    private const FALLBACK_LIST_ID = 10583213; // Liste "Glulando"

    public function __construct()
    {
        $cfg = MailjetConfigHelper::resolve();
        $this->apiKey    = $cfg['key'];
        $this->apiSecret = $cfg['secret'];
        $envList = (int)(getenv('MAILJET_CONTACT_LIST_ID') ?: 0);
        $this->defaultListId = $envList > 0 ? $envList : self::FALLBACK_LIST_ID;
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '' && $this->apiSecret !== '';
    }

    /**
     * Fuegt einen Kontakt zur Mailjet-Liste hinzu (oder aktualisiert ihn).
     *
     * @param string      $email      Pflicht - Email des Members
     * @param string      $firstName  Optional - Vorname (wird als Property gespeichert)
     * @param string      $lastName   Optional - Nachname
     * @param int|null    $listId     Optional - ueberschreibt Default-Liste
     * @param string      $action     addnoforce|addforce|remove|unsub (default: addnoforce)
     * @return bool                   true bei Erfolg, false bei Fehler (loggt intern)
     */
    public function addToList(
        string $email,
        string $firstName = '',
        string $lastName = '',
        ?int $listId = null,
        string $action = 'addnoforce'
    ): bool {
        if (!$this->isConfigured()) {
            error_log('[MailjetContact] API keys nicht konfiguriert - Skip');
            return false;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            error_log('[MailjetContact] Ungueltige Email: ' . $email);
            return false;
        }

        $listId = $listId ?: $this->defaultListId;
        $name = trim($firstName . ' ' . $lastName);

        $payload = [
            'Email'  => $email,
            'Action' => $action, // addnoforce respektiert manuelle Unsubscribes
        ];
        if ($name !== '') $payload['Name'] = $name;

        $props = [];
        if ($firstName !== '') $props['firstname'] = $firstName;
        if ($lastName  !== '') $props['lastname']  = $lastName;
        if (!empty($props))    $payload['Properties'] = $props;

        return $this->post("/contactslist/{$listId}/managecontact", $payload);
    }

    /**
     * Entfernt einen Kontakt aus der Liste (z.B. bei Account-Loeschung).
     */
    public function removeFromList(string $email, ?int $listId = null): bool
    {
        return $this->addToList($email, '', '', $listId, 'remove');
    }

    private function post(string $path, array $data): bool
    {
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_USERPWD        => "{$this->apiKey}:{$this->apiSecret}",
        ]);
        $body     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err      = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            error_log("[MailjetContact] cURL: {$err}");
            return false;
        }
        if ($httpCode >= 400) {
            $decoded = json_decode($body, true);
            $msg = $decoded['ErrorMessage']
                ?? $decoded['Messages'][0]['Errors'][0]['ErrorMessage']
                ?? "HTTP {$httpCode}";
            error_log("[MailjetContact] API ({$httpCode}): {$msg}");
            return false;
        }
        return true;
    }
}
