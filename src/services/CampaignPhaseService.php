<?php
/**
 * glulando.de — CampaignPhaseService v1.0 (2026-07-26)
 *
 * PROBLEM: Der Kampagnen-Modus unter /admin/community-autopost war bisher nur
 * EINE Zeile im System-Prompt ("KAMPAGNEN-MODUS: ..."). Fuer Modi mit
 * Dramaturgie (Launch, Storytelling, Expert-Serie, Onboarding, 80/20) reicht
 * das nicht: jeder Post wird isoliert erzeugt, die KI weiss nicht, in welchem
 * Schritt der Serie sie steht -> keine echte Kampagne, nur ein Stil.
 *
 * LOESUNG: Feste Phasen pro Kampagne. Welche Phase dran ist, ergibt sich
 * deterministisch aus der Anzahl bereits belegter Auto-Post-Themen
 * (Tabelle autopost_topics_used) modulo Phasenanzahl. Der Zaehler waechst mit
 * jedem echten Auto-Post (insertPost) und jedem geplanten Post (generate),
 * also laufen Batch-Generierung UND Cron sauber durch die Phasen.
 *
 * Kein State, keine Migration, kein Cron, kein Frontend-Eingriff.
 * Der Zyklus laeuft endlos (nach der letzten Phase beginnt der Bogen neu) —
 * fuer eine Evergreen-Community gewollt.
 *
 * EINBINDUNG: PostVarietyGuard::promptBlock() (v1.2) haengt block() an den
 * System-Prompt JEDES Auto-Posts an — Vorschau, "Jetzt testen", "Posts
 * generieren" und Cron laufen alle durch diese eine Stelle.
 *
 * Fail-silent: jeder Fehler -> '' (Post wird exakt wie vorher erzeugt).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CampaignPhaseService
{
    /**
     * Kampagnen MIT Dramaturgie. Modi ohne Phasen (mixed, engagement) sind
     * bewusst NICHT enthalten -> block() liefert dort ''.
     * l = Label, d = Anweisung an die KI.
     */
    private static array $PHASES = [
        'launch' => [
            ['l' => 'TEASER',      'd' => 'Deute an, dass bald etwas kommt. Nenne das Problem, das es loest — aber noch NICHT den Namen und NICHT den Preis. Neugier erzeugen, nicht verkaufen.'],
            ['l' => 'REVEAL',      'd' => 'Loese die Ankuendigung auf: worum geht es konkret, fuer wen ist es, was aendert sich dadurch. Sachlich und konkret, kein Hype.'],
            ['l' => 'SOCIAL PROOF','d' => 'Zeige, dass es funktioniert: eine Erfahrung, ein typisches Ergebnis, ein haeufiger Einwand und die ehrliche Antwort darauf. Keine erfundenen Zahlen oder Testimonials.'],
            ['l' => 'LAST CALL',   'd' => 'Letzter Aufruf. Fasse den Nutzen in 2 Saetzen zusammen und mache einen klaren, ruhigen Call-to-Action. Kein kuenstlicher Druck, keine erfundene Deadline.'],
        ],
        'storytelling' => [
            ['l' => 'AUSGANGSLAGE','d' => 'Erzaehle den Startpunkt einer Geschichte: die Situation, wie sie war. Konkret, bildhaft, in der Ich- oder Beobachter-Perspektive.'],
            ['l' => 'TIEFPUNKT',   'd' => 'Der Konflikt: was nicht funktioniert hat, welcher Irrtum teuer war, wo es gehakt hat. Ehrlich, ohne Drama.'],
            ['l' => 'WENDEPUNKT',  'd' => 'Der Moment der Veraenderung: welche Einsicht oder welcher konkrete Schritt hat den Unterschied gemacht.'],
            ['l' => 'AUFLOESUNG',  'd' => 'Wie es ausgegangen ist — und die uebertragbare Lehre daraus als konkret umsetzbarer Tipp fuer die Community.'],
        ],
        'expert_series' => [
            ['l' => 'GRUNDLAGEN',      'd' => 'Erklaere das Fundament des Themas so, dass ein Einsteiger es versteht. Ein Begriff, sauber erklaert, mit Beispiel.'],
            ['l' => 'PRAXIS',          'd' => 'Anwendung: eine konkrete Schritt-fuer-Schritt-Anleitung, die der Leser heute umsetzen kann.'],
            ['l' => 'FEHLER',          'd' => 'Die haeufigsten Fehler und Fallstricke bei diesem Thema — und wie man sie vermeidet.'],
            ['l' => 'PROFI-LEVEL',     'd' => 'Fortgeschrittener Kniff, Feinjustierung oder Ausnahme von der Regel. Fuer die, die die Basics schon koennen.'],
        ],
        'onboarding' => [
            ['l' => 'WILLKOMMEN',   'd' => 'Begruesse die neuen Mitglieder und erklaere in 2 Saetzen, worum es in dieser Community geht und was sie hier gewinnen.'],
            ['l' => 'ERSTE SCHRITTE','d' => 'Gib genau EINEN ersten Schritt vor, den ein neues Mitglied jetzt machen soll (z.B. sich vorstellen, ein Ziel nennen). Klar und niedrigschwellig.'],
            ['l' => 'KULTUR',       'd' => 'Erklaere, wie hier miteinander umgegangen wird: was erwuenscht ist, wie man Fragen stellt, was hier nicht passiert.'],
            ['l' => 'AKTIVIERUNG',  'd' => 'Hole die stillen Mitleser ab: eine leichte, konkrete Frage, die jeder in einem Satz beantworten kann.'],
        ],
        // 80/20 als echter Rhythmus: 4 reine Mehrwert-Posts, dann 1 Empfehlung.
        'value_8020' => [
            ['l' => 'MEHRWERT 1/4', 'd' => 'Reiner Mehrwert. KEINE Produktempfehlung, kein Verkauf.'],
            ['l' => 'MEHRWERT 2/4', 'd' => 'Reiner Mehrwert, anderer Blickwinkel als zuletzt. KEINE Produktempfehlung.'],
            ['l' => 'MEHRWERT 3/4', 'd' => 'Reiner Mehrwert, gerne ein haeufiger Fehler oder eine Frage aus der Community. KEINE Produktempfehlung.'],
            ['l' => 'MEHRWERT 4/4', 'd' => 'Reiner Mehrwert. Bereite das Thema so auf, dass eine spaetere Empfehlung logisch anschliessen koennte — aber empfiehl JETZT nichts.'],
            ['l' => 'EMPFEHLUNG',   'd' => 'Jetzt ist der Empfehlungs-Post dran: zuerst Mehrwert, dann EINE sanfte, ehrliche Empfehlung. NUR wenn oben ein passendes Produkt aufgelistet ist — sonst schreibe einen normalen Mehrwert-Post ohne Empfehlung. Nichts erfinden.'],
        ],
    ];

    /**
     * Liefert den Phasen-Block fuer den System-Prompt — oder '' wenn die
     * Kampagne keine Phasen hat, die Config fehlt oder ein Fehler auftritt.
     */
    public static function block(int $wid): string
    {
        try {
            if ($wid < 1) return '';
            $row = Database::getInstance()->queryOne(
                "SELECT autopost_campaign_type FROM community_ai_config WHERE webapp_id = ?",
                [$wid]
            );
            $camp = trim((string)($row->autopost_campaign_type ?? ''));
            if ($camp === '' || !isset(self::$PHASES[$camp])) return '';

            $phases = self::$PHASES[$camp];
            $total  = count($phases);
            if ($total < 1) return '';
            $idx    = self::counter($wid) % $total;
            $phase  = $phases[$idx];
            $step   = $idx + 1;

            $out  = "\n\nKAMPAGNEN-PHASE (PFLICHT): Schritt {$step} von {$total} — {$phase['l']}";
            $out .= "\n{$phase['d']}";
            $out .= "\nSchreibe GENAU diese Phase. Greife spaeteren Phasen nicht vor und wiederhole"
                  . ' fruehere nicht. Der Post muss trotzdem fuer sich alleine verstaendlich sein —'
                  . ' niemand hat zwingend die vorherigen Posts gelesen.';
            if ($step > 1) {
                $out .= "\nEin kurzer Anschluss an die Serie ist erlaubt (max. ein Halbsatz),"
                      . ' aber kein Rueckblick-Absatz und keine Nummerierung im Text.';
            }
            return $out;
        } catch (\Throwable $e) {
            error_log('[CampaignPhase] ' . $e->getMessage());
            return '';
        }
    }

    /**
     * Fortschrittszaehler = Anzahl belegter Auto-Post-Themen dieser Community.
     * Waechst bei jedem erzeugten Auto-Post (PostVarietyGuard::claimTopic).
     */
    private static function counter(int $wid): int
    {
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT COUNT(*) AS c FROM autopost_topics_used WHERE webapp_id = ?",
                [$wid]
            );
            return $r ? max(0, (int)$r->c) : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
