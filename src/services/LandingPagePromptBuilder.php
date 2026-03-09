<?php
/**
 * glulando.de — Landing Page Prompt Builder v1.0
 * Extrahiert aus LandingPageWizardController: genHtml, genTy, genStructure, suggestColors
 */
namespace Glulando\Services;

class LandingPagePromptBuilder
{
    private AiService $ai;

    public function __construct(AiService $ai)
    {
        $this->ai = $ai;
    }

    public function suggestColors(int $w, array $s): array
    {
        $ragHint = '';
        if (!empty($s['rag_context'])) $ragHint = "\n\nKontext:\n{$s['rag_context']}";
        if (!empty($s['style_reference'])) $ragHint .= "\n\nReferenz:\n{$s['style_reference']}";
        try {
            $r = $this->ai->chat(
                'NUR JSON: {"primary":"#hex","bg":"#hex","text":"#hex","font":"FontName","template":"modern"}.',
                [['role'=>'user','content'=>"Thema: \"{$s['topic']}\", Zielgruppe: {$s['audience']}, Typ: {$s['page_type']}{$ragHint}."]],
                '', $w, 0.8, 200
            );
            $p = $this->parseJson($r['content'] ?? '');
            if ($p && !empty($p['primary'])) return $p;
        } catch (\Throwable $e) {}
        return ['primary'=>'#2563EB','bg'=>'#FFFFFF','text'=>'#1E293B','font'=>'Inter','template'=>'modern'];
    }

    public function genStructure(array $s, int $w, string $ragCtx = ''): ?array
    {
        $p = "Textstruktur fuer {$s['page_type']}. Thema: \"{$s['topic']}\", Zielgruppe: {$s['audience']}, Input: {$s['content_input']}.\n{$ragCtx}\n"
            . "JSON mit GENAU diesem Format:\n"
            . "{\"pre_headline\":\"Kurzer Teaser (5-8 Woerter)\","
            . "\"headline\":\"Starke Hauptheadline\","
            . "\"subheadline\":\"Nutzenversprechen in einem Satz\","
            . "\"headline_variants\":["
            . "{\"pre\":\"Pre-Headline 1\",\"headline\":\"Headline 1\",\"sub\":\"Subheadline 1\"},"
            . "{\"pre\":\"Pre-Headline 2\",\"headline\":\"Headline 2\",\"sub\":\"Subheadline 2\"},"
            . "{\"pre\":\"Pre-Headline 3\",\"headline\":\"Headline 3\",\"sub\":\"Subheadline 3\"}"
            . "],\"benefits\":[\"...\"],\"pain_points\":[\"...\"],\"transformation\":\"...\",\"cta_text\":\"...\",\"optin_headline\":\"...\",\"optin_button\":\"...\"}";
        try {
            $r = $this->ai->chat(
                'Conversion-Copywriter. NUR JSON. Deutsch. Jede Headline-Variante hat einen anderen Ansatz: emotional, nutzenorientiert, neugierig-machend.',
                [['role'=>'user','content'=>$p]], '', $w, 0.9, 1200
            );
            return $this->parseJson($r['content'] ?? '');
        } catch (\Throwable $e) {
            return ['headline'=>$s['topic'],'subheadline'=>'','benefits'=>['Schnell','Einfach','Effektiv'],'cta_text'=>'Jetzt starten',
                'headline_variants'=>[
                    ['pre'=>'Endlich verfuegbar','headline'=>$s['topic'],'sub'=>'Starte jetzt durch'],
                    ['pre'=>'Neu','headline'=>$s['topic'],'sub'=>'Dein Weg zum Erfolg'],
                    ['pre'=>'Exklusiv','headline'=>$s['topic'],'sub'=>'Jetzt entdecken'],
                ]];
        }
    }

