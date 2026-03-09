<?php
/**
 * glulando.de — Intent Service v1.0
 * Erkennt Member-Intents aus Chat-Nachrichten
 * Liefert strukturierte Action-Daten an ActionExecutorService
 */

namespace Glulando\Services;

class IntentService
{
    /**
     * Alle bekannten Intents mit Keywords und Konfiguration
     */
    private const INTENTS = [
        'generate_image' => [
            'keywords'    => ['bild erstellen', 'bild generieren', 'erstell ein bild', 'generiere ein bild', 'thumbnail', 'hero-bild', 'cover-bild', 'profilbild'],
            'min_credits' => 1,
            'action'      => 'image',
            'confirm'     => true,
        ],
        'generate_instagram' => [
            'keywords'    => ['instagram post', 'insta post', 'social media post', 'instagram-post'],
            'min_credits' => 1,
            'action'      => 'social_post',
            'confirm'     => true,
        ],
        'generate_email' => [
            'keywords'    => ['email schreiben', 'e-mail erstellen', 'newsletter', 'email-sequenz', 'marketing-email', 'email entwurf'],
            'min_credits' => 1,
            'action'      => 'email',
            'confirm'     => true,
        ],
        'generate_blog' => [
            'keywords'    => ['blog erstellen', 'blog-outline', 'blogartikel', 'blog post', 'artikel schreiben'],
            'min_credits' => 2,
            'action'      => 'blog',
            'confirm'     => true,
        ],
        'generate_content_plan' => [
            'keywords'    => ['content-plan', 'content plan', 'wochenplan', 'redaktionsplan', 'posting-plan'],
            'min_credits' => 2,
            'action'      => 'content_plan',
            'confirm'     => true,
        ],
        'generate_landing_page' => [
            'keywords'    => ['landing page', 'salespage', 'verkaufsseite', 'opt-in seite', 'landingpage'],
            'min_credits' => 3,
            'action'      => 'landing_page',
            'confirm'     => true,
        ],
        'generate_vsl' => [
            'keywords'    => ['vsl erstellen', 'video sales letter', 'verkaufsvideo'],
            'min_credits' => 2,
            'action'      => 'vsl',
            'confirm'     => true,
        ],
        'generate_webinar' => [
            'keywords'    => ['webinar erstellen', 'webinar-skript', 'webinar generieren'],
            'min_credits' => 2,
            'action'      => 'webinar',
            'confirm'     => true,
        ],
        'generate_course_outline' => [
            'keywords'    => ['kurs erstellen', 'kurs-outline', 'videokurs planen', 'kursstruktur'],
            'min_credits' => 1,
            'action'      => 'course',
            'confirm'     => true,
        ],
        'business_analysis' => [
            'keywords'    => ['business analysieren', 'business-analyse', 'swot', 'geschäftsmodell', 'analysiere mein business'],
            'min_credits' => 1,
            'action'      => 'analysis',
            'confirm'     => false,
        ],
    ];

    /**
     * Erkennt Intent aus User-Nachricht
     * @return array|null ['intent' => string, 'config' => array, 'confidence' => float]
     */
    public static function detect(string $message): ?array
    {
        $msg = mb_strtolower(trim($message));

        // Exakte Keyword-Matches
        foreach (self::INTENTS as $intentKey => $config) {
            foreach ($config['keywords'] as $kw) {
                if (str_contains($msg, $kw)) {
                    return [
                        'intent'     => $intentKey,
                        'action'     => $config['action'],
                        'config'     => $config,
                        'confidence' => 0.9,
                        'keyword'    => $kw,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Prüft ob User genug Credits hat
     */
    public static function canExecute(string $intentKey, int $balance): bool
    {
        $config = self::INTENTS[$intentKey] ?? null;
        return $config && $balance >= $config['min_credits'];
    }

    /**
     * Gibt Credit-Kosten zurück
     */
    public static function getCreditCost(string $intentKey): int
    {
        return self::INTENTS[$intentKey]['min_credits'] ?? 0;
    }

    /**
     * Gibt alle verfügbaren Intents zurück (für System-Prompt)
     */
    public static function getCapabilitiesPrompt(): string
    {
        $lines = ["AKTIONS-FAEHIGKEITEN (du kannst diese Dinge WIRKLICH ausfuehren):"];
        $lines[] = "";

        $actionLabels = [
            'image'        => '🖼 Bild generieren',
            'social_post'  => '📸 Social Media Post',
            'email'        => '📧 E-Mail/Newsletter',
            'blog'         => '📝 Blog-Artikel',
            'content_plan' => '📅 Content-Plan',
            'landing_page' => '🌐 Landing Page',
            'vsl'          => '🎬 Video Sales Letter',
            'webinar'      => '🎤 Webinar-Skript',
            'course'       => '📚 Kurs-Outline',
            'analysis'     => '🎯 Business-Analyse',
        ];

        foreach (self::INTENTS as $key => $config) {
            $label = $actionLabels[$config['action']] ?? $config['action'];
            $cost = $config['min_credits'];
            $lines[] = "- {$label} ({$cost} Credits)";
        }

        $lines[] = "";
        $lines[] = "WICHTIG:";
        $lines[] = "- Wenn der User eine dieser Aktionen anfordert, fuehre sie AUS.";
        $lines[] = "- Nenne VORHER die Credit-Kosten und frage ob du fortfahren sollst.";
        $lines[] = "- Nach Bestaetigung: Setze [ACTION:typ] Tag am Ende deiner Antwort.";
        $lines[] = "- Beispiel: [ACTION:generate_instagram]{\"topic\":\"Fitness-Tipps\",\"style\":\"motivational\"}[/ACTION]";
        $lines[] = "- Wenn Credits nicht reichen: erklaere freundlich und biete guenstigere Alternative an.";

        return implode("\n", $lines);
    }
}
