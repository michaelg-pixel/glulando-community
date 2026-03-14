<?php
/**
 * glulando.de — Visual Page Builder Controller v2.6
 * v2.6: FAQ v2 — 5 variants, box_bg, accent_color, first_open
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;
use Glulando\Services\PageCreditCalculator;
use Glulando\Services\PageElementRendererV2;
use Glulando\Services\ButtonFxRenderer;
use Glulando\Services\CountdownRenderer;
use Glulando\Services\CounterRendererV2;

class LandingPageBuilderController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function load(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0; $id = $params['id'] ?? '';
        if ($id === 'new') { Response::success(['page'=>['id'=>'new','title'=>'Neue Seite','slug'=>'','page_type'=>'salespage','status'=>'draft','template'=>'modern','publish_count'=>0],'pageData'=>['sections'=>[],'globalStyles'=>['fontFamily'=>'Inter','primaryColor'=>'#8b5cf6','bgColor'=>'#ffffff','textColor'=>'#1f2937']]]); return; }
        if (!$id) { Response::error('ID fehlt', 400); return; }
        $page = $this->db->queryOne("SELECT id,title,slug,page_type,page_data,body_html,primary_color,background_color,text_color,font_family,template,status,publish_count FROM landing_pages WHERE id=? AND webapp_id=?", [(int)$id, $wid]);
        if (!$page) { Response::error('Seite nicht gefunden', 404); return; }
        $pd = json_decode($page->page_data ?? '', true);
        if (!$pd && !empty($page->body_html)) { $pd = ['sections'=>[['id'=>'s_'.substr(uniqid(),-5),'bg'=>$page->background_color??'#fff','padding'=>'40px 0','columns'=>[['id'=>'c_'.substr(uniqid(),-5),'width'=>'1','elements'=>[['id'=>'e_'.substr(uniqid(),-5),'type'=>'html','content'=>['html'=>'(Bestehende Seite)'],'styles'=>[]]]]]]],'globalStyles'=>['fontFamily'=>$page->font_family??'Inter','primaryColor'=>$page->primary_color??'#8b5cf6','bgColor'=>$page->background_color??'#fff','textColor'=>$page->text_color??'#1f2937']]; }
        if (!$pd) { $pd = ['sections'=>[],'globalStyles'=>['fontFamily'=>$page->font_family??'Inter','primaryColor'=>$page->primary_color??'#8b5cf6','bgColor'=>$page->background_color??'#fff','textColor'=>$page->text_color??'#1f2937']]; }
        Response::success(['page'=>['id'=>$page->id,'title'=>$page->title,'slug'=>$page->slug,'page_type'=>$page->page_type,'status'=>$page->status,'template'=>$page->template,'publish_count'=>(int)($page->publish_count??0)],'pageData'=>$pd]);
    }

    public function save(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0; $id = $params['id'] ?? '';
        if (!$id) { Response::error('ID fehlt', 400); return; }
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $pd = $in['pageData'] ?? null; $title = $in['title'] ?? 'Neue Seite';
        if (!$pd || !isset($pd['sections']) || !is_array($pd['sections'])) { Response::error('Ungueltige Daten', 400); return; }
        $json = json_encode($pd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($id === 'new') { $uid = $GLOBALS['auth_user']->sub ?? 0; $slug = 'seite-'.substr(md5(microtime()),0,6); $nid = $this->db->insert("INSERT INTO landing_pages (webapp_id,title,slug,page_type,page_data,status,publish_count,created_by,created_at) VALUES (?,?,?,'salespage',?,'draft',0,?,NOW())", [$wid,$title,$slug,$json,$uid]); Response::success(['saved'=>true,'id'=>$nid,'slug'=>$slug,'isNew'=>true]); return; }
        $sql = "UPDATE landing_pages SET page_data=?, updated_at=NOW() WHERE id=? AND webapp_id=?"; $p = [$json,(int)$id,$wid];
        if ($title && $title !== 'Neue Seite') { $sql = "UPDATE landing_pages SET page_data=?, title=?, updated_at=NOW() WHERE id=? AND webapp_id=?"; $p = [$json,$title,(int)$id,$wid]; }
        $this->db->execute($sql, $p); Response::success(['saved'=>true]);
    }

    public function calculateCredits(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0; $uid = $GLOBALS['auth_user']->sub ?? 0;
        $in = json_decode(file_get_contents('php://input'), true) ?: []; $pd = $in['pageData'] ?? null;
        if (!$pd || !isset($pd['sections'])) { Response::error('Keine Daten', 400); return; }
        $calc = new PageCreditCalculator(); $pid = ($params['id'] ?? '') !== 'new' ? (int)($params['id'] ?? 0) : 0;
        Response::success($calc->canPublish($pd, $pid, $wid, $uid));
    }

    public function publish(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0; $uid = $GLOBALS['auth_user']->sub ?? 0; $id = $params['id'] ?? '';
        if (!$id || $id === 'new') { Response::error('Erst speichern', 400); return; }
        $page = $this->db->queryOne("SELECT id,slug,page_data,publish_count FROM landing_pages WHERE id=? AND webapp_id=?", [(int)$id,$wid]);
        if (!$page) { Response::error('Nicht gefunden', 404); return; }
        $pd = json_decode($page->page_data ?? '', true);
        if (!$pd || empty($pd['sections'])) { Response::error('Keine Inhalte', 400); return; }
        $calc = new PageCreditCalculator(); $cr = $calc->canPublish($pd, (int)$id, $wid, $uid);
        if (!$cr['can_publish']) { Response::error('Nicht genug Credits', 402, ['cost'=>$cr['cost'],'balance'=>$cr['balance'],'missing'=>$cr['missing'],'breakdown'=>$cr['breakdown']]); return; }
        if ($cr['cost'] > 0) { $cs = new CreditService(); foreach ($cr['breakdown'] as $it) { if ($it['credits'] > 0) { $b = $cs->getBalance($uid,$wid); if ($b < $it['credits']) break; $this->db->execute("UPDATE user_credits SET balance=balance-?,total_used=total_used+? WHERE user_id=? AND webapp_id=? AND balance>=?",[$it['credits'],$it['credits'],$uid,$wid,$it['credits']]); $nb=$cs->getBalance($uid,$wid); $this->db->insert("INSERT INTO credit_transactions (user_id,webapp_id,amount,type,feature_key,description,balance_after,created_at) VALUES (?,?,?,'usage',?,?,?,NOW())",[$uid,$wid,-$it['credits'],$it['key'],$it['label'],$nb]); } } }
        $html = $this->renderToHtml($pd);
        $this->db->execute("UPDATE landing_pages SET body_html=?,status='published',is_public=1,publish_count=COALESCE(publish_count,0)+1,updated_at=NOW() WHERE id=?", [$html,(int)$id]);
        Response::success(['published'=>true,'page_id'=>(int)$id,'slug'=>$page->slug,'credits_used'=>$cr['cost'],'breakdown'=>$cr['breakdown']]);
    }

    public function upload(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if (empty($_FILES['image'])) { Response::error('Keine Datei', 400); return; }
        $f = $_FILES['image']; $ok = ['image/jpeg','image/png','image/webp','image/gif'];
        if (!in_array($f['type'],$ok)) { Response::error('Nur JPG/PNG/WebP/GIF', 400); return; }
        if ($f['size'] > 5*1024*1024) { Response::error('Max 5 MB', 400); return; }
        $ext = match($f['type']){'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif',default=>'jpg'};
        $dir = '/home/glulando/htdocs/glulando.de/public/uploads/lp/'.$wid;
        if (!is_dir($dir)) mkdir($dir, 0775, true); $name = uniqid('lp_').'.'.$ext;
        if (!move_uploaded_file($f['tmp_name'],$dir.'/'.$name)) { Response::error('Upload fehlgeschlagen', 500); return; }
        Response::success(['url'=>'/uploads/lp/'.$wid.'/'.$name]);
    }

    // ─── Render ───
    private function renderToHtml(array $data): string
    {
        $gs=$data['globalStyles']??[];$pri=$gs['primaryColor']??'#8b5cf6';$bg=$gs['bgColor']??'#fff';$txt=$gs['textColor']??'#1f2937';$font=$gs['fontFamily']??'Inter';
        $btnR = new ButtonFxRenderer();
        $html = "<link rel=\"stylesheet\" href=\"https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css\">\n"
            . "<link href=\"https://fonts.googleapis.com/css2?family=".urlencode($font).":wght@400;600;700;800&display=swap\" rel=\"stylesheet\">\n"
            . "<style>:root{--primary:{$pri};--bg:{$bg};--text:{$txt};--font:{$font}}*{box-sizing:border-box;margin:0;padding:0}body{font-family:var(--font),system-ui,sans-serif;color:var(--text);background:var(--bg);line-height:1.6}img{max-width:100%;height:auto}a{color:inherit;text-decoration:none}"
            . "details summary{list-style:none}details summary::-webkit-details-marker{display:none}"
            . "[data-hover=\"zoom\"]:hover{transform:scale(1.05)}[data-hover=\"bright\"]:hover{filter:brightness(115%)!important}[data-hover=\"grayscale\"]:hover{filter:grayscale(0)!important}[data-hover=\"shadow\"]:hover{box-shadow:0 12px 40px rgba(0,0,0,.3)!important}[data-hover=\"lift\"]:hover{transform:translateY(-6px);box-shadow:0 12px 30px rgba(0,0,0,.15)!important}"
            . "@keyframes lp-btn-bounce{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}@keyframes lp-btn-pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.05)}}@keyframes lp-btn-glow{0%,100%{box-shadow:0 0 5px rgba(139,92,246,.4)}50%{box-shadow:0 0 25px rgba(139,92,246,.8),0 0 50px rgba(139,92,246,.3)}}@keyframes lp-btn-shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-4px)}75%{transform:translateX(4px)}}@keyframes lp-btn-wiggle{0%,100%{transform:rotate(0)}25%{transform:rotate(-2deg)}75%{transform:rotate(2deg)}}"
            . ButtonFxRenderer::globalCss()
            . "[data-btn-hover=\"scale\"]:hover{transform:scale(1.06)!important}[data-btn-hover=\"lift\"]:hover{transform:translateY(-3px)!important;box-shadow:0 8px 25px rgba(0,0,0,.2)!important}[data-btn-hover=\"glow\"]:hover{box-shadow:0 0 20px rgba(139,92,246,.6),0 0 40px rgba(139,92,246,.2)!important}[data-btn-hover=\"darken\"]:hover{filter:brightness(85%)!important}[data-btn-hover=\"press\"]:hover{transform:scale(.97)!important}"
            . "@media(max-width:768px){section>div>div[style*='grid']{grid-template-columns:1fr!important}[style*='grid-template-columns']{grid-template-columns:1fr!important}}</style>\n";

        foreach ($data['sections'] as $sec) {
            $sBg=$sec['bg']??$bg;$sPad=$sec['padding']??'60px 0';
            $bgImg=!empty($sec['bgImage'])?"background-image:url('".htmlspecialchars($sec['bgImage'])."');background-size:cover;background-position:center;":'';
            $html.="<section style=\"background:{$sBg};padding:{$sPad};{$bgImg}\">\n<div style=\"max-width:1200px;margin:0 auto;padding:0 24px\">\n";
            $cols=$sec['columns']??[];
            if(count($cols)>1){$gc=implode(' ',array_map(fn($c)=>$this->wFr($c['width']??'1'),$cols));$html.="<div style=\"display:grid;grid-template-columns:{$gc};gap:24px;align-items:start\">\n";foreach($cols as $col){$html.="<div>\n";foreach($col['elements']??[] as $el)$html.=$this->rEl($el,$pri,$btnR);$html.="</div>\n";}$html.="</div>\n";}
            else{foreach($cols as $col){foreach($col['elements']??[] as $el)$html.=$this->rEl($el,$pri,$btnR);}}
            $html.="</div>\n</section>\n";
        }
        if ($btnR->needsCountdownJs) $html .= ButtonFxRenderer::countdownScript() . "\n";
        if ($btnR->needsStickyJs) $html .= ButtonFxRenderer::stickyScript() . "\n";
        return $html;
    }

    private function rEl(array $el, string $p, ButtonFxRenderer $btnR): string
    {
        $t=$el['type']??'';$c=$el['content']??[];$s=$el['styles']??[];
        $e=fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES);
        switch($t){
            case 'headline':$tag=$c['tag']??'h2';return "<{$tag} style=\"".$this->sCss($s)."\">".($c['html']??$e($c['text']??''))."</{$tag}>\n";
            case 'text':return "<div style=\"".$this->sCss($s)."\">".($c['html']??$e($c['text']??''))."</div>\n";
            case 'image':
                $src=$e($c['src']??$c['url']??'');if(!$src)return '';
                $mw=$s['maxWidth']??'100%';$h=$s['height']??'';$fit=$s['objectFit']??'cover';$al=$s['textAlign']??'center';
                $jc=match($al){'left'=>'flex-start','right'=>'flex-end',default=>'center'};
                $ist="max-width:{$mw};width:100%;display:block;border-radius:".($c['borderRadius']??'8px');
                if($h&&$h!=='auto')$ist.=";height:{$h};object-fit:{$fit}";
                $ist.=';'.$this->imgFx($s);
                $ha=(!empty($s['hoverEffect'])&&$s['hoverEffect']!=='none')?' data-hover="'.$e($s['hoverEffect']).'"':'';
                $img="<img src=\"{$src}\" alt=\"".$e($c['alt']??'')."\" style=\"{$ist}\" loading=\"lazy\"{$ha}>";
                if(!empty($c['linkUrl']))$img="<a href=\"".$e($c['linkUrl'])."\" target=\"".$e($c['linkTarget']??'_self')."\">{$img}</a>";
                return "<div style=\"display:flex;justify-content:{$jc}\">{$img}</div>\n";
            case 'button': return $btnR->render($c, $s, $p);
            case 'video':$u=$c['embedUrl']??'';return $u?"<div style=\"position:relative;padding-bottom:56.25%;height:0;border-radius:12px;overflow:hidden\"><iframe src=\"".htmlspecialchars($u)."\" style=\"position:absolute;inset:0;width:100%;height:100%\" frameborder=\"0\" allowfullscreen loading=\"lazy\"></iframe></div>\n":'';
            case 'divider':return "<hr style=\"border:none;border-top:".($s['thickness']??'1')."px solid ".($s['color']??'#e2e8f0').";margin:".($s['margin']??'24px 0')."\">\n";
            case 'spacer':return "<div style=\"height:".($c['height']??'40px')."\"></div>\n";
            case 'list':return $this->rListV2($c, $s, $p);
            case 'testimonial':$stars=str_repeat("\xe2\x98\x85",(int)($c['rating']??5));return "<div style=\"background:#f8fafc;border-radius:16px;padding:24px;".$this->sCss($s)."\"><div style=\"color:#f59e0b;margin-bottom:8px\">{$stars}</div><p style=\"font-style:italic;margin-bottom:12px\">\"".htmlspecialchars($c['quote']??$c['text']??'')."\"</p><div style=\"font-weight:600\">".htmlspecialchars($c['author']??'')."</div></div>\n";
            case 'faq': return $this->rFaqV2($c, $p);
            case 'countdown': return CountdownRenderer::render($c);
            case 'counter': return CounterRendererV2::render($c, $p);
            case 'html':return ($c['html']??'')."\n";
            case 'price_box':$h="<div style=\"background:#fff;border:2px solid #e2e8f0;border-radius:16px;padding:32px;text-align:center\"><h3>".htmlspecialchars($c['title']??'')."</h3><div style=\"font-size:36px;font-weight:800;color:{$p};margin:8px 0 16px\">".htmlspecialchars($c['price']??'')."</div><ul style=\"list-style:none;padding:0;margin-bottom:24px\">";foreach($c['features']??[] as $f)$h.="<li style=\"padding:6px 0;border-bottom:1px solid #f3f4f6\">\xe2\x9c\x93 ".htmlspecialchars(is_array($f)?($f['text']??''):$f)."</li>";return $h."</ul><a href=\"".htmlspecialchars($c['buttonUrl']??'#')."\" style=\"display:inline-block;background:{$p};color:#fff;padding:12px 28px;border-radius:10px;font-weight:700;text-decoration:none\">".htmlspecialchars($c['buttonText']??'Kaufen')."</a></div>\n";
            case 'icon': return $this->rIconV2($c, $s, $p);
            default:return PageElementRendererV2::render($el, $p) ?? '';
        }
    }

    /* ─── Icon V2: Emoji + FontAwesome ─── */
    private function rIconV2(array $c, array $s, string $p): string
    {
        $icon = $c['icon'] ?? "\xe2\xad\x90";
        $sz = $c['size'] ?? $s['fontSize'] ?? '48px';
        $cl = $s['color'] ?? $p;
        $al = $s['textAlign'] ?? 'center';
        $tx = !empty($c['text']) ? '<div style="margin-top:8px;font-size:14px">' . htmlspecialchars($c['text']) . '</div>' : '';

        $isFA = str_starts_with($icon, 'fa-');
        if ($isFA) {
            $brands = ['fa-facebook','fa-instagram','fa-twitter','fa-youtube','fa-linkedin','fa-tiktok','fa-whatsapp','fa-telegram','fa-discord','fa-pinterest','fa-snapchat','fa-twitch','fa-reddit','fa-github','fa-spotify','fa-apple','fa-google','fa-amazon','fa-paypal','fa-stripe'];
            $cls = in_array($icon, $brands) ? 'fab' : 'fas';
            $iconHtml = '<i class="' . $cls . ' ' . htmlspecialchars($icon) . '" style="font-size:' . $sz . ';color:' . $cl . '"></i>';
        } else {
            $iconHtml = '<span style="font-size:' . $sz . ';line-height:1.2;display:inline-block">' . $icon . '</span>';
        }

        return "<div style=\"text-align:{$al}\">{$iconHtml}{$tx}</div>\n";
    }

    /* ─── FAQ V2: 5 Varianten + box_bg + accent_color + first_open ─── */
    private function rFaqV2(array $c, string $pri): string
    {
        $v = $c['variant'] ?? 'stacked_cards';
        $items = $c['items'] ?? [];
        if (empty($items)) return '';
        $e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES);
        $bbg = $c['box_bg'] ?? '';
        $acc = $c['accent_color'] ?? '';
        $fo = !empty($c['first_open']);

        if ($v === 'divider') {
            $boxBg = $bbg ?: '#fff';
            $h = '<div style="border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;background:' . $boxBg . '">';
            foreach ($items as $i => $f) {
                $bd = $i > 0 ? 'border-top:1px solid #e2e8f0;' : '';
                $op = ($fo && $i === 0) ? ' open' : '';
                $h .= '<details style="' . $bd . '"' . $op . '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;padding:16px 20px;display:flex;justify-content:space-between;align-items:center"><span>' . $e($f['question'] ?? $f['q'] ?? '') . '</span><span style="color:' . ($acc ?: '#94a3b8') . ';font-size:12px;flex-shrink:0;margin-left:12px">&#9660;</span></summary><div style="padding:0 20px 16px;color:#64748b;font-size:14px;line-height:1.6">' . $e($f['answer'] ?? $f['a'] ?? '') . "</div></details>\n";
            }
            return $h . "</div>\n";
        }

        if ($v === 'accent_bar') {
            $boxBg = $bbg ?: '#fff';
            $accentCol = $acc ?: $pri;
            $h = '<div style="display:flex;flex-direction:column;gap:10px">';
            foreach ($items as $i => $f) {
                $op = ($fo && $i === 0) ? ' open' : '';
                $h .= '<details style="background:' . $boxBg . ';border-radius:10px;border-left:4px solid ' . $accentCol . ';padding:16px 20px;box-shadow:0 1px 2px rgba(0,0,0,.05)"' . $op . '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;display:flex;justify-content:space-between;align-items:center"><span>' . $e($f['question'] ?? $f['q'] ?? '') . '</span><span style="color:' . $accentCol . ';font-size:18px;flex-shrink:0;margin-left:12px">&#8250;</span></summary><p style="margin-top:12px;color:#64748b;font-size:14px;line-height:1.6">' . $e($f['answer'] ?? $f['a'] ?? '') . "</p></details>\n";
            }
            return $h . "</div>\n";
        }

        if ($v === 'bubble') {
            $boxBg = $bbg ?: '#f0f4ff';
            $accentCol = $acc ?: $pri;
            $h = '<div style="display:flex;flex-direction:column;gap:14px">';
            foreach ($items as $i => $f) {
                $op = ($fo && $i === 0) ? ' open' : '';
                $h .= '<details style="background:' . $boxBg . ';border-radius:20px 20px 20px 4px;padding:18px 22px;border:1px solid rgba(0,0,0,.06)"' . $op . '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;display:flex;justify-content:space-between;align-items:center"><span style="display:flex;align-items:center;gap:8px"><span style="color:' . $accentCol . '">&#10067;</span>' . $e($f['question'] ?? $f['q'] ?? '') . '</span><span style="color:' . $accentCol . ';font-size:14px;flex-shrink:0;margin-left:12px">&#9662;</span></summary><p style="margin-top:12px;padding-top:12px;border-top:1px solid rgba(0,0,0,.06);color:#64748b;font-size:14px;line-height:1.7">' . $e($f['answer'] ?? $f['a'] ?? '') . "</p></details>\n";
            }
            return $h . "</div>\n";
        }

        if ($v === 'numbered') {
            $boxBg = $bbg ?: '#fff';
            $accentCol = $acc ?: $pri;
            $h = '<div style="display:flex;flex-direction:column;gap:12px">';
            foreach ($items as $i => $f) {
                $op = ($fo && $i === 0) ? ' open' : '';
                $h .= '<details style="background:' . $boxBg . ';border-radius:12px;padding:16px 20px;box-shadow:0 1px 3px rgba(0,0,0,.08);border:1px solid #e2e8f0"' . $op . '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;display:flex;align-items:center;gap:12px"><span style="flex-shrink:0;width:32px;height:32px;border-radius:50%;background:' . $accentCol . ';color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700">' . ($i + 1) . '</span><span style="flex:1">' . $e($f['question'] ?? $f['q'] ?? '') . '</span><span style="color:#94a3b8;font-size:14px;flex-shrink:0;margin-left:8px">+</span></summary><p style="margin-top:12px;padding-left:44px;color:#64748b;font-size:14px;line-height:1.6">' . $e($f['answer'] ?? $f['a'] ?? '') . "</p></details>\n";
            }
            return $h . "</div>\n";
        }

        /* stacked_cards (default) */
        $boxBg = $bbg ?: '#fff';
        $iconCol = $acc ?: '#94a3b8';
        $h = '<div style="display:flex;flex-direction:column;gap:12px">';
        foreach ($items as $i => $f) {
            $op = ($fo && $i === 0) ? ' open' : '';
            $h .= '<details style="background:' . $boxBg . ';border-radius:12px;padding:18px 20px;box-shadow:0 1px 3px rgba(0,0,0,.08),0 1px 2px rgba(0,0,0,.06)"' . $op . '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;display:flex;justify-content:space-between;align-items:center"><span>' . $e($f['question'] ?? $f['q'] ?? '') . '</span><span style="color:' . $iconCol . ';font-size:18px;flex-shrink:0;margin-left:12px">+</span></summary><p style="margin-top:12px;padding-top:12px;border-top:1px solid #f1f5f9;color:#64748b;font-size:14px;line-height:1.6">' . $e($f['answer'] ?? $f['a'] ?? '') . "</p></details>\n";
        }
        return $h . "</div>\n";
    }

    private function rListV2(array $c, array $s, string $primary): string
    {
        $e = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES);
        $variant = $c['variant'] ?? 'check';
        $cols = (int)($c['columns'] ?? 1);
        $ic = $s['iconColor'] ?? $primary;
        $fs = $s['fontSize'] ?? '16px';
        $defIcon = $c['icon'] ?? "\xe2\x9c\x93";
        $items = [];
        foreach ($c['items'] ?? [] as $i) {
            if (is_string($i)) {
                $items[] = ['text' => $i, 'icon' => $defIcon, 'desc' => '', 'highlight' => false, 'strikethrough' => false];
            } else {
                $items[] = ['text' => $i['text'] ?? '', 'icon' => $i['icon'] ?? $defIcon, 'desc' => $i['desc'] ?? '', 'highlight' => !empty($i['highlight']), 'strikethrough' => !empty($i['strikethrough'])];
            }
        }
        if ($variant === 'cards') return $this->rListCards($items, $ic, $fs, $cols, $e);
        if ($variant === 'numbered') return $this->rListNumbered($items, $ic, $fs, $cols, $e);
        return $this->rListCheck($items, $ic, $fs, $cols, $e);
    }

    private function rListCheck(array $items, string $ic, string $fs, int $cols, callable $e): string
    {
        $gs = $cols > 1 ? 'display:grid;grid-template-columns:1fr 1fr;gap:6px 24px' : '';
        $h = "<ul style=\"list-style:none;padding:0;margin:0;{$gs}\">\n";
        foreach ($items as $it) {
            $ts = $it['strikethrough'] ? 'text-decoration:line-through;opacity:.5;' : '';
            if ($it['highlight']) $ts .= 'font-weight:700;';
            $icon = $it['strikethrough'] ? "\xe2\x9c\x97" : $e($it['icon']);
            $iCol = $it['strikethrough'] ? '#ef4444' : $ic;
            $mb = $it['desc'] ? '14' : '10';
            $badge = $it['highlight'] ? ' <span style="background:linear-gradient(135deg,#f59e0b,#f97316);color:#fff;font-size:10px;padding:1px 7px;border-radius:10px;font-weight:700;vertical-align:middle;margin-left:4px">NEU</span>' : '';
            $desc = $it['desc'] ? '<div style="font-size:13px;color:#64748b;margin-top:2px;font-weight:400">' . $e($it['desc']) . '</div>' : '';
            $h .= "<li style=\"display:flex;align-items:start;gap:10px;margin-bottom:{$mb}px;font-size:{$fs}\"><span style=\"color:{$iCol};font-weight:700;flex-shrink:0;min-width:20px;text-align:center\">{$icon}</span><div style=\"{$ts}\"><span>" . $e($it['text']) . "</span>{$badge}{$desc}</div></li>\n";
        }
        return $h . "</ul>\n";
    }

    private function rListNumbered(array $items, string $ic, string $fs, int $cols, callable $e): string
    {
        $gs = $cols > 1 ? 'display:grid;grid-template-columns:1fr 1fr;gap:6px 24px' : '';
        $h = "<ol style=\"list-style:none;padding:0;margin:0;{$gs}\">\n";
        foreach ($items as $idx => $it) {
            $ts = $it['strikethrough'] ? 'text-decoration:line-through;opacity:.5;' : '';
            if ($it['highlight']) $ts .= 'font-weight:700;';
            $mb = $it['desc'] ? '16' : '12';
            $num = $idx + 1;
            $desc = $it['desc'] ? '<div style="font-size:13px;color:#64748b;margin-top:2px;font-weight:400">' . $e($it['desc']) . '</div>' : '';
            $h .= "<li style=\"display:flex;align-items:start;gap:12px;margin-bottom:{$mb}px;font-size:{$fs}\"><span style=\"background:{$ic};color:#fff;min-width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;flex-shrink:0\">{$num}</span><div style=\"{$ts}padding-top:3px\"><span>" . $e($it['text']) . "</span>{$desc}</div></li>\n";
        }
        return $h . "</ol>\n";
    }

    private function rListCards(array $items, string $ic, string $fs, int $cols, callable $e): string
    {
        $cc = min($cols > 1 ? $cols : 2, 3);
        $h = "<div style=\"display:grid;grid-template-columns:repeat({$cc},1fr);gap:12px\">\n";
        foreach ($items as $it) {
            $bg = $it['highlight'] ? 'linear-gradient(135deg,rgba(139,92,246,.08),rgba(139,92,246,.04))' : '#f8fafc';
            $bd = $it['highlight'] ? '2px solid rgba(139,92,246,.3)' : '1px solid #e2e8f0';
            $op = $it['strikethrough'] ? 'opacity:.45;' : '';
            $td = $it['strikethrough'] ? 'text-decoration:line-through' : '';
            $desc = $it['desc'] ? '<div style="font-size:12px;color:#64748b;margin-top:4px">' . $e($it['desc']) . '</div>' : '';
            $h .= "<div style=\"background:{$bg};border:{$bd};border-radius:12px;padding:16px;text-align:center;{$op}\"><div style=\"font-size:24px;margin-bottom:6px\">" . $e($it['icon']) . "</div><div style=\"font-weight:600;font-size:{$fs};{$td}\">" . $e($it['text']) . "</div>{$desc}</div>\n";
        }
        return $h . "</div>\n";
    }

    private function imgFx(array $s): string
    {
        $st='';$sh=$s['shadowType']??'none';
        if($sh==='box')$st.="box-shadow:".intval($s['shadowX']??0)."px ".intval($s['shadowY']??4)."px ".intval($s['shadowBlur']??12)."px ".intval($s['shadowSpread']??0)."px ".($s['shadowColor']??'rgba(0,0,0,0.25)').";";
        elseif($sh==='drop')$st.="filter:drop-shadow(".intval($s['shadowX']??0)."px ".intval($s['shadowY']??4)."px ".intval($s['shadowBlur']??12)."px ".($s['shadowColor']??'rgba(0,0,0,0.25)').");";
        if(intval($s['borderWidth']??0)>0)$st.="border:".intval($s['borderWidth'])."px ".($s['borderStyle']??'solid')." ".($s['borderColor']??'#e2e8f0').";";
        $f=[];if(intval($s['imgGrayscale']??0)>0)$f[]='grayscale('.$s['imgGrayscale'].')';if(intval($s['imgBlur']??0)>0)$f[]='blur('.intval($s['imgBlur']).'px)';
        if(isset($s['imgBrightness'])&&intval($s['imgBrightness'])!==100)$f[]='brightness('.intval($s['imgBrightness']).'%)';
        if(isset($s['imgContrast'])&&intval($s['imgContrast'])!==100)$f[]='contrast('.intval($s['imgContrast']).'%)';
        if(isset($s['imgSaturate'])&&intval($s['imgSaturate'])!==100)$f[]='saturate('.intval($s['imgSaturate']).'%)';
        if(!empty($f)){if($sh==='drop')$st=str_replace('filter:','filter:'.implode(' ',$f).' ',$st);else $st.="filter:".implode(' ',$f).";";}
        if(isset($s['imgOpacity'])&&intval($s['imgOpacity'])<100)$st.='opacity:'.(intval($s['imgOpacity'])/100).';';
        if(!empty($s['hoverEffect'])&&$s['hoverEffect']!=='none')$st.='transition:all .3s ease;';
        return $st;
    }

    private function wFr(string $w):string{return match($w){'1/4'=>'1fr','1/3'=>'1fr','1/2'=>'1fr','2/3'=>'2fr','3/4'=>'3fr','2/4'=>'2fr',default=>$w.'fr'};}
    private function sCss(array $s):string{$map=['fontSize'=>'font-size','color'=>'color','textAlign'=>'text-align','fontWeight'=>'font-weight','lineHeight'=>'line-height','margin'=>'margin','padding'=>'padding','borderRadius'=>'border-radius','bgColor'=>'background','maxWidth'=>'max-width'];$r='';foreach($s as $k=>$v){if(isset($map[$k])&&$v!=='')$r.=$map[$k].':'.$v.';';}return $r;}
}
