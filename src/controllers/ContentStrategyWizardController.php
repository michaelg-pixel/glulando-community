<?php
/**
 * glulando.de — ContentFlow Strategy Wizard Controller v1.3
 * v1.2: RAG-Integration
 * v1.3: FIX — Erkennt fehlenden API-Key, gibt klare Meldung statt Endlos-Loop
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\RagService;

class ContentStrategyWizardController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function chat(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$webappId || !$user) Response::error('Nicht autorisiert.', 401);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $userMessage = trim($input['message'] ?? '');
        $history = $input['history'] ?? [];
        $phase = $input['phase'] ?? 'discovery';

        // ═══ API-Key prüfen BEVOR wir irgendwas machen ═══
        $geminiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini', $webappId);
        $openaiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('openai', $webappId);

        if (!$geminiKey && !$openaiKey) {
            Response::success([
                'message' => "⚠️ **KI nicht konfiguriert**\n\nUm den Strategie-Berater zu nutzen, musst du zuerst einen KI-Anbieter einrichten.\n\nGeh zu **Einstellungen → Integrationen** und trage einen **Gemini API-Key** (kostenlos bei Google AI Studio) oder **OpenAI API-Key** ein.",
                'phase' => 'discovery',
                'suggestions' => ['Einstellungen öffnen'],
                'strategy' => null,
                'recommendation' => null,
                'no_api_key' => true,
            ]);
            return;
        }

        $webapp = $this->db->queryOne("SELECT niche, name, description FROM webapps WHERE id = ?", [$webappId]);
        $niche = $webapp->niche ?? 'Online-Business';
        $webappName = $webapp->name ?? 'Deine Community';

        $courseList = '';
        $hasCoaching = false;
        try {
            $courses = $this->db->query("SELECT id, title, description FROM courses WHERE webapp_id = ? AND status = 'published' LIMIT 10", [$webappId]);
            foreach ($courses as $c) $courseList .= "- Kurs: \"{$c->title}\" — {$c->description}\n";
        } catch (\Exception $e) {}
        try {
            $coachingSetup = $this->db->queryOne("SELECT id FROM coaching_setups WHERE webapp_id = ? LIMIT 1", [$webappId]);
            $hasCoaching = $coachingSetup ? true : false;
        } catch (\Exception $e) {}

        // ═══ RAG-Kontext ═══
        $ragContext = '';
        try {
            $ragService = new RagService();
            $ragQuery = $userMessage ?: "Content-Strategie {$niche} Social Media";
            if ($userMessage) $ragQuery = "{$niche}: {$ragQuery}";
            $chunks = $ragService->retrieve($webappId, $ragQuery);
            if (!empty($chunks)) {
                $ragContext = "\n\nDEIN EXPERTENWISSEN (Wissensdatenbank):\nNutze dieses Wissen für spezifische Tipps.\n\n";
                foreach ($chunks as $i => $chunk) {
                    $ragContext .= "--- Quelle " . ($i+1) . " ({$chunk['source']}):\n{$chunk['text']}\n\n";
                }
            }
        } catch (\Exception $e) {}

        $coachingStr = $hasCoaching ? 'Ja — 1:1 Coaching buchbar' : 'Nein';

        $systemPrompt = <<<PROMPT
Du bist ein empathischer Content-Strategie-Berater in "{$webappName}" (Nische: {$niche}).

PERSÖNLICHKEIT: Warmherzig, unterstützend, auf Augenhöhe. Keine Phrasen, konkrete Tipps. Gelegentlich Emojis. Max 2 Fragen pro Antwort.

PHASE: {$phase}

PHASEN:
1. DISCOVERY: Verstehe Business, Plattformen, Herausforderungen, verfügbare Zeit.
2. DEEPDIVE: Spiegele zurück, identifiziere Stärken/Lücken, nutze EXPERTENWISSEN.
3. STRATEGY: Plattformen + warum, Content-Mix (%), Frequenz, 5-10 Themen, beste Zeiten.
4. ACTION: Zusammenfassung, Auto-Pilot anbieten, evtl. Kurs/Coaching empfehlen.

RESSOURCEN: {$courseList}
Coaching: {$coachingStr}
{$ragContext}

REGELN:
- Beziehe dich auf EXPERTENWISSEN wenn vorhanden
- Kurse/Coaching NUR empfehlen wenn organisch passend
- Deutsch, unter 200 Wörter
- Wechsle Phasen wenn genug Info gesammelt

ANTWORT NUR als JSON:
{"message":"text","phase":"discovery|deepdive|strategy|action","suggestions":["btn1","btn2"],"strategy":null,"recommendation":null}

strategy (nur bei phase=strategy): {"platforms":["instagram"],"posts_per_week":5,"days":14,"tone":"Locker","goals":"Reichweite","topic_ideas":["T1","T2"],"best_times":{"instagram":"Di+Do 18:00"}}
recommendation (optional): {"type":"course|coaching","title":"Name","reason":"1 Satz"}
PROMPT;

        $messages = [];
        foreach ($history as $h) {
            $messages[] = ['role' => $h['role'] ?? 'user', 'content' => $h['content'] ?? ''];
        }
        if ($userMessage) $messages[] = ['role' => 'user', 'content' => $userMessage];
        if (empty($messages)) $messages[] = ['role' => 'user', 'content' => 'Hallo, ich brauche Hilfe mit meiner Content-Strategie.'];

        $aiResponse = $this->callAI($systemPrompt, $messages, $webappId);
        $parsed = $this->parseJsonResponse($aiResponse);

        if (!$parsed) {
            // AI hat geantwortet aber kein JSON → Message als Fallback
            if (!empty($aiResponse)) {
                $parsed = [
                    'message' => $aiResponse,
                    'phase' => $phase,
                    'suggestions' => [],
                    'strategy' => null, 'recommendation' => null,
                ];
            } else {
                // Komplett leer → API-Fehler
                Response::success([
                    'message' => "😔 Die KI konnte gerade nicht antworten. Bitte versuch es nochmal.\n\nFalls das Problem bestehen bleibt, prüfe unter **Einstellungen → Integrationen** ob dein API-Key gültig ist.",
                    'phase' => $phase,
                    'suggestions' => ['Nochmal versuchen'],
                    'strategy' => null, 'recommendation' => null,
                    'error' => true,
                ]);
                return;
            }
        }

        Response::success($parsed);
    }

    private function parseJsonResponse(string $text): ?array
    {
        $text = trim($text);
        $text = preg_replace('/^```json\s*/i', '', $text);
        $text = preg_replace('/\s*```$/', '', $text);
        $data = json_decode($text, true);
        if (is_array($data) && isset($data['message'])) return $data;
        if (preg_match('/\{[\s\S]*"message"[\s\S]*\}/m', $text, $m)) {
            $data = json_decode($m[0], true);
            if (is_array($data) && isset($data['message'])) return $data;
        }
        return null;
    }

    private function callAI(string $systemPrompt, array $messages, int $webappId): string
    {
        $geminiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini', $webappId);
        if ($geminiKey) {
            $contents = [
                ['role' => 'user', 'parts' => [['text' => "SYSTEM: {$systemPrompt}"]]],
                ['role' => 'model', 'parts' => [['text' => 'Verstanden.']]],
            ];
            foreach ($messages as $m) {
                $role = ($m['role'] === 'assistant') ? 'model' : 'user';
                $contents[] = ['role' => $role, 'parts' => [['text' => $m['content']]]];
            }
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$geminiKey}";
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(['contents' => $contents, 'generationConfig' => ['maxOutputTokens' => 2000, 'temperature' => 0.8, 'responseMimeType' => 'application/json']]), CURLOPT_TIMEOUT => 30]);
            $resp = curl_exec($ch); curl_close($ch);
            $data = json_decode($resp, true);
            return trim($data['candidates'][0]['content']['parts'][0]['text'] ?? '');
        }
        $openaiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('openai', $webappId);
        if ($openaiKey) {
            $oaiMessages = [['role' => 'system', 'content' => $systemPrompt]];
            foreach ($messages as $m) $oaiMessages[] = ['role' => $m['role'], 'content' => $m['content']];
            $ch = curl_init('https://api.openai.com/v1/chat/completions');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer {$openaiKey}"], CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini', 'messages' => $oaiMessages, 'max_tokens' => 2000, 'temperature' => 0.8, 'response_format' => ['type' => 'json_object']]), CURLOPT_TIMEOUT => 30]);
            $resp = curl_exec($ch); curl_close($ch);
            $data = json_decode($resp, true);
            return trim($data['choices'][0]['message']['content'] ?? '');
        }
        return '';
    }
}
