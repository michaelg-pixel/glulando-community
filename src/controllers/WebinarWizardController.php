<?php
/**
 * glulando.de — Webinar Wizard Controller v3.0
 * v3.0: Nur Evergreen + Skript-Generierung + Qdrant-Indexierung + Status draft
 * v2.1: RAG-Integration
 * 
 * Phasen: topic → audience → offer → outline → conversion → schedule → confirm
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
        $parts = array_filter([
            $state['topic'] ?? '', $state['audience'] ?? '',
            $state['offer_title'] ?? '', $extra,
        ]);
        if (empty($parts)) return '';
        $query = implode(' ', $parts);
        try {
            $chunks = $this->rag->retrieve($wid, $query);
            if (empty($chunks)) return '';
            return $this->rag->buildContextBlock($chunks);
        } catch (\Throwable $e) { return ''; }
    }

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
            'confirm'    => $this->handleConfirm($action, $state),
            default      => ['reply' => 'Phase nicht erkannt.', 'phase' => 'topic', 'state' => $state],
        };
        Response::success($result);
    }

    /**
     * create() v3.0
     * - Status = 'draft' (erst nach Video-Upload → 'upcoming')
     * - Outline in webinar_scripts speichern
     * - Skript generieren + in Qdrant indexieren (async-ready)
     * - Nur Evergreen
     * - CTA-Ablauf (cta_expires_after) aus Wizard-State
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
        $scarcityTs = (int)(($s['scarcity_at_minute'] ?? ($duration * 0.85)) * 60);
        // CTA laeuft nach 10 Minuten ab (Standard), Admin kann im Editor aendern
        $ctaExpiresAfter = (int)($s['cta_expires_after'] ?? 600);

        $webinarId = $this->db->insert('webinars', [
            'webapp_id'           => $wid,
            'title'               => $s['topic'],
            'description'         => $s['description'] ?? '',
            'type'                => 'evergreen',
            'duration_minutes'    => $duration,
            'status'              => 'draft',
            'slug'                => $slug,
            'cta_text'            => $s['cta_text'] ?? 'Sichere dir jetzt deinen Platz!',
            'cta_button_text'     => $s['cta_button_text'] ?? 'Jetzt kaufen',
            'cta_url'             => $s['cta_url'] ?? '',
            'cta_timestamp'       => $ctaTs,
            'cta_expires_after'   => $ctaExpiresAfter,
            'cta_urgency_text'    => $s['cta_urgency_text'] ?? 'Angebot endet in',
            'offer_title'         => $s['offer_title'] ?? '',
            'offer_price'         => $s['offer_price'] ?? null,
            'offer_url'           => $s['offer_url'] ?? '',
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
            'registration_required' => 0,
            'landing_template'    => 'classic',
            'landing_config'      => json_encode($s['landing_config'] ?? []),
        ]);

        // Fake Chats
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
        if (!empty($s['schedule_times'])) {
            $this->db->execute(
                "UPDATE webinars SET evergreen_schedule = ? WHERE id = ?",
                [json_encode($s['schedule_times']), $webinarId]
            );
        }

        // ── Outline speichern + Skript generieren + Qdrant indexieren ──
        try {
            $this->db->insert('webinar_scripts', [
                'webinar_id'     => $webinarId,
                'script_outline' => json_encode($s['outline']),
            ]);

            $indexService = new WebinarIndexService();
            $indexResult = $indexService->generateAndIndex($webinarId, $wid);
        } catch (\Throwable $e) {
            error_log("Wizard create — index error: " . $e->getMessage());
            $indexResult = ['indexed' => false, 'chunks' => 0];
        }

        Response::success([
            'webinar_id' => $webinarId,
            'slug'       => $slug,
            'status'     => 'draft',
            'indexed'    => $indexResult['indexed'] ?? false,
            'chunks'     => $indexResult['chunks'] ?? 0,
            'next_step'  => 'Video einbinden, um das Webinar zu aktivieren.',
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // KI-LAYER
    // ═══════════════════════════════════════════════════════════

    private function aiRespond(int $wid, string $context, string $userMsg, string $instructions, array $state = []): string
    {
        $ragContext = $this->getRagContext($wid, $state, $userMsg);
        $system = "Du bist ein freundlicher Webinar-Assistent auf einer SaaS-Plattform. Du sprichst Deutsch, duzt den User und bist geduldig.
Regeln:
- Antworte KURZ (2-4 Saetze max), natuerlich und empathisch
- Verwende Emojis sparsam (max 1-2 pro Antwort)
- Wenn der User unsicher wirkt, hilf ihm mit Beispielen oder Fragen
- Draenge NIEMALS zum naechsten Schritt
- Wenn du Wissen aus der Wissensdatenbank hast, nutze es — erwaehne sie aber NICHT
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
    // PHASE HANDLERS
    // ═══════════════════════════════════════════════════════════

    private function greet(): array
    {
        return [
            'reply' => "Hey! Schoen, dass du hier bist 🎙️\n\nIch helfe dir, ein komplettes Evergreen-Webinar zu erstellen — Schritt fuer Schritt, in deinem Tempo.\n\nHast du schon ein Thema im Kopf, oder sollen wir gemeinsam eins finden?",
            'phase' => 'topic', 'state' => [],
            'buttons' => [
                ['label' => '💡 Hilf mir, ein Thema zu finden', 'action' => 'need_help'],
                ['label' => '✅ Ich hab schon ein Thema', 'action' => 'have_topic'],
            ],
        ];
    }

    private function handleTopic(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'need_help') {
            $reply = $this->aiRespond($wid, 'User braucht Themenhilfe.', 'Ich weiss noch nicht genau, worueber.',
                'Frage nach Nische, Expertise, Zielgruppe. Gib 2-3 kurze Fragen.', $s);
            if (!$reply) $reply = "Kein Problem! Erzaehl mir kurz: In welchem Bereich arbeitest du? Und was fragen dich deine Kunden am haeufigsten?";
            return ['reply' => $reply, 'phase' => 'topic', 'state' => $s,
                'buttons' => [['label' => '💡 Zeig mir Ideen', 'action' => 'suggest_topics']]];
        }
        if ($action === 'have_topic') {
            return ['reply' => 'Super! Schreib mir einfach dein Thema — auch als groben Gedanken.', 'phase' => 'topic', 'state' => $s];
        }
        if ($action === 'suggest_topics') {
            $niche = $s['niche_hint'] ?? '';
            $ragCtx = $this->getRagContext($wid, $s, $niche ?: 'Webinar Themen Expertise');
            $ragHint = $ragCtx ? "\nNutze Wissen:{$ragCtx}\n" : '';
            $prompt = $niche
                ? "Bereich \"{$niche}\".{$ragHint}4 Webinar-Themen. NUR JSON-Array."
                : "{$ragHint}4 profitable Webinar-Themen fuer Coaches. NUR JSON-Array.";
            $ideas = $this->aiSuggest($wid, $prompt);
            return ['reply' => "Hier ein paar Ideen:", 'phase' => 'topic', 'state' => $s, 'options' => $ideas];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (!empty($msg)) {
            $assessment = $this->aiAssess($wid, $msg, 'topic');
            if ($assessment === 'unclear') {
                $s['niche_hint'] = $msg;
                $reply = $this->aiRespond($wid, "Thema: \"{$msg}\"", $msg,
                    "Zu vage. Schlage 2 konkretere Varianten vor.", $s);
                if (!$reply) $reply = "Spannende Richtung! Meinst du eher \"Wie du mit {$msg} mehr Kunden gewinnst\" oder \"Die 5 groessten {$msg}-Fehler\"?";
                return ['reply' => $reply, 'phase' => 'topic', 'state' => $s,
                    'buttons' => [['label' => '💡 Zeig mir Ideen dazu', 'action' => 'suggest_topics']]];
            }
            $s['topic'] = $msg;
            $reply = $this->aiRespond($wid, "Thema gewaehlt: \"{$msg}\"", $msg,
                "Bestatige (1 Satz). Frage nach Zielgruppe.", $s);
            if (!$reply) $reply = "**{$msg}** — starkes Thema! 🎯\n\nWer soll das Webinar sehen?";
            $audiences = $this->aiSuggest($wid, "Fuer \"{$msg}\": 4 Zielgruppen. NUR JSON-Array.");
            return ['reply' => $reply, 'phase' => 'audience', 'state' => $s, 'options' => $audiences,
                'buttons' => [['label' => '🤔 Bin mir unsicher', 'action' => 'audience_help']]];
        }
        return ['reply' => 'Was ist dein Webinar-Thema?', 'phase' => 'topic', 'state' => $s,
            'buttons' => [['label' => '💡 Hilf mir', 'action' => 'need_help']]];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'audience_help') {
            $reply = $this->aiRespond($wid, "Thema: \"{$s['topic']}\". Unsicher bei Zielgruppe.", '',
                "Hilf mit 2-3 Fragen (wer kauft bei dir, welches Problem loest du).", $s);
            if (!$reply) $reply = "Wer sind deine typischen Kunden? Welches Problem loest du fuer sie?";
            return ['reply' => $reply, 'phase' => 'audience', 'state' => $s];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Wer ist deine Zielgruppe?', 'phase' => 'audience', 'state' => $s];
        $s['audience'] = $msg;
        $reply = $this->aiRespond($wid, "Thema: \"{$s['topic']}\", Zielgruppe: \"{$msg}\"", $msg,
            "Bestatige (1 Satz). Frage ob Angebot am Ende.", $s);
        if (!$reply) $reply = "**{$msg}** passt super! ✅\n\nMoechtest du am Ende etwas verkaufen?";
        return ['reply' => $reply, 'phase' => 'offer', 'state' => $s,
            'buttons' => [['label' => '⏩ Ohne Angebot', 'action' => 'skip_offer'],
                ['label' => '🤔 Bin mir unsicher', 'action' => 'offer_help']]];
    }

    private function handleOffer(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'skip_offer') { $s['offer_title'] = ''; $s['offer_price'] = ''; return $this->askDuration($s); }
        if ($action === 'offer_help') {
            $reply = $this->aiRespond($wid, "Unsicher beim Angebot.", '', "Erklaere kurz warum sinnvoll. 2-3 Beispiele.", $s);
            if (!$reply) $reply = "Ein Angebot gibt deinem Webinar ein Ziel: Coaching, Kurs, Strategie-Call...";
            return ['reply' => $reply, 'phase' => 'offer', 'state' => $s,
                'buttons' => [['label' => '⏩ Ohne Angebot', 'action' => 'skip_offer']]];
        }
        if (!empty($msg)) {
            if (preg_match('/(\d+)\s*€/', $msg, $m)) $s['offer_price'] = $m[1];
            $s['offer_title'] = $msg;
            $reply = $this->aiRespond($wid, "Angebot: \"{$msg}\"", $msg, "Bestatige kurz. Frage ob weiter zur Dauer.", $s);
            if (!$reply) $reply = "Angebot notiert! 💰 Weiter zur Dauer?";
            return ['reply' => $reply, 'phase' => 'offer', 'state' => $s,
                'buttons' => [['label' => '✅ Weiter', 'action' => 'go_duration', 'primary' => true],
                    ['label' => '✏️ Aendern', 'action' => 'change_offer']]];
        }
        if ($action === 'go_duration') return $this->askDuration($s);
        if ($action === 'change_offer') return ['reply' => 'Beschreib dein Angebot nochmal.', 'phase' => 'offer', 'state' => $s];
        return ['reply' => 'Was ist dein Angebot?', 'phase' => 'offer', 'state' => $s,
            'buttons' => [['label' => '⏩ Ueberspringen', 'action' => 'skip_offer']]];
    }

    private function askDuration(array $s): array
    {
        return ['reply' => "Wie lang soll dein Webinar sein? 45-60 Min sind ideal fuer Verkaufs-Webinare.",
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
            return ['reply' => "**{$s['duration']} Minuten** — perfekt. Gliederung wird erstellt... ⏳",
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
                    ['label' => '🔄 Komplett neu', 'action' => 'regenerate_outline']]];
        }
        if (!empty($msg) && !empty($s['outline'])) {
            $s = $this->applyOutlineEdit($msg, $s, $wid);
            return ['reply' => "Angepasst!", 'phase' => 'outline', 'state' => $s, 'outline' => $s['outline'],
                'buttons' => [['label' => '✅ Passt!', 'action' => 'accept_outline', 'primary' => true],
                    ['label' => '🔄 Neu', 'action' => 'regenerate_outline']]];
        }
        return $this->askDuration($s);
    }

    private function handleConversion(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'explain_conversion') {
            return ['reply' => "Conversion-Elemente erhoehen die Verkaufsrate:\n\n• **CTA** — Aufruf zum Handeln\n• **Fake-Chat** — Social Proof\n• **Viewer-Count** — Zuschauerzahl\n• **Scarcity** — Verknappung\n• **CTA-Ablauf** — Zeitlimit fuers Angebot\n\nAlles wird automatisch generiert.",
                'phase' => 'conversion', 'state' => $s,
                'buttons' => [['label' => '✅ Generieren!', 'action' => 'generate_conversion', 'primary' => true]]];
        }
        if ($action === 'generate_conversion' || $action === 'regenerate_conversion') return $this->generateConversion($s, $wid);
        if ($action === 'accept_conversion') {
            $s['type'] = 'evergreen';
            $s['schedule_times'] = ['10:00', '14:00', '18:00', '20:00'];
            return $this->showSummary($s);
        }
        return ['reply' => "Conversion-Elemente erstellen?", 'phase' => 'conversion', 'state' => $s,
            'buttons' => [['label' => '✅ Ja!', 'action' => 'generate_conversion', 'primary' => true]]];
    }

    private function handleSchedule(string $msg, ?string $action, array $s): array
    {
        // Nur Evergreen — direkt zur Zusammenfassung
        $s['type'] = 'evergreen';
        $s['schedule_times'] = ['10:00', '14:00', '18:00', '20:00'];
        return $this->showSummary($s);
    }

    private function handleConfirm(?string $action, array $s): array
    {
        if ($action === 'back') return [
            'reply' => 'Was moechtest du aendern?', 'phase' => 'conversion', 'state' => $s,
            'buttons' => [['label' => '🔄 Conversion neu', 'action' => 'regenerate_conversion'],
                ['label' => '📝 Gliederung aendern', 'action' => 'accept_outline']]];
        if ($action === 'confirm_create') {
            return ['reply' => "Webinar wird erstellt + KI-Skript generiert... 🚀",
                'phase' => 'creating', 'state' => $s, 'trigger_create' => true];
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
        $ragCtx = $this->getRagContext($wid, $s, "Webinar Gliederung {$topic}");
        $prompt = "Erstelle eine hochkonvertierende Webinar-Gliederung.\nThema: \"{$topic}\"\nZielgruppe: {$audience}\nDauer: {$duration} Min\nAngebot: {$offer}\n\nStruktur: Hook (5min) → Problem → Loesung/Content → Social Proof → Pitch/CTA → Bonus/Scarcity → Q&A.\n\nNUR JSON-Array:\n[{\"title\": \"...\", \"description\": \"...\", \"minutes\": 5}]";
        $system = 'Webinar-Conversion-Experte. NUR JSON.';
        if ($ragCtx) { $system .= "\nNutze Wissensdatenbank fuer praezisere Inhalte."; $prompt .= "\n{$ragCtx}"; }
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
        $ragCtx = $this->getRagContext($wid, $s, "Conversion {$topic} {$offer}");
        $prompt = "Generiere Conversion-Elemente fuer ein Evergreen-Webinar.\nThema: \"{$topic}\"\nAngebot: {$offer} ({$price}€)\nDauer: {$duration}min\n\nNUR JSON:\n{\"cta_text\": \"...\", \"cta_button_text\": \"...\", \"cta_expires_after\": 600, \"cta_urgency_text\": \"Angebot endet in\", \"scarcity_text\": \"Nur noch X Plaetze...\", \"exit_popup_text\": \"...\", \"fake_viewers\": 150, \"seats_total\": 100, \"seats_display\": 87, \"description\": \"2 Saetze\", \"fake_chats\": [{\"name\": \"...\", \"message\": \"...\", \"show_at_second\": 60}]}";
        $system = 'Conversion-Experte. NUR JSON.';
        if ($ragCtx) { $system .= "\nNutze Fachwissen fuer glaubwuerdigere Texte."; $prompt .= "\n{$ragCtx}"; }
        try {
            $result = $this->ai->chat($system, [['role'=>'user','content'=>$prompt]], '', $wid);
            $conv = $this->parseJson($result['content']);
        } catch (\Throwable $e) { $conv = null; }
        if (!$conv) {
            $conv = ['cta_text'=>'Sichere dir jetzt deinen Platz!','cta_button_text'=>'Jetzt kaufen',
                'cta_expires_after'=>600,'cta_urgency_text'=>'Angebot endet in',
                'scarcity_text'=>'Nur noch wenige Plaetze!','exit_popup_text'=>'Warte! Dein Bonus wartet.',
                'fake_viewers'=>150,'seats_total'=>100,'seats_display'=>87,'description'=>$topic,
                'fake_chats'=>[['name'=>'Anna M.','message'=>'Genau was ich gesucht habe!','show_at_second'=>120]]];
        }
        $s = array_merge($s, $conv);
        $chatCount = count($s['fake_chats'] ?? []);
        $expMin = round(($conv['cta_expires_after'] ?? 600) / 60);
        return ['reply' => "Conversion-Elemente fertig! 🔥\n\n• **CTA:** {$conv['cta_text']}\n• **Button:** {$conv['cta_button_text']}\n• **CTA-Ablauf:** {$expMin} Minuten\n• **Scarcity:** {$conv['scarcity_text']}\n• **Zuschauer:** {$conv['fake_viewers']}\n• **Plaetze:** {$conv['seats_display']}/{$conv['seats_total']}\n• **Chat-Nachrichten:** {$chatCount}\n\nPasst das?",
            'phase' => 'conversion', 'state' => $s,
            'buttons' => [['label' => '✅ Perfekt!', 'action' => 'accept_conversion', 'primary' => true],
                ['label' => '🔄 Nochmal', 'action' => 'regenerate_conversion']]];
    }

    private function showSummary(array $s): array
    {
        $sections = count($s['outline'] ?? []);
        $chats = count($s['fake_chats'] ?? []);
        $offer = !empty($s['offer_title']) ? $s['offer_title'] : 'Keins';
        $expMin = round(($s['cta_expires_after'] ?? 600) / 60);
        return ['reply' => "Fast geschafft! Zusammenfassung:\n\n📌 **Thema:** {$s['topic']}\n👥 **Zielgruppe:** {$s['audience']}\n⏱ **Dauer:** {$s['duration']} Min\n📺 **Typ:** Evergreen\n💰 **Angebot:** {$offer}\n📝 **Abschnitte:** {$sections}\n💬 **Chat-Nachrichten:** {$chats}\n🎯 **CTA:** {$s['cta_text']}\n⏰ **CTA-Ablauf:** {$expMin} Min\n\n⚠️ **Hinweis:** Nach der Erstellung wird ein KI-Skript generiert. Du musst dann noch dein **Webinar-Video einbinden**, damit das Webinar live gehen kann.",
            'phase' => 'confirm', 'state' => $s,
            'buttons' => [['label' => '🚀 Erstellen!', 'action' => 'confirm_create', 'primary' => true],
                ['label' => '← Zurueck', 'action' => 'back']]];
    }

    // ═══════════════════════════════════════════════════════════
    // INTELLIGENCE + HELPERS
    // ═══════════════════════════════════════════════════════════

    private function aiAssess(int $wid, string $input, string $field): string
    {
        $prompt = "Ist das ein konkretes Webinar-Thema? \"{$input}\"\n'clear' oder 'unclear'.";
        try {
            $result = $this->ai->chat('Antworte NUR: clear oder unclear.', [
                ['role'=>'user','content'=>$prompt]], '', $wid, 0.1, 10);
            $a = strtolower(trim($result['content'] ?? ''));
            return str_contains($a, 'clear') && !str_contains($a, 'unclear') ? 'clear' : 'unclear';
        } catch (\Throwable $e) { return 'clear'; }
    }

    private function fallbackOutline(int $d): array
    {
        return [
            ['title'=>'Hook & Begruessung','description'=>'Aufmerksamkeit gewinnen','minutes'=>5],
            ['title'=>'Das Problem','description'=>'Schmerzpunkte ansprechen','minutes'=>(int)($d*0.15)],
            ['title'=>'Die Loesung','description'=>'Methode vorstellen','minutes'=>(int)($d*0.35)],
            ['title'=>'Social Proof','description'=>'Ergebnisse zeigen','minutes'=>(int)($d*0.1)],
            ['title'=>'Das Angebot','description'=>'Pitch mit CTA','minutes'=>(int)($d*0.15)],
            ['title'=>'Bonus & Scarcity','description'=>'Verknappung','minutes'=>(int)($d*0.1)],
            ['title'=>'Q&A & Abschluss','description'=>'Fragen, letzter CTA','minutes'=>(int)($d*0.1)],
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
            $json = json_encode($s['outline']);
            $result = $this->ai->chat('Webinar-Editor. NUR JSON-Array.', [
                ['role'=>'user','content'=>"Gliederung: {$json}\nAenderung: \"{$msg}\"\nKomplett aktualisiert zurueck."]], '', $wid);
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
