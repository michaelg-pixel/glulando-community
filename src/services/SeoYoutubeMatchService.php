<?php
/**
 * glulando.de — SeoYoutubeMatchService v1.0 (23.05.2026)
 *
 * YouTube-Link-Pool für das SEO-Leadgen-System. Michael wirft EIGENE
 * Video-Links in eine Liste (seo_youtube_pool); der Generator zieht bei der
 * Seitengenerierung automatisch das thematisch passende Video und setzt
 * seo_pages.youtube_url. Doppelnutzen: Transkript-Quelle (Gemini) + Embed.
 *
 * Matching deterministisch (kein API-Call): Token-Überschneidung zwischen
 * Seiten-Keyword und Video-Titel+Tags, Silo-Bonus, Rotation über used_count.
 * Titel werden bei der Aufnahme via YouTube-oEmbed geholt (KEIN API-Key,
 * keine Quota). Embedden braucht ohnehin keine API (Standard-iframe).
 *
 * Bewusst nur EIGENE Videos (E-E-A-T). Fremde Videos wären embed-only und
 * in der YMYL-Nische riskant — hier nicht vorgesehen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SeoYoutubeMatchService
{
    private const STOP = ['mit','und','ohne','der','die','das','für','von','im','in','zum','zur','geld',
        'verdienen','online','wie','was','ist','euro','beste','aufbauen','schritt','anfänger','dein','deine'];

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ─── Aufnahme ────────────────────────────────────────────────────────────

    /**
     * Nimmt eine Liste roher Links auf (Newline/Space-getrennt oder Array).
     * @return array{added:int, skipped:int, failed:int}
     */
    public function addBulk($links, ?string $silo = null, ?string $tags = null): array
    {
        if (is_string($links)) $links = preg_split('/[\s,]+/', trim($links)) ?: [];
        $silo = $silo !== null && trim($silo) !== '' ? mb_substr(trim($silo), 0, 80) : null;
        $tags = $tags !== null && trim($tags) !== '' ? mb_substr(trim($tags), 0, 300) : null;

        $added = 0; $skipped = 0; $failed = 0;
        foreach ((array)$links as $raw) {
            $raw = trim((string)$raw);
            if ($raw === '') continue;
            $vid = $this->parseVideoId($raw);
            if ($vid === null) { $failed++; continue; }

            $exists = $this->db->queryOne("SELECT id FROM seo_youtube_pool WHERE video_id = ?", [$vid]);
            if ($exists) { $skipped++; continue; }

            $url = 'https://www.youtube.com/watch?v=' . $vid;
            $title = $this->fetchTitle($url);
            $this->db->execute(
                "INSERT INTO seo_youtube_pool (video_id, url, title, silo, tags) VALUES (?,?,?,?,?)",
                [$vid, $url, $title, $silo, $tags]
            );
            $added++;
        }
        return ['added' => $added, 'skipped' => $skipped, 'failed' => $failed];
    }

    /** Extrahiert die 11-stellige Video-ID aus allen gängigen URL-Formen. */
    public function parseVideoId(string $url): ?string
    {
        if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) {
            return $m[1];
        }
        // Reine ID eingegeben?
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $url)) return $url;
        return null;
    }

    /** Titel via YouTube-oEmbed (kein API-Key, keine Quota). Fail-silent. */
    private function fetchTitle(string $url): ?string
    {
        try {
            $oembed = 'https://www.youtube.com/oembed?format=json&url=' . rawurlencode($url);
            $ch = curl_init($oembed);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_USERAGENT => 'glulando-seo/1.0',
            ]);
            $res = curl_exec($ch);
            $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($http >= 400 || empty($res)) return null;
            $j = json_decode($res, true);
            $t = trim((string)($j['title'] ?? ''));
            return $t !== '' ? mb_substr($t, 0, 255) : null;
        } catch (\Throwable $e) {
            error_log('[SeoYoutube] oEmbed fehl: ' . $e->getMessage());
            return null;
        }
    }

    // ─── Matching ──────────────────────────────────────────────────────────

    /**
     * Bestes Video für eine Seite. Bevorzugt gleiches Silo + Titel-Overlap,
     * rotiert über used_count. Erhöht bei Treffer used_count.
     * @return string|null  Watch-URL oder null.
     */
    public function matchForPage(?string $silo, string $keyword): ?string
    {
        // Kandidaten: gleiches Silo ODER global (silo NULL)
        $cands = $this->db->query(
            "SELECT id, video_id, url, title, tags, silo, used_count
             FROM seo_youtube_pool
             WHERE silo = ? OR silo IS NULL",
            [$silo]
        );
        if (empty($cands)) return null;

        $kwTokens = $this->tokens($keyword);
        if (empty($kwTokens)) return null;

        $bestId = null; $bestUrl = null; $bestScore = 0; $bestUsed = PHP_INT_MAX;
        foreach ($cands as $c) {
            $vidTokens = $this->tokens(((string)($c->title ?? '')) . ' ' . ((string)($c->tags ?? '')));
            $overlap = array_intersect($kwTokens, $vidTokens);
            $score = 2 * count($overlap);
            if ($score > 0 && $c->silo !== null && $c->silo === $silo) $score += 1; // Silo-Bonus
            if ($score <= 0) continue;

            $used = (int)$c->used_count;
            // Höchster Score gewinnt; bei Gleichstand das am seltensten genutzte Video.
            if ($score > $bestScore || ($score === $bestScore && $used < $bestUsed)) {
                $bestId = (int)$c->id; $bestUrl = (string)$c->url; $bestScore = $score; $bestUsed = $used;
            }
        }

        if ($bestId === null) return null;
        $this->db->execute("UPDATE seo_youtube_pool SET used_count = used_count + 1 WHERE id = ?", [$bestId]);
        return $bestUrl;
    }

    // ─── CRUD fürs Admin-UI ───────────────────────────────────────────────────

    public function listAll(): array
    {
        $rows = $this->db->query(
            "SELECT id, video_id, url, title, silo, tags, used_count, created_at
             FROM seo_youtube_pool ORDER BY created_at DESC LIMIT 500"
        );
        return $rows ?: [];
    }

    public function delete(int $id): void
    {
        $this->db->execute("DELETE FROM seo_youtube_pool WHERE id = ?", [$id]);
    }

    // ─── Helper ───────────────────────────────────────────────────────────────

    /** Text → signifikante Tokens (>=4 Zeichen, ohne Stopwörter). */
    private function tokens(string $text): array
    {
        $text = mb_strtolower($text);
        $text = strtr($text, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $text = preg_replace('/[^a-z0-9]+/', ' ', $text);
        $parts = preg_split('/\s+/', trim($text)) ?: [];
        $out = [];
        foreach ($parts as $p) {
            if (mb_strlen($p) < 4) continue;
            if (in_array($p, self::STOP, true)) continue;
            $out[$p] = true;
        }
        return array_keys($out);
    }
}
