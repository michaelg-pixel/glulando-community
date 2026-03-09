<?php
/**
 * glulando.de — Page Element Renderer V2
 * HTML-Renderer fuer die 18 neuen Builder-Elemente
 * Wird vom LandingPageBuilderController bei Publish aufgerufen.
 */
namespace Glulando\Services;

class PageElementRendererV2
{
    /**
     * Versucht ein V2-Element zu rendern.
     * @return string|null  HTML oder null wenn nicht unterstuetzt
     */
    public static function render(array $el, string $primary = '#8b5cf6'): ?string
    {
        $t = $el['type'] ?? '';
        $c = $el['content'] ?? [];
        $s = $el['styles'] ?? [];

        return match($t) {
            'email_optin'    => self::rOptin($c),
            'order_bump'     => self::rOrderBump($c),
            'pricing_table'  => self::rPricing($c, $primary),
            'popup_button'   => self::rPopupBtn($c, $s, $primary),
            'sticky_cta'     => self::rStickyCta($c),
            'trust_badges'   => self::rBadges($c),
            'star_rating'    => self::rStars($c),
            'logo_bar'       => self::rLogos($c),
            'counter'        => self::rCounter($c, $primary),
            'evergreen_timer'=> self::rTimer($c),
            'seats_counter'  => self::rSeats($c),
            'progress_bar'   => self::rProgress($c),
            'tabs'           => self::rTabs($c, $primary),
            'accordion'      => self::rAccordion($c),
            'before_after'   => self::rBeforeAfter($c),
            'carousel'       => self::rCarousel($c),
            'alert_box'      => self::rAlert($c),
            'cookie_banner'  => self::rCookie($c),
            default          => null,
        };
    }

