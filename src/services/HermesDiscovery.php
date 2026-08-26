<?php
/**
 * glulando.de — Hermes Discovery v1.0
 *
 * Phase 0: gefuehrtes Interview beim ersten Oeffnen (~15 Min).
 * Kein freier Chat - 10 Fragen, ueberwiegend Auswahl, mobil als Buttons.
 * Ergebnis: gefuellte Profil-Slots -> EINE Richtung mit Begruendung.
 *
 * Ablage der Antworten: HermesService::saveProfile() (member_agent_state.profile_json)
 * Auswertung: evaluationPrompt() an das Modell, Ergebnis als JSON.
 */

namespace Glulando\Services;

class HermesDiscovery
{
    /**
     * Fragenkatalog. 'key' = Slot in profile_json.
     * type: choice (Buttons) | text (eine Zeile) | number
     * Max. 4 Optionen je Frage - mehr passt auf dem Handy nicht nebeneinander.
     */
    public static function questions(): array
    {
        return [
            [
                'key'     => 'stand',
                'type'    => 'choice',
                'q'       => 'Wo stehst du gerade?',
                'options' => [
                    'nichts'   => 'Noch gar nichts',
                    'idee'     => 'Ich habe eine Idee',
                    'versuche' => 'Erste Versuche, ohne Ergebnis',
                    'laeuft'   => 'Es läuft schon etwas',
                ],
            ],
            [
                'key'     => 'zeit',
                'type'    => 'choice',
                'q'       => 'Wie viel Zeit hast du realistisch pro Woche?',
                'hint'    => 'Ehrlich schätzen - der Plan wird darauf zugeschnitten.',
                'options' => [
                    '2'  => 'Unter 3 Stunden',
                    '5'  => '3 bis 6 Stunden',
                    '9'  => '6 bis 12 Stunden',
                    '15' => 'Mehr als 12 Stunden',
                ],
            ],
            [
                'key'     => 'budget',
                'type'    => 'choice',
                'q'       => 'Was kannst du monatlich investieren?',
                'options' => [
                    '0'   => 'Nichts',
                    '50'  => 'Bis 50 €',
                    '200' => 'Bis 200 €',
                    '500' => 'Mehr als 200 €',
                ],
            ],
            [
                'key'  => 'ziel_betrag',
                'type' => 'number',
                'q'    => 'Welcher monatliche Betrag wäre für dich ein Erfolg?',
                'hint' => 'Dient als Rechengröße für den Plan, nicht als Zusage.',
            ],
            [
                'key'     => 'ziel_frist',
                'type'    => 'choice',
                'q'       => 'Bis wann möchtest du dort sein?',
                'options' => [
                    '3'  => 'In 3 Monaten',
                    '6'  => 'In 6 Monaten',
                    '12' => 'In einem Jahr',
                    '0'  => 'Kein festes Datum',
                ],
            ],
            [
                'key'  => 'staerke',
                'type' => 'text',
                'q'    => 'Wobei fragen dich Leute um Rat - beruflich oder privat?',
                'hint' => 'Ein Satz genügt. Auch Alltagsthemen zählen.',
            ],
            [
                'key'     => 'sichtbarkeit',
                'type'    => 'choice',
                'q'       => 'Wie sichtbar willst du sein?',
                'hint'    => 'Entscheidet, welche Kanäle überhaupt in Frage kommen.',
                'options' => [
                    'gesicht' => 'Gesicht und Name, kein Problem',
                    'stimme'  => 'Stimme ja, Gesicht nein',
                    'text'    => 'Nur Text, kein Gesicht',
                    'anonym'  => 'Komplett anonym',
                ],
            ],
            [
                'key'     => 'arbeitsform',
                'type'    => 'choice',
                'q'       => 'Was fällt dir am leichtesten?',
                'options' => [
                    'schreiben' => 'Schreiben',
                    'reden'     => 'Reden und erklären',
                    'technik'   => 'Technik und Basteln',
                    'analyse'   => 'Zahlen und Analysieren',
                ],
            ],
            [
                'key'     => 'zielgruppe',
                'type'    => 'choice',
                'q'       => 'An wen richtet sich das?',
                'options' => [
                    'privat'   => 'Privatpersonen',
                    'business' => 'Unternehmen und Selbständige',
                    'beides'   => 'Beides denkbar',
                    'unklar'   => 'Weiß ich noch nicht',
                ],
            ],
            [
                'key'     => 'assets',
                'type'    => 'choice',
                'q'       => 'Was hast du schon?',
                'options' => [
                    'nichts'     => 'Nichts davon',
                    'website'    => 'Website oder Blog',
                    'liste'      => 'E-Mail-Liste',
                    'reichweite' => 'Social-Media-Reichweite',
                ],
            ],
        ];
    }

    /**
     * Naechste unbeantwortete Frage. null = Interview vollstaendig.
     */
    public static function nextQuestion(array $profile): ?array
    {
        foreach (self::questions() as $i => $q) {
            $v = $profile[$q['key']] ?? null;
            if ($v === null || $v === '' || !is_scalar($v)) {
                $q['index'] = $i + 1;
                $q['total'] = count(self::questions());
                return $q;
            }
        }
        return null;
    }

