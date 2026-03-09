<?php
/**
 * glulando.de — Visual Page Builder Controller v1.1
 * FIX: Router-kompatible Methoden-Signaturen (array $params)
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class LandingPageBuilderController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /api/admin/lp-builder/{id} */
    public function load(string $id = '', array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if (!$id) $id = $params['id'] ?? '';
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $page = $this->db->queryOne(
            "SELECT id, title, slug, page_type, page_data, body_html, primary_color, background_color, text_color, font_family, template, status
             FROM landing_pages WHERE id=? AND webapp_id=?",
            [(int)$id, $wid]
        );
        if (!$page) { Response::error('Seite nicht gefunden', 404); return; }

        $pageData = json_decode($page->page_data ?? '', true);

        if (!$pageData && !empty($page->body_html)) {
            $pageData = [
                'sections' => [[
                    'id' => 's_' . substr(uniqid(), -5),
                    'bg' => $page->background_color ?? '#ffffff',
                    'padding' => '40px 0',
                    'columns' => [[
                        'id' => 'c_' . substr(uniqid(), -5),
                        'width' => '1',
                        'elements' => [[
                            'id' => 'e_' . substr(uniqid(), -5),
                            'type' => 'html',
                            'content' => ['html' => '(Bestehende Seite — im Builder neu aufbauen)'],
                            'styles' => []
                        ]]
                    ]]
                ]],
                'globalStyles' => [
                    'fontFamily' => $page->font_family ?? 'Inter',
                    'primaryColor' => $page->primary_color ?? '#8b5cf6',
                    'bgColor' => $page->background_color ?? '#ffffff',
                    'textColor' => $page->text_color ?? '#1f2937',
                ]
            ];
        }

        if (!$pageData) {
            $pageData = [
                'sections' => [],
                'globalStyles' => [
                    'fontFamily' => $page->font_family ?? 'Inter',
                    'primaryColor' => $page->primary_color ?? '#8b5cf6',
                    'bgColor' => $page->background_color ?? '#ffffff',
                    'textColor' => $page->text_color ?? '#1f2937',
                ]
            ];
        }

        Response::success([
            'page' => [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'page_type' => $page->page_type,
                'status' => $page->status,
                'template' => $page->template,
            ],
            'pageData' => $pageData,
        ]);
    }

    /** POST /api/admin/lp-builder/{id}/save */
    public function save(string $id = '', array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if (!$id) $id = $params['id'] ?? '';
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $pageData = $in['pageData'] ?? null;
        $title = $in['title'] ?? null;

        if (!$pageData) { Response::error('Keine Daten', 400); return; }
        if (!isset($pageData['sections']) || !is_array($pageData['sections'])) {
            Response::error('Ungueltige Struktur', 400); return;
        }

        $json = json_encode($pageData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $sql = "UPDATE landing_pages SET page_data=?, updated_at=NOW() WHERE id=? AND webapp_id=?";
        $params = [$json, (int)$id, $wid];

        if ($title) {
            $sql = "UPDATE landing_pages SET page_data=?, title=?, updated_at=NOW() WHERE id=? AND webapp_id=?";
            $params = [$json, $title, (int)$id, $wid];
        }

        $this->db->execute($sql, $params);
        Response::success(['saved' => true]);
    }

    /** POST /api/admin/lp-builder/{id}/publish */
    public function publish(string $id = '', array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if (!$id) $id = $params['id'] ?? '';
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $page = $this->db->queryOne(
            "SELECT id, page_data, primary_color, font_family FROM landing_pages WHERE id=? AND webapp_id=?",
            [(int)$id, $wid]
        );
        if (!$page) { Response::error('Nicht gefunden', 404); return; }

        $pageData = json_decode($page->page_data ?? '', true);
        if (!$pageData || empty($pageData['sections'])) {
            Response::error('Keine Inhalte zum Veroeffentlichen', 400); return;
        }

        $html = $this->renderToHtml($pageData);

        $this->db->execute(
            "UPDATE landing_pages SET body_html=?, status='published', is_public=1, updated_at=NOW() WHERE id=?",
            [$html, (int)$id]
        );

        Response::success(['published' => true, 'page_id' => (int)$id]);
    }

    /** POST /api/admin/lp-builder/upload */
    public function upload(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if (empty($_FILES['image'])) { Response::error('Keine Datei', 400); return; }

        $file = $_FILES['image'];
        $allowed = ['image/jpeg','image/png','image/webp','image/gif'];
        if (!in_array($file['type'], $allowed)) { Response::error('Nur JPG/PNG/WebP/GIF', 400); return; }
        if ($file['size'] > 5 * 1024 * 1024) { Response::error('Max 5 MB', 400); return; }

        $ext = match($file['type']) {
            'image/jpeg' => 'jpg', 'image/png' => 'png',
            'image/webp' => 'webp', 'image/gif' => 'gif', default => 'jpg'
        };
        $dir = '/home/glulando/htdocs/glulando.de/public/uploads/lp/' . $wid;
        if (!is_dir($dir)) mkdir($dir, 0775, true);

        $name = uniqid('lp_') . '.' . $ext;
        $path = $dir . '/' . $name;

        if (!move_uploaded_file($file['tmp_name'], $path)) {
            Response::error('Upload fehlgeschlagen', 500); return;
        }

        Response::success(['url' => '/uploads/lp/' . $wid . '/' . $name]);
    }

    private function renderToHtml(array $data): string
    {
        $gs = $data['globalStyles'] ?? [];
        $font = $gs['fontFamily'] ?? 'Inter';
        $primary = $gs['primaryColor'] ?? '#8b5cf6';
        $bg = $gs['bgColor'] ?? '#ffffff';
        $text = $gs['textColor'] ?? '#1f2937';

        $html = "<style>:root{--primary:{$primary};--bg:{$bg};--text:{$text};--font:{$font}}*{box-sizing:border-box;margin:0;padding:0}body{font-family:var(--font),system-ui,sans-serif;color:var(--text);background:var(--bg);line-height:1.6}</style>\n";

        foreach ($data['sections'] as $sec) {
            $sBg = $sec['bg'] ?? $bg;
            $sPad = $sec['padding'] ?? '60px 0';
            $bgImg = !empty($sec['bgImage']) ? "background-image:url('" . htmlspecialchars($sec['bgImage']) . "');background-size:cover;background-position:center;" : '';
            $html .= "<section style=\"background:{$sBg};padding:{$sPad};{$bgImg}\">\n<div style=\"max-width:1200px;margin:0 auto;padding:0 24px\">\n";

            $cols = $sec['columns'] ?? [];
            if (count($cols) > 1) {
                $gridCols = implode(' ', array_map(fn($c) => $this->widthToFr($c['width'] ?? '1'), $cols));
                $html .= "<div style=\"display:grid;grid-template-columns:{$gridCols};gap:24px;align-items:start\">\n";
                foreach ($cols as $col) {
                    $html .= "<div>\n";
                    foreach ($col['elements'] ?? [] as $el) $html .= $this->renderElement($el, $primary);
                    $html .= "</div>\n";
                }
                $html .= "</div>\n";
            } else {
                foreach ($cols as $col) {
                    foreach ($col['elements'] ?? [] as $el) $html .= $this->renderElement($el, $primary);
                }
            }
            $html .= "</div>\n</section>\n";
        }
        return $html;
    }

    private function renderElement(array $el, string $primary): string
    {
        $t = $el['type'] ?? '';
        $c = $el['content'] ?? [];
        $s = $el['styles'] ?? [];
        $st = $this->stylesToCss($s);

        return match($t) {
            'headline' => $this->rTag($c, $st),
            'text' => "<div style=\"{$st}\">" . ($c['html'] ?? htmlspecialchars($c['text'] ?? '')) . "</div>\n",
            'image' => $this->rImage($c, $st),
            'button' => $this->rButton($c, $s, $primary),
            'video' => $this->rVideo($c, $st),
            'divider' => "<hr style=\"border:none;border-top:" . ($s['thickness'] ?? '1') . "px solid " . ($s['color'] ?? '#e2e8f0') . ";margin:" . ($s['margin'] ?? '24px 0') . "\">\n",
            'spacer' => "<div style=\"height:" . ($c['height'] ?? '40px') . "\"></div>\n",
            'list' => $this->rList($c, $st),
            'testimonial' => $this->rTestimonial($c, $st),
            'countdown' => "<div data-countdown-mode=\"" . ($c['mode'] ?? 'evergreen') . "\" data-duration=\"" . ($c['duration'] ?? 15) . "\">[Countdown]</div>\n",
            'faq' => $this->rFaq($c),
            'html' => ($c['html'] ?? '') . "\n",
            'price_box' => $this->rPriceBox($c, $s, $primary),
            'icon' => "<div style=\"text-align:center;font-size:" . ($s['fontSize'] ?? '48px') . ";{$st}\">" . ($c['icon'] ?? '⭐') . "</div>\n",
            default => "<!-- unknown: {$t} -->\n",
        };
    }

    private function rTag(array $c, string $st): string
    {
        $tag = $c['tag'] ?? 'h2';
        $text = $c['html'] ?? htmlspecialchars($c['text'] ?? '');
        return "<{$tag} style=\"{$st}\">{$text}</{$tag}>\n";
    }

    private function rImage(array $c, string $st): string
    {
        $src = htmlspecialchars($c['src'] ?? $c['url'] ?? '');
        if (!$src) return '';
        $alt = htmlspecialchars($c['alt'] ?? '');
        $r = $c['borderRadius'] ?? '8px';
        return "<img src=\"{$src}\" alt=\"{$alt}\" style=\"max-width:100%;height:auto;border-radius:{$r};{$st}\" loading=\"lazy\">\n";
    }

    private function rButton(array $c, array $s, string $primary): string
    {
        $text = htmlspecialchars($c['text'] ?? 'Klick');
        $href = htmlspecialchars($c['url'] ?? '#');
        $bg = $s['bgColor'] ?? $primary;
        $color = $s['color'] ?? '#ffffff';
        $pad = $s['padding'] ?? '14px 32px';
        $rad = $s['borderRadius'] ?? '12px';
        $fs = $s['fontSize'] ?? '18px';
        return "<a href=\"{$href}\" style=\"display:inline-block;background:{$bg};color:{$color};padding:{$pad};border-radius:{$rad};font-size:{$fs};font-weight:700;text-decoration:none;text-align:center\">{$text}</a>\n";
    }

    private function rVideo(array $c, string $st): string
    {
        $url = $c['embedUrl'] ?? '';
        if (!$url && !empty($c['video_id'])) {
            $url = match($c['video_type'] ?? 'youtube') {
                'youtube' => "https://www.youtube-nocookie.com/embed/{$c['video_id']}?rel=0",
                'vimeo' => "https://player.vimeo.com/video/{$c['video_id']}",
                default => '',
            };
        }
        if (!$url) return '';
        return "<div style=\"position:relative;padding-bottom:56.25%;height:0;overflow:hidden;border-radius:12px;{$st}\"><iframe src=\"" . htmlspecialchars($url) . "\" style=\"position:absolute;top:0;left:0;width:100%;height:100%\" frameborder=\"0\" allowfullscreen loading=\"lazy\"></iframe></div>\n";
    }

    private function rList(array $c, string $st): string
    {
        $items = $c['items'] ?? [];
        $icon = $c['icon'] ?? '✓';
        $h = "<ul style=\"list-style:none;padding:0;{$st}\">\n";
        foreach ($items as $item) {
            $txt = is_array($item) ? htmlspecialchars($item['text'] ?? '') : htmlspecialchars($item);
            $h .= "<li style=\"display:flex;align-items:start;gap:8px;margin-bottom:8px\"><span style=\"color:var(--primary);font-weight:700\">{$icon}</span><span>{$txt}</span></li>\n";
        }
        return $h . "</ul>\n";
    }

    private function rTestimonial(array $c, string $st): string
    {
        $quote = htmlspecialchars($c['quote'] ?? $c['text'] ?? '');
        $author = htmlspecialchars($c['author'] ?? '');
        $role = htmlspecialchars($c['role'] ?? '');
        $rating = (int)($c['rating'] ?? 5);
        $stars = str_repeat('★', $rating) . str_repeat('☆', 5 - $rating);
        return "<div style=\"background:#f8fafc;border-radius:16px;padding:24px;{$st}\"><div style=\"color:#f59e0b;margin-bottom:8px\">{$stars}</div><p style=\"font-style:italic;margin-bottom:12px\">\"{$quote}\"</p><div style=\"font-weight:600\">{$author}" . ($role ? " <span style=\"opacity:0.6\">· {$role}</span>" : '') . "</div></div>\n";
    }

    private function rFaq(array $c): string
    {
        $items = $c['items'] ?? [];
        $h = '';
        foreach ($items as $faq) {
            $q = htmlspecialchars($faq['question'] ?? $faq['q'] ?? '');
            $a = htmlspecialchars($faq['answer'] ?? $faq['a'] ?? '');
            $h .= "<details style=\"background:#f8fafc;border-radius:12px;padding:16px;margin-bottom:8px\"><summary style=\"font-weight:600;cursor:pointer\">{$q}</summary><p style=\"margin-top:12px;opacity:0.8\">{$a}</p></details>\n";
        }
        return $h;
    }

    private function rPriceBox(array $c, array $s, string $primary): string
    {
        $title = htmlspecialchars($c['title'] ?? 'Paket');
        $price = htmlspecialchars($c['price'] ?? '€99');
        $features = $c['features'] ?? [];
        $btnText = htmlspecialchars($c['buttonText'] ?? 'Jetzt kaufen');
        $btnUrl = htmlspecialchars($c['buttonUrl'] ?? '#');
        $h = "<div style=\"background:#fff;border:2px solid #e2e8f0;border-radius:16px;padding:32px;text-align:center\">";
        $h .= "<h3 style=\"font-size:20px;margin-bottom:8px\">{$title}</h3>";
        $h .= "<div style=\"font-size:36px;font-weight:800;color:{$primary};margin-bottom:16px\">{$price}</div>";
        $h .= "<ul style=\"list-style:none;padding:0;margin-bottom:24px\">";
        foreach ($features as $f) $h .= "<li style=\"padding:6px 0;border-bottom:1px solid #f3f4f6\">✓ " . htmlspecialchars(is_array($f) ? ($f['text'] ?? '') : $f) . "</li>";
        $h .= "</ul><a href=\"{$btnUrl}\" style=\"display:inline-block;background:{$primary};color:#fff;padding:12px 28px;border-radius:10px;font-weight:700;text-decoration:none\">{$btnText}</a></div>\n";
        return $h;
    }

    private function widthToFr(string $w): string
    {
        return match($w) {
            '1/4' => '1fr', '1/3' => '1fr', '1/2' => '1fr',
            '2/3' => '2fr', '3/4' => '3fr', '2/4' => '2fr',
            default => $w . 'fr',
        };
    }

    private function stylesToCss(array $s): string
    {
        $map = ['fontSize'=>'font-size','color'=>'color','textAlign'=>'text-align',
                'fontWeight'=>'font-weight','lineHeight'=>'line-height',
                'margin'=>'margin','padding'=>'padding','borderRadius'=>'border-radius',
                'bgColor'=>'background','maxWidth'=>'max-width'];
        $css = '';
        foreach ($s as $k => $v) {
            if (isset($map[$k]) && $v !== '') $css .= $map[$k] . ':' . $v . ';';
        }
        return $css;
    }
}
