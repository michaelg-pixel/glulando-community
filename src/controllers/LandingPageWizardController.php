<?php
/**
 * glulando.de — Landing Page Wizard Controller v3.0
 * Professioneller KI-Coach mit Farbvorschlag, Cover, Bilder, Autoresponder-Typ, Credits
 * Phasen: type→topic→audience→colors→style→video→images→content→trust→conversion→optin_extras→preview
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class LandingPageWizardController
{
    private Database $db;
    private AiService $ai;
    private const CREDIT_COST = 5;

    public function __construct() { $this->db = Database::getInstance(); $this->ai = new AiService(); }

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
            'colors'       => $this->phColors($msg, $a, $s),
            'style'        => $this->phStyle($a, $s),
            'video'        => $this->phVideo($msg, $a, $s),
            'images'       => $this->phImages($msg, $a, $s),
            'content'      => $this->phContent($msg, $a, $s, $wid),
            'trust'        => $this->phTrust($msg, $a, $s),
            'conversion'   => $this->phConversion($msg, $a, $s),
            'optin_extras' => $this->phOptin($msg, $a, $s),
            'preview'      => $this->phPreview($a, $s),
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

        $isOptin = ($s['page_type'] ?? '') === 'optin';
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
            'status'=>'published', 'is_public'=>1, 'created_by'=>$uid,
        ]);
        $res = ['page_id'=>$pid, 'slug'=>$slug, 'credits_used'=>self::CREDIT_COST];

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
            $res['thankyou_id'] = $tyId; $res['thankyou_slug'] = $tyS;
            $res['credits_used'] += 2;
        }
        Response::success($res);
    }

    // ═══ PHASEN ═══

    private function greet(): array { return ['reply'=>"Hey! 🎨 Ich bin dein Landing Page Coach.\n\nIch begleite dich Schritt fuer Schritt zu einer professionellen, conversion-optimierten Seite — mit KI-generierten Texten, Designs, Bildern und allem was dazugehoert.\n\nWas moechtest du erstellen?",'phase'=>'type','state'=>[],
        'buttons'=>[['label'=>'📧 Opt-in (E-Mails sammeln)','action'=>'type:optin'],['label'=>'💰 Salespage (Verkaufen)','action'=>'type:salespage']]]; }

    private function phType(?string $a, array $s): array {
        if (!$a || !str_starts_with($a,'type:')) return $this->greet();
        $s['page_type'] = substr($a,5);
        return ['reply'=>"Super Wahl! ✅\n\nErzaehl mir jetzt: **Was genau bietest du an?**\n\nBeschreib dein Produkt, deinen Lead Magnet oder dein Angebot so, wie du es einem Freund erklaeren wuerdest. Je mehr Details, desto besser!",'phase'=>'topic','state'=>$s]; }

    private function phTopic(string $m, ?string $a, array $s, int $w): array {
        if ($a && str_starts_with($a,'select:')) $m = substr($a,7);
        if (!$m) return ['reply'=>'Beschreib dein Angebot — ganz locker!','phase'=>'topic','state'=>$s];
        $s['topic'] = $m;
        $aud = $this->suggest($w, "4 Zielgruppen fuer \"{$m}\". NUR JSON-Array.");
        return ['reply'=>"**{$m}** — klingt spannend! 🎯\n\nFuer wen ist das? Je genauer die Zielgruppe, desto besser kann die KI die Texte zuschneiden.",'phase'=>'audience','state'=>$s,'options'=>$aud]; }

    private function phAudience(string $m, ?string $a, array $s, int $w): array {
        if ($a && str_starts_with($a,'select:')) $m = substr($a,7);
        if (!$m) return ['reply'=>'Wer ist deine Zielgruppe?','phase'=>'audience','state'=>$s];
        $s['audience'] = $m;
        // KI schlaegt Farbschema vor
        $colors = $this->suggestColors($w, $s);
        $s['suggested_colors'] = $colors;
        return ['reply'=>"**{$m}** — perfekt! 👥\n\nJetzt zum Design. Die KI hat ein **Farbschema passend zu deinem Thema** vorgeschlagen:\n\n🎨 Primary: **{$colors['primary']}**\n🖼 Hintergrund: **{$colors['bg']}**\n✏️ Text: **{$colors['text']}**\n📐 Font: **{$colors['font']}**\n\nMoechtest du diesen Vorschlag nehmen oder selbst waehlen?",'phase'=>'colors','state'=>$s,
            'buttons'=>[['label'=>'✅ KI-Vorschlag nehmen','action'=>'colors:accept','primary'=>true],['label'=>'🎨 Selbst waehlen','action'=>'colors:custom']]]; }

    private function phColors(string $m, ?string $a, array $s): array {
        if ($a === 'colors:accept' && !empty($s['suggested_colors'])) {
            $c = $s['suggested_colors'];
            $s['primary_color'] = $c['primary']; $s['bg_color'] = $c['bg'];
            $s['text_color'] = $c['text']; $s['font'] = $c['font']; $s['template'] = $c['template'] ?? 'modern';
            return $this->askStyle($s);
        }
        if ($a === 'colors:custom') return ['reply'=>"Waehle deinen Stil:",'phase'=>'style','state'=>$s,
            'buttons'=>[['label'=>'🌙 Dark & Modern','action'=>'style:dark'],['label'=>'☀️ Hell & Clean','action'=>'style:light'],
                ['label'=>'🔥 Bold & Energetic','action'=>'style:bold'],['label'=>'🍃 Soft & Natuerlich','action'=>'style:soft']]];
        if (!empty($m)) { $s['custom_color_wish'] = $m; return $this->askStyle($s); }
        return ['reply'=>'Farben nehmen oder selbst waehlen?','phase'=>'colors','state'=>$s,
            'buttons'=>[['label'=>'✅ KI-Vorschlag','action'=>'colors:accept'],['label'=>'🎨 Selbst','action'=>'colors:custom']]]; }

    private function askStyle(array $s): array {
        return ['reply'=>"Farben stehen! 🎨\n\nMoechtest du **Scroll-Animationen**? Elemente faden elegant ein beim Scrollen.",'phase'=>'style','state'=>$s,
            'buttons'=>[['label'=>'✨ Mit Animationen','action'=>'anim:yes'],['label'=>'➡️ Ohne','action'=>'anim:no']]]; }

    private function phStyle(?string $a, array $s): array {
        $styles = ['dark'=>['#6366F1','#0F172A','#F1F5F9','Inter','modern'],'light'=>['#2563EB','#FFF','#1E293B','Inter','clean'],
            'bold'=>['#EF4444','#18181B','#FAFAFA','Poppins','bold'],'soft'=>['#059669','#F0FDF4','#1E293B','DM Sans','soft']];
        if ($a && str_starts_with($a,'style:')) {
            $k = substr($a,6); $v = $styles[$k] ?? $styles['light'];
            $s['primary_color']=$v[0]; $s['bg_color']=$v[1]; $s['text_color']=$v[2]; $s['font']=$v[3]; $s['template']=$v[4];
            return $this->askStyle($s);
        }
        if ($a === 'anim:yes') $s['animations'] = true;
        if ($a === 'anim:no') $s['animations'] = false;
        if (isset($s['animations'])) return $this->askVideo($s);
        return $this->askStyle($s); }

    private function askVideo(array $s): array {
        return ['reply'=>"Soll ein **Hero-Video** auf der Seite sein? Videos erhoehen die Conversion um bis zu 80%!",'phase'=>'video','state'=>$s,
            'buttons'=>[['label'=>'🎬 Video-Link einfuegen','action'=>'vid:link'],['label'=>'🤖 Spaeter per KI','action'=>'vid:later'],['label'=>'➡️ Ohne Video','action'=>'vid:none']]]; }

    private function phVideo(string $m, ?string $a, array $s): array {
        if ($a === 'vid:link') return ['reply'=>'Gib den Video-Link ein (YouTube, Vimeo, Bunny.net):','phase'=>'video','state'=>$s];
        if ($a === 'vid:later') { $s['video'] = 'generate_later'; return $this->askImages($s); }
        if ($a === 'vid:none') { $s['video'] = ''; return $this->askImages($s); }
        if ($m) { $s['video'] = $m; return $this->askImages($s); }
        return $this->askVideo($s); }

    private function askImages(array $s): array {
        return ['reply'=>"Moechtest du **Bilder oder ein Produktcover** auf der Seite?\n\nDie KI kann passende Bilder beschreiben, die spaeter generiert werden — oder du verlinkst eigene.",'phase'=>'images','state'=>$s,
            'buttons'=>[['label'=>'📦 3D Produktbox / Cover','action'=>'img:cover'],['label'=>'🖼 KI-Bilder generieren','action'=>'img:ai'],
                ['label'=>'🔗 Eigene Bilder verlinken','action'=>'img:own'],['label'=>'➡️ Ohne Bilder','action'=>'img:none']]]; }

    private function phImages(string $m, ?string $a, array $s): array {
        if ($a === 'img:cover') { $s['want_cover'] = '3d_box'; return $this->askContent($s); }
        if ($a === 'img:ai') { $s['want_cover'] = 'ai_images'; return $this->askContent($s); }
        if ($a === 'img:own') return ['reply'=>'Gib die URL(s) deiner Bilder ein (kommagetrennt):','phase'=>'images','state'=>$s];
        if ($a === 'img:none') { $s['want_cover'] = ''; return $this->askContent($s); }
        if ($m) { $s['custom_images'] = $m; return $this->askContent($s); }
        return $this->askImages($s); }

    private function askContent(array $s): array {
        return ['reply'=>"Jetzt zum Herzstück! 💎\n\n• **3-5 Vorteile** deines Angebots?\n• Welches **Problem** loest du?\n• **Vorher vs. Nachher** — die Transformation?\n\nSchreib alles rein — die KI macht den Rest!",'phase'=>'content','state'=>$s,
            'buttons'=>[['label'=>'⏩ KI generiert alles','action'=>'auto']]]; }

    private function phContent(string $m, ?string $a, array $s, int $w): array {
        if ($a === 'auto') $m = "Generiere Benefits, Pain Points, Transformation fuer: {$s['topic']} — Zielgruppe: {$s['audience']}";
        if (!$m) return $this->askContent($s);
        $s['content_input'] = $m;
        $st = $this->genStructure($s, $w); if ($st) $s = array_merge($s, $st);
        return ['reply'=>"Content steht! ✅\n\nJetzt **Social Proof** — das macht den Unterschied:\n\n• **Testimonials**? (\"Super! — Anna M.\")\n• **Bekannt aus...** Logos?\n• **Zahlen**? (\"5.000+ Kunden\")",'phase'=>'trust','state'=>$s,
            'buttons'=>[['label'=>'⏩ KI generiert','action'=>'auto'],['label'=>'➡️ Skip','action'=>'skip']]]; }

    private function phTrust(string $m, ?string $a, array $s): array {
        if ($a === 'skip') { $s['trust'] = ''; return $this->askConv($s); }
        if ($a === 'auto') $s['trust'] = 'KI generiert passende Testimonials';
        elseif ($m) $s['trust'] = $m;
        else return ['reply'=>'Trust-Elemente?','phase'=>'trust','state'=>$s];
        return $this->askConv($s); }

    private function askConv(array $s): array {
        return ['reply'=>"**Conversion-Booster** — was soll drauf? 🔥",'phase'=>'conversion','state'=>$s,
            'buttons'=>[['label'=>'🎁 Alles aktivieren','action'=>'conv:all','primary'=>true],['label'=>'⏰ Countdown','action'=>'conv:countdown'],
                ['label'=>'🔒 Scarcity','action'=>'conv:scarcity'],['label'=>'🚪 Exit-Popup','action'=>'conv:exit'],['label'=>'➡️ Keine','action'=>'conv:done']]]; }

    private function phConversion(string $m, ?string $a, array $s): array {
        if ($a === 'conv:all') { $s['countdown']=$s['scarcity']=$s['exit_popup']=true; }
        elseif ($a === 'conv:countdown') $s['countdown'] = true;
        elseif ($a === 'conv:scarcity') $s['scarcity'] = true;
        elseif ($a === 'conv:exit') $s['exit_popup'] = true;
        if ($a && $a !== 'conv:done' && $a !== 'conv:all') return ['reply'=>"✅ Notiert! Noch mehr?",'phase'=>'conversion','state'=>$s,
            'buttons'=>[['label'=>'⏰ Countdown','action'=>'conv:countdown'],['label'=>'🔒 Scarcity','action'=>'conv:scarcity'],
                ['label'=>'🚪 Exit-Popup','action'=>'conv:exit'],['label'=>'✅ Weiter','action'=>'conv:done']]];
        $isO = ($s['page_type']??'') === 'optin';
        if ($isO) return ['reply'=>"Da es eine Opt-in Seite ist:\n\n**Wie soll das Formular eingebunden werden?**\n\n• Als **Inline-Feld** direkt auf der Seite\n• Als **Popup** das bei Scroll oder Exit erscheint\n\nHast du einen **Autoresponder Embed-Code** (KlickTipp, ActiveCampaign, Mailchimp)?",
            'phase'=>'optin_extras','state'=>$s, 'buttons'=>[['label'=>'📋 Inline-Formular','action'=>'ar:inline'],['label'=>'💬 Als Popup','action'=>'ar:popup'],['label'=>'➡️ Standard ohne Autoresponder','action'=>'ar:none']]];
        return $this->preview($s); }

    private function phOptin(string $m, ?string $a, array $s): array {
        if ($a === 'ar:inline') { $s['ar_type'] = 'inline'; return ['reply'=>'Paste jetzt deinen Autoresponder Embed-Code hier rein.\n\nOder drueck weiter fuer das Standard-Formular.','phase'=>'optin_extras','state'=>$s,
            'buttons'=>[['label'=>'✅ Standard-Formular','action'=>'ar:standard'],['label'=>'🙏 + Dankeseite','action'=>'ty:yes']]]; }
        if ($a === 'ar:popup') { $s['ar_type'] = 'popup'; return ['reply'=>'Paste den Popup Embed-Code:','phase'=>'optin_extras','state'=>$s,
            'buttons'=>[['label'=>'✅ Standard','action'=>'ar:standard'],['label'=>'🙏 + Dankeseite','action'=>'ty:yes']]]; }
        if ($a === 'ar:none') { $s['ar_type'] = 'inline'; }
        if ($a === 'ar:standard') { /* weiter */ }
        if ($a === 'ty:yes') { $s['create_thankyou'] = true; return $this->preview($s); }
        if ($a === 'ty:no') { $s['create_thankyou'] = false; return $this->preview($s); }
        if (!empty($m) && str_contains($m,'<')) { $s['autoresponder_code'] = $m;
            return ['reply'=>"Autoresponder-Code gespeichert! ✅\n\nSoll ich eine **Dankeseite** miterstellen?",'phase'=>'optin_extras','state'=>$s,
                'buttons'=>[['label'=>'🙏 Ja, Dankeseite','action'=>'ty:yes'],['label'=>'➡️ Ohne','action'=>'ty:no']]]; }
        if (!isset($s['create_thankyou'])) return ['reply'=>'Dankeseite erstellen?','phase'=>'optin_extras','state'=>$s,
            'buttons'=>[['label'=>'🙏 Ja','action'=>'ty:yes'],['label'=>'➡️ Nein','action'=>'ty:no']]];
        return $this->preview($s); }

    private function preview(array $s): array {
        $t = ($s['page_type']??'') === 'optin' ? 'Opt-in' : 'Salespage';
        $f = array_filter([!empty($s['countdown'])?'⏰ Countdown':null, !empty($s['scarcity'])?'🔒 Scarcity':null,
            !empty($s['exit_popup'])?'🚪 Exit-Popup':null, !empty($s['animations'])?'✨ Animationen':null,
            !empty($s['video'])?'🎬 Video':null, !empty($s['want_cover'])?'📦 Cover':null,
            !empty($s['create_thankyou'])?'🙏 Dankeseite':null]);
        $credits = self::CREDIT_COST + (!empty($s['create_thankyou']) ? 2 : 0);
        return ['reply'=>"📋 **Zusammenfassung:**\n\n📌 Typ: {$t}\n💡 Thema: {$s['topic']}\n👥 Zielgruppe: {$s['audience']}\n🎨 Primary: {$s['primary_color']}\n📐 Font: {$s['font']}\n🔧 Features: ".(implode(' • ',$f)?:'Keine')."\n"
            .(!empty($s['headline'])?"📝 Headline: {$s['headline']}\n":"")
            ."\n**Alles korrekt? Dann erstelle ich jetzt deine Seite!**",
            'phase'=>'preview','state'=>$s,'credits'=>$credits,
            'buttons'=>[['label'=>"🚀 Erstellen ({$credits} Credits)",'action'=>'go','primary'=>true],['label'=>'✏️ Aendern','action'=>'edit']]]; }

    private function phPreview(?string $a, array $s): array {
        if ($a === 'go') return ['reply'=>'Deine Landing Page wird jetzt erstellt... 🚀','phase'=>'creating','state'=>$s,'trigger_create'=>true];
        if ($a === 'edit') return $this->askContent($s);
        return $this->preview($s); }

    // ═══ GENERATORS ═══

    private function suggestColors(int $w, array $s): array {
        try { $r = $this->ai->chat('Antworte NUR JSON: {"primary":"#hex","bg":"#hex","text":"#hex","font":"FontName","template":"modern"}. Waehle Farben die zum Thema passen.', [['role'=>'user','content'=>"Thema: \"{$s['topic']}\", Zielgruppe: {$s['audience']}, Typ: {$s['page_type']}. Welche Farben passen perfekt?"]], '', $w, 0.8, 200);
            $p = $this->pj($r['content']??'');
            if ($p && !empty($p['primary'])) return $p;
        } catch (\Throwable $e) {}
        return ['primary'=>'#2563EB','bg'=>'#FFFFFF','text'=>'#1E293B','font'=>'Inter','template'=>'modern']; }

    private function genStructure(array $s, int $w): ?array {
        $p = "Textstruktur fuer {$s['page_type']}. Thema: \"{$s['topic']}\", Zielgruppe: {$s['audience']}, Input: {$s['content_input']}.\nJSON: {\"headline\":\"...\",\"subheadline\":\"...\",\"benefits\":[],\"pain_points\":[],\"transformation\":\"...\",\"cta_text\":\"...\",\"optin_headline\":\"...\",\"optin_button\":\"...\"}";
        try { $r = $this->ai->chat('Conversion-Copywriter. NUR JSON. Deutsch.', [['role'=>'user','content'=>$p]], '', $w, 0.8, 800);
            return $this->pj($r['content']??'');
        } catch (\Throwable $e) { return ['headline'=>$s['topic'],'subheadline'=>'','benefits'=>['Schnell','Einfach','Effektiv'],'cta_text'=>'Jetzt starten']; } }

    private function genHtml(array $s, int $w): string {
        $j = json_encode($s, JSON_UNESCAPED_UNICODE);
        $extras = '';
        if (!empty($s['animations'])) $extras .= "- Scroll-Animationen (fadeInUp via IntersectionObserver)\n";
        if (!empty($s['video']) && $s['video'] !== 'generate_later') $extras .= "- Hero-Video: {$s['video']} (responsive 16:9 iframe)\n";
        if (!empty($s['countdown'])) $extras .= "- Countdown-Timer (24h, JavaScript)\n";
        if (!empty($s['scarcity'])) $extras .= "- Scarcity-Badge 'Nur noch X Plaetze'\n";
        if (!empty($s['exit_popup'])) $extras .= "- Exit-Intent Popup (mouseleave, einmalig per sessionStorage)\n";
        if (!empty($s['want_cover']) && $s['want_cover']==='3d_box') $extras .= "- 3D Produktbox CSS (perspective, rotateY, box-shadow)\n";
        if (!empty($s['ar_type']) && $s['ar_type']==='popup') $extras .= "- Opt-in als Popup-Modal statt inline\n";
        if (!empty($s['autoresponder_code'])) $extras .= "- Autoresponder einbinden: {$s['autoresponder_code']}\n";
        if (!empty($s['custom_images'])) $extras .= "- Bilder einbinden: {$s['custom_images']}\n";
        $isO = ($s['page_type']??'') === 'optin';
        $form = $isO ? "- Opt-in Formular (Name+E-Mail+Button, action=\"/api/v1/public/optin\" method=\"POST\")\n" : "- Grosser CTA-Button\n";

        $p = "KOMPLETTE responsive Landing Page als HTML+inline <style>+<script>.\nDaten:{$j}\n\nREGELN:\n- Mobile-first, max-width:960px\n- Google Fonts @import: {$s['font']}\n- Farben: Primary={$s['primary_color']}, BG={$s['bg_color']}, Text={$s['text_color']}\n{$extras}{$form}"
            ."- Sections: Hero→Pain Points→Benefits(Icons)→Transformation→Testimonials→FAQ(3)→CTA→Footer(/p/impressum,/p/datenschutz)\n- Agentur-Qualitaet, professionell\n- NUR HTML";
        try { $r = $this->ai->chat('Elite-Webdesigner. NUR HTML.', [['role'=>'user','content'=>$p]], '', $w, 0.7, 4000);
            $h = $r['content']??''; $h = preg_replace('/^```(?:html)?\s*/m','',$h); return preg_replace('/\s*```$/m','',trim($h));
        } catch (\Throwable $e) { return '<div style="max-width:960px;margin:0 auto;padding:60px 20px;text-align:center;font-family:Inter"><h1>'.htmlspecialchars($s['topic']).'</h1></div>'; } }

    private function genTy(array $s, int $w): string {
        try { $r = $this->ai->chat('HTML only.', [['role'=>'user','content'=>"Danke-Seite. Thema:{$s['topic']}, Colors:P={$s['primary_color']},BG={$s['bg_color']},T={$s['text_color']},F={$s['font']}. Checkmark, Danke, E-Mail-Hinweis. max640px. Footer /p/impressum /p/datenschutz. NUR HTML."]], '', $w, 0.7, 2000);
            $h = $r['content']??''; $h = preg_replace('/^```(?:html)?\s*/m','',$h); return preg_replace('/\s*```$/m','',trim($h));
        } catch (\Throwable $e) { return '<div style="text-align:center;padding:80px 20px"><h1>✅ Vielen Dank!</h1><p>Check deine E-Mails.</p></div>'; } }

    // ═══ HELPERS ═══
    private function ins(string $t, array $d): int { $c=array_keys($d); $sql="INSERT INTO {$t} (".implode(',',$c).") VALUES (".implode(',',array_fill(0,count($c),'?')).")"; return $this->db->insert($sql, array_values($d)); }
    private function suggest(int $w, string $p): array { try { $r=$this->ai->chat('NUR JSON-Array.',  [['role'=>'user','content'=>$p]],'',$w,0.9,512); $x=$this->pj($r['content']??''); return is_array($x)&&count($x)>0?array_slice($x,0,4):['Coaches','Selbststaendige','Unternehmer','Einsteiger']; } catch(\Throwable $e) { return ['Coaches','Selbststaendige','Unternehmer','Einsteiger']; } }
    private function slug(string $t): string { $s=preg_replace('/[^a-z0-9\-]/','-',strtolower(trim($t))); return substr(preg_replace('/-+/','-',trim($s,'-')),0,100).'-'.substr(uniqid(),-5); }
    private function pj(string $c): ?array { $c=preg_replace('/^```(?:json)?\s*/m','',trim($c)); $c=preg_replace('/\s*```$/m','',$c); $p=json_decode($c,true); if(!$p&&preg_match('/[\[\{][\s\S]*[\]\}]/m',$c,$m)) $p=json_decode($m[0],true); return $p; }
}
