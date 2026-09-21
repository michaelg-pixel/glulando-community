<?php
declare(strict_types=1);

// Zweck: Sendet Buchungs-Conversions (Schedule) serverseitig an die Meta Conversions API, nur mit Einwilligung.
// Aufruf: BookingController::bookingBook() nach erfolgreicher Buchung. Fehler werden geloggt, nie geworfen.

namespace Glulando\Services;

class MetaCapiService
{
    // Graph-API-Version. Vor dem ersten Livegang gegen die Meta-Dokumentation pruefen,
    // Meta schaltet alte Versionen nach rund zwei Jahren ab.
    private const GRAPH_VERSION = 'v21.0';
    private const TIMEOUT = 5;

    /**
     * Sendet ein Schedule-Event fuer eine Terminbuchung.
     *
     * @param object $slot   booking_slots-Zeile (meta_pixel_id, meta_capi_token_enc)
     * @param array  $booker ['email' => ..., 'name' => ..., 'phone' => ...]
     * @param array  $meta   Vom Browser: consent, event_id, fbp, fbc, event_source_url
     */
    public function sendSchedule(object $slot, array $booker, array $meta): bool
    {
        if (($meta['consent'] ?? false) !== true) {
            return false;
        }
        $pixelId = (string)($slot->meta_pixel_id ?? '');
        $tokenEnc = (string)($slot->meta_capi_token_enc ?? '');
        if (!preg_match('/^\d{5,20}$/', $pixelId) || $tokenEnc === '') {
            return false;
        }

        $token = $this->decryptToken($tokenEnc);
        if ($token === null) {
            return false;
        }

        $eventId = (string)($meta['event_id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/', $eventId)) {
            error_log('[MetaCapi] Ungueltige oder fehlende Event-ID, Event verworfen (Slot ' . (int)$slot->id . ')');
            return false;
        }

        $event = [
            'event_name'    => 'Schedule',
            'event_time'    => time(),
            'event_id'      => $eventId,
            'action_source' => 'website',
            'user_data'     => $this->buildUserData($booker, $meta),
        ];
        $sourceUrl = $this->cleanUrl($meta['event_source_url'] ?? null);
        if ($sourceUrl !== null) {
            $event['event_source_url'] = $sourceUrl;
        }

        return $this->post($pixelId, $token, [$event], (int)$slot->id);
    }

    private function decryptToken(string $tokenEnc): ?string
    {
        try {
            $token = EncryptionService::getInstance()->decrypt($tokenEnc);
        } catch (\Throwable $e) {
            error_log('[MetaCapi] Token nicht entschluesselbar: ' . $e->getMessage());
            return null;
        }
        return ($token === null || $token === '') ? null : $token;
    }

    /** Personenbezogene Werte gehen nur SHA-256-gehasht an Meta, wie von Meta vorgeschrieben. */
    private function buildUserData(array $booker, array $meta): array
    {
        $ud = [];
        $email = strtolower(trim((string)($booker['email'] ?? '')));
        if ($email !== '') {
            $ud['em'] = [hash('sha256', $email)];
        }

        $parts = preg_split('/\s+/', trim((string)($booker['name'] ?? '')), 2) ?: [];
        if (($parts[0] ?? '') !== '') {
            $ud['fn'] = [hash('sha256', mb_strtolower($parts[0], 'UTF-8'))];
        }
        if (($parts[1] ?? '') !== '') {
            $ud['ln'] = [hash('sha256', mb_strtolower($parts[1], 'UTF-8'))];
        }

        $phone = $this->normalizePhone((string)($booker['phone'] ?? ''));
        if ($phone !== '') {
            $ud['ph'] = [hash('sha256', $phone)];
        }

        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            $ud['client_ip_address'] = $ip;
        }
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($ua !== '') {
            $ud['client_user_agent'] = mb_substr($ua, 0, 500);
        }

        foreach (['fbp', 'fbc'] as $key) {
            $val = (string)($meta[$key] ?? '');
            if (preg_match('/^fb\.\d\.\d+\.[A-Za-z0-9_.-]{1,500}$/', $val)) {
                $ud[$key] = $val;
            }
        }
        return $ud;
    }

    /** Nur Ziffern, deutsche Nummern mit fuehrender 0 werden auf 49 umgestellt. */
    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '00')) {
            return substr($digits, 2);
        }
        if (str_starts_with($digits, '0')) {
            return '49' . substr($digits, 1);
        }
        return $digits;
    }

    private function cleanUrl(mixed $url): ?string
    {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '' || strlen($url) > 1000 || !preg_match('#^https?://#i', $url)) {
            return null;
        }
        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    /** Token geht im POST-Body mit, nicht in der URL, damit er in keinem Zugriffslog landet. */
    private function post(string $pixelId, string $token, array $events, int $slotId): bool
    {
        $ch = curl_init('https://graph.facebook.com/' . self::GRAPH_VERSION . '/' . $pixelId . '/events');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'data'         => json_encode($events, JSON_UNESCAPED_SLASHES),
                'access_token' => $token,
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        $body     = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err      = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            error_log("[MetaCapi] cURL (Slot {$slotId}): {$err}");
            return false;
        }
        if ($httpCode >= 400) {
            $decoded = json_decode((string)$body, true);
            $msg = mb_substr((string)($decoded['error']['message'] ?? "HTTP {$httpCode}"), 0, 200);
            error_log("[MetaCapi] API {$httpCode} (Slot {$slotId}): {$msg}");
            return false;
        }
        return true;
    }
}
