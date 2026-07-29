<?php
/**
 * glulando.de — HTTP Response Helper v1.2
 * v1.2: Cache-Control: no-store auf allen JSON-Antworten. Ohne Header
 *       durften Browser/Proxy/CDN authentifizierte API-Antworten
 *       heuristisch cachen — bei User-Wechsel im selben Browser konnten
 *       dadurch fremde Daten (z.B. Referral-Zaehler) angezeigt werden.
 * v1.1: JSON_INVALID_UTF8_SUBSTITUTE verhindert stille Failures bei
 *       ungueltigen UTF-8-Bytes in Transcript-Texten etc.
 *       Fallback-Response wenn json_encode false zurueckgibt.
 */

namespace Glulando\Core;

class Response
{
    public static function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');

        // v1.2: Authentifizierte API-Antworten duerfen nirgends zwischengespeichert werden.
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
        }

        $flags = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
        $encoded = json_encode($data, $flags);

        if ($encoded === false) {
            // Fallback: Fehler loggen und lesbaren Error zurueckgeben
            $errMsg = json_last_error_msg();
            error_log('[Response::json] json_encode failed: ' . $errMsg . ' | status=' . $status);

            // Zweiter Versuch mit ASCII-Escaping (umgeht UTF-8-Probleme komplett)
            $encoded = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_IGNORE);
        }

        if ($encoded === false) {
            // Letzter Ausweg
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Response encoding error']);
            exit;
        }

        echo $encoded;
        exit;
    }

    public static function success(mixed $data = null, string $message = 'OK', int $status = 200): void
    {
        self::json([
            'success' => true,
            'message' => $message,
            'data'    => $data,
        ], $status);
    }

    public static function error(string $message, int $status = 400, ?array $errors = null): void
    {
        $response = [
            'success' => false,
            'message' => $message,
        ];
        if ($errors) $response['errors'] = $errors;

        self::json($response, $status);
    }

    public static function paginated(array $data, int $total, int $page, int $perPage): void
    {
        self::json([
            'success' => true,
            'data'    => $data,
            'meta'    => [
                'total'       => $total,
                'page'        => $page,
                'per_page'    => $perPage,
                'total_pages' => ceil($total / $perPage),
            ],
        ]);
    }
}
