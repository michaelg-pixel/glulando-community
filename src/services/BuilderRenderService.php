<?php
/**
 * glulando.de — BuilderRenderService v2.8 (08.07.2026)
 *
 * v2.8: cards-Block — 2-4 Feature-Cards (Emoji|Titel|Text) fuer variantenreicheres
 *       Desktop-Layout (Grid 2/3/4 Spalten, mobil gestapelt). Additiv, kein
 *       Eingriff in bestehende Bloecke.
 * v2.7: DESIGN-OVERHAUL (nur CSS, HTML/JS/KI unveraendert) — behebt
 *       "Design/Layout sieht billig aus". (1) Reichere, modernere
 *       Seiten-Hintergruende in bgCss() (Radial-Glow + tiefere Verlaeufe
 *       statt washed-out near-white). (2) Verlaufs-Akzent auf der Hero-
 *       Headline, weicher Glow hinter dem Hero, kraeftigere Buttons,
 *       Karten-Optik (Radius+Schatten) fuer Testimonial/Preis/FAQ/Media,
 *       Check-Icon im getoenten Kreis, edlerer Section-Rhythmus. Alle
 *       gl-bp-* Klassen unveraendert -> kein HTML/JS/DB/KI-Eingriff.
 * v2.6: DESKTOP-FEINSCHLIFF (nur CSS). Standard-Layout Content ab 960px
 *       auf 920px zentriert; full-Modus overflow-x:clip + mehr Innenabstand.
 * v2.5: DESIGN-UPGRADE — Section-Rhythmus, Bullet-/FAQ-Grid, groessere Typo.
 * v2.4: DESKTOP-LAYOUT — Container 1040px. design.layout "boxed|full".
 * v2.3: design.btn_color + design.text_color.
 * v2.2: split-Block. v2.1: bg_color-Card. v2.0: design.bg_color.
 * v1.9: VSL Delayed Reveal. v1.8: bg:"dark". v1.7: VSL-Facade.
 * v1.6: video() Embed-URLs. v1.5: countdown 3 Modi. v1.4: optin_raw_html.
 * v1.2: design-Block. v1.1: Optin-Form.
 */

namespace Glulando\Services;

class BuilderRenderService
{
    private string $color;
    private int $pageId;
    private array $design = [];
    private string $optinRaw = '';

    public function __construct(string $primaryColor = '#10B981', int $pageId = 0)
    {
        $this->color  = preg_match('/^#[0-9a-fA-F]{6}$/', $primaryColor) ? $primaryColor : '#10B981';
        $this->pageId = $pageId;
    }

    private function e(?string $s): string
    {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }

    private function url(?string $u): string
    {
        $u = trim((string)$u);
        if ($u === '') return '#';
        if (preg_match('#^(https?://|/)#i', $u)) return $this->e($u);
        return '#';
    }

    private function truthy($v): bool
    {
        if (is_bool($v)) return $v;
        return in_array(mb_strtolower(trim((string)$v)), ['1', 'true', 'ja', 'yes', 'an'], true);
    }

    private function hexColor($v): string
    {
        $v = strtolower(trim((string)$v));
        return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : '';
    }

