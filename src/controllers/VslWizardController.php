<?php
/**
 * glulando.de — VSL Wizard Controller v3.6
 * v3.6: ★ Video-Pipeline robust — set_time_limit, ignore_user_abort, error_log, SRT-Captions
 * v3.5: ★ Bugfix — insert() mit korrektem SQL-String
 * v3.4: ★ Skills-Integration via SkillPromptHelper
 * Phasen: topic → audience → style → script → voice → cta → preview → confirm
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
use Glulando\Services\SrtGeneratorService;
use Glulando\Services\TelephonyDiscoveryService;
use Glulando\Services\SkillPromptHelper;

class VslWizardController
{
    private Database $db;
    private AiService $ai;
    private RagService $rag;

    private const CREDIT_MAP = [
        'script_gen' => 8, 'script_edit' => 3, 'headline_optimize' => 3,
        'cta_optimize' => 3, 'video_render' => 8, 'subtitles' => 5,
    ];
    private const VOICE_RATE = ['google' => 3, 'openai' => 6, 'elevenlabs' => 28];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->rag = new RagService();
    }

    private function voiceCredits(string $provider, int $minutes): int
    {
        return (self::VOICE_RATE[$provider] ?? 0) * max(1, (int)ceil($minutes / 5));
    }

    private function getRagContext(int $wid, array $state, string $extra = ''): string
    {
        $parts = array_filter([$state['topic'] ?? '', $state['audience'] ?? '', $extra]);
        if (empty($parts)) return '';
        try { $chunks = $this->rag->retrieve($wid, implode(' ', $parts)); return empty($chunks) ? '' : $this->rag->buildContextBlock($chunks); }
        catch (\Throwable $e) { return ''; }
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
            $result = $this->greet($wid);
        } else {
            $result = match ($phase) {
                'topic'    => $this->handleTopic($message, $action, $state, $wid),
                'audience' => $this->handleAudience($message, $action, $state, $wid),
                'style'    => $this->handleStyle($message, $action, $state, $wid),
                'script'   => $this->handleScript($message, $action, $state, $wid, $user),
                'voice'    => $this->handleVoice($message, $action, $state, $wid),
                'cta'      => $this->handleCta($message, $action, $state, $wid, $user),
                'preview'  => $this->handlePreview($message, $action, $state, $wid, $user),
                'confirm'  => $this->handleConfirm($action, $state, $wid),
                default    => ['reply' => 'Phase nicht erkannt.', 'phase' => 'topic', 'state' => $state],
            };
        }
        try { $credits = new CreditService(); $result['credit_balance'] = $credits->getBalance($user->sub, $wid); } catch (\Throwable $e) {}
        Response::success($result);
    }

    // ═══════════════════════════════════════════════════
    // CREATE — Video-Pipeline (wie CourseGeneratorPipeline)
    // ═══════════════════════════════════════════════════
    public function create(array $params): void
    {
        // ★ Timeout + Abort-Schutz wie CourseGeneratorPipeline
        set_time_limit(300);
        ignore_user_abort(true);
        @ini_set('memory_limit', '256M');

        $user = $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $s = $input['state'] ?? [];

        if (empty($s['topic']) || empty($s['script'])) {
            Response::error('Daten unvollstaendig.', 422); return;
        }

        $totalCredits = $this->calcTotalCredits($s);
        $credits = new CreditService();
        $balance = $credits->getBalance($user->sub, $wid);
        if ($balance < $totalCredits) {
            Response::error("Nicht genuegend Credits. Benoetigt: {$totalCredits}, Guthaben: {$balance}", 402); return;
        }

        $voiceProvider = $s['voice_provider'] ?? 'none';
        $duration = (int)($s['duration_minutes'] ?? 10);
        $ctaTs = (int)($s['cta_timestamp'] ?? ($duration * 0.75 * 60));
        $videoUrl = '';
        $steps = [];
        $errors = [];

        // 1) VSL in DB anlegen
        $vslId = $this->db->insert(
            "INSERT INTO vsls (webapp_id, user_id, title, headline, subheadline, script,
             video_url, voice_provider, duration_minutes, cta_enabled, cta_timestamp,
             cta_text, cta_url, countdown_enabled, countdown_minutes,
             exit_popup_enabled, exit_popup_text, background_color, text_color, status)
             VALUES (?, ?, ?, ?, ?, ?, '', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $wid, $user->sub ?? null,
                $s['topic'], $s['headline'] ?? $s['topic'],
                $s['subheadline'] ?? '', $s['script'],
                $voiceProvider, $duration,
                1, $ctaTs,
                $s['cta_text'] ?? 'Jetzt sichern!', $s['cta_url'] ?? '',
                !empty($s['countdown']) ? 1 : 0, (int)($s['countdown_minutes'] ?? 15),
                !empty($s['exit_popup_text']) ? 1 : 0, $s['exit_popup_text'] ?? '',
                $s['bg_color'] ?? '#000000', $s['text_color'] ?? '#FFFFFF',
                $voiceProvider !== 'none' ? 'rendering' : 'draft',
            ]
        );
        $steps[] = 'vsl_created';
        $credits->deduct($user->sub, $wid, self::CREDIT_MAP['script_gen'], "VSL Skript: {$s['topic']}");
        error_log("[VSL #{$vslId}] Created. Voice: {$voiceProvider}, Duration: {$duration}min");

        // 2) Video-Pipeline (nur wenn Voice gewuenscht)
        if ($voiceProvider !== 'none') {
            try {
                // 2a) TTS
                $tts = TtsService::create($wid, $voiceProvider);
                if (!$tts) {
                    $tts = TtsService::createBestAvailable($wid);
                    if ($tts) error_log("[VSL #{$vslId}] Fallback TTS: " . $tts->getProviderName());
                }
                if (!$tts) {
                    $errors[] = "Kein TTS-Provider verfuegbar";
                    error_log("[VSL #{$vslId}] FAIL: Kein TTS-Provider");
                } else {
                    $voiceCost = $this->voiceCredits($voiceProvider, $duration);
                    $credits->deduct($user->sub, $wid, $voiceCost, "VSL TTS {$duration}min ({$tts->getProviderName()})");

                    $cleanScript = TtsService::cleanForSpeech($s['script']);
                    error_log("[VSL #{$vslId}] TTS start: " . mb_strlen($cleanScript) . " chars");
                    $ttsResult = $tts->synthesize($s['script']);

                    if (!$ttsResult['success']) {
                        $errors[] = "TTS fehlgeschlagen: " . ($ttsResult['error'] ?? 'Unbekannt');
                        error_log("[VSL #{$vslId}] TTS FAIL: " . ($ttsResult['error'] ?? '?'));
                    } else {
                        $steps[] = 'tts_done';
                        $audioPath = $ttsResult['file'];
                        $audioDuration = $ttsResult['duration_seconds'] ?? 0;
                        error_log("[VSL #{$vslId}] TTS OK: {$audioPath} ({$audioDuration}s)");

                        // 2b) Slide-Bild generieren
                        $renderer = new VideoRenderService();
                        $slideImage = $renderer->generateSlideImage(
                            $s['headline'] ?? $s['topic'],
                            $s['subheadline'] ?? '',
                            ['bg_color_1' => $s['bg_color'] ?? '#0F172A', 'bg_color_2' => '#1E40AF']
                        );

                        if (!$slideImage || !file_exists($slideImage)) {
                            $errors[] = "Slide-Bild konnte nicht erstellt werden";
                            error_log("[VSL #{$vslId}] Slide FAIL");
                        } else {
                            $steps[] = 'slide_created';
                            error_log("[VSL #{$vslId}] Slide OK: {$slideImage}");

                            // 2c) Video rendern (Bild + Audio = MP4)
                            $credits->deduct($user->sub, $wid, self::CREDIT_MAP['video_render'], "VSL Video Render");
                            $videoResult = $renderer->render($slideImage, $audioPath, [
                                'title' => $s['headline'] ?? $s['topic'],
                            ]);

                            if (!$videoResult['success']) {
                                $errors[] = "Video-Render fehlgeschlagen: " . ($videoResult['error'] ?? 'Unbekannt');
                                error_log("[VSL #{$vslId}] Render FAIL: " . ($videoResult['error'] ?? '?'));
                            } else {
                                $steps[] = 'video_rendered';
                                $videoDuration = $videoResult['duration_seconds'] ?? 0;
                                error_log("[VSL #{$vslId}] Render OK: {$videoResult['file']} ({$videoDuration}s)");

                                // 2d) Bunny Upload
                                $bunny = BunnyService::fromWebApp($wid);
                                if (!$bunny) {
                                    $errors[] = "Bunny.net nicht konfiguriert";
                                    error_log("[VSL #{$vslId}] Bunny FAIL: nicht konfiguriert");
                                } else {
                                    $uploadResult = $bunny->uploadFile($videoResult['file'], "VSL: {$s['topic']}");
                                    if (!($uploadResult['success'] ?? false)) {
                                        $errors[] = "Bunny-Upload fehlgeschlagen";
                                        error_log("[VSL #{$vslId}] Upload FAIL: " . json_encode($uploadResult));
                                    } else {
                                        $videoUrl = $uploadResult['embed_url'] ?? '';
                                        $steps[] = 'uploaded_bunny';
                                        error_log("[VSL #{$vslId}] Upload OK: {$videoUrl}");

                                        // 2e) SRT-Untertitel (optional, non-blocking)
                                        try {
                                            $videoId = $uploadResult['video_id'] ?? '';
                                            if ($videoId && $videoDuration > 3) {
                                                $srt = SrtGeneratorService::fromScript($s['script'], $videoDuration * 1000);
                                                if ($srt) {
                                                    sleep(2);
                                                    $bunny->addCaptions($videoId, $srt, 'de', 'Deutsch');
                                                    $steps[] = 'captions_added';
                                                }
                                            }
                                        } catch (\Throwable $e) {
                                            error_log("[VSL #{$vslId}] Captions skip: " . $e->getMessage());
                                        }
                                    }
                                }
                            }
                            // Cleanup temp files
                            @unlink($slideImage);
                        }
                        @unlink($audioPath);
                        if (!empty($videoResult['file'])) @unlink($videoResult['file']);
                    }
                }
            } catch (\Throwable $e) {
                $errors[] = "Pipeline-Fehler: " . $e->getMessage();
                error_log("[VSL #{$vslId}] Pipeline EXCEPTION: " . $e->getMessage());
            }
        }

        // 3) VSL-Record updaten
        $finalStatus = $videoUrl ? 'draft' : ($voiceProvider !== 'none' ? 'failed' : 'draft');
        $this->db->execute(
            "UPDATE vsls SET video_url = ?, status = ? WHERE id = ?",
            [$videoUrl, $finalStatus, $vslId]
        );

        error_log("[VSL #{$vslId}] DONE. Steps: " . implode(',', $steps) . " Errors: " . implode('; ', $errors));

        Response::success([
            'vsl_id' => $vslId, 'video_url' => $videoUrl,
            'credits_used' => $totalCredits, 'steps' => $steps,
            'has_video' => !empty($videoUrl),
            'errors' => $errors,
        ]);
    }

    // ═══════════════════════════════════════════════════
    // WIZARD PHASES
    // ═══════════════════════════════════════════════════

    private function greet(int $wid): array
    {
        $providers = TtsService::availableProviders($wid);
        $providers = array_values(array_filter($providers, fn($p) => $p !== 'cartesia'));
        $hasVoice = !empty($providers);
        $reply = "Hey! Lass uns gemeinsam ein **Video Sales Letter** erstellen 🎬\n\n";
        $reply .= "Ein VSL ist ein kurzes Verkaufsvideo, das dein Angebot so praesentiert, dass Zuschauer kaufen wollen.\n\n";
        $reply .= $hasVoice
            ? "Ich kann fuer dich:\n• Conversion-Skript schreiben\n• Voice-Over generieren\n• Fertiges Video erstellen + hosten\n\n"
            : "Ich schreibe dir ein professionelles Skript — du kannst es selbst einsprechen oder spaeter Voice-Over hinzufuegen.\n\n";
        $reply .= "**Was moechtest du mit deinem VSL verkaufen?**";
        return ['reply' => $reply, 'phase' => 'topic', 'state' => ['available_providers' => $providers],
            'buttons' => [['label' => '💡 Ich brauche Inspiration', 'action' => 'need_help'], ['label' => '✅ Ich weiss was ich will', 'action' => 'have_topic']]];
    }

    private function handleTopic(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'need_help') {
            $reply = $this->aiRespond($wid, 'User weiss nicht was er verkaufen soll.', '', 'Stelle 3 einfache Fragen. Warmherzig, ermutigend.', $s);
            if (!$reply) $reply = "Kein Stress! 😊\n\nErzaehl mir: Was bietest du an? Was ist das Ergebnis fuer deine Kunden?";
            return ['reply' => $reply, 'phase' => 'topic', 'state' => $s, 'buttons' => [['label' => '💡 Zeig mir Beispiele', 'action' => 'show_examples']]];
        }
        if ($action === 'show_examples') {
            $examples = $this->aiSuggest($wid, "4 konkrete VSL-Themen. NUR JSON-Array mit Strings.");
            return ['reply' => "Hier ein paar Beispiele — klick eines an oder beschreib dein eigenes:", 'phase' => 'topic', 'state' => $s, 'options' => $examples];
        }
        if ($action === 'have_topic') return ['reply' => 'Super! Beschreib mir dein Angebot — was verkaufst du?', 'phase' => 'topic', 'state' => $s];
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Was moechtest du verkaufen?', 'phase' => 'topic', 'state' => $s, 'buttons' => [['label' => '💡 Inspiration', 'action' => 'need_help']]];
        $s['topic'] = $msg;
        $reply = $this->aiRespond($wid, "VSL-Produkt: \"{$msg}\"", $msg, "Bestatige warmherzig (1-2 Saetze). Frage nach Zielgruppe.", $s);
        if (!$reply) $reply = "**{$msg}** — starkes Angebot! 🎯\n\nWer soll dieses VSL sehen?";
        $audiences = $this->aiSuggest($wid, "Fuer \"{$msg}\": 4 Zielgruppen. NUR JSON-Array.");
        return ['reply' => $reply, 'phase' => 'audience', 'state' => $s, 'options' => $audiences, 'buttons' => [['label' => '🤔 Hilf mir', 'action' => 'audience_help']]];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'audience_help') {
            $reply = $this->aiRespond($wid, "VSL: \"{$s['topic']}\". User unsicher bei Zielgruppe.", '', 'Hilf mit konkreten Fragen.', $s);
            if (!$reply) $reply = "Kein Problem! Wer kauft normalerweise bei dir?";
            return ['reply' => $reply, 'phase' => 'audience', 'state' => $s];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Wer soll dein VSL sehen?', 'phase' => 'audience', 'state' => $s];
        $s['audience'] = $msg;
        return ['reply' => "Perfekt — **{$msg}** ✅\n\nWelcher VSL-Stil passt zu deinem Angebot?",
            'phase' => 'style', 'state' => $s, 'style_cards' => $this->getStyleCards(), 'buttons' => [['label' => '🤔 Welcher Stil passt?', 'action' => 'style_help']]];
    }

    private function handleStyle(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'style_help') {
            $reply = $this->aiRespond($wid, "VSL: \"{$s['topic']}\", Zielgruppe: \"{$s['audience']}\".", '', "Empfehle einen Stil (2 Saetze).", $s);
            if (!$reply) $reply = "Fuer dein Produkt empfehle ich **Problem → Loesung** — funktioniert bei 80% aller Produkte.";
            return ['reply' => $reply, 'phase' => 'style', 'state' => $s, 'style_cards' => $this->getStyleCards()];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if ($action && str_starts_with($action, 'style:')) $msg = substr($action, 6);
        if (empty($msg)) return ['reply' => 'Waehle einen VSL-Stil:', 'phase' => 'style', 'state' => $s, 'style_cards' => $this->getStyleCards()];
        $s['style'] = $msg;
        return ['reply' => "**{$msg}** — starke Wahl! ✨\n\nWie lang soll dein VSL werden?", 'phase' => 'script', 'state' => $s,
            'buttons' => [['label' => '⚡ 5 Min', 'action' => 'duration:5'], ['label' => '📺 10 Min', 'action' => 'duration:10', 'primary' => true], ['label' => '🎬 20 Min', 'action' => 'duration:20'], ['label' => '🎥 30 Min', 'action' => 'duration:30']]];
    }

    private function handleScript(string $msg, ?string $action, array $s, int $wid, object $user): array
    {
        if ($action && str_starts_with($action, 'duration:')) {
            $s['duration_minutes'] = (int)substr($action, 9);
            $cost = self::CREDIT_MAP['script_gen'];
            return ['reply' => "**{$s['duration_minutes']} Minuten** — ich schreibe jetzt dein Skript... ⏳\n\n💎 *{$cost} Credits*", 'phase' => 'script', 'state' => $s, 'auto_action' => 'generate_script'];
        }
        if ($action === 'generate_script' || $action === 'regenerate_script') return $this->generateScript($s, $wid);
        if ($action === 'accept_script') {
            $providers = $s['available_providers'] ?? TtsService::availableProviders($wid);
            $providers = array_values(array_filter($providers, fn($p) => $p !== 'cartesia'));
            if (empty($providers)) { $s['voice_provider'] = 'none'; return $this->showCtaPhase($s); }
            return $this->showVoiceOptions($s, $providers);
        }
        if ($action === 'optimize_headline') return $this->optimizeHeadline($s, $wid, $user);
        if (!empty($msg) && !empty($s['script'])) {
            $credits = new CreditService(); $cost = self::CREDIT_MAP['script_edit'];
            if ($credits->getBalance($user->sub, $wid) < $cost) return ['reply' => "❌ Nicht genuegend Credits ({$cost} Cr.).", 'phase' => 'script', 'state' => $s, 'buttons' => [['label' => '✅ Perfekt!', 'action' => 'accept_script', 'primary' => true]]];
            $credits->deduct($user->sub, $wid, $cost, "VSL Skript-Edit");
            $s = $this->applyScriptEdit($msg, $s, $wid);
            $wc = str_word_count($s['script']);
            return ['reply' => "Angepasst! ✏️ ({$wc} Woerter) — *{$cost} Credits*", 'phase' => 'script', 'state' => $s, 'script_preview' => $s['script'],
                'buttons' => [['label' => '✅ Perfekt!', 'action' => 'accept_script', 'primary' => true], ['label' => "✨ Headlines ({$this->cm('headline_optimize')} Cr.)", 'action' => 'optimize_headline'], ['label' => "🔄 Neu ({$this->cm('script_gen')} Cr.)", 'action' => 'regenerate_script']]];
        }
        return ['reply' => 'Waehle die Dauer:', 'phase' => 'script', 'state' => $s,
            'buttons' => [['label' => '⚡ 5 Min', 'action' => 'duration:5'], ['label' => '📺 10 Min', 'action' => 'duration:10'], ['label' => '🎬 20 Min', 'action' => 'duration:20'], ['label' => '🎥 30 Min', 'action' => 'duration:30']]];
    }

    private function handleVoice(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'voice:')) { $s['voice_provider'] = substr($action, 6); return $this->showCtaPhase($s); }
        $providers = $s['available_providers'] ?? TtsService::availableProviders($wid);
        $providers = array_values(array_filter($providers, fn($p) => $p !== 'cartesia'));
        return $this->showVoiceOptions($s, $providers);
    }

    private function handleCta(string $msg, ?string $action, array $s, int $wid, object $user): array
    {
        if ($action === 'skip_cta') return $this->showPreview($s, $wid);
        if ($action === 'optimize_cta') {
            $credits = new CreditService(); $cost = self::CREDIT_MAP['cta_optimize'];
            if ($credits->getBalance($user->sub, $wid) < $cost) return ['reply' => '❌ Nicht genuegend Credits.', 'phase' => 'cta', 'state' => $s];
            $credits->deduct($user->sub, $wid, $cost, "VSL CTA-Optimierung");
            $suggestions = $this->aiSuggest($wid, "VSL: \"{$s['topic']}\", Zielgruppe: \"{$s['audience']}\". 4 kurze CTA-Button-Texte. NUR JSON-Array.");
            return ['reply' => "CTA-Vorschlaege — *{$cost} Credits*", 'phase' => 'cta', 'state' => $s, 'options' => $suggestions];
        }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (!empty($msg)) {
            if (str_starts_with($msg, 'http') || str_starts_with($msg, '/')) { $s['cta_url'] = $msg; return $this->showPreview($s, $wid); }
            $s['cta_text'] = $msg;
            return ['reply' => "CTA: **{$msg}** ✅\n\nZiel-URL eingeben:", 'phase' => 'cta', 'state' => $s, 'buttons' => [['label' => '⏭ Spaeter', 'action' => 'skip_cta']]];
        }
        return $this->showCtaPhase($s);
    }

    private function handlePreview(string $msg, ?string $action, array $s, int $wid, object $user): array
    {
        if ($action === 'edit_headline') return ['reply' => 'Neue Headline:', 'phase' => 'preview', 'state' => $s];
        if ($action === 'edit_colors') return ['reply' => 'Welche Farbkombination?', 'phase' => 'preview', 'state' => $s,
            'options' => ['Dunkel (Schwarz/Weiss)', 'Blau/Weiss (Vertrauen)', 'Rot/Weiss (Dringlichkeit)', 'Gruen/Weiss (Wachstum)']];
        if ($action === 'go_confirm') return $this->showFinalConfirm($s);
        if ($action && str_starts_with($action, 'select:')) {
            $colorMap = ['Dunkel (Schwarz/Weiss)'=>['#000000','#FFFFFF'],'Blau/Weiss (Vertrauen)'=>['#0F172A','#FFFFFF'],'Rot/Weiss (Dringlichkeit)'=>['#7F1D1D','#FFFFFF'],'Gruen/Weiss (Wachstum)'=>['#14532D','#FFFFFF']];
            $colors = $colorMap[substr($action, 7)] ?? ['#000000','#FFFFFF'];
            $s['bg_color'] = $colors[0]; $s['text_color'] = $colors[1];
            return $this->showPreview($s, $wid);
        }
        if (!empty($msg)) { $s['headline'] = $msg; return $this->showPreview($s, $wid); }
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
        $dur = $s['duration_minutes'] ?? 10; $wt = $dur * 140;
        $si = match ($s['style'] ?? '') {
            'Emotional & Storytelling' => "Beginne mit emotionaler Geschichte. Zeige Transformation.",
            'Direkt & Faktenbasiert' => "Sofort zum Punkt. Zahlen, Fakten, Autoritaet.",
            'Problem → Loesung (Klassisch)' => "PAS-Framework: Problem, Schmerz verstaerken, Loesung.",
            'Premium & Exklusiv' => "Gehobener Ton, Exklusivitaet. Weniger Druck, mehr Sog.",
            default => "Conversion-optimiertes VSL nach PAS-Framework.",
        };
        $skillCtx = SkillPromptHelper::forWizard($wid, 'vsl');
        $prompt = "Schreibe ein VSL-Skript auf Deutsch.\nProdukt: \"{$s['topic']}\"\nZielgruppe: {$s['audience']}\nStil: {$s['style']}\nDauer: {$dur} Min (~{$wt} Woerter)\nAnweisung: {$si}\nStruktur: HOOK → PROBLEM → AGITATION → LOESUNG → SOCIAL PROOF → ANGEBOT+CTA → SCARCITY\nNur Sprechtext, Du-Form.\nNach --- gib JSON: {\"headline\":\"...\",\"subheadline\":\"...\",\"cta_text\":\"...\",\"exit_popup_text\":\"...\"}";
        $system = "Du bist ein Elite-VSL-Copywriter. Verkaufe emotional und ueberzeugend.";
        if ($ragCtx) { $prompt .= "\n{$ragCtx}"; $system .= " Nutze das Fachwissen."; }
        if ($skillCtx) { $prompt .= "\n{$skillCtx}"; $system .= " Beachte die Coach-Regeln."; }

        try {
            $result = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.8, 4000);
            $content = trim($result['content'] ?? ''); $parts = explode('---', $content, 2);
            $s['script'] = trim($parts[0]);
            if (isset($parts[1])) {
                $meta = $this->parseJson(trim($parts[1]));
                if ($meta) { $s['headline'] = $meta['headline'] ?? $s['topic']; $s['subheadline'] = $meta['subheadline'] ?? ''; $s['cta_text'] = $meta['cta_text'] ?? 'Jetzt sichern!'; $s['exit_popup_text'] = $meta['exit_popup_text'] ?? ''; }
            }
        } catch (\Throwable $e) { $s['script'] = "[Skript konnte nicht generiert werden.]"; $s['headline'] = $s['topic']; $s['cta_text'] = 'Jetzt sichern!'; }
        if (empty($s['headline'])) $s['headline'] = $s['topic'];
        $wc = str_word_count($s['script']); $est = round($wc / 140, 1);
        return ['reply' => "Dein VSL-Skript ist fertig! ✍️\n\n📊 **{$wc} Woerter** (~{$est} Min)\n📌 Headline: **{$s['headline']}**\n🎯 CTA: {$s['cta_text']}\n\n💡 Aenderungen beschreiben oder Skript uebernehmen.",
            'phase' => 'script', 'state' => $s, 'script_preview' => $s['script'],
            'buttons' => [['label' => '✅ Perfekt!', 'action' => 'accept_script', 'primary' => true], ['label' => "✨ Headlines ({$this->cm('headline_optimize')} Cr.)", 'action' => 'optimize_headline'], ['label' => "🔄 Neu ({$this->cm('script_gen')} Cr.)", 'action' => 'regenerate_script']]];
    }

    private function optimizeHeadline(array $s, int $wid, object $user): array
    {
        $credits = new CreditService(); $cost = self::CREDIT_MAP['headline_optimize'];
        if ($credits->getBalance($user->sub, $wid) < $cost) return ['reply' => '❌ Nicht genuegend Credits.', 'phase' => 'script', 'state' => $s, 'buttons' => [['label' => '✅ Uebernehmen', 'action' => 'accept_script', 'primary' => true]]];
        $credits->deduct($user->sub, $wid, $cost, "VSL Headline-Optimierung");
        $headlines = $this->aiSuggest($wid, "VSL: \"{$s['topic']}\", Zielgruppe: \"{$s['audience']}\". 4 starke Headlines. NUR JSON-Array.");
        return ['reply' => "4 Headline-Vorschlaege — *{$cost} Credits* ✨", 'phase' => 'script', 'state' => $s, 'options' => $headlines, 'script_preview' => $s['script'], 'buttons' => [['label' => '✅ Uebernehmen', 'action' => 'accept_script', 'primary' => true]]];
    }

    private function applyScriptEdit(string $msg, array $s, int $wid): array
    {
        try {
            $ragCtx = $this->getRagContext($wid, $s, $msg);
            $prompt = "Aktuelles Skript:\n{$s['script']}\n\nAenderung: \"{$msg}\"\n\nKomplettes ueberarbeitetes Skript zurueckgeben.";
            if ($ragCtx) $prompt .= "\n{$ragCtx}";
            $result = $this->ai->chat('VSL-Copywriter. NUR ueberarbeitetes Skript.', [['role' => 'user', 'content' => $prompt]], '', $wid, 0.7, 4000);
            $s['script'] = trim($result['content'] ?? $s['script']);
        } catch (\Throwable $e) {}
        return $s;
    }

    // ═══════════════════════════════════════════════════
    // UI HELPERS
    // ═══════════════════════════════════════════════════

    private function showVoiceOptions(array $s, array $providers): array
    {
        $dur = (int)($s['duration_minutes'] ?? 10); $buttons = [];
        $costInfo = "🎤 **Voice-Over Optionen** ({$dur} Min):\n\n";
        $meta = ['openai'=>['emoji'=>'🔊','label'=>'OpenAI TTS','desc'=>'Natuerlich, klar'],'google'=>['emoji'=>'💰','label'=>'Google TTS','desc'=>'Guenstig, solide'],'elevenlabs'=>['emoji'=>'🎤','label'=>'ElevenLabs','desc'=>'Premium, Voice Clone']];
        foreach (['openai','google','elevenlabs'] as $p) {
            if (!in_array($p, $providers)) continue;
            $m = $meta[$p]; $vc = $this->voiceCredits($p, $dur); $tc = self::CREDIT_MAP['script_gen'] + $vc + self::CREDIT_MAP['video_render']; $eur = number_format($tc * 0.09, 2, ',', '.');
            $costInfo .= "• **{$m['label']}** ({$m['desc']}) — **{$tc} Cr.** (~€{$eur})\n";
            $btn = ['label' => "{$m['emoji']} {$m['label']} ({$tc} Cr.)", 'action' => "voice:{$p}"];
            if ($p === 'openai') $btn['primary'] = true;
            $buttons[] = $btn;
        }
        foreach (['openai','google','elevenlabs'] as $p) { if (in_array($p, $providers)) $buttons[] = ['label' => "🎧 {$meta[$p]['label']} anhoeren", 'action' => "preview:{$p}"]; }
        $sc = self::CREDIT_MAP['script_gen'];
        $costInfo .= "\n📝 **Nur Skript** — **{$sc} Cr.** (~€" . number_format($sc * 0.09, 2, ',', '.') . ")\n";
        $buttons[] = ['label' => "📝 Nur Skript ({$sc} Cr.)", 'action' => 'voice:none'];
        return ['reply' => "Skript steht! 📝\n\nSoll ich ein fertiges Video erstellen?\n\n{$costInfo}", 'phase' => 'voice', 'state' => $s, 'buttons' => $buttons];
    }

    private function showCtaPhase(array $s): array
    {
        $ct = $s['cta_text'] ?? 'Jetzt sichern!'; $cost = self::CREDIT_MAP['cta_optimize'];
        return ['reply' => "Fast fertig! 🎯\n\nCTA-Button: **\"{$ct}\"**\n\n*Ziel-URL eingeben:*", 'phase' => 'cta', 'state' => $s,
            'buttons' => [['label' => "✨ CTA optimieren ({$cost} Cr.)", 'action' => 'optimize_cta'], ['label' => '⏭ Spaeter', 'action' => 'skip_cta']]];
    }

    private function showPreview(array $s, int $wid): array
    {
        $tc = $this->calcTotalCredits($s); $eur = number_format($tc * 0.09, 2, ',', '.');
        $voice = $s['voice_provider'] ?? 'none';
        $vl = match ($voice) { 'elevenlabs'=>'ElevenLabs', 'openai'=>'OpenAI TTS', 'google'=>'Google TTS', default=>'Kein Audio' };
        return ['reply' => "**VSL-Vorschau** 👇", 'phase' => 'preview', 'state' => $s,
            'vsl_preview' => ['headline'=>$s['headline']??'','subheadline'=>$s['subheadline']??'','cta_text'=>$s['cta_text']??'Jetzt sichern!','bg_color'=>$s['bg_color']??'#000000','text_color'=>$s['text_color']??'#FFFFFF','duration'=>$s['duration_minutes']??10,'voice'=>$vl,'has_video'=>$voice!=='none','total_credits'=>$tc],
            'buttons' => [['label' => "🚀 VSL erstellen ({$tc} Cr. / ~€{$eur})", 'action' => 'go_confirm', 'primary' => true], ['label' => '✏️ Headline', 'action' => 'edit_headline'], ['label' => '🎨 Farben', 'action' => 'edit_colors']]];
    }

    private function showFinalConfirm(array $s): array
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $tc = $this->calcTotalCredits($s); $eur = number_format($tc * 0.09, 2, ',', '.');
        $voice = $s['voice_provider'] ?? 'none'; $dur = (int)($s['duration_minutes'] ?? 10);
        $bd = "📝 Skript: " . self::CREDIT_MAP['script_gen'] . " Cr.";
        if ($voice !== 'none') { $bd .= "\n🎤 Voice {$dur}min ({$voice}): " . $this->voiceCredits($voice, $dur) . " Cr."; $bd .= "\n🎥 Video: " . self::CREDIT_MAP['video_render'] . " Cr."; }
        $msg = "Letzte Bestaetigung:\n\n{$bd}\n\n💎 **Gesamt: {$tc} Credits (~€{$eur})**";
        if (empty($s['_phone_hint_shown'])) { $phoneHint = TelephonyDiscoveryService::getWizardHint($wid, 'vsl'); if ($phoneHint) { $msg .= "\n\n" . $phoneHint; $s['_phone_hint_shown'] = true; } }
        $msg .= "\n\nBereit?";
        return ['reply' => $msg, 'phase' => 'confirm', 'state' => $s, 'buttons' => [['label' => "🚀 Ja, erstellen!", 'action' => 'confirm_create', 'primary' => true], ['label' => '← Zurueck', 'action' => 'back']]];
    }

    private function cm(string $key): int { return self::CREDIT_MAP[$key] ?? 0; }
    private function getStyleCards(): array { return [['id'=>'Emotional & Storytelling','icon'=>'💔','title'=>'Emotional & Storytelling','desc'=>'Persoenliche Geschichte'],['id'=>'Direkt & Faktenbasiert','icon'=>'📊','title'=>'Direkt & Faktenbasiert','desc'=>'Zahlen, Autoritaet'],['id'=>'Problem → Loesung (Klassisch)','icon'=>'🎯','title'=>'Problem → Loesung','desc'=>'PAS-Framework'],['id'=>'Premium & Exklusiv','icon'=>'👑','title'=>'Premium & Exklusiv','desc'=>'Gehobener Ton']]; }

    private function calcTotalCredits(array $s): int
    {
        $total = self::CREDIT_MAP['script_gen']; $voice = $s['voice_provider'] ?? 'none';
        if ($voice !== 'none') { $total += $this->voiceCredits($voice, (int)($s['duration_minutes'] ?? 10)); $total += self::CREDIT_MAP['video_render']; }
        return $total;
    }

    private function aiRespond(int $wid, string $ctx, string $msg, string $inst, array $state = []): string
    {
        $ragCtx = $this->getRagContext($wid, $state, $msg);
        $phoneBlock = TelephonyDiscoveryService::getWizardPromptBlock($wid, 'vsl');
        $skillCtx = SkillPromptHelper::forWizard($wid, 'vsl');
        $system = "Freundlicher VSL-Experte. Deutsch, Du-Form. Kurz (2-4 Saetze), max 1-2 Emojis.\n{$inst}{$phoneBlock}";
        if ($skillCtx) $system .= "\n{$skillCtx}";
        $content = "Kontext: {$ctx}\nUser: \"{$msg}\"";
        if ($ragCtx) $content .= "\n{$ragCtx}";
        try { $r = $this->ai->chat($system, [['role' => 'user', 'content' => $content]], '', $wid, 0.8, 300); return trim($r['content'] ?? ''); }
        catch (\Throwable $e) { return ''; }
    }

    private function aiSuggest(int $wid, string $prompt): array
    {
        try { $result = $this->ai->chat('NUR JSON-Array von Strings.', [['role' => 'user', 'content' => $prompt]], '', $wid, 0.9, 512); $parsed = $this->parseJson($result['content']); if (is_array($parsed) && count($parsed) > 0) return array_slice($parsed, 0, 4); } catch (\Throwable $e) {}
        return ['Online-Kurs vermarkten', 'Coaching-Paket verkaufen', '1:1 Beratung anbieten', 'Digitales Produkt launchen'];
    }

    private function parseJson(string $content): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($content)));
        $parsed = json_decode($clean, true);
        if (!$parsed && preg_match('/[\[\{][\s\S]*[\]\}]/m', $clean, $m)) $parsed = json_decode($m[0], true);
        return $parsed;
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
}