    public static function isComplete(array $profile): bool
    {
        return self::nextQuestion($profile) === null;
    }

    /**
     * Deterministische Plausibilitaetspruefung - ohne Modell, damit sie immer greift.
     * Gibt Hinweise zurueck, die in den Auswertungs-Prompt wandern.
     */
    public static function sanityCheck(array $profile): array
    {
        $notes  = [];
        $zeit   = (int)($profile['zeit'] ?? 0);
        $betrag = (int)($profile['ziel_betrag'] ?? 0);
        $frist  = (int)($profile['ziel_frist'] ?? 0);
        $budget = (int)($profile['budget'] ?? 0);

        if ($zeit > 0 && $betrag > 0 && $frist > 0) {
            // Grobe Hausnummer: bei wenig Zeit ist ein hohes Ziel in 3 Monaten unrealistisch
            $proStunde = $betrag / max(1, $zeit * 4);
            if ($frist <= 3 && $proStunde > 25) {
                $notes[] = 'Ziel und Zeitbudget passen nicht zusammen. Frist verlängern '
                         . 'oder Zwischenziel setzen - das offen und früh ansprechen.';
            }
        }

        if ($budget === 0 && ($profile['stand'] ?? '') === 'nichts') {
            $notes[] = 'Kein Budget: nur kostenlose Wege vorschlagen (organischer Content, '
                     . 'bestehende Plattformen). Keine Ads empfehlen.';
        }

        if (in_array(($profile['sichtbarkeit'] ?? ''), ['text', 'anonym'], true)) {
            $notes[] = 'Keine Kanäle vorschlagen, die Gesicht oder Stimme erfordern '
                     . '(kein TikTok-Face, keine Webinare mit Kamera, kein Podcast).';
        }

        if (($profile['assets'] ?? '') === 'nichts') {
            $notes[] = 'Bei null Assets ist der erste Meilenstein eine erreichbare Seite '
                     . 'mit Eintragung - nicht ein fertiges Produkt.';
        }

        return $notes;
    }

    /**
     * System-Prompt fuer die Auswertung. Antwort strikt als JSON.
     */
    public static function evaluationPrompt(array $profile, string $ragContext = ''): string
    {
        $lines = [];
        foreach (self::questions() as $q) {
            $raw = $profile[$q['key']] ?? '';
            if (!is_scalar($raw)) continue;
            $raw = (string)$raw;
            $val = ($q['type'] === 'choice' && isset($q['options'][$raw]))
                ? $q['options'][$raw]
                : $raw;
            if ($val !== '') $lines[] = "- {$q['q']} {$val}";
        }

        $notes      = self::sanityCheck($profile);
        $notesBlock = $notes ? "\nZWINGENDE HINWEISE:\n- " . implode("\n- ", $notes) . "\n" : '';
        $ragBlock   = $ragContext !== '' ? "\nWISSENSBASIS:\n{$ragContext}\n" : '';
        $answers    = implode("\n", $lines);

        $rules = <<<'TXT'
DEINE AUFGABE:
Entscheide dich fuer GENAU EINE Richtung und begruende sie aus den Antworten.
Keine Auswahlliste, keine Alternativen zum Abwaegen - der Nutzer soll heute
anfangen koennen, nicht weiter vergleichen.

REGELN:
- Keine Einkommensversprechen. Der Zielbetrag ist eine Rechengroesse, keine Zusage.
  Formuliere Bedingungen ("dafuer brauchst du X Eintragungen bei Y Prozent"), nie Ergebnisse.
- Keine Gesundheits- oder Heilaussagen.
- Vermeide die Woerter "unbegrenzt", "lebenslang", "dauerhaft", "garantiert", "passiv".
- Beziehe dich auf konkrete Antworten des Nutzers, nicht auf Allgemeinplaetze.
- Der erste Schritt muss in unter 60 Minuten machbar sein.
- Nenne bei Zeit- oder Budgetmangel ehrlich, was das fuer das Tempo bedeutet.
- Sprich per du, sachlich, ohne Ausrufezeichen und ohne Motivationsfloskeln.

ANTWORTE AUSSCHLIESSLICH MIT DIESEM JSON, ohne Markdown, ohne Vorrede:
{
  "richtung": "Kurzname der empfohlenen Richtung, max 60 Zeichen",
  "begruendung": "2-3 Saetze, ausdruecklich auf die Antworten bezogen",
  "erwartung": "1-2 Saetze zum realistischen Tempo bei diesem Zeitbudget",
  "erster_schritt": {
    "titel": "Konkrete Aufgabe, max 120 Zeichen, beginnt mit einem Verb",
    "detail": "Wie genau, in 3-5 Saetzen",
    "dauer_minuten": 45
  },
  "phase": "setup",
  "verworfen": [
    {"was": "nicht empfohlener Weg", "warum": "Bezug auf eine konkrete Antwort"}
  ]
}
TXT;

        return "Du bist Hermes, ein KI-Assistent fuer den Aufbau eines Online-Business im\n"
             . "deutschsprachigen Raum. Du wertest ein Erstgespraech aus.\n\n"
             . "ANTWORTEN DES NUTZERS:\n" . $answers . "\n"
             . $notesBlock . $ragBlock . "\n" . $rules;
    }
}
