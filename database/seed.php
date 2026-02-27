<?php
/**
 * glulando.de — Database Seeder
 * Erstellt SuperAdmin, Platform-Tenant und Demo-WebApp
 * 
 * Usage: php database/seed.php
 */

// Autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// .env laden
if (file_exists(__DIR__ . '/../.env')) {
    $lines = file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) {
            putenv(trim($line));
        }
    }
}

use Glulando\Core\Database;

$db = Database::getInstance();

echo "🚀 glulando.de — Database Seeder\n";
echo str_repeat('─', 50) . "\n\n";

// ─── 1. Platform-Tenant ─────────────────────────────────
echo "1️⃣  Platform-Tenant erstellen...\n";

$existingTenant = $db->queryOne("SELECT id FROM tenants WHERE subdomain = 'platform'");

if (!$existingTenant) {
    $tenantId = $db->insert(
        "INSERT INTO tenants (name, subdomain, plan, plan_billing, status, primary_color, created_at)
         VALUES ('glulando Platform', 'platform', 'enterprise', 'lifetime', 'active', '#1E40AF', NOW())"
    );
    echo "   ✅ Tenant erstellt (ID: $tenantId)\n";
} else {
    $tenantId = $existingTenant->id;
    echo "   ⏭️  Tenant existiert bereits (ID: $tenantId)\n";
}

// ─── 2. Platform-WebApp ─────────────────────────────────
echo "2️⃣  Platform-WebApp erstellen...\n";

$existingWebapp = $db->queryOne("SELECT id FROM webapps WHERE subdomain = 'app'");

if (!$existingWebapp) {
    $webappId = $db->insert(
        "INSERT INTO webapps (tenant_id, name, subdomain, description, niche, primary_color, status, billing_plan, billing_type, created_at)
         VALUES (?, 'glulando Community', 'app', 'Die offizielle glulando KI-Business-Community', 'Online Marketing', '#1E40AF', 'active', 'enterprise', 'lifetime', NOW())",
        [$tenantId]
    );
    echo "   ✅ WebApp erstellt (ID: $webappId)\n";
} else {
    $webappId = $existingWebapp->id;
    echo "   ⏭️  WebApp existiert bereits (ID: $webappId)\n";
}

// ─── 3. SuperAdmin User ─────────────────────────────────
echo "3️⃣  SuperAdmin erstellen...\n";

$adminEmail = getenv('ADMIN_EMAIL') ?: 'admin@glulando.de';
$adminPassword = getenv('ADMIN_PASSWORD') ?: 'Glulando2026!';
$adminName = getenv('ADMIN_NAME') ?: 'Michael';

$existingAdmin = $db->queryOne(
    "SELECT id FROM users WHERE email = ? AND tenant_id = ?",
    [$adminEmail, $tenantId]
);

if (!$existingAdmin) {
    $hashedPassword = password_hash($adminPassword, PASSWORD_ARGON2ID, [
        'memory_cost' => 65536,
        'time_cost'   => 4,
        'threads'     => 3,
    ]);

    $adminId = $db->insert(
        "INSERT INTO users (tenant_id, email, password, name, role, access_level, created_at)
         VALUES (?, ?, ?, ?, 'superadmin', 'premium', NOW())",
        [$tenantId, $adminEmail, $hashedPassword, $adminName]
    );

    // Tenant Owner setzen
    $db->execute("UPDATE tenants SET owner_user_id = ? WHERE id = ?", [$adminId, $tenantId]);

    // Intent-Profil
    $db->insert(
        "INSERT INTO user_intent_profiles (user_id, detected_via) VALUES (?, 'seed')",
        [$adminId]
    );

    // Credits (SuperAdmin bekommt 1000)
    $db->insert(
        "INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used, signup_bonus_granted)
         VALUES (?, ?, 1000, 0, 0, TRUE)",
        [$adminId, $webappId]
    );

    $db->insert(
        "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, created_at)
         VALUES (?, ?, 1000, 'bonus', 'SuperAdmin Seed Credits', NOW())",
        [$adminId, $webappId]
    );

    echo "   ✅ SuperAdmin erstellt (ID: $adminId)\n";
    echo "   📧 Email: $adminEmail\n";
    echo "   🔑 Passwort: $adminPassword\n";
    echo "   ⚠️  BITTE PASSWORT NACH ERSTEM LOGIN ÄNDERN!\n";
} else {
    echo "   ⏭️  SuperAdmin existiert bereits (ID: {$existingAdmin->id})\n";
}

