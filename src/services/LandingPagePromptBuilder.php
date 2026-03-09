<?php
/**
 * glulando.de — Landing Page Prompt Builder v1.1
 * KI-Prompts, HTML-Generierung, Farbvorschlaege, Zielgruppen-Suggestions.
 * Extrahiert aus LandingPageWizardController + erweitert.
 */
namespace Glulando\Services;

class LandingPagePromptBuilder
{
    private AiService $ai;

    public function __construct(AiService $ai) { $this->ai = $ai; }

    public function suggestColors(int $w, array $s): array
    {
        $hint = '';
        if (!empty($s['rag_context'])) $hint = "\n\nKontext:\n{$s['rag_context']}";
        if (!empty($s['style_reference'])) $hint .= "\n\nReferenz:\n{$s['style_reference']}";
        try {
            $r = $this->ai->chat('NUR JSON: {"primary":"#hex","bg":"#hex","text":"#hex","font":"FontName","template":"modern"}.', [['role'=>'user','content'=>"Thema: \"{$s['topic']}\", ZG: {$s['audience']}, Typ: {$s['page_type']}{$hint}."]], '', $w, 0.8, 200);
            $p = $this->parseJson($r['content'] ?? '');
            if ($p && !empty($p['primary'])) return $p;
        } catch (\Throwable $e) {}
        return ['primary'=>'#2563EB','bg'=>'#FFFFFF','text'=>'#1E293B','font'=>'Inter','template'=>'modern'];
    }

    public function genStructure(array $s, int $w, string $ragCtx = ''): ?array
    {
        $p = "Textstruktur fuer {$s['page_type']}. Thema: \"{$s['topic']}\", ZG: {$s['audience']}, Input: {$s['content_input']}.\n{$ragCtx}\n"
            . "JSON: {\"pre_headline\":\"5-8 Woerter\",\"headline\":\"Hauptheadline\",\"subheadline\":\"1 Satz\","
            . "\"headline_variants\":[{\"pre\":\"...\",\"headline\":\"...\",\"sub\":\"...\"}×3],"
            . "\"benefits\":[\"...\"],\"pain_points\":[\"...\"],\"transformation\":\"...\",\"cta_text\":\"...\",\"optin_headline\":\"...\",\"optin_button\":\"...\"}";
        try {
            $r = $this->ai->chat('Conversion-Copywriter. NUR JSON. Deutsch. 3 Headline-Varianten: emotional, nutzenorientiert, neugierig.', [['role'=>'user','content'=>$p]], '', $w, 0.9, 1200);
            return $this->parseJson($r['content'] ?? '');
        } catch (\Throwable $e) {
            return ['headline'=>$s['topic'],'subheadline'=>'','benefits'=>['Schnell','Einfach','Effektiv'],'cta_text'=>'Jetzt starten',
                'headline_variants'=>[['pre'=>'Endlich','headline'=>$s['topic'],'sub'=>'Starte jetzt durch'],['pre'=>'Neu','headline'=>$s['topic'],'sub'=>'Dein Weg zum Erfolg'],['pre'=>'Exklusiv','headline'=>$s['topic'],'sub'=>'Jetzt entdecken']]];
        }
    }

    public function genHeadlineSupplement(string $headline, array $s, int $w): array
    {
        try {
            $r = $this->ai->chat('Conversion-Copywriter. NUR JSON: {"pre":"Pre-Headline 5-8 Woerter","sub":"Subheadline 1 Satz"}', [['role'=>'user','content'=>"Headline: \"{$headline}\"\nThema: {$s['topic']}\nZG: {$s['audience']}\nTyp: {$s['page_type']}"]], '', $w, 0.8, 200);
            return $this->parseJson($r['content'] ?? '') ?: [];
        } catch (\Throwable $e) { return []; }
    }

    /** Zielgruppen-Vorschlaege via KI */
    public function suggestAudiences(int $w, string $topic): array
    {
        try {
            $r = $this->ai->chat('NUR JSON-Array aus kurzen Strings. Keine Objekte.', [['role'=>'user','content'=>"4 Zielgruppen fuer: \"{$topic}\". NUR JSON: [\"...\",\"...\"]"]], '', $w, 0.9, 200);
            $x = $this->parseJson($r['content'] ?? '');
            if (!is_array($x)) return ['Coaches','Selbststaendige','Unternehmer','Einsteiger'];
            $flat = [];
            foreach (array_slice($x, 0, 4) as $item) {
                if (is_string($item)) { $flat[] = $item; continue; }
                if (is_array($item)) { foreach ($item as $v) { if (is_string($v) && mb_strlen($v) <= 40) { $flat[] = $v; break; } } }
            }
            return count($flat) > 0 ? $flat : ['Coaches','Selbststaendige','Unternehmer','Einsteiger'];
        } catch (\Throwable $e) { return ['Coaches','Selbststaendige','Unternehmer','Einsteiger']; }
    }

