<?php
/**
 * glulando.de — KundenAdmin Controller
 * Block 14 (Phase 7B): Kunden-Admin Dashboard pro WebApp.
 *
 * UPDATE 01.03.2026 #15: AES-256-GCM Verschlüsselung für ALLE API-Keys
 * UPDATE 02.03.2026 #16: Autoresponder-Settings + KI-Notification E-Mail
 * UPDATE 03.03.2026 #17: addMember vergibt Start-Credits + subdomain in Response
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\EncryptionService;
use Glulando\Services\AutoresponderService;
use Glulando\Services\MailService;

class CustomerAdminController
{
    private Database $db;

    private const ENCRYPTED_FIELDS = [
        'gemini_api_key', 'claude_api_key', 'openai_api_key', 'mistral_api_key',
        'groq_api_key', 'fal_api_key', 'stability_api_key', 'ideogram_api_key',
        'elevenlabs_api_key', 'azure_speech_key',
        'bunny_api_key',
        'digistore_api_key', 'digistore_ipn_password',
        'email_api_key', 'mailjet_api_key', 'mailjet_api_secret',
        'google_tts_key',
        'stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret',
        'google_slides_credentials', 'youtube_api_key',
    ];

    private const PLAIN_FIELDS = [
        'elevenlabs_voice_id', 'bunny_library_id', 'bunny_cdn_url',
        'digistore_vendor_id', 'email_provider', 'email_api_url',
        'email_list_id', 'google_analytics_id',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN DASHBOARD
    // ═══════════════════════════════════════════════════════════

    public function dashboard(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $tenantId = $GLOBALS['tenant_id'];

        $members = $this->db->query(
            "SELECT COUNT(*) as total,
                SUM(CASE WHEN created_at >= CURDATE() THEN 1 ELSE 0 END) as new_today,
                SUM(CASE WHEN last_login_at >= CURDATE() THEN 1 ELSE 0 END) as active_today,
                SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active_7d,
                SUM(CASE WHEN access_level = 'premium' THEN 1 ELSE 0 END) as premium
             FROM users WHERE tenant_id = ? AND role IN ('member','free')",
            [$tenantId]
        );
        $courses   = $this->db->query("SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ?", [$webappId]);
        $webinars  = $this->db->query("SELECT COUNT(*) as cnt FROM webinars WHERE webapp_id = ?", [$webappId]);
        $vsls      = $this->db->query("SELECT COUNT(*) as cnt FROM vsls WHERE webapp_id = ?", [$webappId]);
        $posts24h  = $this->db->query("SELECT COUNT(*) as cnt FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$webappId]);
        $comments24h = $this->db->query("SELECT COUNT(*) as cnt FROM comments WHERE post_id IN (SELECT id FROM posts WHERE webapp_id = ?) AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$webappId]);
        $credits   = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
        $creditUsage30d = $this->db->query("SELECT COALESCE(SUM(ABS(amount)), 0) as used FROM credit_transactions WHERE webapp_id = ? AND type = 'usage' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$webappId]);
        $chatMessages24h = $this->db->query("SELECT COUNT(*) as cnt FROM chat_messages WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$webappId]);

        Response::success([
            'members'    => $members[0] ?? null,
            'content'    => ['courses' => (int)($courses[0]->cnt??0), 'webinars' => (int)($webinars[0]->cnt??0), 'vsls' => (int)($vsls[0]->cnt??0)],
            'engagement' => ['posts_24h' => (int)($posts24h[0]->cnt??0), 'comments_24h' => (int)($comments24h[0]->cnt??0), 'chats_24h' => (int)($chatMessages24h[0]->cnt??0)],
            'credits'    => ['balance' => (int)($credits[0]->balance??0), 'usage_30d' => (int)($creditUsage30d[0]->used??0)],
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // MITGLIEDER-VERWALTUNG
    // ═══════════════════════════════════════════════════════════

    public function members(): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $limit  = 50;
        $offset = ($page - 1) * $limit;
        $search = $_GET['search'] ?? null;
        $level  = $_GET['level'] ?? null;

        $where  = ["u.tenant_id = ?", "u.role IN ('member','free')"];
        $params = [$tenantId];

        if ($search) {
            $where[] = "(u.email LIKE ? OR u.name LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
            $params = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%", "%{$search}%"]);
        }
        if ($level && in_array($level, ['free', 'member', 'premium'])) {
            $where[] = "u.access_level = ?";
            $params[] = $level;
        }

        $whereClause = "WHERE " . implode(' AND ', $where);
        $members = $this->db->query("SELECT u.id, u.email, u.name, u.first_name, u.last_name, u.access_level, u.status, u.last_login_at, u.created_at, u.avatar_url FROM users u {$whereClause} ORDER BY u.created_at DESC LIMIT {$limit} OFFSET {$offset}", $params);
        $total   = $this->db->query("SELECT COUNT(*) as cnt FROM users u {$whereClause}", $params);

        Response::success(['members' => $members, 'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int)($total[0]->cnt??0)]]);
    }

    /**
     * GET /api/v1/admin/members/add-info
     * Liefert Subdomain + Standard-Credits fuer das Add-Member-Modal
     */
    public function addMemberInfo(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $webapp = $this->db->queryOne("SELECT subdomain, free_credits_on_signup FROM webapps WHERE id = ?", [$webappId]);
        Response::success([
            'subdomain' => $webapp->subdomain ?? '',
            'default_credits' => (int) ($webapp->free_credits_on_signup ?? 10),
        ]);
    }

    public function addMember(): void
    {
        $tenantId  = $GLOBALS['tenant_id'];
        $webappId  = $GLOBALS['webapp_id'];
        $data      = json_decode(file_get_contents('php://input'), true);
        $email     = trim($data['email'] ?? '');
        $firstName = trim($data['first_name'] ?? '');
        $lastName  = trim($data['last_name'] ?? '');
        $level     = $data['access_level'] ?? 'free';
        $name      = trim($firstName . ' ' . $lastName);

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) { Response::error('Gueltige Email-Adresse erforderlich.', 422); return; }
        $existing = $this->db->query("SELECT id FROM users WHERE email = ? AND tenant_id = ?", [$email, $tenantId]);
        if (!empty($existing)) { Response::error('Diese Email ist bereits registriert.', 409); return; }

        $tempPassword = bin2hex(random_bytes(8));
        $this->db->query("INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, email_verified_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'free', ?, 'active', NOW(), NOW())", [$tenantId, $email, password_hash($tempPassword, PASSWORD_BCRYPT), $name, $firstName, $lastName, $level]);
        $userId = $this->db->lastInsertId();

        // Start-Credits vergeben
        $webapp = $this->db->queryOne("SELECT free_credits_on_signup, subdomain FROM webapps WHERE id = ?", [$webappId]);
        $defaultCredits = (int) ($webapp->free_credits_on_signup ?? 10);
        $initialCredits = isset($data['initial_credits']) ? max(0, (int) $data['initial_credits']) : $defaultCredits;
        if ($initialCredits > 0) {
            $this->db->query("INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used) VALUES (?, ?, ?, 0, 0) ON DUPLICATE KEY UPDATE balance = balance + ?", [$userId, $webappId, $initialCredits, $initialCredits]);
            $this->db->query("INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, created_at) VALUES (?, ?, ?, 'bonus', 'Start-Credits bei Registrierung', NOW())", [$userId, $webappId, $initialCredits]);
        }

        // Zugangsdaten per E-Mail senden
        $loginUrl = 'https://' . ($webapp->subdomain ? $webapp->subdomain . '.glulando.de' : ($_SERVER['HTTP_HOST'] ?? 'glulando.de')) . '/login';
        try {
            $mailService = new MailService();
            $mailService->sendByType('member_credentials', $email, $firstName ?: $name, [
                'temp_password' => $tempPassword,
                'login_url'     => $loginUrl,
            ], $webappId);
        } catch (\Exception $e) { error_log("Member credentials email failed: " . $e->getMessage()); }

        // Autoresponder-Sync
        try {
            (new AutoresponderService())->subscribe($webappId, $email, $firstName ?: $name);
        } catch (\Exception $e) { error_log("Autoresponder sync failed: " . $e->getMessage()); }

        Response::success(['member_id' => $userId, 'temp_password' => $tempPassword, 'credits_granted' => $initialCredits, 'message' => 'Mitglied hinzugefuegt.'], 201);
    }

    public function updateMember(int $id): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $member = $this->db->query("SELECT * FROM users WHERE id = ? AND tenant_id = ? AND role IN ('member','free')", [$id, $tenantId]);
        if (empty($member)) { Response::error('Mitglied nicht gefunden.', 404); return; }

        $updates = []; $params = [];
        if (isset($data['access_level']) && in_array($data['access_level'], ['free', 'member', 'premium'])) { $updates[] = "access_level = ?"; $params[] = $data['access_level']; }
        if (isset($data['status']) && in_array($data['status'], ['active', 'banned', 'suspended'])) { $updates[] = "status = ?"; $params[] = $data['status']; }
        if (isset($data['first_name'])) { $updates[] = "first_name = ?"; $params[] = $data['first_name']; }
        if (isset($data['last_name']))  { $updates[] = "last_name = ?";  $params[] = $data['last_name']; }
        if (isset($data['first_name']) || isset($data['last_name'])) { $fn = $data['first_name'] ?? $member[0]->first_name ?? ''; $ln = $data['last_name'] ?? $member[0]->last_name ?? ''; $updates[] = "name = ?"; $params[] = trim($fn . ' ' . $ln); }

        if (empty($updates)) { Response::error('Keine Aenderungen angegeben.', 422); return; }
        $params[] = $id;
        $this->db->query("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?", $params);
        Response::success(['message' => 'Mitglied aktualisiert.']);
    }

    public function deleteMember(int $id): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $webappId = $GLOBALS['webapp_id'];
        $member = $this->db->query("SELECT id, email FROM users WHERE id = ? AND tenant_id = ? AND role IN ('member','free')", [$id, $tenantId]);
        if (empty($member)) { Response::error('Mitglied nicht gefunden.', 404); return; }

        // Autoresponder: Austragen
        try { (new AutoresponderService())->unsubscribe($webappId, $member[0]->email); } catch (\Exception $e) {}

        $this->db->query("DELETE FROM users WHERE id = ?", [$id]);
        Response::success(['message' => 'Mitglied geloescht.']);
    }

    public function exportMembers(): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $members = $this->db->query("SELECT email, name, first_name, last_name, access_level, status, last_login_at, created_at FROM users WHERE tenant_id = ? AND role IN ('member','free') ORDER BY created_at DESC", [$tenantId]);
        Response::success(['members' => $members, 'format' => 'csv_ready']);
    }

    // ═══════════════════════════════════════════════════════════
    // API-SCHLUESSEL EINSTELLUNGEN
    // ═══════════════════════════════════════════════════════════

    public function getApiKeys(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $enc = EncryptionService::getInstance();
        $config = $this->db->query("SELECT * FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
        if (empty($config)) { Response::success(['api_keys' => []]); return; }

        $c = $config[0]; $masked = [];
        $allFields = array_merge(self::ENCRYPTED_FIELDS, self::PLAIN_FIELDS);
        foreach ($allFields as $field) {
            $rawValue = $c->$field ?? null;
            if (empty($rawValue)) { $masked[$field] = null; $masked[$field . '_configured'] = false; continue; }
            if (in_array($field, self::ENCRYPTED_FIELDS)) {
                $decrypted = $enc->decryptSafe($rawValue);
                $masked[$field] = EncryptionService::mask($decrypted);
                $masked[$field . '_configured'] = !empty($decrypted);
            } else { $masked[$field] = $rawValue; $masked[$field . '_configured'] = true; }
        }
        Response::success(['api_keys' => $masked]);
    }

    public function updateApiKeys(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $enc = EncryptionService::getInstance();
        $allAllowed = array_merge(self::ENCRYPTED_FIELDS, self::PLAIN_FIELDS);
        $updates = []; $params = [];

        foreach ($data as $key => $value) {
            if (!in_array($key, $allAllowed)) continue;
            if (str_contains($value, '•') || str_contains($value, '*')) continue;
            $value = trim($value);
            if (empty($value)) continue;
            if (in_array($key, self::ENCRYPTED_FIELDS)) { $value = $enc->encrypt($value); }
            $updates[] = "`{$key}` = ?"; $params[] = $value;
        }

        if (empty($updates)) { Response::error('Keine gueltigen API-Keys angegeben.', 422); return; }
        $this->db->query("INSERT INTO webapp_api_configs (webapp_id) VALUES (?) ON DUPLICATE KEY UPDATE webapp_id = webapp_id", [$webappId]);
        $params[] = $webappId;
        $this->db->query("UPDATE webapp_api_configs SET " . implode(', ', $updates) . " WHERE webapp_id = ?", $params);
        $this->logAudit('api_keys_updated', 'webapp_api_configs', null, json_encode(array_keys($data)));
        Response::success(['message' => count($updates) . ' API-Key(s) verschluesselt gespeichert.', 'encrypted' => true]);
    }

    public function testApiKey(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $provider = $data['provider'] ?? '';
        $enc = EncryptionService::getInstance();
        $config = $this->db->query("SELECT * FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
        if (empty($config)) { Response::error('Keine API-Konfiguration vorhanden.', 404); return; }
        $c = $config[0];
        $decryptField = function(string $field) use ($c, $enc): ?string { $val = $c->$field ?? null; return $val ? $enc->decryptSafe($val) : null; };
        $testResult = ['provider' => $provider, 'success' => false, 'message' => ''];
        switch ($provider) {
            case 'gemini':      $testResult = $this->testGeminiKey($decryptField('gemini_api_key')); break;
            case 'openai':      $testResult = $this->testOpenAiKey($decryptField('openai_api_key')); break;
            case 'claude':      $testResult = $this->testClaudeKey($decryptField('claude_api_key')); break;
            case 'elevenlabs':  $testResult = $this->testElevenLabsKey($decryptField('elevenlabs_api_key')); break;
            case 'bunny':       $testResult = $this->testBunnyKey($decryptField('bunny_api_key'), $c->bunny_library_id ?? null); break;
            case 'mailjet':     $testResult = $this->testMailjetKey($decryptField('mailjet_api_key'), $decryptField('mailjet_api_secret')); break;
            case 'stripe':      $testResult = $this->testStripeKey($decryptField('stripe_secret_key')); break;
            default: $testResult['message'] = "Provider '{$provider}' nicht unterstuetzt.";
        }
        Response::success($testResult);
    }

    // ═══════════════════════════════════════════════════════════
    // KI-EINSTELLUNGEN
    // ═══════════════════════════════════════════════════════════

    public function getAiSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $settings = $this->db->query("SELECT * FROM webapp_ai_settings WHERE webapp_id = ?", [$webappId]);
        if (empty($settings)) {
            Response::success(['ai_settings' => ['agent_enabled' => true, 'agent_name' => 'KI-Coach', 'agent_persona' => 'Freundlich, motivierend, ergebnisorientiert', 'base_prompt' => '', 'daily_message_limit' => 20, 'provider_coaching' => 'gemini', 'provider_content' => 'gemini', 'provider_image' => 'gemini', 'provider_voice' => 'elevenlabs', 'provider_support' => 'gemini', 'model_coaching' => 'gemini-1.5-flash', 'model_content' => 'gemini-1.5-flash']]);
            return;
        }
        Response::success(['ai_settings' => $settings[0]]);
    }

    public function updateAiSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $allowed = ['agent_enabled', 'agent_name', 'agent_persona', 'base_prompt', 'daily_message_limit', 'provider_coaching', 'provider_content', 'provider_image', 'provider_voice', 'provider_support', 'model_coaching', 'model_content'];
        $columns = ['webapp_id']; $values = [$webappId]; $updateParts = [];
        foreach ($data as $key => $value) { if (in_array($key, $allowed)) { $columns[] = $key; $values[] = $value; $updateParts[] = "`{$key}` = VALUES(`{$key}`)"; } }
        if (empty($updateParts)) { Response::error('Keine gueltigen Einstellungen.', 422); return; }
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $colStr = implode(', ', array_map(fn($c) => "`{$c}`", $columns));
        $this->db->query("INSERT INTO webapp_ai_settings ({$colStr}) VALUES ({$placeholders}) ON DUPLICATE KEY UPDATE " . implode(', ', $updateParts), $values);
        Response::success(['message' => 'KI-Einstellungen aktualisiert.']);
    }

    // ═══════════════════════════════════════════════════════════
    // WEBAPP-EINSTELLUNGEN (Allgemein)
    // ═══════════════════════════════════════════════════════════

    public function getGeneralSettings(): void
    {
        $webappId = $GLOBALS['webapp_id']; $tenantId = $GLOBALS['tenant_id'];
        $tenant = $this->db->query("SELECT * FROM tenants WHERE id = ?", [$tenantId]);
        $features = $this->db->query("SELECT feature, enabled FROM feature_flags WHERE webapp_id = ?", [$webappId]);
        $featureMap = []; foreach ($features as $f) { $featureMap[$f->feature] = (bool) $f->enabled; }
        Response::success(['general' => ['name' => $tenant[0]->name ?? '', 'subdomain' => $tenant[0]->subdomain ?? '', 'primary_color' => $tenant[0]->primary_color ?? '#1E40AF', 'logo_url' => $tenant[0]->logo_url ?? null, 'dark_mode' => (bool)($tenant[0]->dark_mode_default ?? false), 'plan' => $tenant[0]->plan ?? 'starter', 'status' => $tenant[0]->status ?? 'active'], 'features' => $featureMap]);
    }

    public function updateGeneralSettings(): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $updates = []; $params = [];
        foreach (['name', 'primary_color', 'logo_url', 'dark_mode_default'] as $field) {
            if (isset($data[$field])) { $updates[] = "{$field} = ?"; $params[] = $field === 'dark_mode_default' ? (int)$data[$field] : $data[$field]; }
        }
        if (empty($updates)) { Response::error('Keine Aenderungen.', 422); return; }
        $params[] = $tenantId;
        $this->db->query("UPDATE tenants SET " . implode(', ', $updates) . " WHERE id = ?", $params);
        Response::success(['message' => 'Einstellungen aktualisiert.']);
    }

    // ═══════════════════════════════════════════════════════════
    // DIGISTORE24 EINSTELLUNGEN
    // ═══════════════════════════════════════════════════════════

    public function getDigistoreSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $enc = EncryptionService::getInstance();
        $config = $this->db->query("SELECT digistore_vendor_id, digistore_api_key, digistore_ipn_password FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
        $products = $this->db->query("SELECT * FROM digistore_product_mappings WHERE webapp_id = ? ORDER BY created_at DESC", [$webappId]);
        $ipnLog = $this->db->query("SELECT action, entity_type, old_value, new_value, created_at FROM audit_log WHERE action = 'digistore24_ipn' ORDER BY created_at DESC LIMIT 10");
        $c = $config[0] ?? null;
        $vendorId = $c->digistore_vendor_id ?? null;
        $apiKeyDecrypted = $c ? $enc->decryptSafe($c->digistore_api_key ?? '') : null;
        Response::success(['digistore' => ['connected' => !empty($vendorId) && !empty($apiKeyDecrypted), 'vendor_id' => $vendorId, 'api_key_configured' => !empty($apiKeyDecrypted), 'ipn_password_set' => !empty($c->digistore_ipn_password ?? null), 'ipn_url' => "https://" . ($_SERVER['HTTP_HOST'] ?? 'glulando.de') . "/api/webhooks/digistore24", 'products' => $products, 'ipn_log' => $ipnLog]]);
    }

    public function updateDigistoreSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $enc = EncryptionService::getInstance();
        $this->db->query("INSERT INTO webapp_api_configs (webapp_id) VALUES (?) ON DUPLICATE KEY UPDATE webapp_id = webapp_id", [$webappId]);
        $updates = []; $params = [];
        if (!empty($data['api_key']) && !str_contains($data['api_key'], '•')) { $updates[] = "digistore_api_key = ?"; $params[] = $enc->encrypt($data['api_key']); }
        if (!empty($data['vendor_id'])) { $updates[] = "digistore_vendor_id = ?"; $params[] = $data['vendor_id']; }
        if (!empty($data['ipn_password']) && !str_contains($data['ipn_password'], '•')) { $updates[] = "digistore_ipn_password = ?"; $params[] = $enc->encrypt($data['ipn_password']); }
        if (empty($updates)) { Response::error('Keine Zugangsdaten angegeben.', 422); return; }
        $params[] = $webappId;
        $this->db->query("UPDATE webapp_api_configs SET " . implode(', ', $updates) . " WHERE webapp_id = ?", $params);
        Response::success(['message' => 'Digistore24-Einstellungen verschluesselt gespeichert.']);
    }

    public function addDigistoreProduct(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $productId = $data['product_id'] ?? ''; $accessLevel = $data['access_level'] ?? 'member'; $label = $data['label'] ?? '';
        if (empty($productId)) { Response::error('Digistore24 Produkt-ID erforderlich.', 422); return; }
        $this->db->query("INSERT INTO digistore_product_mappings (webapp_id, product_id, access_level, label) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE access_level = ?, label = ?", [$webappId, $productId, $accessLevel, $label, $accessLevel, $label]);
        Response::success(['message' => 'Produkt-Mapping gespeichert.'], 201);
    }

    public function deleteDigistoreProduct(string $productId): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $existing = $this->db->query("SELECT id FROM digistore_product_mappings WHERE webapp_id = ? AND product_id = ?", [$webappId, $productId]);
        if (empty($existing)) { Response::error('Produkt-Mapping nicht gefunden.', 404); return; }
        $this->db->query("DELETE FROM digistore_product_mappings WHERE webapp_id = ? AND product_id = ?", [$webappId, $productId]);
        Response::success(['message' => 'Produkt-Mapping entfernt.']);
    }

    // ═══════════════════════════════════════════════════════════
    // E-MAIL EINSTELLUNGEN — MAILJET (Transaktional)
    // ═══════════════════════════════════════════════════════════

    public function getEmailSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $enc = EncryptionService::getInstance();
        $config = $this->db->query("SELECT email_provider, email_api_key, email_api_url, email_list_id, mailjet_api_key, mailjet_api_secret FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
        $templates = $this->db->query("SELECT * FROM email_templates WHERE webapp_id = ? ORDER BY type ASC", [$webappId]);
        $tenant = $this->db->query("SELECT name FROM tenants WHERE id = ?", [$GLOBALS['tenant_id']]);
        $c = $config[0] ?? null;
        $mjKeyDecrypted = $c ? $enc->decryptSafe($c->mailjet_api_key ?? '') : null;
        Response::success(['email_settings' => ['sender_name' => $tenant[0]->name ?? '', 'sender_email' => '', 'mailjet_configured' => !empty($mjKeyDecrypted), 'provider' => $c->email_provider ?? 'mailjet'], 'templates' => $templates]);
    }

    public function updateEmailSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $enc = EncryptionService::getInstance();
        if (!empty($data['sender_name'])) { $this->db->query("UPDATE tenants SET name = ? WHERE id = ?", [$data['sender_name'], $GLOBALS['tenant_id']]); }
        $this->db->query("INSERT INTO webapp_api_configs (webapp_id) VALUES (?) ON DUPLICATE KEY UPDATE webapp_id = webapp_id", [$webappId]);
        $updates = []; $params = [];
        if (!empty($data['mailjet_api_key']) && !str_contains($data['mailjet_api_key'], '•')) { $updates[] = "mailjet_api_key = ?"; $params[] = $enc->encrypt($data['mailjet_api_key']); $updates[] = "email_provider = 'mailjet'"; }
        if (!empty($data['mailjet_secret_key']) && !str_contains($data['mailjet_secret_key'], '•')) { $updates[] = "mailjet_api_secret = ?"; $params[] = $enc->encrypt($data['mailjet_secret_key']); }
        if (!empty($updates)) { $params[] = $webappId; $this->db->query("UPDATE webapp_api_configs SET " . implode(', ', $updates) . " WHERE webapp_id = ?", $params); }
        Response::success(['message' => 'E-Mail-Einstellungen gespeichert.']);
    }

    public function testEmailSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $authUser = $GLOBALS['auth_user'] ?? null;
        $enc = EncryptionService::getInstance();
        $config = $this->db->query("SELECT mailjet_api_key, mailjet_api_secret FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
        if (empty($config)) { Response::error('Mailjet ist nicht konfiguriert.', 422); return; }
        $c = $config[0];
        $mjKey = $enc->decryptSafe($c->mailjet_api_key ?? '');
        $mjSecret = $enc->decryptSafe($c->mailjet_api_secret ?? '');
        if (empty($mjKey) || empty($mjSecret)) { Response::error('Mailjet API-Key oder Secret fehlt.', 422); return; }
        $user = $this->db->query("SELECT email, first_name, name FROM users WHERE id = ?", [$authUser->sub ?? 0]);
        $toEmail = $user[0]->email ?? ''; $toName = $user[0]->first_name ?? $user[0]->name ?? 'Admin';
        if (empty($toEmail)) { Response::error('Keine E-Mail-Adresse gefunden.', 422); return; }
        $payload = json_encode(['Messages' => [['From' => ['Email' => 'noreply@glulando.de', 'Name' => 'glulando'], 'To' => [['Email' => $toEmail, 'Name' => $toName]], 'Subject' => 'Test-Mail von glulando', 'HTMLPart' => '<h3>E-Mail-Zustellung funktioniert!</h3><p>Diese Test-Mail wurde erfolgreich ueber Mailjet versendet.</p><p style="color:#6B7280;font-size:13px;">glulando.de - ' . date('d.m.Y H:i') . '</p>']]]);
        $ch = curl_init('https://api.mailjet.com/v3.1/send');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_USERPWD => "{$mjKey}:{$mjSecret}", CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
        $response = curl_exec($ch); $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($httpCode >= 200 && $httpCode < 300) { Response::success(['success' => true, 'message' => "Test-Mail an {$toEmail} gesendet!"]); }
        else { $result = json_decode($response, true); $errorMsg = $result['Messages'][0]['Errors'][0]['ErrorMessage'] ?? "HTTP {$httpCode}"; Response::error("E-Mail-Versand fehlgeschlagen: {$errorMsg}", 500); }
    }

    public function updateEmailTemplate(string $type): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $validTypes = ['welcome', 'course_complete', 'webinar_reminder', 'inactivity', 'credit_warning', 'member_credentials', 'password_reset'];
        if (!in_array($type, $validTypes)) { Response::error('Ungueltiger Template-Typ.', 422); return; }
        $this->db->query("INSERT INTO email_templates (webapp_id, type, subject, body_html) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE subject = ?, body_html = ?", [$webappId, $type, $data['subject'] ?? '', $data['body_html'] ?? '', $data['subject'] ?? '', $data['body_html'] ?? '']);
        Response::success(['message' => "Template '{$type}' aktualisiert."]);
    }

    // ═══════════════════════════════════════════════════════════
    // AUTORESPONDER EINSTELLUNGEN (externer Anbieter des Admins)
    // ═══════════════════════════════════════════════════════════

    public function getAutoresponderSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $enc = EncryptionService::getInstance();
        $config = $this->db->queryOne("SELECT email_provider, email_api_key, email_api_url, email_list_id FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
        $apiKeyDecrypted = $config ? $enc->decryptSafe($config->email_api_key ?? '') : null;
        Response::success([
            'autoresponder' => [
                'provider'        => $config->email_provider ?? null,
                'api_key'         => $apiKeyDecrypted ? EncryptionService::mask($apiKeyDecrypted) : null,
                'api_key_set'     => !empty($apiKeyDecrypted),
                'api_url'         => $config->email_api_url ?? '',
                'list_id'         => $config->email_list_id ?? '',
                'supported'       => ['mailjet', 'klicktipp', 'activecampaign', 'getresponse', 'mailchimp', 'sendinblue', 'custom'],
            ],
        ]);
    }

    public function updateAutoresponderSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $enc = EncryptionService::getInstance();
        $validProviders = ['mailjet', 'klicktipp', 'activecampaign', 'getresponse', 'mailchimp', 'sendinblue', 'custom'];
        $provider = $data['provider'] ?? '';
        if (!in_array($provider, $validProviders)) { Response::error('Unbekannter Provider.', 422); return; }
        $this->db->query("INSERT INTO webapp_api_configs (webapp_id) VALUES (?) ON DUPLICATE KEY UPDATE webapp_id = webapp_id", [$webappId]);
        $updates = ["email_provider = ?"]; $params = [$provider];
        if (!empty($data['api_key']) && !str_contains($data['api_key'], '•')) { $updates[] = "email_api_key = ?"; $params[] = $enc->encrypt($data['api_key']); }
        if (isset($data['api_url'])) { $updates[] = "email_api_url = ?"; $params[] = trim($data['api_url']); }
        if (isset($data['list_id'])) { $updates[] = "email_list_id = ?"; $params[] = trim($data['list_id']); }
        $params[] = $webappId;
        $this->db->query("UPDATE webapp_api_configs SET " . implode(', ', $updates) . " WHERE webapp_id = ?", $params);
        $this->logAudit('autoresponder_updated', 'webapp_api_configs', null, $provider);
        Response::success(['message' => "Autoresponder '{$provider}' gespeichert."]);
    }

    public function testAutoresponder(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $autoresponder = new AutoresponderService();
        $result = $autoresponder->testConnection($webappId);
        Response::success($result);
    }

    // ═══════════════════════════════════════════════════════════
    // KI-BENACHRICHTIGUNGS-E-MAIL (Push-Alternative)
    // ═══════════════════════════════════════════════════════════

    public function sendKiNotification(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $userId  = (int) ($data['user_id'] ?? 0);
        $subject = trim($data['subject'] ?? '');
        $message = trim($data['message'] ?? '');
        $ctaText = trim($data['cta_text'] ?? '');
        $ctaUrl  = trim($data['cta_url'] ?? '');
        if (!$userId || !$subject || !$message) { Response::error('user_id, subject und message sind erforderlich.', 422); return; }
        $user = $this->db->queryOne("SELECT id, email, first_name, name FROM users WHERE id = ? AND role != 'superadmin'", [$userId]);
        if (!$user) { Response::error('User nicht gefunden.', 404); return; }
        $webapp = $this->db->queryOne("SELECT name, primary_color FROM webapps WHERE id = ?", [$webappId]);
        $appName = $webapp->name ?? 'Dein KI-Coach';
        $accentColor = $webapp->primary_color ?? '#1E40AF';
        $firstName = $user->first_name ?: $user->name;
        $ctaBlock = '';
        if ($ctaText && $ctaUrl) {
            $ctaBlock = "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px auto;'><tr><td style='background:{$accentColor};border-radius:6px;padding:14px 28px;'><a href='{$ctaUrl}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>{$ctaText}</a></td></tr></table>";
        }
        $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head><body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,\"Segoe UI\",sans-serif;'><table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'><tr><td align='center'><table role='presentation' width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;'><tr><td style='background:{$accentColor};padding:20px 24px;'><span style='color:#fff;font-size:20px;font-weight:700;'>{$appName}</span></td></tr><tr><td style='padding:32px 24px;'><div style='font-size:15px;line-height:1.6;color:#475569;'><p>Hallo {$firstName},</p><div>" . nl2br(htmlspecialchars($message)) . "</div></div>{$ctaBlock}</td></tr><tr><td style='padding:16px 24px;background:#f8fafc;font-size:12px;color:#94a3b8;text-align:center;'>{$appName} — Powered by glulando.de<br><a href='https://" . ($_SERVER['HTTP_HOST'] ?? 'glulando.de') . "/settings/notifications' style='color:#64748b;'>E-Mail-Einstellungen</a></td></tr></table></td></tr></table></body></html>";
        $mailService = new MailService();
        $sent = $mailService->send($user->email, $firstName, $subject, $html);
        if ($sent) {
            $this->db->query("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'ki_notification', ?, ?, ?, 0, NOW())", [$userId, $webappId, $subject, mb_substr(strip_tags($message), 0, 120), $ctaUrl ?: '/chat']);
        }
        Response::success(['sent' => $sent, 'email' => $user->email], $sent ? 'KI-Benachrichtigung gesendet.' : 'E-Mail konnte nicht gesendet werden (Mailjet nicht konfiguriert?).');
    }

    // ═══════════════════════════════════════════════════════════
    // ANALYTICS
    // ═══════════════════════════════════════════════════════════

    public function analytics(): void
    {
        $webappId = $GLOBALS['webapp_id']; $tenantId = $GLOBALS['tenant_id'];
        $memberGrowth    = $this->db->query("SELECT DATE(created_at) as date, COUNT(*) as count FROM users WHERE tenant_id = ? AND role IN ('member','free') AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(created_at) ORDER BY date ASC", [$tenantId]);
        $postActivity    = $this->db->query("SELECT DATE(created_at) as date, COUNT(*) as count FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(created_at) ORDER BY date ASC", [$webappId]);
        $chatActivity    = $this->db->query("SELECT DATE(created_at) as date, COUNT(*) as count FROM chat_messages WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(created_at) ORDER BY date ASC", [$webappId]);
        $creditsByFeature = $this->db->query("SELECT description, SUM(ABS(amount)) as total FROM credit_transactions WHERE webapp_id = ? AND type = 'usage' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY description ORDER BY total DESC LIMIT 10", [$webappId]);
        $courseProgress  = $this->db->query("SELECT c.title, COUNT(DISTINCT cp.user_id) as enrolled, SUM(CASE WHEN cp.completed = 1 THEN 1 ELSE 0 END) as completed FROM courses c LEFT JOIN course_progress cp ON cp.course_id = c.id WHERE c.webapp_id = ? GROUP BY c.id, c.title", [$webappId]);
        Response::success(['member_growth' => $memberGrowth, 'post_activity' => $postActivity, 'chat_activity' => $chatActivity, 'credits_by_feature' => $creditsByFeature, 'course_progress' => $courseProgress]);
    }

    // ═══════════════════════════════════════════════════════════
    // API-KEY TEST HELPERS
    // ═══════════════════════════════════════════════════════════

    private function testGeminiKey(?string $key): array { if (empty($key)) return ['provider' => 'gemini', 'success' => false, 'message' => 'Kein API-Key hinterlegt.']; $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models?key={$key}"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]); curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); return ['provider' => 'gemini', 'success' => $code === 200, 'message' => $code === 200 ? 'Verbindung OK' : "HTTP {$code}"]; }
    private function testOpenAiKey(?string $key): array { if (empty($key)) return ['provider' => 'openai', 'success' => false, 'message' => 'Kein API-Key hinterlegt.']; $ch = curl_init("https://api.openai.com/v1/models"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ["Authorization: Bearer {$key}"]]); curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); return ['provider' => 'openai', 'success' => $code === 200, 'message' => $code === 200 ? 'Verbindung OK' : "HTTP {$code}"]; }
    private function testClaudeKey(?string $key): array { if (empty($key)) return ['provider' => 'claude', 'success' => false, 'message' => 'Kein API-Key hinterlegt.']; $ch = curl_init("https://api.anthropic.com/v1/models"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ["x-api-key: {$key}", "anthropic-version: 2023-06-01"]]); curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); return ['provider' => 'claude', 'success' => $code === 200, 'message' => $code === 200 ? 'Verbindung OK' : "HTTP {$code}"]; }
    private function testElevenLabsKey(?string $key): array { if (empty($key)) return ['provider' => 'elevenlabs', 'success' => false, 'message' => 'Kein API-Key hinterlegt.']; $ch = curl_init("https://api.elevenlabs.io/v1/user"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ["xi-api-key: {$key}"]]); curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); return ['provider' => 'elevenlabs', 'success' => $code === 200, 'message' => $code === 200 ? 'Verbindung OK' : "HTTP {$code}"]; }
    private function testBunnyKey(?string $key, ?string $libraryId): array { if (empty($key)) return ['provider' => 'bunny', 'success' => false, 'message' => 'Kein API-Key hinterlegt.']; $ch = curl_init("https://video.bunnycdn.com/library/{$libraryId}"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ["AccessKey: {$key}"]]); curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); return ['provider' => 'bunny', 'success' => $code === 200, 'message' => $code === 200 ? 'Verbindung OK' : "HTTP {$code}"]; }
    private function testMailjetKey(?string $key, ?string $secret): array { if (empty($key) || empty($secret)) return ['provider' => 'mailjet', 'success' => false, 'message' => 'API-Key oder Secret fehlt.']; $ch = curl_init("https://api.mailjet.com/v3/REST/message?Limit=1"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_USERPWD => "{$key}:{$secret}"]); curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); return ['provider' => 'mailjet', 'success' => $code === 200, 'message' => $code === 200 ? 'Verbindung OK' : "HTTP {$code}"]; }
    private function testStripeKey(?string $key): array { if (empty($key)) return ['provider' => 'stripe', 'success' => false, 'message' => 'Kein Secret Key hinterlegt.']; $ch = curl_init("https://api.stripe.com/v1/balance"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_USERPWD => "{$key}:"]); curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); return ['provider' => 'stripe', 'success' => $code === 200, 'message' => $code === 200 ? 'Verbindung OK' : "HTTP {$code}"]; }

    private function logAudit(string $action, string $entityType, ?string $oldValue = null, ?string $newValue = null): void
    {
        try {
            $userId = $GLOBALS['auth_user']->sub ?? 0;
            $this->db->query("INSERT INTO audit_log (user_id, action, entity_type, old_value, new_value, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())", [$userId, $action, $entityType, $oldValue, $newValue, $_SERVER['REMOTE_ADDR'] ?? '']);
        } catch (\Exception $e) { error_log("Audit-Log Fehler: " . $e->getMessage()); }
    }
}
