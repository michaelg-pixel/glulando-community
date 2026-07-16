<?php
/**
 * glulando — ESP Adapter Base (gemeinsame HTTP-Helfer)
 * 16.07.2026 — aus EspAdapter.php ausgelagert (PSR-4: 1 Klasse/Datei).
 */

namespace Glulando\Services;

abstract class EspAdapterBase implements EspAdapterInterface
{
    protected int $timeout = 12;

    /** @return array{status:int, body:array|string} */
    protected function http(string $method, string $url, array $headers = [], $body = null): array
    {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER     => $headers,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = is_array($body) ? json_encode($body) : $body;
        }
        curl_setopt_array($ch, $opts);
        $raw    = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err    = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['status' => 0, 'body' => $err ?: 'Netzwerkfehler'];
        }
        $decoded = json_decode((string)$raw, true);
        return ['status' => $status, 'body' => is_array($decoded) ? $decoded : (string)$raw];
    }

    /**
     * HTTP mit Basic-Auth (Mailjet: Key:Secret).
     * @return array{status:int, body:array|string}
     */
    protected function httpBasic(string $method, string $url, string $user, string $pass, $body = null): array
    {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_USERPWD        => $user . ':' . $pass,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = is_array($body) ? json_encode($body) : $body;
        }
        curl_setopt_array($ch, $opts);
        $raw    = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err    = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['status' => 0, 'body' => $err ?: 'Netzwerkfehler'];
        }
        $decoded = json_decode((string)$raw, true);
        return ['status' => $status, 'body' => is_array($decoded) ? $decoded : (string)$raw];
    }

    protected function ok(int $status): bool
    {
        return $status >= 200 && $status < 300;
    }

    /** Fehlertext aus beliebiger API-Antwort ziehen. */
    protected function errText($body, int $status): string
    {
        if (is_array($body)) {
            foreach (['message', 'error', 'detail', 'msg', 'ErrorMessage'] as $k) {
                if (!empty($body[$k]) && is_string($body[$k])) return $body[$k];
            }
            return 'HTTP ' . $status;
        }
        $s = trim((string)$body);
        return $s !== '' ? mb_substr($s, 0, 200) : ('HTTP ' . $status);
    }

    public function getTags(): array { return []; }
}
