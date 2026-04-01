<?php
/**
 * glulando.de — SeoService v1.0
 * Generates SEO meta tags, OG, Twitter Cards, Schema.org JSON-LD
 * for Landing Pages, Webinar Pages, and Funnel Pages.
 */
namespace Glulando\Services;

class SeoService
{
    /**
     * Generate full <head> meta block for a landing page
     */
    public static function landingPageMeta(object $page, string $baseUrl): string
    {
        $title = htmlspecialchars($page->meta_title ?: $page->title ?: 'Willkommen', ENT_QUOTES);
        $desc  = htmlspecialchars(self::getDescription($page), ENT_QUOTES);
        $img   = htmlspecialchars($page->og_image_url ?: self::extractFirstImage($page->body_html ?? ''), ENT_QUOTES);
        $url   = htmlspecialchars($baseUrl . '/p/' . $page->slug, ENT_QUOTES);
        $color = htmlspecialchars($page->primary_color ?: '#1E40AF', ENT_QUOTES);

        $meta  = "<title>{$title}</title>\n";
        $meta .= "<meta name=\"description\" content=\"{$desc}\">\n";
        $meta .= "<meta name=\"theme-color\" content=\"{$color}\">\n";
        $meta .= "<link rel=\"canonical\" href=\"{$url}\">\n";
        // OG
        $meta .= "<meta property=\"og:type\" content=\"website\">\n";
        $meta .= "<meta property=\"og:title\" content=\"{$title}\">\n";
        $meta .= "<meta property=\"og:description\" content=\"{$desc}\">\n";
        $meta .= "<meta property=\"og:url\" content=\"{$url}\">\n";
        if ($img) $meta .= "<meta property=\"og:image\" content=\"{$img}\">\n";
        $meta .= "<meta property=\"og:locale\" content=\"de_DE\">\n";
        // Twitter
        $meta .= "<meta name=\"twitter:card\" content=\"summary_large_image\">\n";
        $meta .= "<meta name=\"twitter:title\" content=\"{$title}\">\n";
        $meta .= "<meta name=\"twitter:description\" content=\"{$desc}\">\n";
        if ($img) $meta .= "<meta name=\"twitter:image\" content=\"{$img}\">\n";
        // Schema.org
        $meta .= self::schemaWebPage($title, strip_tags($desc), $url, $img);
        return $meta;
    }

    /**
     * Generate OG/Twitter meta for webinar landing pages
     */
    public static function webinarMeta(object $webinar, array $cfg, string $baseUrl): string
    {
        $title = htmlspecialchars($cfg['headline'] ?? $webinar->title ?? 'Webinar', ENT_QUOTES);
        $desc  = htmlspecialchars($cfg['subheadline'] ?? self::truncate(strip_tags($webinar->title ?? ''), 160), ENT_QUOTES);
        $img   = htmlspecialchars($webinar->thumbnail_url ?? '', ENT_QUOTES);
        $url   = htmlspecialchars($baseUrl . '/w/' . $webinar->slug, ENT_QUOTES);
        $host  = htmlspecialchars($cfg['host_name'] ?? '', ENT_QUOTES);

        $meta  = "<meta property=\"og:type\" content=\"website\">\n";
        $meta .= "<meta property=\"og:title\" content=\"{$title}\">\n";
        $meta .= "<meta property=\"og:description\" content=\"{$desc}\">\n";
        $meta .= "<meta property=\"og:url\" content=\"{$url}\">\n";
        if ($img) $meta .= "<meta property=\"og:image\" content=\"{$img}\">\n";
        $meta .= "<meta property=\"og:locale\" content=\"de_DE\">\n";
        $meta .= "<meta name=\"twitter:card\" content=\"summary_large_image\">\n";
        $meta .= "<meta name=\"twitter:title\" content=\"{$title}\">\n";
        $meta .= "<meta name=\"twitter:description\" content=\"{$desc}\">\n";
        if ($img) $meta .= "<meta name=\"twitter:image\" content=\"{$img}\">\n";
        $meta .= "<link rel=\"canonical\" href=\"{$url}\">\n";
        // Schema.org Event
        $meta .= self::schemaEvent($title, strip_tags($desc), $url, $img, $host);
        return $meta;
    }

    // ── Helpers ──────────────────────────────────────

    private static function getDescription(object $page): string
    {
        if (!empty($page->meta_description)) return $page->meta_description;
        if (!empty($page->subheadline))      return self::truncate($page->subheadline, 160);
        if (!empty($page->headline))         return self::truncate($page->headline, 160);
        $text = strip_tags($page->body_html ?? '');
        return self::truncate($text, 160);
    }

    private static function extractFirstImage(string $html): string
    {
        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $html, $m)) {
            return $m[1];
        }
        return '';
    }

    private static function truncate(string $text, int $len): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));
        if (mb_strlen($text) <= $len) return $text;
        return mb_substr($text, 0, $len - 3) . '...';
    }

    private static function schemaWebPage(string $title, string $desc, string $url, string $img): string
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => 'WebPage',
            'name'     => $title,
            'url'      => $url,
        ];
        if ($desc) $schema['description'] = $desc;
        if ($img)  $schema['image'] = $img;
        return '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
    }

    private static function schemaEvent(string $title, string $desc, string $url, string $img, string $host): string
    {
        $schema = [
            '@context'    => 'https://schema.org',
            '@type'       => 'Event',
            'name'        => $title,
            'url'         => $url,
            'eventAttendanceMode' => 'https://schema.org/OnlineEventAttendanceMode',
            'eventStatus' => 'https://schema.org/EventScheduled',
        ];
        if ($desc) $schema['description'] = $desc;
        if ($img)  $schema['image'] = $img;
        if ($host) $schema['organizer'] = ['@type' => 'Person', 'name' => $host];
        $schema['location'] = ['@type' => 'VirtualLocation', 'url' => $url];
        $schema['offers'] = ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock'];
        return '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
    }
}
