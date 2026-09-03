<?php
/**
 * ArStyleService v1.0 (03.09.2026)
 *
 * Schreibstil des Autoresponder-Kontos: ein Copywriting-Framework (AIDA,
 * PAS, BAB, HSO, 4U) plus eigene Tonalitaets-Vorgaben. Einmal gewaehlt,
 * gilt der Stil fuer ALLE KI-Texter des Autoresponders — Einzelmails in
 * Kampagnen (ArMailAiService), Sequenz-Schritte und ganze Serien
 * (ArSequenceAiService). Gespeichert in autoresponder_accounts.mail_style
 * (JSON: {framework, tone}).
 *
 * promptBlock() liefert den fertigen Prompt-Baustein — leer, wenn kein
 * Stil gesetzt ist. Die KI-Services haengen ihn an ihr System-Prompt an;
 * faellt der Lookup aus, aendert sich nichts am bisherigen Verhalten
 * (fail-silent).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArStyleService
{
    public const FRAMEWORKS = [
        'aida' => [
            'label' => 'AIDA',
            'desc'  => 'Attention · Interest · Desire · Action',
            'prompt' => "Baue jede Mail nach AIDA auf: (1) ATTENTION — erste Zeile stoppt "
                . "den Leser, ohne Clickbait. (2) INTEREST — greife das Thema mit einem "
                . "konkreten, relevanten Gedanken auf. (3) DESIRE — mache den Nutzen "
                . "greifbar (Ergebnis, Gefuehl, Erleichterung). (4) ACTION — genau EIN "
                . "klarer Handlungsaufruf am Ende.",
        ],
        'pas' => [
            'label' => 'PAS',
            'desc'  => 'Problem · Agitate · Solution',
            'prompt' => "Baue jede Mail nach PAS auf: (1) PROBLEM — benenne das Problem "
                . "des Lesers praezise in dessen Sprache. (2) AGITATE — mache die Folgen "
                . "des Nichtstuns spuerbar, ehrlich und ohne Angstmacherei. "
                . "(3) SOLUTION — zeige den Loesungsweg und schliesse mit EINEM klaren "
                . "naechsten Schritt.",
        ],
        'bab' => [
            'label' => 'BAB',
            'desc'  => 'Before · After · Bridge',
            'prompt' => "Baue jede Mail nach BAB auf: (1) BEFORE — beschreibe die heutige "
                . "Situation des Lesers. (2) AFTER — male das Bild, wie es stattdessen "
                . "aussehen koennte (realistisch, keine Versprechen). (3) BRIDGE — zeige "
                . "die Bruecke dorthin und schliesse mit EINEM klaren naechsten Schritt.",
        ],
        'hso' => [
            'label' => 'Story (HSO)',
            'desc'  => 'Hook · Story · Offer',
            'prompt' => "Baue jede Mail nach Hook-Story-Offer auf: (1) HOOK — ein Satz, "
                . "der neugierig macht. (2) STORY — eine kurze, glaubwuerdige "
                . "Geschichte oder Beobachtung (darf beispielhaft/anonym sein, nichts "
                . "erfinden, was als Fakt gelesen wird). (3) OFFER — leite natuerlich "
                . "zum Angebot bzw. naechsten Schritt ueber, EIN Handlungsaufruf.",
        ],
        'fouru' => [
            'label' => '4U',
            'desc'  => 'Useful · Urgent · Unique · Ultra-specific',
            'prompt' => "Schreibe nach der 4U-Methode: jede Mail und besonders jeder "
                . "Betreff ist (1) USEFUL — konkreter Nutzen sofort erkennbar, "
                . "(2) URGENT — ein ehrlicher Grund, JETZT zu lesen (keine erfundenen "
                . "Fristen), (3) UNIQUE — ein Blickwinkel, den nicht jeder bringt, "
                . "(4) ULTRA-SPECIFIC — konkrete Details statt Allgemeinplaetze.",
        ],
    ];

    private const TONE_MAX = 400;

    /** Gespeicherter Stil des Kontos zur Webapp. ['framework'=>'','tone'=>''] */
    public static function get(int $wid): array
    {
        $out = ['framework' => '', 'tone' => ''];
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT mail_style FROM autoresponder_accounts
                 WHERE webapp_id = ? ORDER BY (status='active') DESC, id ASC LIMIT 1",
                [$wid]
            );
            if ($row && !empty($row->mail_style)) {
                $d = is_array($row->mail_style) ? $row->mail_style
                    : json_decode((string)$row->mail_style, true);
                if (is_array($d)) {
                    $fw = (string)($d['framework'] ?? '');
                    $out['framework'] = isset(self::FRAMEWORKS[$fw]) ? $fw : '';
                    $out['tone'] = mb_substr(trim((string)($d['tone'] ?? '')), 0, self::TONE_MAX);
                }
            }
        } catch (\Throwable $e) {
            error_log('[ArStyle] get: ' . $e->getMessage());
        }
        return $out;
    }

    /** Stil am Konto des Users speichern. */
    public static function save(int $userId, string $framework, string $tone): bool
    {
        $framework = isset(self::FRAMEWORKS[$framework]) ? $framework : '';
        $tone = mb_substr(trim($tone), 0, self::TONE_MAX);
        // HTML raus — der Text landet 1:1 im System-Prompt.
        $tone = trim(strip_tags($tone));

        $json = ($framework === '' && $tone === '')
            ? null
            : json_encode(['framework' => $framework, 'tone' => $tone], JSON_UNESCAPED_UNICODE);

        try {
            Database::getInstance()->execute(
                "UPDATE autoresponder_accounts SET mail_style = ?, updated_at = NOW()
                 WHERE user_id = ?",
                [$json, $userId]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[ArStyle] save: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Prompt-Baustein fuer die KI-Services. Leer = kein Stil gesetzt.
     * Komplett fail-silent — ein DB-Fehler darf keinen Texter brechen.
     */
    public static function promptBlock(int $wid): string
    {
        try {
            $s = self::get($wid);
        } catch (\Throwable $e) {
            return '';
        }
        $parts = [];
        if ($s['framework'] !== '') {
            $parts[] = self::FRAMEWORKS[$s['framework']]['prompt'];
        }
        if ($s['tone'] !== '') {
            $parts[] = "TONALITAET DES ABSENDERS (halte dich strikt daran): " . $s['tone'];
        }
        if (!$parts) return '';
        return "SCHREIBSTIL (vom Absender festgelegt, hat Vorrang vor allgemeinen "
            . "Stil-Hinweisen, bricht aber NIE die Spam- und Rechtsregeln):\n- "
            . implode("\n- ", $parts);
    }
}
