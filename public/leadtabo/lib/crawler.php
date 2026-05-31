<?php
/**
 * Leadtabo — Website-Crawler
 * Path: public/leadtabo/lib/crawler.php
 *
 * Holt die Kundenwebsite, extrahiert Branding (Theme-Color, Logo) per
 * Regex und lässt die KI eine Wissensakte erstellen (Leistungen, USPs,
 * Zielgruppe, Tonalität). Schreibt nach leadtabo_knowledge + aktualisiert
 * Branding-Spalten in leadtabo_tenants.
 *
 * Aufruf (z.B. aus verify.php nach Tenant-Anlage, best effort):
 *   require __DIR__ . '/lib/crawler.php';
 *   Leadtabo\Crawler::run($tenantId, $websiteUrl);
 *
 * Sicherheit: Nur http/https, kein localhost/private IP (SSRF-Schutz),
 * Größen- und Zeit-Limit.
 *
 * Version: 1.0
 */

namespace Leadtabo;

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/claude.php';

if (!class_exists('Leadtabo\\Crawler')) {

final class Crawler
{
    private const MAX_BYTES   = 600000; // ~600 KB HTML reicht
    private const FETCH_TIMEOUT = 15;
    private const TEXT_LIMIT   = 6000;  // Zeichen an die KI

    /**
     * Haupt-Einstieg. Best effort — wirft nie, loggt Fehler in der Tabelle.
     */
    public static function run(int $tenantId, string $url): bool
    {
        if ($tenantId <= 0) {
            return false;
        }

        // ── 1) URL validieren (SSRF-Schutz) ────────────────────────
        $url = self::normalizeUrl($url);
        if (!$url) {
            self::fail($tenantId, 'Ungültige oder unsichere URL');
            return false;
        }

        // ── 2) HTML holen ───────────────────────────────────────────
        $html = self::fetch($url);
        if ($html === null || $html === '') {
            self::fail($tenantId, 'Website nicht erreichbar');
            return false;
        }

        // ── 3) Branding extrahieren ─────────────────────────────────
        $brand = self::extractBranding($html, $url);

        // ── 4) Text bereinigen ──────────────────────────────────────
        $text = self::cleanText($html);
        if (mb_strlen($text) < 80) {
            self::fail($tenantId, 'Zu wenig verwertbarer Text');
            return false;
        }
        $excerpt = mb_substr($text, 0, self::TEXT_LIMIT);

        // ── 5) KI-Wissensakte ───────────────────────────────────────
        $knowledge = self::askAi($excerpt, $tenantId);
        if ($knowledge === null) {
            // Branding trotzdem speichern, Wissensakte als failed markieren
            self::applyBranding($tenantId, $brand);
            self::fail($tenantId, 'KI-Analyse fehlgeschlagen', $excerpt);
            return false;
        }

        // ── 6) Speichern ────────────────────────────────────────────
        self::applyBranding($tenantId, $brand);
        self::saveKnowledge($tenantId, $url, $knowledge, $excerpt);
        Db::audit('crawler.ok', ['url' => $url, 'has_logo' => !empty($brand['logo'])], $tenantId);
        return true;
    }

    /** http/https erzwingen, private Hosts blocken (SSRF). */
    private static function normalizeUrl(string $url): ?string
    {
        $url = trim($url);
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return null;
        }
        $host = strtolower($host);
        if ($host === 'localhost' || str_ends_with($host, '.local')) {
            return null;
        }
        // Private / Loopback IPs blocken
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (filter_var($ip, FILTER_VALIDATE_IP) &&
            !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }
        return $url;
    }

    private static function fetch(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => self::FETCH_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT      => 'LeadtaboBot/1.0 (+https://glulando.de/leadtabo)',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_BUFFERSIZE     => 16384,
            CURLOPT_NOPROGRESS     => false,
            CURLOPT_PROGRESSFUNCTION => function ($ch, $dlTotal, $dlNow) {
                return ($dlNow > self::MAX_BYTES) ? 1 : 0; // abbrechen wenn zu groß
            },
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $code >= 400) {
            return null;
        }
        return mb_substr((string)$body, 0, self::MAX_BYTES);
    }

    /** Theme-Color + Logo (OG-Image / <img> mit "logo") extrahieren. */
    private static function extractBranding(string $html, string $baseUrl): array
    {
        $brand = ['primary' => null, 'logo' => null];

        // Theme-Color Meta
        if (preg_match('/<meta[^>]+name=["\']theme-color["\'][^>]+content=["\'](#[0-9a-fA-F]{6})["\']/i', $html, $m)) {
            $brand['primary'] = strtolower($m[1]);
        }

        // OG-Image als Logo-Kandidat
        if (preg_match('/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
            $brand['logo'] = self::absoluteUrl(trim($m[1]), $baseUrl);
        }
        // Fallback: <img> mit "logo" im src/alt/class
        if (!$brand['logo'] && preg_match('/<img[^>]+(?:src|alt|class)=["\'][^"\']*logo[^"\']*["\'][^>]*>/i', $html, $m)) {
            if (preg_match('/src=["\']([^"\']+)["\']/i', $m[0], $s)) {
                $brand['logo'] = self::absoluteUrl(trim($s[1]), $baseUrl);
            }
        }
        return $brand;
    }

    private static function absoluteUrl(string $url, string $base): string
    {
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        $p = parse_url($base);
        $scheme = $p['scheme'] ?? 'https';
        $host   = $p['host'] ?? '';
        if (str_starts_with($url, '//')) {
            return $scheme . ':' . $url;
        }
        if (str_starts_with($url, '/')) {
            return $scheme . '://' . $host . $url;
        }
        return $scheme . '://' . $host . '/' . ltrim($url, '/');
    }

    /** HTML → reiner Text (Scripts/Styles raus, Entities dekodiert). */
    private static function cleanText(string $html): string
    {
        $html = preg_replace('#<(script|style|noscript|svg)[^>]*>.*?</\1>#is', ' ', $html);
        $html = preg_replace('#<[^>]+>#', ' ', (string)$html);
        $text = html_entity_decode((string)$html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text);
        return trim((string)$text);
    }

    /** KI erzeugt die Wissensakte als JSON. */
    private static function askAi(string $excerpt, int $tenantId): ?array
    {
        $system = "Du bist ein Analyst für Unternehmenswebsites im DACH-Raum. "
            . "Analysiere den Website-Text und gib AUSSCHLIESSLICH gültiges JSON zurück, "
            . "ohne Markdown, ohne Erklärung. Schema:\n"
            . '{"summary":"2-3 Sätze, was die Firma macht",'
            . '"services":["Leistung1","Leistung2"],'
            . '"usps":["Alleinstellungsmerkmal1"],'
            . '"target_group":"Zielgruppe in einem Satz",'
            . '"tone":"z.B. seriös, locker, premium"}';
        $user = "Website-Text:\n\n" . $excerpt;

        try {
            $r = Ai::chat($system, [['role' => 'user', 'content' => $user]], Ai::MODEL_FAST, 0.3, 900);
            Ai::logUsage($tenantId, $r['tokens'] ?? 0, 'crawler', $r['model'] ?? '');
            $json = self::extractJson($r['content'] ?? '');
            if (!$json) {
                return null;
            }
            return [
                'summary'      => (string)($json['summary'] ?? ''),
                'services'     => is_array($json['services'] ?? null) ? $json['services'] : [],
                'usps'         => is_array($json['usps'] ?? null) ? $json['usps'] : [],
                'target_group' => mb_substr((string)($json['target_group'] ?? ''), 0, 500),
                'tone'         => mb_substr((string)($json['tone'] ?? ''), 0, 120),
            ];
        } catch (\Throwable $e) {
            error_log('[Leadtabo Crawler] askAi: ' . $e->getMessage());
            return null;
        }
    }

    /** Robust JSON aus KI-Antwort ziehen (auch wenn Text drumherum). */
    private static function extractJson(string $raw): ?array
    {
        $raw = trim($raw);
        $start = strpos($raw, '{');
        $end   = strrpos($raw, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        $json = substr($raw, $start, $end - $start + 1);
        $data = json_decode($json, true);
        return is_array($data) ? $data : null;
    }

    private static function applyBranding(int $tenantId, array $brand): void
    {
        $sets = [];
        $params = [];
        if (!empty($brand['primary'])) {
            $sets[] = 'brand_primary = ?';
            $params[] = $brand['primary'];
        }
        if (!empty($brand['logo'])) {
            $sets[] = 'brand_logo_url = ?';
            $params[] = mb_substr($brand['logo'], 0, 500);
        }
        if (!$sets) {
            return;
        }
        $params[] = $tenantId;
        try {
            Db::execute('UPDATE leadtabo_tenants SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
        } catch (\Throwable $e) {
            error_log('[Leadtabo Crawler] applyBranding: ' . $e->getMessage());
        }
    }

    private static function saveKnowledge(int $tenantId, string $url, array $k, string $excerpt): void
    {
        Db::execute(
            'INSERT INTO leadtabo_knowledge
                (tenant_id, source_url, summary, services, usps, target_group, tone, raw_excerpt, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, "ok")
             ON DUPLICATE KEY UPDATE
                source_url = VALUES(source_url), summary = VALUES(summary),
                services = VALUES(services), usps = VALUES(usps),
                target_group = VALUES(target_group), tone = VALUES(tone),
                raw_excerpt = VALUES(raw_excerpt), status = "ok", error = NULL,
                updated_at = NOW()',
            [
                $tenantId, mb_substr($url, 0, 255), $k['summary'],
                json_encode($k['services'], JSON_UNESCAPED_UNICODE),
                json_encode($k['usps'], JSON_UNESCAPED_UNICODE),
                $k['target_group'], $k['tone'], $excerpt,
            ]
        );
    }

    private static function fail(int $tenantId, string $msg, ?string $excerpt = null): void
    {
        try {
            Db::execute(
                'INSERT INTO leadtabo_knowledge (tenant_id, status, error, raw_excerpt)
                 VALUES (?, "failed", ?, ?)
                 ON DUPLICATE KEY UPDATE status = "failed", error = VALUES(error),
                    raw_excerpt = COALESCE(VALUES(raw_excerpt), raw_excerpt), updated_at = NOW()',
                [$tenantId, mb_substr($msg, 0, 500), $excerpt]
            );
        } catch (\Throwable $e) {
            error_log('[Leadtabo Crawler] fail: ' . $e->getMessage());
        }
        Db::audit('crawler.failed', ['reason' => $msg], $tenantId, null, 'warn');
    }
}

} // class_exists guard
