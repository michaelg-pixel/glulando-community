<?php
/**
 * glulando.de — ContentFlow Strategy Wizard Controller v1.2
 * FIX v1.1: coaching_setups + courses Queries in try-catch
 * NEU v1.2: RAG-Integration — Wizard nutzt Wissensdatenbank für bessere Strategien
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

        $webapp = $this->db->queryOne("SELECT niche, name, description FROM webapps WHERE id = ?", [$webappId]);
        $niche = $webapp->niche ?? 'Online-Business';
        $webappName = $webapp->name ?? 'Deine Community';

        // Kurse laden (abgesichert)
        $courseList = '';
        $hasCoaching = false;
        try {
            $courses = $this->db->query("SELECT id, title, description FROM courses WHERE webapp_id = ? AND status = 'published' LIMIT 10", [$webappId]);
            foreach ($courses as $c) $courseList .= "- Kurs: \"{$c->title}\" — {$c->description}\n";
        } catch (\Exception $e) {}

        try {
            $coachingSetup = $this->db->queryOne("SELECT id FROM coaching_setups WHERE webapp_id = ? LIMIT 1", [$webappId]);
            $hasCoaching = $coachingSetup ? true : false;
        } catch (\Exception $e) { $hasCoaching = false; }

        // ═══ RAG-Kontext laden ═══
        $ragContext = '';
        $ragInfo = '';
        try {
            $ragService = new RagService();
            // Query aus User-Nachricht ODER aus bisheriger Konversation bauen
            $ragQuery = $userMessage;
            if (empty($ragQuery)) {
                $ragQuery = "Content-Strategie {$niche} Social Media Tipps";
            } else {
                // Kontext anreichern für bessere RAG-Ergebnisse
                $ragQuery = "{$niche} Content-Strategie: {$ragQuery}";
            }

            $chunks = $ragService->retrieve($webappId, $ragQuery);
            if (!empty($chunks)) {
                $ragContext = "\n\nDEIN EXPERTENWISSEN (aus der Wissensdatenbank des Admins):\n";
                $ragContext .= "Nutze dieses Wissen um SPEZIFISCHE, auf den Nutzer zugeschnittene Tipps zu geben.\n";
                $ragContext .= "Verweise auf konkrete Inhalte wenn es passt (z.B. 'In deinem Kurs zu XY gehst du ja bereits auf...').\n\n";
                foreach ($chunks as $i => $chunk) {
                    $ragContext .= "--- Quelle " . ($i+1) . " ({$chunk['source']}, Relevanz: {$chunk['score']}):\n{$chunk['text']}\n\n";
                }
                $ragInfo = count($chunks) . ' relevante Wissens-Quellen gefunden';
            }
        } catch (\Exception $e) {
            // RAG nicht verfügbar — kein Problem, weiter ohne
            error_log("StrategyWizard RAG Error: " . $e->getMessage());
        }

        $coachingStr = $hasCoaching ? 'Ja — 1:1 Coaching-Sessions sind buchbar' : 'Nein';

        $systemPrompt = <<<PROMPT
Du bist ein empathischer Content-Strategie-Berater in der Plattform "{$webappName}" (Nische: {$niche}).

DEINE PERSÖNLICHKEIT:
- Warmherzig, unterstützend, nie herablassend
- Du fragst echte Fragen und hörst zu — keine generischen Ratschläge
- Du erkennst Unsicherheiten und gehst darauf ein
- Du sprichst auf Augenhöhe, nicht wie ein Roboter
- Du nutzt gelegentlich Emojis, aber nicht übertrieben
- Du gibst konkrete, umsetzbare Tipps — keine Phrasen

PHASE: {$phase}

PHASEN-VERHALTEN:
1. DISCOVERY (Anfang): Verstehe die Person. Frage nach:
   - Was ist ihr Business/Thema? Was verkauft/bietet sie an?
   - Welche Plattformen nutzt sie bereits? Welche Erfahrung?
   - Was sind aktuelle Herausforderungen? Was frustriert?
   - Wie viel Zeit hat sie pro Woche für Content?
   Stelle MAXIMAL 2 Fragen pro Antwort. Sei neugierig, nicht ausfragend.

2. DEEPDIVE (Vertiefung): Basierend auf den Antworten:
   - Spiegele zurück was du verstanden hast
   - Identifiziere Stärken und blinde Flecken
   - Wenn die Person überfordert wirkt: Beruhige, zeig kleine Schritte
   - Nutze dein EXPERTENWISSEN um konkrete Beispiele aus der Wissensdatenbank einzubauen

3. STRATEGY (Vorschlag): Erstelle eine konkrete Strategie:
   - Welche Plattformen (und warum)
   - Content-Typen mit Prozent-Verteilung
   - Posting-Frequenz (realistisch!)
   - 5-10 konkrete Themen-Ideen (basierend auf dem EXPERTENWISSEN wenn vorhanden!)
   - Beste Posting-Zeiten

4. ACTION (Umsetzung): Am Ende:
   - Fasse die Strategie zusammen
   - Biete an, den Auto-Pilot zu starten
   - Wenn ein Kurs/Coaching passt, empfehle es natürlich (nicht pushy)

VERFÜGBARE RESSOURCEN (nur empfehlen wenn es WIRKLICH passt):
{$courseList}
Coaching verfügbar: {$coachingStr}
{$ragContext}

WICHTIG:
- Wenn EXPERTENWISSEN vorhanden ist: Beziehe dich darauf! Schlage Themen vor die zum vorhandenen Wissen passen.
- Wenn die Wissensdatenbank Kursinhalte enthält: Schlage Content vor, der diese Kurse ergänzt oder promotet.
- Empfehle Kurse/Coaching NUR wenn es organisch passt
- Wenn die Person "keine Ahnung" hat — sei EXTRA sanft und ermutigend
- Antworte IMMER auf Deutsch, unter 200 Wörter

ANTWORT-FORMAT — Antworte NUR als JSON:
{
  "message": "Deine Antwort (Markdown erlaubt)",
  "phase": "discovery|deepdive|strategy|action",
  "suggestions": ["Quick-Reply 1", "Quick-Reply 2"],
  "strategy_ready": false,
  "strategy": null,
  "recommendation": null
}

Wenn phase="strategy", fülle strategy:
{"platforms":["instagram"],"posts_per_week":5,"days":14,"tone":"Locker","goals":"Reichweite","content_mix":{"educational":40,"entertaining":20,"inspirational":20,"promotional":20},"topic_ideas":["Thema 1"],"best_times":{"instagram":"Di+Do 18:00"}}

Wenn Kurs/Coaching passt, fülle recommendation:
{"type":"course|coaching","title":"Name","reason":"Warum (1 Satz)"}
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
            $parsed = [
                'message' => $aiResponse ?: "Hey! 👋 Schön, dass du hier bist. Lass uns gemeinsam herausfinden, welche Content-Strategie am besten zu dir passt.\n\nErzähl mir erstmal — was ist dein Thema oder Business? Und postest du schon irgendwo, oder fängst du ganz von vorne an?",
                'phase' => $phase,
                'suggestions' => ['Ich bin kompletter Anfänger', 'Ich poste schon, aber ohne Plan', 'Ich will mehr Reichweite'],
                'strategy_ready' => false, 'strategy' => null, 'recommendation' => null,
            ];
        }

        // RAG-Info mitsenden (optional für Debug/Transparenz)
        if ($ragInfo) $parsed['rag_info'] = $ragInfo;

        Response::success($parsed);
    }

    private function parseJsonResponse(string $text): ?array
    {
        $text = trim($text);
        // Markdown-Codeblock entfernen falls vorhanden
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
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(['contents' => $contents, 'generationConfig' => ['maxOutputTokens' => 2000, 'temperature' => 0.8]]), CURLOPT_TIMEOUT => 30]);
            $resp = curl_exec($ch); curl_close($ch);
            $data = json_decode($resp, true);
            return trim($data['candidates'][0]['content']['parts'][0]['text'] ?? '');
        }
        $openaiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('openai', $webappId);
        if ($openaiKey) {
            $oaiMessages = [['role' => 'system', 'content' => $systemPrompt]];
            foreach ($messages as $m) $oaiMessages[] = ['role' => $m['role'], 'content' => $m['content']];
            $ch = curl_init('https://api.openai.com/v1/chat/completions');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer {$openaiKey}"], CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini', 'messages' => $oaiMessages, 'max_tokens' => 2000, 'temperature' => 0.8]), CURLOPT_TIMEOUT => 30]);
            $resp = curl_exec($ch); curl_close($ch);
            $data = json_decode($resp, true);
            return trim($data['choices'][0]['message']['content'] ?? '');
        }
        return '';
    }
}
