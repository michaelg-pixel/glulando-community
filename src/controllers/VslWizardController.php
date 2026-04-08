<?php
/**
 * glulando.de — VSL Wizard Controller v4.3
 * v4.3: ★ set_time_limit(300), display_errors=Off, ob_start() Schutz
 * v4.2: set_time_limit(120) reichte nicht
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\CreditService;
use Glulando\Services\TtsService;
use Glulando\Services\VslVideoPipeline;
use Glulando\Services\TelephonyDiscoveryService;
use Glulando\Services\SkillPromptHelper;

class VslWizardController
{
    private Database $db;
    private AiService $ai;
    private RagService $rag;

    private const CREDIT_MAP = ['script_gen'=>8,'script_edit'=>3,'headline_optimize'=>3,'cta_optimize'=>3,'video_render'=>8,'subtitles'=>5];
    private const VOICE_RATE = ['google'=>3,'openai'=>6,'elevenlabs'=>28];

    public function __construct() { $this->db = Database::getInstance(); $this->ai = new AiService(); $this->rag = new RagService(); }
    private function voiceCredits(string $p, int $m): int { return (self::VOICE_RATE[$p] ?? 0) * max(1, (int)ceil($m / 5)); }

    private function getRagContext(int $wid, array $state, string $extra = ''): string
    {
        $parts = array_filter([$state['topic'] ?? '', $state['audience'] ?? '', $extra]);
        if (empty($parts)) return '';
        try { $chunks = $this->rag->retrieve($wid, implode(' ', $parts)); return empty($chunks) ? '' : $this->rag->buildContextBlock($chunks); }
        catch (\Throwable $e) { return ''; }
    }

    public function chat(array $params): void
    {
        // v4.3: Aggressive Timeout + Error-Schutz
        set_time_limit(300);
        @ini_set('display_errors', '0');
        @ini_set('max_execution_time', '300');

        // Output Buffer faengt versehentliche HTML-Ausgaben ab
        ob_start();

        try {
            $user = $this->getAuthUser(); $wid = $GLOBALS['webapp_id'] ?? 0;
            $input = json_decode(file_get_contents('php://input'), true) ?: [];
            $message = trim($input['message'] ?? ''); $phase = $input['phase'] ?? 'topic';
            $state = $input['state'] ?? []; $action = $input['action'] ?? null;

            if ($phase === 'topic' && empty($message) && !$action) { $result = $this->greet($wid); }
            else {
                $result = match ($phase) {
                    'topic'=>$this->handleTopic($message,$action,$state,$wid), 'audience'=>$this->handleAudience($message,$action,$state,$wid),
                    'style'=>$this->handleStyle($message,$action,$state,$wid), 'script'=>$this->handleScript($message,$action,$state,$wid,$user),
                    'voice'=>$this->handleVoice($message,$action,$state,$wid), 'cta'=>$this->handleCta($message,$action,$state,$wid,$user),
                    'preview'=>$this->handlePreview($message,$action,$state,$wid,$user), 'confirm'=>$this->handleConfirm($action,$state,$wid),
                    default=>['reply'=>'Phase nicht erkannt.','phase'=>'topic','state'=>$state],
                };
            }
            try { $credits = new CreditService(); $result['credit_balance'] = $credits->getBalance($user->sub, $wid); } catch (\Throwable $e) {}

            // Buffer leeren (eventuelle Error-Ausgaben verwerfen)
            ob_end_clean();
            Response::success($result);
        } catch (\Throwable $e) {
            ob_end_clean();
            @file_put_contents('/tmp/vsl-pipeline.log', date('H:i:s') . " CHAT ERROR: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n", FILE_APPEND);
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
    }

    public function create(array $params): void
    {
        set_time_limit(600); ignore_user_abort(true); @ini_set('memory_limit', '512M'); @ini_set('display_errors', '0');
        ob_start();
        try {
            $user = $this->getAuthUser(); $wid = $GLOBALS['webapp_id'] ?? 0;
            $input = json_decode(file_get_contents('php://input'), true) ?: [];
            $s = $input['state'] ?? [];
            if (empty($s['topic']) || empty($s['script']) || mb_strlen($s['script']) < 100) { ob_end_clean(); Response::error('Skript fehlt oder zu kurz.', 422); return; }
            $totalCredits = $this->calcTotalCredits($s);
            $credits = new CreditService(); $balance = $credits->getBalance($user->sub, $wid);
            if ($balance < $totalCredits) { ob_end_clean(); Response::error('Credits: ' . $totalCredits . ' noetig, ' . $balance . ' vorhanden', 402); return; }
            $vp = $s['voice_provider'] ?? 'none'; $dur = (int)($s['duration_minutes'] ?? 10);
            $headline = $s['headline'] ?? $s['topic']; $subheadline = $s['subheadline'] ?? '';
            $ctaText = $s['cta_text'] ?? 'Jetzt sichern!'; $ctaUrl = $s['cta_url'] ?? '';
            $bgColor = $s['bg_color'] ?? '#000000'; $textColor = $s['text_color'] ?? '#FFFFFF';
            $ctaTs = (int)($s['cta_timestamp'] ?? ($dur * 0.75 * 60));

            $vslId = $this->db->insert(
                "INSERT INTO vsls (webapp_id, user_id, title, headline, subheadline, script, video_url, voice_provider, duration_minutes, cta_enabled, cta_timestamp, cta_text, cta_url, countdown_enabled, countdown_minutes, exit_popup_enabled, exit_popup_text, background_color, text_color, status, pipeline_log) VALUES (?, ?, ?, ?, ?, ?, '', ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'starting')",
                [$wid, $user->sub, $s['topic'], $headline, $subheadline, $s['script'], $vp, $dur, $ctaTs, $ctaText, $ctaUrl, !empty($s['countdown'])?1:0, (int)($s['countdown_minutes']??15), !empty($s['exit_popup_text'])?1:0, $s['exit_popup_text']??'', $bgColor, $textColor, $vp!=='none'?'rendering':'draft']
            );
            $credits->deduct($user->sub, $wid, self::CREDIT_MAP['script_gen'], 'VSL Skript: ' . $s['topic']);
            $videoUrl = ''; $steps = ['vsl_created']; $errors = []; $pipeLog = '';
            if ($vp !== 'none') {
                $credits->deduct($user->sub, $wid, $this->voiceCredits($vp, $dur), 'VSL TTS');
                $credits->deduct($user->sub, $wid, self::CREDIT_MAP['video_render'], 'VSL Video');
                $pipeline = new VslVideoPipeline($wid);
                $result = $pipeline->execute($vslId, $s['script'], $headline, $s['topic'], $vp, $dur);
                $videoUrl = $result['video_url']; $steps = array_merge($steps, $result['steps']); $errors = $result['errors'];
                $pipeLog = implode("\n", $pipeline->getLog());
            }
            $finalStatus = $videoUrl ? 'draft' : ($vp !== 'none' ? 'failed' : 'draft');
            $this->db->execute("UPDATE vsls SET video_url = ?, status = ?, pipeline_log = ? WHERE id = ?", [$videoUrl, $finalStatus, $pipeLog, $vslId]);
            ob_end_clean();
            Response::success(['vsl_id'=>$vslId, 'video_url'=>$videoUrl, 'credits_used'=>$totalCredits, 'steps'=>$steps, 'has_video'=>!empty($videoUrl), 'errors'=>$errors]);
        } catch (\Throwable $e) {
            ob_end_clean();
            @file_put_contents('/tmp/vsl-pipeline.log', date('H:i:s') . " CREATE ERROR: " . $e->getMessage() . "\n", FILE_APPEND);
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
    }

    private function greet(int $wid): array
    {
        $providers = TtsService::availableProviders($wid);
        $providers = array_values(array_filter($providers, fn($p) => $p !== 'cartesia'));
        $reply = "Hallo! Schoen, dass du hier bist.\n\n";
        $reply .= !empty($providers) ? "Ich erstelle Skript, Voice-Over, KI-Slides und fertiges Video.\n\n" : "Ich schreibe dir ein professionelles Skript.\n\n";
        $reply .= "**Was moechtest du mit deinem VSL verkaufen?**";
        return ['reply'=>$reply, 'phase'=>'topic', 'state'=>['available_providers'=>$providers], 'buttons'=>[['label'=>'Ich brauche Inspiration','action'=>'need_help'],['label'=>'Ich weiss was ich will','action'=>'have_topic']]];
    }

    private function handleTopic(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'need_help') { $r = $this->aiRespond($wid, 'User weiss nicht was er verkaufen soll.', '', 'Stelle 3 Fragen.', $s); return ['reply'=>$r ?: 'Was bietest du an?', 'phase'=>'topic', 'state'=>$s, 'buttons'=>[['label'=>'Beispiele','action'=>'show_examples']]]; }
        if ($action === 'show_examples') return ['reply'=>'Beispiele:', 'phase'=>'topic', 'state'=>$s, 'options'=>$this->aiSuggest($wid, '4 VSL-Themen. NUR JSON-Array.')];
        if ($action === 'have_topic') return ['reply'=>'Was verkaufst du?', 'phase'=>'topic', 'state'=>$s];
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply'=>'Was moechtest du verkaufen?', 'phase'=>'topic', 'state'=>$s, 'buttons'=>[['label'=>'Inspiration','action'=>'need_help']]];
        $s['topic'] = $msg;
        return ['reply'=>'**' . $msg . '** — starkes Thema! Wer ist deine Zielgruppe?', 'phase'=>'audience', 'state'=>$s, 'options'=>$this->aiSuggest($wid, 'Fuer "' . $msg . '": 4 Zielgruppen. NUR JSON-Array.'), 'buttons'=>[['label'=>'Hilf mir','action'=>'audience_help']]];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'audience_help') return ['reply'=>'Wer kauft bei dir?', 'phase'=>'audience', 'state'=>$s];
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply'=>'Wer soll dein VSL sehen?', 'phase'=>'audience', 'state'=>$s];
        $s['audience'] = $msg;
        return ['reply'=>'Perfekt! Welcher Stil?', 'phase'=>'style', 'state'=>$s, 'style_cards'=>$this->getStyleCards(), 'buttons'=>[['label'=>'Stil empfehlen','action'=>'style_help']]];
    }

    private function handleStyle(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'style_help') return ['reply'=>'Empfehle Problem-Loesung.', 'phase'=>'style', 'state'=>$s, 'style_cards'=>$this->getStyleCards()];
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if ($action && str_starts_with($action, 'style:')) $msg = substr($action, 6);
        if (empty($msg)) return ['reply'=>'Waehle Stil:', 'phase'=>'style', 'state'=>$s, 'style_cards'=>$this->getStyleCards()];
        $s['style'] = $msg;
        return ['reply'=>'**' . $msg . '**! Wie lang?', 'phase'=>'script', 'state'=>$s, 'buttons'=>[['label'=>'5 Min','action'=>'duration:5'],['label'=>'10 Min','action'=>'duration:10','primary'=>true],['label'=>'20 Min','action'=>'duration:20'],['label'=>'30 Min','action'=>'duration:30']]];
    }

    private function handleScript(string $msg, ?string $action, array $s, int $wid, object $user): array
    {
        if ($action && str_starts_with($action, 'duration:')) { $s['duration_minutes'] = (int)substr($action, 9); return ['reply'=>$s['duration_minutes'] . ' Min — Skript wird geschrieben...', 'phase'=>'script', 'state'=>$s, 'auto_action'=>'generate_script']; }
        if ($action === 'generate_script' || $action === 'regenerate_script') return $this->generateScript($s, $wid);
        if ($action === 'accept_script') { $p = $s['available_providers'] ?? TtsService::availableProviders($wid); $p = array_values(array_filter($p, fn($x) => $x !== 'cartesia')); if (empty($p)) { $s['voice_provider'] = 'none'; return $this->showCtaPhase($s); } return $this->showVoiceOptions($s, $p); }
        if ($action === 'optimize_headline') return $this->optimizeHeadline($s, $wid, $user);
        if (!empty($msg) && !empty($s['script'])) { $credits = new CreditService(); $cost = self::CREDIT_MAP['script_edit']; if ($credits->getBalance($user->sub, $wid) < $cost) return ['reply'=>'Nicht genuegend Credits.', 'phase'=>'script', 'state'=>$s]; $credits->deduct($user->sub, $wid, $cost, 'VSL Edit'); $s = $this->applyScriptEdit($msg, $s, $wid); return ['reply'=>'Angepasst!', 'phase'=>'script', 'state'=>$s, 'script_preview'=>$s['script'], 'buttons'=>[['label'=>'Perfekt!','action'=>'accept_script','primary'=>true],['label'=>'Neu','action'=>'regenerate_script']]]; }
        return ['reply'=>'Waehle Dauer:', 'phase'=>'script', 'state'=>$s, 'buttons'=>[['label'=>'5 Min','action'=>'duration:5'],['label'=>'10 Min','action'=>'duration:10'],['label'=>'20 Min','action'=>'duration:20'],['label'=>'30 Min','action'=>'duration:30']]];
    }

    private function handleVoice(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'voice:')) { $s['voice_provider'] = substr($action, 6); return $this->showCtaPhase($s); }
        $p = $s['available_providers'] ?? TtsService::availableProviders($wid);
        return $this->showVoiceOptions($s, array_values(array_filter($p, fn($x) => $x !== 'cartesia')));
    }

    private function handleCta(string $msg, ?string $action, array $s, int $wid, object $user): array
    {
        if ($action === 'skip_cta') return $this->showPreview($s, $wid);
        if ($action === 'optimize_cta') { $credits = new CreditService(); $cost = self::CREDIT_MAP['cta_optimize']; if ($credits->getBalance($user->sub, $wid) < $cost) return ['reply'=>'Credits reichen nicht.', 'phase'=>'cta', 'state'=>$s]; $credits->deduct($user->sub, $wid, $cost, 'VSL CTA'); return ['reply'=>'CTA-Vorschlaege:', 'phase'=>'cta', 'state'=>$s, 'options'=>$this->aiSuggest($wid, 'VSL "' . ($s['topic']??'') . '": 4 CTA-Texte. NUR JSON-Array.')]; }
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (!empty($msg)) { if (str_starts_with($msg, 'http') || str_starts_with($msg, '/')) { $s['cta_url'] = $msg; return $this->showPreview($s, $wid); } $s['cta_text'] = $msg; return ['reply'=>'CTA: **' . $msg . '** — Ziel-URL?', 'phase'=>'cta', 'state'=>$s, 'buttons'=>[['label'=>'Spaeter','action'=>'skip_cta']]]; }
        return $this->showCtaPhase($s);
    }

    private function handlePreview(string $msg, ?string $action, array $s, int $wid, object $user): array
    {
        if ($action === 'edit_headline') return ['reply'=>'Neue Headline:', 'phase'=>'preview', 'state'=>$s];
        if ($action === 'edit_colors') return ['reply'=>'Farben?', 'phase'=>'preview', 'state'=>$s, 'options'=>['Dunkel','Blau/Weiss','Rot/Weiss','Gruen/Weiss']];
        if ($action === 'go_confirm') return $this->showFinalConfirm($s);
        if ($action && str_starts_with($action, 'select:')) { $cm = ['Dunkel'=>['#000000','#FFFFFF'],'Blau/Weiss'=>['#0F172A','#FFFFFF'],'Rot/Weiss'=>['#7F1D1D','#FFFFFF'],'Gruen/Weiss'=>['#14532D','#FFFFFF']]; $c = $cm[substr($action, 7)] ?? ['#000000','#FFFFFF']; $s['bg_color'] = $c[0]; $s['text_color'] = $c[1]; }
        if (!empty($msg)) $s['headline'] = $msg;
        return $this->showPreview($s, $wid);
    }

    private function handleConfirm(?string $action, array $s, int $wid): array
    {
        if ($action === 'back') return $this->showPreview($s, $wid);
        if ($action === 'confirm_create') return ['reply'=>'VSL wird erstellt...', 'phase'=>'creating', 'state'=>$s, 'trigger_create'=>true];
        return $this->showFinalConfirm($s);
    }

    private function generateScript(array $s, int $wid): array
    {
        $topic = $s['topic'] ?? ''; $dur = (int)($s['duration_minutes'] ?? 10); $wt = $dur * 140;

        try {
            $ragCtx = $this->getRagContext($wid, $s, 'VSL ' . $topic);
            $skillCtx = ''; try { $skillCtx = SkillPromptHelper::forWizard($wid, 'vsl'); } catch (\Throwable $e) {}

            $si = match ($s['style'] ?? '') {
                'Emotional & Storytelling' => 'Emotionale Geschichte.',
                'Direkt & Faktenbasiert' => 'Zahlen, Fakten.',
                'Problem > Loesung' => 'PAS-Framework.',
                'Premium & Exklusiv' => 'Gehobener Ton.',
                default => 'Conversion-optimiert.',
            };

            $prompt = "VSL-Skript auf Deutsch. Produkt: \"{$topic}\"\nZielgruppe: " . ($s['audience'] ?? '') . "\nStil: " . ($s['style'] ?? '') . "\nLaenge: {$dur} Min (~{$wt} Woerter). {$si}\nNUR Sprechtext, KEIN Markdown.\nStruktur: HOOK > PROBLEM > AGITATION > LOESUNG > SOCIAL PROOF > CTA > SCARCITY\nDu-Form. Mind. {$wt} Woerter.\nAM ENDE nach %%JSON%%:\n{\"headline\":\"...\",\"subheadline\":\"...\",\"cta_text\":\"...\",\"exit_popup_text\":\"...\"}";
            if ($ragCtx) $prompt .= "\n\nFachwissen:\n" . $ragCtx;
            if ($skillCtx) $prompt .= "\n\n" . $skillCtx;

            $result = $this->ai->chat('Elite-VSL-Copywriter. Emotional. NUR Fliesstext.', [['role'=>'user','content'=>$prompt]], '', $wid, 0.8, 4000);
            $content = trim($result['content'] ?? '');

            $jsonPos = strrpos($content, '%%JSON%%');
            if ($jsonPos !== false && $jsonPos > 100) {
                $s['script'] = trim(substr($content, 0, $jsonPos));
                $meta = $this->parseJson(trim(substr($content, $jsonPos + 8)));
            } else {
                $lastDash = strrpos($content, '---');
                if ($lastDash !== false && $lastDash > 200) { $s['script'] = trim(substr($content, 0, $lastDash)); $meta = $this->parseJson(trim(substr($content, $lastDash + 3))); }
                else { $s['script'] = $content; $meta = null; if (preg_match('/\{[^{}]*"headline"[^{}]*\}/s', $content, $jm)) { $meta = json_decode($jm[0], true); $s['script'] = trim(str_replace($jm[0], '', $content)); } }
            }

            $s['script'] = preg_replace('/^#{1,6}\s+.*$/m', '', $s['script']);
            $s['script'] = preg_replace('/\*{1,3}([^*]+)\*{1,3}/', '$1', $s['script']);
            $s['script'] = trim(preg_replace('/\n{3,}/', "\n\n", $s['script']));

            if ($meta && is_array($meta)) { $s['headline'] = $meta['headline'] ?? $topic; $s['subheadline'] = $meta['subheadline'] ?? ''; $s['cta_text'] = $meta['cta_text'] ?? 'Jetzt sichern!'; $s['exit_popup_text'] = $meta['exit_popup_text'] ?? ''; }
        } catch (\Throwable $e) {
            @file_put_contents('/tmp/vsl-pipeline.log', date('H:i:s') . " SCRIPT ERROR: " . $e->getMessage() . "\n", FILE_APPEND);
            $s['script'] = 'Skript konnte nicht generiert werden: ' . $e->getMessage();
            $s['headline'] = $topic; $s['cta_text'] = 'Jetzt sichern!';
        }

        if (empty($s['headline'])) $s['headline'] = $topic;
        $wc = str_word_count($s['script'] ?? ''); $est = round($wc / 140, 1); $hl = $s['headline'] ?? $topic;
        return ['reply' => "Skript fertig! {$wc} Woerter (~{$est} Min)\nHeadline: **{$hl}**", 'phase' => 'script', 'state' => $s, 'script_preview' => $s['script'],
            'buttons' => [['label'=>'Perfekt!', 'action'=>'accept_script', 'primary'=>true], ['label'=>'Headlines', 'action'=>'optimize_headline'], ['label'=>'Neu', 'action'=>'regenerate_script']]];
    }

    private function optimizeHeadline(array $s, int $wid, object $user): array
    {
        $credits = new CreditService(); $cost = self::CREDIT_MAP['headline_optimize'];
        if ($credits->getBalance($user->sub, $wid) < $cost) return ['reply'=>'Credits reichen nicht.', 'phase'=>'script', 'state'=>$s];
        $credits->deduct($user->sub, $wid, $cost, 'VSL Headline');
        return ['reply'=>'4 Headlines:', 'phase'=>'script', 'state'=>$s, 'options'=>$this->aiSuggest($wid, 'VSL "' . ($s['topic']??'') . '": 4 Headlines. NUR JSON-Array.'), 'script_preview'=>$s['script'], 'buttons'=>[['label'=>'Uebernehmen','action'=>'accept_script','primary'=>true]]];
    }

    private function applyScriptEdit(string $msg, array $s, int $wid): array
    {
        try { $r = $this->ai->chat('Copywriter.', [['role'=>'user','content'=>"Skript:\n" . $s['script'] . "\n\nAenderung: " . $msg . "\n\nKomplettes Skript:"]], '', $wid, 0.7, 4000); $s['script'] = trim($r['content'] ?? $s['script']); } catch (\Throwable $e) {}
        return $s;
    }

    private function showVoiceOptions(array $s, array $providers): array
    {
        $dur = (int)($s['duration_minutes'] ?? 10); $buttons = []; $info = "Voice-Over ({$dur} Min):\n";
        $meta = ['openai'=>'OpenAI TTS','google'=>'Google TTS','elevenlabs'=>'ElevenLabs'];
        foreach (['openai','google','elevenlabs'] as $p) { if (!in_array($p, $providers)) continue; $tc = self::CREDIT_MAP['script_gen'] + $this->voiceCredits($p, $dur) + self::CREDIT_MAP['video_render']; $info .= $meta[$p] . " — {$tc} Cr.\n"; $btn = ['label'=>$meta[$p] . " ({$tc} Cr.)", 'action'=>'voice:' . $p]; if ($p==='openai') $btn['primary']=true; $buttons[] = $btn; }
        $buttons[] = ['label'=>'Nur Skript (' . self::CREDIT_MAP['script_gen'] . ' Cr.)', 'action'=>'voice:none'];
        return ['reply'=>"Skript steht!\n\n{$info}", 'phase'=>'voice', 'state'=>$s, 'buttons'=>$buttons];
    }

    private function showCtaPhase(array $s): array { return ['reply'=>"CTA: **\"" . ($s['cta_text'] ?? 'Jetzt sichern!') . "\"**\nZiel-URL?", 'phase'=>'cta', 'state'=>$s, 'buttons'=>[['label'=>'CTA optimieren','action'=>'optimize_cta'],['label'=>'Spaeter','action'=>'skip_cta']]]; }

    private function showPreview(array $s, int $wid): array
    {
        $tc = $this->calcTotalCredits($s); $voice = $s['voice_provider'] ?? 'none';
        $vl = match ($voice) { 'elevenlabs'=>'ElevenLabs','openai'=>'OpenAI TTS','google'=>'Google TTS',default=>'Kein Audio' };
        return ['reply'=>'**VSL-Vorschau**', 'phase'=>'preview', 'state'=>$s, 'vsl_preview'=>['headline'=>$s['headline']??'','subheadline'=>$s['subheadline']??'','cta_text'=>$s['cta_text']??'Jetzt sichern!','bg_color'=>$s['bg_color']??'#000','text_color'=>$s['text_color']??'#FFF','duration'=>$s['duration_minutes']??10,'voice'=>$vl,'has_video'=>$voice!=='none','total_credits'=>$tc], 'buttons'=>[['label'=>"Erstellen ({$tc} Cr.)",'action'=>'go_confirm','primary'=>true],['label'=>'Headline','action'=>'edit_headline'],['label'=>'Farben','action'=>'edit_colors']]];
    }

    private function showFinalConfirm(array $s): array
    {
        $tc = $this->calcTotalCredits($s); $eur = number_format($tc * 0.09, 2, ',', '.');
        $voice = $s['voice_provider'] ?? 'none'; $dur = (int)($s['duration_minutes'] ?? 10);
        $bd = "Skript: " . self::CREDIT_MAP['script_gen'] . " Cr.";
        if ($voice !== 'none') $bd .= "\nVoice: " . $this->voiceCredits($voice, $dur) . " Cr.\nVideo: " . self::CREDIT_MAP['video_render'] . " Cr.";
        return ['reply'=>"Bestaetigung:\n\n{$bd}\n\n**Gesamt: {$tc} Credits (~{$eur} EUR)**", 'phase'=>'confirm', 'state'=>$s, 'buttons'=>[['label'=>'Ja, erstellen!','action'=>'confirm_create','primary'=>true],['label'=>'Zurueck','action'=>'back']]];
    }

    private function cm(string $k): int { return self::CREDIT_MAP[$k] ?? 0; }
    private function getStyleCards(): array { return [['id'=>'Emotional & Storytelling','icon'=>'','title'=>'Emotional','desc'=>'Geschichte'],['id'=>'Direkt & Faktenbasiert','icon'=>'','title'=>'Direkt','desc'=>'Zahlen'],['id'=>'Problem > Loesung','icon'=>'','title'=>'Problem-Loesung','desc'=>'PAS'],['id'=>'Premium & Exklusiv','icon'=>'','title'=>'Premium','desc'=>'Sog']]; }
    private function calcTotalCredits(array $s): int { $t = self::CREDIT_MAP['script_gen']; $v = $s['voice_provider'] ?? 'none'; if ($v !== 'none') { $t += $this->voiceCredits($v, (int)($s['duration_minutes'] ?? 10)); $t += self::CREDIT_MAP['video_render']; } return $t; }

    private function aiRespond(int $wid, string $ctx, string $msg, string $inst, array $state = []): string
    {
        try { $r = $this->ai->chat("VSL-Experte. Deutsch. Kurz.\n{$inst}", [['role'=>'user','content'=>"Kontext: {$ctx}\nUser: \"{$msg}\""]], '', $wid, 0.8, 300); return trim($r['content'] ?? ''); } catch (\Throwable $e) { return ''; }
    }

    private function aiSuggest(int $wid, string $prompt): array
    {
        try { $r = $this->ai->chat('NUR JSON-Array von Strings.', [['role'=>'user','content'=>$prompt]], '', $wid, 0.9, 512); $p = $this->parseJson($r['content'] ?? ''); if (is_array($p) && count($p) > 0) return array_slice($p, 0, 4); } catch (\Throwable $e) {}
        return ['Online-Kurs', 'Coaching-Paket', '1:1 Beratung', 'Digitales Produkt'];
    }

    private function parseJson(string $c): ?array { $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c))); $p = json_decode($c, true); if (!$p && preg_match('/[\[\{][\s\S]*[\]\}]/m', $c, $m)) $p = json_decode($m[0], true); return $p; }
    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
}
