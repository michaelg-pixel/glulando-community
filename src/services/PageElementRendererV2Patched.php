<?php
/**
 * glulando.de — PageElementRendererV2 Patched v2.0
 * v2.0: + webinar_embed, webinar_optin → WebinarPlayerRenderer
 * v1.0: progress_bar → ProgressBarRendererV2
 */
namespace Glulando\Services;

class PageElementRendererV2Patched
{
    public static function render(array $el, string $primary = '#8b5cf6'): ?string
    {
        $t = $el['type'] ?? '';
        $c = $el['content'] ?? [];
        $s = $el['styles'] ?? [];

        // Intercept progress_bar
        if ($t === 'progress_bar') {
            return ProgressBarRendererV2::render($c);
        }

        // Webinar-Player auf Live-Seiten
        if ($t === 'webinar_embed') {
            return WebinarPlayerRenderer::renderEmbed($c, $s);
        }

        // Webinar-Anmeldung auf Live-Seiten
        if ($t === 'webinar_optin') {
            return WebinarPlayerRenderer::renderOptin($c, $s);
        }

        // Everything else → original renderer
        return PageElementRendererV2::render($el, $primary);
    }
}
