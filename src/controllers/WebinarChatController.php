<?php
/**
 * glulando.de — WebinarChatController v1.3
 *
 * Public-Endpoint fuer den Live-Chat im Webinarraum:
 *   POST /api/v1/webinar-chat/{id}   { message, name }
 *
 * Rate-Limit (Spam- + KI-Kostenschutz) pro IP + Webinar:
 *   - min. RATE_SECONDS zwischen zwei Fragen
 *   - max. DAILY_MAX Fragen pro Tag
 * Speicher: webinar_chat_log (webinar_id, ip, question, answer, created_at).
 *
 * v1.3 15.07.2026: send() komplett in aeusseren try/catch gekapselt. Bisher
 *      waren nur KI + Insert fail-safe; eine unerwartete Exception in einer
 *      der Rate-Limit-/Webinar-Queries (oder beim Autoloading) fiel bis zum
 *      globalen Exception-Handler in index.php durch -> 500 "Serverfehler: ..."
 *      an oeffentliche Teilnehmer. Jetzt: jede unerwartete Exception ->
 *      sauberer 200-Fallback (freundlicher Coach-Text), Fehler nur ins Log.
 *      Behebt "Serverfehler beim Absenden einer Frage vor Webinar-Beginn".
 * v1.2 25.06.2026: + Teilnehmer-Name (personalisierte Ansprache) +
 *      Transkript-Kontext (webinar_scripts.script_text, gekuerzt) als
 *      Wissensbasis im System-Prompt fuer praezisere, on-topic Antworten.
 * v1.1 25.06.2026: Echte KI-Antwort (AiService, Coach-Persona aus Webinar-
 *      Feldern). EU-AI-Act: ai_generated=true (Badge im Room-JS). Fail-safe
 *      Fallback. Kurze Q&A-Historie derselben IP als Kontext.
 * v1.0 25.06.2026: Initial (Rate-Limit + Logging, Platzhalter-Antwort).
 *
 * Public (kein Auth) — daher striktes Limit + Laengenbegrenzung.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class WebinarChatController
{
    private Database $db;

    private const RATE_SECONDS  = 15;   // min. Abstand zwischen Fragen (pro IP+Webinar)
    private const DAILY_MAX     = 30;   // max. Fragen pro IP+Webinar und Tag
    private const MAX_LEN       = 500;  // max. Zeichen pro Frage
    private const AI_MAX_TOKENS = 320;  // kurze Antwort (passt in answer-Spalte 2000)
    private const NAME_MAX      = 40;   // max. Zeichen Teilnehmer-Name
    private const SCRIPT_MAX     = 3000; // max. Zeichen Transkript-Kontext (Kostenschutz)
    private const FALLBACK      = 'Danke für deine Frage! Der Coach geht gleich im Webinar darauf ein. 🙌';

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

    /** Teilnehmer-Name saeubern: nur Vorname, harmlose Zeichen, gekappt. */
    private function cleanName(string $raw): string
    {
        $n = trim($raw);
        if ($n === '') return '';
        // nur erstes Wort (Vorname), Steuerzeichen + Sonderzeichen raus
        $n = preg_replace('/[\x00-\x1F<>{}\[\]\\\\\/|@#%*=`~]+/u', ' ', $n);
        $n = trim(preg_split('/\s+/', $n)[0] ?? '');
        if (mb_strlen($n) > self::NAME_MAX) $n = mb_substr($n, 0, self::NAME_MAX);
        // Platzhalter wie "Du"/"Gast" ignorieren
        if (in_array(mb_strtolower($n), ['du', 'gast', 'guest', 'user', 'teilnehmer'], true)) return '';
        return $n;
    }

    public function send(array $params = []): void
    {
        // v1.3: Kompletter Body in try/catch. Erwartete Fehlerfaelle (422/403/404/429)
        // werden im inneren Ablauf ueber Response::error + return sauber behandelt
        // und beenden per exit() innerhalb von Response::json — sie erreichen den
        // catch also gar nicht. Nur WIRKLICH unerwartete Exceptions landen hier
        // und liefern statt eines 500 einen freundlichen 200-Fallback.
        try {
            $this->handle($params);
        } catch (\Throwable $e) {
            error_log('[WebinarChat] send() unexpected: ' . $e->getMessage()
                . ' @ ' . $e->getFile() . ':' . $e->getLine());
            Response::success([
                'reply'        => self::FALLBACK,
                'coach_name'   => 'Coach',
                'ai_generated' => true,
            ]);
        }
    }

    /** Eigentliche Ablauflogik (aus send() ausgelagert fuer sauberes Error-Handling). */
    private function handle(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ungültiges Webinar.', 422); return; }

        // Webinar inkl. Persona-Felder laden (Chat muss aktiviert sein)
        $w = $this->db->queryOne(
            "SELECT id, webapp_id, chat_enabled, title, description, moderator_name,
                    offer_title, offer_price, cta_text
             FROM webinars WHERE id = ? AND status != 'ended' LIMIT 1",
            [$id]
        );
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }
        if ((int)($w->chat_enabled ?? 0) !== 1) { Response::error('Chat ist deaktiviert.', 403); return; }

        $body = json_decode(file_get_contents('php://input'), true);
        $msg = trim((string)($body['message'] ?? ''));
        if ($msg === '') { Response::error('Leere Nachricht.', 422); return; }
        if (mb_strlen($msg) > self::MAX_LEN) $msg = mb_substr($msg, 0, self::MAX_LEN);
        $userName = $this->cleanName((string)($body['name'] ?? ''));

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
            Response::error('Du hast heute das Frage-Limit erreicht.', 429);
            return;
        }

        $coachName = trim((string)($w->moderator_name ?? '')) ?: 'Coach';
        $answer = $this->generateAnswer($w, $coachName, $userName, $ip, $msg);

        // Loggen (defensiv — Fehler beim Insert darf den Chat nicht brechen)
        try {
            $this->db->insert(
                "INSERT INTO webinar_chat_log (webinar_id, ip, question, answer, created_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$id, $ip, $msg, mb_substr($answer, 0, 2000)]
            );
        } catch (\Throwable $e) {
            error_log('[WebinarChat] log insert failed: ' . $e->getMessage());
        }

        Response::success([
            'reply'        => $answer,
            'coach_name'   => $coachName,
            'ai_generated' => true,
        ]);
    }

    /**
     * Echte KI-Antwort via AiService. Fail-safe: jeder Fehler → Fallback-Text,
     * damit der Chat nie bricht und keine 500er an oeffentliche Teilnehmer gehen.
     */
    private function generateAnswer(object $w, string $coachName, string $userName, string $ip, string $msg): string
    {
        try {
            $wid = (int)$w->webapp_id;
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');

            $script = $this->loadScript((int)$w->id);
            $system = $this->buildPersona($w, $coachName, $userName, $script);
            $messages = $this->buildHistory((int)$w->id, $ip);
            $messages[] = ['role' => 'user', 'content' => $msg];

            $res = $ai->chat($system, $messages, $model, $wid, 0.7, self::AI_MAX_TOKENS);
            $text = trim((string)($res['content'] ?? ''));
            return $text !== '' ? $text : self::FALLBACK;
        } catch (\Throwable $e) {
            error_log('[WebinarChat] AI failed: ' . $e->getMessage());
            return self::FALLBACK;
        }
    }

    /** Webinar-Skript als Wissensbasis (gekuerzt). Leer wenn keins vorhanden. */
    private function loadScript(int $webinarId): string
    {
        try {
            $row = $this->db->queryOne(
                "SELECT script_text FROM webinar_scripts WHERE webinar_id = ? LIMIT 1",
                [$webinarId]
            );
        } catch (\Throwable $e) {
            return '';
        }
        $txt = trim((string)($row->script_text ?? ''));
        if ($txt === '') return '';
        if (mb_strlen($txt) > self::SCRIPT_MAX) $txt = mb_substr($txt, 0, self::SCRIPT_MAX) . ' …';
        return $txt;
    }

    /** Coach-Persona-System-Prompt aus Webinar-Feldern (+ Name, + Skript). */
    private function buildPersona(object $w, string $coachName, string $userName, string $script): string
    {
        $title = trim((string)($w->title ?? ''));
        $desc  = trim((string)($w->description ?? ''));
        $offer = trim((string)($w->offer_title ?? ''));
        $price = (float)($w->offer_price ?? 0);

        $p  = "Du bist {$coachName}, der Coach in einem Live-Webinar";
        if ($title !== '') $p .= " zum Thema \"{$title}\"";
        $p .= ".\n";
        if ($desc !== '') $p .= "Worum es im Webinar geht: {$desc}\n";
        if ($offer !== '') {
            $p .= "Es gibt ein Angebot: \"{$offer}\"";
            if ($price > 0) $p .= ' (' . number_format($price, 2, ',', '.') . ' €)';
            $p .= ". Wenn die Frage dazu passt, weise freundlich und ohne Druck darauf hin.\n";
        }
        if ($userName !== '') {
            $p .= "Der Teilnehmer heißt {$userName}. Sprich ihn natürlich beim Vornamen an, "
                . "wenn es passt — aber nicht in jeder Nachricht.\n";
        }
        if ($script !== '') {
            $p .= "\n--- Inhalt dieses Webinars (deine Wissensbasis) ---\n"
                . $script
                . "\n--- Ende Inhalt ---\n"
                . "Beantworte Fragen bevorzugt auf Basis dieses Inhalts. Was hier nicht steht, "
                . "erfindest du nicht — sag dann ehrlich, dass der Coach im Webinar darauf eingeht.\n";
        }
        $p .= "\nSo antwortest du:\n"
            . "- Auf Deutsch, Du-Form, freundlich und motivierend.\n"
            . "- Kurz und konkret (2–4 Sätze), wie eine echte Chat-Antwort im Webinar.\n"
            . "- Bleib beim Thema des Webinars. Bei themenfremden Fragen lenke freundlich zurück.\n"
            . "- Erfinde keine Fakten, Zahlen, Garantien oder Ergebnisse. Verspreche keinen Erfolg.\n"
            . "- Gib keine medizinische, rechtliche oder konkrete Anlage-/Steuerberatung. "
            . "Verweise bei solchen Fragen freundlich an Fachleute.\n"
            . "- Keine Markdown-Formatierung, keine Aufzählungszeichen. Schreibe als natürlichen Fließtext.";
        return $p;
    }

    /** Letzte Q&A derselben IP als Kurz-Kontext (max. 4 Paare). */
    private function buildHistory(int $webinarId, string $ip): array
    {
        $rows = $this->db->query(
            "SELECT question, answer FROM webinar_chat_log
             WHERE webinar_id = ? AND ip = ? AND answer IS NOT NULL AND answer != ''
             ORDER BY id DESC LIMIT 4",
            [$webinarId, $ip]
        ) ?: [];
        $rows = array_reverse($rows);

        $messages = [];
        foreach ($rows as $r) {
            $q = trim((string)$r->question);
            $a = trim((string)$r->answer);
            if ($q === '') continue;
            $messages[] = ['role' => 'user', 'content' => $q];
            if ($a !== '' && $a !== self::FALLBACK) {
                $messages[] = ['role' => 'assistant', 'content' => $a];
            }
        }
        return $messages;
    }
}
