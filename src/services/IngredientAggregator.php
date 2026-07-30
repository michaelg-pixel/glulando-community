<?php
/**
 * glulando.de — IngredientAggregator v1.0 (30.07.2026)
 *
 * Fasst Zutaten fuer die Einkaufsliste zusammen, auch wenn sie in
 * unterschiedlichen Einheiten oder Namensvarianten vorliegen:
 *   9 TL Salz + 7 Prise Salz            -> 10 TL Salz
 *   12 EL Olivenoel + 6 TL Olivenoel    -> 14 EL Olivenoel
 *   800 g Kichererbsen (aus der Dose)
 *   + 720 g Kichererbsen (abgetropft)   -> 1,5 kg Kichererbsen (aus der Dose)
 *   400 g Haferflocken + 6 EL Haferfl.  -> 400 g Haferflocken (+ 6 EL)
 *
 * Einheiten werden nur INNERHALB einer Familie umgerechnet
 * (Gewicht / Volumen / Loeffel / Stueck). Bleiben mehrere Familien uebrig,
 * wird die groesste als Hauptmenge gezeigt, der Rest als Zusatz im Namen —
 * dadurch bleibt die Zeilenstruktur der Einkaufsliste unveraendert.
 */

namespace Glulando\Services;

class IngredientAggregator
{
    private const SPOON = [
        'tl' => 1.0, 'teeloeffel' => 1.0, 'teelöffel' => 1.0,
        'el' => 3.0, 'essloeffel' => 3.0, 'esslöffel' => 3.0,
        'prise' => 0.125, 'prisen' => 0.125,
        'msp' => 0.0625, 'messerspitze' => 0.0625,
    ];
    private const WEIGHT = ['g' => 1.0, 'gr' => 1.0, 'gramm' => 1.0, 'kg' => 1000.0];
    private const VOLUME = ['ml' => 1.0, 'l' => 1000.0, 'liter' => 1000.0, 'tasse' => 240.0, 'tassen' => 240.0];

    /** Reihenfolge, in der eine Familie als Hauptmenge gewaehlt wird. */
    private const PRIO = ['weight' => 1, 'volume' => 2, 'spoon' => 4];

    /**
     * @param array $items Liste aus ['name'=>string,'unit'=>string,'amount'=>float]
     * @return array Liste aus ['name'=>string,'unit'=>string,'amount'=>float,'base_name'=>string]
     */
    public static function aggregate(array $items): array
    {
        $groups = [];
        foreach ($items as $it) {
            $name = trim((string)($it['name'] ?? ''));
            if ($name === '') continue;
            $key = self::nameKey($name);
            if ($key === '') $key = mb_strtolower($name);

            [$fam, $factor, $base] = self::family((string)($it['unit'] ?? ''));
            $amount = (float)($it['amount'] ?? 0) * $factor;

            if (!isset($groups[$key])) $groups[$key] = ['names' => [], 'fams' => []];
            $groups[$key]['names'][] = $name;
            if (!isset($groups[$key]['fams'][$fam])) {
                $groups[$key]['fams'][$fam] = ['amount' => 0.0, 'base' => $base];
            }
            $groups[$key]['fams'][$fam]['amount'] += $amount;
        }

        $out = [];
        foreach ($groups as $g) {
            // kuerzester Originalname als Anzeige (meist der sauberste)
            usort($g['names'], fn($a, $b) => mb_strlen($a) <=> mb_strlen($b));
            $display = $g['names'][0];

            $fams = $g['fams'];
            uasort($fams, function ($a, $b) use ($fams) {
                return 0; // Reihenfolge unten explizit
            });
            $keys = array_keys($fams);
            usort($keys, fn($a, $b) => (self::PRIO[$a] ?? 3) <=> (self::PRIO[$b] ?? 3));

            $main   = array_shift($keys);
            $primary = self::format($fams[$main]['base'], $fams[$main]['amount']);

            $extra = [];
            foreach ($keys as $k) {
                $f = self::format($fams[$k]['base'], $fams[$k]['amount']);
                if ($f['amount'] <= 0) continue;
                $extra[] = self::num($f['amount']) . ($f['unit'] !== '' ? ' ' . $f['unit'] : '');
            }

            $out[] = [
                'name'      => $display . ($extra ? ' (+ ' . implode(', ', $extra) . ')' : ''),
                'base_name' => $display,
                'unit'      => $primary['unit'],
                'amount'    => $primary['amount'],
            ];
        }
        return $out;
    }

    /** Normalisierter Vergleichsschluessel eines Zutatennamens. */
    public static function nameKey(string $n): string
    {
        $s = mb_strtolower(trim($n));
        $s = (string)preg_replace('/\s*\([^)]*\)\s*/u', ' ', $s);   // "(aus der Dose)"
        $parts = preg_split('/\s+oder\s+/u', $s);                    // "Honig oder Agavendicksaft"
        $s = $parts[0] ?? $s;
        $s = explode(',', $s)[0];                                    // ", abgetropft"
        $s = (string)preg_replace('/^(frischer|frische|frisches|gehackter|gehackte|gehacktes|getrockneter|getrocknete|getrocknetes)\s+/u', '', $s);
        $s = (string)preg_replace('/\s+/u', ' ', $s);
        return trim($s);
    }

    /** @return array{0:string,1:float,2:string} [Familie, Faktor auf Basiseinheit, Basiseinheit] */
    private static function family(string $unit): array
    {
        $u = mb_strtolower(trim($unit));
        $u = rtrim($u, '.');
        if (isset(self::WEIGHT[$u])) return ['weight', self::WEIGHT[$u], 'g'];
        if (isset(self::VOLUME[$u])) return ['volume', self::VOLUME[$u], 'ml'];
        if (isset(self::SPOON[$u]))  return ['spoon',  self::SPOON[$u],  'tl'];
        return ['count:' . $u, 1.0, $unit];   // Stueck, Zehen, Handvoll, Dose ...
    }

    /** @return array{amount:float,unit:string} */
    private static function format(string $base, float $amount): array
    {
        if ($base === 'g') {
            return $amount >= 1000
                ? ['amount' => round($amount / 1000, 2), 'unit' => 'kg']
                : ['amount' => round($amount), 'unit' => 'g'];
        }
        if ($base === 'ml') {
            return $amount >= 1000
                ? ['amount' => round($amount / 1000, 2), 'unit' => 'l']
                : ['amount' => round($amount), 'unit' => 'ml'];
        }
        if ($base === 'tl') {
            if ($amount > 0 && $amount < 0.5) {
                return ['amount' => max(1.0, round($amount / 0.125)), 'unit' => 'Prise'];
            }
            if ($amount >= 12) return ['amount' => round($amount / 3, 1), 'unit' => 'EL'];
            return ['amount' => round($amount, 1), 'unit' => 'TL'];
        }
        return ['amount' => round($amount, 1), 'unit' => $base];
    }

    /** Zahl kurz darstellen (10.0 -> 10). */
    private static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',');
    }
}
