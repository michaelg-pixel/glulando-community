<?php
/**
 * glulando.de — Course Wizard Controller v1.0
 * Interaktiver KI-Chat-Wizard fuer Kurs-Erstellung
 * 
 * POST /api/v1/admin/course-wizard/chat   → Wizard-Nachricht senden
 * POST /api/v1/admin/course-wizard/start  → Pipeline starten
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\TtsService;

class CourseWizardController
{
    private Database $db;
    private AiService $ai;

    private const PHASES = ['topic', 'audience', 'length', 'outline', 'voice', 'confirm'];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * Chat-Nachricht im Wizard verarbeiten
     */
    public function chat(array $params): void
    {
        $user = $this->getAuthUser();
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $message = trim($input['message'] ?? '');
        $phase = $input['phase'] ?? 'topic';
        $state = $input['state'] ?? [];
        $action = $input['action'] ?? null; // Button-Klick

        if ($phase === 'topic' && empty($message) && !$action) {
            // Erste Nachricht: Begruessung
            Response::success($this->greet());
            return;
        }

        $result = match ($phase) {
            'topic'    => $this->handleTopic($message, $action, $state, $webappId),
            'audience' => $this->handleAudience($message, $action, $state, $webappId),
            'length'   => $this->handleLength($message, $action, $state),
            'outline'  => $this->handleOutline($message, $action, $state, $webappId),
            'voice'    => $this->handleVoice($message, $action, $state, $webappId),
            'confirm'  => $this->handleConfirm($action, $state),
            default    => ['reply' => 'Phase nicht erkannt.', 'phase' => 'topic', 'state' => $state],
        };

        Response::success($result);
    }

    /**
     * Pipeline starten (nach Bestaetigung)
     */
    public function startPipeline(array $params): void
    {
        $user = $this->getAuthUser();
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $state = $input['state'] ?? [];

        if (empty($state['topic']) || empty($state['outline'])) {
            Response::error('Kurs-Daten unvollstaendig. Bitte Wizard abschliessen.', 422);
            return;
        }

        // Weiterleiten an bestehende Pipeline
        $pipelineInput = [
            'topic'        => $state['topic'],
            'chapters'     => count($state['outline']),
            'level'        => $state['level'] ?? 'beginner',
            'niche'        => $state['audience'] ?? '',
            'voice_provider' => $state['voice_provider'] ?? 'google',
            'voice_config' => $state['voice_config'] ?? [],
            'outline'      => $state['outline'],
        ];

        // Pipeline via internen API-Call simulieren
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['_RAW_INPUT'] = json_encode($pipelineInput);

        $ctrl = new CourseGeneratorController();
        $ctrl->generateComplete($params);
    }

    // ═══════════════════════════════════════════════════════════
    // PHASE HANDLERS
    // ═══════════════════════════════════════════════════════════

    private function greet(): array
    {
        return [
            'reply' => "Willkommen beim Kurs-Creator! 🎬\n\nIch helfe dir Schritt fuer Schritt, einen kompletten Videokurs zu erstellen — mit Skripten, Voice-Over und Videos.\n\nWas ist dein Thema? Beschreib es kurz oder ich schlage dir etwas vor.",
            'phase' => 'topic',
            'state' => [],
            'buttons' => [
                ['label' => '💡 Themen-Ideen zeigen', 'action' => 'suggest_topics'],
            ],
        ];
    }

    private function handleTopic(string $msg, ?string $action, array $state, int $wid): array
    {
        if ($action === 'suggest_topics') {
            $suggestions = $this->aiSuggest($wid, 'topic_ideas',
                'Schlage 4 profitable Online-Kurs-Themen vor. Antworte NUR als JSON-Array mit Strings. Keine Erklaerung.');
            return [
                'reply' => "Hier sind ein paar Ideen — klick eins an oder nenn dein eigenes Thema:",
                'phase' => 'topic',
                'state' => $state,
                'options' => $suggestions,
            ];
        }

        if ($action && str_starts_with($action, 'select:')) {
            $msg = substr($action, 7);
        }

        if (empty($msg)) {
            return ['reply' => 'Bitte nenn mir ein Thema fuer deinen Kurs.', 'phase' => 'topic', 'state' => $state];
        }

        $state['topic'] = $msg;

        // KI generiert Zielgruppen-Vorschlaege
        $audiences = $this->aiSuggest($wid, 'audiences',
            "Fuer den Online-Kurs \"{$msg}\": Schlage 4 passende Zielgruppen vor. NUR JSON-Array mit Strings.");

        return [
            'reply' => "Super Thema! **{$msg}** 🎯\n\nWer ist die Zielgruppe? Waehle eine oder beschreib deine eigene:",
            'phase' => 'audience',
            'state' => $state,
            'options' => $audiences,
        ];
    }

    private function handleAudience(string $msg, ?string $action, array $state, int $wid): array
    {
        if ($action && str_starts_with($action, 'select:')) {
            $msg = substr($action, 7);
        }
        if (empty($msg)) {
            return ['reply' => 'Fuer wen ist der Kurs? Beschreib deine Zielgruppe.', 'phase' => 'audience', 'state' => $state];
        }

        $state['audience'] = $msg;

        return [
            'reply' => "Zielgruppe: **{$msg}** ✅\n\nWie umfangreich soll der Kurs sein?",
            'phase' => 'length',
            'state' => $state,
            'buttons' => [
                ['label' => '⚡ Kompakt (3 Kapitel)', 'action' => 'chapters:3'],
                ['label' => '📚 Standard (5 Kapitel)', 'action' => 'chapters:5'],
                ['label' => '🎓 Ausfuehrlich (7 Kapitel)', 'action' => 'chapters:7'],
                ['label' => '🏆 Masterclass (10 Kapitel)', 'action' => 'chapters:10'],
            ],
        ];
    }

    private function handleLength(string $msg, ?string $action, array $state): array
    {
        $chapters = 5;
        if ($action && str_starts_with($action, 'chapters:')) {
            $chapters = (int)substr($action, 9);
        } elseif (preg_match('/(\d+)/', $msg, $m)) {
            $chapters = (int)$m[1];
        }
        $chapters = max(3, min(15, $chapters));
        $state['chapters'] = $chapters;

        return [
            'reply' => "**{$chapters} Kapitel** — wird erstellt! ⏳\n\nIch generiere jetzt die Gliederung...",
            'phase' => 'outline',
            'state' => $state,
            'auto_action' => 'generate_outline',
        ];
    }

    private function handleOutline(string $msg, ?string $action, array $state, int $wid): array
    {
        if ($action === 'generate_outline') {
            return $this->generateOutline($state, $wid);
        }

        if ($action === 'accept_outline') {
            return $this->transitionToVoice($state, $wid);
        }

        if ($action === 'regenerate_outline') {
            return $this->generateOutline($state, $wid);
        }

        if ($action && str_starts_with($action, 'edit_chapter:')) {
            $idx = (int)substr($action, 13);
            if (!empty($msg) && isset($state['outline'][$idx])) {
                $state['outline'][$idx]['title'] = $msg;
            }
            return [
                'reply' => "Kapitel " . ($idx + 1) . " aktualisiert! ✏️\n\nNoch Aenderungen oder passt alles?",
                'phase' => 'outline',
                'state' => $state,
                'outline' => $state['outline'],
                'buttons' => [
                    ['label' => '✅ Passt so!', 'action' => 'accept_outline'],
                    ['label' => '🔄 Neu generieren', 'action' => 'regenerate_outline'],
                ],
            ];
        }

        // Freitext-Aenderung
        if (!empty($msg) && !empty($state['outline'])) {
            $state = $this->applyOutlineEdit($msg, $state, $wid);
            return [
                'reply' => "Gliederung angepasst! ✏️",
                'phase' => 'outline',
                'state' => $state,
                'outline' => $state['outline'],
                'buttons' => [
                    ['label' => '✅ Passt so!', 'action' => 'accept_outline'],
                    ['label' => '🔄 Neu generieren', 'action' => 'regenerate_outline'],
                ],
            ];
        }

        return ['reply' => 'Moechtest du die Gliederung aendern?', 'phase' => 'outline', 'state' => $state];
    }

    private function handleVoice(string $msg, ?string $action, array $state, int $wid): array
    {
        if ($action && str_starts_with($action, 'voice:')) {
            $state['voice_provider'] = substr($action, 6);

            $chapterCount = count($state['outline'] ?? []);
            $credits = $this->estimateCredits($chapterCount, $state['voice_provider']);

            return [
                'reply' => "Stimme: **" . $this->voiceLabel($state['voice_provider']) . "** 🎤\n\n📊 **Zusammenfassung:**\n• Thema: {$state['topic']}\n• Zielgruppe: {$state['audience']}\n• Kapitel: {$chapterCount}\n• Geschaetzte Credits: {$credits}\n\nSoll ich den Kurs jetzt erstellen?",
                'phase' => 'confirm',
                'state' => $state,
                'buttons' => [
                    ['label' => '🚀 Kurs erstellen!', 'action' => 'confirm_create', 'primary' => true],
                    ['label' => '← Zurueck', 'action' => 'back_to_voice'],
                ],
            ];
        }

        return $this->transitionToVoice($state, $wid);
    }

    private function handleConfirm(?string $action, array $state): array
    {
        if ($action === 'back_to_voice') {
            return ['reply' => 'Welche Stimme moechtest du?', 'phase' => 'voice', 'state' => $state,
                'buttons' => $this->voiceButtons()];
        }

        if ($action === 'confirm_create') {
            return [
                'reply' => "Kurs wird erstellt... 🚀\n\nDas kann 3-10 Minuten dauern. Du kannst diese Seite offen lassen.",
                'phase' => 'creating',
                'state' => $state,
                'trigger_pipeline' => true,
            ];
        }

        return ['reply' => 'Soll ich den Kurs erstellen?', 'phase' => 'confirm', 'state' => $state];
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

    private function generateOutline(array $state, int $wid): array
    {
        $topic = $state['topic'] ?? '';
        $audience = $state['audience'] ?? '';
        $chapters = $state['chapters'] ?? 5;

        $prompt = "Erstelle eine Kurs-Gliederung fuer: \"{$topic}\"\nZielgruppe: {$audience}\nKapitel: {$chapters}\n\nAntworte NUR als JSON-Array:\n[{\"title\": \"Kapitel 1: ...\", \"description\": \"Was gelernt wird\"}]";

        try {
            $result = $this->ai->chat('Du bist ein Kurs-Experte. Antworte NUR mit validem JSON.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid);

            $outline = $this->parseJson($result['content']);
            if (!$outline || !is_array($outline)) {
                $outline = $this->fallbackOutline($topic, $chapters);
            }
        } catch (\Throwable $e) {
            $outline = $this->fallbackOutline($topic, $chapters);
        }

        $state['outline'] = $outline;

        return [
            'reply' => "Hier ist deine Kurs-Gliederung — du kannst Kapitel anklicken zum Bearbeiten:",
            'phase' => 'outline',
            'state' => $state,
            'outline' => $outline,
            'buttons' => [
                ['label' => '✅ Passt so!', 'action' => 'accept_outline'],
                ['label' => '🔄 Neu generieren', 'action' => 'regenerate_outline'],
            ],
        ];
    }

    private function transitionToVoice(array $state, int $wid): array
    {
        $providers = TtsService::availableProviders($wid);
        if (empty($providers)) {
            $state['voice_provider'] = 'google';
            return $this->handleVoice('', 'voice:google', $state, $wid);
        }

        return [
            'reply' => "Gliederung steht! 📝\n\nWelche Stimme soll dein Kurs haben?",
            'phase' => 'voice',
            'state' => $state,
            'buttons' => $this->voiceButtons($providers),
        ];
    }

    private function voiceButtons(array $providers = ['elevenlabs', 'openai', 'google']): array
    {
        $meta = [
            'elevenlabs' => ['label' => '🎤 ElevenLabs (Premium)', 'action' => 'voice:elevenlabs'],
            'openai'     => ['label' => '🔊 OpenAI TTS (Gut)', 'action' => 'voice:openai'],
            'google'     => ['label' => '🌐 Google TTS (Standard)', 'action' => 'voice:google'],
        ];
        return array_values(array_filter(
            array_map(fn($p) => $meta[$p] ?? null, $providers)
        ));
    }

    private function voiceLabel(string $p): string
    {
        return match ($p) { 'elevenlabs' => 'ElevenLabs Premium', 'openai' => 'OpenAI TTS', default => 'Google TTS' };
    }

    private function aiSuggest(int $wid, string $key, string $prompt): array
    {
        try {
            $result = $this->ai->chat('Antworte NUR mit einem JSON-Array von Strings. Kein Markdown.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid, 0.9, 512);
            $parsed = $this->parseJson($result['content']);
            if (is_array($parsed) && count($parsed) > 0) return array_slice($parsed, 0, 4);
        } catch (\Throwable $e) { /* Fallback */ }

        return match ($key) {
            'topic_ideas' => ['Social Media Marketing', 'Persoenlichkeitsentwicklung', 'Excel fuer Einsteiger', 'Fotografie Grundlagen'],
            'audiences'   => ['Einsteiger', 'Fortgeschrittene', 'Unternehmer', 'Studenten'],
            default       => [],
        };
    }

    private function applyOutlineEdit(string $msg, array $state, int $wid): array
    {
        try {
            $outlineJson = json_encode($state['outline']);
            $prompt = "Aktuelle Gliederung: {$outlineJson}\n\nAenderungswunsch: \"{$msg}\"\n\nGib die KOMPLETTE aktualisierte Gliederung als JSON-Array zurueck.";
            $result = $this->ai->chat('Du bist ein Kurs-Editor. Antworte NUR mit JSON-Array.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid);
            $newOutline = $this->parseJson($result['content']);
            if (is_array($newOutline) && count($newOutline) > 0) $state['outline'] = $newOutline;
        } catch (\Throwable $e) { /* keep old outline */ }
        return $state;
    }

    private function fallbackOutline(string $topic, int $count): array
    {
        $outline = [];
        for ($i = 1; $i <= $count; $i++) {
            $outline[] = ['title' => "Kapitel {$i}: {$topic} — Teil {$i}", 'description' => "Inhalt folgt"];
        }
        return $outline;
    }

    private function estimateCredits(int $chapters, string $provider): int
    {
        $per = match ($provider) { 'elevenlabs' => 12, 'openai' => 9, default => 7 };
        return 1 + ($chapters * $per);
    }

    private function parseJson(string $content): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', $content);
        $clean = preg_replace('/\s*```$/m', '', trim($clean));
        $parsed = json_decode($clean, true);
        if (!$parsed && preg_match('/[\[\{][\s\S]*[\]\}]/m', $clean, $m)) {
            $parsed = json_decode($m[0], true);
        }
        return $parsed;
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
