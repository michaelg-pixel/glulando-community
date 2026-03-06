<?php
/**
 * Debug: Chat API-Key + AI-Aufruf testen
 * Aufruf: php debug-chat.php
 * NACH DEM TEST LÖSCHEN!
 */

require_once __DIR__ . '/vendor/autoload.php';

// .env laden
$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) {
            [$k, $v] = explode('=', $line, 2);
            putenv(trim($k) . '=' . trim($v));
        }
    }
}

use Glulando\Core\Database;
use Glulando\Services\EncryptionService;

echo "=== GLULANDO CHAT DEBUG ===\n\n";

// 1. ENCRYPTION_KEY prüfen
$encKey = getenv('ENCRYPTION_KEY');
echo "1. ENCRYPTION_KEY gesetzt: " . ($encKey ? 'JA (' . strlen($encKey) . ' Zeichen)' : 'NEIN') . "\n";

// 2. EncryptionService testen
try {
    $enc = EncryptionService::getInstance();
    echo "2. EncryptionService: OK\n";
} catch (\Exception $e) {
    echo "2. EncryptionService FEHLER: " . $e->getMessage() . "\n";
    exit(1);
}

// 3. DB-Verbindung
$db = Database::getInstance();
echo "3. DB-Verbindung: OK\n";

// 4. Gemini-Key aus webapp_api_integrations entschlüsseln
$row = $db->queryOne(
    "SELECT wai.api_key_enc, ap.name, ap.slug 
     FROM webapp_api_integrations wai 
     JOIN api_providers ap ON ap.id = wai.provider_id 
     WHERE wai.webapp_id = 1 AND ap.slug = 'gemini' AND wai.active = 1 LIMIT 1"
);

if (!$row) {
    echo "4. Gemini-Integration: NICHT GEFUNDEN\n";
} else {
    echo "4. Gemini-Integration gefunden: {$row->name}\n";
    echo "   api_key_enc (erste 20 Zeichen): " . substr($row->api_key_enc, 0, 20) . "...\n";
    
    $decrypted = $enc->decryptSafe($row->api_key_enc);
    if ($decrypted) {
        echo "   Entschlüsselt (erste 10): " . substr($decrypted, 0, 10) . "...\n";
        echo "   Sieht aus wie API-Key: " . (str_starts_with($decrypted, 'AIza') ? 'JA' : 'NEIN (Prefix: ' . substr($decrypted, 0, 4) . ')') . "\n";
        
        // 5. Gemini API testen
        echo "\n5. Gemini API Test...\n";
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$decrypted}";
        $payload = json_encode([
            'contents' => [['parts' => [['text' => 'Sag Hallo in einem Satz.']]]],
            'generationConfig' => ['maxOutputTokens' => 50],
        ]);
        
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        
        echo "   HTTP Code: {$httpCode}\n";
        if ($curlErr) echo "   cURL Error: {$curlErr}\n";
        
        $resp = json_decode($body, true);
        if (isset($resp['candidates'][0]['content']['parts'][0]['text'])) {
            echo "   ANTWORT: " . $resp['candidates'][0]['content']['parts'][0]['text'] . "\n";
            echo "\n   ✅ GEMINI FUNKTIONIERT!\n";
        } else {
            echo "   FEHLER-RESPONSE: " . substr($body, 0, 500) . "\n";
        }
    } else {
        echo "   ❌ Entschlüsselung fehlgeschlagen!\n";
    }
}

echo "\n=== ENDE ===\n";
