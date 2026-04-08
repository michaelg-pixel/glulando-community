<?php
/**
 * glulando.de — VSL Wizard Controller v3.8
 * v3.8: ★ Fix PHP parse error — kein ?? in String-Interpolation
 * v3.7: ★ file_put_contents + pipeline_log DB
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
    private array $_plog = [];

    private const CREDIT_MAP = ['script_gen'=>8,'script_edit'=>3,'headline_optimize'=>3,'cta_optimize'=>3,'video_render'=>8,'subtitles'=>5];
    private const VOICE_RATE = ['google'=>3,'openai'=>6,'elevenlabs'=>28];
    private const LOG_FILE = '/tmp/vsl-pipeline.log';

    public function __construct() { $this->db = Database::getInstance(); $this->ai = new AiService(); $this->rag = new RagService(); }

    private function voiceCredits(string $p, int $m): int { return (self::VOICE_RATE[$p] ?? 0) * max(1, (int)ceil($m / 5)); }

    private function plog(int $id, string $msg): void
    {
        $line = date('H:i:s') . " [VSL #{$id}] {$msg}";
        $this->_plog[] = $line;
        @file_put_contents(self::LOG_FILE, $line . "\n", FILE_APPEND | LOCK_EX);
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

        if ($phase === 'topic' && empty($message) && !$action) { $result = $this->greet($wid); }
        else {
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

    /* ═══ CREATE — Video-Pipeline ═══ */
    public function create(array $params): void
    {
        set_time_limit(300); ignore_user_abort(true); @ini_set('memory_limit', '256M');
        $user = $this->getAuthUser(); $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $s = $input['state'] ?? [];
        if (empty($s['topic']) || empty($s['script'])) { Response::error('Daten unvollstaendig.', 422); return; }

        $totalCredits = $this->calcTotalCredits($s);
        $credits = new CreditService(); $balance = $credits->getBalance($user->sub, $wid);
        if ($balance < $totalCredits) { Response::error('Credits: ' . $totalCredits . ' noetig, ' . $balance . ' vorhanden', 402); return; }

        $voiceProvider = isset($s['voice_provider']) ? $s['voice_provider'] : 'none';
        $duration = (int)(isset($s['duration_minutes']) ? $s['duration_minutes'] : 10);
        $ctaTs = (int)(isset($s['cta_timestamp']) ? $s['cta_timestamp'] : ($duration * 0.75 * 60));
        $headline = isset($s['headline']) ? $s['headline'] : $s['topic'];
        $subheadline = isset($s['subheadline']) ? $s['subheadline'] : '';
        $ctaText = isset($s['cta_text']) ? $s['cta_text'] : 'Jetzt sichern!';
        $ctaUrl = isset($s['cta_url']) ? $s['cta_url'] : '';
        $bgColor = isset($s['bg_color']) ? $s['bg_color'] : '#000000';
        $textColor = isset($s['text_color']) ? $s['text_color'] : '#FFFFFF';
        $videoUrl = ''; $steps = []; $errors = [];

        $initStatus = $voiceProvider !== 'none' ? 'rendering' : 'draft';
        $vslId = $this->db->insert(
            "INSERT INTO vsls (webapp_id, user_id, title, headline, subheadline, script, video_url, voice_provider, duration_minutes, cta_enabled, cta_timestamp, cta_text, cta_url, countdown_enabled, countdown_minutes, exit_popup_enabled, exit_popup_text, background_color, text_color, status, pipeline_log) VALUES (?, ?, ?, ?, ?, ?, '', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'starting')",
            [$wid, $user->sub, $s['topic'], $headline, $subheadline, $s['script'], $voiceProvider, $duration, 1, $ctaTs, $ctaText, $ctaUrl, !empty($s['countdown']) ? 1 : 0, (int)(isset($s['countdown_minutes']) ? $s['countdown_minutes'] : 15), !empty($s['exit_popup_text']) ? 1 : 0, isset($s['exit_popup_text']) ? $s['exit_popup_text'] : '', $bgColor, $textColor, $initStatus]
        );
        $steps[] = 'vsl_created';
        $credits->deduct($user->sub, $wid, self::CREDIT_MAP['script_gen'], 'VSL Skript: ' . $s['topic']);
        $this->plog($vslId, 'Created. voice=' . $voiceProvider . ' dur=' . $duration . 'min script=' . mb_strlen($s['script']) . 'chars');

        if ($voiceProvider !== 'none') {
            try {
                $tts = TtsService::create($wid, $voiceProvider);
                if (!$tts) { $tts = TtsService::createBestAvailable($wid); }
                if (!$tts) { $errors[] = 'Kein TTS'; $this->plog($vslId, 'FAIL: Kein TTS-Provider'); }
                else {
                    $this->plog($vslId, 'TTS: ' . $tts->getProviderName());
                    $credits->deduct($user->sub, $wid, $this->voiceCredits($voiceProvider, $duration), 'VSL TTS (' . $tts->getProviderName() . ')');
                    $ttsResult = $tts->synthesize($s['script']);
                    if (!$ttsResult['success']) {
                        $ttsErr = isset($ttsResult['error']) ? $ttsResult['error'] : '?';
                        $errors[] = 'TTS: ' . $ttsErr; $this->plog($vslId, 'TTS FAIL: ' . $ttsErr);
                    } else {
                        $steps[] = 'tts_done'; $audioPath = $ttsResult['file'];
                        $ttsDur = isset($ttsResult['duration_seconds']) ? $ttsResult['duration_seconds'] : 0;
                        $this->plog($vslId, 'TTS OK: ' . filesize($audioPath) . 'B ' . $ttsDur . 's');

                        $renderer = new VideoRenderService();
                        $slideImage = $renderer->generateSlideImage($headline, $subheadline, ['bg_color_1' => $bgColor, 'bg_color_2' => '#1E40AF']);
                        if (!$slideImage || !file_exists($slideImage)) { $errors[] = 'Slide fehlgeschlagen'; $this->plog($vslId, 'Slide FAIL'); }
                        else {
                            $steps[] = 'slide_created'; $this->plog($vslId, 'Slide OK: ' . filesize($slideImage) . 'B');
                            $credits->deduct($user->sub, $wid, self::CREDIT_MAP['video_render'], 'VSL Video Render');
                            $videoResult = $renderer->render($slideImage, $audioPath, ['title' => $headline]);
                            if (!$videoResult['success']) {
                                $renderErr = isset($videoResult['error']) ? $videoResult['error'] : '?';
                                $errors[] = 'Render: ' . $renderErr; $this->plog($vslId, 'Render FAIL: ' . $renderErr);
                            } else {
                                $steps[] = 'video_rendered';
                                $videoDuration = isset($videoResult['duration_seconds']) ? $videoResult['duration_seconds'] : 0;
                                $this->plog($vslId, 'Render OK: ' . filesize($videoResult['file']) . 'B ' . $videoDuration . 's');

                                $bunny = BunnyService::fromWebApp($wid);
                                if (!$bunny) { $errors[] = 'Bunny null'; $this->plog($vslId, 'Bunny FAIL: null'); }
                                else {
                                    $this->plog($vslId, 'Upload start...');
                                    $uploadResult = $bunny->uploadFile($videoResult['file'], 'VSL: ' . $s['topic']);
                                    $uploadOk = isset($uploadResult['success']) ? $uploadResult['success'] : false;
                                    if (!$uploadOk) {
                                        $upErr = isset($uploadResult['error']) ? $uploadResult['error'] : '?';
                                        $errors[] = 'Upload: ' . $upErr; $this->plog($vslId, 'Upload FAIL: ' . $upErr);
                                    } else {
                                        $videoUrl = isset($uploadResult['embed_url']) ? $uploadResult['embed_url'] : '';
                                        $steps[] = 'uploaded_bunny';
                                        $this->plog($vslId, 'Upload OK: ' . $videoUrl);
                                        try {
                                            $vid = isset($uploadResult['video_id']) ? $uploadResult['video_id'] : '';
                                            if ($vid && $videoDuration > 3) {
                                                $srt = SrtGeneratorService::fromScript($s['script'], $videoDuration * 1000);
                                                if ($srt) { sleep(2); $bunny->addCaptions($vid, $srt, 'de', 'Deutsch'); $steps[] = 'captions'; }
                                            }
                                        } catch (\Throwable $e) {}
                                    }
                                }
                            }
                            @unlink($slideImage);
                        }
                        @unlink($audioPath);
                        if (isset($videoResult['file'])) @unlink($videoResult['file']);
                    }
                }
            } catch (\Throwable $e) { $errors[] = 'Exception: ' . $e->getMessage(); $this->plog($vslId, 'EXCEPTION: ' . $e->getMessage()); }
        }

        $finalStatus = $videoUrl ? 'draft' : ($voiceProvider !== 'none' ? 'failed' : 'draft');
        $this->plog($vslId, 'DONE status=' . $finalStatus . ' steps=' . implode(',', $steps));
        $this->db->execute("UPDATE vsls SET video_url = ?, status = ?, pipeline_log = ? WHERE id = ?", [$videoUrl, $finalStatus, implode("\n", $this->_plog), $vslId]);
        Response::success(['vsl_id' => $vslId, 'video_url' => $videoUrl, 'credits_used' => $totalCredits, 'steps' => $steps, 'has_video' => !empty($videoUrl), 'errors' => $errors]);
    }

    /* ═══ WIZARD PHASES ═══ */
    private function greet(int $wid): array
    {
        $providers = TtsService::availableProviders($wid);
        $providers = array_values(array_filter($providers, fn($p) => $p !== 'cartesia'));
        $hasVoice = !empty($providers);
        $reply = "Hey! Lass uns gemeinsam ein **Video Sales Letter** erstellen.\n\n";
        $reply .= $hasVoice ? "Ich kann Skript schreiben, Voice-Over generieren und Video erstellen + hosten.\n\n" : "Ich schreibe dir ein professionelles Skript.\n\n";
        $reply .= "**Was moechtest du mit deinem VSL verkaufen?**";
        return ['reply' => $reply, 'phase' => 'topic', 'state' => ['available_providers' => $providers], 'buttons' => [['label' => 'Ich brauche Inspiration', 'action' => 'need_help'], ['label' => 'Ich weiss was ich will', 'action' => 'have_topic']]];
    }

    private function handleTopic(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'need_help') { $reply = $this->aiRespond($wid, 'User weiss nicht was er verkaufen soll.', '', 'Stelle 3 einfache Fragen.', $s); if (!$reply) $reply = "Kein Stress!\n\nErzaehl mir: Was bietest du an?"; return ['reply' => $reply, 'phase' => 'topic', 'state' => $s, 'buttons' => [['label' => 'Zeig mir Beispiele', 'action' => 'show_examples']]]; }
        if ($action === 'show_examples') { $examples = $this->aiSuggest($wid, "4 konkrete VSL-Themen. NUR JSON-Array."); return ['reply' => 'Hier ein paar Beispiele:', 'phase' => 'topic', 'state' => $s, 'options' => $examples]; }
        if ($action === 'have_topic') return ['reply' => 'Super! Was verkaufst du?', 'phase' => 'topic', 'state' => $s];
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Was moechtest du verkaufen?', 'phase' => 'topic', 'state' => $s, 'buttons' => [['label' => 'Inspiration', 'action' => 'need_help']]];
        $s['topic'] = $msg;
        $reply = $this->aiRespond($wid, 'VSL-Produkt: "' . $msg . '"', $msg, 'Bestatige warmherzig. Frage nach Zielgruppe.', $s);
        if (!$reply) $reply = '**' . $msg . '** — starkes Angebot!\n\nWer soll dieses VSL sehen?';
        $audiences = $this->aiSuggest($wid, 'Fuer "' . $msg . '": 4 Zielgruppen. NUR JSON-Array.');
        return ['reply' => $reply, 'phase' => 'audience', 'state' => $s, 'options' => $audiences, 'buttons' => [['label' => 'Hilf mir', 'action' => 'audience_help']]];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'audience_help') { $reply = $this->aiRespond($wid, 'VSL: "' . ($s['topic'] ?? '') . '".', '', 'Hilf mit konkreten Fragen.', $s); if (!$reply) $reply = 'Wer kauft normalerweise bei dir?'; return ['reply' => $reply, 'phase' => 'audience', 'state' => $s]; }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply' => 'Wer soll dein VSL sehen?', 'phase' => 'audience', 'state' => $s];
        $s['audience'] = $msg;
        return ['reply' => 'Perfekt — **' . $msg . '**\n\nWelcher VSL-Stil passt?', 'phase' => 'style', 'state' => $s, 'style_cards' => $this->getStyleCards(), 'buttons' => [['label' => 'Welcher Stil passt?', 'action' => 'style_help']]];
    }

    private function handleStyle(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'style_help') { $reply = $this->aiRespond($wid, 'VSL: "' . ($s['topic'] ?? '') . '", Zielgruppe: "' . ($s['audience'] ?? '') . '".', '', 'Empfehle einen Stil.', $s); if (!$reply) $reply = 'Empfehle **Problem > Loesung** — funktioniert bei 80% aller Produkte.'; return ['reply' => $reply, 'phase' => 'style', 'state' => $s, 'style_cards' => $this->getStyleCards()]; }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if ($action && str_starts_with($action, 'style:')) $msg = substr($action, 6);
        if (empty($msg)) return ['reply' => 'Waehle einen VSL-Stil:', 'phase' => 'style', 'state' => $s, 'style_cards' => $this->getStyleCards()];
        $s['style'] = $msg;
        return ['reply' => '**' . $msg . '** — starke Wahl!\n\nWie lang soll dein VSL werden?', 'phase' => 'script', 'state' => $s, 'buttons' => [['label' => '5 Min', 'action' => 'duration:5'], ['label' => '10 Min', 'action' => 'duration:10', 'primary' => true], ['label' => '20 Min', 'action' => 'duration:20'], ['label' => '30 Min', 'action' => 'duration:30']]];
    }

    private function handleScript(string $msg, ?string $action, array $s, int $wid, object $user): array
    {
        if ($action && str_starts_with($action, 'duration:')) { $s['duration_minutes'] = (int)substr($action, 9); return ['reply' => '**' . $s['duration_minutes'] . ' Minuten** — Skript wird geschrieben...', 'phase' => 'script', 'state' => $s, 'auto_action' => 'generate_script']; }
        if ($action === 'generate_script' || $action === 'regenerate_script') return $this->generateScript($s, $wid);
        if ($action === 'accept_script') { $providers = isset($s['available_providers']) ? $s['available_providers'] : TtsService::availableProviders($wid); $providers = array_values(array_filter($providers, fn($p) => $p !== 'cartesia')); if (empty($providers)) { $s['voice_provider'] = 'none'; return $this->showCtaPhase($s); } return $this->showVoiceOptions($s, $providers); }
        if ($action === 'optimize_headline') return $this->optimizeHeadline($s, $wid, $user);
        if (!empty($msg) && !empty($s['script'])) { $credits = new CreditService(); $cost = self::CREDIT_MAP['script_edit']; if ($credits->getBalance($user->sub, $wid) < $cost) return ['reply' => 'Nicht genuegend Credits.', 'phase' => 'script', 'state' => $s, 'buttons' => [['label' => 'Perfekt!', 'action' => 'accept_script', 'primary' => true]]]; $credits->deduct($user->sub, $wid, $cost, 'VSL Skript-Edit'); $s = $this->applyScriptEdit($msg, $s, $wid); $wc = str_word_count($s['script']); return ['reply' => 'Angepasst! (' . $wc . ' Woerter)', 'phase' => 'script', 'state' => $s, 'script_preview' => $s['script'], 'buttons' => [['label' => 'Perfekt!', 'action' => 'accept_script', 'primary' => true], ['label' => 'Neu generieren', 'action' => 'regenerate_script']]]; }
        return ['reply' => 'Waehle die Dauer:', 'phase' => 'script', 'state' => $s, 'buttons' => [['label' => '5 Min', 'action' => 'duration:5'], ['label' => '10 Min', 'action' => 'duration:10'], ['label' => '20 Min', 'action' => 'duration:20'], ['label' => '30 Min', 'action' => 'duration:30']]];
    }

    private function handleVoice(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'voice:')) { $s['voice_provider'] = substr($action, 6); return $this->showCtaPhase($s); }
        $providers = isset($s['available_providers']) ? $s['available_providers'] : TtsService::availableProviders($wid);
        return $this->showVoiceOptions($s, array_values(array_filter($providers, fn($p) => $p !== 'cartesia')));
    }

    private function handleCta(string $msg, ?string $action, array $s, int $wid, object $user): array
    {
        if ($action === 'skip_cta') return $this->showPreview($s, $wid);
        if ($action === 'optimize_cta') { $credits = new CreditService(); $cost = self::CREDIT_MAP['cta_optimize']; if ($credits->getBalance($user->sub, $wid) < $cost) return ['reply' => 'Nicht genuegend Credits.', 'phase' => 'cta', 'state' => $s]; $credits->deduct($user->sub, $wid, $cost, 'VSL CTA'); $suggestions = $this->aiSuggest($wid, 'VSL: "' . ($s['topic'] ?? '') . '". 4 CTA-Texte. NUR JSON-Array.'); return ['reply' => 'CTA-Vorschlaege — ' . $cost . ' Credits', 'phase' => 'cta', 'state' => $s, 'options' => $suggestions]; }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (!empty($msg)) { if (str_starts_with($msg, 'http') || str_starts_with($msg, '/')) { $s['cta_url'] = $msg; return $this->showPreview($s, $wid); } $s['cta_text'] = $msg; return ['reply' => 'CTA: **' . $msg . '**\n\nZiel-URL:', 'phase' => 'cta', 'state' => $s, 'buttons' => [['label' => 'Spaeter', 'action' => 'skip_cta']]]; }
        return $this->showCtaPhase($s);
    }

    private function handlePreview(string $msg, ?string $action, array $s, int $wid, object $user): array
    {
        if ($action === 'edit_headline') return ['reply' => 'Neue Headline:', 'phase' => 'preview', 'state' => $s];
        if ($action === 'edit_colors') return ['reply' => 'Welche Farben?', 'phase' => 'preview', 'state' => $s, 'options' => ['Dunkel (Schwarz/Weiss)', 'Blau/Weiss (Vertrauen)', 'Rot/Weiss (Dringlichkeit)', 'Gruen/Weiss (Wachstum)']];
        if ($action === 'go_confirm') return $this->showFinalConfirm($s);
        if ($action && str_starts_with($action, 'select:')) { $colorMap = ['Dunkel (Schwarz/Weiss)'=>['#000000','#FFFFFF'],'Blau/Weiss (Vertrauen)'=>['#0F172A','#FFFFFF'],'Rot/Weiss (Dringlichkeit)'=>['#7F1D1D','#FFFFFF'],'Gruen/Weiss (Wachstum)'=>['#14532D','#FFFFFF']]; $sel = substr($action, 7); $c = isset($colorMap[$sel]) ? $colorMap[$sel] : ['#000000','#FFFFFF']; $s['bg_color'] = $c[0]; $s['text_color'] = $c[1]; return $this->showPreview($s, $wid); }
        if (!empty($msg)) { $s['headline'] = $msg; }
        return $this->showPreview($s, $wid);
    }

    private function handleConfirm(?string $action, array $s, int $wid): array
    {
        if ($action === 'back') return $this->showPreview($s, $wid);
        if ($action === 'confirm_create') return ['reply' => 'VSL wird erstellt...', 'phase' => 'creating', 'state' => $s, 'trigger_create' => true];
        return $this->showFinalConfirm($s);
    }

    /* ═══ GENERATORS ═══ */
    private function generateScript(array $s, int $wid): array
    {
        $topic = $s['topic'] ?? ''; $audience = $s['audience'] ?? ''; $style = $s['style'] ?? '';
        $ragCtx = $this->getRagContext($wid, $s, 'VSL Skript ' . $topic);
        $dur = isset($s['duration_minutes']) ? $s['duration_minutes'] : 10; $wt = $dur * 140;
        $si = match ($style) { 'Emotional & Storytelling'=>'Emotionale Geschichte.', 'Direkt & Faktenbasiert'=>'Zahlen, Fakten.', 'Problem > Loesung (Klassisch)'=>'PAS-Framework.', 'Premium & Exklusiv'=>'Gehobener Ton.', default=>'PAS-Framework.' };
        $skillCtx = SkillPromptHelper::forWizard($wid, 'vsl');
        $prompt = 'Schreibe ein VSL-Skript auf Deutsch. Produkt: "' . $topic . '" Zielgruppe: ' . $audience . ' Stil: ' . $style . ' Dauer: ' . $dur . ' Min (~' . $wt . ' Woerter). Anweisung: ' . $si . ' Struktur: HOOK, PROBLEM, AGITATION, LOESUNG, SOCIAL PROOF, ANGEBOT+CTA, SCARCITY. Nur Sprechtext, Du-Form. Nach --- gib JSON: {"headline":"...","subheadline":"...","cta_text":"...","exit_popup_text":"..."}';
        $system = 'Du bist ein Elite-VSL-Copywriter. Verkaufe emotional.';
        if ($ragCtx) { $prompt .= "\n" . $ragCtx; $system .= ' Nutze Fachwissen.'; }
        if ($skillCtx) { $prompt .= "\n" . $skillCtx; $system .= ' Beachte Coach-Regeln.'; }
        try { $result = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.8, 4000); $content = trim(isset($result['content']) ? $result['content'] : ''); $parts = explode('---', $content, 2); $s['script'] = trim($parts[0]); if (isset($parts[1])) { $meta = $this->parseJson(trim($parts[1])); if ($meta) { $s['headline'] = isset($meta['headline']) ? $meta['headline'] : $topic; $s['subheadline'] = isset($meta['subheadline']) ? $meta['subheadline'] : ''; $s['cta_text'] = isset($meta['cta_text']) ? $meta['cta_text'] : 'Jetzt sichern!'; $s['exit_popup_text'] = isset($meta['exit_popup_text']) ? $meta['exit_popup_text'] : ''; } } }
        catch (\Throwable $e) { $s['script'] = '[Skript fehlgeschlagen.]'; $s['headline'] = $topic; $s['cta_text'] = 'Jetzt sichern!'; }
        if (empty($s['headline'])) $s['headline'] = $topic;
        $wc = str_word_count($s['script']); $est = round($wc / 140, 1);
        $hl = $s['headline']; $ct = isset($s['cta_text']) ? $s['cta_text'] : 'Jetzt sichern!';
        return ['reply' => 'Dein VSL-Skript ist fertig!\n\n' . $wc . ' Woerter (~' . $est . ' Min)\nHeadline: **' . $hl . '**\nCTA: ' . $ct, 'phase' => 'script', 'state' => $s, 'script_preview' => $s['script'], 'buttons' => [['label' => 'Perfekt!', 'action' => 'accept_script', 'primary' => true], ['label' => 'Headlines (' . $this->cm('headline_optimize') . ' Cr.)', 'action' => 'optimize_headline'], ['label' => 'Neu (' . $this->cm('script_gen') . ' Cr.)', 'action' => 'regenerate_script']]];
    }

    private function optimizeHeadline(array $s, int $wid, object $user): array
    {
        $credits = new CreditService(); $cost = self::CREDIT_MAP['headline_optimize'];
        if ($credits->getBalance($user->sub, $wid) < $cost) return ['reply' => 'Nicht genuegend Credits.', 'phase' => 'script', 'state' => $s, 'buttons' => [['label' => 'Uebernehmen', 'action' => 'accept_script', 'primary' => true]]];
        $credits->deduct($user->sub, $wid, $cost, 'VSL Headline');
        $headlines = $this->aiSuggest($wid, 'VSL "' . ($s['topic'] ?? '') . '": 4 Headlines. NUR JSON-Array.');
        return ['reply' => '4 Headlines — ' . $cost . ' Credits', 'phase' => 'script', 'state' => $s, 'options' => $headlines, 'script_preview' => $s['script'], 'buttons' => [['label' => 'Uebernehmen', 'action' => 'accept_script', 'primary' => true]]];
    }

    private function applyScriptEdit(string $msg, array $s, int $wid): array
    {
        try { $ragCtx = $this->getRagContext($wid, $s, $msg); $prompt = 'Skript:\n' . $s['script'] . '\n\nAenderung: "' . $msg . '"\n\nKomplettes Skript zurueck.'; if ($ragCtx) $prompt .= "\n" . $ragCtx; $result = $this->ai->chat('VSL-Copywriter. NUR Skript.', [['role' => 'user', 'content' => $prompt]], '', $wid, 0.7, 4000); $s['script'] = trim(isset($result['content']) ? $result['content'] : $s['script']); } catch (\Throwable $e) {}
        return $s;
    }

    /* ═══ UI HELPERS ═══ */
    private function showVoiceOptions(array $s, array $providers): array
    {
        $dur = (int)(isset($s['duration_minutes']) ? $s['duration_minutes'] : 10); $buttons = []; $costInfo = "Voice-Over (" . $dur . " Min):\n\n";
        $meta = ['openai'=>['emoji'=>'','label'=>'OpenAI TTS','desc'=>'Natuerlich'],'google'=>['emoji'=>'','label'=>'Google TTS','desc'=>'Guenstig'],'elevenlabs'=>['emoji'=>'','label'=>'ElevenLabs','desc'=>'Premium']];
        foreach (['openai','google','elevenlabs'] as $p) { if (!in_array($p, $providers)) continue; $m = $meta[$p]; $vc = $this->voiceCredits($p, $dur); $tc = self::CREDIT_MAP['script_gen'] + $vc + self::CREDIT_MAP['video_render']; $costInfo .= $m['label'] . ' — ' . $tc . " Cr.\n"; $btn = ['label' => $m['label'] . ' (' . $tc . ' Cr.)', 'action' => 'voice:' . $p]; if ($p === 'openai') $btn['primary'] = true; $buttons[] = $btn; }
        foreach (['openai','google','elevenlabs'] as $p) { if (in_array($p, $providers)) $buttons[] = ['label' => $meta[$p]['label'] . ' anhoeren', 'action' => 'preview:' . $p]; }
        $sc = self::CREDIT_MAP['script_gen']; $buttons[] = ['label' => 'Nur Skript (' . $sc . ' Cr.)', 'action' => 'voice:none'];
        return ['reply' => 'Skript steht!\n\n' . $costInfo, 'phase' => 'voice', 'state' => $s, 'buttons' => $buttons];
    }

    private function showCtaPhase(array $s): array
    {
        $ct = isset($s['cta_text']) ? $s['cta_text'] : 'Jetzt sichern!';
        return ['reply' => 'Fast fertig!\n\nCTA: **"' . $ct . '"**\n\nZiel-URL eingeben:', 'phase' => 'cta', 'state' => $s, 'buttons' => [['label' => 'CTA optimieren', 'action' => 'optimize_cta'], ['label' => 'Spaeter', 'action' => 'skip_cta']]];
    }

    private function showPreview(array $s, int $wid): array
    {
        $tc = $this->calcTotalCredits($s); $voice = isset($s['voice_provider']) ? $s['voice_provider'] : 'none';
        $vl = match ($voice) { 'elevenlabs'=>'ElevenLabs', 'openai'=>'OpenAI TTS', 'google'=>'Google TTS', default=>'Kein Audio' };
        return ['reply' => '**VSL-Vorschau**', 'phase' => 'preview', 'state' => $s, 'vsl_preview' => ['headline'=>isset($s['headline'])?$s['headline']:'','subheadline'=>isset($s['subheadline'])?$s['subheadline']:'','cta_text'=>isset($s['cta_text'])?$s['cta_text']:'Jetzt sichern!','bg_color'=>isset($s['bg_color'])?$s['bg_color']:'#000000','text_color'=>isset($s['text_color'])?$s['text_color']:'#FFFFFF','duration'=>isset($s['duration_minutes'])?$s['duration_minutes']:10,'voice'=>$vl,'has_video'=>$voice!=='none','total_credits'=>$tc], 'buttons' => [['label' => 'VSL erstellen (' . $tc . ' Cr.)', 'action' => 'go_confirm', 'primary' => true], ['label' => 'Headline', 'action' => 'edit_headline'], ['label' => 'Farben', 'action' => 'edit_colors']]];
    }

    private function showFinalConfirm(array $s): array
    {
        $wid = $GLOBALS['webapp_id'] ?? 0; $tc = $this->calcTotalCredits($s); $eur = number_format($tc * 0.09, 2, ',', '.');
        $voice = isset($s['voice_provider']) ? $s['voice_provider'] : 'none'; $dur = (int)(isset($s['duration_minutes']) ? $s['duration_minutes'] : 10);
        $bd = 'Skript: ' . self::CREDIT_MAP['script_gen'] . ' Cr.';
        if ($voice !== 'none') { $bd .= "\nVoice (" . $voice . '): ' . $this->voiceCredits($voice, $dur) . " Cr.\nVideo: " . self::CREDIT_MAP['video_render'] . ' Cr.'; }
        $msg = "Letzte Bestaetigung:\n\n" . $bd . "\n\n**Gesamt: " . $tc . ' Credits (~' . $eur . ' EUR)**';
        if (empty($s['_phone_hint_shown'])) { $ph = TelephonyDiscoveryService::getWizardHint($wid, 'vsl'); if ($ph) { $msg .= "\n\n" . $ph; $s['_phone_hint_shown'] = true; } }
        $msg .= "\n\nBereit?";
        return ['reply' => $msg, 'phase' => 'confirm', 'state' => $s, 'buttons' => [['label' => 'Ja, erstellen!', 'action' => 'confirm_create', 'primary' => true], ['label' => 'Zurueck', 'action' => 'back']]];
    }

    private function cm(string $key): int { return self::CREDIT_MAP[$key] ?? 0; }
    private function getStyleCards(): array { return [['id'=>'Emotional & Storytelling','icon'=>'','title'=>'Emotional & Storytelling','desc'=>'Persoenliche Geschichte'],['id'=>'Direkt & Faktenbasiert','icon'=>'','title'=>'Direkt & Faktenbasiert','desc'=>'Zahlen, Autoritaet'],['id'=>'Problem > Loesung (Klassisch)','icon'=>'','title'=>'Problem > Loesung','desc'=>'PAS-Framework'],['id'=>'Premium & Exklusiv','icon'=>'','title'=>'Premium & Exklusiv','desc'=>'Gehobener Ton']]; }
    private function calcTotalCredits(array $s): int { $t = self::CREDIT_MAP['script_gen']; $v = isset($s['voice_provider']) ? $s['voice_provider'] : 'none'; if ($v !== 'none') { $t += $this->voiceCredits($v, (int)(isset($s['duration_minutes']) ? $s['duration_minutes'] : 10)); $t += self::CREDIT_MAP['video_render']; } return $t; }

    private function aiRespond(int $wid, string $ctx, string $msg, string $inst, array $state = []): string
    {
        $ragCtx = $this->getRagContext($wid, $state, $msg); $phoneBlock = TelephonyDiscoveryService::getWizardPromptBlock($wid, 'vsl'); $skillCtx = SkillPromptHelper::forWizard($wid, 'vsl');
        $system = 'VSL-Experte. Deutsch, Du-Form. Kurz.' . "\n" . $inst . $phoneBlock; if ($skillCtx) $system .= "\n" . $skillCtx;
        $content = 'Kontext: ' . $ctx . "\nUser: \"" . $msg . '"'; if ($ragCtx) $content .= "\n" . $ragCtx;
        try { $r = $this->ai->chat($system, [['role' => 'user', 'content' => $content]], '', $wid, 0.8, 300); return trim(isset($r['content']) ? $r['content'] : ''); } catch (\Throwable $e) { return ''; }
    }

    private function aiSuggest(int $wid, string $prompt): array
    {
        try { $r = $this->ai->chat('NUR JSON-Array von Strings.', [['role' => 'user', 'content' => $prompt]], '', $wid, 0.9, 512); $p = $this->parseJson($r['content']); if (is_array($p) && count($p) > 0) return array_slice($p, 0, 4); } catch (\Throwable $e) {}
        return ['Online-Kurs vermarkten', 'Coaching-Paket verkaufen', '1:1 Beratung anbieten', 'Digitales Produkt launchen'];
    }

    private function parseJson(string $c): ?array { $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c))); $p = json_decode($c, true); if (!$p && preg_match('/[\[\{][\s\S]*[\]\}]/m', $c, $m)) $p = json_decode($m[0], true); return $p; }
    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
}
