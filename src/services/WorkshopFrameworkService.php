<?php
/**
 * glulando.de — Workshop Framework Service v1.0
 * Waehlt automatisch das beste Workshop-Muster basierend auf:
 * - Zielgruppe (Einsteiger/Fortgeschritten/Profis)
 * - Nische (Fitness, Business, Mindset, Tech...)
 * - Preisstufe (guenstig = Quick Win, teuer = Deep Dive)
 * - Kurs-Komplexitaet (Lektionen-Anzahl)
 *
 * 6 bewährte Frameworks:
 * 1. PAS         — Problem → Agitate → Solve (Einsteiger, Pain-driven)
 * 2. QUICK_WIN   — 3 sofortige Erfolge (niedrige Preisstufe, Vertrauensaufbau)
 * 3. TRANSFORM   — Vorher/Nachher Transformation (Fitness, Health, Lifestyle)
 * 4. CASE_STUDY  — Echte Beispiele + Daten (Business, Finance, B2B)
 * 5. MASTERCLASS — Deep-Dive fuer Fortgeschrittene (teure Kurse, 50+ Min)
 * 6. BREAKTHROUGH — Glaubenssaetze sprengen (Mindset, Coaching, Personal Dev)
 */

namespace Glulando\Services;

class WorkshopFrameworkService
{
    /** Frameworks mit Erkennungsregeln */
    private const FRAMEWORKS = [
        'PAS' => [
            'name'     => 'Problem-Agitate-Solve',
            'best_for' => 'Einsteiger mit klarem Schmerzpunkt',
            'niches'   => ['abnehm','weight','diet','schulden','debt','stress','angst','anxiety','schlaf','sleep','rauchen','smoking','prokrastin'],
            'audience' => ['einsteiger','beginner','anfaenger','newbie','starter'],
            'max_price'=> 147,
        ],
        'QUICK_WIN' => [
            'name'     => 'Quick-Win Workshop',
            'best_for' => 'Schnelle Ergebnisse, Vertrauensaufbau',
            'niches'   => ['produktiv','productivity','social media','instagram','tiktok','pinterest','canva','excel','notion'],
            'audience' => ['einsteiger','beginner','alle','everyone','starter'],
            'max_price'=> 97,
        ],
        'TRANSFORM' => [
            'name'     => 'Transformation Blueprint',
            'best_for' => 'Vorher/Nachher Story mit klaren Schritten',
            'niches'   => ['fitness','sport','workout','yoga','ernaehrung','nutrition','kochen','cooking','gesund','health','beauty','skincare','lifestyle'],
            'audience' => [],
            'max_price'=> 297,
        ],
        'CASE_STUDY' => [
            'name'     => 'Case Study Framework',
            'best_for' => 'Datengetrieben, B2B, ROI-fokussiert',
            'niches'   => ['business','marketing','ads','funnel','seo','ecommerce','dropshipping','amazon','invest','aktien','stock','crypto','immobilien','real estate','freelanc','agentur','agency','saas','b2b'],
            'audience' => ['fortgeschritten','advanced','unternehmer','entrepreneur','business'],
            'max_price'=> 999,
        ],
        'MASTERCLASS' => [
            'name'     => 'Expert Masterclass',
            'best_for' => 'Tiefe Expertise, Premium-Kurse, lange Workshops',
            'niches'   => [],
            'audience' => ['fortgeschritten','advanced','profi','professional','expert'],
            'min_price'=> 197,
            'min_lessons' => 10,
        ],
        'BREAKTHROUGH' => [
            'name'     => 'Breakthrough Framework',
            'best_for' => 'Glaubenssaetze aufbrechen, Mindset-Shift',
            'niches'   => ['mindset','persoenlichkeit','personality','selbstbewusst','confidence','motivation','meditation','achtsamkeit','mindfulness','coach','life','glueck','happiness','beziehung','relationship','kommunikation'],
            'audience' => [],
            'max_price'=> 497,
        ],
    ];

