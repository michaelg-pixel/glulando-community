<?php
/**
 * glulando.de — Onboarding Controller v3.0
 * V3: + greeting() + reset() + plan() Endpoints für 7 Verbesserungen
 *
 * Endpoints:
 * GET  /onboarding/status    → Aktuellen Stand abfragen
 * POST /onboarding/start     → Onboarding starten
 * POST /onboarding/message   → Antwort senden
 * POST /onboarding/complete  → Abschließen
 * POST /onboarding/quick-win → Quick Win generieren
 * GET  /onboarding/greeting  → Admin-Greeting + konfigurierbare Chips (V3)
 * POST /onboarding/reset     → Onboarding zurücksetzen (V3)
 * GET  /onboarding/plan      → Strategie-Plan für Dashboard-Widget (V3)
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

    // ─── GET /onboarding/status ─────────────────────────────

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
                'status' => 'not_started', 'step' => 0,
                'max_steps' => self::MAX_STEPS, 'completed' => false,
            ]);
            return;
        }

        $status = 'not_started';
        if ($intent->onboarding_completed) $status = 'completed';
        elseif ($intent->onboarding_step > 0) $status = 'in_progress';

        $webapp = $this->getWebApp($user);
        $history = $this->ai->getChatHistory($webapp->id, $user->sub, self::AGENT_KEY);

        Response::success([
            'status'    => $status,
            'step'      => (int) $intent->onboarding_step,
            'max_steps' => self::MAX_STEPS,
            'completed' => (bool) $intent->onboarding_completed,
            'answers'   => $intent->onboarding_answers ? json_decode($intent->onboarding_answers, true) : null,
            'intent'    => $intent->intent,
            'niche'     => $intent->niche,
            'level'     => $intent->experience_level,
            'quick_win' => $intent->first_quick_win_at ? true : false,
            'messages'  => $history,
        ]);
    }

    // ─── POST /onboarding/start ─────────────────────────────

    public function start(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $intent = $this->db->queryOne(
            "SELECT onboarding_completed, onboarding_step FROM user_intent_profiles WHERE user_id = ?",
            [$user->sub]
        );

        if ($intent && $intent->onboarding_completed) {
            Response::error('Onboarding bereits abgeschlossen.', 409);
        }

        if ($intent && $intent->onboarding_step > 0) {
            $history = $this->ai->getChatHistory($webapp->id, $user->sub, self::AGENT_KEY);
            Response::success([
                'step' => (int) $intent->onboarding_step, 'messages' => $history,
                'hint' => 'Onboarding läuft bereits.',
            ]);
            return;
        }

        if (!$this->credits->hasCredits($user->sub, $webapp->id, 1)) {
            Response::error('Nicht genug Credits für das Onboarding.', 402);
        }

        $agent = $this->ai->getAgent(self::AGENT_KEY, $webapp->id);
        if (!$agent) Response::error('Onboarding-Agent nicht konfiguriert.', 500);

        $userName = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$user->sub]);
        $systemPrompt = $this->buildOnboardingPrompt($agent->system_prompt, $userName->name ?? 'User', 1);

        $aiResponse = $this->ai->chat(
            $systemPrompt,
            [['role' => 'user', 'content' => 'Starte das Onboarding für mich.']],
            $agent->model ?? 'gemini-2.0-flash'
        );

        $this->credits->deduct($user->sub, $webapp->id, 'chat', 'Onboarding: Begrüßung');
        $this->ai->saveMessage($webapp->id, $user->sub, self::AGENT_KEY, 'system', 'Onboarding gestartet', 0);
        $this->ai->saveMessage($webapp->id, $user->sub, self::AGENT_KEY, 'assistant', $aiResponse['content'], $aiResponse['tokens_used'], $aiResponse['model']);

        $this->db->execute("UPDATE user_intent_profiles SET onboarding_step = 1 WHERE user_id = ?", [$user->sub]);

        Response::success([
            'step' => 1, 'message' => $aiResponse['content'],
            'credits' => $this->credits->getBalance($user->sub, $webapp->id),
        ], 'Onboarding gestartet');
    }

    // ─── POST /onboarding/message ───────────────────────────

    public function message(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        if (empty($input['message'])) Response::error('Nachricht ist erforderlich.', 422);

        $intent = $this->db->queryOne(
            "SELECT onboarding_completed, onboarding_step, onboarding_answers FROM user_intent_profiles WHERE user_id = ?",
            [$user->sub]
        );

        if (!$intent) Response::error('Bitte starte zuerst das Onboarding.', 400);
        if ($intent->onboarding_completed) Response::error('Onboarding bereits abgeschlossen.', 409);
        if ($intent->onboarding_step < 1) Response::error('Bitte starte zuerst das Onboarding.', 400);
        if (!$this->credits->hasCredits($user->sub, $webapp->id, 1)) Response::error('Nicht genug Credits.', 402);

        $currentStep = (int) $intent->onboarding_step;
        $userMessage = trim($input['message']);

        $this->ai->saveMessage($webapp->id, $user->sub, self::AGENT_KEY, 'user', $userMessage);

        $answers = $intent->onboarding_answers ? json_decode($intent->onboarding_answers, true) : [];
        $answers["step_{$currentStep}"] = $userMessage;

        $this->db->execute(
            "UPDATE user_intent_profiles SET onboarding_answers = ? WHERE user_id = ?",
            [json_encode($answers, JSON_UNESCAPED_UNICODE), $user->sub]
        );

        $agent = $this->ai->getAgent(self::AGENT_KEY, $webapp->id);
        $userName = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$user->sub]);

        $nextStep = $currentStep + 1;
        $isLastStep = $nextStep > self::MAX_STEPS;

        $systemPrompt = $isLastStep
            ? $this->buildPlanPrompt($agent->system_prompt, $userName->name ?? 'User', $answers)
            : $this->buildOnboardingPrompt($agent->system_prompt, $userName->name ?? 'User', $nextStep);

        $history = $this->ai->getChatHistory($webapp->id, $user->sub, self::AGENT_KEY, 20);
        $aiResponse = $this->ai->chat($systemPrompt, $history, $agent->model ?? 'gemini-2.0-flash');

        $this->credits->deduct($user->sub, $webapp->id, 'chat', "Onboarding: Step {$currentStep}");
        $this->ai->saveMessage($webapp->id, $user->sub, self::AGENT_KEY, 'assistant', $aiResponse['content'], $aiResponse['tokens_used'], $aiResponse['model']);

        $this->db->execute("UPDATE user_intent_profiles SET onboarding_step = ? WHERE user_id = ?", [$nextStep, $user->sub]);

        if ($isLastStep) $this->extractAndSaveProfile($user->sub, $answers);

        Response::success([
            'step' => $isLastStep ? self::MAX_STEPS : $nextStep,
            'is_plan' => $isLastStep, 'message' => $aiResponse['content'],
            'credits' => $this->credits->getBalance($user->sub, $webapp->id),
            'completed' => false,
        ], $isLastStep ? 'Startplan generiert' : 'Nächste Frage');
    }

    // ─── POST /onboarding/complete ──────────────────────────

    public function complete(array $params): void
    {
        $user = $this->getAuthUser();
        $intent = $this->db->queryOne(
            "SELECT onboarding_step, onboarding_completed FROM user_intent_profiles WHERE user_id = ?",
            [$user->sub]
        );

        if ($intent && $intent->onboarding_completed) Response::error('Onboarding bereits abgeschlossen.', 409);
        if ($intent) $this->db->execute("UPDATE user_intent_profiles SET onboarding_completed = 1 WHERE user_id = ?", [$user->sub]);
        $this->db->execute("UPDATE users SET onboarding_completed = 1 WHERE id = ?", [$user->sub]);

        // V3: Auto-add my_plan Widget nach Onboarding
        $webapp = $this->getWebApp($user);
        $exists = $this->db->queryOne(
            "SELECT id FROM user_dashboard_widgets WHERE user_id = ? AND webapp_id = ? AND widget_key = 'my_plan'",
            [$user->sub, $webapp->id]
        );
        if (!$exists) {
            $this->db->execute(
                "INSERT INTO user_dashboard_widgets (user_id, webapp_id, widget_key, position) VALUES (?, ?, 'my_plan', 0)",
                [$user->sub, $webapp->id]
            );
        }

        Response::success(['completed' => true], 'Onboarding abgeschlossen!');
    }

    // ─── POST /onboarding/quick-win ─────────────────────────

    public function quickWin(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $intent = $this->db->queryOne(
            "SELECT onboarding_step, onboarding_answers, niche, first_quick_win_at FROM user_intent_profiles WHERE user_id = ?",
            [$user->sub]
        );

        if ($intent && $intent->first_quick_win_at) {
            Response::success(['already_done' => true]);
            return;
        }

        $quickWinType = $input['type'] ?? 'personalized_plan';
        $this->db->execute(
            "UPDATE user_intent_profiles SET first_quick_win_at = NOW(), first_quick_win_type = ? WHERE user_id = ?",
            [$quickWinType, $user->sub]
        );

        Response::success(['type' => $quickWinType, 'already_done' => false], 'Quick Win gespeichert');
    }

    // ─── V3: GET /onboarding/greeting ───────────────────────

    public function greeting(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        // Admin-Greeting aus webapp_settings laden
        $settings = $this->db->queryOne(
            "SELECT onboarding_greeting, onboarding_video_url, onboarding_chips FROM webapp_settings WHERE webapp_id = ?",
            [$webapp->id]
        );

        // Admin-Name holen
        $admin = $this->db->queryOne(
            "SELECT u.name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$webapp->id]
        );

        Response::success([
            'greeting'        => $settings->onboarding_greeting ?? '',
            'video_url'       => $settings->onboarding_video_url ?? '',
            'admin_name'      => $admin->name ?? '',
            'onboarding_chips' => $settings->onboarding_chips ?? null,
        ]);
    }

    // ─── V3: POST /onboarding/reset ─────────────────────────

    public function reset(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $this->db->execute(
            "UPDATE user_intent_profiles SET onboarding_completed = 0, onboarding_step = 0, onboarding_answers = NULL, first_quick_win_at = NULL, first_quick_win_type = NULL WHERE user_id = ?",
            [$user->sub]
        );
        $this->db->execute("UPDATE users SET onboarding_completed = 0 WHERE id = ?", [$user->sub]);

        // Chat-History für Onboarding löschen
        $this->db->execute(
            "DELETE FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ?",
            [$webapp->id, $user->sub, self::AGENT_KEY]
        );

        Response::success(['reset' => true], 'Onboarding zurückgesetzt');
    }

    // ─── V3: GET /onboarding/plan ───────────────────────────

    public function plan(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $intent = $this->db->queryOne(
            "SELECT onboarding_completed, onboarding_answers, niche, first_quick_win_type FROM user_intent_profiles WHERE user_id = ?",
            [$user->sub]
        );

        if (!$intent || !$intent->onboarding_completed) {
            Response::success(['plan_summary' => null]);
            return;
        }

        // Letzten Strategie-Plan aus Chat-History holen (letzte lange Assistant-Nachricht)
        $lastPlan = $this->db->queryOne(
            "SELECT content FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ? AND role = 'assistant' AND LENGTH(content) > 200 ORDER BY created_at DESC LIMIT 1",
            [$webapp->id, $user->sub, self::AGENT_KEY]
        );

        Response::success([
            'plan_summary'   => $lastPlan->content ?? null,
            'niche'          => $intent->niche,
            'quick_win_type' => $intent->first_quick_win_type,
            'total_days'     => 7,
            'completed_days' => 0, // TODO: Track via user_plan_progress Tabelle
        ]);
    }

    // ─── System Prompt Builder ──────────────────────────────

    private function buildOnboardingPrompt(string $basePrompt, string $userName, int $step): string
    {
        $questions = [
            1 => "Frage 1: Frage was der User erreichen will. Freie Eingabe, lass ihn erzählen. Sei neugierig und ermutigend.",
            2 => "Frage 2: Frage wie viel Zeit der User pro Tag investieren kann. Biete Optionen an: unter 1 Stunde / 1-2 Stunden / mehr als 2 Stunden.",
            3 => "Frage 3: Frage nach bisheriger Erfahrung mit Online-Business. Anfänger / etwas Erfahrung / fortgeschritten.",
        ];
        $q = $questions[$step] ?? $questions[1];

        return "{$basePrompt}\n\nSCHRITT: {$step}/3\nUSER: {$userName}\n\nWICHTIG:\n- Genau EINE Frage. {$q}\n- Max 3-4 Sätze + Frage. Sprich mit du/dein. Deutsch.";
    }

    private function buildPlanPrompt(string $basePrompt, string $userName, array $answers): string
    {
        $a = json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        return "{$basePrompt}\n\nKONTEXT: {$userName} hat alle 3 Fragen beantwortet. Erstelle den 7-Tage-Startplan.\n\nANTWORTEN:\n{$a}\n\nAUFGABE:\n1. Kurze Zusammenfassung (2-3 Sätze)\n2. 7-Tage-Plan mit je EINER Aufgabe pro Tag\n3. Tag 1 = sofort machbar (Quick Win)\n4. Am Ende: \"Soll ich sofort mit Tag 1 anfangen?\"\n\nPersönlich, Deutsch, Markdown, max 400 Wörter.";
    }

    // ─── Helpers ────────────────────────────────────────────

    private function extractAndSaveProfile(int $userId, array $answers): void
    {
        $step1 = $answers['step_1'] ?? '';
        $step3 = $answers['step_3'] ?? '';

        $intent = 'explorer';
        $s1 = mb_strtolower($step1);
        if (str_contains($s1, 'geld') || str_contains($s1, 'verdien') || str_contains($s1, 'business') || str_contains($s1, 'kurs')) {
            $intent = 'business_builder';
        }

        $level = 'beginner';
        $s3 = mb_strtolower($step3);
        if (str_contains($s3, 'fortgeschritten') || str_contains($s3, 'profi')) $level = 'advanced';
        elseif (str_contains($s3, 'etwas') || str_contains($s3, 'bisschen')) $level = 'intermediate';

        $this->db->execute(
            "UPDATE user_intent_profiles SET intent = ?, niche = ?, experience_level = ?, detected_via = 'onboarding' WHERE user_id = ?",
            [$intent, mb_substr($step1, 0, 255), $level, $userId]
        );
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function getWebApp(object $user): object
    {
        $w = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $w;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
