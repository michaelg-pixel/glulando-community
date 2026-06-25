<?php
/**
 * glulando.de — WebinarChatController v1.0
 *
 * Public-Endpoint fuer den Live-Chat im Webinarraum:
 *   POST /api/v1/webinar-chat/{id}   { message, name }
 *
 * Schwerpunkt dieser Version: serverseitiges RATE-LIMIT (schuetzt vor Spam +
 * KI-Kosten bei vielen gleichzeitigen Teilnehmern). Pro IP + Webinar:
 *   - min. RATE_SECONDS zwischen zwei Fragen
 *   - max. DAILY_MAX Fragen pro Tag
 * Quelle/Speicher: webinar_chat_log (webinar_id, ip, question, answer, created_at).
 *
 * Die eigentliche KI-Antwort wird in einem Folge-Schritt ergaenzt; aktuell wird
 * die Frage geloggt und eine freundliche Platzhalter-Antwort zurueckgegeben
 * (mit EU-AI-Act-konformem KI-Hinweis im Room-JS via Badge).
 *
 * Public (kein Auth) — daher striktes Limit + Laengenbegrenzung.
 *
 * v1.0 25.06.2026: Initial (Rate-Limit + Logging).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WebinarChatController
{
    private Database $db;

    private const RATE_SECONDS = 15;   // min. Abstand zwischen Fragen (pro IP+Webinar)
    private const DAILY_MAX    = 30;   // max. Fragen pro IP+Webinar und Tag
    private const MAX_LEN      = 500;  // max. Zeichen pro Frage

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function clientIp(): string
    {
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP']
            ?? $_SERVER['HTTP_X_FORWARDED_FOR']
            ?? $_SERVER['REMOTE_ADDR']
            ?? '0.0.0.0';
        if (str_contains($ip, ',')) $ip = trim(explode(',', $ip)[0]);
        return substr($ip, 0, 45);
    }

    public function send(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ungültiges Webinar.', 422); return; }

        // Webinar muss existieren + Chat aktiviert sein
        $w = $this->db->queryOne(
            "SELECT id, chat_enabled FROM webinars WHERE id = ? AND status != 'ended' LIMIT 1",
            [$id]
        );
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }
        if ((int)($w->chat_enabled ?? 0) !== 1) { Response::error('Chat ist deaktiviert.', 403); return; }

        $body = json_decode(file_get_contents('php://input'), true);
        $msg = trim((string)($body['message'] ?? ''));
        if ($msg === '') { Response::error('Leere Nachricht.', 422); return; }
        if (mb_strlen($msg) > self::MAX_LEN) $msg = mb_substr($msg, 0, self::MAX_LEN);

        $ip = $this->clientIp();

        // ── Rate-Limit 1: Mindestabstand ──
        $last = $this->db->queryOne(
            "SELECT created_at, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS ago
             FROM webinar_chat_log
             WHERE webinar_id = ? AND ip = ?
             ORDER BY id DESC LIMIT 1",
            [$id, $ip]
        );
        if ($last && (int)$last->ago < self::RATE_SECONDS) {
            $wait = self::RATE_SECONDS - (int)$last->ago;
            Response::error('Bitte warte noch ' . $wait . ' Sekunden.', 429);
            return;
        }

        // ── Rate-Limit 2: Tageskontingent ──
        $today = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM webinar_chat_log
             WHERE webinar_id = ? AND ip = ? AND created_at >= CURDATE()",
            [$id, $ip]
        );
        if ($today && (int)$today->c >= self::DAILY_MAX) {
            Response::error('Du hast heute das Frage-Limit erreicht.', 429);
            return;
        }

        // Platzhalter-Antwort (echte KI-Antwort folgt im naechsten Schritt)
        $answer = 'Danke für deine Frage! Der Coach geht gleich im Webinar darauf ein. 🙌';

        // Loggen (defensiv — Fehler beim Insert darf den Chat nicht brechen)
        try {
            $this->db->insert(
                "INSERT INTO webinar_chat_log (webinar_id, ip, question, answer, created_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$id, $ip, $msg, $answer]
            );
        } catch (\Throwable $e) {
            error_log('[WebinarChat] log insert failed: ' . $e->getMessage());
        }

        Response::success([
            'reply'      => $answer,
            'coach_name' => 'Coach',
        ]);
    }
}