    private function hexIsDark(string $hex): bool
    {
        $r = hexdec(substr($hex, 1, 2));
        $g = hexdec(substr($hex, 3, 2));
        $b = hexdec(substr($hex, 5, 2));
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) < 140;
    }

    private function bgColorHex(): string
    {
        return $this->hexColor($this->design['bg_color'] ?? '');
    }

    /** v2.3: Button-Farbe — design.btn_color hat Vorrang, sonst Tenant-Primary. */
    private function btnColor(): string
    {
        $h = $this->hexColor($this->design['btn_color'] ?? '');
        return $h !== '' ? $h : $this->color;
    }

    /** v2.3: Freie Textfarbe (design.text_color) oder '' wenn nicht gesetzt. */
    private function textColorHex(): string
    {
        return $this->hexColor($this->design['text_color'] ?? '');
    }

    /** v2.4: Layout-Modus — "full" | "boxed" | "" (Standard = bisheriges Verhalten). */
    private function layoutMode(): string
    {
        $l = mb_strtolower(trim((string)($this->design['layout'] ?? '')));
        return in_array($l, ['full', 'boxed'], true) ? $l : '';
    }

    private function isDark(): bool
    {
        $hex = $this->bgColorHex();
        if ($hex !== '') return $this->hexIsDark($hex);
        return mb_strtolower(trim((string)($this->design['bg'] ?? ''))) === 'dark';
    }

    private function parseRevealSeconds(string $s): int
    {
        $s = trim($s);
        if ($s === '') return 0;
        if (preg_match('/^(\d{1,3}):([0-5]?\d)$/', $s, $m)) {
            return ((int)$m[1]) * 60 + (int)$m[2];
        }
        if (ctype_digit($s)) return (int)$s;
        return 0;
    }

    public function render(array $page, array $blocks): string
    {
        $this->design = [];
        foreach ($blocks as $b) {
            if (is_array($b) && ($b['type'] ?? '') === 'design') {
                $this->design = is_array($b['props'] ?? null) ? $b['props'] : [];
                break;
            }
        }

        $this->optinRaw = trim((string)($page['optin_raw_html'] ?? ''));

        $title = $this->e($page['meta_title'] ?: $page['title']);
        $desc  = $this->e($page['meta_description'] ?? '');
        $track = trim((string)($page['tracking_code'] ?? ''));

        $body = '';
        $revealOpen = false;
        foreach ($blocks as $b) {
            $type  = (string)($b['type'] ?? '');
            $props = (array)($b['props'] ?? []);
            $html  = $this->renderBlock($type, $props);
            $body .= $html;
            if (!$revealOpen && $type === 'video' && $html !== '') {
                $sec = $this->parseRevealSeconds((string)($props['reveal_at'] ?? ''));
                if ($sec > 0) {
                    $body .= '<div class="gl-bp-rv" data-gl-rv="' . $sec
                        . '" data-gl-rvkey="glrv' . $this->pageId . '">';
                    $revealOpen = true;
                }
            }
        }
        if ($revealOpen) $body .= '</div>';

        $animate  = $this->truthy($this->design['animate'] ?? false);
        $layout   = $this->layoutMode();
        $hasTheme = ($this->bgCss() !== '');
        // v2.4: full = nie Card; boxed/Standard = Card nur bei Theme (wie bisher).
        $useCard  = $hasTheme && $layout !== 'full';
        $bodyCls  = 'gl-bp-page' . ($animate ? ' gl-bp-animate' : '')
            . ($this->isDark() ? ' gl-bp-dark' : '')
            . ($this->bgColorHex() !== '' ? ' gl-bp-bgc' : '')
            . ($layout === 'full' ? ' gl-bp-full' : '');

        return '<!doctype html><html lang="de"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . $title . '</title>'
            . ($desc !== '' ? '<meta name="description" content="' . $desc . '">' : '')
            . '<style>' . $this->css() . '</style>'
            . ($track !== '' ? "\n" . $track . "\n" : '')
            . '</head><body class="' . $bodyCls . '">'
            . '<main class="gl-bp-main' . ($useCard ? ' gl-bp-card' : '') . '">' . $body . '</main>'
            . $this->footer() . $this->js() . '</body></html>';
    }

    private function renderBlock(string $type, array $p): string
    {
        return match ($type) {
            'design'      => '',
            'hero'        => $this->hero($p),
            'text'        => '<section class="gl-bp-s"><div class="gl-bp-text">' . nl2br($this->e($p['content'] ?? '')) . '</div></section>',
            'bullets'     => $this->bullets($p),
            'cards'       => $this->cards($p),
            'split'       => $this->split($p),
            'image'       => $this->image($p),
            'video'       => $this->video($p),
            'cta'         => $this->cta($p),
            'countdown'   => $this->countdown($p),
            'testimonial' => $this->testimonial($p),
            'pricing'     => $this->pricing($p),
            'faq'         => $this->faq($p),
            'optin'       => $this->optin($p),
            'divider'     => '<hr class="gl-bp-div">',
            default       => '',
        };
    }

    private function hero(array $p): string
    {
        $img = trim((string)($p['image'] ?? ''));
        $has = $img !== '' && $this->url($img) !== '#';
        $h = $has
            ? '<section class="gl-bp-hero gl-bp-hero-img" style="background-image:url(\'' . $this->url($img) . '\')"><div class="gl-bp-hero-in">'
            : '<section class="gl-bp-hero">';
        if (!empty($p['preheadline'])) $h .= '<div class="gl-bp-pre">' . $this->e($p['preheadline']) . '</div>';
        $h .= '<h1>' . $this->e($p['headline'] ?? '') . '</h1>';
        if (!empty($p['subheadline'])) $h .= '<p>' . $this->e($p['subheadline']) . '</p>';
        if (!empty($p['cta_text'])) {
            $h .= '<a class="gl-bp-btn" href="' . $this->url($p['cta_url'] ?? '')
                . '" data-gl-cta>' . $this->e($p['cta_text']) . '</a>';
        }
        return $h . ($has ? '</div>' : '') . '</section>';
    }

    /** v2.8: Feature-Cards — 2-4 Karten (Emoji|Titel|Text) im Desktop-Grid. */
    private function cards(array $p): string
    {
        $items = is_array($p['items'] ?? null) ? $p['items'] : [];
        $cards = [];
        foreach (array_slice($items, 0, 8) as $it) {
            if (!is_array($it)) continue;
            $icon = trim((string)($it['icon'] ?? ''));
            $ttl  = trim((string)($it['title'] ?? ''));
            $txt  = trim((string)($it['text'] ?? ''));
            if ($ttl === '' && $txt === '' && $icon === '') continue;
            $cards[] = '<div class="gl-bp-card-item">'
                . ($icon !== '' ? '<div class="gl-bp-card-ic">' . $this->e($icon) . '</div>' : '')
                . ($ttl !== '' ? '<h3 class="gl-bp-card-t">' . $this->e($ttl) . '</h3>' : '')
                . ($txt !== '' ? '<p class="gl-bp-card-x">' . nl2br($this->e($txt)) . '</p>' : '')
                . '</div>';
        }
        if (!$cards) return '';

        $cols = (int)($p['columns'] ?? 3);
        if ($cols < 2 || $cols > 4) $cols = 3;
        $cols = min($cols, count($cards));

        $head = '';
        if (!empty($p['headline'])) {
            $head = '<h2 class="gl-bp-cards-h">' . $this->e($p['headline']) . '</h2>';
        }
        return '<section class="gl-bp-s gl-bp-center">' . $head
            . '<div class="gl-bp-cards" data-cols="' . $cols . '">' . implode('', $cards) . '</div></section>';
    }

    private function split(array $p): string
    {
        $mtype = mb_strtolower(trim((string)($p['media_type'] ?? '')));
        $mediaHtml = '';
        if ($mtype === 'video') {
            $mediaHtml = $this->mediaVideo(
                (string)($p['video_src'] ?? ''),
                (string)($p['preview_src'] ?? '')
            );
        } else {
            $src = $this->url($p['image_src'] ?? '');
            if ($src !== '#') {
                $mediaHtml = '<img class="gl-bp-simg" src="' . $src
                    . '" alt="' . $this->e($p['image_alt'] ?? '') . '" loading="lazy">';
            }
        }

        $items = is_array($p['items'] ?? null) ? $p['items'] : [];
        $right = '';
        if (!empty($p['headline'])) $right .= '<h2 class="gl-bp-sh">' . $this->e($p['headline']) . '</h2>';
        if ($items) {
            $right .= '<ul class="gl-bp-bullets">';
            foreach (array_slice($items, 0, 12) as $it) {
                $right .= '<li><span class="gl-bp-check">&#10003;</span>' . $this->e(is_string($it) ? $it : '') . '</li>';
            }
            $right .= '</ul>';
        }
        if (!empty($p['cta_text'])) {
            $right .= '<a class="gl-bp-btn gl-bp-sbtn" href="' . $this->url($p['cta_url'] ?? '')
                . '" data-gl-cta>' . $this->e($p['cta_text']) . '</a>';
        }

        if ($mediaHtml === '' && trim($right) === '') return '';

        $rev = $this->truthy($p['reverse'] ?? false) ? ' gl-bp-split-rev' : '';
        return '<section class="gl-bp-s"><div class="gl-bp-split' . $rev . '">'
            . '<div class="gl-bp-split-m">' . $mediaHtml . '</div>'
            . '<div class="gl-bp-split-c">' . $right . '</div>'
            . '</div></section>';
    }

    private function image(array $p): string
    {
        $src = $this->url($p['src'] ?? '');
        if ($src === '#') return '';
        return '<section class="gl-bp-s"><img class="gl-bp-img" src="' . $src
            . '" alt="' . $this->e($p['alt'] ?? '') . '" loading="lazy"></section>';
    }

    private function videoEmbedUrl(string $u): ?string
    {
        if (preg_match('#(?:youtube(?:-nocookie)?\.com/(?:watch\?[^\s"\']*?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{6,20})#i', $u, $m)) {
            return 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?rel=0';
        }
        if (preg_match('#player\.vimeo\.com/video/(\d+)#i', $u, $m)
            || preg_match('#vimeo\.com/(?:video/)?(\d+)#i', $u, $m)) {
            return 'https://player.vimeo.com/video/' . $m[1];
        }
        if (preg_match('#wistia\.(?:com|net)/(?:medias|embed/(?:iframe|medias))/([A-Za-z0-9]+)#i', $u, $m)) {
            return 'https://fast.wistia.net/embed/iframe/' . $m[1];
        }
        if (preg_match('#iframe\.mediadelivery\.net/(?:embed|play)/(\d+)/([A-Za-z0-9-]+)#i', $u, $m)) {
            return 'https://iframe.mediadelivery.net/embed/' . $m[1] . '/' . $m[2];
        }
        return null;
    }

    private function youtubeId(string $u): ?string
    {
        if (preg_match('#(?:youtube(?:-nocookie)?\.com/(?:watch\?[^\s"\']*?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{6,20})#i', $u, $m)) {
            return $m[1];
        }
        return null;
    }

    private function autoplayUrl(string $embed): string
    {
        $sep = (strpos($embed, '?') !== false) ? '&' : '?';
        $val = (strpos($embed, 'mediadelivery.net') !== false) ? 'autoplay=true' : 'autoplay=1';
        return $embed . $sep . $val;
    }

    private function mediaVideo(string $raw, string $prev = ''): string
    {
        $raw = trim($raw);
        if ($raw === '' || $this->url($raw) === '#') return '';

        $embed   = $this->videoEmbedUrl($raw);
        $prev    = trim($prev);
        $hasPrev = $prev !== '' && $this->url($prev) !== '#';

        $target = $this->e($embed !== null ? $this->autoplayUrl($embed) : $raw);
        $vty    = $embed !== null ? 'iframe' : 'video';

        if ($hasPrev) {
            return '<div class="gl-bp-vwrap gl-bp-vfx" data-gl-vfx '
                . 'data-gl-vsrc="' . $target . '" data-gl-vty="' . $vty . '" '
                . 'role="button" tabindex="0" aria-label="Video abspielen">'
                . '<video class="gl-bp-vprev" src="' . $this->url($prev) . '" muted loop autoplay playsinline preload="metadata"></video>'
                . '<span class="gl-bp-play" aria-hidden="true"><span></span></span>'
                . '</div>';
        }

        $yid = $this->youtubeId($raw);
        if ($yid !== null) {
            return '<div class="gl-bp-vwrap gl-bp-vfx" data-gl-vfx '
                . 'data-gl-vsrc="' . $target . '" data-gl-vty="iframe" '
                . 'role="button" tabindex="0" aria-label="Video abspielen">'
                . '<img class="gl-bp-vprev" src="https://i.ytimg.com/vi/' . $this->e($yid) . '/hqdefault.jpg" alt="" loading="lazy">'
                . '<span class="gl-bp-play" aria-hidden="true"><span></span></span>'
                . '</div>';
        }

        if ($embed !== null) {
            return '<div class="gl-bp-vwrap"><iframe src="' . $this->e($embed)
                . '" allow="autoplay; fullscreen; picture-in-picture; encrypted-media" allowfullscreen '
                . 'loading="lazy" title="Video"></iframe></div>';
        }
        return '<video class="gl-bp-video" src="' . $this->url($raw)
            . '" controls playsinline preload="metadata"></video>';
    }

    private function bullets(array $p): string
    {
        $items = is_array($p['items'] ?? null) ? $p['items'] : [];
        $h = '<section class="gl-bp-s"><ul class="gl-bp-bullets">';
        foreach (array_slice($items, 0, 12) as $it) {
            $h .= '<li><span class="gl-bp-check">&#10003;</span>' . $this->e(is_string($it) ? $it : '') . '</li>';
        }
        return $h . '</ul></section>';
    }

    private function video(array $p): string
    {
        $m = $this->mediaVideo((string)($p['src'] ?? ''), (string)($p['preview_src'] ?? ''));
        return $m === '' ? '' : '<section class="gl-bp-s">' . $m . '</section>';
    }

    private function cta(array $p): string
    {
        $h = '<section class="gl-bp-s gl-bp-center">';
        if (!empty($p['headline'])) $h .= '<h2>' . $this->e($p['headline']) . '</h2>';
        $h .= '<a class="gl-bp-btn" href="' . $this->url($p['url'] ?? '')
            . '" data-gl-cta>' . $this->e($p['text'] ?? 'Jetzt starten') . '</a>';
        if (!empty($p['note'])) $h .= '<div class="gl-bp-note">' . $this->e($p['note']) . '</div>';
        return $h . '</section>';
    }

    private function countdown(array $p): string
    {
        $mode  = mb_strtolower(trim((string)($p['mode'] ?? 'fixed')));
        if (!in_array($mode, ['fixed', 'evergreen', 'redirect'], true)) $mode = 'fixed';

        $label   = !empty($p['label']) ? '<div class="gl-bp-note">' . $this->e($p['label']) . '</div>' : '';
        $attr    = ' data-gl-cmode="' . $mode . '"';

        if ($mode === 'evergreen') {
            $dur = (int)($p['duration_min'] ?? 0);
            if ($dur <= 0) return '';
            $attr .= ' data-gl-dur="' . $dur . '" data-gl-key="cd' . $this->pageId . '_' . substr(md5((string)$dur . $mode), 0, 6) . '"';
        } else {
            $until = strtotime((string)($p['until'] ?? ''));
            if (!$until) return '';
            if ($mode === 'fixed' && $until < time()) return '';
            $attr .= ' data-gl-until="' . (int)$until . '"';
            if ($mode === 'redirect') {
                $ru = $this->url($p['redirect_url'] ?? '');
                if ($ru === '#') $mode = 'fixed';
                else $attr .= ' data-gl-redirect="' . $ru . '"';
            }
        }

        return '<section class="gl-bp-s gl-bp-center" data-gl-cd>' . $label
            . '<div class="gl-bp-count"' . $attr . '>--:--:--</div></section>';
    }

    private function testimonial(array $p): string
    {
        return '<section class="gl-bp-s"><blockquote class="gl-bp-quote">&bdquo;'
            . $this->e($p['quote'] ?? '') . '&ldquo;'
            . (!empty($p['author']) ? '<footer>&mdash; ' . $this->e($p['author']) . '</footer>' : '')
            . '</blockquote></section>';
    }

    private function pricing(array $p): string
    {
        $h = '<section class="gl-bp-s"><div class="gl-bp-price-card">';
        if (!empty($p['old_price'])) $h .= '<div class="gl-bp-price-old">' . $this->e($p['old_price']) . '</div>';
        $h .= '<div class="gl-bp-price">' . $this->e($p['price'] ?? '') . '</div>';
        if (!empty($p['note'])) $h .= '<div class="gl-bp-note">' . $this->e($p['note']) . '</div>';
        if (!empty($p['cta_text'])) {
            $h .= '<a class="gl-bp-btn" href="' . $this->url($p['cta_url'] ?? '')
                . '" data-gl-cta>' . $this->e($p['cta_text']) . '</a>';
        }
        return $h . '</div></section>';
    }

    private function faq(array $p): string
    {
        $items = is_array($p['items'] ?? null) ? $p['items'] : [];
        $h = '<section class="gl-bp-s"><div class="gl-bp-faq-grid">';
        foreach (array_slice($items, 0, 10) as $it) {
            if (!is_array($it)) continue;
            $h .= '<details class="gl-bp-faq"><summary>' . $this->e($it['q'] ?? '')
                . '</summary><div>' . nl2br($this->e($it['a'] ?? '')) . '</div></details>';
        }
        return $h . '</div></section>';
    }

    private function optin(array $p): string
    {
        if ($this->optinRaw !== '') {
            return '<section class="gl-bp-s gl-bp-center"><div class="gl-bp-optin gl-bp-optin-raw">'
                . (!empty($p['headline']) ? '<h2>' . $this->e($p['headline']) . '</h2>' : '')
                . '<div class="gl-bp-raw-embed">' . $this->optinRaw . '</div>'
                . '</div></section>';
        }

        $action = $this->pageId > 0 ? '/api/v1/builder/optin/' . $this->pageId : '#';
        return '<section class="gl-bp-s gl-bp-center"><div class="gl-bp-optin" data-gl-optin>'
            . (!empty($p['headline']) ? '<h2>' . $this->e($p['headline']) . '</h2>' : '')
            . '<div class="gl-bp-optin-msg" data-gl-optin-msg style="display:none"></div>'
            . '<form method="post" action="' . $this->e($action) . '" class="gl-bp-form">'
            . '<input type="text" name="website" value="" tabindex="-1" autocomplete="off" '
            . 'style="position:absolute;left:-9999px;opacity:0" aria-hidden="true">'
            . '<input type="text" name="name" placeholder="Dein Name" autocomplete="name">'
            . '<input type="email" name="email" placeholder="Deine E-Mail" required autocomplete="email">'
            . '<button type="submit" class="gl-bp-btn" data-gl-cta>'
            . $this->e($p['button'] ?? 'Kostenlos eintragen') . '</button></form>'
            . '</div></section>';
    }

    private function footer(): string
    {
        return '<footer class="gl-bp-foot"><a href="/legal/impressum">Impressum</a>'
            . '<span>&middot;</span><a href="/legal/datenschutz">Datenschutz</a></footer>';
    }

    private function bgCss(): string
    {
        $c = $this->color;

        $hex = $this->bgColorHex();
        if ($hex !== '') {
            $end = $this->hexIsDark($hex) ? $this->shade($hex, -18) : $this->shade($hex, 12);
            return 'background:linear-gradient(160deg,' . $hex . ',' . $end . ') fixed';
        }

        $img = trim((string)($this->design['bg_image'] ?? ''));
        if ($img !== '' && $this->url($img) !== '#') {
            return 'background:linear-gradient(rgba(15,23,42,.55),rgba(15,23,42,.55)),'
                . 'url(\'' . $this->url($img) . '\') center/cover fixed no-repeat';
        }
        // v2.7: reichere, modernere Hintergruende (Radial-Glow + tiefere Verlaeufe).
        return match (mb_strtolower(trim((string)($this->design['bg'] ?? '')))) {
            'gradient' => 'background:radial-gradient(1200px 600px at 50% -10%,' . $c . '2e,transparent 60%),linear-gradient(170deg,#f8fafc,#eef2f7) fixed',
            'light'    => 'background:linear-gradient(180deg,#ffffff,#f1f5f9) fixed',
            'dark'     => 'background:radial-gradient(1100px 560px at 50% -10%,' . $c . '26,transparent 60%),linear-gradient(170deg,#0b1220,#131c2e) fixed',
            'warm'     => 'background:radial-gradient(1000px 500px at 50% -10%,#fde68a55,transparent 60%),linear-gradient(170deg,#fffbeb,#fff1e6) fixed',
            'cool'     => 'background:radial-gradient(1000px 500px at 50% -10%,#c7d2fe66,transparent 60%),linear-gradient(170deg,#eff6ff,#e8ecff) fixed',
            default    => '',
        };
    }

    private function shade(string $hex, int $pct): string
    {
        $r = hexdec(substr($hex, 1, 2));
        $g = hexdec(substr($hex, 3, 2));
        $b = hexdec(substr($hex, 5, 2));
        $adj = function (int $v) use ($pct): int {
            $v = $v + (int)round(255 * $pct / 100);
            return max(0, min(255, $v));
        };
        return sprintf('#%02x%02x%02x', $adj($r), $adj($g), $adj($b));
    }

    /** v2.3: Button-/Text-Overrides — nur wenn per design gesetzt. */
    private function overrideCss(): string
    {
        $out = '';
        $btn = $this->hexColor($this->design['btn_color'] ?? '');
        if ($btn !== '') {
            $out .= '.gl-bp-btn{background:' . $btn . '!important;background-image:none!important;box-shadow:0 6px 18px ' . $btn . '40!important}'
                . '.gl-bp-play span{background:' . $btn . '!important}';
        }
        $txt = $this->textColorHex();
        if ($txt !== '') {
            $out .= 'body.gl-bp-page,.gl-bp-text,.gl-bp-bullets li,'
                . '.gl-bp-center h2,.gl-bp-sh{color:' . $txt . '!important}';
        }
        return $out;
    }

    private function css(): string
    {
        $c  = $this->color;
        $c2 = $this->shade($c, 16);
        $bg = $this->bgCss();
        // v2.7: Basis-Farbe fuer Hero-Verlaufs-Headline (freie text_color oder dunkel).
        $htxt = $this->textColorHex() ?: '#0f172a';
        return '*{box-sizing:border-box;margin:0;padding:0}'
            . 'html{overflow-x:hidden}'
            . 'body.gl-bp-page{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#1e293b;background:#fff;-webkit-font-smoothing:antialiased;line-height:1.6;overflow-x:hidden}'
            . ($bg !== '' ? 'body.gl-bp-page{' . $bg . '}' : '')
            . '.gl-bp-main{max-width:680px;margin:0 auto;padding:0 20px}'
            . '.gl-bp-card{background:rgba(255,255,255,.94);backdrop-filter:blur(8px);border-radius:22px;margin:16px auto;padding:8px 20px 24px;box-shadow:0 14px 50px rgba(15,23,42,.14)}'
            . '.gl-bp-s{padding:28px 0}'
            . '.gl-bp-hero{padding:60px 0 34px;text-align:center}'
            . '.gl-bp-pre{display:inline-block;font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:' . $c . ';background:' . $c . '14;border:1px solid ' . $c . '2e;padding:6px 14px;border-radius:999px;margin-bottom:16px}'
            . '.gl-bp-hero h1{font-size:clamp(29px,6vw,44px);font-weight:800;line-height:1.12;letter-spacing:-.02em;margin-bottom:16px}'
            . '.gl-bp-hero p{font-size:18px;color:#64748b;margin-bottom:26px}'
            . '.gl-bp-hero-img{background-size:cover;background-position:center;border-radius:20px;overflow:hidden;padding:0;margin-top:16px;position:relative}'
            . '.gl-bp-hero-img .gl-bp-hero-in{background:linear-gradient(rgba(15,23,42,.64),rgba(15,23,42,.64));padding:64px 22px 46px}'
            . '.gl-bp-hero-img h1{color:#fff}'
            . '.gl-bp-hero-img p{color:#e2e8f0}'
            . '.gl-bp-hero-img .gl-bp-pre{color:#fff;background:rgba(255,255,255,.16);border-color:rgba(255,255,255,.3)}'
            . '.gl-bp-btn{display:inline-block;background:' . $c . ';background-image:linear-gradient(135deg,' . $c . ',' . $c2 . ');color:#fff;padding:16px 34px;border-radius:12px;text-decoration:none;font-weight:700;font-size:16px;border:none;cursor:pointer;box-shadow:0 6px 18px ' . $c . '45;transition:transform .15s,box-shadow .15s}'
            . '.gl-bp-btn:hover{transform:translateY(-2px);box-shadow:0 10px 26px ' . $c . '5c}'
            . '.gl-bp-btn:active{transform:scale(.97)}'
            . '.gl-bp-text{font-size:17px}'
            . '.gl-bp-bullets{list-style:none}'
            . '.gl-bp-bullets li{display:flex;gap:12px;align-items:flex-start;font-size:17px;padding:8px 0}'
            . '.gl-bp-check{color:' . $c . ';font-weight:800;flex-shrink:0}'
            . '.gl-bp-cards-h{font-size:clamp(23px,5vw,32px);font-weight:800;letter-spacing:-.01em;margin-bottom:22px}'
            . '.gl-bp-cards{display:grid;grid-template-columns:1fr;gap:16px;text-align:left}'
            . '.gl-bp-card-item{background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:26px 22px;box-shadow:0 6px 20px rgba(15,23,42,.06);transition:transform .2s,box-shadow .2s}'
            . '.gl-bp-card-item:hover{transform:translateY(-3px);box-shadow:0 14px 34px rgba(15,23,42,.1)}'
            . '.gl-bp-card-ic{font-size:34px;line-height:1;margin-bottom:14px}'
            . '.gl-bp-card-t{font-size:19px;font-weight:800;letter-spacing:-.01em;margin-bottom:8px;color:#0f172a}'
            . '.gl-bp-card-x{font-size:15px;line-height:1.6;color:#475569}'
            . '.gl-bp-dark .gl-bp-card-item{background:#1e293b;border-color:#334155}'
            . '.gl-bp-dark .gl-bp-card-t{color:#f1f5f9}'
            . '.gl-bp-dark .gl-bp-card-x{color:#cbd5e1}'
            . '.gl-bp-img{width:100%;border-radius:16px;display:block;box-shadow:0 12px 34px rgba(15,23,42,.12)}'
            . '.gl-bp-split{display:flex;flex-direction:column;gap:22px;align-items:center}'
            . '.gl-bp-split-m{width:100%}'
            . '.gl-bp-split-c{width:100%}'
            . '.gl-bp-sh{font-size:clamp(21px,5vw,28px);font-weight:800;line-height:1.18;letter-spacing:-.01em;margin-bottom:16px}'
            . '.gl-bp-simg{width:100%;border-radius:16px;display:block;box-shadow:0 12px 34px rgba(15,23,42,.14)}'
            . '.gl-bp-sbtn{margin-top:18px}'
            . '.gl-bp-vwrap{position:relative;padding-top:56.25%;border-radius:16px;overflow:hidden;background:#000;box-shadow:0 12px 34px rgba(15,23,42,.18)}'
            . '.gl-bp-vwrap iframe{position:absolute;inset:0;width:100%;height:100%;border:0}'
            . '.gl-bp-video{width:100%;border-radius:16px;display:block;background:#000}'
            . '.gl-bp-vfx{cursor:pointer}'
            . '.gl-bp-vprev{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block}'
            . '.gl-bp-play{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:rgba(15,23,42,.18)}'
            . '.gl-bp-play span{width:76px;height:76px;border-radius:50%;background:' . $c . ';display:flex;align-items:center;justify-content:center;box-shadow:0 8px 24px rgba(0,0,0,.35);animation:glbppulse 1.8s ease-out infinite}'
            . '.gl-bp-play span::after{content:"";display:block;margin-left:6px;border-style:solid;border-width:14px 0 14px 24px;border-color:transparent transparent transparent #fff}'
            . '.gl-bp-vfx:active .gl-bp-play span{transform:scale(.94)}'
            . '@keyframes glbppulse{0%{box-shadow:0 8px 24px rgba(0,0,0,.35),0 0 0 0 ' . $c . '66}70%{box-shadow:0 8px 24px rgba(0,0,0,.35),0 0 0 22px transparent}100%{box-shadow:0 8px 24px rgba(0,0,0,.35),0 0 0 0 transparent}}'
            . '@media(prefers-reduced-motion:reduce){.gl-bp-play span{animation:none}}'
            . '.gl-bp-rv{display:none}'
            . '.gl-bp-rv.gl-rv-show{display:block;animation:glrvin .7s ease}'
            . '@keyframes glrvin{from{opacity:0;transform:translateY(22px)}to{opacity:1;transform:none}}'
            . '@media(prefers-reduced-motion:reduce){.gl-bp-rv.gl-rv-show{animation:none}}'
            . '.gl-bp-center{text-align:center}'
            . '.gl-bp-center h2{font-size:clamp(23px,5vw,32px);font-weight:800;letter-spacing:-.01em;margin-bottom:18px}'
            . '.gl-bp-note{font-size:13px;color:#94a3b8;margin-top:10px}'
            . '.gl-bp-count{font-size:clamp(32px,8vw,48px);font-weight:800;font-variant-numeric:tabular-nums;color:' . $c . ';margin-top:8px}'
            . '.gl-bp-quote{background:#f8fafc;border-left:4px solid ' . $c . ';border-radius:0 16px 16px 0;padding:24px;font-size:18px;font-style:italic;box-shadow:0 8px 26px rgba(15,23,42,.06)}'
            . '.gl-bp-quote footer{margin-top:12px;font-style:normal;font-size:14px;font-weight:600;color:#64748b}'
            . '.gl-bp-price-card{background:#fff;border:2px solid ' . $c . ';border-radius:20px;padding:34px 26px;text-align:center;box-shadow:0 16px 44px ' . $c . '22;position:relative;overflow:hidden}'
            . '.gl-bp-price-card::before{content:"";position:absolute;top:0;left:0;right:0;height:5px;background:linear-gradient(90deg,' . $c . ',' . $c2 . ')}'
            . '.gl-bp-price-old{font-size:18px;color:#94a3b8;text-decoration:line-through}'
            . '.gl-bp-price{font-size:clamp(36px,8vw,52px);font-weight:800;letter-spacing:-.02em;margin:6px 0 14px}'
            . '.gl-bp-faq-grid{display:flex;flex-direction:column;gap:10px}'
            . '.gl-bp-faq{border:1px solid #e2e8f0;border-radius:14px;padding:18px;background:#fff}'
            . '.gl-bp-faq summary{font-weight:700;cursor:pointer;font-size:16px;list-style:none}'
            . '.gl-bp-faq summary::-webkit-details-marker{display:none}'
            . '.gl-bp-faq summary::after{content:"+";float:right;color:' . $c . ';font-weight:800;font-size:20px;line-height:1}'
            . '.gl-bp-faq[open] summary::after{content:"\2013"}'
            . '.gl-bp-faq div{margin-top:12px;color:#475569}'
            . '.gl-bp-optin{background:#f8fafc;border:1px solid #e2e8f0;border-radius:20px;padding:32px 24px;position:relative;box-shadow:0 12px 34px rgba(15,23,42,.07)}'
            . '.gl-bp-optin-msg{border-radius:10px;padding:12px 14px;font-size:15px;font-weight:600;margin-bottom:12px}'
            . '.gl-bp-optin-msg.ok{background:#ecfdf5;color:#047857}'
            . '.gl-bp-optin-msg.err{background:#fef2f2;color:#b91c1c}'
            . '.gl-bp-form{display:flex;flex-direction:column;gap:12px;max-width:380px;margin:0 auto}'
            . '.gl-bp-form input{padding:14px 16px;border:1px solid #cbd5e1;border-radius:10px;font-size:16px;width:100%}'
            . '.gl-bp-form input:focus{outline:none;border-color:' . $c . ';box-shadow:0 0 0 3px ' . $c . '22}'
            . '.gl-bp-raw-embed{max-width:100%;overflow-x:auto;text-align:left}'
            . '.gl-bp-raw-embed img,.gl-bp-raw-embed iframe{max-width:100%}'
            . '.gl-bp-raw-embed input,.gl-bp-raw-embed textarea,.gl-bp-raw-embed select{max-width:100%}'
            . '.gl-bp-div{border:0;border-top:1px solid #e2e8f0;margin:16px 0}'
            . '.gl-bp-foot{text-align:center;padding:32px 20px 40px;font-size:12px;color:#94a3b8;display:flex;gap:10px;justify-content:center}'
            . '.gl-bp-foot a{color:#64748b;text-decoration:none}'
            . 'body.gl-bp-dark{color:#e2e8f0}'
            . '.gl-bp-dark .gl-bp-card{background:rgba(15,23,42,.82);box-shadow:0 14px 50px rgba(0,0,0,.5)}'
            . '.gl-bp-bgc.gl-bp-dark .gl-bp-card{background:rgba(0,0,0,.24)}'
            . '.gl-bp-bgc:not(.gl-bp-dark) .gl-bp-card{background:rgba(255,255,255,.55)}'
            . '.gl-bp-dark .gl-bp-hero p{color:#94a3b8}'
            . '.gl-bp-dark .gl-bp-quote{background:#1e293b;color:#e2e8f0}'
            . '.gl-bp-dark .gl-bp-quote footer{color:#94a3b8}'
            . '.gl-bp-dark .gl-bp-faq{border-color:#334155;background:#1e293b}'
            . '.gl-bp-dark .gl-bp-faq div{color:#cbd5e1}'
            . '.gl-bp-dark .gl-bp-optin{background:#1e293b;border-color:#334155}'
            . '.gl-bp-dark .gl-bp-form input{background:#0f172a;border:1px solid #475569;color:#e2e8f0}'
            . '.gl-bp-dark .gl-bp-price-card{background:#1e293b;box-shadow:0 16px 44px rgba(0,0,0,.4)}'
            . '.gl-bp-dark .gl-bp-price-old{color:#64748b}'
            . '.gl-bp-dark .gl-bp-div{border-top-color:#334155}'
            . '.gl-bp-dark .gl-bp-foot a{color:#94a3b8}'
            . '.gl-bp-full .gl-bp-s{padding:44px 20px;margin:0 calc(50% - 50vw);width:100vw}'
            . '.gl-bp-full .gl-bp-s>*{max-width:1040px;margin-left:auto;margin-right:auto}'
            . '.gl-bp-full .gl-bp-s:nth-of-type(even){background:rgba(15,23,42,.035)}'
            . '.gl-bp-full.gl-bp-dark .gl-bp-s:nth-of-type(even){background:rgba(255,255,255,.045)}'
            . '.gl-bp-full .gl-bp-hero{margin:0 calc(50% - 50vw);width:100vw;padding:72px 20px 44px}'
            . '.gl-bp-aprep{opacity:0;transform:translateY(18px);transition:opacity .6s ease,transform .6s ease}'
            . '.gl-bp-aprep.gl-in{opacity:1;transform:none}'
            . '@media(prefers-reduced-motion:reduce){.gl-bp-aprep{opacity:1;transform:none;transition:none}}'
            . '@media(min-width:720px){.gl-bp-hero{padding:80px 0 40px}.gl-bp-hero-img{padding:0}'
            . '.gl-bp-split{flex-direction:row;align-items:center;gap:40px}'
            . '.gl-bp-split-m,.gl-bp-split-c{width:50%}'
            . '.gl-bp-split-rev{flex-direction:row-reverse}'
            . '.gl-bp-cards[data-cols="2"]{grid-template-columns:repeat(2,1fr)}'
            . '.gl-bp-cards[data-cols="3"]{grid-template-columns:repeat(3,1fr)}'
            . '.gl-bp-cards[data-cols="4"]{grid-template-columns:repeat(2,1fr)}'
            . '}'
            . '@media(min-width:960px){'
            . '.gl-bp-main{max-width:1040px}'
            . '.gl-bp-card{padding:16px 48px 40px}'
            . '.gl-bp-s{padding:40px 0}'
            . '.gl-bp-hero{padding:96px 0 52px}'
            . '.gl-bp-hero h1{font-size:clamp(38px,4.6vw,56px);max-width:900px;margin-left:auto;margin-right:auto}'
            . '.gl-bp-hero p{font-size:21px;max-width:680px;margin:0 auto 28px}'
            . '.gl-bp-hero-img .gl-bp-hero-in{padding:104px 40px 68px}'
            . '.gl-bp-text{max-width:760px;margin:0 auto;font-size:18px}'
            . '.gl-bp-s>.gl-bp-bullets{max-width:940px;margin:0 auto;display:grid;grid-template-columns:1fr 1fr;gap:14px}'
            . '.gl-bp-s>.gl-bp-bullets li{background:rgba(15,23,42,.04);border:1px solid rgba(15,23,42,.06);border-radius:12px;padding:16px 18px}'
            . '.gl-bp-dark .gl-bp-s>.gl-bp-bullets li{background:rgba(255,255,255,.05);border-color:rgba(255,255,255,.09)}'
            . '.gl-bp-quote{max-width:820px;margin:0 auto;font-size:20px;padding:32px 36px}'
            . '.gl-bp-faq-grid{max-width:940px;margin:0 auto;display:grid;grid-template-columns:1fr 1fr;gap:12px;align-content:start}'
            . '.gl-bp-optin{max-width:560px;margin:0 auto}'
            . '.gl-bp-price-card{max-width:560px;margin:0 auto}'
            . '.gl-bp-img{max-width:900px;margin:0 auto}'
            . '.gl-bp-s>.gl-bp-vwrap{max-width:900px;margin:0 auto}'
            . '.gl-bp-s>.gl-bp-video{max-width:900px;margin:0 auto}'
            . '.gl-bp-split{gap:56px}'
            . '.gl-bp-cards{max-width:1040px;margin:0 auto;gap:22px}'
            . '.gl-bp-cards[data-cols="4"]{grid-template-columns:repeat(4,1fr)}'
            . '.gl-bp-cards-h{max-width:820px;margin-left:auto;margin-right:auto}'
            . '}'
            // --- v2.6: Desktop-Feinschliff (nur CSS, additiv) ---
            . '@media(min-width:960px){'
            . 'body.gl-bp-page:not(.gl-bp-full) .gl-bp-main:not(.gl-bp-card){max-width:920px;padding:0 32px}'
            . 'body.gl-bp-page:not(.gl-bp-full) .gl-bp-center h2{max-width:760px;margin-left:auto;margin-right:auto}'
            . '.gl-bp-hero h1{text-wrap:balance}'
            . '.gl-bp-hero p{text-wrap:balance}'
            . '}'
            . '.gl-bp-full{overflow-x:clip}'
            . '@media(min-width:960px){'
            . '.gl-bp-full .gl-bp-s{padding:56px 24px}'
            . '.gl-bp-full .gl-bp-hero{padding:96px 24px 60px}'
            . '.gl-bp-full .gl-bp-s>*{max-width:1080px}'
            . '}'
            // --- v2.7: DESIGN-OVERHAUL (nur CSS, additiv, gl-bp-* unveraendert) ---
            . 'body.gl-bp-page{font-family:"Inter",-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;letter-spacing:-.011em}'
            . '.gl-bp-hero{position:relative}'
            . '.gl-bp-hero::before{content:"";position:absolute;top:-10%;left:50%;transform:translateX(-50%);width:min(680px,92%);height:340px;background:radial-gradient(closest-side,' . $c . '26,transparent 70%);filter:blur(8px);z-index:0;pointer-events:none}'
            . '.gl-bp-hero>*{position:relative;z-index:1}'
            . '.gl-bp-hero h1{background:linear-gradient(120deg,' . $htxt . ',' . $c . ');-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;padding-bottom:.06em}'
            . '.gl-bp-dark .gl-bp-hero h1{background:linear-gradient(120deg,#fff,' . $c2 . ');-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent}'
            . '.gl-bp-hero-img h1{-webkit-text-fill-color:#fff;background:none}'
            . '.gl-bp-btn{padding:17px 38px;border-radius:14px;letter-spacing:.01em;box-shadow:0 10px 24px ' . $c . '42,0 2px 6px ' . $c . '30}'
            . '.gl-bp-btn:hover{box-shadow:0 16px 34px ' . $c . '55,0 3px 8px ' . $c . '38}'
            . '.gl-bp-quote{border-radius:18px;border-left-width:5px;background:#fff;box-shadow:0 10px 30px rgba(15,23,42,.08),0 1px 3px rgba(15,23,42,.05)}'
            . '.gl-bp-dark .gl-bp-quote{background:#1e293b}'
            . '.gl-bp-price-card{border-radius:24px;box-shadow:0 24px 60px ' . $c . '2e,0 2px 8px rgba(15,23,42,.06)}'
            . '.gl-bp-faq{border-radius:16px;box-shadow:0 4px 14px rgba(15,23,42,.05);transition:box-shadow .2s,transform .2s}'
            . '.gl-bp-faq[open]{box-shadow:0 12px 30px rgba(15,23,42,.1)}'
            . '.gl-bp-simg,.gl-bp-img{border-radius:20px}'
            . '.gl-bp-vwrap{border-radius:20px}'
            . '.gl-bp-check{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;border-radius:50%;background:' . $c . '1f;font-size:14px;line-height:1}'
            . '.gl-bp-full .gl-bp-s:nth-of-type(even){background:' . $c . '0d}'
            . '.gl-bp-full.gl-bp-dark .gl-bp-s:nth-of-type(even){background:rgba(255,255,255,.04)}'
            . '.gl-bp-pre{box-shadow:0 2px 10px ' . $c . '1f}'
            . $this->overrideCss();
    }

    private function js(): string
    {
        $pid = (int)$this->pageId;
        return '<script>(function(){'
            . 'document.querySelectorAll(".gl-bp-count").forEach(function(el){'
            . 'var mode=el.getAttribute("data-gl-cmode")||"fixed",target=0;'
            . 'if(mode==="evergreen"){var dur=parseInt(el.getAttribute("data-gl-dur"),10)||0,'
            . 'key=el.getAttribute("data-gl-key")||"cd";'
            . 'var st=0;try{st=parseInt(localStorage.getItem(key),10)||0;}catch(e){}'
            . 'if(!st){st=Date.now();try{localStorage.setItem(key,String(st));}catch(e){}}'
            . 'target=st+dur*60000;}'
            . 'else{target=(parseInt(el.getAttribute("data-gl-until"),10)||0)*1000;}'
            . 'var redir=el.getAttribute("data-gl-redirect")||"";'
            . 'function t(){var d=target-Date.now();'
            . 'if(d<=0){el.textContent="00:00:00";'
            . 'if(redir){try{location.href=redir;}catch(e){}}'
            . 'else{var sec=el.closest("[data-gl-cd]");if(sec)sec.style.display="none";}return;}'
            . 'var dd=Math.floor(d/864e5),h=Math.floor(d%864e5/36e5),'
            . 'm=Math.floor(d%36e5/6e4),s=Math.floor(d%6e4/1e3);'
            . 'var pad=function(n){return(n<10?"0":"")+n;};'
            . 'el.textContent=(dd>0?dd+"T ":"")+pad(h)+":"+pad(m)+":"+pad(s);'
            . 'setTimeout(t,1000);}t();});'
            . 'var rv=document.querySelector(".gl-bp-rv");'
            . 'if(rv){var rs=parseInt(rv.getAttribute("data-gl-rv"),10)||0,'
            . 'rk=rv.getAttribute("data-gl-rvkey")||"glrv";'
            . 'var rvDone=false;try{rvDone=localStorage.getItem(rk)==="1";}catch(e){}'
            . 'var rvShow=function(){if(rv.classList.contains("gl-rv-show"))return;'
            . 'rv.classList.add("gl-rv-show");try{localStorage.setItem(rk,"1");}catch(e){}};'
            . 'if(rvDone||rs<=0){rvShow();}'
            . 'else{var rvArmed=false;'
            . 'window.glRvStart=function(){if(rvArmed)return;rvArmed=true;setTimeout(rvShow,rs*1000);};'
            . 'document.querySelectorAll(".gl-bp-video").forEach(function(v){'
            . 'v.addEventListener("play",function(){window.glRvStart();},{once:true});});'
            . 'if(!document.querySelector("[data-gl-vfx]")&&!document.querySelector(".gl-bp-video")){window.glRvStart();}'
            . '}}'
            . 'document.querySelectorAll("[data-gl-vfx]").forEach(function(f){'
            . 'function start(){if(f.dataset.glStarted)return;f.dataset.glStarted="1";'
            . 'if(window.glRvStart)window.glRvStart();'
            . 'var s=f.getAttribute("data-gl-vsrc")||"",ty=f.getAttribute("data-gl-vty");'
            . 'if(!s)return;'
            . 'if(ty==="video"){var v=document.createElement("video");v.className="gl-bp-video";'
            . 'v.src=s;v.controls=true;v.autoplay=true;v.playsInline=true;'
            . 'f.replaceWith(v);if(v.play){v.play().catch(function(){});}}'
            . 'else{var i=document.createElement("iframe");i.src=s;'
            . 'i.setAttribute("allow","autoplay; fullscreen; picture-in-picture; encrypted-media");'
            . 'i.setAttribute("allowfullscreen","");i.title="Video";'
            . 'f.innerHTML="";f.appendChild(i);f.classList.remove("gl-bp-vfx");'
            . 'f.removeAttribute("role");f.removeAttribute("tabindex");}}'
            . 'f.addEventListener("click",start,{once:true});'
            . 'f.addEventListener("keydown",function(e){if(e.key==="Enter"||e.key===" "){e.preventDefault();start();}},{once:true});'
            . '});'
            . 'var pid=' . $pid . ';if(pid>0){document.querySelectorAll("[data-gl-cta]").forEach(function(el){'
            . 'el.addEventListener("click",function(){'
            . 'try{navigator.sendBeacon("/api/v1/builder/track/"+pid)}catch(e){}'
            . '},{passive:true})})}'
            . 'if(document.body.classList.contains("gl-bp-animate")&&"IntersectionObserver" in window){'
            . 'var secs=document.querySelectorAll(".gl-bp-main>section,.gl-bp-rv>section");'
            . 'var io=new IntersectionObserver(function(es){es.forEach(function(x){'
            . 'if(x.isIntersecting){x.target.classList.add("gl-in");io.unobserve(x.target)}'
            . '})},{threshold:.12});'
            . 'secs.forEach(function(s,ix){s.classList.add("gl-bp-aprep");'
            . 's.style.transitionDelay=Math.min(ix*60,240)+"ms";io.observe(s)});}'
            . 'var q=new URLSearchParams(location.search).get("optin");'
            . 'if(q==="ok"||q==="err"){document.querySelectorAll("[data-gl-optin]").forEach(function(box){'
            . 'var msg=box.querySelector("[data-gl-optin-msg]"),form=box.querySelector("form");'
            . 'if(!msg)return;msg.style.display="block";'
            . 'if(q==="ok"){msg.className="gl-bp-optin-msg ok";'
            . 'msg.textContent="\u2705 Du bist eingetragen! Schau in dein E-Mail-Postfach.";'
            . 'if(form)form.style.display="none";}'
            . 'else{msg.className="gl-bp-optin-msg err";'
            . 'msg.textContent="Bitte gib eine g\u00fcltige E-Mail-Adresse ein.";}'
            . '})}'
            . '})();</script>';
    }
}
