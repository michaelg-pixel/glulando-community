<?php
/**
 * glulando.de — Progress Bar Renderer V2 v1.1
 * v1.1 — animations for all variants, stripe on default+animate
 */
namespace Glulando\Services;

class ProgressBarRendererV2
{
    public static function render(array $c): string
    {
        $pct = (int)($c['percent'] ?? 83);
        $lbl = str_replace('{percent}', (string)$pct, $c['label'] ?? '');
        $color = $c['color'] ?? '#ef4444';
        $bg = $c['bg_color'] ?? '#e2e8f0';
        $h = (int)($c['height'] ?? 14);
        $v = $c['variant'] ?? 'default';
        $anim = !empty($c['animate']);
        $icon = !empty($c['icon']) ? '<i class="fas ' . self::e($c['icon']) . '" style="margin-right:6px"></i>' : '';
        $uid = 'pb' . substr(md5(uniqid('', true)), 0, 5);

        $labelAbove = '';
        if (!empty($c['show_label']) && empty($c['label_inside'])) {
            $labelAbove = '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">'
                . '<span style="font-weight:600;font-size:14px;color:#1f2937">' . $icon . self::e($lbl) . '</span>'
                . '<span style="font-weight:700;font-size:14px;color:' . $color . '">' . $pct . '%</span></div>';
        }

        if ($v === 'gradient') {
            $lt = self::lighten($color);
            $css = ''; $gs = 'box-shadow:0 2px 8px ' . $color . '44;';
            if ($anim) {
                $css = '<style>@keyframes ' . $uid . '{0%,100%{box-shadow:0 2px 8px ' . $color . '44}50%{box-shadow:0 4px 20px ' . $color . '88}}</style>';
                $gs = 'animation:' . $uid . ' 2s ease-in-out infinite;';
            }
            return $css . '<div style="padding:8px 0">' . $labelAbove
                . '<div style="background:' . $bg . ';border-radius:99px;height:' . $h . 'px;overflow:hidden">'
                . '<div style="background:linear-gradient(90deg,' . $color . ',' . $lt . ');height:100%;width:' . $pct . '%;border-radius:99px;' . $gs . '"></div></div></div>' . "\n";
        }
        if ($v === 'steps') {
            $steps = 10; $filled = (int)round($pct / $steps); $out = '';
            for ($i = 0; $i < $steps; $i++) $out .= '<div style="flex:1;height:' . $h . 'px;border-radius:4px;background:' . ($i < $filled ? $color : $bg) . '"></div>';
            return '<div style="padding:8px 0">' . $labelAbove . '<div style="display:flex;gap:4px">' . $out . '</div></div>' . "\n";
        }
        if ($v === 'circle') {
            $size = 100; $stroke = 8; $r = ($size - $stroke) / 2;
            $circ = 2 * M_PI * $r; $offset = $circ - ($pct / 100) * $circ;
            $css = ''; $cs = '';
            if ($anim) { $css = '<style>@keyframes ' . $uid . '{from{stroke-dashoffset:' . $circ . '}to{stroke-dashoffset:' . $offset . '}}</style>'; $cs = 'animation:' . $uid . ' 1.2s ease-out forwards;'; }
            $lb = !empty($c['show_label']) ? '<div style="font-weight:600;font-size:14px;margin-top:8px;color:#1f2937">' . $icon . self::e($lbl) . '</div>' : '';
            return $css . '<div style="text-align:center;padding:12px 0"><div style="position:relative;display:inline-block;width:' . $size . 'px;height:' . $size . 'px">'
                . '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '">'
                . '<circle cx="' . ($size/2) . '" cy="' . ($size/2) . '" r="' . $r . '" fill="none" stroke="' . $bg . '" stroke-width="' . $stroke . '"/>'
                . '<circle cx="' . ($size/2) . '" cy="' . ($size/2) . '" r="' . $r . '" fill="none" stroke="' . $color . '" stroke-width="' . $stroke . '" stroke-linecap="round" stroke-dasharray="' . $circ . '" stroke-dashoffset="' . $offset . '" transform="rotate(-90 ' . ($size/2) . ' ' . ($size/2) . ')" style="' . $cs . '"/>'
                . '</svg><div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:800;color:' . $color . '">' . $pct . '%</div></div>' . $lb . '</div>' . "\n";
        }
        if ($v === 'pill') {
            $barH = max($h, 28); $css = ''; $sh = '';
            if ($anim) { $css = '<style>@keyframes ' . $uid . '{0%{background-position:200% 0}100%{background-position:-200% 0}}</style>'; $sh = 'background-image:linear-gradient(90deg,transparent,rgba(255,255,255,.3),transparent);background-size:200% 100%;animation:' . $uid . ' 2s linear infinite;'; }
            return $css . '<div style="padding:8px 0">' . $labelAbove
                . '<div style="background:' . $bg . ';border-radius:99px;height:' . $barH . 'px;overflow:hidden">'
                . '<div style="background:' . $color . ';height:100%;width:' . $pct . '%;border-radius:99px;display:flex;align-items:center;justify-content:flex-end;padding-right:12px;' . $sh . '">'
                . '<span style="font-size:12px;font-weight:700;color:#fff">' . $pct . '%</span></div></div></div>' . "\n";
        }

        /* default + striped */
        $sz = $h * 2;
        $stripe = '';
        /* KEY: add stripe pattern for BOTH striped AND default+animate */
        if ($v === 'striped' || $anim) {
            $stripe = 'background-image:linear-gradient(45deg,rgba(255,255,255,.2) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.2) 50%,rgba(255,255,255,.2) 75%,transparent 75%,transparent);background-size:' . $sz . 'px ' . $sz . 'px;';
        }
        $css = '';
        if ($anim) {
            $css = '<style>@keyframes ' . $uid . '{from{background-position:0 0}to{background-position:' . $sz . 'px 0}}</style>';
            $stripe .= 'animation:' . $uid . ' 1s linear infinite;';
        }
        $labelIn = '';
        if (!empty($c['label_inside']) && !empty($c['show_label']) && $pct > 15) {
            $labelIn = '<span style="position:absolute;right:8px;top:50%;transform:translateY(-50%);font-size:11px;font-weight:700;color:#fff">' . $pct . '%</span>';
        }
        return $css . '<div style="padding:8px 0">' . $labelAbove
            . '<div style="background:' . $bg . ';border-radius:99px;height:' . $h . 'px;overflow:hidden;position:relative">'
            . '<div style="background:' . $color . ';height:100%;width:' . $pct . '%;border-radius:99px;position:relative;' . $stripe . '">'
            . $labelIn . '</div></div></div>' . "\n";
    }

    private static function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
    private static function lighten(string $hex): string {
        $hex = ltrim($hex, '#'); if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        return sprintf('#%02x%02x%02x', min(255, hexdec(substr($hex,0,2))+60), min(255, hexdec(substr($hex,2,2))+60), min(255, hexdec(substr($hex,4,2))+60));
    }
}
