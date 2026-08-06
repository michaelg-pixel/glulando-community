<?php
/**
 * glulando.de — PostVisibility v1.0
 *
 * Zentraler Sichtbarkeitsfilter fuer userbezogene Posts (Workshop-Funnel).
 *
 * Hintergrund: posts.visible_user_id (NULL = alle sehen den Post, sonst nur
 * genau dieser User). Genutzt vom Workshop-Funnel (wsf_*), damit der
 * Workshop-/Pitch-Post im Community-Feed NUR beim jeweiligen Teilnehmer
 * erscheint und nicht bei allen anderen Membern.
 *
 * WICHTIG: Der Filter muss in JEDEM Lesepfad auf `posts` stehen. Eine
 * vergessene Stelle = Leak (fremder Funnel-Post wird oeffentlich sichtbar).
 * Deshalb liegt die Logik hier zentral und wird nirgends dupliziert.
 *
 * Nutzung (immer Fragment + Bind gemeinsam einsetzen, Reihenfolge beachten):
 *
 *   $where  = "p.webapp_id = ? AND " . PostVisibility::sql('p');
 *   $binds  = array_merge([$webappId], PostVisibility::bind($userId));
 *
 * Fuer anonyme/oeffentliche Kontexte (SEO-Layer, Sitemap, Gast):
 *
 *   $where  = "p.is_public = 1 AND " . PostVisibility::sqlPublicOnly('p');
 *   (kein Bind noetig — dort duerfen NIE userbezogene Posts auftauchen)
 */

namespace Glulando\Services;

class PostVisibility
{
    /**
     * WHERE-Fragment fuer eingeloggte Kontexte.
     * Erwartet GENAU EINEN Platzhalter -> via bind() befuellen.
     */
    public static function sql(string $alias = 'p'): string
    {
        $a = self::alias($alias);
        return "({$a}.visible_user_id IS NULL OR {$a}.visible_user_id = ?)";
    }

    /**
     * Bind-Werte passend zu sql(). Immer array_merge in der richtigen
     * Reihenfolge einsetzen (Position des Fragments im WHERE).
     */
    public static function bind(?int $userId): array
    {
        return [$userId !== null && $userId > 0 ? $userId : 0];
    }

    /**
     * WHERE-Fragment fuer anonyme/oeffentliche Kontexte (kein Platzhalter).
     * Userbezogene Posts sind dort grundsaetzlich unsichtbar.
     */
    public static function sqlPublicOnly(string $alias = 'p'): string
    {
        $a = self::alias($alias);
        return "{$a}.visible_user_id IS NULL";
    }

    /**
     * Einzelpruefung fuer bereits geladene Datensaetze (z.B. show()).
     * $row darf object oder array sein.
     */
    public static function canSee($row, ?int $userId): bool
    {
        if ($row === null) return false;
        $vis = is_array($row) ? ($row['visible_user_id'] ?? null) : ($row->visible_user_id ?? null);
        if ($vis === null || $vis === '') return true;
        return (int)$vis === (int)$userId;
    }

    /**
     * Alias-Whitelist: nur einfache Tabellen-Aliase zulassen, damit das
     * Fragment nicht als Injection-Vektor missbraucht werden kann.
     */
    private static function alias(string $alias): string
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,20}$/', $alias) ? $alias : 'p';
    }
}
