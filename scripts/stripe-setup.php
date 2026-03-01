<?php
/**
 * glulando.de — Stripe Setup v2
 * 
 * Erstellt Stripe Products + Prices für:
 * 1. B2B Abo-Pläne (recurring monthly + yearly)
 * 2. B2C Credit-Pakete (one-time)
 * 
 * Aktualisiert stripe_price_id in subscription_plans + credit_packages.
 *
 * ⚠️ EINMALIG AUSFÜHREN nach dem Stripe-Account Setup!
 * Aufruf: php scripts/stripe-setup.php
 */

$baseDir = dirname(__DIR__);
$autoload = $baseDir . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    echo "❌ vendor/autoload.php nicht gefunden\n → 'composer install' ausführen.\n";
    exit(1);
}
require_once $autoload;

// .env laden
$envFile = $baseDir . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (!str_starts_with(trim($line), '#') && str_contains($line, '=')) putenv(trim($line));
    }
}

$stripeKey = getenv('STRIPE_SECRET_KEY');
if (empty($stripeKey)) {
    echo "❌ STRIPE_SECRET_KEY nicht gesetzt!\n → .env: STRIPE_SECRET_KEY=sk_...\n";
    exit(1);
}

$isTest = str_starts_with($stripeKey, 'sk_test_');
echo "═══════════════════════════════════════════\n";
echo "  Stripe Setup v2 — glulando.de\n";
echo "  Modus: " . ($isTest ? "🧪 TEST" : "🟢 LIVE") . "\n";
echo "═══════════════════════════════════════════\n\n";

use Glulando\Core\Database;
$db = Database::getInstance();

$created = 0;
$skipped = 0;
$errors  = 0;

// ═══════════════════════════════════════════════════
// TEIL 1: B2B ABO-PLÄNE (recurring)
// ═══════════════════════════════════════════════════
echo "──── B2B Abo-Pläne (Subscriptions) ────\n\n";

$plans = $db->query(
    "SELECT * FROM subscription_plans WHERE target_audience = 'b2b' AND active = 1 AND is_custom_pricing = 0 ORDER BY sort_order"
);

if (empty($plans)) {
    echo "⚠️  Keine B2B-Pläne in subscription_plans gefunden.\n\n";
} else {
    foreach ($plans as $plan) {
        echo "─── Plan: {$plan->name} (€{$plan->price_monthly_eur}/Mo, {$plan->member_limit} Member) ───\n";

        // Skip wenn bereits konfiguriert
        if (!empty($plan->stripe_price_id_monthly) && !empty($plan->stripe_price_id_yearly)) {
            echo "  ⏭️  Bereits konfiguriert\n";
            echo "     Monthly: {$plan->stripe_price_id_monthly}\n";
            echo "     Yearly:  {$plan->stripe_price_id_yearly}\n\n";
            $skipped++;
            continue;
        }

        // 1. Product erstellen
        echo "  → Product erstellen...\n";
        $product = stripePost('/products', [
            'name'        => "glulando {$plan->name}",
            'description' => "glulando {$plan->name} — bis zu {$plan->member_limit} Mitglieder, {$plan->credits_included_monthly} Credits/Monat",
            'metadata[plan_key]'     => $plan->plan_key,
            'metadata[member_limit]' => $plan->member_limit,
            'metadata[type]'         => 'b2b_subscription',
        ], $stripeKey);

        if (!isset($product['id'])) {
            echo "  ❌ Product-Fehler: " . ($product['error']['message'] ?? 'Unbekannt') . "\n\n";
            $errors++;
            continue;
        }
        echo "  ✅ Product: {$product['id']}\n";

        // 2. Monthly Price (recurring)
        $monthlyPriceId = $plan->stripe_price_id_monthly;
        if (empty($monthlyPriceId)) {
            echo "  → Monthly Price erstellen (€{$plan->price_monthly_eur}/Mo)...\n";
            $monthlyPrice = stripePost('/prices', [
                'product'                    => $product['id'],
                'unit_amount'                => (int) round($plan->price_monthly_eur * 100),
                'currency'                   => 'eur',
                'recurring[interval]'        => 'month',
                'recurring[interval_count]'  => 1,
                'metadata[plan_key]'         => $plan->plan_key,
                'metadata[billing]'          => 'monthly',
            ], $stripeKey);

            if (!isset($monthlyPrice['id'])) {
                echo "  ❌ Monthly Price Fehler: " . ($monthlyPrice['error']['message'] ?? 'Unbekannt') . "\n\n";
                $errors++;
                continue;
            }
            $monthlyPriceId = $monthlyPrice['id'];
            echo "  ✅ Monthly: {$monthlyPriceId}\n";
            $created++;
        }

        // 3. Yearly Price (recurring, 2 Monate gratis)
        $yearlyPriceId = $plan->stripe_price_id_yearly;
        if (empty($yearlyPriceId) && $plan->price_yearly_eur > 0) {
            echo "  → Yearly Price erstellen (€{$plan->price_yearly_eur}/Jahr)...\n";
            $yearlyPrice = stripePost('/prices', [
                'product'                    => $product['id'],
                'unit_amount'                => (int) round($plan->price_yearly_eur * 100),
                'currency'                   => 'eur',
                'recurring[interval]'        => 'year',
                'recurring[interval_count]'  => 1,
                'metadata[plan_key]'         => $plan->plan_key,
                'metadata[billing]'          => 'yearly',
            ], $stripeKey);

            if (!isset($yearlyPrice['id'])) {
                echo "  ❌ Yearly Price Fehler: " . ($yearlyPrice['error']['message'] ?? 'Unbekannt') . "\n\n";
                $errors++;
                continue;
            }
            $yearlyPriceId = $yearlyPrice['id'];
            echo "  ✅ Yearly: {$yearlyPriceId}\n";
            $created++;
        }

        // 4. DB aktualisieren
        $db->execute(
            "UPDATE subscription_plans SET stripe_price_id_monthly = ?, stripe_price_id_yearly = ? WHERE id = ?",
            [$monthlyPriceId, $yearlyPriceId, $plan->id]
        );
        echo "  ✅ DB aktualisiert\n\n";
    }
}

