<?php
/**
 * glulando.de — Counter Renderer V2
 * Supports: color, 4 variants, FA icons, animated count-up/down
 */
namespace Glulando\Services;

class CounterRendererV2
{
    public static function render(array $c, string $primary): string
    {
        $col = $c['color'] ?? $primary;
        $v = $c['variant'] ?? 'default';
        $anim = ($c['animate'] ?? true) !== false;
        $dur = $c['duration'] ?? 2;
        $items = $c['items'] ?? [];
        if (empty($items)) return '';
        $uid = 'cnt_' . substr(md5((string)microtime(true)), 0, 6);
        $cls = $uid . '_n';

        $num = function(array $it) use ($anim, $dur, $cls): string {
            $n = htmlspecialchars($it['number'] ?? '0', ENT_QUOTES);
            $s = htmlspecialchars($it['suffix'] ?? '', ENT_QUOTES);
            $d = $it['dir'] ?? 'up';
            if ($anim) return '<span class="' . $cls . '" data-cnt="' . $n . '" data-cnt-suffix="' . $s . '" data-cnt-dur="' . $dur . '" data-cnt-dir="' . $d . '">0' . $s . '</span>';
            return $n . $s;
        };

        $e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $ico = function(array $it, string $color, string $size = '20px'): string {
            if (empty($it['icon'])) return '';
            return '<i class="fas ' . htmlspecialchars($it['icon'], ENT_QUOTES) . '" style="color:' . $color . ';font-size:' . $size . ';display:block"></i>';
        };

        $h = '';
        if ($v === 'cards') {
            $h .= '<div style="display:flex;justify-content:center;gap:16px;flex-wrap:wrap;padding:20px 0">';
            foreach ($items as $it) {
                $h .= '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;padding:20px 24px;text-align:center;min-width:140px;flex:1;max-width:200px">';
                if (!empty($it['icon'])) $h .= '<div style="width:40px;height:40px;border-radius:50%;background:' . $col . '15;display:flex;align-items:center;justify-content:center;margin:0 auto 10px">' . $ico($it, $col, '16px') . '</div>';
                $h .= '<div style="font-size:32px;font-weight:800;color:' . $col . '">' . $num($it) . '</div>';
                $h .= '<div style="font-size:13px;color:#64748b;margin-top:4px">' . $e($it['label'] ?? '') . '</div></div>';
            }
            $h .= '</div>';
        } elseif ($v === 'minimal') {
            $h .= '<div style="display:flex;justify-content:center;gap:48px;flex-wrap:wrap;padding:20px 0">';
            foreach ($items as $it) {
                $h .= '<div style="text-align:center"><div style="font-size:40px;font-weight:800;color:' . $col . ';line-height:1.1">' . $num($it) . '</div>';
                $h .= '<div style="font-size:12px;color:#94a3b8;margin-top:4px;text-transform:uppercase;letter-spacing:1px">' . $e($it['label'] ?? '') . '</div></div>';
            }
            $h .= '</div>';
        } elseif ($v === 'banner') {
            $h .= '<div style="background:' . $col . ';border-radius:12px;padding:24px;display:flex;justify-content:space-around;flex-wrap:wrap;gap:16px">';
            foreach ($items as $it) {
                $h .= '<div style="text-align:center;color:#fff">';
                if (!empty($it['icon'])) $h .= '<div style="margin-bottom:6px;opacity:.7">' . $ico($it, '#fff', '20px') . '</div>';
                $h .= '<div style="font-size:32px;font-weight:800">' . $num($it) . '</div>';
                $h .= '<div style="font-size:12px;opacity:.8;margin-top:2px">' . $e($it['label'] ?? '') . '</div></div>';
            }
            $h .= '</div>';
        } else {
            $h .= '<div style="display:flex;justify-content:center;gap:40px;flex-wrap:wrap;padding:20px 0">';
            foreach ($items as $it) {
                $h .= '<div style="text-align:center">';
                if (!empty($it['icon'])) $h .= '<div style="margin-bottom:6px">' . $ico($it, $col) . '</div>';
                $h .= '<div style="font-size:36px;font-weight:800;color:' . $col . '">' . $num($it) . '</div>';
                $h .= '<div style="font-size:13px;color:#64748b">' . $e($it['label'] ?? '') . '</div></div>';
            }
            $h .= '</div>';
        }

        if ($anim) {
            $h .= '<script>document.querySelectorAll(".' . $cls . '").forEach(function(el){'
                . 'var t=parseFloat(el.dataset.cnt)||0,s=el.dataset.cntSuffix||"",'
                . 'dur=parseFloat(el.dataset.cntDur)||2,dir=el.dataset.cntDir||"up";'
                . 'var isF=String(t).indexOf(".")>=0,dec=isF?1:0;'
                . 'var start=dir==="down"?t*2:0,end=t,st=null;'
                . 'function a(ts){if(!st)st=ts;var p=Math.min((ts-st)/(dur*1000),1);'
                . 'p=1-Math.pow(1-p,3);var v=start+(end-start)*p;'
                . 'el.textContent=v.toFixed(dec).replace(/\\B(?=(\\d{3})+(?!\\d))/g,".")+s;'
                . 'if(p<1)requestAnimationFrame(a);}'
                . 'var ob=new IntersectionObserver(function(e){'
                . 'if(e[0].isIntersecting){ob.disconnect();requestAnimationFrame(a);}},{threshold:0.3});'
                . 'ob.observe(el);});</script>';
        }

        return $h . "\n";
    }
}