    /** Referenz-URL analysieren fuer Stil-Extraktion */
    public function extractStyleFromUrl(string $url, int $w): string
    {
        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_USERAGENT=>'Mozilla/5.0']);
            $html = curl_exec($ch); curl_close($ch);
            if (!$html) return '';
            $excerpt = mb_substr(strip_tags($html), 0, 2000);
            $r = $this->ai->chat('Analysiere Webseite. NUR JSON: {"colors":["#hex"],"fonts":["name"],"tone":"...","layout":"..."}', [['role'=>'user','content'=>"HTML:\n{$excerpt}"]], '', $w, 0.5, 300);
            return $r['content'] ?? '';
        } catch (\Throwable $e) { return ''; }
    }

    public function genHtml(array $s, int $w): string
    {
        $isO = ($s['page_type'] ?? '') === 'optin';
        $pre = $s['pre_headline'] ?? ''; $hl = $s['headline'] ?? $s['topic'] ?? '';
        $sub = $s['subheadline'] ?? ''; $benefits = $s['benefits'] ?? []; $pains = $s['pain_points'] ?? [];
        $transform = $s['transformation'] ?? ''; $cta = $s['cta_text'] ?? ($isO ? 'Jetzt eintragen' : 'Jetzt sichern');
        $trust = $s['trust'] ?? ''; $pri = $s['primary_color'] ?? '#2563EB'; $bg = $s['bg_color'] ?? '#FFFFFF';
        $txt = $s['text_color'] ?? '#1E293B'; $font = $s['font'] ?? 'Inter';

        $bList = implode("\n", array_map(fn($b) => "   - {$b}", $benefits));
        $pList = implode("\n", array_map(fn($p) => "   - {$p}", $pains));
        $extras = $this->buildExtras($s);
        $ragCtx = !empty($s['rag_context']) ? "\n\nWISSENSDATA — uebernimm Tonalitaet:\n{$s['rag_context']}\n" : '';
        $styleRef = !empty($s['style_reference']) ? "\nREFERENZ-STIL:\n{$s['style_reference']}\n" : '';

        $guide = $isO
            ? "Hero(Pre+Headline+Subheadline+Opt-in) → Problem(3 Pains) → Loesung → 3 Benefits(Icons) → Social Proof → Finaler CTA → Footer"
            : "Hero(Pre+Headline+Subheadline+CTA) → Problem(3 Pains) → Loesung(Vorher→Nachher) → Benefits(3-5) → Features → Social Proof(3 Testimonials) → Garantie → Preis/CTA → FAQ(Akkordeon) → Finaler CTA → Footer(/p/impressum|datenschutz|agb)";

        $prompt = "KOMPLETTE Landing Page als HTML+inline CSS+JS.\n\nTEXTE: Pre: \"{$pre}\" | H: \"{$hl}\" | Sub: \"{$sub}\"\nBenefits:\n{$bList}\nPain Points:\n{$pList}\nTransformation: \"{$transform}\" | CTA: \"{$cta}\" | Trust: \"{$trust}\"\n\n"
            . "DESIGN: Font: {$font} | Primary: {$pri} | BG: {$bg} | Text: {$txt} | Mobile-first, max-width:960px\n"
            . "SECTIONS (ALLE): {$guide}\nEXTRAS:\n{$extras}\n"
            . "Min 8 Sections, Benefits Grid, FAQ details/summary, CTA 3x, 800+ Woerter.\n{$ragCtx}{$styleRef}\nNUR HTML.";

        try {
            $r = $this->ai->chat('Elite-Webdesigner + Conversion-Copywriter. Min 8 Sections mit echtem Content. KEINE Platzhalter.', [['role'=>'user','content'=>$prompt]], '', $w, 0.7, 8000);
            $h = $r['content'] ?? ''; $h = preg_replace('/^```(?:html)?\s*/m', '', $h);
            return preg_replace('/\s*```$/m', '', trim($h));
        } catch (\Throwable $e) {
            return '<div style="max-width:960px;margin:0 auto;padding:60px 20px;text-align:center"><h1>' . htmlspecialchars($s['topic']) . '</h1><p>' . htmlspecialchars($s['subheadline'] ?? '') . '</p></div>';
        }
    }

    public function genTy(array $s, int $w): string
    {
        try {
            $r = $this->ai->chat('HTML only.', [['role'=>'user','content'=>"Danke-Seite. Thema:{$s['topic']}, P={$s['primary_color']},BG={$s['bg_color']},T={$s['text_color']},F={$s['font']}. Checkmark, Danke. max640px. NUR HTML."]], '', $w, 0.7, 2000);
            $h = $r['content'] ?? ''; $h = preg_replace('/^```(?:html)?\s*/m', '', $h);
            return preg_replace('/\s*```$/m', '', trim($h));
        } catch (\Throwable $e) { return '<div style="text-align:center;padding:80px 20px"><h1>✅ Vielen Dank!</h1></div>'; }
    }

    private function buildExtras(array $s): string
    {
        $e = '';
        if (!empty($s['animations'])) $e .= "- Scroll-Animationen: fadeInUp via IntersectionObserver\n";
        if (!empty($s['video']) && $s['video'] !== 'generate_later') $e .= "- Hero-Video: {$s['video']} (16:9 iframe)\n";
        if (!empty($s['countdown'])) $e .= "- Countdown-Timer: 24h, JS, HH:MM:SS\n";
        if (!empty($s['scarcity'])) $e .= "- Scarcity-Bar: pulsierender roter Dot\n";
        if (!empty($s['exit_popup'])) $e .= "- Exit-Intent Popup\n";
        if (!empty($s['mockup_url'])) $e .= "- 3D Box: <img src=\"{$s['mockup_url']}\" style=\"max-width:320px;margin:0 auto;display:block;filter:drop-shadow(0 20px 40px rgba(0,0,0,.2))\">\n";
        elseif (!empty($s['want_cover']) && $s['want_cover'] === '3d_box') $e .= "- CSS 3D-Produktbox\n";
        if (!empty($s['ar_type']) && $s['ar_type'] === 'popup') $e .= "- Opt-in als Popup\n";
        if (!empty($s['autoresponder_code'])) $e .= "- Autoresponder: {$s['autoresponder_code']}\n";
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
