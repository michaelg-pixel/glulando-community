<?php
/**
 * glulando.de — SeoKeywordDiscoveryService v1.2
 *
 * Findet automatisch verwandte deutsche Longtail-Keywords zu einem Seed
 * (Silo-Pillar) über DataForSEO "Keywords For Keywords" (Google Ads).
 * Filtert nach Mindestvolumen, verwirft Duplikate, legt neue Keywords als
 * seo_pages (status=keyword_ready) im Silo an.
 *
 * v1.2 25.05.2026: PERMUTATIONS-DEDUP. DataForSEO liefert massenhaft
 *       Wortumstellungen desselben Suchbegriffs ("online geld verdienen",
 *       "geld online verdienen", "geld verdienen mit online" …) mit
 *       identischer Suchintention. Diese fuehren zu Keyword-Kannibalisierung
 *       und Thin/Duplicate-Content (YMYL-Penalty-Risiko). Neuer Wort-
 *       Fingerprint (lowercased, Umlaute normalisiert, Fuellwoerter raus,
 *       Woerter sortiert) erkennt Permutationen und legt pro Wort-Set nur
 *       EINE Seite an. Greift gegen bestehende UND neu gefundene Keywords.
 * v1.1 23.05.2026: Competition-Härtung. Fällt der String LOW/MEDIUM/HIGH weg,
 *       wird competition_index (0-100) als Fallback auf 0-1 normalisiert, damit
 *       der MAX_COMPETITION-Filter auch dann greift. Mapping case-insensitiv.
 * v1.0: Initial.
 *
 * Auth: .env DATAFORSEO_LOGIN + DATAFORSEO_PASSWORD (sonst no-op).
 * Location DE = 2276, Sprache "de".
 *
 * Wird vom SeoAutoPilotService (Cron) genutzt — kein direkter UI-Aufruf nötig.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SeoKeywordDiscoveryService
{
    private const ENDPOINT = 'https://api.dataforseo.com/v3/keywords_data/google_ads/keywords_for_keywords/live';
    private const LOCATION_DE = 2276;
    private const LANG_DE = 'de';

    private const MIN_VOLUME = 50;        // unter diesem Volumen: verwerfen
    private const MAX_COMPETITION = 0.92; // extrem umkämpfte Keywords meiden

    // Fuellwoerter, die fuer die Permutations-Erkennung ignoriert werden.
    private const STOPWORDS = [
        'mit','bei','zum','zur','im','am','in','und','von','der','die','das',
        'ein','eine','fuer','auf','zu','des','dem','an','als','aus','um',
    ];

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
     * Findet neue Longtails für ein Silo und legt sie als keyword_ready an.
     * @param  string $silo       z.B. "online-geld-verdienen"
     * @param  string $seedKeyword Pillar-Keyword als Saat
     * @param  int    $maxNew     Obergrenze neu anzulegender Keywords
     * @return array{found:int,created:int,skipped:int}
     */
    public function discoverForSilo(string $silo, string $seedKeyword, int $maxNew = 30): array
    {
        if (!$this->isConfigured() || $silo === '' || $seedKeyword === '') {
            return ['found' => 0, 'created' => 0, 'skipped' => 0];
        }

        $ideas = $this->fetchIdeas($seedKeyword);
        $found = count($ideas);
        if ($found === 0) return ['found' => 0, 'created' => 0, 'skipped' => 0];

        // Bestehende Slugs + Wort-Fingerprints im Silo laden
        // (Duplikat- UND Permutations-Schutz).
        $existing = [];   // slug => true
        $existingFp = []; // fingerprint => true
        foreach ($this->db->query("SELECT slug, keyword FROM seo_pages WHERE silo = ?", [$silo]) ?: [] as $r) {
            if ($r->slug !== null && $r->slug !== '') $existing[$r->slug] = true;
            $fp = $this->fingerprint((string)$r->keyword);
            if ($fp !== '') $existingFp[$fp] = true;
        }

        $created = 0; $skipped = 0;
        foreach ($ideas as $idea) {
            if ($created >= $maxNew) break;

            $kw  = trim((string)($idea['keyword'] ?? ''));
            $vol = (int)($idea['search_volume'] ?? 0);
            $comp = $this->normalizeCompetition($idea);

            if ($kw === '' || mb_strlen($kw) > 200) { $skipped++; continue; }
            if ($vol < self::MIN_VOLUME) { $skipped++; continue; }
            if ($comp !== null && $comp > self::MAX_COMPETITION) { $skipped++; continue; }

            $slug = $this->slugify($kw);
            if ($slug === '' || isset($existing[$slug])) { $skipped++; continue; }

            // Permutations-Schutz: gleiches Wort-Set (Reihenfolge + Fuellwoerter
            // egal) -> bereits abgedeckt -> skip. Verhindert Kannibalisierung.
            $fp = $this->fingerprint($kw);
            if ($fp === '' || isset($existingFp[$fp])) { $skipped++; continue; }

            $this->db->execute(
                "INSERT INTO seo_pages (silo, slug, keyword, search_volume, competition, status)
                 VALUES (?,?,?,?,?, 'keyword_ready')",
                [$silo, $slug, $kw, $vol, $comp !== null ? round($comp, 2) : null]
            );
            $existing[$slug] = true;
            $existingFp[$fp] = true;
            $created++;
        }

        return ['found' => $found, 'created' => $created, 'skipped' => $skipped];
    }

    /**
     * Wort-Fingerprint zur Permutations-Erkennung.
     * Schritte: lowercase -> Umlaute normalisieren -> Sonderzeichen raus ->
     * Fuellwoerter entfernen -> Woerter alphabetisch sortieren -> joinen.
     * Beispiel: "online geld verdienen", "geld online verdienen" und
     * "geld verdienen mit online" ergeben alle "geld online verdienen"
     * -> als Duplikat erkannt.
     */
    private function fingerprint(string $kw): string
    {
        $kw = mb_strtolower(trim($kw));
        $kw = strtr($kw, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $kw = preg_replace('/[^a-z0-9\s]+/', ' ', $kw);
        $words = array_filter(
            preg_split('/\s+/', $kw) ?: [],
            fn($w) => $w !== '' && !in_array($w, self::STOPWORDS, true)
        );
        sort($words);
        return implode(' ', $words);
    }

    /**
     * Normalisiert die Konkurrenz auf 0..1.
     *  - String LOW/MEDIUM/HIGH (case-insensitiv) → fester Wert
     *  - numerisches competition (0..1) → direkt
     *  - Fallback competition_index (0..100) → /100
     * @return float|null  null wenn keine Angabe vorhanden.
     */
    private function normalizeCompetition(array $idea): ?float
    {
        $comp = $idea['competition'] ?? null;

        if (is_string($comp)) {
            $map = ['LOW' => 0.25, 'MEDIUM' => 0.5, 'HIGH' => 0.85];
            $comp = $map[strtoupper(trim($comp))] ?? null;
        } elseif (is_numeric($comp)) {
            $comp = (float)$comp;
        } else {
            $comp = null;
        }

        // Fallback: competition_index (0..100), wenn kein verwertbarer String/Float.
        if ($comp === null && isset($idea['competition_index']) && is_numeric($idea['competition_index'])) {
            $ci = (float)$idea['competition_index'];
            if ($ci > 0) $comp = max(0.0, min(1.0, $ci / 100));
        }

        return $comp;
    }

    // ─── DataForSEO Keyword-Ideas ─────────────────────────────────────────────

    private function fetchIdeas(string $seed): array
    {
        $payload = [[
            'keywords'      => [mb_strtolower(trim($seed))],
            'location_code' => self::LOCATION_DE,
            'language_code' => self::LANG_DE,
            'sort_by'       => 'search_volume',
            'limit'         => 200,
        ]];

        $ch = curl_init(self::ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_USERPWD => $this->login . ':' . $this->password,
        ]);
        $body = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err || $http >= 400 || empty($body)) {
            error_log("[SeoDiscovery] DataForSEO HTTP {$http} {$err}");
            return [];
        }
        $json = json_decode($body, true);
        $result = $json['tasks'][0]['result'] ?? null;
        return is_array($result) ? $result : [];
    }

    private function slugify(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        return trim($text, '-');
    }
}
