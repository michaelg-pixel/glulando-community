<?php
/**
 * glulando.de — KeywordDataService v1.0 (DataForSEO)
 *
 * Holt echtes Suchvolumen + Konkurrenz für deutsche Keywords über
 * DataForSEO (Google Ads Search Volume, live). Wird vom SuperAdmin-SEO-Tab
 * genutzt um seo_pages.search_volume / competition zu befüllen und schwache
 * Keywords auszusortieren.
 *
 * Auth: .env  DATAFORSEO_LOGIN  +  DATAFORSEO_PASSWORD
 * Ohne Creds → leeres Ergebnis (kein Fehler; Generator läuft ohne Volumen).
 *
 * Location DE = 2276, Sprache "de". Bis 1.000 Keywords pro Request.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class KeywordDataService
{
    private const ENDPOINT = 'https://api.dataforseo.com/v3/keywords_data/google_ads/search_volume/live';
    private const LOCATION_DE = 2276;
    private const LANG_DE = 'de';
    private const BATCH = 700;

    private string $login;
    private string $password;
    private Database $db;

    public function __construct()
    {
        $this->login    = (string)getenv('DATAFORSEO_LOGIN');
        $this->password = (string)getenv('DATAFORSEO_PASSWORD');
        $this->db = Database::getInstance();
    }

    public function isConfigured(): bool
    {
        return $this->login !== '' && $this->password !== '';
    }

    /**
     * @param  string[] $keywords
     * @return array<string,array{volume:?int,competition:?float}>  keyed by keyword (lowercase)
     */
    public function volumes(array $keywords): array
    {
        $keywords = array_values(array_unique(array_filter(array_map(
            fn($k) => mb_strtolower(trim((string)$k)), $keywords
        ))));
        if (!$keywords || !$this->isConfigured()) return [];

        $out = [];
        foreach (array_chunk($keywords, self::BATCH) as $chunk) {
            $res = $this->request($chunk);
            foreach ($res as $row) {
                $kw = mb_strtolower(trim((string)($row['keyword'] ?? '')));
                if ($kw === '') continue;
                $comp = $row['competition'] ?? null;
                if (is_string($comp)) {
                    $comp = ['LOW' => 0.25, 'MEDIUM' => 0.5, 'HIGH' => 0.85][$comp] ?? null;
                }
                $out[$kw] = [
                    'volume'      => isset($row['search_volume']) ? (int)$row['search_volume'] : null,
                    'competition' => $comp !== null ? round((float)$comp, 2) : null,
                ];
            }
        }
        return $out;
    }

    /**
     * Befüllt search_volume + competition für alle Keywords eines Silos
     * (Status keyword_ready). @return int Anzahl aktualisierter Seiten.
     */
    public function enrichSilo(string $silo): int
    {
        $rows = $this->db->query(
            "SELECT id, keyword FROM seo_pages WHERE silo = ? AND search_volume IS NULL",
            [$silo]
        );
        if (empty($rows)) return 0;

        $map = $this->volumes(array_map(fn($r) => $r->keyword, $rows));
        if (!$map) return 0;

        $n = 0;
        foreach ($rows as $r) {
            $d = $map[mb_strtolower(trim($r->keyword))] ?? null;
            if (!$d) continue;
            $this->db->execute(
                "UPDATE seo_pages SET search_volume = ?, competition = ? WHERE id = ?",
                [$d['volume'], $d['competition'], $r->id]
            );
            $n++;
        }
        return $n;
    }

    // ─── HTTP ────────────────────────────────────────────────────────────────

    private function request(array $keywords): array
    {
        $payload = [[
            'keywords'      => array_values($keywords),
            'location_code' => self::LOCATION_DE,
            'language_code' => self::LANG_DE,
        ]];

        $ch = curl_init(self::ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_USERPWD => $this->login . ':' . $this->password,
        ]);
        $body = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err || $http >= 400 || empty($body)) {
            error_log("[KeywordData] DataForSEO HTTP {$http} {$err}");
            return [];
        }
        $json = json_decode($body, true);
        $result = $json['tasks'][0]['result'] ?? null;
        return is_array($result) ? $result : [];
    }
}
