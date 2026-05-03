<?php
/**
 * glulando.de Lite — Cloudflare Turnstile Verifier v1.0
 * 03.05.2026 — Bot-Schutz via Cloudflare Turnstile (DSGVO-konform, kostenlos).
 *
 * Setup:
 *   1) Cloudflare-Dashboard -> Turnstile -> "Add site"
 *      Domain: *.glulando.de   Mode: Managed
 *   2) Site-Key + Secret-Key kopieren
 *   3) In .env eintragen:
 *      TURNSTILE_SITE_KEY=0x4...
 *      TURNSTILE_SECRET_KEY=0x4...
 *
 * Verhalten:
 *   - Wenn TURNSTILE_SECRET_KEY leer ist -> Verifier ist DEAKTIVIERT (graceful fallback).
 *   - Wenn gesetzt -> Token muss valide sein, sonst 403.
 */

namespace Glulando\Services;

class TurnstileVerifier
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    private const TIMEOUT_SEC = 5;

    public static function isEnabled(): bool
    {
        $secret = getenv('TURNSTILE_SECRET_KEY');
        return !empty($secret);
    }

    public static function siteKey(): string
    {
        return (string)(getenv('TURNSTILE_SITE_KEY') ?: '');
    }

    /**
     * Verifiziert ein Turnstile-Token bei Cloudflare.
     * Rueckgabe: ['ok'=>bool, 'reason'=>?string, 'codes'=>?array]
     *
     * Wenn Verifier deaktiviert (kein Secret) -> ['ok'=>true, 'reason'=>'disabled'].
     */
    public static function verify(?string $token, ?string $remoteIp = null): array
    {
        if (!self::isEnabled()) {
            return ['ok' => true, 'reason' => 'disabled'];
        }
        if (empty($token)) {
            return ['ok' => false, 'reason' => 'missing_token'];
        }

        $secret = getenv('TURNSTILE_SECRET_KEY');
        $payload = [
            'secret'   => $secret,
            'response' => $token,
        ];
        if ($remoteIp) {
            $payload['remoteip'] = $remoteIp;
        }

        $ch = curl_init(self::VERIFY_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SEC,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response === false || $httpCode !== 200) {
            error_log("[Turnstile] Verify network error (HTTP {$httpCode}): {$err}");
            // Im Fehlerfall: User durchlassen (CF down soll nicht Signup blocken),
            // aber Vorgang loggen.
            return ['ok' => true, 'reason' => 'network_soft_pass'];
        }

        $data = json_decode($response, true);
        if (!is_array($data)) {
            return ['ok' => false, 'reason' => 'invalid_response'];
        }

        if (!empty($data['success'])) {
            return ['ok' => true, 'reason' => 'verified'];
        }

        $codes = $data['error-codes'] ?? [];
        return [
            'ok'     => false,
            'reason' => 'rejected',
            'codes'  => is_array($codes) ? $codes : [],
        ];
    }
}
