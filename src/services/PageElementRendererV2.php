<?php
/**
 * glulando.de — Page Element Renderer V2 v1.2
 * Order Bump: 4 Varianten + Checkout-Redirect bei Checkbox
 */
namespace Glulando\Services;

class PageElementRendererV2
{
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

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    private static function rOptin(array $c): string
    {
        $headline = self::e($c['headline'] ?? '');
        $subline = self::e($c['subline'] ?? '');
        $placeholder = self::e($c['placeholder'] ?? 'E-Mail');
        $btnText = self::e($c['btn_text'] ?? 'Absenden');
        $btnColor = $c['btn_color'] ?? '#8b5cf6';
        $h = '<div style="background:#f8fafc;border-radius:16px;padding:24px;text-align:center">';
        $h .= '<div style="font-size:20px;font-weight:700;margin-bottom:4px">' . $headline . '</div>';
        $h .= '<div style="font-size:14px;color:#64748b;margin-bottom:16px">' . $subline . '</div>';
        if (!empty($c['name_field'])) {
            $h .= '<input type="text" placeholder="Dein Name" style="width:100%;max-width:340px;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:8px;font-size:14px">';
        }
        $h .= '<form style="display:flex;gap:8px;max-width:400px;margin:0 auto">';
        $h .= '<input type="email" name="email" placeholder="' . $placeholder . '" required style="flex:1;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px">';
        $h .= '<button type="submit" style="background:' . $btnColor . ';color:#fff;padding:10px 20px;border:none;border-radius:8px;font-weight:600;font-size:14px;cursor:pointer">' . $btnText . '</button>';
        $h .= '</form></div>';
        return $h . "\n";
    }

