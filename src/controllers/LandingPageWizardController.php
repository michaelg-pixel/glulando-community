<?php
/**
 * glulando.de — Landing Page Wizard Controller v7.0
 * Refactored: Prompt-Logik ausgelagert in LandingPagePromptBuilder
 * Phasen: type→topic→audience→reference→colors→style→video→images→content→headlines→trust→conversion→optin_extras→preview
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\FalAiService;
use Glulando\Services\IntegrationKeyHelper;
use Glulando\Services\LandingPagePromptBuilder;
use Glulando\Services\RagService;

class LandingPageWizardController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;
    private LandingPagePromptBuilder $prompt;
    private ?RagService $rag = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
        $this->prompt = new LandingPagePromptBuilder($this->ai);
        try { $this->rag = new RagService(); } catch (\Throwable $e) {}
    }

    private function calcTotalCredits(array $s, int $wid): int
    {
        $total = $this->credits->getCost('landing_wizard', $wid);
        if (!empty($s['create_thankyou'])) $total += $this->credits->getCost('landing_wizard_thankyou', $wid);
        if (!empty($s['want_cover']) && $s['want_cover'] === '3d_box' && empty($s['mockup_url'])) {
            $total += $this->credits->getCost('landing_wizard_3d_mockup', $wid);
        }
        return $total;
    }

    public function chat(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $msg = trim($in['message'] ?? ''); $phase = $in['phase'] ?? 'type';
        $s = $in['state'] ?? []; $a = $in['action'] ?? null;

        if ($phase === 'type' && !$msg && !$a) { Response::success($this->greet()); return; }

        $r = match($phase) {
            'type'         => $this->phType($a, $s),
            'topic'        => $this->phTopic($msg, $a, $s, $wid),
            'audience'     => $this->phAudience($msg, $a, $s, $wid),
            'reference'    => $this->phReference($msg, $a, $s, $wid),
            'colors'       => $this->phColors($msg, $a, $s),
            'style'        => $this->phStyle($a, $s),
            'video'        => $this->phVideo($msg, $a, $s),
            'images'       => $this->phImages($msg, $a, $s, $wid),
            'content'      => $this->phContent($msg, $a, $s, $wid),
            'headlines'    => $this->phHeadlines($msg, $a, $s, $wid),
            'trust'        => $this->phTrust($msg, $a, $s),
            'conversion'   => $this->phConversion($msg, $a, $s),
            'optin_extras' => $this->phOptin($msg, $a, $s),
            'preview'      => $this->phPreview($a, $s, $wid),
            default        => ['reply'=>'Phase unbekannt.','phase'=>'type','state'=>$s],
        };
        Response::success($r);
    }

    public function create(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $s = (json_decode(file_get_contents('php://input'), true) ?: [])['state'] ?? [];
        if (empty($s['topic'])) { Response::error('Thema fehlt.', 422); return; }

        $totalCredits = $this->calcTotalCredits($s, $wid);
        $balance = $this->credits->getWebappBalance($wid);
        if ($balance < $totalCredits) { Response::error("Nicht genug Credits. Benoetigt: {$totalCredits}, vorhanden: {$balance}.", 402); return; }

        $isOptin = ($s['page_type'] ?? '') === 'optin';
        if (!empty($s['want_cover']) && $s['want_cover'] === '3d_box' && empty($s['mockup_url'])) {
            $mockup = $this->generate3dMockup($s, $wid);
            if ($mockup) { $s['mockup_url'] = $mockup; $this->credits->deductWebapp($wid, 'landing_wizard_3d_mockup', "3D Mockup: {$s['topic']}"); }
        }

        $html = $this->prompt->genHtml($s, $wid);
        $slug = $this->slug($s['topic']);
        $uid = $user->id ?? $user->sub ?? null;

        $pid = $this->ins('landing_pages', [
            'webapp_id'=>$wid, 'title'=>$s['topic'], 'slug'=>$slug,
            'page_type'=>$s['page_type']??'salespage', 'headline'=>$s['headline']??$s['topic'],
            'subheadline'=>$s['subheadline']??'', 'body_html'=>$html,
            'cta_text'=>$s['cta_text']??($isOptin?'Jetzt eintragen':'Jetzt sichern'),
            'cta_url'=>$s['cta_url']??'', 'cta_color'=>$s['primary_color']??'#1E40AF',
            'optin_enabled'=>$isOptin?1:0, 'optin_headline'=>$s['optin_headline']??null,
            'optin_button_text'=>$s['optin_button']??'Kostenlos eintragen',
            'template'=>$s['template']??'modern', 'primary_color'=>$s['primary_color']??'#1E40AF',
            'background_color'=>$s['bg_color']??'#FFFFFF', 'text_color'=>$s['text_color']??'#111',
            'font_family'=>$s['font']??'Inter', 'custom_css'=>$s['autoresponder_code']??null,
            'hero_image_url'=>$s['mockup_url']??null,
            'status'=>'published', 'is_public'=>1, 'created_by'=>$uid,
        ]);

        $this->credits->deductWebapp($wid, 'landing_wizard', "Landing Page: {$s['topic']}");
        $creditsUsed = $this->credits->getCost('landing_wizard', $wid);
        $this->learnStyle($wid, $s);
        $res = ['page_id'=>$pid, 'slug'=>$slug, 'credits_used'=>$creditsUsed];

        if ($isOptin && !empty($s['create_thankyou'])) {
            $tyH = $this->prompt->genTy($s, $wid); $tyS = $slug.'-danke';
            $tyId = $this->ins('landing_pages', [
                'webapp_id'=>$wid, 'title'=>$s['topic'].' — Danke', 'slug'=>$tyS,
                'page_type'=>'thankyou', 'headline'=>'Vielen Dank!',
                'subheadline'=>'Deine Anmeldung war erfolgreich.', 'body_html'=>$tyH,
                'template'=>$s['template']??'modern', 'primary_color'=>$s['primary_color']??'#1E40AF',
                'background_color'=>$s['bg_color']??'#FFF', 'text_color'=>$s['text_color']??'#111',
                'font_family'=>$s['font']??'Inter', 'status'=>'published', 'is_public'=>1, 'created_by'=>$uid,
            ]);
            $this->db->execute("UPDATE landing_pages SET optin_redirect_url=? WHERE id=?", ["/p/{$tyS}", $pid]);
            $this->credits->deductWebapp($wid, 'landing_wizard_thankyou', "Dankeseite: {$s['topic']}");
            $res['thankyou_id'] = $tyId; $res['thankyou_slug'] = $tyS;
            $creditsUsed += $this->credits->getCost('landing_wizard_thankyou', $wid);
        }
        if (!empty($s['mockup_url']) && !empty($s['mockup_generated'])) {
            $creditsUsed += $this->credits->getCost('landing_wizard_3d_mockup', $wid);
        }
        $res['credits_used'] = $creditsUsed;
        $res['balance_after'] = $this->credits->getWebappBalance($wid);
        Response::success($res);
    }

    // ═══ PHASEN ═══

    private function greet(): array { return ['reply'=>"Hey! 🎨 Ich bin dein Landing Page Coach.\n\nIch begleite dich Schritt fuer Schritt — mit KI-generierten Texten, Design und deinem persoenlichen Stil aus der Wissensdatenbank.\n\nWas moechtest du erstellen?",'phase'=>'type','state'=>[],
        'buttons'=>[['label'=>'📧 Opt-in (E-Mails sammeln)','action'=>'type:optin'],['label'=>'💰 Salespage (Verkaufen)','action'=>'type:salespage']]]; }

    private function phType(?string $a, array $s): array {
        if (!$a || !str_starts_with($a,'type:')) return $this->greet();
        $s['page_type'] = substr($a,5);
        return ['reply'=>"Super Wahl! ✅\n\nErzaehl mir: **Was genau bietest du an?**",'phase'=>'topic','state'=>$s]; }

    private function phTopic(string $m, ?string $a, array $s, int $w): array {
        if ($a && str_starts_with($a,'select:')) $m = substr($a,7);
        if (!$m) return ['reply'=>'Beschreib dein Angebot — ganz locker!','phase'=>'topic','state'=>$s];
        $s['topic'] = $m;
        $aud = $this->suggest($w, $m);
        return ['reply'=>"**{$m}** — klingt spannend! 🎯\n\nFuer wen ist das?",'phase'=>'audience','state'=>$s,'options'=>$aud]; }

    private function phAudience(string $m, ?string $a, array $s, int $w): array {
        if ($a && str_starts_with($a,'select:')) $m = substr($a,7);
        if (!$m) return ['reply'=>'Wer ist deine Zielgruppe?','phase'=>'audience','state'=>$s];
        $s['audience'] = $m;
        $hasRag = $this->hasRagContent($w);
        $btns = $hasRag
            ? [['label'=>'📚 Wissensdatenbank nutzen','action'=>'ref:rag','primary'=>true],['label'=>'🌐 Referenz-URL','action'=>'ref:url'],['label'=>'➡️ Ohne Referenz','action'=>'ref:skip']]
            : [['label'=>'🌐 Referenz-URL','action'=>'ref:url'],['label'=>'➡️ Direkt weiter','action'=>'ref:skip']];
        return ['reply'=>"**{$m}** — perfekt! 👥\n\nHast du eine Referenz?",'phase'=>'reference','state'=>$s,'buttons'=>$btns]; }

    private function phReference(string $m, ?string $a, array $s, int $w): array {
        if ($a === 'ref:rag') {
            $s['rag_context'] = $this->getRagContext($w, "Landing Page Stil Design Farben Tonalitaet {$s['topic']}");
            $info = !empty($s['rag_context']) ? "Relevante Inhalte gefunden — Stil wird uebernommen! 📚" : "Keine passenden Inhalte gefunden.";
        } elseif ($a === 'ref:url') { return ['reply'=>'Gib die URL ein:','phase'=>'reference','state'=>$s]; }
        elseif ($a === 'ref:skip') { $info = ''; }
        elseif (!empty($m) && filter_var($m, FILTER_VALIDATE_URL)) {
            $s['reference_url'] = $m;
            $styleCtx = $this->extractStyleFromUrl($m, $w);
            if ($styleCtx) $s['style_reference'] = $styleCtx;
            $info = "Referenz-Seite analysiert! ✅";
        } elseif (!empty($m)) { $s['style_description'] = $m; $info = ''; }
        else { return ['reply'=>'Referenz angeben oder ueberspringen?','phase'=>'reference','state'=>$s]; }
        $colors = $this->prompt->suggestColors($w, $s); $s['suggested_colors'] = $colors;
        return $this->showColorSuggestion($s, $colors, $info ?? '');
    }

    private function showColorSuggestion(array $s, array $colors, string $extra): array {
        $msg = ($extra ? "{$extra}\n\n" : "") . "🎨 Primary: **{$colors['primary']}** | BG: **{$colors['bg']}** | Text: **{$colors['text']}** | Font: **{$colors['font']}**";
        return ['reply'=>$msg,'phase'=>'colors','state'=>$s,
            'buttons'=>[['label'=>'✅ KI-Vorschlag nehmen','action'=>'colors:accept','primary'=>true],['label'=>'🎨 Selbst waehlen','action'=>'colors:custom']]]; }

    private function phColors(string $m, ?string $a, array $s): array {
        if ($a === 'colors:accept' && !empty($s['suggested_colors'])) {
            $c = $s['suggested_colors'];
            $s['primary_color']=$c['primary']; $s['bg_color']=$c['bg']; $s['text_color']=$c['text']; $s['font']=$c['font']; $s['template']=$c['template']??'modern';
            return $this->askAnim($s);
        }
        if ($a === 'colors:custom') return ['reply'=>"Waehle deinen Stil:",'phase'=>'style','state'=>$s,
            'buttons'=>[['label'=>'🌙 Dark & Modern','action'=>'style:dark'],['label'=>'☀️ Hell & Clean','action'=>'style:light'],
                ['label'=>'🔥 Bold & Energetic','action'=>'style:bold'],['label'=>'🍃 Soft & Natuerlich','action'=>'style:soft']]];
        return ['reply'=>'Farben nehmen oder selbst waehlen?','phase'=>'colors','state'=>$s,
            'buttons'=>[['label'=>'✅ KI-Vorschlag','action'=>'colors:accept'],['label'=>'🎨 Selbst','action'=>'colors:custom']]]; }

    private function askAnim(array $s): array {
        return ['reply'=>"Farben stehen! 🎨\n\nMoechtest du **Scroll-Animationen**?",'phase'=>'style','state'=>$s,
            'buttons'=>[['label'=>'✨ Mit Animationen','action'=>'anim:yes'],['label'=>'➡️ Ohne','action'=>'anim:no']]]; }

    private function phStyle(?string $a, array $s): array {
        $styles = ['dark'=>['#6366F1','#0F172A','#F1F5F9','Inter','modern'],'light'=>['#2563EB','#FFF','#1E293B','Inter','clean'],
            'bold'=>['#EF4444','#18181B','#FAFAFA','Poppins','bold'],'soft'=>['#059669','#F0FDF4','#1E293B','DM Sans','soft']];
        if ($a && str_starts_with($a,'style:')) {
            $k = substr($a,6); $v = $styles[$k] ?? $styles['light'];
            $s['primary_color']=$v[0]; $s['bg_color']=$v[1]; $s['text_color']=$v[2]; $s['font']=$v[3]; $s['template']=$v[4];
            return $this->askAnim($s); }
        if ($a === 'anim:yes') $s['animations'] = true;
        if ($a === 'anim:no') $s['animations'] = false;
        if (isset($s['animations'])) return $this->askVideo($s);
        return $this->askAnim($s); }

    private function askVideo(array $s): array {
        return ['reply'=>"Soll ein **Hero-Video** auf der Seite sein?",'phase'=>'video','state'=>$s,
            'buttons'=>[['label'=>'🎬 Video-Link','action'=>'vid:link'],['label'=>'🤖 Spaeter per KI','action'=>'vid:later'],['label'=>'➡️ Ohne','action'=>'vid:none']]]; }

    private function phVideo(string $m, ?string $a, array $s): array {
        if ($a === 'vid:link') return ['reply'=>'Video-Link (YouTube, Vimeo, Bunny.net):','phase'=>'video','state'=>$s];
        if ($a === 'vid:later') { $s['video'] = 'generate_later'; return $this->askImages($s); }
        if ($a === 'vid:none') { $s['video'] = ''; return $this->askImages($s); }
        if ($m) { $s['video'] = $m; return $this->askImages($s); }
        return $this->askVideo($s); }

    private function askImages(array $s): array {
        return ['reply'=>"Bilder oder **Produktcover**?",'phase'=>'images','state'=>$s,
            'buttons'=>[['label'=>'📦 3D Produktbox (2 Credits)','action'=>'img:cover'],['label'=>'🖼 KI-Bilder','action'=>'img:ai'],
                ['label'=>'🔗 Eigene Bilder','action'=>'img:own'],['label'=>'➡️ Ohne','action'=>'img:none']]]; }

    private function phImages(string $m, ?string $a, array $s, int $wid): array {
        if ($a === 'img:cover') {
            $cost = $this->credits->getCost('landing_wizard_3d_mockup', $wid);
            $bal = $this->credits->getWebappBalance($wid);
            if ($bal < $cost) return ['reply'=>"⚠️ Nicht genug Credits ({$cost} noetig, {$bal} vorhanden).",'phase'=>'images','state'=>$s,
                'buttons'=>[['label'=>'🖼 KI-Bilder','action'=>'img:ai'],['label'=>'➡️ Ohne','action'=>'img:none']]];
            $url = $this->generate3dMockup($s, $wid);
            if ($url) {
                $this->credits->deductWebapp($wid, 'landing_wizard_3d_mockup', "3D Mockup: {$s['topic']}");
                $s['mockup_url'] = $url; $s['mockup_generated'] = true; $s['want_cover'] = '3d_box';
                return ['reply'=>"📦 **3D Produktbox generiert!**",'phase'=>'images','state'=>$s,'mockup_preview'=>$url,
                    'buttons'=>[['label'=>'✅ Passt!','action'=>'img:mockup_ok','primary'=>true],['label'=>'🔄 Nochmal','action'=>'img:cover'],['label'=>'➡️ Ohne','action'=>'img:none']]];
            }
            $s['want_cover'] = '3d_box';
            return ['reply'=>"⚠️ Mockup fehlgeschlagen, CSS 3D-Box wird erstellt.",'phase'=>'images','state'=>$s,
                'buttons'=>[['label'=>'✅ Weiter','action'=>'img:mockup_ok'],['label'=>'🔄 Nochmal','action'=>'img:cover']]];
        }
        if ($a === 'img:mockup_ok') return $this->askContent($s);
        if ($a === 'img:ai') { $s['want_cover'] = 'ai_images'; return $this->askContent($s); }
        if ($a === 'img:own') return ['reply'=>'Bild-URLs (kommagetrennt):','phase'=>'images','state'=>$s];
        if ($a === 'img:none') { $s['want_cover'] = ''; return $this->askContent($s); }
        if ($m) { $s['custom_images'] = $m; return $this->askContent($s); }
        return $this->askImages($s); }

    private function askContent(array $s): array {
        return ['reply'=>"Jetzt zum Herzstueck! 💎\n\n• **3-5 Vorteile**?\n• Welches **Problem** loest du?\n• **Vorher vs. Nachher**?",'phase'=>'content','state'=>$s,
            'buttons'=>[['label'=>'⏩ KI generiert alles','action'=>'auto']]]; }

    private function phContent(string $m, ?string $a, array $s, int $w): array {
        if ($a === 'auto') $m = "Generiere Benefits, Pain Points, Transformation fuer: {$s['topic']} — Zielgruppe: {$s['audience']}";
        if (!$m) return $this->askContent($s);
        $s['content_input'] = $m;
        $ragCtx = !empty($s['rag_context']) ? $s['rag_context'] : $this->getRagContext($w, "{$s['topic']} {$s['audience']} Angebot Vorteile");
        $st = $this->prompt->genStructure($s, $w, $ragCtx);
        if ($st) $s = array_merge($s, $st);
        $v = $s['headline_variants'] ?? [];
        if (count($v) >= 2) {
            $msg = "💡 **Headline-Vorschlaege:**\n\n";
            foreach ($v as $i => $h) {
                $msg .= "**Option " . ($i+1) . ":**\n" . (!empty($h['pre'])?"_{$h['pre']}_\n":"") . "**{$h['headline']}**\n" . (!empty($h['sub'])?"{$h['sub']}\n":"") . "\n";
            }
            $btns = array_map(fn($i) => ['label'=>"✅ Option ".($i+1),'action'=>"hl:{$i}"], array_keys($v));
            $btns[] = ['label'=>'✏️ Eigene Headline','action'=>'hl:custom'];
            return ['reply'=>$msg."Welche gefaellt dir?",'phase'=>'headlines','state'=>$s,'buttons'=>$btns];
        }
        return $this->afterHeadline($s);
    }

    private function phHeadlines(string $m, ?string $a, array $s, int $w): array {
        if ($a && str_starts_with($a, 'hl:')) {
            $idx = substr($a, 3);
            if ($idx === 'custom') { $s['awaiting_custom_hl'] = true; return ['reply'=>"✏️ Schreib deine **Headline**:",'phase'=>'headlines','state'=>$s]; }
            $v = $s['headline_variants'][(int)$idx] ?? null;
            if ($v) { $s['pre_headline'] = $v['pre']??''; $s['headline'] = $v['headline']??''; $s['subheadline'] = $v['sub']??''; }
            return $this->afterHeadline($s);
        }
        if (!empty($s['awaiting_custom_hl']) && $m) {
            unset($s['awaiting_custom_hl']);
            $s['headline'] = $m;
            $sup = $this->prompt->genHeadlineSupplement($m, $s, $w);
            if ($sup) { $s['pre_headline'] = $sup['pre'] ?? ''; $s['subheadline'] = $sup['sub'] ?? ''; }
            return $this->afterHeadline($s);
        }
        return ['reply'=>'Waehle eine Option oder schreib deine eigene:','phase'=>'headlines','state'=>$s]; }

    private function afterHeadline(array $s): array {
        $msg = "Headline steht! ✅\n\n";
        if (!empty($s['pre_headline'])) $msg .= "_{$s['pre_headline']}_\n";
        $msg .= "**{$s['headline']}**\n";
        if (!empty($s['subheadline'])) $msg .= "{$s['subheadline']}\n";
        $msg .= "\n**Social Proof?**";
        return ['reply'=>$msg,'phase'=>'trust','state'=>$s,
            'buttons'=>[['label'=>'⏩ KI generiert','action'=>'auto'],['label'=>'➡️ Skip','action'=>'skip']]]; }

    private function phTrust(string $m, ?string $a, array $s): array {
        if ($a === 'skip') { $s['trust'] = ''; return $this->askConv($s); }
        if ($a === 'auto') $s['trust'] = 'KI generiert Testimonials';
        elseif ($m) $s['trust'] = $m;
        else return ['reply'=>'Trust-Elemente?','phase'=>'trust','state'=>$s];
        return $this->askConv($s); }

    private function askConv(array $s): array {
        return ['reply'=>"**Conversion-Booster** 🔥",'phase'=>'conversion','state'=>$s,
            'buttons'=>[['label'=>'🎁 Alles','action'=>'conv:all','primary'=>true],['label'=>'⏰ Countdown','action'=>'conv:countdown'],
                ['label'=>'🔒 Scarcity','action'=>'conv:scarcity'],['label'=>'🚪 Exit-Popup','action'=>'conv:exit'],['label'=>'➡️ Keine','action'=>'conv:done']]]; }

    private function phConversion(string $m, ?string $a, array $s): array {
        if ($a === 'conv:all') { $s['countdown']=$s['scarcity']=$s['exit_popup']=true; }
        elseif ($a === 'conv:countdown') $s['countdown'] = true;
        elseif ($a === 'conv:scarcity') $s['scarcity'] = true;
        elseif ($a === 'conv:exit') $s['exit_popup'] = true;
        if ($a && $a !== 'conv:done' && $a !== 'conv:all') return ['reply'=>"✅ Noch mehr?",'phase'=>'conversion','state'=>$s,
            'buttons'=>[['label'=>'⏰ Countdown','action'=>'conv:countdown'],['label'=>'🔒 Scarcity','action'=>'conv:scarcity'],
                ['label'=>'🚪 Exit-Popup','action'=>'conv:exit'],['label'=>'✅ Weiter','action'=>'conv:done']]];
        if (($s['page_type']??'') === 'optin') return ['reply'=>"**Autoresponder Embed-Code?**",'phase'=>'optin_extras','state'=>$s,
            'buttons'=>[['label'=>'📋 Inline','action'=>'ar:inline'],['label'=>'💬 Popup','action'=>'ar:popup'],['label'=>'➡️ Standard','action'=>'ar:none']]];
        return $this->preview($s); }

    private function phOptin(string $m, ?string $a, array $s): array {
        if ($a === 'ar:inline') { $s['ar_type'] = 'inline'; return ['reply'=>'Paste Code oder weiter:','phase'=>'optin_extras','state'=>$s,
            'buttons'=>[['label'=>'✅ Standard','action'=>'ar:standard'],['label'=>'🙏 + Dankeseite','action'=>'ty:yes']]]; }
        if ($a === 'ar:popup') { $s['ar_type'] = 'popup'; return ['reply'=>'Paste Popup Code:','phase'=>'optin_extras','state'=>$s,
            'buttons'=>[['label'=>'✅ Standard','action'=>'ar:standard'],['label'=>'🙏 + Dankeseite','action'=>'ty:yes']]]; }
        if ($a === 'ar:none') $s['ar_type'] = 'inline';
        if ($a === 'ty:yes') { $s['create_thankyou'] = true; return $this->preview($s); }
        if ($a === 'ty:no') { $s['create_thankyou'] = false; return $this->preview($s); }
        if (!empty($m) && str_contains($m,'<')) { $s['autoresponder_code'] = $m;
            return ['reply'=>"Code gespeichert! Dankeseite?",'phase'=>'optin_extras','state'=>$s,
                'buttons'=>[['label'=>'🙏 Ja','action'=>'ty:yes'],['label'=>'➡️ Ohne','action'=>'ty:no']]]; }
        if (!isset($s['create_thankyou'])) return ['reply'=>'Dankeseite?','phase'=>'optin_extras','state'=>$s,
            'buttons'=>[['label'=>'🙏 Ja','action'=>'ty:yes'],['label'=>'➡️ Nein','action'=>'ty:no']]];
        return $this->preview($s); }

    private function preview(array $s): array
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $t = ($s['page_type']??'') === 'optin' ? 'Opt-in' : 'Salespage';
        $f = array_filter([!empty($s['countdown'])?'⏰ Countdown':null, !empty($s['scarcity'])?'🔒 Scarcity':null,
            !empty($s['exit_popup'])?'🚪 Exit-Popup':null, !empty($s['animations'])?'✨ Animationen':null,
            !empty($s['video'])?'🎬 Video':null, !empty($s['want_cover'])?'📦 Cover':null,
            !empty($s['create_thankyou'])?'🙏 Dankeseite':null, !empty($s['rag_context'])?'📚 RAG':null]);
        $totalCredits = $this->calcTotalCredits($s, $wid);
        $balance = $this->credits->getWebappBalance($wid);

        $msg = "📋 **Zusammenfassung:**\n\n📌 {$t} | 💡 {$s['topic']} | 👥 {$s['audience']}\n🎨 {$s['primary_color']} | 📐 {$s['font']}\n🔧 ".(implode(' • ',$f)?:'Keine')."\n";
        if (!empty($s['headline'])) $msg .= "📝 {$s['headline']}\n";
        if (!empty($s['mockup_url'])) $msg .= "📦 3D Mockup: ✅\n";
        $msg .= "\n💰 **{$totalCredits} Credits** | Guthaben: {$balance}";

        if ($balance < $totalCredits) {
            $msg .= "\n\n⚠️ **Nicht genug Credits!**";
            return ['reply'=>$msg,'phase'=>'preview','state'=>$s,'credits'=>$totalCredits,'balance'=>$balance,'credits_sufficient'=>false,
                'buttons'=>[['label'=>'💳 Credits aufladen','action'=>'buy_credits'],['label'=>'✏️ Aendern','action'=>'edit']]];
        }
        return ['reply'=>$msg."\n\n**Alles korrekt?**",'phase'=>'preview','state'=>$s,'credits'=>$totalCredits,'balance'=>$balance,'credits_sufficient'=>true,
            'buttons'=>[['label'=>"🚀 Erstellen ({$totalCredits} Credits)",'action'=>'go','primary'=>true],['label'=>'✏️ Aendern','action'=>'edit']]];
    }

    private function phPreview(?string $a, array $s, int $wid): array {
        if ($a === 'go') {
            $tc = $this->calcTotalCredits($s, $wid); $bal = $this->credits->getWebappBalance($wid);
            if ($bal < $tc) return ['reply'=>"⚠️ Credits reichen nicht! ({$tc} noetig, {$bal} vorhanden)",'phase'=>'preview','state'=>$s,
                'buttons'=>[['label'=>'💳 Aufladen','action'=>'buy_credits']]];
            return ['reply'=>'Deine Landing Page wird erstellt... 🚀','phase'=>'creating','state'=>$s,'trigger_create'=>true];
        }
        if ($a === 'buy_credits') return ['reply'=>"💳 Credits aufladen, dann zurueckkommen.",'phase'=>'preview','state'=>$s,
            'buttons'=>[['label'=>'🔄 Pruefen','action'=>'refresh_preview'],['label'=>'✏️ Aendern','action'=>'edit']],'open_credits_page'=>true];
        if ($a === 'refresh_preview') return $this->preview($s);
        if ($a === 'edit') return $this->askContent($s);
        return $this->preview($s); }

    // ═══ HELPERS ═══

    private function generate3dMockup(array $s, int $wid): ?string {
        try {
            $apiKey = IntegrationKeyHelper::getKey('fal_ai', $wid);
            if (!$apiKey) return null;
            $fal = new FalAiService($apiKey);
            $prompt = "Professional 3D product box mockup for: \"{$s['topic']}\". Primary color: {$s['primary_color']}. Photorealistic, studio lighting, no text, glossy.";
            $result = $fal->generateImage($prompt, ['model'=>'fal-ai/flux/dev','size'=>'square','count'=>1]);
            return ($result['success'] && !empty($result['data']['images'][0]['url'])) ? $result['data']['images'][0]['url'] : null;
        } catch (\Throwable $e) { error_log("3D Mockup error: " . $e->getMessage()); return null; }
    }

    private function hasRagContent(int $wid): bool {
        if (!$this->rag) return false;
        try { return ($this->rag->getStats($wid)['total_sources'] ?? 0) > 0; } catch (\Throwable $e) { return false; } }

    private function getRagContext(int $wid, string $query): string {
        if (!$this->rag) return '';
        try { $chunks = $this->rag->retrieve($wid, $query); return empty($chunks) ? '' : $this->rag->buildContextBlock($chunks); }
        catch (\Throwable $e) { return ''; } }

    private function extractStyleFromUrl(string $url, int $w): string {
        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_USERAGENT=>'Mozilla/5.0']);
            $html = curl_exec($ch); curl_close($ch);
            if (!$html) return '';
            $excerpt = mb_substr(strip_tags($html), 0, 2000);
            $r = $this->ai->chat('Analysiere diese Webseite. NUR JSON: {"colors":["#hex"],"fonts":["name"],"tone":"beschreibung","layout":"beschreibung"}',
                [['role'=>'user','content'=>"HTML-Auszug:\n{$excerpt}"]], '', $w, 0.5, 300);
            return $r['content'] ?? '';
        } catch (\Throwable $e) { return ''; } }

    private function learnStyle(int $wid, array $s): void {
        if (!$this->rag) return;
        try {
            $prefs = "Stil-Praeferenzen (auto): P={$s['primary_color']}, BG={$s['bg_color']}, T={$s['text_color']}, Font={$s['font']}, Template={$s['template']}, Thema={$s['topic']}, Zielgruppe={$s['audience']}";
            $existing = $this->db->queryOne("SELECT id FROM knowledge_sources WHERE webapp_id = ? AND source_type = 'style_pref' AND status = 'active' LIMIT 1", [$wid]);
            if ($existing) $this->rag->deleteSource($wid, $existing->id);
            $this->rag->ingestText($wid, 'Landing Page Stil-Praeferenzen (auto)', $prefs);
        } catch (\Throwable $e) { error_log("learnStyle error: " . $e->getMessage()); } }

    private function suggest(int $w, string $topic): array {
        try {
            $r = $this->ai->chat('Antworte NUR mit einem JSON-Array aus kurzen Strings. Keine Objekte.',
                [['role'=>'user','content'=>"Nenne 4 Zielgruppen fuer: \"{$topic}\". NUR JSON-Array: [\"...\",\"...\"]"]], '', $w, 0.9, 200);
            $x = $this->prompt->parseJson($r['content'] ?? '');
            if (!is_array($x)) return ['Coaches','Selbststaendige','Unternehmer','Einsteiger'];
            $flat = [];
            foreach (array_slice($x, 0, 4) as $item) {
                if (is_string($item)) { $flat[] = $item; continue; }
                if (is_array($item)) { foreach ($item as $v) { if (is_string($v) && mb_strlen($v) <= 40) { $flat[] = $v; break; } } }
            }
            return count($flat) > 0 ? $flat : ['Coaches','Selbststaendige','Unternehmer','Einsteiger'];
        } catch (\Throwable $e) { return ['Coaches','Selbststaendige','Unternehmer','Einsteiger']; }
    }

    private function ins(string $t, array $d): int { $c=array_keys($d); return $this->db->insert("INSERT INTO {$t} (".implode(',',$c).") VALUES (".implode(',',array_fill(0,count($c),'?')).")", array_values($d)); }
    private function slug(string $t): string { $s=preg_replace('/[^a-z0-9\-]/','-',strtolower(trim($t))); return substr(preg_replace('/-+/','-',trim($s,'-')),0,100).'-'.substr(uniqid(),-5); }
}