// ═══════════════════════════════════════════════════
// TEIL 2: B2C MEMBER-ABO (recurring)
// ═══════════════════════════════════════════════════
echo "──── B2C Mitglieder-Abo ────\n\n";

$memberPlan = $db->queryOne(
    "SELECT * FROM subscription_plans WHERE plan_key = 'b2c_member' AND active = 1"
);

if ($memberPlan && empty($memberPlan->stripe_price_id_monthly)) {
    echo "─── Mitgliedschaft (€{$memberPlan->price_monthly_eur}/Mo) ───\n";

    $product = stripePost('/products', [
        'name'        => 'glulando Mitgliedschaft',
        'description' => 'Community-Mitgliedschaft mit KI-Coach, Kursen und Credits',
        'metadata[plan_key]' => 'b2c_member',
        'metadata[type]'     => 'b2c_subscription',
    ], $stripeKey);

    if (isset($product['id'])) {
        echo "  ✅ Product: {$product['id']}\n";

        // Monthly
        $monthlyPrice = stripePost('/prices', [
            'product'                   => $product['id'],
            'unit_amount'               => (int) round($memberPlan->price_monthly_eur * 100),
            'currency'                  => 'eur',
            'recurring[interval]'       => 'month',
            'recurring[interval_count]' => 1,
        ], $stripeKey);

        if (isset($monthlyPrice['id'])) {
            echo "  ✅ Monthly: {$monthlyPrice['id']}\n";

            // Yearly
            $yearlyPriceId = null;
            if ($memberPlan->price_yearly_eur > 0) {
                $yearlyPrice = stripePost('/prices', [
                    'product'                   => $product['id'],
                    'unit_amount'               => (int) round($memberPlan->price_yearly_eur * 100),
                    'currency'                  => 'eur',
                    'recurring[interval]'       => 'year',
                    'recurring[interval_count]' => 1,
                ], $stripeKey);
                if (isset($yearlyPrice['id'])) {
                    $yearlyPriceId = $yearlyPrice['id'];
                    echo "  ✅ Yearly: {$yearlyPriceId}\n";
                }
            }

            $db->execute(
                "UPDATE subscription_plans SET stripe_price_id_monthly = ?, stripe_price_id_yearly = ? WHERE id = ?",
                [$monthlyPrice['id'], $yearlyPriceId, $memberPlan->id]
            );
            echo "  ✅ DB aktualisiert\n\n";
            $created++;
        }
    }
} elseif ($memberPlan) {
    echo "  ⏭️  Bereits konfiguriert: {$memberPlan->stripe_price_id_monthly}\n\n";
    $skipped++;
} else {
    echo "  ⚠️  Kein b2c_member Plan in subscription_plans\n\n";
}

// ═══════════════════════════════════════════════════
// TEIL 3: CREDIT-PAKETE (one-time)
// ═══════════════════════════════════════════════════
echo "──── Credit-Pakete (Einmalkauf) ────\n\n";

$packages = $db->query("SELECT * FROM credit_packages WHERE active = 1 ORDER BY sort_order");

