<?php
/**
 * glulando.de — Webinar Wizard Controller v2.1
 * v2.1: RAG-Integration — KI nutzt Wissensdatenbank des Admins
 * 
 * Phasen: topic → audience → offer → outline → conversion → schedule → confirm
 * KI entscheidet selbst, ob weitergegangen wird oder nachgefragt werden muss.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;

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

    /**
     * RAG-Kontext aus der Wissensdatenbank holen
     * Baut eine Suchanfrage aus dem aktuellen Wizard-State
     */
    private function getRagContext(int $wid, array $state, string $extra = ''): string
    {
        $parts = array_filter([
            $state['topic'] ?? '',
            $state['audience'] ?? '',
            $state['offer_title'] ?? '',
            $extra,
        ]);
        if (empty($parts)) return '';

        $query = implode(' ', $parts);
        try {
            $chunks = $this->rag->retrieve($wid, $query);
            if (empty($chunks)) return '';
            return $this->rag->buildContextBlock($chunks);
        } catch (\Throwable $e) {
            return '';
        }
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
            'offer'      => $this->handleOffer($message, $action, $state, $wid),
            'outline'    => $this->handleOutline($message, $action, $state, $wid),
            'conversion' => $this->handleConversion($message, $action, $state, $wid),
            'schedule'   => $this->handleSchedule($message, $action, $state),
            'confirm'    => $this->handleConfirm($action, $state),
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
        $offerTs = (int)(($s['offer_timestamp'] ?? ($duration * 0.75)) * 60);
        $scarcityTs = (int)(($s['scarcity_at_minute'] ?? ($duration * 0.85)) * 60);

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

        if (($s['type'] ?? 'evergreen') === 'evergreen' && !empty($s['schedule_times'])) {
            $this->db->execute(
                "UPDATE webinars SET evergreen_schedule = ? WHERE id = ?",
                [json_encode($s['schedule_times']), $webinarId]
            );
        }
        if (($s['type'] ?? 'evergreen') === 'live' && !empty($s['scheduled_at'])) {
            $this->db->execute(
                "UPDATE webinars SET scheduled_at = ? WHERE id = ?",
                [$s['scheduled_at'], $webinarId]
            );
        }

        Response::success(['webinar_id' => $webinarId, 'slug' => $slug]);
    }

    // ═══════════════════════════════════════════════════════════
    // KONVERSATIONELLER KI-LAYER (mit RAG)
    // ═══════════════════════════════════════════════════════════

    private function aiRespond(int $wid, string $context, string $userMsg, string $instructions, array $state = []): string
    {
        $ragContext = $this->getRagContext($wid, $state, $userMsg);

        $system = "Du bist ein freundlicher Webinar-Assistent auf einer SaaS-Plattform. Du sprichst Deutsch, duzt den User und bist geduldig.
Regeln:
- Antworte KURZ (2-4 Saetze max), natuerlich und empathisch
- Verwende Emojis sparsam (max 1-2 pro Antwort)
- Wenn der User unsicher wirkt, hilf ihm mit Beispielen oder Fragen
- Draenge NIEMALS zum naechsten Schritt — der User bestimmt das Tempo
- Bestatige Entscheidungen warmherzig, nicht generisch
- Wenn du Wissen aus der Wissensdatenbank hast, nutze es um bessere, spezifischere Vorschlaege zu machen — aber erwaehne die Wissensdatenbank NICHT explizit
{$instructions}";

        $userContent = "Kontext: {$context}\n\nUser sagt: \"{$userMsg}\"";
        if ($ragContext) $userContent .= "\n{$ragContext}";

        try {
            $result = $this->ai->chat($system, [
                ['role' => 'user', 'content' => $userContent]
            ], '', $wid, 0.8, 300);
            return trim($result['content'] ?? '');
        } catch (\Throwable $e) {
            return '';
        }
    }

    // ═══════════════════════════════════════════════════════════
    // PHASE HANDLERS — KONVERSATIONELL
    // ═══════════════════════════════════════════════════════════

    private function greet(): array
    {
        return [
            'reply' => "Hey! Schoen, dass du hier bist 🎙️\n\nIch helfe dir, ein komplettes Webinar zu erstellen — Schritt fuer Schritt, in deinem Tempo.\n\nHast du schon ein Thema im Kopf, oder sollen wir gemeinsam eins finden?",
            'phase' => 'topic',
            'state' => [],
            'buttons' => [
                ['label' => '💡 Hilf mir, ein Thema zu finden', 'action' => 'need_help'],
                ['label' => '✅ Ich hab schon ein Thema', 'action' => 'have_topic'],
            ],
        ];
    }

    private function handleTopic(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'need_help') {
            $ragCtx = $this->getRagContext($wid, $s, 'Webinar Thema Ideen Expertise');
            $reply = $this->aiRespond($wid,
                'User hat noch kein Webinar-Thema und braucht Hilfe.' . ($ragCtx ? ' RAG-Kontext verfuegbar.' : ''),
                'Ich weiss noch nicht genau, worueber.',
                'Frage den User nach seiner Nische, Expertise oder Zielgruppe. Hilf ihm, ein Thema zu entdecken. Gib 2-3 kurze Fragen. Wenn du aus der Wissensdatenbank weisst, in welchem Bereich der User arbeitet, nutze das fuer gezieltere Fragen.',
                $s
            );
            if (!$reply) $reply = "Kein Problem! Lass uns das gemeinsam rausfinden.\n\nErzaehl mir kurz: In welchem Bereich arbeitest du? Und was fragen dich deine Kunden am haeufigsten?";
            return ['reply' => $reply, 'phase' => 'topic', 'state' => $s,
                'buttons' => [['label' => '💡 Zeig mir Ideen', 'action' => 'suggest_topics']]];
        }

        if ($action === 'have_topic') {
            return ['reply' => 'Super! Schreib mir einfach dein Thema — auch als groben Gedanken, muss noch nicht perfekt sein.', 'phase' => 'topic', 'state' => $s];
        }

        if ($action === 'suggest_topics') {
            $niche = $s['niche_hint'] ?? '';
            $ragCtx = $this->getRagContext($wid, $s, $niche ?: 'Webinar Themen Expertise');
            $ragHint = $ragCtx ? "\nNutze folgendes Wissen ueber den User/sein Business fuer passendere Vorschlaege:{$ragCtx}\n" : '';
            $prompt = $niche
                ? "Der User arbeitet im Bereich \"{$niche}\".{$ragHint}Schlage 4 konkrete, profitable Webinar-Themen vor. NUR JSON-Array mit Strings."
                : "{$ragHint}Schlage 4 profitable Webinar-Themen fuer Coaches/Berater/Experten vor. NUR JSON-Array mit Strings.";
            $ideas = $this->aiSuggest($wid, $prompt);
            return ['reply' => "Hier ein paar Ideen — klick einfach drauf, oder schreib dein eigenes:", 'phase' => 'topic', 'state' => $s, 'options' => $ideas];
        }

        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);

        if (!empty($msg)) {
            $assessment = $this->aiAssess($wid, $msg, 'topic');

            if ($assessment === 'unclear') {
                $s['niche_hint'] = $msg;
                $reply = $this->aiRespond($wid,
                    "User hat als Webinar-Thema geschrieben: \"{$msg}\"",
                    $msg,
                    "Das klingt noch vage. Hilf dem User, daraus ein konkretes Webinar-Thema zu formulieren. Schlage 2 konkretere Varianten vor. Frage welche Richtung besser passt.",
                    $s
                );
                if (!$reply) $reply = "Spannende Richtung! Lass mich nachfragen: Meinst du eher ein Thema wie \"Wie du mit {$msg} mehr Kunden gewinnst\" oder eher \"Die 5 groessten {$msg}-Fehler\"?\n\nOder beschreib nochmal genauer, was du dir vorstellst.";
                return ['reply' => $reply, 'phase' => 'topic', 'state' => $s,
                    'buttons' => [['label' => '💡 Zeig mir Ideen dazu', 'action' => 'suggest_topics']]];
            }

            $s['topic'] = $msg;
            $reply = $this->aiRespond($wid,
                "User hat sein Webinar-Thema gewaehlt: \"{$msg}\"",
                $msg,
                "Bestatige das Thema warmherzig (1 Satz). Frage dann, wer die Zielgruppe ist. Kurz und natuerlich.",
                $s
            );
            if (!$reply) $reply = "**{$msg}** — starkes Thema! 🎯\n\nWer soll das Webinar sehen? Beschreib mir kurz deine Zielgruppe.";

            $ragCtx = $this->getRagContext($wid, $s, "Zielgruppe {$msg}");
            $ragHint = $ragCtx ? "\nNutze dieses Wissen fuer passendere Zielgruppen-Vorschlaege:{$ragCtx}\n" : '';
            $audiences = $this->aiSuggest($wid,
                "Fuer das Webinar \"{$msg}\":{$ragHint}Schlage 4 passende Zielgruppen vor. NUR JSON-Array mit Strings.");

            return [
                'reply' => $reply,
                'phase' => 'audience', 'state' => $s, 'options' => $audiences,
                'buttons' => [['label' => '🤔 Bin mir unsicher', 'action' => 'audience_help']],
            ];
        }

        return ['reply' => 'Was ist dein Webinar-Thema? Schreib einfach drauflos, muss nicht perfekt sein.', 'phase' => 'topic', 'state' => $s,
            'buttons' => [['label' => '💡 Hilf mir, ein Thema zu finden', 'action' => 'need_help']]];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'audience_help') {
            $reply = $this->aiRespond($wid,
                "Webinar-Thema: \"{$s['topic']}\". User ist unsicher bei der Zielgruppe.",
                'Ich weiss nicht genau, wen ich ansprechen soll.',
                "Hilf dem User, seine Zielgruppe zu finden. Frage: Wer kauft normalerweise bei dir? Wer fragt dich um Rat? Gib 2-3 kurze Hilfe-Fragen.",
                $s
            );
            if (!$reply) $reply = "Kein Problem! Denk mal kurz nach:\n\n• Wer sind deine typischen Kunden?\n• Welches Problem loest du fuer sie?\n• In welcher Lebenslage stecken diese Menschen?\n\nErzaehl mir einfach, was dir einfaellt.";
            return ['reply' => $reply, 'phase' => 'audience', 'state' => $s];
        }

        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Wer ist deine Zielgruppe?', 'phase' => 'audience', 'state' => $s];

        $s['audience'] = $msg;
        $reply = $this->aiRespond($wid,
            "Webinar: \"{$s['topic']}\", Zielgruppe: \"{$msg}\"",
            $msg,
            "Bestatige die Zielgruppe (1 Satz). Frage dann freundlich, ob der User am Ende des Webinars etwas verkaufen/anbieten moechte. Mach klar, dass es auch ohne Angebot geht.",
            $s
        );
        if (!$reply) $reply = "Perfekt — **{$msg}** als Zielgruppe passt super zum Thema! ✅\n\nMoechtest du am Ende des Webinars etwas verkaufen? Erzaehl mir von deinem Angebot — oder wir ueberspringen das erstmal.";

        return [
            'reply' => $reply,
            'phase' => 'offer', 'state' => $s,
            'buttons' => [
                ['label' => '⏩ Erstmal ohne Angebot', 'action' => 'skip_offer'],
                ['label' => '🤔 Bin mir unsicher', 'action' => 'offer_help'],
            ],
        ];
    }

    private function handleOffer(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'skip_offer') {
            $s['offer_title'] = '';
            $s['offer_price'] = '';
            return $this->askDuration($s);
        }

        if ($action === 'offer_help') {
            $reply = $this->aiRespond($wid,
                "Webinar: \"{$s['topic']}\", Zielgruppe: \"{$s['audience']}\". User ist unsicher, ob und was er verkaufen soll.",
                'Ich weiss nicht, ob ich etwas anbieten soll.',
                "Hilf dem User. Erklaere kurz, warum ein Angebot am Ende sinnvoll ist (aber nicht noetig). Gib 2-3 Beispiele, was man anbieten koennte (Coaching, Kurs, Beratung, Community-Zugang). Draenge nicht.",
                $s
            );
            if (!$reply) $reply = "Ein Angebot ist kein Muss — aber es gibt deinem Webinar ein klares Ziel. Das koennte sein:\n\n• Ein Coaching-Paket\n• Ein Online-Kurs\n• Ein kostenloser Strategie-Call\n\nWas passt zu dir? Oder ueberspring es einfach.";
            return ['reply' => $reply, 'phase' => 'offer', 'state' => $s,
                'buttons' => [['label' => '⏩ Ohne Angebot weiter', 'action' => 'skip_offer']]];
        }

        if (!empty($msg)) {
            $s['offer_raw'] = $msg;
            if (preg_match('/(\d+)\s*€/', $msg, $m)) $s['offer_price'] = $m[1];
            $s['offer_title'] = $msg;

            $reply = $this->aiRespond($wid,
                "Webinar: \"{$s['topic']}\", Angebot: \"{$msg}\"",
                $msg,
                "Bestatige das Angebot kurz und freundlich (1 Satz). Dann frage: Sollen wir zur Dauer uebergehen?",
                $s
            );
            if (!$reply) $reply = "Angebot notiert! 💰\n\nSoll ich mit der Webinar-Dauer weitermachen?";
            return ['reply' => $reply, 'phase' => 'offer', 'state' => $s,
                'buttons' => [
                    ['label' => '✅ Ja, weiter zur Dauer', 'action' => 'go_duration', 'primary' => true],
                    ['label' => '✏️ Angebot aendern', 'action' => 'change_offer'],
                ]];
        }

        if ($action === 'go_duration') return $this->askDuration($s);
        if ($action === 'change_offer') return ['reply' => 'Klar! Beschreib mir dein Angebot nochmal.', 'phase' => 'offer', 'state' => $s];

        return ['reply' => 'Was ist dein Angebot? Oder ueberspring es.', 'phase' => 'offer', 'state' => $s,
            'buttons' => [['label' => '⏩ Ueberspringen', 'action' => 'skip_offer']]];
    }

    private function askDuration(array $s): array
    {
        return [
            'reply' => "Wie lang soll dein Webinar sein? Fuer Verkaufs-Webinare sind 45-60 Min ideal — genug Zeit fuer Content und Pitch.",
            'phase' => 'outline', 'state' => $s,
            'buttons' => [
                ['label' => '⚡ 30 Min', 'action' => 'duration:30'],
                ['label' => '📺 45 Min', 'action' => 'duration:45'],
                ['label' => '🎬 60 Min (empfohlen)', 'action' => 'duration:60', 'primary' => true],
                ['label' => '🏆 90 Min', 'action' => 'duration:90'],
            ],
        ];
    }

    private function handleOutline(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'duration:')) {
            $s['duration'] = (int)substr($action, 9);
            return ['reply' => "**{$s['duration']} Minuten** — perfekt. Ich erstelle jetzt eine Conversion-optimierte Gliederung fuer dich... ⏳", 'phase' => 'outline', 'state' => $s, 'auto_action' => 'generate_outline'];
        }

        if ($action === 'generate_outline' || $action === 'regenerate_outline') {
            return $this->generateOutline($s, $wid);
        }

        if ($action === 'accept_outline') {
            return [
                'reply' => "Gliederung steht! 📝\n\nSoll ich jetzt die Conversion-Elemente erstellen? Das sind CTA-Texte, Fake-Chat-Nachrichten, Zuschauerzahlen und Scarcity-Elemente.",
                'phase' => 'conversion', 'state' => $s,
                'buttons' => [
                    ['label' => '✅ Ja, mach weiter', 'action' => 'generate_conversion', 'primary' => true],
                    ['label' => '🤔 Was ist das?', 'action' => 'explain_conversion'],
                ],
            ];
        }

        if ($action && str_starts_with($action, 'edit_chapter:')) {
            $idx = (int)substr($action, 13);
            if (!empty($msg) && isset($s['outline'][$idx])) $s['outline'][$idx]['title'] = $msg;
            return ['reply' => "Abschnitt " . ($idx + 1) . " aktualisiert! ✏️\n\nNoch etwas aendern, oder passt es so?", 'phase' => 'outline', 'state' => $s, 'outline' => $s['outline'],
                'buttons' => [['label' => '✅ Passt so!', 'action' => 'accept_outline', 'primary' => true], ['label' => '🔄 Komplett neu', 'action' => 'regenerate_outline']]];
        }

        if (!empty($msg) && !empty($s['outline'])) {
            $s = $this->applyOutlineEdit($msg, $s, $wid);
            return ['reply' => "Angepasst! Schau mal, ob es jetzt passt:", 'phase' => 'outline', 'state' => $s, 'outline' => $s['outline'],
                'buttons' => [['label' => '✅ Passt so!', 'action' => 'accept_outline', 'primary' => true], ['label' => '🔄 Komplett neu', 'action' => 'regenerate_outline']]];
        }

        return $this->askDuration($s);
    }

    private function handleConversion(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'explain_conversion') {
            return [
                'reply' => "Conversion-Elemente machen dein Webinar professioneller und erhoehen die Verkaufsrate:\n\n• **CTA** — Der Aufruf zum Handeln (z.B. \"Jetzt Platz sichern!\")\n• **Fake-Chat** — Simulierte Zuschauer-Nachrichten fuer Social Proof\n• **Viewer-Count** — Eine simulierte Zuschauerzahl\n• **Scarcity** — Verknappung (\"Nur noch 12 Plaetze!\")\n• **Exit-Popup** — Warnung beim Verlassen der Seite\n\nAlles wird automatisch generiert. Soll ich loslegen?",
                'phase' => 'conversion', 'state' => $s,
                'buttons' => [['label' => '✅ Ja, generieren!', 'action' => 'generate_conversion', 'primary' => true]],
            ];
        }

        if ($action === 'generate_conversion') {
            return $this->generateConversion($s, $wid);
        }

        if ($action === 'accept_conversion') {
            return [
                'reply' => "Super, alles steht! 🔥\n\nLetzter Schritt: Welcher Typ soll dein Webinar sein?",
                'phase' => 'schedule', 'state' => $s,
                'buttons' => [
                    ['label' => '🔄 Evergreen (laeuft automatisch)', 'action' => 'type:evergreen', 'primary' => true],
                    ['label' => '📡 Live (fester Termin)', 'action' => 'type:live'],
                    ['label' => '🤔 Was ist der Unterschied?', 'action' => 'explain_types'],
                ],
            ];
        }

        if ($action === 'regenerate_conversion') {
            return $this->generateConversion($s, $wid);
        }

        return [
            'reply' => "Soll ich die Conversion-Elemente jetzt erstellen?",
            'phase' => 'conversion', 'state' => $s,
            'buttons' => [['label' => '✅ Ja!', 'action' => 'generate_conversion', 'primary' => true]],
        ];
    }

    private function handleSchedule(string $msg, ?string $action, array $s): array
    {
        if ($action === 'explain_types') {
            return [
                'reply' => "**Evergreen** 🔄 — Das Webinar laeuft automatisch zu festen Zeiten jeden Tag. Besucher sehen immer den naechsten Termin. Ideal fuer automatisierte Funnels.\n\n**Live** 📡 — Einmaliger Termin. Du bist live dabei. Ideal fuer Launches oder exklusive Events.\n\nFuer die meisten Coaches ist **Evergreen** die bessere Wahl — einmal erstellen, immer verkaufen.",
                'phase' => 'schedule', 'state' => $s,
                'buttons' => [
                    ['label' => '🔄 Evergreen', 'action' => 'type:evergreen', 'primary' => true],
                    ['label' => '📡 Live', 'action' => 'type:live'],
                ],
            ];
        }

        if ($action && str_starts_with($action, 'type:')) {
            $s['type'] = substr($action, 5);
            if ($s['type'] === 'evergreen') {
                $s['schedule_times'] = ['10:00', '14:00', '18:00', '20:00'];
                return $this->showSummary($s);
            }
            return ['reply' => "Wann soll dein Live-Webinar stattfinden?\n\nSchreib Datum und Uhrzeit, z.B. **15.03.2026 um 19:00**", 'phase' => 'schedule', 'state' => $s];
        }

        if (!empty($msg)) {
            $s['scheduled_at'] = $msg;
            return $this->showSummary($s);
        }

        return ['reply' => 'Bitte waehle den Webinar-Typ.', 'phase' => 'schedule', 'state' => $s,
            'buttons' => [['label' => '🔄 Evergreen', 'action' => 'type:evergreen'], ['label' => '📡 Live', 'action' => 'type:live']]];
    }

    private function handleConfirm(?string $action, array $s): array
    {
        if ($action === 'back') return [
            'reply' => 'Alles klar! Was moechtest du aendern?',
            'phase' => 'schedule', 'state' => $s,
            'buttons' => [
                ['label' => '🔄 Evergreen', 'action' => 'type:evergreen'],
                ['label' => '📡 Live', 'action' => 'type:live'],
            ],
        ];
        if ($action === 'confirm_create') {
            return ['reply' => "Webinar wird erstellt... 🚀", 'phase' => 'creating', 'state' => $s, 'trigger_create' => true];
        }
        return ['reply' => 'Soll ich das Webinar jetzt erstellen?', 'phase' => 'confirm', 'state' => $s,
            'buttons' => [['label' => '🚀 Ja, erstellen!', 'action' => 'confirm_create', 'primary' => true], ['label' => '← Zurueck', 'action' => 'back']]];
    }

    // ═══════════════════════════════════════════════════════════
    // GENERATORS (mit RAG-Kontext)
    // ═══════════════════════════════════════════════════════════

    private function generateOutline(array $s, int $wid): array
    {
        $topic = $s['topic'] ?? '';
        $audience = $s['audience'] ?? '';
        $duration = $s['duration'] ?? 60;
        $offer = $s['offer_title'] ?? '';

        $ragCtx = $this->getRagContext($wid, $s, "Webinar Gliederung {$topic} {$audience}");

        $prompt = "Erstelle eine hochkonvertierende Webinar-Gliederung.\nThema: \"{$topic}\"\nZielgruppe: {$audience}\nDauer: {$duration} Min\nAngebot: {$offer}\n\nStruktur MUSS folgen: Hook (5min) → Problem → Loesung/Content (Hauptteil) → Social Proof → Pitch/CTA → Bonus/Scarcity → Q&A.\n\nAntworte NUR als JSON-Array:\n[{\"title\": \"...\", \"description\": \"...\", \"minutes\": 5}]";

        $system = 'Du bist ein Webinar-Conversion-Experte. Antworte NUR mit JSON.';
        if ($ragCtx) {
            $system .= "\n\nDu hast Zugriff auf die Wissensdatenbank des Users. Nutze dieses Fachwissen um die Gliederung inhaltlich praeziser und relevanter zu machen. Verwende konkrete Begriffe, Methoden oder Frameworks aus dem Wissen wenn passend.";
            $prompt .= "\n{$ragCtx}";
        }

        try {
            $result = $this->ai->chat($system, [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid);
            $outline = $this->parseJson($result['content']);
            if (!$outline || !is_array($outline)) $outline = $this->fallbackOutline($duration);
        } catch (\Throwable $e) {
            $outline = $this->fallbackOutline($duration);
        }

        $s['outline'] = $outline;
        $ragNote = $ragCtx ? "\n\n💡 *Die Gliederung wurde mit deinem Expertenwissen aus der Wissensdatenbank angereichert.*" : '';
        return [
            'reply' => "Hier ist deine Gliederung — du kannst jeden Abschnitt anklicken und anpassen.\n\nWenn alles passt, klick auf \"Passt so!\"{$ragNote}",
            'phase' => 'outline', 'state' => $s, 'outline' => $outline,
            'buttons' => [
                ['label' => '✅ Passt so!', 'action' => 'accept_outline', 'primary' => true],
                ['label' => '🔄 Neu generieren', 'action' => 'regenerate_outline'],
            ],
        ];
    }

    private function generateConversion(array $s, int $wid): array
    {
        $topic = $s['topic'] ?? '';
        $offer = $s['offer_title'] ?? '';
        $price = $s['offer_price'] ?? '';
        $duration = $s['duration'] ?? 60;

        $ragCtx = $this->getRagContext($wid, $s, "Angebot Conversion {$topic} {$offer}");

        $prompt = "Generiere Conversion-Elemente fuer ein Webinar.\nThema: \"{$topic}\"\nAngebot: {$offer} ({$price}€)\nDauer: {$duration}min\n\nAntworte NUR als JSON:\n{\"cta_text\": \"...\", \"cta_button_text\": \"...\", \"scarcity_text\": \"Nur noch X Plaetze...\", \"exit_popup_text\": \"...\", \"fake_viewers\": 150, \"seats_total\": 100, \"seats_display\": 87, \"description\": \"Webinar-Beschreibung (2 Saetze)\", \"fake_chats\": [{\"name\": \"...\", \"message\": \"...\", \"show_at_second\": 60}]}";

        $system = 'Du bist ein Conversion-Experte. Antworte NUR mit JSON.';
        if ($ragCtx) {
            $system .= "\n\nNutze das Fachwissen des Users um CTA-Texte, Scarcity und Chat-Nachrichten thematisch praeziser und glaubwuerdiger zu formulieren.";
            $prompt .= "\n{$ragCtx}";
        }

        try {
            $result = $this->ai->chat($system, [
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
            'reply' => "Conversion-Elemente sind fertig! 🔥\n\n• **CTA:** {$conv['cta_text']}\n• **Button:** {$conv['cta_button_text']}\n• **Scarcity:** {$conv['scarcity_text']}\n• **Fake Zuschauer:** {$conv['fake_viewers']}\n• **Plaetze:** {$conv['seats_display']}/{$conv['seats_total']}\n• **Chat-Nachrichten:** {$chatCount}\n• **Exit-Popup:** {$conv['exit_popup_text']}\n\nPasst das so fuer dich?",
            'phase' => 'conversion', 'state' => $s,
            'buttons' => [
                ['label' => '✅ Perfekt!', 'action' => 'accept_conversion', 'primary' => true],
                ['label' => '🔄 Nochmal generieren', 'action' => 'regenerate_conversion'],
            ],
        ];
    }

    private function showSummary(array $s): array
    {
        $type = ($s['type'] ?? 'evergreen') === 'live' ? 'Live' : 'Evergreen';
        $sections = count($s['outline'] ?? []);
        $chats = count($s['fake_chats'] ?? []);
        $offer = !empty($s['offer_title']) ? $s['offer_title'] : 'Keins';
        $price = !empty($s['offer_price']) ? $s['offer_price'] . '€' : '-';

        return [
            'reply' => "Fast geschafft! Hier die Zusammenfassung:\n\n📌 **Thema:** {$s['topic']}\n👥 **Zielgruppe:** {$s['audience']}\n⏱ **Dauer:** {$s['duration']} Min\n📺 **Typ:** {$type}\n💰 **Angebot:** {$offer} ({$price})\n📝 **Abschnitte:** {$sections}\n💬 **Chat-Nachrichten:** {$chats}\n🎯 **CTA:** {$s['cta_text']}\n\nSoll ich das Webinar jetzt erstellen?",
            'phase' => 'confirm', 'state' => $s,
            'buttons' => [
                ['label' => '🚀 Webinar erstellen!', 'action' => 'confirm_create', 'primary' => true],
                ['label' => '← Zurueck', 'action' => 'back'],
            ],
        ];
    }

    // ═══════════════════════════════════════════════════════════
    // INTELLIGENCE — KI bewertet User-Input
    // ═══════════════════════════════════════════════════════════

    private function aiAssess(int $wid, string $input, string $field): string
    {
        $prompts = [
            'topic' => "Ist das ein konkretes Webinar-Thema? \"{$input}\"\nAntworte NUR mit 'clear' oder 'unclear'.\n'clear' = konkretes Thema (z.B. '5 Schritte zu mehr Kunden', 'Instagram Marketing fuer Anfaenger').\n'unclear' = zu vage (z.B. 'Marketing', 'irgendwas mit KI', 'weiss nicht').",
        ];

        $prompt = $prompts[$field] ?? "Ist diese Eingabe klar genug? \"{$input}\"\nAntworte NUR 'clear' oder 'unclear'.";

        try {
            $result = $this->ai->chat('Antworte NUR mit einem Wort: clear oder unclear.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid, 0.1, 10);
            $answer = strtolower(trim($result['content'] ?? ''));
            return str_contains($answer, 'clear') && !str_contains($answer, 'unclear') ? 'clear' : 'unclear';
        } catch (\Throwable $e) {
            return 'clear';
        }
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
            $ragCtx = $this->getRagContext($wid, $s, $msg);
            $editPrompt = "Gliederung: {$json}\nAenderung: \"{$msg}\"\nGib die komplette aktualisierte Gliederung zurueck.";
            if ($ragCtx) $editPrompt .= "\n{$ragCtx}";
            $result = $this->ai->chat('Du bist ein Webinar-Editor. Antworte NUR mit JSON-Array.', [
                ['role' => 'user', 'content' => $editPrompt]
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
