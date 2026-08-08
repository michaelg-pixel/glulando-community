<?php
/**
 * glulando.de - Legal Links Helper v2.0 (Helpers)
 *
 * Liefert die rechtlichen Pflichtlinks fuer Standalone-Seiten ausserhalb
 * der SPA (verify-email.php, mitglied-login.php etc.).
 *
 * v2.0 08.08.2026: KORREKTUR. v1.0 las webapps.footer_links und fiel auf
 *   https://glulando.de/legal/... zurueck - beides falsch:
 *   (1) footer_links ist plattformweit leer und wird nirgends gepflegt.
 *   (2) Der Hard-Fallback haette Glulandos Impressum in fremde, teils
 *       bezahlte Communities gehaengt - exakt das Haftungsrisiko, das
 *       LegalPageController v1.1 bewusst beseitigt hat.
 *   Single Source of Truth ist legal_pages. Der relative Pfad
 *   /legal/{type} ist auf jeder Subdomain automatisch tenant-korrekt,
 *   weil LegalPageController nach $GLOBALS['webapp_id'] aufloest.
 *   Dieser Helper prueft daher nur noch, WELCHE Seiten der Betreiber
 *   veroeffentlicht hat - verlinkt wird ausschliesslich Vorhandenes.
 *   Gleiche Parent-Vererbung wie im Controller ('additional'-Tenants
 *   erben vom Primary-Tenant desselben Kunden).
 *
 * Kein Cookie-Banner noetig: auf Auth-Seiten laufen nur technisch
 * notwendige Cookies (Cloudflare Bot-Schutz, Session), die nach
 * \u{00A7} 25 Abs. 2 TDDDG einwilligungsfrei sind.
 */

namespace Glulando\Helpers;

use Glulando\Core\Database;

class LegalLinksHelper
{
    private const PLATFORM_OWNER_ID = 1;

    /** page_type => Label, Reihenfolge = Anzeigereihenfolge */
    private const TYPES = [
        'impressum'          => 'Impressum',
        'datenschutz'        => 'Datenschutz',
        'agb'                => 'AGB',
        'widerrufsbelehrung' => 'Widerruf',
    ];

    private static array $cache = [];

    /**
     * @return array<int,array{type:string,label:string,url:string}>
     */
    public static function forWebapp(int $webappId): array
    {
        if (isset(self::$cache[$webappId])) {
            return self::$cache[$webappId];
        }

        $found = [];
        try {
            $db = Database::getInstance();

            $ids = self::candidateWebappIds($db, $webappId);
            if ($ids) {
                $ph  = implode(',', array_fill(0, count($ids), '?'));
                $row = $db->queryOne(
                    "SELECT GROUP_CONCAT(DISTINCT page_type) AS types
                     FROM legal_pages
                     WHERE webapp_id IN ($ph) AND published = TRUE",
                    $ids
                );
                $found = self::split($row);
            }

            // Globaler Fallback (webapp_id IS NULL) NUR fuer Plattform-Hosts.
            if (self::isPlatformWebapp($db, $webappId)) {
                $row = $db->queryOne(
                    "SELECT GROUP_CONCAT(DISTINCT page_type) AS types
                     FROM legal_pages
                     WHERE webapp_id IS NULL AND published = TRUE"
                );
                $found = array_unique(array_merge($found, self::split($row)));
            }
        } catch (\Throwable $e) {
            $found = [];
        }

        $out = [];
        foreach (self::TYPES as $type => $label) {
            if (in_array($type, $found, true)) {
                $out[] = ['type' => $type, 'label' => $label, 'url' => '/legal/' . $type];
            }
        }

        return self::$cache[$webappId] = $out;
    }

    /** URL eines einzelnen Typs - leerer String, wenn nicht veroeffentlicht. */
    public static function url(int $webappId, string $type): string
    {
        foreach (self::forWebapp($webappId) as $l) {
            if ($l['type'] === $type) return $l['url'];
        }
        return '';
    }

    /** Fertiges, bereits escaptes HTML-Fragment fuer Standalone-Seiten. */
    public static function html(int $webappId, string $sep = ' &middot; '): string
    {
        $parts = [];
        foreach (self::forWebapp($webappId) as $l) {
            $parts[] = '<a href="' . htmlspecialchars($l['url'], ENT_QUOTES) . '">'
                     . htmlspecialchars($l['label']) . '</a>';
        }
        return implode($sep, $parts);
    }

    /** Eigene webapp_id + (bei 'additional') Primary-webapp desselben Kunden. */
    private static function candidateWebappIds(Database $db, int $webappId): array
    {
        if ($webappId <= 0) return [];
        $ids = [$webappId];

        $row = $db->queryOne(
            "SELECT t.tenant_type, t.parent_tenant_id
             FROM webapps w JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ? LIMIT 1",
            [$webappId]
        );
        if ($row && ($row->tenant_type ?? null) === 'additional' && !empty($row->parent_tenant_id)) {
            $parent = $db->queryOne(
                "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active'
                 ORDER BY id ASC LIMIT 1",
                [(int)$row->parent_tenant_id]
            );
            if ($parent) $ids[] = (int)$parent->id;
        }
        return array_values(array_unique($ids));
    }

    /** True nur fuer die Glulando-Plattform selbst (Tenant-Owner = user 1). */
    private static function isPlatformWebapp(Database $db, int $webappId): bool
    {
        if ($webappId <= 0) return true;
        $row = $db->queryOne(
            "SELECT t.owner_user_id FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ? LIMIT 1",
            [$webappId]
        );
        return $row && (int)$row->owner_user_id === self::PLATFORM_OWNER_ID;
    }

    private static function split(?object $row): array
    {
        $raw = $row->types ?? '';
        if (!is_string($raw) || $raw === '') return [];
        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
