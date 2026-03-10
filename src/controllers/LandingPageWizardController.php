<?php
/**
 * glulando.de — Landing Page Wizard Controller v8.2
 * v8.2: Erweiterte RAG-Queries fuer Design-Referenzen (Screenshots, Farbpaletten, Section-Strukturen)
 * v8.1: type-Phase im Konversations-Layer, Multi-Intent (Typ+Thema in einem Satz)
 * v8.0: KI-Konversation, Vorschau ohne Credits, Regenerierung (UPDATE statt INSERT)
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\FalAiService;
use Glulando\Services\IntegrationKeyHelper;
use Glulando\Services\LandingPagePromptBuilder;
use Glulando\Services\LandingPageConversationService;
use Glulando\Services\RagService;

class LandingPageWizardController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;
    private LandingPagePromptBuilder $prompt;
    private LandingPageConversationService $convo;
    private ?RagService $rag = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
        $this->prompt = new LandingPagePromptBuilder($this->ai);
        $this->convo = new LandingPageConversationService($this->ai);
        try { $this->rag = new RagService(); } catch (\Throwable $e) {}
    }

    private function calcCredits(array $s, int $wid): int
    {
        $t = $this->credits->getCost('landing_wizard', $wid);
        if (!empty($s['create_thankyou'])) $t += $this->credits->getCost('landing_wizard_thankyou', $wid);
        if (!empty($s['want_cover']) && $s['want_cover'] === '3d_box' && empty($s['mockup_url'])) $t += $this->credits->getCost('landing_wizard_3d_mockup', $wid);
        return $t;
    }

    public function chat(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $msg = trim($in['message'] ?? ''); $phase = $in['phase'] ?? 'type'; $s = $in['state'] ?? []; $a = $in['action'] ?? null;
        if ($phase === 'type' && !$msg && !$a) { Response::success($this->greet()); return; }

        if ($msg && !$a && in_array($phase, ['type','topic','audience','content','trust','reference'])) {
            $intent = $this->convo->interpret($phase, $msg, $s, $wid);

            if ($intent['intent'] === 'uncertain') {
                $reply = $intent['reply'] ?: $this->convo->brainstorm($phase, $s, $wid);
                $resp = ['reply' => $reply, 'phase' => $phase, 'state' => $s];
                if ($phase === 'type') $resp['buttons'] = [['label'=>'📧 Opt-in','action'=>'type:optin'],['label'=>'💰 Salespage','action'=>'type:salespage']];
                Response::success($resp); return;
            }
            if ($intent['intent'] === 'question') {
                $resp = ['reply' => $intent['reply'] ?? 'Gute Frage! 💡', 'phase' => $phase, 'state' => $s];
                if ($phase === 'type') $resp['buttons'] = [['label'=>'📧 Opt-in','action'=>'type:optin'],['label'=>'💰 Salespage','action'=>'type:salespage']];
                Response::success($resp); return;
            }
            if ($intent['intent'] === 'back') {
                Response::success(['reply' => '↩️ Kein Problem!', 'phase' => $this->prevPhase($phase), 'state' => $s]); return;
            }

            if ($phase === 'type' && $intent['intent'] === 'answer') {
                $pt = $intent['page_type'] ?? '';
                $topic = $intent['topic'] ?? '';
                if ($pt) $s['page_type'] = $pt;
                else $s['page_type'] = 'salespage';
                $aiReply = $intent['reply'] ?? '';

                if ($topic) {
                    $s['topic'] = $topic;
                    $aud = $this->prompt->suggestAudiences($wid, $topic);
                    $typeLabel = $s['page_type'] === 'optin' ? '📧 Opt-in' : '💰 Salespage';
                    $reply = ($aiReply ? "{$aiReply}\n\n" : "")
                        . "Perfekt! ✅ {$typeLabel} fuer **{$topic}**\n\n"
                        . "Fuer wen ist das? Waehle oder beschreib es frei:";
                    Response::success(['reply' => $reply, 'phase' => 'audience', 'state' => $s, 'options' => $aud]);
                    return;
                }
                $a = 'type:' . $s['page_type'];
            } elseif ($intent['intent'] === 'skip') {
                $a = 'skip'; $msg = '';
            } elseif ($intent['intent'] === 'answer' && !empty($intent['value'])) {
                $msg = $intent['value'];
            }
        }

        $r = match($phase) {
            'type' => $this->phType($a, $s), 'topic' => $this->phTopic($msg, $a, $s, $wid),
            'audience' => $this->phAudience($msg, $a, $s, $wid), 'reference' => $this->phReference($msg, $a, $s, $wid),
            'colors' => $this->phColors($a, $s), 'style' => $this->phStyle($a, $s),
            'video' => $this->phVideo($msg, $a, $s), 'images' => $this->phImages($msg, $a, $s, $wid),
            'content' => $this->phContent($msg, $a, $s, $wid), 'headlines' => $this->phHeadlines($msg, $a, $s, $wid),
            'trust' => $this->phTrust($msg, $a, $s), 'conversion' => $this->phConversion($a, $s),
            'optin_extras' => $this->phOptin($msg, $a, $s), 'preview' => $this->phPreview($a, $s, $wid),
            default => ['reply'=>'Phase unbekannt.','phase'=>'type','state'=>$s],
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
        $tc = $this->calcCredits($s, $wid); $bal = $this->credits->getWebappBalance($wid);
        if ($bal < $tc) { Response::error("Credits: {$tc} noetig, {$bal} vorhanden.", 402); return; }

        $isO = ($s['page_type'] ?? '') === 'optin';
        if (!empty($s['want_cover']) && $s['want_cover'] === '3d_box' && empty($s['mockup_url'])) {
            $m = $this->gen3dMockup($s, $wid);
            if ($m) { $s['mockup_url'] = $m; $this->credits->deductWebapp($wid, 'landing_wizard_3d_mockup', "3D: {$s['topic']}"); }
        }
        $prev = $this->db->queryOne("SELECT id, slug FROM landing_pages WHERE webapp_id=? AND status='preview' ORDER BY id DESC LIMIT 1", [$wid]);
        if ($prev) { $this->db->execute("UPDATE landing_pages SET status='published', is_public=1 WHERE id=?", [$prev->id]); $pid = $prev->id; $slug = $prev->slug; }
        else { $html = $this->prompt->genHtml($s, $wid); $r = $this->upsertPage($s, $wid, $html, 'published', $user); $pid = $r['id']; $slug = $r['slug']; }

        $this->credits->deductWebapp($wid, 'landing_wizard', "LP: {$s['topic']}");
        $used = $this->credits->getCost('landing_wizard', $wid);
        $this->learnStyle($wid, $s);
        $res = ['page_id'=>$pid, 'slug'=>$slug, 'credits_used'=>$used];

        if ($isO && !empty($s['create_thankyou'])) {
            $tyH = $this->prompt->genTy($s, $wid); $tyS = $slug.'-danke';
            $tyId = $this->ins('landing_pages', ['webapp_id'=>$wid,'title'=>$s['topic'].' — Danke','slug'=>$tyS,'page_type'=>'thankyou','headline'=>'Vielen Dank!','subheadline'=>'Anmeldung erfolgreich.','body_html'=>$tyH,'template'=>$s['template']??'modern','primary_color'=>$s['primary_color']??'#1E40AF','background_color'=>$s['bg_color']??'#FFF','text_color'=>$s['text_color']??'#111','font_family'=>$s['font']??'Inter','status'=>'published','is_public'=>1,'created_by'=>$user->id??null]);
            $this->db->execute("UPDATE landing_pages SET optin_redirect_url=? WHERE id=?", ["/p/{$tyS}", $pid]);
            $this->credits->deductWebapp($wid, 'landing_wizard_thankyou', "Danke: {$s['topic']}");
            $res['thankyou_id'] = $tyId; $used += $this->credits->getCost('landing_wizard_thankyou', $wid);
        }
        if (!empty($s['mockup_generated'])) $used += $this->credits->getCost('landing_wizard_3d_mockup', $wid);
        $res['credits_used'] = $used; $res['balance_after'] = $this->credits->getWebappBalance($wid);
        Response::success($res);
    }

    // ═══ PHASEN ═══
    private function greet(): array { return ['reply'=>"Hey! 🎨 Ich bin dein Landing Page Coach.\n\nBeschreib einfach was du brauchst — z.B. 'Ich will eine Salespage fuer mein Coaching' oder 'Ich brauche eine Opt-in Seite fuer mein E-Book'.\n\nOder waehle direkt:",'phase'=>'type','state'=>[],'buttons'=>[['label'=>'📧 Opt-in','action'=>'type:optin'],['label'=>'💰 Salespage','action'=>'type:salespage']]]; }

    private function phType(?string $a, array $s): array {
        if (!$a || !str_starts_with($a,'type:')) return $this->greet();
        $s['page_type'] = substr($a,5);
        return ['reply'=>"Super! ✅\n\n**Was bietest du an?** Beschreib es locker — oder schreib 'keine Ahnung' und ich helfe! 💡",'phase'=>'topic','state'=>$s]; }

    private function phTopic(string $m, ?string $a, array $s, int $w): array {
        if ($a && str_starts_with($a,'select:')) $m = substr($a,7);
        if (!$m) return ['reply'=>'Beschreib dein Angebot — auch ein Stichwort reicht!','phase'=>'topic','state'=>$s];
        $s['topic'] = $m; $aud = $this->prompt->suggestAudiences($w, $m);
        return ['reply'=>"**{$m}** — spannend! 🎯\n\nFuer wen ist das? Waehle unten oder beschreib es frei.",'phase'=>'audience','state'=>$s,'options'=>$aud]; }

    private function phAudience(string $m, ?string $a, array $s, int $w): array {
        if ($a && str_starts_with($a,'select:')) $m = substr($a,7);
        if ($a === 'skip') $m = 'Allgemeine Zielgruppe';
        if (!$m) return ['reply'=>'Wer ist deine Zielgruppe? Oder "hilf mir"!','phase'=>'audience','state'=>$s];
        $s['audience'] = $m; $hasRag = $this->hasRag($w);
        $hasDesignRefs = $hasRag ? $this->hasDesignReferences($w) : false;
        $ragLabel = $hasDesignRefs ? '📸 Design-Referenzen laden' : '📚 Wissensdatenbank';
        $btns = $hasRag ? [['label'=>$ragLabel,'action'=>'ref:rag','primary'=>true],['label'=>'🌐 URL','action'=>'ref:url'],['label'=>'➡️ Ohne','action'=>'ref:skip']]
            : [['label'=>'🌐 Referenz-URL','action'=>'ref:url'],['label'=>'➡️ Weiter','action'=>'ref:skip']];
        $refMsg = $hasDesignRefs
            ? "**{$m}** — perfekt! 👥\n\nIch habe **Design-Referenzen** in deiner Wissensdatenbank gefunden (Screenshots, Farben, Layouts). Soll ich die als Vorlage nutzen?"
            : "**{$m}** — perfekt! 👥\n\nHast du eine Referenz-Seite?";
        return ['reply'=>$refMsg,'phase'=>'reference','state'=>$s,'buttons'=>$btns]; }

    private function phReference(string $m, ?string $a, array $s, int $w): array {
        $info = '';
        if ($a === 'ref:rag') {
            // Mehrere gezielte RAG-Queries fuer Design-Kontext
            $designCtx = $this->ragDesignContext($w, $s);
            $s['rag_context'] = $designCtx['combined'];
            if (!empty($designCtx['design_hints'])) $s['rag_design_hints'] = $designCtx['design_hints'];
            $info = !empty($designCtx['combined'])
                ? "Design-Referenzen geladen! 📸\n\n" . $designCtx['summary']
                : 'Keine passenden Inhalte gefunden.';
        }
        elseif ($a === 'ref:url') return ['reply'=>'Gib die URL ein:','phase'=>'reference','state'=>$s];
        elseif ($a === 'ref:skip' || $a === 'skip') { /* weiter */ }
        elseif (!empty($m) && filter_var($m, FILTER_VALIDATE_URL)) { $s['reference_url'] = $m; $ctx = $this->prompt->extractStyleFromUrl($m, $w); if ($ctx) $s['style_reference'] = $ctx; $info = 'Referenz analysiert! ✅'; }
        elseif (!empty($m)) { $s['style_description'] = $m; }
        else return ['reply'=>'Referenz oder ueberspringen?','phase'=>'reference','state'=>$s];
        $c = $this->prompt->suggestColors($w, $s); $s['suggested_colors'] = $c;
        $msg = ($info ? "{$info}\n\n" : "") . "🎨 Primary: **{$c['primary']}** | BG: **{$c['bg']}** | Font: **{$c['font']}**";
        return ['reply'=>$msg,'phase'=>'colors','state'=>$s,'buttons'=>[['label'=>'✅ KI-Vorschlag','action'=>'colors:accept','primary'=>true],['label'=>'🎨 Selbst','action'=>'colors:custom']]]; }

    private function phColors(?string $a, array $s): array {
        if ($a === 'colors:accept' && !empty($s['suggested_colors'])) { $c = $s['suggested_colors']; $s['primary_color']=$c['primary']; $s['bg_color']=$c['bg']; $s['text_color']=$c['text']; $s['font']=$c['font']; $s['template']=$c['template']??'modern';
            return ['reply'=>"Farben stehen! 🎨 **Animationen**?",'phase'=>'style','state'=>$s,'buttons'=>[['label'=>'✨ Ja','action'=>'anim:yes'],['label'=>'➡️ Ohne','action'=>'anim:no']]]; }
        if ($a === 'colors:custom') return ['reply'=>'Stil waehlen:','phase'=>'style','state'=>$s,'buttons'=>[['label'=>'🌙 Dark','action'=>'style:dark'],['label'=>'☀️ Light','action'=>'style:light'],['label'=>'🔥 Bold','action'=>'style:bold'],['label'=>'🍃 Soft','action'=>'style:soft']]];
        return ['reply'=>'KI-Vorschlag oder selbst?','phase'=>'colors','state'=>$s,'buttons'=>[['label'=>'✅ KI','action'=>'colors:accept'],['label'=>'🎨 Selbst','action'=>'colors:custom']]]; }

    private function phStyle(?string $a, array $s): array {
        $map = ['dark'=>['#6366F1','#0F172A','#F1F5F9','Inter','modern'],'light'=>['#2563EB','#FFF','#1E293B','Inter','clean'],'bold'=>['#EF4444','#18181B','#FAFAFA','Poppins','bold'],'soft'=>['#059669','#F0FDF4','#1E293B','DM Sans','soft']];
        if ($a && str_starts_with($a,'style:')) { $v = $map[substr($a,6)] ?? $map['light']; $s['primary_color']=$v[0]; $s['bg_color']=$v[1]; $s['text_color']=$v[2]; $s['font']=$v[3]; $s['template']=$v[4];
            return ['reply'=>"Farben stehen! 🎨 **Animationen**?",'phase'=>'style','state'=>$s,'buttons'=>[['label'=>'✨ Ja','action'=>'anim:yes'],['label'=>'➡️ Ohne','action'=>'anim:no']]]; }
        if ($a === 'anim:yes') $s['animations'] = true; if ($a === 'anim:no') $s['animations'] = false;
        if (isset($s['animations'])) return ['reply'=>"**Hero-Video**?",'phase'=>'video','state'=>$s,'buttons'=>[['label'=>'🎬 Link','action'=>'vid:link'],['label'=>'🤖 Spaeter','action'=>'vid:later'],['label'=>'➡️ Ohne','action'=>'vid:none']]];
        return ['reply'=>"Animationen?",'phase'=>'style','state'=>$s,'buttons'=>[['label'=>'✨ Ja','action'=>'anim:yes'],['label'=>'➡️ Nein','action'=>'anim:no']]]; }

    private function phVideo(string $m, ?string $a, array $s): array {
        if ($a === 'vid:link') return ['reply'=>'Video-Link (YouTube, Vimeo, Bunny):','phase'=>'video','state'=>$s];
        if ($a === 'vid:later') $s['video'] = 'generate_later'; elseif ($a === 'vid:none') $s['video'] = ''; elseif ($m) $s['video'] = $m;
        else return ['reply'=>"Hero-Video?",'phase'=>'video','state'=>$s,'buttons'=>[['label'=>'🎬 Link','action'=>'vid:link'],['label'=>'➡️ Ohne','action'=>'vid:none']]];
        return ['reply'=>"Bilder / **Produktcover**?",'phase'=>'images','state'=>$s,'buttons'=>[['label'=>'📦 3D Box','action'=>'img:cover'],['label'=>'🖼 KI-Bilder','action'=>'img:ai'],['label'=>'🔗 Eigene','action'=>'img:own'],['label'=>'➡️ Ohne','action'=>'img:none']]]; }

    private function phImages(string $m, ?string $a, array $s, int $wid): array {
        if ($a === 'img:cover') { $cost = $this->credits->getCost('landing_wizard_3d_mockup', $wid); $bal = $this->credits->getWebappBalance($wid);
            if ($bal < $cost) return ['reply'=>"⚠️ Credits ({$cost} noetig).",'phase'=>'images','state'=>$s,'buttons'=>[['label'=>'🖼 KI','action'=>'img:ai'],['label'=>'➡️ Ohne','action'=>'img:none']]];
            $url = $this->gen3dMockup($s, $wid);
            if ($url) { $this->credits->deductWebapp($wid, 'landing_wizard_3d_mockup', "3D: {$s['topic']}"); $s['mockup_url']=$url; $s['mockup_generated']=true; $s['want_cover']='3d_box';
                return ['reply'=>"📦 **3D Box generiert!**",'phase'=>'images','state'=>$s,'mockup_preview'=>$url,'buttons'=>[['label'=>'✅ Passt!','action'=>'img:ok','primary'=>true],['label'=>'🔄 Nochmal','action'=>'img:cover']]]; }
            $s['want_cover'] = '3d_box'; return ['reply'=>"⚠️ Fallback CSS 3D-Box",'phase'=>'images','state'=>$s,'buttons'=>[['label'=>'✅ OK','action'=>'img:ok']]]; }
        if ($a === 'img:ok' || $a === 'img:ai' || $a === 'img:none') { if ($a==='img:ai') $s['want_cover']='ai_images'; if ($a==='img:none') $s['want_cover']=''; }
        elseif ($a === 'img:own') return ['reply'=>'Bild-URLs (komma):','phase'=>'images','state'=>$s];
        elseif ($m) $s['custom_images'] = $m;
        else return ['reply'=>"Bilder?",'phase'=>'images','state'=>$s,'buttons'=>[['label'=>'📦 3D','action'=>'img:cover'],['label'=>'➡️ Ohne','action'=>'img:none']]];
        return ['reply'=>"💎 Herzstueck!\n\n• **Vorteile**?\n• Welches **Problem**?\n\nOder 'KI macht das'! 🤖",'phase'=>'content','state'=>$s,'buttons'=>[['label'=>'⏩ KI generiert','action'=>'auto']]]; }

    private function phContent(string $m, ?string $a, array $s, int $w): array {
        if ($a === 'auto' || $a === 'skip') $m = "Generiere alles fuer: {$s['topic']} — ZG: {$s['audience']}";
        if (!$m) return ['reply'=>"Vorteile & Problem — oder 'KI macht das'!",'phase'=>'content','state'=>$s,'buttons'=>[['label'=>'⏩ KI','action'=>'auto']]];
        $s['content_input'] = $m;
        // RAG: Design-Referenzen + inhaltlicher Kontext kombinieren
        $ragCtx = !empty($s['rag_context']) ? $s['rag_context'] : '';
        if (empty($ragCtx)) {
            $design = $this->ragDesignContext($w, $s);
            $ragCtx = $design['combined'];
            if (!empty($design['design_hints'])) $s['rag_design_hints'] = $design['design_hints'];
        }
        $st = $this->prompt->genStructure($s, $w, $ragCtx); if ($st) $s = array_merge($s, $st);
        $v = $s['headline_variants'] ?? [];
        if (count($v) >= 2) {
            $msg = "💡 **Headlines:**\n\n";
            foreach ($v as $i => $h) $msg .= "**".($i+1).".** ".(!empty($h['pre'])?"_{$h['pre']}_ ":"")."**{$h['headline']}**\n".(!empty($h['sub'])?"{$h['sub']}\n":"")."\n";
            $btns = array_map(fn($i) => ['label'=>"✅ ".($i+1),'action'=>"hl:{$i}"], array_keys($v));
            $btns[] = ['label'=>'✏️ Eigene','action'=>'hl:custom'];
            return ['reply'=>$msg.'Welche?','phase'=>'headlines','state'=>$s,'buttons'=>$btns]; }
        return $this->afterHl($s); }

    private function phHeadlines(string $m, ?string $a, array $s, int $w): array {
        if ($a && str_starts_with($a,'hl:')) { $idx = substr($a,3);
            if ($idx === 'custom') { $s['_custom_hl'] = true; return ['reply'=>"✏️ Deine **Headline**:",'phase'=>'headlines','state'=>$s]; }
            $v = $s['headline_variants'][(int)$idx] ?? null;
            if ($v) { $s['pre_headline']=$v['pre']??''; $s['headline']=$v['headline']??''; $s['subheadline']=$v['sub']??''; }
            return $this->afterHl($s); }
        if (!empty($s['_custom_hl']) && $m) { unset($s['_custom_hl']); $s['headline'] = $m;
            $sup = $this->prompt->genHeadlineSupplement($m, $s, $w); if ($sup) { $s['pre_headline']=$sup['pre']??''; $s['subheadline']=$sup['sub']??''; }
            return $this->afterHl($s); }
        return ['reply'=>'Waehle oder schreib eigene:','phase'=>'headlines','state'=>$s]; }

    private function afterHl(array $s): array {
        $msg = "Headline steht! ✅\n\n" . (!empty($s['pre_headline'])?"_{$s['pre_headline']}_\n":"") . "**{$s['headline']}**\n" . (!empty($s['subheadline'])?"{$s['subheadline']}\n":"") . "\n**Social Proof?**";
        return ['reply'=>$msg,'phase'=>'trust','state'=>$s,'buttons'=>[['label'=>'⏩ KI','action'=>'auto'],['label'=>'➡️ Skip','action'=>'skip']]]; }

    private function phTrust(string $m, ?string $a, array $s): array {
        if ($a === 'skip') $s['trust'] = ''; elseif ($a === 'auto') $s['trust'] = 'KI generiert'; elseif ($m) $s['trust'] = $m;
        else return ['reply'=>'Trust-Elemente?','phase'=>'trust','state'=>$s];
        return ['reply'=>"**Conversion-Booster** 🔥",'phase'=>'conversion','state'=>$s,'buttons'=>[['label'=>'🎁 Alle','action'=>'conv:all','primary'=>true],['label'=>'⏰ Timer','action'=>'conv:cd'],['label'=>'🔒 Scarcity','action'=>'conv:sc'],['label'=>'🚪 Exit','action'=>'conv:ex'],['label'=>'➡️ Keine','action'=>'conv:done']]]; }

    private function phConversion(?string $a, array $s): array {
        if ($a === 'conv:all') { $s['countdown']=$s['scarcity']=$s['exit_popup']=true; }
        elseif ($a === 'conv:cd') $s['countdown']=true; elseif ($a === 'conv:sc') $s['scarcity']=true; elseif ($a === 'conv:ex') $s['exit_popup']=true;
        if ($a && $a !== 'conv:done' && $a !== 'conv:all') return ['reply'=>"✅ Noch mehr?",'phase'=>'conversion','state'=>$s,'buttons'=>[['label'=>'⏰','action'=>'conv:cd'],['label'=>'🔒','action'=>'conv:sc'],['label'=>'🚪','action'=>'conv:ex'],['label'=>'✅ Weiter','action'=>'conv:done']]];
        if (($s['page_type']??'') === 'optin') return ['reply'=>"**Autoresponder?**",'phase'=>'optin_extras','state'=>$s,'buttons'=>[['label'=>'📋 Inline','action'=>'ar:inline'],['label'=>'💬 Popup','action'=>'ar:popup'],['label'=>'➡️ Standard','action'=>'ar:none']]];
        return $this->summary($s); }

    private function phOptin(string $m, ?string $a, array $s): array {
        if ($a === 'ar:inline' || $a === 'ar:popup') { $s['ar_type'] = ($a==='ar:popup')?'popup':'inline'; return ['reply'=>'Code oder weiter:','phase'=>'optin_extras','state'=>$s,'buttons'=>[['label'=>'✅ Standard','action'=>'ar:std'],['label'=>'🙏 + Danke','action'=>'ty:yes']]]; }
        if ($a === 'ar:none' || $a === 'ar:std') $s['ar_type'] = 'inline';
        if ($a === 'ty:yes') { $s['create_thankyou'] = true; return $this->summary($s); }
        if ($a === 'ty:no') { $s['create_thankyou'] = false; return $this->summary($s); }
        if (!empty($m) && str_contains($m,'<')) { $s['autoresponder_code'] = $m; return ['reply'=>"Gespeichert! Dankeseite?",'phase'=>'optin_extras','state'=>$s,'buttons'=>[['label'=>'🙏 Ja','action'=>'ty:yes'],['label'=>'➡️ Ohne','action'=>'ty:no']]]; }
        if (!isset($s['create_thankyou'])) return ['reply'=>'Dankeseite?','phase'=>'optin_extras','state'=>$s,'buttons'=>[['label'=>'🙏 Ja','action'=>'ty:yes'],['label'=>'➡️ Nein','action'=>'ty:no']]];
        return $this->summary($s); }

    private function summary(array $s): array {
        $wid = $GLOBALS['webapp_id'] ?? 0; $tc = $this->calcCredits($s, $wid); $bal = $this->credits->getWebappBalance($wid);
        $existing = $this->db->queryOne("SELECT id FROM landing_pages WHERE webapp_id=? AND status='published' LIMIT 1", [$wid]);
        $regen = $existing ? "\n\n🔄 **Bestehende Seite wird aktualisiert**" : '';
        $hasDesign = !empty($s['rag_design_hints']) ? "\n📸 Design-Referenzen: geladen" : '';
        $msg = "📋 **Zusammenfassung:**\n\n📌 {$s['topic']} | 👥 {$s['audience']}\n🎨 {$s['primary_color']} | 📐 {$s['font']}{$hasDesign}\n" . (!empty($s['headline']) ? "📝 {$s['headline']}\n" : "") . "\n💰 **{$tc} Credits** | Guthaben: {$bal}{$regen}";
        if ($bal < $tc) return ['reply'=>$msg."\n\n⚠️ **Nicht genug Credits!**",'phase'=>'preview','state'=>$s,'credits'=>$tc,'balance'=>$bal,'credits_sufficient'=>false,'buttons'=>[['label'=>'💳 Aufladen','action'=>'buy_credits'],['label'=>'✏️ Aendern','action'=>'edit']]];
        return ['reply'=>$msg."\n\n**Weiter?**",'phase'=>'preview','state'=>$s,'credits'=>$tc,'balance'=>$bal,'credits_sufficient'=>true,
            'buttons'=>[['label'=>'👀 Vorschau (gratis)','action'=>'preview_html'],['label'=>"🚀 Erstellen ({$tc} Cr)",'action'=>'go','primary'=>true],['label'=>'✏️ Aendern','action'=>'edit']]]; }

    private function phPreview(?string $a, array $s, int $wid): array {
        $user = $GLOBALS['auth_user'] ?? null;
        if ($a === 'preview_html') { $html = $this->prompt->genHtml($s, $wid); $r = $this->upsertPage($s, $wid, $html, 'preview', $user); $tc = $this->calcCredits($s, $wid);
            return ['reply'=>"🎨 **Vorschau generiert!**\n\n⚡ Credits erst beim Veroeffentlichen.",'phase'=>'preview','state'=>$s,'preview_url'=>"/p/{$r['slug']}",'preview_page_id'=>$r['id'],
                'buttons'=>[['label'=>"🚀 Publish ({$tc} Cr)",'action'=>'go','primary'=>true],['label'=>'🔄 Neu','action'=>'preview_html'],['label'=>'✏️ Aendern','action'=>'edit']]]; }
        if ($a === 'go') { $tc = $this->calcCredits($s, $wid); $bal = $this->credits->getWebappBalance($wid);
            if ($bal < $tc) return ['reply'=>"⚠️ Credits!",'phase'=>'preview','state'=>$s,'buttons'=>[['label'=>'💳 Aufladen','action'=>'buy_credits']]];
            return ['reply'=>'🚀 Wird erstellt...','phase'=>'creating','state'=>$s,'trigger_create'=>true]; }
        if ($a === 'buy_credits') return ['reply'=>"💳 Aufladen, dann zurueck.",'phase'=>'preview','state'=>$s,'buttons'=>[['label'=>'🔄 Pruefen','action'=>'refresh'],['label'=>'✏️ Aendern','action'=>'edit']],'open_credits_page'=>true];
        if ($a === 'refresh') return $this->summary($s);
        if ($a === 'edit') return ['reply'=>"💎 Vorteile & Problem?",'phase'=>'content','state'=>$s,'buttons'=>[['label'=>'⏩ KI','action'=>'auto']]];
        return $this->summary($s); }

    // ═══ HELPERS ═══
    private function upsertPage(array $s, int $wid, string $html, string $status, ?object $user): array {
        $isO = ($s['page_type']??'') === 'optin'; $uid = $user->id ?? $user->sub ?? null; $pub = $status === 'published' ? 1 : 0;
        $ex = $this->db->queryOne("SELECT id, slug FROM landing_pages WHERE webapp_id=? ORDER BY id DESC LIMIT 1", [$wid]);
        if ($ex) { $this->db->execute("UPDATE landing_pages SET title=?,headline=?,subheadline=?,body_html=?,cta_text=?,primary_color=?,background_color=?,text_color=?,font_family=?,hero_image_url=?,template=?,status=?,is_public=? WHERE id=?",
            [$s['topic'],$s['headline']??$s['topic'],$s['subheadline']??'',$html,$s['cta_text']??($isO?'Eintragen':'Sichern'),$s['primary_color']??'#1E40AF',$s['bg_color']??'#FFF',$s['text_color']??'#111',$s['font']??'Inter',$s['mockup_url']??null,$s['template']??'modern',$status,$pub,$ex->id]);
            return ['id'=>$ex->id,'slug'=>$ex->slug]; }
        $slug = $this->slugify($s['topic']);
        $pid = $this->ins('landing_pages', ['webapp_id'=>$wid,'title'=>$s['topic'],'slug'=>$slug,'page_type'=>$s['page_type']??'salespage','headline'=>$s['headline']??$s['topic'],'subheadline'=>$s['subheadline']??'','body_html'=>$html,'cta_text'=>$s['cta_text']??($isO?'Eintragen':'Sichern'),'cta_url'=>'','cta_color'=>$s['primary_color']??'#1E40AF','optin_enabled'=>$isO?1:0,'template'=>$s['template']??'modern','primary_color'=>$s['primary_color']??'#1E40AF','background_color'=>$s['bg_color']??'#FFF','text_color'=>$s['text_color']??'#111','font_family'=>$s['font']??'Inter','hero_image_url'=>$s['mockup_url']??null,'status'=>$status,'is_public'=>$pub,'created_by'=>$uid]);
        return ['id'=>$pid,'slug'=>$slug]; }

    private function gen3dMockup(array $s, int $wid): ?string {
        try { $k = IntegrationKeyHelper::getKey('fal_ai', $wid); if (!$k) return null;
            $r = (new FalAiService($k))->generateImage("3D box mockup: \"{$s['topic']}\". Color: {$s['primary_color']}. Photorealistic.", ['model'=>'fal-ai/flux/dev','size'=>'square','count'=>1]);
            return ($r['success'] && !empty($r['data']['images'][0]['url'])) ? $r['data']['images'][0]['url'] : null;
        } catch (\Throwable $e) { return null; } }

    private function hasRag(int $w): bool { if (!$this->rag) return false; try { return ($this->rag->getStats($w)['total_sources']??0)>0; } catch (\Throwable $e) { return false; } }

    /** Pruefen ob Design-Screenshots in RAG vorhanden sind */
    private function hasDesignReferences(int $w): bool
    {
        $count = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM knowledge_sources WHERE webapp_id=? AND source_type='image' AND status='active'", [$w]
        );
        return ($count->cnt ?? 0) > 0;
    }

    /** Gezielte Multi-Query RAG-Suche fuer Design-Kontext */
    private function ragDesignContext(int $w, array $s): array
    {
        if (!$this->rag) return ['combined' => '', 'summary' => '', 'design_hints' => ''];

        $topic = $s['topic'] ?? '';
        $pageType = $s['page_type'] ?? 'salespage';
        $combined = '';
        $designHints = '';
        $foundDesign = false;

        // Query 1: Design-Referenzen (Screenshots, Farbpaletten, Layouts)
        $q1 = "Farbpalette Hero-Bereich Section Layout CTA Button Design";
        $ctx1 = $this->ragCtx($w, $q1);
        if (!empty($ctx1)) { $combined .= "--- DESIGN-REFERENZEN ---\n{$ctx1}\n\n"; $foundDesign = true; }

        // Query 2: Seitentyp-spezifisch
        $typeQuery = $pageType === 'optin'
            ? "Opt-in Seite Formular Lead Magnet Freebie"
            : "Salespage Verkaufsseite Pricing Testimonials Conversion";
        $ctx2 = $this->ragCtx($w, $typeQuery);
        if (!empty($ctx2)) { $combined .= "--- SEITENTYP-REFERENZEN ---\n{$ctx2}\n\n"; }

        // Query 3: Themen-spezifisch
        if (!empty($topic)) {
            $ctx3 = $this->ragCtx($w, $topic);
            if (!empty($ctx3)) $combined .= "--- THEMEN-KONTEXT ---\n{$ctx3}\n\n";
        }

        // Query 4: Conversion-Elemente und Trust
        $ctx4 = $this->ragCtx($w, "Testimonials Social Proof Garantie Countdown Scarcity");
        if (!empty($ctx4)) { $combined .= "--- CONVERSION-ELEMENTE ---\n{$ctx4}\n\n"; }

        // Design-Hints extrahieren (fuer Prompt-Builder)
        if ($foundDesign) {
            $designHints = $this->extractDesignHints($ctx1);
        }

        $imgCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM knowledge_sources WHERE webapp_id=? AND source_type='image' AND status='active'", [$w]
        );
        $numImages = $imgCount->cnt ?? 0;
        $summary = $foundDesign
            ? "📸 **{$numImages} Design-Referenzen** gefunden — Farben, Layouts und Section-Strukturen werden als Vorlage genutzt."
            : "📚 Wissensdatenbank durchsucht — inhaltlicher Kontext geladen.";

        return ['combined' => trim($combined), 'summary' => $summary, 'design_hints' => $designHints];
    }

    /** Extrahiere konkrete Design-Anweisungen aus RAG-Kontext */
    private function extractDesignHints(string $ctx): string
    {
        $hints = [];
        // Farben erkennen
        if (preg_match_all('/#[0-9A-Fa-f]{6}/', $ctx, $matches)) {
            $colors = array_unique($matches[0]);
            if (count($colors) >= 2) $hints[] = "Referenz-Farben: " . implode(', ', array_slice($colors, 0, 5));
        }
        // Section-Reihenfolge
        if (preg_match('/Section-Reihenfolge[:\s]*(.*?)(\n\n|\z)/si', $ctx, $m)) {
            $hints[] = "Section-Struktur: " . trim($m[1]);
        }
        // Hero-Layout
        if (preg_match('/Hero.*?Layout.*?:\s*(.*?)[\n.]/i', $ctx, $m)) {
            $hints[] = "Hero-Layout: " . trim($m[1]);
        }
        // CTA-Stil
        if (preg_match('/CTA.*?Button.*?:\s*(.*?)[\n.]/i', $ctx, $m)) {
            $hints[] = "CTA-Stil: " . trim($m[1]);
        }
        return implode("\n", $hints);
    }

    private function ragCtx(int $w, string $q): string { if (!$this->rag) return ''; try { $c=$this->rag->retrieve($w,$q); return empty($c)?'':$this->rag->buildContextBlock($c); } catch (\Throwable $e) { return ''; } }
    private function learnStyle(int $wid, array $s): void { if (!$this->rag) return; try { $p="Stil:P={$s['primary_color']},BG={$s['bg_color']},F={$s['font']},T={$s['topic']}"; $ex=$this->db->queryOne("SELECT id FROM knowledge_sources WHERE webapp_id=? AND source_type='style_pref' AND status='active' LIMIT 1",[$wid]); if($ex)$this->rag->deleteSource($wid,$ex->id); $this->rag->ingestText($wid,'LP Stil (auto)',$p); } catch(\Throwable $e){} }
    private function prevPhase(string $p): string { $o=['type','topic','audience','reference','colors','style','video','images','content','headlines','trust','conversion','optin_extras','preview']; $i=array_search($p,$o); return $i>0?$o[$i-1]:'type'; }
    private function ins(string $t, array $d): int { $c=array_keys($d); return $this->db->insert("INSERT INTO {$t} (".implode(',',$c).") VALUES (".implode(',',array_fill(0,count($c),'?')).")", array_values($d)); }
    private function slugify(string $t): string { $s=preg_replace('/[^a-z0-9\-]/','-',strtolower(trim($t))); return substr(preg_replace('/-+/','-',trim($s,'-')),0,100).'-'.substr(uniqid(),-5); }
}
