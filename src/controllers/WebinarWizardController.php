<?php
/**
 * glulando.de — Webinar Wizard Controller v3.1
 * v3.1: Intelligenter Freitext-Handler in JEDER Phase (KI interpretiert)
 * v3.0: Nur Evergreen + Skript + Qdrant + draft
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\WebinarIndexService;

class WebinarWizardController
{
    private Database $db;
    private AiService $ai;
    private RagService $rag;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->rag = new RagService();
    }

    private function getRagContext(int $wid, array $state, string $extra = ''): string
    {
        $parts = array_filter([$state['topic'] ?? '', $state['audience'] ?? '',
            $state['offer_title'] ?? '', $extra]);
        if (empty($parts)) return '';
        try {
            $chunks = $this->rag->retrieve($wid, implode(' ', $parts));
            return empty($chunks) ? '' : $this->rag->buildContextBlock($chunks);
        } catch (\Throwable $e) { return ''; }
    }

    // ═══════════════════════════════════════════════════════════
    // UNIVERSELLER KI-INTERPRETER — Kern der Flexibilitaet
    // ═══════════════════════════════════════════════════════════

    /**
     * Interpretiert freien Text in jeder Phase.
     * Die KI entscheidet:
     *   - Was der User will (aendern, ueberspringen, zurueck, frage stellen)
     *   - Welche State-Aenderungen noetig sind
     *   - Wie geantwortet wird
     *
     * Gibt ein fertiges Response-Array zurueck.
     */
    private function aiInterpret(string $msg, string $phase, array $s, int $wid): array
    {
        $stateJson = json_encode($s, JSON_UNESCAPED_UNICODE);

        $system = "Du bist der Webinar-Wizard-Assistent. Du interpretierst freie User-Eingaben im Kontext der aktuellen Phase.

AKTUELLE PHASE: {$phase}
AKTUELLER STATE: {$stateJson}

PHASEN-REIHENFOLGE: topic → audience → offer → outline → conversion → confirm

DEINE AUFGABE: Analysiere was der User will und antworte NUR mit JSON:
{
  \"intent\": \"modify_state|skip_element|go_back|ask_question|change_phase|general_chat\",
  \"reply\": \"Deine freundliche Antwort an den User (Deutsch, kurz, 2-3 Saetze)\",
  \"state_changes\": {\"key\": \"neuer_wert\"},
  \"next_phase\": \"gleiche_phase_oder_andere\",
  \"buttons\": [{\"label\": \"...\", \"action\": \"...\"}]
}

BEISPIELE:
- 'Ich will keinen Fake Chat' → intent: modify_state, state_changes: {\"fake_chats\": [], \"no_fake_chat\": true}, reply: 'Kein Problem, Fake-Chat ist raus!'
- 'Kann ich den CTA-Text aendern?' → intent: ask_question, reply: 'Klar! Wie soll der CTA-Text lauten?'
- 'Ich moechte nochmal zur Gliederung' → intent: go_back, next_phase: 'outline'
- 'Weniger Zuschauer, 50 reichen' → intent: modify_state, state_changes: {\"fake_viewers\": 50}
- 'Was bedeutet Scarcity?' → intent: general_chat, reply: 'Scarcity erzeugt Dringlichkeit...'
- 'Mach ohne Scarcity' → intent: modify_state, state_changes: {\"scarcity_text\": \"\", \"scarcity_at_second\": 0}
- 'Statt 10 nur 5 Minuten CTA' → intent: modify_state, state_changes: {\"cta_expires_after\": 300}
- 'Das Thema nochmal aendern' → intent: change_phase, next_phase: 'topic'

REGELN:
- Sei flexibel und hilfsbereit
- Wenn der User etwas deaktivieren/entfernen will, setze es auf leer/0/false
- Wenn unklar, frage freundlich nach
- Buttons sind optional, nur wenn sinnvoll
- next_phase nur setzen wenn der User die Phase wechseln will";

        try {
            $result = $this->ai->chat($system, [
                ['role' => 'user', 'content' => "User sagt: \"{$msg}\""]
            ], '', $wid, 0.3, 500);

            $parsed = $this->parseJson($result['content'] ?? '');
            if (!$parsed || empty($parsed['reply'])) {
                return $this->aiInterpretFallback($msg, $phase, $s, $wid);
            }

            // State-Aenderungen anwenden
            if (!empty($parsed['state_changes']) && is_array($parsed['state_changes'])) {
                foreach ($parsed['state_changes'] as $key => $val) {
                    $s[$key] = $val;
                }
            }

            $nextPhase = $parsed['next_phase'] ?? $phase;
            // Validierung: nur erlaubte Phasen
            $validPhases = ['topic','audience','offer','outline','conversion','confirm'];
            if (!in_array($nextPhase, $validPhases)) $nextPhase = $phase;

            $response = [
                'reply' => $parsed['reply'],
                'phase' => $nextPhase,
                'state' => $s,
            ];

            // Buttons
            if (!empty($parsed['buttons']) && is_array($parsed['buttons'])) {
                $response['buttons'] = array_slice($parsed['buttons'], 0, 4);
            } else {
                // Standard-Buttons je nach Phase
                $response['buttons'] = $this->defaultButtons($nextPhase, $s);
            }

            // Wenn zurueck zur Outline: Outline mitgeben
            if ($nextPhase === 'outline' && !empty($s['outline'])) {
                $response['outline'] = $s['outline'];
            }

            return $response;

        } catch (\Throwable $e) {
            return $this->aiInterpretFallback($msg, $phase, $s, $wid);
        }
    }

    /**
     * Fallback wenn KI-Interpret fehlschlaegt: einfache aiRespond
     */
    private function aiInterpretFallback(string $msg, string $phase, array $s, int $wid): array
    {
        $reply = $this->aiRespond($wid,
            "Phase: {$phase}. User hat etwas geschrieben das nicht zu den erwarteten Buttons passt.",
            $msg,
            "Der User hat geschrieben: \"{$msg}\". Versuche zu verstehen was er meint und hilf ihm weiter. Wenn er etwas aendern oder deaktivieren will, bestatige das. Wenn du unsicher bist, frage nach.",
            $s
        );
        if (!$reply) $reply = "Ich bin mir nicht ganz sicher, was du meinst. Kannst du es nochmal anders formulieren?";

        return [
            'reply' => $reply,
            'phase' => $phase,
            'state' => $s,
            'buttons' => $this->defaultButtons($phase, $s),
        ];
    }

    /**
     * Standard-Buttons je nach Phase (fuer Fallback/Freitext)
     */
    private function defaultButtons(string $phase, array $s): array
    {
        return match($phase) {
            'topic' => [['label' => '💡 Hilf mir', 'action' => 'need_help'],
                        ['label' => '✅ Hab ein Thema', 'action' => 'have_topic']],
            'audience' => [['label' => '🤔 Bin unsicher', 'action' => 'audience_help']],
            'offer' => [['label' => '⏩ Ohne Angebot', 'action' => 'skip_offer']],
            'outline' => !empty($s['outline'])
                ? [['label' => '✅ Passt!', 'action' => 'accept_outline', 'primary' => true],
                   ['label' => '🔄 Neu', 'action' => 'regenerate_outline']]
                : [['label' => '🎬 60 Min', 'action' => 'duration:60', 'primary' => true]],
            'conversion' => !empty($s['cta_text'])
                ? [['label' => '✅ Perfekt!', 'action' => 'accept_conversion', 'primary' => true],
                   ['label' => '🔄 Nochmal', 'action' => 'regenerate_conversion']]
                : [['label' => '✅ Generieren!', 'action' => 'generate_conversion', 'primary' => true]],
            'confirm' => [['label' => '🚀 Erstellen!', 'action' => 'confirm_create', 'primary' => true],
                         ['label' => '← Zurueck', 'action' => 'back']],
            default => [],
        };
    }

    // ═══════════════════════════════════════════════════════════
    // MAIN ROUTER
    // ═══════════════════════════════════════════════════════════

    public function chat(array $params): void
    {
        $user = $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $message = trim($input['message'] ?? '');
        $phase = $input['phase'] ?? 'topic';
        $state = $input['state'] ?? [];
        $action = $input['action'] ?? null;

        if ($phase === 'topic' && empty($message) && !$action) {
            Response::success($this->greet());
            return;
        }

        $result = match ($phase) {
            'topic'      => $this->handleTopic($message, $action, $state, $wid),
            'audience'   => $this->handleAudience($message, $action, $state, $wid),
            'offer'      => $this->handleOffer($message, $action, $state, $wid),
            'outline'    => $this->handleOutline($message, $action, $state, $wid),
            'conversion' => $this->handleConversion($message, $action, $state, $wid),
            'schedule'   => $this->handleSchedule($message, $action, $state),
            'confirm'    => $this->handleConfirm($message, $action, $state, $wid),
            default      => ['reply' => 'Phase nicht erkannt.', 'phase' => 'topic', 'state' => $state],
        };
        Response::success($result);
    }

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
        $scarcityTs = (int)(($s['scarcity_at_minute'] ?? ($duration * 0.85)) * 60);
        $ctaExpiresAfter = (int)($s['cta_expires_after'] ?? 600);

        $webinarId = $this->db->insert('webinars', [
            'webapp_id' => $wid, 'title' => $s['topic'],
            'description' => $s['description'] ?? '', 'type' => 'evergreen',
            'duration_minutes' => $duration, 'status' => 'draft', 'slug' => $slug,
            'cta_text' => $s['cta_text'] ?? '', 'cta_button_text' => $s['cta_button_text'] ?? 'Jetzt kaufen',
            'cta_url' => $s['cta_url'] ?? '', 'cta_timestamp' => $ctaTs,
            'cta_expires_after' => $ctaExpiresAfter,
            'cta_urgency_text' => $s['cta_urgency_text'] ?? 'Angebot endet in',
            'offer_title' => $s['offer_title'] ?? '', 'offer_price' => $s['offer_price'] ?? null,
            'offer_url' => $s['offer_url'] ?? '', 'chat_enabled' => 1,
            'fake_viewer_count' => (int)($s['fake_viewers'] ?? 150),
            'fake_viewer_growth' => (float)($s['fake_viewer_growth'] ?? 0.15),
            'scarcity_text' => $s['scarcity_text'] ?? '',
            'scarcity_at_second' => $scarcityTs,
            'seats_total' => (int)($s['seats_total'] ?? 100),
            'seats_display' => (int)($s['seats_display'] ?? 87),
            'exit_popup_enabled' => !empty($s['exit_popup_text']) ? 1 : 0,
            'exit_popup_text' => $s['exit_popup_text'] ?? '',
            'replay_available' => 1, 'registration_required' => 0,
            'landing_template' => 'classic',
            'landing_config' => json_encode($s['landing_config'] ?? []),
        ]);

        foreach ($s['fake_chats'] ?? [] as $c) {
            if (empty($c['name']) || empty($c['message'])) continue;
            $this->db->insert('webinar_fake_chats', [
                'webinar_id' => $webinarId, 'name' => $c['name'],
                'message' => $c['message'], 'show_at_second' => (int)($c['show_at_second'] ?? 0),
            ]);
        }

        if (!empty($s['schedule_times'])) {
            $this->db->execute("UPDATE webinars SET evergreen_schedule = ? WHERE id = ?",
                [json_encode($s['schedule_times']), $webinarId]);
        }

        try {
            $this->db->insert('webinar_scripts', [
                'webinar_id' => $webinarId, 'script_outline' => json_encode($s['outline']),
            ]);
            $indexService = new WebinarIndexService();
            $indexResult = $indexService->generateAndIndex($webinarId, $wid);
        } catch (\Throwable $e) {
            error_log("Wizard create index error: " . $e->getMessage());
            $indexResult = ['indexed' => false, 'chunks' => 0];
        }

        Response::success([
            'webinar_id' => $webinarId, 'slug' => $slug, 'status' => 'draft',
            'indexed' => $indexResult['indexed'] ?? false, 'chunks' => $indexResult['chunks'] ?? 0,
            'next_step' => 'Video einbinden, um das Webinar zu aktivieren.',
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // KI-LAYER
    // ═══════════════════════════════════════════════════════════

    private function aiRespond(int $wid, string $context, string $userMsg, string $instructions, array $state = []): string
    {
        $ragContext = $this->getRagContext($wid, $state, $userMsg);
        $system = "Du bist ein freundlicher Webinar-Assistent. Deutsch, duzen, geduldig.
- KURZ (2-4 Saetze), empathisch, Emojis sparsam
- Draenge NIEMALS zum naechsten Schritt
{$instructions}";
        $userContent = "Kontext: {$context}\n\nUser sagt: \"{$userMsg}\"";
        if ($ragContext) $userContent .= "\n{$ragContext}";
        try {
            $result = $this->ai->chat($system, [
                ['role' => 'user', 'content' => $userContent]
            ], '', $wid, 0.8, 300);
            return trim($result['content'] ?? '');
        } catch (\Throwable $e) { return ''; }
    }

    // ═══════════════════════════════════════════════════════════
    // PHASE HANDLERS — jetzt mit Freitext-Fallback
    // ═══════════════════════════════════════════════════════════

    private function greet(): array
    {
        return [
            'reply' => "Hey! Schoen, dass du hier bist 🎙️\n\nIch helfe dir, ein komplettes Evergreen-Webinar zu erstellen — Schritt fuer Schritt, in deinem Tempo.\n\nHast du schon ein Thema im Kopf, oder sollen wir gemeinsam eins finden?",
            'phase' => 'topic', 'state' => [],
            'buttons' => [['label' => '💡 Hilf mir, ein Thema zu finden', 'action' => 'need_help'],
                ['label' => '✅ Ich hab schon ein Thema', 'action' => 'have_topic']],
        ];
    }

    private function handleTopic(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'need_help') {
            $reply = $this->aiRespond($wid, 'User braucht Themenhilfe.', '', 'Frage nach Nische und Expertise.', $s);
            if (!$reply) $reply = "Kein Problem! In welchem Bereich arbeitest du?";
            return ['reply' => $reply, 'phase' => 'topic', 'state' => $s,
                'buttons' => [['label' => '💡 Zeig mir Ideen', 'action' => 'suggest_topics']]];
        }
        if ($action === 'have_topic') return ['reply' => 'Schreib mir dein Thema!', 'phase' => 'topic', 'state' => $s];
        if ($action === 'suggest_topics') {
            $niche = $s['niche_hint'] ?? '';
            $ideas = $this->aiSuggest($wid, ($niche ? "Bereich \"{$niche}\". " : '') . "4 Webinar-Themen. NUR JSON-Array.");
            return ['reply' => "Hier ein paar Ideen:", 'phase' => 'topic', 'state' => $s, 'options' => $ideas];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (!empty($msg)) {
            $assessment = $this->aiAssess($wid, $msg, 'topic');
            if ($assessment === 'unclear') {
                $s['niche_hint'] = $msg;
                $reply = $this->aiRespond($wid, "Thema: \"{$msg}\"", $msg, "Zu vage. 2 konkretere Varianten vorschlagen.", $s);
                if (!$reply) $reply = "Meinst du eher \"Wie du mit {$msg} mehr Kunden gewinnst\" oder \"Die 5 groessten {$msg}-Fehler\"?";
                return ['reply' => $reply, 'phase' => 'topic', 'state' => $s,
                    'buttons' => [['label' => '💡 Ideen dazu', 'action' => 'suggest_topics']]];
            }
            $s['topic'] = $msg;
            $reply = $this->aiRespond($wid, "Thema: \"{$msg}\"", $msg, "Bestatige (1 Satz). Frage nach Zielgruppe.", $s);
            if (!$reply) $reply = "**{$msg}** — starkes Thema! 🎯\n\nWer soll es sehen?";
            $audiences = $this->aiSuggest($wid, "Fuer \"{$msg}\": 4 Zielgruppen. NUR JSON-Array.");
            return ['reply' => $reply, 'phase' => 'audience', 'state' => $s, 'options' => $audiences,
                'buttons' => [['label' => '🤔 Unsicher', 'action' => 'audience_help']]];
        }
        return ['reply' => 'Was ist dein Thema?', 'phase' => 'topic', 'state' => $s,
            'buttons' => [['label' => '💡 Hilf mir', 'action' => 'need_help']]];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'audience_help') {
            $reply = $this->aiRespond($wid, "Thema: \"{$s['topic']}\". Unsicher bei Zielgruppe.", '',
                "Hilf mit 2-3 Fragen.", $s);
            if (!$reply) $reply = "Wer sind deine typischen Kunden?";
            return ['reply' => $reply, 'phase' => 'audience', 'state' => $s];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (!empty($msg)) {
            $s['audience'] = $msg;
            $reply = $this->aiRespond($wid, "Zielgruppe: \"{$msg}\"", $msg, "Bestatige. Frage ob Angebot.", $s);
            if (!$reply) $reply = "**{$msg}** passt! ✅\n\nMoechtest du am Ende etwas verkaufen?";
            return ['reply' => $reply, 'phase' => 'offer', 'state' => $s,
                'buttons' => [['label' => '⏩ Ohne Angebot', 'action' => 'skip_offer'],
                    ['label' => '🤔 Unsicher', 'action' => 'offer_help']]];
        }
        // Freitext ohne erkennbare Zielgruppe → KI
        return $this->aiInterpret($msg ?: 'Hilfe bei Zielgruppe', 'audience', $s, $wid);
    }

    private function handleOffer(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'skip_offer') { $s['offer_title'] = ''; $s['offer_price'] = ''; return $this->askDuration($s); }
        if ($action === 'go_duration') return $this->askDuration($s);
        if ($action === 'change_offer') return ['reply' => 'Beschreib dein Angebot nochmal.', 'phase' => 'offer', 'state' => $s];
        if ($action === 'offer_help') {
            $reply = $this->aiRespond($wid, "Unsicher beim Angebot.", '', "Kurz erklaeren + 2-3 Beispiele.", $s);
            if (!$reply) $reply = "Ein Angebot gibt deinem Webinar ein Ziel: Coaching, Kurs, Strategie-Call...";
            return ['reply' => $reply, 'phase' => 'offer', 'state' => $s,
                'buttons' => [['label' => '⏩ Ohne Angebot', 'action' => 'skip_offer']]];
        }
        if (!empty($msg)) {
            if (preg_match('/(\d+)\s*€/', $msg, $m)) $s['offer_price'] = $m[1];
            $s['offer_title'] = $msg;
            $reply = $this->aiRespond($wid, "Angebot: \"{$msg}\"", $msg, "Bestatige kurz.", $s);
            if (!$reply) $reply = "Angebot notiert! 💰 Weiter zur Dauer?";
            return ['reply' => $reply, 'phase' => 'offer', 'state' => $s,
                'buttons' => [['label' => '✅ Weiter', 'action' => 'go_duration', 'primary' => true],
                    ['label' => '✏️ Aendern', 'action' => 'change_offer']]];
        }
        return ['reply' => 'Was ist dein Angebot?', 'phase' => 'offer', 'state' => $s,
            'buttons' => [['label' => '⏩ Ueberspringen', 'action' => 'skip_offer']]];
    }

    private function askDuration(array $s): array
    {
        return ['reply' => "Wie lang soll dein Webinar sein?",
            'phase' => 'outline', 'state' => $s,
            'buttons' => [['label' => '⚡ 30 Min', 'action' => 'duration:30'],
                ['label' => '📺 45 Min', 'action' => 'duration:45'],
                ['label' => '🎬 60 Min (empfohlen)', 'action' => 'duration:60', 'primary' => true],
                ['label' => '🏆 90 Min', 'action' => 'duration:90']]];
    }

    private function handleOutline(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'duration:')) {
            $s['duration'] = (int)substr($action, 9);
            return ['reply' => "**{$s['duration']} Minuten** — Gliederung wird erstellt... ⏳",
                'phase' => 'outline', 'state' => $s, 'auto_action' => 'generate_outline'];
        }
        if ($action === 'generate_outline' || $action === 'regenerate_outline') return $this->generateOutline($s, $wid);
        if ($action === 'accept_outline') {
            return ['reply' => "Gliederung steht! 📝\n\nJetzt die Conversion-Elemente?",
                'phase' => 'conversion', 'state' => $s,
                'buttons' => [['label' => '✅ Ja!', 'action' => 'generate_conversion', 'primary' => true],
                    ['label' => '🤔 Was ist das?', 'action' => 'explain_conversion']]];
        }
        if ($action && str_starts_with($action, 'edit_chapter:')) {
            $idx = (int)substr($action, 13);
            if (!empty($msg) && isset($s['outline'][$idx])) $s['outline'][$idx]['title'] = $msg;
            return ['reply' => "Aktualisiert! ✏️", 'phase' => 'outline', 'state' => $s, 'outline' => $s['outline'],
                'buttons' => [['label' => '✅ Passt!', 'action' => 'accept_outline', 'primary' => true],
                    ['label' => '🔄 Neu', 'action' => 'regenerate_outline']]];
        }
        if (!empty($msg) && !empty($s['outline'])) {
            $s = $this->applyOutlineEdit($msg, $s, $wid);
            return ['reply' => "Angepasst!", 'phase' => 'outline', 'state' => $s, 'outline' => $s['outline'],
                'buttons' => [['label' => '✅ Passt!', 'action' => 'accept_outline', 'primary' => true],
                    ['label' => '🔄 Neu', 'action' => 'regenerate_outline']]];
        }
        // Freitext ohne Outline → KI
        if (!empty($msg)) return $this->aiInterpret($msg, 'outline', $s, $wid);
        return $this->askDuration($s);
    }

    private function handleConversion(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'explain_conversion') {
            return ['reply' => "Conversion-Elemente erhoehen die Verkaufsrate:\n\n• **CTA** — Aufruf zum Handeln\n• **Fake-Chat** — Social Proof\n• **Viewer-Count** — Zuschauerzahl\n• **Scarcity** — Verknappung\n• **CTA-Ablauf** — Zeitlimit\n\nAlles wird automatisch generiert. Du kannst danach einzelne Elemente anpassen oder deaktivieren.",
                'phase' => 'conversion', 'state' => $s,
                'buttons' => [['label' => '✅ Generieren!', 'action' => 'generate_conversion', 'primary' => true]]];
        }
        if ($action === 'generate_conversion' || $action === 'regenerate_conversion') return $this->generateConversion($s, $wid);
        if ($action === 'accept_conversion') {
            $s['type'] = 'evergreen';
            $s['schedule_times'] = ['10:00', '14:00', '18:00', '20:00'];
            return $this->showSummary($s);
        }

        // ── FREITEXT → KI interpretiert ──
        if (!empty($msg)) {
            return $this->aiInterpret($msg, 'conversion', $s, $wid);
        }

        return ['reply' => "Conversion-Elemente erstellen?", 'phase' => 'conversion', 'state' => $s,
            'buttons' => [['label' => '✅ Ja!', 'action' => 'generate_conversion', 'primary' => true]]];
    }

    private function handleSchedule(string $msg, ?string $action, array $s): array
    {
        $s['type'] = 'evergreen';
        $s['schedule_times'] = ['10:00', '14:00', '18:00', '20:00'];
        return $this->showSummary($s);
    }

    private function handleConfirm(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'back') return [
            'reply' => 'Was moechtest du aendern?', 'phase' => 'conversion', 'state' => $s,
            'buttons' => [['label' => '🔄 Conversion neu', 'action' => 'regenerate_conversion'],
                ['label' => '📝 Gliederung aendern', 'action' => 'accept_outline']]];
        if ($action === 'confirm_create') {
            return ['reply' => "Webinar wird erstellt + KI-Skript generiert... 🚀",
                'phase' => 'creating', 'state' => $s, 'trigger_create' => true];
        }
        // Freitext in Confirm → KI (z.B. "Thema nochmal aendern", "CTA-Text anders")
        if (!empty($msg)) {
            return $this->aiInterpret($msg, 'confirm', $s, $wid);
        }
        return ['reply' => 'Soll ich das Webinar erstellen?', 'phase' => 'confirm', 'state' => $s,
            'buttons' => [['label' => '🚀 Erstellen!', 'action' => 'confirm_create', 'primary' => true],
                ['label' => '← Zurueck', 'action' => 'back']]];
    }

    // ═══════════════════════════════════════════════════════════
    // GENERATORS
    // ═══════════════════════════════════════════════════════════

    private function generateOutline(array $s, int $wid): array
    {
        $topic = $s['topic'] ?? ''; $audience = $s['audience'] ?? '';
        $duration = $s['duration'] ?? 60; $offer = $s['offer_title'] ?? '';
        $ragCtx = $this->getRagContext($wid, $s, "Gliederung {$topic}");
        $prompt = "Webinar-Gliederung.\nThema: \"{$topic}\"\nZielgruppe: {$audience}\nDauer: {$duration} Min\nAngebot: {$offer}\n\nStruktur: Hook → Problem → Loesung → Social Proof → Pitch → Bonus/Scarcity → Q&A.\n\nNUR JSON: [{\"title\":\"...\",\"description\":\"...\",\"minutes\":5}]";
        $system = 'Webinar-Experte. NUR JSON.';
        if ($ragCtx) { $system .= "\nNutze Wissensdatenbank."; $prompt .= "\n{$ragCtx}"; }
        try {
            $result = $this->ai->chat($system, [['role'=>'user','content'=>$prompt]], '', $wid);
            $outline = $this->parseJson($result['content']);
            if (!$outline || !is_array($outline)) $outline = $this->fallbackOutline($duration);
        } catch (\Throwable $e) { $outline = $this->fallbackOutline($duration); }
        $s['outline'] = $outline;
        return ['reply' => "Hier ist deine Gliederung — passe sie an oder klick \"Passt!\"",
            'phase' => 'outline', 'state' => $s, 'outline' => $outline,
            'buttons' => [['label' => '✅ Passt!', 'action' => 'accept_outline', 'primary' => true],
                ['label' => '🔄 Neu', 'action' => 'regenerate_outline']]];
    }

    private function generateConversion(array $s, int $wid): array
    {
        $topic = $s['topic'] ?? ''; $offer = $s['offer_title'] ?? '';
        $price = $s['offer_price'] ?? ''; $duration = $s['duration'] ?? 60;
        // Pruefen ob User bestimmte Elemente deaktiviert hat
        $noFakeChat = !empty($s['no_fake_chat']);
        $noScarcity = empty($s['scarcity_text']) && !empty($s['no_scarcity']);
        $ragCtx = $this->getRagContext($wid, $s, "Conversion {$topic}");
        $excludes = [];
        if ($noFakeChat) $excludes[] = 'KEIN fake_chats (User will keinen Fake-Chat). Setze fake_chats auf leeres Array [].';
        if ($noScarcity) $excludes[] = 'KEINE scarcity_text. Setze auf leeren String.';
        $excludeHint = !empty($excludes) ? "\n\nWICHTIG:\n" . implode("\n", $excludes) : '';

        $prompt = "Conversion-Elemente fuer Evergreen-Webinar.\nThema: \"{$topic}\"\nAngebot: {$offer} ({$price}€)\nDauer: {$duration}min{$excludeHint}\n\nNUR JSON:\n{\"cta_text\":\"...\",\"cta_button_text\":\"...\",\"cta_expires_after\":600,\"cta_urgency_text\":\"Angebot endet in\",\"scarcity_text\":\"...\",\"exit_popup_text\":\"...\",\"fake_viewers\":150,\"seats_total\":100,\"seats_display\":87,\"description\":\"2 Saetze\",\"fake_chats\":[{\"name\":\"...\",\"message\":\"...\",\"show_at_second\":60}]}";
        $system = 'Conversion-Experte. NUR JSON.';
        if ($ragCtx) { $system .= "\nNutze Fachwissen."; $prompt .= "\n{$ragCtx}"; }
        try {
            $result = $this->ai->chat($system, [['role'=>'user','content'=>$prompt]], '', $wid);
            $conv = $this->parseJson($result['content']);
        } catch (\Throwable $e) { $conv = null; }
        if (!$conv) {
            $conv = ['cta_text'=>'Sichere dir jetzt deinen Platz!','cta_button_text'=>'Jetzt kaufen',
                'cta_expires_after'=>600,'cta_urgency_text'=>'Angebot endet in',
                'scarcity_text'=>$noScarcity ? '' : 'Nur noch wenige Plaetze!',
                'exit_popup_text'=>'Warte! Dein Bonus wartet.',
                'fake_viewers'=>150,'seats_total'=>100,'seats_display'=>87,'description'=>$topic,
                'fake_chats'=>$noFakeChat ? [] : [['name'=>'Anna M.','message'=>'Genau was ich gesucht habe!','show_at_second'=>120]]];
        }
        // User-Deaktivierungen respektieren
        if ($noFakeChat) $conv['fake_chats'] = [];
        if ($noScarcity) $conv['scarcity_text'] = '';

        $s = array_merge($s, $conv);
        $chatCount = count($s['fake_chats'] ?? []);
        $expMin = round(($conv['cta_expires_after'] ?? 600) / 60);

        $summary = "Conversion-Elemente fertig! 🔥\n\n• **CTA:** {$conv['cta_text']}\n• **Button:** {$conv['cta_button_text']}\n• **CTA-Ablauf:** {$expMin} Min";
        if (!empty($conv['scarcity_text'])) $summary .= "\n• **Scarcity:** {$conv['scarcity_text']}";
        else $summary .= "\n• **Scarcity:** deaktiviert";
        $summary .= "\n• **Zuschauer:** {$conv['fake_viewers']}";
        if ($chatCount > 0) $summary .= "\n• **Chat-Nachrichten:** {$chatCount}";
        else $summary .= "\n• **Fake-Chat:** deaktiviert";
        $summary .= "\n\nPasst das? Du kannst auch einzelne Werte aendern — schreib einfach was du willst.";

        return ['reply' => $summary, 'phase' => 'conversion', 'state' => $s,
            'buttons' => [['label' => '✅ Perfekt!', 'action' => 'accept_conversion', 'primary' => true],
                ['label' => '🔄 Nochmal', 'action' => 'regenerate_conversion']]];
    }

    private function showSummary(array $s): array
    {
        $sections = count($s['outline'] ?? []);
        $chats = count($s['fake_chats'] ?? []);
        $offer = !empty($s['offer_title']) ? $s['offer_title'] : 'Keins';
        $expMin = round(($s['cta_expires_after'] ?? 600) / 60);
        return ['reply' => "Zusammenfassung:\n\n📌 **Thema:** {$s['topic']}\n👥 **Zielgruppe:** {$s['audience']}\n⏱ **Dauer:** {$s['duration']} Min\n📺 **Typ:** Evergreen\n💰 **Angebot:** {$offer}\n📝 **Abschnitte:** {$sections}\n💬 **Chat:** " . ($chats > 0 ? "{$chats} Nachrichten" : "deaktiviert") . "\n🎯 **CTA:** {$s['cta_text']}\n⏰ **CTA-Ablauf:** {$expMin} Min\n\n⚠️ Nach der Erstellung wird ein KI-Skript generiert. Du musst dann noch dein **Video einbinden**.\n\nAlles passt? Oder schreib was du aendern willst.",
            'phase' => 'confirm', 'state' => $s,
            'buttons' => [['label' => '🚀 Erstellen!', 'action' => 'confirm_create', 'primary' => true],
                ['label' => '← Zurueck', 'action' => 'back']]];
    }

    // ═══════════════════════════════════════════════════════════
    // INTELLIGENCE + HELPERS
    // ═══════════════════════════════════════════════════════════

    private function aiAssess(int $wid, string $input, string $field): string
    {
        try {
            $result = $this->ai->chat('Antworte NUR: clear oder unclear.', [
                ['role'=>'user','content'=>"Konkretes Webinar-Thema? \"{$input}\"\n'clear' oder 'unclear'."]], '', $wid, 0.1, 10);
            $a = strtolower(trim($result['content'] ?? ''));
            return str_contains($a, 'clear') && !str_contains($a, 'unclear') ? 'clear' : 'unclear';
        } catch (\Throwable $e) { return 'clear'; }
    }

    private function fallbackOutline(int $d): array
    {
        return [
            ['title'=>'Hook & Begruessung','description'=>'Aufmerksamkeit gewinnen','minutes'=>5],
            ['title'=>'Das Problem','description'=>'Schmerzpunkte','minutes'=>(int)($d*0.15)],
            ['title'=>'Die Loesung','description'=>'Methode vorstellen','minutes'=>(int)($d*0.35)],
            ['title'=>'Social Proof','description'=>'Ergebnisse','minutes'=>(int)($d*0.1)],
            ['title'=>'Das Angebot','description'=>'Pitch + CTA','minutes'=>(int)($d*0.15)],
            ['title'=>'Bonus & Scarcity','description'=>'Verknappung','minutes'=>(int)($d*0.1)],
            ['title'=>'Q&A','description'=>'Fragen, letzter CTA','minutes'=>(int)($d*0.1)],
        ];
    }

    private function aiSuggest(int $wid, string $prompt): array
    {
        try {
            $result = $this->ai->chat('NUR JSON-Array von Strings.', [
                ['role'=>'user','content'=>$prompt]], '', $wid, 0.9, 512);
            $p = $this->parseJson($result['content']);
            if (is_array($p) && count($p) > 0) return array_slice($p, 0, 4);
        } catch (\Throwable $e) {}
        return ['Webinar-Funnel fuer Coaches','Social Media Kundengewinnung','Passives Einkommen','Mindset & Erfolg'];
    }

    private function applyOutlineEdit(string $msg, array $s, int $wid): array
    {
        try {
            $result = $this->ai->chat('Webinar-Editor. NUR JSON-Array.', [
                ['role'=>'user','content'=>"Gliederung: ".json_encode($s['outline'])."\nAenderung: \"{$msg}\"\nKomplett zurueck."]], '', $wid);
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
        if (!$parsed && preg_match('/[\[\{][\s\S]*[\]\}]/m', $clean, $m)) $parsed = json_decode($m[0], true);
        return $parsed;
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
