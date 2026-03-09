<?php
/**
 * glulando.de — VSL Wizard Controller v2.0
 * v2.0: Echte Video-Pipeline (TTS + FFmpeg + Bunny.net)
 *       Stil-Vorschlaege, Credit-Transparenz, Vorschau, empathischer Agent
 * Phasen: topic → audience → style → script → voice → preview → confirm
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\CreditService;
use Glulando\Services\TtsService;
use Glulando\Services\VideoRenderService;
use Glulando\Services\BunnyService;
use Glulando\Services\FalAiService;

class VslWizardController
{
    private Database $db;
    private AiService $ai;
    private RagService $rag;

    private const CREDIT_MAP = [
        'script_only'      => 2,
        'voice_google'     => 1,
        'voice_openai'     => 3,
        'voice_elevenlabs' => 6,
        'image_gen'        => 1,
        'video_render'     => 2,
    ];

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
            Response::success($this->greet($wid));
            return;
        }

        $result = match ($phase) {
            'topic'    => $this->handleTopic($message, $action, $state, $wid),
            'audience' => $this->handleAudience($message, $action, $state, $wid),
            'style'    => $this->handleStyle($message, $action, $state, $wid),
            'script'   => $this->handleScript($message, $action, $state, $wid),
            'voice'    => $this->handleVoice($message, $action, $state, $wid),
            'preview'  => $this->handlePreview($message, $action, $state, $wid),
            'confirm'  => $this->handleConfirm($action, $state, $wid),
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

        $totalCredits = $this->calcTotalCredits($s);
        $credits = new CreditService();
        $balance = $credits->getBalance($user->sub, $wid);
        if ($balance < $totalCredits) {
            Response::error("Nicht genuegend Credits. Benoetigt: {$totalCredits}, Guthaben: {$balance}", 402);
            return;
        }

        $voiceProvider = $s['voice_provider'] ?? 'none';
        $duration = (int)($s['duration_minutes'] ?? 10);
        $ctaTs = (int)($duration * 0.75 * 60);
        $videoUrl = '';
        $steps = [];

        // 1) VSL in DB anlegen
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
        $steps[] = 'vsl_created';

        // 2) Credits fuer Skript
        $credits->deduct($user->sub, $wid, self::CREDIT_MAP['script_only'], "VSL Skript: {$s['topic']}");

        // 3) TTS wenn gewuenscht
        if ($voiceProvider !== 'none') {
            $tts = TtsService::create($wid, $voiceProvider);
            if ($tts) {
                $voiceCreditKey = "voice_{$voiceProvider}";
                $voiceCost = self::CREDIT_MAP[$voiceCreditKey] ?? 3;
                $credits->deduct($user->sub, $wid, $voiceCost, "VSL TTS ({$voiceProvider})");

                $ttsResult = $tts->synthesize($s['script']);
                if ($ttsResult['success']) {
                    $steps[] = 'tts_done';
                    $audioPath = $ttsResult['file'];

                    // 4) Slide-Bild generieren
                    $renderer = new VideoRenderService();
                    $slideImage = $renderer->generateSlideImage(
                        $s['headline'] ?? $s['topic'],
                        $s['subheadline'] ?? '',
                        ['bg_color_1' => $s['bg_color'] ?? '#0F172A', 'bg_color_2' => '#1E40AF']
                    );
                    $steps[] = 'slide_created';

                    // 5) Video rendern
                    if ($slideImage) {
                        $credits->deduct($user->sub, $wid, self::CREDIT_MAP['video_render'], "VSL Video Render");
                        $videoResult = $renderer->render($slideImage, $audioPath, [
                            'title' => $s['headline'] ?? $s['topic'],
                        ]);

                        if ($videoResult['success']) {
                            $steps[] = 'video_rendered';

                            // 6) Upload zu Bunny.net
                            $bunny = BunnyService::fromWebApp($wid);
                            if ($bunny) {
                                $uploadResult = $bunny->uploadFile($videoResult['file'], "VSL: {$s['topic']}");
                                if ($uploadResult['success']) {
                                    $videoUrl = $uploadResult['embed_url'];
                                    $steps[] = 'uploaded_bunny';
                                }
                            }

                            // Aufräumen
                            @unlink($audioPath);
                            @unlink($slideImage);
                            @unlink($videoResult['file']);
                        }
                    }
                }
            }
        }

        // video_url in DB aktualisieren
        if ($videoUrl) {
            $this->db->execute("UPDATE vsls SET video_url = ? WHERE id = ?", [$videoUrl, $vslId]);
        }

        Response::success([
            'vsl_id' => $vslId,
            'video_url' => $videoUrl,
            'credits_used' => $totalCredits,
            'steps' => $steps,
            'has_video' => !empty($videoUrl),
        ]);
    }

    // ═══════════════════════════════════════════════════
    // PHASE HANDLERS
    // ═══════════════════════════════════════════════════

    private function greet(int $wid): array
    {
        $providers = TtsService::availableProviders($wid);
        $hasVoice = !empty($providers);

        $reply = "Hey! Lass uns gemeinsam ein Video Sales Letter erstellen 🎬\n\n";
        $reply .= "Ein VSL ist ein kurzes Verkaufsvideo, das dein Angebot so praesentiert, dass Zuschauer kaufen wollen.\n\n";
        if ($hasVoice) {
            $reply .= "Ich kann fuer dich:\n• Skript schreiben (conversion-optimiert)\n• Voice-Over generieren\n• Fertiges Video erstellen\n\n";
        } else {
            $reply .= "Ich schreibe dir ein professionelles Skript — du kannst es selbst einsprechen oder spaeter Voice-Over hinzufuegen.\n\n";
        }
        $reply .= "Was moechtest du mit deinem VSL verkaufen?";

        return [
            'reply' => $reply,
            'phase' => 'topic', 'state' => ['available_providers' => $providers],
            'buttons' => [
                ['label' => '💡 Ich brauche Inspiration', 'action' => 'need_help'],
                ['label' => '✅ Ich weiss was ich will', 'action' => 'have_topic'],
            ],
        ];
    }

    private function handleTopic(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'need_help') {
            $ragCtx = $this->getRagContext($wid, $s, 'Produkt Angebot Verkauf');
            $reply = $this->aiRespond($wid, 'User braucht Hilfe — weiss nicht was er als VSL verkaufen soll.', '', 'Stelle 3 einfache Fragen: 1) Was bietest du an? 2) Was ist das Ergebnis fuer Kunden? 3) Gibt es schon einen Preis? Sei warmherzig und ermutigend. Sage dass ein VSL fuer praktisch jedes Angebot funktioniert.', $s);
            if (!$reply) $reply = "Kein Stress, wir finden das gemeinsam raus! 😊\n\nErzaehl mir einfach:\n• Was bietest du an? (Kurs, Coaching, Produkt, Service...)\n• Was ist das Ergebnis fuer deine Kunden?\n• Hast du schon einen Preis?\n\nEs muss nicht perfekt sein — schreib einfach drauflos!";
            return ['reply' => $reply, 'phase' => 'topic', 'state' => $s,
                'buttons' => [['label' => '💡 Zeig mir Beispiele', 'action' => 'show_examples']]];
        }

        if ($action === 'show_examples') {
            $examples = $this->aiSuggest($wid, "Gib 4 konkrete Beispiele fuer VSL-Themen aus verschiedenen Nischen (Fitness, Business, Gesundheit, Kreativitaet). Format: Kurzer Produktname. NUR JSON-Array mit Strings.");
            return ['reply' => "Hier ein paar Beispiele — klick einfach drauf oder schreib dein eigenes:", 'phase' => 'topic', 'state' => $s, 'options' => $examples];
        }

        if ($action === 'have_topic') {
            return ['reply' => 'Super! Beschreib mir dein Angebot — was genau verkaufst du?', 'phase' => 'topic', 'state' => $s];
        }

        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Was moechtest du mit deinem VSL verkaufen?', 'phase' => 'topic', 'state' => $s,
            'buttons' => [['label' => '💡 Ich brauche Inspiration', 'action' => 'need_help']]];

        $s['topic'] = $msg;
        $reply = $this->aiRespond($wid, "VSL-Produkt: \"{$msg}\"", $msg, "Bestatige das Thema warmherzig und ermutigend (1-2 Saetze). Frage dann: Wer ist deine Zielgruppe? Gib Beispiele passend zum Produkt.", $s);
        if (!$reply) $reply = "**{$msg}** — das klingt nach einem starken Angebot! 🎯\n\nWer genau soll dieses VSL sehen? Beschreib mir deine ideale Zielgruppe.";

        $audiences = $this->aiSuggest($wid, "Fuer das Produkt \"{$msg}\": Schlage 4 passende Zielgruppen vor. NUR JSON-Array mit Strings.");
        return ['reply' => $reply, 'phase' => 'audience', 'state' => $s, 'options' => $audiences,
            'buttons' => [['label' => '🤔 Hilf mir dabei', 'action' => 'audience_help']]];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'audience_help') {
            $reply = $this->aiRespond($wid, "VSL: \"{$s['topic']}\". User unsicher bei Zielgruppe.", '', 'Hilf mit konkreten Fragen: Wer kauft normalerweise bei dir? Was ist deren groesstes Problem? Welches Alter/Geschlecht? Sei geduldig und ermutigend.', $s);
            if (!$reply) $reply = "Kein Problem! Denk an deinen besten Kunden und beantworte mir einfach:\n\n• Wer kauft normalerweise bei dir?\n• Was ist deren groesster Schmerzpunkt?\n• Sind es eher Anfaenger oder Fortgeschrittene?\n\nAlles hilft — auch ein einzelner Satz!";
            return ['reply' => $reply, 'phase' => 'audience', 'state' => $s];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Wer soll dein VSL sehen?', 'phase' => 'audience', 'state' => $s];

        $s['audience'] = $msg;

        // Credit-Vorschau schon hier zeigen
        $creditInfo = "💎 **Credit-Vorschau:**\n• Skript: 2 Credits\n• + Voice-Over: 1-6 Credits (je nach Anbieter)\n• + Video: 2 Credits\n• **Gesamt: 2-10 Credits**";

        return [
            'reply' => "Perfekt — **{$msg}** ✅\n\n{$creditInfo}\n\nJetzt wird's spannend! Welcher Stil passt zu deinem VSL?",
            'phase' => 'style', 'state' => $s,
            'style_cards' => $this->getStyleCards(),
            'buttons' => [
                ['label' => '🤔 Welcher Stil passt zu mir?', 'action' => 'style_help'],
            ],
        ];
    }

    private function handleStyle(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'style_help') {
            $reply = $this->aiRespond($wid,
                "VSL: \"{$s['topic']}\", Zielgruppe: \"{$s['audience']}\". User weiss nicht welcher VSL-Stil passt.",
                '',
                "Empfehle einen Stil basierend auf Produkt und Zielgruppe. Erklaere KURZ warum (2 Saetze). Nenne auch eine Alternative. Sei konkret, nicht generisch.",
                $s
            );
            if (!$reply) {
                $reply = "Fuer **{$s['topic']}** mit der Zielgruppe **{$s['audience']}** empfehle ich:\n\n";
                $reply .= "**Problem → Loesung** — zeigt den Schmerz, dann dein Angebot als Rettung. Funktioniert bei 80% aller Produkte.\n\n";
                $reply .= "Alternative: **Storytelling** wenn du eine persoenliche Geschichte hast die bewegt.";
            }
            return ['reply' => $reply, 'phase' => 'style', 'state' => $s,
                'style_cards' => $this->getStyleCards()];
        }

        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if ($action && str_starts_with($action, 'style:')) $msg = substr($action, 6);
        if (empty($msg)) return ['reply' => 'Waehle einen VSL-Stil:', 'phase' => 'style', 'state' => $s, 'style_cards' => $this->getStyleCards()];

        $s['style'] = $msg;
        return [
            'reply' => "**{$msg}** — starke Wahl! ✨\n\nWie lang soll dein VSL werden?\n\n💡 **Tipp:** Fuer Angebote unter 200€ reichen 5-7 Minuten. Ab 500€ lohnen sich 10-15 Minuten, weil mehr Ueberzeugungsarbeit noetig ist.",
            'phase' => 'script', 'state' => $s,
            'buttons' => [
                ['label' => '⚡ 5 Min (kurz & knackig)', 'action' => 'duration:5'],
                ['label' => '📺 10 Min (Standard)', 'action' => 'duration:10', 'primary' => true],
                ['label' => '🎬 15 Min (ausfuehrlich)', 'action' => 'duration:15'],
            ],
        ];
    }

    private function handleScript(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'duration:')) {
            $s['duration_minutes'] = (int)substr($action, 9);
            return ['reply' => "**{$s['duration_minutes']} Minuten** — ich schreibe jetzt dein Skript... ⏳\n\nDas dauert ca. 15-30 Sekunden.", 'phase' => 'script', 'state' => $s, 'auto_action' => 'generate_script'];
        }

        if ($action === 'generate_script' || $action === 'regenerate_script') {
            return $this->generateScript($s, $wid);
        }

        if ($action === 'accept_script') {
            $providers = $s['available_providers'] ?? TtsService::availableProviders($wid);
            if (empty($providers)) {
                // Kein TTS verfuegbar — direkt zur Vorschau
                $s['voice_provider'] = 'none';
                return $this->showPreview($s, $wid);
            }
            return $this->showVoiceOptions($s, $providers);
        }

        // User will Skript bearbeiten
        if (!empty($msg) && !empty($s['script'])) {
            $s = $this->applyScriptEdit($msg, $s, $wid);
            $wordCount = str_word_count($s['script']);
            return ['reply' => "Angepasst! ✏️ ({$wordCount} Woerter)\n\nSchau nochmal drueber — oder schreib mir weitere Aenderungen.", 'phase' => 'script', 'state' => $s,
                'script_preview' => $s['script'],
                'buttons' => [['label' => '✅ Skript ist perfekt!', 'action' => 'accept_script', 'primary' => true], ['label' => '🔄 Komplett neu', 'action' => 'regenerate_script']]];
        }

        return ['reply' => 'Waehle die Dauer fuer dein VSL:', 'phase' => 'script', 'state' => $s,
            'buttons' => [['label' => '⚡ 5 Min', 'action' => 'duration:5'], ['label' => '📺 10 Min', 'action' => 'duration:10'], ['label' => '🎬 15 Min', 'action' => 'duration:15']]];
    }

    private function handleVoice(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'voice:')) {
            $s['voice_provider'] = substr($action, 6);
            return $this->showPreview($s, $wid);
        }
        $providers = $s['available_providers'] ?? TtsService::availableProviders($wid);
        return $this->showVoiceOptions($s, $providers);
    }

    private function handlePreview(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'edit_headline') {
            return ['reply' => 'Schreib mir die neue Headline:', 'phase' => 'preview', 'state' => $s];
        }
        if ($action === 'edit_colors') {
            return [
                'reply' => 'Welche Farbkombination?',
                'phase' => 'preview', 'state' => $s,
                'options' => ['Dunkel (Schwarz/Weiss)', 'Blau/Weiss (Vertrauen)', 'Rot/Weiss (Dringlichkeit)', 'Gruen/Weiss (Wachstum)'],
            ];
        }
        if ($action === 'go_confirm') {
            return $this->showFinalConfirm($s);
        }
        if ($action && str_starts_with($action, 'select:')) {
            $colorChoice = substr($action, 7);
            $colorMap = [
                'Dunkel (Schwarz/Weiss)' => ['#000000', '#FFFFFF'],
                'Blau/Weiss (Vertrauen)' => ['#0F172A', '#FFFFFF'],
                'Rot/Weiss (Dringlichkeit)' => ['#7F1D1D', '#FFFFFF'],
                'Gruen/Weiss (Wachstum)' => ['#14532D', '#FFFFFF'],
            ];
            $colors = $colorMap[$colorChoice] ?? ['#000000', '#FFFFFF'];
            $s['bg_color'] = $colors[0];
            $s['text_color'] = $colors[1];
            return $this->showPreview($s, $wid);
        }
        if (!empty($msg)) {
            $s['headline'] = $msg;
            return $this->showPreview($s, $wid);
        }
        return $this->showPreview($s, $wid);
    }

    private function handleConfirm(?string $action, array $s, int $wid): array
    {
        if ($action === 'back') return $this->showPreview($s, $wid);
        if ($action === 'confirm_create') return ['reply' => 'VSL wird erstellt... 🚀', 'phase' => 'creating', 'state' => $s, 'trigger_create' => true];
        return $this->showFinalConfirm($s);
    }

    // ═══════════════════════════════════════════════════
    // GENERATORS
    // ═══════════════════════════════════════════════════

    private function generateScript(array $s, int $wid): array
    {
        $ragCtx = $this->getRagContext($wid, $s, "VSL Skript {$s['topic']}");
        $dur = $s['duration_minutes'] ?? 10;
        $wordsTarget = $dur * 140;

        $styleInstructions = match ($s['style'] ?? '') {
            'Emotional & Storytelling' => "Beginne mit einer emotionalen persoenlichen Geschichte. Zeige Verletzlichkeit und Transformation. Nutze bildhafte Sprache.",
            'Direkt & Faktenbasiert' => "Komm sofort zum Punkt. Nutze Zahlen, Statistiken, Fakten. Keine Umschweife. Autoritaet ausstrahlen.",
            'Problem → Loesung (Klassisch)' => "Klassisches PAS-Framework: Problem aufzeigen, Schmerz verstaerken, Loesung praesentieren. Conversion-optimiert.",
            'Premium & Exklusiv' => "Gehobener Ton, Exklusivitaet betonen. Nicht fuer jeden — nur fuer die, die bereit sind. Weniger Druck, mehr Sog.",
            default => "Conversion-optimiertes VSL nach PAS-Framework.",
        };

        $prompt = "Schreibe ein VSL-Skript (Video Sales Letter) auf Deutsch.\nProdukt: \"{$s['topic']}\"\nZielgruppe: {$s['audience']}\nStil: {$s['style']}\nDauer: {$dur} Min (~{$wordsTarget} Woerter)\n\nStil-Anweisung: {$styleInstructions}\n\nStruktur:\n1. HOOK (erste 10 Sek — absolute Aufmerksamkeit!)\n2. PROBLEM (Schmerz der Zielgruppe)\n3. AGITATION (Was passiert wenn nichts passiert?)\n4. LOESUNG (Dein Produkt als Antwort)\n5. SOCIAL PROOF (Ergebnisse, Testimonials)\n6. ANGEBOT + CTA (Klarer Call-to-Action)\n7. SCARCITY (Verknappung/Dringlichkeit)\n\nSchreib NUR den Sprechtext. Keine Regieanweisungen. Du-Form, Deutsch.\n\nNach --- gib JSON: {\"headline\":\"...\",\"subheadline\":\"...\",\"cta_text\":\"...\",\"exit_popup_text\":\"...\"}";

        $system = "Du bist ein Elite-VSL-Copywriter. Dein Text soll verkaufen. Schreib emotional, ueberzeugend, in natuerlicher Sprechsprache.";
        if ($ragCtx) { $prompt .= "\n{$ragCtx}"; $system .= " Nutze das Fachwissen des Users fuer praezisere Argumente."; }

        try {
            $result = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.8, 4000);
            $content = trim($result['content'] ?? '');
            $parts = explode('---', $content, 2);
            $s['script'] = trim($parts[0]);
            if (isset($parts[1])) {
                $meta = $this->parseJson(trim($parts[1]));
                if ($meta) {
                    $s['headline'] = $meta['headline'] ?? $s['topic'];
                    $s['subheadline'] = $meta['subheadline'] ?? '';
                    $s['cta_text'] = $meta['cta_text'] ?? 'Jetzt sichern!';
                    $s['exit_popup_text'] = $meta['exit_popup_text'] ?? '';
                }
            }
        } catch (\Throwable $e) {
            $s['script'] = "Stell dir vor, du koenntest {$s['topic']} — ohne monatelanges Ausprobieren...\n\n[Skript konnte nicht generiert werden. Bitte erneut versuchen.]";
            $s['headline'] = $s['topic'];
            $s['cta_text'] = 'Jetzt sichern!';
        }

        if (empty($s['headline'])) $s['headline'] = $s['topic'];
        $wordCount = str_word_count($s['script']);
        $estMinutes = round($wordCount / 140, 1);

        return [
            'reply' => "Dein VSL-Skript ist fertig! ✍️\n\n📊 **{$wordCount} Woerter** (~{$estMinutes} Min Sprechzeit)\n📌 Headline: **{$s['headline']}**\n🎯 CTA: {$s['cta_text']}\n\nDu kannst mir Aenderungen schreiben, z.B.:\n• \"Mach den Hook emotionaler\"\n• \"Fuege mehr Social Proof ein\"\n• \"Aendere die Headline zu...\"\n• \"Kuerze den Mittelteil\"",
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
            $prompt = "Aktuelles VSL-Skript:\n{$s['script']}\n\nAenderungswunsch: \"{$msg}\"\n\nGib das komplette ueberarbeitete Skript zurueck. Nur den Sprechtext, keine Erklaerungen.";
            if ($ragCtx) $prompt .= "\n{$ragCtx}";
            $result = $this->ai->chat('Du bist ein VSL-Copywriter. Gib NUR das ueberarbeitete Skript zurueck.', [['role' => 'user', 'content' => $prompt]], '', $wid, 0.7, 4000);
            $s['script'] = trim($result['content'] ?? $s['script']);
        } catch (\Throwable $e) {}
        return $s;
    }

    // ═══════════════════════════════════════════════════
    // VIEW HELPERS
    // ═══════════════════════════════════════════════════

    private function showVoiceOptions(array $s, array $providers): array
    {
        $dur = $s['duration_minutes'] ?? 10;
        $buttons = [];
        $costInfo = "🎤 **Voice-Over Optionen:**\n\n";

        if (in_array('elevenlabs', $providers)) {
            $cost = self::CREDIT_MAP['voice_elevenlabs'] + self::CREDIT_MAP['script_only'] + self::CREDIT_MAP['video_render'];
            $costInfo .= "• **ElevenLabs** (Premium, Voice Clone) — {$cost} Credits total\n";
            $buttons[] = ['label' => "🎤 ElevenLabs ({$cost} Cr.)", 'action' => 'voice:elevenlabs'];
        }
        if (in_array('openai', $providers)) {
            $cost = self::CREDIT_MAP['voice_openai'] + self::CREDIT_MAP['script_only'] + self::CREDIT_MAP['video_render'];
            $costInfo .= "• **OpenAI TTS** (Natuerlich) — {$cost} Credits total\n";
            $buttons[] = ['label' => "🔊 OpenAI TTS ({$cost} Cr.)", 'action' => 'voice:openai', 'primary' => true];
        }
        if (in_array('google', $providers)) {
            $cost = self::CREDIT_MAP['voice_google'] + self::CREDIT_MAP['script_only'] + self::CREDIT_MAP['video_render'];
            $costInfo .= "• **Google TTS** (Guenstig) — {$cost} Credits total\n";
            $buttons[] = ['label' => "💰 Google TTS ({$cost} Cr.)", 'action' => 'voice:google'];
        }

        $scriptOnlyCost = self::CREDIT_MAP['script_only'];
        $costInfo .= "• **Nur Skript** (kein Video) — {$scriptOnlyCost} Credits\n";
        $buttons[] = ['label' => "📝 Nur Skript ({$scriptOnlyCost} Cr.)", 'action' => 'voice:none'];

        return [
            'reply' => "Skript steht! 📝\n\nJetzt entscheidest du: Soll ich ein fertiges Video mit Voice-Over erstellen?\n\n{$costInfo}",
            'phase' => 'voice', 'state' => $s, 'buttons' => $buttons,
        ];
    }

    private function showPreview(array $s, int $wid): array
    {
        $totalCredits = $this->calcTotalCredits($s);
        $voice = $s['voice_provider'] ?? 'none';
        $voiceLabel = match ($voice) {
            'elevenlabs' => 'ElevenLabs (Premium)',
            'openai' => 'OpenAI TTS',
            'google' => 'Google TTS',
            default => 'Kein Audio',
        };
        $hasVideo = $voice !== 'none';
        $bgColor = $s['bg_color'] ?? '#000000';
        $textColor = $s['text_color'] ?? '#FFFFFF';

        return [
            'reply' => "Hier ist deine VSL-Vorschau:\n\n🎬 **{$s['headline']}**\n{$s['subheadline']}\n\n🎨 Farben: {$bgColor} / {$textColor}\n🎤 Voice: {$voiceLabel}\n⏱ Dauer: ~{$s['duration_minutes']} Min\n🎯 CTA: \"{$s['cta_text']}\"\n💎 **Kosten: {$totalCredits} Credits**" . ($hasVideo ? "\n🎥 Video wird automatisch erstellt + gehostet" : "\n📝 Nur Skript (ohne Video)"),
            'phase' => 'preview', 'state' => $s,
            'vsl_preview' => [
                'headline' => $s['headline'] ?? '',
                'subheadline' => $s['subheadline'] ?? '',
                'cta_text' => $s['cta_text'] ?? 'Jetzt sichern!',
                'bg_color' => $bgColor,
                'text_color' => $textColor,
                'duration' => $s['duration_minutes'] ?? 10,
                'voice' => $voiceLabel,
                'has_video' => $hasVideo,
                'total_credits' => $totalCredits,
            ],
            'buttons' => [
                ['label' => "🚀 VSL erstellen ({$totalCredits} Credits)", 'action' => 'go_confirm', 'primary' => true],
                ['label' => '✏️ Headline aendern', 'action' => 'edit_headline'],
                ['label' => '🎨 Farben aendern', 'action' => 'edit_colors'],
                ['label' => '← Zurueck', 'action' => 'back'],
            ],
        ];
    }

    private function showFinalConfirm(array $s): array
    {
        $totalCredits = $this->calcTotalCredits($s);
        return [
            'reply' => "Letzte Bestaetigung:\n\n💎 **{$totalCredits} Credits** werden abgezogen.\n\nBist du bereit?",
            'phase' => 'confirm', 'state' => $s,
            'buttons' => [
                ['label' => "🚀 Ja, VSL erstellen!", 'action' => 'confirm_create', 'primary' => true],
                ['label' => '← Nochmal pruefen', 'action' => 'back'],
            ],
        ];
    }

    private function getStyleCards(): array
    {
        return [
            ['id' => 'Emotional & Storytelling', 'icon' => '💔', 'title' => 'Emotional & Storytelling', 'desc' => 'Persoenliche Geschichte, Transformation zeigen. Ideal fuer Coaching & Gesundheit.', 'example' => '"Vor 2 Jahren stand ich am gleichen Punkt wie du..."'],
            ['id' => 'Direkt & Faktenbasiert', 'icon' => '📊', 'title' => 'Direkt & Faktenbasiert', 'desc' => 'Zahlen, Ergebnisse, Autoritaet. Ideal fuer Business & Tech.', 'example' => '"97% meiner Kunden verdoppeln ihren Umsatz in 90 Tagen."'],
            ['id' => 'Problem → Loesung (Klassisch)', 'icon' => '🎯', 'title' => 'Problem → Loesung', 'desc' => 'Schmerz zeigen, Loesung praesentieren. Funktioniert fuer 80% aller Produkte.', 'example' => '"Du postest taeglich aber niemand kauft? Das Problem ist nicht dein Content..."'],
            ['id' => 'Premium & Exklusiv', 'icon' => '👑', 'title' => 'Premium & Exklusiv', 'desc' => 'Gehobener Ton, Exklusivitaet. Ideal fuer High-Ticket ab 1000€.', 'example' => '"Das hier ist nicht fuer jeden. Nur fuer die, die wirklich bereit sind."'],
        ];
    }

    private function calcTotalCredits(array $s): int
    {
        $total = self::CREDIT_MAP['script_only'];
        $voice = $s['voice_provider'] ?? 'none';
        if ($voice !== 'none') {
            $total += self::CREDIT_MAP["voice_{$voice}"] ?? 3;
            $total += self::CREDIT_MAP['video_render'];
        }
        return $total;
    }

    // ═══════════════════════════════════════════════════
    // AI HELPERS
    // ═══════════════════════════════════════════════════

    private function aiRespond(int $wid, string $ctx, string $msg, string $inst, array $state = []): string
    {
        $ragCtx = $this->getRagContext($wid, $state, $msg);
        $system = "Du bist ein freundlicher VSL-Experte auf einer SaaS-Plattform. Du sprichst Deutsch, duzt den User.\nRegeln: Kurz (2-4 Saetze), natuerlich, empathisch. Max 1-2 Emojis. Wenn der User unsicher ist, hilf ihm mit konkreten Beispielen. Draenge nie.\n{$inst}";
        $content = "Kontext: {$ctx}\nUser: \"{$msg}\"";
        if ($ragCtx) $content .= "\n{$ragCtx}";
        try {
            $r = $this->ai->chat($system, [['role' => 'user', 'content' => $content]], '', $wid, 0.8, 300);
            return trim($r['content'] ?? '');
        } catch (\Throwable $e) { return ''; }
    }

    private function aiSuggest(int $wid, string $prompt): array
    {
        try {
            $result = $this->ai->chat('Antworte NUR mit einem JSON-Array von Strings. Kein Markdown.', [['role' => 'user', 'content' => $prompt]], '', $wid, 0.9, 512);
            $parsed = $this->parseJson($result['content']);
            if (is_array($parsed) && count($parsed) > 0) return array_slice($parsed, 0, 4);
        } catch (\Throwable $e) {}
        return ['Online-Kurs vermarkten', 'Coaching-Paket verkaufen', '1:1 Beratung anbieten', 'Digitales Produkt launchen'];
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
