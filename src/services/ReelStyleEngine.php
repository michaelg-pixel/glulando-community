<?php
/**
 * glulando.de — Reel Style Engine v2.0
 * v2.0: Branding-Sync (Admin-Farben) + Watermark-Support
 * Generiert natuerlich wirkende Styles. Jedes Reel ist einzigartig.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ReelStyleEngine
{
    private array $palette;
    private string $textPos;
    private string $overlayStyle;
    private string $textBg;
    private bool $useZoom;
    private bool $showProgress;
    private ?array $brand = null;

    private const PALETTES = [
        ['accent'=>'#EC4899','text'=>'white','shadow'=>'black@0.6','label'=>'pink'],
        ['accent'=>'#3B82F6','text'=>'white','shadow'=>'black@0.6','label'=>'blue'],
        ['accent'=>'#F59E0B','text'=>'white','shadow'=>'black@0.6','label'=>'amber'],
        ['accent'=>'#10B981','text'=>'white','shadow'=>'black@0.6','label'=>'green'],
        ['accent'=>'#8B5CF6','text'=>'white','shadow'=>'black@0.6','label'=>'purple'],
        ['accent'=>'#EF4444','text'=>'white','shadow'=>'black@0.6','label'=>'red'],
        ['accent'=>'#06B6D4','text'=>'white','shadow'=>'black@0.6','label'=>'cyan'],
        ['accent'=>'#FBBF24','text'=>'#0F172A','shadow'=>'white@0.4','label'=>'gold'],
    ];
    private const TEXT_POS = ['bottom','center','top','bottom_left'];
    private const OVERLAYS = ['gradient_bottom','uniform','gradient_both','vignette_bottom'];
    private const TEXT_BGS = ['none','pill','bar','underline'];

    public function __construct(?int $webappId = null)
    {
        // ★ Branding laden wenn webapp_id gegeben
        if ($webappId) {
            $db = Database::getInstance();
            $w = $db->queryOne("SELECT name, primary_color, accent_color, logo_url FROM webapps WHERE id = ?", [$webappId]);
            if ($w && !empty($w->primary_color)) {
                $this->brand = ['name' => $w->name ?? '', 'primary' => $w->primary_color, 'accent' => $w->accent_color ?? $w->primary_color, 'logo' => $w->logo_url];
                $this->palette = ['accent' => $w->accent_color ?: $w->primary_color, 'text' => 'white', 'shadow' => 'black@0.6', 'label' => 'brand'];
            }
        }
        if (!$this->brand) $this->palette = self::PALETTES[array_rand(self::PALETTES)];

        $this->textPos      = self::TEXT_POS[array_rand(self::TEXT_POS)];
        $this->overlayStyle = self::OVERLAYS[array_rand(self::OVERLAYS)];
        $this->textBg       = self::TEXT_BGS[array_rand(self::TEXT_BGS)];
        $this->useZoom      = (rand(0, 100) > 40);
        $this->showProgress = (rand(0, 100) > 50);
    }

    public function getPalette(): array { return $this->palette; }
    public function getBrand(): ?array { return $this->brand; }
    public function hasZoom(): bool { return $this->useZoom; }

    /** FFmpeg Filter-Chain fuer ein Slide-Segment */
    public function buildSlideFilters(int $w, int $h, int $duration, string $text, int $slideIdx, int $totalSlides, bool $isHook, bool $isCta, bool $hasImage, string $fontBold, string $fontReg): string
    {
        $f = [];
        if ($hasImage) {
            $f[] = "scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h}";
            if ($this->useZoom) $f[] = "zoompan=z='min(zoom+0.001,1.08)':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d={$duration}*25:s={$w}x{$h}:fps=25";
            $f[] = "format=yuv420p";
        }
        $f[] = $this->buildOverlay($w, $h);
        if ($this->showProgress && $totalSlides > 1) {
            $segW = (int)floor($w / $totalSlides);
            $f[] = "drawbox=x=0:y={$h}-4:w={$w}:h=4:color=white@0.15:t=fill";
            $f[] = "drawbox=x=" . ($segW * $slideIdx) . ":y={$h}-4:w={$segW}:h=4:color={$this->palette['accent']}:t=fill";
        }
        $f[] = $this->buildAccent($w, $h, $slideIdx);
        $fontSize = $this->calcFontSize($isHook, $isCta, $text);
        $wrapped = wordwrap($this->esc($text), $this->textPos === 'bottom_left' ? 25 : 22, '\n', true);
        [$tx, $ty] = $this->calcTextPos($w, $h, $fontSize);
        $bg = $this->buildTextBg($w, $h, $tx, $ty, $fontSize, $text);
        if ($bg) $f[] = $bg;
        $f[] = "drawtext=fontfile={$fontBold}:text='{$wrapped}':fontcolor={$this->palette['shadow']}:fontsize={$fontSize}:x={$tx}+2:y={$ty}+2:line_spacing=14";
        $f[] = "drawtext=fontfile={$fontBold}:text='{$wrapped}':fontcolor={$this->palette['text']}:fontsize={$fontSize}:x={$tx}:y={$ty}:line_spacing=14";
        if ($isHook && rand(0, 1)) $f[] = "drawtext=fontfile={$fontReg}:text='" . $this->esc('WATCH THIS') . "':fontcolor={$this->palette['accent']}:fontsize=20:x=40:y=80:box=1:boxcolor=black@0.5:boxborderw=8";
        // ★ Watermark (Brand-Name unten rechts)
        $f[] = $this->buildWatermark($w, $h, $fontReg);
        return implode(',', array_filter($f));
    }

    /** ★ Watermark: Brand-Name oder @handle unten rechts */
    public function buildWatermark(int $w, int $h, string $font): ?string
    {
        $name = $this->brand['name'] ?? null;
        if (!$name) return null;
        $safeName = $this->esc($name);
        return "drawtext=fontfile={$font}:text='{$safeName}':fontcolor=white@0.4:fontsize=18:x={$w}-text_w-20:y={$h}-30";
    }

    /** ★ Logo-Overlay Filter (fuer externes Overlay-Bild) */
    public function getLogoPath(): ?string
    {
        if (!$this->brand || empty($this->brand['logo'])) return null;
        $base = '/home/glulando/htdocs/glulando.de';
        $path = $base . $this->brand['logo'];
        return file_exists($path) ? $path : null;
    }

    // ═══════════════════════════════════════════════════

    private function buildOverlay(int $w, int $h): string
    {
        return match ($this->overlayStyle) {
            'gradient_bottom' => "drawbox=x=0:y={$h}*0.5:w={$w}:h={$h}*0.5:color=black@0.55:t=fill,drawbox=x=0:y={$h}*0.3:w={$w}:h={$h}*0.2:color=black@0.25:t=fill",
            'gradient_both' => "drawbox=x=0:y=0:w={$w}:h={$h}*0.2:color=black@0.4:t=fill,drawbox=x=0:y={$h}*0.6:w={$w}:h={$h}*0.4:color=black@0.5:t=fill",
            'vignette_bottom' => "drawbox=x=0:y={$h}*0.55:w={$w}:h={$h}*0.45:color=black@0.6:t=fill,drawbox=x=0:y={$h}*0.45:w={$w}:h={$h}*0.1:color=black@0.2:t=fill",
            default => "drawbox=x=0:y=0:w={$w}:h={$h}:color=black@0.4:t=fill",
        };
    }

    private function buildAccent(int $w, int $h, int $idx): string
    {
        $c = $this->palette['accent'];
        return match ($idx % 4) {
            0 => "drawbox=x=0:y=0:w={$w}:h=5:color={$c}:t=fill",
            1 => "drawbox=x=0:y=0:w=5:h={$h}:color={$c}@0.7:t=fill",
            2 => "drawbox=x=40:y={$h}-80:w=50:h=4:color={$c}:t=fill",
            default => "null",
        };
    }

    private function buildTextBg(int $w, int $h, string $tx, string $ty, int $fs, string $text): ?string
    {
        $lines = substr_count(wordwrap($text, 22, "\n", true), "\n") + 1;
        $bH = ($fs + 14) * $lines + 24;
        return match ($this->textBg) {
            'pill' => "drawbox=x=30:y=({$ty})-12:w={$w}-60:h={$bH}:color=black@0.35:t=fill",
            'bar' => "drawbox=x=0:y=({$ty})-16:w={$w}:h={$bH}+8:color=black@0.3:t=fill",
            'underline' => "drawbox=x=40:y=({$ty})+{$bH}:w={$w}-80:h=3:color={$this->palette['accent']}@0.8:t=fill",
            default => null,
        };
    }

    private function calcTextPos(int $w, int $h, int $fs): array
    {
        return match ($this->textPos) {
            'bottom' => ['(w-text_w)/2', "(h-text_h)-{$h}*0.15"],
            'top' => ['(w-text_w)/2', "{$h}*0.12"],
            'bottom_left' => ['50', "(h-text_h)-{$h}*0.12"],
            default => ['(w-text_w)/2', '(h-text_h)/2'],
        };
    }

    private function calcFontSize(bool $hook, bool $cta, string $text): int
    {
        $len = mb_strlen($text);
        return match (true) { $hook => rand(50,60), $cta => rand(44,52), $len > 60 => rand(34,40), $len > 40 => rand(38,44), default => rand(42,50) };
    }

    public function esc(string $t): string { return str_replace(["'",":","\\","%",'"'],["'\\\\''","\\\\:","\\\\\\\\","%%",'\\"'],$t); }

    public function describe(): array
    {
        return ['palette'=>$this->palette['label'],'text_pos'=>$this->textPos,'overlay'=>$this->overlayStyle,'text_bg'=>$this->textBg,'zoom'=>$this->useZoom,'progress'=>$this->showProgress,'branded'=>($this->brand !== null)];
    }
}
