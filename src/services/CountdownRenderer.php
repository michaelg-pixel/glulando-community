<?php
/**
 * glulando.de — Countdown Element Renderer v1.1
 * 4 Varianten: dark, gradient, minimal, urgent
 * Ablauf-Aktionen: text, hide, redirect, optin (+ raw html), html
 */
namespace Glulando\Services;

class CountdownRenderer
{
    public static function render(array $c): string
    {
        $uid = 'cd_' . substr(md5((string)microtime(true) . random_int(0,9999)), 0, 6);
        $e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

        $variant = $c['variant'] ?? 'dark';
        $mode = $c['mode'] ?? 'evergreen';
        $label = $e($c['label'] ?? 'Angebot endet in:');
        $ea = $c['expired_action'] ?? 'text';

        // Duration
        $dd = (int)($c['duration_days'] ?? 0);
        $dh = (int)($c['duration_hours'] ?? 0);
        $dm = (int)($c['duration_minutes'] ?? 0);
        if ($dd === 0 && $dh === 0 && $dm === 0) {
            $dm = (int)($c['duration'] ?? 15);
        }
        $durSec = ($dd * 86400) + ($dh * 3600) + ($dm * 60);
        if ($durSec <= 0) $durSec = 900;
        $isFixed = ($mode === 'fixed' && !empty($c['fixed_date']));

        // Variant styles
        [$wrapStyle, $digitBg, $labelExtra, $pulse] = match($variant) {
            'gradient' => ['background:linear-gradient(135deg,#dc2626,#991b1b);border-radius:12px;padding:20px;text-align:center;color:#fff', 'rgba(0,0,0,.25)', '', ''],
            'minimal'  => ['border:1px solid #e2e8f0;border-radius:12px;padding:20px;text-align:center;color:#1f2937', '#f1f5f9', '', ''],
            'urgent'   => ['background:linear-gradient(135deg,#f59e0b,#ef4444);border-radius:12px;padding:20px;text-align:center;color:#fff', 'rgba(0,0,0,.2)', 'text-transform:uppercase;letter-spacing:1px;font-weight:700;', '@keyframes gl-cd-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 8px rgba(239,68,68,0)}}'],
            default    => ['background:#1e293b;border-radius:12px;padding:20px;text-align:center;color:#fff', '#334155', '', ''],
        };
        if ($variant === 'urgent') $wrapStyle .= ';animation:gl-cd-pulse 2s infinite';

        // Build HTML
        $h = '';
        if ($pulse) $h .= "<style>{$pulse}</style>\n";
        $h .= '<div id="' . $uid . '" style="' . $wrapStyle . '">';
        $h .= '<div style="font-size:14px;opacity:.8;margin-bottom:10px;' . $labelExtra . '">';
        if ($variant === 'urgent') $h .= "\xe2\x9a\xa0 ";
        $h .= $label . '</div>';
        $h .= '<div class="gl-cd-display" style="display:flex;justify-content:center;gap:8px;flex-wrap:wrap">';

        $showDays = !empty($c['show_days']);
        $units = $showDays ? ['Tage','Std','Min','Sek'] : ['Std','Min','Sek'];

        foreach ($units as $i => $lbl) {
            if ($i > 0) $h .= '<span style="font-size:28px;font-weight:700;opacity:.3;margin-top:4px;line-height:1.4">:</span>';
            $h .= '<div><span class="gl-cd-d" style="display:inline-block;background:' . $digitBg . ';padding:10px 14px;border-radius:8px;font-family:monospace;font-size:28px;font-weight:700;min-width:52px">00</span>';
            $h .= '<div style="font-size:10px;opacity:.5;margin-top:4px">' . $lbl . '</div></div>';
        }
        $h .= '</div></div>';

        // Expiry content
        $expiredHtml = self::buildExpiredContent($c, $uid, $e);

        // JS timer
        $h .= '<script>(function(){';
        if ($isFixed) {
            $ts = strtotime($c['fixed_date']) * 1000;
            $h .= 'var end=' . $ts . ';';
        } else {
            $h .= 'var k="gl_cd_' . $uid . '",s=localStorage.getItem(k);';
            $h .= 'if(!s){s=Date.now()+' . ($durSec * 1000) . ';localStorage.setItem(k,s)}';
            $h .= 'var end=parseInt(s);';
        }
        $h .= 'var w=document.getElementById("' . $uid . '");if(!w)return;';
        $h .= 'var ds=w.querySelectorAll(".gl-cd-d");';

        if ($showDays) {
            $h .= 'function u(){var r=Math.max(0,Math.floor((end-Date.now())/1000));';
            $h .= 'var dd=Math.floor(r/86400),hh=Math.floor((r%86400)/3600),mm=Math.floor((r%3600)/60),ss=r%60;';
            $h .= 'if(ds[0])ds[0].textContent=String(dd).padStart(2,"0");';
            $h .= 'if(ds[1])ds[1].textContent=String(hh).padStart(2,"0");';
            $h .= 'if(ds[2])ds[2].textContent=String(mm).padStart(2,"0");';
            $h .= 'if(ds[3])ds[3].textContent=String(ss).padStart(2,"0");';
        } else {
            $h .= 'function u(){var r=Math.max(0,Math.floor((end-Date.now())/1000));';
            $h .= 'var hh=Math.floor(r/3600),mm=Math.floor((r%3600)/60),ss=r%60;';
            $h .= 'if(ds[0])ds[0].textContent=String(hh).padStart(2,"0");';
            $h .= 'if(ds[1])ds[1].textContent=String(mm).padStart(2,"0");';
            $h .= 'if(ds[2])ds[2].textContent=String(ss).padStart(2,"0");';
        }

        $h .= 'if(r<=0){clearInterval(iv);' . self::buildExpiredJs($c, $uid, $expiredHtml) . '}}';
        $h .= 'var iv=setInterval(u,1000);u()';
        $h .= '})()</script>';

        return $h . "\n";
    }

