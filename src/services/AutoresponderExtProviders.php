<?php
/**
 * AutoresponderExtProviders v1.0
 * Erweitert AutoresponderService um: Quentn, CleverReach, Mailgun, rapidmail
 * Wird in AutoresponderService als Fallback aufgerufen.
 */

namespace Glulando\Services;

class AutoresponderExtProviders
{
    // ── QUENTN ──────────────────────────────────────
    public static function subscribeQuentn(string $apiKey, string $apiUrl, string $listId, string $email, string $first, string $last): bool
    {
        $base = rtrim($apiUrl ?: 'https://app.quentn.com', '/');
        $data = ['mail' => $email, 'first_name' => $first, 'family_name' => $last];
        $r = self::http('POST', "{$base}/public/api/v1/contacts", $data,
            ['Authorization: Bearer ' . $apiKey, 'Content-Type: application/json']);
        if ($r['code'] < 200 || $r['code'] >= 300) return false;
        $contactId = json_decode($r['body'], true)['id'] ?? null;
        if ($contactId && $listId) {
            self::http('POST', "{$base}/public/api/v1/terms/{$listId}/contacts/{$contactId}", [],
                ['Authorization: Bearer ' . $apiKey, 'Content-Type: application/json']);
        }
        return true;
    }

    public static function testQuentn(string $apiKey, string $apiUrl): array
    {
        $base = rtrim($apiUrl ?: 'https://app.quentn.com', '/');
        $r = self::http('GET', "{$base}/public/api/v1/terms?limit=1", [], ['Authorization: Bearer ' . $apiKey]);
        return ['success' => $r['code'] === 200, 'message' => $r['code'] === 200 ? 'Quentn verbunden &#x2705;' : "HTTP {$r['code']}"];
    }

    // ── CLEVERREACH ─────────────────────────────────
    public static function subscribeCleverReach(string $apiKey, string $listId, string $email, string $first, string $last): bool
    {
        $data = ['email' => $email, 'activated' => time(), 'registered' => time(),
            'global_attributes' => ['firstname' => $first, 'lastname' => $last]];
        $r = self::http('POST', "https://rest.cleverreach.com/v3/groups/{$listId}/receivers", $data,
            ['Authorization: Bearer ' . $apiKey, 'Content-Type: application/json']);
        return in_array($r['code'], [200, 201]);
    }

    public static function testCleverReach(string $apiKey): array
    {
        $r = self::http('GET', 'https://rest.cleverreach.com/v3/groups?limit=1', [], ['Authorization: Bearer ' . $apiKey]);
        return ['success' => $r['code'] === 200, 'message' => $r['code'] === 200 ? 'CleverReach verbunden &#x2705;' : "HTTP {$r['code']}"];
    }

    // ── MAILGUN ─────────────────────────────────────
    public static function subscribeMailgun(string $apiKey, string $domain, string $listAddr, string $email, string $first, string $last): bool
    {
        $list = $listAddr ?: "members@{$domain}";
        $ch = curl_init("https://api.eu.mailgun.net/v3/lists/{$list}/members");
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'address' => $email, 'name' => trim("{$first} {$last}"), 'subscribed' => 'yes', 'upsert' => 'yes',
            ]),
            CURLOPT_USERPWD => "api:{$apiKey}",
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return $code === 200;
    }

    public static function testMailgun(string $apiKey, string $domain): array
    {
        $ch = curl_init("https://api.eu.mailgun.net/v3/{$domain}");
        curl_setopt_array($ch, [CURLOPT_USERPWD => "api:{$apiKey}", CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return ['success' => $code === 200, 'message' => $code === 200 ? 'Mailgun verbunden &#x2705;' : "HTTP {$code}"];
    }

    // ── RAPIDMAIL ───────────────────────────────────
    public static function subscribeRapidmail(string $apiKey, string $apiSecret, string $listId, string $email, string $first, string $last): bool
    {
        $data = ['recipientlist_id' => (int)$listId, 'email' => $email, 'firstname' => $first, 'lastname' => $last, 'status' => 'active'];
        $ch = curl_init('https://apiv3.rapidmail.de/recipients');
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_USERPWD => "{$apiKey}:{$apiSecret}",
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return in_array($code, [200, 201]);
    }

    public static function testRapidmail(string $apiKey, string $apiSecret): array
    {
        $ch = curl_init('https://apiv3.rapidmail.de/recipientlists?_limit=1');
        curl_setopt_array($ch, [CURLOPT_USERPWD => "{$apiKey}:{$apiSecret}", CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return ['success' => $code === 200, 'message' => $code === 200 ? 'rapidmail verbunden &#x2705;' : "HTTP {$code}"];
    }

    // ── HTTP Helper ─────────────────────────────────
    private static function http(string $method, string $url, array $data = [], array $headers = []): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $headers]);
        if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data)); }
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return ['code' => $code, 'body' => $body];
    }
}
