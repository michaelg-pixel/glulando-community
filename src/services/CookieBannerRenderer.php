<?php
/**
 * glulando.de — Cookie Banner Renderer v1.2
 * v1.2 — working toggle switches, reject color configurable, single icon
 */
namespace Glulando\Services;

class CookieBannerRenderer
{
    public static function render(array $c): string
    {
        $v = $c['variant'] ?? 'modern_bar';
        $uid = 'cb_' . substr(md5((string)microtime(true)), 0, 6);
        $inner = match ($v) {
            'floating_card' => self::floatingCard($c),
            'glass'         => self::glass($c),
            'minimal_toast' => self::minimalToast($c),
            'full_banner'   => self::fullBanner($c),
            'dsgvo_detail'  => self::dsgvoDetail($c, $uid),
            default         => self::modernBar($c),
        };

        $pos = $c['position'] ?? 'bottom';
        $overlay = ($pos === 'center' || !empty($c['overlay']));

        if ($overlay) {
            $wrap = '<div id="' . $uid . '" style="position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.5);display:flex;align-items:center;justify-content:center;padding:20px;backdrop-filter:blur(2px)">';
        } else {
            $side = $pos === 'top' ? 'top:0' : 'bottom:0';
            $wrap = '<div id="' . $uid . '" style="position:fixed;' . $side . ';left:0;right:0;z-index:9999;padding:16px 24px">';
        }

        $acceptJs = "document.getElementById('" . $uid . "').remove();localStorage.setItem('gl_cookies','1')";
        $declineJs = "document.getElementById('" . $uid . "').remove();localStorage.setItem('gl_cookies','essential')";
        $rejectJs = "document.getElementById('" . $uid . "').remove();localStorage.setItem('gl_cookies','none')";

        $inner = str_replace('data-cb-accept=""', 'onclick="' . self::e($acceptJs) . '"', $inner);
        $inner = str_replace('data-cb-decline=""', 'onclick="' . self::e($declineJs) . '"', $inner);
        $inner = str_replace('data-cb-reject=""', 'onclick="' . self::e($rejectJs) . '"', $inner);

        $hideScript = '<script>if(localStorage.getItem("gl_cookies")){var _cb=document.getElementById("' . $uid . '");if(_cb)_cb.remove()}</script>';

        return $wrap . $inner . "</div>\n" . $hideScript . "\n";
    }

    private static function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

    private static function btnAccept(array $c): string
    {
        $bg = $c['btn_accept_color'] ?? '#10b981';
        return '<button data-cb-accept="" style="background:' . $bg . ';color:#fff;padding:10px 20px;border:none;border-radius:8px;font-weight:600;font-size:13px;cursor:pointer;white-space:nowrap">' . self::e($c['btn_accept'] ?? 'Alle akzeptieren') . '</button>';
    }

    private static function btnRejectAll(array $c): string
    {
        $bg = $c['btn_reject_color'] ?? '#dc2626';
        return '<button data-cb-reject="" style="background:' . $bg . ';color:#fff;padding:10px 20px;border:none;border-radius:8px;font-weight:600;font-size:13px;cursor:pointer;white-space:nowrap">' . self::e($c['btn_reject_all'] ?? 'Alles ablehnen') . '</button>';
    }

    private static function btnDecline(array $c): string
    {
        $bg = $c['btn_decline_color'] ?? '';
        $s = $bg ? "background:{$bg};color:#fff;" : 'background:#475569;color:#fff;';
        return '<button data-cb-decline="" style="' . $s . 'padding:10px 20px;border:none;border-radius:8px;font-weight:600;font-size:13px;cursor:pointer;white-space:nowrap">' . self::e($c['btn_decline'] ?? 'Nur notwendige') . '</button>';
    }

    private static function linkDs(array $c): string
    {
        $u = self::e($c['link_url'] ?? '/datenschutz');
        $t = self::e($c['link_text'] ?? 'Datenschutzerklaerung');
        return '<a href="' . $u . '" style="color:inherit;opacity:.6;text-decoration:underline;font-size:12px" target="_blank">' . $t . '</a>';
    }

