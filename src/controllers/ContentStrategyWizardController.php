<?php
/**
 * glulando.de — ContentFlow Strategy Wizard Controller v1.0
 * Empathischer KI-Berater: Fragt nach, versteht die Situation, schlägt Strategie vor
 * Kann auch Kurse/Coaching empfehlen wenn passend
 * 
 * Flow: Chat-basiert — User antwortet, KI reagiert flexibel
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ContentStrategyWizardController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Chat-Nachricht an den Strategie-Wizard senden
     * Hält Konversation in Session/DB und generiert kontextbezogene Antwort
     */
    public function chat(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$webappId || !$user) Response::error('Nicht autorisiert.', 401);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $userMessage = trim($input['message'] ?? '');
        $history = $input['history'] ?? [];
        $phase = $input['phase'] ?? 'discovery'; // discovery, deepdive, strategy, action

        // Webapp-Kontext laden
        $webapp = $this->db->queryOne("SELECT niche, name, description FROM webapps WHERE id = ?", [$webappId]);
        $niche = $webapp->niche ?? 'Online-Business';
        $webappName = $webapp->name ?? 'Deine Community';

        // Verfügbare Kurse + Coaching laden
        $courses = $this->db->query("SELECT id, title, description FROM courses WHERE webapp_id = ? AND status = 'published' LIMIT 10", [$webappId]);
        $coachingSetup = $this->db->queryOne("SELECT id, welcome_message FROM coaching_setups WHERE webapp_id = ? LIMIT 1", [$webappId]);

        $courseList = '';
        foreach ($courses as $c) {
            $courseList .= "- Kurs: \"{$c->title}\" — {$c->description}\n";
        }
        $hasCoaching = $coachingSetup ? true : false;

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
   - Was hat sie schon versucht? Was hat funktioniert?
   - Wie viel Zeit hat sie pro Woche für Content?
   Stelle MAXIMAL 2 Fragen pro Antwort. Sei neugierig, nicht ausfragend.

2. DEEPDIVE (Vertiefung): Basierend auf den Antworten:
   - Spiegele zurück was du verstanden hast
   - Identifiziere Stärken und blinde Flecken
   - Wenn die Person überfordert wirkt: Beruhige, zeig kleine Schritte
   - Wenn sie ambitioniert ist: Fordere mit realistischen Zielen

3. STRATEGY (Vorschlag): Erstelle eine konkrete Strategie:
   - Welche Plattformen (und warum genau DIESE)
   - Content-Typen (Educational, Entertaining, Inspirational, Promotional) mit Prozent-Verteilung
   - Posting-Frequenz (realistisch für die Person!)
   - Konkrete Themen-Ideen (5-10 Stück)
   - Beste Posting-Zeiten

4. ACTION (Umsetzung): Am Ende:
   - Fasse die Strategie zusammen
   - Biete an, den Auto-Pilot zu starten mit genau diesen Einstellungen
   - Wenn ein Kurs/Coaching passt, empfehle es NATÜRLICH (nicht pushy)

VERFÜGBARE RESSOURCEN zum Empfehlen (nur wenn es WIRKLICH passt):
{$courseList}
Coaching verfügbar: {($hasCoaching ? 'Ja — 1:1 Coaching-Sessions sind buchbar' : 'Nein')}

WICHTIG:
- Empfehle Kurse/Coaching NUR wenn es organisch passt, NIE erzwungen
- Wenn die Person sagt "ich habe keine Ahnung" — sei EXTRA sanft und ermutigend
- Wenn sie schon Erfahrung hat — sei direkter und strategischer
- Passe deinen Stil an die Person an (formell/locker, detailliert/kurz)
- Antworte IMMER auf Deutsch
- Halte Antworten unter 200 Wörter (nicht zu lang!)

ANTWORT-FORMAT:
Antworte NUR als JSON:
{
  "message": "Deine Antwort-Nachricht (Markdown erlaubt)",
  "phase": "discovery|deepdive|strategy|action",
  "suggestions": ["Vorschlag 1 als Quick-Reply Button", "Vorschlag 2"],
  "strategy_ready": false,
  "strategy": null,
  "recommendation": null
}

Wenn phase="strategy" und du eine Strategie vorschlägst, fülle strategy:
{
  "platforms": ["instagram", "linkedin"],
  "posts_per_week": 5,
  "days": 14,
  "tone": "Locker und authentisch",
  "goals": "Reichweite steigern",
  "content_mix": {"educational": 40, "entertaining": 20, "inspirational": 20, "promotional": 20},
  "topic_ideas": ["Thema 1", "Thema 2"],
  "best_times": {"instagram": "Di+Do 18:00", "linkedin": "Mi 9:00"}
}

Wenn ein Kurs/Coaching passt, fülle recommendation:
{
  "type": "course|coaching",
  "title": "Name",
  "reason": "Warum es passt (1 Satz)"
}
PROMPT;

        // Konversation aufbauen
        $messages = [];
        foreach ($history as $h) {
            $messages[] = ['role' => $h['role'] ?? 'user', 'content' => $h['content'] ?? ''];
        }
        if ($userMessage) {
            $messages[] = ['role' => 'user', 'content' => $userMessage];
        }

        // Erste Nachricht wenn keine History
        if (empty($messages)) {
            $messages[] = ['role' => 'user', 'content' => 'Hallo, ich brauche Hilfe mit meiner Content-Strategie.'];
        }

        $aiResponse = $this->callAI($systemPrompt, $messages, $webappId);

        // JSON parsen
        $parsed = $this->parseJsonResponse($aiResponse);

        if (!$parsed) {
            // Fallback: Raw text als message
            $parsed = [
                'message' => $aiResponse ?: 'Hey! 👋 Schön, dass du hier bist. Lass uns gemeinsam herausfinden, welche Content-Strategie am besten zu dir passt. Erzähl mir erstmal — was ist dein Thema oder Business?',
                'phase' => $phase,
                'suggestions' => ['Ich bin Anfänger', 'Ich poste schon, aber ohne Strategie', 'Ich will mehr Reichweite'],
                'strategy_ready' => false,
                'strategy' => null,
                'recommendation' => null,
            ];
        }

        Response::success($parsed);
    }

    // ═══════════════════════════════════════════════════════════

    private function parseJsonResponse(string $text): ?array
    {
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
            $contents = [];
            $contents[] = ['role' => 'user', 'parts' => [['text' => "SYSTEM: {$systemPrompt}"]]];
            $contents[] = ['role' => 'model', 'parts' => [['text' => 'Verstanden. Ich bin bereit.']]];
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
