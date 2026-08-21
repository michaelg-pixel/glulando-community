<?php
/**
 * glulando.de — WelcomePostVariants v1.0 (21.08.2026)
 * Liefert abwechselnde Texte fuer den Day-0-Willkommens-Post
 * (OnboardingSequenceService::day0CommunityWelcome).
 *
 * Grund: Bisher war jeder Willkommens-Post wortgleich. Bei mehreren
 * Neuanmeldungen am Tag stehen identische Posts untereinander im Feed
 * -> wirkt automatisiert. Rotation ueber $seed (Anzahl bisheriger
 * Day-0-Posts der Webapp) => zwei aufeinanderfolgende Posts sind nie gleich.
 *
 * Bewusst OHNE KI-Call: kostenlos, keine Latenz, kein Fehlerrisiko im Cron.
 */

namespace Glulando\Services;

class WelcomePostVariants
{
    /**
     * @param string $memberName Vorname des neuen Members (ohne @)
     * @param string $agentName  Anzeigename des begruessenden Experten
     * @param string $specList   Kommaliste der Community-Fachgebiete
     * @param int    $seed       Rotationszaehler (>= 0)
     */
    public static function build(string $memberName, string $agentName, string $specList, int $seed = 0): string
    {
        $vars = [
            '{name}'  => $memberName,
            '{agent}' => $agentName,
            '{specs}' => $specList,
        ];

        $templates = self::templates();
        $idx = abs($seed) % count($templates);

        return strtr($templates[$idx], $vars);
    }

    /** @return string[] */
    private static function templates(): array
    {
        return [
            // 1 — Checkliste (Original-Stil)
            "@{name} Herzlich willkommen in der Community! 🎉\n\n"
            . "Ich bin {agent} — schön, dass du da bist.\n\n"
            . "**Was du hier direkt machen kannst:**\n"
            . "✅ Schreib einfach, was dich gerade beschäftigt — unsere Experten antworten dir\n"
            . "✅ Stell eine Frage und bekomme einen konkreten Plan\n"
            . "✅ Hol dir ein Template, eine Vorlage oder eine Berechnung\n"
            . "✅ Nutze den KI-Coach-Chat für persönliche Begleitung\n\n"
            . "**Unsere Experten hier:** {specs}\n\n"
            . "Worüber möchtest du als Erstes sprechen? 👇",

            // 2 — kurz & persoenlich
            "Schön, dass du da bist, @{name}! 👋\n\n"
            . "Ich bin {agent} und begleite dich hier am Anfang.\n\n"
            . "Der schnellste Start: Schreib in einem Satz, woran du gerade arbeitest — "
            . "dann bekommst du direkt eine konkrete Antwort von uns.\n\n"
            . "Also: Wo stehst du aktuell? 💬",

            // 3 — Frage-fokussiert
            "@{name} ist neu hier — willkommen! 🙌\n\n"
            . "Ich bin {agent}. Damit du nicht bei null anfängst, eine Mini-Aufgabe:\n\n"
            . "👉 Was ist dein Ziel für die nächsten 30 Tage?\n"
            . "👉 Was hält dich aktuell am meisten auf?\n\n"
            . "Antworte einfach unter diesem Post. Unsere Experten ({specs}) lesen mit "
            . "und geben dir eine Einschätzung.",

            // 4 — Insider-Tipp
            "Willkommen an Bord, @{name}! 🚀\n\n"
            . "{agent} hier. Ein Tipp, den die meisten erst nach Wochen entdecken:\n\n"
            . "Du kannst hier nicht nur mitlesen — du kannst konkrete Arbeit abgeben. "
            . "Analyse deiner Situation, Checkliste, Vorlage, Rechenbeispiel. "
            . "Frag einfach danach.\n\n"
            . "Womit sollen wir bei dir starten?",

            // 5 — warm & ruhig
            "Hallo @{name}, herzlich willkommen! 😊\n\n"
            . "Ich bin {agent}. Kein Druck, kein Pflichtprogramm — schau dich in Ruhe um.\n\n"
            . "Wenn du magst, stell dich kurz vor: Wer bist du und was hat dich hergebracht? "
            . "Das macht es für alle leichter, dir gezielt zu helfen.\n\n"
            . "Fachlich abgedeckt sind wir bei: {specs}",

            // 6 — Struktur / 3 Schritte
            "@{name} — willkommen in der Community! 🎯\n\n"
            . "Ich bin {agent}. Damit die erste Woche etwas bringt, in 3 Schritten:\n\n"
            . "**1.** Stell deine erste Frage — je konkreter, desto besser\n"
            . "**2.** Schau dir an, woran die anderen gerade arbeiten\n"
            . "**3.** Setz eine Sache um, bevor du weiterliest\n\n"
            . "Leg los — Schritt 1 kannst du direkt hier unter dem Post machen. 👇",
        ];
    }
}
