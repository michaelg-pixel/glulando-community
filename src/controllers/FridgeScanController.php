<?php
/**
 * glulando.de — FridgeScanController v1.2 (23.07.2026)
 *
 * Kuehlschrank-Check: Member fotografiert Kuehlschrank/Lebensmittel,
 * Vision-KI liefert Ampel-Bewertung (gruen/gelb/rot) pro Lebensmittel
 * + kurze Begruendung + gesuendere Alternative.
 *
 * v1.2: Kauf = Lifetime mit TAGESLIMIT (1 Scan pro Tag) statt unbegrenzt.
 *       Neue Trennung:
 *         - ungekauft: FREE_LIMIT (3) Scans GESAMT, dann Paywall (402)
 *         - gekauft:   DAILY_LIMIT (1) Scan pro Kalendertag, dann 429
 *       status/scan liefern zusaetzlich daily_limit, used_today,
 *       remaining_today und next_reset (fuer die Frontend-Anzeige).
 * v1.1: Gesamt-Limit (3 Scans insgesamt, NICHT pro Tag) + Paywall.
 *
 *   GET  /api/v1/fridge-scan/status  -> {limit, used, remaining, purchased,
 *                                        daily_limit, used_today, remaining_today,
 *                                        next_reset, price_eur, purchasable}
 *   POST /api/v1/fridge-scan         {image:"data:image/jpeg;base64,..."}
 *        -> {items:[...], fazit, remaining, remaining_today}
 *         | 402 {paywall:true, ...}      (Gratis-Kontingent erschoepft)
 *         | 429 {daily_limit_reached:true, next_reset}  (Tageslimit erreicht)
 *
 * Vision-Chain: Gemini 2.5 Flash -> OpenAI gpt-4o-mini -> Claude Haiku
 * Nutzungs-Tabelle: fridge_scan_uses (pro Tag geloggt; Summe = Gesamt).
 * Zaehler wird erst NACH erfolgreichem KI-Call erhoeht.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiKeyResolver;

class FridgeScanController
{
    private const FREE_LIMIT  = 3;        // Scans gesamt gratis (vor Kauf)
    private const DAILY_LIMIT = 1;        // Scans pro Tag nach Kauf (Lifetime)
    private const MAX_B64     = 8000000;  // ~6 MB

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Gesamtzahl bisheriger Scans (ueber alle Tage summiert). */
    private function usedTotal(int $userId, int $wid): int
    {
        $row = $this->db->queryOne(
            "SELECT COALESCE(SUM(uses_count), 0) AS c FROM fridge_scan_uses
             WHERE user_id = ? AND webapp_id = ?",
            [$userId, $wid]
        );
        return $row ? (int)$row->c : 0;
    }

    /** Scans des heutigen Kalendertages. */
    private function usedToday(int $userId, int $wid): int
    {
        $row = $this->db->queryOne(
            "SELECT COALESCE(uses_count, 0) AS c FROM fridge_scan_uses
             WHERE user_id = ? AND webapp_id = ? AND scan_date = CURDATE() LIMIT 1",
            [$userId, $wid]
        );
        return $row ? (int)$row->c : 0;
    }

    /** Naechster Reset-Zeitpunkt (morgen 00:00 Europe/Berlin) als ISO-String. */
    private function nextReset(): string
    {
        return date('c', strtotime('tomorrow midnight'));
    }

    private function logUse(int $userId, int $wid): void
    {
        $this->db->execute(
            "INSERT INTO fridge_scan_uses (user_id, webapp_id, scan_date, uses_count)
             VALUES (?, ?, CURDATE(), 1)
             ON DUPLICATE KEY UPDATE uses_count = uses_count + 1",
            [$userId, $wid]
        );
    }

    /** GET /api/v1/fridge-scan/status */
    public function status(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $wid       = (int)($GLOBALS['webapp_id'] ?? 0);
        $userId    = (int)$user->sub;
        $purchased = FridgeScanSalesController::hasPurchased($userId, $wid);
        $used      = $this->usedTotal($userId, $wid);
        $today     = $this->usedToday($userId, $wid);

        Response::success([
            'limit'           => self::FREE_LIMIT,
            'used'            => $used,
            'remaining'       => $purchased ? null : max(0, self::FREE_LIMIT - $used),
            'purchased'       => $purchased,
            'daily_limit'     => self::DAILY_LIMIT,
            'used_today'      => $today,
            'remaining_today' => $purchased ? max(0, self::DAILY_LIMIT - $today) : null,
            'next_reset'      => $this->nextReset(),
            'price_eur'       => FridgeScanSalesController::priceEur(),
            'purchasable'     => FridgeScanSalesController::productId() !== '',
        ]);
    }

    /** POST /api/v1/fridge-scan */
    public function scan(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $wid    = (int)($GLOBALS['webapp_id'] ?? 0);
        $userId = (int)$user->sub;

        $purchased = FridgeScanSalesController::hasPurchased($userId, $wid);

        if ($purchased) {
            // Lifetime-Kaeufer: 1 Scan pro Kalendertag
            if ($this->usedToday($userId, $wid) >= self::DAILY_LIMIT) {
                Response::json([
                    'success'             => false,
                    'message'             => 'Dein Scan fuer heute ist verbraucht. Morgen geht es weiter.',
                    'daily_limit_reached' => true,
                    'daily_limit'         => self::DAILY_LIMIT,
                    'next_reset'          => $this->nextReset(),
                ], 429);
                return;
            }
        } else {
            $used = $this->usedTotal($userId, $wid);
            if ($used >= self::FREE_LIMIT) {
                Response::json([
                    'success'     => false,
                    'message'     => 'Deine 3 Gratis-Scans sind aufgebraucht.',
                    'paywall'     => true,
                    'price_eur'   => FridgeScanSalesController::priceEur(),
                    'purchasable' => FridgeScanSalesController::productId() !== '',
                ], 402);
                return;
            }
        }

        $in  = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $img = trim((string)($in['image'] ?? ''));
        if (!preg_match('#^data:image/(png|jpe?g|webp);base64,([A-Za-z0-9+/=\r\n]+)$#', $img, $m)) {
            Response::error('Bild fehlt oder ungueltiges Format (PNG/JPG/WebP)', 422); return;
        }
        $mime = 'image/' . ($m[1] === 'jpg' ? 'jpeg' : $m[1]);
        $b64  = preg_replace('/\s+/', '', $m[2]);
        if (strlen($b64) > self::MAX_B64) {
            Response::error('Bild zu gross (max ~6 MB)', 422); return;
        }

        $system = "Du bist eine freundliche Ernaehrungsexpertin fuer Frauen ab 40. "
            . "Der Nutzer zeigt dir ein Foto seines Kuehlschranks oder von Lebensmitteln. "
            . "Erkenne die sichtbaren Lebensmittel und bewerte jedes mit einer Ampel:\n"
            . "- gruen = gesund, gerne oft essen\n"
            . "- gelb = in Massen okay\n"
            . "- rot = besser reduzieren (z.B. viel Zucker, stark verarbeitet)\n"
            . "Beruecksichtige besonders: Stoffwechsel und Hormonbalance ab 40, "
            . "Blutzucker, versteckter Zucker, stark verarbeitete Produkte.\n"
            . "Pro Lebensmittel: kurze Begruendung (max 15 Woerter, du-Form, motivierend, "
            . "niemals beschaemend) und bei gelb/rot eine konkrete gesuendere Alternative.\n"
            . "Maximal 12 Lebensmittel. Wenn KEINE Lebensmittel erkennbar sind: leeres items-Array "
            . "und im fazit freundlich erklaeren, dass nichts erkannt wurde.\n"
            . "Zum Schluss ein kurzes Gesamt-Fazit (max 30 Woerter, positiv formuliert).\n\n"
            . "Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown:\n"
            . '{"items":[{"name":"...","ampel":"gruen|gelb|rot","grund":"...","alternative":""}],"fazit":"..."}';

        $keys  = AiKeyResolver::resolve($wid);
        $chain = [];
        if (!empty($keys->gemini_api_key)) $chain[] = ['gemini', $keys->gemini_api_key];
        if (!empty($keys->openai_api_key)) $chain[] = ['openai', $keys->openai_api_key];
        if (!empty($keys->claude_api_key)) $chain[] = ['claude', $keys->claude_api_key];
        if (!$chain) { Response::error('Kein Vision-faehiger KI-Key konfiguriert.', 503); return; }

        $text = ''; $lastErr = '';
        foreach ($chain as [$prov, $key]) {
            try {
                $text = $this->callVision($prov, $key, $system, $mime, $b64);
                if ($text !== '') break;
            } catch (\Throwable $e) {
                $lastErr = $e->getMessage();
                error_log("[FridgeScan] {$prov} failed: {$lastErr}");
            }
        }
        if ($text === '') { Response::error('KI gerade nicht erreichbar — bitte gleich nochmal versuchen.', 502); return; }

        $data = $this->parseJson($text);
        if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) {
            Response::error('KI-Antwort ungueltig — bitte erneut versuchen.', 502); return;
        }

        $items = [];
        foreach (array_slice($data['items'], 0, 12) as $it) {
            if (!is_array($it) || empty($it['name'])) continue;
            $ampel = strtolower(trim((string)($it['ampel'] ?? '')));
            if (!in_array($ampel, ['gruen', 'gelb', 'rot'], true)) $ampel = 'gelb';
            $items[] = [
                'name'        => mb_substr(trim((string)$it['name']), 0, 60),
                'ampel'       => $ampel,
                'grund'       => mb_substr(trim((string)($it['grund'] ?? '')), 0, 160),
                'alternative' => mb_substr(trim((string)($it['alternative'] ?? '')), 0, 120),
            ];
        }

        $this->logUse($userId, $wid);

        $remaining      = $purchased ? null : max(0, self::FREE_LIMIT - $this->usedTotal($userId, $wid));
        $remainingToday = $purchased ? max(0, self::DAILY_LIMIT - $this->usedToday($userId, $wid)) : null;

        Response::success([
            'items'           => $items,
            'fazit'           => mb_substr(trim((string)($data['fazit'] ?? '')), 0, 300),
            'remaining'       => $remaining,
            'purchased'       => $purchased,
            'daily_limit'     => self::DAILY_LIMIT,
            'remaining_today' => $remainingToday,
            'next_reset'      => $this->nextReset(),
        ]);
    }

    private function parseJson(string $text)
    {
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text));
        $d = json_decode($text, true);
        if ($d !== null) return $d;
        $s = strcspn($text, '{');
        $e = strrpos($text, '}') ?: 0;
        if ($e > $s) $d = json_decode(substr($text, $s, $e - $s + 1), true);
        return $d;
    }

    /** Vision-Call pro Provider (Pattern aus BuilderVisionAiController). */
    private function callVision(string $prov, string $key, string $system, string $mime, string $b64): string
    {
        $userText = 'Analysiere die Lebensmittel auf diesem Foto.';

        if ($prov === 'gemini') {
            $payload = [
                'systemInstruction' => ['parts' => [['text' => $system]]],
                'contents' => [['role' => 'user', 'parts' => [
                    ['inline_data' => ['mime_type' => $mime, 'data' => $b64]],
                    ['text' => $userText],
                ]]],
                'generationConfig' => ['temperature' => 0.3, 'maxOutputTokens' => 2000,
                    'thinkingConfig' => ['thinkingBudget' => 0]],
            ];
            $d = $this->post('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . $key,
                $payload, ['Content-Type: application/json']);
            $t = $d['candidates'][0]['content']['parts'][0]['text'] ?? '';
            if ($t === '') throw new \RuntimeException('Gemini: ' . ($d['error']['message'] ?? 'Keine Antwort'));
            return $t;
        }

        if ($prov === 'openai') {
            $payload = [
                'model' => 'gpt-4o-mini', 'max_tokens' => 2000, 'temperature' => 0.3,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => [
                        ['type' => 'text', 'text' => $userText],
                        ['type' => 'image_url', 'image_url' => ['url' => "data:{$mime};base64,{$b64}"]],
                    ]],
                ],
            ];
            $d = $this->post('https://api.openai.com/v1/chat/completions', $payload,
                ['Authorization: Bearer ' . $key, 'Content-Type: application/json']);
            $t = $d['choices'][0]['message']['content'] ?? '';
            if ($t === '') throw new \RuntimeException('OpenAI: ' . ($d['error']['message'] ?? 'Keine Antwort'));
            return $t;
        }

        // claude
        $payload = [
            'model' => 'claude-haiku-4-5-20251001', 'max_tokens' => 2000,
            'system' => $system, 'temperature' => 0.3,
            'messages' => [['role' => 'user', 'content' => [
                ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $b64]],
                ['type' => 'text', 'text' => $userText],
            ]]],
        ];
        $d = $this->post('https://api.anthropic.com/v1/messages', $payload,
            ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'Content-Type: application/json']);
        $t = '';
        foreach (($d['content'] ?? []) as $blk) {
            if (($blk['type'] ?? '') === 'text') $t .= $blk['text'];
        }
        if ($t === '') throw new \RuntimeException('Claude: ' . ($d['error']['message'] ?? 'Keine Antwort'));
        return $t;
    }

    private function post(string $url, array $payload, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false) throw new \RuntimeException('cURL: ' . $err);
        $d = json_decode($body, true);
        return is_array($d) ? $d : [];
    }
}
