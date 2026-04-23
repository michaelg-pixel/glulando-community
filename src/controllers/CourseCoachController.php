<?php
/**
 * glulando.de — Course Coach Controller v1.3
 * v1.3: Bugfixes — null-safe greet(), edit_chapter fuer modulare Struktur, max_tokens 4000
 * v1.2: Outline-Prompt komplett ueberarbeitet — didaktisch fundiert, konkrete Titel + Lernziele
 * v1.1: + MemberContextService — kennt Kurs-Fortschritt, Community-Posts, Memories
 * v1.0: Flexibler KI-Coach statt starrer Wizard-Phasen.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\TtsService;
use Glulando\Services\TelephonyDiscoveryService;
use Glulando\Services\MemberContextService;

class CourseCoachController
{
    private Database $db;
    private AiService $ai;
    private RagService $rag;
    private MemberContextService $memberCtx;

    public function __construct()
    {
        $this->db        = Database::getInstance();
        $this->ai        = new AiService();
        $this->rag       = new RagService();
        $this->memberCtx = new MemberContextService();
    }

    public function chat(array $params): void
    {
        $this->requireAuth();
        $uid   = (int) ($GLOBALS['auth_user']->sub ?? 0);
        $wid   = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $message  = trim($input['message'] ?? '');
        $history  = $input['history'] ?? [];
        $state    = $input['state'] ?? [];
        $action   = $input['action'] ?? null;

        if (empty($history) && empty($message) && !$action) {
            Response::success($this->greet($uid, $wid));
            return;
        }

        if ($action) {
            $result = $this->handleAction($action, $message, $state, $history, $uid, $wid);
            if ($result) { Response::success($result); return; }
        }

        $result = $this->coachChat($message, $history, $state, $uid, $wid);
        Response::success($result);
    }

    public function startPipeline(array $params): void
    {
        (new CourseWizardController())->startPipeline($params);
    }

    public function createSalesPages(array $params): void
    {
        (new CourseWizardController())->createSalesPages($params);
    }

    // ═══════════════════════════════════════════════════════
    // CORE COACH LOGIC
    // ═══════════════════════════════════════════════════════

    private function greet(int $uid, int $wid): array
    {
        $phoneHint = TelephonyDiscoveryService::getWizardHint($wid, 'course');
        $extra = $phoneHint ? "\n\n{$phoneHint}" : '';

        // BUGFIX v1.3: null-safe wenn User nicht in DB existiert
        $userName = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$uid]);
        $name = ($userName?->first_name ?: $userName?->name) ?: '';
        $hi = $name ? "Hey {$name}! 🎬" : "Hey! 🎬";

        $ctx = $this->memberCtx->getWizardContext($uid, $wid);
        $hint = '';
        if ($ctx && str_contains($ctx, 'Nische:')) {
            if (preg_match('/Nische:\s*(.+)/m', $ctx, $m)) {
                $niche = trim($m[1]);
                $hint = "\n\nIch sehe, du bist im Bereich **{$niche}** unterwegs — soll ich dir passende Kurs-Ideen vorschlagen?";
            }
        }

        return [
            'reply'   => "{$hi} Ich bin dein Kurs-Coach.\n\nErzaehl mir einfach, was du vorhast — dein Thema, fuer wen der Kurs sein soll, wie umfangreich... alles in deinem Tempo.{$hint}{$extra}",
            'state'   => [],
            'history' => [],
            'buttons' => [
                ['label' => '💡 Ich brauch Inspiration', 'action' => 'inspire'],
                ['label' => '🚀 Ich weiss schon was ich will', 'action' => 'ready'],
            ],
        ];
    }

    private function handleAction(string $action, string $msg, array $s, array $h, int $uid, int $wid): ?array
    {
        if ($action === 'inspire') {
            $rag = $this->getRag($wid, $s, 'Kurs Themen Ideen');
            $memberHint = $this->memberCtx->getWizardContext($uid, $wid);
            $prompt = "4 Kurs-Ideen. NUR JSON-Array.";
            if ($memberHint) $prompt = "Member-Info:\n{$memberHint}\n\nBasierend darauf: 4 passende Kurs-Ideen. NUR JSON-Array.";
            if ($rag) $prompt .= "\n\nWissen:\n{$rag}";
            $ideas = $this->aiSuggest($wid, $prompt);
            return ['reply' => 'Hier ein paar Ideen — klick eine an oder erzaehl mir einfach, was dich begeistert:', 'state' => $s, 'history' => $h, 'options' => $ideas];
        }

        if ($action === 'ready') {
            return ['reply' => 'Super! Erzaehl mir: Was soll dein Kurs-Thema sein und an wen richtet er sich?', 'state' => $s, 'history' => $h];
        }

        if (str_starts_with($action, 'select:')) {
            return $this->coachChat(substr($action, 7), $h, $s, $uid, $wid);
        }

        if ($action === 'generate_outline' || $action === 'regenerate_outline') {
            return $this->generateOutline($s, $wid, $h);
        }
        if ($action === 'accept_outline') {
            return $this->transitionToVoice($s, $wid, $h);
        }

        // BUGFIX v1.3: edit_chapter unterstuetzt jetzt modulare Struktur (idx = mi*100+li)
        if (str_starts_with($action, 'edit_chapter:') && !empty($msg)) {
            $idx = (int) substr($action, 13);
            $type = $s['structure_type'] ?? 'flat';
            $isModular = ($type === 'modular') && !empty($s['outline'][0]['module']);
            if ($isModular) {
                $mi = intdiv($idx, 100);
                $li = $idx % 100;
                if (isset($s['outline'][$mi]['lessons'][$li])) {
                    $s['outline'][$mi]['lessons'][$li]['title'] = $msg;
                }
            } else {
                if (isset($s['outline'][$idx])) {
                    $s['outline'][$idx]['title'] = $msg;
                }
            }
            return ['reply' => "Angepasst! ✏️", 'state' => $s, 'history' => $h, 'outline' => $s['outline'],
                'buttons' => [['label' => '✅ Passt so!', 'action' => 'accept_outline', 'primary' => true], ['label' => '🔄 Komplett neu', 'action' => 'regenerate_outline']]];
        }

        if (str_starts_with($action, 'voice:')) {
            $s['voice_provider'] = substr($action, 6);
            return (new CourseWizardSalesController())->transitionToPrice($s) + ['history' => $h];
        }
        if ($action === 'voice_help') {
            $n = $this->countLessons($s);
            $info = $this->buildVoiceInfo($n);
            return ['reply' => "Vergleich:\n\n{$info}\n\nTipp: Fuer einen Verkaufskurs lohnt sich die beste Stimme.", 'state' => $s, 'history' => $h, 'buttons' => $this->voiceButtons($s, $wid)];
        }

        if (in_array($action, ['price:47','price:97','price:197','price_custom','skip_sales','no_bonus','suggest_bonus','no_digistore','has_digistore','accept_sales','regenerate_sales','confirm_create','back_to_sales']) || str_starts_with($action, 'price:')) {
            $phase = $s['_sales_phase'] ?? 'price';
            $result = (new CourseWizardSalesController())->handle($phase, $msg, $action, $s, $wid);
            $s = $result['state'] ?? $s;
            $s['_sales_phase'] = $result['phase'] ?? $phase;
            $result['state'] = $s;
            $result['history'] = $h;
            return $result;
        }

        return null;
    }

    /**
     * Kern: Freier Chat mit KI-Extraktion + Member-Kontext
     */
    private function coachChat(string $msg, array $h, array $s, int $uid, int $wid): array
    {
        $missing = $this->getMissing($s);
        $rag = $this->getRag($wid, $s, $msg);
        $phoneBlock = TelephonyDiscoveryService::getWizardPromptBlock($wid, 'course');
        $memberContext = $this->memberCtx->getWizardContext($uid, $wid);

        $system = "Du bist ein freundlicher Kurs-Coach auf Glulando (deutsch, Du-Form).
Dein Ziel: Hilf dem User, einen kompletten Videokurs zu planen.

STIL:
- Natuerlich, warm, wie ein erfahrener Coach-Kollege
- Kurze Antworten (2-5 Saetze), max 1-2 Emojis
- Geh auf das ein, was der User sagt — kein starres Skript
- Wenn der User mehrere Infos auf einmal gibt, erkenne ALLE
- Nutze dein Wissen ueber den User fuer bessere Empfehlungen

NOCH FEHLENDE INFOS: {$missing}";

        if ($memberContext) {
            $system .= "\n\n{$memberContext}\n\nNutze dieses Wissen um bessere Vorschlaege zu machen (z.B. Kursthema passend zur Nische, Zielgruppe passend zur Erfahrung). Erwaehne es nur wenn relevant — nicht aufdraengen.";
        }

        $system .= "\n\nWICHTIG: Antworte als JSON mit genau diesen Keys:
{\"reply\":\"Deine natuerliche Antwort\",\"extracted\":{},\"next_step\":null}

extracted = was du aus der Nachricht erkannt hast. Moegliche Keys:
- topic (string) — Kursthema
- audience (string) — Zielgruppe
- chapters (int) — Anzahl Lektionen (3-30)
- structure_type (\"flat\" oder \"modular\")
- modules (int) — bei modular

next_step = null oder einer von: \"outline\" (wenn topic+audience+chapters bekannt), \"voice\" (nach Outline), \"confirm\"

Wenn ALLES klar ist (topic, audience, chapters), setze next_step auf \"outline\" und frage ob du die Gliederung erstellen sollst.
Wenn nur wenig fehlt, frag gezielt aber natuerlich danach.
Wenn der User unsicher ist, hilf kreativ weiter.{$phoneBlock}";

        if ($rag) $system .= "\n\nRAG-Wissen:\n{$rag}";

        $messages = [];
        foreach ($h as $entry) {
            $messages[] = ['role' => $entry['role'], 'content' => $entry['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $msg];

        try {
            $r = $this->ai->chat($system, $messages, '', $wid, 0.8, 500);
            $parsed = $this->parseJson($r['content'] ?? '');
        } catch (\Throwable $e) {
            return ['reply' => 'Da ging was schief — versuch es nochmal! 🙏', 'state' => $s, 'history' => $h];
        }

        if (!$parsed || !isset($parsed['reply'])) {
            $reply = $r['content'] ?? 'Erzaehl mir mehr!';
            return ['reply' => $reply, 'state' => $s, 'history' => $h];
        }

        $extracted = $parsed['extracted'] ?? [];
        foreach (['topic','audience','structure_type'] as $k) {
            if (!empty($extracted[$k])) $s[$k] = $extracted[$k];
        }
        if (!empty($extracted['chapters'])) $s['chapters'] = max(3, min(30, (int)$extracted['chapters']));
        if (!empty($extracted['modules']))  $s['modules'] = max(2, min(8, (int)$extracted['modules']));

        if (($s['chapters'] ?? 0) >= 10 && empty($s['structure_type'])) {
            $s['structure_type'] = 'modular';
            $s['modules'] = $s['modules'] ?? (int)ceil($s['chapters'] / 4);
            $s['lessons_per_module'] = (int)ceil($s['chapters'] / $s['modules']);
        }

        $reply = $parsed['reply'];
        $buttons = [];
        $nextStep = $parsed['next_step'] ?? null;

        if ($nextStep === 'outline' && !empty($s['topic']) && !empty($s['chapters'])) {
            $buttons[] = ['label' => '📝 Gliederung erstellen', 'action' => 'generate_outline', 'primary' => true];
        }

        return ['reply' => $reply, 'state' => $s, 'history' => $h, 'buttons' => $buttons];
    }

    // ═══════════════════════════════════════════════════════
    // OUTLINE + VOICE  (v1.2 — hochwertiger Prompt)
    // ═══════════════════════════════════════════════════════

    private function generateOutline(array $s, int $wid, array $h): array
    {
        $topic    = $s['topic'] ?? '';
        $audience = $s['audience'] ?? 'Einsteiger';
        $type     = $s['structure_type'] ?? 'flat';
        $chapters = max(3, (int)($s['chapters'] ?? 5));
        $rag      = $this->getRag($wid, $s, "Kurs Gliederung {$topic}");

        $sys = <<<SYS
Du bist ein erfahrener Instructional Designer und Didaktik-Experte fuer Online-Videokurse.
Du baust Kurse so auf, dass Teilnehmer am Ende ein KONKRETES Ergebnis in der Hand halten.

REGELN FUER JEDE GLIEDERUNG:
1. Logische Progression: Grundlagen → Anwendung → Vertiefung → Umsetzung → Abschluss
2. Jeder Titel beschreibt ein konkretes Learning-Outcome (kein "Teil 1", "Einfuehrung in X")
3. Titel sind spezifisch, handlungsorientiert und neugierig machend (max 60 Zeichen)
4. Beschreibung (description): 1-2 Saetze, was der Teilnehmer NACH der Lektion kann/weiss
5. Sprache passt zur Zielgruppe (Einsteiger = einfach, Profis = Fachbegriffe ok)
6. Erste Lektion: Orientierung + Motivation, NICHT "Willkommen"
7. Letzte Lektion: Umsetzung/Aktionsplan, NICHT "Zusammenfassung"
8. Keine Fuellwoerter wie "Grundlagen von", "Einfuehrung in", "Teil X"
9. Wenn sinnvoll: praktische Uebungen, Fallbeispiele, Tools erwaehnen

BEISPIEL (Thema "Instagram Reels fuer Coaches", 5 Lektionen):
[
 {"title":"Der Reels-Algorithmus 2026 entschluesselt","description":"Du verstehst, welche 3 Signale Instagram heute priorisiert und wie du sie gezielt triggerst."},
 {"title":"Dein virales Hook-System in 7 Sekunden","description":"Du lernst 5 Hook-Formeln und schreibst deine ersten 10 Hooks zu deinem Thema."},
 {"title":"Storyboard & Shot-Liste: Reel in 20 Minuten","description":"Du strukturierst dein Reel so, dass du es in einem Take aufnehmen kannst — ohne Skript-Chaos."},
 {"title":"Schnitt, Cuts & Captions in CapCut","description":"Du schneidest dein erstes Reel mit den 4 wichtigsten CapCut-Techniken."},
 {"title":"90-Tage-Content-Plan fuer konstante Reichweite","description":"Du verlaesst den Kurs mit einem fertigen Posting-Plan fuer die naechsten 3 Monate."}
]

AUSGABE: Nur valides JSON, keine Kommentare, keine Markdown-Fences.
SYS;

        if ($rag) $sys .= "\n\nFACHWISSEN (nutze es fuer konkrete Beispiele, Tools, Begriffe):\n{$rag}";

        if ($type === 'modular') {
            $modules = max(2, (int)($s['modules'] ?? 3));
            $lpm     = (int)ceil($chapters / $modules);
            $prompt  = <<<P
Erstelle eine MODULARE Kurs-Gliederung.

Thema:      "{$topic}"
Zielgruppe: {$audience}
Module:     {$modules} (je ~{$lpm} Lektionen, gesamt ~{$chapters})

JEDES MODUL hat einen eigenen klaren Lern-Meilenstein. Module bauen aufeinander auf.
Modul-Titel beschreibt das Endergebnis dieses Moduls (z.B. "Modul 2: Dein erstes verkaufsfertiges Angebot").

Ausgabe — NUR dieses JSON-Array:
[
  {
    "module": "Modul 1: <Ergebnis-Titel>",
    "lessons": [
      {"title":"<konkreter handlungsorientierter Titel>","description":"<1-2 Saetze: was der Teilnehmer danach kann>"}
    ]
  }
]
P;
        } else {
            $prompt = <<<P
Erstelle eine FLACHE Kurs-Gliederung mit genau {$chapters} Lektionen.

Thema:      "{$topic}"
Zielgruppe: {$audience}

Ausgabe — NUR dieses JSON-Array:
[
  {"title":"<konkreter Outcome-Titel, max 60 Zeichen>","description":"<1-2 Saetze: was der Teilnehmer danach kann oder weiss>"}
]
P;
        }

        try {
            // BUGFIX v1.3: max_tokens 3000 -> 4000 fuer grosse Kurse (bis 30 Lektionen)
            $r = $this->ai->chat($sys, [['role'=>'user','content'=>$prompt]], '', $wid, 0.75, 4000);
            $outline = $this->parseJson($r['content'] ?? '');

            // Validierung: mind. 1 Titel vorhanden + sinnvoll
            if (is_array($outline) && count($outline) > 0) {
                $valid = true;
                if ($type === 'modular') {
                    foreach ($outline as $mod) {
                        if (empty($mod['module']) || empty($mod['lessons']) || !is_array($mod['lessons'])) { $valid = false; break; }
                    }
                } else {
                    foreach ($outline as $ch) {
                        if (empty($ch['title']) || strlen($ch['title']) < 5) { $valid = false; break; }
                    }
                }
                if ($valid) $s['outline'] = $outline;
            }
        } catch (\Throwable $e) {}

        if (empty($s['outline'])) {
            // Besserer Fallback: themenbezogen
            $s['outline'] = [];
            for ($i = 1; $i <= $chapters; $i++) {
                $s['outline'][] = [
                    'title'       => "Lektion {$i}: {$topic}",
                    'description' => 'Inhalt wird im naechsten Schritt verfeinert.'
                ];
            }
        }

        $n = $this->countLessons($s);
        return [
            'reply' => "Hier deine Gliederung ({$n} Lektionen) — tippe auf eine Lektion, um den Titel anzupassen:",
            'state' => $s, 'history' => $h, 'outline' => $s['outline'],
            'buttons' => [
                ['label' => '✅ Passt so!', 'action' => 'accept_outline', 'primary' => true],
                ['label' => '🔄 Komplett neu', 'action' => 'regenerate_outline'],
            ],
        ];
    }

    private function transitionToVoice(array $s, int $wid, array $h): array
    {
        $providers = TtsService::availableProviders($wid);
        if (empty($providers)) {
            $s['voice_provider'] = 'google';
            return (new CourseWizardSalesController())->transitionToPrice($s) + ['history' => $h];
        }
        $n = $this->countLessons($s);
        return [
            'reply'   => "Gliederung steht ({$n} Lektionen)! 📝\n\nWelche Stimme soll dein Kurs bekommen?",
            'state'   => $s, 'history' => $h,
            'buttons' => $this->voiceButtons($s, $wid, $providers),
        ];
    }

    // ═══════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════

    private function getMissing(array $s): string
    {
        $m = [];
        if (empty($s['topic']))    $m[] = 'Thema';
        if (empty($s['audience'])) $m[] = 'Zielgruppe';
        if (empty($s['chapters'])) $m[] = 'Anzahl Lektionen';
        return empty($m) ? 'ALLES BEKANNT — bereit fuer Gliederung!' : implode(', ', $m);
    }

    private function countLessons(array $s): int
    {
        $outline = $s['outline'] ?? [];
        if (($s['structure_type'] ?? 'flat') === 'modular' && !empty($outline[0]['module'])) {
            $c = 0;
            foreach ($outline as $mod) $c += count($mod['lessons'] ?? []);
            return $c ?: count($outline);
        }
        return count($outline) ?: ($s['chapters'] ?? 5);
    }

    private function voiceButtons(array $s, int $wid, array $providers = []): array
    {
        if (empty($providers)) $providers = TtsService::availableProviders($wid);
        $n = $this->countLessons($s);
        $meta = [
            'cartesia'   => ['label' => '⚡ Cartesia Sonic · ' . $this->estCredits($n, 'cartesia') . ' Cr.', 'action' => 'voice:cartesia'],
            'openai'     => ['label' => '🔊 OpenAI TTS · ' . $this->estCredits($n, 'openai') . ' Cr.', 'action' => 'voice:openai'],
            'google'     => ['label' => '🌐 Google TTS · ' . $this->estCredits($n, 'google') . ' Cr.', 'action' => 'voice:google'],
            'elevenlabs' => ['label' => '🎤 ElevenLabs · ' . $this->estCredits($n, 'elevenlabs') . ' Cr.', 'action' => 'voice:elevenlabs'],
        ];
        $btns = [];
        foreach (['cartesia','openai','google','elevenlabs'] as $p) {
            if (in_array($p, $providers) && isset($meta[$p])) $btns[] = $meta[$p];
        }
        $btns[] = ['label' => '🤔 Hilf mir waehlen', 'action' => 'voice_help'];
        return $btns;
    }

    private function buildVoiceInfo(int $n): string
    {
        $ps = ['cartesia'=>'Cartesia Sonic — ultraschnell','openai'=>'OpenAI TTS — natuerlich','google'=>'Google TTS — guenstig','elevenlabs'=>'ElevenLabs — Premium'];
        $l = [];
        foreach ($ps as $p => $d) $l[] = "• **{$d}** ({$this->estCredits($n, $p)} Cr.)";
        return implode("\n", $l);
    }

    private function estCredits(int $n, string $p): int
    {
        return 1 + $n * match($p) { 'elevenlabs'=>12,'cartesia'=>8,'openai'=>9,default=>7 };
    }

    private function getRag(int $wid, array $s, string $extra): string
    {
        $parts = array_filter([$s['topic'] ?? '', $s['audience'] ?? '', $extra]);
        if (empty($parts)) return '';
        try {
            $chunks = $this->rag->retrieve($wid, implode(' ', $parts));
            return empty($chunks) ? '' : $this->rag->buildContextBlock($chunks);
        } catch (\Throwable $e) { return ''; }
    }

    private function aiSuggest(int $wid, string $prompt): array
    {
        try {
            $r = $this->ai->chat('NUR JSON-Array von Strings.', [['role'=>'user','content'=>$prompt]], '', $wid, 0.9, 300);
            $p = $this->parseJson($r['content']);
            if (is_array($p) && count($p) > 0) return array_slice($p, 0, 4);
        } catch (\Throwable $e) {}
        return ['Social Media Marketing','Persoenlichkeitsentwicklung','Excel fuer Einsteiger','Fotografie Grundlagen'];
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/[\[\{][\s\S]*[\]\}]/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }

    private function requireAuth(): void
    {
        if (empty($GLOBALS['auth_user'])) { Response::error('Nicht autorisiert', 401); exit; }
    }
}
