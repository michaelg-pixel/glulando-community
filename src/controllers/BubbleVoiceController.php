<?php
/**
 * glulando.de — Bubble Voice Controller v1.0
 * TTS fuer Bubble-Antworten. 3 Modi:
 *   - on_demand: User klickt Play-Button
 *   - auto: Jede Antwort wird vorgelesen
 *   - off: Kein TTS
 *
 * Nutzt TtsService (OpenAI/Google/ElevenLabs).
 * 1-2 Credits pro Sprachausgabe.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\TtsService;
use Glulando\Services\CreditService;

class BubbleVoiceController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /bubble/voice — Text-to-Speech fuer eine Bubble-Antwort */
    public function synthesize(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $text = trim($input['text'] ?? '');
        if (empty($text) || mb_strlen($text) > 2000) {
            Response::error('Text erforderlich (max 2000 Zeichen).', 422);
            return;
        }

        // Voice-Config pruefen
        $w = $this->db->queryOne(
            "SELECT bubble_voice_enabled, bubble_voice_provider, bubble_voice_id FROM webapps WHERE id = ?",
            [$wid]
        );

        if (!$w || !$w->bubble_voice_enabled) {
            Response::error('Sprachausgabe ist nicht aktiviert.', 403);
            return;
        }

        // Credits
        $credits = new CreditService();
        $cost = $credits->getCost('voice_output') ?: 1;
        $balance = $credits->getBalance($user->sub, $wid);
        if ($cost > 0 && $balance < $cost) {
            Response::error('Nicht genug Credits.', 402);
            return;
        }

        // TTS Service erstellen
        $provider = $w->bubble_voice_provider ?: 'elevenlabs';
        $tts = TtsService::create($wid, $provider);

        if (!$tts) {
            // Fallback: besten verfuegbaren Provider nehmen
            $tts = TtsService::createBestAvailable($wid);
        }

        if (!$tts) {
            Response::error('Kein TTS-Provider verfuegbar. Bitte API-Key konfigurieren.', 503);
            return;
        }

        // Voice-ID setzen wenn ElevenLabs + custom voice
        if ($provider === 'elevenlabs' && !empty($w->bubble_voice_id)) {
            $tts = new TtsService('elevenlabs',
                \Glulando\Services\IntegrationKeyHelper::getKey('elevenlabs', $wid),
                ['voice_id' => $w->bubble_voice_id, 'model' => 'eleven_multilingual_v2']
            );
        }

        // Markdown/HTML strippen
        $cleanText = strip_tags($text);
        $cleanText = preg_replace('/\[.*?\]\(.*?\)/', '', $cleanText); // Markdown-Links
        $cleanText = preg_replace('/[#*_~`>]/', '', $cleanText); // Markdown-Zeichen
        $cleanText = trim(preg_replace('/\s+/', ' ', $cleanText));

        if (mb_strlen($cleanText) < 5) {
            Response::error('Text zu kurz fuer Sprachausgabe.', 422);
            return;
        }

        // Synthesize
        $result = $tts->synthesize(mb_substr($cleanText, 0, 1500));

        if (!$result['success']) {
            Response::error('TTS-Fehler: ' . ($result['error'] ?? 'Unbekannt'), 502);
            return;
        }

        // Credits abziehen
        $credits->deduct($user->sub, $wid, 'voice_output', 'Bubble Voice: ' . mb_substr($cleanText, 0, 40));

        // Datei in oeffentlichen Ordner verschieben
        $filename = 'bubble_' . $user->sub . '_' . time() . '.mp3';
        $publicDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/voice';
        if (!is_dir($publicDir)) mkdir($publicDir, 0755, true);
        $publicPath = $publicDir . '/' . $filename;
        rename($result['file'], $publicPath);

        $url = '/uploads/voice/' . $filename;

        Response::success([
            'audio_url' => $url,
            'duration' => $result['duration_seconds'] ?? 0,
            'provider' => $tts->getProviderName(),
            'credits_used' => $cost,
        ]);
    }

    /** GET /bubble/voice/status — Voice-Config fuer Frontend */
    public function status(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $w = $this->db->queryOne(
            "SELECT bubble_voice_enabled, bubble_voice_provider FROM webapps WHERE id = ?",
            [$wid]
        );

        $enabled = (bool)($w->bubble_voice_enabled ?? false);
        $hasProvider = false;
        if ($enabled) {
            $provider = $w->bubble_voice_provider ?: 'elevenlabs';
            $hasProvider = TtsService::create($wid, $provider) !== null || TtsService::createBestAvailable($wid) !== null;
        }

        Response::success([
            'enabled' => $enabled && $hasProvider,
            'provider' => $w->bubble_voice_provider ?? 'elevenlabs',
        ]);
    }
}
