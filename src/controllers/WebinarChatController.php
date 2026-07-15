<?php
/**
 * glulando.de — WebinarChatController v2.0
 *
 * Public-Endpoint fuer den Live-Chat im Webinarraum:
 *   POST /api/v1/webinar-chat/{id}   { message, name }
 *
 * v2.0 15.07.2026: KI-Antwort komplett entfernt. Der Chat zeigt eine
 *      eingegebene Nachricht jetzt NUR an (und loggt sie) — keine KI-Antwort,
 *      kein AiService, kein Skript-/Persona-Kontext mehr. Endpoint bestaetigt
 *      nur den Empfang; die Anzeige der eigenen Nachricht macht das Room-JS
 *      bereits lokal. Rate-Limit + Laengenbegrenzung bleiben (Spam-Schutz).
 * v1.x: siehe Git-Historie (KI-Q&A-Variante).
 *
 * Public (kein Auth) — daher striktes Limit + Laengenbegrenzung.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WebinarChatController
{
    private Database $db;

    private const RATE_SECONDS = 3;    // min. Abstand zwischen Nachrichten (pro IP+Webinar)
    private const DAILY_MAX     = 200;  // max. Nachrichten pro IP+Webinar und Tag
    private const MAX_LEN       = 500;  // max. Zeichen pro Nachricht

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
        // Kompletter Body in try/catch: kein 500/Serverfehler an oeffentliche
        // Teilnehmer. Erwartete 4xx-Faelle beenden per exit() in Response::json
        // und erreichen den catch nicht.
        try {
            $this->handle($params);
        } catch (\Throwable $e) {
            error_log('[WebinarChat] send() unexpected: ' . $e->getMessage()
                . ' @ ' . $e->getFile() . ':' . $e->getLine());
            // Trotzdem Erfolg melden — die Nachricht steht lokal bereits im Chat.
            Response::success(['ok' => true]);
        }
    }

    private function handle(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ungültiges Webinar.', 422); return; }

        // Webinar laden (Chat muss aktiviert sein)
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
            "SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS ago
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
            Response::error('Du hast heute das Nachrichten-Limit erreicht.', 429);
            return;
        }

        // Loggen (defensiv — Fehler beim Insert darf den Chat nicht brechen).
        // Keine KI-Antwort mehr: answer bleibt leer.
        try {
            $this->db->insert(
                "INSERT INTO webinar_chat_log (webinar_id, ip, question, answer, created_at)
                 VALUES (?, ?, ?, '', NOW())",
                [$id, $ip, $msg]
            );
        } catch (\Throwable $e) {
            error_log('[WebinarChat] log insert failed: ' . $e->getMessage());
        }

        Response::success(['ok' => true]);
    }
}
