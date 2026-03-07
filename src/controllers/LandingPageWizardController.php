<?php
/**
 * glulando.de — Landing Page Wizard Controller v2.0
 * Empathischer KI-Coach-Wizard mit allen Features
 * Phasen: type → topic → audience → style → video → content → trust → conversion → optin_extras → preview → confirm
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class LandingPageWizardController
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public function chat(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $msg    = trim($input['message'] ?? '');
        $phase  = $input['phase'] ?? 'type';
        $state  = $input['state'] ?? [];
        $action = $input['action'] ?? null;

        if ($phase === 'type' && empty($msg) && !$action) {
            Response::success($this->greet());
            return;
        }

        $result = match ($phase) {
            'type'         => $this->phaseType($msg, $action, $state),
            'topic'        => $this->phaseTopic($msg, $action, $state, $wid),
            'audience'     => $this->phaseAudience($msg, $action, $state, $wid),
            'style'        => $this->phaseStyle($msg, $action, $state),
            'video'        => $this->phaseVideo($msg, $action, $state),
            'content'      => $this->phaseContent($msg, $action, $state, $wid),
            'trust'        => $this->phaseTrust($msg, $action, $state, $wid),
            'conversion'   => $this->phaseConversion($msg, $action, $state, $wid),
            'optin_extras' => $this->phaseOptinExtras($msg, $action, $state),
            'preview'      => $this->phasePreview($action, $state),
            default        => ['reply' => 'Phase unbekannt.', 'phase' => 'type', 'state' => $state],
        };
        Response::success($result);
    }

    public function create(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $s = $input['state'] ?? [];
        if (empty($s['topic'])) { Response::error('Thema fehlt.', 422); return; }

        $isOptin = ($s['page_type'] ?? 'salespage') === 'optin';
        $bodyHtml = $this->generatePageHtml($s, $wid);
        $slug = $this->makeSlug($s['topic']);

        $pageId = $this->dbInsert('landing_pages', [
            'webapp_id' => $wid, 'title' => $s['topic'], 'slug' => $slug,
            'page_type' => $s['page_type'] ?? 'salespage',
            'headline' => $s['headline'] ?? $s['topic'],
            'subheadline' => $s['subheadline'] ?? '',
            'body_html' => $bodyHtml,
            'cta_text' => $s['cta_text'] ?? ($isOptin ? 'Jetzt eintragen' : 'Jetzt sichern'),
            'cta_url' => $s['cta_url'] ?? '', 'cta_color' => $s['primary_color'] ?? '#1E40AF',
            'optin_enabled' => $isOptin ? 1 : 0,
            'optin_headline' => $isOptin ? ($s['optin_headline'] ?? '') : null,
            'optin_button_text' => $isOptin ? ($s['optin_button'] ?? 'Kostenlos eintragen') : null,
            'template' => $s['template'] ?? 'modern',
            'primary_color' => $s['primary_color'] ?? '#1E40AF',
            'background_color' => $s['bg_color'] ?? '#FFFFFF',
            'text_color' => $s['text_color'] ?? '#111111',
            'font_family' => $s['font'] ?? 'Inter',
            'custom_css' => $s['autoresponder_code'] ?? null,
            'status' => 'published', 'is_public' => 1,
            'created_by' => $user->id ?? $user->sub ?? null,
        ]);

        $result = ['page_id' => $pageId, 'slug' => $slug];

        if ($isOptin && !empty($s['create_thankyou'])) {
            $tyHtml = $this->generateThankYouHtml($s, $wid);
            $tySlug = $slug . '-danke';
            $tyId = $this->dbInsert('landing_pages', [
                'webapp_id' => $wid, 'title' => $s['topic'] . ' — Danke', 'slug' => $tySlug,
                'page_type' => 'thankyou', 'headline' => $s['ty_headline'] ?? 'Vielen Dank!',
                'subheadline' => $s['ty_subheadline'] ?? 'Deine Anmeldung war erfolgreich.',
                'body_html' => $tyHtml, 'template' => $s['template'] ?? 'modern',
                'primary_color' => $s['primary_color'] ?? '#1E40AF',
                'background_color' => $s['bg_color'] ?? '#FFFFFF',
                'text_color' => $s['text_color'] ?? '#111111',
                'font_family' => $s['font'] ?? 'Inter',
                'status' => 'published', 'is_public' => 1,
                'created_by' => $user->id ?? $user->sub ?? null,
            ]);
            $this->db->execute("UPDATE landing_pages SET optin_redirect_url = ? WHERE id = ?", ["/p/{$tySlug}", $pageId]);
            $result['thankyou_id'] = $tyId;
            $result['thankyou_slug'] = $tySlug;
        }
        Response::success($result);
    }

    // ═══════════════════════════════════════════════
    // PHASEN
    // ═══════════════════════════════════════════════

    private function greet(): array
    {
        return ['reply' => "Hey, schoen dass du da bist! 🎨\n\nIch bin dein persoenlicher Landing Page Coach und begleite dich Schritt fuer Schritt zu einer professionellen, conversion-optimierten Seite.\n\nWas moechtest du erstellen?", 'phase' => 'type', 'state' => [],
            'buttons' => [
                ['label' => '📧 Opt-in Seite (E-Mails sammeln)', 'action' => 'type:optin'],
                ['label' => '💰 Verkaufsseite (Salespage)', 'action' => 'type:salespage'],
        ]];
    }

    private function phaseType(string $msg, ?string $a, array $s): array
    {
        if ($a && str_starts_with($a, 'type:')) $s['page_type'] = substr($a, 5);
        else return $this->greet();
        $label = $s['page_type'] === 'optin' ? 'Opt-in Seite' : 'Salespage';
        return ['reply' => "**{$label}** — super Wahl! ✅\n\nErzaehl mir: Was genau bietest du an? Beschreib dein Produkt, deinen Lead Magnet oder dein Angebot so, wie du es einem Freund erklaeren wuerdest.", 'phase' => 'topic', 'state' => $s];
    }

    private function phaseTopic(string $msg, ?string $a, array $s, int $wid): array
    {
        if ($a && str_starts_with($a, 'select:')) $msg = substr($a, 7);
        if (empty($msg)) return ['reply' => 'Beschreib mir dein Angebot — ganz locker, wie du es einem Freund erzaehlen wuerdest.', 'phase' => 'topic', 'state' => $s];
        $s['topic'] = $msg;
        $audiences = $this->aiSuggest($wid, "Fuer \"{$msg}\": 4 passende Zielgruppen. NUR JSON-Array mit Strings.");
        return ['reply' => "**{$msg}** — das klingt spannend! 🎯\n\nJetzt eine wichtige Frage: Fuer wen ist das? Wer ist dein idealer Kunde oder Leser? Je genauer, desto besser kann ich die Seite auf diese Person zuschneiden.", 'phase' => 'audience', 'state' => $s, 'options' => $audiences];
    }

    private function phaseAudience(string $msg, ?string $a, array $s, int $wid): array
    {
        if ($a && str_starts_with($a, 'select:')) $msg = substr($a, 7);
        if (empty($msg)) return ['reply' => 'Beschreib deine Zielgruppe — wer soll die Seite sehen?', 'phase' => 'audience', 'state' => $s];
        $s['audience'] = $msg;
        return ['reply' => "Perfekt — **{$msg}** als Zielgruppe! 👥\n\nJetzt zum Design. Wie soll deine Seite wirken? Waehle einen Stil:", 'phase' => 'style', 'state' => $s,
            'buttons' => [
                ['label' => '🌙 Dark & Modern', 'action' => 'style:dark'],
                ['label' => '☀️ Hell & Clean', 'action' => 'style:light'],
                ['label' => '🔥 Bold & Energetic', 'action' => 'style:bold'],
                ['label' => '🍃 Soft & Vertrauensvoll', 'action' => 'style:soft'],
        ]];
    }

    private function phaseStyle(string $msg, ?string $a, array $s): array
    {
        $styles = [
            'dark' => ['primary_color'=>'#6366F1','bg_color'=>'#0F172A','text_color'=>'#F1F5F9','font'=>'Inter','template'=>'modern'],
            'light'=> ['primary_color'=>'#2563EB','bg_color'=>'#FFFFFF','text_color'=>'#1E293B','font'=>'Inter','template'=>'clean'],
            'bold' => ['primary_color'=>'#EF4444','bg_color'=>'#18181B','text_color'=>'#FAFAFA','font'=>'Poppins','template'=>'bold'],
            'soft' => ['primary_color'=>'#059669','bg_color'=>'#F0FDF4','text_color'=>'#1E293B','font'=>'DM Sans','template'=>'soft'],
        ];
        $key = ($a && str_starts_with($a, 'style:')) ? substr($a, 6) : 'light';
        $s = array_merge($s, $styles[$key] ?? $styles['light']);
        if ($a === 'anim_yes') { $s['animations'] = true; return $this->askVideo($s); }
        if ($a === 'anim_no') { $s['animations'] = false; return $this->askVideo($s); }
        return ['reply' => "Design steht! 🎨\n\nMoechtest du **Scroll-Animationen**? Elemente faden ein beim Scrollen — wirkt sehr professionell.", 'phase' => 'style', 'state' => $s,
            'buttons' => [['label' => '✨ Ja, mit Animationen', 'action' => 'anim_yes'], ['label' => '➡️ Ohne Animationen', 'action' => 'anim_no']]];
    }

    private function askVideo(array $s): array
    {
        return ['reply' => "Soll ein **Hero-Video** oben auf der Seite sein? Videos erhoehen die Conversion um bis zu 80%!", 'phase' => 'video', 'state' => $s,
            'buttons' => [
                ['label' => '🎬 Ja, ich habe einen Video-Link', 'action' => 'video:link'],
                ['label' => '🤖 Video spaeter per KI generieren', 'action' => 'video:later'],
                ['label' => '➡️ Ohne Video', 'action' => 'video:none'],
        ]];
    }

    private function phaseVideo(string $msg, ?string $a, array $s): array
    {
        if ($a === 'video:link') return ['reply' => 'Perfekt! Gib mir den Link zum Video (YouTube, Vimeo oder Bunny.net):', 'phase' => 'video', 'state' => $s];
        if ($a === 'video:later') { $s['video'] = 'generate_later'; return $this->askContent($s); }
        if ($a === 'video:none') { $s['video'] = ''; return $this->askContent($s); }
        if (!empty($msg)) { $s['video'] = $msg; return $this->askContent($s); }
        return $this->askVideo($s);
    }

    private function askContent(array $s): array
    {
        return ['reply' => "Jetzt zum Herzstück! 💎\n\nErzaehl mir alles über dein Angebot:\n\n• Was sind die **3-5 groessten Vorteile**?\n• Welches **Problem** loest du fuer deine Zielgruppe?\n• Was ist die **Transformation** — vorher vs. nachher?\n\nSchreib einfach drauflos — ich strukturiere alles fuer dich!", 'phase' => 'content', 'state' => $s,
            'buttons' => [['label' => '⏩ KI soll alles generieren', 'action' => 'auto']]];
    }

    private function phaseContent(string $msg, ?string $a, array $s, int $wid): array
    {
        if ($a === 'auto') $msg = "Generiere passende Benefits, Pain Points und Transformation fuer: {$s['topic']} — Zielgruppe: {$s['audience']}";
        if (empty($msg)) return $this->askContent($s);
        $s['content_input'] = $msg;
        $structure = $this->aiGenStructure($s, $wid);
        if ($structure) $s = array_merge($s, $structure);
        return ['reply' => "Content steht! ✅\n\nJetzt zu **Vertrauen & Social Proof** — das ist entscheidend fuer die Conversion.\n\n• Hast du **Testimonials**? (z.B. \"Super Ergebnis! — Anna M.\")\n• **Bekannt aus...** Logos oder Medien?\n• Zahlen? (z.B. \"Ueber 5.000 zufriedene Kunden\")\n\nAlles was Vertrauen schafft!", 'phase' => 'trust', 'state' => $s,
            'buttons' => [['label' => '⏩ KI generiert Testimonials', 'action' => 'auto'], ['label' => '➡️ Ueberspringen', 'action' => 'skip']]];
    }

    private function phaseTrust(string $msg, ?string $a, array $s, int $wid): array
    {
        if ($a === 'skip') { $s['trust_input'] = ''; return $this->askConversion($s); }
        if ($a === 'auto') $msg = "Generiere 3 realistische Testimonials fuer: {$s['topic']}";
        if (empty($msg)) return ['reply' => 'Gib mir deine Trust-Elemente — Testimonials, Zahlen, Logos...', 'phase' => 'trust', 'state' => $s];
        $s['trust_input'] = $msg;
        return $this->askConversion($s);
    }

    private function askConversion(array $s): array
    {
        return ['reply' => "Jetzt wird's spannend — **Conversion-Elemente**! 🔥\n\nDiese Elemente machen den Unterschied zwischen einer guten und einer grossartigen Seite:", 'phase' => 'conversion', 'state' => $s,
            'buttons' => [
                ['label' => '⏰ Countdown-Timer', 'action' => 'conv:countdown'],
                ['label' => '🔒 Limitierte Plaetze', 'action' => 'conv:scarcity'],
                ['label' => '🚪 Exit-Popup', 'action' => 'conv:exit'],
                ['label' => '🎁 Alles aktivieren', 'action' => 'conv:all'],
        ]];
    }

    private function phaseConversion(string $msg, ?string $a, array $s, int $wid): array
    {
        if ($a === 'conv:all') { $s['countdown'] = true; $s['scarcity'] = true; $s['exit_popup'] = true; }
        elseif ($a === 'conv:countdown') { $s['countdown'] = true; }
        elseif ($a === 'conv:scarcity') { $s['scarcity'] = true; }
        elseif ($a === 'conv:exit') { $s['exit_popup'] = true; }
        elseif ($a === 'conv:done') { /* weiter */ }
        else {
            if (!empty($msg)) $s['conversion_input'] = $msg;
            if (!$a) return $this->askConversion($s);
        }

        if ($a && $a !== 'conv:done' && $a !== 'conv:all') {
            return ['reply' => "Notiert! ✅ Noch weitere Conversion-Elemente?", 'phase' => 'conversion', 'state' => $s,
                'buttons' => [
                    ['label' => '⏰ Countdown', 'action' => 'conv:countdown'],
                    ['label' => '🔒 Scarcity', 'action' => 'conv:scarcity'],
                    ['label' => '🚪 Exit-Popup', 'action' => 'conv:exit'],
                    ['label' => '✅ Fertig, weiter!', 'action' => 'conv:done'],
            ]];
        }

        $isOptin = ($s['page_type'] ?? '') === 'optin';
        if ($isOptin) {
            return ['reply' => "Da du eine **Opt-in Seite** baust, brauche ich noch ein paar Details:\n\n• Hast du einen **Autoresponder**? Wenn ja, paste den HTML/Embed-Code hier rein\n• Was bekommt man nach der Eintragung? (PDF, Video, Zugang...)\n• Soll ich eine **Dankeseite** miterstellen?", 'phase' => 'optin_extras', 'state' => $s,
                'buttons' => [['label' => '🙏 Dankeseite erstellen', 'action' => 'thankyou_yes'], ['label' => '➡️ Ohne Dankeseite', 'action' => 'thankyou_no']]];
        }

        return $this->showPreview($s, $wid);
    }

    private function phaseOptinExtras(string $msg, ?string $a, array $s): array
    {
        if ($a === 'thankyou_yes') { $s['create_thankyou'] = true; }
        if ($a === 'thankyou_no') { $s['create_thankyou'] = false; }
        if (!empty($msg)) {
            if (str_contains($msg, '<') && str_contains($msg, '>')) $s['autoresponder_code'] = $msg;
            else $s['lead_magnet'] = $msg;
        }
        if ($a === 'optin_done') return $this->showPreview($s, $GLOBALS['webapp_id'] ?? 0);
        if (isset($s['create_thankyou'])) {
            return ['reply' => "Notiert! " . ($s['create_thankyou'] ? "Dankeseite wird mit erstellt 🙏" : "") . "\n\nHast du noch einen **Autoresponder Embed-Code** (z.B. von KlickTipp, ActiveCampaign, Mailchimp)? Einfach hier reinpasten.\n\nOder drueck weiter wenn du keinen hast.", 'phase' => 'optin_extras', 'state' => $s,
                'buttons' => [['label' => '✅ Weiter zur Vorschau', 'action' => 'optin_done']]];
        }
        return ['reply' => 'Noch Autoresponder-Code oder Details zum Lead Magnet?', 'phase' => 'optin_extras', 'state' => $s,
            'buttons' => [['label' => '✅ Weiter', 'action' => 'optin_done']]];
    }

    private function showPreview(array $s, int $wid): array
    {
        $type = ($s['page_type'] ?? 'salespage') === 'optin' ? 'Opt-in' : 'Salespage';
        $features = [];
        if (!empty($s['countdown'])) $features[] = '⏰ Countdown';
        if (!empty($s['scarcity'])) $features[] = '🔒 Scarcity';
        if (!empty($s['exit_popup'])) $features[] = '🚪 Exit-Popup';
        if (!empty($s['animations'])) $features[] = '✨ Animationen';
        if (!empty($s['video'])) $features[] = '🎬 Video';
        if (!empty($s['create_thankyou'])) $features[] = '🙏 Dankeseite';
        $featureStr = !empty($features) ? implode(' • ', $features) : 'Keine Extras';

        $reply = "Hier ist deine Zusammenfassung:\n\n"
            . "📌 **Typ:** {$type}\n"
            . "💡 **Thema:** {$s['topic']}\n"
            . "👥 **Zielgruppe:** {$s['audience']}\n"
            . "🎨 **Design:** {$s['template']} ({$s['font']})\n"
            . "🔧 **Features:** {$featureStr}\n"
            . (!empty($s['headline']) ? "📝 **Headline:** {$s['headline']}\n" : "")
            . "\nBereit? Die KI erstellt jetzt deine komplette, responsive Landing Page! 🚀";

        return ['reply' => $reply, 'phase' => 'preview', 'state' => $s,
            'buttons' => [
                ['label' => '🚀 Seite erstellen!', 'action' => 'confirm_create', 'primary' => true],
                ['label' => '✏️ Nochmal aendern', 'action' => 'edit'],
        ]];
    }

    private function phasePreview(?string $a, array $s): array
    {
        if ($a === 'confirm_create') return ['reply' => 'Deine Landing Page wird jetzt erstellt... 🚀', 'phase' => 'creating', 'state' => $s, 'trigger_create' => true];
        if ($a === 'edit') return $this->askContent($s);
        return $this->showPreview($s, $GLOBALS['webapp_id'] ?? 0);
    }

    // ═══════════════════════════════════════════════
    // KI + DB HELPERS
    // ═══════════════════════════════════════════════

    private function dbInsert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $ph = implode(',', array_fill(0, count($cols), '?'));
        $sql = "INSERT INTO {$table} (" . implode(',', $cols) . ") VALUES ({$ph})";
        return $this->db->insert($sql, array_values($data));
    }

    private function aiSuggest(int $wid, string $prompt): array
    {
        try {
            $r = $this->ai->chat('Antworte NUR mit JSON-Array von Strings. Kein Markdown.', [['role'=>'user','content'=>$prompt]], '', $wid, 0.9, 512);
            $p = $this->parseJson($r['content'] ?? '');
            return is_array($p) && count($p) > 0 ? array_slice($p, 0, 4) : ['Selbststaendige','Coaches & Berater','Online-Unternehmer','Einsteiger'];
        } catch (\Throwable $e) { return ['Selbststaendige','Coaches','Online-Unternehmer','Einsteiger']; }
    }

    private function aiGenStructure(array $s, int $wid): ?array
    {
        $prompt = "Erstelle Textstruktur fuer {$s['page_type']} Landing Page.\nThema: \"{$s['topic']}\"\nZielgruppe: {$s['audience']}\nUser-Input: {$s['content_input']}\n\nJSON: {\"headline\":\"...\",\"subheadline\":\"...\",\"benefits\":[\"...\"],\"pain_points\":[\"...\"],\"transformation\":\"...\",\"cta_text\":\"...\",\"optin_headline\":\"...\",\"optin_button\":\"...\"}";
        try {
            $r = $this->ai->chat('Conversion-Copywriter. NUR JSON. Deutsch.', [['role'=>'user','content'=>$prompt]], '', $wid, 0.8, 800);
            return $this->parseJson($r['content'] ?? '');
        } catch (\Throwable $e) { return ['headline'=>$s['topic'],'subheadline'=>'Fuer '.$s['audience'],'benefits'=>['Schnell','Einfach','Effektiv'],'cta_text'=>'Jetzt starten']; }
    }

    private function generatePageHtml(array $s, int $wid): string
    {
        $json = json_encode($s, JSON_UNESCAPED_UNICODE);
        $anim = !empty($s['animations']) ? "- CSS Scroll-Animationen: Elemente faden von unten ein (@keyframes fadeInUp, IntersectionObserver via <script>)\n" : "- Keine Animationen\n";
        $video = !empty($s['video']) && $s['video'] !== 'generate_later' ? "- Hero-Video einbetten: {$s['video']} (responsive iframe 16:9)\n" : "";
        $countdown = !empty($s['countdown']) ? "- Countdown-Timer oben: 'Angebot endet in: HH:MM:SS' (JavaScript countdown, 24h ab Seitenaufruf)\n" : "";
        $scarcity = !empty($s['scarcity']) ? "- Scarcity-Badge: 'Nur noch X Plaetze frei' (animiert)\n" : "";
        $exitPopup = !empty($s['exit_popup']) ? "- Exit-Intent Popup via mouseleave auf document (CSS Modal mit Overlay, einmalig per sessionStorage)\n" : "";
        $autoresponder = !empty($s['autoresponder_code']) ? "- Autoresponder Embed-Code im Formular-Bereich einbinden: {$s['autoresponder_code']}\n" : "";
        $isOptin = ($s['page_type'] ?? 'salespage') === 'optin';
        $formHint = $isOptin ? "- E-Mail Opt-in Formular (Name + E-Mail + Button, action=\"/api/v1/public/optin\" method=\"POST\")\n" : "- Grosser CTA-Button\n";

        $prompt = "Erstelle eine KOMPLETTE, professionelle, responsive Landing Page als reines HTML mit inline <style>.\n\nDaten: {$json}\n\nREGELN:\n- Nur HTML + <style> + minimales <script> fuer Interaktivitaet\n- Mobile-first, voll responsive\n- Max-width: 960px zentriert\n- Google Fonts via @import: {$s['font']}\n- Farben: Primary={$s['primary_color']}, BG={$s['bg_color']}, Text={$s['text_color']}\n{$anim}{$video}{$countdown}{$scarcity}{$exitPopup}{$formHint}{$autoresponder}"
        . "- Sections: Hero → Pain Points → Benefits (mit Icons/Emojis) → Transformation → Social Proof/Testimonials → CTA → FAQ (3 Fragen) → Footer\n"
        . "- Footer: Links zu /p/impressum, /p/datenschutz\n"
        . "- Professionell, kein Template-Look, hochwertig wie eine 2000 Euro Agentur-Seite\n"
        . "- Antworte NUR mit HTML, kein Markdown";

        try {
            $r = $this->ai->chat('Du bist ein Elite-Webdesigner. NUR HTML-Code.', [['role'=>'user','content'=>$prompt]], '', $wid, 0.7, 4000);
            $html = $r['content'] ?? '';
            $html = preg_replace('/^```(?:html)?\s*/m', '', $html);
            return preg_replace('/\s*```$/m', '', trim($html));
        } catch (\Throwable $e) {
            return '<div style="max-width:960px;margin:0 auto;padding:60px 20px;text-align:center;font-family:Inter,sans-serif;"><h1>' . htmlspecialchars($s['headline'] ?? $s['topic']) . '</h1><p>' . htmlspecialchars($s['subheadline'] ?? '') . '</p></div>';
        }
    }

    private function generateThankYouHtml(array $s, int $wid): string
    {
        try {
            $r = $this->ai->chat('Erstelle HTML. NUR HTML-Code.', [['role'=>'user','content'=>"Danke-Seite. Thema: {$s['topic']}, Farben: Primary={$s['primary_color']}, BG={$s['bg_color']}, Text={$s['text_color']}, Font={$s['font']}. Grosses Checkmark, Danke-Text, E-Mail checken Hinweis. Responsive, max-width 640px. Footer mit /p/impressum, /p/datenschutz. NUR HTML."]], '', $wid, 0.7, 2000);
            $html = $r['content'] ?? '';
            $html = preg_replace('/^```(?:html)?\s*/m', '', $html);
            return preg_replace('/\s*```$/m', '', trim($html));
        } catch (\Throwable $e) { return '<div style="text-align:center;padding:80px 20px;font-family:Inter"><h1>✅ Vielen Dank!</h1><p>Bitte check deine E-Mails.</p></div>'; }
    }

    private function makeSlug(string $t): string
    {
        $s = preg_replace('/[^a-z0-9\-]/', '-', strtolower(trim($t)));
        return substr(preg_replace('/-+/', '-', trim($s, '-')), 0, 100) . '-' . substr(uniqid(), -5);
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', trim($c));
        $c = preg_replace('/\s*```$/m', '', $c);
        $p = json_decode($c, true);
        if (!$p && preg_match('/[\[\{][\s\S]*[\]\}]/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }
}