    private static function buildExpiredContent(array $c, string $uid, callable $e): string
    {
        $ea = $c['expired_action'] ?? 'text';

        if ($ea === 'optin') {
            // Check for raw HTML first (Base64-encoded)
            $rawB64 = $c['optin_raw_html'] ?? '';
            if ($rawB64 !== '') {
                $decoded = @base64_decode($rawB64, true);
                if ($decoded !== false && $decoded !== '') {
                    return '<div style="max-width:480px;margin:0 auto;padding:16px">' . $decoded . '</div>';
                }
            }
            // Fallback: built-in form
            $hl = $e($c['optin_headline'] ?? 'Warte!');
            $sl = $e($c['optin_subline'] ?? 'Trage dich ein:');
            $bt = $e($c['optin_btn_text'] ?? 'Jetzt sichern');
            return '<div style="background:#f8fafc;border-radius:12px;padding:24px;text-align:center;max-width:420px;margin:0 auto">'
                . '<div style="font-size:20px;font-weight:700;margin-bottom:4px">' . $hl . '</div>'
                . '<div style="font-size:14px;color:#64748b;margin-bottom:16px">' . $sl . '</div>'
                . '<div style="display:flex;gap:8px;max-width:380px;margin:0 auto">'
                . '<input type="email" placeholder="Deine E-Mail" style="flex:1;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px">'
                . '<button onclick="alert(\'Danke!\')" style="background:#8b5cf6;color:#fff;padding:10px 20px;border:none;border-radius:8px;font-weight:600;font-size:14px;cursor:pointer;white-space:nowrap">' . $bt . '</button>'
                . '</div></div>';
        }

        if ($ea === 'html') {
            $raw = $c['expired_html'] ?? '';
            $decoded = @base64_decode($raw, true);
            return ($decoded !== false) ? $decoded : $raw;
        }

        return '';
    }

    private static function buildExpiredJs(array $c, string $uid, string $expiredHtml): string
    {
        $ea = $c['expired_action'] ?? 'text';
        $e = fn(string $s): string => str_replace(["\\", "'", "\n", "\r"], ["\\\\", "\\'", "\\n", ""], $s);

        if ($ea === 'hide') {
            return 'w.style.display="none"';
        }
        if ($ea === 'redirect') {
            $url = $c['redirect_url'] ?? '#';
            return 'window.location.href="' . $e($url) . '"';
        }
        if ($ea === 'text') {
            $txt = htmlspecialchars($c['expired_text'] ?? 'Abgelaufen', ENT_QUOTES);
            return 'w.innerHTML="<div style=\\"padding:16px;text-align:center;font-weight:700;font-size:18px;opacity:.7\\">' . $e($txt) . '</div>"';
        }
        if ($ea === 'optin' || $ea === 'html') {
            $safe = $e($expiredHtml);
            return 'w.outerHTML=\'' . $safe . '\'';
        }

        return '';
    }
}
