<?php
/**
 * glulando.de — Course Wizard Sales Extension v1.0
 * Phasen: price → salespage → final_confirm
 * Erstellt Verkaufsseite + Dankeseite als Landing Pages
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\AiService;
use Glulando\Services\RagService;

class CourseWizardSalesController
{
    private Database $db;
    private AiService $ai;
    private RagService $rag;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->ai  = new AiService();
        $this->rag = new RagService();
    }

    public function handle(string $phase, string $msg, ?string $action, array $s, int $wid): array
    {
        return match ($phase) {
            'price'         => $this->handlePrice($msg, $action, $s, $wid),
            'salespage'     => $this->handleSalespage($msg, $action, $s, $wid),
            'final_confirm' => $this->handleFinalConfirm($msg, $action, $s, $wid),
            default         => ['reply' => 'Phase nicht erkannt.', 'phase' => $phase, 'state' => $s],
        };
    }

    public function transitionToPrice(array $s): array
    {
        return [
            'reply'   => "Stimme gewaehlt! 🎤\n\nJetzt zum Business-Teil: Ich erstelle dir eine **Verkaufsseite + Dankeseite** dazu — fertig fuer Digistore24.\n\nWas soll dein Kurs kosten?",
            'phase'   => 'price',
            'state'   => $s,
            'buttons' => [
                ['label' => '47€ (Einstieg)',  'action' => 'price:47'],
                ['label' => '97€ (Standard)',  'action' => 'price:97'],
                ['label' => '197€ (Premium)',  'action' => 'price:197'],
                ['label' => 'Eigener Preis',   'action' => 'price_custom'],
            ],
        ];
    }

    // ═══════════════════════════════════════════════════════
    // PRICE
    // ═══════════════════════════════════════════════════════

    private function handlePrice(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'price_custom') {
            return ['reply' => 'Nenn mir deinen Wunschpreis (z.B. "149"):', 'phase' => 'price', 'state' => $s];
        }
        if ($action === 'skip_sales') {
            $s['skip_salespage'] = true;
            return $this->buildFinalConfirm($s);
        }
        if ($action && str_starts_with($action, 'price:')) {
            $s['price'] = (int) substr($action, 6);
        } elseif (preg_match('/(\d+)/', $msg, $m)) {
            $s['price'] = (int) $m[1];
        }
        if (empty($s['price'])) {
            return ['reply' => 'Was soll dein Kurs kosten?', 'phase' => 'price', 'state' => $s,
                'buttons' => [['label' => '97€', 'action' => 'price:97'], ['label' => 'Ohne Verkaufsseite', 'action' => 'skip_sales']]];
        }

        if (empty($s['bonuses_asked'])) {
            $s['bonuses_asked'] = true;
            return ['reply' => "**{$s['price']}€** — guter Preis! 💰\n\nGibst du Boni dazu? (Checkliste, Vorlagen, Bonus-Video...)", 'phase' => 'price', 'state' => $s,
                'buttons' => [['label' => 'Keine Boni', 'action' => 'no_bonus'], ['label' => 'Ideen zeigen', 'action' => 'suggest_bonus']]];
        }

        if ($action === 'no_bonus') { $s['bonuses'] = []; }
        elseif ($action === 'suggest_bonus') {
            $ideas = $this->aiSuggest($wid, "Fuer Online-Kurs \"{$s['topic']}\" ({$s['price']}€): 4 Bonus-Ideen. NUR JSON-Array.");
            return ['reply' => 'Klick oder schreib eigene:', 'phase' => 'price', 'state' => $s, 'options' => $ideas];
        }
        elseif ($action && str_starts_with($action, 'select:')) { $s['bonuses'] = [substr($action, 7)]; }
        elseif (!empty($msg) && empty($s['bonuses'])) { $s['bonuses'] = [$msg]; }

        if (empty($s['digistore_asked'])) {
            $s['digistore_asked'] = true;
            $bText = empty($s['bonuses']) ? 'Ohne Boni' : '**' . implode(', ', $s['bonuses']) . '** 🎁';
            return ['reply' => "{$bText}\n\nHast du eine **Digistore24 Produkt-URL**? (Optional)", 'phase' => 'price', 'state' => $s,
                'buttons' => [['label' => 'Spaeter eintragen', 'action' => 'no_digistore'], ['label' => 'Hab eine URL', 'action' => 'has_digistore']]];
        }

        if ($action === 'no_digistore') { $s['digistore_url'] = ''; return $this->genSales($s, $wid); }
        if ($action === 'has_digistore') { return ['reply' => 'Fueg die URL ein:', 'phase' => 'price', 'state' => $s]; }
        if (!empty($msg)) { $s['digistore_url'] = $msg; return $this->genSales($s, $wid); }
        $s['digistore_url'] = '';
        return $this->genSales($s, $wid);
    }

    // ═══════════════════════════════════════════════════════
    // SALESPAGE
    // ═══════════════════════════════════════════════════════

    private function handleSalespage(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'accept_sales') return $this->buildFinalConfirm($s);
        if ($action === 'regenerate_sales') return $this->genSales($s, $wid);
        if (!empty($msg)) {
            $s['sales_custom_note'] = $msg;
            return ['reply' => "Notiert — wird beruecksichtigt! ✏️", 'phase' => 'salespage', 'state' => $s,
                'buttons' => [['label' => 'Weiter!', 'action' => 'accept_sales', 'primary' => true], ['label' => 'Komplett neu', 'action' => 'regenerate_sales']]];
        }
        return ['reply' => 'Passt die Verkaufsseite?', 'phase' => 'salespage', 'state' => $s,
            'buttons' => [['label' => 'Passt!', 'action' => 'accept_sales', 'primary' => true]]];
    }

    // ═══════════════════════════════════════════════════════
    // FINAL CONFIRM
    // ═══════════════════════════════════════════════════════

    private function handleFinalConfirm(string $msg, ?string $action, array $s, int $wid): array
    {
        if ($action === 'back_to_sales') {
            unset($s['bonuses_asked'], $s['digistore_asked']);
            return ['reply' => 'Was aendern?', 'phase' => 'price', 'state' => $s,
                'buttons' => [['label' => '97€', 'action' => 'price:97'], ['label' => '197€', 'action' => 'price:197']]];
        }
        if ($action === 'confirm_create') {
            $cr = $this->estimateTotal(count($s['outline'] ?? []), $s['voice_provider'] ?? 'google', $s);
            return ['reply' => "Kurs + Verkaufspaket wird erstellt! 🚀\n\n**{$cr} Credits**", 'phase' => 'creating', 'state' => $s, 'trigger_pipeline' => true];
        }
        return $this->buildFinalConfirm($s);
    }

    // ═══════════════════════════════════════════════════════
    // GENERATORS
    // ═══════════════════════════════════════════════════════

    private function genSales(array $s, int $wid): array
    {
        $topic = $s['topic'] ?? ''; $price = $s['price'] ?? 97;
        $bonuses = implode(', ', $s['bonuses'] ?? []);
        $custom = $s['sales_custom_note'] ?? '';
        $rag = $this->getRag($wid, $s, "Salespage {$topic}");

        $prompt = "Verkaufsseite fuer Online-Kurs:\nThema: \"{$topic}\"\nZielgruppe: {$s['audience']}\nPreis: {$price}€\nKapitel: " . count($s['outline'] ?? []) . "\nBoni: {$bonuses}\n{$custom}\n\nNUR JSON:\n{\"headline\":\"...\",\"subheadline\":\"...\",\"bullets\":[\"...\"],\"cta_text\":\"...\",\"bonus_text\":\"...\",\"guarantee_text\":\"...\",\"thankyou_headline\":\"...\",\"thankyou_text\":\"...\"}";
        $sys = "Top-Copywriter (deutsch). Conversion-optimiert. NUR JSON.";
        if ($rag) $sys .= "\n{$rag}";

        try {
            $r = $this->ai->chat($sys, [['role'=>'user','content'=>$prompt]], '', $wid, 0.8, 800);
            $sales = $this->parseJson($r['content']);
        } catch (\Throwable $e) { $sales = null; }

        if (!$sales) {
            $sales = ['headline'=>"Lerne {$topic}","subheadline"=>"Der komplette Videokurs",
                'bullets'=>['Sofort umsetzbar','Praxisnahe Videos','Lebenslanger Zugang'],
                'cta_text'=>"Jetzt fuer {$price}€ sichern",'bonus_text'=>$bonuses?:'Inklusive Bonus',
                'guarantee_text'=>'30 Tage Geld-zurueck','thankyou_headline'=>'Danke! 🎉',
                'thankyou_text'=>'Du erhaeltst in Kuerze eine E-Mail mit deinem Zugang.'];
        }
        $s['sales_content'] = $sales;

        $bl = implode("\n", array_map(fn($b) => "• {$b}", $sales['bullets'] ?? []));
        $reply = "Verkaufsseite generiert! 📄\n\n**{$sales['headline']}**\n{$sales['subheadline']}\n\n{$bl}\n\n**CTA:** {$sales['cta_text']}\n**Garantie:** {$sales['guarantee_text']}\n**Dankeseite:** {$sales['thankyou_headline']}";

        return ['reply' => $reply, 'phase' => 'salespage', 'state' => $s,
            'buttons' => [['label' => 'Perfekt!', 'action' => 'accept_sales', 'primary' => true], ['label' => 'Neu generieren', 'action' => 'regenerate_sales']]];
    }

    private function buildFinalConfirm(array $s): array
    {
        $chN = count($s['outline'] ?? []);
        $cr  = $this->estimateTotal($chN, $s['voice_provider'] ?? 'google', $s);
        $voice = match($s['voice_provider'] ?? 'google') { 'cartesia'=>'Cartesia','elevenlabs'=>'ElevenLabs','openai'=>'OpenAI TTS',default=>'Google TTS' };
        $sales = empty($s['skip_salespage']) ? 'Ja (+ Dankeseite)' : 'Nein';

        $reply = "📊 **Dein Kurs-Paket:**\n\n• Thema: **{$s['topic']}**\n• Zielgruppe: {$s['audience']}\n• Kapitel: {$chN}\n• Stimme: {$voice}";
        if (!empty($s['price'])) $reply .= "\n• Preis: {$s['price']}€";
        $reply .= "\n• Verkaufsseite: {$sales}\n\n**Investition: {$cr} Credits** 🚀";

        return ['reply' => $reply, 'phase' => 'final_confirm', 'state' => $s,
            'buttons' => [['label' => '🚀 Alles erstellen!', 'action' => 'confirm_create', 'primary' => true], ['label' => 'Zurueck', 'action' => 'back_to_sales']]];
    }

    /**
     * Landing Pages erstellen — aufgerufen nach Pipeline
     */
    public function createLandingPages(array $s, int $wid, int $courseId): array
    {
        if (!empty($s['skip_salespage'])) return ['salespage_id'=>null,'thankyou_id'=>null];
        $sales = $s['sales_content'] ?? [];
        $price = $s['price'] ?? 97;
        $topic = $s['topic'] ?? 'Videokurs';
        $bonuses = implode(', ', $s['bonuses'] ?? []);
        $digiUrl = $s['digistore_url'] ?? '';

        $spSlug = $this->mkSlug($topic.'-kurs', $wid);
        $tySlug = $this->mkSlug($topic.'-danke', $wid);

        $bullets = implode('', array_map(fn($b)=>"<li>✅ {$b}</li>", $sales['bullets'] ?? []));
        $bonusHtml = $bonuses ? "<h3>🎁 Deine Boni:</h3><p>{$bonuses}</p>" : '';
        $spHtml = "<div class=\"sp-content\"><ul>{$bullets}</ul>{$bonusHtml}<div class=\"sp-price-box\"><span>{$price}€</span></div><p>🛡️ " . ($sales['guarantee_text'] ?? '30 Tage Geld-zurueck') . "</p></div>";

        $spId = $this->db->insert('landing_pages', [
            'webapp_id'=>$wid, 'title'=>($sales['headline'] ?? $topic).' — Salespage', 'slug'=>$spSlug,
            'page_type'=>'salespage', 'headline'=>$sales['headline'] ?? "Lerne {$topic}",
            'subheadline'=>$sales['subheadline'] ?? '', 'body_html'=>$spHtml,
            'cta_text'=>$sales['cta_text'] ?? "Jetzt fuer {$price}€ sichern", 'cta_url'=>$digiUrl?:'#',
            'cta_color'=>'#16A34A', 'template'=>'modern', 'primary_color'=>'#16A34A',
            'meta_title'=>$sales['headline'] ?? $topic, 'status'=>'draft', 'created_at'=>date('Y-m-d H:i:s'),
        ]);

        $tyText = $sales['thankyou_text'] ?? 'Du erhaeltst in Kuerze eine E-Mail.';
        $tyHtml = "<div class=\"ty-content\"><p>{$tyText}</p><ol><li>📧 E-Mail pruefen</li><li>🔑 Einloggen</li><li>🎬 Erstes Video starten</li></ol></div>";

        $tyId = $this->db->insert('landing_pages', [
            'webapp_id'=>$wid, 'title'=>'Dankeseite', 'slug'=>$tySlug,
            'page_type'=>'thankyou', 'headline'=>$sales['thankyou_headline'] ?? 'Danke! 🎉',
            'subheadline'=>$tyText, 'body_html'=>$tyHtml, 'cta_text'=>'Zum Mitgliederbereich',
            'cta_url'=>'/login', 'template'=>'modern', 'primary_color'=>'#16A34A',
            'status'=>'draft', 'created_at'=>date('Y-m-d H:i:s'),
        ]);

        $this->db->execute("UPDATE courses SET salespage_id=?, thankyou_page_id=? WHERE id=? AND webapp_id=?", [$spId,$tyId,$courseId,$wid]);
        return ['salespage_id'=>$spId,'salespage_slug'=>$spSlug,'thankyou_id'=>$tyId,'thankyou_slug'=>$tySlug];
    }

    public function estimateTotal(int $ch, string $prov, array $s): int
    {
        $per = match($prov) { 'elevenlabs'=>12,'cartesia'=>8,'openai'=>9,default=>7 };
        $base = 1 + ($ch * $per);
        if (empty($s['skip_salespage'])) $base += 3;
        return $base;
    }

    private function aiSuggest(int $wid, string $prompt): array
    {
        try {
            $r = $this->ai->chat('NUR JSON-Array.', [['role'=>'user','content'=>$prompt]], '', $wid, 0.9, 300);
            $p = $this->parseJson($r['content']);
            if (is_array($p) && count($p) > 0) return array_slice($p, 0, 4);
        } catch (\Throwable $e) {}
        return ['Checkliste/Workbook','Bonus-Video','Community-Zugang','Vorlagen-Paket'];
    }

    private function getRag(int $wid, array $s, string $extra): string
    {
        try {
            $chunks = $this->rag->retrieve($wid, ($s['topic'] ?? '') . ' ' . $extra);
            return empty($chunks) ? '' : $this->rag->buildContextBlock($chunks);
        } catch (\Throwable $e) { return ''; }
    }

    private function mkSlug(string $in, int $wid): string
    {
        $slug = substr(trim(preg_replace('/-+/','-',preg_replace('/[^a-z0-9]+/','-',strtolower(trim($in)))),'-'),0,100);
        if (empty($slug)) $slug = 'seite-'.time();
        $chk = $this->db->queryOne("SELECT id FROM landing_pages WHERE slug=? AND webapp_id=?",[$slug,$wid]);
        if ($chk) $slug .= '-'.substr(uniqid(),-4);
        return $slug;
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m','',preg_replace('/\s*```$/m','',trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/[\[\{][\s\S]*[\]\}]/m',$c,$m)) $p = json_decode($m[0], true);
        return $p;
    }
}
