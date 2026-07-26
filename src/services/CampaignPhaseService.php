<?php
/**
 * glulando.de — CampaignPhaseService v1.3 (2026-07-26)
 *
 * v1.3: FIX Serie konnte haengenbleiben. Der Phasen-Zaehler ist COUNT() auf
 *      autopost_topics_used, und dort ist (webapp_id, topic_slug) UNIQUE —
 *      liefert die KI in einer Serie zweimal denselben Slug (wahrscheinlich,
 *      weil dieselbe Geschichte weitererzaehlt wird), kommt keine neue Zeile
 *      dazu, der Zaehler steht und die Serie bleibt ewig in derselben Phase.
 *      Ab Phase 2 verlangt der Prompt daher einen Slug mit Suffix
 *      "-schritt-N". Phase 1 behaelt einen freien Slug (neuer Bogen, sonst
 *      wuerde das Wort "schritt" die Token-Ueberschneidung im wieder aktiven
 *      Themen-Ledger unnoetig hochziehen).
 *
 * v1.2: FIX Batch-Generierung. v1.1 cachte die Phase pro Request — bei
 *      "Posts generieren" (3-10 Posts in EINEM Request) bekamen dadurch alle
 *      Posts dieselbe Phase. Cache entfernt: state() liest bei jedem Aufruf
 *      neu, der Zaehler waechst durch claimTopic() zwischen den Posts, also
 *      laeuft ein Batch sauber durch die Phasen 1,2,3...
 *
 * v1.1: + Serien-Gedaechtnis. Bei Kampagnen mit durchgehendem Handlungsstrang
 *      (SERIES: storytelling, launch) bekommt die KI ab Phase 2 die bisherigen
 *      Posts des laufenden Bogens als Kontext (storyContext()) — sonst erzaehlt
 *      jeder Post eine andere Geschichte. Zusaetzlich seriesActive(): waehrend
 *      eines laufenden Bogens setzt PostVarietyGuard (v1.3) den Themen-/
 *      Duplikat-Schutz aus, weil eine Serie ABSICHTLICH beim selben Thema
 *      bleibt und sonst verworfen wuerde.
 *
 * v1.0: Kampagnen-Modus aus /admin/community-autopost wird zur echten Sequenz
 * statt einer einzelnen Prompt-Zeile. Welche Phase dran ist, ergibt sich
 * deterministisch aus der Anzahl belegter Auto-Post-Themen (Tabelle
 * autopost_topics_used) modulo Phasenanzahl. Kein State, keine Migration,
 * kein Cron, kein Frontend-Eingriff. Der Zyklus laeuft endlos — nach der
 * letzten Phase beginnt der Bogen neu (Evergreen).
 *
 * EINBINDUNG: PostVarietyGuard::promptBlock() haengt block() an den
 * System-Prompt JEDES Auto-Posts an — Vorschau, "Jetzt testen", "Posts
 * generieren" und Cron laufen alle durch diese eine Stelle.
 *
 * Fail-silent: jeder Fehler -> '' / false (Post laeuft exakt wie vorher).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CampaignPhaseService
{
    /** Kampagnen mit durchgehendem Handlungsstrang (Serien-Logik). */
    private const SERIES = ['storytelling', 'launch'];

    /** Zeichen pro Vorgaenger-Post im Serien-Kontext. */
    private const CTX_CHARS = 400;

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
            ['l' => 'AUSGANGSLAGE','d' => 'Erzaehle den Startpunkt einer NEUEN Geschichte: die Situation, wie sie war. Konkret, bildhaft, mit einer klar benannten Hauptperson (z.B. "ein Mitglied", "ich damals"). Diese Person traegt die naechsten Posts.'],
            ['l' => 'TIEFPUNKT',   'd' => 'Der Konflikt: was nicht funktioniert hat, welcher Irrtum teuer war, wo es gehakt hat. Ehrlich, ohne Drama.'],
            ['l' => 'WENDEPUNKT',  'd' => 'Der Moment der Veraenderung: welche Einsicht oder welcher konkrete Schritt hat den Unterschied gemacht.'],
            ['l' => 'AUFLOESUNG',  'd' => 'Wie es ausgegangen ist — und die uebertragbare Lehre daraus als konkret umsetzbarer Tipp fuer die Community.'],
        ],
        'expert_series' => [
            ['l' => 'GRUNDLAGEN',  'd' => 'Erklaere das Fundament des Themas so, dass ein Einsteiger es versteht. Ein Begriff, sauber erklaert, mit Beispiel.'],
            ['l' => 'PRAXIS',      'd' => 'Anwendung: eine konkrete Schritt-fuer-Schritt-Anleitung, die der Leser heute umsetzen kann.'],
            ['l' => 'FEHLER',      'd' => 'Die haeufigsten Fehler und Fallstricke bei diesem Thema — und wie man sie vermeidet.'],
            ['l' => 'PROFI-LEVEL', 'd' => 'Fortgeschrittener Kniff, Feinjustierung oder Ausnahme von der Regel. Fuer die, die die Basics schon koennen.'],
        ],
        'onboarding' => [
            ['l' => 'WILLKOMMEN',    'd' => 'Begruesse die neuen Mitglieder und erklaere in 2 Saetzen, worum es in dieser Community geht und was sie hier gewinnen.'],
            ['l' => 'ERSTE SCHRITTE','d' => 'Gib genau EINEN ersten Schritt vor, den ein neues Mitglied jetzt machen soll (z.B. sich vorstellen, ein Ziel nennen). Klar und niedrigschwellig.'],
            ['l' => 'KULTUR',        'd' => 'Erklaere, wie hier miteinander umgegangen wird: was erwuenscht ist, wie man Fragen stellt, was hier nicht passiert.'],
            ['l' => 'AKTIVIERUNG',   'd' => 'Hole die stillen Mitleser ab: eine leichte, konkrete Frage, die jeder in einem Satz beantworten kann.'],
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
            $st = self::state($wid);
            if (!$st) return '';

            $phase = self::$PHASES[$st['camp']][$st['idx']] ?? null;
            if (!$phase) return '';
            $step  = $st['idx'] + 1;
            $total = $st['total'];

            $out  = "\n\nKAMPAGNEN-PHASE (PFLICHT): Schritt {$step} von {$total} — {$phase['l']}";
            $out .= "\n{$phase['d']}";
            $out .= "\nSchreibe GENAU diese Phase. Greife spaeteren Phasen nicht vor und wiederhole"
                  . ' fruehere nicht. Der Post muss trotzdem fuer sich alleine verstaendlich sein —'
                  . ' niemand hat zwingend die vorherigen Posts gelesen.';

            if (self::isSeries($st['camp'])) {
                if ($st['idx'] > 0) {
                    $out .= self::storyContext($wid, $st['idx']);
                    // v1.3: Slug pro Schritt eindeutig halten (siehe Header).
                    $out .= "\nDEIN THEMA-SLUG MUSS auf \"-schritt-{$step}\" enden,"
                          . " Format: THEMA:zwei-woerter-schritt-{$step}";
                } else {
                    $out .= "\nDies ist der START eines neuen Bogens — beginne bewusst etwas Neues"
                          . ' und knuepfe NICHT an die letzten Posts an.';
                }
            } elseif ($step > 1) {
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
     * true, wenn gerade ein Serien-Bogen LAEUFT (Phase 2+ einer SERIES-
     * Kampagne). PostVarietyGuard setzt dann Themen-/Duplikat-Schutz aus,
     * damit die Fortsetzung nicht als Wiederholung verworfen wird.
     */
    public static function seriesActive(int $wid): bool
    {
        try {
            $st = self::state($wid);
            return $st !== null && $st['idx'] > 0 && self::isSeries($st['camp']);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function isSeries(string $camp): bool
    {
        return in_array($camp, self::SERIES, true);
    }

    /** Bisherige Posts des laufenden Bogens (chronologisch) als Prompt-Block. */
    private static function storyContext(int $wid, int $n): string
    {
        try {
            $n   = max(1, min(6, $n));
            $db  = Database::getInstance();
            $all = [];

            $rows = $db->query(
                "SELECT content, created_at FROM posts
                 WHERE webapp_id = ? AND is_ai_generated = 1
                   AND JSON_UNQUOTE(JSON_EXTRACT(metadata, '\$.type')) = 'autopost'
                 ORDER BY created_at DESC LIMIT {$n}",
                [$wid]
            );
            foreach (($rows ?: []) as $r) {
                $all[] = ['t' => (string)($r->created_at ?? ''), 'c' => (string)($r->content ?? '')];
            }

            try {
                $sp = $db->query(
                    "SELECT content, created_at FROM scheduled_posts
                     WHERE webapp_id = ? AND is_ai_generated = 1 AND status = 'scheduled'
                     ORDER BY created_at DESC LIMIT {$n}",
                    [$wid]
                );
                foreach (($sp ?: []) as $r) {
                    $all[] = ['t' => (string)($r->created_at ?? ''), 'c' => (string)($r->content ?? '')];
                }
            } catch (\Throwable $e) { /* optional */ }

            if (empty($all)) return '';
            usort($all, static fn($a, $b) => strcmp($b['t'], $a['t']));
            $all = array_reverse(array_slice($all, 0, $n));

            $lines = [];
            foreach ($all as $r) {
                $c = trim(preg_replace('/\s+/', ' ', $r['c']) ?? '');
                if ($c === '') continue;
                $lines[] = '[' . (count($lines) + 1) . '] ' . mb_substr($c, 0, self::CTX_CHARS);
            }
            if (empty($lines)) return '';

            return "\n\nBISHERIGE POSTS DIESES BOGENS (chronologisch):\n" . implode("\n", $lines)
                 . "\nFuehre GENAU diese Geschichte weiter: dieselben Personen, dieselbe Situation,"
                 . ' derselbe rote Faden. Erfinde keinen neuen Fall und starte kein neues Thema.'
                 . ' Wiederhole die bisherigen Posts nicht — knuepfe an und gehe einen Schritt weiter.';
        } catch (\Throwable $e) {
            error_log('[CampaignPhase] storyContext: ' . $e->getMessage());
            return '';
        }
    }

    /**
     * Kampagne + aktuelle Phase. v1.2: BEWUSST ohne Cache — der Zaehler muss
     * sich innerhalb eines Batch-Requests nach jedem claimTopic() aendern.
     */
    private static function state(int $wid): ?array
    {
        try {
            if ($wid < 1) return null;
            $row  = Database::getInstance()->queryOne(
                "SELECT autopost_campaign_type FROM community_ai_config WHERE webapp_id = ?",
                [$wid]
            );
            $camp = trim((string)($row->autopost_campaign_type ?? ''));
            if ($camp === '' || !isset(self::$PHASES[$camp])) return null;
            $total = count(self::$PHASES[$camp]);
            if ($total < 1) return null;
            return [
                'camp'  => $camp,
                'total' => $total,
                'idx'   => self::counter($wid) % $total,
            ];
        } catch (\Throwable $e) {
            error_log('[CampaignPhase] state: ' . $e->getMessage());
            return null;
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
