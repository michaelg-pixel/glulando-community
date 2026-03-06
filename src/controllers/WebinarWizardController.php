<?php
/**
 * glulando.de — Webinar Wizard Controller v1.0
 * Interaktiver KI-Chat-Wizard fuer komplette Webinar-Erstellung
 * 
 * Phasen: topic → audience → offer → outline → conversion → schedule → confirm → create
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class WebinarWizardController
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public function chat(array $params): void
    {
        $user = $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $message = trim($input['message'] ?? '');
        $phase   = $input['phase'] ?? 'topic';
        $state   = $input['state'] ?? [];
        $action  = $input['action'] ?? null;

        if ($phase === 'topic' && empty($message) && !$action) {
            Response::success($this->greet());
            return;
        }

        $result = match ($phase) {
            'topic'      => $this->handleTopic($message, $action, $state, $wid),
            'audience'   => $this->handleAudience($message, $action, $state, $wid),
            'offer'      => $this->handleOffer($message, $action, $state),
            'outline'    => $this->handleOutline($message, $action, $state, $wid),
            'conversion' => $this->handleConversion($message, $action, $state, $wid),
            'schedule'   => $this->handleSchedule($message, $action, $state),
            'confirm'    => $this->handleConfirm($action, $state),
            default      => ['reply' => 'Phase nicht erkannt.', 'phase' => 'topic', 'state' => $state],
        };

        Response::success($result);
    }

    /**
     * Webinar komplett anlegen nach Wizard-Bestaetigung
     */
    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $s = $input['state'] ?? [];

        if (empty($s['topic']) || empty($s['outline'])) {
            Response::error('Daten unvollstaendig.', 422);
            return;
        }

        $slug = $this->generateSlug($s['topic']);
        $duration = (int)($s['duration'] ?? 60);
        $ctaTs = (int)(($s['cta_timestamp'] ?? ($duration * 0.65)) * 60);
        $offerTs = (int)(($s['offer_timestamp'] ?? ($duration * 0.75)) * 60);
        $scarcityTs = (int)(($s['scarcity_at_minute'] ?? ($duration * 0.85)) * 60);

        // Webinar anlegen
        $webinarId = $this->db->insert('webinars', [
            'webapp_id'           => $wid,
            'title'               => $s['topic'],
            'description'         => $s['description'] ?? '',
            'type'                => $s['type'] ?? 'evergreen',
            'duration_minutes'    => $duration,
            'status'              => 'upcoming',
            'slug'                => $slug,
            'cta_text'            => $s['cta_text'] ?? 'Sichere dir jetzt deinen Platz!',
            'cta_button_text'     => $s['cta_button_text'] ?? 'Jetzt kaufen',
            'cta_url'             => $s['cta_url'] ?? '',
            'cta_timestamp'       => $ctaTs,
            'offer_title'         => $s['offer_title'] ?? '',
            'offer_price'         => $s['offer_price'] ?? null,
            'offer_url'           => $s['offer_url'] ?? '',
            'offer_timestamp'     => $offerTs,
            'chat_enabled'        => 1,
            'fake_viewer_count'   => (int)($s['fake_viewers'] ?? 150),
            'fake_viewer_growth'  => (float)($s['fake_viewer_growth'] ?? 0.15),
            'scarcity_text'       => $s['scarcity_text'] ?? '',
            'scarcity_at_second'  => $scarcityTs,
            'seats_total'         => (int)($s['seats_total'] ?? 100),
            'seats_display'       => (int)($s['seats_display'] ?? 87),
            'exit_popup_enabled'  => !empty($s['exit_popup_text']) ? 1 : 0,
            'exit_popup_text'     => $s['exit_popup_text'] ?? '',
            'replay_available'    => 1,
            'registration_required' => ($s['type'] ?? 'evergreen') === 'live' ? 1 : 0,
            'landing_template'    => 'classic',
            'landing_config'      => json_encode($s['landing_config'] ?? []),
        ]);

        // Fake-Chats anlegen
        $chats = $s['fake_chats'] ?? [];
        foreach ($chats as $c) {
            if (empty($c['name']) || empty($c['message'])) continue;
            $this->db->insert('webinar_fake_chats', [
                'webinar_id'     => $webinarId,
                'name'           => $c['name'],
                'message'        => $c['message'],
                'show_at_second' => (int)($c['show_at_second'] ?? 0),
            ]);
        }

        // Evergreen Schedule
        if (($s['type'] ?? 'evergreen') === 'evergreen' && !empty($s['schedule_times'])) {
            $this->db->execute(
                "UPDATE webinars SET evergreen_schedule = ? WHERE id = ?",
                [json_encode($s['schedule_times']), $webinarId]
            );
        }

        // Scheduled_at fuer Live
        if (($s['type'] ?? 'evergreen') === 'live' && !empty($s['scheduled_at'])) {
            $this->db->execute(
                "UPDATE webinars SET scheduled_at = ? WHERE id = ?",
                [$s['scheduled_at'], $webinarId]
            );
        }

        Response::success([
            'webinar_id' => $webinarId,
            'slug'       => $slug,
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // PHASE HANDLERS
    // ═══════════════════════════════════════════════════════════

    private function greet(): array
    {
        return [
            'reply' => "Willkommen beim Webinar-Creator! 🎙️\n\nIch erstelle mit dir Schritt fuer Schritt ein komplettes Webinar — mit Conversion-optimierter Gliederung, Landing Page, Fake-Chat, CTA-Timing und Terminplanung.\n\nWas ist dein Webinar-Thema?",
            'phase' => 'topic',
            'state' => [],
            'buttons' => [
                ['label' => '💡 Themen-Ideen', 'action' => 'suggest_topics'],
            ],
        ];
    }

    private function handleTopic(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'suggest_topics') {
            $ideas = $this->aiSuggest($wid,
                'Schlage 4 profitable Webinar-Themen fuer Coaches/Berater vor die gut konvertieren. NUR JSON-Array mit Strings.');
            return ['reply' => "Hier ein paar Ideen — oder nenn dein eigenes:", 'phase' => 'topic', 'state' => $s, 'options' => $ideas];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Bitte nenn mir dein Webinar-Thema.', 'phase' => 'topic', 'state' => $s];

        $s['topic'] = $msg;
        $audiences = $this->aiSuggest($wid,
            "Fuer das Webinar \"{$msg}\": Schlage 4 Zielgruppen vor. NUR JSON-Array mit Strings.");

        return [
            'reply' => "Starkes Thema: **{$msg}** 🎯\n\nWer soll das Webinar sehen?",
            'phase' => 'audience', 'state' => $s, 'options' => $audiences,
        ];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Wer ist deine Zielgruppe?', 'phase' => 'audience', 'state' => $s];

        $s['audience'] = $msg;
        return [
            'reply' => "Zielgruppe: **{$msg}** ✅\n\nWas verkaufst du am Ende des Webinars? Beschreib dein Angebot und den Preis — oder ueberspring es.",
            'phase' => 'offer', 'state' => $s,
            'buttons' => [['label' => '⏩ Ueberspringen', 'action' => 'skip_offer']],
        ];
    }

    private function handleOffer(string $msg, ?string $action, array $s): array
    {
        if ($action === 'skip_offer') {
            $s['offer_title'] = '';
            $s['offer_price'] = '';
        } elseif (!empty($msg)) {
            // KI-Parse: Titel + Preis aus Freitext extrahieren
            $s['offer_raw'] = $msg;
            if (preg_match('/(\d+)\s*€/', $msg, $m)) $s['offer_price'] = $m[1];
            $s['offer_title'] = $msg;
        } else {
            return ['reply' => 'Was ist dein Angebot? Oder ueberspringe diesen Schritt.', 'phase' => 'offer', 'state' => $s];
        }

        return [
            'reply' => "Angebot notiert! 💰\n\nWie lang soll das Webinar sein?",
            'phase' => 'outline', 'state' => $s,
            'buttons' => [
                ['label' => '⚡ 30 Min', 'action' => 'duration:30'],
                ['label' => '📺 45 Min', 'action' => 'duration:45'],
                ['label' => '🎬 60 Min', 'action' => 'duration:60', 'primary' => true],
                ['label' => '🏆 90 Min', 'action' => 'duration:90'],
            ],
        ];
    }

    private function handleOutline(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'duration:')) {
            $s['duration'] = (int)substr($action, 9);
            return ['reply' => "**{$s['duration']} Minuten** — generiere jetzt die Webinar-Gliederung... ⏳", 'phase' => 'outline', 'state' => $s, 'auto_action' => 'generate_outline'];
        }

        if ($action === 'generate_outline' || $action === 'regenerate_outline') {
            return $this->generateOutline($s, $wid);
        }

        if ($action === 'accept_outline') {
            return $this->transitionToConversion($s, $wid);
        }

        if ($action && str_starts_with($action, 'edit_chapter:')) {
            $idx = (int)substr($action, 13);
            if (!empty($msg) && isset($s['outline'][$idx])) $s['outline'][$idx]['title'] = $msg;
            return ['reply' => "Abschnitt " . ($idx + 1) . " aktualisiert! ✏️", 'phase' => 'outline', 'state' => $s, 'outline' => $s['outline'],
                'buttons' => [['label' => '✅ Passt!', 'action' => 'accept_outline'], ['label' => '🔄 Neu', 'action' => 'regenerate_outline']]];
        }

        if (!empty($msg) && !empty($s['outline'])) {
            $s = $this->applyOutlineEdit($msg, $s, $wid);
            return ['reply' => "Angepasst! ✏️", 'phase' => 'outline', 'state' => $s, 'outline' => $s['outline'],
                'buttons' => [['label' => '✅ Passt!', 'action' => 'accept_outline'], ['label' => '🔄 Neu', 'action' => 'regenerate_outline']]];
        }

        return ['reply' => 'Wie lang soll das Webinar sein?', 'phase' => 'outline', 'state' => $s,
            'buttons' => [['label' => '30 Min', 'action' => 'duration:30'], ['label' => '60 Min', 'action' => 'duration:60']]];
    }

    private function handleConversion(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'generate_conversion') {
            return $this->generateConversion($s, $wid);
        }
        if ($action === 'accept_conversion') {
            return [
                'reply' => "Conversion-Elemente stehen! 🔥\n\nWelcher Typ soll dein Webinar sein?",
                'phase' => 'schedule', 'state' => $s,
                'buttons' => [
                    ['label' => '🔄 Evergreen (automatisch)', 'action' => 'type:evergreen', 'primary' => true],
                    ['label' => '📡 Live (fester Termin)', 'action' => 'type:live'],
                ],
            ];
        }
        return $this->transitionToConversion($s, $wid);
    }

    private function handleSchedule(string $msg, ?string $action, array $s): array
    {
        if ($action && str_starts_with($action, 'type:')) {
            $s['type'] = substr($action, 5);
            if ($s['type'] === 'evergreen') {
                $s['schedule_times'] = ['10:00', '14:00', '18:00', '20:00'];
                return $this->showSummary($s);
            }
            return ['reply' => "Wann findet das Live-Webinar statt? (z.B. 2026-03-15 19:00)", 'phase' => 'schedule', 'state' => $s];
        }
        if (!empty($msg)) {
            $s['scheduled_at'] = $msg;
            return $this->showSummary($s);
        }
        return ['reply' => 'Bitte waehle den Webinar-Typ.', 'phase' => 'schedule', 'state' => $s];
    }

    private function handleConfirm(?string $action, array $s): array
    {
        if ($action === 'back') return ['reply' => 'Typ waehlen:', 'phase' => 'schedule', 'state' => $s,
            'buttons' => [['label' => '🔄 Evergreen', 'action' => 'type:evergreen'], ['label' => '📡 Live', 'action' => 'type:live']]];
        if ($action === 'confirm_create') {
            return ['reply' => "Webinar wird erstellt... 🚀", 'phase' => 'creating', 'state' => $s, 'trigger_create' => true];
        }
        return ['reply' => 'Soll ich das Webinar jetzt erstellen?', 'phase' => 'confirm', 'state' => $s];
    }

    // ═══════════════════════════════════════════════════════════
    // GENERATORS
    // ═══════════════════════════════════════════════════════════

    private function generateOutline(array $s, int $wid): array
    {
        $topic = $s['topic'] ?? '';
        $audience = $s['audience'] ?? '';
        $duration = $s['duration'] ?? 60;
        $offer = $s['offer_title'] ?? '';

        $prompt = "Erstelle eine hochkonvertierende Webinar-Gliederung.\nThema: \"{$topic}\"\nZielgruppe: {$audience}\nDauer: {$duration} Min\nAngebot: {$offer}\n\nStruktur MUSS folgen: Hook (5min) → Problem (10min) → Loesung/Content (Hauptteil) → Social Proof → Pitch/CTA → Bonus/Scarcity → Q&A.\n\nAntworte NUR als JSON-Array:\n[{\"title\": \"...\", \"description\": \"...\", \"minutes\": 5}]";

        try {
            $result = $this->ai->chat('Du bist ein Webinar-Conversion-Experte. Antworte NUR mit JSON.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid);
            $outline = $this->parseJson($result['content']);
            if (!$outline || !is_array($outline)) $outline = $this->fallbackOutline($duration);
        } catch (\Throwable $e) {
            $outline = $this->fallbackOutline($duration);
        }

        $s['outline'] = $outline;
        return [
            'reply' => "Hier ist deine Webinar-Gliederung — klicke zum Bearbeiten:",
            'phase' => 'outline', 'state' => $s, 'outline' => $outline,
            'buttons' => [['label' => '✅ Passt!', 'action' => 'accept_outline'], ['label' => '🔄 Neu generieren', 'action' => 'regenerate_outline']],
        ];
    }

    private function generateConversion(array $s, int $wid): array
    {
        $topic = $s['topic'] ?? '';
        $offer = $s['offer_title'] ?? '';
        $price = $s['offer_price'] ?? '';
        $duration = $s['duration'] ?? 60;

        $prompt = "Generiere Conversion-Elemente fuer ein Webinar.\nThema: \"{$topic}\"\nAngebot: {$offer} ({$price}€)\nDauer: {$duration}min\n\nAntworte NUR als JSON:\n{\"cta_text\": \"...\", \"cta_button_text\": \"...\", \"scarcity_text\": \"Nur noch X Plaetze...\", \"exit_popup_text\": \"...\", \"fake_viewers\": 150, \"seats_total\": 100, \"seats_display\": 87, \"description\": \"Webinar-Beschreibung (2 Saetze)\", \"fake_chats\": [{\"name\": \"...\", \"message\": \"...\", \"show_at_second\": 60}]}";

        try {
            $result = $this->ai->chat('Du bist ein Conversion-Experte. Antworte NUR mit JSON.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid);
            $conv = $this->parseJson($result['content']);
        } catch (\Throwable $e) {
            $conv = null;
        }

        if (!$conv) {
            $conv = ['cta_text' => 'Sichere dir jetzt deinen Platz!', 'cta_button_text' => 'Jetzt kaufen',
                'scarcity_text' => 'Nur noch wenige Plaetze verfuegbar!', 'exit_popup_text' => 'Warte! Dein Bonus wartet noch auf dich.',
                'fake_viewers' => 150, 'seats_total' => 100, 'seats_display' => 87, 'description' => $topic,
                'fake_chats' => [['name' => 'Anna M.', 'message' => 'Das ist genau was ich gesucht habe!', 'show_at_second' => 120]]];
        }

        $s = array_merge($s, $conv);

        $chatCount = count($s['fake_chats'] ?? []);
        return [
            'reply' => "Conversion-Elemente generiert! 🔥\n\n• **CTA:** {$conv['cta_text']}\n• **Button:** {$conv['cta_button_text']}\n• **Scarcity:** {$conv['scarcity_text']}\n• **Fake Viewer:** {$conv['fake_viewers']}\n• **Plaetze:** {$conv['seats_display']}/{$conv['seats_total']}\n• **Chat-Nachrichten:** {$chatCount}\n• **Exit-Popup:** {$conv['exit_popup_text']}\n\nPasst das so?",
            'phase' => 'conversion', 'state' => $s,
            'buttons' => [['label' => '✅ Perfekt!', 'action' => 'accept_conversion', 'primary' => true], ['label' => '🔄 Neu generieren', 'action' => 'generate_conversion']],
        ];
    }

    private function transitionToConversion(array $s, int $wid): array
    {
        return ['reply' => "Gliederung steht! 📝\n\nJetzt generiere ich CTA, Scarcity, Fake-Chat und Exit-Popup...", 'phase' => 'conversion', 'state' => $s, 'auto_action' => 'generate_conversion'];
    }

    private function showSummary(array $s): array
    {
        $type = ($s['type'] ?? 'evergreen') === 'live' ? 'Live' : 'Evergreen';
        $sections = count($s['outline'] ?? []);
        $chats = count($s['fake_chats'] ?? []);
        $price = $s['offer_price'] ?? '-';

        return [
            'reply' => "📊 **Zusammenfassung:**\n\n• **Thema:** {$s['topic']}\n• **Zielgruppe:** {$s['audience']}\n• **Dauer:** {$s['duration']} Min\n• **Typ:** {$type}\n• **Angebot:** {$s['offer_title']} ({$price}€)\n• **Abschnitte:** {$sections}\n• **Chat-Nachrichten:** {$chats}\n• **CTA:** {$s['cta_text']}\n\nSoll ich das Webinar jetzt erstellen?",
            'phase' => 'confirm', 'state' => $s,
            'buttons' => [['label' => '🚀 Webinar erstellen!', 'action' => 'confirm_create', 'primary' => true], ['label' => '← Zurueck', 'action' => 'back']],
        ];
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

    private function fallbackOutline(int $duration): array
    {
        return [
            ['title' => 'Hook & Begruessung', 'description' => 'Aufmerksamkeit gewinnen, Versprechen geben', 'minutes' => 5],
            ['title' => 'Das Problem', 'description' => 'Schmerzpunkte der Zielgruppe ansprechen', 'minutes' => (int)($duration * 0.15)],
            ['title' => 'Die Loesung', 'description' => 'Methode/Framework vorstellen', 'minutes' => (int)($duration * 0.35)],
            ['title' => 'Social Proof', 'description' => 'Ergebnisse und Testimonials', 'minutes' => (int)($duration * 0.1)],
            ['title' => 'Das Angebot', 'description' => 'Pitch mit klarem CTA', 'minutes' => (int)($duration * 0.15)],
            ['title' => 'Bonus & Scarcity', 'description' => 'Verknappung und Extra-Anreize', 'minutes' => (int)($duration * 0.1)],
            ['title' => 'Q&A & Abschluss', 'description' => 'Fragen beantworten, letzter CTA', 'minutes' => (int)($duration * 0.1)],
        ];
    }

    private function aiSuggest(int $wid, string $prompt): array
    {
        try {
            $result = $this->ai->chat('Antworte NUR mit einem JSON-Array von Strings. Kein Markdown.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid, 0.9, 512);
            $parsed = $this->parseJson($result['content']);
            if (is_array($parsed) && count($parsed) > 0) return array_slice($parsed, 0, 4);
        } catch (\Throwable $e) {}
        return ['Webinar-Funnel fuer Coaches', 'Social Media Kundengewinnung', 'Passives Einkommen aufbauen', 'Mindset & Erfolg'];
    }

    private function applyOutlineEdit(string $msg, array $s, int $wid): array
    {
        try {
            $json = json_encode($s['outline']);
            $result = $this->ai->chat('Du bist ein Webinar-Editor. Antworte NUR mit JSON-Array.', [
                ['role' => 'user', 'content' => "Gliederung: {$json}\nAenderung: \"{$msg}\"\nGib die komplette aktualisierte Gliederung zurueck."]
            ], '', $wid);
            $new = $this->parseJson($result['content']);
            if (is_array($new) && count($new) > 0) $s['outline'] = $new;
        } catch (\Throwable $e) {}
        return $s;
    }

    private function generateSlug(string $title): string
    {
        $slug = strtolower(trim($title));
        $slug = preg_replace('/[^a-z0-9\-]/', '-', $slug);
        $slug = preg_replace('/-+/', '-', $slug);
        return substr(trim($slug, '-'), 0, 120) . '-' . substr(uniqid(), -5);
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
