<?php
/**
 * glulando.de — SeoRelatedLinksService v1.0
 *
 * Liefert zur LAUFZEIT einen Block interner Links für eine Ratgeber-Seite.
 * Ziel: verwaiste/neue Seiten bekommen eingehende Links, ohne dass alte
 * Seiten neu generiert werden müssen.
 *
 * Problem das es löst:
 *   Die internen Links im content_md werden EINMALIG bei Generierung
 *   eingefroren (SeoGeneratorService::injectInternalLinks, ORDER BY RAND).
 *   Seiten, die später erstellt werden, bekommen daher fast 0 eingehende
 *   Links -> Google findet keinen Crawl-Pfad -> "Gefunden, nicht indexiert".
 *
 * Lösung:
 *   Bei jedem Seitenaufruf wird ein "Das könnte dich auch interessieren"-Block
 *   dynamisch ergänzt. Er priorisiert gezielt die Seiten mit den WENIGSTEN
 *   eingehenden internen Links (Link-Equity-Ausgleich) und die NEUESTEN Seiten.
 *   Dadurch wird jede neue Seite sofort von jeder gerenderten Seite mitverlinkt.
 *
 * Eingehende Links werden aus content_md aller live-Seiten gezählt
 * (Pattern /ratgeber/{silo}/{slug}). Pro Request einmal berechnet (statischer
 * Cache). Output ist HTML, das die View direkt ausgibt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SeoRelatedLinksService
{
    /** @var array<string,int>|null  key "silo/slug" => Anzahl eingehender Links */
    private static ?array $inboundCache = null;
    /** @var array<int,object>|null  alle live-Longtails (id, silo, slug, h1, keyword, created_at) */
    private static ?array $livePagesCache = null;

    private const LINK_COUNT = 6;

    /**
     * Liefert fertiges HTML mit internen Empfehlungs-Links für eine Seite.
     * Leerer String, wenn nichts Sinnvolles verlinkt werden kann.
     *
     * @param int    $currentId  ID der gerade gerenderten Seite (Self-Link-Schutz)
     * @param string $currentSilo Silo der aktuellen Seite (für gemischte Auswahl)
     */
    public static function renderHtml(int $currentId, string $currentSilo): string
    {
        $picks = self::pick($currentId, $currentSilo);
        if (!$picks) return '';

        $items = '';
        foreach ($picks as $p) {
            $url   = '/ratgeber/' . rawurlencode($p->silo) . '/' . rawurlencode($p->slug);
            $label = htmlspecialchars($p->h1 ?: $p->keyword, ENT_QUOTES, 'UTF-8');
            $items .= '<li><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
                    . $label . '</a></li>';
        }

        return '<nav class="rg-related" aria-label="Weitere Ratgeber">'
             . '<h2>Das könnte dich auch interessieren</h2>'
             . '<ul class="rg-related-list">' . $items . '</ul></nav>';
    }

    /**
     * Wählt bis zu LINK_COUNT Seiten aus, priorisiert nach:
     *   1. wenigste eingehende Links (verwaiste/neue Seiten zuerst)
     *   2. jüngstes created_at als Tie-Breaker (neue Seiten boosten)
     * Mischt dabei silo-eigene und silo-fremde Ziele, damit Equity auch
     * zwischen Silos fließt (Silo-Brücken = Crawl-Pfade für neue Silos).
     *
     * @return object[]
     */
    private static function pick(int $currentId, string $currentSilo): array
    {
        $pages   = self::livePages();
        $inbound = self::inboundCounts();
        if (!$pages) return [];

        // Kandidaten = alle live-Longtails außer der aktuellen Seite.
        $cands = [];
        foreach ($pages as $p) {
            if ((int)$p->id === $currentId) continue;
            if ($p->slug === null || $p->slug === '') continue;
            $key = $p->silo . '/' . $p->slug;
            $p->_inbound = $inbound[$key] ?? 0;
            $cands[] = $p;
        }
        if (!$cands) return [];

        // Sortierung: wenigste eingehende Links zuerst, dann neueste.
        usort($cands, function ($a, $b) {
            if ($a->_inbound !== $b->_inbound) return $a->_inbound <=> $b->_inbound;
            return strcmp((string)$b->created_at, (string)$a->created_at);
        });

        // Auswahl: bevorzugt link-arme Seiten; mindestens 2 aus eigenem Silo
        // (thematische Relevanz fürs Ranking), Rest silo-übergreifend.
        $sameSilo = [];
        $other    = [];
        foreach ($cands as $p) {
            if ($p->silo === $currentSilo) $sameSilo[] = $p;
            else $other[] = $p;
        }

        $picks = [];
        // bis zu 3 thematisch passende (eigenes Silo, link-arm)
        foreach (array_slice($sameSilo, 0, 3) as $p) $picks[] = $p;
        // auffüllen mit den link-ärmsten Seiten insgesamt (Silo-Brücken)
        foreach ($cands as $p) {
            if (count($picks) >= self::LINK_COUNT) break;
            if (in_array($p, $picks, true)) continue;
            $picks[] = $p;
        }

        return array_slice($picks, 0, self::LINK_COUNT);
    }

    /** Alle live-Longtails (ohne Pillar), einmal pro Request geladen. */
    private static function livePages(): array
    {
        if (self::$livePagesCache !== null) return self::$livePagesCache;
        $db = Database::getInstance();
        $rows = $db->query(
            "SELECT id, silo, slug, h1, keyword, created_at
             FROM seo_pages
             WHERE status = 'live' AND page_type <> 'pillar'
               AND slug IS NOT NULL AND slug != ''"
        ) ?: [];
        return self::$livePagesCache = $rows;
    }

    /**
     * Zählt eingehende interne Links pro Seite aus dem content_md aller
     * live-Seiten. key = "silo/slug" => Anzahl.
     */
    private static function inboundCounts(): array
    {
        if (self::$inboundCache !== null) return self::$inboundCache;
        $db = Database::getInstance();
        $counts = [];
        $rows = $db->query("SELECT content_md FROM seo_pages WHERE status = 'live'") ?: [];
        foreach ($rows as $r) {
            if (empty($r->content_md)) continue;
            if (preg_match_all(
                '#/ratgeber/([a-z0-9\-]+)/([a-z0-9\-]+)#i',
                $r->content_md, $m, PREG_SET_ORDER
            )) {
                foreach ($m as $hit) {
                    $key = strtolower($hit[1] . '/' . $hit[2]);
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            }
        }
        return self::$inboundCache = $counts;
    }
}