    /**
     * Bestes Framework automatisch waehlen
     */
    public static function detect(string $niche, string $audience, float $price, int $lessons): string
    {
        $scores = [];
        $nicheLower = mb_strtolower($niche . ' ' . $audience);

        foreach (self::FRAMEWORKS as $key => $fw) {
            $score = 0;

            // Nischen-Match
            foreach ($fw['niches'] ?? [] as $kw) {
                if (str_contains($nicheLower, $kw)) { $score += 3; break; }
            }

            // Audience-Match
            foreach ($fw['audience'] ?? [] as $kw) {
                if (str_contains($nicheLower, $kw)) { $score += 2; break; }
            }

            // Preis-Match
            if (isset($fw['max_price']) && $price > 0 && $price <= $fw['max_price']) $score += 1;
            if (isset($fw['min_price']) && $price >= $fw['min_price']) $score += 2;

            // Lektionen-Match
            if (isset($fw['min_lessons']) && $lessons >= $fw['min_lessons']) $score += 2;

            $scores[$key] = $score;
        }

        arsort($scores);
        $best = array_key_first($scores);

        // Fallback: wenn kein Score > 0, nimm PAS (universell)
        return ($scores[$best] ?? 0) > 0 ? $best : 'PAS';
    }

    /**
     * Framework-spezifische Skript-Struktur als Prompt-Block
     */
    public static function getStructurePrompt(string $framework, int $targetMin, string $lang = 'de'): string
    {
        $isEn = $lang === 'en';
        $tipCount = $targetMin <= 35 ? 3 : ($targetMin <= 50 ? 4 : 5);

        return match ($framework) {

            'PAS' => self::buildBlock($isEn, 'Problem-Agitate-Solve', [
                ['2-3 min', $isEn ? 'THE PROBLEM — Name the exact pain point. Be specific, use real scenarios the viewer recognizes.' : 'DAS PROBLEM — Benenne den exakten Schmerzpunkt. Sei spezifisch, nutze Szenarien die der Zuschauer kennt.'],
                ['3-4 min', $isEn ? 'AGITATE — Make the pain FELT. What happens if they do nothing? Show consequences, frustration, missed opportunities.' : 'VERSTAERKEN — Mach den Schmerz SPUERBAR. Was passiert wenn sie nichts aendern? Zeige Konsequenzen, Frust, verpasste Chancen.'],
                ["{$tipCount}x 5-7 min", $isEn ? "SOLVE — {$tipCount} concrete solutions they can implement TODAY. Each tip = one small win." : "LOESEN — {$tipCount} konkrete Loesungen die sie HEUTE umsetzen koennen. Jeder Tipp = ein kleiner Erfolg."],
                ['2-3 min', $isEn ? 'BRIDGE — These tips are the first step. The course goes 10x deeper. Natural transition to pitch.' : 'BRUECKE — Diese Tipps sind der Anfang. Der Kurs geht 10x tiefer. Natuerlicher Uebergang zum Pitch.'],
                ['3-4 min', $isEn ? 'PITCH — Show what the course covers, reference specific lessons. No pressure, just logical next step.' : 'PITCH — Zeige was der Kurs abdeckt, nenne konkrete Lektionen. Kein Druck, nur logischer naechster Schritt.'],
            ]),

            'QUICK_WIN' => self::buildBlock($isEn, 'Quick-Win Workshop', [
                ['1-2 min', $isEn ? 'PROMISE — "In the next X minutes you will have 3 results you can use immediately."' : 'VERSPRECHEN — "In den naechsten X Minuten hast du 3 Ergebnisse die du sofort nutzen kannst."'],
                ['8-10 min', $isEn ? 'WIN #1 — Walk through step by step. Viewer should have a tangible result after this section.' : 'ERFOLG #1 — Schritt fuer Schritt durchgehen. Zuschauer hat nach dieser Sektion ein greifbares Ergebnis.'],
                ['8-10 min', $isEn ? 'WIN #2 — Second quick win, builds on the first. Slightly more advanced.' : 'ERFOLG #2 — Zweiter Quick Win, baut auf dem ersten auf. Etwas fortgeschrittener.'],
                ['8-10 min', $isEn ? 'WIN #3 — Third win, the "aha moment". This is where they realize the full potential.' : 'ERFOLG #3 — Dritter Win, der "Aha-Moment". Hier erkennen sie das volle Potenzial.'],
                ['3-4 min', $isEn ? 'PITCH — "You just got 3 wins in X minutes. Imagine what the full course gives you in Y lessons."' : 'PITCH — "Du hast gerade 3 Erfolge in X Minuten erreicht. Stell dir vor was der volle Kurs dir in Y Lektionen gibt."'],
            ]),

            'TRANSFORM' => self::buildBlock($isEn, 'Transformation Blueprint', [
                ['2-3 min', $isEn ? 'BEFORE — Paint the "before" picture. Where is the viewer right now? Be empathetic, not judgmental.' : 'VORHER — Male das "Vorher"-Bild. Wo steht der Zuschauer jetzt? Empathisch, nicht wertend.'],
                ['2-3 min', $isEn ? 'AFTER — Paint the vivid "after" picture. What does life look like after the transformation? Be specific and emotional.' : 'NACHHER — Male das lebhafte "Nachher"-Bild. Wie sieht das Leben nach der Transformation aus? Spezifisch und emotional.'],
                ["{$tipCount}x 5-8 min", $isEn ? "THE STEPS — {$tipCount} transformation steps in order. Each step is a milestone on the journey." : "DIE SCHRITTE — {$tipCount} Transformations-Schritte in Reihenfolge. Jeder Schritt ist ein Meilenstein auf dem Weg."],
                ['2-3 min', $isEn ? 'PROOF — Share a transformation example (real or composite). Show it works.' : 'BEWEIS — Teile ein Transformations-Beispiel. Zeige dass es funktioniert.'],
                ['3-5 min', $isEn ? 'PITCH — "These are the first steps. The course is your complete transformation roadmap."' : 'PITCH — "Das sind die ersten Schritte. Der Kurs ist deine komplette Transformations-Roadmap."'],
            ]),

            'CASE_STUDY' => self::buildBlock($isEn, 'Case Study Framework', [
                ['2-3 min', $isEn ? 'CONTEXT — Set the scene. What market/industry? What challenge? Use numbers.' : 'KONTEXT — Setze die Szene. Welcher Markt? Welche Herausforderung? Nutze Zahlen.'],
                ['3-4 min', $isEn ? 'THE CASE — Walk through a real example. Show the starting point, the strategy, and the result with specific metrics.' : 'DER FALL — Gehe ein reales Beispiel durch. Ausgangslage, Strategie, Ergebnis mit konkreten Zahlen.'],
                ["{$tipCount}x 5-7 min", $isEn ? "KEY LEARNINGS — {$tipCount} takeaways from the case study. Each one = an applicable strategy." : "ERKENNTNISSE — {$tipCount} Learnings aus der Case Study. Jedes = eine anwendbare Strategie."],
                ['2-3 min', $isEn ? 'ROI CALCULATION — Help them calculate their own potential ROI. Make it tangible.' : 'ROI-RECHNUNG — Hilf ihnen ihren eigenen ROI zu kalkulieren. Mach es greifbar.'],
                ['3-5 min', $isEn ? 'PITCH — "This case study is one example. The course covers X more strategies with templates."' : 'PITCH — "Diese Case Study ist ein Beispiel. Der Kurs behandelt X weitere Strategien mit Vorlagen."'],
            ]),

            'MASTERCLASS' => self::buildBlock($isEn, 'Expert Masterclass', [
                ['3-4 min', $isEn ? 'EXPERT INTRO — Establish credibility. What makes this knowledge valuable? Set expectations high.' : 'EXPERTEN-INTRO — Glaubwuerdigkeit aufbauen. Was macht dieses Wissen wertvoll? Hohe Erwartungen setzen.'],
                ['5-7 min', $isEn ? 'DEEP CONCEPT — Explain one advanced concept in depth. Use analogies and frameworks.' : 'TIEFES KONZEPT — Erklaere ein fortgeschrittenes Konzept in der Tiefe. Nutze Analogien und Frameworks.'],
                ["{$tipCount}x 6-10 min", $isEn ? "ADVANCED STRATEGIES — {$tipCount} expert-level strategies. Show nuance, edge cases, and pro tips." : "PROFI-STRATEGIEN — {$tipCount} Experten-Strategien. Zeige Nuancen, Sonderfaelle und Profi-Tipps."],
                ['3-4 min', $isEn ? 'COMMON MISTAKES — What even experienced people get wrong. This builds massive trust.' : 'HAEUFIGE FEHLER — Was selbst Erfahrene falsch machen. Das baut enormes Vertrauen auf.'],
                ['4-5 min', $isEn ? 'PITCH — Position the course as the complete system. Reference specific advanced modules.' : 'PITCH — Positioniere den Kurs als komplettes System. Nenne konkrete Profi-Module.'],
            ]),

            'BREAKTHROUGH' => self::buildBlock($isEn, 'Breakthrough Framework', [
                ['2-3 min', $isEn ? 'THE BELIEF — Name the limiting belief most viewers hold. Be direct but compassionate.' : 'DER GLAUBENSSATZ — Benenne den limitierenden Glaubenssatz den die meisten Zuschauer haben. Direkt aber mitfuehlend.'],
                ['3-4 min', $isEn ? 'THE EVIDENCE — Show why this belief is FALSE. Use science, examples, or logic to crack it open.' : 'DER BEWEIS — Zeige warum dieser Glaubenssatz FALSCH ist. Nutze Wissenschaft, Beispiele oder Logik.'],
                ['3-4 min', $isEn ? 'THE REFRAME — Replace with a new, empowering belief. Make them FEEL the shift.' : 'DAS REFRAMING — Ersetze mit einem neuen, staerkenden Glaubenssatz. Lass sie den Shift FUEHLEN.'],
                ["{$tipCount}x 5-7 min", $isEn ? "ACTION STEPS — {$tipCount} exercises to anchor the new belief. Journaling, visualization, or micro-habits." : "AKTIONS-SCHRITTE — {$tipCount} Uebungen um den neuen Glaubenssatz zu verankern. Journaling, Visualisierung oder Micro-Habits."],
                ['3-5 min', $isEn ? 'PITCH — "This is one breakthrough. The course guides you through the complete transformation."' : 'PITCH — "Das ist ein Durchbruch. Der Kurs fuehrt dich durch die komplette Transformation."'],
            ]),

            default => self::buildBlock($isEn, 'Workshop', [
                ['2-3 min', $isEn ? 'Introduction and overview' : 'Einfuehrung und Ueberblick'],
                ["{$tipCount}x 5-8 min", $isEn ? "{$tipCount} practical tips" : "{$tipCount} praktische Tipps"],
                ['2-3 min', $isEn ? 'Summary' : 'Zusammenfassung'],
                ['3-5 min', $isEn ? 'Course pitch' : 'Kurs-Pitch'],
            ]),
        };
    }

    /** Framework-Name fuer Logging/Display */
    public static function getName(string $key): string
    {
        return self::FRAMEWORKS[$key]['name'] ?? $key;
    }

    private static function buildBlock(bool $isEn, string $name, array $sections): string
    {
        $label = $isEn ? 'FRAMEWORK' : 'MUSTER';
        $block = "{$label}: {$name}\n\n";
        $block .= ($isEn ? "STRUCTURE (follow this EXACTLY):" : "STRUKTUR (folge diesem Muster GENAU):") . "\n";
        foreach ($sections as $i => $s) {
            $num = $i + 1;
            $block .= "{$num}. [{$s[0]}] {$s[1]}\n";
        }
        $block .= "\n" . ($isEn
            ? "IMPORTANT: Follow the framework structure above precisely. Each section must be clearly separated in the script."
            : "WICHTIG: Folge der Struktur oben praezise. Jede Sektion muss klar getrennt sein im Skript.");
        return $block;
    }
}
