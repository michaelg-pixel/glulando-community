<?php
/**
 * glulando.de — Course Wizard Controller v3.2
 * v3.2: Telephony Discovery — zeigt Telefonie-Tipps + injiziert in KI-Prompts
 * v3.1: + Modul-Struktur (Module → Lektionen) fuer grosse Kurse (bis 30 Videos)
 * v3.0: + Sales-Phasen via CourseWizardSalesController
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\TtsService;
use Glulando\Services\TelephonyDiscoveryService;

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
        $phoneBlock = TelephonyDiscoveryService::getWizardPromptBlock($wid, 'course');
        $system = "Du bist ein warmherziger Kurs-Assistent. Deutsch, Du-Form, geduldig und ermutigend.
Regeln:
- Antworte KURZ (2-4 Saetze), natuerlich, empathisch
- Max 1-2 Emojis pro Antwort
- Draenge NIE zum naechsten Schritt
{$instr}{$phoneBlock}";
        $content = "Kontext: {$ctx}\n\nUser sagt: \"{$msg}\"";
        if ($rag) $content .= "\n{$rag}";
        try {
            $r = $this->ai->chat($system, [['role' => 'user', 'content' => $content]], '', $wid, 0.8, 300);
            return trim($r['content'] ?? '');
        } catch (\Throwable $e) { return ''; }
    }

    private function aiAssess(int $wid, string $input, string $field): string
    {
        $prompt = "Ist das ein konkretes Kurs-Thema? \"{$input}\"\nAntworte NUR 'clear' oder 'unclear'.";
        try {
            $r = $this->ai->chat('Antworte NUR: clear oder unclear.', [['role'=>'user','content'=>$prompt]], '', $wid, 0.1, 10);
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
            'price', 'salespage', 'final_confirm' => (new CourseWizardSalesController())->handle($phase, $message, $action, $state, $wid),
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

        $lessonCount = $this->countLessons($state['outline'], $state['structure_type'] ?? 'flat');

        $pipelineInput = [
            'topic' => $state['topic'],
            'chapters' => $lessonCount,
            'level' => $state['level'] ?? 'beginner',
            'niche' => $state['audience'] ?? '',
            'voice_provider' => $state['voice_provider'] ?? 'google',
            'voice_config' => $state['voice_config'] ?? [],
            'outline' => $state['outline'],
            'structure_type' => $state['structure_type'] ?? 'flat',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['_RAW_INPUT'] = json_encode($pipelineInput);
        $GLOBALS['_COURSE_WIZARD_STATE'] = $state;
        (new CourseGeneratorController())->generateComplete($params);
    }

    public function createSalesPages(array $params): void
    {
        $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $state = $input['state'] ?? [];
        $courseId = (int)($input['course_id'] ?? 0);
        if (empty($state['sales_content']) || empty($courseId)) {
            Response::success(['salespage_id' => null, 'thankyou_id' => null, 'skipped' => true]);
            return;
        }
        Response::success((new CourseWizardSalesController())->createLandingPages($state, $wid, $courseId));
    }

    // ═══════════════════════════════════════════════════════════
    // PHASE HANDLERS
    // ═══════════════════════════════════════════════════════════

    private function greet(): array
    {
        return [
            'reply' => "Hey, schoen dass du hier bist! 🎬\n\nIch begleite dich dabei, einen kompletten Videokurs zu erstellen — von der Kurzanleitung bis zur **Masterclass mit Modulen**. Alles in deinem Tempo.\n\nHast du schon eine Idee?",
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
            $reply = $this->aiRespond($wid, 'Kein Thema.', 'Weiss nicht.', 'Frage nach Nische/Expertise. 2-3 Fragen.', $s);
            if (!$reply) $reply = "Kein Problem! In welchem Bereich bist du Experte? Was fragen dich Kunden am meisten?";
            return ['reply' => $reply, 'phase' => 'topic', 'state' => $s,
                'buttons' => [['label' => '💡 Zeig Ideen', 'action' => 'suggest_topics']]];
        }
        if ($action === 'have_topic') return ['reply' => 'Schreib dein Thema — muss nicht perfekt sein.', 'phase' => 'topic', 'state' => $s];
        if ($action === 'suggest_topics') {
            $niche = $s['niche_hint'] ?? '';
            $rag = $this->getRagContext($wid, $s, $niche ?: 'Kurs Themen');
            $hint = $rag ? "\nWissen:{$rag}\n" : '';
            $prompt = $niche ? "Bereich \"{$niche}\".{$hint}4 Kurs-Themen. NUR JSON-Array." : "{$hint}4 profitable Kurs-Themen. NUR JSON-Array.";
            $ideas = $this->aiSuggest($wid, 'topic_ideas', $prompt);
            return ['reply' => 'Hier Ideen — klick oder schreib eigenes:', 'phase' => 'topic', 'state' => $s, 'options' => $ideas];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Was ist dein Kursthema?', 'phase' => 'topic', 'state' => $s, 'buttons' => [['label' => '💡 Hilf mir', 'action' => 'need_help']]];

        if ($this->aiAssess($wid, $msg, 'topic') === 'unclear') {
            $s['niche_hint'] = $msg;
            $reply = $this->aiRespond($wid, "Thema: \"{$msg}\"", $msg, '2 konkretere Varianten vorschlagen.', $s);
            if (!$reply) $reply = "Spannende Richtung! Lass uns das schaerfen.";
            return ['reply' => $reply, 'phase' => 'topic', 'state' => $s, 'buttons' => [['label' => '💡 Ideen', 'action' => 'suggest_topics']]];
        }

        $s['topic'] = $msg;
        $audiences = $this->aiSuggest($wid, 'audiences', "Fuer \"{$msg}\": 4 Zielgruppen. NUR JSON-Array.");
        $reply = $this->aiRespond($wid, "Thema: \"{$msg}\"", $msg, 'Bestatige (1 Satz). Frage nach Zielgruppe.', $s);
        if (!$reply) $reply = "**{$msg}** — starkes Thema! 🎯 Wer soll den Kurs sehen?";
        return ['reply' => $reply, 'phase' => 'audience', 'state' => $s, 'options' => $audiences,
            'buttons' => [['label' => '🤔 Unsicher', 'action' => 'audience_help']]];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'audience_help') {
            $reply = $this->aiRespond($wid, "Kurs: \"{$s['topic']}\".", '', 'Wer fragt dich um Rat? Hilf ermutigend.', $s);
            if (!$reply) $reply = "Wer fragt dich im Alltag am meisten um Rat?";
            return ['reply' => $reply, 'phase' => 'audience', 'state' => $s];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Fuer wen ist der Kurs?', 'phase' => 'audience', 'state' => $s];

        $s['audience'] = $msg;
        $defProv = 'google';
        return [
            'reply' => "**{$msg}** — perfekte Zielgruppe! ✅\n\nWie umfangreich soll der Kurs werden?",
            'phase' => 'length', 'state' => $s,
            'buttons' => [
                ['label' => "⚡ Kompakt (3 Lekt.) · ~{$this->estimateCredits(3, $defProv)} Cr.", 'action' => 'lessons:3'],
                ['label' => "📚 Standard (5 Lekt.) · ~{$this->estimateCredits(5, $defProv)} Cr.", 'action' => 'lessons:5'],
                ['label' => "🎓 Ausfuehrlich (10 Lekt.) · ~{$this->estimateCredits(10, $defProv)} Cr.", 'action' => 'lessons:10'],
                ['label' => "🏆 Masterclass (15-30 Lekt.)", 'action' => 'masterclass'],
            ],
        ];
    }

    private function handleLength(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'masterclass') {
            $s['structure_type'] = 'modular';
            return [
                'reply' => "Masterclass — da kommt was Grosses! 🏆\n\nWie viele **Module** soll dein Kurs haben? Jedes Modul bekommt 3-5 Lektionen.",
                'phase' => 'length', 'state' => $s,
                'buttons' => [
                    ['label' => '3 Module (9-15 Lektionen)', 'action' => 'modules:3'],
                    ['label' => '4 Module (12-20 Lektionen)', 'action' => 'modules:4'],
                    ['label' => '5 Module (15-25 Lektionen)', 'action' => 'modules:5'],
                    ['label' => '6 Module (18-30 Lektionen)', 'action' => 'modules:6'],
                ],
            ];
        }

        if ($action && str_starts_with($action, 'modules:')) {
            $modules = max(2, min(8, (int)substr($action, 8)));
            $s['modules'] = $modules;
            $s['structure_type'] = 'modular';
            $lessonsPerModule = min(5, (int)ceil(30 / $modules));
            $s['lessons_per_module'] = $lessonsPerModule;
            $s['chapters'] = $modules * $lessonsPerModule;
            $reply = "**{$modules} Module** mit je ~{$lessonsPerModule} Lektionen = **{$s['chapters']} Videos** 🎬\n\nGliederung wird erstellt... ⏳";
            return ['reply' => $reply, 'phase' => 'outline', 'state' => $s, 'auto_action' => 'generate_outline'];
        }

        $lessons = 5;
        if ($action && str_starts_with($action, 'lessons:')) $lessons = (int)substr($action, 8);
        elseif ($action && str_starts_with($action, 'chapters:')) $lessons = (int)substr($action, 9);
        elseif (preg_match('/(\d+)/', $msg, $m)) $lessons = (int)$m[1];
        $lessons = max(3, min(30, $lessons));
        $s['chapters'] = $lessons;
        $s['structure_type'] = $lessons >= 10 ? 'modular' : 'flat';

        if ($lessons >= 10 && empty($s['modules'])) {
            $sugModules = (int)ceil($lessons / 4);
            $s['modules'] = $sugModules;
            $s['lessons_per_module'] = (int)ceil($lessons / $sugModules);
            $reply = "**{$lessons} Lektionen** — das wird ein umfangreicher Kurs! 📚\n\nIch teile das in **{$sugModules} Module** auf.\n\nGliederung wird erstellt... ⏳";
            return ['reply' => $reply, 'phase' => 'outline', 'state' => $s, 'auto_action' => 'generate_outline'];
        }

        $reply = "**{$lessons} Lektionen** — gute Wahl! 📚\n\nGliederung wird erstellt... ⏳";
        return ['reply' => $reply, 'phase' => 'outline', 'state' => $s, 'auto_action' => 'generate_outline'];
    }

    private function handleOutline(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'generate_outline' || $action === 'regenerate_outline') return $this->generateOutline($s, $wid);
        if ($action === 'accept_outline') return $this->transitionToVoice($s, $wid);
        if ($action && str_starts_with($action, 'edit_chapter:')) {
            $idx = (int)substr($action, 13);
            if (!empty($msg) && isset($s['outline'][$idx])) $s['outline'][$idx]['title'] = $msg;
            return ['reply' => "Angepasst! ✏️", 'phase' => 'outline', 'state' => $s, 'outline' => $s['outline'],
                'buttons' => [['label' => '✅ Passt!', 'action' => 'accept_outline', 'primary' => true], ['label' => '🔄 Neu', 'action' => 'regenerate_outline']]];
        }
        if (!empty($msg) && !empty($s['outline'])) {
            $s = $this->applyOutlineEdit($msg, $s, $wid);
            return ['reply' => "Angepasst!", 'phase' => 'outline', 'state' => $s, 'outline' => $s['outline'],
                'buttons' => [['label' => '✅ Passt!', 'action' => 'accept_outline', 'primary' => true], ['label' => '🔄 Neu', 'action' => 'regenerate_outline']]];
        }
        return ['reply' => 'Moechtest du etwas aendern?', 'phase' => 'outline', 'state' => $s];
    }

    private function handleVoice(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'voice_help') {
            $n = $this->countLessons($s['outline'] ?? [], $s['structure_type'] ?? 'flat');
            $info = $this->buildVoiceComparisonText($n);
            $reply = $this->aiRespond($wid, "Kurs mit {$n} Lektionen.", '', "Optionen: {$info} Empfiehl beste Qualitaet fuer Verkauf.", $s);
            if (!$reply) $reply = "Vergleich:\n\n{$info}\n\nTipp: Fuer Verkauf lohnt sich die beste Stimme.";
            return ['reply' => $reply, 'phase' => 'voice', 'state' => $s, 'buttons' => $this->voiceButtonsWithCredits($s, $wid)];
        }
        if ($action && str_starts_with($action, 'voice:')) {
            $s['voice_provider'] = substr($action, 6);
            return (new CourseWizardSalesController())->transitionToPrice($s);
        }
        return $this->transitionToVoice($s, $wid);
    }

    private function handleConfirm(?string $action, array $s): array
    {
        if ($action === 'back_to_voice') return ['reply' => 'Welche Stimme?', 'phase' => 'voice', 'state' => $s, 'buttons' => $this->voiceButtons()];
        if ($action === 'confirm_create') {
            $n = $this->countLessons($s['outline'] ?? [], $s['structure_type'] ?? 'flat');
            $cr = $this->estimateCredits($n, $s['voice_provider'] ?? 'google');
            return ['reply' => "Kurs wird erstellt! 🚀\n\n**{$cr} Credits**", 'phase' => 'creating', 'state' => $s, 'trigger_pipeline' => true];
        }
        return ['reply' => 'Bereit?', 'phase' => 'confirm', 'state' => $s, 'buttons' => [['label' => '🚀 Erstellen!', 'action' => 'confirm_create', 'primary' => true]]];
    }

    // ═══════════════════════════════════════════════════════════
    // OUTLINE GENERATORS
    // ═══════════════════════════════════════════════════════════

    private function generateOutline(array $s, int $wid): array
    {
        $topic = $s['topic'] ?? ''; $audience = $s['audience'] ?? '';
        $type = $s['structure_type'] ?? 'flat';
        $rag = $this->getRagContext($wid, $s, "Kurs Gliederung {$topic}");

        if ($type === 'modular') {
            $outline = $this->generateModularOutline($s, $wid, $rag);
        } else {
            $chapters = $s['chapters'] ?? 5;
            $outline = $this->generateFlatOutline($topic, $audience, $chapters, $wid, $rag);
        }

        $s['outline'] = $outline;
        $lessonCount = $this->countLessons($outline, $type);
        $label = $type === 'modular' ? "{$lessonCount} Lektionen in " . count($outline) . " Modulen" : "{$lessonCount} Kapitel";

        return ['reply' => "Hier deine Gliederung ({$label}) — klick zum Bearbeiten:", 'phase' => 'outline', 'state' => $s, 'outline' => $outline,
            'buttons' => [['label' => '✅ Passt!', 'action' => 'accept_outline', 'primary' => true], ['label' => '🔄 Neu', 'action' => 'regenerate_outline']]];
    }

    private function generateFlatOutline(string $topic, string $audience, int $chapters, int $wid, string $rag): array
    {
        $prompt = "Kurs-Gliederung fuer: \"{$topic}\"\nZielgruppe: {$audience}\nKapitel: {$chapters}\nNUR JSON-Array:\n[{\"title\":\"Kapitel 1: ...\",\"description\":\"Was gelernt wird\"}]";
        $system = 'Kurs-Experte. NUR JSON.';
        if ($rag) { $system .= "\nFachwissen:\n{$rag}"; }
        try {
            $r = $this->ai->chat($system, [['role'=>'user','content'=>$prompt]], '', $wid);
            $outline = $this->parseJson($r['content']);
            if (is_array($outline) && count($outline) > 0) return $outline;
        } catch (\Throwable $e) {}
        $o = [];
        for ($i=1; $i<=$chapters; $i++) $o[] = ['title'=>"Kapitel {$i}: {$topic} — Teil {$i}",'description'=>'Inhalt folgt'];
        return $o;
    }

    private function generateModularOutline(array $s, int $wid, string $rag): array
    {
        $topic = $s['topic'] ?? ''; $audience = $s['audience'] ?? '';
        $modules = $s['modules'] ?? 3;
        $lessonsPerMod = $s['lessons_per_module'] ?? 4;

        $prompt = "Erstelle eine modulare Kurs-Gliederung:
Thema: \"{$topic}\"
Zielgruppe: {$audience}
Module: {$modules} (je {$lessonsPerMod} Lektionen)

NUR JSON-Array:
[{\"module\":\"Modul 1: Grundlagen\",\"lessons\":[{\"title\":\"Lektion 1.1: ...\",\"description\":\"...\"}]}]

Jedes Modul hat ein klares Unterthema. Lektionen bauen aufeinander auf.";
        $system = 'Kurs-Experte fuer modulare Online-Kurse. NUR JSON.';
        if ($rag) $system .= "\nFachwissen:\n{$rag}";

        try {
            $r = $this->ai->chat($system, [['role'=>'user','content'=>$prompt]], '', $wid, 0.7, 2048);
            $outline = $this->parseJson($r['content']);
            if (is_array($outline) && count($outline) > 0 && isset($outline[0]['module'])) return $outline;
        } catch (\Throwable $e) {}

        $o = [];
        for ($m=1; $m<=$modules; $m++) {
            $lessons = [];
            for ($l=1; $l<=$lessonsPerMod; $l++) {
                $lessons[] = ['title'=>"Lektion {$m}.{$l}: {$topic} — Teil {$l}", 'description'=>'Inhalt folgt'];
            }
            $o[] = ['module'=>"Modul {$m}: Teil {$m}", 'lessons'=>$lessons];
        }
        return $o;
    }

    // ═══════════════════════════════════════════════════════════
    // VOICE + HELPERS
    // ═══════════════════════════════════════════════════════════

    /**
     * v3.2: Telefonie-Hinweis wenn konfiguriert (nur 1x)
     */
    private function transitionToVoice(array $s, int $wid): array
    {
        $providers = TtsService::availableProviders($wid);
        if (empty($providers)) {
            $s['voice_provider'] = 'google';
            return $this->handleVoice('', 'voice:google', $s, $wid);
        }
        $n = $this->countLessons($s['outline'] ?? [], $s['structure_type'] ?? 'flat');
        $reply = "Gliederung steht ({$n} Lektionen)! 📝\n\nWelche Stimme?";

        // v3.2: Telefonie-Hinweis
        if (empty($s['_phone_hint_shown'])) {
            $phoneHint = TelephonyDiscoveryService::getWizardHint($wid, 'course');
            if ($phoneHint) {
                $reply .= "\n\n" . $phoneHint;
                $s['_phone_hint_shown'] = true;
            }
        }

        return ['reply' => $reply, 'phase' => 'voice', 'state' => $s, 'buttons' => $this->voiceButtonsWithCredits($s, $wid, $providers)];
    }

    private function voiceButtonsWithCredits(array $s, int $wid, array $providers = []): array
    {
        if (empty($providers)) $providers = TtsService::availableProviders($wid);
        $n = $this->countLessons($s['outline'] ?? [], $s['structure_type'] ?? 'flat');
        $meta = [
            'cartesia'   => ['label' => '⚡ Cartesia Sonic · ' . $this->estimateCredits($n, 'cartesia') . ' Cr.', 'action' => 'voice:cartesia'],
            'openai'     => ['label' => '🔊 OpenAI TTS · ' . $this->estimateCredits($n, 'openai') . ' Cr.', 'action' => 'voice:openai'],
            'google'     => ['label' => '🌐 Google TTS · ' . $this->estimateCredits($n, 'google') . ' Cr.', 'action' => 'voice:google'],
            'elevenlabs' => ['label' => '🎤 ElevenLabs · ' . $this->estimateCredits($n, 'elevenlabs') . ' Cr.', 'action' => 'voice:elevenlabs'],
        ];
        $btns = [];
        foreach (['cartesia','openai','google','elevenlabs'] as $p) {
            if (in_array($p, $providers) && isset($meta[$p])) $btns[] = $meta[$p];
        }
        $btns[] = ['label' => '🤔 Hilf mir', 'action' => 'voice_help'];
        return $btns;
    }

    private function voiceButtons(): array
    {
        return [['label'=>'⚡ Cartesia','action'=>'voice:cartesia'],['label'=>'🔊 OpenAI','action'=>'voice:openai'],
            ['label'=>'🌐 Google','action'=>'voice:google'],['label'=>'🎤 ElevenLabs','action'=>'voice:elevenlabs']];
    }

    private function buildVoiceComparisonText(int $n): string
    {
        $provs = ['cartesia'=>'Cartesia Sonic — ultraschnell + Voice Clone','openai'=>'OpenAI TTS — natuerlich','google'=>'Google TTS — guenstig','elevenlabs'=>'ElevenLabs — Premium'];
        $lines = [];
        foreach ($provs as $p => $desc) $lines[] = "• **{$desc}** ({$this->estimateCredits($n, $p)} Cr.)";
        return implode("\n", $lines);
    }

    public function countLessons(array $outline, string $type): int
    {
        if ($type === 'modular' && !empty($outline[0]['module'])) {
            $count = 0;
            foreach ($outline as $mod) $count += count($mod['lessons'] ?? []);
            return $count ?: count($outline);
        }
        return count($outline);
    }

    private function estimateCredits(int $lessons, string $provider): int
    {
        $per = match ($provider) { 'elevenlabs'=>12,'cartesia'=>8,'openai'=>9,default=>7 };
        return 1 + ($lessons * $per);
    }

    private function aiSuggest(int $wid, string $key, string $prompt): array
    {
        try {
            $r = $this->ai->chat('NUR JSON-Array von Strings.', [['role'=>'user','content'=>$prompt]], '', $wid, 0.9, 512);
            $p = $this->parseJson($r['content']);
            if (is_array($p) && count($p) > 0) return array_slice($p, 0, 4);
        } catch (\Throwable $e) {}
        return match ($key) { 'topic_ideas'=>['Social Media Marketing','Persoenlichkeitsentwicklung','Excel fuer Einsteiger','Fotografie Grundlagen'],'audiences'=>['Einsteiger','Fortgeschrittene','Unternehmer','Studenten'],default=>[] };
    }

    private function applyOutlineEdit(string $msg, array $s, int $wid): array
    {
        try {
            $json = json_encode($s['outline']);
            $r = $this->ai->chat('Kurs-Editor. NUR JSON-Array zurueck (gleiche Struktur).', [
                ['role'=>'user','content'=>"Gliederung: {$json}\nAenderung: \"{$msg}\""]
            ], '', $wid);
            $new = $this->parseJson($r['content']);
            if (is_array($new) && count($new) > 0) $s['outline'] = $new;
        } catch (\Throwable $e) {}
        return $s;
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m','',preg_replace('/\s*```$/m','',trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/[\[\{][\s\S]*[\]\}]/m',$c,$m)) $p = json_decode($m[0], true);
        return $p;
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
