<?php
/**
 * ContentPromptTemplates v1.0
 * Step 1: Mehrstufige Generierung — nie alles in einem Prompt.
 *
 * Kurs = Transformation (Punkt A → Punkt B)
 * Webinar = Conversion (Aufmerksamkeit → Kauf)
 *
 * Pipeline: Struktur → Review → Pro-Modul-Content → Self-Check
 */

namespace Glulando\Services;

class ContentPromptTemplates
{
    // ═══════════════════════════════════════════════════════════
    //  VIDEOKURS — TRANSFORMATION
    // ═══════════════════════════════════════════════════════════

    /**
     * Schritt 1: Nur Struktur generieren — kein Content.
     * Admin prueft und passt an, DANN wird pro Modul generiert.
     */
    public static function courseStructure(array $ctx): array
    {
        $niche = $ctx['niche'] ?? 'Online Business';
        $topic = $ctx['topic'] ?? '';
        $audience = $ctx['audience'] ?? '';
        $pointA = $ctx['point_a'] ?? 'Anfaenger ohne Erfahrung';
        $pointB = $ctx['point_b'] ?? 'Kann das Thema selbststaendig anwenden';
        $modules = (int)($ctx['modules'] ?? 5);
        $ragCtx = $ctx['rag_context'] ?? '';
        $examples = $ctx['examples'] ?? '';

        $system = "Du bist ein Kurs-Architekt der transformative Videokurse designt.
Dein Prinzip: Jeder Kurs fuehrt den Teilnehmer von Punkt A (Problem/Ausgangslage)
zu Punkt B (konkretes Ergebnis/Transformation).

REGELN:
- Jedes Modul hat EIN klares Micro-Ergebnis
- Die Module bauen logisch aufeinander auf
- Modul 1 ist immer ein Mindset-Shift (Warum das Alte nicht funktioniert)
- Das letzte Modul ist immer Integration/Umsetzung
- Antworte NUR mit validem JSON, kein Markdown";

        $user = "Erstelle die STRUKTUR (noch keine Skripte!) fuer einen {$modules}-Modul Videokurs.

KONTEXT:
- Thema: {$topic}
- Nische: {$niche}
- Zielgruppe: {$audience}
- Punkt A (Ausgangslage): {$pointA}
- Punkt B (Transformation): {$pointB}"
. ($ragCtx ? "\n\nADMIN-EIGENER CONTENT (Tonalitaet + Begriffe uebernehmen):\n{$ragCtx}" : '')
. ($examples ? "\n\nBEWAEHRTE STRUKTUREN IN DIESER NISCHE:\n{$examples}" : '') . "

JSON-FORMAT:
{
  \"title\": \"Kurstitel\",
  \"subtitle\": \"Untertitel mit Transformation\",
  \"point_a\": \"Ausgangslage in 1 Satz\",
  \"point_b\": \"Ergebnis in 1 Satz\",
  \"modules\": [
    {
      \"nr\": 1,
      \"title\": \"Modultitel\",
      \"micro_result\": \"Was der Teilnehmer NACH diesem Modul kann/weiss\",
      \"type\": \"mindset|wissen|umsetzung|integration\",
      \"lessons\": [
        {\"title\": \"Lektionstitel\", \"duration_min\": 8, \"key_takeaway\": \"...\"}
      ]
    }
  ],
  \"transformation_summary\": \"Gesamte Transformation in 2 Saetzen\"
}";

