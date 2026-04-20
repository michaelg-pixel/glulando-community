<?php
/**
 * glulando.de - SuperAdmin Mailjet Controller v1.0
 *
 * Plattform-weite Mailjet-Keys (System-Mails fuer alle Tenants).
 * Keys werden in webapp_api_configs.mailjet_api_key/secret (webapp_id=1)
 * verschluesselt gespeichert. Der MailjetConfigHelper liest sie zur Laufzeit.
 *
 * Routes:
 *   GET   /api/v1/superadmin/mailjet         - Status + maskierter Key
 *   PATCH /api/v1/superadmin/mailjet         - Key + Secret setzen
 *   POST  /api/v1/superadmin/mailjet/test    - Test-Mail an eingeloggten SA
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\EncryptionService;
use Glulando\Services\MailjetConfigHelper;
use Glulando\Services\MailService;

class SuperAdminMailjetController
{
    private const PLATFORM_WEBAPP_ID = 1;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET - Status & maskierter Key */
    public function get(array $params = []): void
    {
        $enc = EncryptionService::getInstance();
        $row = $this->db->queryOne(
            "SELECT mailjet_api_key, mailjet_api_secret, updated_at
             FROM webapp_api_configs WHERE webapp_id = ?",
            [self::PLATFORM_WEBAPP_ID]
        );

        $keyDec    = $row ? $enc->decryptSafe($row->mailjet_api_key ?? '')    : '';
        $secretDec = $row ? $enc->decryptSafe($row->mailjet_api_secret ?? '') : '';

        Response::success([
            'mailjet' => [
                'configured'    => !empty($keyDec) && !empty($secretDec),
                'api_key_mask'  => $keyDec    ? EncryptionService::mask($keyDec)    : null,
                'secret_mask'   => $secretDec ? EncryptionService::mask($secretDec) : null,
                'sender_email'  => getenv('MAIL_FROM_EMAIL') ?: 'kontakt@glulando.de',
                'sender_name'   => getenv('MAIL_FROM_NAME')  ?: 'glulando',
                'updated_at'    => $row->updated_at ?? null,
                'contact_list_id' => 10583489, // Affiliate Partner Liste
            ],
        ]);
    }

    /** PATCH - Key + Secret setzen */
    public function update(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $enc  = EncryptionService::getInstance();

        $apiKey = trim($data['api_key']    ?? '');
        $secret = trim($data['secret_key'] ?? '');

        // Masken ignorieren (Bullet-Char, *)
        if (str_contains($apiKey, "\xe2\x80\xa2") || str_contains($apiKey, '*')) $apiKey = '';
        if (str_contains($secret, "\xe2\x80\xa2") || str_contains($secret, '*')) $secret = '';

        if ($apiKey === '' && $secret === '') {
            Response::error('Key und/oder Secret erforderlich.', 422);
            return;
        }

        $this->db->execute(
            "INSERT INTO webapp_api_configs (webapp_id) VALUES (?) ON DUPLICATE KEY UPDATE webapp_id = webapp_id",
            [self::PLATFORM_WEBAPP_ID]
        );

        $updates = []; $p = [];
        if ($apiKey !== '') { $updates[] = "mailjet_api_key = ?";    $p[] = $enc->encrypt($apiKey); }
        if ($secret !== '') { $updates[] = "mailjet_api_secret = ?"; $p[] = $enc->encrypt($secret); }
        $updates[] = "email_provider = 'mailjet'";

        $p[] = self::PLATFORM_WEBAPP_ID;
        $this->db->execute(
            "UPDATE webapp_api_configs SET " . implode(', ', $updates) . " WHERE webapp_id = ?",
            $p
        );

        MailjetConfigHelper::clearCache();

        $this->logAudit('mailjet_keys_updated', ['fields' => array_filter([
            'api_key'    => $apiKey !== '' ? 'set' : null,
            'secret_key' => $secret !== '' ? 'set' : null,
        ])]);

        Response::success(['message' => 'Mailjet-Keys verschluesselt gespeichert.']);
    }

    /** POST - Test-Mail an eingeloggten SuperAdmin */
    public function test(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        $uid = (int)($authUser->sub ?? 0);
        if (!$uid) { Response::error('Nicht authentifiziert.', 401); return; }

        $user = $this->db->queryOne("SELECT email, first_name, name FROM users WHERE id = ?", [$uid]);
        if (!$user || empty($user->email)) {
            Response::error('Keine E-Mail-Adresse gefunden.', 422); return;
        }

        MailjetConfigHelper::clearCache();
        try {
            $mail = new MailService();
            if (!$mail->isConfigured()) {
                Response::error('Mailjet nicht konfiguriert.', 422);
                return;
            }
            $ok = $mail->send(
                $user->email,
                $user->first_name ?: ($user->name ?: 'SuperAdmin'),
                'Test-Mail von glulando (SuperAdmin)',
                '<h3>Mailjet funktioniert!</h3><p>Test-Mail von glulando.de - ' . date('d.m.Y H:i') . '</p>'
            );
            if ($ok) Response::success(['success' => true, 'message' => "Test-Mail an {$user->email} gesendet."]);
            else     Response::error('E-Mail-Versand fehlgeschlagen. Logs pruefen.', 500);
        } catch (\Throwable $e) {
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
    }

    private function logAudit(string $action, array $data = []): void
    {
        try {
            $adminId = $GLOBALS['auth_user']->sub ?? 0;
            $this->db->insert(
                "INSERT INTO audit_log (admin_user_id, action, entity_type, new_value, ip_address, created_at)
                 VALUES (?, ?, 'platform_mailjet', ?, ?, NOW())",
                [$adminId, $action, json_encode($data), $_SERVER['REMOTE_ADDR'] ?? '']
            );
        } catch (\Throwable $e) { /* silent */ }
    }
}