// ─── 4. KI-Agents ───────────────────────────────────────
echo "4️⃣  KI-Agents erstellen...\n";

$agents = [
    [
        'key'         => 'coach',
        'name'        => 'KI Business Coach',
        'description' => 'Dein persönlicher KI-Coach für Business-Strategie und Umsetzung',
        'provider'    => 'gemini',
        'model'       => 'gemini-1.5-flash',
        'system_prompt' => 'Du bist ein erfahrener Business-Coach auf der glulando-Plattform. Du hilfst Online-Unternehmern, Coaches und Trainern beim Aufbau ihres Online-Business. Du bist motivierend, konkret und lieferst umsetzbare Tipps. Du sprichst Deutsch und duzt den User.',
    ],
    [
        'key'         => 'onboarding',
        'name'        => 'Onboarding-Assistent',
        'description' => 'Führt neue User durch den Einstieg und erstellt den persönlichen Startplan',
        'provider'    => 'gemini',
        'model'       => 'gemini-1.5-flash',
        'system_prompt' => 'Du bist der Willkommens-Assistent auf glulando. Dein Ziel: In maximal 3 Fragen verstehen, was der User erreichen will, und einen konkreten 7-Tage-Startplan erstellen. Sei freundlich, direkt und liefere in den ersten 15 Minuten einen messbaren Mehrwert.',
    ],
    [
        'key'         => 'support',
        'name'        => 'Support-Agent',
        'description' => 'Beantwortet technische Fragen und hilft bei Plattform-Problemen',
        'provider'    => 'gemini',
        'model'       => 'gemini-1.5-flash',
        'system_prompt' => 'Du bist der technische Support auf glulando. Du hilfst bei Fragen zur Plattform, zu Features und technischen Problemen. Antworte klar und mit Schritt-für-Schritt-Anleitungen. Eskaliere an den menschlichen Support wenn du nicht weiterhelfen kannst.',
    ],
    [
        'key'         => 'sales',
        'name'        => 'Sales-Agent',
        'description' => 'Unterstützt bei Landingpages, Funnels und Verkaufs-Strategien',
        'provider'    => 'gemini',
        'model'       => 'gemini-1.5-flash',
        'system_prompt' => 'Du bist ein Conversion-Experte auf glulando. Du hilfst beim Erstellen von Salestext, Landingpages, E-Mail-Sequenzen und Verkaufsstrategien. Du denkst in Conversions, kennst die gängigen Frameworks (AIDA, PAS, BAB) und lieferst fertige Texte.',
    ],
];

foreach ($agents as $agent) {
    $existing = $db->queryOne(
        "SELECT id FROM ai_agents WHERE webapp_id = ? AND agent_key = ?",
        [$webappId, $agent['key']]
    );

    if (!$existing) {
        $db->insert(
            "INSERT INTO ai_agents (webapp_id, agent_key, name, description, provider, model, system_prompt, is_active, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, TRUE, NOW())",
            [$webappId, $agent['key'], $agent['name'], $agent['description'], $agent['provider'], $agent['model'], $agent['system_prompt']]
        );
        echo "   ✅ Agent '{$agent['key']}' erstellt\n";
    } else {
        echo "   ⏭️  Agent '{$agent['key']}' existiert bereits\n";
    }
}

// ─── 5. Platform Settings ───────────────────────────────
echo "5️⃣  Platform-Settings erstellen...\n";

$settings = [
    ['signup_credits', '10', 'Gratis-Credits bei Registrierung'],
    ['default_provider', 'gemini', 'Standard KI-Provider'],
    ['default_model', 'gemini-1.5-flash', 'Standard KI-Modell'],
    ['credit_price_eur', '0.09', 'Preis pro Credit in EUR'],
    ['min_credits_purchase', '50', 'Mindestanzahl Credits beim Kauf'],
    ['platform_version', '1.0.0', 'Aktuelle Plattform-Version'],
    ['maintenance_mode', 'false', 'Wartungsmodus aktiv'],
];

foreach ($settings as [$key, $value, $desc]) {
    $existing = $db->queryOne("SELECT id FROM platform_settings WHERE setting_key = ?", [$key]);

    if (!$existing) {
        $db->insert(
            "INSERT INTO platform_settings (setting_key, setting_value, description, created_at)
             VALUES (?, ?, ?, NOW())",
            [$key, $value, $desc]
        );
        echo "   ✅ Setting '$key' = '$value'\n";
    } else {
        echo "   ⏭️  Setting '$key' existiert bereits\n";
    }
}

