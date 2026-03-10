<?php
/**
 * glulando.de — Button FX Renderer v1.2
 * Fix: Countdown expiry persists in sessionStorage
 */
namespace Glulando\Services;

class ButtonFxRenderer
{
    public bool $needsCountdownJs = false;
    public bool $needsStickyJs = false;

    public function render(array $c, array $s, string $primary): string
    {
        $e = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES);
        $bg = $s['bgColor'] ?? $primary;
        $align = $s['textAlign'] ?? 'center';
        $bw = ($s['btnWidth'] ?? 'auto') === '100%' ? 'display:block;width:100%' : 'display:inline-block';
        $outline = $bg === 'transparent' ? ';border:2px solid ' . ($s['color'] ?? $primary) : '';
        $btnFx = $this->buildStyle($s);
        $attrs = '';
        if (!empty($s['btnHover']) && $s['btnHover'] !== 'none') $attrs .= ' data-btn-hover="' . $e($s['btnHover']) . '"';
        if (!empty($s['btnPulseRing'])) $attrs .= ' data-btn-pulse="1"';

        $text = $e($c['text'] ?? 'Button');
        if (!empty($c['emojiPrefix'])) $text = $e($c['emojiPrefix']) . ' ' . $text;
        if (!empty($c['emojiSuffix'])) $text = $text . ' ' . $e($c['emojiSuffix']);
        if (!empty($c['btnCountdown'])) {
            $this->needsCountdownJs = true;
            $mins = intval($c['btnCountdownMin'] ?? 15);
            $expiry = $e($c['btnCountdownExpiry'] ?? 'disable');
            $text .= " <span data-btn-cd=\"{$mins}\" data-cd-expiry=\"{$expiry}\" style=\"font-variant-numeric:tabular-nums\"></span>";
        }
        if (!empty($c['btnIcon'])) {
            $icon = '<i class="fas ' . $e($c['btnIcon']) . '" style="font-size:inherit"></i>';
            $gap = '<span style="display:inline-flex;align-items:center;gap:8px">';
            $text = ($c['btnIconPos'] ?? 'right') === 'left' ? $gap . $icon . $text . '</span>' : $gap . $text . $icon . '</span>';
        }

        $badge = '';
        if (!empty($c['badgeText'])) $badge = '<span style="position:absolute;top:-10px;right:-10px;background:#ef4444;color:#fff;font-size:11px;font-weight:700;padding:3px 8px;border-radius:20px;white-space:nowrap;box-shadow:0 2px 8px rgba(239,68,68,.4);animation:lp-btn-pulse 2s infinite">' . $e($c['badgeText']) . '</span>';

        $btnHtml = "<a href=\"" . $e($c['url'] ?? '#') . "\" style=\"{$bw};background:{$bg};color:" . ($s['color'] ?? '#fff') . ";padding:" . ($s['padding'] ?? '14px 32px') . ";border-radius:" . ($s['borderRadius'] ?? '12px') . ";font-size:" . ($s['fontSize'] ?? '18px') . ";font-weight:700;text-decoration:none;text-align:center;position:relative{$outline};{$btnFx}\"{$attrs}>{$text}{$badge}</a>";

        $sub = '';
        if (!empty($c['subtext'])) $sub = "<div style=\"font-size:13px;color:#94a3b8;margin-top:6px;text-align:{$align}\">" . $e($c['subtext']) . "</div>";

        $inner = "<div style=\"text-align:{$align}\">{$btnHtml}{$sub}</div>\n";