    private static function icon(): string
    {
        return '<i class="fas fa-cookie-bite" style="font-size:24px;color:#f59e0b;flex-shrink:0"></i>';
    }

    private static function showIcon(array $c): bool { return ($c['icon'] ?? true) !== false; }

    private static function btnGroup(array $c): string
    {
        return self::btnRejectAll($c) . self::btnDecline($c) . self::btnAccept($c);
    }

    /* 1. Modern Bar */
    private static function modernBar(array $c): string
    {
        $bg = $c['bg_color'] ?: '#1e293b';
        return '<div style="background:' . $bg . ';border-radius:14px;padding:18px 24px;color:#e2e8f0;display:flex;align-items:center;gap:16px;flex-wrap:wrap">'
            . (self::showIcon($c) ? self::icon() : '')
            . '<div style="flex:1;min-width:200px;font-size:13px;line-height:1.6">' . self::e($c['text'] ?? '') . ' ' . self::linkDs($c) . '</div>'
            . '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' . self::btnGroup($c) . '</div></div>';
    }

    /* 2. Floating Card */
    private static function floatingCard(array $c): string
    {
        $bg = $c['bg_color'] ?: '#ffffff';
        $txt = (!$c['bg_color'] || $bg === '#ffffff' || $bg === '#fff') ? '#1f2937' : '#e2e8f0';
        return '<div style="background:' . $bg . ';border-radius:20px;padding:28px;max-width:440px;margin:0 auto;box-shadow:0 20px 60px rgba(0,0,0,.15);color:' . $txt . ';text-align:center">'
            . (self::showIcon($c) ? '<div style="margin-bottom:12px">' . self::icon() . '</div>' : '')
            . '<div style="font-weight:700;font-size:17px;margin-bottom:8px">Cookie-Einstellungen</div>'
            . '<div style="font-size:13px;line-height:1.6;opacity:.8;margin-bottom:16px">' . self::e($c['text'] ?? '') . ' ' . self::linkDs($c) . '</div>'
            . '<div style="display:flex;flex-direction:column;gap:8px">' . self::btnAccept($c) . self::btnDecline($c) . self::btnRejectAll($c) . '</div></div>';
    }

    /* 3. Glassmorphism */
    private static function glass(array $c): string
    {
        $bg = $c['bg_color'] ?: 'rgba(30,41,59,0.85)';
        return '<div style="background:' . $bg . ';backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);border-radius:16px;padding:20px 24px;color:#f1f5f9;display:flex;align-items:center;gap:16px;flex-wrap:wrap;border:1px solid rgba(255,255,255,.1)">'
            . (self::showIcon($c) ? self::icon() : '')
            . '<div style="flex:1;min-width:200px;font-size:13px;line-height:1.6">' . self::e($c['text'] ?? '') . ' ' . self::linkDs($c) . '</div>'
            . '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' . self::btnGroup($c) . '</div></div>';
    }

    /* 4. Minimal Toast */
    private static function minimalToast(array $c): string
    {
        $bg = $c['bg_color'] ?: '#ffffff';
        $txt = (!$c['bg_color'] || $bg === '#ffffff' || $bg === '#fff') ? '#374151' : '#e2e8f0';
        return '<div style="background:' . $bg . ';border-radius:16px;padding:20px;max-width:420px;box-shadow:0 8px 30px rgba(0,0,0,.12);color:' . $txt . ';border:1px solid rgba(0,0,0,.06)">'
            . '<div style="display:flex;align-items:start;gap:12px;margin-bottom:14px">'
            . (self::showIcon($c) ? '<span style="font-size:20px;flex-shrink:0">🍪</span>' : '')
            . '<div style="font-size:13px;line-height:1.6">' . self::e($c['text'] ?? '') . ' ' . self::linkDs($c) . '</div></div>'
            . '<div style="display:flex;gap:8px;flex-wrap:wrap">' . self::btnGroup($c) . '</div></div>';
    }

