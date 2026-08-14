<?php
/**
 * glulando.de — WebinarChatNotifyService v1.1 (14.08.2026)
 *
 * WARUM: Der Live-Chat im Workshop war eine Sackgasse — Nachrichten wurden nur
 * geloggt. Bisher bekam der Teilnehmer deshalb den Hinweis, seine Frage in der
 * Community zu stellen (wsf-room-chat-hint.js). Das ist jetzt ersetzt: echte,
 * inhaltliche Fragen gehen per E-Mail direkt an den Veranstalter.
 *
 * FILTER (zwei Stufen, damit keine KI-Kosten fuer Rauschen anfallen):
 *   1. Heuristik — zu kurz, reine Begruessung, reine Emoji/Zustimmung -> raus.
 *   2. KI (JA/NEIN) — Herkunftsangaben ("Hallo aus Wien"), Smalltalk und
 *      Spassfragen werden verworfen; nur ernstgemeinte Anliegen kommen durch.
 * Faellt die KI aus, wird NICHT gesendet (lieber eine Frage verpassen als das
 * Postfach fluten).
 *
 * v1.1: Die Begruessungs-Heuristik greift nur noch bei KURZEN Nachrichten
 *       (< NOISE_MAX_LEN). "Hallo, wie komme ich an den Zugang" ist eine
 *       echte Frage und darf nicht am Wort "Hallo" scheitern — laengere Texte
 *       entscheidet immer die KI.
 *
 * TAGESDECKEL: max. MAX_PER_DAY Mails pro Webinar und Tag. Gezaehlt wird ueber
 * webinar_chat_log.answer = 'mailed' — dieselbe Spalte dient als Markierung,
 * es braucht kein neues Schema.
 *
 * AUFRUF: aus WebinarChatController im Shutdown (Antwort ist da raus), daher
 * darf hier alles blockieren; jeder Fehler wird geschluckt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WebinarChatNotifyService
{
    private const TO            = 'kontakt@michael-gluska.de';
    private const MAX_PER_DAY   = 40;
    private const MIN_LEN       = 12;
    private const NOISE_MAX_LEN = 45;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * @param int $logId webinar_chat_log.id (0 = unbekannt, dann keine Markierung)
     */
    public function maybeNotify(int $webappId, int $webinarId, string $webinarTitle,
                                string $name, string $msg, int $logId = 0): void
    {
        try {
            $msg = trim($msg);
            if ($webappId <= 0) $webappId = 1;
            if (!$this->passesHeuristic($msg)) return;
            if ($this->sentToday($webinarId) >= self::MAX_PER_DAY) return;
            if (!$this->isRelevant($webappId, $msg)) return;

            $name = $this->cleanName($name);
            $mail = $this->lookupEmail($webinarId, $name);

            $ok = (new MailService())->send(
                self::TO,
                'Michael',
                'Workshop-Frage: ' . $this->shorten($msg, 60),
                $this->buildHtml($webinarTitle, $name, $mail, $msg)
            );

            if ($ok && $logId > 0) {
                $this->db->execute(
                    "UPDATE webinar_chat_log SET answer = 'mailed' WHERE id = ?",
                    [$logId]
                );
            }
        } catch (\Throwable $e) {
            error_log('[WebinarChatNotify] ' . $e->getMessage());
        }
    }

    // ───────────────────────────────────────────── Stufe 1: Heuristik

    private function passesHeuristic(string $msg): bool
    {
        $len = mb_strlen($msg);
        if ($len < self::MIN_LEN) return false;

        // Muss Buchstaben enthalten (reine Emoji-/Zahlenketten raus).
        if (!preg_match('/\p{L}{3,}/u', $msg)) return false;

        $l = mb_strtolower($msg, 'UTF-8');

        // Nur kurze Nachrichten ohne Fragezeichen hier aussortieren.
        if ($len < self::NOISE_MAX_LEN && !str_contains($l, '?')) {
            $noise = '/^(hallo|hi|hey|hallihallo|moin|servus|guten (morgen|tag|abend)|'
                   . 'gr(ü|ue)(ß|ss)e?|sch(ö|oe)nen? (tag|abend)|danke|dankeschön|dankeschoen|'
                   . 'super|top|cool|geil|klasse|perfekt|ja|nein|ok|okay|jawohl|bin dabei|'
                   . 'bin da|test|freue mich|sehr gut|klar)\b/u';
            if (preg_match($noise, $l)) return false;
        }
        return true;
    }

    // ───────────────────────────────────────────── Stufe 2: KI-Filter

    private function isRelevant(int $webappId, string $msg): bool
    {
        $system = "Du bist ein strenger Filter fuer Chat-Nachrichten aus einem Online-Workshop.\n"
            . "Entscheide, ob die Nachricht ein ernstgemeintes Anliegen ist, das der Veranstalter "
            . "persoenlich beantworten sollte — z.B. inhaltliche Fachfrage, Frage zu Produkt, Preis, "
            . "Ablauf, Zugang, Technik, Rechnung, oder ein konkretes Problem.\n"
            . "NEIN bei: Begruessung, Verabschiedung, Herkunfts-/Ortsangabe (\"Hallo aus Wien\"), "
            . "Smalltalk, Lob, Zustimmung, Spass- oder Scherzfragen, Off-Topic, Testnachrichten, "
            . "Nachrichten ohne erkennbares Anliegen.\n"
            . "Antworte ausschliesslich mit JA oder NEIN.";

        $res = AiServiceHelper::callRaw($webappId, $system, 'Nachricht: ' . $msg, 0.0, 16);
        if (empty($res['success'])) return false;

        $out = mb_strtoupper(trim((string)($res['content'] ?? '')), 'UTF-8');
        return str_starts_with($out, 'JA');
    }

    // ───────────────────────────────────────────── Hilfen

    private function sentToday(int $webinarId): int
    {
        try {
            $r = $this->db->queryOne(
                "SELECT COUNT(*) AS c FROM webinar_chat_log
                 WHERE webinar_id = ? AND answer = 'mailed' AND created_at >= CURDATE()",
                [$webinarId]
            );
            return (int)($r->c ?? 0);
        } catch (\Throwable $e) {
            return self::MAX_PER_DAY; // im Zweifel nicht senden
        }
    }

    /**
     * Der Chat kennt nur den Vornamen. Passt genau EINE Anmeldung dazu, wird
     * die Adresse mitgeschickt — bei mehreren Treffern bewusst nicht (falsche
     * Zuordnung waere schlimmer als keine).
     */
    private function lookupEmail(int $webinarId, string $name): string
    {
        if ($name === '') return '';
        try {
            $rows = $this->db->query(
                "SELECT email FROM webinar_registrations
                 WHERE webinar_id = ? AND name LIKE ? LIMIT 2",
                [$webinarId, $name . '%']
            );
            return count($rows) === 1 ? (string)($rows[0]->email ?? '') : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function cleanName(string $name): string
    {
        $n = trim(preg_replace('/[^\p{L}\p{N}\s\-]/u', '', $name) ?? '');
        if ($n === '' || in_array(mb_strtolower($n), ['du', 'gast', 'teilnehmer'], true)) return '';
        return mb_substr(explode(' ', $n)[0], 0, 40);
    }

    private function shorten(string $s, int $len): string
    {
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        return mb_strlen($s) > $len ? mb_substr($s, 0, $len) . '…' : $s;
    }

    private function buildHtml(string $title, string $name, string $email, string $msg): string
    {
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $from = $name !== '' ? $e($name) : 'Teilnehmer';
        $mailLine = $email !== ''
            ? "<p style='margin:0 0 6px;font-size:14px;color:#475569;'>Antwort an: "
              . "<a href='mailto:" . $e($email) . "' style='color:#1a8c63;'>" . $e($email) . "</a></p>"
            : "<p style='margin:0 0 6px;font-size:14px;color:#94a3b8;'>Keine E-Mail zuordenbar.</p>";

        return "<!DOCTYPE html><html lang='de'><head><meta charset='utf-8'>"
          . "<meta name='viewport' content='width=device-width,initial-scale=1'></head>"
          . "<body style='margin:0;padding:0;background:#f4f4f5;"
          . "font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;'>"
          . "<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='padding:24px 14px;'>"
          . "<tr><td align='center'>"
          . "<table role='presentation' width='560' cellspacing='0' cellpadding='0' "
          . "style='max-width:560px;width:100%;background:#fff;border-radius:12px;overflow:hidden;'>"
          . "<tr><td style='background:#0f0f0f;padding:16px 20px;'>"
          . "<span style='color:#e8c97a;font-size:17px;font-weight:700;'>Workshop-Chat</span></td></tr>"
          . "<tr><td style='padding:22px 20px;'>"
          . "<p style='margin:0 0 4px;font-size:13px;color:#94a3b8;'>" . $e($title) . "</p>"
          . "<h1 style='margin:0 0 12px;font-size:19px;line-height:1.3;color:#111827;'>"
          . "Frage von {$from}</h1>"
          . $mailLine
          . "<div style='background:#f8fafc;border-left:3px solid #10b981;border-radius:8px;"
          . "padding:14px 16px;margin:14px 0 0;font-size:15px;line-height:1.6;color:#111827;"
          . "white-space:pre-wrap;'>" . $e($msg) . "</div>"
          . "</td></tr></table></td></tr></table></body></html>";
    }
}
