<?php
/**
 * glulando.de — Content Gate Renderer v1.0
 * Zeitschloss: blendet nachfolgende Elemente nach X Min/Sek ein
 */
namespace Glulando\Services;

class ContentGateRenderer
{
    public static function render(array $c): string
    {
        $e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $uid = 'cg_' . substr(md5((string)microtime(true) . random_int(0,9999)), 0, 8);
        $delaySec = ((int)($c['delay_min'] ?? 5)) * 60 + ((int)($c['delay_sec'] ?? 0));
        $mode = $c['display_mode'] ?? 'countdown';
        $anim = $c['animation'] ?? 'fade';
        $variant = $c['variant'] ?? 'card';
        $label = $e($c['gate_label'] ?? 'Inhalt wird freigeschaltet in:');
        $teaser = $e($c['teaser_text'] ?? '');
        $icon = $e($c['icon'] ?? 'fa-lock');
        $showIcon = ($c['show_icon'] ?? true) !== false;
        $accent = $c['accentColor'] ?? ($c['styles']['accentColor'] ?? '#8b5cf6');

        // --- Visible Gate UI ---
        $bg = match($variant) {
            'gradient' => 'background:linear-gradient(135deg,#6366f1,#8b5cf6,#a78bfa);color:#fff;',
            'minimal'  => 'border:2px dashed #e2e8f0;color:#1f2937;',
            default    => 'background:#f8fafc;border:1px solid #e2e8f0;color:#1f2937;',
        };
        $subCol = $variant === 'gradient' ? 'rgba(255,255,255,.7)' : '#64748b';
        $iconBg = $variant === 'gradient' ? 'rgba(255,255,255,.15)' : '#f1f5f9';

        $h = '<div id="' . $uid . '" class="gl-content-gate" data-delay="' . $delaySec . '" data-anim="' . $e($anim) . '" data-mode="' . $e($mode) . '" style="' . $bg . 'border-radius:16px;padding:24px 20px;text-align:center">';

        if ($showIcon) {
            $h .= '<div style="width:48px;height:48px;border-radius:50%;background:' . $iconBg . ';display:inline-flex;align-items:center;justify-content:center;margin-bottom:12px">'
                . '<i class="fas ' . $icon . '" style="font-size:20px;color:' . $e($accent) . '"></i></div>';
        }

        $h .= '<div style="font-weight:600;font-size:15px;margin-bottom:8px">' . $label . '</div>';

        if ($mode === 'countdown') {
            $h .= '<div class="cg-timer" style="display:inline-flex;gap:8px;margin:8px 0">'
                . self::timerBox('00', 'Min', $accent, $variant)
                . '<span style="font-size:24px;font-weight:700;opacity:.4;align-self:center">:</span>'
                . self::timerBox('00', 'Sek', $accent, $variant)
                . '</div>';
        } elseif ($mode === 'teaser' && $teaser) {
            $h .= '<p style="font-size:14px;color:' . $subCol . ';margin:4px 0;line-height:1.5">' . $teaser . '</p>';
        }

        $h .= '</div>';

        // --- Inline JS: hide siblings, run timer, reveal ---
        $animCss = match($anim) {
            'fade'  => 'opacity:0;transition:opacity .6s ease',
            'slide' => 'opacity:0;transform:translateY(20px);transition:opacity .6s ease,transform .6s ease',
            default => '',
        };
        $animReveal = match($anim) {
            'fade'  => 'el.style.opacity="1"',
            'slide' => 'el.style.opacity="1";el.style.transform="translateY(0)"',
            default => '',
        };

        $h .= '<script>(function(){';
        $h .= 'var gate=document.getElementById("' . $uid . '");if(!gate)return;';
        // Collect all subsequent siblings
        $h .= 'var hidden=[],sib=gate.nextElementSibling;';
        $h .= 'while(sib){hidden.push(sib);sib=sib.nextElementSibling}';
        // Hide them
        $h .= 'hidden.forEach(function(el){el.style.display="none"';
        if ($animCss) $h .= ';el.setAttribute("data-cg-anim","1")';
        $h .= '});';
        // Timer with localStorage persistence
        $h .= 'var key="gl_cg_' . $uid . '",d=' . $delaySec . ';';
        $h .= 'var end=localStorage.getItem(key);';
        $h .= 'if(!end){end=Date.now()+d*1000;localStorage.setItem(key,end)}';
        $h .= 'end=parseInt(end);';
        // Update function
        $h .= 'function upd(){var r=Math.max(0,Math.floor((end-Date.now())/1000));';
        // Update countdown digits if mode=countdown
        if ($mode === 'countdown') {
            $h .= 'var boxes=gate.querySelectorAll(".cg-digit");';
            $h .= 'if(boxes.length>=2){boxes[0].textContent=String(Math.floor(r/60)).padStart(2,"0");';
            $h .= 'boxes[1].textContent=String(r%60).padStart(2,"0")}';
        }
        // On expire: reveal
        $h .= 'if(r<=0){clearInterval(iv);gate.style.display="none";';
        $h .= 'hidden.forEach(function(el){el.style.display=""';
        if ($animCss) {
            $h .= ';el.style.cssText+="' . $animCss . '";';
            $h .= 'setTimeout(function(){' . $animReveal . '},50)';
        }
        $h .= '})}}';
        $h .= 'var iv=setInterval(upd,1000);upd();';
        $h .= '})();</script>' . "\n";

        return $h;
    }

    private static function timerBox(string $val, string $label, string $accent, string $variant): string
    {
        $bg = $variant === 'gradient' ? 'rgba(0,0,0,.2)' : '#fff';
        $col = $variant === 'gradient' ? '#fff' : '#1f2937';
        $shadow = $variant === 'card' ? 'box-shadow:0 1px 3px rgba(0,0,0,.08);' : '';
        return '<div style="background:' . $bg . ';border-radius:10px;padding:10px 14px;min-width:56px;' . $shadow . '">'
            . '<div class="cg-digit" style="font-family:monospace;font-size:26px;font-weight:800;color:' . $col . ';line-height:1.2">' . $val . '</div>'
            . '<div style="font-size:9px;text-transform:uppercase;letter-spacing:1px;opacity:.5;color:' . $col . ';margin-top:2px">' . $label . '</div></div>';
    }
}
