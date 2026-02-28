<?php
/**
 * glulando.de — KundenAdmin Controller
 * Block 14 (Phase 7B): Kunden-Admin Dashboard pro WebApp.
 *
 * Features:
 * - Admin Dashboard (Members, Content, Revenue, Engagement)
 * - Mitglieder-Verwaltung (CRUD, Level, Sperren, Export)
 * - API-Schlüssel Einstellungen (alle Provider)
 * - Digistore24 Einstellungen (Produkte, IPN-Log)
 * - Email-Autoresponder Einstellungen
 * - KI-Einstellungen (Persona, Provider, Modelle)
 * - Webinar/VSL/Kurs Default-Settings
 * - Analytics (Engagement, Content, Revenue)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CustomerAdminController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN DASHBOARD
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/admin/dashboard
     * Kunden-Admin Dashboard: Members, Content, Revenue, Engagement.
     */
    public function dashboard(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $tenantId = $GLOBALS['tenant_id'];

        // Members
        $members = $this->db->query(
            "SELECT
                COUNT(*) as total,
                SUM(CASE WHEN created_at >= CURDATE() THEN 1 ELSE 0 END) as new_today,
                SUM(CASE WHEN last_login_at >= CURDATE() THEN 1 ELSE 0 END) as active_today,
                SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active_7d,
                SUM(CASE WHEN access_level = 'premium' THEN 1 ELSE 0 END) as premium
             FROM users WHERE tenant_id = ? AND role = 'member'",
            [$tenantId]
        );

        // Content
        $courses = $this->db->query("SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ?", [$webappId]);
        $webinars = $this->db->query("SELECT COUNT(*) as cnt FROM webinars WHERE webapp_id = ?", [$webappId]);
        $vsls = $this->db->query("SELECT COUNT(*) as cnt FROM vsls WHERE webapp_id = ?", [$webappId]);

        // Community Engagement
        $posts24h = $this->db->query(
            "SELECT COUNT(*) as cnt FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)",
            [$webappId]
        );
        $comments24h = $this->db->query(
            "SELECT COUNT(*) as cnt FROM comments
             WHERE post_id IN (SELECT id FROM posts WHERE webapp_id = ?)
             AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)",
            [$webappId]
        );

        // Credits
        $credits = $this->db->query(
            "SELECT balance FROM webapp_credits WHERE webapp_id = ?",
            [$webappId]
        );
        $creditUsage30d = $this->db->query(
            "SELECT COALESCE(SUM(ABS(amount)), 0) as used
             FROM credit_transactions
             WHERE webapp_id = ? AND type = 'usage'
             AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$webappId]
        );

        // KI-Agent Nutzung
        $chatMessages24h = $this->db->query(
            "SELECT COUNT(*) as cnt FROM chat_messages
             WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)",
            [$webappId]
        );

        Response::success([
            'members' => $members[0] ?? null,
            'content' => [
                'courses'  => (int) ($courses[0]->cnt ?? 0),
                'webinars' => (int) ($webinars[0]->cnt ?? 0),
                'vsls'     => (int) ($vsls[0]->cnt ?? 0),
            ],
            'engagement' => [
                'posts_24h'    => (int) ($posts24h[0]->cnt ?? 0),
                'comments_24h' => (int) ($comments24h[0]->cnt ?? 0),
                'chats_24h'    => (int) ($chatMessages24h[0]->cnt ?? 0),
            ],
            'credits' => [
                'balance'    => (int) ($credits[0]->balance ?? 0),
                'usage_30d'  => (int) ($creditUsage30d[0]->used ?? 0),
            ],
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // MITGLIEDER-VERWALTUNG
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/admin/members
     * Alle Mitglieder mit Filter + Pagination.
     */
    public function members(): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $limit  = 50;
        $offset = ($page - 1) * $limit;
        $search = $_GET['search'] ?? null;
        $level  = $_GET['level'] ?? null;

        $where  = ["u.tenant_id = ?", "u.role = 'member'"];
        $params = [$tenantId];

        if ($search) {
            $where[] = "(u.email LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
            $params = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%"]);
        }
        if ($level && in_array($level, ['free', 'member', 'premium'])) {
            $where[] = "u.access_level = ?";
            $params[] = $level;
        }

        $whereClause = "WHERE " . implode(' AND ', $where);

        $members = $this->db->query(
            "SELECT u.id, u.email, u.first_name, u.last_name, u.access_level,
                    u.status, u.last_login_at, u.created_at, u.avatar_url
             FROM users u
             {$whereClause}
             ORDER BY u.created_at DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        $total = $this->db->query("SELECT COUNT(*) as cnt FROM users u {$whereClause}", $params);

        Response::success([
            'members'    => $members,
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) ($total[0]->cnt ?? 0)],
        ]);
    }

    /**
     * POST /api/v1/admin/members
     * Mitglied manuell hinzufügen.
     *
     * Body: { "email": "...", "first_name": "...", "last_name": "...", "access_level": "member" }
     */
    public function addMember(): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $email = trim($data['email'] ?? '');
        $firstName = $data['first_name'] ?? '';
        $lastName  = $data['last_name'] ?? '';
        $level     = $data['access_level'] ?? 'free';

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Gültige Email-Adresse erforderlich.', 422);
            return;
        }

        // Duplikat?
        $existing = $this->db->query("SELECT id FROM users WHERE email = ? AND tenant_id = ?", [$email, $tenantId]);
        if (!empty($existing)) {
            Response::error('Diese Email ist bereits registriert.', 409);
            return;
        }

        $tempPassword = bin2hex(random_bytes(8));

        $this->db->query(
            "INSERT INTO users (tenant_id, email, password_hash, first_name, last_name, role, access_level, email_verified_at)
             VALUES (?, ?, ?, ?, ?, 'member', ?, NOW())",
            [$tenantId, $email, password_hash($tempPassword, PASSWORD_BCRYPT), $firstName, $lastName, $level]
        );

        $userId = $this->db->lastInsertId();

        // TODO: Willkommens-Email mit temporärem Passwort senden

        Response::success([
            'member_id'      => $userId,
            'temp_password'  => $tempPassword,
            'message'        => 'Mitglied hinzugefügt.',
        ], 201);
    }

    /**
     * PATCH /api/v1/admin/members/{id}
     * Mitglied bearbeiten (Level, Status).
     */
    public function updateMember(int $id): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        // Nur eigene Members bearbeiten
        $member = $this->db->query("SELECT * FROM users WHERE id = ? AND tenant_id = ? AND role = 'member'", [$id, $tenantId]);
        if (empty($member)) {
            Response::error('Mitglied nicht gefunden.', 404);
            return;
        }

        $updates = [];
        $params  = [];

        if (isset($data['access_level']) && in_array($data['access_level'], ['free', 'member', 'premium'])) {
            $updates[] = "access_level = ?";
            $params[]  = $data['access_level'];
        }
        if (isset($data['status']) && in_array($data['status'], ['active', 'banned'])) {
            $updates[] = "status = ?";
            $params[]  = $data['status'];
        }
        if (isset($data['first_name'])) {
            $updates[] = "first_name = ?";
            $params[]  = $data['first_name'];
        }
        if (isset($data['last_name'])) {
            $updates[] = "last_name = ?";
            $params[]  = $data['last_name'];
        }

        if (empty($updates)) {
            Response::error('Keine Änderungen angegeben.', 422);
            return;
        }

        $params[] = $id;
        $this->db->query("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?", $params);

        Response::success(['message' => 'Mitglied aktualisiert.']);
    }

    /**
     * DELETE /api/v1/admin/members/{id}
     * Mitglied löschen.
     */
    public function deleteMember(int $id): void
    {
        $tenantId = $GLOBALS['tenant_id'];

        $member = $this->db->query("SELECT id FROM users WHERE id = ? AND tenant_id = ? AND role = 'member'", [$id, $tenantId]);
        if (empty($member)) {
            Response::error('Mitglied nicht gefunden.', 404);
            return;
        }

        $this->db->query("DELETE FROM users WHERE id = ?", [$id]);

        Response::success(['message' => 'Mitglied gelöscht.']);
    }

    /**
     * GET /api/v1/admin/members/export
     * Member-Liste als CSV-kompatible Daten.
     */
    public function exportMembers(): void
    {
        $tenantId = $GLOBALS['tenant_id'];

        $members = $this->db->query(
            "SELECT email, first_name, last_name, access_level, status, last_login_at, created_at
             FROM users WHERE tenant_id = ? AND role = 'member'
             ORDER BY created_at DESC",
            [$tenantId]
        );

        Response::success(['members' => $members, 'format' => 'csv_ready']);
    }

    // ═══════════════════════════════════════════════════════════
    // API-SCHLÜSSEL EINSTELLUNGEN
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/admin/settings/api-keys
     * Alle API-Keys anzeigen (maskiert).
     */
    public function getApiKeys(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $config = $this->db->query("SELECT * FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
        if (empty($config)) {
            Response::success(['api_keys' => []]);
            return;
        }

        $c = $config[0];

        // Alle Keys maskieren (nur letzte 4 Zeichen zeigen)
        $masked = [];
        $fields = [
            'gemini_api_key', 'claude_api_key', 'openai_api_key', 'mistral_api_key',
            'groq_api_key', 'stability_api_key', 'ideogram_api_key',
            'elevenlabs_api_key', 'elevenlabs_voice_id', 'azure_speech_key',
            'bunny_library_id', 'bunny_api_key', 'bunny_cdn_url',
            'digistore_vendor_id', 'digistore_api_key', 'digistore_ipn_password',
            'email_provider', 'email_api_key', 'email_api_url', 'email_list_id',
            'mailjet_api_key', 'mailjet_api_secret', 'google_tts_key',
            'stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret',
            'google_slides_credentials', 'google_analytics_id', 'youtube_api_key',
        ];

        foreach ($fields as $field) {
            $value = $c->$field ?? null;
            if ($value && strlen($value) > 8 && !in_array($field, ['email_provider', 'bunny_cdn_url', 'google_analytics_id', 'elevenlabs_voice_id'])) {
                $masked[$field] = '●●●●●●●●' . substr($value, -4);
            } else {
                $masked[$field] = $value;
            }
            // Ob konfiguriert
            $masked[$field . '_configured'] = !empty($value);
        }

        Response::success(['api_keys' => $masked]);
    }

    /**
     * PATCH /api/v1/admin/settings/api-keys
     * API-Keys aktualisieren.
     *
     * Body: { "gemini_api_key": "AIza...", "openai_api_key": "sk-..." }
     */
    public function updateApiKeys(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $allowed = [
            'gemini_api_key', 'claude_api_key', 'openai_api_key', 'mistral_api_key',
            'groq_api_key', 'stability_api_key', 'ideogram_api_key',
            'elevenlabs_api_key', 'elevenlabs_voice_id', 'azure_speech_key',
            'bunny_library_id', 'bunny_api_key', 'bunny_cdn_url',
            'digistore_vendor_id', 'digistore_api_key', 'digistore_ipn_password',
            'email_provider', 'email_api_key', 'email_api_url', 'email_list_id',
            'mailjet_api_key', 'mailjet_api_secret', 'google_tts_key',
            'stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret',
            'google_slides_credentials', 'google_analytics_id', 'youtube_api_key',
        ];

        $updates = [];
        $params  = [];

        foreach ($data as $key => $value) {
            if (in_array($key, $allowed)) {
                $updates[] = "`{$key}` = ?";
                $params[]  = $value;
            }
        }

        if (empty($updates)) {
            Response::error('Keine gültigen API-Keys angegeben.', 422);
            return;
        }

        // Sicherstellen dass Config-Row existiert
        $this->db->query(
            "INSERT INTO webapp_api_configs (webapp_id) VALUES (?) ON DUPLICATE KEY UPDATE webapp_id = webapp_id",
            [$webappId]
        );

        $params[] = $webappId;
        $this->db->query(
            "UPDATE webapp_api_configs SET " . implode(', ', $updates) . " WHERE webapp_id = ?",
            $params
        );

        Response::success(['message' => count($updates) . ' API-Key(s) aktualisiert.']);
    }

    /**
     * POST /api/v1/admin/settings/api-keys/test
     * API-Key testen (Ping an Provider).
     *
     * Body: { "provider": "gemini" }
     */
    public function testApiKey(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $provider = $data['provider'] ?? '';

        $config = $this->db->query("SELECT * FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
        if (empty($config)) {
            Response::error('Keine API-Konfiguration vorhanden.', 404);
            return;
        }

        $c = $config[0];
        $testResult = ['provider' => $provider, 'success' => false, 'message' => ''];

        switch ($provider) {
            case 'gemini':
                $testResult = $this->testGeminiKey($c->gemini_api_key);
                break;
            case 'openai':
                $testResult = $this->testOpenAiKey($c->openai_api_key);
                break;
            case 'elevenlabs':
                $testResult = $this->testElevenLabsKey($c->elevenlabs_api_key);
                break;
            case 'bunny':
                $testResult = $this->testBunnyKey($c->bunny_api_key, $c->bunny_library_id);
                break;
            case 'mailjet':
                $testResult = $this->testMailjetKey($c->mailjet_api_key, $c->mailjet_api_secret);
                break;
            default:
                $testResult['message'] = "Provider '{$provider}' nicht unterstützt für Tests.";
        }

        Response::success($testResult);
    }

    // ═══════════════════════════════════════════════════════════
    // KI-EINSTELLUNGEN
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/admin/settings/ai
     * KI-Agent Einstellungen der WebApp.
     */
    public function getAiSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $settings = $this->db->query(
            "SELECT * FROM webapp_ai_settings WHERE webapp_id = ?",
            [$webappId]
        );

        if (empty($settings)) {
            // Defaults
            Response::success(['ai_settings' => [
                'agent_enabled'   => true,
                'agent_name'      => 'KI-Coach',
                'agent_persona'   => 'Freundlich, motivierend, ergebnisorientiert',
                'base_prompt'     => '',
                'daily_message_limit' => 20,
                'provider_coaching'   => 'gemini',
                'provider_content'    => 'gemini',
                'provider_image'      => 'gemini',
                'provider_voice'      => 'elevenlabs',
                'provider_support'    => 'gemini',
                'model_coaching'      => 'gemini-1.5-flash',
                'model_content'       => 'gemini-1.5-flash',
            ]]);
            return;
        }

        Response::success(['ai_settings' => $settings[0]]);
    }

    /**
     * PATCH /api/v1/admin/settings/ai
     * KI-Agent Einstellungen aktualisieren.
     */
    public function updateAiSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $allowed = [
            'agent_enabled', 'agent_name', 'agent_persona', 'base_prompt',
            'daily_message_limit',
            'provider_coaching', 'provider_content', 'provider_image',
            'provider_voice', 'provider_support',
            'model_coaching', 'model_content',
        ];

        $columns = ['webapp_id'];
        $values  = [$webappId];
        $updateParts = [];

        foreach ($data as $key => $value) {
            if (in_array($key, $allowed)) {
                $columns[] = $key;
                $values[]  = $value;
                $updateParts[] = "`{$key}` = VALUES(`{$key}`)";
            }
        }

        if (empty($updateParts)) {
            Response::error('Keine gültigen Einstellungen.', 422);
            return;
        }

        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $colStr = implode(', ', array_map(fn($c) => "`{$c}`", $columns));

        $this->db->query(
            "INSERT INTO webapp_ai_settings ({$colStr}) VALUES ({$placeholders})
             ON DUPLICATE KEY UPDATE " . implode(', ', $updateParts),
            $values
        );

        Response::success(['message' => 'KI-Einstellungen aktualisiert.']);
    }

    // ═══════════════════════════════════════════════════════════
    // WEBAPP-EINSTELLUNGEN (Allgemein)
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/admin/settings/general
     * Allgemeine WebApp-Einstellungen (Name, Logo, Farben, Features).
     */
    public function getGeneralSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $tenantId = $GLOBALS['tenant_id'];

        $tenant = $this->db->query("SELECT * FROM tenants WHERE id = ?", [$tenantId]);
        $webapp = $this->db->query("SELECT * FROM webapps WHERE id = ?", [$webappId]);
        $features = $this->db->query("SELECT feature, enabled FROM feature_flags WHERE webapp_id = ?", [$webappId]);

        $featureMap = [];
        foreach ($features as $f) {
            $featureMap[$f->feature] = (bool) $f->enabled;
        }

        Response::success([
            'general' => [
                'name'          => $tenant[0]->name ?? '',
                'subdomain'     => $tenant[0]->subdomain ?? '',
                'primary_color' => $tenant[0]->primary_color ?? '#1E40AF',
                'logo_url'      => $tenant[0]->logo_url ?? null,
                'dark_mode'     => (bool) ($tenant[0]->dark_mode_default ?? false),
                'plan'          => $tenant[0]->plan ?? 'starter',
                'plan_billing'  => $tenant[0]->plan_billing ?? null,
                'status'        => $tenant[0]->status ?? 'active',
            ],
            'features' => $featureMap,
        ]);
    }

    /**
     * PATCH /api/v1/admin/settings/general
     * Allgemeine Einstellungen aktualisieren.
     */
    public function updateGeneralSettings(): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $updates = [];
        $params  = [];

        $allowed = ['name', 'primary_color', 'logo_url', 'dark_mode_default'];
        foreach ($allowed as $field) {
            if (isset($data[$field])) {
                $updates[] = "{$field} = ?";
                $params[]  = $field === 'dark_mode_default' ? (int) $data[$field] : $data[$field];
            }
        }

        if (empty($updates)) {
            Response::error('Keine Änderungen.', 422);
            return;
        }

        $params[] = $tenantId;
        $this->db->query("UPDATE tenants SET " . implode(', ', $updates) . " WHERE id = ?", $params);

        Response::success(['message' => 'Einstellungen aktualisiert.']);
    }

    // ═══════════════════════════════════════════════════════════
    // DIGISTORE24 EINSTELLUNGEN
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/admin/settings/digistore
     * Digistore24-Konfiguration + letzte IPN-Events.
     */
    public function getDigistoreSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $config = $this->db->query("SELECT digistore_vendor_id, digistore_api_key, digistore_ipn_password FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);

        // Produkt-Mappings
        $products = $this->db->query(
            "SELECT * FROM digistore_product_mappings WHERE webapp_id = ? ORDER BY created_at DESC",
            [$webappId]
        );

        // Letzte IPN-Events
        $ipnLog = $this->db->query(
            "SELECT action, entity_type, old_value, new_value, created_at
             FROM audit_log
             WHERE action = 'digistore24_ipn'
             ORDER BY created_at DESC LIMIT 10"
        );

        $c = $config[0] ?? null;
        $webhookUrl = "https://" . ($GLOBALS['subdomain'] ?? 'app') . ".glulando.de/webhooks/digistore24";

        Response::success([
            'configured' => !empty($c->digistore_vendor_id),
            'vendor_id'  => $c->digistore_vendor_id ?? null,
            'api_key_set' => !empty($c->digistore_api_key),
            'ipn_password_set' => !empty($c->digistore_ipn_password),
            'webhook_url' => $webhookUrl,
            'products'   => $products,
            'ipn_log'    => $ipnLog,
        ]);
    }

    /**
     * POST /api/v1/admin/settings/digistore/products
     * Digistore24 Produkt-Mapping erstellen.
     *
     * Body: { "product_id": "123456", "access_level": "premium", "label": "Coaching-Paket" }
     */
    public function addDigistoreProduct(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $productId   = $data['product_id'] ?? '';
        $accessLevel = $data['access_level'] ?? 'member';
        $label       = $data['label'] ?? '';

        if (empty($productId)) {
            Response::error('Digistore24 Produkt-ID erforderlich.', 422);
            return;
        }

        $this->db->query(
            "INSERT INTO digistore_product_mappings (webapp_id, product_id, access_level, label)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE access_level = ?, label = ?",
            [$webappId, $productId, $accessLevel, $label, $accessLevel, $label]
        );

        Response::success(['message' => 'Produkt-Mapping gespeichert.'], 201);
    }

    // ═══════════════════════════════════════════════════════════
    // EMAIL-EINSTELLUNGEN
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/admin/settings/email
     * Email-Autoresponder Konfiguration.
     */
    public function getEmailSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $config = $this->db->query(
            "SELECT email_provider, email_api_key, email_api_url, email_list_id,
                    mailjet_api_key, mailjet_api_secret
             FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );

        $templates = $this->db->query(
            "SELECT * FROM email_templates WHERE webapp_id = ? ORDER BY type ASC",
            [$webappId]
        );

        $c = $config[0] ?? null;

        Response::success([
            'provider'       => $c->email_provider ?? null,
            'api_configured' => !empty($c->email_api_key) || !empty($c->mailjet_api_key),
            'list_id'        => $c->email_list_id ?? null,
            'templates'      => $templates,
        ]);
    }

    /**
     * PATCH /api/v1/admin/settings/email/templates/{type}
     * Email-Template bearbeiten.
     *
     * Body: { "subject": "...", "body_html": "..." }
     */
    public function updateEmailTemplate(string $type): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $validTypes = ['welcome', 'course_complete', 'webinar_reminder', 'inactivity', 'credit_warning'];
        if (!in_array($type, $validTypes)) {
            Response::error('Ungültiger Template-Typ.', 422);
            return;
        }

        $subject  = $data['subject'] ?? '';
        $bodyHtml = $data['body_html'] ?? '';

        $this->db->query(
            "INSERT INTO email_templates (webapp_id, type, subject, body_html)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE subject = ?, body_html = ?",
            [$webappId, $type, $subject, $bodyHtml, $subject, $bodyHtml]
        );

        Response::success(['message' => "Template '{$type}' aktualisiert."]);
    }

    // ═══════════════════════════════════════════════════════════
    // ANALYTICS
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/admin/analytics
     * Detaillierte Analytics (letzte 30 Tage).
     */
    public function analytics(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $tenantId = $GLOBALS['tenant_id'];

        // Neue Members pro Tag (30 Tage)
        $memberGrowth = $this->db->query(
            "SELECT DATE(created_at) as date, COUNT(*) as count
             FROM users WHERE tenant_id = ? AND role = 'member'
             AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY DATE(created_at) ORDER BY date ASC",
            [$tenantId]
        );

        // Posts pro Tag
        $postActivity = $this->db->query(
            "SELECT DATE(created_at) as date, COUNT(*) as count
             FROM posts WHERE webapp_id = ?
             AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY DATE(created_at) ORDER BY date ASC",
            [$webappId]
        );

        // KI-Chat pro Tag
        $chatActivity = $this->db->query(
            "SELECT DATE(created_at) as date, COUNT(*) as count
             FROM chat_messages WHERE webapp_id = ?
             AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY DATE(created_at) ORDER BY date ASC",
            [$webappId]
        );

        // Credit-Verbrauch pro Feature
        $creditsByFeature = $this->db->query(
            "SELECT description, SUM(ABS(amount)) as total
             FROM credit_transactions
             WHERE webapp_id = ? AND type = 'usage'
             AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY description ORDER BY total DESC LIMIT 10",
            [$webappId]
        );

        // Kurs-Fortschritt
        $courseProgress = $this->db->query(
            "SELECT c.title, COUNT(DISTINCT cp.user_id) as enrolled,
                    SUM(CASE WHEN cp.completed = 1 THEN 1 ELSE 0 END) as completed
             FROM courses c
             LEFT JOIN course_progress cp ON cp.course_id = c.id
             WHERE c.webapp_id = ?
             GROUP BY c.id, c.title",
            [$webappId]
        );

        Response::success([
            'member_growth'     => $memberGrowth,
            'post_activity'     => $postActivity,
            'chat_activity'     => $chatActivity,
            'credits_by_feature' => $creditsByFeature,
            'course_progress'   => $courseProgress,
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // API-KEY TEST HELPERS
    // ═══════════════════════════════════════════════════════════

    private function testGeminiKey(?string $key): array
    {
        if (empty($key)) return ['provider' => 'gemini', 'success' => false, 'message' => 'Kein API-Key hinterlegt.'];

        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models?key={$key}");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['provider' => 'gemini', 'success' => $code === 200, 'message' => $code === 200 ? 'Verbindung OK' : "HTTP {$code}"];
    }

    private function testOpenAiKey(?string $key): array
    {
        if (empty($key)) return ['provider' => 'openai', 'success' => false, 'message' => 'Kein API-Key hinterlegt.'];

        $ch = curl_init("https://api.openai.com/v1/models");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ["Authorization: Bearer {$key}"]]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['provider' => 'openai', 'success' => $code === 200, 'message' => $code === 200 ? 'Verbindung OK' : "HTTP {$code}"];
    }

    private function testElevenLabsKey(?string $key): array
    {
        if (empty($key)) return ['provider' => 'elevenlabs', 'success' => false, 'message' => 'Kein API-Key hinterlegt.'];

        $ch = curl_init("https://api.elevenlabs.io/v1/user");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ["xi-api-key: {$key}"]]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['provider' => 'elevenlabs', 'success' => $code === 200, 'message' => $code === 200 ? 'Verbindung OK' : "HTTP {$code}"];
    }

    private function testBunnyKey(?string $key, ?string $libraryId): array
    {
        if (empty($key)) return ['provider' => 'bunny', 'success' => false, 'message' => 'Kein API-Key hinterlegt.'];

        $url = "https://video.bunnycdn.com/library/{$libraryId}";
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ["AccessKey: {$key}"]]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['provider' => 'bunny', 'success' => $code === 200, 'message' => $code === 200 ? 'Verbindung OK' : "HTTP {$code}"];
    }

    private function testMailjetKey(?string $key, ?string $secret): array
    {
        if (empty($key) || empty($secret)) return ['provider' => 'mailjet', 'success' => false, 'message' => 'API-Key oder Secret fehlt.'];

        $ch = curl_init("https://api.mailjet.com/v3/REST/message?Limit=1");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_USERPWD => "{$key}:{$secret}"]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['provider' => 'mailjet', 'success' => $code === 200, 'message' => $code === 200 ? 'Verbindung OK' : "HTTP {$code}"];
    }
}