    private static function rOrderBump(array $c): string
    {
        $v = $c['variant'] ?? 'minimal';
        $col = $c['highlight_color'] ?? '#f59e0b';
        $title = self::e($c['title'] ?? '');
        $desc = self::e($c['desc'] ?? '');
        $price = self::e($c['price'] ?? '');
        $origPrice = self::e($c['original_price'] ?? '');
        $url = self::e($c['checkout_url'] ?? '');
        $benefits = $c['benefits'] ?? [];
        $badge = self::e($c['badge_text'] ?? '');
        $urgency = self::e($c['urgency_text'] ?? '');
        $guarantee = self::e($c['guarantee_text'] ?? '');
        $cta = self::e($c['cta_label'] ?? '');
        $imgUrl = self::e($c['image_url'] ?? '');

        // Calculate savings
        $p = floatval($c['price'] ?? 0);
        $op = floatval($c['original_price'] ?? 0);
        $savings = ($op > $p && $p > 0) ? (int)round((1 - $p / $op) * 100) : 0;
        if ($badge) $badge = str_replace('{savings}', (string)$savings, $badge);

        // Checkbox redirect JS
        $cbJs = $url ? 'onchange="if(this.checked)window.location.href=\'' . $url . '\'"' : '';

        // Price HTML
        $priceHtml = '<span style="font-weight:800;color:' . $col . ';font-size:20px">' . $price . '&euro;</span>';
        if ($origPrice) $priceHtml .= ' <span style="text-decoration:line-through;color:#a8a29e;font-size:13px">' . $origPrice . '&euro;</span>';
        if ($savings > 0) $priceHtml .= ' <span style="background:#dcfce7;color:#15803d;font-size:11px;font-weight:700;padding:2px 8px;border-radius:6px">-' . $savings . '%</span>';

        // Benefits HTML
        $bHtml = '';
        if ($benefits) {
            $bHtml = '<div style="margin-top:8px">';
            foreach ($benefits as $b) {
                $bHtml .= '<div style="font-size:12px;color:#4b5563;padding:2px 0">&#10003; ' . self::e($b) . '</div>';
            }
            $bHtml .= '</div>';
        }

        // Urgency + Guarantee
        $urgHtml = $urgency ? '<div style="font-size:11px;color:#dc2626;font-weight:600;margin-top:6px">&#9889; ' . $urgency . '</div>' : '';
        $garHtml = $guarantee ? '<div style="font-size:11px;color:#64748b;margin-top:4px">&#128737; ' . $guarantee . '</div>' : '';
        $ctaHtml = $cta ? '<div style="font-weight:700;font-size:13px;color:' . $col . ';margin-top:4px">' . $cta . '</div>' : '';
        $imgHtml = $imgUrl ? '<img src="' . $imgUrl . '" style="width:72px;height:72px;object-fit:cover;border-radius:10px;flex-shrink:0" loading="lazy">' : '';

        // ── Minimal ──
        if ($v === 'minimal') {
            return '<div style="border:2px dashed ' . $col . ';border-radius:12px;padding:16px;background:' . $col . '0a">'
                . '<label style="display:flex;gap:10px;align-items:start;cursor:pointer">'
                . '<input type="checkbox" ' . $cbJs . ' style="margin-top:3px;width:18px;height:18px;accent-color:' . $col . '">'
                . '<div style="flex:1"><div style="font-weight:700;font-size:15px">' . $title . '</div>'
                . '<div style="font-size:13px;color:#78716c;margin-top:2px">' . $desc . '</div>'
                . '<div style="margin-top:6px">' . $priceHtml . '</div>'
                . $ctaHtml . '</div></label></div>' . "\n";
        }

        // ── Card ──
        if ($v === 'card') {
            $badgeBar = $badge ? '<div style="background:' . $col . ';color:#fff;text-align:center;font-size:12px;font-weight:700;padding:6px">' . $badge . '</div>' : '';
            return '<div style="border:2px solid ' . $col . ';border-radius:16px;overflow:hidden;background:#fff">'
                . $badgeBar
                . '<div style="padding:16px"><label style="display:flex;gap:12px;align-items:start;cursor:pointer">'
                . '<input type="checkbox" ' . $cbJs . ' style="margin-top:3px;width:20px;height:20px;accent-color:' . $col . '">'
                . $imgHtml
                . '<div style="flex:1"><div style="font-weight:700;font-size:16px">' . $title . '</div>'
                . '<div style="font-size:13px;color:#78716c;margin-top:2px">' . $desc . '</div>'
                . $bHtml . '<div style="margin-top:8px">' . $priceHtml . '</div>'
                . $urgHtml . $garHtml . $ctaHtml
                . '</div></label></div></div>' . "\n";
        }

        // ── Ribbon ──
        if ($v === 'ribbon') {
            $ribbonBadge = $badge ? '<div style="position:absolute;top:-1px;right:20px;background:' . $col . ';color:#fff;font-size:11px;font-weight:700;padding:4px 14px;border-radius:0 0 8px 8px">' . $badge . '</div>' : '';
            return '<div style="position:relative;border:2px solid ' . $col . ';border-radius:16px;padding:20px;padding-top:28px;background:' . $col . '08">'
                . $ribbonBadge
                . '<label style="display:flex;gap:12px;align-items:start;cursor:pointer">'
                . '<input type="checkbox" ' . $cbJs . ' style="margin-top:3px;width:20px;height:20px;accent-color:' . $col . '">'
                . $imgHtml
                . '<div style="flex:1"><div style="font-weight:700;font-size:16px">' . $title . '</div>'
                . '<div style="font-size:13px;color:#78716c;margin-top:2px">' . $desc . '</div>'
                . $bHtml . '<div style="margin-top:8px">' . $priceHtml . '</div>'
                . $urgHtml . $garHtml . $ctaHtml
                . '</div></label></div>' . "\n";
        }

        // ── Premium (Glow) ──
        $uid = 'ob_' . substr(md5((string)microtime(true)), 0, 6);
        $glowCss = '';
        if (!empty($c['animate'])) {
            $glowCss = '<style>@keyframes ' . $uid . 'g{0%,100%{box-shadow:0 0 8px ' . $col . '44}50%{box-shadow:0 0 20px ' . $col . '88}}</style>';
        }
        $anim = !empty($c['animate']) ? 'animation:' . $uid . 'g 2s ease-in-out infinite;' : '';
        $badgeBar = $badge ? '<div style="background:linear-gradient(135deg,' . $col . ',' . $col . 'cc);color:#fff;text-align:center;font-size:13px;font-weight:700;padding:8px;letter-spacing:.5px">&#128293; ' . $badge . '</div>' : '';
        $ctaBtn = $cta ? '<div style="margin-top:10px;background:' . $col . ';color:#fff;text-align:center;padding:10px 16px;border-radius:10px;font-weight:700;font-size:14px">' . $cta . '</div>' : '';

        return $glowCss
            . '<div style="position:relative;border:2px solid ' . $col . ';border-radius:20px;overflow:hidden;background:linear-gradient(135deg,' . $col . '10,' . $col . '05);' . $anim . '">'
            . $badgeBar
            . '<div style="padding:20px"><label style="display:flex;gap:14px;align-items:start;cursor:pointer">'
            . '<div style="margin-top:2px;width:24px;height:24px;border-radius:6px;border:2px solid ' . $col . ';display:flex;align-items:center;justify-content:center;flex-shrink:0;background:#fff"><input type="checkbox" ' . $cbJs . ' style="width:16px;height:16px;accent-color:' . $col . '"></div>'
            . ($imgUrl ? '<img src="' . $imgUrl . '" style="width:80px;height:80px;object-fit:cover;border-radius:12px;flex-shrink:0;border:2px solid ' . $col . '33" loading="lazy">' : '')
            . '<div style="flex:1"><div style="font-weight:800;font-size:17px;line-height:1.3">' . $title . '</div>'
            . '<div style="font-size:13px;color:#64748b;margin-top:4px;line-height:1.4">' . $desc . '</div>'
            . $bHtml
            . '<div style="margin-top:10px">' . $priceHtml . '</div>'
            . $urgHtml . $garHtml . $ctaBtn
            . '</div></label></div></div>' . "\n";
    }