if (empty($packages)) {
    echo "  ⚠️  Keine aktiven Credit-Pakete.\n\n";
} else {
    foreach ($packages as $pkg) {
        echo "─── {$pkg->name}: {$pkg->credits} Credits (€{$pkg->price_eur}) ───\n";

        if (!empty($pkg->stripe_price_id)) {
            echo "  ⏭️  Bereits: {$pkg->stripe_price_id}\n\n";
            $skipped++;
            continue;
        }

        $product = stripePost('/products', [
            'name'        => "glulando {$pkg->credits} Credits",
            'description' => "{$pkg->credits} Credits für dein glulando-Konto",
            'metadata[package_id]' => $pkg->id,
            'metadata[credits]'    => $pkg->credits,
            'metadata[type]'       => 'credit_package',
        ], $stripeKey);

        if (!isset($product['id'])) {
            echo "  ❌ Fehler: " . ($product['error']['message'] ?? 'Unbekannt') . "\n\n";
            $errors++;
            continue;
        }

        $price = stripePost('/prices', [
            'product'     => $product['id'],
            'unit_amount' => (int) round($pkg->price_eur * 100),
            'currency'    => 'eur',
        ], $stripeKey);

        if (!isset($price['id'])) {
            echo "  ❌ Fehler: " . ($price['error']['message'] ?? 'Unbekannt') . "\n\n";
            $errors++;
            continue;
        }

        $db->execute("UPDATE credit_packages SET stripe_price_id = ? WHERE id = ?", [$price['id'], $pkg->id]);
        echo "  ✅ {$price['id']}\n\n";
        $created++;
    }
}

// ═══════════════════════════════════════════════════
// ERGEBNIS
// ═══════════════════════════════════════════════════
echo "═══════════════════════════════════════════\n";
echo "  ERGEBNIS\n";
echo "═══════════════════════════════════════════\n";
echo "  Erstellt:     {$created}\n";
echo "  Übersprungen: {$skipped}\n";
echo "  Fehler:       {$errors}\n\n";

// Webhook-Anleitung
echo "═══════════════════════════════════════════\n";
echo "  NÄCHSTER SCHRITT: Webhook einrichten\n";
echo "═══════════════════════════════════════════\n";
echo "  1. https://dashboard.stripe.com/webhooks\n";
echo "  2. '+ Endpoint hinzufügen'\n";
echo "  3. URL: https://glulando.de/api/v1/webhooks/stripe\n";
echo "  4. Events auswählen:\n";
echo "     ✓ checkout.session.completed\n";
echo "     ✓ customer.subscription.updated\n";
echo "     ✓ customer.subscription.deleted\n";
echo "     ✓ invoice.payment_succeeded\n";
echo "     ✓ invoice.payment_failed\n";
echo "  5. Webhook Secret kopieren (whsec_...)\n";
echo "  6. .env: STRIPE_WEBHOOK_SECRET=whsec_...\n\n";

// Customer Portal konfigurieren
echo "═══════════════════════════════════════════\n";
echo "  OPTIONAL: Customer Portal\n";
echo "═══════════════════════════════════════════\n";
echo "  1. https://dashboard.stripe.com/settings/billing/portal\n";
echo "  2. 'Allow customers to switch plans' aktivieren\n";
echo "  3. Alle B2B-Pläne als Optionen hinzufügen\n";
echo "  4. 'Allow customers to cancel' aktivieren\n\n";

// Verifizierung
echo "═══════════════════════════════════════════\n";
echo "  VERIFIZIERUNG\n";
echo "═══════════════════════════════════════════\n\n";

echo "  B2B Abo-Pläne:\n";
$verifyPlans = $db->query("SELECT * FROM subscription_plans WHERE target_audience = 'b2b' ORDER BY sort_order");
foreach ($verifyPlans as $v) {
    $mStatus = !empty($v->stripe_price_id_monthly) ? "✅" : "❌";
    $yStatus = !empty($v->stripe_price_id_yearly)  ? "✅" : "❌";
    echo "  [{$v->plan_key}] {$v->name} — Monthly: {$mStatus}  Yearly: {$yStatus}\n";
}

echo "\n  B2C Member:\n";
$verifyMember = $db->queryOne("SELECT * FROM subscription_plans WHERE plan_key = 'b2c_member'");
if ($verifyMember) {
    $mStatus = !empty($verifyMember->stripe_price_id_monthly) ? "✅" : "❌";
    echo "  [b2c_member] Mitgliedschaft — Monthly: {$mStatus}\n";
}

echo "\n  Credit-Pakete:\n";
$verifyPkgs = $db->query("SELECT * FROM credit_packages ORDER BY sort_order");
foreach ($verifyPkgs as $v) {
    $status = !empty($v->stripe_price_id) ? "✅ {$v->stripe_price_id}" : "❌ Fehlt";
    echo "  [{$v->id}] {$v->name} ({$v->credits} Credits) — {$status}\n";
}
echo "\n";

// ─── Stripe API Helper ──────────────────────────────
function stripePost(string $endpoint, array $data, string $key): array
{
    $ch = curl_init("https://api.stripe.com/v1{$endpoint}");
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($data),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$key}"],
        CURLOPT_TIMEOUT        => 30,
    ]);
    $body = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);
    if ($error) return ['error' => ['message' => "cURL: {$error}"]];
    return json_decode($body, true) ?? [];
}