        if (!empty($s['btnSticky'])) {
            $this->needsStickyJs = true;
            $inner = "<div data-sticky-cta style=\"position:fixed;bottom:0;left:0;right:0;z-index:999;padding:12px 16px;background:linear-gradient(transparent,rgba(0,0,0,.06) 30%,rgba(0,0,0,.12));text-align:center;display:none\"><div>{$btnHtml}</div></div>\n" . $inner;
        }
        return $inner;
    }

    public function buildStyle(array $s): string
    {
        $st = '';
        if (($s['btnBgMode'] ?? '') === 'gradient') $st .= "background:linear-gradient(" . ($s['btnGradDir'] ?? '135deg') . "," . ($s['btnGradFrom'] ?? '#8b5cf6') . "," . ($s['btnGradTo'] ?? '#3b82f6') . ")!important;";
        $sx = intval($s['btnShadowX'] ?? 0); $sy = intval($s['btnShadowY'] ?? 0);
        $sb = intval($s['btnShadowBlur'] ?? 0); $ss = intval($s['btnShadowSpread'] ?? 0);
        if ($sb > 0 || $sx !== 0 || $sy !== 0) $st .= "box-shadow:{$sx}px {$sy}px {$sb}px {$ss}px " . ($s['btnShadowColor'] ?? 'rgba(0,0,0,0.25)') . ";";
        if (!empty($s['btnAnimation']) && $s['btnAnimation'] !== 'none') {
            $dur = ['bounce'=>'2s','pulse'=>'2s','glow'=>'2s','shake'=>'0.8s','wiggle'=>'1.5s'];
            $st .= "animation:lp-btn-" . $s['btnAnimation'] . " " . ($dur[$s['btnAnimation']] ?? '2s') . " infinite;";
        }
        if (!empty($s['btnHover']) && $s['btnHover'] !== 'none') $st .= 'transition:all .25s ease;';
        if (!empty($s['btnPulseRing'])) $st .= 'overflow:visible;';
        return $st;
    }

    public static function globalCss(): string
    {
        return "@keyframes lp-btn-ring{0%{transform:scale(1);opacity:.6}100%{transform:scale(1.5);opacity:0}}"
            . "[data-btn-pulse]{position:relative;overflow:visible}[data-btn-pulse]::after{content:\"\";position:absolute;inset:-4px;border-radius:inherit;border:2px solid currentColor;animation:lp-btn-ring 2s ease-out infinite;pointer-events:none}";
    }

    public static function countdownScript(): string
    {
        return '<script>document.querySelectorAll("[data-btn-cd]").forEach(function(sp){'
            . 'var m=parseInt(sp.dataset.btnCd)||15,ex=sp.dataset.cdExpiry||"disable",k="lp_cd_"+m,xk=k+"_expired";'
            // Check if already expired
            . 'if(sessionStorage.getItem(xk)&&ex!=="restart"){'
            . 'if(ex==="hide"){sp.style.display="none"}'
            . 'else{sp.textContent="";var b=sp.closest("a");if(b){b.style.opacity="0.5";b.style.pointerEvents="none";b.style.animation="none"}}'
            . 'return}'
            // Init timer
            . 'var e=parseInt(sessionStorage.getItem(k)||"0");'
            . 'if(!e||e<Date.now()){e=Date.now()+m*60000;sessionStorage.setItem(k,String(e))}'
            . '(function t(){var r=Math.max(0,e-Date.now());'
            . 'if(r>0){var mm=Math.floor(r/60000),ss=Math.floor(r%60000/1000);sp.textContent="\u2014 "+String(mm).padStart(2,"0")+":"+String(ss).padStart(2,"0");setTimeout(t,1000)}'
            . 'else{if(ex==="restart"){e=Date.now()+m*60000;sessionStorage.setItem(k,String(e));setTimeout(t,100)}'
            . 'else{sessionStorage.setItem(xk,"1");'
            . 'if(ex==="hide"){sp.style.display="none"}'
            . 'else{sp.textContent="";var b=sp.closest("a");if(b){b.style.opacity="0.5";b.style.pointerEvents="none";b.style.animation="none"}}'
            . '}}})()'
            . '})</script>';
    }

    public static function stickyScript(): string
    {
        return '<script>document.querySelectorAll("[data-sticky-cta]").forEach(function(el){el.style.display="block"})</script>';
    }
}