    private static function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }

    private static function rOptin(array $c): string
    {
        $h = '<div style="background:#f8fafc;border-radius:16px;padding:24px;text-align:center">';
        $h .= '<div style="font-size:20px;font-weight:700;margin-bottom:4px">' . self::e($c['headline'] ?? '') . '</div>';
        $h .= '<div style="font-size:14px;color:#64748b;margin-bottom:16px">' . self::e($c['subline'] ?? '') . '</div>';
        if (!empty($c['name_field'])) $h .= '<input type="text" placeholder="Dein Name" style="width:100%;max-width:340px;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:8px;font-size:14px">';
        $btn = $c['btn_color'] ?? '#8b5cf6';
        $h .= '<form style="display:flex;gap:8px;max-width:400px;margin:0 auto">';
        $h .= '<input type="email" name="email" placeholder="' . self::e($c['placeholder'] ?? 'E-Mail') . '" required style="flex:1;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px">';
        $h .= '<button type="submit" style="background:' . $btn . ';color:#fff;padding:10px 20px;border:none;border-radius:8px;font-weight:600;font-size:14px;cursor:pointer">' . self::e($c['btn_text'] ?? 'Absenden') . '</button>';
        return $h . '</form></div>' . "\n";
    }

    private static function rOrderBump(array $c): string
    {
        $h = '<div style="border:2px dashed #f59e0b;border-radius:12px;padding:16px;background:#fffbeb">';
        $h .= '<label style="display:flex;gap:10px;align-items:start;cursor:pointer">';
        $h .= '<input type="checkbox" style="margin-top:3px;width:18px;height:18px;accent-color:#f59e0b">';
        $h .= '<div><div style="font-weight:700;font-size:15px">' . self::e($c['title'] ?? '') . '</div>';
        $h .= '<div style="font-size:13px;color:#78716c;margin-top:2px">' . self::e($c['desc'] ?? '') . '</div>';
        $h .= '<div style="margin-top:6px"><span style="font-weight:800;color:#f59e0b;font-size:18px">' . self::e($c['price'] ?? '') . '€</span>';
        if (!empty($c['original_price'])) $h .= ' <span style="text-decoration:line-through;color:#a8a29e;font-size:13px">' . self::e($c['original_price']) . '€</span>';
        return $h . '</div></div></label></div>' . "\n";
    }

    private static function rPricing(array $c, string $primary): string
    {
        $plans = $c['plans'] ?? [];
        $cols = count($plans) ?: 3;
        $h = "<div style=\"display:grid;grid-template-columns:repeat({$cols},1fr);gap:16px\">\n";
        foreach ($plans as $p) {
            $hl = !empty($p['highlight']);
            $bg = $hl ? "linear-gradient(135deg,{$primary}," . self::darken($primary) . ')' : '#f8fafc';
            $clr = $hl ? '#fff' : '#1f2937';
            $border = $hl ? '' : 'border:1px solid #e2e8f0;';
            $shadow = $hl ? 'box-shadow:0 8px 30px rgba(0,0,0,.15);transform:scale(1.02);' : '';
            $h .= "<div style=\"background:{$bg};color:{$clr};border-radius:16px;padding:24px;text-align:center;{$border}{$shadow}\">";
            $h .= '<div style="font-weight:700;font-size:16px;margin-bottom:8px">' . self::e($p['name'] ?? '') . '</div>';
            $h .= '<div style="font-size:36px;font-weight:800">' . self::e($p['price'] ?? '') . ' <span style="font-size:14px;opacity:.7">' . self::e(($p['currency'] ?? '€') . ($p['period'] ?? '')) . '</span></div>';
            $h .= '<div style="margin:16px 0;text-align:left;font-size:13px">';
            foreach ($p['features'] ?? [] as $f) $h .= '<div style="padding:4px 0">✓ ' . self::e($f) . '</div>';
            $btnBg = $hl ? '#fff' : $primary;
            $btnClr = $hl ? $primary : '#fff';
            $h .= '</div><a href="#" style="display:inline-block;padding:10px 24px;border-radius:10px;font-weight:700;font-size:14px;background:' . $btnBg . ';color:' . $btnClr . ';text-decoration:none">' . self::e($p['btn_text'] ?? 'Waehlen') . "</a></div>\n";
        }
        return $h . "</div>\n";
    }

    private static function rPopupBtn(array $c, array $s, string $primary): string
    {
        $bg = $s['bgColor'] ?? $primary;
        return '<div style="text-align:center"><a href="' . self::e($c['popup_content'] ?? '#') . '" style="display:inline-block;background:' . $bg . ';color:' . ($s['color'] ?? '#fff') . ';padding:' . ($s['padding'] ?? '14px 32px') . ';border-radius:' . ($s['borderRadius'] ?? '12px') . ';font-size:' . ($s['fontSize'] ?? '18px') . ';font-weight:700;text-decoration:none">' . self::e($c['text'] ?? '') . "</a></div>\n";
    }

    private static function rStickyCta(array $c): string
    {
        return '<div style="position:fixed;bottom:0;left:0;right:0;z-index:50;background:' . ($c['bg'] ?? '#1e293b') . ';padding:12px 24px;display:flex;align-items:center;justify-content:center;gap:16px">'
            . (!empty($c['subtext']) ? '<span style="color:#e2e8f0;font-size:13px;opacity:.8">' . self::e($c['subtext']) . '</span>' : '')
            . '<a href="' . self::e($c['url'] ?? '#') . '" style="background:#8b5cf6;color:#fff;padding:10px 24px;border-radius:8px;font-weight:700;font-size:14px;text-decoration:none">' . self::e($c['text'] ?? '') . "</a></div>\n";
    }

    private static function rBadges(array $c): string
    {
        $h = '<div style="display:flex;justify-content:center;gap:24px;flex-wrap:wrap;padding:16px 0">';
        foreach ($c['badges'] ?? [] as $b) {
            $h .= '<div style="text-align:center"><div style="font-size:24px;color:#10b981;margin-bottom:4px">✓</div><span style="font-size:12px;color:#64748b">' . self::e($b['label'] ?? '') . '</span></div>';
        }
        return $h . "</div>\n";
    }

    private static function rStars(array $c): string
    {
        $r = (float)($c['rating'] ?? 5);
        $full = (int)floor($r);
        $stars = str_repeat('★', $full) . ($r - $full >= 0.5 ? '½' : '') . str_repeat('☆', 5 - $full - ($r - $full >= 0.5 ? 1 : 0));
        return '<div style="text-align:center;padding:12px"><span style="color:#f59e0b;font-size:24px;letter-spacing:2px">' . $stars . '</span>'
            . '<div style="font-size:14px;margin-top:4px"><strong>' . self::e((string)$r) . '</strong>/5 — ' . self::e((string)($c['count'] ?? 0)) . ' ' . self::e($c['label'] ?? '') . "</div></div>\n";
    }

    private static function rLogos(array $c): string
    {
        $h = '<div style="text-align:center;padding:16px 0">';
        if (!empty($c['headline'])) $h .= '<div style="font-size:12px;text-transform:uppercase;letter-spacing:2px;color:#94a3b8;margin-bottom:12px">' . self::e($c['headline']) . '</div>';
        $h .= '<div style="display:flex;justify-content:center;gap:32px;flex-wrap:wrap;opacity:.5">';
        foreach ($c['logos'] ?? [] as $l) $h .= '<div style="background:#e2e8f0;border-radius:8px;padding:12px 24px;font-size:13px;font-weight:600;color:#64748b">' . self::e($l) . '</div>';
        return $h . "</div></div>\n";
    }

    private static function rCounter(array $c, string $primary): string
    {
        $h = '<div style="display:flex;justify-content:center;gap:40px;flex-wrap:wrap;padding:20px 0">';
        foreach ($c['items'] ?? [] as $i) {
            $h .= '<div style="text-align:center"><div style="font-size:36px;font-weight:800;color:' . $primary . '">' . self::e($i['number'] ?? '0') . self::e($i['suffix'] ?? '') . '</div><div style="font-size:13px;color:#64748b">' . self::e($i['label'] ?? '') . '</div></div>';
        }
        return $h . "</div>\n";
    }

    private static function rTimer(array $c): string
    {
        $uid = 'et_' . substr(md5(microtime()), 0, 6);
        $dur = (($c['duration_hours'] ?? 2) * 3600) + (($c['duration_min'] ?? 0) * 60);
        return '<div id="' . $uid . '" style="background:linear-gradient(135deg,#dc2626,#991b1b);border-radius:12px;padding:16px;text-align:center;color:#fff">'
            . '<div style="font-size:13px;opacity:.8;margin-bottom:8px">' . self::e($c['label'] ?? '') . '</div>'
            . '<div class="et-display" style="font-family:monospace;font-size:28px;font-weight:700"></div></div>'
            . "<script>(function(){var d={$dur},k='gl_et_{$uid}';var s=localStorage.getItem(k);if(!s){s=Date.now()+d*1000;localStorage.setItem(k,s)}s=parseInt(s);function u(){var r=Math.max(0,Math.floor((s-Date.now())/1000));var h=Math.floor(r/3600),m=Math.floor((r%3600)/60),sec=r%60;var el=document.querySelector('#{$uid} .et-display');if(el)el.textContent=String(h).padStart(2,'0')+':'+String(m).padStart(2,'0')+':'+String(sec).padStart(2,'0');if(r<=0){clearInterval(iv);var p=document.getElementById('{$uid}');" . (($c['expired_action'] ?? 'hide') === 'hide' ? "if(p)p.style.display='none'" : "if(el)el.textContent='" . self::e($c['expired_text'] ?? 'Abgelaufen') . "'") . "}}var iv=setInterval(u,1000);u()})()</script>\n";
    }

    private static function rSeats(array $c): string
    {
        $total = (int)($c['total'] ?? 20);
        $taken = (int)($c['taken'] ?? 13);
        $rem = $total - $taken;
        $pct = $total > 0 ? round($taken / $total * 100) : 0;
        $lbl = str_replace('{remaining}', (string)$rem, $c['label'] ?? '');
        return '<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:16px;text-align:center">'
            . '<div style="font-weight:700;color:#dc2626;font-size:16px;margin-bottom:8px">' . self::e($lbl) . '</div>'
            . '<div style="background:#fecaca;border-radius:99px;height:10px;overflow:hidden"><div style="background:#dc2626;height:100%;width:' . $pct . '%;border-radius:99px"></div></div>'
            . '<div style="font-size:12px;color:#9ca3af;margin-top:6px">' . $taken . ' von ' . $total . " vergeben</div></div>\n";
    }

    private static function rProgress(array $c): string
    {
        $pct = (int)($c['percent'] ?? 83);
        $lbl = str_replace('{percent}', (string)$pct, $c['label'] ?? '');
        $h = '<div style="padding:12px 0">';
        if (!empty($c['show_label'])) $h .= '<div style="font-weight:600;font-size:14px;margin-bottom:6px">' . self::e($lbl) . '</div>';
        return $h . '<div style="background:#e2e8f0;border-radius:99px;height:12px;overflow:hidden"><div style="background:' . ($c['color'] ?? '#ef4444') . ';height:100%;width:' . $pct . "%;border-radius:99px"></div></div></div>\n";
    }

    private static function rTabs(array $c, string $primary): string
    {
        $tabs = $c['tabs'] ?? [];
        $uid = 'tabs_' . substr(md5(microtime()), 0, 6);
        $h = "<div id=\"{$uid}\"><div style=\"display:flex;border-bottom:2px solid #e2e8f0\">";
        foreach ($tabs as $i => $t) {
            $h .= "<span onclick=\"document.querySelectorAll('#{$uid} .tp').forEach(function(p,j){p.style.display=j==={$i}?'block':'none'});document.querySelectorAll('#{$uid} .th').forEach(function(s,j){s.style.fontWeight=j==={$i}?'700':'400';s.style.borderBottom=j==={$i}?'2px solid {$primary}':'none';s.style.color=j==={$i}?'{$primary}':'#64748b'})\" class=\"th\" style=\"padding:10px 20px;cursor:pointer;font-size:14px;font-weight:" . ($i === 0 ? '700' : '400') . ";color:" . ($i === 0 ? $primary : '#64748b') . ";border-bottom:" . ($i === 0 ? "2px solid {$primary}" : 'none') . "\">" . self::e($t['title'] ?? 'Tab') . "</span>";
        }
        $h .= '</div>';
        foreach ($tabs as $i => $t) {
            $h .= '<div class="tp" style="padding:16px 4px;font-size:14px;display:' . ($i === 0 ? 'block' : 'none') . '">' . ($t['html'] ?? '') . '</div>';
        }
        return $h . "</div>\n";
    }

    private static function rAccordion(array $c): string
    {
        $h = '';
        foreach ($c['items'] ?? [] as $item) {
            $h .= '<details style="border:1px solid #e2e8f0;border-radius:10px;padding:14px;margin-bottom:6px"' . (!empty($item['open']) ? ' open' : '') . '>'
                . '<summary style="font-weight:600;cursor:pointer">' . self::e($item['title'] ?? '') . '</summary>'
                . '<div style="margin-top:10px;font-size:14px;color:#475569">' . ($item['html'] ?? '') . "</div></details>\n";
        }
        return $h;
    }

    private static function rBeforeAfter(array $c): string
    {
        if (empty($c['before_src']) && empty($c['after_src'])) return '';
        return '<div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;border-radius:12px;overflow:hidden">'
            . '<div style="position:relative"><img src="' . self::e($c['before_src'] ?? '') . '" style="width:100%;display:block" loading="lazy"><span style="position:absolute;bottom:8px;left:8px;background:rgba(0,0,0,.6);color:#fff;padding:2px 10px;border-radius:6px;font-size:12px;font-weight:600">' . self::e($c['before_label'] ?? 'Vorher') . '</span></div>'
            . '<div style="position:relative"><img src="' . self::e($c['after_src'] ?? '') . '" style="width:100%;display:block" loading="lazy"><span style="position:absolute;bottom:8px;left:8px;background:rgba(0,0,0,.6);color:#fff;padding:2px 10px;border-radius:6px;font-size:12px;font-weight:600">' . self::e($c['after_label'] ?? 'Nachher') . "</span></div></div>\n";
    }

    private static function rCarousel(array $c): string
    {
        $items = $c['items'] ?? [];
        if (!$items) return '';
        $uid = 'car_' . substr(md5(microtime()), 0, 6);
        $h = "<div id=\"{$uid}\" style=\"position:relative;overflow:hidden\">";
        foreach ($items as $i => $item) {
            $stars = str_repeat('★', (int)($item['rating'] ?? 5));
            $h .= '<div class="cs" style="background:#f8fafc;border-radius:16px;padding:24px;text-align:center;display:' . ($i === 0 ? 'block' : 'none') . '">'
                . '<div style="color:#f59e0b;margin-bottom:6px">' . $stars . '</div>'
                . '<p style="font-style:italic;margin-bottom:10px;color:#475569">"' . self::e($item['quote'] ?? '') . '"</p>'
                . '<div style="font-weight:600;font-size:14px">' . self::e($item['author'] ?? '') . '</div></div>';
        }
        $h .= '<div style="display:flex;justify-content:center;gap:6px;margin-top:12px">';
        foreach ($items as $i => $_) $h .= '<span class="cd" style="width:8px;height:8px;border-radius:50%;background:' . ($i === 0 ? '#8b5cf6' : '#cbd5e1') . ';display:inline-block"></span>';
        $h .= '</div></div>';
        $speed = (int)(($c['speed'] ?? 4) * 1000);
        if (!empty($c['auto'])) {
            $h .= "<script>(function(){var c=0,el=document.querySelectorAll('#{$uid} .cs'),d=document.querySelectorAll('#{$uid} .cd'),n=el.length;if(n<2)return;setInterval(function(){el[c].style.display='none';d[c].style.background='#cbd5e1';c=(c+1)%n;el[c].style.display='block';d[c].style.background='#8b5cf6'},{$speed})})()</script>";
        }
        return $h . "\n";
    }

    private static function rAlert(array $c): string
    {
        $colors = ['info' => ['#dbeafe','#1d4ed8','ℹ'], 'warning' => ['#fef3c7','#92400e','⚠'], 'success' => ['#d1fae5','#065f46','✓'], 'error' => ['#fee2e2','#991b1b','✕']];
        $col = $colors[$c['type'] ?? 'info'] ?? $colors['info'];
        return '<div style="background:' . $col[0] . ';color:' . $col[1] . ';border-radius:12px;padding:14px 16px;display:flex;align-items:start;gap:10px">'
            . '<span style="font-size:18px">' . $col[2] . '</span><div style="flex:1;font-size:14px">' . self::e($c['text'] ?? '') . "</div></div>\n";
    }

    private static function rCookie(array $c): string
    {
        $uid = 'cb_' . substr(md5(microtime()), 0, 6);
        return "<div id=\"{$uid}\" style=\"position:fixed;bottom:0;left:0;right:0;z-index:9999;background:#1e293b;padding:16px 24px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap\">"
            . '<div style="color:#e2e8f0;font-size:13px;flex:1;min-width:200px">🍪 ' . self::e($c['text'] ?? '') . ' <a href="' . self::e($c['link_url'] ?? '/datenschutz') . '" style="color:#93c5fd;text-decoration:underline">' . self::e($c['link_text'] ?? 'Datenschutz') . '</a></div>'
            . "<div style=\"display:flex;gap:8px\"><button onclick=\"document.getElementById('{$uid}').remove();localStorage.setItem('gl_cookies','1')\" style=\"background:#10b981;color:#fff;padding:8px 16px;border:none;border-radius:8px;font-weight:600;font-size:13px;cursor:pointer\">" . self::e($c['btn_accept'] ?? 'Akzeptieren') . "</button>"
            . "<button onclick=\"document.getElementById('{$uid}').remove()\" style=\"background:#475569;color:#fff;padding:8px 16px;border:none;border-radius:8px;font-weight:600;font-size:13px;cursor:pointer\">" . self::e($c['btn_decline'] ?? 'Ablehnen') . "</button></div></div>"
            . "<script>if(localStorage.getItem('gl_cookies')==='1')document.getElementById('{$uid}').remove()</script>\n";
    }

    private static function darken(string $hex): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        $r = max(0, hexdec(substr($hex,0,2)) - 40);
        $g = max(0, hexdec(substr($hex,2,2)) - 40);
        $b = max(0, hexdec(substr($hex,4,2)) - 40);
        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }
}