        return ['system' => $system, 'user' => $user, 'step' => 'structure'];
    }

    /**
     * Schritt 2: Skript fuer EINE Lektion generieren.
     * Wird pro Lektion aufgerufen — nicht alles auf einmal.
     */
    public static function courseLesson(array $ctx): array
    {
        $courseTitle = $ctx['course_title'] ?? '';
        $moduleTitle = $ctx['module_title'] ?? '';
        $lessonTitle = $ctx['lesson_title'] ?? '';
        $microResult = $ctx['micro_result'] ?? '';
        $prevLesson = $ctx['prev_lesson_summary'] ?? '';
        $nextLesson = $ctx['next_lesson_title'] ?? '';
        $ragCtx = $ctx['rag_context'] ?? '';
        $tone = $ctx['tone'] ?? 'professionell, motivierend, klar';
        $duration = (int)($ctx['duration_min'] ?? 8);
        $wordCount = $duration * 150; // ~150 Woerter/Min gesprochen

        $system = "Du schreibst Videokurs-Skripte die transformieren.
Jedes Skript folgt dieser Struktur:
1. HOOK (15 Sek) — Warum ist diese Lektion wichtig? Was aendert sich?
2. PROBLEM (1 Min) — Wo steht der Teilnehmer, was funktioniert nicht?
3. LOESUNG (Hauptteil) — Konkretes Wissen + Beispiele + Schritte
4. UMSETZUNG (2 Min) — Was soll der Teilnehmer JETZT tun?
5. BRIDGE (15 Sek) — Ueberleitung zur naechsten Lektion

Tonalitaet: {$tone}
Ziel-Laenge: ca. {$wordCount} Woerter ({$duration} Minuten)
Schreibe als durchgehendes Sprechskript — keine Aufzaehlungen, kein Markdown.";

        $user = "Schreibe das Skript fuer diese Lektion:

KURS: {$courseTitle}
MODUL: {$moduleTitle}
LEKTION: {$lessonTitle}
MICRO-ERGEBNIS: {$microResult}"
. ($prevLesson ? "\nVORHERIGE LEKTION (kurz): {$prevLesson}" : '')
. ($nextLesson ? "\nNAECHSTE LEKTION: {$nextLesson}" : '')
. ($ragCtx ? "\n\nADMIN-EIGENER CONTENT ZUM THEMA:\n{$ragCtx}" : '') . "

Antworte NUR mit dem Skript-Text. Kein JSON, keine Ueberschriften.";

        return ['system' => $system, 'user' => $user, 'step' => 'lesson_script'];
    }

    // ═══════════════════════════════════════════════════════════
    //  WEBINAR — CONVERSION
    // ═══════════════════════════════════════════════════════════

    /**
     * Schritt 1: Webinar-Struktur mit Timing + Conversion-Elementen.
     */
    public static function webinarStructure(array $ctx): array
    {
        $topic = $ctx['topic'] ?? '';
        $product = $ctx['product'] ?? '';
        $price = $ctx['price'] ?? '';
        $audience = $ctx['audience'] ?? '';
        $duration = (int)($ctx['duration_min'] ?? 45);
        $ragCtx = $ctx['rag_context'] ?? '';
        $examples = $ctx['examples'] ?? '';

        $contentMin = (int)($duration * 0.65);
        $pitchMin = $duration - $contentMin;

        $system = "Du bist ein Webinar-Stratege der hochkonvertierende Webinare designt.

WEBINAR-FRAMEWORK (bewahrt):
1. HOOK (0-3 Min) — Aufmerksamkeit, grosses Versprechen, Qualifikation
2. STORY (3-8 Min) — Persoenliche Geschichte, Identifikation, Glaubwuerdigkeit
3. CONTENT — 3 Geheimnisse/Mythen (je 8-12 Min):
   - Geheimnis 1: Belief-Shift (Warum das Alte nicht funktioniert)
   - Geheimnis 2: Methoden-Shift (Was stattdessen funktioniert)
   - Geheimnis 3: Ergebnis-Proof (Wie andere es geschafft haben)
4. TRANSITION (2 Min) — Bruecke vom Content zum Angebot
5. STACK/OFFER ({$pitchMin} Min) — Angebot aufbauen, Wert stapeln
6. CLOSE (3 Min) — Verknappung, Garantie, CTA

Content:Pitch Ratio = {$contentMin}:{$pitchMin} Minuten
CTA-Reveal: ab Minute {$contentMin} (NICHT vorher!)
Antworte NUR mit validem JSON.";

        $user = "Erstelle die WEBINAR-STRUKTUR fuer:

THEMA: {$topic}
PRODUKT: {$product}
PREIS: {$price}
ZIELGRUPPE: {$audience}
DAUER: {$duration} Minuten"
. ($ragCtx ? "\n\nADMIN-EIGENER CONTENT:\n{$ragCtx}" : '')
. ($examples ? "\n\nBEWAEHRTE WEBINAR-STRUKTUREN:\n{$examples}" : '') . "

JSON-FORMAT:
{
  \"title\": \"Webinar-Titel (neugierig machend)\",
  \"subtitle\": \"Untertitel mit Versprechen\",
  \"duration_min\": {$duration},
  \"cta_reveal_minute\": {$contentMin},
  \"sections\": [
    {
      \"type\": \"hook|story|secret_1|secret_2|secret_3|transition|stack|close\",
      \"title\": \"Abschnittstitel\",
      \"start_min\": 0,
      \"end_min\": 3,
      \"goal\": \"Was dieser Abschnitt beim Zuschauer bewirken soll\",
      \"key_points\": [\"Punkt 1\", \"Punkt 2\"],
      \"emotional_trigger\": \"neugier|identifikation|aha|verlangen|dringlichkeit\"
    }
  ],
  \"offer_stack\": [
    {\"item\": \"Hauptprodukt\", \"value\": \"€...\"},
    {\"item\": \"Bonus 1\", \"value\": \"€...\"}
  ],
  \"total_value\": \"€...\",
  \"actual_price\": \"{$price}\",
  \"guarantee\": \"Art der Garantie\",
  \"scarcity\": \"Verknappungs-Element\"
}";

        return ['system' => $system, 'user' => $user, 'step' => 'structure'];
    }

    /**
     * Schritt 2: Skript fuer EINEN Webinar-Abschnitt.
     */
    public static function webinarSection(array $ctx): array
    {
        $webinarTitle = $ctx['webinar_title'] ?? '';
        $sectionType = $ctx['section_type'] ?? '';
        $sectionTitle = $ctx['section_title'] ?? '';
        $goal = $ctx['goal'] ?? '';
        $keyPoints = implode(', ', $ctx['key_points'] ?? []);
        $emotionalTrigger = $ctx['emotional_trigger'] ?? '';
        $durationMin = (int)($ctx['duration_min'] ?? 10);
        $ragCtx = $ctx['rag_context'] ?? '';
        $tone = $ctx['tone'] ?? 'authentisch, energetisch, ueberzeugend';
        $wordCount = $durationMin * 150;

        $system = "Du schreibst Webinar-Skripte die verkaufen.
Tonalitaet: {$tone}
Emotional Trigger dieses Abschnitts: {$emotionalTrigger}
Ziel-Laenge: ca. {$wordCount} Woerter ({$durationMin} Minuten)
Schreibe als durchgehendes Sprechskript — wie ein natuerlicher Vortrag.
Baue Interaktions-Momente ein ('Schreibt mal in den Chat...').";

        $user = "Schreibe das Skript fuer diesen Webinar-Abschnitt:

WEBINAR: {$webinarTitle}
ABSCHNITT: {$sectionTitle} (Typ: {$sectionType})
ZIEL: {$goal}
KERNPUNKTE: {$keyPoints}"
. ($ragCtx ? "\n\nADMIN-CONTENT ZUM THEMA:\n{$ragCtx}" : '') . "

Antworte NUR mit dem Skript-Text.";

        return ['system' => $system, 'user' => $user, 'step' => 'section_script'];
    }
}
