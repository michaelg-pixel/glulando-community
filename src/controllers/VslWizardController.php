<?php
/**
 * glulando.de — VSL Wizard Controller v4.8
 * v4.8: ★ VSL-Prompt im Stil großer Online-Marketer (Brunson/Kern Style)
 * v4.7: Design-Auswahl (wie Gamma.app) + KI-Bilder ohne Text
 * v4.6: Umlaute, v4.5: 25 Min, v4.4: max_tokens
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\CreditService;
use Glulando\Services\TtsService;
use Glulando\Services\VslVideoPipeline;
use Glulando\Services\VisualQualityEngine;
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
        set_time_limit(300); @ini_set('display_errors', '0'); @ini_set('max_execution_time', '300');
        ob_start();
        try {
            $user = $this->getAuthUser(); $wid = $GLOBALS['webapp_id'] ?? 0;
            $input = json_decode(file_get_contents('php://input'), true) ?: [];
            $message = trim($input['message'] ?? ''); $phase = $input['phase'] ?? 'topic';
            $state = $input['state'] ?? []; $action = $input['action'] ?? null;
            if ($phase === 'topic' && empty($message) && !$action) $result = $this->greet($wid);
            else $result = match ($phase) {
                'topic'=>$this->handleTopic($message,$action,$state,$wid),
                'audience'=>$this->handleAudience($message,$action,$state,$wid),
                'style'=>$this->handleStyle($message,$action,$state,$wid),
                'design'=>$this->handleDesign($message,$action,$state,$wid),
                'script'=>$this->handleScript($message,$action,$state,$wid,$user),
                'voice'=>$this->handleVoice($message,$action,$state,$wid),
                'cta'=>$this->handleCta($message,$action,$state,$wid,$user),
                'preview'=>$this->handlePreview($message,$action,$state,$wid,$user),
                'confirm'=>$this->handleConfirm($action,$state,$wid),
                default=>['reply'=>'Phase nicht erkannt.','phase'=>'topic','state'=>$state],
            };
            try { $credits = new CreditService(); $result['credit_balance'] = $credits->getBalance($user->sub, $wid); } catch (\Throwable $e) {}
            ob_end_clean(); Response::success($result);
        } catch (\Throwable $e) {
            ob_end_clean();
            @file_put_contents('/tmp/vsl-pipeline.log', date('H:i:s') . " CHAT ERR: " . $e->getMessage() . "\n", FILE_APPEND);
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
    }

    public function create(array $params): void
    {
        set_time_limit(600); ignore_user_abort(true); @ini_set('memory_limit', '512M'); @ini_set('display_errors', '0');
        ob_start();
        try {
            $user = $this->getAuthUser(); $wid = $GLOBALS['webapp_id'] ?? 0;
            $s = (json_decode(file_get_contents('php://input'), true) ?: [])['state'] ?? [];
            if (empty($s['topic']) || empty($s['script']) || mb_strlen($s['script']) < 100) { ob_end_clean(); Response::error('Skript fehlt.', 422); return; }
            $totalCredits = $this->calcTotalCredits($s);
            $credits = new CreditService(); $bal = $credits->getBalance($user->sub, $wid);
            if ($bal < $totalCredits) { ob_end_clean(); Response::error("Credits: {$totalCredits} nötig, {$bal} vorhanden", 402); return; }
            $vp = $s['voice_provider'] ?? 'none'; $dur = (int)($s['duration_minutes'] ?? 10);
            $hl = $s['headline'] ?? $s['topic'];
            $vslId = $this->db->insert(
                "INSERT INTO vsls (webapp_id, user_id, title, headline, subheadline, script, video_url, voice_provider, duration_minutes, cta_enabled, cta_timestamp, cta_text, cta_url, countdown_enabled, countdown_minutes, exit_popup_enabled, exit_popup_text, background_color, text_color, status, pipeline_log) VALUES (?,?,?,?,?,?,'',?,?,1,?,?,?,?,?,?,?,?,?,?,'starting')",
                [$wid, $user->sub, $s['topic'], $hl, $s['subheadline']??'', $s['script'], $vp, $dur, (int)($s['cta_timestamp']??($dur*0.75*60)), $s['cta_text']??'Jetzt sichern!', $s['cta_url']??'', !empty($s['countdown'])?1:0, (int)($s['countdown_minutes']??15), !empty($s['exit_popup_text'])?1:0, $s['exit_popup_text']??'', $s['bg_color']??'#000', $s['text_color']??'#FFF', $vp!=='none'?'rendering':'draft']
            );
            $credits->deduct($user->sub, $wid, self::CREDIT_MAP['script_gen'], 'VSL: ' . $s['topic']);
            $videoUrl = ''; $steps = ['vsl_created']; $errors = []; $pipeLog = '';
            if ($vp !== 'none') {
                $credits->deduct($user->sub, $wid, $this->voiceCredits($vp, $dur), 'VSL TTS');
                $credits->deduct($user->sub, $wid, self::CREDIT_MAP['video_render'], 'VSL Video');
                $pipeline = new VslVideoPipeline($wid);
                $r = $pipeline->execute($vslId, $s['script'], $hl, $s['topic'], $vp, $dur, ['design' => $s['design'] ?? '']);
                $videoUrl = $r['video_url']; $steps = array_merge($steps, $r['steps']); $errors = $r['errors'];
                $pipeLog = implode("\n", $pipeline->getLog());
            }
            $this->db->execute("UPDATE vsls SET video_url=?, status=?, pipeline_log=? WHERE id=?", [$videoUrl, $videoUrl?'draft':($vp!=='none'?'failed':'draft'), $pipeLog, $vslId]);
            ob_end_clean();
            Response::success(['vsl_id'=>$vslId,'video_url'=>$videoUrl,'credits_used'=>$totalCredits,'steps'=>$steps,'has_video'=>!empty($videoUrl),'errors'=>$errors]);
        } catch (\Throwable $e) { ob_end_clean(); Response::error($e->getMessage(), 500); }
    }

    private function greet(int $wid): array
    {
        $p = array_values(array_filter(TtsService::availableProviders($wid), fn($x) => $x !== 'cartesia'));
        return ['reply'=>'Hallo! Was möchtest du mit deinem VSL verkaufen?', 'phase'=>'topic', 'state'=>['available_providers'=>$p], 'buttons'=>[['label'=>'Inspiration','action'=>'need_help'],['label'=>'Ich weiß es','action'=>'have_topic']]];
    }

    private function handleTopic(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'need_help') return ['reply'=>'Was bietest du an?', 'phase'=>'topic', 'state'=>$s, 'buttons'=>[['label'=>'Beispiele','action'=>'show_examples']]];
        if ($action === 'show_examples') return ['reply'=>'Beispiele:', 'phase'=>'topic', 'state'=>$s, 'options'=>$this->aiSuggest($wid, '4 VSL-Themen. NUR JSON-Array von Strings.')];
        if ($action === 'have_topic') return ['reply'=>'Was verkaufst du?', 'phase'=>'topic', 'state'=>$s];
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply'=>'Was möchtest du verkaufen?', 'phase'=>'topic', 'state'=>$s];
        $s['topic'] = $msg;
        return ['reply'=>'**' . $msg . '** — Wer ist deine Zielgruppe?', 'phase'=>'audience', 'state'=>$s, 'options'=>$this->aiSuggest($wid, 'Für "' . $msg . '": 4 Zielgruppen. NUR JSON-Array von Strings.')];
    }

    private function handleAudience(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply'=>'Wer soll dein VSL sehen?', 'phase'=>'audience', 'state'=>$s];
        $s['audience'] = $msg;
        return ['reply'=>'Perfekt! Welcher Stil?', 'phase'=>'style', 'state'=>$s, 'style_cards'=>$this->getStyleCards()];
    }

    private function handleStyle(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'style:')) $msg = substr($action, 6);
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (empty($msg)) return ['reply'=>'Wähle einen Stil:', 'phase'=>'style', 'state'=>$s, 'style_cards'=>$this->getStyleCards()];
        $s['style'] = $msg;
        return $this->showDesignPicker($s);
    }

    private function handleDesign(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'design:')) {
            $s['design'] = substr($action, 7);
            $designLabel = VisualQualityEngine::$designs[$s['design']]['label'] ?? $s['design'];
            return ['reply'=>'Design: **' . $designLabel . '** — Wie lang soll dein VSL sein?', 'phase'=>'script', 'state'=>$s, 'buttons'=>[['label'=>'5 Min','action'=>'duration:5'],['label'=>'10 Min','action'=>'duration:10','primary'=>true],['label'=>'20 Min','action'=>'duration:20'],['label'=>'25 Min','action'=>'duration:25']]];
        }
        return $this->showDesignPicker($s);
    }

    private function showDesignPicker(array $s): array
    {
        $cards = [];
        foreach (VisualQualityEngine::$designs as $id => $d) {
            $accHex = sprintf('#%02x%02x%02x', $d['acc'][0], $d['acc'][1], $d['acc'][2]);
            $bgHex = sprintf('#%02x%02x%02x', $d['bg'][0], $d['bg'][1], $d['bg'][2]);
            $cards[] = ['id' => $id, 'icon' => '', 'title' => $d['label'], 'desc' => $d['desc'], 'color' => $accHex, 'bg' => $bgHex];
        }
        return ['reply'=>'Wähle ein Design für dein VSL:', 'phase'=>'design', 'state'=>$s, 'style_cards'=>$cards];
    }

    private function handleScript(string $msg, ?string $action, array $s, int $wid, object $user): array
    {
        if ($action && str_starts_with($action, 'duration:')) { $s['duration_minutes'] = (int)substr($action, 9); return ['reply'=>$s['duration_minutes'] . ' Min — Skript wird geschrieben...', 'phase'=>'script', 'state'=>$s, 'auto_action'=>'generate_script']; }
        if ($action === 'generate_script' || $action === 'regenerate_script') return $this->generateScript($s, $wid);
        if ($action === 'accept_script') { $p = $s['available_providers'] ?? TtsService::availableProviders($wid); $p = array_values(array_filter($p, fn($x)=>$x!=='cartesia')); if (empty($p)) { $s['voice_provider']='none'; return $this->showCtaPhase($s); } return $this->showVoiceOptions($s, $p); }
        if ($action === 'optimize_headline') return $this->optimizeHeadline($s, $wid, $user);
        if (!empty($msg) && !empty($s['script'])) { $cr = new CreditService(); if ($cr->getBalance($user->sub, $wid) < 3) return ['reply'=>'Credits reichen nicht.','phase'=>'script','state'=>$s]; $cr->deduct($user->sub, $wid, 3, 'VSL Edit'); $s = $this->applyScriptEdit($msg, $s, $wid); return ['reply'=>'Angepasst!','phase'=>'script','state'=>$s,'script_preview'=>$s['script'],'buttons'=>[['label'=>'Perfekt!','action'=>'accept_script','primary'=>true],['label'=>'Neu','action'=>'regenerate_script']]]; }
        return ['reply'=>'Wähle die Dauer:', 'phase'=>'script', 'state'=>$s, 'buttons'=>[['label'=>'5 Min','action'=>'duration:5'],['label'=>'10 Min','action'=>'duration:10','primary'=>true],['label'=>'20 Min','action'=>'duration:20'],['label'=>'25 Min','action'=>'duration:25']]];
    }

    private function handleVoice(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action && str_starts_with($action, 'voice:')) { $s['voice_provider'] = substr($action, 6); return $this->showCtaPhase($s); }
        return $this->showVoiceOptions($s, array_values(array_filter($s['available_providers'] ?? TtsService::availableProviders($wid), fn($x)=>$x!=='cartesia')));
    }

    private function handleCta(string $msg, ?string $action, array $s, int $wid, object $user): array
    {
        if ($action === 'skip_cta') return $this->showPreview($s, $wid);
        if ($action && str_starts_with($action, 'select:')) $msg = substr($action, 7);
        if (!empty($msg)) { if (str_starts_with($msg, 'http') || str_starts_with($msg, '/')) { $s['cta_url'] = $msg; return $this->showPreview($s, $wid); } $s['cta_text'] = $msg; return ['reply'=>'Ziel-URL:', 'phase'=>'cta', 'state'=>$s, 'buttons'=>[['label'=>'Später','action'=>'skip_cta']]]; }
        return $this->showCtaPhase($s);
    }

    private function handlePreview(string $msg, ?string $action, array $s, int $wid, object $user): array
    {
        if ($action === 'go_confirm') return $this->showFinalConfirm($s);
        if ($action === 'edit_headline') return ['reply'=>'Neue Headline:', 'phase'=>'preview', 'state'=>$s];
        if ($action && str_starts_with($action, 'select:')) { $cm = ['Dunkel'=>['#000','#FFF'],'Blau/Weiß'=>['#0F172A','#FFF'],'Rot/Weiß'=>['#7F1D1D','#FFF'],'Grün/Weiß'=>['#14532D','#FFF']]; $c = $cm[substr($action,7)] ?? ['#000','#FFF']; $s['bg_color']=$c[0]; $s['text_color']=$c[1]; }
        if (!empty($msg)) $s['headline'] = $msg;
        return $this->showPreview($s, $wid);
    }

    private function handleConfirm(?string $action, array $s, int $wid): array
    {
        if ($action === 'back') return $this->showPreview($s, $wid);
        if ($action === 'confirm_create') return ['reply'=>'VSL wird erstellt...', 'phase'=>'creating', 'state'=>$s, 'trigger_create'=>true];
        return $this->showFinalConfirm($s);
    }

    /**
     * v4.8: ★ High-Converting VSL-Prompt im Stil großer Online-Marketer
     */
    private function generateScript(array $s, int $wid): array
    {
        $topic = $s['topic'] ?? ''; $dur = (int)($s['duration_minutes'] ?? 10); $wt = $dur * 140;
        $maxTokens = match (true) { $dur <= 5 => 1500, $dur <= 10 => 2500, $dur <= 20 => 3500, default => 3800 };
        $style = $s['style'] ?? 'Emotional & Storytelling';
        try {
            $ragCtx = $this->getRagContext($wid, $s, $topic);
            $skillCtx = ''; try { $skillCtx = SkillPromptHelper::forWizard($wid, 'vsl'); } catch (\Throwable $e) {}

            $sysPrompt = 'Du bist ein Elite-VSL-Copywriter auf dem Niveau von Russell Brunson, Frank Kern und Sam Ovens. '
                . 'Du schreibst Video Sales Letters, die verkaufen — keine Lehrvideos, keine Tutorials. '
                . 'Dein Skript ist reiner Sprechtext fuer TTS — KEIN Markdown, KEINE Ueberschriften, KEINE Aufzaehlungen, KEINE Sternchen. '
                . 'Du schreibst fliessende, gesprochene Sprache in kurzen, punchigen Saetzen. '
                . 'Jeder Absatz ist ein Gedanke. Pausen entstehen durch Absaetze. '
                . 'WICHTIG: Das ist ein VSL, KEIN Videokurs. Du lehrst NICHTS. Du verkaufst. '
                . 'Du oeffnest Loops, erzeugst Neugier, baust Spannung auf und schliesst sie strategisch.';

            $prompt = "Schreibe ein hochkonvertierendes VSL-Skript auf Deutsch.\n\n"
                . "PRODUKT: \"{$topic}\"\n"
                . "ZIELGRUPPE: " . ($s['audience'] ?? 'Online-Unternehmer') . "\n"
                . "STIL: {$style}\n"
                . "LAENGE: {$dur} Minuten (~{$wt} Woerter). Schreibe MINDESTENS {$wt} Woerter.\n\n"
                . "STRUKTUR (halte dich exakt daran):\n\n"
                . "1. PATTERN INTERRUPT & HOOK (erste 30 Sek): Starte mit einer provokanten Frage oder einer mutigen Behauptung, die den Zuschauer sofort fesselt. Kein langweiliges Intro. Kein 'Hallo, mein Name ist'. Direkt rein.\n\n"
                . "2. STORY & IDENTIFIKATION: Erzaehle eine nachvollziehbare Geschichte. Der Zuschauer muss denken: 'Das bin ja ich!' Zeige, dass du den Schmerz kennst.\n\n"
                . "3. PROBLEM AGITATION: Bohre in die Wunde. Male das Problem in lebhaften Farben. Zeige die Konsequenzen, wenn nichts passiert. Lass den Zuschauer den Schmerz FUEHLEN.\n\n"
                . "4. FEHLVERSUCHE & EPIPHANY: Zeige, was alles NICHT funktioniert hat (und warum). Dann der Aha-Moment — die Entdeckung, die alles veraendert hat.\n\n"
                . "5. DIE LOESUNG (ohne zu viel zu verraten): Stelle das Produkt als den logischen naechsten Schritt vor. Zeige Ergebnisse, nicht Features. Was veraendert sich im Leben des Zuschauers?\n\n"
                . "6. SOCIAL PROOF & ERGEBNISSE: Konkrete Zahlen, Resultate, Transformationen. 'Stell dir vor...' und 'Was waere, wenn...' Sequenzen.\n\n"
                . "7. ANGEBOT & STACK: Praesentiere das Angebot als unwiderstehlich. Zeige den Wert jeder einzelnen Komponente. Der Gesamtwert muss das Angebot laecherlich guenstig erscheinen lassen.\n\n"
                . "8. URGENCY, SCARCITY & CTA: Warum JETZT? Was verliert der Zuschauer, wenn er wartet? Klarer, direkter Call-to-Action.\n\n"
                . "STILREGELN:\n"
                . "- Du-Ansprache, direkt und persoenlich\n"
                . "- Kurze Saetze. Punchig. Wie gesprochen.\n"
                . "- Rhetorische Fragen einbauen, die zum Nicken bringen\n"
                . "- Open Loops: 'Gleich zeige ich dir...' / 'Aber dazu kommen wir noch...'\n"
                . "- Future Pacing: Den Zuschauer seine Transformation ERLEBEN lassen\n"
                . "- Kontrast nutzen: Vorher vs. Nachher, Alt vs. Neu\n"
                . "- KEINE Aufzaehlungen oder Listen — alles als Fliesstext\n"
                . "- KEIN Markdown, KEINE Sternchen, KEINE Hashtags\n"
                . "- Schreibe wie ein Mensch spricht, nicht wie ein Roboter\n\n"
                . "AM ENDE nach %%JSON%%:\n{\"headline\":\"...\",\"subheadline\":\"...\",\"cta_text\":\"...\",\"exit_popup_text\":\"...\"}";

            if ($ragCtx) $prompt .= "\n\nKONTEXT:\n" . $ragCtx;
            if ($skillCtx) $prompt .= "\n" . $skillCtx;

            $result = $this->ai->chat($sysPrompt, [['role'=>'user','content'=>$prompt]], '', $wid, 0.85, $maxTokens);
            $content = trim($result['content'] ?? '');
            $jsonPos = strrpos($content, '%%JSON%%');
            if ($jsonPos !== false && $jsonPos > 100) { $s['script'] = trim(substr($content, 0, $jsonPos)); $meta = $this->parseJson(trim(substr($content, $jsonPos + 8))); }
            else { $lastDash = strrpos($content, '---'); if ($lastDash !== false && $lastDash > 200) { $s['script'] = trim(substr($content, 0, $lastDash)); $meta = $this->parseJson(trim(substr($content, $lastDash + 3))); }
            else { $s['script'] = $content; $meta = null; if (preg_match('/\{[^{}]*"headline"[^{}]*\}/s', $content, $jm)) { $meta = json_decode($jm[0], true); $s['script'] = trim(str_replace($jm[0], '', $content)); } } }
            $s['script'] = preg_replace('/^#{1,6}\s+.*$/m', '', $s['script']);
            $s['script'] = preg_replace('/\*{1,3}([^*]+)\*{1,3}/', '$1', $s['script']);
            $s['script'] = trim(preg_replace('/\n{3,}/', "\n\n", $s['script']));
            if ($meta && is_array($meta)) { $s['headline']=$meta['headline']??$topic; $s['subheadline']=$meta['subheadline']??''; $s['cta_text']=$meta['cta_text']??'Jetzt sichern!'; $s['exit_popup_text']=$meta['exit_popup_text']??''; }
        } catch (\Throwable $e) {
            @file_put_contents('/tmp/vsl-pipeline.log', date('H:i:s') . " SCRIPT ERR: " . $e->getMessage() . "\n", FILE_APPEND);
            $s['script'] = 'Fehler: ' . $e->getMessage(); $s['headline'] = $topic; $s['cta_text'] = 'Jetzt sichern!';
        }
        if (empty($s['headline'])) $s['headline'] = $topic;
        $wc = str_word_count($s['script'] ?? ''); $est = round($wc / 140, 1);
        return ['reply'=>"Skript fertig! {$wc} Wörter (~{$est} Min)\nHeadline: **" . ($s['headline'] ?? $topic) . "**", 'phase'=>'script', 'state'=>$s, 'script_preview'=>$s['script'],
            'buttons'=>[['label'=>'Perfekt!','action'=>'accept_script','primary'=>true],['label'=>'Headlines','action'=>'optimize_headline'],['label'=>'Neu','action'=>'regenerate_script']]];
    }

    private function optimizeHeadline(array $s, int $wid, object $user): array
    {
        $cr = new CreditService(); if ($cr->getBalance($user->sub, $wid) < 3) return ['reply'=>'Credits reichen nicht.','phase'=>'script','state'=>$s];
        $cr->deduct($user->sub, $wid, 3, 'VSL HL');
        return ['reply'=>'Headline-Vorschläge:', 'phase'=>'script', 'state'=>$s, 'options'=>$this->aiSuggest($wid, 'VSL "' . ($s['topic']??'') . '": 4 Headlines. NUR JSON-Array von Strings.'), 'script_preview'=>$s['script'], 'buttons'=>[['label'=>'Übernehmen','action'=>'accept_script','primary'=>true]]];
    }

    private function applyScriptEdit(string $msg, array $s, int $wid): array
    {
        try { $r = $this->ai->chat('Du bist ein VSL-Copywriter. Aendere das Skript wie gewuenscht, behalte den verkaufsstarken Ton bei. NUR Fliesstext, kein Markdown.', [['role'=>'user','content'=>"Skript:\n".$s['script']."\n\nÄnderung: ".$msg."\n\nKomplettes Skript:"]], '', $wid, 0.7, 2500); $s['script'] = trim($r['content'] ?? $s['script']); } catch (\Throwable $e) {}
        return $s;
    }

    private function showVoiceOptions(array $s, array $providers): array
    {
        $dur = (int)($s['duration_minutes'] ?? 10); $buttons = [];
        $meta = ['openai'=>'OpenAI TTS','google'=>'Google TTS','elevenlabs'=>'ElevenLabs'];
        foreach (['openai','google','elevenlabs'] as $p) { if (!in_array($p, $providers)) continue; $tc = 8 + $this->voiceCredits($p, $dur) + 8; $buttons[] = ['label'=>$meta[$p]." ({$tc} Cr.)", 'action'=>'voice:'.$p, 'primary'=>$p==='openai']; }
        $buttons[] = ['label'=>'Nur Skript (8 Cr.)', 'action'=>'voice:none'];
        return ['reply'=>'Skript steht! Welches Voice-Over?', 'phase'=>'voice', 'state'=>$s, 'buttons'=>$buttons];
    }

    private function showCtaPhase(array $s): array { return ['reply'=>"CTA: **\"".($s['cta_text']??'Jetzt sichern!')."\"**\nZiel-URL:", 'phase'=>'cta', 'state'=>$s, 'buttons'=>[['label'=>'Später','action'=>'skip_cta']]]; }

    private function showPreview(array $s, int $wid): array
    {
        $tc = $this->calcTotalCredits($s); $v = $s['voice_provider'] ?? 'none';
        $vl = match($v) { 'elevenlabs'=>'ElevenLabs','openai'=>'OpenAI','google'=>'Google',default=>'Kein Audio' };
        $designLabel = isset($s['design']) && isset(VisualQualityEngine::$designs[$s['design']]) ? VisualQualityEngine::$designs[$s['design']]['label'] : '';
        return ['reply'=>'**VSL-Vorschau**' . ($designLabel ? " — Design: {$designLabel}" : ''), 'phase'=>'preview', 'state'=>$s, 'vsl_preview'=>['headline'=>$s['headline']??'','subheadline'=>$s['subheadline']??'','cta_text'=>$s['cta_text']??'Jetzt sichern!','bg_color'=>$s['bg_color']??'#000','text_color'=>$s['text_color']??'#FFF','duration'=>$s['duration_minutes']??10,'voice'=>$vl,'has_video'=>$v!=='none','total_credits'=>$tc], 'buttons'=>[['label'=>"Erstellen ({$tc} Cr.)",'action'=>'go_confirm','primary'=>true],['label'=>'Headline','action'=>'edit_headline']]];
    }

    private function showFinalConfirm(array $s): array
    {
        $tc = $this->calcTotalCredits($s); $eur = number_format($tc * 0.09, 2, ',', '.');
        return ['reply'=>"**Gesamt: {$tc} Credits (~{$eur} EUR)**\nBereit?", 'phase'=>'confirm', 'state'=>$s, 'buttons'=>[['label'=>'Ja, erstellen!','action'=>'confirm_create','primary'=>true],['label'=>'Zurück','action'=>'back']]];
    }

    private function getStyleCards(): array { return [['id'=>'Emotional & Storytelling','icon'=>'','title'=>'Emotional','desc'=>'Geschichte & Gefühl'],['id'=>'Direkt & Faktenbasiert','icon'=>'','title'=>'Direkt','desc'=>'Zahlen & Fakten'],['id'=>'Problem > Lösung','icon'=>'','title'=>'Problem-Lösung','desc'=>'PAS-Framework'],['id'=>'Premium & Exklusiv','icon'=>'','title'=>'Premium','desc'=>'Sog & Exklusivität']]; }
    private function calcTotalCredits(array $s): int { $t = 8; $v = $s['voice_provider'] ?? 'none'; if ($v !== 'none') { $t += $this->voiceCredits($v, (int)($s['duration_minutes'] ?? 10)) + 8; } return $t; }

    private function aiSuggest(int $wid, string $prompt): array
    {
        try {
            $r = $this->ai->chat('Antworte NUR mit einem JSON-Array von Strings. Beispiel: ["A","B","C","D"]. Kein anderes Format.', [['role'=>'user','content'=>$prompt]], '', $wid, 0.9, 300);
            $p = $this->parseJson($r['content'] ?? '');
            if (is_array($p) && count($p) > 0) {
                $strings = [];
                foreach (array_slice($p, 0, 4) as $item) {
                    if (is_string($item)) $strings[] = $item;
                    elseif (is_array($item)) $strings[] = $item['name'] ?? $item['title'] ?? $item['label'] ?? $item['text'] ?? json_encode($item);
                    else $strings[] = (string)$item;
                }
                return $strings;
            }
        } catch (\Throwable $e) {}
        return ['Online-Kurs verkaufen', 'Coaching-Paket anbieten', '1:1 Beratung vermarkten', 'Digitales Produkt launchen'];
    }

    private function parseJson(string $c): ?array { $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c))); $p = json_decode($c, true); if (!$p && preg_match('/[\[\{][\s\S]*[\]\}]/m', $c, $m)) $p = json_decode($m[0], true); return $p; }
    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
}
