<?php
/**
 * glulando.de — Visual Page Builder Controller v1.9
 * + Button FX (shadow, animation, hover, icon) in Publish-HTML
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;
use Glulando\Services\PageCreditCalculator;
use Glulando\Services\PageElementRendererV2;

class LandingPageBuilderController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function load(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $id = $params['id'] ?? '';
        if ($id === 'new') {
            Response::success([
                'page' => ['id' => 'new', 'title' => 'Neue Seite', 'slug' => '', 'page_type' => 'salespage', 'status' => 'draft', 'template' => 'modern', 'publish_count' => 0],
                'pageData' => ['sections' => [], 'globalStyles' => ['fontFamily' => 'Inter', 'primaryColor' => '#8b5cf6', 'bgColor' => '#ffffff', 'textColor' => '#1f2937']],
            ]);
            return;
        }
        if (!$id) { Response::error('ID fehlt', 400); return; }
        $page = $this->db->queryOne(
            "SELECT id, title, slug, page_type, page_data, body_html, primary_color, background_color, text_color, font_family, template, status, publish_count
             FROM landing_pages WHERE id=? AND webapp_id=?", [(int)$id, $wid]
        );
        if (!$page) { Response::error('Seite nicht gefunden', 404); return; }
        $pageData = json_decode($page->page_data ?? '', true);
        if (!$pageData && !empty($page->body_html)) {
            $pageData = ['sections' => [[
                'id' => 's_' . substr(uniqid(), -5), 'bg' => $page->background_color ?? '#ffffff', 'padding' => '40px 0',
                'columns' => [['id' => 'c_' . substr(uniqid(), -5), 'width' => '1', 'elements' => [[
                    'id' => 'e_' . substr(uniqid(), -5), 'type' => 'html',
                    'content' => ['html' => '(Bestehende Seite — im Builder neu aufbauen)'], 'styles' => []
                ]]]]
            ]], 'globalStyles' => ['fontFamily' => $page->font_family ?? 'Inter', 'primaryColor' => $page->primary_color ?? '#8b5cf6',
                'bgColor' => $page->background_color ?? '#ffffff', 'textColor' => $page->text_color ?? '#1f2937']];
        }
        if (!$pageData) {
            $pageData = ['sections' => [], 'globalStyles' => ['fontFamily' => $page->font_family ?? 'Inter',
                'primaryColor' => $page->primary_color ?? '#8b5cf6', 'bgColor' => $page->background_color ?? '#ffffff',
                'textColor' => $page->text_color ?? '#1f2937']];
        }
        Response::success([
            'page' => ['id' => $page->id, 'title' => $page->title, 'slug' => $page->slug,
                'page_type' => $page->page_type, 'status' => $page->status, 'template' => $page->template,
                'publish_count' => (int)($page->publish_count ?? 0)],
            'pageData' => $pageData,
        ]);
    }

    public function save(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $id = $params['id'] ?? '';
        if (!$id) { Response::error('ID fehlt', 400); return; }
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $pageData = $in['pageData'] ?? null;
        $title = $in['title'] ?? 'Neue Seite';
        if (!$pageData) { Response::error('Keine Daten', 400); return; }
        if (!isset($pageData['sections']) || !is_array($pageData['sections'])) {
            Response::error('Ungueltige Struktur', 400); return;
        }
        $json = json_encode($pageData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($id === 'new') {
            $userId = $GLOBALS['auth_user']->sub ?? 0;
            $slug = 'seite-' . substr(md5(microtime()), 0, 6);
            $newId = $this->db->insert(
                "INSERT INTO landing_pages (webapp_id, title, slug, page_type, page_data, status, publish_count, created_by, created_at)
                 VALUES (?, ?, ?, 'salespage', ?, 'draft', 0, ?, NOW())",
                [$wid, $title, $slug, $json, $userId]
            );
            Response::success(['saved' => true, 'id' => $newId, 'slug' => $slug, 'isNew' => true]);
            return;
        }
        $sql = "UPDATE landing_pages SET page_data=?, updated_at=NOW() WHERE id=? AND webapp_id=?";
        $p = [$json, (int)$id, $wid];
        if ($title && $title !== 'Neue Seite') {
            $sql = "UPDATE landing_pages SET page_data=?, title=?, updated_at=NOW() WHERE id=? AND webapp_id=?";
            $p = [$json, $title, (int)$id, $wid];
        }
        $this->db->execute($sql, $p);
        Response::success(['saved' => true]);
    }

    public function calculateCredits(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $userId = $GLOBALS['auth_user']->sub ?? 0;
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $pageData = $in['pageData'] ?? null;
        if (!$pageData || !isset($pageData['sections'])) { Response::error('Keine Daten', 400); return; }
        $id = $params['id'] ?? '';
        $pageId = ($id && $id !== 'new') ? (int)$id : 0;
        $calc = new PageCreditCalculator();
        Response::success($calc->canPublish($pageData, $pageId, $wid, $userId));
    }

    public function publish(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $userId = $GLOBALS['auth_user']->sub ?? 0;
        $id = $params['id'] ?? '';
        if (!$id || $id === 'new') { Response::error('Erst speichern', 400); return; }
        $page = $this->db->queryOne("SELECT id, slug, page_data, publish_count FROM landing_pages WHERE id=? AND webapp_id=?", [(int)$id, $wid]);
        if (!$page) { Response::error('Nicht gefunden', 404); return; }
        $pageData = json_decode($page->page_data ?? '', true);
        if (!$pageData || empty($pageData['sections'])) { Response::error('Keine Inhalte', 400); return; }
        $calc = new PageCreditCalculator();
        $costResult = $calc->canPublish($pageData, (int)$id, $wid, $userId);
        if (!$costResult['can_publish']) {
            Response::error('Nicht genug Credits. Benoetigt: ' . $costResult['cost'] . ', Vorhanden: ' . $costResult['balance'], 402,
                ['cost' => $costResult['cost'], 'balance' => $costResult['balance'], 'missing' => $costResult['missing'], 'breakdown' => $costResult['breakdown']]);
            return;
        }
        if ($costResult['cost'] > 0) {
            $creditService = new CreditService();
            foreach ($costResult['breakdown'] as $item) {
                if ($item['credits'] > 0) {
                    $balance = $creditService->getBalance($userId, $wid);
                    if ($balance < $item['credits']) break;
                    $this->db->execute("UPDATE user_credits SET balance = balance - ?, total_used = total_used + ? WHERE user_id = ? AND webapp_id = ? AND balance >= ?",
                        [$item['credits'], $item['credits'], $userId, $wid, $item['credits']]);
                    $newBal = $creditService->getBalance($userId, $wid);
                    $this->db->insert("INSERT INTO credit_transactions (user_id, webapp_id, amount, type, feature_key, description, balance_after, created_at) VALUES (?, ?, ?, 'usage', ?, ?, ?, NOW())",
                        [$userId, $wid, -$item['credits'], $item['key'], $item['label'], $newBal]);
                }
            }
        }
        $html = $this->renderToHtml($pageData);
        $this->db->execute("UPDATE landing_pages SET body_html=?, status='published', is_public=1, publish_count = COALESCE(publish_count, 0) + 1, updated_at=NOW() WHERE id=?", [$html, (int)$id]);
        Response::success(['published' => true, 'page_id' => (int)$id, 'slug' => $page->slug, 'credits_used' => $costResult['cost'], 'breakdown' => $costResult['breakdown']]);
    }

    public function upload(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if (empty($_FILES['image'])) { Response::error('Keine Datei', 400); return; }
        $file = $_FILES['image'];
        $allowed = ['image/jpeg','image/png','image/webp','image/gif'];
        if (!in_array($file['type'], $allowed)) { Response::error('Nur JPG/PNG/WebP/GIF', 400); return; }
        if ($file['size'] > 5 * 1024 * 1024) { Response::error('Max 5 MB', 400); return; }
        $ext = match($file['type']) { 'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif',default=>'jpg' };
        $dir = '/home/glulando/htdocs/glulando.de/public/uploads/lp/' . $wid;
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $name = uniqid('lp_') . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) { Response::error('Upload fehlgeschlagen', 500); return; }
        Response::success(['url' => '/uploads/lp/' . $wid . '/' . $name]);
    }

    // ─── Render ───
    private function renderToHtml(array $data): string
    {
        $gs = $data['globalStyles'] ?? [];
        $primary = $gs['primaryColor'] ?? '#8b5cf6';
        $bg = $gs['bgColor'] ?? '#ffffff';
        $text = $gs['textColor'] ?? '#1f2937';
        $font = $gs['fontFamily'] ?? 'Inter';

        $html = "<link rel=\"stylesheet\" href=\"https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css\">\n";
        $html .= "<link href=\"https://fonts.googleapis.com/css2?family=" . urlencode($font) . ":wght@400;600;700;800&display=swap\" rel=\"stylesheet\">\n";
        $html .= "<style>:root{--primary:{$primary};--bg:{$bg};--text:{$text};--font:{$font}}*{box-sizing:border-box;margin:0;padding:0}body{font-family:var(--font),system-ui,sans-serif;color:var(--text);background:var(--bg);line-height:1.6}img{max-width:100%;height:auto}a{color:inherit;text-decoration:none}"
            // Image hover
            . "[data-hover=\"zoom\"]:hover{transform:scale(1.05)}"
            . "[data-hover=\"bright\"]:hover{filter:brightness(115%)!important}"
            . "[data-hover=\"grayscale\"]:hover{filter:grayscale(0)!important}"
            . "[data-hover=\"shadow\"]:hover{box-shadow:0 12px 40px rgba(0,0,0,.3)!important}"
            . "[data-hover=\"lift\"]:hover{transform:translateY(-6px);box-shadow:0 12px 30px rgba(0,0,0,.15)!important}"
            // Button animations
            . "@keyframes lp-btn-bounce{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}"
            . "@keyframes lp-btn-pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.05)}}"
            . "@keyframes lp-btn-glow{0%,100%{box-shadow:0 0 5px rgba(139,92,246,.4)}50%{box-shadow:0 0 25px rgba(139,92,246,.8),0 0 50px rgba(139,92,246,.3)}}"
            . "@keyframes lp-btn-shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-4px)}75%{transform:translateX(4px)}}"
            . "@keyframes lp-btn-wiggle{0%,100%{transform:rotate(0)}25%{transform:rotate(-2deg)}75%{transform:rotate(2deg)}}"
            // Button hover
            . "[data-btn-hover=\"scale\"]:hover{transform:scale(1.06)!important}"
            . "[data-btn-hover=\"lift\"]:hover{transform:translateY(-3px)!important;box-shadow:0 8px 25px rgba(0,0,0,.2)!important}"
            . "[data-btn-hover=\"glow\"]:hover{box-shadow:0 0 20px rgba(139,92,246,.6),0 0 40px rgba(139,92,246,.2)!important}"
            . "[data-btn-hover=\"darken\"]:hover{filter:brightness(85%)!important}"
            . "[data-btn-hover=\"press\"]:hover{transform:scale(.97)!important}"
            . "@media(max-width:768px){section>div>div[style*='grid']{grid-template-columns:1fr!important}}</style>\n";

        foreach ($data['sections'] as $sec) {
            $sBg = $sec['bg'] ?? $bg;
            $sPad = $sec['padding'] ?? '60px 0';
            $bgImg = !empty($sec['bgImage']) ? "background-image:url('" . htmlspecialchars($sec['bgImage']) . "');background-size:cover;background-position:center;" : '';
            $html .= "<section style=\"background:{$sBg};padding:{$sPad};{$bgImg}\">\n<div style=\"max-width:1200px;margin:0 auto;padding:0 24px\">\n";
            $cols = $sec['columns'] ?? [];
            if (count($cols) > 1) {
                $gridCols = implode(' ', array_map(fn($c) => $this->widthToFr($c['width'] ?? '1'), $cols));
                $html .= "<div style=\"display:grid;grid-template-columns:{$gridCols};gap:24px;align-items:start\">\n";
                foreach ($cols as $col) { $html .= "<div>\n"; foreach ($col['elements'] ?? [] as $el) $html .= $this->renderElement($el, $primary); $html .= "</div>\n"; }
                $html .= "</div>\n";
            } else { foreach ($cols as $col) { foreach ($col['elements'] ?? [] as $el) $html .= $this->renderElement($el, $primary); } }
            $html .= "</div>\n</section>\n";
        }
        return $html;
    }

    private function renderElement(array $el, string $primary): string
    {
        $t = $el['type'] ?? '';
        $c = $el['content'] ?? [];
        $s = $el['styles'] ?? [];
        $e = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES);

        switch ($t) {
            case 'headline':
                $tag = $c['tag'] ?? 'h2';
                $st = $this->stylesToCss($s);
                return "<{$tag} style=\"{$st}\">" . ($c['html'] ?? $e($c['text'] ?? '')) . "</{$tag}>\n";

            case 'text':
                $st = $this->stylesToCss($s);
                return "<div style=\"{$st}\">" . ($c['html'] ?? $e($c['text'] ?? '')) . "</div>\n";

            case 'image':
                $src = $e($c['src'] ?? $c['url'] ?? '');
                if (!$src) return '';
                $mw = $s['maxWidth'] ?? '100%'; $h = $s['height'] ?? ''; $fit = $s['objectFit'] ?? 'cover';
                $align = $s['textAlign'] ?? 'center';
                $justify = match($align) { 'left' => 'flex-start', 'right' => 'flex-end', default => 'center' };
                $imgSt = "max-width:{$mw};width:100%;display:block;border-radius:" . ($c['borderRadius'] ?? '8px');
                if ($h && $h !== 'auto') $imgSt .= ";height:{$h};object-fit:{$fit}";
                $imgSt .= ';' . $this->buildImageFx($s);
                $hoverAttr = (!empty($s['hoverEffect']) && $s['hoverEffect'] !== 'none') ? ' data-hover="' . $e($s['hoverEffect']) . '"' : '';
                $imgTag = "<img src=\"{$src}\" alt=\"" . $e($c['alt'] ?? '') . "\" style=\"{$imgSt}\" loading=\"lazy\"{$hoverAttr}>";
                if (!empty($c['linkUrl'])) {
                    $imgTag = "<a href=\"" . $e($c['linkUrl']) . "\" target=\"" . $e($c['linkTarget'] ?? '_self') . "\">{$imgTag}</a>";
                }
                return "<div style=\"display:flex;justify-content:{$justify}\">{$imgTag}</div>\n";

            case 'button':
                $bg = $s['bgColor'] ?? $primary;
                $align = $s['textAlign'] ?? 'center';
                $bw = ($s['btnWidth'] ?? 'auto') === '100%' ? 'display:block;width:100%' : 'display:inline-block';
                $outline = $bg === 'transparent' ? ';border:2px solid ' . ($s['color'] ?? $primary) : '';
                $btnFx = $this->buildButtonFx($s);
                $btnAttrs = '';
                if (!empty($s['btnHover']) && $s['btnHover'] !== 'none') $btnAttrs .= ' data-btn-hover="' . $e($s['btnHover']) . '"';
                // Icon
                $text = $e($c['text'] ?? 'Button');
                $icon = !empty($c['btnIcon']) ? '<i class="fas ' . $e($c['btnIcon']) . '" style="font-size:inherit"></i>' : '';
                if ($icon) {
                    $gap = '<span style="display:inline-flex;align-items:center;gap:8px">';
                    $text = ($c['btnIconPos'] ?? 'right') === 'left' ? $gap . $icon . $text . '</span>' : $gap . $text . $icon . '</span>';
                }
                return "<div style=\"text-align:{$align}\"><a href=\"" . $e($c['url'] ?? '#') . "\" style=\"{$bw};background:{$bg};color:" . ($s['color'] ?? '#fff') . ";padding:" . ($s['padding'] ?? '14px 32px') . ";border-radius:" . ($s['borderRadius'] ?? '12px') . ";font-size:" . ($s['fontSize'] ?? '18px') . ";font-weight:700;text-decoration:none;text-align:center{$outline};{$btnFx}\"{$btnAttrs}>" . $text . "</a></div>\n";

            case 'video':
                return $this->rVideo($c, $this->stylesToCss($s));
            case 'divider':
                return "<hr style=\"border:none;border-top:" . ($s['thickness'] ?? '1') . "px solid " . ($s['color'] ?? '#e2e8f0') . ";margin:" . ($s['margin'] ?? '24px 0') . "\">\n";
            case 'spacer':
                return "<div style=\"height:" . ($c['height'] ?? '40px') . "\"></div>\n";
            case 'list':
                return $this->rList($c, $this->stylesToCss($s));
            case 'testimonial':
                return $this->rTestimonial($c, $this->stylesToCss($s));
            case 'faq':
                return $this->rFaq($c);
            case 'html':
                return ($c['html'] ?? '') . "\n";
            case 'price_box':
                return $this->rPriceBox($c, $s, $primary);
            case 'icon':
                return $this->rIcon($c, $s, $primary);
            default:
                return PageElementRendererV2::render($el, $primary) ?? '';
        }
    }

    private function buildImageFx(array $s): string
    {
        $st = '';
        $shadowType = $s['shadowType'] ?? 'none';
        if ($shadowType === 'box') {
            $st .= "box-shadow:" . intval($s['shadowX'] ?? 0) . "px " . intval($s['shadowY'] ?? 4) . "px " . intval($s['shadowBlur'] ?? 12) . "px " . intval($s['shadowSpread'] ?? 0) . "px " . ($s['shadowColor'] ?? 'rgba(0,0,0,0.25)') . ";";
        } elseif ($shadowType === 'drop') {
            $st .= "filter:drop-shadow(" . intval($s['shadowX'] ?? 0) . "px " . intval($s['shadowY'] ?? 4) . "px " . intval($s['shadowBlur'] ?? 12) . "px " . ($s['shadowColor'] ?? 'rgba(0,0,0,0.25)') . ");";
        }
        if (intval($s['borderWidth'] ?? 0) > 0) $st .= "border:" . intval($s['borderWidth']) . "px " . ($s['borderStyle'] ?? 'solid') . " " . ($s['borderColor'] ?? '#e2e8f0') . ";";
        $filters = [];
        if (intval($s['imgGrayscale'] ?? 0) > 0) $filters[] = 'grayscale(' . $s['imgGrayscale'] . ')';
        if (intval($s['imgBlur'] ?? 0) > 0) $filters[] = 'blur(' . intval($s['imgBlur']) . 'px)';
        if (isset($s['imgBrightness']) && intval($s['imgBrightness']) !== 100) $filters[] = 'brightness(' . intval($s['imgBrightness']) . '%)';
        if (isset($s['imgContrast']) && intval($s['imgContrast']) !== 100) $filters[] = 'contrast(' . intval($s['imgContrast']) . '%)';
        if (isset($s['imgSaturate']) && intval($s['imgSaturate']) !== 100) $filters[] = 'saturate(' . intval($s['imgSaturate']) . '%)';
        if (!empty($filters)) {
            if ($shadowType === 'drop') { $st = str_replace('filter:', 'filter:' . implode(' ', $filters) . ' ', $st); }
            else { $st .= "filter:" . implode(' ', $filters) . ";"; }
        }
        if (isset($s['imgOpacity']) && intval($s['imgOpacity']) < 100) $st .= 'opacity:' . (intval($s['imgOpacity']) / 100) . ';';
        if (!empty($s['hoverEffect']) && $s['hoverEffect'] !== 'none') $st .= 'transition:all .3s ease;';
        return $st;
    }

    private function buildButtonFx(array $s): string
    {
        $st = '';
        $sx = intval($s['btnShadowX'] ?? 0); $sy = intval($s['btnShadowY'] ?? 0);
        $sb = intval($s['btnShadowBlur'] ?? 0); $ss = intval($s['btnShadowSpread'] ?? 0);
        if ($sb > 0 || $sx !== 0 || $sy !== 0) {
            $st .= "box-shadow:{$sx}px {$sy}px {$sb}px {$ss}px " . ($s['btnShadowColor'] ?? 'rgba(0,0,0,0.25)') . ";";
        }
        if (!empty($s['btnAnimation']) && $s['btnAnimation'] !== 'none') {
            $dur = ['bounce' => '2s', 'pulse' => '2s', 'glow' => '2s', 'shake' => '0.8s', 'wiggle' => '1.5s'];
            $st .= "animation:lp-btn-" . $s['btnAnimation'] . " " . ($dur[$s['btnAnimation']] ?? '2s') . " infinite;";
        }
        if (!empty($s['btnHover']) && $s['btnHover'] !== 'none') $st .= 'transition:all .25s ease;';
        return $st;
    }

    private function rIcon(array $c, array $s, string $primary): string
    {
        $icon = htmlspecialchars($c['icon'] ?? 'fa-star');
        $size = $c['size'] ?? $s['fontSize'] ?? '48px';
        $color = $s['color'] ?? $primary;
        $align = $s['textAlign'] ?? 'center';
        $text = !empty($c['text']) ? '<div style="margin-top:8px;font-size:14px">' . htmlspecialchars($c['text']) . '</div>' : '';
        return "<div style=\"text-align:{$align}\"><i class=\"fas {$icon}\" style=\"font-size:{$size};color:{$color}\"></i>{$text}</div>\n";
    }

    private function rVideo(array $c, string $st): string { $url = $c['embedUrl'] ?? ''; if (!$url) return ''; return "<div style=\"position:relative;padding-bottom:56.25%;height:0;border-radius:12px;overflow:hidden\"><iframe src=\"" . htmlspecialchars($url) . "\" style=\"position:absolute;inset:0;width:100%;height:100%\" frameborder=\"0\" allowfullscreen loading=\"lazy\"></iframe></div>\n"; }
    private function rList(array $c, string $st): string { $h = "<ul style=\"list-style:none;padding:0;{$st}\">\n"; foreach ($c['items'] ?? [] as $i) { $t = is_array($i) ? htmlspecialchars($i['text'] ?? '') : htmlspecialchars($i); $h .= "<li style=\"display:flex;gap:8px;margin-bottom:8px\"><span style=\"color:var(--primary);font-weight:700\">" . ($c['icon'] ?? '✓') . "</span><span>{$t}</span></li>\n"; } return $h . "</ul>\n"; }
    private function rTestimonial(array $c, string $st): string { $stars = str_repeat('★', (int)($c['rating'] ?? 5)); return "<div style=\"background:#f8fafc;border-radius:16px;padding:24px;{$st}\"><div style=\"color:#f59e0b;margin-bottom:8px\">{$stars}</div><p style=\"font-style:italic;margin-bottom:12px\">\"" . htmlspecialchars($c['quote'] ?? $c['text'] ?? '') . "\"</p><div style=\"font-weight:600\">" . htmlspecialchars($c['author'] ?? '') . "</div></div>\n"; }
    private function rFaq(array $c): string { $h = ''; foreach ($c['items'] ?? [] as $f) { $h .= "<details style=\"background:#f8fafc;border-radius:12px;padding:16px;margin-bottom:8px\"><summary style=\"font-weight:600;cursor:pointer\">" . htmlspecialchars($f['question'] ?? $f['q'] ?? '') . "</summary><p style=\"margin-top:12px;opacity:.8\">" . htmlspecialchars($f['answer'] ?? $f['a'] ?? '') . "</p></details>\n"; } return $h; }
    private function rPriceBox(array $c, array $s, string $p): string { $h = "<div style=\"background:#fff;border:2px solid #e2e8f0;border-radius:16px;padding:32px;text-align:center\"><h3>" . htmlspecialchars($c['title'] ?? '') . "</h3><div style=\"font-size:36px;font-weight:800;color:{$p};margin:8px 0 16px\">" . htmlspecialchars($c['price'] ?? '') . "</div><ul style=\"list-style:none;padding:0;margin-bottom:24px\">"; foreach ($c['features'] ?? [] as $f) $h .= "<li style=\"padding:6px 0;border-bottom:1px solid #f3f4f6\">✓ " . htmlspecialchars(is_array($f)?($f['text']??''):$f) . "</li>"; return $h . "</ul><a href=\"" . htmlspecialchars($c['buttonUrl'] ?? '#') . "\" style=\"display:inline-block;background:{$p};color:#fff;padding:12px 28px;border-radius:10px;font-weight:700;text-decoration:none\">" . htmlspecialchars($c['buttonText'] ?? 'Kaufen') . "</a></div>\n"; }
    private function widthToFr(string $w): string { return match($w) { '1/4'=>'1fr','1/3'=>'1fr','1/2'=>'1fr','2/3'=>'2fr','3/4'=>'3fr','2/4'=>'2fr',default=>$w.'fr' }; }
    private function stylesToCss(array $s): string { $map = ['fontSize'=>'font-size','color'=>'color','textAlign'=>'text-align','fontWeight'=>'font-weight','lineHeight'=>'line-height','margin'=>'margin','padding'=>'padding','borderRadius'=>'border-radius','bgColor'=>'background','maxWidth'=>'max-width']; $css = ''; foreach ($s as $k => $v) { if (isset($map[$k]) && $v !== '') $css .= $map[$k].':'.$v.';'; } return $css; }
}
