<?php
/**
 * glulando.de — Reel Style Engine v1.0
 * Generiert zufaellige, natuerlich wirkende Styles fuer Reel-Slides.
 * Keine zwei Reels sollen gleich aussehen.
 */

namespace Glulando\Services;

class ReelStyleEngine
{
    private array $palette;
    private string $textPos;
    private string $overlayStyle;
    private string $textBg;
    private bool $useZoom;
    private bool $showProgress;

    private const PALETTES = [
        ['accent' => '#EC4899', 'text' => 'white',   'shadow' => 'black@0.6', 'label' => 'pink'],
        ['accent' => '#3B82F6', 'text' => 'white',   'shadow' => 'black@0.6', 'label' => 'blue'],
        ['accent' => '#F59E0B', 'text' => 'white',   'shadow' => 'black@0.6', 'label' => 'amber'],
        ['accent' => '#10B981', 'text' => 'white',   'shadow' => 'black@0.6', 'label' => 'green'],
        ['accent' => '#8B5CF6', 'text' => 'white',   'shadow' => 'black@0.6', 'label' => 'purple'],
        ['accent' => '#EF4444', 'text' => 'white',   'shadow' => 'black@0.6', 'label' => 'red'],
        ['accent' => '#06B6D4', 'text' => 'white',   'shadow' => 'black@0.6', 'label' => 'cyan'],
        ['accent' => '#FBBF24', 'text' => '#0F172A', 'shadow' => 'white@0.4', 'label' => 'gold'],
    ];

    private const TEXT_POSITIONS = ['bottom', 'center', 'top', 'bottom_left'];
    private const OVERLAY_STYLES = ['gradient_bottom', 'uniform', 'gradient_both', 'vignette_bottom'];
    private const TEXT_BGS = ['none', 'pill', 'bar', 'underline'];

    public function __construct()
    {
        $this->palette      = self::PALETTES[array_rand(self::PALETTES)];
        $this->textPos      = self::TEXT_POSITIONS[array_rand(self::TEXT_POSITIONS)];
        $this->overlayStyle = self::OVERLAY_STYLES[array_rand(self::OVERLAY_STYLES)];
        $this->textBg       = self::TEXT_BGS[array_rand(self::TEXT_BGS)];
        $this->useZoom      = (rand(0, 100) > 40); // 60% chance
        $this->showProgress = (rand(0, 100) > 50); // 50% chance
    }

    public function getPalette(): array { return $this->palette; }
    public function getTextPos(): string { return $this->textPos; }
    public function hasZoom(): bool { return $this->useZoom; }

    /**
     * FFmpeg Filter-Chain fuer ein Slide-Segment generieren
     */
    public function buildSlideFilters(int $w, int $h, int $duration, string $text, int $slideIdx, int $totalSlides, bool $isHook, bool $isCta, bool $hasImage, string $fontBold, string $fontReg): string
    {
        $filters = [];

        // 1) Bild skalieren oder Farbe
        if ($hasImage) {
            $filters[] = "scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h}";
            if ($this->useZoom) {
                // Leichter Ken-Burns Zoom (1.0 → 1.08 ueber Dauer)
                $filters[] = "zoompan=z='min(zoom+0.001,1.08)':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d={$duration}*25:s={$w}x{$h}:fps=25";
            }
            $filters[] = "format=yuv420p";
        }

        // 2) Overlay — natuerlicher Gradient statt gleichmaessig dunkel
        $filters[] = $this->buildOverlay($w, $h);

        // 3) Fortschrittsbalken unten (optional)
        if ($this->showProgress && $totalSlides > 1) {
            $segW = (int)floor($w / $totalSlides);
            $activeX = $segW * $slideIdx;
            // Inaktive Segmente
            $filters[] = "drawbox=x=0:y={$h}-4:w={$w}:h=4:color=white@0.15:t=fill";
            // Aktives Segment
            $filters[] = "drawbox=x={$activeX}:y={$h}-4:w={$segW}:h=4:color={$this->palette['accent']}:t=fill";
        }

        // 4) Akzent-Element (variiert)
        $filters[] = $this->buildAccent($w, $h, $slideIdx, $totalSlides);

        // 5) Text-Hintergrund + Text
        $fontSize = $this->calcFontSize($isHook, $isCta, $text);
        $maxChars = $this->textPos === 'bottom_left' ? 25 : 22;
        $safeText = $this->esc($text);
        $wrapped = wordwrap($safeText, $maxChars, '\n', true);

        [$tx, $ty] = $this->calcTextPosition($w, $h, $fontSize);

        // Text-Hintergrund
        $bgFilter = $this->buildTextBg($w, $h, $tx, $ty, $fontSize, $text);
        if ($bgFilter) $filters[] = $bgFilter;

        // Text-Shadow
        $shadowColor = $this->palette['shadow'];
        $filters[] = "drawtext=fontfile={$fontBold}:text='{$wrapped}':fontcolor={$shadowColor}:fontsize={$fontSize}:x={$tx}+2:y={$ty}+2:line_spacing=14";

        // Haupttext
        $textColor = $this->palette['text'];
        $filters[] = "drawtext=fontfile={$fontBold}:text='{$wrapped}':fontcolor={$textColor}:fontsize={$fontSize}:x={$tx}:y={$ty}:line_spacing=14";

        // Hook-Badge oder CTA-Badge
        if ($isHook && rand(0, 1)) {
            $filters[] = "drawtext=fontfile={$fontReg}:text='" . $this->esc('WATCH THIS') . "':fontcolor={$this->palette['accent']}:fontsize=20:x=40:y=80:box=1:boxcolor=black@0.5:boxborderw=8";
        }
        if ($isCta) {
            $arrowText = $this->esc('\u2191');
            // Kein extra Badge, CTA-Text reicht
        }

        return implode(',', array_filter($filters));
    }

