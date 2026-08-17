<?php
/**
 * glulando — ReferralGiftService v1.3
 *
 * v1.3 17.08.2026: SELLABLE-GUARD fuer den Typ "preview". Ein Anfuetter-
 *      Geschenk funktioniert nur, wenn hinter den gesperrten Lektionen auch
 *      etwas zu KAUFEN ist. Hat ein Kurs weder Preis noch DS24-Produkt-ID,
 *      sieht der Geworbene ein Schloss ohne Ausweg — Frust statt Kaufimpuls.
 *      Solche Kurse bieten jetzt keine "preview"-Option mehr an (weder im
 *      Admin-Pool noch beim Aufloesen). Der Vollzugang bleibt unberuehrt.
 *      Bereits gespeicherte preview-Refs fallen dadurch still aus dem Pool.
 * v1.2 15.08.2026: Anzahl der Gratis-Lektionen nicht mehr im Member-Text.
 * v1.1 15.08.2026: + Geschenk-Typ "preview" (Anfuettern).
 * v1.0: Admin-Pool (Kurse / PDF-Resources), Whitelist + Resolver.
 *
 * Zweiseitige Belohnung (Double-Sided Incentive), Baustein 1:
 * Der Admin gibt einen POOL an Geschenken frei. Der Werber darf EINES davon
 * fuer seine Einladung waehlen. Der Geworbene bekommt genau dieses.
 *
 * WICHTIG (Sicherheit): Jede Ref kommt potenziell aus einer URL
 * (/ref/{code}?g=course_12). Deshalb wird NIE ein Ref uebernommen, ohne
 * ihn gegen den freigegebenen Pool DIESER webapp zu pruefen. resolve()
 * filtert zusaetzlich nach webapp_id — Cross-Tenant-Zugriff unmoeglich.
 *
 * Punktesystem des Werbers bleibt unberuehrt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ReferralGiftService
{
    /** Max. Anzahl Geschenke im Admin-Pool (UI-Uebersichtlichkeit). */
    public const MAX_POOL = 5;

    /** Format: course_12 / preview_12 / pdf_7 — passt in VARCHAR(40). */
    public static function isValidRef(string $ref): bool
    {
        return (bool) preg_match('/^(course|preview|pdf)_[1-9][0-9]{0,8}$/', $ref);
    }

    /**
     * Kann dieser Kurs ueberhaupt gekauft werden?
     * Ohne Preis UND ohne DS24-Produkt fuehrt das Schloss ins Leere —
     * dann ergibt ein "Einblick"-Geschenk keinen Sinn.
     */
    private static function isSellable($course): bool
    {
        $price = isset($course->price) ? (float) $course->price : 0.0;
        $ds24  = trim((string) ($course->digistore_product_id ?? ''));
        return ($price > 0) || ($ds24 !== '');
    }

    /**
     * Alles, was der Admin freigeben KANN (Auswahlliste im Admin-UI).
     * Kurse erscheinen doppelt, wenn sie Vorschau-Lektionen haben UND
     * verkaeuflich sind: einmal als Vollzugang, einmal als "Gratis-Einblick".
     */
    public static function availableOptions(int $webappId): array
    {
        if ($webappId <= 0) return [];
        $db  = Database::getInstance();
        $out = [];

        try {
            $courses = $db->query(
                "SELECT c.id, c.title, c.price, c.thumbnail_url, c.digistore_product_id,
                        (SELECT COUNT(*) FROM course_videos v
                          WHERE v.course_id = c.id AND v.is_free_preview = 1
                            AND v.video_url IS NOT NULL AND v.video_url <> '') AS preview_count
                 FROM courses c
                 WHERE c.webapp_id = ? AND c.status = 'published'
                 ORDER BY c.sort_order ASC, c.id DESC LIMIT 50",
                [$webappId]
            );
            foreach ($courses as $c) {
                $out[] = [
                    'ref'       => 'course_' . (int) $c->id,
                    'type'      => 'course',
                    'title'     => $c->title,
                    'value_eur' => ($c->price !== null) ? (float) $c->price : null,
                    'image'     => $c->thumbnail_url,
                    'icon'      => "\u{1F393}",
                ];
                $pc = (int) ($c->preview_count ?? 0);
                if ($pc > 0 && self::isSellable($c)) {
                    $out[] = [
                        'ref'           => 'preview_' . (int) $c->id,
                        'type'          => 'preview',
                        'title'         => $c->title,
                        'value_eur'     => ($c->price !== null) ? (float) $c->price : null,
                        'image'         => $c->thumbnail_url,
                        'icon'          => "\u{1F440}",
                        'preview_count' => $pc,
                    ];
                }
            }
        } catch (\Throwable $e) {
            error_log('[ReferralGift] courses list failed: ' . $e->getMessage());
        }

        try {
            $pdfs = $db->query(
                "SELECT id, title, icon, thumbnail_url
                 FROM pdf_resources
                 WHERE webapp_id = ? AND status = 'active'
                 ORDER BY id DESC LIMIT 50",
                [$webappId]
            );
            foreach ($pdfs as $r) {
                $out[] = [
                    'ref'       => 'pdf_' . (int) $r->id,
                    'type'      => 'pdf',
                    'title'     => $r->title,
                    'value_eur' => null,
                    'image'     => $r->thumbnail_url,
                    'icon'      => $r->icon ?: "\u{1F4C4}",
                ];
            }
        } catch (\Throwable $e) {
            error_log('[ReferralGift] pdf list failed: ' . $e->getMessage());
        }

        return $out;
    }

    /**
     * Loest EINEN Ref auf — nur wenn das Objekt dieser webapp gehoert
     * und noch aktiv/veroeffentlicht ist. Sonst null.
     */
    public static function resolve(int $webappId, ?string $ref): ?array
    {
        if ($webappId <= 0 || !$ref || !self::isValidRef($ref)) return null;

        [$type, $id] = explode('_', $ref, 2);
        $id = (int) $id;
        $db = Database::getInstance();

        try {
            if ($type === 'course' || $type === 'preview') {
                $r = $db->queryOne(
                    "SELECT c.id, c.title, c.price, c.thumbnail_url, c.digistore_product_id,
                            (SELECT COUNT(*) FROM course_videos v
                              WHERE v.course_id = c.id AND v.is_free_preview = 1
                                AND v.video_url IS NOT NULL AND v.video_url <> '') AS preview_count
                     FROM courses c
                     WHERE c.id = ? AND c.webapp_id = ? AND c.status = 'published'",
                    [$id, $webappId]
                );
                if (!$r) return null;

                $pc = (int) ($r->preview_count ?? 0);
                if ($type === 'preview') {
                    // Ein Einblick ohne freigegebene Lektion waere ein leeres
                    // Versprechen -> gilt als nicht verfuegbar.
                    if ($pc < 1) return null;
                    // Ohne Kaufmoeglichkeit endet der Einblick in einer
                    // Sackgasse -> ebenfalls nicht verfuegbar (v1.3).
                    if (!self::isSellable($r)) return null;
                }

                return [
                    'ref'           => $ref,
                    'type'          => $type,
                    'id'            => (int) $r->id,
                    'title'         => $r->title,
                    'value_eur'     => ($r->price !== null) ? (float) $r->price : null,
                    'image'         => $r->thumbnail_url,
                    'icon'          => $type === 'preview' ? "\u{1F440}" : "\u{1F393}",
                    'preview_count' => $pc,
                ];
            }

            $r = $db->queryOne(
                "SELECT id, title, icon, thumbnail_url
                 FROM pdf_resources WHERE id = ? AND webapp_id = ? AND status = 'active'",
                [$id, $webappId]
            );
            if (!$r) return null;
            return [
                'ref'       => $ref,
                'type'      => 'pdf',
                'id'        => (int) $r->id,
                'title'     => $r->title,
                'value_eur' => null,
                'image'     => $r->thumbnail_url,
                'icon'      => $r->icon ?: "\u{1F4C4}",
            ];
        } catch (\Throwable $e) {
            error_log('[ReferralGift] resolve failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Freigegebener Pool eines Tenants, bereits aufgeloest.
     * Geloeschte/depublizierte Eintraege fallen still raus.
     */
    public static function pool(int $webappId): array
    {
        $empty = ['enabled' => false, 'items' => [], 'default' => null];
        if ($webappId <= 0) return $empty;

        try {
            $s = Database::getInstance()->queryOne(
                "SELECT welcome_gift_enabled, welcome_gift_pool, welcome_gift_default
                 FROM referral_settings WHERE webapp_id = ?",
                [$webappId]
            );
        } catch (\Throwable $e) {
            error_log('[ReferralGift] pool read failed: ' . $e->getMessage());
            return $empty;
        }
        if (!$s || !(int) $s->welcome_gift_enabled) return $empty;

        $refs = json_decode($s->welcome_gift_pool ?? '[]', true);
        if (!is_array($refs)) $refs = [];

        $items = [];
        foreach ($refs as $ref) {
            if (!is_string($ref)) continue;
            $g = self::resolve($webappId, $ref);
            if ($g) $items[] = $g;
        }
        if (empty($items)) return $empty;

        $default = is_string($s->welcome_gift_default ?? null) ? $s->welcome_gift_default : null;
        if ($default === null || !self::inItems($items, $default)) {
            $default = $items[0]['ref'];
        }

        return ['enabled' => true, 'items' => $items, 'default' => $default];
    }

    /**
     * Werber-Auswahl absichern: liefert IMMER ein Geschenk aus dem Pool
     * (oder null, wenn die Funktion aus ist). Fremde Refs werden ignoriert,
     * nicht uebernommen.
     */
    public static function sanitizeChoice(int $webappId, ?string $ref): ?array
    {
        $pool = self::pool($webappId);
        if (!$pool['enabled'] || empty($pool['items'])) return null;

        if (is_string($ref) && $ref !== '') {
            foreach ($pool['items'] as $i) {
                if ($i['ref'] === $ref) return $i;
            }
        }
        foreach ($pool['items'] as $i) {
            if ($i['ref'] === $pool['default']) return $i;
        }
        return $pool['items'][0];
    }

    /**
     * Ein-Satz-Bezeichnung fuer Banner, Share-Texte und Werber-Dashboard.
     * Bewusst EINE Quelle, damit ueberall exakt derselbe Wortlaut steht.
     *
     * Beim Typ "preview" wird KEIN Kurswert und KEINE Lektionszahl genannt:
     * - kein Wert, weil der Geworbene nicht den Kurs bekommt, sondern einen
     *   Einblick — alles andere waere irrefuehrend
     * - keine Zahl (v1.2), weil sie das Geschenk kleiner wirken laesst als
     *   es ist und den Eingeladenen an dieser Stelle nicht interessiert.
     *   Das Wort "Einblick" haelt die Aussage trotzdem ehrlich.
     */
    public static function label(?array $gift): ?string
    {
        if (!$gift || empty($gift['title'])) return null;
        $title = $gift['title'];
        $type  = $gift['type'] ?? '';

        if ($type === 'preview') {
            return 'Einblick in den Kurs "' . $title . '"';
        }

        if ($type === 'course') {
            $val = $gift['value_eur'] ?? null;
            if ($val !== null && (float) $val > 0) {
                return 'Kurs "' . $title . '" (Wert ' . number_format((float) $val, 2, ',', '.') . " \u{20AC})";
            }
            return 'Kurs "' . $title . '"';
        }
        return '"' . $title . '"';
    }

    private static function inItems(array $items, string $ref): bool
    {
        foreach ($items as $i) {
            if ($i['ref'] === $ref) return true;
        }
        return false;
    }
}