    public function genHeadlineSupplement(string $headline, array $s, int $w): array
    {
        try {
            $r = $this->ai->chat(
                'Conversion-Copywriter. NUR JSON: {"pre":"kurze Pre-Headline (5-8 Woerter)","sub":"Subheadline (1 Satz, Nutzenversprechen)"}',
                [['role'=>'user','content'=>"Headline: \"{$headline}\"\nThema: {$s['topic']}\nZielgruppe: {$s['audience']}\nTyp: {$s['page_type']}"]],
                '', $w, 0.8, 200
            );
            return $this->parseJson($r['content'] ?? '') ?: [];
        } catch (\Throwable $e) { return []; }
    }

    public function genHtml(array $s, int $w): string
    {
        $isO = ($s['page_type'] ?? '') === 'optin';
        $pre = $s['pre_headline'] ?? '';
        $hl  = $s['headline'] ?? $s['topic'] ?? '';
        $sub = $s['subheadline'] ?? '';
        $benefits = $s['benefits'] ?? [];
        $pains    = $s['pain_points'] ?? [];
        $transform = $s['transformation'] ?? '';
        $cta   = $s['cta_text'] ?? ($isO ? 'Jetzt eintragen' : 'Jetzt sichern');
        $trust = $s['trust'] ?? '';
        $pri  = $s['primary_color'] ?? '#2563EB';
        $bg   = $s['bg_color'] ?? '#FFFFFF';
        $txt  = $s['text_color'] ?? '#1E293B';
        $font = $s['font'] ?? 'Inter';

        $benefitsList = implode("\n", array_map(fn($b) => "   - {$b}", $benefits));
        $painsList    = implode("\n", array_map(fn($p) => "   - {$p}", $pains));
        $extras       = $this->buildExtras($s);
        $ragCtx       = !empty($s['rag_context']) ? "\n\nKONTEXT AUS WISSENSDATENBANK — uebernimm Tonalitaet und Stil:\n{$s['rag_context']}\n" : '';
        $styleRef     = !empty($s['style_reference']) ? "\nREFERENZ-STIL:\n{$s['style_reference']}\n" : '';

        $sectionGuide = $isO
            ? "Hero(Pre-Headline+Headline+Subheadline+Opt-in-Formular) → Problem(3 Pain Points) → Loesung(Was bekommt man?) → 3 Benefits(mit Icons/Emojis) → Social Proof(Testimonial oder Zahlen) → Finaler CTA(Opt-in wiederholen) → Footer"
            : "Hero(Pre-Headline+Headline+Subheadline+CTA) → Problem(Emotional, 3 Pain Points) → Loesung(Transformation, Vorher→Nachher) → Benefits(3-5, mit Icons) → Features/Module(Was ist enthalten?) → Social Proof(3 Testimonials, Sterne) → Garantie(Geld-zurueck Badge) → Preis/CTA(Preis-Box oder grosser Button) → FAQ(3-5 Fragen, Akkordeon) → Finaler CTA(Letzter Push) → Footer(Impressum/Datenschutz Links)";

        $prompt = "Erstelle eine KOMPLETTE, PROFESSIONELLE Landing Page als reines HTML mit inline <style> und <script>.\n\n"
            . "TEXTE (PFLICHT):\n- Pre-Headline: \"{$pre}\"\n- Headline: \"{$hl}\"\n- Subheadline: \"{$sub}\"\n- Benefits:\n{$benefitsList}\n- Pain Points:\n{$painsList}\n"
            . "- Transformation: \"{$transform}\"\n- CTA-Text: \"{$cta}\"\n- Trust/Social Proof: \"{$trust}\"\n\n"
            . "DESIGN: Google Font @import: {$font} | Primary: {$pri} | BG: {$bg} | Text: {$txt}\n"
            . "Mobile-first responsive, max-width:960px, viel Whitespace, alternierend hell/dunkel/Primary-tint Sections.\n"
            . "Buttons: border-radius:12px, padding:18px 40px, Hover+box-shadow. Headlines: clamp-basiert, font-weight:800.\n\n"
            . "SECTIONS (ALLE PFLICHT): {$sectionGuide}\n\nEXTRAS:\n{$extras}\n"
            . "REGELN: Min 8 Sections, Benefits als Grid, Testimonials mit Name+Sterne, FAQ als details/summary, "
            . "Footer: Impressum|Datenschutz|AGB Links (/p/...), CTA min 3x, min 800 Woerter.\n"
            . "{$ragCtx}{$styleRef}\nNUR HTML. Kein Markdown.";

        try {
            $r = $this->ai->chat(
                'Du bist ein Elite-Webdesigner und Conversion-Copywriter. Jede Seite hat mindestens 8 vollstaendige Sections mit echtem Content. NIEMALS leere Sections.',
                [['role'=>'user','content'=>$prompt]], '', $w, 0.7, 8000
            );
            $h = $r['content'] ?? '';
            $h = preg_replace('/^```(?:html)?\s*/m', '', $h);
            return preg_replace('/\s*```$/m', '', trim($h));
        } catch (\Throwable $e) {
            return '<div style="max-width:960px;margin:0 auto;padding:60px 20px;text-align:center"><h1>' . htmlspecialchars($s['topic']) . '</h1><p>' . htmlspecialchars($s['subheadline'] ?? '') . '</p></div>';
        }
    }