    // ═══════════════════════════════════════════════════

    private function buildOverlay(int $w, int $h): string
    {
        return match ($this->overlayStyle) {
            'gradient_bottom' =>
                // Starker Gradient von unten, oben fast transparent
                "drawbox=x=0:y={$h}*0.5:w={$w}:h={$h}*0.5:color=black@0.55:t=fill,"
                . "drawbox=x=0:y={$h}*0.3:w={$w}:h={$h}*0.2:color=black@0.25:t=fill",
            'gradient_both' =>
                "drawbox=x=0:y=0:w={$w}:h={$h}*0.2:color=black@0.4:t=fill,"
                . "drawbox=x=0:y={$h}*0.6:w={$w}:h={$h}*0.4:color=black@0.5:t=fill",
            'vignette_bottom' =>
                "drawbox=x=0:y={$h}*0.55:w={$w}:h={$h}*0.45:color=black@0.6:t=fill,"
                . "drawbox=x=0:y={$h}*0.45:w={$w}:h={$h}*0.1:color=black@0.2:t=fill",
            default => // uniform
                "drawbox=x=0:y=0:w={$w}:h={$h}:color=black@0.4:t=fill",
        };
    }

    private function buildAccent(int $w, int $h, int $idx, int $total): string
    {
        $c = $this->palette['accent'];
        $variant = $idx % 4;
        return match ($variant) {
            0 => "drawbox=x=0:y=0:w={$w}:h=5:color={$c}:t=fill",          // Top bar
            1 => "drawbox=x=0:y=0:w=5:h={$h}:color={$c}@0.7:t=fill",      // Left stripe
            2 => "drawbox=x=40:y={$h}-80:w=50:h=4:color={$c}:t=fill",      // Small accent mark
            default => "null",                                               // Kein Akzent (clean)
        };
    }

    private function buildTextBg(int $w, int $h, string $tx, string $ty, int $fs, string $text): ?string
    {
        $lines = substr_count(wordwrap($text, 22, "\n", true), "\n") + 1;
        $boxH = ($fs + 14) * $lines + 24;

        return match ($this->textBg) {
            'pill' => "drawbox=x=30:y=({$ty})-12:w={$w}-60:h={$boxH}:color=black@0.35:t=fill",
            'bar'  => "drawbox=x=0:y=({$ty})-16:w={$w}:h={$boxH}+8:color=black@0.3:t=fill",
            'underline' => "drawbox=x=40:y=({$ty})+{$boxH}:w={$w}-80:h=3:color={$this->palette['accent']}@0.8:t=fill",
            default => null,
        };
    }

    private function calcTextPosition(int $w, int $h, int $fs): array
    {
        return match ($this->textPos) {
            'bottom'      => ['(w-text_w)/2', "(h-text_h)-{$h}*0.15"],
            'top'         => ['(w-text_w)/2', "{$h}*0.12"],
            'bottom_left' => ['50',           "(h-text_h)-{$h}*0.12"],
            default       => ['(w-text_w)/2', '(h-text_h)/2'],        // center
        };
    }

    private function calcFontSize(bool $isHook, bool $isCta, string $text): int
    {
        $len = mb_strlen($text);
        $base = match (true) {
            $isHook       => rand(50, 60),
            $isCta        => rand(44, 52),
            $len > 60     => rand(34, 40),
            $len > 40     => rand(38, 44),
            default       => rand(42, 50),
        };
        return $base;
    }

    private function esc(string $t): string
    {
        return str_replace(["'", ":", "\\", "%", '"'], ["'\\\\''", "\\\\:", "\\\\\\\\", "%%", '\\"'], $t);
    }

    /** Debug: aktuellen Style als Array ausgeben */
    public function describe(): array
    {
        return [
            'palette'  => $this->palette['label'],
            'text_pos' => $this->textPos,
            'overlay'  => $this->overlayStyle,
            'text_bg'  => $this->textBg,
            'zoom'     => $this->useZoom,
            'progress' => $this->showProgress,
        ];
    }
}
