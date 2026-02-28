<?php
/**
 * glulando.de — Stripe Product Setup
 * Erstellt Stripe Products + Prices für alle Credit-Pakete
 * und aktualisiert stripe_price_id in der Datenbank.
 *
 * ⚠️ EINMALIG AUSFÜHREN nach dem Stripe-Account Setup!
 *
 * Aufruf: php scripts/stripe-setup.php
 * (aus dem Repo-Root /home/glulando/htdocs/glulando.de/)
 *
 * Voraussetzungen:
 *   1. STRIPE_SECRET_KEY in .env eingetragen
 *   2. credit_packages in DB vorhanden (seed.php)
 */

$baseDir = dirname(__DIR__);
$autoload = $baseDir . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    echo "❌ vendor/autoload.php nicht gefunden in {$baseDir}\n";
    echo "   → Zuerst 'composer install' ausführen.\n";
    exit(1);
}
require_once $autoload;

// .env laden
$envFile = $baseDir . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) {
            putenv(trim($line));
        }
    }
}

$stripeKey = getenv('STRIPE_SECRET_KEY');
if (empty($stripeKey)) {
    echo "❌ STRIPE_SECRET_KEY nicht gesetzt!\n";
    echo "   → Trage deinen Stripe Secret Key in die .env ein.\n";
    echo "   → Dashboard: https://dashboard.stripe.com/apikeys\n";
    exit(1);
}

$isTest = str_starts_with($stripeKey, 'sk_test_');
echo "═══ Stripe Setup für glulando ═══\n";
echo "Modus: " . ($isTest ? "🧪 TEST" : "🟢 LIVE") . "\n\n";

// DB-Verbindung
use Glulando\Core\Database;
$db = Database::getInstance();

// Alle aktiven Pakete laden
$packages = $db->query("SELECT * FROM credit_packages WHERE active = 1 ORDER BY sort_order");

if (empty($packages)) {
    echo "❌ Keine aktiven Credit-Pakete in der Datenbank gefunden.\n";
    echo "   → Zuerst seed.php ausführen.\n";
    exit(1);
}

echo "Gefundene Pakete: " . count($packages) . "\n\n";

$created  = 0;
$skipped  = 0;
$errors   = 0;

foreach ($packages as $pkg) {
    echo "─── Paket: {$pkg->name} ({$pkg->credits} Credits, {$pkg->price_eur}€) ───\n";

    // Bereits Stripe Price ID vorhanden?
    if (!empty($pkg->stripe_price_id)) {
        echo "  ⏭️  Bereits konfiguriert: {$pkg->stripe_price_id}\n\n";
        $skipped++;
        continue;
    }

    // 1. Product erstellen
    echo "  → Stripe Product erstellen...\n";
    $product = stripePost('/products', [
        'name'        => "{$pkg->credits} Credits — {$pkg->name}",
        'description' => "{$pkg->credits} Credits für dein glulando-Konto",
        'metadata[package_id]' => $pkg->id,
        'metadata[credits]'    => $pkg->credits,
    ], $stripeKey);

    if (!isset($product['id'])) {
        $error = $product['error']['message'] ?? 'Unbekannt';
        echo "  ❌ Product-Fehler: {$error}\n\n";
        $errors++;
        continue;
    }
    echo "  ✅ Product: {$product['id']}\n";

    // 2. Price erstellen (einmaliger Kauf, EUR)
    echo "  → Stripe Price erstellen...\n";
    $amountCents = (int) round($pkg->price_eur * 100);

    $price = stripePost('/prices', [
        'product'     => $product['id'],
        'unit_amount' => $amountCents,
        'currency'    => 'eur',
    ], $stripeKey);

    if (!isset($price['id'])) {
        $error = $price['error']['message'] ?? 'Unbekannt';
        echo "  ❌ Price-Fehler: {$error}\n\n";
        $errors++;
        continue;
    }
    echo "  ✅ Price: {$price['id']}\n";

    // 3. DB aktualisieren
    $db->execute(
        "UPDATE credit_packages SET stripe_price_id = ? WHERE id = ?",
        [$price['id'], $pkg->id]
    );
    echo "  ✅ DB aktualisiert: stripe_price_id = {$price['id']}\n\n";
    $created++;
}

echo "═══ ERGEBNIS ═══\n";
echo "  Erstellt: {$created}\n";
echo "  Übersprungen: {$skipped}\n";
echo "  Fehler: {$errors}\n\n";

// Webhook-Hinweis
echo "═══ NÄCHSTER SCHRITT: Webhook einrichten ═══\n";
echo "  1. Öffne: https://dashboard.stripe.com/webhooks\n";
echo "  2. Klicke: '+ Endpoint hinzufügen'\n";
echo "  3. URL: https://glulando.de/api/webhooks/stripe\n";
echo "  4. Events: checkout.session.completed\n";
echo "  5. Kopiere den Webhook Signing Secret (whsec_...)\n";
echo "  6. Trage ein in .env: STRIPE_WEBHOOK_SECRET=whsec_...\n\n";

// Verifizierung
echo "═══ VERIFIZIERUNG ═══\n";
$verify = $db->query("SELECT id, name, credits, price_eur, stripe_price_id FROM credit_packages ORDER BY sort_order");
foreach ($verify as $v) {
    $status = !empty($v->stripe_price_id) ? "✅ {$v->stripe_price_id}" : "⚠️  Noch nicht verknüpft";
    echo "  [{$v->id}] {$v->name} ({$v->credits} Credits, {$v->price_eur}€) — {$status}\n";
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

    if ($error) {
        return ['error' => ['message' => "cURL: {$error}"]];
    }

    return json_decode($body, true) ?? [];
}
