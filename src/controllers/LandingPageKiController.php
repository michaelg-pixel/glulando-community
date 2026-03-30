<?php
/**
 * glulando.de — Landing Page KI-Blueprint Controller v1.0
 * Generiert Landing Pages mit Gemini + RAG-Kontext des Admins
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class LandingPageKiController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function generate(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $uid = $GLOBALS['auth_user']->sub ?? 0;
        $in  = json_decode(file_get_contents('php://input'), true) ?: [];

        $blueprint = $in['blueprint'] ?? 'landing';
        $goal      = $in['goal']      ?? 'sales';
        $colors    = $in['colors']    ?? [];
        $pri = $colors['primary'] ?? '#8b5cf6';
        $bg  = $colors['bg']      ?? '#ffffff';
        $txt = $colors['text']    ?? '#1f2937';
        $title = trim($in['title'] ?? 'KI-Seite');

        // Admin-Kontext aus DB
        $webapp = $this->db->queryOne("SELECT name FROM webapps WHERE id = ? LIMIT 1", [$wid]);
        $docs   = $this->db->query("SELECT title, COALESCE(description,'') desc FROM webapp_documents WHERE webapp_id = ? LIMIT 5", [$wid]);
        $skill  = $this->db->queryOne("SELECT name, description FROM webapp_skills WHERE webapp_id = ? LIMIT 1", [$wid]);

        $ctx = '';
        if ($webapp) $ctx .= "Business: {$webapp->name}.\n";
        if ($skill)  $ctx .= "Coaching-Nische: {$skill->name}. {$skill->description}\n";
        foreach ($docs as $d) { if ($d->title) $ctx .= "- {$d->title}: {$d->desc}\n"; }
        if (!trim($ctx)) $ctx = "Online-Coaching im Bereich {$blueprint}.";

        // KI-Content generieren
        $content = $this->generateContent($ctx, $blueprint, $goal, $wid);

        // Page-Sections bauen
        $alt = in_array($bg, ['#ffffff','#fffbeb','#f0fdf4','#faf5ff']) ? '#f8fafc' : $bg;
        $sections = $this->buildSections($content, $blueprint, $pri, $bg, $txt, $alt);
        $pageData = [
            'sections'     => $sections,
            'globalStyles' => ['primaryColor'=>$pri,'bgColor'=>$bg,'textColor'=>$txt,'fontFamily'=>'Inter']
        ];

        // In DB speichern
        $slug = 'ki-' . substr(md5(microtime()), 0, 8);
        $id = $this->db->insert(
            "INSERT INTO landing_pages (webapp_id,title,slug,page_type,page_data,status,publish_count,created_by,created_at) VALUES (?,?,?,'salespage',?,'draft',0,?,NOW())",
            [$wid, $title, $slug, json_encode($pageData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $uid]
        );

        Response::success(['id' => $id, 'slug' => $slug, 'ki' => true]);
    }

    private function generateContent(string $ctx, string $bp, string $goal, int $wid): array
    {
        $ai    = new AiService();
        $model = $ai->resolveModel($wid, 'content');
        $sys   = 'Du bist ein Conversion-Copywriter. Antworte AUSSCHLIESSLICH als valides JSON-Objekt ohne Markdown-Code-Blöcke.';
        $user  = "Erstelle hochkonvertierende Texte für eine {$bp}-Coaching Landing Page (Ziel: {$goal}).\n\nKontext über den Coach:\n{$ctx}\n\nJSON-Struktur:\n{\"headline\":\"H1-Überschrift\",\"subheadline\":\"Subheadline\",\"problem\":\"Beschreibung des Kundenproblems\",\"benefits\":[\"Vorteil 1\",\"Vorteil 2\",\"Vorteil 3\",\"Vorteil 4\"],\"cta\":\"CTA-Text\",\"testimonial_quote\":\"Zitat\",\"testimonial_author\":\"Name, Beschreibung\",\"faq\":[{\"q\":\"Frage?\",\"a\":\"Antwort\"},{\"q\":\"Frage?\",\"a\":\"Antwort\"},{\"q\":\"Frage?\",\"a\":\"Antwort\"}],\"price\":\"€97\",\"price_title\":\"Paket-Name\",\"price_features\":[\"Feature 1\",\"Feature 2\",\"Feature 3\",\"Feature 4\"]}";

        try {
            $result = $ai->chat($sys, [['role'=>'user','content'=>$user]], $model, $wid, 0.7, 1500);
            $raw    = preg_replace('/^```json|^```|```$/m', '', trim($result['content'] ?? ''));
            $data   = json_decode(trim($raw), true);
            if (is_array($data) && !empty($data['headline'])) return $data;
        } catch (\Throwable $e) {
            error_log("LandingPageKiController::generateContent: " . $e->getMessage());
        }

        return $this->defaultContent($bp);
    }

    private function buildSections(array $c, string $bp, string $pri, string $bg, string $txt, string $alt): array
    {
        $blueprints = [
            'fitness'   => ['hero','problem','video','benefits','testimonials','price_box','faq','cta'],
            'business'  => ['hero','problem','benefits','chapters','testimonials','price_box','guarantee','faq','cta'],
            'webinar'   => ['hero','countdown','benefits','testimonials','cta','faq'],
            'therapie'  => ['hero','about','benefits','testimonials','booking','faq'],
            'ecommerce' => ['hero','products','benefits','testimonials','cta'],
            'creator'   => ['hero','portfolio','about','cta'],
            'berater'   => ['hero','services','cases','testimonials','contact'],
        ];
        $names = $blueprints[$bp] ?? ['hero','benefits','price_box','faq','cta'];

        $sections = [];
        foreach ($names as $n) {
            $sec = $this->buildSection($n, $c, $pri, $bg, $txt, $alt);
            if ($sec) $sections[] = $sec;
        }
        return $sections;
    }

    private function el(string $type, array $content, array $styles = []): array
    {
        return ['id'=>'e_'.substr(md5(microtime().rand()),0,6),'type'=>$type,'content'=>$content,'styles'=>$styles];
    }

    private function col(string $width, array $elements): array
    {
        return ['id'=>'c_'.substr(md5(microtime().rand()),0,6),'width'=>$width,'elements'=>$elements];
    }

    private function sec(string $bg, array $columns, string $pad = '60px 0'): array
    {
        return ['id'=>'s_'.substr(md5(microtime().rand()),0,6),'bg'=>$bg,'padding'=>$pad,'bgImage'=>'','columns'=>$columns];
    }

    private function buildSection(string $n, array $c, string $pri, string $bg, string $txt, string $alt): ?array
    {
        $h2 = fn(string $tx) => $this->el('headline',['text'=>$tx,'tag'=>'h2'],['fontSize'=>'30px','fontWeight'=>'700','textAlign'=>'center','color'=>$txt,'margin'=>'0 0 24px']);
        $tx = fn(string $t, string $mg='12px auto') => $this->el('text',['text'=>$t],['fontSize'=>'16px','textAlign'=>'center','color'=>$txt.'aa','maxWidth'=>'640px','margin'=>$mg]);
        $headline = $c['headline'] ?? 'Deine Überschrift';
        $sub      = $c['subheadline'] ?? 'Beschreibe dein Angebot.';
        $cta      = $c['cta'] ?? 'Jetzt starten';
        $benefits = $c['benefits'] ?? ['Vorteil 1','Vorteil 2','Vorteil 3','Vorteil 4'];
        $faq      = array_map(fn($f)=>['q'=>$f['q']??'Frage?','a'=>$f['a']??'Antwort.'], $c['faq'] ?? [['q'=>'Für wen ist das?','a'=>'Für alle, die Ergebnisse wollen.']]);

        return match($n) {
            'hero' => $this->sec($bg, [
                $this->col('1/2', [$this->el('headline',['text'=>$headline,'tag'=>'h1'],['fontSize'=>'42px','fontWeight'=>'800','color'=>$txt,'lineHeight'=>'1.15']),
                    $tx($sub,'16px 0 24px'),
                    $this->el('button',['text'=>$cta,'url'=>'#'],['bgColor'=>$pri,'color'=>'#fff','padding'=>'16px 36px','borderRadius'=>'12px','fontSize'=>'17px'])]),
                $this->col('1/2', [$this->el('image',['src'=>'','alt'=>'Bild','borderRadius'=>'16px'],['maxWidth'=>'100%'])])
            ], '80px 0'),
            'problem' => $this->sec($alt, [$this->col('1', [$h2('Das Problem'), $tx($c['problem'] ?? 'Beschreibe das Problem.')])]),
            'benefits' => $this->sec($alt, [$this->col('1', [$h2('Das bekommst du'), $this->el('list',['items'=>$benefits,'icon'=>'✓'],['fontSize'=>'16px','maxWidth'=>'620px','margin'=>'0 auto'])])]),
            'testimonials' => $this->sec($bg, [$this->col('1', [$h2('Das sagen unsere Kunden'), $this->el('testimonial',['quote'=>$c['testimonial_quote']??'Fantastisch!','author'=>$c['testimonial_author']??'Max M.','rating'=>5],['maxWidth'=>'620px','margin'=>'0 auto'])])]),
            'price_box' => $this->sec($alt, [$this->col('1', [$this->el('price_box',['title'=>$c['price_title']??'Paket','price'=>$c['price']??'€97','features'=>$c['price_features']??['Leistung 1','Leistung 2'],'buttonText'=>$cta,'buttonUrl'=>'#'],['maxWidth'=>'420px','margin'=>'0 auto'])])]),
            'faq' => $this->sec($bg, [$this->col('1', [$h2('Häufige Fragen'), $this->el('faq',['items'=>$faq],['maxWidth'=>'700px','margin'=>'0 auto'])])]),
            'cta' => $this->sec($pri, [$this->col('1', [$this->el('headline',['text'=>'Bereit loszulegen?','tag'=>'h2'],['fontSize'=>'32px','fontWeight'=>'800','textAlign'=>'center','color'=>'#ffffff','margin'=>'0 0 24px']), $this->el('button',['text'=>$cta,'url'=>'#'],['bgColor'=>'#ffffff','color'=>$pri,'padding'=>'16px 40px','borderRadius'=>'12px','fontSize'=>'18px'])])]),
            'guarantee' => $this->sec($bg, [$this->col('1', [$this->el('icon',['icon'=>'🛡️'],['fontSize'=>'48px','textAlign'=>'center']), $h2('100% Zufriedenheitsgarantie'), $tx('14 Tage risikofrei. Nicht zufrieden? Geld zurück.')]) ], '48px 0'),
            'about'     => $this->sec($bg, [$this->col('1/2',[$this->el('image',['src'=>'','alt'=>'Über mich','borderRadius'=>'16px'],['maxWidth'=>'100%'])]), $this->col('1/2',[$h2('Über mich'),$tx('Erzähle deine Geschichte.','12px auto')])]),
            'booking'   => $this->sec($alt, [$this->col('1', [$h2('Termin buchen'), $this->el('button',['text'=>'Kostenloses Erstgespräch','url'=>'#'],['bgColor'=>$pri,'color'=>'#fff','padding'=>'16px 40px','borderRadius'=>'12px','fontSize'=>'17px'])])]),
            'chapters'  => $this->sec($alt, [$this->col('1', [$h2('Kurs-Inhalte'), $this->el('list',['items'=>['Modul 1','Modul 2','Modul 3','Modul 4'],'icon'=>'📖'],['fontSize'=>'16px','maxWidth'=>'620px','margin'=>'0 auto'])])]),
            'countdown' => $this->sec($alt, [$this->col('1', [$this->el('countdown',['label'=>'Angebot endet in:','mode'=>'evergreen','duration_days'=>0,'duration_hours'=>48,'duration_minutes'=>0],[])])], '48px 0'),
            'services'  => $this->sec($alt, [$this->col('1', [$h2('Unsere Leistungen'), $this->el('list',['items'=>['Leistung 1','Leistung 2','Leistung 3','Leistung 4'],'icon'=>'⚡'],['fontSize'=>'16px','maxWidth'=>'620px','margin'=>'0 auto'])])]),
            'cases'     => $this->sec($bg, [$this->col('1', [$h2('Erfolgsgeschichten'), $this->el('testimonial',['quote'=>'Messbare Ergebnisse in kurzer Zeit.','author'=>'Firma GmbH','rating'=>5],['maxWidth'=>'620px','margin'=>'0 auto'])])]),
            'products'  => $this->sec($alt, [$this->col('1', [$h2('Unsere Produkte'), $this->el('list',['items'=>['Produkt 1','Produkt 2','Produkt 3'],'icon'=>'🛍️'],['fontSize'=>'16px','maxWidth'=>'620px','margin'=>'0 auto'])])]),
            'portfolio' => $this->sec($bg, [$this->col('1', [$h2('Meine Arbeiten'), $this->el('image',['src'=>'','alt'=>'Portfolio','borderRadius'=>'12px'],['maxWidth'=>'800px','margin'=>'0 auto'])])]),
            'contact'   => $this->sec($alt, [$this->col('1', [$h2('Kontakt aufnehmen'), $this->el('button',['text'=>'Jetzt Kontakt aufnehmen','url'=>'#'],['bgColor'=>$pri,'color'=>'#fff','padding'=>'16px 36px','borderRadius'=>'12px','fontSize'=>'17px'])])]),
            'video', 'webinar_embed' => $this->sec($bg, [$this->col('1', [$h2('Sieh selbst'), $this->el('video',['embedUrl'=>''],['maxWidth'=>'800px','margin'=>'0 auto'])])]),
            default => $this->sec($alt, [$this->col('1', [$h2(ucfirst($n))])])
        };
    }

    private function defaultContent(string $bp): array
    {
        $defaults = ['fitness'=>'Deine Fitness-Transformation beginnt heute','business'=>'Skaliere dein Business systematisch','therapie'=>'Finde zurück zu innerer Ruhe','ecommerce'=>'Dein Shop. Deine Marke. Dein Erfolg.','creator'=>'Content der begeistert','berater'=>'Ergebnisse statt Theorie','webinar'=>'Sichere dir jetzt deinen Platz'];
        return ['headline'=>$defaults[$bp]??'Deine Überschrift','subheadline'=>'Professionelles Coaching für nachhaltige Ergebnisse.','problem'=>'Beschreibe das Problem deiner Zielgruppe.','benefits'=>['Vorteil 1','Vorteil 2','Vorteil 3','Vorteil 4'],'cta'=>'Jetzt starten','testimonial_quote'=>'Absolut empfehlenswert!','testimonial_author'=>'Max M.','faq'=>[['q'=>'Für wen ist das?','a'=>'Für alle, die Ergebnisse wollen.'],['q'=>'Wie lange?','a'=>'Flexibel.'],['q'=>'Gibt es Garantie?','a'=>'14 Tage Geld-zurück.']],'price'=>'€97','price_title'=>'Coaching Paket','price_features'=>['Persönliches Coaching','Individuelle Strategie','Unterstützung & Feedback','Community-Zugang']];
    }
}