    private static function rPricing(array $c, string $primary): string
    {
        $plans = $c['plans'] ?? [];
        $cols = count($plans) ?: 3;
        $h = '<div style="display:grid;grid-template-columns:repeat(' . $cols . ',1fr);gap:16px">' . "\n";
        foreach ($plans as $p) {
            $hl = !empty($p['highlight']);
            $bg = $hl ? 'linear-gradient(135deg,' . $primary . ',' . self::darken($primary) . ')' : '#f8fafc';
            $clr = $hl ? '#fff' : '#1f2937';
            $border = $hl ? '' : 'border:1px solid #e2e8f0;';
            $shadow = $hl ? 'box-shadow:0 8px 30px rgba(0,0,0,.15);transform:scale(1.02);' : '';
            $h .= '<div style="background:' . $bg . ';color:' . $clr . ';border-radius:16px;padding:24px;text-align:center;' . $border . $shadow . '">';
            $h .= '<div style="font-weight:700;font-size:16px;margin-bottom:8px">' . self::e($p['name'] ?? '') . '</div>';
            $cur = self::e(($p['currency'] ?? 'EUR') . ($p['period'] ?? ''));
            $h .= '<div style="font-size:36px;font-weight:800">' . self::e($p['price'] ?? '') . ' <span style="font-size:14px;opacity:.7">' . $cur . '</span></div>';
            $h .= '<div style="margin:16px 0;text-align:left;font-size:13px">';
            foreach ($p['features'] ?? [] as $f) {
                $h .= '<div style="padding:4px 0">&#10003; ' . self::e($f) . '</div>';
            }
            $btnBg = $hl ? '#fff' : $primary;
            $btnClr = $hl ? $primary : '#fff';
            $h .= '</div><a href="#" style="display:inline-block;padding:10px 24px;border-radius:10px;font-weight:700;font-size:14px;background:' . $btnBg . ';color:' . $btnClr . ';text-decoration:none">' . self::e($p['btn_text'] ?? 'Waehlen') . '</a></div>' . "\n";
        }
        return $h . '</div>' . "\n";
    }

