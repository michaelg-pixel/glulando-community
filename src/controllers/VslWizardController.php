<?php
/**
 * glulando.de — VSL Wizard Controller v1.0
 * Phasen: topic → audience → style → script → voice → confirm
 * KI generiert conversion-optimiertes VSL-Skript + Video-Erstellung
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\CreditService;

class VslWizardController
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
        $parts = array_filter([$state['topic'] ?? '', $state['audience'] ?? '', $extra]);
        if (empty($parts)) return '';
        try {
            $chunks = $this->rag->retrieve($wid, implode(' ', $parts));
            return empty($chunks) ? '' : $this->rag->buildContextBlock($chunks);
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
            'topic'    => $this->handleTopic($message, $action, $state, $wid),
            'audience' => $this->handleAudience($message, $action, $state, $wid),
            'style'    => $this->handleStyle($message, $action, $state, $wid),
            'script'   => $this->handleScript($message, $action, $state, $wid),
            'voice'    => $this->handleVoice($message, $action, $state, $wid),
            'confirm'  => $this->handleConfirm($action, $state),
            default    => ['reply' => 'Phase nicht erkannt.', 'phase' => 'topic', 'state' => $state],
        };
        Response::success($result);
    }

    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $s = $input['state'] ?? [];

        if (empty($s['topic']) || empty($s['script'])) {
            Response::error('Daten unvollstaendig.', 422);
            return;
        }

        // Credits abziehen
        $creditKey = $s['credit_key'] ?? 'vsl_script';
        $credits = new CreditService();
        $cost = $credits->getCost($creditKey, $wid);
        if (!$credits->deduct($user->sub, $wid, $cost, "VSL: {$s['topic']}")) {
            Response::error('Nicht genuegend Credits.', 402);
            return;
        }

        $duration = (int)($s['duration_minutes'] ?? 10);
        $ctaTs = (int)($duration * 0.75 * 60);

        $vslId = $this->db->insert('vsls', [
            'webapp_id'        => $wid,
            'title'            => $s['topic'],
            'headline'         => $s['headline'] ?? $s['topic'],
            'subheadline'      => $s['subheadline'] ?? '',
            'video_url'        => '',
            'cta_enabled'      => 1,
            'cta_timestamp'    => $ctaTs,
            'cta_text'         => $s['cta_text'] ?? 'Jetzt sichern!',
            'cta_url'          => $s['cta_url'] ?? '',
            'countdown_enabled'=> !empty($s['countdown']) ? 1 : 0,
            'countdown_minutes'=> (int)($s['countdown_minutes'] ?? 15),
            'exit_popup_enabled'=> !empty($s['exit_popup_text']) ? 1 : 0,
            'exit_popup_text'  => $s['exit_popup_text'] ?? '',
            'background_color' => $s['bg_color'] ?? '#000000',
            'text_color'       => $s['text_color'] ?? '#FFFFFF',
            'status'           => 'draft',
        ]);

        // Skript als Notiz speichern (für spätere TTS-Pipeline)
        $this->db->execute(
            "UPDATE vsls SET subheadline = ? WHERE id = ?",
            [mb_substr($s['script'], 0, 500), $vslId]
        );

        Response::success(['vsl_id' => $vslId, 'credits_used' => $cost]);
    }

    // ═══════════════════════════════════════════════════
    // PHASE HANDLERS
    // ═══════════════════════════════════════════════════

    private function greet(): array
    {
        return [
            'reply' => "Hey! Lass uns ein Video Sales Letter erstellen, das wirklich konvertiert 🎬\n\nEin VSL ist dein staerkstes Verkaufstool — ein kurzes Video, das dein Angebot so praesentiert, dass Zuschauer gar nicht anders koennen als zu kaufen.\n\nWas moechtest du mit deinem VSL verkaufen?",
            'phase' => 'topic',
            'state' => [],
            'buttons' => [
                ['label' => '💡 Hilf mir, ein Thema zu finden', 'action' => 'need_help'],
                ['label' => '✅ Ich weiss schon was', 'action' => 'have_topic'],
            ],
        ];
    }

    private function handleTopic(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'need_help') {
            $reply = $this->aiRespond($wid, 'User braucht Hilfe beim VSL-Thema.', '', 'Frage den User: Was verkaufst du? Kurs, Coaching, Produkt? Gib 2-3 Beispiele. Kurz und freundlich.', $s);
            if (!$reply) $reply = "Kein Problem! Erzaehl mir kurz:\n\n• Was bietest du an? (Kurs, Coaching, Produkt...)\n• Was ist der groesste Vorteil fuer deine Kunden?";
            return ['reply' => $reply, 'phase' => 'topic', 'state' => $s];
        }
        if ($action === 'have_topic') {
            return ['reply' => 'Super! Beschreib mir dein Angebot — was verkaufst du und fuer wen?', 'phase' => 'topic', 'state' => $s];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Was moechtest du mit deinem VSL verkaufen?', 'phase' => 'topic', 'state' => $s];

        $s['topic'] = $msg;
        $reply = $this->aiRespond($wid, "VSL-Produkt: \"{$msg}\"", $msg, "Bestatige das Thema warmherzig (1 Satz). Frage dann nach der Zielgruppe. Kurz.", $s);
        if (!$reply) $reply = "**{$msg}** — starkes Angebot! 🎯\n\nWer ist deine ideale Zielgruppe? Beschreib mir kurz, wen du erreichen willst.";

        return ['reply' => $reply, 'phase' => 'audience', 'state' => $s,
            'buttons' => [['label' => '🤔 Hilf mir dabei', 'action' => 'audience_help']]];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'audience_help') {
            $reply = $this->aiRespond($wid, "VSL: \"{$s['topic']}\". User ist unsicher bei Zielgruppe.", '', 'Hilf mit 2-3 gezielten Fragen die Zielgruppe einzugrenzen.', $s);
            if (!$reply) $reply = "Denk mal an deinen besten Kunden:\n• Wer kauft normalerweise bei dir?\n• Was ist deren groesstes Problem?\n\nErzaehl mir einfach, was dir einfaellt.";
            return ['reply' => $reply, 'phase' => 'audience', 'state' => $s];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Wer ist deine Zielgruppe?', 'phase' => 'audience', 'state' => $s];

        $s['audience'] = $msg;
        return [
            'reply' => "Perfekt — **{$msg}** ✅\n\nWelchen VSL-Stil moechtest du?",
            'phase' => 'style', 'state' => $s,
            'options' => ['Emotional & Storytelling', 'Direkt & Faktenbasiert', 'Problem-Loesung (Klassisch)', 'Premium & Exklusiv'],
        ];
    }

    private function handleStyle(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Waehle einen VSL-Stil:', 'phase' => 'style', 'state' => $s,
            'options' => ['Emotional & Storytelling', 'Direkt & Faktenbasiert', 'Problem-Loesung (Klassisch)', 'Premium & Exklusiv']];

        $s['style'] = $msg;
        return [
            'reply' => "**{$msg}** — gute Wahl! ✨\n\nWie lang soll dein VSL sein?",
            'phase' => 'script', 'state' => $s,
            'buttons' => [
                ['label' => '⚡ 5 Min (Kurzform)', 'action' => 'duration:5'],
                ['label' => '📺 10 Min (Standard)', 'action' => 'duration:10', 'primary' => true],
                ['label' => '🎬 15 Min (Ausfuehrlich)', 'action' => 'duration:15'],
            ],
        ];
    }

    private function handleScript(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'duration:')) {
            $s['duration_minutes'] = (int)substr($action, 9);
            return ['reply' => "**{$s['duration_minutes']} Minuten** — perfekt. Ich schreibe jetzt dein VSL-Skript... ⏳", 'phase' => 'script', 'state' => $s, 'auto_action' => 'generate_script'];
        }

        if ($action === 'generate_script' || $action === 'regenerate_script') {
            return $this->generateScript($s, $wid);
        }

        if ($action === 'accept_script') {
            return [
                'reply' => "Skript steht! 📝\n\nJetzt zur Stimme — welchen Voice-Provider moechtest du?",
                'phase' => 'voice', 'state' => $s,
                'buttons' => [
                    ['label' => '🎤 ElevenLabs (Premium)', 'action' => 'voice:elevenlabs'],
                    ['label' => '🔊 OpenAI TTS (Standard)', 'action' => 'voice:openai', 'primary' => true],
                    ['label' => '💰 Google TTS (Guenstig)', 'action' => 'voice:google'],
                    ['label' => '⏩ Nur Skript (kein Audio)', 'action' => 'voice:none'],
                ],
            ];
        }

        if (!empty($msg) && !empty($s['script'])) {
            // User will Skript anpassen
            $s = $this->applyScriptEdit($msg, $s, $wid);
            return ['reply' => "Angepasst! Schau nochmal drueber:", 'phase' => 'script', 'state' => $s,
                'script_preview' => $s['script'] ?? '',
                'buttons' => [['label' => '✅ Passt!', 'action' => 'accept_script', 'primary' => true], ['label' => '🔄 Komplett neu', 'action' => 'regenerate_script']]];
        }

        return ['reply' => 'Waehle die Dauer fuer dein VSL:', 'phase' => 'script', 'state' => $s,
            'buttons' => [['label' => '⚡ 5 Min', 'action' => 'duration:5'], ['label' => '📺 10 Min', 'action' => 'duration:10'], ['label' => '🎬 15 Min', 'action' => 'duration:15']]];
    }

    private function handleVoice(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'voice:')) {
            $voice = substr($action, 6);
            $s['voice_provider'] = $voice;
            $dur = $s['duration_minutes'] ?? 10;
            $costs = ['none' => 2, 'google' => ($dur <= 10 ? 5 : 8), 'openai' => ($dur <= 10 ? 5 : 8), 'elevenlabs' => ($dur <= 10 ? 10 : 13)];
            $s['total_credits'] = $costs[$voice] ?? 5;
            $s['credit_key'] = $voice === 'none' ? 'vsl_script' : "vsl_complete_{$dur}";
            return $this->showSummary($s);
        }
        return ['reply' => 'Waehle einen Voice-Provider:', 'phase' => 'voice', 'state' => $s,
            'buttons' => [['label' => '🎤 ElevenLabs', 'action' => 'voice:elevenlabs'], ['label' => '🔊 OpenAI TTS', 'action' => 'voice:openai'], ['label' => '💰 Google TTS', 'action' => 'voice:google'], ['label' => '⏩ Nur Skript', 'action' => 'voice:none']]];
    }

    private function handleConfirm(?string $action, array $s): array
    {
        if ($action === 'back') return ['reply' => 'Was moechtest du aendern?', 'phase' => 'voice', 'state' => $s,
            'buttons' => [['label' => '🎤 ElevenLabs', 'action' => 'voice:elevenlabs'], ['label' => '🔊 OpenAI', 'action' => 'voice:openai'], ['label' => '💰 Google', 'action' => 'voice:google'], ['label' => '⏩ Kein Audio', 'action' => 'voice:none']]];
        if ($action === 'confirm_create') return ['reply' => 'VSL wird erstellt... 🚀', 'phase' => 'creating', 'state' => $s, 'trigger_create' => true];
        return ['reply' => 'Soll ich das VSL jetzt erstellen?', 'phase' => 'confirm', 'state' => $s,
            'buttons' => [['label' => '🚀 VSL erstellen!', 'action' => 'confirm_create', 'primary' => true], ['label' => '← Zurueck', 'action' => 'back']]];
    }

    // ═══════════════════════════════════════════════════
    // GENERATORS
    // ═══════════════════════════════════════════════════

    private function generateScript(array $s, int $wid): array
    {
        $ragCtx = $this->getRagContext($wid, $s, "VSL Skript {$s['topic']}");
        $dur = $s['duration_minutes'] ?? 10;
        $wordsTarget = $dur * 140; // ~140 Wörter/Min gesprochen

        $prompt = "Schreibe ein konvertierendes VSL-Skript (Video Sales Letter).\nProdukt: \"{$s['topic']}\"\nZielgruppe: {$s['audience']}\nStil: {$s['style']}\nDauer: {$dur} Min (~{$wordsTarget} Woerter)\n\nStruktur:\n1. HOOK (erste 10 Sekunden — fesseln!)\n2. PROBLEM (Schmerz der Zielgruppe)\n3. AGITATION (Konsequenzen wenn nichts passiert)\n4. LOESUNG (dein Produkt als Antwort)\n5. SOCIAL PROOF (Ergebnisse, Testimonials)\n6. ANGEBOT + CTA (klarer Call-to-Action)\n7. SCARCITY (Verknappung/Dringlichkeit)\n\nAntworte NUR mit dem Skript-Text. Keine Regieanweisungen. Schreib in der Du-Form, deutsch.\n\nZusaetzlich: Gib am ENDE nach --- folgendes JSON:\n{\"headline\": \"...\", \"subheadline\": \"...\", \"cta_text\": \"...\", \"exit_popup_text\": \"...\"}";

        $system = "Du bist ein Elite-VSL-Copywriter. Schreib emotionalen, ueberzeugenden Verkaufstext der konvertiert.";
        if ($ragCtx) { $prompt .= "\n{$ragCtx}"; $system .= " Nutze das Fachwissen des Users fuer praezisere Argumente."; }

        try {
            $result = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.8, 4000);
            $content = trim($result['content'] ?? '');
            $parts = explode('---', $content, 2);
            $script = trim($parts[0]);
            $meta = null;
            if (isset($parts[1])) {
                $meta = $this->parseJson(trim($parts[1]));
            }
            $s['script'] = $script;
            if ($meta) {
                $s['headline'] = $meta['headline'] ?? $s['topic'];
                $s['subheadline'] = $meta['subheadline'] ?? '';
                $s['cta_text'] = $meta['cta_text'] ?? 'Jetzt sichern!';
                $s['exit_popup_text'] = $meta['exit_popup_text'] ?? '';
            }
        } catch (\Throwable $e) {
            $s['script'] = "Hook: [Dein starker Einstieg hier]\n\nProblem: [Beschreibe den Schmerz]\n\nLoesung: {$s['topic']}\n\nCTA: Jetzt sichern!";
            $s['headline'] = $s['topic'];
            $s['cta_text'] = 'Jetzt sichern!';
        }

        $wordCount = str_word_count($s['script']);
        return [
            'reply' => "Dein VSL-Skript ist fertig! ✍️\n\n📊 **{$wordCount} Woerter** (~{$dur} Min Sprechzeit)\n\nDu kannst mir Aenderungen schreiben, z.B. \"Mach den Hook emotionaler\" oder \"Fuege mehr Social Proof ein\".",
            'phase' => 'script', 'state' => $s,
            'script_preview' => $s['script'],
            'buttons' => [
                ['label' => '✅ Skript ist perfekt!', 'action' => 'accept_script', 'primary' => true],
                ['label' => '🔄 Komplett neu schreiben', 'action' => 'regenerate_script'],
            ],
        ];
    }

    private function applyScriptEdit(string $msg, array $s, int $wid): array
    {
        try {
            $ragCtx = $this->getRagContext($wid, $s, $msg);
            $prompt = "Aktuelles VSL-Skript:\n{$s['script']}\n\nAenderungswunsch: \"{$msg}\"\n\nGib das komplette aktualisierte Skript zurueck. Nur den Text, keine Erklaerungen.";
            if ($ragCtx) $prompt .= "\n{$ragCtx}";
            $result = $this->ai->chat('Du bist ein VSL-Copywriter. Gib NUR das ueberarbeitete Skript zurueck.', [['role' => 'user', 'content' => $prompt]], '', $wid, 0.7, 4000);
            $s['script'] = trim($result['content'] ?? $s['script']);
        } catch (\Throwable $e) {}
        return $s;
    }

    private function showSummary(array $s): array
    {
        $voiceLabels = ['none' => 'Kein Audio', 'google' => 'Google TTS', 'openai' => 'OpenAI TTS', 'elevenlabs' => 'ElevenLabs (Premium)'];
        $voice = $voiceLabels[$s['voice_provider'] ?? 'none'] ?? $s['voice_provider'];
        $credits = $s['total_credits'] ?? 5;

        return [
            'reply' => "Zusammenfassung deines VSL:\n\n🎬 **Produkt:** {$s['topic']}\n👥 **Zielgruppe:** {$s['audience']}\n🎨 **Stil:** {$s['style']}\n⏱ **Dauer:** {$s['duration_minutes']} Min\n🎤 **Voice:** {$voice}\n💎 **Credits:** {$credits}\n\nSoll ich loslegen?",
            'phase' => 'confirm', 'state' => $s,
            'buttons' => [
                ['label' => "🚀 VSL erstellen ({$credits} Credits)", 'action' => 'confirm_create', 'primary' => true],
                ['label' => '← Zurueck', 'action' => 'back'],
            ],
        ];
    }

    // ═══════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════

    private function aiRespond(int $wid, string $ctx, string $msg, string $inst, array $state = []): string
    {
        $ragCtx = $this->getRagContext($wid, $state, $msg);
        $system = "Du bist ein freundlicher VSL-Experte auf einer SaaS-Plattform. Du sprichst Deutsch, duzt den User.\nRegeln: Kurz (2-4 Saetze), natuerlich, empathisch. Max 1-2 Emojis.\n{$inst}";
        $content = "Kontext: {$ctx}\nUser: \"{$msg}\"";
        if ($ragCtx) $content .= "\n{$ragCtx}";
        try {
            $r = $this->ai->chat($system, [['role' => 'user', 'content' => $content]], '', $wid, 0.8, 300);
            return trim($r['content'] ?? '');
        } catch (\Throwable $e) { return ''; }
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
