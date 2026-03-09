<?php
/**
 * glulando.de — Landing Page Wizard Controller v6.0
 * NEU: headlines-Phase mit 3 Varianten (Pre-Headline + Headline + Subheadline)
 * NEU: Verbesserter genHtml-Prompt für professionelle Seiten
 * 
 * Phasen: type→topic→audience→reference→colors→style→video→images→content→headlines→trust→conversion→optin_extras→preview
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\FalAiService;
use Glulando\Services\IntegrationKeyHelper;
use Glulando\Services\RagService;

class LandingPageWizardController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;
    private ?RagService $rag = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
        try { $this->rag = new RagService(); } catch (\Throwable $e) {}
    }

    private function calcTotalCredits(array $s, int $wid): int
    {
        $total = $this->credits->getCost('landing_wizard', $wid);
        if (!empty($s['create_thankyou'])) {
            $total += $this->credits->getCost('landing_wizard_thankyou', $wid);
        }
        if (!empty($s['mockup_url']) && !empty($s['mockup_generated'])) {
        } elseif (!empty($s['want_cover']) && $s['want_cover'] === '3d_box' && empty($s['mockup_url'])) {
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
        if ($balance < $totalCredits) {
            Response::error("Nicht genug Credits. Benoetigt: {$totalCredits}, vorhanden: {$balance}. Bitte Credits aufladen.", 402);
            return;
        }

        $isOptin = ($s['page_type'] ?? '') === 'optin';

        if (!empty($s['want_cover']) && $s['want_cover'] === '3d_box' && empty($s['mockup_url'])) {
            $mockup = $this->generate3dMockup($s, $wid);
            if ($mockup) {
                $s['mockup_url'] = $mockup;
                $this->credits->deductWebapp($wid, 'landing_wizard_3d_mockup', "3D Mockup: {$s['topic']}");
            }
        }

        $html = $this->genHtml($s, $wid);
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

        $wizardCost = $this->credits->getCost('landing_wizard', $wid);
        $this->credits->deductWebapp($wid, 'landing_wizard', "Landing Page: {$s['topic']}");
        $creditsUsed = $wizardCost;

        $this->learnStyle($wid, $s);

        $res = ['page_id'=>$pid, 'slug'=>$slug, 'credits_used'=>$creditsUsed];

        if ($isOptin && !empty($s['create_thankyou'])) {
            $tyH = $this->genTy($s, $wid); $tyS = $slug.'-danke';
            $tyId = $this->ins('landing_pages', [
                'webapp_id'=>$wid, 'title'=>$s['topic'].' — Danke', 'slug'=>$tyS,
                'page_type'=>'thankyou', 'headline'=>'Vielen Dank!',
                'subheadline'=>'Deine Anmeldung war erfolgreich.', 'body_html'=>$tyH,
                'template'=>$s['template']??'modern', 'primary_color'=>$s['primary_color']??'#1E40AF',
                'background_color'=>$s['bg_color']??'#FFF', 'text_color'=>$s['text_color']??'#111',
                'font_family'=>$s['font']??'Inter', 'status'=>'published', 'is_public'=>1, 'created_by'=>$uid,
            ]);
            $this->db->execute("UPDATE landing_pages SET optin_redirect_url=? WHERE id=?", ["/p/{$tyS}", $pid]);
            $tyCost = $this->credits->getCost('landing_wizard_thankyou', $wid);
            $this->credits->deductWebapp($wid, 'landing_wizard_thankyou', "Dankeseite: {$s['topic']}");
            $res['thankyou_id'] = $tyId; $res['thankyou_slug'] = $tyS;
            $creditsUsed += $tyCost;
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
        return ['reply'=>"Super Wahl! ✅\n\nErzaehl mir: **Was genau bietest du an?** Beschreib dein Produkt oder Angebot so, wie du es einem Freund erklaeren wuerdest.",'phase'=>'topic','state'=>$s]; }

    private function phTopic(string $m, ?string $a, array $s, int $w): array {
        if ($a && str_starts_with($a,'select:')) $m = substr($a,7);
        if (!$m) return ['reply'=>'Beschreib dein Angebot — ganz locker!','phase'=>'topic','state'=>$s];
        $s['topic'] = $m;
        $aud = $this->suggest($w, $m);
        return ['reply'=>"**{$m}** — klingt spannend! 🎯\n\nFuer wen ist das? Je genauer, desto besser.",'phase'=>'audience','state'=>$s,'options'=>$aud]; }

    private function phAudience(string $m, ?string $a, array $s, int $w): array {
        if ($a && str_starts_with($a,'select:')) $m = substr($a,7);
        if (!$m) return ['reply'=>'Wer ist deine Zielgruppe?','phase'=>'audience','state'=>$s];
        $s['audience'] = $m;
        $hasRag = $this->hasRagContent($w);
        if ($hasRag) {
            return ['reply'=>"**{$m}** — perfekt! 👥\n\nIch habe Inhalte in deiner **Wissensdatenbank** gefunden! Soll ich Texte, Stil und Tonalitaet daraus uebernehmen?\n\nOder hast du eine **Referenz-Webseite** deren Stil dir gefaellt?",'phase'=>'reference','state'=>$s,
                'buttons'=>[['label'=>'📚 Wissensdatenbank nutzen','action'=>'ref:rag','primary'=>true],['label'=>'🌐 Referenz-URL angeben','action'=>'ref:url'],['label'=>'➡️ Ohne Referenz','action'=>'ref:skip']]];
        }
        return ['reply'=>"**{$m}** — perfekt! 👥\n\nHast du eine **Referenz-Webseite** oder einen Stil der dir gefaellt?",'phase'=>'reference','state'=>$s,
            'buttons'=>[['label'=>'🌐 Referenz-URL angeben','action'=>'ref:url'],['label'=>'➡️ Direkt weiter','action'=>'ref:skip']]]; }

    private function phReference(string $m, ?string $a, array $s, int $w): array {
        if ($a === 'ref:rag') {
            $ragCtx = $this->getRagContext($w, "Landing Page Stil Design Farben Tonalitaet {$s['topic']}");
            $s['rag_context'] = $ragCtx;
            $ragInfo = !empty($ragCtx) ? "Relevante Inhalte gefunden — Stil und Tonalitaet werden uebernommen! 📚" : "Keine passenden Inhalte gefunden — mache trotzdem weiter.";
            $colors = $this->suggestColors($w, $s); $s['suggested_colors'] = $colors;
            return $this->showColorSuggestion($s, $colors, $ragInfo);
        }
        if ($a === 'ref:url') return ['reply'=>'Gib die URL der Seite ein, deren Stil dir gefaellt:','phase'=>'reference','state'=>$s];
        if ($a === 'ref:skip') { $colors = $this->suggestColors($w, $s); $s['suggested_colors'] = $colors; return $this->showColorSuggestion($s, $colors, ''); }
        if (!empty($m) && filter_var($m, FILTER_VALIDATE_URL)) {
            $s['reference_url'] = $m;
            $styleCtx = $this->extractStyleFromUrl($m, $w);
            if ($styleCtx) $s['style_reference'] = $styleCtx;
            $colors = $this->suggestColors($w, $s); $s['suggested_colors'] = $colors;
            return $this->showColorSuggestion($s, $colors, "Referenz-Seite analysiert! ✅");
        }
        if (!empty($m)) $s['style_description'] = $m;
        $colors = $this->suggestColors($w, $s); $s['suggested_colors'] = $colors;
        return $this->showColorSuggestion($s, $colors, ''); }

    private function showColorSuggestion(array $s, array $colors, string $extra): array {
        $msg = ($extra ? "{$extra}\n\n" : "") . "🎨 Primary: **{$colors['primary']}**\n🖼 Hintergrund: **{$colors['bg']}**\n✏️ Text: **{$colors['text']}**\n📐 Font: **{$colors['font']}**";
        return ['reply'=>$msg,'phase'=>'colors','state'=>$s,
            'buttons'=>[['label'=>'✅ KI-Vorschlag nehmen','action'=>'colors:accept','primary'=>true],['label'=>'🎨 Selbst waehlen','action'=>'colors:custom']]]; }

    private function phColors(string $m, ?string $a, array $s): array {
        if ($a === 'colors:accept' && !empty($s['suggested_colors'])) {
            $c = $s['suggested_colors'];
            $s['primary_color']=$c['primary']; $s['bg_color']=$c['bg'];
            $s['text_color']=$c['text']; $s['font']=$c['font']; $s['template']=$c['template']??'modern';
            return $this->askStyle($s);
        }
        if ($a === 'colors:custom') return ['reply'=>"Waehle deinen Stil:",'phase'=>'style','state'=>$s,
            'buttons'=>[['label'=>'🌙 Dark & Modern','action'=>'style:dark'],['label'=>'☀️ Hell & Clean','action'=>'style:light'],
                ['label'=>'🔥 Bold & Energetic','action'=>'style:bold'],['label'=>'🍃 Soft & Natuerlich','action'=>'style:soft']]];
        return ['reply'=>'Farben nehmen oder selbst waehlen?','phase'=>'colors','state'=>$s,
            'buttons'=>[['label'=>'✅ KI-Vorschlag','action'=>'colors:accept'],['label'=>'🎨 Selbst','action'=>'colors:custom']]]; }

    private function askStyle(array $s): array {
        return ['reply'=>"Farben stehen! 🎨\n\nMoechtest du **Scroll-Animationen**?",'phase'=>'style','state'=>$s,
            'buttons'=>[['label'=>'✨ Mit Animationen','action'=>'anim:yes'],['label'=>'➡️ Ohne','action'=>'anim:no']]]; }

    private function phStyle(?string $a, array $s): array {
        $styles = ['dark'=>['#6366F1','#0F172A','#F1F5F9','Inter','modern'],'light'=>['#2563EB','#FFF','#1E293B','Inter','clean'],
            'bold'=>['#EF4444','#18181B','#FAFAFA','Poppins','bold'],'soft'=>['#059669','#F0FDF4','#1E293B','DM Sans','soft']];
        if ($a && str_starts_with($a,'style:')) {
            $k = substr($a,6); $v = $styles[$k] ?? $styles['light'];
            $s['primary_color']=$v[0]; $s['bg_color']=$v[1]; $s['text_color']=$v[2]; $s['font']=$v[3]; $s['template']=$v[4];
            return $this->askStyle($s); }
        if ($a === 'anim:yes') $s['animations'] = true;
        if ($a === 'anim:no') $s['animations'] = false;
        if (isset($s['animations'])) return $this->askVideo($s);
        return $this->askStyle($s); }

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
            $mockupCost = $this->credits->getCost('landing_wizard_3d_mockup', $wid);
            $balance = $this->credits->getWebappBalance($wid);
            if ($balance < $mockupCost) {
                return ['reply'=>"⚠️ **Nicht genug Credits** fuer die 3D Produktbox.\n\nBenoetigt: **{$mockupCost} Credits**, vorhanden: **{$balance} Credits**.",'phase'=>'images','state'=>$s,
                    'buttons'=>[['label'=>'🖼 KI-Bilder statt 3D','action'=>'img:ai'],['label'=>'➡️ Ohne Bilder','action'=>'img:none']]];
            }
            $mockupUrl = $this->generate3dMockup($s, $wid);
            if ($mockupUrl) {
                $this->credits->deductWebapp($wid, 'landing_wizard_3d_mockup', "3D Mockup: {$s['topic']}");
                $s['mockup_url'] = $mockupUrl; $s['mockup_generated'] = true; $s['want_cover'] = '3d_box';
                $newBalance = $this->credits->getWebappBalance($wid);
                return ['reply'=>"📦 **3D Produktbox generiert!** ({$mockupCost} Credits)\n\nGuthaben: {$newBalance} Credits\n\nGefaellt dir das Ergebnis?",'phase'=>'images','state'=>$s,
                    'mockup_preview'=>$mockupUrl,
                    'buttons'=>[['label'=>'✅ Passt perfekt!','action'=>'img:mockup_ok','primary'=>true],['label'=>'🔄 Nochmal generieren','action'=>'img:cover'],['label'=>'➡️ Ohne Mockup','action'=>'img:none']]];
            }
            $s['want_cover'] = '3d_box';
            return ['reply'=>"⚠️ Mockup-Generierung fehlgeschlagen. Ich erstelle eine **CSS 3D-Box**.",'phase'=>'images','state'=>$s,
                'buttons'=>[['label'=>'✅ Weiter','action'=>'img:mockup_ok'],['label'=>'🔄 Nochmal','action'=>'img:cover']]];
        }
        if ($a === 'img:mockup_ok') { return $this->askContent($s); }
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
        $st = $this->genStructure($s, $w); if ($st) $s = array_merge($s, $st);
        // Headline-Varianten anzeigen
        $v = $s['headline_variants'] ?? [];
        if (count($v) >= 2) {
            $msg = "💡 **Headline-Vorschlaege:**\n\n";
            foreach ($v as $i => $h) {
                $pre = $h['pre'] ?? '';
                $hl = $h['headline'] ?? '';
                $sub = $h['sub'] ?? '';
                $msg .= "**Option " . ($i + 1) . ":**\n";
                if ($pre) $msg .= "_{$pre}_\n";
                $msg .= "**{$hl}**\n";
                if ($sub) $msg .= "{$sub}\n";
                $msg .= "\n";
            }
            $msg .= "Welche Headline gefaellt dir? Oder schreib deine eigene!";
            $btns = [];
            foreach ($v as $i => $h) {
                $short = mb_substr($h['headline'] ?? '', 0, 30);
                $btns[] = ['label' => "✅ Option " . ($i + 1), 'action' => "hl:{$i}"];
            }
            $btns[] = ['label' => '✏️ Eigene Headline', 'action' => 'hl:custom'];
            return ['reply' => $msg, 'phase' => 'headlines', 'state' => $s, 'buttons' => $btns];
        }
        // Fallback: keine Varianten, direkt weiter
        return $this->afterHeadline($s);
    }

    private function phHeadlines(string $m, ?string $a, array $s, int $w): array {
        if ($a && str_starts_with($a, 'hl:')) {
            $idx = substr($a, 3);
            if ($idx === 'custom') {
                $s['awaiting_custom_hl'] = true;
                return ['reply' => "✏️ Schreib deine **Headline** — ich erstelle Pre-Headline und Subheadline automatisch dazu:", 'phase' => 'headlines', 'state' => $s];
            }
            $v = $s['headline_variants'][(int)$idx] ?? null;
            if ($v) {
                $s['pre_headline'] = $v['pre'] ?? '';
                $s['headline'] = $v['headline'] ?? $s['headline'] ?? '';
                $s['subheadline'] = $v['sub'] ?? $s['subheadline'] ?? '';
            }
            return $this->afterHeadline($s);
        }
        if (!empty($s['awaiting_custom_hl']) && $m) {
            unset($s['awaiting_custom_hl']);
            $s['headline'] = $m;
            try {
                $r = $this->ai->chat('Conversion-Copywriter. NUR JSON: {"pre":"kurze Pre-Headline (5-8 Woerter)","sub":"Subheadline (1 Satz, Nutzenversprechen)"}',
                    [['role'=>'user','content'=>"Headline: \"{$m}\"\nThema: {$s['topic']}\nZielgruppe: {$s['audience']}\nTyp: {$s['page_type']}"]], '', $w, 0.8, 200);
                $p = $this->pj($r['content'] ?? '');
                if ($p) { $s['pre_headline'] = $p['pre'] ?? ''; $s['subheadline'] = $p['sub'] ?? ''; }
            } catch (\Throwable $e) {}
            return $this->afterHeadline($s);
        }
        return ['reply' => 'Waehle eine Option oder schreib deine eigene Headline:', 'phase' => 'headlines', 'state' => $s];
    }

    private function afterHeadline(array $s): array {
        $msg = "Headline steht! ✅\n\n";
        if (!empty($s['pre_headline'])) $msg .= "_{$s['pre_headline']}_\n";
        $msg .= "**{$s['headline']}**\n";
        if (!empty($s['subheadline'])) $msg .= "{$s['subheadline']}\n";
        $msg .= "\n**Social Proof:**\n• Testimonials?\n• Bekannt aus...?\n• Zahlen?";
        return ['reply' => $msg, 'phase' => 'trust', 'state' => $s,
            'buttons' => [['label' => '⏩ KI generiert', 'action' => 'auto'], ['label' => '➡️ Skip', 'action' => 'skip']]];
    }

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
        if (($s['page_type']??'') === 'optin') return ['reply'=>"**Formular-Einbindung:**\n\nHast du einen **Autoresponder Embed-Code**?",
            'phase'=>'optin_extras','state'=>$s, 'buttons'=>[['label'=>'📋 Inline-Formular','action'=>'ar:inline'],['label'=>'💬 Als Popup','action'=>'ar:popup'],['label'=>'➡️ Standard','action'=>'ar:none']]];
        return $this->preview($s); }

    private function phOptin(string $m, ?string $a, array $s): array {
        if ($a === 'ar:inline') { $s['ar_type'] = 'inline'; return ['reply'=>'Paste Autoresponder Embed-Code oder drueck weiter:','phase'=>'optin_extras','state'=>$s,
            'buttons'=>[['label'=>'✅ Standard-Formular','action'=>'ar:standard'],['label'=>'🙏 + Dankeseite','action'=>'ty:yes']]]; }
        if ($a === 'ar:popup') { $s['ar_type'] = 'popup'; return ['reply'=>'Paste Popup Embed-Code:','phase'=>'optin_extras','state'=>$s,
            'buttons'=>[['label'=>'✅ Standard','action'=>'ar:standard'],['label'=>'🙏 + Dankeseite','action'=>'ty:yes']]]; }
        if ($a === 'ar:none') $s['ar_type'] = 'inline';
        if ($a === 'ar:standard') { /* weiter */ }
        if ($a === 'ty:yes') { $s['create_thankyou'] = true; return $this->preview($s); }
        if ($a === 'ty:no') { $s['create_thankyou'] = false; return $this->preview($s); }
        if (!empty($m) && str_contains($m,'<')) { $s['autoresponder_code'] = $m;
            return ['reply'=>"Code gespeichert! ✅ Dankeseite erstellen?",'phase'=>'optin_extras','state'=>$s,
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
        $hasEnough = $balance >= $totalCredits;

        $msg = "📋 **Zusammenfassung:**\n\n📌 Typ: {$t}\n💡 Thema: {$s['topic']}\n👥 Zielgruppe: {$s['audience']}\n🎨 Primary: {$s['primary_color']}\n📐 Font: {$s['font']}\n🔧 Features: ".(implode(' • ',$f)?:'Keine')."\n";
        if (!empty($s['pre_headline'])) $msg .= "📝 Pre-Headline: {$s['pre_headline']}\n";
        if (!empty($s['headline'])) $msg .= "📝 Headline: {$s['headline']}\n";
        if (!empty($s['subheadline'])) $msg .= "📝 Subheadline: {$s['subheadline']}\n";
        if (!empty($s['mockup_url'])) $msg .= "📦 3D Mockup: ✅ generiert\n";
        if (!empty($s['rag_context'])) $msg .= "\n📚 **Wissensdatenbank wird fuer Texte & Stil genutzt**\n";

        $msg .= "\n💰 **Kosten: {$totalCredits} Credits**\n💳 Guthaben: {$balance} Credits";

        if (!$hasEnough) {
            $deficit = $totalCredits - $balance;
            $msg .= "\n\n⚠️ **Nicht genug Credits!** Dir fehlen noch **{$deficit} Credits**.";
            return ['reply'=>$msg,'phase'=>'preview','state'=>$s,'credits'=>$totalCredits,'balance'=>$balance,'credits_sufficient'=>false,
                'buttons'=>[['label'=>'💳 Credits aufladen','action'=>'buy_credits'],['label'=>'✏️ Aendern','action'=>'edit']]];
        }

        $msg .= "\n\n**Alles korrekt?**";
        return ['reply'=>$msg,'phase'=>'preview','state'=>$s,'credits'=>$totalCredits,'balance'=>$balance,'credits_sufficient'=>true,
            'buttons'=>[['label'=>"🚀 Erstellen ({$totalCredits} Credits)",'action'=>'go','primary'=>true],['label'=>'✏️ Aendern','action'=>'edit']]];
    }

    private function phPreview(?string $a, array $s, int $wid): array {
        if ($a === 'go') {
            $totalCredits = $this->calcTotalCredits($s, $wid);
            $balance = $this->credits->getWebappBalance($wid);
            if ($balance < $totalCredits) {
                return ['reply'=>"⚠️ **Credits reichen nicht mehr!** Benoetigt: {$totalCredits}, vorhanden: {$balance}.",'phase'=>'preview','state'=>$s,
                    'buttons'=>[['label'=>'💳 Credits aufladen','action'=>'buy_credits']]];
            }
            return ['reply'=>'Deine Landing Page wird erstellt... 🚀','phase'=>'creating','state'=>$s,'trigger_create'=>true];
        }
        if ($a === 'buy_credits') {
            return ['reply'=>"💳 Gehe zu **Credits kaufen**, lade auf und komm zurueck.\n\nDein Fortschritt bleibt gespeichert! ✅",'phase'=>'preview','state'=>$s,
                'buttons'=>[['label'=>'🔄 Credits pruefen','action'=>'refresh_preview'],['label'=>'✏️ Aendern','action'=>'edit']],
                'open_credits_page'=>true];
        }
        if ($a === 'refresh_preview') return $this->preview($s);
        if ($a === 'edit') return $this->askContent($s);
        return $this->preview($s);
    }

    private function generate3dMockup(array $s, int $wid): ?string
    {
        try {
            $apiKey = IntegrationKeyHelper::getKey('fal_ai', $wid);
            if (!$apiKey) { error_log("LandingWizard: fal.ai key missing for webapp {$wid}"); return null; }
            $fal = new FalAiService($apiKey);
            $topic = $s['topic'] ?? 'Digital Product';
            $color = $s['primary_color'] ?? '#2563EB';
            $prompt = "Professional 3D product box mockup for digital product: \"{$topic}\". "
                . "Modern software box / ebook mockup, floating at slight angle with soft shadow. "
                . "Primary color: {$color}, clean gradient background, premium look. "
                . "Photorealistic 3D rendering, studio lighting, no text on box, glossy finish.";
            $result = $fal->generateImage($prompt, ['model'=>'fal-ai/flux/dev','size'=>'square','count'=>1]);
            if ($result['success'] && !empty($result['data']['images'][0]['url'])) return $result['data']['images'][0]['url'];
            error_log("LandingWizard 3D Mockup: " . ($result['error'] ?? 'no image')); return null;
        } catch (\Throwable $e) { error_log("LandingWizard 3D Mockup error: " . $e->getMessage()); return null; }
    }

    // ═══ RAG ═══

    private function hasRagContent(int $wid): bool {
        if (!$this->rag) return false;
        try { $stats = $this->rag->getStats($wid); return ($stats['total_sources'] ?? 0) > 0; }
        catch (\Throwable $e) { return false; } }

    private function getRagContext(int $wid, string $query): string {
        if (!$this->rag) return '';
        try { $chunks = $this->rag->retrieve($wid, $query); if (empty($chunks)) return ''; return $this->rag->buildContextBlock($chunks); }
        catch (\Throwable $e) { return ''; } }

    private function extractStyleFromUrl(string $url, int $wid): string {
        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_USERAGENT=>'Mozilla/5.0']);
            $html = curl_exec($ch); curl_close($ch);
            if (!$html) return '';
            $excerpt = mb_substr(strip_tags($html), 0, 2000);
            $r = $this->ai->chat('Analysiere diese Webseite. NUR JSON: {"colors":["#hex"],"fonts":["name"],"tone":"beschreibung","layout":"beschreibung"}',
                [['role'=>'user','content'=>"HTML-Auszug:\n{$excerpt}"]], '', $wid, 0.5, 300);
            return $r['content'] ?? '';
        } catch (\Throwable $e) { return ''; } }

    private function learnStyle(int $wid, array $s): void {
        if (!$this->rag) return;
        try {
            $prefs = "Stil-Praeferenzen (auto):\nFarben: P={$s['primary_color']}, BG={$s['bg_color']}, T={$s['text_color']}\nFont: {$s['font']}\nTemplate: {$s['template']}\nAnimationen: " . (!empty($s['animations']) ? 'ja' : 'nein') . "\nThema: {$s['topic']}\nZielgruppe: {$s['audience']}";
            $existing = $this->db->queryOne("SELECT id FROM knowledge_sources WHERE webapp_id = ? AND source_type = 'style_pref' AND status = 'active' LIMIT 1", [$wid]);
            if ($existing) $this->rag->deleteSource($wid, $existing->id);
            $this->rag->ingestText($wid, 'Landing Page Stil-Praeferenzen (auto)', $prefs);
        } catch (\Throwable $e) { error_log("learnStyle error: " . $e->getMessage()); } }

    // ═══ GENERATORS ═══

    private function suggestColors(int $w, array $s): array {
        $ragHint = '';
        if (!empty($s['rag_context'])) $ragHint = "\n\nKontext:\n{$s['rag_context']}";
        if (!empty($s['style_reference'])) $ragHint .= "\n\nReferenz:\n{$s['style_reference']}";
        try { $r = $this->ai->chat('NUR JSON: {"primary":"#hex","bg":"#hex","text":"#hex","font":"FontName","template":"modern"}.',
            [['role'=>'user','content'=>"Thema: \"{$s['topic']}\", Zielgruppe: {$s['audience']}, Typ: {$s['page_type']}{$ragHint}."]], '', $w, 0.8, 200);
            $p = $this->pj($r['content']??''); if ($p && !empty($p['primary'])) return $p;
        } catch (\Throwable $e) {}
        return ['primary'=>'#2563EB','bg'=>'#FFFFFF','text'=>'#1E293B','font'=>'Inter','template'=>'modern']; }

    private function genStructure(array $s, int $w): ?array {
        $ragCtx = !empty($s['rag_context']) ? $s['rag_context'] : $this->getRagContext($w, "{$s['topic']} {$s['audience']} Angebot Vorteile");
        $p = "Textstruktur fuer {$s['page_type']}. Thema: \"{$s['topic']}\", Zielgruppe: {$s['audience']}, Input: {$s['content_input']}.\n{$ragCtx}\n"
            . "JSON mit GENAU diesem Format:\n"
            . "{\"pre_headline\":\"Kurzer Teaser (5-8 Woerter, z.B. 'Fuer alle die endlich...')\","
            . "\"headline\":\"Starke Hauptheadline\","
            . "\"subheadline\":\"Nutzenversprechen in einem Satz\","
            . "\"headline_variants\":["
            . "{\"pre\":\"Pre-Headline Variante 1\",\"headline\":\"Headline Variante 1\",\"sub\":\"Subheadline 1\"},"
            . "{\"pre\":\"Pre-Headline Variante 2\",\"headline\":\"Headline Variante 2\",\"sub\":\"Subheadline 2\"},"
            . "{\"pre\":\"Pre-Headline Variante 3\",\"headline\":\"Headline Variante 3\",\"sub\":\"Subheadline 3\"}"
            . "],\"benefits\":[\"...\"],\"pain_points\":[\"...\"],\"transformation\":\"...\",\"cta_text\":\"...\",\"optin_headline\":\"...\",\"optin_button\":\"...\"}";
        try { $r = $this->ai->chat('Conversion-Copywriter. NUR JSON. Deutsch. Jede Headline-Variante hat einen anderen Ansatz: emotional, nutzenorientiert, neugierig-machend.',
            [['role'=>'user','content'=>$p]], '', $w, 0.9, 1200);
            return $this->pj($r['content']??'');
        } catch (\Throwable $e) { return ['headline'=>$s['topic'],'subheadline'=>'','benefits'=>['Schnell','Einfach','Effektiv'],'cta_text'=>'Jetzt starten',
            'headline_variants'=>[['pre'=>'Endlich verfuegbar','headline'=>$s['topic'],'sub'=>'Starte jetzt durch'],['pre'=>'Neu','headline'=>$s['topic'],'sub'=>'Dein Weg zum Erfolg'],['pre'=>'Exklusiv','headline'=>$s['topic'],'sub'=>'Jetzt entdecken']]]; } }

    private function genHtml(array $s, int $w): string {
        $j = json_encode($s, JSON_UNESCAPED_UNICODE);
        $isO = ($s['page_type']??'') === 'optin';
        $pre = $s['pre_headline'] ?? '';
        $hl = $s['headline'] ?? $s['topic'] ?? '';
        $sub = $s['subheadline'] ?? '';
        $benefits = $s['benefits'] ?? [];
        $pains = $s['pain_points'] ?? [];
        $transform = $s['transformation'] ?? '';
        $cta = $s['cta_text'] ?? ($isO ? 'Jetzt eintragen' : 'Jetzt sichern');
        $trust = $s['trust'] ?? '';
        $pri = $s['primary_color'] ?? '#2563EB';
        $bg = $s['bg_color'] ?? '#FFFFFF';
        $txt = $s['text_color'] ?? '#1E293B';
        $font = $s['font'] ?? 'Inter';

        $benefitsList = '';
        foreach ($benefits as $b) { $benefitsList .= "   - {$b}\n"; }
        $painsList = '';
        foreach ($pains as $p) { $painsList .= "   - {$p}\n"; }

        $extras = '';
        if (!empty($s['animations'])) $extras .= "- Scroll-Animationen: Jede Section mit fadeInUp via IntersectionObserver (threshold:0.15, translateY:30px→0)\n";
        if (!empty($s['video']) && $s['video'] !== 'generate_later') $extras .= "- Hero-Video einbetten: {$s['video']} (responsive 16:9 iframe, border-radius:16px, box-shadow)\n";
        if (!empty($s['countdown'])) $extras .= "- Countdown-Timer: Animierter Timer in Hero oder vor CTA (24h, JS-basiert, zeigt HH:MM:SS)\n";
        if (!empty($s['scarcity'])) $extras .= "- Scarcity-Bar: Farbiger Balken unter Hero ('Nur noch X Plaetze frei!', pulsierender roter Dot)\n";
        if (!empty($s['exit_popup'])) $extras .= "- Exit-Intent Popup: Overlay bei mouseout/touchend mit letztem CTA + 10%-Rabatt Angebot\n";
        if (!empty($s['mockup_url'])) $extras .= "- 3D Produktbox: <img src=\"{$s['mockup_url']}\" style=\"max-width:320px;margin:0 auto;display:block;filter:drop-shadow(0 20px 40px rgba(0,0,0,.2))\" alt=\"Produkt\">\n";
        elseif (!empty($s['want_cover']) && $s['want_cover']==='3d_box') $extras .= "- CSS 3D-Produktbox erstellen (perspective, transform, gradient-Seiten)\n";
        if (!empty($s['ar_type']) && $s['ar_type']==='popup') $extras .= "- Opt-in als Popup-Modal statt inline\n";
        if (!empty($s['autoresponder_code'])) $extras .= "- Autoresponder Embed: {$s['autoresponder_code']}\n";
        if (!empty($s['custom_images'])) $extras .= "- Bilder einbauen: {$s['custom_images']}\n";

        $ragCtx = !empty($s['rag_context']) ? "\n\nKONTEXT AUS WISSENSDATENBANK — uebernimm Tonalitaet und Stil:\n{$s['rag_context']}\n" : '';
        $styleRef = !empty($s['style_reference']) ? "\nREFERENZ-STIL:\n{$s['style_reference']}\n" : '';

        $sectionGuide = $isO ? "Hero(Pre-Headline+Headline+Subheadline+Opt-in-Formular) → Problem(3 Pain Points) → Loesung(Was bekommt man?) → 3 Benefits(mit Icons/Emojis) → Social Proof(Testimonial oder Zahlen) → Finaler CTA(Opt-in wiederholen) → Footer"
            : "Hero(Pre-Headline+Headline+Subheadline+CTA) → Problem(Emotional, 3 Pain Points) → Loesung(Transformation, Vorher→Nachher) → Benefits(3-5, mit Icons) → Features/Module(Was ist enthalten?) → Social Proof(3 Testimonials, Sterne) → Garantie(Geld-zurueck Badge) → Preis/CTA(Preis-Box oder grosser Button) → FAQ(3-5 Fragen, Akkordeon) → Finaler CTA(Letzter Push) → Footer(Impressum/Datenschutz Links)";

        $p = <<<PROMPT
Erstelle eine KOMPLETTE, PROFESSIONELLE Landing Page als reines HTML mit inline <style> und <script>.

TEXTE (PFLICHT — verwende diese exakt):
- Pre-Headline: "{$pre}"
- Headline: "{$hl}"
- Subheadline: "{$sub}"
- Benefits:
{$benefitsList}
- Pain Points:
{$painsList}
- Transformation: "{$transform}"
- CTA-Text: "{$cta}"
- Trust/Social Proof: "{$trust}"

DESIGN-VORGABEN:
- Google Font @import: {$font}
- Primary: {$pri} | Background: {$bg} | Text: {$txt}
- Mobile-first responsive, max-width: 960px zentriert
- Professionelles Design mit viel Whitespace, grossen Abstaenden zwischen Sections
- Jede Section hat eigene Hintergrundfarbe (alternierend: hell/dunkel/Primary-tint)
- Buttons: Abgerundet (border-radius:12px), gross (padding:18px 40px), mit Hover-Effekt und box-shadow
- Headlines: Grosse font-sizes (clamp-basiert), font-weight:800
- Emojis oder SVG-Icons bei Benefits und Features

SECTION-REIHENFOLGE (ALLE Sections MUESSEN vorhanden sein):
{$sectionGuide}

EXTRAS:
{$extras}

QUALITAETS-REGELN:
- JEDE Section muss echten, sichtbaren Content haben — KEINE leeren Sections
- Mindestens 8 Sections mit substanziellem Inhalt
- Benefits als visuelles Grid (2 oder 3 Spalten auf Desktop, 1 auf Mobile)
- Testimonials mit Namen, Rolle, Sternebewertung (★★★★★), Zitat in Anfuehrungszeichen
- FAQ als klickbares Akkordeon (details/summary HTML)
- Footer mit Links: <a href="/p/impressum">Impressum</a> | <a href="/p/datenschutz">Datenschutz</a> | <a href="/p/agb">AGB</a>
- CTA-Buttons erscheinen mindestens 3x auf der Seite (Hero, Mitte, Ende)
- Insgesamt mindestens 800 Woerter sichtbarer Text
{$ragCtx}{$styleRef}

WICHTIG: Antworte NUR mit dem HTML-Code. Kein Markdown, keine Erklaerung. Der Output muss eine vollstaendige, sofort nutzbare Webseite sein.
PROMPT;

        try { $r = $this->ai->chat('Du bist ein Elite-Webdesigner und Conversion-Copywriter. Du erstellst Landing Pages in Agentur-Qualitaet. Jede Seite hat mindestens 8 vollstaendige Sections mit echtem Content. NIEMALS leere Sections oder Platzhalter.',
            [['role'=>'user','content'=>$p]], '', $w, 0.7, 8000);
            $h = $r['content']??''; $h = preg_replace('/^```(?:html)?\s*/m','',$h); return preg_replace('/\s*```$/m','',trim($h));
        } catch (\Throwable $e) { return '<div style="max-width:960px;margin:0 auto;padding:60px 20px;text-align:center"><h1>'.htmlspecialchars($s['topic']).'</h1><p>'.htmlspecialchars($s['subheadline']??'').'</p></div>'; } }

    private function genTy(array $s, int $w): string {
        try { $r = $this->ai->chat('HTML only.', [['role'=>'user','content'=>"Danke-Seite. Thema:{$s['topic']}, P={$s['primary_color']},BG={$s['bg_color']},T={$s['text_color']},F={$s['font']}. Checkmark, Danke. max640px. NUR HTML."]], '', $w, 0.7, 2000);
            $h = $r['content']??''; $h = preg_replace('/^```(?:html)?\s*/m','',$h); return preg_replace('/\s*```$/m','',trim($h));
        } catch (\Throwable $e) { return '<div style="text-align:center;padding:80px 20px"><h1>✅ Vielen Dank!</h1></div>'; } }

    // ═══ HELPERS ═══
    private function ins(string $t, array $d): int { $c=array_keys($d); return $this->db->insert("INSERT INTO {$t} (".implode(',',$c).") VALUES (".implode(',',array_fill(0,count($c),'?')).")", array_values($d)); }

    /**
     * Suggest options via AI — ALWAYS returns flat string array
     */
    private function suggest(int $w, string $topic): array {
        try {
            $prompt = "Nenne 4 Zielgruppen fuer das Angebot: \"{$topic}\".\n\nAntworte NUR mit einem JSON-Array aus 4 kurzen Strings.\nBeispiel: [\"Coaches\",\"Freelancer\",\"Studenten\",\"Unternehmer\"]\nKEINE Objekte, KEINE Beschreibungen, NUR kurze Labels.";
            $r = $this->ai->chat('Antworte NUR mit einem JSON-Array aus kurzen Strings. Keine Objekte.',
                [['role'=>'user','content'=>$prompt]], '', $w, 0.9, 200);
            $x = $this->pj($r['content'] ?? '');
            if (!is_array($x) || count($x) === 0) return ['Coaches','Selbststaendige','Unternehmer','Einsteiger'];
            $flat = [];
            foreach (array_slice($x, 0, 4) as $item) {
                if (is_string($item)) { $flat[] = $item; continue; }
                if (is_array($item)) {
                    foreach (['label','name','text','title','zielgruppe','kategorie','option'] as $k) {
                        if (!empty($item[$k]) && is_string($item[$k])) { $flat[] = $item[$k]; continue 2; }
                    }
                    foreach ($item as $v) {
                        if (is_string($v) && mb_strlen($v) <= 40) { $flat[] = $v; continue 2; }
                    }
                    foreach ($item as $v) {
                        if (is_string($v)) { $flat[] = mb_substr($v, 0, 35) . '...'; continue 2; }
                    }
                }
            }
            return count($flat) > 0 ? $flat : ['Coaches','Selbststaendige','Unternehmer','Einsteiger'];
        } catch (\Throwable $e) { return ['Coaches','Selbststaendige','Unternehmer','Einsteiger']; }
    }

    private function slug(string $t): string { $s=preg_replace('/[^a-z0-9\-]/','-',strtolower(trim($t))); return substr(preg_replace('/-+/','-',trim($s,'-')),0,100).'-'.substr(uniqid(),-5); }
    private function pj(string $c): ?array { $c=preg_replace('/^```(?:json)?\s*/m','',trim($c)); $c=preg_replace('/\s*```$/m','',$c); $p=json_decode($c,true); if(!$p&&preg_match('/[\[\{][\s\S]*[\]\}]/m',$c,$m)) $p=json_decode($m[0],true); return $p; }
}
