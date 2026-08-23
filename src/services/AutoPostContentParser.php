<?php
/**
 * glulando.de - AutoPostContentParser v1.2
 *
 * Zerlegt die KI-Rohantwort eines Auto-Posts in Content + Steuer-Felder
 * (THEMA, KURS_ID, AFFILIATE_ID, POLL, CHALLENGE) und faehrt die
 * Schutzschichten: Themen-Ledger, Werbekennzeichnung, Quality-Filter,
 * Duplikat-Guard. Ausgelagert aus CommunityAutoPostController v9.7.
 *
 * v1.2: Fester CTA-Text pro Produkt. Wenn product_catalog.cta_label gesetzt
 *       ist, gewinnt dieser IMMER gegen das von der KI erfundene Label ->
 *       einheitlicher Button-Text ueber alle Posts hinweg.
 * v1.1: Platzhalter-Guard fuer das Affiliate-Button-Label. Die KI hat den
 *       Prompt-Platzhalter ("KurzLabel", "Label", "CTA", ...) teils woertlich
 *       uebernommen -> stand als Button-Text im Feed. Solche Labels werden
 *       jetzt verworfen; das Frontend nutzt dann seinen Default-CTA.
 *
 * Gibt null zurueck, wenn der Post verworfen werden soll.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class AutoPostContentParser
{
    /** Woertlich uebernommene Prompt-Platzhalter (normalisiert, ohne Sonderzeichen) */
    private const LABEL_PLACEHOLDERS = [
        'kurzlabel', 'label', 'button', 'buttonlabel', 'buttontext',
        'cta', 'ctatext', 'ctalabel', 'platzhalter', 'beispiel',
        'deinlabel', 'produktname', 'name', 'xyz', 'abc', 'text',
    ];

    public static function parse(int $wid, string $text, ?array $author, bool $strict = false): ?array
    {
        $text = trim($text);
        if ($text === '') return null;

        // v9.6: THEMA-Zeile zuerst rausziehen (darf nie im Post landen).
        $ex        = PostVarietyGuard::extractTopic($text);
        $topicSlug = (string)$ex['slug'];
        $text      = trim((string)$ex['text']);
        if ($text === '') return null;

        // v9.6: Themen-Ledger - belegtes Thema wird im automatischen Pfad
        // sofort verworfen (kein Aehnlichkeits-Raten noetig).
        if ($strict && $topicSlug !== '' && PostVarietyGuard::isTopicBlocked($wid, $topicSlug)) {
            error_log("[AutoPost] Thema belegt, verworfen wid={$wid} slug={$topicSlug}");
            return null;
        }

        $courseId = null; $affiliateId = null; $affiliateBtnLabel = null;
        $poll = null; $isChall = false;

        if (preg_match('/KURS_ID:(\d+)/i', $text, $m)) {
            $courseId = (int)$m[1] ?: null;
            $text = trim(preg_replace('/\n?KURS_ID:\d+/i', '', $text));
        }
        if (preg_match('/AFFILIATE_ID:(\d+)(?:\s*\|\s*BUTTON:\s*([^\r\n|]+))?/i', $text, $m)) {
            $affiliateId = (int)$m[1] ?: null;
            if (!empty($m[2])) {
                $affiliateBtnLabel = self::cleanButtonLabel($m[2]);
            }
            $text = trim(preg_replace('/\n?AFFILIATE_ID:\d+(?:\s*\|\s*BUTTON:[^\r\n|]+)?/i', '', $text));
        }

        // v1.2: Vom Admin gesetzter fester CTA-Text schlaegt das KI-Label.
        if ($affiliateId) {
            $fixed = self::fixedCtaLabel($wid, $affiliateId);
            if ($fixed !== null) $affiliateBtnLabel = $fixed;
        }

        if (preg_match('/POLL:(.+)/i', $text, $m)) {
            $raw = trim($m[1]);
            if ($raw !== '0' && strpos($raw, '|') !== false) {
                $parts = array_map('trim', explode('|', $raw));
                $q = array_shift($parts);
                $opts = array_slice(array_filter($parts), 0, 4);
                if ($q && count($opts) >= 2) $poll = ['question' => $q, 'options' => array_values($opts), 'votes' => []];
            }
            $text = trim(preg_replace('/\n?POLL:.+/i', '', $text));
        }
        if (preg_match('/CHALLENGE:(\d)/i', $text, $m)) {
            $isChall = ((int)$m[1] === 1);
            $text = trim(preg_replace('/\n?CHALLENGE:\d/i', '', $text));
        }

        // v8.9: AdvertLabelEnforcer v1.3 verlinkt genannte aber unverlinkte
        // echte Resource-Titel automatisch nach.
        $text = AdvertLabelEnforcer::enforce($text, 'de', $wid);

        // v8.7: Quality-Filter als letzte Schicht vor Insert.
        if (!AiPostQualityFilter::passes($text, 'CommunityAutoPost')) return null;

        // v9.5: Heuristik-Fallback (Hook-Aehnlichkeit + Wortprofil).
        if ($strict && PostVarietyGuard::isDuplicate($wid, $text)) {
            error_log("[AutoPost] Duplikat verworfen wid={$wid}");
            return null;
        }

        return [
            'content'                => $text,
            'course_id'              => $courseId,
            'affiliate_id'           => $affiliateId,
            'affiliate_button_label' => $affiliateBtnLabel,
            'poll'                   => $poll,
            'is_challenge'           => $isChall,
            'author'                 => $author,
            'topic_slug'             => $topicSlug,
        ];
    }

    /**
     * v1.2: Liefert den vom Admin fest hinterlegten CTA-Text des Produkts
     * (product_catalog.cta_label) oder null. Best-effort — ein DB-Fehler
     * darf den Post nie verhindern.
     */
    private static function fixedCtaLabel(int $wid, int $productId): ?string
    {
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT cta_label FROM product_catalog
                 WHERE id = ? AND webapp_id = ? AND category = 'affiliate' LIMIT 1",
                [$productId, $wid]
            );
        } catch (\Throwable $e) {
            error_log('[AutoPost] cta_label lookup failed: ' . $e->getMessage());
            return null;
        }
        if (!$row) return null;
        $lbl = trim((string)($row->cta_label ?? ''));
        return $lbl !== '' ? mb_substr($lbl, 0, 30) : null;
    }

    /**
     * v1.1: Bereinigt das KI-Button-Label. Gibt null zurueck, wenn das Label
     * leer, zu kurz oder ein woertlich uebernommener Prompt-Platzhalter ist.
     * null => Frontend nutzt seinen Default-CTA.
     */
    private static function cleanButtonLabel(string $raw): ?string
    {
        $lbl = trim($raw);
        // Umschliessende Anfuehrungszeichen / eckige Klammern entfernen
        $lbl = trim($lbl, " \t\"'`[]<>");
        if ($lbl === '' || $lbl === '0') return null;

        $norm = mb_strtolower($lbl, 'UTF-8');
        $norm = preg_replace('/[^a-z0-9]+/u', '', $norm) ?? '';
        if ($norm === '' || mb_strlen($lbl) < 3) return null;
        if (in_array($norm, self::LABEL_PLACEHOLDERS, true)) return null;

        return mb_substr($lbl, 0, 30);
    }
}