    private static function rPopupBtn(array $c, array $s, string $primary): string
    {
        $bg = $s['bgColor'] ?? $primary;
        $color = $s['color'] ?? '#fff';
        $pad = $s['padding'] ?? '14px 32px';
        $radius = $s['borderRadius'] ?? '12px';
        $size = $s['fontSize'] ?? '18px';
        $href = self::e($c['popup_content'] ?? '#');
        $text = self::e($c['text'] ?? '');
        return '<div style="text-align:center"><a href="' . $href . '" style="display:inline-block;background:' . $bg . ';color:' . $color . ';padding:' . $pad . ';border-radius:' . $radius . ';font-size:' . $size . ';font-weight:700;text-decoration:none">' . $text . '</a></div>' . "\n";
    }

    private static function rStickyCta(array $c): string
    {
        $bg = $c['bg'] ?? '#1e293b';
        $h = '<div style="position:fixed;bottom:0;left:0;right:0;z-index:50;background:' . $bg . ';padding:12px 24px;display:flex;align-items:center;justify-content:center;gap:16px">';
        if (!empty($c['subtext'])) {
            $h .= '<span style="color:#e2e8f0;font-size:13px;opacity:.8">' . self::e($c['subtext']) . '</span>';
        }
        $h .= '<a href="' . self::e($c['url'] ?? '#') . '" style="background:#8b5cf6;color:#fff;padding:10px 24px;border-radius:8px;font-weight:700;font-size:14px;text-decoration:none">' . self::e($c['text'] ?? '') . '</a></div>';
        return $h . "\n";
    }

    private static function rBadges(array $c): string
    {
        $h = '<div style="display:flex;justify-content:center;gap:24px;flex-wrap:wrap;padding:16px 0">';
        foreach ($c['badges'] ?? [] as $b) {
            $h .= '<div style="text-align:center"><div style="font-size:24px;color:#10b981;margin-bottom:4px">&#10003;</div><span style="font-size:12px;color:#64748b">' . self::e($b['label'] ?? '') . '</span></div>';
        }
        return $h . '</div>' . "\n";
    }

    private static function rStars(array $c): string
    {
        $r = (float)($c['rating'] ?? 5);
        $full = (int)floor($r);
        $half = ($r - $full >= 0.5) ? 1 : 0;
        $empty = 5 - $full - $half;
        $stars = str_repeat('&#9733;', $full);
        if ($half) $stars .= '&#189;';
        $stars .= str_repeat('&#9734;', $empty);
        $count = self::e((string)($c['count'] ?? 0));
        $label = self::e($c['label'] ?? '');
        return '<div style="text-align:center;padding:12px"><span style="color:#f59e0b;font-size:24px;letter-spacing:2px">' . $stars . '</span>'
            . '<div style="font-size:14px;margin-top:4px"><strong>' . self::e((string)$r) . '</strong>/5 &mdash; ' . $count . ' ' . $label . '</div></div>' . "\n";
    }

    private static function rLogos(array $c): string
    {
        $h = '<div style="text-align:center;padding:16px 0">';
        if (!empty($c['headline'])) {
            $h .= '<div style="font-size:12px;text-transform:uppercase;letter-spacing:2px;color:#94a3b8;margin-bottom:12px">' . self::e($c['headline']) . '</div>';
        }
        $h .= '<div style="display:flex;justify-content:center;gap:32px;flex-wrap:wrap;opacity:.5">';
        foreach ($c['logos'] ?? [] as $l) {
            $h .= '<div style="background:#e2e8f0;border-radius:8px;padding:12px 24px;font-size:13px;font-weight:600;color:#64748b">' . self::e($l) . '</div>';
        }
        return $h . '</div></div>' . "\n";
    }

    private static function rCounter(array $c, string $primary): string
    {
        $h = '<div style="display:flex;justify-content:center;gap:40px;flex-wrap:wrap;padding:20px 0">';
        foreach ($c['items'] ?? [] as $i) {
            $num = self::e($i['number'] ?? '0') . self::e($i['suffix'] ?? '');
            $lbl = self::e($i['label'] ?? '');
            $h .= '<div style="text-align:center"><div style="font-size:36px;font-weight:800;color:' . $primary . '">' . $num . '</div><div style="font-size:13px;color:#64748b">' . $lbl . '</div></div>';
        }
        return $h . '</div>' . "\n";
    }

