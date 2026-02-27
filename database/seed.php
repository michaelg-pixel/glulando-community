<?php
/**
 * glulando.de — Database Seeder
 * Erstellt SuperAdmin, Platform-Tenant und Demo-WebApp
 * 
 * Angepasst an die echten DB-Schemas.
 * Usage: php database/seed.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

if (file_exists(__DIR__ . '/../.env')) {
    $lines = file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) putenv(trim($line));
    }
}

use Glulando\Core\Database;

$db = Database::getInstance();

echo "🚀 glulando.de — Database Seeder\n";
echo str_repeat('─', 50) . "\n\n";

// ─── 1. Platform-Tenant ─────────────────────────────────
echo "1️⃣  Platform-Tenant...\n";

$existingTenant = $db->queryOne("SELECT id FROM tenants WHERE subdomain = 'platform'");

if (!$existingTenant) {
    $tenantId = $db->insert(
        "INSERT INTO tenants (name, subdomain, plan, plan_billing, status, primary_color, created_at)
         VALUES ('glulando Platform', 'platform', 'enterprise', 'lifetime', 'active', '#1E40AF', NOW())"
    );
    echo "   ✅ Tenant erstellt (ID: $tenantId)\n";
} else {
    $tenantId = $existingTenant->id;
    echo "   ⏭️  Existiert (ID: $tenantId)\n";
}

// ─── 2. Platform-WebApp ─────────────────────────────────
echo "2️⃣  Platform-WebApp...\n";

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
    echo "   ⏭️  Existiert (ID: $webappId)\n";
}

// ─── 3. SuperAdmin User ─────────────────────────────────
echo "3️⃣  SuperAdmin...\n";

$adminEmail = getenv('ADMIN_EMAIL') ?: 'admin@glulando.de';
$adminPassword = getenv('ADMIN_PASSWORD') ?: 'Glulando2026!';
$adminName = getenv('ADMIN_NAME') ?: 'Michael';

$existingAdmin = $db->queryOne(
    "SELECT id FROM users WHERE email = ? AND tenant_id = ?",
    [$adminEmail, $tenantId]
);

if (!$existingAdmin) {
    $hashedPassword = password_hash($adminPassword, PASSWORD_ARGON2ID, [
        'memory_cost' => 65536, 'time_cost' => 4, 'threads' => 3,
    ]);

    $adminId = $db->insert(
        "INSERT INTO users (tenant_id, email, password, name, role, access_level, created_at)
         VALUES (?, ?, ?, ?, 'superadmin', 'premium', NOW())",
        [$tenantId, $adminEmail, $hashedPassword, $adminName]
    );

    $db->execute("UPDATE tenants SET owner_user_id = ? WHERE id = ?", [$adminId, $tenantId]);

    // Intent-Profil
    $db->insert(
        "INSERT INTO user_intent_profiles (user_id, intent, experience_level, detected_via) 
         VALUES (?, 'business_builder', 'advanced', 'seed')",
        [$adminId]
    );

    // Credits (1000 für SuperAdmin)
    $db->insert(
        "INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used)
         VALUES (?, ?, 1000, 0, 0)",
        [$adminId, $webappId]
    );

    $db->insert(
        "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, balance_after, created_at)
         VALUES (?, ?, 1000, 'launch_bonus', 'SuperAdmin Seed Credits', 1000, NOW())",
        [$adminId, $webappId]
    );

    echo "   ✅ SuperAdmin erstellt (ID: $adminId)\n";
    echo "   📧 Email: $adminEmail\n";
    echo "   🔑 Passwort: $adminPassword\n";
    echo "   ⚠️  PASSWORT NACH ERSTEM LOGIN ÄNDERN!\n";
} else {
    $adminId = $existingAdmin->id;
    echo "   ⏭️  Existiert (ID: $adminId)\n";
}

// ─── 4. KI-Agents ───────────────────────────────────────
echo "4️⃣  KI-Agents...\n";

$agents = [
    [
        'key'    => 'coach',
        'name'   => 'KI Business Coach',
        'persona'=> 'Erfahrener Business-Coach, motivierend, konkret, umsetzbare Tipps',
        'prompt' => 'Du bist ein erfahrener Business-Coach auf der glulando-Plattform. Du hilfst Online-Unternehmern, Coaches und Trainern beim Aufbau ihres Online-Business. Du bist motivierend, konkret und lieferst umsetzbare Tipps. Du sprichst Deutsch und duzt den User.',
    ],
    [
        'key'    => 'onboarding',
        'name'   => 'Onboarding-Assistent',
        'persona'=> 'Freundlicher Willkommens-Guide, stellt max 3 Fragen, liefert Startplan',
        'prompt' => 'Du bist der Willkommens-Assistent auf glulando. Dein Ziel: In maximal 3 Fragen verstehen, was der User erreichen will, und einen konkreten 7-Tage-Startplan erstellen. Sei freundlich, direkt und liefere in den ersten 15 Minuten einen messbaren Mehrwert.',
    ],
    [
        'key'    => 'support',
        'name'   => 'Support-Agent',
        'persona'=> 'Technischer Support, klar, Schritt-für-Schritt, eskaliert wenn nötig',
        'prompt' => 'Du bist der technische Support auf glulando. Du hilfst bei Fragen zur Plattform, zu Features und technischen Problemen. Antworte klar und mit Schritt-für-Schritt-Anleitungen. Eskaliere an den menschlichen Support wenn du nicht weiterhelfen kannst.',
    ],
    [
        'key'    => 'sales',
        'name'   => 'Sales-Agent',
        'persona'=> 'Conversion-Experte, AIDA/PAS/BAB, liefert fertige Texte',
        'prompt' => 'Du bist ein Conversion-Experte auf glulando. Du hilfst beim Erstellen von Salestext, Landingpages, E-Mail-Sequenzen und Verkaufsstrategien. Du denkst in Conversions, kennst die gängigen Frameworks (AIDA, PAS, BAB) und lieferst fertige Texte.',
    ],
];

foreach ($agents as $a) {
    $existing = $db->queryOne(
        "SELECT id FROM ai_agents WHERE webapp_id = ? AND agent_key = ?",
        [$webappId, $a['key']]
    );

    if (!$existing) {
        $db->insert(
            "INSERT INTO ai_agents (webapp_id, agent_key, name, persona, system_prompt, model, active)
             VALUES (?, ?, ?, ?, ?, 'gemini-2.0-flash', 1)",
            [$webappId, $a['key'], $a['name'], $a['persona'], $a['prompt']]
        );
        echo "   ✅ Agent '{$a['key']}'\n";
    } else {
        echo "   ⏭️  Agent '{$a['key']}' existiert\n";
    }
}

// ─── 5. Platform Settings ───────────────────────────────
echo "5️⃣  Platform-Settings...\n";

$settings = [
    ['signup_credits',     '10'],
    ['default_provider',   'gemini'],
    ['default_model',      'gemini-2.0-flash'],
    ['credit_price_eur',   '0.09'],
    ['min_credits_purchase','50'],
    ['platform_version',   '1.0.0'],
    ['maintenance_mode',   'false'],
];

foreach ($settings as [$key, $value]) {
    $existing = $db->queryOne("SELECT id FROM platform_settings WHERE `key` = ?", [$key]);
    if (!$existing) {
        $db->insert(
            "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?)",
            [$key, $value]
        );
        echo "   ✅ $key = $value\n";
    } else {
        echo "   ⏭️  $key existiert\n";
    }
}

// ─── 6. Credit-Kosten ──────────────────────────────────
echo "6️⃣  Credit-Kosten...\n";

$costs = [
    ['chat_message',      'chat',     1, 'Chat-Nachricht (Standard)',     'gemini,openai,claude'],
    ['chat_message_pro',  'chat',     3, 'Chat-Nachricht (Claude/GPT-4)', 'claude,openai'],
    ['image_generate',    'media',    2, 'Bild generieren',               'dalle,fal'],
    ['voice_tts',         'media',    3, 'Voice TTS',                     'elevenlabs,openai_tts'],
    ['video_analyze',     'media',    3, 'Video-Analyse',                 'gemini'],
    ['transcription',     'media',    2, 'Transkription',                 'whisper'],
    ['niche_analysis',    'business', 2, 'Nischen-Analyse',               'gemini'],
    ['salespage',         'business', 2, 'Salespage generieren',          'gemini,claude'],
    ['email_sequence',    'business', 2, 'E-Mail-Sequenz generieren',     'gemini'],
    ['content_ideas',     'business', 1, '5 Content-Ideen',               'gemini'],
    ['landing_page',      'business', 2, 'Landingpage generieren',        'gemini,claude'],
    ['vsl_script',        'business', 2, 'VSL-Skript generieren',         'gemini,claude'],
];

foreach ($costs as [$featureKey, $category, $credits, $desc, $providers]) {
    $existing = $db->queryOne(
        "SELECT feature_key FROM credit_costs WHERE feature_key = ?",
        [$featureKey]
    );
    if (!$existing) {
        $db->insert(
            "INSERT INTO credit_costs (feature_key, category, credits_required, description, api_providers, active)
             VALUES (?, ?, ?, ?, ?, 1)",
            [$featureKey, $category, $credits, $desc, $providers]
        );
    }
}
echo "   ✅ " . count($costs) . " Credit-Kosten eingetragen\n";

// ─── 7. Feature Flags ──────────────────────────────────
echo "7️⃣  Feature Flags...\n";

$flags = [
    ['community_feed', true],
    ['ki_coach',       true],
    ['onboarding_flow',true],
    ['video_courses',  false],
    ['webinars',       false],
    ['voice_clone',    false],
    ['gamification',   false],
    ['contentflow',    false],
    ['smart_crm',      false],
    ['buddy_system',   false],
];

foreach ($flags as [$feature, $enabled]) {
    $existing = $db->queryOne(
        "SELECT id FROM feature_flags WHERE webapp_id = ? AND feature = ?",
        [$webappId, $feature]
    );
    if (!$existing) {
        $db->insert(
            "INSERT INTO feature_flags (webapp_id, feature, enabled) VALUES (?, ?, ?)",
            [$webappId, $feature, $enabled ? 1 : 0]
        );
    }
}
echo "   ✅ " . count($flags) . " Feature Flags gesetzt\n";

// ─── Zusammenfassung ────────────────────────────────────
echo "\n" . str_repeat('─', 50) . "\n";
echo "✅ Seed abgeschlossen!\n\n";

$counts = [
    'Tenants'  => $db->queryOne("SELECT COUNT(*) as c FROM tenants")->c,
    'WebApps'  => $db->queryOne("SELECT COUNT(*) as c FROM webapps")->c,
    'Users'    => $db->queryOne("SELECT COUNT(*) as c FROM users")->c,
    'Agents'   => $db->queryOne("SELECT COUNT(*) as c FROM ai_agents")->c,
    'Settings' => $db->queryOne("SELECT COUNT(*) as c FROM platform_settings")->c,
    'Flags'    => $db->queryOne("SELECT COUNT(*) as c FROM feature_flags")->c,
];

foreach ($counts as $label => $cnt) {
    echo "   $label: $cnt\n";
}

echo "\n🌐 Login: https://app.glulando.de\n";
echo "📧 Email: $adminEmail\n";
