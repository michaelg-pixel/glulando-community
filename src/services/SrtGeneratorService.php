<?php
/**
 * glulando.de — SRT Generator Service v1.0
 * Generiert SRT-Untertitel aus Skript-Text + Audio-Dauer
 * Splittet Text in Saetze, verteilt Zeitstempel proportional zur Wortanzahl
 */

namespace Glulando\Services;

class SrtGeneratorService
{
    /**
     * SRT-Datei aus Skript + Gesamtdauer erzeugen
     *
     * @param string $script     Vollstaendiger Skript-Text
     * @param int    $durationMs Gesamtdauer in Millisekunden
     * @param int    $maxWords   Max Woerter pro Untertitel-Block
     * @return string            SRT-formatierter String
     */
    public static function fromScript(string $script, int $durationMs, int $maxWords = 12): string
    {
        $chunks = self::splitIntoChunks($script, $maxWords);
        if (empty($chunks)) return '';

        $totalWords = array_sum(array_map(fn($c) => $c['words'], $chunks));
        if ($totalWords === 0) return '';

        $srt = '';
        $currentMs = 0;
        $padding = 100; // 100ms Pause zwischen Bloecken

        foreach ($chunks as $i => $chunk) {
            $ratio = $chunk['words'] / $totalWords;
            $blockMs = (int)($ratio * $durationMs);
            $blockMs = max($blockMs, 800); // Min 800ms pro Block

            $startMs = $currentMs;
            $endMs = min($currentMs + $blockMs - $padding, $durationMs);

            $srt .= ($i + 1) . "\n";
            $srt .= self::formatTime($startMs) . ' --> ' . self::formatTime($endMs) . "\n";
            $srt .= $chunk['text'] . "\n\n";

            $currentMs += $blockMs;
        }

        return trim($srt);
    }

    /**
     * Text in sinnvolle Untertitel-Bloecke splitten
     */
    private static function splitIntoChunks(string $text, int $maxWords): array
    {
        // Zeilenumbrueche normalisieren
        $text = preg_replace('/\n{2,}/', '. ', $text);
        $text = str_replace("\n", ' ', $text);

        // In Saetze splitten
        $sentences = preg_split('/(?<=[.!?])\s+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        $chunks = [];

        foreach ($sentences as $sentence) {
            $sentence = trim($sentence);
            if (empty($sentence)) continue;

            $words = str_word_count($sentence);
            if ($words <= $maxWords) {
                $chunks[] = ['text' => $sentence, 'words' => $words];
            } else {
                // Langen Satz in Teile splitten
                $parts = explode(' ', $sentence);
                $buffer = [];
                foreach ($parts as $word) {
                    $buffer[] = $word;
                    if (count($buffer) >= $maxWords) {
                        $line = implode(' ', $buffer);
                        $chunks[] = ['text' => $line, 'words' => count($buffer)];
                        $buffer = [];
                    }
                }
                if (!empty($buffer)) {
                    $line = implode(' ', $buffer);
                    $chunks[] = ['text' => $line, 'words' => count($buffer)];
                }
            }
        }

        return $chunks;
    }

    /**
     * Millisekunden → SRT-Zeitformat (HH:MM:SS,mmm)
     */
    private static function formatTime(int $ms): string
    {
        $h = intdiv($ms, 3600000);
        $m = intdiv($ms % 3600000, 60000);
        $s = intdiv($ms % 60000, 1000);
        $r = $ms % 1000;
        return sprintf('%02d:%02d:%02d,%03d', $h, $m, $s, $r);
    }
}