    private static function rTimer(array $c): string
    {
        $uid = 'et_' . substr(md5((string)microtime(true)), 0, 6);
        $hours = (int)($c['duration_hours'] ?? 2);
        $mins = (int)($c['duration_min'] ?? 0);
        $dur = ($hours * 3600) + ($mins * 60);
        $label = self::e($c['label'] ?? '');
        $expiredAction = ($c['expired_action'] ?? 'hide');
        $expiredText = self::e($c['expired_text'] ?? 'Abgelaufen');

        $h = '<div id="' . $uid . '" style="background:linear-gradient(135deg,#dc2626,#991b1b);border-radius:12px;padding:16px;text-align:center;color:#fff">';
        $h .= '<div style="font-size:13px;opacity:.8;margin-bottom:8px">' . $label . '</div>';
        $h .= '<div class="et-display" style="font-family:monospace;font-size:28px;font-weight:700"></div></div>';

        $onExpire = ($expiredAction === 'hide')
            ? 'if(p)p.style.display="none"'
            : 'if(el)el.textContent="' . $expiredText . '"';

        $h .= '<script>(function(){var d=' . $dur . ',k="gl_et_' . $uid . '";';
        $h .= 'var s=localStorage.getItem(k);if(!s){s=Date.now()+d*1000;localStorage.setItem(k,s)}s=parseInt(s);';
        $h .= 'function u(){var r=Math.max(0,Math.floor((s-Date.now())/1000));';
        $h .= 'var h=Math.floor(r/3600),m=Math.floor((r%3600)/60),sec=r%60;';
        $h .= 'var el=document.querySelector("#' . $uid . ' .et-display");';
        $h .= 'if(el)el.textContent=String(h).padStart(2,"0")+":"+String(m).padStart(2,"0")+":"+String(sec).padStart(2,"0");';
        $h .= 'if(r<=0){clearInterval(iv);var p=document.getElementById("' . $uid . '");' . $onExpire . '}}';
        $h .= 'var iv=setInterval(u,1000);u()})()</script>';
        return $h . "\n";
    }

    private static function rSeats(array $c): string
    {
        $total = (int)($c['total'] ?? 20);
        $taken = (int)($c['taken'] ?? 13);
        $rem = $total - $taken;
        $pct = $total > 0 ? round($taken / $total * 100) : 0;
        $lbl = str_replace('{remaining}', (string)$rem, $c['label'] ?? '');
        $h = '<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:16px;text-align:center">';
        $h .= '<div style="font-weight:700;color:#dc2626;font-size:16px;margin-bottom:8px">' . self::e($lbl) . '</div>';
        $h .= '<div style="background:#fecaca;border-radius:99px;height:10px;overflow:hidden"><div style="background:#dc2626;height:100%;width:' . $pct . '%;border-radius:99px"></div></div>';
        $h .= '<div style="font-size:12px;color:#9ca3af;margin-top:6px">' . $taken . ' von ' . $total . ' vergeben</div></div>';
        return $h . "\n";
    }

    private static function rProgress(array $c): string
    {
        $pct = (int)($c['percent'] ?? 83);
        $lbl = str_replace('{percent}', (string)$pct, $c['label'] ?? '');
        $color = $c['color'] ?? '#ef4444';
        $h = '<div style="padding:12px 0">';
        if (!empty($c['show_label'])) {
            $h .= '<div style="font-weight:600;font-size:14px;margin-bottom:6px">' . self::e($lbl) . '</div>';
        }
        $h .= '<div style="background:#e2e8f0;border-radius:99px;height:12px;overflow:hidden"><div style="background:' . $color . ';height:100%;width:' . $pct . '%;border-radius:99px"></div></div></div>';
        return $h . "\n";
    }

