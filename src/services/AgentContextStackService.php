<?php
/**
 * glulando.de — Agent Context Stack Service v1.0
 * Erweitert SessionContextService um Feature-Kontext-Stack.
 * Merkt sich die letzten 5 Feature-Kontexte (Video-Position, Editor-State etc).
 * Wird bei jedem Route-Wechsel im SPA aktualisiert.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AgentContextStackService
{
    private Database $db;
    private SessionContextService $session;
    private const MAX_STACK = 5;
    private const STACK_KEY_PREFIX = 'feature_stack_';
    private const TTL = 7200; // 2h

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->session = new SessionContextService();
    }

    /**
     * Feature-Kontext pushen (FIFO, max 5).
     */
    public function pushFeatureContext(int $userId, int $wid, array $context): void
    {
        // Pflichtfelder
        if (empty($context['route'])) return;

        $context['pushed_at'] = date('Y-m-d H:i:s');

        // Aktuellen Stack laden
        $stack = $this->getStack($userId, $wid);

        // Duplikat-Check: gleiche Route nicht doppelt pushen
        if (!empty($stack) && ($stack[0]['route'] ?? '') === $context['route']) {
            // Nur updaten (z.B. Video-Position)
            $stack[0] = array_merge($stack[0], $context);
        } else {
            array_unshift($stack, $context);
        }

        // Max 5
        $stack = array_slice($stack, 0, self::MAX_STACK);

        $this->session->set($userId, $wid, 'feature_context_stack', $stack, self::TTL);
    }

    /**
     * Stack lesen.
     */
    public function getStack(int $userId, int $wid): array
    {
        return $this->session->get($userId, $wid, 'feature_context_stack') ?? [];
    }

    /**
     * Stack als Prompt-Block formatieren.
     */
    public function getPromptBlock(int $userId, int $wid): string
    {
        $stack = $this->getStack($userId, $wid);
        if (empty($stack)) return '';

        $lines = ["FEATURE-KONTEXT (wo der User war/ist):"];

        foreach ($stack as $i => $ctx) {
            $label = $i === 0 ? 'AKTUELL' : 'Davor';
            $line = "- [{$label}] {$ctx['route']}";

            if (isset($ctx['title'])) $line .= " — \"{$ctx['title']}\"";
            if (isset($ctx['video_second'])) $line .= " (Video bei " . gmdate('i:s', $ctx['video_second']) . ")";
            if (isset($ctx['editor_section'])) $line .= " (Editor: {$ctx['editor_section']} Sections)";
            if (isset($ctx['search_query'])) $line .= " (Suche: \"{$ctx['search_query']}\")";

            $lines[] = $line;
        }

        return implode("\n", $lines);
    }

    /**
     * Spezifischen Kontext-Typ aus Stack holen.
     * z.B. letzten Video-Kontext finden.
     */
    public function findContext(int $userId, int $wid, string $routePattern): ?array
    {
        $stack = $this->getStack($userId, $wid);
        foreach ($stack as $ctx) {
            if (isset($ctx['route']) && str_contains($ctx['route'], $routePattern)) {
                return $ctx;
            }
        }
        return null;
    }

    /**
     * Video-Position updaten (haeufiger Spezialfall).
     */
    public function updateVideoPosition(int $userId, int $wid, int $videoId, int $second, string $lessonTitle = ''): void
    {
        $this->pushFeatureContext($userId, $wid, [
            'route'        => "/courses/video/{$videoId}",
            'title'        => $lessonTitle,
            'video_id'     => $videoId,
            'video_second' => $second,
            'type'         => 'video',
        ]);
    }

    /**
     * Editor-State updaten.
     */
    public function updateEditorState(int $userId, int $wid, int $pageId, int $sectionCount, string $pageTitle = ''): void
    {
        $this->pushFeatureContext($userId, $wid, [
            'route'          => "/editor/page/{$pageId}",
            'title'          => $pageTitle,
            'page_id'        => $pageId,
            'editor_section' => $sectionCount,
            'type'           => 'editor',
        ]);
    }
}
