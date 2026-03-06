<?php
/**
 * glulando.de — Course Wizard Controller v2.1
 * v2.1: Empathisch + Credit-bewusst + RAG
 * 
 * POST /api/v1/admin/course-wizard/chat   → Wizard-Nachricht senden
 * POST /api/v1/admin/course-wizard/start  → Pipeline starten
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\TtsService;

class CourseWizardController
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

    private function getRagContext(int $wid, array $s, string $extra = ''): string
    {
        $parts = array_filter([$s['topic'] ?? '', $s['audience'] ?? '', $extra]);
        if (empty($parts)) return '';
        try {
            $chunks = $this->rag->retrieve($wid, implode(' ', $parts));
            return empty($chunks) ? '' : $this->rag->buildContextBlock($chunks);
        } catch (\Throwable $e) { return ''; }
    }

    private function aiRespond(int $wid, string $ctx, string $msg, string $instr, array $s = []): string
    {
        $rag = $this->getRagContext($wid, $s, $msg);
        $system = "Du bist ein warmherziger Kurs-Assistent. Deutsch, Du-Form, geduldig und ermutigend.
Regeln:
- Antworte KURZ (2-4 Saetze), natuerlich, empathisch — wie ein guter Freund der sich auskennt
- Max 1-2 Emojis pro Antwort
- Wenn der User unsicher ist: ermutige ihn, gib Beispiele, frag sanft nach
- Draenge NIE zum naechsten Schritt — der User bestimmt das Tempo
- Nutze RAG-Wissen fuer bessere Vorschlaege, erwaehne es aber NICHT
- Wenn Credits relevant sind: stelle den WERT in den Vordergrund, nicht die Kosten
{$instr}";
        $content = "Kontext: {$ctx}\n\nUser sagt: \"{$msg}\"";
        if ($rag) $content .= "\n{$rag}";
        try {
            $r = $this->ai->chat($system, [['role' => 'user', 'content' => $content]], '', $wid, 0.8, 300);
            return trim($r['content'] ?? '');
        } catch (\Throwable $e) { return ''; }
    }

    private function aiAssess(int $wid, string $input, string $field): string
    {
        $prompts = [
            'topic' => "Ist das ein konkretes Kurs-Thema? \"{$input}\"\n'clear' = konkretes Thema (z.B. 'Instagram Marketing fuer Anfaenger').\n'unclear' = zu vage (z.B. 'Marketing', 'weiss nicht').\nAntworte NUR 'clear' oder 'unclear'.",
        ];
        $prompt = $prompts[$field] ?? "Ist diese Eingabe klar? \"{$input}\"\nAntworte NUR 'clear' oder 'unclear'.";
        try {
            $r = $this->ai->chat('Antworte NUR mit einem Wort: clear oder unclear.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid, 0.1, 10);
            $a = strtolower(trim($r['content'] ?? ''));
            return str_contains($a, 'clear') && !str_contains($a, 'unclear') ? 'clear' : 'unclear';
        } catch (\Throwable $e) { return 'clear'; }
    }

    public function chat(array $params): void
    {
        $this->getAuthUser();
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
            'length'   => $this->handleLength($message, $action, $state, $wid),
            'outline'  => $this->handleOutline($message, $action, $state, $wid),
            'voice'    => $this->handleVoice($message, $action, $state, $wid),
            'confirm'  => $this->handleConfirm($action, $state),
            default    => ['reply' => 'Phase nicht erkannt.', 'phase' => 'topic', 'state' => $state],
        };
        Response::success($result);
    }

    public function startPipeline(array $params): void
    {
        $this->getAuthUser();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $state = $input['state'] ?? [];
        if (empty($state['topic']) || empty($state['outline'])) {
            Response::error('Kurs-Daten unvollstaendig.', 422);
            return;
        }
        $pipelineInput = [
            'topic' => $state['topic'], 'chapters' => count($state['outline']),
            'level' => $state['level'] ?? 'beginner', 'niche' => $state['audience'] ?? '',
            'voice_provider' => $state['voice_provider'] ?? 'google',
            'voice_config' => $state['voice_config'] ?? [], 'outline' => $state['outline'],
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['_RAW_INPUT'] = json_encode($pipelineInput);
        (new CourseGeneratorController())->generateComplete($params);
    }

    // ═══════════════════════════════════════════════════════════
    // PHASE HANDLERS — EMPATHISCH + CREDIT-BEWUSST
    // ═══════════════════════════════════════════════════════════

    private function greet(): array
    {
        return [
            'reply' => "Hey, schoen dass du hier bist! 🎬\n\nIch begleite dich dabei, einen kompletten Videokurs zu erstellen — mit Struktur, Skripten, Voice-Over und fertigen Videos. Alles in deinem Tempo.\n\nHast du schon eine Idee, oder sollen wir gemeinsam ein Thema finden?",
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
            $rag = $this->getRagContext($wid, $s, 'Kurs Thema Ideen Expertise');
            $reply = $this->aiRespond($wid,
                'User hat noch kein Kurs-Thema.' . ($rag ? ' RAG verfuegbar.' : ''),
                'Ich weiss noch nicht genau, worueber.',
                'Frage freundlich nach Nische, Expertise oder was Kunden ihn am meisten fragen. Gib 2-3 kurze Fragen. Wenn RAG-Wissen da ist, nutze es fuer gezieltere Fragen.', $s);
            if (!$reply) $reply = "Kein Problem, das finden wir zusammen raus!\n\nErzaehl mir kurz: In welchem Bereich bist du Experte? Was fragen dich deine Kunden am haeufigsten?";
            return ['reply' => $reply, 'phase' => 'topic', 'state' => $s,
                'buttons' => [['label' => '💡 Zeig mir Ideen', 'action' => 'suggest_topics']]];
        }

        if ($action === 'have_topic') {
            return ['reply' => 'Super! Schreib mir einfach dein Thema — auch als groben Gedanken, muss nicht perfekt sein.', 'phase' => 'topic', 'state' => $s];
        }

        if ($action === 'suggest_topics') {
            $niche = $s['niche_hint'] ?? '';
            $rag = $this->getRagContext($wid, $s, $niche ?: 'Kurs Themen Expertise');
            $hint = $rag ? "\nNutze dieses Wissen fuer passendere Vorschlaege:{$rag}\n" : '';
            $prompt = $niche
                ? "Der User arbeitet im Bereich \"{$niche}\".{$hint}Schlage 4 konkrete Kurs-Themen vor. NUR JSON-Array."
                : "{$hint}Schlage 4 profitable Online-Kurs-Themen vor. NUR JSON-Array mit Strings.";
            $ideas = $this->aiSuggest($wid, 'topic_ideas', $prompt);
            return ['reply' => 'Hier ein paar Ideen — klick drauf oder schreib dein eigenes:', 'phase' => 'topic', 'state' => $s, 'options' => $ideas];
        }

        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Was ist dein Kursthema? Einfach drauflos schreiben!', 'phase' => 'topic', 'state' => $s,
            'buttons' => [['label' => '💡 Hilf mir', 'action' => 'need_help']]];

        // KI bewertet ob Thema konkret genug ist
        $assessment = $this->aiAssess($wid, $msg, 'topic');
        if ($assessment === 'unclear') {
            $s['niche_hint'] = $msg;
            $reply = $this->aiRespond($wid,
                "User hat als Kurs-Thema geschrieben: \"{$msg}\"",
                $msg,
                'Das klingt noch vage. Hilf dem User, daraus ein konkretes Thema zu machen. Schlage 2 konkretere Varianten vor.', $s);
            if (!$reply) $reply = "Spannende Richtung! Lass uns das etwas schaerfen.\n\nMeinst du eher \"Die Grundlagen von {$msg} fuer Einsteiger\" oder \"Fortgeschrittene {$msg}-Strategien\"?\n\nOder beschreib nochmal genauer, was du dir vorstellst.";
            return ['reply' => $reply, 'phase' => 'topic', 'state' => $s,
                'buttons' => [['label' => '💡 Zeig mir Ideen dazu', 'action' => 'suggest_topics']]];
        }

        $s['topic'] = $msg;
        $rag = $this->getRagContext($wid, $s, "Zielgruppe {$msg}");
        $hint = $rag ? "\nNutze dieses Wissen:{$rag}\n" : '';
        $audiences = $this->aiSuggest($wid, 'audiences',
            "Fuer den Online-Kurs \"{$msg}\":{$hint}Schlage 4 passende Zielgruppen vor. NUR JSON-Array.");

        $reply = $this->aiRespond($wid, "User hat Kurs-Thema gewaehlt: \"{$msg}\"", $msg,
            'Bestatige warmherzig (1 Satz). Frage dann, wer die Zielgruppe ist.', $s);
        if (!$reply) $reply = "**{$msg}** — das wird ein richtig guter Kurs! 🎯\n\nWer soll den Kurs sehen? Beschreib deine Zielgruppe oder waehle eine:";

        return ['reply' => $reply, 'phase' => 'audience', 'state' => $s,
            'options' => $audiences,
            'buttons' => [['label' => '🤔 Bin mir unsicher', 'action' => 'audience_help']]];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'audience_help') {
            $reply = $this->aiRespond($wid,
                "Kurs: \"{$s['topic']}\". User unsicher bei Zielgruppe.",
                'Ich weiss nicht genau, wen ich ansprechen soll.',
                'Hilf dem User ermutigend. Frage: Wer kauft normalerweise bei dir? Wer fragt dich um Rat? Gib 2-3 sanfte Hilfe-Fragen.', $s);
            if (!$reply) $reply = "Kein Problem — das geht vielen so am Anfang!\n\nDenk mal kurz nach: Wer fragt dich im Alltag am meisten um Rat? Was fuer Leute kommen zu dir? Erzaehl mir einfach, was dir einfaellt.";
            return ['reply' => $reply, 'phase' => 'audience', 'state' => $s];
        }

        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Fuer wen ist der Kurs gedacht?', 'phase' => 'audience', 'state' => $s];

        $s['audience'] = $msg;

        $reply = $this->aiRespond($wid, "Kurs: \"{$s['topic']}\", Zielgruppe: \"{$msg}\"", $msg,
            'Bestatige warmherzig (1 Satz). Leite dann zur Laenge ueber: Frage, wie umfangreich der Kurs werden soll. Erwaehne, dass ein groesserer Kurs mehr Wert fuer die Zielgruppe bietet.', $s);
        if (!$reply) $reply = "**{$msg}** — perfekte Zielgruppe fuer dieses Thema! ✅\n\nWie umfangreich soll der Kurs werden? Mehr Kapitel bedeuten mehr Tiefe und mehr Mehrwert fuer deine Teilnehmer.";

        $credits3 = $this->estimateCredits(3, 'google');
        $credits5 = $this->estimateCredits(5, 'google');
        $credits7 = $this->estimateCredits(7, 'google');
        $credits10 = $this->estimateCredits(10, 'google');

        return [
            'reply' => $reply, 'phase' => 'length', 'state' => $s,
            'buttons' => [
                ['label' => "⚡ Kompakt (3 Kapitel) · ~{$credits3} Credits", 'action' => 'chapters:3'],
                ['label' => "📚 Standard (5 Kapitel) · ~{$credits5} Credits", 'action' => 'chapters:5'],
                ['label' => "🎓 Ausfuehrlich (7 Kap.) · ~{$credits7} Credits", 'action' => 'chapters:7'],
                ['label' => "🏆 Masterclass (10 Kap.) · ~{$credits10} Credits", 'action' => 'chapters:10'],
            ],
        ];
    }

    private function handleLength(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'length_help') {
            $reply = $this->aiRespond($wid,
                "Kurs: \"{$s['topic']}\", Zielgruppe: \"{$s['audience']}\". User unsicher bei Kurslaenge.",
                'Wie viele Kapitel soll ich nehmen?',
                'Hilf dem User bei der Entscheidung. Erklaere: 3 Kap = schneller Einstieg, 5 = solider Kurs, 7-10 = Premium mit Tiefgang. Empfiehl 5-7 als sweet spot. Erwaehne, dass ein ausfuehrlicherer Kurs den Kursteilnehmern mehr Mehrwert bietet und professioneller wirkt.', $s);
            if (!$reply) $reply = "Gute Frage! Hier eine Orientierung:\n\n• **3 Kapitel** — schneller Einstiegskurs, ideal fuer ein spezifisches Problem\n• **5 Kapitel** — solider Kurs mit gutem Lernbogen\n• **7-10 Kapitel** — Premium-Kurs mit echtem Tiefgang\n\nFuer die meisten Themen ist **5-7** der Sweet Spot — professionell genug um Vertrauen aufzubauen.";
            return ['reply' => $reply, 'phase' => 'length', 'state' => $s,
                'buttons' => [
                    ['label' => '📚 5 Kapitel (empfohlen)', 'action' => 'chapters:5'],
                    ['label' => '🎓 7 Kapitel', 'action' => 'chapters:7'],
                ]];
        }

        $chapters = 5;
        if ($action && str_starts_with($action, 'chapters:')) {
            $chapters = (int)substr($action, 9);
        } elseif (preg_match('/(\d+)/', $msg, $m)) {
            $chapters = (int)$m[1];
        }
        $chapters = max(3, min(15, $chapters));
        $s['chapters'] = $chapters;

        $credits = $this->estimateCredits($chapters, 'google');
        $reply = $this->aiRespond($wid,
            "Kurs: \"{$s['topic']}\", {$chapters} Kapitel gewaehlt.",
            "{$chapters} Kapitel",
            "Bestatige warmherzig die Wahl. Erwaehne kurz den Wert: {$chapters} Kapitel = ca. {$credits} Credits fuer einen kompletten, professionellen Videokurs mit Skripten, Voice-Over und Videos. Sage dann dass du die Gliederung generierst.", $s);
        if (!$reply) $reply = "**{$chapters} Kapitel** — gute Wahl! 📚\n\nFuer ca. **{$credits} Credits** bekommst du einen kompletten Videokurs mit Skripten, Voice-Over und fertigen Videos. Ein vergleichbarer Kurs beim Freelancer wuerde hunderte Euro kosten.\n\nIch erstelle jetzt die Gliederung... ⏳";

        return ['reply' => $reply, 'phase' => 'outline', 'state' => $s, 'auto_action' => 'generate_outline'];
    }

    private function handleOutline(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'generate_outline' || $action === 'regenerate_outline') {
            return $this->generateOutline($s, $wid);
        }
        if ($action === 'accept_outline') {
            return $this->transitionToVoice($s, $wid);
        }
        if ($action && str_starts_with($action, 'edit_chapter:')) {
            $idx = (int)substr($action, 13);
            if (!empty($msg) && isset($s['outline'][$idx])) $s['outline'][$idx]['title'] = $msg;
            return ['reply' => "Kapitel " . ($idx+1) . " angepasst! ✏️ Noch etwas aendern, oder passt es?",
                'phase' => 'outline', 'state' => $s, 'outline' => $s['outline'],
                'buttons' => [
                    ['label' => '✅ Passt so!', 'action' => 'accept_outline', 'primary' => true],
                    ['label' => '🔄 Komplett neu', 'action' => 'regenerate_outline'],
                ]];
        }
        if (!empty($msg) && !empty($s['outline'])) {
            $s = $this->applyOutlineEdit($msg, $s, $wid);
            return ['reply' => "Angepasst! Schau mal, ob es jetzt passt:", 'phase' => 'outline', 'state' => $s, 'outline' => $s['outline'],
                'buttons' => [
                    ['label' => '✅ Passt so!', 'action' => 'accept_outline', 'primary' => true],
                    ['label' => '🔄 Komplett neu', 'action' => 'regenerate_outline'],
                ]];
        }
        return ['reply' => 'Moechtest du etwas an der Gliederung aendern? Klick ein Kapitel an oder schreib mir.', 'phase' => 'outline', 'state' => $s];
    }

    private function handleVoice(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'voice_help') {
            $chN = count($s['outline'] ?? []);
            $cEl = $this->estimateCredits($chN, 'elevenlabs');
            $cOa = $this->estimateCredits($chN, 'openai');
            $cGo = $this->estimateCredits($chN, 'google');
            $reply = $this->aiRespond($wid,
                "Kurs: \"{$s['topic']}\", {$chN} Kapitel. User unsicher bei Stimme.",
                'Welche Stimme soll ich nehmen?',
                "Erklaere die 3 Optionen: ElevenLabs = absolut natuerlichste Stimme, kaum von Mensch zu unterscheiden ({$cEl} Credits). OpenAI = sehr gut, natuerlich ({$cOa} Credits). Google = solide Qualitaet, guenstigste Option ({$cGo} Credits). Empfiehl ElevenLabs wenn der Kurs verkauft werden soll — die Stimme macht einen riesigen Unterschied beim Eindruck. Sei dabei nicht pushy, sondern beratend.", $s);
            if (!$reply) $reply = "Gute Frage! Hier der Unterschied:\n\n• **ElevenLabs** ({$cEl} Credits) — klingt am natuerlichsten, kaum von einem Menschen zu unterscheiden. Ideal wenn du den Kurs verkaufen willst.\n• **OpenAI** ({$cOa} Credits) — sehr gute Qualitaet, natuerlicher Klang.\n• **Google** ({$cGo} Credits) — solide Basisqualitaet, am guenstigsten.\n\nMein Tipp: Wenn dein Kurs einen professionellen Eindruck machen soll, lohnt sich ElevenLabs — die Stimme ist das Erste, was Teilnehmer wahrnehmen.";
            return ['reply' => $reply, 'phase' => 'voice', 'state' => $s,
                'buttons' => $this->voiceButtonsWithCredits($s, $wid)];
        }

        if ($action && str_starts_with($action, 'voice:')) {
            $s['voice_provider'] = substr($action, 6);
            $chN = count($s['outline'] ?? []);
            $credits = $this->estimateCredits($chN, $s['voice_provider']);
            $label = $this->voiceLabel($s['voice_provider']);

            $reply = $this->aiRespond($wid,
                "Kurs: \"{$s['topic']}\", {$chN} Kapitel, Stimme: {$label}. Gesamtkosten: {$credits} Credits.",
                "Ich nehme {$label}",
                "Zeige eine warmherzige Zusammenfassung. Betone den Wert: Fuer nur {$credits} Credits bekommt der User einen kompletten, professionellen Videokurs. Frage ob er bereit ist.", $s);
            if (!$reply) $reply = "Perfekt — **{$label}** wird grossartig klingen! 🎤\n\n📊 **Dein Kurs auf einen Blick:**\n• Thema: {$s['topic']}\n• Zielgruppe: {$s['audience']}\n• Kapitel: {$chN}\n• Stimme: {$label}\n• **Investition: {$credits} Credits**\n\nDafuer bekommst du einen komplett fertigen Videokurs mit Skripten, Voice-Over und Videos — bereit zum Veroeffentlichen.\n\nSoll ich loslegen?";

            return ['reply' => $reply, 'phase' => 'confirm', 'state' => $s,
                'buttons' => [
                    ['label' => '🚀 Kurs erstellen!', 'action' => 'confirm_create', 'primary' => true],
                    ['label' => '← Stimme aendern', 'action' => 'back_to_voice'],
                ]];
        }

        return $this->transitionToVoice($s, $wid);
    }

    private function handleConfirm(?string $action, array $s): array
    {
        if ($action === 'back_to_voice') {
            return ['reply' => 'Klar! Welche Stimme passt besser?', 'phase' => 'voice', 'state' => $s,
                'buttons' => $this->voiceButtons()];
        }
        if ($action === 'confirm_create') {
            $credits = $this->estimateCredits(count($s['outline'] ?? []), $s['voice_provider'] ?? 'google');
            return [
                'reply' => "Dein Kurs wird jetzt erstellt! 🚀\n\n**{$credits} Credits** werden verwendet. Das kann 3-10 Minuten dauern — ich halte dich auf dem Laufenden.",
                'phase' => 'creating', 'state' => $s, 'trigger_pipeline' => true,
            ];
        }
        return ['reply' => 'Bereit? Dann lass uns deinen Kurs erstellen!', 'phase' => 'confirm', 'state' => $s,
            'buttons' => [['label' => '🚀 Jetzt erstellen!', 'action' => 'confirm_create', 'primary' => true]]];
    }

    // ═══════════════════════════════════════════════════════════
    // GENERATORS (mit RAG)
    // ═══════════════════════════════════════════════════════════

    private function generateOutline(array $s, int $wid): array
    {
        $topic = $s['topic'] ?? '';
        $audience = $s['audience'] ?? '';
        $chapters = $s['chapters'] ?? 5;
        $rag = $this->getRagContext($wid, $s, "Kurs Gliederung {$topic} {$audience}");

        $prompt = "Erstelle eine Kurs-Gliederung fuer: \"{$topic}\"\nZielgruppe: {$audience}\nKapitel: {$chapters}\n\nJedes Kapitel = klarer Lernfortschritt, Grundlagen zuerst, dann steigern.\nAntworte NUR als JSON-Array:\n[{\"title\": \"Kapitel 1: ...\", \"description\": \"Was gelernt wird\"}]";
        $system = 'Du bist ein Kurs-Experte. Antworte NUR mit validem JSON.';
        if ($rag) {
            $system .= "\n\nNutze das Fachwissen des Users fuer praezisere, relevantere Kapitel. Verwende konkrete Begriffe und Methoden.";
            $prompt .= "\n{$rag}";
        }

        try {
            $r = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid);
            $outline = $this->parseJson($r['content']);
            if (!$outline || !is_array($outline)) $outline = $this->fallbackOutline($topic, $chapters);
        } catch (\Throwable $e) { $outline = $this->fallbackOutline($topic, $chapters); }

        $s['outline'] = $outline;
        $note = $rag ? "\n\n💡 *Dein Expertenwissen aus der Wissensdatenbank ist eingeflossen.*" : '';

        return [
            'reply' => "Hier ist deine Gliederung — klick auf ein Kapitel zum Bearbeiten, oder schreib mir was du aendern moechtest:{$note}",
            'phase' => 'outline', 'state' => $s, 'outline' => $outline,
            'buttons' => [
                ['label' => '✅ Passt so!', 'action' => 'accept_outline', 'primary' => true],
                ['label' => '🔄 Neu generieren', 'action' => 'regenerate_outline'],
            ],
        ];
    }

    private function transitionToVoice(array $s, int $wid): array
    {
        $providers = TtsService::availableProviders($wid);
        if (empty($providers)) {
            $s['voice_provider'] = 'google';
            return $this->handleVoice('', 'voice:google', $s, $wid);
        }

        $chN = count($s['outline'] ?? []);
        $reply = $this->aiRespond($wid,
            "Kurs: \"{$s['topic']}\", {$chN} Kapitel. Jetzt Stimme waehlen.",
            'Gliederung fertig',
            "Freue dich mit dem User ueber die fertige Gliederung. Leite zur Stimmwahl ueber. Erwaehne kurz, dass die Stimme einen grossen Einfluss auf die Kurs-Qualitaet hat.", $s);
        if (!$reply) $reply = "Gliederung steht — sieht richtig gut aus! 📝\n\nJetzt fehlt nur noch die Stimme. Die Stimme macht einen riesigen Unterschied, wie professionell dein Kurs wirkt. Welche soll es sein?";

        return ['reply' => $reply, 'phase' => 'voice', 'state' => $s,
            'buttons' => $this->voiceButtonsWithCredits($s, $wid, $providers)];
    }

    private function voiceButtonsWithCredits(array $s, int $wid, array $providers = ['elevenlabs', 'openai', 'google']): array
    {
        $chN = count($s['outline'] ?? []);
        $meta = [
            'elevenlabs' => ['label' => '🎤 ElevenLabs Premium · ' . $this->estimateCredits($chN, 'elevenlabs') . ' Credits', 'action' => 'voice:elevenlabs'],
            'openai'     => ['label' => '🔊 OpenAI TTS · ' . $this->estimateCredits($chN, 'openai') . ' Credits', 'action' => 'voice:openai'],
            'google'     => ['label' => '🌐 Google TTS · ' . $this->estimateCredits($chN, 'google') . ' Credits', 'action' => 'voice:google'],
        ];
        $btns = array_values(array_filter(array_map(fn($p) => $meta[$p] ?? null, $providers)));
        $btns[] = ['label' => '🤔 Hilf mir bei der Wahl', 'action' => 'voice_help'];
        return $btns;
    }

    private function voiceButtons(array $providers = ['elevenlabs', 'openai', 'google']): array
    {
        $meta = [
            'elevenlabs' => ['label' => '🎤 ElevenLabs (Premium)', 'action' => 'voice:elevenlabs'],
            'openai'     => ['label' => '🔊 OpenAI TTS (Gut)', 'action' => 'voice:openai'],
            'google'     => ['label' => '🌐 Google TTS (Standard)', 'action' => 'voice:google'],
        ];
        return array_values(array_filter(array_map(fn($p) => $meta[$p] ?? null, $providers)));
    }

    private function voiceLabel(string $p): string
    {
        return match ($p) { 'elevenlabs' => 'ElevenLabs Premium', 'openai' => 'OpenAI TTS', default => 'Google TTS' };
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

    private function aiSuggest(int $wid, string $key, string $prompt): array
    {
        try {
            $r = $this->ai->chat('Antworte NUR mit einem JSON-Array von Strings. Kein Markdown.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid, 0.9, 512);
            $p = $this->parseJson($r['content']);
            if (is_array($p) && count($p) > 0) return array_slice($p, 0, 4);
        } catch (\Throwable $e) {}
        return match ($key) {
            'topic_ideas' => ['Social Media Marketing', 'Persoenlichkeitsentwicklung', 'Excel fuer Einsteiger', 'Fotografie Grundlagen'],
            'audiences'   => ['Einsteiger', 'Fortgeschrittene', 'Unternehmer', 'Studenten'],
            default       => [],
        };
    }

    private function applyOutlineEdit(string $msg, array $s, int $wid): array
    {
        try {
            $json = json_encode($s['outline']);
            $rag = $this->getRagContext($wid, $s, $msg);
            $prompt = "Gliederung: {$json}\nAenderung: \"{$msg}\"\nGib die komplette aktualisierte Gliederung als JSON-Array zurueck.";
            if ($rag) $prompt .= "\n{$rag}";
            $r = $this->ai->chat('Du bist ein Kurs-Editor. Antworte NUR mit JSON-Array.', [
                ['role' => 'user', 'content' => $prompt]
            ], '', $wid);
            $new = $this->parseJson($r['content']);
            if (is_array($new) && count($new) > 0) $s['outline'] = $new;
        } catch (\Throwable $e) {}
        return $s;
    }

    private function fallbackOutline(string $topic, int $count): array
    {
        $o = [];
        for ($i = 1; $i <= $count; $i++) $o[] = ['title' => "Kapitel {$i}: {$topic} — Teil {$i}", 'description' => 'Inhalt folgt'];
        return $o;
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