    private static function rTabs(array $c, string $primary): string
    {
        $tabs = $c['tabs'] ?? [];
        $uid = 'tabs_' . substr(md5((string)microtime(true)), 0, 6);
        $h = '<div id="' . $uid . '"><div style="display:flex;border-bottom:2px solid #e2e8f0">';
        foreach ($tabs as $i => $t) {
            $active = ($i === 0);
            $fw = $active ? '700' : '400';
            $clr = $active ? $primary : '#64748b';
            $bb = $active ? '2px solid ' . $primary : 'none';
            $title = self::e($t['title'] ?? 'Tab');
            $js = 'document.querySelectorAll(\'#' . $uid . ' .tp\').forEach(function(p,j){p.style.display=j===' . $i . '?\'block\':\'none\'});';
            $js .= 'document.querySelectorAll(\'#' . $uid . ' .th\').forEach(function(s,j){s.style.fontWeight=j===' . $i . '?\'700\':\'400\';s.style.borderBottom=j===' . $i . '?\'2px solid ' . $primary . '\':\'none\';s.style.color=j===' . $i . '?\'' . $primary . '\':\'#64748b\'})';
            $h .= '<span onclick="' . htmlspecialchars($js, ENT_QUOTES) . '" class="th" style="padding:10px 20px;cursor:pointer;font-size:14px;font-weight:' . $fw . ';color:' . $clr . ';border-bottom:' . $bb . '">' . $title . '</span>';
        }
        $h .= '</div>';
        foreach ($tabs as $i => $t) {
            $disp = ($i === 0) ? 'block' : 'none';
            $h .= '<div class="tp" style="padding:16px 4px;font-size:14px;display:' . $disp . '">' . ($t['html'] ?? '') . '</div>';
        }
        return $h . '</div>' . "\n";
    }

    private static function rAccordion(array $c): string
    {
        $h = '';
        foreach ($c['items'] ?? [] as $item) {
            $open = !empty($item['open']) ? ' open' : '';
            $h .= '<details style="border:1px solid #e2e8f0;border-radius:10px;padding:14px;margin-bottom:6px"' . $open . '>';
            $h .= '<summary style="font-weight:600;cursor:pointer">' . self::e($item['title'] ?? '') . '</summary>';
            $h .= '<div style="margin-top:10px;font-size:14px;color:#475569">' . ($item['html'] ?? '') . '</div></details>' . "\n";
        }
        return $h;
    }

    private static function rBeforeAfter(array $c): string
    {
        if (empty($c['before_src']) && empty($c['after_src'])) return '';
        $bl = self::e($c['before_label'] ?? 'Vorher');
        $al = self::e($c['after_label'] ?? 'Nachher');
        $bs = self::e($c['before_src'] ?? '');
        $as = self::e($c['after_src'] ?? '');
        $h = '<div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;border-radius:12px;overflow:hidden">';
        $h .= '<div style="position:relative"><img src="' . $bs . '" style="width:100%;display:block" loading="lazy"><span style="position:absolute;bottom:8px;left:8px;background:rgba(0,0,0,.6);color:#fff;padding:2px 10px;border-radius:6px;font-size:12px;font-weight:600">' . $bl . '</span></div>';
        $h .= '<div style="position:relative"><img src="' . $as . '" style="width:100%;display:block" loading="lazy"><span style="position:absolute;bottom:8px;left:8px;background:rgba(0,0,0,.6);color:#fff;padding:2px 10px;border-radius:6px;font-size:12px;font-weight:600">' . $al . '</span></div></div>';
        return $h . "\n";
    }

