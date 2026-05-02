<?php
/**
 * glulando.de — Affiliate Gap Analyzer v1.0
 *
 * Analysiert Member-generierte Inhalte (Posts + Kommentare der letzten 7 Tage)
 * und findet Themen/Pain-Points, fuer die im Affiliate-Katalog (product_catalog
 * WHERE category='affiliate' AND active=1) KEIN passendes Produkt vorhanden ist.
 *
 * Ergebnis: max. 3 Vorschlaege fuer den Admin im Morning-Briefing — was er
 * auf Digistore24 suchen koennte, um die Luecke zu fuellen.
 *
 * Wird ausschliesslich vom Briefing-Cron aufgerufen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AffiliateGapAnalyzer
{
    private Database $db;
    private AiService $ai;

    private const LOOKBACK_DAYS    = 7;
    private const MIN_CONTENT_ROWS = 5;
    private const MAX_GAPS         = 3;
    private const MAX_INPUT_CHARS  = 6000;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * Liefert max. 3 Affiliate-Luecken fuer den Briefing-Snapshot.
     * Format: [['theme' => '...', 'reason' => '...', 'search_terms' => '...'], ...]
     * Bei zu wenig Daten oder Fehler: leeres Array.
     */
    public function getGapsForBriefing(int $webappId): array
    {
        if ($webappId <= 0) return [];

        // 1) Aktive Affiliate-Produkte holen (was hat der Admin schon?)
        $catalog = $this->loadCatalog($webappId);

        // 2) Member-Inhalte sammeln
        $excerpts = $this->collectMemberContent($webappId);
        if (count($excerpts) < self::MIN_CONTENT_ROWS) return [];

        // 3) AI fragt: welche Themen sind nicht abgedeckt?
        return $this->analyzeWithAi($webappId, $excerpts, $catalog);
    }

    private function loadCatalog(int $webappId): array
    {
        $rows = $this->db->query(
            "SELECT name, target_audience, pain_points, benefits
             FROM product_catalog
             WHERE webapp_id = ? AND category = 'affiliate' AND active = 1
             ORDER BY priority DESC LIMIT 30",
            [$webappId]
        );
        $list = [];
        foreach ($rows as $r) {
            $parts = array_filter([
                $r->name,
                $r->target_audience ?? '',
                $r->pain_points ?? '',
            ]);
            $list[] = mb_substr(implode(' | ', $parts), 0, 200);
        }
        return $list;
    }

    /**
     * Sammelt echte Member-Beitraege (keine KI, keine Fake-Member, keine Admins).
     */
    private function collectMemberContent(int $webappId): array
    {
        $sinceClause = "DATE_SUB(NOW(), INTERVAL " . self::LOOKBACK_DAYS . " DAY)";

        $posts = $this->db->query(
            "SELECT p.content
             FROM posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ?
               AND p.created_at >= {$sinceClause}
               AND (p.is_ai_generated IS NULL OR p.is_ai_generated = 0)
               AND p.fake_member_id IS NULL
               AND u.role IN ('member','free')
               AND CHAR_LENGTH(p.content) >= 20
             ORDER BY p.created_at DESC LIMIT 80",
            [$webappId]
        );

        $comments = $this->db->query(
            "SELECT c.content
             FROM comments c
             JOIN users u ON u.id = c.user_id
             JOIN posts p ON p.id = c.post_id
             WHERE p.webapp_id = ?
               AND c.created_at >= {$sinceClause}
               AND (c.is_ai_reply IS NULL OR c.is_ai_reply = 0)
               AND c.fake_member_id IS NULL
               AND u.role IN ('member','free')
               AND CHAR_LENGTH(c.content) >= 15
             ORDER BY c.created_at DESC LIMIT 120",
            [$webappId]
        );

        $excerpts = [];
        foreach ($posts as $p)    $excerpts[] = '[Post] '    . $this->clean($p->content);
        foreach ($comments as $c) $excerpts[] = '[Komment] ' . $this->clean($c->content);

        // Auf Token-Budget kuerzen
        $joined = implode("\n", $excerpts);
        if (mb_strlen($joined) > self::MAX_INPUT_CHARS) {
            $joined = mb_substr($joined, 0, self::MAX_INPUT_CHARS);
            $excerpts = explode("\n", $joined);
        }

        return $excerpts;
    }

    private function clean(string $text): string
    {
        $text = preg_replace('/\s+/u', ' ', strip_tags($text));
        return mb_substr(trim($text), 0, 220);
    }

    private function analyzeWithAi(int $webappId, array $excerpts, array $catalog): array
    {
        $catalogBlock = empty($catalog)
            ? '(Noch keine Affiliate-Produkte im Katalog)'
            : "- " . implode("\n- ", $catalog);

        $contentBlock = implode("\n", $excerpts);

        $sys = <<<PROMPT
Du analysierst Community-Beitraege, um Affiliate-Luecken zu finden.

DEINE AUFGABE:
1. Lies die Member-Beitraege.
2. Identifiziere wiederkehrende Themen, Fragen oder Pain-Points (mind. 2x erwaehnt).
3. Pruefe pro Thema: Gibt es im aktuellen Affiliate-Katalog schon ein passendes Produkt?
4. Gib max. 3 Themen zurueck, fuer die KEIN passendes Produkt im Katalog ist.

STRIKTE REGELN:
- Erfinde KEINE konkreten Produktnamen. Du sagst nur, welche Art Produkt fehlt.
- search_terms sind 2-4 generische Suchbegriffe fuer Digistore24 (Deutsch).
- Wenn alle Themen abgedeckt sind ODER zu wenig Daten: leeres "gaps"-Array.
- Antworte NUR mit JSON, kein Markdown, keine Erklaerung.

ANTWORT-FORMAT (strict JSON):
{"gaps":[{"theme":"...","reason":"...","search_terms":"..."}]}

- theme: max 60 Zeichen, Thema in Member-Sprache
- reason: max 100 Zeichen, warum es relevant ist (kurze Begruendung mit Erwaehnungs-Zahl wenn moeglich)
- search_terms: max 60 Zeichen, kommagetrennt, fuer DS24-Marketplace-Suche
PROMPT;

        $user = "AKTUELLER AFFILIATE-KATALOG:\n{$catalogBlock}\n\n---\nMEMBER-BEITRAEGE (letzte 7 Tage):\n{$contentBlock}";

        try {
            $model  = $this->ai->resolveModel($webappId, 'coaching');
            $result = $this->ai->chat($sys, [['role' => 'user', 'content' => $user]], $model, $webappId, 0.4, 600);
            $raw    = trim($result['content'] ?? '');
        } catch (\Throwable $e) {
            error_log('[AffiliateGapAnalyzer] AI-Call fehlgeschlagen: ' . $e->getMessage());
            return [];
        }

        // JSON extrahieren (auch wenn in ```json``` verpackt)
        if (preg_match('/\{.*\}/s', $raw, $m)) $raw = $m[0];
        $parsed = json_decode($raw, true);
        if (!is_array($parsed) || empty($parsed['gaps']) || !is_array($parsed['gaps'])) return [];

        $gaps = [];
        foreach ($parsed['gaps'] as $g) {
            if (!is_array($g)) continue;
            $theme = trim((string)($g['theme'] ?? ''));
            if ($theme === '') continue;
            $gaps[] = [
                'theme'        => mb_substr($theme, 0, 60),
                'reason'       => mb_substr(trim((string)($g['reason'] ?? '')), 0, 100),
                'search_terms' => mb_substr(trim((string)($g['search_terms'] ?? '')), 0, 60),
            ];
            if (count($gaps) >= self::MAX_GAPS) break;
        }
        return $gaps;
    }
}
