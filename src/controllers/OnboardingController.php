<?php
/**
 * glulando.de — Onboarding Controller
 * Block 2: KI-geführter Onboarding-Flow mit 3 Fragen + Quick Win.
 *
 * Flow:
 * 1. POST /start     → KI begrüßt + stellt erste Frage
 * 2. POST /message   → User antwortet, KI stellt nächste Frage (max 3)
 * 3. Nach 3 Antworten → KI generiert 7-Tage-Plan + Quick Win
 * 4. POST /complete  → Markiert Onboarding als abgeschlossen
 *
 * Alles via Gemini 2.0 Flash (kosteneffizient).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;

class OnboardingController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;

    private const AGENT_KEY = 'onboarding';
    private const MAX_STEPS = 3;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
    }

    /**
     * GET /api/v1/onboarding/status
     * Aktuellen Onboarding-Status des Users abrufen.
     */
    public function status(array $params): void
    {
        $user = $this->getAuthUser();

        $intent = $this->db->queryOne(
            "SELECT intent, niche, experience_level, monthly_goal_eur,
                    onboarding_completed, onboarding_step, onboarding_answers,
                    first_quick_win_at, first_quick_win_type
             FROM user_intent_profiles WHERE user_id = ?",
            [$user->sub]
        );

        if (!$intent) {
            Response::success([
                'status'     => 'not_started',
                'step'       => 0,
                'max_steps'  => self::MAX_STEPS,
                'completed'  => false,
            ]);
            return;
        }

        $status = 'not_started';
        if ($intent->onboarding_completed) {
            $status = 'completed';
        } elseif ($intent->onboarding_step > 0) {
            $status = 'in_progress';
        }

        // Bisherige Chat-History laden
        $webapp = $this->getWebApp($user);
        $history = $this->ai->getChatHistory($webapp->id, $user->sub, self::AGENT_KEY);

        Response::success([
            'status'     => $status,
            'step'       => (int) $intent->onboarding_step,
            'max_steps'  => self::MAX_STEPS,
            'completed'  => (bool) $intent->onboarding_completed,
            'answers'    => $intent->onboarding_answers ? json_decode($intent->onboarding_answers, true) : null,
            'intent'     => $intent->intent,
            'niche'      => $intent->niche,
            'level'      => $intent->experience_level,
            'quick_win'  => $intent->first_quick_win_at ? true : false,
            'messages'   => $history,
        ]);
    }

    /**
     * POST /api/v1/onboarding/start
     * Onboarding starten — KI begrüßt den User.
     */
    public function start(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        // Prüfen ob schon abgeschlossen
        $intent = $this->db->queryOne(
            "SELECT onboarding_completed, onboarding_step FROM user_intent_profiles WHERE user_id = ?",
            [$user->sub]
        );

        if ($intent && $intent->onboarding_completed) {
            Response::error('Onboarding bereits abgeschlossen. Nutze /api/v1/onboarding/status für Details.', 409);
        }

        // Wenn schon gestartet, bisherige History zurückgeben
        if ($intent && $intent->onboarding_step > 0) {
            $history = $this->ai->getChatHistory($webapp->id, $user->sub, self::AGENT_KEY);
            Response::success([
                'step'     => (int) $intent->onboarding_step,
                'messages' => $history,
                'hint'     => 'Onboarding läuft bereits. Sende deine nächste Antwort an POST /message.',
            ]);
            return;
        }

        // Credits prüfen (Onboarding = 1 Credit pro Nachricht = "chat")
        if (!$this->credits->hasCredits($user->sub, $webapp->id, 1)) {
            Response::error('Nicht genug Credits für das Onboarding.', 402);
        }

        // Agent laden
        $agent = $this->ai->getAgent(self::AGENT_KEY, $webapp->id);
        if (!$agent) {
            Response::error('Onboarding-Agent nicht konfiguriert.', 500);
        }

        // User-Name für persönliche Begrüßung
        $userName = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$user->sub]);

        // System Prompt erweitern
        $systemPrompt = $this->buildOnboardingPrompt($agent->system_prompt, $userName->name ?? 'User', 1);

        // KI-Begrüßung generieren
        $aiResponse = $this->ai->chat(
            $systemPrompt,
            [['role' => 'user', 'content' => 'Starte das Onboarding für mich.']],
            $agent->model ?? 'gemini-2.0-flash'
        );

        // Credit abziehen
        $this->credits->deduct($user->sub, $webapp->id, 'chat', 'Onboarding: Begrüßung');

        // Nachrichten speichern
        $this->ai->saveMessage($webapp->id, $user->sub, self::AGENT_KEY, 'system', 'Onboarding gestartet', 0);
        $this->ai->saveMessage(
            $webapp->id, $user->sub, self::AGENT_KEY, 'assistant',
            $aiResponse['content'], $aiResponse['tokens_used'], $aiResponse['model']
        );

        // Step auf 1 setzen
        $this->db->execute(
            "UPDATE user_intent_profiles SET onboarding_step = 1 WHERE user_id = ?",
            [$user->sub]
        );

        Response::success([
            'step'    => 1,
            'message' => $aiResponse['content'],
            'credits' => $this->credits->getBalance($user->sub, $webapp->id),
        ], 'Onboarding gestartet');
    }

    /**
     * POST /api/v1/onboarding/message
     * User-Antwort verarbeiten, nächste Frage oder Plan liefern.
     */
    public function message(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        if (empty($input['message'])) {
            Response::error('Nachricht ist erforderlich.', 422);
        }

        // Intent laden
        $intent = $this->db->queryOne(
            "SELECT onboarding_completed, onboarding_step, onboarding_answers FROM user_intent_profiles WHERE user_id = ?",
            [$user->sub]
        );

        if (!$intent) {
            Response::error('Bitte starte zuerst das Onboarding mit POST /start.', 400);
        }
        if ($intent->onboarding_completed) {
            Response::error('Onboarding bereits abgeschlossen.', 409);
        }
        if ($intent->onboarding_step < 1) {
            Response::error('Bitte starte zuerst das Onboarding mit POST /start.', 400);
        }

        // Credits prüfen
        if (!$this->credits->hasCredits($user->sub, $webapp->id, 1)) {
            Response::error('Nicht genug Credits.', 402);
        }

        $currentStep = (int) $intent->onboarding_step;
        $userMessage = trim($input['message']);

        // User-Nachricht speichern
        $this->ai->saveMessage($webapp->id, $user->sub, self::AGENT_KEY, 'user', $userMessage);

        // Bisherige Antworten sammeln
        $answers = $intent->onboarding_answers ? json_decode($intent->onboarding_answers, true) : [];
        $answers["step_{$currentStep}"] = $userMessage;

        // Antworten updaten
        $this->db->execute(
            "UPDATE user_intent_profiles SET onboarding_answers = ? WHERE user_id = ?",
            [json_encode($answers, JSON_UNESCAPED_UNICODE), $user->sub]
        );

        // Agent laden
        $agent = $this->ai->getAgent(self::AGENT_KEY, $webapp->id);
        $userName = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$user->sub]);

        $nextStep = $currentStep + 1;
        $isLastStep = $nextStep > self::MAX_STEPS;

        // System Prompt je nach Step
        $systemPrompt = $isLastStep
            ? $this->buildPlanPrompt($agent->system_prompt, $userName->name ?? 'User', $answers)
            : $this->buildOnboardingPrompt($agent->system_prompt, $userName->name ?? 'User', $nextStep);

        // Chat-History laden
        $history = $this->ai->getChatHistory($webapp->id, $user->sub, self::AGENT_KEY, 20);

        // KI-Antwort generieren
        $aiResponse = $this->ai->chat(
            $systemPrompt,
            $history,
            $agent->model ?? 'gemini-2.0-flash'
        );

        // Credit abziehen
        $this->credits->deduct($user->sub, $webapp->id, 'chat', "Onboarding: Step {$currentStep}");

        // KI-Antwort speichern
        $this->ai->saveMessage(
            $webapp->id, $user->sub, self::AGENT_KEY, 'assistant',
            $aiResponse['content'], $aiResponse['tokens_used'], $aiResponse['model']
        );

        // Step hochzählen
        $this->db->execute(
            "UPDATE user_intent_profiles SET onboarding_step = ? WHERE user_id = ?",
            [$nextStep, $user->sub]
        );

        // Bei letztem Step: Intent-Profil mit KI-extrahierten Daten befüllen
        if ($isLastStep) {
            $this->extractAndSaveProfile($user->sub, $answers);
        }

        Response::success([
            'step'       => $isLastStep ? self::MAX_STEPS : $nextStep,
            'is_plan'    => $isLastStep,
            'message'    => $aiResponse['content'],
            'credits'    => $this->credits->getBalance($user->sub, $webapp->id),
            'completed'  => false,
        ], $isLastStep ? 'Startplan generiert' : 'Nächste Frage');
    }

    /**
     * POST /api/v1/onboarding/complete
     * Onboarding als abgeschlossen markieren.
     */
    public function complete(array $params): void
    {
        $user = $this->getAuthUser();

        $intent = $this->db->queryOne(
            "SELECT onboarding_step, onboarding_completed FROM user_intent_profiles WHERE user_id = ?",
            [$user->sub]
        );

        if (!$intent || $intent->onboarding_step < self::MAX_STEPS) {
            Response::error('Bitte beende zuerst alle Onboarding-Schritte.', 400);
        }

        if ($intent->onboarding_completed) {
            Response::error('Onboarding bereits abgeschlossen.', 409);
        }

        $this->db->execute(
            "UPDATE user_intent_profiles SET onboarding_completed = 1 WHERE user_id = ?",
            [$user->sub]
        );

        Response::success([
            'completed' => true,
            'next'      => 'Du kannst jetzt den KI-Coach nutzen: POST /api/v1/chat/message',
        ], 'Onboarding abgeschlossen! Willkommen bei glulando.');
    }

    /**
     * POST /api/v1/onboarding/quick-win
     * Quick Win generieren (personalisierter erster Mehrwert).
     */
    public function quickWin(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $intent = $this->db->queryOne(
            "SELECT onboarding_step, onboarding_answers, niche, first_quick_win_at
             FROM user_intent_profiles WHERE user_id = ?",
            [$user->sub]
        );

        if (!$intent || $intent->onboarding_step < self::MAX_STEPS) {
            Response::error('Bitte beende zuerst das Onboarding.', 400);
        }

        if ($intent->first_quick_win_at) {
            $history = $this->ai->getChatHistory($webapp->id, $user->sub, self::AGENT_KEY, 50);
            $lastMessage = end($history);
            Response::success([
                'quick_win'     => $lastMessage['content'] ?? 'Quick Win bereits generiert.',
                'already_done'  => true,
            ]);
            return;
        }

        if (!$this->credits->hasCredits($user->sub, $webapp->id, 2)) {
            Response::error('Nicht genug Credits für den Quick Win (2 Credits benötigt).', 402);
        }

        $answers = $intent->onboarding_answers ? json_decode($intent->onboarding_answers, true) : [];
        $niche = $intent->niche ?? ($answers['step_1'] ?? 'Online Business');
        $userName = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$user->sub]);
        $agent = $this->ai->getAgent(self::AGENT_KEY, $webapp->id);
        $answersJson = json_encode($answers, JSON_UNESCAPED_UNICODE);

        $systemPrompt = "{$agent->system_prompt}\n\nKONTEXT: Du generierst jetzt den QUICK WIN für {$userName->name}.\nNische/Ziel: {$niche}\nBisherige Antworten: {$answersJson}\n\nAUFGABE: Liefere SOFORT einen konkreten, messbaren Mehrwert. Zum Beispiel:\n- 5 fertige Content-Ideen für die Nische\n- Eine Nischen-Analyse mit Marktchancen\n- 3 Headline-Vorschläge für eine Opt-in-Seite\n- Ein Entwurf für den ersten Social-Media-Post\n\nMach es KONKRET und PERSONALISIERT. Der User soll nach dem Lesen denken:\n\"Das hätte ich alleine Stunden gebraucht — und die KI hat es in Sekunden gemacht.\"\n\nFormatiere es übersichtlich mit Markdown. Kein Smalltalk — direkt liefern.";

        $history = $this->ai->getChatHistory($webapp->id, $user->sub, self::AGENT_KEY, 20);

        $aiResponse = $this->ai->chat(
            $systemPrompt,
            array_merge($history, [['role' => 'user', 'content' => 'Gib mir meinen Quick Win!']]),
            $agent->model ?? 'gemini-2.0-flash'
        );

        $this->credits->deduct($user->sub, $webapp->id, 'chat', 'Onboarding: Quick Win (1/2)');
        $this->credits->deduct($user->sub, $webapp->id, 'chat', 'Onboarding: Quick Win (2/2)');

        $this->ai->saveMessage($webapp->id, $user->sub, self::AGENT_KEY, 'user', 'Quick Win angefordert');
        $this->ai->saveMessage(
            $webapp->id, $user->sub, self::AGENT_KEY, 'assistant',
            $aiResponse['content'], $aiResponse['tokens_used'], $aiResponse['model']
        );

        $quickWinType = $this->detectQuickWinType($aiResponse['content']);
        $this->db->execute(
            "UPDATE user_intent_profiles SET first_quick_win_at = NOW(), first_quick_win_type = ? WHERE user_id = ?",
            [$quickWinType, $user->sub]
        );

        Response::success([
            'quick_win'    => $aiResponse['content'],
            'type'         => $quickWinType,
            'credits'      => $this->credits->getBalance($user->sub, $webapp->id),
            'already_done' => false,
        ], 'Quick Win generiert!');
    }

    // ─── System Prompt Builder ──────────────────────────────

    private function buildOnboardingPrompt(string $basePrompt, string $userName, int $step): string
    {
        $questions = [
            1 => "Frage 1: Frage was der User erreichen will. Freie Eingabe, lass ihn erzählen. Sei neugierig und ermutigend.",
            2 => "Frage 2: Frage wie viel Zeit der User pro Tag investieren kann. Biete Optionen an: unter 1 Stunde / 1-2 Stunden / mehr als 2 Stunden. Reagiere auf seine vorherige Antwort.",
            3 => "Frage 3: Frage nach bisheriger Erfahrung mit Online-Business. Anfänger / etwas Erfahrung / fortgeschritten. Reagiere ermutigend auf seine Antworten.",
        ];

        $questionInstruction = $questions[$step] ?? $questions[1];

        return "{$basePrompt}\n\nAKTUELLER SCHRITT: {$step} von 3\nUSERNAME: {$userName}\n\nWICHTIG:\n- Du stellst jetzt genau EINE Frage. Nicht mehr.\n- {$questionInstruction}\n- Halte deine Antwort kurz und freundlich (max 3-4 Sätze + die Frage).\n- Sprich den User mit Namen an.\n- Benutze du/dein (nicht Sie).\n- Antworte auf Deutsch.";
    }

    private function buildPlanPrompt(string $basePrompt, string $userName, array $answers): string
    {
        $answersFormatted = json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return "{$basePrompt}\n\nKONTEXT: {$userName} hat alle 3 Fragen beantwortet. Erstelle jetzt den personalisierten 7-Tage-Startplan.\n\nANTWORTEN DES USERS:\n{$answersFormatted}\n\nAUFGABE:\n1. Fasse kurz zusammen was du verstanden hast (2-3 Sätze).\n2. Erstelle einen konkreten 7-Tage-Startplan mit täglichen Aufgaben.\n3. Jeder Tag hat EINE konkrete Aufgabe (nicht mehr).\n4. Die Aufgaben bauen aufeinander auf.\n5. Tag 1 muss sofort machbar sein (Quick Win).\n6. Am Ende: Frage \"Soll ich sofort mit Tag 1 anfangen?\"\n\nFORMAT:\n- Persönlich (Name verwenden)\n- Auf Deutsch\n- Markdown für Übersichtlichkeit\n- Motivierend aber realistisch\n- Max 400 Wörter";
    }

    // ─── Helpers ────────────────────────────────────────────

    private function extractAndSaveProfile(int $userId, array $answers): void
    {
        $step1 = $answers['step_1'] ?? '';
        $step3 = $answers['step_3'] ?? '';

        $intent = 'explorer';
        $step1Lower = mb_strtolower($step1);
        if (str_contains($step1Lower, 'geld') || str_contains($step1Lower, 'verdien')
            || str_contains($step1Lower, 'umsatz') || str_contains($step1Lower, 'business')
            || str_contains($step1Lower, 'kurs') || str_contains($step1Lower, 'coaching')) {
            $intent = 'business_builder';
        }

        $level = 'beginner';
        $step3Lower = mb_strtolower($step3);
        if (str_contains($step3Lower, 'fortgeschritten') || str_contains($step3Lower, 'erfahrung')
            || str_contains($step3Lower, 'advanced') || str_contains($step3Lower, 'profi')) {
            $level = 'advanced';
        } elseif (str_contains($step3Lower, 'etwas') || str_contains($step3Lower, 'bisschen')
                  || str_contains($step3Lower, 'intermediate')) {
            $level = 'intermediate';
        }

        $niche = mb_substr($step1, 0, 255);

        $this->db->execute(
            "UPDATE user_intent_profiles 
             SET intent = ?, niche = ?, experience_level = ?, detected_via = 'onboarding'
             WHERE user_id = ?",
            [$intent, $niche, $level, $userId]
        );
    }

    private function detectQuickWinType(string $content): string
    {
        $lower = mb_strtolower($content);
        if (str_contains($lower, 'content-ideen') || str_contains($lower, 'content ideen') || str_contains($lower, 'posting')) {
            return 'content_ideas';
        }
        if (str_contains($lower, 'nischen') || str_contains($lower, 'markt')) {
            return 'niche_analysis';
        }
        if (str_contains($lower, 'headline') || str_contains($lower, 'opt-in') || str_contains($lower, 'landing')) {
            return 'landing_page';
        }
        if (str_contains($lower, 'email') || str_contains($lower, 'betreff')) {
            return 'email_strategy';
        }
        return 'personalized_plan';
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) {
            Response::error('Nicht autorisiert', 401);
            exit;
        }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w 
             JOIN users u ON u.tenant_id = w.tenant_id 
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) {
            Response::error('Keine aktive WebApp gefunden.', 404);
            exit;
        }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