    /* 5. Full-Width Banner */
    private static function fullBanner(array $c): string
    {
        $bg = $c['bg_color'] ?: '#f8fafc';
        $txt = (!$c['bg_color'] || $bg === '#f8fafc' || $bg === '#ffffff' || $bg === '#fff') ? '#1f2937' : '#e2e8f0';
        return '<div style="background:' . $bg . ';padding:16px 24px;color:' . $txt . ';display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;border-top:1px solid rgba(0,0,0,.08)">'
            . '<div style="display:flex;align-items:center;gap:10px;flex:1;min-width:200px">'
            . (self::showIcon($c) ? '<span style="font-size:18px">🍪</span>' : '')
            . '<span style="font-size:13px;line-height:1.5">' . self::e($c['text'] ?? '') . ' ' . self::linkDs($c) . '</span></div>'
            . '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' . self::btnGroup($c) . '</div></div>';
    }

    /* 6. DSGVO Detail with working toggle switches */
    private static function dsgvoDetail(array $c, string $uid): string
    {
        $bg = $c['bg_color'] ?: '#ffffff';
        $txt = (!$c['bg_color'] || $bg === '#ffffff' || $bg === '#fff') ? '#1f2937' : '#e2e8f0';
        $bd = $txt === '#1f2937' ? '#e5e7eb' : 'rgba(255,255,255,.15)';
        $sid = $uid . '_t';

        $toggleCss = '<style>'
            . '.' . $sid . '{position:relative;display:inline-block;width:44px;height:24px;flex-shrink:0}'
            . '.' . $sid . ' input{opacity:0;width:0;height:0;position:absolute}'
            . '.' . $sid . ' .slider{position:absolute;inset:0;background:#d1d5db;border-radius:24px;cursor:pointer;transition:background .2s}'
            . '.' . $sid . ' .knob{position:absolute;left:2px;top:2px;width:20px;height:20px;background:#fff;border-radius:50%;transition:transform .2s;box-shadow:0 1px 3px rgba(0,0,0,.2)}'
            . '.' . $sid . ' input:checked+.slider{background:#10b981}'
            . '.' . $sid . ' input:checked+.slider .knob{transform:translateX(20px)}'
            . '.' . $sid . ' input:disabled+.slider{cursor:default}'
            . '</style>';

        $cats = [
            ['Notwendig', 'Fuer die Grundfunktion der Website erforderlich.', true, true],
            ['Statistik', 'Hilft uns, die Nutzung der Website zu verstehen.', false, false],
            ['Marketing', 'Ermoeglicht personalisierte Werbung.', false, false],
        ];
        $catHtml = '';
        foreach ($cats as $cat) {
            $chk = $cat[2] ? ' checked' : '';
            $dis = $cat[3] ? ' disabled' : '';
            $lock = $cat[3] ? ' <span style="font-size:10px;opacity:.5">(Pflicht)</span>' : '';
            $catHtml .= '<div style="display:flex;align-items:center;justify-content:space-between;padding:12px 0;border-bottom:1px solid ' . $bd . '">'
                . '<div><div style="font-weight:600;font-size:14px">' . $cat[0] . $lock . '</div>'
                . '<div style="font-size:12px;opacity:.6;margin-top:2px">' . $cat[1] . '</div></div>'
                . '<label class="' . $sid . '"><input type="checkbox"' . $chk . $dis . '><span class="slider"><span class="knob"></span></span></label></div>';
        }

        return $toggleCss
            . '<div style="background:' . $bg . ';border-radius:20px;padding:28px;max-width:460px;margin:0 auto;box-shadow:0 20px 60px rgba(0,0,0,.15);color:' . $txt . '">'
            . (self::showIcon($c) ? '<div style="text-align:center;margin-bottom:12px">' . self::icon() . '</div>' : '')
            . '<div style="font-weight:700;font-size:18px;text-align:center;margin-bottom:6px">Cookie-Einstellungen</div>'
            . '<div style="font-size:13px;line-height:1.6;opacity:.8;text-align:center;margin-bottom:16px">' . self::e($c['text'] ?? '') . ' ' . self::linkDs($c) . '</div>'
            . '<div style="margin-bottom:20px">' . $catHtml . '</div>'
            . '<div style="display:flex;gap:8px">' . self::btnRejectAll($c) . self::btnDecline($c) . self::btnAccept($c) . '</div></div>';
    }
}