    public function genTy(array $s, int $w): string
    {
        try {
            $r = $this->ai->chat('HTML only.', [['role'=>'user','content'=>"Danke-Seite. Thema:{$s['topic']}, P={$s['primary_color']},BG={$s['bg_color']},T={$s['text_color']},F={$s['font']}. Checkmark, Danke. max640px. NUR HTML."]], '', $w, 0.7, 2000);
            $h = $r['content'] ?? '';
            $h = preg_replace('/^```(?:html)?\s*/m', '', $h);
            return preg_replace('/\s*```$/m', '', trim($h));
        } catch (\Throwable $e) {
            return '<div style="text-align:center;padding:80px 20px"><h1>✅ Vielen Dank!</h1></div>';
        }
    }

    private function buildExtras(array $s): string
    {
        $e = '';
        if (!empty($s['animations'])) $e .= "- Scroll-Animationen: fadeInUp via IntersectionObserver (threshold:0.15, translateY:30px→0)\n";
        if (!empty($s['video']) && $s['video'] !== 'generate_later') $e .= "- Hero-Video: {$s['video']} (responsive 16:9 iframe, border-radius:16px)\n";
        if (!empty($s['countdown'])) $e .= "- Countdown-Timer: 24h, JS-basiert, HH:MM:SS\n";
        if (!empty($s['scarcity'])) $e .= "- Scarcity-Bar: 'Nur noch X Plaetze frei!', pulsierender roter Dot\n";
        if (!empty($s['exit_popup'])) $e .= "- Exit-Intent Popup: Overlay bei mouseout mit letztem CTA\n";
        if (!empty($s['mockup_url'])) $e .= "- 3D Produktbox: <img src=\"{$s['mockup_url']}\" style=\"max-width:320px;margin:0 auto;display:block;filter:drop-shadow(0 20px 40px rgba(0,0,0,.2))\" alt=\"Produkt\">\n";
        elseif (!empty($s['want_cover']) && $s['want_cover'] === '3d_box') $e .= "- CSS 3D-Produktbox (perspective, transform, gradient-Seiten)\n";
        if (!empty($s['ar_type']) && $s['ar_type'] === 'popup') $e .= "- Opt-in als Popup-Modal\n";
        if (!empty($s['autoresponder_code'])) $e .= "- Autoresponder Embed: {$s['autoresponder_code']}\n";
        if (!empty($s['custom_images'])) $e .= "- Bilder: {$s['custom_images']}\n";
        return $e;
    }

    public function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', trim($c));
        $c = preg_replace('/\s*```$/m', '', $c);
        $p = json_decode($c, true);
        if (!$p && preg_match('/[\[\{][\s\S]*[\]\}]/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }
}
