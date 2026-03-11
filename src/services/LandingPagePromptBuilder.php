<?php
/**
 * glulando.de — Landing Page Prompt Builder v1.2
 * v1.2 — genPageData() generates page_data JSON for Page Builder (editable)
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
            . "\"headline_variants\":[{\"pre\":\"...\",\"headline\":\"...\",\"sub\":\"...\"}x3],"
            . "\"benefits\":[\"...\"],\"pain_points\":[\"...\"],\"transformation\":\"...\",\"cta_text\":\"...\","
            . "\"testimonials\":[{\"quote\":\"...\",\"author\":\"...\"}x3],"
            . "\"faq\":[{\"q\":\"...\",\"a\":\"...\"}x4],"
            . "\"optin_headline\":\"...\",\"optin_button\":\"...\"}";
        try {
            $r = $this->ai->chat('Conversion-Copywriter. NUR JSON. Deutsch. 3 Headline-Varianten: emotional, nutzenorientiert, neugierig. 3 Testimonials. 4 FAQ.', [['role'=>'user','content'=>$p]], '', $w, 0.9, 2000);
            return $this->parseJson($r['content'] ?? '');
        } catch (\Throwable $e) {
            return ['headline'=>$s['topic'],'subheadline'=>'','benefits'=>['Schnell','Einfach','Effektiv'],'cta_text'=>'Jetzt starten',
                'headline_variants'=>[['pre'=>'Endlich','headline'=>$s['topic'],'sub'=>'Starte jetzt durch'],['pre'=>'Neu','headline'=>$s['topic'],'sub'=>'Dein Weg zum Erfolg'],['pre'=>'Exklusiv','headline'=>$s['topic'],'sub'=>'Jetzt entdecken']],
                'testimonials'=>[['quote'=>'Absolut empfehlenswert!','author'=>'Kunde'],['quote'=>'Hat mein Business veraendert.','author'=>'Teilnehmer'],['quote'=>'Beste Investition.','author'=>'Anwenderin']],
                'faq'=>[['q'=>'Fuer wen ist das geeignet?','a'=>'Fuer alle, die Ergebnisse wollen.'],['q'=>'Gibt es eine Garantie?','a'=>'Ja, 30 Tage Geld-zurueck-Garantie.']]];
        }
    }

    public function genHeadlineSupplement(string $headline, array $s, int $w): array
    {
        try {
            $r = $this->ai->chat('Conversion-Copywriter. NUR JSON: {"pre":"Pre-Headline 5-8 Woerter","sub":"Subheadline 1 Satz"}', [['role'=>'user','content'=>"Headline: \"{$headline}\"\nThema: {$s['topic']}\nZG: {$s['audience']}\nTyp: {$s['page_type']}"]], '', $w, 0.8, 200);
            return $this->parseJson($r['content'] ?? '') ?: [];
        } catch (\Throwable $e) { return []; }
    }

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

    // ═══ PAGE DATA BUILDER (for Page Builder JSON) ═══

    /**
     * Generates page_data JSON for the Visual Page Builder.
     * Uses wizard state data (headlines, benefits, pains, testimonials, faq)
     * to build editable sections with proper element types.
     */
    public function genPageData(array $s): array
    {
        $isO = ($s['page_type'] ?? '') === 'optin';
        $pri = $s['primary_color'] ?? '#2563EB';
        $bg = $s['bg_color'] ?? '#FFFFFF';
        $txt = $s['text_color'] ?? '#1E293B';
        $font = $s['font'] ?? 'Inter';
        $pre = $s['pre_headline'] ?? '';
        $hl = $s['headline'] ?? $s['topic'] ?? '';
        $sub = $s['subheadline'] ?? '';
        $cta = $s['cta_text'] ?? ($isO ? 'Jetzt eintragen' : 'Jetzt sichern');
        $benefits = $s['benefits'] ?? [];
        $pains = $s['pain_points'] ?? [];
        $transform = $s['transformation'] ?? '';
        $testimonials = $s['testimonials'] ?? [];
        $faq = $s['faq'] ?? [];
        $altBg = $this->altBg($bg);

        $sections = [];

        // 1. HERO
        $heroEls = [];
        if ($pre) $heroEls[] = $this->el('text', ['text'=>$pre], ['fontSize'=>'14px','fontWeight'=>'600','color'=>$pri,'textAlign'=>'center','margin'=>'0 0 8px']);
        $heroEls[] = $this->el('headline', ['text'=>$hl,'tag'=>'h1'], ['fontSize'=>'42px','fontWeight'=>'800','textAlign'=>'center','color'=>$txt,'lineHeight'=>'1.15']);
        if ($sub) $heroEls[] = $this->el('text', ['text'=>$sub], ['fontSize'=>'18px','textAlign'=>'center','color'=>$txt.'aa','margin'=>'16px auto 0','maxWidth'=>'640px','lineHeight'=>'1.7']);
        if (!empty($s['video']) && $s['video'] !== 'generate_later') {
            $heroEls[] = $this->el('spacer', ['height'=>'24px']);
            $heroEls[] = $this->el('video', ['embedUrl'=>$s['video']]);
        }
        if (!empty($s['mockup_url'])) {
            $heroEls[] = $this->el('spacer', ['height'=>'24px']);
            $heroEls[] = $this->el('image', ['src'=>$s['mockup_url'],'alt'=>$s['topic'],'borderRadius'=>'16px'], ['maxWidth'=>'360px','margin'=>'0 auto']);
        }
        $heroEls[] = $this->el('spacer', ['height'=>'24px']);
        if ($isO) {
            $heroEls[] = $this->el('email_optin', ['headline'=>$s['optin_headline'] ?? 'Jetzt kostenlos eintragen','subline'=>'','btn_text'=>$s['optin_button'] ?? $cta,'btn_color'=>$pri,'placeholder'=>'Deine E-Mail Adresse','name_field'=>false]);
        } else {
            $heroEls[] = $this->el('button', ['text'=>$cta,'url'=>'#preis'], ['bgColor'=>$pri,'color'=>'#fff','padding'=>'16px 40px','borderRadius'=>'12px','fontSize'=>'18px','textAlign'=>'center']);
        }
        $sections[] = $this->sec($bg, '80px 0', [$this->col('1', $heroEls)]);

        // 2. TRUST BADGES
        $sections[] = $this->sec($altBg, '32px 0', [$this->col('1', [
            $this->el('trust_badges', ['badges'=>[
                ['icon'=>'fa-shield-alt','label'=>'SSL gesichert'],['icon'=>'fa-undo','label'=>'Geld-zurueck-Garantie'],
                ['icon'=>'fa-lock','label'=>'Sichere Zahlung'],['icon'=>'fa-headset','label'=>'Persoenlicher Support']
            ],'variant'=>'banner','icon_color'=>$pri])
        ])]);

        // 3. PROBLEM
        if (!empty($pains)) {
            $painItems = array_map(fn($p) => ['text'=>$p], $pains);
            $sections[] = $this->sec($bg, '60px 0', [$this->col('1', [
                $this->el('headline', ['text'=>'Kommt dir das bekannt vor?','tag'=>'h2'], ['fontSize'=>'30px','fontWeight'=>'700','textAlign'=>'center','color'=>$txt]),
                $this->el('spacer', ['height'=>'20px']),
                $this->el('list', ['items'=>$painItems,'icon'=>"\u274C"], ['fontSize'=>'16px','maxWidth'=>'620px','margin'=>'0 auto'])
            ])]);
        }

        // 4. TRANSFORMATION / LOESUNG
        if ($transform) {
            $sections[] = $this->sec($altBg, '60px 0', [$this->col('1', [
                $this->el('headline', ['text'=>'Die Loesung','tag'=>'h2'], ['fontSize'=>'30px','fontWeight'=>'700','textAlign'=>'center','color'=>$txt]),
                $this->el('text', ['text'=>$transform], ['fontSize'=>'17px','textAlign'=>'center','color'=>$txt.'bb','maxWidth'=>'640px','margin'=>'16px auto 0','lineHeight'=>'1.7'])
            ])]);
        }

        // 5. BENEFITS
        if (!empty($benefits)) {
            $benefitItems = array_map(fn($b) => ['text'=>$b], $benefits);
            $sections[] = $this->sec($bg, '60px 0', [$this->col('1', [
                $this->el('headline', ['text'=>'Das bekommst du','tag'=>'h2'], ['fontSize'=>'30px','fontWeight'=>'700','textAlign'=>'center','color'=>$txt,'margin'=>'0 0 28px']),
                $this->el('list', ['items'=>$benefitItems,'icon'=>"\u2713"], ['fontSize'=>'16px','maxWidth'=>'620px','margin'=>'0 auto'])
            ])]);
        }

        // 6. TESTIMONIALS
        if (!empty($testimonials)) {
            $testEls = [$this->el('headline', ['text'=>'Das sagen unsere Kunden','tag'=>'h2'], ['fontSize'=>'28px','fontWeight'=>'700','textAlign'=>'center','color'=>$txt,'margin'=>'0 0 24px'])];
            foreach (array_slice($testimonials, 0, 3) as $t) {
                $testEls[] = $this->el('testimonial', ['quote'=>$t['quote']??'','author'=>$t['author']??'','rating'=>5], ['maxWidth'=>'620px','margin'=>'0 auto 16px']);
            }
            $sections[] = $this->sec($altBg, '60px 0', [$this->col('1', $testEls)]);
        }

        // 7. COUNTDOWN (optional)
        if (!empty($s['countdown'])) {
            $sections[] = $this->sec($bg, '40px 0', [$this->col('1', [
                $this->el('countdown', ['label'=>'Angebot endet in:','variant'=>'urgent','layout'=>'default','duration_hours'=>24,'duration_minutes'=>0])
            ])]);
        }

        // 8. PRICE / CTA (Salespage) or OPTIN repeat
        if (!$isO) {
            $sections[] = $this->sec($bg, '60px 0', [$this->col('1', [
                $this->el('price_box', ['title'=>$s['topic']??'Premium','price'=>$s['price']??'','features'=>$benefits,'buttonText'=>$cta,'buttonUrl'=>'#'], ['maxWidth'=>'420px','margin'=>'0 auto'])
            ])]);
        } else {
            $sections[] = $this->sec($pri, '60px 0', [$this->col('1', [
                $this->el('headline', ['text'=>'Bereit loszulegen?','tag'=>'h2'], ['fontSize'=>'32px','fontWeight'=>'800','textAlign'=>'center','color'=>'#ffffff']),
                $this->el('spacer', ['height'=>'16px']),
                $this->el('email_optin', ['headline'=>'','subline'=>'','btn_text'=>$cta,'btn_color'=>'#ffffff','placeholder'=>'Deine E-Mail','name_field'=>false])
            ])]);
        }

        // 9. GUARANTEE
        $sections[] = $this->sec($altBg, '48px 0', [$this->col('1', [
            $this->el('icon', ['icon'=>'fa-shield-alt'], ['fontSize'=>'48px','textAlign'=>'center','color'=>$pri]),
            $this->el('headline', ['text'=>'100% Zufriedenheitsgarantie','tag'=>'h3'], ['fontSize'=>'22px','fontWeight'=>'700','textAlign'=>'center','color'=>$txt,'margin'=>'12px 0 8px']),
            $this->el('text', ['text'=>'Teste alles risikofrei. Wenn du nicht zufrieden bist, bekommst du dein Geld zurueck.'], ['fontSize'=>'15px','textAlign'=>'center','color'=>$txt.'aa','maxWidth'=>'500px','margin'=>'0 auto'])
        ])]);

        // 10. FAQ
        if (!empty($faq)) {
            $faqItems = array_map(fn($f) => ['question'=>$f['q']??$f['question']??'','answer'=>$f['a']??$f['answer']??''], $faq);
            $sections[] = $this->sec($bg, '60px 0', [$this->col('1', [
                $this->el('headline', ['text'=>'Haeufige Fragen','tag'=>'h2'], ['fontSize'=>'28px','fontWeight'=>'700','textAlign'=>'center','color'=>$txt,'margin'=>'0 0 24px']),
                $this->el('faq', ['items'=>$faqItems], ['maxWidth'=>'700px','margin'=>'0 auto'])
            ])]);
        }

        // 11. FINAL CTA
        $sections[] = $this->sec($pri, '60px 0', [$this->col('1', [
            $this->el('headline', ['text'=>'Worauf wartest du?','tag'=>'h2'], ['fontSize'=>'32px','fontWeight'=>'800','textAlign'=>'center','color'=>'#ffffff']),
            $this->el('text', ['text'=>'Starte jetzt und sichere dir deinen Platz.'], ['fontSize'=>'16px','textAlign'=>'center','color'=>'#ffffffcc','margin'=>'8px auto 24px']),
            $isO
                ? $this->el('email_optin', ['headline'=>'','btn_text'=>$cta,'btn_color'=>'#ffffff','placeholder'=>'Deine E-Mail'])
                : $this->el('button', ['text'=>$cta,'url'=>'#preis'], ['bgColor'=>'#ffffff','color'=>$pri,'padding'=>'16px 40px','borderRadius'=>'12px','fontSize'=>'18px','textAlign'=>'center'])
        ])]);

        return [
            'globalStyles' => [
                'primaryColor' => $pri,
                'bgColor' => $bg,
                'textColor' => $txt,
                'fontFamily' => $font
            ],
            'sections' => $sections
        ];
    }

    // ═══ PAGE DATA HELPERS ═══

    private function el(string $type, array $content = [], array $styles = []): array
    {
        return ['id' => 'e_' . substr(uniqid(), -6), 'type' => $type, 'content' => $content, 'styles' => $styles];
    }

    private function sec(string $bg, string $padding, array $columns): array
    {
        return ['id' => 's_' . substr(uniqid(), -6), 'bg' => $bg, 'padding' => $padding, 'bgImage' => '', 'columns' => $columns];
    }

    private function col(string $width, array $elements): array
    {
        return ['id' => 'c_' . substr(uniqid(), -6), 'width' => $width, 'elements' => $elements];
    }

    private function altBg(string $bg): string
    {
        return ($bg === '#FFFFFF' || $bg === '#ffffff' || $bg === '#FFF' || $bg === '#fff') ? '#f8fafc' : '#ffffff';
    }

    // ═══ LEGACY HTML GENERATION (kept for backward compat) ═══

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
        $ragCtx = !empty($s['rag_context']) ? "\n\nWISSENSDATA:\n{$s['rag_context']}\n" : '';
        $styleRef = !empty($s['style_reference']) ? "\nREFERENZ-STIL:\n{$s['style_reference']}\n" : '';
        $guide = $isO
            ? "Hero(Pre+Headline+Subheadline+Opt-in) -> Problem(3 Pains) -> Loesung -> 3 Benefits(Icons) -> Social Proof -> Finaler CTA -> Footer"
            : "Hero(Pre+Headline+Subheadline+CTA) -> Problem(3 Pains) -> Loesung -> Benefits(3-5) -> Social Proof(3 Testimonials) -> Garantie -> Preis/CTA -> FAQ -> Finaler CTA -> Footer";
        $prompt = "KOMPLETTE Landing Page als HTML+inline CSS+JS.\n\nTEXTE: Pre: \"{$pre}\" | H: \"{$hl}\" | Sub: \"{$sub}\"\nBenefits:\n{$bList}\nPain Points:\n{$pList}\nTransformation: \"{$transform}\" | CTA: \"{$cta}\" | Trust: \"{$trust}\"\n\n"
            . "DESIGN: Font: {$font} | Primary: {$pri} | BG: {$bg} | Text: {$txt} | Mobile-first, max-width:960px\n"
            . "SECTIONS: {$guide}\nEXTRAS:\n{$extras}\nMin 8 Sections.\n{$ragCtx}{$styleRef}\nNUR HTML.";
        try {
            $r = $this->ai->chat('Elite-Webdesigner + Conversion-Copywriter. Min 8 Sections. KEINE Platzhalter.', [['role'=>'user','content'=>$prompt]], '', $w, 0.7, 8000);
            $h = $r['content'] ?? ''; $h = preg_replace('/^```(?:html)?\s*/m', '', $h);
            return preg_replace('/\s*```$/m', '', trim($h));
        } catch (\Throwable $e) {
            return '<div style="max-width:960px;margin:0 auto;padding:60px 20px;text-align:center"><h1>' . htmlspecialchars($s['topic']) . '</h1></div>';
        }
    }

    public function genTy(array $s, int $w): string
    {
        try {
            $r = $this->ai->chat('HTML only.', [['role'=>'user','content'=>"Danke-Seite. Thema:{$s['topic']}, P={$s['primary_color']},BG={$s['bg_color']},T={$s['text_color']},F={$s['font']}. Checkmark, Danke. max640px. NUR HTML."]], '', $w, 0.7, 2000);
            $h = $r['content'] ?? ''; $h = preg_replace('/^```(?:html)?\s*/m', '', $h);
            return preg_replace('/\s*```$/m', '', trim($h));
        } catch (\Throwable $e) { return '<div style="text-align:center;padding:80px 20px"><h1>Vielen Dank!</h1></div>'; }
    }

    private function buildExtras(array $s): string
    {
        $e = '';
        if (!empty($s['animations'])) $e .= "- Scroll-Animationen\n";
        if (!empty($s['video']) && $s['video'] !== 'generate_later') $e .= "- Hero-Video: {$s['video']}\n";
        if (!empty($s['countdown'])) $e .= "- Countdown-Timer: 24h\n";
        if (!empty($s['scarcity'])) $e .= "- Scarcity-Bar\n";
        if (!empty($s['exit_popup'])) $e .= "- Exit-Intent Popup\n";
        if (!empty($s['mockup_url'])) $e .= "- 3D Box: {$s['mockup_url']}\n";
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
