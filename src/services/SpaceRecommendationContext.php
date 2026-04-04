<?php
/**
 * glulando.de — SpaceRecommendationContext v1.0
 * Injiziert Wissen ueber Premium-Spaces in den Agent-Systemprompt.
 * Der Agent erkennt dynamisch ob ein Paid Space zum Gespraech passt
 * und empfiehlt ihn natuerlich — Coach-Style, nicht pushy.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceRecommendationContext
{
    public static function forAgent(int $webappId, ?int $userId = null): string
    {
        $db = Database::getInstance();

        // Alle aktiven Premium-Spaces laden
        $spaces = $db->query(
            "SELECT s.id, s.name, s.description, s.teaser_text, s.teaser_benefits,
                    s.access_type, s.price_eur, s.price_interval, s.credit_cost, s.credit_interval,
                    (SELECT COUNT(*) FROM community_space_members WHERE space_id = s.id AND payment_status = 'active') as member_count,
                    (SELECT COUNT(*) FROM posts WHERE space_id = s.id) as post_count,
                    (SELECT COUNT(*) FROM posts WHERE space_id = s.id AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)) as recent_posts
             FROM community_spaces s
             WHERE s.webapp_id = ? AND s.status = 'active' AND s.is_archived = 0
               AND s.access_type IN ('paid','credits')
             ORDER BY s.sort_order ASC",
            [$webappId]
        );

        if (empty($spaces)) return '';

        // Member-Zugang pruefen
        $memberSpaceIds = [];
        if ($userId) {
            $memberships = $db->query(
                "SELECT space_id FROM community_space_members WHERE user_id = ? AND payment_status = 'active'",
                [$userId]
            );
            $memberSpaceIds = array_map(fn($m) => (int)$m->space_id, $memberships);
        }

        $block = "\n\n## Premium Spaces (exklusive Themenkanaele)\n\n";
        $block .= "Diese Community bietet exklusive Spaces mit vertieftem Wissen.\n";
        $block .= "Du KENNST diese Spaces und weisst was drin steckt.\n\n";

        $available = [];
        $alreadyJoined = [];

        foreach ($spaces as $s) {
            $benefits = $s->teaser_benefits ? json_decode($s->teaser_benefits, true) : [];
            $isJoined = in_array((int)$s->id, $memberSpaceIds);
            $priceLabel = self::priceLabel($s);
            $desc = $s->teaser_text ?: $s->description ?: '';

            $line = "- **\"{$s->name}\"** ({$priceLabel})";
            if ($desc) $line .= " — " . mb_substr($desc, 0, 120);
            if (!empty($benefits)) $line .= " | Vorteile: " . implode(', ', array_slice($benefits, 0, 3));
            if ($s->member_count > 0) $line .= " [{$s->member_count} Mitglieder]";
            if ($s->recent_posts > 0) $line .= " [{$s->recent_posts} neue Posts diese Woche]";

            if ($isJoined) {
                $alreadyJoined[] = $line . " ✓ Member ist bereits dabei";
            } else {
                $available[] = $line;
            }
        }

        if (!empty($available)) {
            $block .= "**Noch nicht freigeschaltet:**\n" . implode("\n", $available) . "\n";
        }
        if (!empty($alreadyJoined)) {
            $block .= "\n**Member hat bereits Zugang:**\n" . implode("\n", $alreadyJoined) . "\n";
        }

        $block .= self::getRecommendationRules();

        return $block;
    }

    private static function getRecommendationRules(): string
    {
        return "\n\n### Wann einen Space empfehlen?\n\n"
        . "**DYNAMISCHE ERKENNUNG** — Empfiehl einen Space wenn:\n"
        . "- Das Gespraechsthema DIREKT zum Space passt (Name/Beschreibung matcht)\n"
        . "- Der Member ein Problem beschreibt, das im Space behandelt wird\n"
        . "- Der Member nach vertieftem Wissen/Austausch fragt\n"
        . "- Der Member sich einsam fuehlt → Community-Aspekt betonen\n"
        . "- Der Member steckt fest → \"Im Space XY tauschen sich Leute darueber aus\"\n\n"

        . "**WIE empfehlen:**\n"
        . "- Natuerlich im Gespraech erwaehnen, NICHT als Werbung\n"
        . "- Erst den Tipp/die Antwort geben, DANN den Space erwaehnen\n"
        . "- Beispiel: \"Gute Frage! Mein Tipp: [...]. Uebrigens, im Space 'XY' tauschen sich "
        . "gerade {N} Mitglieder genau darueber aus — da bekommst du [Vorteil]. "
        . "Schau mal rein: /spaces/{id}/preview\"\n"
        . "- Link IMMER als /spaces/{ID}/preview (fuehrt zur Teaser-Seite mit Checkout)\n"
        . "- Max 1 Space-Empfehlung pro Gespraech\n"
        . "- Nie den gleichen Space zweimal erwaehnen\n"
        . "- Wenn Member bereits dabei ist → \"Du bist ja schon im Space 'XY', da gibts gerade "
        . "spannende Diskussionen dazu!\"\n\n"

        . "**NICHT empfehlen wenn:**\n"
        . "- Member hat gerade ein emotionales Problem → Erst zuhoeren\n"
        . "- Kein Space passt thematisch → Nichts erzwingen\n"
        . "- Member hat schon alle Spaces → Nicht erwaehnen\n"
        . "- Member hat gerade abgelehnt → Respektieren\n";
    }

    private static function priceLabel(object $s): string
    {
        if ($s->access_type === 'paid') {
            $iv = match ($s->price_interval) {
                'monthly' => '/Monat', 'yearly' => '/Jahr', default => 'einmalig'
            };
            return number_format((float)$s->price_eur, 2, ',', '.') . " EUR " . $iv;
        }
        if ($s->access_type === 'credits') {
            $iv = $s->credit_interval === 'monthly' ? '/Monat' : 'einmalig';
            return "{$s->credit_cost} Credits {$iv}";
        }
        return '';
    }
}
