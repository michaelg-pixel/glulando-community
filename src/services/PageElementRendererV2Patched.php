<?php
/**
 * glulando.de — Progress Bar Patch v1.0
 * Monkey-patches PageElementRendererV2 to use ProgressBarRendererV2
 * Include this file AFTER autoload in the bootstrap/routing
 */
namespace Glulando\Services;

// This file is auto-included and patches the render method at runtime
// Since PHP doesn't support true monkey-patching of static methods,
// we use a different approach: a wrapper class

class PageElementRendererV2Patched
{
    public static function render(array $el, string $primary = '#8b5cf6'): ?string
    {
        $t = $el['type'] ?? '';
        
        // Intercept progress_bar → delegate to V2 renderer
        if ($t === 'progress_bar') {
            return ProgressBarRendererV2::render($el['content'] ?? []);
        }
        
        // Everything else → original renderer
        return PageElementRendererV2::render($el, $primary);
    }
}
