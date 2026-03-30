<?php
/**
 * glulando.de — Landing Page KI Controller v2.4
 * v2.4: Credit-Abzug pro generiertem Bild (lp_ki_image = 2 Credits)
 * v2.3: + Automatische Bildgenerierung via ImageService (Fal.ai / DALL-E)
 * v2.2: FIX — 'desc' reserved keyword → 'doc_desc' als Alias
 * v2.1: Credit-Abzug bei allen KI-Aktionen (webapp_credits)
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\ImageService;

class LandingPageKiController
{
    private Database $db;
    private CreditService $credits;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
    }

    private function chargeCredits(int $wid, string $featureKey, string $description): void
    {
        if (!$this->credits->webappHasCredits($wid, $this->credits->getCost($featureKey, $wid))) {
            $bal  = $this->credits->getWebappBalance($wid);
            $need = $this->credits->getCost($featureKey, $wid);
            Response::error("Nicht genug Credits. Ben\u00f6tigt: {$need}, Vorhanden: {$bal}. Bitte Credits aufladen.", 402);
            exit;
        }
        $this->credits->deductWebapp($wid, $featureKey, $description);
    }

    /** Soft-Check: Credits für Bild abziehen, false wenn nicht genug */
    private function tryChargeImage(int $wid): bool
    {
        $cost = $this->credits->getCost('lp_ki_image', $wid);
        if (!$this->credits->webappHasCredits($wid, $cost)) return false;
        try {
            $this->credits->deductWebapp($wid, 'lp_ki_image', 'KI Bild f\u00fcr Landing Page generiert');
            return true;
        } catch (\Throwable $e) { return false; }
    }

    public function generate(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0; $uid = $GLOBALS['auth_user']->sub ?? 0;
        $in  = json_decode(file_get_contents('php://input'), true) ?: [];
        $this->chargeCredits($wid, 'lp_ki_generate', 'KI Landing Page Blueprint generiert');
        $blueprint = $in['blueprint'] ?? 'landing'; $goal = $in['goal'] ?? 'sales';
        $colors = $in['colors'] ?? []; $title = trim($in['title'] ?? 'KI-Seite');
        $pri = $colors['primary'] ?? '#8b5cf6'; $bg = $colors['bg'] ?? '#ffffff'; $txt = $colors['text'] ?? '#1f2937';
        $ctx = $this->getAdminContext($wid);
        $content = $this->generateContent($ctx, $blueprint, $goal, $wid);
        $alt = in_array($bg, ['#ffffff','#fffbeb','#f0fdf4','#faf5ff']) ? '#f8fafc' : $bg;
        $sections = $this->buildSections($content, $blueprint, $pri, $bg, $txt, $alt);
        $sections = $this->injectImages($sections, $ctx, $wid);
        $pageData = ['sections'=>$sections,'globalStyles'=>['primaryColor'=>$pri,'bgColor'=>$bg,'textColor'=>$txt,'fontFamily'=>'Inter']];
        $slug = 'ki-'.substr(md5(microtime()),0,8);
        $id = $this->db->insert("INSERT INTO landing_pages (webapp_id,title,slug,page_type,page_data,status,publish_count,created_by,created_at) VALUES (?,?,?,'salespage',?,'draft',0,?,NOW())",[$wid,$title,$slug,json_encode($pageData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$uid]);
        Response::success(['id'=>$id,'slug'=>$slug,'ki'=>true]);
    }

    public function fillSection(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $this->chargeCredits($wid, 'lp_ki_fill', 'KI Section bef\u00fcllt');
        $secType = $in['sectionType'] ?? 'hero'; $colors = $in['colors'] ?? [];
        $pri = $colors['primary'] ?? '#8b5cf6'; $bg = $colors['bg'] ?? '#ffffff'; $txt = $colors['text'] ?? '#1f2937';
        $alt = in_array($bg, ['#ffffff','#fffbeb','#f0fdf4','#faf5ff']) ? '#f8fafc' : $bg;
        $ctx = $this->getAdminContext($wid);
        $content = $this->generateSectionContent($ctx, $secType, $wid);
        $section = $this->buildSection($secType, $content, $pri, $bg, $txt, $alt);
        if ($section) $section = $this->injectImagesInSection($section, $secType, $ctx, $wid);
        Response::success(['section'=>$section]);
    }

    public function improveText(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $text = trim($in['text'] ?? ''); $action = $in['action'] ?? 'improve';
        if (empty($text)) { Response::error('Text fehlt', 400); return; }
        $this->chargeCredits($wid, 'lp_ki_improve', 'KI Text verbessert');
        $ai = new AiService(); $model = $ai->resolveModel($wid, 'content');
        $prompts = [
            'shorter'  => "K\u00fcrze diesen Text auf max. 70%. Nur den Text:\n\n{$text}",
            'stronger' => "Mache diesen Text conversion-st\u00e4rker. Nur den Text:\n\n{$text}",
            'variants' => "3 starke Varianten. NUR JSON-Array: [\"V1\",\"V2\",\"V3\"]\n\nOriginal: {$text}",
            'improve'  => "Verbessere f\u00fcr maximale Conversion.\n\nText: {$text}",
        ];
        try {
            $r = $ai->chat('Du bist ein Conversion-Texter. Antworte nur mit dem Text.',[['role'=>'user','content'=>$prompts[$action]??$prompts['improve']]],$model,$wid,0.8,600);
            $content = trim($r['content'] ?? '');
            if ($action === 'variants') {
                $raw = preg_replace('/^```json|^```|```$/m', '', $content);
                $vars = json_decode(trim($raw), true);
                Response::success(['variants'=>is_array($vars)?$vars:[$content]]);
            } else { Response::success(['text'=>$content]); }
        } catch (\Throwable $e) { Response::error('KI-Fehler', 500); }
    }

    public function analyzeConversion(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $pageData = $in['pageData'] ?? [];
        if (empty($pageData['sections'])) { Response::error('Keine Sections', 400); return; }
        $this->chargeCredits($wid, 'lp_ki_analyze', 'KI Conversion-Analyse');
        $ctx = $this->getAdminContext($wid);
        $summary = $this->buildPageSummary($pageData);
        $ai = new AiService(); $model = $ai->resolveModel($wid, 'content');
        $prompt = "Analysiere diese Landing Page.\nAdmin: {$ctx}\nSeite:\n{$summary}\n\nNUR JSON:\n{\"score\":85,\"summary\":\"Kurze Bewertung\",\"strengths\":[\"...\"],\"issues\":[{\"severity\":\"high\",\"title\":\"...\",\"fix\":\"...\"}],\"missing_sections\":[\"...\"]}";
        try {
            $r = $ai->chat('Du bist ein Landing Page Conversion-Experte.',[['role'=>'user','content'=>$prompt]],$model,$wid,0.5,1000);
            $raw = preg_replace('/^```json|^```|```$/m','',trim($r['content']??''));
            $analysis = json_decode(trim($raw), true) ?: ['score'=>70,'summary'=>'Analyse nicht verf\u00fcgbar','strengths'=>[],'issues'=>[],'missing_sections'=>[]];
            Response::success(['analysis'=>$analysis]);
        } catch (\Throwable $e) { Response::error('KI-Fehler', 500); }
    }

    public function copilotChat(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $message = trim($in['message'] ?? ''); $pageData = $in['pageData'] ?? [];
        if (empty($message)) { Response::error('Nachricht fehlt', 400); return; }
        $this->chargeCredits($wid, 'lp_ki_copilot', 'KI Copilot Chat');
        $ctx = $this->getAdminContext($wid);
        $summary = $this->buildPageSummary($pageData);
        $ai = new AiService(); $model = $ai->resolveModel($wid, 'content');
        $sys = "Du bist ein Page Builder Assistent. Admin-Kontext: {$ctx}\nAktuelle Seite:\n{$summary}\n\nHilf konkret. Wenn m\u00f6glich antworte mit einer JSON-Aktion:\n{\"action\":\"update_element\",\"si\":0,\"ci\":0,\"ei\":0,\"content\":{\"text\":\"Neuer Text\"}}\nOder ohne Aktion wenn du nur Rat gibst.";
        try {
            $r = $ai->chat($sys,[['role'=>'user','content'=>$message]],$model,$wid,0.8,800);
            $reply = trim($r['content'] ?? 'Keine Antwort');
            $action = null;
            if (str_contains($reply, '"action"')) {
                try { $decoded = json_decode($reply, true); if (is_array($decoded) && isset($decoded['action'])) { $action = $decoded; $reply = '\u00c4nderung wird ausgef\u00fchrt...'; } } catch (\Throwable $ignore) {}
            }
            Response::success(['reply'=>$reply,'action'=>$action]);
        } catch (\Throwable $e) { Response::error('KI-Fehler', 500); }
    }

    // ─── Bild-Injection mit Credit-Abzug ────────────────────────────────────
    private function injectImages(array $sections, string $ctx, int $wid): array
    {
        $imgService = new ImageService();
        $imgTypes = ['hero', 'about', 'portfolio', 'products'];
        $generated = 0;

        foreach ($sections as &$sec) {
            if ($generated >= 2) break;
            foreach ($sec['columns'] ?? [] as &$col) {
                foreach ($col['elements'] ?? [] as &$el) {
                    if (($el['type'] ?? '') !== 'image' || !empty($el['content']['src'])) continue;
                    $secType = $this->detectSectionType($sec);
                    if (!in_array($secType, $imgTypes)) continue;
                    if (!$this->tryChargeImage($wid)) break 3; // Keine Credits mehr

                    $prompt = $imgService->buildPromptForSection($secType, $ctx);
                    $url = $imgService->generate($wid, $prompt);
                    if ($url) { $el['content']['src'] = $url; $generated++; }
                }
            }
        }
        return $sections;
    }

    private function injectImagesInSection(array $section, string $secType, string $ctx, int $wid): array
    {
        $imgTypes = ['hero', 'about', 'portfolio', 'products'];
        if (!in_array($secType, $imgTypes)) return $section;

        $imgService = new ImageService();
        foreach ($section['columns'] ?? [] as &$col) {
            foreach ($col['elements'] ?? [] as &$el) {
                if (($el['type'] ?? '') !== 'image' || !empty($el['content']['src'])) continue;
                if (!$this->tryChargeImage($wid)) break 2;

                $prompt = $imgService->buildPromptForSection($secType, $ctx);
                $url = $imgService->generate($wid, $prompt);
                if ($url) $el['content']['src'] = $url;
                break 2;
            }
        }
        return $section;
    }

    private function detectSectionType(array $sec): string
    {
        foreach ($sec['columns'] ?? [] as $col) {
            foreach ($col['elements'] ?? [] as $el) {
                $t = $el['type'] ?? '';
                if ($t === 'image') return 'hero';
                if ($t === 'testimonial') return 'testimonials';
                if ($t === 'faq') return 'faq';
                if ($t === 'price_box') return 'price_box';
            }
        }
        return 'generic';
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────
    private function getAdminContext(int $wid): string
    {
        $webapp = $this->db->queryOne("SELECT name FROM webapps WHERE id=? LIMIT 1", [$wid]);
        $docs   = $this->db->query("SELECT title, COALESCE(description,'') AS doc_desc FROM webapp_documents WHERE webapp_id=? LIMIT 5", [$wid]);
        $skill  = $this->db->queryOne("SELECT name, description FROM webapp_skills WHERE webapp_id=? LIMIT 1", [$wid]);
        $ctx = '';
        if ($webapp) $ctx .= "Business: {$webapp->name}. ";
        if ($skill)  $ctx .= "Nische: {$skill->name}. {$skill->description} ";
        foreach ($docs as $d) { if ($d->title) $ctx .= "{$d->title}: {$d->doc_desc} "; }
        return trim($ctx) ?: 'Online-Coaching';
    }

    private function buildPageSummary(array $pd): string
    {
        $lines = [];
        foreach ($pd['sections'] ?? [] as $i => $sec) {
            $types = [];
            foreach ($sec['columns'] ?? [] as $col) {
                foreach ($col['elements'] ?? [] as $el) {
                    $t = $el['type'] ?? '?'; $pv = $el['content']['text'] ?? $el['content']['title'] ?? '';
                    $types[] = $t.($pv ? '("'.mb_substr($pv,0,30).'")' : '');
                }
            }
            $lines[] = 'Sec '.($i+1).': '.implode(', ',$types);
        }
        return implode("\n",$lines) ?: 'Leere Seite';
    }

    private function generateSectionContent(string $ctx, string $secType, int $wid): array
    {
        $ai = new AiService(); $model = $ai->resolveModel($wid,'content');
        $p = ["hero"=>"Headline, Subheadline, CTA f\u00fcr: {$ctx}. JSON: {\"headline\":\"...\",\"subheadline\":\"...\",\"cta\":\"...\"}","benefits"=>"4 Vorteile f\u00fcr: {$ctx}. JSON: {\"benefits\":[\"...\",\"...\",\"...\",\"...\"]}","faq"=>"5 Fragen+Antworten f\u00fcr: {$ctx}. JSON: {\"faq\":[{\"q\":\"?\",\"a\":\".\"}]}","testimonials"=>"1 Testimonial f\u00fcr: {$ctx}. JSON: {\"quote\":\"...\",\"author\":\"...\"}","price_box"=>"Paket f\u00fcr: {$ctx}. JSON: {\"price_title\":\"...\",\"price\":\"\u20ac97\",\"price_features\":[\"...\"]}","cta"=>"CTA f\u00fcr: {$ctx}. JSON: {\"cta\":\"...\",\"subheadline\":\"...\"}","problem"=>"Problem f\u00fcr: {$ctx}. JSON: {\"headline\":\"...\",\"problem\":\"...\"}"];
        try {
            $r = $ai->chat('Antworte AUSSCHLIESSLICH als valides JSON ohne Markdown.',[['role'=>'user','content'=>$p[$secType]??"Content f\u00fcr '{$secType}': {$ctx}"]],$model,$wid,0.7,600);
            $raw = preg_replace('/^```json|^```|```$/m','',trim($r['content']??''));
            $data = json_decode(trim($raw),true);
            if (is_array($data)) return $data;
        } catch (\Throwable $e) { error_log("KI fillSection: ".$e->getMessage()); }
        return $this->defaultContent('landing');
    }

    private function generateContent(string $ctx, string $bp, string $goal, int $wid): array
    {
        $ai = new AiService(); $model = $ai->resolveModel($wid,'content');
        $user = "Texte f\u00fcr {$bp}-Landing Page (Ziel: {$goal}).\nKontext: {$ctx}\n\nJSON:\n{\"headline\":\"H1\",\"subheadline\":\"Sub\",\"problem\":\"...\",\"benefits\":[\"...\"],\"cta\":\"...\",\"testimonial_quote\":\"...\",\"testimonial_author\":\"Name\",\"faq\":[{\"q\":\"?\",\"a\":\".\"}],\"price\":\"\u20ac97\",\"price_title\":\"Paket\",\"price_features\":[\"...\"]}";
        try {
            $r = $ai->chat('Conversion-Copywriter. Nur JSON ohne Markdown.',[['role'=>'user','content'=>$user]],$model,$wid,0.7,1500);
            $raw = preg_replace('/^```json|^```|```$/m','',trim($r['content']??''));
            $data = json_decode(trim($raw),true);
            if (is_array($data) && !empty($data['headline'])) return $data;
        } catch (\Throwable $e) { error_log("KI generate: ".$e->getMessage()); }
        return $this->defaultContent($bp);
    }

    private function buildSections(array $c, string $bp, string $pri, string $bg, string $txt, string $alt): array
    {
        $maps=['fitness'=>['hero','problem','video','benefits','testimonials','price_box','faq','cta'],'business'=>['hero','problem','benefits','chapters','testimonials','price_box','guarantee','faq','cta'],'webinar'=>['hero','countdown','benefits','testimonials','cta','faq'],'therapie'=>['hero','about','benefits','testimonials','booking','faq'],'ecommerce'=>['hero','products','benefits','testimonials','cta'],'creator'=>['hero','portfolio','about','cta'],'berater'=>['hero','services','cases','testimonials','contact']];
        return array_values(array_filter(array_map(fn($n)=>$this->buildSection($n,$c,$pri,$bg,$txt,$alt),$maps[$bp]??['hero','benefits','price_box','faq','cta'])));
    }

    private function el(string $type,array $c,array $s=[]): array { return ['id'=>'e_'.substr(md5(microtime().rand()),0,6),'type'=>$type,'content'=>$c,'styles'=>$s]; }
    private function col(string $w,array $e): array { return ['id'=>'c_'.substr(md5(microtime().rand()),0,6),'width'=>$w,'elements'=>$e]; }
    private function sec(string $bg,array $cols,string $pad='60px 0'): array { return ['id'=>'s_'.substr(md5(microtime().rand()),0,6),'bg'=>$bg,'padding'=>$pad,'bgImage'=>'','columns'=>$cols]; }

    private function buildSection(string $n, array $c, string $pri, string $bg, string $txt, string $alt): ?array
    {
        $h2 = fn($t) => $this->el('headline',['text'=>$t,'tag'=>'h2'],['fontSize'=>'30px','fontWeight'=>'700','textAlign'=>'center','color'=>$txt,'margin'=>'0 0 24px']);
        $tx = fn($t) => $this->el('text',['text'=>$t],['fontSize'=>'16px','textAlign'=>'center','color'=>$txt.'aa','maxWidth'=>'640px','margin'=>'12px auto']);
        $btn = fn($t,$b2=null,$c2='#fff') => $this->el('button',['text'=>$t,'url'=>'#'],['bgColor'=>$b2??$pri,'color'=>$c2,'padding'=>'16px 36px','borderRadius'=>'12px','fontSize'=>'17px']);
        $hl=$c['headline']??'Deine \u00dcberschrift'; $sub=$c['subheadline']??'Beschreibe dein Angebot.'; $cta=$c['cta']??'Jetzt starten';
        $benefits=$c['benefits']??['Vorteil 1','Vorteil 2','Vorteil 3'];
        $faq=$c['faq']??[['q'=>'Frage?','a'=>'Antwort.']];
        return match($n) {
            'hero'         => $this->sec($bg,[$this->col('1/2',[$this->el('headline',['text'=>$hl,'tag'=>'h1'],['fontSize'=>'42px','fontWeight'=>'800','color'=>$txt,'lineHeight'=>'1.15']),$tx($sub),$btn($cta)]),$this->col('1/2',[$this->el('image',['src'=>'','alt'=>'Hero Bild','borderRadius'=>'16px'],['maxWidth'=>'100%'])])],'80px 0'),
            'problem'      => $this->sec($alt,[$this->col('1',[$h2($c['headline']??'Das Problem'),$tx($c['problem']??'Beschreibe das Problem.')])]),
            'benefits'     => $this->sec($alt,[$this->col('1',[$h2('Das bekommst du'),$this->el('list',['items'=>$benefits,'icon'=>"\u2713"],['fontSize'=>'16px','maxWidth'=>'620px','margin'=>'0 auto'])])]),
            'testimonials' => $this->sec($bg,[$this->col('1',[$h2('Das sagen unsere Kunden'),$this->el('testimonial',['quote'=>$c['testimonial_quote']??'Super!','author'=>$c['testimonial_author']??'Max M.','rating'=>5],['maxWidth'=>'620px','margin'=>'0 auto'])])]),
            'price_box'    => $this->sec($alt,[$this->col('1',[$this->el('price_box',['title'=>$c['price_title']??'Paket','price'=>$c['price']??'\u20ac97','features'=>$c['price_features']??['Feature 1','Feature 2'],'buttonText'=>$cta,'buttonUrl'=>'#'],['maxWidth'=>'420px','margin'=>'0 auto'])])]),
            'faq'          => $this->sec($bg,[$this->col('1',[$h2('H\u00e4ufige Fragen'),$this->el('faq',['items'=>array_map(fn($f)=>['q'=>$f['q']??'?','a'=>$f['a']??'.'],$faq)],['maxWidth'=>'700px','margin'=>'0 auto'])])]),
            'cta'          => $this->sec($pri,[$this->col('1',[$this->el('headline',['text'=>'Bereit loszulegen?','tag'=>'h2'],['fontSize'=>'32px','fontWeight'=>'800','textAlign'=>'center','color'=>'#ffffff','margin'=>'0 0 24px']),$btn($cta,$pri,'#ffffff')])]),
            'guarantee'    => $this->sec($bg,[$this->col('1',[$this->el('icon',['icon'=>"\ud83d\udee1\ufe0f"],['fontSize'=>'48px','textAlign'=>'center']),$h2('100% Garantie'),$tx('14 Tage risikofrei.')])],'48px 0'),
            'about'        => $this->sec($bg,[$this->col('1/2',[$this->el('image',['src'=>'','alt'=>'\u00dcber mich','borderRadius'=>'16px'],['maxWidth'=>'100%'])]),$this->col('1/2',[$h2('\u00dcber mich'),$tx('Stell dich vor.')])]),
            'booking'      => $this->sec($alt,[$this->col('1',[$h2('Termin buchen'),$btn('Kostenloses Erstgespr\u00e4ch')])]),
            'chapters'     => $this->sec($alt,[$this->col('1',[$h2('Kurs-Inhalte'),$this->el('list',['items'=>['Modul 1','Modul 2','Modul 3','Modul 4'],'icon'=>"\ud83d\udcd6"],['fontSize'=>'16px','maxWidth'=>'620px','margin'=>'0 auto'])])]),
            'countdown'    => $this->sec($alt,[$this->col('1',[$this->el('countdown',['label'=>'Angebot endet in:','mode'=>'evergreen','duration_hours'=>48,'duration_minutes'=>0],[])])],'48px 0'),
            'services'     => $this->sec($alt,[$this->col('1',[$h2('Unsere Leistungen'),$this->el('list',['items'=>['Leistung 1','Leistung 2','Leistung 3'],'icon'=>"\u26a1"],['fontSize'=>'16px','maxWidth'=>'620px','margin'=>'0 auto'])])]),
            'cases'        => $this->sec($bg,[$this->col('1',[$h2('Erfolgsgeschichten'),$this->el('testimonial',['quote'=>'Messbare Ergebnisse.','author'=>'Firma GmbH','rating'=>5],['maxWidth'=>'620px','margin'=>'0 auto'])])]),
            'products'     => $this->sec($alt,[$this->col('1',[$h2('Unsere Produkte'),$this->el('list',['items'=>['Produkt 1','Produkt 2','Produkt 3'],'icon'=>"\ud83d\udecd\ufe0f"],['fontSize'=>'16px','maxWidth'=>'620px','margin'=>'0 auto'])])]),
            'portfolio'    => $this->sec($bg,[$this->col('1',[$h2('Meine Arbeiten'),$this->el('image',['src'=>'','alt'=>'Portfolio','borderRadius'=>'12px'],['maxWidth'=>'800px','margin'=>'0 auto'])])]),
            'contact'      => $this->sec($alt,[$this->col('1',[$h2('Kontakt'),$btn('Jetzt Kontakt aufnehmen')])]),
            'video','webinar_embed' => $this->sec($bg,[$this->col('1',[$h2('Sieh selbst'),$this->el('video',['embedUrl'=>''],['maxWidth'=>'800px','margin'=>'0 auto'])])]),
            default        => $this->sec($alt,[$this->col('1',[$h2(ucfirst($n))])])
        };
    }

    private function defaultContent(string $bp): array
    {
        $t = ['fitness'=>'Deine Fitness-Transformation','business'=>'Skaliere dein Business','webinar'=>'Sichere deinen Platz'];
        return ['headline'=>$t[$bp]??'Deine \u00dcberschrift','subheadline'=>'Professionelles Coaching.','problem'=>'Beschreibe das Problem.','benefits'=>['Vorteil 1','Vorteil 2','Vorteil 3'],'cta'=>'Jetzt starten','testimonial_quote'=>'Empfehlenswert!','testimonial_author'=>'Max M.','faq'=>[['q'=>'F\u00fcr wen?','a'=>'F\u00fcr alle.']],'price'=>'\u20ac97','price_title'=>'Paket','price_features'=>['Feature 1','Feature 2']];
    }
}