    private static function rCarousel(array $c): string
    {
        $items = $c['items'] ?? [];
        if (!$items) return '';
        $uid = 'car_' . substr(md5((string)microtime(true)), 0, 6);
        $h = '<div id="' . $uid . '" style="position:relative;overflow:hidden">';
        foreach ($items as $i => $item) {
            $stars = str_repeat('&#9733;', (int)($item['rating'] ?? 5));
            $disp = ($i === 0) ? 'block' : 'none';
            $h .= '<div class="cs" style="background:#f8fafc;border-radius:16px;padding:24px;text-align:center;display:' . $disp . '">';
            $h .= '<div style="color:#f59e0b;margin-bottom:6px">' . $stars . '</div>';
            $h .= '<p style="font-style:italic;margin-bottom:10px;color:#475569">&quot;' . self::e($item['quote'] ?? '') . '&quot;</p>';
            $h .= '<div style="font-weight:600;font-size:14px">' . self::e($item['author'] ?? '') . '</div></div>';
        }
        $h .= '<div style="display:flex;justify-content:center;gap:6px;margin-top:12px">';
        foreach ($items as $i => $_dot) {
            $dotBg = ($i === 0) ? '#8b5cf6' : '#cbd5e1';
            $h .= '<span class="cd" style="width:8px;height:8px;border-radius:50%;background:' . $dotBg . ';display:inline-block"></span>';
        }
        $h .= '</div></div>';
        $speed = (int)(($c['speed'] ?? 4) * 1000);
        if (!empty($c['auto'])) {
            $h .= '<script>(function(){var c=0,el=document.querySelectorAll("#' . $uid . ' .cs"),d=document.querySelectorAll("#' . $uid . ' .cd"),n=el.length;';
            $h .= 'if(n<2)return;setInterval(function(){el[c].style.display="none";d[c].style.background="#cbd5e1";c=(c+1)%n;el[c].style.display="block";d[c].style.background="#8b5cf6"},' . $speed . ')})()</script>';
        }
        return $h . "\n";
    }

    private static function rAlert(array $c): string
    {
        $colors = [
            'info'    => ['#dbeafe', '#1d4ed8', '&#8505;'],
            'warning' => ['#fef3c7', '#92400e', '&#9888;'],
            'success' => ['#d1fae5', '#065f46', '&#10003;'],
            'error'   => ['#fee2e2', '#991b1b', '&#10005;'],
        ];
        $col = $colors[$c['type'] ?? 'info'] ?? $colors['info'];
        return '<div style="background:' . $col[0] . ';color:' . $col[1] . ';border-radius:12px;padding:14px 16px;display:flex;align-items:start;gap:10px">'
            . '<span style="font-size:18px">' . $col[2] . '</span><div style="flex:1;font-size:14px">' . self::e($c['text'] ?? '') . '</div></div>' . "\n";
    }

    private static function rCookie(array $c): string
    {
        $uid = 'cb_' . substr(md5((string)microtime(true)), 0, 6);
        $text = self::e($c['text'] ?? '');
        $linkUrl = self::e($c['link_url'] ?? '/datenschutz');
        $linkText = self::e($c['link_text'] ?? 'Datenschutz');
        $btnAccept = self::e($c['btn_accept'] ?? 'Akzeptieren');
        $btnDecline = self::e($c['btn_decline'] ?? 'Ablehnen');

        $h = '<div id="' . $uid . '" style="position:fixed;bottom:0;left:0;right:0;z-index:9999;background:#1e293b;padding:16px 24px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">';
        $h .= '<div style="color:#e2e8f0;font-size:13px;flex:1;min-width:200px">&#127850; ' . $text . ' <a href="' . $linkUrl . '" style="color:#93c5fd;text-decoration:underline">' . $linkText . '</a></div>';
        $h .= '<div style="display:flex;gap:8px">';
        $h .= '<button onclick="document.getElementById(\'' . $uid . '\').remove();localStorage.setItem(\'gl_cookies\',\'1\')" style="background:#10b981;color:#fff;padding:8px 16px;border:none;border-radius:8px;font-weight:600;font-size:13px;cursor:pointer">' . $btnAccept . '</button>';
        $h .= '<button onclick="document.getElementById(\'' . $uid . '\').remove()" style="background:#475569;color:#fff;padding:8px 16px;border:none;border-radius:8px;font-weight:600;font-size:13px;cursor:pointer">' . $btnDecline . '</button>';
        $h .= '</div></div>';
        $h .= '<script>if(localStorage.getItem("gl_cookies")==="1")document.getElementById("' . $uid . '").remove()</script>';
        return $h . "\n";
    }

    private static function darken(string $hex): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $r = max(0, hexdec(substr($hex, 0, 2)) - 40);
        $g = max(0, hexdec(substr($hex, 2, 2)) - 40);
        $b = max(0, hexdec(substr($hex, 4, 2)) - 40);
        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }
}