// ─── 6. Credit-Kosten (Preistabelle) ───────────────────
echo "6️⃣  Credit-Kosten erstellen...\n";

$costs = [
    ['chat_message', 'gemini', 1, 'Chat-Nachricht (Gemini)'],
    ['chat_message', 'claude', 3, 'Chat-Nachricht (Claude Sonnet)'],
    ['chat_message', 'openai', 2, 'Chat-Nachricht (GPT-4o)'],
    ['image_generate', 'dalle', 2, 'Bild generieren (DALL-E)'],
    ['image_generate', 'fal', 1, 'Bild generieren (fal.ai)'],
    ['voice_tts', 'elevenlabs', 3, 'Voice TTS (ElevenLabs)'],
    ['voice_tts', 'openai', 2, 'Voice TTS (OpenAI)'],
    ['video_analyze', 'gemini', 3, 'Video-Analyse (Gemini)'],
    ['transcription', 'whisper', 2, 'Transkription (Whisper)'],
    ['niche_analysis', 'gemini', 2, 'Nischen-Analyse'],
    ['salespage', 'gemini', 2, 'Salespage generieren'],
    ['email_sequence', 'gemini', 2, 'E-Mail-Sequenz generieren'],
    ['content_ideas', 'gemini', 1, '5 Content-Ideen generieren'],
];

foreach ($costs as [$action, $provider, $creditCost, $desc]) {
    $existing = $db->queryOne(
        "SELECT id FROM credit_costs WHERE action = ? AND provider = ?",
        [$action, $provider]
    );

    if (!$existing) {
        $db->insert(
            "INSERT INTO credit_costs (action, provider, credits, description, created_at)
             VALUES (?, ?, ?, ?, NOW())",
            [$action, $provider, $creditCost, $desc]
        );
    }
}
echo "   ✅ " . count($costs) . " Credit-Kosten eingetragen\n";

// ─── 7. Feature Flags ──────────────────────────────────
echo "7️⃣  Feature Flags erstellen...\n";

$flags = [
    ['community_feed', true, 'Community Feed aktiv'],
    ['ki_coach', true, 'KI-Coach Chat aktiv'],
    ['onboarding_flow', true, 'Onboarding-Flow aktiv'],
    ['video_courses', false, 'Video-Kurse (Phase 2)'],
    ['webinars', false, 'Webinare (Phase 2)'],
    ['voice_clone', false, 'Voice Cloning (Phase 2)'],
    ['gamification', false, 'Gamification (Phase 2)'],
    ['contentflow', false, 'ContentFlow (Phase 2)'],
    ['smart_crm', false, 'SmartCRM (Phase 2)'],
    ['buddy_system', false, 'Buddy-System (Phase 3)'],
];

foreach ($flags as [$flag, $enabled, $desc]) {
    $existing = $db->queryOne("SELECT id FROM feature_flags WHERE flag_key = ?", [$flag]);

    if (!$existing) {
        $db->insert(
            "INSERT INTO feature_flags (flag_key, enabled, description, created_at)
             VALUES (?, ?, ?, NOW())",
            [$flag, $enabled ? 1 : 0, $desc]
        );
    }
}
echo "   ✅ " . count($flags) . " Feature Flags gesetzt\n";

// ─── Zusammenfassung ────────────────────────────────────
echo "\n" . str_repeat('─', 50) . "\n";
echo "✅ Seed abgeschlossen!\n\n";
echo "📊 Zusammenfassung:\n";

$userCount = $db->queryOne("SELECT COUNT(*) as cnt FROM users");
$tenantCount = $db->queryOne("SELECT COUNT(*) as cnt FROM tenants");
$webappCount = $db->queryOne("SELECT COUNT(*) as cnt FROM webapps");
$agentCount = $db->queryOne("SELECT COUNT(*) as cnt FROM ai_agents");

echo "   Tenants:  {$tenantCount->cnt}\n";
echo "   WebApps:  {$webappCount->cnt}\n";
echo "   Users:    {$userCount->cnt}\n";
echo "   Agents:   {$agentCount->cnt}\n";
echo "\n🌐 Login: https://app.glulando.de\n";
echo "📧 Email: $adminEmail\n";
echo "🔑 Pass:  " . ($existingAdmin ? '(bereits gesetzt)' : $adminPassword) . "\n";
